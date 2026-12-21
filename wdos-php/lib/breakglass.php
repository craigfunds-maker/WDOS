<?php
declare(strict_types=1);
/* v109.65: WDOS emergency recovery ("break glass"). For the day the OWNER account itself has been taken over, so the kill switch
 * inside WDOS cannot be reached. It runs only from the server (cPanel Cron Jobs or Terminal), never from the web: the lib folder
 * is closed to browsers by .htaccess, and the script stops unless PHP runs from the command line.
 *
 *   /opt/cpanel/ea-php83/root/usr/bin/php /home/woddicrm/public_html/lib/breakglass.php --confirm=RECOVER --owner-email=you@example.org
 *
 * What it does, in order:
 *  1. switches off every HQ login except the owner's, signs them out and cancels every unused invitation (the kill switch);
 *  2. signs the owner account out on every device too (whoever holds it is thrown out);
 *  3. on the owner account: sets the email given (if any), removes the password, the Google link and every fingerprint/passkey,
 *     makes sure it is an active super administrator and the only owner;
 *  4. emails a one-time password link (valid 2 hours) to the owner email.
 * It refuses to run again within 30 minutes, so a cron line left in place does not keep resetting the account.
 * --print-link also prints the link here (cPanel then emails the cron output to the cPanel contact address). */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
foreach (['core', 'push', 'notify_i18n', 'notify', 'inspire_fns', 'v109_fns', 'staffadmin_fns'] as $f) require_once __DIR__ . "/$f.php";
$opt = []; foreach (array_slice($argv, 1) as $a) if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) $opt[$m[1]] = $m[2] ?? '1';
// links in the email need the site address: APP_URL from the settings file, or --site (woddicrm.org by default)
if (!cfg('APP_URL')) { $_SERVER['HTTP_HOST'] = preg_replace('#^https?://#', '', (string) ($opt['site'] ?? 'woddicrm.org')); $_SERVER['HTTPS'] = 'on'; }

$say = function (string $s): void { fwrite(STDOUT, '[WDOS break-glass] ' . $s . "\n"); };
if (($opt['confirm'] ?? '') !== 'RECOVER') { $say('Nothing done. Add --confirm=RECOVER to run it.'); exit(2); }

try { val('SELECT is_owner FROM users LIMIT 1'); } catch (PDOException $e) { $say('This WDOS has not run its v109.65 update yet (open the site once, then run this again).'); exit(7); }

$last = setting('breakglass_last', '');
if ($last !== '' && strtotime($last . ' UTC') > time() - 1800 && empty($opt['again'])) { $say("Already run at $last GMT. Not run again (it would send a new link and undo the last one). Remove the cron line. Use --again to force it."); exit(3); }

$owner = owner_id();
if (!$owner) { $owner = (int) (val("SELECT id FROM users WHERE role='super_admin' AND status<>'deleted' ORDER BY id LIMIT 1") ?? 0); }
if (!$owner) { $say('No owner or super administrator account was found. Use /api/setup with the ADMIN_KEY instead.'); exit(4); }

$email = strtolower(trim((string) ($opt['owner-email'] ?? '')));
if ($email !== '') {
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $say('That owner email is not valid. Nothing done.'); exit(5); }
  $other = val('SELECT id FROM users WHERE email=? AND id<>?', [$email, $owner]);
  if ($other) { $say("Another account (id $other) uses $email. Use another address, or delete that account first. Nothing done."); exit(6); }
}

set_setting('breakglass_last', now());
$r = lockdown_run($owner, 'Emergency recovery from the server', 'server', null);
q("DELETE s FROM sessions s JOIN users u ON u.id=s.user_id WHERE u.role IN ('hq_admin','super_admin')");      // every HQ session, whatever state the login is in
if ($email !== '') q('UPDATE users SET email=? WHERE id=?', [$email, $owner]);
q("UPDATE users SET password_hash=NULL, google_sub=NULL, must_change_password=0, status='active', role='super_admin', is_owner=1, locked_by_lockdown=0 WHERE id=?", [$owner]);
try { q('UPDATE users SET two_step_on=0, two_step_secret=NULL, two_step_codes=NULL WHERE id=?', [$owner]); } catch (PDOException $e) { }      // v109.126: the owner sets two-step up again
q('UPDATE users SET is_owner=0 WHERE id<>?', [$owner]);
foreach (['webauthn_credentials', 'push_subscriptions'] as $t) { try { q("DELETE FROM $t WHERE user_id=?", [$owner]); } catch (PDOException $e) { } }
q('UPDATE password_resets SET used_at=? WHERE user_id=? AND used_at IS NULL', [now(), $owner]);
$tok = token(32);
q('INSERT INTO password_resets (token_hash,user_id,expires_at) VALUES (?,?,?)', [hash('sha256', $tok), $owner, gmdate('Y-m-d H:i:s', time() + 7200)]);
$link = app_origin() . '/#/reset/' . $tok;
$u = row('SELECT email, first_name FROM users WHERE id=?', [$owner]);
log_activity($owner, $owner, 'security_breakglass', 'Owner account reset from the server' . ($email !== '' ? ' and its email set to ' . $email : '') . '. ' . $r['locked'] . ' HQ logins switched off.');
$mailed = false;
if (mail_configured()) {
  $mailed = mail_queue((string) $u['email'], (string) $u['first_name'], 'WDOS emergency recovery: choose a new password', mail_wrap('WDOS emergency recovery',
    '<p>The WDOS owner account was recovered from the server. Every HQ login except yours is switched off, everyone was signed out, and your old password, Google link and fingerprints were removed.</p>'
    . '<p>Press the button within 2 hours to choose a new password. Then open Staff and logins, switch back on only the people you trust, and lift the lockdown.</p>',
    'Choose a new password', $link));
  try { mail_drain(6); } catch (Throwable $e) { $say('The email is queued; WDOS sends it on the next visit to the site.'); }
}
$say("Done. {$r['locked']} HQ logins switched off, {$r['invites_cancelled']} invitations cancelled, everyone signed out.");
$say($mailed ? "A password link was emailed to {$u['email']} (valid 2 hours)." : 'Email is not set up, so no email was sent. Run again with --again --print-link to see the link.');
if (!empty($opt['print-link'])) $say("Password link (valid 2 hours, use it once): $link");
$say('Now remove the cron line in cPanel.');
foreach ($GLOBALS['wdos_after'] ?? [] as $fn) { try { $fn(); } catch (Throwable $e) { } }
