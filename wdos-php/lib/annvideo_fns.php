<?php
declare(strict_types=1);
/* v109.124: large videos on announcements, with captions in each leader's language.
 * - HQ's browser sends the video in pieces of up to 8 MB (any size up to ANN_VIDEO_MAX_MB, 1 GB by default), so the server's upload
 *   limit never stops a long video. It is kept on disk under storage/ann (outside the web) and streamed with ranges, so a leader on
 *   a slow connection starts watching at once and can seek.
 * - Captions: HQ's browser reads the sound of the video and sends it in short pieces; each is written down by speech-to-text
 *   (class 'broadcast') with its timing. HQ can instead give a subtitles file (.srt or .vtt). Captions are then translated into the
 *   languages of the leaders the message reaches, piece by piece, by the browser while HQ waits and by the 5-minute timer after.
 * - A leader sees the captions in her own language, can switch, and can read the whole transcript instead of watching. */

const ANN_PIECE_MAX = 8388608;          // 8 MB a piece
function ann_video_max(): int { return max(50, (int) (cfg('ANN_VIDEO_MAX_MB') ?: 1024)) * 1048576; }
function av_dir(): string {
  $base = rtrim((string) cfg('PRIVATE_DIR', __DIR__ . '/../storage'), '/'); $d = $base . '/ann';
  if (!is_dir($d)) { @mkdir($d, 0750, true); @file_put_contents($base . '/.htaccess', "Require all denied\nDeny from all\n"); }
  return $d;
}
function av_file(int $id): string { return av_dir() . '/video-' . $id . '.bin'; }
function av_poster_file(int $id): string { return av_dir() . '/poster-' . $id . '.jpg'; }
function av_get(int $id): array { $v = row('SELECT * FROM ann_videos WHERE id=?', [$id]); if (!$v) fail(404, 'That video was not found.', 'not_found'); return $v; }
/** HQ always; otherwise only someone the message carrying it was sent to. */
function av_can(array $u, array $v): bool {
  if (is_hq($u)) return true;
  return !empty($v['announcement_id']) && $v['status'] === 'ready' && ann_user_can($u, (int) $v['announcement_id']);
}
function av_shape(array $v): array {
  $langs = array_map(fn($r) => ['lang' => $r['lang'], 'cues' => (int) $r['n']], rows('SELECT lang, COUNT(*) n FROM ann_video_cues WHERE video_id=? GROUP BY lang ORDER BY lang', [(int) $v['id']]));
  return ['id' => (int) $v['id'], 'title' => $v['title'], 'file_name' => $v['file_name'], 'mime' => $v['mime'], 'size' => (int) $v['size'], 'received' => (int) $v['received'],
    'seconds' => (int) $v['seconds'], 'status' => $v['status'], 'speech_lang' => $v['speech_lang'], 'captions' => $v['captions'], 'poster' => (int) $v['has_poster'] === 1,
    'caption_langs' => $langs, 'stream' => '/api/ann/videos/' . (int) $v['id'] . '/stream', 'announcement_id' => $v['announcement_id'] !== null ? (int) $v['announcement_id'] : null];
}

/** Send a file from disk with ranges (the player asks for the part it needs). */
function send_file_range(string $f, string $mime, string $downloadName = ''): never {
  if (!is_file($f)) fail(404, 'The video file is missing.', 'missing');
  while (ob_get_level()) ob_end_clean();
  $size = (int) filesize($f); $start = 0; $end = $size - 1;
  if (preg_match('/bytes=(\d*)-(\d*)/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $x)) {
    if ($x[1] !== '') $start = (int) $x[1]; if ($x[2] !== '') $end = min($end, (int) $x[2]); if ($x[1] === '' && $x[2] !== '') { $start = max(0, $size - (int) $x[2]); $end = $size - 1; }
    if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
    http_response_code(206); header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
  }
  header('Content-Type: ' . $mime); header('Accept-Ranges: bytes'); header('Content-Length: ' . ($end - $start + 1)); header('Cache-Control: private, max-age=3600'); header('X-Content-Type-Options: nosniff');
  if ($downloadName !== '') header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9 ._-]+/', '', $downloadName) . '"');
  $h = fopen($f, 'rb'); fseek($h, $start); $left = $end - $start + 1;
  while ($left > 0 && !feof($h)) { $chunk = fread($h, (int) min(1048576, $left)); echo $chunk; $left -= strlen($chunk); flush(); }
  fclose($h); exit;
}

/* ---- captions ---- */
/** Cut text into caption lines of at most about two short lines, at sentence and comma breaks where possible. */
function av_split(string $text, int $max = 84): array {
  $text = trim(preg_replace('/\s+/u', ' ', $text) ?? ''); if ($text === '') return [];
  $parts = preg_split('/(?<=[.!?…])\s+/u', $text) ?: [$text]; $out = [];
  foreach ($parts as $p) {
    while (mb_strlen($p) > $max) {
      $cut = mb_strrpos(mb_substr($p, 0, $max), ', '); if ($cut === false || $cut < $max / 3) $cut = mb_strrpos(mb_substr($p, 0, $max), ' ');
      if ($cut === false || $cut < 10) $cut = $max;
      $out[] = trim(mb_substr($p, 0, $cut + 1)); $p = trim(mb_substr($p, $cut + 1));
    }
    if ($p !== '') $out[] = $p;
  }
  return $out;
}
/** Timed caption lines for one piece of sound: from the speech-to-text timing when given, otherwise shared out by length. */
function av_cues(string $text, array $segments, int $startMs, int $durMs): array {
  $out = [];
  if ($segments) {
    foreach ($segments as $s) {
      $a = $startMs + (int) round($s['start'] * 1000); $b = $startMs + (int) round($s['end'] * 1000); $lines = av_split((string) $s['text']); $tot = max(1, array_sum(array_map('mb_strlen', $lines))); $t = $a;
      foreach ($lines as $l) { $d = (int) round(($b - $a) * mb_strlen($l) / $tot); $out[] = [$t, max($t + 400, $t + $d), $l]; $t += $d; }
    }
    return $out;
  }
  $lines = av_split($text); $tot = max(1, array_sum(array_map('mb_strlen', $lines))); $t = $startMs;
  foreach ($lines as $l) { $d = (int) round($durMs * mb_strlen($l) / $tot); $out[] = [$t, $t + max(600, $d), $l]; $t += $d; }
  return $out;
}
function av_store_cues(int $vid, string $lang, array $cues): int {
  $seq = (int) (val('SELECT COALESCE(MAX(seq),-1) FROM ann_video_cues WHERE video_id=? AND lang=?', [$vid, $lang]) ?? -1); $n = 0;
  foreach ($cues as [$a, $b, $tx]) { $seq++; q('INSERT INTO ann_video_cues (video_id,lang,seq,start_ms,end_ms,text) VALUES (?,?,?,?,?,?)', [$vid, $lang, $seq, max(0, (int) $a), max((int) $a + 300, (int) $b), mb_substr($tx, 0, 400)]); $n++; }
  return $n;
}
/** Read an .srt or .vtt file into timed lines. */
function av_parse_subs(string $raw): array {
  $raw = str_replace(["\r\n", "\r"], "\n", preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? ''); $out = [];
  $ms = function (string $t): int { if (!preg_match('/(?:(\d+):)?(\d{1,2}):(\d{2})[.,](\d{1,3})/', $t, $m)) return -1; return (((int) $m[1] * 60 + (int) $m[2]) * 60 + (int) $m[3]) * 1000 + (int) str_pad($m[4], 3, '0'); };
  foreach (preg_split('/\n{2,}/', $raw) ?: [] as $block) {
    $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn($x) => $x !== ''));
    foreach ($lines as $i => $l) if (str_contains($l, '-->')) {
      [$a, $b] = array_map('trim', explode('-->', $l, 2)); $a = $ms($a); $b = $ms(preg_replace('/\s.*$/', '', $b) ?? '');
      $txt = trim(strip_tags(implode(' ', array_slice($lines, $i + 1))));
      if ($a >= 0 && $b > $a && $txt !== '') $out[] = [$a, $b, mb_substr($txt, 0, 400)];
      break;
    }
  }
  return $out;
}
function av_vtt(int $vid, string $lang): string {
  $f = fn(int $ms) => sprintf('%02d:%02d:%02d.%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
  $o = "WEBVTT\n\n"; $top = function_exists('setting') && setting('av_burned_' . $vid) === '1' ? ' line:6% position:50% align:center' : '';      // v109.132: above the picture's own captions
  foreach (rows('SELECT start_ms, end_ms, text FROM ann_video_cues WHERE video_id=? AND lang=? ORDER BY seq', [$vid, $lang]) as $c)
    $o .= $f((int) $c['start_ms']) . ' --> ' . $f((int) $c['end_ms']) . $top . "\n" . str_replace('-->', '->', (string) $c['text']) . "\n\n";
  return $o;
}
/** Translate the next caption lines into $lang (up to $max lines, in batches of 40). Returns how many lines are still to do, or -1 when AI is unavailable. */
function av_translate(int $vid, string $lang, int $max = 80): int {
  $v = row('SELECT speech_lang FROM ann_videos WHERE id=?', [$vid]); if (!$v) return 0;
  $src = (string) $v['speech_lang']; if ($lang === $src) return 0;
  $total = (int) val('SELECT COUNT(*) FROM ann_video_cues WHERE video_id=? AND lang=?', [$vid, $src]);
  $done = (int) val('SELECT COUNT(*) FROM ann_video_cues WHERE video_id=? AND lang=?', [$vid, $lang]);
  if ($done >= $total) return 0;
  if (!class_exists('Ai') || !Ai::enabled()) return -1;
  $names = AI_LANG_NAMES; $did = 0;
  while ($did < $max && $done < $total) {
    $batch = rows('SELECT seq, start_ms, end_ms, text FROM ann_video_cues WHERE video_id=? AND lang=? AND seq>=? ORDER BY seq LIMIT 40', [$vid, $src, $done]);
    if (!$batch) break;
    $in = array_map(fn($c) => (string) $c['text'], $batch);
    $r = Ai::chat('video_captions', 'You translate the captions of a video from WODDI (a women\'s development organisation; WGMN and WNNN are its networks; WDOS is its platform) from '
      . ($names[$src] ?? 'English') . ' into ' . ($names[$lang] ?? $lang) . '. You get a JSON array of caption lines in order. Answer with a JSON array of exactly the same number of strings, '
      . 'one translation for each line, in the same order. Keep names of people and places, WODDI, WGMN, WNNN, WDOS, dates and numbers as they are. Translate faithfully, add nothing, keep each line short.',
      json_encode($in, JSON_UNESCAPED_UNICODE), ['class' => 'broadcast', 'max_tokens' => 3000, 'timeout' => 90, 'ttl' => 30 * 86400]);
    if (!($r['ok'] ?? false)) return -1;
    $out = preg_match('/\[.*\]/s', (string) $r['text'], $m) ? json_decode($m[0], true) : null;
    if (!is_array($out) || count($out) !== count($in)) {      // the answer did not line up: translate this batch line by line rather than guess
      $out = [];
      foreach ($in as $line) { $r1 = Ai::chat('video_captions', 'Translate this caption line of a WODDI video from ' . ($names[$src] ?? 'English') . ' into ' . ($names[$lang] ?? $lang) . '. Keep names, WODDI, WGMN, WNNN, WDOS and numbers as they are. Answer with the translation only.', $line, ['class' => 'broadcast', 'max_tokens' => 200, 'ttl' => 30 * 86400]);
        if (!($r1['ok'] ?? false)) return -1; $out[] = trim((string) $r1['text']); }
    }
    foreach ($batch as $i => $c) q('INSERT IGNORE INTO ann_video_cues (video_id,lang,seq,start_ms,end_ms,text) VALUES (?,?,?,?,?,?)', [$vid, $lang, (int) $c['seq'], (int) $c['start_ms'], (int) $c['end_ms'], mb_substr(trim((string) $out[$i]) ?: (string) $c['text'], 0, 400)]);
    $did += count($batch); $done += count($batch);
  }
  return max(0, $total - $done);
}
/** The 5-minute timer finishes the caption languages a sent message still needs. */
function av_cron(array &$done): void {
  try {
    $budget = 120;
    foreach (rows("SELECT v.id, v.announcement_id, v.speech_lang FROM ann_videos v JOIN announcements a ON a.id=v.announcement_id WHERE v.status='ready' AND v.captions='ready' AND a.sent_at IS NOT NULL AND a.sent_at > ?", [gmdate('Y-m-d H:i:s', time() - 14 * 86400)]) as $v) {
      foreach (av_needed_langs((int) $v['id']) as $l) {
        if ($budget <= 0) return;
        $left = av_translate((int) $v['id'], $l, min(80, $budget)); if ($left < 0) return;
        $budget -= 80; $done['captions_' . $v['id'] . '_' . $l] = $left . ' left';
      }
    }
  } catch (PDOException $e) { error_log('[wdos captions] ' . $e->getMessage()); }
}
/** The languages the captions should be in: those of the people the message reached, apart from the language spoken. */
function av_needed_langs(int $vid): array {
  $v = row('SELECT announcement_id, speech_lang FROM ann_videos WHERE id=?', [$vid]); if (!$v || !$v['announcement_id']) return [];
  $ls = []; foreach (rows('SELECT DISTINCT langs FROM eng_recipients WHERE kind=? AND ref_id=?', ['announcement', (int) $v['announcement_id']]) as $r) foreach (explode(',', (string) $r['langs']) as $l) if ($l !== '') $ls[$l] = true;
  unset($ls[(string) $v['speech_lang']]);
  return array_values(array_intersect(array_keys($ls), array_merge(['en'], NOTE_LANGS)));
}
