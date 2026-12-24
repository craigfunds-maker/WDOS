<?php
declare(strict_types=1);
/* v109.124 (Azeez, 20 Dec 2026): everything HQ sends to the volunteer leaders is followed.
 * An "item" is something sent (an announcement, the minutes of a WDOS Live meeting). Each item keeps the list of people it went to
 * (eng_recipients, with the languages each one reads and a private token for her email links) and what each one did with it
 * (eng_events): email opened or clicked, seen in WDOS, opened a file, started the video and how far she watched, the captions language
 * she chose, read the transcript, answered a poll, filled the form, confirmed she read it, and the reminders WDOS sent her.
 * HQ reads it per item as a report (screen, CSV and PDF). When too few have done what the item asks, WDOS follows up by itself,
 * gently: at most two reminders, only to those who have not done it, never at night where she lives, never more than three reminders
 * of any kind in a week, and never once she has done it. */

require_once __DIR__ . '/pdf_fns.php';
const ENG_GROUPS = ['leaders:WGMN' => 'WGMN leaders', 'leaders:WNNN' => 'WNNN leaders', 'members:WGMN' => 'WGMN members', 'members:WNNN' => 'WNNN members', 'envoys' => 'WODDI Envoys', 'hq' => 'WODDI HQ staff'];
const ENG_LANGS = ['en', 'ar', 'fr', 'pt', 'sw'];

/** SQL on users u for a mix of groups (empty: no restriction). */
function eng_groups_where(array $groups): array {
  $w = []; $p = [];
  foreach ($groups as $g) {
    if (preg_match('/^leaders:(WGMN|WNNN)$/', $g, $m)) { $w[] = 'EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL AND s.network=?)'; $p[] = $m[1]; }
    elseif (preg_match('/^members:(WGMN|WNNN)$/', $g, $m)) { $w[] = "(u.role='member' AND u.network=? AND NOT EXISTS (SELECT 1 FROM seats s2 WHERE s2.user_id=u.id AND s2.ends_at IS NULL))"; $p[] = $m[1]; }
    elseif ($g === 'envoys') $w[] = "u.role='envoy'";
    elseif ($g === 'hq') $w[] = "u.role IN ('hq_admin','super_admin')";
  }
  return [$w ? '(' . implode(' OR ', $w) . ')' : '', $p];
}
function eng_groups_in($raw): array { return array_values(array_intersect(array_keys(ENG_GROUPS), array_map('strval', is_array($raw) ? $raw : explode(',', (string) $raw)))); }
/** The languages a person reads: the one she chose in WDOS, and those of her country (French in Senegal, Swahili in Kenya ...). */
function eng_person_langs(string $lang, string $cc): array {
  $l = array_values(array_unique(array_merge([in_array($lang, ENG_LANGS, true) ? $lang : 'en'], ann_country_langs($cc))));
  return array_values(array_intersect($l, ENG_LANGS));
}

/* ---- items and recipients ---- */
function eng_token(): string { return substr(bin2hex(random_bytes(16)), 0, 24); }
/** Keep the list of who an item went to. Safe to call twice: people already on it keep their token. */
function eng_register(string $kind, int $ref, string $title, string $where, array $wp, ?int $by, bool $smart, bool $trackedEmail = true, ?string $sentAt = null): int {
  q('INSERT IGNORE INTO eng_items (kind,ref_id,title,sent_at,smart,tracked_email,created_by) VALUES (?,?,?,?,?,?,?)', [$kind, $ref, mb_substr($title, 0, 190), $sentAt ?? now(), $smart ? 1 : 0, $trackedEmail ? 1 : 0, $by]);
  $people = rows("SELECT u.id, u.lang, u.country_code FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE ($where) LIMIT 20000", $wp); $n = 0;
  foreach (array_chunk($people, 200) as $part) {
    $vals = []; $args = [];
    foreach ($part as $x) { $vals[] = '(?,?,?,?,?)'; array_push($args, $kind, $ref, (int) $x['id'], implode(',', eng_person_langs((string) $x['lang'], (string) $x['country_code'])), eng_token()); }
    $n += q('INSERT IGNORE INTO eng_recipients (kind,ref_id,user_id,langs,token) VALUES ' . implode(',', $vals), $args)->rowCount();
  }
  return $n;
}
/** Something she did with an item. Only for people it was sent to; the first time and how many times are both kept. */
function eng_event(string $kind, int $ref, int $uid, string $event, string $detail = ''): void {
  try {
    q('INSERT INTO eng_events (kind,ref_id,user_id,event,detail,first_at,last_at,times) SELECT ?,?,?,?,?,?,?,1 FROM eng_recipients WHERE kind=? AND ref_id=? AND user_id=?
       ON DUPLICATE KEY UPDATE last_at=VALUES(last_at), times=times+1', [$kind, $ref, $uid, mb_substr($event, 0, 24), mb_substr($detail, 0, 40), now(), now(), $kind, $ref, $uid]);
  } catch (PDOException $e) { /* before migration 072 */ }
}

/* ---- email: each person in her language, with links that tell HQ she opened it ---- */
function eng_mail_left(): int {
  // v109.132: the real allowance, as Brevo reports it (cached 10 minutes). The old count of every row queued this month, failures
  // included, said 0 while Brevo still had thousands of sends, so a broadcast would have been marked "no credits" and never emailed.
  $real = eng_brevo_credits(); if ($real !== null) return max(0, $real - (int) val("SELECT COUNT(*) FROM mail_outbox WHERE status IN ('queued','sending')"));
  $budget = (int) (cfg('MAIL_MONTHLY_BUDGET') ?: 4500);
  return max(0, $budget - (int) val("SELECT COUNT(*) FROM mail_outbox WHERE created_at >= ? AND status IN ('sent','queued','sending')", [gmdate('Y-m-01 00:00:00')]));
}
/** Sends left on the Brevo account (all send-limit plans), or null when Brevo cannot be asked. */
function eng_brevo_credits(): ?int {
  static $memo = false; if ($memo !== false) return $memo;
  $key = (string) cfg('BREVO_API_KEY'); if ($key === '') return $memo = null;
  $c = function_exists('setting') ? setting('brevo_credits_cache') : '';
  if ($c !== '' && ($j = json_decode($c, true)) && ($j['at'] ?? 0) > time() - 600) return $memo = (int) $j['n'];
  $url = preg_replace('#/smtp/email$#', '/account', (string) cfg('BREVO_API_URL', 'https://api.brevo.com/v3/smtp/email')) ?: 'https://api.brevo.com/v3/account';
  $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['api-key: ' . $key, 'Accept: application/json']]);
  $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  $j = $code === 200 && is_string($raw) ? json_decode($raw, true) : null;
  if (!is_array($j) || !isset($j['plan']) || !is_array($j['plan'])) return $memo = null;
  $n = 0; $any = false; foreach ($j['plan'] as $pl) if (($pl['creditsType'] ?? '') === 'sendLimit') { $n += (int) ($pl['credits'] ?? 0); $any = true; }
  if (!$any) return $memo = null;
  if (function_exists('set_setting')) set_setting('brevo_credits_cache', json_encode(['at' => time(), 'n' => $n]));
  return $memo = $n;
}
function eng_link(string $token): string { return app_origin() . '/api/t/c/' . $token; }
function eng_pixel(string $token): string { return '<img src="' . app_origin() . '/api/t/o/' . $token . '.gif" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px">'; }
/** The parts of an email that change with her language. */
const ENG_MAIL = [
  'en' => ['dear' => 'Dear', 'open' => 'Open in WDOS', 'video' => 'Watch the video', 'poll' => 'Answer the poll', 'form' => 'Fill in the form', 'also' => 'In %s', 'r1' => 'In case you missed it', 'r2' => 'A gentle reminder', 'do_seen' => 'Please open it in WDOS when you have a moment.', 'do_video' => 'Please watch the video in WDOS. It has captions in your language.', 'do_poll' => 'Please answer the poll in WDOS. It takes a minute.', 'do_form' => 'Please fill in the form in WDOS. Your answers help WODDI plan.', 'minutes' => 'The minutes of the meeting are ready.'],
  'fr' => ['dear' => 'Chère', 'open' => 'Ouvrir dans WDOS', 'video' => 'Regarder la vidéo', 'poll' => 'Répondre au sondage', 'form' => 'Remplir le formulaire', 'also' => 'En %s', 'r1' => 'Au cas où vous l\'auriez manqué', 'r2' => 'Un petit rappel', 'do_seen' => 'Ouvrez-le dans WDOS quand vous avez un moment.', 'do_video' => 'Regardez la vidéo dans WDOS. Elle a des sous-titres dans votre langue.', 'do_poll' => 'Répondez au sondage dans WDOS. Cela prend une minute.', 'do_form' => 'Remplissez le formulaire dans WDOS. Vos réponses aident WODDI à planifier.', 'minutes' => 'Le compte rendu de la réunion est prêt.'],
  'pt' => ['dear' => 'Cara', 'open' => 'Abrir no WDOS', 'video' => 'Ver o vídeo', 'poll' => 'Responder à sondagem', 'form' => 'Preencher o formulário', 'also' => 'Em %s', 'r1' => 'Caso não tenha visto', 'r2' => 'Um pequeno lembrete', 'do_seen' => 'Abra-o no WDOS quando tiver um momento.', 'do_video' => 'Veja o vídeo no WDOS. Tem legendas na sua língua.', 'do_poll' => 'Responda à sondagem no WDOS. Leva um minuto.', 'do_form' => 'Preencha o formulário no WDOS. As suas respostas ajudam a WODDI a planear.', 'minutes' => 'A ata da reunião está pronta.'],
  'ar' => ['dear' => 'عزيزتي', 'open' => 'افتحي في WDOS', 'video' => 'شاهدي الفيديو', 'poll' => 'أجيبي عن الاستطلاع', 'form' => 'املئي الاستمارة', 'also' => 'بـ%s', 'r1' => 'إن فاتك ذلك', 'r2' => 'تذكير لطيف', 'do_seen' => 'يرجى فتحه في WDOS عندما يتاح لك الوقت.', 'do_video' => 'يرجى مشاهدة الفيديو في WDOS. فيه ترجمة بلغتك.', 'do_poll' => 'يرجى الإجابة عن الاستطلاع في WDOS. يستغرق دقيقة.', 'do_form' => 'يرجى ملء الاستمارة في WDOS. إجاباتك تساعد WODDI على التخطيط.', 'minutes' => 'محضر الاجتماع جاهز.'],
  'sw' => ['dear' => 'Mpendwa', 'open' => 'Fungua kwenye WDOS', 'video' => 'Tazama video', 'poll' => 'Jibu kura ya maoni', 'form' => 'Jaza fomu', 'also' => 'Kwa %s', 'r1' => 'Iwapo uliikosa', 'r2' => 'Ukumbusho mdogo', 'do_seen' => 'Tafadhali ifungue kwenye WDOS ukipata nafasi.', 'do_video' => 'Tafadhali tazama video kwenye WDOS. Ina maandishi kwa lugha yako.', 'do_poll' => 'Tafadhali jibu kura ya maoni kwenye WDOS. Inachukua dakika moja.', 'do_form' => 'Tafadhali jaza fomu kwenye WDOS. Majibu yako yanaisaidia WODDI kupanga.', 'minutes' => 'Kumbukumbu za mkutano ziko tayari.'],
];
const ENG_LANG_NAMES = ['en' => ['en' => 'English', 'fr' => 'anglais', 'pt' => 'inglês', 'ar' => 'الإنجليزية', 'sw' => 'Kiingereza'], 'fr' => ['en' => 'French', 'fr' => 'français', 'pt' => 'francês', 'ar' => 'الفرنسية', 'sw' => 'Kifaransa'],
  'pt' => ['en' => 'Portuguese', 'fr' => 'portugais', 'pt' => 'português', 'ar' => 'البرتغالية', 'sw' => 'Kireno'], 'ar' => ['en' => 'Arabic', 'fr' => 'arabe', 'pt' => 'árabe', 'ar' => 'العربية', 'sw' => 'Kiarabu'], 'sw' => ['en' => 'Swahili', 'fr' => 'swahili', 'pt' => 'suaíli', 'ar' => 'السواحيلية', 'sw' => 'Kiswahili']];
function eng_w(string $lang, string $k): string { return ENG_MAIL[$lang][$k] ?? ENG_MAIL['en'][$k]; }

/** The email of an item, for one person: her language first, then the same message in the other language(s) she reads.
 *  $texts: lang => [title, html]. $button: the label key (open, video, poll, form). Leaders are emailed before members when
 *  the month's email credits are short; anyone not emailed is marked so HQ sees it. Returns how many were queued. */
function eng_mail_all(string $kind, int $ref, array $texts, string $button, string $prefix = ''): int {
  if (!mail_configured()) { q("UPDATE eng_recipients SET email_status='mail_off' WHERE kind=? AND ref_id=? AND email_status=''", [$kind, $ref]); return 0; }
  $left = eng_mail_left(); $n = 0;
  $people = rows("SELECT r.user_id, r.langs, r.token, u.email, u.first_name, u.lang, EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL) leader
                  FROM eng_recipients r JOIN users u ON u.id=r.user_id WHERE r.kind=? AND r.ref_id=? AND r.email_status='' AND u.status='active' ORDER BY leader DESC, r.user_id LIMIT 20000", [$kind, $ref]);
  foreach ($people as $p) {
    $uid = (int) $p['user_id']; $email = (string) $p['email'];
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/\.(invalid|test|local|example)$/i', $email)) { q("UPDATE eng_recipients SET email_status='no_email' WHERE kind=? AND ref_id=? AND user_id=?", [$kind, $ref, $uid]); continue; }
    if ($n >= $left) { q("UPDATE eng_recipients SET email_status='no_credits' WHERE kind=? AND ref_id=? AND user_id=?", [$kind, $ref, $uid]); continue; }
    $html = eng_mail_html($p, $texts, $button, $prefix);
    $first = (string) ($texts[eng_first_lang($p)][0] ?? $texts['en'][0] ?? '');
    $ok = mail_queue($email, (string) $p['first_name'], 'WDOS: ' . mb_substr(($prefix !== '' ? eng_w(eng_first_lang($p), $prefix) . ': ' : '') . $first, 0, 180), $html);
    q('UPDATE eng_recipients SET email_status=? WHERE kind=? AND ref_id=? AND user_id=?', [$ok ? 'queued' : 'not_sent', $kind, $ref, $uid]);
    if ($ok) $n++;
  }
  if ($n) after_response(fn() => mail_drain(30));
  return $n;
}
function eng_first_lang(array $p): string { $l = (string) ($p['lang'] ?? ''); return in_array($l, ENG_LANGS, true) ? $l : 'en'; }
function eng_mail_html(array $p, array $texts, string $button, string $prefix = '', string $extra = ''): string {
  $l = eng_first_lang($p); $langs = array_values(array_unique(array_merge([$l], explode(',', (string) $p['langs']))));
  $blocks = ''; $shown = 0;
  foreach ($langs as $x) {
    if (!isset($texts[$x]) || $shown >= 2) continue; [$tt, $hh] = $texts[$x]; $dir = $x === 'ar' ? ' dir="rtl" style="text-align:right"' : '';
    if ($shown === 1) $blocks .= '<hr style="border:0;border-top:1px solid #eee;margin:22px 0"><p style="color:#888;font-size:13px">' . htmlspecialchars(sprintf(eng_w($l, 'also'), ENG_LANG_NAMES[$x][$l] ?? $x)) . '</p>';
    $blocks .= '<div' . $dir . '><p style="font-size:17px"><b>' . htmlspecialchars((string) $tt) . '</b></p>' . $hh . '</div>'; $shown++;
  }
  if ($blocks === '' && isset($texts['en'])) $blocks = '<p style="font-size:17px"><b>' . htmlspecialchars((string) $texts['en'][0]) . '</b></p>' . $texts['en'][1];
  if ($prefix !== '') $blocks = '<p style="color:#D4006A;font-weight:600">' . htmlspecialchars(eng_w($l, $prefix)) . '</p>' . $blocks;
  // v109.126: the tracking picture and tracked link only for someone who said yes, where HQ switched tracking on for her country
  if (function_exists('priv_allowed') && !priv_allowed('email_tracking', (int) ($p['user_id'] ?? 0))) {
    $to = app_origin() . '/'; try { $r = row('SELECT kind, ref_id FROM eng_recipients WHERE token=?', [(string) $p['token']]); if ($r) $to .= eng_url((string) $r['kind'], (int) $r['ref_id']); } catch (PDOException $e) { }
    return mail_wrap(eng_w($l, 'dear') . ' ' . $p['first_name'] . ',', $blocks . $extra, eng_w($l, $button), $to);
  }
  return mail_wrap(eng_w($l, 'dear') . ' ' . $p['first_name'] . ',', $blocks . $extra . eng_pixel((string) $p['token']), eng_w($l, $button), eng_link((string) $p['token']));
}

const ENG_SEEN_SQL = "EXISTS (SELECT 1 FROM eng_events e WHERE e.kind=r.kind AND e.ref_id=r.ref_id AND e.user_id=r.user_id AND e.event IN ('seen','email_open','email_click','confirmed','video_play','poll','form','file'))";
/* ---- what each item asks of the people it reaches, and who has done it ---- */
function eng_item(string $kind, int $ref): array { $i = row('SELECT * FROM eng_items WHERE kind=? AND ref_id=?', [$kind, $ref]); if (!$i) fail(404, 'That item was not found.', 'not_found'); return $i; }
/** The one thing that counts as done: the form, else every poll, else watching half the video, else seeing it. */
function eng_goal(string $kind, int $ref): array {
  if ($kind === 'announcement') {
    try {
      if ($f = val('SELECT id FROM ann_forms WHERE announcement_id=? LIMIT 1', [$ref])) return ['form', "EXISTS (SELECT 1 FROM eng_events e WHERE e.kind='announcement' AND e.ref_id=r.ref_id AND e.user_id=r.user_id AND e.event='form')", 'do_form', 'form'];
      if (val('SELECT 1 FROM ann_polls WHERE announcement_id=? LIMIT 1', [$ref])) return ['poll', "EXISTS (SELECT 1 FROM eng_events e WHERE e.kind='announcement' AND e.ref_id=r.ref_id AND e.user_id=r.user_id AND e.event='poll')", 'do_poll', 'poll'];
      if (val("SELECT 1 FROM ann_videos WHERE announcement_id=? AND status='ready' LIMIT 1", [$ref])) return ['video', "EXISTS (SELECT 1 FROM eng_events e WHERE e.kind='announcement' AND e.ref_id=r.ref_id AND e.user_id=r.user_id AND e.event='video_q' AND e.detail IN ('50','75','100'))", 'do_video', 'video'];
    } catch (PDOException $e) { /* before migration 072 */ }
  }
  return ['seen', ENG_SEEN_SQL, 'do_seen', 'open'];
}
/** Demo testers are counted only in an item sent to the demo alone. */
function eng_demo_clause(string $kind, int $ref): string {
  $real = (int) val('SELECT COUNT(*) FROM eng_recipients r JOIN users u ON u.id=r.user_id WHERE r.kind=? AND r.ref_id=? AND u.is_demo=0', [$kind, $ref]);
  return $real > 0 ? ' AND u.is_demo=0' : '';
}
function eng_url(string $kind, int $ref): string { return $kind === 'minutes' ? '#/live/' . $ref : '#/announcements/' . $ref; }

/* ---- the report ---- */
function eng_report(string $kind, int $ref): array {
  $it = eng_item($kind, $ref); $demo = eng_demo_clause($kind, $ref); [$goal] = eng_goal($kind, $ref);
  $people = rows("SELECT r.user_id, r.langs, r.email_status, r.reminders, r.last_reminder_at, u.first_name, u.last_name, u.network, u.country_code, u.lang, u.role, u.is_demo,
                         (SELECT s.position_code FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL LIMIT 1) seat,
                         (SELECT p.level FROM seats s JOIN positions p ON p.code=s.position_code WHERE s.user_id=u.id AND s.ends_at IS NULL ORDER BY p.rank_no LIMIT 1) lvl
                  FROM eng_recipients r JOIN users u ON u.id=r.user_id WHERE r.kind=? AND r.ref_id=? $demo ORDER BY u.network, u.country_code, u.first_name LIMIT 20000", [$kind, $ref]);
  $ev = []; foreach (rows('SELECT user_id, event, detail, first_at, last_at, times FROM eng_events WHERE kind=? AND ref_id=?', [$kind, $ref]) as $e) $ev[(int) $e['user_id']][] = $e;
  $polls = $kind === 'announcement' ? rows('SELECT id, question, options, multi FROM ann_polls WHERE announcement_id=? ORDER BY id', [$ref]) : [];
  $form = $kind === 'announcement' ? row('SELECT id, title, questions FROM ann_forms WHERE announcement_id=? LIMIT 1', [$ref]) : null;
  $video = $kind === 'announcement' ? row("SELECT id, title, seconds, speech_lang FROM ann_videos WHERE announcement_id=? AND status='ready' LIMIT 1", [$ref]) : null;
  $sum = ['recipients' => 0, 'emailed' => 0, 'email_opened' => 0, 'email_clicked' => 0, 'seen' => 0, 'engaged' => 0, 'video_started' => 0, 'video_half' => 0, 'video_end' => 0, 'transcript' => 0,
    'voted' => 0, 'form' => 0, 'confirmed' => 0, 'goal' => 0, 'reminded' => 0, 'not_reached' => 0, 'other_langs' => 0];
  $by = ['group' => [], 'network' => [], 'level' => [], 'country' => [], 'lang' => []]; $list = [];
  $formQs = $form ? (json_decode((string) $form['questions'], true) ?: []) : []; $answersBy = [];
  if ($form) foreach (rows('SELECT user_id, answers FROM ann_form_answers WHERE form_id=?', [(int) $form['id']]) as $a) $answersBy[(int) $a['user_id']] = json_decode((string) $a['answers'], true) ?: [];
  $exceptions = [];
  foreach ($people as $p) {
    $uid = (int) $p['user_id']; $mine = $ev[$uid] ?? []; $has = function (string $e, ?array $details = null) use ($mine) { foreach ($mine as $x) if ($x['event'] === $e && ($details === null || in_array($x['detail'], $details, true))) return $x; return null; };
    $q = 0; foreach ($mine as $x) if ($x['event'] === 'video_q') $q = max($q, (int) $x['detail']);
    $engaged = (bool) array_filter($mine, fn($x) => !in_array($x['event'], ['reminded'], true));
    $done = match ($goal) { 'form' => (bool) $has('form'), 'poll' => (bool) $has('poll'), 'video' => $q >= 50, default => $engaged };
    $seenAt = ($has('seen')['first_at'] ?? null); $last = $mine ? max(array_column($mine, 'last_at')) : null;
    $grp = $p['seat'] ? $p['network'] . ' leaders' : ($p['role'] === 'envoy' ? 'WODDI Envoys' : (in_array($p['role'], ['hq_admin', 'super_admin'], true) ? 'WODDI HQ staff' : $p['network'] . ' members'));
    $langs = array_filter(explode(',', (string) $p['langs'])); $other = (bool) array_diff($langs, ['en']);
    $sum['recipients']++; if (in_array($p['email_status'], ['queued', 'sent'], true)) $sum['emailed']++; if ($has('email_open')) $sum['email_opened']++; if ($has('email_click')) $sum['email_clicked']++;
    if ($seenAt) $sum['seen']++; if ($engaged) $sum['engaged']++; else $sum['not_reached']++; if ($has('video_play')) $sum['video_started']++; if ($q >= 50) $sum['video_half']++; if ($q >= 100) $sum['video_end']++;
    if ($has('transcript')) $sum['transcript']++; if ($has('poll')) $sum['voted']++; if ($has('form')) $sum['form']++; if ($has('confirmed')) $sum['confirmed']++; if ($done) $sum['goal']++; if ((int) $p['reminders'] > 0) $sum['reminded']++; if ($other) $sum['other_langs']++;
    $lvl = ['country' => 'Country', 'state_region' => 'State or region', 'lga' => 'LGA or district', 'community_cluster' => 'Community cluster', 'chapter' => 'Chapter'][$p['lvl'] ?? ''] ?? ($p['seat'] ? 'Other leadership role' : 'Not a leader');
    if (isset($answersBy[$uid]) && ($ex = eng_exceptions($formQs, $answersBy[$uid]))) $exceptions[] = ['id' => $uid, 'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'network' => $p['network'], 'country' => function_exists('country_name') ? country_name((string) $p['country_code']) : $p['country_code'], 'level' => $lvl, 'demo' => (int) $p['is_demo'] === 1, 'reasons' => $ex];
    foreach (['group' => $grp, 'network' => (string) ($p['network'] ?: 'No network'), 'level' => $lvl, 'country' => function_exists('country_name') ? country_name((string) $p['country_code']) : (string) $p['country_code'], 'lang' => implode(' + ', array_map(fn($x) => ENG_LANG_NAMES[$x]['en'] ?? $x, $langs ?: ['en']))] as $k => $v) {
      $by[$k][$v] ??= ['name' => $v, 'recipients' => 0, 'engaged' => 0, 'goal' => 0]; $by[$k][$v]['recipients']++; if ($engaged) $by[$k][$v]['engaged']++; if ($done) $by[$k][$v]['goal']++;
    }
    $list[] = ['id' => $uid, 'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'group' => $grp, 'level' => $lvl, 'exception' => isset($answersBy[$uid]) && (bool) eng_exceptions($formQs, $answersBy[$uid]), 'title' => $p['seat'] && function_exists('dm_title_of') ? dm_title_of($uid) : '', 'network' => $p['network'],
      'country' => function_exists('country_name') ? country_name((string) $p['country_code']) : $p['country_code'], 'langs' => $langs, 'other_langs' => $other, 'demo' => (int) $p['is_demo'] === 1,
      'email' => $p['email_status'], 'email_opened' => $has('email_open')['first_at'] ?? null, 'email_clicked' => $has('email_click')['first_at'] ?? null, 'seen' => $seenAt,
      'video' => $q, 'video_started' => (bool) $has('video_play'), 'captions' => implode(',', array_column(array_filter($mine, fn($x) => $x['event'] === 'captions'), 'detail')), 'transcript' => (bool) $has('transcript'),
      'voted' => $has('poll')['first_at'] ?? null, 'form' => $has('form')['first_at'] ?? null, 'confirmed' => $has('confirmed')['first_at'] ?? null,
      'files' => count(array_filter($mine, fn($x) => $x['event'] === 'file')), 'reminders' => (int) $p['reminders'], 'last_reminder' => $p['last_reminder_at'], 'engaged' => $engaged, 'done' => $done, 'last_activity' => $last];
  }
  foreach ($by as &$b) { $b = array_values($b); usort($b, fn($x, $y) => $y['recipients'] <=> $x['recipients']); } unset($b);
  $pollOut = [];
  foreach ($polls as $pl) {
    $opts = json_decode((string) $pl['options'], true) ?: []; $counts = array_fill(0, count($opts), 0); $voters = 0;
    foreach (rows('SELECT v.choice FROM ann_poll_votes v JOIN users u ON u.id=v.user_id WHERE v.poll_id=?' . $demo, [(int) $pl['id']]) as $v) { $voters++; foreach (json_decode((string) $v['choice'], true) ?: [] as $c) if (isset($counts[(int) $c])) $counts[(int) $c]++; }
    $pollOut[] = ['id' => (int) $pl['id'], 'question' => $pl['question'], 'options' => $opts, 'counts' => $counts, 'voters' => $voters, 'multi' => (int) $pl['multi'] === 1];
  }
  $formOut = null;
  if ($form) {
    $qs = json_decode((string) $form['questions'], true) ?: []; $answers = rows('SELECT a.user_id, a.answers, a.answered_at FROM ann_form_answers a JOIN users u ON u.id=a.user_id WHERE a.form_id=?' . $demo, [(int) $form['id']]);
    $summary = [];
    foreach ($qs as $qq) {
      $s = ['id' => $qq['id'], 'label' => $qq['label'], 'type' => $qq['type'], 'answered' => 0];
      if (in_array($qq['type'], ['choice', 'multi', 'yesno', 'referral'], true)) { $opts = in_array($qq['type'], ['yesno', 'referral'], true) ? ['Yes', 'No'] : ($qq['options'] ?? []); $s['options'] = $opts; $s['counts'] = array_fill(0, count($opts), 0); }
      foreach ($answers as $a) { $v = (json_decode((string) $a['answers'], true) ?: [])[$qq['id']] ?? null; if ($v === null || $v === '' || $v === []) continue; $s['answered']++;
        if ($qq['type'] === 'rows') { $s['rows'] = ($s['rows'] ?? 0) + ($v === 'none' ? 0 : count((array) $v)); if ($v === 'none') $s['none'] = ($s['none'] ?? 0) + 1; }
        if (isset($s['counts'])) foreach ((array) $v as $c) { $i = in_array($qq['type'], ['yesno', 'referral'], true) ? ($c === 'yes' || $c === true ? 0 : 1) : (int) $c; if (isset($s['counts'][$i])) $s['counts'][$i]++; } }
      $summary[] = $s;
    }
    $formOut = ['id' => (int) $form['id'], 'title' => $form['title'], 'responses' => count($answers), 'questions' => $summary];
  }
  $goalLabel = ['form' => 'Filled in the form', 'poll' => 'Answered the poll', 'video' => 'Watched at least half the video', 'seen' => 'Opened it (in WDOS or by email)'][$goal];
  return ['item' => ['kind' => $kind, 'id' => $ref, 'title' => $it['title'], 'sent_at' => $it['sent_at'], 'smart' => (int) $it['smart'] === 1, 'tracked_email' => (int) $it['tracked_email'] === 1, 'url' => eng_url($kind, $ref),
      'goal' => $goal, 'goal_label' => $goalLabel, 'demo_only' => $demo === '', 'first_after_h' => (int) ($it['first_after_h'] ?? 48), 'hq_followup' => eng_hq_followup_get($kind, $ref)], 'summary' => $sum + ['exceptions' => count($exceptions)], 'by' => $by, 'exceptions' => $exceptions, 'polls' => $pollOut, 'form' => $formOut,
    'video' => $video ? ['id' => (int) $video['id'], 'title' => $video['title'], 'seconds' => (int) $video['seconds'], 'caption_langs' => array_column(rows('SELECT DISTINCT lang FROM ann_video_cues WHERE video_id=?', [(int) $video['id']]), 'lang')] : null,
    'reminders' => rows("SELECT detail stage, COUNT(*) n, MIN(first_at) first_at FROM eng_events WHERE kind=? AND ref_id=? AND event='reminded' GROUP BY detail ORDER BY detail", [$kind, $ref]), 'people' => $list];
}
/** All items, newest first, with the main figures. Minutes of WDOS Live meetings sent before this release are added (their emails were not tracked). */
function eng_list(): array {
  try {
    foreach (rows("SELECT m.id, m.title, m.minutes_at, m.host_id FROM live_meetings m LEFT JOIN eng_items i ON i.kind='minutes' AND i.ref_id=m.id WHERE m.minutes_status='ready' AND m.minutes_sent>0 AND i.ref_id IS NULL LIMIT 50") as $m) {
      $lm = live_get((int) $m['id']); [$w, $p] = live_aud_where($lm);
      eng_register('minutes', (int) $m['id'], 'Minutes: ' . $m['title'], "(u.id=? OR $w OR u.id IN (SELECT user_id FROM live_attendance WHERE meeting_id=" . (int) $m['id'] . ' AND user_id IS NOT NULL))', array_merge([(int) $m['host_id']], $p), (int) $m['host_id'], false, false, (string) ($m['minutes_at'] ?: now()));
    }
  } catch (Throwable $e) { /* before WDOS Live */ }
  $out = [];
  foreach (rows('SELECT * FROM eng_items ORDER BY sent_at DESC LIMIT 200') as $i) {
    $kind = (string) $i['kind']; $ref = (int) $i['ref_id']; $demo = eng_demo_clause($kind, $ref); [$goal, $goalSql] = eng_goal($kind, $ref);
    $c = row("SELECT COUNT(*) n, COALESCE(SUM(EXISTS (SELECT 1 FROM eng_events e WHERE e.kind=r.kind AND e.ref_id=r.ref_id AND e.user_id=r.user_id AND e.event<>'reminded')),0) engaged, COALESCE(SUM($goalSql),0) goal,
              COALESCE(SUM(r.email_status IN ('queued','sent')),0) emailed, COALESCE(SUM(r.reminders>0),0) reminded FROM eng_recipients r JOIN users u ON u.id=r.user_id WHERE r.kind=? AND r.ref_id=? $demo", [$kind, $ref]);
    $out[] = ['kind' => $kind, 'id' => $ref, 'title' => $i['title'], 'sent_at' => $i['sent_at'], 'smart' => (int) $i['smart'] === 1, 'goal' => $goal, 'recipients' => (int) $c['n'], 'engaged' => (int) $c['engaged'],
      'goal_done' => (int) $c['goal'], 'emailed' => (int) $c['emailed'], 'reminded' => (int) $c['reminded'], 'demo_only' => $demo === '' && (int) $c['n'] > 0];
  }
  return $out;
}

/* ---- following up: gently, and only when too few have done it ---- */
function eng_policy_rate(): float { $v = function_exists('policy') ? (string) policy('engage_followup_below') : ''; return $v !== '' && is_numeric($v) ? max(0, min(100, (float) $v)) / 100 : 0.6; }
function eng_daytime(int $uid): bool {
  if (cfg('FOLLOWUP_ANY_HOUR') === '1') return true;      // the hour gate can be lifted for tests only
  try { $h = (int) (new DateTimeImmutable('now', new DateTimeZone(tz_for_id($uid))))->format('G'); } catch (Throwable $e) { $h = (int) gmdate('G') + 1; }
  return $h >= 8 && $h < 19;
}
/** Remind those who have not done what the item asks. $stage 1 or 2 (automatic), 3 (HQ pressed the button). Returns how many. */
/* $stage 4 (v109.133): one follow-up HQ scheduled for a set time, to everyone who has not yet seen it. HQ decided it for this item
 * (the Founder's Christmas message, 24 Dec 2026), so it goes whatever her reminder choice; it is sent once per person, by day where she lives. */
function eng_remind(string $kind, int $ref, int $stage, int $limit = 300, bool $respectTime = true): int {
  $it = eng_item($kind, $ref); [, $goalSql, $doKey, $button] = eng_goal($kind, $ref);
  if ($stage === 4) $goalSql = ENG_SEEN_SQL;      // the scheduled follow-up is for those who have not looked at it at all
  $where = $stage === 4 ? "NOT EXISTS (SELECT 1 FROM eng_events e4 WHERE e4.kind=r.kind AND e4.ref_id=r.ref_id AND e4.user_id=r.user_id AND e4.event='reminded' AND e4.detail='4')"
    : ($stage === 1 ? 'r.reminders=0' : ($stage === 2 ? 'r.reminders=1 AND r.last_reminder_at < ?' : 'r.reminders<3 AND (r.last_reminder_at IS NULL OR r.last_reminder_at < ?)'));
  $args = [$kind, $ref]; if ($stage === 2) $args[] = gmdate('Y-m-d H:i:s', time() - 72 * 3600); if ($stage === 3) $args[] = gmdate('Y-m-d H:i:s', time() - 20 * 3600);
  $people = rows("SELECT r.user_id, r.langs, r.token, r.reminders, u.email, u.first_name, u.lang FROM eng_recipients r JOIN users u ON u.id=r.user_id
                  WHERE r.kind=? AND r.ref_id=? AND u.status='active' AND NOT ($goalSql) AND $where ORDER BY r.user_id LIMIT " . (int) ($limit * 3), $args);
  $texts = eng_texts($kind, $ref); $mailLeft = eng_mail_left(); $n = 0; $prefix = $stage === 1 ? 'r1' : 'r2';
  foreach ($people as $p) {
    if ($n >= $limit) break;
    $uid = (int) $p['user_id'];
    if ($stage !== 4 && function_exists('priv_allowed') && !priv_allowed('reminders', $uid)) continue;            // v109.126: only someone who asked for reminders, where HQ switched them on
    if ($respectTime && !eng_daytime($uid)) continue;                                                     // not at night where she lives: the next run will find her
    $wk = gmdate('Y-m-d H:i:s', time() - 7 * 86400); $had = (int) val('SELECT COUNT(*) FROM eng_recipients WHERE user_id=? AND last_reminder_at > ?', [$uid, $wk]);
    try { $had += (int) val('SELECT COUNT(*) FROM engagement_nudges WHERE user_id=? AND sent_at > ?', [$uid, $wk]); } catch (PDOException $e) { /* before the operations framework */ }
    if ($had >= 3 && $stage !== 4) continue;      // no more than three reminders of any kind in a week (HQ's one scheduled follow-up excepted)
    if ($stage === 4 && val("SELECT 1 FROM eng_events WHERE kind=? AND ref_id=? AND user_id=? AND event='reminded' AND detail='4'", [$kind, $ref, $uid])) continue;
    if (q('UPDATE eng_recipients SET reminders=reminders+1, last_reminder_at=? WHERE kind=? AND ref_id=? AND user_id=? AND reminders=?', [now(), $kind, $ref, $uid, (int) $p['reminders']])->rowCount() === 0) continue;
    $l = eng_first_lang($p); $title = (string) ($texts[$l][0] ?? $texts['en'][0] ?? $it['title']);
    $GLOBALS['wdos_no_twin'] = true;
    try { notify($uid, $kind === 'minutes' ? 'meeting' : 'announcement', eng_w($l, $prefix) . ': ' . mb_substr($title, 0, 130), eng_w($l, $doKey), eng_url($kind, $ref)); } finally { $GLOBALS['wdos_no_twin'] = false; }
    // email too, except to someone who already opened the email (she knows; the app note is enough), and within the month's credits
    $opened = (bool) val("SELECT 1 FROM eng_events WHERE kind=? AND ref_id=? AND user_id=? AND event IN ('email_open','email_click')", [$kind, $ref, $uid]);
    if (!$opened && $mailLeft > 0 && $p['email'] && filter_var($p['email'], FILTER_VALIDATE_EMAIL) && mail_configured()) {
      if (mail_queue((string) $p['email'], (string) $p['first_name'], 'WDOS: ' . mb_substr(eng_w($l, $prefix) . ': ' . $title, 0, 180), eng_mail_html($p, $texts, $button, $prefix, '<p><b>' . htmlspecialchars(eng_w($l, $doKey)) . '</b></p>'))) $mailLeft--;
    }
    q("INSERT INTO eng_events (kind,ref_id,user_id,event,detail,first_at,last_at,times) VALUES (?,?,?,'reminded',?,?,?,1) ON DUPLICATE KEY UPDATE last_at=VALUES(last_at), times=times+1", [$kind, $ref, $uid, (string) $stage, now(), now()]);
    $n++;
  }
  if ($n) { after_response(fn() => push_drain(60)); after_response(fn() => mail_drain(20)); }
  return $n;
}
/** The 5-minute timer: the first reminder two days after sending, the second after five days only while fewer than 60% have done it. */
function eng_followups(array &$done): void {
  try {
    // the time it really went out: an announcement's own send time (it may have been scheduled), otherwise the item's
    // v109.127: the first reminder after the item's own wait (48 hours by default; 72 for the Founder's Video 1), the second 72 hours later
    foreach (rows("SELECT * FROM (SELECT i.kind, i.ref_id, i.first_after_h h, COALESCE(CASE WHEN i.kind='announcement' THEN (SELECT a.sent_at FROM announcements a WHERE a.id=i.ref_id) END, i.sent_at) sent_at FROM eng_items i WHERE i.smart=1) x WHERE x.sent_at BETWEEN ? AND ?", [gmdate('Y-m-d H:i:s', time() - 14 * 86400), gmdate('Y-m-d H:i:s', time() - 24 * 3600)]) as $i) {
      $kind = (string) $i['kind']; $ref = (int) $i['ref_id']; $age = time() - strtotime($i['sent_at'] . ' UTC'); $wait = max(24, (int) ($i['h'] ?? 48)) * 3600;
      if ($age < $wait) continue;
      $n = eng_remind($kind, $ref, 1, 200);
      if ($age >= $wait + 72 * 3600) {
        [, $goalSql] = eng_goal($kind, $ref); $demo = eng_demo_clause($kind, $ref);
        $c = row("SELECT COUNT(*) n, COALESCE(SUM($goalSql),0) d FROM eng_recipients r JOIN users u ON u.id=r.user_id WHERE r.kind=? AND r.ref_id=? $demo", [$kind, $ref]);
        if ((int) $c['n'] > 0 && (int) $c['d'] / (int) $c['n'] < eng_policy_rate()) $n += eng_remind($kind, $ref, 2, 200);
      }
      if ($n) $done['eng_' . $kind . '_' . $ref] = $n . ' reminded';
    }
  } catch (PDOException $e) { error_log('[wdos engagement follow-up] ' . $e->getMessage()); }
}
/** The title and message of an item in each language, as email HTML. */
function eng_texts(string $kind, int $ref): array {
  $out = [];
  if ($kind === 'announcement') {
    $a = row('SELECT title, body FROM announcements WHERE id=?', [$ref]); if (!$a) return [];
    $out['en'] = [$a['title'], '<p style="white-space:pre-wrap">' . nl2br(htmlspecialchars(mb_substr((string) $a['body'], 0, 3000))) . '</p>'];
    foreach (rows('SELECT lang, title, body FROM announcement_texts WHERE announcement_id=?', [$ref]) as $t) $out[$t['lang']] = [$t['title'], '<p style="white-space:pre-wrap">' . nl2br(htmlspecialchars(mb_substr((string) $t['body'], 0, 3000))) . '</p>'];
  } elseif ($kind === 'minutes') {
    $m = row('SELECT title FROM live_meetings WHERE id=?', [$ref]); if (!$m) return [];
    foreach (ENG_LANGS as $l) $out[$l] = [($l === 'en' ? 'Minutes: ' : '') . $m['title'], '<p>' . htmlspecialchars(eng_w($l, 'minutes')) . '</p>'];
  }
  return $out;
}

/* ---- the PDF report ---- */
function eng_pdf(string $kind, int $ref): never {
  $d = eng_report($kind, $ref); $s = $d['summary']; $n = max(1, $s['recipients']); $pc = fn(int $x) => round(100 * $x / $n) . '%';
  $p = new WPdf('Engagement report', ($kind === 'minutes' ? 'Meeting minutes' : 'Announcement') . ' · sent ' . gmdate('j M Y, H:i', strtotime($d['item']['sent_at'] . ' UTC')) . ' UTC', false);
  $p->h1($d['item']['title']);
  $p->para('This report shows who received this ' . ($kind === 'minutes' ? 'set of minutes' : 'message') . ' from WODDI HQ and what each person did with it, as recorded by WDOS up to ' . gmdate('j M Y, H:i') . ' UTC. '
    . 'What counts as done for this item: ' . strtolower($d['item']['goal_label']) . '. Email opening is counted only where the person\'s email service allows it, so the real number may be higher.' . ($d['item']['demo_only'] ? ' This item went only to WDOS demo accounts.' : ' WDOS demo test accounts are left out of every figure.'));
  $p->tiles([['Sent to', number_format($s['recipients'])], ['Done', $pc($s['goal']) . ' (' . $s['goal'] . ')'], ['Engaged in any way', $pc($s['engaged'])], ['Not reached yet', (string) $s['not_reached']],
    ['Emailed', (string) $s['emailed']], ['Opened the email', (string) $s['email_opened']], ['Seen in WDOS', (string) $s['seen']], ['Reminded', (string) $s['reminded']]], 4);
  if ($d['video']) $p->tiles([['Started the video', (string) $s['video_started']], ['Watched half', (string) $s['video_half']], ['Watched to the end', (string) $s['video_end']], ['Read the transcript', (string) $s['transcript']]], 4);
  if ($d['polls'] || $d['form']) $p->tiles(array_values(array_filter([$d['polls'] ? ['Answered the poll', (string) $s['voted']] : null, $d['form'] ? ['Filled the form', (string) $s['form']] : null, ['Confirmed read', (string) $s['confirmed']], ['Read in other languages', (string) $s['other_langs']]])), 4);
  foreach (['group' => 'By group', 'country' => 'By country', 'lang' => 'By the languages they read'] as $k => $t) {
    $rows = array_slice($d['by'][$k], 0, 25); if (!$rows) continue;
    $p->h2($t); $p->table([[['group' => 'Group', 'country' => 'Country', 'lang' => 'Languages'][$k], 0.46], ['Sent to', 0.16], ['Engaged', 0.19], ['Done', 0.19]], array_map(fn($r) => [$r['name'], (string) $r['recipients'], $r['engaged'] . ' (' . round(100 * $r['engaged'] / max(1, $r['recipients'])) . '%)', $r['goal'] . ' (' . round(100 * $r['goal'] / max(1, $r['recipients'])) . '%)'], $rows));
  }
  foreach ($d['polls'] as $pl) { $p->h2('Poll: ' . $pl['question']); $p->bars($pl['voters'] . ' answered', array_map(fn($o, $c) => [$o, [$c]], $pl['options'], $pl['counts']), [['Answers', WPdf::MAGENTA]], false); }
  if ($d['form']) { $p->h2('Form: ' . $d['form']['title'] . ' (' . $d['form']['responses'] . ($d['form']['responses'] === 1 ? ' response)' : ' responses)'));
    foreach ($d['form']['questions'] as $q) { if (isset($q['counts'])) $p->bars($q['label'], array_map(fn($o, $c) => [$o, [$c]], $q['options'], $q['counts']), [['Answers', WPdf::GREEN]], false); else $p->para($q['label'] . ': ' . $q['answered'] . ' answered (the written answers are in the CSV download).'); } }
  if ($d['reminders']) { $p->h2('Reminders WDOS sent'); $p->table([['Reminder', 0.5], ['People', 0.2], ['First sent', 0.3]], array_map(fn($r) => [['1' => 'First (after 2 days)', '2' => 'Second (after 5 days, engagement low)', '3' => 'Sent by HQ'][$r['stage']] ?? $r['stage'], (string) $r['n'], gmdate('j M Y H:i', strtotime($r['first_at'] . ' UTC'))], $d['reminders'])); }
  $p->h2('Each person');
  $mark = fn($v) => $v ? 'yes' : '-';
  $p->table([['Name', 0.19], ['Group', 0.12], ['Country', 0.11], ['Email', 0.09], ['Seen', 0.07], ['Video', 0.08], ['Poll', 0.06], ['Form', 0.06], ['Read', 0.06], ['Reminders', 0.09], ['Done', 0.05]],
    array_map(fn($x) => [$x['name'] . ($x['other_langs'] ? ' (' . implode('/', $x['langs']) . ')' : ''), $x['group'], (string) $x['country'], $x['email_opened'] ? 'opened' : (in_array($x['email'], ['queued', 'sent'], true) ? 'sent' : ($x['email'] ?: '-')),
      $mark($x['seen']), $x['video'] ? $x['video'] . '%' : ($x['video_started'] ? 'started' : '-'), $mark($x['voted']), $mark($x['form']), $mark($x['confirmed']), (string) $x['reminders'], $x['done'] ? 'yes' : 'no'], $d['people']), true, 7);
  $p->output('WDOS engagement ' . $kind . ' ' . $ref . '.pdf'); exit;
}

/* ---- v109.127: the form's answers as text, the acknowledgement, and what needs HQ's attention ---- */
/** One answer as readable text (CSV, report, exceptions). */
function eng_answer_text(array $q, $x): string {
  if ($x === '' || $x === null || $x === []) return '';
  switch ($q['type']) {
    case 'choice': case 'multi': return implode('; ', array_map(fn($i) => $q['options'][(int) $i] ?? '', (array) $x));
    case 'yesno': case 'referral': return $x === 'yes' ? 'Yes' : 'No';
    case 'rows': if ($x === 'none') return (string) ($q['none_label'] ?? 'None');
      return implode('; ', array_map(fn($r) => implode(' / ', array_map(fn($ci, $c) => ($q['columns'][$ci]['options'] ?? []) ? (string) ($q['columns'][$ci]['options'][(int) $c] ?? '') : (string) $c, array_keys((array) $r), (array) $r)), (array) $x));
    default: return (string) (is_array($x) ? implode('; ', $x) : $x);
  }
}
/** Why one person's answers need HQ's attention: answers HQ marked with " !" and questions where any answer counts. */
function eng_exceptions(array $qs, array $ans): array {
  $out = [];
  foreach ($qs as $q) {
    $v = $ans[$q['id']] ?? null; if ($v === null || $v === '' || $v === [] || $v === 'none') continue;
    $hit = !empty($q['flag_any']) || (isset($q['flag']) && in_array($q['type'], ['choice', 'multi'], true) && array_intersect(array_map('intval', (array) $v), $q['flag']));
    if ($hit) $out[] = ['question' => $q['label'], 'answer' => mb_substr(eng_answer_text($q, $v), 0, 500)];
  }
  return $out;
}
const ENG_ACK = ['en' => ['t' => 'We received your answers', 'b' => 'Thank you. Your answers are saved in WDOS. You can open the form again to change them.'],
  'fr' => ['t' => 'Nous avons reçu vos réponses', 'b' => 'Merci. Vos réponses sont enregistrées dans WDOS. Vous pouvez rouvrir le formulaire pour les modifier.'],
  'pt' => ['t' => 'Recebemos as suas respostas', 'b' => 'Obrigada. As suas respostas estão guardadas no WDOS. Pode abrir o formulário outra vez para as alterar.'],
  'ar' => ['t' => 'تلقّينا إجاباتك', 'b' => 'شكرًا لك. إجاباتك محفوظة في WDOS. يمكنك فتح الاستمارة مرة أخرى لتغييرها.'],
  'sw' => ['t' => 'Tumepokea majibu yako', 'b' => 'Asante. Majibu yako yamehifadhiwa kwenye WDOS. Unaweza kufungua fomu tena kuyabadilisha.']];
/** Tell her, in the app and by email, that her answers arrived and what happens next (the form's own words, in her language). */
function eng_form_ack(array $u, int $annId, array $f): void {
  $l = eng_first_lang($u); $tr = ann_item_text('form', (int) $f['id'], $l);
  $ack = trim((string) ($tr['ack'] ?? '')) !== '' ? (string) $tr['ack'] : trim((string) ($f['ack_text'] ?? ''));
  $title = (string) ($tr['title'] ?? $f['title']); $head = ENG_ACK[$l]['t'] . ': ' . mb_substr($title, 0, 120);
  $body = $ack !== '' ? $ack : ENG_ACK[$l]['b'];
  $GLOBALS['wdos_no_twin'] = true;
  try { notify((int) $u['id'], 'announcement', $head, mb_substr($body, 0, 400), '#/announcements/' . $annId); } finally { $GLOBALS['wdos_no_twin'] = false; }
  if (!empty($u['email']) && filter_var($u['email'], FILTER_VALIDATE_EMAIL) && mail_configured()) {
    $e = fn($x) => htmlspecialchars((string) $x);
    $html = '<div' . ($l === 'ar' ? ' dir="rtl"' : '') . ' style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#231019">' . mail_logo() . '<div style="border-top:6px solid #D4006A;border-bottom:3px solid #7CB518;padding:18px 4px">'
      . '<p>' . $e(eng_w($l, 'dear') . ' ' . $u['first_name']) . ',</p><p><b>' . $e($head) . '</b></p><p style="white-space:pre-wrap">' . $e($body) . '</p>'
      . '<p style="margin:22px 0"><a href="' . $e(app_origin() . '/#/announcements/' . $annId) . '" style="background:#D4006A;color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:bold;display:inline-block">' . $e(eng_w($l, 'open')) . '</a></p></div></div>';
    if (mail_queue((string) $u['email'], (string) $u['first_name'], 'WDOS: ' . mb_substr($head, 0, 170), $html)) after_response(fn() => mail_drain(6));
  }
}

/* v109.133: HQ schedules one follow-up of an item for a set time ("remind everyone who has not seen it on Christmas Day at 10:00").
 * Kept in app_settings as eng_followup_<kind>_<id> = {"at":"Y-m-d H:i:s" UTC,"by":id,"done":null|time}. From that time, for 14 hours,
 * each 5-minute run reminds up to 300 people who have not seen it and for whom it is daytime; then it is done. */
function eng_hq_followup_get(string $kind, int $ref): ?array { $v = function_exists('setting') ? setting("eng_followup_{$kind}_{$ref}") : ''; return $v !== '' ? (json_decode($v, true) ?: null) : null; }
function eng_hq_followup_set(string $kind, int $ref, ?array $f): void { if (!function_exists('set_setting')) return; $f === null ? q('DELETE FROM app_settings WHERE k=?', ["eng_followup_{$kind}_{$ref}"]) : set_setting("eng_followup_{$kind}_{$ref}", json_encode($f)); }
function eng_hq_followups(array &$done): void {
  try {
    foreach (rows("SELECT k, v FROM app_settings WHERE k LIKE 'eng\\_followup\\_%'") as $r) {
      if (!preg_match('/^eng_followup_(announcement|minutes)_(\d+)$/', (string) $r['k'], $m)) continue;
      $f = json_decode((string) $r['v'], true); if (!is_array($f) || !empty($f['done'])) continue;
      $at = strtotime(($f['at'] ?? '') . ' UTC'); if (!$at || time() < $at) continue;
      $n = time() < $at + 14 * 3600 ? eng_remind($m[1], (int) $m[2], 4, 300) : 0;
      $f['sent'] = (int) ($f['sent'] ?? 0) + $n;
      $goalSql = ENG_SEEN_SQL;
      $left = (int) val("SELECT COUNT(*) FROM eng_recipients r JOIN users u ON u.id=r.user_id WHERE r.kind=? AND r.ref_id=? AND u.status='active' AND NOT ($goalSql)
                         AND NOT EXISTS (SELECT 1 FROM eng_events e4 WHERE e4.kind=r.kind AND e4.ref_id=r.ref_id AND e4.user_id=r.user_id AND e4.event='reminded' AND e4.detail='4')", [$m[1], (int) $m[2]]);
      if ($left === 0 || time() >= $at + 14 * 3600) $f['done'] = now();
      eng_hq_followup_set($m[1], (int) $m[2], $f);
      if ($n) $done['eng_hq_followup_' . $m[2]] = $n . ' followed up';
    }
  } catch (PDOException $e) { error_log('[wdos hq follow-up] ' . $e->getMessage()); }
}
