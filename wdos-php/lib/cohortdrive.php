<?php
declare(strict_types=1);
/* v109.109: routes for the Institute cohort referral drive and for WODDI TV. Functions are in cohortdrive_fns.php. */

/** HQ switches the reminders for one cohort on or off. Switching on sends the first reminder straight away. */
route('POST', '/hq/cohorts/(\d+)/reminders', function ($id) {
  $u = ofw_need_hq('programmes'); $c = row('SELECT * FROM cohorts WHERE id=?', [(int) $id]); if (!$c) fail(404, 'Cohort not found.', 'cohort');
  $on = !empty(body()['on']); $sent = 0; $today = hq_today()->format('Y-m-d');
  if ($on) {
    if ($c['status'] !== 'recruiting') fail(409, 'Reminders are for a cohort that is still recruiting.', 'status');
    $left = cd_days_left($c['starts_on']); if ($left === null || $left <= 0) fail(422, 'Set a start date in the future first.', 'starts_on');
    q('UPDATE cohorts SET remind_on=1 WHERE id=?', [(int) $id]);
    if ((string) $c['remind_last'] !== $today) { $sent = cd_send($c); q('UPDATE cohorts SET remind_last=? WHERE id=?', [$today, (int) $id]); }
  } else q('UPDATE cohorts SET remind_on=0 WHERE id=?', [(int) $id]);
  log_activity((int) $u['id'], null, $on ? 'cohort_reminders_on' : 'cohort_reminders_off', $c['name']);
  return ['ok' => true, 'on' => $on, 'sent' => $sent];
});

/** A leader's cards: the cohorts HQ is running a drive for, her link, and the people who came through it. */
route('GET', '/cohort-drive', function () {
  $v = ofw_viewer(); if ($v['hq'] || !$v['seat']) return ['items' => []];
  $today = hq_today()->format('Y-m-d'); $out = [];
  foreach (rows("SELECT * FROM cohorts WHERE remind_on=1 AND status='recruiting' AND starts_on>? AND (network='' OR network=?) ORDER BY starts_on, id", [$today, $v['net']]) as $c) {
    $mine = rows("SELECT name, stage, created_at FROM cohort_people WHERE cohort_id=? AND nominated_by=? ORDER BY id DESC LIMIT 200", [(int) $c['id'], $v['id']]);
    $out[] = ['id' => (int) $c['id'], 'name' => $c['name'], 'network' => $c['network'], 'starts_on' => $c['starts_on'], 'days_left' => cd_days_left($c['starts_on']),
      'link' => cd_link($v['u'], $v['seat'], (int) $c['id']), 'referred' => count($mine), 'people' => $mine];
  }
  return ['items' => $out, 'stages' => OFW_COHORT_STAGES];
});

/** The page a woman sees when she opens a leader's cohort link. Nothing private: the cohort, its date and the leader's first name. */
function cd_public(string $cid, string $code): array {
  $c = row('SELECT * FROM cohorts WHERE id=?', [(int) $cid]); $l = ref_link_by_code($code);
  if (!$c || !$l || $l['kind'] !== 'member') fail(404, 'This link is not valid. Ask the leader who sent it for a new one.', 'link');
  if ($c['network'] !== '' && $l['network'] !== $c['network']) fail(404, 'This link is not valid. Ask the leader who sent it for a new one.', 'link');
  $left = cd_days_left($c['starts_on']);
  return [$c, $l, $c['status'] === 'recruiting' && ($left === null || $left > 0)];
}
route('GET', '/public/cohort/(\d+)/([A-Za-z0-9]{4,16})', function ($cid, $code) {
  [$c, $l, $open] = cd_public($cid, $code);
  return ['name' => $c['name'], 'network' => $c['network'], 'starts_on' => $c['starts_on'], 'days_left' => cd_days_left($c['starts_on']), 'leader' => (string) $l['o_first'], 'open' => $open, 'institute' => CD_INSTITUTE];
});
route('POST', '/public/cohort/(\d+)/([A-Za-z0-9]{4,16})/apply', function ($cid, $code) {
  $ip = client_ip(); throttle('cohort_apply:' . $ip, 8, 3600); throttle_hit('cohort_apply:' . $ip);
  [$c, $l, $open] = cd_public($cid, $code); if (!$open) fail(409, 'This cohort is no longer taking names.', 'closed');
  $name = str_in('name', 190); $email = strtolower(str_in('email', 190)); $phone = preg_replace('/[^0-9+]/', '', str_in('phone', 40)); $place = str_in('state_region', 120);
  if (mb_strlen($name) < 2) fail(422, 'Enter your name.', 'name');
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'That email address is not valid.', 'email');
  if ($email === '' && strlen((string) $phone) < 7) fail(422, 'Enter an email address or a phone number so WODDI can reach you.', 'phone');
  if (empty(body()['consent'])) fail(422, 'Please tick the box to let WODDI contact you about this cohort.', 'consent');
  $dup = ($email !== '' && val('SELECT 1 FROM cohort_people WHERE cohort_id=? AND email=?', [(int) $cid, $email])) || ($phone !== '' && val('SELECT 1 FROM cohort_people WHERE cohort_id=? AND phone=?', [(int) $cid, $phone]));
  if (!$dup) {
    $owner = (int) $l['owner_id']; $seat = current_seat($owner); $cc = $seat ? (string) $seat['unit_country'] : (string) val('SELECT country_code FROM users WHERE id=?', [$owner]);
    ins('INSERT INTO cohort_people (cohort_id,user_id,name,email,phone,country_code,state_region,institution,stage,nominated_by,source,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [(int) $cid, null, $name, $email, (string) $phone, $cc, $place, '', 'applied', $owner, 'link', now(), now()]);
    notify($owner, 'celebration', $name . ' joined through your link', $c['name'] . '.', '#/');
  }
  return ['ok' => true, 'institute' => CD_INSTITUTE];      // the same answer either way, so the form never says who is already listed
});

/* ---- WODDI TV: the organisation's own YouTube channel, for volunteer leaders (and HQ, who set the two playlists) ---- */
const TV_CHANNEL = 'UCnqkqxAuMkz59dPq7MlTCDQ';
function tv_setting(string $k): string { try { return (string) (val('SELECT v FROM app_settings WHERE k=?', [$k]) ?: ''); } catch (Throwable $e) { return ''; } }
function tv_playlist_id(string $s): string {
  $s = trim($s); if ($s === '') return '';
  if (preg_match('/[?&]list=([A-Za-z0-9_-]{10,64})/', $s, $m)) return $m[1];
  return preg_match('/^[A-Za-z0-9_-]{10,64}$/', $s) ? $s : '';
}
route('GET', '/tv', function () {
  $u = require_user(); $hq = is_hq($u);
  if (!$hq && $u['role'] !== 'envoy' && !current_seat((int) $u['id'])) fail(403, 'WODDI TV in WDOS is for volunteer leaders.', 'forbidden');
  return ['channel' => TV_CHANNEL, 'uploads' => 'UU' . substr(TV_CHANNEL, 2), 'ttt' => tv_setting('tv_ttt'), 'harmony' => tv_setting('tv_harmony'), 'can_edit' => $hq && hq_can($u, 'communications')];
});
route('POST', '/hq/tv', function () {
  ofw_need_hq('communications'); $b = body();
  foreach (['ttt' => 'tv_ttt', 'harmony' => 'tv_harmony'] as $in => $k) {
    $raw = trim((string) ($b[$in] ?? '')); $id = tv_playlist_id($raw);
    if ($raw !== '' && $id === '') fail(422, 'Paste the playlist link from YouTube (it contains list=).', $in);
    q('DELETE FROM app_settings WHERE k=?', [$k]); if ($id !== '') q('INSERT INTO app_settings (k,v) VALUES (?,?)', [$k, $id]);
  }
  return ['ok' => true];
});
