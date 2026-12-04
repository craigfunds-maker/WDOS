<?php
declare(strict_types=1);
/* v109.105: WDOS's Excel workbook writer. Several sheets, a styled header row (WODDI magenta), filters and a frozen header on every
 * data sheet, sensible column widths, wrapped long text, and native Excel bar charts that read the sheet's own cells, so a chart and
 * its table can never disagree. Needs PHP's ZipArchive (the single-sheet xp_xlsx falls back to CSV without it). */
final class WXlsx {
  private array $sheets = [];
  /** $cols: [[heading, width], ...]; $rows: arrays of values; $charts: [['title', firstRow, lastRow, catCol, [valCols], horizontal?, anchorCol, anchorRow, wCols, hRows], ...] (0-based columns, 1-based rows). */
  public function sheet(string $name, array $cols, array $rows, array $charts = [], array $opt = []): void {
    $name = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $name), 0, 31);
    $this->sheets[] = ['name' => $name, 'cols' => $cols, 'rows' => $rows, 'charts' => $charts, 'opt' => $opt];
  }
  /** A sheet of text: a title, then paragraphs or [label, value] pairs, one per row, wrapped. */
  public function text(string $name, string $title, array $lines): void { $this->sheets[] = ['name' => mb_substr($name, 0, 31), 'cols' => [['', 34], ['', 110]], 'rows' => $lines, 'charts' => [], 'opt' => ['text' => true, 'title' => $title]]; }
  public static function col(int $i): string { $s = ''; $i++; while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - $m, 26); } return $s; }
  private static function x(string $s): string { return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
  private static function cell($v, string $ref, int $s = 0): string {
    if (is_int($v) || is_float($v)) return '<c r="' . $ref . '" s="' . $s . '"><v>' . $v . '</v></c>';
    if ($v === null || $v === '') return '<c r="' . $ref . '" s="' . $s . '"/>';
    return '<c r="' . $ref . '" t="inlineStr" s="' . $s . '"><is><t xml:space="preserve">' . self::x((string) $v) . '</t></is></c>';
  }
  public function output(string $file): void {
    $tmp = tempnam(sys_get_temp_dir(), 'wx'); $this->save($tmp);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $file) . '"');
    header('Cache-Control: no-store'); header('Content-Length: ' . filesize($tmp)); header('Connection: close'); readfile($tmp); @unlink($tmp); if (function_exists('finish_with_after')) finish_with_after(); exit;
  }
  public function save(string $path): void {
    $z = new ZipArchive(); $z->open($path, ZipArchive::OVERWRITE | ZipArchive::CREATE);
    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $wbSheets = ''; $wbRels = ''; $chartN = 0; $drawN = 0;
    foreach ($this->sheets as $i => $sh) {
      $n = $i + 1; $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
      $wbSheets .= '<sheet name="' . self::x($sh['name']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
      $wbRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
      $cols = ''; foreach ($sh['cols'] as $ci => $c) $cols .= '<col min="' . ($ci + 1) . '" max="' . ($ci + 1) . '" width="' . (float) ($c[1] ?? 14) . '" customWidth="1"/>';
      $data = ''; $r0 = 1; $drawing = '';
      if (!empty($sh['opt']['text'])) {
        $data .= '<row r="1" ht="24" customHeight="1">' . self::cell($sh['opt']['title'], 'A1', 4) . '</row>'; $r = 2;
        foreach ($sh['rows'] as $line) {
          $r++;
          if (is_array($line) && ($line['h'] ?? null) !== null) $data .= '<row r="' . $r . '">' . self::cell($line['h'], 'A' . $r, 2) . '</row>';
          elseif (is_array($line)) $data .= '<row r="' . $r . '">' . self::cell($line[0], 'A' . $r, 2) . self::cell($line[1], 'B' . $r, is_int($line[1]) || is_float($line[1]) ? 5 : 3) . '</row>';
          else $data .= '<row r="' . $r . '">' . self::cell('', 'A' . $r) . self::cell($line, 'B' . $r, 3) . '</row>';
        }
        $view = '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'; $filter = '';
      } else {
        $data .= '<row r="1">'; foreach ($sh['cols'] as $ci => $c) $data .= self::cell($c[0], self::col($ci) . '1', 1); $data .= '</row>';
        foreach ($sh['rows'] as $ri => $row) {
          $r = $ri + 2; $bold = !empty($sh['opt']['total_last']) && $ri === count($sh['rows']) - 1;
          $data .= '<row r="' . $r . '">'; foreach (array_values($row) as $ci => $v) $data .= self::cell($v, self::col($ci) . $r, $bold ? 2 : (is_string($v) && mb_strlen($v) > 60 ? 3 : 0)); $data .= '</row>';
        }
        $last = self::col(count($sh['cols']) - 1) . (count($sh['rows']) + 1);
        $view = '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $filter = $sh['rows'] && empty($sh['opt']['total_last']) ? '<autoFilter ref="A1:' . $last . '"/>' : '';
      }
      $rels = '';
      if ($sh['charts']) {
        $drawN++; $ct .= '<Override PartName="/xl/drawings/drawing' . $drawN . '.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
        $drawing = '<drawing r:id="rId1"/>'; $rels = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing' . $drawN . '.xml"/>';
        $anchors = ''; $drels = '';
        foreach ($sh['charts'] as $k => $c) {
          $chartN++; $ct .= '<Override PartName="/xl/charts/chart' . $chartN . '.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
          [$ttl, $fr, $lr, $cat, $vals, $horiz, $ac, $ar, $wc, $hr] = $c + [5 => true, 6 => count($sh['cols']) + 1, 7 => 1, 8 => 10, 9 => 22];
          $drels .= '<Relationship Id="rId' . ($k + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart' . $chartN . '.xml"/>';
          $anchors .= '<xdr:twoCellAnchor><xdr:from><xdr:col>' . $ac . '</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . ($ar - 1) . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from><xdr:to><xdr:col>' . ($ac + $wc) . '</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . ($ar - 1 + $hr) . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
            . '<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="' . ($k + 2) . '" name="Chart ' . ($k + 1) . '"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr><xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart"><c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" r:id="rId' . ($k + 1) . '"/></a:graphicData></a:graphic></xdr:graphicFrame><xdr:clientData/></xdr:twoCellAnchor>';
          $z->addFromString('xl/charts/chart' . $chartN . '.xml', $this->chartXml($sh['name'], $sh['cols'], $ttl, (int) $fr, (int) $lr, (int) $cat, (array) $vals, (bool) $horiz));
        }
        $z->addFromString('xl/drawings/drawing' . $drawN . '.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' . $anchors . '</xdr:wsDr>');
        $z->addFromString('xl/drawings/_rels/drawing' . $drawN . '.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $drels . '</Relationships>');
        $z->addFromString('xl/worksheets/_rels/sheet' . $n . '.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
      }
      $z->addFromString('xl/worksheets/sheet' . $n . '.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . $view . '<sheetFormatPr defaultRowHeight="15"/><cols>' . $cols . '</cols><sheetData>' . $data . '</sheetData>' . $filter . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>' . $drawing . '</worksheet>');
    }
    $z->addFromString('[Content_Types].xml', $ct . '</Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wbSheets . '</sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRels . '<Relationship Id="rId' . (count($this->sheets) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    // styles: 0 normal, 1 header (bold white on magenta), 2 bold, 3 wrapped text, 4 title, 5 bold-free number left
    $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
      . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="15"/><color rgb="FFD4006A"/><name val="Calibri"/></font></fonts>'
      . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFD4006A"/><bgColor indexed="64"/></patternFill></fill></fills>'
      . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
      . '<cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"><alignment vertical="top"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"><alignment vertical="center" wrapText="1"/></xf>'
      . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="top"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>'
      . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="top"/></xf></cellXfs>'
      . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $z->close();
  }
  private function chartXml(string $sheet, array $cols, string $title, int $fr, int $lr, int $cat, array $vals, bool $horiz): string {
    $q = "'" . str_replace("'", "''", $sheet) . "'"; $colors = ['D4006A', '7CB518', '6B6B78', 'F29BC4', 'B5D97A'];
    $ser = '';
    foreach ($vals as $k => $vc) {
      $c = self::col($vc); $cc = self::col($cat);
      $ser .= '<c:ser><c:idx val="' . $k . '"/><c:order val="' . $k . '"/><c:tx><c:strRef><c:f>' . $q . '!$' . $c . '$1</c:f></c:strRef></c:tx><c:spPr><a:solidFill><a:srgbClr val="' . $colors[$k % 5] . '"/></a:solidFill></c:spPr><c:invertIfNegative val="0"/>'
        . '<c:cat><c:strRef><c:f>' . $q . '!$' . $cc . '$' . $fr . ':$' . $cc . '$' . $lr . '</c:f></c:strRef></c:cat><c:val><c:numRef><c:f>' . $q . '!$' . $c . '$' . $fr . ':$' . $c . '$' . $lr . '</c:f></c:numRef></c:val></c:ser>';
    }
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><c:roundedCorners val="0"/><c:chart>'
      . '<c:title><c:tx><c:rich><a:bodyPr/><a:p><a:pPr><a:defRPr sz="1200" b="1"/></a:pPr><a:r><a:rPr lang="en-GB" sz="1200" b="1"/><a:t>' . self::x($title) . '</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title><c:autoTitleDeleted val="0"/>'
      . '<c:plotArea><c:layout/><c:barChart><c:barDir val="' . ($horiz ? 'bar' : 'col') . '"/><c:grouping val="' . (count($vals) > 1 ? 'stacked' : 'clustered') . '"/><c:varyColors val="0"/>' . $ser
      . '<c:gapWidth val="60"/>' . (count($vals) > 1 ? '<c:overlap val="100"/>' : '') . '<c:axId val="111"/><c:axId val="222"/></c:barChart>'
      . '<c:catAx><c:axId val="111"/><c:scaling><c:orientation val="' . ($horiz ? 'maxMin' : 'minMax') . '"/></c:scaling><c:delete val="0"/><c:axPos val="' . ($horiz ? 'l' : 'b') . '"/><c:numFmt formatCode="General" sourceLinked="0"/><c:tickLblPos val="nextTo"/><c:crossAx val="222"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/></c:catAx>'
      . '<c:valAx><c:axId val="222"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/><c:axPos val="' . ($horiz ? 'b' : 'l') . '"/><c:majorGridlines/><c:numFmt formatCode="General" sourceLinked="1"/><c:tickLblPos val="nextTo"/><c:crossAx val="111"/><c:crosses val="' . ($horiz ? 'max' : 'autoZero') . '"/><c:crossBetween val="between"/></c:valAx></c:plotArea>'
      . '<c:legend><c:legendPos val="b"/><c:overlay val="0"/></c:legend><c:plotVisOnly val="1"/></c:chart></c:chartSpace>';
  }
}
