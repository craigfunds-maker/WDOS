<?php
declare(strict_types=1);
/* Tasks and meetings: shared functions. Loaded before every route, because reports count tasks and
 * meetings and approved report priorities become tasks. */

const TASK_PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];
const TASK_OPEN = "('open','in_progress','submitted','under_review','returned')";      // v109.71: under review and returned for correction are still open

function work_seat(array $u): ?array {
  static $c = [];
  $id = (int) $u['id'];
  if (!array_key_exists($id, $c)) $c[$id] = is_hq($u) ? null : current_seat($id);
  return $c[$id];
}
function work_name(array $u): string { return trim($u['first_name'] . ' ' . $u['last_name']); }
/** Who a meeting comes from, as invitees read it: WODDI for HQ (Azeez, 25 Nov 2026), the leader's own name otherwise. */
function meeting_caller(array $u): string { return is_hq($u) ? 'WODDI' : work_name($u); }
function work_today(): string { return (new DateTimeImmutable(cfg('WDOS_TEST_NOW', 'now'), new DateTimeZone('Africa/Lagos')))->format('Y-m-d'); }
function work_date(string $s): ?string {
  $s = trim($s); if ($s === '') return null;
  $d = DateTime::createFromFormat('Y-m-d', substr($s, 0, 10));
  return ($d && $d->format('Y-m-d') === substr($s, 0, 10)) ? $d->format('Y-m-d') : null;
}

/** The people this person may assign a task to or call to a meeting, as a WHERE on users u. Herself is added by the caller. */
function work_people_sql(array $u): array {
  if (is_hq($u)) return ["(u.role IN ('hq_admin','super_admin','envoy') OR EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL))", []];
  $seat = work_seat($u);
  if (!$seat) return ['1=0', []];
  return ['EXISTS (SELECT 1 FROM seats s JOIN positions p ON p.code=s.position_code JOIN org_units o ON o.id=s.org_unit_id
                   WHERE s.user_id=u.id AND s.ends_at IS NULL AND s.network=? AND o.path LIKE ? AND p.rank_no>?)',
    [$seat['network'], $seat['unit_path'] . '%', (int) $seat['rank_no']]];
}
function work_may_assign(array $by, int $assignee): bool {
  if ($assignee === (int) $by['id']) return true;
  if (is_hq($by)) return (bool) val("SELECT 1 FROM users WHERE id=? AND status='active'", [$assignee]);      // HQ may give a task to any active member, for example a volunteer's assignment
  // a chapter's leader may give work to the members of that chapter
  try { $seat = current_seat((int) $by['id']); if ($seat && !empty($seat['chapter_id']) && empty($seat['he_for_she']) && (int) val("SELECT chapter_id FROM users WHERE id=? AND status='active'", [$assignee]) === (int) $seat['chapter_id']) return true; } catch (PDOException $e) { /* before chapters exist */ }
  [$w, $p] = work_people_sql($by);
  return (bool) val("SELECT 1 FROM users u WHERE u.id=? AND u.status='active' AND $w", array_merge([$assignee], $p));
}

/** Create one task. The unit and network come from the assignee's seat, so reports can count it. */
function task_create(int $byId, int $assigneeId, string $title, string $details = '', string $priority = 'normal', ?string $due = null, bool $approval = false, string $source = '', bool $tell = true): int {
  $seat = current_seat($assigneeId);
  $home = $seat ? null : row('SELECT org_unit_id, network FROM users WHERE id=?', [$assigneeId]);
  $id = ins('INSERT INTO tasks (title,details,priority,due_on,requires_approval,status,assigned_by,assignee_id,org_unit_id,network,source,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
    [mb_substr($title, 0, 190), $details, isset(TASK_PRIORITIES[$priority]) ? $priority : 'normal', $due, $approval ? 1 : 0, 'open', $byId, $assigneeId,
     $seat ? (int) $seat['org_unit_id'] : ($home['org_unit_id'] ?? null), $seat ? $seat['network'] : ($home['network'] ?? null), mb_substr($source, 0, 40), now(), now()]);
  if ($tell && $assigneeId !== $byId) {
    $by = row('SELECT first_name, last_name FROM users WHERE id=?', [$byId]);
    notify($assigneeId, 'task', 'New task: ' . mb_substr($title, 0, 120), 'Assigned by ' . ($by ? work_name($by) : 'WODDI HQ') . ($due ? '. Due ' . date('j M Y', strtotime($due)) : '') . '.', '#/tasks/' . $id);
  }
  return $id;
}
/** The assigner, HQ, or a leader over the task's unit. Never the assignee on that ground alone. */
function task_can_manage(array $u, array $t): bool {
  if ((int) $t['assigned_by'] === (int) $u['id'] || is_hq($u)) return true;
  $seat = work_seat($u);
  if (!$seat || (int) $t['assignee_id'] === (int) $u['id'] || !$t['org_unit_id'] || $seat['network'] !== $t['network']) return false;
  $path = (string) val('SELECT path FROM org_units WHERE id=?', [(int) $t['org_unit_id']]);
  $their = current_seat((int) $t['assignee_id']);
  return str_starts_with($path, $seat['unit_path']) && (!$their || (int) $their['rank_no'] > (int) $seat['rank_no']);
}

/** Rows of an approved report that name a piece of work become tasks for the leader who filed it. Runs once per report. */
function tasks_from_report(array $r, int $reviewerId): int {
  $a = json_decode((string) $r['answers'], true); if (!is_array($a)) return 0;
  $src = 'report:' . $r['id'];
  if (val('SELECT 1 FROM tasks WHERE source=? LIMIT 1', [$src])) return 0;
  $n = 0;
  foreach ([['priorities', 'priority'], ['actions', 'action'], ['followups', 'action']] as [$key, $col]) {
    foreach (is_array($a[$key] ?? null) ? $a[$key] : [] as $row) {
      $title = trim((string) ($row[$col] ?? '')); if (mb_strlen($title) < 3) continue;
      $bits = [];
      foreach (['deliverable' => 'Deliverable', 'decision' => 'Decision', 'owner' => 'Owner named in the report', 'support' => 'Support needed'] as $k => $label) if (trim((string) ($row[$k] ?? '')) !== '') $bits[] = $label . ': ' . trim((string) $row[$k]);
      $bits[] = 'From report ' . $r['report_no'] . ', ' . $r['unit_label'] . '.';
      task_create($reviewerId, (int) $r['owner_id'], $title, implode("\n", $bits), 'normal', work_date((string) ($row['deadline'] ?? '')), false, $src, false);
      $n++;
    }
  }
  if ($n) notify((int) $r['owner_id'], 'task', $n . ($n === 1 ? ' task' : ' tasks') . ' created from ' . $r['report_no'], 'The priorities and actions in your approved report are now in your task list.', '#/tasks');
  return $n;
}

/* ---- figures for reports -------------------------------------------------- */
function tasks_snapshot(array $node, string $a, string $b): array {
  $r = row("SELECT COALESCE(SUM(t.created_at>=? AND t.created_at<=?),0) assigned, COALESCE(SUM(t.status='completed' AND t.completed_at>=? AND t.completed_at<=?),0) completed,
                   COALESCE(SUM(t.status IN " . TASK_OPEN . "),0) open, COALESCE(SUM(t.status IN " . TASK_OPEN . " AND t.due_on IS NOT NULL AND t.due_on<?),0) overdue, COALESCE(SUM(t.status='submitted'),0) awaiting
            FROM tasks t JOIN org_units ou ON ou.id=t.org_unit_id WHERE t.network=? AND ou.path LIKE ?", [$a, $b, $a, $b, work_today(), $node['network'], $node['unit_path'] . '%']);
  return array_map('intval', $r);
}
function meetings_snapshot(array $node, string $a, string $b): array {
  $r = row("SELECT COALESCE(SUM(m.status='completed'),0) held, COALESCE(SUM(m.status='scheduled'),0) scheduled, COALESCE(SUM(m.status='cancelled'),0) cancelled
            FROM meetings m WHERE m.starts_at>=? AND m.starts_at<=? AND m.network IN (?, 'ALL') AND m.unit_path LIKE ?", [$a, $b, $node['network'], $node['unit_path'] . '%']);
  $p = (int) val("SELECT COUNT(*) FROM meeting_attendance ma JOIN meetings m ON m.id=ma.meeting_id WHERE ma.status='present' AND m.starts_at>=? AND m.starts_at<=? AND m.network IN (?, 'ALL') AND m.unit_path LIKE ?", [$a, $b, $node['network'], $node['unit_path'] . '%']);
  return array_map('intval', $r) + ['present' => $p];
}

/* ---- who a meeting is for -------------------------------------------------- */
/** WHERE on users u (joined to org_units ou on the home unit) for everyone invited to this meeting. */
function meeting_invited_sql(array $m): array {
  if ($m['audience'] === 'mix') {                                                // v109.55: several groups, plus chosen people
    $ws = ['u.id IN (SELECT mi.user_id FROM meeting_invitees mi WHERE mi.meeting_id=?)']; $ps = [(int) $m['id']];
    try { $gs = rows('SELECT audience, network FROM meeting_groups WHERE meeting_id=?', [(int) $m['id']]); } catch (PDOException $e) { $gs = []; }
    foreach ($gs as $g) { if (!in_array($g['audience'], ['hq_team', 'leaders', 'members'], true)) continue; [$w, $p] = meeting_invited_sql(['audience' => $g['audience'], 'network' => $g['network']] + $m); $ws[] = "($w)"; $ps = array_merge($ps, $p); }
    return [implode(' OR ', $ws), $ps];
  }
  if ($m['audience'] === 'hq_team') return ["u.role IN ('hq_admin','super_admin')", []];
  if ($m['audience'] === 'people') return ['u.id IN (SELECT mi.user_id FROM meeting_invitees mi WHERE mi.meeting_id=?)', [(int) $m['id']]];      // v109.24: chosen leaders
  if ($m['audience'] === 'members') {
    if ($m['scope_level'] === 'chapter') {                                      // a chapter leader's meeting is for her own chapter
      try { $cid = (int) val('SELECT chapter_id FROM seats WHERE user_id=? AND ends_at IS NULL AND chapter_id IS NOT NULL LIMIT 1', [(int) $m['host_id']]); } catch (PDOException $e) { $cid = 0; }
      if ($cid) return ['u.chapter_id=?', [$cid]];
    }
    // HQ may call every member of one network or of both, in every country or in one
    $w = "u.role='member' AND u.network IS NOT NULL"; $p = [];
    if ($m['network'] !== 'ALL') { $w .= ' AND u.network=?'; $p[] = $m['network']; }
    if ($m['unit_path'] !== '') { $w .= ' AND ou.path LIKE ?'; $p[] = $m['unit_path'] . '%'; }
    if ($m['scope_level'] === 'lga') { $w .= ' AND u.lga=?'; $p[] = $m['scope_area']; }
    if (in_array($m['scope_level'], ['community_cluster', 'chapter'], true)) { $w .= ' AND u.community=?'; $p[] = $m['scope_area']; }
    return [$w, $p];
  }
  $w = 'EXISTS (SELECT 1 FROM seats s JOIN org_units o ON o.id=s.org_unit_id WHERE s.user_id=u.id AND s.ends_at IS NULL AND o.path LIKE ?' . ($m['network'] === 'ALL' ? '' : ' AND s.network=?') . ')';
  return [$w, $m['network'] === 'ALL' ? [$m['unit_path'] . '%'] : [$m['unit_path'] . '%', $m['network']]];
}
/** The invited people, as a condition notify_many can use (it has no org_units join of its own). */
function meeting_join_sql(array $m, string $w): string {
  return in_array($m['audience'], ['members', 'mix'], true) && str_contains($w, 'ou.') ? "u.id IN (SELECT u.id FROM (SELECT u.id FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE $w) u)" : $w;
}
/** Tell everyone invited, and the host: in the app and by push, and by email when email is switched on. Returns how many were told in the app. */
/** $body may be a function of the time zone (v109.53), so each person reads the time in her own time. */
function meeting_broadcast(array $m, string $title, string|callable $body, bool $withHost, string $extraHtml = ''): int {
  [$w, $p] = meeting_invited_sql($m); $join = meeting_join_sql($m, $w);
  $bf = is_callable($body) ? $body : fn($tz) => $body;
  $GLOBALS['wdos_push_image'] = function_exists('flier_push_image') && flier_has($m) ? flier_push_image($m) : '';
  $GLOBALS['wdos_no_twin'] = mail_configured();      // v109.81: the meeting email below is the email; no "WDOS: Meeting" copy as well
  try { $n = notify_many_timed($withHost ? "(u.id=? OR $join)" : "u.id<>? AND $join", array_merge([(int) $m['host_id']], $p), 'meeting', $title, $bf, '#/meetings/' . (int) $m['id']); } finally { $GLOBALS['wdos_no_twin'] = false; }
  if (mail_configured()) {
    $link = preg_match('#https://\S+#i', (string) $m['location'], $lm) ? rtrim($lm[0], '.,)') : '';
    $at = strtotime($m['starts_at'] . ' UTC');
    foreach (rows("SELECT u.id, u.lang, u.email, u.first_name, u.tz, u.country_code FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE u.status='active' AND u.email<>'' AND u.email NOT LIKE '%@phone.wdos.invalid' AND (u.id=? OR ($w)) LIMIT 2000", array_merge([(int) $m['host_id']], $p)) as $r) {
      $tz = tz_of($r); $html = '<p>' . htmlspecialchars($bf($tz)) . '</p><p><b>' . htmlspecialchars($m['title']) . '</b><br>' . htmlspecialchars(tz_when($at, $tz, true, true)) . '</p>' . $extraHtml . (function_exists('flier_mail_block') ? flier_mail_block($m, $r) : '');
      // v109.58: the Join button goes through WDOS, so joining is recorded
      mail_queue($r['email'], $r['first_name'], mb_substr($title, 0, 150), mail_wrap('Dear ' . $r['first_name'] . ',', $html, $link && $m['status'] === 'scheduled' ? 'Join the meeting' : 'Open in WDOS', $link && $m['status'] === 'scheduled' ? flier_join_url((int) $m['id'], (int) $r['id']) : app_url() . '/#/meetings/' . (int) $m['id']));
    }
  }
  return $n;
}
function meeting_is_invited(array $u, array $m): bool {
  if ((int) $m['host_id'] === (int) $u['id']) return true;
  [$w, $p] = meeting_invited_sql($m);
  return (bool) val("SELECT 1 FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE u.id=? AND ($w)", array_merge([(int) $u['id']], $p));
}

/* ---- reminders -------------------------------------------------------------- */
function work_automations(array &$done): void {
  if (function_exists('act_close_seated') && ($n = act_close_seated())) $done['activation_seated'] = $n . ' closed (seated)';      // v109.85: first, so no job below reminds a seated leader
  if (function_exists('ag_automations')) { try { ag_automations($done); } catch (Throwable $e) { error_log('[wdos agenda] ' . $e->getMessage()); } }      // v109.85
  if (function_exists('ofw_automations')) ofw_automations($done);      // v109.68
  if (function_exists('v171_automations')) { try { v171_automations($done); } catch (Throwable $e) { error_log('[wdos v171] ' . $e->getMessage()); } }      // v109.71: HQ task reminders, the executive summary, the Monthly Report form
  try {
    // v109.9: photographs already kept in the database are written out as plain files, 20 per tick, until all are there
    if (function_exists('media_write')) { $n = 0; foreach (rows('SELECT image_key, mime FROM message_photos') as $p) { if (is_file(media_file($p['image_key'], $p['mime']))) continue; $b = val('SELECT bytes FROM message_photos WHERE image_key=?', [$p['image_key']]); if ($b) media_write($p['image_key'], $p['mime'], $b); if (++$n >= 20) break; } if ($n) $done[] = "photo files +$n"; }
    // v109.5: the course photographs come from Pexels to this server a few at a time, until all are kept
    if (function_exists('course_photos_seed') && (int) val("SELECT COUNT(*) FROM message_photos WHERE image_key LIKE 'course/%'") < count(course_photo_list())) { $n = course_photos_seed(8); if ($n) $done[] = "course photos +$n"; }
    // v109.12: reminders for work the check sent back, once a day
    if (function_exists('wc_reminders')) { $r = cron_once('wc_reminders', fn() => wc_reminders()); if ($r) $done[] = 'work check reminders'; }
    // v109.10: the lesson video clips from Pexels, two at a time, until all are kept as plain files
    if (function_exists('course_videos_tick') && !getenv('WDOS_NO_VIDEO_FETCH')) { $n = course_videos_tick(2); if ($n) $done[] = "course videos +$n"; }
    // once a day from 07:00 Lagos time: tasks due today, and tasks that became overdue yesterday
    if ((int) (new DateTimeImmutable('now', new DateTimeZone('Africa/Lagos')))->format('G') >= 7) {
      $r = cron_once('task_due', function () {
        $today = work_today(); $y = date('Y-m-d', strtotime($today) - 86400); $n = 0;
        foreach (rows("SELECT id, title, assignee_id, due_on FROM tasks WHERE status IN ('open','in_progress','returned') AND due_on IN (?, ?)", [$today, $y]) as $t) {
          notify((int) $t['assignee_id'], 'task', ($t['due_on'] === $today ? 'Due today: ' : 'Overdue: ') . mb_substr($t['title'], 0, 120), $t['due_on'] === $today ? 'This task is due today.' : 'This task was due yesterday. Complete it or tell the assigner what is holding it.', '#/tasks/' . $t['id']); $n++;
        }
        return "$n reminded";
      });
      if ($r !== null) $done['task_due'] = $r;
    }
    // meeting reminders. v109.80 (Azeez, 3 Dec 2026): a countdown every morning from the invitation to the day before ("5 days to go",
    // then "Tomorrow"), a reminder on the morning of the day, an hour before, 15 minutes before, and "We are live" at the start time.
    // Each goes out once, in the app, by push and by email; the email carries the flier and the reply buttons. Mornings start at
    // 07:00 UTC (08:00 in Lagos); the days are counted on the calendar, so a meeting on Monday is "4 days to go" all of Thursday.
    $morning = (int) gmdate('G') >= 7; $todayUtc = strtotime(gmdate('Y-m-d') . ' 00:00:00 UTC');
    foreach (rows("SELECT m.*, h.first_name h_first, h.last_name h_last FROM meetings m JOIN users h ON h.id=m.host_id WHERE m.status='scheduled' AND m.starts_at>? AND m.starts_at<=?", [gmdate('Y-m-d H:i:s', time() - 3 * 3600), gmdate('Y-m-d H:i:s', time() + 90 * 86400)]) as $m) {
      $ts = strtotime($m['starts_at'] . ' UTC'); $in = $ts - time(); $what = $m['mode'] === 'in_person' ? 'address' : 'link';
      $days = (int) round((strtotime(gmdate('Y-m-d', $ts) . ' 00:00:00 UTC') - $todayUtc) / 86400);
      // v109.58: once it has been going 5 minutes, those who have not joined through WDOS are called again, in the app and on the phone
      if ($in <= -300) {
        if (strtotime($m['ends_at'] . ' UTC') <= time() || !claim_send('meet_late_' . $m['id'])) continue;
        [$w, $p] = meeting_invited_sql($m); $GLOBALS['wdos_push_image'] = function_exists('flier_push_image') && flier_has($m) ? flier_push_image($m) : '';
        $n = notify_many("u.id<>? AND NOT EXISTS (SELECT 1 FROM meeting_joins mj WHERE mj.meeting_id=" . (int) $m['id'] . " AND mj.user_id=u.id) AND " . meeting_join_sql($m, $w), array_merge([(int) $m['host_id']], $p), 'meeting', 'Happening now: ' . mb_substr($m['title'], 0, 110), 'The meeting has started and you have not joined yet. Tap to join now through WDOS.', '#/meetings/' . $m['id']);
        $done['meeting_late_' . $m['id']] = "$n called"; continue;
      }
      // v109.53: the time in each person's own time zone
      if ($in <= 120) { $key = 'meet_live_'; $t = 'We are live: '; $b = fn($tz) => 'The meeting has started (' . tz_when($ts, $tz, false) . '). Join now through WDOS.'; }
      elseif ($in <= 1200) { $key = 'meet_15_'; $t = 'In 15 minutes: '; $b = fn($tz) => 'Begins at ' . tz_when($ts, $tz, false) . ". Get ready and join through WDOS."; }
      elseif ($in <= 3900) { $key = 'meet_rem_'; $t = 'In one hour: '; $b = fn($tz) => 'Begins at ' . tz_when($ts, $tz, false) . ". Open WDOS for the $what."; }
      elseif ($days === 0 && $morning) { $key = 'meet_today_'; $t = 'Today: '; $b = fn($tz) => 'The meeting is today at ' . tz_when($ts, $tz, false) . ". Open WDOS for the $what and the agenda."; }
      elseif ($days >= 1 && gmdate('Y-m-d', strtotime($m['created_at'] . ' UTC')) === gmdate('Y-m-d')) continue;      // invited today: the invitation is today's message
      elseif ($days === 1 && $morning) { $key = 'meet_d1_'; $t = 'Tomorrow: '; $b = fn($tz) => 'On ' . tz_when($ts, $tz, true, true) . '. Open WDOS to read the agenda and say if you will attend.'; }
      elseif ($days >= 2 && $morning) { $key = 'meet_d' . $days . '_' . gmdate('Ymd') . '_'; $t = $days . ' days to go: '; $b = fn($tz) => 'On ' . tz_when($ts, $tz, true, true) . '. Open WDOS to see the flier and say if you will attend.'; }
      else continue;
      if (!claim_send($key . $m['id'])) continue;
      $n = meeting_broadcast($m, $t . mb_substr($m['title'], 0, 120), $b, true);
      $done['meeting_' . $m['id']] = "$n reminded";
    }
    // v109.58: an hour after a meeting ends, the host is asked to close it with minutes; they then go to everyone invited
    foreach (rows("SELECT id, host_id, title FROM meetings WHERE status='scheduled' AND ends_at<=? AND ends_at>?", [gmdate('Y-m-d H:i:s', time() - 3600), gmdate('Y-m-d H:i:s', time() - 3 * 86400)]) as $m) {
      if (!claim_send('meet_close_' . $m['id'])) continue;
      notify((int) $m['host_id'], 'meeting', 'Write the minutes: ' . mb_substr($m['title'], 0, 110), 'The meeting has ended. Close it with the minutes and add the slides; WDOS sends them, with the attendance, to everyone invited.', '#/meetings/' . $m['id']);
      $done['meeting_close_' . $m['id']] = 'host asked';
    }
    // v109.58: invitations held for the flier pictures go out after 4 minutes at most
    foreach (rows("SELECT k FROM app_settings WHERE k LIKE 'meet_inv_wait_%' AND v<=?", [gmdate('Y-m-d H:i:s', time() - 240)]) as $k) {
      $mid = (int) substr($k['k'], 14); if (function_exists('flier_translate')) flier_translate($mid);
      $done['meeting_invites_' . $mid] = (function_exists('meeting_invite_mail') ? meeting_invite_mail($mid) : 0) . ' emailed';
    }
  } catch (PDOException $e) { error_log('[wdos work] ' . $e->getMessage()); }
  if (function_exists('followup_automations')) followup_automations($done);
  if (function_exists('self_governance')) self_governance($done);
  if (function_exists('docs_automation')) docs_automation($done);
  if (function_exists('st_warm')) st_warm($done);       // v109.63: the seat tracker's place lists       // v109.61: file new documents in the archive
}
