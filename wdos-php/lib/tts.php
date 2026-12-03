<?php
declare(strict_types=1);
/* v109.77: reading aloud from WODDI's own voice service, so Listen and Ask WDOS talk on every computer and phone, whether or not
 * the device has a working voice of its own (Azeez, 3 Dec 2026: "the listen still doesn't talk out").
 * English is spoken by Cloudflare Workers AI (Deepgram Aura, a warm female voice). Cloudflare retired MeloTTS (its French voice) on
 * 20 Nov 2026, so the other four languages are read by the device's own voice until a voice for them is approved. The MP3 is kept for 30 days, so the same summary or answer is not paid for twice. Where the service cannot speak a
 * language, the answer says so and the browser falls back to the device's own voice. */

const TTS_MAX = 1800;          // characters in one request; the page sends longer text in parts
const TTS_DAILY = 600;         // spoken parts a day across WDOS, a ceiling on cost

function tts_cf(string $model, array $payload): array {
  $acc = (string) cfg('CF_ACCOUNT_ID', ''); $tok = (string) cfg('CF_API_TOKEN', '');
  if ($acc === '' || $tok === '') return [null, 'no_voice_service'];
  $ch = curl_init('https://api.cloudflare.com/client/v4/accounts/' . rawurlencode($acc) . '/ai/run/' . $model);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $tok],
    CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 8]);
  $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch);
  if ($raw === false || $code < 200 || $code >= 300) return [null, 'HTTP ' . $code . ' ' . mb_substr((string) $raw, 0, 200)];
  if (str_contains($type, 'audio') || strncmp((string) $raw, 'ID3', 3) === 0 || (strlen((string) $raw) > 2 && ord($raw[0]) === 0xFF)) return [(string) $raw, ''];
  $j = json_decode((string) $raw, true); $b64 = $j['result']['audio'] ?? ($j['audio'] ?? null);
  return is_string($b64) && $b64 !== '' ? [base64_decode($b64), ''] : [null, 'no audio in the answer'];
}
/** The MP3 of this text in this language, or [null, reason]. */
function tts_audio(string $text, string $lang): array {
  $text = trim(preg_replace('/\s+/u', ' ', str_replace(['•', '#', '*'], ' ', $text))); if ($text === '') return [null, 'empty'];
  $text = preg_replace('/\bWDOS\b/u', 'W-Doss', $text);
  $voice = $lang === 'en' ? 'aura:asteria' : 'melo:' . $lang;
  $key = hash('sha256', 'tts|' . $voice . '|' . $text);
  $hit = val('SELECT result FROM ai_cache WHERE cache_key=? AND expires_at>?', [$key, now()]); if ($hit) return [base64_decode((string) $hit), 'cached'];
  if ((int) val("SELECT COUNT(*) FROM ai_cache WHERE feature='tts' AND created_at>=?", [gmdate('Y-m-d 00:00:00')]) >= TTS_DAILY) return [null, 'daily_cap'];
  if ($lang === 'en') [$mp3, $why] = tts_cf('@cf/deepgram/aura-1', ['text' => $text, 'speaker' => 'asteria', 'encoding' => 'mp3']);
  else return [null, 'language_not_spoken'];
  if (!$mp3) { error_log('[wdos tts] ' . $why); return [null, $why]; }
  try { q('REPLACE INTO ai_cache (cache_key,feature,lane,model,result,created_at,expires_at) VALUES (?,?,?,?,?,?,?)', [$key, 'tts', 'cloudflare', $voice, base64_encode($mp3), now(), gmdate('Y-m-d H:i:s', time() + 30 * 86400)]); } catch (PDOException $e) { /* the voice still plays */ }
  return [$mp3, ''];
}
route('POST', '/tts', function () {
  $u = require_user(); throttle('tts:' . (int) $u['id'], 240, 3600); throttle_hit('tts:' . (int) $u['id']);
  $b = body(); $text = mb_substr(trim((string) ($b['text'] ?? '')), 0, TTS_MAX); $lang = preg_match('/^[a-z]{2}$/', (string) ($b['lang'] ?? 'en')) ? (string) $b['lang'] : 'en';
  [$mp3, $why] = tts_audio($text, $lang);
  return $mp3 ? ['audio' => 'data:audio/mpeg;base64,' . base64_encode($mp3)] : ['audio' => null, 'reason' => in_array($why, ['no_voice_service', 'daily_cap', 'language_not_spoken', 'empty'], true) ? $why : 'voice_service_failed'];
});
