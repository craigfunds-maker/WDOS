<?php
declare(strict_types=1);
/* v109.124: routes for large videos on announcements, their captions and translations. Functions in annvideo_fns.php. */

/** How much space videos and meeting recordings use, against the limit HQ's hosting allows (STORAGE_MAX_MB, 12 GB by default). */
function av_storage(): array {
  $used = (int) (val("SELECT COALESCE(SUM(GREATEST(size,received)),0) FROM ann_videos WHERE status<>'deleted'") ?? 0);
  try { $used += (int) (val('SELECT COALESCE(SUM(bytes),0) FROM live_recordings') ?? 0); } catch (PDOException $e) { /* before WDOS Live */ }
  return ['used' => $used, 'max' => max(1024, (int) (cfg('STORAGE_MAX_MB') ?: 12288)) * 1048576];
}
route('GET', '/hq/ann/storage', function () { require_hq(); return av_storage() + ['video_max' => ann_video_max()]; });

/** HQ starts sending a video. Nothing is attached to a message until she sends it. */
route('POST', '/hq/ann/videos', function () {
  $me = require_hq(); $b = body(); $size = (int) ($b['size'] ?? 0); $mime = strtolower(trim((string) ($b['mime'] ?? '')));
  if (!preg_match('#^video/(mp4|webm|quicktime|x-matroska|3gpp|ogg|x-m4v)$#', $mime)) fail(422, 'Choose a video file (MP4, WebM or MOV).', 'type');
  if ($size <= 0) fail(422, 'That video file is empty.', 'size');
  if ($size > ann_video_max()) fail(413, 'That video is too large. The limit is ' . round(ann_video_max() / 1048576) . ' MB. Shorten it or send it in parts.', 'too_big');
  $st = av_storage(); if ($st['used'] + $size > $st['max']) fail(507, 'There is not enough space for this video. Delete old videos or meeting recordings first.', 'storage_full');
  $lang = (string) ($b['speech_lang'] ?? 'en'); if (!in_array($lang, array_merge(['en'], NOTE_LANGS), true)) $lang = 'en';      // English unless HQ says otherwise
  $id = ins('INSERT INTO ann_videos (title,file_name,mime,size,speech_lang,created_by,created_at) VALUES (?,?,?,?,?,?,?)',
    [mb_substr(trim((string) ($b['title'] ?? '')), 0, 190), mb_substr(basename((string) ($b['file_name'] ?? 'video')), 0, 190), $mime, $size, $lang, (int) $me['id'], now()]);
  @file_put_contents(av_file($id), '');
  log_activity((int) $me['id'], null, 'ann_video', mb_substr((string) ($b['file_name'] ?? ''), 0, 120));
  return ['ok' => true, 'video' => av_shape(av_get($id)), 'piece' => ANN_PIECE_MAX];
});
/** One piece of the video, in order. A piece sent twice (after a lost answer) is ignored. */
route('POST', '/hq/ann/videos/(\d+)/piece', function ($id) {
  require_hq(); $v = av_get((int) $id); if ($v['status'] !== 'uploading') fail(409, 'This video has already been received.', 'done');
  $seq = (int) ($_GET['seq'] ?? -1); if ($seq !== (int) $v['pieces']) return ['ok' => true, 'skipped' => true, 'next' => (int) $v['pieces'], 'received' => (int) $v['received']];
  $bin = file_get_contents('php://input') ?: '';
  if ($bin === '' || strlen($bin) > ANN_PIECE_MAX) fail(422, 'That piece could not be read.', 'piece');
  if ((int) $v['received'] + strlen($bin) > (int) $v['size']) fail(422, 'More was sent than the size of the video.', 'piece');
  if (@file_put_contents(av_file((int) $id), $bin, FILE_APPEND | LOCK_EX) !== strlen($bin)) fail(507, 'WDOS could not save the video. The server may be full.', 'disk');
  q('UPDATE ann_videos SET received=received+?, pieces=pieces+1 WHERE id=? AND pieces=?', [strlen($bin), (int) $id, $seq]);
  return ['ok' => true, 'next' => $seq + 1, 'received' => (int) $v['received'] + strlen($bin)];
});
/** All of it has arrived: its length, and a picture from it for the player (made by HQ's browser). */
route('POST', '/hq/ann/videos/(\d+)/done', function ($id) {
  require_hq(); $v = av_get((int) $id); $b = body();
  clearstatcache(); $have = is_file(av_file((int) $id)) ? (int) filesize(av_file((int) $id)) : 0;
  if ($have !== (int) $v['size']) fail(409, 'The video has not fully arrived yet (' . $have . ' of ' . $v['size'] . ' bytes). Keep this page open.', 'incomplete');
  if (preg_match('#^data:image/jpeg;base64,(.+)$#', (string) ($b['poster'] ?? ''), $m)) { $jpg = base64_decode($m[1], true); if ($jpg !== false && strlen($jpg) < 2000000 && strncmp($jpg, "\xFF\xD8", 2) === 0) { file_put_contents(av_poster_file((int) $id), $jpg); q('UPDATE ann_videos SET has_poster=1 WHERE id=?', [(int) $id]); } }
  q("UPDATE ann_videos SET status='ready', seconds=?, title=COALESCE(NULLIF(?,''), title) WHERE id=?", [max(0, min(86400, (int) ($b['seconds'] ?? 0))), mb_substr(trim((string) ($b['title'] ?? '')), 0, 190), (int) $id]);
  return ['ok' => true, 'video' => av_shape(av_get((int) $id))];
});
/** A short piece of the video's sound (a WAV, made by HQ's browser), written down with its timing as captions. */
route('POST', '/hq/ann/videos/(\d+)/sound', function ($id) {
  $me = require_hq(); $v = av_get((int) $id); $start = max(0, (int) ($_GET['start_ms'] ?? 0)); $dur = max(500, min(60000, (int) ($_GET['dur_ms'] ?? 25000))); $seq = (int) ($_GET['seq'] ?? 0);
  $bin = file_get_contents('php://input') ?: '';
  if ($bin === '' || strlen($bin) > 4 * 1048576) fail(422, 'That piece of sound could not be read.', 'sound');
  if ($seq === 0) { q('DELETE FROM ann_video_cues WHERE video_id=?', [(int) $id]); q("UPDATE ann_videos SET captions='working' WHERE id=?", [(int) $id]); }
  if (!class_exists('Ai') || !Ai::enabled()) fail(503, 'Speech to text is not available. Give a subtitles file instead.', 'ai_off');
  $r = Ai::transcribe('video_captions', $bin, 'audio/wav', (string) $v['speech_lang'], ['class' => 'broadcast', 'user_id' => (int) $me['id']]);
  if (!($r['ok'] ?? false)) {
    if (($r['detail'] ?? '') === 'no words heard' || ($r['reason'] ?? '') === 'all_failed' && str_contains((string) ($r['detail'] ?? ''), 'no words')) return ['ok' => true, 'lines' => 0, 'text' => ''];
    fail(502, 'Speech to text did not answer (' . ($r['reason'] ?? 'error') . '). Try again, or give a subtitles file.', 'stt');
  }
  $n = av_store_cues((int) $id, (string) $v['speech_lang'], av_cues((string) $r['text'], (array) ($r['segments'] ?? []), $start, $dur));
  return ['ok' => true, 'lines' => $n, 'text' => mb_substr((string) $r['text'], 0, 1000)];
});
/** HQ already has subtitles: an .srt or .vtt file, in the language spoken. */
route('POST', '/hq/ann/videos/(\d+)/subs', function ($id) {
  require_hq(); $v = av_get((int) $id); $cues = av_parse_subs(mb_substr((string) (body()['text'] ?? ''), 0, 2000000));
  if (!$cues) fail(422, 'No timed lines were found. Give an .srt or .vtt subtitles file.', 'subs');
  // v109.132: HQ may also give the subtitles of another language (a human translation); WDOS then does not machine-translate that one
  $lang = (string) (body()['lang'] ?? ''); if ($lang === '' || $lang === (string) $v['speech_lang']) $lang = (string) $v['speech_lang'];
  elseif (!in_array($lang, array_merge(['en'], NOTE_LANGS), true)) fail(422, 'Choose a language.', 'lang');
  if ($lang === (string) $v['speech_lang']) q('DELETE FROM ann_video_cues WHERE video_id=?', [(int) $id]);
  else { if (!val('SELECT 1 FROM ann_video_cues WHERE video_id=? AND lang=? LIMIT 1', [(int) $id, (string) $v['speech_lang']])) fail(409, 'Give the subtitles of the spoken language first.', 'speech_first');
    q('DELETE FROM ann_video_cues WHERE video_id=? AND lang=?', [(int) $id, $lang]); }
  av_store_cues((int) $id, $lang, $cues); q("UPDATE ann_videos SET captions='ready' WHERE id=?", [(int) $id]);
  if (array_key_exists('burned', body()) && function_exists('set_setting')) set_setting('av_burned_' . (int) $id, !empty(body()['burned']) ? '1' : '0');      // its spoken-language captions are already in the picture
  return ['ok' => true, 'video' => av_shape(av_get((int) $id))];
});
/** Captions finished, or removed. */
route('POST', '/hq/ann/videos/(\d+)/captions', function ($id) {
  require_hq(); av_get((int) $id); $on = (body()['state'] ?? '') === 'ready';
  if (!$on) q('DELETE FROM ann_video_cues WHERE video_id=?', [(int) $id]);
  elseif (!val('SELECT 1 FROM ann_video_cues WHERE video_id=? LIMIT 1', [(int) $id])) fail(422, 'No words were heard in this video, so there are no captions to keep.', 'no_words');
  q('UPDATE ann_videos SET captions=? WHERE id=?', [$on ? 'ready' : 'none', (int) $id]);
  return ['ok' => true, 'video' => av_shape(av_get((int) $id))];
});
/** Translate the next part of the captions into one language. The browser asks again until nothing is left. */
route('POST', '/hq/ann/videos/(\d+)/translate', function ($id) {
  require_hq(); $v = av_get((int) $id); $l = (string) (body()['lang'] ?? '');
  if (!in_array($l, array_merge(['en'], NOTE_LANGS), true)) fail(422, 'Choose a language.', 'lang');
  if ($v['captions'] !== 'ready') fail(409, 'Make the captions first.', 'no_captions');
  $left = av_translate((int) $id, $l, 80);
  if ($left < 0) fail(503, 'Translation is not available right now. WDOS will finish it by itself later.', 'ai_off');
  return ['ok' => true, 'left' => $left, 'video' => av_shape(av_get((int) $id))];
});
route('POST', '/hq/ann/videos/(\d+)/delete', function ($id) {
  $me = require_hq(); $v = av_get((int) $id);
  q('DELETE FROM ann_video_cues WHERE video_id=?', [(int) $id]); @unlink(av_file((int) $id)); @unlink(av_poster_file((int) $id));
  q("UPDATE ann_videos SET status='deleted', received=0, size=0 WHERE id=?", [(int) $id]);
  log_activity((int) $me['id'], null, 'ann_video_deleted', mb_substr($v['title'] ?: $v['file_name'], 0, 120));
  return ['ok' => true];
});
/* ---- watching ---- */
route('GET', '/ann/videos/(\d+)/stream', function ($id) {
  $u = require_user(); $v = av_get((int) $id); if (!av_can($u, $v)) fail(403, 'This video was not sent to you.', 'forbidden');
  if ($v['status'] === 'deleted') fail(404, 'This video was deleted.', 'deleted');
  send_file_range(av_file((int) $id), (string) $v['mime'], !empty($_GET['download']) ? (($v['title'] ?: pathinfo($v['file_name'], PATHINFO_FILENAME)) . '.' . (str_contains($v['mime'], 'webm') ? 'webm' : (str_contains($v['mime'], 'quicktime') ? 'mov' : 'mp4'))) : '');
});
route('GET', '/ann/videos/(\d+)/poster', function ($id) {
  $u = require_user(); $v = av_get((int) $id); if (!av_can($u, $v)) fail(403, 'This video was not sent to you.', 'forbidden');
  send_file_range(av_poster_file((int) $id), 'image/jpeg');
});
route('GET', '/ann/videos/(\d+)/captions/([a-z]{2,3})\.vtt', function ($id, $lang) {
  $u = require_user(); $v = av_get((int) $id); if (!av_can($u, $v)) fail(403, 'This video was not sent to you.', 'forbidden');
  while (ob_get_level()) ob_end_clean();
  header('Content-Type: text/vtt; charset=utf-8'); header('Cache-Control: private, max-age=300'); echo av_vtt((int) $id, $lang); exit;
});
/** The words of the video as text, for reading instead of watching (and for slow connections). */
route('GET', '/ann/videos/(\d+)/transcript', function ($id) {
  $u = require_user(); $v = av_get((int) $id); if (!av_can($u, $v)) fail(403, 'This video was not sent to you.', 'forbidden');
  $l = preg_match('/^[a-z]{2,3}$/', (string) ($_GET['lang'] ?? '')) ? $_GET['lang'] : (string) $v['speech_lang'];
  if (!val('SELECT 1 FROM ann_video_cues WHERE video_id=? AND lang=? LIMIT 1', [(int) $id, $l])) $l = (string) $v['speech_lang'];
  return ['lang' => $l, 'lines' => array_map(fn($c) => ['at' => (int) $c['start_ms'], 'text' => $c['text']], rows('SELECT start_ms, text FROM ann_video_cues WHERE video_id=? AND lang=? ORDER BY seq', [(int) $id, $l]))];
});
