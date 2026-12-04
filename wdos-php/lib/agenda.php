<?php
declare(strict_types=1);
/* v109.85 routes: the meeting agenda in each leader's own language. Functions: agenda_fns.php. */

route('GET', '/meetings/(\d+)/agenda', function ($id) {
  $u = require_user(); $m = meeting_get((int) $id);
  if (!is_hq($u) && !meeting_is_invited($u, $m)) fail(403, 'This meeting is for another unit.', 'forbidden');
  return ['agenda' => ag_view($m, flier_view_lang($u))];
});
/** The host or HQ asks for the agenda to be translated now (after changing it). */
route('POST', '/meetings/(\d+)/agenda/translate', function ($id) {
  $u = require_user(); $m = meeting_get((int) $id); meeting_host($u, $m);
  throttle('agtr:' . (int) $id, 10, 3600); throttle_hit('agtr:' . (int) $id);
  $r = ag_translate((int) $id, 3, true); ag_soon((int) $id);
  return ['ok' => true] + $r + ['agenda' => ag_view(meeting_get((int) $id), flier_view_lang($u))];
});

/** v109.87: the host or HQ edits the agenda in WDOS (simple Markdown); every language is translated again from it.
 *  An empty agenda goes back to the agenda as read from the typed words and the files. */
route('GET', '/meetings/(\d+)/agenda/edit', function ($id) {
  $u = require_user(); $m = meeting_get((int) $id); meeting_host($u, $m);
  return ['md' => trim((string) ($m['agenda_md'] ?? '')) !== '' ? (string) $m['agenda_md'] : ag_source_original($m), 'edited' => trim((string) ($m['agenda_md'] ?? '')) !== '', 'original' => ag_source_original($m)];
});
route('POST', '/meetings/(\d+)/agenda/edit', function ($id) {
  $u = require_user(); $m = meeting_get((int) $id); meeting_host($u, $m);
  if ($m['status'] !== 'scheduled') fail(409, 'Only the agenda of a meeting still to be held can be changed.', 'transition');
  $md = trim(str_replace("\r\n", "\n", (string) (body()['md'] ?? ''))); if (mb_strlen($md) > AG_MAX) fail(422, 'The agenda is too long. Keep it under 12,000 characters.', 'length');
  if ($md === trim(ag_source_original($m))) $md = '';      // unchanged from the files: keep following the files
  q('UPDATE meetings SET agenda_md=? WHERE id=?', [$md === '' ? null : $md, (int) $id]);
  log_activity((int) $u['id'], null, 'meeting_agenda_edited', $m['title'], 'meeting', (int) $id);
  ag_soon((int) $id);
  return ['ok' => true, 'edited' => $md !== '', 'agenda' => ag_view(meeting_get((int) $id), flier_view_lang($u))];
});
