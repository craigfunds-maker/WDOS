<?php
declare(strict_types=1);
/* v109.68 routes for the Founder's areas 24 to 40 and the corrections. Rules and figures are in opsfw_fns.php.
 * Every permission is checked here on the server: HQ by its access areas ('strategy', 'programmes'), leaders by their own seat,
 * envoys by what they own. Nothing relies on a hidden button. */

/* ================= 24. strategic targets ================= */
route('GET', '/targets', function () {
  $v = ofw_viewer(); if (!$v['hq'] && !$v['seat']) fail(403, 'Strategic targets are for HQ and volunteer leaders.', 'forbidden');
  ofw_seed_targets();
  $w = "status<>'deleted'"; $p = [];
  if (!$v['hq']) { $w .= " AND status='active' AND (scope IN ('africa','all') OR (scope='country' AND country_code=?))"; $p[] = $v['cc']; }
  return ['items' => array_map('ofw_target_shape', rows("SELECT * FROM targets WHERE $w ORDER BY status='active' DESC, due_on", $p)), 'can_edit' => $v['hq'] && hq_can($v['u'], 'strategy'),
    'levels' => ST_LEVELS, 'countries' => array_map(fn($c) => ['code' => $c['code'], 'name' => $c['name']], lm_countries()),
    'staff' => $v['hq'] ? rows("SELECT id, CONCAT(first_name,' ',last_name) name FROM users WHERE role IN ('hq_admin','super_admin') AND status='active' ORDER BY first_name") : []];
});
function ofw_target_input(): array {
  $b = body(); $metric = in_array($b['metric'] ?? '', ['seats', 'chapters', 'members', 'programmes', 'manual'], true) ? $b['metric'] : 'manual';
  $scope = in_array($b['scope'] ?? '', ['country', 'africa', 'all'], true) ? $b['scope'] : 'country';
  $cc = strtoupper(str_in('country_code', 4)); if ($scope === 'country' && $cc === '') fail(422, 'Choose the country.', 'country_code');
  $level = (string) ($b['level'] ?? ''); if ($metric === 'seats' && !isset(ST_LEVELS[$level])) fail(422, 'Choose the leadership level.', 'level');
  $title = str_in('title', 190); if (mb_strlen($title) < 3) fail(422, 'Give the target a title.', 'title');
  $start = ofw_date('start_on', true); $due = ofw_date('due_on', true); if ($due < $start) fail(422, 'The deadline is before the start.', 'due_on');
  $owner = ofw_int('owner_id', 1); if ($owner && !val("SELECT 1 FROM users WHERE id=? AND status='active'", [$owner])) fail(422, 'That responsible officer was not found.', 'owner_id');
  $net = in_array($b['network'] ?? '', ['WGMN', 'WNNN'], true) ? $b['network'] : '';
  return [$title, str_in('area', 40) ?: 'leadership', $net, $scope, $scope === 'country' ? $cc : '', $metric === 'seats' ? $level : '', $metric, ofw_int('target_value', 0), ofw_int('baseline', 0) ?? 0, $start, $due, $owner, str_in('notes', 2000)];
}
route('POST', '/hq/targets', function () {
  $u = ofw_need_hq('strategy'); $f = ofw_target_input();
  $id = ins('INSERT INTO targets (title,area,network,scope,country_code,level,metric,target_value,baseline,start_on,due_on,owner_id,notes,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge($f, ['active', (int) $u['id'], now()]));
  if ($f[11]) notify((int) $f[11], 'account', 'You are responsible for a strategic target', $f[0] . ', due ' . $f[10] . '.', '#/targets');
  log_activity((int) $u['id'], null, 'target_created', $f[0], 'target', $id);
  return ['ok' => true, 'id' => $id];
});
route('POST', '/hq/targets/(\d+)', function ($id) {
  $u = ofw_need_hq('strategy'); $t = row('SELECT * FROM targets WHERE id=?', [(int) $id]); if (!$t) fail(404, 'That target was not found.', 'not_found');
  if (isset(body()['status'])) { $st = in_array(body()['status'], ['active', 'achieved', 'closed'], true) ? body()['status'] : 'active'; q('UPDATE targets SET status=?, updated_at=? WHERE id=?', [$st, now(), (int) $id]); log_activity((int) $u['id'], null, 'target_status', $t['title'] . ': ' . $st, 'target', (int) $id); return ['ok' => true]; }
  $f = ofw_target_input();
  q('UPDATE targets SET title=?,area=?,network=?,scope=?,country_code=?,level=?,metric=?,target_value=?,baseline=?,start_on=?,due_on=?,owner_id=?,notes=?,updated_at=? WHERE id=?', array_merge($f, [now(), (int) $id]));
  log_activity((int) $u['id'], null, 'target_changed', $f[0], 'target', (int) $id);
  return ['ok' => true];
});
/** The responsible officer (or HQ) reports progress on a target WDOS cannot count by itself. */
route('POST', '/targets/(\d+)/update', function ($id) {
  $v = ofw_viewer(); $t = row('SELECT * FROM targets WHERE id=?', [(int) $id]); if (!$t) fail(404, 'That target was not found.', 'not_found');
  if (!($v['hq'] && hq_can($v['u'], 'strategy')) && (int) $t['owner_id'] !== $v['id']) fail(403, 'Only the responsible officer or HQ reports on this target.', 'forbidden');
  if ($t['metric'] !== 'manual') fail(422, 'WDOS counts this target by itself.', 'automatic');
  $val = ofw_int('value', 0); if ($val === null) fail(422, 'Enter the figure achieved so far.', 'value');
  q('INSERT INTO target_updates (target_id,value,note,by_id,created_at) VALUES (?,?,?,?,?)', [(int) $id, $val, str_in('note', 500), $v['id'], now()]);
  return ['ok' => true, 'target' => ofw_target_shape(row('SELECT * FROM targets WHERE id=?', [(int) $id]))];
});
route('GET', '/targets/(\d+)/updates', function ($id) {
  $v = ofw_viewer(); if (!$v['hq'] && !$v['seat']) fail(403, 'Strategic targets are for HQ and volunteer leaders.', 'forbidden');
  return ['items' => rows("SELECT t.value, t.note, t.created_at, CONCAT(u.first_name,' ',u.last_name) who FROM target_updates t JOIN users u ON u.id=t.by_id WHERE t.target_id=? ORDER BY t.id DESC LIMIT 50", [(int) $id])];
});

/* ================= 25, 26. programmes ================= */
function ofw_prog(int $id): array { $p = row('SELECT * FROM programmes WHERE id=?', [$id]); if (!$p) fail(404, 'That programme was not found.', 'not_found'); return $p; }
function ofw_prog_can(array $v, array $p, string $what): bool {
  if ($v['hq']) return $what === 'view' || hq_can($v['u'], 'programmes');
  if (!$v['seat']) return false;
  $mine = in_array($v['id'], [(int) $p['created_by'], (int) $p['officer_id'], (int) $p['submitted_by']], true);
  $sameNet = $p['network'] === '' || $p['network'] === $v['net'];
  $inPlace = $p['country_code'] === $v['cc'] && ($v['level'] === 'country' || ($p['state_region'] !== '' && mb_strtolower($p['state_region']) === mb_strtolower($v['state'])));
  if ($what === 'view') return $mine || ($inPlace && $sameNet);
  if ($what === 'edit') return ($mine || ($v['level'] === 'country' && $inPlace && $sameNet)) && in_array($p['status'], ['draft', 'returned'], true);
  return $mine || ($v['level'] === 'country' && $inPlace && $sameNet);       // run it: checklist, people, impact, outcomes
}
function ofw_prog_shape(array $p, array $v, bool $full = false): array {
  $o = ['id' => (int) $p['id'], 'code' => $p['code'], 'name' => $p['name'], 'kind' => $p['kind'], 'network' => $p['network'], 'country_code' => $p['country_code'], 'country' => country_name($p['country_code']),
    'state_region' => $p['state_region'], 'year' => (int) $p['year'], 'start_on' => $p['start_on'], 'end_on' => $p['end_on'], 'venue' => $p['venue'], 'status' => $p['status'], 'status_label' => OFW_PROG_STATUS[$p['status']] ?? $p['status'],
    'officer_id' => $p['officer_id'] ? (int) $p['officer_id'] : null, 'officer' => ofw_name($p['officer_id'] ? (int) $p['officer_id'] : null), 'created_by' => ofw_name((int) $p['created_by']),
    'expected_participants' => (int) $p['expected_participants'], 'submitted_at' => $p['submitted_at'], 'decided_at' => $p['decided_at'], 'decision_note' => $p['decision_note']];
  $items = row('SELECT COUNT(*) n, SUM(done_at IS NOT NULL) d FROM programme_items WHERE programme_id=?', [(int) $p['id']]);
  $o['checklist'] = ['total' => (int) $items['n'], 'done' => (int) $items['d']];
  $stagePct = ['draft' => 5, 'submitted' => 15, 'returned' => 10, 'rejected' => 0, 'approved' => 30, 'in_progress' => 50, 'completed' => 85, 'evaluated' => 100][$p['status']] ?? 0;
  $o['completion'] = in_array($p['status'], ['in_progress', 'approved'], true) && (int) $items['n'] ? max($stagePct, 30 + (int) round(55 * (int) $items['d'] / (int) $items['n'])) : $stagePct;
  if ($full) {
    $o += ['objectives' => (string) $p['objectives'], 'description' => (string) $p['description'], 'expected_outcomes' => (string) $p['expected_outcomes'], 'actual_outcomes' => (string) $p['actual_outcomes'],
      'evaluation' => (string) $p['evaluation'], 'evaluation_score' => $p['evaluation_score'] !== null ? (int) $p['evaluation_score'] : null, 'report_file_id' => $p['report_file_id'] ? (int) $p['report_file_id'] : null,
      'items' => rows("SELECT i.id, i.title, i.due_on, i.done_at, i.owner_id, CONCAT(u.first_name,' ',u.last_name) owner FROM programme_items i LEFT JOIN users u ON u.id=i.owner_id WHERE i.programme_id=? ORDER BY i.done_at IS NOT NULL, i.due_on IS NULL, i.due_on, i.id", [(int) $p['id']]),
      'people' => rows('SELECT id, user_id, name, phone, email, category, attended FROM programme_people WHERE programme_id=? ORDER BY name', [(int) $p['id']]),
      'budget' => rows('SELECT id, item, amount, currency FROM programme_budget WHERE programme_id=? ORDER BY id', [(int) $p['id']]),
      'impact' => rows("SELECT i.id, i.indicator, i.value, i.note, i.verified_at, CONCAT(u.first_name,' ',u.last_name) who FROM programme_impact i JOIN users u ON u.id=i.entered_by WHERE i.programme_id=? ORDER BY i.id", [(int) $p['id']]),
      'requests' => rows('SELECT id, title, amount, currency, status, requested_at FROM resource_requests WHERE programme_id=? ORDER BY id DESC', [(int) $p['id']]),
      'can' => ['edit' => ofw_prog_can($v, $p, 'edit') || ($v['hq'] && hq_can($v['u'], 'programmes') && !in_array($p['status'], ['completed', 'evaluated'], true)), 'run' => ofw_prog_can($v, $p, 'run'), 'decide' => $v['hq'] && hq_can($v['u'], 'programmes'), 'verify' => $v['hq'] && hq_can($v['u'], 'programmes')]];
  }
  return $o;
}
route('GET', '/programmes', function () {
  $v = ofw_viewer(); if (!$v['hq'] && !$v['seat']) fail(403, 'Programmes are for HQ and volunteer leaders.', 'forbidden');
  $w = '1=1'; $p = [];
  foreach (['status', 'kind', 'network'] as $k) if (($x = (string) ($_GET[$k] ?? '')) !== '') { $w .= " AND $k=?"; $p[] = $x; }
  if (($y = (int) ($_GET['year'] ?? 0)) > 0) { $w .= ' AND year=?'; $p[] = $y; }
  if (($c = strtoupper((string) ($_GET['country'] ?? ''))) !== '') { $w .= ' AND country_code=?'; $p[] = $c; }
  if (!$v['hq']) { $w .= ' AND country_code=?'; $p[] = $v['cc']; }
  $list = array_values(array_filter(rows("SELECT * FROM programmes WHERE $w ORDER BY FIELD(status,'submitted','returned','draft','approved','in_progress','completed','evaluated','rejected'), start_on IS NULL, start_on DESC, id DESC LIMIT 500", $p), fn($x) => ofw_prog_can($v, $x, 'view')));
  return ['items' => array_map(fn($x) => ofw_prog_shape($x, $v), $list), 'statuses' => OFW_PROG_STATUS, 'flagship' => OFW_FLAGSHIP,
    'can_create' => ($v['hq'] && hq_can($v['u'], 'programmes')) || in_array($v['level'], ['country', 'state_region'], true), 'me' => ['hq' => $v['hq'], 'level' => $v['level'], 'cc' => $v['cc'], 'state' => $v['state'], 'net' => $v['net']],
    'countries' => array_map(fn($c) => ['code' => $c['code'], 'name' => $c['name']], lm_countries())];
});
route('GET', '/programmes/countries', function () {
  $v = ofw_viewer(); if (!$v['hq'] && !$v['seat']) fail(403, 'Programmes are for HQ and volunteer leaders.', 'forbidden');
  $y = (int) ($_GET['year'] ?? gmdate('Y')); $all = ofw_country_plans($y);
  if (!$v['hq']) $all = array_values(array_filter($all, fn($c) => $c['code'] === $v['cc']));
  return ['year' => $y, 'items' => $all, 'rule' => 'Each region with WODDI leaders runs at least two HQ-approved programmes a year, and the country shows network engagement every month.'];
});
route('GET', '/programmes/(\d+)', function ($id) {
  $v = ofw_viewer(); $p = ofw_prog((int) $id); if (!ofw_prog_can($v, $p, 'view')) fail(403, 'This programme is not in your area.', 'forbidden');
  return ofw_prog_shape($p, $v, true) + ['indicators' => OFW_INDICATORS, 'fin_rules' => OFW_FIN_RULES,
    'meta' => ['flagship' => OFW_FLAGSHIP, 'countries' => array_map(fn($c) => ['code' => $c['code'], 'name' => $c['name']], lm_countries()), 'me' => ['hq' => $v['hq'], 'level' => $v['level'], 'cc' => $v['cc'], 'state' => $v['state'], 'net' => $v['net']]],
    'people_choices' => rows("SELECT u.id, CONCAT(u.first_name,' ',u.last_name) name FROM seats s JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active' AND u.country_code=? ORDER BY u.first_name LIMIT 300", [$p['country_code']])];
});
function ofw_prog_input(array $v, ?array $old = null): array {
  $name = str_in('name', 190); if (mb_strlen($name) < 3) fail(422, 'Give the programme a name.', 'name');
  $kind = ($v['hq'] && (body()['kind'] ?? '') === 'flagship') ? 'flagship' : 'country';
  $code = strtoupper(str_in('code', 24)); if ($kind === 'flagship' && !isset(OFW_FLAGSHIP[$code])) $code = '';
  $cc = $v['hq'] ? strtoupper(str_in('country_code', 4)) : $v['cc'];
  $state = $v['hq'] || $v['level'] === 'country' ? str_in('state_region', 120) : $v['state'];
  if ($kind === 'country' && $cc === '') fail(422, 'Choose the country.', 'country_code');
  $net = in_array(body()['network'] ?? '', ['WGMN', 'WNNN'], true) ? body()['network'] : ($v['hq'] ? '' : $v['net']);
  $start = ofw_date('start_on'); $end = ofw_date('end_on'); if ($start && $end && $end < $start) fail(422, 'The end date is before the start.', 'end_on');
  $year = ofw_int('year', 2024, 2100) ?? (int) substr($start ?: gmdate('Y-m-d'), 0, 4);
  $officer = ofw_int('officer_id', 1) ?? ($old ? ($old['officer_id'] ? (int) $old['officer_id'] : null) : $v['id']);
  return [$code, $name, $kind, $net, $cc, $state, $year, str_in('objectives', 4000), str_in('description', 4000), $start, $end, str_in('venue', 190), $officer, ofw_int('expected_participants', 0) ?? 0, str_in('expected_outcomes', 4000)];
}
route('POST', '/programmes', function () {
  $v = ofw_viewer();
  if (!(($v['hq'] && hq_can($v['u'], 'programmes')) || in_array($v['level'], ['country', 'state_region'], true))) fail(403, 'Programmes are proposed by country and state leaders, or by HQ.', 'forbidden');
  $f = ofw_prog_input($v);
  $id = ins('INSERT INTO programmes (code,name,kind,network,country_code,state_region,year,objectives,description,start_on,end_on,venue,officer_id,expected_participants,expected_outcomes,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    array_merge($f, ['draft', $v['id'], now()]));
  log_activity($v['id'], null, 'programme_drafted', $f[1], 'programme', $id);
  return ['ok' => true, 'id' => $id];
});
route('POST', '/programmes/(\d+)', function ($id) {
  $v = ofw_viewer(); $p = ofw_prog((int) $id);
  $hqEdit = $v['hq'] && hq_can($v['u'], 'programmes') && !in_array($p['status'], ['completed', 'evaluated'], true);
  if (!ofw_prog_can($v, $p, 'edit') && !$hqEdit) fail(403, 'This programme can no longer be changed here.', 'forbidden');
  $f = ofw_prog_input($v, $p);
  q('UPDATE programmes SET code=?,name=?,kind=?,network=?,country_code=?,state_region=?,year=?,objectives=?,description=?,start_on=?,end_on=?,venue=?,officer_id=?,expected_participants=?,expected_outcomes=?,updated_at=? WHERE id=?', array_merge($f, [now(), (int) $id]));
  return ['ok' => true];
});
route('POST', '/programmes/(\d+)/submit', function ($id) {
  $v = ofw_viewer(); $p = ofw_prog((int) $id);
  if (!ofw_prog_can($v, $p, 'edit') && !($v['hq'] && hq_can($v['u'], 'programmes'))) fail(403, 'Only the people running this programme submit it.', 'forbidden');
  if (!in_array($p['status'], ['draft', 'returned'], true)) fail(409, 'This programme was already submitted.', 'status');
  if (trim((string) $p['objectives']) === '' || !$p['start_on']) fail(422, 'Add the objectives and the start date before submitting.', 'incomplete');
  q("UPDATE programmes SET status='submitted', submitted_by=?, submitted_at=?, updated_at=? WHERE id=?", [$v['id'], now(), now(), (int) $id]);
  notify_hq('approval', 'Programme for approval: ' . $p['name'], country_name($p['country_code']) . ($p['state_region'] ? ', ' . $p['state_region'] : ''), '#/programmes/' . $id);
  log_activity($v['id'], null, 'programme_submitted', $p['name'], 'programme', (int) $id);
  return ['ok' => true];
});
route('POST', '/hq/programmes/(\d+)/decide', function ($id) {
  $u = ofw_need_hq('programmes'); $p = ofw_prog((int) $id);
  if ($p['status'] !== 'submitted') fail(409, 'Only a submitted programme can be decided.', 'status');
  $d = (string) (body()['decision'] ?? ''); if (!in_array($d, ['approve', 'return', 'reject'], true)) fail(422, 'Approve, return or reject.', 'decision');
  $note = str_in('note', 1000); if ($d !== 'approve' && mb_strlen($note) < 5) fail(422, 'Say what needs to change, or why it is not approved.', 'note');
  $st = ['approve' => 'approved', 'return' => 'returned', 'reject' => 'rejected'][$d];
  if (q('UPDATE programmes SET status=?, decided_by=?, decided_at=?, decision_note=?, updated_at=? WHERE id=? AND status=?', [$st, (int) $u['id'], now(), $note, now(), (int) $id, 'submitted'])->rowCount() !== 1) fail(409, 'Someone else decided it a moment ago.', 'race');
  $to = array_unique(array_filter([(int) $p['submitted_by'], (int) $p['officer_id'], (int) $p['created_by']]));
  if ($st === 'approved') {
    $dates = $p['start_on'] ? ' for ' . $p['start_on'] . ($p['end_on'] && $p['end_on'] !== $p['start_on'] ? ' to ' . $p['end_on'] : '') : '';
    foreach ($to as $uid) ofw_letter_draft('programme_approval', $uid, ['programme' => $p['name'], 'dates' => $dates, 'note' => $note !== '' ? $note . "\n\n" : ''], (int) $u['id'], 'programme', (int) $id);
    if ($p['start_on']) q('INSERT INTO calendar_events (title,programme,starts_on,ends_on,network,country_code,note,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
      [$p['name'], $p['code'] !== '' ? $p['code'] : 'Programme', $p['start_on'], $p['end_on'] ?: $p['start_on'], $p['network'] ?: 'WGMN', $p['country_code'], 'Approved by HQ. ' . ($p['venue'] ?: ''), (int) $u['id'], now()]);
  } else foreach ($to as $uid) notify($uid, 'account', ($st === 'returned' ? 'Programme returned for changes: ' : 'Programme not approved: ') . $p['name'], $note, '#/programmes/' . $id);
  log_activity((int) $u['id'], null, 'programme_' . $st, $p['name'] . ($note ? ': ' . $note : ''), 'programme', (int) $id);
  return ['ok' => true, 'status' => $st];
});
function ofw_prog_run(int $id): array { $v = ofw_viewer(); $p = ofw_prog($id); if (!ofw_prog_can($v, $p, 'run')) fail(403, 'Only the people running this programme can change it.', 'forbidden'); return [$v, $p]; }
route('POST', '/programmes/(\d+)/start', function ($id) {
  [$v, $p] = ofw_prog_run((int) $id); if ($p['status'] !== 'approved') fail(409, 'Only an approved programme can start.', 'status');
  q("UPDATE programmes SET status='in_progress', started_at=?, updated_at=? WHERE id=?", [now(), now(), (int) $id]); return ['ok' => true];
});
route('POST', '/programmes/(\d+)/items', function ($id) {
  [$v, $p] = ofw_prog_run((int) $id); if (in_array($p['status'], ['evaluated', 'rejected'], true)) fail(409, 'This programme is closed.', 'status');
  $t = str_in('title', 300); if (mb_strlen($t) < 2) fail(422, 'Describe the step.', 'title');
  $owner = ofw_int('owner_id', 1);
  $iid = ins('INSERT INTO programme_items (programme_id,title,owner_id,due_on,created_at) VALUES (?,?,?,?,?)', [(int) $id, $t, $owner, ofw_date('due_on'), now()]);
  if ($owner && $owner !== $v['id']) notify($owner, 'task', 'Programme step for you: ' . $t, $p['name'], '#/programmes/' . $id);
  return ['ok' => true, 'id' => $iid];
});
route('POST', '/programmes/(\d+)/items/(\d+)/done', function ($id, $iid) {
  [$v] = ofw_prog_run((int) $id); $done = !isset(body()['done']) || !empty(body()['done']);
  q('UPDATE programme_items SET done_at=?, done_by=? WHERE id=? AND programme_id=?', [$done ? now() : null, $done ? $v['id'] : null, (int) $iid, (int) $id]); return ['ok' => true];
});
route('POST', '/programmes/(\d+)/people', function ($id) {
  [$v, $p] = ofw_prog_run((int) $id);
  if (!in_array($p['status'], ['approved', 'in_progress', 'completed'], true)) fail(409, 'Participants are registered once the programme is approved.', 'status');
  $uid = ofw_int('user_id', 1); $name = str_in('name', 190);
  if ($uid) { $x = row("SELECT first_name, last_name, phone, email FROM users WHERE id=? AND status='active'", [$uid]); if (!$x) fail(404, 'That member was not found.', 'user'); $name = $x['first_name'] . ' ' . $x['last_name']; }
  if (mb_strlen($name) < 2) fail(422, 'Enter the participant\'s name.', 'name');
  if ($uid && val('SELECT 1 FROM programme_people WHERE programme_id=? AND user_id=?', [(int) $id, $uid])) fail(409, 'She is already registered.', 'dup');
  $pid = ins('INSERT INTO programme_people (programme_id,user_id,name,phone,email,category,registered_by,created_at) VALUES (?,?,?,?,?,?,?,?)', [(int) $id, $uid, $name, str_in('phone', 40), strtolower(str_in('email', 190)), str_in('category', 40) ?: 'participant', $v['id'], now()]);
  return ['ok' => true, 'id' => $pid];
});
route('POST', '/programmes/(\d+)/people/(\d+)/attended', function ($id, $pid) {
  ofw_prog_run((int) $id); q('UPDATE programme_people SET attended=? WHERE id=? AND programme_id=?', [empty(body()['attended']) ? 0 : 1, (int) $pid, (int) $id]); return ['ok' => true];
});
route('POST', '/programmes/(\d+)/budget', function ($id) {
  [$v, $p] = ofw_prog_run((int) $id); if (!in_array($p['status'], ['draft', 'returned', 'approved', 'in_progress'], true)) fail(409, 'The budget is closed.', 'status');
  if (!empty(body()['remove'])) { q('DELETE FROM programme_budget WHERE id=? AND programme_id=?', [(int) body()['remove'], (int) $id]); return ['ok' => true]; }
  $item = str_in('item', 300); $amt = (float) (body()['amount'] ?? 0); if (mb_strlen($item) < 2 || $amt <= 0) fail(422, 'Enter the item and an amount above zero.', 'item');
  ins('INSERT INTO programme_budget (programme_id,item,amount,currency,created_at) VALUES (?,?,?,?,?)', [(int) $id, $item, round($amt, 2), strtoupper(str_in('currency', 4)) ?: 'NGN', now()]); return ['ok' => true];
});
route('POST', '/programmes/(\d+)/impact', function ($id) {
  [$v, $p] = ofw_prog_run((int) $id); $ind = (string) (body()['indicator'] ?? ''); if (!isset(OFW_INDICATORS[$ind])) fail(422, 'Choose what was achieved.', 'indicator');
  if (!in_array($p['status'], ['in_progress', 'completed', 'evaluated'], true)) fail(409, 'Impact is recorded once the programme is running.', 'status');
  $n = ofw_int('value', 1); if (!$n) fail(422, 'Enter the number.', 'value');
  ins('INSERT INTO programme_impact (programme_id,indicator,value,note,entered_by,entered_at) VALUES (?,?,?,?,?,?)', [(int) $id, $ind, $n, str_in('note', 500), $v['id'], now()]); return ['ok' => true];
});
route('POST', '/hq/impact/(\d+)/verify', function ($iid) {
  $u = ofw_need_hq('programmes'); $ok = empty(body()['reject']);
  if ($ok) q('UPDATE programme_impact SET verified_by=?, verified_at=? WHERE id=?', [(int) $u['id'], now(), (int) $iid]); else q('DELETE FROM programme_impact WHERE id=? AND verified_at IS NULL', [(int) $iid]);
  log_activity((int) $u['id'], null, $ok ? 'impact_verified' : 'impact_rejected', (string) $iid); return ['ok' => true];
});
route('POST', '/programmes/(\d+)/complete', function ($id) {
  [$v, $p] = ofw_prog_run((int) $id); if (!in_array($p['status'], ['approved', 'in_progress'], true)) fail(409, 'Only a running programme can be completed.', 'status');
  $o = str_in('actual_outcomes', 4000); if (mb_strlen($o) < 10) fail(422, 'Describe what actually happened and what came of it.', 'actual_outcomes');
  q("UPDATE programmes SET status='completed', actual_outcomes=?, completed_at=?, updated_at=? WHERE id=?", [$o, now(), now(), (int) $id]);
  notify_hq('report', 'Programme completed: ' . $p['name'], 'Outcomes recorded. Evaluation and final report due.', '#/programmes/' . $id); return ['ok' => true];
});
route('POST', '/programmes/(\d+)/evaluate', function ($id) {
  [$v, $p] = ofw_prog_run((int) $id); if ($p['status'] !== 'completed') fail(409, 'Complete the programme before the evaluation.', 'status');
  $e = str_in('evaluation', 6000); $s = ofw_int('evaluation_score', 1, 5); if (mb_strlen($e) < 20 || !$s) fail(422, 'Write the evaluation and give it a score from 1 to 5.', 'evaluation');
  $file = ofw_int('report_file_id', 1); if ($file) { if (!val('SELECT 1 FROM doc_files WHERE id=?', [$file])) fail(422, 'That report file was not found.', 'file'); doc_link($file, 'programme', (int) $id, 'report', $v['id']); }
  q("UPDATE programmes SET status='evaluated', evaluation=?, evaluation_score=?, report_file_id=?, evaluated_at=?, updated_at=? WHERE id=?", [$e, $s, $file, now(), now(), (int) $id]);
  log_activity($v['id'], null, 'programme_evaluated', $p['name'], 'programme', (int) $id); return ['ok' => true];
});
route('GET', '/programmes/(\d+)/report', function ($id) {
  $v = ofw_viewer(); $p = ofw_prog((int) $id); if (!ofw_prog_can($v, $p, 'view')) fail(403, 'This programme is not in your area.', 'forbidden');
  if (!$p['report_file_id']) fail(404, 'No final report was attached.', 'none'); doc_send((int) $p['report_file_id'], !empty($_GET['dl']));
});

/* ================= 34. resource requests ================= */
route('GET', '/finance/requests', function () {
  $v = ofw_viewer(); if (!$v['hq'] && !$v['seat']) fail(403, 'Resource requests are for HQ and volunteer leaders.', 'forbidden');
  $hq = $v['hq'] && hq_can($v['u'], 'programmes');
  $list = rows("SELECT r.*, CONCAT(u.first_name,' ',u.last_name) requester, p.name programme FROM resource_requests r JOIN users u ON u.id=r.requested_by LEFT JOIN programmes p ON p.id=r.programme_id" . ($hq ? '' : ' WHERE r.requested_by=?') . " ORDER BY FIELD(r.status,'submitted','approved','disbursed','accounted','rejected'), r.id DESC LIMIT 500", $hq ? [] : [$v['id']]);
  return ['items' => $list, 'rules' => OFW_FIN_RULES, 'can_decide' => $hq,
    'programmes' => array_map(fn($p) => ['id' => (int) $p['id'], 'name' => $p['name']], array_values(array_filter(rows("SELECT * FROM programmes WHERE status IN ('draft','submitted','returned','approved','in_progress') ORDER BY id DESC LIMIT 300"), fn($p) => ofw_prog_can($v, $p, 'run'))))];
});
route('POST', '/finance/requests', function () {
  $v = ofw_viewer(); if (!$v['hq'] && !$v['seat']) fail(403, 'Resource requests are for HQ and volunteer leaders.', 'forbidden');
  if (empty(body()['policy_ack'])) fail(422, 'Agree to WODDI\'s financial rules before sending the request.', 'policy_ack');
  $t = str_in('title', 190); $amt = (float) (body()['amount'] ?? 0); if (mb_strlen($t) < 3 || $amt <= 0) fail(422, 'Say what is needed and the amount.', 'title');
  $pid = ofw_int('programme_id', 1); if ($pid) { $p = ofw_prog($pid); if (!ofw_prog_can($v, $p, 'run')) fail(403, 'That programme is not yours to request for.', 'forbidden'); }
  $id = ins('INSERT INTO resource_requests (programme_id,title,purpose,amount,currency,network,country_code,requested_by,requested_at,policy_ack,status) VALUES (?,?,?,?,?,?,?,?,?,1,?)',
    [$pid, $t, str_in('purpose', 4000), round($amt, 2), strtoupper(str_in('currency', 4)) ?: 'NGN', $v['net'], $v['cc'], $v['id'], now(), 'submitted']);
  notify_hq('approval', 'Resource request: ' . $t, (strtoupper(str_in('currency', 4)) ?: 'NGN') . ' ' . number_format($amt, 2), '#/finance');
  log_activity($v['id'], null, 'resource_requested', $t . ' ' . $amt, 'resource_request', $id);
  return ['ok' => true, 'id' => $id];
});
route('POST', '/hq/finance/requests/(\d+)/decide', function ($id) {
  $u = ofw_need_hq('programmes'); $r = row('SELECT * FROM resource_requests WHERE id=?', [(int) $id]); if (!$r) fail(404, 'Not found.', 'not_found');
  $d = (string) (body()['decision'] ?? ''); $note = str_in('note', 1000);
  $to = ['approve' => ['submitted', 'approved'], 'reject' => ['submitted', 'rejected'], 'disbursed' => ['approved', 'disbursed']][$d] ?? null; if (!$to) fail(422, 'Approve, reject or record the release.', 'decision');
  if ((int) $r['requested_by'] === (int) $u['id'] && $d === 'approve') fail(403, 'Someone else must approve a request you made.', 'self');
  if ($d === 'reject' && mb_strlen($note) < 5) fail(422, 'Say why it is not approved.', 'note');
  if (q('UPDATE resource_requests SET status=?, ' . ($d === 'disbursed' ? 'disbursed_at=?' : 'decided_by=' . (int) $u['id'] . ', decided_at=?') . ', decision_note=IF(?<>\'\', ?, decision_note) WHERE id=? AND status=?', [$to[1], now(), $note, $note, (int) $id, $to[0]])->rowCount() !== 1) fail(409, 'This request is no longer at that step.', 'status');
  notify((int) $r['requested_by'], 'account', ['approve' => 'Resource request approved: ', 'reject' => 'Resource request not approved: ', 'disbursed' => 'Funds released for: '][$d] . $r['title'], $d === 'disbursed' ? 'Account for it in WDOS with receipts or evidence once spent.' : $note, '#/finance');
  log_activity((int) $u['id'], (int) $r['requested_by'], 'resource_' . $to[1], $r['title'] . ($note ? ': ' . $note : ''), 'resource_request', (int) $id);
  return ['ok' => true];
});
route('POST', '/finance/requests/(\d+)/account', function ($id) {
  $v = ofw_viewer(); $r = row('SELECT * FROM resource_requests WHERE id=?', [(int) $id]); if (!$r) fail(404, 'Not found.', 'not_found');
  if ((int) $r['requested_by'] !== $v['id'] && !($v['hq'] && hq_can($v['u'], 'programmes'))) fail(403, 'Only the person who asked accounts for it.', 'forbidden');
  if ($r['status'] !== 'disbursed') fail(409, 'Account for a request once the funds are released.', 'status');
  $n = str_in('note', 4000); $f = ofw_int('file_id', 1); if (mb_strlen($n) < 10 || !$f) fail(422, 'Explain how it was spent and attach the receipts or evidence.', 'note');
  if (!val('SELECT 1 FROM doc_files WHERE id=?', [$f])) fail(422, 'That file was not found.', 'file'); doc_link($f, 'resource_request', (int) $id, 'evidence', $v['id']);
  q("UPDATE resource_requests SET status='accounted', accounted_at=?, accounted_note=?, evidence_file_id=? WHERE id=?", [now(), $n, $f, (int) $id]);
  notify_hq('report', 'Accounted for: ' . $r['title'], 'Evidence attached.', '#/finance'); return ['ok' => true];
});
route('GET', '/finance/requests/(\d+)/evidence', function ($id) {
  $v = ofw_viewer(); $r = row('SELECT * FROM resource_requests WHERE id=?', [(int) $id]); if (!$r || !$r['evidence_file_id']) fail(404, 'No evidence attached.', 'none');
  if ((int) $r['requested_by'] !== $v['id'] && !($v['hq'] && hq_can($v['u'], 'programmes'))) fail(403, 'Not yours.', 'forbidden');
  doc_send((int) $r['evidence_file_id'], !empty($_GET['dl']));
});

/* ================= 37. impact ================= */
route('GET', '/hq/impact', function () {
  ofw_need_hq('programmes'); $y = (int) ($_GET['year'] ?? gmdate('Y'));
  $wait = rows("SELECT i.id, i.indicator, i.value, i.note, i.entered_at, p.id pid, p.name programme, p.country_code, CONCAT(u.first_name,' ',u.last_name) who FROM programme_impact i JOIN programmes p ON p.id=i.programme_id JOIN users u ON u.id=i.entered_by WHERE i.verified_at IS NULL ORDER BY i.id LIMIT 200");
  return ofw_impact($y) + ['waiting' => $wait, 'indicators' => OFW_INDICATORS];
});

/* ================= 32. stakeholders ================= */
function ofw_sh_can(array $v, array $s, bool $write): bool {
  if ($v['hq']) return !$write || hq_can($v['u'], 'programmes') || (int) $s['owner_id'] === $v['id'];
  if ((int) $s['owner_id'] === $v['id']) return true;
  return !$write && $v['seat'] && $v['level'] === 'country' && $s['country_code'] === $v['cc'];
}
function ofw_sh_viewer(): array { $v = ofw_viewer(); if (!$v['hq'] && !$v['seat'] && !$v['envoy']) fail(403, 'The stakeholder register is for HQ, leaders and WODDI Envoys.', 'forbidden'); return $v; }
route('GET', '/stakeholders', function () {
  $v = ofw_sh_viewer(); $w = 's.archived_at IS NULL'; $p = [];
  if (!$v['hq']) { $w .= ' AND (s.owner_id=?' . ($v['level'] === 'country' ? ' OR s.country_code=?' : '') . ')'; $p[] = $v['id']; if ($v['level'] === 'country') $p[] = $v['cc']; }
  if (($st = (string) ($_GET['status'] ?? '')) !== '') { $w .= ' AND s.status=?'; $p[] = $st; }
  if (($qq = trim((string) ($_GET['q'] ?? ''))) !== '') { $w .= ' AND (s.name LIKE ? OR s.contact_name LIKE ?)'; $p[] = '%' . $qq . '%'; $p[] = '%' . $qq . '%'; }
  $items = rows("SELECT s.*, CONCAT(u.first_name,' ',u.last_name) owner, (SELECT COUNT(*) FROM stakeholder_events e WHERE e.stakeholder_id=s.id) events FROM stakeholders s JOIN users u ON u.id=s.owner_id WHERE $w ORDER BY s.next_follow_up IS NULL, s.next_follow_up, s.name LIMIT 500", $p);
  $contrib = $v['hq'] ? rows("SELECT u.id, CONCAT(u.first_name,' ',u.last_name) name, u.role, COUNT(*) n, SUM(e.kind='introduction') intros FROM stakeholder_events e JOIN users u ON u.id=e.by_id GROUP BY u.id ORDER BY n DESC LIMIT 30") : [];
  return ['items' => $items, 'kinds' => OFW_SH_KINDS, 'statuses' => OFW_SH_STATUS, 'events' => OFW_SH_EVENTS, 'contributions' => $contrib,
    'mine' => ['events' => (int) val('SELECT COUNT(*) FROM stakeholder_events WHERE by_id=?', [$v['id']]), 'introductions' => (int) val("SELECT COUNT(*) FROM stakeholder_events WHERE by_id=? AND kind='introduction'", [$v['id']]), 'stakeholders' => (int) val('SELECT COUNT(*) FROM stakeholders WHERE owner_id=? AND archived_at IS NULL', [$v['id']])],
    'activity' => rows("SELECT e.id, e.kind, e.happened_on, e.summary FROM stakeholder_events e WHERE e.by_id=? AND e.stakeholder_id IS NULL ORDER BY e.happened_on DESC LIMIT 30", [$v['id']])];
});
function ofw_sh_input(): array {
  $n = str_in('name', 190); if (mb_strlen($n) < 2) fail(422, 'Enter the institution or person\'s name.', 'name');
  $k = (string) (body()['kind'] ?? 'institution'); $st = (string) (body()['status'] ?? 'identified');
  $email = strtolower(str_in('email', 190)); if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'That email is not valid.', 'email');
  return [$n, isset(OFW_SH_KINDS[$k]) ? $k : 'other', strtoupper(str_in('country_code', 4)), str_in('state_region', 120), str_in('contact_name', 190), str_in('contact_title', 190), $email, str_in('phone', 40),
    in_array(body()['network'] ?? '', ['WGMN', 'WNNN'], true) ? body()['network'] : '', isset(OFW_SH_STATUS[$st]) ? $st : 'identified', ofw_date('next_follow_up'), str_in('notes', 4000)];
}
route('POST', '/stakeholders', function () {
  $v = ofw_sh_viewer(); $f = ofw_sh_input(); if ($f[2] === '') $f[2] = $v['cc'];
  $id = ins('INSERT INTO stakeholders (name,kind,country_code,state_region,contact_name,contact_title,email,phone,network,status,next_follow_up,notes,owner_id,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge($f, [$v['id'], now()]));
  log_activity($v['id'], null, 'stakeholder_added', $f[0], 'stakeholder', $id); return ['ok' => true, 'id' => $id];
});
route('GET', '/stakeholders/(\d+)', function ($id) {
  $v = ofw_sh_viewer(); $s = row("SELECT s.*, CONCAT(u.first_name,' ',u.last_name) owner FROM stakeholders s JOIN users u ON u.id=s.owner_id WHERE s.id=?", [(int) $id]); if (!$s) fail(404, 'Not found.', 'not_found');
  if (!ofw_sh_can($v, $s, false)) fail(403, 'This stakeholder is not in your register.', 'forbidden');
  return ['item' => $s, 'can_edit' => ofw_sh_can($v, $s, true), 'events' => rows("SELECT e.*, CONCAT(u.first_name,' ',u.last_name) who FROM stakeholder_events e JOIN users u ON u.id=e.by_id WHERE e.stakeholder_id=? ORDER BY e.happened_on DESC, e.id DESC", [(int) $id])];
});
route('POST', '/stakeholders/(\d+)', function ($id) {
  $v = ofw_sh_viewer(); $s = row('SELECT * FROM stakeholders WHERE id=?', [(int) $id]); if (!$s || !ofw_sh_can($v, $s, true)) fail(403, 'Only whoever manages this stakeholder, or HQ, changes it.', 'forbidden');
  if (!empty(body()['archive'])) { q('UPDATE stakeholders SET archived_at=? WHERE id=?', [now(), (int) $id]); return ['ok' => true]; }
  $f = ofw_sh_input();
  q('UPDATE stakeholders SET name=?,kind=?,country_code=?,state_region=?,contact_name=?,contact_title=?,email=?,phone=?,network=?,status=?,next_follow_up=?,notes=?,updated_at=? WHERE id=?', array_merge($f, [now(), (int) $id]));
  return ['ok' => true];
});
/** A meeting, introduction, proposal, commitment or outcome with a stakeholder; without one, an envoy's or leader's activity report. */
route('POST', '/stakeholders/events', function () {
  $v = ofw_sh_viewer(); $sid = ofw_int('stakeholder_id', 1); $k = (string) (body()['kind'] ?? 'note');
  if ($sid) { $s = row('SELECT * FROM stakeholders WHERE id=?', [$sid]); if (!$s || !ofw_sh_can($v, $s, true)) fail(403, 'Not your stakeholder.', 'forbidden'); }
  elseif ($k !== 'activity') fail(422, 'Choose the stakeholder.', 'stakeholder_id');
  $sum = str_in('summary', 4000); if (mb_strlen($sum) < 5) fail(422, 'Describe what happened.', 'summary');
  $id = ins('INSERT INTO stakeholder_events (stakeholder_id,kind,happened_on,summary,by_id,created_at) VALUES (?,?,?,?,?,?)', [$sid, isset(OFW_SH_EVENTS[$k]) ? $k : 'note', ofw_date('happened_on') ?? ofw_today(), $sum, $v['id'], now()]);
  if ($sid) { $next = ofw_date('next_follow_up'); $st = (string) (body()['status'] ?? '');
    q('UPDATE stakeholders SET updated_at=?' . ($next ? ', next_follow_up=' . db()->quote($next) : '') . (isset(OFW_SH_STATUS[$st]) ? ', status=' . db()->quote($st) : '') . ' WHERE id=?', [now(), $sid]); }
  return ['ok' => true, 'id' => $id];
});
/** The envoy works alongside the State Coordinators of her state in both networks (she advises; she is not above them). */
route('GET', '/envoy/coordinators', function () {
  $u = require_user(); if ($u['role'] !== 'envoy' && !is_hq($u)) fail(403, 'For WODDI Envoys.', 'forbidden');
  $e = row('SELECT country_code, state_region FROM envoys WHERE user_id=?', [(int) $u['id']]); $cc = (string) ($e['country_code'] ?? $u['country_code']); $st = (string) ($e['state_region'] ?? $u['state_region']);
  $list = ofw_serving_seats("s.position_code IN ('state_coordinator','assistant_state_coordinator','country_rep','deputy_country_rep') AND ou.country_code=? AND (p.level='country' OR LOWER(u.state_region)=LOWER(?) OR LOWER(ou.name)=LOWER(?))", [$cc, $st, $st]);
  return ['state' => $st, 'country' => country_name($cc), 'items' => array_map(fn($s) => ['id' => (int) $s['user_id'], 'name' => $s['first_name'] . ' ' . $s['last_name'], 'title' => ofw_seat_title($s), 'network' => $s['network'], 'last_seen_at' => $s['last_seen_at']], $list)];
});

/* ================= 27. readiness, the leader's appointment, policies ================= */
route('GET', '/hq/readiness', function () {
  ofw_need_hq('strategy'); $pol = ofw_leader_policies(); $w = '1=1'; $p = [];
  if (($n = (string) ($_GET['network'] ?? '')) !== '') { $w .= ' AND s.network=?'; $p[] = $n; }
  if (($c = strtoupper((string) ($_GET['country'] ?? ''))) !== '') { $w .= ' AND ou.country_code=?'; $p[] = $c; }
  $list = []; $count = array_fill_keys(array_keys(OFW_STAGES), 0);
  foreach (ofw_serving_seats($w, $p) as $s) { $r = ofw_readiness($s, $pol); $count[$r['stage']]++;
    $list[] = ['seat_id' => (int) $s['seat_id'], 'user_id' => (int) $s['user_id'], 'name' => $s['first_name'] . ' ' . $s['last_name'], 'title' => ofw_seat_title($s), 'network' => $s['network'], 'country' => $s['unit_cc'], 'last_seen_at' => $s['last_seen_at'], 'kit_sent' => (bool) $s['kit_sent_at']] + $r; }
  $count['identified'] = (int) val("SELECT COUNT(*) FROM referrals r WHERE r.position_code<>'' AND NOT EXISTS (SELECT 1 FROM activations a WHERE a.user_id=r.user_id) AND NOT EXISTS (SELECT 1 FROM seats s WHERE s.user_id=r.user_id)");
  $count['referred'] = (int) val("SELECT COUNT(*) FROM activations a WHERE a.status IN ('invited','not_started') AND NOT EXISTS (SELECT 1 FROM seats s WHERE s.user_id=a.user_id AND s.ends_at IS NULL)");
  $count['screening'] = (int) val("SELECT COUNT(*) FROM activations a WHERE a.status IN ('in_progress','submitted','returned','extended') AND NOT EXISTS (SELECT 1 FROM seats s WHERE s.user_id=a.user_id AND s.ends_at IS NULL)");
  usort($list, fn($a, $b) => $a['score'] <=> $b['score']);
  return ['stages' => OFW_STAGES, 'counts' => $count, 'items' => $list, 'no_kit' => count(array_filter($list, fn($x) => !$x['kit_sent'])), 'policies' => count($pol),
    'average' => $list ? (int) round(array_sum(array_column($list, 'score')) / count($list)) : 0];
});
route('POST', '/hq/readiness/kits', function () {
  $u = ofw_need_hq('strategy'); $ids = array_map('intval', (array) (body()['seat_ids'] ?? []));
  if (!$ids && empty(body()['all'])) fail(422, 'Choose the leaders, or send to everyone without a kit.', 'seat_ids');
  $w = 's.kit_sent_at IS NULL'; $p = []; if ($ids) { $w .= ' AND s.id IN (' . implode(',', $ids) . ')'; }
  $n = 0; foreach (ofw_serving_seats($w, $p) as $s) { ofw_send_kit($s, (int) $u['id']); $n++; }
  return ['ok' => true, 'sent' => $n];
});
/** The leader's own page: her appointment and kit, acceptance, orientation, policies, her readiness and her corrective actions. */
route('GET', '/my-role', function () {
  $v = ofw_viewer(); $u = $v['u'];
  $seatRow = row("SELECT s.id seat_id, s.user_id, s.position_code, s.network, s.org_unit_id, s.area_label, s.starts_at, s.accepted_at, s.kit_sent_at, s.chapter_id, p.title_wgmn, p.title_wnnn, p.level, p.rank_no, u.first_name, u.last_name, u.email, u.phone, u.country_code, u.state_region, u.last_seen_at, ou.name unit_name, ou.country_code unit_cc
    FROM seats s JOIN users u ON u.id=s.user_id JOIN positions p ON p.code=s.position_code JOIN org_units ou ON ou.id=s.org_unit_id WHERE s.user_id=? AND s.ends_at IS NULL ORDER BY p.rank_no LIMIT 1", [$v['id']]);
  $pol = rows("SELECT p.id, p.code, p.title, p.body, p.version, (SELECT MAX(a.acked_at) FROM policy_acks a WHERE a.policy_id=p.id AND a.user_id=? AND a.version=p.version) acked_at FROM policies p WHERE p.active=1 AND (p.audience='all' OR (p.audience='leaders' AND ?))", [$v['id'], $seatRow ? 1 : 0]);
  $actions = rows("SELECT id, subject, detail, due_on, status, created_at FROM corrective_actions WHERE owner_id=? AND status='open' ORDER BY due_on IS NULL, due_on", [$v['id']]);
  if (!$seatRow) return ['seat' => null, 'policies' => $pol, 'actions' => $actions];
  $jd = row('SELECT title, body FROM policies WHERE code=? AND active=1', ['jd:' . $seatRow['position_code']]);
  $letter = row("SELECT id, status, sent_at, responded_at FROM letters WHERE ref_kind='seat' AND ref_id=? AND recipient_id=? ORDER BY id DESC LIMIT 1", [(int) $seatRow['seat_id'], $v['id']]);
  return ['seat' => ['id' => (int) $seatRow['seat_id'], 'title' => ofw_seat_title($seatRow), 'network' => $seatRow['network'], 'since' => $seatRow['starts_at'], 'accepted_at' => $seatRow['accepted_at'], 'kit_sent_at' => $seatRow['kit_sent_at']],
    'job_description' => $jd, 'letter' => $letter, 'readiness' => ofw_readiness($seatRow), 'policies' => $pol, 'actions' => $actions,
    'kit' => [['Your referral link', '#/referrals'], ['Your reporting calendar and templates', '#/reporting'], ['Orientation', '#/onboarding'], ['Development courses', '#/courses'], ['Your team', '#/team'], ['Leadership guide', '#/guide']]];
});
route('POST', '/my-role/accept', function () {
  $v = ofw_viewer(); if (empty(body()['commit'])) fail(422, 'Tick that you accept the appointment and its responsibilities.', 'commit');
  $s = current_seat($v['id']); if (!$s) fail(404, 'You hold no leadership seat.', 'no_seat');
  if ($s['accepted_at']) return ['ok' => true, 'already' => true];
  q("UPDATE seats SET acceptance='accepted', accepted_at=? WHERE id=? AND accepted_at IS NULL", [now(), (int) $s['id']]);
  q("UPDATE letters SET status='accepted', responded_at=?, read_at=COALESCE(read_at,?) WHERE ref_kind='seat' AND ref_id=? AND recipient_id=? AND status IN ('sent','approved','pending')", [now(), now(), (int) $s['id'], $v['id']]);
  log_activity($v['id'], $v['id'], 'appointment_accepted', seat_title($s));
  notify_hq('account', 'Appointment accepted', work_name($v['u']) . ', ' . seat_title($s), '#/readiness');
  return ['ok' => true];
});
route('POST', '/policies/(\d+)/ack', function ($id) {
  $v = ofw_viewer(); $p = row('SELECT * FROM policies WHERE id=? AND active=1', [(int) $id]); if (!$p) fail(404, 'That policy was not found.', 'not_found');
  q('INSERT IGNORE INTO policy_acks (policy_id,user_id,version,acked_at) VALUES (?,?,?,?)', [(int) $id, $v['id'], (int) $p['version'], now()]);
  log_activity($v['id'], $v['id'], 'policy_acknowledged', $p['title'] . ' v' . $p['version']); return ['ok' => true];
});
route('POST', '/my-role/orientation', function () {
  $v = ofw_viewer(); if (!current_seat($v['id'])) fail(404, 'You hold no leadership seat.', 'no_seat');
  if (!ofw_orientation_done($v['id'])) fail(409, 'Finish the orientation steps under Onboarding first.', 'not_done');
  return ['ok' => true];
});

/* ================= 36. quality and compliance, policies, corrective actions, delivery, translations ================= */
route('GET', '/hq/quality', function () {
  ofw_need_hq('strategy');
  return ofw_quality() + ['actions' => rows("SELECT a.*, CONCAT(u.first_name,' ',u.last_name) owner FROM corrective_actions a JOIN users u ON u.id=a.owner_id ORDER BY a.status='open' DESC, a.due_on IS NULL, a.due_on, a.id DESC LIMIT 200"),
    'retention' => ['countries' => ofw_retention('country'), 'levels' => ofw_retention_by_level(), 'quiet' => (int) val('SELECT COUNT(*) FROM users u WHERE ' . ofw_quiet_sql(), ofw_quiet_params()),
      'nudged_30d' => (int) val('SELECT COUNT(*) FROM engagement_nudges WHERE sent_at>=?', [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]), 'reengage_on' => setting('ofw_reengage_on', '') === '1', 'recognise_on' => setting('ofw_recognise_on', '') === '1'],
    'alerts' => ofw_alert_status()];
});
route('POST', '/hq/quality/settings', function () {
  $u = ofw_need_hq('strategy');
  foreach (['reengage_on', 'recognise_on'] as $k) if (isset(body()[$k])) { set_setting('ofw_' . $k, empty(body()[$k]) ? '' : '1'); log_activity((int) $u['id'], null, 'setting_' . $k, empty(body()[$k]) ? 'off' : 'on'); }
  if (!empty(body()['reengage_now'])) return ['ok' => true, 'sent' => ofw_reengage()];
  return ['ok' => true];
});
route('POST', '/hq/quality/actions', function () {
  $u = ofw_need_hq('strategy'); $s = str_in('subject', 250); $o = ofw_int('owner_id', 1);
  if (mb_strlen($s) < 4 || !$o || !val("SELECT 1 FROM users WHERE id=? AND status='active'", [$o])) fail(422, 'Describe the action and choose who is responsible.', 'subject');
  $id = ins('INSERT INTO corrective_actions (subject,detail,ref_kind,ref_id,owner_id,due_on,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)', [$s, str_in('detail', 4000), str_in('ref_kind', 24), ofw_int('ref_id', 1), $o, ofw_date('due_on'), (int) $u['id'], now()]);
  notify($o, 'task', 'Corrective action for you: ' . $s, 'From WODDI Quality Assurance. Open My appointment to see it.', '#/my-role');
  return ['ok' => true, 'id' => $id];
});
route('POST', '/quality/actions/(\d+)/close', function ($id) {
  $v = ofw_viewer(); $a = row('SELECT * FROM corrective_actions WHERE id=?', [(int) $id]); if (!$a) fail(404, 'Not found.', 'not_found');
  if ((int) $a['owner_id'] !== $v['id'] && !($v['hq'] && hq_can($v['u'], 'strategy'))) fail(403, 'Not yours.', 'forbidden');
  $n = str_in('note', 1000); if (mb_strlen($n) < 5) fail(422, 'Say what was done.', 'note');
  q("UPDATE corrective_actions SET status=?, closed_at=?, closed_note=? WHERE id=? AND status='open'", [$v['hq'] ? 'closed' : 'done', now(), $n, (int) $id]);
  if (!$v['hq'] && $a['created_by']) notify((int) $a['created_by'], 'report', 'Corrective action done: ' . $a['subject'], $n, '#/quality'); return ['ok' => true];
});
route('GET', '/hq/policies', function () {
  ofw_need_hq('strategy'); $leaders = (int) val("SELECT COUNT(DISTINCT s.user_id) FROM seats s JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0");
  $roles = rows("SELECT DISTINCT p.code, p.title_wgmn, p.title_wnnn FROM seats s JOIN positions p ON p.code=s.position_code WHERE s.ends_at IS NULL ORDER BY p.rank_no");
  return ['items' => array_map(fn($p) => $p + ['acked' => (int) val('SELECT COUNT(*) FROM policy_acks WHERE policy_id=? AND version=?', [(int) $p['id'], (int) $p['version']])], rows("SELECT * FROM policies WHERE code NOT LIKE 'jd:%' ORDER BY active DESC, id")),
    'leaders' => $leaders, 'roles' => array_map(fn($r) => $r + ['jd' => row("SELECT id, title, body FROM policies WHERE code=?", ['jd:' . $r['code']])], $roles)];
});
route('POST', '/hq/policies', function () {
  $u = ofw_need_hq('strategy'); $code = preg_replace('/[^a-z0-9:_-]/', '', strtolower(str_in('code', 40))); $title = str_in('title', 190); $body = str_in('body', 20000);
  if ($code === '' || mb_strlen($title) < 3 || mb_strlen($body) < 20) fail(422, 'Give it a short code, a title and the full text.', 'body');
  $aud = str_starts_with($code, 'jd:') ? 'position' : (in_array(body()['audience'] ?? '', ['leaders', 'all'], true) ? body()['audience'] : 'leaders');
  $old = row('SELECT * FROM policies WHERE code=?', [$code]);
  if ($old) { $changed = $old['body'] !== $body || $old['title'] !== $title; q('UPDATE policies SET title=?, body=?, audience=?, active=?, version=version+? WHERE id=?', [$title, $body, $aud, empty(body()['inactive']) ? 1 : 0, $changed ? 1 : 0, (int) $old['id']]); $id = (int) $old['id']; }
  else $id = ins('INSERT INTO policies (code,title,body,version,audience,active,created_by,created_at) VALUES (?,?,?,1,?,1,?,?)', [$code, $title, $body, $aud, (int) $u['id'], now()]);
  log_activity((int) $u['id'], null, 'policy_saved', $code . ' ' . $title); return ['ok' => true, 'id' => $id];
});
route('GET', '/hq/delivery-watch', function () {
  ofw_need_hq('strategy');
  return ['alerts' => ofw_alert_status(), 'failed' => rows("SELECT id, to_email, subject, attempts, last_error, created_at, resolved_at, resolved_how FROM mail_outbox WHERE status='failed' ORDER BY id DESC LIMIT 100"),
    'counts' => ['failed_7d' => (int) val("SELECT COUNT(*) FROM mail_outbox WHERE status='failed' AND created_at>=?", [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]), 'unresolved' => (int) val("SELECT COUNT(*) FROM mail_outbox WHERE status='failed' AND resolved_at IS NULL")]];
});
route('POST', '/hq/delivery-watch/run', function () {
  ofw_need_hq('strategy'); $d = []; ofw_delivery_watch($d); if (function_exists('run_inspiration_automations')) run_inspiration_automations($d); return ['ok' => true, 'done' => $d];
});
route('GET', '/hq/translations/review', function () {
  ofw_need_hq('strategy');
  return ['items' => rows("SELECT t.announcement_id, t.lang, t.title, t.body, a.title en_title, a.body en_body, a.created_at FROM announcement_texts t JOIN announcements a ON a.id=t.announcement_id WHERE t.lang<>'en' AND t.reviewed_at IS NULL ORDER BY a.id DESC, t.lang LIMIT 60")];
});
route('POST', '/hq/translations/review', function () {
  $u = ofw_need_hq('strategy'); $id = ofw_int('announcement_id', 1); $lang = str_in('lang', 5); $t = str_in('title', 190); $b = str_in('body', 8000);
  if (!$id || $lang === '' || $t === '' || $b === '') fail(422, 'The title and text are needed.', 'body');
  q('UPDATE announcement_texts SET title=?, body=?, reviewed_by=?, reviewed_at=? WHERE announcement_id=? AND lang=?', [$t, $b, (int) $u['id'], now(), $id, $lang]);
  log_activity((int) $u['id'], null, 'translation_reviewed', "announcement $id $lang"); return ['ok' => true];
});

/* ================= 30. chapter health ================= */
route('GET', '/chapter-health', function () {
  $v = ofw_viewer(); $w = '1=1'; $p = [];
  if (!$v['hq']) { if (!$v['seat']) fail(403, 'Chapter health is for HQ and leaders.', 'forbidden'); [$cw, $cp] = chapter_scope_sql($v['seat']); $w = $cw; $p = $cp; }
  elseif (!hq_can($v['u'], 'chapters') && !hq_can($v['u'], 'strategy')) fail(403, 'Your HQ login does not include this area.', 'feature');
  if (($c = strtoupper((string) ($_GET['country'] ?? ''))) !== '') { $w .= ' AND c.country_code=?'; $p[] = $c; }
  $all = ofw_chapter_health($w, $p); $count = array_fill_keys(array_keys(OFW_CH_CATS), 0); foreach ($all as $c) $count[$c['category']]++;
  return ['items' => $all, 'categories' => OFW_CH_CATS, 'counts' => $count, 'average' => $all ? (int) round(array_sum(array_column($all, 'score')) / count($all)) : null];
});

/* ================= 35. letters ================= */
route('GET', '/hq/letters', function () {
  $u = ofw_need_hq('strategy');
  return ['items' => rows("SELECT l.id, l.kind, l.subject, l.status, l.created_at, l.sent_at, l.read_at, l.responded_at, l.response_note, l.created_by, CONCAT(r.first_name,' ',r.last_name) recipient, CONCAT(c.first_name,' ',c.last_name) author
      FROM letters l JOIN users r ON r.id=l.recipient_id LEFT JOIN users c ON c.id=l.created_by ORDER BY l.status='pending' DESC, l.id DESC LIMIT 300"), 'kinds' => array_map(fn($k) => ['key' => $k, 'approval' => OFW_LETTERS[$k][2], 'reply' => OFW_LETTERS[$k][3]], array_keys(OFW_LETTERS)), 'me' => (int) $u['id'], 'super' => $u['role'] === 'super_admin'];
});
route('POST', '/hq/letters', function () {
  $u = ofw_need_hq('strategy'); $kind = (string) (body()['kind'] ?? 'general'); if (!isset(OFW_LETTERS[$kind])) fail(422, 'Choose the kind of letter.', 'kind');
  $ids = array_values(array_unique(array_map('intval', (array) (body()['recipient_ids'] ?? [])))); if (!$ids) fail(422, 'Choose who receives it.', 'recipient_ids');
  if (count($ids) > 500) fail(422, 'At most 500 recipients at a time.', 'recipient_ids');
  $subject = str_in('subject', 200); $text = str_in('text', 8000); if ($kind !== 'appointment' && (mb_strlen($subject) < 3 || mb_strlen($text) < 10)) fail(422, 'Write the subject and the text.', 'text');
  $n = 0;
  foreach ($ids as $rid) { $r = row("SELECT id FROM users WHERE id=? AND status='active'", [$rid]); if (!$r) continue;
    $vars = ['subject' => $subject, 'text' => $text];
    if ($kind === 'appointment') { $s = current_seat($rid); if (!$s) continue; $vars += ['title' => seat_title($s), 'network' => $s['network']]; }
    ofw_letter_draft($kind, $rid, $vars, (int) $u['id'], $kind === 'appointment' ? 'seat' : '', $kind === 'appointment' ? (int) current_seat($rid)['id'] : null); $n++; }
  log_activity((int) $u['id'], null, 'letters_created', "$kind to $n"); return ['ok' => true, 'created' => $n, 'needs_approval' => OFW_LETTERS[$kind][2]];
});
/** A second HQ person approves (the author cannot approve her own letter, except the owner). Approval sends it. */
route('POST', '/hq/letters/approve', function () {
  $u = ofw_need_hq('strategy'); $ids = array_map('intval', (array) (body()['ids'] ?? [])); $rej = !empty(body()['reject']); $n = 0; $self = 0;
  foreach ($ids as $id) { $l = row("SELECT * FROM letters WHERE id=? AND status='pending'", [$id]); if (!$l) continue;
    if ((int) $l['created_by'] === (int) $u['id'] && !is_owner($u)) { $self++; continue; }
    if ($rej) { q("UPDATE letters SET status='cancelled' WHERE id=? AND status='pending'", [$id]); $n++; continue; }
    if (q("UPDATE letters SET status='approved', approved_by=?, approved_at=? WHERE id=? AND status='pending'", [(int) $u['id'], now(), $id])->rowCount() === 1) { ofw_letter_send($id); $n++; } }
  if ($n) log_activity((int) $u['id'], null, $rej ? 'letters_cancelled' : 'letters_approved', (string) $n);
  return ['ok' => true, 'done' => $n, 'skipped_own' => $self];
});
route('GET', '/hq/letters/people', function () {
  ofw_need_hq('strategy'); $seen = []; $out = [];
  foreach (ofw_serving_seats() as $s) { if (isset($seen[$s['user_id']])) continue; $seen[$s['user_id']] = 1; $out[] = ['id' => (int) $s['user_id'], 'name' => $s['first_name'] . ' ' . $s['last_name'], 'seat' => ofw_seat_title($s)]; }
  return ['items' => $out];
});
route('GET', '/hq/letters/preview', function () {
  ofw_need_hq('strategy'); $k = (string) ($_GET['kind'] ?? 'general'); [$s, $b] = OFW_LETTERS[$k] ?? OFW_LETTERS['general'];
  return ['subject' => $s, 'body' => $b];
});
route('GET', '/letters', function () {
  $v = ofw_viewer();
  return ['items' => rows("SELECT id, kind, subject, status, sent_at, read_at, responded_at, needs_reply FROM letters WHERE recipient_id=? AND status IN ('sent','acknowledged','accepted','declined') ORDER BY id DESC LIMIT 200", [$v['id']])];
});
route('GET', '/letters/(\d+)', function ($id) {
  $v = ofw_viewer(); $l = row('SELECT * FROM letters WHERE id=?', [(int) $id]); if (!$l) fail(404, 'That letter was not found.', 'not_found');
  $mine = (int) $l['recipient_id'] === $v['id'];
  if (!$mine && !($v['hq'] && hq_can($v['u'], 'strategy'))) fail(403, 'This letter is not addressed to you.', 'forbidden');
  if ($mine && !in_array($l['status'], ['sent', 'acknowledged', 'accepted', 'declined'], true)) fail(404, 'That letter was not found.', 'not_found');
  if ($mine && !$l['read_at']) q('UPDATE letters SET read_at=? WHERE id=?', [now(), (int) $id]);
  return ['letter' => ['id' => (int) $l['id'], 'kind' => $l['kind'], 'subject' => $l['subject'], 'body' => $l['body'], 'status' => $l['status'], 'sent_at' => $l['sent_at'], 'needs_reply' => (bool) $l['needs_reply'], 'responded_at' => $l['responded_at'], 'response_note' => $l['response_note'], 'recipient' => ofw_name((int) $l['recipient_id'])], 'mine' => $mine];
});
route('POST', '/letters/(\d+)/respond', function ($id) {
  $v = ofw_viewer(); $l = row('SELECT * FROM letters WHERE id=? AND recipient_id=?', [(int) $id, $v['id']]); if (!$l || $l['status'] !== 'sent') fail(409, 'This letter has already been answered.', 'status');
  $r = (string) (body()['response'] ?? ''); if (!in_array($r, ['acknowledged', 'accepted', 'declined'], true)) fail(422, 'Acknowledge, accept or decline.', 'response');
  if ($r === 'declined' && mb_strlen(str_in('note', 1000)) < 5) fail(422, 'Please say why, so HQ can follow up.', 'note');
  q('UPDATE letters SET status=?, responded_at=?, response_note=? WHERE id=?', [$r, now(), str_in('note', 1000), (int) $id]);
  if ($l['ref_kind'] === 'seat' && $r === 'accepted') q("UPDATE seats SET acceptance='accepted', accepted_at=COALESCE(accepted_at,?) WHERE id=? AND user_id=?", [now(), (int) $l['ref_id'], $v['id']]);
  if ($r === 'declined') notify_hq('account', 'Letter declined: ' . $l['subject'], work_name($v['u']) . ': ' . str_in('note', 300), '#/letters');
  log_activity($v['id'], $v['id'], 'letter_' . $r, $l['subject']); return ['ok' => true];
});

/* ================= 31. Institute cohorts and alumni ================= */
route('GET', '/cohorts', function () {
  $v = ofw_viewer(); if (!$v['hq'] && !$v['seat']) fail(403, 'Institute cohorts are for HQ and leaders.', 'forbidden');
  $hq = $v['hq']; $out = [];
  foreach (rows('SELECT * FROM cohorts ORDER BY id DESC') as $c) {
    $w = 'cohort_id=?'; $p = [(int) $c['id']];
    if (!$hq) { $w .= ' AND country_code=?'; $p[] = $v['cc']; if ($v['level'] !== 'country' && $v['state'] !== '') { $w .= ' AND state_region=?'; $p[] = $v['state']; } }
    $st = []; foreach (rows("SELECT stage, COUNT(*) n FROM cohort_people WHERE $w GROUP BY stage", $p) as $r) $st[$r['stage']] = (int) $r['n'];
    $enrolled = ($st['enrolled'] ?? 0) + ($st['completed'] ?? 0) + ($st['graduated'] ?? 0) + ($st['certified'] ?? 0);
    $out[] = ['id' => (int) $c['id'], 'name' => $c['name'], 'network' => $c['network'], 'starts_on' => $c['starts_on'], 'ends_on' => $c['ends_on'], 'status' => $c['status'], 'recruitment_target' => (int) $c['recruitment_target'], 'remind_on' => (int) ($c['remind_on'] ?? 0) === 1, 'remind_last' => $c['remind_last'] ?? null, 'days_left' => cd_days_left($c['starts_on']), 'stages' => $st, 'enrolled' => $enrolled, 'recruitment_pct' => ofw_pct($enrolled, (int) $c['recruitment_target']),
      'people' => $hq ? rows("SELECT p.id, p.name, p.email, p.phone, p.country_code, p.state_region, p.institution, p.stage, p.impact_note, p.updated_at, p.source, TRIM(CONCAT(COALESCE(r.first_name,''),' ',COALESCE(r.last_name,''))) referred_by FROM cohort_people p LEFT JOIN users r ON r.id=p.nominated_by WHERE p.cohort_id=? ORDER BY FIELD(p.stage,'nominated','applied','enrolled','completed','graduated','certified','withdrawn'), p.name", [(int) $c['id']]) : []];
  }
  return ['items' => $out, 'stages' => OFW_COHORT_STAGES, 'hq' => $hq, 'can_nominate' => $hq || (bool) $v['seat'], 'integration' => cfg('INTEGRATION_KEY') ? 'ready' : 'not_connected'];
});
route('POST', '/hq/cohorts', function () {
  $u = ofw_need_hq('programmes'); $n = str_in('name', 190); if (mb_strlen($n) < 3) fail(422, 'Name the cohort.', 'name');
  $f = [$n, in_array(body()['network'] ?? '', ['WGMN', 'WNNN'], true) ? body()['network'] : '', ofw_int('recruitment_target', 0) ?? 0, ofw_date('starts_on'), ofw_date('ends_on'), in_array(body()['status'] ?? '', ['recruiting', 'running', 'closed'], true) ? body()['status'] : 'recruiting'];
  if (($id = ofw_int('id', 1))) q('UPDATE cohorts SET name=?, network=?, recruitment_target=?, starts_on=?, ends_on=?, status=? WHERE id=?', array_merge($f, [$id]));
  else $id = ins('INSERT INTO cohorts (name,network,recruitment_target,starts_on,ends_on,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)', array_merge($f, [(int) $u['id'], now()]));
  return ['ok' => true, 'id' => $id];
});
/** A nomination: HQ, or a leader for someone in her own area. A member of WDOS is linked by her account; anyone else by name and email. */
route('POST', '/cohorts/(\d+)/nominate', function ($cid) {
  $v = ofw_viewer(); if (!$v['hq'] && !$v['seat']) fail(403, 'Leaders and HQ nominate.', 'forbidden');
  $c = row('SELECT * FROM cohorts WHERE id=?', [(int) $cid]); if (!$c || $c['status'] === 'closed') fail(409, 'This cohort is not recruiting.', 'closed');
  $uid = ofw_int('user_id', 1); $name = str_in('name', 190); $email = strtolower(str_in('email', 190)); $cc = $v['hq'] ? strtoupper(str_in('country_code', 4)) : $v['cc']; $state = $v['hq'] || $v['level'] === 'country' ? str_in('state_region', 120) : $v['state'];
  if ($uid) { $x = row("SELECT first_name, last_name, email, country_code, state_region FROM users WHERE id=? AND status='active'", [$uid]); if (!$x) fail(404, 'Member not found.', 'user'); $name = $x['first_name'] . ' ' . $x['last_name']; $email = (string) $x['email']; $cc = (string) $x['country_code']; $state = (string) $x['state_region'];
    if (!$v['hq'] && $cc !== $v['cc']) fail(403, 'Nominate people in your own country.', 'forbidden'); }
  if (mb_strlen($name) < 2 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) fail(422, 'Enter the name and a valid email.', 'name');
  if ($email !== '' && val('SELECT 1 FROM cohort_people WHERE cohort_id=? AND email=?', [(int) $cid, $email])) fail(409, 'She is already in this cohort.', 'dup');
  $id = ins('INSERT INTO cohort_people (cohort_id,user_id,name,email,phone,country_code,state_region,institution,stage,nominated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
    [(int) $cid, $uid, $name, $email, str_in('phone', 40), $cc, $state, str_in('institution', 190), 'nominated', $v['id'], now(), now()]);
  return ['ok' => true, 'id' => $id];
});
route('POST', '/hq/cohorts/people/(\d+)', function ($id) {
  $u = ofw_need_hq('programmes'); $st = (string) (body()['stage'] ?? ''); if (!isset(OFW_COHORT_STAGES[$st])) fail(422, 'Choose the stage.', 'stage');
  q('UPDATE cohort_people SET stage=?, impact_note=IF(?<>\'\', ?, impact_note), updated_at=? WHERE id=?', [$st, str_in('impact_note', 1000), str_in('impact_note', 1000), now(), (int) $id]);
  $p = row('SELECT user_id, name FROM cohort_people WHERE id=?', [(int) $id]);
  if ($p && $p['user_id'] && in_array($st, ['enrolled', 'graduated', 'certified'], true)) notify((int) $p['user_id'], 'celebration', ['enrolled' => 'You are enrolled in the WODDI Institute', 'graduated' => 'Congratulations on graduating', 'certified' => 'Welcome to the WODDI Institute alumni'][$st], 'WODDI Institute.', '#/');
  return ['ok' => true];
});

/* ================= 38, 39, 40. command centre, briefing, assistant, adoption, register ================= */
route('GET', '/hq/command', function () { ofw_need_hq('strategy'); return ofw_command() + ['questions' => array_map(fn($k, $q) => ['key' => $k, 'q' => $q[0]], array_keys(OFW_QUESTIONS), OFW_QUESTIONS)]; });
route('POST', '/hq/command/ask', function () {
  $u = ofw_need_hq('strategy'); $k = (string) (body()['key'] ?? ''); $q = str_in('q', 300);
  $r = $k !== '' && isset(OFW_QUESTIONS[$k]) ? ['understood' => OFW_QUESTIONS[$k][0], 'key' => $k] + ofw_answer($k) : ofw_ask($q);
  log_activity((int) $u['id'], null, 'assistant_asked', mb_substr($q !== '' ? $q : $k, 0, 180)); return $r;
});
route('POST', '/hq/briefing/now', function () { ofw_need_hq('strategy'); return ['ok' => true, 'sent' => ofw_briefing_send(true), 'briefing' => ofw_briefing()]; });
route('GET', '/hq/briefing/settings', function () {
  ofw_need_hq('strategy'); $to = array_filter(array_map('intval', explode(',', setting('briefing_to', ''))));
  return ['to' => $to ?: (owner_id() ? [owner_id()] : []), 'staff' => rows("SELECT id, CONCAT(first_name,' ',last_name) name, designation FROM users WHERE role IN ('hq_admin','super_admin') AND status='active' ORDER BY first_name")];
});
route('POST', '/hq/briefing/settings', function () {
  $u = ofw_need_hq('strategy'); $ids = array_values(array_filter(array_map('intval', (array) (body()['to'] ?? []))));
  $ok = $ids ? array_map('intval', array_column(rows('SELECT id FROM users WHERE id IN (' . implode(',', $ids) . ") AND role IN ('hq_admin','super_admin') AND status='active'"), 'id')) : [];
  set_setting('briefing_to', implode(',', $ok)); log_activity((int) $u['id'], null, 'briefing_recipients', implode(',', $ok)); return ['ok' => true, 'to' => $ok];
});
route('GET', '/hq/adoption', function () {
  ofw_need_hq('strategy'); $since7 = gmdate('Y-m-d H:i:s', time() - 7 * 86400); $since30 = gmdate('Y-m-d H:i:s', time() - 30 * 86400); $reg = ofw_register_state();
  $levels = [];
  foreach (rows("SELECT p.level, COUNT(DISTINCT s.user_id) n, COUNT(DISTINCT CASE WHEN u.last_seen_at>=? THEN s.user_id END) a7, COUNT(DISTINCT CASE WHEN u.last_seen_at>=? THEN s.user_id END) a30 FROM seats s JOIN positions p ON p.code=s.position_code JOIN users u ON u.id=s.user_id WHERE s.ends_at IS NULL AND u.status='active' AND s.dashboard_hidden=0 GROUP BY p.level ORDER BY MIN(p.rank_no)", [$since7, $since30]) as $r)
    $levels[] = ['level' => $r['level'], 'leaders' => (int) $r['n'], 'active_7d' => (int) $r['a7'], 'active_30d' => (int) $r['a30'], 'rate_30d' => ofw_pct((int) $r['a30'], (int) $r['n'])];
  // what WDOS can see of work done elsewhere: seated leaders with no WDOS work at all in 30 days, and reports not filed
  $silent = ofw_serving_seats("s.starts_at<? AND NOT EXISTS (SELECT 1 FROM activity_log a WHERE a.actor_id=s.user_id AND a.created_at>=?) AND NOT EXISTS (SELECT 1 FROM report_instances r WHERE r.owner_id=s.user_id AND r.submitted_at>=?) AND NOT EXISTS (SELECT 1 FROM tasks t WHERE t.assignee_id=s.user_id AND t.updated_at>=?)", [$since30, $since30, $since30, $since30]);
  $rep = row("SELECT COUNT(*) n, SUM(submitted_at IS NOT NULL) s FROM report_instances WHERE due_on>=? AND due_on<=?", [gmdate('Y-m-d', time() - 90 * 86400), ofw_today()]);
  return ['framework' => $reg['framework'], 'weighted' => $reg['weighted'], 'weighted_target' => $reg['weighted_target'], 'goal' => 80, 'levels' => $levels,
    'silent' => ['n' => count($silent), 'sample' => array_map(fn($s) => ['name' => $s['first_name'] . ' ' . $s['last_name'], 'title' => ofw_seat_title($s), 'last_seen_at' => $s['last_seen_at']], array_slice($silent, 0, 40))],
    'reports_filed' => ofw_pct((int) $rep['s'], (int) $rep['n']), 'workflows' => ['count' => (int) val('SELECT COUNT(*) FROM workflow_catalogue'), 'verified' => (int) val("SELECT COUNT(*) FROM workflow_catalogue WHERE verified_by IS NOT NULL AND verified_by<>''")],
    'note' => 'WDOS cannot see WhatsApp groups or spreadsheets. It shows the leaders who did no work at all in WDOS for 30 days and the reports not filed in WDOS; those are where work is most likely happening elsewhere.'];
});
route('GET', '/hq/register', function () { $u = ofw_need_hq('strategy'); return ofw_register_state() + ['can_accept' => is_owner($u) || $u['role'] === 'super_admin']; });
route('POST', '/hq/register/accept', function () {
  $u = require_hq(); if (!is_owner($u) && $u['role'] !== 'super_admin') fail(403, 'Management acceptance is recorded by a super administrator after the demonstration.', 'forbidden');
  $k = (string) (body()['key'] ?? ''); if (!preg_match('/^\d{1,2}\.\d{1,2}$/', $k)) fail(422, 'Which functionality?', 'key');
  if (!empty(body()['reopen'])) { q('DELETE FROM app_settings WHERE k=?', ['fwacc:' . $k]); log_activity((int) $u['id'], null, 'register_reopened', $k); return ['ok' => true]; }
  set_setting('fwacc:' . $k, json_encode(['by' => work_name($u), 'at' => now(), 'note' => str_in('note', 500)]));
  log_activity((int) $u['id'], null, 'register_accepted', $k . ' ' . str_in('note', 200)); return ['ok' => true];
});

/* ================= 33. archive: approval, versions, retention, publishing to leaders ================= */
route('POST', '/hq/documents/items/(\d+)/manage', function ($id) {
  $u = ofw_need_hq('documents'); $d = row('SELECT * FROM docs_items WHERE id=?', [(int) $id]); if (!$d) fail(404, 'That document was not found.', 'not_found'); $b = body();
  if (isset($b['approval'])) { $a = in_array($b['approval'], ['draft', 'approved', 'archived'], true) ? $b['approval'] : 'draft';
    q('UPDATE docs_items SET approval=?, approved_by=? WHERE id=?', [$a, $a === 'approved' ? (int) $u['id'] : null, (int) $id]);
    if ($a !== 'approved' && $d['library_item_id']) q('UPDATE library_items SET archived=1 WHERE id=?', [(int) $d['library_item_id']]); }
  if (array_key_exists('retention_until', $b)) q('UPDATE docs_items SET retention_until=? WHERE id=?', [ofw_date('retention_until'), (int) $id]);
  if (isset($b['publish'])) {
    $d = row('SELECT * FROM docs_items WHERE id=?', [(int) $id]);
    if (!empty($b['publish'])) {
      if ($d['approval'] !== 'approved') fail(409, 'Approve the document before publishing it to leaders.', 'not_approved');
      $aud = ($b['audience'] ?? '') === 'all' ? 'all' : 'leaders';
      if ($d['library_item_id'] && val('SELECT 1 FROM library_items WHERE id=?', [(int) $d['library_item_id']])) q('UPDATE library_items SET archived=0, audience=? WHERE id=?', [$aud, (int) $d['library_item_id']]);
      else { $lid = ins('INSERT INTO library_items (title,description,category,audience,kind,url,file_name,mime,origin,archived,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,0,?,?)',
          [mb_substr((string) $d['name'], 0, 190), 'Approved by WODDI HQ (version ' . (int) $d['version'] . ')', str_in('category', 60) ?: 'Approved documents', $aud, 'link', '/api/archive/published/' . (int) $id, (string) $d['name'], (string) $d['mime'], 'archive', (int) $u['id'], now()]);
        q('UPDATE docs_items SET library_item_id=? WHERE id=?', [$lid, (int) $id]); }
    } elseif ($d['library_item_id']) q('UPDATE library_items SET archived=1 WHERE id=?', [(int) $d['library_item_id']]);
  }
  log_activity((int) $u['id'], null, 'document_managed', $d['name'] . ' ' . json_encode(array_intersect_key($b, ['approval' => 1, 'publish' => 1, 'retention_until' => 1])), 'document', (int) $id);
  return ['ok' => true, 'item' => row('SELECT id, version, approval, retention_until, library_item_id FROM docs_items WHERE id=?', [(int) $id])];
});
/** A leader opens an approved document HQ published to her from the archive. Nothing else in the archive is reachable this way. */
route('GET', '/archive/published/(\d+)', function ($id) {
  $u = require_user(); $d = row('SELECT * FROM docs_items WHERE id=?', [(int) $id]);
  if (!$d || $d['approval'] !== 'approved' || !$d['library_item_id']) fail(404, 'That document was not found.', 'not_found');
  $it = row('SELECT * FROM library_items WHERE id=? AND archived=0', [(int) $d['library_item_id']]); if (!$it || !library_can($u, $it)) fail(404, 'That document was not found.', 'not_found');
  log_activity((int) $u['id'], null, 'published_document_opened', (string) $d['name'], 'document', (int) $id);
  if ($d['file_id']) doc_send((int) $d['file_id'], !empty($_GET['dl']));
  while (ob_get_level()) ob_end_clean(); header('Content-Type: text/plain; charset=utf-8'); header('X-Content-Type-Options: nosniff'); echo (string) $d['body']; exit;
});

/* ================= 18 (correction). controlled archiving of people ================= */
route('POST', '/hq/members/(\d+)/archive', function ($id) {
  $me = require_hq(); if (!hq_can($me, 'members')) fail(403, 'Your HQ login does not include Members.', 'feature'); $id = (int) $id;
  $u = row('SELECT * FROM users WHERE id=?', [$id]); if (!$u || $u['status'] === 'deleted') fail(404, 'That person was not found.', 'not_found');
  if (in_array($u['role'], ['hq_admin', 'super_admin'], true)) fail(422, 'This is an HQ staff login. Switch it off under Staff and logins.', 'staff');
  if ($u['archived_at']) fail(409, 'She is already archived.', 'archived');
  $why = str_in('reason', 500); if (mb_strlen($why) < 5) fail(422, 'Give the reason for archiving her record.', 'reason');
  q("UPDATE users SET status='suspended', archived_at=?, archived_by=?, archive_reason=? WHERE id=?", [now(), (int) $me['id'], $why, $id]);
  q('DELETE FROM sessions WHERE user_id=?', [$id]); if (function_exists('chapter_leave')) chapter_leave($id, 'archived');
  log_activity((int) $me['id'], $id, 'member_archived', $why); return ['ok' => true];
});
route('POST', '/hq/members/(\d+)/restore', function ($id) {
  $me = require_hq(); if (!hq_can($me, 'members')) fail(403, 'Your HQ login does not include Members.', 'feature'); $id = (int) $id;
  $u = row('SELECT * FROM users WHERE id=? AND archived_at IS NOT NULL', [$id]); if (!$u) fail(404, 'That archived record was not found.', 'not_found');
  q("UPDATE users SET status='active', archived_at=NULL, archived_by=NULL, archive_reason='' WHERE id=?", [$id]);
  if (function_exists('chapter_place_user')) { try { chapter_place_user(row('SELECT * FROM users WHERE id=?', [$id])); } catch (Throwable $e) { /* placed on the next run */ } }
  log_activity((int) $me['id'], $id, 'member_restored', (string) $u['archive_reason']); return ['ok' => true];
});
route('GET', '/hq/members/archived', function () {
  $me = require_hq(); if (!hq_can($me, 'members')) fail(403, 'Your HQ login does not include Members.', 'feature');
  return ['items' => rows("SELECT u.id, u.first_name, u.last_name, u.email, u.network, u.country_code, u.archived_at, u.archive_reason, CONCAT(b.first_name,' ',b.last_name) archived_by FROM users u LEFT JOIN users b ON b.id=u.archived_by WHERE u.archived_at IS NOT NULL AND u.status<>'deleted' ORDER BY u.archived_at DESC LIMIT 500"),
    'can_delete' => $me['role'] === 'super_admin'];
});
