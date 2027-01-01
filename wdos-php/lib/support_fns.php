<?php
declare(strict_types=1);
/* v109.141: WDOS Help and Support, the helpers. The AI answers from WDOS's own knowledge only. What it cannot answer, or what the person
 * says did not help, goes to the HQ desk responsible: the staff member is notified in WDOS and by email, and the case is kept with its
 * whole history for the HQ dashboard. Desks follow the staff roles, so a change of person in a role needs no change here. */

const SUP_STATUS = ['ai' => 'Answered by WDOS', 'pending' => 'Pending', 'ongoing' => 'On going', 'resolved' => 'Resolved'];
/** desk => [name, staff role that answers it by default, what it covers: the AI routes with this] */
const SUP_DESKS = [
  'tech'        => ['Sign-in, account and technical problems', 'it_lead', 'cannot sign in, password or PIN, account, phone number or email change, app not working, error messages, pages not loading, the WDOS app, the Institute app sign-in'],
  'learning'    => ['WODDI Institute, courses and certificates', 'wnnn_lead', 'Institute courses, cohorts, admission, lessons, assessments, certificates, the Institute app content'],
  'wnnn'        => ['WNNN (young women aged 18 to 29)', 'wnnn_lead', 'WNNN membership, WNNN leaders and WNNN activities'],
  'reports'     => ['Monthly reports, programmes and monitoring', 'me_officer', 'monthly reports, programme figures, monitoring and evaluation, leader learning progress, data on the dashboards'],
  'admin'       => ['Friends of WODDI, partners, documents and privacy', 'admin_head', 'Friends of WODDI applications, partnerships and institutions, official letters, documents, data protection and privacy, complaints about staff or leaders'],
  'membership'  => ['Membership, chapters, leaders and general enquiries', 'admin_ops', 'joining WGMN, membership records, chapter placement, moving to another place, volunteer leaders and Envoys, meetings, events, general enquiries'],
  'safeguarding'=> ['Safety, abuse or a confidential concern', 'admin_head', 'someone is in danger, abuse, harassment, exploitation, threats, safeguarding of a child or a woman'],
  'founder'     => ['A matter for the Founder', 'founder', 'only when the person asks for the Founder herself, or HQ sends the matter to her'],
  'general'     => ['WODDI Headquarters (official WDOS account)', 'official', 'anything that fits no other desk'],
];
const SUP_OFFICIAL_EMAIL = 'woddi.org@gmail.com';      // the official WDOS account: the general desk and the backup for every desk

function sup_desks(): array {      // HQ may move a desk to another staff role in Help and support > Desks
  $d = array_map(fn($x) => $x[1], SUP_DESKS);
  try { $o = json_decode((string) val("SELECT v FROM app_settings WHERE k='support_desks'"), true); if (is_array($o)) foreach ($o as $k => $v) if (isset($d[$k]) && is_string($v)) $d[$k] = $v; } catch (Throwable $e) { /* defaults */ }
  return $d;
}
function sup_official(): ?int {
  $id = val("SELECT id FROM users WHERE email=? AND role IN ('super_admin','hq_admin') AND status='active' LIMIT 1", [SUP_OFFICIAL_EMAIL]);
  if (!$id) $id = val("SELECT id FROM users WHERE role='super_admin' AND status='active' ORDER BY id LIMIT 1");
  return $id ? (int) $id : null;
}
/** The staff member who answers a desk: the first active HQ account with the desk's staff role; the official account if nobody holds it. */
function sup_owner_for(string $desk): ?int {
  $role = sup_desks()[$desk] ?? 'official';
  if ($role !== 'official') {
    $id = val("SELECT id FROM users WHERE staff_role=? AND role IN ('super_admin','hq_admin') AND status='active' AND archived_at IS NULL ORDER BY id LIMIT 1", [$role]);
    if ($id) return (int) $id;
  }
  return sup_official();
}
function sup_who(?array $u): string {
  if (!$u) return 'visitor';
  if (is_hq($u)) return 'hq';
  if (($u['role'] ?? '') === 'friend') return 'friend';
  if (function_exists('vc_is_envoy') && vc_is_envoy($u)) return 'envoy';
  if (function_exists('work_seat') && work_seat($u)) return 'leader';
  return 'member';
}
function sup_event(int $tid, ?int $actor, string $kind, string $body, bool $private = false): void {
  ins('INSERT INTO support_events (ticket_id,actor_id,kind,body,private,created_at) VALUES (?,?,?,?,?,?)', [$tid, $actor, $kind, mb_substr($body, 0, 6000), $private ? 1 : 0, now()]);
  q('UPDATE support_tickets SET updated_at=? WHERE id=?', [now(), $tid]);
}
function sup_ref(int $id): string { return 'HS-' . gmdate('Y') . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT); }

/** Words that mean someone may be in danger: such a request goes straight to a person, marked urgent, whatever the AI says. */
function sup_is_safeguarding(string $t): bool {
  return (bool) preg_match('/\b(abuse[ds]?|abusing|rape[ds]?|assault|beat(s|en|ing)? me|hit(s|ting)? me|threat(en|ened|ening|s)?|harass(ed|ment|ing)?|exploit(ed|ation)?|traffick|danger|unsafe|kill|suicide|violence|violent|molest|viol[ée]e?|violence|menace|abus|amea[çc]a|viol[eê]ncia|unyanyasaji|vitisho|ubakaji|تحرش|اعتداء|عنف|تهديد|اغتصاب)\b/iu', $t);
}
/** Without the AI: a first guess at the desk from the words used. */
function sup_guess_desk(string $t): string {
  $t = mb_strtolower($t);
  $m = ['tech' => 'sign in|sign-in|login|log in|password|pin\b|account|error|not working|cannot open|can\'t open|app|page|crash|otp|code|email address|phone number',
    'learning' => 'institute|course|lesson|certificate|cohort|assessment|class|study|learn', 'wnnn' => '\bwnnn\b|young women|18 to 29',
    'reports' => 'report|monitoring|evaluation|figures|data', 'admin' => 'friend of woddi|friends of woddi|partner|institution|letter|document|privacy|complain|data protection',
    'membership' => 'member|chapter|join|registration|register|leader|envoy|meeting|event|wgmn', 'founder' => 'founder|her excellency|nneoma'];
  foreach ($m as $desk => $re) if (preg_match('/' . $re . '/u', $t)) return $desk;
  return 'general';
}

/** The AI's answer, from WDOS's knowledge only. Returns [answered, answer, desk, urgent]. Never throws. */
function sup_ai(?array $u, string $question, string $lang, array $history): array {
  $desk = sup_guess_desk($question); $urgent = sup_is_safeguarding($question);
  if ($urgent) return [false, '', 'safeguarding', true];
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return [false, '', $desk, false];
  $hq = $u && is_hq($u); $ln = defined('AI_LANG_NAMES') && isset(AI_LANG_NAMES[$lang]) ? AI_LANG_NAMES[$lang] : 'English';
  $kb = []; try { $kb = kb_search($question, $hq, 7); } catch (Throwable $e) { $kb = []; }
  $ctx = ['how_wdos_works' => $kb, 'help_facts' => SUP_FACTS, 'who_is_asking' => sup_who($u)];
  if ($u && !in_array(sup_who($u), ['visitor', 'friend'], true) && function_exists('kb_live')) { try { $ctx['her_live_picture'] = kb_live($u); } catch (Throwable $e) { /* left out */ } }
  $desks = []; foreach (SUP_DESKS as $k => [$name, , $covers]) if ($k !== 'founder') $desks[$k] = $name . ': ' . $covers;
  $sys = "You are WDOS Help, the support assistant of WDOS, the digital home of WODDI (Women of Divine Destiny Initiative) and its two women's networks, WGMN (30 and above) and WNNN (18 to 29). "
    . "Answer in $ln using ONLY the WDOS material given. Never invent a rule, a date, a figure, a person, a phone number or a screen. Never ask for or repeat a password, PIN or sign-in code. "
    . "Name screens by their menu names, never by web addresses or paths. Be warm, plain and short: two to six sentences, or short numbered steps. No markdown symbols, no em dashes. "
    . "If the material does not clearly answer the question, or the person needs a human to act (change a record, approve, decide, fix an error on WDOS's side, investigate), set answered to false. "
    . "Choose the desk that should handle it from: " . json_encode($desks, JSON_UNESCAPED_UNICODE) . ". "
    . "Set urgent to true if anyone may be unsafe. Reply with JSON only: {\"answered\": true or false, \"answer\": \"...\", \"desk\": \"one desk key\", \"urgent\": true or false}. "
    . "When answered is false, the answer is one kind sentence saying you are passing the question to the right person at WODDI Headquarters.";
  $usr = ($history ? "Earlier in this conversation:\n" . implode("\n", array_map(fn($h) => (($h['who'] ?? '') === 'ai' ? 'WDOS Help: ' : 'Person: ') . mb_substr((string) ($h['text'] ?? ''), 0, 400), array_slice($history, -4))) . "\n\n" : '')
    . "=== WDOS MATERIAL ===\n" . json_encode($ctx, JSON_UNESCAPED_UNICODE) . "\n=== END ===\nTheir question: " . $question;
  try { $r = Ai::chat('support_help', $sys, $usr, ['class' => 'aggregate', 'max_tokens' => 700, 'ttl' => 0, 'user_id' => $u ? (int) $u['id'] : 0]); } catch (Throwable $e) { return [false, '', $desk, false]; }
  if (empty($r['ok'])) return [false, '', $desk, false];
  $txt = trim((string) $r['text']); if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
  $j = json_decode($txt, true); if (!is_array($j)) return [false, '', $desk, false];
  $a = str_replace(['—', '–', '**', '#'], [',', '-', '', ''], trim((string) ($j['answer'] ?? '')));
  $d = isset(SUP_DESKS[$j['desk'] ?? '']) && ($j['desk'] ?? '') !== 'founder' ? $j['desk'] : $desk;
  $ok = !empty($j['answered']) && mb_strlen($a) >= 20;
  return [$ok, $a, !empty($j['urgent']) ? 'safeguarding' : $d, !empty($j['urgent'])];
}

/** Facts the AI may use about help itself and the commonest questions. */
const SUP_FACTS = [
  'Help and support is inside WDOS: open Help and support from the menu, or from the Help link on any public page. The AI answers first. If it cannot, it sends the question to the right person at WODDI Headquarters, who replies in WDOS and by email.',
  'Each request has a reference that starts with HS-. Its status is Pending (waiting for a staff member), On going (a staff member is working on it) or Resolved. The person can add a message to her request at any time.',
  'Forgot password: on the sign-in page choose Forgot password. WDOS never asks for a one-time code to join or sign in, and no one from WODDI will ever ask for a password or PIN.',
  'Joining a women\'s network is free: choose the language first, then WGMN for women aged 30 and above or WNNN for young women aged 18 to 29, on woddicrm.org. Each woman registers for herself.',
  'Friends of WODDI: men, women and institutions register at woddicrm.org/friends as an Individual Friend or an Institutional Friend. Registration is free. HQ reviews each application. The applicant keeps her application reference (FA-) and can check her status by signing in; a Friend ID (FOW-) is given on approval.',
  'A member with no chapter yet is still a full member. WDOS places her when a chapter near her has room. She should check that her place is filled in under Settings.',
  'The WODDI Institute offers tuition-free online courses to eligible WGMN and WNNN members at woddiinstitute.com. The 2027 learning cycles are February to April, June to August and September to November.',
  'Volunteer leaders submit their monthly report from Reports in WDOS.',
  'If someone is in immediate danger, they should contact local emergency services first.',
];

/** Send a case to its desk: notify the staff member in WDOS and by email. */
function sup_escalate(array $t, string $desk, bool $urgent, ?int $actor = null, string $why = ''): array {
  $owner = sup_owner_for($desk);
  q("UPDATE support_tickets SET desk=?, urgent=GREATEST(urgent,?), owner_id=?, status=IF(status IN ('ai','resolved'),'pending',status), escalated_at=COALESCE(escalated_at,?) WHERE id=?", [$desk, $urgent ? 1 : 0, $owner, now(), (int) $t['id']]);
  $t = row('SELECT * FROM support_tickets WHERE id=?', [(int) $t['id']]);
  $deskName = SUP_DESKS[$desk][0] ?? $desk; $ownerName = $owner ? trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [$owner])) : 'nobody';
  sup_event((int) $t['id'], $actor, 'escalated', 'Sent to ' . $deskName . ($owner ? ' (' . $ownerName . ')' : '') . ($why !== '' ? ': ' . $why : '') . '.', false);
  if ($owner) sup_tell_staff($t, $owner, $urgent ? 'URGENT help request' : 'Help request');
  if ($urgent && ($f = sup_owner_for('founder')) && $f !== $owner) notify($f, 'account', 'Urgent help request ' . $t['ref'], $deskName, '#/hq/support/' . (int) $t['id']);
  return $t;
}
function sup_tell_staff(array $t, int $staffId, string $label): void {
  $s = row('SELECT id, email, first_name FROM users WHERE id=?', [$staffId]); if (!$s) return;
  $who = ['member' => 'a member', 'leader' => 'a volunteer leader', 'envoy' => 'a WODDI Envoy', 'friend' => 'a Friend of WODDI', 'hq' => 'an HQ colleague', 'visitor' => 'a visitor who is not signed in'][$t['who']] ?? 'someone';
  notify($staffId, 'account', $label . ' ' . $t['ref'] . ' for you', mb_substr((string) $t['question'], 0, 140), '#/hq/support/' . (int) $t['id']);
  $to = (string) $s['email'];
  if ($to !== '' && !str_ends_with($to, '.invalid')) {
    $ok = mail_queue($to, (string) $s['first_name'], $label . ' ' . $t['ref'] . ': please attend to it', mail_wrap($label . ' for you',
      '<p>Dear ' . htmlspecialchars((string) $s['first_name']) . ',</p><p>WDOS Help has passed you a request from ' . $who . ' (' . htmlspecialchars((string) ($t['name'] ?: 'name not given')) . ').</p>'
      . '<p style="background:#fbeef4;padding:12px;border-radius:10px">' . nl2br(htmlspecialchars(mb_substr((string) $t['question'], 0, 1500))) . '</p>'
      . '<p>Desk: <b>' . htmlspecialchars(SUP_DESKS[$t['desk']][0] ?? $t['desk']) . '</b>. Reference: <b>' . htmlspecialchars($t['ref']) . '</b>. Open it in WDOS to reply, mark it On going or Resolved, or pass it to a colleague.</p>',
      'Open the request in WDOS', app_origin() . '/#/hq/support/' . (int) $t['id']));
    sup_event((int) $t['id'], null, 'email', $ok ? 'Email sent to ' . $s['first_name'] . '.' : 'WDOS could not email ' . $s['first_name'] . '; the WDOS notice was sent.', true);
    if (function_exists('after_response')) after_response(fn() => mail_drain(4));
  }
}
/** Tell the person that HQ replied or changed her request. */
function sup_tell_person(array $t, string $what): void {
  $link = app_origin() . '/#/support/' . ($t['user_id'] ? 'r/' . (int) $t['id'] : 't/' . $t['token']);
  if ($t['user_id']) notify((int) $t['user_id'], 'account', 'Help and support: ' . $what . ' (' . $t['ref'] . ')', '', $t['user_id'] ? '#/support/r/' . (int) $t['id'] : '#/support');
  $to = $t['email'] ?: ($t['user_id'] ? (string) val('SELECT email FROM users WHERE id=?', [(int) $t['user_id']]) : '');
  if ($to !== '' && !str_ends_with($to, '.invalid') && filter_var($to, FILTER_VALIDATE_EMAIL)) {
    mail_queue($to, (string) $t['name'], 'WODDI Help and support: ' . $what . ' (' . $t['ref'] . ')', mail_wrap('An update on your help request',
      '<p>WODDI Headquarters has an update on your help request <b>' . htmlspecialchars($t['ref']) . '</b>: ' . htmlspecialchars($what) . '.</p><p>Open it in WDOS to read it and reply.</p>', 'Open my request', $link));
    if (function_exists('after_response')) after_response(fn() => mail_drain(4));
  }
}
/** What the person may see: her question, the AI's answer, HQ's replies and status changes. Private notes never. */
function sup_public(array $t): array {
  $ev = rows('SELECT e.kind, e.body, e.created_at, e.actor_id, u.first_name FROM support_events e LEFT JOIN users u ON u.id=e.actor_id WHERE e.ticket_id=? AND e.private=0 ORDER BY e.id', [(int) $t['id']]);
  return ['id' => (int) $t['id'], 'ref' => $t['ref'], 'status' => $t['status'], 'status_label' => SUP_STATUS[$t['status']] ?? $t['status'], 'desk' => SUP_DESKS[$t['desk']][0] ?? $t['desk'],
    'question' => $t['question'], 'created_at' => $t['created_at'], 'updated_at' => $t['updated_at'], 'escalated' => (bool) $t['escalated_at'], 'urgent' => (bool) $t['urgent'],
    'messages' => array_map(fn($e) => ['kind' => $e['kind'], 'body' => $e['body'], 'at' => $e['created_at'], 'from' => in_array($e['kind'], ['staff'], true) ? trim((string) $e['first_name']) . ' (WODDI HQ)' : ($e['kind'] === 'ai' ? 'WDOS Help' : ($e['kind'] === 'reply' || $e['kind'] === 'question' ? 'You' : 'WDOS'))], $ev)];
}
/** Every 5 minutes with the server timer: a pending case nobody has touched for 48 hours is sent again to its owner and to the official account. */
function support_tick(): void {
  try {
    if (!claim_send('support_tick:' . gmdate('Y-m-d-H'))) return;
    $old = rows("SELECT * FROM support_tickets WHERE status='pending' AND first_staff_at IS NULL AND escalated_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 48 HOUR) AND (SELECT COUNT(*) FROM support_events e WHERE e.ticket_id=support_tickets.id AND e.kind='reminder')=0 LIMIT 20");
    foreach ($old as $t) {
      sup_event((int) $t['id'], null, 'reminder', 'No staff action for 48 hours: reminded the owner and the official WDOS account.', true);
      if ($t['owner_id']) sup_tell_staff($t, (int) $t['owner_id'], 'Reminder: help request');
      if (($o = sup_official()) && $o !== (int) $t['owner_id']) sup_tell_staff($t, $o, 'Waiting 48 hours: help request');
    }
  } catch (Throwable $e) { error_log('[wdos support] ' . $e->getMessage()); }
}
