<?php
declare(strict_types=1);
/* v109.138: partner outreach routes. The tracking picture and links, and the organisation's response page, need no sign-in (the token
 * is the only key and shows nothing beyond the organisation's own name). Everything else is HQ, in the Outreach area. */

/* ---- tracking ---- */
route('GET', '/t/po/([a-f0-9]{24})\.gif', function ($tok) {
  try { q('UPDATE outreach_sends SET opened_at=COALESCE(opened_at,?), opens=opens+1 WHERE token=?', [now(), $tok]); } catch (Throwable $e) { /* never break the picture */ }
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: image/gif'); header('Cache-Control: no-store, max-age=0');
  echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'); exit;
});
route('GET', '/t/pc/([a-f0-9]{24})/([a-z_]{3,20})', function ($tok, $key) {
  $to = out_target($tok, $key);
  try {
    $s = row('SELECT id FROM outreach_sends WHERE token=?', [$tok]);
    if ($s) { q('UPDATE outreach_sends SET clicked_at=COALESCE(clicked_at,?), clicks=clicks+1, opened_at=COALESCE(opened_at,?) WHERE id=?', [now(), now(), (int) $s['id']]); ins('INSERT INTO outreach_clicks (send_id,link,at) VALUES (?,?,?)', [(int) $s['id'], $key, now()]); }
  } catch (Throwable $e) { /* the link still works */ }
  while (ob_get_level()) ob_end_clean();
  header('Location: ' . $to, true, 302); header('Cache-Control: no-store'); exit;
});

/* ---- the organisation answers ---- */
function out_by_token(string $tok): array {
  if (!preg_match('/^[a-f0-9]{24}$/', $tok)) fail(404, 'This link is not valid.', 'bad_link');
  $s = row('SELECT s.*, o.name, o.country, o.country_code, o.lang olang, o.opted_out_at, o.email org_email FROM outreach_sends s JOIN outreach_orgs o ON o.id=s.org_id WHERE s.token=?', [$tok]);
  if (!$s) fail(404, 'This link is not valid. Write to WODDI Headquarters instead.', 'bad_link');
  return $s;
}
route('GET', '/public/partner/([a-f0-9]{24})', function ($tok) {
  throttle('partner:' . client_ip(), 120, 3600); throttle_hit('partner:' . client_ip());
  $s = out_by_token($tok);
  return ['org' => ['name' => $s['name'], 'country' => $s['country'] ?: country_name((string) $s['country_code'])], 'lang' => $s['lang'], 'choices' => OUT_CHOICES, 'opted_out' => (bool) $s['opted_out_at'],
    'answered' => (bool) val('SELECT 1 FROM outreach_responses WHERE send_id=? LIMIT 1', [(int) $s['id']]), 'forms' => OUT_FORMS];
});
route('POST', '/public/partner/([a-f0-9]{24})', function ($tok) {
  throttle('partner_post:' . client_ip(), 20, 3600); throttle_hit('partner_post:' . client_ip());
  $s = out_by_token($tok); $b = body();
  $choice = (string) ($b['choice'] ?? ''); if (!isset(OUT_CHOICES[$choice])) fail(422, 'Choose an answer.', 'choice');
  $email = trim(str_in('email', 190)); if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'Check the email address.', 'email');
  $name = trim(str_in('contact_name', 160)); $msg = trim(str_in('message', 3000));
  if ($choice !== 'not_now' && $name === '') fail(422, 'Write the name of the person WODDI should contact.', 'contact_name');
  ins('INSERT INTO outreach_responses (send_id,org_id,choice,contact_name,contact_role,email,phone,message,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
    [(int) $s['id'], (int) $s['org_id'], $choice, $name, trim(str_in('contact_role', 160)), $email, trim(str_in('phone', 80)), $msg, now()]);
  q('UPDATE outreach_sends SET responded_at=COALESCE(responded_at,?) WHERE id=?', [now(), (int) $s['id']]);
  q('UPDATE outreach_orgs SET status=?, updated_at=? WHERE id=?', [$choice === 'not_now' ? 'declined' : 'interested', now(), (int) $s['org_id']]);
  notify_hq('outreach', $s['name'] . ' answered the partner invitation', OUT_CHOICES[$choice] . ($name !== '' ? ' · ' . $name : '') . ($msg !== '' ? ': ' . mb_substr($msg, 0, 160) : ''), '#/hq/outreach/' . (int) $s['campaign_id']);
  return ['ok' => true];
});
route('POST', '/public/partner/([a-f0-9]{24})/optout', function ($tok) {
  throttle('partner_post:' . client_ip(), 20, 3600); throttle_hit('partner_post:' . client_ip());
  $s = out_by_token($tok);
  q("UPDATE outreach_orgs SET opted_out_at=COALESCE(opted_out_at,?), status='opted_out', updated_at=? WHERE id=?", [now(), now(), (int) $s['org_id']]);
  q("UPDATE outreach_sends SET status='skipped', error='The organisation asked not to be written to.' WHERE org_id=? AND status='queued'", [(int) $s['org_id']]);
  return ['ok' => true];
});

/* ---- HQ ---- */
function out_stats(?int $campaign = null): array {
  $w = $campaign ? 'campaign_id=' . $campaign : '1=1';
  $r = row("SELECT COUNT(*) total, COALESCE(SUM(status='queued' OR status='sending'),0) queued, COALESCE(SUM(status='sent'),0) sent, COALESCE(SUM(status='failed'),0) failed, COALESCE(SUM(status='skipped'),0) skipped,
    COALESCE(SUM(delivered_at IS NOT NULL),0) delivered, COALESCE(SUM(opened_at IS NOT NULL),0) opened, COALESCE(SUM(clicked_at IS NOT NULL),0) clicked, COALESCE(SUM(bounced_at IS NOT NULL),0) bounced,
    COALESCE(SUM(status='failed' OR bounced_at IS NOT NULL),0) failed_any, COALESCE(SUM(responded_at IS NOT NULL),0) responded, COALESCE(SUM(replied_at IS NOT NULL),0) replied FROM outreach_sends WHERE $w");
  return array_map('intval', $r);
}
function out_campaign_shape(array $c): array { return ['id' => (int) $c['id'], 'title' => $c['title'], 'status' => $c['status'], 'reply_to' => $c['reply_to'], 'per_hour' => (int) $c['per_hour'], 'audience' => json_decode((string) $c['audience'], true) ?: [], 'created_at' => $c['created_at'], 'started_at' => $c['started_at'], 'finished_at' => $c['finished_at'], 'is_test' => (int) $c['is_test'] === 1, 'stats' => out_stats((int) $c['id'])]; }
/** Which organisations an audience reaches: an email, not opted out, the lists, fits, research status and countries chosen. */
function out_audience_sql(array $a): array {
  $w = "o.email<>'' AND o.opted_out_at IS NULL AND o.status NOT IN ('bad_address','opted_out')"; $p = [];
  foreach (['lists' => 'list_name', 'fits' => 'network_fit', 'research' => 'research_status', 'countries' => 'country_code'] as $k => $col) {
    $v = array_values(array_filter(array_map('strval', is_array($a[$k] ?? null) ? $a[$k] : []), fn($x) => $x !== '')); if (!$v) continue;
    $w .= " AND o.$col IN (" . implode(',', array_fill(0, count($v), '?')) . ')'; $p = array_merge($p, $v);
  }
  if (!empty($a['only_new'])) $w .= " AND NOT EXISTS (SELECT 1 FROM outreach_sends x WHERE x.org_id=o.id AND x.status='sent')";
  return [$w, $p];
}
route('GET', '/hq/outreach', function () {
  require_hq(); after_response(fn() => outreach_tick());
  $f = fn(string $col) => rows("SELECT $col v, COUNT(*) n FROM outreach_orgs GROUP BY $col ORDER BY n DESC");
  return ['orgs' => (int) val('SELECT COUNT(*) FROM outreach_orgs'), 'with_email' => (int) val("SELECT COUNT(*) FROM outreach_orgs WHERE email<>''"), 'opted_out' => (int) val('SELECT COUNT(*) FROM outreach_orgs WHERE opted_out_at IS NOT NULL'),
    'countries' => (int) val("SELECT COUNT(DISTINCT country_code) FROM outreach_orgs WHERE country_code<>''"),
    'by_list' => $f('list_name'), 'by_fit' => $f('network_fit'), 'by_research' => $f('research_status'), 'by_status' => $f('status'),
    'country_list' => rows("SELECT country_code code, MIN(country) name, COUNT(*) n FROM outreach_orgs WHERE country_code<>'' GROUP BY country_code ORDER BY name"),
    'campaigns' => array_map('out_campaign_shape', rows('SELECT * FROM outreach_campaigns ORDER BY id DESC LIMIT 50')), 'totals' => out_stats(),
    'responses' => rows("SELECT r.id, r.choice, r.contact_name, r.contact_role, r.email, r.phone, r.message, r.created_at, o.id org_id, o.name org, o.country FROM outreach_responses r JOIN outreach_orgs o ON o.id=r.org_id ORDER BY r.id DESC LIMIT 100"),
    'choices' => OUT_CHOICES, 'mail_ready' => function_exists('mail_configured') && mail_configured(), 'credits' => function_exists('eng_brevo_credits') ? eng_brevo_credits() : null, 'reply_to_default' => (string) (cfg('MAIL_REPLY_TO') ?: '')];
});
route('GET', '/hq/outreach/orgs', function () {
  require_hq(); $w = '1=1'; $p = [];
  if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') { $w .= ' AND (o.name LIKE ? OR o.email LIKE ? OR o.country LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; array_push($p, $like, $like, $like); }
  foreach (['country' => 'country_code', 'fit' => 'network_fit', 'status' => 'status', 'list' => 'list_name'] as $k => $col) if (($v = (string) ($_GET[$k] ?? '')) !== '') { $w .= " AND o.$col=?"; $p[] = $v; }
  $list = rows("SELECT o.*, (SELECT MAX(s.sent_at) FROM outreach_sends s WHERE s.org_id=o.id) last_sent, (SELECT MAX(s.opened_at) FROM outreach_sends s WHERE s.org_id=o.id) opened, (SELECT MAX(s.clicked_at) FROM outreach_sends s WHERE s.org_id=o.id) clicked,
      (SELECT COUNT(*) FROM outreach_responses r WHERE r.org_id=o.id) answers, (SELECT s.error FROM outreach_sends s WHERE s.org_id=o.id AND s.status='failed' ORDER BY s.id DESC LIMIT 1) failure
    FROM outreach_orgs o WHERE $w ORDER BY o.country, o.name LIMIT 600", $p);
  return ['orgs' => array_map(fn($o) => ['id' => (int) $o['id'], 'name' => $o['name'], 'email' => $o['email'], 'phone' => $o['phone'], 'country' => $o['country'], 'country_code' => $o['country_code'], 'list' => $o['list_name'], 'fit' => $o['network_fit'], 'research' => $o['research_status'], 'level' => $o['outreach_level'],
    'lang' => $o['lang'], 'status' => $o['status'], 'opted_out' => (bool) $o['opted_out_at'], 'last_sent' => $o['last_sent'], 'opened' => $o['opened'], 'clicked' => $o['clicked'], 'answers' => (int) $o['answers'], 'failure' => $o['failure']], $list)];
});
route('GET', '/hq/outreach/orgs/(\d+)', function ($id) {
  require_hq(); $o = row('SELECT * FROM outreach_orgs WHERE id=?', [(int) $id]); if (!$o) fail(404, 'That organisation was not found.', 'not_found');
  return ['org' => $o, 'sends' => rows('SELECT s.id, s.campaign_id, c.title, s.status, s.error, s.lang, s.sent_at, s.delivered_at, s.opened_at, s.opens, s.clicked_at, s.clicks, s.bounced_at, s.bounce, s.replied_at, s.responded_at FROM outreach_sends s JOIN outreach_campaigns c ON c.id=s.campaign_id WHERE s.org_id=? ORDER BY s.id DESC', [(int) $id]),
    'clicks' => rows('SELECT k.link, k.at FROM outreach_clicks k JOIN outreach_sends s ON s.id=k.send_id WHERE s.org_id=? ORDER BY k.id DESC LIMIT 100', [(int) $id]),
    'responses' => rows('SELECT * FROM outreach_responses WHERE org_id=? ORDER BY id DESC', [(int) $id]),
    'notes' => rows("SELECT n.*, CONCAT(u.first_name,' ',u.last_name) by_name FROM outreach_notes n LEFT JOIN users u ON u.id=n.created_by WHERE n.org_id=? ORDER BY n.id DESC", [(int) $id])];
});
/** HQ records what happened outside WDOS: an email reply received, a call, or any note. A reply marks the latest email as replied. */
route('POST', '/hq/outreach/orgs/(\d+)/note', function ($id) {
  $u = require_hq(); $b = body(); $kind = (string) ($b['kind'] ?? 'note'); if (!in_array($kind, ['reply', 'call', 'note'], true)) $kind = 'note';
  $note = trim(str_in('note', 4000)); if (mb_strlen($note) < 2) fail(422, 'Write the note.', 'note');
  if (!val('SELECT 1 FROM outreach_orgs WHERE id=?', [(int) $id])) fail(404, 'That organisation was not found.', 'not_found');
  $sid = (int) (val("SELECT id FROM outreach_sends WHERE org_id=? AND status='sent' ORDER BY id DESC LIMIT 1", [(int) $id]) ?? 0);
  ins('INSERT INTO outreach_notes (org_id,send_id,kind,note,created_by,created_at) VALUES (?,?,?,?,?,?)', [(int) $id, $sid ?: null, $kind, $note, (int) $u['id'], now()]);
  if ($kind === 'reply' && $sid) { q('UPDATE outreach_sends SET replied_at=COALESCE(replied_at,?) WHERE id=?', [now(), $sid]); q("UPDATE outreach_orgs SET status=CASE WHEN status IN ('new','contacted') THEN 'replied' ELSE status END, updated_at=? WHERE id=?", [now(), (int) $id]); }
  if (!empty($b['status']) && in_array($b['status'], ['interested', 'partner', 'declined', 'contacted', 'replied'], true)) q('UPDATE outreach_orgs SET status=?, updated_at=? WHERE id=?', [$b['status'], now(), (int) $id]);
  return ['ok' => true];
});
/** The list of organisations, from the Global Organisation Contacts workbook or any list in the same shape. Added once by email and name. */
route('POST', '/hq/outreach/import', function () {
  $u = require_hq(); $rows = body()['rows'] ?? null; if (!is_array($rows) || !$rows) fail(422, 'There is nothing to import.', 'rows');
  if (count($rows) > 5000) fail(422, 'Import at most 5,000 organisations at a time.', 'rows');
  $added = 0; $updated = 0; $skipped = 0;
  foreach ($rows as $r) {
    if (!is_array($r)) { $skipped++; continue; }
    $name = mb_substr(trim((string) ($r['name'] ?? '')), 0, 250); if ($name === '') { $skipped++; continue; }
    $email = strtolower(trim((string) ($r['email'] ?? ''))); if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $email = ''; }
    $country = mb_substr(trim((string) ($r['country'] ?? '')), 0, 120); $cc = out_cc($country);
    $fit = strtoupper(trim((string) ($r['fit'] ?? ''))); $fit = in_array($fit, ['WGMN', 'WNNN'], true) ? $fit : (str_contains(strtolower($fit), 'both') ? 'BOTH' : '');
    $vals = ['list_name' => mb_substr((string) ($r['list'] ?? ''), 0, 40), 'country' => $country, 'country_code' => $cc, 'name' => $name, 'email' => $email, 'phone' => mb_substr((string) ($r['phone'] ?? ''), 0, 80),
      'office' => mb_substr((string) ($r['office'] ?? ''), 0, 300), 'network_fit' => $fit, 'research_status' => mb_substr((string) ($r['research'] ?? ''), 0, 40), 'outreach_level' => mb_substr((string) ($r['level'] ?? ''), 0, 60),
      'approach' => mb_substr((string) ($r['approach'] ?? ''), 0, 4000), 'lang' => out_lang($cc)];
    $have = val('SELECT id FROM outreach_orgs WHERE name=? AND email=? AND list_name=?', [$name, $email, $vals['list_name']]);
    if ($have) { q('UPDATE outreach_orgs SET country=?, country_code=?, phone=?, office=?, network_fit=?, research_status=?, outreach_level=?, approach=?, lang=?, updated_at=? WHERE id=?', [$vals['country'], $cc, $vals['phone'], $vals['office'], $fit, $vals['research_status'], $vals['outreach_level'], $vals['approach'], $vals['lang'], now(), (int) $have]); $updated++; }
    else { ins('INSERT INTO outreach_orgs (list_name,country,country_code,name,email,phone,office,network_fit,research_status,outreach_level,approach,lang,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge(array_values($vals), [now()])); $added++; }
  }
  log_activity((int) $u['id'], null, 'outreach_import', "$added added, $updated updated");
  return ['ok' => true, 'added' => $added, 'updated' => $updated, 'skipped' => $skipped];
});
/** The email as an organisation will see it, in any of the four languages. */
route('GET', '/hq/outreach/preview', function () {
  require_hq(); $lang = in_array($_GET['lang'] ?? '', ['en', 'fr', 'pt', 'ar'], true) ? $_GET['lang'] : 'en';
  $o = ($id = (int) ($_GET['org'] ?? 0)) ? row('SELECT * FROM outreach_orgs WHERE id=?', [$id]) : null;
  $o = $o ?: ['name' => 'Sample Women Association', 'country' => 'Ghana', 'country_code' => 'GH', 'network_fit' => (string) ($_GET['fit'] ?? 'BOTH'), 'lang' => $lang];
  [$subject, $html] = out_email($o, '', $lang); return ['subject' => $subject, 'html' => $html, 'reach' => out_reach()];
});
/** Who an audience reaches, before anything is created. */
route('POST', '/hq/outreach/audience', function () {
  require_hq(); [$w, $p] = out_audience_sql((array) (body()['audience'] ?? []));
  $n = (int) val("SELECT COUNT(DISTINCT o.email) FROM outreach_orgs o WHERE $w", $p);
  return ['count' => $n, 'by_lang' => rows("SELECT o.lang, COUNT(DISTINCT o.email) n FROM outreach_orgs o WHERE $w GROUP BY o.lang", $p)];
});
/** A campaign is made as a draft with its recipients listed. Nothing is sent until HQ presses Start. */
route('POST', '/hq/outreach/campaigns', function () {
  $u = require_hq(); $b = body(); $title = trim(str_in('title', 190)); if ($title === '') fail(422, 'Give the campaign a name.', 'title');
  $reply = trim(str_in('reply_to', 190)); if ($reply !== '' && !filter_var($reply, FILTER_VALIDATE_EMAIL)) fail(422, 'Check the reply-to address.', 'reply_to');
  $per = max(10, min(300, (int) ($b['per_hour'] ?? 40))); $aud = (array) ($b['audience'] ?? []);
  [$w, $p] = out_audience_sql($aud);
  $orgs = rows("SELECT o.id, o.email, o.lang FROM outreach_orgs o WHERE $w ORDER BY o.research_status='Review first' DESC, o.id", $p);
  if (!$orgs) fail(422, 'No organisation with an email address matches. Change the choices.', 'audience');
  $cid = ins('INSERT INTO outreach_campaigns (title,reply_to,audience,status,per_hour,created_by,created_at) VALUES (?,?,?,?,?,?,?)', [$title, $reply, json_encode($aud), 'draft', $per, (int) $u['id'], now()]);
  $seen = []; $n = 0;
  foreach ($orgs as $o) { $e = strtolower($o['email']); if (isset($seen[$e])) continue; $seen[$e] = true;      // one email per address, even when two listings share it
    ins('INSERT INTO outreach_sends (campaign_id,org_id,email,token,lang,status,queued_at) VALUES (?,?,?,?,?,?,?)', [$cid, (int) $o['id'], $o['email'], out_token(), $o['lang'] ?: 'en', 'queued', now()]); $n++; }
  log_activity((int) $u['id'], null, 'outreach_campaign_made', "$title: $n organisations");
  return ['ok' => true, 'id' => $cid, 'recipients' => $n];
});
route('GET', '/hq/outreach/campaigns/(\d+)', function ($id) {
  require_hq(); after_response(fn() => outreach_tick());
  $c = row('SELECT * FROM outreach_campaigns WHERE id=?', [(int) $id]); if (!$c) fail(404, 'That campaign was not found.', 'not_found');
  $f = (string) ($_GET['filter'] ?? '');
  $w = match ($f) { 'opened' => 'AND s.opened_at IS NOT NULL', 'clicked' => 'AND s.clicked_at IS NOT NULL', 'failed' => "AND (s.status='failed' OR s.bounced_at IS NOT NULL)", 'responded' => 'AND s.responded_at IS NOT NULL', 'replied' => 'AND s.replied_at IS NOT NULL', 'queued' => "AND s.status IN ('queued','sending')", 'unopened' => "AND s.status='sent' AND s.opened_at IS NULL", default => '' };
  return ['campaign' => out_campaign_shape($c), 'recipients' => rows("SELECT s.id, s.org_id, o.name, o.country, s.email, s.lang, s.status, s.error, s.sent_at, s.delivered_at, s.opened_at, s.opens, s.clicked_at, s.clicks, s.bounced_at, s.bounce, s.replied_at, s.responded_at,
      (SELECT GROUP_CONCAT(DISTINCT k.link) FROM outreach_clicks k WHERE k.send_id=s.id) links FROM outreach_sends s JOIN outreach_orgs o ON o.id=s.org_id WHERE s.campaign_id=? $w ORDER BY s.id LIMIT 1000", [(int) $id]),
    'links' => rows('SELECT k.link, COUNT(*) clicks, COUNT(DISTINCT k.send_id) orgs FROM outreach_clicks k JOIN outreach_sends s ON s.id=k.send_id WHERE s.campaign_id=? GROUP BY k.link ORDER BY clicks DESC', [(int) $id]),
    'responses' => array_map(fn($r) => $r + ['choice_label' => OUT_CHOICES[$r['choice']] ?? $r['choice']], rows('SELECT r.*, o.name org, o.country FROM outreach_responses r JOIN outreach_sends s ON s.id=r.send_id JOIN outreach_orgs o ON o.id=r.org_id WHERE s.campaign_id=? ORDER BY r.id DESC', [(int) $id]))];
});
/** A test: the real email for one organisation of the campaign, sent to an address HQ gives (her own), tracked as a test. */
route('POST', '/hq/outreach/campaigns/(\d+)/test', function ($id) {
  $u = require_hq(); $to = trim(str_in('email', 190)); if (!filter_var($to, FILTER_VALIDATE_EMAIL)) fail(422, 'Write the address to send the test to.', 'email');
  $c = row('SELECT * FROM outreach_campaigns WHERE id=?', [(int) $id]); if (!$c) fail(404, 'That campaign was not found.', 'not_found');
  throttle('outreach_test:' . (int) $u['id'], 20, 3600); throttle_hit('outreach_test:' . (int) $u['id']);
  $lang = in_array(body()['lang'] ?? '', ['en', 'fr', 'pt', 'ar'], true) ? body()['lang'] : 'en';
  $s = row('SELECT s.*, o.name, o.country, o.country_code, o.network_fit FROM outreach_sends s JOIN outreach_orgs o ON o.id=s.org_id WHERE s.campaign_id=? AND s.lang=? ORDER BY s.id LIMIT 1', [(int) $id, $lang])
    ?: row('SELECT s.*, o.name, o.country, o.country_code, o.network_fit FROM outreach_sends s JOIN outreach_orgs o ON o.id=s.org_id WHERE s.campaign_id=? ORDER BY s.id LIMIT 1', [(int) $id]);
  if (!$s) fail(422, 'This campaign has no recipients.', 'empty');
  [$subject, $html] = out_email($s, (string) $s['token'], $lang);
  [$ok, , $err] = out_send_one($to, trim($u['first_name'] . ' ' . $u['last_name']), '[TEST] ' . $subject, $html, (string) $c['reply_to'], (int) $id, (string) $s['token']);
  if (!$ok) fail(502, 'The test was not sent: ' . $err, 'send');
  return ['ok' => true, 'as' => $s['name']];
});
route('POST', '/hq/outreach/campaigns/(\d+)/(start|pause|resume|cancel)', function ($id, $what) {
  $u = require_hq(); $c = row('SELECT * FROM outreach_campaigns WHERE id=?', [(int) $id]); if (!$c) fail(404, 'That campaign was not found.', 'not_found');
  if ($what === 'start' || $what === 'resume') {
    if (!in_array($c['status'], ['draft', 'paused'], true)) fail(409, 'This campaign is already ' . $c['status'] . '.', 'state');
    if (empty(body()['confirm'])) fail(422, 'Confirm that the emails may go to the organisations.', 'confirm');
    if (!mail_configured()) fail(409, 'Email is not set up on this server, so nothing can be sent.', 'mail');
    q("UPDATE outreach_campaigns SET status='sending', started_at=COALESCE(started_at,?) WHERE id=?", [now(), (int) $id]);
    log_activity((int) $u['id'], null, 'outreach_campaign_started', $c['title']); after_response(fn() => out_drain(15));
  } elseif ($what === 'pause') { q("UPDATE outreach_campaigns SET status='paused' WHERE id=? AND status='sending'", [(int) $id]); }
  else { q("UPDATE outreach_campaigns SET status='cancelled', finished_at=? WHERE id=? AND status IN ('draft','paused')", [now(), (int) $id]); q("UPDATE outreach_sends SET status='skipped', error='The campaign was cancelled.' WHERE campaign_id=? AND status='queued'", [(int) $id]); }
  return ['ok' => true, 'campaign' => out_campaign_shape(row('SELECT * FROM outreach_campaigns WHERE id=?', [(int) $id]))];
});
route('POST', '/hq/outreach/sync', function () { require_hq(); $d = out_drain(10); $e = out_poll_events(true); return ['ok' => true, 'drain' => $d, 'events' => $e]; });
route('GET', '/hq/outreach/campaigns/(\d+)/export\.csv', function ($id) {
  require_hq(); $c = row('SELECT * FROM outreach_campaigns WHERE id=?', [(int) $id]); if (!$c) fail(404, 'That campaign was not found.', 'not_found');
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="WDOS partner outreach ' . (int) $id . '.csv"');
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
  fputcsv($o, ['Organisation', 'Country', 'Email', 'Language', 'Status', 'Problem', 'Sent', 'Delivered', 'Opened', 'Opens', 'Clicked', 'Clicks', 'Links clicked', 'Bounced', 'Replied', 'Answered on WDOS', 'Answer']);
  foreach (rows("SELECT s.*, o.name, o.country, (SELECT GROUP_CONCAT(DISTINCT k.link) FROM outreach_clicks k WHERE k.send_id=s.id) links, (SELECT r.choice FROM outreach_responses r WHERE r.send_id=s.id ORDER BY r.id DESC LIMIT 1) answer FROM outreach_sends s JOIN outreach_orgs o ON o.id=s.org_id WHERE s.campaign_id=? ORDER BY s.id", [(int) $id]) as $s)
    fputcsv($o, [$s['name'], $s['country'], $s['email'], $s['lang'], $s['status'], $s['error'], $s['sent_at'], $s['delivered_at'], $s['opened_at'], $s['opens'], $s['clicked_at'], $s['clicks'], $s['links'], $s['bounced_at'] ? $s['bounce'] : '', $s['replied_at'], $s['responded_at'], $s['answer'] ? (OUT_CHOICES[$s['answer']] ?? $s['answer']) : '']);
  fclose($o); exit;
});
