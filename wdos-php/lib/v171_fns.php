<?php
declare(strict_types=1);
/* v109.71 (3 Dec 2026), shared functions: chapters by the Chapter-Level Structure and Operational Framework, HQ task assignments by the
 * Task Assignment Template, the Monthly Report by the Monthly Reporting Template, and AI oversight of every leader's reports, tasks and
 * compliance with an executive summary for HQ. Routes are in v171.php. */

/* ================================================================ chapters ================================================================ */
const CHAPTER_TYPES = ['geographical' => 'Geographical', 'institutional' => 'Institutional', 'professional' => 'Professional', 'enterprise' => 'Enterprise',
  'faith' => 'Faith-Based', 'association' => 'Association-Based', 'virtual' => 'Virtual'];
const CHAPTER_TYPE_HINT = ['geographical' => 'Women of one community cluster, meeting where they live.', 'institutional' => 'Women of one school, college, university, hospital or public institution.',
  'professional' => 'Women of one profession or professional body.', 'enterprise' => 'Women of one company, market or business association.', 'faith' => 'Women of one church, mosque or faith community.',
  'association' => 'Women of one association, cooperative, union or club.', 'virtual' => 'Women who meet online, for example where distance or safety keeps them apart.'];
/* What a chapter may not do (Chapter Framework, boundaries). Shown on every chapter and acknowledged on every proposal. */
const CHAPTER_BOUNDARIES = ['charge compulsory membership dues or levies', 'open an independent bank account', 'raise funds without authorisation', 'make independent contractual commitments', 'make unauthorised appointments (HQ alone appoints)', 'run activities outside WODDI\'s approved operational framework', 'make financial commitments: these remain under HQ control'];
const CP_STATUS = ['submitted' => 'Submitted', 'screening' => 'HQ screening', 'approved' => 'Approved and registered', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];
const CLUSTER_QUARTER_TARGET = [2, 3];      // 2 to 3 new chapters per community cluster per quarter

/** A chapter is functional when all five hold: a leader in post, at least the minimum membership (D03: 30), a meeting or activity in the
 *  last 30 days, last month's report submitted, and an open status. Returns each test and the verdict. */
function chapter_functional(array $c): array {
  $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400); $min = policy_int('chapter_min_active');
  $leader = (int) val('SELECT COUNT(*) FROM seats WHERE chapter_id=? AND ends_at IS NULL', [(int) $c['id']]) > 0;
  $meet = (bool) val("SELECT 1 FROM meetings m WHERE m.starts_at>=? AND m.status<>'cancelled' AND m.host_id IN (SELECT s.user_id FROM seats s WHERE s.chapter_id=? AND s.ends_at IS NULL) LIMIT 1", [$since, (int) $c['id']]);
  if (!$meet) try { $meet = (bool) val("SELECT 1 FROM activity_records r WHERE r.happened_at>=? AND r.user_id IN (SELECT s.user_id FROM seats s WHERE s.chapter_id=? AND s.ends_at IS NULL) LIMIT 1", [$since, (int) $c['id']]); } catch (PDOException $e) { /* column names differ */ }
  [$from] = rp_period('monthly');
  $report = (bool) val("SELECT 1 FROM report_instances r JOIN seats s ON s.user_id=r.owner_id AND s.ends_at IS NULL AND s.chapter_id=? WHERE r.template='monthly_leadership' AND r.period_start=? AND r.status IN ('submitted','approved','escalated') LIMIT 1", [(int) $c['id'], $from]);
  $d90 = gmdate('Y-m-d H:i:s', time() - 90 * 86400); $cid = (int) $c['id'];
  $joined = (int) val('SELECT COUNT(*) FROM chapter_members WHERE chapter_id=? AND started_at>=?', [$cid, $d90]); $left = (int) val('SELECT COUNT(*) FROM chapter_members WHERE chapter_id=? AND ended_at>=?', [$cid, $d90]);
  $active = (int) val('SELECT COUNT(*) FROM chapter_members m JOIN users u ON u.id=m.user_id WHERE m.chapter_id=? AND m.ended_at IS NULL AND u.last_seen_at>=?', [$cid, $since]);
  $tests = ['leader' => $leader, 'members' => (int) $c['members'] >= $min, 'met' => $meet, 'reported' => $report, 'growth' => $joined > 0 && $left <= $joined, 'open' => in_array($c['status'], ['eligible', 'active', 'full'], true)];
  $acts = 0; try { $acts = (int) val("SELECT COUNT(*) FROM activity_records r WHERE r.happened_at>=? AND r.user_id IN (SELECT s.user_id FROM seats s WHERE s.chapter_id=? AND s.ends_at IS NULL)", [gmdate('Y-m-01 00:00:00'), $cid]) + (int) val("SELECT COUNT(*) FROM meetings m WHERE m.starts_at>=? AND m.status<>'cancelled' AND m.host_id IN (SELECT s.user_id FROM seats s WHERE s.chapter_id=? AND s.ends_at IS NULL)", [gmdate('Y-m-01 00:00:00'), $cid]); } catch (PDOException $e) { $acts = 0; }
  $n = (int) $c['members'];
  return ['functional' => !in_array(false, $tests, true), 'tests' => $tests, 'minimum' => $min,
    'dashboard' => ['registered' => $n, 'active' => $active, 'new_this_month' => (int) val('SELECT COUNT(*) FROM chapter_members WHERE chapter_id=? AND started_at>=?', [$cid, gmdate('Y-m-01 00:00:00')]), 'activities_this_month' => $acts, 'report_submitted' => $report, 'participation_pct' => $n ? (int) round(100 * $active / $n) : 0],
    'labels' => ['leader' => 'An officially approved chapter leader', 'members' => "At least $min verified, registered members", 'met' => 'Regular engagement: a meeting or activity in the last 30 days', 'reported' => 'Consistent monthly reporting: last month\'s report submitted', 'growth' => 'Membership growth and retention over the last 90 days', 'open' => 'Open: eligible, active or full']];
}
/** The quarter we are in: [first day, last day, label]. */
function quarter_now(): array {
  $d = new DateTimeImmutable('now', new DateTimeZone('Africa/Lagos')); $q = intdiv((int) $d->format('n') - 1, 3); $y = (int) $d->format('Y');
  $s = new DateTimeImmutable(sprintf('%d-%02d-01', $y, $q * 3 + 1)); return [$s->format('Y-m-d'), $s->modify('+3 months -1 day')->format('Y-m-d'), 'Q' . ($q + 1) . ' ' . $y];
}
/** Every community cluster with chapters, and how many new chapters it opened this quarter against the target of 2 to 3. */
function cluster_quarter(?string $cc = null): array {
  [$from, $to, $label] = quarter_now(); $w = "community<>'' AND status NOT IN ('merged','closed')"; $p = [];
  if ($cc) { $w .= ' AND country_code=?'; $p[] = $cc; }
  $rows = rows("SELECT country_code, state_region, lga, community, COUNT(*) chapters, COALESCE(SUM(created_at>=? AND created_at<=?),0) new_q, COALESCE(SUM(members),0) members
                FROM chapters WHERE $w GROUP BY country_code, state_region, lga, community ORDER BY country_code, state_region, lga, community LIMIT 3000", array_merge([$from . ' 00:00:00', $to . ' 23:59:59'], $p));
  $out = array_map(fn($r) => ['country_code' => $r['country_code'], 'state_region' => $r['state_region'], 'lga' => $r['lga'], 'community' => $r['community'], 'chapters' => (int) $r['chapters'], 'members' => (int) $r['members'],
    'new_this_quarter' => (int) $r['new_q'], 'met' => (int) $r['new_q'] >= CLUSTER_QUARTER_TARGET[0]], $rows);
  return ['quarter' => $label, 'from' => $from, 'to' => $to, 'target' => CLUSTER_QUARTER_TARGET, 'clusters' => $out, 'met' => count(array_filter($out, fn($r) => $r['met'])), 'total' => count($out)];
}
function cp_shape(array $p): array {
  return ['id' => (int) $p['id'], 'network' => $p['network'], 'chapter_type' => $p['chapter_type'], 'type_label' => CHAPTER_TYPES[$p['chapter_type']] ?? $p['chapter_type'], 'name' => $p['name'], 'host_name' => $p['host_name'],
    'country_code' => $p['country_code'], 'country' => country_name($p['country_code']), 'state_region' => $p['state_region'], 'lga' => $p['lga'], 'community' => $p['community'], 'purpose' => $p['purpose'],
    'expected_members' => (int) $p['expected_members'], 'status' => $p['status'], 'status_label' => CP_STATUS[$p['status']] ?? $p['status'], 'screening_note' => $p['screening_note'], 'chapter_id' => $p['chapter_id'] ? (int) $p['chapter_id'] : null,
    'proposed_by' => (string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $p['proposed_by']]),
    'leader' => $p['proposed_leader_id'] ? ['id' => (int) $p['proposed_leader_id'], 'name' => (string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $p['proposed_leader_id']])] : null,
    'created_at' => $p['created_at'], 'decided_at' => $p['decided_at']];
}

/* ============================================================== HQ task assignments ============================================================ */
const TC_LEVELS = ['all' => 'All leadership levels', 'country' => 'Country leaders', 'state_region' => 'State / Region leaders', 'lga' => 'LGA / District leaders', 'community_cluster' => 'Community Cluster leaders', 'chapter' => 'Chapter leaders'];
const TC_COVERAGE = ['global' => 'Global', 'country' => 'One country', 'region' => 'One state or region', 'district' => 'One LGA or district', 'cluster' => 'One community cluster', 'chapter' => 'One chapter'];
const TC_ASSIGN = ['all' => 'All leaders within the criteria', 'principals' => 'Principal leaders only', 'deputies' => 'Deputies and assistants only', 'selected' => 'Selected individuals'];
const TC_SUBMIT = ['written' => 'Written report only', 'files' => 'File upload only', 'written_files' => 'Written report and attachments', 'confirm' => 'Completion confirmation only'];
const TC_PRINCIPALS = ['country_rep', 'state_coordinator', 'district_coordinator', 'cluster_coordinator', 'chapter_lead'];
const TASK_STATUS_LABEL = ['draft' => 'Draft', 'open' => 'Pending', 'in_progress' => 'In progress', 'submitted' => 'Submitted', 'under_review' => 'Under review', 'returned' => 'Returned for correction', 'completed' => 'Approved / Completed', 'cancelled' => 'Cancelled', 'overdue' => 'Overdue'];

function task_history(int $taskId, ?int $campaign, ?int $by, string $action, string $detail = ''): void {
  try { q('INSERT INTO task_history (task_id,campaign_id,user_id,action,detail,created_at) VALUES (?,?,?,?,?,?)', [$taskId, $campaign, $by, $action, mb_substr($detail, 0, 600), now()]); } catch (PDOException $e) { /* before migration 063 */ }
}
/** The leaders an assignment reaches, worked out from the seats now: network, level, coverage and who within it. */
function tc_targets(array $c): array {
  $nets = $c['network'] === 'both' ? ['WGMN', 'WNNN'] : [$c['network']];
  if ($c['assign_to'] === 'selected') {
    $ids = array_values(array_filter(array_map('intval', explode(',', (string) $c['people']))));
    return $ids ? array_map('intval', array_column(rows('SELECT id FROM users WHERE status=\'active\' AND id IN (' . implode(',', $ids) . ')'), 'id')) : [];
  }
  $node = null;
  if ($c['coverage'] === 'chapter' && $c['coverage_chapter']) { $ch = row('SELECT * FROM chapters WHERE id=?', [(int) $c['coverage_chapter']]); if ($ch) $node = ['cc' => $ch['country_code'], 'state' => $ch['state_region'], 'lga' => $ch['lga'], 'comm' => $ch['community'], 'chapter' => (int) $ch['id']]; }
  elseif ($c['coverage'] !== 'global') {
    $d = ['country' => 1, 'region' => 2, 'district' => 3, 'cluster' => 4][$c['coverage']] ?? 0;
    $node = lm_cut(['cc' => $c['coverage_cc'], 'state' => $c['coverage_state'], 'lga' => $c['coverage_lga'], 'comm' => $c['coverage_community'], 'chapter' => 0], $d);
  }
  $out = [];
  foreach (lm_seats(true) as $s) {
    if (!in_array($s['network'], $nets, true) || in_array($s['status'], ['on_leave', 'suspended'], true)) continue;
    if ($c['level'] !== 'all' && $s['level'] !== $c['level']) continue;
    if ($c['assign_to'] === 'principals' && !in_array($s['code'], TC_PRINCIPALS, true)) continue;
    if ($c['assign_to'] === 'deputies' && in_array($s['code'], TC_PRINCIPALS, true)) continue;
    if ($node && !lm_inside($s['place'], $node)) continue;
    $out[$s['user_id']] = true;
  }
  return array_keys($out);
}
/** Turn an assignment into one task per leader. Returns how many were created. */
function tc_assign(array $c, int $by): int {
  $ids = tc_targets($c); $files = array_filter(array_map('intval', explode(',', (string) $c['files']))); $n = 0;
  $details = $c['instructions'] . "\n\nExpected submission: " . (TC_SUBMIT[$c['submission']] ?? $c['submission']) . '.';
  foreach ($ids as $uid) {
    if (val('SELECT 1 FROM tasks WHERE campaign_id=? AND assignee_id=? AND status<>\'cancelled\'', [(int) $c['id'], $uid])) continue;      // assigning twice never doubles a task
    $tid = task_create($by, (int) $uid, $c['title'], $details, $c['priority'], $c['due_on'], $c['submission'] !== 'confirm', 'campaign:' . $c['id']);
    q('UPDATE tasks SET campaign_id=?, submission=? WHERE id=?', [(int) $c['id'], $c['submission'], $tid]);
    foreach ($files as $fid) doc_link($fid, 'task', $tid, 'brief', $by);
    task_history($tid, (int) $c['id'], $by, 'assigned', 'Assigned by WODDI HQ');
    if (function_exists('person_mail')) person_mail((int) $uid, 'New WDOS task from WODDI HQ: ' . mb_substr($c['title'], 0, 100), 'You have a new task', '<p><b>' . htmlspecialchars($c['title']) . '</b></p><p>' . nl2br(htmlspecialchars(mb_substr($c['instructions'], 0, 1200))) . '</p>' . ($c['due_on'] ? '<p>Deadline: <b>' . htmlspecialchars($c['due_on']) . '</b></p>' : ''), '#/tasks/' . $tid);
    $n++;
  }
  q("UPDATE task_campaigns SET status='assigned', assigned_at=COALESCE(assigned_at,?), updated_at=? WHERE id=?", [now(), now(), (int) $c['id']]);
  return $n;
}
/** The HQ monitoring figures of one assignment (or of all of them): total, submitted, in progress, pending, overdue, approved, % submitted. */
function tc_stats(?int $campaign = null): array {
  $w = $campaign ? 'campaign_id=?' : 'campaign_id IS NOT NULL'; $p = $campaign ? [$campaign] : []; $today = work_today();
  $r = row("SELECT COUNT(*) total, COALESCE(SUM(status IN ('submitted','under_review')),0) submitted, COALESCE(SUM(status='in_progress'),0) in_progress, COALESCE(SUM(status='open'),0) pending,
                   COALESCE(SUM(status='returned'),0) returned, COALESCE(SUM(status='completed'),0) approved, COALESCE(SUM(status IN " . TASK_OPEN . " AND due_on IS NOT NULL AND due_on<?),0) overdue,
                   COALESCE(SUM(status='cancelled'),0) cancelled FROM tasks WHERE $w", array_merge([$today], $p));
  $r = array_map('intval', $r); $live = $r['total'] - $r['cancelled'];
  $r['pct_submitted'] = $live ? (int) round(100 * ($r['submitted'] + $r['approved']) / $live) : 0; $r['pct_approved'] = $live ? (int) round(100 * $r['approved'] / $live) : 0;
  return $r;
}
function tc_shape(array $c): array {
  return ['id' => (int) $c['id'], 'title' => $c['title'], 'network' => $c['network'], 'level' => $c['level'], 'level_label' => TC_LEVELS[$c['level']] ?? $c['level'], 'coverage' => $c['coverage'], 'coverage_label' => TC_COVERAGE[$c['coverage']] ?? $c['coverage'],
    'coverage_place' => trim(implode(', ', array_filter([$c['coverage_community'], $c['coverage_lga'], $c['coverage_state'], $c['coverage_cc'] ? country_name($c['coverage_cc']) : '', $c['coverage_chapter'] ? (string) val('SELECT name FROM chapters WHERE id=?', [(int) $c['coverage_chapter']]) : '']))),
    'coverage_cc' => $c['coverage_cc'], 'coverage_state' => $c['coverage_state'], 'coverage_lga' => $c['coverage_lga'], 'coverage_community' => $c['coverage_community'], 'coverage_chapter' => $c['coverage_chapter'] ? (int) $c['coverage_chapter'] : null,
    'assign_to' => $c['assign_to'], 'assign_label' => TC_ASSIGN[$c['assign_to']] ?? $c['assign_to'], 'people' => array_values(array_filter(array_map('intval', explode(',', (string) $c['people'])))),
    'instructions' => $c['instructions'], 'due_on' => $c['due_on'], 'priority' => $c['priority'], 'submission' => $c['submission'], 'submission_label' => TC_SUBMIT[$c['submission']] ?? $c['submission'],
    'files' => array_values(array_filter(array_map('intval', explode(',', (string) $c['files'])))), 'status' => $c['status'], 'assigned_at' => $c['assigned_at'], 'created_at' => $c['created_at'],
    'by' => (string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $c['created_by']]), 'stats' => $c['status'] === 'assigned' ? tc_stats((int) $c['id']) : null];
}
/** What a leader must hand in for a task with an expected submission. Returns the first thing missing, or ''. */
function tc_missing(array $t): string {
  $sub = (string) ($t['submission'] ?? ''); if ($sub === '' || $sub === 'confirm') return '';
  $written = (int) val("SELECT COUNT(*) FROM task_comments WHERE task_id=? AND user_id=? AND CHAR_LENGTH(body)>=20", [(int) $t['id'], (int) $t['assignee_id']]) > 0;
  $files = (int) val("SELECT COUNT(*) FROM doc_links WHERE owner_type='task' AND owner_id=? AND added_by=? AND removed_at IS NULL", [(int) $t['id'], (int) $t['assignee_id']]) > 0;
  if (in_array($sub, ['written', 'written_files'], true) && !$written) return 'Write your report on this task (at least a few sentences) before you submit it.';
  if (in_array($sub, ['files', 'written_files'], true) && !$files) return 'Attach your file before you submit this task.';
  return '';
}
/** Reminders for HQ tasks: 2 days before, on the day, and 1, 3 and 7 days after the deadline. In the app, on the phone and by email; each once. */
function tc_reminders(): int {
  $today = new DateTimeImmutable(work_today()); $n = 0;
  foreach (rows("SELECT id, title, assignee_id, due_on, campaign_id, status FROM tasks WHERE campaign_id IS NOT NULL AND status IN ('open','in_progress','returned') AND due_on IS NOT NULL AND due_on>=? AND due_on<=?",
      [$today->modify('-7 days')->format('Y-m-d'), $today->modify('+2 days')->format('Y-m-d')]) as $t) {
    $days = (int) $today->diff(new DateTimeImmutable($t['due_on']))->format('%r%a');      // positive: days still to go
    $key = [2 => 'before2', 0 => 'due', -1 => 'after1', -3 => 'after3', -7 => 'after7'][$days] ?? null; if (!$key) continue;
    if (val("SELECT 1 FROM task_history WHERE task_id=? AND action='reminder' AND detail=?", [(int) $t['id'], $key])) continue;
    task_history((int) $t['id'], (int) $t['campaign_id'], null, 'reminder', $key);
    $title = mb_substr($t['title'], 0, 100);
    [$head, $body] = $days > 0 ? ["Due in $days days: $title", 'Open the task to finish and submit it.'] : ($days === 0 ? ["Due today: $title", 'Submit it today, or ask HQ for an extension in the task.'] : ['Overdue by ' . (-$days) . (-$days === 1 ? ' day' : ' days') . ": $title", 'Submit it now, or ask HQ for an extension in the task.']);
    notify((int) $t['assignee_id'], 'task', $head, $body, '#/tasks/' . $t['id']);
    if (function_exists('person_mail')) person_mail((int) $t['assignee_id'], 'WDOS task reminder: ' . $head, $head, '<p>' . htmlspecialchars($body) . '</p>', '#/tasks/' . $t['id']);
    $n++;
  }
  if ($n) after_response(fn() => push_drain(40));
  return $n;
}

/* ================================================================ monthly report ================================================================ */
/* The Monthly Reporting Template (WODDI, Dec 2026) as the monthly form every leader files. The code stays monthly_leadership so the
   reminders, compliance and consolidation already built keep working; reports filed on the earlier form keep their own answers. */
const RPX_TEMPLATE = ['form_is_report' => true, 'sections' => [
  ['key' => 'A', 'title' => 'Leader information and period', 'auto' => ['identity'], 'fields' => [], 'hint' => 'Filled by WDOS from your appointment and the reporting month.'],
  ['key' => 'B', 'title' => 'Monthly performance', 'auto' => ['performance', 'level_growth'], 'hint' => 'Counted by WDOS from its own records for your area, once each, so nothing is counted twice up the line.',
    'fields' => [['key' => 'perf_note', 'type' => 'textarea', 'label' => 'Anything the figures above leave out (optional)']]],
  ['key' => 'C', 'title' => 'Activities and achievements', 'fields' => [['key' => 'activities', 'type' => 'textarea', 'label' => 'What you did this month and what it achieved', 'required' => true]]],
  ['key' => 'D', 'title' => 'Impact or success story (optional)', 'fields' => [['key' => 'story', 'type' => 'textarea', 'label' => 'A woman, family or community that benefited, in a few lines']]],
  ['key' => 'E', 'title' => 'Challenges and support required', 'fields' => [['key' => 'challenges', 'type' => 'textarea', 'label' => 'Challenges you faced', 'required' => true], ['key' => 'support', 'type' => 'textarea', 'label' => 'Support you need from the level above or from HQ']]],
  ['key' => 'F', 'title' => 'Plans for next month', 'fields' => [['key' => 'plans', 'type' => 'textarea', 'label' => 'What you will do next month', 'required' => true]]],
  ['key' => 'G', 'title' => 'Supporting files', 'hint' => 'Add documents, pictures, video or audio under Documents and files below. You may add several.', 'fields' => []],
]];
/** Load the Monthly Report form once (and again whenever the form above changes). */
function rpx_seed(): void {
  $sig = md5(json_encode(RPX_TEMPLATE));
  // the form is reloaded when it changes here, and also when an import of the older templates has put the older form back
  if (setting('rpx_template_sig') === $sig && val("SELECT 1 FROM report_templates WHERE code='monthly_leadership' AND title='Monthly Report' AND definition LIKE '%form_is_report%'")) return;
  try {
    if (val("SELECT 1 FROM report_templates WHERE code='monthly_leadership'")) q("UPDATE report_templates SET title='Monthly Report', definition=?, is_active=1, loaded_at=? WHERE code='monthly_leadership'", [json_encode(RPX_TEMPLATE), now()]);
    else q("INSERT INTO report_templates (code,title,cadence,requires_evidence,definition,is_active,loaded_at) VALUES ('monthly_leadership','Monthly Report','monthly',0,?,1,?)", [json_encode(RPX_TEMPLATE), now()]);
    set_setting('rpx_template_sig', $sig);
  } catch (PDOException $e) { error_log('[wdos rpx] ' . $e->getMessage()); }
}
/** The place of a reporting unit, as a leadership-map place. */
function rpx_place(array $node): ?array { $s = lm_seat_of((int) $node['user_id']); return $s ? $s['place'] : null; }
/** Monthly performance: new members, leadership referrals, activities and meetings, members and beneficiaries reached. */
function rpx_performance(array $node, string $from, string $to, array $snap): array {
  $a = $from . ' 00:00:00'; $b = $to . ' 23:59:59';
  $refs = 0; try { $refs = (int) val("SELECT COUNT(*) FROM referrals r JOIN users u ON u.id=r.user_id JOIN org_units ou ON ou.id=u.org_unit_id WHERE r.position_code<>'' AND r.created_at>=? AND r.created_at<=? AND (r.referrer_id=? OR (ou.path LIKE ? AND u.network=?))",
    [$a, $b, (int) $node['user_id'], $node['unit_path'] . '%', $node['network']]); } catch (PDOException $e) { $refs = 0; }
  $acts = (int) ($snap['activities']['total'] ?? 0) + (int) ($snap['meetings']['held'] ?? 0);
  $reached = (int) ($snap['activities']['people_reached'] ?? 0) + (int) ($snap['meetings']['present'] ?? 0);
  return ['new_members' => (int) ($snap['membership']['new'] ?? 0), 'leadership_referrals' => $refs, 'activities_meetings' => $acts, 'reached' => $reached];
}
/** The figure each level adds (Monthly Reporting Template): Country, states or regions activated; State, LGAs or districts activated;
 *  LGA, community clusters activated; Cluster, new chapters; Chapter, new members and participation. */
function rpx_level_growth(array $node, string $from, string $to): array {
  $lvl = $node['position_level']; $place = rpx_place($node); $a = $from . ' 00:00:00'; $b = $to . ' 23:59:59';
  if (!$place) return ['level' => $lvl];
  if (in_array($lvl, ['country', 'state_region', 'lga'], true)) {
    $child = ['country' => 2, 'state_region' => 3, 'lga' => 4][$lvl]; $col = [2 => 'state', 3 => 'lga', 4 => 'comm'][$child]; $first = [];
    foreach (lm_seats() as $s) if ($s['network'] === $node['network'] && $s['depth'] >= $child && lm_inside($s['place'], $place) && $s['place'][$col] !== '') {
      $k = lm_k($s['place'][$col]); if (!isset($first[$k]) || $s['since'] < $first[$k]) $first[$k] = (string) $s['since'];
    }
    $new = count(array_filter($first, fn($d) => $d >= $a && $d <= $b));
    $name = ['country' => 'states_regions', 'state_region' => 'lgas_districts', 'lga' => 'clusters'][$lvl];
    return ['level' => $lvl, $name . '_activated_total' => count($first), $name . '_activated_this_month' => $new];
  }
  if ($lvl === 'community_cluster') {
    $n = (int) val("SELECT COUNT(*) FROM chapters WHERE network=? AND country_code=? AND lga=? AND community=? AND created_at>=? AND created_at<=?", [$node['network'], $place['cc'], $place['lga'], $place['comm'], $a, $b]);
    $all = (int) val("SELECT COUNT(*) FROM chapters WHERE network=? AND country_code=? AND lga=? AND community=? AND status NOT IN ('merged','closed')", [$node['network'], $place['cc'], $place['lga'], $place['comm']]);
    return ['level' => $lvl, 'new_chapters' => $n, 'chapters_total' => $all];
  }
  $cid = (int) val('SELECT chapter_id FROM seats WHERE user_id=? AND ends_at IS NULL AND chapter_id IS NOT NULL LIMIT 1', [(int) $node['user_id']]);
  if (!$cid) return ['level' => $lvl];
  $members = (int) val('SELECT COUNT(*) FROM chapter_members WHERE chapter_id=? AND ended_at IS NULL', [$cid]);
  $newm = (int) val('SELECT COUNT(*) FROM chapter_members WHERE chapter_id=? AND started_at>=? AND started_at<=?', [$cid, $a, $b]);
  $active = (int) val('SELECT COUNT(*) FROM chapter_members m JOIN users u ON u.id=m.user_id WHERE m.chapter_id=? AND m.ended_at IS NULL AND u.last_seen_at>=?', [$cid, $a]);
  return ['level' => $lvl, 'chapter_members' => $members, 'chapter_new_members' => $newm, 'participation_pct' => $members ? (int) round(100 * $active / $members) : 0];
}
/** The label the Monthly Reporting Template uses for a report's state. */
function rpx_status(array $r): array {
  $late = $r['due_on'] && rp_today()->format('Y-m-d') > $r['due_on'];
  $k = match ($r['status']) { 'draft' => $late ? 'overdue' : 'pending', 'returned' => 'returned', 'submitted', 'escalated' => !empty($r['review_opened_at']) ? 'under_review' : 'submitted', 'approved' => 'reviewed', default => $r['status'] };
  return [$k, ['pending' => 'Pending', 'overdue' => 'Overdue', 'returned' => 'Clarification requested', 'submitted' => 'Submitted', 'under_review' => 'Under review', 'reviewed' => 'Reviewed', 'superseded' => 'Superseded'][$k] ?? ucfirst($k)];
}

/* ===================================================== AI oversight: every leader's reports, tasks, compliance ===================================================== */
/** One row per serving leader: this month's report, task completion, overdue work, onboarding, last sign-in, and a compliance score out of 100. */
function oversight_rows(array $f = []): array {
  [$from, , $due] = rp_period('monthly'); $late = rp_today()->format('Y-m-d') > $due; $today = work_today(); $cut = gmdate('Y-m-d H:i:s', time() - 14 * 86400);
  $rep = []; foreach (rows("SELECT owner_id, status, on_time, is_nil, review_opened_at, due_on FROM report_instances WHERE template='monthly_leadership' AND period_start=? AND status<>'superseded' ORDER BY version", [$from]) as $r) $rep[(int) $r['owner_id']] = $r;
  $tk = []; foreach (rows("SELECT assignee_id, COUNT(*) total, COALESCE(SUM(status='completed'),0) done, COALESCE(SUM(status IN ('submitted','under_review')),0) sub, COALESCE(SUM(status IN " . TASK_OPEN . " AND due_on IS NOT NULL AND due_on<?),0) overdue
                         FROM tasks WHERE status<>'cancelled' AND created_at>=? GROUP BY assignee_id", [$today, gmdate('Y-m-d H:i:s', time() - 90 * 86400)]) as $r) $tk[(int) $r['assignee_id']] = array_map('intval', $r);
  $req = (int) val('SELECT COUNT(*) FROM onboarding_steps WHERE required=1 AND is_active=1');
  $ob = []; foreach (rows('SELECT p.user_id, COUNT(*) n FROM onboarding_progress p JOIN onboarding_steps s ON s.code=p.step_code AND s.required=1 AND s.is_active=1 GROUP BY p.user_id') as $r) $ob[(int) $r['user_id']] = (int) $r['n'];
  $out = []; $seen = [];
  foreach (lm_seats() as $s) {
    if (isset($seen[$s['user_id']]) || !empty($s['hidden']) || in_array($s['status'], ['on_leave', 'suspended'], true)) continue; $seen[$s['user_id']] = true;      // the same leaders the dashboard counts
    if (!empty($f['network']) && $s['network'] !== $f['network']) continue;
    if (!empty($f['cc']) && $s['place']['cc'] !== $f['cc']) continue;
    if (!empty($f['level']) && $s['level'] !== $f['level']) continue;
    $uid = $s['user_id']; $r = $rep[$uid] ?? null; $t = $tk[$uid] ?? ['total' => 0, 'done' => 0, 'sub' => 0, 'overdue' => 0];
    $rs = $r ? rpx_status($r)[0] : ($late ? 'overdue' : 'pending');
    $taskRate = $t['total'] ? (int) round(100 * ($t['done'] + $t['sub']) / $t['total']) : null;
    $onb = $req ? (int) round(100 * min($req, $ob[$uid] ?? 0) / $req) : 100; $seenRecent = $s['person']['last_seen_at'] && $s['person']['last_seen_at'] >= $cut;
    $score = (in_array($rs, ['submitted', 'under_review', 'reviewed'], true) ? 35 : ($rs === 'pending' ? 20 : 0)) + (int) round(0.30 * ($taskRate ?? 100)) - min(15, 5 * $t['overdue']) + (int) round(0.20 * $onb) + ($seenRecent ? 15 : 0);
    $score = max(0, min(100, $score));
    $flags = []; if ($rs === 'overdue') $flags[] = 'monthly report overdue'; if ($rs === 'returned') $flags[] = 'report returned for clarification'; if ($t['overdue']) $flags[] = $t['overdue'] . ' overdue task' . ($t['overdue'] > 1 ? 's' : '');
    if ($onb < 100) $flags[] = 'onboarding ' . $onb . '%'; if (!$seenRecent) $flags[] = 'not signed in for 14 days'; if (($s['acceptance'] ?? '') === 'pending') $flags[] = 'appointment not yet accepted';
    $out[] = ['user_id' => $uid, 'name' => trim($s['person']['first_name'] . ' ' . $s['person']['last_name']), 'title' => lm_title($s['position_code'], $s['network'], $s['place']['cc']), 'network' => $s['network'], 'level' => $s['level'],
      'place' => lm_place_name($s['place']), 'country_code' => $s['place']['cc'], 'report' => $rs, 'report_nil' => $r && (int) $r['is_nil'] === 1, 'tasks_total' => $t['total'], 'tasks_done' => $t['done'] + $t['sub'], 'tasks_overdue' => $t['overdue'],
      'task_rate' => $taskRate, 'onboarding' => $onb, 'last_seen_at' => $s['person']['last_seen_at'], 'score' => $score, 'flags' => $flags];
  }
  usort($out, fn($a, $b) => $a['score'] <=> $b['score'] ?: strcmp($a['name'], $b['name']));
  return $out;
}
/** The figures of the executive summary: structure, reports, tasks, compliance, chapters. Arithmetic only. */
function exec_figures(): array {
  $rows = oversight_rows(); $n = count($rows); $c = fn(callable $p) => count(array_filter($rows, $p));
  $ws = world_structure()['totals']; [$from, , $due] = rp_period('monthly'); $ts = tc_stats(); $np = network_presence();
  $chap = row("SELECT COUNT(*) total, COALESCE(SUM(status IN ('eligible','active','full')),0) open_ok, COALESCE(SUM(members>=?),0) at_min FROM chapters WHERE status NOT IN ('merged','closed')", [policy_int('chapter_min_active')]);
  $pend = 0; try { $pend = (int) val("SELECT COUNT(*) FROM chapter_proposals WHERE status IN ('submitted','screening')"); } catch (PDOException $e) { $pend = 0; }
  return ['as_of' => gmdate('Y-m-d H:i'), 'reporting_month' => substr($from, 0, 7), 'report_due' => $due,
    'structure' => ['countries_in_world' => $ws['countries'], 'countries_we_are_in' => $ws['present'], 'countries_wgmn' => $np['WGMN'], 'countries_wnnn' => $np['WNNN'], 'countries_with_both_networks_counted_once' => $np['both'], 'countries_wgmn_only' => $np['WGMN_only'], 'countries_wnnn_only' => $np['WNNN_only'], 'countries_envoy_only' => $np['envoys_only'], 'countries_we_are_in_rule' => 'an official WGMN or WNNN leader serves there or a WODDI Envoy lives there', 'countries_with_members_but_no_leader_or_envoy' => $ws['members_only'], 'country_seats' => $ws['seats'], 'country_seats_filled' => $ws['filled'], 'au_states' => $ws['au_states'], 'au_states_present' => $ws['au_present'], 'seats_by_status' => $ws['by_status']],
    'leaders' => ['serving' => (int) val("SELECT COUNT(DISTINCT s.user_id) FROM seats s JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0"), 'tracked_for_compliance' => $n, 'signed_in_14_days' => $c(fn($r) => $r['last_seen_at'] && $r['last_seen_at'] >= gmdate('Y-m-d H:i:s', time() - 14 * 86400)), 'average_compliance_score' => $n ? (int) round(array_sum(array_column($rows, 'score')) / $n) : null,
      'below_50' => $c(fn($r) => $r['score'] < 50), 'onboarding_complete' => $c(fn($r) => $r['onboarding'] >= 100)],
    'reports' => ['expected' => $n, 'submitted' => $c(fn($r) => in_array($r['report'], ['submitted', 'under_review', 'reviewed'], true)), 'reviewed' => $c(fn($r) => $r['report'] === 'reviewed'), 'nil' => $c(fn($r) => $r['report_nil']),
      'overdue' => $c(fn($r) => $r['report'] === 'overdue'), 'returned' => $c(fn($r) => $r['report'] === 'returned'), 'pending' => $c(fn($r) => $r['report'] === 'pending')],
    'tasks' => ['hq_assigned' => $ts['total'], 'submitted' => $ts['submitted'], 'approved' => $ts['approved'], 'in_progress' => $ts['in_progress'], 'pending' => $ts['pending'], 'overdue' => $ts['overdue'], 'percent_submitted' => $ts['pct_submitted'],
      'leaders_with_overdue_tasks' => $c(fn($r) => $r['tasks_overdue'] > 0)],
    'chapters' => ['total' => (int) $chap['total'], 'at_minimum_30' => (int) $chap['at_min'], 'open_eligible_active_full' => (int) $chap['open_ok'], 'proposals_waiting' => $pend],
    'leaders_needing_attention' => array_map(fn($r) => ['name' => $r['name'], 'title' => $r['title'], 'place' => $r['place'], 'score' => $r['score'], 'issues' => implode('; ', $r['flags'])], array_slice(array_filter($rows, fn($r) => $r['flags']), 0, 12))];
}
/** A plain summary from the figures alone, used when the AI service is not available, so HQ always has one. */
function exec_rules_text(array $f): string {
  $s = $f['structure']; $r = $f['reports']; $t = $f['tasks']; $l = $f['leaders']; $ch = $f['chapters'];
  $pct = fn($a, $b) => $b ? round(100 * $a / $b) . '%' : 'not measured';
  $lines = ['OVERVIEW', "- WODDI is in {$s['countries_we_are_in']} of the world's {$s['countries_in_world']} countries, and in {$s['au_states_present']} of the {$s['au_states']} African Union states.",
    "- WGMN is in {$s['countries_wgmn']} countries and WNNN in {$s['countries_wnnn']}; {$s['countries_with_both_networks_counted_once']} countries have both networks and are counted once in the total.",
    "- {$s['country_seats_filled']} of the {$s['country_seats']} country-level seats are filled ({$pct($s['country_seats_filled'], $s['country_seats'])}). {$l['serving']} volunteer leaders are serving.",
    'REPORTS', "- {$r['submitted']} of {$r['expected']} monthly reports for {$f['reporting_month']} are in ({$pct($r['submitted'], $r['expected'])}); {$r['reviewed']} reviewed, {$r['overdue']} overdue, {$r['returned']} awaiting clarification, {$r['nil']} nil.",
    'TASKS', "- HQ tasks: {$t['hq_assigned']} assigned, {$t['percent_submitted']}% submitted, {$t['approved']} approved, {$t['overdue']} overdue. {$t['leaders_with_overdue_tasks']} leaders have overdue work.",
    'COMPLIANCE', "- Average compliance score {$l['average_compliance_score']} out of 100; {$l['below_50']} leaders score below 50. {$l['signed_in_14_days']} leaders signed in in the last 14 days; {$l['onboarding_complete']} finished onboarding.",
    'CHAPTERS', "- {$ch['total']} chapters; {$ch['at_minimum_30']} have reached the minimum of 30 members. {$ch['proposals_waiting']} chapter proposals wait for HQ screening.",
    'ACTIONS'];
  if ($r['overdue']) $lines[] = "- Follow up the {$r['overdue']} overdue monthly reports through each leader's supervisor.";
  if ($t['overdue']) $lines[] = "- Chase or extend the {$t['overdue']} overdue HQ tasks.";
  if ($ch['proposals_waiting']) $lines[] = "- Screen the {$ch['proposals_waiting']} chapter proposals.";
  if ($s['country_seats'] - $s['country_seats_filled'] > 0) $lines[] = '- Recruit for the ' . ($s['country_seats'] - $s['country_seats_filled']) . ' vacant country-level seats, starting with countries where WODDI already has members.';
  return implode("\n", $lines);
}
/** Build the executive summary: the AI writes it from the figures when the service answers, otherwise WDOS writes it from the figures. */
function exec_summary_build(?int $by): array {
  $f = exec_figures(); $text = ''; $src = 'rules';
  if (class_exists('Ai')) {
    $sys = AI_RULES . ' Write in English for the Founder and WODDI HQ. Write an executive summary with these headed parts, each heading on its own line: OVERVIEW, REPORTS, TASKS, COMPLIANCE, CHAPTERS, LEADERS NEEDING ATTENTION, ACTIONS. Two to four short lines under each, each starting with a hyphen. Use only the figures given; a null value means not recorded. Under ACTIONS give three to five concrete next steps for HQ, each tied to a figure. Under OVERVIEW give the countries of WGMN and of WNNN apart, and say that countries with both networks are counted once in the WODDI total. Plain words, no em dashes.';
    try { $r = Ai::chat('exec_summary', $sys, "=== MATERIAL ===\n" . json_encode($f, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n=== END ===", ['class' => 'aggregate', 'max_tokens' => 900, 'ttl' => 1800, 'user_id' => $by]); }
    catch (Throwable $e) { $r = ['ok' => false]; }
    // the AI's text is used only when it is a whole summary (its headed parts); otherwise WDOS writes it from the figures
    if (!empty($r['ok']) && preg_match_all('/^(OVERVIEW|REPORTS|TASKS|COMPLIANCE|CHAPTERS|ACTIONS)\b/m', (string) ($r['text'] ?? '')) >= 4) { $text = str_replace(['—', '–'], [',', '-'], trim((string) $r['text'])); $src = 'ai'; }
  }
  if ($text === '') $text = exec_rules_text($f);
  $id = ins('INSERT INTO ai_exec_summaries (scope,figures,summary,source,created_at) VALUES (?,?,?,?,?)', ['hq', json_encode($f, JSON_UNESCAPED_UNICODE), $text, $src, now()]);
  return ['id' => $id, 'figures' => $f, 'summary' => $text, 'source' => $src, 'created_at' => now()];
}
function exec_summary_latest(): ?array {
  try { $r = row("SELECT * FROM ai_exec_summaries WHERE scope='hq' ORDER BY id DESC LIMIT 1"); } catch (PDOException $e) { return null; }
  return $r ? ['id' => (int) $r['id'], 'figures' => json_decode((string) $r['figures'], true), 'summary' => $r['summary'], 'source' => $r['source'], 'created_at' => $r['created_at']] : null;
}
/** A short AI note on one leader, from her own figures (reports, tasks, onboarding, sign-in). Rules text where the AI does not answer. */
function leader_ai_note(int $uid, ?int $by): array {
  $row = null; foreach (oversight_rows() as $r) if ($r['user_id'] === $uid) { $row = $r; break; }
  if (!$row) fail(404, 'That person is not serving in a leadership seat.', 'not_found');
  $hist = rows("SELECT r.period_start, r.status, r.on_time, r.is_nil FROM report_instances r WHERE r.owner_id=? AND r.template='monthly_leadership' AND r.status<>'superseded' ORDER BY r.period_start DESC LIMIT 6", [$uid]);
  $facts = ['leader' => $row, 'last_six_monthly_reports' => $hist];
  $text = ''; $src = 'rules';
  if (class_exists('Ai')) {
    try { $r = Ai::chat('leader_note', AI_RULES . ' In four short lines starting with a hyphen, say how this volunteer leader is doing on reports, tasks and compliance, and one supportive next step for her supervisor. Use only the material. No names other than hers. No em dashes.',
      "=== MATERIAL ===\n" . json_encode($facts, JSON_UNESCAPED_UNICODE) . "\n=== END ===", ['class' => 'aggregate', 'max_tokens' => 260, 'ttl' => 3600, 'user_id' => $by]); } catch (Throwable $e) { $r = ['ok' => false]; }
    if (!empty($r['ok']) && trim((string) ($r['text'] ?? '')) !== '') { $text = str_replace(['—', '–'], [',', '-'], trim((string) $r['text'])); $src = 'ai'; }
  }
  if ($text === '') {
    $text = '- Monthly report: ' . str_replace('_', ' ', $row['report']) . ".\n- Tasks: " . ($row['task_rate'] === null ? 'none assigned in 90 days' : $row['task_rate'] . '% handed in, ' . $row['tasks_overdue'] . ' overdue') . ".\n- Onboarding " . $row['onboarding'] . '%; compliance score ' . $row['score'] . ".\n- "
      . ($row['flags'] ? 'Next step: ' . $row['flags'][0] . '. A call from her supervisor is the quickest help.' : 'On track. A word of recognition from her supervisor keeps it so.');
  }
  return ['leader' => $row, 'note' => $text, 'source' => $src];
}
/** Daily: the HQ task reminders, and a fresh executive summary each morning. */
function v171_automations(array &$done): void {
  $r = cron_once('hq_task_reminders', fn() => tc_reminders() . ' reminders'); if ($r !== null) $done['hq_task_reminders'] = $r;
  if ((int) gmdate('G') >= 5) { $r = cron_once('exec_summary', function () { $s = exec_summary_build(null); return 'summary ' . $s['source']; }); if ($r !== null) $done['exec_summary'] = $r; }
  rpx_seed();
}
