<?php
declare(strict_types=1);
/* v109.81: who a meeting has reached (Azeez, 3 Dec 2026: "some are not getting in-app notifications and emails for the meeting").
 * For each person invited: the meeting in her WDOS notifications (and whether she read it), the phones that get her push messages,
 * whether she has ever signed in (the in-app message waits until she does), and what happened to her email. Brevo accepts an email for
 * an address on its block list and then drops it, so WDOS showed it as sent; the block list and recent bounces are read from Brevo here.
 * The host or HQ can send the meeting again to those not reached, and HQ can take an address off Brevo's block list, except where the
 * person unsubscribed: her choice stands. Mistyped addresses (gamil.com) are flagged so HQ can correct them. */

const MD_TYPO = ['gamil.com' => 'gmail.com', 'gmial.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gmail.co' => 'gmail.com', 'gmail.con' => 'gmail.com', 'gnail.com' => 'gmail.com',
  'gmaill.com' => 'gmail.com', 'yaho.com' => 'yahoo.com', 'yahooo.com' => 'yahoo.com', 'yahoo.con' => 'yahoo.com', 'hotmial.com' => 'hotmail.com', 'hotmail.con' => 'hotmail.com', 'outlok.com' => 'outlook.com'];

const MD_DEAD = '/5\.1\.1|NoSuchUser|does not exist|mailbox not found|no such user|user unknown|unknown user|recipient not found|address rejected|mailbox unavailable|invalid recipient/i';
/** v109.98: true when her provider said the address has no account; WDOS stops emailing it until it is corrected. */
function md_dead(string $e): bool { $e = strtolower(trim($e)); if ($e === '') return false; try { return (bool) val('SELECT 1 FROM app_settings WHERE k=?', ['mail_dead_' . sha1($e)]); } catch (PDOException $x) { return false; } }
/** What is wrong with an address before anything is sent to it, or ''. */
function md_email_problem(string $e): string {
  $e = strtolower(trim($e)); if ($e === '' || str_ends_with($e, '@phone.wdos.invalid')) return 'No email address (signs in with her phone)';
  if (!filter_var($e, FILTER_VALIDATE_EMAIL)) return 'The email address is not valid';
  $dom = substr($e, strrpos($e, '@') + 1); if (isset(MD_TYPO[$dom])) return 'Probably mistyped: @' . $dom . ' should be @' . MD_TYPO[$dom];
  return '';
}
function md_brevo(string $method, string $path): array {
  $key = (string) cfg('BREVO_API_KEY', ''); if ($key === '') return [0, null];
  $ch = curl_init(rtrim((string) cfg('BREVO_API_BASE', 'https://api.brevo.com/v3'), '/') . $path);
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['api-key: ' . $key, 'Accept: application/json']]);
  $raw = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return [$code, json_decode($raw, true)];
}
/** Addresses Brevo will not deliver to, with the reason, and the recent bounces: [email => reason]. Kept for 15 minutes. */
function md_brevo_problems(bool $fresh = false): array {
  $ck = 'md_brevo_problems';
  if (!$fresh && ($c = val('SELECT result FROM ai_cache WHERE cache_key=? AND expires_at>?', [hash('sha256', $ck), now()]))) return json_decode((string) $c, true) ?: [];
  $out = [];
  for ($off = 0; $off < 5000; $off += 100) {
    [$code, $j] = md_brevo('GET', '/smtp/blockedContacts?limit=100&offset=' . $off); if ($code !== 200 || !is_array($j)) break;
    foreach ((array) ($j['contacts'] ?? []) as $c) {
      $why = (string) ($c['reason']['code'] ?? ''); $out[strtolower((string) $c['email'])] = ['blocked' => true, 'code' => $why,
        'reason' => ['unsubscribedViaEmail' => 'Unsubscribed from WODDI emails', 'unsubscribedViaApi' => 'Unsubscribed', 'unsubscribedViaMA' => 'Unsubscribed', 'adminBlocked' => 'Blocked in Brevo by an administrator',
          'hardBounce' => 'Brevo blocked it after the address bounced', 'contactFlaggedAsSpam' => 'She marked a WODDI email as spam'][$why] ?? ('Blocked by Brevo' . ($why !== '' ? ' (' . $why . ')' : ''))];
    }
    if (count((array) ($j['contacts'] ?? [])) < 100) break;
  }
  foreach (['hardBounces' => 'The address does not exist (hard bounce)', 'softBounces' => 'Her mailbox refused it (often full)'] as $ev => $label) {
    [$code, $j] = md_brevo('GET', '/smtp/statistics/events?event=' . $ev . '&days=30&limit=2500');
    if ($code === 200 && is_array($j)) foreach ((array) ($j['events'] ?? []) as $e) { $a = strtolower((string) ($e['email'] ?? '')); if ($a === '') continue;
      // v109.98: her mail provider answered that the account does not exist (Gmail 550 5.1.1 NoSuchUser, "mailbox not found").
      // Unblocking cannot help such an address, and every new try counts against WODDI's sending name: it needs correcting.
      if ($ev === 'hardBounces' && preg_match(MD_DEAD, (string) ($e['reason'] ?? ''))) { $out[$a] = ['blocked' => !empty($out[$a]['blocked']), 'code' => 'dead', 'dead' => true,
        'reason' => 'This email address does not exist: her mail provider says there is no such account. Ask her for the right address and correct it here.']; continue; }
      if (!isset($out[$a])) $out[$a] = ['blocked' => false, 'code' => $ev, 'reason' => $label]; }
  }
  foreach ($out as $a => $v) if (!empty($v['dead'])) try { q('REPLACE INTO app_settings (k,v) VALUES (?,?)', ['mail_dead_' . sha1($a), now()]); } catch (PDOException $e) { /* the check still stands */ }
  try { q('REPLACE INTO ai_cache (cache_key,feature,lane,model,result,created_at,expires_at) VALUES (?,?,?,?,?,?,?)', [hash('sha256', $ck), 'mail_check', 'brevo', '', json_encode($out), now(), gmdate('Y-m-d H:i:s', time() + 900)]); } catch (PDOException $e) { /* the answer still stands */ }
  return $out;
}
/** Everyone the meeting is for (and the host), with how far each has been reached. */
function md_people(array $m, bool $fresh = false): array {
  [$w, $p] = meeting_invited_sql($m); $join = meeting_join_sql($m, $w); $mid = (int) $m['id']; $url = '#/meetings/' . $mid;
  $ppl = rows("SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.last_seen_at, u.country_code FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE u.status='active' AND (u.id=? OR ($join)) ORDER BY u.first_name, u.last_name LIMIT 3000", array_merge([(int) $m['host_id']], $p));
  if (!$ppl) return [];
  $ids = implode(',', array_map(fn($r) => (int) $r['id'], $ppl));
  $note = []; foreach (rows("SELECT user_id, COUNT(*) n, MAX(read_at) rd FROM notifications WHERE kind='meeting' AND url=? AND user_id IN ($ids) GROUP BY user_id", [$url]) as $r) $note[(int) $r['user_id']] = $r;
  $push = []; foreach (rows("SELECT user_id, COUNT(*) n FROM push_subscriptions WHERE user_id IN ($ids) GROUP BY user_id") as $r) $push[(int) $r['user_id']] = (int) $r['n'];
  $seat = []; if (function_exists('lm_seats')) foreach (lm_seats() as $s) if (!isset($seat[(int) $s['user_id']])) $seat[(int) $s['user_id']] = lm_title($s['position_code'], $s['network'], $s['place']['cc']);
  $like = '%' . mb_substr($m['title'], 0, 60) . '%'; $mail = [];
  foreach (rows("SELECT LOWER(to_email) e, status, last_error, created_at FROM mail_outbox WHERE subject LIKE ? ORDER BY id", [$like]) as $r) $mail[$r['e']] = $r;      // the latest for each address
  $bad = mail_configured() ? md_brevo_problems($fresh) : [];
  $out = [];
  foreach ($ppl as $r) {
    $uid = (int) $r['id']; $addr = strtolower(trim((string) $r['email'])); $prob = md_email_problem($addr); $mx = $mail[$addr] ?? null; $br = $bad[$addr] ?? null;
    if (!$br && $prob === '' && md_dead($addr)) $br = ['blocked' => false, 'code' => 'dead', 'dead' => true, 'reason' => 'This email address does not exist: her mail provider says there is no such account. Ask her for the right address and correct it here.'];
    if ($br && !$br['blocked'] && $br['code'] === 'hardBounces' && val('SELECT 1 FROM app_settings WHERE k=?', ['mail_unblocked_' . sha1($addr)])) $br = null;      // v109.84: HQ unblocked her after that bounce
    if ($prob !== '') $email = ['state' => 'no_email', 'why' => $prob];
    elseif ($br && !empty($br['dead'])) $email = ['state' => 'dead', 'why' => $br['reason']];
    elseif ($br) $email = ['state' => $br['blocked'] ? 'blocked' : 'bounced', 'why' => $br['reason'], 'can_unblock' => $br['blocked'] && !str_starts_with($br['code'], 'unsubscribed')];
    elseif (!$mx) $email = ['state' => 'none', 'why' => mail_configured() ? 'No email for this meeting yet' : 'Email is not switched on'];
    elseif ($mx['status'] === 'sent' && ($ub = val('SELECT v FROM app_settings WHERE k=?', ['mail_unblocked_' . sha1($addr)])) && $ub > $mx['created_at']) $email = ['state' => 'none', 'why' => 'Unblocked; the meeting email goes again with Send again'];      // v109.83
    elseif ($mx['status'] === 'sent') $email = ['state' => 'sent', 'why' => ''];
    elseif ($mx['status'] === 'failed') $email = ['state' => 'failed', 'why' => (string) ($mx['last_error'] ?: 'Brevo refused it')];
    else $email = ['state' => 'queued', 'why' => 'Waiting to be sent'];
    $n = $note[$uid] ?? null;
    $out[] = ['user_id' => $uid, 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'designation' => $seat[$uid] ?? ($uid === (int) $m['host_id'] ? 'Host' : ''), 'email' => $addr,
      'host' => $uid === (int) $m['host_id'], 'signed_in' => $r['last_seen_at'] !== null, 'in_app' => (bool) $n, 'read' => $n && $n['rd'] !== null, 'push_devices' => $push[$uid] ?? 0,
      'email_state' => $email['state'], 'email_why' => $email['why'], 'can_unblock' => !empty($email['can_unblock']),
      'first_name' => (string) $r['first_name'], 'phone' => (string) ($r['phone'] ?? ''),
      'reached' => ($n && $r['last_seen_at'] !== null) || $email['state'] === 'sent' || ($push[$uid] ?? 0) > 0];
  }
  return $out;
}
route('GET', '/meetings/(\d+)/delivery', function ($id) {
  $u = require_user(); $m = meeting_get((int) $id); meeting_host($u, $m);
  $rows = md_people($m, !empty($_GET['fresh']));
  $c = fn($f) => count(array_filter($rows, $f));
  return ['people' => $rows, 'mail_on' => mail_configured(), 'counts' => ['invited' => count($rows), 'in_app' => $c(fn($r) => $r['in_app']), 'read' => $c(fn($r) => $r['read']), 'never_signed_in' => $c(fn($r) => !$r['signed_in']),
    'push' => $c(fn($r) => $r['push_devices'] > 0), 'email_sent' => $c(fn($r) => $r['email_state'] === 'sent'), 'email_blocked' => $c(fn($r) => in_array($r['email_state'], ['blocked', 'bounced', 'failed'], true)), 'email_dead' => $c(fn($r) => $r['email_state'] === 'dead'),
    'email_missing' => $c(fn($r) => $r['email_state'] === 'no_email'), 'not_reached' => $c(fn($r) => !$r['reached'])]];
});
/** Send the meeting again to those it has not reached: in the app and by push to those without it, and by email to those whose email
 *  did not go (never to a blocked, bounced or mistyped address: that would only be blocked again). */
route('POST', '/meetings/(\d+)/delivery/resend', function ($id) {
  $u = require_user(); $m = meeting_get((int) $id); meeting_host($u, $m);
  if ($m['status'] !== 'scheduled') fail(409, 'The meeting is no longer coming up.', 'transition');
  throttle('mresend:' . (int) $id, 6, 3600); throttle_hit('mresend:' . (int) $id);
  $rows = md_people($m, true); $ts = strtotime($m['starts_at'] . ' UTC');
  $app = array_values(array_map(fn($r) => $r['user_id'], array_filter($rows, fn($r) => !$r['in_app'] && !$r['host'])));
  $mailTo = array_values(array_filter($rows, fn($r) => !$r['host'] && in_array($r['email_state'], ['none', 'failed'], true)));
  $title = 'Meeting: ' . mb_substr($m['title'], 0, 120); $body = fn($tz) => 'You are invited. It is on ' . tz_when($ts, $tz, true, true) . '. Open WDOS for the link and the agenda, and say if you will attend.';
  $n = 0;
  if ($app) { $GLOBALS['wdos_no_twin'] = true; try { $n = notify_many_timed('u.id IN (' . implode(',', array_map('intval', $app)) . ')', [], 'meeting', $title, $body, '#/meetings/' . (int) $id); } finally { $GLOBALS['wdos_no_twin'] = false; } }
  $mailed = 0;
  if (mail_configured()) {
    $link = preg_match('#https://\S+#i', (string) $m['location'], $lm) ? rtrim($lm[0], '.,)') : '';
    foreach ($mailTo as $r) {
      $p = row('SELECT id, email, first_name, lang, tz, country_code FROM users WHERE id=?', [$r['user_id']]); if (!$p) continue; $tz = tz_of($p);
      $html = '<p>' . htmlspecialchars($body($tz)) . '</p><p><b>' . htmlspecialchars($m['title']) . '</b><br>' . htmlspecialchars(tz_when($ts, $tz, true, true)) . '</p>' . (function_exists('meeting_agenda_files_html') ? meeting_agenda_files_html((int) $id, true) : '') . (function_exists('flier_mail_block') ? flier_mail_block($m, $p) : '');
      if (mail_queue($p['email'], $p['first_name'], $title, mail_wrap('Dear ' . $p['first_name'] . ',', $html, $link ? 'Join the meeting' : 'Open in WDOS', $link ? flier_join_url((int) $id, (int) $p['id']) : app_url() . '/#/meetings/' . (int) $id))) $mailed++;
    }
    after_response(fn() => mail_drain(40)); after_response(fn() => push_drain(200));
  }
  log_activity((int) $u['id'], null, 'meeting_resend', $m['title'], 'meeting', (int) $id);
  return ['ok' => true, 'in_app' => $n, 'emailed' => $mailed, 'skipped_email' => count(array_filter($rows, fn($r) => in_array($r['email_state'], ['blocked', 'bounced', 'no_email', 'dead'], true)))];
});
/** HQ takes an address off Brevo's block list (not one that unsubscribed). Her next WODDI email is then delivered. */
route('POST', '/hq/mail/unblock', function () {
  $u = require_hq(); $e = strtolower(trim((string) (body()['email'] ?? ''))); if (!filter_var($e, FILTER_VALIDATE_EMAIL)) fail(422, 'That email address is not valid.', 'email');
  if (!val('SELECT 1 FROM users WHERE LOWER(email)=?', [$e])) fail(404, 'No one in WDOS has that email address.', 'not_found');
  $bad = md_brevo_problems(true); $b = $bad[$e] ?? null;
  if (!empty($b['dead']) || md_dead($e)) fail(409, 'This address does not exist, so unblocking it would only bounce again. Correct her email address instead.', 'dead');
  if (!$b || !$b['blocked']) return ['ok' => true, 'already' => true];
  if (str_starts_with($b['code'], 'unsubscribed')) fail(409, 'She unsubscribed from WODDI emails, so WDOS will not override her choice. She can still get the meeting in the app and by push.', 'unsubscribed');
  [$code] = md_brevo('DELETE', '/smtp/blockedContacts/' . rawurlencode($e));
  if ($code < 200 || $code >= 300) fail(502, 'Brevo did not take the address off its block list (HTTP ' . $code . '). Try again in a few minutes.', 'brevo');
  q('REPLACE INTO app_settings (k,v) VALUES (?,?)', ['mail_unblocked_' . sha1($e), now()]);      // v109.83: so Send again emails her
  md_brevo_problems(true); log_activity((int) $u['id'], null, 'mail_unblock', $e, 'user', 0);
  return ['ok' => true];
});

/** v109.83: HQ unblocks, in one step, every address on this meeting that Brevo blocked after a bounce or by an administrator.
 *  Never one that unsubscribed or reported spam. Brevo blocks an address again by itself if it bounces again. */
route('POST', '/meetings/(\d+)/delivery/unblock-all', function ($id) {
  $u = require_hq(); $m = meeting_get((int) $id); $done = 0; $failed = 0;
  foreach (md_people($m, true) as $r) {
    if (!$r['can_unblock']) continue; $e = $r['email'];
    [$code] = md_brevo('DELETE', '/smtp/blockedContacts/' . rawurlencode($e));
    if ($code >= 200 && $code < 300) { q('REPLACE INTO app_settings (k,v) VALUES (?,?)', ['mail_unblocked_' . sha1($e), now()]); $done++; } else $failed++;
  }
  md_brevo_problems(true); log_activity((int) $u['id'], null, 'mail_unblock_all', $m['title'] . ': ' . $done, 'meeting', (int) $id);
  return ['ok' => true, 'unblocked' => $done, 'failed' => $failed];
});

/** v109.98: HQ corrects the email of someone invited whose address does not exist. The new address starts clean, so
 *  Send again emails her there; she signs in with the new address and her password does not change. */
route('POST', '/meetings/(\d+)/delivery/email', function ($id) {
  $me = require_hq(); $m = meeting_get((int) $id); $uid = (int) (body()['user_id'] ?? 0);
  $u = row("SELECT id, email, role FROM users WHERE id=? AND status<>'deleted'", [$uid]); if (!$u) fail(404, 'That person was not found.', 'not_found');
  if ($u['role'] === 'super_admin' && $me['role'] !== 'super_admin') fail(403, 'Only a super administrator can change this account.', 'forbidden');
  $e = strtolower(trim((string) (body()['email'] ?? '')));
  if (!filter_var($e, FILTER_VALIDATE_EMAIL) || preg_match('/\.(invalid|test|example|local)$/i', $e)) fail(422, 'Enter a valid email address.', 'email');
  if (($p = md_email_problem($e)) !== '') fail(422, $p, 'email');
  if ($e === strtolower((string) $u['email'])) fail(422, 'That is the address that does not exist. Enter the correct one.', 'email');
  if (md_dead($e)) fail(422, 'That address does not exist either.', 'email');
  if (val('SELECT 1 FROM users WHERE LOWER(email)=? AND id<>?', [$e, $uid])) fail(409, 'Another account already uses this email.', 'email_taken');
  q('UPDATE users SET email=? WHERE id=?', [$e, $uid]);
  log_activity((int) $me['id'], $uid, 'contact_corrected', 'email changed (the old address does not exist) · ' . mb_substr($m['title'], 0, 80));
  return ['ok' => true];
});
