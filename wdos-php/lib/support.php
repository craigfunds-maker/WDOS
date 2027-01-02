<?php
declare(strict_types=1);
/* v109.141: WDOS Help and Support, the routes. Open to everyone: members, volunteer leaders, Envoys, Friends of WODDI, HQ staff and
 * visitors who are not signed in. Staff see and work the cases in HQ > Help and support; permissions are checked here, on the server. */

function sup_ticket(int $id): array { $t = row('SELECT * FROM support_tickets WHERE id=?', [$id]); if (!$t) fail(404, 'That help request was not found.', 'not_found'); return $t; }
/** The person's own request: by her account, or by the private link a visitor was given. */
function sup_mine(int $id = 0, string $token = ''): array {
  if ($token !== '') { $t = row('SELECT * FROM support_tickets WHERE token=?', [$token]); if (!$t) fail(404, 'That help request was not found.', 'not_found'); return $t; }
  $u = require_user(); $t = sup_ticket($id); if ((int) $t['user_id'] !== (int) $u['id']) fail(404, 'That help request was not found.', 'not_found'); return $t;
}

/** Ask WDOS Help. The AI answers if WDOS's knowledge holds the answer; otherwise, or when she asks for a person, the request goes to HQ. */
route('POST', '/support/ask', function () {
  $u = current_user(); $b = body();
  $ip = client_ip(); throttle('supask:' . ($u ? 'u' . $u['id'] : $ip), $u ? 60 : 20, 3600);
  $q = mb_substr(trim((string) ($b['text'] ?? '')), 0, 2000); if (mb_strlen($q) < 3) fail(422, 'Write your question.', 'text');
  $lang = in_array($b['lang'] ?? '', ['ar', 'en', 'fr', 'pt', 'sw', 'ha', 'ig', 'yo'], true) ? $b['lang'] : (($u['lang'] ?? '') ?: 'en');
  $person = !empty($b['person']);      // "Talk to a person at HQ" straight away
  $desk = isset(SUP_DESKS[$b['desk'] ?? '']) ? (string) $b['desk'] : '';
  $name = $u ? trim($u['first_name'] . ' ' . $u['last_name']) : mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
  $email = $u ? '' : strtolower(mb_substr(trim((string) ($b['email'] ?? '')), 0, 190)); $phone = $u ? '' : mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($b['phone'] ?? '')), 0, 40);
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'That email address does not look right.', 'email');
  $hist = is_array($b['history'] ?? null) ? array_slice($b['history'], -4) : [];
  [$answered, $answer, $aiDesk, $urgent] = ($person && $desk !== '') ? [false, '', $desk, sup_is_safeguarding($q)] : sup_ai($u, $q, $lang, $hist);
  if ($desk !== '' && $desk !== 'founder') $aiDesk = $desk; if ($desk === 'founder' && $person) $aiDesk = 'founder';
  $escalate = $person || !$answered || $urgent;
  if ($escalate && !$u && $email === '' && strlen(preg_replace('/\D/', '', $phone)) < 8) {
    // a visitor: HQ needs a way to reply before the request is sent
    return ['ok' => true, 'answered' => false, 'need_contact' => true, 'desk' => SUP_DESKS[$aiDesk][0] ?? '', 'answer' => $answer];
  }
  throttle_hit('supask:' . ($u ? 'u' . $u['id'] : $ip));
  $tid = ins('INSERT INTO support_tickets (ref,user_id,token,name,email,phone,who,lang,page,question,ai_answer,ai_answered,desk,urgent,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    ['t-' . bin2hex(random_bytes(7)), $u ? (int) $u['id'] : null, bin2hex(random_bytes(20)), $name, $email, $phone, sup_who($u), $lang, mb_substr((string) ($b['page'] ?? ''), 0, 120), $q, $answer ?: null, $answered ? 1 : 0, $aiDesk, $urgent ? 1 : 0, 'ai', now(), now()]);
  $ref = sup_ref($tid); q('UPDATE support_tickets SET ref=? WHERE id=?', [$ref, $tid]);
  sup_event($tid, $u ? (int) $u['id'] : null, 'question', $q);
  if ($answer !== '' && $answered) sup_event($tid, null, 'ai', $answer);
  $t = row('SELECT * FROM support_tickets WHERE id=?', [$tid]);
  if ($escalate) {
    $t = sup_escalate($t, $aiDesk, $urgent, $u ? (int) $u['id'] : null, $person ? 'asked for a person at HQ' : ($urgent ? 'may be a safety matter' : 'WDOS Help had no answer'));
    $msg = $urgent ? 'Thank you for telling us. This is now with a person at WODDI Headquarters, marked urgent. If anyone is in immediate danger, contact local emergency services first.'
      : 'I have passed your question to the right person at WODDI Headquarters. They will reply here in WDOS' . ($u ? '' : ' and by email') . '. Keep your reference: ' . $ref . '.';
    sup_event($tid, null, 'ai', $msg);
    return ['ok' => true, 'answered' => false, 'escalated' => true, 'answer' => $msg, 'ticket' => sup_public($t), 'token' => $u ? null : $t['token']];
  }
  return ['ok' => true, 'answered' => true, 'answer' => $answer, 'ticket' => sup_public($t), 'token' => $u ? null : $t['token']];
});
/** "This did not help: send it to a person." */
route('POST', '/support/(\d+)/escalate', function ($id) {
  $b = body(); $t = sup_mine((int) $id, preg_replace('/[^a-f0-9]/', '', (string) ($b['token'] ?? '')));
  if ($t['escalated_at'] && $t['status'] !== 'resolved') return ['ok' => true, 'ticket' => sup_public($t)];
  if (!$t['user_id'] && $t['email'] === '' && $t['phone'] === '') {
    $e = strtolower(mb_substr(trim((string) ($b['email'] ?? '')), 0, 190)); $p = mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($b['phone'] ?? '')), 0, 40);
    if (!filter_var($e, FILTER_VALIDATE_EMAIL) && strlen(preg_replace('/\D/', '', $p)) < 8) fail(422, 'Give your email address or phone number so Headquarters can reply to you.', 'contact');
    q('UPDATE support_tickets SET email=?, phone=?, name=? WHERE id=?', [$e, $p, mb_substr(trim((string) ($b['name'] ?? $t['name'])), 0, 160), (int) $t['id']]);
  }
  q('UPDATE support_tickets SET rating=-1 WHERE id=?', [(int) $t['id']]);
  sup_event((int) $t['id'], $t['user_id'] ? (int) $t['user_id'] : null, 'rating', 'The answer did not help. Sent to a person.');
  $t = sup_escalate(row('SELECT * FROM support_tickets WHERE id=?', [(int) $t['id']]), (string) $t['desk'], (bool) $t['urgent'], $t['user_id'] ? (int) $t['user_id'] : null, 'the AI answer did not help');
  return ['ok' => true, 'ticket' => sup_public($t)];
});
route('POST', '/support/(\d+)/helped', function ($id) {
  $b = body(); $t = sup_mine((int) $id, preg_replace('/[^a-f0-9]/', '', (string) ($b['token'] ?? '')));
  q('UPDATE support_tickets SET rating=1 WHERE id=?', [(int) $t['id']]); sup_event((int) $t['id'], $t['user_id'] ? (int) $t['user_id'] : null, 'rating', 'The answer helped.');
  return ['ok' => true];
});
route('GET', '/support/mine', function () {
  $u = require_user();
  return ['requests' => array_map('sup_public', rows("SELECT * FROM support_tickets WHERE user_id=? AND (status<>'ai' OR created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)) ORDER BY id DESC LIMIT 50", [(int) $u['id']])),
    'desks' => array_map(fn($d) => $d[0], array_diff_key(SUP_DESKS, ['general' => 1]))];
});
route('GET', '/support/r/(\d+)', fn($id) => ['ticket' => sup_public(sup_mine((int) $id))]);
route('GET', '/support/t/([a-f0-9]{40})', fn($tok) => ['ticket' => sup_public(sup_mine(0, $tok))]);
/** She adds a message to her request. A resolved request opens again. */
route('POST', '/support/(\d+)/reply', function ($id) {
  $b = body(); $t = sup_mine((int) $id, preg_replace('/[^a-f0-9]/', '', (string) ($b['token'] ?? '')));
  $txt = mb_substr(trim((string) ($b['text'] ?? '')), 0, 3000); if (mb_strlen($txt) < 2) fail(422, 'Write your message.', 'text');
  throttle('supreply:' . (int) $t['id'], 30, 3600); throttle_hit('supreply:' . (int) $t['id']);
  sup_event((int) $t['id'], $t['user_id'] ? (int) $t['user_id'] : null, 'reply', $txt);
  if (!$t['escalated_at']) $t = sup_escalate($t, (string) $t['desk'], sup_is_safeguarding($txt), $t['user_id'] ? (int) $t['user_id'] : null, 'a follow-up message');
  else {
    if ($t['status'] === 'resolved') { q("UPDATE support_tickets SET status='ongoing', resolved_at=NULL WHERE id=?", [(int) $t['id']]); sup_event((int) $t['id'], null, 'status', 'Opened again by a new message: On going.'); }
    if ($t['owner_id']) sup_tell_staff(row('SELECT * FROM support_tickets WHERE id=?', [(int) $t['id']]), (int) $t['owner_id'], 'New message on help request');
  }
  return ['ok' => true, 'ticket' => sup_public(row('SELECT * FROM support_tickets WHERE id=?', [(int) $t['id']]))];
});

/* ---------------------------------------------------------------------------------------------------------------- HQ */
function sup_hq_row(array $t): array {
  return $t + ['desk_name' => SUP_DESKS[$t['desk']][0] ?? $t['desk'], 'status_label' => SUP_STATUS[$t['status']] ?? $t['status'],
    'owner_name' => $t['owner_id'] ? trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $t['owner_id']])) : '',
    'overdue' => $t['status'] === 'pending' && $t['escalated_at'] && strtotime($t['escalated_at'] . ' UTC') < time() - 48 * 3600];
}
route('GET', '/hq/support', function () {
  $me = require_hq();
  $st = (string) ($_GET['status'] ?? 'open'); $desk = (string) ($_GET['desk'] ?? ''); $own = (string) ($_GET['owner'] ?? ''); $qq = trim((string) ($_GET['q'] ?? '')); $who = (string) ($_GET['who'] ?? '');
  $w = ['1=1']; $a = [];
  if ($st === 'open') $w[] = "t.status IN ('pending','ongoing')"; elseif (isset(SUP_STATUS[$st])) { $w[] = 't.status=?'; $a[] = $st; } elseif ($st === 'sent') $w[] = 't.escalated_at IS NOT NULL';
  if (isset(SUP_DESKS[$desk])) { $w[] = 't.desk=?'; $a[] = $desk; }
  if ($own === 'me') { $w[] = 't.owner_id=?'; $a[] = (int) $me['id']; } elseif ($own === 'none') $w[] = 't.owner_id IS NULL';
  if (in_array($who, ['member', 'leader', 'envoy', 'friend', 'hq', 'visitor'], true)) { $w[] = 't.who=?'; $a[] = $who; }
  if (!empty($_GET['urgent'])) $w[] = 't.urgent=1';
  if ($qq !== '') { $w[] = '(t.ref LIKE ? OR t.question LIKE ? OR t.name LIKE ? OR t.page LIKE ?)'; array_push($a, "%$qq%", "%$qq%", "%$qq%", "%$qq%"); }      // v109.144: "Live Q&A" finds every meeting question
  $rows = array_map('sup_hq_row', rows('SELECT t.* FROM support_tickets t WHERE ' . implode(' AND ', $w) . ' ORDER BY t.urgent DESC, FIELD(t.status,"pending","ongoing","resolved","ai"), t.id DESC LIMIT 400', $a));
  $c = row("SELECT SUM(status='pending') pending, SUM(status='ongoing') ongoing, SUM(status='resolved') resolved, SUM(status='ai') ai, SUM(urgent=1 AND status IN ('pending','ongoing')) urgent,
    SUM(status='pending' AND escalated_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 48 HOUR)) overdue, SUM(rating=1) helped, SUM(rating=-1) not_helped, COUNT(*) total FROM support_tickets");
  $mine = (int) val("SELECT COUNT(*) FROM support_tickets WHERE owner_id=? AND status IN ('pending','ongoing')", [(int) $me['id']]);
  $res = val("SELECT AVG(TIMESTAMPDIFF(MINUTE, escalated_at, resolved_at)) FROM support_tickets WHERE resolved_at IS NOT NULL AND escalated_at IS NOT NULL");
  $first = val("SELECT AVG(TIMESTAMPDIFF(MINUTE, escalated_at, first_staff_at)) FROM support_tickets WHERE first_staff_at IS NOT NULL AND escalated_at IS NOT NULL");
  $byDesk = rows("SELECT desk, SUM(status='pending') pending, SUM(status='ongoing') ongoing, SUM(status='resolved') resolved FROM support_tickets WHERE escalated_at IS NOT NULL GROUP BY desk");
  $byStaff = rows("SELECT t.owner_id, CONCAT(u.first_name,' ',u.last_name) name, u.designation, SUM(t.status='pending') pending, SUM(t.status='ongoing') ongoing, SUM(t.status='resolved') resolved,
    AVG(IF(t.resolved_at IS NOT NULL, TIMESTAMPDIFF(MINUTE, t.escalated_at, t.resolved_at), NULL)) avg_minutes FROM support_tickets t JOIN users u ON u.id=t.owner_id WHERE t.escalated_at IS NOT NULL GROUP BY t.owner_id, u.first_name, u.last_name, u.designation ORDER BY pending DESC, ongoing DESC");
  return ['rows' => $rows, 'counts' => array_map('intval', $c ?: []) + ['mine' => $mine], 'avg_resolve_minutes' => $res === null ? null : (int) $res, 'avg_first_minutes' => $first === null ? null : (int) $first,
    'by_desk' => array_map(fn($d) => $d + ['name' => SUP_DESKS[$d['desk']][0] ?? $d['desk']], $byDesk), 'by_staff' => $byStaff, 'desks' => array_map(fn($d) => $d[0], SUP_DESKS), 'status' => SUP_STATUS];
});
route('GET', '/hq/support/(\d+)', function ($id) {
  require_hq(); $t = sup_ticket((int) $id);
  $ev = rows('SELECT e.*, CONCAT(u.first_name," ",u.last_name) who_name FROM support_events e LEFT JOIN users u ON u.id=e.actor_id WHERE e.ticket_id=? ORDER BY e.id', [(int) $id]);
  $acct = $t['user_id'] ? row('SELECT id, first_name, last_name, email, phone, role, network, member_no, designation FROM users WHERE id=?', [(int) $t['user_id']]) : null;
  if ($acct && str_ends_with((string) $acct['email'], '.invalid')) $acct['email'] = '';
  $staff = rows("SELECT id, CONCAT(first_name,' ',last_name) name, designation, staff_role FROM users WHERE role IN ('super_admin','hq_admin') AND status='active' AND archived_at IS NULL ORDER BY first_name");
  return ['ticket' => sup_hq_row($t), 'events' => $ev, 'account' => $acct, 'staff' => $staff, 'desks' => array_map(fn($d) => $d[0], SUP_DESKS), 'status' => SUP_STATUS];
});
/** Staff work on a case: reply to the person, add a private note, change the status, pass it to another desk or colleague. */
route('POST', '/hq/support/(\d+)', function ($id) {
  $me = require_hq(); $t = sup_ticket((int) $id); $b = body(); $act = (string) ($b['action'] ?? ''); $txt = mb_substr(trim((string) ($b['text'] ?? '')), 0, 4000);
  $mark = fn() => q('UPDATE support_tickets SET first_staff_at=COALESCE(first_staff_at,?) WHERE id=?', [now(), (int) $id]);
  $name = trim($me['first_name'] . ' ' . $me['last_name']);
  switch ($act) {
    case 'reply':
      if (mb_strlen($txt) < 2) fail(422, 'Write your reply.', 'text');
      sup_event((int) $id, (int) $me['id'], 'staff', $txt);
      if (in_array($t['status'], ['pending', 'ai'], true)) { q("UPDATE support_tickets SET status='ongoing', escalated_at=COALESCE(escalated_at,?) WHERE id=?", [now(), (int) $id]); sup_event((int) $id, (int) $me['id'], 'status', $name . ' is working on it: On going.'); }
      if (!empty($b['resolve'])) { q("UPDATE support_tickets SET status='resolved', resolved_at=?, resolved_by=? WHERE id=?", [now(), (int) $me['id'], (int) $id]); sup_event((int) $id, (int) $me['id'], 'status', 'Resolved by ' . $name . '.'); }
      $mark(); sup_tell_person(row('SELECT * FROM support_tickets WHERE id=?', [(int) $id]), !empty($b['resolve']) ? 'Headquarters replied and marked it resolved' : 'Headquarters replied');
      break;
    case 'note': if (mb_strlen($txt) < 2) fail(422, 'Write the note.', 'text'); sup_event((int) $id, (int) $me['id'], 'note', $txt, true); $mark(); break;
    case 'status':
      $to = (string) ($b['status'] ?? ''); if (!in_array($to, ['pending', 'ongoing', 'resolved'], true)) fail(422, 'Choose Pending, On going or Resolved.', 'status');
      q('UPDATE support_tickets SET status=?, resolved_at=?, resolved_by=?, escalated_at=COALESCE(escalated_at,?) WHERE id=?', [$to, $to === 'resolved' ? now() : null, $to === 'resolved' ? (int) $me['id'] : null, now(), (int) $id]);
      sup_event((int) $id, (int) $me['id'], 'status', SUP_STATUS[$to] . ' (' . $name . ')' . ($txt !== '' ? ': ' . $txt : '') . '.');
      $mark(); if ($to !== 'pending') sup_tell_person(row('SELECT * FROM support_tickets WHERE id=?', [(int) $id]), $to === 'resolved' ? 'marked resolved' : 'a staff member is working on it');
      break;
    case 'assign':      // to a desk (its staff member) or to a named colleague
      $d = (string) ($b['desk'] ?? ''); $o = (int) ($b['owner_id'] ?? 0);
      if ($o) {
        if (!val("SELECT 1 FROM users WHERE id=? AND role IN ('super_admin','hq_admin') AND status='active'", [$o])) fail(422, 'Choose a member of HQ staff.', 'owner');
        q('UPDATE support_tickets SET owner_id=?, desk=IF(?<>"",?,desk), status=IF(status="ai","pending",status), escalated_at=COALESCE(escalated_at,?) WHERE id=?', [$o, $d, $d, now(), (int) $id]);
        $on = trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [$o]));
        sup_event((int) $id, (int) $me['id'], 'assigned', $name . ' passed it to ' . $on . ($txt !== '' ? ': ' . $txt : '') . '.');
        if ($o !== (int) $me['id']) sup_tell_staff(row('SELECT * FROM support_tickets WHERE id=?', [(int) $id]), $o, 'Help request passed to you');
      } elseif (isset(SUP_DESKS[$d])) { sup_escalate($t, $d, (bool) $t['urgent'], (int) $me['id'], $name . ' passed it on' . ($txt !== '' ? ': ' . $txt : '')); }
      else fail(422, 'Choose a desk or a colleague.', 'assign');
      $mark(); break;
    default: fail(422, 'Unknown action.', 'action');
  }
  log_activity((int) $me['id'], $t['user_id'] ? (int) $t['user_id'] : null, 'support_' . $act, $t['ref']);
  return ['ok' => true, 'ticket' => sup_hq_row(row('SELECT * FROM support_tickets WHERE id=?', [(int) $id]))];
});
route('GET', '/hq/support/desks', function () {
  require_hq(); $roles = [];
  foreach (STAFF_ROLES as $code => $r) $roles[] = ['code' => $code, 'name' => $r['name'] . ' · ' . $r['designation'], 'filled' => (int) val("SELECT COUNT(*) FROM users WHERE staff_role=? AND status='active' AND archived_at IS NULL", [$code])];
  $roles[] = ['code' => 'official', 'name' => 'Official WDOS account (' . SUP_OFFICIAL_EMAIL . ')', 'filled' => sup_official() ? 1 : 0];
  $d = sup_desks(); $out = [];
  foreach (SUP_DESKS as $k => [$n, , $cov]) { $o = sup_owner_for($k); $out[] = ['key' => $k, 'name' => $n, 'covers' => $cov, 'role' => $d[$k], 'owner' => $o ? trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [$o])) : '']; }
  return ['desks' => $out, 'roles' => $roles];
});
route('POST', '/hq/support/desks', function () {
  $me = require_hq(); if (($me['role'] ?? '') !== 'super_admin' && !in_array($me['staff_role'] ?? '', ['admin_head', 'it_lead', 'founder'], true)) fail(403, 'Only the Head of Administration, the IT Lead or the Founder can change the desks.', 'forbidden');
  $in = (array) (body()['desks'] ?? []); $ok = array_merge(array_keys(STAFF_ROLES), ['official']); $d = [];
  foreach ($in as $k => $v) if (isset(SUP_DESKS[$k]) && in_array($v, $ok, true)) $d[$k] = $v;
  q('INSERT INTO app_settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', ['support_desks', json_encode($d)]);
  log_activity((int) $me['id'], null, 'support_desks', json_encode($d)); return ['ok' => true];
});
/** Test data can be removed: a super admin or the IT Lead deletes a test request with its history. */
route('POST', '/hq/support/(\d+)/delete', function ($id) {
  $me = require_hq(); if (($me['role'] ?? '') !== 'super_admin' && ($me['staff_role'] ?? '') !== 'it_lead') fail(403, 'Only the IT Lead can delete a help request.', 'forbidden');
  if (empty(body()['confirm'])) fail(422, 'Tick the box to confirm. This deletes the request and its history for good.', 'confirm');
  $t = sup_ticket((int) $id); q('DELETE FROM support_events WHERE ticket_id=?', [(int) $id]); q('DELETE FROM support_tickets WHERE id=?', [(int) $id]);
  log_activity((int) $me['id'], null, 'support_deleted', $t['ref']); return ['ok' => true];
});
