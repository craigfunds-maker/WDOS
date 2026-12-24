<?php
declare(strict_types=1);
/* v109.124: polls and a form on an announcement (with or without a video, or alone), the message and them translated into the
 * languages of the people it reaches, and what one person sees of an announcement in her own language. */

const ANN_Q_TYPES = ['text' => 'Short answer', 'long' => 'Long answer', 'choice' => 'One choice', 'multi' => 'Several choices', 'yesno' => 'Yes or no', 'number' => 'A number', 'date' => 'A date', 'rows' => 'A table (several rows)', 'referral' => 'Referrals (yes or no, with her invitation link)'];

/** Polls from the request, checked. */
function ann_polls_in(array $raw): array {
  $out = [];
  foreach (array_slice($raw, 0, 5) as $p) {
    if (!is_array($p)) continue; $q = mb_substr(trim((string) ($p['question'] ?? '')), 0, 400);
    $opts = array_values(array_filter(array_map(fn($o) => mb_substr(trim((string) $o), 0, 120), array_slice((array) ($p['options'] ?? []), 0, 12)), fn($o) => $o !== ''));
    if ($q === '' && !$opts) continue;
    if (mb_strlen($q) < 3) fail(422, 'Write the question of the poll.', 'poll');
    if (count($opts) < 2) fail(422, 'Give at least two answers for the poll.', 'poll');
    $out[] = ['question' => $q, 'options' => $opts, 'multi' => !empty($p['multi']) ? 1 : 0, 'show_results' => array_key_exists('show_results', $p) && !$p['show_results'] ? 0 : 1];
  }
  return $out;
}
/** A form from the request, checked: up to 30 questions. */
function ann_form_in($raw): ?array {
  if (!is_array($raw)) return null; $qs = [];
  foreach (array_slice((array) ($raw['questions'] ?? []), 0, 30) as $i => $q) {
    if (!is_array($q)) continue; $label = mb_substr(trim((string) ($q['label'] ?? '')), 0, 300); if ($label === '') continue;
    $type = isset(ANN_Q_TYPES[$q['type'] ?? '']) ? $q['type'] : 'text';
    $opts = in_array($type, ['choice', 'multi'], true) ? array_values(array_filter(array_map(fn($o) => mb_substr(trim((string) $o), 0, 120), array_slice((array) ($q['options'] ?? []), 0, 12)), fn($o) => $o !== '')) : [];
    // v109.127: an answer ending with " !" needs HQ's attention (an exception in the report); the mark itself is not shown
    $flag = []; foreach ($opts as $k => $o) if (preg_match('/\s!$/u', $o)) { $flag[] = $k; $opts[$k] = rtrim(mb_substr($o, 0, -1)); }
    foreach ((array) ($q['flag'] ?? []) as $k) if (isset($opts[(int) $k])) $flag[] = (int) $k;
    if (in_array($type, ['choice', 'multi'], true) && count($opts) < 2) fail(422, 'Give at least two choices for "' . mb_substr($label, 0, 60) . '".', 'form');
    $x = ['id' => 'q' . ($i + 1), 'label' => $label, 'type' => $type, 'options' => $opts, 'required' => !empty($q['required'])];
    if ($flag) $x['flag'] = array_values(array_unique($flag));
    if (!empty($q['flag_any']) && in_array($type, ['text', 'long', 'number', 'rows'], true)) $x['flag_any'] = true;
    $help = mb_substr(trim((string) ($q['help'] ?? '')), 0, 400); if ($help !== '') $x['help'] = $help;
    if ($type === 'rows') {      // columns: "Location", or "Status: Vacant | Inactive" for a choice column
      $cols = [];
      foreach (array_slice((array) ($q['columns'] ?? []), 0, 6) as $c) {
        if (is_array($c)) { $cl = mb_substr(trim((string) ($c['label'] ?? '')), 0, 80); $co = array_values(array_filter(array_map(fn($o) => mb_substr(trim((string) $o), 0, 60), (array) ($c['options'] ?? [])), fn($o) => $o !== '')); }
        else { $parts = explode(':', (string) $c, 2); $cl = mb_substr(trim($parts[0]), 0, 80); $co = isset($parts[1]) ? array_values(array_filter(array_map(fn($o) => mb_substr(trim($o), 0, 60), explode('|', $parts[1])), fn($o) => $o !== '')) : []; }
        if ($cl !== '') $cols[] = ['label' => $cl, 'options' => count($co) >= 2 ? $co : []];
      }
      if (!$cols) fail(422, 'Give the columns of the table for "' . mb_substr($label, 0, 60) . '".', 'form');
      $x['columns'] = $cols; $none = mb_substr(trim((string) ($q['none_label'] ?? '')), 0, 120); if ($none !== '') $x['none_label'] = $none;
    }
    $qs[] = $x;
  }
  $title = mb_substr(trim((string) ($raw['title'] ?? '')), 0, 190);
  if (!$qs) { if ($title !== '') fail(422, 'Add at least one question to the form.', 'form'); return null; }
  return ['title' => $title !== '' ? $title : 'Form', 'intro' => mb_substr(trim((string) ($raw['intro'] ?? '')), 0, 2000), 'questions' => $qs, 'ack' => mb_substr(trim((string) ($raw['ack'] ?? '')), 0, 1500)];
}
/** Attach the video, polls and form HQ prepared to a new announcement. */
function ann_save_items(int $annId, array $me, ?array $video, array $polls, ?array $form): void {
  if ($video) {
    $v = row('SELECT * FROM ann_videos WHERE id=?', [(int) $video['id']]);
    if (!$v || $v['status'] !== 'ready') fail(422, 'The video has not finished uploading. Wait for it, or remove it.', 'video');
    if ($v['announcement_id'] !== null && (int) $v['announcement_id'] !== $annId) fail(422, 'That video is already on another message. Upload it again.', 'video');
    q('UPDATE ann_videos SET announcement_id=?, title=COALESCE(NULLIF(?,\'\'), title) WHERE id=?', [$annId, mb_substr(trim((string) ($video['title'] ?? '')), 0, 190), (int) $v['id']]);
  }
  foreach ($polls as $p) q('INSERT INTO ann_polls (announcement_id,question,options,multi,show_results,created_by,created_at) VALUES (?,?,?,?,?,?,?)', [$annId, $p['question'], json_encode($p['options'], JSON_UNESCAPED_UNICODE), $p['multi'], $p['show_results'], (int) $me['id'], now()]);
  if ($form) { $fid = ins('INSERT INTO ann_forms (announcement_id,title,intro,questions,created_by,created_at) VALUES (?,?,?,?,?,?)', [$annId, $form['title'], $form['intro'], json_encode($form['questions'], JSON_UNESCAPED_UNICODE), (int) $me['id'], now()]);
    if (($form['ack'] ?? '') !== '') { try { q('UPDATE ann_forms SET ack_text=? WHERE id=?', [$form['ack'], $fid]); } catch (PDOException $e) { /* before migration 075 */ } } }
}

/* ---- translation ---- */
/** Translate a message (and its polls and form) into one language with AI. Null when it could not be done. */
function ann_ai_translate(string $lang, array $src): ?array {
  if (!class_exists('Ai') || !Ai::enabled() || !isset(AI_LANG_NAMES[$lang])) return null;
  $r = Ai::chat('announcement_tr', 'You translate a message that WODDI HQ sends to the volunteer leaders and members of its networks (WODDI is a women\'s development organisation; WGMN and WNNN are its networks; WDOS is its platform) from English into '
    . AI_LANG_NAMES[$lang] . '. You get JSON. Answer with JSON of exactly the same shape and keys, every text value translated. Keep names of people and places, WODDI, WGMN, WNNN, WDOS, dates, numbers and links as they are. '
    . 'Translate faithfully and warmly, in plain words a rural reader understands. Add nothing, leave nothing out.', json_encode($src, JSON_UNESCAPED_UNICODE), ['class' => 'broadcast', 'max_tokens' => 3500, 'timeout' => 90, 'ttl' => 30 * 86400]);
  if (!($r['ok'] ?? false) || !preg_match('/\{.*\}/s', (string) $r['text'], $m)) return null;
  $j = json_decode($m[0], true); if (!is_array($j) || trim((string) ($j['title'] ?? '')) === '') return null;
  return $j;
}
function ann_tr_source(string $title, string $body, array $polls, ?array $form): array {
  $s = ['title' => $title, 'body' => $body];
  if ($polls) $s['polls'] = array_map(fn($p) => ['question' => $p['question'], 'options' => $p['options']], $polls);
  if ($form) $s['form'] = ['title' => $form['title'], 'intro' => $form['intro'], 'ack' => (string) ($form['ack'] ?? ''), 'questions' => array_map(fn($q) => ['label' => $q['label'], 'options' => $q['options']] + (isset($q['help']) ? ['help' => $q['help']] : []) + (isset($q['columns']) ? ['columns' => array_map(fn($c) => ['label' => $c['label'], 'options' => $c['options']], $q['columns']), 'none_label' => (string) ($q['none_label'] ?? '')] : []), $form['questions'])];
  return $s;
}
/** Translate a stored announcement into the languages it still lacks. Versions HQ wrote by hand are kept. Returns the languages done. */
function ann_translate_stored(int $annId, array $langs): array {
  $a = row('SELECT title, body FROM announcements WHERE id=?', [$annId]); if (!$a) return [];
  $polls = rows('SELECT id, question, options FROM ann_polls WHERE announcement_id=? ORDER BY id', [$annId]);
  $form = row('SELECT * FROM ann_forms WHERE announcement_id=? LIMIT 1', [$annId]);
  $pp = array_map(fn($p) => ['question' => $p['question'], 'options' => json_decode((string) $p['options'], true) ?: []], $polls);
  $vid = row("SELECT id, title FROM ann_videos WHERE announcement_id=? AND status='ready' AND title<>'' LIMIT 1", [$annId]);
  $ff = $form ? ['title' => $form['title'], 'intro' => $form['intro'], 'ack' => (string) ($form['ack_text'] ?? ''), 'questions' => json_decode((string) $form['questions'], true) ?: []] : null;
  $done = [];
  foreach (array_diff($langs, ['en']) as $l) {
    $have = row('SELECT title, body FROM announcement_texts WHERE announcement_id=? AND lang=?', [$annId, $l]);
    $needItems = ($polls && !val("SELECT 1 FROM ann_item_texts WHERE owner='poll' AND owner_id=? AND lang=?", [(int) $polls[0]['id'], $l])) || ($form && !val("SELECT 1 FROM ann_item_texts WHERE owner='form' AND owner_id=? AND lang=?", [(int) $form['id'], $l]))
      || ($vid && !val("SELECT 1 FROM ann_item_texts WHERE owner='video' AND owner_id=? AND lang=?", [(int) $vid['id'], $l]));
    if ($have && !$needItems) continue;
    $src = ann_tr_source((string) ($have['title'] ?? $a['title']), (string) ($have['body'] ?? $a['body']), $pp, $ff); if ($vid) $src['video_title'] = (string) $vid['title'];
    $t = ann_ai_translate($l, $src); if (!$t) continue;
    if ($vid && trim((string) ($t['video_title'] ?? '')) !== '') q("REPLACE INTO ann_item_texts (owner,owner_id,lang,json) VALUES ('video',?,?,?)", [(int) $vid['id'], $l, json_encode(['title' => mb_substr((string) $t['video_title'], 0, 190)], JSON_UNESCAPED_UNICODE)]);
    if (!$have && trim((string) $a['body']) !== '' ) q('INSERT IGNORE INTO announcement_texts (announcement_id,lang,title,body,auto) VALUES (?,?,?,?,1)', [$annId, $l, mb_substr((string) $t['title'], 0, 160), mb_substr((string) ($t['body'] ?? ''), 0, 4000)]);
    elseif (!$have) q('INSERT IGNORE INTO announcement_texts (announcement_id,lang,title,body,auto) VALUES (?,?,?,?,1)', [$annId, $l, mb_substr((string) $t['title'], 0, 160), '']);
    foreach ($polls as $i => $p) { $tp = $t['polls'][$i] ?? null; $n = count(json_decode((string) $p['options'], true) ?: []);
      if (is_array($tp) && is_array($tp['options'] ?? null) && count($tp['options']) === $n) q("REPLACE INTO ann_item_texts (owner,owner_id,lang,json) VALUES ('poll',?,?,?)", [(int) $p['id'], $l, json_encode(['question' => (string) ($tp['question'] ?? ''), 'options' => array_map('strval', $tp['options'])], JSON_UNESCAPED_UNICODE)]); }
    if ($form && is_array($t['form'] ?? null)) {
      $qs = json_decode((string) $form['questions'], true) ?: []; $tq = (array) ($t['form']['questions'] ?? []); $ok = count($tq) === count($qs);
      foreach ($qs as $i => $q) if (count((array) ($tq[$i]['options'] ?? [])) !== count($q['options'])) $ok = false;
      if ($ok) q("REPLACE INTO ann_item_texts (owner,owner_id,lang,json) VALUES ('form',?,?,?)", [(int) $form['id'], $l, json_encode(['title' => (string) ($t['form']['title'] ?? $form['title']), 'intro' => (string) ($t['form']['intro'] ?? ''), 'ack' => (string) ($t['form']['ack'] ?? ''), 'questions' => array_map(fn($x) => ['label' => (string) ($x['label'] ?? ''), 'options' => array_map('strval', (array) ($x['options'] ?? [])), 'help' => (string) ($x['help'] ?? ''), 'columns' => array_map(fn($c) => ['label' => (string) ($c['label'] ?? ''), 'options' => array_map('strval', (array) ($c['options'] ?? []))], (array) ($x['columns'] ?? [])), 'none_label' => (string) ($x['none_label'] ?? '')], $tq)], JSON_UNESCAPED_UNICODE)]);
    }
    $done[] = $l;
  }
  return $done;
}
/** The languages of the people an announcement reached (or will reach), with how many read each. */
function ann_lang_counts(string $where, array $wp): array {
  $c = []; $other = 0; $n = 0;
  foreach (rows("SELECT u.lang, u.country_code, COUNT(*) n FROM users u LEFT JOIN org_units ou ON ou.id=u.org_unit_id WHERE ($where) GROUP BY u.lang, u.country_code", $wp) as $r) {
    $ls = eng_person_langs((string) $r['lang'], (string) $r['country_code']); $n += (int) $r['n'];
    foreach ($ls as $l) $c[$l] = ($c[$l] ?? 0) + (int) $r['n'];
    if (array_diff($ls, ['en'])) $other += (int) $r['n'];
  }
  arsort($c); return ['langs' => $c, 'other' => $other, 'people' => $n];
}

/* ---- what one person sees ---- */
function ann_item_text(string $owner, int $id, string $lang): ?array {
  if ($lang === 'en' || $lang === '') return null;
  $j = val('SELECT json FROM ann_item_texts WHERE owner=? AND owner_id=? AND lang=?', [$owner, $id, $lang]); return $j ? (json_decode((string) $j, true) ?: null) : null;
}
/** The video, polls and form of an announcement, in her language, with what she already answered. HQ also gets the results. */
function ann_extras(array $u, int $annId): array {
  $out = ['video' => null, 'polls' => [], 'form' => null, 'groups' => []];
  try {
    $g = (string) (val('SELECT audience_groups FROM announcements WHERE id=?', [$annId]) ?? ''); if ($g !== '') $out['groups'] = eng_groups_in($g);
    $hq = is_hq($u); $lang = in_array((string) ($u['lang'] ?? ''), ENG_LANGS, true) ? (string) $u['lang'] : 'en'; $uid = (int) $u['id'];
    $mine = $hq ? ENG_LANGS : eng_person_langs($lang, (string) ($u['country_code'] ?? ''));
    $v = row("SELECT * FROM ann_videos WHERE announcement_id=? AND status='ready' LIMIT 1", [$annId]);
    if ($v) {
      $s = av_shape($v); $have = array_column($s['caption_langs'], 'lang');
      $pick = null; foreach ($mine as $l) if (in_array($l, $have, true)) { $pick = $l; break; }
      $s['caption_default'] = $pick ?? ($have ? $v['speech_lang'] : null);
      $burned = function_exists('setting') && setting('av_burned_' . (int) $v['id']) === '1';      // v109.132: its own captions are in the picture
      if ($burned && $s['caption_default'] === $v['speech_lang']) $s['caption_default'] = null;
      $s['captions_top'] = $burned; $s['poster_url'] = $s['poster'] ? '/api/ann/videos/' . (int) $v['id'] . '/poster' : null;
      if (($vt = ann_item_text('video', (int) $v['id'], $lang)) && trim((string) ($vt['title'] ?? '')) !== '') $s['title'] = (string) $vt['title'];
      $out['video'] = $s;
    }
    foreach (rows('SELECT * FROM ann_polls WHERE announcement_id=? ORDER BY id', [$annId]) as $p) {
      $opts = json_decode((string) $p['options'], true) ?: []; $tr = ann_item_text('poll', (int) $p['id'], $lang);
      $vote = $hq ? null : val('SELECT choice FROM ann_poll_votes WHERE poll_id=? AND user_id=?', [(int) $p['id'], $uid]);
      $x = ['id' => (int) $p['id'], 'question' => (string) ($tr['question'] ?? $p['question']), 'options' => is_array($tr['options'] ?? null) && count($tr['options']) === count($opts) ? $tr['options'] : $opts,
        'multi' => (int) $p['multi'] === 1, 'mine' => $vote !== null ? (json_decode((string) $vote, true) ?: []) : null, 'show_results' => (int) $p['show_results'] === 1];
      if ($hq || ($vote !== null && (int) $p['show_results'] === 1)) {
        $cnt = array_fill(0, count($opts), 0); $voters = 0;
        foreach (rows('SELECT v.choice FROM ann_poll_votes v JOIN users u ON u.id=v.user_id WHERE v.poll_id=? AND u.is_demo=?', [(int) $p['id'], !empty($u['is_demo']) ? 1 : 0]) as $vv) { $voters++; foreach (json_decode((string) $vv['choice'], true) ?: [] as $c) if (isset($cnt[(int) $c])) $cnt[(int) $c]++; }
        $x['results'] = ['counts' => $cnt, 'voters' => $voters];
      }
      $out['polls'][] = $x;
    }
    $f = row('SELECT * FROM ann_forms WHERE announcement_id=? LIMIT 1', [$annId]);
    if ($f) {
      $qs = json_decode((string) $f['questions'], true) ?: []; $tr = ann_item_text('form', (int) $f['id'], $lang);
      foreach ($qs as $i => &$q) { $t = $tr['questions'][$i] ?? null; if ($t) { if (trim((string) ($t['label'] ?? '')) !== '') $q['label'] = $t['label']; if (count((array) ($t['options'] ?? [])) === count($q['options'])) $q['options'] = $t['options'];
        if (isset($q['help']) && trim((string) ($t['help'] ?? '')) !== '') $q['help'] = $t['help'];
        if (isset($q['none_label']) && trim((string) ($t['none_label'] ?? '')) !== '') $q['none_label'] = $t['none_label'];
        if (isset($q['columns'])) foreach ($q['columns'] as $ci => &$c) { $tc = $t['columns'][$ci] ?? null; if (!$tc) continue; if (trim((string) ($tc['label'] ?? '')) !== '') $c['label'] = $tc['label']; if (count((array) ($tc['options'] ?? [])) === count($c['options'])) $c['options'] = $tc['options']; } unset($c); }
        unset($q['flag'], $q['flag_any']); }      // which answers HQ watches is not shown to her
      unset($q);
      $ans = $hq ? null : val('SELECT answers FROM ann_form_answers WHERE form_id=? AND user_id=?', [(int) $f['id'], $uid]);
      $out['form'] = ['id' => (int) $f['id'], 'title' => (string) ($tr['title'] ?? $f['title']), 'intro' => (string) ($tr['intro'] ?? $f['intro']), 'questions' => $qs,
        'ack' => trim((string) ($tr['ack'] ?? '')) !== '' ? (string) $tr['ack'] : (string) ($f['ack_text'] ?? ''),
        'mine' => $ans !== null ? (json_decode((string) $ans, true) ?: []) : null, 'closed' => $f['closes_at'] !== null && strtotime($f['closes_at'] . ' UTC') < time(),
        'responses' => $hq ? (int) val('SELECT COUNT(*) FROM ann_form_answers WHERE form_id=?', [(int) $f['id']]) : null];
    }
  } catch (PDOException $e) { /* before migration 072 */ }
  return $out;
}
/** Check a person's answers against the form. */
function ann_form_check(array $qs, array $in): array {
  $out = [];
  foreach ($qs as $q) {
    $v = $in[$q['id']] ?? null; $empty = $v === null || $v === '' || $v === [];
    if ($empty) { if (!empty($q['required'])) fail(422, 'Please answer: ' . mb_substr($q['label'], 0, 120), 'answer_' . $q['id']); continue; }
    switch ($q['type']) {
      case 'choice': $i = (int) $v; if (!isset($q['options'][$i])) fail(422, 'Choose one of the answers for: ' . mb_substr($q['label'], 0, 120), 'answer_' . $q['id']); $out[$q['id']] = $i; break;
      case 'multi': $vs = array_values(array_unique(array_map('intval', (array) $v))); foreach ($vs as $i) if (!isset($q['options'][$i])) fail(422, 'Choose among the answers for: ' . mb_substr($q['label'], 0, 120), 'answer_' . $q['id']); $out[$q['id']] = $vs; break;
      case 'yesno': case 'referral': $out[$q['id']] = ($v === 'yes' || $v === true || $v === 1 || $v === '1') ? 'yes' : 'no'; break;
      case 'rows':      // v109.127: up to 20 rows of short cells, or "none"
        if ($v === 'none') { $out[$q['id']] = 'none'; break; }
        $rs = [];
        foreach (array_slice((array) $v, 0, 20) as $r) {
          if (!is_array($r)) continue; $cells = []; $any = false;
          foreach ($q['columns'] ?? [] as $ci => $c) { $x = $r[$ci] ?? ''; if ($c['options']) { $x = ($x === '' || $x === null) ? '' : (int) $x; if ($x !== '' && !isset($c['options'][$x])) fail(422, 'Choose among the answers for: ' . mb_substr($q['label'], 0, 120), 'answer_' . $q['id']); } else $x = mb_substr(trim((string) $x), 0, 200); if ($x !== '') $any = true; $cells[] = $x; }
          if ($any) $rs[] = $cells;
        }
        if (!$rs) { if (!empty($q['required'])) fail(422, 'Please answer: ' . mb_substr($q['label'], 0, 120), 'answer_' . $q['id']); break; }
        $out[$q['id']] = $rs; break;
      case 'number': if (!is_numeric($v)) fail(422, 'Write a number for: ' . mb_substr($q['label'], 0, 120), 'answer_' . $q['id']); $out[$q['id']] = 0 + $v; break;
      case 'date': if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v)) fail(422, 'Choose a date for: ' . mb_substr($q['label'], 0, 120), 'answer_' . $q['id']); $out[$q['id']] = (string) $v; break;
      default: $out[$q['id']] = mb_substr(trim((string) $v), 0, $q['type'] === 'long' ? 4000 : 400);
    }
  }
  return $out;
}
/** Everything that belongs to an announcement, when it is deleted: the video file and captions, polls and votes, the form and
 *  its answers, translations, and the engagement record. Nothing is left on disk. */
function ann_delete_items(int $annId): void {
  try {
    foreach (rows('SELECT id FROM ann_videos WHERE announcement_id=?', [$annId]) as $v) { q('DELETE FROM ann_video_cues WHERE video_id=?', [(int) $v['id']]); @unlink(av_file((int) $v['id'])); @unlink(av_poster_file((int) $v['id'])); q("DELETE FROM ann_item_texts WHERE owner='video' AND owner_id=?", [(int) $v['id']]); }
    q('DELETE FROM ann_videos WHERE announcement_id=?', [$annId]);
    foreach (rows('SELECT id FROM ann_polls WHERE announcement_id=?', [$annId]) as $p) { q('DELETE FROM ann_poll_votes WHERE poll_id=?', [(int) $p['id']]); q("DELETE FROM ann_item_texts WHERE owner='poll' AND owner_id=?", [(int) $p['id']]); }
    q('DELETE FROM ann_polls WHERE announcement_id=?', [$annId]);
    foreach (rows('SELECT id FROM ann_forms WHERE announcement_id=?', [$annId]) as $f) { q('DELETE FROM ann_form_answers WHERE form_id=?', [(int) $f['id']]); q("DELETE FROM ann_item_texts WHERE owner='form' AND owner_id=?", [(int) $f['id']]); }
    q('DELETE FROM ann_forms WHERE announcement_id=?', [$annId]);
    foreach (['eng_events', 'eng_recipients', 'eng_items'] as $t) q("DELETE FROM $t WHERE kind='announcement' AND ref_id=?", [$annId]);
  } catch (PDOException $e) { /* before migration 072 */ }
}
