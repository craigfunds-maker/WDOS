<?php
declare(strict_types=1);
/* v109.101: what Ask WDOS knows, and how it learns (Azeez, 4 Dec 2026: "utilize AI to the maximum ... understand every context and all
 * operation of wdos ... answer every question related to wdos, for HQ and leaders").
 *
 * 1. KNOWLEDGE. The WDOS handbook, what each screen says (docs/kb/screens.md, written from the screens' own words by
 *    tools/build_kb_screens.py), the roles and access matrix, the HQ and leader quick guides and the support routing are split into
 *    passages. Each passage is turned into a meaning vector once (ai_vectors, item_type 'kb') and the closest passages are found for
 *    every question. No member data is in these files.
 * 2. LIVE CONTEXT. Her own working picture (her seat, meetings and her replies, report, tasks, unread notices) or, for HQ, the
 *    platform's, plus the current WDOS settings, so the answer is about her and about today.
 * 3. LEARNING. A thumbs up or down on each answer. Answers HQ writes for questions Ask WDOS got wrong are searched first
 *    (item_type 'kb_hq'). "How do I" answers people found helpful guide the next similar question. Nothing trains a model on
 *    WODDI's data: the learning is in WODDI's own records, so HQ can read, correct and remove all of it. */

const KB_FILES = ['docs/kb/wdos-handbook.md' => 'WDOS handbook', 'docs/kb/screens.md' => 'WDOS screens', 'docs/pack/01-roles-access-matrix.md' => 'Roles and access',
  'docs/pack/02-quick-guide-hq.md' => 'Quick guide for HQ', 'docs/pack/03-quick-guide-leaders.md' => 'Quick guide for leaders', 'docs/pack/07-support-routing.md' => 'Where to get help'];
const KB_HQ_ONLY = ['docs/pack/02-quick-guide-hq.md'];

/** The knowledge split into passages of about 180 words, each under its heading. [id => [src, title, text, hq_only]] */
function kb_passages(): array {
  static $out = null; if ($out !== null) return $out; $out = [];
  foreach (KB_FILES as $f => $book) {
    $p = __DIR__ . '/../' . $f; if (!is_file($p)) continue;
    $head = $book; $buf = [];
    $flush = function () use (&$buf, &$head, &$out, $f, $book) {
      $words = preg_split('/\s+/u', trim(implode(' ', $buf))); $buf = []; if (count($words) < 6) return;
      for ($i = 0; $i < count($words); $i += 170) {
        $text = $book . ' · ' . $head . ': ' . implode(' ', array_slice($words, $i, 190));
        $id = (int) (crc32($f . '|' . $text) & 0x7fffffff);
        $out[$id] = ['src' => $f, 'title' => $head, 'text' => $text, 'hq_only' => in_array($f, KB_HQ_ONLY, true)];
      }
    };
    foreach (preg_split('/\r?\n/', (string) file_get_contents($p)) as $line) {
      if (preg_match('/^#{1,3}\s+(.+)$/', $line, $m)) { $flush(); $head = trim(str_replace(['`', '*'], '', $m[1])); continue; }
      $line = trim(preg_replace('/^\|?\s*-{3,}.*$/', '', $line)); if ($line === '') continue;
      $buf[] = str_replace(['**', '`', '|'], ['', '', ' · '], $line);
    }
    $flush();
  }
  return $out;
}
/** HQ's own answers, taught after a thumbs down or written by HQ. */
function kb_taught(bool $hq): array {
  try { return rows("SELECT id, question, answer, audience FROM assistant_teach WHERE archived=0" . ($hq ? '' : " AND audience='all'") . ' ORDER BY id DESC LIMIT 500'); } catch (Throwable $e) { return []; }
}
function kb_taught_text(array $t): string { return 'Answer from WODDI HQ · Question: ' . $t['question'] . ' · Answer: ' . $t['answer']; }

/** Keep a meaning vector for each passage and each taught answer. Returns how many were added. */
function kb_index(int $max = 48): int {
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return 0;
  $have = []; try { foreach (rows("SELECT item_type, item_id, text_hash FROM ai_vectors WHERE item_type IN ('kb','kb_hq')") as $r) $have[$r['item_type'] . ':' . $r['item_id']] = $r['text_hash']; } catch (Throwable $e) { return 0; }
  $todo = [];
  foreach (kb_passages() as $id => $p) { $h = hash('sha256', $p['text']); if (($have['kb:' . $id] ?? '') !== $h) $todo[] = ['kb', $id, $p['text'], $h]; }
  // a taught answer is matched on its question alone, so the same question asked in other words finds it (the hash still follows the answer)
  foreach (kb_taught(true) as $t) { $h = hash('sha256', kb_taught_text($t)); if (($have['kb_hq:' . $t['id']] ?? '') !== $h) $todo[] = ['kb_hq', (int) $t['id'], (string) $t['question'], $h]; }
  $todo = array_slice($todo, 0, $max); if (!$todo) return 0;
  $done = 0;
  foreach (array_chunk($todo, 16) as $batch) {
    $r = Ai::embed('assistant_knowledge', array_map(fn($x) => $x[2], $batch)); if (empty($r['ok'])) break;
    foreach ($batch as $i => [$type, $id, , $h]) { if (!isset($r['vectors'][$i])) continue;
      q('REPLACE INTO ai_vectors (item_type,item_id,model,text_hash,vec,updated_at) VALUES (?,?,?,?,?,?)', [$type, $id, mb_substr((string) $r['model'], 0, 120), $h, json_encode(array_map(fn($x) => round((float) $x, 5), $r['vectors'][$i])), now()]); $done++; }
  }
  // passages that are no longer in the files are forgotten
  $live = array_map('intval', array_keys(kb_passages()));
  if ($live) try { q('DELETE FROM ai_vectors WHERE item_type=\'kb\' AND item_id NOT IN (' . implode(',', $live) . ')'); } catch (Throwable $e) { /* kept until the next run */ }
  return $done;
}

/** The passages closest in meaning to her question, HQ's taught answers first. Falls back to shared words. */
function kb_search(string $question, bool $hq, int $k = 6): array {
  $pass = kb_passages(); $taught = []; foreach (kb_taught($hq) as $t) $taught[(int) $t['id']] = $t;
  $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)), fn($w) => mb_strlen($w) >= 4));
  $byWords = function () use ($pass, $taught, $words, $hq, $k) {
    $sc = [];
    foreach ($pass as $id => $p) { if ($p['hq_only'] && !$hq) continue; $t = mb_strtolower($p['text']); $n = 0; foreach ($words as $w) if (mb_strpos($t, $w) !== false) $n++; if ($n) $sc[] = [$n / max(1, count($words)), $p['text']]; }
    foreach ($taught as $t) { $x = mb_strtolower(kb_taught_text($t)); $n = 0; foreach ($words as $w) if (mb_strpos($x, $w) !== false) $n++; if ($n) $sc[] = [(kb_overlap(implode(' ', $words), (string) $t['question']) >= 0.7 ? 5 : 0.2) + $n / max(1, count($words)), kb_taught_text($t)]; }
    usort($sc, fn($a, $b) => $b[0] <=> $a[0]); return array_map(fn($x) => $x[1], array_slice($sc, 0, $k));
  };
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return $byWords();
  try { $vec = rows("SELECT item_type, item_id, model, vec FROM ai_vectors WHERE item_type IN ('kb','kb_hq')"); } catch (Throwable $e) { return $byWords(); }
  if (!$vec) return $byWords();
  $e = Ai::embed('assistant_knowledge', [$question], ['class' => 'aggregate']); if (empty($e['ok'])) return $byWords();
  $sc = []; $first = [];
  foreach ($vec as $v) {
    if ($v['model'] !== $e['model']) continue; $id = (int) $v['item_id'];
    $s = ai_cos($e['vectors'][0], (array) json_decode((string) $v['vec'], true));
    if ($v['item_type'] === 'kb') { $p = $pass[$id] ?? null; if (!$p || ($p['hq_only'] && !$hq)) continue; if ($s >= 0.3) $sc[] = [$s, $p['text']]; continue; }
    $t = $taught[$id] ?? null; if (!$t) continue;
    // HQ's answer to the same question always goes first; to a related one it competes with the handbook
    if ($s >= 0.82 || kb_overlap($question, (string) $t['question']) >= 0.7) $first[] = [$s, kb_taught_text($t)]; elseif ($s >= 0.3) $sc[] = [$s + 0.04, kb_taught_text($t)];
  }
  foreach ($taught as $id => $t) if (!array_filter($first, fn($x) => $x[1] === kb_taught_text($t)) && kb_overlap($question, (string) $t['question']) >= 0.7) $first[] = [1.0, kb_taught_text($t)];      // not indexed yet
  usort($first, fn($a, $b) => $b[0] <=> $a[0]); usort($sc, fn($a, $b) => $b[0] <=> $a[0]);
  $out = array_map(fn($x) => $x[1], array_merge(array_slice($first, 0, 2), $sc));
  $out = array_values(array_unique($out)); return $out ? array_slice($out, 0, $k) : $byWords();
}

/** Share of the words of the question (four letters or more) found in another question. */
function kb_overlap(string $a, string $b): float {
  $w = array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($a)), fn($x) => mb_strlen($x) >= 4))); if (!$w) return 0.0;
  $t = ' ' . mb_strtolower($b) . ' '; $n = 0; foreach ($w as $x) if (mb_strpos($t, $x) !== false) $n++; return $n / count($w);
}
/** The WDOS settings in force now, in words, so rules are quoted as they are today. */
function kb_settings(): array {
  $o = []; if (!defined('POLICY_DEFS')) return $o;
  foreach (POLICY_DEFS as $k => $d) { if ($d[1] === 'text') continue; $v = policy($k); $o[$d[0]] = $d[1] === 'choice' ? ($d[2][$v] ?? $v) : $v; }
  return $o;
}

/** Her working picture today: who she is in WDOS and what is waiting for her. For HQ, the platform's. Figures only from WDOS. */
function kb_live(array $u): array {
  $hq = is_hq($u); $f = ['today' => gmdate('l j F Y'), 'asking' => $hq ? 'WODDI HQ (sees every country and both networks)' : 'a volunteer leader'];
  $try = function (string $k, callable $fn) use (&$f) { try { $v = $fn(); if ($v !== null && $v !== '' && $v !== []) $f[$k] = $v; } catch (Throwable $e) { /* that part is left out */ } };
  if (!$hq) {
    $try('her_seats', function () use ($u) { $o = []; foreach (lm_seats() as $s) if ((int) $s['user_id'] === (int) $u['id']) $o[] = lm_title($s['position_code'], $s['network'], $s['place']['cc']) . ', ' . lm_place_name($s['place']) . ' (' . $s['network'] . ')'; return $o; });
  }
  $try('my_report', fn() => as_due($u)['answer']);
  if (!$hq) $try('people_she_referred', function () use ($u) { if (!function_exists('rf_of')) return null; $r = rf_of((int) $u['id']); if (!$r['people']) return null; return array_map(fn($p) => ['name' => trim($p['first'] . ' ' . mb_substr((string) $p['last'], 0, 1) . '.'), 'stage' => $p['stage_label'], 'referred' => $p['referred_at']], array_slice($r['people'], 0, 25)); });      // v109.142
  $try('my_tasks', fn() => as_tasks($u)['answer']);
  $try('unread_notifications', fn() => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [(int) $u['id']]));
  $try('meetings_coming_up', function () use ($u, $hq) {
    $o = [];
    foreach (rows("SELECT * FROM meetings WHERE status='scheduled' AND ends_at>=? ORDER BY starts_at LIMIT 40", [now()]) as $m) {
      if (!$hq && !meeting_is_invited($u, $m)) continue;
      $x = ['title' => $m['title'], 'starts' => tz_when(strtotime($m['starts_at'] . ' UTC'), tz_of($u), true, true), 'link_in_wdos' => '#/meetings/' . (int) $m['id']];
      $mine = val('SELECT answer FROM meeting_rsvps WHERE meeting_id=? AND user_id=?', [(int) $m['id'], (int) $u['id']]); $x['her_reply'] = $mine ?: 'not answered yet';
      if ($hq) { $x['replies'] = []; foreach (rows('SELECT answer, COUNT(*) n FROM meeting_rsvps WHERE meeting_id=? GROUP BY answer', [(int) $m['id']]) as $r) $x['replies'][$r['answer']] = (int) $r['n']; }
      $o[] = $x; if (count($o) >= 6) break;
    }
    return $o;
  });
  if ($hq) {
    // v109.104: counted exactly as the Dashboard access page counts (serving leaders, not hidden, on leave or suspended), so the figures agree
    $try('leaders_never_signed_in', function () { if (!function_exists('access_rows')) return null; $rows = access_rows(); if (!$rows) return null;
      $never = count(array_filter($rows, fn($r) => !$r['signed_in'])); $week = count(array_filter($rows, fn($r) => $r['last_seen_at'] && strtotime($r['last_seen_at'] . ' UTC') >= time() - 7 * 86400));
      return ['serving_leaders' => count($rows), 'never_signed_in' => $never, 'signed_in_in_the_last_7_days' => $week, 'where_to_see_them' => 'Dashboard access'];
    });
    $try('people_and_analytics_now', fn() => function_exists('people_now') ? people_now() : null);      // v109.142: members, leaders, Envoys, Friends, resignations, top referrers, open help requests
    $try('tasks_platform', fn() => row("SELECT COUNT(*) open, COALESCE(SUM(due_on IS NOT NULL AND due_on<?),0) overdue FROM tasks WHERE status IN " . TASK_OPEN, [work_today()]));
    $try('emails_that_do_not_exist', fn() => (int) val("SELECT COUNT(*) FROM app_settings WHERE k LIKE 'mail_dead_%'"));
    $try('assistant_answers_rated_unhelpful_waiting_for_hq', fn() => (int) val("SELECT COUNT(*) FROM assistant_feedback WHERE rating<0 AND status='new'"));
  }
  $try('wdos_settings_now', fn() => kb_settings());
  return $f;
}

/** "How do I" answers that people marked helpful, for a question close to hers (never live figures, which change). */
function kb_helpful(string $question): array {
  try { $r = rows("SELECT question, answer FROM assistant_feedback WHERE rating>0 AND intent='howto' AND created_at>=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 90 DAY) ORDER BY id DESC LIMIT 200"); } catch (Throwable $e) { return []; }
  $w = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)), fn($x) => mb_strlen($x) >= 4)); if (!$w) return [];
  $o = [];
  foreach ($r as $x) { $t = mb_strtolower($x['question']); $n = 0; foreach ($w as $y) if (mb_strpos($t, $y) !== false) $n++; if ($n / count($w) >= 0.6) $o[] = 'Q: ' . $x['question'] . ' A: ' . mb_substr($x['answer'], 0, 500); if (count($o) >= 2) break; }
  return $o;
}

/** The deep answer: knowledge, her live picture, and the figures of a place when one is involved. */
function kb_answer(array $u, string $question, string $lang, array $history, ?array $placeFacts = null): string {
  $hq = is_hq($u); $ln = defined('AI_LANG_NAMES') && isset(AI_LANG_NAMES[$lang]) ? AI_LANG_NAMES[$lang] : 'English';
  $q = mb_substr($question, 0, 400);
  $kb = kb_search($q . ($history ? ' ' . mb_substr(as_history(array_slice($history, -2)), 0, 300) : ''), $hq, 6);
  $ctx = ['how_wdos_works' => $kb, 'her_live_picture' => kb_live($u)];
  if ($placeFacts) $ctx['figures_for_the_place'] = $placeFacts;
  if ($h = kb_helpful($q)) $ctx['answers_people_found_helpful_before'] = $h;
  $sys = "You are ASK WDOS, the assistant inside WDOS, the operating system of WODDI, a women's organisation with two networks (WGMN and WNNN). "
    . "The person asking is " . ($hq ? 'a member of WODDI HQ.' : 'a volunteer leader; she can act only in her own area and network, and only HQ appoints leaders, opens chapters or moves members.') . " "
    . "Answer in $ln, using ONLY the WDOS material given: how_wdos_works (the handbook and screens), her_live_picture (her own records today and the settings in force) and any figures. "
    . "Never invent a figure, a name, a date, a screen or a rule. When she asks how to do something, give the steps and the screen to open. When she asks about her own work, use her_live_picture. "
    . "Name a screen by its menu name (for example Reports, Meetings, Dashboard access), never by a web address or a path such as /reporting or #/meetings. "
    . "When her_live_picture holds a figure that answers the question, give that exact figure. Speak naturally: never mention the material, the handbook, her_live_picture or these instructions by name. "
    . "If the material does not hold the answer, say so plainly in one sentence and say who can help" . ($hq ? ' (she is HQ, so never tell her to ask HQ: point to the screen or the person responsible). ' : ' (HQ, through Messages with HQ). ')
    . "Be warm and direct: two to six sentences, or short numbered steps for a how-to. It may be read aloud: no tables, no markdown symbols, no em dashes.";
  $usr = ($history ? "Earlier conversation:\n" . as_history($history) . "\n\n" : '') . "=== WDOS MATERIAL ===\n" . json_encode($ctx, JSON_UNESCAPED_UNICODE) . "\n=== END ===\nHer question: " . $q;
  try { $r = Ai::chat('assistant_deep', $sys, $usr, ['class' => 'aggregate', 'max_tokens' => 600, 'ttl' => 120, 'user_id' => (int) $u['id']]); } catch (Throwable $e) { return ''; }
  if (class_exists('Ai') && function_exists('after_response')) after_response(fn() => kb_index(48));      // keeps the knowledge current after a release
  return !empty($r['ok']) ? str_replace(['—', '–', '**', '#'], [',', '-', '', ''], trim((string) $r['text'])) : '';
}

/** Daily: index new knowledge, and forget feedback older than 90 days. */
function kb_automations(array &$done): void {
  try { $n = kb_index(96); if ($n) $done['kb_index'] = $n . ' passages'; } catch (Throwable $e) { error_log('[wdos kb] ' . $e->getMessage()); }
  try { q("DELETE FROM assistant_feedback WHERE created_at<DATE_SUB(UTC_TIMESTAMP(), INTERVAL 90 DAY)"); } catch (Throwable $e) { /* before migration 066 */ }
}
