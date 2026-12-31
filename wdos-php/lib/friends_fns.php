<?php
declare(strict_types=1);
/* v109.140: Friends of WODDI (the Founder's implementation brief of 31 December 2026).
 * Anyone can apply through the permanent public link, for herself or himself (an Individual Friend) or for an organisation (an Institutional
 * Friend). Headquarters reviews each application. Approval gives a Friend ID and the Friends dashboard, from which a Friend shares six kinds
 * of opportunity. An application reference only confirms receipt; the Friend ID confirms approval. The two are never mixed.
 * A Friend role sits beside the person's other roles (member, leader, Envoy, staff) and never replaces them. Envoys are still designated by HQ:
 * the public Friends link gives no Envoy access. */

const FR_TERMS_VERSION = '2026-12-31';      // the participation terms and privacy notice shown on the form (Laurel confirms the final wording)
const FR_KINDS = ['individual' => 'Individual Friend', 'institution' => 'Institutional Friend'];
/* The six ways to help (the welcome pack, page 6) and where each introduction goes at HQ. */
const FR_WAYS = [
  'woman' => 'Introduce a woman to WGMN or WNNN',
  'leader' => 'Suggest a volunteer leader',
  'friend' => 'Invite another Friend of WODDI',
  'institution' => 'Connect an institution',
  'expertise' => 'Offer expertise (mentoring, teaching, media or technical support)',
  'need' => 'Identify a local need',
];
const FR_ORG_TYPES = ['ngo' => 'Non-governmental organisation', 'faith' => 'Faith organisation', 'education' => 'School, college or university', 'company' => 'Company or business',
  'government' => 'Government or public body', 'community' => 'Community or women\'s group', 'foundation' => 'Foundation or trust', 'media' => 'Media', 'professional' => 'Professional association', 'other' => 'Other'];
const FR_STATUS = ['submitted' => 'Received', 'review' => 'Under review', 'clarify' => 'More information needed', 'approved' => 'Approved', 'declined' => 'Not approved', 'paused' => 'Paused', 'withdrawn' => 'Withdrawn'];
const FR_OPEN = ['submitted', 'review', 'clarify'];
/* The HQ desk for each kind of work, by staff role (Ayo, Field Operations, confirms the final assignments; HQ can change them in Friends > Desks). */
const FR_DESKS_DEFAULT = [
  'applications' => 'admin_head',      // the Friends registration team
  'woman_WGMN' => 'wgmn_lead', 'woman_WNNN' => 'wnnn_lead',
  'leader' => 'field_head',            // Field Operations with the network desk
  'friend' => 'admin_head',
  'institution' => 'admin_head',       // institutional liaison
  'expertise' => 'field_head',         // the relevant programme team
  'need' => 'field_head',              // the relevant community programme team
  'backup' => 'admin_head',            // unassigned and overdue work is flagged here
];
const FR_DESK_NAMES = ['applications' => 'Friends registration team', 'woman_WGMN' => 'WGMN desk', 'woman_WNNN' => 'WNNN desk', 'leader' => 'Field Operations', 'friend' => 'Friends registration team',
  'institution' => 'Institutional liaison', 'expertise' => 'Programme team', 'need' => 'Community programme team', 'backup' => 'Backup'];
const FR_SUPPORT = ['phone' => '+234 906 202 2323', 'email' => 'woddi.org@gmail.com'];

function fr_desks(): array {
  $d = FR_DESKS_DEFAULT;
  try { $j = json_decode((string) (val("SELECT v FROM app_settings WHERE k='friends_desks'") ?? ''), true); if (is_array($j)) foreach ($j as $k => $v) if (isset($d[$k]) && is_string($v) && preg_match('/^[a-z_]{2,40}$/', $v)) $d[$k] = $v; } catch (PDOException $e) { /* defaults */ }
  return $d;
}
/** The person who holds a desk's staff role now, or the backup's, or null. */
function fr_desk_owner(string $desk): ?int {
  $d = fr_desks(); $role = $d[$desk] ?? $d['backup'];
  foreach ([$role, $d['backup']] as $r) { $id = val("SELECT id FROM users WHERE staff_role=? AND status='active' AND archived_at IS NULL ORDER BY id LIMIT 1", [$r]); if ($id) return (int) $id; }
  return null;
}
function fr_ref(string $prefix, int $id): string { return $prefix . '-' . gmdate('Y') . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT); }
function fr_name_key(string $s): string { return trim(preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($s)))); }
function fr_event(int $appId, ?int $actor, string $kind, string $body = '', bool $private = true): void {
  q('INSERT INTO friend_app_events (app_id,actor_id,kind,body,private,created_at) VALUES (?,?,?,?,?,?)', [$appId, $actor, $kind, mb_substr($body, 0, 4000), $private ? 1 : 0, now()]);
  q('UPDATE friend_apps SET updated_at=? WHERE id=?', [now(), $appId]);
}
function fr_ievent(int $introId, ?int $actor, string $kind, string $body = ''): void {
  q('INSERT INTO friend_intro_events (intro_id,actor_id,kind,body,created_at) VALUES (?,?,?,?,?)', [$introId, $actor, $kind, mb_substr($body, 0, 4000), now()]);
  q('UPDATE friend_intros SET updated_at=? WHERE id=?', [now(), $introId]);
}
/** The active Friend roles of a person (an individual role, and the organisations she acts for). */
function fr_roles(int $userId): array {
  try { return rows("SELECT f.*, o.name org_name FROM friends f LEFT JOIN friend_orgs o ON o.id=f.org_id WHERE f.user_id=? AND f.status IN ('active','paused') ORDER BY f.id", [$userId]); }
  catch (PDOException $e) { return []; }      // before migration 081
}
/** What the app needs to know about a person's Friend role (public_user adds it). */
function fr_brief(array $u): array {
  $roles = fr_roles((int) $u['id']); $open = null;
  if (!$roles) { try { $open = row("SELECT ref, status FROM friend_apps WHERE user_id=? ORDER BY id DESC LIMIT 1", [(int) $u['id']]); } catch (PDOException $e) { $open = null; } }
  return ['friend' => $roles ? ['code' => $roles[0]['friend_code'], 'status' => $roles[0]['status'], 'kind' => $roles[0]['kind'], 'org' => $roles[0]['org_name'], 'roles' => count($roles)] : null,
    'friend_app' => $open ? ['ref' => $open['ref'], 'status' => $open['status']] : null];
}
/** Personal referral links of an approved Friend: an opaque code for each opportunity, made once. */
function fr_links(array $f): array {
  $want = ['woman' => ['friend', ''], 'leader' => ['friendlead', ''], 'friend' => ['friendapp', '']];
  $out = [];
  foreach ($want as $opp => [$kind, $net]) {
    $l = row("SELECT * FROM referral_links WHERE owner_id=? AND kind=? AND campaign=? ORDER BY id LIMIT 1", [(int) $f['user_id'], $kind, 'friend:' . (int) $f['id']]);
    if (!$l) { $id = ins("INSERT INTO referral_links (code,owner_id,kind,network,label,campaign,active,created_at) VALUES (?,?,?,?,?,?,?,?)", [ref_new_code(), (int) $f['user_id'], $kind, $net, 'Friend of WODDI ' . $f['friend_code'] . ': ' . $opp, 'friend:' . (int) $f['id'], $f['status'] === 'active' ? 1 : 0, now()]); $l = row('SELECT * FROM referral_links WHERE id=?', [$id]); }
    $path = $kind === 'friendapp' ? '/friends/?r=' . $l['code'] : '/#/r/' . $l['code'];
    $out[$opp] = ['code' => $l['code'], 'url' => app_origin() . $path, 'active' => (int) $l['active'] === 1, 'link_id' => (int) $l['id'],
      'visits' => (int) val('SELECT COUNT(*) FROM referral_visits WHERE link_id=?', [(int) $l['id']])];
  }
  return $out;
}
function fr_links_active(int $friendId, bool $on): void {
  q("UPDATE referral_links SET active=? WHERE campaign=?", [$on ? 1 : 0, 'friend:' . $friendId]);
}
/** The receipt the applicant keeps: her reference, the date, the status, the next step and who to contact. */
function fr_receipt_html(array $a): string {
  $s = FR_SUPPORT;
  return mail_wrap('Thank you for your interest in Friends of WODDI.',
    '<p style="font-size:20px;margin:0 0 8px"><b>' . htmlspecialchars($a['ref']) . '</b></p><p style="margin:0 0 14px;color:#7a6a72">Application reference · received ' . htmlspecialchars(gmdate('j F Y', strtotime($a['created_at'] . ' UTC'))) . ' · status: ' . htmlspecialchars(FR_STATUS[$a['status']] ?? $a['status']) . '</p>'
    . '<p>We have received your application. Please keep the reference shown above. Headquarters will contact you if we need any more information. You can check your progress in WDOS without applying again.</p>'
    . '<p><b>Next step:</b> Headquarters reviews your application. This reference confirms that we received it. It is not yet an approval: your Friend ID comes when your application is approved.</p>'
    . '<p><b>Help:</b> call or WhatsApp ' . htmlspecialchars($s['phone']) . ', or write to ' . htmlspecialchars($s['email']) . ', quoting your reference. Never send a password in a message.</p>',
    'Check my application', app_origin() . '/#/friends');
}
function fr_send_receipt(array $a): string {
  $to = $a['email'] !== '' ? $a['email'] : (string) (val('SELECT email FROM users WHERE id=?', [(int) $a['user_id']]) ?? '');
  if ($to === '' || str_ends_with($to, '@phone.wdos.invalid')) { q("UPDATE friend_apps SET receipt_status='none' WHERE id=?", [(int) $a['id']]); return 'none'; }
  $ok = false; try { $ok = mail_queue($to, $a['full_name'], 'Friends of WODDI: application ' . $a['ref'] . ' received', fr_receipt_html($a)); } catch (Throwable $e) { $ok = false; }
  $st = $ok ? 'queued' : 'failed';
  q('UPDATE friend_apps SET receipt_status=? WHERE id=?', [$st, (int) $a['id']]);
  if (!$ok) fr_event((int) $a['id'], null, 'receipt', 'The receipt email could not be sent to ' . $to . '. The application is kept; the applicant can see the receipt in WDOS.');
  return $st;
}
function fr_send_verify(array $a): void {
  if ($a['contact_method'] !== 'email' || $a['email'] === '' || $a['contact_verified_at']) return;
  $tok = bin2hex(random_bytes(20)); q('UPDATE friend_apps SET verify_token=? WHERE id=?', [$tok, (int) $a['id']]);
  try { mail_queue($a['email'], $a['full_name'], 'Friends of WODDI: confirm your email address', mail_wrap('Confirm your email address',
    '<p>Please confirm that this is the email address Headquarters should use for your Friends of WODDI application <b>' . htmlspecialchars($a['ref']) . '</b>.</p><p>If you did not apply, ignore this email.</p>',
    'Confirm my email', app_origin() . '/#/friends/verify/' . $tok)); } catch (Throwable $e) { /* the applicant can ask again from her status page */ }
}
/** The applicant's view: no screening notes, no reasons, no reviewer names. */
function fr_app_public(array $a): array {
  $ev = rows('SELECT kind, body, created_at FROM friend_app_events WHERE app_id=? AND private=0 ORDER BY id', [(int) $a['id']]);
  $next = ['submitted' => 'Headquarters will review your application. You do not need to apply again.', 'review' => 'Headquarters is reviewing your application.',
    'clarify' => 'Headquarters needs a little more information. Answer below with your reference.', 'approved' => 'Welcome. Open your Friends dashboard.',
    'declined' => 'Headquarters has made a decision. If you have a question, contact us quoting your reference.', 'paused' => 'Your participation is paused.', 'withdrawn' => 'This application is withdrawn.'][$a['status']] ?? '';
  $org = $a['org_id'] ? row('SELECT name, org_type, country_code FROM friend_orgs WHERE id=?', [(int) $a['org_id']]) : null;
  return ['id' => (int) $a['id'], 'ref' => $a['ref'], 'kind' => $a['kind'], 'status' => $a['status'], 'status_label' => FR_STATUS[$a['status']] ?? $a['status'], 'next' => $next,
    'created_at' => fr_iso($a['created_at']), 'org' => $org ? ['name' => $org['name'], 'type' => $org['org_type'], 'country' => country_name($org['country_code'])] : null,
    'contact_method' => $a['contact_method'], 'contact_verified' => (bool) $a['contact_verified_at'], 'receipt' => $a['receipt_status'], 'can_reply' => $a['status'] === 'clarify',
    'can_withdraw' => in_array($a['status'], FR_OPEN, true), 'has_evidence' => (bool) $a['evidence_file_id'],
    'events' => array_map(fn($e) => ['kind' => $e['kind'], 'body' => $e['body'], 'at' => fr_iso($e['created_at'])], $ev), 'support' => FR_SUPPORT];
}
/** Verified openings for "Suggest a volunteer leader": country and state seats of a network that have no serving leader in WDOS today. */
function fr_openings(string $net, string $cc): array {
  if (!in_array($net, ['WGMN', 'WNNN'], true) || !preg_match('/^[A-Z]{2}$/', $cc)) return [];
  $country = row("SELECT id, name FROM org_units WHERE level='country' AND country_code=?", [$cc]); if (!$country) return [];
  $states = (int) val("SELECT COUNT(*) FROM org_units WHERE level='state_region' AND country_code=?", [$cc]);
  $out = [];
  foreach (rows("SELECT code, title_wgmn, title_wnnn, level FROM positions WHERE level IN ('country','state_region') AND in_framework=1 ORDER BY rank_no") as $p) {
    $filled = (int) val("SELECT COUNT(DISTINCT s.org_unit_id) FROM seats s JOIN org_units o ON o.id=s.org_unit_id WHERE s.ends_at IS NULL AND s.position_code=? AND s.network=? AND o.country_code=? AND o.level=?", [$p['code'], $net, $cc, $p['level']]);
    $total = $p['level'] === 'country' ? 1 : $states;
    if ($total > $filled) $out[] = ['code' => $p['code'], 'title' => $net === 'WNNN' ? $p['title_wnnn'] : $p['title_wgmn'], 'level' => $p['level'], 'open' => $total - $filled, 'of' => $total];
  }
  return $out;
}
/** The timer, once a day: unassigned or overdue Friends work is flagged to the backup desk. */
function friends_tick(): void {
  try {
    if (!claim_send('friends_overdue_' . gmdate('Ymd'))) return;
    $today = gmdate('Y-m-d');
    $apps = (int) val("SELECT COUNT(*) FROM friend_apps WHERE status IN ('submitted','review','clarify') AND (owner_id IS NULL OR (due_on IS NOT NULL AND due_on<?))", [$today]);
    $intros = (int) val("SELECT COUNT(*) FROM friend_intros WHERE status IN ('new','in_progress') AND dup_of IS NULL AND (owner_id IS NULL OR (due_on IS NOT NULL AND due_on<?))", [$today]);
    if (!$apps && !$intros) return;
    $b = fr_desk_owner('backup'); if (!$b) return;
    notify($b, 'reminder', 'Friends of WODDI: work without an owner or past its date', $apps . ' application(s) and ' . $intros . ' introduction(s) have no owner or are overdue.', '#/hq/friends?overdue=1');
  } catch (Throwable $e) { error_log('[wdos friends] ' . $e->getMessage()); }
}
/** v109.140: a woman joined through a Friend's "Suggest a volunteer leader" link and chose a position. She registers as a member;
 *  the suggestion goes to Field Operations and the network desk as an introduction. Nothing is appointed here. */
function fr_leader_suggested(array $link, int $userId, array $f, array $pos): void {
  $fid = (int) (val("SELECT id FROM friends WHERE user_id=? AND CONCAT('friend:',id)=? LIMIT 1", [(int) $link['owner_id'], (string) $link['campaign']]) ?? 0);
  if (!$fid) return;
  $net = in_array($f['network'] ?? '', ['WGMN', 'WNNN'], true) ? $f['network'] : '';
  $owner = fr_desk_owner('leader');
  $id = ins('INSERT INTO friend_intros (ref,friend_id,opportunity,desk,network,country_code,place,details,contact_consent,contact_name,contact_email,contact_phone,dedupe_key,status,owner_id,due_on,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    ['t-' . bin2hex(random_bytes(7)), $fid, 'leader', 'leader', $net, ($f['country_code'] ?? '') ?: null, '', json_encode(['position' => $pos['code'], 'user_id' => $userId, 'via' => 'link'], JSON_UNESCAPED_UNICODE), 1, '', '', '', sha1('leader|user|' . $userId), 'new', $owner, gmdate('Y-m-d', time() + 7 * 86400), now(), now()]);
  $ref = fr_ref('FI', $id); q('UPDATE friend_intros SET ref=? WHERE id=?', [$ref, $id]);
  fr_ievent($id, null, 'created', 'Registered through a Friend\'s volunteer leader link and asked to be considered for ' . position_title($pos['code'], $net ?: 'WGMN') . ' (member #' . $userId . '). WDOS did not appoint her: Field Operations decides.');
  $t = 'Friends of WODDI: volunteer leader suggestion ' . $ref;
  if ($owner) notify($owner, 'account', $t, position_title($pos['code'], $net ?: 'WGMN') . ' · ' . country_name($f['country_code'] ?? ''), '#/hq/friends/i/' . $id); else notify_hq('account', $t, '', '#/hq/friends/i/' . $id);
}
/** A database time for the screens. */
function fr_iso(?string $s): ?string { return $s ?: null; }      // as stored (UTC); the screens' date reader takes it as it is
