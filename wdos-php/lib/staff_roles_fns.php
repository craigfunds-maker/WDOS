<?php
declare(strict_types=1);
/* v109.136 (Azeez, 28 Dec 2026): the approved WODDI HQ staff, each with a role that decides what WDOS opens for her or him.
 *  "these are list of woddi staffs that are supposed to be on wdos ... so the wdos are supposed to appear to them based on their role"
 * The list is Azeez's, without Deborah. A super administrator links each role to its login on Staff and logins; WDOS then sets the
 * login's designation and areas (the server refuses the rest) and shows the role's work, reporting line and team on the HQ dashboard.
 * Whom each role reports to is a starting point HQ can change on the same page; the change is kept on each login of that role. */

const STAFF_ROLES = [
  'founder' => ['name' => 'Her Excellency Dr. Nneoma Nkechi Rochas Okorocha, PhD', 'designation' => 'Founder and Chief Executive Officer', 'reports_to' => null, 'features' => null, 'network' => '',
    'match' => ['nneoma', 'nkechi', 'rochas', 'okorocha'],
    'duties' => ['Set WODDI\'s direction and approve its priorities', 'See where WGMN and WNNN stand in every country', 'Decide the matters HQ brings to you, and follow up your directives', 'Speak to the networks through announcements and the country groups'],
    'measures' => ['Countries WODDI is in, by network', 'Leadership seats filled', 'Monthly reports received', 'Matters waiting for your decision'],
    'pages' => [['#/', 'Dashboard and AI executive summary'], ['#/command', 'Command centre'], ['#/targets', 'Strategic targets'], ['#/hq/rooms', 'Country groups'], ['#/announcements', 'Announcements'], ['#/letters', 'Official letters']]],
  'admin_head' => ['name' => 'Laurel Amaranjo', 'designation' => 'Head of Administration & Corporate Services', 'reports_to' => 'founder', 'network' => '',
    'features' => ['members', 'structure', 'chapters', 'tasks', 'communications', 'library', 'documents', 'strategy', 'programmes', 'privacy', 'cases', 'monitoring', 'outreach', 'friends', 'support', 'referrals', 'resignations'],
    'match' => ['laurel', 'amaranjo', 'ranjo'],
    'duties' => ['Run HQ administration: official letters, records, the calendar and HQ meetings', 'Keep WODDI\'s documents, library and archive in order', 'Handle confidential cases and data protection', 'Approve resource requests and follow up corrective actions'],
    'measures' => ['Official letters waiting for approval', 'Video meeting requests waiting', 'Open confidential cases', 'Resource requests waiting for a decision'],
    'pages' => [['#/letters', 'Official letters'], ['#/calendar', 'Annual calendar'], ['#/meetings', 'Meetings'], ['#/meetings/requests', 'Video meetings'], ['#/hq/documents', 'Documents archive'], ['#/library', 'Document library'], ['#/cases', 'Confidential cases'], ['#/hq/privacy', 'Data protection']]],
  'field_head' => ['name' => 'Ayodele Alegbeleye (Ayo)', 'designation' => 'Head of Field & Country Operations', 'reports_to' => 'founder', 'network' => '',
    'features' => ['members', 'structure', 'chapters', 'referrals', 'reports', 'tasks', 'communications', 'strategy', 'campaigns', 'monitoring', 'outreach', 'friends', 'support', 'referrals', 'resignations'],
    'match' => ['ayodele', 'alegbeleye', 'ayo'],
    'duties' => ['Build the leadership structure of WGMN and WNNN in every country', 'Fill vacant seats with the Country leaders and WODDI Envoys', 'Review the monthly reports of the Country leaders', 'Give HQ tasks to leaders and follow up those who fall behind'],
    'measures' => ['Seats filled at each level', 'Leaders who never signed in', 'Monthly reports overdue', 'HQ tasks overdue'],
    'pages' => [['#/hq/seat-tracker', 'Seat tracker'], ['#/leadmap', 'Leadership map'], ['#/hq/oversight', 'Leader compliance'], ['#/hq/task-assignments', 'HQ task assignments'], ['#/reporting', 'Leader reports'], ['#/envoys', 'WODDI Envoys'], ['#/chapter-framework', 'Chapter framework']]],
  'it_lead' => ['name' => 'Azeez Olayinka', 'designation' => 'IT & Digital Systems Lead', 'reports_to' => 'founder', 'features' => null, 'network' => '',
    'match' => ['azeez', 'olayinka'],
    'duties' => ['Keep WDOS working, safe and backed up', 'Give each staff login the right areas, and switch off a login the day someone leaves', 'Prepare sign-in for leaders, and help those who are locked out', 'Test every change before it reaches leaders'],
    'measures' => ['Staff logins and their areas', 'Leaders who never signed in', 'Emails and notifications that failed', 'System health'],
    'pages' => [['#/staff', 'Staff and logins'], ['#/hq/logins', 'Leader logins'], ['#/hq/drive', 'Sign-in drive'], ['#/rules', 'System rules'], ['#/integrations', 'Integrations'], ['#/hq/demo', 'WDOS demo']]],
  'comms_lead' => ['name' => 'Prince Samuel', 'designation' => 'Communications, Media & Production Lead', 'reports_to' => 'founder', 'network' => '',
    'features' => ['communications', 'campaigns', 'library', 'documents', 'tasks', 'outreach', 'friends', 'support', 'referrals', 'resignations'],
    'match' => ['prince', 'samuel'],
    'duties' => ['Prepare and send WODDI\'s announcements, newsletters and seasonal greetings', 'Produce the videos, fliers and media that go to the networks', 'Run the video campaigns and see what each channel brings', 'Check who has read each message, and follow up'],
    'measures' => ['People reached by each announcement', 'How many opened it', 'Forms received from campaigns', 'Videos and fliers sent'],
    'pages' => [['#/hq/outreach', 'Partner outreach'], ['#/announcements', 'Announcements'], ['#/hq/engagement', 'Engagement reports'], ['#/hq/campaigns', 'Video campaigns'], ['#/inspiration', 'Inspiration messages'], ['#/tv', 'WODDI TV'], ['#/hq/leader-docs', 'Documents sent to leaders']]],
  'wnnn_lead' => ['name' => 'Mfon Nta', 'designation' => 'Network Administrative Secretary, WNNN Team Lead & Institute Academic Board Administrator', 'reports_to' => 'field_head', 'network' => 'WNNN',
    'features' => ['members', 'structure', 'chapters', 'referrals', 'reports', 'tasks', 'communications', 'library', 'programmes', 'monitoring', 'friends', 'support', 'referrals', 'resignations'],
    'match' => ['mfon', 'nta'],
    'duties' => ['Lead the WNNN team at HQ and keep in touch with WNNN leaders in every country', 'Keep the records and correspondence of both networks', 'Follow up quiet groups, leaders who never signed in and late reports', 'Administer the WODDI Institute Academic Board and its cohorts'],
    'measures' => ['WNNN leaders signed in this week', 'Quiet WNNN groups', 'WNNN reports overdue', 'Institute cohort progress'],
    'pages' => [['#/hq/rooms', 'Country groups'], ['#/hq/access', 'Dashboard access'], ['#/reporting/compliance', 'Reporting compliance'], ['#/announcements', 'Announcements'], ['#/cohorts', 'Institute cohorts']]],
  'wgmn_lead' => ['name' => 'Hajia Fatima Tijjani Ahmed', 'designation' => 'WGMN Team Lead', 'reports_to' => 'field_head', 'network' => 'WGMN',
    'features' => ['members', 'structure', 'chapters', 'referrals', 'reports', 'tasks', 'communications', 'library', 'monitoring', 'friends', 'support', 'referrals', 'resignations'],
    'match' => ['fatima', 'tijjani', 'tijjini'],
    'duties' => ['Lead the WGMN team at HQ and keep in touch with WGMN leaders in every country', 'Follow up WGMN leaders who never signed in, quiet groups and late reports', 'Answer WGMN members and leaders who write to HQ', 'Bring WGMN matters that need a decision to the Head of Field & Country Operations'],
    'measures' => ['WGMN leaders signed in this week', 'Quiet WGMN groups', 'WGMN reports overdue', 'Messages waiting for a reply'],
    'pages' => [['#/hq/rooms', 'Country groups'], ['#/hq/access', 'Dashboard access'], ['#/messages', 'Help desk messages'], ['#/reporting/compliance', 'Reporting compliance'], ['#/announcements', 'Announcements']]],
  'me_officer' => ['name' => 'Odum Catherine U.', 'designation' => 'Programme, Monitoring & Evaluation Officer', 'reports_to' => 'founder', 'network' => '',
    'features' => ['members', 'structure', 'chapters', 'referrals', 'reports', 'tasks', 'strategy', 'programmes', 'documents', 'campaigns', 'monitoring', 'friends', 'support', 'referrals', 'resignations'],
    'match' => ['catherine', 'odum'],
    'duties' => ['Monitor both networks on the M&E dashboard: leaders, chapters, reports, tasks, meetings and learning', 'Verify reports and their evidence, and record what you checked', 'Follow every programme from plan to evaluation', 'Check the evidence behind reports and impact figures', 'Track targets, readiness and quality, and open corrective actions', 'Report results to the Founder with their dates and sources'],
    'measures' => ['Programmes without an evaluation', 'Impact figures waiting for verification', 'Targets at risk', 'Corrective actions overdue'],
    'pages' => [['#/hq/mne', 'M&E dashboard'], ['#/hq/learning', 'Leader learning'], ['#/programmes', 'Programmes'], ['#/impact', 'Impact'], ['#/quality', 'Quality and compliance'], ['#/readiness', 'Leadership readiness'], ['#/targets', 'Strategic targets'], ['#/reporting', 'Leader reports']]],
  'admin_ops' => ['name' => 'Ekene Vivian Ezekeke', 'designation' => 'Administrative Operations Officer (HQ)', 'reports_to' => 'admin_head', 'network' => '',
    'features' => ['members', 'tasks', 'communications', 'library', 'documents', 'friends', 'support', 'referrals', 'resignations'],
    'match' => ['ekene', 'vivian', 'ezekeke'],
    'duties' => ['Answer the help desk: messages from members and leaders', 'Prepare HQ meetings: invitations, attendance and minutes', 'Keep the document library up to date', 'Do the HQ tasks given to you, and record what was done'],
    'measures' => ['Help desk messages waiting', 'Meetings this week', 'Your open tasks', 'Documents added'],
    'pages' => [['#/messages', 'Help desk messages'], ['#/meetings', 'Meetings'], ['#/calendar', 'Annual calendar'], ['#/library', 'Document library'], ['#/tasks', 'Tasks']]],
  'social_it' => ['name' => 'Chibuzor Uzoaru', 'designation' => 'Assistant Social Media Officer & IT Support', 'reports_to' => 'it_lead', 'also_reports_to' => 'comms_lead', 'network' => '',
    'features' => ['members', 'communications', 'campaigns', 'library', 'tasks', 'outreach', 'friends', 'support', 'referrals', 'resignations'],
    'match' => ['chibuzor', 'uzoaru'],
    'duties' => ['Help leaders who cannot sign in, and send sign-in details safely', 'Answer questions about using WDOS', 'Share WODDI\'s campaigns and posts on social media', 'Tell the IT & Digital Systems Lead at once about anything that looks wrong'],
    'measures' => ['Leaders who never signed in', 'Sign-in help given', 'Campaign visits from social media', 'Your open tasks'],
    'pages' => [['#/hq/drive', 'Sign-in drive'], ['#/hq/access', 'Dashboard access'], ['#/hq/campaigns', 'Video campaigns'], ['#/messages', 'Help desk messages'], ['#/tasks', 'Tasks']]],
];

function sr_tokens(string $s): array { return array_values(array_filter(preg_split('/[^a-z]+/', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s)) ?: [], fn($x) => strlen($x) >= 3)); }
/** The role this login holds, or null. */
function staff_role_of(array $u): ?string { $r = (string) ($u['staff_role'] ?? ''); return isset(STAFF_ROLES[$r]) ? $r : null; }
/** Whom a role reports to: the change HQ made on a login of that role, otherwise the role's own line. */
function sr_reports_to(string $role): ?string {
  $x = val('SELECT reports_to_role FROM users WHERE staff_role=? AND reports_to_role IS NOT NULL ORDER BY id LIMIT 1', [$role]);
  if ($x === 'none') return null;
  return $x && isset(STAFF_ROLES[$x]) ? (string) $x : (STAFF_ROLES[$role]['reports_to'] ?? null);
}
function sr_holders(string $role): array {
  return array_map(fn($r) => ['id' => (int) $r['id'], 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'has_photo' => (int) $r['has_photo'], 'first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'status' => $r['status']],
    rows("SELECT id, first_name, last_name, has_photo, status FROM users WHERE staff_role=? AND role IN ('hq_admin','super_admin') ORDER BY status='active' DESC, last_seen_at DESC", [$role]));
}
/** "Name, Designation, WODDI HQ": how an HQ person signs what she sends to members and leaders. */
function staff_signature(array $u): string {
  $name = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
  $d = trim((string) ($u['designation'] ?? ''));
  if ($d === '' && ($r = staff_role_of($u))) $d = STAFF_ROLES[$r]['designation'];
  return $name . ($d !== '' ? ', ' . $d : '') . ', WODDI HQ';
}
/** Logins the page suggests for a role: active HQ logins not yet given a role whose name shares a word with the role's list. */
function sr_suggest(string $role, array $logins): array {
  $want = STAFF_ROLES[$role]['match']; $out = [];
  foreach ($logins as $l) { if ($l['staff_role']) continue; $hit = count(array_intersect($want, sr_tokens($l['first_name'] . ' ' . $l['last_name']))); if ($hit) $out[] = ['id' => (int) $l['id'], 'hits' => $hit]; }
  usort($out, fn($a, $b) => $b['hits'] <=> $a['hits']); return array_column($out, 'id');
}
function sr_role_shape(string $k, bool $withPeople = true): array {
  $r = STAFF_ROLES[$k]; $to = sr_reports_to($k);
  return ['key' => $k, 'name' => $r['name'], 'designation' => $r['designation'], 'network' => $r['network'], 'duties' => $r['duties'], 'measures' => $r['measures'],
    'areas' => $r['features'] === null ? 'every' : array_values(array_map(fn($f) => HQ_FEATURES[$f] ?? $f, $r['features'])), 'features' => $r['features'],
    'reports_to' => $to ? ['key' => $to, 'designation' => STAFF_ROLES[$to]['designation'], 'people' => $withPeople ? sr_holders($to) : []] : null,
    'also_reports_to' => isset($r['also_reports_to']) ? ['key' => $r['also_reports_to'], 'designation' => STAFF_ROLES[$r['also_reports_to']]['designation'], 'people' => $withPeople ? sr_holders($r['also_reports_to']) : []] : null,
    'holders' => $withPeople ? sr_holders($k) : []];
}

