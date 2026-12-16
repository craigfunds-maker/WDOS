<?php
declare(strict_types=1);
/* v109.71 (3 Dec 2026): routes for the global structure, the chapter framework, HQ task assignments, the Monthly Report and AI oversight. */


/* =========================================================== the world, five levels ========================================================== */
function world_seed_once(): void {
  if (setting('world197_seeded') === '1') return;
  foreach (world_all() as $c) world_ensure_country($c['code']);
  set_setting('world197_seeded', '1');
}
route('GET', '/hq/world', function () { require_hq(); world_seed_once(); return world_structure(); });
route('GET', '/hq/world/([A-Z]{2})', function ($cc) {
  require_hq(); return world_drill($cc, ['state' => (string) ($_GET['state'] ?? ''), 'lga' => (string) ($_GET['lga'] ?? ''), 'comm' => (string) ($_GET['comm'] ?? '')]);
});
route('POST', '/hq/world/([A-Z]{2})/levels', function ($cc) {
  $me = require_hq(); if (!isset(world_all()[$cc])) fail(404, 'That country is not in the world list.', 'not_found'); $b = body();
  foreach (array_keys(WORLD_LEVELS) as $lvl) { $v = mb_substr(trim((string) ($b[$lvl] ?? '')), 0, 80); if ($v === '') continue;
    q('DELETE FROM world_level_names WHERE country_code=? AND level=?', [$cc, $lvl]); q('INSERT INTO world_level_names (country_code,level,label,updated_by,updated_at) VALUES (?,?,?,?,?)', [$cc, $lvl, $v, (int) $me['id'], now()]); }
  log_activity((int) $me['id'], null, 'level_names', $cc . ': ' . implode(' / ', array_filter(array_map(fn($l) => (string) ($b[$l] ?? ''), array_keys(WORLD_LEVELS)))));
  return ['ok' => true, 'levels' => world_level_names($cc)];
});
route('GET', '/geo/levels/([A-Z]{2})', fn($cc) => ['levels' => world_level_names($cc)]);
route('GET', '/hq/world/export', function () {
  require_hq(); $w = world_structure(); $rows = [];
  foreach ($w['countries'] as $c) foreach ($c['seats'] as $s) $rows[] = [$c['name'], $c['code'], $c['continent'], $c['zone'], $c['au'] ? 'Yes' : 'No', $s['network'], $s['title'], COVERAGE_STATUS[$s['status']], $s['step'] . '. ' . RECRUIT_STEPS[$s['step']], $s['holder']['name'] ?? ''];
  xp_xlsx('WDOS-country-seats-' . gmdate('Y-m-d') . '.xlsx', 'Country seats', ['Country', 'Code', 'Continent', 'Zone', 'African Union', 'Network', 'Seat', 'Status', 'Recruitment step', 'Holder'], $rows);
});

/* ============================================================ the chapter framework =========================================================== */
route('GET', '/chapter-framework', function () {
  $u = require_user(); $hq = is_hq($u); $seat = lm_seat_of((int) $u['id']);
  if (!$hq && !$seat) fail(403, 'The chapter framework is for leaders and HQ.', 'forbidden');
  $cc = $hq ? (string) ($_GET['country'] ?? '') : $seat['place']['cc'];
  $props = $hq ? rows("SELECT * FROM chapter_proposals ORDER BY FIELD(status,'submitted','screening','approved','declined','withdrawn'), id DESC LIMIT 200")
    : rows('SELECT * FROM chapter_proposals WHERE proposed_by=? OR (country_code=? AND network=?) ORDER BY id DESC LIMIT 100', [(int) $u['id'], $seat['place']['cc'], $seat['network']]);
  $w = "status NOT IN ('merged','closed')"; $p = []; if ($cc !== '') { $w .= ' AND country_code=?'; $p[] = $cc; }
  $types = []; foreach (rows("SELECT chapter_type t, COUNT(*) n FROM chapters WHERE $w GROUP BY chapter_type", $p) as $r) $types[$r['t']] = (int) $r['n'];
  $fun = 0; $tot = 0; foreach (rows("SELECT * FROM chapters WHERE $w AND status IN ('eligible','active','full') LIMIT 600", $p) as $c) { $tot++; if (chapter_functional($c)['functional']) $fun++; }
  return ['types' => CHAPTER_TYPES, 'type_hints' => CHAPTER_TYPE_HINT, 'type_counts' => $types, 'boundaries' => CHAPTER_BOUNDARIES, 'minimum' => policy_int('chapter_min_active'), 'capacity' => policy_int('chapter_capacity'),
    'framework_note' => 'The Chapter Framework recommends a minimum of 10, an ideal of 20 to 30 and a maximum of 50 members as a suggestion, not approved policy. WDOS keeps the decision of 3 December 2026 (D03): a minimum of 30 and a maximum of 50.',
    'functional' => ['of_open' => $tot, 'functional' => $fun], 'quarter' => cluster_quarter($cc ?: null), 'proposals' => array_map('cp_shape', $props), 'statuses' => CP_STATUS,
    'can_propose' => $hq || ($seat && $seat['depth'] <= 4), 'is_hq' => $hq, 'my_place' => $seat ? $seat['place'] + ['network' => $seat['network']] : null, 'country' => $cc];
});
route('POST', '/chapters/proposals', function () {
  $u = require_user(); $b = body(); $hq = is_hq($u); $seat = lm_seat_of((int) $u['id']);
  if (!$hq && (!$seat || $seat['depth'] > 4)) fail(403, 'A chapter can be proposed by a Community Cluster leader or a leader above, or by HQ.', 'forbidden');
  $type = (string) ($b['chapter_type'] ?? ''); if (!isset(CHAPTER_TYPES[$type])) fail(422, 'Choose the type of chapter.', 'chapter_type');
  $net = $hq ? (in_array($b['network'] ?? '', ['WGMN', 'WNNN'], true) ? $b['network'] : '') : $seat['network']; if ($net === '') fail(422, 'Choose the network.', 'network');
  $name = str_in('name', 190); if (mb_strlen($name) < 3) fail(422, 'Give the chapter a name.', 'name');
  $cc = strtoupper(str_in('country_code', 2)); if (!$hq) $cc = $seat['place']['cc']; if (!isset(world_all()[$cc])) fail(422, 'Choose the country.', 'country_code');
  $state = str_in('state_region', 120); $lga = str_in('lga', 120); $comm = str_in('community', 120);
  if (!$hq) {      // a leader proposes inside her own area: the parts of the place her seat already fixes are hers
    if ($seat['place']['state'] !== '') $state = $seat['place']['state'];
    if ($seat['place']['lga'] !== '') $lga = $seat['place']['lga'];
    if ($seat['place']['comm'] !== '') $comm = $seat['place']['comm'];
  }
  if ($state === '' || $lga === '' || $comm === '') fail(422, 'Every chapter sits in the geographical structure: give its state or region, LGA or district, and community cluster.', 'community');
  if ($type !== 'geographical' && $type !== 'virtual' && str_in('host_name', 190) === '') fail(422, 'Name the institution, profession, enterprise, faith community or association the chapter serves.', 'host_name');
  if (empty($b['boundaries'])) fail(422, 'Confirm that the chapter will keep to the chapter boundaries.', 'boundaries');
  $leader = (int) ($b['proposed_leader_id'] ?? 0) ?: null; if ($leader && !val("SELECT 1 FROM users WHERE id=? AND status='active' AND network=?", [$leader, $net])) fail(422, 'The proposed leader must be an active member of the same network.', 'proposed_leader_id');
  $id = ins('INSERT INTO chapter_proposals (proposed_by,network,chapter_type,name,host_name,country_code,state_region,lga,community,purpose,expected_members,proposed_leader_id,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    [(int) $u['id'], $net, $type, $name, str_in('host_name', 190), $cc, $state, $lga, $comm, str_in('purpose', 2000), max(0, (int) ($b['expected_members'] ?? 0)), $leader, 'submitted', now(), now()]);
  notify_hq('chapter', 'Chapter proposal: ' . $name, (CHAPTER_TYPES[$type]) . ' chapter, ' . $comm . ', ' . $lga . ', ' . country_name($cc) . '. Screen it in the chapter framework.', '#/chapter-framework');
  log_activity((int) $u['id'], null, 'chapter_proposed', $name, 'chapter_proposal', $id);
  return ['ok' => true, 'id' => $id];
});
route('POST', '/hq/chapters/proposals/(\d+)', function ($id) {
  $me = require_hq(); $p = row('SELECT * FROM chapter_proposals WHERE id=?', [(int) $id]); if (!$p) fail(404, 'That proposal was not found.', 'not_found');
  $act = str_in('action', 12); $note = str_in('note', 1000);
  if (!in_array($p['status'], ['submitted', 'screening'], true)) fail(409, 'This proposal has already been decided.', 'decided');
  if ($act === 'screening') { q("UPDATE chapter_proposals SET status='screening', screening_note=?, updated_at=? WHERE id=?", [$note, now(), (int) $id]); notify((int) $p['proposed_by'], 'chapter', 'Your chapter proposal is being screened', $p['name'] . ($note !== '' ? ". HQ wrote: $note" : '.'), '#/chapter-framework'); return ['ok' => true, 'status' => 'screening']; }
  if ($act === 'decline') { if (mb_strlen($note) < 3) fail(422, 'Give the reason, so the proposer can act on it.', 'note');
    q("UPDATE chapter_proposals SET status='declined', screening_note=?, decided_by=?, decided_at=?, updated_at=? WHERE id=?", [$note, (int) $me['id'], now(), now(), (int) $id]);
    notify((int) $p['proposed_by'], 'chapter', 'Chapter proposal declined: ' . $p['name'], 'HQ wrote: ' . $note, '#/chapter-framework'); return ['ok' => true, 'status' => 'declined']; }
  if ($act !== 'approve') fail(422, 'Choose screening, approve or decline.', 'action');
  world_ensure_country($p['country_code']);
  // register: the chapter is created in its place in the geographical structure, with its type, and starts as developing
  $cid = chapter_create($p['network'], $p['country_code'], $p['state_region'], $p['lga'], $p['community'], (int) $me['id']);
  q('UPDATE chapters SET chapter_type=?, host_name=?, proposal_id=?, name=? WHERE id=?', [$p['chapter_type'], $p['host_name'], (int) $id, mb_substr($p['name'], 0, 190), $cid]);
  $leaderNote = '';
  if ($p['proposed_leader_id']) {
    $lid = (int) $p['proposed_leader_id'];
    if (val('SELECT 1 FROM seats WHERE user_id=? AND ends_at IS NULL', [$lid])) $leaderNote = ' The proposed leader already serves in another seat, so appoint the chapter leader from the chapter page.';
    else { $unit = (int) (val("SELECT id FROM org_units WHERE level='state_region' AND country_code=? AND name=?", [$p['country_code'], $p['state_region']]) ?: world_ensure_country($p['country_code']));
      seat_open($lid, 'chapter_lead', $p['network'], $unit, $p['community'], 'appointed', (int) $me['id'], ['lga' => $p['lga'], 'community' => $p['community'], 'chapter_id' => $cid]);
      notify($lid, 'appointment', 'You are appointed to lead ' . $p['name'], 'WODDI HQ approved the chapter and appointed you its leader. Open My appointment to accept.', '#/my-role'); }
  }
  q("UPDATE chapter_proposals SET status='approved', screening_note=?, decided_by=?, decided_at=?, chapter_id=?, updated_at=? WHERE id=?", [$note, (int) $me['id'], now(), $cid, now(), (int) $id]);
  notify((int) $p['proposed_by'], 'chapter', 'Chapter approved: ' . $p['name'], 'It is registered in WDOS. It becomes active at ' . policy_int('chapter_min_active') . ' members.', '#/chapter/' . $cid);
  log_activity((int) $me['id'], null, 'chapter_approved', $p['name'], 'chapter', $cid);
  return ['ok' => true, 'status' => 'approved', 'chapter_id' => $cid, 'note' => trim($leaderNote)];
});
route('POST', '/hq/chapters/(\d+)/type', function ($id) {
  $me = require_hq(); $type = str_in('chapter_type', 16); if (!isset(CHAPTER_TYPES[$type])) fail(422, 'Choose the type of chapter.', 'chapter_type');
  q('UPDATE chapters SET chapter_type=?, host_name=? WHERE id=?', [$type, str_in('host_name', 190), (int) $id]); log_activity((int) $me['id'], null, 'chapter_type', CHAPTER_TYPES[$type], 'chapter', (int) $id);
  return ['ok' => true];
});
route('GET', '/chapters/(\d+)/functional', function ($id) {
  $u = require_user(); $c = row('SELECT * FROM chapters WHERE id=?', [(int) $id]); if (!$c || chapter_access($u, $c) === '') fail(404, 'That chapter was not found.', 'not_found');
  return chapter_functional($c) + ['boundaries' => CHAPTER_BOUNDARIES, 'type' => CHAPTER_TYPES[$c['chapter_type'] ?? 'geographical'] ?? 'Geographical', 'host_name' => (string) ($c['host_name'] ?? '')];
});

/* ============================================================== HQ task assignments ============================================================= */
route('GET', '/hq/task-campaigns', function () {
  require_hq(); $st = (string) ($_GET['status'] ?? ''); $w = '1=1'; $p = [];
  if (in_array($st, ['draft', 'assigned'], true)) { $w = 'status=?'; $p[] = $st; }
  if (($s = trim((string) ($_GET['q'] ?? ''))) !== '') { $w .= ' AND title LIKE ?'; $p[] = "%$s%"; }
  return ['items' => array_map('tc_shape', rows("SELECT * FROM task_campaigns WHERE $w ORDER BY id DESC LIMIT 120", $p)), 'stats' => tc_stats(),
    'options' => ['levels' => TC_LEVELS, 'coverage' => TC_COVERAGE, 'assign' => TC_ASSIGN, 'submission' => TC_SUBMIT, 'priorities' => ['normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'], 'statuses' => TASK_STATUS_LABEL]];
});
function tc_read(array $b, array $c = []): array {
  $c['title'] = mb_substr(trim((string) ($b['title'] ?? $c['title'] ?? '')), 0, 190); if (mb_strlen($c['title']) < 3) fail(422, 'Give the task a title.', 'title');
  $c['network'] = in_array($b['network'] ?? '', ['WGMN', 'WNNN', 'both'], true) ? $b['network'] : 'both';
  $c['level'] = isset(TC_LEVELS[$b['level'] ?? '']) ? $b['level'] : 'all';
  $c['coverage'] = isset(TC_COVERAGE[$b['coverage'] ?? '']) ? $b['coverage'] : 'global';
  $c['coverage_cc'] = strtoupper(mb_substr((string) ($b['coverage_cc'] ?? ''), 0, 2)); $c['coverage_state'] = mb_substr(trim((string) ($b['coverage_state'] ?? '')), 0, 120);
  $c['coverage_lga'] = mb_substr(trim((string) ($b['coverage_lga'] ?? '')), 0, 120); $c['coverage_community'] = mb_substr(trim((string) ($b['coverage_community'] ?? '')), 0, 120); $c['coverage_chapter'] = (int) ($b['coverage_chapter'] ?? 0) ?: null;
  $need = ['country' => ['coverage_cc'], 'region' => ['coverage_cc', 'coverage_state'], 'district' => ['coverage_cc', 'coverage_state', 'coverage_lga'], 'cluster' => ['coverage_cc', 'coverage_state', 'coverage_lga', 'coverage_community'], 'chapter' => ['coverage_chapter']][$c['coverage']] ?? [];
  foreach ($need as $k) if (empty($c[$k])) fail(422, 'Name the ' . ['coverage_cc' => 'country', 'coverage_state' => 'state or region', 'coverage_lga' => 'LGA or district', 'coverage_community' => 'community cluster', 'coverage_chapter' => 'chapter'][$k] . ' this task covers.', $k);
  $c['assign_to'] = isset(TC_ASSIGN[$b['assign_to'] ?? '']) ? $b['assign_to'] : 'all';
  $c['people'] = implode(',', array_slice(array_values(array_unique(array_filter(array_map('intval', is_array($b['people'] ?? null) ? $b['people'] : [])))), 0, 400));
  if ($c['assign_to'] === 'selected' && $c['people'] === '') fail(422, 'Choose the leaders this task is for.', 'people');
  $c['instructions'] = mb_substr(trim((string) ($b['instructions'] ?? '')), 0, 8000);
  $c['due_on'] = work_date(mb_substr((string) ($b['due_on'] ?? ''), 0, 10));
  $c['priority'] = in_array($b['priority'] ?? '', ['normal', 'high', 'urgent'], true) ? $b['priority'] : 'normal';
  $c['submission'] = isset(TC_SUBMIT[$b['submission'] ?? '']) ? $b['submission'] : 'written_files';
  $c['files'] = implode(',', array_slice(array_values(array_filter(array_map('intval', is_array($b['files'] ?? null) ? $b['files'] : []))), 0, 10));
  return $c;
}
route('POST', '/hq/task-campaigns/preview', function () {
  require_hq(); $c = tc_read(body()); $ids = tc_targets($c + ['id' => 0]);
  $names = $ids ? rows('SELECT id, first_name, last_name FROM users WHERE id IN (' . implode(',', array_slice($ids, 0, 12)) . ')') : [];
  return ['count' => count($ids), 'sample' => array_map(fn($r) => trim($r['first_name'] . ' ' . $r['last_name']), $names)];
});
route('POST', '/hq/task-campaigns', function () {
  $me = require_hq(); $b = body(); $id = (int) ($b['id'] ?? 0); $old = $id ? row('SELECT * FROM task_campaigns WHERE id=?', [$id]) : null;
  if ($id && !$old) fail(404, 'That task was not found.', 'not_found');
  if ($old && $old['status'] === 'assigned') fail(409, 'This task has been assigned. Extend or reassign it from its page.', 'assigned');
  $c = tc_read($b); $cols = ['title', 'network', 'level', 'coverage', 'coverage_cc', 'coverage_state', 'coverage_lga', 'coverage_community', 'coverage_chapter', 'assign_to', 'people', 'instructions', 'due_on', 'priority', 'submission', 'files'];
  if ($old) q('UPDATE task_campaigns SET ' . implode(',', array_map(fn($k) => "$k=?", $cols)) . ', updated_at=? WHERE id=?', array_merge(array_map(fn($k) => $c[$k], $cols), [now(), $id]));
  else $id = ins('INSERT INTO task_campaigns (' . implode(',', $cols) . ',status,created_by,created_at,updated_at) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ",'draft',?,?,?)", array_merge(array_map(fn($k) => $c[$k], $cols), [(int) $me['id'], now(), now()]));
  $made = 0;
  if (($b['action'] ?? 'draft') === 'assign') {
    if (mb_strlen($c['instructions']) < 10) fail(422, 'Write the instructions before assigning the task.', 'instructions');
    if (!$c['due_on']) fail(422, 'Set the deadline before assigning the task.', 'due_on');
    $made = tc_assign(row('SELECT * FROM task_campaigns WHERE id=?', [$id]), (int) $me['id']);
    if (!$made && !val('SELECT 1 FROM tasks WHERE campaign_id=?', [$id])) { q("UPDATE task_campaigns SET status='draft', assigned_at=NULL WHERE id=?", [$id]); fail(422, 'No serving leader matches these criteria. The task was kept as a draft.', 'criteria'); }
    after_response(fn() => push_drain(60)); after_response(fn() => mail_drain(10));
    log_activity((int) $me['id'], null, 'task_assigned', $c['title'] . " ($made leaders)", 'task_campaign', $id);
  }
  return ['ok' => true, 'id' => $id, 'assigned' => $made];
});
route('GET', '/hq/task-campaigns/(\d+)', function ($id) {
  require_hq(); $c = row('SELECT * FROM task_campaigns WHERE id=?', [(int) $id]); if (!$c) fail(404, 'That task was not found.', 'not_found');
  $w = 't.campaign_id=?'; $p = [(int) $id]; $st = (string) ($_GET['status'] ?? '');
  if ($st === 'overdue') { $w .= ' AND t.status IN ' . TASK_OPEN . ' AND t.due_on<?'; $p[] = work_today(); } elseif (isset(TASK_STATUS_LABEL[$st])) { $w .= ' AND t.status=?'; $p[] = $st; }
  if (($s = trim((string) ($_GET['q'] ?? ''))) !== '') { $w .= " AND CONCAT(a.first_name,' ',a.last_name) LIKE ?"; $p[] = "%$s%"; }
  $items = array_map(fn($t) => task_shape($t) + ['status_label' => TASK_STATUS_LABEL[$t['status']] ?? $t['status'], 'submitted_at' => $t['submitted_at'] ?? null, 'resubmissions' => (int) ($t['resubmissions'] ?? 0), 'title_of' => (string) (($x = current_seat((int) $t['assignee_id'])) ? seat_title($x) : '')],
    rows(TASK_SELECT . " WHERE $w ORDER BY FIELD(t.status,'submitted','under_review','returned','in_progress','open','completed','cancelled'), t.id LIMIT 600", $p));
  return ['campaign' => tc_shape($c), 'items' => $items, 'files' => function_exists('doc_list') && $c['files'] !== '' ? array_values(array_filter(array_map(fn($f) => row('SELECT id, name, mime FROM doc_files WHERE id=?', [(int) $f]), explode(',', $c['files'])))) : []];
});
route('POST', '/hq/task-campaigns/(\d+)/delete', function ($id) {
  $me = require_hq(); $c = row('SELECT * FROM task_campaigns WHERE id=?', [(int) $id]); if (!$c) fail(404, 'That task was not found.', 'not_found');
  if ($c['status'] !== 'draft') fail(409, 'Only a draft can be deleted. Cancel the tasks of an assigned one instead.', 'assigned');
  q('DELETE FROM task_campaigns WHERE id=?', [(int) $id]); log_activity((int) $me['id'], null, 'task_draft_deleted', $c['title']); return ['ok' => true];
});
route('POST', '/hq/tasks/(\d+)/extend', function ($id) {
  $me = require_hq(); $t = task_get((int) $id); $due = work_date(str_in('due_on', 10)); if (!$due) fail(422, 'Choose the new deadline.', 'due_on');
  if ($t['due_on'] && $due <= $t['due_on']) fail(422, 'An extension moves the deadline later.', 'due_on');
  q('UPDATE tasks SET due_on=?, updated_at=? WHERE id=?', [$due, now(), (int) $id]); task_history((int) $id, $t['campaign_id'] ? (int) $t['campaign_id'] : null, (int) $me['id'], 'extended', ($t['due_on'] ?: 'no deadline') . ' to ' . $due . (str_in('note', 300) !== '' ? '. ' . str_in('note', 300) : ''));
  q("DELETE FROM task_history WHERE task_id=? AND action='reminder'", [(int) $id]);      // reminders start again from the new deadline
  notify((int) $t['assignee_id'], 'task', 'Deadline extended: ' . mb_substr($t['title'], 0, 100), 'New deadline ' . date('j M Y', strtotime($due)) . '.', '#/tasks/' . $id);
  return ['ok' => true, 'due_on' => $due];
});
route('POST', '/hq/tasks/(\d+)/reassign', function ($id) {
  $me = require_hq(); $t = task_get((int) $id); $to = (int) (body()['user_id'] ?? 0);
  if (!$to || !val("SELECT 1 FROM users WHERE id=? AND status='active'", [$to])) fail(422, 'Choose the leader who takes this task over.', 'user_id');
  if ($to === (int) $t['assignee_id']) fail(422, 'That leader already holds this task.', 'user_id');
  $from = (int) $t['assignee_id']; q("UPDATE tasks SET assignee_id=?, status=IF(status IN ('completed','cancelled'),status,'open'), updated_at=? WHERE id=?", [$to, now(), (int) $id]);
  task_history((int) $id, $t['campaign_id'] ? (int) $t['campaign_id'] : null, (int) $me['id'], 'reassigned', 'From ' . work_name(row('SELECT first_name,last_name FROM users WHERE id=?', [$from])) . ' to ' . work_name(row('SELECT first_name,last_name FROM users WHERE id=?', [$to])) . (str_in('note', 300) !== '' ? '. ' . str_in('note', 300) : ''));
  notify($to, 'task', 'Task reassigned to you: ' . mb_substr($t['title'], 0, 100), 'WODDI HQ gave you this task.', '#/tasks/' . $id);
  notify($from, 'task', 'Task reassigned: ' . mb_substr($t['title'], 0, 100), 'WODDI HQ passed this task to another leader. You no longer need to do it.', '#/tasks');
  return ['ok' => true];
});
route('GET', '/tasks/(\d+)/history', function ($id) {
  $u = require_user(); $t = task_get((int) $id); task_rights($u, $t);
  return ['items' => rows("SELECT h.action, h.detail, h.created_at, COALESCE(CONCAT(u.first_name,' ',u.last_name),'WDOS') by_name FROM task_history h LEFT JOIN users u ON u.id=h.user_id WHERE h.task_id=? AND h.action<>'reminder' ORDER BY h.id", [(int) $id]),
    'submission' => (string) ($t['submission'] ?? ''), 'submission_label' => TC_SUBMIT[$t['submission'] ?? ''] ?? '', 'status_label' => TASK_STATUS_LABEL[$t['status']] ?? $t['status']];
});
/* A leader's own task history, and HQ's view of any leader's: every task with its status and dates. */
route('GET', '/tasks/history', function () {
  $u = require_user(); $who = (int) ($_GET['user'] ?? $u['id']); if ($who !== (int) $u['id'] && !is_hq($u)) fail(403, 'You can see your own task history only.', 'forbidden');
  $items = array_map(fn($t) => task_shape($t) + ['status_label' => TASK_STATUS_LABEL[$t['status']] ?? $t['status'], 'submitted_at' => $t['submitted_at'] ?? null], rows(TASK_SELECT . ' WHERE t.assignee_id=? ORDER BY t.id DESC LIMIT 300', [$who]));
  $done = count(array_filter($items, fn($t) => $t['status'] === 'completed')); $live = count(array_filter($items, fn($t) => $t['status'] !== 'cancelled'));
  return ['items' => $items, 'completion_rate' => $live ? (int) round(100 * $done / $live) : null, 'name' => (string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [$who])];
});
route('GET', '/hq/task-campaigns/(\d+)/export', function ($id) {
  require_hq(); $c = row('SELECT * FROM task_campaigns WHERE id=?', [(int) $id]); if (!$c) fail(404, 'That task was not found.', 'not_found');
  $rows = []; foreach (rows(TASK_SELECT . ' WHERE t.campaign_id=? ORDER BY a.first_name, a.last_name', [(int) $id]) as $t) { $s = task_shape($t); $x = current_seat((int) $t['assignee_id']);
    $rows[] = [trim($s['assignee']['first_name'] . ' ' . $s['assignee']['last_name']), $x ? seat_title($x) : '', $t['network'], $s['overdue'] ? 'Overdue' : (TASK_STATUS_LABEL[$t['status']] ?? $t['status']), (string) $t['due_on'], (string) ($t['submitted_at'] ?? ''), (string) ($t['completed_at'] ?? ''), (int) ($t['resubmissions'] ?? 0)]; }
  $head = ['Leader', 'Position', 'Network', 'Status', 'Deadline', 'Submitted', 'Approved', 'Resubmissions']; $st = tc_stats((int) $id);
  if (($_GET['format'] ?? 'xlsx') === 'pdf') xp_pdf('WDOS-task-' . $id . '.pdf', 'Task: ' . $c['title'], 'Deadline ' . ($c['due_on'] ?: 'none') . ' · ' . (TC_SUBMIT[$c['submission']] ?? ''), [
    ['h' => 'Monitoring'], ['kv' => [['Total', $st['total']], ['Submitted', $st['submitted']], ['In progress', $st['in_progress']], ['Pending', $st['pending']], ['Overdue', $st['overdue']], ['Approved', $st['approved']], ['Submitted (%)', $st['pct_submitted'] . '%']]],
    ['h' => 'Instructions'], ['p' => $c['instructions']], ['h' => 'Leaders'], ['table' => [$head, $rows]]]);
  xp_xlsx('WDOS-task-' . $id . '.xlsx', 'Task ' . $id, $head, $rows);
});

/* =============================================================== the Monthly Report =============================================================== */
route('GET', '/reporting/report/(\d+)/extra', function ($id) {
  $u = require_user(); $r = rp_report((int) $id); $rt = rp_rights($u, $r); if (!$rt['view'] && !$rt['review']) fail(403, 'This report is outside your area.', 'forbidden');
  if ($rt['review'] && in_array($r['status'], ['submitted', 'escalated'], true) && empty($r['review_opened_at'])) { q('UPDATE report_instances SET review_opened_at=? WHERE id=?', [now(), (int) $id]); $r['review_opened_at'] = now();
    if ((int) $r['owner_id'] !== (int) $u['id']) notify((int) $r['owner_id'], 'report', $r['report_no'] . ' is under review', 'Opened by ' . trim($u['first_name'] . ' ' . $u['last_name']) . '.', '#/reporting/r/' . $id); }
  [$k, $label] = rpx_status($r); $node = rp_node_for($r); $below = [];
  if ($node) foreach (rp_direct_units((int) $node['user_id']) as $n) {
    $x = row("SELECT * FROM report_instances WHERE unit_key=? AND template=? AND period_start=? AND status<>'superseded' ORDER BY version DESC LIMIT 1", [$n['unit_key'], $r['template'], $r['period_start']]);
    $below[] = ['name' => trim($n['first_name'] . ' ' . $n['last_name']), 'title' => $n['title'], 'unit' => rp_unit_label($n), 'report_id' => $x ? (int) $x['id'] : null, 'status' => $x ? rpx_status($x)[1] : (rp_today()->format('Y-m-d') > ($r['due_on'] ?? '9999') ? 'Overdue' : 'Pending')];
  }
  return ['status' => $k, 'status_label' => $label, 'acknowledged_at' => $r['acknowledged_at'] ?? null, 'below' => $below,
    'consolidation' => 'Figures are counted once from WDOS records for the whole area, never added up from the reports below, so nothing is counted twice from Chapter to Cluster, District, Region, Country and HQ.'];
});
function rpx_filtered(array $u): array {
  $hq = is_hq($u); $w = "r.template='monthly_leadership' AND r.status<>'superseded'"; $p = [];
  if (!$hq) { $keys = array_map(fn($n) => db()->quote($n['unit_key']), array_filter(rp_tree(), fn($n) => rp_is_above($u, $n))); $me = rp_me($u); if ($me['unit_key']) $keys[] = db()->quote($me['unit_key']); $w .= ' AND r.unit_key IN (' . ($keys ? implode(',', $keys) : "''") . ')'; }
  if (preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? ''))) { $w .= ' AND r.period_start=?'; $p[] = $_GET['month'] . '-01'; }
  if (in_array($_GET['network'] ?? '', ['WGMN', 'WNNN'], true)) { $w .= ' AND r.network=?'; $p[] = $_GET['network']; }
  if (preg_match('/^[A-Z]{2}$/', (string) ($_GET['country'] ?? ''))) { $w .= ' AND r.org_unit_id IN (SELECT id FROM org_units WHERE country_code=?)'; $p[] = $_GET['country']; }
  if (($s = trim((string) ($_GET['q'] ?? ''))) !== '') { $w .= " AND (CONCAT(o.first_name,' ',o.last_name) LIKE ? OR r.unit_label LIKE ? OR r.report_no LIKE ?)"; array_push($p, "%$s%", "%$s%", "%$s%"); }
  $list = rows(RP_LIST . " WHERE $w ORDER BY r.period_start DESC, r.updated_at DESC LIMIT 500", $p);
  $st = (string) ($_GET['status'] ?? ''); $out = [];
  foreach ($list as $r) { [$k, $l] = rpx_status($r); if ($st !== '' && $k !== $st) continue; $out[] = rp_brief($r) + ['state' => $k, 'state_label' => $l]; }
  return $out;
}
route('GET', '/reporting/search', function () { $u = require_user(); return ['items' => rpx_filtered($u), 'statuses' => ['pending' => 'Pending', 'submitted' => 'Submitted', 'under_review' => 'Under review', 'reviewed' => 'Reviewed', 'returned' => 'Clarification requested', 'overdue' => 'Overdue']]; });
route('GET', '/reporting/export', function () {
  $u = require_user(); $items = rpx_filtered($u); $head = ['Report', 'Leader', 'Unit', 'Network', 'Month', 'Status', 'Nil', 'Submitted', 'On time', 'New members', 'Leadership referrals', 'Activities and meetings', 'Reached'];
  $rows = [];
  foreach ($items as $b) { $r = rp_report((int) $b['id']); $snap = json_decode((string) $r['snapshot'], true) ?: []; $pf = $snap['performance'] ?? [];
    $rows[] = [$b['report_no'], $b['owner'] ?? '', $b['unit_label'], $b['network'], substr($b['period_start'], 0, 7), $b['state_label'], $b['is_nil'] ? 'Yes' : '', (string) $b['submitted_at'], $b['on_time'] === null ? '' : ($b['on_time'] ? 'Yes' : 'No'),
      $pf['new_members'] ?? '', $pf['leadership_referrals'] ?? '', $pf['activities_meetings'] ?? '', $pf['reached'] ?? '']; }
  if (($_GET['format'] ?? 'xlsx') === 'pdf') xp_pdf('WDOS-monthly-reports.pdf', 'Monthly Reports', count($rows) . ' reports', [['table' => [['Report', 'Leader', 'Unit', 'Month', 'Status', 'New', 'Reached'], array_map(fn($x) => [$x[0], $x[1], $x[2], $x[4], $x[5], $x[9], $x[12]], $rows)]]]);
  xp_xlsx('WDOS-monthly-reports-' . gmdate('Y-m-d') . '.xlsx', 'Monthly reports', $head, $rows);
});
route('GET', '/reporting/report/(\d+)/export', function ($id) {
  $u = require_user(); $r = rp_report((int) $id); $rt = rp_rights($u, $r); if (!$rt['view'] && !$rt['review']) fail(403, 'This report is outside your area.', 'forbidden');
  $t = rp_template($r['template']); $a = json_decode((string) $r['answers'], true) ?: []; $node = rp_node_for($r);
  $snap = json_decode((string) $r['snapshot'], true); if (!is_array($snap)) $snap = $node ? rp_snapshot($node, $r['period_start'], $r['period_end'], $r['template']) : [];
  $owner = (string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $r['owner_id']]); $seat = current_seat((int) $r['owner_id']);
  $kv = [['Leader', $owner], ['Position', $seat ? seat_title($seat) : ''], ['Unit', $r['unit_label']], ['Network', $r['network']], ['Period', $r['period_start'] . ' to ' . $r['period_end']], ['Status', rpx_status($r)[1]], ['Report number', $r['report_no'] . ' v' . $r['version']]];
  $blocks = [['h' => 'Leader information'], ['kv' => $kv]];
  $lab = ['new_members' => 'New members', 'leadership_referrals' => 'Leadership referrals', 'activities_meetings' => 'Activities and meetings', 'reached' => 'Members and beneficiaries reached'];
  if (!empty($snap['performance'])) { $blocks[] = ['h' => 'Monthly performance']; $blocks[] = ['kv' => array_map(fn($k) => [$lab[$k] ?? $k, $snap['performance'][$k]], array_keys($snap['performance']))]; }
  if (!empty($snap['level_growth'])) { $g = $snap['level_growth']; unset($g['level']); if ($g) { $blocks[] = ['h' => 'Figures for your level']; $blocks[] = ['kv' => array_map(fn($k) => [ucfirst(str_replace('_', ' ', $k)), $g[$k]], array_keys($g))]; } }
  if ((int) $r['is_nil'] === 1) { $blocks[] = ['h' => 'Nil Activity Report']; $blocks[] = ['p' => $r['nil_reason']]; }
  foreach ($t['definition']['sections'] ?? [] as $sec) foreach ($sec['fields'] ?? [] as $f) { $v = $a[$f['key']] ?? ''; if (is_array($v)) $v = implode('; ', array_map(fn($x) => is_array($x) ? implode(', ', $x) : (string) $x, $v)); if (trim((string) $v) === '') continue; $blocks[] = ['h' => $f['label']]; $blocks[] = ['p' => (string) $v]; }
  $files = function_exists('doc_list') ? doc_list('report', (int) $id) : []; if ($files) { $blocks[] = ['h' => 'Attached files']; $blocks[] = ['p' => implode("\n", array_map(fn($f) => '- ' . ($f['name'] ?? 'file'), $files))]; }
  foreach (rows("SELECT v.action, v.note, v.created_at, COALESCE(CONCAT(u.first_name,' ',u.last_name),'WDOS') by_name FROM report_reviews v LEFT JOIN users u ON u.id=v.by_user WHERE v.report_id=? ORDER BY v.id", [(int) $id]) as $i => $v) { if ($i === 0) $blocks[] = ['h' => 'Review history']; $blocks[] = ['p' => $v['created_at'] . ' · ' . $v['by_name'] . ' · ' . $v['action'] . ($v['note'] !== '' ? ': ' . $v['note'] : '')]; }
  if (($_GET['format'] ?? 'pdf') === 'xlsx') { $rows = []; foreach ($blocks as $i => $b) { if (isset($b['kv'])) foreach ($b['kv'] as [$k, $v]) $rows[] = [$k, $v]; if (isset($b['p'])) $rows[] = [$blocks[$i - 1]['h'] ?? '', $b['p']]; } xp_xlsx('WDOS-' . $r['report_no'] . '.xlsx', $r['report_no'], ['Item', 'Value'], $rows); }
  xp_pdf('WDOS-' . $r['report_no'] . '.pdf', 'Monthly Report · ' . substr($r['period_start'], 0, 7), $r['report_no'] . ' · ' . $owner, $blocks);
});

/* ======================================================= AI oversight and the executive summary ======================================================= */
route('GET', '/hq/oversight', function () {
  require_hq(); $rows = oversight_rows(['network' => (string) ($_GET['network'] ?? ''), 'cc' => (string) ($_GET['country'] ?? ''), 'level' => (string) ($_GET['level'] ?? '')]);
  if (($s = mb_strtolower(trim((string) ($_GET['q'] ?? '')))) !== '') $rows = array_values(array_filter($rows, fn($r) => str_contains(mb_strtolower($r['name'] . ' ' . $r['place'] . ' ' . $r['title']), $s)));
  if (($f = (string) ($_GET['flag'] ?? '')) !== '') $rows = array_values(array_filter($rows, fn($r) => match ($f) { 'report' => in_array($r['report'], ['overdue', 'returned'], true), 'tasks' => $r['tasks_overdue'] > 0, 'low' => $r['score'] < 50, 'onboarding' => $r['onboarding'] < 100, default => true }));
  $n = count($rows);
  return ['rows' => array_slice($rows, 0, 800), 'total' => $n, 'average' => $n ? (int) round(array_sum(array_column($rows, 'score')) / $n) : null,
    'counts' => ['report_overdue' => count(array_filter($rows, fn($r) => $r['report'] === 'overdue')), 'tasks_overdue' => count(array_filter($rows, fn($r) => $r['tasks_overdue'] > 0)), 'below_50' => count(array_filter($rows, fn($r) => $r['score'] < 50)),
      'reports_in' => count(array_filter($rows, fn($r) => in_array($r['report'], ['submitted', 'under_review', 'reviewed'], true)))],
    'scoring' => 'Out of 100: monthly report in 35 (pending before the deadline 20), tasks handed in 30, onboarding 20, signed in within 14 days 15; minus 5 for each overdue task, at most 15.'];
});
route('GET', '/hq/oversight/export', function () {
  require_hq(); $rows = oversight_rows(['network' => (string) ($_GET['network'] ?? ''), 'cc' => (string) ($_GET['country'] ?? ''), 'level' => (string) ($_GET['level'] ?? '')]);
  $head = ['Leader', 'Position', 'Place', 'Network', 'Monthly report', 'Tasks handed in (%)', 'Overdue tasks', 'Onboarding (%)', 'Last sign-in', 'Score', 'Needs attention'];
  $data = array_map(fn($r) => [$r['name'], $r['title'], $r['place'], $r['network'], str_replace('_', ' ', $r['report']), $r['task_rate'] ?? '', $r['tasks_overdue'], $r['onboarding'], (string) $r['last_seen_at'], $r['score'], implode('; ', $r['flags'])], $rows);
  if (($_GET['format'] ?? 'xlsx') === 'pdf') xp_pdf('WDOS-leader-compliance.pdf', 'Leader reports, tasks and compliance', count($rows) . ' serving leaders', [['table' => [['Leader', 'Place', 'Report', 'Tasks %', 'Overdue', 'Score'], array_map(fn($x) => [$x[0], $x[2], $x[4], $x[5], $x[6], $x[9]], $data)]]]);
  xp_xlsx('WDOS-leader-compliance-' . gmdate('Y-m-d') . '.xlsx', 'Leader compliance', $head, $data);
});
route('GET', '/hq/ai/executive', function () {
  $me = require_hq(); $s = exec_summary_latest();
  // v109.112: also one written before each network's countries were kept apart
  // a summary written before the one definition of "countries we are in" (v109.74) is written again, so it never disagrees with the dashboard
  if (!$s || strtotime($s['created_at']) < time() - 86400 || !isset($s['figures']['structure']['countries_we_are_in']) || !isset($s['figures']['structure']['countries_wgmn'])) $s = exec_summary_build((int) $me['id']);
  return $s;
});
route('POST', '/hq/ai/executive', function () { $me = require_hq(); return exec_summary_build((int) $me['id']); });
route('GET', '/hq/ai/leader/(\d+)', function ($id) { $me = require_hq(); return leader_ai_note((int) $id, (int) $me['id']); });

