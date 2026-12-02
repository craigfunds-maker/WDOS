<?php
declare(strict_types=1);
/* v109.65: routes for HQ staff invitations, the owner account and the kill switch. The rules are in staffadmin_fns.php. */

function invite_shape(array $i): array {
  $by = row('SELECT first_name, last_name FROM users WHERE id=?', [(int) $i['invited_by']]);
  $acc = $i['accepted_user_id'] ? row('SELECT first_name, last_name, status FROM users WHERE id=?', [(int) $i['accepted_user_id']]) : null;
  return ['id' => (int) $i['id'], 'email' => $i['email'], 'first_name' => $i['first_name'], 'role' => $i['role'], 'role_label' => staff_role_label((string) $i['role']),
    'areas' => staff_areas($i['role'] === 'super_admin' ? null : $i['features']), 'designation' => $i['designation'], 'status' => staff_invite_status($i),
    'invited_by' => $by ? trim($by['first_name'] . ' ' . $by['last_name']) : '', 'created_at' => $i['created_at'], 'sent_at' => $i['sent_at'], 'sent_count' => (int) $i['sent_count'],
    'expires_at' => $i['expires_at'], 'accepted_at' => $i['accepted_at'], 'accepted_with' => $i['accepted_with'], 'accepted_user_id' => $i['accepted_user_id'] ? (int) $i['accepted_user_id'] : null,
    'accepted_name' => $acc ? trim($acc['first_name'] . ' ' . $acc['last_name']) : '', 'revoked_at' => $i['revoked_at']];
}
function require_super(): array { $me = require_hq(); if ($me['role'] !== 'super_admin') fail(403, 'Only a super administrator manages HQ staff invitations.', 'forbidden'); return $me; }

route('GET', '/hq/staff/invites', function () {
  $me = require_super();
  return ['items' => array_map('invite_shape', rows('SELECT * FROM staff_invites ORDER BY id DESC LIMIT 200')), 'features' => HQ_FEATURES, 'is_owner' => is_owner($me),
    'mail' => mail_configured(), 'lockdown' => (bool) lockdown_state(), 'days' => STAFF_INVITE_DAYS];
});
route('POST', '/hq/staff/invites', function () {
  $me = require_super(); $b = body();
  if (lockdown_state()) fail(423, 'WDOS is in lockdown. Lift it before inviting anyone.', 'lockdown');
  $email = strtolower(str_in('email', 190)); $first = str_in('first_name', 80);
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'Enter a valid email address. The invitation goes to it and the person signs in with it.', 'email');
  $role = ($b['role'] ?? '') === 'super_admin' ? 'super_admin' : 'hq_admin';
  if ($role === 'super_admin') { if (!is_owner($me)) fail(403, 'Only the WDOS owner can invite a super administrator.', 'owner_only'); require_reauth($me); }
  $feat = null;
  if ($role === 'hq_admin' && empty($b['all'])) {
    $feat = implode(',', array_values(array_intersect(array_keys(HQ_FEATURES), (array) ($b['features'] ?? []))));
    if ($feat === '') fail(422, 'Tick at least one area, or choose every area.', 'features');
  }
  if (str_contains(str_in('designation', 160), '@')) fail(422, 'The designation looks like an email address. Type the job title instead.', 'designation');
  $ex = row("SELECT id, role, status FROM users WHERE email=? AND status<>'deleted'", [$email]);
  if ($ex) fail(409, in_array($ex['role'], ['hq_admin', 'super_admin'], true) ? 'This person already has an HQ login. Change it in the list above.' : 'A WDOS account already uses this email. Open that person under Members and give HQ access there, or invite another address.', 'email_taken');
  throttle('invite:' . $me['id'], 30, 3600); throttle_hit('invite:' . $me['id']);
  // a newer invitation to the same address replaces the older one
  q('UPDATE staff_invites SET revoked_at=?, revoked_by=? WHERE email=? AND accepted_at IS NULL AND revoked_at IS NULL', [now(), (int) $me['id'], $email]);
  $id = ins('INSERT INTO staff_invites (email,first_name,role,features,designation,token_hash,expires_at,invited_by,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
    [$email, $first, $role, $feat, str_in('designation', 160), hash('sha256', token(32)), now(), (int) $me['id'], now()]);
  [$link, $mailed] = staff_invite_send($id);
  log_activity((int) $me['id'], null, 'hq_invite_sent', $email . ' · ' . staff_role_label($role) . ($feat !== null ? ' · ' . $feat : ''), 'staff_invite', $id);
  if ($role === 'super_admin') owner_mail('Super administrator invitation sent', 'An invitation to become a super administrator was sent to ' . $email . '.');
  return ['ok' => true, 'id' => $id, 'mailed' => $mailed, 'link' => $link];
});
route('POST', '/hq/staff/invites/(\d+)/resend', function ($id) {
  $me = require_super(); if (lockdown_state()) fail(423, 'WDOS is in lockdown. Lift it before inviting anyone.', 'lockdown');
  $i = row('SELECT * FROM staff_invites WHERE id=?', [(int) $id]); if (!$i) fail(404, 'That invitation was not found.', 'not_found');
  if ($i['accepted_at']) fail(409, 'This invitation was already accepted.', 'accepted');
  if ($i['role'] === 'super_admin' && !is_owner($me)) fail(403, 'Only the WDOS owner can send a super administrator invitation.', 'owner_only');
  if (val("SELECT 1 FROM users WHERE email=? AND status<>'deleted'", [$i['email']])) fail(409, 'A WDOS account already uses this email.', 'email_taken');
  q('UPDATE staff_invites SET revoked_at=NULL, revoked_by=NULL WHERE id=?', [(int) $id]);
  [$link, $mailed] = staff_invite_send((int) $id);
  log_activity((int) $me['id'], null, 'hq_invite_resent', $i['email'], 'staff_invite', (int) $id);
  return ['ok' => true, 'mailed' => $mailed, 'link' => $link];
});
route('POST', '/hq/staff/invites/(\d+)/revoke', function ($id) {
  $me = require_super();
  $n = q('UPDATE staff_invites SET revoked_at=?, revoked_by=? WHERE id=? AND accepted_at IS NULL AND revoked_at IS NULL', [now(), (int) $me['id'], (int) $id])->rowCount();
  if (!$n) fail(409, 'This invitation was already used or cancelled.', 'not_pending');
  log_activity((int) $me['id'], null, 'hq_invite_cancelled', (string) val('SELECT email FROM staff_invites WHERE id=?', [(int) $id]), 'staff_invite', (int) $id);
  return ['ok' => true];
});

/* ---- the invited person (not signed in) ---- */
route('GET', '/staff-invite/info', function () {
  throttle('invite-bad:' . client_ip(), 20, 900);         // wrong links only: guessing is slowed, real people are not
  $i = staff_invite_find((string) ($_GET['t'] ?? ''));
  if (!$i) throttle_hit('invite-bad:' . client_ip());
  if (!$i) fail(404, 'This invitation link is not valid. Check that you opened the whole link from the email.', 'invite_gone');
  $st = staff_invite_status($i);
  if ($st !== 'pending') fail(410, ['accepted' => 'This invitation was already accepted. Sign in with your email and password, or with Google.', 'revoked' => 'WODDI HQ cancelled this invitation. Ask HQ for a new one if you still need access.', 'expired' => 'This invitation has expired. Ask WODDI HQ to send it again.'][$st], 'invite_' . $st);
  $s = invite_shape($i);
  return ['email' => $s['email'], 'first_name' => $s['first_name'], 'role_label' => $s['role_label'], 'areas' => $s['areas'], 'designation' => $s['designation'], 'invited_by' => $s['invited_by'],
    'expires_at' => $s['expires_at'], 'google' => (bool) cfg('GOOGLE_CLIENT_ID') && (bool) cfg('GOOGLE_CLIENT_SECRET'), 'lockdown' => (bool) lockdown_state()];
});
route('POST', '/staff-invite/accept', function () {
  throttle('invite-bad:' . client_ip(), 20, 900);
  $i = staff_invite_find(str_in('t', 120)); if (!$i) throttle_hit('invite-bad:' . client_ip());
  if (!$i) fail(404, 'This invitation link is not valid.', 'invite_gone');
  $first = str_in('first_name', 80); $last = str_in('last_name', 80); $pw = (string) (body()['password'] ?? '');
  if (mb_strlen($first) < 2 || mb_strlen($last) < 2) fail(422, 'Enter your first name and surname.', 'name');
  if (strlen($pw) < 10) fail(422, 'Choose a password of at least 10 characters. HQ logins open everyone\'s records.', 'password');
  if (strcasecmp($pw, (string) $i['email']) === 0) fail(422, 'Do not use your email address as the password.', 'password');
  $id = staff_accept($i, $first, $last, password_hash($pw, PASSWORD_DEFAULT), null, 'password');
  session_start_for($id, 'password');
  return ['ok' => true, 'user' => public_user(row('SELECT * FROM users WHERE id=?', [$id]))];
});

/* ---- the owner and the kill switch ---- */
route('GET', '/hq/security', function () {
  $me = require_super(); $o = owner_id(); $ou = $o ? row('SELECT id, first_name, last_name, email FROM users WHERE id=?', [$o]) : null; $ld = lockdown_state();
  $locked = rows("SELECT id, first_name, last_name, email, role, designation FROM users WHERE locked_by_lockdown=1 AND status='suspended' ORDER BY first_name");
  $events = rows("SELECT a.action, a.detail, a.created_at, CONCAT(u.first_name,' ',u.last_name) actor FROM activity_log a LEFT JOIN users u ON u.id=a.actor_id
                  WHERE a.action IN ('security_lockdown','security_lockdown_lifted','owner_transferred','hq_role_changed','hq_invite_sent','hq_invite_accepted','hq_invite_cancelled','hq_staff_switched_off','hq_staff_deleted','hq_staff_created','password_reset')
                  ORDER BY a.id DESC LIMIT 30");
  return ['owner' => $ou ? ['id' => (int) $ou['id'], 'name' => trim($ou['first_name'] . ' ' . $ou['last_name']), 'email' => $ou['email']] : null, 'is_owner' => is_owner($me),
    'lockdown' => $ld ? ['at' => $ld['at'], 'via' => $ld['via'] ?? 'app', 'reason' => $ld['reason'] ?? ''] : null,
    'locked' => array_map(fn($r) => ['id' => (int) $r['id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'email' => $r['email'], 'role' => $r['role'], 'designation' => $r['designation']], $locked),
    'super_admins' => array_map(fn($r) => ['id' => (int) $r['id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name'])], rows("SELECT id, first_name, last_name FROM users WHERE role='super_admin' AND status='active' AND is_owner=0 ORDER BY first_name")),
    'events' => $events];
});
route('POST', '/hq/security/lockdown', function () {
  $me = require_owner(); require_reauth($me);
  if (empty(body()['confirm'])) fail(422, 'Confirm that you want to switch every other HQ login off.', 'confirm');
  return ['ok' => true] + lockdown_run((int) $me['id'], str_in('reason', 300), 'app', $_COOKIE[SESSION_COOKIE] ?? null);
});
/** Lift the lockdown. The logins ticked are switched back on; the rest stay off until deleted or switched on later. */
route('POST', '/hq/security/restore', function () {
  $me = require_owner(); require_reauth($me);
  $ids = array_map('intval', (array) (body()['ids'] ?? [])); $back = 0;
  foreach ($ids as $id) $back += q("UPDATE users SET status='active', locked_by_lockdown=0 WHERE id=? AND locked_by_lockdown=1 AND status='suspended'", [$id])->rowCount();
  $end = !empty(body()['end']);
  if ($end) set_setting('security_lockdown', '');
  log_activity((int) $me['id'], (int) $me['id'], 'security_lockdown_lifted', ($end ? 'Lockdown lifted. ' : '') . $back . ' logins switched back on');
  return ['ok' => true, 'restored' => $back, 'lifted' => $end];
});
route('POST', '/hq/security/owner', function () {
  $me = require_owner(); require_reauth($me); $to = (int) (body()['user_id'] ?? 0);
  $t = row("SELECT * FROM users WHERE id=? AND role='super_admin' AND status='active'", [$to]); if (!$t || $to === (int) $me['id']) fail(422, 'Choose another active super administrator.', 'target');
  q('UPDATE users SET is_owner=0 WHERE id=?', [(int) $me['id']]); q('UPDATE users SET is_owner=1 WHERE id=?', [$to]);
  log_activity((int) $me['id'], $to, 'owner_transferred', $me['email'] . ' to ' . $t['email']);
  owner_mail('You are now the WDOS owner', trim($me['first_name'] . ' ' . $me['last_name']) . ' handed the WDOS owner account to you. You alone can now invite super administrators and use the kill switch.');
  return ['ok' => true];
});
/** The owner makes an HQ administrator a super administrator, or the other way round. */
route('POST', '/hq/staff/(\d+)/role', function ($id) {
  $me = require_owner(); require_reauth($me); $id = (int) $id;
  if ($id === (int) $me['id']) fail(422, 'You cannot change your own role.', 'self');
  $u = row("SELECT * FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status<>'deleted'", [$id]); if (!$u) fail(404, 'That staff login was not found.', 'not_found');
  $role = (body()['role'] ?? '') === 'super_admin' ? 'super_admin' : 'hq_admin';
  q('UPDATE users SET role=?, hq_features=? WHERE id=?', [$role, $role === 'super_admin' ? null : $u['hq_features'], $id]);
  q('DELETE FROM sessions WHERE user_id=?', [$id]);         // signs in again with the new rights
  log_activity((int) $me['id'], $id, 'hq_role_changed', $u['email'] . ' · ' . staff_role_label($role));
  return ['ok' => true];
});
