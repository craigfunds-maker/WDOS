<?php
declare(strict_types=1);
/* v109.124: routes for engagement: what a person does with what HQ sent, the email links, polls, forms, and HQ's reports. */

/* ---- the email links: the picture that says it was opened, and the button ---- */
route('GET', '/t/o/([a-f0-9]{24})\.gif', function ($tok) {
  try { $r = row('SELECT kind, ref_id, user_id FROM eng_recipients WHERE token=?', [$tok]); if ($r && (!function_exists('priv_allowed') || priv_allowed('email_tracking', (int) $r['user_id']))) eng_event((string) $r['kind'], (int) $r['ref_id'], (int) $r['user_id'], 'email_open'); } catch (PDOException $e) { }
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: image/gif'); header('Cache-Control: no-store, max-age=0');
  echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'); exit;
});
route('GET', '/t/c/([a-f0-9]{24})', function ($tok) {
  $to = app_origin() . '/#/';
  try { $r = row('SELECT kind, ref_id, user_id FROM eng_recipients WHERE token=?', [$tok]);
    if ($r) { if (!function_exists('priv_allowed') || priv_allowed('email_tracking', (int) $r['user_id'])) { eng_event((string) $r['kind'], (int) $r['ref_id'], (int) $r['user_id'], 'email_click'); eng_event((string) $r['kind'], (int) $r['ref_id'], (int) $r['user_id'], 'email_open'); } $to = app_origin() . '/' . eng_url((string) $r['kind'], (int) $r['ref_id']); } } catch (PDOException $e) { }
  while (ob_get_level()) ob_end_clean();
  header('Location: ' . $to, true, 302); header('Cache-Control: no-store'); exit;
});

/* ---- what she does inside WDOS ---- */
const ENG_TRACK = ['video_play', 'video_q', 'captions', 'transcript', 'seen'];
route('POST', '/announcements/(\d+)/track', function ($id) {
  $u = require_user(); if (is_hq($u)) return ['ok' => true];
  $e = (string) (body()['event'] ?? ''); $d = mb_substr(preg_replace('/[^a-z0-9_-]/i', '', (string) (body()['detail'] ?? '')) ?? '', 0, 20);
  if (!in_array($e, ENG_TRACK, true)) fail(422, 'Unknown action.', 'event');
  if ($e === 'video_q' && !in_array($d, ['25', '50', '75', '100'], true)) fail(422, 'Unknown action.', 'event');
  if (!ann_user_can($u, (int) $id)) fail(404, 'That announcement was not found.', 'not_found');
  eng_event('announcement', (int) $id, (int) $u['id'], $e, $d);
  return ['ok' => true];
});
route('POST', '/announcements/(\d+)/polls/(\d+)/vote', function ($id, $pid) {
  $u = require_user(); if (is_hq($u)) fail(403, 'HQ sees the results; leaders answer the poll.', 'forbidden');
  if (!ann_user_can($u, (int) $id)) fail(404, 'That announcement was not found.', 'not_found');
  $p = row('SELECT * FROM ann_polls WHERE id=? AND announcement_id=?', [(int) $pid, (int) $id]); if (!$p) fail(404, 'That poll was not found.', 'not_found');
  $opts = json_decode((string) $p['options'], true) ?: []; $ch = array_values(array_unique(array_map('intval', (array) (body()['choice'] ?? []))));
  if (!$ch) fail(422, 'Choose an answer.', 'choice');
  if (!(int) $p['multi'] && count($ch) > 1) fail(422, 'Choose one answer.', 'choice');
  foreach ($ch as $c) if (!isset($opts[$c])) fail(422, 'Choose an answer.', 'choice');
  q('INSERT INTO ann_poll_votes (poll_id,user_id,choice,voted_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE choice=VALUES(choice), voted_at=VALUES(voted_at)', [(int) $pid, (int) $u['id'], json_encode($ch), now()]);
  eng_event('announcement', (int) $id, (int) $u['id'], 'poll', (string) (int) $pid);
  return ['ok' => true] + ann_extras($u, (int) $id);
});
route('POST', '/announcements/(\d+)/form', function ($id) {
  $u = require_user(); if (is_hq($u)) fail(403, 'HQ sees the answers; leaders fill in the form.', 'forbidden');
  if (!ann_user_can($u, (int) $id)) fail(404, 'That announcement was not found.', 'not_found');
  $f = row('SELECT * FROM ann_forms WHERE announcement_id=? LIMIT 1', [(int) $id]); if (!$f) fail(404, 'That form was not found.', 'not_found');
  if ($f['closes_at'] !== null && strtotime($f['closes_at'] . ' UTC') < time()) fail(409, 'This form is closed.', 'closed');
  $ans = ann_form_check(json_decode((string) $f['questions'], true) ?: [], (array) (body()['answers'] ?? []));
  $first = !val('SELECT 1 FROM ann_form_answers WHERE form_id=? AND user_id=?', [(int) $f['id'], (int) $u['id']]);
  q('INSERT INTO ann_form_answers (form_id,user_id,answers,answered_at,updated_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE answers=VALUES(answers), updated_at=VALUES(updated_at)', [(int) $f['id'], (int) $u['id'], json_encode($ans, JSON_UNESCAPED_UNICODE), now(), now()]);
  eng_event('announcement', (int) $id, (int) $u['id'], 'form', (string) (int) $f['id']);
  if ($first) { try { eng_form_ack($u, (int) $id, $f); } catch (Throwable $e) { error_log('[wdos form ack] ' . $e->getMessage()); } }      // v109.127: acknowledged once, with the next steps
  return ['ok' => true, 'first' => $first];
});

/* ---- HQ: before sending ---- */
/** Who a message would reach: how many, which languages they read, and the email credits it needs. */
route('POST', '/hq/announcements/preview', function () {
  $me = require_hq(); [, $w, $p] = audience_from_request($me);
  $c = ann_lang_counts($w, $p);
  $emails = (int) val("SELECT COUNT(*) FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE ($w) AND u.email LIKE '%@%' AND u.email NOT LIKE '%.invalid'", $p);
  $leaders = (int) val("SELECT COUNT(*) FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE ($w) AND EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL)", $p);
  return ['people' => $c['people'], 'leaders' => $leaders, 'langs' => $c['langs'], 'other_langs' => $c['other'], 'emails' => $emails, 'email_credits_left' => mail_configured() ? eng_mail_left() : 0, 'mail_on' => mail_configured()];
});
/** Translate what HQ wrote into the languages she chose, for her to read and correct before sending. Nothing is stored. */
route('POST', '/hq/announcements/translate', function () {
  require_hq(); $b = body(); $title = str_in('title', 160); $text = str_in('body', 4000);
  if (mb_strlen($title) < 3) fail(422, 'Write the title first.', 'title');
  $langs = array_values(array_intersect((array) ($b['langs'] ?? []), NOTE_LANGS)); if (!$langs) fail(422, 'Choose a language.', 'lang');
  if (!class_exists('Ai') || !Ai::enabled()) fail(503, 'Translation is not available right now. Write the other-language versions by hand, or send in English.', 'ai_off');
  $out = []; $failed = [];
  foreach ($langs as $l) { $t = ann_ai_translate($l, ['title' => $title, 'body' => $text]); if ($t) $out[$l] = ['title' => mb_substr((string) $t['title'], 0, 160), 'body' => mb_substr((string) ($t['body'] ?? ''), 0, 4000)]; else $failed[] = $l; }
  return ['ok' => true, 'texts' => $out, 'failed' => $failed];
});

/* ---- HQ: reports ---- */
route('GET', '/hq/engagement', function () { require_hq(); return ['items' => eng_list(), 'policy_below' => (int) round(100 * eng_policy_rate())]; });
route('GET', '/hq/engagement/(announcement|minutes)/(\d+)', function ($k, $id) { require_hq(); return eng_report($k, (int) $id); });
route('GET', '/hq/engagement/(announcement|minutes)/(\d+)/report\.pdf', function ($k, $id) { require_hq(); eng_pdf($k, (int) $id); });
route('GET', '/hq/engagement/(announcement|minutes)/(\d+)/people\.csv', function ($k, $id) {
  require_hq(); $d = eng_report($k, (int) $id);
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="engagement-' . $k . '-' . (int) $id . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['Name', 'Group', 'Level', 'Needs HQ attention', 'Leadership role', 'Network', 'Country', 'Reads', 'Email', 'Email opened', 'Email button pressed', 'Seen in WDOS', 'Video started', 'Video watched %', 'Captions', 'Read transcript', 'Answered poll', 'Filled form', 'Confirmed read', 'Files opened', 'Reminders', 'Last reminder', 'Done', 'Last activity']);
  foreach ($d['people'] as $x) fputcsv($o, [$x['name'], $x['group'], $x['level'], $x['exception'] ? 'yes' : '', $x['title'], $x['network'], $x['country'], implode(' ', $x['langs']), $x['email'], $x['email_opened'] ?? '', $x['email_clicked'] ?? '', $x['seen'] ?? '', $x['video_started'] ? 'yes' : '', $x['video'] ?: '', $x['captions'], $x['transcript'] ? 'yes' : '', $x['voted'] ?? '', $x['form'] ?? '', $x['confirmed'] ?? '', $x['files'], $x['reminders'], $x['last_reminder'] ?? '', $x['done'] ? 'yes' : 'no', $x['last_activity'] ?? '']);
  fclose($o); exit;
});
/** Everyone's answers to the form, one row each. */
route('GET', '/hq/engagement/announcement/(\d+)/form\.csv', function ($id) {
  require_hq(); $f = row('SELECT * FROM ann_forms WHERE announcement_id=? LIMIT 1', [(int) $id]); if (!$f) fail(404, 'This message has no form.', 'not_found');
  $qs = json_decode((string) $f['questions'], true) ?: [];
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="form-answers-' . (int) $id . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, array_merge(['Name', 'Network', 'Country', 'Answered'], array_column($qs, 'label')));
  foreach (rows('SELECT a.answers, a.updated_at, u.first_name, u.last_name, u.network, u.country_code, u.is_demo FROM ann_form_answers a JOIN users u ON u.id=a.user_id WHERE a.form_id=? ORDER BY a.answered_at', [(int) $f['id']]) as $a) {
    $v = json_decode((string) $a['answers'], true) ?: []; $row = [trim($a['first_name'] . ' ' . $a['last_name']) . ((int) $a['is_demo'] ? ' (demo)' : ''), $a['network'], function_exists('country_name') ? country_name((string) $a['country_code']) : $a['country_code'], $a['updated_at']];
    foreach ($qs as $q) { $x = $v[$q['id']] ?? ''; $row[] = eng_answer_text($q, $x); }
    fputcsv($o, $row);
  }
  fclose($o); exit;
});
/** HQ reminds now those who have not done it (at most once a day per item; nobody gets more than three reminders for one item). */
route('POST', '/hq/engagement/(announcement|minutes)/(\d+)/remind', function ($k, $id) {
  $me = require_hq(); eng_item($k, (int) $id);
  $n = eng_remind($k, (int) $id, 3, 2000, false);
  log_activity((int) $me['id'], null, 'engagement_remind', $k . ' ' . $id . ': ' . $n);
  return ['ok' => true, 'reminded' => $n];
});
/** v109.133: HQ schedules (or cancels) one follow-up to everyone who has not seen the item, at a set time. */
route('POST', '/hq/engagement/(announcement|minutes)/(\d+)/followup', function ($k, $id) {
  $me = require_hq(); eng_item($k, (int) $id); $b = body();
  if (!empty($b['cancel'])) { eng_hq_followup_set($k, (int) $id, null); log_activity((int) $me['id'], null, 'engagement_followup', "$k $id cancelled"); return ['ok' => true, 'followup' => null]; }
  $ts = strtotime((string) ($b['at'] ?? '')); if (!$ts || $ts < time() - 60 || $ts > time() + 30 * 86400) fail(422, 'Choose a time in the next 30 days.', 'at');
  $f = ['at' => gmdate('Y-m-d H:i:s', $ts), 'by' => (int) $me['id'], 'done' => null, 'sent' => 0];
  eng_hq_followup_set($k, (int) $id, $f); log_activity((int) $me['id'], null, 'engagement_followup', "$k $id at " . $f['at']);
  return ['ok' => true, 'followup' => $f];
});
/** HQ turns the automatic follow-up of one item on or off. */
route('POST', '/hq/engagement/(announcement|minutes)/(\d+)/smart', function ($k, $id) {
  require_hq(); eng_item($k, (int) $id); $on = !empty(body()['on']);
  q('UPDATE eng_items SET smart=? WHERE kind=? AND ref_id=?', [$on ? 1 : 0, $k, (int) $id]);
  if (in_array((int) (body()['after_h'] ?? 0), [24, 48, 72, 96], true)) q('UPDATE eng_items SET first_after_h=? WHERE kind=? AND ref_id=?', [(int) body()['after_h'], $k, (int) $id]);      // v109.127
  if ($k === 'announcement') q('UPDATE announcements SET smart_followup=? WHERE id=?', [$on ? 1 : 0, (int) $id]);
  return ['ok' => true, 'smart' => $on];
});
