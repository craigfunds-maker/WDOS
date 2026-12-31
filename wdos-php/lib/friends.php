<?php
declare(strict_types=1);
/* v109.140: Friends of WODDI. Public application, the applicant's status, the Friend's dashboard and introductions, and HQ's review queue
 * and reports. Rules from the Founder's brief, 31 December 2026:
 *  - one submission, one reference: a repeated tap returns the same reference;
 *  - an existing account applies with its profile; its other roles stay as they are;
 *  - WDOS never merges two people because a phone number, an email or a name matches: it flags the case for HQ;
 *  - the applicant never sees screening notes or reasons; a referrer is never told a decision;
 *  - a Friend's link cannot confer an appointment, Envoy access or another person's dashboard. */

function fr_hq(): array { $u = require_hq(); return $u; }
function fr_app_of(int $id): array { $a = row('SELECT * FROM friend_apps WHERE id=?', [$id]); if (!$a) fail(404, 'That application was not found.', 'not_found'); return $a; }
function fr_my_app(int $id): array { $u = require_user(); $a = fr_app_of($id); if ((int) $a['user_id'] !== (int) $u['id']) fail(404, 'That application was not found.', 'not_found'); return $a; }
function fr_active_role(array $u, string $want = ''): array {
  $roles = fr_roles((int) $u['id']); if (!$roles) fail(403, 'This is for approved Friends of WODDI.', 'not_friend');
  foreach ($roles as $r) if ($want !== '' && (string) $r['id'] === $want) return $r;
  return $roles[0];
}

/* ------------------------------------------------------------------------------------------------ public */
route('GET', '/friends/info', function () {
  $src = ($_GET['src'] ?? '') === 'qr' ? 'qr' : 'public';
  $code = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['r'] ?? ''));
  $by = null;
  if ($code !== '') {
    $l = ref_link_by_code($code);
    if ($l && $l['kind'] === 'friendapp') { throttle('frv:' . client_ip(), 120, 3600); throttle_hit('frv:' . client_ip()); q('INSERT INTO referral_visits (link_id,created_at) VALUES (?,?)', [(int) $l['id'], now()]); $by = ['code' => $code, 'name' => trim($l['o_first'] . ' ' . mb_substr((string) $l['o_last'], 0, 1)) . '.']; }
  } elseif (empty($_GET['peek'])) {
    try { q('INSERT INTO friend_visits (day,source,visits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE visits=visits+1', [gmdate('Y-m-d'), $src]); } catch (PDOException $e) { /* counting never blocks the form */ }
  }
  $countries = array_values(array_map(fn($c) => ['code' => $c['code'], 'name' => $c['name']], world_all()));
  usort($countries, fn($a, $b) => strcmp($a['name'], $b['name']));
  return ['ways' => FR_WAYS, 'kinds' => FR_KINDS, 'org_types' => FR_ORG_TYPES, 'terms_version' => FR_TERMS_VERSION, 'countries' => $countries, 'invited_by' => $by, 'support' => FR_SUPPORT,
    'google' => (bool) cfg('GOOGLE_CLIENT_ID') && (bool) cfg('GOOGLE_CLIENT_SECRET')];
});

route('POST', '/friends/apply', function () {
  $b = body(); $me = current_user();
  $idem = preg_replace('/[^a-f0-9]/', '', strtolower((string) ($b['idem'] ?? '')));
  if (strlen($idem) !== 32) fail(422, 'Please reload the page and try again.', 'idem');
  // a repeated tap (or a retry after the connection dropped) returns the same reference
  if ($prev = row('SELECT * FROM friend_apps WHERE idem_key=?', [$idem])) {
    if ($me && (int) $me['id'] !== (int) $prev['user_id']) fail(409, 'This form was already sent from another account.', 'idem_other');
    if (!$me) {
      // a retry after the signal dropped: she is signed in again only straight after WDOS made her Friends account, never into an older account
      $acct = row('SELECT role, signup_method, created_at FROM users WHERE id=?', [(int) $prev['user_id']]);
      $fresh = $acct && $acct['role'] === 'friend' && $acct['signup_method'] === 'friends' && strtotime($prev['created_at'] . ' UTC') > time() - 1800;
      if (!$fresh) return ['ok' => true, 'repeat' => true, 'signin' => true, 'application' => ['ref' => $prev['ref'], 'status' => $prev['status'], 'status_label' => FR_STATUS[$prev['status']] ?? $prev['status'], 'kind' => $prev['kind'], 'created_at' => fr_iso($prev['created_at']), 'contact_method' => $prev['contact_method'], 'contact_verified' => (bool) $prev['contact_verified_at'], 'receipt' => $prev['receipt_status'], 'support' => FR_SUPPORT]];
      session_start_for((int) $prev['user_id'], 'password');
    }
    return ['ok' => true, 'repeat' => true, 'application' => fr_app_public($prev)];
  }
  throttle('frapply:' . client_ip(), 60, 3600);      // generous: a community event may register many people through one shared hotspot
  $kind = ($b['kind'] ?? '') === 'institution' ? 'institution' : (($b['kind'] ?? '') === 'individual' ? 'individual' : '');
  if ($kind === '') fail(422, 'Choose how you would like to become a Friend of WODDI.', 'kind');
  $name = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($b['full_name'] ?? ''))), 0, 200);
  if (mb_strlen($name) < 3 || !str_contains($name, ' ')) fail(422, 'Enter your full name: your first name and surname.', 'full_name');
  $cc = strtoupper(str_in('country_code', 2)); if (!isset(world_all()[$cc])) fail(422, 'Choose your country of residence.', 'country');
  $lang = in_array($b['lang'] ?? '', ['ar', 'en', 'fr', 'pt', 'sw', 'ha', 'ig', 'yo'], true) ? $b['lang'] : 'en';
  $method = in_array($b['contact_method'] ?? '', ['email', 'phone', 'whatsapp'], true) ? $b['contact_method'] : '';
  if ($method === '') fail(422, 'Choose how Headquarters should contact you.', 'contact_method');
  $email = strtolower(str_in('email', 190)); $phone = preg_replace('/[^\d+]/', '', str_in('phone', 40));
  if ($method === 'email' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'Enter a valid email address.', 'email');
  if ($method !== 'email' && strlen(ltrim($phone, '+')) < 8) fail(422, 'Enter your phone number with the country code, for example +2348012345678.', 'phone');
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'Enter a valid email address, or leave it empty.', 'email');
  $ways = array_values(array_intersect(array_keys(FR_WAYS), array_map('strval', (array) ($b['interests'] ?? []))));
  if (!$ways) fail(422, 'Choose at least one way you would like to help.', 'interests');
  $areas = mb_substr(trim((string) ($b['areas'] ?? '')), 0, 1000); $about = mb_substr(trim((string) ($b['about'] ?? '')), 0, 2000);
  if (($b['terms_version'] ?? '') !== FR_TERMS_VERSION || empty($b['terms'])) fail(422, 'Read the participation terms and privacy notice, then tick the box to accept them.', 'terms');
  $org = null;
  if ($kind === 'institution') {
    $o = (array) ($b['org'] ?? []); $on = mb_substr(trim((string) ($o['name'] ?? '')), 0, 250);
    if (mb_strlen($on) < 2) fail(422, 'Enter the organisation\'s name.', 'org_name');
    $ot = isset(FR_ORG_TYPES[$o['type'] ?? '']) ? $o['type'] : ''; if ($ot === '') fail(422, 'Choose the type of organisation.', 'org_type');
    $occ = strtoupper(mb_substr((string) ($o['country_code'] ?? ''), 0, 2)); if (!isset(world_all()[$occ])) fail(422, 'Choose the country where the organisation is based.', 'org_country');
    $purpose = mb_substr(trim((string) ($o['purpose'] ?? '')), 0, 2000); if (mb_strlen($purpose) < 10) fail(422, 'Tell us in a sentence or two what the organisation does.', 'org_purpose');
    $oe = strtolower(mb_substr(trim((string) ($o['email'] ?? '')), 0, 190)); $op = mb_substr(trim((string) ($o['phone'] ?? '')), 0, 60);
    if (!filter_var($oe, FILTER_VALIDATE_EMAIL) && strlen(preg_replace('/\D/', '', $op)) < 8) fail(422, 'Enter the organisation\'s official email or telephone.', 'org_contact');
    $role = mb_substr(trim((string) ($o['contact_role'] ?? '')), 0, 160); if (mb_strlen($role) < 2) fail(422, 'Enter your role in the organisation.', 'contact_role');
    if (empty($b['authority'])) fail(422, 'Confirm that you are authorised to act for the organisation.', 'authority');
    $org = ['name' => $on, 'type' => $ot, 'cc' => $occ, 'purpose' => $purpose, 'areas' => mb_substr(trim((string) ($o['areas'] ?? '')), 0, 1000), 'email' => filter_var($oe, FILTER_VALIDATE_EMAIL) ? $oe : '',
      'phone' => $op, 'website' => mb_substr(trim((string) ($o['website'] ?? '')), 0, 300), 'role' => $role];
  }
  // the account: an existing one applies with its own profile; a new person makes one here (no one-time code: the WDOS rule)
  $newAccount = false;
  if ($me) { $uid = (int) $me['id']; }
  else {
    $pw = (string) ($b['password'] ?? ''); if (strlen($pw) < 8) fail(422, 'Choose a password of at least 8 characters. You use it to sign in and follow your application.', 'password');
    $login = $email !== '' ? $email : phone_login_name($phone);
    if (val('SELECT 1 FROM users WHERE email=?', [$login])) fail(409, 'You already have a WDOS account. Sign in and your answers will be waiting for you.', 'account_exists');
    [$first, $last] = array_pad(explode(' ', $name, 2), 2, '');
    $uid = ins("INSERT INTO users (email,password_hash,first_name,last_name,phone,role,status,signup_method,country_code,lang,participant_class,designation,source,created_at) VALUES (?,?,?,?,?,'friend','active','friends',?,?,'friend','Friend of WODDI applicant','friends',?)",
      [$login, password_hash($pw, PASSWORD_DEFAULT), mb_substr($first, 0, 80), mb_substr($last, 0, 80), $phone, $cc, $lang, now()]);
    $newAccount = true;
    if (function_exists('consent_signup')) try { consent_signup($uid); } catch (Throwable $e) { /* the consent record is best effort here; the Friends terms are recorded below */ }
  }
  // check for an existing application before making another
  $openSame = row("SELECT a.* FROM friend_apps a WHERE a.user_id=? AND a.kind=? AND a.status IN ('submitted','review','clarify','approved','paused') ORDER BY a.id DESC LIMIT 1", [$uid, $kind]);
  if ($openSame && ($kind === 'individual' || ($org && $openSame['org_id'] && fr_name_key((string) val('SELECT name FROM friend_orgs WHERE id=?', [(int) $openSame['org_id']])) === fr_name_key($org['name'])))) {
    return ['ok' => true, 'existing' => true, 'application' => fr_app_public($openSame)];
  }
  // possible duplicates are flagged for HQ, never merged
  $flags = [];
  if ($phone !== '' && ($other = val("SELECT id FROM users WHERE id<>? AND REPLACE(REPLACE(phone,'+',''),' ','')=? LIMIT 1", [$uid, ltrim($phone, '+')]))) $flags[] = 'same phone as another WDOS account (#' . $other . ')';
  if ($email !== '' && ($other = val('SELECT id FROM users WHERE id<>? AND email=? LIMIT 1', [$uid, $email]))) $flags[] = 'same email as another WDOS account (#' . $other . ')';
  if ($o2 = val("SELECT a.id FROM friend_apps a WHERE a.user_id<>? AND a.full_name=? AND a.country_code=? LIMIT 1", [$uid, $name, $cc])) $flags[] = 'same name and country as application #' . $o2;
  $orgId = null;
  if ($org) {
    $key = fr_name_key($org['name']);
    $ex = row('SELECT * FROM friend_orgs WHERE name_key=? AND country_code=? ORDER BY id LIMIT 1', [$key, $org['cc']]);
    if ($ex) { $orgId = (int) $ex['id']; $flags[] = 'the organisation is already in WDOS: verify this person\'s authority before granting access'; }
    else $orgId = ins('INSERT INTO friend_orgs (name,name_key,org_type,country_code,purpose,areas,official_email,official_phone,website,contact_name,contact_role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$org['name'], $key, $org['type'], $org['cc'], $org['purpose'], $org['areas'], $org['email'], $org['phone'], $org['website'], $name, $org['role'], 'pending', now(), now()]);
  }
  // where she came from: a Friend's personal link, or the public link
  $src = 'public'; $srcLink = null;
  $code = preg_replace('/[^A-Za-z0-9]/', '', (string) ($b['ref_code'] ?? ''));
  if ($code !== '' && ($l = ref_link_by_code($code)) && $l['kind'] === 'friendapp' && (int) $l['owner_id'] !== $uid) { $src = 'friend'; $srcLink = (int) $l['id']; }
  elseif ($me) $src = 'account';
  $owner = fr_desk_owner('applications');
  try {
    $id = ins('INSERT INTO friend_apps (ref,idem_key,kind,user_id,org_id,status,full_name,country_code,lang,contact_method,email,phone,interests,areas,about,authority_confirmed,terms_version,terms_at,consent_updates,consent_publicity,source_kind,source_link_id,dup_flag,owner_id,due_on,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      ['t-' . substr($idem, 0, 14), $idem, $kind, $uid, $orgId, 'submitted', $name, $cc, $lang, $method, $email, $phone, implode(',', $ways), $areas, $about, $org ? 1 : 0, FR_TERMS_VERSION, now(), !empty($b['consent_updates']) ? 1 : 0, !empty($b['consent_publicity']) ? 1 : 0,
        $src, $srcLink, mb_substr(implode('; ', $flags), 0, 200), $owner, gmdate('Y-m-d', time() + 5 * 86400), now(), now()]);
  } catch (PDOException $e) {      // two taps at the same moment: the second finds the first
    if ($prev = row('SELECT * FROM friend_apps WHERE idem_key=?', [$idem])) return ['ok' => true, 'repeat' => true, 'application' => fr_app_public($prev)];
    throw $e;
  }
  $ref = fr_ref('FA', $id); q('UPDATE friend_apps SET ref=? WHERE id=?', [$ref, $id]); throttle_hit('frapply:' . client_ip());      // only a real submission counts
  if ($org) q('UPDATE friend_apps SET authority_confirmed=1 WHERE id=?', [$id]);
  fr_event($id, $uid, 'submitted', 'Application received: ' . FR_KINDS[$kind] . ($org ? ' for ' . $org['name'] : '') . '.', false);
  if ($flags) fr_event($id, null, 'note', 'Possible duplicate, for HQ to check (WDOS does not merge): ' . implode('; ', $flags) . '.');
  $a = fr_app_of($id);
  fr_send_receipt($a); fr_send_verify($a);
  if ($newAccount) session_start_for($uid, 'password');
  log_activity($uid, $uid, 'friend_applied', $ref);
  if (function_exists('after_response')) after_response(fn() => mail_drain(4));      // the receipt and the confirmation link go out now, after the answer
  $title = 'Friends of WODDI: new ' . strtolower(FR_KINDS[$kind]) . ' application ' . $ref;
  $what = $name . ' · ' . country_name($cc) . ($org ? ' · ' . $org['name'] : '') . ($flags ? ' · check for a duplicate' : '');
  if ($owner) notify($owner, 'account', $title, $what, '#/hq/friends/a/' . $id); else notify_hq('account', $title, $what, '#/hq/friends/a/' . $id);
  return ['ok' => true, 'application' => fr_app_public(fr_app_of($id)), 'new_account' => $newAccount];
});

route('GET', '/friends/verify/([a-f0-9]{40})', function ($tok) {
  $a = row('SELECT * FROM friend_apps WHERE verify_token=?', [$tok]);
  if (!$a) fail(404, 'This confirmation link is not valid any more. Sign in to WDOS to see your application.', 'bad_token');
  q('UPDATE friend_apps SET contact_verified_at=COALESCE(contact_verified_at,?), verify_token=NULL WHERE id=?', [now(), (int) $a['id']]);
  fr_event((int) $a['id'], (int) $a['user_id'], 'verified', 'Email address confirmed.', false);
  return ['ok' => true, 'ref' => $a['ref']];
});

/* -------------------------------------------------------------------------------------------- applicant */
route('GET', '/friends/mine', function () {
  $u = require_user();
  $apps = array_map('fr_app_public', rows('SELECT * FROM friend_apps WHERE user_id=? ORDER BY id DESC', [(int) $u['id']]));
  return ['applications' => $apps, 'roles' => array_map(fn($r) => ['id' => (int) $r['id'], 'code' => $r['friend_code'], 'kind' => $r['kind'], 'status' => $r['status'], 'org' => $r['org_name']], fr_roles((int) $u['id'])),
    'profile' => ['name' => trim($u['first_name'] . ' ' . $u['last_name']), 'email' => str_ends_with((string) $u['email'], '@phone.wdos.invalid') ? '' : $u['email'], 'phone' => $u['phone'], 'country_code' => $u['country_code'], 'lang' => $u['lang']]];
});
route('POST', '/friends/apps/(\d+)/reply', function ($id) {
  $a = fr_my_app((int) $id); $u = current_user();
  if ($a['status'] !== 'clarify') fail(409, 'Headquarters has not asked you for anything on this application.', 'not_clarify');
  $text = mb_substr(trim((string) (body()['text'] ?? '')), 0, 3000); $fid = (int) (body()['file_id'] ?? 0);
  if (mb_strlen($text) < 2 && !$fid) fail(422, 'Write your answer, or attach the document Headquarters asked for.', 'text');
  if ($fid && !val('SELECT 1 FROM doc_files WHERE id=? AND uploaded_by=?', [$fid, (int) $u['id']])) fail(422, 'That file was not found. Attach it again.', 'file');
  if ($fid) q('UPDATE friend_apps SET evidence_file_id=? WHERE id=?', [$fid, (int) $id]);
  fr_event((int) $id, (int) $u['id'], 'reply', $text . ($fid ? ' (document attached)' : ''), false);
  q("UPDATE friend_apps SET status='review' WHERE id=?", [(int) $id]);
  if ($a['owner_id']) notify((int) $a['owner_id'], 'account', 'Friends of WODDI: ' . $a['ref'] . ' answered your question', mb_substr($text, 0, 160), '#/hq/friends/a/' . (int) $id);
  return ['ok' => true, 'application' => fr_app_public(fr_app_of((int) $id))];
});
route('POST', '/friends/apps/(\d+)/withdraw', function ($id) {
  $a = fr_my_app((int) $id);
  if (!in_array($a['status'], FR_OPEN, true)) fail(409, 'This application can no longer be withdrawn here. To stop taking part, use Pause or Withdraw on your Friends dashboard.', 'closed');
  q("UPDATE friend_apps SET status='withdrawn', decided_at=? WHERE id=?", [now(), (int) $id]);
  fr_event((int) $id, (int) $a['user_id'], 'withdrawn', 'You withdrew this application. You can apply again at any time.', false);
  return ['ok' => true, 'application' => fr_app_public(fr_app_of((int) $id))];
});
route('POST', '/friends/apps/(\d+)/verify-again', function ($id) {
  $a = fr_my_app((int) $id); throttle('frverify:' . (int) $id, 3, 3600); throttle_hit('frverify:' . (int) $id); fr_send_verify($a); if (function_exists('after_response')) after_response(fn() => mail_drain(2)); return ['ok' => true];
});

/* -------------------------------------------------------------------------------------- Friend dashboard */
route('GET', '/friends/dash', function () {
  $u = require_user(); $f = fr_active_role($u, (string) ($_GET['role'] ?? ''));
  if (!$f['activated_at']) q('UPDATE friends SET activated_at=? WHERE id=?', [now(), (int) $f['id']]);
  $links = $f['status'] === 'active' ? fr_links($f) : [];
  $intros = rows('SELECT id, ref, opportunity, status, friend_update, outcome, created_at, dup_of FROM friend_intros WHERE friend_id=? ORDER BY id DESC LIMIT 100', [(int) $f['id']]);
  $ids = array_values(array_filter(array_map(fn($l) => $l['link_id'], $links)));
  $joined = $ids ? (int) val('SELECT COUNT(*) FROM referrals r JOIN users x ON x.id=r.user_id WHERE r.link_id IN (' . implode(',', $ids) . ") AND x.status='active'") : 0;
  $friendsInvited = isset($links['friend']) ? (int) val("SELECT COUNT(*) FROM friend_apps WHERE source_link_id=? AND status='approved'", [$links['friend']['link_id']]) : 0;
  $org = $f['org_id'] ? row('SELECT * FROM friend_orgs WHERE id=?', [(int) $f['org_id']]) : null;
  $orgTotals = null;
  if ($org) {      // an institution sees aggregate outcomes only, never the people
    $members = rows("SELECT f.id FROM friends f WHERE f.org_id=? AND f.status IN ('active','paused')", [(int) $org['id']]); $fids = array_map(fn($r) => (int) $r['id'], $members) ?: [0];
    $orgTotals = ['introductions' => (int) val('SELECT COUNT(*) FROM friend_intros WHERE dup_of IS NULL AND friend_id IN (' . implode(',', $fids) . ')'), 'completed' => (int) val("SELECT COUNT(*) FROM friend_intros WHERE dup_of IS NULL AND status='done' AND friend_id IN (" . implode(',', $fids) . ')')];
  }
  $res = []; try { $res = rows('SELECT id, kind, title, body, url, file_id FROM friend_resources WHERE active=1 ORDER BY kind, sort, id'); } catch (PDOException $e) { $res = []; }
  return ['friend' => ['id' => (int) $f['id'], 'code' => $f['friend_code'], 'kind' => $f['kind'], 'status' => $f['status'], 'since' => fr_iso($f['approved_at'])],
    'roles' => array_map(fn($r) => ['id' => (int) $r['id'], 'code' => $r['friend_code'], 'kind' => $r['kind'], 'org' => $r['org_name']], fr_roles((int) $u['id'])),
    'org' => $org ? ['name' => $org['name'], 'type' => FR_ORG_TYPES[$org['org_type']] ?? $org['org_type'], 'country' => country_name($org['country_code']), 'status' => $org['status']] : null, 'org_totals' => $orgTotals,
    'links' => $links, 'ways' => FR_WAYS,
    'totals' => ['introductions' => count(array_filter($intros, fn($i) => !$i['dup_of'])), 'completed' => count(array_filter($intros, fn($i) => $i['status'] === 'done' && !$i['dup_of'])), 'joined_through_links' => $joined, 'friends_invited' => $friendsInvited,
      'visits' => array_sum(array_map(fn($l) => $l['visits'], $links))],
    'introductions' => array_map(fn($i) => ['ref' => $i['ref'], 'opportunity' => $i['opportunity'], 'status' => $i['status'], 'update' => $i['friend_update'], 'at' => fr_iso($i['created_at']), 'repeat' => (bool) $i['dup_of']], $intros),
    'resources' => $res, 'support' => FR_SUPPORT];
});
route('GET', '/friends/openings', function () {
  $u = require_user(); fr_active_role($u);
  $net = ($_GET['network'] ?? '') === 'WNNN' ? 'WNNN' : 'WGMN'; $cc = strtoupper(substr((string) ($_GET['country'] ?? ''), 0, 2));
  $c = rows("SELECT country_code code, name FROM org_units WHERE level='country' ORDER BY name");
  return ['countries' => $c, 'openings' => $cc ? fr_openings($net, $cc) : []];
});
route('POST', '/friends/intros', function () {
  $u = require_user(); $b = body(); $f = fr_active_role($u, (string) ($b['role'] ?? ''));
  if ($f['status'] !== 'active') fail(409, 'Your participation is paused. Resume it to make an introduction.', 'paused');
  throttle('frintro:' . (int) $f['id'], 40, 86400);
  $opp = (string) ($b['opportunity'] ?? ''); if (!isset(FR_WAYS[$opp])) fail(422, 'Choose what you would like to share.', 'opportunity');
  $net = in_array($b['network'] ?? '', ['WGMN', 'WNNN'], true) ? $b['network'] : '';
  $cc = strtoupper(mb_substr((string) ($b['country_code'] ?? ''), 0, 2)); if ($cc !== '' && !isset(world_all()[$cc])) $cc = '';
  $place = mb_substr(trim((string) ($b['place'] ?? '')), 0, 200);
  $consent = !empty($b['consent']); $cn = mb_substr(trim((string) ($b['contact_name'] ?? '')), 0, 160); $ce = strtolower(mb_substr(trim((string) ($b['contact_email'] ?? '')), 0, 190)); $cp = mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($b['contact_phone'] ?? '')), 0, 40);
  if (!$consent) { $cn = ''; $ce = ''; $cp = ''; }      // without her agreement, no contact details are kept
  if ($ce !== '' && !filter_var($ce, FILTER_VALIDATE_EMAIL)) fail(422, 'That email address does not look right.', 'contact_email');
  $d = [];
  switch ($opp) {
    case 'woman': if ($net === '') fail(422, 'Choose WGMN (women aged 30 and above) or WNNN (young women aged 18 to 29). She still chooses for herself when she registers.', 'network'); if (!$consent || ($ce === '' && strlen(preg_replace('/\D/', '', $cp)) < 8)) fail(422, 'Tick that she has agreed to be contacted, and give her email or phone number. Or send her your link instead.', 'contact'); break;
    case 'leader': $pos = (string) ($b['position'] ?? ''); if ($net === '' || $cc === '' || !val('SELECT 1 FROM positions WHERE code=?', [$pos])) fail(422, 'Choose the network, country and opening.', 'opening'); $d['position'] = $pos; $d['area'] = $place; break;
    case 'friend': break;
    case 'institution':
      $d['org_name'] = mb_substr(trim((string) ($b['org_name'] ?? '')), 0, 250); if (mb_strlen($d['org_name']) < 2) fail(422, 'Enter the institution\'s name.', 'org_name');
      $d['link_kind'] = in_array($b['link_kind'] ?? '', ['friend', 'affiliation', 'project'], true) ? $b['link_kind'] : ''; if ($d['link_kind'] === '') fail(422, 'Choose what kind of connection this is.', 'link_kind'); break;
    case 'expertise':
      foreach (['subject' => 300, 'audience' => 300, 'availability' => 300] as $k => $max) { $d[$k] = mb_substr(trim((string) ($b[$k] ?? '')), 0, $max); }
      if (mb_strlen($d['subject']) < 3) fail(422, 'Describe the subject you can help with.', 'subject');
      $d['type'] = in_array($b['type'] ?? '', ['mentoring', 'teaching', 'media', 'technical', 'other'], true) ? $b['type'] : 'other'; break;
    case 'need':
      $d['need_type'] = mb_substr(trim((string) ($b['need_type'] ?? '')), 0, 120); $d['description'] = mb_substr(trim((string) ($b['description'] ?? '')), 0, 1500);
      if ($place === '' || $cc === '') fail(422, 'Enter the country and the place.', 'place'); if (mb_strlen($d['description']) < 10) fail(422, 'Describe the need in a sentence or two, without names, family records or photographs.', 'description');
      $cn = ''; $ce = ''; $cp = '';      // a local need never carries a person's details
      break;
  }
  $d['note'] = mb_substr(trim((string) ($b['note'] ?? '')), 0, 1000);
  $desk = $opp === 'woman' ? 'woman_' . $net : $opp;
  $dk = $ce !== '' || $cp !== '' ? sha1($opp . '|' . ($ce !== '' ? $ce : preg_replace('/\D/', '', $cp))) : ($opp === 'institution' ? sha1('institution|' . fr_name_key($d['org_name']) . '|' . $cc) : '');
  $dup = $dk !== '' ? val("SELECT id FROM friend_intros WHERE dedupe_key=? AND dup_of IS NULL ORDER BY id LIMIT 1", [$dk]) : null;
  $owner = fr_desk_owner($desk);
  $id = ins('INSERT INTO friend_intros (ref,friend_id,opportunity,desk,network,country_code,place,details,contact_consent,contact_name,contact_email,contact_phone,dedupe_key,dup_of,status,owner_id,due_on,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    ['t-' . bin2hex(random_bytes(7)), (int) $f['id'], $opp, $desk, $net, $cc ?: null, $place, json_encode($d, JSON_UNESCAPED_UNICODE), $consent ? 1 : 0, $cn, $ce, $cp, $dk, $dup ? (int) $dup : null, $dup ? 'closed' : 'new', $owner, gmdate('Y-m-d', time() + 7 * 86400), now(), now()]);
  $ref = fr_ref('FI', $id); q('UPDATE friend_intros SET ref=? WHERE id=?', [$ref, $id]); throttle_hit('frintro:' . (int) $f['id']);
  fr_ievent($id, (int) $u['id'], 'created', 'Introduction from Friend ' . $f['friend_code'] . ': ' . FR_WAYS[$opp] . ($dup ? ' (already introduced as ' . (string) val('SELECT ref FROM friend_intros WHERE id=?', [(int) $dup]) . '; kept in the history, counted once)' : ''));
  if ($dup) { fr_ievent((int) $dup, (int) $u['id'], 'repeat', 'Introduced again by Friend ' . $f['friend_code'] . ' (' . $ref . ').'); q("UPDATE friend_intros SET friend_update=? WHERE id=?", ['Headquarters already has this introduction and is following it up.', $id]); }
  elseif ($owner) notify($owner, 'account', 'Friends of WODDI: ' . FR_WAYS[$opp] . ' (' . $ref . ')', 'From Friend ' . $f['friend_code'] . ($cc ? ' · ' . country_name($cc) : '') . ($place ? ' · ' . $place : ''), '#/hq/friends/i/' . $id);
  return ['ok' => true, 'ref' => $ref, 'repeat' => (bool) $dup, 'desk' => FR_DESK_NAMES[$desk] ?? $desk];
});
route('POST', '/friends/me/(pause|resume|withdraw)', function ($act) {
  $u = require_user(); $f = fr_active_role($u, (string) (body()['role'] ?? ''));
  $to = ['pause' => 'paused', 'resume' => 'active', 'withdraw' => 'withdrawn'][$act];
  if ($f['status'] === 'withdrawn') fail(409, 'You have withdrawn. To take part again, apply again with the Friends link.', 'withdrawn');
  q('UPDATE friends SET status=?, ended_at=? WHERE id=?', [$to, $to === 'withdrawn' ? now() : null, (int) $f['id']]);
  fr_links_active((int) $f['id'], $to === 'active');
  fr_event((int) $f['app_id'], (int) $u['id'], $to === 'active' ? 'resumed' : $to, ['paused' => 'You paused your participation. Your links are switched off until you resume.', 'active' => 'You resumed your participation.', 'withdrawn' => 'You withdrew from Friends of WODDI. Thank you for your support. You can apply again at any time.'][$to], false);
  if ($to !== 'active') q("UPDATE friend_apps SET status=? WHERE id=?", [$to, (int) $f['app_id']]); else q("UPDATE friend_apps SET status='approved' WHERE id=?", [(int) $f['app_id']]);
  log_activity((int) $u['id'], (int) $u['id'], 'friend_' . $act, $f['friend_code']);
  return ['ok' => true];
});

/* --------------------------------------------------------------------------------------------------- HQ */
function fr_hq_app(array $a): array {
  $org = $a['org_id'] ? row('SELECT * FROM friend_orgs WHERE id=?', [(int) $a['org_id']]) : null;
  $u = row('SELECT id, first_name, last_name, email, phone, role, network, member_no, created_at FROM users WHERE id=?', [(int) $a['user_id']]);
  $friend = row("SELECT * FROM friends WHERE app_id=? ORDER BY id DESC LIMIT 1", [(int) $a['id']]);
  $src = $a['source_link_id'] ? row('SELECT l.code, u.first_name, u.last_name FROM referral_links l JOIN users u ON u.id=l.owner_id WHERE l.id=?', [(int) $a['source_link_id']]) : null;
  return $a + ['ways' => array_values(array_filter(explode(',', (string) $a['interests']))), 'country' => country_name($a['country_code']), 'org' => $org ? $org + ['country' => country_name($org['country_code'])] : null,
    'account' => $u ? ['id' => (int) $u['id'], 'name' => trim($u['first_name'] . ' ' . $u['last_name']), 'role' => $u['role'], 'network' => $u['network'], 'member_no' => $u['member_no'], 'since' => $u['created_at'], 'login' => str_ends_with((string) $u['email'], '@phone.wdos.invalid') ? 'phone' : 'email'] : null,
    'friend' => $friend ? ['code' => $friend['friend_code'], 'status' => $friend['status']] : null, 'source' => $src ? 'Friend ' . trim($src['first_name'] . ' ' . $src['last_name']) : $a['source_kind'],
    'owner_name' => $a['owner_id'] ? trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $a['owner_id']])) : '',
    'overdue' => $a['due_on'] && $a['due_on'] < gmdate('Y-m-d') && in_array($a['status'], FR_OPEN, true)];
}
route('GET', '/hq/friends', function () {
  fr_hq();
  $type = ($_GET['type'] ?? 'apps') === 'intros' ? 'intros' : 'apps'; $where = ['1=1']; $args = [];
  $st = (string) ($_GET['status'] ?? 'open'); $cc = strtoupper(substr((string) ($_GET['country'] ?? ''), 0, 2)); $ow = (string) ($_GET['owner'] ?? ''); $q = trim((string) ($_GET['q'] ?? ''));
  $today = gmdate('Y-m-d');
  if ($type === 'apps') {
    if ($st === 'open') $where[] = "a.status IN ('submitted','review','clarify')"; elseif (isset(FR_STATUS[$st])) { $where[] = 'a.status=?'; $args[] = $st; }
    if ($cc) { $where[] = 'a.country_code=?'; $args[] = $cc; }
    if ($ow === 'none') $where[] = 'a.owner_id IS NULL'; elseif ($ow === 'me') { $where[] = 'a.owner_id=?'; $args[] = (int) current_user()['id']; }
    if (!empty($_GET['overdue'])) { $where[] = "a.status IN ('submitted','review','clarify') AND (a.owner_id IS NULL OR a.due_on<?)"; $args[] = $today; }
    if ($q !== '') { $where[] = '(a.ref LIKE ? OR a.full_name LIKE ? OR a.email LIKE ? OR o.name LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%", "%$q%"); }
    $rows = rows('SELECT a.id, a.ref, a.kind, a.status, a.full_name, a.country_code, a.source_kind, a.created_at, a.owner_id, a.next_action, a.due_on, a.dup_flag, a.contact_verified_at, a.receipt_status, o.name org_name, CONCAT(w.first_name," ",w.last_name) owner_name
      FROM friend_apps a LEFT JOIN friend_orgs o ON o.id=a.org_id LEFT JOIN users w ON w.id=a.owner_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id DESC LIMIT 300', $args);
    $rows = array_map(fn($r) => $r + ['country' => country_name($r['country_code']), 'overdue' => in_array($r['status'], FR_OPEN, true) && (!$r['owner_id'] || ($r['due_on'] && $r['due_on'] < $today))], $rows);
  } else {
    if ($st === 'open') $where[] = "i.status IN ('new','in_progress') AND i.dup_of IS NULL"; elseif (in_array($st, ['new', 'in_progress', 'done', 'closed'], true)) { $where[] = 'i.status=?'; $args[] = $st; }
    if ($cc) { $where[] = 'i.country_code=?'; $args[] = $cc; }
    if ($ow === 'none') $where[] = 'i.owner_id IS NULL'; elseif ($ow === 'me') { $where[] = 'i.owner_id=?'; $args[] = (int) current_user()['id']; }
    if (!empty($_GET['desk']) && isset(FR_DESKS_DEFAULT[$_GET['desk']])) { $where[] = 'i.desk=?'; $args[] = $_GET['desk']; }
    if (!empty($_GET['overdue'])) { $where[] = "i.status IN ('new','in_progress') AND i.dup_of IS NULL AND (i.owner_id IS NULL OR i.due_on<?)"; $args[] = $today; }
    if ($q !== '') { $where[] = '(i.ref LIKE ? OR i.place LIKE ? OR f.friend_code LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
    $rows = rows('SELECT i.id, i.ref, i.opportunity, i.desk, i.network, i.country_code, i.place, i.status, i.outcome, i.dup_of, i.created_at, i.owner_id, i.next_action, i.due_on, f.friend_code, CONCAT(w.first_name," ",w.last_name) owner_name
      FROM friend_intros i JOIN friends f ON f.id=i.friend_id LEFT JOIN users w ON w.id=i.owner_id WHERE ' . implode(' AND ', $where) . ' ORDER BY i.id DESC LIMIT 300', $args);
    $rows = array_map(fn($r) => $r + ['country' => country_name($r['country_code']), 'desk_name' => FR_DESK_NAMES[$r['desk']] ?? $r['desk'], 'overdue' => in_array($r['status'], ['new', 'in_progress'], true) && !$r['dup_of'] && (!$r['owner_id'] || ($r['due_on'] && $r['due_on'] < $today))], $rows);
  }
  $counts = ['apps_open' => (int) val("SELECT COUNT(*) FROM friend_apps WHERE status IN ('submitted','review','clarify')"), 'apps_overdue' => (int) val("SELECT COUNT(*) FROM friend_apps WHERE status IN ('submitted','review','clarify') AND (owner_id IS NULL OR due_on<?)", [$today]),
    'intros_open' => (int) val("SELECT COUNT(*) FROM friend_intros WHERE status IN ('new','in_progress') AND dup_of IS NULL"), 'intros_overdue' => (int) val("SELECT COUNT(*) FROM friend_intros WHERE status IN ('new','in_progress') AND dup_of IS NULL AND (owner_id IS NULL OR due_on<?)", [$today]),
    'friends' => (int) val("SELECT COUNT(*) FROM friends WHERE status='active'")];
  $staff = rows("SELECT id, CONCAT(first_name,' ',last_name) name, designation FROM users WHERE role IN ('super_admin','hq_admin') AND status='active' AND archived_at IS NULL ORDER BY first_name");
  return ['type' => $type, 'rows' => $rows, 'counts' => $counts, 'staff' => $staff, 'status' => FR_STATUS, 'ways' => FR_WAYS, 'desks' => FR_DESK_NAMES,
    'public_url' => app_origin() . '/friends', 'qr_url' => app_origin() . '/friends/?src=qr'];
});
route('GET', '/hq/friends/a/(\d+)', function ($id) {
  fr_hq(); $a = fr_app_of((int) $id);
  if (!$a['first_staff_at']) { /* opening is not an action: response time counts from the first real step */ }
  $ev = rows('SELECT e.*, CONCAT(u.first_name," ",u.last_name) who FROM friend_app_events e LEFT JOIN users u ON u.id=e.actor_id WHERE e.app_id=? ORDER BY e.id', [(int) $id]);
  $others = rows('SELECT id, ref, kind, status, created_at FROM friend_apps WHERE user_id=? AND id<>? ORDER BY id DESC', [(int) $a['user_id'], (int) $id]);
  return ['application' => fr_hq_app($a), 'events' => $ev, 'other_applications' => $others, 'status' => FR_STATUS, 'ways' => FR_WAYS, 'org_types' => FR_ORG_TYPES,
    'staff' => rows("SELECT id, CONCAT(first_name,' ',last_name) name, designation FROM users WHERE role IN ('super_admin','hq_admin') AND status='active' AND archived_at IS NULL ORDER BY first_name"),
    'evidence_url' => $a['evidence_file_id'] ? '/api/files/' . (int) $a['evidence_file_id'] : null];
});
route('POST', '/hq/friends/a/(\d+)', function ($id) {
  $u = fr_hq(); $a = fr_app_of((int) $id); $b = body(); $act = (string) ($b['action'] ?? ''); $text = mb_substr(trim((string) ($b['text'] ?? '')), 0, 3000);
  $who = (int) $u['id']; $mark = fn() => q('UPDATE friend_apps SET first_staff_at=COALESCE(first_staff_at,?) WHERE id=?', [now(), (int) $id]);
  switch ($act) {
    case 'assign':
      $o = (int) ($b['owner_id'] ?? 0); if ($o && !val("SELECT 1 FROM users WHERE id=? AND role IN ('super_admin','hq_admin') AND status='active'", [$o])) fail(422, 'Choose a member of HQ staff.', 'owner');
      $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['due_on'] ?? '')) ? $b['due_on'] : $a['due_on'];
      q('UPDATE friend_apps SET owner_id=?, next_action=?, due_on=? WHERE id=?', [$o ?: null, mb_substr(trim((string) ($b['next_action'] ?? $a['next_action'])), 0, 300), $due, (int) $id]);
      fr_event((int) $id, $who, 'assigned', 'Owner: ' . ($o ? (string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [$o]) : 'nobody') . '. Next action: ' . mb_substr(trim((string) ($b['next_action'] ?? '')), 0, 300) . ($due ? '. Due ' . $due : '') . '.');
      if ($o && $o !== $who) notify($o, 'account', 'Friends of WODDI: ' . $a['ref'] . ' is yours', $a['full_name'] . ' · ' . mb_substr(trim((string) ($b['next_action'] ?? '')), 0, 120), '#/hq/friends/a/' . (int) $id);
      if ($a['status'] === 'submitted') q("UPDATE friend_apps SET status='review' WHERE id=?", [(int) $id]);
      $mark(); break;
    case 'note': if (mb_strlen($text) < 2) fail(422, 'Write the note.', 'text'); fr_event((int) $id, $who, 'note', $text); $mark(); break;
    case 'verify_contact': q('UPDATE friend_apps SET contact_verified_at=COALESCE(contact_verified_at,?) WHERE id=?', [now(), (int) $id]); fr_event((int) $id, $who, 'verified', 'Contact confirmed by Headquarters' . ($text !== '' ? ': ' . $text : '') . '.'); $mark(); break;
    case 'clarify':
      if (!in_array($a['status'], FR_OPEN, true)) fail(409, 'Only an open application can be asked for more information.', 'closed');
      if (mb_strlen($text) < 5) fail(422, 'Write exactly what the applicant should send.', 'text');
      q("UPDATE friend_apps SET status='clarify' WHERE id=?", [(int) $id]); fr_event((int) $id, $who, 'clarify', $text, false);
      notify((int) $a['user_id'], 'account', 'Friends of WODDI: Headquarters needs more information (' . $a['ref'] . ')', mb_substr($text, 0, 200), '#/friends');
      $to = $a['email'] ?: (string) val('SELECT email FROM users WHERE id=?', [(int) $a['user_id']]);
      if ($to && !str_ends_with($to, '@phone.wdos.invalid')) mail_queue($to, $a['full_name'], 'Friends of WODDI: more information needed for ' . $a['ref'], mail_wrap('More information needed', '<p>Headquarters is reviewing your application <b>' . htmlspecialchars($a['ref']) . '</b> and asks:</p><p style="background:#fbeef4;padding:12px;border-radius:10px">' . nl2br(htmlspecialchars($text)) . '</p><p>Answer in WDOS with the same reference. Do not apply again.</p>', 'Answer in WDOS', app_origin() . '/#/friends'));
      $mark(); break;
    case 'approve':
      if (!in_array($a['status'], ['submitted', 'review', 'clarify', 'paused'], true)) fail(409, 'This application cannot be approved in its current state.', 'state');
      if ($a['kind'] === 'institution' && !(int) $a['authority_confirmed']) fail(409, 'The contact has not confirmed authority to act for the organisation.', 'authority');
      $existing = row("SELECT * FROM friends WHERE app_id=?", [(int) $id]);
      if ($existing) { q("UPDATE friends SET status='active', ended_at=NULL WHERE id=?", [(int) $existing['id']]); fr_links_active((int) $existing['id'], true); $code = $existing['friend_code']; }
      else {
        if ($a['org_id']) {      // the organisation has one authorised contact; the previous one, if any, loses access
          $prev = (int) (val('SELECT contact_user_id FROM friend_orgs WHERE id=?', [(int) $a['org_id']]) ?? 0);
          if ($prev && $prev !== (int) $a['user_id']) foreach (rows("SELECT id FROM friends WHERE org_id=? AND user_id=? AND status IN ('active','paused')", [(int) $a['org_id'], $prev]) as $pf) { q("UPDATE friends SET status='revoked', ended_at=? WHERE id=?", [now(), (int) $pf['id']]); fr_links_active((int) $pf['id'], false); }
          q("UPDATE friend_orgs SET status='active', contact_user_id=?, contact_name=?, updated_at=? WHERE id=?", [(int) $a['user_id'], $a['full_name'], now(), (int) $a['org_id']]);
        }
        $fid = ins('INSERT INTO friends (user_id,org_id,app_id,friend_code,kind,status,approved_at,approved_by) VALUES (?,?,?,?,?,?,?,?)', [(int) $a['user_id'], $a['org_id'] ?: null, (int) $id, 't-' . bin2hex(random_bytes(7)), $a['kind'], 'active', now(), $who]);
        $code = 'FOW-' . ($a['country_code'] ?: 'XX') . '-' . str_pad((string) $fid, 4, '0', STR_PAD_LEFT);
        q('UPDATE friends SET friend_code=? WHERE id=?', [$code, $fid]);
      }
      q("UPDATE friend_apps SET status='approved', decided_at=?, decided_by=? WHERE id=?", [now(), $who, (int) $id]);
      q("UPDATE users SET designation=IF(role='friend','Friend of WODDI',designation) WHERE id=?", [(int) $a['user_id']]);
      fr_event((int) $id, $who, 'approved', 'Welcome to Friends of WODDI. Your Friend ID is ' . $code . '. Sign in to WDOS to open your Friends dashboard.', false);
      notify((int) $a['user_id'], 'account', 'Welcome to Friends of WODDI', 'Your Friend ID is ' . $code . '. Open your Friends dashboard.', '#/friend');
      $to = $a['email'] ?: (string) val('SELECT email FROM users WHERE id=?', [(int) $a['user_id']]);
      if ($to && !str_ends_with($to, '@phone.wdos.invalid')) mail_queue($to, $a['full_name'], 'Welcome to Friends of WODDI: your Friend ID ' . $code, mail_wrap('Welcome to Friends of WODDI',
        '<p>Your application <b>' . htmlspecialchars($a['ref']) . '</b> is approved.</p><p style="font-size:20px">Your Friend ID: <b>' . htmlspecialchars($code) . '</b></p><p>Sign in to WDOS with the same email or phone number and password you used to apply. Your Friends dashboard is where you share opportunities. Your other WODDI roles stay as they are.</p>',
        'Open my Friends dashboard', app_origin() . '/#/friend'));
      $mark(); break;
    case 'decline':
      if (!in_array($a['status'], FR_OPEN, true)) fail(409, 'Only an open application can be declined.', 'state');
      if (mb_strlen($text) < 3) fail(422, 'Record the reason. It stays in the restricted record and is never shown to the applicant or a referrer.', 'text');
      q("UPDATE friend_apps SET status='declined', decided_at=?, decided_by=? WHERE id=?", [now(), $who, (int) $id]);
      fr_event((int) $id, $who, 'declined', $text);      // private
      fr_event((int) $id, $who, 'decision', 'Thank you for your interest in Friends of WODDI. Headquarters is not able to approve this application at this time. If you have a question, contact us quoting your reference.', false);
      notify((int) $a['user_id'], 'account', 'Friends of WODDI: a decision on ' . $a['ref'], 'Open WDOS to read it.', '#/friends');
      $mark(); break;
    case 'pause': case 'withdraw':
      $to = $act === 'pause' ? 'paused' : 'withdrawn';
      foreach (rows("SELECT id FROM friends WHERE app_id=? AND status IN ('active','paused')", [(int) $id]) as $f) { q('UPDATE friends SET status=?, ended_at=? WHERE id=?', [$to, $to === 'withdrawn' ? now() : null, (int) $f['id']]); fr_links_active((int) $f['id'], false); }
      q('UPDATE friend_apps SET status=? WHERE id=?', [$to, (int) $id]);
      fr_event((int) $id, $who, $to, $to === 'paused' ? 'Your participation as a Friend of WODDI is paused. Headquarters will contact you about any next step.' : 'Your participation as a Friend of WODDI has ended. Thank you for your support.', false);
      if ($text !== '') fr_event((int) $id, $who, 'note', $text);
      notify((int) $a['user_id'], 'account', 'Friends of WODDI: your participation is ' . $to, 'Open WDOS for details.', '#/friends');
      $mark(); break;
    case 'resume':
      foreach (rows("SELECT id FROM friends WHERE app_id=? AND status='paused'", [(int) $id]) as $f) { q("UPDATE friends SET status='active' WHERE id=?", [(int) $f['id']]); fr_links_active((int) $f['id'], true); }
      q("UPDATE friend_apps SET status='approved' WHERE id=? AND status='paused'", [(int) $id]); fr_event((int) $id, $who, 'resumed', 'Your participation as a Friend of WODDI is active again.', false); break;
    default: fail(422, 'Unknown action.', 'action');
  }
  log_activity($who, (int) $a['user_id'], 'friend_app_' . $act, $a['ref']);
  if (in_array($act, ['clarify', 'approve'], true) && function_exists('after_response')) after_response(fn() => mail_drain(4));
  return ['ok' => true, 'application' => fr_hq_app(fr_app_of((int) $id))];
});
/** HQ changes an organisation's authorised contact: the outgoing contact loses that organisation's access at once. */
route('POST', '/hq/friends/orgs/(\d+)/contact', function ($oid) {
  $u = fr_hq(); $org = row('SELECT * FROM friend_orgs WHERE id=?', [(int) $oid]); if (!$org) fail(404, 'That organisation was not found.', 'not_found');
  $appId = (int) (body()['app_id'] ?? 0); $a = $appId ? row("SELECT * FROM friend_apps WHERE id=? AND org_id=?", [$appId, (int) $oid]) : null;
  if (!$a) fail(422, 'Choose the new contact\'s own application for this organisation. The new contact applies through the Friends link first.', 'app');
  foreach (rows("SELECT id FROM friends WHERE org_id=? AND user_id<>? AND status IN ('active','paused')", [(int) $oid, (int) $a['user_id']]) as $pf) {
    q("UPDATE friends SET status='revoked', ended_at=? WHERE id=?", [now(), (int) $pf['id']]); fr_links_active((int) $pf['id'], false);
    fr_event((int) (val('SELECT app_id FROM friends WHERE id=?', [(int) $pf['id']])), (int) $u['id'], 'contact_changed', 'The organisation has a new authorised contact. Your access to its Friends dashboard has ended.', false);
  }
  q('UPDATE friend_orgs SET contact_user_id=?, contact_name=?, updated_at=? WHERE id=?', [(int) $a['user_id'], $a['full_name'], now(), (int) $oid]);
  log_activity((int) $u['id'], (int) $a['user_id'], 'friend_org_contact', $org['name']);
  return ['ok' => true];
});
route('GET', '/hq/friends/i/(\d+)', function ($id) {
  fr_hq(); $i = row('SELECT i.*, f.friend_code, f.user_id friend_user FROM friend_intros i JOIN friends f ON f.id=i.friend_id WHERE i.id=?', [(int) $id]); if (!$i) fail(404, 'That introduction was not found.', 'not_found');
  $pos = json_decode((string) $i['details'], true) ?: [];
  if (!empty($pos['position'])) $pos['position_title'] = function_exists('position_title') ? position_title($pos['position'], $i['network'] ?: 'WGMN') : $pos['position'];
  return ['intro' => $i + ['details_obj' => $pos, 'desk_name' => FR_DESK_NAMES[$i['desk']] ?? $i['desk'], 'country' => country_name($i['country_code']), 'way' => FR_WAYS[$i['opportunity']] ?? $i['opportunity'],
      'dup_ref' => $i['dup_of'] ? val('SELECT ref FROM friend_intros WHERE id=?', [(int) $i['dup_of']]) : null, 'repeats' => rows('SELECT ref, created_at FROM friend_intros WHERE dup_of=?', [(int) $id])],
    'events' => rows('SELECT e.*, CONCAT(u.first_name," ",u.last_name) who FROM friend_intro_events e LEFT JOIN users u ON u.id=e.actor_id WHERE e.intro_id=? ORDER BY e.id', [(int) $id]),
    'staff' => rows("SELECT id, CONCAT(first_name,' ',last_name) name, designation FROM users WHERE role IN ('super_admin','hq_admin') AND status='active' AND archived_at IS NULL ORDER BY first_name"), 'desks' => FR_DESK_NAMES];
});
route('POST', '/hq/friends/i/(\d+)', function ($id) {
  $u = fr_hq(); $i = row('SELECT * FROM friend_intros WHERE id=?', [(int) $id]); if (!$i) fail(404, 'That introduction was not found.', 'not_found');
  $b = body(); $sets = []; $args = []; $log = [];
  if (array_key_exists('owner_id', $b)) { $o = (int) $b['owner_id']; if ($o && !val("SELECT 1 FROM users WHERE id=? AND role IN ('super_admin','hq_admin') AND status='active'", [$o])) fail(422, 'Choose a member of HQ staff.', 'owner'); $sets[] = 'owner_id=?'; $args[] = $o ?: null; $log[] = 'owner changed';
    if ($o && $o !== (int) $u['id']) notify($o, 'account', 'Friends of WODDI: ' . $i['ref'] . ' is yours', FR_WAYS[$i['opportunity']] ?? '', '#/hq/friends/i/' . (int) $id); }
  if (array_key_exists('desk', $b) && isset(FR_DESK_NAMES[$b['desk']]) && $b['desk'] !== 'backup') { $sets[] = 'desk=?'; $args[] = $b['desk']; $log[] = 'desk: ' . FR_DESK_NAMES[$b['desk']]; }
  if (array_key_exists('next_action', $b)) { $sets[] = 'next_action=?'; $args[] = mb_substr(trim((string) $b['next_action']), 0, 300); }
  if (array_key_exists('due_on', $b) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $b['due_on'])) { $sets[] = 'due_on=?'; $args[] = $b['due_on']; $log[] = 'due ' . $b['due_on']; }
  if (array_key_exists('status', $b) && in_array($b['status'], ['new', 'in_progress', 'done', 'closed'], true)) { $sets[] = 'status=?'; $args[] = $b['status']; $log[] = 'status: ' . $b['status']; if (in_array($b['status'], ['done', 'closed'], true)) { $sets[] = 'closed_at=?'; $args[] = now(); } }
  if (array_key_exists('outcome', $b) && in_array($b['outcome'], ['', 'member', 'leader', 'friend', 'partner', 'programme', 'support', 'none'], true)) { $sets[] = 'outcome=?'; $args[] = $b['outcome']; $log[] = 'outcome: ' . ($b['outcome'] ?: 'cleared'); }
  if (array_key_exists('friend_update', $b)) { $sets[] = 'friend_update=?'; $args[] = mb_substr(trim((string) $b['friend_update']), 0, 500); $log[] = 'update for the Friend changed'; }
  if (!$sets && trim((string) ($b['note'] ?? '')) === '') fail(422, 'Nothing to change.', 'nothing');
  if ($sets) { $sets[] = 'first_staff_at=COALESCE(first_staff_at,?)'; $args[] = now(); $args[] = (int) $id; q('UPDATE friend_intros SET ' . implode(', ', $sets) . ' WHERE id=?', $args); }
  if ($log) fr_ievent((int) $id, (int) $u['id'], 'updated', implode('; ', $log) . '.');
  if (trim((string) ($b['note'] ?? '')) !== '') { fr_ievent((int) $id, (int) $u['id'], 'note', trim((string) $b['note'])); q('UPDATE friend_intros SET first_staff_at=COALESCE(first_staff_at,?) WHERE id=?', [now(), (int) $id]); }
  if (array_key_exists('friend_update', $b) && trim((string) $b['friend_update']) !== '') notify((int) val('SELECT user_id FROM friends WHERE id=?', [(int) $i['friend_id']]), 'account', 'Friends of WODDI: an update on ' . $i['ref'], mb_substr(trim((string) $b['friend_update']), 0, 160), '#/friend');
  return ['ok' => true];
});

/** Reports: link visits, applications, approvals, activations, introductions, memberships and appointments, kept separate and counted once. */
function fr_period(string $p, string $date): array {      // every date here is UTC: the live server runs on Lagos time
  $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? strtotime($date . ' UTC') : time(); $y = (int) gmdate('Y', $d); $m = (int) gmdate('n', $d);
  if ($p === 'year') return [sprintf('%04d-01-01', $y), sprintf('%04d-01-01', $y + 1), (string) $y];
  if ($p === 'quarter') { $q = intdiv($m - 1, 3); $s = sprintf('%04d-%02d-01', $y, $q * 3 + 1); return [$s, gmdate('Y-m-d', strtotime($s . ' 00:00:00 UTC +3 months')), 'Q' . ($q + 1) . ' ' . $y]; }
  $s = sprintf('%04d-%02d-01', $y, $m); return [$s, gmdate('Y-m-d', strtotime($s . ' 00:00:00 UTC +1 month')), gmdate('F Y', strtotime($s . ' 00:00:00 UTC'))];
}
route('GET', '/hq/friends/report', function () {
  fr_hq(); $per = in_array($_GET['period'] ?? '', ['month', 'quarter', 'year'], true) ? $_GET['period'] : 'month';
  [$from, $to, $label] = fr_period($per, (string) ($_GET['date'] ?? '')); $rng = [$from, $to];
  $friendLinks = "SELECT id FROM referral_links WHERE kind IN ('friend','friendlead','friendapp')";
  $visitsPublic = (int) val('SELECT COALESCE(SUM(visits),0) FROM friend_visits WHERE day>=? AND day<?', $rng);
  $visitsQr = (int) val("SELECT COALESCE(SUM(visits),0) FROM friend_visits WHERE source='qr' AND day>=? AND day<?", $rng);
  $visitsPersonal = (int) val("SELECT COUNT(*) FROM referral_visits WHERE link_id IN ($friendLinks) AND created_at>=? AND created_at<?", $rng);
  $apps = rows('SELECT kind, source_kind, country_code, status, created_at, first_staff_at FROM friend_apps WHERE created_at>=? AND created_at<?', $rng);
  $approved = (int) val('SELECT COUNT(*) FROM friends WHERE approved_at>=? AND approved_at<?', $rng);
  $activated = (int) val('SELECT COUNT(*) FROM friends WHERE activated_at>=? AND activated_at<?', $rng);
  $intros = rows('SELECT opportunity, network, country_code, status, outcome, dup_of FROM friend_intros WHERE created_at>=? AND created_at<?', $rng);
  // outcomes through Friends' links: each person is counted once, by her own record
  $members = (int) val("SELECT COUNT(DISTINCT r.user_id) FROM referrals r JOIN users x ON x.id=r.user_id WHERE r.link_id IN ($friendLinks) AND x.status='active' AND x.is_demo=0 AND r.created_at>=? AND r.created_at<?", $rng);
  $leaders = (int) val("SELECT COUNT(DISTINCT s.user_id) FROM seats s JOIN referrals r ON r.user_id=s.user_id WHERE r.link_id IN ($friendLinks) AND s.ends_at IS NULL AND s.starts_at>=? AND s.starts_at<?", $rng);
  $bySource = []; foreach ($apps as $a) { $bySource[$a['source_kind']] = ($bySource[$a['source_kind']] ?? 0) + 1; }
  $byCountry = [];
  foreach ($apps as $a) { $k = $a['country_code'] ?: '--'; $byCountry[$k]['applications'] = ($byCountry[$k]['applications'] ?? 0) + 1; }
  foreach ($intros as $i) { if ($i['dup_of']) continue; $k = $i['country_code'] ?: '--'; $byCountry[$k]['introductions'] = ($byCountry[$k]['introductions'] ?? 0) + 1; }
  $byCountry = array_map(fn($k, $v) => ['code' => $k, 'country' => $k === '--' ? 'Not stated' : country_name($k), 'applications' => $v['applications'] ?? 0, 'introductions' => $v['introductions'] ?? 0], array_keys($byCountry), $byCountry);
  usort($byCountry, fn($a, $b) => ($b['applications'] + $b['introductions']) <=> ($a['applications'] + $a['introductions']));
  $byOpp = []; foreach (FR_WAYS as $k => $l) $byOpp[$k] = ['way' => $l, 'introductions' => 0, 'repeats' => 0, 'done' => 0, 'open' => 0];
  foreach ($intros as $i) { if (!isset($byOpp[$i['opportunity']])) continue; if ($i['dup_of']) { $byOpp[$i['opportunity']]['repeats']++; continue; } $byOpp[$i['opportunity']]['introductions']++; $byOpp[$i['opportunity']][$i['status'] === 'done' ? 'done' : (in_array($i['status'], ['new', 'in_progress'], true) ? 'open' : 'done')] += $i['status'] === 'closed' ? 0 : 1; }
  $byNet = ['WGMN' => 0, 'WNNN' => 0]; foreach ($intros as $i) if (!$i['dup_of'] && isset($byNet[$i['network']])) $byNet[$i['network']]++;
  $resp = array_values(array_filter(array_map(fn($a) => $a['first_staff_at'] ? (strtotime($a['first_staff_at'] . ' UTC') - strtotime($a['created_at'] . ' UTC')) / 3600 : null, $apps), fn($x) => $x !== null)); sort($resp);
  $median = $resp ? round($resp[intdiv(count($resp), 2)], 1) : null;
  $instApps = count(array_filter($apps, fn($a) => $a['kind'] === 'institution')); $instApproved = (int) val("SELECT COUNT(*) FROM friends WHERE kind='institution' AND approved_at>=? AND approved_at<?", $rng);
  $unresolved = ['applications' => (int) val("SELECT COUNT(*) FROM friend_apps WHERE status IN ('submitted','review','clarify') AND created_at<?", [$to]), 'introductions' => (int) val("SELECT COUNT(*) FROM friend_intros WHERE status IN ('new','in_progress') AND dup_of IS NULL AND created_at<?", [$to])];
  $out = ['period' => $per, 'label' => $label, 'from' => $from, 'to' => $to,
    'visits' => ['public' => $visitsPublic, 'qr' => $visitsQr, 'personal' => $visitsPersonal],
    'applications' => count($apps), 'applications_by_kind' => ['individual' => count($apps) - $instApps, 'institution' => $instApps], 'by_source' => $bySource,
    'approved' => $approved, 'approved_institutions' => $instApproved, 'activated' => $activated,
    'introductions' => count(array_filter($intros, fn($i) => !$i['dup_of'])), 'repeat_introductions' => count(array_filter($intros, fn($i) => (bool) $i['dup_of'])),
    'confirmed_members' => $members, 'appointed_leaders' => $leaders, 'by_opportunity' => array_values(array_map(fn($k, $v) => ['code' => $k] + $v, array_keys($byOpp), $byOpp)), 'by_network' => $byNet,
    'by_country' => $byCountry, 'response_hours_median' => $median, 'responded' => count($resp), 'unresolved' => $unresolved];
  if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="Friends of WODDI report ' . preg_replace('/[^A-Za-z0-9 ]/', '', $label) . '.csv"');
    $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['Friends of WODDI report', $label]); foreach (['Visits to the public Friends link' => $visitsPublic, '  of which from the QR code' => $visitsQr, 'Visits to Friends\' personal links' => $visitsPersonal, 'Applications submitted' => count($apps), 'Friends approved' => $approved,
      'Accounts activated (dashboard opened)' => $activated, 'Introductions (each counted once)' => $out['introductions'], 'Repeat introductions (history only)' => $out['repeat_introductions'], 'Confirmed memberships through Friends\' links' => $members, 'Leaders appointed through Friends\' links' => $leaders,
      'Median hours to first staff action' => $median ?? '', 'Unresolved applications at period end' => $unresolved['applications'], 'Unresolved introductions at period end' => $unresolved['introductions']] as $k => $v) fputcsv($f, [$k, $v]);
    fputcsv($f, []); fputcsv($f, ['Country', 'Applications', 'Introductions']); foreach ($byCountry as $c) fputcsv($f, [$c['country'], $c['applications'], $c['introductions']]);
    fputcsv($f, []); fputcsv($f, ['Opportunity', 'Introductions', 'Repeats', 'Open', 'Done']); foreach ($out['by_opportunity'] as $o) fputcsv($f, [$o['way'], $o['introductions'], $o['repeats'], $o['open'], $o['done']]);
    fclose($f); exit;
  }
  return $out;
});
route('GET', '/hq/friends/settings', function () {
  fr_hq();
  $roles = [];
  foreach (STAFF_ROLES as $code => $r) if ($code !== 'founder') $roles[] = ['code' => $code, 'name' => $r['designation'], 'filled' => (int) val("SELECT COUNT(*) FROM users WHERE staff_role=? AND status='active' AND archived_at IS NULL", [$code])];
  return ['desks' => fr_desks(), 'desk_names' => FR_DESK_NAMES, 'defaults' => FR_DESKS_DEFAULT, 'resources' => rows('SELECT * FROM friend_resources ORDER BY kind, sort, id'), 'staff_roles' => $roles,
    'terms_version' => FR_TERMS_VERSION, 'support' => FR_SUPPORT];
});
route('POST', '/hq/friends/settings', function () {
  $u = fr_hq(); $b = body();
  if (isset($b['desks']) && is_array($b['desks'])) {
    $d = []; foreach ($b['desks'] as $k => $v) if (isset(FR_DESKS_DEFAULT[$k]) && is_string($v) && preg_match('/^[a-z_]{2,40}$/', $v)) $d[$k] = $v;
    q('INSERT INTO app_settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', ['friends_desks', json_encode($d)]);
    log_activity((int) $u['id'], null, 'friends_desks', json_encode($d));
  }
  if (isset($b['resource']) && is_array($b['resource'])) {
    $r = $b['resource']; $kind = in_array($r['kind'] ?? '', ['sample', 'guide', 'link'], true) ? $r['kind'] : 'sample';
    $title = mb_substr(trim((string) ($r['title'] ?? '')), 0, 200); if (mb_strlen($title) < 2) fail(422, 'Give the resource a title.', 'title');
    $url = mb_substr(trim((string) ($r['url'] ?? '')), 0, 500); if ($url !== '' && !preg_match('#^https://#', $url)) fail(422, 'A link must start with https://', 'url');
    $vals = [$kind, $title, mb_substr((string) ($r['body'] ?? ''), 0, 6000), $url, (int) ($r['file_id'] ?? 0) ?: null, (int) ($r['sort'] ?? 0), !empty($r['active']) || !isset($r['active']) ? 1 : 0, (int) $u['id'], now()];
    if (!empty($r['id'])) q('UPDATE friend_resources SET kind=?, title=?, body=?, url=?, file_id=?, sort=?, active=?, updated_by=?, updated_at=? WHERE id=?', array_merge($vals, [(int) $r['id']]));
    else ins('INSERT INTO friend_resources (kind,title,body,url,file_id,sort,active,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?)', $vals);
  }
  if (!empty($b['delete_resource'])) q('DELETE FROM friend_resources WHERE id=?', [(int) $b['delete_resource']]);
  return ['ok' => true];
});
/** Test data can be removed (Azeez: every test feature has a way to delete it). Only an application WDOS made an account for is removed with that account. */
route('POST', '/hq/friends/a/(\d+)/delete', function ($id) {
  $u = fr_hq(); if (($u['role'] ?? '') !== 'super_admin' && ($u['staff_role'] ?? '') !== 'admin_head') fail(403, 'Only the Head of Administration or the IT Lead can delete an application.', 'forbidden');
  if (empty(body()['confirm'])) fail(422, 'Tick the box to confirm. This deletes the application and its history for good.', 'confirm');
  $a = fr_app_of((int) $id);
  foreach (rows('SELECT id FROM friends WHERE app_id=?', [(int) $id]) as $f) {
    foreach (rows('SELECT id FROM friend_intros WHERE friend_id=?', [(int) $f['id']]) as $i) q('DELETE FROM friend_intro_events WHERE intro_id=?', [(int) $i['id']]);
    q('DELETE FROM friend_intros WHERE friend_id=?', [(int) $f['id']]);
    q("DELETE FROM referral_links WHERE campaign=?", ['friend:' . (int) $f['id']]); q('DELETE FROM friends WHERE id=?', [(int) $f['id']]);
  }
  q('DELETE FROM friend_app_events WHERE app_id=?', [(int) $id]); q('DELETE FROM friend_apps WHERE id=?', [(int) $id]);
  if ($a['org_id'] && !val('SELECT 1 FROM friend_apps WHERE org_id=?', [(int) $a['org_id']])) q('DELETE FROM friend_orgs WHERE id=?', [(int) $a['org_id']]);
  $acct = row('SELECT * FROM users WHERE id=?', [(int) $a['user_id']]); $removedAccount = false;
  if ($acct && $acct['role'] === 'friend' && $acct['signup_method'] === 'friends' && !val('SELECT 1 FROM friend_apps WHERE user_id=?', [(int) $acct['id']]) && !val('SELECT 1 FROM seats WHERE user_id=?', [(int) $acct['id']])) {
    $uid = (int) $acct['id'];      // the same clean-up as a demo account: every row that points at this one account, then the account
    if (function_exists('demo_person_cols')) foreach (demo_person_cols() as [$t, $c]) { try { q("DELETE FROM `$t` WHERE `$c`=?", [$uid]); } catch (PDOException $e) { error_log('[wdos friends delete] ' . $t . '.' . $c . ': ' . $e->getMessage()); } }
    try { q('DELETE FROM sessions WHERE user_id=?', [$uid]); } catch (PDOException $e) { }
    q("DELETE FROM users WHERE id=? AND role='friend'", [$uid]); $removedAccount = true;
  }
  log_activity((int) $u['id'], null, 'friend_app_deleted', $a['ref'] . ($removedAccount ? ' with its account' : ''));
  return ['ok' => true, 'account_removed' => $removedAccount];
});
