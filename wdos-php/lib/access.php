<?php
declare(strict_types=1);
/* v109.80: who has signed in to their dashboard and who has not (Azeez, 3 Dec 2026). Every serving leader (the same leaders the
 * dashboard counts), with her name, designation and region, filtered and exported to PDF or Excel. "Signed in" means WDOS has recorded
 * at least one sign-in to her account, the same rule as the Sign-in drive, so the two pages always agree. HQ only. */

/** Her region written out from the top: country, state, LGA, community, chapter. */
function access_region(array $p): string {
  $d = lm_depth($p); if ($d === 0) return 'WODDI Headquarters';
  $parts = [country_name((string) $p['cc'])];
  if ($d >= 2 && ($p['state'] ?? '') !== '') $parts[] = $p['state'];
  if ($d >= 3 && ($p['lga'] ?? '') !== '') $parts[] = $p['lga'];
  if ($d >= 4 && ($p['comm'] ?? '') !== '') $parts[] = $p['comm'];
  if ($d === 5) $parts[] = lm_place_name($p);
  return implode(', ', array_reverse(array_values(array_unique(array_filter($parts)))));
}
function access_rows(array $f = []): array {
  $ids = []; $seen = []; $seats = [];
  foreach (lm_seats() as $s) {
    if (isset($seen[$s['user_id']]) || !empty($s['hidden']) || in_array($s['status'], ['on_leave', 'suspended'], true)) continue; $seen[$s['user_id']] = true;   // as the dashboard counts
    if (!empty($f['network']) && $s['network'] !== $f['network']) continue;
    if (!empty($f['cc']) && $s['place']['cc'] !== $f['cc']) continue;
    if (!empty($f['level']) && $s['level'] !== $f['level']) continue;
    $seats[] = $s; $ids[] = (int) $s['user_id'];
  }
  $acc = []; if ($ids) foreach (rows('SELECT id, password_hash IS NOT NULL AND password_hash<>\'\' has_pw, must_change_password FROM users WHERE id IN (' . implode(',', $ids) . ')') as $r) $acc[(int) $r['id']] = $r;
  $out = [];
  foreach ($seats as $s) {
    $uid = (int) $s['user_id']; $last = $s['person']['last_seen_at'] ?: null; $a = $acc[$uid] ?? ['has_pw' => 0, 'must_change_password' => 0];
    $why = $last ? '' : (!(int) $a['has_pw'] ? 'No password set yet' : ((int) $a['must_change_password'] ? 'Sign-in details sent, not used yet' : 'Has sign-in details, has not used them'));
    $row = ['user_id' => $uid, 'name' => trim($s['person']['first_name'] . ' ' . $s['person']['last_name']), 'designation' => lm_title($s['position_code'], $s['network'], $s['place']['cc']),
      'network' => $s['network'], 'level' => $s['level'], 'region' => access_region($s['place']), 'country_code' => $s['place']['cc'],
      'signed_in' => $last !== null, 'last_seen_at' => $last, 'note' => $why];
    if (($f['state'] ?? '') === 'signed' && !$row['signed_in']) continue;
    if (($f['state'] ?? '') === 'never' && $row['signed_in']) continue;
    $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
    if ($q !== '' && !str_contains(mb_strtolower($row['name'] . ' ' . $row['designation'] . ' ' . $row['region']), $q)) continue;
    $out[] = $row;
  }
  usort($out, fn($a, $b) => strcmp($a['region'], $b['region']) ?: strcmp($a['name'], $b['name']));
  return $out;
}
function access_filters(): array {
  return ['network' => in_array($_GET['network'] ?? '', ['WGMN', 'WNNN'], true) ? $_GET['network'] : '', 'cc' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($_GET['country'] ?? '')), 0, 2)),
    'level' => preg_replace('/[^a-z_]/', '', (string) ($_GET['level'] ?? '')), 'state' => in_array($_GET['state'] ?? '', ['signed', 'never'], true) ? $_GET['state'] : '', 'q' => mb_substr((string) ($_GET['q'] ?? ''), 0, 80)];
}
route('GET', '/hq/access', function () {
  require_hq(); $f = access_filters(); $all = access_rows(['state' => ''] + $f); $rows = $f['state'] === '' ? $all : array_values(array_filter($all, fn($r) => $f['state'] === 'signed' ? $r['signed_in'] : !$r['signed_in']));
  $signed = count(array_filter($all, fn($r) => $r['signed_in']));
  return ['rows' => $rows, 'counts' => ['total' => count($all), 'signed' => $signed, 'never' => count($all) - $signed, 'rate' => $all ? (int) round(100 * $signed / count($all)) : 0]];
});
route('GET', '/hq/access/export', function () {
  $me = require_hq(); $f = access_filters(); $rows = access_rows($f);
  $signed = array_values(array_filter($rows, fn($r) => $r['signed_in'])); $never = array_values(array_filter($rows, fn($r) => !$r['signed_in']));
  $scope = implode(' · ', array_filter([$f['network'] ?: 'Both networks', $f['cc'] ? country_name($f['cc']) : 'Every country', $f['level'] ? ucwords(str_replace('_', ' ', $f['level'])) : '', $f['q'] !== '' ? 'Search: ' . $f['q'] : '']));
  log_activity((int) $me['id'], null, 'access_export', $scope, 'report', 0);
  $when = fn($r) => $r['last_seen_at'] ? gmdate('j M Y', strtotime($r['last_seen_at'])) : '';
  if (($_GET['format'] ?? 'pdf') === 'xlsx')
    xp_xlsx('WDOS-dashboard-access-' . gmdate('Y-m-d') . '.xlsx', 'Dashboard access', ['Name', 'Designation', 'Region', 'Network', 'Signed in to dashboard', 'Last sign-in', 'Note'],
      array_map(fn($r) => [$r['name'], $r['designation'], $r['region'], $r['network'], $r['signed_in'] ? 'Yes' : 'No', $when($r), $r['note']], $rows));
  $w = [26, 32, 30, 8]; $blocks = [['kv' => [['Leaders in this list', count($rows)], ['Signed in to their dashboard', count($signed) . ($rows ? ' (' . round(100 * count($signed) / count($rows)) . '%)' : '')], ['Never signed in', count($never)]]]];
  if ($f['state'] !== 'never') $blocks[] = ['h' => 'Signed in to their dashboard (' . count($signed) . ')', 'table' => [['Name', 'Designation', 'Region', 'Network', 'Last sign-in'], array_map(fn($r) => [$r['name'], $r['designation'], $r['region'], $r['network'], $when($r)], $signed)], 'widths' => [22, 27, 27, 7, 13]];
  if ($f['state'] !== 'signed') $blocks[] = ['h' => 'Never signed in (' . count($never) . ')', 'table' => [['Name', 'Designation', 'Region', 'Network'], array_map(fn($r) => [$r['name'], $r['designation'], $r['region'], $r['network']], $never)], 'widths' => $w];
  xp_pdf('WDOS-dashboard-access-' . gmdate('Y-m-d') . '.pdf', 'Leaders and dashboard access', $scope, $blocks);
});
