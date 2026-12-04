<?php
declare(strict_types=1);
/* v109.105: the HQ Leadership Intelligence Report downloads (PDF and Excel), HQ only. Loaded after the screens whose figures it reuses. */
function hr_filters(): array {
  $net = strtoupper((string) ($_GET['network'] ?? '')); $net = in_array($net, ['WGMN', 'WNNN'], true) ? $net : '';
  $cc = strtoupper((string) ($_GET['country'] ?? '')); $cc = preg_match('/^[A-Z]{2}$/', $cc) ? $cc : '';
  return [$net, $cc];
}
route('GET', '/hq/report/intelligence', function () {
  $me = require_hq(); [$net, $cc] = hr_filters(); throttle('hqreport:' . (int) $me['id'], 30, 3600); throttle_hit('hqreport:' . (int) $me['id']);
  $d = hr_data($net, $cc); $ai = hr_ai($d);
  $name = 'WODDI-leadership-report-' . ($net ?: 'both') . ($cc ? '-' . $cc : '') . '-' . gmdate('Y-m-d');
  log_activity((int) $me['id'], null, 'hq_report', ($_GET['format'] ?? 'pdf') . ' · ' . $d['scope']['network'] . ' · ' . $d['scope']['country'], 'report', 0);
  if (($_GET['format'] ?? 'pdf') === 'xlsx') { if (!class_exists('ZipArchive')) fail(501, 'The server cannot build Excel files (ZipArchive is missing). Download the PDF.', 'no_zip'); hr_xlsx($d, $ai)->output($name . '.xlsx'); }
  hr_pdf($d, $ai)->output($name . '.pdf');
});
/** The same figures as JSON, for the screen and for tests. */
route('GET', '/hq/report/intelligence/figures', function () {
  require_hq(); [$net, $cc] = hr_filters(); $d = hr_data($net, $cc); unset($d['leaders']);
  foreach ($d['countries'] as &$c) unset($c['regions']); unset($c);
  return $d;
});
