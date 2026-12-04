<?php
declare(strict_types=1);
/* v109.105: the HQ Leadership Intelligence Report (Azeez, 4 Dec 2026: "an AI-powered report HQ can download to make an informed decision
 * ... every country, every region, every report, task, leaderboard, compliance, every structure ... in PDF and in Excel ... charts and
 * write-ups for each network. No discrepancies, no mistake").
 *
 * ONE SET OF FIGURES. Every figure comes from the functions behind WDOS's own screens, so the report agrees with them:
 *   the serving leaders and sign-in  = Dashboard access (access_rows)        the report, tasks and score = Leader compliance (oversight_rows)
 *   seats, filled and vacant         = Seat tracker (st_country)             members, chapters, countries = Global structure (world_structure)
 *   leaderboard score                = Leaderboard (lm_kpis, 30 days)
 * hr_data() joins them leader by leader (the same 300 people in each) and checks its own totals before anything is written; a
 * mismatch is printed in the report, never hidden.
 * THE AI WRITES, IT DOES NOT COUNT. The write-ups are drafted from those figures only. Every number in every AI sentence is checked
 * against the figures; a sentence with a number that is not in them is removed. Without the AI, WDOS's own plain summary is used. */
require_once __DIR__ . '/pdf_fns.php';
require_once __DIR__ . '/xlsx_fns.php';

const HR_LEVELS = ['country' => 'Country', 'state_region' => 'State or Region', 'lga' => 'LGA or District', 'community_cluster' => 'Community Cluster', 'chapter' => 'Chapter'];
const HR_REPORT = ['submitted' => 'Submitted', 'under_review' => 'Under review', 'reviewed' => 'Reviewed', 'pending' => 'Not yet due', 'overdue' => 'Overdue', 'returned' => 'Returned for clarification'];
function hr_pct(int $a, int $b): string { return $b ? (string) round(100 * $a / $b) . '%' : '0%'; }
function hr_in(string $rs): bool { return in_array($rs, ['submitted', 'under_review', 'reviewed'], true); }

/** Everything in the report, for one network ('' both) and one country ('' all). */
function hr_data(string $net = '', string $cc = ''): array {
  @set_time_limit(300);
  $f = ['network' => $net, 'cc' => $cc];
  $acc = []; foreach (access_rows($f) as $r) $acc[$r['user_id']] = $r;
  $ovs = []; foreach (oversight_rows($f) as $r) $ovs[$r['user_id']] = $r;
  $place = []; $seen = [];
  foreach (lm_seats() as $s) { if (isset($seen[$s['user_id']]) || !empty($s['hidden']) || in_array($s['status'], ['on_leave', 'suspended'], true)) continue; $seen[$s['user_id']] = true; $place[$s['user_id']] = $s['place']; }
  $kp = function_exists('lm_kpis') ? lm_kpis(array_keys($acc), 30) : [];
  $leaders = [];
  foreach ($acc as $uid => $a) {
    $o = $ovs[$uid] ?? null; $p = $place[$uid] ?? ['cc' => $a['country_code'], 'state' => '', 'lga' => '', 'comm' => ''];
    $leaders[] = ['id' => $uid, 'name' => $a['name'], 'title' => $a['designation'], 'network' => $a['network'], 'level' => $a['level'], 'cc' => $a['country_code'], 'country' => country_name($a['country_code']),
      'state' => $p['state'] ?: '', 'lga' => $p['lga'] ?? '', 'region' => $a['region'], 'signed_in' => $a['signed_in'], 'last_seen' => $a['last_seen_at'], 'access_note' => $a['note'],
      'report' => $o['report'] ?? 'pending', 'tasks_total' => $o['tasks_total'] ?? 0, 'tasks_done' => $o['tasks_done'] ?? 0, 'tasks_overdue' => $o['tasks_overdue'] ?? 0, 'task_rate' => $o['task_rate'] ?? null,
      'onboarding' => $o['onboarding'] ?? 0, 'score' => $o['score'] ?? 0, 'flags' => $o['flags'] ?? [], 'kpi' => (int) ($kp[$uid]['score'] ?? 0), 'kpis' => $kp[$uid] ?? []];
  }
  usort($leaders, fn($a, $b) => strcmp($a['country'], $b['country']) ?: strcmp($a['state'], $b['state']) ?: strcmp($a['name'], $b['name']));
  $nets = $net ? [$net] : ['WGMN', 'WNNN'];
  $sum = function (array $L) use ($nets) {
    $o = ['leaders' => count($L), 'signed' => 0, 'never' => 0, 'report_in' => 0, 'report_overdue' => 0, 'report_returned' => 0, 'report_pending' => 0, 'tasks_total' => 0, 'tasks_done' => 0, 'tasks_overdue' => 0,
      'leaders_with_overdue_tasks' => 0, 'score_sum' => 0, 'below_50' => 0, 'by_network' => array_fill_keys($nets, 0), 'by_level' => array_fill_keys(array_keys(HR_LEVELS), 0)];
    foreach ($L as $l) {
      $l['signed_in'] ? $o['signed']++ : $o['never']++;
      if (hr_in($l['report'])) $o['report_in']++; elseif ($l['report'] === 'overdue') $o['report_overdue']++; elseif ($l['report'] === 'returned') $o['report_returned']++; else $o['report_pending']++;
      $o['tasks_total'] += $l['tasks_total']; $o['tasks_done'] += $l['tasks_done']; $o['tasks_overdue'] += $l['tasks_overdue']; if ($l['tasks_overdue']) $o['leaders_with_overdue_tasks']++;
      $o['score_sum'] += $l['score']; if ($l['score'] < 50) $o['below_50']++;
      if (isset($o['by_network'][$l['network']])) $o['by_network'][$l['network']]++; if (isset($o['by_level'][$l['level']])) $o['by_level'][$l['level']]++;
    }
    $o['avg_score'] = $o['leaders'] ? (int) round($o['score_sum'] / $o['leaders']) : 0; unset($o['score_sum']);
    $o['signed_pct'] = hr_pct($o['signed'], $o['leaders']); $o['report_in_pct'] = hr_pct($o['report_in'], $o['leaders']);
    return $o;
  };
  $total = $sum($leaders);
  $byNet = []; foreach ($nets as $n) $byNet[$n] = $sum(array_values(array_filter($leaders, fn($l) => $l['network'] === $n)));
  // countries and regions
  $ws = world_structure(); $wc = []; foreach ($ws['countries'] as $c) $wc[$c['code']] = $c;
  $countries = []; $groups = []; foreach ($leaders as $l) $groups[$l['cc']][] = $l;
  foreach ($groups as $code => $L) {
    $c = $sum($L); $c['code'] = $code; $c['name'] = country_name($code); $c['members'] = $wc[$code]['members'] ?? 0; $c['chapters'] = $wc[$code]['chapters'] ?? 0;
    $c['country_seats_filled'] = $wc[$code]['filled'] ?? 0;
    $reg = []; foreach ($L as $l) $reg[$l['state'] !== '' ? $l['state'] : '(Country level)'][] = $l;
    $c['regions'] = []; foreach ($reg as $rn => $RL) $c['regions'][] = ['name' => $rn] + $sum($RL);
    usort($c['regions'], fn($a, $b) => ($a['name'] === '(Country level)' ? -1 : ($b['name'] === '(Country level)' ? 1 : strcmp($a['name'], $b['name']))));
    $c['seats'] = [];
    foreach ($nets as $n) { try { $st = st_country($code, $n); $lv = []; foreach (($st['levels'] ?? []) as $k => $v) $lv[$k] = ['places' => (int) $v['places'], 'seats' => (int) $v['seats'], 'filled' => (int) $v['filled'], 'vacant' => max(0, (int) $v['seats'] - (int) $v['filled']), 'official' => (bool) ($v['official'] ?? true)]; $c['seats'][$n] = $lv; } catch (Throwable $e) { $c['seats'][$n] = []; } }
    $countries[] = $c;
  }
  usort($countries, fn($a, $b) => $b['leaders'] <=> $a['leaders'] ?: strcmp($a['name'], $b['name']));
  // vacancies, all countries in the report, by network and level
  $vac = []; foreach ($nets as $n) foreach (array_keys(HR_LEVELS) as $k) { if ($k === 'chapter') continue; $vac[$n][$k] = ['places' => 0, 'seats' => 0, 'filled' => 0, 'vacant' => 0]; }
  foreach ($countries as $c) foreach ($c['seats'] as $n => $lv) foreach ($lv as $k => $v) if (isset($vac[$n][$k])) foreach (['places', 'seats', 'filled', 'vacant'] as $x) $vac[$n][$k][$x] += $v[$x];
  // self-check: the parts add up to the whole
  $checks = [];
  $checks[] = ['Leaders counted by country add up to the total', array_sum(array_column($countries, 'leaders')) === $total['leaders']];
  $checks[] = ['Leaders counted by network add up to the total', array_sum(array_map(fn($n) => $n['leaders'], $byNet)) === $total['leaders']];
  $checks[] = ['Signed in plus never signed in equals the total', $total['signed'] + $total['never'] === $total['leaders']];
  $checks[] = ['Report states add up to the total', $total['report_in'] + $total['report_overdue'] + $total['report_returned'] + $total['report_pending'] === $total['leaders']];
  $checks[] = ['Every leader in Dashboard access is in Leader compliance', count(array_diff_key($acc, $ovs)) === 0 && count($acc) === count($ovs)];
  [$from, , $due] = rp_period('monthly');
  return ['as_of' => now(), 'scope' => ['network' => $net ?: 'Both networks', 'country' => $cc ? country_name($cc) : 'Every country'], 'nets' => $nets,
    'month' => (new DateTimeImmutable($from))->format('F Y'), 'due' => (new DateTimeImmutable($due))->format('j F Y'),
    'world' => ['countries_we_are_in' => $ws['totals']['present'], 'countries_in_world' => $ws['totals']['countries'], 'country_seats' => $ws['totals']['seats'], 'country_seats_filled' => $ws['totals']['filled'], 'rule' => $ws['totals']['present_rule'],
      'members' => array_sum(array_map(fn($c) => $c['members'], $countries)), 'chapters' => array_sum(array_map(fn($c) => $c['chapters'], $countries))],
    'total' => $total, 'by_network' => $byNet, 'countries' => $countries, 'vacancies' => $vac, 'leaders' => $leaders, 'checks' => $checks];
}

/* ---- the write-ups ---- */
/** WDOS's own plain summary of one block of figures: always correct, used when the AI is off and beside the AI's analysis. */
function hr_plain(array $s, string $who): array {
  $o = [];
  $o[] = "$who has {$s['leaders']} serving volunteer leaders. {$s['signed']} ({$s['signed_pct']}) have signed in to their dashboard and {$s['never']} have never signed in.";
  $o[] = "For the current month, {$s['report_in']} monthly reports are in ({$s['report_in_pct']}), {$s['report_overdue']} are overdue, {$s['report_returned']} were returned for clarification and {$s['report_pending']} are not yet due or not started.";
  $o[] = "Over the last 90 days {$s['tasks_total']} tasks were given and {$s['tasks_done']} handed in; {$s['tasks_overdue']} are overdue, held by {$s['leaders_with_overdue_tasks']} leaders.";
  $o[] = "The average compliance score is {$s['avg_score']} out of 100, and {$s['below_50']} leaders are below 50.";
  return $o;
}
/** Every number written in $text must be one of $allowed; sentences that break this are removed. */
function hr_verify(string $text, array $allowed): string {
  $ok = []; foreach (preg_split('/(?<=[.!?])\s+/u', trim($text)) as $sent) {
    preg_match_all('/\d[\d,]*(?:\.\d+)?/', $sent, $m); $good = true;
    foreach ($m[0] as $num) { $v = str_replace(',', '', $num); if (!isset($allowed[$v])) { $good = false; break; } }
    if ($good && trim($sent) !== '') $ok[] = trim($sent);
  }
  return implode(' ', $ok);
}
function hr_numbers($x, array &$out): void { if (is_array($x)) { foreach ($x as $k => $v) { if (is_string($k)) hr_numbers($k, $out); hr_numbers($v, $out); } return; } if (is_int($x) || is_float($x)) { $out[(string) $x] = true; return; } if (is_string($x) && preg_match_all('/\d+(?:\.\d+)?/', $x, $m)) foreach ($m[0] as $n) $out[$n] = true; }
/** The AI's analysis, checked. Returns ['executive' => text, 'networks' => [net => text], 'countries' => [name => text], 'actions' => [..], 'ai' => bool, 'removed' => n]. */
function hr_ai(array $d): array {
  $facts = ['month' => $d['month'], 'report_due' => $d['due'], 'world' => $d['world'], 'total' => $d['total'], 'by_network' => $d['by_network'],
    'vacancies' => $d['vacancies'], 'countries' => array_map(fn($c) => ['country' => $c['name'], 'leaders' => $c['leaders'], 'by_network' => $c['by_network'], 'signed_in' => $c['signed'], 'signed_pct' => $c['signed_pct'],
      'never_signed_in' => $c['never'], 'reports_in' => $c['report_in'], 'reports_overdue' => $c['report_overdue'], 'tasks_overdue' => $c['tasks_overdue'], 'avg_score' => $c['avg_score'], 'below_50' => $c['below_50'],
      'members' => $c['members'], 'chapters' => $c['chapters'], 'country_seats_filled_of_4' => $c['country_seats_filled'],
      'vacant_state_or_region_seats' => array_sum(array_map(fn($lv) => $lv['state_region']['vacant'] ?? 0, $c['seats'])), 'vacant_lga_seats' => array_sum(array_map(fn($lv) => $lv['lga']['vacant'] ?? 0, $c['seats']))], $d['countries'])];
  $allowed = []; hr_numbers($facts, $allowed); foreach (range(0, 12) as $n) $allowed[(string) $n] = true; $allowed['100'] = true; $allowed[gmdate('Y')] = true;
  $plain = ['executive' => implode(' ', hr_plain($d['total'], $d['scope']['country'] === 'Every country' ? 'WODDI' : $d['scope']['country'])), 'networks' => [], 'countries' => [], 'actions' => [], 'ai' => false, 'removed' => 0];
  foreach ($d['by_network'] as $n => $s) $plain['networks'][$n] = implode(' ', hr_plain($s, $n));
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return $plain;
  $key = 'hr_ai_' . hash('sha256', json_encode($facts));
  try { if ($c = val('SELECT result FROM ai_cache WHERE cache_key=? AND expires_at>?', [hash('sha256', $key), now()])) { $j = json_decode((string) $c, true); if (is_array($j)) return $j; } } catch (Throwable $e) { /* write it */ }
  $sys = "You are the senior analyst of WODDI headquarters. WODDI is a women's organisation with two networks: WGMN (women 30 and over) and WNNN (young women 18 to 29), each with volunteer leaders at Country, State or Region, LGA or District, Community Cluster and Chapter level. "
    . "Write the analysis of a leadership report for the Founder and HQ, using ONLY the figures given. Never invent or estimate a number: every number you write must appear in the figures exactly as given (you may quote a percentage only if it is given). "
    . "Be specific: name the countries that lead and lag, explain what the figures mean for the work, and say what HQ should do next. Plain, professional English; no markdown; no em dashes. "
    . 'Reply with ONE JSON object only: {"executive": "two short paragraphs", "networks": {"WGMN": "one paragraph", "WNNN": "one paragraph"}, "countries": {"<country name>": "two or three sentences"}, "actions": ["five to eight concrete actions for HQ"]}. '
    . 'Include every country in the figures in "countries", and only the networks present in by_network.';
  try { $r = Ai::chat('hq_report', $sys, json_encode($facts, JSON_UNESCAPED_UNICODE), ['class' => 'aggregate', 'max_tokens' => 3500]); } catch (Throwable $e) { return $plain; }
  $j = !empty($r['ok']) && preg_match('/\{.*\}/s', (string) $r['text'], $m) ? json_decode($m[0], true) : null;
  if (!is_array($j)) return $plain;
  $removed = 0; $chk = function ($t) use ($allowed, &$removed) { $t = str_replace(['—', '–'], [',', '-'], trim((string) $t)); $v = hr_verify($t, $allowed); $removed += max(0, count(preg_split('/(?<=[.!?])\s+/u', $t)) - count(preg_split('/(?<=[.!?])\s+/u', $v ?: ''))); return $v; };
  $out = ['executive' => $chk($j['executive'] ?? '') ?: $plain['executive'], 'networks' => [], 'countries' => [], 'actions' => [], 'ai' => true];
  foreach ($d['by_network'] as $n => $s) $out['networks'][$n] = $chk($j['networks'][$n] ?? '') ?: $plain['networks'][$n];
  foreach ($d['countries'] as $c) { $t = $chk($j['countries'][$c['name']] ?? ''); if ($t !== '') $out['countries'][$c['name']] = $t; }
  foreach ((array) ($j['actions'] ?? []) as $a) { $t = $chk($a); if ($t !== '') $out['actions'][] = $t; }
  $out['removed'] = $removed;
  try { q('REPLACE INTO ai_cache (cache_key,feature,lane,model,result,created_at,expires_at) VALUES (?,?,?,?,?,?,?)', [hash('sha256', $key), 'hq_report', (string) ($r['lane'] ?? ''), (string) ($r['model'] ?? ''), json_encode($out), now(), gmdate('Y-m-d H:i:s', time() + 6 * 3600)]); } catch (Throwable $e) { /* not kept */ }
  return $out;
}

/* ---- the PDF ---- */
function hr_pdf(array $d, array $ai): WPdf {
  $scope = $d['scope']['network'] . ' · ' . $d['scope']['country']; $T = $d['total'];
  $p = new WPdf('Leadership Intelligence Report', $scope . ' · ' . gmdate('j M Y', strtotime($d['as_of'])));
  $p->h1('WODDI Leadership Intelligence Report');
  $p->para($scope . '. Figures as at ' . gmdate('j F Y, H:i', strtotime($d['as_of'])) . ' UTC. Monthly report period: ' . $d['month'] . ', due ' . $d['due'] . '.', 9.5, false, WPdf::MUTED);
  $p->tiles([['Countries we are in', $d['world']['countries_we_are_in'], 'of ' . $d['world']['countries_in_world']], ['Volunteer leaders', $T['leaders'], implode(' · ', array_map(fn($n, $v) => "$n $v", array_keys($T['by_network']), $T['by_network']))],
    ['Signed in to dashboard', $T['signed'], $T['signed_pct'] . ' of leaders'], ['Never signed in', $T['never']], ['Monthly reports in', $T['report_in'], $T['report_in_pct'] . ' · ' . $T['report_overdue'] . ' overdue'],
    ['Overdue tasks', $T['tasks_overdue'], $T['leaders_with_overdue_tasks'] . ' leaders'], ['Average compliance', $T['avg_score'] . '/100', $T['below_50'] . ' below 50'], ['Members · chapters', $d['world']['members'] . ' · ' . $d['world']['chapters']]]);
  $p->h2('Executive summary');
  $p->para($ai['executive']);
  if ($ai['actions']) { $p->h3('What HQ should do next'); $p->bullets($ai['actions']); }
  $p->note(($ai['ai'] ? 'The analysis was drafted by AI from the figures in this report and checked by WDOS: every number in it was matched against the figures' . (!empty($ai['removed']) ? ' (' . $ai['removed'] . ' sentence(s) that did not match were removed)' : '') . '. ' : 'The AI service did not answer, so this summary is WDOS\'s own, written from the figures. ')
    . 'All figures come from the same records as the WDOS screens: Dashboard access, Leader compliance, the Seat tracker and the Global structure.');
  $p->h3('Figures in brief'); $p->bullets(hr_plain($T, 'WODDI'));
  // networks
  foreach ($d['by_network'] as $n => $s) {
    $p->page(); $p->h1($n === 'WGMN' ? 'WGMN, WODDI Good Mother Network' : 'WNNN, WODDI Nurture Next-Gen Network');
    $p->tiles([['Volunteer leaders', $s['leaders']], ['Signed in', $s['signed'], $s['signed_pct']], ['Reports in', $s['report_in'], $s['report_overdue'] . ' overdue'], ['Average compliance', $s['avg_score'] . '/100', $s['below_50'] . ' below 50']]);
    $p->para($ai['networks'][$n] ?? '');
    $p->bullets(hr_plain($s, $n));
    $p->table([['Level', 0.4], ['Serving leaders', 0.2, 'R'], ['Seats', 0.13, 'R'], ['Filled', 0.13, 'R'], ['Vacant', 0.14, 'R']],
      array_map(fn($k, $lab) => [$lab, $s['by_level'][$k] ?? 0, $d['vacancies'][$n][$k]['seats'] ?? '', $d['vacancies'][$n][$k]['filled'] ?? '', $d['vacancies'][$n][$k]['vacant'] ?? ''], array_keys(HR_LEVELS), HR_LEVELS));
    $p->note('Seats: two per place (the leader and her deputy or assistant), counted over the official places of each country the network is present in. A Community Cluster count can be large where WDOS holds the official ward list.');
    $cs = array_values(array_filter($d['countries'], fn($c) => ($c['by_network'][$n] ?? 0) > 0));
    $p->bars('Leaders by country: signed in and never signed in', array_map(function ($c) use ($d, $n) { $L = array_filter($d['leaders'], fn($l) => $l['cc'] === $c['code'] && $l['network'] === $n); $sg = count(array_filter($L, fn($l) => $l['signed_in'])); return [$c['name'], [$sg, count($L) - $sg]]; }, $cs), [['Signed in', WPdf::GREEN], ['Never signed in', WPdf::MAGENTA]]);
    $p->bars('This month\'s report by country: in and overdue', array_map(function ($c) use ($d, $n) { $L = array_filter($d['leaders'], fn($l) => $l['cc'] === $c['code'] && $l['network'] === $n); return [$c['name'], [count(array_filter($L, fn($l) => hr_in($l['report']))), count(array_filter($L, fn($l) => $l['report'] === 'overdue'))]]; }, $cs), [['In', WPdf::GREEN], ['Overdue', WPdf::MAGENTA]], false);
  }
  // countries
  $p->page(); $p->h1('Every country at a glance');
  $rows = array_map(fn($c) => [$c['name'], $c['by_network']['WGMN'] ?? '', $c['by_network']['WNNN'] ?? '', $c['leaders'], $c['signed_pct'], $c['report_in'], $c['report_overdue'], $c['tasks_overdue'], $c['avg_score'], $c['members'], $c['chapters']], $d['countries']);
  $rows[] = ['Total', $T['by_network']['WGMN'] ?? '', $T['by_network']['WNNN'] ?? '', $T['leaders'], $T['signed_pct'], $T['report_in'], $T['report_overdue'], $T['tasks_overdue'], $T['avg_score'], $d['world']['members'], $d['world']['chapters']];
  $p->table([['Country', 0.19], ['WGMN', 0.075, 'R'], ['WNNN', 0.075, 'R'], ['Leaders', 0.08, 'R'], ['Signed in', 0.08, 'R'], ['Reports in', 0.08, 'R'], ['Reports overdue', 0.085, 'R'], ['Overdue tasks', 0.08, 'R'], ['Avg score', 0.07, 'R'], ['Members', 0.085, 'R'], ['Chapters', 0.085, 'R']], $rows, true, 7.2, ['total_last' => true]);
  foreach ($d['countries'] as $c) {
    $p->h2($c['name'] . ' (' . $c['leaders'] . ' leaders)');
    if (!empty($ai['countries'][$c['name']])) $p->para($ai['countries'][$c['name']]);
    $p->para(implode(' ', hr_plain($c, $c['name'])), 9, true, WPdf::MUTED);
    $p->table([['Region', 0.3], ['WGMN', 0.09, 'R'], ['WNNN', 0.09, 'R'], ['Signed in', 0.12, 'R'], ['Reports in', 0.11, 'R'], ['Overdue', 0.1, 'R'], ['Overdue tasks', 0.1, 'R'], ['Avg score', 0.09, 'R']],
      array_map(fn($r) => [$r['name'], $r['by_network']['WGMN'] ?? '', $r['by_network']['WNNN'] ?? '', $r['signed'] . ' of ' . $r['leaders'], $r['report_in'], $r['report_overdue'], $r['tasks_overdue'], $r['avg_score']], $c['regions']), false, 7.5);
    $vr = []; foreach ($c['seats'] as $n => $lv) foreach (['country', 'state_region', 'lga', 'community_cluster'] as $k) if (isset($lv[$k]) && $lv[$k]['seats']) $vr[] = [$n, HR_LEVELS[$k], $lv[$k]['places'], $lv[$k]['seats'], $lv[$k]['filled'], $lv[$k]['vacant']];
    if ($vr) $p->table([['Network', 0.14], ['Level', 0.3], ['Places', 0.14, 'R'], ['Seats', 0.14, 'R'], ['Filled', 0.14, 'R'], ['Vacant', 0.14, 'R']], $vr, false, 7.5);
  }
  // reports, tasks, compliance, leaderboard
  $p->page(); $p->h1('Monthly reports, ' . $d['month']);
  $p->para('Due ' . $d['due'] . '. ' . $T['report_in'] . ' of ' . $T['leaders'] . ' leaders have their report in; ' . $T['report_overdue'] . ' are overdue and ' . $T['report_returned'] . ' were returned for clarification.');
  $od = array_values(array_filter($d['leaders'], fn($l) => in_array($l['report'], ['overdue', 'returned'], true)));
  if ($od) { $p->h3('Leaders whose report is overdue or returned (' . count($od) . ')'); $p->table([['Name', 0.23], ['Position', 0.24], ['Place', 0.3], ['Network', 0.1], ['Report', 0.13]], array_map(fn($l) => [$l['name'], $l['title'], $l['region'], $l['network'], HR_REPORT[$l['report']] ?? $l['report']], $od), true, 7.5); }
  $p->h1('Tasks');
  $p->para('In the last 90 days ' . $T['tasks_total'] . ' tasks were given to these leaders and ' . $T['tasks_done'] . ' were handed in. ' . $T['tasks_overdue'] . ' tasks are overdue, held by ' . $T['leaders_with_overdue_tasks'] . ' leaders.');
  $ot = array_values(array_filter($d['leaders'], fn($l) => $l['tasks_overdue'] > 0)); usort($ot, fn($a, $b) => $b['tasks_overdue'] <=> $a['tasks_overdue']);
  if ($ot) $p->table([['Name', 0.25], ['Position', 0.26], ['Place', 0.31], ['Overdue', 0.09, 'R'], ['Handed in', 0.09, 'R']], array_map(fn($l) => [$l['name'], $l['title'], $l['region'], $l['tasks_overdue'], $l['task_rate'] === null ? '' : $l['task_rate'] . '%'], $ot), true, 7.5);
  $p->page(); $p->h1('Compliance');
  $p->para('The compliance score is the one on Leader compliance: out of 100, the monthly report 35 (pending before the deadline 20), tasks handed in 30, onboarding 20, signed in within 14 days 15, minus 5 for each overdue task (at most 15).');
  $bands = ['80 to 100' => 0, '50 to 79' => 0, '25 to 49' => 0, '0 to 24' => 0]; foreach ($d['leaders'] as $l) $bands[$l['score'] >= 80 ? '80 to 100' : ($l['score'] >= 50 ? '50 to 79' : ($l['score'] >= 25 ? '25 to 49' : '0 to 24'))]++;
  $p->bars('Leaders by compliance score', array_map(fn($k, $v) => [$k, [$v]], array_keys($bands), $bands), [['Leaders', WPdf::MAGENTA]]);
  $low = $d['leaders']; usort($low, fn($a, $b) => $a['score'] <=> $b['score'] ?: strcmp($a['name'], $b['name']));
  $p->h3('The 25 lowest scores'); $p->table([['Name', 0.22], ['Position', 0.24], ['Place', 0.26], ['Score', 0.07, 'R'], ['Needs attention', 0.21]], array_map(fn($l) => [$l['name'], $l['title'], $l['region'], $l['score'], implode('; ', $l['flags'])], array_slice($low, 0, 25)), true, 7.2);
  $p->h1('Leaderboard, last 30 days');
  $lb = $d['leaders']; usort($lb, fn($a, $b) => $b['kpi'] <=> $a['kpi'] ?: strcmp($a['name'], $b['name']));
  $p->table([['Name', 0.25], ['Position', 0.27], ['Place', 0.28], ['Network', 0.1], ['Score', 0.1, 'R']], array_map(fn($l) => [$l['name'], $l['title'], $l['region'], $l['network'], $l['kpi']], array_slice($lb, 0, 25)), true, 7.5);
  // every leader
  $p->page(); $p->h1('Every serving leader');
  $byC = []; foreach ($d['leaders'] as $l) $byC[$l['country']][] = $l;
  foreach ($byC as $cn => $L) { $p->h2($cn . ' (' . count($L) . ')'); $p->table([['Name', 0.19], ['Position', 0.19], ['Place', 0.21], ['Network', 0.085], ['Signed in', 0.1], ['Report', 0.12], ['Score', 0.065, 'R']], array_map(fn($l) => [$l['name'], $l['title'], $l['region'], $l['network'], $l['signed_in'] ? gmdate('j M Y', strtotime($l['last_seen'])) : 'Never', HR_REPORT[$l['report']] ?? $l['report'], $l['score']], $L), true, 7.2); }
  $p->h2('How these figures were checked');
  $p->bullets(array_map(fn($c) => ($c[1] ? 'Passed: ' : 'DID NOT MATCH: ') . $c[0], $d['checks']));
  $p->para('Countries we are in: ' . $d['world']['rule']);
  return $p;
}

/* ---- the Excel workbook ---- */
function hr_xlsx(array $d, array $ai): WXlsx {
  $x = new WXlsx(); $T = $d['total'];
  $sum = [['h' => 'Scope'], ['Networks', $d['scope']['network']], ['Countries', $d['scope']['country']], ['Figures as at (UTC)', $d['as_of']], ['Monthly report period', $d['month'] . ', due ' . $d['due']],
    ['h' => 'Key figures'], ['Countries we are in', $d['world']['countries_we_are_in']], ['Countries in the world', $d['world']['countries_in_world']], ['Volunteer leaders', $T['leaders']]];
  foreach ($T['by_network'] as $n => $v) $sum[] = ["  $n leaders", $v];
  foreach ([['Signed in to dashboard', $T['signed']], ['Signed in (%)', $T['signed_pct']], ['Never signed in', $T['never']], ['Monthly reports in', $T['report_in']], ['Monthly reports overdue', $T['report_overdue']], ['Reports returned for clarification', $T['report_returned']],
    ['Reports not yet due or not started', $T['report_pending']], ['Tasks given (90 days)', $T['tasks_total']], ['Tasks handed in', $T['tasks_done']], ['Tasks overdue', $T['tasks_overdue']], ['Leaders with overdue tasks', $T['leaders_with_overdue_tasks']],
    ['Average compliance score', $T['avg_score']], ['Leaders below 50', $T['below_50']], ['Members', $d['world']['members']], ['Chapters', $d['world']['chapters']]] as $kv) $sum[] = $kv;
  $sum[] = ['h' => 'Executive summary' . ($ai['ai'] ? ' (AI, every number checked against the figures)' : '')]; $sum[] = $ai['executive'];
  foreach ($ai['networks'] as $n => $t) { $sum[] = ['h' => $n]; $sum[] = $t; }
  if ($ai['actions']) { $sum[] = ['h' => 'What HQ should do next']; foreach ($ai['actions'] as $a) $sum[] = '• ' . $a; }
  $sum[] = ['h' => 'Checks']; foreach ($d['checks'] as $c) $sum[] = [$c[1] ? 'Passed' : 'DID NOT MATCH', $c[0]];
  $x->text('Summary', 'WODDI Leadership Intelligence Report: ' . $d['scope']['network'] . ', ' . $d['scope']['country'], $sum);
  // networks by level
  $nr = []; foreach ($d['by_network'] as $n => $s) foreach (HR_LEVELS as $k => $lab) $nr[] = [$n, $lab, $s['by_level'][$k] ?? 0, $d['vacancies'][$n][$k]['places'] ?? '', $d['vacancies'][$n][$k]['seats'] ?? '', $d['vacancies'][$n][$k]['filled'] ?? '', $d['vacancies'][$n][$k]['vacant'] ?? ''];
  $x->sheet('Networks and levels', [['Network', 12], ['Level', 22], ['Serving leaders', 16], ['Places', 12], ['Seats', 12], ['Filled', 12], ['Vacant', 12]], $nr);
  // countries + chart
  $cr = array_map(fn($c) => [$c['name'], $c['by_network']['WGMN'] ?? 0, $c['by_network']['WNNN'] ?? 0, $c['leaders'], $c['signed'], $c['never'], $c['report_in'], $c['report_overdue'], $c['report_returned'], $c['tasks_overdue'], $c['avg_score'], $c['below_50'], $c['members'], $c['chapters'], $c['country_seats_filled'], $ai['countries'][$c['name']] ?? ''], $d['countries']);
  $nC = count($cr);
  $cr[] = ['Total', $T['by_network']['WGMN'] ?? 0, $T['by_network']['WNNN'] ?? 0, $T['leaders'], $T['signed'], $T['never'], $T['report_in'], $T['report_overdue'], $T['report_returned'], $T['tasks_overdue'], $T['avg_score'], $T['below_50'], $d['world']['members'], $d['world']['chapters'], '', ''];
  $x->sheet('Countries', [['Country', 26], ['WGMN', 9], ['WNNN', 9], ['Leaders', 9], ['Signed in', 10], ['Never signed in', 11], ['Reports in', 10], ['Reports overdue', 11], ['Returned', 10], ['Overdue tasks', 11], ['Avg score', 10], ['Below 50', 10], ['Members', 10], ['Chapters', 10], ['Country seats filled (of 4)', 14], ['AI note', 70]], $cr,
    $nC ? [['Leaders by country and network', 2, $nC + 1, 0, [1, 2], true, 17, 1, 10, max(18, $nC + 6)], ['Signed in and never signed in', 2, $nC + 1, 0, [4, 5], true, 17, max(20, $nC + 8), 10, max(18, $nC + 6)]] : [], ['total_last' => true]);
  $rr = []; foreach ($d['countries'] as $c) foreach ($c['regions'] as $r) $rr[] = [$c['name'], $r['name'], $r['by_network']['WGMN'] ?? 0, $r['by_network']['WNNN'] ?? 0, $r['leaders'], $r['signed'], $r['never'], $r['report_in'], $r['report_overdue'], $r['tasks_overdue'], $r['avg_score']];
  $x->sheet('Regions', [['Country', 24], ['Region', 26], ['WGMN', 9], ['WNNN', 9], ['Leaders', 9], ['Signed in', 10], ['Never signed in', 11], ['Reports in', 10], ['Reports overdue', 11], ['Overdue tasks', 11], ['Avg score', 10]], $rr);
  $vr = []; foreach ($d['countries'] as $c) foreach ($c['seats'] as $n => $lv) foreach (['country', 'state_region', 'lga', 'community_cluster'] as $k) if (isset($lv[$k])) $vr[] = [$c['name'], $n, HR_LEVELS[$k], $lv[$k]['places'], $lv[$k]['seats'], $lv[$k]['filled'], $lv[$k]['vacant'], $lv[$k]['official'] ? 'Official list' : 'No official list held'];
  $x->sheet('Vacancies', [['Country', 24], ['Network', 10], ['Level', 20], ['Places', 10], ['Seats', 10], ['Filled', 10], ['Vacant', 10], ['Places counted from', 22]], $vr);
  $L = fn(array $l) => [$l['name'], $l['title'], $l['network'], HR_LEVELS[$l['level']] ?? $l['level'], $l['country'], $l['state'], $l['region']];
  $x->sheet('Every leader', [['Name', 28], ['Position', 30], ['Network', 9], ['Level', 16], ['Country', 18], ['State or Region', 20], ['Place', 36], ['Signed in', 10], ['Last sign-in (UTC)', 18], ['Monthly report', 18], ['Tasks given', 10], ['Handed in', 10], ['Overdue', 9], ['Onboarding %', 12], ['Compliance score', 12], ['Leaderboard score (30 days)', 14], ['Needs attention', 50]],
    array_map(fn($l) => array_merge($L($l), [$l['signed_in'] ? 'Yes' : 'No', (string) ($l['last_seen'] ?? ''), HR_REPORT[$l['report']] ?? $l['report'], $l['tasks_total'], $l['tasks_done'], $l['tasks_overdue'], $l['onboarding'], $l['score'], $l['kpi'], implode('; ', $l['flags'])]), $d['leaders']));
  $x->sheet('Never signed in', [['Name', 28], ['Position', 30], ['Network', 9], ['Level', 16], ['Country', 18], ['State or Region', 20], ['Place', 36], ['Why', 34]], array_map(fn($l) => array_merge($L($l), [$l['access_note']]), array_values(array_filter($d['leaders'], fn($l) => !$l['signed_in']))));
  $x->sheet('Reports', [['Name', 28], ['Position', 30], ['Network', 9], ['Level', 16], ['Country', 18], ['State or Region', 20], ['Place', 36], ['Monthly report (' . $d['month'] . ')', 22]], array_map(fn($l) => array_merge($L($l), [HR_REPORT[$l['report']] ?? $l['report']]), $d['leaders']));
  $ot = array_values(array_filter($d['leaders'], fn($l) => $l['tasks_total'] > 0)); usort($ot, fn($a, $b) => $b['tasks_overdue'] <=> $a['tasks_overdue']);
  $x->sheet('Tasks', [['Name', 28], ['Position', 30], ['Network', 9], ['Level', 16], ['Country', 18], ['State or Region', 20], ['Place', 36], ['Tasks given (90 days)', 14], ['Handed in', 10], ['Overdue', 10], ['Handed in %', 11]], array_map(fn($l) => array_merge($L($l), [$l['tasks_total'], $l['tasks_done'], $l['tasks_overdue'], $l['task_rate'] ?? '']), $ot));
  $cp = $d['leaders']; usort($cp, fn($a, $b) => $a['score'] <=> $b['score'] ?: strcmp($a['name'], $b['name']));
  $x->sheet('Compliance', [['Name', 28], ['Position', 30], ['Network', 9], ['Level', 16], ['Country', 18], ['State or Region', 20], ['Place', 36], ['Score', 9], ['Report', 18], ['Overdue tasks', 11], ['Onboarding %', 12], ['Needs attention', 50]], array_map(fn($l) => array_merge($L($l), [$l['score'], HR_REPORT[$l['report']] ?? $l['report'], $l['tasks_overdue'], $l['onboarding'], implode('; ', $l['flags'])]), $cp));
  $lb = $d['leaders']; usort($lb, fn($a, $b) => $b['kpi'] <=> $a['kpi'] ?: strcmp($a['name'], $b['name']));
  $x->sheet('Leaderboard', [['Rank', 7], ['Name', 28], ['Position', 30], ['Network', 9], ['Country', 18], ['Place', 36], ['Score (30 days)', 13], ['Active days', 11], ['Leaders brought', 13], ['Members brought', 13], ['Meetings attended', 14], ['Reports on time', 13], ['Tasks on time', 12]],
    array_map(fn($l, $i) => [$i + 1, $l['name'], $l['title'], $l['network'], $l['country'], $l['region'], $l['kpi'], $l['kpis']['active_days'] ?? '', $l['kpis']['leaders_brought'] ?? '', $l['kpis']['members_brought'] ?? '', $l['kpis']['meetings_attended'] ?? '', $l['kpis']['reports_on_time'] ?? '', $l['kpis']['tasks_on_time'] ?? ''], $lb, array_keys($lb)));
  $x->text('Definitions', 'How each figure is counted', [['Volunteer leaders', 'Every serving leader in a seat that has not ended, not on leave, not suspended and not hidden from dashboards. The same list as Dashboard access and Leader compliance.'],
    ['Signed in', 'Has signed in to her WDOS dashboard at least once (Dashboard access).'], ['Monthly report', 'This month\'s leadership report: in (submitted, under review or reviewed), overdue, returned for clarification, or not yet due.'],
    ['Tasks', 'Tasks given in the last 90 days, handed in (completed or submitted) and overdue (open past the due date).'], ['Compliance score', 'Out of 100: report 35 (pending before the deadline 20), tasks handed in 30, onboarding 20, signed in within 14 days 15, minus 5 per overdue task (at most 15).'],
    ['Leaderboard score', 'The Leaderboard score over the last 30 days.'], ['Seats and vacancies', 'Two seats per place (the leader and her deputy or assistant) over the official places of each country (Seat tracker). Vacant = seats minus filled.'],
    ['Countries we are in', $d['world']['rule']], ['AI', $ai['ai'] ? 'The write-ups were drafted by AI from these figures only; every number in them was checked against the figures and any sentence that did not match was removed.' : 'The AI service did not answer; the write-ups are WDOS\'s own.']]);
  return $x;
}
