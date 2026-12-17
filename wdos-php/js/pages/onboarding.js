/* Appointment acceptance and guided onboarding.
 * v109.120 (Azeez, 17 Dec 2026): "make the onboarding very easy, something they should be able to finish in a go … encourage them,
 * make it interesting, a little joke in between wouldn't be bad." Each step now shows the key points in a few lines, with the full
 * document one tap away for anyone who wants it. No timers and no forced scrolling: one tap moves her on. Her reporting line is shown
 * on the step itself, the declaration is a yes or no, and each step finished brings a word of encouragement and a light joke.
 * Everything calls her by her first name. */
import { h, card, sk, empty, fmtDate, toast, docReader, t, tf } from '../ui.js';
import { api } from '../api.js';
import { app, refreshUser, go } from '../app.js';

/* The key points of each step, from the Volunteer Leadership Manual, the Code of Conduct and the Volunteer Leadership Agreement.
 * Keys are the step codes in use (the live list and the starter list). */
const KEY = {
  role: ['You serve as a volunteer: no salary, but real impact on women and young women.', 'Your role: grow membership, run programmes, communicate and report, with a deputy or assistant beside you.', 'You never lead alone. Your title, your area and your team are on your dashboard.'],
  leadership_manual: ['You serve as a volunteer: no salary, but real impact on women and young women.', 'WGMN serves women and mothers; WNNN serves girls and young women.', 'Every leader recruits members, runs programmes, communicates and reports.'],
  pack: ['WODDI, The Nurturer, raises women and young women across Africa.', 'WGMN serves women and mothers; WNNN serves girls and young women.', 'Every leader recruits members, runs programmes, communicates and reports on time.'],
  conduct: ['Lead with integrity, respect, service, accountability and care.', 'Communicate kindly and clearly through official WODDI channels.', 'Report honestly and on time, and handle any WODDI resources openly.'],
  code_of_conduct: ['Lead with integrity, respect, service, accountability and care.', 'Communicate kindly and clearly through official WODDI channels.', 'Report honestly and on time, and handle any WODDI resources openly.'],
  safeguarding: ['The safety of members, especially young women and minors, always comes first.', 'Never ignore a safeguarding concern: report it straight away through your leadership.', 'Keep every conversation with members visible, accountable and appropriate.'],
  confidentiality: ['Member names, phone numbers and records are for WODDI service only.', 'Never copy, sell or share member information outside WODDI, even after your service ends.', 'Speak for WODDI to the media or partners only when your leadership has agreed.'],
  volunteer_agreement: ['Your service is voluntary, and you give the time your role really needs.', 'Members’ safety comes first, and member information stays confidential.', 'Use your correct title and represent WODDI truthfully.'],
  protocol: ['Reports go up the line: chapter, LGA, state, country, HQ. Directives come down the same way.', 'Use WDOS and the official WODDI groups for WODDI business.', 'Answer messages promptly and kindly. A quick "received" goes a long way.'],
};
/* A word of encouragement and a light joke after each step, in turn. */
const CHEERS = [
  'One down! You read that faster than jollof disappears at a party.',
  'Well done! Even your phone is proud of you, and phones are hard to impress.',
  'Brilliant! You are moving faster than news in a family WhatsApp group.',
  'Halfway there! Take a sip of water, or tea. We do not judge.',
  'Excellent! Your members are lucky to have you. They just do not know it yet.',
  'Superb! At this speed you will finish before the kettle boils.',
  'Almost there! One more step and you can do your victory dance.',
  'Wonderful! Leadership looks good on you.',
];

export async function render(root, params) {
  if (params.appointment) return appointment(root);
  const box = h('div', { style: 'display:grid;gap:20px' }, h('div', { class: 'card' }, sk.rows(4))); root.append(box);
  let cheer = null;      // the encouragement shown above the next step
  async function draw() {
    let d; try { d = await api('/onboarding' + (params.user ? '?user=' + params.user : '')); } catch (e) { box.replaceChildren(h('div', { class: 'card' }, empty('x', 'Onboarding did not load', e.message))); return; }
    const steps = d.steps, done = steps.filter((s) => s.done_at).length, left = steps.filter((s) => s.required && !s.done_at).length; const parts = [];
    const first = d.first_name || (app.user && app.user.first_name) || '';
    const mins = Math.max(1, Math.ceil(left * 0.5));
    parts.push(h('section', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:12px' },
      h('h2', { class: 'display', style: 'font-size:24px;margin:0', text: d.read_only ? t('Onboarding record') : left ? (first ? tf('Welcome, {1}!', first) : t('Your onboarding')) : t('Onboarding complete') }),
      h('p', { class: 'muted', style: 'margin:0', text: d.read_only ? d.who : left ? tf('{1} short steps, about {2} minutes in all. Each one shows the key points; tap the button and you are on to the next. You can do it all now, in one go.', left, mins) : t('Every required step is finished and your full workspace is open.') }),
      h('div', { style: 'display:flex;gap:12px;align-items:center' }, h('div', { class: 'pbar' }, h('span', { style: `width:${steps.length ? Math.round((done / steps.length) * 100) : 0}%` })), h('b', { class: 'num', text: `${done}/${steps.length}` })),
      h('div', { class: 'dots' }, steps.map((s, i) => h('span', { class: 'dot' + (s.done_at ? ' is-done' : ''), title: `${i + 1}. ${s.title}`, text: s.done_at ? '✓' : String(i + 1) }))),
      d.starter && app.user.is_hq ? h('p', { class: 'faint', style: 'margin:0;font-size:13.5px', text: 'These are the starter steps. Load the approved step list from the current WDOS on the setup page, section 8.' }) : null)));
    if (cheer && left) parts.push(h('div', { class: 'card nudge', role: 'status' }, h('div', { class: 'card__body', style: 'display:flex;gap:12px;align-items:center' }, h('span', { style: 'font-size:26px', 'aria-hidden': 'true', text: '🎉' }), h('b', { text: cheer }))));
    const cur = d.read_only ? null : steps.find((s) => !s.done_at);
    if (cur) parts.push(stepCard(cur, steps.indexOf(cur) + 1, steps.length, d, async () => { cheer = t(CHEERS[done % CHEERS.length]); await refreshUser().catch(() => {}); await draw(); window.scrollTo({ top: 0, behavior: 'smooth' }); }));
    else if (!d.read_only) parts.push(h('section', { class: 'card nudge' }, h('div', { class: 'card__body', style: 'display:grid;gap:12px;justify-items:start' }, h('span', { style: 'font-size:40px', 'aria-hidden': 'true', text: '🎊' }),
      h('h3', { style: 'margin:0', text: first ? tf('Congratulations, {1}! You are fully onboarded.', first) : t('Congratulations! You are fully onboarded.') }),
      h('p', { class: 'muted', style: 'margin:0', text: t('Go and nurture greatness. WODDI is proud of you, and your members are about to find out why.') }),
      h('a', { class: 'btn', href: '#/', text: t('Go to my dashboard') }))));
    parts.push(card(d.read_only ? 'Record' : 'My onboarding record', null, h('div', { class: 'list' }, steps.map((s) => h('div', {}, h('span', { class: 'dot' + (s.done_at ? ' is-done' : ''), text: s.done_at ? '✓' : String(s.seq) }), h('div', { class: 'grow' }, h('b', { text: s.title }), s.note && d.read_only ? h('small', { text: 'Declared: ' + s.note }) : null), h('small', { style: 'flex:none', text: s.done_at ? fmtDate(s.done_at) : t('Not yet') }))))));
    box.replaceChildren(...parts);
  }
  draw();
}

function stepCard(s, n, of, d, done) {
  try { localStorage.removeItem('wdos.ob.back'); } catch { /* private mode */ }
  const started = Date.now(); const secs = () => Math.round((Date.now() - started) / 1000);
  let note = '';
  const save = async (btn, value) => { btn.disabled = true; note = value ?? note;
    try { await api('/onboarding/' + s.code, { seconds: secs(), reached_end: true, note }); toast(t('Step done'), s.title, 'ok'); done(); } catch (e) { toast(t('Not saved'), e.message, 'bad'); btn.disabled = false; } };
  const next = h('button', { class: 'btn btn--lime', type: 'button' }, n === of ? t('Finish my onboarding') : t('Got it, next step'));
  next.addEventListener('click', () => save(next));
  let body;
  if (s.mode === 'declare') {
    const box = h('textarea', { class: 'input', rows: 3, placeholder: t('Tell us briefly, for example a family member who is a supplier.') });
    const tell = h('div', { hidden: true, style: 'display:grid;gap:10px' }, box, h('div', {}, (() => { const b = h('button', { class: 'btn', type: 'button' }, t('Send my declaration')); b.addEventListener('click', () => { if (box.value.trim().length < 3) { box.focus(); return; } save(b, box.value.trim()); }); return b; })()));
    const none = h('button', { class: 'btn btn--lime', type: 'button' }, t('I have no conflict of interest')); none.addEventListener('click', () => save(none, 'none'));
    body = h('div', { style: 'display:grid;gap:12px' },
      h('p', { style: 'margin:0', text: t('A conflict of interest is when something personal could affect, or seem to affect, your WODDI decisions. Telling us is always right, and it is not a problem.') }),
      h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, none, h('button', { class: 'btn btn--ghost', type: 'button', onclick: () => { tell.hidden = false; box.focus(); } }, t('I have something to declare'))), tell);
    return wrap(s, n, of, d, body, null);
  }
  if (s.mode === 'visit') {
    const line = (d.reports_to || []);
    body = h('div', { style: 'display:grid;gap:12px' },
      d.seat ? h('p', { style: 'margin:0', text: tf('Your seat: {1}.', d.seat) }) : null,
      line.length ? h('div', { class: 'list' }, line.map((p, i) => h('div', {}, h('span', { class: 'dot is-done', text: String(i + 1) }), h('div', { class: 'grow' }, h('b', { text: p.name }), h('small', { text: [p.title, p.place].filter(Boolean).join(' · ') }))))) : null,
      h('p', { class: 'muted', style: 'margin:0', text: line.length ? t('You report to the first person on this list. They are there to support you, so say hello soon!') : t('Your reports go to WODDI HQ until a leader is appointed above you.') }),
      h('a', { class: 'btn btn--ghost btn--s', style: 'justify-self:start', href: s.href || '#/structure', onclick: () => { try { localStorage.setItem('wdos.ob.back', s.code); } catch { /* private mode */ } } }, t('See the whole structure (optional)')));
    next.textContent = n === of ? t('Finish my onboarding') : t('Yes, that is my reporting line');
    return wrap(s, n, of, d, body, next);
  }
  const points = KEY[s.code] || (s.detail ? [s.detail] : []);
  const full = h('details', {}, h('summary', { text: t('Read the full document (optional)') }), s.doc_url ? docReader(s.doc_url, () => {}) : null);
  body = h('div', { style: 'display:grid;gap:12px' },
    points.length ? h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: t('In short') }), h('ul', { style: 'margin:0;padding-inline-start:20px;display:grid;gap:6px' }, points.map((p) => h('li', { text: t(p) })))) : null,
    s.doc_url ? full : null);
  return wrap(s, n, of, d, body, next);
}
function wrap(s, n, of, d, body, next) {
  return h('section', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:14px' },
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, h('span', { class: 'tag', text: tf('Step {1} of {2}', n, of) }), h('small', { class: 'faint', text: t('about 30 seconds') })),
    h('h2', { style: 'margin:0', text: s.title }), body, next ? h('div', {}, next) : null));
}

/* -------------------------------------------------------------- appointment -- */
async function appointment(root) {
  const box = h('div', { class: 'card' }, sk.rows(3)); root.append(box);
  let d; try { d = await api('/appointment'); } catch (e) { box.replaceChildren(empty('x', 'This page did not load', e.message)); return; }
  const s = d.seat;
  if (!s || !['pending', 'declined', 'accepted'].includes(s.acceptance)) { box.replaceChildren(empty('award', 'No appointment is waiting', 'When WODDI HQ appoints you to a leadership seat, the Volunteer Leadership Agreement opens here for you to read and accept.', h('a', { class: 'btn btn--quiet btn--s', href: '#/', text: 'Go to my dashboard' }))); return; }
  if (s.acceptance === 'accepted') { box.replaceChildren(empty('check', 'Agreement accepted', tf('You accepted the Volunteer Leadership Agreement on {1} as {2}.', fmtDate(s.accepted_at), s.title), h('a', { class: 'btn btn--s', href: '#/onboarding', text: 'Continue my onboarding' }))); return; }
  /* v109.120: the key points and one tick; the full Agreement stays one tap away. No forced scrolling, and no pop-up to decline. */
  const tick = h('input', { type: 'checkbox' }); const accept = h('button', { class: 'btn btn--lime', type: 'button', disabled: true }, t('I accept'));
  tick.addEventListener('change', () => { accept.disabled = !tick.checked; });
  const answer = async (yes) => {
    try { await api('/appointment', { accept: yes }); await refreshUser(); toast(yes ? t('Agreement accepted') : t('You declined the Agreement'), yes ? t('Welcome aboard! Your onboarding is next, and it is quick.') : t('Your appointment pauses here. Speak with HQ when you are ready.'), yes ? 'ok' : 'bad'); go(yes ? '#/onboarding' : '#/'); } catch (e) { toast(t('Not saved'), e.message, 'bad'); } };
  accept.addEventListener('click', () => answer(true));
  let armed = false; const decline = h('button', { class: 'btn btn--ghost', type: 'button' }, t('Decline'));
  decline.addEventListener('click', () => { if (!armed) { armed = true; decline.textContent = t('Press again to decline'); setTimeout(() => { armed = false; decline.textContent = t('Decline'); }, 5000); return; } answer(false); });
  const first = (app.user && app.user.first_name) || '';
  box.replaceChildren(h('div', { class: 'card__body', style: 'display:grid;gap:14px' },
    h('h2', { class: 'display', style: 'font-size:24px;margin:0', text: first ? tf('Congratulations, {1}!', first) : t('Volunteer Leadership Agreement') }),
    h('p', { class: 'muted', style: 'margin:0', text: tf('You have been appointed {1} ({2}). Here is the Volunteer Leadership Agreement in short. Tick the box and accept to take up your seat.', s.title, s.network) }),
    s.acceptance === 'declined' ? h('p', { class: 'err', text: 'You declined the Agreement. Your appointment pauses here. You can still accept it below, or speak with HQ.' }) : null,
    h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: t('In short') }), h('ul', { style: 'margin:0;padding-inline-start:20px;display:grid;gap:6px' },
      ['Your service is voluntary, and you give the time your role really needs.', 'Members’ safety comes first, and member information stays confidential.', 'You keep to the Code of Conduct and use your correct title.', 'Either you or WODDI can end the service at any time, with respect.'].map((p) => h('li', { text: t(p) })))),
    h('details', {}, h('summary', { text: t('Read the full Agreement (optional)') }), docReader(d.doc, () => {}, 'Volunteer Leadership Agreement')),
    h('label', { class: 'check', style: 'margin:0' }, tick, h('span', { text: t('I have read the key points and I accept the Volunteer Leadership Agreement.') })),
    h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, accept, s.acceptance === 'pending' ? decline : null)));
}
