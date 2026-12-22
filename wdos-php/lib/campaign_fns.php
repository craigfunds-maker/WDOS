<?php
declare(strict_types=1);
/* v109.127 (Azeez, 21 Dec 2026): the Founder's video campaigns (Video packs 2 to 4) and their forms.
 * A campaign is a public page (#/w/<code>, or #/w/<code>/<channel>) with one video and the form that goes with it:
 *   membership   - WDOS Membership Registration (Video 2): name, contact, age group (never a birth date), place, chapter, consent
 *   eoi_africa   - African Leadership Expression of Interest (Video 3): the 55 African Union entries only
 *   eoi_diaspora - Diaspora Leadership Expression of Interest (Video 4): every other country
 *   video        - a video page with no form
 * Each channel (WhatsApp, YouTube, a QR code on a flyer...) has its own link, so HQ sees which channel brings people. What a
 * visitor does is counted only as numbers per day and channel (campaign_stats): no name, no IP address, no cookie.
 * A form sent becomes an intake: a reference, routed to a network by age group (WNNN 18 to 29, WGMN 30 and above), to a country,
 * and to the HQ officer HQ chose for that kind and network. It is acknowledged by email in the language she chose. The same contact
 * sending again updates her intake: it never counts twice. Someone who already has a WDOS account is told, by email only, to sign
 * in (the page says the same thing to everyone, so nobody can find out from it who is a member).
 * An intake is never an appointment and never a verified member: HQ moves it through its stages, each with time, reason and who. */

const CAMP_KINDS = ['video' => 'Video only (no form)', 'membership' => 'Membership Registration Form', 'eoi_africa' => 'African Leadership Expression of Interest', 'eoi_diaspora' => 'Diaspora Leadership Expression of Interest'];
const CAMP_CHANNELS = ['wa' => 'WhatsApp', 'yt' => 'YouTube / WODDI TV', 'fb' => 'Facebook', 'ig' => 'Instagram', 'tt' => 'TikTok', 'x' => 'X (Twitter)', 'li' => 'LinkedIn', 'email' => 'Email', 'sms' => 'Text message', 'qr' => 'QR code (flyer, screen)', 'web' => 'WODDI website', 'partner' => 'Partner or association', 'leader' => 'Shared by a leader', 'direct' => 'Direct (no channel in the link)'];
const CAMP_EVENTS = ['visit', 'play', 'q25', 'q50', 'q75', 'q100', 'captions', 'transcript', 'form_open', 'submit'];
const INTAKE_STEPS = [
  'membership' => ['received' => 'Received', 'existing_member' => 'Already a member (told to sign in)', 'contacted' => 'Contacted', 'invited' => 'Sign-up link sent', 'registered' => 'Registered in WDOS', 'chapter' => 'Linked to a chapter or pool', 'not_eligible' => 'Not eligible', 'withdrawn' => 'Withdrawn', 'duplicate' => 'Duplicate'],
  'eoi' => ['received' => 'Received', 'existing_member' => 'Already in WDOS', 'invited' => 'Sign-up link sent', 'registered' => 'Registered in WDOS', 'screening' => 'Screening', 'clarification' => 'Clarification asked', 'shortlisted' => 'Shortlisted', 'interview' => 'Interview or assessment', 'recommended' => 'Recommended to HQ', 'approved' => 'Approved by HQ', 'appointed' => 'Appointed (induction)', 'reserve' => 'Reserve', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn', 'not_eligible' => 'Not eligible', 'duplicate' => 'Duplicate'],
];
const INTAKE_CLOSED = ['registered', 'chapter', 'appointed', 'declined', 'withdrawn', 'not_eligible', 'duplicate', 'existing_member'];
const INTAKE_INTEREST = ['country_presence' => 'Establishing a country presence', 'country_lead' => 'Country leadership', 'state_lead' => 'State, region or city leadership', 'local_lead' => 'District, community or chapter leadership', 'other' => 'Another volunteer leadership opportunity'];
const CAMP_LANGS = ['ar', 'en', 'fr', 'pt', 'sw'];

function intake_group(string $kind): string { return $kind === 'membership' ? 'membership' : 'eoi'; }
function intake_steps(string $kind): array { return INTAKE_STEPS[intake_group($kind)]; }
function camp_channel(string $c): string { $c = strtolower(preg_replace('/[^a-z]/i', '', $c) ?? ''); return isset(CAMP_CHANNELS[$c]) ? $c : 'direct'; }
function camp_url(array $c, string $channel = ''): string { return app_origin() . '/#/w/' . $c['code'] . ($channel !== '' && $channel !== 'direct' ? '/' . $channel : ''); }
function camp_by_code(string $code, bool $live = true): array {
  $c = row('SELECT * FROM campaigns WHERE code=?', [strtolower($code)]);
  if (!$c || ($live && $c['status'] !== 'live')) fail(404, 'This page is not open. Check the link, or ask the person who shared it.', 'not_found');
  return $c;
}
function camp_get(int $id): array { $c = row('SELECT * FROM campaigns WHERE id=?', [$id]); if (!$c) fail(404, 'That campaign was not found.', 'not_found'); return $c; }

/** Count one thing a visitor did. Numbers only. */
function camp_stat(int $cid, string $channel, string $event, int $n = 1): void {
  if (!in_array($event, CAMP_EVENTS, true)) return;
  q('INSERT INTO campaign_stats (campaign_id,day,channel,event,n) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE n=n+VALUES(n)', [$cid, gmdate('Y-m-d'), camp_channel($channel), $event, $n]);
}

/** The countries a form offers: the African Union entries, or every other country. With whether each network is already there. */
function camp_countries(string $kind): array {
  $all = function_exists('world_all') ? world_all() : []; $pres = function_exists('presence_countries') ? presence_countries() : []; $out = [];
  foreach ($all as $cc => $w) {
    if ($kind === 'eoi_africa' && !$w['au']) continue;
    if ($kind === 'eoi_diaspora' && $w['au']) continue;
    $out[] = ['code' => $cc, 'name' => $w['name'], 'WGMN' => ($pres[$cc]['WGMN'] ?? 0) > 0, 'WNNN' => ($pres[$cc]['WNNN'] ?? 0) > 0];
  }
  usort($out, fn($a, $b) => strcmp($a['name'], $b['name']));
  return $out;
}
function camp_country_ok(string $kind, string $cc): bool {
  $all = function_exists('world_all') ? world_all() : []; if (!isset($all[$cc])) return false;
  return $kind === 'eoi_africa' ? $all[$cc]['au'] : ($kind === 'eoi_diaspora' ? !$all[$cc]['au'] : true);
}

/** What the public page needs. Nothing about any person. */
function camp_public(array $c): array {
  $v = null;
  if ($c['video_id']) {
    $vv = row("SELECT * FROM ann_videos WHERE id=? AND status='ready'", [(int) $c['video_id']]);
    if ($vv) { $base = '/api/public/w/' . $c['code']; $v = ['title' => $vv['title'], 'seconds' => (int) $vv['seconds'], 'stream' => $base . '/stream', 'poster' => (int) $vv['has_poster'] === 1 ? $base . '/poster' : null,
      'captions' => array_column(rows('SELECT DISTINCT lang FROM ann_video_cues WHERE video_id=? ORDER BY lang', [(int) $vv['id']]), 'lang'), 'speech_lang' => $vv['speech_lang']]; }
  }
  return ['code' => $c['code'], 'title' => $c['title'], 'kind' => $c['kind'], 'network' => $c['network'], 'intro' => (string) $c['intro'], 'cta' => $c['cta'], 'video' => $v,
    'countries' => in_array($c['kind'], ['membership', 'eoi_africa', 'eoi_diaspora'], true) ? camp_countries($c['kind']) : [],
    'interest' => INTAKE_INTEREST, 'notice_version' => defined('PRIVACY_NOTICE_VERSION') ? PRIVACY_NOTICE_VERSION : '', 'test' => (int) $c['is_test'] === 1];
}

/* ---- the form ---- */
function intake_digits(string $p): string { return (string) preg_replace('/\D/', '', $p); }
function intake_ref(): string { do { $r = 'WD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7)); } while (val('SELECT 1 FROM intakes WHERE ref=?', [$r])); return $r; }
/** An account with this email or phone already, or null. */
function intake_existing_user(string $email, string $phone): ?int {
  if ($email !== '') { $id = val('SELECT id FROM users WHERE LOWER(email)=? AND status<>\'erased\' LIMIT 1', [strtolower($email)]); if ($id) return (int) $id; }
  $d = intake_digits($phone);
  if (strlen($d) >= 9) { $id = val("SELECT id FROM users WHERE phone<>'' AND RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(phone,'+',''),' ',''),'-',''),'.',''),9)=? LIMIT 1", [substr($d, -9)]); if ($id) return (int) $id; }
  return null;
}
/** Check and save what she sent. Returns the reference, and whether it was an update of an earlier one. */
function intake_submit(array $c, array $b, string $channel): array {
  $kind = (string) $c['kind']; if (!in_array($kind, ['membership', 'eoi_africa', 'eoi_diaspora'], true)) fail(404, 'This page has no form.', 'not_found');
  $s = fn($k, $m = 160) => mb_substr(trim((string) ($b[$k] ?? '')), 0, $m);
  $name = $s('full_name'); if (mb_strlen($name) < 3 || !preg_match('/\pL/u', $name)) fail(422, 'Write your full name.', 'full_name');
  $method = in_array($b['contact_method'] ?? '', ['email', 'phone', 'whatsapp'], true) ? (string) $b['contact_method'] : 'email';
  $email = strtolower($s('email', 190)); $phone = $s('phone', 40);
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'Check your email address.', 'email');
  if ($phone !== '' && strlen(intake_digits($phone)) < 7) fail(422, 'Check your phone number, with the country code.', 'phone');
  if ($method === 'email' && $email === '') fail(422, 'Write your email address, or choose to be contacted by phone.', 'email');
  if ($method !== 'email' && $phone === '') fail(422, 'Write your phone number, with the country code.', 'phone');
  $age = (string) ($b['age_group'] ?? '');
  if ($age === 'under18') fail(422, 'Thank you for your interest. WODDI\'s networks are for women of 18 and above, so we cannot take this form. A parent, guardian or teacher can contact WODDI about programmes for girls.', 'under18');
  if (!in_array($age, ['18-29', '30+'], true)) fail(422, 'Choose your age group.', 'age_group');
  $choice = in_array($b['network'] ?? '', ['WGMN', 'WNNN'], true) ? (string) $b['network'] : 'unsure';
  $net = $age === '18-29' ? 'WNNN' : 'WGMN';     // eligibility decides the network; what she chose is kept beside it
  $cc = strtoupper($s('country', 2)); if (!camp_country_ok($kind, $cc)) fail(422, $kind === 'eoi_africa' ? 'Choose an African country.' : ($kind === 'eoi_diaspora' ? 'Choose the country where you live now.' : 'Choose your country.'), 'country');
  $region = $s('region', 120); if ($region === '') fail(422, $kind === 'eoi_diaspora' ? 'Write your city or region.' : 'Write your state, region or province.', 'region');
  $lang = in_array($b['lang'] ?? '', CAMP_LANGS, true) ? (string) $b['lang'] : 'en';
  $row = ['full_name' => $name, 'contact_method' => $method, 'email' => $email, 'phone' => $phone, 'age_group' => $age, 'network' => $net, 'network_choice' => $choice, 'country_code' => $cc, 'region' => $region,
    'district' => $s('district', 120), 'community' => $s('community', 120), 'lang' => $lang, 'chapter_status' => '', 'chapter_name' => '', 'interest' => '', 'motivation' => null, 'capacity' => null, 'languages' => $s('languages', 190)];
  if ($kind === 'membership') {
    $row['chapter_status'] = in_array($b['chapter_status'] ?? '', ['yes', 'no', 'unsure'], true) ? (string) $b['chapter_status'] : '';
    if ($row['chapter_status'] === '') fail(422, 'Tell us whether you are already in a WODDI chapter.', 'chapter_status');
    $row['chapter_name'] = $row['chapter_status'] === 'yes' ? $s('chapter_name', 160) : '';
    if ($row['district'] === '') fail(422, 'Write your district or local government area.', 'district');
  } else {
    $row['interest'] = isset(INTAKE_INTEREST[$b['interest'] ?? '']) ? (string) $b['interest'] : ''; if ($row['interest'] === '') fail(422, 'Choose the area you are interested in.', 'interest');
    $row['motivation'] = mb_substr(trim((string) ($b['motivation'] ?? '')), 0, 3000); if (mb_strlen($row['motivation']) < 20) fail(422, 'Tell us in a few sentences why you wish to serve and what you bring.', 'motivation');
    $row['capacity'] = mb_substr(trim((string) ($b['capacity'] ?? '')), 0, 3000); if (mb_strlen($row['capacity']) < 5) fail(422, 'Tell us the time and support you can give.', 'capacity');
  }
  if (empty($b['consent_contact'])) fail(422, 'Tick the box to allow WODDI to contact you about this. Without it we cannot follow up.', 'consent_contact');
  if (empty($b['privacy_ack'])) fail(422, 'Please read and accept the privacy notice.', 'privacy_ack');
  $key = $email !== '' ? 'e:' . $email : 'p:' . substr(intake_digits($phone), -9);
  $hash = hash('sha256', $kind . '|' . $key);
  $existingUser = intake_existing_user($email, $phone);
  $now = now(); $nv = defined('PRIVACY_NOTICE_VERSION') ? PRIVACY_NOTICE_VERSION : '';
  $have = row('SELECT * FROM intakes WHERE kind=? AND dedupe_hash=?', [$kind, $hash]);
  if ($have) {      // the same person again: her intake is brought up to date, it does not count twice
    $set = []; $args = [];
    foreach ($row as $k => $v) { $set[] = "$k=?"; $args[] = $v; }
    $args = array_merge($args, [$nv, $now, (int) $have['id']]);
    q('UPDATE intakes SET ' . implode(',', $set) . ', notice_version=?, submissions=submissions+1, updated_at=? WHERE id=?', $args);
    q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,NULL,?,?)', [(int) $have['id'], $now, (string) $have['status'], 'She sent the form again; her details were updated.']);
    camp_stat((int) $c['id'], $channel, 'submit');
    intake_ack($row + ['ref' => $have['ref'], 'kind' => $kind], $c, $existingUser !== null, true);
    return ['ref' => $have['ref'], 'again' => true, 'id' => (int) $have['id']];
  }
  $ref = intake_ref(); $status = $existingUser !== null ? 'existing_member' : 'received';
  $owner = intake_owner($kind, $net);
  $id = ins('INSERT INTO intakes (ref,campaign_id,kind,network,network_choice,age_group,full_name,contact_method,email,phone,country_code,region,district,community,lang,chapter_status,chapter_name,interest,motivation,capacity,languages,notice_version,channel,status,status_at,assigned_to,user_id,dedupe_hash,is_test,created_at,updated_at)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    [$ref, (int) $c['id'], $kind, $net, $choice, $age, $name, $method, $email, $phone, $cc, $region, $row['district'], $row['community'], $lang, $row['chapter_status'], $row['chapter_name'], $row['interest'], $row['motivation'], $row['capacity'], $row['languages'], $nv, camp_channel($channel), $status, $now, $owner, $existingUser, $hash, (int) $c['is_test'], $now, $now]);
  q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,NULL,?,?)', [$id, $now, $status, 'Received through ' . (CAMP_CHANNELS[camp_channel($channel)] ?? 'the page') . ($owner ? '; assigned automatically.' : '.')]);
  camp_stat((int) $c['id'], $channel, 'submit');
  intake_ack($row + ['ref' => $ref, 'kind' => $kind], $c, $existingUser !== null, false);
  if ($owner) { try { notify($owner, 'registration', 'New ' . (CAMP_KINDS[$kind] ?? 'form') . ': ' . country_name($cc) . ' (' . $net . ')', 'Reference ' . $ref . '. Open it to screen and follow up.', '#/hq/intakes/' . $id); } catch (Throwable $e) { /* the queue shows it */ } }
  return ['ref' => $ref, 'again' => false, 'id' => $id];
}
/** The HQ officer chosen for a kind of form and a network (Campaigns > Who follows up). Null: unassigned. */
function intake_owner(string $kind, string $net): ?int {
  $k = 'intake_owner_' . intake_group($kind) . '_' . $net;
  try { $id = (int) (val('SELECT v FROM app_settings WHERE k=?', [$k]) ?? 0); } catch (PDOException $e) { return null; }
  return $id > 0 && val("SELECT 1 FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status='active'", [$id]) ? $id : null;
}

/* ---- acknowledgement, in her language ---- */
const INTAKE_MAIL = [
  'en' => ['subj' => 'WODDI: we received your form', 'dear' => 'Dear %s,', 'thanks' => 'Thank you for completing the %s. Your reference is %s.', 'again' => 'You had already sent this form, so we have updated your details. Your reference stays the same.',
    'next_m' => 'What happens next: the WODDI team for your network and area will contact you about joining, your chapter and your first activity. Sending this form does not yet make you a verified member.',
    'next_e' => 'What happens next: the WODDI team will review your interest for the country and network you chose. If your profile fits an open opportunity, we will contact you for a short conversation. This form is not an appointment.',
    'member' => 'You already have a WDOS account with these details. Sign in to WDOS to see your membership, or use "Forgot your password" on the sign-in page.', 'signin' => 'Sign in to WDOS',
    'privacy' => 'We use your details only to follow up this form. Read how WODDI protects your data:', 'foot' => 'You receive this email because you completed a WODDI form.', 'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network']],
  'fr' => ['subj' => 'WODDI : nous avons reçu votre formulaire', 'dear' => 'Chère %s,', 'thanks' => 'Merci d\'avoir rempli le %s. Votre référence est %s.', 'again' => 'Vous aviez déjà envoyé ce formulaire : nous avons mis vos informations à jour. Votre référence reste la même.',
    'next_m' => 'La suite : l\'équipe WODDI de votre réseau et de votre zone vous contactera pour votre adhésion, votre chapitre et votre première activité. Ce formulaire ne fait pas encore de vous un membre vérifié.',
    'next_e' => 'La suite : l\'équipe WODDI examinera votre intérêt pour le pays et le réseau choisis. Si votre profil correspond à une opportunité ouverte, nous vous contacterons pour un court entretien. Ce formulaire n\'est pas une nomination.',
    'member' => 'Vous avez déjà un compte WDOS avec ces informations. Connectez-vous à WDOS pour voir votre adhésion, ou utilisez « Mot de passe oublié » sur la page de connexion.', 'signin' => 'Se connecter à WDOS',
    'privacy' => 'Nous utilisons vos informations uniquement pour donner suite à ce formulaire. Comment WODDI protège vos données :', 'foot' => 'Vous recevez cet e-mail parce que vous avez rempli un formulaire WODDI.', 'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network']],
  'pt' => ['subj' => 'WODDI: recebemos o seu formulário', 'dear' => 'Cara %s,', 'thanks' => 'Obrigada por preencher o %s. A sua referência é %s.', 'again' => 'Já tinha enviado este formulário, por isso atualizámos os seus dados. A sua referência mantém-se.',
    'next_m' => 'O que acontece a seguir: a equipa WODDI da sua rede e da sua zona vai contactá-la sobre a adesão, o seu capítulo e a sua primeira atividade. Enviar este formulário ainda não a torna membro verificado.',
    'next_e' => 'O que acontece a seguir: a equipa WODDI vai analisar o seu interesse para o país e a rede que escolheu. Se o seu perfil corresponder a uma oportunidade aberta, vamos contactá-la para uma breve conversa. Este formulário não é uma nomeação.',
    'member' => 'Já tem uma conta WDOS com estes dados. Entre no WDOS para ver a sua adesão, ou use "Esqueceu a palavra-passe" na página de entrada.', 'signin' => 'Entrar no WDOS',
    'privacy' => 'Usamos os seus dados apenas para dar seguimento a este formulário. Como a WODDI protege os seus dados:', 'foot' => 'Recebe este e-mail porque preencheu um formulário da WODDI.', 'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network']],
  'ar' => ['subj' => 'WODDI: تلقّينا استمارتك', 'dear' => 'عزيزتي %s،', 'thanks' => 'شكرًا لملء %s. رقمك المرجعي هو %s.', 'again' => 'لقد أرسلتِ هذه الاستمارة من قبل، لذلك حدّثنا بياناتك. يبقى رقمك المرجعي كما هو.',
    'next_m' => 'الخطوة التالية: سيتواصل معك فريق WODDI لشبكتك ومنطقتك بشأن الانضمام وفرعك وأول نشاط لك. إرسال هذه الاستمارة لا يجعلك عضوة موثّقة بعد.',
    'next_e' => 'الخطوة التالية: سيراجع فريق WODDI اهتمامك بالبلد والشبكة اللذين اخترتهما. إذا كان ملفك مناسبًا لفرصة متاحة، سنتواصل معك لمحادثة قصيرة. هذه الاستمارة ليست تعيينًا.',
    'member' => 'لديك حساب في WDOS بهذه البيانات. سجّلي الدخول إلى WDOS لرؤية عضويتك، أو استخدمي «نسيت كلمة المرور» في صفحة الدخول.', 'signin' => 'الدخول إلى WDOS',
    'privacy' => 'نستخدم بياناتك فقط لمتابعة هذه الاستمارة. اقرئي كيف تحمي WODDI بياناتك:', 'foot' => 'تصلك هذه الرسالة لأنك ملأتِ استمارة من WODDI.', 'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network']],
  'sw' => ['subj' => 'WODDI: tumepokea fomu yako', 'dear' => 'Mpendwa %s,', 'thanks' => 'Asante kwa kujaza %s. Namba yako ya kumbukumbu ni %s.', 'again' => 'Ulikuwa umeshatuma fomu hii, kwa hiyo tumesasisha taarifa zako. Namba yako ya kumbukumbu inabaki ile ile.',
    'next_m' => 'Kinachofuata: timu ya WODDI ya mtandao wako na eneo lako itawasiliana nawe kuhusu kujiunga, chapta yako na shughuli yako ya kwanza. Kutuma fomu hii bado hakukufanyi kuwa mwanachama aliyethibitishwa.',
    'next_e' => 'Kinachofuata: timu ya WODDI itapitia nia yako kwa nchi na mtandao uliouchagua. Ikiwa wasifu wako unafaa nafasi iliyo wazi, tutawasiliana nawe kwa mazungumzo mafupi. Fomu hii si uteuzi.',
    'member' => 'Tayari una akaunti ya WDOS yenye taarifa hizi. Ingia kwenye WDOS kuona uanachama wako, au tumia "Umesahau nenosiri" kwenye ukurasa wa kuingia.', 'signin' => 'Ingia kwenye WDOS',
    'privacy' => 'Tunatumia taarifa zako kufuatilia fomu hii tu. Soma jinsi WODDI inavyolinda data yako:', 'foot' => 'Unapokea barua pepe hii kwa sababu ulijaza fomu ya WODDI.', 'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network']],
];
const INTAKE_FORM_NAMES = [
  'membership' => ['en' => 'WODDI Membership Registration Form', 'fr' => 'formulaire d\'adhésion WODDI', 'pt' => 'formulário de adesão WODDI', 'ar' => 'استمارة التسجيل في عضوية WODDI', 'sw' => 'Fomu ya Usajili wa Uanachama wa WODDI'],
  'eoi_africa' => ['en' => 'WODDI African Leadership Expression of Interest Form', 'fr' => 'formulaire de manifestation d\'intérêt pour le leadership WODDI en Afrique', 'pt' => 'formulário de manifestação de interesse na liderança WODDI em África', 'ar' => 'استمارة إبداء الاهتمام بالقيادة في WODDI في أفريقيا', 'sw' => 'Fomu ya Kuonyesha Nia ya Uongozi wa WODDI Afrika'],
  'eoi_diaspora' => ['en' => 'WODDI Diaspora Leadership Expression of Interest Form', 'fr' => 'formulaire de manifestation d\'intérêt pour le leadership WODDI dans la diaspora', 'pt' => 'formulário de manifestação de interesse na liderança WODDI na diáspora', 'ar' => 'استمارة إبداء الاهتمام بالقيادة في WODDI في المهجر', 'sw' => 'Fomu ya Kuonyesha Nia ya Uongozi wa WODDI Ughaibuni'],
];
function intake_ack(array $r, array $c, bool $member, bool $again): void {
  $email = (string) ($r['email'] ?? ''); if ($email === '' || !function_exists('mail_queue')) return;
  $l = in_array($r['lang'] ?? '', CAMP_LANGS, true) ? (string) $r['lang'] : 'en'; $m = INTAKE_MAIL[$l]; $e = fn($s) => htmlspecialchars((string) $s);
  $first = trim(explode(' ', trim((string) $r['full_name']))[0] ?? '');
  $form = INTAKE_FORM_NAMES[$r['kind']][$l] ?? INTAKE_FORM_NAMES[$r['kind']]['en'];
  $p = ['<p>' . $e(sprintf($m['dear'], $first)) . '</p>', '<p>' . $e(sprintf($m['thanks'], $form, $r['ref'])) . '</p>'];
  if ($again) $p[] = '<p>' . $e($m['again']) . '</p>';
  $p[] = '<p><b>' . $e($m['nets'][$r['network']] ?? $r['network']) . '</b> · ' . $e(country_name((string) $r['country_code'])) . '</p>';
  $btn = '';
  if ($member) { $p[] = '<p>' . $e($m['member']) . '</p>'; $btn = '<p style="margin:22px 0"><a href="' . $e(app_origin() . '/#/login') . '" style="background:#D4006A;color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:bold;display:inline-block">' . $e($m['signin']) . '</a></p>'; }
  else $p[] = '<p>' . $e($r['kind'] === 'membership' ? $m['next_m'] : $m['next_e']) . '</p>';
  $p[] = '<p style="font-size:13px;color:#5a4a52">' . $e($m['privacy']) . ' <a href="' . $e(app_origin() . '/privacy?lang=' . $l) . '">' . $e(app_origin() . '/privacy') . '</a></p>';
  $dir = $l === 'ar' ? ' dir="rtl"' : '';
  $html = '<div' . $dir . ' style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#231019">' . (function_exists('mail_logo') ? mail_logo() : '')
    . '<div style="border-top:6px solid #D4006A;border-bottom:3px solid #7CB518;padding:18px 4px">' . implode('', $p) . $btn
    . '<p style="color:#7a6a72;font-size:12.5px;margin-top:26px">' . $e($m['foot']) . ' ' . $e($r['ref']) . '</p></div></div>';
  if (mail_queue($email, (string) $r['full_name'], $m['subj'] . ' (' . $r['ref'] . ')', $html) && function_exists('after_response')) after_response(fn() => mail_drain(6));
}

/* ---- HQ ---- */
function intake_shape(array $r, bool $full = false): array {
  $o = ['id' => (int) $r['id'], 'ref' => $r['ref'], 'kind' => $r['kind'], 'kind_label' => CAMP_KINDS[$r['kind']] ?? $r['kind'], 'network' => $r['network'], 'network_choice' => $r['network_choice'], 'age_group' => $r['age_group'],
    'name' => $r['full_name'], 'country_code' => $r['country_code'], 'country' => country_name((string) $r['country_code']), 'region' => $r['region'], 'district' => $r['district'], 'community' => $r['community'],
    'lang' => $r['lang'], 'interest' => $r['interest'], 'interest_label' => INTAKE_INTEREST[$r['interest']] ?? '', 'chapter_status' => $r['chapter_status'], 'chapter_name' => $r['chapter_name'],
    'channel' => $r['channel'], 'channel_label' => CAMP_CHANNELS[$r['channel']] ?? $r['channel'], 'status' => $r['status'], 'status_label' => intake_steps((string) $r['kind'])[$r['status']] ?? $r['status'], 'status_at' => $r['status_at'],
    'assigned_to' => $r['assigned_to'] !== null ? (int) $r['assigned_to'] : null, 'user_id' => $r['user_id'] !== null ? (int) $r['user_id'] : null, 'submissions' => (int) $r['submissions'], 'test' => (int) $r['is_test'] === 1,
    'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'], 'campaign_id' => $r['campaign_id'] !== null ? (int) $r['campaign_id'] : null,
    'overdue' => !in_array($r['status'], INTAKE_CLOSED, true) && strtotime($r['status_at'] . ' UTC') < time() - 3 * 86400];
  if ($full) $o += ['dob' => (string) ($r['dob'] ?? ''), 'form_key' => (string) ($r['form_key'] ?? ''), 'heard' => (string) ($r['heard'] ?? ''), 'referred_by' => (string) ($r['referred_by'] ?? ''),
    'extra' => json_decode((string) ($r['extra'] ?? ''), true) ?: [], 'link_ready' => ($r['invite_token'] ?? null) !== null];      // v109.128
  if ($full) $o += ['email' => $r['email'], 'phone' => $r['phone'], 'contact_method' => $r['contact_method'], 'motivation' => (string) $r['motivation'], 'capacity' => (string) $r['capacity'], 'languages' => $r['languages'], 'notice_version' => $r['notice_version'],
    'log' => array_map(fn($x) => ['at' => $x['at'], 'status' => $x['status'], 'label' => intake_steps((string) $r['kind'])[$x['status']] ?? $x['status'], 'note' => $x['note'], 'by' => $x['by_name'] ?: ($x['by_id'] ? 'HQ' : 'WDOS')],
      rows("SELECT l.*, TRIM(CONCAT(COALESCE(u.first_name,''),' ',COALESCE(u.last_name,''))) by_name FROM intake_log l LEFT JOIN users u ON u.id=l.by_id WHERE l.intake_id=? ORDER BY l.at, l.id", [(int) $r['id']])),
    'steps' => intake_steps((string) $r['kind'])];
  return $o;
}
/** The SQL filter for the HQ list, from the query string. */
function intake_filter(): array {
  $w = ['1=1']; $p = [];
  $kind = (string) ($_GET['kind'] ?? '');
  if ($kind === 'eoi') $w[] = "kind IN ('eoi_africa','eoi_diaspora')"; elseif (isset(CAMP_KINDS[$kind])) { $w[] = 'kind=?'; $p[] = $kind; }
  foreach (['status' => 'status', 'network' => 'network', 'country' => 'country_code', 'channel' => 'channel'] as $g => $col) { $v = (string) ($_GET[$g] ?? ''); if ($v !== '' && preg_match('/^[A-Za-z0-9_+-]{1,24}$/', $v)) { $w[] = "$col=?"; $p[] = $v; } }
  if (!empty($_GET['campaign'])) { $w[] = 'campaign_id=?'; $p[] = (int) $_GET['campaign']; }
  if (($_GET['open'] ?? '') === '1') $w[] = "status NOT IN ('" . implode("','", INTAKE_CLOSED) . "')";
  if (($_GET['overdue'] ?? '') === '1') { $w[] = "status NOT IN ('" . implode("','", INTAKE_CLOSED) . "') AND status_at < ?"; $p[] = gmdate('Y-m-d H:i:s', time() - 3 * 86400); }
  $toPlace = "kind<>'membership' AND status='registered' AND user_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM seats s WHERE s.user_id=intakes.user_id AND s.ends_at IS NULL)";      // v109.131
  if (($_GET['place'] ?? '') === '1') $w[] = $toPlace;
  if (($_GET['place'] ?? '') === 'late') { $w[] = $toPlace . ' AND status_at < ?'; $p[] = gmdate('Y-m-d H:i:s', time() - 7 * 86400); }
  if (($_GET['mine'] ?? '') !== '' && ($u = current_user())) { $w[] = 'assigned_to=?'; $p[] = (int) $u['id']; }
  $s = trim((string) ($_GET['q'] ?? '')); if ($s !== '') { $w[] = '(full_name LIKE ? OR ref LIKE ? OR email LIKE ? OR region LIKE ?)'; $like = '%' . mb_substr($s, 0, 60) . '%'; array_push($p, $like, $like, $like, $like); }
  return [implode(' AND ', $w), $p];
}
function intake_set_status(array $me, int $id, string $status, string $note, $assign = false): array {
  $r = row('SELECT * FROM intakes WHERE id=?', [$id]); if (!$r) fail(404, 'That form was not found.', 'not_found');
  if (!isset(intake_steps((string) $r['kind'])[$status])) fail(422, 'Choose a stage.', 'status');
  $note = mb_substr(trim($note), 0, 600);
  if (in_array($status, ['declined', 'not_eligible', 'withdrawn', 'duplicate'], true) && mb_strlen($note) < 3) fail(422, 'Write the reason. It is kept with the record.', 'note');
  if ($status === 'approved' && !hq_can($me, 'structure') && $me['role'] !== 'super_admin') fail(403, 'Only HQ staff who manage the leadership structure approve leaders.', 'forbidden');
  $now = now(); $set = 'updated_at=?'; $args = [$now];
  if ($status !== $r['status']) { $set .= ', status=?, status_at=?'; array_push($args, $status, $now); }
  if ($assign !== false) { $aid = $assign ? (int) $assign : null; if ($aid && !val("SELECT 1 FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status='active'", [$aid])) fail(422, 'Choose an HQ staff member.', 'assigned_to'); $set .= ', assigned_to=?'; $args[] = $aid; }
  $args[] = $id; q("UPDATE intakes SET $set WHERE id=?", $args);
  $who = $assign !== false ? ($assign ? ' Assigned to ' . trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $assign])) . '.' : ' Unassigned.') : '';
  q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,?,?,?)', [$id, $now, (int) $me['id'], $status, trim($note . $who)]);
  if ($assign && (int) $assign !== (int) $me['id']) { try { notify((int) $assign, 'registration', 'A form was assigned to you: ' . $r['ref'], (CAMP_KINDS[$r['kind']] ?? '') . ', ' . country_name((string) $r['country_code']), '#/hq/intakes/' . $id); } catch (Throwable $e) { } }
  log_activity((int) $me['id'], null, 'intake_status', $r['ref'] . ': ' . $status);
  return intake_shape(row('SELECT * FROM intakes WHERE id=?', [$id]), true);
}
/** The membership sign-up link, emailed to her in her language, with the campaign kept for the source report. */
function intake_invite(array $me, int $id, bool $mark = true): array {
  $r = row('SELECT * FROM intakes WHERE id=?', [$id]); if (!$r) fail(404, 'That form was not found.', 'not_found');
  if ($r['user_id']) fail(409, 'She already has a WDOS account.', 'has_account');
  if ($r['email'] === '') fail(422, 'She gave no email. Send her the sign-up link on WhatsApp or by text instead: ' . intake_signup_link($r), 'no_email');
  $l = in_array($r['lang'], CAMP_LANGS, true) ? $r['lang'] : 'en';
  $lead = $r['kind'] !== 'membership';      // v109.128: leadership forms too; her answers fill in the form
  $t = $lead ? ['en' => ['WODDI: complete your volunteer leadership application', 'Thank you for applying. Open the link below to create your WDOS account: your details are already filled in. Choose a password and the leadership position you are applying for, and WDOS does the rest.', 'Complete my application'],
    'fr' => ['WODDI : finalisez votre candidature de responsable bénévole', 'Merci pour votre candidature. Ouvrez le lien ci-dessous pour créer votre compte WDOS : vos informations sont déjà remplies. Choisissez un mot de passe et le poste visé, WDOS fait le reste.', 'Finaliser ma candidature'],
    'pt' => ['WODDI: conclua a sua candidatura a líder voluntária', 'Obrigada pela candidatura. Abra o link abaixo para criar a sua conta WDOS: os seus dados já estão preenchidos. Escolha uma palavra-passe e o cargo a que se candidata, e o WDOS faz o resto.', 'Concluir a minha candidatura'],
    'ar' => ['WODDI: أكملي طلبك للقيادة التطوعية', 'شكرًا على طلبك. افتحي الرابط أدناه لإنشاء حسابك في WDOS: بياناتك معبّأة مسبقًا. اختاري كلمة مرور والمنصب الذي تتقدمين له، ويتولى WDOS الباقي.', 'إكمال طلبي'],
    'sw' => ['WODDI: kamilisha ombi lako la uongozi wa kujitolea', 'Asante kwa kuomba. Fungua kiungo hapa chini kufungua akaunti yako ya WDOS: taarifa zako zimeshajazwa. Chagua nenosiri na nafasi ya uongozi unayoomba, WDOS itafanya mengine.', 'Kamilisha ombi langu']][$l]
  : ['en' => ['WODDI: complete your membership', 'Your place is ready. Open the link below and create your WDOS account to complete your membership. It takes a few minutes, in your language.', 'Complete my membership'],
    'fr' => ['WODDI : finalisez votre adhésion', 'Votre place est prête. Ouvrez le lien ci-dessous et créez votre compte WDOS pour finaliser votre adhésion. Cela prend quelques minutes, dans votre langue.', 'Finaliser mon adhésion'],
    'pt' => ['WODDI: conclua a sua adesão', 'O seu lugar está pronto. Abra o link abaixo e crie a sua conta WDOS para concluir a sua adesão. Leva poucos minutos, na sua língua.', 'Concluir a minha adesão'],
    'ar' => ['WODDI: أكملي عضويتك', 'مكانك جاهز. افتحي الرابط أدناه وأنشئي حسابك في WDOS لإكمال عضويتك. يستغرق ذلك دقائق قليلة، بلغتك.', 'إكمال عضويتي'],
    'sw' => ['WODDI: kamilisha uanachama wako', 'Nafasi yako iko tayari. Fungua kiungo hapa chini na ufungue akaunti yako ya WDOS ili kukamilisha uanachama wako. Inachukua dakika chache, kwa lugha yako.', 'Kamilisha uanachama wangu']][$l];
  $e = fn($s) => htmlspecialchars((string) $s); $first = trim(explode(' ', trim((string) $r['full_name']))[0] ?? '');
  $html = '<div' . ($l === 'ar' ? ' dir="rtl"' : '') . ' style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#231019">' . (function_exists('mail_logo') ? mail_logo() : '')
    . '<div style="border-top:6px solid #D4006A;border-bottom:3px solid #7CB518;padding:18px 4px"><p>' . $e(sprintf(INTAKE_MAIL[$l]['dear'], $first)) . '</p><p>' . $e($t[1]) . '</p>'
    . '<p style="margin:22px 0"><a href="' . $e(intake_signup_link($r)) . '" style="background:#D4006A;color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:bold;display:inline-block">' . $e($t[2]) . '</a></p>'
    . '<p style="color:#7a6a72;font-size:12.5px;margin-top:26px">' . $e(INTAKE_MAIL[$l]['foot']) . ' ' . $e($r['ref']) . '</p></div></div>';
  if (!mail_queue((string) $r['email'], (string) $r['full_name'], $t[0] . ' (' . $r['ref'] . ')', $html)) fail(503, 'Email is not working right now. Send her the link on WhatsApp or by text: ' . intake_signup_link($r), 'mail_off');
  after_response(fn() => mail_drain(6));
  if (!$mark && !in_array($r['status'], ['received', 'contacted'], true)) { q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,?,?,?)', [$id, now(), (int) $me['id'], $r['status'], 'Sign-up link emailed.']); return intake_shape(row('SELECT * FROM intakes WHERE id=?', [$id]), true); }
  return intake_set_status($me, $id, 'invited', 'Sign-up link emailed.');
}
function intake_signup_link(array $r): string {
  // v109.128: her own token fills in her details; leadership forms open the volunteer leader sign-up of her network
  $code = $r['campaign_id'] ? (string) (val('SELECT code FROM campaigns WHERE id=?', [(int) $r['campaign_id']]) ?? '') : '';
  $q = []; if ($code !== '') $q[] = 'c=' . rawurlencode($code); if (function_exists('intake_token')) $q[] = 'i=' . intake_token((int) $r['id']);
  return app_origin() . '/' . ($q ? '?' . implode('&', $q) : '') . ($r['kind'] === 'membership' ? '#/' : '#/join/' . $r['network']);
}

/** One campaign's figures: the funnel, by channel, by day; and what came of the forms (by stage, network, country). */
function camp_report(int $id): array {
  $c = camp_get($id); $st = rows('SELECT day, channel, event, n FROM campaign_stats WHERE campaign_id=?', [$id]);
  $tot = array_fill_keys(CAMP_EVENTS, 0); $ch = []; $days = [];
  foreach ($st as $s) {
    $tot[$s['event']] += (int) $s['n'];
    $ch[$s['channel']] ??= ['channel' => $s['channel'], 'label' => CAMP_CHANNELS[$s['channel']] ?? $s['channel']] + array_fill_keys(CAMP_EVENTS, 0); $ch[$s['channel']][$s['event']] += (int) $s['n'];
    $days[$s['day']] ??= ['day' => $s['day'], 'visit' => 0, 'play' => 0, 'submit' => 0]; if (isset($days[$s['day']][$s['event']])) $days[$s['day']][$s['event']] += (int) $s['n'];
  }
  $in = ['total' => (int) val('SELECT COUNT(*) FROM intakes WHERE campaign_id=?', [$id]),
    'by_status' => rows('SELECT status, COUNT(*) n FROM intakes WHERE campaign_id=? GROUP BY status ORDER BY n DESC', [$id]),
    'by_network' => rows('SELECT network, COUNT(*) n FROM intakes WHERE campaign_id=? GROUP BY network', [$id]),
    'by_country' => array_map(fn($x) => $x + ['country' => country_name((string) $x['country_code'])], rows("SELECT country_code, network, COUNT(*) n, SUM(status NOT IN ('received','existing_member','duplicate','not_eligible','withdrawn')) moving FROM intakes WHERE campaign_id=? GROUP BY country_code, network ORDER BY n DESC LIMIT 200", [$id])),
    'by_channel' => rows('SELECT channel, COUNT(*) n FROM intakes WHERE campaign_id=? GROUP BY channel', [$id])];
  foreach ($in['by_status'] as &$x) $x['label'] = intake_steps((string) $c['kind'])[$x['status']] ?? $x['status']; unset($x);
  ksort($days);
  return ['campaign' => camp_shape($c), 'totals' => $tot, 'channels' => array_values($ch), 'days' => array_values($days), 'intakes' => $in,
    'note' => 'Visits and video figures are counts only. A visit is one opening of the page; the same person opening it twice counts twice. Form figures are people (the same contact sending twice counts once).'];
}
function camp_shape(array $c): array {
  return ['id' => (int) $c['id'], 'code' => $c['code'], 'title' => $c['title'], 'kind' => $c['kind'], 'kind_label' => CAMP_KINDS[$c['kind']] ?? $c['kind'], 'network' => $c['network'], 'intro' => (string) $c['intro'], 'cta' => $c['cta'],
    'status' => $c['status'], 'test' => (int) $c['is_test'] === 1, 'video_id' => $c['video_id'] !== null ? (int) $c['video_id'] : null, 'url' => camp_url($c), 'created_at' => $c['created_at'], 'updated_at' => $c['updated_at'],
    'video' => $c['video_id'] ? (function_exists('av_shape') && ($v = row('SELECT * FROM ann_videos WHERE id=?', [(int) $c['video_id']])) ? av_shape($v) : null) : null];
}

/** The timer: a daily note to each officer with forms waiting more than three days; forms are deleted after their keeping period. */
function camp_automations(array &$done): void {
  try {
    $k = 'intake_digest_' . gmdate('Y-m-d');
    if (!val('SELECT 1 FROM app_settings WHERE k=?', [$k]) && (int) gmdate('G') >= 7) {
      q('INSERT INTO app_settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$k, '1']); $n = 0;
      foreach (rows("SELECT assigned_to, COUNT(*) c FROM intakes WHERE assigned_to IS NOT NULL AND is_test=0 AND status NOT IN ('" . implode("','", INTAKE_CLOSED) . "') AND status_at < ? GROUP BY assigned_to", [gmdate('Y-m-d H:i:s', time() - 3 * 86400)]) as $o) {
        notify((int) $o['assigned_to'], 'reminder', $o['c'] . ' campaign form' . ((int) $o['c'] === 1 ? '' : 's') . ' waiting more than 3 days', 'Open them, move each to its next stage, or write why it waits.', '#/hq/intakes?overdue=1&mine=1'); $n++;
      }
      if ($n) $done['intake_digest'] = $n;
    }
    // keeping period: a form that led nowhere is deleted 12 months after it was last touched; the rest after 24 months (the person,
    // if she joined or was appointed, is in WDOS by then). Test forms after 30 days.
    $gone = q("DELETE FROM intakes WHERE (status NOT IN ('approved','appointed','registered','chapter') AND updated_at < ?) OR updated_at < ? OR (is_test=1 AND created_at < ?)",
      [gmdate('Y-m-d H:i:s', time() - 365 * 86400), gmdate('Y-m-d H:i:s', time() - 730 * 86400), gmdate('Y-m-d H:i:s', time() - 30 * 86400)])->rowCount();
    if ($gone) { q('DELETE FROM intake_log WHERE intake_id NOT IN (SELECT id FROM intakes)'); $done['intakes_deleted'] = $gone; }
  } catch (PDOException $e) { /* before migration 075 */ }
}
