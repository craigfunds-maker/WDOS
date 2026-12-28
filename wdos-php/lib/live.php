<?php
declare(strict_types=1);
/* v109.121 (Azeez, 18 Dec 2026): WDOS Live routes. The functions are in live_fns.php. Three groups:
 *   /hq/live...     HQ schedules, edits, cancels, reads attendance and sends the minutes (HQ logins with the Tasks area)
 *   /live/...       a signed-in person's own meetings (dashboard countdown, minutes in her language)
 *   /live/r/CODE... the room: anyone with the link and passcode, signed in or not. Each person in the room holds a token
 *                   (header X-Live: "pid.token"); the server checks it on every call and decides what she may do. */

function live_hq(): array { $u = require_user(); if (!is_hq($u) || !hq_can($u, 'tasks')) fail(403, 'Only WODDI HQ schedules WDOS Live meetings.', 'forbidden'); return $u; }

/** Meetings at the same time that share people with this one: the same host, or an audience in common. HQ-only meetings
 *  never overlap another HQ meeting (Azeez: HQ staff meetings without overlapping). */
function live_clashes(array $f, int $hostId, int $exceptId = 0): array {
  $mine = array_filter(explode(',', $f['audience']));
  $out = [];
  foreach (rows("SELECT * FROM live_meetings WHERE status IN ('scheduled','live') AND id<>? AND starts_at<? AND ends_at>?", [$exceptId, $f['ends_at'], $f['starts_at']]) as $o) {
    $theirs = live_aud($o); $common = array_values(array_intersect($mine, $theirs));
    if (($f['country_code'] ?? '') !== '' && $o['country_code'] !== '' && $f['country_code'] !== $o['country_code']) $common = array_values(array_intersect($common, ['hq']));      // v109.122: two countries' meetings share no leaders
    if ((int) $o['host_id'] === $hostId || $common)
      $out[] = ['id' => (int) $o['id'], 'title' => $o['title'], 'starts_at' => $o['starts_at'] . 'Z', 'ends_at' => $o['ends_at'] . 'Z',
        'why' => $common ? 'Same people invited: ' . implode(', ', array_map(fn($k) => LIVE_AUD[$k], $common)) : 'Same host'];
  }
  return $out;
}
function live_save_guests(int $mid, array $emails): void {
  q('DELETE FROM live_guest_invites WHERE meeting_id=?', [$mid]);
  foreach ($emails as $e) {
    $known = row("SELECT first_name FROM users WHERE email=? AND status='active'", [$e]);
    q('INSERT INTO live_guest_invites (meeting_id,email,name) VALUES (?,?,?)', [$mid, $e, $known ? (string) $known['first_name'] : '']);
  }
}
function live_create(array $u, bool $instant): array {
  $f = live_form($u, $instant); $b = body();
  if (!$instant && strtotime($f['starts_at'] . ' UTC') < time() - 300) fail(422, 'The start time has passed. Choose a time from now on, or use Start now.', 'past');
  if (!$instant && empty($b['force']) && ($c = live_clashes($f, (int) $u['id']))) fail(409, 'Another WDOS Live meeting for the same people is at that time.', 'clash', ['clashes' => $c]);
  $guests = $f['_guests']; unset($f['_guests']);
  $code = live_new_code(); $pass = (string) random_int(100000, 999999);
  $id = ins('INSERT INTO live_meetings (code,passcode,kind,title,agenda,starts_at,ends_at,host_id,audience,country_code,instant,waiting_room,allow_guests,mute_on_entry,ai_minutes,settings,status,created_at)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$code, $pass, $f['kind'], $f['title'], $f['agenda'], $f['starts_at'], $f['ends_at'], (int) $u['id'], $f['audience'], $f['country_code'],
    $instant ? 1 : 0, $f['waiting_room'], $f['allow_guests'], $f['mute_on_entry'], $f['ai_minutes'], json_encode(LIVE_SETTING_DEFAULTS), 'scheduled', now()]);
  live_save_guests($id, $guests);
  $m = live_get($id);
  if (is_string($b['flier'] ?? null) && $b['flier'] !== '') { live_store_flier($m, (string) $b['flier']); $m = live_get($id); }
  log_activity((int) $u['id'], null, 'live_scheduled', $m['title']);
  live_invite($m);
  return $m;
}

/* ---- HQ ------------------------------------------------------------------------------------------------------------------ */
route('GET', '/hq/live', function () {
  $u = live_hq(); $tab = (string) ($_GET['tab'] ?? 'upcoming');
  $where = match ($tab) { 'past' => "status IN ('ended','cancelled')", 'hq' => "audience='hq'", default => "status IN ('scheduled','live')" };
  $order = $tab === 'past' ? 'starts_at DESC' : 'starts_at';
  $list = array_map(function ($m) use ($u) { $s = live_shape($m, $u);
    $s['attended'] = (int) val('SELECT COUNT(DISTINCT participant_id) FROM live_attendance WHERE meeting_id=?', [(int) $m['id']]); return $s; },
    rows("SELECT * FROM live_meetings WHERE $where ORDER BY $order LIMIT 200"));
  return ['meetings' => $list, 'audiences' => LIVE_AUD, 'relay' => live_sfu_on(), 'ai' => (int) (class_exists('Ai') && Ai::enabled()) === 1 && (policy('live_ai_minutes') ?: 'on') === 'on' && (!function_exists('priv_switch') || priv_switch('ai_minutes', '')), 'recording_on' => !function_exists('priv_switch') || priv_switch('recording', '')];
});
route('POST', '/hq/live', function () { $u = live_hq(); $m = live_create($u, false); return ['meeting' => live_shape($m, $u)]; });
route('POST', '/hq/live/instant', function () { $u = live_hq(); $m = live_create($u, true); return ['meeting' => live_shape($m, $u)]; });
route('POST', '/hq/live/check', function () {      // the form asks before saving: is anything else on at that time?
  $u = live_hq(); $f = live_form($u, false); return ['clashes' => live_clashes($f, (int) $u['id'], (int) (body()['id'] ?? 0)), 'invited' => live_invited_count(['audience' => $f['audience'], 'country_code' => $f['country_code'], 'host_id' => (int) $u['id']])];
});
route('GET', '/hq/live/(\d+)', function ($id) {
  $u = live_hq(); $m = live_get((int) $id); $att = live_attendance((int) $id);
  [$w, $p] = live_aud_where($m); $came = array_flip(array_filter(array_map(fn($a) => $a['user_id'], $att)));
  $invited = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'title' => live_title((int) $r['id']), 'country' => $r['country_code'], 'attended' => isset($came[(int) $r['id']])],
    rows("SELECT u.id, u.first_name, u.last_name, u.country_code FROM users u WHERE u.status='active' AND $w ORDER BY u.first_name LIMIT 3000", $p));
  $tr = (int) val('SELECT COUNT(*) FROM live_transcript WHERE meeting_id=?', [(int) $id]);
  return ['meeting' => live_shape($m, $u), 'attendance' => $att, 'invited' => $invited, 'transcript_lines' => $tr,
    'minutes' => $m['minutes_md'], 'minutes_note' => $m['minutes_note'], 'minutes_sent' => (int) $m['minutes_sent'],
    'chat' => array_map(fn($e) => ['name' => $e['nm'] ?: 'Someone', 'text' => (string) (json_decode((string) $e['body'], true)['text'] ?? ''), 'at' => $e['created_at'] . 'Z'],
      rows("SELECT e.body, e.created_at, p.name nm FROM live_events e LEFT JOIN live_participants p ON p.id=e.from_pid WHERE e.meeting_id=? AND e.kind='chat' AND e.to_pid IS NULL ORDER BY e.id LIMIT 500", [(int) $id]))];
});
route('POST', '/hq/live/(\d+)', function ($id) {      // edit: everyone invited is told of the change
  $u = live_hq(); $m = live_get((int) $id);
  if (!in_array($m['status'], ['scheduled'], true)) fail(409, 'Only a meeting that has not started can be changed.', 'started');
  $f = live_form($u, false); $b = body(); $guests = $f['_guests']; unset($f['_guests']);
  if (empty($b['force']) && ($c = live_clashes($f, (int) $m['host_id'], (int) $id))) fail(409, 'Another WDOS Live meeting for the same people is at that time.', 'clash', ['clashes' => $c]);
  $moved = $f['starts_at'] !== $m['starts_at'];
  q('UPDATE live_meetings SET kind=?, title=?, agenda=?, starts_at=?, ends_at=?, audience=?, country_code=?, waiting_room=?, allow_guests=?, mute_on_entry=?, ai_minutes=? WHERE id=?',
    [$f['kind'], $f['title'], $f['agenda'], $f['starts_at'], $f['ends_at'], $f['audience'], $f['country_code'], $f['waiting_room'], $f['allow_guests'], $f['mute_on_entry'], $f['ai_minutes'], (int) $id]);
  live_save_guests((int) $id, $guests);
  if (is_string($b['flier'] ?? null) && $b['flier'] !== '') live_store_flier(live_get((int) $id), (string) $b['flier']);
  $m = live_get((int) $id);
  if ($moved) q("DELETE FROM app_settings WHERE k LIKE ?", ['live\\_%\\_' . (int) $id]);      // the countdown starts again for the new time
  $at = strtotime($m['starts_at'] . ' UTC');
  live_tell($m, ($moved ? 'WDOS Live new time: ' : 'WDOS Live update: ') . mb_substr($m['title'], 0, 120), fn($tz) => ($moved ? 'The meeting has moved to ' : 'The meeting details were updated. It is on ') . tz_when($at, $tz, true, true) . '. See your WDOS dashboard.', true, true);
  return ['meeting' => live_shape($m, $u)];
});
route('POST', '/hq/live/(\d+)/cancel', function ($id) {
  $u = live_hq(); $m = live_get((int) $id);
  if ($m['status'] !== 'scheduled') fail(409, 'Only a meeting that has not started can be cancelled. End it from the room instead.', 'started');
  q("UPDATE live_meetings SET status='cancelled', minutes_status='none' WHERE id=?", [(int) $id]);
  $why = str_in('reason', 300);
  live_tell($m, 'WDOS Live cancelled: ' . mb_substr($m['title'], 0, 120), fn($tz) => 'The meeting set for ' . tz_when(strtotime($m['starts_at'] . ' UTC'), $tz, true, true) . ' is cancelled.' . ($why !== '' ? ' ' . $why : ''), true, true, 'Open WDOS');
  return ['ok' => true];
});
route('POST', '/hq/live/(\d+)/flier', function ($id) { live_hq(); $m = live_get((int) $id); live_store_flier($m, (string) (body()['flier'] ?? '')); return ['flier' => live_flier_url(live_get((int) $id))]; });
route('POST', '/hq/live/(\d+)/minutes', function ($id) {
  // HQ corrects the minutes and sends them again, or asks the AI to write them again from the transcript
  $u = live_hq(); $m = live_get((int) $id);
  if ($m['status'] !== 'ended') fail(409, 'The minutes are written when the meeting ends.', 'not_ended');
  $b = body();
  if (!empty($b['redo'])) { q("UPDATE live_meetings SET minutes_status='pending' WHERE id=?", [(int) $id]); $r = live_finish((int) $id); return ['ok' => true, 'result' => $r, 'meeting' => live_shape(live_get((int) $id), $u), 'minutes' => live_get((int) $id)['minutes_md']]; }
  $md = trim((string) ($b['md'] ?? '')); if (mb_strlen($md) < 20) fail(422, 'The minutes are empty.', 'empty');
  q("UPDATE live_meetings SET minutes_md=?, minutes_note='', minutes_status='ready', minutes_at=? WHERE id=?", [mb_substr($md, 0, 200000), now(), (int) $id]);
  q('DELETE FROM live_minutes_texts WHERE meeting_id=?', [(int) $id]);
  [$w, $p] = live_aud_where($m);
  $langs = array_map(fn($r) => (string) $r['lang'], rows("SELECT DISTINCT u.lang FROM users u WHERE u.status='active' AND (u.id=? OR $w)", array_merge([(int) $m['host_id']], $p)));
  live_translate_minutes((int) $id, $md, array_slice(array_values(array_diff($langs, ['en', ''])), 0, 5));
  $r = !empty($b['send']) ? live_finish((int) $id, true) : 'saved';
  return ['ok' => true, 'result' => $r];
});
route('GET', '/hq/live/(\d+)/attendance\.csv', function ($id) {
  live_hq(); $m = live_get((int) $id);
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="attendance-' . $m['code'] . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['Name', 'Role', 'Email (guests)', 'WDOS account', 'First joined (UTC)', 'Last left (UTC)', 'Minutes in the meeting', 'Times joined']);
  foreach (live_attendance((int) $id) as $a) fputcsv($o, [$a['name'], $a['title'], $a['user_id'] ? '' : $a['email'], $a['user_id'] ? 'Yes' : 'Guest', substr($a['first_in'], 0, 19), substr($a['last_out'], 0, 19), (string) round($a['seconds'] / 60, 1), (string) $a['times']]);
  fclose($o); exit;
});

/* ---- a person's own meetings --------------------------------------------------------------------------------------------- */
function live_mine(array $u, int $pastDays = 30): array {
  $out = [];
  foreach (rows("SELECT * FROM live_meetings WHERE status<>'cancelled' AND ends_at>? ORDER BY starts_at LIMIT 300", [gmdate('Y-m-d H:i:s', time() - $pastDays * 86400)]) as $m) {
    $came = (bool) val('SELECT 1 FROM live_participants WHERE meeting_id=? AND user_id=? AND first_joined_at IS NOT NULL', [(int) $m['id'], (int) $u['id']]);
    if (!$came && !live_is_invited($u, $m)) continue;
    $s = live_shape($m, $u); $s['attended'] = $came; $out[] = $s;
  }
  return $out;
}
route('GET', '/live/mine', function () {
  $u = require_user(); $all = live_mine($u);
  $soon = array_values(array_filter($all, fn($m) => in_array($m['status'], ['scheduled', 'live'], true)));
  $past = array_reverse(array_values(array_filter($all, fn($m) => $m['status'] === 'ended')));
  return ['upcoming' => $soon, 'past' => $past, 'can_schedule' => is_hq($u) && hq_can($u, 'tasks'), 'relay' => live_sfu_on()];
});
route('GET', '/live/(\d+)', function ($id) {
  $u = require_user(); $m = live_get((int) $id);
  $came = (bool) val('SELECT 1 FROM live_participants WHERE meeting_id=? AND user_id=? AND first_joined_at IS NOT NULL', [(int) $id, (int) $u['id']]);
  if (!$came && !live_is_invited($u, $m) && !live_can_manage($u, $m)) fail(403, 'This meeting is not one you were invited to.', 'forbidden');
  $s = live_shape($m, $u); $s['attended'] = $came;
  if ($m['minutes_status'] === 'ready' && !is_hq($u) && function_exists('eng_event')) eng_event('minutes', (int) $id, (int) $u['id'], 'seen');      // v109.124: she opened the minutes
  return ['meeting' => $s, 'minutes' => $m['minutes_status'] === 'ready' ? live_minutes_in((int) $id, (string) ($u['lang'] ?? 'en')) : null];
});

/* v109.136: the minutes as a PDF in WODDI's colours with the round logo, for everyone who may read them (her own language when
   it was translated), with the full transcript printed at the end unless the host switched that off. */
route('GET', '/live/(\d+)/minutes\.pdf', function ($id) {
  $u = require_user(); $m = live_get((int) $id);
  $came = (bool) val('SELECT 1 FROM live_participants WHERE meeting_id=? AND user_id=? AND first_joined_at IS NOT NULL', [(int) $id, (int) $u['id']]);
  if (!$came && !live_is_invited($u, $m) && !live_can_manage($u, $m)) fail(403, 'This meeting is not one you were invited to.', 'forbidden');
  if ($m['minutes_status'] !== 'ready') fail(409, 'The minutes are not ready yet.', 'not_ready');
  $lang = in_array((string) ($_GET['lang'] ?? ''), ['en', 'fr', 'pt', 'ar', 'sw'], true) ? (string) $_GET['lang'] : (string) ($u['lang'] ?? 'en');
  if (!is_hq($u) && function_exists('eng_event')) eng_event('minutes', (int) $id, (int) $u['id'], 'seen');
  live_minutes_pdf($m, live_minutes_in((int) $id, $lang))->output('WDOS-minutes-' . preg_replace('/[^A-Za-z0-9]+/', '-', mb_substr($m['title'], 0, 60)) . '.pdf');
});

/* ---- the room ------------------------------------------------------------------------------------------------------------ */
function live_open_state(array $m): string {
  if ($m['status'] === 'cancelled') return 'cancelled';
  if ($m['status'] === 'ended') return 'ended';
  if ($m['status'] === 'live') return 'open';
  return strtotime($m['starts_at'] . ' UTC') - time() > LIVE_OPEN_EARLY ? 'early' : 'open';
}
function live_room_info(array $m): array {
  $u = current_user(); $mine = $u ? (live_can_manage($u, $m) || live_is_invited($u, $m)) : false;
  return ['code' => $m['code'], 'title' => $m['title'], 'kind' => $m['kind'], 'starts_at' => $m['starts_at'] . 'Z', 'ends_at' => $m['ends_at'] . 'Z', 'host' => live_host_name($m),
    'flier' => live_flier_url($m), 'agenda' => (string) $m['agenda'], 'open' => live_open_state($m), 'opens_at' => gmdate('Y-m-d H:i:s', strtotime($m['starts_at'] . ' UTC') - LIVE_OPEN_EARLY) . 'Z',
    'relay' => live_sfu_on(), 'need_pass' => !$mine, 'guests' => (int) $m['allow_guests'] === 1, 'ai' => live_ai_allowed($m), 'can_record' => live_rec_allowed($m),
    'me' => $u ? ['name' => trim($u['first_name'] . ' ' . $u['last_name']), 'invited' => $mine, 'id' => (int) $u['id']] : null];
}
route('GET', '/live/r/([a-z0-9-]{6,16})', fn($code) => ['room' => live_room_info(live_by_code($code))]);

route('POST', '/live/r/([a-z0-9-]{6,16})/join', function ($code) {
  $m = live_by_code($code); $b = body(); $u = current_user();
  $open = live_open_state($m);
  if ($open === 'cancelled') fail(410, 'This meeting was cancelled.', 'cancelled');
  if ($open === 'ended') fail(410, 'This meeting has ended.', 'ended');
  $manager = $u && live_can_manage($u, $m); $invited = $u && live_is_invited($u, $m);
  if ($open === 'early' && !$manager) fail(409, 'The room opens 30 minutes before the start.', 'early', ['opens_at' => gmdate('Y-m-d H:i:s', strtotime($m['starts_at'] . ' UTC') - LIVE_OPEN_EARLY) . 'Z']);
  if (!$invited && !$manager) {
    throttle('live_pass:' . client_ip(), 30, 600);
    if (!hash_equals((string) $m['passcode'], preg_replace('/\D/', '', (string) ($b['pwd'] ?? '')))) {
      q('INSERT INTO login_attempts (bucket,created_at) VALUES (?,?)', ['live_pass:' . client_ip(), now()]);
      fail(403, 'The passcode is not right. Check the invitation.', 'passcode');
    }
    if (!$u && (int) $m['allow_guests'] !== 1) fail(403, 'This meeting is for WDOS accounts only. Sign in to WDOS to join.', 'accounts_only');
  }
  $name = $u ? trim($u['first_name'] . ' ' . $u['last_name']) : trim(preg_replace('/\s+/', ' ', str_in('name', 80)));
  if (!$u && mb_strlen($name) < 2) fail(422, 'Type your name so the host knows who you are.', 'name');
  $email = $u ? (string) $u['email'] : strtolower(str_in('email', 190)); if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'That email is not right. Leave it empty or correct it.', 'email');
  $device = preg_replace('/[^A-Za-z0-9_-]/', '', str_in('device', 64));
  $p = $u ? row('SELECT * FROM live_participants WHERE meeting_id=? AND user_id=? ORDER BY id DESC LIMIT 1', [(int) $m['id'], (int) $u['id']])
          : ($device !== '' ? row('SELECT * FROM live_participants WHERE meeting_id=? AND user_id IS NULL AND device=? ORDER BY id DESC LIMIT 1', [(int) $m['id'], $device]) : null);
  if ($p && $p['state'] === 'removed') fail(403, 'The host removed you from this meeting.', 'removed');
  $isHost = $u && (int) $m['host_id'] === (int) $u['id'];
  $role = $isHost ? 'host' : ($manager ? 'cohost' : ($p && $p['role'] === 'cohost' ? 'cohost' : 'attendee'));
  if ((int) $m['locked'] === 1 && !in_array($role, ['host', 'cohost'], true) && !($p && $p['state'] === 'in')) fail(423, 'The host has locked this meeting. Nobody new can join.', 'locked');
  $wait = !in_array($role, ['host', 'cohost'], true) && (int) $m['waiting_room'] === 1 && !$invited && !($p && $p['state'] === 'in');
  $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
  if ($p) {
    q('UPDATE live_participants SET token_hash=?, name=?, email=?, role=?, device=?, last_seen_at=?, pub_session=\'\', tracks=\'\' WHERE id=?', [hash('sha256', $token), $name, $email, $role, $device, now(), (int) $p['id']]);
    $pid = (int) $p['id'];
  } else {
    $pid = ins('INSERT INTO live_participants (meeting_id,user_id,name,email,token_hash,device,role,state,last_seen_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
      [(int) $m['id'], $u ? (int) $u['id'] : null, $name, $email, hash('sha256', $token), $device, $role, 'waiting', now(), now()]);
  }
  $p = row('SELECT * FROM live_participants WHERE id=?', [$pid]);
  if ($wait) { q("UPDATE live_participants SET state='waiting', left_at=NULL WHERE id=?", [$pid]); live_event((int) $m['id'], 'sys', $pid, null, ['t' => 'waiting', 'name' => $name]); }
  elseif ($p['state'] !== 'in') live_enter($m, $p);
  else q('UPDATE live_participants SET last_seen_at=? WHERE id=?', [now(), $pid]);
  $m = live_get((int) $m['id']);
  return ['pid' => $pid, 'token' => $pid . '.' . $token, 'state' => $wait ? 'waiting' : 'in', 'role' => $role, 'name' => $name, 'ice' => live_ice(),
    'meeting' => ['id' => (int) $m['id'], 'title' => $m['title'], 'kind' => $m['kind'], 'code' => $m['code'], 'host' => live_host_name($m), 'started_at' => $m['started_at'] ? $m['started_at'] . 'Z' : null,
      'mute_on_entry' => (int) $m['mute_on_entry'] === 1, 'ai' => live_ai_allowed($m), 'can_record' => live_rec_allowed($m), 'relay' => live_sfu_on(),
      'invite' => in_array($role, ['host', 'cohost'], true) ? ['link' => live_link($m), 'passcode' => $m['passcode']] : ['link' => live_link($m, false)]],
    'last_event' => (int) val('SELECT COALESCE(MAX(id),0) FROM live_events WHERE meeting_id=?', [(int) $m['id']])];
});

/** Who is calling, from the X-Live token; the meeting must still be on. */
function live_ctx(string $code, bool $mustBeIn = true): array {
  $m = live_by_code($code); $p = live_me($m);
  if ($p['state'] === 'removed') fail(403, 'The host removed you from this meeting.', 'removed');
  if ($mustBeIn && $p['state'] !== 'in') fail(409, 'Wait for the host to let you in.', 'waiting');
  if ($m['status'] === 'ended' || $m['status'] === 'cancelled') fail(410, 'This meeting has ended.', 'ended');
  return [$m, $p];
}
function live_host_only(array $p): void { if (!live_is_host($p)) fail(403, 'Only the host or a co-host can do that.', 'host_only'); }

route('GET', '/live/r/([a-z0-9-]{6,16})/poll', function ($code) {
  $m = live_by_code($code); $p = live_me($m); $mid = (int) $m['id'];
  if ($m['status'] === 'ended' || $m['status'] === 'cancelled') return ['status' => 'ended', 'minutes' => $m['ai_minutes'] ? 'The minutes will be sent to everyone shortly.' : ''];
  if ($p['state'] === 'removed') return ['status' => 'removed'];
  if ($p['state'] === 'left') return ['status' => 'left'];
  q('UPDATE live_participants SET last_seen_at=? WHERE id=?', [now(), (int) $p['id']]);
  live_sweep($mid);
  if ($p['state'] === 'waiting') return ['status' => 'waiting', 'title' => $m['title']];
  $after = max(0, (int) ($_GET['after'] ?? 0)); $pid = (int) $p['id']; $host = live_is_host($p);
  live_bo_tick($m);      // v109.122: breakout rooms close by themselves when their minute is up
  $myRoom = (int) val('SELECT room FROM live_participants WHERE id=?', [$pid]);
  $ev = array_values(array_filter(array_map(function ($e) { $b = json_decode((string) $e['body'], true) ?: [];
      return ['id' => (int) $e['id'], 'k' => $e['kind'], 'from' => $e['from_pid'] ? (int) $e['from_pid'] : null, 'to' => $e['to_pid'] ? (int) $e['to_pid'] : null, 'at' => $e['created_at'] . 'Z'] + $b; },
    rows("SELECT * FROM live_events WHERE meeting_id=? AND id>? AND kind IN ('chat','react','sys','cmd','cap','poll') AND (to_pid IS NULL OR to_pid=? OR from_pid=?) ORDER BY id LIMIT 300", [$mid, $after, $pid, $pid])),
    // in a breakout room she sees the chat, captions and reactions of her own room (and private ones to her); the host's broadcasts reach every room
    fn($e) => !in_array($e['k'], ['chat', 'cap', 'react'], true) || $e['to'] === $pid || $e['from'] === $pid || (int) ($e['room'] ?? 0) === $myRoom));
  $people = array_map(fn($r) => live_person($r, $host), rows("SELECT * FROM live_participants WHERE meeting_id=? AND state='in' ORDER BY (role='host') DESC, first_joined_at, id", [$mid]));
  $out = ['status' => 'in', 'me' => live_person(row('SELECT * FROM live_participants WHERE id=?', [$pid]), $host), 'people' => $people, 'events' => $ev,
    'settings' => live_settings($m), 'locked' => (int) $m['locked'] === 1, 'rec' => live_rec_state($m), 'started_at' => $m['started_at'] ? $m['started_at'] . 'Z' : null, 'server_now' => now() . 'Z'];
  if ($host) $out['waiting'] = array_map(fn($r) => live_person($r, true), rows("SELECT * FROM live_participants WHERE meeting_id=? AND state='waiting' ORDER BY created_at", [$mid]));
  return $out;
});
route('POST', '/live/r/([a-z0-9-]{6,16})/state', function ($code) {
  [$m, $p] = live_ctx($code); $b = body(); $s = live_settings($m); $host = live_is_host($p);
  $a = !empty($b['a']) ? 1 : 0; $v = !empty($b['v']) ? 1 : 0; $sh = !empty($b['s']) ? 1 : 0;
  if ($a && !$host && (int) $p['audio_on'] === 0 && !(int) $s['unmute'] && !in_array((int) $p['id'], (array) ($s['ok'] ?? []), true)) fail(403, 'The host has not allowed participants to unmute. Raise your hand to ask.', 'no_unmute');
  if ($sh && !$host && $s['share'] !== 'all' && (int) $p['sharing'] === 0) fail(403, 'Only the host can share the screen in this meeting.', 'no_share');
  if ($sh && !(int) $p['sharing']) { $other = val("SELECT name FROM live_participants WHERE meeting_id=? AND sharing=1 AND state='in' AND id<>?", [(int) $m['id'], (int) $p['id']]); if ($other && !$host) fail(409, $other . ' is sharing the screen. Wait until she stops.', 'busy'); }
  $tracks = array_values(array_intersect(is_array($b['tracks'] ?? null) ? array_map('strval', $b['tracks']) : explode(',', (string) $p['tracks']), ['mic', 'cam', 'scr']));
  q('UPDATE live_participants SET audio_on=?, video_on=?, sharing=?, tracks=?, last_seen_at=? WHERE id=?', [$a, $v, $sh, implode(',', $tracks), now(), (int) $p['id']]);
  if ($sh && !(int) $p['sharing'] && $host) q("UPDATE live_participants SET sharing=0 WHERE meeting_id=? AND id<>? AND sharing=1", [(int) $m['id'], (int) $p['id']]);      // a host takes over the screen
  if ($a && in_array((int) $p['id'], (array) ($s['ok'] ?? []), true)) live_set($m, ['ok' => array_values(array_diff((array) $s['ok'], [(int) $p['id']]))]);
  return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/chat', function ($code) {
  [$m, $p] = live_ctx($code); $s = live_settings($m); $host = live_is_host($p);
  $text = trim(str_in('text', 2000)); if ($text === '') fail(422, 'Write a message.', 'empty');
  $to = (int) (body()['to'] ?? 0) ?: null;
  if (!$host) {
    if ($s['chat'] === 'none') fail(403, 'The host has switched off chat.', 'no_chat');
    if ($s['chat'] === 'host' && (!$to || !live_is_host((array) row('SELECT role FROM live_participants WHERE id=?', [$to]) ?: ['role' => '']))) fail(403, 'In this meeting you can chat with the host only.', 'host_chat');
  }
  if ($to && !val("SELECT 1 FROM live_participants WHERE id=? AND meeting_id=? AND state='in'", [$to, (int) $m['id']])) fail(404, 'That person has left.', 'gone');
  throttle('live_chat:' . $p['id'], 20, 30); q('INSERT INTO login_attempts (bucket,created_at) VALUES (?,?)', ['live_chat:' . $p['id'], now()]);
  $id = live_event((int) $m['id'], 'chat', (int) $p['id'], $to, ['text' => $text, 'name' => $p['name'], 'room' => (int) $p['room'], 'to_name' => $to ? (string) val('SELECT name FROM live_participants WHERE id=?', [$to]) : '']);
  return ['id' => $id];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/react', function ($code) {
  [$m, $p] = live_ctx($code); $e = (string) (body()['e'] ?? ''); if (!in_array($e, LIVE_REACTIONS, true)) fail(422, 'Pick a reaction.', 'react');
  live_event((int) $m['id'], 'react', (int) $p['id'], null, ['e' => $e, 'name' => $p['name'], 'room' => (int) $p['room']]); return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/hand', function ($code) {
  [$m, $p] = live_ctx($code); $up = !empty(body()['up']);
  q('UPDATE live_participants SET hand_at=? WHERE id=?', [$up ? now() : null, (int) $p['id']]);
  if ($up) live_event((int) $m['id'], 'sys', (int) $p['id'], null, ['t' => 'hand', 'name' => $p['name']]);
  return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/leave', function ($code) {
  $m = live_by_code($code); $p = live_me($m);
  if (in_array($p['state'], ['in', 'waiting'], true)) live_leave($p);
  // the host leaving hands the meeting to a co-host, or the longest-present account; nobody left with an account ends nothing
  if ($p['role'] === 'host' && $m['status'] === 'live' && !val("SELECT 1 FROM live_participants WHERE meeting_id=? AND state='in' AND role IN ('host','cohost')", [(int) $m['id']])) {
    $n = row("SELECT id, name FROM live_participants WHERE meeting_id=? AND state='in' AND user_id IS NOT NULL ORDER BY first_joined_at LIMIT 1", [(int) $m['id']]);
    if ($n) { q("UPDATE live_participants SET role='cohost' WHERE id=?", [(int) $n['id']]); live_event((int) $m['id'], 'sys', (int) $n['id'], null, ['t' => 'cohost', 'name' => $n['name']]); }
  }
  return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/host', function ($code) {
  [$m, $p] = live_ctx($code); live_host_only($p); $b = body(); $a = (string) ($b['action'] ?? ''); $mid = (int) $m['id'];
  $t = (int) ($b['pid'] ?? 0); $tp = $t ? row('SELECT * FROM live_participants WHERE id=? AND meeting_id=?', [$t, $mid]) : null;
  $need = fn() => $tp ?: fail(404, 'That person is no longer in the meeting.', 'gone');
  $cmd = fn(string $what, ?int $to, array $x = []) => live_event($mid, 'cmd', (int) $p['id'], $to, ['t' => $what, 'by' => $p['name']] + $x);
  switch ($a) {
    case 'admit': $tp = $need(); if ($tp['state'] === 'waiting') { live_enter($m, $tp); $cmd('admitted', $t); } break;
    case 'admit_all': foreach (rows("SELECT * FROM live_participants WHERE meeting_id=? AND state='waiting'", [$mid]) as $w) { live_enter($m, $w); $cmd('admitted', (int) $w['id']); } break;
    case 'deny': $tp = $need(); q("UPDATE live_participants SET state='removed', left_at=? WHERE id=?", [now(), $t]); $cmd('denied', $t); break;
    case 'mute': $tp = $need(); q('UPDATE live_participants SET audio_on=0 WHERE id=?', [$t]); $cmd('mute', $t); break;
    case 'mute_all': q("UPDATE live_participants SET audio_on=0 WHERE meeting_id=? AND state='in' AND role='attendee'", [$mid]); $cmd('mute_all', null, ['unmute' => !empty($b['value'])]); if (empty($b['value'])) live_set($m, ['unmute' => 0]); break;
    case 'ask_unmute': $tp = $need(); $s = live_settings($m); live_set($m, ['ok' => array_values(array_unique(array_merge((array) ($s['ok'] ?? []), [$t])))]); $cmd('ask_unmute', $t); break;
    case 'stop_video': $tp = $need(); q('UPDATE live_participants SET video_on=0 WHERE id=?', [$t]); $cmd('stop_video', $t); break;
    case 'stop_share': $tp = $need(); q('UPDATE live_participants SET sharing=0 WHERE id=?', [$t]); $cmd('stop_share', $t); break;
    case 'lower_hand': $tp = $need(); q('UPDATE live_participants SET hand_at=NULL WHERE id=?', [$t]); $cmd('lower_hand', $t); break;
    case 'lower_all': q('UPDATE live_participants SET hand_at=NULL WHERE meeting_id=?', [$mid]); $cmd('lower_all', null); break;
    case 'remove': $tp = $need(); if ($tp['role'] === 'host') fail(403, 'The host cannot be removed.', 'host');
      live_leave($tp, 'removed'); $cmd('removed', $t); break;
    case 'cohost': case 'uncohost': $tp = $need(); if ($tp['role'] === 'host') fail(403, 'That is the host.', 'host');
      if ($a === 'cohost' && !$tp['user_id']) fail(422, 'A guest without a WDOS account cannot be a co-host.', 'guest');
      q('UPDATE live_participants SET role=? WHERE id=?', [$a === 'cohost' ? 'cohost' : 'attendee', $t]); live_event($mid, 'sys', $t, null, ['t' => $a, 'name' => $tp['name']]); break;
    case 'rename': $tp = $need(); $n = trim(mb_substr((string) ($b['value'] ?? ''), 0, 80)); if (mb_strlen($n) < 2) fail(422, 'Type the new name.', 'name');
      q('UPDATE live_participants SET name=? WHERE id=?', [$n, $t]); live_event($mid, 'sys', $t, null, ['t' => 'renamed', 'name' => $n, 'old' => $tp['name']]); break;
    case 'spotlight': live_set($m, ['spot' => $t]); $cmd('spotlight', null, ['pid' => $t]); break;
    case 'lock': case 'unlock': q('UPDATE live_meetings SET locked=? WHERE id=?', [$a === 'lock' ? 1 : 0, $mid]); live_event($mid, 'sys', (int) $p['id'], null, ['t' => $a, 'name' => $p['name']]); break;
    case 'settings':
      $c = []; $v = is_array($b['value'] ?? null) ? $b['value'] : [];
      if (isset($v['chat']) && in_array($v['chat'], ['all', 'host', 'none'], true)) $c['chat'] = $v['chat'];
      if (isset($v['share']) && in_array($v['share'], ['all', 'host'], true)) $c['share'] = $v['share'];
      if (isset($v['unmute'])) $c['unmute'] = $v['unmute'] ? 1 : 0;
      if (isset($v['rename'])) $c['rename'] = $v['rename'] ? 1 : 0;
      live_set($m, $c); $cmd('settings', null, $c); break;
    case 'end': live_end($m, (int) $p['id']); return ['ok' => true, 'ended' => true];
    default: fail(422, 'Unknown action.', 'action');
  }
  return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/rename', function ($code) {      // her own name, when the host allows it
  [$m, $p] = live_ctx($code); if (!live_is_host($p) && !(int) live_settings($m)['rename']) fail(403, 'The host does not allow renaming.', 'no_rename');
  $n = trim(mb_substr(str_in('name', 80), 0, 80)); if (mb_strlen($n) < 2) fail(422, 'Type your name.', 'name');
  q('UPDATE live_participants SET name=? WHERE id=?', [$n, (int) $p['id']]); live_event((int) $m['id'], 'sys', (int) $p['id'], null, ['t' => 'renamed', 'name' => $n, 'old' => $p['name']]); return ['ok' => true];
});

/* ---- sound and pictures through the Cloudflare relay ---------------------------------------------------------------------- */
function live_relay(array $p): string { if (!live_sfu_on()) fail(503, 'WDOS Live needs the Cloudflare call relay, which is not set up. WODDI HQ can set it up.', 'sfu_off'); if ($p['pub_session'] === '') fail(409, 'Connect first.', 'no_session'); return (string) $p['pub_session']; }
route('POST', '/live/r/([a-z0-9-]{6,16})/relay/session', function ($code) {
  [$m, $p] = live_ctx($code); if (!live_sfu_on()) fail(503, 'WDOS Live needs the Cloudflare call relay, which is not set up. WODDI HQ can set it up.', 'sfu_off');
  [$ok, $d] = live_sfu('POST', '/sessions/new'); if (!$ok || empty($d['sessionId'])) fail(502, 'The call relay did not answer. Try again in a moment.', 'sfu');
  q("UPDATE live_participants SET pub_session=?, tracks='' WHERE id=?", [(string) $d['sessionId'], (int) $p['id']]);
  return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/relay/publish', function ($code) {
  [$m, $p] = live_ctx($code); $sid = live_relay($p); $b = body(); $sdp = (string) ($b['sdp'] ?? '');
  $tr = array_values(array_filter(is_array($b['tracks'] ?? null) ? $b['tracks'] : [], fn($t) => is_array($t) && in_array($t['name'] ?? '', ['mic', 'cam', 'scr'], true) && ($t['mid'] ?? '') !== ''));
  if ($sdp === '' || !$tr) fail(422, 'Nothing to send.', 'bad');
  [$ok, $d] = live_sfu('POST', '/sessions/' . rawurlencode($sid) . '/tracks/new', ['sessionDescription' => ['type' => 'offer', 'sdp' => $sdp], 'tracks' => array_map(fn($t) => ['location' => 'local', 'mid' => (string) $t['mid'], 'trackName' => (string) $t['name']], $tr)]);
  if (!$ok || empty($d['sessionDescription'])) fail(502, 'The call relay did not take your sound or picture. Try again.', 'sfu');
  foreach ((array) ($d['tracks'] ?? []) as $x) if (!empty($x['errorCode'])) fail(502, 'The call relay refused a track: ' . $x['errorCode'], 'sfu');
  $have = array_filter(explode(',', (string) $p['tracks'])); $names = array_values(array_unique(array_merge($have, array_column($tr, 'name'))));
  q('UPDATE live_participants SET tracks=? WHERE id=?', [implode(',', $names), (int) $p['id']]);
  return ['answer' => $d['sessionDescription'], 'tracks' => $names];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/relay/pull', function ($code) {
  [$m, $p] = live_ctx($code); $sid = live_relay($p);
  $want = []; foreach (array_slice(is_array(body()['items'] ?? null) ? body()['items'] : [], 0, 24) as $it) if (is_array($it) && in_array($it['name'] ?? '', ['mic', 'cam', 'scr'], true)) $want[] = [(int) ($it['pid'] ?? 0), (string) $it['name']];
  $remote = []; $back = [];
  foreach ($want as [$pid, $name]) {
    $o = row("SELECT id, pub_session, tracks FROM live_participants WHERE id=? AND meeting_id=? AND state='in' AND pub_session<>''", [$pid, (int) $m['id']]);
    if (!$o || $pid === (int) $p['id'] || !in_array($name, explode(',', (string) $o['tracks']), true)) continue;
    if ((int) val('SELECT room FROM live_participants WHERE id=?', [$pid]) !== (int) $p['room']) continue;      // v109.122: you hear and see your own breakout room only
    $remote[] = ['location' => 'remote', 'sessionId' => (string) $o['pub_session'], 'trackName' => $name]; $back[] = [$pid, $name, (string) $o['pub_session']];
  }
  if (!$remote) return ['tracks' => [], 'offer' => null];
  [$ok, $d] = live_sfu('POST', '/sessions/' . rawurlencode($sid) . '/tracks/new', ['tracks' => $remote]);
  if (!$ok) fail(502, 'The call relay did not answer. Try again in a moment.', 'sfu');
  $tracks = [];
  // Cloudflare answers in the order asked and does not repeat the session: match by position (as the group calls do), and by
  // session and name when it does give them (live test 18 Dec 2026: matching by session alone found nothing)
  foreach (array_values((array) ($d['tracks'] ?? [])) as $i => $x) {
    if (!empty($x['errorCode']) || ($x['mid'] ?? '') === '') continue;
    $hit = null;
    if (!empty($x['sessionId'])) foreach ($back as $bk) if ($bk[2] === $x['sessionId'] && $bk[1] === ($x['trackName'] ?? '')) { $hit = $bk; break; }
    $hit ??= $back[$i] ?? null;
    if ($hit) $tracks[] = ['mid' => (string) $x['mid'], 'pid' => $hit[0], 'name' => $hit[1]];
  }
  if (count($tracks) < count($remote)) error_log('[wdos live] pull matched ' . count($tracks) . ' of ' . count($remote) . ': ' . mb_substr(json_encode(['asked' => array_column($remote, 'trackName'), 'answer' => $d['tracks'] ?? null, 'reneg' => $d['requiresImmediateRenegotiation'] ?? null]), 0, 900));      // observability: a track asked for did not come back
  return ['tracks' => $tracks, 'offer' => !empty($d['requiresImmediateRenegotiation']) ? ($d['sessionDescription'] ?? null) : null];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/relay/answer', function ($code) {
  [$m, $p] = live_ctx($code); $sid = live_relay($p); $sdp = (string) (body()['sdp'] ?? ''); if ($sdp === '') fail(422, 'No answer.', 'bad');
  [$ok] = live_sfu('PUT', '/sessions/' . rawurlencode($sid) . '/renegotiate', ['sessionDescription' => ['type' => 'answer', 'sdp' => $sdp]]);
  if (!$ok) fail(502, 'The call relay did not answer. Try again in a moment.', 'sfu');
  return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/relay/close', function ($code) {
  [$m, $p] = live_ctx($code); $sid = live_relay($p);
  $mids = array_values(array_filter(array_map('strval', is_array(body()['mids'] ?? null) ? body()['mids'] : []), fn($x) => preg_match('/^[0-9A-Za-z_-]{1,12}$/', $x)));
  if ($mids) live_sfu('PUT', '/sessions/' . rawurlencode($sid) . '/tracks/close', ['tracks' => array_map(fn($x) => ['mid' => $x], array_slice($mids, 0, 30)), 'force' => true]);
  return ['ok' => true];
});

/* ---- what was said: her own speech, for live captions and the minutes ----------------------------------------------------- */
route('POST', '/live/r/([a-z0-9-]{6,16})/speech', function ($code) {
  [$m, $p] = live_ctx($code);
  if (!live_ai_allowed($m)) return ['ok' => false, 'reason' => 'off'];
  if ((int) $p['audio_on'] !== 1) return ['ok' => false, 'reason' => 'muted'];
  $bin = base64_decode((string) (body()['audio'] ?? ''), true);
  if ($bin === false || strlen($bin) < 3000 || strlen($bin) > 1600000 || substr($bin, 0, 4) !== 'RIFF') fail(422, 'That sound could not be read.', 'audio');
  throttle('live_speech:' . $p['id'], 40, 60); q('INSERT INTO login_attempts (bucket,created_at) VALUES (?,?)', ['live_speech:' . $p['id'], now()]);
  $r = Ai::transcribe('live_speech', $bin, 'audio/wav', '', ['class' => 'meeting', 'user_id' => $p['user_id'] ? (int) $p['user_id'] : null]);
  $txt = trim((string) ($r['text'] ?? ''));
  // Whisper hears words in silence and noise ("Thank you.", "you"): very short lines alone are dropped
  if (!($r['ok'] ?? false) || $txt === '' || preg_match('/^(thank you\.?|thanks for watching!?|you|\.+|bye\.?)$/i', $txt)) return ['ok' => false, 'reason' => $r['reason'] ?? 'nothing'];
  $at = $m['started_at'] ? max(0, (time() - strtotime($m['started_at'] . ' UTC')) * 1000 - (int) min(60000, max(0, (int) (body()['dur_ms'] ?? 0)))) : 0;
  $room = (int) $p['room']; $label = $p['name'] . ($room ? ' (' . live_bo_name($m, $room) . ')' : '');      // v109.122: the minutes say which breakout room
  q('INSERT INTO live_transcript (meeting_id,participant_id,name,at_ms,text,created_at) VALUES (?,?,?,?,?,?)', [(int) $m['id'], (int) $p['id'], $label, $at, mb_substr($txt, 0, 4000), now()]);
  live_event((int) $m['id'], 'cap', (int) $p['id'], null, ['name' => $p['name'], 'text' => mb_substr($txt, 0, 600), 'room' => $room]);
  return ['ok' => true, 'text' => $txt];
});
