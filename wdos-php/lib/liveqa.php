<?php
declare(strict_types=1);
/* v109.144: Live Q&A. A public page projected in a meeting room (no sign-in): people ask by voice or by typing, and WDOS answers
 * on screen and aloud, warmly, by name when they give it. Every question goes into Help and support, so HQ sees all of them.
 * A question the AI cannot answer is sent to the event's desk at HQ, who reply to it there. */

const LQA_EVENTS = [
  'wnnn' => ['title' => 'WNNN Leadership Meeting', 'subtitle' => 'WODDI Nurture Next-Gen Network', 'network' => 'WNNN', 'desk' => 'wnnn',
    'logo' => '/assets/logos/wnnn-disc.png', 'tagline' => 'Becoming More. Becoming Ready.'],
];
/** What the assistant may say about WNNN, WDOS and the WODDI Institute, from WODDI's own documents. */
const LQA_FACTS = [
  'WNNN is the WODDI Nurture Next-Gen Network, the young women\'s network of WODDI (Women of Divine Destiny Initiative), founded by Her Excellency Dr. Nneoma Okorocha. Its tagline is "Becoming More. Becoming Ready."',
  'WNNN is for young women aged 18 to 29. WGMN, the WODDI Good Mother Network, is the network for women aged 30 and above. The two networks complement each other.',
  'WNNN membership is open to young women from every background: students, graduates, early-career women, entrepreneurs and young women in underserved communities. It is not only for university students.',
  'WNNN works across Nigeria, Africa and the diaspora. It is mostly virtual and digital-first, with local leadership on the ground.',
  'Vision: confident, purposeful, values-driven and socially responsible young women, equipped to lead and transform families, communities, nations and the world.',
  'Mission: to identify, nurture, mentor, educate, connect and empower young women through personal development, values formation, leadership preparation, digital education, professional mentorship and community service.',
  'WNNN has four strategic pillars: Identity and Purpose; Formation; Leadership and Service; Influence and Impact.',
  'WNNN leadership on WDOS, from the top: WODDI Headquarters; the Country Lead and Deputy Country Lead; the State Lead (State / Regional Lead) and Assistant State Lead; the LGA Lead (LGA / District Lead) and Assistant LGA Lead; the Ward or Community Cluster Lead and Assistant; and the Chapter Lead and Assistant Chapter Lead. Each leader reports to the level above: a Chapter Lead reports to her Ward or Community Cluster Lead, who reports to the LGA Lead, who reports to the State Lead, who reports to the Country Lead, who reports to HQ. In Nigeria the state title is State Lead, never State Coordinator. Each level can also have an Administrative Secretary. Campus Ambassadors do outreach in schools and institutions; they are not a level in the line.',
  'The Chapter is the local group where members meet and serve together. A chapter holds about 30 to 50 members; when a place has more, WDOS opens another chapter.',
  'A young woman who wants to serve as a volunteer leader applies for a vacant leadership seat on WDOS, or is referred by a leader through her referral link. When she applies for a vacant seat, WDOS appoints her straight away; if the seat is already held, HQ offers her another vacant seat within seven days.',
  'WNNN rules: no local dues or levies, no local bank accounts in WODDI\'s name, no unauthorised fundraising or contracts. Spending and official external letters need HQ approval.',
  'WDOS is the WODDI Digital Operating System at woddicrm.org. It is where members register, leaders see their dashboard, tasks and reports, and everyone gets help.',
  'To join WNNN on WDOS: open woddicrm.org on your phone, tap Join a network, choose WNNN, then choose your language, choose WNNN, and fill in five short steps: your first name, surname, date of birth and phone number (email is optional; without email you sign in with your phone number); then your country, state, LGA, ward or community cluster, and your chapter; then agree to the guidance, say whether you want to volunteer or are interested in a leadership role, choose a password or PIN of at least 6 characters, and tap Create my account. You do not need a code sent by text message.',
  'After registering, she is a member of the chapter she chose, and WDOS takes her through a seven-day welcome journey with one short step each day, which she can read or listen to. It runs by itself; nobody needs to call you. A short guide also shows her around her dashboard.',
  'Imo State as an example: Imo has 27 LGAs, such as Owerri Municipal, Owerri North, Owerri West, Orlu, Okigwe, Oguta, Mbaitoli and Aboh Mbaise, and 305 wards or community clusters on WDOS. Owerri Municipal has 11 wards, such as Aladinma I, Azuzi I, Ikenegbu I and New Owerri I. Each ward has chapters named after local places, such as 001 Housing Estate Primary School I in Aladinma I.',
  'Groups on WDOS take the place of WhatsApp groups: each country has its WNNN group (for example WNNN Nigeria), and each chapter has its own chapter space. HQ can read and moderate them. Open Groups from the menu.',
  'On the member dashboard the main menu includes Home, Groups, My seven-day journey, My chapter, My referrals, Leadership, Tasks, Meetings, Personal development, Messages, Messages with HQ, Announcements, Document library, How to use WDOS, People I referred, Help and support, and Settings, where you change your language or password.',
  'Each leader has her own referral link on her WDOS dashboard. When someone registers with it, the leader can see under People I referred how far that person has come: registered, seven days done, placed in a chapter, or appointed as a leader.',
  'Leaders receive tasks on WDOS, acknowledge them, and send a monthly report from their dashboard, which HQ verifies.',
  'Every leader must use her own account, phone and password. Never share a password or a sign-in code with anyone, not even someone from HQ.',
  'If you forget your password, tap Forgot password on the WDOS sign-in page and follow the link sent to your email, or ask for help in Help and support.',
  'Help and support is inside WDOS, in the menu. The AI answers first; if it cannot, it passes the question to the right staff member at WODDI Headquarters, who reply in WDOS.',
  'The WODDI Institute, at woddiinstitute.com, is WODDI\'s free learning platform. WNNN membership and the Institute learning and certificate pathway are separate: a member applies to the Institute on its own website.',
  'The next Institute cohort is WNNN Cohort 1, together with WGMN Cohort 2. Learning starts on 1 February 2027. Learning at the Institute is free. For the closing date of applications, check woddiinstitute.com, where the current dates are published.',
  'The WNNN Institute pathway is: the Rooting phase (2 weeks), the Personal Blueprint (4 weeks, 12 modules across the four pillars), then Electives (4 weeks).',
  'To apply to the Institute: open woddiinstitute.com, create your account, find WNNN Cohort 1, complete the application and submit it. You will see a confirmation and can check your application status in your account.',
  'WDOS works in English, French, Portuguese, Arabic and Swahili.',
];
/** The short list, asked with when the long one does not get a readable reply. */
const LQA_FACTS_SHORT = [
  'WNNN is the WODDI Nurture Next-Gen Network, the young women\'s network of WODDI, founded by Her Excellency Dr. Nneoma Okorocha. Tagline: "Becoming More. Becoming Ready."',
  'WNNN is for young women aged 18 to 29, from every background. WGMN, the WODDI Good Mother Network, is for women aged 30 and above.',
  'Four pillars: Identity and Purpose; Formation; Leadership and Service; Influence and Impact.',
  'To join: open woddicrm.org, choose your language, choose WNNN, then give your name, date of birth and phone number (email is optional), then your country, state, LGA, ward or community cluster and chapter, then choose a password or PIN of at least 6 characters and tap Create my account. No code by text message.',
  'Leadership line: HQ; Country Lead and Deputy; State Lead and Assistant; LGA Lead and Assistant; Ward or Community Cluster Lead and Assistant; Chapter Lead and Assistant. Each reports to the level above. In Nigeria the title is State Lead.',
  'Imo State on WDOS: 27 LGAs and 305 wards or community clusters. Owerri Municipal has 11 wards. A chapter holds 30 to 50 members.',
  'Groups in WDOS replace WhatsApp groups: a country group such as WNNN Nigeria, and a chapter space. Each member has a referral link and sees People I referred.',
  'The WODDI Institute at woddiinstitute.com is free. WNNN Cohort 1 starts on 1 February 2027: Rooting 2 weeks, Personal Blueprint 4 weeks, Electives 4 weeks. Apply on the website; check it for the closing date.',
  'Rules: use your own account and password, never share a password or code; no local dues or levies; no local accounts in WODDI\'s name; no fundraising without HQ approval. Help: Help and support in the WDOS menu.',
];
function lqa_event(string $code): array { $e = LQA_EVENTS[$code] ?? null; if (!$e) fail(404, 'This question page is not open.', 'not_found'); return $e + ['code' => $code]; }

/** [answered, answer, name, raw]. v109.147: the reply is read even when the model adds words around it or runs out of room, and if it
 * still cannot be read WDOS asks once more with the short fact list, so a long fact list can never silence the page. */
function lqa_parse(string $txt): ?array {
  $t = trim($txt); if (preg_match('/```(?:json)?\s*(.*?)```/s', $t, $m)) $t = trim($m[1]);
  if (preg_match('/\{.*\}/s', $t, $m)) { $j = json_decode($m[0], true); if (is_array($j)) return $j; }
  // cut off before the closing brace, or stray text: take the fields one by one
  $j = [];
  if (preg_match('/"answered"\s*:\s*(true|false)/i', $t, $m)) $j['answered'] = strtolower($m[1]) === 'true';
  if (preg_match('/"name"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $t, $m)) $j['name'] = json_decode('"' . $m[1] . '"') ?? $m[1];
  if (preg_match('/"answer"\s*:\s*"((?:[^"\\\\]|\\\\.)*)("|$)/s', $t, $m)) { $a = json_decode('"' . $m[1] . '"'); $j['answer'] = is_string($a) ? $a : stripcslashes($m[1]); if ($m[2] === '') $j['answer'] = preg_replace('/[^.!?]*$/u', '', $j['answer']); }
  return isset($j['answer']) || isset($j['answered']) ? $j : null;
}
function lqa_ai(array $ev, string $q, string $name, array $history): array {
  $fallback = [false, '', '', ''];
  if (!class_exists('Ai') || !Ai::enabled() || !Ai::lanes()) return $fallback;
  $kb = []; try { $kb = kb_search($q, false, 4); } catch (Throwable $e) { $kb = []; }
  $sys = "You are the friendly voice of WDOS, answering questions live in a WODDI meeting room: the " . $ev['title'] . " (" . $ev['network'] . "). Your words are read aloud to the whole room and shown on a big screen. "
    . "The question usually comes from speech recognition of Nigerian English, so it may have small recognition errors. Work out what the person most likely meant from the whole sentence and the meeting, and answer that. Never mock or correct how they speak. If it truly cannot be understood, kindly ask them to say it again. "
    . "Be warm and welcoming, like a kind senior sister. Start with a short, natural remark that fits the question, such as \"Thank you for that question\", \"You have a point\", \"That is a very good question\", \"I am glad you asked\" or \"Great thinking\". Vary it; do not repeat the one you used last. "
    . "If you know the person's name, use it once, naturally, in your answer. If they tell you their name in this question (for example \"My name is Chioma\" or \"I am Ada from Owerri\"), put it in the name field. "
    . "Answer in plain spoken English, two to five short sentences (at most 90 words), or a few simple steps said in words (first, then, after that). No lists, symbols, markdown, emoji or em dashes. Say web addresses simply, like woddicrm dot org. "
    . "Use ONLY the facts given. Never invent a date, a figure, a fee, a name, a phone number or a rule. Never ask for a password or code. "
    . "If the facts do not clearly answer the question, or it needs a decision, a record change or a person at HQ, set answered to false. "
    . "Reply with one JSON object and nothing else, on one line: {\"answered\": true or false, \"answer\": \"...\", \"name\": \"the person's first name if they gave it now, else empty\"}. When answered is false, leave answer empty.";
  $prev = $history ? "Earlier questions in this meeting:\n" . implode("\n", array_map(fn($h) => 'Q: ' . mb_substr((string) ($h['q'] ?? ''), 0, 300) . "\nA: " . mb_substr((string) ($h['a'] ?? ''), 0, 400), array_slice($history, -3))) . "\n\n" : '';
  $raw = '';
  foreach ([[LQA_FACTS, $kb], [LQA_FACTS_SHORT, []]] as [$facts, $arts]) {
    $usr = $prev . "=== FACTS ===\n" . json_encode(['wnnn_wdos_institute' => $facts] + ($arts ? ['wdos_help_articles' => $arts] : []), JSON_UNESCAPED_UNICODE) . "\n=== END ===\n"
      . ($name !== '' ? "The person asking is called $name.\n" : '') . "Their question: " . $q;
    try { $r = Ai::chat('support_help', $sys, $usr, ['class' => 'aggregate', 'max_tokens' => 1000, 'ttl' => 0, 'user_id' => 0]); } catch (Throwable $e) { continue; }
    if (empty($r['ok'])) continue;
    $raw = (string) $r['text']; $j = lqa_parse($raw); if (!is_array($j)) continue;
    $a = trim(str_replace(['—', '–', '**', '#', '*'], [',', '-', '', '', ''], (string) ($j['answer'] ?? '')));
    $nm = trim((string) preg_replace('/[^\p{L}\' -]/u', '', mb_substr(trim((string) ($j['name'] ?? '')), 0, 40)));
    $ok = !empty($j['answered']) && mb_strlen($a) >= 15;
    if ($ok || isset($j['answered'])) return [$ok, $a, $nm, $raw];
  }
  return [false, '', '', $raw];
}
function lqa_noted(string $name): string {
  return ($name !== '' ? "Thank you, $name. " : 'Thank you for that question. ') . 'Your question has been noted and forwarded to WODDI Headquarters. The appropriate staff member will communicate the answer to you.';
}

route('GET', '/public/liveqa/([a-z0-9-]{2,30})', function ($code) {
  $e = lqa_event((string) $code); unset($e['desk']); return ['event' => $e];
});
route('POST', '/public/liveqa/([a-z0-9-]{2,30})/ask', function ($code) {
  $ev = lqa_event((string) $code); $b = body();
  // one projected laptop asks for the whole room, so the limit is generous but still stops a flood
  throttle('lqa:' . $code . ':' . client_ip(), 240, 3600); throttle_hit('lqa:' . $code . ':' . client_ip());
  $q = mb_substr(trim((string) ($b['text'] ?? '')), 0, 1200); if (mb_strlen($q) < 3) fail(422, 'Ask your question first.', 'text');
  $name = preg_replace('/[^\p{L}\' -]/u', '', mb_substr(trim((string) ($b['name'] ?? '')), 0, 40));
  $hist = is_array($b['history'] ?? null) ? array_slice(array_filter($b['history'], 'is_array'), -3) : [];
  [$ok, $answer, $said, $raw] = lqa_ai($ev, $q, (string) $name, $hist);
  if ($said !== '') $name = $said;
  $urgent = function_exists('sup_is_safeguarding') && sup_is_safeguarding($q);
  $page = 'Live Q&A: ' . $ev['title'];
  $tid = ins('INSERT INTO support_tickets (ref,user_id,token,name,email,phone,who,lang,page,question,ai_answer,ai_answered,desk,urgent,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
    ['t-' . bin2hex(random_bytes(7)), null, bin2hex(random_bytes(20)), (string) $name, '', '', 'visitor', 'en', $page, $q, $ok ? $answer : null, $ok ? 1 : 0, $ev['desk'], $urgent ? 1 : 0, $ok && !$urgent ? 'ai' : 'pending', now(), now()]);
  $ref = sup_ref($tid); q('UPDATE support_tickets SET ref=? WHERE id=?', [$ref, $tid]);
  sup_event($tid, null, 'question', $q);
  if ($ok && !$urgent) { sup_event($tid, null, 'ai', $answer); return ['ok' => true, 'answered' => true, 'answer' => $answer, 'name' => $name, 'ref' => $ref]; }
  if (!$ok && $raw !== '') sup_event($tid, null, 'note', 'What the AI replied (for the IT Lead): ' . mb_substr($raw, 0, 600), true);
  $t = sup_escalate(row('SELECT * FROM support_tickets WHERE id=?', [$tid]), $urgent ? 'safeguarding' : $ev['desk'], $urgent, null, 'asked live at the ' . $ev['title'] . ($ok ? '' : '; WDOS had no answer'));
  $msg = lqa_noted((string) $name); sup_event($tid, null, 'ai', $msg);
  return ['ok' => true, 'answered' => false, 'noted' => true, 'answer' => $msg, 'name' => $name, 'ref' => $ref];
});
