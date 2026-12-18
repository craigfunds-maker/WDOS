<?php
declare(strict_types=1);
/* v109.71: the global geography and leadership structure (WODDI Global Leadership and Geographical Expansion Framework, 3 Dec 2026).
 *
 *  - Every one of the world's 197 countries (the 193 UN members, the two UN observer states, Kosovo and Taiwan), with its continent and zone.
 *    The Sahrawi Republic is kept too, marked as an African Union member only, so the 55 AU states are all there.
 *  - The same five levels everywhere, the diaspora included: Country, then Region, District, Community Cluster and Chapter, each country
 *    using its own local names for the levels (Nigeria: State, LGA, Ward; Kenya: County, Sub-County, Ward). HQ may change the wording.
 *  - Two seats per network at every unit (a principal and a deputy or assistant), one per network at a chapter.
 *    197 countries x 2 networks x 2 seats = 788 country-level leaders.
 *  - Each seat has one coverage status: vacant, applications, screening, approved, appointed, active, inactive, needs replacement.
 *  - Envoys are a support role and never a level of the hierarchy. */

/* iso2 | name | continent | zone | AU member (1/0) | counted in the 197 (1/0) */
const WORLD_DATA = <<<'TXT'
DZ|Algeria|Africa|North Africa|1|1
AO|Angola|Africa|Southern Africa|1|1
BJ|Benin|Africa|West Africa|1|1
BW|Botswana|Africa|Southern Africa|1|1
BF|Burkina Faso|Africa|West Africa|1|1
BI|Burundi|Africa|Central Africa|1|1
CV|Cabo Verde|Africa|West Africa|1|1
CM|Cameroon|Africa|Central Africa|1|1
CF|Central African Republic|Africa|Central Africa|1|1
TD|Chad|Africa|Central Africa|1|1
KM|Comoros|Africa|East Africa|1|1
CG|Congo|Africa|Central Africa|1|1
CD|DR Congo|Africa|Central Africa|1|1
CI|Côte d'Ivoire|Africa|West Africa|1|1
DJ|Djibouti|Africa|East Africa|1|1
EG|Egypt|Africa|North Africa|1|1
GQ|Equatorial Guinea|Africa|Central Africa|1|1
ER|Eritrea|Africa|East Africa|1|1
SZ|Eswatini|Africa|Southern Africa|1|1
ET|Ethiopia|Africa|East Africa|1|1
GA|Gabon|Africa|Central Africa|1|1
GM|Gambia|Africa|West Africa|1|1
GH|Ghana|Africa|West Africa|1|1
GN|Guinea|Africa|West Africa|1|1
GW|Guinea-Bissau|Africa|West Africa|1|1
KE|Kenya|Africa|East Africa|1|1
LS|Lesotho|Africa|Southern Africa|1|1
LR|Liberia|Africa|West Africa|1|1
LY|Libya|Africa|North Africa|1|1
MG|Madagascar|Africa|East Africa|1|1
MW|Malawi|Africa|Southern Africa|1|1
ML|Mali|Africa|West Africa|1|1
MR|Mauritania|Africa|North Africa|1|1
MU|Mauritius|Africa|East Africa|1|1
MA|Morocco|Africa|North Africa|1|1
MZ|Mozambique|Africa|Southern Africa|1|1
NA|Namibia|Africa|Southern Africa|1|1
NE|Niger|Africa|West Africa|1|1
NG|Nigeria|Africa|West Africa|1|1
RW|Rwanda|Africa|East Africa|1|1
ST|São Tomé and Príncipe|Africa|Central Africa|1|1
SN|Senegal|Africa|West Africa|1|1
SC|Seychelles|Africa|East Africa|1|1
SL|Sierra Leone|Africa|West Africa|1|1
SO|Somalia|Africa|East Africa|1|1
ZA|South Africa|Africa|Southern Africa|1|1
SS|South Sudan|Africa|East Africa|1|1
SD|Sudan|Africa|East Africa|1|1
TZ|Tanzania|Africa|East Africa|1|1
TG|Togo|Africa|West Africa|1|1
TN|Tunisia|Africa|North Africa|1|1
UG|Uganda|Africa|East Africa|1|1
ZM|Zambia|Africa|Southern Africa|1|1
ZW|Zimbabwe|Africa|Southern Africa|1|1
EH|Sahrawi Republic|Africa|North Africa|1|0
AL|Albania|Europe|Southern Europe|0|1
AD|Andorra|Europe|Southern Europe|0|1
AT|Austria|Europe|Western Europe|0|1
BY|Belarus|Europe|Eastern Europe|0|1
BE|Belgium|Europe|Western Europe|0|1
BA|Bosnia and Herzegovina|Europe|Southern Europe|0|1
BG|Bulgaria|Europe|Eastern Europe|0|1
HR|Croatia|Europe|Southern Europe|0|1
CY|Cyprus|Europe|Southern Europe|0|1
CZ|Czechia|Europe|Eastern Europe|0|1
DK|Denmark|Europe|Northern Europe|0|1
EE|Estonia|Europe|Northern Europe|0|1
FI|Finland|Europe|Northern Europe|0|1
FR|France|Europe|Western Europe|0|1
DE|Germany|Europe|Western Europe|0|1
GR|Greece|Europe|Southern Europe|0|1
HU|Hungary|Europe|Eastern Europe|0|1
IS|Iceland|Europe|Northern Europe|0|1
IE|Ireland|Europe|Northern Europe|0|1
IT|Italy|Europe|Southern Europe|0|1
XK|Kosovo|Europe|Southern Europe|0|1
LV|Latvia|Europe|Northern Europe|0|1
LI|Liechtenstein|Europe|Western Europe|0|1
LT|Lithuania|Europe|Northern Europe|0|1
LU|Luxembourg|Europe|Western Europe|0|1
MT|Malta|Europe|Southern Europe|0|1
MD|Moldova|Europe|Eastern Europe|0|1
MC|Monaco|Europe|Western Europe|0|1
ME|Montenegro|Europe|Southern Europe|0|1
NL|Netherlands|Europe|Western Europe|0|1
MK|North Macedonia|Europe|Southern Europe|0|1
NO|Norway|Europe|Northern Europe|0|1
PL|Poland|Europe|Eastern Europe|0|1
PT|Portugal|Europe|Southern Europe|0|1
RO|Romania|Europe|Eastern Europe|0|1
RU|Russia|Europe|Eastern Europe|0|1
SM|San Marino|Europe|Southern Europe|0|1
RS|Serbia|Europe|Southern Europe|0|1
SK|Slovakia|Europe|Eastern Europe|0|1
SI|Slovenia|Europe|Southern Europe|0|1
ES|Spain|Europe|Southern Europe|0|1
SE|Sweden|Europe|Northern Europe|0|1
CH|Switzerland|Europe|Western Europe|0|1
UA|Ukraine|Europe|Eastern Europe|0|1
GB|United Kingdom|Europe|Northern Europe|0|1
VA|Vatican City|Europe|Southern Europe|0|1
AF|Afghanistan|Asia|Southern Asia|0|1
AM|Armenia|Asia|Western Asia|0|1
AZ|Azerbaijan|Asia|Western Asia|0|1
BH|Bahrain|Asia|Western Asia|0|1
BD|Bangladesh|Asia|Southern Asia|0|1
BT|Bhutan|Asia|Southern Asia|0|1
BN|Brunei|Asia|South-Eastern Asia|0|1
KH|Cambodia|Asia|South-Eastern Asia|0|1
CN|China|Asia|Eastern Asia|0|1
GE|Georgia|Asia|Western Asia|0|1
IN|India|Asia|Southern Asia|0|1
ID|Indonesia|Asia|South-Eastern Asia|0|1
IR|Iran|Asia|Southern Asia|0|1
IQ|Iraq|Asia|Western Asia|0|1
IL|Israel|Asia|Western Asia|0|1
JP|Japan|Asia|Eastern Asia|0|1
JO|Jordan|Asia|Western Asia|0|1
KZ|Kazakhstan|Asia|Central Asia|0|1
KW|Kuwait|Asia|Western Asia|0|1
KG|Kyrgyzstan|Asia|Central Asia|0|1
LA|Laos|Asia|South-Eastern Asia|0|1
LB|Lebanon|Asia|Western Asia|0|1
MY|Malaysia|Asia|South-Eastern Asia|0|1
MV|Maldives|Asia|Southern Asia|0|1
MN|Mongolia|Asia|Eastern Asia|0|1
MM|Myanmar|Asia|South-Eastern Asia|0|1
NP|Nepal|Asia|Southern Asia|0|1
KP|North Korea|Asia|Eastern Asia|0|1
OM|Oman|Asia|Western Asia|0|1
PK|Pakistan|Asia|Southern Asia|0|1
PS|Palestine|Asia|Western Asia|0|1
PH|Philippines|Asia|South-Eastern Asia|0|1
QA|Qatar|Asia|Western Asia|0|1
SA|Saudi Arabia|Asia|Western Asia|0|1
SG|Singapore|Asia|South-Eastern Asia|0|1
KR|South Korea|Asia|Eastern Asia|0|1
LK|Sri Lanka|Asia|Southern Asia|0|1
SY|Syria|Asia|Western Asia|0|1
TW|Taiwan|Asia|Eastern Asia|0|1
TJ|Tajikistan|Asia|Central Asia|0|1
TH|Thailand|Asia|South-Eastern Asia|0|1
TL|Timor-Leste|Asia|South-Eastern Asia|0|1
TR|Türkiye|Asia|Western Asia|0|1
TM|Turkmenistan|Asia|Central Asia|0|1
AE|United Arab Emirates|Asia|Western Asia|0|1
UZ|Uzbekistan|Asia|Central Asia|0|1
VN|Vietnam|Asia|South-Eastern Asia|0|1
YE|Yemen|Asia|Western Asia|0|1
AG|Antigua and Barbuda|Americas|Caribbean|0|1
AR|Argentina|Americas|South America|0|1
BS|Bahamas|Americas|Caribbean|0|1
BB|Barbados|Americas|Caribbean|0|1
BZ|Belize|Americas|Central America|0|1
BO|Bolivia|Americas|South America|0|1
BR|Brazil|Americas|South America|0|1
CA|Canada|Americas|North America|0|1
CL|Chile|Americas|South America|0|1
CO|Colombia|Americas|South America|0|1
CR|Costa Rica|Americas|Central America|0|1
CU|Cuba|Americas|Caribbean|0|1
DM|Dominica|Americas|Caribbean|0|1
DO|Dominican Republic|Americas|Caribbean|0|1
EC|Ecuador|Americas|South America|0|1
SV|El Salvador|Americas|Central America|0|1
GD|Grenada|Americas|Caribbean|0|1
GT|Guatemala|Americas|Central America|0|1
GY|Guyana|Americas|South America|0|1
HT|Haiti|Americas|Caribbean|0|1
HN|Honduras|Americas|Central America|0|1
JM|Jamaica|Americas|Caribbean|0|1
MX|Mexico|Americas|North America|0|1
NI|Nicaragua|Americas|Central America|0|1
PA|Panama|Americas|Central America|0|1
PY|Paraguay|Americas|South America|0|1
PE|Peru|Americas|South America|0|1
KN|Saint Kitts and Nevis|Americas|Caribbean|0|1
LC|Saint Lucia|Americas|Caribbean|0|1
VC|Saint Vincent and the Grenadines|Americas|Caribbean|0|1
SR|Suriname|Americas|South America|0|1
TT|Trinidad and Tobago|Americas|Caribbean|0|1
US|United States|Americas|North America|0|1
UY|Uruguay|Americas|South America|0|1
VE|Venezuela|Americas|South America|0|1
AU|Australia|Oceania|Australia and New Zealand|0|1
FJ|Fiji|Oceania|Melanesia|0|1
KI|Kiribati|Oceania|Micronesia|0|1
MH|Marshall Islands|Oceania|Micronesia|0|1
FM|Micronesia|Oceania|Micronesia|0|1
NR|Nauru|Oceania|Micronesia|0|1
NZ|New Zealand|Oceania|Australia and New Zealand|0|1
PW|Palau|Oceania|Micronesia|0|1
PG|Papua New Guinea|Oceania|Melanesia|0|1
WS|Samoa|Oceania|Polynesia|0|1
SB|Solomon Islands|Oceania|Melanesia|0|1
TO|Tonga|Oceania|Polynesia|0|1
TV|Tuvalu|Oceania|Polynesia|0|1
VU|Vanuatu|Oceania|Melanesia|0|1
TXT;

/* The local names of the levels below the country: [region, district, community cluster]. Countries not listed use the general names. */
/* The local names of the levels below the country: [region, district, community cluster]. The countries in the Global Framework of
   3 Dec 2026 use its tables (Africa section 4, diaspora section 5); the others use WDOS's proposed names until HQ approves their own. */
const WORLD_LEVEL_FRAMEWORK = [
  'NG' => ['State/FCT', 'LGA/Area Council', 'Ward'], 'GH' => ['Region', 'Metropolitan/Municipal/District', 'Electoral area/community'], 'KE' => ['County', 'Sub-county', 'Ward/community'],
  'ZA' => ['Province', 'Local/Metropolitan Municipality', 'Ward'], 'UG' => ['WODDI Region', 'District', 'Sub-county/community cluster'], 'RW' => ['Province/City of Kigali', 'District', 'Sector/community cluster'],
  'TZ' => ['Region', 'District', 'Ward'], 'CM' => ['Region', 'Division', 'Subdivision/community cluster'], 'SN' => ['Region', 'Department', 'Commune/community cluster'],
  'CI' => ['Region', 'Department', 'Sub-prefecture/community'], 'LR' => ['County', 'District', 'Community cluster'], 'SL' => ['Province/Western Area', 'District', 'Chiefdom/ward'],
  'ZM' => ['Province', 'District', 'Ward'], 'ZW' => ['Province', 'District', 'Ward'], 'BW' => ['District/Approved Region', 'Sub-district', 'Village/community cluster'],
  'ET' => ['Regional State', 'Zone', 'Woreda/community cluster'], 'EG' => ['Governorate', 'District', 'Village/neighbourhood'], 'MA' => ['Region', 'Province/Prefecture', 'Commune'],
  'AO' => ['Province', 'Municipality', 'Community cluster'], 'MZ' => ['Province', 'District', 'Administrative post/community'], 'CD' => ['Province', 'Territory/City', 'Commune/community cluster'],
  'MW' => ['Region', 'District', 'Traditional authority/community cluster'], 'NA' => ['Region', 'Constituency', 'Community cluster'],
  'US' => ['State', 'County/Borough', 'Town/neighbourhood cluster'], 'CA' => ['Province/Territory', 'Municipality/Regional district', 'Local community'], 'MX' => ['State', 'Municipality', 'Locality/neighbourhood'],
  'GB' => ['Approved WODDI Region', 'Borough/Local authority area', 'Ward/community'], 'FR' => ['Region', 'Department', 'Commune/community cluster'], 'DE' => ['Federal State', 'District/Independent city', 'Municipality/community'],
  'IT' => ['Region', 'Province/Metropolitan city', 'Municipality'], 'ES' => ['Autonomous Community', 'Province', 'Municipality'], 'NL' => ['Province', 'Municipality', 'Neighbourhood'],
  'BE' => ['Region', 'Province or approved district', 'Municipality/community'], 'CH' => ['Canton', 'District or approved area', 'Municipality'], 'SE' => ['County', 'Municipality', 'Community cluster'],
  'IE' => ['County/Approved Region', 'Local district', 'Town/community'], 'PT' => ['Approved Region/District', 'Municipality', 'Parish/community'], 'NO' => ['County', 'Municipality', 'Community cluster'],
  'AE' => ['Emirate', 'City/District', 'Neighbourhood'], 'SA' => ['Province/Region', 'Governorate', 'District/community'], 'QA' => ['Approved WODDI Region', 'Municipality', 'Zone/community'],
  'OM' => ['Governorate', 'Wilayat', 'Community cluster'], 'BH' => ['Governorate', 'Approved WODDI District', 'Community cluster'], 'KW' => ['Governorate', 'Area/District', 'Neighbourhood'],
  'IN' => ['State/Union Territory', 'District', 'Block/Community cluster'], 'CN' => ['Province/Region/Municipality', 'Prefecture/District', 'Local community'], 'JP' => ['Prefecture', 'Municipality', 'Neighbourhood'],
  'MY' => ['State/Federal Territory', 'District', 'Community cluster'], 'SG' => ['Approved WODDI Region', 'Planning area', 'Neighbourhood'], 'PH' => ['Region', 'Province/Approved district', 'Barangay/community cluster'],
  'ID' => ['Province', 'Regency/City', 'Community cluster'], 'KR' => ['Province/Metropolitan city', 'City/District', 'Neighbourhood'], 'PK' => ['Province/Territory', 'District', 'Community cluster'],
  'AU' => ['State/Territory', 'Local Government Area', 'Suburb/community'], 'NZ' => ['Region', 'Territorial authority area', 'Local community'], 'FJ' => ['Division', 'Province', 'Village/community cluster'],
  'BR' => ['State', 'Municipality', 'Neighbourhood'], 'AR' => ['Province', 'Department/Partido', 'Local community'], 'CO' => ['Department', 'Municipality', 'Neighbourhood'],
  'CL' => ['Region', 'Province/Approved district', 'Commune'], 'PE' => ['Region', 'Province', 'District/community cluster'], 'JM' => ['Parish', 'Approved WODDI District', 'Community'],
  'TT' => ['Approved WODDI Region', 'Municipal area', 'Community'], 'BB' => ['Parish/Approved Region', 'Approved WODDI District', 'Community'],
];
const WORLD_LEVEL_PROPOSED = [
  'DZ' => ['Province', 'District', 'Commune'], 'BJ' => ['Department', 'Commune', 'Arrondissement'], 'TG' => ['Region', 'Prefecture', 'Canton'], 'BF' => ['Region', 'Province', 'Department'],
  'ML' => ['Region', 'Cercle', 'Commune'], 'NE' => ['Region', 'Department', 'Commune'], 'MG' => ['Region', 'District', 'Commune'], 'GM' => ['Region', 'District', 'Ward'],
  'SD' => ['State', 'Locality', 'Community cluster'], 'SS' => ['State', 'County', 'Payam'], 'SO' => ['State', 'Region', 'District'], 'AT' => ['State', 'District', 'Municipality'], 'TR' => ['Province', 'District', 'Neighbourhood cluster'],
];
const WORLD_LEVEL_NAMES = WORLD_LEVEL_FRAMEWORK + WORLD_LEVEL_PROPOSED;
const WORLD_LEVELS = ['state_region' => 0, 'lga' => 1, 'community_cluster' => 2];
const COVERAGE_STATUS = ['vacant' => 'Vacant', 'applications' => 'Applications', 'screening' => 'Screening', 'approved' => 'Approved', 'appointed' => 'Appointed', 'active' => 'Active', 'inactive' => 'Inactive', 'needs_replacement' => 'Needs replacement'];
/* The nine steps of leadership recruitment (Global Framework, section 6). Each coverage status sits at one step. */
const RECRUIT_STEPS = [
  1 => 'Vacancy created automatically in WDOS', 2 => 'Vacancy published and referrals invited', 3 => 'Application received in WDOS', 4 => 'Screening: activation tasks and evidence',
  5 => 'HQ verification and approval', 6 => 'Appointment and appointment letter', 7 => 'Acceptance and onboarding', 8 => 'Active service, reporting and tasks', 9 => 'Review, renewal or replacement'];
const COVERAGE_STEP = ['vacant' => 2, 'applications' => 3, 'screening' => 4, 'approved' => 5, 'appointed' => 7, 'active' => 8, 'inactive' => 9, 'needs_replacement' => 9];

/** Every country, keyed by its code. */
function world_all(): array {
  static $all = null; if ($all !== null) return $all; $all = [];
  foreach (explode("\n", trim(WORLD_DATA)) as $line) { [$cc, $name, $cont, $zone, $au, $w] = explode('|', trim($line)); $all[$cc] = ['code' => $cc, 'name' => $name, 'continent' => $cont, 'zone' => $zone, 'au' => $au === '1', 'world' => $w === '1', 'africa' => $cont === 'Africa']; }
  return $all;
}
/** The 197 countries of the world (the AU-only entry is left out). */
function world_197(): array { return array_values(array_filter(world_all(), fn($c) => $c['world'])); }
function world_au(): array { return array_values(array_filter(world_all(), fn($c) => $c['au'])); }
/** The five level names of one country: HQ's own wording first, then the country's default, then the general names. */
function world_level_names(string $cc): array {
  static $own = null;
  if ($own === null) { $own = []; try { foreach (rows('SELECT country_code, level, label FROM world_level_names') as $r) $own[$r['country_code']][$r['level']] = $r['label']; } catch (PDOException $e) { /* before migration 063 */ } }
  $base = WORLD_LEVEL_NAMES[$cc] ?? ['Region', 'District', 'Community Cluster'];
  $out = ['country' => 'Country']; foreach (WORLD_LEVELS as $lvl => $i) $out[$lvl] = $own[$cc][$lvl] ?? $base[$i]; $out['chapter'] = 'Chapter';
  return $out;
}
/** Where a country's level names come from: HQ's own approval, the Global Framework's tables, or WDOS's proposal awaiting HQ. */
function world_level_source(string $cc): string {
  try { if (val('SELECT 1 FROM world_level_names WHERE country_code=? LIMIT 1', [$cc])) return 'hq'; } catch (PDOException $e) { /* before 063 */ }
  return isset(WORLD_LEVEL_FRAMEWORK[$cc]) ? 'framework' : 'proposed';
}
/** Make sure a country exists as a country unit, so leaders, chapters and members can be placed in it. Returns its unit id. */
function world_ensure_country(string $cc): int {
  $id = (int) val("SELECT id FROM org_units WHERE level='country' AND country_code=?", [$cc]); if ($id) return $id;
  $c = world_all()[$cc] ?? null; if (!$c) return 0;
  $hq = (int) val("SELECT id FROM org_units WHERE level='hq' ORDER BY id LIMIT 1");
  $id = ins('INSERT INTO org_units (parent_id,level,name,country_code) VALUES (?,?,?,?)', [$hq ?: null, 'country', $c['name'], $cc]);
  try { $path = (string) val('SELECT path FROM org_units WHERE id=?', [$hq]); q('UPDATE org_units SET path=? WHERE id=?', [($path !== '' ? $path : '/' . $hq . '/') . $id . '/', $id]); } catch (PDOException $e) { /* a tree without paths */ }
  return $id;
}


/** v109.73: the ONE definition of "a country WODDI is in", used by the dashboard tile, the global structure, the executive summary and
 *  the assistant alike: an official WGMN or WNNN leader serving there, or an active WODDI Envoy (Azeez, 2 Dec 2026). Code => counts. */
function presence_countries(): array {
  static $c = null; if ($c !== null) return $c; $c = [];
  $base = "FROM seats s JOIN users u ON u.id=s.user_id JOIN positions p ON p.code=s.position_code JOIN org_units o ON o.id=s.org_unit_id WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0";
  foreach (rows("SELECT o.country_code code, s.network, COUNT(DISTINCT s.user_id) n $base AND o.country_code<>'' GROUP BY o.country_code, s.network") as $r) $c[(string) $r['code']][$r['network']] = (int) $r['n'];
  try { foreach (rows("SELECT COALESCE(e.country_code,u.country_code) code, COUNT(*) n FROM users u LEFT JOIN envoys e ON e.user_id=u.id WHERE u.role='envoy' AND u.status='active' AND u.is_demo=0 AND COALESCE(e.country_code,u.country_code)<>'' GROUP BY code") as $r) $c[(string) $r['code']]['envoys'] = (int) $r['n']; } catch (PDOException $e) { /* no envoys table */ }
  unset($c['']); return $c;
}

/** v109.112: the countries of each network, kept apart (the Founder, 16 Dec 2026). A country counts for a network when one of that network's
 *  official leaders serves there; the WODDI total also counts a country where only a WODDI Envoy lives. Worked out from the same seats as
 *  presence_countries(), so the network figures and the total always agree: total = both + WGMN only + WNNN only + Envoys only. */
function network_presence(): array {
  $g = ['both' => [], 'WGMN_only' => [], 'WNNN_only' => [], 'envoys_only' => []];
  foreach (presence_countries() as $cc => $v) {
    $w = ($v['WGMN'] ?? 0) > 0; $n = ($v['WNNN'] ?? 0) > 0; $cc = (string) $cc;
    $g[$w && $n ? 'both' : ($w ? 'WGMN_only' : ($n ? 'WNNN_only' : 'envoys_only'))][] = $cc;
  }
  $names = function (array $codes): array { $o = array_map(fn($c) => country_name($c), $codes); sort($o); return $o; };
  return ['total' => array_sum(array_map('count', $g)), 'WGMN' => count($g['both']) + count($g['WGMN_only']), 'WNNN' => count($g['both']) + count($g['WNNN_only']),
    'both' => count($g['both']), 'WGMN_only' => count($g['WGMN_only']), 'WNNN_only' => count($g['WNNN_only']), 'envoys_only' => count($g['envoys_only']),
    'codes' => $g, 'names' => array_map($names, $g),
    'rule' => 'A country counts for WGMN or WNNN when an official leader of that network serves there. Countries with both networks count once in the WODDI total, which also includes a country where only a WODDI Envoy lives.'];
}

/* ---- coverage of the country-level seats ------------------------------------------------------------------------ */
/** The status of every country-level seat in the world: 197 countries x 2 networks x 2 seats. Worked out from the seats, activations and referrals. */
function world_country_seats(): array {
  $serving = []; $cut = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
  foreach (rows("SELECT s.id, s.user_id, s.position_code, s.network, s.status, s.acceptance, ou.country_code, u.first_name, u.last_name, u.last_seen_at
                 FROM seats s JOIN org_units ou ON ou.id=s.org_unit_id JOIN users u ON u.id=s.user_id
                 WHERE s.ends_at IS NULL AND s.dashboard_hidden=0 AND u.status='active' AND s.position_code IN ('country_rep','deputy_country_rep')") as $s) $serving[$s['country_code'] . '|' . $s['network'] . '|' . $s['position_code']][] = $s;
  $pipe = [];
  foreach (rows("SELECT a.id, a.status, a.outcome, a.network, a.position_code, ou.country_code FROM activations a JOIN org_units ou ON ou.id=a.org_unit_id
                 WHERE a.position_code IN ('country_rep','deputy_country_rep') AND NOT (a.status='completed' AND a.outcome<>'selected')") as $a) {
    $k = $a['country_code'] . '|' . $a['network'] . '|' . $a['position_code'];
    $st = $a['status'] === 'completed' ? 'approved' : (val("SELECT 1 FROM activation_tasks WHERE activation_id=? AND status IN ('submitted','verified') LIMIT 1", [(int) $a['id']]) ? 'screening' : 'applications');
    $rank = ['applications' => 1, 'screening' => 2, 'approved' => 3]; if (!isset($pipe[$k]) || $rank[$st] > $rank[$pipe[$k]]) $pipe[$k] = $st;
  }
  $ended = []; foreach (rows("SELECT ou.country_code, s.network, s.position_code FROM seats s JOIN org_units ou ON ou.id=s.org_unit_id WHERE s.ends_at IS NOT NULL AND s.ends_at>=? AND s.position_code IN ('country_rep','deputy_country_rep')", [gmdate('Y-m-d H:i:s', time() - 90 * 86400)]) as $e) $ended[$e['country_code'] . '|' . $e['network'] . '|' . $e['position_code']] = true;
  $out = [];
  foreach (world_197() as $c) foreach (['WGMN', 'WNNN'] as $net) foreach (['country_rep', 'deputy_country_rep'] as $pos) {
    $k = $c['code'] . '|' . $net . '|' . $pos; $s = $serving[$k][0] ?? null;
    if ($s) $st = in_array($s['status'], ['suspended', 'on_leave'], true) || ($s['acceptance'] ?? '') === 'declined' ? 'needs_replacement' : (($s['acceptance'] ?? '') === 'pending' ? 'appointed' : ($s['last_seen_at'] && $s['last_seen_at'] >= $cut ? 'active' : 'inactive'));
    else $st = $pipe[$k] ?? (isset($ended[$k]) ? 'needs_replacement' : 'vacant');
    $out[] = ['cc' => $c['code'], 'network' => $net, 'position' => $pos, 'title' => lm_title($pos, $net, $c['code']), 'status' => $st, 'step' => COVERAGE_STEP[$st],
      'holder' => $s ? ['id' => (int) $s['user_id'], 'name' => trim($s['first_name'] . ' ' . $s['last_name'])] : null];
  }
  return $out;
}
/** The world at a glance: every country with its continent, zone, level names, the four country seats per network, and what lies below it. */
function world_structure(): array {
  $seats = world_country_seats(); $by = []; foreach ($seats as $s) $by[$s['cc']][] = $s;
  $below = []; foreach (rows("SELECT ou.country_code cc, s.network, COUNT(DISTINCT s.user_id) n FROM seats s JOIN users u ON u.id=s.user_id JOIN org_units ou ON ou.id=s.org_unit_id JOIN positions p ON p.code=s.position_code WHERE s.ends_at IS NULL AND s.dashboard_hidden=0 AND u.status='active' AND p.level<>'country' GROUP BY ou.country_code, s.network") as $r) $below[$r['cc']][$r['network']] = (int) $r['n'];
  $chap = []; foreach (rows("SELECT country_code cc, COUNT(*) n, COALESCE(SUM(members),0) m FROM chapters WHERE status NOT IN ('merged','closed') GROUP BY country_code") as $r) $chap[$r['cc']] = ['chapters' => (int) $r['n'], 'members' => (int) $r['m']];
  $mem = []; foreach (rows("SELECT country_code cc, COUNT(*) n FROM users WHERE status='active' AND country_code IS NOT NULL AND country_code<>'' GROUP BY country_code") as $r) $mem[$r['cc']] = (int) $r['n'];
  $countries = []; $tot = array_fill_keys(array_keys(COVERAGE_STATUS), 0);
  foreach (world_197() as $c) {
    $list = $by[$c['code']] ?? []; $cnt = array_fill_keys(array_keys(COVERAGE_STATUS), 0); foreach ($list as $s) { $cnt[$s['status']]++; $tot[$s['status']]++; }
    $filled = $cnt['appointed'] + $cnt['active'] + $cnt['inactive'];
    $countries[] = $c + ['levels' => world_level_names($c['code']), 'levels_source' => world_level_source($c['code']), 'seats' => $list, 'counts' => $cnt, 'filled' => $filled, 'of' => 4,
      'leaders_below' => ($below[$c['code']]['WGMN'] ?? 0) + ($below[$c['code']]['WNNN'] ?? 0), 'chapters' => $chap[$c['code']]['chapters'] ?? 0, 'members' => $mem[$c['code']] ?? 0,
      'present' => isset(presence_countries()[$c['code']]), 'members_only' => !isset(presence_countries()[$c['code']]) && isset($mem[$c['code']])];
  }
  $filledAll = $tot['appointed'] + $tot['active'] + $tot['inactive'];
  $au = array_values(array_filter($countries, fn($c) => $c['au']));
  return ['countries' => $countries, 'statuses' => COVERAGE_STATUS, 'steps' => RECRUIT_STEPS, 'status_step' => COVERAGE_STEP,
    'totals' => ['countries' => count($countries), 'present' => count(array_filter($countries, fn($c) => $c['present'])), 'members_only' => count(array_filter($countries, fn($c) => $c['members_only'])),
      'present_rule' => 'A country counts when an official WGMN or WNNN leader serves there or a WODDI Envoy lives there (the same rule as the dashboard tile).', 'seats' => count($seats), 'filled' => $filledAll, 'by_status' => $tot,
      'au_states' => count(world_au()), 'au_present' => count(array_filter($au, fn($c) => $c['present'])), 'au_seats' => count($au) * 4, 'au_filled' => array_sum(array_column($au, 'filled')),
      'continents' => array_count_values(array_column($countries, 'continent'))]];
}
/** One country drilled down: the four levels below it with the local names, each place with its seats (2 + 2 per unit, 1 + 1 per chapter). */
function world_drill(string $cc, array $path): array {
  $c = world_all()[$cc] ?? null; if (!$c) fail(404, 'That country is not in the world list.', 'not_found');
  $names = world_level_names($cc); $n = ['cc' => $cc, 'state' => (string) ($path['state'] ?? ''), 'lga' => (string) ($path['lga'] ?? ''), 'comm' => (string) ($path['comm'] ?? ''), 'chapter' => 0];
  $d = lm_depth($n); $level = LM_LEVELS[$d] ?? 'chapter'; $nets = ['WGMN', 'WNNN'];
  $seatsHere = function (array $place) use ($nets) {
    $o = []; $dd = lm_depth($place); $lvl = LM_LEVELS[$dd - 1];
    foreach ($nets as $net) foreach (LM_SEATS[$lvl] as $pos) {
      $s = null; foreach (lm_seats() as $x) if (empty($x['hidden']) && $x['network'] === $net && $x['depth'] === $dd && lm_same($x['place'], $place) && (LM_ALIAS[$x['position_code']] ?? $x['position_code']) === $pos) { $s = $x; break; }
      $o[] = ['network' => $net, 'position' => $pos, 'title' => lm_title($pos, $net, $place['cc']), 'holder' => $s ? trim($s['person']['first_name'] . ' ' . $s['person']['last_name']) : null, 'status' => $s ? ($s['status'] === 'suspended' ? 'needs_replacement' : 'active') : 'vacant'];
    }
    return $o;
  };
  $children = [];
  // one place, one row: a spelling WDOS also holds for the same place (FCT (Abuja) for the Federal Capital Territory) is not counted twice
  $childNames = lm_child_names($n, $nets); $keys = array_flip(array_map('lm_k', $childNames));
  $childNames = array_values(array_filter($childNames, fn($x) => !(in_array(lm_k($x), ['fct', 'fct(abuja)', 'fctabuja', 'abuja', 'federalcapitalterritoryabuja'], true) && isset($keys['federalcapitalterritory']))));
  if ($d < 4) foreach ($childNames as $name) {
    $child = $n; $child[['state', 'lga', 'comm'][$d - 1] ?? 'comm'] = $name;
    $seats = $seatsHere($child); $children[] = ['name' => $name, 'filled' => count(array_filter($seats, fn($s) => $s['holder'])), 'seats' => count($seats), 'vacant' => count(array_filter($seats, fn($s) => !$s['holder']))];
  }
  $chapters = $d === 4 ? array_map(fn($x) => ['id' => (int) $x['id'], 'name' => $x['name'], 'network' => $x['network'], 'members' => (int) $x['members'], 'status' => $x['status'],
    'leader' => (string) val("SELECT CONCAT(u.first_name,' ',u.last_name) FROM seats s JOIN users u ON u.id=s.user_id WHERE s.chapter_id=? AND s.ends_at IS NULL AND s.position_code='chapter_lead' LIMIT 1", [(int) $x['id']])], lm_chapters($n, $nets)) : [];
  return ['country' => $c + ['levels' => $names, 'levels_source' => world_level_source($cc)], 'path' => ['state' => $n['state'], 'lga' => $n['lga'], 'comm' => $n['comm']], 'depth' => $d, 'level' => $level, 'level_name' => $names[$level] ?? 'Chapter',
    'here' => $seatsHere($n), 'here_name' => lm_place_name($n), 'children' => $children, 'chapters' => $chapters,
    'note' => !$children && $d < 4 ? 'WDOS has no official list of ' . strtolower($names[$level]) . 's for this place yet. Each one appears here as soon as a member, a leader or a chapter is recorded in it, and HQ can add them.' : ''];
}
