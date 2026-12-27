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

/** v109.135: a members' group (every registered member of the country or chapter, with their leaders), not a leaders' room. */
function rm_all(array $n): bool { return ($n['aud'] ?? '') === 'all'; }
/** The room key: network and the place, written so spelling differences meet in one room. */
function rm_key(string $net, array $n): string {
  if (rm_all($n)) return !empty($n['chapter']) ? $net . '#ch' . (int) $n['chapter'] : $net . ':' . strtoupper($n['cc']) . '#all';      // v109.135: a members' group
  return $net . ':' . strtoupper($n['cc']) . ':' . lm_k($n['state']) . ':' . lm_k($n['lga']) . ':' . lm_k($n['comm']);
}
/** The place and network from the request (query or body). */
function rm_in(array $src): array {
  foreach (['cc', 'state', 'lga', 'comm'] as $k) $_GET[$k] = (string) ($src[$k] ?? '');
  $_GET['chapter'] = '';
  $n = lm_node_in(); $net = strtoupper((string) ($src['network'] ?? ''));
  if (!in_array($net, ['WGMN', 'WNNN'], true)) fail(422, 'Choose the network.', 'network');
  if (($src['aud'] ?? '') === 'all') {
    if (($ch = (int) ($src['chapter'] ?? 0)) > 0) {
      $c = row("SELECT id, network, country_code, state_region, lga, community FROM chapters WHERE id=? AND status<>'closed'", [$ch]);
      if (!$c || $c['network'] !== $net) fail(404, 'That chapter was not found.', 'not_found');
      $n = ['cc' => (string) $c['country_code'], 'state' => (string) $c['state_region'], 'lga' => (string) $c['lga'], 'comm' => (string) $c['community'], 'chapter' => (int) $c['id']];
    } else $n = lm_cut($n, 1);
    $n['aud'] = 'all';
  }
  if (lm_depth($n) < 1) fail(422, 'Choose the region.', 'region');
  return [$net, $n];
}
/** May this person open the room of $n in network $net? Returns a reason-free bool; never fails. */
function rm_can(array $u, string $net, array $n): bool {
  if (is_hq($u)) return true;
  $all = rm_all($n); $d = lm_depth($n); if (!$all && ($d < 1 || $d > 4)) return false;
  if (($u['role'] ?? '') === 'envoy') {
    $e = row('SELECT country_code, state_region FROM envoys WHERE user_id=?', [(int) $u['id']]); if (!$e) return false;
    if ($all) return empty($n['chapter']) && $e['country_code'] !== '' && $e['country_code'] === $n['cc'];
    $mine = ['cc' => (string) $e['country_code'], 'state' => (string) $e['state_region'], 'lga' => '', 'comm' => '', 'chapter' => 0];
    return $d <= 2 && $mine['cc'] !== '' && lm_inside($mine, $n) && ($d === 1 || $mine['state'] !== '');
  }
  $s = rm_seat((int) $u['id']);
  if ($s && $s['network'] === $net) {
    $root = $all ? lm_cut($s['place'], $s['depth']) : lm_cut($s['place'], min(4, $s['depth']));
    if (lm_inside($n, $root) || lm_inside($root, $n)) return true;           // her region and the regions under it, and every region above her
  }
  return $all && rm_is_member($u, $net, $n);
}
/** v109.135: a registered member of the network in that country (or that chapter). */
function rm_is_member(array $u, string $net, array $n): bool {
  $m = row('SELECT role, status, network, country_code, chapter_id FROM users WHERE id=?', [(int) $u['id']]);
  if (!$m || $m['role'] !== 'member' || $m['status'] !== 'active' || $m['network'] !== $net) return false;
  return !empty($n['chapter']) ? (int) $m['chapter_id'] === (int) $n['chapter'] : ($m['country_code'] !== '' && $m['country_code'] === $n['cc']);
}
/** Her serving seat; members without one are answered without reading every seat (the chat asks every few seconds). */
function rm_seat(int $uid): ?array { static $c = []; if (array_key_exists($uid, $c)) return $c[$uid];
  return $c[$uid] = val('SELECT 1 FROM seats WHERE user_id=? AND ends_at IS NULL LIMIT 1', [$uid]) ? lm_seat_of($uid) : null; }
/** Everyone in a room, as ids (one query for members, once per request). */
function rm_ids(string $net, array $n): array {
  static $c = []; $k = rm_key($net, $n); if (isset($c[$k])) return $c[$k];
  $ids = []; $lead = rm_all($n) ? lm_cut($n, lm_depth($n)) : $n;
  foreach (lm_seats() as $s) if ($s['network'] === $net && lm_inside($s['place'], $lead)) $ids[$s['user_id']] = 1;
  if (lm_depth($n) <= 2 && $n['cc'] !== '') foreach (rm_envoy_rows($n) as $e) $ids[(int) $e['id']] = 1;
  if (rm_all($n)) foreach (rows("SELECT id FROM users WHERE role='member' AND status='active' AND is_demo=0 AND network=? AND " . (!empty($n['chapter']) ? 'chapter_id=?' : 'country_code=?'), [$net, !empty($n['chapter']) ? (int) $n['chapter'] : $n['cc']]) as $r) $ids[(int) $r['id']] = 1;
  return $c[$k] = array_keys($ids);
}
function rm_envoy_rows(array $n): array {
  $w = 'e.country_code=?'; $p = [$n['cc']]; if (lm_depth($n) === 2) { $w .= ' AND LOWER(e.state_region)=LOWER(?)'; $p[] = $n['state']; }
  return rows("SELECT u.id, u.first_name, u.last_name, u.has_photo, u.last_seen_at, e.state_region FROM envoys e JOIN users u ON u.id=e.user_id WHERE $w AND u.status='active' AND e.status<>'ended'", $p);
}
/** The name people see: "Ghana leaders" for a leaders' room, "Ghana" for the members' group, the chapter's own name for a chapter. */
function rm_name(array $n): string { return lm_place_name(lm_cut($n, lm_depth($n))); }
/** The leaders who belong to a room: everyone serving inside the region, in that network; State Envoys in their country and state rooms. */
function rm_members(string $net, array $n): array {
  $out = []; $seen = []; $lead = rm_all($n) ? lm_cut($n, lm_depth($n)) : $n;
  foreach (lm_seats() as $s) if ($s['network'] === $net && lm_inside($s['place'], $lead) && !isset($seen[$s['user_id']])) {
    $seen[$s['user_id']] = 1;
    $out[] = ['id' => $s['user_id'], 'first_name' => $s['person']['first_name'], 'last_name' => $s['person']['last_name'], 'has_photo' => $s['person']['has_photo'], 'last_seen_at' => $s['person']['last_seen_at'],
      'title' => lm_title($s['position_code'], $s['network'], $s['place']['cc']), 'place' => lm_place_name(lm_cut($s['place'], $s['depth'])), 'rank' => $s['rank']];
  }
  if (lm_depth($n) <= 2 && $n['cc'] !== '') {
    foreach (rm_envoy_rows($n) as $e)
      if (!isset($seen[(int) $e['id']])) { $seen[(int) $e['id']] = 1; $out[] = ['id' => (int) $e['id'], 'first_name' => $e['first_name'], 'last_name' => $e['last_name'], 'has_photo' => (int) $e['has_photo'], 'last_seen_at' => $e['last_seen_at'], 'title' => 'State Envoy', 'place' => $e['state_region'], 'rank' => 50]; }
  }
  if (rm_all($n)) foreach (rows("SELECT id, first_name, last_name, has_photo, last_seen_at, state_region FROM users WHERE role='member' AND status='active' AND is_demo=0 AND network=? AND " . (!empty($n['chapter']) ? 'chapter_id=?' : 'country_code=?') . ' ORDER BY first_name LIMIT 3000', [$net, !empty($n['chapter']) ? (int) $n['chapter'] : $n['cc']]) as $m)
    if (!isset($seen[(int) $m['id']])) { $seen[(int) $m['id']] = 1; $out[] = ['id' => (int) $m['id'], 'first_name' => $m['first_name'], 'last_name' => $m['last_name'], 'has_photo' => (int) $m['has_photo'], 'last_seen_at' => $m['last_seen_at'], 'title' => 'Member', 'place' => $m['state_region'], 'rank' => 900]; }
  usort($out, fn($a, $b) => [$a['rank'], $a['rank'] === 900 ? $a['first_name'] : $a['last_name']] <=> [$b['rank'], $b['rank'] === 900 ? $b['first_name'] : $b['last_name']]);
  return $out;
}
/** The rooms on a person's own line, from her country down to her own region (each with its network). */
function rm_mine(array $u): array {
  $out = []; $all = fn(array $n) => lm_cut($n, 1) + ['aud' => 'all'];
  if (($u['role'] ?? '') === 'envoy') {
    $e = row('SELECT country_code, state_region FROM envoys WHERE user_id=?', [(int) $u['id']]); if (!$e || !$e['country_code']) return [];
    $n = ['cc' => (string) $e['country_code'], 'state' => (string) $e['state_region'], 'lga' => '', 'comm' => '', 'chapter' => 0];
    foreach (['WGMN', 'WNNN'] as $net) { $out[] = [$net, $all($n)]; for ($d = 1; $d <= ($n['state'] !== '' ? 2 : 1); $d++) $out[] = [$net, lm_cut($n, $d)]; }
    return $out;
  }
  $s = rm_seat((int) $u['id']); $m = row('SELECT role, status, network, country_code, chapter_id FROM users WHERE id=?', [(int) $u['id']]);
  if ($s) { $out[] = [$s['network'], $all($s['place'])]; for ($d = 1; $d <= min(4, $s['depth']); $d++) $out[] = [$s['network'], lm_cut($s['place'], $d)]; }
  elseif ($m && $m['role'] === 'member' && $m['status'] === 'active' && $m['network'] && $m['country_code']) $out[] = [(string) $m['network'], ['cc' => (string) $m['country_code'], 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0, 'aud' => 'all']];
  $ch = $s && $s['depth'] === 5 ? (int) $s['place']['chapter'] : (int) ($m['chapter_id'] ?? 0);
  if ($ch && ($c = row("SELECT id, network, country_code, state_region, lga, community FROM chapters WHERE id=? AND status<>'closed'", [$ch])))
    $out[] = [(string) $c['network'], ['cc' => (string) $c['country_code'], 'state' => (string) $c['state_region'], 'lga' => (string) $c['lga'], 'comm' => (string) $c['community'], 'chapter' => $ch, 'aud' => 'all']];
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
const ROOM_LEADERS_WORDS = ['en' => 'leaders', 'fr' => 'responsables', 'pt' => 'líderes', 'ar' => 'القائدات', 'sw' => 'viongozi'];
const ROOM_MEET_WORDS = ['en' => 'Meeting', 'fr' => 'Réunion', 'pt' => 'Reunião', 'ar' => 'اجتماع', 'sw' => 'Mkutano'];
const ROOM_MINUTES_WORDS = ['en' => 'Meeting minutes', 'fr' => 'Compte rendu de réunion', 'pt' => 'Ata da reunião', 'ar' => 'محضر الاجتماع', 'sw' => 'Kumbukumbu za mkutano'];
const ROOM_REACTS = ['like', 'love', 'laugh', 'wow', 'sad', 'pray'];
const ROOM_KINDS = "'chat','poll','meet'";
const ROOM_MENTION_WORDS = ['en' => 'mentioned you in', 'fr' => 'vous a mentionnée dans', 'pt' => 'mencionou você em', 'ar' => 'أشارت إليكِ في', 'sw' => 'amekutaja katika'];
function rm_url(string $net, array $n): string {
  if (rm_all($n)) return '#/rooms/r?network=' . $net . '&cc=' . rawurlencode((string) $n['cc']) . (!empty($n['chapter']) ? '&chapter=' . (int) $n['chapter'] : '') . '&aud=all';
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
  $in = rm_ids($net, $n); $out = [];
  foreach (array_slice($ids, 0, 20) as $i) if (in_array((int) $i, $in, true)) $out[] = (int) $i;
  return array_values(array_unique($out));
}
/** Every leader in the room is alerted at once: an in-app notice (one per room, kept fresh, not a flood) and a phone alert sent now,
 * day or night, that replaces the last one from the same room. Someone reading the room right now is not buzzed. A person mentioned
 * gets her own alert. A person who turned room alerts off in her settings keeps that choice, except when she is mentioned. */
function rm_alert(array $u, string $net, array $n, int $msgId, string $text, array $mentions = [], bool $isPoll = false, string $what = ''): int {
  $k = rm_key($net, $n); $url = rm_url($net, $n); $who = work_name($u); $pushed = 0; $me = (int) $u['id'];
  $ids = array_values(array_diff(rm_ids($net, $n), [$me])); if (!$ids) { rm_alerted($msgId, 0); return 0; } $in = lm_in($ids);
  $busy = $quiet = []; try { foreach (rows('SELECT user_id, quiet, active_at>? busy FROM room_reads WHERE room=?', [gmdate('Y-m-d H:i:s', time() - 20), $k]) as $r) { if ($r['busy']) $busy[(int) $r['user_id']] = 1; if ((int) $r['quiet']) $quiet[(int) $r['user_id']] = 1; } } catch (PDOException $e) { }
  $text = trim(preg_replace('/\s+/u', ' ', $text));      // words, not emoji: some databases keep only three-byte characters
  $tag = 'room-' . substr(md5($k), 0, 12); $place = rm_name($n) . (rm_all($n) ? '' : ' ' . '{leaders}') . ' (' . $net . ')';
  $pref = []; foreach (rows("SELECT user_id, in_app, push FROM notification_prefs WHERE kind='room' AND user_id IN ($in)") as $r) $pref[(int) $r['user_id']] = [(int) $r['in_app'] === 1, (int) $r['push'] === 1];
  $fresh = []; foreach (rows("SELECT MAX(id) id, user_id FROM notifications WHERE kind='room' AND url=? AND read_at IS NULL AND created_at>? AND user_id IN ($in) GROUP BY user_id", [$url, gmdate('Y-m-d H:i:s', time() - 6 * 3600)]) as $r) $fresh[(int) $r['user_id']] = (int) $r['id'];
  $words = function (string $lang, bool $men) use ($who, $place, $isPoll, $text, $what): array {
    $w = fn(array $a) => $a[$lang] ?? $a['en']; $pl = str_replace('{leaders}', $w(ROOM_LEADERS_WORDS), $place);
    $pre = $isPoll ? $w(ROOM_POLL_WORDS) . ': ' : ($what === 'meet' ? $w(ROOM_MEET_WORDS) . ': ' : ($what === 'minutes' ? $w(ROOM_MINUTES_WORDS) . ': ' : ''));
    return [mb_substr($men ? $who . ' ' . $w(ROOM_MENTION_WORDS) . ' ' . $pl : $who . ' · ' . $pl, 0, 160), mb_substr($text !== '' ? $pre . $text : ($pre !== '' ? rtrim($pre, ': ') : $w(ROOM_FILE_WORDS)), 0, 200)];
  };
  // one write per language for everyone alerted the same way, so a group of a thousand is told as quickly as a group of ten
  $byLang = [];
  foreach (rows("SELECT id, lang FROM users WHERE id IN ($in) AND status='active' AND paused_at IS NULL") as $r) {
    $uid = (int) $r['id']; $men = in_array($uid, $mentions, true); if ((isset($busy[$uid]) || isset($quiet[$uid])) && !$men) continue;
    [$app, $push] = $pref[$uid] ?? [true, true]; $byLang[(string) ($r['lang'] ?: 'en')][$men ? 1 : 0][] = [$uid, $app || $men, $push || $men];
  }
  foreach ($byLang as $lang => $sets) foreach ($sets as $men => $list) {
    [$title, $body] = $words((string) $lang, (bool) $men);
    foreach (array_chunk($list, 300) as $chunk) {
      $upd = $new = $ph = []; foreach ($chunk as [$uid, $app, $push]) { if ($app) { if (!$men && isset($fresh[$uid])) $upd[] = $fresh[$uid]; else $new[] = $uid; } if ($push) $ph[] = $uid; }
      if ($upd) q('UPDATE notifications SET title=?, body=?, created_at=? WHERE id IN (' . lm_in($upd) . ')', [$title, $body, now()]);
      if ($new) q("INSERT INTO notifications (user_id,kind,title,body,url,created_at) SELECT id, 'room', ?, ?, ?, ? FROM users WHERE id IN (" . lm_in($new) . ')', [$title, $body, $url, now()]);
      if ($ph) $pushed += q('INSERT INTO push_outbox (subscription_id,payload,created_at) SELECT id, ?, ? FROM push_subscriptions WHERE user_id IN (' . lm_in($ph) . ')',
        [json_encode(['title' => mb_substr($title, 0, 110), 'body' => $body, 'url' => $url, 'kind' => 'room', 'id' => $men ? 'mention-' . $msgId : $tag], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now()])->rowCount();
    }
  }
  rm_alerted($msgId, $pushed);
  if ($pushed) after_response(function () { $t = time(); do { $r = push_drain(150); } while (($r['sent'] ?? 0) > 0 && ($r['left'] ?? 0) > 0 && time() - $t < 20); });
  return $pushed;
}
function rm_alerted(int $msgId, int $n): void { try { q('UPDATE room_msgs SET alerted=? WHERE id=?', [$n, $msgId]); } catch (PDOException $e) { /* before migration 078 */ } }
/** A poll's choices, counts and her own vote. */
function rm_poll(array $m, int $me): ?array {
  if (!in_array($m['kind'], ['poll', 'meet'], true)) return null; $opts = $m['kind'] === 'meet' ? ['I will come', 'I cannot come'] : json_decode((string) ($m['options'] ?? ''), true); if (!is_array($opts)) $opts = [];
  $c = array_fill(0, count($opts), 0); $mine = null;
  foreach (rows('SELECT user_id, opt FROM room_votes WHERE msg_id=?', [(int) $m['id']]) as $v) { if (isset($c[(int) $v['opt']])) $c[(int) $v['opt']]++; if ((int) $v['user_id'] === $me) $mine = (int) $v['opt']; }
  return ['options' => array_values($opts), 'counts' => $c, 'total' => array_sum($c), 'mine' => $mine];
}
/** What changes on older messages while she watches: pins, polls, "seen by" on her own messages, the room's posting rule. */
function rm_state(array $u, string $net, array $n): array {
  $k = rm_key($net, $n); $me = (int) $u['id']; $mod = rm_moderator($u, $net, $n);
  $pins = array_map(fn($p) => ['id' => (int) $p['id'], 'text' => mb_substr($p['kind'] === 'poll' ? '📊 ' . $p['body'] : ($p['body'] !== '' ? $p['body'] : '📎'), 0, 140), 'by' => $p['first_name']],
    rows("SELECT m.id, m.kind, m.body, u.first_name FROM room_msgs m JOIN users u ON u.id=m.user_id WHERE m.room=? AND m.pinned_at IS NOT NULL AND m.hidden_at IS NULL ORDER BY m.pinned_at DESC LIMIT " . ROOM_MAX_PINS, [$k]));
  $polls = []; foreach (rows("SELECT * FROM room_msgs WHERE room=? AND kind IN ('poll','meet') AND hidden_at IS NULL ORDER BY id DESC LIMIT 30", [$k]) as $p) $polls[(int) $p['id']] = rm_poll($p, $me);
  $memberIds = rm_ids($net, $n); $isIn = array_flip($memberIds); $reads = []; $quiet = false;
  foreach (rows('SELECT user_id, last_id, quiet FROM room_reads WHERE room=?', [$k]) as $r) { if ((int) $r['user_id'] === $me) $quiet = (int) $r['quiet'] === 1; elseif (isset($isIn[(int) $r['user_id']])) $reads[] = (int) $r['last_id']; }
  $react = []; foreach (rows("SELECT x.msg_id, x.r, COUNT(*) n, MAX(x.user_id=?) mine FROM room_reacts x JOIN room_msgs m ON m.id=x.msg_id WHERE m.room=? AND m.id > (SELECT COALESCE(MAX(id),0)-400 FROM room_msgs) GROUP BY x.msg_id, x.r", [$me, $k]) as $r) $react[(int) $r['msg_id']][$r['r']] = [(int) $r['n'], (int) $r['mine'] === 1];
  $seen = []; foreach (rows("SELECT id FROM room_msgs WHERE room=? AND user_id=? AND kind IN (" . ROOM_KINDS . ") AND hidden_at IS NULL ORDER BY id DESC LIMIT 30", [$k, $me]) as $r) { $id = (int) $r['id']; $seen[$id] = count(array_filter($reads, fn($l) => $l >= $id)); }
  $block = rm_post_block($u, $net, $n);
  $o = ['pins' => $pins, 'polls' => (object) $polls, 'seen' => (object) $seen, 'of' => max(0, count(array_diff($memberIds, [$me]))), 'mode' => rm_mode($k),
    'quiet' => $quiet, 'reacts' => (object) $react, 'gone' => array_map('intval', array_column(rows('SELECT id FROM room_msgs WHERE room=? AND hidden_at>? ORDER BY id DESC LIMIT 50', [$k, gmdate('Y-m-d H:i:s', time() - 3600)]), 'id')),
    'can_post' => $block === null, 'why_not' => $block ? $block[1] : '', 'muted_until' => rm_muted_until($k, $me), 'can_moderate' => $mod];
  if ($mod) { try { $o['open_reports'] = (int) val("SELECT COUNT(*) FROM room_reports WHERE room=? AND status='open'", [$k]); } catch (PDOException $e) { $o['open_reports'] = 0; } }
  return $o;
}

/* ---- v109.135: members in the groups -------------------------------------------------------------------------------- */
/** Leaders (any serving seat), State Envoys and HQ call meetings and post minutes; every member may chat, vote, react and start a poll. */
function rm_is_leader(array $u): bool { return is_hq($u) || ($u['role'] ?? '') === 'envoy' || rm_seat((int) $u['id']) !== null; }
/** From the timer: a woman who has just registered is introduced in her country's group ("Ama joined"), so the group can welcome her.
 *  Nobody registered before this went live is announced; someone still filling in her details is introduced when she finishes. */
function rm_welcome(array &$done): void {
  try {
    $since = setting('room_welcome_since'); if ($since === '') { set_setting('room_welcome_since', now()); return; }
    $c = 0;
    foreach (rows("SELECT u.id, u.network, u.country_code FROM users u WHERE u.created_at>? AND u.role='member' AND u.status='active' AND u.is_demo=0 AND u.network IN ('WGMN','WNNN') AND u.country_code<>''
        AND NOT EXISTS (SELECT 1 FROM room_msgs m WHERE m.kind='sys' AND m.user_id=u.id) ORDER BY u.id LIMIT 200", [max($since, gmdate('Y-m-d H:i:s', time() - 7 * 86400))]) as $m) {
      $n = ['cc' => (string) $m['country_code'], 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0, 'aud' => 'all'];
      ins("INSERT INTO room_msgs (room,room_net,room_place,kind,user_id,title,body,files,last_at,created_at) VALUES (?,?,?,'sys',?,'','joined','',?,?)", [rm_key((string) $m['network'], $n), $m['network'], json_encode($n), (int) $m['id'], now(), now()]); $c++;
    }
    if ($c) $done['room_welcome'] = $c . ' introduced';
  } catch (PDOException $e) { error_log('[wdos room welcome] ' . $e->getMessage()); }
}
