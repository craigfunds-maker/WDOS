<?php
declare(strict_types=1);
/* Structure, referral and activation: shared functions. Loaded before every route, because joining
 * (in api/index.php) records the referral and opens the activation. Wording that a candidate reads is
 * taken from the current WDOS; programme content (days, questions, assessment) is data. */

const ACT_ROUTES = ['ref3' => ['label' => 'Referral activation, Day 1 to Day 3', 'days' => 3], 'open7' => ['label' => 'Open activation, Day 1 to Day 7', 'days' => 7], 'direct' => ['label' => 'Direct appointment (no activation)', 'days' => 0]];      // v109.128: 'direct' when the activation is switched off      // v109.71: named by its days, never "3-Day" or "7-Day"
const ACT_NOTICE = 'When the seat you choose is free, WDOS appoints you to it at once. If a serving leader already holds it, WODDI HQ places you in the nearest free seat and tells you.';
const REF_CATS = ['envoy' => 'A WODDI Envoy', 'friend' => 'A Friend of WODDI', 'focal_person' => 'A WODDI focal person or referral lead', 'volunteer_leader' => 'An existing WODDI volunteer leader', 'individual' => 'An individual who knows WODDI', 'other' => 'Other'];
const ACT_OUTCOMES = ['selected' => 'Selected', 'reserve' => 'Reserve', 'further_review' => 'Further review', 'alternative_role' => 'Alternative role offered', 'not_selected' => 'Not selected'];

function jn_json(?string $s): array { $d = json_decode((string) $s, true); return is_array($d) ? $d : []; }
function position_title(string $code, string $network): string {
  $p = row('SELECT title_wgmn, title_wnnn FROM positions WHERE code=?', [$code]);
  return $p ? ($network === 'WNNN' ? $p['title_wnnn'] : $p['title_wgmn']) : '';
}

/** Open a leadership seat (closing any seat the person already holds). New seats wait for the leader to accept the Agreement. */
function seat_open(int $userId, string $position, string $network, int $unitId, string $area, string $status, int $byId, array $place = []): string {
  q('UPDATE seats SET ends_at=? WHERE user_id=? AND ends_at IS NULL', [now(), $userId]);
  q("INSERT INTO seats (user_id,position_code,network,org_unit_id,area_label,status,appointed_by,starts_at,acceptance) VALUES (?,?,?,?,?,?,?,?,'pending')", [$userId, $position, $network, $unitId, $area, $status, $byId ?: null, now()]);
  // v109.46: the whole place of the seat (LGA or district, ward or community cluster, chapter), so the leadership map puts her in the right ward
  if ($place) try { q('UPDATE seats SET lga=?, community=?, chapter_id=COALESCE(?,chapter_id) WHERE user_id=? AND ends_at IS NULL', [mb_substr((string) ($place['lga'] ?? ''), 0, 120), mb_substr((string) ($place['community'] ?? ''), 0, 120), !empty($place['chapter_id']) ? (int) $place['chapter_id'] : null, $userId]); } catch (PDOException $e) { /* columns arrive with migration 048 */ }
  $title = position_title($position, $network) . ', ' . ($area !== '' ? $area : (string) val('SELECT name FROM org_units WHERE id=?', [$unitId]));
  log_activity($byId ?: null, $userId, 'appointed', $title);
  notify($userId, 'appointment', 'You have been appointed ' . $title, 'WODDI HQ has recorded your leadership seat. Open WDOS to read and accept the Volunteer Leadership Agreement.', '#/appointment');
  return $title;
}
/** What is still waiting for this person. Safe before the tables exist (first load after an update). */
function person_todo(array $u, ?array $seat): array {
  $t = ['appointment' => false, 'onboarding' => 0, 'activation' => false];
  try {
    if ($seat && ($seat['acceptance'] ?? '') !== '') {
      $t['appointment'] = $seat['acceptance'] === 'pending';
      $t['onboarding'] = (int) val('SELECT COUNT(*) FROM onboarding_steps s WHERE s.is_active=1 AND s.required=1 AND NOT EXISTS (SELECT 1 FROM onboarding_progress p WHERE p.user_id=? AND p.step_code=s.code)', [(int) $u['id']]);
    }
    if (!$seat && !is_hq($u)) $t['activation'] = (bool) val('SELECT 1 FROM activations WHERE user_id=? LIMIT 1', [(int) $u['id']]);
  } catch (PDOException $e) { /* tables arrive with the next migration run */ }
  return $t;
}

/* ---- referral links -------------------------------------------------------- */
function ref_new_code(): string {
  do { $c = ''; $abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; for ($i = 0; $i < 8; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)]; } while (val('SELECT 1 FROM referral_links WHERE code=?', [$c]));
  return $c;
}
function ref_link_shape(array $l): array {
  $unit = $l['org_unit_id'] ? (string) val('SELECT name FROM org_units WHERE id=?', [(int) $l['org_unit_id']]) : '';
  return ['id' => (int) $l['id'], 'code' => $l['code'], 'kind' => $l['kind'], 'network' => $l['network'], 'position' => $l['position_code'], 'role' => $l['position_code'] !== '' ? position_title($l['position_code'], $l['network']) : '',
    'place' => trim(($l['area_label'] !== '' ? $l['area_label'] . ', ' : '') . $unit, ', '), 'org_unit_id' => $l['org_unit_id'] ? (int) $l['org_unit_id'] : null, 'area_label' => $l['area_label'],
    'label' => $l['label'], 'campaign' => $l['campaign'], 'active' => (int) $l['active'] === 1, 'created_at' => $l['created_at'], 'lead' => ref_leader_owner_seat($l) !== null];
}
/** v109.115 (Azeez, 15 Dec 2026): a woman who joins through a serving volunteer leader's own link (not a seat link) joins as a
 *  volunteer leader candidate, never as a plain member. The owner's current seat, or null when the link is not such a link. */
function ref_leader_owner_seat(?array $link): ?array {
  if (!$link || $link['kind'] !== 'member' || (string) $link['position_code'] !== '') return null;
  $s = current_seat((int) $link['owner_id']);
  return $s && $s['network'] === $link['network'] ? $s : null;
}
/** The positions a leader's candidate may join for: every seat below the referring leader's own (campus ambassadors are outreach roles, not seats). */
function ref_lead_positions(array $seat): array {
  return rows("SELECT code, title_wgmn, title_wnnn, level FROM positions WHERE rank_no>? AND code<>'campus_ambassador' ORDER BY rank_no, code", [(int) $seat['rank_no']]);
}
function ref_link_by_code(string $code): ?array {
  $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
  return $code === '' ? null : row('SELECT l.*, u.first_name o_first, u.last_name o_last FROM referral_links l JOIN users u ON u.id=l.owner_id WHERE l.code=? AND l.active=1', [$code]);
}
/** A leader's own membership link: one per leader, made the first time it is asked for. */
function ref_member_link(array $u, array $seat): array {
  $l = row("SELECT * FROM referral_links WHERE owner_id=? AND kind='member' AND network=? AND campaign='' ORDER BY id LIMIT 1", [(int) $u['id'], $seat['network']]);
  if (!$l) {
    $id = ins("INSERT INTO referral_links (code,owner_id,kind,network,org_unit_id,area_label,label,created_at) VALUES (?,?,'member',?,?,?,?,?)", [ref_new_code(), (int) $u['id'], $seat['network'], (int) $seat['org_unit_id'], (string) $seat['area_label'], 'Join as a volunteer leader', now()]);
    $l = row('SELECT * FROM referral_links WHERE id=?', [$id]);
  }
  return $l;
}

/* ---- activation ------------------------------------------------------------ */
/** v109.85 (Azeez, 4 Dec 2026): "any seated leader should not go through any 3 days activation". Whoever holds a seat (one that has not
 *  ended, on leave included) has no activation: one still open when she was seated, by appointment, import, letter or drive, is closed
 *  as 'seated'. Nothing is deleted; the record shows it was set aside because she was seated. Runs on every scheduler pass and wherever an
 *  activation is read, so no reminder, review or officer task goes to a seated leader. */
const ACT_OPEN = ['in_progress', 'returned', 'submitted', 'extended', 'incomplete', 'support'];
function act_close_seated(?int $userId = null): int {
  try {
    $st = "'" . implode("','", ACT_OPEN) . "'";
    return q("UPDATE activations a SET a.status='seated' WHERE a.status IN ($st) AND EXISTS (SELECT 1 FROM seats s WHERE s.user_id=a.user_id AND s.ends_at IS NULL)" . ($userId ? ' AND a.user_id=?' : ''), $userId ? [$userId] : [])->rowCount();
  } catch (PDOException $e) { return 0; }
}
function activation_start(int $userId, string $route, string $network, string $position, int $unitId, string $area, string $referrer, array $place = []): int {
  if (current_seat($userId) || val('SELECT 1 FROM seats WHERE user_id=? AND ends_at IS NULL LIMIT 1', [$userId])) { act_close_seated($userId); return 0; }      // v109.85: seated, no activation
  if (act_direct_on()) $route = 'direct';      // v109.128: no Day 1 to 3 or Day 1 to 7 activation; she is seated at once (see act_direct_seat)
  $open = row("SELECT id FROM activations WHERE user_id=? AND status IN ('in_progress','returned','submitted') ORDER BY id DESC LIMIT 1", [$userId]);
  if ($open) return (int) $open['id'];
  $deadline = (new DateTimeImmutable('now', new DateTimeZone('Africa/Lagos')))->modify('+' . ACT_ROUTES[$route]['days'] . ' days')->format('Y-m-d');
  if (current_seat($userId)) return 0;          // v109.46: a leader already seated does no activation
  $id = ins('INSERT INTO activations (user_id,route,network,position_code,org_unit_id,area_label,referrer_name,status,deadline,started_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
    [$userId, $route, $network, $position, $unitId, mb_substr($area, 0, 120), mb_substr($referrer, 0, 160), 'in_progress', $deadline, now()]);
  try { q("UPDATE activations SET scheme='fw' WHERE id=?", [$id]); } catch (PDOException $e) { /* migration 049 */ }     // v109.46: every new activation follows the framework
  if ($place) try { q('UPDATE activations SET lga=?, community=?, chapter_id=? WHERE id=?', [mb_substr((string) ($place['lga'] ?? ''), 0, 120), mb_substr((string) ($place['community'] ?? ''), 0, 120), !empty($place['chapter_id']) ? (int) $place['chapter_id'] : null, $id]); } catch (PDOException $e) { /* migration 048 */ }
  if ($route === 'direct') { q("UPDATE activations SET scheme='', status='submitted', submitted_at=? WHERE id=?", [now(), $id]); try { act_direct_seat($id); } catch (Throwable $e) { error_log('[wdos direct seat] ' . $e->getMessage()); } }
  return $id;
}
/** Called when someone joins. $ref comes from the joining form: {code, position, category, name}. Never blocks the signup. */
function referral_attach(int $userId, array $f, $ref): ?int {
  if (!is_array($ref)) return null;
  try {
    $link = ref_link_by_code((string) ($ref['code'] ?? ''));
    if ($link && $link['kind'] === 'friendapp') $link = null;      // v109.140: a Friend's invitation to become a Friend is not a network registration link
    if ($link && !in_array($link['kind'], ['envoy', 'friend', 'friendlead'], true) && $link['network'] !== $f['network']) $link = null;      // v109.140: a Friend's links, like an Envoy's, serve both networks                     // a WGMN link cannot place someone in WNNN; an envoy's link serves both networks
    $position = $link && $link['position_code'] !== '' ? $link['position_code'] : (string) ($ref['position'] ?? '');
    if ($link && $link['kind'] === 'friend') $position = '';      // v109.140: a Friend's link for women is an ordinary registration
    $leadSeat = ref_leader_owner_seat($link);       // v109.115: a serving leader's own link makes her a volunteer leader candidate
    if ($leadSeat && $position !== '' && !in_array($position, array_column(ref_lead_positions($leadSeat), 'code'), true)) $position = '';
    $pos = $position !== '' ? row('SELECT * FROM positions WHERE code=?', [$position]) : null;
    $ownerEnvoy = $link && val("SELECT 1 FROM users WHERE id=? AND role='envoy'", [(int) $link['owner_id']]);     // v109.46: an Envoy's vacant-seat link counts as an Envoy referral
    $cat = $link && in_array($link['kind'], ['friend', 'friendlead'], true) ? 'friend' : ($link && ($link['kind'] === 'envoy' || $ownerEnvoy) ? 'envoy' : (isset(REF_CATS[$ref['category'] ?? '']) ? $ref['category'] : ($link ? 'volunteer_leader' : '')));
    $name = $link ? trim($link['o_first'] . ' ' . $link['o_last']) : mb_substr(trim((string) ($ref['name'] ?? '')), 0, 160);
    if (!$link && !$pos) return null;
    q('DELETE FROM referrals WHERE user_id=?', [$userId]);
    q('INSERT INTO referrals (user_id,link_id,referrer_id,category,referrer_name,position_code,created_at) VALUES (?,?,?,?,?,?,?)', [$userId, $link ? (int) $link['id'] : null, $link ? (int) $link['owner_id'] : null, $cat, $name, $pos ? $pos['code'] : '', now()]);
    $who = trim($f['first_name'] . ' ' . $f['last_name']);
    if ($link && in_array($link['kind'], ['friend', 'friendlead'], true)) notify((int) $link['owner_id'], 'account', 'Someone joined WODDI through your Friends link', 'Thank you. Your Friends dashboard shows the total.', '#/friend');      // v109.140: a Friend sees totals, not the person
    elseif ($link) notify((int) $link['owner_id'], 'activation', $who . ' registered through your link', $pos ? 'Joining as a volunteer leader: ' . position_title($pos['code'], $f['network']) . (act_direct_on() ? '. WDOS appoints her at once when the seat is free.' : '. Her three-day activation has started.') : 'Joined ' . $f['network'] . ' as a member.', '#/referrals');
    if (!$pos) return null;
    if ($link && $link['kind'] === 'friendlead') { if (function_exists('fr_leader_suggested')) fr_leader_suggested($link, $userId, $f, $pos); return null; }      // v109.140: a Friend's link never appoints anyone: Field Operations considers her
    return ref_lead_begin($userId, $f, $pos, $leadSeat ? null : $link, $name, $who);
  } catch (Throwable $e) { error_log('[wdos referral] ' . $e->getMessage()); return null; }
}
/** Start the leadership activation for the seat she joins for. $link is the seat link that names the place, or null when the place is her own address. */
function ref_lead_begin(int $userId, array $f, array $pos, ?array $link, string $name, string $who): ?int {
    $unitId = $link && $link['org_unit_id'] ? (int) $link['org_unit_id'] : (int) $f['org_unit_id'];
    if ($pos['level'] === 'country') $unitId = (int) (val("SELECT id FROM org_units WHERE level='country' AND country_code=?", [$f['country_code']]) ?? $unitId);
    $area = $link && $link['area_label'] !== '' ? $link['area_label'] : ($pos['level'] === 'lga' ? $f['lga'] : (in_array($pos['level'], ['community_cluster', 'chapter'], true) ? $f['community'] : ''));
    $lvl = $pos['level'];      // v109.46: the place of the seat she was referred for, from the seat link where there is one, otherwise from her own address
    $place = ['lga' => in_array($lvl, ['lga', 'community_cluster', 'chapter'], true) ? (string) (($link['lga'] ?? '') !== '' ? $link['lga'] : ($lvl === 'lga' ? $area : $f['lga'])) : '',
      'community' => in_array($lvl, ['community_cluster', 'chapter'], true) ? (string) (($link['community'] ?? '') !== '' ? $link['community'] : ($lvl === 'community_cluster' ? $area : $f['community'])) : '',
      'chapter_id' => $link['chapter_id'] ?? null];
    // v109.46 (Azeez, 22 Nov): anyone who came by a referral (a link, or a person she names) does the referral activation (Day 1 to Day 3); only a woman with no referral does 7 days
    $aid = activation_start($userId, ($link || $name !== '') ? 'ref3' : 'open7', $f['network'], $pos['code'], $unitId, (string) $area, $name, $place);
    if (!$aid) return null;
    notify_hq('activation', (ACT_ROUTES[(string) val('SELECT route FROM activations WHERE id=?', [$aid])]['label'] ?? 'Activation') . ' started: ' . $who, position_title($pos['code'], $f['network']) . ', ' . $f['state_region'] . ', ' . country_name($f['country_code']) . ($name !== '' ? ". Referred by $name." : '.'), '#/referrals/activations/' . $aid);
    return $aid;
}
function activation_days(string $route): array {
  $out = [];
  foreach (rows('SELECT * FROM activation_days WHERE route=? ORDER BY day_no', [$route]) as $d) {
    $out[] = ['day' => (int) $d['day_no'], 'title' => $d['title'], 'instruction' => $d['instruction'], 'content' => jn_json($d['content']), 'notice' => $d['notice'], 'questions' => jn_json($d['questions']), 'acks' => jn_json($d['acks']), 'needs_profile' => (int) ($d['needs_profile'] ?? 0) === 1, 'purpose' => (string) ($d['purpose'] ?? '')];
  }
  return $out;
}
function readiness_form(string $network = '', bool $forHq = false): array {
  $f = ['statements' => [], 'questions' => [], 'confirmations' => []];
  foreach (rows('SELECT * FROM readiness_items ORDER BY kind, seq, id') as $r) {
    $k = ['statement' => 'statements', 'question' => 'questions', 'confirmation' => 'confirmations'][$r['kind']] ?? null; if (!$k) continue;
    if (($r['network'] ?? '') !== '' && $network !== '' && $r['network'] !== $network) continue;   // statements are written per network
    $x = ['seq' => (int) $r['seq'], 'section' => $r['section'], 'section_title' => $r['section_title'], 'text' => $r['body']];
    if ($forHq && $k === 'questions') $x += ['reviewer_note' => (string) ($r['reviewer_note'] ?? ''), 'critical' => (int) ($r['critical'] ?? 0) === 1];
    $f[$k][] = $x;
  }
  return $f;
}
/** Is the whole programme for this route loaded, so a candidate can finish? */
function activation_content_ready(string $route): array {
  $days = (int) val('SELECT COUNT(*) FROM activation_days WHERE route=?', [$route]);
  $assess = (int) val("SELECT COUNT(*) FROM readiness_items WHERE kind='statement'");
  return ['days_loaded' => $days, 'days_expected' => ACT_ROUTES[$route]['days'], 'assessment' => $assess > 0, 'complete' => $days >= ACT_ROUTES[$route]['days'] && $assess > 0];
}

/* v109.34: the system scores every referral activation (Azeez, 20 Nov 2026: "the system score them in the hq dashboard; the state
 * envoy also see their scores; they are not made a volunteer leader until they pass the 3 days activation and HQ approve").
 * Out of 100, worked out from what she actually did, so HQ and the envoy see the same number and why:
 *   30  the three days, 10 for each day completed
 *   10  finished on time (assessment submitted by the deadline)
 *   25  understanding: the readiness statements she answered "Yes, I understand" (a "need clarification" counts half)
 *   25  written answers: each short answer counts in full from about 120 characters, less if shorter
 *   10  readiness: ready 10, interested 5, not now 0
 * The pass mark is 60. HQ can appoint only a candidate who has passed. */
const ACT_PASS = 60;
function activation_score(array $a): array {
  if (!isset($a['scheme'], $a['started_at'], $a['status']) && !empty($a['id'])) $a = row('SELECT * FROM activations WHERE id=?', [(int) $a['id']]) ?: $a;
  if (($a['scheme'] ?? 'v1') === 'fw' && function_exists('fw_score')) return fw_score($a);      // v109.46: the Leadership Activation Framework
  $days = max(1, (int) (ACT_ROUTES[$a['route']]['days'] ?? 3));
  $done = (int) val('SELECT COUNT(*) FROM activation_progress WHERE activation_id=? AND completed_at IS NOT NULL', [(int) $a['id']]);
  $parts = ['days' => min(30, (int) round(30 * min($done, $days) / $days)), 'on_time' => 0, 'understanding' => 0, 'answers' => 0, 'readiness' => 0];
  $r = row('SELECT * FROM readiness_responses WHERE activation_id=?', [(int) $a['id']]);
  if ($r) {
    $deadlineEnd = (new DateTimeImmutable($a['deadline'] . ' 23:59:59', new DateTimeZone('Africa/Lagos')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    if ($done >= $days && $r['submitted_at'] <= $deadlineEnd) $parts['on_time'] = 10;
    $st = jn_json($r['statements']); if ($st) { $pts = 0; foreach ($st as $v) $pts += $v === 'yes' ? 1 : ($v === 'clarify' ? 0.5 : 0); $parts['understanding'] = (int) round(25 * $pts / count($st)); }
    $sa = jn_json($r['short_answers']); if ($sa) { $q = 0; foreach ($sa as $v) $q += min(1, mb_strlen(trim((string) $v)) / 120); $parts['answers'] = (int) round(25 * $q / count($sa)); }
    $parts['readiness'] = ['ready' => 10, 'interested' => 5][$r['readiness']] ?? 0;
  }
  $score = array_sum($parts); $final = (bool) $r;
  return ['score' => $score, 'pass_mark' => ACT_PASS, 'final' => $final, 'passed' => $final && $score >= ACT_PASS, 'days_done' => $done, 'parts' => $parts];
}
/** HQ approves: the candidate becomes a volunteer leader in the seat she applied for, and she and the person who referred her are told
 *  in the app, on the phone and by email. */
function activation_approve(array $a, int $byId, bool $auto = false): string {
  $uid = (int) $a['user_id'];
  $title = seat_open($uid, $a['position_code'], $a['network'], (int) $a['org_unit_id'], $a['area_label'], 'appointed', $byId, ['lga' => $a['lga'] ?? '', 'community' => $a['community'] ?? '', 'chapter_id' => $a['chapter_id'] ?? null]);
  q("UPDATE activations SET status='completed', outcome='selected', decided_at=COALESCE(decided_at,?), decided_by=COALESCE(decided_by,?) WHERE id=?", [now(), $byId, (int) $a['id']]);
  $u = row('SELECT * FROM users WHERE id=?', [$uid]);
  $site = function_exists('app_origin') ? app_origin() : '';
  if ($u && empty($GLOBALS['wdos_onboard_quiet']) && filter_var($u['email'], FILTER_VALIDATE_EMAIL) && !preg_match('/\.(invalid|test|local|example)$/', $u['email'])) {
    $body = '<p>Dear ' . htmlspecialchars($u['first_name']) . ',</p><p>' . (($a['route'] ?? '') === 'direct' ? 'You are now <b>' : ($auto ? 'You completed your referral activation (Day 1 to Day 3) and you are now <b>' : 'You passed your referral activation (Day 1 to Day 3) and WODDI Headquarters has approved you as <b>')) . htmlspecialchars($title) . '</b>.</p>'
      . '<p>Sign in to WDOS to read and accept your Volunteer Leadership Agreement. Your leader dashboard opens straight after.</p><p>No Woman Is Left Out.</p>';
    mail_queue($u['email'], trim($u['first_name'] . ' ' . $u['last_name']), 'You are now a WODDI volunteer leader', mail_wrap('Congratulations, you are approved', $body, 'Open WDOS', $site . '/#/appointment'));
  }
  $ref = row('SELECT r.referrer_id, e.email, e.first_name FROM referrals r JOIN users e ON e.id=r.referrer_id WHERE r.user_id=?', [$uid]);
  if ($ref) {
    $who = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
    notify((int) $ref['referrer_id'], 'activation', $who . ' is now a volunteer leader', ($auto ? 'She completed her activation and now serves as ' : 'HQ approved her as ') . $title . '. Thank you for bringing her in.', '#/');
    if (filter_var($ref['email'], FILTER_VALIDATE_EMAIL) && !preg_match('/\.(invalid|test|local|example)$/', $ref['email']))
      mail_queue($ref['email'], (string) $ref['first_name'], $who . ' is now a WODDI volunteer leader', mail_wrap('Your candidate was approved', '<p>Dear ' . htmlspecialchars((string) $ref['first_name']) . ',</p><p>' . htmlspecialchars($who) . ' passed her referral activation (Day 1 to Day 3) and WODDI Headquarters approved her as <b>' . htmlspecialchars($title) . '</b>.</p><p>Thank you for bringing her in.</p>', 'Open my dashboard', $site . '/#/'));
  }
  after_response(function () { mail_drain(6); push_drain(10); });
  return $title;
}

/* v109.38: the person who referred a candidate hears how she is doing by email, in the app and on the phone (Azeez, 20 Nov 2026:
 * "email to woddi envoy if the people they refer are inactive, not logged in, passed activation, appointed to a position or not
 * considered for a position"). Appointment is told by activation_approve. Each piece of news goes once, kept in envoy_alerts,
 * and every email carries a button that opens a follow-up message to the candidate with a suggested text. */
const REF_NEWS = [
  'nosign'  => ['{name} has not signed in for 3 days', 'She joined through your link but has not opened WDOS in 3 days. Send her a short follow-up message.'],
  'stalled' => ['{name} did not finish her activation', 'Her activation days ended before she finished. Send her a short follow-up message to encourage her.'],
  'passed'  => ['{name} passed her activation', 'She scored {x} of 100. WODDI HQ will now decide on her seat.'],
  'outcome' => ['{name} was not appointed this time', 'WODDI HQ recorded this outcome: {x}. You can send her a short message.'],
];
const REF_MAIL_WORDS = [
  'en' => ['Dear', 'Send her a message'], 'fr' => ['Chère', 'Lui envoyer un message'], 'pt' => ['Cara', 'Enviar-lhe uma mensagem'],
  'sw' => ['Mpendwa', 'Mtumie ujumbe'], 'ar' => ['عزيزتي', 'أرسلي لها رسالة'],
];
function referrer_tell(int $candidateId, string $kind, string $ref, string $x = ''): bool {
  if (!isset(REF_NEWS[$kind])) return false;
  try {
    $rid = (int) val('SELECT referrer_id FROM referrals WHERE user_id=? AND referrer_id IS NOT NULL', [$candidateId]); if (!$rid) return false;
    $c = row('SELECT first_name, last_name FROM users WHERE id=?', [$candidateId]);
    $e = row("SELECT id, email, first_name, role, lang FROM users WHERE id=? AND status='active'", [$rid]);
    if (!$c || !$e) return false;
    if (q('INSERT IGNORE INTO envoy_alerts (envoy_id,user_id,kind,ref,sent_at) VALUES (?,?,?,?,?)', [$rid, $candidateId, mb_substr('ref_' . $kind, 0, 16), mb_substr($ref, 0, 32), now()])->rowCount() === 0) return false;
    $name = trim($c['first_name'] . ' ' . $c['last_name']);
    $title = str_replace('{name}', $name, REF_NEWS[$kind][0]); $body = str_replace('{x}', $x, REF_NEWS[$kind][1]);
    $url = '#/inbox/to/' . $candidateId . '?f=' . $kind . '&n=' . rawurlencode((string) $c['first_name']);
    notify($rid, 'activation', $title, $body, $url);
    if (filter_var($e['email'], FILTER_VALIDATE_EMAIL) && !preg_match('/\.(invalid|test|local|example)$/i', (string) $e['email'])) {
      $lang = in_array($e['lang'] ?? '', ['fr', 'pt', 'sw', 'ar'], true) ? $e['lang'] : 'en';
      [$st, $sb] = note_in($lang, $title, $body) ?? [$title, $body]; [$dear, $btn] = REF_MAIL_WORDS[$lang];
      mail_queue((string) $e['email'], (string) $e['first_name'], $st, mail_wrap($st, '<p>' . $dear . ' ' . htmlspecialchars((string) $e['first_name']) . ',</p><p>' . htmlspecialchars($sb) . '</p>', $btn, app_url() . '/' . $url));
    }
    return true;
  } catch (Throwable $err) { error_log('[wdos referrer news] ' . $err->getMessage()); return false; }
}
/** Daily from 10:00: candidates who stopped signing in, and activations whose time ran out without a submission. Only recent ones, so
 *  the first run does not send old history. "Not signed in" can come once a week, three times at most; the rest once. */
function run_referral_news(DateTimeImmutable $d): string {
  act_close_seated();      // v109.85: no activation news to a seated leader
  $today = $d->format('Y-m-d'); $n = 0; $week = $d->format('o\WW');
  $base = "FROM referrals r JOIN users u ON u.id=r.user_id JOIN activations a ON a.id=(SELECT MAX(a2.id) FROM activations a2 WHERE a2.user_id=u.id)
    WHERE r.referrer_id IS NOT NULL AND u.status='active' AND NOT EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL)";
  foreach (rows("SELECT u.id $base AND a.status IN ('in_progress','returned') AND a.deadline>=? AND r.created_at<? AND r.created_at>? AND (u.last_seen_at IS NULL OR u.last_seen_at<?)
      AND (SELECT COUNT(*) FROM envoy_alerts x WHERE x.envoy_id=r.referrer_id AND x.user_id=u.id AND x.kind='ref_nosign')<3 LIMIT 500",
      [$today, gmdate('Y-m-d H:i:s', time() - 3 * 86400), gmdate('Y-m-d H:i:s', time() - 45 * 86400), gmdate('Y-m-d H:i:s', time() - 3 * 86400)]) as $r)
    $n += referrer_tell((int) $r['id'], 'nosign', $week) ? 1 : 0;
  $since = $d->modify('-7 days')->format('Y-m-d');
  foreach (rows("SELECT u.id, a.id act $base AND a.status IN ('in_progress','returned','incomplete') AND a.submitted_at IS NULL AND a.deadline<? AND a.deadline>=? LIMIT 500", [$today, $since]) as $r)
    $n += referrer_tell((int) $r['id'], 'stalled', 'a' . $r['act']) ? 1 : 0;
  return "$n told";
}


/* v109.116 (Azeez, 16 Dec 2026): "HQ shouldn't give the final okay, the system should." A woman who finishes her referral activation
 * (Day 1 to Day 3) is seated by WDOS itself, at once. HQ steps in only when the seat she chose is already held by a serving leader,
 * so WDOS never puts two women in one seat; that case waits in the HQ register as before. The open activation (Day 1 to Day 7) is unchanged. */
function fw_seat_holder(array $a): ?array {
  $lvl = (string) val('SELECT level FROM positions WHERE code=?', [$a['position_code']]);
  $sql = "SELECT s.user_id, u.first_name, u.last_name FROM seats s JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND s.user_id<>? AND s.position_code=? AND s.network=? AND s.org_unit_id=?";
  $p = [(int) $a['user_id'], $a['position_code'], $a['network'], (int) $a['org_unit_id']];
  if ($lvl === 'chapter' && (int) ($a['chapter_id'] ?? 0)) { $sql .= ' AND s.chapter_id=?'; $p[] = (int) $a['chapter_id']; }
  elseif (in_array($lvl, ['lga', 'community_cluster', 'chapter'], true)) { $sql .= ' AND s.area_label=?'; $p[] = (string) $a['area_label']; }
  return row($sql . ' LIMIT 1', $p);
}
/** Seat her if she has finished and passed the referral activation and the seat is free. Returns the seat title, or null. */
function fw_auto_seat(int $activationId): ?string {
  $a = row('SELECT * FROM activations WHERE id=?', [$activationId]);
  if (!$a || ($a['scheme'] ?? '') !== 'fw' || $a['route'] !== 'ref3' || $a['status'] !== 'submitted' || current_seat((int) $a['user_id'])) return null;
  $st = fw_state($a); if (!$st['passed']) return null;
  if ($h = fw_seat_holder($a)) {
    if (!val("SELECT 1 FROM activity_log WHERE action='activation_seat_held' AND ref_type='activation' AND ref_id=?", [$activationId])) {      // HQ is told once
      log_activity(null, (int) $a['user_id'], 'activation_seat_held', 'Seat already held by ' . trim($h['first_name'] . ' ' . $h['last_name']), 'activation', $activationId);
      notify_hq('activation', 'Place a candidate: ' . trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $a['user_id']])), 'She finished her activation for ' . position_title($a['position_code'], $a['network']) . ', but ' . trim($h['first_name'] . ' ' . $h['last_name']) . ' already holds that seat. Choose another seat for her.', '#/referrals/activations/' . $activationId);
    }
    return null;
  }
  // one request wins: the activation moves on only if it is still waiting
  if (q("UPDATE activations SET status='completed', decided_at=? WHERE id=? AND status='submitted'", [now(), $activationId])->rowCount() !== 1) return null;
  try { $title = activation_approve($a, 0, true); } catch (Throwable $e) { q("UPDATE activations SET status='submitted', decided_at=NULL WHERE id=?", [$activationId]); throw $e; }
  log_activity(null, (int) $a['user_id'], 'activation_auto_seated', $title, 'activation', $activationId);
  return $title;
}
/** Every finished referral activation still waiting, seated by WDOS (run on each tick, and once for those finished before v109.116). */
function fw_auto_seat_due(): int {
  $n = 0;
  foreach (rows("SELECT id FROM activations WHERE scheme='fw' AND route='ref3' AND status='submitted' ORDER BY id LIMIT 100") as $r)
    try { if (fw_auto_seat((int) $r['id'])) $n++; } catch (Throwable $e) { error_log('[wdos auto-seat] ' . $e->getMessage()); }
  return $n;
}

/* v109.116 (Azeez, 16 Dec 2026): the women a serving leader brought in before v109.115, filed as members, are told on the phone, in WDOS
 * and by email that a volunteer leadership seat is waiting for them. Each woman is told once, in her WDOS language. */
const LEAD_INVITE = [
  'en' => ['You are invited to serve as a volunteer leader', '{1} brought you into WODDI as a volunteer leader. Open WDOS, choose your position, and WDOS appoints you at once when the seat is free.', 'Dear {2},', 'Choose my position'],
  'fr' => ['Vous êtes invitée à servir comme responsable bénévole', '{1} vous a fait entrer à WODDI comme responsable bénévole. Ouvrez WDOS, choisissez votre poste, et WDOS vous nomme aussitôt lorsque le siège est libre.', 'Chère {2},', 'Choisir mon poste'],
  'pt' => ['Está convidada a servir como líder voluntária', '{1} trouxe-a para a WODDI como líder voluntária. Abra o WDOS, escolha o seu cargo, e o WDOS nomeia-a de imediato quando o lugar estiver livre.', 'Cara {2},', 'Escolher o meu cargo'],
  'ar' => ['أنتِ مدعوة للخدمة كقائدة متطوعة', 'أحضرتكِ {1} إلى WODDI كقائدة متطوعة. افتحي WDOS واختاري منصبك، وسيعيّنكِ WDOS فورًا عندما يكون المقعد شاغرًا.', 'عزيزتي {2}،', 'اختيار منصبي'],
  'sw' => ['Umealikwa kutumikia kama kiongozi wa kujitolea', '{1} alikuleta WODDI kama kiongozi wa kujitolea. Fungua WDOS, chagua nafasi yako, na WDOS itakuteua mara moja nafasi ikiwa wazi.', 'Mpendwa {2},', 'Chagua nafasi yangu'],
];
const LEAD_INVITE_URL = '#/?invite=lead';
function lead_invite_waiting(): array {
  $out = [];
  foreach (rows("SELECT u.* FROM referrals r JOIN users u ON u.id=r.user_id WHERE u.status='active' AND r.referrer_id IS NOT NULL AND r.position_code=''
      AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.user_id=u.id AND n.url=?) ORDER BY u.id", [LEAD_INVITE_URL]) as $u)
    if (function_exists('ref_lead_offer') && ($o = ref_lead_offer($u))) $out[] = ['user' => $u, 'offer' => $o];
  return $out;
}
function lead_invite_send(): int {
  $n = 0; $site = function_exists('app_origin') ? app_origin() : '';
  foreach (lead_invite_waiting() as ['user' => $u, 'offer' => $o]) {
    $L = LEAD_INVITE[$u['lang'] ?? 'en'] ?? LEAD_INVITE['en'];
    if (act_direct_on()) { $M = ['en' => '{1} brought you into WODDI as a volunteer leader. Open WDOS and choose your position: you are appointed at once when the seat is free.',
      'fr' => '{1} vous a fait entrer à WODDI comme responsable bénévole. Ouvrez WDOS et choisissez votre poste : vous êtes nommée tout de suite si le poste est libre.',
      'pt' => '{1} trouxe-a para a WODDI como líder voluntária. Abra o WDOS e escolha o seu cargo: é nomeada de imediato se o lugar estiver livre.',
      'ar' => 'أحضرتكِ {1} إلى WODDI كقائدة متطوعة. افتحي WDOS واختاري منصبك: تُعيَّنين فورًا إذا كان المنصب شاغرًا.',
      'sw' => '{1} amekuleta WODDI kama kiongozi wa kujitolea. Fungua WDOS na uchague nafasi yako: unateuliwa mara moja ikiwa nafasi iko wazi.']; $L[1] = $M[$u['lang'] ?? 'en'] ?? $M['en']; }      // v109.128
    $ref = $o['referrer'] . ($o['referrer_title'] !== '' ? ' (' . $o['referrer_title'] . ')' : '');
    $body = str_replace('{1}', $ref, $L[1]);
    notify((int) $u['id'], 'activation', $L[0], $body, LEAD_INVITE_URL);
    if (!val('SELECT 1 FROM notifications WHERE user_id=? AND url=?', [(int) $u['id'], LEAD_INVITE_URL]))      // her in-app notices are off: keep the mark so she is told once
      ins('INSERT INTO notifications (user_id,kind,title,body,url,created_at,read_at) VALUES (?,?,?,?,?,?,?)', [(int) $u['id'], 'activation', mb_substr($L[0], 0, 160), mb_substr($body, 0, 600), LEAD_INVITE_URL, now(), now()]);
    if (filter_var($u['email'], FILTER_VALIDATE_EMAIL) && !preg_match('/\.(invalid|test|local|example)$/', $u['email']))
      mail_queue($u['email'], trim($u['first_name'] . ' ' . $u['last_name']), $L[0], mail_wrap($L[0], '<p' . (($u['lang'] ?? '') === 'ar' ? ' dir="rtl"' : '') . '>' . htmlspecialchars(str_replace('{2}', $u['first_name'], $L[2])) . '</p><p' . (($u['lang'] ?? '') === 'ar' ? ' dir="rtl"' : '') . '>' . htmlspecialchars($body) . '</p><p>No Woman Is Left Out.</p>', $L[3], $site . '/#/'));
    log_activity(null, (int) $u['id'], 'lead_invited', 'Invited to take up the volunteer leadership seat she was referred for');
    $n++;
  }
  return $n;
}


/* v109.128 (Azeez, 21 Dec 2026): "completely remove the 3 days and 7 days activation, so that it will be easy to get them onboard",
 * and, asked how: "appointed at once". Policy leader_activation (HQ > Policies), default off:
 *   off - a woman who applies for, or is referred to, a free volunteer leadership seat is appointed to it at once by WDOS. She then reads and
 *         accepts the Volunteer Leadership Agreement as every leader does. No days, no tasks, no HQ approval.
 *         If the seat is already held by a serving leader, WDOS never puts two women in one seat: she waits in the HQ register (Direct
 *         appointment, Awaiting review) and HQ places her, or WDOS seats her by itself on the next tick once the seat is free.
 *   on  - the Day 1 to 3 and Day 1 to 7 activations as before.
 * Nothing already recorded is deleted. Women still on an activation when it is switched off are seated by HQ with one button
 * (Referrals > Activations > "Appoint everyone still on an activation"), because that sends each of them an appointment. */
/* v109.138 (Azeez, 30 Dec 2026): "ensure the 3 days and 7 days activation is completely removed". There is no switch any more: every
 * volunteer leader is appointed at once when her seat is free. Past activation records stay as history. */
function act_direct_on(): bool { return true; }
/** Seat her now if her seat is free. Returns the seat title, or null (seat held: HQ is told once). */
const ACT_DEPUTY = ['country_rep' => 'deputy_country_rep', 'state_coordinator' => 'assistant_state_coordinator', 'district_coordinator' => 'assistant_district_coordinator', 'city_coordinator' => 'assistant_city_coordinator', 'cluster_coordinator' => 'assistant_cluster_coordinator', 'chapter_lead' => 'assistant_chapter_lead'];
function act_direct_seat(int $activationId): ?string {
  $a = row('SELECT * FROM activations WHERE id=?', [$activationId]);
  if (!$a || $a['status'] !== 'submitted' || current_seat((int) $a['user_id'])) return null;
  // v109.131: the waiting list follows the onboarding rule: the principal seat, otherwise its deputy or assistant seat of the same place
  if (fw_seat_holder($a) && ($dep = ACT_DEPUTY[$a['position_code']] ?? '') !== '' && !fw_seat_holder(array_merge($a, ['position_code' => $dep]))) {
    q("UPDATE activations SET position_code=? WHERE id=? AND status='submitted'", [$dep, $activationId]); $a['position_code'] = $dep;
  }
  if ($h = fw_seat_holder($a)) {
    if (!val("SELECT 1 FROM activity_log WHERE action='activation_seat_held' AND ref_type='activation' AND ref_id=?", [$activationId])) {
      log_activity(null, (int) $a['user_id'], 'activation_seat_held', 'Seat already held by ' . trim($h['first_name'] . ' ' . $h['last_name']), 'activation', $activationId);
      notify_hq('activation', 'Place a leader: ' . trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $a['user_id']])), 'She applied for ' . position_title($a['position_code'], $a['network']) . ', but ' . trim($h['first_name'] . ' ' . $h['last_name']) . ' holds that seat. Appoint her to another seat, or wait: WDOS seats her once it is free.', '#/referrals');
    }
    return null;
  }
  if (q("UPDATE activations SET status='completed', outcome='selected', decided_at=? WHERE id=? AND status='submitted'", [now(), $activationId])->rowCount() !== 1) return null;      // one request wins
  try { $title = activation_approve(array_merge($a, ['route' => 'direct']), 0, true); } catch (Throwable $e) { q("UPDATE activations SET status='submitted', outcome='', decided_at=NULL WHERE id=?", [$activationId]); throw $e; }
  log_activity(null, (int) $a['user_id'], 'activation_direct_seated', $title, 'activation', $activationId);
  return $title;
}
/** Each tick: direct applications whose seat has become free are seated. */
function act_direct_due(): int {
  if (!act_direct_on()) return 0; $n = 0;
  foreach (rows("SELECT id FROM activations WHERE route='direct' AND status='submitted' ORDER BY id LIMIT 100") as $r) try { if (act_direct_seat((int) $r['id'])) $n++; } catch (Throwable $e) { error_log('[wdos direct seat] ' . $e->getMessage()); }
  return $n;
}
/** HQ's one button when the activation is switched off: everyone still on an activation is appointed to her seat, where it is free. */
function act_direct_all(int $byId): array {
  $done = 0; $held = 0; $st = "'" . implode("','", ACT_OPEN) . "'";
  foreach (rows("SELECT * FROM activations WHERE status IN ($st) AND route<>'direct' ORDER BY id LIMIT 500") as $a) {
    if (current_seat((int) $a['user_id'])) continue;
    if (fw_seat_holder($a)) { $held++; continue; }
    if (q("UPDATE activations SET status='completed', outcome='selected', decided_at=?, decided_by=? WHERE id=? AND status IN ($st)", [now(), $byId, (int) $a['id']])->rowCount() !== 1) continue;
    activation_approve(array_merge($a, ['route' => 'direct']), $byId, true); $done++;
  }
  return ['appointed' => $done, 'seat_held' => $held];
}
