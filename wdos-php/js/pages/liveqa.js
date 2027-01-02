/* v109.144: Live Q&A, projected in a meeting room. No sign-in. People ask by voice (Nigerian English first) or by typing; WDOS
 * answers on screen and aloud. What the microphone heard is shown before it is sent, so nobody is misrepresented: it can be
 * corrected, or it goes by itself after a short count. Every question reaches HQ in Help and support. */
import { h, t } from '../ui.js';
import { api } from '../api.js';

const CSS = `
.lqa{min-height:100vh;color:#fff;background:radial-gradient(1200px 700px at 85% -10%,rgba(124,181,24,.28),transparent 60%),radial-gradient(1000px 700px at -10% 110%,rgba(212,0,106,.45),transparent 60%),linear-gradient(160deg,#2a0618 0%,#160410 55%,#0d0309 100%);font-family:inherit;display:flex;flex-direction:column}
.lqa *{box-sizing:border-box}
body:has(.lqa) .asst__fab,body:has(.lqa) .asst{display:none!important}
.lqa__top{display:flex;align-items:center;gap:18px;padding:22px clamp(18px,4vw,56px) 8px}
.lqa__logos{display:flex;gap:10px}.lqa__logos img{width:clamp(52px,6vw,78px);height:clamp(52px,6vw,78px);border-radius:50%;background:#fff;box-shadow:0 0 0 3px rgba(255,255,255,.18),0 8px 24px rgba(0,0,0,.35);object-fit:contain}
.lqa__title{flex:1;min-width:0}.lqa__title h1{margin:0;font-size:clamp(22px,3vw,40px);line-height:1.1;letter-spacing:-.01em}
.lqa__title p{margin:4px 0 0;color:#f6c8dc;font-size:clamp(14px,1.5vw,19px)}
.lqa__tools{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}
.lqa__top{flex-wrap:wrap}
@media (max-width:700px){.lqa__tools{width:100%;justify-content:flex-start}.lqa__tools button{padding:8px 12px;font-size:14px}.lqa__title{flex-basis:calc(100% - 140px)}.lqa__type{min-width:0;width:100%}.lqa__row{flex-wrap:wrap}.lqa__name{max-width:none}.lqa__mic{width:100%;justify-content:center}}.lqa__tools button{background:rgba(255,255,255,.1);color:#fff;border:1px solid rgba(255,255,255,.22);border-radius:999px;padding:10px 16px;font:inherit;font-size:15px;cursor:pointer}
.lqa__tools button:hover{background:rgba(255,255,255,.2)}
.lqa__main{flex:1;display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,380px);gap:clamp(16px,2.5vw,36px);padding:18px clamp(18px,4vw,56px) 24px}
@media (max-width:900px){.lqa__main{grid-template-columns:1fr}.lqa__side{order:2}}
.lqa__stage{display:flex;flex-direction:column;gap:18px;min-width:0}
.lqa__answer{flex:1;min-height:300px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.14);border-radius:28px;padding:clamp(20px,3vw,40px);position:relative;overflow:hidden}
.lqa__q{font-size:clamp(17px,1.8vw,24px);color:#f6c8dc;margin:0 0 14px}
.lqa__q b{color:#fff}
.lqa__a{font-size:clamp(22px,2.6vw,38px);line-height:1.38;margin:0;white-space:pre-line}
.lqa__a.idle{color:rgba(255,255,255,.78)}
.lqa__badge{display:inline-flex;align-items:center;gap:8px;margin-top:18px;padding:8px 14px;border-radius:999px;background:rgba(124,181,24,.22);color:#d9f7a8;font-size:16px}
.lqa__badge.noted{background:rgba(212,0,106,.28);color:#ffd1e4}
.lqa__dots{display:inline-flex;gap:8px;margin-top:6px}.lqa__dots i{width:14px;height:14px;border-radius:50%;background:#7CB518;animation:lqab 1.1s infinite ease-in-out}.lqa__dots i:nth-child(2){animation-delay:.15s;background:#fff}.lqa__dots i:nth-child(3){animation-delay:.3s;background:#D4006A}
@keyframes lqao{0%,100%{transform:scale(.82);box-shadow:0 0 0 0 rgba(255,255,255,.45)}50%{transform:scale(1);box-shadow:0 0 0 18px rgba(255,255,255,0)}}
.lqa__orbw{display:inline-flex;align-items:center;gap:18px;margin-top:8px}.lqa__orb{width:34px;height:34px;border-radius:50%;background:radial-gradient(circle at 35% 30%,#fff 0,#fff 35%,#f3dbe6 100%);animation:lqao 1.3s infinite ease-in-out}
.lqa__think{font-size:clamp(18px,2vw,26px);color:rgba(255,255,255,.75)}
@keyframes lqab{0%,80%,100%{transform:scale(.55);opacity:.5}40%{transform:scale(1);opacity:1}}
.lqa__wave{position:absolute;right:22px;top:20px;display:flex;gap:4px;align-items:flex-end;height:26px}.lqa__wave i{width:5px;background:#7CB518;border-radius:3px;animation:lqaw .9s infinite ease-in-out}
.lqa__wave i:nth-child(2){animation-delay:.1s}.lqa__wave i:nth-child(3){animation-delay:.2s}.lqa__wave i:nth-child(4){animation-delay:.3s}
@keyframes lqaw{0%,100%{height:6px}50%{height:26px}}
.lqa__ask{display:flex;gap:14px;align-items:stretch;flex-wrap:wrap}
.lqa__mic{flex:0 0 auto;display:flex;align-items:center;gap:14px;border:0;border-radius:999px;padding:14px 28px 14px 14px;background:linear-gradient(135deg,#D4006A,#a1004f);color:#fff;font:inherit;font-size:clamp(18px,1.9vw,24px);font-weight:700;cursor:pointer;box-shadow:0 12px 30px rgba(212,0,106,.45)}
.lqa__mic span.c{width:58px;height:58px;border-radius:50%;background:#fff;display:grid;place-items:center}
.lqa__mic svg{width:30px;height:30px}
.lqa__mic.on{background:linear-gradient(135deg,#7CB518,#5a8a0f);box-shadow:0 0 0 0 rgba(124,181,24,.7);animation:lqap 1.4s infinite}
@keyframes lqap{0%{box-shadow:0 0 0 0 rgba(124,181,24,.6)}70%{box-shadow:0 0 0 22px rgba(124,181,24,0)}100%{box-shadow:0 0 0 0 rgba(124,181,24,0)}}
.lqa__type{flex:1;min-width:260px;display:flex;flex-direction:column;gap:8px}
.lqa__row{display:flex;gap:10px}
.lqa__in{flex:1;min-width:0;border-radius:18px;border:2px solid rgba(255,255,255,.25);background:rgba(255,255,255,.95);color:#231019;padding:14px 16px;font:inherit;font-size:clamp(16px,1.6vw,21px)}
.lqa__in:focus{outline:none;border-color:#7CB518}
.lqa__name{max-width:240px}
.lqa__send{border:0;border-radius:18px;background:#7CB518;color:#10230a;font:inherit;font-weight:800;font-size:clamp(16px,1.6vw,21px);padding:0 24px;cursor:pointer}
.lqa__send:disabled,.lqa__mic:disabled{opacity:.55;cursor:default}
.lqa__heard{font-size:16px;color:#f6c8dc;min-height:22px}
.lqa__heard b{color:#fff}
.lqa__side{display:flex;flex-direction:column;gap:12px;min-width:0}
.lqa__side h2{font-size:17px;margin:0;color:#d9f7a8;text-transform:uppercase;letter-spacing:.08em}
.lqa__hist{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:10px;max-height:60vh;overflow:auto}
.lqa__hist li{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:16px;padding:12px 14px;font-size:15px;line-height:1.4;cursor:pointer}
.lqa__hist li:hover{background:rgba(255,255,255,.12)}
.lqa__hist li b{display:block;color:#fff;margin-bottom:4px}
.lqa__hist li span{color:#e9cfdb;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.lqa__tips{background:rgba(124,181,24,.12);border:1px solid rgba(124,181,24,.35);border-radius:16px;padding:12px 14px;font-size:15px;line-height:1.5;color:#eaf8d4}
.lqa__foot{padding:10px clamp(18px,4vw,56px) 18px;color:rgba(255,255,255,.7);font-size:14px;display:flex;gap:18px;flex-wrap:wrap;justify-content:space-between}
.lqa__foot a{color:#d9f7a8}
.lqa__err{color:#ffd1e4;font-size:16px}
`;
const MIC = '<svg viewBox="0 0 24 24" fill="none" stroke="#D4006A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg>';

/* the warmest clear English voice this computer has: Nigerian, then natural British or American female voices */
function pickVoice() {
  const vs = (window.speechSynthesis && speechSynthesis.getVoices()) || []; if (!vs.length) return null;
  const rank = (v) => { const n = (v.name + ' ' + v.lang).toLowerCase(); let s = 0;
    if (/en-ng|nigeria/.test(n)) s += 60; if (/natural|online|neural/.test(n)) s += 30; if (/google uk english female|sonia|libby|jenny|aria|ezinne|abeo/.test(n)) s += 25;
    if (/female|woman|zira|hazel|susan|samantha|karen|moira|tessa|serena/.test(n)) s += 12; if (/^en[-_]gb/i.test(v.lang)) s += 6; if (/^en/i.test(v.lang)) s += 10; if (/male|david|mark|george|daniel|ryan|guy/.test(n) && !/female/.test(n)) s -= 15; return s; };
  return vs.slice().sort((a, b) => rank(b) - rank(a))[0];
}

export async function render(root, params = {}) {
  const code = (params.code || 'wnnn').toLowerCase();
  document.title = 'Ask WDOS · Live Q&A';
  root.append(h('style', {}, CSS));
  const wrap = h('div', { class: 'lqa' }); root.append(wrap);
  let ev; try { ev = (await api('/public/liveqa/' + encodeURIComponent(code))).event; }
  catch (e) { wrap.append(h('div', { class: 'lqa__main' }, h('p', { class: 'lqa__a', text: 'This question page is not open.' }))); return; }

  const history = []; let busy = false, speaking = false, voice = null, countdown = null;
  const qEl = h('p', { class: 'lqa__q' }), aEl = h('p', { class: 'lqa__a idle', text: 'Welcome! Tap the microphone and ask anything about ' + ev.network + ', how to join, how to use WDOS, or the WODDI Institute. You can also type your question below.' });
  const badge = h('div'), wave = h('div', { class: 'lqa__wave', hidden: true }, h('i'), h('i'), h('i'), h('i'));
  const answer = h('section', { class: 'lqa__answer', 'aria-live': 'polite' }, wave, qEl, aEl, badge);
  const input = h('input', { class: 'lqa__in', type: 'text', maxlength: 600, placeholder: 'Type your question here', 'aria-label': 'Your question' });
  const nameIn = h('input', { class: 'lqa__in lqa__name', type: 'text', maxlength: 40, placeholder: 'Your name (optional)', 'aria-label': 'Your name, optional' });
  const send = h('button', { class: 'lqa__send', type: 'button', text: 'Ask' });
  const heard = h('div', { class: 'lqa__heard', role: 'status' });
  const mic = h('button', { class: 'lqa__mic', type: 'button', 'aria-label': 'Tap and ask by voice' }); const micC = h('span', { class: 'c' }); micC.innerHTML = MIC; const micT = h('span', { text: 'Tap and ask' }); mic.append(micC, micT);
  const hist = h('ul', { class: 'lqa__hist' });
  const stopBtn = h('button', { type: 'button', text: 'Stop voice', hidden: true, onclick: () => stopSpeak() });
  const againBtn = h('button', { type: 'button', text: 'Read again', hidden: true, onclick: () => say(aEl.textContent) });
  const fsBtn = h('button', { type: 'button', text: 'Full screen', onclick: () => { const d = document.documentElement; if (!document.fullscreenElement) d.requestFullscreen && d.requestFullscreen().catch(() => {}); else document.exitFullscreen(); } });
  let voiceOn = true; const muteBtn = h('button', { type: 'button', text: 'Voice: on', onclick: () => { voiceOn = !voiceOn; muteBtn.textContent = voiceOn ? 'Voice: on' : 'Voice: off'; if (!voiceOn) stopSpeak(); } });

  wrap.append(
    h('header', { class: 'lqa__top' },
      h('div', { class: 'lqa__logos' }, h('img', { src: '/assets/logos/woddi-disc.png', alt: 'WODDI' }), h('img', { src: ev.logo, alt: ev.network })),
      h('div', { class: 'lqa__title' }, h('h1', { text: 'Ask WDOS: ' + ev.title }), h('p', { text: ev.subtitle + ' · ' + ev.tagline })),
      h('div', { class: 'lqa__tools' }, againBtn, stopBtn, muteBtn, fsBtn)),
    h('main', { class: 'lqa__main' },
      h('div', { class: 'lqa__stage' }, answer,
        h('div', { class: 'lqa__ask' }, mic, h('div', { class: 'lqa__type' }, h('div', { class: 'lqa__row' }, input, send), h('div', { class: 'lqa__row' }, nameIn), heard))),
      h('aside', { class: 'lqa__side' },
        h('div', { class: 'lqa__tips', text: 'Tip: say your name first, for example "My name is Chioma. How do I join WNNN?" Questions WDOS cannot answer are noted and sent to WODDI Headquarters, and the right staff member will get back to you.' }),
        h('h2', { text: 'Questions so far' }), hist)),
    h('footer', { class: 'lqa__foot' },
      h('span', {}, 'Join WNNN: ', h('a', { href: 'https://woddicrm.org', target: '_blank', rel: 'noopener', text: 'woddicrm.org' }), ' · Learn free: ', h('a', { href: 'https://woddiinstitute.com', target: '_blank', rel: 'noopener', text: 'woddiinstitute.com' })),
      h('span', { text: 'WODDI · No Woman Is Left Out' })));

  /* ---- voice out: sentence by sentence (Chrome stops long speech part-way) ---- */
  const loadVoice = () => { voice = pickVoice(); };
  if (window.speechSynthesis) { loadVoice(); speechSynthesis.onvoiceschanged = loadVoice; }
  function stopSpeak() { if (window.speechSynthesis) speechSynthesis.cancel(); speaking = false; wave.hidden = true; stopBtn.hidden = true; }
  function say(text) {
    if (!voiceOn || !window.speechSynthesis || !text) return; stopSpeak();
    const parts = String(text).replace(/woddicrm\.org/gi, 'woddi c r m dot org').replace(/woddiinstitute\.com/gi, 'woddi institute dot com')
      .replace(/\bWDOS\b/g, 'W D O S').replace(/\bWNNN\b/g, 'W N N N').replace(/\bWGMN\b/g, 'W G M N').replace(/\bLGA\b/g, 'L G A').replace(/\bHQ\b/g, 'H Q')
      .match(/[^.!?]+[.!?]*/g) || [text];
    speaking = true; wave.hidden = false; stopBtn.hidden = false;
    parts.forEach((p, i) => { const u = new SpeechSynthesisUtterance(p.trim()); if (voice) { u.voice = voice; u.lang = voice.lang; } else u.lang = 'en-GB';
      u.rate = 0.96; u.pitch = 1.04; if (i === parts.length - 1) u.onend = () => { speaking = false; wave.hidden = true; stopBtn.hidden = true; }; speechSynthesis.speak(u); });
  }

  /* ---- asking ---- */
  function showThinking(q, name) { qEl.replaceChildren(name ? h('b', { text: name + ': ' }) : '', q); aEl.className = 'lqa__a'; aEl.replaceChildren(h('span', { class: 'lqa__orbw', role: 'status', 'aria-label': 'Thinking' }, h('span', { class: 'lqa__orb' }), h('span', { class: 'lqa__think', text: 'Thinking...' }))); badge.replaceChildren(); againBtn.hidden = true; }
  async function ask(text) {
    const q = String(text || '').trim(); if (q.length < 3 || busy) return; clearCount(); stopSpeak();
    busy = true; send.disabled = true; mic.disabled = true; const name = nameIn.value.trim();
    showThinking(q, name);
    try {
      const r = await api('/public/liveqa/' + encodeURIComponent(code) + '/ask', { text: q, name, history: history.slice(-3) });
      const who = r.name || name;
      qEl.replaceChildren(who ? h('b', { text: who + ': ' }) : '', q);
      aEl.textContent = r.answer; againBtn.hidden = false;
      badge.replaceChildren(r.answered ? h('span', { class: 'lqa__badge', text: 'Answered by WDOS' }) : h('span', { class: 'lqa__badge noted', text: 'Noted and sent to WODDI HQ · ' + r.ref }));
      history.push({ q, a: r.answer });
      hist.prepend(h('li', { onclick: () => { qEl.replaceChildren(who ? h('b', { text: who + ': ' }) : '', q); aEl.textContent = r.answer; say(r.answer); } }, h('b', { text: (who ? who + ': ' : '') + q }), h('span', { text: r.answer })));
      input.value = ''; nameIn.value = ''; heard.textContent = '';
      say(r.answer);
    } catch (e) {
      aEl.textContent = 'Sorry, WDOS could not answer just now. Please check the internet connection and ask again.'; badge.replaceChildren(h('span', { class: 'lqa__err', text: e.message || '' }));
    } finally { busy = false; send.disabled = false; mic.disabled = false; }
  }
  send.onclick = () => ask(input.value);
  input.addEventListener('keydown', (e) => { if (e.key === 'Enter') ask(input.value); });
  input.addEventListener('input', clearCount); input.addEventListener('focus', clearCount);

  /* ---- voice in: Nigerian English first; the words heard are shown, then sent after a short count unless someone edits them ---- */
  function clearCount() { if (countdown) { clearInterval(countdown); countdown = null; if (heard.dataset.counting) { heard.textContent = 'Edit your question if needed, then tap Ask.'; delete heard.dataset.counting; } } }
  function startCount() {
    let n = 4; heard.dataset.counting = '1';
    const tick = () => { heard.replaceChildren('I heard: ', h('b', { text: '"' + input.value + '"' }), '  Sending in ' + n + '... (tap the box to correct it)'); n--; if (n < 0) { clearInterval(countdown); countdown = null; delete heard.dataset.counting; ask(input.value); } };
    tick(); countdown = setInterval(tick, 1000);
  }
  const SR = window.SpeechRecognition || window.webkitSpeechRecognition; let rec = null, listening = false;
  if (!SR) { micT.textContent = 'Voice not available: type below'; mic.disabled = true; }
  mic.onclick = () => {
    if (!SR || busy) return;
    if (listening) { rec && rec.stop(); return; }
    stopSpeak(); clearCount();
    rec = new SR(); rec.lang = 'en-NG'; rec.interimResults = true; rec.continuous = false; rec.maxAlternatives = 1;
    let finalText = '';
    rec.onstart = () => { listening = true; mic.classList.add('on'); micT.textContent = 'Listening... tap to stop'; heard.textContent = 'Speak now.'; };
    rec.onresult = (e) => { let interim = ''; for (let i = e.resultIndex; i < e.results.length; i++) { const r = e.results[i]; if (r.isFinal) finalText += r[0].transcript; else interim += r[0].transcript; }
      input.value = (finalText + ' ' + interim).trim(); heard.replaceChildren('Hearing: ', h('b', { text: input.value })); };
    rec.onerror = (e) => { heard.textContent = e.error === 'not-allowed' ? 'Allow the microphone for this page (the icon in the address bar), or type your question.' : e.error === 'no-speech' ? 'I did not hear anything. Tap the microphone and speak a little closer.' : 'The microphone stopped. Tap it again, or type your question.'; if (e.error === 'language-not-supported') rec.lang = 'en-GB'; };
    rec.onend = () => { listening = false; mic.classList.remove('on'); micT.textContent = 'Tap and ask';
      const v = input.value.trim(); if (v.length >= 3) { const m = v.match(/^my name is\s+([A-Za-z'-]{2,20})\b/i); if (m && !nameIn.value) nameIn.value = m[1][0].toUpperCase() + m[1].slice(1); startCount(); } };      // only "my name is": "I am from Owerri" must not name her "from"; the AI picks names up too
    try { rec.start(); } catch (e) { heard.textContent = 'The microphone could not start. Type your question instead.'; }
  };
}
