<?php
declare(strict_types=1);
/* v109.105: WDOS's PDF engine (Azeez, 4 Dec 2026: "the PDF export is not properly arranged").
 * Pure PHP, no library: the PDF's built-in Helvetica measured with its real character widths (lib/pdf_metrics.php), so every
 * table cell wraps inside its own column; branded header and footer with the WODDI logo and "page x of y"; justified paragraphs;
 * numbered tables whose header repeats on each page; key-figure tiles; and horizontal bar charts drawn as vectors. */
require_once __DIR__ . '/pdf_metrics.php';

final class WPdf {
  public const MAGENTA = [0.831, 0.0, 0.416]; public const GREEN = [0.486, 0.71, 0.094]; public const INK = [0.13, 0.12, 0.16];
  public const MUTED = [0.42, 0.42, 0.47]; public const LINE = [0.86, 0.85, 0.88]; public const ZEBRA = [0.985, 0.955, 0.972]; public const HEAD = [0.98, 0.91, 0.95];
  public float $W; public float $H; public float $M = 40; public float $y = 0;
  private array $pages = []; private string $cur = ''; private string $title; private string $sub; private ?string $logo = null; private array $logoWH = [0, 0];
  private bool $band = false;      // v109.136: a magenta band with the round WODDI logo (the minutes)

  public function __construct(string $title, string $sub = '', bool $landscape = false, bool $band = false) {
    [$this->W, $this->H] = $landscape ? [842.0, 595.0] : [595.0, 842.0]; $this->title = $title; $this->sub = $sub; $this->band = $band;
    $f = __DIR__ . '/../assets/img/' . ($band ? 'minutes-logo.jpg' : 'report-logo.jpg');
    if (is_file($f) && ($i = @getimagesize($f)) && $i[2] === IMAGETYPE_JPEG) { $this->logo = (string) file_get_contents($f); $this->logoWH = [$i[0], $i[1]]; }
    $this->page();
  }
  /* ---- text ---- */
  public static function enc(string $s): string {
    $s = str_replace(['—', '–', '’', '‘', '“', '”', '…', '•', "\t"], [', ', '-', "'", "'", '"', '"', '...', '·', ' '], $s);
    $o = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s); if ($o === false) $o = preg_replace('/[^\x20-\x7E]/', '?', $s);
    return (string) $o;
  }
  public function w(string $s, float $size, bool $bold = false): float { $t = self::enc($s); $a = $bold ? PDF_W_BOLD : PDF_W_REG; $n = 0; $l = strlen($t); for ($i = 0; $i < $l; $i++) $n += $a[ord($t[$i])] ?? 556; return $n * $size / 1000; }
  /** Lines of $s no wider than $width; a word longer than the line is cut. */
  public function wrap(string $s, float $width, float $size, bool $bold = false): array {
    $out = [];
    foreach (preg_split('/\r?\n/', $s) as $para) {
      $words = preg_split('/ +/', trim($para)); $line = '';
      foreach ($words as $wd) {
        if ($wd === '') continue;
        $try = $line === '' ? $wd : "$line $wd";
        if ($this->w($try, $size, $bold) <= $width) { $line = $try; continue; }
        if ($line !== '') $out[] = $line;
        while ($this->w($wd, $size, $bold) > $width && mb_strlen($wd) > 1) { $k = mb_strlen($wd); while ($k > 1 && $this->w(mb_substr($wd, 0, $k), $size, $bold) > $width) $k--; $out[] = mb_substr($wd, 0, $k); $wd = mb_substr($wd, $k); }
        $line = $wd;
      }
      $out[] = $line;
    }
    return $out ?: [''];
  }
  private static function esc(string $t): string { return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $t); }
  private static function rgb(array $c, bool $fill = true): string { return sprintf('%.3f %.3f %.3f %s ', $c[0], $c[1], $c[2], $fill ? 'rg' : 'RG'); }
  /** Text at x, baseline y (from the top). $tw: extra space per word, for justified lines. */
  public function txt(float $x, float $y, string $s, float $size = 10, bool $bold = false, array $c = self::INK, float $tw = 0): void {
    $this->cur .= 'BT ' . self::rgb($c) . '/' . ($bold ? 'F2' : 'F1') . sprintf(' %.2f Tf %.3f Tw %.2f %.2f Td (', $size, $tw, $x, $this->H - $y) . self::esc(self::enc($s)) . ") Tj ET\n";
  }
  public function rect(float $x, float $y, float $w, float $h, array $fill, ?array $stroke = null): void {
    $this->cur .= self::rgb($fill) . ($stroke ? self::rgb($stroke, false) . '0.6 w ' : '') . sprintf('%.2f %.2f %.2f %.2f re %s', $x, $this->H - $y - $h, $w, $h, $stroke ? 'B' : 'f') . "\n";
  }
  public function hline(float $x1, float $x2, float $y, array $c = self::LINE, float $wd = 0.6): void { $this->cur .= self::rgb($c, false) . sprintf('%.2f w %.2f %.2f m %.2f %.2f l S', $wd, $x1, $this->H - $y, $x2, $this->H - $y) . "\n"; }
  /* ---- pages ---- */
  public function page(): void {
    if ($this->cur !== '') $this->pages[] = $this->cur; $this->cur = '';
    if ($this->band) {      // v109.136: magenta band, lemon green stripe, the round logo on the left, the title in white
      $bh = 66; $this->rect(0, 0, $this->W, $bh, self::MAGENTA); $this->rect(0, $bh, $this->W, 5, self::GREEN);
      if ($this->logo) { $d = 50; $this->cur .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /Im1 Do Q\n", $d, $d, $this->M, $this->H - 8 - $d); }
      $x = $this->M + 62; $tl = $this->wrap($this->title, $this->W - $x - $this->M, 13, true);
      $this->txt($x, 30, $tl[0], 13, true, [1, 1, 1]); if ($this->sub !== '') $this->txt($x, 46, $this->wrap($this->sub, $this->W - $x - $this->M, 8.5)[0], 8.5, false, [1, 0.9, 0.95]);
      $this->y = $bh + 26; return;
    }
    $top = 28;
    if ($this->logo) { $h = 30; $w = $h * $this->logoWH[0] / $this->logoWH[1]; $this->cur .= sprintf("q %.2f 0 0 %.2f %.2f %.2f cm /Im1 Do Q\n", $w, $h, $this->M, $this->H - $top - $h); }
    $this->txt($this->W - $this->M - $this->w($this->title, 9, true), $top + 12, $this->title, 9, true, self::MAGENTA);
    if ($this->sub !== '') $this->txt($this->W - $this->M - $this->w($this->sub, 8), $top + 24, $this->sub, 8, false, self::MUTED);
    $this->rect($this->M, $top + 36, $this->W - 2 * $this->M, 2, self::MAGENTA); $this->rect($this->M + ($this->W - 2 * $this->M) * 0.8, $top + 36, ($this->W - 2 * $this->M) * 0.2, 2, self::GREEN);
    $this->y = $top + 58;
  }
  public function room(float $h): void { if ($this->y + $h > $this->H - 46) $this->page(); }
  public function gap(float $h = 8): void { $this->y += $h; }
  /* ---- blocks ---- */
  public function h1(string $s): void { $this->room(60); foreach ($this->wrap($s, $this->W - 2 * $this->M, 18, true) as $l) { $this->y += 20; $this->txt($this->M, $this->y, $l, 18, true, self::INK); } $this->y += 8; }
  public function h2(string $s, array $c = self::MAGENTA): void { $this->room(70); $this->y += 10; foreach ($this->wrap($s, $this->W - 2 * $this->M, 13, true) as $l) { $this->y += 15; $this->txt($this->M, $this->y, $l, 13, true, $c); } $this->y += 4; $this->hline($this->M, $this->W - $this->M, $this->y, self::LINE); $this->y += 8; }
  public function h3(string $s): void { $this->room(40); $this->y += 4; foreach ($this->wrap($s, $this->W - 2 * $this->M, 10.5, true) as $l) { $this->y += 12.5; $this->txt($this->M, $this->y, $l, 10.5, true, self::INK); } $this->y += 5; }
  /** A paragraph, justified (the last line of each paragraph is not stretched). */
  public function para(string $s, float $size = 9.5, bool $justify = true, array $c = self::INK, float $indent = 0): void {
    $wid = $this->W - 2 * $this->M - $indent; $lh = $size * 1.42;
    foreach (preg_split('/\n\s*\n/', trim($s)) as $p) {
      $lines = $this->wrap(preg_replace('/\s*\n\s*/', ' ', $p), $wid, $size);
      foreach ($lines as $i => $l) {
        $this->room($lh); $this->y += $lh; $tw = 0;
        $spaces = substr_count(self::enc($l), ' ');
        if ($justify && $i < count($lines) - 1 && $spaces > 0) $tw = ($wid - $this->w($l, $size)) / $spaces;
        $this->txt($this->M + $indent, $this->y, $l, $size, false, $c, $tw);
      }
      $this->y += $size * 0.6;
    }
  }
  public function bullets(array $items, float $size = 9.5): void {
    foreach ($items as $it) { $lines = $this->wrap((string) $it, $this->W - 2 * $this->M - 14, $size); $lh = $size * 1.4;
      foreach ($lines as $i => $l) { $this->room($lh); $this->y += $lh; if ($i === 0) $this->rect($this->M + 3, $this->y - $size * 0.42, 3, 3, self::MAGENTA); $this->txt($this->M + 14, $this->y, $l, $size); } $this->y += 2; }
    $this->y += 4;
  }
  /** Key figures in tiles: [[label, value, note?], ...], up to five a row. */
  public function tiles(array $items, int $per = 4): void {
    $gw = 8; $w = ($this->W - 2 * $this->M - $gw * ($per - 1)) / $per; $h = 54;
    foreach (array_chunk($items, $per) as $row) {
      $this->room($h + 8); $x = $this->M;
      foreach ($row as $k => [$label, $val]) {
        $note = $row[$k][2] ?? '';
        $this->rect($x, $this->y, $w, $h, [1, 0.97, 0.985], self::LINE); $this->rect($x, $this->y, 3, $h, $k % 2 ? self::GREEN : self::MAGENTA);
        $this->txt($x + 10, $this->y + 14, $this->wrap((string) $label, $w - 16, 7.5)[0], 7.5, false, self::MUTED);
        $this->txt($x + 10, $this->y + 34, (string) $val, 16, true, self::INK);
        if ($note !== '') $this->txt($x + 10, $this->y + 46, $this->wrap((string) $note, $w - 16, 7)[0], 7, false, self::MUTED);
        $x += $w + $gw;
      }
      $this->y += $h + 8;
    }
    $this->y += 2;
  }
  /** A table. $cols: [[heading, share of width, 'L'|'R'|'C'], ...]. A first column "#" numbers the rows when $number is set. */
  public function table(array $cols, array $rows, bool $number = false, float $size = 8, array $opt = []): void {
    if ($number) { array_unshift($cols, ['#', 0.045, 'R']); $nr = count($rows); foreach ($rows as $i => &$r) array_unshift($r, !empty($opt['total_last']) && $i === $nr - 1 ? '' : (string) ($i + 1)); unset($r); }      // a total row is not numbered
    $total = array_sum(array_column($cols, 1)); $avail = $this->W - 2 * $this->M; $ws = array_map(fn($c) => $avail * $c[1] / $total, $cols);
    $pad = 4; $lh = $size * 1.3;
    $head = function () use ($cols, $ws, $pad, $size, $lh) {
      $hl = []; $hh = 0; foreach ($cols as $i => $c) { $hl[$i] = $this->wrap((string) $c[0], $ws[$i] - 2 * $pad, $size, true); $hh = max($hh, count($hl[$i])); }
      $h = $hh * $lh + 2 * $pad; $this->room($h + $lh + 2 * $pad);
      $x = $this->M; $this->rect($this->M, $this->y, array_sum($ws), $h, self::HEAD);
      foreach ($cols as $i => $c) { foreach ($hl[$i] as $k => $l) $this->txt($this->al($x, $ws[$i], $pad, $l, $size, true, $c[2] ?? 'L'), $this->y + $pad + ($k + 1) * $lh - 2, $l, $size, true, self::MAGENTA); $x += $ws[$i]; }
      $this->y += $h;
    };
    $head();
    foreach ($rows as $ri => $r) {
      $cl = []; $n = 1; foreach ($cols as $i => $c) { $cl[$i] = $this->wrap((string) ($r[$i] ?? ''), $ws[$i] - 2 * $pad, $size, !empty($opt['bold_first']) && $i === ($number ? 1 : 0)); $n = max($n, count($cl[$i])); }
      $h = $n * $lh + 2 * $pad;
      if ($this->y + $h > $this->H - 46) { $this->page(); $head(); }
      $bold = !empty($opt['total_last']) && $ri === count($rows) - 1;
      if ($ri % 2 === 1 || $bold) $this->rect($this->M, $this->y, array_sum($ws), $h, $bold ? self::HEAD : self::ZEBRA);
      $x = $this->M;
      foreach ($cols as $i => $c) {
        $b = $bold || (!empty($opt['bold_first']) && $i === ($number ? 1 : 0));
        $col = isset($opt['color'][$i]) ? ($opt['color'][$i])((string) ($r[$i] ?? '')) : self::INK;
        foreach ($cl[$i] as $k => $l) $this->txt($this->al($x, $ws[$i], $pad, $l, $size, $b, $c[2] ?? 'L'), $this->y + $pad + ($k + 1) * $lh - 2, $l, $size, $b, $col);
        $x += $ws[$i];
      }
      $this->y += $h; $this->hline($this->M, $this->M + array_sum($ws), $this->y, self::LINE, 0.4);
    }
    $this->y += 10;
  }
  private function al(float $x, float $w, float $pad, string $l, float $size, bool $bold, string $a): float { return $a === 'R' ? $x + $w - $pad - $this->w($l, $size, $bold) : ($a === 'C' ? $x + ($w - $this->w($l, $size, $bold)) / 2 : $x + $pad); }
  /** Horizontal bars. $items: [[label, [v1, v2, ...]], ...]; $series: [[name, colour], ...]; stacked or side by side. */
  public function bars(string $title, array $items, array $series, bool $stacked = true, string $unit = ''): void {
    if (!$items) return;
    $this->h3($title);
    $labW = min(170, max(60, max(array_map(fn($it) => $this->w((string) $it[0], 8), $items)) + 8));
    $max = 0; foreach ($items as $it) $max = max($max, $stacked ? array_sum($it[1]) : max($it[1])); $max = max(1, $max);
    $barH = $stacked ? 11 : 6 * count($series); $rowH = $barH + 6; $plotW = $this->W - 2 * $this->M - $labW - 46;
    // legend
    $this->room(16); $x = $this->M + $labW; foreach ($series as [$nm, $col]) { $this->rect($x, $this->y + 2, 8, 8, $col); $this->txt($x + 11, $this->y + 9.5, $nm, 8, false, self::MUTED); $x += 22 + $this->w($nm, 8); } $this->y += 16;
    foreach ($items as $it) {
      $this->room($rowH);
      $this->txt($this->M + $labW - 6 - $this->w($this->wrap((string) $it[0], $labW - 6, 8)[0], 8), $this->y + $barH / 2 + 3, $this->wrap((string) $it[0], $labW - 6, 8)[0], 8);
      $x = $this->M + $labW; $yy = $this->y;
      foreach ($it[1] as $si => $v) {
        $len = $plotW * $v / $max; $col = $series[$si][1];
        if ($stacked) { if ($len > 0) $this->rect($x, $yy, $len, $barH, $col); $x += $len; }
        else { if ($len > 0) $this->rect($this->M + $labW, $yy, $len, 5, $col); $yy += 6; }
      }
      $tot = $stacked ? array_sum($it[1]) : implode(' / ', $it[1]);
      $this->txt(($stacked ? $x : $this->M + $labW + $plotW * max($it[1]) / $max) + 4, $this->y + $barH / 2 + 3, $tot . $unit, 7.5, true, self::INK);
      $this->y += $rowH;
    }
    $this->y += 8;
  }
  /** A note in a light panel. */
  public function note(string $s, float $size = 8.5): void {
    $lines = $this->wrap($s, $this->W - 2 * $this->M - 20, $size); $h = count($lines) * $size * 1.4 + 12; $this->room($h + 4);
    $this->rect($this->M, $this->y, $this->W - 2 * $this->M, $h, [0.96, 0.98, 0.92]); $this->rect($this->M, $this->y, 3, $h, self::GREEN);
    foreach ($lines as $i => $l) $this->txt($this->M + 12, $this->y + 6 + ($i + 1) * $size * 1.4 - 2, $l, $size, false, self::INK);
    $this->y += $h + 8;
  }
  /* ---- output ---- */
  /** v109.136: the Markdown WDOS writes for minutes (headings, paragraphs, lists, tables, bold, a rule), drawn on the page. */
  public function markdown(string $md): void {
    $plain = fn($s) => trim(str_replace(['**', '__'], '', preg_replace('/(?<![*\w])\*(?!\s)([^*]+)(?<!\s)\*(?![*\w])/', '$1', (string) $s)));
    $lines = preg_split('/\r?\n/', $md); $n = count($lines); $buf = []; $list = [];
    $flushP = function () use (&$buf, $plain) { if ($buf) { $this->para($plain(implode(' ', $buf))); $buf = []; } };
    $flushL = function () use (&$list, $plain) { if (!$list) return;
      if (preg_match('/^\d+\. /', $list[0])) {      // a numbered list: the number in magenta, the text beside it
        foreach ($list as $it) { [$no, $tx] = explode(' ', $it, 2) + ['', '']; $ls = $this->wrap($plain($tx), $this->W - 2 * $this->M - 22, 9.5); $lh = 9.5 * 1.4;
          foreach ($ls as $k => $l) { $this->room($lh); $this->y += $lh; if ($k === 0) $this->txt($this->M, $this->y, $no, 9.5, true, self::MAGENTA); $this->txt($this->M + 22, $this->y, $l, 9.5); } $this->y += 3; }
        $this->y += 4;
      } else $this->bullets(array_map($plain, $list));
      $list = []; };
    $facts = [];      // "**Label:** value" lines: label on the left, value beside it
    $flushF = function () use (&$facts, $plain) { if (!$facts) return; $this->gap(2);
      foreach ($facts as [$k, $v]) { $ls = $this->wrap($plain($v), $this->W - 2 * $this->M - 96, 9.5); foreach ($ls as $i => $l) { $this->room(14); $this->y += 13.5; if ($i === 0) $this->txt($this->M, $this->y, $plain($k), 9, true, self::MAGENTA); $this->txt($this->M + 96, $this->y, $l, 9.5); } }
      $this->gap(8); $facts = []; };
    for ($i = 0; $i < $n; $i++) {
      $l = rtrim($lines[$i]);
      if (preg_match('/^\|(.+)\|\s*$/', $l)) {      // a table: the header row, the |---| row, then the rows
        $flushF(); $flushP(); $flushL(); $rows = [];
        for (; $i < $n && preg_match('/^\|(.+)\|\s*$/', rtrim($lines[$i]), $m); $i++) { if (preg_match('/^[\s|:\-]+$/', $m[1])) continue; $rows[] = array_map($plain, explode('|', $m[1])); }
        $i--; $head = array_shift($rows) ?: []; $k = max(1, count($head));
        $w = $k === 3 ? [0.38, 0.4, 0.22] : array_fill(0, $k, 1 / $k);
        $this->table(array_map(fn($h, $x) => [$h, $x, 'L'], $head, array_slice($w, 0, $k)), array_map(fn($r) => array_pad(array_slice($r, 0, $k), $k, ''), $rows), false, 8.5, ['bold_first' => true]);
        $this->gap(6); continue;
      }
      if (preg_match('/^(#{1,3})\s+(.*)$/', $l, $m)) { $flushF(); $flushP(); $flushL(); $t = $plain($m[2]); strlen($m[1]) === 1 ? $this->h1($t) : (strlen($m[1]) === 2 ? $this->h2($t) : $this->h3($t)); continue; }
      if (preg_match('/^\s*([-*]|\d+\.)\s+(.*)$/', $l, $m)) { $flushP(); $list[] = (preg_match('/^\d/', $m[1]) ? $m[1] . ' ' : '') . $m[2]; continue; }
      if (preg_match('/^\s*-{3,}\s*$/', $l)) { $flushP(); $flushL(); $this->room(14); $this->gap(4); $this->hline($this->M, $this->W - $this->M, $this->y, self::GREEN, 1.2); $this->gap(8); continue; }
      if (!$buf && preg_match('/^\*\*([^*]{1,40}):\*\*\s*(.+?)\s*$/', $l, $m)) { $flushL(); $facts[] = [$m[1], $m[2]]; continue; }
      $flushF();
      if (trim($l) === '') { $flushP(); $flushL(); continue; }
      $flushL(); $buf[] = trim($l);
    }
    $flushF(); $flushP(); $flushL();
  }
  public function output(string $file): void { $pdf = $this->render(); header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $file) . '"'); header('Cache-Control: no-store'); header('Content-Length: ' . strlen($pdf)); header('Connection: close'); echo $pdf; if (function_exists('finish_with_after')) finish_with_after(); exit; }
  public function render(): string {
    $pages = $this->pages; $pages[] = $this->cur; $n = count($pages);
    foreach ($pages as $i => &$p) {      // the footer, with the page count now known
      $f = 'WODDI · No Woman Is Left Out · Generated by WDOS ' . gmdate('j F Y, H:i') . ' UTC'; $pg = 'Page ' . ($i + 1) . ' of ' . $n;
      $p .= 'BT ' . self::rgb(self::MUTED) . sprintf('/F1 7.5 Tf %.2f %.2f Td (', $this->M, 22) . self::esc(self::enc($f)) . ") Tj ET\n";
      $p .= 'BT ' . self::rgb(self::MUTED) . sprintf('/F1 7.5 Tf %.2f %.2f Td (', $this->W - $this->M - $this->w($pg, 7.5), 22) . self::esc($pg) . ") Tj ET\n";
    } unset($p);
    $obj = []; $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $next = 5; $img = '';
    if ($this->logo) { $obj[5] = ['<< /Type /XObject /Subtype /Image /Width ' . $this->logoWH[0] . ' /Height ' . $this->logoWH[1] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($this->logo) . ' >>', $this->logo]; $img = ' /XObject << /Im1 5 0 R >>'; $next = 6; }
    $kids = [];
    foreach ($pages as $p) {
      $data = function_exists('gzcompress') ? gzcompress($p, 6) : $p; $filter = function_exists('gzcompress') ? ' /Filter /FlateDecode' : '';
      $cid = $next++; $pid = $next++;
      $obj[$cid] = ['<< /Length ' . strlen($data) . $filter . ' >>', $data];
      $obj[$pid] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $this->W . ' ' . $this->H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>' . $img . ' >> /Contents ' . $cid . ' 0 R >>';
      $kids[] = "$pid 0 R";
    }
    $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($obj); $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
    foreach ($obj as $id => $o) { $off[$id] = strlen($out); $out .= "$id 0 obj\n" . (is_array($o) ? $o[0] . "\nstream\n" . $o[1] . "\nendstream" : $o) . "\nendobj\n"; }
    $x = strlen($out); $max = max(array_keys($obj));
    $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n"; for ($i = 1; $i <= $max; $i++) $out .= isset($off[$i]) ? sprintf("%010d 00000 n \n", $off[$i]) : "0000000000 65535 f \n";
    return $out . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info << /Producer (WDOS) /Title (" . self::esc(self::enc($this->title)) . ") >> >>\nstartxref\n$x\n%%EOF";
  }
}
