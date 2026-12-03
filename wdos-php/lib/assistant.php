<?php
declare(strict_types=1);
/* v109.71: the assistant's routes. Loaded after the voice calls, whose rules it uses. */
/* =================================================== the voice and text assistant (HQ and every leader) =================================================== */
route('POST', '/assistant/ask', function () {
  $u = require_user(); if (!is_hq($u) && !work_seat($u) && !vc_is_envoy($u)) fail(403, 'The assistant is for WODDI HQ and volunteer leaders.', 'forbidden');
  throttle('assist:' . (int) $u['id'], 120, 3600); throttle_hit('assist:' . (int) $u['id']);
  $text = mb_substr(trim((string) (body()['text'] ?? '')), 0, 400);
  $lang = (string) (body()['lang'] ?? ($u['lang'] ?? 'en')) ?: 'en';
  return as_ask($u, $text, $lang);
});
route('GET', '/assistant/examples', fn() => ['examples' => AS_EXAMPLES]);
