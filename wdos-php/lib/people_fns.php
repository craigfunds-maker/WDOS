<?php
declare(strict_types=1);
/* v109.142: the people WODDI has. Resignations recorded by HQ, referral progress, the live figures the AI reads, and the weekly digest.
 * A count is never stored: it is always read from the records (open seats, active accounts, active Friends), so a resignation
 * recorded here changes every dashboard at once. */

const RS_ROLES = ['leader' => 'Volunteer leader (the seat ends; she stays a member)', 'envoy' => 'WODDI Envoy', 'friend' => 'Friend of WODDI', 'member' => 'Member (leaves WODDI: every role and the chapter place end)'];
const RS_SOURCES = ['letter' => 'Resignation letter', 'email' => 'Email', 'whatsapp' => 'WhatsApp message', 'call' => 'Phone call', 'meeting' => 'In a meeting', 'other' => 'Other'];
const RF_STAGES = ['registered' => 'Registered', 'journey' => 'Completed the seven days', 'chapter' => 'Placed in a chapter', 'leader' => 'Appointed as a leader'];

/** What a person is in WDOS today, for the resignation form. */
function rs_roles_of(int $uid): array {
  $u = row('SELECT id, role, status, network, member_no FROM users WHERE id=?', [$uid]); if (!$u) return [];
  $out = [];
  foreach (rows('SELECT s.*, p.title_wgmn, p.title_wnnn, ou.name AS unit_name FROM seats s JOIN positions p ON p.code=s.position_code JOIN org_units ou ON ou.id=s.org_unit_id WHERE s.user_id=? AND s.ends_at IS NULL', [$uid]) as $s) $out[] = ['role' => 'leader', 'seat_id' => (int) $s['id'], 'label' => seat_title($s)];
  if ($u['role'] === 'envoy' || val("SELECT 1 FROM envoys WHERE user_id=? AND status='active'", [$uid])) $out[] = ['role' => 'envoy', 'label' => 'WODDI Envoy'];
  try { foreach (rows("SELECT id, friend_code FROM friends WHERE user_id=? AND status IN ('active','paused')", [$uid]) as $f) $out[] = ['role' => 'friend', 'friend_id' => (int) $f['id'], 'label' => 'Friend of WODDI ' . $f['friend_code']]; } catch (PDOException $e) { /* */ }
  if ($u['status'] === 'active' && $u['network']) $out[] = ['role' => 'member', 'label' => $u['network'] . ' member' . ($u['member_no'] ? ' ' . $u['member_no'] : '')];
  return $out;
}

/** Record a resignation. Only the role named ends; the date it took effect is the date every count uses. */
function rs_record(array $me, int $uid, string $role, string $effective, string $reason, string $source, ?int $fileId, int $seatId = 0, ?string $received = null): array {
  $u = row('SELECT * FROM users WHERE id=?', [$uid]); if (!$u) fail(404, 'That person was not found.', 'not_found');
  if (is_hq($u)) fail(422, 'An HQ staff account is not ended here. Use Staff.', 'hq');
  if (!isset(RS_ROLES[$role])) fail(422, 'Choose what she is resigning from.', 'role');
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effective) || $effective > gmdate('Y-m-d') || $effective < '2020-01-01') fail(422, 'Give the date the resignation took effect: today or earlier.', 'effective');
  if (!isset(RS_SOURCES[$source])) $source = 'other';
  $at = $effective === gmdate('Y-m-d') ? now() : $effective . ' 12:00:00';
  $ch = []; $seat = null;
  switch ($role) {
    case 'leader':
      $seat = $seatId ? row('SELECT s.*, p.title_wgmn, p.title_wnnn, ou.name AS unit_name FROM seats s JOIN positions p ON p.code=s.position_code JOIN org_units ou ON ou.id=s.org_unit_id WHERE s.id=? AND s.user_id=? AND s.ends_at IS NULL', [$seatId, $uid]) : row('SELECT s.*, p.title_wgmn, p.title_wnnn, ou.name AS unit_name FROM seats s JOIN positions p ON p.code=s.position_code JOIN org_units ou ON ou.id=s.org_unit_id WHERE s.user_id=? AND s.ends_at IS NULL ORDER BY s.id DESC LIMIT 1', [$uid]);      // joined: seat_title() needs the position title and place name
      if (!$seat) fail(409, 'She holds no leadership seat now.', 'no_seat');
      q("UPDATE seats SET ends_at=?, end_reason='resigned', status_note=? WHERE id=?", [$at, mb_substr('Resigned: ' . $reason, 0, 200), (int) $seat['id']]); $ch['seat'] = (int) $seat['id']; $ch['seat_note'] = (string) ($seat['status_note'] ?? '');
      foreach (rows("SELECT DISTINCT assigned_by FROM tasks WHERE assignee_id=? AND assigned_by<>? AND status IN ('open','in_progress','submitted','under_review','returned')", [$uid, $uid]) as $t)
        notify((int) $t['assigned_by'], 'task', 'A leader you gave tasks to has resigned', 'Open your tasks to give her open work to someone else.', '#/tasks');
      break;
    case 'envoy':
      if (!val("SELECT 1 FROM envoys WHERE user_id=? AND status='active'", [$uid])) fail(409, 'She is not a WODDI Envoy.', 'not_envoy');
      $ch['envoy_status'] = (string) val('SELECT status FROM envoys WHERE user_id=?', [$uid]); q("UPDATE envoys SET status='resigned' WHERE user_id=?", [$uid]);
      q("UPDATE referral_links SET active=0 WHERE owner_id=? AND kind='envoy'", [$uid]); $ch['envoy_links_off'] = 1;
      if ($u['role'] === 'envoy') { $ch['user_status'] = $u['status']; q("UPDATE users SET status='withdrawn', withdrawn_at=? WHERE id=?", [$at, $uid]); q('DELETE FROM sessions WHERE user_id=?', [$uid]); }
      break;
    case 'friend':
      $f = row("SELECT * FROM friends WHERE user_id=? AND status IN ('active','paused') ORDER BY id DESC LIMIT 1", [$uid]); if (!$f) fail(409, 'She is not an active Friend of WODDI.', 'not_friend');
      $ch['friend'] = ['id' => (int) $f['id'], 'status' => $f['status']]; q("UPDATE friends SET status='withdrawn', ended_at=? WHERE id=?", [$at, (int) $f['id']]);
      if (function_exists('fr_links_active')) fr_links_active((int) $f['id'], false);
      q("UPDATE friend_apps SET status='withdrawn' WHERE id=?", [(int) $f['app_id']]);
      if (function_exists('fr_event')) fr_event((int) $f['app_id'], (int) $me['id'], 'withdrawn', 'Your participation as a Friend of WODDI has ended. Thank you for your support.', false);
      break;
    case 'member':
      if ($u['status'] === 'withdrawn') fail(409, 'She has already left WODDI.', 'withdrawn');
      $ch['user_status'] = $u['status']; $ch['seats'] = array_map(fn($s) => (int) $s['id'], rows('SELECT id FROM seats WHERE user_id=? AND ends_at IS NULL', [$uid]));
      $seat = current_seat($uid);
      q("UPDATE seats SET ends_at=?, end_reason='resigned' WHERE user_id=? AND ends_at IS NULL", [$at, $uid]);
      $ch['chapter'] = $u['chapter_id'] ? (int) $u['chapter_id'] : null; if (function_exists('chapter_leave')) chapter_leave($uid, 'withdrawn');
      q("UPDATE envoys SET status='resigned' WHERE user_id=? AND status='active'", [$uid]);
      try { foreach (rows("SELECT id FROM friends WHERE user_id=? AND status IN ('active','paused')", [$uid]) as $f) { q("UPDATE friends SET status='withdrawn', ended_at=? WHERE id=?", [$at, (int) $f['id']]); if (function_exists('fr_links_active')) fr_links_active((int) $f['id'], false); } } catch (PDOException $e) { /* */ }
      q("UPDATE users SET status='withdrawn', withdrawn_at=? WHERE id=?", [$at, $uid]); q('DELETE FROM sessions WHERE user_id=?', [$uid]);
      break;
  }
  $place = $seat ? (string) ($seat['area_label'] ?? '') : '';
  $cc = $seat ? (string) (val('SELECT country_code FROM org_units WHERE id=?', [(int) $seat['org_unit_id']]) ?: $u['country_code']) : (string) $u['country_code'];
  $id = ins('INSERT INTO resignations (user_id,role,position_code,network,country_code,place,effective_on,received_on,reason,source,letter_file_id,changes,recorded_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    [$uid, $role, $seat ? $seat['position_code'] : '', $seat ? $seat['network'] : (string) $u['network'], $cc ?: null, $place, $effective, $received ?: null, mb_substr($reason, 0, 500), $source, $fileId ?: null, json_encode($ch), (int) $me['id'], now()]);
  $what = $role === 'leader' && $seat ? seat_title($seat) : RS_ROLES[$role];
  log_activity((int) $me['id'], $uid, 'resignation_recorded', $what . ' · effective ' . $effective);
  if ($role !== 'member' && $u['status'] === 'active') notify($uid, 'appointment', 'Your resignation has been recorded', 'Thank you for your service to WODDI. ' . ($role === 'leader' ? 'Your membership is not affected.' : ''), '#/');
  // the seat is now open: the network desk is told so that it can be filled
  if ($role === 'leader' || ($role === 'member' && $seat)) {
    $desk = ($seat['network'] ?? '') === 'WNNN' ? 'wnnn_lead' : 'wgmn_lead';
    foreach (rows("SELECT id FROM users WHERE staff_role IN (?, 'field_head') AND status='active' AND role IN ('super_admin','hq_admin')", [$desk]) as $s)
      notify((int) $s['id'], 'appointment', 'A leadership seat is open: ' . ($seat ? seat_title($seat) : ''), trim($u['first_name'] . ' ' . $u['last_name']) . ' resigned, effective ' . $effective . '.', '#/hq/resignations');
  }
  if (function_exists('after_response')) after_response(fn() => push_drain(10));
  return ['id' => $id, 'what' => $what];
}
/** Undo a resignation recorded by mistake: put back exactly what it changed, if nobody has taken the seat since. */
function rs_undo(array $me, int $id): void {
  $r = row('SELECT * FROM resignations WHERE id=? AND undone_at IS NULL', [$id]); if (!$r) fail(404, 'That resignation was not found, or it was undone already.', 'not_found');
  $c = json_decode((string) $r['changes'], true) ?: []; $uid = (int) $r['user_id'];
  $reopen = function (int $sid) use ($uid, $c) {
    $s = row('SELECT * FROM seats WHERE id=?', [$sid]); if (!$s) return;
    $taken = val('SELECT 1 FROM seats WHERE position_code=? AND network=? AND org_unit_id=? AND area_label=? AND ends_at IS NULL AND id<>?', [$s['position_code'], $s['network'], (int) $s['org_unit_id'], (string) $s['area_label'], $sid]);
    if ($taken) fail(409, 'Someone else holds this seat now, so the resignation cannot be undone. Appoint her again instead.', 'taken');
    q("UPDATE seats SET ends_at=NULL, end_reason='', status_note=? WHERE id=?", [(string) ($c['seat_note'] ?? ''), $sid]);
  };
  if (!empty($c['seat'])) $reopen((int) $c['seat']);
  foreach ($c['seats'] ?? [] as $sid) $reopen((int) $sid);
  if (isset($c['envoy_status'])) q('UPDATE envoys SET status=? WHERE user_id=?', [$c['envoy_status'] ?: 'active', $uid]);
  if (!empty($c['envoy_links_off'])) q("UPDATE referral_links SET active=1 WHERE owner_id=? AND kind='envoy'", [$uid]);
  if (!empty($c['friend'])) { q('UPDATE friends SET status=?, ended_at=NULL WHERE id=?', [$c['friend']['status'], (int) $c['friend']['id']]); if (function_exists('fr_links_active')) fr_links_active((int) $c['friend']['id'], true); q("UPDATE friend_apps SET status='approved' WHERE id=(SELECT app_id FROM friends WHERE id=?)", [(int) $c['friend']['id']]); }
  if (isset($c['user_status'])) q('UPDATE users SET status=?, withdrawn_at=NULL WHERE id=?', [$c['user_status'], $uid]);
  if (!empty($c['chapter']) && function_exists('chapter_place_user') && ($uu = row('SELECT * FROM users WHERE id=?', [$uid])) && $uu['status'] === 'active') { try { chapter_place_user($uu, 'undo'); } catch (Throwable $e) { /* she waits for placement like any member */ } }      // a chapter place is found again by the usual 30-50 rules
  q('UPDATE resignations SET undone_at=?, undone_by=? WHERE id=?', [now(), (int) $me['id'], $id]);
  log_activity((int) $me['id'], $uid, 'resignation_undone', '#' . $id);
}

/* ---------------------------------------------------------------------------------------------- referrals */
/** How far each referred person has gone. One query per stage, for a whole list at once. */
function rf_progress(array $uids): array {
  $uids = array_values(array_unique(array_map('intval', $uids))); if (!$uids) return [];
  $in = implode(',', $uids); $o = [];
  foreach (rows("SELECT id, first_name, last_name, network, country_code, state_region, status, created_at, last_seen_at, role, is_demo FROM users WHERE id IN ($in)") as $u)
    $o[(int) $u['id']] = ['id' => (int) $u['id'], 'first' => $u['first_name'], 'last' => $u['last_name'], 'network' => $u['network'], 'cc' => $u['country_code'], 'state' => $u['state_region'], 'status' => $u['status'],
      'registered_at' => $u['created_at'], 'last_seen_at' => $u['last_seen_at'], 'journey' => null, 'journey_at' => null, 'chapter' => null, 'chapter_at' => null, 'seat' => null, 'seat_at' => null, 'left' => $u['status'] === 'withdrawn', 'demo' => (int) $u['is_demo'] === 1];
  try { foreach (rows("SELECT user_id, status, decided_at FROM member_journeys WHERE user_id IN ($in)") as $j) if (isset($o[(int) $j['user_id']])) { $o[(int) $j['user_id']]['journey'] = $j['status']; $o[(int) $j['user_id']]['journey_at'] = $j['status'] === 'active' ? $j['decided_at'] : null; } } catch (PDOException $e) { /* */ }
  try { foreach (rows("SELECT cm.user_id, c.name, cm.started_at FROM chapter_members cm JOIN chapters c ON c.id=cm.chapter_id WHERE cm.ended_at IS NULL AND cm.user_id IN ($in)") as $c) if (isset($o[(int) $c['user_id']])) { $o[(int) $c['user_id']]['chapter'] = $c['name']; $o[(int) $c['user_id']]['chapter_at'] = $c['started_at']; } } catch (PDOException $e) { /* */ }
  foreach (rows("SELECT s.*, p.title_wgmn, p.title_wnnn, ou.name AS unit_name FROM seats s JOIN positions p ON p.code=s.position_code JOIN org_units ou ON ou.id=s.org_unit_id WHERE s.user_id IN ($in) AND s.ends_at IS NULL") as $s) if (isset($o[(int) $s['user_id']])) { $o[(int) $s['user_id']]['seat'] = seat_title($s); $o[(int) $s['user_id']]['seat_at'] = $s['starts_at']; }
  foreach ($o as &$p) {
    $done = ['registered' => true, 'journey' => $p['journey'] === 'active' || ($p['journey'] === null && $p['status'] === 'active') || (bool) $p['seat'], 'chapter' => (bool) $p['chapter'], 'leader' => (bool) $p['seat']];
    $p['stages'] = $done; $p['stage'] = $p['left'] ? 'left' : ($p['seat'] ? 'leader' : ($p['chapter'] ? 'chapter' : ($done['journey'] ? 'journey' : 'registered')));
    $p['stage_label'] = $p['left'] ? 'Left WODDI' : RF_STAGES[$p['stage']];
    if (!$p['left'] && !$done['journey'] && in_array($p['journey'], ['restricted', 'review'], true)) $p['stage_label'] = 'Registered: held for a check by HQ';
    $p['active_30d'] = $p['last_seen_at'] && strtotime($p['last_seen_at'] . ' UTC') >= time() - 30 * 86400;
  }
  return $o;
}
/** The people someone referred: through her links, or named as her referrer on the form. Friends she invited as Friends too. */
function rf_of(int $referrerId): array {
  $ids = array_map(fn($r) => (int) $r['user_id'], rows('SELECT r.user_id FROM referrals r LEFT JOIN referral_links l ON l.id=r.link_id WHERE r.referrer_id=? OR l.owner_id=?', [$referrerId, $referrerId]));
  $p = array_filter(rf_progress($ids), fn($x) => !$x['demo']); $when = [];      // demo accounts are never counted
  foreach (rows('SELECT user_id, created_at, category FROM referrals WHERE user_id IN (' . (implode(',', $ids ?: [0])) . ')') as $r) $when[(int) $r['user_id']] = $r;
  foreach ($p as $k => &$x) { $x['referred_at'] = $when[$k]['created_at'] ?? $x['registered_at']; $x['how'] = $when[$k]['category'] ?? ''; }
  uasort($p, fn($a, $b) => strcmp((string) $b['referred_at'], (string) $a['referred_at']));
  $friends = [];
  try { $friends = rows("SELECT a.ref, a.full_name, a.kind, a.status, a.country_code, a.created_at, f.friend_code FROM friend_apps a JOIN referral_links l ON l.id=a.source_link_id LEFT JOIN friends f ON f.app_id=a.id WHERE l.owner_id=? AND l.kind='friendapp' ORDER BY a.id DESC", [$referrerId]); } catch (PDOException $e) { /* */ }
  return ['people' => array_values($p), 'friends' => $friends];
}
/** What the referrer herself may see about the people she referred: name shortened, place, stage and dates. Never contact details. */
function rf_public(array $p, bool $names = true): array {
  return ['name' => $names ? trim($p['first'] . ' ' . mb_substr((string) $p['last'], 0, 1) . '.') : 'A woman you referred', 'network' => $p['network'], 'country' => country_name($p['cc']), 'state' => $p['state'],
    'stage' => $p['stage'], 'stage_label' => $p['stage_label'], 'stages' => $p['stages'], 'referred_at' => $p['referred_at'], 'journey_at' => $p['journey_at'], 'chapter' => $p['chapter'], 'chapter_at' => $p['chapter_at'],
    'seat' => $p['seat'], 'seat_at' => $p['seat_at'], 'active_30d' => $p['active_30d']];
}
/** The leaderboard: who referred the most, and how far their people have gone. Demo accounts are never counted. */
function rf_board(string $from, string $to, string $net = '', string $cc = ''): array {
  $w = 'r.created_at BETWEEN ? AND ? AND u.is_demo=0'; $a = [$from . ' 00:00:00', $to . ' 23:59:59'];
  if ($net) { $w .= ' AND u.network=?'; $a[] = $net; } if ($cc) { $w .= ' AND u.country_code=?'; $a[] = $cc; }
  $rows = rows("SELECT COALESCE(r.referrer_id, l.owner_id) rid, r.referrer_name rname, r.user_id FROM referrals r JOIN users u ON u.id=r.user_id LEFT JOIN referral_links l ON l.id=r.link_id WHERE $w", $a);
  $by = []; $all = []; $named = [];
  foreach ($rows as $r) { $k = $r['rid'] ? 'u' . $r['rid'] : 'n' . mb_strtolower(trim((string) $r['rname'])); if ($k === 'n') continue; $by[$k][] = (int) $r['user_id']; $all[] = (int) $r['user_id']; if (!$r['rid']) $named[$k] = $r['rname']; }
  $prog = rf_progress($all); $out = [];
  foreach ($by as $k => $list) {
    $c = ['referred' => count($list), 'journey' => 0, 'chapter' => 0, 'leader' => 0, 'left' => 0, 'active_30d' => 0];
    foreach ($list as $uid) { $p = $prog[$uid] ?? null; if (!$p) continue; if ($p['stages']['journey'] && !$p['left']) $c['journey']++; if ($p['chapter']) $c['chapter']++; if ($p['seat']) $c['leader']++; if ($p['left']) $c['left']++; if ($p['active_30d']) $c['active_30d']++; }
    $who = ['id' => null, 'name' => $named[$k] ?? '', 'kind' => 'named on the form', 'where' => ''];
    if ($k[0] === 'u') {
      $rid = (int) substr($k, 1); $u = row('SELECT id, first_name, last_name, role, network, country_code FROM users WHERE id=?', [$rid]);
      $seat = current_seat($rid); $isF = false; try { $isF = (bool) val("SELECT 1 FROM friends WHERE user_id=? AND status='active'", [$rid]); } catch (PDOException $e) { /* */ }
      $who = ['id' => $rid, 'name' => $u ? trim($u['first_name'] . ' ' . $u['last_name']) : '#' . $rid, 'seat' => $seat ? seat_title($seat) : '', 'kind' => $seat ? 'Volunteer leader' : ($u && $u['role'] === 'envoy' ? 'WODDI Envoy' : ($isF ? 'Friend of WODDI' : ($u && in_array($u['role'], ['super_admin', 'hq_admin'], true) ? 'WODDI HQ' : 'Member'))), 'where' => $u ? country_name($u['country_code']) : ''];
    }
    $out[] = $who + $c + ['conversion' => $c['referred'] ? round(100 * $c['journey'] / $c['referred']) : 0];
  }
  usort($out, fn($a, $b) => [$b['referred'], $b['leader'], $b['journey']] <=> [$a['referred'], $a['leader'], $a['journey']]);
  $f = ['referred' => count($all), 'journey' => 0, 'chapter' => 0, 'leader' => 0, 'left' => 0];
  foreach ($prog as $p) { if ($p['stages']['journey'] && !$p['left']) $f['journey']++; if ($p['chapter']) $f['chapter']++; if ($p['seat']) $f['leader']++; if ($p['left']) $f['left']++; }
  return ['board' => $out, 'funnel' => $f, 'referrers' => count($out)];
}

/* ------------------------------------------------------------------------------- the live figures the AI reads */
/** HQ's people today, counted exactly as the M&E dashboard counts them (leaders use mne_base(), so seats HQ hides from the official counts are left out here too). */
function people_now(): array {
  if (!function_exists('mne_base')) require_once __DIR__ . '/mne.php';      // a route that answers before api/index.php reaches mne.php (the assistant) still counts leaders the M&E way
  $n = fn(string $sql, array $p = []) => (int) (val($sql, $p) ?? 0);
  $f = ['members_active' => ['WGMN' => $n("SELECT COUNT(*) FROM users WHERE status='active' AND network='WGMN' AND is_demo=0"), 'WNNN' => $n("SELECT COUNT(*) FROM users WHERE status='active' AND network='WNNN' AND is_demo=0")],
    'serving_leaders' => ['WGMN' => $n('SELECT COUNT(DISTINCT s.user_id) ' . mne_base() . " AND s.network='WGMN'"),
      'WNNN' => $n('SELECT COUNT(DISTINCT s.user_id) ' . mne_base() . " AND s.network='WNNN'")],
    'envoys_active' => $n("SELECT COUNT(*) FROM users u JOIN envoys e ON e.user_id=u.id WHERE u.role='envoy' AND u.status='active' AND u.is_demo=0 AND e.status='active'"),
    'members_left_total' => $n("SELECT COUNT(*) FROM users WHERE status='withdrawn' AND is_demo=0")];
  try { $f['friends_active'] = $n("SELECT COUNT(*) FROM friends WHERE status='active'"); } catch (PDOException $e) { /* */ }
  $f['by_country'] = rows("SELECT u.country_code, u.network, COUNT(*) members FROM users u WHERE u.status='active' AND u.network IS NOT NULL AND u.is_demo=0 GROUP BY u.country_code, u.network ORDER BY members DESC LIMIT 40");
  foreach ($f['by_country'] as &$c) $c['country'] = country_name($c['country_code']);
  $f['leaders_by_country'] = rows('SELECT o.country_code, s.network, COUNT(DISTINCT s.user_id) leaders ' . mne_base() . ' GROUP BY o.country_code, s.network ORDER BY leaders DESC LIMIT 40');
  foreach ($f['leaders_by_country'] as &$c) $c['country'] = country_name($c['country_code']);
  try {
    $f['resignations_recorded'] = ['this_month' => $n("SELECT COUNT(*) FROM resignations WHERE undone_at IS NULL AND effective_on>=?", [gmdate('Y-m-01')]), 'total' => $n('SELECT COUNT(*) FROM resignations WHERE undone_at IS NULL'),
      'latest' => array_map(fn($r) => ['name' => $r['name'], 'what' => $r['position_code'] ? position_title($r['position_code'], $r['network'] ?: 'WGMN') : RS_ROLES[$r['role']], 'country' => country_name($r['country_code']), 'effective' => $r['effective_on']],
        rows("SELECT r.*, CONCAT(u.first_name,' ',u.last_name) name FROM resignations r JOIN users u ON u.id=r.user_id WHERE r.undone_at IS NULL ORDER BY r.effective_on DESC, r.id DESC LIMIT 8"))];
  } catch (PDOException $e) { /* */ }
  try { $b = rf_board(gmdate('Y-m-d', strtotime('-365 days')), gmdate('Y-m-d')); $f['top_referrers_last_12_months'] = array_map(fn($r) => ['name' => $r['name'], 'who' => $r['kind'], 'referred' => $r['referred'], 'completed_seven_days' => $r['journey'], 'in_a_chapter' => $r['chapter'], 'now_leaders' => $r['leader']], array_slice($b['board'], 0, 8)); $f['referral_funnel_last_12_months'] = $b['funnel']; } catch (Throwable $e) { /* */ }
  try { $f['help_requests_open'] = row("SELECT SUM(status='pending') pending, SUM(status='ongoing') ongoing, SUM(urgent=1 AND status IN ('pending','ongoing')) urgent FROM support_tickets"); } catch (PDOException $e) { /* */ }
  try { $f['friends_applications_open'] = $n("SELECT COUNT(*) FROM friend_apps WHERE status IN ('submitted','review','clarify')"); } catch (PDOException $e) { /* */ }
  $f['how_counted'] = 'Members: active accounts in WGMN or WNNN. Leaders: people holding an open seat. A recorded resignation ends the seat or account on its effective date. Demo accounts are never counted.';
  return $f;
}

/* ------------------------------------------------------------------------------- the weekly digest (automated) */
/** Every Monday morning the Founder, the IT Lead and the official WDOS account get one email with the week's figures. */
function people_digest_tick(): void {
  try {
    if ((int) gmdate('N') !== 1 || (int) gmdate('G') < 6) return;
    if (!claim_send('people_digest:' . gmdate('o-W'))) return;
    $f = people_now(); $wk = gmdate('Y-m-d', strtotime('-7 days')); $n = fn(string $sql, array $p = []) => (int) (val($sql, $p) ?? 0);
    $new = $n("SELECT COUNT(*) FROM users WHERE created_at>=? AND network IS NOT NULL AND is_demo=0", [$wk]);
    $leaders = $n("SELECT COUNT(DISTINCT user_id) FROM seats WHERE starts_at>=?", [$wk]);
    $res = 0; try { $res = $n('SELECT COUNT(*) FROM resignations WHERE undone_at IS NULL AND created_at>=?', [$wk]); } catch (PDOException $e) { /* */ }
    $refs = $n('SELECT COUNT(*) FROM referrals WHERE created_at>=?', [$wk]);
    $overdue = 0; try { $overdue = $n("SELECT COUNT(*) FROM report_instances WHERE submitted_at IS NULL AND due_on<?", [gmdate('Y-m-d')]); } catch (PDOException $e) { /* */ }
    $h = $f['help_requests_open'] ?? ['pending' => 0, 'ongoing' => 0, 'urgent' => 0];
    $rowsHtml = '';
    foreach ([['Active members', number_format(array_sum($f['members_active'])) . ' (WGMN ' . $f['members_active']['WGMN'] . ', WNNN ' . $f['members_active']['WNNN'] . ')'], ['Serving leaders', (string) array_sum($f['serving_leaders'])],
      ['WODDI Envoys', (string) $f['envoys_active']], ['Friends of WODDI', (string) ($f['friends_active'] ?? 0)], ['New members this week', (string) $new], ['Leaders appointed this week', (string) $leaders],
      ['Resignations recorded this week', (string) $res], ['Referrals this week', (string) $refs], ['Monthly reports overdue', (string) $overdue],
      ['Help requests open', (int) $h['pending'] + (int) $h['ongoing'] . ((int) $h['urgent'] ? ' (' . (int) $h['urgent'] . ' urgent)' : '')], ['Friends applications open', (string) ($f['friends_applications_open'] ?? 0)]] as [$k, $v])
      $rowsHtml .= '<tr><td style="padding:6px 10px;border-bottom:1px solid #eee">' . htmlspecialchars($k) . '</td><td style="padding:6px 10px;border-bottom:1px solid #eee;text-align:right"><b>' . htmlspecialchars($v) . '</b></td></tr>';
    $top = ''; foreach (array_slice($f['top_referrers_last_12_months'] ?? [], 0, 5) as $r) $top .= '<li>' . htmlspecialchars($r['name']) . ': ' . (int) $r['referred'] . ' referred, ' . (int) $r['completed_seven_days'] . ' completed the seven days</li>';
    $html = mail_wrap('WDOS this week', '<p>The week to ' . gmdate('j F Y') . ', counted from WDOS\'s records.</p><table style="border-collapse:collapse;width:100%">' . $rowsHtml . '</table>' . ($top ? '<p><b>Top referrers (12 months)</b></p><ul>' . $top . '</ul>' : ''), 'Open the M&E dashboard', app_origin() . '/#/hq/mne');
    foreach (rows("SELECT DISTINCT id, email, first_name FROM users WHERE status='active' AND role IN ('super_admin','hq_admin') AND (staff_role IN ('founder','it_lead') OR email=?)", [defined('SUP_OFFICIAL_EMAIL') ? SUP_OFFICIAL_EMAIL : 'woddi.org@gmail.com']) as $s)
      if ($s['email'] && !str_ends_with($s['email'], '.invalid')) mail_queue($s['email'], (string) $s['first_name'], 'WDOS this week: ' . gmdate('j M Y'), $html);
  } catch (Throwable $e) { error_log('[wdos digest] ' . $e->getMessage()); }
}
