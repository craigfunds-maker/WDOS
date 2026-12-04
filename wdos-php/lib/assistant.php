<?php
declare(strict_types=1);
/* v109.71: the assistant's routes. Loaded after the voice calls, whose rules it uses. */
/* =================================================== the voice and text assistant (HQ and every leader) =================================================== */
route('POST', '/assistant/ask', function () {
  $u = require_user(); if (!is_hq($u) && !work_seat($u) && !vc_is_envoy($u)) fail(403, 'The assistant is for WODDI HQ and volunteer leaders.', 'forbidden');
  throttle('assist:' . (int) $u['id'], 120, 3600); throttle_hit('assist:' . (int) $u['id']);
  $text = mb_substr(trim((string) (body()['text'] ?? '')), 0, 400);
  $lang = (string) (body()['lang'] ?? ($u['lang'] ?? 'en')) ?: 'en';
  $hist = is_array(body()['history'] ?? null) ? array_slice(body()['history'], -6) : [];      // the last turns, so a follow-up ("and in Lagos?") is understood
  return as_ask($u, $text, $lang, $hist);
});
route('GET', '/assistant/examples', fn() => ['examples' => AS_EXAMPLES]);

/* v109.101: learning from the people who use it. A thumbs up or down on an answer; HQ reads the answers rated unhelpful and teaches the right
 * one, which Ask WDOS then uses. Leaders are told in Ask WDOS that HQ sees a question they rate unhelpful. */
route('POST', '/assistant/feedback', function () {
  $u = require_user(); if (!is_hq($u) && !work_seat($u) && !vc_is_envoy($u)) fail(403, 'The assistant is for WODDI HQ and volunteer leaders.', 'forbidden');
  throttle('assistfb:' . (int) $u['id'], 60, 3600); throttle_hit('assistfb:' . (int) $u['id']);
  $b = body(); $rating = (int) ($b['rating'] ?? 0) > 0 ? 1 : -1;
  $qn = mb_substr(trim((string) ($b['question'] ?? '')), 0, 400); $an = mb_substr(trim((string) ($b['answer'] ?? '')), 0, 4000);
  if ($qn === '' || $an === '') fail(422, 'There is no answer to rate.', 'empty');
  $intent = preg_match('/^[a-z_]{1,30}$/', (string) ($b['intent'] ?? '')) ? (string) $b['intent'] : '';
  q('INSERT INTO assistant_feedback (user_id,is_hq,lang,question,answer,intent,rating,note,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
    [(int) $u['id'], is_hq($u) ? 1 : 0, preg_match('/^[a-z]{2}$/', (string) ($b['lang'] ?? '')) ? $b['lang'] : 'en', $qn, $an, $intent, $rating, mb_substr(trim((string) ($b['note'] ?? '')), 0, 400), $rating > 0 ? 'ok' : 'new', now()]);
  return ['ok' => true];
});
route('GET', '/hq/assistant/learning', function () {
  require_hq();
  $wait = rows("SELECT f.id, f.question, f.answer, f.intent, f.note, f.lang, f.is_hq, f.created_at, TRIM(CONCAT(u.first_name,' ',u.last_name)) who FROM assistant_feedback f LEFT JOIN users u ON u.id=f.user_id WHERE f.rating<0 AND f.status='new' ORDER BY f.id DESC LIMIT 100");
  $taught = rows("SELECT t.id, t.question, t.answer, t.audience, t.updated_at, TRIM(CONCAT(u.first_name,' ',u.last_name)) who FROM assistant_teach t LEFT JOIN users u ON u.id=t.created_by WHERE t.archived=0 ORDER BY t.id DESC LIMIT 200");
  $c = row("SELECT COALESCE(SUM(rating>0),0) up, COALESCE(SUM(rating<0),0) down FROM assistant_feedback WHERE created_at>=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)");
  $ix = 0; try { $ix = (int) val("SELECT COUNT(*) FROM ai_vectors WHERE item_type IN ('kb','kb_hq')"); } catch (Throwable $e) { /* none yet */ }
  return ['waiting' => $wait, 'taught' => $taught, 'last_30_days' => ['helpful' => (int) $c['up'], 'unhelpful' => (int) $c['down']], 'passages' => count(kb_passages()), 'indexed' => $ix];
});
route('POST', '/hq/assistant/teach', function () {
  $me = require_hq(); $b = body();
  $qn = mb_substr(trim((string) ($b['question'] ?? '')), 0, 400); $an = mb_substr(trim((string) ($b['answer'] ?? '')), 0, 4000);
  if (mb_strlen($qn) < 5 || mb_strlen($an) < 10) fail(422, 'Write the question and the right answer.', 'empty');
  $aud = ($b['audience'] ?? '') === 'hq' ? 'hq' : 'all'; $fid = (int) ($b['feedback_id'] ?? 0) ?: null; $id = (int) ($b['id'] ?? 0);
  if ($id) q('UPDATE assistant_teach SET question=?, answer=?, audience=?, updated_at=? WHERE id=?', [$qn, $an, $aud, now(), $id]);
  else q('INSERT INTO assistant_teach (question,answer,audience,feedback_id,archived,created_by,created_at,updated_at) VALUES (?,?,?,?,0,?,?,?)', [$qn, $an, $aud, $fid, (int) $me['id'], now(), now()]);
  if ($fid) q("UPDATE assistant_feedback SET status='taught' WHERE id=?", [$fid]);
  log_activity((int) $me['id'], null, 'assistant_taught', mb_substr($qn, 0, 200));
  after_response(fn() => kb_index(20));
  return ['ok' => true];
});
route('POST', '/hq/assistant/feedback/(\d+)/dismiss', function ($id) { require_hq(); q("UPDATE assistant_feedback SET status='dismissed' WHERE id=?", [(int) $id]); return ['ok' => true]; });
route('POST', '/hq/assistant/teach/(\d+)/archive', function ($id) {
  $me = require_hq(); q('UPDATE assistant_teach SET archived=1, updated_at=? WHERE id=?', [now(), (int) $id]); q("DELETE FROM ai_vectors WHERE item_type='kb_hq' AND item_id=?", [(int) $id]);
  log_activity((int) $me['id'], null, 'assistant_untaught', (string) $id); return ['ok' => true];
});
route('POST', '/hq/assistant/index', function () { require_hq(); @set_time_limit(120); return ['ok' => true, 'added' => kb_index(120), 'passages' => count(kb_passages())]; });

