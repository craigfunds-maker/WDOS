<?php
/* v109.126 (Azeez, 21 Dec 2026): section 10B (D01 to D08) of the Four-Video Office Execution Checklist, built into WDOS.
 *  D01, D02, D04  registers HQ keeps: country legal profiles, processing inventory, service providers and transfers
 *  D03            separate, versioned choices (consents) at sign-up and in Settings, with history
 *  D05            optional processing off unless HQ switches it on per country, and (for some) only with her own yes
 *  D06            a rights request log with due dates; requests made in WDOS are logged by themselves
 *  D07            two-step sign-in for HQ staff, a record of what HQ staff open, access reviews, an incident register (72 hours)
 *  D08            government request log, election alerts to leaders, a country hold on new sign-ups
 * Nothing here gives legal advice: the registers hold what qualified reviewers confirm. Desk research is marked as such. */

const PRIVACY_NOTICE_VERSION = '2026-12-21';

/** Her optional choices. None is ticked for her; nothing happens until she says yes. */
const PRIV_PURPOSES = [
  'email_tracking' => 'Let WODDI HQ see when I open or use the emails WDOS sends me',
  'reminders' => 'Send me a gentle reminder when I have missed an important announcement or minutes',
  'photo_publication' => 'Use my photograph on my birthday card and celebration messages',
];
/** Processing that is off unless HQ switches it on (for all countries, or one country). [label, her own yes needed] */
const PRIV_FEATURES = [
  'email_tracking' => ['Email open and click tracking', 'email_tracking'],
  'reminders' => ['Gentle reminders for announcements and minutes', 'reminders'],
  'recording' => ['Recording WDOS Live meetings', ''],
  'ai_minutes' => ['AI transcript and minutes of WDOS Live meetings', ''],
];

/* ---------------------------------------------------------------- switches -- */
function priv_switch(string $feature, string $cc = ''): bool {
  static $c = null;
  if ($c === null) { $c = []; try { foreach (rows('SELECT feature, country_code, state FROM privacy_switches') as $r) $c[$r['feature'] . '|' . $r['country_code']] = $r['state'] === 'on'; } catch (PDOException $e) { } }
  $cc = strtoupper($cc);
  if ($cc !== '' && isset($c["$feature|$cc"])) return $c["$feature|$cc"];
  return $c["$feature|"] ?? false;                     // off unless HQ switched it on
}
function priv_switch_set(string $feature, string $cc, string $state, int $by): void {
  if (!isset(PRIV_FEATURES[$feature])) fail(422, 'Unknown setting.', 'feature');
  $cc = strtoupper(preg_replace('/[^A-Za-z]/', '', $cc)); if (strlen($cc) !== 0 && strlen($cc) !== 2) fail(422, 'Choose a country.', 'country');
  if ($state === '') { q('DELETE FROM privacy_switches WHERE feature=? AND country_code=?', [$feature, $cc]); }
  elseif (in_array($state, ['on', 'off'], true)) q('INSERT INTO privacy_switches (feature,country_code,state,updated_by,updated_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE state=VALUES(state), updated_by=VALUES(updated_by), updated_at=VALUES(updated_at)', [$feature, $cc, $state, $by, now()]);
  else fail(422, 'Choose on or off.', 'state');
  log_activity($by, null, 'privacy_switch', PRIV_FEATURES[$feature][0] . ' · ' . ($cc ?: 'all countries') . ' · ' . ($state ?: 'as all countries'));
}

/* ---------------------------------------------------------------- consents -- */
function priv_consent(int $uid, string $purpose): bool {
  $c = &$GLOBALS['wdos_consent_cache']; $c ??= [];          // forgotten as soon as she changes a choice (consent_set)
  if (!array_key_exists("$uid|$purpose", $c)) { try { $c["$uid|$purpose"] = (int) (val('SELECT granted FROM consents WHERE user_id=? AND purpose=? ORDER BY id DESC LIMIT 1', [$uid, $purpose]) ?? 0) === 1; } catch (PDOException $e) { $c["$uid|$purpose"] = false; } }
  return $c["$uid|$purpose"];
}
/** Is this processing allowed for this person: switched on for her country, and (where needed) she said yes. */
function priv_allowed(string $feature, int $uid): bool {
  $cc = ''; try { $cc = (string) (val('SELECT country_code FROM users WHERE id=?', [$uid]) ?? ''); } catch (PDOException $e) { }
  if (!priv_switch($feature, $cc)) return false;
  $need = PRIV_FEATURES[$feature][1] ?? ''; return $need === '' || priv_consent($uid, $need);
}
function consent_set(int $uid, string $purpose, bool $granted, string $source): void {
  $before = priv_consent($uid, $purpose);
  unset($GLOBALS['wdos_consent_cache']["$uid|$purpose"]);
  q('INSERT INTO consents (user_id,purpose,granted,notice_version,lang,source,created_at) VALUES (?,?,?,?,?,?,?)', [$uid, $purpose, $granted ? 1 : 0, PRIVACY_NOTICE_VERSION, mb_substr((string) (val('SELECT lang FROM users WHERE id=?', [$uid]) ?? ''), 0, 5), $source, now()]);
  if ($before && !$granted && isset(PRIV_PURPOSES[$purpose])) priv_rights_log($uid, 'withdrawal', 'done', 'Withdrew: ' . PRIV_PURPOSES[$purpose], 'In WDOS Settings');
}
/** At sign-up: the terms and the privacy notice she accepted (required, separately), and her optional choices (unticked unless she ticked them). */
function consent_signup(int $uid): void {
  try {
    $b = body(); consent_set($uid, 'terms', true, 'signup');
    consent_set($uid, 'privacy_notice', !empty($b['privacy_ack']) || !empty($b['consent']), 'signup');
    $ch = is_array($b['choices'] ?? null) ? $b['choices'] : [];
    foreach (array_keys(PRIV_PURPOSES) as $p) consent_set($uid, $p, !empty($ch[$p]), 'signup');
  } catch (PDOException $e) { error_log('[wdos consent] ' . $e->getMessage()); }       // before migration 074
}
function consent_view(int $uid): array {
  $now = []; foreach (PRIV_PURPOSES as $k => $label) $now[] = ['purpose' => $k, 'label' => $label, 'granted' => priv_consent($uid, $k)];
  $hist = []; try { $hist = rows('SELECT purpose, granted, notice_version, lang, source, created_at FROM consents WHERE user_id=? ORDER BY id DESC LIMIT 60', [$uid]); } catch (PDOException $e) { }
  return ['choices' => $now, 'history' => $hist, 'notice_version' => PRIVACY_NOTICE_VERSION];
}

/* ---------------------------------------------------------------- registers -- */
const PRIV_STATUS = ['UNVERIFIED' => 'Unverified', 'CLEARED' => 'Cleared', 'CONDITIONAL' => 'Conditional', 'HOLD' => 'Hold'];
const PRIV_ACTIVITIES = ['act_recruitment' => 'Recruitment and public advertising', 'act_processing' => 'Processing and transfer of personal data', 'act_appointment' => 'Appointments', 'act_meetings' => 'Local meetings and events', 'act_learning' => 'Learning and certificates', 'act_money' => 'Any financial activity'];
/** Each register: its title, fields [key => [label, type, options]], statuses, and which date makes it due. */
function priv_kinds(): array {
  $act = []; foreach (PRIV_ACTIVITIES as $k => $l) $act[$k] = [$l, 'select', PRIV_STATUS];
  return [
    'country' => ['title' => 'Country legal profiles', 'help' => 'One profile per country (D01, L01, L06). An activity is cleared only with written confirmation from a qualified local reviewer. Hold on recruitment or processing stops new sign-ups from that country.', 'by_country' => true,
      'fields' => ['law' => ['Data protection law', 'text'], 'regulator' => ['Regulator', 'text'], 'controller_role' => ['WODDI\'s role', 'select', ['controller' => 'Controller', 'joint' => 'Joint controller with a local partner', 'unknown' => 'To confirm']],
        'registration' => ['Registration, licence or declaration needed, and its reference', 'text'], 'renewal_on' => ['Renewal date', 'date'], 'dpo_contact' => ['Data protection officer or local representative', 'text'],
        'entity' => ['WODDI entity or local partner', 'text'], 'reviewer' => ['Qualified reviewer (name, firm)', 'text'], 'reviewed_on' => ['Reviewed on', 'date'], 'review_expires' => ['Review expires', 'date']] + $act
        + ['conditions' => ['Conditions to meet before release', 'textarea'], 'transfer_rules' => ['Rules for sending data abroad', 'textarea'], 'evidence' => ['Legal evidence file (where it is kept)', 'text'], 'source' => ['Source and date of the information', 'text'], 'notes' => ['Notes', 'textarea']],
      'statuses' => []],
    'provider' => ['title' => 'Service providers and transfers', 'help' => 'Every service that receives personal data (D04): where it stores and processes it, under what contract, and how data is deleted when WODDI stops using it.',
      'fields' => ['name' => ['Service', 'text'], 'purpose' => ['What it does for WDOS', 'text'], 'data_types' => ['Personal data it receives', 'textarea'], 'storage_countries' => ['Countries where data is stored or processed', 'text'],
        'role' => ['Its role', 'select', ['processor' => 'Processor (works for WODDI)', 'controller' => 'Independent controller', 'unknown' => 'To confirm']], 'transfer_basis' => ['Transfer basis (contract clauses, adequacy, consent)', 'text'],
        'contract_ref' => ['Data protection agreement or terms', 'text'], 'deletion_terms' => ['How data is deleted at the end', 'text'], 'reviewed_on' => ['Reviewed on', 'date'], 'notes' => ['Notes', 'textarea']],
      'statuses' => ['unverified' => 'Unverified', 'verified' => 'Verified', 'hold' => 'Hold', 'ended' => 'No longer used']],
    'processing' => ['title' => 'Processing inventory', 'help' => 'What WDOS does with personal data and why (D02): purpose, fields, legal basis, sensitivity, who sees it and how long it is kept.',
      'fields' => ['activity' => ['Activity', 'text'], 'purpose' => ['Purpose', 'textarea'], 'fields' => ['Personal data used', 'textarea'],
        'lawful_basis' => ['Legal basis', 'select', ['legitimate_interest' => 'Legitimate interest', 'consent' => 'Consent', 'contract' => 'Membership she asked for', 'legal_obligation' => 'Legal duty', 'vital_interest' => 'Protecting life or safety', 'mixed' => 'Several (see notes)']],
        'sensitivity' => ['Sensitivity', 'select', ['ordinary' => 'Ordinary', 'sensitive' => 'Sensitive (needs specific clearance)']], 'access' => ['Who can see it', 'text'], 'retention' => ['How long it is kept', 'text'],
        'dpia' => ['Impact assessment', 'select', ['not_needed' => 'Not needed', 'needed' => 'Needed', 'done' => 'Done']], 'notes' => ['Notes', 'textarea']],
      'statuses' => []],
    'rights' => ['title' => 'Privacy requests', 'help' => 'Every request about personal data (D06), with the date it is due, how her identity was checked, and proof of the answer. Requests made inside WDOS are logged by themselves.', 'due_days' => 30,
      'fields' => ['person' => ['Person', 'text'], 'email' => ['Email or phone', 'text'], 'request' => ['Request', 'select', ['access' => 'Copy of her data', 'correction' => 'Correction', 'deletion' => 'Deletion', 'objection' => 'Objection', 'withdrawal' => 'Withdrawing consent', 'portability' => 'Data in a file to take elsewhere', 'review' => 'A person to review an automatic decision', 'other' => 'Other']],
        'received_on' => ['Received on', 'date'], 'channel' => ['How it came', 'text'], 'identity_check' => ['How her identity was checked', 'text'], 'details' => ['What she asked', 'textarea'], 'outcome' => ['Answer given (proof)', 'textarea'], 'responded_on' => ['Answered on', 'date']],
      'statuses' => ['open' => 'Open', 'done' => 'Answered', 'refused' => 'Refused (reason in the answer)']],
    'incident' => ['title' => 'Incidents and data breaches', 'help' => 'Any breach or suspected breach (D07). WDOS counts 72 hours from discovery for the regulator, and warns HQ before the deadline.', 'due_hours' => 72,
      'fields' => ['title' => ['What happened (short)', 'text'], 'discovered_at' => ['Discovered at (date and time)', 'datetime'], 'countries' => ['Countries affected', 'text'], 'people_affected' => ['People affected (number)', 'number'],
        'facts' => ['Facts and data involved', 'textarea'], 'severity' => ['Severity', 'select', ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']], 'risk' => ['Risk to people\'s rights', 'select', ['unlikely' => 'Unlikely', 'risk' => 'A risk', 'high' => 'A high risk']],
        'actions' => ['Actions taken', 'textarea'], 'regulator_notified_at' => ['Regulator told at', 'datetime'], 'regulator_ref' => ['Regulator reference', 'text'], 'people_notified_at' => ['People told at', 'datetime'], 'owner' => ['Owner', 'text']],
      'statuses' => ['open' => 'Open', 'contained' => 'Contained', 'closed' => 'Closed']],
    'govreq' => ['title' => 'Government requests', 'help' => 'Any demand from an authority for member data (D08): who asked, on what legal basis, HQ\'s review, and what was disclosed. Nothing is disclosed without HQ review.',
      'fields' => ['authority' => ['Authority', 'text'], 'received_on' => ['Received on', 'date'], 'legal_basis' => ['Legal basis given', 'text'], 'data_requested' => ['Data requested', 'textarea'], 'people_concerned' => ['People concerned', 'text'],
        'reviewer' => ['HQ reviewer', 'text'], 'decision' => ['Decision', 'select', ['pending' => 'Pending', 'refused' => 'Refused', 'partial' => 'Partly disclosed', 'disclosed' => 'Disclosed']], 'disclosed' => ['What was disclosed', 'textarea'], 'responded_on' => ['Answered on', 'date'], 'notes' => ['Notes', 'textarea']],
      'statuses' => ['open' => 'Open', 'closed' => 'Closed']],
    'election' => ['title' => 'Elections', 'help' => 'National elections (D08). Fourteen days before, WDOS reminds that country\'s leaders that WGMN and WNNN activities stay non-partisan.', 'by_country' => true, 'many_per_country' => true,
      'fields' => ['name' => ['Election', 'text'], 'held_on' => ['Date', 'date'], 'notes' => ['Notes', 'textarea']], 'statuses' => []],
    'access_review' => ['title' => 'Staff access reviews', 'help' => 'A super administrator checks every HQ login\'s areas and two-step sign-in at least every 90 days (D07).',
      'fields' => ['findings' => ['What was checked and changed', 'textarea']], 'statuses' => []],
  ];
}
function priv_kind(string $kind): array { $k = priv_kinds(); if (!isset($k[$kind])) fail(404, 'Unknown register.', 'not_found'); return $k[$kind]; }
function priv_item(array $r): array { $d = json_decode((string) $r['data'], true) ?: []; return ['id' => (int) $r['id'], 'kind' => $r['kind'], 'country_code' => $r['country_code'], 'user_id' => $r['user_id'] ? (int) $r['user_id'] : null, 'status' => $r['status'], 'due_at' => $r['due_at'], 'done_at' => $r['done_at'], 'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'], 'data' => $d]; }
function priv_list(string $kind): array { priv_kind($kind); return array_map('priv_item', rows('SELECT * FROM privacy_register WHERE kind=? ORDER BY ' . ($kind === 'country' ? 'country_code' : 'id DESC') . ' LIMIT 2000', [$kind])); }
/** Clean the posted fields against the register's own definition. Nothing else is stored. */
function priv_clean(array $def, array $in): array {
  $out = [];
  foreach ($def['fields'] as $k => $f) {
    $v = $in[$k] ?? ''; if (!is_scalar($v)) $v = '';
    $v = trim((string) $v); $t = $f[1];
    if ($t === 'select') { if ($v !== '' && !isset($f[2][$v])) fail(422, 'Choose one of the options for: ' . $f[0], $k); }
    elseif ($t === 'date') { if ($v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) fail(422, 'Use a date for: ' . $f[0], $k); }
    elseif ($t === 'datetime') { if ($v !== '') { $ts = strtotime($v); if ($ts === false) fail(422, 'Use a date and time for: ' . $f[0], $k); $v = gmdate('Y-m-d H:i', $ts); } }
    elseif ($t === 'number') { $v = $v === '' ? '' : (string) max(0, (int) $v); }
    else $v = mb_substr($v, 0, $t === 'textarea' ? 4000 : 300);
    $out[$k] = $v;
  }
  return $out;
}
function priv_save(string $kind, array $me, array $in): array {
  $def = priv_kind($kind); $id = (int) ($in['id'] ?? 0);
  $cc = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($in['country_code'] ?? '')));
  if (!empty($def['by_country']) && strlen($cc) !== 2) fail(422, 'Choose the country.', 'country');
  if (strlen($cc) !== 2) $cc = '';
  $data = priv_clean($def, is_array($in['data'] ?? null) ? $in['data'] : []);
  $status = (string) ($in['status'] ?? ''); if ($def['statuses'] && !isset($def['statuses'][$status])) $status = (string) array_key_first($def['statuses']);
  // when it is due
  $due = null;
  if (!empty($def['due_days'])) { $from = $data['received_on'] ?: gmdate('Y-m-d'); $due = gmdate('Y-m-d H:i:s', strtotime($from . ' UTC') + $def['due_days'] * 86400); }
  if (!empty($def['due_hours']) && $data['discovered_at'] !== '') $due = gmdate('Y-m-d H:i:s', strtotime($data['discovered_at'] . ' UTC') + $def['due_hours'] * 3600);
  if ($kind === 'election' && $data['held_on'] !== '') $due = $data['held_on'] . ' 00:00:00';
  $done = in_array($status, ['done', 'refused', 'closed'], true) ? now() : null;
  if ($kind === 'incident' && $data['regulator_notified_at'] !== '') $done = $done ?? now();
  if ($id) {
    $old = row('SELECT * FROM privacy_register WHERE id=? AND kind=?', [$id, $kind]); if (!$old) fail(404, 'That entry was not found.', 'not_found');
    q('UPDATE privacy_register SET country_code=?, data=?, status=?, due_at=?, done_at=COALESCE(?, IF(? IN (\'done\',\'refused\',\'closed\'), done_at, NULL)), updated_by=?, updated_at=? WHERE id=?',
      [$cc, json_encode($data, JSON_UNESCAPED_UNICODE), $status, $due, $done, $status, (int) $me['id'], now(), $id]);
  } else {
    if (!empty($def['by_country']) && empty($def['many_per_country']) && val('SELECT 1 FROM privacy_register WHERE kind=? AND country_code=?', [$kind, $cc])) fail(409, 'This country already has a profile. Open it to change it.', 'exists');
    $id = ins('INSERT INTO privacy_register (kind,country_code,user_id,data,status,due_at,done_at,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      [$kind, $cc, isset($in['user_id']) ? (int) $in['user_id'] : null, json_encode($data, JSON_UNESCAPED_UNICODE), $status, $due, $done, (int) $me['id'], now(), (int) $me['id'], now()]);
    if ($kind === 'incident') notify_hq('account', 'A data incident was logged', ($data['title'] ?: 'Incident') . '. The regulator deadline is ' . ($due ? gmdate('j M Y H:i', strtotime($due . ' UTC')) . ' GMT' : 'not set until the discovery time is entered') . '.', '#/hq/privacy/incident');
  }
  log_activity((int) $me['id'], null, 'privacy_register', $def['title'] . ' #' . $id);
  return priv_item(row('SELECT * FROM privacy_register WHERE id=?', [$id]));
}
/** A request she made inside WDOS, logged by itself. */
function priv_rights_log(int $uid, string $request, string $status, string $details, string $channel): void {
  try {
    $u = row('SELECT first_name, last_name, member_no, country_code FROM users WHERE id=?', [$uid]); if (!$u) return;
    $data = ['person' => trim($u['first_name'] . ' ' . $u['last_name']) . ($u['member_no'] ? ' (' . $u['member_no'] . ')' : ''), 'email' => '', 'request' => $request, 'received_on' => gmdate('Y-m-d'), 'channel' => $channel,
      'identity_check' => 'Signed in to her own WDOS account', 'details' => mb_substr($details, 0, 4000), 'outcome' => $status === 'done' ? 'Done by WDOS at her request' : '', 'responded_on' => $status === 'done' ? gmdate('Y-m-d') : ''];
    ins('INSERT INTO privacy_register (kind,country_code,user_id,data,status,due_at,done_at,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      ['rights', (string) ($u['country_code'] ?? ''), $uid, json_encode($data, JSON_UNESCAPED_UNICODE), $status, gmdate('Y-m-d H:i:s', time() + 30 * 86400), $status === 'done' ? now() : null, $uid, now(), $uid, now()]);
  } catch (PDOException $e) { error_log('[wdos rights log] ' . $e->getMessage()); }
}
/** When her personal data is erased, the requests that name her keep what happened, not her name. */
function priv_rights_anonymise(int $uid): void {
  try { foreach (rows("SELECT id, data FROM privacy_register WHERE kind='rights' AND user_id=?", [$uid]) as $r) { $d = json_decode((string) $r['data'], true) ?: []; $d['person'] = 'Deleted member'; $d['email'] = ''; q('UPDATE privacy_register SET data=? WHERE id=?', [json_encode($d, JSON_UNESCAPED_UNICODE), (int) $r['id']]); } } catch (PDOException $e) { }
}
/** Is a country on hold for an activity (set by HQ in its legal profile). Unverified is not a hold: HQ decides that. */
function priv_country_hold(string $cc, string $activity): bool {
  if ($cc === '') return false;
  try { $d = val("SELECT data FROM privacy_register WHERE kind='country' AND country_code=?", [strtoupper($cc)]); } catch (PDOException $e) { return false; }
  if (!$d) return false; $d = json_decode((string) $d, true) ?: []; return ($d[$activity] ?? '') === 'HOLD';
}
function priv_signup_gate(string $cc): void {
  if (priv_country_hold($cc, 'act_recruitment') || priv_country_hold($cc, 'act_processing'))
    fail(403, 'WDOS is not yet open for new members in this country. WODDI will announce when it opens.', 'country_hold');
}

/* ---------------------------------------------------------------- first entries (desk research, not confirmed) -- */
function priv_seed(int $by): void {
  if (val("SELECT 1 FROM privacy_register WHERE kind IN ('country','provider','processing') LIMIT 1")) return;
  $src = 'Desk research: Law Lab Africa landscape tracker (6 Dec 2026) and the global expansion research agenda (20 Dec 2026). Not confirmed by a qualified reviewer.';
  $c = [
    'NG' => ['Nigeria Data Protection Act 2023 and GAID 2025', 'Nigeria Data Protection Commission (NDPC)'], 'BJ' => ['Digital Code (Law 2017-20), Book 5', 'APDP'], 'BW' => ['Data Protection Act 2024', 'Information and Data Protection Commission'],
    'BF' => ['Law 001-2021/AN', 'CIL'], 'BI' => ['Law 1/03 of 10 March 2026', 'Authority not yet set up'], 'CM' => ['Law 2024/017', 'Personal Data Protection Authority (awaited)'], 'CF' => ['Law 24.001 of January 2024', 'Authority not yet set up'],
    'TD' => ['Law 007/PR/2015', 'ANSICE'], 'CD' => ['Digital Code (Ordinance-Law 23/010, 2023)', 'APD (ARPTC acting)'], 'GH' => ['Data Protection Act 2012 (Act 843)', 'Data Protection Commission'], 'GN' => ['Law L/2016/037/AN', 'Authority never set up; ARPT nearby'],
    'GW' => ['No data protection law', 'None'], 'KE' => ['Data Protection Act 2019 and 2021 Regulations', 'Office of the Data Protection Commissioner (ODPC)'], 'MG' => ['Law 2014-038 and Decree 2023-1541', 'CMIL (being set up)'],
    'MW' => ['Data Protection Act 2024', 'Malawi Data Protection Authority (MACRA)'], 'ML' => ['Law 2013-015, amended 2017', 'APDP'], 'NA' => ['Data Protection Bill (2025)', 'None yet'], 'NE' => ['Law 2022-59, as amended', 'HAPDP'],
    'SN' => ['Law 2008-12', 'CDP'], 'SL' => ['Data Protection and Right to Access Information Bill', 'None yet'], 'TG' => ['Law 2019-014', 'IPDCP'], 'UG' => ['Data Protection and Privacy Act 2019', 'Personal Data Protection Office'],
    'ZM' => ['Data Protection Act 3 of 2021', 'Data Protection Commissioner'], 'ZW' => ['Cyber and Data Protection Act 2021 and SI 155/2024', 'POTRAZ'],
  ];
  foreach ($c as $cc => [$law, $reg]) {
    $d = ['law' => $law, 'regulator' => $reg, 'controller_role' => 'unknown', 'source' => $src, 'notes' => in_array($cc, ['BF', 'ML', 'NE'], true) ? 'Civic-space and security review needed before any activity (associations suspended or dissolved in 2025 and 2026).' : ''];
    foreach (array_keys(PRIV_ACTIVITIES) as $a) $d[$a] = 'UNVERIFIED';
    ins('INSERT INTO privacy_register (kind,country_code,data,status,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?)', ['country', $cc, json_encode($d, JSON_UNESCAPED_UNICODE), '', $by, now(), $by, now()]);
  }
  $p = [
    ['QServers', 'Hosting and database for woddicrm.org', 'Everything WDOS keeps', 'To confirm with QServers'],
    ['Render and TiDB Cloud', 'Hosting and database used while WDOS was tested', 'Test and imported records', 'To confirm; delete the data now that WDOS runs on QServers'],
    ['Brevo', 'Sends WDOS emails', 'Name, email address, email content', 'To confirm with Brevo'],
    ['Google (sign-in)', 'Continue with Google', 'Name and email address', 'To confirm'],
    ['Browser notification services (Google, Apple, Microsoft, Mozilla)', 'Phone notifications', 'Notification text and a device address', 'To confirm'],
    ['Jitsi community server (meet.vpsfree.cz) or 8x8 JaaS', 'Video meetings', 'Sound, picture and names during the call', 'To confirm'],
    ['Cloudflare Workers AI', 'AI writing help, translation, captions, minutes', 'Text and meeting sound; names in translations and minutes', 'To confirm'],
    ['Hugging Face, Groq, Google Gemini', 'AI when Cloudflare is not available', 'As Cloudflare Workers AI', 'To confirm'],
    ['Supabase and Netlify (the earlier WDOS)', 'Earlier WDOS, no longer used for new work', 'Earlier member and leader records', 'To confirm; delete or return the data'],
    ['Walex Biz Nigeria Limited', 'Vendor for earlier digital work (engagement ending)', 'Any WODDI data they hold', 'To confirm; get written confirmation of deletion'],
  ];
  foreach ($p as [$n, $what, $data, $where]) ins('INSERT INTO privacy_register (kind,data,status,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?)',
    ['provider', json_encode(['name' => $n, 'purpose' => $what, 'data_types' => $data, 'storage_countries' => $where, 'role' => 'unknown'], JSON_UNESCAPED_UNICODE), 'unverified', $by, now(), $by, now()]);
  $r = [
    ['Membership registration (V02)', 'Create her membership and place her in a chapter', 'Name, email, phone, date of birth, network, country, state, local area, community, language', 'contract', 'While a member; 24 months after closing'],
    ['Leadership expressions of interest (V03, V04) and leader commitment (V01)', 'Consider her for a leadership role; record her commitment', 'Form answers, role sought, location', 'legitimate_interest', 'While a member; applicants never appointed: to decide'],
    ['Appointments and seats', 'Run the leadership structure', 'Role, area, dates, who appointed', 'legitimate_interest', 'Kept as history; name removed on erasure'],
    ['Reports, tasks and photos', 'Leaders report work; HQ assigns work', 'Report text, figures, photos, documents', 'legitimate_interest', 'Kept as history; name removed on erasure'],
    ['WDOS Live meetings, recordings and AI minutes', 'Hold meetings and keep an accurate record', 'Sound, picture, names, attendance, minutes', 'legitimate_interest', 'As long as HQ needs them; recording only where switched on'],
    ['Announcements, email tracking and reminders', 'Make sure important messages reach leaders', 'Delivery, opened, clicked, video watched, answers', 'consent', 'Tracking 24 months; only with her yes'],
    ['Learning and certificates', 'Courses and certificates', 'Progress, answers, certificates', 'contract', 'While a member'],
    ['Referrals and WODDI Envoys', 'Know who invited whom, and support envoys', 'Who referred her, her early progress', 'legitimate_interest', 'While a member'],
    ['Safeguarding cases', 'Protect people from harm', 'Reports, people concerned, actions', 'vital_interest', 'As long as needed to protect people and meet legal duties'],
    ['Sign-in and security records', 'Keep WDOS safe', 'Sign-ins, internet address, devices, staff actions and views', 'legitimate_interest', 'Sessions 30 days; staff records kept for audit'],
  ];
  foreach ($r as [$a, $pu, $f, $lb, $ret]) ins('INSERT INTO privacy_register (kind,data,status,created_by,created_at,updated_by,updated_at) VALUES (?,?,?,?,?,?,?)',
    ['processing', json_encode(['activity' => $a, 'purpose' => $pu, 'fields' => $f, 'lawful_basis' => $lb, 'sensitivity' => $a === 'Safeguarding cases' ? 'sensitive' : 'ordinary', 'access' => 'By role and area, checked by the server', 'retention' => $ret, 'dpia' => 'needed'], JSON_UNESCAPED_UNICODE), '', $by, now(), $by, now()]);
}

/* ---------------------------------------------------------------- the timer -- */
function priv_automations(array &$done): void {
  try {
    // incidents: warn HQ 24 hours before the 72-hour regulator deadline (once)
    foreach (rows("SELECT * FROM privacy_register WHERE kind='incident' AND status<>'closed' AND done_at IS NULL AND due_at IS NOT NULL AND due_at<? AND alerted_at IS NULL", [gmdate('Y-m-d H:i:s', time() + 24 * 3600)]) as $r) {
      $d = json_decode((string) $r['data'], true) ?: [];
      notify_hq('account', 'Data incident: the regulator deadline is near', ($d['title'] ?? 'Incident') . '. Deadline ' . gmdate('j M Y H:i', strtotime($r['due_at'] . ' UTC')) . ' GMT. Record when the regulator was told.', '#/hq/privacy/incident');
      q('UPDATE privacy_register SET alerted_at=? WHERE id=?', [now(), (int) $r['id']]); $done['incident_alerts'] = ($done['incident_alerts'] ?? 0) + 1;
    }
    // privacy requests: warn HQ five days before they are due (once)
    foreach (rows("SELECT * FROM privacy_register WHERE kind='rights' AND status='open' AND due_at IS NOT NULL AND due_at<? AND alerted_at IS NULL", [gmdate('Y-m-d H:i:s', time() + 5 * 86400)]) as $r) {
      notify_hq('account', 'A privacy request is due soon', 'Answer it by ' . gmdate('j M Y', strtotime($r['due_at'] . ' UTC')) . '.', '#/hq/privacy/rights');
      q('UPDATE privacy_register SET alerted_at=? WHERE id=?', [now(), (int) $r['id']]);
    }
    // elections: fourteen days before, that country's leaders are reminded to keep activities non-partisan (once)
    foreach (rows("SELECT * FROM privacy_register WHERE kind='election' AND due_at IS NOT NULL AND due_at BETWEEN ? AND ? AND alerted_at IS NULL", [gmdate('Y-m-d 00:00:00'), gmdate('Y-m-d 23:59:59', time() + 14 * 86400)]) as $r) {
      $d = json_decode((string) $r['data'], true) ?: []; $cc = (string) $r['country_code'];
      $n = notify_many("EXISTS (SELECT 1 FROM seats s JOIN org_units o ON o.id=s.org_unit_id WHERE s.user_id=u.id AND s.ends_at IS NULL AND o.country_code=?)", [$cc], 'announcement',
        'Election period: ' . ($d['name'] ?? 'national election') . ' on ' . gmdate('j M Y', strtotime($r['due_at'] . ' UTC')),
        'WGMN and WNNN are non-partisan. Until the election is over, do not hold or join political activities as a WODDI leader, do not use WODDI names or materials in campaigns, and check with WODDI HQ before any public event.', '#/');
      q('UPDATE privacy_register SET alerted_at=? WHERE id=?', [now(), (int) $r['id']]); $done['election_alerts'] = ($done['election_alerts'] ?? 0) + $n;
    }
  } catch (PDOException $e) { return; }        // before migration 074
  // staff access review: remind super administrators when the last one is more than 90 days old (at most once a month)
  $r = cron_once('access_review_check', function () {
    $last = val("SELECT MAX(created_at) FROM privacy_register WHERE kind='access_review'");
    if ($last && strtotime($last . ' UTC') > time() - 90 * 86400) return 'up to date';
    $flag = (string) (val("SELECT v FROM app_settings WHERE k='access_review_nudged'") ?? '');
    if ($flag !== '' && strtotime($flag . ' UTC') > time() - 30 * 86400) return 'reminded recently';
    notify_many("u.role='super_admin'", [], 'account', 'Staff access review is due', 'Check every HQ login\'s areas and two-step sign-in, then record the review under Data protection.', '#/hq/privacy/access_review');
    q("DELETE FROM app_settings WHERE k='access_review_nudged'"); q("INSERT INTO app_settings (k,v) VALUES ('access_review_nudged',?)", [now()]);
    return 'reminded';
  });
  if ($r !== null) $done['access_review'] = $r;
}

/* ---------------------------------------------------------------- what HQ staff open (D07) -- */
const PRIV_VIEW_PATHS = '#^/hq/(members/\d+(/.*)?|leaders/\d+.*|cases/\d+.*|privacy/(rights|incident|govreq).*|engagement/[a-z]+/\d+/people\.csv|.*\.(csv|pdf)|.*export.*)$#';
function priv_view_log(string $method, string $path): void {
  if ($method !== 'GET' || !preg_match(PRIV_VIEW_PATHS, $path)) return;
  try { $u = current_user(); } catch (Throwable $e) { return; }
  if (!$u || !is_hq($u)) return;
  $uid = (int) $u['id']; $ip = mb_substr((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''), 0, 64); $p = mb_substr($path, 0, 255);
  register_shutdown_function(function () use ($uid, $p, $ip) {
    try {
      if (val('SELECT 1 FROM staff_audit WHERE actor_id=? AND path=? AND method=\'GET\' AND created_at>?', [$uid, $p, gmdate('Y-m-d H:i:s', time() - 600)])) return;      // once per 10 minutes
      $what = preg_match('#\.(csv|pdf)$|export#', $p) ? 'Downloaded' : 'Viewed';
      q('INSERT INTO staff_audit (actor_id,method,path,what,status,ip,created_at) VALUES (?,?,?,?,?,?,?)', [$uid, 'GET', $p, $what . ' · ' . (function_exists('sa_what') ? explode(' · ', sa_what('GET', $p))[1] ?? 'WDOS' : 'WDOS'), (int) (http_response_code() ?: 200), $ip, now()]);
    } catch (Throwable $e) { }
  });
}

/* ---------------------------------------------------------------- two-step sign-in for HQ staff (D07) -- */
const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
function b32_encode(string $bin): string { $bits = ''; foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); $out = ''; foreach (str_split($bits, 5) as $ch) $out .= B32[bindec(str_pad($ch, 5, '0'))]; return $out; }
function b32_decode(string $s): string { $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s)); $bits = ''; foreach (str_split($s) as $c) { $i = strpos(B32, $c); if ($i === false) continue; $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT); } $out = ''; foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $out .= chr(bindec($b)); return $out; }
function totp_at(string $secret, int $counter): string {
  $h = hash_hmac('sha1', pack('N*', 0) . pack('N*', $counter), b32_decode($secret), true); $o = ord($h[19]) & 0xf;
  $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
  return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** A six-digit code from her app, within a minute either way. Each code works once. */
function totp_check(array $u, string $code, string $secret): bool {
  $code = preg_replace('/\D/', '', $code); if (strlen($code) !== 6) return false;
  $now = intdiv(time(), 30); $st = json_decode((string) ($u['two_step_codes'] ?? ''), true) ?: []; $last = (int) ($st['last'] ?? 0);
  for ($w = -1; $w <= 1; $w++) if (hash_equals(totp_at($secret, $now + $w), $code) && $now + $w > $last) { $st['last'] = $now + $w; q('UPDATE users SET two_step_codes=? WHERE id=?', [json_encode($st), (int) $u['id']]); return true; }
  return false;
}
/** A one-time backup code (given once when she set it up). */
function backup_check(array $u, string $code): bool {
  $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)); if (strlen($code) !== 10) return false;
  $st = json_decode((string) ($u['two_step_codes'] ?? ''), true) ?: []; $list = $st['backup'] ?? [];
  foreach ($list as $i => $hsh) if (password_verify($code, $hsh)) { unset($list[$i]); $st['backup'] = array_values($list); q('UPDATE users SET two_step_codes=? WHERE id=?', [json_encode($st), (int) $u['id']]); log_activity((int) $u['id'], (int) $u['id'], 'two_step_backup_used', count($st['backup']) . ' backup codes left'); return true; }
  return false;
}
/** What she still has to do after her password or Google: 'verify', 'enrol', or nothing. A fingerprint sign-in is already two-step. */
function two_step_needed(array $u): string {
  if (!is_hq($u)) return '';
  if ((int) ($u['two_step_on'] ?? 0) === 1) return 'verify';
  return (function_exists('policy') ? policy('hq_two_step') : 'optional') === 'required' ? 'enrol' : '';
}
function two_step_session(): ?array { $tok = $_COOKIE[SESSION_COOKIE] ?? ''; if (!$tok) return null; try { return row('SELECT * FROM sessions WHERE token_hash=? AND expires_at>?', [hash('sha256', $tok), now()]); } catch (PDOException $e) { return null; } }
function two_step_mark_done(): void { $tok = $_COOKIE[SESSION_COOKIE] ?? ''; if ($tok) try { q('UPDATE sessions SET mfa_ok=1 WHERE token_hash=?', [hash('sha256', $tok)]); } catch (PDOException $e) { } }
/** The signed-in person waiting at the two-step step (her password or Google was right, the code is still to come). */
function two_step_pending_user(): array {
  $s = two_step_session(); if (!$s) fail(401, 'Please sign in to continue.', 'signed_out');
  $u = row('SELECT * FROM users WHERE id=?', [(int) $s['user_id']]); if (!$u || in_array($u['status'], ['suspended', 'withdrawn', 'deleted'], true)) fail(401, 'Please sign in to continue.', 'signed_out');
  return $u;
}
function two_step_backup_codes(int $uid): array {
  $codes = []; $hashes = []; for ($i = 0; $i < 8; $i++) { $c = strtoupper(substr(b32_encode(random_bytes(8)), 0, 10)); $codes[] = substr($c, 0, 5) . '-' . substr($c, 5); $hashes[] = password_hash($c, PASSWORD_DEFAULT); }
  $st = json_decode((string) (val('SELECT two_step_codes FROM users WHERE id=?', [$uid]) ?? ''), true) ?: []; $st['backup'] = $hashes;
  q('UPDATE users SET two_step_codes=? WHERE id=?', [json_encode($st), $uid]);
  return $codes;
}
