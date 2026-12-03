<?php
declare(strict_types=1);
/* v109.63: the seat tracker (Azeez, 1 Dec 2026): "include all the countries, state/region, LGA/district, ward/community for all the
 * countries, so that as the leadership are coming it keeps filling up, and we can track the seats filled at any level".
 *
 * Every official place has two seats per network (the principal and the assistant, LM_SEATS). A seat is filled when a serving leader's
 * seat sits there; nothing is stored for a vacancy, so the tracker always agrees with the seats. The official places are the very lists
 * the registration form offers (welcome.js), read in the same order:
 *   states:    Nigeria's 36 states and the FCT (ng-lgas.json); the electoral commission's list (assets/geo/el) where WDOS has one; else assets/geo/world/{cc}.json.
 *   districts: Nigeria's 774 LGAs (ng-lgas.json); the commission's list; else the official administrative areas (assets/geo/adm, from
 *              geoBoundaries); else the country's cities (world/{cc}/{code}.json).
 *   wards:     Nigeria's 8,809 INEC wards (ng/); the commission's wards; the administrative wards where adm has them (adm/index.json = 2).
 * Uganda is organised by WGMN as Region > District > Sub-county (the seats say so), so its four regions are the state level, each
 * district sits under its region by its official code (1xx Central, 2xx Eastern, 3xx Northern, 4xx Western), and the sub-counties of
 * adm/UG/{code}.json are the ward level.
 * A seat whose place is not on an official list is never added to the totals: it is shown apart, as "not on the official list". */

const ST_LEVELS = ['country' => 'Country', 'state_region' => 'State / Region', 'lga' => 'LGA / District', 'community_cluster' => 'Community cluster (by official ward)'];
/* WDOS's African countries (as the registration form, welcome.js). Elsewhere WODDI is a diaspora network, Country > City > Chapter:
   only its country seats are a fixed number; leaders in cities are counted as they come. */
const ST_AFRICA = 'AO BF BI BJ BW CD CF CG CI CM CV DJ DZ EG EH ER ET GA GH GM GN GQ GW KE KM LR LS LY MA MG ML MR MU MW MZ NA NE NG RW SC SD SL SN SO SS ST SZ TD TG TN TZ UG ZA ZM ZW';
function st_africa(string $cc): bool { return in_array($cc, explode(' ', ST_AFRICA), true); }
const ST_UG_REGIONS = ['C' => 'Central Region', 'E' => 'Eastern Region', 'N' => 'Northern Region', 'W' => 'Western Region'];
const ST_UG_DIGIT = ['C' => '1', 'E' => '2', 'N' => '3', 'W' => '4'];

/** A place name for matching, as the registration form compares them: accents, case, spaces and the words state, region, province,
 *  governorate, district, county and department ignored ("Centrale Region" = "Centrale", "Kampala District" = "Kampala"). */
function st_norm(?string $s): string {
  $s = (string) $s;
  if (class_exists('Normalizer')) $s = (string) Normalizer::normalize($s, Normalizer::FORM_KD);
  $s = (string) preg_replace('/\p{Mn}+/u', '', $s);
  $s = mb_strtolower($s);
  $s = (string) preg_replace('/\b(state|region|province|governorate|district|county|department)\b/u', '', $s);
  return (string) preg_replace('/[^a-z0-9]+/', '', $s);
}
function st_slug(string $s): string { return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-'); }
function st_json(string $rel): array { static $c = []; if (!array_key_exists($rel, $c)) { $f = dirname(__DIR__) . '/assets/geo/' . $rel; $c[$rel] = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : []; if (count($c) > 400) $c = [$rel => $c[$rel]]; } return $c[$rel]; }

/** The official states or regions of a country: [[name, code]], in the registration form's order of sources. */
function st_states(string $cc): array {
  $o = []; foreach (st_states_raw($cc) as [$n, $c]) { $n = trim((string) $n); $k = st_norm($n); if ($k !== '' && !isset($o[$k])) $o[$k] = [$n, $c]; } return array_values($o);      // each state once
}
function st_states_raw(string $cc): array {
  if ($cc === 'NG') return array_map(fn($x) => [(string) $x, ''], array_keys(st_json('ng-lgas.json')));      // the 36 states and the FCT (a seat's own place never becomes a state)
  if ($cc === 'UG') return array_map(fn($k, $v) => [$v, $k], array_keys(ST_UG_REGIONS), ST_UG_REGIONS);
  $world = st_json("world/$cc.json")['s'] ?? []; $out = []; foreach ($world as $s) if (($s[0] ?? '') !== '') $out[] = [$s[0], (string) ($s[1] ?? '')];
  if (in_array($cc, st_json('el/index.json'), true)) {
    $ks = array_keys(st_json("el/$cc/index.json"));
    if ($ks && count($ks) >= 0.8 * count($out)) { $code = []; foreach ($out as [$n, $c]) $code[st_norm($n)] = $c; return array_map(fn($k) => [$k, $code[st_norm($k)] ?? ''], $ks); }
    $have = []; foreach ($out as [$n]) $have[st_norm($n)] = 1; foreach ($ks as $k) if (!isset($have[st_norm($k)])) $out[] = [$k, ''];
  }
  return $out;
}
/** The key a state has in the electoral commission's list. */
function st_elkey(string $cc, string $state): string { foreach (array_keys(st_json("el/$cc/index.json")) as $k) if ($k === $state || st_norm($k) === st_norm($state)) return $k; return ''; }
/** The administrative file of a state: {district: [wards]}. */
function st_adm(string $cc, string $state, string $code): array {
  if (!array_key_exists($cc, st_json('adm/index.json'))) return [];
  $d = $code !== '' ? st_json("adm/$cc/$code.json") : []; if (!$d) $d = st_json("adm/$cc/n-" . st_norm($state) . '.json');
  return $d;
}
/** The official LGAs or districts of a state: [[name, code]] (code = Uganda's district code). */
function st_districts(string $cc, string $state, string $code): array {
  $o = []; foreach (st_districts_raw($cc, $state, $code) as [$n, $c]) { $n = trim((string) $n); $k = st_norm($n); if ($k !== '' && !isset($o[$k])) $o[$k] = [$n, $c]; } return array_values($o);      // each district once
}
function st_districts_raw(string $cc, string $state, string $code): array {
  if ($cc === 'NG') { foreach (st_json('ng-lgas.json') as $st => $l) if (st_norm($st) === st_norm($state)) return array_map(fn($x) => [$x, ''], $l); return []; }
  if ($cc === 'UG') { $dg = ST_UG_DIGIT[$code] ?? ''; $o = []; foreach (st_json('world/UG.json')['s'] ?? [] as $s) if (strlen((string) $s[1]) === 3 && $dg !== '' && $s[1][0] === $dg) $o[] = [trim((string) preg_replace('/\s+District$/u', '', $s[0])), (string) $s[1]]; return $o; }
  if (in_array($cc, st_json('el/index.json'), true) && ($k = st_elkey($cc, $state)) !== '') return array_map(fn($x) => [$x, ''], st_json("el/$cc/index.json")[$k] ?? []);
  if ($a = st_adm($cc, $state, $code)) return array_map(fn($x) => [(string) $x, ''], array_keys($a));
  if ($code !== '' && ($w = st_json("world/$cc/$code.json")) && array_is_list($w)) return array_map(fn($x) => [(string) $x, ''], $w);
  return [];
}
/** The official wards or community clusters of a district, or null when WDOS has no official list at that level for this country. */
function st_wards(string $cc, string $state, string $code, string $lga, string $lgaCode): ?array {
  $w = st_wards_raw($cc, $state, $code, $lga, $lgaCode); if ($w === null) return null;
  $o = []; foreach ($w as $x) { $x = trim((string) $x); $k = st_norm($x); if ($k !== '' && !isset($o[$k])) $o[$k] = $x; } return array_values($o);      // each ward once
}
function st_wards_raw(string $cc, string $state, string $code, string $lga, string $lgaCode): ?array {
  if ($cc === 'NG') return array_map('strval', array_keys(st_json('ng/' . st_slug($state) . '/' . st_slug($lga) . '.json')));
  if ($cc === 'UG') return $lgaCode !== '' ? array_map('strval', array_keys(st_json("adm/UG/$lgaCode.json"))) : [];
  if (in_array($cc, st_json('el/index.json'), true) && ($k = st_elkey($cc, $state)) !== '') { $f = "el/$cc/" . st_slug($k) . '/' . st_slug($lga) . '.json'; return is_file(dirname(__DIR__) . '/assets/geo/' . $f) ? array_map('strval', array_keys(st_json($f))) : []; }
  if ((st_json('adm/index.json')[$cc] ?? 0) === 2) { $a = st_adm($cc, $state, $code); foreach ($a as $k => $v) if (st_norm((string) $k) === st_norm($lga)) return array_values(array_map('strval', (array) $v)); return []; }
  return null;
}
/** Does WDOS hold an official ward list for this country at all? */
function st_has_wards(string $cc): bool { return in_array($cc, ['NG', 'UG'], true) || in_array($cc, st_json('el/index.json'), true) || (st_json('adm/index.json')[$cc] ?? 0) === 2; }

/** The official tree of a country with counts: [states => [[name, code, districts => [[name, code, wards => int|null]]]]]. Cached per build. */
function st_tree(string $cc): array {
  static $memo = []; if (isset($memo[$cc])) return $memo[$cc];
  try { $c = val('SELECT tree FROM seat_tree_cache WHERE cc=? AND build=?', [$cc, WDOS_BUILD]); if (is_string($c) && is_array($t = json_decode($c, true))) return $memo[$cc] = $t; } catch (PDOException $e) { }
  $tree = ['states' => [], 'wards_official' => st_has_wards($cc)];
  foreach (st_states($cc) as [$sn, $sc]) {
    $ds = [];
    foreach (st_districts($cc, $sn, $sc) as [$dn, $dc]) { $w = $tree['wards_official'] ? st_wards($cc, $sn, $sc, $dn, $dc) : null; $ds[] = ['name' => $dn, 'code' => $dc, 'wards' => $w === null ? null : count($w)]; }
    $tree['states'][] = ['name' => $sn, 'code' => $sc, 'districts' => $ds];
  }
  try { q('REPLACE INTO seat_tree_cache (cc,build,tree,made_at) VALUES (?,?,?,?)', [$cc, WDOS_BUILD, json_encode($tree, JSON_UNESCAPED_UNICODE), now()]); } catch (PDOException $e) { /* no cache: worked out again next time */ }
  return $memo[$cc] = $tree;
}

/** The serving seats of a network, each with its place matched to the official tree: on => true when every part of its place is official. */
function st_seats(string $net): array {
  static $memo = []; if (isset($memo[$net])) return $memo[$net];
  $hidden = []; try { foreach (rows('SELECT id FROM seats WHERE dashboard_hidden=1 AND ends_at IS NULL') as $r) $hidden[(int) $r['id']] = true; } catch (PDOException $e) { }
  $out = [];
  foreach (lm_seats() as $s) {
    if ($s['network'] !== $net || $s['depth'] > 4) continue;
    $out[] = $s + ['counted' => !isset($hidden[$s['id']])];
  }
  return $memo[$net] = $out;
}
/** Who sits where, keyed by the normalised path and the seat code. */
function st_index(string $net, string $cc): array {
  $ix = [];
  foreach (st_seats($net) as $s) {
    if ($s['place']['cc'] !== $cc) continue;
    $p = $s['place']; $path = array_slice([st_norm($p['state']), st_norm($p['lga']), st_norm($p['comm'])], 0, $s['depth'] - 1);
    $ix[st_k($s['depth'], implode('/', $path))][$s['code']][] = $s;
  }
  return $ix;
}
/** The index key of a place: its depth (1 country to 4 ward) and its normalised path. */
function st_k(int $depth, string $path): string { return $depth . ':' . $path; }
/** The two seats of one place, filled or vacant. */
function st_slots(array $ix, string $path, string $level, string $net, string $cc): array {
  $o = [];
  foreach (LM_SEATS[$level] as $i => $code) {
    $hs = array_values(array_filter($ix[$path][$code] ?? [], fn($s) => $s['counted']));
    $o[] = ['code' => $code, 'title' => lm_title($code, $net, $cc), 'principal' => $i === 0, 'filled' => (bool) $hs,
      'holders' => array_map(fn($s) => ['id' => $s['user_id'], 'name' => trim($s['person']['first_name'] . ' ' . $s['person']['last_name']), 'last_seen_at' => $s['person']['last_seen_at'], 'status' => $s['status']], $hs)];
  }
  // other roles at the same place (a State Secretary, a second deputy): shown with their own title, never as a vacancy
  foreach ($ix[$path] ?? [] as $code => $list) {
    if (in_array($code, LM_SEATS[$level], true)) continue;
    $hs = array_values(array_filter($list, fn($s) => $s['counted'])); if (!$hs) continue;
    $o[] = ['code' => $code, 'title' => lm_title($code, $net, $cc), 'principal' => false, 'filled' => true, 'other' => true,
      'holders' => array_map(fn($s) => ['id' => $s['user_id'], 'name' => trim($s['person']['first_name'] . ' ' . $s['person']['last_name']), 'last_seen_at' => $s['person']['last_seen_at'], 'status' => $s['status']], $hs)];
  }
  return $o;
}
/** Filled seats of a place's own level: [seats filled (each of the two counted once), holders beyond one per seat, holders of other roles]. */
function st_fill(array $ix, string $path, string $level): array {
  $f = 0; $extra = 0; $other = 0;
  foreach (LM_SEATS[$level] as $code) { $n = count(array_filter($ix[$path][$code] ?? [], fn($s) => $s['counted'])); if ($n) { $f++; $extra += $n - 1; } }
  foreach ($ix[$path] ?? [] as $code => $list) if (!in_array($code, LM_SEATS[$level], true)) $other += count(array_filter($list, fn($s) => $s['counted']));
  return [$f, $extra, $other];
}
function st_blank(): array { return ['places' => 0, 'seats' => 0, 'filled' => 0, 'extra' => 0, 'other' => 0, 'official' => true]; }

/** One country: totals by level, and the seats whose place is not on the official list. */
function st_country(string $cc, string $net): array {
  if (!st_africa($cc)) return st_country_diaspora($cc, $net);
  $tree = st_tree($cc); $ix = st_index($net, $cc);
  $lv = ['country' => st_blank(), 'state_region' => st_blank(), 'lga' => st_blank(), 'community_cluster' => st_blank()];
  $add = function (string $level, string $path) use (&$lv, $ix) { [$f, $x, $ot] = st_fill($ix, st_k(array_search($level, LM_LEVELS, true) + 1, $path), $level); $lv[$level]['places']++; $lv[$level]['seats'] += 2; $lv[$level]['filled'] += $f; $lv[$level]['extra'] += $x; $lv[$level]['other'] += $ot; };
  $add('country', ''); $known = ['1:' => true];
  foreach ($tree['states'] as $st) {
    $sp = st_norm($st['name']); $add('state_region', $sp); $known['2:' . $sp] = true;
    foreach ($st['districts'] as $d) {
      $dp = $sp . '/' . st_norm($d['name']); $add('lga', $dp); $known['3:' . $dp] = true;
      if ($d['wards'] !== null) { $lv['community_cluster']['places'] += $d['wards']; $lv['community_cluster']['seats'] += 2 * $d['wards']; }
    }
  }
  if (!$tree['wards_official']) $lv['community_cluster']['official'] = false;
  if (!$tree['states']) $lv['state_region']['official'] = false;
  // wards: filled ones are counted from the seats, each checked against its district's official list
  $off = []; $wardsKnown = [];
  foreach ($ix as $key => $codes) {
    [$depth, $path] = explode(':', $key, 2); $depth = (int) $depth; $parts = explode('/', $path);
    if ($depth === 4) {
      $dp = $parts[0] . '/' . $parts[1];
      $ok = false;
      if (isset($known['3:' . $dp]) && $tree['wards_official']) {
        if (!isset($wardsKnown[$dp])) { $wardsKnown[$dp] = []; foreach ($tree['states'] as $st) if (st_norm($st['name']) === $parts[0]) foreach ($st['districts'] as $d) if (st_norm($d['name']) === $parts[1]) foreach ((array) st_wards($cc, $st['name'], $st['code'], $d['name'], $d['code']) as $w) $wardsKnown[$dp][st_norm($w)] = true; }
        $ok = isset($wardsKnown[$dp][$parts[2]]);
      }
      if ($ok) { [$f, $x, $ot] = st_fill($ix, $key, 'community_cluster'); $lv['community_cluster']['filled'] += $f; $lv['community_cluster']['extra'] += $x; $lv['community_cluster']['other'] += $ot; continue; }
    } elseif (isset($known[$key])) continue;
    foreach ($codes as $list) foreach ($list as $s) if ($s['counted']) $off[] = st_off($s);
  }
  return ['code' => $cc, 'name' => country_name($cc), 'africa' => true, 'levels' => $lv, 'off_list' => $off, 'below' => []];
}
function st_off(array $s): array {
  $p = $s['place']; $lvl = LM_LEVELS[$s['depth'] - 1];
  return ['level' => $lvl, 'level_name' => ST_LEVELS[$lvl] ?? $lvl, 'title' => lm_title($s['code'], $s['network'], $p['cc']), 'name' => trim($s['person']['first_name'] . ' ' . $s['person']['last_name']), 'user_id' => $s['user_id'],
    'place' => implode(' > ', array_filter([$p['state'], $p['lga'], $p['comm']], fn($x) => $x !== '')) ?: '(place not recorded)'];
}

/** Filled seats among the wards of one district: [ward places, filled seats, holders beyond one per seat], counting only official wards. */
function st_ward_fill(array $ix, string $cc, array $st, array $d): array {
  $w = st_wards($cc, $st['name'], $st['code'], $d['name'], $d['code']);
  if ($w === null) return [null, 0, 0];
  $base = st_norm($st['name']) . '/' . st_norm($d['name']) . '/'; $f = 0; $x = 0; $seen = [];
  foreach ($w as $wn) { $k = st_norm($wn); if (isset($seen[$k])) continue; $seen[$k] = 1; [$a, $b] = st_fill($ix, st_k(4, $base . $k), 'community_cluster'); $f += $a; $x += $b; }
  return [count($seen), $f, $x];
}
/** The places under one place, each with its own two seats and what is filled below it. */
function st_children(string $cc, string $net, array $n): array {
  $tree = st_tree($cc); $ix = st_index($net, $cc); $d = lm_depth($n); $out = [];
  if ($d === 1) {
    foreach ($tree['states'] as $st) {
      $sp = st_norm($st['name']); [$f, $x] = st_fill($ix, st_k(2, $sp), 'state_region');
      $lg = ['places' => 0, 'filled' => 0]; $wd = ['places' => 0, 'filled' => 0, 'official' => $tree['wards_official']];
      foreach ($st['districts'] as $dd) {
        $lg['places']++; [$a] = st_fill($ix, st_k(3, $sp . '/' . st_norm($dd['name'])), 'lga'); $lg['filled'] += $a;
        if ($tree['wards_official']) { [$wp, $wf] = st_ward_fill($ix, $cc, $st, $dd); $wd['places'] += (int) $wp; $wd['filled'] += $wf; }
      }
      $out[] = ['name' => $st['name'], 'place' => ['cc' => $cc, 'state' => $st['name'], 'lga' => '', 'comm' => ''], 'own' => ['filled' => $f, 'seats' => 2, 'extra' => $x], 'slots' => st_slots($ix, st_k(2, $sp), 'state_region', $net, $cc), 'lga' => $lg, 'ward' => $wd];
    }
  } elseif ($d === 2) {
    $st = st_find($tree['states'], $n['state']);
    foreach ($st['districts'] ?? [] as $dd) {
      $dp = st_norm($st['name']) . '/' . st_norm($dd['name']); [$f, $x] = st_fill($ix, st_k(3, $dp), 'lga');
      $wd = ['places' => 0, 'filled' => 0, 'official' => $tree['wards_official']];
      if ($tree['wards_official']) { [$wp, $wf] = st_ward_fill($ix, $cc, $st, $dd); $wd['places'] = (int) $wp; $wd['filled'] = $wf; }
      $out[] = ['name' => $dd['name'], 'place' => ['cc' => $cc, 'state' => $st['name'], 'lga' => $dd['name'], 'comm' => ''], 'own' => ['filled' => $f, 'seats' => 2, 'extra' => $x], 'slots' => st_slots($ix, st_k(3, $dp), 'lga', $net, $cc), 'ward' => $wd];
    }
  } elseif ($d === 3) {
    $st = st_find($tree['states'], $n['state']); $dd = $st ? st_find($st['districts'], $n['lga']) : null;
    if ($dd) { $seen = [];
      foreach ((array) st_wards($cc, $st['name'], $st['code'], $dd['name'], $dd['code']) as $wn) {
        $k = st_norm($wn); if (isset($seen[$k])) continue; $seen[$k] = 1; $wp = st_norm($st['name']) . '/' . st_norm($dd['name']) . '/' . $k; [$f, $x] = st_fill($ix, st_k(4, $wp), 'community_cluster');
        $out[] = ['name' => $wn, 'place' => ['cc' => $cc, 'state' => $st['name'], 'lga' => $dd['name'], 'comm' => $wn], 'own' => ['filled' => $f, 'seats' => 2, 'extra' => $x], 'slots' => st_slots($ix, st_k(4, $wp), 'community_cluster', $net, $cc)];
      }
    }
  }
  return $out;
}
function st_find(array $list, string $name): ?array { foreach ($list as $x) if (st_norm($x['name']) === st_norm($name)) return $x; return null; }
/** The official name of a place a request names (any spelling), or '' when it is not on the official list. */
function st_official(string $cc, array $n): array {
  $tree = st_tree($cc); $o = ['cc' => $cc, 'state' => '', 'lga' => '', 'comm' => '', 'chapter' => 0, 'on_list' => true];
  if ($n['state'] === '') return $o;
  $st = st_find($tree['states'], $n['state']); if (!$st) return ['on_list' => false] + $o;
  $o['state'] = $st['name']; if ($n['lga'] === '') return $o;
  $dd = st_find($st['districts'], $n['lga']); if (!$dd) return ['on_list' => false] + $o;
  $o['lga'] = $dd['name']; if ($n['comm'] === '') return $o;
  foreach ((array) st_wards($cc, $st['name'], $st['code'], $dd['name'], $dd['code']) as $w) if (st_norm($w) === st_norm($n['comm'])) { $o['comm'] = $w; return $o; }
  return ['on_list' => false] + $o;
}

/** The timed job: work out the official tree of a few countries ahead of time, so the tracker opens at once after a release. */
function st_warm(array &$done): void {
  try { $have = []; foreach (rows('SELECT cc FROM seat_tree_cache WHERE build=?', [WDOS_BUILD]) as $r) $have[$r['cc']] = 1; } catch (PDOException $e) { return; }
  $n = 0; $t0 = microtime(true);
  foreach (lm_countries() as $c) { if (isset($have[$c['code']]) || !st_africa($c['code'])) continue; st_tree($c['code']); $n++; if (microtime(true) - $t0 > 20) break; }
  if ($n) $done[] = 'seat tracker: ' . $n . ' countries prepared';
}

/** A diaspora country: its two country seats are fixed; its city leaders are counted as they come, with no fixed number of seats. */
function st_country_diaspora(string $cc, string $net): array {
  $ix = st_index($net, $cc); $lv = ['country' => st_blank(), 'state_region' => st_blank(), 'lga' => st_blank(), 'community_cluster' => st_blank()];
  [$f, $x, $ot] = st_fill($ix, st_k(1, ''), 'country'); $lv['country'] = ['places' => 1, 'seats' => 2, 'filled' => $f, 'extra' => $x, 'other' => $ot, 'official' => true];
  $below = [];
  foreach ($ix as $key => $codes) { if ($key === st_k(1, '')) continue; [$d] = explode(':', $key, 2); $lvl = LM_LEVELS[(int) $d - 1];
    foreach ($codes as $list) foreach ($list as $s) if ($s['counted']) { $lv[$lvl]['filled']++; $below[] = st_off($s); } }
  foreach (['state_region', 'lga', 'community_cluster'] as $k) $lv[$k]['official'] = false;
  return ['code' => $cc, 'name' => country_name($cc), 'africa' => false, 'levels' => $lv, 'off_list' => [], 'below' => $below];
}
