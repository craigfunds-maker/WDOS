<?php
declare(strict_types=1);
/* v109.111: files on messages to the networks (announcements).
 * - HQ attaches documents, pictures, audio and video. A file is for everyone, or is one language's copy ('en', 'fr', ...).
 * - Each leader receives the copies that suit her: the language she chose in WDOS, and the language(s) of her country.
 *   A French-speaking country's leader who kept English gets both; a Nigerian leader who chose French gets both.
 * - Word documents are read inside WDOS: the .docx is turned into plain, safe HTML once and kept.
 * - Who saw the message, opened each file and read a document to the end is recorded for HQ. */

const ANN_FR = ['BJ', 'BF', 'BI', 'CM', 'CF', 'TD', 'KM', 'CD', 'CG', 'CI', 'DJ', 'GQ', 'GA', 'GN', 'MG', 'ML', 'MR', 'NE', 'RW', 'SN', 'SC', 'TG', 'MA', 'DZ', 'TN', 'MU',
  'FR', 'BE', 'CH', 'LU', 'MC', 'HT', 'CA'];
const ANN_FR_ALSO_EN = ['CM', 'RW', 'SC', 'BI', 'MU', 'CA'];      // English is official or in everyday use there as well
const ANN_PT = ['AO', 'MZ', 'GW', 'CV', 'ST', 'PT', 'BR'];
const ANN_AR = ['EG', 'LY', 'SD', 'DZ', 'MA', 'TN', 'MR', 'KM', 'DJ', 'SO', 'AE', 'SA', 'QA', 'KW', 'OM', 'BH', 'JO', 'LB'];
const ANN_SW = ['KE', 'TZ', 'UG'];

/** The languages spoken officially or commonly in a country, among the WDOS languages. */
function ann_country_langs(string $cc): array {
  $cc = strtoupper($cc); $l = [];
  if (in_array($cc, ANN_FR, true)) $l[] = 'fr';
  if (in_array($cc, ANN_PT, true)) $l[] = 'pt';
  if (in_array($cc, ANN_AR, true)) $l[] = 'ar';
  if (in_array($cc, ANN_SW, true)) $l[] = 'sw';
  if (!$l || in_array($cc, ANN_FR_ALSO_EN, true) || in_array($cc, ANN_SW, true)) $l[] = 'en';
  return $l;
}
/** Which language copies a person receives, out of those attached. Empty when no copy is per language. */
function ann_langs_for(string $userLang, string $cc, array $avail): array {
  $avail = array_values(array_unique(array_filter($avail, fn($x) => $x !== ''))); if (!$avail) return [];
  $want = array_unique(array_merge([$userLang ?: 'en'], ann_country_langs($cc)));
  $pick = array_values(array_intersect($avail, $want));
  if (!$pick) $pick = [in_array('en', $avail, true) ? 'en' : $avail[0]];
  sort($pick); return $pick;
}

/* ---- the files of a message ---- */
function ann_files(int $annId): array {
  return array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'mime' => $r['mime'], 'size' => (int) $r['size'], 'lang' => (string) $r['role']],
    rows("SELECT f.id, f.name, f.mime, f.size, l.role FROM doc_links l JOIN doc_files f ON f.id=l.file_id WHERE l.owner_type='announcement' AND l.owner_id=? AND l.removed_at IS NULL ORDER BY l.role, f.name", [$annId]));
}
/** The files this person receives: the ones for everyone, and her language copies. */
function ann_files_for(array $u, int $annId, ?array $all = null): array {
  $all ??= ann_files($annId); if (!$all) return [];
  if (is_hq($u)) return $all;
  $langs = val('SELECT langs FROM announcement_recipients WHERE announcement_id=? AND user_id=?', [$annId, (int) $u['id']]);
  $mine = $langs !== null && $langs !== '' ? explode(',', (string) $langs) : ann_langs_for((string) ($u['lang'] ?? 'en'), (string) ($u['country_code'] ?? ''), array_column($all, 'lang'));
  return array_values(array_filter($all, fn($f) => $f['lang'] === '' || in_array($f['lang'], $mine, true)));
}
/** May she open this message? HQ always; otherwise she was among those it was sent to. */
function ann_user_can(array $u, int $annId): bool {
  if (is_hq($u)) return true;
  if (val('SELECT 1 FROM announcement_recipients WHERE announcement_id=? AND user_id=?', [$annId, (int) $u['id']])) return true;
  $a = row('SELECT * FROM announcements WHERE id=? AND sent_at IS NOT NULL', [$annId]); if (!$a) return false;
  if (val('SELECT 1 FROM announcement_recipients WHERE announcement_id=? LIMIT 1', [$annId])) return false;     // a list was kept: she is not on it
  [$w, $p] = audience_where($a);
  return (bool) val("SELECT 1 FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE ($w) AND u.id=?", array_merge($p, [(int) $u['id']]));
}
function ann_file_can(array $u, int $annId, int $fileId): bool {
  if (!ann_user_can($u, $annId)) return false;
  return in_array($fileId, array_column(ann_files_for($u, $annId), 'id'), true);
}

/** HQ names the files to attach: each was uploaded by her through /hq/announcements/files and is not on another message yet. */
function ann_attach(int $annId, array $me): int {
  $n = 0;
  foreach ((array) (body()['files'] ?? []) as $f) {
    if (!is_array($f)) continue; $fid = (int) ($f['id'] ?? 0); $lang = (string) ($f['lang'] ?? '');
    if ($lang !== '' && !preg_match('/^[a-z]{2,3}$/', $lang)) $lang = '';
    $ok = row('SELECT id FROM doc_files WHERE id=? AND uploaded_by=?', [$fid, (int) $me['id']]);
    if (!$ok) fail(422, 'One of the attached files was not found. Attach it again.', 'files');
    if (val("SELECT 1 FROM doc_links WHERE file_id=? AND owner_type='announcement' AND owner_id<>? AND removed_at IS NULL", [$fid, $annId])) fail(422, 'One of the files is already on another message. Attach it again.', 'files');
    doc_link($fid, 'announcement', $annId, $lang, (int) $me['id']); $n++;
  }
  return $n;
}
/** At sending: who it went to, and which language copies each one receives. Kept so HQ can see who has not read it yet. */
function ann_snapshot(int $annId, string $w, array $p): int {
  $avail = array_column(ann_files($annId), 'lang'); $n = 0;
  $people = rows("SELECT u.id, u.lang, u.country_code FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE ($w) LIMIT 20000", $p);
  foreach (array_chunk($people, 200) as $part) {
    $vals = []; $args = [];
    foreach ($part as $x) { $vals[] = '(?,?,?)'; array_push($args, $annId, (int) $x['id'], implode(',', ann_langs_for((string) ($x['lang'] ?? ''), (string) ($x['country_code'] ?? ''), $avail))); }
    $n += q('INSERT IGNORE INTO announcement_recipients (announcement_id,user_id,langs) VALUES ' . implode(',', $vals), $args)->rowCount();
  }
  return $n;
}
/** She saw the message (file 0), opened a file, or read a document to the end. */
function ann_mark(int $annId, int $uid, int $fileId = 0, bool $finished = false): void {
  $t = now();
  q('INSERT INTO announcement_reads (announcement_id,user_id,file_id,first_at,last_at,times,finished_at) VALUES (?,?,?,?,?,1,?)
     ON DUPLICATE KEY UPDATE last_at=VALUES(last_at), times=times+' . ($finished ? '0' : '1') . ', finished_at=COALESCE(finished_at, VALUES(finished_at))',
    [$annId, $uid, $fileId, $t, $t, $finished ? $t : null]);
  if (function_exists('eng_event')) eng_event('announcement', $annId, $uid, $fileId ? 'file' : 'seen', $fileId ? (string) $fileId : '');      // v109.124
}

/* ---- reading a Word document inside WDOS ---- */
/** One file out of a zip (a .docx is a zip), without needing the zip extension on the server. */
function zip_entry(string $bin, string $want): ?string {
  $eocd = strrpos($bin, "PK\x05\x06"); if ($eocd === false) return null;
  $e = unpack('vdisk/vcdisk/ventries/vtotal/Vsize/Voffset', substr($bin, $eocd + 4, 16)); $pos = (int) $e['offset'];
  for ($i = 0; $i < (int) $e['total'] && $pos + 46 <= strlen($bin); $i++) {
    if (substr($bin, $pos, 4) !== "PK\x01\x02") return null;
    $c = unpack('vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/vxlen/vclen/vdisk/viattr/Vxattr/Vlocal', substr($bin, $pos + 4, 42));
    $name = substr($bin, $pos + 46, (int) $c['nlen']);
    if ($name === $want) {
      $lp = (int) $c['local']; if (substr($bin, $lp, 4) !== "PK\x03\x04") return null;
      $l = unpack('vnlen/vxlen', substr($bin, $lp + 26, 4));
      $data = substr($bin, $lp + 30 + (int) $l['nlen'] + (int) $l['xlen'], (int) $c['csize']);
      if ((int) $c['usize'] > 40000000) return null;
      if ((int) $c['method'] === 0) return $data;
      if ((int) $c['method'] === 8) { $out = @gzinflate($data); return $out === false ? null : $out; }
      return null;
    }
    $pos += 46 + (int) $c['nlen'] + (int) $c['xlen'] + (int) $c['clen'];
  }
  return null;
}
/** Top-level elements named in $tags (w:p, w:tbl ...), in order, each with its whole XML. Nested ones stay inside their parent. */
function wx_top(string $xml, array $tags): array {
  $out = []; $rx = '#<(/?)w:(' . implode('|', $tags) . ')\b([^>]*?)(/?)>#'; $off = 0;
  while (preg_match($rx, $xml, $m, PREG_OFFSET_CAPTURE, $off)) {
    $start = $m[0][1]; $tag = $m[2][0]; $off = $start + strlen($m[0][0]);
    if ($m[1][0] === '/') continue;                                     // a stray close
    if ($m[4][0] === '/') { $out[] = [$tag, $m[0][0]]; continue; }      // <w:p/>
    $depth = 1; $rx2 = '#<(/?)w:' . $tag . '\b[^>]*?(/?)>#';
    while ($depth > 0 && preg_match($rx2, $xml, $n, PREG_OFFSET_CAPTURE, $off)) {
      $off = $n[0][1] + strlen($n[0][0]);
      if ($n[1][0] === '/') $depth--; elseif ($n[2][0] !== '/') $depth++;
    }
    $out[] = [$tag, substr($xml, $start, $off - $start)];
  }
  return $out;
}
function wx_inner(string $el): string { $a = strpos($el, '>'); $b = strrpos($el, '</'); return $a === false || $b === false || $b < $a ? '' : substr($el, $a + 1, $b - $a - 1); }
function wx_attr(string $xml, string $tag, string $attr = 'w:val'): ?string { return preg_match('#<w:' . $tag . '\b[^>]*\s' . preg_quote($attr, '#') . '="([^"]*)"#', $xml, $m) ? $m[1] : null; }
function wx_on(string $rpr, string $tag): bool { if (!preg_match('#<w:' . $tag . '(\s[^>]*)?/>#', $rpr, $m)) return false; $v = wx_attr($m[0], $tag); return $v === null || !in_array($v, ['0', 'false', 'off', 'none'], true); }
function wx_text(string $s): string { return htmlspecialchars(html_entity_decode($s, ENT_QUOTES | ENT_XML1, 'UTF-8'), ENT_QUOTES, 'UTF-8'); }

/** Turn a .docx into plain, safe HTML: headings, paragraphs, bold/italic/underline, bullets and numbers, tables, links, pictures. */
function docx_html(string $bin): string {
  $doc = zip_entry($bin, 'word/document.xml'); if ($doc === null) return '';
  $rels = []; foreach ([(string) zip_entry($bin, 'word/_rels/document.xml.rels')] as $rx) if (preg_match_all('#<Relationship\b[^>]*>#', $rx, $mm)) foreach ($mm[0] as $r) {
    if (preg_match('#Id="([^"]+)"#', $r, $a) && preg_match('#Target="([^"]+)"#', $r, $b)) $rels[$a[1]] = html_entity_decode($b[1], ENT_QUOTES | ENT_XML1);
  }
  // heading levels from the styles: Title, Heading 1.., and any style with an outline level
  $lvl = []; $listStyle = [];
  foreach (wx_top((string) zip_entry($bin, 'word/styles.xml'), ['style']) as [, $st]) {
    $id = preg_match('#w:styleId="([^"]+)"#', $st, $m) ? $m[1] : ''; $nm = strtolower((string) wx_attr($st, 'name'));
    if ($id === '') continue;
    if ($nm === 'title') $lvl[$id] = 1;
    elseif (preg_match('/^heading (\d)$/', $nm, $m)) $lvl[$id] = min(6, (int) $m[1] + 1);
    elseif (($o = wx_attr($st, 'outlineLvl')) !== null && wx_attr($st, 'pStyle') === null) $lvl[$id] = min(6, (int) $o + 2);
    if (str_starts_with($nm, 'list bullet')) $listStyle[$id] = 'ul'; elseif (str_starts_with($nm, 'list number')) $listStyle[$id] = 'ol';
  }
  $numFmt = []; $num = (string) zip_entry($bin, 'word/numbering.xml');      // numId -> bullet or decimal (first level)
  $absFmt = []; foreach (wx_top($num, ['abstractNum']) as [, $an]) { if (preg_match('#w:abstractNumId="(\d+)"#', $an, $m)) $absFmt[$m[1]] = (wx_attr($an, 'numFmt') ?? 'bullet') === 'bullet' ? 'ul' : 'ol'; }
  foreach (wx_top($num, ['num']) as [, $nn]) if (preg_match('#w:numId="(\d+)"#', $nn, $m) && ($ab = wx_attr($nn, 'abstractNumId')) !== null) $numFmt[$m[1]] = $absFmt[$ab] ?? 'ul';
  $imgBudget = 3000000;

  $runs = function (string $xml) use (&$runs, $rels, $bin, &$imgBudget): string {
    $h = '';
    foreach (wx_top($xml, ['r', 'hyperlink', 'ins', 'smartTag', 'fldSimple', 'sdt', 'sdtContent']) as [$tag, $el]) {
      if ($tag === 'hyperlink') {
        $in = $runs(wx_inner($el)); $id = preg_match('#r:id="([^"]+)"#', substr($el, 0, (int) strpos($el, '>')), $m) ? $m[1] : '';
        $url = $rels[$id] ?? ''; $h .= preg_match('#^(https?://|mailto:)#i', $url) ? '<a href="' . htmlspecialchars($url, ENT_QUOTES) . '" target="_blank" rel="noopener">' . $in . '</a>' : $in; continue;
      }
      if ($tag !== 'r') { $h .= $runs(wx_inner($el)); continue; }
      $rpr = preg_match('#<w:rPr>.*?</w:rPr>#s', $el, $m) ? $m[0] : '';
      $t = '';
      if (preg_match_all('#<w:t(?:\s[^>]*)?>(.*?)</w:t>|<w:t\s*/>|<w:(tab)\b[^>]*/>|<w:(br|cr)\b[^>]*/>|<w:(noBreakHyphen)/>|<a:blip\b[^>]*r:embed="([^"]+)"#s', $el, $mm, PREG_SET_ORDER)) foreach ($mm as $x) {
        if (!empty($x[6])) { $tg = $rels[$x[6]] ?? ''; $data = $tg !== '' ? zip_entry($bin, 'word/' . ltrim(preg_replace('#^\.\./#', '', $tg), '/')) : null;
          if ($data !== null && strlen($data) <= $imgBudget) { $mime = strncmp($data, "\x89PNG", 4) === 0 ? 'image/png' : (strncmp($data, "\xFF\xD8", 2) === 0 ? 'image/jpeg' : (strncmp($data, 'GIF', 3) === 0 ? 'image/gif' : ''));
            if ($mime) { $imgBudget -= strlen($data); $t .= '<img alt="" src="data:' . $mime . ';base64,' . base64_encode($data) . '">'; } } continue; }
        if (!empty($x[5])) $t .= '-'; elseif (!empty($x[4])) $t .= '<br>'; elseif (!empty($x[3])) $t .= ' '; else $t .= wx_text($x[1] ?? '');
      }
      if ($t === '') continue;
      if (wx_on($rpr, 'u') && wx_attr($rpr, 'u') !== 'none') $t = '<u>' . $t . '</u>';
      if (wx_on($rpr, 'i')) $t = '<em>' . $t . '</em>';
      if (wx_on($rpr, 'b')) $t = '<strong>' . $t . '</strong>';
      $h .= $t;
    }
    return $h;
  };
  $blocks = function (string $xml) use (&$blocks, $runs, $lvl, $listStyle, $numFmt): string {
    $out = ''; $list = '';
    $close = function () use (&$out, &$list) { if ($list) { $out .= "</$list>\n"; $list = ''; } };
    foreach (wx_top($xml, ['p', 'tbl', 'sdt']) as [$tag, $el]) {
      if ($tag === 'sdt') { $close(); $in = preg_match('#<w:sdtContent>(.*)</w:sdtContent>#s', $el, $m) ? $m[1] : ''; $out .= $blocks($in); continue; }
      if ($tag === 'tbl') {
        $close(); $out .= "<div class=\"doc__tbl\"><table>\n";
        foreach (wx_top($el, ['tr']) as $ri => [, $tr]) {
          $head = str_contains($tr, '<w:tblHeader');
          $out .= '<tr>';
          foreach (wx_top($tr, ['tc']) as [, $tc]) {
            $span = (int) (wx_attr($tc, 'gridSpan') ?? 1); if (str_contains($tc, '<w:vMerge/>') || wx_attr($tc, 'vMerge') === 'continue') { $out .= '<td></td>'; continue; }
            $cell = trim($blocks(wx_inner($tc))); $c = $head ? 'th' : 'td';
            if (substr_count($cell, '<p') === 1 && preg_match('#^<p>(.*)</p>$#s', $cell, $cm)) $cell = $cm[1];      // one paragraph: no extra space in the cell
            $out .= "<$c" . ($span > 1 ? ' colspan="' . $span . '"' : '') . '>' . $cell . "</$c>";
          }
          $out .= "</tr>\n";
        }
        $out .= "</table></div>\n"; continue;
      }
      $ppr = preg_match('#<w:pPr>.*?</w:pPr>#s', $el, $m) ? $m[0] : '';
      $style = (string) wx_attr($ppr, 'pStyle'); $text = $runs(preg_replace('#<w:pPr>.*?</w:pPr>#s', '', $el, 1) ?? '');
      $kind = $listStyle[$style] ?? null; if (!$kind && str_contains($ppr, '<w:numPr>')) $kind = $numFmt[(string) wx_attr($ppr, 'numId')] ?? 'ul';
      if ($kind && trim(strip_tags($text, '<img>')) !== '') { if ($list !== $kind) { $close(); $out .= "<$kind>\n"; $list = $kind; } $out .= '<li>' . $text . "</li>\n"; continue; }
      $close();
      if (trim(strip_tags($text, '<img>')) === '') { if (str_contains($text, '<img')) $out .= '<p>' . $text . "</p>\n"; continue; }
      $al = wx_attr($ppr, 'jc'); $sty = $al === 'center' ? ' style="text-align:center"' : ($al === 'right' || $al === 'end' ? ' style="text-align:right"' : '');
      if (isset($lvl[$style])) { $n = $lvl[$style]; $out .= "<h$n$sty>" . strip_tags($text, '<em><u><a><br>') . "</h$n>\n"; }
      else $out .= "<p$sty>" . $text . "</p>\n";
    }
    $close();
    return $out;
  };
  $body = preg_match('#<w:body>(.*)</w:body>#s', $doc, $m) ? $m[1] : $doc;
  return $blocks($body);
}
/** The HTML of a stored Word document, made once and kept. */
function doc_html_cached(int $fileId): string {
  $h = val('SELECT html FROM doc_html WHERE file_id=?', [$fileId]); if ($h !== null) return (string) $h;
  $f = row('SELECT * FROM doc_files WHERE id=?', [$fileId]); if (!$f) return '';
  $bin = ''; for ($i = 0; $i < (int) $f['chunks']; $i++) $bin .= (string) val('SELECT bytes FROM doc_chunks WHERE file_id=? AND seq=?', [$fileId, $i]);
  $html = docx_html($bin); if ($html === '') return '';
  if (strlen($html) > 12000000) $html = preg_replace('#<img [^>]*>#', '', $html) ?? '';
  try { q('INSERT INTO doc_html (file_id,html,made_at) VALUES (?,?,?)', [$fileId, $html, now()]); } catch (PDOException $e) { /* made by another request */ }
  return $html;
}

/** Who received it, who saw it, who opened each file and read it to the end. HQ only. */
function ann_reads(int $annId): array {
  $a = row('SELECT * FROM announcements WHERE id=?', [$annId]); if (!$a) fail(404, 'That message was not found.', 'not_found');
  $files = ann_files($annId);
  $kept = (bool) val('SELECT 1 FROM announcement_recipients WHERE announcement_id=? LIMIT 1', [$annId]);
  if ($kept) $people = rows("SELECT u.id, u.first_name, u.last_name, u.network, u.country_code, u.lang, r.langs FROM announcement_recipients r JOIN users u ON u.id=r.user_id WHERE r.announcement_id=? ORDER BY u.network, u.country_code, u.first_name LIMIT 20000", [$annId]);
  else { [$w, $p] = audience_where($a); $people = rows("SELECT u.id, u.first_name, u.last_name, u.network, u.country_code, u.lang, '' langs FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE ($w) ORDER BY u.network, u.country_code, u.first_name LIMIT 20000", $p); }
  $reads = []; foreach (rows('SELECT user_id, file_id, first_at, finished_at, times FROM announcement_reads WHERE announcement_id=?', [$annId]) as $r) $reads[(int) $r['user_id']][(int) $r['file_id']] = $r;
  $acks = []; foreach (rows('SELECT user_id, acked_at FROM announcement_acks WHERE announcement_id=?', [$annId]) as $r) $acks[(int) $r['user_id']] = $r['acked_at'];
  $sum = ['recipients' => 0, 'seen' => 0, 'opened' => 0, 'finished' => 0, 'confirmed' => 0]; $list = [];
  foreach ($people as $p) {
    $uid = (int) $p['id']; $rd = $reads[$uid] ?? []; $mineLangs = $p['langs'] !== '' ? explode(',', (string) $p['langs']) : ann_langs_for((string) $p['lang'], (string) $p['country_code'], array_column($files, 'lang'));
    $fl = []; $opened = false; $fin = false;
    foreach ($files as $f) { if ($f['lang'] !== '' && !in_array($f['lang'], $mineLangs, true)) continue; $r = $rd[$f['id']] ?? null; if ($r) $opened = true; if ($r && $r['finished_at']) $fin = true;
      $fl[] = ['id' => $f['id'], 'name' => $f['name'], 'lang' => $f['lang'], 'opened_at' => $r['first_at'] ?? null, 'finished_at' => $r['finished_at'] ?? null, 'times' => (int) ($r['times'] ?? 0)]; }
    $seen = $rd[0]['first_at'] ?? null; if (!$seen && $opened) $seen = min(array_filter(array_column($fl, 'opened_at')));
    $sum['recipients']++; if ($seen) $sum['seen']++; if ($opened) $sum['opened']++; if ($fin) $sum['finished']++; if (isset($acks[$uid])) $sum['confirmed']++;
    $list[] = ['id' => $uid, 'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'network' => $p['network'], 'country' => function_exists('country_name') ? country_name((string) $p['country_code']) : $p['country_code'],
      'lang' => $p['lang'], 'copies' => $mineLangs, 'seen_at' => $seen, 'files' => $fl, 'confirmed_at' => $acks[$uid] ?? null];
  }
  return ['announcement' => ['id' => (int) $a['id'], 'title' => $a['title'], 'sent_at' => $a['sent_at'], 'network' => $a['audience_network'], 'role' => $a['audience_role']], 'files' => $files, 'summary' => $sum, 'people' => $list];
}
