<?php
declare(strict_types=1);
/* v109.121 (Azeez, 18 Dec 2026): WDOS Live. Video meetings and voice calls inside WDOS, a separate feature from the existing
 * meetings (Google Meet links) and voice calls, which are untouched. What it does:
 *  - HQ schedules a meeting (or starts one now) for WGMN leaders, WNNN leaders, both, WODDI Envoys, HQ staff, members, and people
 *    invited by email; with a flier. Everyone invited sees it on her dashboard with a countdown, and is told in the app, by push and
 *    by email: when invited, the day before, on the morning, an hour before and when it starts (15 minutes before in the app only).
 *  - The room looks and works like Zoom (js/live/room.js). People with a WDOS account join signed in; anyone else joins with the
 *    link and passcode, typing a name, through the waiting room.
 *  - Sound and pictures go through Cloudflare Realtime SFU (the relay HQ already set up for big voice calls: CF_SFU_APP_ID and
 *    CF_SFU_APP_TOKEN). Without the relay the room says so and nobody can connect.
 *  - Attendance is recorded for every stretch each person is in the room.
 *  - Each person's own browser sends short pieces of her own speech (only while her microphone is on) to the AI for the
 *    transcript and live captions, so every line carries the right name. When the meeting ends the AI writes the minutes from the transcript and chat, and they go at once to every
 *    leader invited and every guest who attended, in her language, in the app, by push and by email. */

const LIVE_AUD = ['leaders:WGMN' => 'WGMN volunteer leaders', 'leaders:WNNN' => 'WNNN volunteer leaders', 'envoys' => 'WODDI Envoys', 'hq' => 'WODDI HQ staff',
  'members:WGMN' => 'WGMN members', 'members:WNNN' => 'WNNN members'];
const LIVE_STALE = 35;            // seconds without a poll before someone counts as gone
const LIVE_OPEN_EARLY = 1800;     // the room opens 30 minutes before the start
/** The fixed words of the meeting emails, in the five WDOS languages. */
const LIVE_MAIL_WORDS = [
  'en' => ['dear' => 'Dear', 'video' => 'Video meeting', 'voice' => 'Voice call', 'agenda' => 'Agenda', 'id' => 'Meeting ID', 'pass' => 'Passcode', 'how' => 'Join on a phone or computer, in WDOS or from this link. No app to install.', 'Join the meeting' => 'Join the meeting', 'Join now' => 'Join now', 'Open WDOS' => 'Open WDOS', 'Open in WDOS' => 'Open in WDOS'],
  'fr' => ['dear' => 'Chère', 'video' => 'Réunion vidéo', 'voice' => 'Réunion audio', 'agenda' => 'Ordre du jour', 'id' => 'ID de la réunion', 'pass' => 'Code d’accès', 'how' => 'Rejoignez sur un téléphone ou un ordinateur, dans WDOS ou par ce lien. Aucune application à installer.', 'Join the meeting' => 'Rejoindre la réunion', 'Join now' => 'Rejoindre maintenant', 'Open WDOS' => 'Ouvrir WDOS', 'Open in WDOS' => 'Ouvrir dans WDOS'],
  'pt' => ['dear' => 'Cara', 'video' => 'Reunião por vídeo', 'voice' => 'Chamada de voz', 'agenda' => 'Ordem de trabalhos', 'id' => 'ID da reunião', 'pass' => 'Código de acesso', 'how' => 'Entre num telemóvel ou computador, no WDOS ou por esta ligação. Não precisa de instalar nada.', 'Join the meeting' => 'Entrar na reunião', 'Join now' => 'Entrar agora', 'Open WDOS' => 'Abrir o WDOS', 'Open in WDOS' => 'Abrir no WDOS'],
  'ar' => ['dear' => 'عزيزتي', 'video' => 'اجتماع فيديو', 'voice' => 'مكالمة صوتية', 'agenda' => 'جدول الأعمال', 'id' => 'رقم الاجتماع', 'pass' => 'رمز الدخول', 'how' => 'انضمي من هاتف أو حاسوب، داخل WDOS أو من هذا الرابط. لا حاجة لتثبيت أي تطبيق.', 'Join the meeting' => 'الانضمام إلى الاجتماع', 'Join now' => 'انضمي الآن', 'Open WDOS' => 'فتح WDOS', 'Open in WDOS' => 'فتح في WDOS'],
  'sw' => ['dear' => 'Mpendwa', 'video' => 'Mkutano wa video', 'voice' => 'Simu ya sauti', 'agenda' => 'Ajenda', 'id' => 'Kitambulisho cha mkutano', 'pass' => 'Nambari ya siri', 'how' => 'Jiunge kwa simu au kompyuta, ndani ya WDOS au kupitia kiungo hiki. Hakuna programu ya kusakinisha.', 'Join the meeting' => 'Jiunge na mkutano', 'Join now' => 'Jiunge sasa', 'Open WDOS' => 'Fungua WDOS', 'Open in WDOS' => 'Fungua kwenye WDOS'],
];
const LIVE_REACTIONS = ['👏', '👍', '❤️', '😂', '😮', '🎉', '🙏', '✋'];
const LIVE_SETTING_DEFAULTS = ['chat' => 'all', 'share' => 'all', 'unmute' => 1, 'rename' => 1, 'spot' => 0, 'rec' => 0];

/* ---- Cloudflare ---------------------------------------------------------------------------------------------------------- */
function live_sfu_on(): bool { return trim((string) cfg('CF_SFU_APP_ID', '')) !== '' && trim((string) cfg('CF_SFU_APP_TOKEN', '')) !== ''; }
/** One call to the relay. Returns [ok, data]. Never says the token. */
function live_sfu(string $method, string $path, ?array $body = null): array {
  $app = trim((string) cfg('CF_SFU_APP_ID', ''));
  if (!preg_match('/^[A-Za-z0-9]+$/', $app)) return [false, ['errorCode' => 'not_set_up']];
  $ch = curl_init(rtrim((string) cfg('CF_SFU_API', 'https://rtc.live.cloudflare.com/v1'), '/') . '/apps/' . $app . $path);
  curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . trim((string) cfg('CF_SFU_APP_TOKEN', '')), 'Content-Type: application/json']]);
  if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
  $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  $d = $r ? json_decode((string) $r, true) : null;
  $ok = $code >= 200 && $code < 300 && is_array($d) && empty($d['errorCode']);
  if (!$ok) error_log('[wdos live] relay ' . $method . ' ' . preg_replace('#/sessions/[^/]+#', '/sessions/*', $path) . ': HTTP ' . $code . ' ' . (is_array($d) ? ($d['errorCode'] ?? '') . ' ' . ($d['errorDescription'] ?? '') : ''));
  return [$ok, is_array($d) ? $d : []];
}
/** STUN always; Cloudflare TURN (a relay for strict networks) when its key is set. */
function live_ice(): array {
  $ice = [['urls' => ['stun:stun.cloudflare.com:3478', 'stun:stun.l.google.com:19302']]];
  $kid = trim((string) cfg('CF_TURN_KEY_ID', '')); $tok = trim((string) cfg('CF_TURN_KEY_API_TOKEN', ''));
  if ($kid !== '' && $tok !== '' && preg_match('/^[A-Za-z0-9]+$/', $kid)) {
    $ch = curl_init('https://rtc.live.cloudflare.com/v1/turn/keys/' . $kid . '/credentials/generate-ice-servers');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_POSTFIELDS => json_encode(['ttl' => 14400]),
      CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json']]);
    $r = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); $d = $r ? json_decode((string) $r, true) : null;
    if ($code >= 200 && $code < 300 && !empty($d['iceServers'])) $ice = array_merge($ice, isset($d['iceServers'][0]) ? $d['iceServers'] : [$d['iceServers']]);
  }
  return $ice;
}

/* ---- meetings ------------------------------------------------------------------------------------------------------------ */
function live_get(int $id): array { $m = row('SELECT * FROM live_meetings WHERE id=?', [$id]); if (!$m) fail(404, 'That meeting was not found.', 'not_found'); return $m; }
function live_by_code(string $code): array {
  $m = preg_match('/^[a-z0-9-]{6,16}$/', $code) ? row('SELECT * FROM live_meetings WHERE code=?', [$code]) : null;
  if (!$m) fail(404, 'This meeting link is not right, or the meeting was removed.', 'not_found'); return $m;
}
function live_new_code(): string {
  $abc = 'abcdefghjkmnpqrstuvwxyz23456789';
  for ($i = 0; $i < 20; $i++) {
    $c = ''; for ($k = 0; $k < 10; $k++) $c .= $abc[random_int(0, strlen($abc) - 1)];
    $c = substr($c, 0, 3) . '-' . substr($c, 3, 4) . '-' . substr($c, 7, 3);
    if (!val('SELECT 1 FROM live_meetings WHERE code=?', [$c])) return $c;
  }
  throw new RuntimeException('no code');
}
function live_settings(array $m): array { $s = json_decode((string) $m['settings'], true); return (is_array($s) ? $s : []) + LIVE_SETTING_DEFAULTS; }
function live_set(array $m, array $changes): array {
  $s = array_merge(live_settings($m), $changes); q('UPDATE live_meetings SET settings=? WHERE id=?', [json_encode($s), (int) $m['id']]); $m['settings'] = json_encode($s); return $m;
}
function live_link(array $m, bool $withPass = true): string { return app_origin() . '/#/meet/' . $m['code'] . ($withPass ? '?pwd=' . rawurlencode((string) $m['passcode']) : ''); }
function live_aud(array $m): array { return array_values(array_filter(explode(',', (string) $m['audience']), fn($k) => isset(LIVE_AUD[$k]))); }
function live_aud_label(array $m): string {
  $l = array_map(fn($k) => LIVE_AUD[$k], live_aud($m)); $g = (int) val('SELECT COUNT(*) FROM live_guest_invites WHERE meeting_id=?', [(int) $m['id']]);
  if ($g) $l[] = $g . ' ' . ($g === 1 ? 'guest' : 'guests') . ' by email';
  return ($l ? implode(', ', $l) : 'Host only') . ($m['country_code'] !== '' ? ' (' . (function_exists('country_name') ? country_name($m['country_code']) : $m['country_code']) . ')' : '');
}
/** WHERE on users u for everyone invited (the host is added by the callers). */
function live_aud_where(array $m): array {
  // v109.122: one country's meeting reaches the leaders whose seat is in that country (wherever they live), and the envoys and
  // members who live there
  $ws = []; $ps = []; $hq = false; $cc = (string) $m['country_code'];
  foreach (live_aud($m) as $k) {
    if ($k === 'hq') { $hq = true; continue; }
    if (str_starts_with($k, 'leaders:')) {
      if ($cc !== '') { $ws[] = 'EXISTS (SELECT 1 FROM seats s JOIN org_units so ON so.id=s.org_unit_id WHERE s.user_id=u.id AND s.ends_at IS NULL AND s.network=? AND so.country_code=?)'; array_push($ps, substr($k, 8), $cc); }
      else { $ws[] = 'EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL AND s.network=?)'; $ps[] = substr($k, 8); }
    }
    elseif ($k === 'envoys') { $ws[] = $cc !== '' ? "(u.role='envoy' AND u.country_code=?)" : "u.role='envoy'"; if ($cc !== '') $ps[] = $cc; }
    elseif (str_starts_with($k, 'members:')) { $ws[] = "(u.role='member' AND u.network=? AND NOT EXISTS (SELECT 1 FROM seats s2 WHERE s2.user_id=u.id AND s2.ends_at IS NULL)" . ($cc !== '' ? ' AND u.country_code=?' : '') . ')'; $ps[] = substr($k, 8); if ($cc !== '') $ps[] = $cc; }
  }
  $w = $ws ? '(' . implode(' OR ', $ws) . ')' : '';
  if ($hq) $w = ($w !== '' ? "($w) OR " : '') . "u.role IN ('hq_admin','super_admin')";
  return [$w !== '' ? "($w)" : '0=1', $ps];
}
function live_invited_count(array $m): int { [$w, $p] = live_aud_where($m); return (int) val("SELECT COUNT(*) FROM users u WHERE u.status='active' AND u.id<>? AND $w", array_merge([(int) $m['host_id']], $p)); }
function live_is_invited(array $u, array $m): bool {
  if ((int) $m['host_id'] === (int) $u['id']) return true;
  [$w, $p] = live_aud_where($m); return (bool) val("SELECT 1 FROM users u WHERE u.id=? AND $w", array_merge([(int) $u['id']], $p));
}
function live_can_manage(array $u, array $m): bool { return (int) $m['host_id'] === (int) $u['id'] || (is_hq($u) && hq_can($u, 'tasks')); }
function live_flier_url(array $m, bool $abs = false): string {
  if ($m['flier_key'] === '') return '';
  preg_match('/-(\d+)$/', (string) $m['flier_key'], $x); $u = media_url((string) $m['flier_key'], (string) $m['flier_mime'], (int) ($x[1] ?? 0));
  return $abs ? app_origin() . $u : $u;
}
function live_store_flier(array $m, string $data): void {
  [$mime, $bin] = flier_check_image($data); $key = 'live/flier-' . (int) $m['id'] . '-' . time();
  $st = db()->prepare('REPLACE INTO message_photos (image_key,mime,bytes,updated_at) VALUES (?,?,?,?)');
  $st->bindValue(1, $key); $st->bindValue(2, $mime); $st->bindValue(3, $bin, PDO::PARAM_LOB); $st->bindValue(4, now()); $st->execute();
  media_write($key, $mime, $bin);
  if ($m['flier_key'] !== '') { q('DELETE FROM message_photos WHERE image_key=?', [$m['flier_key']]); @unlink(media_file((string) $m['flier_key'], (string) $m['flier_mime'])); }
  q('UPDATE live_meetings SET flier_key=?, flier_mime=? WHERE id=?', [$key, $mime, (int) $m['id']]);
}
function live_host_name(array $m): string { $h = row('SELECT first_name, last_name FROM users WHERE id=?', [(int) $m['host_id']]); return $h ? trim($h['first_name'] . ' ' . $h['last_name']) : 'WODDI HQ'; }
function live_shape(array $m, ?array $u = null): array {
  $manage = $u && live_can_manage($u, $m);
  $out = ['id' => (int) $m['id'], 'code' => $m['code'], 'kind' => $m['kind'], 'title' => $m['title'], 'agenda' => (string) $m['agenda'], 'starts_at' => $m['starts_at'] . 'Z', 'ends_at' => $m['ends_at'] . 'Z',
    'status' => $m['status'], 'started_at' => $m['started_at'] ? $m['started_at'] . 'Z' : null, 'ended_at' => $m['ended_at'] ? $m['ended_at'] . 'Z' : null, 'instant' => (int) $m['instant'] === 1,
    'host' => live_host_name($m), 'host_id' => (int) $m['host_id'], 'flier' => live_flier_url($m), 'audience' => live_aud($m), 'audience_label' => live_aud_label($m), 'country_code' => $m['country_code'],
    'minutes_status' => $m['minutes_status'], 'join_url' => '#/meet/' . $m['code'], 'can_manage' => $manage,
    'live_now' => live_in_room((int) $m['id'])];
  if ($manage) $out += ['passcode' => $m['passcode'], 'link' => live_link($m), 'waiting_room' => (int) $m['waiting_room'] === 1, 'allow_guests' => (int) $m['allow_guests'] === 1,
    'mute_on_entry' => (int) $m['mute_on_entry'] === 1, 'ai_minutes' => (int) $m['ai_minutes'] === 1, 'invited' => live_invited_count($m),
    'guests' => array_map(fn($g) => $g['email'], rows('SELECT email FROM live_guest_invites WHERE meeting_id=? ORDER BY email', [(int) $m['id']]))];
  return $out;
}
function live_in_room(int $mid): int { return (int) val("SELECT COUNT(*) FROM live_participants WHERE meeting_id=? AND state='in' AND last_seen_at>?", [$mid, gmdate('Y-m-d H:i:s', time() - LIVE_STALE)]); }

/** Read and check the scheduling form. Returns the columns to save. */
function live_form(array $u, bool $instant): array {
  $b = body(); $title = str_in('title', 190);
  $kind = in_array($b['kind'] ?? '', ['video', 'voice'], true) ? $b['kind'] : 'video';
  if ($title === '' && $instant) $title = ($kind === 'voice' ? 'Voice call' : 'Video meeting') . ' with ' . trim($u['first_name'] . ' ' . $u['last_name']);
  if (mb_strlen($title) < 3) fail(422, 'Give the meeting a title.', 'title');
  $aud = array_values(array_unique(array_filter(is_array($b['audience'] ?? null) ? array_map('strval', $b['audience']) : [], fn($k) => isset(LIVE_AUD[$k]))));
  $emails = [];
  foreach (preg_split('/[\s,;]+/', (string) ($b['guests'] ?? '')) as $e) { $e = strtolower(trim($e)); if ($e === '') continue; if (!filter_var($e, FILTER_VALIDATE_EMAIL)) fail(422, 'This guest email is not right: ' . $e, 'guests'); $emails[$e] = true; }
  if (count($emails) > 300) fail(422, 'Invite 300 guests by email at most.', 'guests');
  if (!$aud && !$emails) fail(422, 'Choose who is invited: WGMN leaders, WNNN leaders, envoys, HQ staff, members, or guests by email.', 'audience');
  $cc = strtoupper(str_in('country_code', 4)); if ($cc !== '' && !preg_match('/^[A-Z]{2}$/', $cc)) $cc = '';
  if ($instant) { $s = time(); $e = $s + 3600; }
  else {
    $s = strtotime(str_in('starts_at', 40)); $e = strtotime(str_in('ends_at', 40));
    if (!$s || !$e) fail(422, 'Give the start and end times.', 'times');
    if ($e <= $s) fail(422, 'The end time must be after the start time.', 'order');
    if ($e - $s > 12 * 3600) fail(422, 'A meeting can last 12 hours at most.', 'order');
  }
  $flag = fn($k, $d) => array_key_exists($k, $b) ? (!empty($b[$k]) ? 1 : 0) : $d;
  return ['kind' => $kind, 'title' => $title, 'agenda' => str_in('agenda', 8000), 'starts_at' => gmdate('Y-m-d H:i:s', $s), 'ends_at' => gmdate('Y-m-d H:i:s', $e),
    'audience' => implode(',', $aud), 'country_code' => $cc, 'waiting_room' => $flag('waiting_room', 1), 'allow_guests' => $flag('allow_guests', 1),
    'mute_on_entry' => $flag('mute_on_entry', 1), 'ai_minutes' => $flag('ai_minutes', 1), '_guests' => array_keys($emails)];
}

/* ---- telling people ------------------------------------------------------------------------------------------------------ */
/** In the app, by push, and (when $mail) by email to everyone invited and the host; guests invited by email when $guests. */
function live_tell(array $m, string $title, callable $body, bool $mail, bool $guests, string $button = 'Join the meeting'): int {
  [$w, $p] = live_aud_where($m);
  $GLOBALS['wdos_push_image'] = live_flier_url($m, true); $GLOBALS['wdos_no_twin'] = true;      // the email below is the email
  try { $n = notify_many_timed("(u.id=? OR $w)", array_merge([(int) $m['host_id']], $p), 'meeting', $title, $body, '#/live/' . (int) $m['id']); }
  finally { $GLOBALS['wdos_no_twin'] = false; $GLOBALS['wdos_push_image'] = ''; }
  if (!$mail || !mail_configured()) return $n;
  $at = strtotime($m['starts_at'] . ' UTC'); $link = live_link($m); $fl = live_flier_url($m, true);
  $block = function (string $tz, string $lang) use ($m, $at, $fl) { $w = LIVE_MAIL_WORDS[$lang] ?? LIVE_MAIL_WORDS['en'];
    return '<p style="font-size:17px;margin:14px 0 4px"><b>' . htmlspecialchars($m['title']) . '</b></p><p style="margin:0 0 10px">'
    . htmlspecialchars(($m['kind'] === 'voice' ? $w['voice'] : $w['video']) . ' · ' . tz_when($at, $tz, true, true)) . '</p>'
    . ($fl !== '' ? '<p><img src="' . htmlspecialchars($fl) . '" alt="Meeting flier" style="max-width:100%;border-radius:10px"></p>' : '')
    . ($m['agenda'] !== '' ? '<p style="white-space:pre-wrap;margin:10px 0"><b>' . $w['agenda'] . '</b><br>' . htmlspecialchars((string) $m['agenda']) . '</p>' : '')
    . '<p style="font-size:13px;color:#555">' . $w['id'] . ': ' . htmlspecialchars($m['code']) . ' · ' . $w['pass'] . ': ' . htmlspecialchars((string) $m['passcode']) . '<br>' . $w['how'] . '</p>'; };
  foreach (rows("SELECT u.id, u.email, u.first_name, u.tz, u.country_code, u.lang FROM users u WHERE u.status='active' AND u.email<>'' AND u.email NOT LIKE '%.invalid' AND (u.id=? OR $w) LIMIT 5000", array_merge([(int) $m['host_id']], $p)) as $r) {
    // v109.121: in her language: the notice from its translation template, the meeting's details from LIVE_MAIL_WORDS
    $tz = tz_of($r); $lang = isset(LIVE_MAIL_WORDS[$r['lang']]) ? (string) $r['lang'] : 'en'; $wd = LIVE_MAIL_WORDS[$lang];
    [$tt, $bb] = ($lang !== 'en' && function_exists('note_in') ? note_in($lang, $title, $body($tz)) : null) ?? [$title, $body($tz)];
    mail_queue($r['email'], $r['first_name'], mb_substr($tt, 0, 150), mail_wrap($wd['dear'] . ' ' . $r['first_name'] . ',', '<p>' . htmlspecialchars($bb) . '</p>' . $block($tz, $lang), $wd[$button] ?? $button, $link));
  }
  if ($guests) foreach (rows('SELECT email, name FROM live_guest_invites WHERE meeting_id=?', [(int) $m['id']]) as $g) {
    $tz = 'Africa/Lagos'; mail_queue($g['email'], $g['name'], mb_substr($title, 0, 150), mail_wrap($g['name'] !== '' ? 'Dear ' . $g['name'] . ',' : 'Hello,', '<p>' . htmlspecialchars($body($tz)) . ' (Nigeria time)</p>' . $block($tz, 'en'), $button, $link));
  }
  return $n;
}
function live_invite(array $m): void {
  $host = live_host_name($m); $at = strtotime($m['starts_at'] . ' UTC'); $what = $m['kind'] === 'voice' ? 'voice call' : 'video meeting';
  if ((int) $m['instant'] === 1) {
    live_tell($m, 'WDOS Live now: ' . mb_substr($m['title'], 0, 110), fn($tz) => $host . ' is calling you into a ' . $what . ' on WDOS now. Join from your dashboard or the link.', true, true, 'Join now');
    return;
  }
  live_tell($m, 'WDOS Live invitation: ' . mb_substr($m['title'], 0, 120), fn($tz) => $host . ' invites you to a ' . $what . ' on WDOS, ' . tz_when($at, $tz, true, true) . '. It is on your dashboard with a countdown. Join there when it starts.', true, true);
}

/* ---- the room ------------------------------------------------------------------------------------------------------------ */
function live_me(array $m): array {
  $h = (string) ($_SERVER['HTTP_X_LIVE'] ?? '');
  if (!preg_match('/^(\d+)\.([A-Za-z0-9_-]{20,80})$/', $h, $x)) fail(401, 'Please join the meeting again.', 'rejoin');
  $p = row('SELECT * FROM live_participants WHERE id=? AND meeting_id=?', [(int) $x[1], (int) $m['id']]);
  if (!$p || !hash_equals((string) $p['token_hash'], hash('sha256', $x[2]))) fail(401, 'Please join the meeting again.', 'rejoin');
  return $p;
}
function live_is_host(array $p): bool { return in_array($p['role'], ['host', 'cohost'], true); }
function live_event(int $mid, string $kind, ?int $from, ?int $to, array $body): int {
  return ins('INSERT INTO live_events (meeting_id,kind,from_pid,to_pid,body,created_at) VALUES (?,?,?,?,?,?)', [$mid, $kind, $from, $to, json_encode($body, JSON_UNESCAPED_UNICODE), now()]);
}
/** She is in the room now: a new attendance stretch, and the meeting is live. */
function live_enter(array $m, array $p): void {
  q("UPDATE live_participants SET state='in', joined_at=?, first_joined_at=COALESCE(first_joined_at,?), last_seen_at=?, left_at=NULL WHERE id=?", [now(), now(), now(), (int) $p['id']]);
  if (!val('SELECT 1 FROM live_attendance WHERE participant_id=? AND left_at IS NULL', [(int) $p['id']]))
    q('INSERT INTO live_attendance (meeting_id,participant_id,user_id,joined_at) VALUES (?,?,?,?)', [(int) $m['id'], (int) $p['id'], $p['user_id'] ? (int) $p['user_id'] : null, now()]);
  if ($m['status'] === 'scheduled') q("UPDATE live_meetings SET status='live', started_at=COALESCE(started_at,?) WHERE id=? AND status='scheduled'", [now(), (int) $m['id']]);
  live_event((int) $m['id'], 'sys', (int) $p['id'], null, ['t' => 'joined', 'name' => $p['name']]);
}
/** She left (or her phone went quiet): close her stretch and count the time. */
function live_leave(array $p, string $state = 'left'): void {
  $was = $p['state'];
  q('UPDATE live_participants SET state=?, left_at=?, audio_on=0, video_on=0, sharing=0, hand_at=NULL WHERE id=?', [$state, now(), (int) $p['id']]);
  if ($was !== 'in') return;
  $last = $p['last_seen_at'] && $state === 'left' && strtotime($p['last_seen_at'] . ' UTC') < time() - LIVE_STALE ? $p['last_seen_at'] : now();   // a phone that went quiet left when it was last heard
  q('UPDATE live_attendance SET left_at=? WHERE participant_id=? AND left_at IS NULL', [$last, (int) $p['id']]);
  if ($p['joined_at']) q('UPDATE live_participants SET seconds=seconds+? WHERE id=?', [max(0, strtotime($last . ' UTC') - strtotime($p['joined_at'] . ' UTC')), (int) $p['id']]);
  live_event((int) $p['meeting_id'], 'sys', (int) $p['id'], null, ['t' => 'left', 'name' => $p['name']]);
  if ($p['pub_session'] !== '' && live_sfu_on()) { /* the relay closes idle sessions by itself */ }
}
function live_sweep(int $mid): void {
  foreach (rows("SELECT * FROM live_participants WHERE meeting_id=? AND state IN ('in','waiting') AND last_seen_at<?", [$mid, gmdate('Y-m-d H:i:s', time() - LIVE_STALE)]) as $p) live_leave($p);
}
function live_person(array $p, bool $forHost): array {
  $t = array_filter(explode(',', (string) $p['tracks']));
  return ['pid' => (int) $p['id'], 'uid' => $p['user_id'] ? (int) $p['user_id'] : null, 'name' => $p['name'], 'role' => $p['role'], 'state' => $p['state'], 'guest' => !$p['user_id'],
    'a' => (int) $p['audio_on'] === 1, 'v' => (int) $p['video_on'] === 1, 's' => (int) $p['sharing'] === 1, 'h' => $p['hand_at'] ? $p['hand_at'] . 'Z' : null, 'tracks' => array_values($t),
    'since' => $p['joined_at'] ? $p['joined_at'] . 'Z' : null, 'room' => (int) ($p['room'] ?? 0)] + ($forHost && $p['email'] !== '' ? ['email' => $p['email']] : []);
}

/* ---- the end, and the minutes -------------------------------------------------------------------------------------------- */
function live_end(array $m, ?int $byPid = null): bool {
  if (q("UPDATE live_meetings SET status='ended', ended_at=? WHERE id=? AND status IN ('live','scheduled')", [now(), (int) $m['id']])->rowCount() === 0) return false;
  foreach (rows("SELECT * FROM live_participants WHERE meeting_id=? AND state IN ('in','waiting')", [(int) $m['id']]) as $p) live_leave($p);
  live_event((int) $m['id'], 'cmd', $byPid, null, ['t' => 'end']);
  q("UPDATE live_recordings SET status='done', ended_at=COALESCE(ended_at,?) WHERE meeting_id=? AND status='recording'", [now(), (int) $m['id']]);
  q("UPDATE live_polls SET status='closed', closed_at=COALESCE(closed_at,?) WHERE meeting_id=? AND status='open'", [now(), (int) $m['id']]);
  q('UPDATE live_participants SET room=0 WHERE meeting_id=?', [(int) $m['id']]);
  $attended = (int) val('SELECT COUNT(*) FROM live_attendance WHERE meeting_id=?', [(int) $m['id']]);
  q('UPDATE live_meetings SET minutes_status=? WHERE id=?', [$attended ? 'pending' : 'none', (int) $m['id']]);
  q("DELETE FROM live_events WHERE meeting_id=? AND kind='sig'", [(int) $m['id']]);
  if ($attended && PHP_SAPI !== 'cli') after_response(fn() => live_finish((int) $m['id']));
  return true;
}
function live_mins(int $s): string { $m = (int) round($s / 60); return $m < 1 ? 'under a minute' : ($m === 1 ? '1 minute' : $m . ' minutes'); }
/** Attendance: one line per person, stretches added up. */
function live_attendance(int $mid): array {
  $out = [];
  foreach (rows('SELECT p.id, p.name, p.email, p.user_id, p.role, MIN(a.joined_at) first_in, MAX(COALESCE(a.left_at,?)) last_out, SUM(TIMESTAMPDIFF(SECOND, a.joined_at, COALESCE(a.left_at,?))) secs, COUNT(*) stretches
      FROM live_attendance a JOIN live_participants p ON p.id=a.participant_id WHERE a.meeting_id=? GROUP BY p.id ORDER BY first_in', [now(), now(), $mid]) as $r)
    $out[] = ['pid' => (int) $r['id'], 'name' => $r['name'], 'email' => $r['email'], 'user_id' => $r['user_id'] ? (int) $r['user_id'] : null, 'role' => $r['role'], 'first_in' => $r['first_in'] . 'Z', 'last_out' => $r['last_out'] . 'Z',
      'seconds' => (int) $r['secs'], 'times' => (int) $r['stretches'], 'title' => $r['user_id'] ? live_title((int) $r['user_id']) : 'Guest'];
  return $out;
}
function live_title(int $uid): string {
  try { $s = function_exists('current_seat') ? current_seat($uid) : null; if ($s && function_exists('seat_title')) return seat_title($s); } catch (Throwable $e) { }
  $r = (string) val('SELECT role FROM users WHERE id=?', [$uid]);
  return in_array($r, ['hq_admin', 'super_admin'], true) ? 'WODDI HQ' : ($r === 'envoy' ? 'WODDI Envoy' : 'Member');
}
function live_ai_json(string $sys, string $user, int $max = 1800): ?array {
  if (!class_exists('Ai') || !Ai::enabled()) return null;
  $r = Ai::chat('live_minutes', $sys, $user, ['class' => 'meeting', 'max_tokens' => $max, 'timeout' => 90, 'ttl' => 0]);
  if (!($r['ok'] ?? false) || !preg_match('/\{.*\}/s', (string) $r['text'], $x)) return null;
  $j = json_decode($x[0], true); return is_array($j) ? $j : null;
}
/* v109.138 (Azeez, 30 Dec 2026): "the minutes of the meeting in pdf and writeups shouldn't be complete what they say, it should be important
 * things, who said what, action points well listed. The AI should be super smart to handle this, well detailed." And a recap "like Google Meet":
 * an executive summary, who said what, decisions and action points, with the moments that matter.
 * One pass per part of the transcript picks out what matters (never everything said); a last pass writes the executive summary, merges the
 * decisions and actions without dropping any, and chooses the recap's highlight moments. Times are the transcript's, so each highlight can be
 * played from the meeting's one video. */
const LIVE_MIN_RULES = 'You write the concise minutes and recap of a WODDI meeting (WODDI is the Women of Divine Destiny Initiative, a women\'s development organisation; WGMN, the WODDI Good Mother Network, and WNNN, the WODDI Nurture Next-Gen Network, are its networks; WDOS is its platform). '
  . 'Do NOT record everything that was said. Record only what matters: the main topics, the important points with WHO made each one, every decision with who proposed or agreed it, '
  . 'and EVERY action point with its owner and deadline (be thorough with action points: any "I will", "you should", "let us", "by Friday" is one). Leave out greetings, small talk, repetition, technical trouble and filler. '
  . 'Each transcript line starts with its time [mm:ss] and the speaker\'s name. Use ONLY what is in the transcript and chat. Never invent names, numbers, dates, decisions or tasks; use each speaker\'s name exactly as labelled. '
  . 'The transcript is machine-made: fix obvious mishearings only when the meaning is certain. Write plain, formal English in the past tense, short sentences. '
  . 'Also choose up to 6 HIGHLIGHT moments for a short recap video: where a decision was made, an action was given, or the most important point was said. Give each by the transcript time where it starts and ends (10 to 45 seconds), the speaker, and a one-line caption of what was said. '
  . 'Answer with JSON only, in this shape: {"topics":[{"topic":"...","points":[{"speaker":"name","point":"the important point, one sentence","at":"mm:ss"}],"outcome":"what was agreed or left open, or \'\'"}],'
  . '"decisions":[{"decision":"...","by":"name or \'\'","at":"mm:ss"}],"actions":[{"owner":"name or \'Not named\'","action":"...","due":"date or \'\'","at":"mm:ss"}],'
  . '"questions":[{"asked_by":"name","question":"...","answered_by":"name or \'\'","answer":"the answer, or \'Not answered\'"}],'
  . '"highlights":[{"from":"mm:ss","to":"mm:ss","speaker":"name","caption":"..."}],"summary":"3 to 5 sentences: what the meeting was for, what was decided, what happens next","next_meeting":"what was said about the next meeting, or \'\'"}';
const LIVE_MIN_MERGE = 'You write the concise minutes and recap of a WODDI meeting. You are given the notes of each part of the meeting, in order. '
  . 'Write the executive summary of the whole meeting, merge repeated decisions and action points (keep every distinct one; never drop an action), and choose the best 6 highlight moments of the whole meeting from those given (keep their times). Use only what is given. '
  . 'Answer with JSON only: {"summary":"4 to 6 sentences: purpose, the main points, decisions, what happens next","decisions":[same shape as given],"actions":[same shape as given],"highlights":[same shape as given, at most 6, in time order]}';
/** The parts of a long transcript, cut at line ends, about 12,000 characters each. */
function live_parts(string $tr): array {
  $parts = []; $buf = '';
  foreach (explode("\n", $tr) as $l) { if (mb_strlen($buf) + mb_strlen($l) > 12000 && $buf !== '') { $parts[] = $buf; $buf = ''; } $buf .= $l . "\n"; }
  if (trim($buf) !== '') $parts[] = $buf;
  return $parts;
}
/** "12:05" or "1:02:05" from a transcript time to milliseconds, or null. */
function live_mmss(string $x): ?int {
  if (!preg_match('/^\s*(?:(\d+):)?(\d+):(\d{2})\s*$/', $x, $m)) return null;
  return ((int) ($m[1] ?: 0) * 3600 + (int) $m[2] * 60 + (int) $m[3]) * 1000;
}
function live_ai_minutes(string $ctx, string $tr, string $ch): ?array {
  $parts = live_parts($tr); if (!$parts) $parts = ['(no speech transcribed)'];
  $all = ['topics' => [], 'decisions' => [], 'actions' => [], 'questions' => [], 'highlights' => [], 'summary' => '', 'next_meeting' => ''];
  $n = count($parts); $got = 0;
  foreach ($parts as $i => $pt) {
    $tag = $n > 1 ? ' This is part ' . ($i + 1) . ' of ' . $n . ' of the transcript, in order; write the notes of this part only.' : '';
    $j = live_ai_json(LIVE_MIN_RULES . $tag, $ctx . "\n\nTranscript" . ($n > 1 ? ' part' : '') . ":\n" . $pt . ($i === $n - 1 ? "\n\nChat written during the meeting:\n" . ($ch ?: '(none)') : ''), 3000);
    if (!$j) continue; $got++;
    foreach (['topics', 'decisions', 'actions', 'questions', 'highlights'] as $k) if (is_array($j[$k] ?? null)) $all[$k] = array_merge($all[$k], array_values(array_filter($j[$k], 'is_array')));
    if (is_string($j['summary'] ?? null) && $n === 1) $all['summary'] = trim($j['summary']);
    if (is_string($j['next_meeting'] ?? null) && trim($j['next_meeting']) !== '') $all['next_meeting'] = trim($j['next_meeting']);
  }
  if (!$got) return null;
  if ($n > 1) {
    $sum = live_ai_json(LIVE_MIN_MERGE, $ctx . "\n\nNotes of each part:\n" . json_encode(['decisions' => $all['decisions'], 'actions' => $all['actions'], 'highlights' => $all['highlights'], 'topics' => array_map(fn($t) => ['topic' => $t['topic'] ?? '', 'outcome' => $t['outcome'] ?? ''], $all['topics'])], JSON_UNESCAPED_UNICODE), 2600);
    if (is_string($sum['summary'] ?? null)) $all['summary'] = trim($sum['summary']);
    foreach (['decisions', 'actions'] as $k) if (is_array($sum[$k] ?? null) && count($sum[$k]) >= (int) ceil(count($all[$k]) * 0.6)) $all[$k] = array_values(array_filter($sum[$k], 'is_array'));      // a merge that drops many is not trusted
    if (is_array($sum['highlights'] ?? null) && $sum['highlights']) $all['highlights'] = array_values(array_filter($sum['highlights'], 'is_array'));
  }
  $all['highlights'] = array_slice($all['highlights'], 0, 6);
  return $all;
}
/** The recap kept with the meeting: the summary, decisions, action points, who said what, and the highlight moments (meeting time). */
function live_recap_from(array $ai, array $lines): array {
  $hl = [];
  foreach ($ai['highlights'] as $x) {
    $from = live_mmss((string) ($x['from'] ?? '')); if ($from === null) continue;
    $to = live_mmss((string) ($x['to'] ?? '')) ?? $from + 20000;
    if ($to < $from + 8000) $to = $from + 15000; if ($to > $from + 45000) $to = $from + 45000;      // a moment is 8 to 45 seconds
    $hl[] = ['from_ms' => max(0, $from - 1500), 'to_ms' => $to + 2500, 'speaker' => mb_substr(trim((string) ($x['speaker'] ?? '')), 0, 120), 'caption' => mb_substr(trim((string) ($x['caption'] ?? '')), 0, 300)];
  }
  usort($hl, fn($a, $b) => $a['from_ms'] <=> $b['from_ms']);
  $speakers = []; foreach ($lines as $l) { $k = (string) $l['name']; $speakers[$k] = ($speakers[$k] ?? 0) + mb_strlen((string) $l['text']); } arsort($speakers);
  $pts = []; foreach ($ai['topics'] as $t) foreach ((array) ($t['points'] ?? []) as $p) if (is_array($p) && trim((string) ($p['point'] ?? '')) !== '') $pts[] = ['topic' => trim((string) ($t['topic'] ?? '')), 'speaker' => trim((string) ($p['speaker'] ?? '')), 'point' => trim((string) $p['point']), 'at_ms' => live_mmss((string) ($p['at'] ?? ''))];
  return ['summary' => $ai['summary'], 'highlights' => $hl, 'points' => $pts,
    'decisions' => array_values(array_filter(array_map(fn($d) => ['decision' => trim((string) ($d['decision'] ?? '')), 'by' => trim((string) ($d['by'] ?? '')), 'at_ms' => live_mmss((string) ($d['at'] ?? ''))], $ai['decisions']), fn($d) => $d['decision'] !== '')),
    'actions' => array_values(array_filter(array_map(fn($a) => ['owner' => trim((string) ($a['owner'] ?? '')) ?: 'Not named', 'action' => trim((string) ($a['action'] ?? $a['task'] ?? '')), 'due' => trim((string) ($a['due'] ?? '')), 'at_ms' => live_mmss((string) ($a['at'] ?? ''))], $ai['actions']), fn($a) => $a['action'] !== '')),
    'speakers' => array_map(fn($k, $v) => ['name' => $k, 'share' => $v], array_keys($speakers), array_values($speakers)), 'made_at' => now()];
}
/** The minutes as Markdown: facts from the database, the discussion from the AI (or a plain record when there is no speech). */
function live_minutes_build(array $m): array {
  $mid = (int) $m['id']; $att = live_attendance($mid); $tz = 'Africa/Lagos';
  $st = strtotime(($m['started_at'] ?: $m['starts_at']) . ' UTC'); $en = strtotime(($m['ended_at'] ?: now()) . ' UTC');
  $lines = rows('SELECT name, at_ms, text FROM live_transcript WHERE meeting_id=? ORDER BY at_ms, id', [$mid]);
  $chat = array_values(array_filter(array_map(fn($e) => json_decode((string) $e['body'], true) + ['_n' => $e['nm']], rows("SELECT e.body, p.name nm FROM live_events e LEFT JOIN live_participants p ON p.id=e.from_pid WHERE e.meeting_id=? AND e.kind='chat' AND e.to_pid IS NULL ORDER BY e.id", [$mid])), fn($c) => ($c['text'] ?? '') !== ''));
  $tr = implode("\n", array_map(fn($l) => '[' . sprintf('%02d:%02d', intdiv((int) $l['at_ms'], 60000), intdiv((int) $l['at_ms'] % 60000, 1000)) . '] ' . $l['name'] . ': ' . $l['text'], $lines));
  $ch = implode("\n", array_map(fn($c) => $c['_n'] . ': ' . $c['text'], $chat));
  $ai = null; $note = '';
  if (!live_ai_allowed($m)) $note = 'AI minutes were switched off for this meeting.';      // v109.126: also when HQ has not switched them on for the country
  elseif (trim($tr) === '' && trim($ch) === '') $note = 'No speech was transcribed and no chat was written, so the discussion could not be minuted.';
  else {
    $ctx = 'Meeting: ' . $m['title'] . "\nHost: " . live_host_name($m) . "\nAgenda:\n" . ($m['agenda'] ?: '(none given)') . "\nPeople present: " . implode(', ', array_map(fn($a) => $a['name'] . ' (' . $a['title'] . ')', $att));
    $ai = live_ai_minutes($ctx, $tr, $ch);
    if (!$ai) $note = 'The AI could not write the discussion this time. HQ can try again from the meeting page. The transcript is kept.';
  }
  $one = fn($x) => trim(is_string($x) ? $x : json_encode($x, JSON_UNESCAPED_UNICODE));
  $md = '# Minutes: ' . $m['title'] . "\n\n" . '**Date:** ' . tz_when($st, $tz, true, true) . ' (Nigeria time)  ' . "\n"
    . '**Ended:** ' . tz_when($en, $tz, false) . ' (Nigeria time)  ' . "\n"
    . '**Duration:** ' . live_mins($en - $st) . '  ' . "\n" . '**Type:** ' . ($m['kind'] === 'voice' ? 'Voice call' : 'Video meeting') . ' on WDOS  ' . "\n"
    . '**Host:** ' . live_host_name($m) . '  ' . "\n" . '**Present:** ' . count($att) . ' ' . (count($att) === 1 ? 'person' : 'people') . "\n";
  $md .= "\n## Attendance\n\n| Name | Role | Time in the meeting |\n|---|---|---|\n";
  foreach ($att as $a) $md .= '| ' . str_replace('|', '/', $a['name']) . ' | ' . str_replace('|', '/', $a['title']) . ' | ' . live_mins($a['seconds']) . " |\n";
  if (trim((string) $m['agenda']) !== '') $md .= "\n## Agenda\n\n" . trim((string) $m['agenda']) . "\n";
  $li = fn($xs) => implode("\n", array_map(fn($x) => '- ' . $one($x), $xs)) . "\n";
  $recap = null;
  if ($ai) {      // v109.138: what matters, who said it, and the action points; never the whole conversation
    $recap = live_recap_from($ai, $lines);
    if ($ai['summary'] !== '') $md .= "\n## Executive summary\n\n" . $ai['summary'] . "\n";
    $acts = $recap['actions'];
    $md .= "\n## Action points\n\n" . ($acts ? "| # | Owner | Action | Due |\n|---|---|---|---|\n" . implode("\n", array_map(fn($a, $k) => '| ' . ($k + 1) . ' | ' . str_replace('|', '/', $a['owner']) . ' | ' . str_replace('|', '/', $a['action']) . ' | ' . str_replace('|', '/', $a['due'] ?: 'Not set') . ' |', $acts, array_keys($acts))) . "\n" : "No action point was given.\n");
    $dec = $recap['decisions'];
    $md .= "\n## Decisions\n\n" . ($dec ? implode("\n", array_map(fn($x, $k) => ($k + 1) . '. ' . $x['decision'] . ($x['by'] !== '' ? ' (' . $x['by'] . ')' : ''), $dec, array_keys($dec))) . "\n" : "No decision was recorded.\n");
    $items = array_values(array_filter($ai['topics'], fn($d) => is_array($d) && !empty($d['points'])));
    if ($items) { $md .= "\n## Key points: who said what\n";
      foreach ($items as $k => $d) {
        $md .= "\n### " . ($k + 1) . '. ' . trim((string) ($d['topic'] ?? 'Discussion')) . "\n\n";
        foreach ((array) $d['points'] as $c) { if (!is_array($c) || trim((string) ($c['point'] ?? '')) === '') continue; $sp = trim((string) ($c['speaker'] ?? '')); $pt = trim((string) $c['point']); $md .= '- ' . ($sp !== '' && mb_stripos($pt, $sp) !== 0 ? '**' . $sp . ':** ' : '') . $pt . "\n"; }
        if (trim((string) ($d['outcome'] ?? '')) !== '') $md .= "\n**Outcome:** " . trim((string) $d['outcome']) . "\n";
      } }
    $qs = array_values(array_filter($ai['questions'], fn($q) => is_array($q) && trim((string) ($q['question'] ?? '')) !== ''));
    if ($qs) $md .= "\n## Questions and answers\n\n" . implode("\n", array_map(fn($q) => '- **' . (trim((string) ($q['asked_by'] ?? '')) ?: 'A participant') . ' asked:** ' . trim((string) $q['question']) . ' **Answer' . (trim((string) ($q['answered_by'] ?? '')) !== '' ? ' (' . trim((string) $q['answered_by']) . ')' : '') . ':** ' . (trim((string) ($q['answer'] ?? '')) ?: 'Not answered'), $qs)) . "\n";
    if ($ai['next_meeting'] !== '') $md .= "\n## Next meeting\n\n" . $ai['next_meeting'] . "\n";
  }
  if (function_exists('live_polls_md')) $md .= live_polls_md($mid);      // v109.122: the polls and their results
  if (!$ai && $chat) $md .= "\n## Chat during the meeting\n\n" . $li(array_map(fn($c) => '**' . $c['_n'] . ':** ' . $c['text'], array_slice($chat, 0, 300)));      // the chat only when there are no AI minutes
  $md .= "\n---\n\n*" . ($ai ? 'Written by AI from the meeting\'s transcript and chat: the important points, decisions and action points. Attendance and times come from WDOS. The full recording and the recap are on the meeting page in WDOS. Tell WODDI HQ of any correction.' : ($note !== '' ? $note : 'Recorded by WDOS.')) . "*\n";
  $GLOBALS['wdos_live_recap'] = $recap;
  return [$md, $ai ? '' : $note];
}
/** v109.136: the minutes PDF. The first line of the Markdown is the title. v109.138: the transcript annex only when HQ switched it on for the meeting. */
function live_minutes_pdf(array $m, string $md): WPdf {
  require_once __DIR__ . '/pdf_fns.php';
  $st = strtotime(($m['started_at'] ?: $m['starts_at']) . ' UTC');
  $pdf = new WPdf('Minutes of the meeting', mb_substr($m['title'], 0, 90) . ' · ' . tz_when($st, 'Africa/Lagos', true, false), false, true);
  $pdf->markdown($md);
  if ((int) ($m['minutes_transcript'] ?? 0) === 1) {      // v109.138: off unless HQ asks for it on the meeting
    $lines = rows('SELECT name, at_ms, text FROM live_transcript WHERE meeting_id=? ORDER BY at_ms, id', [(int) $m['id']]);
    if ($lines) { $pdf->page(); $pdf->h2('Annex: the full transcript'); $pdf->note('Made by machine from the meeting\'s sound, line by line, with each speaker\'s name. It is kept so that nothing said in the meeting is lost.');
      $pdf->table([['Time', 0.1, 'L'], ['Speaker', 0.2, 'L'], ['What was said', 0.7, 'L']], array_map(fn($l) => [sprintf('%02d:%02d', intdiv((int) $l['at_ms'], 60000), intdiv((int) $l['at_ms'] % 60000, 1000)), (string) $l['name'], (string) $l['text']], $lines), false, 8, ['bold_first' => false]); }
  }
  return $pdf;
}
/** Simple Markdown (what live_minutes_build writes) to email HTML. */
function live_md_html(string $md): string {
  $out = ''; $list = false; $table = [];
  $inline = fn($s) => preg_replace(['/\*\*(.+?)\*\*/', '/(?<![*\w])\*(?!\s)(.+?)\*(?!\w)/'], ['<b>$1</b>', '<i>$1</i>'], htmlspecialchars($s));
  $flushT = function () use (&$table, &$out, $inline) {
    if (!$table) return; $out .= '<table style="border-collapse:collapse;width:100%;font-size:14px;margin:8px 0">';
    foreach ($table as $i => $cells) { $out .= '<tr>'; foreach ($cells as $c) $out .= $i === 0 ? '<th style="text-align:left;border-bottom:2px solid #D4006A;padding:6px">' . $inline($c) . '</th>' : '<td style="border-bottom:1px solid #eee;padding:6px">' . $inline($c) . '</td>'; $out .= '</tr>'; }
    $out .= '</table>'; $table = [];
  };
  foreach (explode("\n", $md) as $l) {
    $t = rtrim($l);
    if (preg_match('/^\|(.+)\|$/', $t, $x)) { if (preg_match('/^\|[-|\s]+\|$/', $t)) continue; $table[] = array_map('trim', explode('|', $x[1])); continue; }
    $flushT();
    if (preg_match('/^- (.*)$/', $t, $x)) { if (!$list) { $out .= '<ul style="margin:6px 0 10px;padding-left:22px">'; $list = true; } $out .= '<li style="margin:3px 0">' . $inline($x[1]) . '</li>'; continue; }
    if ($list) { $out .= '</ul>'; $list = false; }
    if (preg_match('/^(#{1,3}) (.*)$/', $t, $x)) { $sz = [1 => 21, 2 => 17, 3 => 15][strlen($x[1])]; $out .= '<p style="font-size:' . $sz . 'px;font-weight:700;margin:16px 0 6px;color:' . (strlen($x[1]) === 2 ? '#D4006A' : '#222') . '">' . $inline($x[2]) . '</p>'; continue; }
    if ($t === '---') { $out .= '<hr style="border:0;border-top:1px solid #ddd;margin:14px 0">'; continue; }
    if (trim($t) !== '') $out .= '<p style="margin:4px 0">' . $inline(trim($t)) . '</p>';
  }
  $flushT(); if ($list) $out .= '</ul>';
  return $out;
}
/** The minutes in her language; English when the translation could not be made. */
function live_minutes_in(int $mid, string $lang): string {
  $md = $lang !== 'en' ? val('SELECT md FROM live_minutes_texts WHERE meeting_id=? AND lang=?', [$mid, $lang]) : null;
  return (string) ($md ?: val('SELECT minutes_md FROM live_meetings WHERE id=?', [$mid]));
}
function live_translate_minutes(int $mid, string $md, array $langs): void {
  $names = function_exists('ai_lang') && defined('AI_LANG_NAMES') ? AI_LANG_NAMES : ['fr' => 'French', 'pt' => 'Portuguese', 'ar' => 'Arabic', 'sw' => 'Swahili'];
  foreach ($langs as $l) {
    if ($l === 'en' || !isset($names[$l]) || !class_exists('Ai') || !Ai::enabled()) continue;
    $r = Ai::chat('live_minutes_tr', 'Translate these meeting minutes into ' . $names[$l] . '. Keep the Markdown exactly (headings, lists, bold, the table). Keep names of people and places, WODDI, WGMN, WNNN, WDOS, dates and numbers as they are. Translate faithfully: add nothing. Answer with the translated Markdown only.',
      $md, ['class' => 'meeting', 'max_tokens' => 3500, 'timeout' => 90, 'ttl' => 0]);
    $t = trim((string) ($r['text'] ?? ''));
    if (($r['ok'] ?? false) && mb_strlen($t) > mb_strlen($md) * 0.5 && str_contains($t, '|'))
      q('REPLACE INTO live_minutes_texts (meeting_id,lang,md,updated_at) VALUES (?,?,?,?)', [$mid, $l, $t, now()]);
  }
}
/** Write the minutes and send them: to every invited person and the host in the app, by push and email; to guests who came, by email. */
function live_finish(int $mid, bool $resend = false): string {
  @set_time_limit(900); ignore_user_abort(true);
  if (!$resend && q("UPDATE live_meetings SET minutes_status='working', minutes_at=? WHERE id=? AND (minutes_status='pending' OR (minutes_status='working' AND minutes_at<?))", [now(), $mid, gmdate('Y-m-d H:i:s', time() - 900)])->rowCount() === 0) return 'taken';
  $m = live_get($mid);
  if (!$resend) {
    $GLOBALS['wdos_live_recap'] = null;
    [$md, $note] = live_minutes_build($m);
    q("UPDATE live_meetings SET minutes_md=?, minutes_note=?, minutes_status='ready', minutes_at=? WHERE id=?", [$md, mb_substr($note, 0, 400), now(), $mid]);
    try { q('UPDATE live_meetings SET recap_json=? WHERE id=?', [$GLOBALS['wdos_live_recap'] ? json_encode($GLOBALS['wdos_live_recap'], JSON_UNESCAPED_UNICODE) : null, $mid]); } catch (PDOException $e) { /* before migration 080 */ }      // v109.138: the recap
    q('DELETE FROM live_minutes_texts WHERE meeting_id=?', [$mid]);
    [$w, $p] = live_aud_where($m);
    $langs = array_map(fn($r) => (string) $r['lang'], rows("SELECT DISTINCT u.lang FROM users u WHERE u.status='active' AND (u.id=? OR $w OR u.id IN (SELECT user_id FROM live_attendance WHERE meeting_id=? AND user_id IS NOT NULL))", array_merge([(int) $m['host_id']], $p, [$mid])));
    live_translate_minutes($mid, $md, array_slice(array_values(array_diff($langs, ['en', ''])), 0, 5));
    $m = live_get($mid);
  }
  [$w, $p] = live_aud_where($m); $who = "(u.id=? OR $w OR u.id IN (SELECT user_id FROM live_attendance WHERE meeting_id=" . $mid . ' AND user_id IS NOT NULL))'; $ps = array_merge([(int) $m['host_id']], $p);
  $title = 'WDOS Live minutes: ' . mb_substr($m['title'], 0, 140);
  // v109.124: the minutes are followed like any message HQ sends: who opened the email, who read them in WDOS, and a gentle follow-up
  $tok = [];
  if (function_exists('eng_register')) { try { eng_register('minutes', $mid, 'Minutes: ' . $m['title'], $who, $ps, (int) $m['host_id'], true);
    foreach (rows("SELECT user_id, token FROM eng_recipients WHERE kind='minutes' AND ref_id=?", [$mid]) as $r) $tok[(int) $r['user_id']] = (string) $r['token']; } catch (PDOException $e) { error_log('[wdos minutes engagement] ' . $e->getMessage()); } }
  $GLOBALS['wdos_no_twin'] = true;
  try { $n = notify_many($who, $ps, 'meeting', $title, 'The meeting has ended and its minutes are ready. Open them to read the decisions and action points.', '#/live/' . $mid); }
  finally { $GLOBALS['wdos_no_twin'] = false; }
  $mails = 0;
  if (mail_configured()) {
    $html = []; $link = app_origin() . '/#/live/' . $mid;
    foreach (rows("SELECT u.id, u.email, u.first_name, u.lang FROM users u WHERE u.status='active' AND u.email<>'' AND u.email NOT LIKE '%.invalid' AND $who LIMIT 5000", $ps) as $r) {
      $l = (string) $r['lang']; $html[$l] ??= live_md_html(live_minutes_in($mid, $l));
      $lw = LIVE_MAIL_WORDS[$l] ?? LIVE_MAIL_WORDS['en']; [$tt] = ($l !== 'en' && isset(LIVE_MAIL_WORDS[$l]) && function_exists('note_in') ? note_in($l, $title, 'The meeting has ended and its minutes are ready. Open them to read the decisions and action points.') : null) ?? [$title];
      $t = $tok[(int) $r['id']] ?? ''; if ($t !== '' && function_exists('priv_allowed') && !priv_allowed('email_tracking', (int) $r['id'])) { $t = ''; }      // v109.126: no tracking without her yes
      $ok = mail_queue($r['email'], $r['first_name'], $tt, mail_wrap($lw['dear'] . ' ' . $r['first_name'] . ',', $html[$l] . ($t !== '' ? eng_pixel($t) : ''), $lw['Open in WDOS'], $t !== '' ? eng_link($t) : $link));
      if ($t !== '') q('UPDATE eng_recipients SET email_status=? WHERE kind=? AND ref_id=? AND user_id=?', [$ok ? 'queued' : 'not_sent', 'minutes', $mid, (int) $r['id']]);
      if ($ok) $mails++;
    }
    $html['en'] ??= live_md_html(live_minutes_in($mid, 'en'));
    foreach (rows("SELECT DISTINCT p.email, p.name FROM live_participants p JOIN live_attendance a ON a.participant_id=p.id WHERE p.meeting_id=? AND p.user_id IS NULL AND p.email<>''", [$mid]) as $g)
      if (mail_queue($g['email'], $g['name'], $title, mail_wrap('Dear ' . $g['name'] . ',', '<p>Thank you for attending. Here are the minutes.</p>' . $html['en']))) $mails++;
  }
  q('UPDATE live_meetings SET minutes_sent=? WHERE id=?', [$n, $mid]);
  if (PHP_SAPI !== 'cli') { $t0 = time(); push_drain(200); while (time() - $t0 < 150) { $d = mail_drain(40); if (($d['sent'] ?? 0) + ($d['failed'] ?? 0) === 0) break; } }
  return "minutes to $n, $mails emails";
}

/* ---- reminders and tidying, from the 5-minute timer ---------------------------------------------------------------------- */
function live_automations(array &$done): void {
  try {
    $now = time(); $morning = (int) gmdate('G') >= 7; $todayUtc = strtotime(gmdate('Y-m-d') . ' 00:00:00 UTC');
    foreach (rows("SELECT * FROM live_meetings WHERE status='scheduled' AND instant=0 AND starts_at>? AND starts_at<=?", [gmdate('Y-m-d H:i:s', $now - 600), gmdate('Y-m-d H:i:s', $now + 60 * 86400)]) as $m) {
      $ts = strtotime($m['starts_at'] . ' UTC'); $in = $ts - $now; $days = (int) round((strtotime(gmdate('Y-m-d', $ts) . ' 00:00:00 UTC') - $todayUtc) / 86400);
      $fresh = strtotime($m['created_at'] . ' UTC') > $now - 6 * 3600;      // just invited: no countdown on top of the invitation yet
      $what = $m['kind'] === 'voice' ? 'voice call' : 'meeting';
      if ($in <= 120) { $key = 'now'; $t = 'WDOS Live starting now: '; $b = fn($tz) => 'The ' . $what . ' is starting. Join now from your WDOS dashboard or the link.'; $mail = true; $g = true; }
      elseif ($in <= 1200) { $key = '15'; $t = 'WDOS Live in 15 minutes: '; $b = fn($tz) => 'Begins at ' . tz_when($ts, $tz, false) . '. The room opens now: check your sound and camera, then join.'; $mail = false; $g = false; }
      elseif ($in <= 3900) { $key = '60'; $t = 'WDOS Live in one hour: '; $b = fn($tz) => 'Begins at ' . tz_when($ts, $tz, false) . '. It is on your WDOS dashboard with the Join button.'; $mail = true; $g = true; }
      elseif ($days === 0 && $morning && !$fresh) { $key = 'today'; $t = 'WDOS Live today: '; $b = fn($tz) => 'The ' . $what . ' is today at ' . tz_when($ts, $tz, false) . '. See you there.'; $mail = true; $g = false; }
      elseif ($days === 1 && $morning && !$fresh) { $key = 'd1'; $t = 'WDOS Live tomorrow: '; $b = fn($tz) => 'The ' . $what . ' is tomorrow, ' . tz_when($ts, $tz, true, true) . '.'; $mail = true; $g = true; }
      elseif ($days >= 2 && $days <= 30 && $morning && !$fresh) { $key = 'd' . $days; $t = 'WDOS Live in ' . $days . ' days: '; $b = fn($tz) => $days . ' days to the ' . $what . ', ' . tz_when($ts, $tz, true, true) . '. It is on your dashboard with a countdown.'; $mail = false; $g = false; }
      else continue;
      if (!claim_send('live_' . $key . '_' . $m['id'])) continue;
      if ($key === 'now') { claim_send('live_15_' . $m['id']); claim_send('live_60_' . $m['id']); }
      elseif ($key === '15') claim_send('live_60_' . $m['id']);
      $n = live_tell($m, $t . mb_substr($m['title'], 0, 120), $b, $mail, $g);
      $done['live_' . $key . '_' . $m['id']] = "$n told";
    }
    // a meeting nobody has been in for 10 minutes has ended; a scheduled one nobody joined is closed a day after its end time
    foreach (rows("SELECT m.* FROM live_meetings m WHERE m.status='live' AND NOT EXISTS (SELECT 1 FROM live_participants p WHERE p.meeting_id=m.id AND p.state='in' AND p.last_seen_at>?) AND NOT EXISTS (SELECT 1 FROM live_participants p WHERE p.meeting_id=m.id AND p.last_seen_at>?)",
      [gmdate('Y-m-d H:i:s', $now - LIVE_STALE), gmdate('Y-m-d H:i:s', $now - 600)]) as $m) { live_sweep((int) $m['id']); if (live_end($m)) $done['live_end_' . $m['id']] = 'ended (empty)'; }
    q("UPDATE live_meetings SET status='ended', minutes_status='none' WHERE status='scheduled' AND ends_at<?", [gmdate('Y-m-d H:i:s', $now - 86400)]);
    foreach (rows("SELECT id FROM live_meetings WHERE minutes_status='pending' OR (minutes_status='working' AND minutes_at<?) LIMIT 2", [gmdate('Y-m-d H:i:s', $now - 900)]) as $r) $done['live_minutes_' . $r['id']] = live_finish((int) $r['id']);
    q("DELETE FROM live_events WHERE kind='sig' AND created_at<?", [gmdate('Y-m-d H:i:s', $now - 6 * 3600)]);
  } catch (PDOException $e) { error_log('[wdos live] ' . $e->getMessage()); }
}

/** v109.126 (D05): AI minutes and recording only where HQ switched them on, for the meeting's country (or for all countries). */
function live_ai_allowed(array $m): bool {
  if ((int) ($m['ai_minutes'] ?? 0) !== 1 || (function_exists('policy') ? (policy('live_ai_minutes') ?: 'on') : 'on') === 'off') return false;
  return !function_exists('priv_switch') || priv_switch('ai_minutes', (string) ($m['country_code'] ?? ''));
}
function live_rec_allowed(array $m): bool { return !function_exists('priv_switch') || priv_switch('recording', (string) ($m['country_code'] ?? '')); }
