<?php
declare(strict_types=1);
/* v109.122 (Azeez, 18 Dec 2026): the WDOS demo. HQ staff test every WDOS feature as a volunteer would, without involving or
 * affecting the volunteer leaders:
 *  - A demo country, "WODDI Demo Country" (code ZZ, a code no real country will ever have), with a demo state, district, ward
 *    and a WGMN and a WNNN demo chapter. It is not in the 197 countries, so no figure, map or report built on them includes it,
 *    and it is never offered to people registering.
 *  - Demo accounts (Ayo, Azeez, Mfon, the Founder, Prince, Chibuzor and any others HQ adds), each with a demo designation: a real
 *    WDOS position (WGMN or WNNN, country to chapter), WODDI Envoy, or ordinary member, in the demo country. They are ordinary
 *    WDOS accounts in every other way, so what they see and receive is exactly what a volunteer sees: appointment, onboarding,
 *    dashboards, tasks, reports, messages, meetings, WDOS Live, documents, announcements, notifications.
 *  - Their seats are marked "not counted" and the accounts "demo", so the HQ dashboard, the reports, the AI summaries, the seat
 *    tracker and the leadership figures never include them.
 *  - Their email goes to the address HQ sets for each one (marked [WDOS demo]), or nowhere.
 *  - HQ opens any demo dashboard with one tap ("Back to HQ" returns), or sets a password to sign in on a phone.
 *  - Any demo account can be reset (made fresh) or deleted with everything it did, and the whole demo can be deleted. */

const DEMO_CC = 'ZZ';
const DEMO_COUNTRY = 'WODDI Demo Country';
const DEMO_STATE = 'Demo State';
const DEMO_LGA = 'Demo District';
const DEMO_WARD = 'Demo Ward';
const DEMO_DOMAIN = 'wdos-demo.test';
/** The six HQ testers Azeez named, each in a different seat so together they cover the dashboards (any can be changed). */
const DEMO_PEOPLE = [
  ['Founder', 'founder', 'leader', 'country_rep', 'WGMN'],
  ['Azeez', 'azeez', 'leader', 'country_rep', 'WNNN'],
  ['Mfon', 'mfon', 'leader', 'state_coordinator', 'WGMN'],
  ['Ayo', 'ayo', 'leader', 'district_coordinator', 'WGMN'],
  ['Chibuzor', 'chibuzor', 'leader', 'chapter_lead', 'WNNN'],
  ['Prince', 'prince', 'envoy', '', 'WGMN'],
];
/** Every column that holds the person a row belongs to, was made by, sent by or is about: what deleting a demo person removes. */
const DEMO_PERSON_COLUMNS = ['user_id', 'owner_id', 'sender_id', 'host_id', 'from_id', 'to_id', 'actor_id', 'author_id', 'subject_id', 'referrer_id', 'recipient_id', 'envoy_id', 'target_id',
  'accepted_user_id', 'about_user_id', 'assignee_id', 'reviewer_id', 'candidate_id', 'member_id', 'leader_id', 'person_id', 'referred_id'];

function is_demo_user(?array $u): bool { return $u !== null && (int) ($u['is_demo'] ?? 0) === 1; }
function demo_is_cc(?string $cc): bool { return strtoupper((string) $cc) === DEMO_CC; }
/** Added to the signed-in person: is this a demo account, and can she go back to her HQ account. */
function demo_brief(array $u): array {
  return is_demo_user($u) ? ['is_demo' => true, 'demo_back' => ($_COOKIE['wdos_back'] ?? '') !== ''] : ['is_demo' => false];
}
/** Email to a demo address goes to the address HQ chose for that account, or nowhere. null: not a demo address. */
function demo_mail_target(string $to): ?string {
  if (!str_ends_with(strtolower($to), '@' . DEMO_DOMAIN)) return null;
  try { $fw = (string) (val('SELECT demo_mail_to FROM users WHERE email=? AND is_demo=1', [strtolower($to)]) ?? ''); } catch (PDOException $e) { return ''; }
  return filter_var($fw, FILTER_VALIDATE_EMAIL) ? $fw : '';
}

/** The demo country, state and chapters, made once. Returns [countryUnitId, stateUnitId]. */
function demo_place(int $byId): array {
  $c = (int) val("SELECT id FROM org_units WHERE level='country' AND country_code=?", [DEMO_CC]);
  if (!$c) { $c = ins("INSERT INTO org_units (parent_id,level,name,country_code,path) VALUES (1,'country',?,?,'')", [DEMO_COUNTRY, DEMO_CC]); q('UPDATE org_units SET path=? WHERE id=?', ['/1/' . $c . '/', $c]); }
  $s = (int) val("SELECT id FROM org_units WHERE parent_id=? AND level='state_region' AND name=?", [$c, DEMO_STATE]);
  if (!$s) { $s = ins("INSERT INTO org_units (parent_id,level,name,country_code,path) VALUES (?,'state_region',?,?,'')", [$c, DEMO_STATE, DEMO_CC]); q('UPDATE org_units SET path=? WHERE id=?', ['/1/' . $c . '/' . $s . '/', $s]); }
  foreach (['WGMN', 'WNNN'] as $net) if (!val('SELECT 1 FROM chapters WHERE network=? AND country_code=?', [$net, DEMO_CC])) chapter_create($net, DEMO_CC, DEMO_STATE, DEMO_LGA, DEMO_WARD, $byId);
  return [$c, $s];
}
function demo_chapter(string $net): int { return (int) val("SELECT id FROM chapters WHERE network=? AND country_code=? ORDER BY id LIMIT 1", [$net, DEMO_CC]); }
function demo_pw(int $n = 10): string { $a = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789'; $s = ''; for ($i = 0; $i < $n; $i++) $s .= $a[random_int(0, strlen($a) - 1)]; return $s; }

/** Make one demo account (without its designation). */
function demo_create(string $first, string $slug, string $net, int $byId): int {
  $slug = preg_replace('/[^a-z0-9]+/', '', strtolower($slug)) ?: 'tester';
  $email = $slug . '@' . DEMO_DOMAIN; $n = 1; while (val('SELECT 1 FROM users WHERE email=?', [$email])) $email = $slug . (++$n) . '@' . DEMO_DOMAIN;
  [, $s] = demo_place($byId);
  $dob = $net === 'WNNN' ? '2001-06-15' : '1985-06-15';
  $id = ins("INSERT INTO users (email,first_name,last_name,phone,dob,network,country_code,org_unit_id,state_region,lga,community,role,status,signup_method,lang,created_at,is_demo,designation)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,'member','active','demo','en',?,1,'')", [$email, mb_substr($first, 0, 80), 'Demo', '+000' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT), $dob, $net, DEMO_CC, $s, DEMO_STATE, DEMO_LGA, DEMO_WARD, now()]);
  q('UPDATE users SET member_no=? WHERE id=?', [sprintf('%s-ZZ-DEMO-%04d', $net, $id), $id]);
  return $id;
}
/** Give a demo account its demo designation: a leadership seat, WODDI Envoy, or an ordinary member. */
function demo_set_role(int $uid, string $kind, string $position, string $net, int $byId): string {
  $u = row('SELECT * FROM users WHERE id=? AND is_demo=1', [$uid]); if (!$u) fail(404, 'That demo account was not found.', 'not_found');
  if (!in_array($net, ['WGMN', 'WNNN'], true)) $net = (string) ($u['network'] ?: 'WGMN');
  [$c, $s] = demo_place($byId);
  q('UPDATE seats SET ends_at=? WHERE user_id=? AND ends_at IS NULL', [now(), $uid]);
  // the age fits the network, so network rules (WNNN 18 to 29, WGMN 30 and above) are met like a real person's
  q("UPDATE users SET network=?, dob=?, role='member', designation='', chapter_id=NULL WHERE id=?", [$net, $net === 'WNNN' ? '2001-06-15' : '1985-06-15', $uid]);
  if ($kind === 'envoy') {
    q("UPDATE users SET role='envoy', designation=? WHERE id=?", ['WODDI Envoy, ' . DEMO_STATE . ' (Demo)', $uid]);
    if (!val('SELECT 1 FROM envoys WHERE user_id=?', [$uid])) {
      $lid = ins("INSERT INTO referral_links (code,owner_id,kind,network,label,campaign,created_at) VALUES (?,?,'envoy','',?,'envoy',?)", [ref_new_code(), $uid, 'WODDI Envoy (demo): ' . $u['first_name'], now()]);
      q('INSERT INTO envoys (user_id,link_id,country_code,status,created_by,created_at,state_region,source) VALUES (?,?,?,?,?,?,?,?)', [$uid, $lid, DEMO_CC, 'active', $byId, now(), DEMO_STATE, 'demo']);
    } else q("UPDATE envoys SET status='active', country_code=?, state_region=? WHERE user_id=?", [DEMO_CC, DEMO_STATE, $uid]);
    log_activity($byId, $uid, 'demo_role', 'WODDI Envoy');
    return 'WODDI Envoy, ' . DEMO_STATE . ' (Demo)';
  }
  q("UPDATE envoys SET status='ended' WHERE user_id=?", [$uid]);
  if ($kind === 'member') {
    $ch = demo_chapter($net); if ($ch) { q('UPDATE users SET chapter_id=? WHERE id=?', [$ch, $uid]); if (function_exists('chapter_refresh')) try { chapter_refresh($ch); } catch (Throwable $e) { } }
    log_activity($byId, $uid, 'demo_role', $net . ' member');
    return $net . ' member, ' . DEMO_WARD . ' (Demo)';
  }
  $pos = row('SELECT * FROM positions WHERE code=?', [$position]); if (!$pos) fail(422, 'Choose a position.', 'position');
  $lv = (string) $pos['level']; $unit = $lv === 'country' ? $c : $s;
  $area = ['country' => '', 'state_region' => '', 'lga' => DEMO_LGA, 'community_cluster' => DEMO_WARD, 'chapter' => ''][$lv] ?? '';
  $ch = $lv === 'chapter' ? demo_chapter($net) : 0;
  if ($lv === 'chapter' && $ch) $area = (string) val('SELECT name FROM chapters WHERE id=?', [$ch]);
  $title = seat_open($uid, $position, $net, $unit, $area, 'appointed', $byId, ['lga' => in_array($lv, ['lga', 'community_cluster', 'chapter'], true) ? DEMO_LGA : '', 'community' => in_array($lv, ['community_cluster', 'chapter'], true) ? DEMO_WARD : '', 'chapter_id' => $ch ?: null]);
  // a demo seat is never counted: the same switch HQ uses to leave a seat out of the official figures
  q("UPDATE seats SET dashboard_hidden=1, dashboard_note='WDOS demo account (not counted)', chapter_id=? WHERE user_id=? AND ends_at IS NULL", [$ch ?: null, $uid]);
  q('UPDATE users SET designation=? WHERE id=?', [mb_substr($title . ' (Demo)', 0, 190), $uid]);
  return $title . ' (Demo)';
}
/** The tables and columns that point at a person. */
function demo_person_cols(): array {
  static $c = null; if ($c !== null) return $c; $c = [];
  foreach (rows("SELECT table_name t, column_name c FROM information_schema.columns WHERE table_schema=DATABASE() AND data_type IN ('bigint','int') AND (column_name IN ('" . implode("','", DEMO_PERSON_COLUMNS) . "') OR column_name LIKE '%\\_by')") as $r)
    if (!in_array($r['t'], ['users', 'positions', 'org_units', 'app_settings', 'migrations', 'schema_migrations'], true)) $c[] = [$r['t'], $r['c']];
  return $c;
}
/** Delete demo accounts and everything they made, sent, received or are recorded in. Real people are never touched: only rows
 *  pointing at these demo ids are removed. */
function demo_delete(array $ids, int $byId): array {
  $ids = array_values(array_filter(array_map('intval', $ids))); if (!$ids) return ['accounts' => 0, 'rows' => 0];
  $real = array_map('intval', array_column(rows('SELECT id FROM users WHERE is_demo=1 AND id IN (' . implode(',', $ids) . ')'), 'id'));
  if (!$real) return ['accounts' => 0, 'rows' => 0];
  $in = implode(',', $real); $n = 0;
  foreach (demo_person_cols() as [$t, $c]) { try { $n += q("DELETE FROM `$t` WHERE `$c` IN ($in)")->rowCount(); } catch (PDOException $e) { error_log('[wdos demo] ' . $t . '.' . $c . ': ' . $e->getMessage()); } }
  try { q("DELETE FROM sessions WHERE user_id IN ($in)"); } catch (PDOException $e) { }
  q("DELETE FROM users WHERE is_demo=1 AND id IN ($in)");
  foreach (['WGMN', 'WNNN'] as $net) if ($ch = demo_chapter($net)) try { chapter_refresh($ch); } catch (Throwable $e) { }
  log_activity($byId, null, 'demo_deleted', count($real) . ' demo accounts, ' . $n . ' records');
  return ['accounts' => count($real), 'rows' => $n];
}
/** Delete the whole demo: every demo account and its records, the demo chapters, places and WDOS Live meetings for the demo. */
function demo_wipe(int $byId): array {
  $r = demo_delete(array_column(rows('SELECT id FROM users WHERE is_demo=1'), 'id'), $byId);
  $chs = array_map('intval', array_column(rows('SELECT id FROM chapters WHERE country_code=?', [DEMO_CC]), 'id'));
  if ($chs) foreach (rows("SELECT table_name t FROM information_schema.columns WHERE table_schema=DATABASE() AND column_name='chapter_id' AND table_name NOT IN ('users','seats','referral_links')") as $r)
    try { q('DELETE FROM `' . $r['t'] . '` WHERE chapter_id IN (' . implode(',', $chs) . ')'); } catch (PDOException $e) { }
  try { q('DELETE FROM chapters WHERE country_code=?', [DEMO_CC]); q('DELETE FROM clusters WHERE country_code=?', [DEMO_CC]); } catch (PDOException $e) { }
  if (function_exists('live_delete_meeting')) foreach (rows('SELECT id FROM live_meetings WHERE country_code=?', [DEMO_CC]) as $m) live_delete_meeting((int) $m['id']);
  q("DELETE FROM org_units WHERE country_code=? AND level<>'country'", [DEMO_CC]); q("DELETE FROM org_units WHERE country_code=? AND level='country'", [DEMO_CC]);
  return $r;
}
function demo_list(): array {
  return array_map(function ($u) {
    $seat = current_seat((int) $u['id']);
    return ['id' => (int) $u['id'], 'name' => trim($u['first_name'] . ' ' . $u['last_name']), 'first_name' => $u['first_name'], 'email' => $u['email'], 'network' => $u['network'], 'role' => $u['role'],
      'designation' => $u['designation'] !== '' ? $u['designation'] : ($seat ? seat_title($seat) . ' (Demo)' : ($u['role'] === 'envoy' ? 'WODDI Envoy (Demo)' : $u['network'] . ' member (Demo)')),
      'position' => $seat ? $seat['position_code'] : '', 'kind' => $u['role'] === 'envoy' ? 'envoy' : ($seat ? 'leader' : 'member'), 'mail_to' => $u['demo_mail_to'],
      'has_password' => !empty($u['password_hash']), 'last_seen_at' => $u['last_seen_at'] ? $u['last_seen_at'] . 'Z' : null, 'acceptance' => $seat['acceptance'] ?? ''];
  }, rows('SELECT * FROM users WHERE is_demo=1 ORDER BY id'));
}
