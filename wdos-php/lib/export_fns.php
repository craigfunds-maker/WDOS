<?php
declare(strict_types=1);
/* v109.71: exports to Excel (.xlsx) and PDF without any outside library, for monthly reports, tasks and the leader oversight list.
 * The workbook is a plain one-sheet .xlsx (bold header row). The PDF is a clean A4 text document: a title, the date, and sections
 * of lines or tables, paged automatically. */

/** Send a one-sheet Excel workbook and stop. Falls back to CSV where the server has no zip support. */
function xp_xlsx(string $file, string $sheet, array $head, array $rows): void {
  $file = preg_replace('/[^A-Za-z0-9._-]+/', '-', $file);
  if (!class_exists('ZipArchive')) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="' . preg_replace('/\.xlsx$/', '', $file) . '.csv"'); header('Cache-Control: no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $head); foreach ($rows as $r) fputcsv($o, array_map(fn($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v), $r)); fclose($o); exit;
  }
  $x = fn($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
  $col = function (int $i): string { $s = ''; $i++; while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - $m, 26); } return $s; };
  $cell = function ($v, string $ref, bool $bold = false) use ($x) {
    if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^-?\d{1,15}(\.\d+)?$/', $v) && !preg_match('/^0\d/', $v))) return '<c r="' . $ref . '"' . ($bold ? ' s="1"' : '') . '><v>' . $v . '</v></c>';
    return '<c r="' . $ref . '" t="inlineStr"' . ($bold ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $x(is_scalar($v) || $v === null ? (string) $v : json_encode($v)) . '</t></is></c>';
  };
  $data = '';
  foreach (array_merge([$head], $rows) as $ri => $r) { $data .= '<row r="' . ($ri + 1) . '">'; foreach (array_values($r) as $ci => $v) $data .= $cell($v, $col($ci) . ($ri + 1), $ri === 0); $data .= '</row>'; }
  $widths = ''; foreach ($head as $ci => $h) $widths .= '<col min="' . ($ci + 1) . '" max="' . ($ci + 1) . '" width="' . max(12, min(60, mb_strlen((string) $h) + 6)) . '" customWidth="1"/>';
  $tmp = tempnam(sys_get_temp_dir(), 'xlsx'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
  $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
  $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
  $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $x(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $sheet), 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
  $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
  $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
  $z->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>' . $widths . '</cols><sheetData>' . $data . '</sheetData></worksheet>');
  $z->close();
  header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header('Content-Disposition: attachment; filename="' . $file . '"'); header('Cache-Control: no-store'); header('Content-Length: ' . filesize($tmp));
  readfile($tmp); @unlink($tmp); exit;
}

/** Text for the PDF's built-in Helvetica: Windows-1252, with anything it cannot show replaced. */
function xp_pdf_text(string $s): string {
  $s = str_replace(['’', '‘', '“', '”', '–', '—', '…', '·'], ["'", "'", '"', '"', '-', '-', '...', '-'], $s);
  $w = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s); if ($w === false) $w = preg_replace('/[^\x20-\x7E]/', '?', $s);
  return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], (string) $w);
}
/** Helvetica widths are close to 0.5 em on average; wrap by characters at that measure. */
function xp_wrap(string $s, int $max): array { $out = []; foreach (preg_split('/\n/', $s) as $para) { $l = wordwrap($para, $max, "\n", true); foreach (explode("\n", $l) as $x) $out[] = $x; } return $out; }
/** Send an A4 PDF and stop. $blocks: ['h' => heading] | ['p' => paragraph] | ['kv' => [[label, value], ...]] | ['table' => [head, rows]]. */
function xp_pdf(string $file, string $title, string $sub, array $blocks): void {
  $file = preg_replace('/[^A-Za-z0-9._-]+/', '-', $file);
  $pages = []; $cur = []; $y = 800;
  $line = function (string $t, int $size = 10, bool $bold = false, int $x = 50) use (&$cur, &$y, &$pages) {
    $step = $size + 4; if ($y - $step < 50) { $pages[] = $cur; $cur = []; $y = 800; }
    $y -= $step; $cur[] = sprintf('BT /%s %d Tf %d %d Td (%s) Tj ET', $bold ? 'F2' : 'F1', $size, $x, $y, xp_pdf_text($t));
  };
  $line($title, 16, true); if ($sub !== '') $line($sub, 9); $line('Generated by WDOS on ' . gmdate('j F Y, H:i') . ' UTC', 8); $y -= 6;
  foreach ($blocks as $b) {
    if (isset($b['h'])) { $y -= 6; $line((string) $b['h'], 12, true); }
    if (isset($b['p'])) foreach (xp_wrap((string) $b['p'], 100) as $l) $line($l, 10);
    if (isset($b['kv'])) foreach ($b['kv'] as [$k, $v]) { $vals = xp_wrap((string) $v, 70); $line(mb_substr((string) $k, 0, 40) . ':  ' . array_shift($vals), 10); foreach ($vals as $l) $line('      ' . $l, 10); }
    if (isset($b['table'])) {
      [$head, $rows] = $b['table']; $n = max(1, count($head));
      if (isset($b['widths']) && count($b['widths']) === $n) {      // v109.80: set column widths, and long cells wrap onto more lines instead of being cut
        $ws = array_map('intval', $b['widths']); $unit = 495 / max(1, array_sum($ws));      // each width unit is a share of the 495-point line
        $row = function (array $r, bool $bold) use ($ws, $unit, &$cur, &$y, &$pages) {
          $cells = []; foreach (array_values($r) as $i => $v) $cells[] = xp_wrap((string) $v, max(4, (int) floor($ws[$i] * $unit / 4.3))) ?: [''];
          $h = max(array_map('count', $cells)); if ($y - 12 * $h - 4 < 50) { $pages[] = $cur; $cur = []; $y = 800; }
          if ($bold) $cur[] = sprintf('0.95 0.9 0.93 rg 46 %d 503 %d re f 0 0 0 rg', $y - 12 * $h - 3, 12 * $h + 2);
          for ($k = 0; $k < $h; $k++) { $y -= 12; $x = 50.0;
            foreach ($cells as $i => $c) { if (($c[$k] ?? '') !== '') $cur[] = sprintf('BT /%s 8 Tf %.1F %d Td (%s) Tj ET', $bold ? 'F2' : 'F1', $x, $y, xp_pdf_text($c[$k])); $x += $ws[$i] * $unit; } }
          $y -= 3; $cur[] = sprintf('0.85 0.85 0.85 RG 0.4 w 46 %d m 549 %d l S 0 0 0 RG', $y + 1, $y + 1);
        };
        $row($head, true); foreach ($rows as $r) $row($r, false);
      } else {
      $w = (int) floor(96 / $n);
      $fmt = fn(array $r) => implode('  ', array_map(fn($v) => str_pad(mb_substr((string) $v, 0, $w - 2), $w - 2), array_values($r)));
      $line($fmt($head), 8, true); foreach ($rows as $r) $line($fmt($r), 8);
      }
    }
  }
  $pages[] = $cur;
  $objs = []; $kids = [];
  $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
  $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
  $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
  $n = 5; $total = count($pages);
  foreach ($pages as $i => $cmds) {
    $cmds[] = sprintf('BT /F1 8 Tf 50 30 Td (%s) Tj ET', xp_pdf_text('WODDI · No Woman Is Left Out · page ' . ($i + 1) . ' of ' . $total));
    $stream = implode("\n", $cmds); $objs[$n] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
    $objs[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $n . ' 0 R >>';
    $kids[] = ($n + 1) . ' 0 R'; $n += 2;
  }
  $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
  ksort($objs); $pdf = "%PDF-1.4\n"; $off = [];
  foreach ($objs as $id => $o) { $off[$id] = strlen($pdf); $pdf .= "$id 0 obj\n$o\nendobj\n"; }
  $xref = strlen($pdf); $pdf .= 'xref' . "\n0 " . ($n) . "\n0000000000 65535 f \n";
  for ($i = 1; $i < $n; $i++) $pdf .= sprintf("%010d 00000 n \n", $off[$i] ?? 0);
  $pdf .= "trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
  header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="' . $file . '"'); header('Cache-Control: no-store'); header('Content-Length: ' . strlen($pdf));
  echo $pdf; exit;
}
