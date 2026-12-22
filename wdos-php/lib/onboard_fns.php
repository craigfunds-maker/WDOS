<?php
declare(strict_types=1);
/* v109.129 (Azeez, 22 Dec 2026): the global expansion campaign (four pillars: leadership recommitment and gap closure, membership
 * mobilisation and chapter activation, African expansion, diaspora and global expansion), driven centrally by HQ.
 * "the form will first collect their datas and then we onboard them to the wdos, immediately they are onboarded to the wdos, an email
 *  will be sent to them notifying them, thanking them that they are now part (the position they applied for and the location) ...
 *  we are not replacing existing leaders, leaders who are already seated wont be replaced." The form is the Google Form of each
 *  Facebook ad (WGMN or WNNN, leadership or membership), imported into Forms received (gform_fns.php).
 *
 * Onboarding one form (HQ, one click or for everyone listed):
 *  1. Her WDOS account is made from her answers: name, date of birth, email, phone, network, country, state or region matched to the
 *     WDOS structure, district, community, language. No password yet: the welcome email carries a link to choose one (14 days; the
 *     usual "Forgot your password" works after that). Her agreement on the form is recorded as her consent to the terms and privacy
 *     notice, with the form as its source. A member is placed in a chapter near her and starts her first-week journey, as at sign-up.
 *  2. A leadership applicant is seated in the position she applied for (level from the form; Africa or diaspora titles from WDOS),
 *     in her own place: the principal seat if it is free, otherwise its deputy if that is free. A seat held by a serving leader is never
 *     touched: she then waits under Direct appointment for HQ, who places her elsewhere or lets WDOS seat her when the seat frees.
 *     "I am not sure", a place to lead that is not where she lives, or a state that does not match the WDOS structure: HQ places her.
 *  3. One email, in her language, thanks her and says what she now is: "<title>, <place>" or "a member of <network> in <place>", or
 *     that her application for <title>, <place> is with HQ because a serving leader holds that seat. She then signs in and, as a leader,
 *     accepts her Volunteer Leadership Agreement, as every leader does.
 * Someone who already has a WDOS account is not given a second one: a leadership applicant who holds no seat is seated as above and
 * told; a member is left as she is. */

const OB_LEVELS = [      // the form's "Leadership level you are applying for" (first word) to the principal and deputy positions
  'country' => ['country_rep', 'deputy_country_rep'], 'state' => ['state_coordinator', 'assistant_state_coordinator'],
  'lga' => ['district_coordinator', 'assistant_district_coordinator'], 'community' => ['cluster_coordinator', 'assistant_cluster_coordinator'],
  'chapter' => ['chapter_lead', 'assistant_chapter_lead'],
];
/** Which level she applied for, from the Google Form answer or the campaign page's area of interest. '' = HQ decides. */
function ob_level(array $r): string {
  $x = json_decode((string) ($r['extra'] ?? ''), true) ?: []; $t = mb_strtolower(trim((string) ($x['Level applied for'] ?? '')));
  if ($t !== '') return str_starts_with($t, 'country') ? 'country' : (str_starts_with($t, 'state') ? 'state' : (str_starts_with($t, 'lga') ? 'lga' : (str_starts_with($t, 'community') ? 'community' : (str_starts_with($t, 'chapter') ? 'chapter' : ''))));
  return ['country_lead' => 'country', 'state_lead' => 'state'][(string) ($r['interest'] ?? '')] ?? '';
}
/** The principal and deputy positions of a level. The diaspora's district tier is the city (Country, City, Chapter). */
function ob_positions(string $level, string $cc): array {
  if (function_exists('is_diaspora') && is_diaspora($cc)) {      // the diaspora leads Country > City > Chapter: no state or ward tier, so HQ places those applicants
    if ($level === 'lga') return ['city_coordinator', 'assistant_city_coordinator'];
    if (in_array($level, ['state', 'community'], true)) return [];
  }
  return OB_LEVELS[$level] ?? [];
}
function ob_norm(string $s): string {
  $s = mb_strtolower(trim($s)); $s = preg_replace('/\b(state|region|province|county|governorate|district|territory|city|municipality|metropolitan|federal capital territory|fct)\b/u', ' ', $s) ?? $s;
  return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $s));
}
/** Her state or region in the WDOS structure, for any of the 197 countries: the country's unit with the same name (State, Region,
 * accents and spacing ignored); otherwise the official state or region of that name, given its own unit now (as the leadership map
 * does), so its seats have a home. Null when the name matches neither: HQ then places her. Returns [unit, official state code]. */
function ob_state_unit(int $countryUnit, string $typed, string $cc = ''): ?array {
  $n = ob_norm($typed); if ($n === '') return null;
  $units = rows('SELECT id, name FROM org_units WHERE parent_id=?', [$countryUnit]);
  foreach ($units as $u) if (ob_norm((string) $u['name']) === $n) return $u + ['code' => ''];
  if ($cc === 'NG' && in_array($n, ['abuja', 'fct'], true)) foreach ($units as $u) if (str_contains(mb_strtolower((string) $u['name']), 'capital territory')) return $u + ['code' => ''];
  if ($cc === '' || !function_exists('st_states') || !function_exists('lm_unit')) return null;
  $list = st_states($cc);
  foreach ($list as [$name, $code]) if (ob_norm((string) $name) === $n) return ['id' => lm_unit($cc, (string) $name), 'name' => (string) $name, 'code' => (string) $code];
  $hit = []; foreach ($list as [$name, $code]) if (mb_strlen($n) >= 4 && str_starts_with(ob_norm((string) $name), $n)) $hit[] = [$name, $code];      // "Nairobi" for "Nairobi City", only when one name fits
  if (count($hit) === 1) return ['id' => lm_unit($cc, (string) $hit[0][0]), 'name' => (string) $hit[0][0], 'code' => (string) $hit[0][1]];
  return null;
}
/** Her district written as the official list writes it, when the list has it (so "nsukka" and "Nsukka" are one seat). */
function ob_district(string $cc, array $st, string $typed): string {
  $typed = trim($typed); if ($typed === '' || !function_exists('st_districts')) return $typed;
  try { foreach (st_districts($cc, (string) $st['name'], (string) ($st['code'] ?? '')) as [$name]) if (ob_norm((string) $name) === ob_norm($typed)) return (string) $name; } catch (Throwable $e) { }
  return $typed;
}

/** Onboard one form. Returns what happened, for HQ. Never throws for a person-level problem: it reports it. */
function intake_onboard(array $me, int $id): array {
  $r = row('SELECT * FROM intakes WHERE id=?', [$id]); if (!$r) fail(404, 'That form was not found.', 'not_found');
  $lead = $r['kind'] !== 'membership';
  if (in_array($r['status'], ['registered', 'appointed', 'chapter', 'declined', 'withdrawn', 'not_eligible', 'duplicate'], true) && $r['user_id']) return ['ok' => false, 'issue' => 'Already onboarded or closed (' . $r['status'] . ').'];
  if ($r['email'] === '' || !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'issue' => 'No email address: WDOS cannot send her the welcome. Send her the sign-up link on WhatsApp instead.'];
  if (!$r['dob']) return ['ok' => false, 'issue' => 'No date of birth (WDOS needs it for her network). Send her the sign-up link instead.'];
  $age = age_on((string) $r['dob']); $net = network_for_age($age);
  if ($net === null) return ['ok' => false, 'issue' => 'Under 18 by her date of birth: not onboarded.'];
  $country = row("SELECT id, country_code, name FROM org_units WHERE level='country' AND country_code=?", [$r['country_code']]);
  if (!$country) return ['ok' => false, 'issue' => 'Her country is not in the WDOS structure yet.'];
  if (function_exists('priv_country_hold') && (priv_country_hold((string) $r['country_code'], 'act_recruitment') || priv_country_hold((string) $r['country_code'], 'act_processing'))) return ['ok' => false, 'issue' => 'HQ has put new registrations from this country on hold (Data protection).'];
  $st = ob_state_unit((int) $country['id'], (string) $r['region'], (string) $r['country_code']);
  $district = $st ? ob_district((string) $r['country_code'], $st, (string) $r['district']) : trim((string) $r['district']);
  $GLOBALS['wdos_onboard_quiet'] = true;
  try {
    $uid = $r['user_id'] ? (int) $r['user_id'] : (int) (intake_existing_user((string) $r['email'], (string) $r['phone']) ?? 0); $new = false;
    if (!$uid) {
      $first = $r['first_name'] !== '' ? $r['first_name'] : (explode(' ', trim((string) $r['full_name']), 2)[0] ?? '');
      $last = $r['last_name'] !== '' ? $r['last_name'] : (explode(' ', trim((string) $r['full_name']), 2)[1] ?? '');
      $phone = (string) preg_replace('/[^\d+]/', '', (string) $r['phone']);
      $uid = ins("INSERT INTO users (email,password_hash,first_name,last_name,phone,dob,network,country_code,org_unit_id,state_region,lga,community,role,status,signup_method,lang,created_at)
                  VALUES (?,NULL,?,?,?,?,?,?,?,?,?,?,'member','active','form',?,?)",
        [strtolower((string) $r['email']), mb_substr($first, 0, 80), mb_substr($last, 0, 80), $phone, $r['dob'], $net, $r['country_code'], $st ? (int) $st['id'] : (int) $country['id'],
         $st ? $st['name'] : mb_substr((string) $r['region'], 0, 120), mb_substr($district, 0, 120), mb_substr((string) $r['community'], 0, 120), in_array($r['lang'], CAMP_LANGS, true) ? $r['lang'] : 'en', now()]);
      $new = true;
      if ((int) $r['is_test']) q('UPDATE users SET is_demo=1 WHERE id=?', [$uid]);      // a test form makes a test account, removed with the form
      $no = sprintf('%s-%s-%06d', $net, $r['country_code'], $uid); q('UPDATE users SET member_no=? WHERE id=?', [$no, $uid]);
      try { q('UPDATE users SET source=?, campaign=? WHERE id=?', [in_array($r['channel'], ['fb', 'ig'], true) ? 'social' : 'other', mb_substr('gform-' . strtolower((string) $r['form_key']), 0, 40), $uid]); } catch (PDOException $e) { }
      if (function_exists('consent_set')) try { consent_set($uid, 'terms', true, 'google-form'); consent_set($uid, 'privacy_notice', true, 'google-form'); foreach (array_keys(PRIV_PURPOSES) as $p) consent_set($uid, $p, false, 'google-form'); } catch (Throwable $e) { }
      notify($uid, 'welcome', 'Welcome to ' . $net . ', ' . $first, 'Your membership number is ' . $no . '. Add your photograph and switch on notifications so you never miss a meeting.', '#/');
      log_activity((int) $me['id'], $uid, 'onboarded', 'From the Google Form ' . ($r['form_key'] ?: $r['kind']) . ', ' . $r['ref']);
      notify_hq('registration', 'Onboarded from a form: ' . trim($first . ' ' . $last), ($st ? $st['name'] : $r['region']) . ', ' . $country['name'] . '. ' . $r['ref'], '#/members/' . $uid);
    }
    $u = row('SELECT * FROM users WHERE id=?', [$uid]);
    $aid = 0; $out = ['ok' => true, 'user_id' => $uid, 'new_account' => $new, 'seat' => null, 'held' => null, 'hq' => ''];
    // a leader: the seat she applied for, never a seat someone already holds
    if ($lead) {
      $level = ob_level($r); $codes = ob_positions($level, (string) $r['country_code']);
      $x = json_decode((string) ($r['extra'] ?? ''), true) ?: []; $elsewhere = trim((string) ($x['Place she would lead'] ?? ''));
      if (current_seat($uid)) $out['hq'] = 'She already holds a seat; nothing changed.';
      elseif (!$codes) $out['hq'] = $level === '' ? 'She is not sure of the level: HQ places her.' : 'The diaspora leads by Country, City and Chapter; she applied at the ' . ($level === 'state' ? 'state or region' : 'ward or community') . ' level: HQ places her.';
      elseif ($elsewhere !== '') $out['hq'] = 'She would lead "' . mb_substr($elsewhere, 0, 80) . '", not where she lives: HQ places her.';
      elseif ($level !== 'country' && !$st) $out['hq'] = 'Her ' . 'state or region "' . mb_substr((string) $r['region'], 0, 60) . '" does not match the WDOS structure: HQ places her.';
      else {
        $unit = $level === 'country' ? (int) $country['id'] : (int) $st['id'];
        $area = $level === 'lga' ? $district : (in_array($level, ['community', 'chapter'], true) ? (string) $r['community'] : '');
        if (in_array($level, ['lga', 'community', 'chapter'], true) && trim($area) === '') $out['hq'] = 'No ' . ($level === 'lga' ? 'district' : 'community') . ' given: HQ places her.';
        else {
          $place = ['lga' => in_array($level, ['lga', 'community', 'chapter'], true) ? $district : '', 'community' => in_array($level, ['community', 'chapter'], true) ? (string) $r['community'] : ''];
          $pick = null; foreach ($codes as $c) if (!fw_seat_holder(['user_id' => $uid, 'position_code' => $c, 'network' => $net, 'org_unit_id' => $unit, 'area_label' => $area])) { $pick = $c; break; }
          $aid = (int) activation_start($uid, 'open7', $net, $pick ?? $codes[0], $unit, $area, '', $place);      // direct when the activation is off (v109.128): seated at once if free
          $seat = current_seat($uid);
          if ($seat) $out['seat'] = seat_title($seat);
          else { $out['held'] = position_title($codes[0], $net) . ', ' . ($area !== '' ? $area . ', ' : '') . ($level === 'country' ? $country['name'] : $st['name']);
            if (!act_direct_on()) { $out['activation'] = true; $out['held'] = null; } }
        }
      }
      if ($out['hq'] !== '' && !current_seat($uid)) notify_hq('activation', 'Place a leader: ' . trim($u['first_name'] . ' ' . $u['last_name']), $out['hq'] . ' Form ' . $r['ref'] . '.', '#/hq/intakes/' . $id);
    }
    if ($new) {      // as at sign-up: a chapter near her, and the first-week journey unless she is on a leadership route
      try { chapter_place_user(row('SELECT * FROM users WHERE id=?', [$uid])); } catch (Throwable $e) { error_log('[wdos onboard] chapter: ' . $e->getMessage()); }
      if (!$aid && function_exists('mj_start')) try { mj_start($uid); } catch (Throwable $e) { error_log('[wdos onboard] journey: ' . $e->getMessage()); }
    }
    // the intake: linked, and at its stage
    $stage = $lead ? (($out['seat'] ?? null) ? 'appointed' : 'registered') : 'registered';
    $note = $out['seat'] ? 'Onboarded and appointed: ' . $out['seat'] . '.' : ($out['held'] ? 'Onboarded; the seat is held by a serving leader, so HQ places her (' . $out['held'] . ').' : ($out['hq'] !== '' ? 'Onboarded. ' . $out['hq'] : 'Onboarded into WDOS.'));
    q('UPDATE intakes SET user_id=?, invite_token=NULL, status=?, status_at=?, updated_at=? WHERE id=?', [$uid, $stage, now(), now(), $id]);
    q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,?,?,?)', [$id, now(), (int) $me['id'], $stage, mb_substr($note, 0, 600)]);
    // one email that says what she now is
    $u = row('SELECT * FROM users WHERE id=?', [$uid]);
    $link = null; if ($new || !$u['password_hash']) { $tok = token(32); q('INSERT INTO password_resets (token_hash,user_id,expires_at) VALUES (?,?,?)', [hash('sha256', $tok), $uid, gmdate('Y-m-d H:i:s', time() + 14 * 86400)]); $link = app_origin() . '/#/reset/' . $tok; }
    $out['emailed'] = ob_welcome($u, $r, $out, $link, $st ? $st['name'] : (string) $r['region'], (string) $country['name']);
    if ($new || $out['seat']) after_response(function () { mail_drain(20); push_drain(10); });
    return $out;
  } finally { $GLOBALS['wdos_onboard_quiet'] = false; }
}

const OB_MAIL = [
  'en' => ['subj_lead' => 'Welcome to WODDI: you are now %s', 'subj_member' => 'Welcome to WODDI: you are now a member of the %s', 'subj_wait' => 'Welcome to WODDI: your leadership application',
    'dear' => 'Dear %s,', 'thanks' => 'Thank you for answering the call. Your WDOS account is ready.', 'lead' => 'You are now <b>%s</b>, in the %s.',
    'member' => 'You are now a member of the <b>%s</b>, in %s. Your membership number is <b>%s</b>. WDOS places you in a chapter near you and guides you through your first week.',
    'wait' => 'You are now a member of the <b>%s</b>. You applied to serve as <b>%s</b>; a serving leader already holds that seat, so WODDI Headquarters will contact you about another position near you.',
    'hq' => 'You are now a member of the <b>%s</b>. WODDI Headquarters is reviewing your leadership application and will contact you about your position.',
    'agree' => 'Sign in to WDOS to read and accept your Volunteer Leadership Agreement. Your leader dashboard opens straight after.',
    'setpw' => 'First, choose your WDOS password with this link (valid for 14 days):', 'btn_pw' => 'Choose my password', 'btn' => 'Open WDOS', 'signin' => 'You sign in with this email address: %s',
    'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network'], 'end' => 'No Woman Is Left Out.'],
  'fr' => ['subj_lead' => 'Bienvenue à WODDI : vous êtes désormais %s', 'subj_member' => 'Bienvenue à WODDI : vous êtes désormais membre du %s', 'subj_wait' => 'Bienvenue à WODDI : votre candidature de responsable',
    'dear' => 'Chère %s,', 'thanks' => 'Merci d\'avoir répondu à l\'appel. Votre compte WDOS est prêt.', 'lead' => 'Vous êtes désormais <b>%s</b>, au sein du %s.',
    'member' => 'Vous êtes désormais membre du <b>%s</b>, à %s. Votre numéro de membre est <b>%s</b>. WDOS vous place dans un chapitre près de chez vous et vous guide pendant votre première semaine.',
    'wait' => 'Vous êtes désormais membre du <b>%s</b>. Vous avez postulé comme <b>%s</b> ; une responsable en fonction occupe déjà ce poste, le siège de WODDI vous contactera donc pour un autre poste près de chez vous.',
    'hq' => 'Vous êtes désormais membre du <b>%s</b>. Le siège de WODDI examine votre candidature et vous contactera au sujet de votre poste.',
    'agree' => 'Connectez-vous à WDOS pour lire et accepter votre Accord de responsable bénévole. Votre tableau de bord s\'ouvre juste après.',
    'setpw' => 'D\'abord, choisissez votre mot de passe WDOS avec ce lien (valable 14 jours) :', 'btn_pw' => 'Choisir mon mot de passe', 'btn' => 'Ouvrir WDOS', 'signin' => 'Vous vous connectez avec cette adresse e-mail : %s',
    'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network'], 'end' => 'Aucune femme n\'est laissée de côté.'],
  'pt' => ['subj_lead' => 'Bem-vinda à WODDI: agora é %s', 'subj_member' => 'Bem-vinda à WODDI: agora é membro da %s', 'subj_wait' => 'Bem-vinda à WODDI: a sua candidatura a líder',
    'dear' => 'Cara %s,', 'thanks' => 'Obrigada por responder ao apelo. A sua conta WDOS está pronta.', 'lead' => 'Agora é <b>%s</b>, na %s.',
    'member' => 'Agora é membro da <b>%s</b>, em %s. O seu número de membro é <b>%s</b>. O WDOS coloca-a num capítulo perto de si e acompanha a sua primeira semana.',
    'wait' => 'Agora é membro da <b>%s</b>. Candidatou-se a <b>%s</b>; uma líder em funções já ocupa esse lugar, por isso a sede da WODDI vai contactá-la sobre outro cargo perto de si.',
    'hq' => 'Agora é membro da <b>%s</b>. A sede da WODDI está a analisar a sua candidatura e vai contactá-la sobre o seu cargo.',
    'agree' => 'Entre no WDOS para ler e aceitar o seu Acordo de Liderança Voluntária. O seu painel abre logo a seguir.',
    'setpw' => 'Primeiro, escolha a sua palavra-passe do WDOS com este link (válido por 14 dias):', 'btn_pw' => 'Escolher a minha palavra-passe', 'btn' => 'Abrir o WDOS', 'signin' => 'Entra com este endereço de e-mail: %s',
    'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network'], 'end' => 'Nenhuma mulher fica de fora.'],
  'ar' => ['subj_lead' => 'مرحبًا بكِ في WODDI: أصبحتِ الآن %s', 'subj_member' => 'مرحبًا بكِ في WODDI: أصبحتِ الآن عضوة في %s', 'subj_wait' => 'مرحبًا بكِ في WODDI: طلبكِ للقيادة',
    'dear' => 'عزيزتي %s،', 'thanks' => 'شكرًا لتلبيتك النداء. حسابك في WDOS جاهز.', 'lead' => 'أصبحتِ الآن <b>%s</b> في %s.',
    'member' => 'أصبحتِ الآن عضوة في <b>%s</b> في %s. رقم عضويتك <b>%s</b>. يضعكِ WDOS في فرع قريب منكِ ويرافقكِ في أسبوعك الأول.',
    'wait' => 'أصبحتِ الآن عضوة في <b>%s</b>. تقدّمتِ لمنصب <b>%s</b>؛ تشغل قائدة حالية هذا المنصب، لذلك سيتواصل معكِ مقر WODDI بشأن منصب آخر قريب منكِ.',
    'hq' => 'أصبحتِ الآن عضوة في <b>%s</b>. يراجع مقر WODDI طلبكِ للقيادة وسيتواصل معكِ بشأن منصبك.',
    'agree' => 'سجّلي الدخول إلى WDOS لقراءة اتفاقية القيادة التطوعية وقبولها. تُفتح لوحة القيادة بعدها مباشرة.',
    'setpw' => 'أولًا، اختاري كلمة مرور WDOS عبر هذا الرابط (صالح 14 يومًا):', 'btn_pw' => 'اختيار كلمة المرور', 'btn' => 'فتح WDOS', 'signin' => 'تسجّلين الدخول بهذا البريد الإلكتروني: %s',
    'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network'], 'end' => 'لا تُترك أي امرأة خلف الركب.'],
  'sw' => ['subj_lead' => 'Karibu WODDI: sasa wewe ni %s', 'subj_member' => 'Karibu WODDI: sasa wewe ni mwanachama wa %s', 'subj_wait' => 'Karibu WODDI: ombi lako la uongozi',
    'dear' => 'Mpendwa %s,', 'thanks' => 'Asante kwa kuitikia wito. Akaunti yako ya WDOS iko tayari.', 'lead' => 'Sasa wewe ni <b>%s</b>, katika %s.',
    'member' => 'Sasa wewe ni mwanachama wa <b>%s</b>, %s. Namba yako ya uanachama ni <b>%s</b>. WDOS inakuweka kwenye chapta iliyo karibu nawe na kukuongoza katika wiki yako ya kwanza.',
    'wait' => 'Sasa wewe ni mwanachama wa <b>%s</b>. Uliomba kutumikia kama <b>%s</b>; kiongozi aliyepo tayari anashikilia nafasi hiyo, kwa hiyo Makao Makuu ya WODDI yatawasiliana nawe kuhusu nafasi nyingine karibu nawe.',
    'hq' => 'Sasa wewe ni mwanachama wa <b>%s</b>. Makao Makuu ya WODDI yanapitia ombi lako la uongozi na yatawasiliana nawe kuhusu nafasi yako.',
    'agree' => 'Ingia kwenye WDOS kusoma na kukubali Makubaliano yako ya Uongozi wa Kujitolea. Dashibodi yako ya kiongozi inafunguka mara baada ya hapo.',
    'setpw' => 'Kwanza, chagua nenosiri lako la WDOS kwa kiungo hiki (kinadumu siku 14):', 'btn_pw' => 'Chagua nenosiri langu', 'btn' => 'Fungua WDOS', 'signin' => 'Unaingia kwa anwani hii ya barua pepe: %s',
    'nets' => ['WGMN' => 'WODDI Good Mother Network', 'WNNN' => 'WODDI Nurture Next-Gen Network'], 'end' => 'Hakuna mwanamke anayeachwa nyuma.'],
];
/** The one welcome email. Returns whether it was queued. */
function ob_welcome(array $u, array $r, array $out, ?string $link, string $state, string $country): bool {
  if (!filter_var($u['email'], FILTER_VALIDATE_EMAIL) || preg_match('/\.(invalid|test|local)$/', (string) $u['email'])) return false;
  $l = in_array($u['lang'] ?? '', CAMP_LANGS, true) ? $u['lang'] : 'en'; $m = OB_MAIL[$l]; $e = fn($s) => htmlspecialchars((string) $s);
  $net = $m['nets'][$u['network']] ?? $u['network']; $where = trim(implode(', ', array_filter([(string) $u['lga'], $state, $country])), ', ');
  if (($out['seat'] ?? null)) { $subj = sprintf($m['subj_lead'], $out['seat']); $main = sprintf($m['lead'], $e($out['seat']), $e($net)) . '</p><p>' . $e($m['agree']); }
  elseif (($out['held'] ?? null)) { $subj = $m['subj_wait']; $main = sprintf($m['wait'], $e($net), $e($out['held'])); }
  elseif ($r['kind'] !== 'membership') { $subj = $m['subj_wait']; $main = sprintf($m['hq'], $e($net)); }
  else { $subj = sprintf($m['subj_member'], $net); $main = sprintf($m['member'], $e($net), $e($where), $e((string) $u['member_no'])); }
  $btn = fn($href, $label) => '<p style="margin:22px 0"><a href="' . $e($href) . '" style="background:#D4006A;color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:bold;display:inline-block">' . $e($label) . '</a></p>';
  $html = '<div' . ($l === 'ar' ? ' dir="rtl"' : '') . ' style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#231019">' . (function_exists('mail_logo') ? mail_logo() : '')
    . '<div style="border-top:6px solid #D4006A;border-bottom:3px solid #7CB518;padding:18px 4px"><p>' . $e(sprintf($m['dear'], $u['first_name'])) . '</p><p>' . $e($m['thanks']) . '</p><p>' . $main . '</p>'
    . ($link ? '<p>' . $e($m['setpw']) . '</p>' . $btn($link, $m['btn_pw']) : $btn(app_origin() . '/#/login', $m['btn']))
    . '<p style="font-size:13.5px">' . $e(sprintf($m['signin'], $u['email'])) . '</p><p><b>' . $e($m['end']) . '</b></p>'
    . '<p style="color:#7a6a72;font-size:12px;margin-top:22px">' . $e($r['ref']) . '</p></div></div>';
  return (bool) mail_queue((string) $u['email'], trim($u['first_name'] . ' ' . $u['last_name']), $subj, $html);
}

/** Onboard every form in HQ's current list that is not yet in WDOS (up to 300 at a time). */
function intake_onboard_many(array $me, string $where, array $p): array {
  $res = ['onboarded' => 0, 'appointed' => 0, 'hq_places' => 0, 'not_done' => 0, 'problems' => []];
  foreach (rows("SELECT id, ref FROM intakes WHERE $where AND status IN ('received','contacted','screening','shortlisted','invited') AND user_id IS NULL ORDER BY id LIMIT 300", $p) as $r) {
    try { $o = intake_onboard($me, (int) $r['id']); } catch (Throwable $e) { $o = ['ok' => false, 'issue' => $e->getMessage()]; }
    if (empty($o['ok'])) { $res['not_done']++; $res['problems'][] = ['ref' => $r['ref'], 'issue' => (string) ($o['issue'] ?? '')]; continue; }
    $res['onboarded']++; if (!empty($o['seat'])) $res['appointed']++; elseif (!empty($o['held']) || ($o['hq'] ?? '') !== '') $res['hq_places']++;
  }
  log_activity((int) $me['id'], null, 'intake_onboard_all', json_encode(array_diff_key($res, ['problems' => 1])));
  after_response(function () { mail_drain(40); push_drain(20); });
  return $res;
}
/** Deleting a test form also removes the test account it made. */
function intake_delete_test_account(array $r, int $byId): void {
  if (!(int) $r['is_test'] || !$r['user_id']) return;
  $u = row('SELECT id, is_demo FROM users WHERE id=?', [(int) $r['user_id']]);
  if ($u && (int) $u['is_demo'] && val("SELECT 1 FROM activity_log WHERE subject_id=? AND action='onboarded' LIMIT 1", [(int) $u['id']])) person_erase((int) $u['id'], $byId, 'Test form deleted');
}

/* ---- v109.131: the placement protocol (agreed with the WODDI team, 22 Dec 2026) ---------------------------------------------------
 * For a leadership applicant whose seat is held by a serving leader, or whom HQ must place ("not sure", another place, unmatched state):
 *  a. HQ places her within 7 days of onboarding (WDOS flags her as overdue after that and tells HQ once).
 *  b. HQ offers, in this order: (1) a vacant seat at the same level in a nearby area of her country, state or LGA; (2) a vacant seat
 *     one level below in her own area; (3) the Administrative Secretary seat at the level she applied for; (4) her chapter's
 *     Coordinator or Lead seat, once the chapter has reached its minimum membership.
 *  c. The offer is an appointment she accepts or declines through her Volunteer Leadership Agreement. If she declines, the offered
 *     seat is freed and she stays on the waiting list: WDOS seats her in the seat she applied for when it becomes free.
 *  d. A serving leader is never moved to make room. Only vacant seats are ever offered, and that is checked again on the server
 *     at the moment HQ appoints. */
const PL_NEXT = ['country' => 'state', 'state' => 'lga', 'lga' => 'community', 'community' => 'chapter'];
const PL_SECRETARY = ['country' => 'country_secretary', 'state' => 'state_secretary', 'lga' => 'district_secretary', 'community' => 'cluster_secretary', 'chapter' => 'chapter_secretary'];
const PL_GROUPS = [1 => 'Same level, nearby', 2 => 'One level below, in her own area', 3 => 'Administrative Secretary', 4 => 'Her chapter'];
const PL_LEVEL_OF = ['country' => 'country', 'state_region' => 'state', 'lga' => 'lga', 'community_cluster' => 'community', 'chapter' => 'chapter'];

/** Everything placement needs to know about her. */
function pl_ctx(int $uid): ?array {
  $u = row('SELECT * FROM users WHERE id=?', [$uid]); if (!$u || !$u['country_code'] || !in_array($u['network'], ['WGMN', 'WNNN'], true)) return null;
  $cc = (string) $u['country_code']; $country = row("SELECT id, name FROM org_units WHERE level='country' AND country_code=?", [$cc]); if (!$country) return null;
  $st = row("SELECT id, name FROM org_units WHERE id=? AND level='state_region'", [(int) $u['org_unit_id']]);
  $code = ''; if ($st && function_exists('st_states')) foreach (st_states($cc) as [$nm, $c]) if (ob_norm((string) $nm) === ob_norm((string) $st['name'])) { $code = (string) $c; break; }
  $act = row("SELECT * FROM activations WHERE user_id=? AND route='direct' AND status='submitted' ORDER BY id DESC LIMIT 1", [$uid]);
  $level = $act ? (PL_LEVEL_OF[(string) val('SELECT level FROM positions WHERE code=?', [$act['position_code']])] ?? '') : '';
  if ($level === '' && ($in = row('SELECT * FROM intakes WHERE user_id=? ORDER BY id DESC LIMIT 1', [$uid]))) $level = ob_level($in);
  $chap = (int) ($u['chapter_id'] ?? 0) ? row('SELECT * FROM chapters WHERE id=?', [(int) $u['chapter_id']]) : null;
  return ['u' => $u, 'cc' => $cc, 'net' => $u['network'], 'dia' => function_exists('is_diaspora') && is_diaspora($cc), 'country' => $country, 'state' => $st, 'state_code' => $code,
    'lga' => trim((string) $u['lga']), 'community' => trim((string) $u['community']), 'chapter' => $chap, 'applied' => $level, 'activation' => $act];
}
/** The free seat of a place: the principal if nobody holds it, else the deputy or assistant, else null. Never a held seat. */
function pl_free(array $x, array $codes, int $unit, string $area, ?int $chapterId = null): ?string {
  foreach ($codes as $c) if (!$unit || !fw_seat_holder(['user_id' => (int) $x['u']['id'], 'position_code' => $c, 'network' => $x['net'], 'org_unit_id' => $unit, 'area_label' => $area, 'chapter_id' => $chapterId])) return $c;
  return null;
}
function pl_opt(array $x, int $group, string $code, string $stateName, string $area, array $place, string $label, ?int $chapterId = null): array {
  $unitLabel = $stateName !== '' ? $stateName : $x['country']['name'];
  return ['key' => implode('|', [$code, $stateName, $area, (string) ($chapterId ?? '')]), 'group' => $group, 'group_label' => PL_GROUPS[$group], 'position' => $code,
    'title' => position_title($code, $x['net']) . ', ' . ($area !== '' ? $area . ', ' : '') . $unitLabel, 'state' => $stateName, 'area' => $area, 'place' => $place, 'chapter_id' => $chapterId, 'note' => $label];
}
/** The offers HQ may make, in the agreed order, at the level she applied for (or the level HQ chooses). Only vacant seats. */
function pl_options(int $uid, string $level = ''): array {
  $x = pl_ctx($uid); if (!$x) return ['ok' => false, 'issue' => 'Her country or network is missing; correct her details first.', 'options' => []];
  $level = $level !== '' ? $level : $x['applied']; $out = []; $notes = [];
  if (!isset(PL_SECRETARY[$level])) return ['ok' => true, 'level' => '', 'applied' => $x['applied'], 'options' => [], 'notes' => ['Choose the level to place her at.'], 'diaspora' => $x['dia']];
  $cc = $x['cc']; $stName = $x['state'] ? (string) $x['state']['name'] : ''; $stUnit = $x['state'] ? (int) $x['state']['id'] : 0;
  $codes = fn(string $lv) => ob_positions($lv, $cc);
  $unitOf = fn(string $name) => $name === '' ? (int) $x['country']['id'] : (int) (lm_unit_find($cc, $name) ?? 0);      // 0 = the state is not in the structure yet: its seats are free
  $limit = 8;
  // 1. same level, nearby
  if ($level === 'country') $notes[] = 'A country has one Country Representative or Lead seat pair; there is no nearby seat at that level.';
  elseif ($level === 'state') {
    if ($x['dia']) $notes[] = 'The diaspora has no state tier.';
    else foreach (function_exists('st_states') ? st_states($cc) : [] as [$nm]) { if (count($out) >= $limit) break; if (ob_norm((string) $nm) === ob_norm($stName)) continue;
      if ($c = pl_free($x, $codes('state'), $unitOf((string) $nm), '')) $out[] = pl_opt($x, 1, $c, (string) $nm, '', [], 'Vacant in ' . $nm); }
  } elseif ($level === 'lga') {
    if (!$x['state'] && !$x['dia']) $notes[] = 'Her state is not set, so nearby districts cannot be listed.';
    elseif ($x['dia']) $notes[] = 'Diaspora cities are opened as women come forward; HQ can name a nearby city in the appointment.';
    else { $n = 0; foreach (st_districts($cc, $stName, $x['state_code']) as [$d]) { if ($n >= $limit) break; if (ob_norm((string) $d) === ob_norm($x['lga'])) continue;
      if ($c = pl_free($x, $codes('lga'), $stUnit, (string) $d)) { $out[] = pl_opt($x, 1, $c, $stName, (string) $d, ['lga' => (string) $d], 'Vacant LGA or district in ' . $stName); $n++; } } }
  } elseif ($level === 'community') {
    if ($x['dia']) $notes[] = 'The diaspora has no ward tier.';
    elseif (!$x['state'] || $x['lga'] === '') $notes[] = 'Her state or LGA is not set, so nearby wards cannot be listed.';
    else { $n = 0; foreach ((array) st_wards($cc, $stName, $x['state_code'], $x['lga'], '') as $w) { if ($n >= $limit) break; if (ob_norm((string) $w) === ob_norm($x['community'])) continue;
      if ($c = pl_free($x, $codes('community'), $stUnit, (string) $w)) { $out[] = pl_opt($x, 1, $c, $stName, (string) $w, ['lga' => $x['lga'], 'community' => (string) $w], 'Vacant ward in ' . $x['lga']); $n++; } } }
  } elseif ($level === 'chapter' && $x['chapter']) {
    $min = function_exists('policy_int') ? max(1, policy_int('chapter_min_active')) : 30;
    foreach (rows("SELECT * FROM chapters WHERE network=? AND country_code=? AND lga=? AND id<>? AND members>=? AND merged_into IS NULL ORDER BY members DESC LIMIT 8", [$x['net'], $cc, (string) $x['chapter']['lga'], (int) $x['chapter']['id'], $min]) as $ch)
      if ($c = pl_free($x, ['chapter_lead', 'assistant_chapter_lead'], $stUnit ?: (int) $x['country']['id'], (string) $ch['name'], (int) $ch['id'])) $out[] = pl_opt($x, 1, $c, $stName, (string) $ch['name'], ['lga' => (string) $ch['lga'], 'community' => (string) $ch['community']], 'Nearby chapter with ' . $ch['members'] . ' members', (int) $ch['id']);
  }
  // 2. one level below, in her own area
  $below = PL_NEXT[$level] ?? '';
  if ($x['dia'] && $below === 'state') $below = 'lga';           // diaspora: Country > City > Chapter
  if ($x['dia'] && $below === 'community') $below = 'chapter';
  if ($below === 'state' && $x['state']) { if ($c = pl_free($x, $codes('state'), $stUnit, '')) $out[] = pl_opt($x, 2, $c, $stName, '', [], 'Her own state or region'); }
  elseif ($below === 'lga' && $x['lga'] !== '') { if ($c = pl_free($x, $codes('lga'), $stUnit ?: (int) $x['country']['id'], $x['lga'])) $out[] = pl_opt($x, 2, $c, $stName, $x['lga'], ['lga' => $x['lga']], 'Her own ' . ($x['dia'] ? 'city' : 'LGA or district')); }
  elseif ($below === 'community' && $x['community'] !== '') { if ($c = pl_free($x, $codes('community'), $stUnit, $x['community'])) $out[] = pl_opt($x, 2, $c, $stName, $x['community'], ['lga' => $x['lga'], 'community' => $x['community']], 'Her own ward or community'); }
  elseif ($below !== '' && $below !== 'chapter') $notes[] = 'Her place one level below is not recorded on her profile.';
  // 3. Administrative Secretary at the level she applied for, in her own place
  $secArea = ['country' => '', 'state' => '', 'lga' => $x['lga'], 'community' => $x['community'], 'chapter' => $x['chapter'] ? (string) $x['chapter']['name'] : ''][$level];
  $secUnit = $level === 'country' ? (int) $x['country']['id'] : ($stUnit ?: ($x['dia'] ? (int) $x['country']['id'] : 0));
  if ($level === 'state' && $x['dia']) {}
  elseif ($level !== 'country' && !$secUnit) $notes[] = 'Her state is not set, so the secretary seat cannot be placed.';
  elseif (in_array($level, ['lga', 'community', 'chapter'], true) && $secArea === '') $notes[] = 'Her ' . ($level === 'chapter' ? 'chapter' : 'place') . ' is not recorded, so the secretary seat cannot be placed.';
  elseif ($c = pl_free($x, [PL_SECRETARY[$level]], $secUnit, $secArea, $level === 'chapter' && $x['chapter'] ? (int) $x['chapter']['id'] : null))
    $out[] = pl_opt($x, 3, $c, $level === 'country' ? '' : $stName, $secArea, ['lga' => in_array($level, ['lga', 'community', 'chapter'], true) ? $x['lga'] : '', 'community' => in_array($level, ['community', 'chapter'], true) ? $x['community'] : ''], 'Administrative Secretary, ' . ($level === 'lga' && $x['dia'] ? 'city' : $level) . ' level', $level === 'chapter' && $x['chapter'] ? (int) $x['chapter']['id'] : null);
  // 4. her chapter, once it has reached its minimum
  if ($x['chapter']) {
    $min = function_exists('policy_int') ? max(1, policy_int('chapter_min_active')) : 30; $ch = $x['chapter'];
    if ((int) $ch['members'] >= $min) { if ($c = pl_free($x, ['chapter_lead', 'assistant_chapter_lead'], $stUnit ?: (int) $x['country']['id'], (string) $ch['name'], (int) $ch['id'])) $out[] = pl_opt($x, 4, $c, $stName, (string) $ch['name'], ['lga' => (string) $ch['lga'], 'community' => (string) $ch['community']], 'Her chapter has ' . $ch['members'] . ' members', (int) $ch['id']); }
    else $notes[] = 'Her chapter, ' . $ch['name'] . ', has ' . $ch['members'] . ' of the ' . $min . ' members it needs before a Chapter ' . ($x['net'] === 'WGMN' ? 'Coordinator' : 'Lead') . ' is seated.';
  } else $notes[] = 'She is not in a chapter yet.';
  return ['ok' => true, 'level' => $level, 'applied' => $x['applied'], 'diaspora' => $x['dia'], 'waiting_for' => $x['activation'] ? position_title($x['activation']['position_code'], $x['net']) : null, 'options' => $out, 'notes' => $notes];
}
const PL_MAIL = [
  'en' => ['s' => 'WODDI: you have been offered %s', 'b' => 'WODDI Headquarters has offered you the leadership seat of <b>%s</b>.', 'a' => 'Sign in to WDOS to accept it through your Volunteer Leadership Agreement, or to decline it. If you decline, you stay on the waiting list for the seat you applied for, and WDOS appoints you to it as soon as it is free.', 'btn' => 'Open WDOS', 'dear' => 'Dear %s,', 'end' => 'No Woman Is Left Out.'],
  'fr' => ['s' => 'WODDI : un poste vous est proposé, %s', 'b' => 'Le siège de WODDI vous propose le poste de responsable <b>%s</b>.', 'a' => 'Connectez-vous à WDOS pour l\'accepter par votre Accord de responsable bénévole, ou pour le refuser. Si vous refusez, vous restez sur la liste d\'attente du poste demandé et WDOS vous y nomme dès qu\'il est libre.', 'btn' => 'Ouvrir WDOS', 'dear' => 'Chère %s,', 'end' => 'Aucune femme n\'est laissée de côté.'],
  'pt' => ['s' => 'WODDI: foi-lhe oferecido o cargo de %s', 'b' => 'A sede da WODDI oferece-lhe o cargo de liderança de <b>%s</b>.', 'a' => 'Entre no WDOS para o aceitar através do seu Acordo de Liderança Voluntária, ou para o recusar. Se recusar, continua na lista de espera do lugar que pediu e o WDOS nomeia-a logo que fique livre.', 'btn' => 'Abrir o WDOS', 'dear' => 'Cara %s,', 'end' => 'Nenhuma mulher fica de fora.'],
  'ar' => ['s' => 'WODDI: عُرض عليكِ منصب %s', 'b' => 'يعرض عليكِ مقر WODDI منصب القيادة <b>%s</b>.', 'a' => 'سجّلي الدخول إلى WDOS لقبوله عبر اتفاقية القيادة التطوعية، أو لرفضه. إذا رفضتِ، تبقين على قائمة الانتظار للمنصب الذي تقدّمتِ له، ويعيّنكِ WDOS فيه حين يشغر.', 'btn' => 'فتح WDOS', 'dear' => 'عزيزتي %s،', 'end' => 'لا تُترك أي امرأة خلف الركب.'],
  'sw' => ['s' => 'WODDI: umepewa nafasi ya %s', 'b' => 'Makao Makuu ya WODDI yanakupa nafasi ya uongozi ya <b>%s</b>.', 'a' => 'Ingia kwenye WDOS kuikubali kupitia Makubaliano yako ya Uongozi wa Kujitolea, au kuikataa. Ukiikataa, unabaki kwenye orodha ya kusubiri ya nafasi uliyoomba, na WDOS inakuteua mara itakapokuwa wazi.', 'btn' => 'Fungua WDOS', 'dear' => 'Mpendwa %s,', 'end' => 'Hakuna mwanamke anayeachwa nyuma.'],
];
/** HQ appoints her to one of the offered seats. The option is recomputed and checked vacant here, never taken from the browser. */
function pl_place(array $me, int $uid, string $key, string $level): array {
  $o = pl_options($uid, $level); $pick = null;
  foreach ($o['options'] ?? [] as $op) if ($op['key'] === $key) { $pick = $op; break; }
  if (!$pick) fail(409, 'That seat is no longer free. Refresh to see the seats still open.', 'not_free');
  $x = pl_ctx($uid); if (current_seat($uid)) fail(409, 'She already holds a seat.', 'seated');
  $unit = $pick['position'] === 'country_rep' || str_starts_with($pick['position'], 'deputy_country') || $pick['position'] === 'country_secretary' ? (int) $x['country']['id'] : ($pick['state'] !== '' ? lm_unit($x['cc'], $pick['state']) : (int) $x['country']['id']);
  if (fw_seat_holder(['user_id' => $uid, 'position_code' => $pick['position'], 'network' => $x['net'], 'org_unit_id' => $unit, 'area_label' => $pick['area'], 'chapter_id' => $pick['chapter_id']])) fail(409, 'That seat is no longer free. Refresh to see the seats still open.', 'not_free');
  $title = seat_open($uid, $pick['position'], $x['net'], $unit, $pick['area'], 'appointed', (int) $me['id'], $pick['place']);
  $sid = (int) val('SELECT id FROM seats WHERE user_id=? AND ends_at IS NULL', [$uid]);
  if ($pick['chapter_id']) q('UPDATE seats SET chapter_id=? WHERE id=?', [(int) $pick['chapter_id'], $sid]);
  log_activity((int) $me['id'], $uid, 'placement_offered', $title . ' (' . $pick['group_label'] . ')', 'seat', $sid);
  if ($in = row("SELECT id FROM intakes WHERE user_id=? ORDER BY id DESC LIMIT 1", [$uid])) {
    q("UPDATE intakes SET status='appointed', status_at=?, updated_at=? WHERE id=?", [now(), now(), (int) $in['id']]);
    q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,?,?,?)', [(int) $in['id'], now(), (int) $me['id'], 'appointed', mb_substr('Placed under the placement protocol: ' . $title . ' (' . $pick['group_label'] . '). She accepts or declines through her Agreement.', 0, 600)]);
  }
  $u = $x['u']; $l = in_array($u['lang'] ?? '', array_keys(PL_MAIL), true) ? $u['lang'] : 'en'; $m = PL_MAIL[$l]; $e = fn($s) => htmlspecialchars((string) $s);
  if (filter_var($u['email'], FILTER_VALIDATE_EMAIL) && !preg_match('/\.(invalid|test|local)$/', (string) $u['email'])) {
    $html = '<div' . ($l === 'ar' ? ' dir="rtl"' : '') . ' style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#231019">' . (function_exists('mail_logo') ? mail_logo() : '')
      . '<div style="border-top:6px solid #D4006A;border-bottom:3px solid #7CB518;padding:18px 4px"><p>' . $e(sprintf($m['dear'], $u['first_name'])) . '</p><p>' . sprintf($m['b'], $e($title)) . '</p><p>' . $e($m['a']) . '</p>'
      . '<p style="margin:22px 0"><a href="' . $e(app_origin() . '/#/appointment') . '" style="background:#D4006A;color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:bold;display:inline-block">' . $e($m['btn']) . '</a></p><p><b>' . $e($m['end']) . '</b></p></div></div>';
    mail_queue((string) $u['email'], trim($u['first_name'] . ' ' . $u['last_name']), sprintf($m['s'], $title), $html);
  }
  after_response(function () { mail_drain(10); push_drain(10); });
  return ['ok' => true, 'title' => $title];
}
/** She declined a placement offer: the offered seat is freed and she stays on the waiting list for the seat she applied for. */
function pl_declined(int $uid, int $seatId): bool {
  if (!val("SELECT 1 FROM activity_log WHERE action='placement_offered' AND ref_type='seat' AND ref_id=?", [$seatId])) return false;
  q('UPDATE seats SET ends_at=? WHERE id=? AND ends_at IS NULL', [now(), $seatId]);
  log_activity($uid, $uid, 'placement_declined', 'Returned to the waiting list', 'seat', $seatId);
  if ($in = row("SELECT id FROM intakes WHERE user_id=? ORDER BY id DESC LIMIT 1", [$uid])) { q("UPDATE intakes SET status='registered', updated_at=? WHERE id=?", [now(), (int) $in['id']]); q('INSERT INTO intake_log (intake_id,at,by_id,status,note) VALUES (?,?,?,?,?)', [(int) $in['id'], now(), $uid, 'registered', 'She declined the seat offered and is back on the waiting list. HQ may offer the next option.']); }
  return true;
}
/** Applicants HQ still has to place: onboarded leadership forms with no seat. Overdue after 7 days; HQ is told once per person. */
function pl_due_tick(): int {
  $n = 0; $cut = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
  foreach (rows("SELECT i.id, i.ref, i.user_id, CONCAT(u.first_name,' ',u.last_name) nm FROM intakes i JOIN users u ON u.id=i.user_id WHERE i.kind<>'membership' AND i.status='registered' AND i.status_at<? AND i.is_test=0
                 AND NOT EXISTS (SELECT 1 FROM seats s WHERE s.user_id=i.user_id AND s.ends_at IS NULL) LIMIT 200", [$cut]) as $r) {
    if (val("SELECT 1 FROM activity_log WHERE action='placement_overdue' AND ref_type='intake' AND ref_id=?", [(int) $r['id']])) continue;
    log_activity(null, (int) $r['user_id'], 'placement_overdue', 'Not placed within 7 days', 'intake', (int) $r['id']);
    notify_hq('activation', 'Placement overdue: ' . $r['nm'], 'She was onboarded more than 7 days ago and is still waiting to be placed. Form ' . $r['ref'] . '.', '#/hq/intakes/' . $r['id']); $n++;
  }
  return $n;
}
