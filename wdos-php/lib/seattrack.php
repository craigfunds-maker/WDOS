<?php
declare(strict_types=1);
/* v109.63 routes: the seat tracker, HQ only (the leadership structure area). Functions: seattrack_fns.php. */

function st_net(): string { $n = strtoupper((string) ($_GET['network'] ?? 'WGMN')); return in_array($n, ['WGMN', 'WNNN'], true) ? $n : 'WGMN'; }
function st_hq(): array { $u = require_hq(); if (!hq_can($u, 'structure') && !hq_can($u, 'members')) fail(403, 'Your HQ login does not include the leadership structure.', 'feature'); return $u; }

/** Every country WODDI is in: seats filled out of the seats there are, at each level. */
route('GET', '/hq/seat-tracker', function () {
  st_hq(); $net = st_net(); @set_time_limit(120);
  $all = ['country' => st_blank(), 'state_region' => st_blank(), 'lga' => st_blank(), 'community_cluster' => st_blank()]; $dia = ['country' => st_blank(), 'below' => 0]; $rows = []; $off = 0;
  foreach (lm_countries() as $c) {
    $r = st_country($c['code'], $net); $r['name'] = $c['name']; $rows[] = $r; $off += count($r['off_list']);
    if ($r['africa']) { foreach ($r['levels'] as $k => $v) foreach (['places', 'seats', 'filled', 'extra', 'other'] as $f) $all[$k][$f] += $v[$f]; }
    else { foreach (['places', 'seats', 'filled', 'extra', 'other'] as $f) $dia['country'][$f] += $r['levels']['country'][$f]; $dia['below'] += count($r['below']); }
  }
  usort($rows, function ($a, $b) { $fa = array_sum(array_column($a['levels'], 'filled')) + count($a['off_list']); $fb = array_sum(array_column($b['levels'], 'filled')) + count($b['off_list']); return $fb <=> $fa ?: strcmp($a['name'], $b['name']); });
  return ['network' => $net, 'levels' => ST_LEVELS, 'totals' => $all, 'diaspora' => $dia, 'off_list' => $off, 'countries' => $rows];
});

/** One place: its own two seats, and the places under it with what is filled there. */
route('GET', '/hq/seat-tracker/place', function () {
  st_hq(); $net = st_net(); $n = lm_node_in(); if ($n['cc'] === '') fail(422, 'Choose a country.', 'cc'); @set_time_limit(120);
  if (!st_africa($n['cc']) && lm_depth($n) > 1) fail(422, 'In the diaspora WODDI leads by country and city: open the country.', 'diaspora');
  $o = st_africa($n['cc']) ? st_official($n['cc'], $n) : ['cc' => $n['cc'], 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0, 'on_list' => true]; if (!$o['on_list']) fail(404, 'That place is not on the official list for this country.', 'not_found');
  $d = lm_depth($n); $ix = st_index($net, $n['cc']);
  $path = array_slice([st_norm($o['state']), st_norm($o['lga']), st_norm($o['comm'])], 0, $d - 1);
  $level = LM_LEVELS[$d - 1];
  $here = st_slots($ix, st_k($d, implode('/', $path)), $level, $net, $n['cc']);
  $c = st_country($n['cc'], $net);
  $off = array_values(array_filter($c['off_list'], function ($x) use ($o, $d) { if ($d === 1) return true; $p = explode(' > ', $x['place']); return st_norm($p[0] ?? '') === st_norm($o['state']) && ($d < 3 || st_norm($p[1] ?? '') === st_norm($o['lga'])); }));
  $tree = st_africa($n['cc']) ? st_tree($n['cc']) : ['wards_official' => false];
  return ['network' => $net, 'place' => $o, 'depth' => $d, 'level' => $level, 'level_name' => ST_LEVELS[$level], 'child_level' => LM_LEVELS[$d] ?? null, 'child_level_name' => ST_LEVELS[LM_LEVELS[$d] ?? ''] ?? null,
    'country' => $c, 'slots' => $here, 'children' => $d < 4 && st_africa($n['cc']) ? st_children($n['cc'], $net, $o) : [], 'off_list' => $off, 'below' => $c['below'], 'africa' => $c['africa'], 'wards_official' => $tree['wards_official'],
    'names' => ['state' => lm_level_label('state_region', $n['cc']), 'lga' => lm_level_label('lga', $n['cc']), 'ward' => lm_level_label('community_cluster', $n['cc'])]];
});

/** Every seat of a country, filled or vacant, as a spreadsheet (CSV opens in Excel and Google Sheets). */
route('GET', '/hq/seat-tracker/export', function () {
  $u = st_hq(); $net = st_net(); $cc = strtoupper(substr((string) ($_GET['cc'] ?? ''), 0, 2)); if (!preg_match('/^[A-Z]{2}$/', $cc)) fail(422, 'Choose a country.', 'cc'); @set_time_limit(300);
  $tree = st_africa($cc) ? st_tree($cc) : ['states' => []]; $ix = st_index($net, $cc); $name = country_name($cc);
  log_activity((int) $u['id'], null, 'seat_tracker_exported', $net . ' ' . $cc);
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Cache-Control: no-store');
  header('Content-Disposition: attachment; filename="' . $net . '-seats-' . preg_replace('/[^A-Za-z0-9]+/', '-', $name) . '-' . gmdate('Y-m-d') . '.csv"');
  $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, ['Network', 'Country', 'State / Region', 'LGA / District', 'Ward / Community', 'Level', 'Seat', 'Status', 'Holder', 'Last sign-in']);
  $emit = function (string $st, string $lg, string $wd, string $level, string $key) use ($out, $ix, $net, $cc, $name) {
    foreach (st_slots($ix, $key, $level, $net, $cc) as $s) {
      if (!$s['holders']) { fputcsv($out, [$net, $name, $st, $lg, $wd, ST_LEVELS[$level], $s['title'], 'Vacant', '', '']); continue; }
      foreach ($s['holders'] as $h) fputcsv($out, [$net, $name, $st, $lg, $wd, ST_LEVELS[$level], $s['title'], 'Filled', $h['name'], $h['last_seen_at'] ? substr((string) $h['last_seen_at'], 0, 10) : 'never']);
    }
  };
  $emit('', '', '', 'country', st_k(1, ''));
  if (!st_africa($cc)) { foreach (st_country($cc, $net)['below'] as $x) { $p = explode(' > ', $x['place']); fputcsv($out, [$net, $name, $p[0] ?? '', $p[1] ?? '', $p[2] ?? '', $x['level_name'], $x['title'], 'Filled', $x['name'], '']); } fclose($out); exit; }
  foreach ($tree['states'] as $st) {
    $sp = st_norm($st['name']); $emit($st['name'], '', '', 'state_region', st_k(2, $sp));
    foreach ($st['districts'] as $dd) {
      $dp = $sp . '/' . st_norm($dd['name']); $emit($st['name'], $dd['name'], '', 'lga', st_k(3, $dp));
      foreach ((array) st_wards($cc, $st['name'], $st['code'], $dd['name'], $dd['code']) as $w) $emit($st['name'], $dd['name'], $w, 'community_cluster', st_k(4, $dp . '/' . st_norm($w)));
    }
  }
  foreach (st_country($cc, $net)['off_list'] as $x) { $p = explode(' > ', $x['place']); fputcsv($out, [$net, $name, $p[0] ?? '', $p[1] ?? '', $p[2] ?? '', $x['level_name'], $x['title'], 'Filled (place not on the official list)', $x['name'], '']); }
  fclose($out); exit;
});
