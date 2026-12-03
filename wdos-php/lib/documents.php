<?php
declare(strict_types=1);
/* v109.61 routes: the WDOS documents archive. HQ dashboard only: every route needs an HQ login (and, for an HQ admin whose
 * login lists its areas, the "documents" area). Functions: documents_fns.php. */

function docs_hq(): array { $u = require_hq(); return $u; }
function docs_shape(array $d, array $folders = []): array {
  return ['id' => (int) $d['id'], 'kind' => $d['kind'], 'name' => $d['name'], 'mime' => $d['mime'], 'size' => (int) $d['size'], 'section' => $d['section'], 'section_name' => DOCS_SECTIONS[$d['section']] ?? $d['section'],
    'network' => $d['network'], 'country' => $d['country_code'], 'year' => (int) $d['year'], 'month' => (int) $d['month'], 'context' => $d['context'], 'context_url' => $d['context_url'],
    'owner' => $d['owner_name'], 'created_at' => $d['created_at'], 'url' => '/api/hq/documents/items/' . $d['id'] . '/file', 'folders' => $folders[(int) $d['id']] ?? [],
    'version' => (int) ($d['version'] ?? 1), 'approval' => (string) ($d['approval'] ?? 'draft'), 'retention_until' => $d['retention_until'] ?? null, 'published' => !empty($d['library_item_id']) && (bool) val('SELECT 1 FROM library_items WHERE id=? AND archived=0', [(int) $d['library_item_id']])];
}

/** The folder tree: where each document came from, then network, year and month; and the folders HQ made. */
route('GET', '/hq/documents/tree', function () {
  docs_hq(); docs_sync(150, 12);
  $tree = [];
  foreach (rows('SELECT section, network, year, month, COUNT(*) n FROM docs_items GROUP BY section, network, year, month ORDER BY section, network, year DESC, month DESC') as $r) {
    $s = $r['section']; $nw = $r['network'] !== '' ? $r['network'] : 'Both networks or HQ';
    $tree[$s] = $tree[$s] ?? ['key' => $s, 'name' => DOCS_SECTIONS[$s] ?? $s, 'n' => 0, 'networks' => []];
    $tree[$s]['n'] += (int) $r['n'];
    $tree[$s]['networks'][$nw] = $tree[$s]['networks'][$nw] ?? ['key' => $r['network'], 'name' => $nw, 'n' => 0, 'years' => []];
    $tree[$s]['networks'][$nw]['n'] += (int) $r['n'];
    $yr = (int) $r['year']; $tree[$s]['networks'][$nw]['years'][$yr] = $tree[$s]['networks'][$nw]['years'][$yr] ?? ['year' => $yr, 'n' => 0, 'months' => []];
    $tree[$s]['networks'][$nw]['years'][$yr]['n'] += (int) $r['n'];
    $tree[$s]['networks'][$nw]['years'][$yr]['months'][] = ['month' => (int) $r['month'], 'n' => (int) $r['n']];
  }
  $sections = [];
  foreach (array_keys(DOCS_SECTIONS) as $k) if (isset($tree[$k])) { $t = $tree[$k];
    $t['networks'] = array_values(array_map(function ($n) { $n['years'] = array_values($n['years']); return $n; }, $t['networks'])); $sections[] = $t; }
  $folders = array_map(fn($f) => ['id' => (int) $f['id'], 'name' => $f['name'], 'parent_id' => $f['parent_id'] ? (int) $f['parent_id'] : null, 'n' => (int) $f['n'], 'by' => $f['by']],
    rows("SELECT f.id, f.name, f.parent_id, CONCAT(u.first_name,' ',u.last_name) `by`, (SELECT COUNT(*) FROM docs_folder_items i WHERE i.folder_id=f.id) n FROM docs_folders f LEFT JOIN users u ON u.id=f.created_by ORDER BY f.name"));
  $countries = array_map(fn($r) => $r['c'], rows("SELECT DISTINCT country_code c FROM docs_items WHERE country_code IS NOT NULL AND country_code<>'' ORDER BY c"));
  return ['sections' => $sections, 'folders' => $folders, 'countries' => $countries, 'types' => array_map(fn($t) => $t[0], DOCS_TYPES), 'section_names' => DOCS_SECTIONS,
    'total' => (int) val('SELECT COUNT(*) FROM docs_items'), 'waiting_to_read' => (int) val('SELECT COUNT(*) FROM docs_items WHERE text_done=0 AND file_id IS NOT NULL')];
});

/** Search and list: words in the name, where it came from, who uploaded it, and the words inside the file. */
route('GET', '/hq/documents', function () {
  $u = docs_hq(); $g = fn($k) => trim((string) ($_GET[$k] ?? ''));
  $w = ['1=1']; $p = [];
  if ($g('section') !== '') { $w[] = 'd.section=?'; $p[] = $g('section'); }
  if (isset($_GET['network'])) { $w[] = 'd.network=?'; $p[] = $g('network') === '_' ? '' : $g('network'); }
  if ($g('year') !== '') { $w[] = 'd.year=?'; $p[] = (int) $g('year'); }
  if ($g('month') !== '') { $w[] = 'd.month=?'; $p[] = (int) $g('month'); }
  if ($g('country') !== '') { $w[] = 'd.country_code=?'; $p[] = strtoupper($g('country')); }
  if ($g('folder') !== '') { $w[] = 'EXISTS (SELECT 1 FROM docs_folder_items i WHERE i.item_id=d.id AND i.folder_id=?)'; $p[] = (int) $g('folder'); }
  if ($g('from') !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $g('from'))) { $w[] = 'd.created_at>=?'; $p[] = $g('from') . ' 00:00:00'; }
  if ($g('to') !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $g('to'))) { $w[] = 'd.created_at<=?'; $p[] = $g('to') . ' 23:59:59'; }
  if (isset(DOCS_TYPES[$g('type')])) { $or = []; foreach (DOCS_TYPES[$g('type')][1] as $m) { $or[] = 'd.mime LIKE ?'; $p[] = $m; } $w[] = '(' . implode(' OR ', $or) . ')'; }
  $q = mb_substr($g('q'), 0, 160);
  $words = array_slice(array_values(array_filter(preg_split('/\s+/u', $q) ?: [], fn($x) => mb_strlen($x) >= 2)), 0, 8);
  foreach ($words as $wd) { $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $wd) . '%';
    $w[] = '(d.name LIKE ? OR d.context LIKE ? OR d.owner_name LIKE ? OR d.search_text LIKE ?)'; array_push($p, $like, $like, $like, $like); }
  $page = max(0, (int) $g('page')); $where = implode(' AND ', $w);
  $total = (int) val("SELECT COUNT(*) FROM docs_items d WHERE $where", $p);
  $order = $words ? '(d.name LIKE ?) DESC, d.created_at DESC' : 'd.created_at DESC';
  $rows = rows("SELECT d.* FROM docs_items d WHERE $where ORDER BY $order LIMIT 50 OFFSET " . ($page * 50), $words ? array_merge($p, ['%' . $words[0] . '%']) : $p);
  $ids = array_map(fn($r) => (int) $r['id'], $rows); $fol = [];
  if ($ids) foreach (rows('SELECT i.item_id, f.id, f.name FROM docs_folder_items i JOIN docs_folders f ON f.id=i.folder_id WHERE i.item_id IN (' . implode(',', $ids) . ')') as $x) $fol[(int) $x['item_id']][] = ['id' => (int) $x['id'], 'name' => $x['name']];
  $items = array_map(function ($r) use ($words, $fol) { $s = docs_shape($r, $fol);
    if ($words) { $hay = (string) $r['search_text']; $pos = mb_stripos($hay, $words[0]); if ($pos !== false) $s['snippet'] = '… ' . mb_substr($hay, max(0, $pos - 70), 200) . ' …'; }
    return $s; }, $rows);
  if ($q !== '') log_activity((int) $u['id'], null, 'documents_searched', mb_substr($q, 0, 160));
  return ['items' => $items, 'total' => $total, 'page' => $page];
});

/** Open or download one document. HQ only; every opening is logged. */
route('GET', '/hq/documents/items/(\d+)/file', function ($id) {
  $u = docs_hq(); $d = row('SELECT * FROM docs_items WHERE id=?', [(int) $id]); if (!$d) fail(404, 'That document was not found.', 'not_found');
  $dl = !empty($_GET['dl']);
  log_activity((int) $u['id'], $d['owner_id'] ? (int) $d['owner_id'] : null, $dl ? 'document_downloaded' : 'document_opened', $d['name'], 'document', (int) $id);
  if ($d['file_id']) doc_send((int) $d['file_id'], $dl);
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/plain; charset=utf-8'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
  header('Content-Disposition: ' . ($dl ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode((string) $d['name']));
  echo (string) $d['body']; exit;
});

/* ---- folders HQ makes: a document can be in any number of them; removing it from a folder never deletes it ---- */
route('POST', '/hq/documents/folders', function () {
  $u = docs_hq(); $b = body(); $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 120);
  if (mb_strlen($name) < 2) fail(422, 'Give the folder a name.', 'name');
  $parent = !empty($b['parent_id']) ? (int) $b['parent_id'] : null;
  if ($parent && !val('SELECT 1 FROM docs_folders WHERE id=?', [$parent])) fail(422, 'That folder was not found.', 'parent_id');
  if (val('SELECT 1 FROM docs_folders WHERE name=? AND ' . ($parent ? 'parent_id=?' : 'parent_id IS NULL'), $parent ? [$name, $parent] : [$name])) fail(409, 'A folder with that name is already there.', 'name');
  $id = ins('INSERT INTO docs_folders (name,parent_id,created_by,created_at) VALUES (?,?,?,?)', [$name, $parent, (int) $u['id'], now()]);
  log_activity((int) $u['id'], null, 'documents_folder_made', $name); return ['ok' => true, 'id' => $id];
});
route('POST', '/hq/documents/folders/(\d+)', function ($id) {
  $u = docs_hq(); $f = row('SELECT * FROM docs_folders WHERE id=?', [(int) $id]); if (!$f) fail(404, 'That folder was not found.', 'not_found'); $b = body();
  if (!empty($b['delete'])) {
    $kids = []; $todo = [(int) $id]; while ($todo) { $x = array_pop($todo); $kids[] = $x; foreach (rows('SELECT id FROM docs_folders WHERE parent_id=?', [$x]) as $c) $todo[] = (int) $c['id']; }
    $in = implode(',', $kids); q("DELETE FROM docs_folder_items WHERE folder_id IN ($in)"); q("DELETE FROM docs_folders WHERE id IN ($in)");
    log_activity((int) $u['id'], null, 'documents_folder_removed', $f['name']); return ['ok' => true];
  }
  $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 120); if (mb_strlen($name) < 2) fail(422, 'Give the folder a name.', 'name');
  q('UPDATE docs_folders SET name=? WHERE id=?', [$name, (int) $id]); log_activity((int) $u['id'], null, 'documents_folder_renamed', $f['name'] . ' → ' . $name); return ['ok' => true];
});
/** Put documents in a folder (or take them out), or upload a new file straight into it. */
route('POST', '/hq/documents/folders/(\d+)/items', function ($id) {
  $u = docs_hq(); if (!val('SELECT 1 FROM docs_folders WHERE id=?', [(int) $id])) fail(404, 'That folder was not found.', 'not_found'); $b = body();
  if (!empty($b['file_id'])) {          // a new upload by HQ, straight into this folder
    $f = row('SELECT * FROM doc_files WHERE id=? AND uploaded_by=?', [(int) $b['file_id'], (int) $u['id']]); if (!$f) fail(422, 'Upload the file first.', 'file');
    doc_link((int) $f['id'], 'docsarc', (int) $id, 'document', (int) $u['id']); docs_add_file($f);
    q("UPDATE docs_items SET section='hq', network='', context='Uploaded to the archive by HQ', context_url='' WHERE kind='file' AND ref_id=?", [(int) $f['id']]);
    $b['items'] = [(int) val("SELECT id FROM docs_items WHERE kind='file' AND ref_id=?", [(int) $f['id']])];
    // v109.68: a document with the same name already in this folder makes this one its next version
    try { $prev = (int) val("SELECT MAX(d.version) FROM docs_items d JOIN docs_folder_items i ON i.item_id=d.id AND i.folder_id=? WHERE d.name=? AND d.id<>?", [(int) $id, (string) $f['name'], $b['items'][0]]);
      if ($prev) q('UPDATE docs_items SET version=? WHERE id=?', [$prev + 1, $b['items'][0]]); } catch (PDOException $e) { /* migration 061 */ }
  }
  $ids = array_slice(array_map('intval', (array) ($b['items'] ?? [])), 0, 200); if (!$ids) fail(422, 'Choose the documents.', 'items');
  foreach ($ids as $iid) {
    if (!val('SELECT 1 FROM docs_items WHERE id=?', [$iid])) continue;
    if (!empty($b['remove'])) q('DELETE FROM docs_folder_items WHERE folder_id=? AND item_id=?', [(int) $id, $iid]);
    else q('INSERT IGNORE INTO docs_folder_items (folder_id,item_id,added_by,added_at) VALUES (?,?,?,?)', [(int) $id, $iid, (int) $u['id'], now()]);
  }
  return ['ok' => true];
});
