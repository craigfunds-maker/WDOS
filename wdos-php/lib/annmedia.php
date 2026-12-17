<?php
declare(strict_types=1);
/* v109.111: routes for files on messages to the networks, and read tracking. Functions in annmedia_fns.php. */

/** HQ uploads a file for a message she is writing: a document, picture, recording or video. It is attached when she sends. */
route('POST', '/hq/announcements/files', function () {
  $me = require_hq(); $b = body();
  $bin = upload_bytes($me, (string) ($b['data'] ?? ''), SEND_MAX + 1000);      // v109.120: up to 40 MB, videos included
  $f = doc_store($me, mb_substr(basename((string) ($b['file_name'] ?? 'file')), 0, 190), $bin, false, false, true, SEND_MAX);
  return ['ok' => true, 'file' => $f + ['lang' => '']];
});
/** Who received a message, who saw it, opened each file and read it to the end. */
route('GET', '/hq/announcements/(\d+)/reads', function ($id) { require_hq(); return ann_reads((int) $id); });
route('GET', '/hq/announcements/(\d+)/reads\.csv', function ($id) {
  require_hq(); $d = ann_reads((int) $id);
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="message-' . (int) $id . '-readers.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['Name', 'Network', 'Country', 'WDOS language', 'Copies received', 'Seen message', 'Opened a file', 'Read a document to the end', 'Confirmed read']);
  foreach ($d['people'] as $p) {
    $op = array_filter(array_column($p['files'], 'opened_at')); $fi = array_filter(array_column($p['files'], 'finished_at'));
    fputcsv($o, [$p['name'], $p['network'], $p['country'], $p['lang'], implode(' ', $p['copies']), $p['seen_at'] ?? '', $op ? min($op) : '', $fi ? min($fi) : '', $p['confirmed_at'] ?? '']);
  }
  fclose($o); exit;
});
/** She saw these messages on her screen. */
route('POST', '/announcements/seen', function () {
  $u = require_user(); if (is_hq($u)) return ['ok' => true];
  foreach (array_slice((array) (body()['ids'] ?? []), 0, 40) as $id) { $id = (int) $id; if ($id > 0 && ann_user_can($u, $id)) ann_mark($id, (int) $u['id']); }
  return ['ok' => true];
});
/** A file of a message, read inside WDOS. A Word document comes back as HTML; anything else as itself (inline). Opening is recorded. */
route('GET', '/announcements/(\d+)/files/(\d+)', function ($id, $fid) {
  $u = require_user(); $id = (int) $id; $fid = (int) $fid;
  if (!ann_file_can($u, $id, $fid)) fail(404, 'That file was not found, or it was not sent to you.', 'not_found');
  if (!is_hq($u)) ann_mark($id, (int) $u['id'], $fid);
  $mime = (string) val('SELECT mime FROM doc_files WHERE id=?', [$fid]);
  if (empty($_GET['dl']) && $mime === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
    $html = doc_html_cached($fid);
    if ($html !== '') {
      while (ob_get_level()) ob_end_clean();
      header('Content-Type: text/html; charset=utf-8'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=300');
      header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'");
      echo '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>'; exit;
    }
  }
  doc_send($fid, !empty($_GET['dl']));
});
/** She scrolled to the end of a document. */
route('POST', '/announcements/(\d+)/files/(\d+)/end', function ($id, $fid) {
  $u = require_user(); if (is_hq($u)) return ['ok' => true];
  if (!ann_file_can($u, (int) $id, (int) $fid)) fail(404, 'That file was not found.', 'not_found');
  ann_mark((int) $id, (int) $u['id'], (int) $fid, true);
  return ['ok' => true];
});
