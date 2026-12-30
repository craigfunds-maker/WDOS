<?php
declare(strict_types=1);
/* v109.138 (Azeez, 30 Dec 2026): partner outreach. "Send them cold emails from WDOS so that they can join/partner with WGMN/WNNN; we
 * should be able to track the emails, their responses, what failed, replies, link clicks on WDOS; the mails must capture everything we
 * are trying to achieve with WGMN and WNNN with their acronyms well spelled out, the countries we have reached, the registration links
 * for all the networks, rounded logos for WODDI and both networks."
 * Each email has its own token: the picture that tells WDOS it was opened, every link (counted, then sent on), the response page where
 * the organisation answers, and the one-click opt-out. Brevo is asked every 15 minutes what happened to each email (delivered, bounced,
 * blocked). Replies by email are logged by HQ on the organisation's page. Sending is paced and stops by itself when Brevo's credits run low. */

const OUT_FORMS = [
  'wgmn_lead' => 'https://docs.google.com/forms/d/e/1FAIpQLSeqa4RTc64_gNJ9Rj6Rw6gTQ6F_yir7ifkzkGeEumyEWV5OVQ/viewform',
  'wgmn_member' => 'https://docs.google.com/forms/d/e/1FAIpQLSeEntFOpqrk6YZuDn8dqfT6T74iAQSMClT8fQ_Wh8wCQ1GFGA/viewform',
  'wnnn_lead' => 'https://docs.google.com/forms/d/e/1FAIpQLSeyx4gRYaglSoRNBg6itRJ_t2ixCMpS2XLnua6XboArlXfIaA/viewform',
  'wnnn_member' => 'https://docs.google.com/forms/d/e/1FAIpQLSebilwt7VV8j95bQdWB_f0BKRvePrMEOL3RPpjh_7qwz7NcQw/viewform',
  'website' => 'https://thewoddi.org',
];
const OUT_CHOICES = ['partner' => 'We would like to partner with WODDI', 'share' => 'We will share the invitation with our members and networks', 'introduce' => 'We can introduce women to WGMN or WNNN',
  'leaders' => 'We can recommend women for volunteer leadership', 'call' => 'Please contact us to arrange a call', 'not_now' => 'Not at the moment'];
/* The languages WODDI writes to organisations in: French, Portuguese and Arabic where that is the working language, English elsewhere. */
const OUT_FR = ['DZ', 'BJ', 'BF', 'BI', 'CM', 'CF', 'TD', 'KM', 'CG', 'CD', 'CI', 'DJ', 'GA', 'GN', 'MG', 'ML', 'MR', 'MA', 'NE', 'SN', 'TG', 'TN', 'FR', 'BE', 'LU', 'MC', 'HT', 'SC'];
const OUT_PT = ['AO', 'MZ', 'GW', 'CV', 'ST', 'BR', 'PT', 'TL'];
const OUT_AR = ['EG', 'SD', 'LY', 'SA', 'AE', 'QA', 'KW', 'BH', 'OM', 'JO', 'LB', 'IQ', 'SY', 'YE', 'PS'];
function out_lang(string $cc): string { return in_array($cc, OUT_FR, true) ? 'fr' : (in_array($cc, OUT_PT, true) ? 'pt' : (in_array($cc, OUT_AR, true) ? 'ar' : 'en')); }
function out_cc(string $country): string {
  static $by = null;
  if ($by === null) { $by = []; foreach (world_all() as $c) $by[mb_strtolower($c['name'])] = $c['code'];
    $j = json_decode((string) @file_get_contents(__DIR__ . '/countries.json'), true); if (is_array($j)) foreach ($j as $n => $c) $by[mb_strtolower($n)] = $c;
    foreach (['united states' => 'US', 'usa' => 'US', 'united kingdom' => 'GB', 'uk' => 'GB', "côte d'ivoire" => 'CI', "cote d'ivoire" => 'CI', 'ivory coast' => 'CI', 'dr congo' => 'CD', 'drc' => 'CD',
      'south korea' => 'KR', 'north korea' => 'KP', 'russia' => 'RU', 'vietnam' => 'VN', 'laos' => 'LA', 'syria' => 'SY', 'iran' => 'IR', 'tanzania' => 'TZ', 'bolivia' => 'BO', 'venezuela' => 'VE',
      'moldova' => 'MD', 'eswatini' => 'SZ', 'swaziland' => 'SZ', 'czechia' => 'CZ', 'czech republic' => 'CZ', 'türkiye' => 'TR', 'turkey' => 'TR', 'palestine' => 'PS', 'vatican city' => 'VA', 'holy see' => 'VA',
      'micronesia' => 'FM', 'brunei' => 'BN', 'cabo verde' => 'CV', 'cape verde' => 'CV', 'gambia' => 'GM', 'the gambia' => 'GM', 'sahrawi arab democratic republic' => 'EH', 'timor-leste' => 'TL', 'east timor' => 'TL',
      'north macedonia' => 'MK', 'myanmar' => 'MM', 'burma' => 'MM', 'são tomé and príncipe' => 'ST', 'sao tome and principe' => 'ST', 'nigeria' => 'NG', 'hong kong' => 'CN'] as $n => $c) $by[$n] = $c; }
  return (string) ($by[mb_strtolower(trim($country))] ?? '');
}
function out_token(): string { return bin2hex(random_bytes(12)); }
function out_origin(): string { return function_exists('app_origin') ? app_origin() : rtrim((string) cfg('APP_URL', 'https://woddicrm.org'), '/'); }
function out_link(string $tok, string $key): string { return out_origin() . '/api/t/pc/' . $tok . '/' . $key; }
/** Where a tracked link goes. */
function out_target(string $tok, string $key): string {
  if (isset(OUT_FORMS[$key])) return OUT_FORMS[$key];
  return match ($key) { 'wdos' => out_origin() . '/#/', 'respond' => out_origin() . '/#/partner/' . $tok, 'optout' => out_origin() . '/#/partner/' . $tok . '/optout', default => out_origin() . '/#/' };
}
/** The countries WODDI is in today (an official leader or a WODDI Envoy serves there), from the same rule as the HQ dashboard. */
function out_reach(): array {
  $names = []; foreach (presence_countries() as $cc => $v) { $cc = (string) $cc; if ($cc === '') continue; $names[] = country_name($cc) ?: $cc; }
  sort($names); return $names;
}

/* ---- the email, in English, French, Portuguese and Arabic ---- */
const OUT_TEXT = [
  'en' => ['subject' => 'Partnership invitation from WODDI: women in {country} leading and growing together',
    'dear' => 'Dear {org} team,',
    'p1' => 'I am writing from the headquarters of the Women of Divine Destiny Initiative (WODDI). For more than 18 years, under the leadership of our Founder, Her Excellency Dr. Nneoma Nkechi Rochas Okorocha, PhD, WODDI has worked so that no woman is left out: women and young women are supported to grow, to lead and to serve their families and communities.',
    'p2' => 'We came across the work of {org} in {country} and we see a natural fit with our mission. We would be glad to work with you.',
    'h_nets' => 'Our two networks',
    'wgmn' => '<b>WGMN, the WODDI Good Mother Network</b>, is for women aged 30 and above. Its motto is "Nurturing Women. Shaping Generations." Women lead and support one another in their own communities, from the country level down to local chapters of 30 to 50 women.',
    'wnnn' => '<b>WNNN, the WODDI Nurture Next-Gen Network</b>, is for young women aged 18 to 29. Its motto is "Becoming More. Becoming Ready." It identifies, mentors, educates and connects young women so that they are ready to lead and to serve.',
    'h_how' => 'How the work is organised',
    'how' => 'Everything runs on <b>WDOS, the WODDI Digital Operating System</b>, our own platform. In every country, volunteer leaders serve at five levels: country, state or region, district, community cluster and chapter. On WDOS they hold meetings, send reports, follow their tasks, take personal development courses and keep in touch in their own language (English, French, Portuguese, Arabic or Swahili).',
    'h_reach' => 'Where we are today',
    'reach' => 'WODDI volunteer leaders and WODDI Envoys already serve in {list}. We are now growing towards every member state of the African Union and the diaspora, in all 197 countries.',
    'reach0' => 'We are now growing towards every member state of the African Union and the diaspora, in all 197 countries.',
    'h_ask' => 'How {org} can partner with us',
    'asks' => ['Share our invitation with your members, alumnae and networks.', 'Introduce women aged 30 and above to WGMN, and young women aged 18 to 29 to WNNN.', 'Recommend experienced women in {country} for volunteer leadership roles.', 'Host mentoring, training or community activities with our local chapters.', 'Talk with WODDI Headquarters about a formal partnership.'],
    'safe' => 'We never ask for member lists or personal data. Every woman registers herself, and only adults aged 18 and above can join.',
    'h_links' => 'Registration links',
    'l_wgmn_lead' => 'WGMN leadership: Lead Where You Live', 'l_wgmn_member' => 'WGMN membership: No Woman Is Left Out', 'l_wnnn_lead' => 'WNNN leadership: Your Leadership Starts Here', 'l_wnnn_member' => 'WNNN membership: Becoming More, Becoming Ready',
    'l_wdos' => 'Or register directly on WDOS', 'button' => 'Tell us how you would like to partner', 'btn_note' => 'It takes one minute and goes straight to WODDI Headquarters. You can also simply reply to this email.',
    'sign' => 'Warm regards,<br><b>WODDI Headquarters, Global Expansion</b><br>Women of Divine Destiny Initiative (WODDI)', 'contact' => 'Website: {web} · WhatsApp and calls: +234 807 121 1007',
    'foot' => 'You received this one invitation because {org} publishes this address as its public contact. If you would rather not hear from WODDI again, {optout} and we will not write again.', 'optout' => 'click here'],
  'fr' => ['subject' => 'Invitation au partenariat de WODDI : les femmes de {country} grandissent et dirigent ensemble',
    'dear' => 'Chère équipe de {org},',
    'p1' => 'Je vous écris du siège de la Women of Divine Destiny Initiative (WODDI). Depuis plus de 18 ans, sous la direction de notre Fondatrice, Son Excellence Dr. Nneoma Nkechi Rochas Okorocha, PhD, WODDI agit pour qu\'aucune femme ne soit laissée pour compte : les femmes et les jeunes femmes sont accompagnées pour grandir, diriger et servir leurs familles et leurs communautés.',
    'p2' => 'Nous avons découvert le travail de {org} en {country} et nous y voyons un lien naturel avec notre mission. Nous serions heureuses de travailler avec vous.',
    'h_nets' => 'Nos deux réseaux',
    'wgmn' => '<b>WGMN, le WODDI Good Mother Network (Réseau des Bonnes Mères de WODDI)</b>, s\'adresse aux femmes de 30 ans et plus. Sa devise : « Nurturing Women. Shaping Generations. » (Prendre soin des femmes, façonner les générations). Les femmes dirigent et se soutiennent dans leurs propres communautés, du niveau national jusqu\'aux chapitres locaux de 30 à 50 femmes.',
    'wnnn' => '<b>WNNN, le WODDI Nurture Next-Gen Network (Réseau de la Nouvelle Génération de WODDI)</b>, s\'adresse aux jeunes femmes de 18 à 29 ans. Sa devise : « Becoming More. Becoming Ready. » (Grandir et se tenir prête). Il repère, accompagne, forme et relie les jeunes femmes pour qu\'elles soient prêtes à diriger et à servir.',
    'h_how' => 'Comment le travail est organisé',
    'how' => 'Tout se fait sur <b>WDOS, le WODDI Digital Operating System (Système d\'exploitation numérique de WODDI)</b>, notre propre plateforme. Dans chaque pays, des responsables bénévoles servent à cinq niveaux : pays, État ou région, district, groupement communautaire et chapitre. Sur WDOS, elles tiennent leurs réunions, envoient leurs rapports, suivent leurs tâches, suivent des cours de développement personnel et communiquent dans leur langue (anglais, français, portugais, arabe ou swahili).',
    'h_reach' => 'Où nous en sommes aujourd\'hui',
    'reach' => 'Des responsables bénévoles et des Envoyées de WODDI servent déjà dans ces pays : {list}. Nous nous étendons maintenant à tous les États membres de l\'Union africaine et à la diaspora, dans les 197 pays.',
    'reach0' => 'Nous nous étendons maintenant à tous les États membres de l\'Union africaine et à la diaspora, dans les 197 pays.',
    'h_ask' => 'Comment {org} peut s\'associer à nous',
    'asks' => ['Partager notre invitation avec vos membres, anciennes et réseaux.', 'Présenter les femmes de 30 ans et plus au WGMN, et les jeunes femmes de 18 à 29 ans au WNNN.', 'Recommander des femmes expérimentées en {country} pour des postes de responsables bénévoles.', 'Organiser du mentorat, des formations ou des activités communautaires avec nos chapitres locaux.', 'Discuter d\'un partenariat officiel avec le siège de WODDI.'],
    'safe' => 'Nous ne demandons jamais de listes de membres ni de données personnelles. Chaque femme s\'inscrit elle-même, et seules les personnes majeures (18 ans et plus) peuvent rejoindre.',
    'h_links' => 'Liens d\'inscription',
    'l_wgmn_lead' => 'Leadership WGMN : Lead Where You Live', 'l_wgmn_member' => 'Adhésion WGMN : No Woman Is Left Out', 'l_wnnn_lead' => 'Leadership WNNN : Your Leadership Starts Here', 'l_wnnn_member' => 'Adhésion WNNN : Becoming More, Becoming Ready',
    'l_wdos' => 'Ou inscrivez-vous directement sur WDOS', 'button' => 'Dites-nous comment vous souhaitez collaborer', 'btn_note' => 'Cela prend une minute et arrive directement au siège de WODDI. Vous pouvez aussi simplement répondre à cet e-mail.',
    'sign' => 'Bien cordialement,<br><b>Siège de WODDI, Expansion mondiale</b><br>Women of Divine Destiny Initiative (WODDI)', 'contact' => 'Site web : {web} · WhatsApp et appels : +234 807 121 1007',
    'foot' => 'Vous recevez cette invitation unique parce que {org} publie cette adresse comme contact public. Si vous préférez ne plus recevoir de nouvelles de WODDI, {optout} et nous ne vous écrirons plus.', 'optout' => 'cliquez ici'],
  'pt' => ['subject' => 'Convite de parceria da WODDI: mulheres em {country} a crescer e a liderar juntas',
    'dear' => 'Cara equipa da {org},',
    'p1' => 'Escrevo-vos da sede da Women of Divine Destiny Initiative (WODDI). Há mais de 18 anos, sob a liderança da nossa Fundadora, Sua Excelência Dra. Nneoma Nkechi Rochas Okorocha, PhD, a WODDI trabalha para que nenhuma mulher fique para trás: mulheres e jovens mulheres são apoiadas para crescer, liderar e servir as suas famílias e comunidades.',
    'p2' => 'Conhecemos o trabalho da {org} em {country} e vemos uma ligação natural com a nossa missão. Teríamos muito gosto em trabalhar convosco.',
    'h_nets' => 'As nossas duas redes',
    'wgmn' => '<b>WGMN, a WODDI Good Mother Network (Rede das Boas Mães da WODDI)</b>, é para mulheres com 30 anos ou mais. O seu lema é «Nurturing Women. Shaping Generations.» (Cuidar das mulheres, moldar gerações). As mulheres lideram e apoiam-se nas suas próprias comunidades, do nível nacional até aos capítulos locais de 30 a 50 mulheres.',
    'wnnn' => '<b>WNNN, a WODDI Nurture Next-Gen Network (Rede da Nova Geração da WODDI)</b>, é para jovens mulheres dos 18 aos 29 anos. O seu lema é «Becoming More. Becoming Ready.» (Crescer e estar preparada). Identifica, orienta, forma e liga jovens mulheres para que estejam prontas para liderar e servir.',
    'h_how' => 'Como o trabalho está organizado',
    'how' => 'Tudo funciona no <b>WDOS, o WODDI Digital Operating System (Sistema Operativo Digital da WODDI)</b>, a nossa própria plataforma. Em cada país, as líderes voluntárias servem em cinco níveis: país, estado ou região, distrito, agrupamento comunitário e capítulo. No WDOS realizam reuniões, enviam relatórios, acompanham as suas tarefas, fazem cursos de desenvolvimento pessoal e comunicam na sua língua (inglês, francês, português, árabe ou suaíli).',
    'h_reach' => 'Onde estamos hoje',
    'reach' => 'Líderes voluntárias e Enviadas da WODDI já servem nestes países: {list}. Estamos agora a crescer para todos os Estados-membros da União Africana e para a diáspora, nos 197 países.',
    'reach0' => 'Estamos agora a crescer para todos os Estados-membros da União Africana e para a diáspora, nos 197 países.',
    'h_ask' => 'Como a {org} pode ser nossa parceira',
    'asks' => ['Partilhar o nosso convite com os vossos membros, antigas alunas e redes.', 'Apresentar mulheres com 30 anos ou mais à WGMN, e jovens mulheres dos 18 aos 29 anos à WNNN.', 'Recomendar mulheres experientes em {country} para funções de liderança voluntária.', 'Organizar mentoria, formação ou atividades comunitárias com os nossos capítulos locais.', 'Conversar com a sede da WODDI sobre uma parceria formal.'],
    'safe' => 'Nunca pedimos listas de membros nem dados pessoais. Cada mulher inscreve-se a si própria, e só podem aderir pessoas maiores de idade (18 anos ou mais).',
    'h_links' => 'Ligações de inscrição',
    'l_wgmn_lead' => 'Liderança WGMN: Lead Where You Live', 'l_wgmn_member' => 'Adesão WGMN: No Woman Is Left Out', 'l_wnnn_lead' => 'Liderança WNNN: Your Leadership Starts Here', 'l_wnnn_member' => 'Adesão WNNN: Becoming More, Becoming Ready',
    'l_wdos' => 'Ou inscreva-se diretamente no WDOS', 'button' => 'Diga-nos como gostaria de colaborar', 'btn_note' => 'Demora um minuto e chega diretamente à sede da WODDI. Também pode simplesmente responder a este e-mail.',
    'sign' => 'Com os melhores cumprimentos,<br><b>Sede da WODDI, Expansão Global</b><br>Women of Divine Destiny Initiative (WODDI)', 'contact' => 'Website: {web} · WhatsApp e chamadas: +234 807 121 1007',
    'foot' => 'Recebeu este convite único porque a {org} publica este endereço como contacto público. Se preferir não voltar a receber notícias da WODDI, {optout} e não voltaremos a escrever.', 'optout' => 'clique aqui'],
  'ar' => ['subject' => 'دعوة شراكة من WODDI: نساء {country} يكبرن ويقدن معًا',
    'dear' => 'فريق {org} الكريم،',
    'p1' => 'أكتب إليكم من مقر مبادرة نساء القدر الإلهي (Women of Divine Destiny Initiative، واختصارها WODDI). منذ أكثر من 18 عامًا، وبقيادة مؤسستنا صاحبة السعادة الدكتورة نيوما نكيتشي روتشاس أوكوروتشا، تعمل WODDI حتى لا تُترك أي امرأة خلف الركب: نساعد النساء والشابات على النمو والقيادة وخدمة أسرهن ومجتمعاتهن.',
    'p2' => 'تعرّفنا على عمل {org} في {country} ونرى انسجامًا طبيعيًا مع رسالتنا. يسعدنا أن نعمل معكم.',
    'h_nets' => 'شبكتانا',
    'wgmn' => '<b>WGMN، شبكة الأمهات الصالحات التابعة لـ WODDI (WODDI Good Mother Network)</b>، للنساء في سن الثلاثين فما فوق. شعارها: «رعاية النساء وصناعة الأجيال». تقود النساء بعضهن بعضًا ويدعمن بعضهن في مجتمعاتهن، من المستوى الوطني حتى الفروع المحلية التي تضم من 30 إلى 50 امرأة.',
    'wnnn' => '<b>WNNN، شبكة رعاية الجيل القادم التابعة لـ WODDI (WODDI Nurture Next-Gen Network)</b>، للشابات من 18 إلى 29 عامًا. شعارها: «نصبح أكثر، ونصبح مستعدات». تكتشف الشابات وترشدهن وتعلّمهن وتربط بينهن ليكنّ مستعدات للقيادة والخدمة.',
    'h_how' => 'كيف ننظّم العمل',
    'how' => 'يجري كل شيء على <b>WDOS، نظام التشغيل الرقمي لـ WODDI (WODDI Digital Operating System)</b>، منصتنا الخاصة. في كل بلد تخدم القائدات المتطوعات على خمسة مستويات: البلد، والولاية أو المنطقة، والمقاطعة، والتجمع المجتمعي، والفرع. وعلى WDOS يعقدن اجتماعاتهن ويرسلن تقاريرهن ويتابعن مهامهن ويدرسن دورات التطوير الذاتي ويتواصلن بلغتهن (الإنجليزية أو الفرنسية أو البرتغالية أو العربية أو السواحيلية).',
    'h_reach' => 'أين نحن اليوم',
    'reach' => 'تخدم قائدات WODDI المتطوعات ومبعوثاتها بالفعل في هذه البلدان: {list}. ونحن الآن نتوسع نحو جميع الدول الأعضاء في الاتحاد الأفريقي والمهجر، في البلدان الـ197 كلها.',
    'reach0' => 'نحن الآن نتوسع نحو جميع الدول الأعضاء في الاتحاد الأفريقي والمهجر، في البلدان الـ197 كلها.',
    'h_ask' => 'كيف يمكن لـ {org} أن تكون شريكتنا',
    'asks' => ['مشاركة دعوتنا مع عضواتكم وخريجاتكم وشبكاتكم.', 'تعريف النساء في سن الثلاثين فما فوق بشبكة WGMN، والشابات من 18 إلى 29 عامًا بشبكة WNNN.', 'ترشيح نساء ذوات خبرة في {country} لأدوار القيادة التطوعية.', 'تنظيم الإرشاد أو التدريب أو الأنشطة المجتمعية مع فروعنا المحلية.', 'التحدث مع مقر WODDI بشأن شراكة رسمية.'],
    'safe' => 'لا نطلب أبدًا قوائم العضوات أو بيانات شخصية. كل امرأة تسجّل بنفسها، ولا يمكن الانضمام إلا للبالغات من سن 18 فما فوق.',
    'h_links' => 'روابط التسجيل',
    'l_wgmn_lead' => 'قيادة WGMN: Lead Where You Live', 'l_wgmn_member' => 'عضوية WGMN: No Woman Is Left Out', 'l_wnnn_lead' => 'قيادة WNNN: Your Leadership Starts Here', 'l_wnnn_member' => 'عضوية WNNN: Becoming More, Becoming Ready',
    'l_wdos' => 'أو سجّلي مباشرة على WDOS', 'button' => 'أخبرونا كيف تودّون التعاون', 'btn_note' => 'يستغرق ذلك دقيقة واحدة ويصل مباشرة إلى مقر WODDI. ويمكنكم أيضًا الرد على هذا البريد ببساطة.',
    'sign' => 'مع أطيب التحيات،<br><b>مقر WODDI، التوسع العالمي</b><br>Women of Divine Destiny Initiative (WODDI)', 'contact' => 'الموقع: {web} · واتساب والاتصال: +234 807 121 1007',
    'foot' => 'وصلتكم هذه الدعوة الوحيدة لأن {org} تنشر هذا العنوان كعنوان اتصال عام. إن كنتم تفضّلون ألا تصلكم رسائل من WODDI مرة أخرى، {optout} ولن نكتب إليكم مجددًا.', 'optout' => 'انقروا هنا'],
];
/** The email for one organisation: [subject, html]. $tok '' gives a preview with links that go nowhere. */
function out_email(array $org, string $tok, ?string $lang = null, ?array $reach = null): array {
  $lang = $lang ?: ($org['lang'] ?: 'en'); $T = OUT_TEXT[$lang] ?? OUT_TEXT['en']; $rtl = $lang === 'ar';
  $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
  $orgName = (string) $org['name']; $country = (string) ($org['country'] ?: (country_name((string) $org['country_code']) ?: ''));
  $sub = fn(string $s) => strtr($s, ['{org}' => $e($orgName), '{country}' => $e($country !== '' ? $country : '…')]);
  $L = fn(string $k) => $tok !== '' ? out_link($tok, $k) : out_target('preview', $k);
  $reach = $reach ?? out_reach(); $n = count($reach);
  $logo = fn(string $f, string $alt) => '<img src="' . $e(out_origin() . '/assets/logos/email/' . $f . '-160.png') . '" width="72" height="72" alt="' . $e($alt) . '" style="display:inline-block;width:72px;height:72px;border-radius:50%;border:0;margin:0 6px">';
  $h3 = fn(string $s) => '<h3 style="margin:22px 0 8px;font-size:16px;color:#D4006A">' . $s . '</h3>';
  $p = fn(string $s) => '<p style="margin:0 0 12px;line-height:1.55">' . $s . '</p>';
  $fit = (string) ($org['network_fit'] ?? '');
  $nets = $fit === 'WNNN' ? [['wnnn', 'wnnn-disc', 'WNNN'], ['wgmn', 'wgmn-disc', 'WGMN']] : [['wgmn', 'wgmn-disc', 'WGMN'], ['wnnn', 'wnnn-disc', 'WNNN']];
  $netHtml = ''; foreach ($nets as [$k, $f, $alt]) $netHtml .= '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;margin:0 0 12px"><tr><td style="width:64px;vertical-align:top;padding-' . ($rtl ? 'left' : 'right') . ':10px"><img src="' . $e(out_origin() . '/assets/logos/email/' . $f . '-160.png') . '" width="56" height="56" alt="' . $alt . '" style="width:56px;height:56px;border-radius:50%"></td><td style="vertical-align:top;line-height:1.55">' . $T[$k] . '</td></tr></table>';
  $asks = ''; foreach ($T['asks'] as $a) $asks .= '<li style="margin:0 0 6px">' . $sub($e($a)) . '</li>';
  $linkOrder = $fit === 'WNNN' ? ['wnnn_lead', 'wnnn_member', 'wgmn_lead', 'wgmn_member'] : ['wgmn_lead', 'wgmn_member', 'wnnn_lead', 'wnnn_member'];
  $links = ''; foreach ($linkOrder as $k) $links .= '<li style="margin:0 0 8px"><a href="' . $e($L($k)) . '" style="color:#D4006A;font-weight:bold">' . $e($T['l_' . $k]) . '</a></li>';
  $links .= '<li style="margin:0 0 8px"><a href="' . $e($L('wdos')) . '" style="color:#5c8a0f;font-weight:bold">' . $e($T['l_wdos']) . ': woddicrm.org</a></li>';
  $reachTxt = $n ? strtr($e($T['reach']), ['{n}' => (string) $n, '{list}' => $e(implode(', ', $reach))]) : $e($T['reach0']);
  $html = '<div dir="' . ($rtl ? 'rtl' : 'ltr') . '" style="font-family:Arial,Helvetica,sans-serif;max-width:600px;margin:0 auto;color:#231019;font-size:15px;text-align:' . ($rtl ? 'right' : 'left') . '">'
    . '<div data-woddi-logo="1" style="text-align:center;padding:10px 0 6px">' . $logo('woddi-disc', 'WODDI') . $logo('wgmn-disc', 'WGMN') . $logo('wnnn-disc', 'WNNN') . '</div>'
    . '<div style="text-align:center;font-weight:bold;color:#D4006A;letter-spacing:.5px;margin:4px 0 14px">NO WOMAN IS LEFT OUT</div>'
    . '<div style="border-top:6px solid #D4006A;border-bottom:3px solid #7CB518;padding:20px 6px">'
    . $p($sub($e($T['dear']))) . $p($sub($e($T['p1']))) . $p($sub($e($T['p2'])))
    . $h3($e($T['h_nets'])) . $netHtml
    . $h3($e($T['h_how'])) . $p($T['how'])
    . $h3($e($T['h_reach'])) . $p($reachTxt)
    . $h3($sub($e($T['h_ask']))) . '<ul style="margin:0 0 12px;padding-' . ($rtl ? 'right' : 'left') . ':22px;line-height:1.5">' . $asks . '</ul>' . $p('<i>' . $e($T['safe']) . '</i>')
    . $h3($e($T['h_links'])) . '<ul style="margin:0 0 12px;padding-' . ($rtl ? 'right' : 'left') . ':22px">' . $links . '</ul>'
    . '<p style="margin:24px 0 6px;text-align:center"><a href="' . $e($L('respond')) . '" style="background:#D4006A;color:#ffffff;text-decoration:none;padding:13px 24px;border-radius:10px;font-weight:bold;display:inline-block">' . $e($T['button']) . '</a></p>'
    . '<p style="margin:0 0 18px;text-align:center;color:#7a6a72;font-size:13px">' . $e($T['btn_note']) . '</p>'
    . $p($T['sign']) . $p('<span style="color:#7a6a72;font-size:13px">' . strtr($e($T['contact']), ['{web}' => '<a href="' . $e($L('website')) . '" style="color:#D4006A">thewoddi.org</a>']) . '</span>')
    . '</div><p style="color:#7a6a72;font-size:12px;margin:14px 6px;line-height:1.5">' . strtr($sub($e($T['foot'])), ['{optout}' => '<a href="' . $e($L('optout')) . '" style="color:#7a6a72">' . $e($T['optout']) . '</a>']) . '</p>'
    . ($tok !== '' ? '<img src="' . $e(out_origin() . '/api/t/po/' . $tok . '.gif') . '" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px">' : '')
    . '</div>';
  return [strtr($T['subject'], ['{country}' => $country !== '' ? $country : 'your country', '{org}' => $orgName]), $html];
}

/* ---- sending ---- */
function out_brevo_base(): string { return preg_replace('#/smtp/email$#', '', (string) cfg('BREVO_API_URL', 'https://api.brevo.com/v3/smtp/email')) ?: 'https://api.brevo.com/v3'; }
/** One email through Brevo. Returns [ok, messageId, error]. */
function out_send_one(string $to, string $name, string $subject, string $html, string $replyTo, int $campaign, string $tok): array {
  if (!function_exists('mail_configured') || !mail_configured()) return [false, '', 'Email is not set up on this server (Brevo key or sender missing).'];
  $optout = out_link($tok, 'optout');
  $payload = ['sender' => ['email' => cfg('MAIL_FROM'), 'name' => 'WODDI Headquarters'], 'to' => [['email' => $to, 'name' => mb_substr($name, 0, 70) ?: $to]], 'subject' => $subject, 'htmlContent' => $html,
    'tags' => ['wdos-outreach', 'wdos-outreach-' . $campaign], 'headers' => ['List-Unsubscribe' => '<' . $optout . '>', 'X-WDOS-Token' => $tok]];
  if (filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $payload['replyTo'] = ['email' => $replyTo, 'name' => 'WODDI Headquarters'];
  $ch = curl_init((string) cfg('BREVO_API_URL', 'https://api.brevo.com/v3/smtp/email'));
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['api-key: ' . cfg('BREVO_API_KEY'), 'Content-Type: application/json', 'Accept: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
  $resp = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
  $j = json_decode($resp, true);
  if ($code >= 200 && $code < 300) return [true, (string) ($j['messageId'] ?? ''), ''];
  return [false, '', mb_substr($code ? 'HTTP ' . $code . ': ' . ((is_array($j) ? ($j['message'] ?? '') : '') ?: mb_substr(strip_tags($resp), 0, 200)) : 'No answer from Brevo: ' . $cerr, 0, 290)];
}
/** Paced sending: each sending campaign sends what its hourly pace allows, and nothing when Brevo's credits are low. */
function out_drain(int $max = 25): array {
  $sent = 0; $failed = 0;
  try {
    $camps = rows("SELECT * FROM outreach_campaigns WHERE status='sending' ORDER BY id");
    if (!$camps) return ['sent' => 0, 'failed' => 0];
    if (function_exists('eng_brevo_credits') && ($cr = eng_brevo_credits()) !== null && $cr < 40) {
      if (!setting('outreach_low_credit_told') || (int) setting('outreach_low_credit_told') < time() - 86400) { notify_hq('outreach', 'Partner emails paused: Brevo credits are low', "Brevo has $cr emails left today. WDOS sends the rest by itself when the credits come back.", '#/hq/outreach'); set_setting('outreach_low_credit_told', (string) time()); }
      return ['sent' => 0, 'failed' => 0, 'paused' => 'credits'];
    }
    $reach = out_reach();
    foreach ($camps as $c) {
      $hour = (int) val("SELECT COUNT(*) FROM outreach_sends WHERE campaign_id=? AND sent_at >= ?", [(int) $c['id'], gmdate('Y-m-d H:i:s', time() - 3600)]);
      $room = min($max - $sent, max(0, (int) $c['per_hour'] - $hour)); if ($room <= 0) continue;
      foreach (rows("SELECT s.*, o.name, o.country, o.country_code, o.network_fit, o.lang olang, o.opted_out_at FROM outreach_sends s JOIN outreach_orgs o ON o.id=s.org_id WHERE s.campaign_id=? AND s.status='queued' ORDER BY s.id LIMIT " . (int) $room, [(int) $c['id']]) as $s) {
        if (q("UPDATE outreach_sends SET status='sending', attempts=attempts+1 WHERE id=? AND status='queued'", [(int) $s['id']])->rowCount() !== 1) continue;
        if ($s['opted_out_at']) { q("UPDATE outreach_sends SET status='skipped', error='The organisation asked not to be written to.' WHERE id=?", [(int) $s['id']]); continue; }
        [$subject, $html] = out_email(['name' => $s['name'], 'country' => $s['country'], 'country_code' => $s['country_code'], 'network_fit' => $s['network_fit'], 'lang' => $s['lang']], (string) $s['token'], (string) $s['lang'], $reach);
        [$ok, $mid, $err] = out_send_one((string) $s['email'], (string) $s['name'], $subject, $html, (string) $c['reply_to'], (int) $c['id'], (string) $s['token']);
        if ($ok) { q("UPDATE outreach_sends SET status='sent', sent_at=?, message_id=?, error='' WHERE id=?", [now(), $mid, (int) $s['id']]); q("UPDATE outreach_orgs SET status=CASE WHEN status IN ('new','') THEN 'contacted' ELSE status END, updated_at=? WHERE id=?", [now(), (int) $s['org_id']]); $sent++; }
        else { q('UPDATE outreach_sends SET status=?, error=? WHERE id=?', [(int) $s['attempts'] + 1 < 3 && !str_contains($err, 'HTTP 400') ? 'queued' : 'failed', $err, (int) $s['id']]); $failed++; if ($failed >= 4) break 2; }
      }
      if (!val("SELECT 1 FROM outreach_sends WHERE campaign_id=? AND status IN ('queued','sending') LIMIT 1", [(int) $c['id']])) {
        q("UPDATE outreach_campaigns SET status='done', finished_at=? WHERE id=? AND status='sending'", [now(), (int) $c['id']]);
        notify_hq('outreach', 'Partner emails sent: ' . $c['title'], (int) val("SELECT COUNT(*) FROM outreach_sends WHERE campaign_id=? AND status='sent'", [(int) $c['id']]) . ' sent. Open Partner outreach to follow opens, clicks and answers.', '#/hq/outreach/' . $c['id']);
      }
    }
  } catch (PDOException $e) { /* before migration 080 */ }
  return ['sent' => $sent, 'failed' => $failed];
}
/** What Brevo saw happen to each email: delivered, bounced, blocked, marked as spam, opened, clicked. */
function out_poll_events(bool $force = false): array {
  $key = (string) cfg('BREVO_API_KEY'); if ($key === '') return ['checked' => 0, 'reason' => 'no key'];
  if (!$force && (int) setting('outreach_events_at') > time() - 900) return ['checked' => 0, 'reason' => 'recent'];
  set_setting('outreach_events_at', (string) time());
  try { if (!val("SELECT 1 FROM outreach_sends WHERE sent_at >= ? AND message_id<>'' LIMIT 1", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)])) return ['checked' => 0, 'reason' => 'nothing sent']; } catch (PDOException $e) { return ['checked' => 0]; }
  $start = gmdate('Y-m-d', time() - 29 * 86400); $end = gmdate('Y-m-d'); $seen = 0; $offset = 0;
  do {
    $url = out_brevo_base() . '/smtp/statistics/events?' . http_build_query(['tags' => 'wdos-outreach', 'startDate' => $start, 'endDate' => $end, 'limit' => 500, 'offset' => $offset, 'sort' => 'desc']);
    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['api-key: ' . $key, 'Accept: application/json']]);
    $raw = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) return ['checked' => $seen, 'reason' => 'HTTP ' . $code];
    $ev = (array) (json_decode($raw, true)['events'] ?? []);
    foreach ($ev as $x) {
      $mid = (string) ($x['messageId'] ?? ''); if ($mid === '') continue; $seen++;
      $s = row('SELECT * FROM outreach_sends WHERE message_id=? LIMIT 1', [$mid]); if (!$s) continue;
      $at = isset($x['date']) && strtotime((string) $x['date']) ? gmdate('Y-m-d H:i:s', strtotime((string) $x['date'])) : now();
      switch ((string) ($x['event'] ?? '')) {
        case 'delivered': q('UPDATE outreach_sends SET delivered_at=COALESCE(delivered_at,?) WHERE id=?', [$at, (int) $s['id']]); break;
        case 'hardBounces': case 'invalid': case 'blocked': case 'error':
          q("UPDATE outreach_sends SET bounced_at=COALESCE(bounced_at,?), bounce=?, status='failed', error=? WHERE id=?", [$at, (string) $x['event'], mb_substr((string) ($x['reason'] ?? 'The address did not accept the email.'), 0, 290), (int) $s['id']]);
          q("UPDATE outreach_orgs SET status='bad_address', updated_at=? WHERE id=? AND status IN ('new','contacted')", [now(), (int) $s['org_id']]); break;
        case 'softBounces': case 'deferred': q("UPDATE outreach_sends SET bounce=CASE WHEN bounce='' THEN ? ELSE bounce END WHERE id=?", [(string) $x['event'], (int) $s['id']]); break;
        case 'spam': case 'unsubscribed': q("UPDATE outreach_orgs SET opted_out_at=COALESCE(opted_out_at,?), status='opted_out' WHERE id=?", [$at, (int) $s['org_id']]); break;
        case 'opened': case 'uniqueOpened': case 'proxyOpen': q('UPDATE outreach_sends SET opened_at=COALESCE(opened_at,?) WHERE id=?', [$at, (int) $s['id']]); break;
        case 'clicks': q('UPDATE outreach_sends SET clicked_at=COALESCE(clicked_at,?) WHERE id=?', [$at, (int) $s['id']]); break;
      }
    }
    $offset += 500;
  } while (count($ev) === 500 && $offset < 5000);
  return ['checked' => $seen];
}
function outreach_tick(): void { try { out_drain(25); out_poll_events(); } catch (Throwable $e) { error_log('[wdos outreach] ' . $e->getMessage()); } }
