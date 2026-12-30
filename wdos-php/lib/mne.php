<?php
declare(strict_types=1);
/* v109.138 (Azeez, 30 Dec 2026). Two HQ pages in the Monitoring area:
 *  - Leader learning: "track leaders who is learning, the one who has gotten certified, the one who haven't started and be able to send a
 *    notification to them". The Personal Development Courses no longer show on the HQ dashboard; HQ follows the leaders instead.
 *  - The M&E dashboard for the Programme, Monitoring & Evaluation Officer (Catherine's checklist: "full authorised WDOS access to all
 *    dashboards, records and reports needed for monitoring, verification and evaluation"): both networks, every level to the chapter,
 *    reports, tasks, meetings, learning, programmes, targets and outreach, monthly trends, a verification queue and CSV exports.
 * Every figure is a count of real rows (demo accounts and seats HQ left out of the official counts are not counted). */

const MNE_COURSES = 12;
/** The official leadership seats (as on the HQ dashboard): serving, active, not left out of the counts, not a demo account. */
function mne_base(): string {
  return "FROM seats s JOIN users u ON u.id=s.user_id JOIN positions p ON p.code=s.position_code JOIN org_units o ON o.id=s.org_unit_id
          WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0 AND u.is_demo=0";
}
/** Filters from the page: network, country, level. Returns [sql, params] to add to mne_base(). */
function mne_filter(array $g): array {
  $w = ''; $p = [];
  $net = strtoupper((string) ($g['network'] ?? '')); if (in_array($net, ['WGMN', 'WNNN'], true)) { $w .= ' AND s.network=?'; $p[] = $net; }
  $cc = strtoupper((string) ($g['country'] ?? '')); if (preg_match('/^[A-Z]{2}$/', $cc)) { $w .= ' AND o.country_code=?'; $p[] = $cc; }
  $lv = (string) ($g['level'] ?? ''); if (in_array($lv, ['country', 'state_region', 'lga', 'community_cluster', 'chapter'], true)) { $w .= ' AND p.level=?'; $p[] = $lv; }
  return [$w, $p];
}
function mne_range(array $g): array {
  $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($g['from'] ?? '')) ? $g['from'] : gmdate('Y-m-d', time() - 29 * 86400);
  $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($g['to'] ?? '')) ? $g['to'] : gmdate('Y-m-d');
  if ($from > $to) [$from, $to] = [$to, $from];
  return [$from, $to];
}

/* ---- leader learning ---- */
function learn_rows(array $g): array {
  [$w, $p] = mne_filter($g);
  $list = rows("SELECT s.user_id id, MIN(u.first_name) first_name, MIN(u.last_name) last_name, MIN(u.has_photo) has_photo, MIN(u.email) email, MIN(u.last_seen_at) last_seen_at, MIN(s.network) network,
      MIN(o.country_code) country_code, MIN(CASE WHEN s.network='WNNN' THEN p.title_wnnn ELSE p.title_wgmn END) title, MIN(CASE WHEN s.area_label<>'' THEN s.area_label ELSE o.name END) area, MIN(p.rank_no) rk
    " . mne_base() . " $w GROUP BY s.user_id ORDER BY rk, first_name, last_name LIMIT 3000", $p);
  if (!$list) return [];
  $ids = implode(',', array_map(fn($r) => (int) $r['id'], $list));
  $mods = []; foreach (rows("SELECT user_id, COUNT(*) n, COUNT(DISTINCT course_no) c, MAX(completed_at) last FROM course_progress WHERE user_id IN ($ids) GROUP BY user_id") as $r) $mods[(int) $r['user_id']] = $r;
  $certs = []; foreach (rows("SELECT user_id, COUNT(*) n, MAX(issued_at) last FROM certificates WHERE revoked_at IS NULL AND user_id IN ($ids) GROUP BY user_id") as $r) $certs[(int) $r['user_id']] = $r;
  $nudge = []; foreach (rows("SELECT user_id, MAX(created_at) last, COUNT(*) n FROM learn_nudges WHERE user_id IN ($ids) GROUP BY user_id") as $r) $nudge[(int) $r['user_id']] = $r;
  $out = [];
  foreach ($list as $r) {
    $id = (int) $r['id']; $m = $mods[$id] ?? null; $c = $certs[$id] ?? null;
    $nc = (int) ($c['n'] ?? 0); $nm = (int) ($m['n'] ?? 0);
    $st = $nc >= MNE_COURSES ? 'certified' : ($nm > 0 || $nc > 0 ? 'learning' : 'not_started');
    $out[] = ['id' => $id, 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'has_photo' => (int) $r['has_photo'],
      'network' => $r['network'], 'country' => country_name((string) $r['country_code']) ?: (string) $r['country_code'], 'title' => (string) $r['title'], 'area' => (string) $r['area'],
      'modules' => $nm, 'courses_started' => (int) ($m['c'] ?? 0), 'certificates' => $nc, 'last_learning' => $m['last'] ?? null, 'last_certificate' => $c['last'] ?? null,
      'status' => $st, 'last_seen_at' => $r['last_seen_at'], 'nudged_at' => $nudge[$id]['last'] ?? null, 'nudges' => (int) ($nudge[$id]['n'] ?? 0), 'has_email' => (string) $r['email'] !== ''];
  }
  return $out;
}
route('GET', '/hq/learning', function () {
  require_hq(); $all = learn_rows($_GET); $st = (string) ($_GET['status'] ?? ''); $q = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
  $sum = ['leaders' => count($all), 'not_started' => 0, 'learning' => 0, 'certified' => 0, 'certificates' => 0, 'modules' => 0];
  $byNet = ['WGMN' => ['not_started' => 0, 'learning' => 0, 'certified' => 0], 'WNNN' => ['not_started' => 0, 'learning' => 0, 'certified' => 0]];
  foreach ($all as $r) { $sum[$r['status']]++; $sum['certificates'] += $r['certificates']; $sum['modules'] += $r['modules']; if (isset($byNet[$r['network']])) $byNet[$r['network']][$r['status']]++; }
  $list = array_values(array_filter($all, fn($r) => ($st === '' || $r['status'] === $st) && ($q === '' || mb_strpos(mb_strtolower($r['name'] . ' ' . $r['title'] . ' ' . $r['area'] . ' ' . $r['country']), $q) !== false)));
  $countries = []; foreach ($all as $r) $countries[$r['country']] = true; ksort($countries);
  return ['summary' => $sum, 'by_network' => $byNet, 'courses' => MNE_COURSES, 'modules_total' => MNE_COURSES * 5, 'leaders' => array_slice($list, 0, 1000), 'shown' => count($list),
    'countries' => array_values(array_filter(array_map(fn($r) => ['code' => $r['code'], 'name' => $r['name']], rows("SELECT DISTINCT o.country_code code, (SELECT c.name FROM org_units c WHERE c.level='country' AND c.country_code=o.country_code LIMIT 1) name " . mne_base() . ' ORDER BY name')), fn($c) => $c['code']))];
});
/** A reminder about the courses: in WDOS, on the phone and by email, worded for where she is. */
route('POST', '/hq/learning/notify', function () {
  $u = require_hq(); $b = body();
  $ids = array_values(array_unique(array_filter(array_map('intval', is_array($b['ids'] ?? null) ? $b['ids'] : []))));
  if (!$ids) fail(422, 'Choose the leaders to remind.', 'ids');
  if (count($ids) > 1500) fail(422, 'Remind at most 1,500 leaders at a time.', 'ids');
  $note = trim(str_in('note', 600));
  $byId = []; foreach (learn_rows([]) as $r) $byId[$r['id']] = $r;
  $sent = 0; $mailed = 0; $skipped = 0;
  foreach ($ids as $id) {
    $r = $byId[$id] ?? null; if (!$r) { $skipped++; continue; }
    if ($r['status'] === 'certified') { $skipped++; continue; }
    if ($r['nudged_at'] && strtotime($r['nudged_at'] . ' UTC') > time() - 20 * 3600) { $skipped++; continue; }      // at most one reminder a day
    [$title, $text] = $r['status'] === 'not_started'
      ? ['Your Personal Development Courses are waiting', $r['first_name'] . ', as ' . $r['title'] . ' you can start the WODDI Volunteer Leadership Personal Development Courses today. Each lesson is short, and you earn a certificate for every course you pass.']
      : ['Keep going with your courses', $r['first_name'] . ', you have finished ' . $r['modules'] . ' of ' . (MNE_COURSES * 5) . ' lessons and earned ' . $r['certificates'] . ' of ' . MNE_COURSES . ' certificates. Continue where you stopped.'];
    if ($note !== '') $text .= ' ' . $note;
    notify($id, 'reminder', $title, $text, '#/courses');
    if ($r['has_email'] && ($em = (string) val('SELECT email FROM users WHERE id=?', [$id])) && mail_queue($em, $r['first_name'], $title, mail_wrap($title, '<p>' . htmlspecialchars($text) . '</p>', 'Open my courses', app_origin() . '/#/courses'))) $mailed++;
    ins('INSERT INTO learn_nudges (user_id,sent_by,status,created_at) VALUES (?,?,?,?)', [$id, (int) $u['id'], $r['status'], now()]); $sent++;
  }
  log_activity((int) $u['id'], null, 'learning_reminders', "$sent leaders reminded about the courses");
  after_response(fn() => mail_drain(20));
  return ['ok' => true, 'sent' => $sent, 'mailed' => $mailed, 'skipped' => $skipped];
});

/* ---- the M&E dashboard ---- */
function mne_data(array $g): array {
  [$w, $p] = mne_filter($g); [$from, $to] = mne_range($g); $f0 = $from . ' 00:00:00'; $t1 = $to . ' 23:59:59';
  $net = strtoupper((string) ($g['network'] ?? '')); $net = in_array($net, ['WGMN', 'WNNN'], true) ? $net : '';
  $cc = strtoupper((string) ($g['country'] ?? '')); $cc = preg_match('/^[A-Z]{2}$/', $cc) ? $cc : '';
  $n = fn(string $sql, array $pp = []) => (int) (val($sql, $pp) ?? 0);
  $base = mne_base() . $w;
  // the leaders
  $lv = []; foreach (rows("SELECT p.level, s.network, COUNT(DISTINCT s.user_id) c $base GROUP BY p.level, s.network", $p) as $r) $lv[$r['level']][$r['network']] = (int) $r['c'];
  $levels = []; foreach (['country' => 'Country', 'state_region' => 'State or region', 'lga' => 'LGA or district', 'community_cluster' => 'Community cluster', 'chapter' => 'Chapter'] as $k => $l) $levels[] = ['level' => $k, 'label' => $l, 'WGMN' => $lv[$k]['WGMN'] ?? 0, 'WNNN' => $lv[$k]['WNNN'] ?? 0];
  $week = gmdate('Y-m-d H:i:s', time() - 7 * 86400); $month = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
  $leaders = ['total' => $n("SELECT COUNT(DISTINCT s.user_id) $base", $p), 'WGMN' => $n("SELECT COUNT(DISTINCT s.user_id) $base AND s.network='WGMN'", $p), 'WNNN' => $n("SELECT COUNT(DISTINCT s.user_id) $base AND s.network='WNNN'", $p),
    'active_7d' => $n("SELECT COUNT(DISTINCT s.user_id) $base AND u.last_seen_at>=?", array_merge($p, [$week])), 'active_30d' => $n("SELECT COUNT(DISTINCT s.user_id) $base AND u.last_seen_at>=?", array_merge($p, [$month])),
    'never_signed_in' => $n("SELECT COUNT(DISTINCT s.user_id) $base AND u.last_seen_at IS NULL", $p), 'agreement_pending' => $n("SELECT COUNT(DISTINCT s.user_id) $base AND s.acceptance='pending'", $p),
    'appointed_in_period' => $n("SELECT COUNT(DISTINCT s.user_id) $base AND s.starts_at BETWEEN ? AND ?", array_merge($p, [$f0, $t1])),
    'countries' => $n("SELECT COUNT(DISTINCT o.country_code) $base", $p), 'by_level' => $levels, 'envoys' => $n("SELECT COUNT(*) FROM users u JOIN envoys e ON e.user_id=u.id WHERE u.role='envoy' AND u.status='active' AND u.is_demo=0" . ($cc ? ' AND e.country_code=?' : ''), $cc ? [$cc] : [])];
  // members and chapters
  $mw = "u.status='active' AND u.network IS NOT NULL AND u.is_demo=0" . ($net ? ' AND u.network=?' : '') . ($cc ? ' AND u.country_code=?' : ''); $mp = array_values(array_filter([$net, $cc]));
  $cw = "c.status<>'closed'" . ($net ? ' AND c.network=?' : '') . ($cc ? ' AND c.country_code=?' : '');
  $members = ['total' => $n("SELECT COUNT(*) FROM users u WHERE $mw", $mp), 'new_in_period' => $n("SELECT COUNT(*) FROM users u WHERE $mw AND u.created_at BETWEEN ? AND ?", array_merge($mp, [$f0, $t1])),
    'active_7d' => $n("SELECT COUNT(*) FROM users u WHERE $mw AND u.last_seen_at>=?", array_merge($mp, [$week])),
    'in_chapter' => $n("SELECT COUNT(DISTINCT cm.user_id) FROM chapter_members cm JOIN users u ON u.id=cm.user_id WHERE cm.ended_at IS NULL AND $mw", $mp),
    'chapters' => $n("SELECT COUNT(*) FROM chapters c WHERE $cw", $mp), 'chapters_active' => $n("SELECT COUNT(*) FROM chapters c WHERE $cw AND c.status='active'", $mp)];
  $members['waiting_for_chapter'] = max(0, $members['total'] - $members['in_chapter']);
  // reports from leaders
  $rw = "r.status<>'superseded'" . ($net ? ' AND r.network=?' : '') . ($cc ? ' AND EXISTS (SELECT 1 FROM org_units ro WHERE ro.id=r.org_unit_id AND ro.country_code=?)' : '');
  $rp = $mp; $rr = fn(string $extra, array $x = []) => $n("SELECT COUNT(*) FROM report_instances r WHERE $rw $extra", array_merge($rp, $x));
  $reports = ['due_in_period' => $rr('AND r.due_on BETWEEN ? AND ?', [$from, $to]), 'submitted_in_period' => $rr('AND r.submitted_at BETWEEN ? AND ?', [$f0, $t1]),
    'on_time_in_period' => $rr('AND r.submitted_at BETWEEN ? AND ? AND r.on_time=1', [$f0, $t1]), 'overdue' => $rr("AND r.status IN ('draft','returned') AND r.due_on < ?", [gmdate('Y-m-d')]),
    'awaiting_review' => $rr("AND r.status IN ('submitted','under_review','escalated')"), 'approved_in_period' => $rr('AND r.approved_at BETWEEN ? AND ?', [$f0, $t1]),
    'verified' => $n("SELECT COUNT(DISTINCT ref_id) FROM mne_checks WHERE kind='report' AND result='verified'"), 'queried' => $n("SELECT COUNT(DISTINCT ref_id) FROM mne_checks WHERE kind='report' AND result='queried'")];
  $reports['on_time_rate'] = $reports['submitted_in_period'] ? (int) round(100 * $reports['on_time_in_period'] / $reports['submitted_in_period']) : null;
  $reports['submission_rate'] = $reports['due_in_period'] ? min(100, (int) round(100 * $rr('AND r.due_on BETWEEN ? AND ? AND r.submitted_at IS NOT NULL', [$from, $to]) / $reports['due_in_period'])) : null;
  // tasks
  $tw = "1=1" . ($net ? ' AND t.network=?' : '') . ($cc ? ' AND EXISTS (SELECT 1 FROM org_units tou WHERE tou.id=t.org_unit_id AND tou.country_code=?)' : '');
  $tt = fn(string $extra, array $x = []) => $n("SELECT COUNT(*) FROM tasks t WHERE $tw $extra", array_merge($mp, $x));
  $tasks = ['assigned_in_period' => $tt('AND t.created_at BETWEEN ? AND ?', [$f0, $t1]), 'completed_in_period' => $tt("AND t.status='completed' AND t.completed_at BETWEEN ? AND ?", [$f0, $t1]),
    'open' => $tt("AND t.status IN ('open','in_progress','returned')"), 'overdue' => $tt("AND t.status IN ('open','in_progress','returned') AND t.due_on IS NOT NULL AND t.due_on < ?", [gmdate('Y-m-d')]),
    'awaiting_approval' => $tt("AND t.status IN ('submitted','under_review')")];
  $tasks['completion_rate'] = $tasks['assigned_in_period'] ? min(100, (int) round(100 * $tt("AND t.created_at BETWEEN ? AND ? AND t.status='completed'", [$f0, $t1]) / $tasks['assigned_in_period'])) : null;
  // meetings
  $meet = ['live_held' => $n("SELECT COUNT(*) FROM live_meetings WHERE started_at BETWEEN ? AND ?", [$f0, $t1]),
    'live_attendees' => $n("SELECT COUNT(DISTINCT a.meeting_id, COALESCE(a.user_id, -a.participant_id)) FROM live_attendance a JOIN live_meetings m ON m.id=a.meeting_id WHERE m.started_at BETWEEN ? AND ?", [$f0, $t1]),
    'minutes_ready' => $n("SELECT COUNT(*) FROM live_meetings WHERE started_at BETWEEN ? AND ? AND minutes_md IS NOT NULL AND minutes_md<>''", [$f0, $t1]),
    'leader_meetings' => $n("SELECT COUNT(*) FROM meetings WHERE starts_at BETWEEN ? AND ?" . ($net ? ' AND (network=? OR network IS NULL OR network=\'\')' : ''), array_merge([$f0, $t1], $net ? [$net] : []))];
  $meet['avg_attendance'] = $meet['live_held'] ? round($meet['live_attendees'] / $meet['live_held'], 1) : null;
  // learning
  $lr = learn_rows($g); $learn = ['not_started' => 0, 'learning' => 0, 'certified' => 0, 'certificates' => 0];
  foreach ($lr as $r) { $learn[$r['status']]++; $learn['certificates'] += $r['certificates']; }
  // programmes and targets
  $pw = '1=1' . ($net ? " AND (pr.network=? OR pr.network='' OR pr.network IS NULL)" : '') . ($cc ? " AND (pr.country_code=? OR pr.country_code='' OR pr.country_code IS NULL)" : '');
  $prog = ['by_status' => rows("SELECT pr.status, COUNT(*) c FROM programmes pr WHERE $pw GROUP BY pr.status ORDER BY c DESC", $mp),
    'completed_without_evaluation' => $n("SELECT COUNT(*) FROM programmes pr WHERE $pw AND pr.status='completed' AND pr.evaluated_at IS NULL", $mp),
    'average_score' => ($x = val("SELECT AVG(evaluation_score) FROM programmes pr WHERE $pw AND pr.evaluation_score IS NOT NULL", $mp)) !== null ? round((float) $x, 1) : null];
  $targets = ['total' => $n("SELECT COUNT(*) FROM targets WHERE status<>'archived'"), 'due_30d' => $n("SELECT COUNT(*) FROM targets WHERE status<>'archived' AND due_on BETWEEN ? AND ?", [gmdate('Y-m-d'), gmdate('Y-m-d', time() + 30 * 86400)]),
    'past_due' => $n("SELECT COUNT(*) FROM targets WHERE status NOT IN ('archived','met','achieved','closed') AND due_on < ?", [gmdate('Y-m-d')])];
  // outreach to partner organisations
  $out = ['organisations' => $n('SELECT COUNT(*) FROM outreach_orgs'), 'sent' => $n("SELECT COUNT(*) FROM outreach_sends WHERE status='sent'"), 'opened' => $n('SELECT COUNT(*) FROM outreach_sends WHERE opened_at IS NOT NULL'),
    'clicked' => $n('SELECT COUNT(*) FROM outreach_sends WHERE clicked_at IS NOT NULL'), 'responded' => $n('SELECT COUNT(DISTINCT org_id) FROM outreach_responses'), 'failed' => $n("SELECT COUNT(*) FROM outreach_sends WHERE status='failed' OR bounced_at IS NOT NULL")];
  // the last six months
  $trend = [];
  for ($i = 5; $i >= 0; $i--) {
    $m0 = gmdate('Y-m-01', strtotime(gmdate('Y-m-01') . " -$i month")); $m1 = gmdate('Y-m-t', strtotime($m0)); $a = $m0 . ' 00:00:00'; $z = $m1 . ' 23:59:59';
    $trend[] = ['month' => gmdate('M Y', strtotime($m0)), 'members' => $n("SELECT COUNT(*) FROM users u WHERE $mw AND u.created_at BETWEEN ? AND ?", array_merge($mp, [$a, $z])),
      'leaders' => $n("SELECT COUNT(DISTINCT s.user_id) $base AND s.starts_at BETWEEN ? AND ?", array_merge($p, [$a, $z])),
      'reports' => $n("SELECT COUNT(*) FROM report_instances r WHERE $rw AND r.submitted_at BETWEEN ? AND ?", array_merge($rp, [$a, $z])),
      'tasks_done' => $n("SELECT COUNT(*) FROM tasks t WHERE $tw AND t.status='completed' AND t.completed_at BETWEEN ? AND ?", array_merge($mp, [$a, $z])),
      'certificates' => $n("SELECT COUNT(*) FROM certificates WHERE revoked_at IS NULL AND issued_at BETWEEN ? AND ?" . ($net ? ' AND network=?' : ''), array_merge([$a, $z], $net ? [$net] : []))];
  }
  // by country
  $byCountry = rows("SELECT o.country_code code, (SELECT c.name FROM org_units c WHERE c.level='country' AND c.country_code=o.country_code LIMIT 1) name,
      CAST(COUNT(DISTINCT CASE WHEN s.network='WGMN' THEN s.user_id END) AS SIGNED) WGMN, CAST(COUNT(DISTINCT CASE WHEN s.network='WNNN' THEN s.user_id END) AS SIGNED) WNNN,
      CAST(COUNT(DISTINCT CASE WHEN u.last_seen_at>=? THEN s.user_id END) AS SIGNED) active_7d $base GROUP BY o.country_code ORDER BY COUNT(DISTINCT s.user_id) DESC LIMIT 60", array_merge([$week], $p));
  foreach ($byCountry as &$c) {
    $c['members'] = $n("SELECT COUNT(*) FROM users u WHERE u.status='active' AND u.is_demo=0 AND u.country_code=?" . ($net ? ' AND u.network=?' : ''), array_values(array_filter([$c['code'], $net])));
    $c['reports'] = $n("SELECT COUNT(*) FROM report_instances r JOIN org_units ro ON ro.id=r.org_unit_id WHERE ro.country_code=? AND r.submitted_at BETWEEN ? AND ?" . ($net ? ' AND r.network=?' : ''), array_values(array_filter([$c['code'], $f0, $t1, $net])));
    $c['tasks_done'] = $n("SELECT COUNT(*) FROM tasks t JOIN org_units tou ON tou.id=t.org_unit_id WHERE tou.country_code=? AND t.status='completed' AND t.completed_at BETWEEN ? AND ?" . ($net ? ' AND t.network=?' : ''), array_values(array_filter([$c['code'], $f0, $t1, $net])));
  } unset($c);
  return ['from' => $from, 'to' => $to, 'network' => $net, 'country' => $cc, 'leaders' => $leaders, 'members' => $members, 'reports' => $reports, 'tasks' => $tasks, 'meetings' => $meet,
    'learning' => $learn, 'programmes' => $prog, 'targets' => $targets, 'outreach' => $out, 'trend' => $trend, 'by_country' => $byCountry, 'as_of' => now()];
}
route('GET', '/hq/mne', function () {
  require_hq(); $d = mne_data($_GET);
  $d['countries'] = rows("SELECT DISTINCT o.country_code code, (SELECT c.name FROM org_units c WHERE c.level='country' AND c.country_code=o.country_code LIMIT 1) name " . mne_base() . ' ORDER BY name');
  return $d;
});
/** What waits for verification: reports sent in, tasks handed in for approval, programmes finished without an evaluation. */
route('GET', '/hq/mne/verify', function () {
  require_hq(); $kind = (string) ($_GET['kind'] ?? 'report');
  $last = fn(string $k, int $id) => row('SELECT c.result, c.note, c.created_at, CONCAT(u.first_name,\' \',u.last_name) by_name FROM mne_checks c LEFT JOIN users u ON u.id=c.checked_by WHERE c.kind=? AND c.ref_id=? ORDER BY c.id DESC LIMIT 1', [$k, $id]);
  if ($kind === 'task') {
    $items = rows("SELECT t.id, t.title, t.status, t.due_on, t.submitted_at, t.network, CONCAT(u.first_name,' ',u.last_name) who FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id
      WHERE t.status IN ('submitted','under_review','completed') ORDER BY COALESCE(t.submitted_at, t.updated_at) DESC LIMIT 120");
    return ['kind' => 'task', 'items' => array_map(fn($t) => $t + ['check' => $last('task', (int) $t['id']), 'url' => '#/tasks/' . $t['id']], $items)];
  }
  if ($kind === 'programme') {
    $items = rows("SELECT id, name title, status, end_on due_on, network, completed_at submitted_at, evaluation_score FROM programmes WHERE status IN ('completed','evaluated','in_progress') ORDER BY COALESCE(completed_at, updated_at) DESC LIMIT 120");
    return ['kind' => 'programme', 'items' => array_map(fn($x) => $x + ['check' => $last('programme', (int) $x['id']), 'url' => '#/programmes/' . $x['id'], 'who' => ''], $items)];
  }
  $items = rows("SELECT r.id, r.report_no title, r.status, r.due_on, r.submitted_at, r.network, r.unit_label, r.on_time, CONCAT(u.first_name,' ',u.last_name) who FROM report_instances r LEFT JOIN users u ON u.id=r.owner_id
    WHERE r.status IN ('submitted','under_review','escalated','approved') ORDER BY r.submitted_at DESC LIMIT 150");
  return ['kind' => 'report', 'items' => array_map(fn($r) => $r + ['check' => $last('report', (int) $r['id']), 'url' => '#/reporting/' . $r['id']], $items)];
});
route('POST', '/hq/mne/verify', function () {
  $u = require_hq(); $b = body(); $kind = (string) ($b['kind'] ?? ''); $id = (int) ($b['id'] ?? 0); $res = (string) ($b['result'] ?? '');
  if (!in_array($kind, ['report', 'task', 'programme'], true) || $id < 1) fail(422, 'Choose what you checked.', 'kind');
  if (!in_array($res, ['verified', 'queried'], true)) fail(422, 'Say whether it is verified or queried.', 'result');
  $table = ['report' => 'report_instances', 'task' => 'tasks', 'programme' => 'programmes'][$kind];
  if (!val("SELECT 1 FROM $table WHERE id=?", [$id])) fail(404, 'That record was not found.', 'not_found');
  $note = trim(str_in('note', 2000)); if ($res === 'queried' && mb_strlen($note) < 5) fail(422, 'Write what needs checking or correcting.', 'note');
  ins('INSERT INTO mne_checks (kind,ref_id,result,note,checked_by,created_at) VALUES (?,?,?,?,?,?)', [$kind, $id, $res, $note, (int) $u['id'], now()]);
  log_activity((int) $u['id'], null, 'mne_' . $res, ucfirst($kind) . ' ' . $id . ($note !== '' ? ': ' . mb_substr($note, 0, 120) : ''), $kind, $id);
  if ($res === 'queried') {      // the person responsible hears what to correct
    $owner = $kind === 'report' ? (int) val('SELECT owner_id FROM report_instances WHERE id=?', [$id]) : ($kind === 'task' ? (int) val('SELECT assignee_id FROM tasks WHERE id=?', [$id]) : (int) val('SELECT officer_id FROM programmes WHERE id=?', [$id]));
    if ($owner) notify($owner, 'reminder', 'WODDI HQ asked about your ' . $kind, staff_signature($u) . ': ' . $note, $kind === 'report' ? '#/reporting/' . $id : ($kind === 'task' ? '#/tasks/' . $id : '#/programmes/' . $id));
  }
  return ['ok' => true];
});
/** CSV exports for analysis in Excel: countries, leaders' learning, reports, tasks. */
route('GET', '/hq/mne/export\.csv', function () {
  require_hq(); $kind = (string) ($_GET['kind'] ?? 'countries'); [$from, $to] = mne_range($_GET);
  $rowsOut = []; $head = [];
  if ($kind === 'learning') { $head = ['Name', 'Network', 'Position', 'Area', 'Country', 'Status', 'Lessons done', 'Certificates', 'Last lesson', 'Last reminder'];
    foreach (learn_rows($_GET) as $r) $rowsOut[] = [$r['name'], $r['network'], $r['title'], $r['area'], $r['country'], str_replace('_', ' ', $r['status']), $r['modules'], $r['certificates'], $r['last_learning'], $r['nudged_at']]; }
  elseif ($kind === 'reports') { $head = ['Report', 'Network', 'Unit', 'Leader', 'Status', 'Due', 'Submitted', 'On time', 'M&E check'];
    foreach (rows("SELECT r.id, r.report_no, r.network, r.unit_label, r.status, r.due_on, r.submitted_at, r.on_time, CONCAT(u.first_name,' ',u.last_name) who FROM report_instances r LEFT JOIN users u ON u.id=r.owner_id WHERE r.status<>'superseded' AND r.due_on BETWEEN ? AND ? ORDER BY r.due_on", [$from, $to]) as $r)
      $rowsOut[] = [$r['report_no'], $r['network'], $r['unit_label'], $r['who'], $r['status'], $r['due_on'], $r['submitted_at'], (int) $r['on_time'] ? 'yes' : 'no', (string) (val("SELECT result FROM mne_checks WHERE kind='report' AND ref_id=? ORDER BY id DESC LIMIT 1", [(int) $r['id']]) ?? '')]; }
  elseif ($kind === 'tasks') { $head = ['Task', 'Network', 'Assigned to', 'Status', 'Due', 'Created', 'Completed'];
    foreach (rows("SELECT t.title, t.network, t.status, t.due_on, t.created_at, t.completed_at, CONCAT(u.first_name,' ',u.last_name) who FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.created_at BETWEEN ? AND ? ORDER BY t.created_at", [$from . ' 00:00:00', $to . ' 23:59:59']) as $r)
      $rowsOut[] = [$r['title'], $r['network'], $r['who'], $r['status'], $r['due_on'], $r['created_at'], $r['completed_at']]; }
  else { $kind = 'countries'; $d = mne_data($_GET); $head = ['Country', 'WGMN leaders', 'WNNN leaders', 'Leaders active this week', 'Members', 'Reports sent', 'Tasks completed'];
    foreach ($d['by_country'] as $c) $rowsOut[] = [$c['name'] ?: $c['code'], $c['WGMN'], $c['WNNN'], $c['active_7d'], $c['members'], $c['reports'], $c['tasks_done']]; }
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="WDOS M&E ' . $kind . ' ' . $from . ' to ' . $to . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $head); foreach ($rowsOut as $r) fputcsv($o, array_map(fn($x) => $x === null ? '' : (string) $x, $r)); fclose($o); exit;
});
