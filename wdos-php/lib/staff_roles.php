<?php
declare(strict_types=1);
/* v109.136: routes of the approved HQ staff roles. The roster and shared functions are in lib/staff_roles_fns.php. */

/* ---- the structure page: which login holds which role ---- */
route('GET', '/hq/staff/structure', function () {
  $me = require_hq();
  $logins = rows("SELECT id, first_name, last_name, email, role, status, designation, staff_role, last_seen_at FROM users WHERE role IN ('hq_admin','super_admin') ORDER BY first_name, last_name");
  $roles = []; foreach (array_keys(STAFF_ROLES) as $k) $roles[] = sr_role_shape($k) + ['suggest' => sr_suggest($k, $logins)];
  return ['roles' => $roles, 'can_manage' => $me['role'] === 'super_admin',
    'logins' => array_map(fn($l) => ['id' => (int) $l['id'], 'name' => trim($l['first_name'] . ' ' . $l['last_name']), 'email' => $l['email'], 'role' => $l['role'], 'status' => $l['status'], 'designation' => (string) $l['designation'], 'staff_role' => isset(STAFF_ROLES[(string) $l['staff_role']]) ? $l['staff_role'] : null, 'last_seen_at' => $l['last_seen_at']], $logins)];
});
/* A super administrator gives logins their roles (and may change whom a role reports to). Areas and designation follow the role.
   A super administrator keeps every area; nobody's role on WDOS (staff or super administrator) is changed here. */
route('POST', '/hq/staff/structure', function () {
  $me = require_hq(); if ($me['role'] !== 'super_admin') fail(403, 'Only a super administrator can give staff their roles.', 'forbidden');
  $b = body(); $assign = is_array($b['assign'] ?? null) ? $b['assign'] : []; $lines = is_array($b['reports_to'] ?? null) ? $b['reports_to'] : [];
  $changed = 0;
  foreach ($assign as $uid => $role) {
    $uid = (int) $uid; $role = (string) $role; if ($role !== '' && !isset(STAFF_ROLES[$role])) fail(422, 'That role is not on the approved staff list.', 'role');
    $u = row("SELECT id, role, email, staff_role, designation, hq_features FROM users WHERE id=? AND role IN ('hq_admin','super_admin')", [$uid]); if (!$u) fail(404, 'That staff login was not found.', 'not_found');
    if ($role === (string) $u['staff_role']) continue;
    if ($role === '') { q('UPDATE users SET staff_role=NULL, reports_to_role=NULL WHERE id=?', [$uid]); log_activity((int) $me['id'], $uid, 'staff_role_removed', $u['email'] . ' · ' . (string) $u['staff_role']); $changed++; continue; }
    $R = STAFF_ROLES[$role]; $feat = $u['role'] === 'super_admin' || $R['features'] === null ? null : implode(',', $R['features']);
    q('UPDATE users SET staff_role=?, designation=?, hq_features=? WHERE id=?', [$role, mb_substr($R['designation'], 0, 160), $feat, $uid]);
    log_activity((int) $me['id'], $uid, 'staff_role_set', $u['email'] . ' · ' . $R['designation']); $changed++;
  }
  foreach ($lines as $role => $to) {
    $role = (string) $role; $to = (string) $to; if (!isset(STAFF_ROLES[$role])) continue;
    if ($to !== '' && $to !== 'none' && (!isset(STAFF_ROLES[$to]) || $to === $role)) fail(422, 'Choose a role on the approved staff list.', 'reports_to');
    $val = $to === '' || $to === (string) (STAFF_ROLES[$role]['reports_to'] ?? '') ? null : $to;
    q('UPDATE users SET reports_to_role=? WHERE staff_role=?', [$val, $role]); $changed++;
  }
  return ['ok' => true, 'changed' => $changed];
});
/* ---- her own role, for the HQ dashboard ---- */
route('GET', '/hq/me/role', function () {
  $me = require_hq(); $k = staff_role_of($me);
  if (!$k) return ['role' => null, 'designation' => (string) ($me['designation'] ?? '')];
  $o = sr_role_shape($k);
  $o['team'] = []; foreach (array_keys(STAFF_ROLES) as $x) if ($x !== $k && (sr_reports_to($x) === $k || (STAFF_ROLES[$x]['also_reports_to'] ?? '') === $k)) $o['team'][] = ['key' => $x, 'designation' => STAFF_ROLES[$x]['designation'], 'people' => sr_holders($x)];
  $o['pages'] = array_values(array_filter(array_map(fn($p) => ['href' => $p[0], 'label' => $p[1]], STAFF_ROLES[$k]['pages']), function ($p) use ($me) {
    $f = hq_features_of($me); if ($f === null) return true;
    foreach (HQ_FEATURE_PATHS as $feat => $rx) { $api = preg_replace(['#^\#/#', '#\?.*$#'], ['/', ''], $p['href']); if (preg_match($rx, $api) || preg_match($rx, '/hq' . $api)) return in_array($feat, $f, true); }
    return true; }));
  return ['role' => $o, 'designation' => (string) ($me['designation'] ?? '')];
});
