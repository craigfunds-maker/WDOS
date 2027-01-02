<?php
declare(strict_types=1);
/* WDOS API. Every /api/... request lands here (see .htaccess). */
require __DIR__ . '/../lib/core.php';
require __DIR__ . '/../lib/push.php';
require __DIR__ . '/../lib/notify_i18n.php';
require __DIR__ . '/../lib/notify.php';
require __DIR__ . '/../lib/timezones.php';      // v109.53: meeting times in each person's own time
require __DIR__ . '/../lib/webauthn.php';
require __DIR__ . '/../lib/inspire_fns.php';
require __DIR__ . '/../lib/reporting_fns.php';
require __DIR__ . '/../lib/work_fns.php';
require __DIR__ . '/../lib/flier_fns.php';
require __DIR__ . '/../lib/agenda_fns.php';       // v109.85: the agenda in each leader's own language
require __DIR__ . '/../lib/documents_fns.php';
require __DIR__ . '/../lib/seattrack_fns.php';
require __DIR__ . '/../lib/staffadmin_fns.php';
require __DIR__ . '/../lib/erase_fns.php';
require __DIR__ . '/../lib/privacy_fns.php'; require __DIR__ . '/../lib/campaign_fns.php'; require __DIR__ . '/../lib/gform_fns.php'; require __DIR__ . '/../lib/onboard_fns.php';      // v109.127: video campaigns and their forms
      // v109.126: consents, switches, registers, two-step sign-in for HQ        // v109.125: before sign-in, so signing in cancels a pending deletion; the timer uses it too
require __DIR__ . '/../lib/opsfw_fns.php';
require __DIR__ . '/../lib/cohortdrive_fns.php';   // v109.109: Institute cohort referral drive
require __DIR__ . '/../lib/world_fns.php';        // v109.71: the 197 countries, five levels, coverage
require __DIR__ . '/../lib/export_fns.php';       // v109.71: Excel and PDF exports
require __DIR__ . '/../lib/v171_fns.php';
require __DIR__ . '/../lib/assistant_fns.php'; require __DIR__ . '/../lib/kb_fns.php';      // v109.101: what Ask WDOS knows and learns
//    // v109.71: the voice and text assistant         // v109.71: chapters, HQ tasks, the Monthly Report, AI oversight        // v109.68: the Founder's areas 24 to 40    // v109.65: staff invitations, the owner account, the kill switch    // v109.63: the seat tracker    // v109.61: the documents archive (HQ only)      // v109.56: meeting fliers, their translations, replies from the email
require __DIR__ . '/../lib/photos.php';
require __DIR__ . '/../lib/journey_fns.php';
require __DIR__ . '/../lib/amend_fns.php';
require __DIR__ . '/../lib/annmedia_fns.php';     // v109.111: files on messages to the networks, read tracking
require __DIR__ . '/../lib/eng_fns.php';          // v109.124: who engages with what HQ sends; reports, gentle follow-up
require __DIR__ . '/../lib/annvideo_fns.php';     // v109.124: large videos with captions in each leader's language
require __DIR__ . '/../lib/annitems_fns.php';     // v109.124: polls and forms on announcements, translation
require __DIR__ . '/../lib/v120_fns.php';
require __DIR__ . '/../lib/demo_fns.php';        // v109.122: the WDOS demo (HQ staff test every feature as volunteers)
require __DIR__ . '/../lib/live_fns.php';
require __DIR__ . '/../lib/live_extra_fns.php'; require __DIR__ . '/../lib/live_rec_fns.php';      // v109.138: one video per meeting  // v109.122: breakout rooms, polls, recording (shared functions)        // v109.121: WDOS Live video meetings and voice calls (separate from meetings and calls)        // v109.120: leaders' repository, reminders, HQ search, staff log, personal notices
require __DIR__ . '/../lib/handoff_fns.php';
require __DIR__ . '/../lib/ops_fns.php';
require __DIR__ . '/../lib/ai_fns.php';
require __DIR__ . '/../lib/v109_fns.php';
require __DIR__ . '/../lib/staff_roles_fns.php';
require __DIR__ . '/../lib/outreach_fns.php'; require __DIR__ . '/../lib/friends_fns.php'; require __DIR__ . '/../lib/support_fns.php'; require __DIR__ . '/../lib/people_fns.php';      // v109.142      // v109.141: Help and support      // v109.140: Friends of WODDI
//      // v109.138: partner outreach (sending and tracking, also run by the timer)      // v109.136: the approved HQ staff roles (shared functions)
require __DIR__ . '/../lib/followup_fns.php';
require __DIR__ . '/../lib/workcheck_fns.php';
require __DIR__ . '/../lib/courses_fns.php';
require __DIR__ . '/../lib/leadmap_fns.php';
require __DIR__ . '/../lib/activation_fw.php';
require __DIR__ . '/../lib/rooms_fns.php';     // v109.47: region group chats and forums (shared functions; routes in rooms.php)   // v109.46: the 3-Day and 7-Day Leadership Activation Framework   // v109.46: the leadership map (seats by place, KPIs, vacancy alerts)
require __DIR__ . '/../lib/drive_fns.php';     // v109.37: sign-in drive, missing-detail asks, weekly country report   // before any route: the 5-minute timer (in inspire.php) fetches the course photographs

set_exception_handler(function (Throwable $e) {
  error_log('[wdos] ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
  if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
  $db = $e instanceof PDOException;
  echo json_encode(['ok' => false, 'error' => $db ? 'database' : 'server',
    'message' => $db ? 'WDOS could not reach its database. If this is a new deployment, open /api/setup to finish setting it up.' : 'Something went wrong on the server. Please try again.']);
  exit;
});

$METHOD = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$PATH = '/' . trim((string) preg_replace('#^.*?/api#', '', (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), '/');

function route(string $method, string $pattern, callable $fn): void {
  global $METHOD, $PATH;
  if ($METHOD !== $method) return;
  if (!preg_match('#^' . $pattern . '$#', $PATH, $m)) return;
  if ($method !== 'GET') require_app_header();
  array_shift($m);
  $res = $fn(...$m);
  out($res ?? ['ok' => true]);
}
require __DIR__ . '/../lib/envoy_accept.php';    // v109.45: the envoy appointment form, and the guard that holds envoys at it
require __DIR__ . '/../lib/birthday.php';    // v109.44: birthday card (her photo, name, designation) and Kokoro voice. Before the routes
                                             // that call it: a new photo on her birthday remakes her card.

/* ---------------------------------------------------------------- setup -- */
if (str_starts_with($PATH, '/setup')) { require __DIR__ . '/../lib/setup.php'; exit; }

/* An HQ login limited to some areas is refused the others here, before any route answers. Every reply then releases due messages. */
hq_feature_guard($METHOD, $PATH);
if (function_exists('staff_audit_begin')) staff_audit_begin($METHOD, $PATH);
if (function_exists('priv_view_log')) priv_view_log($METHOD, $PATH);      // v109.126: what HQ staff open and download is written down too      // v109.120: every change an HQ login makes is written down
if (str_starts_with($PATH, '/reporting') && function_exists('rpx_seed')) rpx_seed();      // v109.71: the Monthly Report form is in place before any report opens
if ($PATH !== '/config') after_response(fn() => outbox_tick());
/* v109.3: an account made with Google is held at "finish your profile" until she has filled in her details, in both
 * networks and for envoys. Hiding pages is not enough: the server refuses everything else until the profile is complete. */
if (!preg_match('#^/(health|config|me|me/lang|auth/.+|geo/.+|positions|public/.+|ref/.+|envoy/join(-info)?|notifications(/.*)?|privacy)$#', $PATH)) {
  $pp = current_user();
  if ($pp && $pp['status'] === 'pending_profile') fail(403, 'Finish your profile first. Fill in your details to continue.', 'profile_incomplete');
}
ea_guard($METHOD, $PATH);     // v109.45: an envoy who has not accepted her appointment form can do nothing else

/* ----------------------------------------------------------------- misc -- */
route('GET', '/health', fn() => ['ok' => true, 'build' => WDOS_BUILD, 'db' => (bool) val('SELECT 1'), 'time' => now()]);

route('GET', '/config', function () { require_once __DIR__ . '/../lib/migrate.php'; ensure_migrated(); photos_seed_once(); after_response(fn() => insp_photos_tick()); return [
  'build' => WDOS_BUILD,
  'leader_activation' => false,      // v109.128: the sign-up page words follow the switch
  'google' => (bool) cfg('GOOGLE_CLIENT_ID') && (bool) cfg('GOOGLE_CLIENT_SECRET'),
  'push' => push_configured(), 'vapid' => cfg('VAPID_PUBLIC', ''),
  'mail' => mail_configured(),
]; });

route('GET', '/geo/countries', function () {      // v109.122: the WDOS demo country is shown to HQ and demo accounts only
  $cu = current_user(); $demo = $cu && (is_hq($cu) || is_demo_user($cu));
  return ['countries' => array_map(fn($c) => $c + ['levels' => world_level_names((string) $c['code'])], rows("SELECT id, name, country_code AS code,
  (SELECT COUNT(*) FROM org_units c WHERE c.parent_id=ou.id) AS children FROM org_units ou WHERE level='country'" . ($demo ? '' : " AND country_code<>'" . DEMO_CC . "'") . " ORDER BY name"))];
});
route('GET', '/geo/children/(\d+)', fn($id) => ['units' => rows('SELECT id, name, level FROM org_units WHERE parent_id=? ORDER BY name', [(int) $id])]);

/* ----------------------------------------------------------------- auth -- */
function validate_profile_fields(bool $withPassword): array {
  $net = strtoupper(str_in('network', 8));
  if (!in_array($net, ['WGMN', 'WNNN'], true)) fail(422, 'Choose the network you are joining.', 'network');
  $first = str_in('first_name', 80); $last = str_in('last_name', 80);
  if (mb_strlen($first) < 2 || mb_strlen($last) < 2) fail(422, 'Enter your first name and surname.', 'name');
  $phone = preg_replace('/[^\d+]/', '', str_in('phone', 32));
  // Both are compulsory (decision of the IT Lead, 12 November 2026): an email address to sign in with, and a phone number to be reached on.
  if (strlen(ltrim($phone, '+')) < 8 || strlen(ltrim($phone, '+')) > 15) fail(422, 'Enter your phone number with the country code, for example +234 801 234 5678.', 'phone');
  $dob = str_in('dob', 10); $d = DateTime::createFromFormat('Y-m-d', $dob);
  if (!$d || $d->format('Y-m-d') !== $dob) fail(422, 'Enter your date of birth.', 'dob');
  $age = age_on($dob); $fits = network_for_age($age);
  if ($fits === null) fail(422, 'WODDI networks are open to women aged 18 and above.', 'age');
  if ($fits !== $net) {
    fail(422, $net === 'WNNN'
      ? 'WNNN is for ages 18 to 29. At ' . $age . ', your network is WGMN (30 and above).'
      : 'WGMN is for ages 30 and above. At ' . $age . ', your network is WNNN (18 to 29).', 'age_network', ['suggest' => $fits]);
  }
  $country = row("SELECT id, country_code FROM org_units WHERE level='country' AND id=?", [(int) (body()['country_id'] ?? 0)]);
  if (!$country) fail(422, 'Choose your country.', 'country');
  $unitId = (int) $country['id']; $state = str_in('state_region', 120);
  $stateId = (int) (body()['state_id'] ?? 0);
  if ($stateId) {
    $s = row('SELECT id, name FROM org_units WHERE id=? AND parent_id=?', [$stateId, (int) $country['id']]);
    if ($s) { $unitId = (int) $s['id']; $state = $s['name']; }
  }
  // v109.71: five levels everywhere, the diaspora included (Country, Region, District, Community Cluster, Chapter), each in the country's own names
  $names = function_exists('world_level_names') ? world_level_names((string) $country['country_code']) : ['state_region' => 'State or region', 'lga' => 'District', 'community_cluster' => 'Community cluster'];
  if ($state === '') fail(422, 'Enter your ' . strtolower($names['state_region']) . '.', 'state');
  // a leadership candidate gives her place down to the level of the seat she is referred for
  $ref = body()['referral'] ?? null; $posCode = is_array($ref) ? (string) ($ref['position'] ?? '') : ''; $lk = null;
  if (is_array($ref) && !empty($ref['code'])) { $lk = ref_link_by_code((string) $ref['code']); if ($lk && (string) $lk['position_code'] !== '') $posCode = (string) $lk['position_code']; }
  // v109.115: a serving leader's own link brings a volunteer leader, so she chooses the seat she is joining for
  if ($lk && $lk['network'] === $net && ($ls = ref_leader_owner_seat($lk)) && ($opts = array_column(ref_lead_positions($ls), 'code')) && !in_array($posCode, $opts, true))
    fail(422, 'Choose the volunteer leadership position you are joining for.', 'position');
  $posLevel = $posCode !== '' ? (string) val('SELECT level FROM positions WHERE code=?', [$posCode]) : '';
  if (in_array($posLevel, ['lga', 'community_cluster', 'chapter'], true) && str_in('lga', 120) === '' && (string) ($lk['lga'] ?? '') === '') fail(422, 'For this position, enter your ' . strtolower($names['lga']) . '.', 'lga');
  if (in_array($posLevel, ['community_cluster', 'chapter'], true) && str_in('community', 120) === '' && (string) ($lk['community'] ?? '') === '') fail(422, 'For this position, enter your ' . strtolower($names['community_cluster']) . '.', 'community');
  $pw = null;
  if ($withPassword) {
    $pw = (string) (body()['password'] ?? '');
    if (strlen($pw) < 6) fail(422, 'Choose a password or PIN of at least 6 characters.', 'password');
    if (preg_match('/^(\d)\1+$/', $pw) || in_array($pw, ['123456', '1234567', '12345678', '654321', '012345'], true)) fail(422, 'That PIN is too easy to guess. Choose another.', 'password');
  }
  if (empty(body()['consent'])) fail(422, 'Please confirm you agree to the Code of Conduct.', 'consent');
  return ['network' => $net, 'first_name' => $first, 'last_name' => $last, 'phone' => $phone, 'dob' => $dob,
    'country_code' => $country['country_code'], 'org_unit_id' => $unitId, 'state_region' => $state,
    'lga' => str_in('lga', 120), 'community' => str_in('community', 120), 'password' => $pw];
}
function finish_signup(int $id, array $f): void {
  if (preg_match('/^[a-z]{2,3}$/', (string) (body()['lang'] ?? ''))) q('UPDATE users SET lang=? WHERE id=?', [body()['lang'], $id]);      // first, so the welcome arrives in her language
  $no = sprintf('%s-%s-%06d', $f['network'], $f['country_code'], $id);
  q('UPDATE users SET member_no=? WHERE id=?', [$no, $id]);
  $netName = $f['network'] === 'WNNN' ? 'WODDI Nurture NextGen Network' : 'WODDI Good Mother Network';
  notify($id, 'welcome', 'Welcome to ' . $f['network'] . ', ' . $f['first_name'], "Your membership number is $no. You are now part of the $netName. Add your photograph and switch on notifications to finish setting up.", '#/settings');
  notify_hq('registration', 'New ' . $f['network'] . ' member: ' . $f['first_name'] . ' ' . $f['last_name'], $f['state_region'] . ', ' . country_name($f['country_code']) . ". Membership number $no.", '#/members/' . $id);
  log_activity($id, $id, 'registered', $f['network'] . ' · ' . $f['state_region'] . ', ' . $f['country_code']);
  if (function_exists('consent_signup')) consent_signup($id);      // v109.126: terms, privacy notice and her optional choices, each recorded
  if (function_exists('intake_link_signup')) intake_link_signup($id, (string) (body()['intake'] ?? ''));      // v109.128: she came from her Google Form sign-up link
  $aid = referral_attach($id, $f, body()['referral'] ?? null);
  // automatic from here: a chapter near her, and the seven-day journey. A leadership candidate follows the referral activation instead.
  $fresh = row('SELECT * FROM users WHERE id=?', [$id]); if ($fresh) chapter_place_user($fresh);
  if (!$aid) mj_start($id);
  try { source_save($id); if (!empty(body()['draft'])) q('DELETE FROM reg_drafts WHERE token_hash=?', [hash('sha256', (string) body()['draft'])]); } catch (PDOException $e) { /* before migration 017 */ }
  try { volunteer_interest_save($id, (string) (body()['volunteer_interest'] ?? '')); } catch (PDOException $e) { /* before migration 020 */ }
  if (($ward = str_in('ward', 120)) !== '') q('UPDATE users SET ward=? WHERE id=?', [$ward, $id]);      // the official ward, kept apart from the WODDI community
  after_response(fn() => push_drain(20));
}

/** The sign-in name of an account made with a phone number and no email address. */
function phone_login_name(string $phone): string { return 'p' . ltrim($phone, '+') . '@phone.wdos.invalid'; }

route('POST', '/auth/register', function () {
  throttle('reg:' . client_ip(), 12, 3600);
  $email = strtolower(str_in('email', 190));
  $f = validate_profile_fields(true);
  if (function_exists('priv_signup_gate')) priv_signup_gate((string) $f['country_code']);      // v109.126: a country HQ put on hold
  // The same request sent again after a lost reply returns the account it already made, not an error and not a second account (T04, T29).
  $idem = (string) (body()['idem'] ?? '');
  if (($again = idem_existing($idem, $f['password']))) { session_start_for((int) $again['id'], 'password'); return ['ok' => true, 'user' => public_user($again), 'resumed' => true]; }
  // A phone number is compulsory. An email address is asked for, but a woman who has none joins with her phone number alone and signs in
  // with it (No Woman Is Left Out). No code is sent to either.
  $method = 'email';
  if ($email === '') {
    $method = 'phone'; $email = phone_login_name(preg_replace('/[^\d+]/', '', $f['phone']));
    if (val('SELECT id FROM users WHERE email=?', [$email])) fail(409, 'This phone number already signs in a member. Sign in instead, or add your own email address to join with the same phone.', 'phone_taken');
  } else {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'That email address is not complete. Check it and try again.', 'email');
    if (val('SELECT id FROM users WHERE email=?', [$email])) fail(409, 'An account with this email already exists. Sign in instead.', 'email_taken');
  }
  throttle_hit('reg:' . client_ip());
  $id = ins('INSERT INTO users (email,password_hash,first_name,last_name,phone,dob,network,country_code,org_unit_id,state_region,lga,community,role,status,signup_method,created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    [$email, password_hash($f['password'], PASSWORD_DEFAULT), $f['first_name'], $f['last_name'], $f['phone'], $f['dob'], $f['network'], $f['country_code'], $f['org_unit_id'], $f['state_region'], $f['lga'], $f['community'], 'member', 'active', $method, now()]);
  idem_keep($idem, $id);
  finish_signup($id, $f);
  session_start_for($id, 'password');
  return ['ok' => true, 'user' => public_user(row('SELECT * FROM users WHERE id=?', [$id]))];
});

/* A Google sign-up arrives with only a name and e-mail: this captures the rest, network included. */
route('POST', '/auth/complete-profile', function () {
  $u = require_user();
  if ($u['status'] !== 'pending_profile') fail(409, 'Your profile is already complete.', 'already_complete');
  $f = validate_profile_fields(false);
  if (function_exists('priv_signup_gate')) priv_signup_gate((string) $f['country_code']);
  q("UPDATE users SET first_name=?, last_name=?, phone=?, dob=?, network=?, country_code=?, org_unit_id=?, state_region=?, lga=?, community=?, status='active' WHERE id=?",
    [$f['first_name'], $f['last_name'], $f['phone'], $f['dob'], $f['network'], $f['country_code'], $f['org_unit_id'], $f['state_region'], $f['lga'], $f['community'], (int) $u['id']]);
  finish_signup((int) $u['id'], $f);
  return ['ok' => true, 'user' => public_user(row('SELECT * FROM users WHERE id=?', [(int) $u['id']]))];
});

route('POST', '/auth/login', function () {
  $email = strtolower(str_in('email', 190)); $pw = (string) (body()['password'] ?? '');
  throttle('login:' . $email, 8, 900); throttle('login-ip:' . client_ip(), 40, 900);
  $u = row('SELECT * FROM users WHERE email=?', [$email]);
  if (!$u && $email !== '' && !str_contains($email, '@')) {                 // a phone number: the account made with it, or the only account that carries it
    $ph = preg_replace('/[^\d+]/', '', $email);
    // v109.29: 0803..., +234 803... and 234803... are the same Nigerian number
    $vs = function_exists('phone_variants') ? phone_variants($ph) : [$ph];
    foreach ($vs as $v) if (!$u) $u = row('SELECT * FROM users WHERE email=?', [phone_login_name($v)]);
    if (!$u && strlen(ltrim($ph, '+')) >= 8) { $m = rows('SELECT * FROM users WHERE phone IN (' . implode(',', array_fill(0, count($vs), '?')) . ') LIMIT 2', $vs); if (count($m) === 1) $u = $m[0]; }
  }
  // v109.30: a password copied from a PDF or a message often carries a space or a line end
  if ($u && $u['password_hash'] && !password_verify($pw, $u['password_hash']) && trim($pw) !== $pw && password_verify(trim($pw), $u['password_hash'])) $pw = trim($pw);
  if (!$u || !$u['password_hash'] || !password_verify($pw, $u['password_hash'])) {
    throttle_hit('login:' . $email); throttle_hit('login-ip:' . client_ip());
    fail(401, $u && !$u['password_hash'] ? (($u['signup_method'] ?? '') === 'google' || !empty($u['google_sub']) ? 'This account was created with Google. Use Continue with Google.' : 'Your sign-in details are not ready yet. WODDI HQ will send them to you.') : 'Those sign-in details are not correct.', 'bad_credentials');
  }
  if ($u['status'] === 'suspended') fail(403, 'This account is suspended. Contact WODDI HQ.', 'suspended');
  if ($u['status'] === 'withdrawn') fail(403, 'This membership was closed at your request. Write to WODDI HQ to come back.', 'withdrawn');
  session_start_for((int) $u['id'], 'password');
  if (function_exists('two_step_needed') && ($ts = two_step_needed($u)) !== '') return ['ok' => true, 'two_step' => $ts];      // v109.126: HQ staff enter a code next
  return ['ok' => true, 'user' => public_user($u)];
});

route('POST', '/auth/logout', function () { session_end(); return ['ok' => true]; });

route('GET', '/me', function () {
  $u = current_user();
  return ['user' => $u ? public_user($u) : null] + (!$u && !empty($GLOBALS['wdos_two_step']) ? ['two_step' => $GLOBALS['wdos_two_step']] : []);
});

/* Google sign-in: plain OAuth redirect, so it needs no extra script on the page. */
if ($METHOD === 'GET' && $PATH === '/auth/google/start') {
  if (!cfg('GOOGLE_CLIENT_ID')) { header('Location: ' . app_origin() . '/#/login?e=google_off'); exit; }
  $net = strtoupper((string) ($_GET['network'] ?? ''));
  if (isset($_GET['invite'])) {      // v109.65: accept an HQ staff invitation with Google
    $inv = staff_invite_find((string) $_GET['invite']);
    if (!$inv || staff_invite_status($inv) !== 'pending') { header('Location: ' . app_origin() . '/#/login?e=invite_gone'); exit; }
    [$sid, $state] = wa_challenge('google', null, 'INV:' . (int) $inv['id']);
  } else
  [$sid, $state] = wa_challenge('google', null, ($_GET['as'] ?? '') === 'envoy' ? 'ENVOY' : (in_array($net, ['WGMN', 'WNNN'], true) ? $net : ''));
  header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id' => cfg('GOOGLE_CLIENT_ID'), 'redirect_uri' => app_origin() . '/api/auth/google/callback', 'response_type' => 'code',
    'scope' => 'openid email profile', 'state' => $sid . '.' . $state, 'prompt' => 'select_account']));
  exit;
}
if ($METHOD === 'GET' && $PATH === '/auth/google/callback') {
  $back = function (string $e): never { header('Location: ' . app_origin() . '/#/login?e=' . $e); exit; };
  [$sid, $state] = array_pad(explode('.', (string) ($_GET['state'] ?? ''), 2), 2, '');
  $c = row("SELECT * FROM auth_challenges WHERE id=? AND purpose='google' AND expires_at>?", [$sid, now()]);
  if (!$c || !hash_equals($c['challenge'], $state) || empty($_GET['code'])) $back('google_failed');
  q('DELETE FROM auth_challenges WHERE id=?', [$sid]);
  $ch = curl_init('https://oauth2.googleapis.com/token');
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_POSTFIELDS => http_build_query([
    'code' => $_GET['code'], 'client_id' => cfg('GOOGLE_CLIENT_ID'), 'client_secret' => cfg('GOOGLE_CLIENT_SECRET'),
    'redirect_uri' => app_origin() . '/api/auth/google/callback', 'grant_type' => 'authorization_code'])]);
  $tok = json_decode((string) curl_exec($ch), true); curl_close($ch);
  $claims = isset($tok['id_token']) ? json_decode(b64u_dec(explode('.', $tok['id_token'])[1] ?? ''), true) : null;
  if (!is_array($claims) || empty($claims['sub']) || empty($claims['email']) || ($claims['aud'] ?? '') !== cfg('GOOGLE_CLIENT_ID')) $back('google_failed');
  $email = strtolower($claims['email']);
  if (str_starts_with((string) $c['data'], 'INV:')) {      // v109.65: the invited person accepts with her Google account
    $inv = row('SELECT * FROM staff_invites WHERE id=?', [(int) substr((string) $c['data'], 4)]);
    if (!$inv || staff_invite_status($inv) !== 'pending') $back('invite_gone');
    if (empty($claims['email_verified'])) $back('google_unverified');
    if ($email !== strtolower((string) $inv['email'])) $back('invite_google_mismatch');
    if (lockdown_state()) $back('lockdown');
    if (val('SELECT 1 FROM users WHERE email=? OR google_sub=?', [$email, $claims['sub']])) $back('invite_email_taken');
    $first = mb_substr(trim((string) ($claims['given_name'] ?? '')), 0, 80) ?: (string) $inv['first_name']; $last = mb_substr(trim((string) ($claims['family_name'] ?? '')), 0, 80);
    $nid = staff_accept($inv, $first !== '' ? $first : 'HQ', $last !== '' ? $last : 'Staff', null, (string) $claims['sub'], 'google');
    session_start_for($nid, 'google');
    header('Location: ' . app_origin() . '/#/hq'); exit;
  }
  $u = row('SELECT * FROM users WHERE google_sub=?', [$claims['sub']]);
  if (!$u) {
    $u = row('SELECT * FROM users WHERE email=?', [$email]);
    if ($u) {
      if (empty($claims['email_verified'])) $back('google_unverified');
      q('UPDATE users SET google_sub=? WHERE id=?', [$claims['sub'], (int) $u['id']]);
    }
  }
  if (!$u) {
    $envoy = $c['data'] === 'ENVOY';
    if (empty($claims['email_verified'])) $back('google_unverified');
    $id = ins("INSERT INTO users (email,google_sub,first_name,last_name,network,role,status,signup_method,created_at) VALUES (?,?,?,?,?,?,'pending_profile','google',?)",
      [$email, $claims['sub'], mb_substr((string) ($claims['given_name'] ?? ''), 0, 80), mb_substr((string) ($claims['family_name'] ?? ''), 0, 80), $envoy ? null : ($c['data'] ?: null), $envoy ? 'envoy' : 'member', now()]);
    $u = row('SELECT * FROM users WHERE id=?', [$id]);
  }
  if (in_array($u['status'], ['suspended', 'withdrawn', 'deleted'], true)) $back('suspended');
  session_start_for((int) $u['id'], 'google');
  header('Location: ' . app_origin() . ($u['role'] === 'envoy' && $u['status'] === 'pending_profile' ? '/#/envoy/join' : '/#/'));
  exit;
}

/* Fingerprint (passkeys) */
route('POST', '/webauthn/register/options', fn() => wa_register_options(require_user()));
route('POST', '/webauthn/register/verify', function () {
  $u = require_user(); $r = wa_register_verify($u, body());
  notify((int) $u['id'], 'account', 'Fingerprint sign-in switched on', 'A device was set up to sign in to your WDOS account without a password. If this was not you, remove it in Settings and change your password.', '#/settings');
  return $r;
});
route('POST', '/webauthn/login/options', fn() => wa_login_options(str_in('email', 190)));
route('POST', '/webauthn/login/verify', function () {
  throttle('wa:' . client_ip(), 30, 900); throttle_hit('wa:' . client_ip());
  $u = wa_login_verify(body());
  session_start_for((int) $u['id'], 'fingerprint');
  return ['ok' => true, 'user' => public_user($u)];
});
route('GET', '/webauthn/credentials', fn() => ['credentials' => rows('SELECT id, label, created_at, last_used_at FROM webauthn_credentials WHERE user_id=? ORDER BY id', [(int) require_user()['id']])]);
route('POST', '/webauthn/credentials/(\d+)/delete', function ($id) { q('DELETE FROM webauthn_credentials WHERE id=? AND user_id=?', [(int) $id, (int) require_user()['id']]); });

/* Forgotten password (e-mail link when Brevo is configured; HQ reset always works) */
route('POST', '/auth/forgot', function () {
  $email = strtolower(str_in('email', 190));
  throttle('forgot:' . client_ip(), 6, 3600); throttle_hit('forgot:' . client_ip());
  if (!mail_configured()) return ['ok' => true, 'sent' => false, 'message' => 'Email is not switched on yet. Ask WODDI HQ to reset your password from Members.'];
  $u = row('SELECT id, first_name, email FROM users WHERE email=?', [$email]);
  if ($u) {
    $tok = token(32);
    q('INSERT INTO password_resets (token_hash,user_id,expires_at) VALUES (?,?,?)', [hash('sha256', $tok), (int) $u['id'], gmdate('Y-m-d H:i:s', time() + 3600)]);
    $link = app_origin() . '/#/reset/' . $tok;
    after_response(fn() => send_mail($u['email'], $u['first_name'], 'Reset your WDOS password', mail_wrap('Reset your WDOS password',   // v109.39: branded like every other email
      '<p>Hello ' . htmlspecialchars($u['first_name']) . ',</p><p>Use this link within one hour to choose a new WDOS password:</p><p><a href="' . $link . '">' . $link . '</a></p><p>If you did not ask for this, ignore this message.</p><p>WODDI HQ</p>', 'Choose a new password', $link)));
  }
  return ['ok' => true, 'sent' => true, 'message' => 'If that email has a WDOS account, a reset link is on its way.'];
});
route('POST', '/auth/reset', function () {
  $pw = (string) (body()['password'] ?? '');
  if (strlen($pw) < 8) fail(422, 'Choose a password of at least 8 characters.', 'password');
  $r = row('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>?', [hash('sha256', str_in('token', 120)), now()]);
  if (!$r) fail(400, 'This reset link has expired. Ask for a new one.', 'reset_expired');
  q('UPDATE users SET password_hash=?, must_change_password=0 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), (int) $r['user_id']]);
  q('UPDATE password_resets SET used_at=? WHERE token_hash=?', [now(), $r['token_hash']]);
  q('DELETE FROM sessions WHERE user_id=?', [(int) $r['user_id']]);
  notify((int) $r['user_id'], 'account', 'Your password was changed', 'If this was not you, contact WODDI HQ straight away.', '#/settings');
});

/* -------------------------------------------------------------- profile -- */
route('POST', '/me', function () {
  $u = require_user();
  $first = str_in('first_name', 80) ?: $u['first_name']; $last = str_in('last_name', 80) ?: $u['last_name'];
  $phone = preg_replace('/[^\d+]/', '', str_in('phone', 32)) ?: $u['phone'];
  if (str_ends_with((string) $u['email'], '@phone.wdos.invalid')) $phone = $u['phone'];     // v109.31: she signs in with this number; HQ changes it
  $envoy = ($u['role'] ?? '') === 'envoy';
  q('UPDATE users SET first_name=?, last_name=?, phone=?, lga=?, community=? WHERE id=?', [$first, $last, $phone, $envoy ? (string) $u['lga'] : str_in('lga', 120), $envoy ? (string) $u['community'] : str_in('community', 120), (int) $u['id']]);
  if (array_key_exists('ward', body()) && !$envoy) q('UPDATE users SET ward=? WHERE id=?', [str_in('ward', 120), (int) $u['id']]);
  // v109.37: a member whose country or state is missing adds it here (once it is set, HQ changes it)
  if (!$envoy && !is_hq($u)) {
    $cc = (string) ($u['country_code'] ?? '');
    if ($cc === '' && ($cid = (int) (body()['country_id'] ?? 0))) { $c = row("SELECT id, country_code FROM org_units WHERE id=? AND level='country'", [$cid]); if ($c) { q('UPDATE users SET country_code=?, org_unit_id=? WHERE id=?', [$c['country_code'], (int) $c['id'], (int) $u['id']]); $cc = (string) $c['country_code']; } }
    if ($cc !== '' && trim((string) ($u['state_region'] ?? '')) === '' && ($sid = (int) (body()['state_id'] ?? 0))) { $st = row("SELECT o.id, o.name FROM org_units o JOIN org_units c ON c.id=o.parent_id WHERE o.id=? AND c.country_code=?", [$sid, $cc]); if ($st) q('UPDATE users SET state_region=?, org_unit_id=? WHERE id=?', [$st['name'], (int) $st['id'], (int) $u['id']]); }
    if ($cc !== (string) ($u['country_code'] ?? '') || isset($st)) { $fresh = row('SELECT * FROM users WHERE id=?', [(int) $u['id']]); if ($fresh && !$fresh['chapter_id']) chapter_place_user($fresh); }
  }
  if (!$envoy) chapter_replace_after_change((int) $u['id']);
  return ['ok' => true, 'user' => public_user(row('SELECT * FROM users WHERE id=?', [(int) $u['id']]))];
});
route('POST', '/me/password', function () {
  $u = require_user(); $new = (string) (body()['new_password'] ?? '');
  // Recovery without a code: a member who has just signed in with her fingerprint or face on her own phone may choose a new PIN without the old one.
  $viaPasskey = (bool) val("SELECT 1 FROM sessions WHERE token_hash=? AND method='fingerprint' AND created_at>=?", [hash('sha256', (string) ($_COOKIE[SESSION_COOKIE] ?? '')), gmdate('Y-m-d H:i:s', time() - 900)]);
  throttle('pwchange:' . (int) $u['id'], 6, 900);      // v109.143: a session left open on a shared phone cannot be used to guess her password
  if ($u['password_hash'] && !$viaPasskey && !password_verify((string) (body()['current_password'] ?? ''), $u['password_hash'])) { throttle_hit('pwchange:' . (int) $u['id']); fail(401, 'Your current password is not correct.', 'bad_credentials'); }
  if (strlen($new) < 6) fail(422, 'Choose a password or PIN of at least 6 characters.', 'password');
  q('UPDATE users SET password_hash=?, must_change_password=0 WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), (int) $u['id']]);
  q('DELETE FROM sessions WHERE user_id=? AND token_hash<>?', [(int) $u['id'], hash('sha256', (string) ($_COOKIE[SESSION_COOKIE] ?? ''))]);      // v109.143: every other phone or computer is signed out
  notify((int) $u['id'], 'account', 'Your password was changed', 'If this was not you, contact WODDI HQ straight away.', '#/settings');
  after_response(fn() => push_drain(5));
});
route('POST', '/me/photo', function () { $u = require_user(); photo_from_upload((int) $u['id']); if (function_exists('bday_photo_changed')) bday_photo_changed((int) $u['id']); return ['ok' => true, 'v' => time()]; });
/* HQ sets or replaces a member's photograph, for leaders who send theirs by WhatsApp or email. */
route('POST', '/hq/members/(\d+)/photo', function ($id) {
  $me = require_hq(); if (!val('SELECT 1 FROM users WHERE id=?', [(int) $id])) fail(404, 'That member was not found.', 'not_found');
  photo_from_upload((int) $id); log_activity((int) $me['id'], (int) $id, 'photo_set', '');
  return ['ok' => true, 'v' => time()];
});
if ($METHOD === 'GET' && preg_match('#^/library/(\d+)/file$#', $PATH, $m)) {
  $u = require_user(); require_once __DIR__ . '/../lib/work_fns.php';
  $it = row('SELECT * FROM library_items WHERE id=?', [(int) $m[1]]);
  $can = $it && $it['bytes'] !== null && (is_hq($u) || ((int) $it['archived'] === 0 && ($it['audience'] === 'all' || ($it['audience'] === 'leaders' && current_seat((int) $u['id'])))));
  if (!$can) { http_response_code(404); exit; }
  header('Content-Type: ' . $it['mime']); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: ' . (in_array($it['mime'], ['application/pdf', 'image/jpeg', 'image/png'], true) ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $it['file_name'] ?: 'document') . '"');
  header('Cache-Control: private, max-age=3600'); echo $it['bytes']; exit;
}
if ($METHOD === 'GET' && $PATH === '/inspiration/photo') {
  require_user();
  $k = (string) ($_GET['k'] ?? ''); $p = row('SELECT mime, bytes FROM message_photos WHERE image_key=?', [$k]);
  if (!$p) { http_response_code(404); exit; }
  media_write($k, $p['mime'], $p['bytes']);   // next time the web server sends the plain file
  header('Content-Type: ' . $p['mime']); header('Cache-Control: private, max-age=2592000, immutable'); echo $p['bytes']; exit;
}
if ($METHOD === 'GET' && preg_match('#^/photo/(\d+)$#', $PATH, $m)) {
  require_user();
  $p = row('SELECT mime, bytes FROM user_photos WHERE user_id=?', [(int) $m[1]]);
  if (!$p) { http_response_code(404); exit; }
  header('Content-Type: ' . $p['mime']); header('Cache-Control: private, max-age=600'); echo $p['bytes']; exit;
}

/* -------------------------------------------------------- notifications -- */
route('GET', '/notifications', function () {
  $u = require_user(); $before = (int) ($_GET['before'] ?? 0);
  $sql = 'SELECT id, kind, title, body, url, read_at, created_at FROM notifications WHERE user_id=?' . ($before ? ' AND id<?' : '') . ' ORDER BY id DESC LIMIT 30';
  return ['items' => rows($sql, $before ? [(int) $u['id'], $before] : [(int) $u['id']]),
    'unread' => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [(int) $u['id']])];
});
/* The bell polls this: one cheap indexed read. */
route('GET', '/notifications/pulse', function () {
  $u = require_user(); $after = (int) ($_GET['after'] ?? 0);
  after_response('automations_tick'); after_response(fn() => insp_photos_tick()); after_response(fn() => mail_drain(8));
  return ['unread' => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [(int) $u['id']]),
    'fresh' => $after ? rows('SELECT id, kind, title, body, url, created_at FROM notifications WHERE user_id=? AND id>? ORDER BY id DESC LIMIT 5', [(int) $u['id'], $after]) : [],
    'latest' => (int) (val('SELECT MAX(id) FROM notifications WHERE user_id=?', [(int) $u['id']]) ?? 0)];
});
route('POST', '/notifications/read', function () {
  $u = require_user(); $ids = body()['ids'] ?? null;
  if (is_array($ids) && $ids) {
    $ids = array_slice(array_map('intval', $ids), 0, 100);
    q('UPDATE notifications SET read_at=? WHERE user_id=? AND read_at IS NULL AND id IN (' . implode(',', $ids) . ')', [now(), (int) $u['id']]);
  } else {
    q('UPDATE notifications SET read_at=? WHERE user_id=? AND read_at IS NULL', [now(), (int) $u['id']]);
  }
  return ['ok' => true, 'unread' => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [(int) $u['id']])];
});
route('GET', '/notifications/prefs', function () {
  $u = require_user(); $p = notify_prefs((int) $u['id']); $out = [];
  foreach (NOTIFY_KINDS as $k => $label) {
    if (in_array($k, ['registration', 'digest'], true) && !is_hq($u)) continue;
    $out[] = ['kind' => $k, 'label' => $label] + $p[$k];
  }
  return ['prefs' => $out, 'devices' => (int) val('SELECT COUNT(*) FROM push_subscriptions WHERE user_id=?', [(int) $u['id']]), 'push_configured' => push_configured()];
});
route('POST', '/notifications/prefs', function () {
  $u = require_user(); $k = str_in('kind', 24);
  if (!isset(NOTIFY_KINDS[$k])) fail(422, 'Unknown notification type.', 'kind');
  q('DELETE FROM notification_prefs WHERE user_id=? AND kind=?', [(int) $u['id'], $k]);
  q('INSERT INTO notification_prefs (user_id,kind,in_app,push) VALUES (?,?,?,?)', [(int) $u['id'], $k, empty(body()['in_app']) ? 0 : 1, empty(body()['push']) ? 0 : 1]);
});
route('POST', '/push/subscribe', function () {
  $u = require_user(); $s = body()['subscription'] ?? [];
  $ep = (string) ($s['endpoint'] ?? ''); $p = (string) ($s['keys']['p256dh'] ?? ''); $a = (string) ($s['keys']['auth'] ?? '');
  if (!str_starts_with($ep, 'https://') || $p === '' || $a === '') fail(422, 'This browser did not give WDOS a usable push address.', 'subscription');
  $h = hash('sha256', $ep);
  $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
  // keep the same row when this browser is already known, so pushes already queued for it still arrive
  if (val('SELECT 1 FROM push_subscriptions WHERE endpoint_hash=?', [$h])) q('UPDATE push_subscriptions SET user_id=?, p256dh=?, auth=?, user_agent=?, fail_count=0 WHERE endpoint_hash=?', [(int) $u['id'], $p, $a, $ua, $h]);
  else q('INSERT INTO push_subscriptions (user_id,endpoint_hash,endpoint,p256dh,auth,user_agent,created_at) VALUES (?,?,?,?,?,?,?)', [(int) $u['id'], $h, $ep, $p, $a, $ua, now()]);
});
route('POST', '/push/unsubscribe', function () {
  $u = require_user();
  q('DELETE FROM push_subscriptions WHERE user_id=? AND endpoint_hash=?', [(int) $u['id'], hash('sha256', str_in('endpoint', 1000))]);
});
route('POST', '/push/test', function () {
  $u = require_user();
  if (!push_configured()) fail(503, 'Push keys are not set on the server yet. Open /api/setup to create them.', 'push_off');
  if (!(int) val('SELECT COUNT(*) FROM push_subscriptions WHERE user_id=?', [(int) $u['id']])) fail(409, 'Switch on notifications on this device first.', 'no_device');
  $res = push_test_user((int) $u['id'], 'WDOS notifications are working', 'This is the test you asked for. You will receive announcements and reminders here.');
  return ['ok' => true, 'devices' => $res, 'sent' => count(array_filter($res, fn($r) => $r['ok']))];
});
route('POST', '/push/drain', function () { require_hq(); return push_drain(60); });
/* The service worker asks for this if a push ever arrives without a readable body. */
route('GET', '/push/latest', function () {
  $u = require_user();
  return ['item' => row('SELECT id, title, body, url FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 1', [(int) $u['id']])];
});

tz_routes();                                    // v109.53: POST /me/tz
require_once __DIR__ . '/../lib/celebrate.php';      // v109.22: birthdays and inspiration by every channel (before the scheduled work below)
/* Scheduled work. Point a cron (cPanel) or cron-job.org (Render) at this URL every 5 minutes. */
if ($METHOD === 'GET' && $PATH === '/cron') {
  $key = (string) ($_GET['key'] ?? '');
  // v109.143: the admin key also opens /api/setup, so wrong guesses are limited: 10 an hour from one address
  try { throttle('adminkey:' . client_ip(), 10, 3600); } catch (PDOException $e) { /* before the tables exist */ }
  if (!cfg('ADMIN_KEY') || !hash_equals((string) cfg('ADMIN_KEY'), $key)) { try { throttle_hit('adminkey:' . client_ip()); } catch (PDOException $e) { /* */ } http_response_code(403); echo 'forbidden'; exit; }
  q("DELETE FROM app_settings WHERE k='auto_tick'"); q("INSERT INTO app_settings (k,v) VALUES ('auto_tick',?)", [(string) time()]);
  $auto = run_automations(); run_inspiration_automations($auto); rp_reminders_daily($auto); work_automations($auto);
  if (function_exists('cd_automations')) cd_automations($auto);            // v109.109: cohort reminders, Monday and Thursday
  if (function_exists('amend_automations')) amend_automations($auto);      // v109.104: journeys, chapter placement, scheduled announcements and the AI jobs also run when no one is signed in
  if (function_exists('act_direct_due')) try { act_direct_due(); } catch (Throwable $e) { error_log('[wdos direct seat] ' . $e->getMessage()); }   // v109.128
  if (function_exists('pl_due_tick')) try { pl_due_tick(); } catch (Throwable $e) { error_log('[wdos placement] ' . $e->getMessage()); }   // v109.131
  if (function_exists('fw_auto_seat_due')) try { fw_auto_seat_due(); } catch (Throwable $e) { error_log('[wdos auto-seat] ' . $e->getMessage()); }       // v109.120: also when no one is signed in
  if (function_exists('ld_nudge_tick')) try { ld_nudge_tick(); } catch (Throwable $e) { error_log('[wdos repository reminders] ' . $e->getMessage()); }
  if (function_exists('live_automations')) live_automations($auto);      // v109.121: WDOS Live countdown, empty rooms, minutes
  if (function_exists('camp_automations')) try { camp_automations($auto); } catch (Throwable $e) { error_log('[wdos campaigns] ' . $e->getMessage()); }   // v109.127
  if (function_exists('priv_automations')) try { priv_automations($auto); } catch (Throwable $e) { error_log('[wdos privacy] ' . $e->getMessage()); }   // v109.126
  if (function_exists('outreach_tick')) outreach_tick();
  if (function_exists('friends_tick')) friends_tick();
  if (function_exists('support_tick')) support_tick();
  if (function_exists('people_digest_tick')) people_digest_tick();      // v109.142: the Monday digest to the Founder, the IT Lead and the official account      // v109.141: help requests untouched for 48 hours are sent again      // v109.140: Friends work without an owner or past its date goes to the backup desk      // v109.138: partner emails, paced, and what Brevo saw happen to them
  if (function_exists('live_rec_consolidate_due')) try { live_rec_consolidate_due(); } catch (Throwable $e) { error_log('[wdos recordings] ' . $e->getMessage()); }      // v109.138: one video per meeting
  if (function_exists('erase_automations')) try { erase_automations($auto); } catch (Throwable $e) { error_log('[wdos erase] ' . $e->getMessage()); }   // v109.125
  out(['ok' => true, 'automations' => $auto, 'push' => push_drain(150), 'time' => now()]);
}

/* ------------------------------------------------------------ dashboards -- */
require __DIR__ . '/../lib/inspire.php';
require __DIR__ . '/../lib/annmedia.php';
require __DIR__ . '/../lib/annvideo.php';
require __DIR__ . '/../lib/eng.php';
require __DIR__ . '/../lib/erase.php';
require __DIR__ . '/../lib/privacy.php'; require __DIR__ . '/../lib/campaign.php';      // v109.127
          // v109.126: data protection            // v109.125: delete my account and data; keeping periods
require __DIR__ . '/../lib/v120.php';
require __DIR__ . '/../lib/live.php';            // v109.121: WDOS Live routes
require __DIR__ . '/../lib/live_extra.php';
require __DIR__ . '/../lib/demo.php';             // v109.122: the WDOS demo, HQ side      // v109.122: breakout rooms, polls, recording, deleting a meeting
require __DIR__ . '/../lib/dashboards.php';
require __DIR__ . '/../lib/reporting.php';
require __DIR__ . '/../lib/work.php';
require __DIR__ . '/../lib/flier.php';
require __DIR__ . '/../lib/meetdeliv.php';
require __DIR__ . '/../lib/agenda.php';           // v109.85: the agenda, typed and in files, in each leader's own language (routes)        // v109.81: who a meeting has reached, send again, Brevo block list
require __DIR__ . '/../lib/documents.php';
require __DIR__ . '/../lib/seattrack.php';
require __DIR__ . '/../lib/structure.php';
require __DIR__ . '/../lib/leadmap.php';
require __DIR__ . '/../lib/rooms.php';        // v109.47: region group chats and forums      // v109.46: the leadership map, seat links, leader files and the leaderboard
require __DIR__ . '/../lib/journey.php';
require __DIR__ . '/../lib/comms.php';
require __DIR__ . '/../lib/amend.php';
require __DIR__ . '/../lib/handoff.php';
require __DIR__ . '/../lib/staff.php';
require __DIR__ . '/../lib/staffadmin.php';
require __DIR__ . '/../lib/staff_roles.php';
require __DIR__ . '/../lib/staffchat.php';      // v109.138: HQ staff chat, calls, files and profiles
require __DIR__ . '/../lib/outreach.php'; require __DIR__ . '/../lib/friends.php'; require __DIR__ . '/../lib/support.php';      // v109.141: Help and support      // v109.140: Friends of WODDI
//       // v109.138: partner outreach emails with tracking
require_once __DIR__ . '/../lib/mne.php';            // v109.138: the M&E dashboard and leader learning    // v109.136: the approved HQ staff roles, their areas, reporting line and work
require __DIR__ . '/../lib/people.php'; require __DIR__ . '/../lib/liveqa.php';      // v109.144: the public Live Q&A page for meetings      // v109.142: referrals and resignations (after mne.php: it counts leaders with mne_base())
require __DIR__ . '/../lib/opsfw.php';
require __DIR__ . '/../lib/cohortdrive.php';       // v109.109: cohort drive routes and WODDI TV
require __DIR__ . '/../lib/v171.php';
require __DIR__ . '/../lib/access.php';           // v109.80: who has signed in to their dashboard             // v109.71            // v109.68      // v109.65
require __DIR__ . '/../lib/logins.php';
require __DIR__ . '/../lib/envoy_import.php';  // v109.29: state envoys from a register, signing in with their phone      // v109.25: logins for many leaders at once, as a PDF
require __DIR__ . '/../lib/guide.php';
require __DIR__ . '/../lib/ops.php';
require __DIR__ . '/../lib/ai.php';
require __DIR__ . '/../lib/v109.php';
require __DIR__ . '/../lib/legacy.php';
require __DIR__ . '/../lib/courses.php';
require __DIR__ . '/../lib/workcheck.php';
require __DIR__ . '/../lib/calls.php';
require_once __DIR__ . '/../lib/gcalls.php';
require __DIR__ . '/../lib/assistant.php';
require __DIR__ . '/../lib/hqreport_fns.php'; require __DIR__ . '/../lib/hqreport.php';      // v109.105: the HQ Leadership Intelligence Report and the PDF engine
require __DIR__ . '/../lib/tts.php';             // v109.77: WODDI's own voice for Listen and Ask WDOS       // v109.71: the voice and text assistant      // v109.24: group voice calls (calls.php loads it itself for /calls and /calls/ring)
require __DIR__ . '/../lib/team.php';        // v109.24: a leader's team
require __DIR__ . '/../lib/hqwatch.php';     // v109.25: HQ sees everything leaders do
require __DIR__ . '/../lib/system.php';
require __DIR__ . '/../lib/drive.php';       // v109.37: sign-in drive and chapter placement by area      // v109.35: system health and email delivery

fail(404, 'No such WDOS endpoint.', 'not_found');
