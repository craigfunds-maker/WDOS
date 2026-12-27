<?php
declare(strict_types=1);
/* v109.47: region rooms (Azeez, 22 Nov 2026: "group chat for each region ... community forum for leadership region as well must work, they
 * should be able to share link, document, photo, video").
 * One room for every region of the structure (country, state or region, LGA or district, ward or community cluster) in each network.
 * Its members are the volunteer leaders serving in that region. A leader opens the rooms on her own line (her country, her state, down to her
 * own place) and the rooms of the regions under her. The State Envoy opens her country and state rooms in both networks. HQ opens every room.
 * Each room has a group chat and a forum (topics with replies). Attachments are WDOS files, readable only by people who may open the room.
 * Shared functions here (doc_can reads them for files); the routes are in rooms.php. */

const ROOM_MAX_FILES = 6;

/** The room key: network and the place, written so spelling differences meet in one room. */
function rm_key(string $net, array $n): string {
  return $net . ':' . strtoupper($n['cc']) . ':' . lm_k($n['state']) . ':' . lm_k($n['lga']) . ':' . lm_k($n['comm']);
}
/** The place and network from the request (query or body). */
function rm_in(array $src): array {
  foreach (['cc', 'state', 'lga', 'comm'] as $k) $_GET[$k] = (string) ($src[$k] ?? '');
  $_GET['chapter'] = '';
  $n = lm_node_in(); $net = strtoupper((string) ($src['network'] ?? ''));
  if (!in_array($net, ['WGMN', 'WNNN'], true)) fail(422, 'Choose the network.', 'network');
  if (lm_depth($n) < 1) fail(422, 'Choose the region.', 'region');
  return [$net, $n];
}
/** May this person open the room of $n in network $net? Returns a reason-free bool; never fails. */
function rm_can(array $u, string $net, array $n): bool {
  if (is_hq($u)) return true;
  $d = lm_depth($n); if ($d < 1 || $d > 4) return false;
  if (($u['role'] ?? '') === 'envoy') {
    $e = row('SELECT country_code, state_region FROM envoys WHERE user_id=?', [(int) $u['id']]); if (!$e) return false;
    $mine = ['cc' => (string) $e['country_code'], 'state' => (string) $e['state_region'], 'lga' => '', 'comm' => '', 'chapter' => 0];
    return $d <= 2 && $mine['cc'] !== '' && lm_inside($mine, $n) && ($d === 1 || $mine['state'] !== '');
  }
  $s = lm_seat_of((int) $u['id']); if (!$s || $s['network'] !== $net) return false;
  $root = lm_cut($s['place'], min(4, $s['depth']));
  return lm_inside($n, $root) || lm_inside($root, $n);           // her region and the regions under it, and every region above her
}
/** The leaders who belong to a room: everyone serving inside the region, in that network; State Envoys in their country and state rooms. */
function rm_members(string $net, array $n): array {
  $out = []; $seen = [];
  foreach (lm_seats() as $s) if ($s['network'] === $net && lm_inside($s['place'], $n) && !isset($seen[$s['user_id']])) {
    $seen[$s['user_id']] = 1;
    $out[] = ['id' => $s['user_id'], 'first_name' => $s['person']['first_name'], 'last_name' => $s['person']['last_name'], 'has_photo' => $s['person']['has_photo'], 'last_seen_at' => $s['person']['last_seen_at'],
      'title' => lm_title($s['position_code'], $s['network'], $s['place']['cc']), 'place' => lm_place_name(lm_cut($s['place'], $s['depth'])), 'rank' => $s['rank']];
  }
  if (lm_depth($n) <= 2 && $n['cc'] !== '') {
    $w = 'e.country_code=?'; $p = [$n['cc']]; if (lm_depth($n) === 2) { $w .= ' AND LOWER(e.state_region)=LOWER(?)'; $p[] = $n['state']; }
    foreach (rows("SELECT u.id, u.first_name, u.last_name, u.has_photo, u.last_seen_at, e.state_region FROM envoys e JOIN users u ON u.id=e.user_id WHERE $w AND u.status='active' AND e.status<>'ended'", $p) as $e)
      if (!isset($seen[(int) $e['id']])) { $seen[(int) $e['id']] = 1; $out[] = ['id' => (int) $e['id'], 'first_name' => $e['first_name'], 'last_name' => $e['last_name'], 'has_photo' => (int) $e['has_photo'], 'last_seen_at' => $e['last_seen_at'], 'title' => 'State Envoy', 'place' => $e['state_region'], 'rank' => 50]; }
  }
  usort($out, fn($a, $b) => [$a['rank'], $a['last_name']] <=> [$b['rank'], $b['last_name']]);
  return $out;
}
/** The rooms on a person's own line, from her country down to her own region (each with its network). */
function rm_mine(array $u): array {
  $out = [];
  if (($u['role'] ?? '') === 'envoy') {
    $e = row('SELECT country_code, state_region FROM envoys WHERE user_id=?', [(int) $u['id']]); if (!$e || !$e['country_code']) return [];
    $n = ['cc' => (string) $e['country_code'], 'state' => (string) $e['state_region'], 'lga' => '', 'comm' => '', 'chapter' => 0];
    foreach (['WGMN', 'WNNN'] as $net) for ($d = 1; $d <= ($n['state'] !== '' ? 2 : 1); $d++) $out[] = [$net, lm_cut($n, $d)];
    return $out;
  }
  $s = lm_seat_of((int) $u['id']); if (!$s) return [];
  for ($d = 1; $d <= min(4, $s['depth']); $d++) $out[] = [$s['network'], lm_cut($s['place'], $d)];
  return $out;
}
/** For WDOS file access: may this person read a file attached in a room? */
function rm_file_ok(array $u, int $msgId): bool {
  try { $m = row('SELECT room_net, room_place FROM room_msgs WHERE id=?', [$msgId]); } catch (PDOException $e) { return false; }
  if (!$m) return false; $n = json_decode((string) $m['room_place'], true); if (!is_array($n)) return false;
  return rm_can($u, (string) $m['room_net'], $n + ['chapter' => 0]);
}

/* ---- v109.134: WhatsApp-style group features (Azeez, 27 Dec 2026). Instant phone alerts for every message, replies, @mentions,
 * pins, polls, voice notes (audio files), "seen by", who may post (open / announce / locked), mutes and reports. HQ sees every room. */
const ROOM_MODES = ['open', 'announce', 'locked'];
const ROOM_MAX_PINS = 5;
const ROOM_FILE_WORDS = ['en' => 'Sent a file or voice note', 'fr' => 'A envoyé un fichier ou une note vocale', 'pt' => 'Enviou um ficheiro ou nota de voz', 'ar' => 'أرسلت ملفًا أو رسالة صوتية', 'sw' => 'Ametuma faili au ujumbe wa sauti'];
const ROOM_POLL_WORDS = ['en' => 'Poll', 'fr' => 'Sondage', 'pt' => 'Votação', 'ar' => 'استطلاع', 'sw' => 'Kura'];
const ROOM_MENTION_WORDS = ['en' => 'mentioned you in', 'fr' => 'vous a mentionnée dans', 'pt' => 'mencionou você em', 'ar' => 'أشارت إليكِ في', 'sw' => 'amekutaja katika'];
function rm_url(string $net, array $n): string {
  $q = ['network=' . $net]; foreach (['cc', 'state', 'lga', 'comm'] as $k) if (($n[$k] ?? '') !== '') $q[] = $k . '=' . rawurlencode((string) $n[$k]);
  return '#/rooms/r?' . implode('&', $q);
}
function rm_mode(string $k): string { try { $m = val('SELECT mode FROM room_settings WHERE room=?', [$k]); } catch (PDOException $e) { $m = null; } return in_array($m, ROOM_MODES, true) ? (string) $m : 'open'; }
function rm_muted_until(string $k, int $uid): ?string { try { $t = val('SELECT until_at FROM room_mutes WHERE room=? AND user_id=? AND until_at>?', [$k, $uid, now()]); } catch (PDOException $e) { return null; } return $t ? (string) $t : null; }
/** Why she may not post here right now, or null. HQ may always post. */
function rm_post_block(array $u, string $net, array $n): ?array {
  if (is_hq($u)) return null; $k = rm_key($net, $n); $mode = rm_mode($k);
  if ($mode === 'locked') return [423, 'WODDI HQ has paused posting in this room for now. You can still read it.', 'locked'];
  if ($mode === 'announce' && !rm_moderator($u, $net, $n)) return [403, 'For now only the leaders of this room post here. You can read, vote and react.', 'announce'];
  if ($t = rm_muted_until($k, (int) $u['id'])) return [403, 'You cannot post in this room until ' . $t . ' (UTC).', 'muted'];
  return null;
}
function rm_post_check(array $u, string $net, array $n): void { if ($b = rm_post_block($u, $net, $n)) fail($b[0], $b[1], $b[2]); }
/** The room of a message, as [net, place, key], or a 404. */
function rm_of_msg(int $id): array {
  $m = row('SELECT * FROM room_msgs WHERE id=? AND hidden_at IS NULL', [$id]); if (!$m) fail(404, 'That message was not found.', 'not_found');
  $n = (json_decode((string) $m['room_place'], true) ?: []) + ['cc' => '', 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0];
  return [$m, (string) $m['room_net'], $n, (string) $m['room']];
}
/** Mentions sent with a message: only people in the room count. */
function rm_clean_mentions($ids, string $net, array $n): array {
  if (!is_array($ids) || !$ids) return [];
  $in = array_column(rm_members($net, $n), 'id'); $out = [];
  foreach (array_slice($ids, 0, 20) as $i) if (in_array((int) $i, $in, true)) $out[] = (int) $i;
  return array_values(array_unique($out));
}
/** Every leader in the room is alerted at once: an in-app notice (one per room, kept fresh, not a flood) and a phone alert sent now,
 * day or night, that replaces the last one from the same room. Someone reading the room right now is not buzzed. A person mentioned
 * gets her own alert. A person who turned room alerts off in her settings keeps that choice, except when she is mentioned. */
function rm_alert(array $u, string $net, array $n, int $msgId, string $text, array $mentions = [], bool $isPoll = false): int {
  $k = rm_key($net, $n); $url = rm_url($net, $n); $place = lm_place_name($n); $who = work_name($u); $pushed = 0;
  $busy = []; try { foreach (rows('SELECT user_id FROM room_reads WHERE room=? AND active_at>?', [$k, gmdate('Y-m-d H:i:s', time() - 20)]) as $r) $busy[(int) $r['user_id']] = 1; } catch (PDOException $e) { }
  $text = trim(preg_replace('/\s+/u', ' ', $text));      // words, not emoji: some databases keep only three-byte characters
  $tag = 'room-' . substr(md5($k), 0, 12);
  foreach (rm_members($net, $n) as $m) {
    $uid = (int) $m['id']; if ($uid === (int) $u['id']) continue;
    $men = in_array($uid, $mentions, true); if (isset($busy[$uid]) && !$men) continue;
    $lang = (string) (val('SELECT lang FROM users WHERE id=?', [$uid]) ?: 'en');
    $title = $men ? $who . ' ' . (ROOM_MENTION_WORDS[$lang] ?? ROOM_MENTION_WORDS['en']) . ' ' . $place . ' (' . $net . ')' : $who . ' · ' . $place . ' (' . $net . ')';
    $body = mb_substr($isPoll ? (ROOM_POLL_WORDS[$lang] ?? ROOM_POLL_WORDS['en']) . ': ' . $text : ($text !== '' ? $text : (ROOM_FILE_WORDS[$lang] ?? ROOM_FILE_WORDS['en'])), 0, 200);
    $p = notify_prefs($uid)['room'] ?? ['in_app' => true, 'push' => true];
    if ($p['in_app'] || $men) {
      $nid = $men ? null : val("SELECT id FROM notifications WHERE user_id=? AND kind='room' AND url=? AND read_at IS NULL AND created_at>? ORDER BY id DESC LIMIT 1", [$uid, $url, gmdate('Y-m-d H:i:s', time() - 6 * 3600)]);
      if ($nid) q('UPDATE notifications SET title=?, body=?, created_at=? WHERE id=?', [mb_substr($title, 0, 160), $body, now(), (int) $nid]);
      else ins("INSERT INTO notifications (user_id,kind,title,body,url,created_at) VALUES (?,'room',?,?,?,?)", [$uid, mb_substr($title, 0, 160), $body, $url, now()]);
    }
    if ($p['push'] || $men) {
      $payload = json_encode(['title' => mb_substr($title, 0, 110), 'body' => $body, 'url' => $url, 'kind' => 'room', 'id' => $men ? 'mention-' . $msgId : $tag], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      $pushed += q('INSERT INTO push_outbox (subscription_id,payload,created_at) SELECT id, ?, ? FROM push_subscriptions WHERE user_id=?', [$payload, now(), $uid])->rowCount();
    }
  }
  if ($pushed) after_response(fn() => push_drain(80));
  return $pushed;
}
/** A poll's choices, counts and her own vote. */
function rm_poll(array $m, int $me): ?array {
  if ($m['kind'] !== 'poll') return null; $opts = json_decode((string) ($m['options'] ?? ''), true); if (!is_array($opts)) $opts = [];
  $c = array_fill(0, count($opts), 0); $mine = null;
  foreach (rows('SELECT user_id, opt FROM room_votes WHERE msg_id=?', [(int) $m['id']]) as $v) { if (isset($c[(int) $v['opt']])) $c[(int) $v['opt']]++; if ((int) $v['user_id'] === $me) $mine = (int) $v['opt']; }
  return ['options' => array_values($opts), 'counts' => $c, 'total' => array_sum($c), 'mine' => $mine];
}
/** What changes on older messages while she watches: pins, polls, "seen by" on her own messages, the room's posting rule. */
function rm_state(array $u, string $net, array $n): array {
  $k = rm_key($net, $n); $me = (int) $u['id']; $mod = rm_moderator($u, $net, $n);
  $pins = array_map(fn($p) => ['id' => (int) $p['id'], 'text' => mb_substr($p['kind'] === 'poll' ? '📊 ' . $p['body'] : ($p['body'] !== '' ? $p['body'] : '📎'), 0, 140), 'by' => $p['first_name']],
    rows("SELECT m.id, m.kind, m.body, u.first_name FROM room_msgs m JOIN users u ON u.id=m.user_id WHERE m.room=? AND m.pinned_at IS NOT NULL AND m.hidden_at IS NULL ORDER BY m.pinned_at DESC LIMIT " . ROOM_MAX_PINS, [$k]));
  $polls = []; foreach (rows("SELECT * FROM room_msgs WHERE room=? AND kind='poll' AND hidden_at IS NULL ORDER BY id DESC LIMIT 30", [$k]) as $p) $polls[(int) $p['id']] = rm_poll($p, $me);
  $memberIds = array_column(rm_members($net, $n), 'id'); $reads = [];
  foreach (rows('SELECT user_id, last_id FROM room_reads WHERE room=?', [$k]) as $r) if ((int) $r['user_id'] !== $me && in_array((int) $r['user_id'], $memberIds, true)) $reads[] = (int) $r['last_id'];
  $seen = []; foreach (rows("SELECT id FROM room_msgs WHERE room=? AND user_id=? AND kind IN ('chat','poll') AND hidden_at IS NULL ORDER BY id DESC LIMIT 30", [$k, $me]) as $r) { $id = (int) $r['id']; $seen[$id] = count(array_filter($reads, fn($l) => $l >= $id)); }
  $block = rm_post_block($u, $net, $n);
  $o = ['pins' => $pins, 'polls' => (object) $polls, 'seen' => (object) $seen, 'of' => max(0, count(array_diff($memberIds, [$me]))), 'mode' => rm_mode($k),
    'can_post' => $block === null, 'why_not' => $block ? $block[1] : '', 'muted_until' => rm_muted_until($k, $me), 'can_moderate' => $mod];
  if ($mod) { try { $o['open_reports'] = (int) val("SELECT COUNT(*) FROM room_reports WHERE room=? AND status='open'", [$k]); } catch (PDOException $e) { $o['open_reports'] = 0; } }
  return $o;
}
