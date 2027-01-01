/* v109.141: WDOS Help and Support, for everyone: members, volunteer leaders, Envoys, Friends of WODDI, HQ staff and visitors.
 * WDOS Help (AI) answers from WDOS's own knowledge. When it cannot, or she asks for a person, the request goes to the right person at
 * WODDI Headquarters, who replies here. Each request has a reference and a status: Pending, On going or Resolved. */
import { h, t, tf, icon, toast, field, said, fmtDate, sk, empty, i18n } from '../ui.js';
import { api } from '../api.js';
import { app, go } from '../app.js';

const KEPT = 'wdos.support.mine';      // a visitor's requests on this phone (their private links)
const keptList = () => { try { return JSON.parse(localStorage.getItem(KEPT) || '[]'); } catch { return []; } };
const keep = (x) => { try { const l = keptList().filter((y) => y.token !== x.token); l.unshift(x); localStorage.setItem(KEPT, JSON.stringify(l.slice(0, 10))); } catch { /* private mode */ } };
const TAG = { ai: 'Answered by WDOS', pending: 'Pending', ongoing: 'On going', resolved: 'Resolved' };

export async function render(root, params = {}) {
  const signed = !!app.user;
  let bar = null;
  if (!signed) { const { pubBar, pubFoot } = await import('./welcome.js'); bar = [pubBar(h('a', { class: 'btn btn--quiet', href: '#/login', text: t('Sign in') })), pubFoot()]; }
  const box = h('div', { class: 'sup' });
  if (bar) root.append(h('div', { class: 'public' }, bar[0], h('main', { class: 'signin supmain' }, h('div', { class: 'card' }, box)), bar[1])); else root.append(box);
  if (params.token) return thread(box, { token: params.token });
  if (params.id) return thread(box, { id: params.id });
  ask(box);
}

function bubble(kind, text, extra) {
  return h('div', { class: 'supmsg supmsg--' + kind }, h('span', { class: 'supmsg__who', text: t(kind === 'me' ? 'You' : kind === 'staff' ? 'WODDI Headquarters' : 'WDOS Help') }), h('p', { text }), extra || null);
}

function ask(box) {
  const signed = !!app.user; const history = [];
  const log = h('div', { class: 'suplog', 'aria-live': 'polite' }, bubble('ai', t('Hello. I am WDOS Help. Ask me anything about WODDI and WDOS. If I cannot answer, I will pass your question to the right person at WODDI Headquarters.')));
  const text = h('textarea', { class: 'input', rows: 3, maxlength: 2000, placeholder: t('Type your question in your own words'), 'aria-label': t('Your question') });
  const name = h('input', { class: 'input', autocomplete: 'name' }); const email = h('input', { class: 'input', type: 'email', inputmode: 'email', autocapitalize: 'none', autocomplete: 'email' });
  const phone = h('input', { class: 'input', type: 'tel', inputmode: 'tel', autocomplete: 'tel' });
  const contact = h('div', { class: 'supcontact', hidden: true }, h('p', { class: 'muted', text: t('So that Headquarters can reply to you, give your name and your email address or phone number.') }),
    field(t('Your name'), name), h('div', { class: 'row row--2' }, field(t('Email address'), email), field(t('Phone number (optional)'), phone)));
  const err = said(h('p', { class: 'err', role: 'alert' }));
  const send = h('button', { class: 'btn', type: 'submit' }, icon('send', 18), h('span', { text: t('Ask WDOS Help') }));
  const person = h('button', { class: 'btn btn--ghost', type: 'button' }, icon('user', 18), h('span', { text: t('Talk to a person at HQ') }));
  let pendingPerson = false, busy = false;
  const go2 = async (asPerson) => {
    if (busy) return; err.textContent = ''; const q = text.value.trim(); if (q.length < 3) { err.textContent = t('Write your question.'); text.focus(); return; }
    if (asPerson && !signed && contact.hidden) { contact.hidden = false; pendingPerson = true; name.focus(); return; }
    busy = true; send.disabled = person.disabled = true;
    if (!pendingPerson) log.append(bubble('me', q));
    const wait = bubble('ai', t('Thinking…')); log.append(wait); wait.scrollIntoView({ block: 'nearest' });
    try {
      const r = await api('/support/ask', { text: q, lang: i18n.lang, person: asPerson || pendingPerson, history, page: location.hash.slice(0, 120), name: name.value, email: email.value, phone: phone.value });
      wait.remove();
      if (r.need_contact) { contact.hidden = false; pendingPerson = true; log.append(bubble('ai', t('I will pass this to the right person at WODDI Headquarters. First, give your name and your email address or phone number below, then press Ask WDOS Help again.'))); name.focus(); return; }
      pendingPerson = false; contact.hidden = true;
      history.push({ who: 'me', text: q }, { who: 'ai', text: r.answer });
      const tk = r.ticket; if (r.token) keep({ token: r.token, ref: tk.ref, at: tk.created_at });
      const extra = r.escalated ? h('p', { class: 'supref' }, h('span', { text: t('Reference') + ' ' }), h('b', { text: tk.ref }), ' · ', h('a', { href: r.token ? '#/support/t/' + r.token : '#/support/r/' + tk.id, text: t('Follow this request') }))
        : h('div', { class: 'row supfb' },
            h('button', { class: 'btn btn--s btn--ghost', type: 'button', text: t('This answered my question'), onclick: async (ev) => { ev.target.closest('.supfb').replaceWith(h('p', { class: 'muted', text: t('Thank you. I am glad that helped.') })); try { await api(`/support/${tk.id}/helped`, { token: r.token || '' }); } catch { /* */ } } }),
            h('button', { class: 'btn btn--s', type: 'button', text: t('I still need help: send it to a person'), onclick: async (ev) => {
              const row = ev.target.closest('.supfb');
              if (!signed && !email.value && !phone.value) { contact.hidden = false; toast(t('Give your email address or phone number first.')); name.focus(); return; }
              try { const x = await api(`/support/${tk.id}/escalate`, { token: r.token || '', name: name.value, email: email.value, phone: phone.value });
                row.replaceWith(h('p', { class: 'supref' }, h('span', { text: t('Sent to WODDI Headquarters. Reference') + ' ' }), h('b', { text: x.ticket.ref }), ' · ', h('a', { href: r.token ? '#/support/t/' + r.token : '#/support/r/' + tk.id, text: t('Follow this request') }))); loadMine();
              } catch (e) { toast(t(e.message), '', 'bad'); } } }));
      const said2 = !r.escalated ? r.answer : tk.urgent ? t('Thank you for telling us. This is now with a person at WODDI Headquarters, marked urgent. If anyone is in immediate danger, contact local emergency services first.')
        : tf(signed ? 'I have passed your question to the right person at WODDI Headquarters. They will reply here in WDOS. Keep your reference: {1}.' : 'I have passed your question to the right person at WODDI Headquarters. They will reply here in WDOS and by email. Keep your reference: {1}.', tk.ref);
      log.append(bubble('ai', said2, extra)); text.value = ''; loadMine();
    } catch (e) { wait.remove(); err.textContent = t(e.message); }
    finally { busy = false; send.disabled = person.disabled = false; }
  };
  person.addEventListener('click', () => go2(true));
  const form = h('form', { class: 'supform', novalidate: true, onsubmit: (e) => { e.preventDefault(); go2(false); } }, field(t('Your question'), text), contact, err, h('div', { class: 'row' }, send, person));
  const mine = h('div', {});
  box.replaceChildren(h('h1', { class: 'display', text: t('Help and support') }),
    h('p', { class: 'lead', text: t('Ask a question at any time. WDOS Help answers straight away. What it cannot answer goes to the right person at WODDI Headquarters, who replies here.') }),
    log, form, h('p', { class: 'muted supsafe', text: t('Never share a password, PIN or sign-in code. If anyone is in immediate danger, contact local emergency services first.') }), mine);
  async function loadMine() {
    if (signed) {
      try { const r = await api('/support/mine'); const list = r.requests.filter((x) => x.status !== 'ai');
        mine.replaceChildren(h('h2', { text: t('My help requests') }), list.length ? h('ul', { class: 'suplist' }, list.map((x) => h('li', {}, h('a', { href: '#/support/r/' + x.id },
          h('b', { text: x.ref }), h('span', { class: 'suptag suptag--' + x.status, text: t(TAG[x.status] || x.status) }), h('span', { class: 'muted', text: x.question.slice(0, 90) + (x.question.length > 90 ? '…' : '') }), h('span', { class: 'muted', text: fmtDate(x.updated_at) })))))
          : h('p', { class: 'muted', text: t('You have not sent a request to Headquarters yet.') }));
      } catch { /* the chat still works */ }
    } else {
      const l = keptList(); mine.replaceChildren(l.length ? h('div', {}, h('h2', { text: t('Requests sent from this phone') }), h('ul', { class: 'suplist' }, l.map((x) => h('li', {}, h('a', { href: '#/support/t/' + x.token }, h('b', { text: x.ref }), h('span', { class: 'muted', text: fmtDate(x.at) })))))) : '');
    }
  }
  loadMine();
}

async function thread(box, key) {
  box.replaceChildren(sk.rows(4));
  let r; try { r = await api(key.token ? '/support/t/' + key.token : '/support/r/' + key.id); } catch (e) { box.replaceChildren(empty('shield', t('Help and support'), t(e.message)), h('a', { class: 'btn', href: '#/support', text: t('Ask a new question') })); return; }
  const x = r.ticket;
  const msgs = h('div', { class: 'suplog' }, x.messages.filter((m) => ['question', 'ai', 'reply', 'staff', 'status', 'escalated'].includes(m.kind)).map((m) =>
    ['status', 'escalated'].includes(m.kind) ? h('p', { class: 'supsys', text: fmtDate(m.at) + ' · ' + m.body })
      : h('div', { class: 'supmsg supmsg--' + (m.kind === 'question' || m.kind === 'reply' ? 'me' : m.kind === 'staff' ? 'staff' : 'ai') }, h('span', { class: 'supmsg__who', text: (m.kind === 'staff' ? m.from : t(m.from)) + ' · ' + fmtDate(m.at) }), h('p', { text: m.body }))));
  const ta = h('textarea', { class: 'input', rows: 3, maxlength: 3000, 'aria-label': t('Your message') }); const e = said(h('p', { class: 'err', role: 'alert' }));
  const b = h('button', { class: 'btn', type: 'button', text: t('Send'), onclick: async () => { e.textContent = ''; b.disabled = true;
    try { await api(`/support/${x.id}/reply`, { text: ta.value, token: key.token || '' }); toast(t('Sent to WODDI Headquarters')); go(location.hash, true); } catch (ex) { e.textContent = t(ex.message); b.disabled = false; } } });
  box.replaceChildren(h('p', {}, h('a', { href: '#/support', text: '← ' + t('Help and support') })),
    h('h1', { class: 'display', text: x.ref }),
    h('p', {}, h('span', { class: 'suptag suptag--' + x.status, text: t(x.status_label) }), ' ', h('span', { class: 'muted', text: t(x.desk) + ' · ' + tf('Sent {1}', fmtDate(x.created_at)) })),
    x.urgent ? h('p', { class: 'frnote', text: t('Marked urgent. If anyone is in immediate danger, contact local emergency services first.') }) : null,
    msgs, field(t(x.status === 'resolved' ? 'Still need help? Write a message and the request opens again.' : 'Add a message'), ta), e, b);
}
