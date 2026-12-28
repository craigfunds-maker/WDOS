<?php
declare(strict_types=1);
/* Leadership structure (every seat in scope, filled or vacant), appointment acceptance and guided onboarding. */

route('GET', '/structure', function () {
  $u = require_user(); $seat = work_seat($u);
  if (!is_hq($u) && !$seat) fail(403, 'The leadership structure opens for volunteer leaders and WODDI HQ.', 'forbidden');
  $path = $seat ? $seat['unit_path'] : '/'; $nets = $seat ? [$seat['network']] : ['WGMN', 'WNNN'];
  $steps = (int) val('SELECT COUNT(*) FROM onboarding_steps WHERE is_active=1 AND required=1');
  $filled = rows("SELECT s.id seat_id, s.user_id, s.network, s.position_code, s.area_label, s.status, s.acceptance, s.he_for_she, s.starts_at, p.level, p.rank_no, ou.id unit_id, ou.name unit, ou.level unit_level, ou.country_code, ou.path,
        u.first_name, u.last_name, u.has_photo, u.last_seen_at, CASE WHEN s.network='WNNN' THEN p.title_wnnn ELSE p.title_wgmn END title,
        (SELECT COUNT(*) FROM onboarding_progress op JOIN onboarding_steps os ON os.code=op.step_code AND os.is_active=1 AND os.required=1 WHERE op.user_id=s.user_id) ob_done
      FROM seats s JOIN positions p ON p.code=s.position_code JOIN org_units ou ON ou.id=s.org_unit_id JOIN users u ON u.id=s.user_id
      WHERE s.ends_at IS NULL AND ou.path LIKE ? AND s.network IN ('" . implode("','", $nets) . "') ORDER BY ou.path, p.rank_no", [$path . '%']);
  $out = []; $have = [];
  foreach ($filled as $f) {
    $have[$f['network'] . '|' . $f['unit_id'] . '|' . $f['position_code']] = true;
    $out[] = ['kind' => 'filled', 'network' => $f['network'], 'level' => $f['level'], 'position' => $f['position_code'], 'title' => $f['title'], 'unit' => $f['unit'], 'unit_id' => (int) $f['unit_id'], 'country_code' => $f['country_code'],
      'area' => $f['area_label'], 'status' => $f['status'], 'acceptance' => $f['acceptance'], 'since' => $f['starts_at'], 'rank' => (int) $f['rank_no'],
      'holder' => ['id' => (int) $f['user_id'], 'first_name' => $f['first_name'], 'last_name' => $f['last_name'], 'has_photo' => (int) $f['has_photo'], 'last_seen_at' => $f['last_seen_at']],
      'onboarding' => $f['acceptance'] !== '' ? [(int) $f['ob_done'], $steps] : null];
  }
  // Vacant seats can only be named where the place itself is on the list: countries, and states where they are loaded.
  /* The 81 countries WODDI's structure was drawn up for always show their seats. The other countries of the world were added in v105 so that
     any woman can register; each joins the structure as soon as it has a member or an appointed leader. */
  $active = array_flip(explode(' ', STRUCTURE_COUNTRIES));
  foreach (rows("SELECT DISTINCT country_code c FROM users WHERE status<>'pending_profile' AND country_code<>'' UNION SELECT DISTINCT ou.country_code FROM seats s JOIN org_units ou ON ou.id=s.org_unit_id WHERE s.ends_at IS NULL") as $r) $active[$r['c']] = true;
  $lead = ['country' => 'country_rep', 'state_region' => 'state_coordinator']; $rank = ['country' => 1, 'state_region' => 3];
  foreach (rows("SELECT id, name, level, country_code FROM org_units WHERE level IN ('country','state_region') AND path LIKE ? ORDER BY path", [$path . '%']) as $ou) {
    if ($seat && $seat['position_level'] === $ou['level'] && (int) $seat['org_unit_id'] === (int) $ou['id']) continue;
    if ($ou['level'] === 'country' && !isset($active[$ou['country_code']])) continue;      // a country added for registration only shows its vacant seats once WODDI is present there
    foreach ($nets as $net) {
      if (isset($have[$net . '|' . $ou['id'] . '|' . $lead[$ou['level']]])) continue;
      $out[] = ['kind' => 'vacant', 'network' => $net, 'level' => $ou['level'], 'position' => $lead[$ou['level']], 'title' => position_title($lead[$ou['level']], $net), 'unit' => $ou['name'], 'unit_id' => (int) $ou['id'],
        'country_code' => $ou['country_code'], 'area' => '', 'status' => 'vacant', 'acceptance' => '', 'since' => null, 'rank' => $rank[$ou['level']], 'holder' => null, 'onboarding' => null];
    }
  }
  $countries = rows("SELECT country_code code, name FROM org_units WHERE level='country' AND path LIKE ? ORDER BY name", [$path . '%']);
  $countries = array_values(array_filter($countries, fn($c) => isset($active[$c['code']])));
  return ['rows' => $out, 'countries' => $countries, 'networks' => $nets, 'is_hq' => is_hq($u), 'scope' => $seat ? seat_title($seat) : 'All of WODDI'];
});

/* ------------------------------------------------- appointment acceptance -- */
route('GET', '/appointment', function () {
  $u = require_user(); $seat = work_seat($u);
  if (!$seat) return ['seat' => null];
  return ['seat' => ['title' => seat_title($seat), 'network' => $seat['network'], 'status' => $seat['status'], 'acceptance' => $seat['acceptance'] ?? '', 'accepted_at' => $seat['accepted_at'] ?? null, 'since' => $seat['starts_at']], 'doc' => '/assets/docs/volunteer-agreement.html'];
});
route('POST', '/appointment', function () {
  $u = require_user(); $seat = work_seat($u);
  if (!$seat || !in_array($seat['acceptance'] ?? '', ['pending', 'declined'], true)) fail(409, 'There is no appointment waiting for your answer.', 'none');
  $accept = !empty(body()['accept']);
  q('UPDATE seats SET acceptance=?, accepted_at=? WHERE id=?', [$accept ? 'accepted' : 'declined', $accept ? now() : null, (int) $seat['id']]);
  log_activity((int) $u['id'], (int) $u['id'], $accept ? 'agreement_accepted' : 'agreement_declined', seat_title($seat));
  if (!$accept && function_exists('pl_declined') && pl_declined((int) $u['id'], (int) $seat['id'])) {      // v109.131: a placement offer declined: back on the waiting list
    notify_hq('appointment', work_name($u) . ' declined the placement offered', seat_title($seat) . ' (' . $seat['network'] . '). She stays on the waiting list for the seat she applied for.', '#/members/' . $u['id']);
    return ['ok' => true, 'acceptance' => 'declined', 'waiting_list' => true];
  }
  notify_hq('appointment', work_name($u) . ($accept ? ' accepted the appointment' : ' declined the Agreement'), seat_title($seat) . ' (' . $seat['network'] . ').', '#/members/' . $u['id']);
  after_response(fn() => push_drain(10));
  return ['ok' => true, 'acceptance' => $accept ? 'accepted' : 'declined'];
});

/* ------------------------------------------------------------- onboarding -- */
function onboarding_state(int $userId): array {
  $steps = rows('SELECT s.code, s.seq, s.title, s.detail, s.mode, s.doc_url, s.href, s.min_seconds, s.required, p.done_at, p.note FROM onboarding_steps s
                 LEFT JOIN onboarding_progress p ON p.step_code=s.code AND p.user_id=? WHERE s.is_active=1 ORDER BY s.seq, s.code', [$userId]);
  foreach ($steps as &$s) { $s['seq'] = (int) $s['seq']; $s['min_seconds'] = (int) $s['min_seconds']; $s['required'] = (int) $s['required'] === 1; }
  return $steps;
}
route('GET', '/onboarding', function () {
  $u = require_user(); $id = (int) $u['id']; $ro = false; $who = null;
  if (($pid = (int) ($_GET['user'] ?? 0)) && $pid !== $id) {
    $their = current_seat($pid); $mine = work_seat($u);
    $above = is_hq($u) || ($their && $mine && $mine['network'] === $their['network'] && (int) $mine['rank_no'] < (int) $their['rank_no'] && str_starts_with($their['unit_path'], $mine['unit_path']));
    if (!$above) fail(403, 'This onboarding record is outside your area.', 'forbidden');
    $p = row('SELECT first_name, last_name FROM users WHERE id=?', [$pid]); if (!$p) fail(404, 'That person was not found.', 'not_found');
    $id = $pid; $ro = true; $who = work_name($p) . ($their ? ', ' . seat_title($their) : '');
  }
  // v109.120: her reporting line, shown on the step itself, so she confirms it without leaving onboarding
  $line = []; try { $seat = current_seat($id); if ($seat && function_exists('fw_officers')) $line = fw_officers($seat);
    // v109.136: the first name on the list is the person she reports to: the principal leader of the level directly above
    if ($seat && function_exists('supervisor_of') && ($sp = supervisor_of($id))) { $line = array_values(array_filter($line, fn($x) => (int) $x['id'] !== (int) $sp['id'])); array_unshift($line, ['id' => $sp['id'], 'name' => trim($sp['first_name'] . ' ' . $sp['last_name']), 'title' => $sp['title'], 'place' => $sp['place']]); }
    elseif ($seat) $line = array_values(array_filter($line, fn($x) => (int) $x['id'] === 0));
    $line = array_slice($line, 0, 3); } catch (Throwable $e) { $line = []; }
  $me = row('SELECT first_name FROM users WHERE id=?', [$id]);
  return ['steps' => onboarding_state($id), 'read_only' => $ro, 'who' => $who, 'starter' => (int) val("SELECT COUNT(*) FROM onboarding_steps WHERE origin<>'starter'") === 0,
    'first_name' => (string) ($me['first_name'] ?? ''), 'reports_to' => $line, 'seat' => ($s = current_seat($id)) ? seat_title($s) : ''];
});
route('POST', '/onboarding/([a-z0-9_]{2,40})', function ($code) {
  $u = require_user(); $steps = onboarding_state((int) $u['id']); $cur = null;
  foreach ($steps as $s) if (!$s['done_at']) { $cur = $s; break; }
  if (!$cur) fail(409, 'You have completed your onboarding.', 'done');
  if ($cur['code'] !== $code) fail(409, 'Work through each step in order. The next one is: ' . $cur['title'] . '.', 'order');
  $secs = max(0, (int) (body()['seconds'] ?? 0)); $note = str_in('note', 600);
  /* v109.120 (Azeez, 17 Dec 2026: "make the onboarding very easy … something they should be able to finish in a go"): no reading
   * timers and no forced scrolling. Each step gives the key points and the full document stays one tap away; she confirms with one tap.
   * Only the order of the steps and the declaration remain: the declaration is a yes/no she always answers. */
  if ($cur['mode'] === 'declare' && $note === '') fail(422, 'Tell us if you have a conflict of interest, or tap "I have none".', 'note');
  q('INSERT INTO onboarding_progress (user_id,step_code,done_at,seconds,note) VALUES (?,?,?,?,?)', [(int) $u['id'], $code, now(), $secs, $note]);
  $left = count(array_filter($steps, fn($s) => !$s['done_at'] && $s['required'] && $s['code'] !== $code));
  if ($left === 0) { notify_hq('appointment', work_name($u) . ' completed onboarding', ($seat = work_seat($u)) ? seat_title($seat) : '', '#/members/' . $u['id']); after_response(fn() => push_drain(10)); }
  return ['ok' => true, 'left' => $left];
});

/* v109.119 (Azeez, 17 Dec 2026): after the onboarding fix of v109.118, every seated leader who has signed in but not finished her
 * onboarding is told once, in her WDOS language, that it now works and keeps her place. Phone, WDOS and email (a reminder is also emailed). */
const OB_FIXED_URL = '#/onboarding?fixed=1';
const OB_FIXED = [
  'en' => ['Your onboarding is working again', 'Sorry for the trouble. Open WDOS and tap Onboarding to continue where you stopped. WDOS now keeps your place on each step.'],
  'fr' => ['Votre intégration fonctionne à nouveau', 'Désolés pour ce désagrément. Ouvrez WDOS et appuyez sur Intégration pour reprendre là où vous vous êtes arrêtée. WDOS garde désormais votre progression à chaque étape.'],
  'pt' => ['A sua integração voltou a funcionar', 'Pedimos desculpa pelo incómodo. Abra o WDOS e toque em Integração para continuar onde parou. O WDOS guarda agora o seu progresso em cada passo.'],
  'ar' => ['خطوات التهيئة تعمل من جديد', 'نعتذر عن الإزعاج. افتحي WDOS واضغطي على التهيئة لتتابعي من حيث توقفتِ. يحفظ WDOS الآن موضعك في كل خطوة.'],
  'sw' => ['Hatua zako za kuanza zinafanya kazi tena', 'Samahani kwa usumbufu. Fungua WDOS na ugusa Utambulisho ili uendelee ulipoishia. Sasa WDOS inahifadhi ulipofika katika kila hatua.'],
];
function ob_fixed_waiting(): array {
  $req = array_column(rows('SELECT code FROM onboarding_steps WHERE is_active=1 AND required=1'), 'code'); if (!$req) return [];
  $in = implode(',', array_fill(0, count($req), '?'));
  return rows("SELECT u.id, u.first_name, u.last_name, u.lang, s.network FROM users u JOIN seats s ON s.user_id=u.id AND s.ends_at IS NULL AND s.status NOT IN ('on_leave','suspended')
      WHERE u.status='active' AND u.last_seen_at IS NOT NULL AND u.role<>'hq_admin'
      AND (SELECT COUNT(DISTINCT p.step_code) FROM onboarding_progress p WHERE p.user_id=u.id AND p.step_code IN ($in)) < ?
      AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.user_id=u.id AND n.url=?) GROUP BY u.id ORDER BY u.id", array_merge($req, [count($req), OB_FIXED_URL]));
}
route('GET', '/hq/onboarding/fixed-notice', function () { require_hq(); $w = ob_fixed_waiting();
  return ['waiting' => count($w), 'by_network' => array_count_values(array_column($w, 'network')), 'by_lang' => array_count_values(array_map(fn($x) => $x['lang'] ?: 'en', $w)),
    'sent' => (int) val('SELECT COUNT(DISTINCT user_id) FROM notifications WHERE url=?', [OB_FIXED_URL])]; });
route('POST', '/hq/onboarding/fixed-notice', function () { $me = require_hq(); $n = 0;
  foreach (ob_fixed_waiting() as $u) {
    [$title, $body] = OB_FIXED[$u['lang'] ?? 'en'] ?? OB_FIXED['en'];
    notify((int) $u['id'], 'reminder', $title, $body, OB_FIXED_URL);
    if (!val('SELECT 1 FROM notifications WHERE user_id=? AND url=?', [(int) $u['id'], OB_FIXED_URL]))      // her in-app notices are off: keep the mark so she is told once
      ins('INSERT INTO notifications (user_id,kind,title,body,url,created_at,read_at) VALUES (?,?,?,?,?,?,?)', [(int) $u['id'], 'reminder', $title, $body, OB_FIXED_URL, now(), now()]);
    $n++;
  }
  log_activity((int) $me['id'], null, 'onboarding_fixed_notice', $n . ' leaders told');
  after_response(function () { push_drain(60); if (function_exists('mail_drain')) mail_drain(30); });
  return ['ok' => true, 'sent' => $n];
});
