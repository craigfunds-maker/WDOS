<?php
declare(strict_types=1);
/* v109.138 (Azeez, 30 Dec 2026): "hq staff should be able to click and message each other, call each other, send files, links, media
 * (which can be viewed or downloaded on WDOS), profile with designation". HQ staff chat: a direct conversation between any two staff
 * logins and one team conversation for all of WODDI HQ. Files go into the WDOS document store; a file shared in a direct conversation
 * opens only for the two people in it (and whoever uploaded it). Every route is HQ only and checks the conversation on the server. */

const SC_FILE_MAX = 50 * 1048576;      // a file in staff chat: documents, pictures, voice notes and videos up to 50 MB

function sc_staff_sql(): string { return "u.role IN ('hq_admin','super_admin') AND u.status='active'"; }
/** The team conversation (one for all HQ staff), made the first time it is needed. */
function sc_team_id(): int {
  $id = val("SELECT id FROM staff_threads WHERE kind='team' AND lo_id=0 AND hi_id=0");
  if ($id) return (int) $id;
  try { return ins("INSERT INTO staff_threads (kind,lo_id,hi_id,title,created_at) VALUES ('team',0,0,'WODDI HQ staff',?)", [now()]); }
  catch (PDOException $e) { return (int) val("SELECT id FROM staff_threads WHERE kind='team' AND lo_id=0 AND hi_id=0"); }
}
/** The conversation, if she may read it. */
function sc_thread(array $u, int $id): array {
  $t = row('SELECT * FROM staff_threads WHERE id=?', [$id]);
  if (!$t) fail(404, 'That conversation was not found.', 'not_found');
  if ($t['kind'] === 'direct' && (int) $t['lo_id'] !== (int) $u['id'] && (int) $t['hi_id'] !== (int) $u['id']) fail(403, 'This conversation is between two other members of staff.', 'forbidden');
  return $t;
}
function sc_members(array $t): array {
  if ($t['kind'] === 'team') return array_map('intval', array_column(rows('SELECT u.id FROM users u WHERE ' . sc_staff_sql()), 'id'));
  return [(int) $t['lo_id'], (int) $t['hi_id']];
}
function sc_designation(array $r): string {
  $d = trim((string) ($r['designation'] ?? ''));
  if ($d === '' && !empty($r['staff_role']) && isset(STAFF_ROLES[$r['staff_role']])) $d = STAFF_ROLES[$r['staff_role']]['designation'];
  return $d !== '' ? $d : 'WODDI HQ';
}
function sc_person(array $r): array {
  $seen = $r['last_seen_at'] ?? null;
  return ['id' => (int) $r['id'], 'first_name' => (string) $r['first_name'], 'last_name' => (string) $r['last_name'], 'name' => trim($r['first_name'] . ' ' . $r['last_name']),
    'has_photo' => (int) ($r['has_photo'] ?? 0), 'designation' => sc_designation($r), 'last_seen_at' => $seen,
    'online' => $seen !== null && strtotime($seen . ' UTC') > time() - 150, 'super' => ($r['role'] ?? '') === 'super_admin'];
}
/** Is this file one shared in a direct staff conversation she is not part of? Then nobody else at HQ may open it. */
function sc_file_blocked(array $u, int $fileId): bool {
  try {
    $links = rows("SELECT owner_id FROM doc_links WHERE file_id=? AND owner_type='staffchat' AND removed_at IS NULL", [$fileId]);
    if (!$links) return false;
    if ((int) val('SELECT uploaded_by FROM doc_files WHERE id=?', [$fileId]) === (int) $u['id']) return false;
    foreach ($links as $l) { $t = row('SELECT * FROM staff_threads WHERE id=?', [(int) $l['owner_id']]); if ($t && in_array((int) $u['id'], sc_members($t), true)) return false; }
    return true;
  } catch (PDOException $e) { return false; }
}
function sc_files(array $msgs): array {
  $ids = []; foreach ($msgs as $m) foreach (array_filter(explode(',', (string) $m['files'])) as $f) $ids[] = (int) $f;
  if (!$ids) return [];
  $o = []; foreach (rows('SELECT id, name, mime, size FROM doc_files WHERE id IN (' . implode(',', array_unique($ids)) . ')') as $f) $o[(int) $f['id']] = ['id' => (int) $f['id'], 'name' => $f['name'], 'mime' => $f['mime'], 'size' => (int) $f['size']];
  return $o;
}
function sc_shape(array $m, array $files, int $me): array {
  $fs = []; foreach (array_filter(explode(',', (string) $m['files'])) as $f) if (isset($files[(int) $f])) $fs[] = $files[(int) $f];
  return ['id' => (int) $m['id'], 'body' => $m['deleted_at'] ? '' : (string) $m['body'], 'files' => $m['deleted_at'] ? [] : $fs, 'created_at' => $m['created_at'], 'deleted' => (bool) $m['deleted_at'],
    'mine' => (int) $m['sender_id'] === $me, 'reply_to' => $m['reply_to'] ? (int) $m['reply_to'] : null,
    'sender' => ['id' => (int) $m['sender_id'], 'name' => trim($m['first_name'] . ' ' . $m['last_name']), 'has_photo' => (int) $m['has_photo'], 'designation' => sc_designation($m)]];
}
function sc_unread(int $threadId, int $me): int {
  $last = (int) (val('SELECT last_id FROM staff_reads WHERE thread_id=? AND user_id=?', [$threadId, $me]) ?? 0);
  return (int) val('SELECT COUNT(*) FROM staff_msgs WHERE thread_id=? AND sender_id<>? AND deleted_at IS NULL AND id>?', [$threadId, $me, $last]);
}
function sc_unread_total(int $me): int {
  try {
    return (int) val("SELECT COUNT(*) FROM staff_msgs m JOIN staff_threads t ON t.id=m.thread_id LEFT JOIN staff_reads r ON r.thread_id=m.thread_id AND r.user_id=?
      WHERE m.sender_id<>? AND m.deleted_at IS NULL AND m.id > COALESCE(r.last_id, 0) AND (t.kind='team' OR t.lo_id=? OR t.hi_id=?)", [$me, $me, $me, $me]);
  } catch (PDOException $e) { return 0; }
}

/* ---- the list: every member of staff, the team conversation, and her own conversations ---- */
route('GET', '/hq/staffchat', function () {
  $u = require_hq(); $me = (int) $u['id']; $team = sc_team_id();
  $mine = []; foreach (rows("SELECT * FROM staff_threads WHERE kind='direct' AND (lo_id=? OR hi_id=?)", [$me, $me]) as $t) $mine[(int) $t['lo_id'] === $me ? (int) $t['hi_id'] : (int) $t['lo_id']] = $t;
  $staff = [];
  foreach (rows('SELECT u.id, u.first_name, u.last_name, u.has_photo, u.designation, u.staff_role, u.role, u.last_seen_at FROM users u WHERE ' . sc_staff_sql() . ' ORDER BY u.first_name, u.last_name') as $r) {
    $p = sc_person($r); $t = $mine[$p['id']] ?? null; $p['me'] = $p['id'] === $me;
    $p['thread_id'] = $t ? (int) $t['id'] : null; $p['last_at'] = $t['last_at'] ?? null; $p['last_snippet'] = $t ? (string) $t['last_snippet'] : ''; $p['unread'] = $t ? sc_unread((int) $t['id'], $me) : 0;
    $staff[] = $p;
  }
  $tt = row('SELECT * FROM staff_threads WHERE id=?', [$team]);
  return ['me' => $me, 'staff' => $staff, 'team' => ['id' => $team, 'title' => 'WODDI HQ staff', 'last_at' => $tt['last_at'], 'last_snippet' => (string) $tt['last_snippet'], 'unread' => sc_unread($team, $me), 'members' => count($staff)],
    'unread' => sc_unread_total($me), 'max_mb' => intdiv(SC_FILE_MAX, 1048576)];
});
route('GET', '/hq/staffchat/unread', function () { $u = require_hq(); return ['unread' => sc_unread_total((int) $u['id'])]; });
/** Open (or make) the direct conversation with another member of staff. */
route('POST', '/hq/staffchat/open', function () {
  $u = require_hq(); $me = (int) $u['id']; $to = (int) (body()['user_id'] ?? 0);
  if ($to === $me) fail(422, 'Choose someone else to write to.', 'user_id');
  if (!val('SELECT 1 FROM users u WHERE u.id=? AND ' . sc_staff_sql(), [$to])) fail(404, 'That member of staff was not found.', 'not_found');
  $lo = min($me, $to); $hi = max($me, $to);
  $id = val("SELECT id FROM staff_threads WHERE kind='direct' AND lo_id=? AND hi_id=?", [$lo, $hi]);
  if (!$id) { try { $id = ins("INSERT INTO staff_threads (kind,lo_id,hi_id,created_at) VALUES ('direct',?,?,?)", [$lo, $hi, now()]); } catch (PDOException $e) { $id = val("SELECT id FROM staff_threads WHERE kind='direct' AND lo_id=? AND hi_id=?", [$lo, $hi]); } }
  return ['thread_id' => (int) $id];
});
/** The messages of a conversation: the latest 60, those after a message (the live view asks every few seconds), or older ones. */
route('GET', '/hq/staffchat/t/(\d+)', function ($id) {
  $u = require_hq(); $me = (int) $u['id']; $t = sc_thread($u, (int) $id);
  $sql = 'SELECT m.*, u.first_name, u.last_name, u.has_photo, u.designation, u.staff_role FROM staff_msgs m JOIN users u ON u.id=m.sender_id WHERE m.thread_id=?';
  $after = (int) ($_GET['after'] ?? 0); $before = (int) ($_GET['before'] ?? 0);
  if ($before) $msgs = array_reverse(rows("$sql AND m.id<? ORDER BY m.id DESC LIMIT 60", [(int) $id, $before]));
  elseif ($after) $msgs = rows("$sql AND m.id>? ORDER BY m.id LIMIT 200", [(int) $id, $after]);
  else $msgs = array_reverse(rows("$sql ORDER BY m.id DESC LIMIT 60", [(int) $id]));
  $files = sc_files($msgs); $max = 0; foreach ($msgs as $m) $max = max($max, (int) $m['id']);
  q('INSERT INTO staff_reads (thread_id,user_id,last_id,active_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE last_id=GREATEST(last_id,VALUES(last_id)), active_at=VALUES(active_at)', [(int) $id, $me, $max, now()]);
  if (!$after && !$before) q("UPDATE notifications SET read_at=? WHERE user_id=? AND kind='message' AND read_at IS NULL AND url=?", [now(), $me, '#/hq/chat/' . (int) $id]);
  $other = null;
  if ($t['kind'] === 'direct') { $oid = (int) $t['lo_id'] === $me ? (int) $t['hi_id'] : (int) $t['lo_id']; $r = row('SELECT id, first_name, last_name, has_photo, designation, staff_role, role, last_seen_at, status FROM users WHERE id=?', [$oid]); if ($r) $other = sc_person($r) + ['active' => $r['status'] === 'active']; }
  // what the other person has read, for the ticks under her own messages
  $seen = $t['kind'] === 'direct' && $other ? (int) (val('SELECT last_id FROM staff_reads WHERE thread_id=? AND user_id=?', [(int) $id, $other['id']]) ?? 0) : 0;
  return ['thread' => ['id' => (int) $t['id'], 'kind' => $t['kind'], 'title' => $t['kind'] === 'team' ? 'WODDI HQ staff' : ($other['name'] ?? ''), 'person' => $other, 'members' => count(sc_members($t)), 'seen_upto' => $seen],
    'messages' => array_map(fn($m) => sc_shape($m, $files, $me), $msgs), 'more' => !$after && count($msgs) === 60];
});
route('POST', '/hq/staffchat/t/(\d+)', function ($id) {
  $u = require_hq(); $me = (int) $u['id']; $t = sc_thread($u, (int) $id); $b = body();
  $text = trim(str_in('body', 6000)); $files = array_values(array_unique(array_filter(array_map('intval', is_array($b['files'] ?? null) ? $b['files'] : []))));
  if ($text === '' && !$files) fail(422, 'Write a message or add a file.', 'body');
  if (count($files) > 10) fail(422, 'Send at most ten files in one message.', 'files');
  foreach ($files as $f) if (!val('SELECT 1 FROM doc_files WHERE id=? AND uploaded_by=?', [$f, $me])) fail(422, 'Upload the file again, then send it.', 'files');
  throttle('staffchat:' . $me, 240, 3600); throttle_hit('staffchat:' . $me);
  $reply = (int) ($b['reply_to'] ?? 0); if ($reply && !val('SELECT 1 FROM staff_msgs WHERE id=? AND thread_id=?', [$reply, (int) $id])) $reply = 0;
  $n = now();
  $mid = ins('INSERT INTO staff_msgs (thread_id,sender_id,body,files,reply_to,created_at) VALUES (?,?,?,?,?,?)', [(int) $id, $me, $text, implode(',', $files), $reply ?: null, $n]);
  foreach ($files as $f) doc_link($f, 'staffchat', (int) $id, 'shared', $me);
  $snippet = $text !== '' ? mb_substr(preg_replace('/\s+/u', ' ', $text), 0, 190) : (count($files) === 1 ? 'Sent a file' : 'Sent ' . count($files) . ' files');
  q('UPDATE staff_threads SET last_at=?, last_sender=?, last_snippet=? WHERE id=?', [$n, $me, $snippet, (int) $id]);
  q('INSERT INTO staff_reads (thread_id,user_id,last_id,active_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE last_id=GREATEST(last_id,VALUES(last_id)), active_at=VALUES(active_at)', [(int) $id, $me, $mid, $n]);
  // everyone else in the conversation is told, unless she has it open on her screen right now
  $from = trim($u['first_name'] . ' ' . $u['last_name']); $title = $t['kind'] === 'team' ? $from . ' in WODDI HQ staff' : 'Message from ' . $from;
  $body = sc_designation($u) . ': ' . $snippet; $told = 0;
  foreach (sc_members($t) as $uid) {
    if ($uid === $me) continue;
    $act = val('SELECT active_at FROM staff_reads WHERE thread_id=? AND user_id=?', [(int) $id, $uid]);
    if ($act && strtotime($act . ' UTC') > time() - 20) continue;
    notify($uid, 'message', $title, $body, '#/hq/chat/' . (int) $id); $told++;
  }
  log_activity($me, $t['kind'] === 'direct' ? ((int) $t['lo_id'] === $me ? (int) $t['hi_id'] : (int) $t['lo_id']) : null, 'staff_chat_sent', $t['kind'] === 'team' ? 'Team conversation' : 'Direct conversation', 'staff_thread', (int) $id);
  return ['ok' => true, 'id' => $mid, 'told' => $told];
});
/** She takes back her own message: the words and files go; the conversation shows that a message was deleted. */
route('POST', '/hq/staffchat/m/(\d+)/delete', function ($mid) {
  $u = require_hq(); $m = row('SELECT * FROM staff_msgs WHERE id=? AND sender_id=?', [(int) $mid, (int) $u['id']]);
  if (!$m) fail(404, 'That message was not found.', 'not_found');
  q('UPDATE staff_msgs SET deleted_at=? WHERE id=?', [now(), (int) $mid]);
  foreach (array_filter(explode(',', (string) $m['files'])) as $f) q("UPDATE doc_links SET removed_at=? WHERE file_id=? AND owner_type='staffchat' AND owner_id=?", [now(), (int) $f, (int) $m['thread_id']]);
  return ['ok' => true];
});
/** Everything shared with her: files and links from her conversations, newest first, searchable. Opens or downloads in WDOS. */
route('GET', '/hq/staffchat/shared', function () {
  $u = require_hq(); $me = (int) $u['id']; $q = trim((string) ($_GET['q'] ?? '')); $kind = (string) ($_GET['kind'] ?? '');
  $tids = array_map('intval', array_column(rows("SELECT id FROM staff_threads WHERE kind='team' OR lo_id=? OR hi_id=?", [$me, $me]), 'id'));
  if (!$tids) return ['files' => [], 'links' => []];
  $msgs = rows('SELECT m.*, u.first_name, u.last_name, u.has_photo, u.designation, u.staff_role, t.kind tkind, t.lo_id, t.hi_id FROM staff_msgs m JOIN users u ON u.id=m.sender_id JOIN staff_threads t ON t.id=m.thread_id
    WHERE m.thread_id IN (' . implode(',', $tids) . ") AND m.deleted_at IS NULL AND (m.files<>'' OR m.body LIKE '%http%') ORDER BY m.id DESC LIMIT 600");
  $files = sc_files($msgs); $outF = []; $outL = [];
  $names = []; foreach (rows('SELECT id, first_name, last_name FROM users WHERE id IN (' . implode(',', array_unique(array_merge([0], array_map(fn($m) => (int) $m['lo_id'], $msgs), array_map(fn($m) => (int) $m['hi_id'], $msgs)))) . ')') as $r) $names[(int) $r['id']] = trim($r['first_name'] . ' ' . $r['last_name']);
  foreach ($msgs as $m) {
    $where = $m['tkind'] === 'team' ? 'WODDI HQ staff' : ($names[(int) $m['lo_id'] === $me ? (int) $m['hi_id'] : (int) $m['lo_id']] ?? '');
    $by = trim($m['first_name'] . ' ' . $m['last_name']);
    foreach (array_filter(explode(',', (string) $m['files'])) as $f) if (isset($files[(int) $f])) {
      $x = $files[(int) $f]; $type = str_starts_with($x['mime'], 'image/') ? 'picture' : (str_starts_with($x['mime'], 'video/') ? 'video' : (str_starts_with($x['mime'], 'audio/') ? 'audio' : 'document'));
      if ($kind !== '' && $kind !== $type) continue;
      if ($q !== '' && mb_stripos($x['name'] . ' ' . $by . ' ' . $where, $q) === false) continue;
      $outF[] = $x + ['type' => $type, 'by' => $by, 'where' => $where, 'thread_id' => (int) $m['thread_id'], 'at' => $m['created_at']];
    }
    if ($kind === '' || $kind === 'link') if (preg_match_all('#https?://[^\s<>"]+#i', (string) $m['body'], $x)) foreach (array_unique($x[0]) as $l) {
      $l = rtrim($l, '.,;:!?)\'"'); if ($q !== '' && mb_stripos($l . ' ' . $by . ' ' . $where, $q) === false) continue;
      $outL[] = ['url' => $l, 'by' => $by, 'where' => $where, 'thread_id' => (int) $m['thread_id'], 'at' => $m['created_at']];
    }
  }
  return ['files' => array_slice($outF, 0, 300), 'links' => array_slice($outL, 0, 300)];
});
/** A staff profile: name, photo, designation, the role's work and reporting line, and when she was last on WDOS. */
route('GET', '/hq/staffchat/person/(\d+)', function ($id) {
  $u = require_hq();
  $r = row('SELECT u.id, u.first_name, u.last_name, u.has_photo, u.designation, u.staff_role, u.role, u.last_seen_at, u.email, u.phone, u.created_at FROM users u WHERE u.id=? AND ' . sc_staff_sql(), [(int) $id]);
  if (!$r) fail(404, 'That member of staff was not found.', 'not_found');
  $p = sc_person($r) + ['email' => (string) $r['email'], 'phone' => (string) $r['phone'], 'since' => $r['created_at'], 'role' => null];
  if (!empty($r['staff_role']) && isset(STAFF_ROLES[$r['staff_role']])) {
    $k = $r['staff_role']; $R = STAFF_ROLES[$k]; $to = sr_reports_to($k);
    $p['role'] = ['designation' => $R['designation'], 'duties' => $R['duties'], 'reports_to' => $to ? ['designation' => STAFF_ROLES[$to]['designation'], 'people' => sr_holders($to)] : null,
      'team' => array_values(array_map(fn($x) => ['designation' => STAFF_ROLES[$x]['designation'], 'people' => sr_holders($x)], array_filter(array_keys(STAFF_ROLES), fn($x) => $x !== $k && sr_reports_to($x) === $k)))];
  }
  return ['person' => $p, 'can_call' => (int) $id !== (int) $u['id']];
});
