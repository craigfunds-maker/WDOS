<?php
declare(strict_types=1);
/* v109.128 (Azeez, 21 Dec 2026): "we are running 4 ads ... using google form ... such that when they register, we can easily onboard them to
 * WDOS based on their datas". The four Google Forms (made by the script in woddi.org@gmail.com's Drive) feed Forms received:
 *   HQ downloads a response tab as CSV and imports it (HQ > Forms received > Import Google Form responses). Each row becomes an intake,
 *   routed like a WDOS campaign form: network from the form (and checked against her date of birth), country from her answer
 *   (leadership: African Union country = African leadership, otherwise diaspora), the same contact twice counted once, an existing
 *   member marked and linked. Rows from the "wrong network" and "under 18" pages carry no details and are skipped.
 *   Each person then gets a WDOS sign-up link (?i=<token>) that fills in her name, date of birth, email, phone, country, state, district
 *   and community, so she only chooses a password (and, for leadership, her position). When she registers, the intake is linked and
 *   marked Registered by itself. With the leadership activation off (v109.128), choosing a free seat appoints her at once.
 * The column titles are the contract with the Google Forms script: change both together. */

const GF_FORMS = [
  'WGMN_LEAD' => ['WGMN', 'leadership', 'WGMN Leadership: Lead Where You Live'],
  'WGMN_MEMBER' => ['WGMN', 'membership', 'WGMN Membership: No Woman Is Left Out'],
  'WNNN_LEAD' => ['WNNN', 'leadership', 'WNNN Leadership: Your Leadership Starts Here'],
  'WNNN_MEMBER' => ['WNNN', 'membership', 'WNNN Membership: Becoming More, Becoming Ready'],
];
const GF_COLS = [
  'ts' => 'Timestamp', 'age' => 'Your age group', 'first' => 'First name', 'last' => 'Last name (surname)', 'dob' => 'Date of birth', 'email' => 'Email address',
  'phone' => 'Phone number (WhatsApp if you have it), with country code', 'lang' => 'Preferred language', 'country' => ['Country of residence', 'Country where you live'], 'sex' => 'Sex',
  'region' => 'State, region or province', 'district' => 'LGA, district or city', 'community' => ['Community cluster (ward or its equivalent in other countries)', 'Community, town or ward'],
  'level' => 'Leadership level you are applying for', 'place' => 'The place you would lead', 'why' => 'Why do you want to serve as a volunteer leader?',
  'exp' => 'Your leadership, community or volunteer experience', 'hours' => 'Hours you can give each week', 'langs' => 'Languages you speak', 'led' => 'Have you led a group, association or project before?',
  'chapter' => 'Are you already in a WODDI chapter?', 'chapter_name' => 'Name or place of your chapter', 'interests' => 'What interests you most?', 'later' => 'Would you also like to serve as a volunteer leader later?',
  'heard' => 'How did you hear about WODDI?', 'ref' => ['Referred by (name or WODDI referral code)', 'Who referred you? (name or WODDI referral code)'], 'agree' => 'Your agreement',
];
const GF_LANGS = ['Arabic' => 'ar', 'English' => 'en', 'French' => 'fr', 'Portuguese' => 'pt', 'Swahili' => 'sw'];
const GF_HEARD = ['Facebook ad' => 'fb', 'Instagram' => 'ig', 'WhatsApp' => 'wa', 'A WODDI leader or member' => 'leader', 'WODDI website' => 'web', 'Church, mosque or association' => 'partner'];

/** The rows of a CSV text, header first. Accepts the comma or semicolon CSV that Google Sheets and Excel save, quoted line breaks included. */
function gf_csv(string $csv): array {
  $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
  $first = strtok($csv, "\n") ?: ''; $sep = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
  $h = fopen('php://memory', 'r+'); fwrite($h, $csv); rewind($h); $out = [];
  while (($r = fgetcsv($h, 0, $sep, '"', '')) !== false) { if ($r === [null]) continue; $out[] = array_map(fn($x) => trim((string) $x), $r); }
  fclose($h); return $out;
}
/** Google writes dates as the sheet's locale shows them: 4/3/1985, 04/03/1985, 1985-03-04. Day first unless the year leads. */
function gf_date(string $s): ?string {
  $s = trim($s); if ($s === '') return null;
  if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
  elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})#', $s, $m)) { [$a, $b, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]]; if ($a > 12) [$d, $mo] = [$a, $b]; elseif ($b > 12) [$mo, $d] = [$a, $b]; else [$d, $mo] = [$a, $b]; }
  else return null;
  return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
}
function gf_age(string $dob): int { return (int) (new DateTimeImmutable($dob))->diff(new DateTimeImmutable('today'))->y; }
function gf_country(string $name): string {
  static $ix = null; if ($ix === null) { $ix = []; foreach (world_all() as $cc => $w) $ix[mb_strtolower($w['name'])] = $cc; }
  $n = mb_strtolower(trim($name)); if (isset($ix[$n])) return $ix[$n];
  return preg_match('/^[A-Za-z]{2}$/', $name) && isset(world_all()[strtoupper($name)]) ? strtoupper($name) : '';
}

/** Import one response tab. Returns what happened, row by row, without stopping at a bad row. */
function gf_import(array $me, string $formKey, string $csv, bool $invite, bool $test, bool $onboard = false): array {
  if (!isset(GF_FORMS[$formKey])) fail(422, 'Choose which Google Form this file comes from.', 'form');
  [$net, $kind] = GF_FORMS[$formKey];
  $rows = gf_csv($csv); if (count($rows) < 2) fail(422, 'The file has no responses. Download the tab of the form as CSV (File > Download > Comma-separated values) and upload it.', 'csv');
  $head = array_map(fn($x) => mb_strtolower(trim($x)), $rows[0]); $col = [];
  foreach (GF_COLS as $k => $titles) foreach ((array) $titles as $title) { $i = array_search(mb_strtolower($title), $head, true); if ($i !== false) { $col[$k] = $i; break; } }      // 28 Dec 2026: renamed questions keep their old titles here, so older response tabs still import
  $need = $kind === 'leadership' ? ['first', 'last', 'email', 'phone', 'country', 'region', 'district', 'why'] : ['first', 'last', 'email', 'phone', 'country', 'region', 'district'];      // 28 Dec 2026: the chapter questions left the membership forms; WDOS places her in a chapter near her
  $miss = array_values(array_filter($need, fn($k) => !isset($col[$k])));
  // 28 Dec 2026: membership no longer asks about chapters, so each kind is also told apart by the questions only the other kind asks
  $wrong = $kind === 'membership' ? (isset($col['why']) || isset($col['level']) ? 'leadership' : '') : (isset($col['interests']) || isset($col['later']) ? 'membership' : '');
  if ($wrong !== '') fail(422, 'This file is a ' . $wrong . ' form, not the ' . GF_FORMS[$formKey][2] . ' form. Choose the form it comes from and upload it again.', 'columns');
  if ($miss) fail(422, 'This file is not the ' . GF_FORMS[$formKey][2] . ' form, or its questions were renamed. Missing: ' . implode(', ', array_map(fn($k) => '"' . ((array) GF_COLS[$k])[0] . '"', $miss)) . '.', 'columns');
  $res = ['added' => 0, 'updated' => 0, 'existing_members' => 0, 'skipped' => 0, 'invited' => 0, 'onboarded' => 0, 'appointed' => 0, 'hq_places' => 0, 'problems' => []];
  $camp = ['id' => null, 'is_test' => $test ? 1 : 0, 'code' => ''];
  foreach (array_slice($rows, 1) as $n => $r) {
    $line = $n + 2; $v = fn($k) => isset($col[$k]) ? trim((string) ($r[$col[$k]] ?? '')) : '';
    if ($v('first') === '' && $v('email') === '' && $v('phone') === '') { $res['skipped']++; continue; }      // the "wrong network" and "under 18" pages: nothing to keep
    try {
      $email = strtolower($v('email')); if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('email "' . mb_substr($email, 0, 60) . '" is not valid');
      $cc = gf_country($v('country')); if ($cc === '') throw new RuntimeException('country "' . mb_substr($v('country'), 0, 40) . '" is not in the WDOS world list');
      $dob = gf_date($v('dob')); $rowNet = $net; $note = '';
      if ($dob !== null) { $age = gf_age($dob);
        if ($age < 18) { $res['skipped']++; $res['problems'][] = ['line' => $line, 'issue' => 'Under 18 by her date of birth: not imported, nothing kept.']; continue; }
        $byAge = $age >= 30 ? 'WGMN' : 'WNNN'; if ($byAge !== $net) { $rowNet = $byAge; $note = 'Moved to ' . $byAge . ': she is ' . $age . ' by her date of birth.'; } }
      $k2 = $kind === 'membership' ? 'membership' : ((world_all()[$cc]['au'] ?? false) ? 'eoi_africa' : 'eoi_diaspora');
      $name = trim($v('first') . ' ' . $v('last')); if (mb_strlen($name) < 3) throw new RuntimeException('no name');
      $phone = mb_substr($v('phone'), 0, 40); if ($email === '' && strlen(intake_digits($phone)) < 7) throw new RuntimeException('no email and no usable phone');
      $extra = array_filter(['Sex' => $v('sex'), 'Level applied for' => $v('level'), 'Place she would lead' => $v('place'), 'Hours each week' => $v('hours'), 'Led a group before' => $v('led'),
        'Interests' => $v('interests'), 'Would serve as a leader later' => $v('later'), 'Experience' => $v('exp'), 'Agreement' => $v('agree'), 'Sent on Google Forms' => $v('ts')], fn($x) => $x !== '');
      $chap = ['Yes' => 'yes', 'No, please place me in a chapter near me' => 'no', 'I am not sure' => 'unsure'][$v('chapter')] ?? '';
      $key = $email !== '' ? 'e:' . $email : 'p:' . substr(intake_digits($phone), -9); $hash = hash('sha256', $k2 . '|' . $key);
      $data = ['full_name' => mb_substr($name, 0, 160), 'first_name' => mb_substr($v('first'), 0, 80), 'last_name' => mb_substr($v('last'), 0, 80), 'dob' => $dob, 'contact_method' => $email !== '' ? 'email' : 'whatsapp',
        'email' => $email, 'phone' => $phone, 'age_group' => $rowNet === 'WNNN' ? '18-29' : '30+', 'network' => $rowNet, 'network_choice' => $net, 'country_code' => $cc,
        'region' => mb_substr($v('region'), 0, 120), 'district' => mb_substr($v('district'), 0, 120), 'community' => mb_substr($v('community'), 0, 120), 'lang' => GF_LANGS[$v('lang')] ?? 'en',
        'chapter_status' => $chap, 'chapter_name' => mb_substr($v('chapter_name'), 0, 160), 'interest' => $kind === 'leadership' ? gf_interest($v('level')) : '',
        'motivation' => $kind === 'leadership' ? mb_substr($v('why'), 0, 3000) : null, 'capacity' => $kind === 'leadership' ? mb_substr(trim($v('hours') . ($v('exp') !== '' ? "\n" . $v('exp') : '')), 0, 3000) : null,
        'languages' => mb_substr($v('langs'), 0, 190), 'form_key' => $formKey, 'heard' => mb_substr($v('heard'), 0, 80), 'referred_by' => mb_substr($v('ref'), 0, 160), 'extra' => json_encode($extra, JSON_UNESCAPED_UNICODE)];
      $channel = GF_HEARD[$v('heard')] ?? ($v('heard') !== '' ? 'other' : 'fb');
      $have = row('SELECT * FROM intakes WHERE kind=? AND dedupe_hash=?', [$k2, $hash]);
      if ($have) {
        $set = []; $args = []; foreach ($data as $c => $x) { $set[] = "$c=?"; $args[] = $x; }
        q('UPDATE intakes SET ' . implode(',', $set) . ', submissions=submissions+1, updated_at=? WHERE id=?', array_merge($args, [now(), (int) $have['id']]));
        q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,?,?,?)', [(int) $have['id'], now(), (int) $me['id'], (string) $have['status'], 'Google Form row ' . $line . ' imported again; details updated.']);
        $res['updated']++; $id = (int) $have['id']; $status = (string) $have['status'];
      } else {
        $uid = intake_existing_user($email, $phone); $status = $uid ? 'existing_member' : 'received'; $owner = intake_owner($k2, $rowNet);
        $cols = array_keys($data); $vals = array_values($data);
        $id = ins('INSERT INTO intakes (ref,campaign_id,kind,' . implode(',', $cols) . ',notice_version,channel,status,status_at,assigned_to,user_id,dedupe_hash,is_test,created_at,updated_at) VALUES (?,NULL,?,' . implode(',', array_fill(0, count($cols), '?')) . ',?,?,?,?,?,?,?,?,?,?)',
          array_merge([intake_ref(), $k2], $vals, ['google-form', $channel, $status, now(), $owner, $uid, $hash, $test ? 1 : 0, now(), now()]));
        q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,?,?,?)', [$id, now(), (int) $me['id'], $status, trim('Imported from the Google Form ' . GF_FORMS[$formKey][2] . ', row ' . $line . '. ' . $note)]);
        $res[$uid ? 'existing_members' : 'added']++;
        if ($owner) try { notify($owner, 'registration', 'New ' . (CAMP_KINDS[$k2] ?? 'form') . ': ' . country_name($cc) . ' (' . $rowNet . ')', 'Imported from Google Forms. Open it to follow up.', '#/hq/intakes/' . $id); } catch (Throwable $e) { }
      }
      if ($note !== '') $res['problems'][] = ['line' => $line, 'issue' => $note];
      if ($onboard && !$uid && in_array($status, ['received', 'contacted', 'screening', 'shortlisted'], true)) {      // v109.129: straight into WDOS, with the welcome email
        try { $o = intake_onboard($me, $id); } catch (Throwable $e) { $o = ['ok' => false, 'issue' => $e->getMessage()]; }
        if (!empty($o['ok'])) { $res['onboarded']++; if (!empty($o['seat'])) $res['appointed']++; elseif (!empty($o['held']) || ($o['hq'] ?? '') !== '') $res['hq_places']++; }
        else $res['problems'][] = ['line' => $line, 'issue' => 'Not onboarded: ' . ($o['issue'] ?? '')];
      } elseif ($invite && $email !== '' && in_array($status, ['received', 'contacted', 'screening', 'shortlisted'], true)) { try { intake_invite($me, $id, false); $res['invited']++; } catch (Throwable $e) { $res['problems'][] = ['line' => $line, 'issue' => 'Sign-up link not sent: ' . $e->getMessage()]; } }
    } catch (RuntimeException $e) { $res['problems'][] = ['line' => $line, 'issue' => 'Not imported: ' . $e->getMessage() . '.']; }
  }
  log_activity((int) $me['id'], null, 'gform_import', $formKey . ': ' . json_encode(array_diff_key($res, ['problems' => 1])));
  if ($res['invited'] || $res['onboarded']) after_response(function () { mail_drain(40); push_drain(20); });
  return $res;
}
function gf_interest(string $level): string {
  $l = mb_strtolower($level);
  return str_starts_with($l, 'country') ? 'country_lead' : (str_starts_with($l, 'state') ? 'state_lead' : (preg_match('/^(lga|community|chapter)/', $l) ? 'local_lead' : 'other'));
}

/* ---- the sign-up link that fills in her details ---- */
function intake_token(int $id): string {
  $t = (string) (val('SELECT invite_token FROM intakes WHERE id=?', [$id]) ?? '');
  if ($t === '') { $t = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '='); q('UPDATE intakes SET invite_token=? WHERE id=?', [$t, $id]); }
  return $t;
}
/** What her sign-up form is filled with. Only while the link is unused and less than 90 days old. */
function intake_prefill(string $token): array {
  if (!preg_match('/^[A-Za-z0-9_-]{20,48}$/', $token)) fail(404, 'This link is not valid. Register with the form instead.', 'not_found');
  $r = row("SELECT * FROM intakes WHERE invite_token=? AND user_id IS NULL AND updated_at > ?", [$token, gmdate('Y-m-d H:i:s', time() - 90 * 86400)]);
  if (!$r) fail(404, 'This link has expired or was already used. Register with the form instead, or sign in if you already have an account.', 'not_found');
  $parts = explode(' ', trim((string) $r['full_name']), 2);
  return ['network' => $r['network'], 'lead' => $r['kind'] !== 'membership', 'first_name' => $r['first_name'] !== '' ? $r['first_name'] : $parts[0], 'last_name' => $r['last_name'] !== '' ? $r['last_name'] : ($parts[1] ?? ''),
    'dob' => (string) ($r['dob'] ?? ''), 'email' => $r['email'], 'contact' => $r['phone'], 'country_id' => (int) (val("SELECT id FROM org_units WHERE level='country' AND country_code=?", [$r['country_code']]) ?? 0),
    'state' => $r['region'], 'lga' => $r['district'], 'community' => $r['community'], 'ward' => $r['chapter_status'] === 'yes' ? $r['chapter_name'] : '', 'lang' => $r['lang'], 'source' => $r['channel'] === 'fb' || $r['channel'] === 'ig' ? 'social' : ''];
}
/** She registered through her link: the intake is linked to her account and marked Registered. Never blocks the sign-up. */
function intake_link_signup(int $uid, string $token): void {
  if (!preg_match('/^[A-Za-z0-9_-]{20,48}$/', $token)) return;
  try {
    $r = row('SELECT * FROM intakes WHERE invite_token=? AND user_id IS NULL', [$token]); if (!$r) return;
    q("UPDATE intakes SET user_id=?, invite_token=NULL, status='registered', status_at=?, updated_at=? WHERE id=?", [$uid, now(), now(), (int) $r['id']]);
    q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,NULL,?,?)', [(int) $r['id'], now(), 'registered', 'She created her WDOS account from her sign-up link.']);
  } catch (Throwable $e) { error_log('[wdos intake link] ' . $e->getMessage()); }
}
