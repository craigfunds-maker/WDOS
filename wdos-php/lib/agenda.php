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
