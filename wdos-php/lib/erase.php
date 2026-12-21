<?php
/* v109.125: deleting her own account and personal data (routes). The rules are in erase_fns.php. */
require_once __DIR__ . '/erase_fns.php';

/** What she sees before she decides. */
route('GET', '/me/erase', function () {
  $u = require_user(); $s = erase_session();
  return ['blocked' => erase_blocker($u), 'grace_days' => ERASE_GRACE_DAYS, 'uses_password' => !empty($u['password_hash']),
    'fresh_google' => $s && in_array($s['method'], ['google', 'fingerprint'], true) && strtotime($s['created_at'] . ' UTC') >= time() - 900,
    'is_leader' => (bool) current_seat((int) $u['id'])];
});
/** She asks for it. She is signed out at once; the erasure runs on the date unless she signs in again. */
route('POST', '/me/erase', function () {
  $u = require_user(); $at = erase_request($u);
  session_end();
  return ['ok' => true, 'erase_at' => $at];
});
/** A super administrator erases a member's personal data at once, for a privacy request received outside WDOS. */
route('POST', '/hq/members/(\d+)/erase', function ($id) {
  $me = require_hq(); $id = (int) $id;
  if ($me['role'] !== 'super_admin') fail(403, 'Only a super administrator can erase personal data.', 'forbidden');
  $u = row('SELECT * FROM users WHERE id=?', [$id]); if (!$u || !empty($u['erased_at'])) fail(404, 'That person was not found.', 'not_found');
  if ($id === (int) $me['id']) fail(422, 'You cannot erase your own login here.', 'self');
  if (($b = erase_blocker($u)) !== '') fail(422, $b, 'not_allowed');
  if (mb_strlen(str_in('reason', 500)) < 5) fail(422, 'Give the reason, for example the date and way she asked.', 'reason');
  require_reauth($me);
  $r = person_erase($id, (int) $me['id'], 'Privacy request: ' . str_in('reason', 500));
  return ['ok' => true, 'rows' => $r['rows'] ?? 0];
});
