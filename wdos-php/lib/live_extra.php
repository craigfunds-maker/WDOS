<?php
declare(strict_types=1);
/* v109.122 (Azeez, 18 Dec 2026: "include break out room, polls and recording"): the rest of the Zoom tools in WDOS Live.
 *  - Breakout rooms: the host makes rooms, puts people in them (by hand, at random, or lets them choose), opens them, sends a
 *    message to every room, visits any room, and closes them (everyone is brought back after a one-minute countdown). In a room
 *    you hear, see and chat with the people of that room only; captions and the transcript say which room.
 *  - Polls: the host writes a question with answers (one or several may be ticked, names shown or anonymous), launches it, ends
 *    it and shares the results; the results go into the minutes.
 *  - Recording: the host (or a co-host) records; everyone sees "Recording" and is told. Her browser films what the meeting shows
 *    and sends it to WDOS every few seconds, so nothing is lost if her connection drops. The file is kept in the private storage
 *    folder and plays on the meeting page for HQ and the people invited.
 *  - HQ can delete a meeting (a test, or one made by mistake) with everything that belongs to it. */

route('POST', '/live/r/([a-z0-9-]{6,16})/breakout', function ($code) {
  [$m, $p] = live_ctx($code); $b = body(); $a = (string) ($b['action'] ?? ''); $mid = (int) $m['id']; $bo = live_bo($m);
  if ($a === 'choose') {      // a participant picks her room, when the host allows it
    if (!$bo['open'] || !$bo['choose']) fail(403, 'The host has not let participants choose a room.', 'no_choose');
    $room = (int) ($b['room'] ?? 0); if ($room && !in_array($room, array_map(fn($r) => (int) $r['id'], $bo['rooms']), true)) fail(404, 'That room is not open.', 'room');
    q('UPDATE live_participants SET room=? WHERE id=?', [$room, (int) $p['id']]); return ['ok' => true];
  }
  live_host_only($p);
  switch ($a) {
    case 'setup':      // make the rooms and, unless she assigns by hand, share people out
      $n = max(1, min(50, (int) ($b['count'] ?? 2))); $mode = in_array($b['mode'] ?? '', ['auto', 'manual', 'choose'], true) ? $b['mode'] : 'auto';
      $names = is_array($b['names'] ?? null) ? $b['names'] : [];
      $rooms = []; for ($i = 1; $i <= $n; $i++) $rooms[] = ['id' => $i, 'name' => trim(mb_substr((string) ($names[$i - 1] ?? ''), 0, 60)) ?: 'Room ' . $i];
      $plan = [];
      if ($mode === 'auto') { $people = array_map('intval', array_column(rows("SELECT id FROM live_participants WHERE meeting_id=? AND state='in' AND role='attendee' ORDER BY RAND()", [$mid]), 'id'));
        foreach ($people as $i => $pid) $plan[(string) $pid] = $i % $n + 1; }
      $m = live_bo_set($m, ['rooms' => $rooms, 'open' => 0, 'choose' => $mode === 'choose' ? 1 : 0, 'closing_at' => null, 'plan' => $plan]);
      return ['ok' => true, 'bo' => live_bo($m)];
    case 'assign':      // put one person in a room (0: stays in the main room)
      $pid = (int) ($b['pid'] ?? 0); $room = (int) ($b['room'] ?? 0); $plan = $bo['plan']; $plan[(string) $pid] = $room; $m = live_bo_set($m, ['plan' => $plan]);
      if ($bo['open']) { q('UPDATE live_participants SET room=? WHERE id=? AND meeting_id=?', [$room, $pid, $mid]); live_event($mid, 'cmd', (int) $p['id'], $pid, ['t' => 'bo_moved', 'room' => $room, 'name' => $room ? live_bo_name($m, $room) : 'the main room']); }
      return ['ok' => true, 'bo' => live_bo($m)];
    case 'open':
      if (!$bo['rooms']) fail(422, 'Make the rooms first.', 'no_rooms');
      foreach ($bo['plan'] as $pid => $room) q("UPDATE live_participants SET room=? WHERE id=? AND meeting_id=? AND role<>'host'", [(int) $room, (int) $pid, $mid]);
      $m = live_bo_set($m, ['open' => 1, 'closing_at' => null]);
      live_event($mid, 'cmd', (int) $p['id'], null, ['t' => 'bo_open', 'rooms' => $bo['rooms'], 'choose' => $bo['choose']]);
      return ['ok' => true, 'bo' => live_bo($m)];
    case 'message':
      $text = trim(mb_substr((string) ($b['text'] ?? ''), 0, 500)); if ($text === '') fail(422, 'Write the message.', 'empty');
      live_event($mid, 'cmd', (int) $p['id'], null, ['t' => 'bo_msg', 'text' => $text, 'name' => $p['name']]); return ['ok' => true];
    case 'join':      // the host (or a co-host) goes into a room, or back to the main room
      q('UPDATE live_participants SET room=? WHERE id=?', [(int) ($b['room'] ?? 0), (int) $p['id']]); return ['ok' => true];
    case 'close':
      $secs = max(0, min(120, (int) ($b['seconds'] ?? 60)));
      $m = live_bo_set($m, ['closing_at' => gmdate('c', time() + $secs)]);
      live_event($mid, 'cmd', (int) $p['id'], null, ['t' => 'bo_closing', 'seconds' => $secs]);
      if ($secs === 0) live_bo_tick(live_get($mid));
      return ['ok' => true, 'bo' => live_bo(live_get($mid))];
    default: fail(422, 'Unknown action.', 'action');
  }
});
route('GET', '/live/r/([a-z0-9-]{6,16})/breakout', function ($code) {
  [$m, $p] = live_ctx($code); $bo = live_bo($m); $host = live_is_host($p);
  return ['bo' => ['rooms' => $bo['rooms'], 'open' => (int) $bo['open'], 'choose' => (int) $bo['choose'], 'closing_at' => $bo['closing_at']] + ($host ? ['plan' => $bo['plan']] : []),
    'me' => (int) $p['room'], 'people' => array_map(fn($r) => ['pid' => (int) $r['id'], 'name' => $r['name'], 'room' => (int) $r['room'], 'role' => $r['role']], rows("SELECT id, name, room, role FROM live_participants WHERE meeting_id=? AND state='in' ORDER BY name", [(int) $m['id']]))];
});

route('GET', '/live/r/([a-z0-9-]{6,16})/polls', function ($code) {
  [$m, $p] = live_ctx($code); $host = live_is_host($p);
  $w = $host ? '' : " AND (status='open' OR shared=1)";
  return ['polls' => array_map(fn($pl) => live_poll_shape($pl, $host, (int) $p['id']), rows("SELECT * FROM live_polls WHERE meeting_id=?$w ORDER BY id", [(int) $m['id']]))];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/polls', function ($code) {
  [$m, $p] = live_ctx($code); live_host_only($p); $b = body(); $a = (string) ($b['action'] ?? ''); $mid = (int) $m['id'];
  if ($a === 'create') {
    $qn = trim(mb_substr((string) ($b['question'] ?? ''), 0, 400)); if (mb_strlen($qn) < 3) fail(422, 'Write the question.', 'question');
    $opts = array_values(array_filter(array_map(fn($o) => trim(mb_substr((string) $o, 0, 120)), is_array($b['options'] ?? null) ? $b['options'] : []), fn($o) => $o !== ''));
    if (count($opts) < 2) fail(422, 'Give at least two answers.', 'options'); if (count($opts) > 10) fail(422, 'Give ten answers at most.', 'options');
    $id = ins('INSERT INTO live_polls (meeting_id,question,options,multi,anonymous,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)', [$mid, $qn, json_encode($opts, JSON_UNESCAPED_UNICODE), !empty($b['multi']) ? 1 : 0, !empty($b['anonymous']) ? 1 : 0, 'draft', (int) $p['id'], now()]);
    if (!empty($b['launch'])) { q("UPDATE live_polls SET status='open', opened_at=? WHERE id=?", [now(), $id]); live_event($mid, 'poll', (int) $p['id'], null, ['t' => 'open', 'id' => $id, 'question' => $qn]); }
    return ['ok' => true, 'id' => $id];
  }
  $pl = row('SELECT * FROM live_polls WHERE id=? AND meeting_id=?', [(int) ($b['id'] ?? 0), $mid]); if (!$pl) fail(404, 'That poll was not found.', 'not_found');
  switch ($a) {
    case 'launch': if ($pl['status'] === 'open') break; q("UPDATE live_polls SET status='open', opened_at=?, closed_at=NULL WHERE id=?", [now(), (int) $pl['id']]); live_event($mid, 'poll', (int) $p['id'], null, ['t' => 'open', 'id' => (int) $pl['id'], 'question' => $pl['question']]); break;
    case 'end': q("UPDATE live_polls SET status='closed', closed_at=? WHERE id=?", [now(), (int) $pl['id']]); live_event($mid, 'poll', (int) $p['id'], null, ['t' => 'closed', 'id' => (int) $pl['id']]); break;
    case 'share': case 'unshare': q('UPDATE live_polls SET shared=? WHERE id=?', [$a === 'share' ? 1 : 0, (int) $pl['id']]); live_event($mid, 'poll', (int) $p['id'], null, ['t' => $a === 'share' ? 'shared' : 'unshared', 'id' => (int) $pl['id']]); break;
    case 'delete': q('DELETE FROM live_poll_votes WHERE poll_id=?', [(int) $pl['id']]); q('DELETE FROM live_polls WHERE id=?', [(int) $pl['id']]); live_event($mid, 'poll', (int) $p['id'], null, ['t' => 'deleted', 'id' => (int) $pl['id']]); break;
    default: fail(422, 'Unknown action.', 'action');
  }
  return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/polls/(\d+)/vote', function ($code, $id) {
  [$m, $p] = live_ctx($code);
  $pl = row('SELECT * FROM live_polls WHERE id=? AND meeting_id=?', [(int) $id, (int) $m['id']]); if (!$pl) fail(404, 'That poll was not found.', 'not_found');
  if ($pl['status'] !== 'open') fail(409, 'This poll has ended.', 'closed');
  $n = count(json_decode((string) $pl['options'], true) ?: []);
  $ch = array_values(array_unique(array_filter(array_map('intval', is_array(body()['choice'] ?? null) ? body()['choice'] : []), fn($i) => $i >= 0 && $i < $n)));
  if (!$ch) fail(422, 'Choose an answer.', 'choice'); if (!(int) $pl['multi'] && count($ch) > 1) fail(422, 'Choose one answer.', 'choice');
  q('REPLACE INTO live_poll_votes (poll_id,participant_id,choice,created_at) VALUES (?,?,?,?)', [(int) $id, (int) $p['id'], implode(',', $ch), now()]);
  return ['ok' => true, 'poll' => live_poll_shape(row('SELECT * FROM live_polls WHERE id=?', [(int) $id]), live_is_host($p), (int) $p['id'])];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/record', function ($code) {
  [$m, $p] = live_ctx($code); live_host_only($p); $on = !empty(body()['on']); $mid = (int) $m['id']; $cur = live_rec_state($m);
  if ($on) {
    if (!live_rec_allowed($m)) fail(403, 'Recording is switched off for this meeting\'s country in WODDI HQ\'s data protection settings.', 'recording_off');      // v109.126
    $roll = !empty(body()['next_part']) && $cur;      // v109.136: the part reached 18.5 MB; the next part begins at once, with no break in the recording
    if ($cur && !$roll) fail(409, 'The meeting is already being recorded.', 'already');
    if ($roll) q("UPDATE live_recordings SET status='done', ended_at=?, seconds=TIMESTAMPDIFF(SECOND, started_at, ?) WHERE id=?", [now(), now(), $cur['id']]);
    $mime = preg_match('#^(video|audio)/(webm|mp4)(;[a-z0-9=.,\s-]+)?$#i', (string) (body()['mime'] ?? '')) ? (string) body()['mime'] : 'video/webm';
    $part = 1 + (int) val('SELECT COUNT(*) FROM live_recordings WHERE meeting_id=?', [$mid]);
    $rid = ins('INSERT INTO live_recordings (meeting_id,started_by,mime,status,started_at,part_no) VALUES (?,?,?,?,?,?)', [$mid, $p['user_id'] ? (int) $p['user_id'] : null, mb_substr($mime, 0, 60), 'recording', now(), $part]);
    @file_put_contents(live_rec_file($rid), '');
    live_set($m, ['rec' => ['id' => $rid, 'by' => $p['name'], 'at' => $roll ? $cur['at'] : now() . 'Z', 'pid' => (int) $p['id']]]);
    if (!$roll) live_event($mid, 'cmd', (int) $p['id'], null, ['t' => 'rec', 'on' => 1, 'by' => $p['name']]);
    return ['ok' => true, 'id' => $rid, 'part' => $part, 'max_mb' => LIVE_REC_PART_MB];
  }
  if ($cur) {
    q("UPDATE live_recordings SET status='done', ended_at=?, seconds=TIMESTAMPDIFF(SECOND, started_at, ?) WHERE id=?", [now(), now(), $cur['id']]);
    live_set($m, ['rec' => null]); live_event($mid, 'cmd', (int) $p['id'], null, ['t' => 'rec', 'on' => 0, 'by' => $p['name']]);
  }
  return ['ok' => true];
});
route('POST', '/live/r/([a-z0-9-]{6,16})/record/(\d+)/piece', function ($code, $rid) {
  $m = live_by_code($code); $p = live_me($m); live_host_only($p);
  $r = row('SELECT * FROM live_recordings WHERE id=? AND meeting_id=?', [(int) $rid, (int) $m['id']]); if (!$r) fail(404, 'That recording was not found.', 'not_found');
  $seq = (int) ($_GET['seq'] ?? -1); if ($seq !== (int) $r['pieces']) return ['ok' => true, 'skipped' => true, 'next' => (int) $r['pieces']];
  $bin = file_get_contents('php://input') ?: '';
  if ($bin === '' || strlen($bin) > 20 * 1048576) fail(422, 'That piece could not be read.', 'piece');
  if ((int) $r['bytes'] + strlen($bin) > LIVE_REC_MAX_MB * 1048576) fail(413, 'The recording has reached its size limit.', 'too_big');
  if (function_exists('disk_free_space') && ($free = @disk_free_space(live_store_dir())) !== false && $free < 300 * 1048576) fail(507, 'The server is nearly full, so the recording stopped. What was recorded is kept.', 'disk');      // v109.138
  if (@file_put_contents(live_rec_file((int) $rid), $bin, FILE_APPEND | LOCK_EX) !== strlen($bin)) fail(507, 'WDOS could not save the recording. The server may be full.', 'disk');
  q('UPDATE live_recordings SET bytes=bytes+?, pieces=pieces+1, seconds=TIMESTAMPDIFF(SECOND, started_at, ?) WHERE id=? AND pieces=?', [strlen($bin), now(), (int) $rid, $seq]);
  return ['ok' => true, 'next' => $seq + 1];
});
route('GET', '/live/recording/(\d+)', function ($rid) {
  $u = require_user(); $r = row('SELECT * FROM live_recordings WHERE id=?', [(int) $rid]); if (!$r) fail(404, 'That recording was not found.', 'not_found');
  $m = live_get((int) $r['meeting_id']); if (!live_can_watch($u, $m)) fail(403, 'This recording is not one you may watch.', 'forbidden');
  $f = live_rec_file((int) $rid); if (!is_file($f)) fail(404, 'The recording file is missing.', 'missing');
  $size = filesize($f); $mime = preg_replace('/;.*$/', '', (string) $r['mime']) ?: 'video/webm'; $start = 0; $end = $size - 1;
  if (preg_match('/bytes=(\d*)-(\d*)/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $x)) {
    if ($x[1] !== '') $start = (int) $x[1]; if ($x[2] !== '') $end = min($end, (int) $x[2]); if ($x[1] === '' && $x[2] !== '') { $start = max(0, $size - (int) $x[2]); $end = $size - 1; }
    if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
    http_response_code(206); header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
  }
  header('Content-Type: ' . $mime); header('Accept-Ranges: bytes'); header('Content-Length: ' . ($end - $start + 1)); header('Cache-Control: private, max-age=3600');
  if (!empty($_GET['download'])) header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9 _-]+/', '', $m['title']) . ' ' . (($r['kind'] ?? '') === 'recap' ? 'recap' : 'recording') . ' ' . (int) $rid . (str_contains($mime, 'mp4') ? '.mp4' : '.webm') . '"');
  $h = fopen($f, 'rb'); fseek($h, $start); $left = $end - $start + 1;
  while ($left > 0 && !feof($h)) { $chunk = fread($h, (int) min(1048576, $left)); echo $chunk; $left -= strlen($chunk); flush(); }
  fclose($h); exit;
});
route('GET', '/live/(\d+)/recordings', function ($id) {
  $u = require_user(); $m = live_get((int) $id); if (!live_can_watch($u, $m)) fail(403, 'This meeting is not one you were invited to.', 'forbidden');
  return ['recordings' => live_recordings((int) $id), 'can_delete' => live_can_manage($u, $m), 'polls' => array_map(fn($pl) => live_poll_shape($pl, true, null), rows("SELECT * FROM live_polls WHERE meeting_id=? AND status<>'draft' ORDER BY id", [(int) $id]))];
});
/* ---- v109.138: the meeting recap ("like Google Meet"): the executive summary, who said what, decisions, action points, and the
 * highlight moments played from the one video. The recap can also be saved as a short video file (made in the browser, sent here). ---- */
route('GET', '/live/(\d+)/recap', function ($id) {
  $u = require_user(); $m = live_get((int) $id); if (!live_can_watch($u, $m)) fail(403, 'This meeting is not one you were invited to.', 'forbidden');
  $r = json_decode((string) ($m['recap_json'] ?? ''), true);
  $full = row("SELECT id, bytes, seconds, dur_ms FROM live_recordings WHERE meeting_id=? AND kind='full' AND status='done' ORDER BY id DESC LIMIT 1", [(int) $id]);
  $vid = row("SELECT id, bytes, seconds FROM live_recordings WHERE meeting_id=? AND kind='recap' AND status='done' AND bytes>0 ORDER BY id DESC LIMIT 1", [(int) $id]);
  $joining = !$full && (bool) val("SELECT 1 FROM live_recordings WHERE meeting_id=? AND kind='part' AND status IN ('done','recording') AND bytes>0 LIMIT 1", [(int) $id]);
  if (is_array($r)) {
    foreach ($r['highlights'] as &$h) { $a = $full ? live_rec_video_ms($m, (int) $h['from_ms']) : null; $h['video_from_ms'] = $a; $h['video_to_ms'] = $a === null ? null : $a + ((int) $h['to_ms'] - (int) $h['from_ms']); } unset($h);
    foreach (['points', 'decisions', 'actions'] as $k) foreach ($r[$k] as &$x) { $x['video_ms'] = $full && $x['at_ms'] !== null ? live_rec_video_ms($m, (int) $x['at_ms']) : null; } unset($x);
  }
  return ['recap' => is_array($r) ? $r : null, 'title' => $m['title'], 'started_at' => ($m['started_at'] ?: $m['starts_at']) . 'Z', 'minutes_ready' => $m['minutes_status'] === 'ready',
    'full' => $full ? ['id' => (int) $full['id'], 'url' => '/api/live/recording/' . (int) $full['id'], 'mb' => round((int) $full['bytes'] / 1048576, 1), 'seconds' => (int) $full['seconds']] : null,
    'video' => $vid ? ['id' => (int) $vid['id'], 'url' => '/api/live/recording/' . (int) $vid['id'], 'mb' => round((int) $vid['bytes'] / 1048576, 1), 'seconds' => (int) $vid['seconds']] : null,
    'joining' => $joining, 'can_make' => live_can_manage($u, $m)];
});
/** Write the minutes and recap again with AI, without sending anything (for a meeting minuted before v109.138, or after a correction). */
route('POST', '/hq/live/(\d+)/recap/remake', function ($id) {
  $u = live_hq(); $m = live_get((int) $id); if ($m['status'] !== 'ended') fail(409, 'The recap is made when the meeting ends.', 'not_ended');
  @set_time_limit(600); $GLOBALS['wdos_live_recap'] = null; [$md, $note] = live_minutes_build($m);
  if (!$GLOBALS['wdos_live_recap']) fail(422, $note ?: 'The AI could not write the recap this time. Try again in a few minutes.', 'no_recap');
  q("UPDATE live_meetings SET minutes_md=?, minutes_note='', minutes_status='ready', minutes_at=?, recap_json=? WHERE id=?", [$md, now(), json_encode($GLOBALS['wdos_live_recap'], JSON_UNESCAPED_UNICODE), (int) $id]);
  q('DELETE FROM live_minutes_texts WHERE meeting_id=?', [(int) $id]);
  log_activity((int) $u['id'], null, 'live_recap_made', $m['title']);
  if (!val("SELECT 1 FROM live_recordings WHERE meeting_id=? AND kind='full' LIMIT 1", [(int) $id])) after_response(fn() => live_rec_consolidate((int) $id));
  return ['ok' => true];
});
/** The recap video, made in the host's or HQ's browser from the one video, sent in pieces. */
route('POST', '/live/(\d+)/recap/video', function ($id) {
  $u = require_user(); $m = live_get((int) $id); if (!live_can_manage($u, $m)) fail(403, 'Only the host or WODDI HQ can save the recap video.', 'forbidden');
  $mime = preg_match('#^video/(webm|mp4)(;[a-z0-9=.,\s-]+)?$#i', (string) (body()['mime'] ?? '')) ? (string) body()['mime'] : 'video/webm';
  $rid = ins('INSERT INTO live_recordings (meeting_id,started_by,mime,status,started_at,part_no,kind) VALUES (?,?,?,?,?,?,?)', [(int) $id, (int) $u['id'], mb_substr($mime, 0, 60), 'recording', now(), 0, 'recap']);
  @file_put_contents(live_rec_file($rid), ''); return ['ok' => true, 'id' => $rid];
});
route('POST', '/live/recap/(\d+)/piece', function ($rid) {
  $u = require_user(); $r = row("SELECT * FROM live_recordings WHERE id=? AND kind='recap' AND status='recording'", [(int) $rid]); if (!$r) fail(404, 'That recap video was not found.', 'not_found');
  if (!live_can_manage($u, live_get((int) $r['meeting_id']))) fail(403, 'Only the host or WODDI HQ can save the recap video.', 'forbidden');
  $seq = (int) ($_GET['seq'] ?? -1); if ($seq !== (int) $r['pieces']) return ['ok' => true, 'skipped' => true, 'next' => (int) $r['pieces']];
  $bin = file_get_contents('php://input') ?: ''; if ($bin === '' || strlen($bin) > 20 * 1048576) fail(422, 'That piece could not be read.', 'piece');
  if ((int) $r['bytes'] + strlen($bin) > 400 * 1048576) fail(413, 'The recap video is too long.', 'too_big');
  if (@file_put_contents(live_rec_file((int) $rid), $bin, FILE_APPEND | LOCK_EX) !== strlen($bin)) fail(507, 'WDOS could not save the video. The server may be full.', 'disk');
  q('UPDATE live_recordings SET bytes=bytes+?, pieces=pieces+1 WHERE id=? AND pieces=?', [strlen($bin), (int) $rid, $seq]);
  return ['ok' => true, 'next' => $seq + 1];
});
route('POST', '/live/recap/(\d+)/done', function ($rid) {
  $u = require_user(); $r = row("SELECT * FROM live_recordings WHERE id=? AND kind='recap'", [(int) $rid]); if (!$r) fail(404, 'That recap video was not found.', 'not_found');
  $m = live_get((int) $r['meeting_id']); if (!live_can_manage($u, $m)) fail(403, 'Only the host or WODDI HQ can save the recap video.', 'forbidden');
  if ((int) $r['bytes'] < 1000) { @unlink(live_rec_file((int) $rid)); q('DELETE FROM live_recordings WHERE id=?', [(int) $rid]); fail(422, 'The recap video was empty, so it was not kept.', 'empty'); }
  $tmp = live_rec_file((int) $rid) . '.fix';      // the browser's file gets its duration and an index, so it can be played and jumped through
  $res = function_exists('webm_join') && !str_contains((string) $r['mime'], 'mp4') ? webm_join([live_rec_file((int) $rid)], $tmp) : null;
  if ($res) { @rename($tmp, live_rec_file((int) $rid)); } else @unlink($tmp);
  foreach (rows("SELECT id FROM live_recordings WHERE meeting_id=? AND kind='recap' AND id<>?", [(int) $r['meeting_id'], (int) $rid]) as $old) { @unlink(live_rec_file((int) $old['id'])); q('DELETE FROM live_recordings WHERE id=?', [(int) $old['id']]); }      // one recap video: the newest
  q("UPDATE live_recordings SET status='done', ended_at=?, bytes=?, seconds=?, dur_ms=? WHERE id=?", [now(), (int) @filesize(live_rec_file((int) $rid)), $res ? (int) round($res[1] / 1000) : (int) (body()['seconds'] ?? 0), $res ? $res[1] : 0, (int) $rid]);
  log_activity((int) $u['id'], null, 'live_recap_video', $m['title']);
  return ['ok' => true];
});

route('POST', '/hq/live/recording/(\d+)/delete', function ($rid) {
  $u = live_hq(); $r = row('SELECT * FROM live_recordings WHERE id=?', [(int) $rid]); if (!$r) fail(404, 'That recording was not found.', 'not_found');
  @unlink(live_rec_file((int) $rid)); q('DELETE FROM live_recordings WHERE id=?', [(int) $rid]); log_activity((int) $u['id'], null, 'live_recording_deleted', (string) $r['meeting_id']);
  return ['ok' => true];
});

route('POST', '/hq/live/(\d+)/delete', function ($id) {
  $u = live_hq(); $m = live_get((int) $id);
  if ($m['status'] === 'live' && live_in_room((int) $id)) fail(409, 'People are in this meeting now. End it first.', 'live');
  live_delete_meeting((int) $id); log_activity((int) $u['id'], null, 'live_deleted', $m['title']);
  return ['ok' => true];
});

/* v109.136: the minutes of a scheduled meeting and of a leaders' video meeting, as the same branded PDF. Written by the host, so
   the PDF prints them as written, with the attendance WDOS recorded. */
function minutes_pdf_send(string $title, array $facts, string $minutes, array $att, string $file): void {
  require_once __DIR__ . '/pdf_fns.php';
  $md = '# Minutes: ' . $title . "\n\n" . implode("\n", array_map(fn($k, $v) => '**' . $k . ':** ' . $v . '  ', array_keys($facts), $facts)) . "\n";
  if ($att) $md .= "\n## Attendance\n\n| Name | Role | Attendance |\n|---|---|---|\n" . implode("\n", array_map(fn($a) => '| ' . str_replace('|', '/', $a[0]) . ' | ' . str_replace('|', '/', $a[1]) . ' | ' . $a[2] . ' |', $att)) . "\n";
  $md .= "\n## Minutes\n\n" . trim($minutes) . "\n\n---\n\n*Recorded in WDOS by the person who held the meeting.*\n";
  $pdf = new WPdf('Minutes of the meeting', mb_substr($title, 0, 90), false, true); $pdf->markdown($md);
  $pdf->output('WDOS-minutes-' . preg_replace('/[^A-Za-z0-9]+/', '-', mb_substr($title, 0, 60)) . '.pdf');
}
route('GET', '/meetings/(\d+)/minutes\.pdf', function ($id) {
  $u = require_user(); $m = row('SELECT * FROM meetings WHERE id=?', [(int) $id]); if (!$m) fail(404, 'That meeting was not found.', 'not_found');
  if (!is_hq($u) && !meeting_is_invited($u, $m)) fail(403, 'This meeting is not one you were invited to.', 'forbidden');
  if (trim((string) $m['minutes']) === '') fail(409, 'No minutes have been recorded for this meeting yet.', 'not_ready');
  $tz = (string) ($u['timezone'] ?? '') ?: 'Africa/Lagos'; $host = row('SELECT first_name, last_name FROM users WHERE id=?', [(int) $m['host_id']]);
  $att = array_map(fn($r) => [trim($r['first_name'] . ' ' . $r['last_name']), function_exists('dm_title_of') ? dm_title_of((int) $r['user_id']) : '', $r['status'] === 'present' ? 'Present' : 'Absent'],
    rows("SELECT a.user_id, a.status, u.first_name, u.last_name FROM meeting_attendance a JOIN users u ON u.id=a.user_id WHERE a.meeting_id=? ORDER BY a.status='present' DESC, u.first_name", [(int) $id]));
  minutes_pdf_send((string) $m['title'], ['Date' => tz_when(strtotime($m['starts_at'] . ' UTC'), $tz, true, true), 'Place or link' => (string) ($m['location'] ?: 'Not given'), 'Host' => $host ? trim($host['first_name'] . ' ' . $host['last_name']) : 'WODDI'], (string) $m['minutes'], $att, (string) $m['title']);
});
route('GET', '/meet-requests/(\d+)/minutes\.pdf', function ($id) {
  $u = require_user(); $m = row('SELECT * FROM meeting_requests WHERE id=?', [(int) $id]); if (!$m) fail(404, 'That meeting was not found.', 'not_found');
  if (mr_role($u, $m) === '') fail(403, 'This meeting is not one you were invited to.', 'forbidden');
  if (trim((string) $m['minutes']) === '') fail(409, 'No minutes have been recorded for this meeting yet.', 'not_ready');
  $req = row('SELECT first_name, last_name FROM users WHERE id=?', [(int) $m['requester_id']]);
  $att = array_map(fn($r) => [trim($r['first_name'] . ' ' . $r['last_name']), function_exists('dm_title_of') ? dm_title_of((int) $r['id']) : '', 'Present'],
    ($ids = array_values(array_filter(array_map('intval', explode(',', (string) $m['attended_ids']))))) ? rows('SELECT id, first_name, last_name FROM users WHERE id IN (' . implode(',', $ids) . ') ORDER BY first_name') : []);
  $facts = ['Date' => tz_when(strtotime($m['starts_at'] . ' UTC'), (string) ($u['timezone'] ?? '') ?: 'Africa/Lagos', true, true), 'Asked for by' => $req ? trim($req['first_name'] . ' ' . $req['last_name']) : '', 'People present' => (string) (int) $m['attendance_count']];
  if (trim((string) $m['attendance_names']) !== '') $facts['Others present'] = (string) $m['attendance_names'];
  minutes_pdf_send((string) $m['title'], $facts, (string) $m['minutes'], $att, (string) $m['title']);
});
