<?php
declare(strict_types=1);
/* v109.142: top referrals, "people I referred", and resignations. Permissions are checked here: HQ sees everyone; a leader, an Envoy
 * or a Friend sees only the people she referred herself, with shortened names and no contact details. */

function pp_period(): array {
  $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? $_GET['to'] : gmdate('Y-m-d');
  $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? $_GET['from'] : '2020-01-01';
  return [$from, $to];
}
route('GET', '/hq/referrals', function () {
  require_hq(); [$from, $to] = pp_period();
  $net = in_array($_GET['network'] ?? '', ['WGMN', 'WNNN'], true) ? $_GET['network'] : ''; $cc = preg_match('/^[A-Z]{2}$/', (string) ($_GET['country'] ?? '')) ? $_GET['country'] : '';
  $b = rf_board($from, $to, $net, $cc);
  $countries = rows("SELECT DISTINCT u.country_code FROM referrals r JOIN users u ON u.id=r.user_id WHERE u.country_code IS NOT NULL ORDER BY u.country_code");
  return $b + ['from' => $from, 'to' => $to, 'countries' => array_map(fn($c) => ['code' => $c['country_code'], 'name' => country_name($c['country_code'])], $countries), 'stages' => RF_STAGES];
});
route('GET', '/hq/referrals/(\d+)', function ($id) {
  require_hq(); $u = row('SELECT id, first_name, last_name, role, network, country_code, member_no FROM users WHERE id=?', [(int) $id]); if (!$u) fail(404, 'That person was not found.', 'not_found');
  $r = rf_of((int) $id); $seat = current_seat((int) $id);
  $people = array_map(fn($p) => ['id' => $p['id'], 'name' => trim($p['first'] . ' ' . $p['last']), 'member_no' => (string) val('SELECT member_no FROM users WHERE id=?', [$p['id']])] + rf_public($p) + ['last_seen_at' => $p['last_seen_at'], 'how' => $p['how']], $r['people']);
  return ['referrer' => ['id' => (int) $u['id'], 'name' => trim($u['first_name'] . ' ' . $u['last_name']), 'member_no' => $u['member_no'], 'network' => $u['network'], 'country' => country_name($u['country_code']), 'seat' => $seat ? seat_title($seat) : null],
    'people' => $people, 'friends' => $r['friends'], 'stages' => RF_STAGES];
});
/** The people she referred, for a leader, an Envoy, a Friend of WODDI or any member with a link. */
route('GET', '/my/referred', function () {      // /my/referrals is the older invite-page summary (lib/amend.php)
  $u = require_user(); $r = rf_of((int) $u['id']);
  $names = true;
  if (($u['role'] ?? '') === 'friend' || (!current_seat((int) $u['id']) && $u['role'] !== 'envoy')) $names = (string) (val("SELECT v FROM app_settings WHERE k='referral_names_friends'") ?? '1') !== '0';
  $people = array_map(fn($p) => rf_public($p, $names), $r['people']);
  $c = ['referred' => count($people), 'journey' => count(array_filter($people, fn($p) => $p['stages']['journey'] && $p['stage'] !== 'left')), 'chapter' => count(array_filter($people, fn($p) => (bool) $p['chapter'])), 'leader' => count(array_filter($people, fn($p) => (bool) $p['seat']))];
  $friends = array_map(fn($f) => ['name' => $names ? $f['full_name'] : 'A Friend you invited', 'kind' => $f['kind'], 'status' => $f['status'] === 'approved' ? 'Approved: now a Friend of WODDI' : ($f['status'] === 'declined' ? 'Not approved' : (in_array($f['status'], ['withdrawn', 'paused'], true) ? 'No longer taking part' : 'Applied: being reviewed by HQ')), 'at' => $f['created_at']],
    array_filter($r['friends'], fn($f) => $f['status'] !== 'declined'));      // a referrer is never told a decline (Friends brief)
  return ['people' => $people, 'friends' => array_values($friends), 'counts' => $c, 'stages' => RF_STAGES];
});

/* -------------------------------------------------------------------------------------------- resignations */
route('GET', '/hq/resignations', function () {
  require_hq(); [$from, $to] = pp_period();
  $rows = rows("SELECT r.*, CONCAT(u.first_name,' ',u.last_name) name, u.member_no, CONCAT(b.first_name,' ',b.last_name) by_name FROM resignations r JOIN users u ON u.id=r.user_id LEFT JOIN users b ON b.id=r.recorded_by
    WHERE r.effective_on BETWEEN ? AND ? ORDER BY r.effective_on DESC, r.id DESC LIMIT 500", [$from, $to]);
  $rows = array_map(fn($r) => $r + ['what' => $r['position_code'] ? position_title($r['position_code'], $r['network'] ?: 'WGMN') . ($r['place'] ? ', ' . $r['place'] : '') : (['envoy' => 'WODDI Envoy', 'friend' => 'Friend of WODDI', 'member' => 'Left WODDI'][$r['role']] ?? RS_ROLES[$r['role']]), 'country' => country_name($r['country_code']), 'source_label' => RS_SOURCES[$r['source']] ?? $r['source'],
    'letter_url' => $r['letter_file_id'] ? '/api/files/' . (int) $r['letter_file_id'] : null], $rows);
  $live = array_filter($rows, fn($r) => !$r['undone_at']);
  $byRole = []; $byMonth = []; $byCountry = [];
  foreach ($live as $r) { $byRole[$r['role']] = ($byRole[$r['role']] ?? 0) + 1; $m = substr($r['effective_on'], 0, 7); $byMonth[$m] = ($byMonth[$m] ?? 0) + 1; $byCountry[$r['country']] = ($byCountry[$r['country']] ?? 0) + 1; }
  ksort($byMonth); arsort($byCountry);
  return ['rows' => array_values($rows), 'by_role' => $byRole, 'by_month' => $byMonth, 'by_country' => $byCountry, 'roles' => RS_ROLES, 'sources' => RS_SOURCES, 'people_now' => people_now(), 'from' => $from, 'to' => $to];
});
route('GET', '/hq/resignations/find', function () {
  require_hq(); $q = trim((string) ($_GET['q'] ?? '')); if (mb_strlen($q) < 2) return ['people' => []];
  $like = '%' . $q . '%';
  $ppl = rows("SELECT id, first_name, last_name, member_no, network, country_code, role, status, email FROM users WHERE role NOT IN ('super_admin','hq_admin') AND is_demo=0 AND (CONCAT(first_name,' ',last_name) LIKE ? OR member_no LIKE ? OR email LIKE ? OR phone LIKE ?) ORDER BY status='active' DESC, first_name LIMIT 20", [$like, $like, $like, $like]);
  return ['people' => array_map(fn($p) => ['id' => (int) $p['id'], 'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'member_no' => $p['member_no'], 'network' => $p['network'], 'country' => country_name($p['country_code']), 'status' => $p['status'], 'roles' => rs_roles_of((int) $p['id'])], $ppl)];
});
route('POST', '/hq/resignations', function () {
  $me = require_hq(); $b = body();
  $r = rs_record($me, (int) ($b['user_id'] ?? 0), (string) ($b['role'] ?? ''), (string) ($b['effective_on'] ?? ''), mb_substr(trim((string) ($b['reason'] ?? '')), 0, 500), (string) ($b['source'] ?? 'letter'),
    (int) ($b['file_id'] ?? 0) ?: null, (int) ($b['seat_id'] ?? 0), preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['received_on'] ?? '')) ? $b['received_on'] : null);
  return ['ok' => true] + $r;
});
route('POST', '/hq/resignations/(\d+)/undo', function ($id) {
  $me = require_hq(); if (empty(body()['confirm'])) fail(422, 'Tick the box to confirm that this resignation was recorded by mistake.', 'confirm');
  rs_undo($me, (int) $id); return ['ok' => true];
});
route('POST', '/hq/referrals/settings', function () {
  $me = require_hq(); if (($me['role'] ?? '') !== 'super_admin' && !in_array($me['staff_role'] ?? '', ['founder', 'admin_head', 'it_lead'], true)) fail(403, 'Only the Founder, the Head of Administration or the IT Lead can change this.', 'forbidden');
  q('INSERT INTO app_settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', ['referral_names_friends', !empty(body()['friends_see_names']) ? '1' : '0']);
  log_activity((int) $me['id'], null, 'referral_names_friends', !empty(body()['friends_see_names']) ? 'on' : 'off'); return ['ok' => true];
});
route('GET', '/hq/referrals/settings', function () { require_hq(); return ['friends_see_names' => (string) (val("SELECT v FROM app_settings WHERE k='referral_names_friends'") ?? '1') !== '0']; });
