<?php
declare(strict_types=1);
/* v109.120 (Azeez, 17 Dec 2026): functions for
 *  - the Leaders Document Repository: every document, video and other file HQ sent to a leader, in its original form, with
 *    what it is about and why it matters, and gentle reminders in her own language and name until she opens it;
 *  - the HQ view of the same files: when, who sent it, who saw it, opened it and read it to the end, and the reminders;
 *  - search across WDOS for HQ;
 *  - the staff activity log: every change an HQ login makes;
 *  - notifications that call her by name, never arrive twice in a row and wait for her morning when not urgent.
 * Routes: v120.php. */

/* ------------------------------------------------------------- files sent to leaders -- */
function ld_kind(string $mime, string $name = ''): array {
  $x = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  if (str_starts_with($mime, 'video/')) return ['video', 'Video'];
  if (str_starts_with($mime, 'audio/')) return ['audio', 'Audio'];
  if (str_starts_with($mime, 'image/')) return ['image', 'Picture'];
  if ($mime === 'application/pdf') return ['pdf', 'PDF'];
  if (str_contains($mime, 'presentation') || str_contains($mime, 'powerpoint') || in_array($x, ['ppt', 'pptx'], true)) return ['slides', 'PowerPoint'];
  if (str_contains($mime, 'wordprocessing') || $mime === 'application/msword') return ['word', 'Word'];
  if (str_contains($mime, 'spreadsheet') || str_contains($mime, 'excel') || $mime === 'text/csv') return ['excel', 'Excel'];
  return ['other', 'File'];
}
/** Every file on a message that was sent, with the language copy it is: one row per (message, file). */
function ld_files(string $where = '1=1', array $p = []): array {
  return rows("SELECT a.id ann_id, a.title, a.body, COALESCE(a.sent_at, a.created_at) sent_at, a.author_id, a.audience_network, l.file_id, l.role lang, f.name, f.mime, f.size,
      TRIM(CONCAT(COALESCE(u.first_name,''),' ',COALESCE(u.last_name,''))) sender, m.why, m.why_by, m.summary
    FROM announcements a JOIN doc_links l ON l.owner_type='announcement' AND l.owner_id=a.id AND l.removed_at IS NULL
    JOIN doc_files f ON f.id=l.file_id LEFT JOIN users u ON u.id=a.author_id
    LEFT JOIN leader_doc_meta m ON m.announcement_id=a.id AND m.file_id=l.file_id
    WHERE a.sent_at IS NOT NULL AND ($where) ORDER BY COALESCE(a.sent_at, a.created_at) DESC, l.file_id", $p);
}
/** Does this copy go to her? The rule of v109.111: a copy for everyone, or one in a language she was given at sending. */
function ld_for_her(string $lang, string $langs): bool { return $lang === '' || $langs === '' || in_array($lang, explode(',', $langs), true); }

/** Her repository: newest first, each with whether she has opened it and read it to the end. */
function ld_items_for(array $u): array {
  $uid = (int) $u['id'];
  $mine = []; foreach (rows('SELECT announcement_id, langs FROM announcement_recipients WHERE user_id=?', [$uid]) as $r) $mine[(int) $r['announcement_id']] = (string) $r['langs'];
  if (!$mine) return [];
  $reads = []; foreach (rows('SELECT announcement_id, file_id, first_at, finished_at, times FROM announcement_reads WHERE user_id=? AND file_id>0', [$uid]) as $r) $reads[$r['announcement_id'] . ':' . $r['file_id']] = $r;
  $out = [];
  foreach (ld_files('a.id IN (' . implode(',', array_keys($mine)) . ')') as $f) {
    if (!ld_for_her((string) $f['lang'], $mine[(int) $f['ann_id']] ?? '')) continue;
    $r = $reads[$f['ann_id'] . ':' . $f['file_id']] ?? null; [$k, $kl] = ld_kind((string) $f['mime'], (string) $f['name']);
    $out[] = ['ann_id' => (int) $f['ann_id'], 'file_id' => (int) $f['file_id'], 'name' => $f['name'], 'kind' => $k, 'kind_label' => $kl, 'size' => (int) $f['size'], 'lang' => $f['lang'],
      'message' => $f['title'], 'sent_at' => $f['sent_at'], 'from' => $f['sender'] !== '' ? 'WODDI HQ · ' . $f['sender'] : 'WODDI HQ',
      'why' => (string) ($f['why'] ?? ''), 'summary' => (string) ($f['summary'] ?? ''), 'opened_at' => $r['first_at'] ?? null, 'finished_at' => $r['finished_at'] ?? null, 'times' => (int) ($r['times'] ?? 0),
      'url' => '/api/announcements/' . $f['ann_id'] . '/files/' . $f['file_id'], 'download' => '/api/announcements/' . $f['ann_id'] . '/files/' . $f['file_id'] . '?dl=1'];
  }
  return $out;
}

/** HQ: every file sent, with its reach. */
function ld_hq_list(): array {
  $files = ld_files(); if (!$files) return [];
  $rec = []; foreach (rows('SELECT announcement_id, langs FROM announcement_recipients') as $r) $rec[(int) $r['announcement_id']][] = (string) $r['langs'];
  $op = []; foreach (rows('SELECT announcement_id, file_id, COUNT(*) n, SUM(finished_at IS NOT NULL) fin FROM announcement_reads WHERE file_id>0 GROUP BY announcement_id, file_id') as $r) $op[$r['announcement_id'] . ':' . $r['file_id']] = $r;
  $nd = []; foreach (rows('SELECT announcement_id, file_id, SUM(times) n, COUNT(*) people FROM leader_doc_nudges GROUP BY announcement_id, file_id') as $r) $nd[$r['announcement_id'] . ':' . $r['file_id']] = $r;
  $seen = []; foreach (rows('SELECT announcement_id, COUNT(*) n FROM announcement_reads WHERE file_id=0 GROUP BY announcement_id') as $r) $seen[(int) $r['announcement_id']] = (int) $r['n'];
  return array_map(function ($f) use ($rec, $op, $nd, $seen) {
    $k = $f['ann_id'] . ':' . $f['file_id']; $to = count(array_filter($rec[(int) $f['ann_id']] ?? [], fn($l) => ld_for_her((string) $f['lang'], $l)));
    [$kind, $kl] = ld_kind((string) $f['mime'], (string) $f['name']); $opened = (int) ($op[$k]['n'] ?? 0);
    return ['ann_id' => (int) $f['ann_id'], 'file_id' => (int) $f['file_id'], 'name' => $f['name'], 'kind' => $kind, 'kind_label' => $kl, 'size' => (int) $f['size'], 'lang' => $f['lang'],
      'message' => $f['title'], 'network' => $f['audience_network'] ?: 'Both networks', 'sent_at' => $f['sent_at'], 'sender' => $f['sender'] ?: 'WODDI HQ',
      'sent_to' => $to, 'saw_message' => min($to, $seen[(int) $f['ann_id']] ?? 0), 'opened' => $opened, 'finished' => (int) ($op[$k]['fin'] ?? 0), 'not_opened' => max(0, $to - $opened),
      'reminders' => (int) ($nd[$k]['n'] ?? 0), 'reminded_people' => (int) ($nd[$k]['people'] ?? 0), 'why' => (string) ($f['why'] ?? ''), 'why_by' => (string) ($f['why_by'] ?? ''), 'summary' => (string) ($f['summary'] ?? ''),
      'url' => '/api/announcements/' . $f['ann_id'] . '/files/' . $f['file_id'], 'download' => '/api/announcements/' . $f['ann_id'] . '/files/' . $f['file_id'] . '?dl=1'];
  }, $files);
}
/** HQ: one file, person by person. */
function ld_hq_people(int $ann, int $fid): array {
  $lang = val("SELECT role FROM doc_links WHERE owner_type='announcement' AND owner_id=? AND file_id=? AND removed_at IS NULL", [$ann, $fid]);
  if ($lang === null) fail(404, 'That file was not found on this message.', 'not_found');
  $people = [];
  foreach (rows("SELECT u.id, u.first_name, u.last_name, u.network, u.country_code, u.lang, r.langs, x.first_at saw_at, o.first_at opened_at, o.last_at last_at, o.times, o.finished_at, n.times reminders, n.last_at reminded_at
      FROM announcement_recipients r JOIN users u ON u.id=r.user_id
      LEFT JOIN announcement_reads x ON x.announcement_id=r.announcement_id AND x.user_id=r.user_id AND x.file_id=0
      LEFT JOIN announcement_reads o ON o.announcement_id=r.announcement_id AND o.user_id=r.user_id AND o.file_id=?
      LEFT JOIN leader_doc_nudges n ON n.announcement_id=r.announcement_id AND n.user_id=r.user_id AND n.file_id=?
      WHERE r.announcement_id=? ORDER BY o.first_at IS NULL, u.first_name", [$fid, $fid, $ann]) as $p) {
    if (!ld_for_her((string) $lang, (string) $p['langs'])) continue;
    $seat = current_seat((int) $p['id']);
    $people[] = ['id' => (int) $p['id'], 'name' => trim($p['first_name'] . ' ' . $p['last_name']), 'title' => $seat ? seat_title($seat) : '', 'network' => $p['network'], 'country' => $p['country_code'], 'lang' => $p['lang'] ?: 'en',
      'saw_at' => $p['saw_at'], 'opened_at' => $p['opened_at'], 'last_at' => $p['last_at'], 'times' => (int) $p['times'], 'finished_at' => $p['finished_at'], 'reminders' => (int) $p['reminders'], 'reminded_at' => $p['reminded_at']];
  }
  return $people;
}

/** The words inside a file, for the AI: the archive's extracted text, or the Word document read here. Empty for audio and video. */
function ld_text(int $fid): string {
  $t = (string) (val("SELECT search_text FROM docs_items WHERE file_id=? AND search_text IS NOT NULL ORDER BY id DESC LIMIT 1", [$fid]) ?? '');
  if ($t === '' && (string) val('SELECT mime FROM doc_files WHERE id=?', [$fid]) === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' && function_exists('doc_html_cached'))
    $t = trim(html_entity_decode(strip_tags(str_replace(['</p>', '</li>', '</h1>', '</h2>', '</h3>'], "\n", doc_html_cached($fid))), ENT_QUOTES, 'UTF-8'));
  return mb_substr(preg_replace('/[ \t]+/', ' ', $t), 0, 12000);
}
function ld_ai_on(): bool { return class_exists('Ai') && Ai::enabled() && (bool) Ai::lanes(); }
/** The AI's draft of why it matters or what it says, from the file itself (or, for audio and video, the message that carried it). */
function ld_ai_draft(int $ann, int $fid, string $what): ?string {
  if (!ld_ai_on()) return null;
  $f = ld_files('a.id=? AND l.file_id=?', [$ann, $fid])[0] ?? null; if (!$f) return null;
  $text = ld_text($fid);
  $mat = "Message title: {$f['title']}\nMessage: " . mb_substr((string) $f['body'], 0, 1500) . "\nFile name: {$f['name']}\n" . ($text !== '' ? "Text of the file:\n$text" : '(This file is a ' . strtolower(ld_kind((string) $f['mime'], (string) $f['name'])[1]) . '; its text is not available.)');
  $sys = 'You help WODDI, a women-led network, explain material to its volunteer leaders, many of whom are new to digital tools. Use ONLY the material given. Never invent a date, number, name or rule. Plain, warm English.';
  $ask = $what === 'why'
    ? 'In one or two short sentences (under 45 words), tell a volunteer leader why this matters to her and what it helps her do. Start with the benefit to her or her members. No heading, no quotation marks.'
    : 'In at most five short lines, each starting with "- ", say what this file tells a volunteer leader. No heading.';
  try { $r = Ai::chat('leader_doc_' . $what, $sys . ' ' . $ask, "=== MATERIAL ===\n$mat\n=== END ===", ['class' => 'aggregate', 'max_tokens' => $what === 'why' ? 160 : 360, 'ttl' => 30 * 86400]); }
  catch (Throwable $e) { return null; }
  $t = trim((string) ($r['text'] ?? '')); return ($r['ok'] ?? false) && $t !== '' ? mb_substr($t, 0, 1200) : null;
}
function ld_meta_set(int $ann, int $fid, array $set, ?int $by): void {
  q('INSERT INTO leader_doc_meta (announcement_id,file_id,updated_at,updated_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE updated_at=VALUES(updated_at), updated_by=VALUES(updated_by)', [$ann, $fid, now(), $by]);
  foreach ($set as $k => $v) if (in_array($k, ['why', 'why_by', 'summary', 'summary_at'], true)) q("UPDATE leader_doc_meta SET $k=? WHERE announcement_id=? AND file_id=?", [$v, $ann, $fid]);
}
/** In her language when it is not English (the AI translates, and the answer is kept). */
function ld_in_lang(string $text, string $lang): string {
  if ($text === '' || $lang === '' || $lang === 'en' || !function_exists('as_in_lang')) return $text;
  try { $t = as_in_lang($text, $lang); return $t !== '' ? $t : $text; } catch (Throwable $e) { return $text; }
}

/* -------------------------------------------------- reminders for files she has not opened -- */
const LD_NUDGE = [      // {1} her first name, {2} the file, {3} why it matters, {4} how many
  'en' => ['one' => ['{1}, please open “{2}”', '{3} It is waiting in your Leaders Document Repository.'], 'many' => ['{1}, {4} important files are waiting for you', 'Start with “{2}”: {3} They are all in your Leaders Document Repository.'],
    'why' => 'WODDI HQ sent it to help you lead your members well, and it only takes a few minutes.'],
  'fr' => ['one' => ['{1}, merci d’ouvrir « {2} »', '{3} Il vous attend dans votre Répertoire des documents des responsables.'], 'many' => ['{1}, {4} fichiers importants vous attendent', 'Commencez par « {2} » : {3} Ils sont tous dans votre Répertoire des documents des responsables.'],
    'why' => 'Le siège de WODDI vous l’a envoyé pour vous aider à bien guider vos membres, et cela ne prend que quelques minutes.'],
  'pt' => ['one' => ['{1}, por favor abra “{2}”', '{3} Está à sua espera no seu Repositório de documentos das líderes.'], 'many' => ['{1}, {4} ficheiros importantes estão à sua espera', 'Comece por “{2}”: {3} Estão todos no seu Repositório de documentos das líderes.'],
    'why' => 'A sede da WODDI enviou-o para a ajudar a liderar bem as suas membros, e leva apenas alguns minutos.'],
  'ar' => ['one' => ['{1}، يُرجى فتح «{2}»', '{3} إنه بانتظارك في مستودع وثائق القائدات.'], 'many' => ['{1}، {4} ملفات مهمة بانتظارك', 'ابدئي بـ«{2}»: {3} جميعها في مستودع وثائق القائدات.'],
    'why' => 'أرسله مقر WODDI ليساعدك على قيادة عضواتك جيدًا، ولا يستغرق سوى بضع دقائق.'],
  'sw' => ['one' => ['{1}, tafadhali fungua “{2}”', '{3} Inakusubiri kwenye Hifadhi yako ya Nyaraka za Viongozi.'], 'many' => ['{1}, faili {4} muhimu zinakusubiri', 'Anza na “{2}”: {3} Zote ziko kwenye Hifadhi yako ya Nyaraka za Viongozi.'],
    'why' => 'Makao Makuu ya WODDI yalikutumia ili ikusaidie kuwaongoza wanachama wako vizuri, na inachukua dakika chache tu.'],
];
const LD_NUDGE_MAX = 3;          // reminders about one file, at most
const LD_NUDGE_GAP_DAYS = 5;     // days between reminders about the same file
const LD_PERSON_GAP_DAYS = 3;    // days between any two repository reminders to the same leader
const LD_WAIT_DAYS = 2;          // a file is new for two days before the first reminder
/** Her local hour, from the time zone her phone reported (Lagos when unknown). */
function ld_local_hour(?string $tz): int { try { return (int) (new DateTime('now', new DateTimeZone($tz && $tz !== '' ? $tz : 'Africa/Lagos')))->format('G'); } catch (Throwable $e) { return (int) gmdate('G') + 1; } }
/**
 * Send the reminders that are due. Normally at most once an hour and only in her daytime; HQ can send for one file now ($ann/$fid),
 * which skips the waiting days but keeps the limits per file. Returns how many leaders were reminded.
 */
function ld_nudge_tick(?int $ann = null, ?int $fid = null): int {
  $now = time(); $manual = $ann !== null;
  if (!$manual) {
    $last = (int) (val("SELECT v FROM app_settings WHERE k='ld_nudge_last'") ?? 0); if ($now - $last < 3600) return 0;
    q("REPLACE INTO app_settings (k,v) VALUES ('ld_nudge_last',?)", [(string) $now]);
    ld_draft_due(3);
  }
  $files = $manual ? ld_files('a.id=? AND l.file_id=?', [$ann, $fid]) : ld_files('COALESCE(a.sent_at,a.created_at)<=?', [gmdate('Y-m-d H:i:s', $now - LD_WAIT_DAYS * 86400)]);
  if (!$files) return 0;
  $due = [];      // user id => list of files to mention
  foreach ($files as $f) {
    foreach (rows("SELECT r.user_id, r.langs, n.times, n.last_at FROM announcement_recipients r JOIN users u ON u.id=r.user_id AND u.status='active' AND u.paused_at IS NULL
        LEFT JOIN announcement_reads o ON o.announcement_id=r.announcement_id AND o.user_id=r.user_id AND o.file_id=?
        LEFT JOIN leader_doc_nudges n ON n.announcement_id=r.announcement_id AND n.user_id=r.user_id AND n.file_id=?
        WHERE r.announcement_id=? AND o.user_id IS NULL", [(int) $f['file_id'], (int) $f['file_id'], (int) $f['ann_id']]) as $r) {
      if (!ld_for_her((string) $f['lang'], (string) $r['langs'])) continue;
      if ((int) $r['times'] >= LD_NUDGE_MAX) continue;
      if ($r['last_at'] && strtotime($r['last_at'] . ' UTC') > $now - LD_NUDGE_GAP_DAYS * 86400) continue;
      $due[(int) $r['user_id']][] = $f;
    }
  }
  $n = 0;
  foreach ($due as $uid => $list) {
    $u = row('SELECT id, first_name, lang, tz FROM users WHERE id=?', [$uid]); if (!$u) continue;
    if (!$manual) {
      $h = ld_local_hour($u['tz'] ?? null); if ($h < 9 || $h > 18) continue;      // her daytime only
      $lastAny = val('SELECT MAX(last_at) FROM leader_doc_nudges WHERE user_id=?', [$uid]);
      if ($lastAny && strtotime($lastAny . ' UTC') > $now - LD_PERSON_GAP_DAYS * 86400) continue;
    }
    $lang = isset(LD_NUDGE[$u['lang'] ?? '']) ? $u['lang'] : 'en'; $L = LD_NUDGE[$lang];
    $top = $list[0]; $why = trim((string) ($top['why'] ?? '')); $why = $why !== '' ? ld_in_lang($why, $lang) : $L['why'];
    if (!preg_match('/[.!?。؟]$/u', $why)) $why .= '.';
    [$t, $b] = count($list) > 1 ? $L['many'] : $L['one'];
    $fill = fn($s) => strtr($s, ['{1}' => (string) $u['first_name'], '{2}' => pathinfo((string) $top['name'], PATHINFO_FILENAME), '{3}' => $why, '{4}' => (string) count($list)]);
    notify($uid, 'reminder', $fill($t), $fill($b), '#/repository');
    foreach ($list as $f) q('INSERT INTO leader_doc_nudges (user_id,announcement_id,file_id,times,last_at) VALUES (?,?,?,1,?) ON DUPLICATE KEY UPDATE times=times+1, last_at=VALUES(last_at)', [$uid, (int) $f['ann_id'], (int) $f['file_id'], now()]);
    $n++;
  }
  if ($n) after_response(fn() => push_drain(60));
  return $n;
}
/** Files without a "why it matters" get the AI's draft (marked as the AI's), a few at a time. */
function ld_draft_due(int $limit): int {
  if (!ld_ai_on()) return 0; $n = 0;
  foreach (array_slice(array_filter(ld_files(), fn($f) => trim((string) ($f['why'] ?? '')) === ''), 0, $limit) as $f) {
    $w = ld_ai_draft((int) $f['ann_id'], (int) $f['file_id'], 'why'); if ($w === null) continue;
    $s = trim((string) ($f['summary'] ?? '')) === '' ? ld_ai_draft((int) $f['ann_id'], (int) $f['file_id'], 'summary') : null;
    ld_meta_set((int) $f['ann_id'], (int) $f['file_id'], ['why' => $w, 'why_by' => 'ai'] + ($s !== null ? ['summary' => $s, 'summary_at' => now()] : []), null); $n++;
  }
  return $n;
}

/* ------------------------------------------------------------------- HQ search -- */
function gs_like(string $w): string { return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w) . '%'; }
/** Every word must appear in one of the columns. */
function gs_where(array $cols, array $words, array &$p): string {
  $all = []; foreach ($words as $w) { $any = []; foreach ($cols as $c) { $any[] = "$c LIKE ?"; $p[] = gs_like($w); } $all[] = '(' . implode(' OR ', $any) . ')'; }
  return implode(' AND ', $all) ?: '1=0';
}
function gs_search(array $me, string $q): array {
  $words = array_slice(array_values(array_filter(preg_split('/\s+/u', trim($q)) ?: [], fn($x) => mb_strlen($x) >= 2)), 0, 6);
  if (!$words) return ['groups' => [], 'total' => 0];
  $areas = function_exists('hq_features_of') ? hq_features_of($me) : null; $can = fn(string $a) => $areas === null || in_array($a, $areas, true);
  $g = [];
  $p = []; $w = gs_where(["CONCAT(u.first_name,' ',u.last_name)", 'u.email', 'u.phone', 'u.member_no'], $words, $p);
  $g['people'] = ['label' => 'People', 'items' => array_map(function ($r) { $s = current_seat((int) $r['id']);
      return ['title' => trim($r['first_name'] . ' ' . $r['last_name']), 'sub' => trim(($s ? seat_title($s) . ' · ' : '') . $r['network'] . ' · ' . ($r['member_no'] ?: $r['role'])), 'url' => '#/members/' . $r['id']]; },
    rows("SELECT u.id, u.first_name, u.last_name, u.network, u.member_no, u.role FROM users u WHERE u.archived_at IS NULL AND $w ORDER BY u.last_seen_at IS NULL, u.first_name LIMIT 15", $p))];
  $p = []; $w = gs_where(['o.name'], $words, $p);
  $g['places'] = ['label' => 'Places', 'items' => array_map(fn($r) => ['title' => $r['name'], 'sub' => ucfirst(str_replace('_', ' ', (string) $r['level'])) . ' · ' . $r['country_code'], 'url' => '#/hq/world/' . $r['id']],
    rows("SELECT o.id, o.name, o.level, o.country_code FROM org_units o WHERE $w ORDER BY CHAR_LENGTH(o.name) LIMIT 8", $p))];
  if ($can('chapters')) { $p = []; $w = gs_where(['c.name', 'c.code', 'c.lga', 'c.community'], $words, $p);
    $g['chapters'] = ['label' => 'Chapters', 'items' => array_map(fn($r) => ['title' => $r['name'], 'sub' => trim($r['network'] . ' · ' . $r['code'] . ' · ' . $r['lga'], ' ·'), 'url' => '#/chapters'],
      rows("SELECT c.id, c.name, c.code, c.network, c.lga FROM chapters c WHERE $w LIMIT 8", $p))]; }
  if ($can('documents')) { $p = []; $w = gs_where(['d.name', 'd.context', 'd.owner_name', 'd.search_text'], $words, $p);
    $g['documents'] = ['label' => 'Documents', 'items' => array_map(function ($r) use ($words) { $snip = '';
        $pos = mb_stripos((string) $r['search_text'], $words[0]); if ($pos !== false) $snip = '… ' . mb_substr((string) $r['search_text'], max(0, $pos - 50), 140) . ' …';
        return ['title' => $r['name'], 'sub' => trim(($r['context'] ?: (DOCS_SECTIONS[$r['section']] ?? $r['section'])) . ' · ' . substr((string) $r['created_at'], 0, 10), ' ·'), 'snippet' => $snip, 'url' => '/api/hq/documents/items/' . $r['id'] . '/file', 'external' => true]; },
      rows("SELECT d.id, d.name, d.context, d.section, d.created_at, d.search_text FROM docs_items d WHERE $w ORDER BY d.created_at DESC LIMIT 10", $p))]; }
  if ($can('communications')) { $p = []; $w = gs_where(['a.title', 'a.body'], $words, $p);
    $g['messages'] = ['label' => 'Messages to the networks', 'items' => array_map(fn($r) => ['title' => $r['title'], 'sub' => ($r['audience_network'] ?: 'Both networks') . ' · ' . substr((string) $r['created_at'], 0, 10), 'url' => '#/announcements'],
      rows("SELECT a.id, a.title, a.audience_network, a.created_at FROM announcements a WHERE $w ORDER BY a.created_at DESC LIMIT 8", $p))]; }
  if ($can('tasks')) { $p = []; $w = gs_where(['t.title', 't.details'], $words, $p);
    $g['tasks'] = ['label' => 'Tasks', 'items' => array_map(fn($r) => ['title' => $r['title'], 'sub' => ucfirst(str_replace('_', ' ', (string) $r['status'])) . ($r['due_on'] ? ' · due ' . $r['due_on'] : ''), 'url' => '#/tasks/' . $r['id']],
      rows("SELECT t.id, t.title, t.status, t.due_on FROM tasks t WHERE t.parent_id IS NULL AND $w ORDER BY t.created_at DESC LIMIT 8", $p))];
    $p = []; $w = gs_where(['m.title', 'm.agenda', 'm.minutes'], $words, $p);
    $g['meetings'] = ['label' => 'Meetings', 'items' => array_map(fn($r) => ['title' => $r['title'], 'sub' => substr((string) $r['starts_at'], 0, 16) . ' · ' . $r['status'], 'url' => '#/meetings/' . $r['id']],
      rows("SELECT m.id, m.title, m.starts_at, m.status FROM meetings m WHERE $w ORDER BY m.starts_at DESC LIMIT 8", $p))]; }
  // the pages of WDOS itself, so "staff" or "report" also opens the right page
  $pages = function_exists('as_pages') ? as_pages($me) : [];
  $hit = []; foreach ($pages as $href => $label) { $label = (string) $label; $href = (string) $href; if ($label === '' || $href === '') continue;
    $ok = true; foreach ($words as $wd) if (mb_stripos($label, $wd) === false) { $ok = false; break; } if ($ok) $hit[] = ['title' => $label, 'sub' => 'Page in WDOS', 'url' => $href]; }
  $g['pages'] = ['label' => 'Pages', 'items' => array_slice($hit, 0, 6)];
  $g = array_filter($g, fn($x) => $x['items']);
  return ['groups' => array_map(fn($k, $v) => ['key' => $k] + $v, array_keys($g), array_values($g)), 'total' => array_sum(array_map(fn($x) => count($x['items']), $g))];
}

/* ------------------------------------------------------------ staff activity log -- */
const SA_AREAS = [      // the first part of the address => what the staff member was working on
  '#^/hq/staff#' => 'Staff logins', '#^/hq/members|^/members#' => 'Members', '#^/announcements|^/hq/announcements#' => 'Messages to the networks', '#^/hq/leader-docs#' => 'Documents sent to leaders',
  '#^/hq/documents#' => 'Documents archive', '#^/tasks|^/hq/task#' => 'Tasks', '#^/meetings|^/meet-requests#' => 'Meetings', '#^/reporting|^/reports#' => 'Reports', '#^/chapters|^/zones|^/clusters|^/hq/placement#' => 'Chapters',
  '#^/hq/activations|^/activation|^/referrals#' => 'Referrals and activation', '#^/leadmap|^/structure|^/hq/world|^/hq/seat#' => 'Leadership structure', '#^/hq/envoys|^/envoy#' => 'Envoys',
  '#^/messages|^/dm#' => 'Direct messages', '#^/cases#' => 'Cases', '#^/policy|^/hq/rules|^/rules#' => 'System rules', '#^/hq/ai|^/ai#' => 'AI', '#^/cohorts|^/hq/cohort#' => 'Institute cohorts',
  '#^/hq/onboarding|^/onboarding#' => 'Onboarding', '#^/hq/letters|^/letters#' => 'Letters', '#^/library#' => 'Library', '#^/rooms#' => 'Leadership chats', '#^/hq/#' => 'HQ dashboard',
];
const SA_SKIP = '#^/(notifications|me(/|$)|pulse|presence|push|assistant|ai/ask|announcements/seen|announcements/\d+/files|uploads/part|auth/|calls/|gcalls/|tts|onboarding/[a-z_]+$)#';
function sa_what(string $method, string $path): string {
  $area = 'WDOS'; foreach (SA_AREAS as $rx => $label) if (preg_match($rx, $path)) { $area = $label; break; }
  $verb = preg_match('#/(delete|remove|revoke)(/|$)#', $path) ? 'Deleted or removed' : (preg_match('#/(approve|decide|accept|confirm)(/|$)#', $path) ? 'Decided' : (preg_match('#/(send|invite|remind|resend|notify)#', $path) ? 'Sent' : 'Changed'));
  return $verb . ' · ' . $area;
}
/** Called once per request, before the routes: an HQ login's change is written down when the answer goes out. */
function staff_audit_begin(string $method, string $path): void {
  if ($method === 'GET' || $method === 'HEAD' || preg_match(SA_SKIP, $path)) return;
  try { $u = current_user(); } catch (Throwable $e) { return; }
  if (!$u || !is_hq($u)) return;
  $uid = (int) $u['id']; $ip = mb_substr((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
  register_shutdown_function(function () use ($uid, $method, $path, $ip) {
    try { q('INSERT INTO staff_audit (actor_id,method,path,what,status,ip,created_at) VALUES (?,?,?,?,?,?,?)', [$uid, $method, mb_substr($path, 0, 255), sa_what($method, $path), (int) (http_response_code() ?: 200), $ip, now()]); }
    catch (Throwable $e) { /* before migration 069 */ }
  });
}
/** What HQ staff did: the changes recorded here, and the named actions WDOS keeps (opened a document, appointed someone …). */
function sa_list(array $me, array $f): array {
  $super = ($me['role'] ?? '') === 'super_admin';
  $actor = $super ? (int) ($f['actor'] ?? 0) : (int) $me['id'];
  $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['from'] ?? '')) ? $f['from'] . ' 00:00:00' : gmdate('Y-m-d 00:00:00', time() - 30 * 86400);
  $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['to'] ?? '')) ? $f['to'] . ' 23:59:59' : gmdate('Y-m-d 23:59:59');
  $q = trim((string) ($f['q'] ?? ''));
  $p = [$from, $to]; $w = "a.created_at BETWEEN ? AND ? AND u.role IN ('hq_admin','super_admin')";
  if ($actor) { $w .= ' AND a.actor_id=?'; $p[] = $actor; }
  $p2 = $p; $w2 = $w;
  if ($q !== '') { $w .= ' AND (a.what LIKE ? OR a.path LIKE ?)'; array_push($p, gs_like($q), gs_like($q)); $w2 .= ' AND (a.action LIKE ? OR a.detail LIKE ? OR CONCAT(s.first_name,\' \',s.last_name) LIKE ?)'; array_push($p2, gs_like($q), gs_like($q), gs_like($q)); }
  $a = rows("SELECT a.created_at at, a.actor_id, CONCAT(u.first_name,' ',u.last_name) who, a.what, a.path detail, a.status, '' subject FROM staff_audit a JOIN users u ON u.id=a.actor_id WHERE $w ORDER BY a.id DESC LIMIT 400", $p);
  $b = rows("SELECT a.created_at at, a.actor_id, CONCAT(u.first_name,' ',u.last_name) who, a.action what, a.detail, 200 status, TRIM(CONCAT(COALESCE(s.first_name,''),' ',COALESCE(s.last_name,''))) subject FROM activity_log a JOIN users u ON u.id=a.actor_id LEFT JOIN users s ON s.id=a.subject_id WHERE $w2 ORDER BY a.id DESC LIMIT 400", $p2);
  foreach ($b as &$r) $r['what'] = ucfirst(str_replace('_', ' ', (string) $r['what'])); unset($r);
  $all = array_merge($a, $b); usort($all, fn($x, $y) => strcmp((string) $y['at'], (string) $x['at']));
  $staff = $super ? array_map(fn($s) => ['id' => (int) $s['id'], 'name' => trim($s['first_name'] . ' ' . $s['last_name'])], rows("SELECT id, first_name, last_name FROM users WHERE role IN ('hq_admin','super_admin') ORDER BY first_name")) : [];
  $by = []; foreach ($all as $r) $by[$r['who']] = ($by[$r['who']] ?? 0) + 1; arsort($by);
  return ['items' => array_slice($all, 0, 500), 'total' => count($all), 'staff' => $staff, 'by_staff' => $by, 'can_see_all' => $super, 'from' => substr($from, 0, 10), 'to' => substr($to, 0, 10)];
}

/* ------------------------------------------------------------- notifications -- */
const NOTE_QUIET_KINDS = ['reminder', 'announcement', 'task', 'report', 'vacancy', 'activation', 'appointment', 'inspiration', 'birthday', 'cohort', 'drive'];
const NOTE_COMMON_STARTS = ['new', 'your', 'you', 'please', 'a', 'an', 'the', 'reminder', 'received', 'pending', 'report', 'reports', 'task', 'tasks', 'meeting', 'meetings',
  'message', 'messages', 'evidence', 'welcome', 'time', 'today', 'tomorrow', 'it', 'there', 'this', 'check', 'finish', 'start', 'open', 'read', 'join', 'invited', 'congratulations', 'happy',
  'vous', 'votre', 'vos', 'nous', 'ce', 'cette', 'des', 'nouveau', 'nouvelle', 'rappel', 'bienvenue', 'merci', 'un', 'une', 'le', 'la', 'les', 'félicitations',
  'você', 'está', 'o', 'os', 'as', 'novo', 'nova', 'sua', 'seu', 'lembrete', 'bem-vinda', 'um', 'uma', 'parabéns',
  'kazi', 'mkutano', 'ujumbe', 'karibu', 'hongera', 'ukumbusho'];
/** She is called by her name: "Amina, your task is due" (in Arabic with the Arabic comma). HQ notices stay as they are. */
function note_personal(int $userId, string $title, string $kind): string {
  static $who = [];
  $who[$userId] ??= row('SELECT first_name, role, lang FROM users WHERE id=?', [$userId]) ?: [];
  $u = $who[$userId]; $first = trim((string) ($u['first_name'] ?? ''));
  if ($first === '' || in_array($u['role'] ?? '', ['hq_admin', 'super_admin'], true) || in_array($kind, ['call', 'account'], true)) return $title;
  if (mb_stripos($title, $first) !== false) return $title;
  // "New task" becomes "new task", but a name or a title such as "Goodcand Cand …" or "WDOS …" keeps its capital letter
  $w = mb_strtolower((string) preg_replace('/[^\p{L}\-\']+.*$/u', '', $title));
  $rest = in_array($w, NOTE_COMMON_STARTS, true) ? mb_strtolower(mb_substr($title, 0, 1)) . mb_substr($title, 1) : $title;
  return $first . (($u['lang'] ?? '') === 'ar' ? '، ' : ', ') . $rest;
}
/** When a phone notice that can wait would reach her at night (her time zone), it waits for 7 in her morning. */
function note_send_after(int $userId, string $kind): ?string {
  if (!in_array($kind, NOTE_QUIET_KINDS, true)) return null;
  $tz = (string) (val('SELECT tz FROM users WHERE id=?', [$userId]) ?? '');
  try { $z = new DateTimeZone($tz !== '' ? $tz : 'Africa/Lagos'); $now = new DateTime('now', $z); } catch (Throwable $e) { return null; }
  $h = (int) $now->format('G'); if ($h >= 7 && $h < 21) return null;
  $at = (clone $now)->setTime(7, 0); if ($h >= 21) $at->modify('+1 day');
  return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}
