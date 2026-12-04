<?php
declare(strict_types=1);
/* v109.85 (Azeez, 4 Dec 2026): "the meeting flier and agenda must reach all the volunteer leaders and they must be able to open it inside
 * their WDOS dashboard; the flier, the agenda must be translated based on the language the leaders selected on their dashboard".
 * The flier already is (flier_fns.php). This does the same for the agenda: the words typed in "Agenda" and the words inside each agenda
 * file (Word, PowerPoint, PDF, picture) are read once, put together, and translated into every language WDOS offers. Each leader reads
 * the agenda inside WDOS, on her dashboard and on the meeting page, in her own language, and can open the original file there too.
 * Word and PowerPoint are read here; PDF and pictures by Cloudflare's document reader on the same account as WDOS's AI.
 * Translations are working translations, marked as such; the original is always one tap away. Tables: migrations/064. */

const AG_MAX = 12000;      // characters of agenda translated; a longer agenda is cut with a note, and the original file stays whole

/** The words in a Word or PowerPoint file, read here without any service, kept in their shape: headings, bold words, lists and tables
 *  come out as simple Markdown ("# Heading", "**bold**", "- item", "| a | b |"), which WDOS shows formatted and the AI keeps when it translates.
 *  v109.87 (Azeez, 4 Dec 2026: "not properly arranged/formatted"): before, every table cell came out on a line of its own. */
function ag_office_text(string $bytes, string $mime): string {
  if (!class_exists('ZipArchive')) return '';
  $tmp = tempnam(sys_get_temp_dir(), 'agd'); file_put_contents($tmp, $bytes); $z = new ZipArchive(); $out = '';
  if ($z->open($tmp) === true) {
    if (str_contains($mime, 'presentation')) {
      $parts = array_values(array_filter(array_map(fn($i) => $z->getNameIndex($i), range(0, max(0, $z->numFiles - 1))), fn($n) => preg_match('#^ppt/slides/slide\d+\.xml$#', (string) $n)));
      natsort($parts); $k = 0;
      foreach ($parts as $p) { $x = $z->getFromName($p); if ($x === false) continue; $k++;
        $lines = []; foreach (ag_xml_paras($x, 'a') as $t) if ($t !== '') $lines[] = $t;
        if ($lines) $out .= '## ' . array_shift($lines) . "\n" . implode("\n", array_map(fn($l) => '- ' . $l, $lines)) . "\n\n"; }
    } else { $x = $z->getFromName('word/document.xml'); if ($x !== false) $out = ag_docx_md($x); }
    $z->close();
  }
  @unlink($tmp);
  return trim(preg_replace("/\n{3,}/", "\n\n", $out));
}
/** The text of each paragraph (<w:p> or <a:p>) in a piece of Office XML, with **bold** kept. */
function ag_xml_paras(string $x, string $ns): array {
  $out = [];
  if (!preg_match_all('#<' . $ns . ':p[ >].*?</' . $ns . ':p>|<' . $ns . ':p/>#s', $x, $ps)) return $out;
  foreach ($ps[0] as $p) $out[] = ag_runs($p, $ns);
  return $out;
}
function ag_runs(string $p, string $ns): string {
  $txt = '';
  if (!preg_match_all('#<' . $ns . ':r[ >].*?</' . $ns . ':r>#s', $p, $rs)) return '';
  foreach ($rs[0] as $r) {
    $t = '';
    if (preg_match_all('#<' . $ns . ':t(?:\s[^>]*)?>(.*?)</' . $ns . ':t>|<' . $ns . ':(tab|br)\s*/>#s', $r, $ts, PREG_SET_ORDER))
      foreach ($ts as $m) $t .= (isset($m[2]) && $m[2] !== '') ? ' ' : $m[1];
    $t = html_entity_decode($t, ENT_QUOTES | ENT_XML1, 'UTF-8'); if (trim($t) === '') { $txt .= $t; continue; }
    $bold = $ns === 'w' ? (bool) preg_match('#<w:b(?:\s+w:val="(?:1|true|on)")?\s*/>#', $r) : (bool) preg_match('#\sb="1"#', $r);
    $txt .= $bold ? (preg_match('/^\s/', $t) ? ' ' : '') . '**' . trim($t) . '**' . (preg_match('/\s$/', $t) ? ' ' : '') : $t;
  }
  return trim(preg_replace('/\*\*\s*\*\*/', ' ', $txt));
}
/** Word's body as Markdown: headings, list items, tables as Markdown tables, paragraphs. */
function ag_docx_md(string $x): string {
  $body = preg_match('#<w:body>(.*)</w:body>#s', $x, $m) ? $m[1] : $x; $out = [];
  // walk the top-level paragraphs and tables in order
  preg_match_all('#<w:tbl>.*?</w:tbl>|<w:p[ >].*?</w:p>|<w:p/>#s', $body, $blocks);
  foreach ($blocks[0] as $b) {
    if (str_starts_with($b, '<w:tbl>')) {
      $rows = [];
      preg_match_all('#<w:tr[ >].*?</w:tr>#s', $b, $trs);
      foreach ($trs[0] as $tr) { preg_match_all('#<w:tc>.*?</w:tc>#s', $tr, $tcs); $cells = [];
        foreach ($tcs[0] as $tc) { $cells[] = str_replace('|', '/', trim(implode(' ', array_filter(ag_xml_paras($tc, 'w'), fn($s) => $s !== '')))); }
        if (array_filter($cells, fn($c) => $c !== '')) $rows[] = $cells; }
      if (!$rows) continue;
      $n = max(array_map('count', $rows));
      if ($n === 2 && count($rows) > 1 && !array_filter($rows, fn($r) => mb_strlen($r[0] ?? '') > 40)) {      // a two-column "label | value" table: Label: value lines
        foreach ($rows as $r) $out[] = '**' . trim($r[0], '* ') . ':** ' . ($r[1] ?? ''); $out[] = ''; continue; }
      foreach ($rows as $k => $r) { $r = array_pad($r, $n, ''); if ($k === 0) $r = array_map(fn($c) => trim(preg_replace('/\*\*(.*?)\*\*/', '$1', $c)), $r); $out[] = '| ' . implode(' | ', $r) . ' |'; if ($k === 0) $out[] = '|' . str_repeat(' --- |', $n); }      // header cells show bold anyway
      $out[] = ''; continue;
    }
    $t = ag_runs($b, 'w'); if ($t === '') { $out[] = ''; continue; }
    $style = preg_match('#<w:pStyle w:val="([^"]+)"#', $b, $sm) ? strtolower($sm[1]) : '';
    if (str_contains($style, 'title')) $t = '# ' . trim($t, '* ');
    elseif (preg_match('/heading\s*([1-6])/', $style, $hm)) $t = str_repeat('#', min(3, (int) $hm[1] + 1)) . ' ' . trim($t, '* ');
    elseif (str_contains($b, '<w:numPr>') || str_contains($style, 'list')) $t = '- ' . $t;
    $out[] = $t;
  }
  return implode("\n", $out);
}
/** The words in a PDF or a picture, from Cloudflare's document reader (or the local test stand-in). [text, reason]. */
function ag_cf_text(string $bytes, string $name, string $mime): array {
  $mock = (string) cfg('AI_MOCK_URL', '');
  if ($mock !== '' && preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?(/|$)#', $mock)) { $url = rtrim($mock, '/') . '/tomarkdown'; $auth = []; }
  else {
    $acc = (string) cfg('CF_ACCOUNT_ID', ''); $tok = (string) cfg('CF_API_TOKEN', ''); if ($acc === '' || $tok === '') return ['', 'no_reader'];
    $url = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode($acc) . '/ai/tomarkdown'; $auth = ['Authorization: Bearer ' . $tok];
  }
  $tmp = tempnam(sys_get_temp_dir(), 'agd'); file_put_contents($tmp, $bytes);
  $ch = curl_init($url);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $auth,
    CURLOPT_POSTFIELDS => ['files' => new CURLFile($tmp, $mime, $name), 'conversionOptions' => json_encode(['pdf' => ['metadata' => false]])]]);
  $raw = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); @unlink($tmp);
  $j = json_decode($raw, true); $r = $j['result'][0] ?? null;
  if ($code !== 200 || !is_array($r) || ($r['format'] ?? '') === 'error') return ['', 'HTTP ' . $code . ' ' . mb_substr((string) ($r['error'] ?? $raw), 0, 160)];
  return [trim((string) ($r['data'] ?? '')), ''];
}
/** The words of one uploaded file, read once and kept. '' while not read (or when it holds no words, such as a video). */
function ag_file_text(int $fid, bool $tryNow = true): string {
  $row = row('SELECT body, status, tries FROM doc_texts WHERE file_id=?', [$fid]);
  if ($row && in_array($row['status'], ['done', 'empty', 'none'], true)) return (string) $row['body'];
  if (!$tryNow || ($row && (int) $row['tries'] >= 3)) return '';
  $f = row('SELECT id, name, mime, size FROM doc_files WHERE id=?', [$fid]); if (!$f) return '';
  $mime = (string) $f['mime']; $office = str_contains($mime, 'wordprocessingml') || str_contains($mime, 'presentationml');
  $cf = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true) || str_contains($mime, 'spreadsheetml');
  $plain = str_starts_with($mime, 'text/');
  if (!$office && !$cf && !$plain) { q('REPLACE INTO doc_texts (file_id,body,status,tries,note,updated_at) VALUES (?,?,?,?,?,?)', [$fid, '', 'none', 1, 'This kind of file holds no words to read', now()]); return ''; }
  $bytes = implode('', array_map(fn($r) => (string) $r['bytes'], rows('SELECT bytes FROM doc_chunks WHERE file_id=? ORDER BY seq', [$fid])));
  [$text, $why] = $office ? [ag_office_text($bytes, $mime), ''] : ($plain ? [mb_convert_encoding($bytes, 'UTF-8', 'UTF-8'), ''] : ag_cf_text($bytes, (string) $f['name'], $mime));
  $text = mb_substr(trim((string) $text), 0, 40000);
  if ($text === '' && $why !== '') { q('INSERT INTO doc_texts (file_id,body,status,tries,note,updated_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status), tries=tries+1, note=VALUES(note), updated_at=VALUES(updated_at)', [$fid, '', 'failed', 1, mb_substr($why, 0, 300), now()]); error_log('[wdos agenda] file ' . $fid . ': ' . $why); return ''; }
  q('REPLACE INTO doc_texts (file_id,body,status,tries,note,updated_at) VALUES (?,?,?,?,?,?)', [$fid, $text, $text === '' ? 'empty' : 'done', 1, '', now()]);
  return $text;
}
function ag_nice_name(string $n): string { return trim(preg_replace('/\s+/', ' ', str_replace(['_', '-'], ' ', pathinfo($n, PATHINFO_FILENAME)))); }
function ag_files(int $mid): array {
  try { return rows("SELECT f.id, f.name, f.mime, f.size FROM doc_links l JOIN doc_files f ON f.id=l.file_id WHERE l.owner_type='smeeting' AND l.owner_id=? AND l.role='agenda' AND l.removed_at IS NULL ORDER BY l.created_at, l.file_id", [$mid]); } catch (PDOException $e) { error_log("[wdos agenda] files: " . $e->getMessage()); return []; }
}
/** The whole agenda as written: the typed words, then each file's words under its name. [text, hash, still reading files]. */
function ag_source(array $m, bool $tryNow = false): array {
  $parts = []; $typed = trim((string) ($m['agenda'] ?? '')); if ($typed !== '') $parts[] = $typed; $pending = false;
  foreach (ag_files((int) $m['id']) as $f) {
    $t = ag_file_text((int) $f['id'], $tryNow);
    if ($t === '') { $st = (string) (val('SELECT status FROM doc_texts WHERE file_id=?', [(int) $f['id']]) ?? ''); if (!in_array($st, ['empty', 'none'], true) && (int) (val('SELECT tries FROM doc_texts WHERE file_id=?', [(int) $f['id']]) ?? 0) < 3) $pending = true; continue; }
    $parts[] = ['name' => $f['name'], 'text' => $t];
  }
  $many = count($parts) > 1;
  $text = implode("\n\n", array_map(fn($p) => is_array($p) ? ($many ? '## ' . ag_nice_name($p['name']) . "\n" . $p['text'] : $p['text']) : $p, $parts));
  $ed = trim((string) ($m['agenda_md'] ?? '')); if ($ed !== '') { $text = $ed; $pending = false; }      // v109.87: the agenda as the host edited it in WDOS
  if (mb_strlen($text) > AG_MAX) $text = mb_substr($text, 0, AG_MAX) . "\n\n…";
  return [$text, sha1($text), $pending];
}
/** Translate the agenda into every language WDOS offers. A translation HQ corrected by hand is kept. Returns what happened. */
function ag_translate(int $mid, int $maxLangs = 99, bool $force = false): array {
  $m = row('SELECT * FROM meetings WHERE id=?', [$mid]); if (!$m) return ['done' => 0, 'reason' => 'not_found'];
  [$src, $hash] = ag_source($m, true); if ($src === '') return ['done' => 0, 'reason' => 'nothing_to_translate'];
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return ['done' => 0, 'reason' => 'ai_off'];
  $wait = (string) (val('SELECT v FROM app_settings WHERE k=?', ['ag_wait_' . $mid]) ?? '');      // v109.86: after the AI services refuse, wait an hour
  if (!$force && $wait !== '' && $wait > now()) return ['done' => 0, 'reason' => 'ai_busy', 'retry_at' => $wait];
  $done = 0; $failed = [];
  foreach (FLIER_LANGS as $l) {
    if ($done + count($failed) >= $maxLangs) break;
    $have = row('SELECT src_hash, source FROM meeting_agenda_texts WHERE meeting_id=? AND lang=?', [$mid, $l]);
    if ($have && ($have['source'] === 'hq' || $have['src_hash'] === $hash)) continue;
    $out = [];
    foreach (ag_chunks($src) as $piece) {      // in pieces, so a long agenda is not cut off by the length of one answer
      $r = Ai::chat('meeting_agenda', 'You translate a WODDI meeting agenda into ' . FLIER_LANG_NAMES[$l] . '. WODDI is a women\'s organisation; write simply and clearly for women with little schooling. '
        . 'The agenda is written in simple Markdown: keep every mark exactly where it is ("#" headings, "**" bold, "- " list items, and table rows "| a | b |" with the same number of "|" and the "| --- |" line), and keep the order, the numbering and the line breaks. Translate only the words. '
        . 'Keep names of people and places, links, email addresses, phone numbers, dates, times and the words WODDI, WGMN, WNNN and WDOS exactly as they are. '
        . 'Translate faithfully: add nothing, explain nothing, leave nothing out. If the text is already in ' . FLIER_LANG_NAMES[$l] . ', return it unchanged. Answer with the translated agenda only.',
        $piece, ['class' => 'aggregate', 'max_tokens' => 2400]);
      $t = trim((string) ($r['text'] ?? ''));
      if (!($r['ok'] ?? false) || $t === '') { $out = null; break; }
      $out[] = preg_replace('/^```\w*\s*|\s*```$/', '', $t);
    }
    if ($out === null) { $failed[] = $l; continue; }
    q('INSERT INTO meeting_agenda_texts (meeting_id,lang,body,src_hash,source,updated_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body), src_hash=VALUES(src_hash), source=VALUES(source), updated_at=VALUES(updated_at)',
      [$mid, $l, mb_substr(implode("\n\n", $out), 0, 60000), $hash, 'ai', now()]);
    $done++;
  }
  if ($failed && !$done) q('REPLACE INTO app_settings (k,v) VALUES (?,?)', ['ag_wait_' . $mid, gmdate('Y-m-d H:i:s', time() + 3600)]);      // v109.86: try again in an hour, not on every scheduler run
  return ['done' => $done, 'failed' => $failed];
}
function ag_chunks(string $s, int $n = 3500): array {
  if (mb_strlen($s) <= $n) return [$s];
  $out = []; $cur = '';
  foreach (preg_split("/\n{2,}/", $s) as $p) { if ($cur !== '' && mb_strlen($cur) + mb_strlen($p) > $n) { $out[] = $cur; $cur = ''; } $cur .= ($cur === '' ? '' : "\n\n") . $p; }
  if ($cur !== '') $out[] = $cur;
  return $out;
}
/** What a screen needs to show the agenda to one person, in her language. */
function ag_view(array $m, string $lang): ?array {
  [$src, $hash, $pending] = ag_source($m); $files = ag_files((int) $m['id']);
  if ($src === '' && !$files) return null;
  $lang = flier_lang($lang); $text = $src; $used = 'original'; $waiting = false;
  if ($lang !== 'en' && $src !== '') {
    $t = row('SELECT body, src_hash, source FROM meeting_agenda_texts WHERE meeting_id=? AND lang=?', [(int) $m['id'], $lang]);
    if ($t && ($t['src_hash'] === $hash || $t['source'] === 'hq')) { $text = (string) $t['body']; $used = $lang; } else $waiting = true;
  }
  return ['text' => $text, 'lang' => $used, 'lang_name' => FLIER_LANG_NAMES[$lang] ?? '', 'translated' => $used !== 'original', 'translating' => $waiting || $pending,
    'original' => $used !== 'original' ? $src : '',
    'files' => array_map(fn($f) => ['id' => (int) $f['id'], 'name' => $f['name'], 'mime' => $f['mime'], 'size' => (int) $f['size'],
      'view' => in_array($f['mime'], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true) ? ($f['mime'] === 'application/pdf' ? 'pdf' : 'image') : 'text'], $files)];
}
/** Read the files and translate the agenda of the meetings coming up, a few at a time (the scheduler calls this). */
function ag_automations(array &$done): void {
  $n = 0;
  foreach (rows("SELECT id FROM meetings WHERE status='scheduled' AND ends_at>=? ORDER BY starts_at LIMIT 20", [now()]) as $m) {
    if ($n >= 2) break;
    $r = ag_translate((int) $m['id'], 3); if (($r['done'] ?? 0) > 0) { $n++; $done['agenda_' . $m['id']] = $r['done'] . ' languages'; }
  }
}
/** Translate soon after the agenda changes, without making the host wait. */
function ag_soon(int $mid): void { if (function_exists('after_response')) after_response(function () use ($mid) { try { ag_translate($mid, 3); } catch (Throwable $e) { error_log('[wdos agenda] ' . $e->getMessage()); } }); }

/** The agenda as WDOS read it from the typed words and the files, ignoring the host's edit: what "Edit the agenda" starts from. */
function ag_source_original(array $m): string { $m['agenda_md'] = ''; return ag_source($m)[0]; }
