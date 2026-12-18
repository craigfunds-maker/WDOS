<?php
declare(strict_types=1);
/* v109.122: the WDOS demo, HQ side (#/hq/demo). See demo_fns.php. Any HQ login may use the demo (that is its purpose: staff test
 * what volunteers see); only a super administrator may delete the whole demo. Opening a demo dashboard changes this browser's
 * session to the demo account and keeps the HQ session aside, so "Back to HQ" returns without signing in again. */

function demo_hq(): array { return require_hq(); }
function demo_get(int $id): array { $u = row('SELECT * FROM users WHERE id=? AND is_demo=1', [$id]); if (!$u) fail(404, 'That demo account was not found.', 'not_found'); return $u; }
function demo_kind_in(): array {
  $b = body(); $kind = in_array($b['kind'] ?? '', ['leader', 'envoy', 'member'], true) ? $b['kind'] : 'leader';
  $net = in_array($b['network'] ?? '', ['WGMN', 'WNNN'], true) ? $b['network'] : 'WGMN';
  return [$kind, (string) ($b['position'] ?? ''), $net];
}

route('GET', '/hq/demo', function () {
  demo_hq();
  return ['accounts' => demo_list(), 'country' => (bool) val("SELECT 1 FROM org_units WHERE level='country' AND country_code=?", [DEMO_CC]), 'country_name' => DEMO_COUNTRY,
    'people' => array_map(fn($p) => ['first_name' => $p[0], 'kind' => $p[2], 'position' => $p[3], 'network' => $p[4]], DEMO_PEOPLE),
    'positions' => array_map(fn($r) => ['code' => $r['code'], 'level' => $r['level'], 'WGMN' => position_title($r['code'], 'WGMN'), 'WNNN' => position_title($r['code'], 'WNNN')],
      rows("SELECT code, level FROM positions ORDER BY FIELD(level,'country','state_region','lga','community_cluster','chapter'), code")),
    'can_wipe' => current_user()['role'] === 'super_admin'];
});
/** Make the demo: the demo country and the six HQ testers Azeez named, each with a demo designation. Safe to run again. */
route('POST', '/hq/demo/setup', function () {
  $me = demo_hq(); demo_place((int) $me['id']); $made = [];
  foreach (DEMO_PEOPLE as [$first, $slug, $kind, $pos, $net]) {
    if (val('SELECT 1 FROM users WHERE is_demo=1 AND email LIKE ?', [$slug . '%@' . DEMO_DOMAIN])) continue;
    $id = demo_create($first, $slug, $net, (int) $me['id']); $made[] = $first . ': ' . demo_set_role($id, $kind, $pos, $net, (int) $me['id']);
  }
  log_activity((int) $me['id'], null, 'demo_setup', implode('; ', $made));
  return ['ok' => true, 'made' => $made, 'accounts' => demo_list()];
});
route('POST', '/hq/demo/add', function () {
  $me = demo_hq(); $first = trim(str_in('first_name', 80)); if (mb_strlen($first) < 2) fail(422, 'Type the tester\'s first name.', 'name');
  [$kind, $pos, $net] = demo_kind_in();
  $id = demo_create($first, $first, $net, (int) $me['id']); $title = demo_set_role($id, $kind, $pos, $net, (int) $me['id']);
  return ['ok' => true, 'id' => $id, 'designation' => $title, 'accounts' => demo_list()];
});
route('POST', '/hq/demo/(\d+)/role', function ($id) {
  $me = demo_hq(); demo_get((int) $id); [$kind, $pos, $net] = demo_kind_in();
  return ['ok' => true, 'designation' => demo_set_role((int) $id, $kind, $pos, $net, (int) $me['id']), 'accounts' => demo_list()];
});
route('POST', '/hq/demo/(\d+)/mail', function ($id) {
  $me = demo_hq(); demo_get((int) $id); $to = strtolower(trim(str_in('to', 190)));
  if ($to !== '' && !filter_var($to, FILTER_VALIDATE_EMAIL)) fail(422, 'That email address is not right.', 'email');
  if ($to !== '' && str_ends_with($to, '@' . DEMO_DOMAIN)) fail(422, 'Use a real inbox to receive this account\'s emails.', 'email');
  q('UPDATE users SET demo_mail_to=? WHERE id=?', [$to, (int) $id]); log_activity((int) $me['id'], (int) $id, 'demo_mail', $to ?: 'none');
  return ['ok' => true];
});
/** A password for signing in to the demo account on a phone. Shown once; WDOS keeps only its hash. */
route('POST', '/hq/demo/(\d+)/password', function ($id) {
  $me = demo_hq(); $u = demo_get((int) $id); $pw = demo_pw();
  q('UPDATE users SET password_hash=?, must_change_password=0 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), (int) $id]);
  log_activity((int) $me['id'], (int) $id, 'demo_password', '');
  return ['ok' => true, 'email' => $u['email'], 'password' => $pw];
});
/** v109.123: logins for every demo tester in one go, to send to them. New passwords replace the old ones; shown once. */
route('POST', '/hq/demo/logins', function () {
  $me = demo_hq(); $out = [];
  foreach (demo_list() as $a) {
    $pw = demo_pw();
    q('UPDATE users SET password_hash=?, must_change_password=0 WHERE id=? AND is_demo=1', [password_hash($pw, PASSWORD_DEFAULT), $a['id']]);
    q('DELETE FROM sessions WHERE user_id=?', [$a['id']]);      // an old login stops working everywhere
    log_activity((int) $me['id'], $a['id'], 'demo_password', 'all testers');
    $out[] = ['id' => $a['id'], 'name' => $a['name'], 'first_name' => $a['first_name'], 'email' => $a['email'], 'password' => $pw, 'designation' => $a['designation']];
  }
  if (!$out) fail(409, 'no_demo', 'Make the demo first.');
  return ['ok' => true, 'site' => app_origin(), 'logins' => $out, 'accounts' => demo_list()];
});
/** Open the demo account's WDOS in this browser. The HQ session is kept aside for "Back to HQ". */
route('POST', '/hq/demo/(\d+)/enter', function ($id) {
  $me = demo_hq(); $u = demo_get((int) $id);
  $tok = (string) ($_COOKIE[SESSION_COOKIE] ?? '');
  setcookie('wdos_back', $tok, ['expires' => time() + 12 * 3600, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']); $_COOKIE['wdos_back'] = $tok;
  session_start_for((int) $u['id'], 'demo');
  log_activity((int) $me['id'], (int) $u['id'], 'demo_opened', trim($u['first_name'] . ' ' . $u['last_name']));
  return ['ok' => true];
});
/** Back from a demo account to the HQ account this browser came from. */
route('POST', '/demo/back', function () {
  $u = current_user(); $back = (string) ($_COOKIE['wdos_back'] ?? '');
  $hq = $back !== '' ? row('SELECT s.user_id FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at>? AND u.role IN (\'hq_admin\',\'super_admin\') AND u.status=\'active\'', [hash('sha256', $back), now()]) : null;
  if ($u && is_demo_user($u)) session_end();      // the demo session ends; the demo account stays as it is
  setcookie('wdos_back', '', ['expires' => 1, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
  if (!$hq) return ['ok' => true, 'signed_in' => false];
  setcookie(SESSION_COOKIE, $back, ['expires' => time() + SESSION_DAYS * 86400, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
  return ['ok' => true, 'signed_in' => true];
});
/** Make a demo account fresh: everything it did is deleted, and it starts again with the same name, designation and email. */
route('POST', '/hq/demo/(\d+)/reset', function ($id) {
  $me = demo_hq(); $u = demo_get((int) $id); $list = array_column(demo_list(), null, 'id'); $was = $list[(int) $id];
  $slug = explode('@', (string) $u['email'])[0];
  demo_delete([(int) $id], (int) $me['id']);
  $nid = demo_create((string) $u['first_name'], $slug, (string) ($u['network'] ?: 'WGMN'), (int) $me['id']);
  if ($nid && $u['demo_mail_to'] !== '') q('UPDATE users SET demo_mail_to=? WHERE id=?', [$u['demo_mail_to'], $nid]);
  $title = demo_set_role($nid, $was['kind'], (string) $was['position'], (string) ($u['network'] ?: 'WGMN'), (int) $me['id']);
  return ['ok' => true, 'id' => $nid, 'designation' => $title, 'accounts' => demo_list()];
});
route('POST', '/hq/demo/(\d+)/delete', function ($id) {
  $me = demo_hq(); demo_get((int) $id); $r = demo_delete([(int) $id], (int) $me['id']); return ['ok' => true] + $r + ['accounts' => demo_list()];
});
route('POST', '/hq/demo/wipe', function () {
  $me = demo_hq(); if ($me['role'] !== 'super_admin') fail(403, 'Only a super administrator can delete the whole demo.', 'forbidden');
  if (str_in('confirm', 20) !== 'DELETE') fail(422, 'Type DELETE to confirm.', 'confirm');
  return ['ok' => true] + demo_wipe((int) $me['id']);
});
