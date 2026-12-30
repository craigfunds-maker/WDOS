<?php
declare(strict_types=1);
/* v109.138 (Azeez, 30 Dec 2026): "the meeting https://woddicrm.org/#/live/4 created 4 different videos, that shouldn't be. I want one single
 * consolidated video, no matter how long the meeting takes."
 *
 * The host's browser records the meeting as WebM (MediaRecorder). A meeting can still end up in several parts: the host stops and starts
 * again, her browser reconnects, another host takes over, or (before v109.138) the 18.5 MB parts. After the meeting ends, the timer joins
 * every WebM part of the meeting into ONE file: the clusters of each part are copied in order with their times moved along, so the parts play
 * one after the other; the file gets its duration, and a cue index so the player can jump to any minute. The parts are then removed.
 * No ffmpeg is needed (shared hosting has none): this is a byte-level copy, nothing is re-encoded, so quality is unchanged.
 * A part in another format (MP4 from Safari) cannot be joined and stays as it is. */

const WEBM_TOP = [0x1F43B675 => 'cluster', 0x1C53BB6B => 'cues', 0x1254C367 => 'tags', 0x1549A966 => 'info', 0x1654AE6B => 'tracks', 0x114D9B74 => 'seekhead', 0x1941A469 => 'attachments', 0x1043A770 => 'chapters', 0x18538067 => 'segment', 0x1A45DFA3 => 'ebml', 0xEC => 'void'];

/** An EBML number from the file: [value, bytes read, raw bytes]. For a size, -1 means "unknown". Null at the end of the file. */
function webm_vint($h, bool $id): ?array {
  $b = fread($h, 1); if ($b === '' || $b === false) return null;
  $c = ord($b); $len = 1; $mask = 0x80;
  while ($len <= 8 && !($c & $mask)) { $mask >>= 1; $len++; }
  if ($len > 8) throw new RuntimeException('bad vint');
  $raw = $b; if ($len > 1) { $more = fread($h, $len - 1); if ($more === false || strlen($more) !== $len - 1) return null; $raw .= $more; }
  if ($id) { $v = 0; for ($i = 0; $i < $len; $i++) $v = ($v << 8) | ord($raw[$i]); return [$v, $len, $raw]; }
  $v = $c & ($mask - 1); $ones = $v === $mask - 1;
  for ($i = 1; $i < $len; $i++) { $o = ord($raw[$i]); $v = ($v << 8) | $o; if ($o !== 0xFF) $ones = false; }
  return [$ones ? -1 : $v, $len, $raw];
}
function webm_size(int $n, int $len = 0): string {      // a size as an EBML number, in $len bytes (8 for the sizes patched later)
  if ($len === 0) { $len = 1; while ($len < 8 && $n >= (1 << (7 * $len)) - 1) $len++; }
  $out = ''; for ($i = $len - 1; $i >= 0; $i--) $out .= chr(($n >> (8 * $i)) & 0xFF);
  $out[0] = chr(ord($out[0]) | (0x80 >> ($len - 1))); return $out;
}
function webm_id(int $id): string { $s = ''; while ($id > 0) { $s = chr($id & 0xFF) . $s; $id >>= 8; } return $s; }
function webm_el(int $id, string $data): string { return webm_id($id) . webm_size(strlen($data)) . $data; }
function webm_uint(int $n): string { $s = ''; do { $s = chr($n & 0xFF) . $s; $n >>= 8; } while ($n > 0); return $s; }
function webm_read_uint(string $b): int { $v = 0; for ($i = 0; $i < strlen($b); $i++) $v = ($v << 8) | ord($b[$i]); return $v; }
/** The children of a known-size master element held in memory: [[id, data], ...]. */
function webm_children(string $data): array {
  $h = fopen('php://memory', 'w+b'); fwrite($h, $data); rewind($h); $out = [];
  while (($id = webm_vint($h, true)) && ($sz = webm_vint($h, false))) { if ($sz[0] < 0) break; $out[] = [$id[0], (string) fread($h, $sz[0])]; }
  fclose($h); return $out;
}
/** What must match for two parts to play as one: per track, its number, type, codec and picture or sound settings (not its random UID). */
function webm_track_sig(string $tracks): string {
  $sig = [];
  foreach (webm_children($tracks) as [$id, $d]) { if ($id !== 0xAE) continue; $t = [];
    foreach (webm_children($d) as [$cid, $cd]) {
      if ($cid === 0x83) $t[$cid] = webm_read_uint($cd); elseif ($cid === 0x86) $t[$cid] = $cd;      // not the track number: Chrome numbers video and sound either way round
      elseif ($cid === 0xE0 || $cid === 0xE1) foreach (webm_children($cd) as [$k, $v]) if (in_array($k, [0xB0, 0xBA, 0x9F], true)) $t[$cid . '.' . $k] = webm_read_uint($v);
    }
    ksort($t); $sig[] = json_encode($t); }
  sort($sig); return implode('|', $sig);
}
/** Track number by type and codec ("1:V_VP8" => 1), so the blocks of a later part can be renumbered to match the first. */
function webm_track_nums(string $tracks): array {
  $out = [];
  foreach (webm_children($tracks) as [$id, $d]) if ($id === 0xAE) { $n = 0; $k = ''; $c = ''; foreach (webm_children($d) as [$x, $v]) { if ($x === 0xD7) $n = webm_read_uint($v); if ($x === 0x83) $k = (string) webm_read_uint($v); if ($x === 0x86) $c = $v; } $out[$k . ':' . $c] = $n; }
  return $out;
}
function webm_video_track(string $tracks): int {
  foreach (webm_children($tracks) as [$id, $d]) if ($id === 0xAE) { $n = 0; $type = 0; foreach (webm_children($d) as [$c, $v]) { if ($c === 0xD7) $n = webm_read_uint($v); if ($c === 0x83) $type = webm_read_uint($v); } if ($type === 1) return $n; }
  return 1;
}
/** Read one WebM file: its header parts, then each cluster handed to $onCluster(int $timecode, string $blocks, int $lastMs, bool $keyFirst).
 *  Returns ['ebml', 'info', 'tracks', 'scale'] or null when it is not WebM. A damaged stretch (a piece that never arrived) is skipped to the
 *  next cluster. */
function webm_scan(string $path, ?callable $onCluster = null, array $renum = []): ?array {
  $h = @fopen($path, 'rb'); if (!$h) return null; $size = filesize($path);
  try {
    $e = webm_vint($h, true); if (!$e || $e[0] !== 0x1A45DFA3) return null;
    $es = webm_vint($h, false); $ebml = $e[2] . $es[2] . fread($h, $es[0]);
    $s = webm_vint($h, true); if (!$s || $s[0] !== 0x18538067) return null; $ss = webm_vint($h, false);
    $segEnd = $ss[0] < 0 ? $size : min($size, ftell($h) + $ss[0]);
    $info = ''; $tracks = ''; $scale = 1000000; $video = 1;
    while (ftell($h) < $segEnd) {
      $at = ftell($h); $id = webm_vint($h, true); if (!$id) break; $sz = webm_vint($h, false); if (!$sz) break;
      if (!isset(WEBM_TOP[$id[0]]) || ($sz[0] >= 0 && $sz[0] > $segEnd - ftell($h) + 16)) { if (!webm_resync($h, $at + 1, $segEnd)) break; continue; }
      if ($id[0] === 0x1549A966) { $info = (string) fread($h, $sz[0]); foreach (webm_children($info) as [$c, $v]) if ($c === 0x2AD7B1) $scale = webm_read_uint($v); continue; }
      if ($id[0] === 0x1654AE6B) { $tracks = (string) fread($h, $sz[0]); $video = webm_video_track($tracks); continue; }
      if ($id[0] !== 0x1F43B675) { if ($sz[0] < 0) break; fseek($h, $sz[0], SEEK_CUR); continue; }
      // a cluster: its time, then its blocks
      $end = $sz[0] < 0 ? $segEnd : ftell($h) + $sz[0]; $tc = null; $blocks = ''; $last = 0; $keyFirst = null; $bad = false;
      while (ftell($h) < $end) {
        $cat = ftell($h); $cid = webm_vint($h, true); if (!$cid) break;
        if (isset(WEBM_TOP[$cid[0]])) { fseek($h, $cat); break; }      // the next cluster (an unknown-size cluster ends where the next begins)
        $csz = webm_vint($h, false); if (!$csz || $csz[0] < 0 || $csz[0] > $end - ftell($h)) { $bad = true; break; }
        $d = (string) fread($h, $csz[0]); if (strlen($d) !== $csz[0]) { $bad = true; break; }
        if ($cid[0] === 0xE7) { $tc = webm_read_uint($d); continue; }
        if ($cid[0] !== 0xA3 && $cid[0] !== 0xA0) continue;      // Position and PrevSize are left out: they would be wrong in the joined file
        $blk = $d; $dur = 0;
        if ($cid[0] === 0xA0) { $blk = ''; foreach (webm_children($d) as [$k, $v]) { if ($k === 0xA1) $blk = $v; if ($k === 0x9B) $dur = webm_read_uint($v); } }
        if (strlen($blk) >= 4) {
          $tl = 1; $b0 = ord($blk[0]); while ($tl < 8 && !($b0 & (0x80 >> ($tl - 1)))) $tl++;
          $track = $b0 & ((0x80 >> ($tl - 1)) - 1); for ($i = 1; $i < $tl; $i++) $track = ($track << 8) | ord($blk[$i]);
          $rel = unpack('n', substr($blk, $tl, 2))[1]; if ($rel >= 0x8000) $rel -= 0x10000;
          $last = max($last, $rel + $dur);
          if ($track === $video && $keyFirst === null) $keyFirst = $cid[0] === 0xA3 ? (bool) (ord($blk[$tl + 2]) & 0x80) : false;
          if (isset($renum[$track]) && $renum[$track] !== $track && $tl === 1 && $renum[$track] < 127) {
            $nb = chr(0x80 | $renum[$track]) . substr($blk, 1);
            if ($cid[0] === 0xA3) $d = $nb; else { $g = ''; foreach (webm_children($d) as [$k, $v]) $g .= webm_el($k, $k === 0xA1 ? $nb : $v); $d = $g; $csz[2] = webm_size(strlen($d)); }
          }
        }
        $blocks .= $cid[2] . $csz[2] . $d;
      }
      if ($tc !== null && $blocks !== '' && $onCluster) $onCluster($tc, $blocks, (int) round(($tc + $last) * $scale / 1e6), (bool) $keyFirst);
      if ($bad && !webm_resync($h, ftell($h), $segEnd)) break;
    }
    return ['ebml' => $ebml, 'info' => $info, 'tracks' => $tracks, 'scale' => $scale, 'video' => $video];
  } catch (Throwable $x) { error_log('[wdos webm] ' . basename($path) . ': ' . $x->getMessage()); return null; }
  finally { fclose($h); }
}
/** After damage: move to the next cluster (its four-byte mark) from $from. */
function webm_resync($h, int $from, int $end): bool {
  $mark = "\x1F\x43\xB6\x75"; $pos = $from; fseek($h, $pos);
  while ($pos < $end) { $buf = fread($h, 1 << 20); if ($buf === '' || $buf === false) return false; $i = strpos($buf, $mark);
    if ($i !== false) { fseek($h, $pos + $i); return true; } $pos += strlen($buf) - 3; fseek($h, $pos); }
  return false;
}
/** Join WebM files into one, in order. Returns [bytes, duration_ms, [[part_index, offset_ms, dur_ms], ...]], or null when nothing could be read. */
function webm_join(array $paths, string $out): ?array {
  $first = null; $sig = null; $use = [];
  $renum = [];
  foreach ($paths as $i => $p) { $hd = webm_scan($p); if (!$hd || $hd['tracks'] === '') continue; $s = webm_track_sig($hd['tracks']);
    if ($first === null) { $first = $hd; $sig = $s; }
    if ($s !== $sig) continue;
    $use[$i] = $p; $mine = webm_track_nums($hd['tracks']); $want = webm_track_nums($first['tracks']); $renum[$i] = [];
    foreach ($mine as $k => $n) if (isset($want[$k])) $renum[$i][$n] = $want[$k]; }
  if (!$first) return null;
  $o = fopen($out, 'w+b'); if (!$o) return null;
  fwrite($o, $first['ebml']); fwrite($o, webm_id(0x18538067)); $segSizeAt = ftell($o); fwrite($o, webm_size(0, 8)); $seg0 = ftell($o);
  // the seek head points at the info, tracks and cues; positions are filled in at the end
  $seek = fn(int $id, int $pos) => webm_el(0x4DBB, webm_el(0x53AB, webm_id($id)) . webm_id(0x53AC) . webm_size(8) . pack('J', $pos));
  $seekAt = ftell($o); fwrite($o, webm_el(0x114D9B74, $seek(0x1549A966, 0) . $seek(0x1654AE6B, 0) . $seek(0x1C53BB6B, 0)));
  $infoKeep = ''; foreach (webm_children($first['info']) as [$c, $v]) if ($c !== 0x4489) $infoKeep .= webm_el($c, $v);
  $infoAt = ftell($o); fwrite($o, webm_id(0x1549A966) . webm_size(strlen($infoKeep) + 11, 8) . $infoKeep . webm_id(0x4489) . webm_size(8) . pack('E', 0.0));
  $durAt = ftell($o) - 8;
  $tracksAt = ftell($o); fwrite($o, webm_el(0x1654AE6B, $first['tracks']));
  $scale = $first['scale']; $video = $first['video']; $offset = 0; $cues = ''; $map = [];
  foreach ($use as $i => $p) {
    $base = null; $endMs = 0; $ps = 1;
    webm_scan($p, function (int $tc, string $blocks, int $lastMs, bool $key) use ($o, &$base, &$endMs, &$offset, &$cues, $scale, $video, $seg0, &$ps) {
      $ps = $scale;
      if ($base === null) $base = $tc;
      $ntc = $offset + (int) round(($tc - $base) * $scale / 1e6);      // in milliseconds of the joined file
      $at = ftell($o) - $seg0; $body = webm_el(0xE7, webm_uint((int) round($ntc * 1e6 / $scale))) . $blocks;
      fwrite($o, webm_id(0x1F43B675) . webm_size(strlen($body), 8) . $body);
      if ($key) $cues .= webm_el(0xBB, webm_el(0xB3, webm_uint((int) round($ntc * 1e6 / $scale))) . webm_el(0xB7, webm_el(0xF7, webm_uint($video)) . webm_el(0xF1, webm_uint($at))));
      $endMs = max($endMs, $offset + ($lastMs - (int) round($base * $scale / 1e6)));
    }, $renum[$i] ?? []);
    if ($base === null) continue;
    $map[] = [$i, $offset, $endMs - $offset]; $offset = $endMs + 40;
  }
  if (!$map) { fclose($o); @unlink($out); return null; }
  $dur = max(0, $offset - 40);
  $cuesAt = ftell($o); fwrite($o, webm_el(0x1C53BB6B, $cues ?: webm_el(0xBB, webm_el(0xB3, webm_uint(0)) . webm_el(0xB7, webm_el(0xF7, webm_uint($video)) . webm_el(0xF1, webm_uint($tracksAt - $seg0))))));
  $end = ftell($o);
  fseek($o, $segSizeAt); fwrite($o, webm_size($end - $seg0, 8));
  fseek($o, $seekAt); fwrite($o, webm_el(0x114D9B74, $seek(0x1549A966, $infoAt - $seg0) . $seek(0x1654AE6B, $tracksAt - $seg0) . $seek(0x1C53BB6B, $cuesAt - $seg0)));
  fseek($o, $durAt); fwrite($o, pack('E', (float) round($dur * 1e6 / $scale)));
  fclose($o);
  return [$end, $dur, $map];
}

/** The timer: every meeting that has ended and has recording parts not yet joined gets its one video. One meeting a tick. */
function live_rec_consolidate_due(): void {
  try { $mid = (int) (val("SELECT r.meeting_id FROM live_recordings r JOIN live_meetings m ON m.id=r.meeting_id WHERE m.status='ended' AND r.kind='part' AND r.status='done' AND r.bytes>0
      AND NOT EXISTS (SELECT 1 FROM live_recordings x WHERE x.meeting_id=r.meeting_id AND x.status='recording') ORDER BY r.meeting_id LIMIT 1") ?? 0); }
  catch (PDOException $e) { return; }      // before migration 080
  if ($mid) live_rec_consolidate($mid);
}
/** Join a meeting's recording parts into one video. Returns the new recording's id, or 0. Safe to run again: only parts not yet joined are used,
 *  and a video already made is joined with them, so it stays one. */
function live_rec_consolidate(int $mid): int {
  @set_time_limit(0); ignore_user_abort(true);
  if (!claim_send('live_join_' . $mid . '_' . gmdate('YmdHi'))) return 0;
  $parts = rows("SELECT * FROM live_recordings WHERE meeting_id=? AND status IN ('done') AND kind IN ('part','full') AND bytes>0 ORDER BY started_at, id", [$mid]);
  $webm = array_values(array_filter($parts, fn($r) => !str_contains((string) $r['mime'], 'mp4') && is_file(live_rec_file((int) $r['id']))));
  foreach ($parts as $r) if ($r['kind'] === 'part' && !in_array($r, $webm, true)) q("UPDATE live_recordings SET kind='single' WHERE id=?", [(int) $r['id']]);      // MP4, or its file is gone: it stays as it is
  if (!$webm || (count($webm) === 1 && $webm[0]['kind'] === 'full')) return 0;
  $need = array_sum(array_map(fn($r) => (int) $r['bytes'], $webm));
  $free = function_exists('disk_free_space') ? @disk_free_space(live_store_dir()) : false; if ($free !== false && $free < $need * 1.2 + 50 * 1048576) { error_log('[wdos recordings] not enough disk to join meeting ' . $mid); return 0; }      // v109.139: some hosts switch disk_free_space() off
  $tmp = live_store_dir() . '/join-' . $mid . '-' . bin2hex(random_bytes(4)) . '.part';
  $res = webm_join(array_map(fn($r) => live_rec_file((int) $r['id']), $webm), $tmp);
  if (!$res) { @unlink($tmp); q("UPDATE live_recordings SET kind='single' WHERE meeting_id=? AND kind='part' AND status='done'", [$mid]); return 0; }      // not WebM we can read: keep the parts as they are
  [$bytes, $durMs, $map] = $res;
  $rid = ins("INSERT INTO live_recordings (meeting_id,started_by,mime,status,started_at,ended_at,part_no,kind,bytes,pieces,seconds,offset_ms,dur_ms) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
    [$mid, $webm[0]['started_by'], 'video/webm', 'done', $webm[0]['started_at'], end($webm)['ended_at'] ?: now(), 0, 'full', $bytes, 1, (int) round($durMs / 1000), 0, $durMs]);
  if (!@rename($tmp, live_rec_file($rid))) { @unlink($tmp); q('DELETE FROM live_recordings WHERE id=?', [$rid]); return 0; }
  // the parts now live inside the one video: where each sits in it is kept (the recap's clips are found by it); their own files go
  $prevFull = null;
  foreach ($map as [$i, $off, $dur]) { $r = $webm[$i];
    if ($r['kind'] === 'full') { $prevFull = $r; q('UPDATE live_recordings SET offset_ms=offset_ms+? WHERE meeting_id=? AND status=? ', [$off, $mid, 'merged']); }
    else q("UPDATE live_recordings SET status='merged', offset_ms=?, dur_ms=? WHERE id=?", [$off, $dur, (int) $r['id']]); }
  foreach ($map as [$i]) { @unlink(live_rec_file((int) $webm[$i]['id'])); if ($webm[$i]['kind'] === 'full') q('DELETE FROM live_recordings WHERE id=?', [(int) $webm[$i]['id']]); }
  log_activity(null, null, 'live_recording_joined', 'Meeting ' . $mid . ': ' . count($map) . ' part(s) made into one video of ' . round($durMs / 60000) . ' min');
  return $rid;
}
/** Where a moment of the meeting (milliseconds from its start) is in the one video, or null when it was not recorded. */
function live_rec_video_ms(array $m, int $atMs): ?int {
  $st = strtotime(($m['started_at'] ?: $m['starts_at']) . ' UTC') * 1000 + $atMs;
  foreach (rows("SELECT started_at, offset_ms, dur_ms FROM live_recordings WHERE meeting_id=? AND status='merged' ORDER BY offset_ms", [(int) $m['id']]) as $p) {
    $in = $st - strtotime($p['started_at'] . ' UTC') * 1000; if ($in >= -2000 && $in <= (int) $p['dur_ms'] + 2000) return max(0, (int) $p['offset_ms'] + max(0, min((int) $p['dur_ms'], $in)));
  }
  $full = row("SELECT started_at, dur_ms FROM live_recordings WHERE meeting_id=? AND kind='full' ORDER BY id DESC LIMIT 1", [(int) $m['id']]);
  if ($full && !val("SELECT 1 FROM live_recordings WHERE meeting_id=? AND status='merged' LIMIT 1", [(int) $m['id']])) { $in = $st - strtotime($full['started_at'] . ' UTC') * 1000; if ($in >= 0 && $in <= (int) $full['dur_ms']) return $in; }
  return null;
}
