<?php
declare(strict_types=1);
/* v109.71: the WDOS voice and text assistant, for HQ and every leadership dashboard (Azeez, 3 Dec 2026).
 * She speaks or types a question in the language she chose. WDOS works out what she wants from the words (in all eight WDOS
 * languages), answers from its own records, inside her own area only, and replies in her language. Where the words are not
 * recognised, the AI service turns them into English and the same rules answer; WDOS never lets the AI make up a figure.
 *
 * What it answers or does:
 *   - how many volunteer leaders (or members, or chapters) in a country, state or region, LGA or district, or ward
 *   - which leadership positions are vacant, there or in her area
 *   - when her monthly report is due, and its status
 *   - her tasks: open, overdue, the next deadline
 *   - "take me to" any page of her dashboard
 *   - ring a person by name, or start a group call (with named people, or her team)
 *   - how she is doing (a leader) or the executive summary (HQ) */

const AS_NAV = [      // [hash, label, words in the eight languages]
  ['#/tasks', 'Tasks', ['task', 'tâche', 'tache', 'tarefa', 'kazi', 'aiki', 'iṣẹ', 'ise', 'ọrụ', 'oru', 'مهام', 'مهمة']],
  ['#/reporting', 'Reports', ['report', 'rapport', 'relatório', 'relatorio', 'ripoti', 'rahoto', 'ìròyìn', 'iroyin', 'akụkọ', 'akuko', 'تقرير', 'تقارير']],
  ['#/meetings', 'Meetings', ['meeting', 'réunion', 'reunion', 'reunião', 'reuniao', 'mkutano', 'mikutano', 'taro', 'ìpàdé', 'ipade', 'nzukọ', 'nzuko', 'اجتماع']],
  ['#/calls', 'Voice calls', ['calls page', 'call page', 'appels', 'chamadas', 'simu', 'kira', 'ìpè', 'oku', 'المكالمات']],
  ['#/calendar', 'Annual calendar', ['calendar', 'calendrier', 'calendário', 'calendario', 'kalenda', 'kalanda', 'kàlẹ́ńdà', 'kalenda', 'تقويم']],
  ['#/chapter-framework', 'Chapter framework', ['chapter framework', 'chapter proposal', 'propose a chapter']],
  ['#/chapters', 'Chapters', ['chapter', 'chapitre', 'capítulo', 'capitulo', 'tawi', 'reshe', 'ẹ̀ka', 'eka', 'ngalaba', 'فرع', 'فروع']],
  ['#/members', 'Members', ['member', 'membre', 'membro', 'mwanachama', 'wanachama', 'mamba', 'ọmọ ẹgbẹ', 'omo egbe', 'onye otu', 'عضو', 'أعضاء']],
  ['#/messages', 'Messages', ['message', 'mensagem', 'ujumbe', 'saƙo', 'sako', 'ìfiránṣẹ́', 'ifiranse', 'ozi', 'رسالة', 'رسائل']],
  ['#/notifications', 'Notifications', ['notification', 'notificação', 'notificacao', 'arifa', 'sanarwa', 'ìkéde', 'ikede', 'ọkwa', 'okwa', 'إشعار']],
  ['#/onboarding', 'Onboarding', ['onboarding', 'intégration', 'integração', 'mafunzo ya awali']],
  ['#/activation', 'My activation', ['activation', 'ativação', 'ativacao', 'uanzishaji']],
  ['#/settings', 'Settings and profile', ['setting', 'profile', 'profil', 'paramètre', 'perfil', 'configuração', 'mipangilio', 'saiti', 'ètò', 'eto', 'ntọala', 'إعدادات', 'ملف']],
  ['#/my-role', 'My appointment', ['appointment', 'nomination', 'nomeação', 'uteuzi', 'nadi', 'ìyànsípò', 'تعيين']],
  ['#/letters', 'Letters', ['letter', 'lettre', 'carta', 'barua', 'wasiƙa', 'lẹ́tà', 'akwụkwọ ozi', 'رسالة رسمية']],
  ['#/targets', 'Targets', ['target', 'objectif', 'meta', 'lengo', 'manufa', 'àfojúsùn', 'ebumnuche', 'هدف']],
  ['#/leadmap', 'Leadership map', ['leadership map', 'leaders map', 'carte', 'mapa', 'ramani', 'taswira', 'àwòrán', 'خريطة']],
  ['#/leadership', 'Leadership', ['leadership', 'direction', 'liderança', 'uongozi', 'shugabanci', 'aṣáájú', 'ndu', 'قيادة']],
  ['#/referrals', 'Referral links', ['referral', 'parrainage', 'indicação', 'rufaa', 'tura', 'ìtọ́kasí', 'إحالة']],
  ['#/', 'Dashboard', ['dashboard', 'home', 'tableau de bord', 'accueil', 'painel', 'início', 'dashibodi', 'nyumbani', 'gida', 'ilé', 'ile', 'ụlọ', 'لوحة', 'الرئيسية']],
];
const AS_NAV_HQ = [['#/hq/world', 'Global structure', ['global structure', 'world', '197', 'monde', 'mundo', 'dunia', 'duniya', 'àgbáyé', 'ụwa', 'العالم']],
  ['#/hq/oversight', 'Leader compliance', ['compliance', 'conformité', 'conformidade', 'utiifu', 'bin doka', 'oversight', 'الامتثال']],
  ['#/hq/task-assignments', 'HQ task assignments', ['task assignment', 'assign a task', 'assigner', 'atribuir']],
  ['#/hq/seat-tracker', 'Seat tracker', ['seat tracker', 'seats', 'sièges', 'assentos', 'viti', 'kujeru']],
  ['#/command', 'Command centre', ['command', 'commande', 'comando', 'amri', 'umarni']],
  ['#/envoys', 'WODDI Envoys', ['envoy', 'envoyé', 'enviado', 'mjumbe', 'jakada', 'aṣojú']],
  ['#/leaders', 'Leader dashboards', ['leader dashboard']], ['#/staff', 'Staff and logins', ['staff', 'personnel', 'funcionários', 'wafanyakazi', 'ma\'aikata']]];
/* the words that say what she wants, in the eight languages */
const AS_WORDS = [
  'navigate' => ['take me', 'go to', 'open', 'show me the', 'navigate', 'bring me', 'aller', 'ouvre', 'ouvrir', 'emmène', 'vai para', 'abre', 'abrir', 'leva-me', 'nipeleke', 'fungua', 'nenda', 'kai ni', 'buɗe', 'bude', 'je zuwa', 'mú mi lọ', 'mu mi lo', 'ṣí', 'si oju', 'kpọrọ m', 'gaa na', 'mepee', 'افتح', 'اذهب', 'خذني'],
  'call' => ['call', 'ring', 'phone', 'appelle', 'appeler', 'téléphone', 'ligar', 'ligue', 'telefonar', 'piga simu', 'mpigie', 'kira', 'yi kira', 'pe', 'pè', 'kpọọ', 'kpoo', 'kpọ', 'اتصل', 'كلم'],
  'group' => ['group call', 'group', 'conference', 'appel de groupe', 'groupe', 'chamada em grupo', 'grupo', 'kikundi', 'simu ya kikundi', 'ƙungiya', 'kungiya', 'ẹgbẹ́', 'egbe', 'otu', 'جماعية', 'مجموعة'],
  'vacant' => ['vacant', 'vacancy', 'vacancies', 'empty seat', 'unfilled', 'not filled', 'vacant', 'libre', 'poste vacant', 'postes vacants', 'vago', 'vaga', 'wazi', 'nafasi', 'babu kowa', 'ba kowa', 'gurbi', 'ṣófo', 'sofo', 'tọ̀rọ̀', 'efu', 'enweghị onye', 'شاغر', 'شاغرة'],
  'due' => ['due', 'deadline', 'when is my report', 'échéance', 'date limite', 'quand', 'prazo', 'quando', 'lini', 'mwisho', 'yaushe', 'wa\'adi', 'nígbà wo', 'nigba wo', 'ọjọ́', 'mgbe ole', 'oge', 'متى', 'موعد'],
  'leaders' => ['leader', 'coordinator', 'responsable', 'dirigeante', 'coordinatrice', 'líder', 'lider', 'coordenadora', 'kiongozi', 'viongozi', 'shugaba', 'shugabanni', 'olórí', 'olori', 'onye ndu', 'ndị ndu', 'قائد', 'قائدات', 'قادة'],
  'members' => ['member', 'membre', 'membro', 'mwanachama', 'wanachama', 'mamba', 'ọmọ ẹgbẹ', 'onye otu', 'عضو', 'أعضاء'],
  'chapters' => ['chapter', 'chapitre', 'capítulo', 'tawi', 'matawi', 'reshe', 'ẹ̀ka', 'ngalaba', 'فرع', 'فروع'],
  'count' => ['how many', 'number of', 'count', 'total', 'combien', 'nombre', 'quantos', 'quantas', 'número', 'ngapi', 'idadi', 'nawa', 'adadi', 'mélòó', 'meloo', 'ole', 'ọnụ ọgụgụ', 'كم', 'عدد'],
  'tasks' => ['task', 'tâche', 'tarefa', 'kazi', 'aiki', 'iṣẹ', 'ọrụ', 'مهام', 'مهمة'],
  'report' => ['report', 'rapport', 'relatório', 'ripoti', 'rahoto', 'ìròyìn', 'iroyin', 'akụkọ', 'تقرير'],
  'summary' => ['summary', 'how am i doing', 'how are we doing', 'résumé', 'resumo', 'muhtasari', 'taƙaitaccen', 'àkópọ̀', 'nchịkọta', 'ملخص'],
  'help' => ['help', 'what can you do', 'aide', 'ajuda', 'msaada', 'taimako', 'ìrànlọ́wọ́', 'enyemaka', 'مساعدة'],
];
function as_low(string $s): string { return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)), 'UTF-8'); }
function as_has(string $text, string $kind): bool { foreach (AS_WORDS[$kind] as $w) if (as_word_in($text, $w)) return true; return false; }
/** A word or phrase inside the text, at a word boundary for Latin letters (so "ring" does not match "during"). */
function as_word_in(string $text, string $w, bool $whole = false): bool {
  $w = mb_strtolower($w, 'UTF-8'); if ($w === '') return false;
  if (preg_match('/^[\p{Latin}\p{M}\d\' ]+$/u', $w)) return (bool) preg_match('/(?<![\p{L}])' . preg_quote($w, '/') . (($whole || mb_strlen($w) <= 3) ? '(?![\p{L}])' : '') . '/u', $text);      // short words whole, longer ones also as the start of a word (task, tasks)
  return mb_strpos($text, $w) !== false;
}

/* ---- places named in the question ---------------------------------------------------------------------------- */
/** The longest name from the list that appears in the text. */
function as_pick(string $text, array $names): string {
  $best = ''; foreach ($names as $n) { $n = (string) $n; if (mb_strlen($n) < 3) continue; $k = mb_strtolower($n, 'UTF-8'); if (mb_strlen($k) > mb_strlen($best) && as_word_in($text, $k, true)) $best = $n; }      /* place names whole: Niger State is not in "Nigeria" */ return $best;
}
/** The place a question is about: a country, then a state or region, an LGA or district, a ward or cluster, by name. */
function as_place(string $text, ?array $home): array {
  $cc = '';
  $names = []; foreach (world_all() as $c) $names[$c['code']] = $c['name'];
  $names += ['NG' => 'Nigeria', 'GB' => 'United Kingdom', 'US' => 'United States', 'CI' => 'Côte d\'Ivoire', 'CD' => 'DR Congo'];
  $alias = ['uk' => 'GB', 'britain' => 'GB', 'england' => 'GB', 'usa' => 'US', 'america' => 'US', 'ivory coast' => 'CI', 'congo kinshasa' => 'CD', 'naijeriya' => 'NG', 'najeriya' => 'NG', 'nàìjíríà' => 'NG', 'nigéria' => 'NG', 'نيجيريا' => 'NG', 'ghana' => 'GH', 'غانا' => 'GH', 'kenya' => 'KE', 'كينيا' => 'KE'];
  $hit = as_pick($text, array_values($names)); if ($hit !== '') $cc = (string) array_search($hit, $names, true);
  if ($cc === '') foreach ($alias as $a => $code) if (as_word_in($text, $a)) { $cc = $code; break; }
  // "Niger State", "Ondo state": a country's name followed by "state" is a state of her own country (or Nigeria), not the country
  if ($cc !== '' && as_word_in($text, mb_strtolower($hit, 'UTF-8') . ' state', true)) {
    $own = (string) ($home['cc'] ?? 'NG'); $own = $own !== '' ? $own : 'NG';
    if (in_array(mb_strtolower($hit), array_map('mb_strtolower', lm_child_names(['cc' => $own, 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0], ['WGMN', 'WNNN'])), true)) $cc = '';
  }
  $n = ['cc' => $cc, 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0];
  $search = $cc !== '' ? $cc : (string) ($home['cc'] ?? 'NG');
  $states = lm_child_names(['cc' => $search, 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0], ['WGMN', 'WNNN']);
  $st = as_pick($text, $states);
  if ($st !== '') { $n['cc'] = $search; $n['state'] = $st; }
  // an LGA or district: inside the named state, or anywhere in the country (Nigeria's full list says which state it is in)
  $lgaNames = [];
  if ($n['state'] !== '') $lgaNames = array_fill_keys(lm_child_names(array_merge($n, ['cc' => $search]), ['WGMN', 'WNNN']), $n['state']);
  elseif ($search === 'NG') { $all = json_decode((string) @file_get_contents(dirname(__DIR__) . '/assets/geo/ng-lgas.json'), true) ?: []; foreach ($all as $s => $l) foreach ($l as $x) $lgaNames[$x] = $s; }
  else foreach (rows("SELECT DISTINCT state_region s, lga l FROM users WHERE country_code=? AND lga<>'' AND status='active' LIMIT 3000", [$search]) as $r) $lgaNames[$r['l']] = $r['s'];
  $lga = as_pick($text, array_keys($lgaNames));
  if ($lga !== '' && mb_strtolower($lga) !== mb_strtolower($n['state'])) { $n['cc'] = $search; $n['state'] = $n['state'] ?: (string) $lgaNames[$lga]; $n['lga'] = $lga; }
  if ($n['lga'] !== '') { $comm = as_pick($text, lm_child_names($n, ['WGMN', 'WNNN'])); if ($comm !== '' && mb_strtolower($comm) !== mb_strtolower($n['lga'])) $n['comm'] = $comm; }
  return $n;
}

/* ---- the answers ---------------------------------------------------------------------------------------------- */
function as_scope(array $u): array {
  $hq = is_hq($u); $seat = $hq ? null : lm_seat_of((int) $u['id']);
  return [$hq, $seat ? $seat['place'] : null, $seat];
}
/** The place she may ask about: HQ anywhere; a leader inside her own area. Returns [place, note]. */
function as_allowed(array $asked, bool $hq, ?array $home): array {
  if ($hq) return [$asked, ''];
  if (!$home) return [null, 'You can ask about your own area once you hold a leadership seat.'];
  if ($asked['cc'] === '' && $asked['state'] === '' && $asked['lga'] === '') return [$home, ''];
  $asked['cc'] = $asked['cc'] ?: $home['cc'];
  if (lm_inside($asked, $home)) return [$asked, ''];
  return [$home, 'That place is outside your area, so here is your own area instead.'];
}
function as_place_label(array $n): string { return $n['cc'] === '' ? 'all countries' : lm_place_name($n); }
function as_count(array $u, string $text, string $what): array {
  [$hq, $home] = as_scope($u); [$n, $note] = as_allowed(as_place($text, $home), $hq, $home);
  if (!$n) return ['answer' => $note];
  $net = as_word_in($text, 'wnnn') ? 'WNNN' : (as_word_in($text, 'wgmn') ? 'WGMN' : '');
  $where = as_place_label($n);
  if ($what === 'leaders') {
    $by = ['WGMN' => 0, 'WNNN' => 0]; $lv = [];
    foreach (lm_seats() as $s) { if (in_array($s['status'], ['on_leave', 'suspended'], true)) continue; if ($n['cc'] !== '' && !lm_inside($s['place'], $n)) continue; if ($net && $s['network'] !== $net) continue;
      $by[$s['network']]++; $lv[$s['level']] = ($lv[$s['level']] ?? 0) + 1; }
    $tot = $by['WGMN'] + $by['WNNN']; $names = world_level_names($n['cc'] ?: 'NG');
    $parts = []; foreach (LM_LEVELS as $l) if (!empty($lv[$l])) $parts[] = $lv[$l] . ' at ' . ($n['cc'] ? $names[$l] : (ST_LEVELS[$l] ?? $l)) . ' level';
    return ['answer' => trim($note . ' ') . "You have $tot volunteer leader" . ($tot === 1 ? '' : 's') . " in $where" . ($net ? " in $net" : '') . ($net ? '.' : ": {$by['WGMN']} WGMN and {$by['WNNN']} WNNN.") . ($parts ? ' That is ' . implode(', ', $parts) . '.' : ''),
      'data' => ['total' => $tot, 'by_network' => $by, 'by_level' => $lv, 'place' => $n], 'link' => $hq && $n['cc'] ? ['#/hq/world/' . $n['cc'] . '?' . http_build_query(array_filter(['state' => $n['state'], 'lga' => $n['lga'], 'comm' => $n['comm']])), 'Open it on the structure'] : ['#/leadmap', 'Open the leadership map']];
  }
  $w = "u.status='active' AND u.role NOT IN ('hq_admin','super_admin')"; $p = [];
  foreach (['cc' => 'u.country_code', 'state' => 'u.state_region', 'lga' => 'u.lga', 'comm' => 'u.community'] as $k => $col) if ($n[$k] !== '') { $w .= " AND $col=?"; $p[] = $n[$k]; }
  if ($net) { $w .= ' AND u.network=?'; $p[] = $net; }
  if ($what === 'members') { $c = (int) val("SELECT COUNT(*) FROM users u WHERE $w", $p); return ['answer' => trim($note . ' ') . "There are $c registered members in $where" . ($net ? " in $net" : '') . '.', 'data' => ['total' => $c]]; }
  $w2 = "status NOT IN ('merged','closed')"; $p2 = [];
  foreach (['cc' => 'country_code', 'state' => 'state_region', 'lga' => 'lga', 'comm' => 'community'] as $k => $col) if ($n[$k] !== '') { $w2 .= " AND $col=?"; $p2[] = $n[$k]; }
  if ($net) { $w2 .= ' AND network=?'; $p2[] = $net; }
  $r = row("SELECT COUNT(*) n, COALESCE(SUM(status IN ('eligible','active','full')),0) open_ok FROM chapters WHERE $w2", $p2);
  return ['answer' => trim($note . ' ') . 'There are ' . (int) $r['n'] . " chapters in $where; " . (int) $r['open_ok'] . ' have reached ' . policy_int('chapter_min_active') . ' members.', 'data' => ['total' => (int) $r['n']], 'link' => ['#/chapters', 'Open Chapters']];
}
function as_vacant(array $u, string $text): array {
  [$hq, $home] = as_scope($u); [$n, $note] = as_allowed(as_place($text, $home), $hq, $home);
  if (!$n) return ['answer' => $note];
  if ($n['cc'] === '') {
    $ws = world_structure(); $T = $ws['totals']; $present = array_filter($ws['countries'], fn($c) => $c['present'] && $c['counts']['vacant'] > 0);
    usort($present, fn($a, $b) => $b['members'] <=> $a['members']);
    return ['answer' => "{$T['by_status']['vacant']} of the {$T['seats']} country-level seats are vacant. Where WODDI already has members, the first to fill are " . implode(', ', array_map(fn($c) => $c['name'] . ' (' . $c['counts']['vacant'] . ')', array_slice($present, 0, 5))) . '.',
      'link' => ['#/hq/world?show=vacant', 'Open the vacant country seats']];
  }
  $d = world_drill($n['cc'], ['state' => $n['state'], 'lga' => $n['lga'], 'comm' => $n['comm']]);
  $here = array_values(array_filter($d['here'], fn($s) => !$s['holder']));
  $kids = array_values(array_filter($d['children'], fn($c) => $c['vacant'] > 0)); usort($kids, fn($a, $b) => $b['vacant'] <=> $a['vacant']);
  $txt = trim($note . ' ') . ($here ? 'In ' . $d['here_name'] . ', ' . count($here) . ' seat' . (count($here) === 1 ? ' is' : 's are') . ' vacant: ' . implode(', ', array_map(fn($s) => $s['network'] . ' ' . $s['title'], $here)) . '.' : 'Every seat in ' . $d['here_name'] . ' is filled.');
  if ($kids) $txt .= ' Below it, ' . count($kids) . ' ' . $d['level_name'] . (count($kids) === 1 ? ' has' : ' units have') . ' vacancies, most in ' . implode(', ', array_map(fn($c) => $c['name'] . ' (' . $c['vacant'] . ')', array_slice($kids, 0, 4))) . '.';
  return ['answer' => $txt, 'data' => ['vacant_here' => $here, 'children' => array_slice($kids, 0, 10)], 'link' => $hq ? ['#/hq/world/' . $n['cc'] . '?' . http_build_query(array_filter(['state' => $n['state'], 'lga' => $n['lga'], 'comm' => $n['comm']])), 'Open it on the structure'] : ['#/leadmap', 'Open the leadership map, with a referral link for each vacant seat']];
}
function as_due(array $u): array {
  [$from, , $due] = rp_period('monthly'); $label = (new DateTimeImmutable($from))->format('F Y'); $dueTxt = (new DateTimeImmutable($due))->format('l j F Y');
  if (is_hq($u)) { $f = row("SELECT COUNT(*) n, COALESCE(SUM(status IN ('submitted','approved','escalated')),0) s FROM report_instances WHERE template='monthly_leadership' AND period_start=?", [$from]);
    return ['answer' => "The $label monthly reports are due on $dueTxt. " . (int) $f['s'] . ' have been submitted so far.', 'link' => ['#/reporting/compliance', 'Open reporting compliance']]; }
  $me = rp_me($u); if (!$me['unit_key']) return ['answer' => 'You have no monthly report to file, because you do not hold a leadership seat.'];
  $r = row("SELECT * FROM report_instances WHERE unit_key=? AND template='monthly_leadership' AND period_start=? AND status<>'superseded' ORDER BY version DESC LIMIT 1", [$me['unit_key'], $from]);
  $state = $r ? rpx_status($r)[1] : (rp_today()->format('Y-m-d') > $due ? 'Overdue' : 'Not started');
  $days = (int) floor((strtotime($due) - strtotime(rp_today()->format('Y-m-d'))) / 86400);
  return ['answer' => "Your $label monthly report is due on $dueTxt" . ($days > 0 ? ", in $days day" . ($days === 1 ? '' : 's') : ($days === 0 ? ', today' : ', ' . (-$days) . ' days ago')) . ". Its status: $state.",
    'link' => $r ? ['#/reporting/r/' . $r['id'], 'Open my report'] : ['#/reporting/new/monthly_leadership', 'Start my report']];
}
function as_tasks(array $u): array {
  $id = (int) $u['id']; $today = work_today();
  $r = row("SELECT COALESCE(SUM(status IN " . TASK_OPEN . "),0) open, COALESCE(SUM(status IN " . TASK_OPEN . " AND due_on IS NOT NULL AND due_on<?),0) overdue, COALESCE(SUM(status='returned'),0) returned FROM tasks WHERE assignee_id=?", [$today, $id]);
  $next = row("SELECT id, title, due_on FROM tasks WHERE assignee_id=? AND status IN ('open','in_progress','returned') AND due_on IS NOT NULL AND due_on>=? ORDER BY due_on LIMIT 1", [$id, $today]);
  return ['answer' => 'You have ' . (int) $r['open'] . ' open task' . ((int) $r['open'] === 1 ? '' : 's') . ', ' . (int) $r['overdue'] . ' overdue' . ((int) $r['returned'] ? ' and ' . (int) $r['returned'] . ' returned for correction' : '') . '.' . ($next ? ' The next one due is "' . $next['title'] . '" on ' . date('j F', strtotime($next['due_on'])) . '.' : ''),
    'link' => $next ? ['#/tasks/' . $next['id'], 'Open that task'] : ['#/tasks', 'Open my tasks']];
}
function as_navigate(array $u, string $text): ?array {
  $list = is_hq($u) ? array_merge(AS_NAV_HQ, AS_NAV) : AS_NAV; $best = null; $bl = 0;
  foreach ($list as [$hash, $label, $words]) foreach (array_merge([mb_strtolower($label)], $words) as $w) { $w = mb_strtolower($w, 'UTF-8'); if (mb_strlen($w) > $bl && as_word_in($text, $w)) { $best = [$hash, $label]; $bl = mb_strlen($w); } }
  return $best ? ['answer' => 'Opening ' . $best[1] . '.', 'action' => ['type' => 'navigate', 'to' => $best[0]]] : null;
}
/** A name after "call": the people she may ring, best match first. */
function as_people(array $u, string $text): array {
  $strip = array_merge(AS_WORDS['call'], AS_WORDS['group'], ['please', 'with', 'and', 'me', 'a', 'to', 'avec', 'et', 'com', 'e', 'na', 'da', 'pẹ̀lú', 'ati', 'مع', 'و', 'my', 'team', 'start', 'make', 'normal', 'voice', 'mon', 'ma', 'minha', 'meu']);
  $rest = ' ' . $text . ' '; foreach ($strip as $w) $rest = preg_replace('/(?<![\p{L}])' . preg_quote(mb_strtolower($w), '/') . '(?![\p{L}])/u', ' ', $rest);
  $out = [];
  foreach (preg_split('/\s*(?:,|\band\b|\bet\b|\bna\b|\bda\b|\be\b| و )\s*/u', trim(preg_replace('/\s+/', ' ', $rest))) as $chunk) {
    $chunk = trim($chunk); if (mb_strlen($chunk) < 2) continue;
    $hit = vc_people($u, $chunk); if (!$hit) { $first = explode(' ', $chunk)[0]; if (mb_strlen($first) >= 3) $hit = vc_people($u, $first); }
    if ($hit) { $p = $hit[0]; $out[(int) $p['id']] = ['id' => (int) $p['id'], 'name' => trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''))]; }
  }
  return array_values($out);
}
function as_call(array $u, string $text, bool $group): array {
  if (!vc_can_call($u)) return ['answer' => 'Voice calls are for volunteer leaders, WODDI Envoys and WODDI HQ.'];
  $hqWanted = !is_hq($u) && (as_word_in($text, 'hq') || as_word_in($text, 'headquarters') || as_word_in($text, 'siège'));
  $people = as_people($u, $text);
  if ($group) {
    if (count($people) >= 1) return ['answer' => 'Starting a group call with ' . implode(', ', array_column($people, 'name')) . '.', 'action' => ['type' => 'group_call', 'people' => $people]];
    return ['answer' => 'Opening voice calls. Tick the people for the group call, then start it.', 'action' => ['type' => 'navigate', 'to' => '#/calls']];
  }
  if ($hqWanted) return ['answer' => 'Ringing WODDI HQ.', 'action' => ['type' => 'call', 'to' => 'hq', 'name' => 'WODDI HQ']];
  if ($people) return ['answer' => 'Ringing ' . $people[0]['name'] . '.', 'action' => ['type' => 'call', 'to' => $people[0]['id'], 'name' => $people[0]['name']]];
  return ['answer' => 'I did not find that person among the people you can ring. Opening voice calls so you can choose.', 'action' => ['type' => 'navigate', 'to' => '#/calls']];
}
function as_summary(array $u): array {
  if (is_hq($u)) { $s = exec_summary_latest() ?: exec_summary_build((int) $u['id']); $lines = array_values(array_filter(array_map('trim', explode("\n", $s['summary'])), fn($l) => str_starts_with($l, '-')));
    return ['answer' => implode(' ', array_map(fn($l) => ltrim($l, '- '), array_slice($lines, 0, 4))), 'link' => ['#/hq/oversight', 'Open the full summary']]; }
  try { $n = leader_ai_note((int) $u['id'], (int) $u['id']); } catch (Throwable $e) { return ['answer' => 'Once you hold a leadership seat, I can tell you how your reports and tasks stand.']; }
  return ['answer' => implode(' ', array_map(fn($l) => ltrim(trim($l), '- '), array_filter(explode("\n", $n['note'])))), 'link' => ['#/tasks/history', 'Open my task history']];
}
const AS_EXAMPLES = ['How many volunteer leaders do I have in Lagos?', 'Which leadership positions are vacant in Ikeja?', 'When is my report due?', 'What tasks do I have?', 'Take me to meetings', 'Call Amara', 'Start a group call with Amara and Ngozi', 'How many chapters are in my area?', 'How am I doing?'];

/** Work out what she asked, from the words alone. Null when nothing is recognised. */
function as_route(array $u, string $text): ?array {
  $t = as_low($text);
  if ($t === '' || as_has($t, 'help')) return ['answer' => 'You can ask me, for example: ' . implode(' · ', AS_EXAMPLES), 'intent' => 'help'];
  if (as_has($t, 'group') && as_has($t, 'call') || (as_word_in($t, 'group call'))) return as_call($u, $t, true) + ['intent' => 'group_call'];
  if (as_has($t, 'call') && !as_has($t, 'count') && !as_word_in($t, 'calls page') && !as_has($t, 'navigate')) return as_call($u, $t, false) + ['intent' => 'call'];
  if (as_has($t, 'vacant')) return as_vacant($u, $t) + ['intent' => 'vacant'];
  if (as_has($t, 'due') && as_has($t, 'report')) return as_due($u) + ['intent' => 'report_due'];
  if (as_has($t, 'count') && as_has($t, 'leaders')) return as_count($u, $t, 'leaders') + ['intent' => 'count_leaders'];
  if (as_has($t, 'count') && as_has($t, 'chapters')) return as_count($u, $t, 'chapters') + ['intent' => 'count_chapters'];
  if (as_has($t, 'count') && as_has($t, 'members')) return as_count($u, $t, 'members') + ['intent' => 'count_members'];
  if (as_has($t, 'count') && as_has($t, 'tasks')) return as_tasks($u) + ['intent' => 'tasks'];
  if (as_has($t, 'navigate')) { $n = as_navigate($u, $t); if ($n) return $n + ['intent' => 'navigate']; }
  if (as_has($t, 'tasks') && !as_has($t, 'navigate')) return as_tasks($u) + ['intent' => 'tasks'];
  if (as_has($t, 'summary')) return as_summary($u) + ['intent' => 'summary'];
  if (as_has($t, 'leaders') && (as_word_in($t, 'how') || as_word_in($t, 'who'))) return as_count($u, $t, 'leaders') + ['intent' => 'count_leaders'];
  if (as_has($t, 'report')) return as_due($u) + ['intent' => 'report_due'];
  $n = as_navigate($u, $t); if ($n && mb_strlen($t) <= 40) return $n + ['intent' => 'navigate'];
  return null;
}
/** Through the AI: the question in English, so the same rules can answer it. Never an answer of its own. */
function as_to_english(string $text, string $lang): string {
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return '';
  try { $r = Ai::chat('assistant_intent', 'You turn a question to a women\'s network assistant into short plain English. Keep every name of a person or place exactly as written. Reply with the English sentence only.', $text, ['class' => 'aggregate', 'max_tokens' => 80, 'ttl' => 86400]); }
  catch (Throwable $e) { return ''; }
  return !empty($r['ok']) ? trim((string) $r['text']) : '';
}
/** The answer in her language, where the AI service is there; otherwise in English. */
function as_in_lang(string $text, string $lang): string {
  if ($lang === 'en' || $text === '' || !class_exists('Ai') || !Ai::enabled() || !Ai::lanes() || !defined('AI_LANG_NAMES') || !isset(AI_LANG_NAMES[$lang])) return $text;
  try { $r = Ai::chat('assistant_reply', 'Translate this message from WDOS, the system of a women\'s network, into ' . AI_LANG_NAMES[$lang] . '. Keep numbers, dates and names exactly. Simple, warm words. Reply with the translation only.', $text, ['class' => 'aggregate', 'max_tokens' => 400, 'ttl' => 86400]); }
  catch (Throwable $e) { return $text; }
  return !empty($r['ok']) && trim((string) $r['text']) !== '' ? trim((string) $r['text']) : $text;
}
function as_ask(array $u, string $text, string $lang): array {
  $lang = preg_match('/^[a-z]{2}$/', $lang) ? $lang : 'en';
  $r = as_route($u, $text); $via = 'rules';
  if (!$r && $lang !== 'en') { $en = as_to_english($text, $lang); if ($en !== '') { $r = as_route($u, $en); $via = 'ai'; } }
  if (!$r) { $en = as_to_english($text, 'en'); if ($en !== '' && as_low($en) !== as_low($text)) { $r = as_route($u, $en); $via = 'ai'; } }
  if (!$r) $r = ['answer' => 'I did not understand that yet. You can ask me, for example: ' . implode(' · ', array_slice(AS_EXAMPLES, 0, 5)), 'intent' => 'unknown'];
  $english = $r['answer']; $r['answer'] = as_in_lang($english, $lang); $r['answer_en'] = $english; $r['via'] = $via; $r['lang'] = $lang;
  if (!empty($r['link'])) $r['link'] = ['to' => $r['link'][0], 'label' => as_in_lang($r['link'][1], $lang)];
  // questions are not written to the activity feed: they are private to her, and would crowd out the work leaders do
  return $r;
}
