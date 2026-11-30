<?php
declare(strict_types=1);
/* v109.60 routes: the Central Digital Archive for WODDI HQ staff. Rules in archive_fns.php. */

function arch_flags(array $u, array $a): array {
  return ['department' => $a['department'], 'department_name' => ARCH_DEPARTMENTS[$a['department']] ?? '', 'is_head' => (int) $a['is_head'] === 1, 'is_admin' => arch_is_admin($u, $a),
    'is_management' => (int) $a['is_management'] === 1, 'specialists' => $a['specialists'] ?? [], 'implicit' => !empty($a['implicit'])];
}
function arch_lists(): array {
  return ['pillars' => ARCH_PILLARS, 'departments' => ARCH_DEPARTMENTS, 'specialist' => ARCH_SPECIALIST, 'classes' => ARCH_CLASS, 'types' => ARCH_TYPES, 'programmes' => ARCH_PROGRAMMES,
    'retention' => ARCH_RETENTION, 'statuses' => ARCH_STATUS, 'templates' => array_map(fn($t) => $t['name'], ARCH_TEMPLATES),
    'collections' => array_map(fn($c) => ['code' => $c['code'], 'pillar' => (int) $c['pillar'], 'name' => $c['name'], 'description' => $c['description'], 'default_specialist' => $c['default_specialist']], rows('SELECT * FROM archive_collections WHERE active=1 ORDER BY sort')),
    'subcollections' => array_map(fn($s) => ['id' => (int) $s['id'], 'collection' => $s['collection_code'], 'name' => $s['name']], rows('SELECT * FROM archive_subcollections WHERE active=1 ORDER BY collection_code, sort, name'))];
}

/** The archive home: pillars and collections with what she may see, her department, recent records, reviews waiting, saved. */
route('GET', '/archive/home', function () {
  $u = require_user(); $a = arch_access($u);
  if (!$a) return ['access' => false, 'is_hq' => is_hq($u)];
  [$w, $p] = arch_visible_sql($u, $a);
  $counts = []; foreach (rows("SELECT r.collection_code c, COUNT(*) n FROM archive_records r WHERE r.status<>'retired' AND $w GROUP BY r.collection_code", $p) as $x) $counts[$x['c']] = (int) $x['n'];
  $recent = array_map(fn($r) => arch_shape($r, false), rows("SELECT r.* FROM archive_records r WHERE r.status<>'retired' AND $w ORDER BY r.updated_at DESC LIMIT 8", $p));
  $dept = $a['department'] ? array_map(fn($r) => arch_shape($r, false), rows("SELECT r.* FROM archive_records r WHERE r.department=? AND r.status<>'retired' AND $w ORDER BY r.updated_at DESC LIMIT 8", array_merge([$a['department']], $p))) : [];
  $saved = array_map(fn($r) => arch_shape($r, false), rows("SELECT r.* FROM archive_saved s JOIN archive_records r ON r.id=s.record_id WHERE s.user_id=? AND $w ORDER BY s.saved_at DESC LIMIT 8", array_merge([(int) $u['id']], $p)));
  $mine = array_map(fn($r) => arch_shape($r, false), rows("SELECT * FROM archive_records WHERE (created_by=? OR owner_id=?) AND status IN ('draft','returned','in_review') ORDER BY updated_at DESC LIMIT 8", [(int) $u['id'], (int) $u['id']]));
  $history = array_map(fn($r) => arch_shape($r, false), rows("SELECT r.* FROM archive_records r WHERE r.status='approved' AND r.year IS NOT NULL AND r.year < ? AND $w ORDER BY r.year DESC, r.updated_at DESC LIMIT 6", array_merge([(int) gmdate('Y')], $p)));
  $templates = array_map(fn($r) => arch_shape($r, false), rows("SELECT r.* FROM archive_records r WHERE r.collection_code='29' AND r.status='approved' AND $w ORDER BY r.updated_at DESC LIMIT 6", $p));
  return ['access' => true, 'me' => arch_flags($u, $a), 'counts' => (object) $counts, 'recent' => $recent, 'department' => $dept, 'saved' => $saved, 'mine' => $mine, 'history' => $history, 'templates' => $templates,
    'pending' => count(arch_queue($u, $a))] + arch_lists();
});

/** Records she may see, with filters and search across the title, reference, description, keywords and the words in the files. */
route('GET', '/archive/records', function () {
  $u = require_user(); $a = arch_require($u); [$w, $p] = arch_visible_sql($u, $a);
  $where = ["r.status<>'retired'"]; $pp = [];
  $g = fn($k) => trim((string) ($_GET[$k] ?? ''));
  if ($g('retired') === '1' && arch_is_admin($u, $a)) $where = ['1'];
  foreach (['collection' => 'r.collection_code', 'type' => 'r.record_type', 'status' => 'r.status', 'department' => 'r.department', 'network' => 'r.network', 'programme' => 'r.programme', 'country' => 'r.country_code', 'classification' => 'r.classification'] as $k => $col)
    if ($g($k) !== '') { $where[] = "$col=?"; $pp[] = $g($k); }
  if ($g('sub') !== '') { $where[] = 'r.subcollection_id=?'; $pp[] = (int) $g('sub'); }
  if ($g('pillar') !== '') { $where[] = 'r.collection_code IN (SELECT code FROM archive_collections WHERE pillar=?)'; $pp[] = (int) $g('pillar'); }
  if ($g('year_from') !== '') { $where[] = 'r.year>=?'; $pp[] = (int) $g('year_from'); }
  if ($g('year_to') !== '') { $where[] = 'r.year<=?'; $pp[] = (int) $g('year_to'); }
  if ($g('saved') === '1') { $where[] = 'EXISTS (SELECT 1 FROM archive_saved s WHERE s.record_id=r.id AND s.user_id=?)'; $pp[] = (int) $u['id']; }
  if ($g('mine') === '1') { $where[] = '(r.created_by=? OR r.owner_id=?)'; $pp[] = (int) $u['id']; $pp[] = (int) $u['id']; }
  $q = mb_substr($g('q'), 0, 160); $words = array_slice(array_values(array_filter(preg_split('/\s+/u', $q) ?: [], fn($x) => mb_strlen($x) >= 2)), 0, 8);
  foreach ($words as $wd) { $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $wd) . '%';
    $where[] = '(r.title LIKE ? OR r.ref LIKE ? OR r.keywords LIKE ? OR r.description LIKE ? OR r.edition LIKE ? OR r.area LIKE ? OR r.search_text LIKE ?)'; array_push($pp, $like, $like, $like, $like, $like, $like, $like); }
  $page = max(0, (int) $g('page')); $sql = 'FROM archive_records r WHERE ' . implode(' AND ', $where) . " AND $w";
  $total = (int) val("SELECT COUNT(*) $sql", array_merge($pp, $p));
  $rows = rows("SELECT r.* $sql ORDER BY " . ($words ? '(r.title LIKE ?) DESC, ' : '') . 'r.updated_at DESC LIMIT 50 OFFSET ' . ($page * 50), array_merge($pp, $p, $words ? ['%' . $words[0] . '%'] : []));
  $items = array_map(function ($r) use ($words) { $s = arch_shape($r, false);
    if ($words) { $hay = (string) $r['search_text'] . ' ' . (string) $r['description']; $pos = mb_stripos($hay, $words[0]); if ($pos !== false) $s['snippet'] = '… ' . mb_substr($hay, max(0, $pos - 60), 180) . ' …'; }
    return $s; }, $rows);
  arch_audit((int) $u['id'], $words ? 'search' : 'list', null, $q !== '' ? 'search: ' . $q : http_build_query(array_intersect_key($_GET, array_flip(['collection', 'pillar', 'department', 'status']))));
  return ['items' => $items, 'total' => $total, 'page' => $page];
});

/** One record: everything she may see, with its versions, files, review history, links and what she may do. */
route('GET', '/archive/records/(\d+)', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id);
  $view = arch_can_view($u, $r, $a); $review = arch_can_review($u, $r, $a);
  if (!$view && !$review) {
    if (arch_is_admin($u, $a)) return ['record' => arch_shape($r, false), 'restricted' => true, 'can' => ['admin' => true, 'retire' => false]];
    fail(404, 'That record was not found, or it is outside your archive access.', 'not_found');
  }
  arch_audit((int) $u['id'], 'viewed', (int) $id);
  $versions = array_map(fn($v) => ['version' => (int) $v['version'], 'status' => $v['status'], 'notes' => $v['notes'], 'file' => $v['file_id'] ? ['id' => (int) $v['file_id'], 'name' => $v['name'], 'mime' => $v['mime'], 'size' => (int) $v['size'], 'url' => '/api/files/' . $v['file_id']] : null,
    'by' => trim((string) $v['first_name'] . ' ' . (string) $v['last_name']), 'created_at' => $v['created_at'], 'approved_at' => $v['approved_at']],
    rows('SELECT v.*, f.name, f.mime, f.size, u.first_name, u.last_name FROM archive_versions v LEFT JOIN doc_files f ON f.id=v.file_id LEFT JOIN users u ON u.id=v.created_by WHERE v.record_id=? ORDER BY v.version DESC', [(int) $id]));
  $reviews = rows("SELECT rv.outcome, rv.comment, rv.version, rv.created_at, CONCAT(u.first_name,' ',u.last_name) who FROM archive_reviews rv JOIN users u ON u.id=rv.actor_id WHERE rv.record_id=? ORDER BY rv.id DESC LIMIT 50", [(int) $id]);
  $links = [];
  foreach (rows('SELECT * FROM archive_links WHERE record_id=? ORDER BY created_at', [(int) $id]) as $l) {
    if ($l['link_type'] === 'record') { $t = row('SELECT * FROM archive_records WHERE id=?', [(int) $l['target_id']]); if ($t && arch_can_view($u, $t, $a)) $links[] = ['type' => 'record', 'id' => (int) $t['id'], 'label' => $t['ref'] . ' · ' . $t['title'], 'relation' => $l['relation'], 'url' => '#/archive/r/' . $t['id']]; }
    elseif ($l['link_type'] === 'meeting') { $m = row('SELECT id, title FROM meetings WHERE id=?', [(int) $l['target_id']]); $links[] = ['type' => 'meeting', 'id' => (int) $l['target_id'], 'label' => $m ? 'Meeting: ' . $m['title'] : 'Meeting (deleted)', 'relation' => $l['relation'], 'url' => $m ? '#/meetings/' . $m['id'] : null]; }
    elseif ($l['link_type'] === 'file') { $f = row('SELECT id, name, mime, size FROM doc_files WHERE id=?', [(int) $l['target_id']]); if ($f) $links[] = ['type' => 'file', 'id' => (int) $f['id'], 'label' => $f['name'], 'relation' => $l['relation'], 'url' => '/api/files/' . $f['id'], 'mime' => $f['mime']]; }
    elseif ($l['link_type'] === 'task') { $t = row('SELECT id, title FROM tasks WHERE id=?', [(int) $l['target_id']]); $links[] = ['type' => 'task', 'id' => (int) $l['target_id'], 'label' => $t ? 'Task: ' . $t['title'] : 'Task (deleted)', 'relation' => $l['relation'], 'url' => $t ? '#/tasks/' . $t['id'] : null]; }
  }
  $people = array_map(fn($p) => ['id' => (int) $p['id'], 'name' => trim($p['first_name'] . ' ' . $p['last_name'])], rows('SELECT u.id, u.first_name, u.last_name FROM archive_record_people rp JOIN users u ON u.id=rp.user_id WHERE rp.record_id=?', [(int) $id]));
  $pendingV = row("SELECT version, status FROM archive_versions WHERE record_id=? AND version>? AND status IN ('draft','in_review','returned') ORDER BY version DESC LIMIT 1", [(int) $id, (int) $r['current_version']]);
  $mineOrOwner = (int) $r['created_by'] === (int) $u['id'] || (int) $r['owner_id'] === (int) $u['id'];
  $headHere = (int) $a['is_head'] === 1 && $a['department'] === $r['department'];
  return ['record' => arch_shape($r), 'versions' => $versions, 'reviews' => $reviews, 'links' => $links, 'people' => $people, 'pending_version' => $pendingV ? ['version' => (int) $pendingV['version'], 'status' => $pendingV['status']] : null,
    'saved' => (bool) val('SELECT 1 FROM archive_saved WHERE user_id=? AND record_id=?', [(int) $u['id'], (int) $id]),
    'can' => ['view' => $view, 'edit' => arch_can_edit($u, $r), 'submit' => arch_can_edit($u, $r), 'review' => $review && ($r['status'] === 'in_review' || ($pendingV && $pendingV['status'] === 'in_review')),
      'version' => $r['status'] === 'approved' && !$pendingV && ($mineOrOwner || $headHere), 'submit_version' => $pendingV && in_array($pendingV['status'], ['draft', 'returned'], true) && ($mineOrOwner || $headHere),
      'people' => $mineOrOwner || $headHere || (int) $a['is_management'] === 1, 'link' => $view && ($mineOrOwner || $headHere || arch_is_admin($u, $a)),
      'delete' => $r['status'] === 'draft' && (int) $r['created_by'] === (int) $u['id'] && !val("SELECT 1 FROM archive_reviews WHERE record_id=? AND outcome='submitted'", [(int) $id]),
      'retire' => $view && in_array($r['status'], ['approved', 'superseded'], true) && (int) $r['legal_hold'] === 0 && (arch_is_admin($u, $a) || (int) $a['is_management'] === 1),
      'hold' => $view && (arch_is_admin($u, $a) || (int) $a['is_management'] === 1)]];
});

function arch_read_meta(array $u, array $a, array $b, ?array $old = null): array {
  $s = fn($k, $max) => mb_substr(trim((string) ($b[$k] ?? ($old[$k] ?? ''))), 0, $max);
  $m = ['title' => $s('title', 255), 'description' => $s('description', 4000), 'collection_code' => $s('collection', 2) ?: (string) ($old['collection_code'] ?? ''), 'record_type' => strtoupper($s('record_type', 8)),
    'department' => $s('department', 40) ?: (string) $a['department'], 'network' => strtoupper($s('network', 8)), 'programme' => strtoupper($s('programme', 40)), 'edition' => $s('edition', 120),
    'country_code' => strtoupper($s('country_code', 2)), 'area' => $s('area', 190), 'classification' => $s('classification', 12) ?: 'department', 'specialist' => $s('specialist', 16), 'keywords' => $s('keywords', 500),
    'source' => $s('source', 190), 'rights' => $s('rights', 190), 'retention' => $s('retention', 40) ?: 'permanent', 'language' => $s('language', 5) ?: 'en', 'body' => mb_substr((string) ($b['body'] ?? ($old['body'] ?? '')), 0, 200000)];
  if (array_key_exists('collection', $b) && !array_key_exists('collection_code', $b)) $m['collection_code'] = $s('collection', 2);
  $m['subcollection_id'] = isset($b['subcollection_id']) ? ((int) $b['subcollection_id'] ?: null) : ($old['subcollection_id'] ?? null);
  $m['year'] = isset($b['year']) ? ((int) $b['year'] ?: null) : ($old['year'] ?? null);
  $m['activity_date'] = isset($b['activity_date']) ? ((string) $b['activity_date'] ?: null) : ($old['activity_date'] ?? null);
  $m['verified'] = isset($b['verified']) ? (int) (bool) $b['verified'] : (int) ($old['verified'] ?? 1);
  $m['owner_id'] = isset($b['owner_id']) ? (int) $b['owner_id'] : (int) ($old['owner_id'] ?? $u['id']);
  // checks
  if (mb_strlen($m['title']) < 3) fail(422, 'Give the record a clear title.', 'title');
  $col = row('SELECT * FROM archive_collections WHERE code=? AND active=1', [$m['collection_code']]); if (!$col) fail(422, 'Choose one of the 30 collections.', 'collection');
  if ($m['subcollection_id'] && !val('SELECT 1 FROM archive_subcollections WHERE id=? AND collection_code=? AND active=1', [$m['subcollection_id'], $m['collection_code']])) fail(422, 'That subcollection belongs to another collection.', 'subcollection_id');
  if (!isset(ARCH_TYPES[$m['record_type']])) fail(422, 'Choose the record type.', 'record_type');
  if (!isset(ARCH_DEPARTMENTS[$m['department']])) fail(422, 'Choose the department that owns this record.', 'department');
  if (!isset(ARCH_CLASS[$m['classification']])) fail(422, 'Choose who may open this record.', 'classification');
  if ($m['classification'] === 'public') fail(422, 'A record cannot be made public here. The public heritage library is a later, separate step that needs its own approval.', 'classification');
  if ($m['specialist'] === '' && $col['default_specialist'] !== '' && empty($b['no_specialist'])) $m['specialist'] = $col['default_specialist'];
  if ($m['specialist'] !== '' && !isset(ARCH_SPECIALIST[$m['specialist']])) fail(422, 'Choose a specialist area from the list.', 'specialist');
  if ($m['specialist'] !== '' && !in_array($m['specialist'], $a['specialists'] ?? [], true) && (int) $a['is_management'] !== 1 && !($old && (int) $old['created_by'] === (int) $u['id']) && !$old)
    { /* she may still file it: the record then opens only for her, the specialists and the reviewers */ }
  if ($m['network'] !== '' && !in_array($m['network'], ['WGMN', 'WNNN'], true)) fail(422, 'The network is WGMN or WNNN, or leave it empty.', 'network');
  if ($m['programme'] !== '' && !isset(ARCH_PROGRAMMES[$m['programme']])) fail(422, 'Choose the programme from the list.', 'programme');
  if (!isset(ARCH_RETENTION[$m['retention']])) fail(422, 'Choose how long the record is kept.', 'retention');
  if ($m['year'] && ($m['year'] < 1990 || $m['year'] > 2100)) fail(422, 'Check the year.', 'year');
  if ($m['activity_date'] && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $m['activity_date'])) fail(422, 'Check the date.', 'activity_date');
  if ($m['country_code'] !== '' && !preg_match('/^[A-Z]{2}$/', $m['country_code'])) fail(422, 'Choose the country.', 'country_code');
  if (!val("SELECT 1 FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status='active'", [$m['owner_id']])) fail(422, 'The accountable owner must be an HQ staff member.', 'owner_id');
  return $m;
}

/** File a record: a draft with its metadata and, usually, its file (uploaded first through /files). */
route('POST', '/archive/records', function () {
  $u = require_user(); $a = arch_require($u); $b = body();
  $m = arch_read_meta($u, $a, $b);
  $fid = (int) ($b['file_id'] ?? 0); $file = null;
  if ($fid) { $file = row('SELECT * FROM doc_files WHERE id=? AND uploaded_by=?', [$fid, (int) $u['id']]); if (!$file) fail(422, 'Upload the file first.', 'file');
    if (arch_file_record($fid)) fail(409, 'That file is already in the archive.', 'file'); }
  if (!$file && trim($m['body']) === '') fail(422, 'Attach the file, or write the record\'s text.', 'file');
  $dup = $file ? row("SELECT r.id, r.ref FROM archive_versions v JOIN doc_files f ON f.id=v.file_id JOIN archive_records r ON r.id=v.record_id WHERE f.sha256=? AND r.status<>'retired' LIMIT 1", [$file['sha256']]) : null;
  if ($dup && empty($b['allow_duplicate'])) fail(409, 'This same file is already in the archive as ' . $dup['ref'] . '. Open that record, or file it again only if it is truly a separate record.', 'duplicate');
  $year = $m['year'] ?: (int) substr((string) ($m['activity_date'] ?: gmdate('Y-m-d')), 0, 4);
  $ref = arch_ref($m['collection_code'], $m['programme'], $year, $m['record_type']);
  $id = ins('INSERT INTO archive_records (ref,title,description,collection_code,subcollection_id,record_type,department,network,programme,edition,year,country_code,area,activity_date,classification,specialist,keywords,source,rights,retention,language,verified,status,current_version,body,owner_id,created_by,created_at,updated_at)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    [$ref, $m['title'], $m['description'], $m['collection_code'], $m['subcollection_id'], $m['record_type'], $m['department'], $m['network'], $m['programme'], $m['edition'], $m['year'], $m['country_code'], $m['area'], $m['activity_date'],
     $m['classification'], $m['specialist'], $m['keywords'], $m['source'] !== '' ? $m['source'] : 'Uploaded by HQ', $m['rights'], $m['retention'], $m['language'], $m['verified'], 'draft', 0, $m['body'], $m['owner_id'], (int) $u['id'], now(), now()]);
  q('INSERT INTO archive_versions (record_id,version,file_id,notes,status,sha256,created_by,created_at) VALUES (?,1,?,?,?,?,?,?)', [$id, $file ? $fid : null, mb_substr((string) ($b['notes'] ?? 'First version'), 0, 1000), 'draft', $file['sha256'] ?? '', (int) $u['id'], now()]);
  if ($file) doc_link($fid, 'archive', $id, 'v1', (int) $u['id'], 1);
  foreach (array_slice((array) ($b['people'] ?? []), 0, 30) as $pid) if (val("SELECT 1 FROM users WHERE id=? AND role IN ('hq_admin','super_admin')", [(int) $pid])) q('INSERT IGNORE INTO archive_record_people (record_id,user_id,added_by,added_at) VALUES (?,?,?,?)', [$id, (int) $pid, (int) $u['id'], now()]);
  arch_reindex($id); arch_audit((int) $u['id'], 'created', $id, $ref);
  if (!empty($b['submit'])) arch_submit($u, arch_get($id));
  return ['ok' => true, 'id' => $id, 'ref' => $ref, 'record' => arch_shape(arch_get($id))];
});
route('POST', '/archive/records/(\d+)/edit', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id);
  if (!arch_can_edit($u, $r)) fail(403, 'An approved record cannot be changed. Add a new version instead; the approved one stays as it is.', 'locked');
  $m = arch_read_meta($u, $a, body() + ['collection' => $r['collection_code']], $r);
  q('UPDATE archive_records SET title=?,description=?,collection_code=?,subcollection_id=?,record_type=?,department=?,network=?,programme=?,edition=?,year=?,country_code=?,area=?,activity_date=?,classification=?,specialist=?,keywords=?,source=?,rights=?,retention=?,language=?,verified=?,body=?,owner_id=?,updated_at=? WHERE id=?',
    [$m['title'], $m['description'], $m['collection_code'], $m['subcollection_id'], $m['record_type'], $m['department'], $m['network'], $m['programme'], $m['edition'], $m['year'], $m['country_code'], $m['area'], $m['activity_date'], $m['classification'], $m['specialist'], $m['keywords'], $m['source'], $m['rights'], $m['retention'], $m['language'], $m['verified'], $m['body'], $m['owner_id'], now(), (int) $id]);
  arch_reindex((int) $id); arch_audit((int) $u['id'], 'edited', (int) $id);
  return ['ok' => true, 'record' => arch_shape(arch_get((int) $id))];
});
function arch_submit(array $u, array $r): void {
  if (!arch_can_edit($u, $r)) fail(403, 'Only the person who filed this record, or its owner, can send it for review.', 'forbidden');
  q("UPDATE archive_records SET status='in_review', updated_at=? WHERE id=?", [now(), (int) $r['id']]);
  q("UPDATE archive_versions SET status='in_review' WHERE record_id=? AND version=1", [(int) $r['id']]);
  q('INSERT INTO archive_reviews (record_id,version,actor_id,outcome,comment,created_at) VALUES (?,?,?,?,?,?)', [(int) $r['id'], 1, (int) $u['id'], 'submitted', '', now()]);
  $rev = arch_reviewers($r);
  arch_tell($rev, 'Archive record to review', $r['ref'] . ' was sent for review.', '#/archive/r/' . $r['id']); arch_audit((int) $u['id'], 'submitted', (int) $r['id']);
  if (!$rev) notify((int) $u['id'], 'archive', 'No reviewer for this department yet', $r['ref'] . ' is waiting. Ask a super administrator to name a head for ' . (ARCH_DEPARTMENTS[$r['department']] ?? $r['department']) . ' in the archive.', '#/archive/r/' . $r['id']);
}
route('POST', '/archive/records/(\d+)/submit', function ($id) {
  $u = require_user(); arch_require($u); $r = arch_get((int) $id);
  $pv = row("SELECT * FROM archive_versions WHERE record_id=? AND version>? AND status IN ('draft','returned') ORDER BY version DESC LIMIT 1", [(int) $id, (int) $r['current_version']]);
  if ($r['status'] === 'approved' && $pv) {          // a new version of an approved record
    q("UPDATE archive_versions SET status='in_review' WHERE id=?", [(int) $pv['id']]);
    q('INSERT INTO archive_reviews (record_id,version,actor_id,outcome,comment,created_at) VALUES (?,?,?,?,?,?)', [(int) $id, (int) $pv['version'], (int) $u['id'], 'submitted', '', now()]);
    arch_tell(arch_reviewers($r), 'New archive version to review', $r['ref'] . ' has a new version waiting.', '#/archive/r/' . $id); arch_audit((int) $u['id'], 'version_submitted', (int) $id, 'v' . $pv['version']);
    return ['ok' => true];
  }
  arch_submit($u, $r); return ['ok' => true];
});
/** The reviewer approves (the record becomes the institution's evidence; an approved version is never changed) or returns it with a reason. */
route('POST', '/archive/records/(\d+)/review', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id);
  if (!arch_can_review($u, $r, $a)) fail(403, 'This record is reviewed by the head of its department or by management, and never by the person who filed it.', 'forbidden');
  $out = (string) (body()['outcome'] ?? ''); $c = mb_substr(trim((string) (body()['comment'] ?? '')), 0, 2000);
  if (!in_array($out, ['approved', 'returned'], true)) fail(422, 'Approve it, or return it for correction.', 'outcome');
  if ($out === 'returned' && mb_strlen($c) < 5) fail(422, 'Say what needs correcting. The person who filed it sees your note.', 'comment');
  $pv = row("SELECT * FROM archive_versions WHERE record_id=? AND status='in_review' ORDER BY version DESC LIMIT 1", [(int) $id]);
  if (!$pv) fail(409, 'Nothing on this record is waiting for review.', 'transition');
  $ver = (int) $pv['version'];
  if ($out === 'approved') {
    q("UPDATE archive_versions SET status='superseded' WHERE record_id=? AND status='approved'", [(int) $id]);
    q("UPDATE archive_versions SET status='approved', approved_by=?, approved_at=? WHERE id=?", [(int) $u['id'], now(), (int) $pv['id']]);
    q("UPDATE archive_records SET status='approved', current_version=?, approved_by=?, approved_at=?, updated_at=? WHERE id=?", [$ver, (int) $u['id'], now(), now(), (int) $id]);
  } else {
    q("UPDATE archive_versions SET status='returned' WHERE id=?", [(int) $pv['id']]);
    if ($r['status'] === 'in_review') q("UPDATE archive_records SET status='returned', updated_at=? WHERE id=?", [now(), (int) $id]);
  }
  q('INSERT INTO archive_reviews (record_id,version,actor_id,outcome,comment,created_at) VALUES (?,?,?,?,?,?)', [(int) $id, $ver, (int) $u['id'], $out, $c, now()]);
  arch_reindex((int) $id); arch_audit((int) $u['id'], $out, (int) $id, 'v' . $ver);
  $maker = (int) val('SELECT created_by FROM archive_versions WHERE id=?', [(int) $pv['id']]);
  arch_tell([$maker, (int) $r['owner_id']], $out === 'approved' ? 'Archive record approved' : 'Archive record returned for correction', $r['ref'] . ($out === 'approved' ? ' is approved.' : ' needs a correction. Open it to read the note.'), '#/archive/r/' . $id);
  // a verified requirement may be waiting for this record
  if ($out === 'approved') q("UPDATE archive_requirements SET status='submitted' WHERE record_id=? AND status='missing'", [(int) $id]);
  return ['ok' => true, 'record' => arch_shape(arch_get((int) $id))];
});
/** A new version: the approved one stays as it was; the new one goes through review and then replaces it. */
route('POST', '/archive/records/(\d+)/versions', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id);
  $own = (int) $r['created_by'] === (int) $u['id'] || (int) $r['owner_id'] === (int) $u['id'] || ((int) $a['is_head'] === 1 && $a['department'] === $r['department']);
  $draft = in_array($r['status'], ['draft', 'returned'], true);
  if (!$own || !($draft || $r['status'] === 'approved')) fail(403, 'A new version is added by the record\'s owner, the person who filed it, or the head of its department.', 'forbidden');
  if (!$draft && val("SELECT 1 FROM archive_versions WHERE record_id=? AND version>? AND status IN ('draft','in_review','returned')", [(int) $id, (int) $r['current_version']])) fail(409, 'A new version is already waiting. Finish that one first.', 'pending');
  $fid = (int) (body()['file_id'] ?? 0); $f = row('SELECT * FROM doc_files WHERE id=? AND uploaded_by=?', [$fid, (int) $u['id']]); if (!$f) fail(422, 'Upload the new file first.', 'file');
  if (arch_file_record($fid)) fail(409, 'That file is already in the archive.', 'file');
  $notes = mb_substr(trim((string) (body()['notes'] ?? '')), 0, 1000); if (mb_strlen($notes) < 3) fail(422, 'Say what changed in this version.', 'notes');
  if ($draft) {          // a draft simply gets its file replaced as version 1 is not yet the institution's
    $v1 = row('SELECT * FROM archive_versions WHERE record_id=? ORDER BY version DESC LIMIT 1', [(int) $id]);
    q('UPDATE archive_versions SET file_id=?, sha256=?, notes=? WHERE id=?', [$fid, $f['sha256'], $notes, (int) $v1['id']]);
    if ($v1['file_id']) q("UPDATE doc_links SET removed_at=? WHERE owner_type='archive' AND owner_id=? AND file_id=?", [now(), (int) $id, (int) $v1['file_id']]);
    doc_link($fid, 'archive', (int) $id, 'v' . $v1['version'], (int) $u['id'], (int) $v1['version']);
    arch_reindex((int) $id); arch_audit((int) $u['id'], 'file_replaced', (int) $id); return ['ok' => true, 'version' => (int) $v1['version']];
  }
  $n = (int) val('SELECT MAX(version) FROM archive_versions WHERE record_id=?', [(int) $id]) + 1;
  q('INSERT INTO archive_versions (record_id,version,file_id,notes,status,sha256,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)', [(int) $id, $n, $fid, $notes, 'draft', $f['sha256'], (int) $u['id'], now()]);
  doc_link($fid, 'archive', (int) $id, 'v' . $n, (int) $u['id'], $n);
  arch_audit((int) $u['id'], 'version_added', (int) $id, 'v' . $n);
  return ['ok' => true, 'version' => $n];
});
route('POST', '/archive/records/(\d+)/delete', function ($id) {
  $u = require_user(); arch_require($u); $r = arch_get((int) $id);
  if ($r['status'] !== 'draft' || (int) $r['created_by'] !== (int) $u['id'] || val("SELECT 1 FROM archive_reviews WHERE record_id=? AND outcome='submitted'", [(int) $id]))
    fail(403, 'Only a draft that was never sent for review can be deleted, by the person who filed it. Anything else is kept; it can be retired with a reason.', 'forbidden');
  if (empty(body()['confirm'])) fail(422, 'Confirm that you want to delete this draft.', 'confirm');
  q("UPDATE doc_links SET removed_at=? WHERE owner_type='archive' AND owner_id=?", [now(), (int) $id]);
  foreach (['archive_versions', 'archive_links', 'archive_record_people', 'archive_saved'] as $t) q("DELETE FROM $t WHERE record_id=?", [(int) $id]);
  q('DELETE FROM archive_records WHERE id=?', [(int) $id]); arch_audit((int) $u['id'], 'draft_deleted', (int) $id, $r['ref']);
  return ['ok' => true];
});
/** Retire (no permanent deletion): kept, marked retired with the reason, out of lists; not possible under legal hold. */
route('POST', '/archive/records/(\d+)/retire', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id);
  if (!arch_can_view($u, $r, $a) || !(arch_is_admin($u, $a) || (int) $a['is_management'] === 1)) fail(403, 'Retiring a record needs an archive administrator or management.', 'forbidden');
  if ((int) $r['legal_hold'] === 1) fail(409, 'This record is under legal hold and cannot be retired.', 'legal_hold');
  if (!in_array($r['status'], ['approved', 'superseded'], true)) fail(409, 'Only an approved record is retired. A draft is deleted by the person who filed it.', 'transition');
  $why = mb_substr(trim((string) (body()['reason'] ?? '')), 0, 500); if (mb_strlen($why) < 10) fail(422, 'Give the reason for retiring it (the approved retention rule or the decision).', 'reason');
  q("UPDATE archive_records SET status='retired', retired_reason=?, updated_at=? WHERE id=?", [$why, now(), (int) $id]);
  q('INSERT INTO archive_reviews (record_id,version,actor_id,outcome,comment,created_at) VALUES (?,?,?,?,?,?)', [(int) $id, (int) $r['current_version'], (int) $u['id'], 'retired', $why, now()]);
  arch_audit((int) $u['id'], 'retired', (int) $id, $why); return ['ok' => true];
});
route('POST', '/archive/records/(\d+)/hold', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id);
  if (!arch_can_view($u, $r, $a) || !(arch_is_admin($u, $a) || (int) $a['is_management'] === 1)) fail(403, 'Legal hold is set by an archive administrator or management.', 'forbidden');
  $on = !empty(body()['on']); q('UPDATE archive_records SET legal_hold=?, updated_at=? WHERE id=?', [(int) $on, now(), (int) $id]);
  arch_audit((int) $u['id'], $on ? 'legal_hold_on' : 'legal_hold_off', (int) $id); return ['ok' => true];
});
route('POST', '/archive/records/(\d+)/save', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id); if (!arch_can_view($u, $r, $a)) fail(404, 'That record was not found.', 'not_found');
  if (!empty(body()['on'])) q('INSERT IGNORE INTO archive_saved (user_id,record_id,saved_at) VALUES (?,?,?)', [(int) $u['id'], (int) $id, now()]);
  else q('DELETE FROM archive_saved WHERE user_id=? AND record_id=?', [(int) $u['id'], (int) $id]);
  return ['ok' => true];
});
/** Links to other records (by reference), meetings or tasks. One record, linked; no copies. */
route('POST', '/archive/records/(\d+)/links', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id); if (!arch_can_view($u, $r, $a)) fail(404, 'That record was not found.', 'not_found');
  $b = body(); $type = (string) ($b['type'] ?? 'record'); $rel = mb_substr(trim((string) ($b['relation'] ?? 'related')), 0, 40) ?: 'related';
  if (!empty($b['remove'])) { q('DELETE FROM archive_links WHERE record_id=? AND link_type=? AND target_id=?', [(int) $id, $type, (string) ($b['target'] ?? '')]); arch_audit((int) $u['id'], 'link_removed', (int) $id); return ['ok' => true]; }
  if ($type === 'record') { $t = row('SELECT * FROM archive_records WHERE ref=? OR id=?', [trim((string) ($b['target'] ?? '')), (int) ($b['target'] ?? 0)]);
    if (!$t || !arch_can_view($u, $t, $a)) fail(422, 'No record with that reference that you can open.', 'target'); if ((int) $t['id'] === (int) $id) fail(422, 'A record cannot link to itself.', 'target'); $target = (string) $t['id']; }
  elseif ($type === 'meeting') { if (!val('SELECT 1 FROM meetings WHERE id=?', [(int) ($b['target'] ?? 0)])) fail(422, 'No meeting with that number.', 'target'); $target = (string) (int) $b['target']; }
  elseif ($type === 'task') { if (!val('SELECT 1 FROM tasks WHERE id=?', [(int) ($b['target'] ?? 0)])) fail(422, 'No task with that number.', 'target'); $target = (string) (int) $b['target']; }
  else fail(422, 'Link a record, a meeting or a task.', 'type');
  q('INSERT IGNORE INTO archive_links (record_id,link_type,target_id,relation,created_by,created_at) VALUES (?,?,?,?,?,?)', [(int) $id, $type, $target, $rel, (int) $u['id'], now()]);
  if ($type === 'record') q('INSERT IGNORE INTO archive_links (record_id,link_type,target_id,relation,created_by,created_at) VALUES (?,?,?,?,?,?)', [(int) $target, 'record', (string) $id, $rel, (int) $u['id'], now()]);
  arch_audit((int) $u['id'], 'linked', (int) $id, $type . ' ' . $target); return ['ok' => true];
});
/** The people named on a record (for a restricted record, the only people beyond its makers who may open it). */
route('POST', '/archive/records/(\d+)/people', function ($id) {
  $u = require_user(); $a = arch_require($u); $r = arch_get((int) $id);
  $ok = (int) $r['created_by'] === (int) $u['id'] || (int) $r['owner_id'] === (int) $u['id'] || ((int) $a['is_head'] === 1 && $a['department'] === $r['department']) || (int) $a['is_management'] === 1;
  if (!$ok || !arch_can_view($u, $r, $a)) fail(403, 'The people on a record are named by its owner, the person who filed it, the head of its department or management.', 'forbidden');
  $pid = (int) (body()['user_id'] ?? 0);
  if (!empty(body()['remove'])) q('DELETE FROM archive_record_people WHERE record_id=? AND user_id=?', [(int) $id, $pid]);
  else { if (!val("SELECT 1 FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status='active'", [$pid])) fail(422, 'Only HQ staff can be named on an archive record.', 'user_id');
    q('INSERT IGNORE INTO archive_record_people (record_id,user_id,added_by,added_at) VALUES (?,?,?,?)', [(int) $id, $pid, (int) $u['id'], now()]); }
  arch_audit((int) $u['id'], !empty(body()['remove']) ? 'person_removed' : 'person_added', (int) $id, 'user ' . $pid); return ['ok' => true];
});

/** What waits for her: records and new versions she reviews. */
function arch_queue(array $u, array $a): array {
  if (!((int) $a['is_head'] === 1 || (int) $a['is_management'] === 1)) return [];
  $out = [];
  foreach (rows("SELECT r.*, v.version pending_v, v.created_at sent FROM archive_versions v JOIN archive_records r ON r.id=v.record_id WHERE v.status='in_review' AND r.created_by<>? " . ((int) $a['is_management'] === 1 ? '' : 'AND r.department=?') . ' ORDER BY v.created_at LIMIT 200',
    (int) $a['is_management'] === 1 ? [(int) $u['id']] : [(int) $u['id'], $a['department']]) as $r) if (arch_can_review($u, $r, $a)) $out[] = arch_shape($r, false) + ['pending_version' => (int) $r['pending_v'], 'sent' => $r['sent']];
  return $out;
}
route('GET', '/archive/review', function () { $u = require_user(); $a = arch_require($u); return ['items' => arch_queue($u, $a)]; });

/* ---- evidence sets and completeness (handover 7) -------------------------------------------------------------------- */
function arch_set_can(array $u, array $a, array $s, bool $manage = false): bool {
  if ((int) $s['owner_id'] === (int) $u['id'] || (int) $a['is_management'] === 1 || arch_is_admin($u, $a)) return true;
  return (int) $a['is_head'] === 1 && $a['department'] === $s['department'] || (!$manage && $a['department'] === $s['department']);
}
function arch_set_shape(array $s): array {
  $c = []; foreach (rows('SELECT status, COUNT(*) n FROM archive_requirements WHERE set_id=? GROUP BY status', [(int) $s['id']]) as $x) $c[$x['status']] = (int) $x['n'];
  $applicable = array_sum($c) - ($c['na'] ?? 0);
  return ['id' => (int) $s['id'], 'name' => $s['name'], 'template' => $s['template_code'], 'template_name' => ARCH_TEMPLATES[$s['template_code']]['name'] ?? $s['template_code'], 'department' => $s['department'], 'department_name' => ARCH_DEPARTMENTS[$s['department']] ?? '',
    'programme' => $s['programme'], 'edition' => $s['edition'], 'year' => $s['year'] ? (int) $s['year'] : null, 'owner_id' => (int) $s['owner_id'], 'owner' => trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $s['owner_id']])),
    'due_on' => $s['due_on'], 'closed' => $s['closed_at'] !== null, 'counts' => $c, 'applicable' => $applicable,
    'completeness' => $applicable > 0 ? (int) round(100 * ($c['verified'] ?? 0) / $applicable) : null, 'overdue' => $s['due_on'] && $s['due_on'] < gmdate('Y-m-d') && $s['closed_at'] === null && ($c['missing'] ?? 0) + ($c['submitted'] ?? 0) > 0];
}
route('GET', '/archive/sets', function () {
  $u = require_user(); $a = arch_require($u);
  $sets = array_values(array_filter(rows('SELECT * FROM archive_sets ORDER BY closed_at IS NOT NULL, due_on IS NULL, due_on, id DESC LIMIT 300'), fn($s) => arch_set_can($u, $a, $s)));
  return ['items' => array_map('arch_set_shape', $sets)];
});
route('POST', '/archive/sets', function () {
  $u = require_user(); $a = arch_require($u); $b = body();
  if (!((int) $a['is_head'] === 1 || (int) $a['is_management'] === 1 || arch_is_admin($u, $a))) fail(403, 'Evidence sets are opened by a head of department, management or an archive administrator.', 'forbidden');
  $tpl = (string) ($b['template'] ?? ''); if (!isset(ARCH_TEMPLATES[$tpl])) fail(422, 'Choose a template.', 'template');
  $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 190); if (mb_strlen($name) < 3) fail(422, 'Name the set, for example "WIWS 2027 RISE, Abuja".', 'name');
  $dept = (string) ($b['department'] ?? $a['department']); if (!isset(ARCH_DEPARTMENTS[$dept])) fail(422, 'Choose the department.', 'department');
  $prog = strtoupper((string) ($b['programme'] ?? '')); if ($prog !== '' && !isset(ARCH_PROGRAMMES[$prog])) fail(422, 'Choose the programme from the list.', 'programme');
  $owner = (int) ($b['owner_id'] ?? $u['id']); if (!val("SELECT 1 FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status='active'", [$owner])) fail(422, 'The owner must be an HQ staff member.', 'owner_id');
  $due = (string) ($b['due_on'] ?? ''); if ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) fail(422, 'Check the due date.', 'due_on');
  $sid = ins('INSERT INTO archive_sets (name,template_code,department,programme,edition,year,owner_id,due_on,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
    [$name, $tpl, $dept, $prog, mb_substr((string) ($b['edition'] ?? ''), 0, 120), ((int) ($b['year'] ?? 0)) ?: null, $owner, $due ?: null, (int) $u['id'], now()]);
  foreach (ARCH_TEMPLATES[$tpl]['items'] as $i => [$t, $col]) q('INSERT INTO archive_requirements (set_id,seq,title,collection_code) VALUES (?,?,?,?)', [$sid, $i + 1, $t, $col]);
  if ($owner !== (int) $u['id']) arch_tell([$owner], 'Archive evidence set for you', $name . ': the required records are listed in the archive.', '#/archive/sets/' . $sid);
  arch_audit((int) $u['id'], 'set_opened', null, $name); return ['ok' => true, 'id' => $sid];
});
route('GET', '/archive/sets/(\d+)', function ($id) {
  $u = require_user(); $a = arch_require($u); $s = row('SELECT * FROM archive_sets WHERE id=?', [(int) $id]);
  if (!$s || !arch_set_can($u, $a, $s)) fail(404, 'That evidence set was not found.', 'not_found');
  $items = array_map(function ($q) use ($u, $a) { $r = $q['record_id'] ? row('SELECT * FROM archive_records WHERE id=?', [(int) $q['record_id']]) : null; $see = $r && arch_can_view($u, $r, $a);
    return ['id' => (int) $q['id'], 'seq' => (int) $q['seq'], 'title' => $q['title'], 'collection' => $q['collection_code'], 'status' => $q['status'], 'justification' => $q['justification'],
      'record' => $r ? ($see ? ['id' => (int) $r['id'], 'ref' => $r['ref'], 'title' => $r['title'], 'status' => $r['status']] : ['id' => (int) $r['id'], 'ref' => $r['ref'], 'title' => 'A record you cannot open', 'status' => $r['status']]) : null,
      'verified_by' => $q['verified_by'] ? trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $q['verified_by']])) : '', 'verified_at' => $q['verified_at']]; },
    rows('SELECT * FROM archive_requirements WHERE set_id=? ORDER BY seq', [(int) $id]));
  return ['set' => arch_set_shape($s), 'items' => $items, 'can_manage' => arch_set_can($u, $a, $s, true), 'can_verify' => ((int) $a['is_head'] === 1 && $a['department'] === $s['department']) || (int) $a['is_management'] === 1];
});
/** One requirement: link a record, verify it (only an approved record, by a head or management), mark it not applicable with a reason, or reopen. */
route('POST', '/archive/sets/(\d+)/items/(\d+)', function ($id, $qid) {
  $u = require_user(); $a = arch_require($u); $s = row('SELECT * FROM archive_sets WHERE id=?', [(int) $id]); $q = row('SELECT * FROM archive_requirements WHERE id=? AND set_id=?', [(int) $qid, (int) $id]);
  if (!$s || !$q || !arch_set_can($u, $a, $s)) fail(404, 'That item was not found.', 'not_found');
  $act = (string) (body()['action'] ?? ''); $verifier = ((int) $a['is_head'] === 1 && $a['department'] === $s['department']) || (int) $a['is_management'] === 1;
  if ($act === 'link') {
    $r = row('SELECT * FROM archive_records WHERE ref=? OR id=?', [trim((string) (body()['record'] ?? '')), (int) (body()['record'] ?? 0)]);
    if (!$r || !arch_can_view($u, $r, $a)) fail(422, 'No record with that reference that you can open.', 'record');
    if ($r['status'] === 'retired') fail(422, 'That record is retired.', 'record');
    q('UPDATE archive_requirements SET record_id=?, status=?, justification=?, verified_by=NULL, verified_at=NULL WHERE id=?', [(int) $r['id'], $r['status'] === 'approved' ? 'submitted' : 'missing', '', (int) $qid]);
  } elseif ($act === 'verify') {
    if (!$verifier) fail(403, 'Requirements are verified by the head of the department or management.', 'forbidden');
    $r = $q['record_id'] ? row('SELECT * FROM archive_records WHERE id=?', [(int) $q['record_id']]) : null;
    if (!$r || $r['status'] !== 'approved') fail(409, 'Only an approved record verifies a requirement. A file on its own is not enough.', 'not_approved');
    q("UPDATE archive_requirements SET status='verified', verified_by=?, verified_at=? WHERE id=?", [(int) $u['id'], now(), (int) $qid]);
  } elseif ($act === 'na') {
    if (!$verifier) fail(403, 'Only the head of the department or management may mark an item not applicable.', 'forbidden');
    $why = mb_substr(trim((string) (body()['justification'] ?? '')), 0, 1000); if (mb_strlen($why) < 10) fail(422, 'Say why this item does not apply. The reason is kept.', 'justification');
    q("UPDATE archive_requirements SET status='na', justification=?, record_id=NULL, verified_by=?, verified_at=? WHERE id=?", [$why, (int) $u['id'], now(), (int) $qid]);
  } elseif ($act === 'reopen') {
    if (!$verifier) fail(403, 'Only the head of the department or management may reopen an item.', 'forbidden');
    q("UPDATE archive_requirements SET status=IF(record_id IS NULL,'missing','submitted'), verified_by=NULL, verified_at=NULL, justification='' WHERE id=?", [(int) $qid]);
  } else fail(422, 'Choose what to do.', 'action');
  arch_audit((int) $u['id'], 'requirement_' . $act, $q['record_id'] ? (int) $q['record_id'] : null, $s['name'] . ' · ' . $q['title']);
  return ['ok' => true, 'set' => arch_set_shape(row('SELECT * FROM archive_sets WHERE id=?', [(int) $id]))];
});

/** The management dashboard: verified completeness, missing records, overdue evidence, approval backlog; numbers only for what she may see. */
route('GET', '/archive/dashboard', function () {
  $u = require_user(); $a = arch_require($u); [$w, $p] = arch_visible_sql($u, $a);
  $byStatus = []; foreach (rows("SELECT r.status, COUNT(*) n FROM archive_records r WHERE $w GROUP BY r.status", $p) as $x) $byStatus[$x['status']] = (int) $x['n'];
  $byDept = rows("SELECT r.department, COUNT(*) n, SUM(r.status='approved') approved, SUM(r.status='in_review') review FROM archive_records r WHERE r.status<>'retired' AND $w GROUP BY r.department ORDER BY n DESC", $p);
  $byPillar = rows("SELECT c.pillar, COUNT(*) n FROM archive_records r JOIN archive_collections c ON c.code=r.collection_code WHERE r.status<>'retired' AND $w GROUP BY c.pillar", $p);
  $sets = array_map('arch_set_shape', array_values(array_filter(rows('SELECT * FROM archive_sets WHERE closed_at IS NULL'), fn($s) => arch_set_can($u, $a, $s))));
  $req = ['applicable' => 0, 'verified' => 0, 'missing' => 0, 'submitted' => 0]; foreach ($sets as $s) { $req['applicable'] += $s['applicable']; $req['verified'] += $s['counts']['verified'] ?? 0; $req['missing'] += $s['counts']['missing'] ?? 0; $req['submitted'] += $s['counts']['submitted'] ?? 0; }
  $deptSets = []; foreach ($sets as $s) { $d = $s['department']; $deptSets[$d] = $deptSets[$d] ?? ['department' => $d, 'name' => $s['department_name'], 'applicable' => 0, 'verified' => 0]; $deptSets[$d]['applicable'] += $s['applicable']; $deptSets[$d]['verified'] += $s['counts']['verified'] ?? 0; }
  foreach ($deptSets as &$d) $d['completeness'] = $d['applicable'] ? (int) round(100 * $d['verified'] / $d['applicable']) : null; unset($d);
  $unverified = (int) val("SELECT COUNT(*) FROM archive_records r WHERE r.verified=0 AND r.status<>'retired' AND $w", $p);
  $classified = (int) val("SELECT COUNT(*) FROM archive_records r WHERE r.subcollection_id IS NOT NULL AND r.status<>'retired' AND $w", $p);
  $total = (int) val("SELECT COUNT(*) FROM archive_records r WHERE r.status<>'retired' AND $w", $p);
  $since = gmdate('Y-m-d', time() - 180 * 86400);
  $trend = rows("SELECT DATE_FORMAT(r.created_at,'%Y-%m') m, COUNT(*) n, SUM(r.status='approved') approved FROM archive_records r WHERE r.created_at>=? AND $w GROUP BY m ORDER BY m", array_merge([$since], $p));
  return ['by_status' => (object) $byStatus, 'by_department' => array_map(fn($x) => ['department' => $x['department'], 'name' => ARCH_DEPARTMENTS[$x['department']] ?? $x['department'], 'n' => (int) $x['n'], 'approved' => (int) $x['approved'], 'review' => (int) $x['review']], $byDept),
    'by_pillar' => array_map(fn($x) => ['pillar' => (int) $x['pillar'], 'name' => ARCH_PILLARS[(int) $x['pillar']] ?? '', 'n' => (int) $x['n']], $byPillar),
    'requirements' => $req + ['completeness' => $req['applicable'] ? (int) round(100 * $req['verified'] / $req['applicable']) : null], 'departments_completeness' => array_values($deptSets),
    'sets' => $sets, 'overdue' => array_values(array_filter($sets, fn($s) => $s['overdue'])), 'pending_reviews' => count(arch_queue($u, $a)), 'unverified' => $unverified,
    'subcollection_share' => $total ? (int) round(100 * $classified / $total) : null, 'total' => $total, 'trend' => $trend, 'scope' => (int) $a['is_management'] === 1 ? 'management' : 'department'];
});

/* ---- administration: access, subcollections, the register and the audit trail ------------------------------------- */
function arch_require_admin(array $u): array { $a = arch_require($u); if (!arch_is_admin($u, $a)) fail(403, 'Archive administration is for archive administrators and super administrators.', 'forbidden'); return $a; }
route('GET', '/archive/admin', function () {
  $u = require_user(); arch_require_admin($u);
  $staff = array_map(fn($s) => ['id' => (int) $s['id'], 'name' => trim($s['first_name'] . ' ' . $s['last_name']), 'email' => $s['email'], 'role' => $s['role'], 'designation' => (string) $s['designation'],
    'access' => $s['granted_at'] && !$s['revoked_at'] ? ['department' => $s['department'], 'is_head' => (int) $s['is_head'] === 1, 'is_admin' => (int) $s['is_admin'] === 1, 'is_management' => (int) $s['is_management'] === 1, 'specialists' => array_values(array_filter(explode(',', (string) $s['specialist']))), 'granted_at' => $s['granted_at']] : null],
    rows("SELECT u.id, u.first_name, u.last_name, u.email, u.role, u.designation, a.department, a.is_head, a.is_admin, a.is_management, a.specialist, a.granted_at, a.revoked_at FROM users u LEFT JOIN archive_access a ON a.user_id=u.id WHERE u.role IN ('hq_admin','super_admin') AND u.status='active' ORDER BY u.first_name, u.last_name"));
  $audit = rows("SELECT al.action, al.detail, al.created_at, al.record_id, r.ref, CONCAT(u.first_name,' ',u.last_name) who FROM archive_audit al LEFT JOIN users u ON u.id=al.actor_id LEFT JOIN archive_records r ON r.id=al.record_id ORDER BY al.id DESC LIMIT 150");
  $captures = rows("SELECT action, detail, created_at FROM archive_audit WHERE action IN ('captured','capture_failed') ORDER BY id DESC LIMIT 40");
  $register = array_map(fn($r) => arch_shape($r, false), rows('SELECT * FROM archive_records ORDER BY id DESC LIMIT 200'));
  return ['staff' => $staff, 'audit' => $audit, 'captures' => $captures, 'register' => $register, 'counts' => ['records' => (int) val('SELECT COUNT(*) FROM archive_records'), 'retired' => (int) val("SELECT COUNT(*) FROM archive_records WHERE status='retired'"), 'held' => (int) val('SELECT COUNT(*) FROM archive_records WHERE legal_hold=1')],
    'is_super' => $u['role'] === 'super_admin'] + arch_lists();
});
/** Give, change or revoke a staff member's archive access. Management, specialist areas and administration are given by a super administrator. */
route('POST', '/archive/admin/access', function () {
  $u = require_user(); $a = arch_require_admin($u); $b = body(); $tid = (int) ($b['user_id'] ?? 0);
  $t = row("SELECT * FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status='active'", [$tid]); if (!$t) fail(422, 'Archive access is only for active HQ staff logins.', 'user_id');
  $old = row('SELECT * FROM archive_access WHERE user_id=?', [$tid]);
  if (!empty($b['revoke'])) { q('UPDATE archive_access SET revoked_at=? WHERE user_id=?', [now(), $tid]); arch_audit((int) $u['id'], 'access_revoked', null, 'user ' . $tid); return ['ok' => true]; }
  $dept = (string) ($b['department'] ?? ''); if (!isset(ARCH_DEPARTMENTS[$dept])) fail(422, 'Choose the staff member\'s department.', 'department');
  $spec = array_values(array_intersect(array_keys(ARCH_SPECIALIST), (array) ($b['specialists'] ?? [])));
  $mgmt = !empty($b['is_management']); $adm = !empty($b['is_admin']); $head = !empty($b['is_head']);
  if ($u['role'] !== 'super_admin') {          // an archive administrator may place people in departments, but not raise access
    $was = $old && !$old['revoked_at'] ? $old : ['is_management' => 0, 'is_admin' => 0, 'specialist' => '', 'is_head' => 0];
    $wasSpec = array_values(array_filter(explode(',', (string) $was['specialist'])));
    if (($mgmt && !(int) $was['is_management']) || ($adm && !(int) $was['is_admin']) || array_diff($spec, $wasSpec) || ($head && !(int) $was['is_head'])) fail(403, 'Management, head of department, specialist areas and administration are given by a super administrator.', 'forbidden');
  }
  q('INSERT INTO archive_access (user_id,department,is_head,is_admin,is_management,specialist,granted_by,granted_at,revoked_at) VALUES (?,?,?,?,?,?,?,?,NULL)
     ON DUPLICATE KEY UPDATE department=VALUES(department), is_head=VALUES(is_head), is_admin=VALUES(is_admin), is_management=VALUES(is_management), specialist=VALUES(specialist), granted_by=VALUES(granted_by), granted_at=VALUES(granted_at), revoked_at=NULL',
    [$tid, $dept, (int) $head, (int) $adm, (int) $mgmt, implode(',', $spec), (int) $u['id'], now()]);
  arch_audit((int) $u['id'], 'access_set', null, 'user ' . $tid . ': ' . $dept . ($head ? ', head' : '') . ($mgmt ? ', management' : '') . ($adm ? ', admin' : '') . ($spec ? ', ' . implode('+', $spec) : ''));
  if ($tid !== (int) $u['id']) notify($tid, 'archive', 'You now have access to the WODDI archive', 'Department: ' . ARCH_DEPARTMENTS[$dept] . '. Open Archive in the menu.', '#/archive');
  return ['ok' => true];
});
route('POST', '/archive/admin/subcollections', function () {
  $u = require_user(); arch_require_admin($u); $b = body();
  if (!empty($b['id'])) { $s = row('SELECT * FROM archive_subcollections WHERE id=?', [(int) $b['id']]); if (!$s) fail(404, 'Not found.', 'not_found');
    $name = mb_substr(trim((string) ($b['name'] ?? $s['name'])), 0, 190);
    q('UPDATE archive_subcollections SET name=?, active=? WHERE id=?', [$name, isset($b['active']) ? (int) (bool) $b['active'] : (int) $s['active'], (int) $b['id']]);
    arch_audit((int) $u['id'], 'subcollection_changed', null, $s['collection_code'] . ' ' . $name); return ['ok' => true]; }
  $code = (string) ($b['collection'] ?? ''); if (!val('SELECT 1 FROM archive_collections WHERE code=?', [$code])) fail(422, 'Choose the collection.', 'collection');
  $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 190); if (mb_strlen($name) < 2) fail(422, 'Name the subcollection.', 'name');
  if (val('SELECT 1 FROM archive_subcollections WHERE collection_code=? AND name=?', [$code, $name])) fail(409, 'That subcollection already exists.', 'name');
  $id = ins('INSERT INTO archive_subcollections (collection_code,name,sort,created_by,created_at) VALUES (?,?,?,?,?)', [$code, $name, (int) val('SELECT COALESCE(MAX(sort),0)+1 FROM archive_subcollections WHERE collection_code=?', [$code]), (int) $u['id'], now()]);
  arch_audit((int) $u['id'], 'subcollection_added', null, $code . ' ' . $name); return ['ok' => true, 'id' => $id];
});
/** HQ staff a record can be shared with or owned by (names only). */
route('GET', '/archive/staff', function () {
  $u = require_user(); arch_require($u);
  return ['items' => array_map(fn($s) => ['id' => (int) $s['id'], 'name' => trim($s['first_name'] . ' ' . $s['last_name']), 'designation' => (string) $s['designation']], rows("SELECT id, first_name, last_name, designation FROM users WHERE role IN ('hq_admin','super_admin') AND status='active' ORDER BY first_name, last_name"))];
});
