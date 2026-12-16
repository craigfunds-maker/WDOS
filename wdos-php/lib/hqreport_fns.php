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
function hr_pct(int $a, int $b): string { if (!$b) return '0%'; $p = (int) round(100 * $a / $b); if ($p === 0 && $a > 0) return 'under 1%'; if ($p === 100 && $a < $b) return 'over 99%'; return $p . '%'; }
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
    foreach ($nets as $n) {      // v109.106: only where the network has a serving leader, the same rule as the network's own figures
      if (($c['by_network'][$n] ?? 0) === 0) continue;
      try { $st = st_country($code, $n); $off = []; foreach (($st['off_list'] ?? []) as $o) $off[$o['level']] = ($off[$o['level']] ?? 0) + 1;
        $lv = []; foreach (($st['levels'] ?? []) as $k => $v) $lv[$k] = ['places' => (int) $v['places'], 'seats' => (int) $v['seats'], 'filled' => (int) $v['filled'], 'vacant' => max(0, (int) $v['seats'] - (int) $v['filled']),
          'beyond' => (int) ($v['extra'] ?? 0) + (int) ($v['other'] ?? 0) + ($off[$k] ?? 0), 'official' => (bool) ($v['official'] ?? true)];
        $c['seats'][$n] = $lv; } catch (Throwable $e) { $c['seats'][$n] = []; }
    }
    $countries[] = $c;
  }
  usort($countries, fn($a, $b) => $b['leaders'] <=> $a['leaders'] ?: strcmp($a['name'], $b['name']));
  // vacancies, all countries in the report, by network and level
  $vac = []; foreach ($nets as $n) foreach (array_keys(HR_LEVELS) as $k) { if ($k === 'chapter') continue; $vac[$n][$k] = ['places' => 0, 'seats' => 0, 'filled' => 0, 'vacant' => 0, 'beyond' => 0]; }
  foreach ($countries as $c) foreach ($c['seats'] as $n => $lv) foreach ($lv as $k => $v) if (isset($vac[$n][$k])) foreach (['places', 'seats', 'filled', 'vacant', 'beyond'] as $x) $vac[$n][$k][$x] += $v[$x];
  // self-check: the parts add up to the whole
  $checks = [];
  $checks[] = ['Leaders counted by country add up to the total', array_sum(array_column($countries, 'leaders')) === $total['leaders']];
  $checks[] = ['Leaders counted by network add up to the total', array_sum(array_map(fn($n) => $n['leaders'], $byNet)) === $total['leaders']];
  $checks[] = ['Signed in plus never signed in equals the total', $total['signed'] + $total['never'] === $total['leaders']];
  $checks[] = ['Report states add up to the total', $total['report_in'] + $total['report_overdue'] + $total['report_returned'] + $total['report_pending'] === $total['leaders']];
  $mis = []; foreach ($vac as $n => $lv) foreach ($lv as $k => $v) { $sv = $byNet[$n]['by_level'][$k] ?? 0; if ($sv !== $v['filled'] + $v['beyond']) $mis[] = "$n " . HR_LEVELS[$k] . ": $sv serving, seat tracker " . ($v['filled'] + $v['beyond']); }
  $checks[] = ['Serving leaders at each level equal the Seat tracker (filled seats plus holders beyond the seats)' . ($mis ? ' [' . implode('; ', $mis) . ']' : ''), !$mis];
  $checks[] = ['Every leader in Dashboard access is in Leader compliance', count(array_diff_key($acc, $ovs)) === 0 && count($acc) === count($ovs)];
  $np = network_presence();      // v109.112: each network's countries, kept apart; checked against the total and against the leaders in this report
  foreach ($nets as $n) $byNet[$n]['countries'] = count(array_filter($countries, fn($c) => ($c['by_network'][$n] ?? 0) > 0));
  $checks[] = ['Countries: both networks + WGMN only + WNNN only + Envoys only equal the countries we are in', $np['both'] + $np['WGMN_only'] + $np['WNNN_only'] + $np['envoys_only'] === $ws['totals']['present']];
  if (!$cc) foreach ($nets as $n) $checks[] = ["$n countries equal the countries where a $n leader in this report serves", $byNet[$n]['countries'] === $np[$n]];
  [$from, , $due] = rp_period('monthly');
  $GLOBALS['hr_month'] = (new DateTimeImmutable($from))->format('F Y');
  return ['as_of' => now(), 'scope' => ['network' => $net ?: 'Both networks', 'country' => $cc ? country_name($cc) : 'Every country'], 'nets' => $nets,
    'month' => (new DateTimeImmutable($from))->format('F Y'), 'due' => (new DateTimeImmutable($due))->format('j F Y'),
    'world' => ['countries_we_are_in' => $ws['totals']['present'], 'countries_wgmn' => $np['WGMN'], 'countries_wnnn' => $np['WNNN'], 'countries_with_both_networks' => $np['both'],
      'countries_wgmn_only' => $np['WGMN_only'], 'countries_wnnn_only' => $np['WNNN_only'], 'countries_envoys_only' => $np['envoys_only'], 'country_groups' => $np['names'], 'network_rule' => $np['rule'], 'countries_in_world' => $ws['totals']['countries'], 'country_seats' => $ws['totals']['seats'], 'country_seats_filled' => $ws['totals']['filled'], 'rule' => $ws['totals']['present_rule'],
      'members' => array_sum(array_map(fn($c) => $c['members'], $countries)), 'chapters' => array_sum(array_map(fn($c) => $c['chapters'], $countries))],
    'total' => $total, 'by_network' => $byNet, 'countries' => $countries, 'vacancies' => $vac, 'leaders' => $leaders, 'checks' => $checks];
}

/* ---- the write-ups ---- */
/** WDOS's own plain summary of one block of figures: always correct, used when the AI is off and beside the AI's analysis. */
function hr_n(int $n, string $one, string $many): string { return $n . ' ' . ($n === 1 ? $one : $many); }
function hr_plain(array $s, string $who): array {
  $m = $GLOBALS['hr_month'] ?? 'this month\'s';
  return [
    "$who has " . hr_n($s['leaders'], 'serving volunteer leader', 'serving volunteer leaders') . ". {$s['signed']} ({$s['signed_pct']}) " . ($s['signed'] === 1 ? 'has' : 'have') . " signed in to the dashboard and {$s['never']} " . ($s['never'] === 1 ? 'has' : 'have') . ' never signed in.',
    "For the $m monthly report, " . hr_n($s['report_in'], 'report is', 'reports are') . " in ({$s['report_in_pct']}), {$s['report_overdue']} overdue, {$s['report_returned']} returned for clarification and {$s['report_pending']} not yet due or not started.",
    $s['tasks_total'] === 0 ? 'No task was given to these leaders in the last 90 days.' : 'Over the last 90 days ' . hr_n($s['tasks_total'], 'task was', 'tasks were') . " given and {$s['tasks_done']} handed in; " . ($s['tasks_overdue'] ? hr_n($s['tasks_overdue'], 'task is', 'tasks are') . ' overdue, held by ' . hr_n($s['leaders_with_overdue_tasks'], 'leader', 'leaders') . '.' : 'none is overdue.'),
    "The average compliance score is {$s['avg_score']} out of 100, and " . hr_n($s['below_50'], 'leader is', 'leaders are') . ' below 50.'];
}
/* v109.106: the analysis is written in small parts (summary, each network, countries seven at a time) so no single AI call runs past
 * its time limit, and each part is kept for six hours. A download uses the parts already written and tries the rest within a time
 * budget; anything still missing is written straight after the download (and every morning by the server timer), so the next
 * download has it. A part the AI has not written is WDOS's own plain text, never a gap. */
const HR_SYS = "You are the senior analyst of WODDI headquarters. WODDI is a women's organisation with two networks: WGMN (women 30 and over) and WNNN (young women 18 to 29), each with volunteer leaders at Country, State or Region, LGA or District, Community Cluster and Chapter level. "
  . "You write part of a leadership report for the Founder and HQ, using ONLY the figures given. Never invent or estimate a number: every number you write must appear in the figures exactly as given (quote a percentage only if it is given). "
  . "Be specific: name the countries that lead and lag, explain what the figures mean for the work, and say what HQ should do next. Plain, professional English; no markdown; no em dashes. Never write a field name such as state_region or report_in_pct: write State or Region, LGA or District, Community Cluster, reports in. Reply with ONE JSON object only.";
function hr_cfacts(array $c): array {
  return ['country' => $c['name'], 'leaders' => $c['leaders'], 'by_network' => $c['by_network'], 'signed_in' => $c['signed'], 'signed_pct' => $c['signed_pct'], 'never_signed_in' => $c['never'],
    'reports_in' => $c['report_in'], 'reports_overdue' => $c['report_overdue'], 'tasks_overdue' => $c['tasks_overdue'], 'avg_score' => $c['avg_score'], 'below_50' => $c['below_50'], 'members' => $c['members'], 'chapters' => $c['chapters'],
    'country_seats_filled_of_4' => $c['country_seats_filled'], 'vacant_state_or_region_seats' => array_sum(array_map(fn($lv) => $lv['state_region']['vacant'] ?? 0, $c['seats'])), 'vacant_lga_seats' => array_sum(array_map(fn($lv) => $lv['lga']['vacant'] ?? 0, $c['seats']))];
}
/** The parts of the analysis: [key => [facts, instruction, max_tokens]]. */
function hr_parts(array $d): array {
  $cf = array_map('hr_cfacts', $d['countries']);
  $brief = array_map(fn($c) => ['country' => $c['country'], 'leaders' => $c['leaders'], 'signed_pct' => $c['signed_pct'], 'never_signed_in' => $c['never_signed_in'], 'avg_score' => $c['avg_score']], $cf);
  $parts = ['exec' => [['month' => $d['month'], 'report_due' => $d['due'], 'world' => $d['world'], 'total' => $d['total'], 'by_network' => $d['by_network'], 'countries' => $brief],
    'Write {"executive": "two short paragraphs for the Founder", "actions": ["five to seven concrete actions for HQ, one sentence each"]}. When you give the number of countries, give each network apart (WGMN countries, WNNN countries) and say that countries with both networks are counted once in the WODDI total.', 1400]];
  foreach ($d['by_network'] as $n => $s) $parts['net_' . $n] = [['network' => $n, 'month' => $d['month'], 'countries_this_network_is_in' => $s['countries'] ?? null, 'figures' => $s, 'seats_by_level' => array_combine(array_map(fn($k) => HR_LEVELS[$k], array_keys($d['vacancies'][$n] ?? [])), array_values($d['vacancies'][$n] ?? [])),
    'countries' => array_values(array_filter(array_map(fn($c) => ['country' => $c['country'], 'leaders_in_this_network' => $c['by_network'][$n] ?? 0], $cf), fn($c) => $c['leaders_in_this_network'] > 0))],
    'Write {"text": "one paragraph on this network: where it is strong, where it is weak, and what to do"}.', 500];
  foreach (array_chunk($cf, 7) as $i => $chunk) $parts['countries_' . $i] = [['countries' => $chunk], 'Write {"countries": {"<country name exactly as given>": "two or three sentences on that country"}} with every country given.', 900];
  return $parts;
}
function hr_part_key(array $p): string { return hash('sha256', 'hr_part|' . json_encode($p[0]) . '|' . $p[1]); }
function hr_part_get(array $p): ?array { try { $c = val('SELECT result FROM ai_cache WHERE cache_key=? AND expires_at>?', [hr_part_key($p), now()]); } catch (Throwable $e) { return null; } $j = $c ? json_decode((string) $c, true) : null; return is_array($j) ? $j : null; }
/** The JSON object in an AI answer. Models often put a raw line break inside a string (two paragraphs), which is not valid JSON:
 * those are escaped and the answer read again. */
function hr_json(string $t): ?array {
  if (!preg_match('/\{.*\}/s', $t, $m)) return null;
  $j = json_decode($m[0], true); if (is_array($j)) return $j;
  $fixed = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"/s', fn($x) => str_replace(["\r\n", "\n", "\r", "\t"], ['\\n', '\\n', '\\n', ' '], $x[0]), $m[0]);
  $j = json_decode((string) $fixed, true); return is_array($j) ? $j : null;
}
/** Writes one part with the AI and keeps it. Returns the parsed JSON, or null. */
function hr_part_write(array $p, int $timeout = 40): ?array {
  try { $r = Ai::chat('hq_report', HR_SYS . ' ' . $p[1], json_encode($p[0], JSON_UNESCAPED_UNICODE), ['class' => 'aggregate', 'max_tokens' => $p[2], 'ttl' => 0, 'timeout' => $timeout]); } catch (Throwable $e) { return null; }
  $j = !empty($r['ok']) ? hr_json((string) $r['text']) : null;
  if (!is_array($j)) return null;
  try { q('REPLACE INTO ai_cache (cache_key,feature,lane,model,result,created_at,expires_at) VALUES (?,?,?,?,?,?,?)', [hr_part_key($p), 'hq_report', (string) ($r['lane'] ?? ''), mb_substr((string) ($r['model'] ?? ''), 0, 120), json_encode($j), now(), gmdate('Y-m-d H:i:s', time() + 6 * 3600)]); } catch (Throwable $e) { /* not kept */ }
  return $j;
}
/** Writes every part not yet written, within $budget seconds. Used straight after a download and by the morning timer. */
function hr_warm(string $net = '', string $cc = '', int $budget = 240): string {
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return 'AI off'; @set_time_limit($budget + 60);
  $t = time(); $done = 0; $miss = 0; foreach (hr_parts(hr_data($net, $cc)) as $p) { if (hr_part_get($p)) continue; if (time() - $t > $budget) { $miss++; continue; } hr_part_write($p) ? $done++ : $miss++; }
  return "$done written, $miss not written";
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
/** The analysis, checked. Returns ['executive', 'networks' => [net => text], 'countries' => [name => text], 'actions', 'ai' (parts by AI), 'parts', 'removed']. */
function hr_ai(array $d, int $budget = 45): array {
  $plain = ['executive' => implode(' ', hr_plain($d['total'], $d['scope']['country'] === 'Every country' ? 'WODDI' : $d['scope']['country'])), 'networks' => [], 'countries' => [], 'actions' => [], 'ai' => 0, 'parts' => 0, 'removed' => 0];
  foreach ($d['by_network'] as $n => $s) $plain['networks'][$n] = implode(' ', hr_plain($s, $n));
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return $plain;
  $parts = hr_parts($d); $plain['parts'] = count($parts); $t = time(); $got = []; $missing = false;
  foreach ($parts as $k => $p) { $j = hr_part_get($p); if (!$j && time() - $t < $budget) $j = hr_part_write($p, max(10, min(40, $budget - (time() - $t)))); if ($j) $got[$k] = $j; else $missing = true; }
  if ($missing) { $net = $d['nets'] === ['WGMN', 'WNNN'] ? '' : $d['nets'][0]; $cc = count($d['countries']) === 1 && $d['scope']['country'] !== 'Every country' ? $d['countries'][0]['code'] : ''; after_response(fn() => hr_warm($net, $cc, 200)); }
  $allowed = []; foreach ($parts as $p) hr_numbers($p[0], $allowed); foreach (range(0, 12) as $n) $allowed[(string) $n] = true; $allowed['100'] = true; $allowed[gmdate('Y')] = true;
  $removed = 0; $chk = function ($t) use ($allowed, &$removed) { $t = str_replace(['—', '–'], [',', '-'], trim((string) $t)); if ($t === '') return ''; $v = hr_verify($t, $allowed); $removed += max(0, count(preg_split('/(?<=[.!?])\s+/u', $t)) - ($v === '' ? 0 : count(preg_split('/(?<=[.!?])\s+/u', $v)))); return $v; };
  $out = $plain; $out['ai'] = count($got);
  if (isset($got['exec'])) { $out['executive'] = $chk($got['exec']['executive'] ?? '') ?: $plain['executive']; foreach ((array) ($got['exec']['actions'] ?? []) as $a) { $v = $chk($a); if ($v !== '') $out['actions'][] = $v; } }
  foreach ($d['by_network'] as $n => $s) if (isset($got['net_' . $n])) $out['networks'][$n] = $chk($got['net_' . $n]['text'] ?? '') ?: $plain['networks'][$n];
  foreach ($got as $k => $j) if (str_starts_with($k, 'countries_')) foreach ((array) ($j['countries'] ?? []) as $name => $txt) { $v = $chk($txt); if ($v !== '') $out['countries'][(string) $name] = $v; }
  $out['removed'] = $removed;
  return $out;
}

function hr_ai_note(array $ai): string {
  if (!$ai['parts']) return 'The AI service is switched off, so the write-ups are WDOS\'s own, written from the figures. ';
  $a = $ai['ai'] >= $ai['parts'] ? 'The analysis was drafted by AI from the figures in this report and checked by WDOS: every number in it was matched against the figures'
    : ($ai['ai'] ? "AI drafted {$ai['ai']} of the {$ai['parts']} parts of the analysis (every number checked against the figures); WDOS wrote the rest from the figures. The AI is finishing the rest now, so a download in a few minutes will have it all"
    : 'The AI service did not answer in time, so the write-ups are WDOS\'s own, written from the figures. The AI is writing its analysis now, so a download in a few minutes will have it');
  return $a . (!empty($ai['removed']) ? ' (' . $ai['removed'] . ' sentence(s) with a number not in the figures were removed)' : '') . '. ';
}

/* ---- the PDF ---- */
function hr_pdf(array $d, array $ai): WPdf {
  $scope = $d['scope']['network'] . ' · ' . $d['scope']['country']; $T = $d['total'];
  $p = new WPdf('Leadership Intelligence Report', $scope . ' · ' . gmdate('j M Y', strtotime($d['as_of'] . ' UTC')));
  $p->h1('WODDI Leadership Intelligence Report');
  $p->para($scope . '. Figures as at ' . gmdate('j F Y, H:i', strtotime($d['as_of'] . ' UTC')) . ' UTC. Monthly report period: ' . $d['month'] . ', due ' . $d['due'] . '.', 9.5, false, WPdf::MUTED);
  $W = $d['world'];
  $p->tiles([['Countries we are in', $W['countries_we_are_in'], 'of ' . $W['countries_in_world']], ['WGMN countries', $W['countries_wgmn'], $W['countries_wgmn_only'] . ' WGMN only'], ['WNNN countries', $W['countries_wnnn'], $W['countries_wnnn_only'] . ' WNNN only'],
    ['Both networks', $W['countries_with_both_networks'], 'counted once in the total'], ['Volunteer leaders', $T['leaders'], implode(' · ', array_map(fn($n, $v) => "$n $v", array_keys($T['by_network']), $T['by_network']))],
    ['Signed in to dashboard', $T['signed'], $T['signed_pct'] . ' of leaders'], ['Never signed in', $T['never']], ['Monthly reports in', $T['report_in'], $T['report_in_pct'] . ' · ' . $T['report_overdue'] . ' overdue'],
    ['Overdue tasks', $T['tasks_overdue'], $T['leaders_with_overdue_tasks'] . ' leaders'], ['Average compliance', $T['avg_score'] . '/100', $T['below_50'] . ' below 50'], ['Members · chapters', $d['world']['members'] . ' · ' . $d['world']['chapters']]]);
  $p->h2('Countries by network');
  $p->para('WGMN is in ' . $W['countries_wgmn'] . ' countries and WNNN in ' . $W['countries_wnnn'] . '. ' . $W['countries_with_both_networks'] . ' countries have both networks, so they are counted once in the WODDI total of ' . $W['countries_we_are_in'] . ': '
    . $W['countries_with_both_networks'] . ' with both, ' . $W['countries_wgmn_only'] . ' with WGMN only and ' . $W['countries_wnnn_only'] . ' with WNNN only' . ($W['countries_envoys_only'] ? ', and ' . $W['countries_envoys_only'] . ' where only a WODDI Envoy lives' : '') . '.');
  $grp = ['both' => 'Both networks', 'WGMN_only' => 'WGMN only', 'WNNN_only' => 'WNNN only', 'envoys_only' => 'WODDI Envoy only'];
  $p->table([['Group', 0.2], ['Countries', 0.1, 'R'], ['Which countries', 0.7]], array_values(array_filter(array_map(fn($k, $l) => count($W['country_groups'][$k]) ? [$l, count($W['country_groups'][$k]), implode(', ', $W['country_groups'][$k])] : null, array_keys($grp), $grp))), true, 8);
  $p->h2('Executive summary');
  $p->para($ai['executive']);
  if ($ai['actions']) { $p->h3('What HQ should do next'); $p->bullets($ai['actions']); }
  $p->note(hr_ai_note($ai)
    . 'All figures come from the same records as the WDOS screens: Dashboard access, Leader compliance, the Seat tracker and the Global structure.');
  if ($ai['executive'] !== implode(' ', hr_plain($T, $d['scope']['country'] === 'Every country' ? 'WODDI' : $d['scope']['country']))) { $p->h3('Figures in brief'); $p->bullets(hr_plain($T, 'WODDI')); }
  // networks
  foreach ($d['by_network'] as $n => $s) {
    $p->page(); $p->h1($n === 'WGMN' ? 'WGMN, WODDI Good Mother Network' : 'WNNN, WODDI Nurture Next-Gen Network');
    $p->tiles([['Countries', $s['countries']], ['Volunteer leaders', $s['leaders']], ['Signed in', $s['signed'], $s['signed_pct']], ['Reports in', $s['report_in'], $s['report_overdue'] . ' overdue'], ['Average compliance', $s['avg_score'] . '/100', $s['below_50'] . ' below 50']], 5);
    $p->para($ai['networks'][$n] ?? '');
    $p->bullets(hr_plain($s, $n));
    $p->table([['Level', 0.24], ['Serving leaders', 0.14, 'R'], ['Places', 0.12, 'R'], ['Seats', 0.12, 'R'], ['Filled', 0.12, 'R'], ['Vacant', 0.12, 'R'], ['Other holders', 0.14, 'R']],
      array_map(fn($k, $lab) => [$lab, $s['by_level'][$k] ?? 0, $d['vacancies'][$n][$k]['places'] ?? '', $d['vacancies'][$n][$k]['seats'] ?? '', $d['vacancies'][$n][$k]['filled'] ?? '', $d['vacancies'][$n][$k]['vacant'] ?? '', $d['vacancies'][$n][$k]['beyond'] ?? ''], array_keys(HR_LEVELS), HR_LEVELS));
    $p->note('Seats: two per place (the leader and her deputy or assistant), counted over the official places of every country where this network has a serving leader. Serving leaders = filled seats + other holders (a third holder at a place, another role at the place, or a place not on the official list). A Community Cluster count is large where WDOS holds the official ward list.');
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
    $vr = []; foreach ($c['seats'] as $n => $lv) foreach (['country', 'state_region', 'lga', 'community_cluster'] as $k) if (isset($lv[$k]) && ($lv[$k]['seats'] || $lv[$k]['beyond'])) $vr[] = [$n, HR_LEVELS[$k], $lv[$k]['places'], $lv[$k]['seats'], $lv[$k]['filled'], $lv[$k]['vacant'], $lv[$k]['beyond']];
    if ($vr) $p->table([['Network', 0.12], ['Level', 0.24], ['Places', 0.12, 'R'], ['Seats', 0.12, 'R'], ['Filled', 0.12, 'R'], ['Vacant', 0.12, 'R'], ['Other holders', 0.16, 'R']], $vr, false, 7.5);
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
  foreach ($byC as $cn => $L) { $p->h2($cn . ' (' . count($L) . ')'); $p->table([['Name', 0.19], ['Position', 0.19], ['Place', 0.21], ['Network', 0.085], ['Signed in', 0.1], ['Report', 0.12], ['Score', 0.065, 'R']], array_map(fn($l) => [$l['name'], $l['title'], $l['region'], $l['network'], $l['signed_in'] ? gmdate('j M Y', strtotime($l['last_seen'] . ' UTC')) : 'Never', HR_REPORT[$l['report']] ?? $l['report'], $l['score']], $L), true, 7.2); }
  $p->h2('How these figures were checked');
  $p->bullets(array_map(fn($c) => ($c[1] ? 'Passed: ' : 'DID NOT MATCH: ') . $c[0], $d['checks']));
  $p->para('Countries we are in: ' . $d['world']['rule']);
  $p->para('Countries by network: ' . $d['world']['network_rule']);
  return $p;
}

/* ---- the Excel workbook ---- */
function hr_xlsx(array $d, array $ai): WXlsx {
  $x = new WXlsx(); $T = $d['total'];
  $sum = [['h' => 'Scope'], ['Networks', $d['scope']['network']], ['Countries', $d['scope']['country']], ['Figures as at (UTC)', $d['as_of']], ['Monthly report period', $d['month'] . ', due ' . $d['due']],
    ['h' => 'Key figures'], ['Countries we are in', $d['world']['countries_we_are_in']], ['  WGMN countries', $d['world']['countries_wgmn']], ['  WNNN countries', $d['world']['countries_wnnn']], ['  Countries with both networks (counted once)', $d['world']['countries_with_both_networks']],
    ['  WGMN only', $d['world']['countries_wgmn_only']], ['  WNNN only', $d['world']['countries_wnnn_only']], ['  WODDI Envoy only', $d['world']['countries_envoys_only']], ['Countries in the world', $d['world']['countries_in_world']], ['Volunteer leaders', $T['leaders']]];
  foreach ($T['by_network'] as $n => $v) $sum[] = ["  $n leaders", $v];
  foreach ([['Signed in to dashboard', $T['signed']], ['Signed in (%)', $T['signed_pct']], ['Never signed in', $T['never']], ['Monthly reports in', $T['report_in']], ['Monthly reports overdue', $T['report_overdue']], ['Reports returned for clarification', $T['report_returned']],
    ['Reports not yet due or not started', $T['report_pending']], ['Tasks given (90 days)', $T['tasks_total']], ['Tasks handed in', $T['tasks_done']], ['Tasks overdue', $T['tasks_overdue']], ['Leaders with overdue tasks', $T['leaders_with_overdue_tasks']],
    ['Average compliance score', $T['avg_score']], ['Leaders below 50', $T['below_50']], ['Members', $d['world']['members']], ['Chapters', $d['world']['chapters']]] as $kv) $sum[] = $kv;
  $sum[] = ['h' => 'Executive summary']; $sum[] = $ai['executive']; $sum[] = hr_ai_note($ai);
  foreach ($ai['networks'] as $n => $t) { $sum[] = ['h' => $n]; $sum[] = $t; }
  if ($ai['actions']) { $sum[] = ['h' => 'What HQ should do next']; foreach ($ai['actions'] as $a) $sum[] = '• ' . $a; }
  $sum[] = ['h' => 'Checks']; foreach ($d['checks'] as $c) $sum[] = [$c[1] ? 'Passed' : 'DID NOT MATCH', $c[0]];
  $x->text('Summary', 'WODDI Leadership Intelligence Report: ' . $d['scope']['network'] . ', ' . $d['scope']['country'], $sum);
  // networks by level
  $nr = []; foreach ($d['by_network'] as $n => $s) foreach (HR_LEVELS as $k => $lab) $nr[] = [$n, $lab, $s['by_level'][$k] ?? 0, $d['vacancies'][$n][$k]['places'] ?? '', $d['vacancies'][$n][$k]['seats'] ?? '', $d['vacancies'][$n][$k]['filled'] ?? '', $d['vacancies'][$n][$k]['vacant'] ?? '', $d['vacancies'][$n][$k]['beyond'] ?? ''];
  $x->sheet('Networks and levels', [['Network', 12], ['Level', 22], ['Serving leaders', 16], ['Places', 12], ['Seats', 12], ['Filled', 12], ['Vacant', 12], ['Other holders', 14]], $nr);
  // countries + chart
  $cr = array_map(fn($c) => [$c['name'], $c['by_network']['WGMN'] ?? 0, $c['by_network']['WNNN'] ?? 0, $c['leaders'], $c['signed'], $c['never'], $c['report_in'], $c['report_overdue'], $c['report_returned'], $c['tasks_overdue'], $c['avg_score'], $c['below_50'], $c['members'], $c['chapters'], $c['country_seats_filled'], $ai['countries'][$c['name']] ?? ''], $d['countries']);
  $nC = count($cr);
  $cr[] = ['Total', $T['by_network']['WGMN'] ?? 0, $T['by_network']['WNNN'] ?? 0, $T['leaders'], $T['signed'], $T['never'], $T['report_in'], $T['report_overdue'], $T['report_returned'], $T['tasks_overdue'], $T['avg_score'], $T['below_50'], $d['world']['members'], $d['world']['chapters'], '', ''];
  $x->sheet('Countries', [['Country', 26], ['WGMN', 9], ['WNNN', 9], ['Leaders', 9], ['Signed in', 10], ['Never signed in', 11], ['Reports in', 10], ['Reports overdue', 11], ['Returned', 10], ['Overdue tasks', 11], ['Avg score', 10], ['Below 50', 10], ['Members', 10], ['Chapters', 10], ['Country seats filled (of 4)', 14], ['AI note', 70]], $cr,
    $nC ? [['Leaders by country and network', 2, $nC + 1, 0, [1, 2], true, 17, 1, 10, max(18, $nC + 6)], ['Signed in and never signed in', 2, $nC + 1, 0, [4, 5], true, 17, max(20, $nC + 8), 10, max(18, $nC + 6)]] : [], ['total_last' => true]);
  $rr = []; foreach ($d['countries'] as $c) foreach ($c['regions'] as $r) $rr[] = [$c['name'], $r['name'], $r['by_network']['WGMN'] ?? 0, $r['by_network']['WNNN'] ?? 0, $r['leaders'], $r['signed'], $r['never'], $r['report_in'], $r['report_overdue'], $r['tasks_overdue'], $r['avg_score']];
  $x->sheet('Regions', [['Country', 24], ['Region', 26], ['WGMN', 9], ['WNNN', 9], ['Leaders', 9], ['Signed in', 10], ['Never signed in', 11], ['Reports in', 10], ['Reports overdue', 11], ['Overdue tasks', 11], ['Avg score', 10]], $rr);
  $vr = []; foreach ($d['countries'] as $c) foreach ($c['seats'] as $n => $lv) foreach (['country', 'state_region', 'lga', 'community_cluster'] as $k) if (isset($lv[$k])) $vr[] = [$c['name'], $n, HR_LEVELS[$k], $lv[$k]['places'], $lv[$k]['seats'], $lv[$k]['filled'], $lv[$k]['vacant'], $lv[$k]['beyond'], $lv[$k]['official'] ? 'Official list' : 'No official list held'];
  $x->sheet('Vacancies', [['Country', 24], ['Network', 10], ['Level', 20], ['Places', 10], ['Seats', 10], ['Filled', 10], ['Vacant', 10], ['Other holders', 12], ['Places counted from', 22]], $vr);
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
    ['Leaderboard score', 'The Leaderboard score over the last 30 days.'], ['Seats and vacancies', 'Two seats per place (the leader and her deputy or assistant) over the official places of every country where the network has a serving leader (Seat tracker). Vacant = seats minus filled. Other holders = a third holder at a place, another role at the place, or a place not on the official list; serving leaders = filled + other holders.'],
    ['Countries we are in', $d['world']['rule']], ['AI', hr_ai_note($ai)]]);
  return $x;
}
