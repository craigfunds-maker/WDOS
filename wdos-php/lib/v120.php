<?php
declare(strict_types=1);
/* v109.120 routes (functions: v120_fns.php): the Leaders Document Repository, the HQ view of every file sent to leaders,
 * search across WDOS for HQ, and the staff activity log. */

/* ------------------------------------------------------------- the leader's repository -- */
route('GET', '/repository', function () {
  $u = require_user(); $items = ld_items_for($u); $lang = (string) ($u['lang'] ?? 'en');
  foreach ($items as &$it) { if ($it['why'] !== '') $it['why'] = ld_in_lang($it['why'], $lang); if ($it['summary'] !== '') $it['summary'] = ld_in_lang($it['summary'], $lang); } unset($it);
  $new = count(array_filter($items, fn($i) => !$i['opened_at']));
  return ['items' => $items, 'not_opened' => $new, 'first_name' => (string) $u['first_name'], 'ai' => ld_ai_on()];
});
/** Ask the AI about one file she received: the answer comes from the file only, in her language. */
route('POST', '/repository/(\d+)/(\d+)/ask', function ($ann, $fid) {
  $u = require_user(); $ann = (int) $ann; $fid = (int) $fid;
  if (!function_exists('ann_file_can') || !ann_file_can($u, $ann, $fid)) fail(404, 'That file was not found, or it was not sent to you.', 'not_found');
  $qn = str_in('question', 500); if (mb_strlen($qn) < 3) fail(422, 'Type your question first.', 'question');
  if (!ld_ai_on()) fail(409, 'The AI helper is switched off at the moment.', 'ai_off');
  $f = ld_files('a.id=? AND l.file_id=?', [$ann, $fid])[0] ?? null; if (!$f) fail(404, 'That file was not found.', 'not_found');
  $text = ld_text($fid); $lang = (string) ($u['lang'] ?? 'en'); $langName = ['fr' => 'French', 'pt' => 'Portuguese', 'ar' => 'Arabic', 'sw' => 'Swahili', 'ha' => 'Hausa', 'ig' => 'Igbo', 'yo' => 'Yoruba'][$lang] ?? 'English';
  $sys = "You help a WODDI volunteer leader understand a file WODDI HQ sent her. Answer ONLY from the material. If the answer is not in it, say so kindly and suggest she asks her coordinator. Be short and warm, in plain $langName, at most 120 words.";
  $mat = "Message: {$f['title']}\n" . mb_substr((string) $f['body'], 0, 1200) . "\nFile: {$f['name']}\n" . ($text !== '' ? $text : '(The text of this file is not available.)');
  try { $r = Ai::chat('leader_doc_ask', $sys, "=== MATERIAL ===\n$mat\n=== END ===\nHer question: $qn", ['class' => 'aggregate', 'max_tokens' => 400, 'ttl' => 7 * 86400, 'user_id' => (int) $u['id']]); }
  catch (Throwable $e) { $r = ['ok' => false]; }
  if (!($r['ok'] ?? false)) fail(503, 'The AI helper could not answer just now. Please try again in a minute.', 'ai_failed');
  log_activity((int) $u['id'], null, 'asked_about_document', mb_substr($qn, 0, 200), 'document', $fid);
  return ['answer' => (string) $r['text']];
});

/* ------------------------------------------------------------ HQ: files sent to leaders -- */
route('GET', '/hq/leader-docs', function () {
  require_hq(); $items = ld_hq_list();
  $t = ['files' => count($items), 'sent_to' => array_sum(array_column($items, 'sent_to')), 'opened' => array_sum(array_column($items, 'opened')), 'finished' => array_sum(array_column($items, 'finished')), 'reminders' => array_sum(array_column($items, 'reminders'))];
  $t['open_rate'] = $t['sent_to'] ? (int) round(100 * $t['opened'] / $t['sent_to']) : 0;
  return ['items' => $items, 'totals' => $t, 'ai' => ld_ai_on(), 'reminder_rules' => ['wait_days' => LD_WAIT_DAYS, 'gap_days' => LD_NUDGE_GAP_DAYS, 'max' => LD_NUDGE_MAX, 'person_gap_days' => LD_PERSON_GAP_DAYS]];
});
route('GET', '/hq/leader-docs/(\d+)/(\d+)', function ($ann, $fid) {
  require_hq(); $f = array_values(array_filter(ld_hq_list(), fn($x) => $x['ann_id'] === (int) $ann && $x['file_id'] === (int) $fid))[0] ?? null;
  if (!$f) fail(404, 'That file was not found.', 'not_found');
  return ['item' => $f, 'people' => ld_hq_people((int) $ann, (int) $fid)];
});
route('GET', '/hq/leader-docs/(\d+)/(\d+)/people\.csv', function ($ann, $fid) {
  require_hq(); $people = ld_hq_people((int) $ann, (int) $fid); $name = (string) val('SELECT name FROM doc_files WHERE id=?', [(int) $fid]);
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="readers-' . preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($name, PATHINFO_FILENAME)) . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['Name', 'Position', 'Network', 'Country', 'WDOS language', 'Saw the message', 'First opened the file', 'Last opened', 'Times opened', 'Read to the end', 'Reminders sent', 'Last reminder']);
  foreach ($people as $p) fputcsv($o, [$p['name'], $p['title'], $p['network'], $p['country'], $p['lang'], $p['saw_at'] ?? '', $p['opened_at'] ?? '', $p['last_at'] ?? '', $p['times'], $p['finished_at'] ?? '', $p['reminders'], $p['reminded_at'] ?? '']);
  exit;
});
/** HQ writes why it matters (it then goes in every reminder), or asks the AI for a draft to check. */
route('POST', '/hq/leader-docs/(\d+)/(\d+)/why', function ($ann, $fid) {
  $me = require_hq(); $ann = (int) $ann; $fid = (int) $fid;
  if (!ld_files('a.id=? AND l.file_id=?', [$ann, $fid])) fail(404, 'That file was not found.', 'not_found');
  if (!empty(body()['ai'])) {
    $w = ld_ai_draft($ann, $fid, 'why'); $s = ld_ai_draft($ann, $fid, 'summary');
    if ($w === null) fail(503, 'The AI could not draft it just now. Write it yourself, or try again in a minute.', 'ai_failed');
    ld_meta_set($ann, $fid, ['why' => $w, 'why_by' => 'ai'] + ($s !== null ? ['summary' => $s, 'summary_at' => now()] : []), (int) $me['id']);
    return ['ok' => true, 'why' => $w, 'why_by' => 'ai', 'summary' => $s];
  }
  $why = str_in('why', 600); $sum = trim(mb_substr((string) (body()['summary'] ?? ''), 0, 1200));
  ld_meta_set($ann, $fid, ['why' => $why, 'why_by' => $why === '' ? '' : 'hq'] + (array_key_exists('summary', body()) ? ['summary' => $sum, 'summary_at' => now()] : []), (int) $me['id']);
  return ['ok' => true];
});
/** HQ reminds everyone who has not opened one file, now (the limits per file still hold). */
route('POST', '/hq/leader-docs/(\d+)/(\d+)/remind', function ($ann, $fid) {
  require_hq(); $n = ld_nudge_tick((int) $ann, (int) $fid);
  return ['ok' => true, 'reminded' => $n];
});

/* ----------------------------------------------------------------------- HQ search -- */
route('GET', '/hq/search', function () {
  $me = require_hq(); $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 120);
  if (mb_strlen($q) < 2) return ['groups' => [], 'total' => 0, 'q' => $q];
  $r = gs_search($me, $q) + ['q' => $q];
  log_activity((int) $me['id'], null, 'searched', $q);
  return $r;
});

/* ------------------------------------------------------------- staff activity log -- */
route('GET', '/hq/staff/activity', function () { $me = require_hq(); return sa_list($me, $_GET); });
route('GET', '/hq/staff/activity\.csv', function () {
  $me = require_hq(); $d = sa_list($me, $_GET);
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="wdos-staff-activity-' . $d['from'] . '-to-' . $d['to'] . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['When (GMT)', 'Staff member', 'What', 'About', 'Detail', 'Result']);
  foreach ($d['items'] as $r) fputcsv($o, [$r['at'], $r['who'], $r['what'], $r['subject'], $r['detail'], (int) $r['status'] >= 400 ? 'Refused (' . $r['status'] . ')' : 'Done']);
  exit;
});
