<?php
declare(strict_types=1);
/* v109.127: routes for the video campaigns (see campaign_fns.php). Public: the page, its video, counts and the form. HQ: campaigns,
 * their links and figures, the forms received and their stages. HQ routes need the 'campaigns' area (lib/v109_fns.php). */

/* ---- public ---- */
route('GET', '/public/w/([a-z0-9-]{3,40})', function ($code) {
  $c = camp_by_code($code, false);
  $u = current_user(); $hq = $u && is_hq($u);
  if ($c['status'] !== 'live' && !$hq) fail(404, 'This page is not open. Check the link, or ask the person who shared it.', 'not_found');
  return camp_public($c) + ['preview' => $c['status'] !== 'live', 'signed_in' => $u ? ['first_name' => $u['first_name'], 'network' => $u['network'], 'hq' => $hq] : null];
});
route('POST', '/public/w/([a-z0-9-]{3,40})/stat', function ($code) {
  $c = camp_by_code($code, false); if ($c['status'] !== 'live') return ['ok' => true];      // HQ previews are not counted
  $ev = (string) (body()['event'] ?? ''); if (!in_array($ev, CAMP_EVENTS, true) || $ev === 'submit') fail(422, 'Unknown action.', 'event');
  $bucket = 'camp:' . substr(hash('sha256', client_ip() . '|' . gmdate('Y-m-d-H')), 0, 24);      // a page that keeps sending is ignored; the address itself is not kept
  try { throttle($bucket, 120, 3600); throttle_hit($bucket); } catch (Throwable $e) { return ['ok' => true]; }
  camp_stat((int) $c['id'], (string) (body()['channel'] ?? ''), $ev);
  return ['ok' => true];
});
route('POST', '/public/w/([a-z0-9-]{3,40})/submit', function ($code) {
  $c = camp_by_code($code, false);
  $u = current_user(); if ($c['status'] !== 'live' && !($u && is_hq($u))) fail(404, 'This page is not open. Check the link, or ask the person who shared it.', 'not_found');
  $bucket = 'intake:' . substr(hash('sha256', client_ip()), 0, 24); throttle($bucket, 60, 3600); throttle_hit($bucket);      // generous: women at one event often share one connection
  if (trim((string) (body()['website'] ?? '')) !== '') return ['ok' => true, 'ref' => 'WD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7))];      // a box only robots fill
  $r = intake_submit($c, body(), (string) (body()['channel'] ?? ''));
  return ['ok' => true, 'ref' => $r['ref'], 'again' => $r['again']];      // the same reply for everyone, member or not
});
function camp_video_or_404(string $code): array {
  $c = camp_by_code($code, false); $u = current_user();
  if ($c['status'] !== 'live' && !($u && is_hq($u))) fail(404, 'This page is not open.', 'not_found');
  $v = $c['video_id'] ? row("SELECT * FROM ann_videos WHERE id=? AND status='ready'", [(int) $c['video_id']]) : null; if (!$v) fail(404, 'This page has no video.', 'not_found');
  return $v;
}
route('GET', '/public/w/([a-z0-9-]{3,40})/stream', function ($code) { $v = camp_video_or_404($code); send_file_range(av_file((int) $v['id']), (string) $v['mime'], !empty($_GET['download']) ? (($v['title'] ?: 'WODDI video') . '.mp4') : ''); });
route('GET', '/public/w/([a-z0-9-]{3,40})/poster', function ($code) { $v = camp_video_or_404($code); send_file_range(av_poster_file((int) $v['id']), 'image/jpeg'); });
route('GET', '/public/w/([a-z0-9-]{3,40})/captions/([a-z]{2,3})\.vtt', function ($code, $lang) {
  $v = camp_video_or_404($code); while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/vtt; charset=utf-8'); header('Cache-Control: public, max-age=300'); echo av_vtt((int) $v['id'], $lang); exit;
});
route('GET', '/public/w/([a-z0-9-]{3,40})/transcript', function ($code) {
  $v = camp_video_or_404($code); $l = preg_match('/^[a-z]{2,3}$/', (string) ($_GET['lang'] ?? '')) ? $_GET['lang'] : (string) $v['speech_lang'];
  if (!val('SELECT 1 FROM ann_video_cues WHERE video_id=? AND lang=? LIMIT 1', [(int) $v['id'], $l])) $l = (string) $v['speech_lang'];
  return ['lang' => $l, 'lines' => array_map(fn($c) => ['at' => (int) $c['start_ms'], 'text' => $c['text']], rows('SELECT start_ms, text FROM ann_video_cues WHERE video_id=? AND lang=? ORDER BY seq', [(int) $v['id'], $l]))];
});

/* ---- HQ: campaigns ---- */
route('GET', '/hq/campaigns', function () {
  require_hq(); $out = [];
  foreach (rows('SELECT * FROM campaigns ORDER BY created_at DESC LIMIT 200') as $c) {
    $s = row("SELECT COALESCE(SUM(CASE WHEN event='visit' THEN n END),0) visits, COALESCE(SUM(CASE WHEN event='play' THEN n END),0) plays, COALESCE(SUM(CASE WHEN event='q50' THEN n END),0) half FROM campaign_stats WHERE campaign_id=?", [(int) $c['id']]);
    $out[] = camp_shape($c) + ['visits' => (int) $s['visits'], 'plays' => (int) $s['plays'], 'half' => (int) $s['half'], 'forms' => (int) val('SELECT COUNT(*) FROM intakes WHERE campaign_id=?', [(int) $c['id']])];
  }
  $owners = []; foreach (['membership', 'eoi'] as $g) foreach (['WGMN', 'WNNN'] as $n) $owners[$g . '_' . $n] = (int) (val('SELECT v FROM app_settings WHERE k=?', ['intake_owner_' . $g . '_' . $n]) ?? 0) ?: null;
  return ['campaigns' => $out, 'kinds' => CAMP_KINDS, 'channels' => CAMP_CHANNELS, 'owners' => $owners,
    'staff' => array_map(fn($x) => ['id' => (int) $x['id'], 'name' => trim($x['first_name'] . ' ' . $x['last_name'])], rows("SELECT id, first_name, last_name FROM users WHERE role IN ('hq_admin','super_admin') AND status='active' AND is_demo=0 ORDER BY first_name"))];
});
route('POST', '/hq/campaigns', function () {
  $me = require_hq(); $b = body(); $id = (int) ($b['id'] ?? 0);
  $title = str_in('title', 190); if (mb_strlen($title) < 3) fail(422, 'Give the campaign a title.', 'title');
  $kind = isset(CAMP_KINDS[$b['kind'] ?? '']) ? (string) $b['kind'] : 'video';
  $code = strtolower(trim((string) ($b['code'] ?? ''))); $code = trim((string) preg_replace('/[^a-z0-9]+/', '-', $code), '-');
  if (!preg_match('/^[a-z0-9-]{3,40}$/', $code)) fail(422, 'The link name needs 3 to 40 letters, numbers or dashes, for example founder-membership.', 'code');
  if (val('SELECT 1 FROM campaigns WHERE code=? AND id<>?', [$code, $id])) fail(409, 'Another campaign already uses this link name. Choose another.', 'code');
  $net = in_array($b['network'] ?? '', ['WGMN', 'WNNN'], true) ? (string) $b['network'] : '';
  $status = in_array($b['status'] ?? '', ['draft', 'live', 'closed'], true) ? (string) $b['status'] : 'draft';
  $vid = !empty($b['video_id']) ? (int) $b['video_id'] : null;
  if ($vid) { $v = row('SELECT * FROM ann_videos WHERE id=?', [$vid]); if (!$v || $v['status'] !== 'ready') fail(422, 'The video has not finished uploading. Wait for it, or remove it.', 'video');
    if ($v['announcement_id'] !== null) fail(422, 'That video is on an announcement. Upload it again for this page.', 'video');
    if (val('SELECT 1 FROM campaigns WHERE video_id=? AND id<>?', [$vid, $id])) fail(422, 'That video is on another campaign. Upload it again for this page.', 'video'); }
  if ($status === 'live' && !$vid && $kind === 'video') fail(422, 'A video-only page needs its video before it goes live.', 'video');
  $args = [$code, $title, $kind, $net, $vid, mb_substr(trim((string) ($b['intro'] ?? '')), 0, 3000), str_in('cta', 190), $status, !empty($b['test']) ? 1 : 0, now()];
  if ($id) { camp_get($id); q('UPDATE campaigns SET code=?, title=?, kind=?, network=?, video_id=?, intro=?, cta=?, status=?, is_test=?, updated_at=? WHERE id=?', array_merge($args, [$id])); }
  else $id = ins('INSERT INTO campaigns (code,title,kind,network,video_id,intro,cta,status,is_test,updated_at,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', array_merge($args, [(int) $me['id'], now()]));
  log_activity((int) $me['id'], null, 'campaign_save', $code . ' ' . $status);
  return ['ok' => true, 'campaign' => camp_shape(camp_get($id))];
});
route('GET', '/hq/campaigns/(\d+)', function ($id) { require_hq(); return camp_report((int) $id); });
/** Delete a campaign: its page, its video file and its figures. Its forms go with it (they are listed first, so nothing is lost by surprise). */
route('POST', '/hq/campaigns/(\d+)/delete', function ($id) {
  $me = require_hq(); $c = camp_get((int) $id); $n = (int) val('SELECT COUNT(*) FROM intakes WHERE campaign_id=?', [(int) $id]); $real = (int) val('SELECT COUNT(*) FROM intakes WHERE campaign_id=? AND is_test=0', [(int) $id]);
  if ($real > 0 && $me['role'] !== 'super_admin') fail(403, 'This campaign has real forms. Only a super administrator deletes it (the forms are deleted with it).', 'forbidden');
  if ($real > 0 && (string) (body()['confirm'] ?? '') !== $c['code']) fail(422, 'Type the link name to confirm. ' . $real . ' real forms will be deleted with it.', 'confirm');
  foreach (rows('SELECT id FROM intakes WHERE campaign_id=?', [(int) $id]) as $x) q('DELETE FROM intake_log WHERE intake_id=?', [(int) $x['id']]);
  q('DELETE FROM intakes WHERE campaign_id=?', [(int) $id]); q('DELETE FROM campaign_stats WHERE campaign_id=?', [(int) $id]);
  if ($c['video_id']) { $vid = (int) $c['video_id']; q('DELETE FROM ann_video_cues WHERE video_id=?', [$vid]); @unlink(av_file($vid)); @unlink(av_poster_file($vid)); q("DELETE FROM ann_item_texts WHERE owner='video' AND owner_id=?", [$vid]); q('DELETE FROM ann_videos WHERE id=?', [$vid]); }
  q('DELETE FROM campaigns WHERE id=?', [(int) $id]);
  log_activity((int) $me['id'], null, 'campaign_delete', $c['code'] . ' (' . $n . ' forms)');
  return ['ok' => true, 'deleted_forms' => $n];
});
/** Who follows up each kind of form, per network (new forms are assigned to her and she is told). */
route('POST', '/hq/campaigns/owners', function () {
  $me = require_hq(); $b = body();
  foreach (['membership', 'eoi'] as $g) foreach (['WGMN', 'WNNN'] as $n) { $k = $g . '_' . $n; if (!array_key_exists($k, $b)) continue; $v = (int) $b[$k];
    if ($v && !val("SELECT 1 FROM users WHERE id=? AND role IN ('hq_admin','super_admin') AND status='active'", [$v])) fail(422, 'Choose an HQ staff member.', $k);
    q('INSERT INTO app_settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', ['intake_owner_' . $k, (string) $v]); }
  log_activity((int) $me['id'], null, 'intake_owners', json_encode($b));
  return ['ok' => true];
});

/* ---- HQ: the forms received ---- */
route('GET', '/hq/intakes', function () {
  require_hq(); [$w, $p] = intake_filter();
  $list = array_map('intake_shape', rows("SELECT * FROM intakes WHERE $w ORDER BY created_at DESC LIMIT 2000", $p));
  $sum = row("SELECT COUNT(*) n, COALESCE(SUM(status NOT IN ('" . implode("','", INTAKE_CLOSED) . "')),0) open, COALESCE(SUM(status NOT IN ('" . implode("','", INTAKE_CLOSED) . "') AND status_at < ?),0) overdue FROM intakes WHERE $w", array_merge([gmdate('Y-m-d H:i:s', time() - 3 * 86400)], $p));
  $plq = "kind<>'membership' AND status='registered' AND user_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM seats s WHERE s.user_id=intakes.user_id AND s.ends_at IS NULL)";
  $toPlace = (int) val("SELECT COUNT(*) FROM intakes WHERE $plq"); $placeLate = (int) val("SELECT COUNT(*) FROM intakes WHERE $plq AND status_at < ?", [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
  $toOn = (int) val("SELECT COUNT(*) FROM intakes WHERE $w AND status IN ('received','contacted','screening','shortlisted','invited') AND user_id IS NULL", $p);
  return ['items' => $list, 'summary' => ['total' => (int) $sum['n'], 'open' => (int) $sum['open'], 'overdue' => (int) $sum['overdue'], 'to_onboard' => $toOn, 'to_place' => $toPlace, 'place_late' => $placeLate], 'steps' => INTAKE_STEPS, 'kinds' => CAMP_KINDS, 'channels' => CAMP_CHANNELS,
    'campaigns' => rows('SELECT id, title, kind FROM campaigns ORDER BY created_at DESC'),
    'staff' => array_map(fn($x) => ['id' => (int) $x['id'], 'name' => trim($x['first_name'] . ' ' . $x['last_name'])], rows("SELECT id, first_name, last_name FROM users WHERE role IN ('hq_admin','super_admin') AND status='active' AND is_demo=0 ORDER BY first_name"))];
});
route('GET', '/hq/intakes/(\d+)', function ($id) { require_hq(); $r = row('SELECT * FROM intakes WHERE id=?', [(int) $id]); if (!$r) fail(404, 'That form was not found.', 'not_found');
  $seat = $r['user_id'] ? current_seat((int) $r['user_id']) : null;
  return intake_shape($r, true) + ['seat' => $seat ? seat_title($seat) : null, 'needs_place' => $r['kind'] !== 'membership' && $r['status'] === 'registered' && $r['user_id'] && !$seat, 'staff' => array_map(fn($x) => ['id' => (int) $x['id'], 'name' => trim($x['first_name'] . ' ' . $x['last_name'])], rows("SELECT id, first_name, last_name FROM users WHERE role IN ('hq_admin','super_admin') AND status='active' AND is_demo=0 ORDER BY first_name"))]; });
route('POST', '/hq/intakes/(\d+)', function ($id) {
  $me = require_hq(); $b = body(); $r = row('SELECT status FROM intakes WHERE id=?', [(int) $id]); if (!$r) fail(404, 'That form was not found.', 'not_found');
  return ['ok' => true, 'item' => intake_set_status($me, (int) $id, (string) ($b['status'] ?? $r['status']), (string) ($b['note'] ?? ''), array_key_exists('assigned_to', $b) ? ($b['assigned_to'] ?: 0) : false)];
});
route('POST', '/hq/intakes/(\d+)/invite', function ($id) { $me = require_hq(); return ['ok' => true, 'item' => intake_invite($me, (int) $id)]; });      // every kind since v109.128
/* v109.128: the Google Form responses, and sign-up links for many at once */
route('POST', '/hq/intakes/import', function () {
  $me = require_hq(); $b = body(); $csv = (string) ($b['csv'] ?? '');
  if (strlen($csv) > 8 * 1024 * 1024) fail(413, 'The file is too large. Import it in parts of up to 8 MB.', 'too_large');
  return ['ok' => true] + gf_import($me, (string) ($b['form'] ?? ''), $csv, !empty($b['invite']), !empty($b['test']), !empty($b['onboard']));
});
route('POST', '/hq/intakes/invite-all', function () {
  $me = require_hq(); [$w, $p] = intake_filter(); $n = 0; $fail = 0;
  foreach (rows("SELECT id FROM intakes WHERE $w AND status IN ('received','contacted') AND user_id IS NULL AND email<>'' ORDER BY id LIMIT 500", $p) as $r) { try { intake_invite($me, (int) $r['id']); $n++; } catch (Throwable $e) { $fail++; } }
  after_response(fn() => mail_drain(40));
  return ['ok' => true, 'sent' => $n, 'failed' => $fail];
});
// v109.129: onboard into WDOS from the form's answers; she is emailed at once with what she now is
route('POST', '/hq/intakes/(\d+)/onboard', function ($id) { $me = require_hq(); return intake_onboard($me, (int) $id); });
route('POST', '/hq/intakes/onboard-all', function () {
  $me = require_hq(); [$w, $p] = intake_filter(); $expect = (int) (body()['expect'] ?? -1);
  $n = (int) val("SELECT COUNT(*) FROM intakes WHERE $w AND status IN ('received','contacted','screening','shortlisted','invited') AND user_id IS NULL", $p);
  if ($expect !== $n) fail(409, 'The list changed since you looked. Refresh and try again.', 'changed', ['count' => $n]);
  return ['ok' => true] + intake_onboard_many($me, $w, $p);
});
// v109.131: the placement protocol, for an applicant whose seat is held or whom HQ must place
route('GET', '/hq/placement/(\d+)', function ($uid) { require_hq(); $lv = (string) ($_GET['level'] ?? ''); return pl_options((int) $uid, isset(PL_SECRETARY[$lv]) ? $lv : ''); });
route('POST', '/hq/placement/(\d+)', function ($uid) { $me = require_hq(); $b = body(); $lv = (string) ($b['level'] ?? ''); return pl_place($me, (int) $uid, (string) ($b['key'] ?? ''), isset(PL_SECRETARY[$lv]) ? $lv : ''); });
route('GET', '/public/intake/([A-Za-z0-9_-]{20,48})', fn($t) => ['prefill' => intake_prefill($t)]);
route('POST', '/hq/intakes/(\d+)/delete', function ($id) {
  $me = require_hq(); $r = row('SELECT * FROM intakes WHERE id=?', [(int) $id]); if (!$r) fail(404, 'That form was not found.', 'not_found');
  if (!(int) $r['is_test'] && $me['role'] !== 'super_admin') fail(403, 'Only a super administrator deletes a real form (for example when the person asks).', 'forbidden');
  intake_delete_test_account($r, (int) $me['id']);
  q('DELETE FROM intake_log WHERE intake_id=?', [(int) $id]); q('DELETE FROM intakes WHERE id=?', [(int) $id]);
  log_activity((int) $me['id'], null, 'intake_delete', $r['ref'] . ((int) $r['is_test'] ? ' (test)' : ''));
  return ['ok' => true];
});
route('GET', '/hq/intakes\.csv', function () {
  require_hq(); [$w, $p] = intake_filter();
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="campaign-forms-' . gmdate('Y-m-d') . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['Reference', 'Form', 'Network', 'Network she chose', 'Age group', 'Name', 'Contact by', 'Email', 'Phone', 'Country', 'State or region', 'District', 'Community', 'Language', 'Chapter', 'Chapter name', 'Interest', 'Why she wishes to serve', 'Time and support', 'Languages', 'Channel', 'Stage', 'Stage since', 'Assigned to', 'Sent', 'Times sent', 'Test']);
  foreach (rows("SELECT i.*, (SELECT TRIM(CONCAT(u.first_name,' ',u.last_name)) FROM users u WHERE u.id=i.assigned_to) owner FROM intakes i WHERE $w ORDER BY i.created_at", $p) as $r)
    fputcsv($o, [$r['ref'], CAMP_KINDS[$r['kind']] ?? $r['kind'], $r['network'], $r['network_choice'], $r['age_group'], $r['full_name'], $r['contact_method'], $r['email'], $r['phone'], country_name((string) $r['country_code']), $r['region'], $r['district'], $r['community'], $r['lang'],
      $r['chapter_status'], $r['chapter_name'], INTAKE_INTEREST[$r['interest']] ?? '', (string) $r['motivation'], (string) $r['capacity'], $r['languages'], CAMP_CHANNELS[$r['channel']] ?? $r['channel'], intake_steps((string) $r['kind'])[$r['status']] ?? $r['status'], $r['status_at'], $r['owner'], $r['created_at'], $r['submissions'], (int) $r['is_test'] ? 'yes' : '']);
  fclose($o); exit;
});
