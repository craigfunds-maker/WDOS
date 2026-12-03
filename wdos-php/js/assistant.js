/* v109.71: the WDOS voice assistant, on the HQ dashboard and on every leadership dashboard. Tap the microphone and speak, or type.
 * v109.72 (Azeez, 3 Dec): designed like a conversation, and it talks back. Every answer is read aloud in her language (on by default,
 * switched off with the speaker button), each answer has its own play button, and suggestion chips start a conversation in one tap.
 * It listens in the language she chose for WDOS, answers from WDOS's own records inside her area, and acts: opens a page, rings a
 * person, or starts a group call. */
import { h, t, icon, toast, i18n } from './ui.js';
import { api } from './api.js';
import { app, go } from './app.js';

const SPEECH = { en: 'en-GB', fr: 'fr-FR', pt: 'pt-PT', ar: 'ar-SA', sw: 'sw-KE', ha: 'ha-NG', yo: 'yo-NG', ig: 'ig-NG' };
const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
const CHIPS_HQ = ['Structure for all Nigerians', 'Which leadership positions are vacant?', 'How many volunteer leaders do I have in Lagos?', 'How are we doing?', 'Which state has the most leaders?', 'Open HQ task assignments'];
const CHIPS_LEAD = ['When is my report due?', 'What tasks do I have?', 'Which seats are vacant in my area?', 'How many leaders are in my area?', 'How am I doing?', 'Take me to meetings'];
let mounted = false;

/* the best voice the device has for her language: a natural or Google voice first */
function bestVoice(lang) {
  const vs = ('speechSynthesis' in window) ? speechSynthesis.getVoices() : []; const want = (SPEECH[lang] || 'en-GB').toLowerCase(); const two = want.slice(0, 2);
  const mine = vs.filter((v) => (v.lang || '').toLowerCase().replace('_', '-').startsWith(two));
  const score = (v) => (/natural|neural|online/i.test(v.name) ? 4 : 0) + (/google/i.test(v.name) ? 3 : 0) + ((v.lang || '').toLowerCase() === want ? 2 : 0) + (/female|zira|aria|jenny|libby|sonia|hazel|susan/i.test(v.name) ? 1 : 0);
  return mine.sort((a, b) => score(b) - score(a))[0] || null;
}
if ('speechSynthesis' in window) { try { speechSynthesis.getVoices(); speechSynthesis.onvoiceschanged = () => speechSynthesis.getVoices(); } catch { /* none */ } }
let speakingBtn = null;
function stopSpeaking() { try { speechSynthesis.cancel(); } catch { /* none */ } if (speakingBtn) { speakingBtn.classList.remove('is-on'); speakingBtn = null; } }
function speak(text, lang, btn) {
  stopSpeaking();
  if (!('speechSynthesis' in window) || !text) { toast(t('This device cannot read aloud'), t('The answer is on the screen.'), 'bad'); return; }
  const clean = String(text).replace(/\bWDOS\b/g, 'W Doss').replace(/[•#*]/g, '');
  const v = bestVoice(lang);
  if (!v && lang !== 'en') toast(t('This device has no voice for your language yet'), t('The answer is on the screen.'));
  // long answers are read sentence by sentence (one long utterance stops halfway in some browsers)
  const parts = clean.match(/[^.!?؟]+[.!?؟]*/g) || [clean];
  if (btn) { speakingBtn = btn; btn.classList.add('is-on'); }
  parts.forEach((p, i) => { const u = new SpeechSynthesisUtterance(p.trim()); u.lang = v ? v.lang : (SPEECH[lang] || 'en-GB'); if (v) u.voice = v; u.rate = 0.95;
    if (i === parts.length - 1) { u.onend = () => { if (btn) btn.classList.remove('is-on'); if (speakingBtn === btn) speakingBtn = null; }; u.onerror = u.onend; }
    speechSynthesis.speak(u); });
}

export function mountAssistant() {
  if (mounted || document.getElementById('wdos-assistant')) return; mounted = true;
  let talk = true; try { talk = localStorage.getItem('wdos.asst.say') !== '0'; } catch { /* private mode */ }
  const log = h('div', { class: 'asst__log', 'aria-live': 'polite' });
  const input = h('input', { class: 'asst__input', type: 'text', maxlength: 400, placeholder: t('Ask WDOS anything…'), 'aria-label': t('Your question') });
  const micBtn = h('button', { class: 'asst__mic', type: 'button', 'aria-label': t('Speak your question'), title: t('Speak your question'), hidden: !Rec }, icon('mic', 22));
  const send = h('button', { class: 'asst__send', type: 'button', 'aria-label': t('Ask') }, icon('send', 18));
  const voiceBtn = h('button', { class: 'asst__hbtn' + (talk ? ' is-on' : ''), type: 'button', 'aria-pressed': String(talk), title: t('Read answers aloud') }, icon('volume', 18), h('span', { text: talk ? t('Voice on') : t('Voice off') }));
  voiceBtn.addEventListener('click', () => { talk = !talk; voiceBtn.classList.toggle('is-on', talk); voiceBtn.setAttribute('aria-pressed', String(talk)); voiceBtn.lastChild.textContent = talk ? t('Voice on') : t('Voice off'); if (!talk) stopSpeaking(); try { localStorage.setItem('wdos.asst.say', talk ? '1' : '0'); } catch { /* ignore */ } });
  const status = h('div', { class: 'asst__status', hidden: true }, h('span', { class: 'asst__wave' }, h('i'), h('i'), h('i'), h('i'), h('i')), h('span', { text: t('Listening… speak now') }));
  const chips = h('div', { class: 'asst__chips' }, (app.user && app.user.is_hq ? CHIPS_HQ : CHIPS_LEAD).map((c) => h('button', { class: 'asst__chip', type: 'button', onclick: () => ask(t(c)) }, t(c))));
  const panel = h('section', { class: 'asst__panel', role: 'dialog', 'aria-label': t('WDOS assistant'), hidden: true },
    h('header', { class: 'asst__head' }, h('div', { class: 'asst__orb' }, icon('spark', 20)),
      h('div', { class: 'grow' }, h('b', { text: t('Ask WDOS') }), h('small', { text: t('AI assistant · answers from your live WDOS records') })),
      voiceBtn, h('button', { class: 'asst__hbtn asst__x', type: 'button', 'aria-label': t('Close'), onclick: () => { panel.hidden = true; stopSpeaking(); } }, icon('x', 18))),
    log, status,
    h('footer', { class: 'asst__foot' }, micBtn, h('div', { class: 'asst__field' }, input, send)),
    !Rec ? h('small', { class: 'asst__note', text: t('This browser cannot listen. Type your question instead.') }) : null);
  const fab = h('button', { class: 'asst__fab', type: 'button', 'aria-label': t('Ask WDOS'), title: t('Ask WDOS'), onclick: () => { panel.hidden = !panel.hidden; if (!panel.hidden) { if (!log.firstChild) hello(); input.focus(); } else stopSpeaking(); } }, icon('spark', 24), h('span', { class: 'asst__fabl', text: t('Ask WDOS') }));
  document.body.append(h('div', { id: 'wdos-assistant' }, panel, fab));

  const scroll = () => { log.scrollTop = log.scrollHeight; };
  const mine = (text) => { log.append(h('div', { class: 'asst__row asst__row--me' }, h('div', { class: 'asst__b asst__b--me', text }))); scroll(); };
  const theirs = (text) => { const body = h('div', { class: 'asst__txt', text }); const play = h('button', { class: 'asst__play', type: 'button', title: t('Listen'), 'aria-label': t('Listen') }, icon('volume', 15), h('span', { text: t('Listen') }));
    const b = h('div', { class: 'asst__b' }, body, h('div', { class: 'asst__tools' }, play)); play.addEventListener('click', () => { if (play.classList.contains('is-on')) stopSpeaking(); else speak(body.textContent, i18n.lang, play); });
    log.append(h('div', { class: 'asst__row' }, h('div', { class: 'asst__av' }, icon('spark', 14)), b)); scroll(); return { b, body, play }; };
  function hello() {
    const name = (app.user && app.user.first_name) || '';
    theirs(t('Hello') + (name ? ' ' + name : '') + '! ' + t('Ask me about your leaders, vacant seats, chapters, reports and tasks, or tell me to open a page or call someone. Speak or type in your language.'));
    log.append(chips); scroll();
  }
  async function act(a) {
    if (!a) return;
    if (a.type === 'navigate') { go(a.to); if (window.innerWidth < 700) panel.hidden = true; return; }
    if (a.type === 'call') { const m = await import('./pages/calls.js'); panel.hidden = true; m.ring(a.to, a.name, ''); return; }
    if (a.type === 'group_call') { const m = await import('./pages/calls.js'); panel.hidden = true; m.groupCall(a.people); }
  }
  const history = [];      // this conversation, so follow-up questions are understood
  async function ask(text) {
    text = String(text || '').trim(); if (!text) return; input.value = ''; if (chips.isConnected) chips.remove(); stopSpeaking(); mine(text);
    const w = theirs(''); w.body.replaceChildren(h('span', { class: 'asst__dots' }, h('i'), h('i'), h('i'))); w.play.hidden = true;
    let r; try { r = await api('/assistant/ask', { text, lang: i18n.lang, history: history.slice(-6) }); } catch (e) { w.body.textContent = e.message; return; }
    history.push({ who: 'me', text }, { who: 'wdos', text: r.answer });
    w.body.textContent = r.answer; w.play.hidden = false;
    const tools = w.b.querySelector('.asst__tools');
    if (r.link) tools.prepend(h('a', { class: 'asst__link', href: r.link.to, onclick: () => { if (window.innerWidth < 700) panel.hidden = true; } }, r.link.label, ' ›'));
    if (r.action && r.action.type !== 'navigate') tools.prepend(h('span', { class: 'asst__tag', text: r.action.type === 'call' ? t('Calling…') : t('Starting a group call…') }));
    scroll();
    if (talk) speak(r.answer, r.lang || i18n.lang, w.play);
    if (r.action) setTimeout(() => act(r.action), talk && r.action.type !== 'navigate' ? 1200 : 400);
  }
  send.addEventListener('click', () => ask(input.value)); input.addEventListener('keydown', (e) => { if (e.key === 'Enter') ask(input.value); });
  let rec = null;
  micBtn.addEventListener('click', () => {
    if (!Rec) return;
    if (rec) { rec.stop(); return; }
    stopSpeaking();
    rec = new Rec(); rec.lang = SPEECH[i18n.lang] || 'en-GB'; rec.interimResults = true; rec.maxAlternatives = 1;
    micBtn.classList.add('is-on'); status.hidden = false;
    rec.onresult = (e) => { const r = e.results[e.results.length - 1]; input.value = r[0].transcript; if (r.isFinal) ask(r[0].transcript); };
    rec.onerror = (e) => { if (e.error === 'not-allowed') toast(t('WDOS cannot use your microphone'), t('Allow the microphone for woddicrm.org in your browser settings, then try again.'), 'bad'); else if (e.error === 'language-not-supported') toast(t('This phone cannot listen in your language yet'), t('Type your question instead.'), 'bad'); };
    rec.onend = () => { rec = null; micBtn.classList.remove('is-on'); status.hidden = true; };
    try { rec.start(); } catch { rec = null; micBtn.classList.remove('is-on'); status.hidden = true; }
  });
}
