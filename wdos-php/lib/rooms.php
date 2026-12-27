<?php
declare(strict_types=1);
/* v109.47: region rooms: group chat and forum for every region of the structure. Rules and membership are in rooms_fns.php. */

/** The files attached to messages, for showing (name, type, size); only files the sender uploaded are ever attached. */
function rm_files(array $msgs): array {
  $ids = []; foreach ($msgs as $m) foreach (array_filter(explode(',', (string) $m['files'])) as $f) $ids[] = (int) $f;
  if (!$ids) return [];
  $o = []; foreach (rows('SELECT id, name, mime, size FROM doc_files WHERE id IN (' . lm_in($ids) . ')') as $f) $o[(int) $f['id']] = ['id' => (int) $f['id'], 'name' => $f['name'], 'mime' => $f['mime'], 'size' => (int) $f['size']];
  return $o;
}
function rm_shape(array $m, array $files, array $u, bool $mod): array {
  return ['id' => (int) $m['id'], 'kind' => $m['kind'], 'title' => $m['title'], 'body' => $m['body'], 'created_at' => $m['created_at'], 'replies' => (int) $m['replies'], 'last_at' => $m['last_at'],
    'author' => ['id' => (int) $m['user_id'], 'first_name' => $m['first_name'], 'last_name' => $m['last_name'], 'has_photo' => (int) $m['has_photo'], 'last_seen_at' => $m['last_seen_at']],
    'files' => array_values(array_filter(array_map(fn($f) => $files[(int) $f] ?? null, array_filter(explode(',', (string) $m['files']))))),
    'can_remove' => $mod || (int) $m['user_id'] === (int) $u['id'],
    // v109.134: group features
    'reply_to' => isset($m['reply_to']) && $m['reply_to'] ? (int) $m['reply_to'] : null, 'mentions' => array_map('intval', array_filter(explode(',', (string) ($m['mentions'] ?? '')))),
    'pinned' => !empty($m['pinned_at']), 'poll' => ($m['kind'] ?? '') === 'poll' ? rm_poll($m, (int) $u['id']) : null];
}
/** v109.134: the short quote shown above a reply. */
function rm_reply_previews(array $msgs): array {
  $ids = array_values(array_unique(array_filter(array_map(fn($m) => (int) ($m['reply_to'] ?? 0), $msgs)))); if (!$ids) return [];
  $o = []; foreach (rows('SELECT m.id, m.kind, m.body, m.files, m.hidden_at, u.first_name, u.last_name FROM room_msgs m JOIN users u ON u.id=m.user_id WHERE m.id IN (' . lm_in($ids) . ')', []) as $r)
    $o[(int) $r['id']] = ['id' => (int) $r['id'], 'by' => trim($r['first_name'] . ' ' . $r['last_name']), 'text' => $r['hidden_at'] ? '' : mb_substr($r['kind'] === 'poll' ? '📊 ' . $r['body'] : ($r['body'] !== '' ? $r['body'] : '📎'), 0, 140), 'removed' => (bool) $r['hidden_at']];
  return $o;
}
/** Who may remove other people's messages: WODDI HQ, and the leaders at the top of the room's own region. */
function rm_moderator(array $u, string $net, array $n): bool {
  if (is_hq($u)) return true;
  $s = lm_seat_of((int) $u['id']); return $s && $s['network'] === $net && lm_same(lm_cut($s['place'], $s['depth']), $n);
}
/** Save a message (chat line, forum topic or reply) with its files. */
function rm_post(array $u, string $net, array $n, string $kind, string $title, string $body, $files, ?int $parent = null, ?int $replyTo = null, array $mentions = [], ?array $options = null): int {
  $body = mb_substr(trim($body), 0, 6000); $title = mb_substr(trim($title), 0, 190);
  $fs = []; foreach (array_slice(is_array($files) ? $files : [], 0, ROOM_MAX_FILES) as $f) if ((int) $f && val('SELECT 1 FROM doc_files WHERE id=? AND uploaded_by=?', [(int) $f, (int) $u['id']])) $fs[] = (int) $f;
  if ($body === '' && !$fs) fail(422, 'Write a message, or attach a document, photo or video.', 'body');
  if ($kind === 'topic' && $title === '') fail(422, 'Give the topic a title.', 'title');
  throttle('room:' . (int) $u['id'], 120, 3600); throttle_hit('room:' . (int) $u['id']);
  if ($kind === 'poll') { $fs = []; if ($body === '') fail(422, 'Write the question.', 'body'); }
  $cols = 'room,room_net,room_place,kind,parent_id,user_id,title,body,files,last_at,created_at'; $vals = [rm_key($net, $n), $net, json_encode(['cc' => $n['cc'], 'state' => $n['state'], 'lga' => $n['lga'], 'comm' => $n['comm']], JSON_UNESCAPED_UNICODE), $kind, $parent, (int) $u['id'], $title, $body, implode(',', $fs), now(), now()];
  if ($replyTo || $mentions || $options !== null) { $cols .= ',reply_to,mentions,options'; array_push($vals, $replyTo, implode(',', $mentions), $options !== null ? json_encode(array_values($options), JSON_UNESCAPED_UNICODE) : null); }
  $id = ins("INSERT INTO room_msgs ($cols) VALUES (" . implode(',', array_fill(0, count($vals), '?')) . ')', $vals);
  foreach ($fs as $f) try { q("INSERT INTO doc_links (file_id,owner_type,owner_id,added_by,created_at) VALUES (?,'room',?,?,?)", [$f, $id, (int) $u['id'], now()]); } catch (PDOException $e) { /* linked already */ }
  return $id;
}
/** A message even if it was removed (for closing its reports). */
function rm_of_msg_any(int $id): array {
  $m = row('SELECT * FROM room_msgs WHERE id=?', [$id]); if (!$m) fail(404, 'That message was not found.', 'not_found');
  return [$m, (string) $m['room_net'], (json_decode((string) $m['room_place'], true) ?: []) + ['cc' => '', 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0]];
}
function rm_room_out(array $u, string $net, array $n, bool $withMembers): array {
  $o = ['network' => $net, 'place' => $n, 'name' => lm_place_name($n), 'level' => lm_level_label(LM_LEVELS[lm_depth($n) - 1], $n['cc']), 'key' => rm_key($net, $n), 'can_moderate' => rm_moderator($u, $net, $n)];
  if ($withMembers) { $m = rm_members($net, $n); $o['members'] = $m; $o['online'] = count(array_filter($m, fn($x) => $x['last_seen_at'] && strtotime($x['last_seen_at'] . ' UTC') > time() - 300)); }
  $o['mode'] = rm_mode($o['key']); $o['is_hq'] = is_hq($u);
  if ($withMembers && $o['can_moderate']) {     // v109.134: the room's leaders and HQ see who is muted and what was reported
    try {
      $o['mutes'] = array_map(fn($r) => ['user_id' => (int) $r['user_id'], 'until' => $r['until_at'], 'reason' => $r['reason']], rows('SELECT user_id, until_at, reason FROM room_mutes WHERE room=? AND until_at>?', [$o['key'], now()]));
      $o['reports'] = array_map(fn($r) => ['id' => (int) $r['id'], 'msg_id' => (int) $r['msg_id'], 'reason' => $r['reason'], 'at' => $r['created_at'], 'by' => trim($r['rf'] . ' ' . $r['rl']), 'author' => trim($r['af'] . ' ' . $r['al']), 'text' => mb_substr((string) $r['body'], 0, 300), 'removed' => (bool) $r['hidden_at']],
        rows("SELECT r.*, m.body, m.hidden_at, ru.first_name rf, ru.last_name rl, au.first_name af, au.last_name al FROM room_reports r JOIN room_msgs m ON m.id=r.msg_id JOIN users ru ON ru.id=r.user_id JOIN users au ON au.id=m.user_id WHERE r.room=? AND r.status='open' ORDER BY r.id LIMIT 50", [$o['key']]));
    } catch (PDOException $e) { $o['mutes'] = []; $o['reports'] = []; }
  }
  return $o;
}

/* ---- my rooms -------------------------------------------------------------------------------------------------- */
route('GET', '/rooms', function () {
  $u = require_user(); $list = rm_mine($u);
  if (is_hq($u)) {          // HQ: the rooms where something was said lately; any other room opens from the leadership map
    foreach (rows("SELECT room_net, room_place, MAX(id) mx FROM room_msgs WHERE hidden_at IS NULL GROUP BY room_net, room_place ORDER BY mx DESC LIMIT 40") as $r) { $p = json_decode((string) $r['room_place'], true); if (is_array($p)) $list[] = [$r['room_net'], $p + ['chapter' => 0]]; }
  }
  if (!$list && !is_hq($u)) fail(403, 'Region chats open for volunteer leaders, State Envoys and WODDI HQ.', 'forbidden');
  $out = []; $seen = [];
  foreach ($list as [$net, $n]) {
    $k = rm_key($net, $n); if (isset($seen[$k])) continue; $seen[$k] = 1;
    $last = row("SELECT m.id, m.kind, m.title, m.body, m.created_at, u.first_name FROM room_msgs m JOIN users u ON u.id=m.user_id WHERE m.room=? AND m.hidden_at IS NULL ORDER BY m.id DESC LIMIT 1", [$k]);
    $read = (int) (val('SELECT last_id FROM room_reads WHERE room=? AND user_id=?', [$k, (int) $u['id']]) ?? 0);
    $out[] = rm_room_out($u, $net, $n, false) + ['members_count' => count(rm_members($net, $n)), 'unread' => (int) val('SELECT COUNT(*) FROM room_msgs WHERE room=? AND id>? AND user_id<>? AND hidden_at IS NULL', [$k, $read, (int) $u['id']]),
      'last' => $last ? ['kind' => $last['kind'], 'text' => mb_substr($last['title'] !== '' ? $last['title'] : $last['body'], 0, 120), 'by' => $last['first_name'], 'at' => $last['created_at']] : null];
  }
  return ['rooms' => $out, 'is_hq' => is_hq($u)];
});
/* ---- one room: who is in it, its chat, its forum ----------------------------------------------------------------- */
route('GET', '/rooms/room', function () {
  $u = require_user(); [$net, $n] = rm_in($_GET); if (!rm_can($u, $net, $n)) fail(403, 'This region chat is outside your area.', 'scope');
  return ['room' => rm_room_out($u, $net, $n, true)];
});
route('GET', '/rooms/chat', function () {
  $u = require_user(); [$net, $n] = rm_in($_GET); if (!rm_can($u, $net, $n)) fail(403, 'This region chat is outside your area.', 'scope');
  $k = rm_key($net, $n); $after = (int) ($_GET['after'] ?? 0); $mod = rm_moderator($u, $net, $n);
  $sql = "SELECT m.*, u.first_name, u.last_name, u.has_photo, u.last_seen_at FROM room_msgs m JOIN users u ON u.id=m.user_id WHERE m.room=? AND m.kind IN ('chat','poll') AND m.hidden_at IS NULL";
  $msgs = $after ? rows("$sql AND m.id>? ORDER BY m.id LIMIT 200", [$k, $after]) : array_reverse(rows("$sql ORDER BY m.id DESC LIMIT 80", [$k]));
  $f = rm_files($msgs); $rp = rm_reply_previews($msgs);
  // v109.134: she has the room open now (no phone alert while she reads), and what she has read (for "seen by")
  try { q('INSERT INTO room_reads (room,user_id,last_id,active_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE last_id=GREATEST(last_id,VALUES(last_id)), active_at=VALUES(active_at)', [$k, (int) $u['id'], $msgs ? (int) end($msgs)['id'] : 0, now()]); }
  catch (PDOException $e) { if ($msgs) q('INSERT INTO room_reads (room,user_id,last_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_id=GREATEST(last_id,VALUES(last_id))', [$k, (int) $u['id'], (int) end($msgs)['id']]); }
  return ['messages' => array_map(fn($m) => rm_shape($m, $f, $u, $mod) + ['reply' => $rp[(int) ($m['reply_to'] ?? 0)] ?? null], $msgs), 'state' => rm_state($u, $net, $n)];
});
route('POST', '/rooms/chat', function () {
  $u = require_user(); $b = body(); [$net, $n] = rm_in($b); if (!rm_can($u, $net, $n)) fail(403, 'This region chat is outside your area.', 'scope');
  rm_post_check($u, $net, $n); $k = rm_key($net, $n);
  $reply = (int) ($b['reply_to'] ?? 0); if ($reply && !val("SELECT 1 FROM room_msgs WHERE id=? AND room=? AND kind IN ('chat','poll')", [$reply, $k])) $reply = 0;
  $men = rm_clean_mentions($b['mentions'] ?? [], $net, $n);
  $id = rm_post($u, $net, $n, 'chat', '', (string) ($b['body'] ?? ''), $b['files'] ?? [], null, $reply ?: null, $men);
  q('INSERT INTO room_reads (room,user_id,last_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_id=GREATEST(last_id,VALUES(last_id))', [$k, (int) $u['id'], $id]);
  $alerted = rm_alert($u, $net, $n, $id, (string) ($b['body'] ?? ''), $men);
  return ['ok' => true, 'id' => $id, 'alerted' => $alerted];
});
route('GET', '/rooms/forum', function () {
  $u = require_user(); [$net, $n] = rm_in($_GET); if (!rm_can($u, $net, $n)) fail(403, 'This region forum is outside your area.', 'scope');
  $mod = rm_moderator($u, $net, $n);
  $t = rows("SELECT m.*, u.first_name, u.last_name, u.has_photo, u.last_seen_at FROM room_msgs m JOIN users u ON u.id=m.user_id WHERE m.room=? AND m.kind='topic' AND m.hidden_at IS NULL ORDER BY m.last_at DESC, m.id DESC LIMIT 100", [rm_key($net, $n)]);
  $f = rm_files($t);
  return ['topics' => array_map(fn($m) => rm_shape($m, $f, $u, $mod), $t)];
});
route('POST', '/rooms/forum', function () {
  $u = require_user(); $b = body(); [$net, $n] = rm_in($b); if (!rm_can($u, $net, $n)) fail(403, 'This region forum is outside your area.', 'scope');
  rm_post_check($u, $net, $n);
  $id = rm_post($u, $net, $n, 'topic', (string) ($b['title'] ?? ''), (string) ($b['body'] ?? ''), $b['files'] ?? []);
  // a new topic is news for the region: every leader in it is told (the writer is not)
  $q = []; foreach (['cc', 'state', 'lga', 'comm'] as $k2) if ($n[$k2] !== '') $q[] = $k2 . '=' . rawurlencode($n[$k2]);
  $url = '#/rooms/r?network=' . $net . '&' . implode('&', $q) . '&tab=forum&topic=' . $id;
  foreach (rm_members($net, $n) as $m) if ($m['id'] !== (int) $u['id']) notify($m['id'], 'room', 'New topic in ' . lm_place_name($n) . ': ' . mb_substr(trim((string) $b['title']), 0, 80), work_name($u) . ' started a topic in the ' . $net . ' forum for ' . lm_place_name($n) . '.', $url);
  after_response(fn() => push_drain(20));
  return ['ok' => true, 'id' => $id];
});
route('GET', '/rooms/topic/(\d+)', function ($id) {
  $u = require_user(); $t = row("SELECT m.*, u.first_name, u.last_name, u.has_photo, u.last_seen_at FROM room_msgs m JOIN users u ON u.id=m.user_id WHERE m.id=? AND m.kind='topic' AND m.hidden_at IS NULL", [(int) $id]);
  if (!$t) fail(404, 'That topic was not found.', 'not_found');
  $n = (json_decode((string) $t['room_place'], true) ?: []) + ['chapter' => 0]; if (!rm_can($u, (string) $t['room_net'], $n)) fail(403, 'This region forum is outside your area.', 'scope');
  $mod = rm_moderator($u, (string) $t['room_net'], $n);
  $r = rows("SELECT m.*, u.first_name, u.last_name, u.has_photo, u.last_seen_at FROM room_msgs m JOIN users u ON u.id=m.user_id WHERE m.parent_id=? AND m.kind='reply' AND m.hidden_at IS NULL ORDER BY m.id LIMIT 500", [(int) $id]);
  $f = rm_files(array_merge([$t], $r));
  return ['topic' => rm_shape($t, $f, $u, $mod), 'replies' => array_map(fn($m) => rm_shape($m, $f, $u, $mod), $r)];
});
route('POST', '/rooms/topic/(\d+)/reply', function ($id) {
  $u = require_user(); $t = row("SELECT * FROM room_msgs WHERE id=? AND kind='topic' AND hidden_at IS NULL", [(int) $id]); if (!$t) fail(404, 'That topic was not found.', 'not_found');
  $n = (json_decode((string) $t['room_place'], true) ?: []) + ['chapter' => 0]; $net = (string) $t['room_net'];
  if (!rm_can($u, $net, $n)) fail(403, 'This region forum is outside your area.', 'scope');
  rm_post_check($u, $net, $n); $b = body(); $rid = rm_post($u, $net, $n, 'reply', '', (string) ($b['body'] ?? ''), $b['files'] ?? [], (int) $id);
  q('UPDATE room_msgs SET replies=replies+1, last_at=? WHERE id=?', [now(), (int) $id]);
  if ((int) $t['user_id'] !== (int) $u['id']) notify((int) $t['user_id'], 'room', work_name($u) . ' replied to your topic', mb_substr($t['title'], 0, 120), '#/rooms/r?network=' . $net . '&cc=' . rawurlencode($n['cc']) . ($n['state'] !== '' ? '&state=' . rawurlencode($n['state']) : '') . ($n['lga'] !== '' ? '&lga=' . rawurlencode($n['lga']) : '') . ($n['comm'] !== '' ? '&comm=' . rawurlencode($n['comm']) : '') . '&tab=forum&topic=' . (int) $id);
  after_response(fn() => push_drain(10));
  return ['ok' => true, 'id' => $rid];
});
/* The writer removes her own message; HQ and the region's own leaders remove anyone's. Kept in the database, hidden from the room. */
route('POST', '/rooms/msg/(\d+)/remove', function ($id) {
  $u = require_user(); $m = row('SELECT * FROM room_msgs WHERE id=? AND hidden_at IS NULL', [(int) $id]); if (!$m) fail(404, 'That message was not found.', 'not_found');
  $n = (json_decode((string) $m['room_place'], true) ?: []) + ['chapter' => 0];
  if ((int) $m['user_id'] !== (int) $u['id'] && !(rm_can($u, (string) $m['room_net'], $n) && rm_moderator($u, (string) $m['room_net'], $n))) fail(403, 'You can remove your own messages. The region\'s leaders and WODDI HQ can remove others.', 'forbidden');
  q('UPDATE room_msgs SET hidden_at=?, hidden_by=? WHERE id=?', [now(), (int) $u['id'], (int) $id]);
  if ($m['kind'] === 'reply' && $m['parent_id']) q('UPDATE room_msgs SET replies=GREATEST(replies-1,0) WHERE id=?', [(int) $m['parent_id']]);
  log_activity((int) $u['id'], (int) $m['user_id'], 'room_message_removed', mb_substr($m['title'] !== '' ? $m['title'] : $m['body'], 0, 120));
  return ['ok' => true];
});

/* ---- v109.134: group features ------------------------------------------------------------------------------------- */
/** A poll in the chat: a question and two to six choices. Everyone who can open the room votes once and may change her vote. */
route('POST', '/rooms/poll', function () {
  $u = require_user(); $b = body(); [$net, $n] = rm_in($b); if (!rm_can($u, $net, $n)) fail(403, 'This region chat is outside your area.', 'scope');
  rm_post_check($u, $net, $n);
  $opts = []; foreach ((array) ($b['options'] ?? []) as $o) { $o = mb_substr(trim((string) $o), 0, 120); if ($o !== '' && !in_array($o, $opts, true)) $opts[] = $o; }
  if (count($opts) < 2 || count($opts) > 6) fail(422, 'Give two to six different choices.', 'options');
  $q = mb_substr(trim((string) ($b['question'] ?? '')), 0, 300);
  $id = rm_post($u, $net, $n, 'poll', '', $q, [], null, null, [], $opts);
  q('INSERT INTO room_reads (room,user_id,last_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE last_id=GREATEST(last_id,VALUES(last_id))', [rm_key($net, $n), (int) $u['id'], $id]);
  log_activity((int) $u['id'], null, 'room_poll', mb_substr($q, 0, 120));
  return ['ok' => true, 'id' => $id, 'alerted' => rm_alert($u, $net, $n, $id, $q, [], true)];
});
route('POST', '/rooms/msg/(\d+)/vote', function ($id) {
  $u = require_user(); [$m, $net, $n] = rm_of_msg((int) $id); if (!rm_can($u, $net, $n)) fail(403, 'This region chat is outside your area.', 'scope');
  if ($m['kind'] !== 'poll') fail(422, 'That message is not a poll.', 'not_poll');
  $opt = (int) (body()['option'] ?? -1); $c = count(json_decode((string) $m['options'], true) ?: []); if ($opt < 0 || $opt >= $c) fail(422, 'Choose one of the choices.', 'option');
  q('INSERT INTO room_votes (msg_id,user_id,opt,voted_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE opt=VALUES(opt), voted_at=VALUES(voted_at)', [(int) $id, (int) $u['id'], $opt, now()]);
  return ['ok' => true, 'poll' => rm_poll($m, (int) $u['id'])];
});
/** Pin or unpin: the room's leaders and HQ. Up to five pins; the oldest pin drops off when a sixth is added. */
route('POST', '/rooms/msg/(\d+)/pin', function ($id) {
  $u = require_user(); [$m, $net, $n, $k] = rm_of_msg((int) $id);
  if (!rm_can($u, $net, $n) || !rm_moderator($u, $net, $n)) fail(403, 'The room\'s leaders and WODDI HQ pin messages.', 'forbidden');
  $on = !empty(body()['on']);
  if ($on) {
    q('UPDATE room_msgs SET pinned_at=?, pinned_by=? WHERE id=?', [now(), (int) $u['id'], (int) $id]);
    $extra = rows('SELECT id FROM room_msgs WHERE room=? AND pinned_at IS NOT NULL AND hidden_at IS NULL ORDER BY pinned_at DESC, id DESC LIMIT 100 OFFSET ' . ROOM_MAX_PINS, [$k]);
    foreach ($extra as $e) q('UPDATE room_msgs SET pinned_at=NULL, pinned_by=NULL WHERE id=?', [(int) $e['id']]);
  } else q('UPDATE room_msgs SET pinned_at=NULL, pinned_by=NULL WHERE id=?', [(int) $id]);
  log_activity((int) $u['id'], (int) $m['user_id'], $on ? 'room_pin' : 'room_unpin', mb_substr((string) $m['body'], 0, 120));
  return ['ok' => true];
});
/** Anyone who can open the room reports a message. It goes to the room's leaders and to HQ. */
route('POST', '/rooms/msg/(\d+)/report', function ($id) {
  $u = require_user(); [$m, $net, $n, $k] = rm_of_msg((int) $id); if (!rm_can($u, $net, $n)) fail(403, 'This region chat is outside your area.', 'scope');
  if ((int) $m['user_id'] === (int) $u['id']) fail(422, 'You can remove your own message instead.', 'own');
  throttle('room-report:' . (int) $u['id'], 30, 3600); throttle_hit('room-report:' . (int) $u['id']);
  $reason = mb_substr(trim((string) (body()['reason'] ?? '')), 0, 300);
  q("INSERT INTO room_reports (msg_id,room,user_id,reason,status,created_at) VALUES (?,?,?,?,'open',?) ON DUPLICATE KEY UPDATE reason=VALUES(reason), status='open', created_at=VALUES(created_at)", [(int) $id, $k, (int) $u['id'], $reason, now()]);
  foreach (rm_members($net, $n) as $mm) if ($mm['id'] !== (int) $u['id'] && $mm['id'] !== (int) $m['user_id'] && rm_moderator(['id' => $mm['id'], 'role' => ''], $net, $n))
    notify($mm['id'], 'room', 'A message was reported in ' . lm_place_name($n), 'Open the room to review it.', rm_url($net, $n) . '&tab=people');
  log_activity((int) $u['id'], (int) $m['user_id'], 'room_report', mb_substr($reason, 0, 120));
  return ['ok' => true];
});
/** The room's leaders or HQ close a report: keep the message, or remove it. */
route('POST', '/rooms/reports/(\d+)', function ($rid) {
  $u = require_user(); $r = row("SELECT * FROM room_reports WHERE id=? AND status='open'", [(int) $rid]); if (!$r) fail(404, 'That report was not found or is already closed.', 'not_found');
  [$m, $net, $n] = rm_of_msg_any((int) $r['msg_id']);
  if (!rm_can($u, $net, $n) || !rm_moderator($u, $net, $n)) fail(403, 'The room\'s leaders and WODDI HQ review reports.', 'forbidden');
  $act = (string) (body()['action'] ?? ''); if (!in_array($act, ['keep', 'remove'], true)) fail(422, 'Choose keep or remove.', 'action');
  if ($act === 'remove' && !$m['hidden_at']) q('UPDATE room_msgs SET hidden_at=?, hidden_by=? WHERE id=?', [now(), (int) $u['id'], (int) $m['id']]);
  q("UPDATE room_reports SET status='closed', handled_by=?, handled_at=?, outcome=? WHERE msg_id=? AND status='open'", [(int) $u['id'], now(), $act === 'remove' ? 'removed' : 'kept', (int) $m['id']]);
  log_activity((int) $u['id'], (int) $m['user_id'], 'room_report_' . ($act === 'remove' ? 'removed' : 'kept'), mb_substr((string) $m['body'], 0, 120));
  return ['ok' => true];
});
/** Who may post: open (everyone in the room), announce (the room's leaders only), locked (HQ only; only HQ locks and unlocks). */
route('POST', '/rooms/mode', function () {
  $u = require_user(); $b = body(); [$net, $n] = rm_in($b);
  if (!rm_can($u, $net, $n) || !rm_moderator($u, $net, $n)) fail(403, 'The room\'s leaders and WODDI HQ set who may post.', 'forbidden');
  $mode = (string) ($b['mode'] ?? ''); if (!in_array($mode, ROOM_MODES, true)) fail(422, 'Choose open, announce or locked.', 'mode');
  $k = rm_key($net, $n); if (!is_hq($u) && ($mode === 'locked' || rm_mode($k) === 'locked')) fail(403, 'Only WODDI HQ locks or unlocks a room.', 'hq_only');
  q('INSERT INTO room_settings (room,mode,changed_by,changed_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE mode=VALUES(mode), changed_by=VALUES(changed_by), changed_at=VALUES(changed_at)', [$k, $mode, (int) $u['id'], now()]);
  log_activity((int) $u['id'], null, 'room_mode', $k . ' ' . $mode);
  return ['ok' => true, 'mode' => $mode];
});
/** Mute someone in one room. The room's leaders up to 7 days, HQ up to 90. Leaders cannot mute HQ or another of the room's leaders. 0 days lifts it. */
route('POST', '/rooms/mute', function () {
  $u = require_user(); $b = body(); [$net, $n] = rm_in($b);
  if (!rm_can($u, $net, $n) || !rm_moderator($u, $net, $n)) fail(403, 'The room\'s leaders and WODDI HQ mute people.', 'forbidden');
  $who = (int) ($b['user_id'] ?? 0); $t = row('SELECT id, role FROM users WHERE id=?', [$who]); if (!$t || $who === (int) $u['id']) fail(422, 'Choose someone in the room.', 'user_id');
  if (!is_hq($u) && (is_hq($t) || rm_moderator($t, $net, $n))) fail(403, 'Only WODDI HQ can mute one of the room\'s leaders.', 'hq_only');
  $days = (int) ($b['days'] ?? 0); $max = is_hq($u) ? 90 : 7; if ($days < 0 || $days > $max) fail(422, "Choose 0 to $max days.", 'days');
  $k = rm_key($net, $n);
  if ($days === 0) q('DELETE FROM room_mutes WHERE room=? AND user_id=?', [$k, $who]);
  else q('INSERT INTO room_mutes (room,user_id,until_at,by_id,reason,created_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE until_at=VALUES(until_at), by_id=VALUES(by_id), reason=VALUES(reason), created_at=VALUES(created_at)',
    [$k, $who, gmdate('Y-m-d H:i:s', time() + $days * 86400), (int) $u['id'], mb_substr(trim((string) ($b['reason'] ?? '')), 0, 300), now()]);
  log_activity((int) $u['id'], $who, $days ? 'room_mute' : 'room_unmute', $k . ($days ? " $days days" : ''));
  return ['ok' => true];
});
/** HQ: every country room in both networks, Africa and diaspora, with how alive it is, and every room below where something was said. */
route('GET', '/hq/rooms', function () {
  require_hq(); $wk = gmdate('Y-m-d H:i:s', time() - 7 * 86400); $quiet = time() - 14 * 86400; $rooms = [];
  foreach (lm_seats() as $s) { $c = lm_cut($s['place'], 1); if ($c['cc'] === '') continue; $k = rm_key($s['network'], $c);
    if (!isset($rooms[$k])) $rooms[$k] = ['key' => $k, 'network' => $s['network'], 'place' => $c, 'leaders' => [], 'country_lead' => null];
    $rooms[$k]['leaders'][$s['user_id']] = 1; if ($s['depth'] === 1 && ($rooms[$k]['country_lead'] === null || $s['rank'] < $rooms[$k]['country_lead']['rank'])) $rooms[$k]['country_lead'] = ['id' => $s['user_id'], 'rank' => $s['rank'], 'name' => trim($s['person']['first_name'] . ' ' . $s['person']['last_name'])]; }
  $stat = []; foreach (rows("SELECT room, room_net, room_place, COUNT(*) n, SUM(created_at>=?) n7, MAX(created_at) last_at FROM room_msgs WHERE hidden_at IS NULL AND kind IN ('chat','poll','topic','reply') GROUP BY room, room_net, room_place", [$wk]) as $r) $stat[$r['room']] = $r;
  $rep = []; try { foreach (rows("SELECT room, COUNT(*) n FROM room_reports WHERE status='open' GROUP BY room") as $r) $rep[$r['room']] = (int) $r['n']; } catch (PDOException $e) { }
  foreach ($stat as $k => $r) if (!isset($rooms[$k])) { $p = json_decode((string) $r['room_place'], true); if (is_array($p)) $rooms[$k] = ['key' => $k, 'network' => $r['room_net'], 'place' => $p + ['chapter' => 0], 'leaders' => [], 'country_lead' => null]; }
  $out = [];
  foreach ($rooms as $k => $r) {
    $st = $stat[$k] ?? null; $n = $r['place']; $d = lm_depth($n); if ($d < 1) continue;
    $lead = $r['country_lead']; $leadLast = $lead ? val("SELECT MAX(created_at) FROM room_msgs WHERE room=? AND user_id=? AND hidden_at IS NULL", [$k, $lead['id']]) : null;
    $out[] = ['key' => $k, 'network' => $r['network'], 'place' => $n, 'name' => lm_place_name($n), 'level' => lm_level_label(LM_LEVELS[$d - 1], $n['cc']), 'depth' => $d, 'url' => rm_url($r['network'], $n),
      'leaders' => $d === 1 ? count($r['leaders']) : count(rm_members($r['network'], $n)), 'messages' => (int) ($st['n'] ?? 0), 'messages_7d' => (int) ($st['n7'] ?? 0), 'last_at' => $st['last_at'] ?? null,
      'quiet' => !$st || strtotime($st['last_at'] . ' UTC') < $quiet, 'lead_quiet' => $d === 1 && $lead && (!$leadLast || strtotime($leadLast . ' UTC') < $quiet), 'lead' => $lead ? $lead['name'] : null,
      'mode' => rm_mode($k), 'open_reports' => $rep[$k] ?? 0];
  }
  usort($out, fn($a, $b) => [$a['depth'] > 1, $b['messages_7d'], $a['name'], $a['network']] <=> [$b['depth'] > 1, $a['messages_7d'], $b['name'], $b['network']]);
  $country = array_values(array_filter($out, fn($r) => $r['depth'] === 1));
  $reports = []; try { $reports = array_map(fn($r) => ['id' => (int) $r['id'], 'room' => $r['room'], 'reason' => $r['reason'], 'at' => $r['created_at'], 'text' => mb_substr((string) $r['body'], 0, 200), 'author' => trim($r['af'] . ' ' . $r['al']), 'by' => trim($r['rf'] . ' ' . $r['rl']),
    'url' => ($p = json_decode((string) $r['room_place'], true)) ? rm_url((string) $r['room_net'], $p) . '&tab=people' : '#/rooms'],
    rows("SELECT r.*, m.body, m.room_net, m.room_place, au.first_name af, au.last_name al, ru.first_name rf, ru.last_name rl FROM room_reports r JOIN room_msgs m ON m.id=r.msg_id JOIN users au ON au.id=m.user_id JOIN users ru ON ru.id=r.user_id WHERE r.status='open' ORDER BY r.id DESC LIMIT 50")); } catch (PDOException $e) { }
  return ['summary' => ['country_rooms' => count($country), 'active_7d' => count(array_filter($country, fn($r) => $r['messages_7d'] > 0)), 'quiet' => count(array_filter($country, fn($r) => $r['quiet'])),
    'messages_7d' => array_sum(array_column($out, 'messages_7d')), 'open_reports' => array_sum($rep)], 'rooms' => $out, 'reports' => $reports];
});
