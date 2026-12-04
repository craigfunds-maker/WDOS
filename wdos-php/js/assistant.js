/* v109.71: the WDOS voice assistant, on the HQ dashboard and on every leadership dashboard. Tap the microphone and speak, or type.
 * v109.72 (Azeez, 3 Dec): designed like a conversation, and it talks back. Every answer is read aloud in her language (on by default,
 * switched off with the speaker button), each answer has its own play button, and suggestion chips start a conversation in one tap.
 * It listens in the language she chose for WDOS, answers from WDOS's own records inside her area, and acts: opens a page, rings a
 * person, or starts a group call. */
import { h, t, icon, toast, i18n, sayAloud, stopSay, speakerList, speakerChoice } from './ui.js';
import { api } from './api.js';
import { app, go } from './app.js';

const SPEECH = { en: 'en-GB', fr: 'fr-FR', pt: 'pt-PT', ar: 'ar-SA', sw: 'sw-KE', ha: 'ha-NG', yo: 'yo-NG', ig: 'ig-NG' };
const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
const CHIPS_HQ = ['How many leaders have never signed in?', 'Structure for all Nigerians', 'Which leadership positions are vacant?', 'How many volunteer leaders do I have in Lagos?', 'How are we doing?', 'Which state has the most leaders?', 'Open HQ task assignments'];
const CHIPS_LEAD = ['How do I submit my monthly report?', 'Have I answered the meeting invitation?', 'When is my report due?', 'What tasks do I have?', 'Which seats are vacant in my area?', 'How many leaders are in my area?', 'How am I doing?', 'Take me to meetings'];
let mounted = false;

let speakingBtn = null;
function stopSpeaking() { stopSay(); if (speakingBtn) { speakingBtn.classList.remove('is-on'); speakingBtn = null; } }
/* v109.75: read aloud through WDOS's one reader (ui.js sayAloud): the clearest voice on the device, sentence by sentence, and a
   clear message when the device stays silent */
function speak(text, lang, btn) {
  stopSpeaking(); if (!text) return;
  if (btn) { speakingBtn = btn; btn.classList.add('is-on'); }
  if (!sayAloud(text, lang, () => { if (btn) btn.classList.remove('is-on'); if (speakingBtn === btn) speakingBtn = null; }) && btn) btn.classList.remove('is-on');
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
  // v109.78: choose the speaker WDOS talks through (shown when this computer has more than one)
  const speakerSel = h('select', { class: 'asst__speaker', 'aria-label': t('Speaker'), title: t('Speaker WDOS talks through'), hidden: true });
  const fillSpeakers = async () => { const outs = (await speakerList()).filter((o) => o.deviceId !== 'default' && o.label); if (outs.length < 2 || !('setSinkId' in HTMLMediaElement.prototype)) { speakerSel.hidden = true; return; }
    const cur = speakerChoice(); speakerSel.replaceChildren(h('option', { value: '', text: t('Speaker: automatic') }), ...outs.map((o) => h('option', { value: o.deviceId, text: o.label.replace(/\s*\([0-9a-f]{4}:[0-9a-f]{4}\)$/i, '') }))); speakerSel.value = outs.some((o) => o.deviceId === cur) ? cur : ''; speakerSel.hidden = false; };
  speakerSel.addEventListener('change', () => { speakerChoice(speakerSel.value); sayAloud(t('This is the speaker I will use.'), i18n.lang); });
  try { navigator.mediaDevices.addEventListener('devicechange', fillSpeakers); } catch { /* none */ } fillSpeakers();
  const status = h('div', { class: 'asst__status', hidden: true }, h('span', { class: 'asst__wave' }, h('i'), h('i'), h('i'), h('i'), h('i')), h('span', { class: 'asst__statustext', text: t('Listening… speak now') }));
  const chips = h('div', { class: 'asst__chips' }, (app.user && app.user.is_hq ? CHIPS_HQ : CHIPS_LEAD).map((c) => h('button', { class: 'asst__chip', type: 'button', onclick: () => ask(t(c)) }, t(c))));
  const panel = h('section', { class: 'asst__panel', role: 'dialog', 'aria-label': t('WDOS assistant'), hidden: true },
    h('header', { class: 'asst__head' }, h('div', { class: 'asst__orb' }, icon('spark', 20)),
      h('div', { class: 'grow' }, h('b', { text: t('Ask WDOS') }), h('small', { text: t('AI assistant · answers from your live WDOS records') })),
      speakerSel, voiceBtn, h('button', { class: 'asst__hbtn asst__x', type: 'button', 'aria-label': t('Close'), onclick: () => { panel.hidden = true; stopSpeaking(); } }, icon('x', 18))),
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
    theirs(t('Hello') + (name ? ' ' + name : '') + '! ' + t('Ask me anything about WDOS and your work: how to do something, your meetings, reports, tasks, leaders, seats and chapters. I can also open a page or call someone. Speak or type in your language.'));
    log.append(chips); scroll();
  }
  async function act(a) {
    if (!a) return;
    if (a.type === 'navigate') { go(a.to); if (window.innerWidth < 700) panel.hidden = true; return; }
    if (a.type === 'call') { const m = await import('./pages/calls.js'); panel.hidden = true; m.ring(a.to, a.name, ''); return; }
    if (a.type === 'group_call') { const m = await import('./pages/calls.js'); panel.hidden = true; m.groupCall(a.people); }
  }
  /* v109.101: a thumbs up or down on an answer. Helpful "how do I" answers guide the next similar question; an unhelpful one goes to HQ,
   * who can teach the right answer. She is told HQ will see it. */
  const rate = (question, r) => {
    const box = h('span', { class: 'asst__rate' });
    const send = async (rating, note) => { box.replaceChildren(h('small', { class: 'faint', text: t('Thank you.') }));
      try { await api('/assistant/feedback', { question, answer: r.answer, intent: r.intent || '', rating, note: note || '', lang: r.lang || i18n.lang }); } catch { /* the answer stands either way */ } };
    const up = h('button', { class: 'asst__play', type: 'button', title: t('Helpful'), 'aria-label': t('Helpful'), onclick: () => send(1) }, '👍');
    const down = h('button', { class: 'asst__play', type: 'button', title: t('Not helpful'), 'aria-label': t('Not helpful'), onclick: () => {
      const inp = h('input', { class: 'asst__input', type: 'text', maxlength: 400, placeholder: t('What was wrong or missing? (optional)'), style: 'min-width:180px' });
      box.replaceChildren(h('div', { style: 'display:grid;gap:6px;width:100%' }, h('small', { class: 'faint', text: t('WODDI HQ will see your question and this answer, so it can teach Ask WDOS the right one.') }), inp,
        h('div', { style: 'display:flex;gap:6px' }, h('button', { class: 'btn btn--s', type: 'button', onclick: () => send(-1, inp.value) }, t('Send')), h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => box.replaceChildren(up, down) }, t('Cancel'))))); inp.focus(); scroll(); } }, '👎');
    box.append(up, down); return box;
  };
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
    if (!r.action) tools.append(rate(text, r));      // v109.101: was this helpful?
    scroll();
    if (talk) speak(r.answer, r.lang || i18n.lang, w.play);
    if (r.action) setTimeout(() => act(r.action), talk && r.action.type !== 'navigate' ? 1200 : 400);
  }
  send.addEventListener('click', () => ask(input.value)); input.addEventListener('keydown', (e) => { if (e.key === 'Enter') ask(input.value); });
  /* v109.100 (Azeez, 4 Dec 2026, "the mic doesnt work for the ask wdos"): the microphone used to switch itself off with no word of why
   * (only "not allowed" was ever reported). Now WDOS says "Getting the microphone ready" until the browser is really listening, says
   * exactly why listening stopped (nothing heard, another app holding the microphone, the speech service unreachable), tries once more
   * by itself when the connection drops, and asks the words it already heard if listening ends before the last word is confirmed. */
  let rec = null;
  const say = (txt) => { const el = status.querySelector('.asst__statustext'); if (el) el.textContent = txt; };
  const listen = (retry) => {
    stopSpeaking();
    let heard = '', asked = false, err = '', userStop = false;
    const r = new Rec(); rec = r; r.lang = SPEECH[i18n.lang] || 'en-GB'; r.interimResults = true; r.maxAlternatives = 1;
    r.wdosStop = () => { userStop = true; try { r.stop(); } catch { /* already stopped */ } };
    micBtn.classList.add('is-on'); status.hidden = false; say(t('Getting the microphone ready…'));
    r.onaudiostart = () => say(t('Listening… speak now'));
    r.onresult = (e) => { const x = e.results[e.results.length - 1]; heard = x[0].transcript; input.value = heard; if (x.isFinal && !asked) { asked = true; ask(heard); } };
    r.onerror = (e) => { err = e.error; };
    r.onend = () => {
      rec = null; micBtn.classList.remove('is-on'); status.hidden = true;
      if (!asked && heard.trim()) { asked = true; ask(heard.trim()); return; }      // the last word was not confirmed, but she spoke
      if (asked || userStop || err === 'aborted') return;
      if (err === 'network' && !retry) { listen(true); return; }
      if (err === 'not-allowed' || err === 'service-not-allowed') toast(t('WDOS cannot use your microphone'), t('Allow the microphone for woddicrm.org in your browser settings, then try again.'), 'bad');
      else if (err === 'language-not-supported') toast(t('This phone cannot listen in your language yet'), t('Type your question instead.'), 'bad');
      else if (err === 'audio-capture') toast(t('No sound reached WDOS from your microphone'), t('Another app may be using the microphone, such as a screen recorder or a live-translation app. Stop its recording or close it, then try again.'), 'bad');
      else if (err === 'network') toast(t('The listening service could not be reached'), t('Your browser turns speech into text online, and the connection dropped. Try again, or type your question.'), 'bad');
      else toast(t('WDOS did not hear anything'), t('Press the microphone, wait for "Listening… speak now", then speak. Check that the microphone is not muted.'), 'bad');
    };
    try { r.start(); } catch { rec = null; micBtn.classList.remove('is-on'); status.hidden = true; toast(t('Listening could not start'), t('Try again, or type your question.'), 'bad'); }
  };
  micBtn.addEventListener('click', () => {
    if (!Rec) return;
    if (rec) { rec.wdosStop(); return; }
    listen(false);
  });
}
