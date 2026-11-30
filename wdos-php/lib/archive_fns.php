<?php
declare(strict_types=1);
/* v109.60: the Central Digital Archive and Institutional Knowledge Management System (WODDI Expanded Archive Framework,
 * WDOS Archive Developer Handover; Azeez, 30 Nov 2026). This first release is for WODDI HQ staff only.
 *
 * Access is per person and defaults to none: a super administrator (or an archive administrator) gives each HQ staff member a
 * department, and where approved: head of department (reviews and approves the department's records), management (oversight
 * across departments), archive administrator (taxonomy, access and the register of records, but no content beyond her own
 * access), and specialist areas (finance, HR, legal, safeguarding, Founder's Office) that are needed to open those records.
 * Every listing, search, preview, download and file request goes through arch_can_view(). Files live in WDOS's own document
 * store; a file that belongs to the archive is never opened through another route without the same check. */

const ARCH_PILLARS = [1 => 'Governance & strategy', 2 => 'People & global networks', 3 => 'Programmes & impact', 4 => 'Operations & resources',
  5 => 'Media & digital ecosystem', 6 => 'Partnerships & compliance', 7 => 'Knowledge & institutional heritage'];
const ARCH_DEPARTMENTS = ['administration' => 'Administration', 'network_ops' => 'Network Operations', 'secretariat' => 'Network Secretariat', 'programmes' => 'Programmes',
  'it' => 'IT', 'media' => 'Communications & Media', 'finance' => 'Finance', 'qa' => 'Quality Assurance & Accreditation', 'hr' => 'HR', 'founder' => "Founder's Office", 'institute' => 'Institute administration'];
const ARCH_SPECIALIST = ['finance' => 'Finance records', 'hr' => 'Personnel (HR) records', 'legal' => 'Legal and compliance records', 'safeguarding' => 'Safeguarding and beneficiary records', 'founder' => "Founder's Office records"];
const ARCH_CLASS = ['internal' => 'All archive users at HQ', 'department' => 'The owning department (and management)', 'restricted' => 'Only the people named on the record', 'public' => 'Approved for the public heritage library'];
const ARCH_TYPES = ['RPT' => 'Report', 'APT' => 'Appointment', 'CERT' => 'Certificate', 'VCH' => 'Payment voucher', 'EP' => 'Media episode', 'LTR' => 'Letter',
  'PO' => 'Purchase order', 'MIN' => 'Minutes', 'DEC' => 'Decision or resolution', 'POL' => 'Policy', 'SOP' => 'Standard operating procedure', 'CTR' => 'Agreement or contract',
  'BUD' => 'Budget', 'INV' => 'Invoice', 'RCP' => 'Receipt', 'PLN' => 'Plan', 'PRS' => 'Presentation', 'PHO' => 'Photograph', 'VID' => 'Video', 'AUD' => 'Audio',
  'GFX' => 'Graphic or design', 'PUB' => 'Publication', 'REG' => 'Register', 'DOC' => 'Other document'];
const ARCH_PROGRAMMES = ['WIWS' => 'WIWS', 'WHI' => 'WHI', 'WESAP' => 'WESAP', 'SNARP' => 'SNARP', 'YES' => 'YES', 'THIRST' => 'WODDI Thirst', 'TTT' => 'Talk That Talk',
  'HARMONY' => 'Harmony Hub', 'NNEOMA' => 'Nneoma Inspires', 'INSTITUTE' => 'WODDI Institute', 'SPECIAL' => 'Special initiatives'];
const ARCH_RETENTION = ['permanent' => 'Keep permanently', '10y' => '10 years', '7y' => '7 years', '5y' => '5 years', '2y' => '2 years', 'review' => 'Review before disposal'];
const ARCH_STATUS = ['draft' => 'Draft', 'in_review' => 'In review', 'returned' => 'Returned for correction', 'approved' => 'Approved', 'superseded' => 'Superseded', 'retired' => 'Retired'];
/** Evidence templates: what a programme edition, an appointment or a department must have on record (framework sections F and 7). */
const ARCH_TEMPLATES = [
  'programme' => ['name' => 'Programme edition (20-part structure)', 'items' => [['01 Concept & rationale', '12'], ['02 Research & needs assessment', '12'], ['03 Approvals & implementation', '12'], ['04 Budget & financial approvals', '18'],
    ['05 Partnerships & sponsorships', '25'], ['06 Invitations & correspondence', '05'], ['07 Registration & participants', '12'], ['08 Speakers & facilitators', '12'], ['09 Logistics & procurement', '19'], ['10 Graphics & promotion', '22'],
    ['11 Training & presentations', '12'], ['12 Attendance & activities', '12'], ['13 Photos, videos & recordings', '21'], ['14 Monitoring & evaluation', '15'], ['15 Feedback & testimonials', '15'], ['16 Financial reconciliation', '18'],
    ['17 Final programme report', '12'], ['18 Lessons & recommendations', '15'], ['19 Follow-up & sustainability', '12'], ['20 Closeout & approval', '12']]],
  'wiws' => ['name' => 'WIWS summit edition', 'items' => [['Approved concept note', '12'], ['Approved budget', '18'], ['Implementation plan', '12'], ['Speaker records', '12'], ['Partner/sponsor records', '25'],
    ['Registration and attendance', '12'], ['Approved promotion', '22'], ['Photographs', '21'], ['Video recordings', '21'], ['Financial reconciliation', '18'], ['Impact evaluation', '15'], ['Final approved report', '12']]],
  'appointment' => ['name' => 'Leadership appointment and succession', 'items' => [['Screening or referral record', '11'], ['Appointment letter', '05'], ['Signed acceptance', '11'], ['Induction or commissioning', '11'], ['Handover from the previous holder', '11']]],
  'partnership' => ['name' => 'Partnership', 'items' => [['Partner profile', '25'], ['Proposal or letter', '05'], ['Meeting record', '04'], ['Signed agreement', '25'], ['Commitments and deliverables evidence', '25'], ['Follow-up and outcome', '25']]],
  'procurement' => ['name' => 'Procurement', 'items' => [['Purchase request', '19'], ['Approval', '19'], ['Quotations', '19'], ['Order or contract', '19'], ['Delivery and inspection', '19'], ['Invoice and payment evidence', '18'], ['Asset registration', '20'], ['Closeout', '19']]],
  'episode' => ['name' => 'Media episode (Talk That Talk / Harmony Hub)', 'items' => [['Episode concept', '21'], ['Guest invitation and profile', '21'], ['Script and running order', '21'], ['Raw footage', '21'], ['Edited master', '21'], ['Thumbnail and clips', '22'], ['Release permission', '21'], ['Publication link and performance', '23']]],
  'decision' => ['name' => 'Management decision', 'items' => [['Agenda or proposal', '04'], ['Approved minutes', '04'], ['Decision record', '04'], ['Implementation evidence', '04']]],
  'department' => ['name' => 'Department annual accountability', 'items' => [['Annual work plan', '17'], ['Quarterly targets', '03'], ['Monthly priorities', '17'], ['Performance review', '17'], ['Outstanding responsibilities and handover', '17']]],
];

/* ---- who may do what -------------------------------------------------------------------------------------------- */
function arch_access(array $u): ?array {
  if (!is_hq($u)) return null;
  $a = row('SELECT * FROM archive_access WHERE user_id=? AND revoked_at IS NULL', [(int) $u['id']]);
  if (!$a && $u['role'] === 'super_admin') return ['user_id' => (int) $u['id'], 'department' => '', 'is_head' => 0, 'is_admin' => 1, 'is_management' => 0, 'specialist' => '', 'implicit' => true];
  if (!$a) return null;
  $a['specialists'] = array_values(array_filter(explode(',', (string) $a['specialist'])));
  return $a;
}
function arch_require(array $u): array {
  $a = arch_access($u);
  if (!$a) fail(403, 'The archive is open to WODDI HQ staff who have been given archive access. Ask a super administrator to give you access under Archive, Access.', 'archive_access');
  $a['specialists'] = $a['specialists'] ?? [];
  return $a;
}
function arch_is_admin(array $u, ?array $a = null): bool { $a = $a ?? arch_access($u); return $a && ((int) $a['is_admin'] === 1 || $u['role'] === 'super_admin'); }
function arch_named(int $rid, int $uid): bool { return (bool) val('SELECT 1 FROM archive_record_people WHERE record_id=? AND user_id=?', [$rid, $uid]); }
/** May she open this record (its content, preview, files)? Default: no. */
function arch_can_view(array $u, array $r, ?array $a = null): bool {
  $a = $a ?? arch_access($u); if (!$a) return false;
  $uid = (int) $u['id'];
  if ((int) $r['created_by'] === $uid || (int) $r['owner_id'] === $uid || arch_named((int) $r['id'], $uid)) return true;
  if ($r['specialist'] !== '' && !in_array($r['specialist'], $a['specialists'] ?? [], true)) return false;   // a specialist area needs that permission
  if (in_array($r['status'], ['draft', 'returned', 'in_review'], true)) {       // not yet approved: its makers and the department head (reviewers: arch_can_review)
    return (int) $a['is_head'] === 1 && $a['department'] === $r['department'];
  }
  switch ($r['classification']) {
    case 'public': case 'internal': return true;
    case 'department': return $a['department'] === $r['department'] || (int) $a['is_management'] === 1;
    case 'restricted': return $r['specialist'] !== '' && in_array($r['specialist'], $a['specialists'] ?? [], true) && ((int) $a['is_head'] === 1 || (int) $a['is_management'] === 1);
  }
  return false;
}
/** May she approve or return it? The head of its department, or management, never her own record, and only if she can open it. */
function arch_can_review(array $u, array $r, ?array $a = null): bool {
  $a = $a ?? arch_access($u); if (!$a) return false;
  if ((int) $r['created_by'] === (int) $u['id']) return false;
  if (!((int) $a['is_head'] === 1 && $a['department'] === $r['department']) && (int) $a['is_management'] !== 1) return false;
  $probe = $r; if ($probe['status'] === 'in_review') $probe['status'] = 'approved';      // reviewers read it as it would stand
  return arch_can_view($u, $probe, $a) || ((int) $a['is_head'] === 1 && $a['department'] === $r['department'] && ($r['specialist'] === '' || in_array($r['specialist'], $a['specialists'], true)));
}
function arch_can_edit(array $u, array $r): bool { return in_array($r['status'], ['draft', 'returned'], true) && ((int) $r['created_by'] === (int) $u['id'] || (int) $r['owner_id'] === (int) $u['id']); }
/** The SQL that limits a list to what she may open (the same rules as arch_can_view, for the database). */
function arch_visible_sql(array $u, array $a): array {
  $uid = (int) $u['id']; $sp = $a['specialists'] ?? []; $p = [$uid, $uid, $uid];
  $spIn = $sp ? "r.specialist IN (" . implode(',', array_fill(0, count($sp), '?')) . ")" : '0';
  $w = "(r.created_by=? OR r.owner_id=? OR EXISTS (SELECT 1 FROM archive_record_people rp WHERE rp.record_id=r.id AND rp.user_id=?) OR ((r.specialist='' OR $spIn) AND (";
  $p = array_merge($p, $sp);
  $w .= "(r.status IN ('draft','returned','in_review') AND ? = 1 AND r.department = ?)"; $p[] = (int) $a['is_head']; $p[] = (string) $a['department'];
  $w .= " OR (r.status NOT IN ('draft','returned','in_review') AND (r.classification IN ('internal','public') OR (r.classification='department' AND (r.department=? OR ?=1))";
  $p[] = (string) $a['department']; $p[] = (int) $a['is_management'];
  $w .= " OR (r.classification='restricted' AND r.specialist<>'' AND $spIn AND (?=1 OR ?=1))))))";
  $p = array_merge($p, $sp); $p[] = (int) $a['is_head']; $p[] = (int) $a['is_management'];
  return [$w . ")", $p];
}

/* ---- records ------------------------------------------------------------------------------------------------------ */
function arch_get(int $id): array { $r = row('SELECT * FROM archive_records WHERE id=?', [$id]); if (!$r) fail(404, 'That record was not found.', 'not_found'); return $r; }
function arch_audit(?int $actor, string $action, ?int $rid, string $detail = ''): void {
  try { q('INSERT INTO archive_audit (actor_id,action,record_id,detail,ip,created_at) VALUES (?,?,?,?,?,?)', [$actor, $action, $rid, mb_substr($detail, 0, 255), mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), now()]); } catch (Throwable $e) { /* the audit never stops the work */ }
}
/** The readable reference: WODDI-{programme or collection}-{year}-{type}-{0001}. The internal id never changes. */
function arch_ref(string $collection, string $programme, int $year, string $type): string {
  $mid = $programme !== '' ? $programme : 'C' . $collection; $prefix = 'WODDI-' . $mid . '-' . $year . '-' . $type . '-';
  $n = (int) val('SELECT COUNT(*) FROM archive_records WHERE ref LIKE ?', [$prefix . '%']);
  do { $n++; $ref = $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT); } while (val('SELECT 1 FROM archive_records WHERE ref=?', [$ref]));
  return $ref;
}
/** Words that can be searched, from the file itself: Word, Excel, PowerPoint, CSV and text, and most PDFs. Best effort. */
function arch_extract(string $bin, string $mime): string {
  $t = '';
  try {
    if (in_array($mime, ['text/csv', 'text/plain'], true)) $t = $bin;
    elseif (str_contains($mime, 'openxmlformats') && class_exists('ZipArchive')) {
      $tmp = tempnam(sys_get_temp_dir(), 'arx'); file_put_contents($tmp, $bin); $z = new ZipArchive();
      if ($z->open($tmp) === true) {
        for ($i = 0; $i < $z->numFiles && strlen($t) < 400000; $i++) { $n = $z->getNameIndex($i);
          if (preg_match('#^(word/document|word/header\d*|word/footer\d*|xl/sharedStrings|ppt/slides/slide\d+)\.xml$#', $n)) $t .= ' ' . strip_tags(str_replace(['</w:p>', '</a:p>', '</si>'], "\n", (string) $z->getFromIndex($i))); }
        $z->close();
      }
      @unlink($tmp);
    } elseif ($mime === 'application/pdf') {
      if (preg_match_all('#stream\r?\n(.*?)\r?\nendstream#s', $bin, $m)) foreach ($m[1] as $s) {
        $d = @gzuncompress($s); if ($d === false) $d = @gzinflate($s); if ($d === false) $d = $s;
        if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)\s*T[Jj]|\[(.*?)\]\s*TJ/s', $d, $mm)) foreach ($mm[0] as $op) {
          if (preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)/s', $op, $pp)) $t .= ' ' . implode('', array_map(fn($x) => stripcslashes($x), $pp[1]));
        }
        if (strlen($t) > 400000) break;
      }
    }
  } catch (Throwable $e) { return ''; }
  $t = preg_replace('/[^\P{C}\n]+/u', ' ', (string) @mb_convert_encoding($t, 'UTF-8', 'UTF-8')) ?? '';
  return trim(mb_substr(preg_replace('/\s+/u', ' ', $t) ?? '', 0, 200000));
}
function arch_reindex(int $id): void {
  $r = row('SELECT * FROM archive_records WHERE id=?', [$id]); if (!$r) return;
  $txt = '';
  $v = row('SELECT file_id FROM archive_versions WHERE record_id=? AND file_id IS NOT NULL ORDER BY (version=?) DESC, version DESC LIMIT 1', [$id, (int) $r['current_version']]);
  if ($v) { $f = row('SELECT mime FROM doc_files WHERE id=?', [(int) $v['file_id']]); if ($f) $txt = arch_extract(doc_bytes((int) $v['file_id']), (string) $f['mime']); }
  q('UPDATE archive_records SET search_text=? WHERE id=?', [mb_substr(trim($txt . ' ' . (string) $r['body']), 0, 200000), $id]);
}
function doc_bytes(int $fid): string { $b = ''; foreach (rows('SELECT bytes FROM doc_chunks WHERE file_id=? ORDER BY seq', [$fid]) as $c) $b .= $c['bytes']; return $b; }

/** A record as a screen sees it: everything if she may open it; the register entry only, for an archive administrator. */
function arch_shape(array $r, bool $full = true): array {
  $c = row('SELECT name, pillar FROM archive_collections WHERE code=?', [$r['collection_code']]);
  $s = $r['subcollection_id'] ? row('SELECT name FROM archive_subcollections WHERE id=?', [(int) $r['subcollection_id']]) : null;
  $who = fn($id) => $id ? trim((string) val("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?", [(int) $id])) : '';
  $out = ['id' => (int) $r['id'], 'ref' => $r['ref'], 'title' => $r['title'], 'collection' => $r['collection_code'], 'collection_name' => $c['name'] ?? '', 'pillar' => (int) ($c['pillar'] ?? 0),
    'subcollection_id' => $r['subcollection_id'] ? (int) $r['subcollection_id'] : null, 'subcollection' => $s['name'] ?? '', 'record_type' => $r['record_type'], 'type_name' => ARCH_TYPES[$r['record_type']] ?? $r['record_type'],
    'department' => $r['department'], 'department_name' => ARCH_DEPARTMENTS[$r['department']] ?? $r['department'], 'network' => $r['network'], 'programme' => $r['programme'], 'edition' => $r['edition'], 'year' => $r['year'] ? (int) $r['year'] : null,
    'country_code' => $r['country_code'], 'area' => $r['area'], 'activity_date' => $r['activity_date'], 'classification' => $r['classification'], 'specialist' => $r['specialist'], 'status' => $r['status'],
    'status_name' => ARCH_STATUS[$r['status']] ?? $r['status'], 'verified' => (int) $r['verified'] === 1, 'legal_hold' => (int) $r['legal_hold'] === 1, 'current_version' => (int) $r['current_version'],
    'owner_id' => (int) $r['owner_id'], 'owner' => $who($r['owner_id']), 'created_by' => (int) $r['created_by'], 'creator' => $who($r['created_by']), 'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
    'approved_by' => $who($r['approved_by']), 'approved_at' => $r['approved_at'], 'source_type' => $r['source_type'], 'full' => $full];
  if (!$full) return $out;
  return $out + ['description' => (string) $r['description'], 'keywords' => $r['keywords'], 'source' => $r['source'], 'rights' => $r['rights'], 'retention' => $r['retention'], 'language' => $r['language'],
    'body' => (string) $r['body'], 'review_due' => $r['review_due'], 'retired_reason' => $r['retired_reason'], 'source_id' => $r['source_id']];
}
/** The newest file of a record (the approved one, unless she may see a newer draft). */
function arch_current_file(array $r, bool $pending = false): ?array {
  $v = row('SELECT v.*, f.name, f.mime, f.size FROM archive_versions v LEFT JOIN doc_files f ON f.id=v.file_id WHERE v.record_id=? AND ' . ($pending ? '1' : "(v.version=? OR ?=0)") . ' ORDER BY v.version DESC LIMIT 1',
    $pending ? [(int) $r['id']] : [(int) $r['id'], (int) $r['current_version'], (int) $r['current_version']]);
  return $v ?: null;
}
/** Does this file belong to the archive? Then only the archive's rules open it (doc_can asks this first). */
function arch_file_record(int $fileId): ?array {
  try { $rid = val("SELECT record_id FROM archive_versions WHERE file_id=? LIMIT 1", [$fileId]); } catch (Throwable $e) { return null; }
  return $rid ? row('SELECT * FROM archive_records WHERE id=?', [(int) $rid]) : null;
}
/** Who reviews this record: the head of its department, and management (never the person who made it). */
function arch_reviewers(array $r): array {
  $ids = array_map('intval', array_column(rows("SELECT a.user_id FROM archive_access a JOIN users u ON u.id=a.user_id WHERE a.revoked_at IS NULL AND u.status='active' AND ((a.is_head=1 AND a.department=?) OR a.is_management=1) AND a.user_id<>?", [$r['department'], (int) $r['created_by']]), 'user_id'));
  if ($r['specialist'] !== '') $ids = array_values(array_filter($ids, fn($id) => in_array($r['specialist'], array_filter(explode(',', (string) val('SELECT specialist FROM archive_access WHERE user_id=?', [$id]))), true)
    || (bool) val('SELECT is_head FROM archive_access WHERE user_id=? AND department=?', [$id, $r['department']])));
  return $ids;
}
/** Tell people without putting the record's content in the notice (handover 7: no restricted content in notifications). */
function arch_tell(array $ids, string $title, string $body, string $url): void {
  foreach (array_unique($ids) as $id) if ($id) notify((int) $id, 'archive', mb_substr($title, 0, 140), mb_substr($body, 0, 240), $url);
}

/* ---- automatic capture from WDOS (handover 6) ------------------------------------------------------------------------
 * The live record stays in WDOS; the archive keeps an approved snapshot, linked to its source, once (source type + id). */
function arch_capture(string $sourceType, string $sourceId, array $f): ?int {
  try {
    if (val('SELECT id FROM archive_records WHERE source_type=? AND source_id=?', [$sourceType, $sourceId])) return null;
    $year = (int) ($f['year'] ?? gmdate('Y')); $ref = arch_ref($f['collection'], (string) ($f['programme'] ?? ''), $year, $f['type']);
    $id = ins('INSERT INTO archive_records (ref,title,description,collection_code,subcollection_id,record_type,department,network,programme,year,activity_date,classification,specialist,keywords,source,source_type,source_id,status,current_version,body,owner_id,created_by,created_at,updated_at,approved_by,approved_at)
      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$ref, mb_substr($f['title'], 0, 255), (string) ($f['description'] ?? ''), $f['collection'], $f['sub'] ?? null, $f['type'], $f['department'], (string) ($f['network'] ?? ''), (string) ($f['programme'] ?? ''), $year,
       $f['date'] ?? null, $f['classification'] ?? 'internal', '', (string) ($f['keywords'] ?? ''), (string) ($f['source'] ?? 'WDOS'), $sourceType, $sourceId, 'approved', 1, (string) ($f['body'] ?? ''),
       (int) $f['owner'], (int) $f['owner'], now(), now(), (int) $f['owner'], now()]);
    q('INSERT INTO archive_versions (record_id,version,file_id,notes,status,created_by,created_at,approved_by,approved_at) VALUES (?,1,?,?,?,?,?,?,?)', [$id, $f['file_id'] ?? null, 'Captured from WDOS', 'approved', (int) $f['owner'], now(), (int) $f['owner'], now()]);
    foreach ($f['links'] ?? [] as [$lt, $lid, $rel]) q('INSERT IGNORE INTO archive_links (record_id,link_type,target_id,relation,created_by,created_at) VALUES (?,?,?,?,?,?)', [$id, $lt, (string) $lid, $rel, (int) $f['owner'], now()]);
    arch_reindex($id); arch_audit(null, 'captured', $id, $sourceType . ' ' . $sourceId);
    return $id;
  } catch (Throwable $e) { arch_audit(null, 'capture_failed', null, $sourceType . ' ' . $sourceId . ': ' . mb_substr($e->getMessage(), 0, 160)); return null; }
}
/** A meeting closed with minutes becomes an approved Minutes record in 04, linked to the meeting and its slides. */
function arch_capture_meeting(int $mid): ?int {
  $m = row('SELECT * FROM meetings WHERE id=?', [$mid]); if (!$m || trim((string) $m['minutes']) === '') return null;
  $sub = val("SELECT id FROM archive_subcollections WHERE collection_code='04' AND name='Minutes'");
  $links = [['meeting', $mid, 'source']];
  foreach (rows("SELECT file_id FROM doc_links WHERE owner_type='smeeting' AND owner_id=? AND removed_at IS NULL", [$mid]) as $f) $links[] = ['file', (int) $f['file_id'], 'slides'];
  $att = (int) val("SELECT COUNT(*) FROM meeting_attendance WHERE meeting_id=? AND status='present'", [$mid]);
  return arch_capture('meeting', (string) $mid, ['collection' => '04', 'sub' => $sub ? (int) $sub : null, 'type' => 'MIN', 'department' => 'secretariat', 'network' => (string) $m['network'] === 'ALL' ? '' : (string) $m['network'],
    'title' => 'Minutes: ' . $m['title'], 'description' => 'Minutes of the meeting held ' . substr((string) $m['starts_at'], 0, 16) . ' UTC' . ($att ? ", $att marked present." : '.'), 'date' => substr((string) $m['starts_at'], 0, 10),
    'year' => (int) substr((string) $m['starts_at'], 0, 4), 'body' => (string) $m['minutes'], 'owner' => (int) $m['host_id'], 'links' => $links, 'source' => 'WDOS meetings', 'classification' => 'internal']);
}

/* ---- daily: overdue evidence and long-waiting reviews (no record content in the notices) ---- */
function arch_daily(array &$done): void {
  try {
    if (!claim_send('arch_daily_' . gmdate('Y-m-d'))) return;
    foreach (rows("SELECT s.id, s.name, s.owner_id, s.due_on, (SELECT COUNT(*) FROM archive_requirements q WHERE q.set_id=s.id AND q.status IN ('missing','submitted')) open_n FROM archive_sets s WHERE s.closed_at IS NULL AND s.due_on IS NOT NULL AND s.due_on < ?", [gmdate('Y-m-d')]) as $s) {
      if ((int) $s['open_n'] === 0) continue;
      arch_tell([(int) $s['owner_id']], 'Archive evidence overdue: ' . $s['name'], (int) $s['open_n'] . ' required items are still missing or waiting to be verified.', '#/archive/sets/' . $s['id']); $done[] = 'archive_overdue_' . $s['id'];
    }
    foreach (rows("SELECT * FROM archive_records WHERE status='in_review' AND updated_at < ?", [gmdate('Y-m-d H:i:s', time() - 3 * 86400)]) as $r) {
      arch_tell(arch_reviewers($r), 'Archive record waiting for review', $r['ref'] . ' has waited more than three days.', '#/archive/r/' . $r['id']); $done[] = 'archive_review_' . $r['id'];
    }
    foreach (rows("SELECT v.record_id, r.* FROM archive_versions v JOIN archive_records r ON r.id=v.record_id WHERE v.status='in_review' AND r.status='approved' AND v.created_at < ?", [gmdate('Y-m-d H:i:s', time() - 3 * 86400)]) as $r) {
      arch_tell(arch_reviewers($r), 'New version waiting for review', $r['ref'] . ' has a new version waiting more than three days.', '#/archive/r/' . $r['id']);
    }
  } catch (Throwable $e) { /* before migration 056 */ }
}
