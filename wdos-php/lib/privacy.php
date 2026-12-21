<?php
/* v109.126: data protection routes. The rules are in privacy_fns.php. */

/* ---- her own choices (D03, D05) ---- */
route('GET', '/me/consents', function () { $u = require_user(); return consent_view((int) $u['id']); });
route('POST', '/me/consents', function () {
  $u = require_user(); $p = (string) (body()['purpose'] ?? '');
  if (!isset(PRIV_PURPOSES[$p])) fail(422, 'Unknown choice.', 'purpose');
  consent_set((int) $u['id'], $p, !empty(body()['granted']), 'settings');
  return ['ok' => true] + consent_view((int) $u['id']);
});

/* ---- her own privacy requests (D06) ---- */
route('GET', '/me/rights', function () {
  $u = require_user();
  return ['items' => array_map(fn($r) => ['id' => $r['id'], 'request' => $r['data']['request'] ?? '', 'status' => $r['status'], 'received_on' => $r['data']['received_on'] ?? '', 'due_at' => $r['due_at'], 'outcome' => $r['data']['outcome'] ?? ''],
    array_map('priv_item', rows("SELECT * FROM privacy_register WHERE kind='rights' AND user_id=? ORDER BY id DESC LIMIT 50", [(int) $u['id']])))];
});
route('POST', '/me/rights', function () {
  $u = require_user(); $uid = (int) $u['id']; throttle('rights:' . $uid, 10, 86400);
  $req = (string) (body()['request'] ?? ''); $kinds = priv_kinds()['rights']['fields']['request'][2];
  if (!isset($kinds[$req])) fail(422, 'Choose what you are asking for.', 'request');
  $details = trim(str_in('details', 4000)); if (mb_strlen($details) < 5) fail(422, 'Write a few words about your request.', 'details');
  throttle_hit('rights:' . $uid);
  priv_rights_log($uid, $req, 'open', $details, 'WDOS Help page');
  notify_hq('account', 'A privacy request was received', $kinds[$req] . '. It must be answered within 30 days.', '#/hq/privacy/rights');
  notify($uid, 'account', 'Your privacy request was received', 'WODDI HQ will answer within 30 days. You can follow it on the Help page.', '#/help');
  return ['ok' => true];
});

/* ---- HQ registers and switches ---- */
route('GET', '/hq/privacy', function () {
  $me = require_hq(); priv_seed((int) $me['id']);
  $sw = []; foreach (PRIV_FEATURES as $f => [$label, $need]) $sw[$f] = ['label' => $label, 'needs_consent' => $need !== '', 'all' => priv_switch($f, ''), 'countries' => []];
  foreach (rows("SELECT feature, country_code, state FROM privacy_switches WHERE country_code<>''") as $r) if (isset($sw[$r['feature']])) $sw[$r['feature']]['countries'][$r['country_code']] = $r['state'];
  $counts = []; foreach (rows('SELECT kind, COUNT(*) n, SUM(status IN (\'open\',\'contained\') OR (kind=\'incident\' AND done_at IS NULL AND status<>\'closed\')) open_n, SUM(due_at IS NOT NULL AND due_at<UTC_TIMESTAMP() AND done_at IS NULL AND status NOT IN (\'done\',\'refused\',\'closed\')) late FROM privacy_register GROUP BY kind') as $r) $counts[$r['kind']] = ['all' => (int) $r['n'], 'open' => (int) $r['open_n'], 'late' => (int) $r['late']];
  $cc = []; foreach (rows("SELECT DISTINCT country_code FROM org_units WHERE level='country' AND country_code<>'' ORDER BY country_code") as $r) $cc[] = [$r['country_code'], function_exists('country_name') ? country_name($r['country_code']) : $r['country_code']];
  usort($cc, fn($a, $b) => strcmp($a[1], $b[1]));
  $staff = array_map(fn($s) => ['id' => (int) $s['id'], 'name' => trim($s['first_name'] . ' ' . $s['last_name']), 'email' => $s['email'], 'role' => $s['role'], 'areas' => function_exists('staff_areas') ? staff_areas($s['hq_features']) : [], 'two_step' => (int) $s['two_step_on'] === 1, 'status' => $s['status'], 'last_seen_at' => $s['last_seen_at']],
    rows("SELECT id, first_name, last_name, email, role, hq_features, two_step_on, status, last_seen_at FROM users WHERE role IN ('hq_admin','super_admin') AND status<>'deleted' AND is_demo=0 ORDER BY role DESC, first_name"));
  return ['kinds' => priv_kinds(), 'switches' => $sw, 'counts' => $counts, 'countries' => $cc, 'staff' => $staff, 'two_step_policy' => policy('hq_two_step') ?: 'optional',
    'last_access_review' => val("SELECT MAX(created_at) FROM privacy_register WHERE kind='access_review'"), 'is_super' => $me['role'] === 'super_admin', 'notice_version' => PRIVACY_NOTICE_VERSION];
});
route('GET', '/hq/privacy/([a-z_]+)', function ($kind) { require_hq(); return ['items' => priv_list($kind)]; });
route('POST', '/hq/privacy/switch', function () {
  $me = require_hq(); if ($me['role'] !== 'super_admin') fail(403, 'Only a super administrator can change what is switched on.', 'forbidden');
  priv_switch_set((string) (body()['feature'] ?? ''), (string) (body()['country_code'] ?? ''), (string) (body()['state'] ?? ''), (int) $me['id']);
  return ['ok' => true];
});
route('POST', '/hq/privacy/([a-z_]+)', function ($kind) {
  $me = require_hq();
  if ($kind === 'access_review' && $me['role'] !== 'super_admin') fail(403, 'A super administrator records the access review.', 'forbidden');
  return ['ok' => true, 'item' => priv_save($kind, $me, body())];
});
route('POST', '/hq/privacy/([a-z_]+)/(\d+)/delete', function ($kind, $id) {
  $me = require_hq(); if ($me['role'] !== 'super_admin') fail(403, 'Only a super administrator can delete an entry.', 'forbidden');
  if (in_array($kind, ['rights', 'incident', 'govreq', 'access_review'], true)) fail(422, 'Requests, incidents and reviews are kept as evidence. Close them instead.', 'evidence');
  priv_kind($kind); q('DELETE FROM privacy_register WHERE id=? AND kind=?', [(int) $id, $kind]); log_activity((int) $me['id'], null, 'privacy_register_deleted', $kind . ' #' . (int) $id);
  return ['ok' => true];
});

/* ---- two-step sign-in for HQ staff (D07) ---- */
route('POST', '/auth/two-step/verify', function () {
  $u = two_step_pending_user(); $k = 'two-step:' . (int) $u['id']; throttle($k, 6, 900);
  if ((int) $u['two_step_on'] !== 1 || !$u['two_step_secret']) fail(409, 'Two-step sign-in is not set up for this login.', 'not_set');
  $code = (string) (body()['code'] ?? '');
  if (!totp_check($u, $code, (string) $u['two_step_secret']) && !backup_check($u, $code)) { throttle_hit($k); fail(403, 'That code is not correct. Use the newest code in your authenticator app.', 'bad_code'); }
  two_step_mark_done(); log_activity((int) $u['id'], (int) $u['id'], 'two_step_verified');
  return ['ok' => true, 'user' => public_user($u)];
});
/** Set up: a new secret for her authenticator app. From the sign-in step (when it is required) or from Settings. */
route('POST', '/auth/two-step/start', function () {
  $u = two_step_pending_user(); if (!is_hq($u)) fail(403, 'Two-step sign-in is for HQ staff logins.', 'forbidden');
  if ((int) $u['two_step_on'] === 1) fail(409, 'Two-step sign-in is already on.', 'already');
  $secret = b32_encode(random_bytes(20)); q('UPDATE users SET two_step_secret=? WHERE id=?', [$secret, (int) $u['id']]);
  $label = rawurlencode('WDOS:' . $u['email']);
  return ['secret' => trim(chunk_split($secret, 4, ' ')), 'uri' => 'otpauth://totp/' . $label . '?secret=' . $secret . '&issuer=WDOS&digits=6&period=30'];
});
route('POST', '/auth/two-step/confirm', function () {
  $u = two_step_pending_user(); $k = 'two-step:' . (int) $u['id']; throttle($k, 6, 900);
  if (!$u['two_step_secret'] || (int) $u['two_step_on'] === 1) fail(409, 'Start the set-up again.', 'restart');
  if (!totp_check($u, (string) (body()['code'] ?? ''), (string) $u['two_step_secret'])) { throttle_hit($k); fail(403, 'That code is not correct. Check the time on your phone and use the newest code.', 'bad_code'); }
  q('UPDATE users SET two_step_on=1 WHERE id=?', [(int) $u['id']]); $codes = two_step_backup_codes((int) $u['id']);
  two_step_mark_done(); log_activity((int) $u['id'], (int) $u['id'], 'two_step_on');
  notify((int) $u['id'], 'account', 'Two-step sign-in is on', 'From now on WDOS asks for a code from your authenticator app when you sign in. Keep your backup codes somewhere safe.', '#/settings');
  return ['ok' => true, 'backup_codes' => $codes, 'user' => public_user(row('SELECT * FROM users WHERE id=?', [(int) $u['id']]))];
});
route('GET', '/me/two-step', function () { $u = require_user(); $st = json_decode((string) ($u['two_step_codes'] ?? ''), true) ?: []; return ['on' => (int) ($u['two_step_on'] ?? 0) === 1, 'policy' => policy('hq_two_step') ?: 'optional', 'backup_left' => count($st['backup'] ?? []), 'hq' => is_hq($u)]; });
route('POST', '/me/two-step/off', function () {
  $u = require_user(); if ((policy('hq_two_step') ?: 'optional') === 'required' && is_hq($u)) fail(422, 'Two-step sign-in is required for HQ staff. A super administrator can reset it if you lost your phone.', 'required');
  require_reauth($u); q('UPDATE users SET two_step_on=0, two_step_secret=NULL, two_step_codes=NULL WHERE id=?', [(int) $u['id']]); log_activity((int) $u['id'], (int) $u['id'], 'two_step_off');
  return ['ok' => true];
});
route('POST', '/me/two-step/codes', function () { $u = require_user(); if ((int) $u['two_step_on'] !== 1) fail(409, 'Two-step sign-in is not on.', 'not_set'); require_reauth($u); return ['backup_codes' => two_step_backup_codes((int) $u['id'])]; });
/** A super administrator resets a staff login's two-step sign-in (a lost phone). She sets it up again at her next sign-in. */
route('POST', '/hq/staff/(\d+)/two-step/reset', function ($id) {
  $me = require_hq(); if ($me['role'] !== 'super_admin') fail(403, 'Only a super administrator can reset two-step sign-in.', 'forbidden');
  $id = (int) $id; $u = row("SELECT * FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status<>'deleted'", [$id]); if (!$u) fail(404, 'That staff login was not found.', 'not_found');
  if (function_exists('owner_guard') && $id !== (int) $me['id']) owner_guard($me, $id, 'change');
  require_reauth($me);
  q('UPDATE users SET two_step_on=0, two_step_secret=NULL, two_step_codes=NULL WHERE id=?', [$id]); q('DELETE FROM sessions WHERE user_id=?', [$id]);
  log_activity((int) $me['id'], $id, 'two_step_reset');
  return ['ok' => true];
});
