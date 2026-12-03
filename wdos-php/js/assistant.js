/* v109.71: the WDOS voice assistant, on the HQ dashboard and on every leadership dashboard. Tap the microphone and speak, or type.
 * It listens in the language she chose for WDOS, answers from WDOS's own records inside her area, reads the answer aloud in that
 * language where the phone has a voice for it, and acts: opens a page, rings a person, or starts a group call. */
import { h, t, icon, toast, i18n } from './ui.js';
import { api } from './api.js';
import { go } from './app.js';

const SPEECH = { en: 'en-NG', fr: 'fr-FR', pt: 'pt-PT', ar: 'ar-SA', sw: 'sw-KE', ha: 'ha-NG', yo: 'yo-NG', ig: 'ig-NG' };
const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
let mounted = false;

function speak(text, lang) {
  try {
    if (!('speechSynthesis' in window) || !text) return;
    speechSynthesis.cancel(); const u = new SpeechSynthesisUtterance(text); u.lang = SPEECH[lang] || 'en-GB';
    const v = speechSynthesis.getVoices().find((x) => x.lang && x.lang.toLowerCase().startsWith(lang)); if (v) u.voice = v;
    speechSynthesis.speak(u);
  } catch { /* the written answer stays on screen */ }
}

export function mountAssistant() {
  if (mounted || document.getElementById('wdos-assistant')) return; mounted = true;
  const log = h('div', { class: 'asst__log', 'aria-live': 'polite' });
  const input = h('input', { class: 'input', type: 'text', maxlength: 400, placeholder: t('Ask WDOS, or tap the microphone'), 'aria-label': t('Your question') });
  const say = h('input', { type: 'checkbox', checked: true }); try { say.checked = localStorage.getItem('wdos.asst.say') !== '0'; } catch { /* private mode */ }
  say.addEventListener('change', () => { try { localStorage.setItem('wdos.asst.say', say.checked ? '1' : '0'); } catch { /* ignore */ } });
  const micBtn = h('button', { class: 'btn btn--lime asst__mic', type: 'button', 'aria-label': t('Speak'), hidden: !Rec }, icon('mic', 20));
  const send = h('button', { class: 'btn btn--s', type: 'button' }, t('Ask'));
  const panel = h('section', { class: 'asst__panel card', role: 'dialog', 'aria-label': t('WDOS assistant'), hidden: true },
    h('div', { class: 'card__body', style: 'display:grid;gap:10px' },
      h('div', { style: 'display:flex;align-items:center;gap:8px;flex-wrap:nowrap' }, h('b', { style: 'flex:1;display:flex;gap:6px;align-items:center' }, icon('spark', 18), t('WDOS assistant')), h('button', { class: 'btn btn--ghost btn--s', type: 'button', 'aria-label': t('Close'), onclick: () => { panel.hidden = true; } }, icon('x', 16))),
      log, h('div', { style: 'display:flex;gap:8px;align-items:center' }, micBtn, input, send),
      h('label', { class: 'check', style: 'font-size:13px' }, say, h('span', { text: t('Read the answers aloud') })),
      !Rec ? h('small', { class: 'faint', text: t('This browser cannot listen. Type your question instead.') }) : null));
  const fab = h('button', { class: 'asst__fab', type: 'button', 'aria-label': t('WDOS assistant'), title: t('WDOS assistant'), onclick: () => { panel.hidden = !panel.hidden; if (!panel.hidden) { if (!log.firstChild) hello(); input.focus(); } } }, icon('mic', 24));
  document.body.append(h('div', { id: 'wdos-assistant' }, panel, fab));

  const bubble = (text, me) => { const b = h('div', { class: 'asst__b' + (me ? ' asst__b--me' : '') }, text); log.append(b); log.scrollTop = log.scrollHeight; return b; };
  function hello() { api('/assistant/examples').then((r) => bubble(t('You can ask, for example:') + ' ' + r.examples.slice(0, 4).map((x) => '“' + t(x) + '”').join(' · '))).catch(() => {}); }

  async function act(a) {
    if (!a) return;
    if (a.type === 'navigate') { panel.hidden = true; go(a.to); return; }
    if (a.type === 'call') { const m = await import('./pages/calls.js'); panel.hidden = true; m.ring(a.to, a.name, ''); return; }
    if (a.type === 'group_call') { const m = await import('./pages/calls.js'); panel.hidden = true; m.groupCall(a.people); }
  }
  async function ask(text) {
    text = String(text || '').trim(); if (!text) return; input.value = ''; bubble(text, true);
    const wait = bubble(t('Thinking…'));
    let r; try { r = await api('/assistant/ask', { text, lang: i18n.lang, history: history.slice(-6) }); } catch (e) { wait.textContent = e.message; return; }
    history.push({ who: 'me', text }, { who: 'wdos', text: r.answer });
    wait.textContent = r.answer;
    if (r.link) wait.append(h('div', {}, h('a', { href: r.link.to, onclick: () => { panel.hidden = true; }, text: r.link.label })));
    if (say.checked) speak(r.answer, r.lang || i18n.lang);
    if (r.action) setTimeout(() => act(r.action), say.checked && r.action.type !== 'navigate' ? 900 : 300);
  }
  send.addEventListener('click', () => ask(input.value)); input.addEventListener('keydown', (e) => { if (e.key === 'Enter') ask(input.value); });
  const history = [];      // this conversation, so follow-up questions are understood
  let rec = null;
  micBtn.addEventListener('click', () => {
    if (!Rec) return;
    if (rec) { rec.stop(); return; }
    try { speechSynthesis.cancel(); } catch { /* none */ }
    rec = new Rec(); rec.lang = SPEECH[i18n.lang] || 'en-GB'; rec.interimResults = true; rec.maxAlternatives = 1;
    micBtn.classList.add('is-on'); input.placeholder = t('Listening…');
    rec.onresult = (e) => { const r = e.results[e.results.length - 1]; input.value = r[0].transcript; if (r.isFinal) ask(r[0].transcript); };
    rec.onerror = (e) => { if (e.error === 'not-allowed') toast(t('WDOS cannot use your microphone'), t('Allow the microphone for woddicrm.org in your browser settings, then try again.'), 'bad'); else if (e.error === 'language-not-supported') toast(t('This phone cannot listen in your language yet'), t('Type your question instead.'), 'bad'); };
    rec.onend = () => { rec = null; micBtn.classList.remove('is-on'); input.placeholder = t('Ask WDOS, or tap the microphone'); };
    try { rec.start(); } catch { rec = null; micBtn.classList.remove('is-on'); }
  });
}
