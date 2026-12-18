<?php
declare(strict_types=1);
/* v109.68: the Founder's review of 2 Dec 2026 (areas 24 to 40) as WDOS runs it (Azeez, 3 Dec 2026).
 * Every figure here is read from WDOS records at the time it is asked for; nothing is typed in by hand except where a person
 * reports something only she can know (a manual target, a programme's outcome), and those are shown as reported until HQ verifies
 * them. Where WDOS cannot see something (work done on WhatsApp, money in a bank) the page says so instead of guessing. */

const OFW_INDICATORS = ['women_empowered' => 'Women empowered', 'beneficiaries' => 'Beneficiaries reached', 'people_trained' => 'People trained', 'communities_served' => 'Communities served', 'girls_mentored' => 'Girls and young people mentored'];
const OFW_PROG_STATUS = ['draft' => 'Draft', 'submitted' => 'Waiting for HQ approval', 'returned' => 'Returned for changes', 'rejected' => 'Not approved', 'approved' => 'Approved', 'in_progress' => 'Running', 'completed' => 'Completed, evaluation due', 'evaluated' => 'Evaluated and closed'];
const OFW_PROG_LIVE = "('approved','in_progress','completed','evaluated')";
const OFW_FLAGSHIP = ['WIWS' => 'WODDI Inspiring Women Summit', 'WHI' => 'WHI', 'WESAP' => 'WESAP', 'YES' => 'YES', 'SNARP' => 'SNARP', 'THIRST' => 'WODDI Thirst', 'TTT' => 'TTT', 'HARMONY' => 'Harmony Hub', 'INSTITUTE' => 'WODDI Institute activities'];
const OFW_SH_KINDS = ['government' => 'Government', 'institution' => 'Institution', 'association' => "Women's association", 'development' => 'Development organisation', 'partner' => 'Strategic partner', 'media' => 'Media', 'faith' => 'Faith or traditional institution', 'private' => 'Private sector', 'other' => 'Other'];
const OFW_SH_STATUS = ['identified' => 'Identified', 'introduced' => 'Introduced', 'engaged' => 'In conversation', 'proposal' => 'Proposal sent', 'committed' => 'Committed', 'partner' => 'Partner', 'inactive' => 'Inactive'];
const OFW_SH_EVENTS = ['introduction' => 'Introduction', 'meeting' => 'Meeting', 'correspondence' => 'Correspondence', 'proposal' => 'Partnership proposal', 'commitment' => 'Commitment made', 'outcome' => 'Outcome', 'activity' => 'Activity report', 'note' => 'Note'];
const OFW_COHORT_STAGES = ['nominated' => 'Nominated', 'applied' => 'Applied', 'enrolled' => 'Enrolled', 'completed' => 'Completed the course', 'graduated' => 'Graduated', 'certified' => 'Certified (alumna)', 'withdrawn' => 'Withdrawn'];
/** WODDI's financial rules for volunteers, as the Founder stated them on 2 Dec 2026. Shown on every resource request, which cannot be sent without agreeing. */
const OFW_FIN_RULES = ['No volunteer may raise funds for WODDI without written HQ authorisation.', 'No levies or dues may be charged to members.', 'No local bank account may be opened in WODDI\'s name.', 'No contract or financial commitment may be made on WODDI\'s behalf without HQ approval.', 'Every approved amount is accounted for with receipts or evidence.'];

/** Who is looking: HQ, a seated leader (with her place), an envoy, or a member. */
function ofw_viewer(): array {
  $u = require_user(); $hq = is_hq($u); $seat = $hq ? null : current_seat((int) $u['id']);
  $lvl = $seat['position_level'] ?? ''; $cc = $seat ? (string) $seat['unit_country'] : (string) $u['country_code'];
  $state = $seat && $lvl !== 'country' ? (string) ($u['state_region'] ?: ($lvl === 'state_region' ? $seat['unit_name'] : '')) : '';
  return ['u' => $u, 'id' => (int) $u['id'], 'hq' => $hq, 'seat' => $seat, 'level' => $lvl, 'cc' => $cc, 'state' => $state, 'net' => $seat['network'] ?? (string) $u['network'], 'envoy' => $u['role'] === 'envoy'];
}
function ofw_need_hq(string $feature): array { $u = require_hq(); if (!hq_can($u, $feature)) fail(403, 'Your HQ login does not include this area.', 'feature'); return $u; }
function ofw_date(string $k, bool $need = false): ?string {
  $v = trim((string) (body()[$k] ?? '')); if ($v === '') { if ($need) fail(422, 'Choose a date.', $k); return null; }
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !strtotime($v)) fail(422, 'That date is not valid.', $k); return $v;
}
function ofw_int(string $k, int $min = 0, int $max = 100000000): ?int { $v = body()[$k] ?? null; if ($v === null || $v === '') return null; if (!is_numeric($v)) fail(422, 'Enter a number.', $k); return max($min, min($max, (int) $v)); }
function ofw_name(?int $id): string { if (!$id) return ''; $r = row('SELECT first_name, last_name FROM users WHERE id=?', [$id]); return $r ? trim($r['first_name'] . ' ' . $r['last_name']) : ''; }
function ofw_pct(float $a, float $b): ?int { return $b > 0 ? (int) round(100 * min($a, $b) / $b) : null; }
function ofw_today(): string { return work_today(); }

/* ---- leadership coverage from the seat tracker (cached 15 minutes: it walks every official place) ---- */
function ofw_coverage(bool $fresh = false): array {
  $c = $fresh ? '' : setting('ofw_coverage', '');
  if ($c !== '') { $d = json_decode($c, true); if (is_array($d) && ($d['at'] ?? 0) > time() - 900) return $d; }
  $out = ['at' => time(), 'countries' => []];
  foreach (lm_countries() as $c) {
    $row = ['name' => $c['name'], 'africa' => st_africa($c['code'])];
    foreach (['WGMN', 'WNNN'] as $net) { $r = st_country($c['code'], $net); foreach ($r['levels'] as $lv => $v) $row[$net][$lv] = ['seats' => (int) $v['seats'], 'filled' => (int) $v['filled']]; }
    $out['countries'][$c['code']] = $row;
  }
  set_setting('ofw_coverage', json_encode($out));
  return $out;
}
/** Filled and total seats for a scope ('NG', 'africa', 'all'), a level and a network ('' = both). */
function ofw_seat_count(string $scope, string $level, string $net): array {
  $f = 0; $s = 0;
  foreach (ofw_coverage()['countries'] as $cc => $c) {
    if ($scope === 'africa' && !$c['africa']) continue; if ($scope !== 'africa' && $scope !== 'all' && $cc !== $scope) continue;
    foreach ($net !== '' ? [$net] : ['WGMN', 'WNNN'] as $n) { $v = $c[$n][$level] ?? null; if ($v) { $f += $v['filled']; $s += $v['seats']; } }
  }
  return ['filled' => $f, 'seats' => $s];
}

/* ---- 24. strategic targets ---- */
function ofw_target_progress(array $t): array {
  $scope = $t['scope'] === 'country' ? (string) $t['country_code'] : (string) $t['scope'];
  $value = null; $goal = $t['target_value'] !== null ? (int) $t['target_value'] : null; $how = '';
  if ($t['metric'] === 'seats') {
    $c = ofw_seat_count($scope, (string) $t['level'], (string) $t['network']); $value = $c['filled']; $goal = $goal ?? $c['seats'];
    $how = 'Leaders seated at this level, counted from the seat tracker (two seats a place, ' . ($t['network'] ?: 'both networks') . ').';
  } elseif ($t['metric'] === 'chapters') {
    $w = "c.status IN ('eligible','active','full') AND COALESCE(c.activated_at, c.created_at)>=? AND (SELECT COUNT(*) FROM chapter_members cm WHERE cm.chapter_id=c.id AND cm.ended_at IS NULL) BETWEEN 30 AND 50"; $p = [$t['start_on']];
    if ($t['network'] !== '') { $w .= ' AND c.network=?'; $p[] = $t['network']; }
    if ($t['scope'] === 'country') { $w .= ' AND c.country_code=?'; $p[] = $t['country_code']; }
    $value = (int) val("SELECT COUNT(*) FROM chapters c WHERE $w", $p); $how = 'Chapters opened since the start date that are established: 30 to 50 members (decision D03).';
  } elseif ($t['metric'] === 'members') {
    $w = "status='active' AND role='member' AND created_at>=?"; $p = [$t['start_on']];
    if ($t['network'] !== '') { $w .= ' AND network=?'; $p[] = $t['network']; }
    if ($t['scope'] === 'country') { $w .= ' AND country_code=?'; $p[] = $t['country_code']; }
    $value = (int) val("SELECT COUNT(*) FROM users WHERE $w", $p); $how = 'Members who joined in WDOS since the start date.';
  } elseif ($t['metric'] === 'programmes') {
    $w = 'status IN ' . OFW_PROG_LIVE . ' AND decided_at>=?'; $p = [$t['start_on']];
    if ($t['scope'] === 'country') { $w .= ' AND country_code=?'; $p[] = $t['country_code']; }
    $value = (int) val("SELECT COUNT(*) FROM programmes WHERE $w", $p); $how = 'Programmes approved by HQ since the start date.';
  } else {
    $value = val('SELECT value FROM target_updates WHERE target_id=? ORDER BY id DESC LIMIT 1', [(int) $t['id']]); $value = $value === null ? null : (int) $value;
    $how = 'Reported by the responsible officer (the latest update counts).';
  }
  $base = (int) $t['baseline']; $today = ofw_today();
  $pct = ($goal !== null && $value !== null && $goal > $base) ? max(0, (int) round(100 * min($value - $base, $goal - $base) / ($goal - $base))) : ($goal !== null && $value !== null && $goal <= $base ? 100 : null);
  $days = (int) floor((strtotime($t['due_on']) - strtotime($today)) / 86400);
  $elapsed = max(1, (int) floor((strtotime($today) - strtotime($t['start_on'])) / 86400));
  $projected = null; $onTrack = null;
  if ($pct !== null && $pct < 100 && $value !== null && $goal !== null) {
    $rate = ($value - $base) / $elapsed;          // per day so far
    if ($rate > 0) { $projected = gmdate('Y-m-d', strtotime($today) + (int) ceil(($goal - $value) / $rate) * 86400); $onTrack = $projected <= $t['due_on']; }
    else $onTrack = false;
  }
  $state = $t['status'] !== 'active' ? $t['status'] : ($pct === 100 ? 'achieved' : ($days < 0 ? 'overdue' : ($onTrack === false ? 'at_risk' : 'on_track')));
  return ['value' => $value, 'goal' => $goal, 'pct' => $pct, 'outstanding' => ($goal !== null && $value !== null) ? max(0, $goal - $value) : null,
    'days_left' => $days, 'projected' => $projected, 'on_track' => $onTrack, 'state' => $state, 'how' => $how];
}
function ofw_target_shape(array $t): array {
  return ['id' => (int) $t['id'], 'title' => $t['title'], 'area' => $t['area'], 'network' => $t['network'], 'scope' => $t['scope'], 'country_code' => $t['country_code'], 'country' => $t['country_code'] ? country_name($t['country_code']) : '',
    'level' => $t['level'], 'metric' => $t['metric'], 'target_value' => $t['target_value'] !== null ? (int) $t['target_value'] : null, 'baseline' => (int) $t['baseline'], 'start_on' => $t['start_on'], 'due_on' => $t['due_on'],
    'owner_id' => $t['owner_id'] ? (int) $t['owner_id'] : null, 'owner' => ofw_name($t['owner_id'] ? (int) $t['owner_id'] : null), 'notes' => (string) $t['notes'], 'source' => $t['source'], 'status' => $t['status']] + ofw_target_progress($t);
}
/** The Founder's 2027 leadership expansion targets (2 Dec 2026), loaded once. Numbers that were not given stay empty for HQ to set. */
function ofw_seed_targets(): void {
  if (setting('ofw_targets_seeded', '') !== '' || (int) val('SELECT COUNT(*) FROM targets') > 0) return;
  if (!claim_send('ofw_targets_seeded')) return;
  $src = "Founder's review of WDOS, 2 Dec 2026"; $now = now(); $start = '2026-12-01';
  foreach ([
    ['Nigeria State leadership consolidation', 'country', 'NG', 'state_region', 'seats', '2026-11-30'],
    ['Africa Country leadership consolidation', 'africa', '', 'country', 'seats', '2026-12-31'],
    ['Nigeria LGA leadership', 'country', 'NG', 'lga', 'seats', '2027-02-28'],
    ['Africa State and Regional leadership', 'africa', '', 'state_region', 'seats', '2027-02-28'],
    ['Community Cluster leadership', 'africa', '', 'community_cluster', 'seats', '2027-04-30'],
    ['Accelerated chapter establishment (May to December 2027)', 'africa', '', '', 'chapters', '2027-12-31'],
  ] as [$title, $scope, $cc, $lvl, $metric, $due])
    q('INSERT INTO targets (title,area,network,scope,country_code,level,metric,target_value,baseline,start_on,due_on,source,status,created_at) VALUES (?,?,?,?,?,?,?,NULL,0,?,?,?,?,?)',
      [$title, $metric === 'chapters' ? 'chapters' : 'leadership', '', $scope, $cc, $lvl, $metric, $metric === 'chapters' ? '2027-05-01' : $start, $due, $src, 'active', $now]);
}

/** WODDI's financial rules (Founder, 2 Dec 2026) become the first policy every leader acknowledges. HQ adds and changes policies under Quality. */
function ofw_seed_policies(): void {
  if (setting('ofw_policies_seeded', '') !== '' || !claim_send('ofw_policies_seeded')) return;
  if (!val("SELECT 1 FROM policies WHERE code='financial-conduct'"))
    q('INSERT INTO policies (code,title,body,version,audience,active,created_at) VALUES (?,?,?,1,?,1,?)', ['financial-conduct', 'Financial conduct for volunteer leaders',
      "As a WODDI volunteer leader:\n\n- " . implode("\n- ", OFW_FIN_RULES) . "\n\nResources for programmes are requested in WDOS and approved by WODDI Headquarters.", 'leaders', now()]);
}

/* ---- 27. leadership readiness ---- */
function ofw_leader_policies(): array { return rows("SELECT id, code, title, version FROM policies WHERE active=1 AND audience IN ('leaders','all') ORDER BY id"); }
function ofw_orientation_done(int $uid): bool {
  if (val('SELECT orientation_done_at FROM users WHERE id=?', [$uid])) return true;
  $req = (int) val('SELECT COUNT(*) FROM onboarding_steps WHERE required=1 AND is_active=1');
  if ($req === 0) return false;
  $done = (int) val('SELECT COUNT(*) FROM onboarding_progress p JOIN onboarding_steps s ON s.code=p.step_code WHERE p.user_id=? AND s.required=1 AND s.is_active=1 AND p.done_at IS NOT NULL', [$uid]);
  if ($done >= $req) { q('UPDATE users SET orientation_done_at=? WHERE id=? AND orientation_done_at IS NULL', [now(), $uid]); return true; }
  return false;
}
/** One leader's readiness: each step she has or has not done, and a score out of 100. */
function ofw_readiness(array $s, ?array $pol = null): array {
  $uid = (int) $s['user_id']; $pol = $pol ?? ofw_leader_policies();
  $seen = $s['last_seen_at'] ?? null; $since = (int) floor((time() - strtotime($s['starts_at'] . ' UTC')) / 86400);
  $acked = $pol ? (int) val('SELECT COUNT(*) FROM policy_acks a JOIN policies p ON p.id=a.policy_id AND p.version=a.version WHERE a.user_id=? AND p.active=1', [$uid]) : 0;
  $rep = (int) val("SELECT COUNT(*) FROM report_instances WHERE owner_id=? AND submitted_at IS NOT NULL AND submitted_at>=?", [$uid, gmdate('Y-m-d H:i:s', time() - 60 * 86400)]);
  $due = (int) val("SELECT COUNT(*) FROM report_instances WHERE owner_id=? AND due_on>=? AND due_on<=?", [$uid, gmdate('Y-m-d', time() - 60 * 86400), ofw_today()]);
  $steps = [
    'kit' => ['Leadership kit sent', $s['kit_sent_at'] !== null, 0],
    'accepted' => ['Accepted the appointment', $s['accepted_at'] !== null, 20],
    'dashboard' => ['Opened the WDOS dashboard', $seen !== null, 15],
    'orientation' => ['Completed orientation', ofw_orientation_done($uid), 20],
    'policies' => ['Acknowledged every WODDI policy', !$pol || $acked >= count($pol), 15],
    'reporting' => ['Reporting on time', $due === 0 || $rep > 0, 15],
    'active' => ['Active in the last 30 days', $seen !== null && strtotime($seen . ' UTC') > time() - 30 * 86400, 15],
  ];
  $score = 0; foreach ($steps as $x) if ($x[1]) $score += $x[2];
  $stage = !$steps['accepted'][1] ? 'appointed' : (!$steps['dashboard'][1] ? 'accepted' : (!$steps['orientation'][1] ? 'dashboard' : ($score >= 80 && $steps['active'][1] ? 'operational' : 'oriented')));
  $intervene = ($seen === null && $since > 14) || ($seen !== null && strtotime($seen . ' UTC') < time() - 30 * 86400);
  return ['score' => $score, 'stage' => $intervene ? 'inactive' : $stage, 'steps' => array_map(fn($x) => ['label' => $x[0], 'done' => $x[1], 'points' => $x[2]], $steps), 'days_in_seat' => $since];
}
const OFW_STAGES = ['identified' => 'Identified for leadership', 'referred' => 'Referred', 'screening' => 'In screening (activation)', 'appointed' => 'Appointed, not yet accepted', 'accepted' => 'Accepted, dashboard not opened',
  'dashboard' => 'Dashboard opened, orientation not done', 'oriented' => 'Oriented, not yet fully operational', 'operational' => 'Fully operational', 'inactive' => 'Inactive, needs intervention'];
function ofw_serving_seats(string $where = '1=1', array $p = []): array {
  return rows("SELECT s.id seat_id, s.user_id, s.position_code, s.network, s.org_unit_id, s.area_label, s.starts_at, s.accepted_at, s.kit_sent_at, s.chapter_id, p.title_wgmn, p.title_wnnn, p.level, p.rank_no,
      u.first_name, u.last_name, u.email, u.phone, u.country_code, u.state_region, u.last_seen_at, ou.name unit_name, ou.country_code unit_cc
    FROM seats s JOIN users u ON u.id=s.user_id JOIN positions p ON p.code=s.position_code JOIN org_units ou ON ou.id=s.org_unit_id
    WHERE s.ends_at IS NULL AND s.status NOT IN ('on_leave','suspended') AND u.status='active' AND s.dashboard_hidden=0 AND $where ORDER BY p.rank_no, u.first_name", $p);
}
function ofw_seat_title(array $s): string { return ($s['network'] === 'WNNN' ? $s['title_wnnn'] : $s['title_wgmn']) . ', ' . ($s['area_label'] !== '' ? $s['area_label'] : $s['unit_name']); }
/** The kit: an appointment letter (HQ approves it before it goes), her job description where HQ has written one, and the links she needs. */
function ofw_send_kit(array $s, int $by): void {
  if ($s['kit_sent_at']) return;
  if (q('UPDATE seats SET kit_sent_at=? WHERE id=? AND kit_sent_at IS NULL', [now(), (int) $s['seat_id']])->rowCount() !== 1) return;
  $title = ofw_seat_title($s);
  $jd = row("SELECT title, body FROM policies WHERE code=? AND active=1", ['jd:' . $s['position_code']]);
  notify((int) $s['user_id'], 'account', 'Your leadership kit is ready', 'Everything for your role as ' . $title . ': your appointment, ' . ($jd ? 'your job description, ' : '') . 'your referral link, reporting and orientation.', '#/my-role');
  ofw_letter_draft('appointment', (int) $s['user_id'], ['title' => $title, 'network' => $s['network']], $by ?: null, 'seat', (int) $s['seat_id']);
  log_activity($by ?: (int) $s['user_id'], (int) $s['user_id'], 'leadership_kit_sent', $title);
}

/* ---- 35. letters ---- */
const OFW_LETTERS = [
  'appointment' => ['Letter of appointment: {title}', "Dear {name},\n\nOn behalf of the WODDI Founder and Headquarters, I am pleased to confirm your appointment as {title} in the {network}.\n\nYour leadership kit is in WDOS under My appointment: your responsibilities, your referral link, the reporting calendar, orientation and the policies every WODDI leader follows.\n\nPlease read this letter and accept the appointment in WDOS. Your acceptance is recorded with the date.\n\nNo Woman Is Left Out.\n\nWODDI Headquarters", true, true],
  'invitation' => ['Invitation: {subject}', "Dear {name},\n\n{text}\n\nWODDI Headquarters", true, true],
  'acknowledgement' => ['Acknowledgement: {subject}', "Dear {name},\n\nWODDI Headquarters acknowledges {text}.\n\nThank you.\n\nWODDI Headquarters", false, false],
  'programme_approval' => ['Programme approved: {programme}', "Dear {name},\n\nWODDI Headquarters has approved {programme}{dates}.\n\n{note}You can now run it in WDOS: the checklist, participants, budget, outcomes and evaluation are on the programme page.\n\nWODDI Headquarters", false, false],
  'reminder' => ['Reminder: {subject}', "Dear {name},\n\n{text}\n\nWODDI Headquarters", false, false],
  'recognition' => ['Certificate of recognition', "Dear {name},\n\nWODDI Headquarters recognises {text}.\n\nThank you for the difference you are making. No Woman Is Left Out.\n\nWODDI Headquarters", true, false],
  'general' => ['{subject}', "Dear {name},\n\n{text}\n\nWODDI Headquarters", true, false],
];
function ofw_fill(string $tpl, array $v): string { return preg_replace_callback('/\{([a-z_]+)\}/', fn($m) => (string) ($v[$m[1]] ?? ''), $tpl); }
/** A letter from a template. Kinds that need approval wait for a second HQ person; the rest go straight out. */
function ofw_letter_draft(string $kind, int $to, array $vars, ?int $by, string $refKind = '', ?int $refId = null, ?string $subject = null, ?string $body = null): int {
  [$st, $bt, $approve, $reply] = OFW_LETTERS[$kind] ?? OFW_LETTERS['general'];
  $vars['name'] = $vars['name'] ?? (string) val('SELECT first_name FROM users WHERE id=?', [$to]);
  $id = ins('INSERT INTO letters (kind,recipient_id,subject,body,status,needs_reply,ref_kind,ref_id,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
    [$kind, $to, mb_substr($subject ?? ofw_fill($st, $vars), 0, 250), $body ?? ofw_fill($bt, $vars), $approve ? 'pending' : 'approved', $reply ? 1 : 0, $refKind, $refId, $by, now()]);
  if (!$approve) ofw_letter_send($id);
  return $id;
}
function ofw_letter_send(int $id): void {
  $l = row('SELECT * FROM letters WHERE id=?', [$id]); if (!$l || !in_array($l['status'], ['approved'], true)) return;
  if (q("UPDATE letters SET status='sent', sent_at=? WHERE id=? AND status='approved'", [now(), $id])->rowCount() !== 1) return;
  notify((int) $l['recipient_id'], 'account', $l['subject'], $l['needs_reply'] ? 'Please read it and reply in WDOS.' : 'A letter from WODDI Headquarters.', '#/letters/' . $id);
  $u = row('SELECT email, first_name FROM users WHERE id=?', [(int) $l['recipient_id']]);
  if ($u && mail_configured() && !str_ends_with((string) $u['email'], '.invalid') && $u['email'] !== '')
    mail_queue((string) $u['email'], (string) $u['first_name'], (string) $l['subject'], mail_wrap((string) $l['subject'], nl2br(htmlspecialchars((string) $l['body'])), $l['needs_reply'] ? 'Read and reply in WDOS' : 'Open in WDOS', app_origin() . '/#/letters/' . $id));
}

/* ---- 30. chapter health ---- */
function ofw_chapter_health(string $where = '1=1', array $p = []): array {
  $since30 = gmdate('Y-m-d H:i:s', time() - 30 * 86400); $since90 = gmdate('Y-m-d H:i:s', time() - 90 * 86400); $out = [];
  foreach (rows("SELECT c.* FROM chapters c WHERE c.status IN ('developing','eligible','active','full') AND $where ORDER BY c.country_code, c.state_region, c.name", $p) as $c) {
    $cid = (int) $c['id']; $cap = (int) ($c['target_capacity'] ?: 50);
    $m = row("SELECT COUNT(*) n, SUM(u.last_seen_at>=?) active, SUM(cm.started_at>=?) newer FROM chapter_members cm JOIN users u ON u.id=cm.user_id WHERE cm.chapter_id=? AND cm.ended_at IS NULL AND u.status='active'", [$since30, $since90, $cid]);
    $n = (int) $m['n'];
    $lead = (int) val("SELECT COUNT(*) FROM seats WHERE chapter_id=? AND ends_at IS NULL AND status NOT IN ('on_leave','suspended')", [$cid]);
    $meet = (int) val("SELECT COUNT(*) FROM meetings m WHERE m.starts_at>=? AND m.status<>'cancelled' AND ((m.scope_level='chapter' AND (m.scope_area=? OR m.scope_label=?)) OR m.host_id IN (SELECT user_id FROM seats WHERE chapter_id=? AND ends_at IS NULL))", [gmdate('Y-m-d H:i:s', time() - 60 * 86400), (string) $c['code'], (string) $c['name'], $cid]);
    $posts = (int) val('SELECT COUNT(*) FROM chapter_posts WHERE chapter_id=? AND created_at>=?', [$cid, $since30]);
    $refs = (int) val('SELECT COUNT(*) FROM referrals r JOIN chapter_members cm ON cm.user_id=r.referrer_id AND cm.chapter_id=? AND cm.ended_at IS NULL WHERE r.created_at>=?', [$cid, $since90]);
    $inst = $n ? (int) val('SELECT COUNT(DISTINCT cp.user_id) FROM course_progress cp JOIN chapter_members cm ON cm.user_id=cp.user_id AND cm.chapter_id=? AND cm.ended_at IS NULL', [$cid]) : 0;
    $tasks = row("SELECT COUNT(*) n, SUM(status='completed') d FROM tasks WHERE chapter_id=? AND created_at>=?", [$cid, $since90]);
    $mx = [
      'membership' => ofw_pct($n, $cap) ?? 0,
      'leadership' => $lead > 0 ? 100 : 0,
      'participation' => $n ? (int) round(100 * (int) $m['active'] / $n) : 0,
      'growth' => $n ? min(100, (int) round(100 * (int) $m['newer'] / max(1, (int) ceil($n * 0.2)))) : 0,     // one in five members new in 90 days counts as full growth
      'meetings' => min(100, $meet * 50),                                                                       // two meetings in 60 days counts as full
      'activity' => min(100, $posts * 25),
      'referrals' => min(100, $refs * 20),
      'institute' => $n ? (int) round(100 * $inst / $n) : 0,
      'reporting' => (int) $tasks['n'] ? (int) round(100 * (int) $tasks['d'] / (int) $tasks['n']) : ($lead ? 50 : 0),
    ];
    $score = (int) round(array_sum($mx) / count($mx));
    $silent = (int) $m['active'] === 0 && $meet === 0 && $posts === 0;
    $cat = $silent ? 'inactive' : ($score >= 75 ? 'thriving' : ($score >= 55 ? 'functional' : ($score >= 35 ? 'developing' : 'intervention')));
    if ($n < 30 && in_array($cat, ['thriving', 'functional'], true)) $cat = 'developing';      // D03: a chapter needs at least 30 members
    $labels = ['membership' => 'grow membership towards ' . $cap, 'leadership' => 'appoint a chapter lead', 'participation' => 'bring members back into the chapter', 'growth' => 'invite new members',
      'meetings' => 'hold a chapter meeting', 'activity' => 'post chapter activities', 'referrals' => 'encourage referrals', 'institute' => 'encourage Institute enrolment', 'reporting' => 'complete chapter tasks'];
    asort($mx); $weak = array_slice(array_keys($mx), 0, 2); ksort($mx);
    if ($n < 30 && !in_array('membership', $weak, true)) $weak = ['membership', $weak[0]];
    $labels['membership'] = $n < 30 ? 'reach the minimum of 30 members (' . (30 - $n) . ' more)' : $labels['membership'];
    $out[] = ['id' => $cid, 'code' => $c['code'], 'name' => $c['name'], 'network' => $c['network'], 'country_code' => $c['country_code'], 'state_region' => $c['state_region'], 'lga' => $c['lga'],
      'members' => $n, 'capacity' => $cap, 'score' => $score, 'category' => $cat, 'metrics' => $mx, 'action' => 'Suggested: ' . implode(' and ', array_map(fn($k) => $labels[$k], $weak)) . '.'];
  }
  return $out;
}
const OFW_CH_CATS = ['thriving' => 'Thriving', 'functional' => 'Functional', 'developing' => 'Developing', 'intervention' => 'Needs intervention', 'inactive' => 'Inactive'];

/* ---- 29. retention ---- */
function ofw_retention(string $by = 'country'): array {
  $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400); $col = $by === 'network' ? 'u.network' : 'u.country_code';
  $rows = rows("SELECT $col k, COUNT(*) total, SUM(u.last_seen_at>=?) active, SUM(u.last_seen_at IS NULL) never,
      SUM(EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL)) leaders,
      SUM(EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL) AND u.last_seen_at>=?) leaders_active
    FROM users u WHERE u.status='active' AND u.role IN ('member','envoy') GROUP BY $col ORDER BY total DESC", [$since, $since]);
  return array_map(fn($r) => ['key' => $r['k'], 'name' => $by === 'country' ? country_name((string) $r['k']) : $r['k'], 'total' => (int) $r['total'], 'active' => (int) $r['active'], 'never' => (int) $r['never'],
    'rate' => ofw_pct((int) $r['active'], (int) $r['total']), 'leaders' => (int) $r['leaders'], 'leaders_active' => (int) $r['leaders_active'], 'leader_rate' => ofw_pct((int) $r['leaders_active'], (int) $r['leaders'])], $rows);
}
function ofw_retention_by_level(): array {
  $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400); $out = [];
  foreach (rows("SELECT p.level, COUNT(DISTINCT s.user_id) n, COUNT(DISTINCT CASE WHEN u.last_seen_at>=? THEN s.user_id END) a FROM seats s JOIN positions p ON p.code=s.position_code JOIN users u ON u.id=s.user_id
      WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0 GROUP BY p.level ORDER BY MIN(p.rank_no)", [$since]) as $r)
    $out[] = ['level' => $r['level'], 'leaders' => (int) $r['n'], 'active' => (int) $r['a'], 'rate' => ofw_pct((int) $r['a'], (int) $r['n'])];
  return $out;
}
/** People who have gone quiet: not seen for 30 days, or never signed in two weeks after joining. */
function ofw_quiet_sql(): string { return "u.status='active' AND u.role IN ('member','envoy') AND ((u.last_seen_at IS NOT NULL AND u.last_seen_at<?) OR (u.last_seen_at IS NULL AND u.created_at<?))"; }
function ofw_quiet_params(): array { return [gmdate('Y-m-d H:i:s', time() - 30 * 86400), gmdate('Y-m-d H:i:s', time() - 14 * 86400)]; }
function ofw_reengage(int $limit = 80): int {
  $n = 0;
  foreach (rows('SELECT u.id, u.first_name, u.last_seen_at, EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL) leader FROM users u WHERE ' . ofw_quiet_sql() .
      ' AND NOT EXISTS (SELECT 1 FROM engagement_nudges e WHERE e.user_id=u.id AND e.sent_at>?) ORDER BY u.last_seen_at IS NULL, u.last_seen_at LIMIT ' . (int) $limit, array_merge(ofw_quiet_params(), [gmdate('Y-m-d H:i:s', time() - 30 * 86400)])) as $u) {
    $lead = (int) $u['leader'] === 1;
    $nextCourse = (int) val('SELECT COUNT(*) FROM course_progress WHERE user_id=?', [(int) $u['id']]) === 0;
    $title = $lead ? $u['first_name'] . ', your team is waiting for you' : 'We miss you, ' . $u['first_name'];
    $body = $lead ? 'Your leaders and members are on WDOS. Open your dashboard to see your reports, tasks and who needs you this week.'
      : ($nextCourse ? 'Your chapter is growing. Come back to WDOS, meet your chapter and start your first free development course.' : 'Your chapter is waiting. Come back to WDOS to see what is happening and continue your course.');
    notify((int) $u['id'], 'reminder', $title, $body, $lead ? '#/' : '#/chapter');
    q('INSERT INTO engagement_nudges (user_id,kind,sent_at) VALUES (?,?,?)', [(int) $u['id'], $lead ? 'leader' : 'member', now()]); $n++;
  }
  return $n;
}

/* ---- 36. quality and compliance ---- */
function ofw_quality(): array {
  $today = ofw_today(); $d14 = gmdate('Y-m-d H:i:s', time() - 14 * 86400); $pol = ofw_leader_policies(); $polN = count($pol);
  $seats = ofw_serving_seats();
  $notAccepted = array_values(array_filter($seats, fn($s) => !$s['accepted_at'] && $s['starts_at'] < $d14));
  $noKit = array_values(array_filter($seats, fn($s) => !$s['kit_sent_at']));
  $noOrient = array_values(array_filter($seats, fn($s) => !ofw_orientation_done((int) $s['user_id']) && $s['starts_at'] < $d14));
  $unack = $polN ? (int) val("SELECT COUNT(DISTINCT s.user_id) FROM seats s JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0 AND (SELECT COUNT(*) FROM policy_acks a JOIN policies p ON p.id=a.policy_id AND p.version=a.version AND p.active=1 WHERE a.user_id=s.user_id)<?", [$polN]) : 0;
  $positions = array_column(rows("SELECT DISTINCT s.position_code FROM seats s WHERE s.ends_at IS NULL"), 'position_code');
  $jdMissing = array_values(array_filter($positions, fn($p) => !val("SELECT 1 FROM policies WHERE code=? AND active=1", ['jd:' . $p])));
  $q = fn(string $sql, array $p = []) => (int) (val($sql, $p) ?? 0);
  return [
    'items' => [
      ['key' => 'kits', 'label' => 'Leaders who have not had their leadership kit', 'n' => count($noKit), 'link' => '#/readiness'],
      ['key' => 'acceptance', 'label' => 'Leaders who have not accepted their appointment (14 days or more)', 'n' => count($notAccepted), 'link' => '#/readiness?stage=appointed'],
      ['key' => 'orientation', 'label' => 'Leaders who have not completed orientation (14 days or more)', 'n' => count($noOrient), 'link' => '#/readiness'],
      ['key' => 'policies', 'label' => 'Leaders who have not acknowledged every WODDI policy', 'n' => $unack, 'link' => '#/quality/policies'],
      ['key' => 'jd', 'label' => 'Leadership roles with no job description written yet', 'n' => count($jdMissing), 'link' => '#/quality/policies', 'list' => $jdMissing],
      ['key' => 'reports', 'label' => 'Leader reports overdue', 'n' => $q("SELECT COUNT(*) FROM report_instances WHERE submitted_at IS NULL AND due_on<? AND (is_nil=0 OR is_nil IS NULL)", [$today]), 'link' => '#/reporting'],
      ['key' => 'evaluation', 'label' => 'Programmes completed without an evaluation (14 days or more)', 'n' => $q("SELECT COUNT(*) FROM programmes WHERE status='completed' AND completed_at<?", [$d14]), 'link' => '#/programmes?status=completed'],
      ['key' => 'accounting', 'label' => 'Money released and not yet accounted for (30 days or more)', 'n' => $q("SELECT COUNT(*) FROM resource_requests WHERE status='disbursed' AND disbursed_at<?", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]), 'link' => '#/finance'],
      ['key' => 'impact', 'label' => 'Impact figures waiting for HQ verification', 'n' => $q('SELECT COUNT(*) FROM programme_impact WHERE verified_at IS NULL'), 'link' => '#/impact'],
      ['key' => 'letters', 'label' => 'Official letters waiting for approval', 'n' => $q("SELECT COUNT(*) FROM letters WHERE status='pending'"), 'link' => '#/letters'],
      ['key' => 'translations', 'label' => 'Machine translations of announcements not yet checked by a person', 'n' => $q("SELECT COUNT(*) FROM announcement_texts WHERE lang<>'en' AND reviewed_at IS NULL"), 'link' => '#/quality/translations'],
      ['key' => 'mail', 'label' => 'Emails that failed and were not resolved', 'n' => $q("SELECT COUNT(*) FROM mail_outbox WHERE status='failed' AND resolved_at IS NULL"), 'link' => '#/quality/delivery'],
      ['key' => 'actions', 'label' => 'Corrective actions open', 'n' => $q("SELECT COUNT(*) FROM corrective_actions WHERE status='open'"), 'link' => '#/quality'],
      ['key' => 'actions_overdue', 'label' => 'Corrective actions overdue', 'n' => $q("SELECT COUNT(*) FROM corrective_actions WHERE status='open' AND due_on IS NOT NULL AND due_on<?", [$today]), 'link' => '#/quality'],
    ],
  ];
}

/* ---- 37. impact ---- */
function ofw_impact(int $year): array {
  $from = "$year-01-01"; $to = ($year + 1) . '-01-01';
  $ver = []; $rep = [];
  foreach (rows("SELECT i.indicator, SUM(CASE WHEN i.verified_at IS NOT NULL THEN i.value ELSE 0 END) v, SUM(CASE WHEN i.verified_at IS NULL THEN i.value ELSE 0 END) r FROM programme_impact i JOIN programmes p ON p.id=i.programme_id WHERE p.year=? GROUP BY i.indicator", [$year]) as $r) { $ver[$r['indicator']] = (int) $r['v']; $rep[$r['indicator']] = (int) $r['r']; }
  $byCountry = rows("SELECT p.country_code, SUM(i.value) v FROM programme_impact i JOIN programmes p ON p.id=i.programme_id WHERE p.year=? AND i.verified_at IS NOT NULL GROUP BY p.country_code ORDER BY v DESC", [$year]);
  return [
    'year' => $year,
    'verified' => array_map(fn($k, $l) => ['key' => $k, 'label' => $l, 'verified' => $ver[$k] ?? 0, 'waiting' => $rep[$k] ?? 0], array_keys(OFW_INDICATORS), OFW_INDICATORS),
    'from_records' => [
      ['label' => 'Programmes delivered (completed or evaluated)', 'n' => (int) val("SELECT COUNT(*) FROM programmes WHERE status IN ('completed','evaluated') AND year=?", [$year])],
      ['label' => 'Programme participants who attended', 'n' => (int) val('SELECT COUNT(*) FROM programme_people pp JOIN programmes p ON p.id=pp.programme_id WHERE pp.attended=1 AND p.year=?', [$year])],
      ['label' => 'Chapters established', 'n' => (int) val('SELECT COUNT(*) FROM chapters WHERE activated_at>=? AND activated_at<?', [$from, $to])],
      ['label' => 'Women and young people who joined the networks', 'n' => (int) val("SELECT COUNT(*) FROM users WHERE role='member' AND created_at>=? AND created_at<?", [$from, $to])],
      ['label' => 'Development course certificates issued', 'n' => (int) val('SELECT COUNT(*) FROM certificates WHERE revoked_at IS NULL AND issued_at>=? AND issued_at<?', [$from, $to])],
      ['label' => 'Institute alumni (graduated or certified)', 'n' => (int) val("SELECT COUNT(*) FROM cohort_people WHERE stage IN ('graduated','certified') AND updated_at>=? AND updated_at<?", [$from, $to])],
    ],
    'leader_reported' => (int) val('SELECT COALESCE(SUM(people_reached),0) FROM activity_records WHERE happened_at>=? AND happened_at<?', [$from, $to]),
    'by_country' => array_map(fn($r) => ['code' => $r['country_code'], 'name' => country_name((string) $r['country_code']), 'value' => (int) $r['v']], $byCountry),
  ];
}

/* ---- 26. country programmes: two HQ-approved programmes per region a year, and monthly engagement ---- */
function ofw_country_plans(int $year): array {
  $out = []; $months = $year === (int) gmdate('Y') ? (int) gmdate('n') : 12;
  foreach (lm_countries() as $c) {
    $cc = $c['code']; if (!st_africa($cc)) continue;
    $regionsLed = array_values(array_unique(array_filter(array_column(rows("SELECT u.state_region FROM seats s JOIN users u ON u.id=s.user_id JOIN positions p ON p.code=s.position_code WHERE s.ends_at IS NULL AND u.country_code=? AND p.level IN ('state_region','lga','community_cluster','chapter') AND u.state_region<>''", [$cc]), 'state_region'))));
    $hasLeaders = (int) val('SELECT COUNT(*) FROM seats s JOIN org_units o ON o.id=s.org_unit_id WHERE s.ends_at IS NULL AND o.country_code=?', [$cc]);
    if (!$hasLeaders) continue;
    $byRegion = []; foreach (rows('SELECT state_region, COUNT(*) n FROM programmes WHERE country_code=? AND year=? AND status IN ' . OFW_PROG_LIVE . ' GROUP BY state_region', [$cc, $year]) as $r) $byRegion[(string) $r['state_region']] = (int) $r['n'];
    $met = count(array_filter($regionsLed, fn($r) => ($byRegion[$r] ?? 0) >= 2));
    $sub = (int) val("SELECT COUNT(*) FROM programmes WHERE country_code=? AND year=? AND status<>'draft'", [$cc, $year]);
    $engaged = (int) val("SELECT COUNT(DISTINCT m) FROM (SELECT DATE_FORMAT(m.starts_at,'%Y-%m') m FROM meetings m JOIN org_units o ON o.id=m.org_unit_id WHERE o.country_code=? AND YEAR(m.starts_at)=? AND m.status<>'cancelled'
        UNION SELECT DATE_FORMAT(a.happened_at,'%Y-%m') FROM activity_records a JOIN org_units o ON o.id=a.org_unit_id WHERE o.country_code=? AND YEAR(a.happened_at)=?) x", [$cc, $year, $cc, $year]);
    $out[] = ['code' => $cc, 'name' => $c['name'], 'regions_led' => count($regionsLed), 'regions_met' => $met, 'programmes_live' => array_sum($byRegion), 'country_level' => $byRegion[''] ?? 0,
      'plan_submitted' => $sub > 0, 'submitted' => $sub, 'pending' => (int) val("SELECT COUNT(*) FROM programmes WHERE country_code=? AND year=? AND status='submitted'", [$cc, $year]),
      'months_engaged' => $engaged, 'months_so_far' => $months, 'regions' => array_map(fn($r) => ['name' => $r, 'approved' => $byRegion[$r] ?? 0], $regionsLed)];
  }
  usort($out, fn($a, $b) => [$b['programmes_live'], $a['name']] <=> [$a['programmes_live'], $b['name']]);
  return $out;
}

/* ---- 40 and the register: the Founder's weighted 80% framework ---- */
const OFW_FRAMEWORK = [
  'membership' => ['Membership and onboarding', 10, 95],
  'leadership' => ['Leadership and geographical expansion', 15, 90],
  'chapters' => ['Chapter management', 10, 90],
  'tasks' => ['Tasks and accountability', 10, 90],
  'reporting' => ['Reporting and analytics', 10, 95],
  'communication' => ['Communication and meetings', 10, 90],
  'programmes' => ['Programme and country operations', 15, 85],
  'engagement' => ['Institute and volunteer engagement', 8, 85],
  'documentation' => ['Documentation and correspondence', 5, 90],
  'governance' => ['Governance, compliance and support', 7, 70],
];
function ofw_register(): array { static $r = null; if ($r === null) $r = json_decode((string) file_get_contents(__DIR__ . '/fw_register.json'), true) ?: []; return $r; }
function ofw_register_state(): array {
  $acc = []; foreach (rows("SELECT k, v FROM app_settings WHERE k LIKE 'fwacc:%'") as $r) $acc[substr($r['k'], 6)] = json_decode((string) $r['v'], true);
  $areas = []; $byFw = [];
  foreach (ofw_register() as $a) {
    $items = [];
    foreach ($a['items'] as $i => $it) {
      $key = $a['no'] . '.' . ($i + 1); $val = ['completed' => 1, 'partial' => 0.5, 'development' => 0.25, 'not_started' => 0][$it['status']] ?? 0;
      $autoW = ['full' => 1, 'partial' => 0.6, 'manual' => 0][$it['automation']] ?? 0;
      $byFw[$a['framework']][] = $val * $autoW;
      $items[] = $it + ['key' => $key, 'accepted' => $acc[$key] ?? null];
    }
    $areas[] = ['no' => $a['no'], 'title' => $a['title'], 'framework' => $a['framework'], 'new' => $a['no'] >= 24, 'items' => $items];
  }
  $fw = []; $total = 0; $target = 0;
  foreach (OFW_FRAMEWORK as $k => [$label, $w, $t]) {
    $cov = isset($byFw[$k]) && $byFw[$k] ? (int) round(100 * array_sum($byFw[$k]) / count($byFw[$k])) : 0;
    $fw[] = ['key' => $k, 'label' => $label, 'weight' => $w, 'target' => $t, 'coverage' => $cov]; $total += $w * $cov / 100; $target += $w * $t / 100;
  }
  return ['areas' => $areas, 'framework' => $fw, 'weighted' => round($total, 1), 'weighted_target' => round($target, 2), 'goal' => 80];
}

/* ---- 38. command centre and the morning briefing ---- */
function ofw_command(): array {
  $today = ofw_today(); $since30 = gmdate('Y-m-d H:i:s', time() - 30 * 86400); $yr = (int) gmdate('Y');
  $pres = rows("SELECT DISTINCT o.country_code c FROM seats s JOIN org_units o ON o.id=s.org_unit_id JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0 AND o.country_code<>''
    UNION SELECT COALESCE(e.country_code,u.country_code) FROM users u LEFT JOIN envoys e ON e.user_id=u.id WHERE u.role='envoy' AND u.status='active' AND u.is_demo=0 AND COALESCE(e.country_code,u.country_code)<>''");
  $world = 197;      // the Founder's own measure of the world (review of 2 Dec 2026: "28 / 197")
  $cs = ofw_seat_count('africa', 'country', ''); $ss = ofw_seat_count('africa', 'state_region', '');
  $cov = ofw_pct($cs['filled'] + $ss['filled'], $cs['seats'] + $ss['seats']) ?? 0;
  $health = ofw_chapter_health(); $op = count(array_filter($health, fn($c) => in_array($c['category'], ['functional', 'thriving'], true)));
  $intervene = count(array_filter($health, fn($c) => in_array($c['category'], ['intervention', 'inactive'], true)));
  $active = (int) val("SELECT COUNT(*) FROM users WHERE status='active' AND role IN ('member','envoy') AND last_seen_at>=?", [$since30]);
  $tg = array_map('ofw_target_shape', rows("SELECT * FROM targets WHERE status='active' ORDER BY due_on"));
  $withPct = array_values(array_filter($tg, fn($t) => $t['pct'] !== null));
  $tgPct = $withPct ? (int) round(array_sum(array_column($withPct, 'pct')) / count($withPct)) : null;
  $reg = ofw_register_state();
  $leaders = (int) val("SELECT COUNT(DISTINCT s.user_id) FROM seats s JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0");
  $leadersActive = (int) val("SELECT COUNT(DISTINCT s.user_id) FROM seats s JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0 AND u.last_seen_at>=?", [$since30]);
  $rep = row("SELECT COUNT(*) n, SUM(submitted_at IS NOT NULL AND on_time=1) ok FROM report_instances WHERE due_on>=? AND due_on<=?", [gmdate('Y-m-d', time() - 90 * 86400), $today]);
  $plans = ofw_country_plans($yr); $need = array_sum(array_map(fn($c) => 2 * max(1, $c['regions_led']), $plans)); $have = array_sum(array_column($plans, 'programmes_live'));
  $vacant = ($cs['seats'] - $cs['filled']) + ($ss['seats'] - $ss['filled']);
  return [
    'as_of' => now(),
    'kpis' => [
      ['key' => 'countries', 'label' => 'Countries activated', 'value' => count($pres), 'of' => $world, 'note' => 'An official leader or a WODDI Envoy is there, out of the 197 countries in the world'],
      ['key' => 'coverage', 'label' => 'Leadership coverage', 'value' => $cov, 'unit' => '%', 'note' => 'Africa, country and state seats filled'],
      ['key' => 'chapters', 'label' => 'Operational chapters', 'value' => $op, 'of' => count($health), 'note' => 'Functional or thriving'],
      ['key' => 'members', 'label' => 'Active members', 'value' => $active, 'note' => 'Signed in within 30 days'],
      ['key' => 'targets', 'label' => 'Strategic target achievement', 'value' => $tgPct, 'unit' => '%', 'note' => $tgPct === null ? 'Set the target numbers to measure this' : count($withPct) . ' targets measured'],
      ['key' => 'wdos', 'label' => 'WDOS operational coverage', 'value' => $reg['weighted'], 'unit' => '%', 'note' => 'Weighted framework, goal 80%. Self-assessed until management accepts each item'],
    ],
    'attention' => [
      ['label' => 'Outstanding leadership appointments (Africa, country and state seats)', 'n' => $vacant, 'link' => '#/hq/seat-tracker'],
      ['label' => 'Programme approvals pending', 'n' => (int) val("SELECT COUNT(*) FROM programmes WHERE status='submitted'"), 'link' => '#/programmes?status=submitted'],
      ['label' => 'Resource requests waiting for a decision', 'n' => (int) val("SELECT COUNT(*) FROM resource_requests WHERE status='submitted'"), 'link' => '#/finance'],
      ['label' => 'Chapters needing intervention or inactive', 'n' => $intervene, 'link' => '#/chapter-health'],
      ['label' => 'Overdue strategic deliverables', 'n' => count(array_filter($tg, fn($t) => $t['state'] === 'overdue')), 'link' => '#/targets'],
      ['label' => 'Targets at risk', 'n' => count(array_filter($tg, fn($t) => $t['state'] === 'at_risk')), 'link' => '#/targets'],
      ['label' => 'Official letters waiting for approval', 'n' => (int) val("SELECT COUNT(*) FROM letters WHERE status='pending'"), 'link' => '#/letters'],
      ['label' => 'Leaders inactive for 30 days or never signed in', 'n' => $leaders - $leadersActive, 'link' => '#/readiness?stage=inactive'],
    ],
    'performance' => [
      ['label' => 'Leadership expansion', 'value' => $cov],
      ['label' => 'Programme implementation', 'value' => ofw_pct($have, $need) ?? 0, 'note' => "$have of $need programmes expected this year"],
      ['label' => 'Volunteer leader engagement', 'value' => ofw_pct($leadersActive, $leaders) ?? 0],
      ['label' => 'Reporting compliance', 'value' => ofw_pct((int) $rep['ok'], (int) $rep['n']) ?? 0, 'note' => 'Reports on time, last 90 days'],
    ],
    'targets' => array_slice($tg, 0, 8),
    'briefing' => ($b = row('SELECT made_on, body FROM briefings ORDER BY made_on DESC LIMIT 1')) ? ['made_on' => $b['made_on']] + (json_decode((string) $b['body'], true) ?: []) : null,
  ];
}
/** The morning briefing: achievements since yesterday, matters outstanding, emerging risks and decisions waiting. */
function ofw_briefing(): array {
  $c = ofw_command(); $y = gmdate('Y-m-d H:i:s', time() - 86400); $q = fn(string $s, array $p = []) => (int) (val($s, $p) ?? 0);
  $ach = array_values(array_filter([
    ($n = $q("SELECT COUNT(*) FROM seats WHERE starts_at>=?", [$y])) ? "$n new leadership " . ($n === 1 ? 'seat' : 'seats') . ' filled' : null,
    ($n = $q("SELECT COUNT(*) FROM users WHERE role='member' AND created_at>=?", [$y])) ? "$n new " . ($n === 1 ? 'member' : 'members') . ' joined' : null,
    ($n = $q("SELECT COUNT(*) FROM chapters WHERE activated_at>=?", [$y])) ? "$n " . ($n === 1 ? 'chapter' : 'chapters') . ' opened' : null,
    ($n = $q("SELECT COUNT(*) FROM programmes WHERE status IN ('completed','evaluated') AND completed_at>=?", [$y])) ? "$n " . ($n === 1 ? 'programme' : 'programmes') . ' completed' : null,
    ($n = $q("SELECT COUNT(*) FROM report_instances WHERE submitted_at>=?", [$y])) ? "$n leader " . ($n === 1 ? 'report' : 'reports') . ' submitted' : null,
  ]));
  $out = array_values(array_filter(array_map(fn($a) => $a['n'] ? $a['label'] . ': ' . $a['n'] : null, $c['attention'])));
  $risks = array_values(array_filter(array_merge(
    array_map(fn($t) => $t['title'] . ' is ' . ($t['state'] === 'overdue' ? 'past its deadline' : 'at risk') . ($t['pct'] !== null ? ' (' . $t['pct'] . '% achieved)' : ''), array_filter($c['targets'], fn($t) => in_array($t['state'], ['overdue', 'at_risk'], true))),
    [($n = $q("SELECT COUNT(*) FROM mail_outbox WHERE status='failed' AND created_at>=?", [$y])) ? "$n emails failed yesterday" : null])));
  $dec = array_values(array_filter([
    ($n = $q("SELECT COUNT(*) FROM programmes WHERE status='submitted'")) ? "$n programme " . ($n === 1 ? 'proposal' : 'proposals') . ' to approve' : null,
    ($n = $q("SELECT COUNT(*) FROM resource_requests WHERE status='submitted'")) ? "$n resource " . ($n === 1 ? 'request' : 'requests') . ' to decide' : null,
    ($n = $q("SELECT COUNT(*) FROM letters WHERE status='pending'")) ? "$n official " . ($n === 1 ? 'letter' : 'letters') . ' to approve' : null,
    ($n = $q("SELECT COUNT(*) FROM activations WHERE status='submitted'")) ? "$n leadership " . ($n === 1 ? 'candidate' : 'candidates') . ' to decide' : null,
  ]));
  return ['kpis' => $c['kpis'], 'achievements' => $ach, 'outstanding' => $out, 'risks' => $risks, 'decisions' => $dec];
}
function ofw_briefing_send(bool $force = false): int {
  $day = ofw_today();
  if (!$force && val('SELECT 1 FROM briefings WHERE made_on=?', [$day])) return 0;
  $b = ofw_briefing();
  try { q('INSERT INTO briefings (made_on,body,created_at) VALUES (?,?,?)', [$day, json_encode($b), now()]); }
  catch (PDOException $e) { if (!$force) return 0; q('UPDATE briefings SET body=? WHERE made_on=?', [json_encode($b), $day]); }
  $to = array_filter(array_map('intval', explode(',', setting('briefing_to', '')))); if (!$to && ($o = owner_id())) $to = [$o];
  $html = '<p>' . implode(' · ', array_map(fn($k) => htmlspecialchars($k['label'] . ': ' . ($k['value'] ?? 'not set') . ($k['unit'] ?? '') . (isset($k['of']) ? ' of ' . $k['of'] : '')), $b['kpis'])) . '</p>';
  foreach (['achievements' => 'Since yesterday', 'outstanding' => 'Outstanding matters', 'risks' => 'Emerging risks', 'decisions' => 'Decisions waiting for you'] as $k => $h)
    $html .= '<h3 style="margin:18px 0 6px">' . $h . '</h3>' . ($b[$k] ? '<ul>' . implode('', array_map(fn($x) => '<li>' . htmlspecialchars($x) . '</li>', $b[$k])) . '</ul>' : '<p style="color:#666">Nothing.</p>');
  $n = 0;
  foreach ($to as $uid) { $u = row("SELECT id, email, first_name FROM users WHERE id=? AND status='active' AND role IN ('hq_admin','super_admin')", [$uid]); if (!$u) continue;
    notify((int) $u['id'], 'digest', 'Your WDOS morning briefing', count($b['decisions']) . ' decisions waiting, ' . count($b['risks']) . ' risks.', '#/command');
    if (mail_configured()) mail_queue((string) $u['email'], (string) $u['first_name'], 'WDOS morning briefing, ' . gmdate('j M Y'), mail_wrap('Good morning', $html, 'Open the command centre', app_origin() . '/#/command'));
    $n++; }
  q('UPDATE briefings SET sent_to=? WHERE made_on=?', [$n, $day]);
  return $n;
}

/* ---- 39. the operational assistant: questions answered from WDOS records, never guessed ---- */
const OFW_QUESTIONS = [
  'targets_unmet' => ['Which countries or targets have not met their leadership targets?', ['target', 'targets', 'not met', 'behind', 'unmet', 'leadership target']],
  'coordinators_inactive' => ['Which State Coordinators have not activated their dashboards?', ['state coordinator', 'coordinators', 'activated', 'dashboard', 'not signed', 'never signed']],
  'chapters_inactive' => ['Which chapters have been inactive for the last 30 days?', ['chapter', 'chapters', 'inactive', 'dormant', 'quiet']],
  'deliverables_week' => ['What are the outstanding deliverables for this week?', ['deliverable', 'this week', 'due', 'outstanding', 'deadline']],
  'no_plans' => ['Which countries are yet to submit their annual programme plans?', ['plan', 'plans', 'annual', 'programme plan', 'submit']],
  'leaders_inactive' => ['Which leaders have been inactive for 30 days?', ['leader', 'leaders', 'inactive', 'not active', 'disengaged']],
  'pending_approvals' => ['What is waiting for HQ approval?', ['approval', 'approve', 'pending', 'waiting']],
  'overdue_reports' => ['Which leaders have overdue reports?', ['report', 'reports', 'overdue', 'late']],
  'vacant_country' => ['Which countries have no Country Representative?', ['vacant', 'no country', 'country representative', 'country lead', 'empty seat']],
  'followups' => ['Which stakeholder follow-ups are due?', ['stakeholder', 'partner', 'follow up', 'follow-up', 'partnership']],
  'impact' => ['What impact has WODDI recorded this year?', ['impact', 'beneficiar', 'empowered', 'reached', 'trained']],
];
function ofw_ask(string $q): array {
  $ql = mb_strtolower($q); $best = null; $bs = 0;
  foreach (OFW_QUESTIONS as $k => [$label, $words]) { $s = 0; foreach ($words as $w) if (str_contains($ql, $w)) $s += mb_strlen($w); if ($s > $bs) { $bs = $s; $best = $k; } }
  if (!$best) return ['understood' => null, 'answer' => 'I can only answer from WDOS records, and I did not recognise that question. Pick one of the questions below or reword it.', 'rows' => [], 'cols' => []];
  return ['understood' => OFW_QUESTIONS[$best][0], 'key' => $best] + ofw_answer($best);
}
function ofw_answer(string $k): array {
  $today = ofw_today(); $since30 = gmdate('Y-m-d H:i:s', time() - 30 * 86400); $yr = (int) gmdate('Y');
  switch ($k) {
    case 'targets_unmet':
      $r = array_values(array_filter(array_map('ofw_target_shape', rows("SELECT * FROM targets WHERE status='active' ORDER BY due_on")), fn($t) => $t['state'] !== 'achieved'));
      return ['answer' => count($r) . ' targets are not yet met.', 'cols' => ['Target', 'Achieved', 'Outstanding', 'Due', 'State'], 'rows' => array_map(fn($t) => [$t['title'], $t['pct'] === null ? 'Not measured' : $t['pct'] . '%', $t['outstanding'] ?? '', $t['due_on'], str_replace('_', ' ', $t['state'])], $r), 'link' => '#/targets'];
    case 'coordinators_inactive':
      $r = ofw_serving_seats("s.position_code IN ('state_coordinator','assistant_state_coordinator') AND (u.last_seen_at IS NULL OR u.last_seen_at<?)", [$since30]);
      return ['answer' => count($r) . ' State Coordinators or Assistants have never signed in or have not signed in for 30 days.', 'cols' => ['Leader', 'Seat', 'Network', 'Last seen'], 'rows' => array_map(fn($s) => [$s['first_name'] . ' ' . $s['last_name'], ofw_seat_title($s), $s['network'], $s['last_seen_at'] ?: 'Never'], $r), 'link' => '#/readiness'];
    case 'chapters_inactive':
      $r = array_values(array_filter(ofw_chapter_health(), fn($c) => $c['category'] === 'inactive'));
      return ['answer' => count($r) . ' chapters had no member sign-in, meeting or activity in the last 30 days.', 'cols' => ['Chapter', 'Place', 'Members'], 'rows' => array_map(fn($c) => [$c['name'], trim($c['state_region'] . ', ' . country_name($c['country_code']), ', '), $c['members']], $r), 'link' => '#/chapter-health'];
    case 'deliverables_week':
      $end = gmdate('Y-m-d', strtotime($today) + 7 * 86400); $rows = [];
      foreach (rows("SELECT t.title, t.due_on, u.first_name, u.last_name FROM tasks t JOIN users u ON u.id=t.assignee_id WHERE t.status IN " . TASK_OPEN . " AND t.due_on IS NOT NULL AND t.due_on<=? ORDER BY t.due_on LIMIT 200", [$end]) as $t) $rows[] = ['Task', $t['title'], $t['first_name'] . ' ' . $t['last_name'], $t['due_on']];
      foreach (rows("SELECT i.title, i.due_on, p.name FROM programme_items i JOIN programmes p ON p.id=i.programme_id WHERE i.done_at IS NULL AND i.due_on IS NOT NULL AND i.due_on<=? ORDER BY i.due_on", [$end]) as $t) $rows[] = ['Programme step', $t['title'], $t['name'], $t['due_on']];
      foreach (rows("SELECT title, due_on FROM targets WHERE status='active' AND due_on<=?", [$end]) as $t) $rows[] = ['Strategic target', $t['title'], '', $t['due_on']];
      foreach (rows("SELECT r.unit_label, r.due_on, u.first_name, u.last_name FROM report_instances r JOIN users u ON u.id=r.owner_id WHERE r.submitted_at IS NULL AND r.due_on<=? AND (r.is_nil=0 OR r.is_nil IS NULL) ORDER BY r.due_on LIMIT 200", [$end]) as $t) $rows[] = ['Report', $t['unit_label'], $t['first_name'] . ' ' . $t['last_name'], $t['due_on']];
      usort($rows, fn($a, $b) => strcmp((string) $a[3], (string) $b[3]));
      return ['answer' => count($rows) . ' deliverables are due by ' . $end . ' or already overdue.', 'cols' => ['Kind', 'What', 'Who', 'Due'], 'rows' => $rows, 'link' => '#/command'];
    case 'no_plans':
      $r = array_values(array_filter(ofw_country_plans($yr), fn($c) => !$c['plan_submitted']));
      return ['answer' => count($r) . " countries with leaders have not submitted any programme for $yr.", 'cols' => ['Country', 'Regions with leaders'], 'rows' => array_map(fn($c) => [$c['name'], $c['regions_led']], $r), 'link' => '#/programmes/countries'];
    case 'leaders_inactive':
      $r = ofw_serving_seats('(u.last_seen_at IS NULL OR u.last_seen_at<?)', [$since30]);
      return ['answer' => count($r) . ' serving leaders have never signed in or have not signed in for 30 days.', 'cols' => ['Leader', 'Seat', 'Last seen'], 'rows' => array_map(fn($s) => [$s['first_name'] . ' ' . $s['last_name'], ofw_seat_title($s), $s['last_seen_at'] ?: 'Never'], $r), 'link' => '#/readiness?stage=inactive'];
    case 'pending_approvals':
      $rows = [];
      foreach (rows("SELECT name, country_code, submitted_at FROM programmes WHERE status='submitted'") as $p) $rows[] = ['Programme', $p['name'], country_name($p['country_code']), $p['submitted_at']];
      foreach (rows("SELECT title, amount, currency, requested_at FROM resource_requests WHERE status='submitted'") as $p) $rows[] = ['Resource request', $p['title'] . ' (' . $p['currency'] . ' ' . number_format((float) $p['amount']) . ')', '', $p['requested_at']];
      foreach (rows("SELECT subject, created_at FROM letters WHERE status='pending'") as $p) $rows[] = ['Letter', $p['subject'], '', $p['created_at']];
      foreach (rows("SELECT a.id, u.first_name, u.last_name, a.submitted_at FROM activations a JOIN users u ON u.id=a.user_id WHERE a.status='submitted'") as $p) $rows[] = ['Leadership candidate', $p['first_name'] . ' ' . $p['last_name'], '', $p['submitted_at']];
      return ['answer' => count($rows) . ' items are waiting for HQ.', 'cols' => ['Kind', 'What', 'Where', 'Since'], 'rows' => $rows, 'link' => '#/command'];
    case 'overdue_reports':
      $r = rows("SELECT u.first_name, u.last_name, r.unit_label, r.due_on FROM report_instances r JOIN users u ON u.id=r.owner_id WHERE r.submitted_at IS NULL AND r.due_on<? AND (r.is_nil=0 OR r.is_nil IS NULL) ORDER BY r.due_on LIMIT 300", [$today]);
      return ['answer' => count($r) . ' reports are overdue.', 'cols' => ['Leader', 'Report for', 'Was due'], 'rows' => array_map(fn($x) => [$x['first_name'] . ' ' . $x['last_name'], $x['unit_label'], $x['due_on']], $r), 'link' => '#/reporting'];
    case 'vacant_country':
      $rows = [];
      foreach (ofw_coverage()['countries'] as $cc => $c) foreach (['WGMN', 'WNNN'] as $n) { $v = $c[$n]['country'] ?? null; if ($v && $v['filled'] === 0 && ($c[$n]['state_region']['filled'] ?? 0) > 0) $rows[] = [$c['name'], $n, 'No country-level leader, ' . $c[$n]['state_region']['filled'] . ' state leaders']; }
      return ['answer' => count($rows) . ' country seats are empty where WODDI already has state leaders.', 'cols' => ['Country', 'Network', 'Note'], 'rows' => $rows, 'link' => '#/hq/seat-tracker'];
    case 'followups':
      $r = rows("SELECT s.name, s.next_follow_up, u.first_name, u.last_name FROM stakeholders s JOIN users u ON u.id=s.owner_id WHERE s.archived_at IS NULL AND s.next_follow_up IS NOT NULL AND s.next_follow_up<=? ORDER BY s.next_follow_up", [gmdate('Y-m-d', strtotime($today) + 7 * 86400)]);
      return ['answer' => count($r) . ' stakeholder follow-ups are due within a week or overdue.', 'cols' => ['Stakeholder', 'Due', 'Who follows up'], 'rows' => array_map(fn($x) => [$x['name'], $x['next_follow_up'], $x['first_name'] . ' ' . $x['last_name']], $r), 'link' => '#/stakeholders'];
    case 'impact':
      $i = ofw_impact($yr);
      return ['answer' => "Impact recorded for $yr. Verified figures count only after HQ checks them.", 'cols' => ['Indicator', 'Verified', 'Waiting for verification'], 'rows' => array_merge(array_map(fn($x) => [$x['label'], $x['verified'], $x['waiting']], $i['verified']), array_map(fn($x) => [$x['label'], $x['n'], ''], $i['from_records'])), 'link' => '#/impact'];
  }
  return ['answer' => '', 'cols' => [], 'rows' => []];
}

/* ---- 33. failed notifications and scheduled alerts ---- */
function ofw_delivery_watch(array &$done): void {
  // an email that failed three times reaches her inside WDOS instead, and is marked resolved
  $n = 0;
  foreach (rows("SELECT id, to_email, subject FROM mail_outbox WHERE status='failed' AND resolved_at IS NULL ORDER BY id LIMIT 100") as $m) {
    $u = row("SELECT id FROM users WHERE email=? AND status='active'", [$m['to_email']]);
    if ($u) notify((int) $u['id'], 'account', mb_substr('We could not email you: ' . $m['subject'], 0, 150), 'The email did not reach your inbox, so it is here instead. Check that your email address in Settings is correct.', '#/notifications');
    q('UPDATE mail_outbox SET resolved_at=?, resolved_how=? WHERE id=?', [now(), $u ? 'in_app' : 'no_account', (int) $m['id']]); $n++;
  }
  if ($n) $done['mail_failures_resolved'] = $n;
}
function ofw_alert_status(): array {
  $d = hq_today(); $out = [];
  if (function_exists('insp_week')) { $w = insp_week($d); $out[] = ['label' => 'Weekly inspiration (Mondays, 07:00 Lagos)', 'sent' => $w >= 1 ? (bool) setting('sent_weekly_' . $w, '') : null, 'when' => $w >= 1 ? setting('sent_weekly_' . $w, '') : '']; }
  if (function_exists('insp_month')) { $m = insp_month($d); $out[] = ['label' => 'Monthly leadership inspiration (first Wednesday)', 'sent' => $m >= 1 ? (bool) setting('sent_monthly_' . $m, '') : null, 'when' => $m >= 1 ? setting('sent_monthly_' . $m, '') : '']; }
  foreach (['birthdays' => 'Birthday greetings', 'hq_digest' => 'HQ morning summary', 'ofw_briefing' => 'Founder morning briefing'] as $job => $label)
    $out[] = ['label' => $label . ' (daily)', 'sent' => (bool) val('SELECT 1 FROM cron_runs WHERE job=? AND ran_on=?', [$job, gmdate('Y-m-d')]), 'when' => (string) val('SELECT ran_at FROM cron_runs WHERE job=? AND ran_on=?', [$job, gmdate('Y-m-d')])];
  return $out;
}

/* ---- the daily and five-minute jobs ---- */
function ofw_automations(array &$done): void {
  try {
    ofw_seed_targets(); ofw_seed_policies();
    ofw_coverage();          // refreshed in the background every 15 minutes, so the pages open at once
    ofw_delivery_watch($done);
    // leadership kits go out by themselves to leaders appointed from this release on; older seats are sent by HQ from Readiness
    $since = setting('kit_auto_since', ''); if ($since === '') { $since = now(); set_setting('kit_auto_since', $since); }
    foreach (ofw_serving_seats('s.kit_sent_at IS NULL AND s.starts_at>=?', [$since]) as $s) { ofw_send_kit($s, 0); $done['kits'] = ($done['kits'] ?? 0) + 1; }
    if (setting('ofw_kits_all', '') === 'pending' && ($o = owner_id())) {
      $batch = ofw_serving_seats('s.kit_sent_at IS NULL'); $n = 0;
      foreach (array_slice($batch, 0, 60) as $s) { ofw_send_kit($s, $o); $n++; }
      $ids = array_map('intval', array_column(rows("SELECT id FROM letters WHERE kind='appointment' AND status='pending' AND created_by=? ORDER BY id LIMIT 200", [$o]), 'id'));
      foreach ($ids as $lid) if (q("UPDATE letters SET status='approved', approved_by=?, approved_at=? WHERE id=? AND status='pending'", [$o, now(), $lid])->rowCount() === 1) ofw_letter_send($lid);
      if ($n || $ids) { log_activity($o, null, 'kits_sent_all', "$n kits, " . count($ids) . " appointment letters approved and sent, on the owner's instruction of 3 Dec 2026"); $done['kits_all'] = "$n kits, " . count($ids) . ' letters'; }
      if (count($batch) <= 60 && !(int) val("SELECT COUNT(*) FROM letters WHERE kind='appointment' AND status='pending' AND created_by=?", [$o])) set_setting('ofw_kits_all', 'done ' . now());
    }
    $hour = (int) hq_today()->format('G');
    if ($hour >= 7) { $r = cron_once('ofw_briefing', fn() => ofw_briefing_send() . ' briefings'); if ($r !== null) $done['briefing'] = $r; }
    $r = cron_once('ofw_daily', function () {
      $out = [];
      // stakeholder follow-ups due today, to whoever follows up
      foreach (rows('SELECT id, name, owner_id FROM stakeholders WHERE archived_at IS NULL AND next_follow_up=?', [ofw_today()]) as $s) notify((int) $s['owner_id'], 'reminder', 'Follow up today: ' . $s['name'], 'Your follow-up with this stakeholder is due today. Record what happened in WDOS.', '#/stakeholders/' . $s['id']);
      // corrective actions due or overdue, at most once a week each
      foreach (rows("SELECT id, subject, owner_id FROM corrective_actions WHERE status='open' AND due_on IS NOT NULL AND due_on<=?", [gmdate('Y-m-d', time() + 2 * 86400)]) as $a)
        if (claim_send('ca_' . $a['id'] . '_' . gmdate('oW'))) notify((int) $a['owner_id'], 'reminder', 'Corrective action due: ' . $a['subject'], 'Please complete it and record what you did in WDOS.', '#/my-role');
      // programme checklist steps due tomorrow
      foreach (rows('SELECT i.title, i.owner_id, p.id pid, p.name FROM programme_items i JOIN programmes p ON p.id=i.programme_id WHERE i.done_at IS NULL AND i.owner_id IS NOT NULL AND i.due_on=?', [gmdate('Y-m-d', strtotime(ofw_today()) + 86400)]) as $i)
        notify((int) $i['owner_id'], 'reminder', 'Due tomorrow: ' . $i['title'], $i['name'], '#/programmes/' . $i['pid']);
      // re-engagement and monthly recognition, once HQ has switched them on
      if (setting('ofw_reengage_on', '') === '1') $out[] = ofw_reengage() . ' re-engaged';
      if (setting('ofw_recognise_on', '') === '1' && (int) gmdate('j') === 1 && claim_send('recognise_' . gmdate('Y-m'))) {
        $ids = array_map('intval', array_column(rows("SELECT DISTINCT s.user_id FROM seats s JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active'"), 'user_id'));
        $k = lm_kpis($ids, 30); uasort($k, fn($a, $b) => $b['score'] <=> $a['score']);
        foreach (array_slice(array_keys(array_filter($k, fn($x) => $x['score'] > 0)), 0, 10) as $uid) notify($uid, 'celebration', 'Recognised by WODDI HQ this month', 'Your work last month placed you among the most active and reliable leaders in WDOS. Thank you.', '#/leadmap/board');
        $out[] = 'recognition sent';
      }
      return implode(', ', $out) ?: 'done';
    });
    if ($r !== null) $done['ofw_daily'] = $r;
  } catch (Throwable $e) { error_log('[wdos] ofw_automations: ' . $e->getMessage()); }
}
