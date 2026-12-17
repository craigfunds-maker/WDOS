<?php
declare(strict_types=1);
/* v109.61: the WDOS documents archive, for the HQ dashboard only. Every file that passes through WDOS is filed here by
 * itself, in folders by where it came from, its network and its date, and the words inside it are made searchable.
 * Routes: documents.php. Tables: migrations/057_documents_archive.sql. */

const DOCS_SECTIONS = [
  'reports' => 'Reports', 'tasks' => 'Tasks', 'meetings' => 'Meetings', 'minutes' => 'Meeting minutes', 'chats' => 'Leadership chats',
  'sent' => 'Sent to leaders', 'activation' => 'Activation evidence', 'library' => 'Library', 'legacy' => 'Old WDOS files', 'hq' => 'HQ uploads', 'uploads' => 'Other uploads',
];
const DOCS_TYPES = [
  'pdf' => ['PDF', ['application/pdf']],
  'word' => ['Word', ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/msword']],
  'excel' => ['Excel and CSV', ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel', 'text/csv']],
  'slides' => ['PowerPoint', ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.ms-powerpoint']],
  'image' => ['Pictures', ['image/%']], 'video' => ['Video', ['video/%']], 'audio' => ['Audio', ['audio/%']], 'text' => ['Text', ['text/plain']],
];

function docs_name(?int $uid): string { if (!$uid) return ''; $p = row('SELECT first_name, last_name FROM users WHERE id=?', [$uid]); return $p ? trim($p['first_name'] . ' ' . $p['last_name']) : ''; }
function docs_ym(string $when): array { $t = strtotime($when) ?: time(); return [(int) gmdate('Y', $t), (int) gmdate('n', $t)]; }

/** Where a file came from: the first thing in WDOS it was attached to. */
function docs_classify(array $f): array {
  $up = row('SELECT network, country_code FROM users WHERE id=?', [(int) $f['uploaded_by']]) ?: [];
  $o = ['section' => 'uploads', 'network' => (string) ($up['network'] ?? ''), 'context' => '', 'url' => ''];
  foreach (rows("SELECT owner_type, owner_id, role FROM doc_links WHERE file_id=? AND owner_type<>'archive' ORDER BY created_at", [(int) $f['id']]) as $l) {
    $id = (int) $l['owner_id'];
    if ($l['owner_type'] === 'report') { $r = row('SELECT report_no, unit_label, network FROM report_instances WHERE id=?', [$id]);
      return ['section' => 'reports', 'network' => $r ? (string) $r['network'] : $o['network'], 'context' => $r ? trim('Report ' . $r['report_no'] . ' · ' . $r['unit_label'], ' ·') : 'Report', 'url' => '#/reporting/r/' . $id]; }
    if ($l['owner_type'] === 'task') { $t = row('SELECT title FROM tasks WHERE id=?', [$id]); return ['section' => 'tasks', 'network' => $o['network'], 'context' => 'Task: ' . ($t['title'] ?? '#' . $id), 'url' => '#/tasks/' . $id]; }
    if (in_array($l['owner_type'], ['meeting', 'smeeting'], true)) { $m = row('SELECT title, network FROM meetings WHERE id=?', [$id]);
      $what = $l['role'] === 'agenda' ? 'Agenda' : ($l['owner_type'] === 'smeeting' ? 'Slides' : ($l['role'] === 'flier' ? 'Flier' : 'Document'));
      return ['section' => 'meetings', 'network' => $m && $m['network'] !== 'ALL' ? (string) $m['network'] : '', 'context' => $what . ' · Meeting: ' . ($m['title'] ?? '#' . $id), 'url' => '#/meetings/' . $id]; }
    if ($l['owner_type'] === 'room') { $m = row('SELECT room_net, room_place, title FROM room_msgs WHERE id=?', [$id]);
      return ['section' => 'chats', 'network' => (string) ($m['room_net'] ?? $o['network']), 'context' => 'Leadership chat' . ($m && $m['title'] !== '' ? ': ' . $m['title'] : ''), 'url' => '#/rooms']; }
    if ($l['owner_type'] === 'announcement') { $a = row('SELECT title, audience_network FROM announcements WHERE id=?', [$id]);      // v109.120: files sent to leaders have their own folder
      return ['section' => 'sent', 'network' => $a ? (string) $a['audience_network'] : '', 'context' => 'Sent to leaders: ' . ($a['title'] ?? '#' . $id), 'url' => '#/hq/leader-docs']; }
    if ($l['owner_type'] === 'docsarc') return ['section' => 'hq', 'network' => '', 'context' => 'Uploaded to the archive by HQ', 'url' => ''];
  }
  try { if ($a = row("SELECT activation_id, task_key FROM activation_tasks WHERE FIND_IN_SET(?, files) LIMIT 1", [(string) $f['id']]))
    return ['section' => 'activation', 'network' => $o['network'], 'context' => 'Activation evidence · ' . str_replace('_', ' ', (string) $a['task_key']), 'url' => '']; } catch (PDOException $e) { }
  try { if ($g = row('SELECT bucket, path FROM legacy_files WHERE file_id=? LIMIT 1', [(int) $f['id']]))
    return ['section' => 'legacy', 'network' => $o['network'], 'context' => 'Old WDOS: ' . $g['bucket'] . '/' . dirname((string) $g['path']), 'url' => '']; } catch (PDOException $e) { }
  return $o;
}

/** A copy of bytes in the file store, for originals that can be deleted (library files). */
function docs_copy_bytes(string $name, string $mime, string $bin, int $by): int {
  $chunk = defined('DOC_CHUNK') ? DOC_CHUNK : 524288; $n = (int) ceil(strlen($bin) / $chunk);
  $id = ins('INSERT INTO doc_files (name,mime,size,sha256,chunks,uploaded_by,created_at) VALUES (?,?,?,?,?,?,?)', [mb_substr($name, 0, 190), $mime, strlen($bin), hash('sha256', $bin), $n, $by, now()]);
  $st = db()->prepare('INSERT INTO doc_chunks (file_id,seq,bytes) VALUES (?,?,?)');
  for ($i = 0; $i < $n; $i++) { $st->bindValue(1, $id, PDO::PARAM_INT); $st->bindValue(2, $i, PDO::PARAM_INT); $st->bindValue(3, substr($bin, $i * $chunk, $chunk), PDO::PARAM_LOB); $st->execute(); }
  return $id;
}

function docs_add_file(array $f): void {
  $c = docs_classify($f); [$y, $m] = docs_ym((string) $f['created_at']);
  $cc = val('SELECT country_code FROM users WHERE id=?', [(int) $f['uploaded_by']]);
  q('INSERT IGNORE INTO docs_items (kind,ref_id,file_id,section,network,country_code,year,month,name,mime,size,context,context_url,owner_id,owner_name,created_at,indexed_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    ['file', (int) $f['id'], (int) $f['id'], $c['section'], $c['network'], $cc ?: null, $y, $m, $f['name'], $f['mime'], (int) $f['size'], mb_substr($c['context'], 0, 255), $c['url'], (int) $f['uploaded_by'], docs_name((int) $f['uploaded_by']), $f['created_at'], now()]);
}
/** Keep a library file before it can be deleted. */
function docs_keep_library(int $libId): void {
  if (val("SELECT 1 FROM docs_items WHERE kind='library' AND ref_id=?", [$libId])) return;
  $l = row('SELECT * FROM library_items WHERE id=? AND bytes IS NOT NULL', [$libId]); if (!$l) return;
  $fid = docs_copy_bytes((string) ($l['file_name'] ?: $l['title']), (string) ($l['mime'] ?: 'application/octet-stream'), (string) $l['bytes'], (int) ($l['created_by'] ?? 0));
  [$y, $m] = docs_ym((string) $l['created_at']);
  q('INSERT IGNORE INTO docs_items (kind,ref_id,file_id,section,network,year,month,name,mime,size,context,context_url,owner_id,owner_name,created_at,indexed_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    ['library', $libId, $fid, 'library', '', $y, $m, (string) ($l['file_name'] ?: $l['title']), (string) $l['mime'], strlen((string) $l['bytes']), mb_substr('Library: ' . $l['title'] . ' · ' . $l['category'], 0, 255), '#/library', $l['created_by'] ? (int) $l['created_by'] : null, docs_name($l['created_by'] ? (int) $l['created_by'] : null), $l['created_at'], now()]);
}
/** Keep a meeting's minutes as text (a meeting can be deleted). Updated if the minutes change. */
function docs_keep_minutes(int $mid): void {
  $mt = row("SELECT id, title, network, minutes, closed_at, starts_at, host_id FROM meetings WHERE id=? AND minutes IS NOT NULL AND TRIM(minutes)<>''", [$mid]); if (!$mt) return;
  $have = row("SELECT id, body FROM docs_items WHERE kind='minutes' AND ref_id=?", [$mid]);
  if ($have) { if ($have['body'] !== $mt['minutes']) q('UPDATE docs_items SET body=?, search_text=?, size=?, indexed_at=? WHERE id=?', [$mt['minutes'], $mt['minutes'], strlen((string) $mt['minutes']), now(), (int) $have['id']]); return; }
  [$y, $m] = docs_ym((string) $mt['starts_at']); $by = (int) $mt['host_id'];
  q('INSERT IGNORE INTO docs_items (kind,ref_id,section,network,year,month,name,mime,size,context,context_url,owner_id,owner_name,body,search_text,text_done,created_at,indexed_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)',
    ['minutes', $mid, 'minutes', $mt['network'] !== 'ALL' ? (string) $mt['network'] : '', $y, $m, mb_substr('Minutes - ' . $mt['title'] . ' - ' . substr((string) $mt['starts_at'], 0, 10) . '.txt', 0, 190), 'text/plain', strlen((string) $mt['minutes']),
     mb_substr('Meeting: ' . $mt['title'], 0, 255), '#/meetings/' . $mid, $by, docs_name($by), $mt['minutes'], $mt['minutes'], $mt['closed_at'] ?: $mt['starts_at'], now()]);
}

/** The words inside a stored file, for search. */
function docs_extract(string $bin, string $mime): string {
  $t = '';
  try {
    if (in_array($mime, ['text/csv', 'text/plain'], true)) $t = $bin;
    elseif (str_contains($mime, 'openxmlformats') && class_exists('ZipArchive')) {
      $tmp = tempnam(sys_get_temp_dir(), 'dax'); file_put_contents($tmp, $bin); $z = new ZipArchive();
      if ($z->open($tmp) === true) {
        for ($i = 0; $i < $z->numFiles && strlen($t) < 400000; $i++) { $n = (string) $z->getNameIndex($i);
          if (preg_match('#^(word/document|word/header\d*|word/footer\d*|xl/sharedStrings|ppt/slides/slide\d+)\.xml$#', $n)) $t .= ' ' . strip_tags(str_replace(['</w:p>', '</a:p>', '</si>'], "\n", (string) $z->getFromIndex($i))); }
        $z->close();
      }
      @unlink($tmp);
    } elseif ($mime === 'application/pdf') {
      if (preg_match_all('#stream\r?\n(.*?)\r?\nendstream#s', $bin, $mm)) foreach ($mm[1] as $s) {
        $d = @gzuncompress($s); if ($d === false) $d = @gzinflate($s); if ($d === false) $d = $s;
        if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)\s*T[Jj]|\[(.*?)\]\s*TJ/s', $d, $ops)) foreach ($ops[0] as $op)
          if (preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)/s', $op, $pp)) $t .= ' ' . implode('', array_map(fn($x) => stripcslashes($x), $pp[1]));
        if (strlen($t) > 400000) break;
      }
    }
  } catch (Throwable $e) { return ''; }
  $t = html_entity_decode((string) @mb_convert_encoding($t, 'UTF-8', 'UTF-8'), ENT_QUOTES | ENT_XML1, 'UTF-8');
  $t = preg_replace('/[^\P{C}\n]+/u', ' ', $t) ?? '';
  return trim(mb_substr(preg_replace('/\s+/u', ' ', $t) ?? '', 0, 200000));
}

/** Files everything new. Safe to run any number of times; each run does a bounded amount of work. */
function docs_sync(int $limit = 300, int $textLimit = 25): array {
  $n = ['files' => 0, 'refiled' => 0, 'library' => 0, 'minutes' => 0, 'read' => 0];
  try {
    foreach (rows('SELECT f.* FROM doc_files f LEFT JOIN docs_items d ON d.kind=\'file\' AND d.ref_id=f.id WHERE d.id IS NULL AND NOT EXISTS (SELECT 1 FROM docs_items x WHERE x.kind=\'library\' AND x.file_id=f.id) ORDER BY f.id LIMIT ' . (int) $limit) as $f) { docs_add_file($f); $n['files']++; }
    // a file uploaded first and attached a moment later: file it where it was attached
    foreach (rows("SELECT d.id, f.* FROM docs_items d JOIN doc_files f ON f.id=d.file_id WHERE d.kind='file' AND d.section='uploads' AND EXISTS (SELECT 1 FROM doc_links l WHERE l.file_id=d.file_id AND l.owner_type<>'archive') LIMIT 200") as $r) {
      $c = docs_classify($r); if ($c['section'] === 'uploads') continue;
      q('UPDATE docs_items SET section=?, network=?, context=?, context_url=?, indexed_at=? WHERE kind=\'file\' AND ref_id=?', [$c['section'], $c['network'], mb_substr($c['context'], 0, 255), $c['url'], now(), (int) $r['id']]); $n['refiled']++;
    }
    foreach (rows("SELECT l.id FROM library_items l WHERE l.bytes IS NOT NULL AND NOT EXISTS (SELECT 1 FROM docs_items d WHERE d.kind='library' AND d.ref_id=l.id) LIMIT 50") as $l) { docs_keep_library((int) $l['id']); $n['library']++; }
    foreach (rows("SELECT m.id FROM meetings m LEFT JOIN docs_items d ON d.kind='minutes' AND d.ref_id=m.id WHERE m.minutes IS NOT NULL AND TRIM(m.minutes)<>'' AND (d.id IS NULL OR (m.closed_at IS NOT NULL AND m.closed_at > d.indexed_at)) LIMIT 100") as $m) { docs_keep_minutes((int) $m['id']); $n['minutes']++; }
    $t0 = microtime(true);
    foreach (rows("SELECT id, file_id, mime, size FROM docs_items WHERE text_done=0 AND file_id IS NOT NULL ORDER BY id LIMIT " . (int) $textLimit) as $d) {
      $txt = ''; if ((int) $d['size'] <= 10485760 && preg_match('#^(application/pdf|text/(plain|csv)|application/vnd\.openxmlformats)#', (string) $d['mime'])) {
        $bin = ''; foreach (rows('SELECT bytes FROM doc_chunks WHERE file_id=? ORDER BY seq', [(int) $d['file_id']]) as $c) $bin .= $c['bytes'];
        $txt = docs_extract($bin, (string) $d['mime']); }
      q('UPDATE docs_items SET search_text=?, text_done=1 WHERE id=?', [$txt, (int) $d['id']]); $n['read']++;
      if (microtime(true) - $t0 > 8) break;
    }
  } catch (PDOException $e) { if (!str_contains($e->getMessage(), 'docs_')) error_log('docs_sync: ' . $e->getMessage()); }
  return $n;
}
/** The timed job: keep the archive up to date. */
function docs_automation(array &$done): void { $r = docs_sync(); if (array_sum($r)) $done[] = 'documents archive: ' . json_encode($r); }
