<?php
declare(strict_types=1);
/* v109.122: shared functions of WDOS Live breakout rooms, polls, recording and deleting a meeting (the routes are in live_extra.php).
 * Loaded with the other function files, before any route runs. */

/* ---- breakout rooms ---------------------------------------------------------------------------------------------------- */
function live_bo(array $m): array { $s = live_settings($m); $b = is_array($s['bo'] ?? null) ? $s['bo'] : []; return $b + ['rooms' => [], 'open' => 0, 'choose' => 0, 'closing_at' => null, 'plan' => []]; }
function live_bo_name(array $m, int $room): string { foreach (live_bo($m)['rooms'] as $r) if ((int) $r['id'] === $room) return (string) $r['name']; return 'Room ' . $room; }
/** Rooms whose closing minute is up are closed: everyone comes back to the main room. */
function live_bo_tick(array $m): void {
  $b = live_bo($m); if (!$b['open'] || !$b['closing_at'] || strtotime((string) $b['closing_at']) > time()) return;
  $s = live_settings($m); $s['bo'] = ['open' => 0, 'closing_at' => null] + $b;
  if (q('UPDATE live_meetings SET settings=? WHERE id=? AND settings=?', [json_encode($s), (int) $m['id'], (string) $m['settings']])->rowCount() === 0) return;      // someone else closed them
  q('UPDATE live_participants SET room=0 WHERE meeting_id=?', [(int) $m['id']]);
  live_event((int) $m['id'], 'cmd', null, null, ['t' => 'bo_closed']);
}
function live_bo_set(array $m, array $changes): array { $b = array_merge(live_bo($m), $changes); return live_set($m, ['bo' => $b]); }

/* ---- polls --------------------------------------------------------------------------------------------------------------- */
function live_poll_shape(array $pl, bool $host, ?int $myPid): array {
  $opts = json_decode((string) $pl['options'], true) ?: []; $n = count($opts);
  $votes = rows('SELECT v.participant_id, v.choice, p.name FROM live_poll_votes v LEFT JOIN live_participants p ON p.id=v.participant_id WHERE v.poll_id=?', [(int) $pl['id']]);
  $count = array_fill(0, $n, 0); $who = array_fill(0, $n, []); $mine = null;
  foreach ($votes as $v) { $ch = array_map('intval', explode(',', (string) $v['choice'])); foreach ($ch as $i) if ($i >= 0 && $i < $n) { $count[$i]++; if (!(int) $pl['anonymous']) $who[$i][] = $v['name']; } if ($myPid && (int) $v['participant_id'] === $myPid) $mine = $ch; }
  $see = $host || (int) $pl['shared'] === 1;
  return ['id' => (int) $pl['id'], 'question' => $pl['question'], 'options' => $opts, 'multi' => (int) $pl['multi'] === 1, 'anonymous' => (int) $pl['anonymous'] === 1, 'status' => $pl['status'], 'shared' => (int) $pl['shared'] === 1,
    'voted' => count($votes), 'mine' => $mine] + ($see ? ['results' => $count] + ((int) $pl['anonymous'] ? [] : ($host ? ['who' => $who] : [])) : []);
}
/** The polls for the minutes: question, answers and how many chose each. */
function live_polls_md(int $mid): string {
  $pls = rows("SELECT * FROM live_polls WHERE meeting_id=? AND status<>'draft' ORDER BY id", [$mid]); if (!$pls) return '';
  $md = "\n## Polls\n";
  foreach ($pls as $pl) {
    $s = live_poll_shape($pl, true, null); $md .= "\n### " . str_replace("\n", ' ', $s['question']) . "\n\n";
    foreach ($s['options'] as $i => $o) { $c = $s['results'][$i] ?? 0; $md .= '- ' . str_replace("\n", ' ', $o) . ': **' . $c . '** (' . ($s['voted'] ? round($c * 100 / $s['voted']) : 0) . "%)\n"; }
    $md .= '- *' . $s['voted'] . ' ' . ($s['voted'] === 1 ? 'person' : 'people') . " answered.*\n";
  }
  return $md;
}

/* ---- recording ----------------------------------------------------------------------------------------------------------- */
function live_store_dir(): string {
  $d = rtrim((string) cfg('PRIVATE_DIR', __DIR__ . '/../storage'), '/') . '/live';
  if (!is_dir($d)) { @mkdir($d, 0750, true); @file_put_contents(dirname($d) . '/.htaccess', "Require all denied\nDeny from all\n"); }
  return $d;
}
function live_rec_file(int $rid): string { return live_store_dir() . '/rec-' . $rid . '.bin'; }
/* v109.138 (Azeez, 30 Dec 2026): "I want one single consolidated video, no matter how long the meeting takes". The 18.5 MB parts of v109.136
   are gone: the host's browser records the whole meeting as one recording, and after the meeting the timer joins any parts (a stop and start,
   a reconnection) into one video (lib/live_rec_fns.php). The short recap video is the small one to share. A recording stops only if the
   server's disk is nearly full. */
const LIVE_REC_MAX_MB = 6000;
const LIVE_REC_PART_MB = 6000;
function live_rec_state(array $m): ?array { $s = live_settings($m); $r = $s['rec'] ?? null; return is_array($r) && !empty($r['id']) ? ['id' => (int) $r['id'], 'by' => (string) ($r['by'] ?? ''), 'at' => (string) ($r['at'] ?? '')] : null; }
/** One piece of the recording (a few seconds), sent as it is made. Pieces are numbered so none is written twice. */
/** Watch or download a recording: HQ, the host, and the people invited or who attended. Ranges, so the player can seek. */
function live_can_watch(array $u, array $m): bool {
  return live_can_manage($u, $m) || live_is_invited($u, $m) || (bool) val('SELECT 1 FROM live_participants WHERE meeting_id=? AND user_id=? AND first_joined_at IS NOT NULL', [(int) $m['id'], (int) $u['id']]);
}
function live_recordings(int $mid): array {
  // v109.138: the one joined video and the recap; the parts only until they are joined (a few minutes after the meeting)
  return array_map(fn($r) => ['id' => (int) $r['id'], 'kind' => (string) ($r['kind'] ?? 'part'), 'part' => (int) ($r['part_no'] ?? 0) ?: null, 'status' => $r['status'], 'mime' => $r['mime'], 'mb' => round((int) $r['bytes'] / 1048576, 1), 'seconds' => (int) $r['seconds'], 'started_at' => $r['started_at'] . 'Z', 'url' => '/api/live/recording/' . (int) $r['id']],
    rows("SELECT * FROM live_recordings WHERE meeting_id=? AND bytes>0 AND status<>'merged' ORDER BY FIELD(kind,'full','recap','single','part'), id", [$mid]));
}
/* ---- deleting a meeting (a test, or one made by mistake): everything that belongs to it --------------------------------- */
function live_delete_meeting(int $mid): void {
  $m = row('SELECT * FROM live_meetings WHERE id=?', [$mid]); if (!$m) return;
  foreach (rows('SELECT id FROM live_recordings WHERE meeting_id=?', [$mid]) as $r) @unlink(live_rec_file((int) $r['id']));
  q('DELETE v FROM live_poll_votes v JOIN live_polls p ON p.id=v.poll_id WHERE p.meeting_id=?', [$mid]);
  foreach (['live_polls', 'live_recordings', 'live_attendance', 'live_events', 'live_transcript', 'live_minutes_texts', 'live_guest_invites', 'live_participants'] as $t) q("DELETE FROM $t WHERE meeting_id=?", [$mid]);
  if ($m['flier_key'] !== '') { q('DELETE FROM message_photos WHERE image_key=?', [$m['flier_key']]); @unlink(media_file((string) $m['flier_key'], (string) $m['flier_mime'])); }
  q('DELETE FROM notifications WHERE url=?', ['#/live/' . $mid]);
  q("DELETE FROM app_settings WHERE k LIKE ?", ['live\\_%\\_' . $mid]);
  q('DELETE FROM live_meetings WHERE id=?', [$mid]);
}