<?php
declare(strict_types=1);
/* v109.65: HQ staff invitations, the WDOS owner account and the kill switch (Azeez, 1 Dec 2026).
 *
 * Invitations: a super administrator invites a person by email and picks what the login may do (HQ administrator with chosen
 * areas, or super administrator). The email carries a one-time link valid for 7 days. Only a hash of the link is stored.
 * The person sets her name and password, or accepts with Google when her Google email is the invited one. After that she
 * can sign in with her password or with Continue with Google.
 *
 * The owner: one account no other administrator can change, suspend, demote, reset or delete. Only the owner invites
 * super administrators and uses the kill switch.
 *
 * The kill switch (lockdown): switches off every HQ login except the owner's, signs them out everywhere, signs the owner out
 * on every other device and cancels every unused invitation. lib/breakglass.php does the same from the server (cPanel)
 * when the owner account itself has been taken over. */

const STAFF_INVITE_DAYS = 7;

function owner_id(): int {
  try {
    $id = (int) (val("SELECT id FROM users WHERE is_owner=1 AND status<>'deleted' ORDER BY id LIMIT 1") ?? 0);
    if (!$id) {      // a new installation, or the owner account was lost: the first active super administrator becomes the owner
      $id = (int) (val("SELECT id FROM users WHERE role='super_admin' AND status='active' ORDER BY id LIMIT 1") ?? 0);
      if ($id) { q('UPDATE users SET is_owner=1 WHERE id=?', [$id]); log_activity($id, $id, 'owner_transferred', 'Set as the WDOS owner (no owner was set)'); }
    }
    return $id;
  } catch (PDOException $e) { return 0; }     // before migration 060
}
function is_owner(array $u): bool { return ($u['status'] ?? '') === 'active' && (int) ($u['id'] ?? 0) > 0 && (int) $u['id'] === owner_id(); }
function require_owner(): array { $me = require_hq(); if (!is_owner($me)) fail(403, 'Only the WDOS owner can do this.', 'owner_only'); return $me; }

/** Nobody but the owner touches the owner account, and only the owner touches another super administrator. */
function owner_guard(array $me, int $target, string $what = 'change'): void {
  if ($target === (int) $me['id']) return;
  owner_id();
  try { $t = row('SELECT role, is_owner FROM users WHERE id=?', [$target]); } catch (PDOException $e) { return; }
  if (!$t) return;
  if ((int) $t['is_owner'] === 1) fail(403, "This is the WDOS owner account. Nobody else can $what it.", 'owner');
  if ($t['role'] === 'super_admin' && !is_owner($me)) fail(403, "Only the WDOS owner can $what a super administrator.", 'owner_only');
}

/** Security changes ask for the person's own password again, so a session left open on a shared computer is not enough. */
function require_reauth(array $me): void {
  throttle('reauth:' . $me['id'], 6, 900);
  if (empty($me['password_hash'])) fail(422, 'Set a password in Settings first. WDOS asks for it before any security change.', 'no_password');
  if (!password_verify((string) (body()['confirm_password'] ?? ''), (string) $me['password_hash'])) { throttle_hit('reauth:' . $me['id']); fail(401, 'That password is not correct.', 'reauth'); }
}

function staff_role_label(string $r): string { return $r === 'super_admin' ? 'Super administrator' : 'HQ administrator'; }
function staff_areas(?string $f): array {
  if ($f === null) return ['Every area'];
  return array_values(array_map(fn($k) => HQ_FEATURES[$k] ?? $k, array_filter(explode(',', $f))));
}
function staff_invite_status(array $i): string {
  if ($i['accepted_at']) return 'accepted';
  if ($i['revoked_at']) return 'revoked';
  return strtotime($i['expires_at'] . ' UTC') <= time() ? 'expired' : 'pending';
}
function staff_invite_find(string $tok): ?array {
  if (strlen($tok) < 30) return null;
  return row('SELECT * FROM staff_invites WHERE token_hash=?', [hash('sha256', $tok)]) ?: null;
}

/** A fresh link (the old one stops working) and the email. Returns the link so HQ can also pass it on by private message. */
function staff_invite_send(int $id): array {
  $i = row('SELECT * FROM staff_invites WHERE id=?', [$id]); $tok = token(32);
  q('UPDATE staff_invites SET token_hash=?, expires_at=?, sent_at=?, sent_count=sent_count+1 WHERE id=?', [hash('sha256', $tok), gmdate('Y-m-d H:i:s', time() + STAFF_INVITE_DAYS * 86400), now(), $id]);
  $link = app_origin() . '/#/staff-invite/' . $tok;
  $by = row('SELECT first_name, last_name FROM users WHERE id=?', [(int) $i['invited_by']]);
  $byName = $by ? trim($by['first_name'] . ' ' . $by['last_name']) : 'WODDI HQ';
  $areas = staff_areas($i['role'] === 'super_admin' ? null : $i['features']);
  $mailed = false;
  if (mail_configured()) {
    $mailed = mail_queue((string) $i['email'], (string) $i['first_name'], 'You are invited to the WODDI HQ admin dashboard', mail_wrap('Dear ' . htmlspecialchars($i['first_name'] !== '' ? (string) $i['first_name'] : 'colleague') . ',',
      '<p>' . htmlspecialchars($byName) . ' has invited you to the WODDI Digital Operating System (WDOS) HQ admin dashboard as <b>' . staff_role_label((string) $i['role']) . '</b>'
      . ($i['designation'] !== '' ? ' (' . htmlspecialchars((string) $i['designation']) . ')' : '') . '.</p>'
      . '<p>What your login opens: ' . htmlspecialchars(implode(', ', $areas)) . '.</p>'
      . '<p>Press the button within ' . STAFF_INVITE_DAYS . ' days. You enter your name and choose a password, or accept with Google if this email is a Google account. Next time you can sign in with either.</p>'
      . '<p style="color:#666">This link works once and only for ' . htmlspecialchars((string) $i['email']) . '. If you did not expect it, ignore this email.</p>',
      'Accept the invitation', $link));
    if ($mailed && PHP_SAPI !== 'cli') after_response(fn() => mail_drain(4));
  }
  return [$link, $mailed];
}

/** The invitation becomes a login. Only one acceptance can ever win, even if the link is pressed twice at once. */
function staff_accept(array $inv, string $first, string $last, ?string $pwHash, ?string $googleSub, string $with): int {
  if (lockdown_state()) fail(423, 'WDOS is in lockdown. No new HQ login can be opened until the owner lifts it.', 'lockdown');
  $st = q("UPDATE staff_invites SET accepted_at=?, accepted_with=? WHERE id=? AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at>?", [now(), $with, (int) $inv['id'], now()]);
  if ($st->rowCount() !== 1) fail(409, 'This invitation was already used, cancelled or has expired. Ask WODDI HQ for a new one.', 'invite_gone');
  if (val('SELECT 1 FROM users WHERE email=?', [$inv['email']]) || ($googleSub && val('SELECT 1 FROM users WHERE google_sub=?', [$googleSub]))) {
    q("UPDATE staff_invites SET accepted_at=NULL, accepted_with='' WHERE id=?", [(int) $inv['id']]);
    fail(409, 'A WDOS account already uses this email. Ask WODDI HQ to give that account HQ access instead.', 'email_taken');
  }
  $role = $inv['role'] === 'super_admin' ? 'super_admin' : 'hq_admin';
  $id = ins("INSERT INTO users (email,password_hash,google_sub,first_name,last_name,role,status,signup_method,must_change_password,designation,hq_features,created_at) VALUES (?,?,?,?,?,?,'active','staff_invite',0,?,?,?)",
    [$inv['email'], $pwHash, $googleSub, $first, $last, $role, (string) $inv['designation'], $role === 'super_admin' ? null : $inv['features'], now()]);
  q('UPDATE users SET member_no=? WHERE id=?', [sprintf('HQ-%04d', $id), $id]);
  q('UPDATE staff_invites SET accepted_user_id=? WHERE id=?', [$id, (int) $inv['id']]);
  log_activity((int) $inv['invited_by'], $id, 'hq_invite_accepted', $inv['email'] . ' · ' . staff_role_label($role) . ' · ' . $with);
  notify((int) $inv['invited_by'], 'account', trim("$first $last") . ' accepted the HQ invitation', staff_role_label($role) . ' · ' . $inv['email'], '#/staff');
  if ($role === 'super_admin') owner_mail('A new super administrator joined WDOS', trim("$first $last") . ' (' . $inv['email'] . ') accepted an invitation and is now a super administrator. If you did not expect this, open Staff and logins and use the kill switch.');
  return $id;
}

/** Security notices go to the owner by email as well as inside WDOS, so a takeover cannot hide them by changing the app. */
function owner_mail(string $subject, string $text): void {
  $o = owner_id(); if (!$o) return;
  $u = row('SELECT email, first_name FROM users WHERE id=?', [$o]); if (!$u) return;
  notify($o, 'account', $subject, $text, '#/staff');
  if (mail_configured() && !str_ends_with((string) $u['email'], '.invalid')) {
    mail_queue((string) $u['email'], (string) $u['first_name'], 'WDOS security: ' . $subject, mail_wrap('WDOS security notice', '<p>' . htmlspecialchars($text) . '</p><p style="color:#666">' . gmdate('j M Y, H:i') . ' GMT</p>', 'Open Staff and logins', app_origin() . '/#/staff'));
    if (PHP_SAPI !== 'cli') after_response(fn() => mail_drain(4));
  }
}

function lockdown_state(): ?array {
  $s = function_exists('setting') ? setting('security_lockdown', '') : '';
  $d = $s !== '' ? json_decode($s, true) : null; return is_array($d) ? $d : null;
}
/** The kill switch. $keepToken: the owner's own session in this browser stays open (null signs the owner out everywhere too). */
function lockdown_run(int $ownerId, string $reason, string $via, ?string $keepToken): array {
  $ids = array_map('intval', array_column(rows("SELECT id FROM users WHERE role IN ('hq_admin','super_admin') AND status='active' AND id<>?", [$ownerId]), 'id'));
  foreach ($ids as $id) {
    q("UPDATE users SET status='suspended', locked_by_lockdown=1 WHERE id=?", [$id]);
    q('DELETE FROM sessions WHERE user_id=?', [$id]);
  }
  if ($keepToken !== null && $keepToken !== '') q('DELETE FROM sessions WHERE user_id=? AND token_hash<>?', [$ownerId, hash('sha256', $keepToken)]);
  else q('DELETE FROM sessions WHERE user_id=?', [$ownerId]);
  $inv = q('UPDATE staff_invites SET revoked_at=?, revoked_by=? WHERE accepted_at IS NULL AND revoked_at IS NULL', [now(), $ownerId])->rowCount();
  $prev = lockdown_state();
  set_setting('security_lockdown', json_encode(['at' => now(), 'by' => $ownerId, 'via' => $via, 'reason' => mb_substr($reason, 0, 300),
    'locked' => array_values(array_unique(array_merge($prev['locked'] ?? [], $ids)))]));
  log_activity($ownerId, $ownerId, 'security_lockdown', $via . ': ' . count($ids) . ' HQ logins switched off, ' . $inv . ' invitations cancelled. ' . $reason);
  owner_mail('Lockdown switched on', count($ids) . ' HQ logins were switched off and signed out, ' . $inv . ' unused invitations were cancelled' . ($via === 'server' ? ', and your own account was reset from the server' : '') . '. Reason given: ' . ($reason !== '' ? $reason : 'none') . '.');
  return ['locked' => count($ids), 'invites_cancelled' => $inv];
}
