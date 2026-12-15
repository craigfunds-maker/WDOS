<?php
declare(strict_types=1);
/* v109.109: the Institute cohort referral drive (Azeez, 14 Dec 2026).
 * HQ switches reminders on for a cohort. From then until the cohort starts, every serving volunteer leader in that network gets a
 * reminder twice a week (Monday and Thursday, HQ time): in the app, on her phone and by email, and a card on her dashboard with her
 * own referral link. A woman who opens the link leaves her name and a contact, and WDOS records her against the leader who invited her.
 * HQ can switch it off at any time; it switches itself off on the day the cohort starts. */
const CD_WEEKDAYS = [1, 4];          // ISO day of week: Monday and Thursday
const CD_HOUR = 8;                   // not before 8 in the morning, HQ time
const CD_INSTITUTE = 'https://woddiinstitute.com';

function cd_days_left(?string $startsOn): ?int {
  if (!$startsOn) return null;
  $t = hq_today()->setTime(0, 0); $s = new DateTimeImmutable($startsOn, new DateTimeZone('Africa/Lagos'));
  return (int) $t->diff($s)->format('%r%a');
}
/** Serving volunteer leaders this cohort speaks to: every network when the cohort has none, otherwise that network only. */
function cd_audience(array $c): array {
  $w = 'EXISTS (SELECT 1 FROM seats s WHERE s.user_id=u.id AND s.ends_at IS NULL' . ($c['network'] !== '' ? ' AND s.network=?' : '') . ')';
  return [$w, $c['network'] !== '' ? [$c['network']] : []];
}
/** One reminder to every leader in the audience. The kind is "reminder", so leaders are emailed as well (the email twin). */
function cd_send(array $c): int {
  $left = cd_days_left($c['starts_on']); if ($left === null || $left <= 0) return 0;
  [$w, $p] = cd_audience($c);
  $date = (new DateTimeImmutable((string) $c['starts_on']))->format('d/m/Y');
  return notify_many($w, $p, 'reminder', $c['name'] . ' starts on ' . $date,
    'Share your referral link so more women can join. ' . $left . ' days to go. Open your dashboard to copy your link.', '#/');
}
/** The timer: at most once a day, on the two reminder days, after 8 in the morning HQ time. */
function cd_automations(array &$done): void {
  $t = hq_today();
  foreach (rows("SELECT id FROM cohorts WHERE remind_on=1 AND (starts_on IS NULL OR starts_on<=? OR status<>'recruiting')", [$t->format('Y-m-d')]) as $c) q('UPDATE cohorts SET remind_on=0 WHERE id=?', [(int) $c['id']]);
  if (!in_array((int) $t->format('N'), CD_WEEKDAYS, true) || (int) $t->format('G') < CD_HOUR) return;
  $r = cron_once('cohort_reminders', function () use ($t) {
    $n = 0; $sent = 0; $today = $t->format('Y-m-d');
    foreach (rows("SELECT * FROM cohorts WHERE remind_on=1 AND status='recruiting' AND starts_on>? AND (remind_last IS NULL OR remind_last<?)", [$today, $today]) as $c) {
      $sent += cd_send($c); q('UPDATE cohorts SET remind_last=? WHERE id=?', [$today, (int) $c['id']]); $n++;
    }
    return "$n cohorts, $sent leaders reminded";
  });
  if ($r !== null) $done['cohort_reminders'] = $r;
}
/** Her own link for this cohort: her standing referral code, so there is one code per leader to remember. */
function cd_link(array $u, array $seat, int $cohortId): string {
  $l = ref_member_link($u, $seat);
  return app_url() . '/#/join-cohort/' . $cohortId . '/' . $l['code'];
}
