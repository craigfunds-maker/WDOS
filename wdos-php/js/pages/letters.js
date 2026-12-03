/* v109.68: official correspondence (area 35): templates, approval by a second HQ person, delivery, reading and acceptance recorded. */
import { h, t, tf, card, toast, api, tag, table, form, action, opsNav, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { app } from '../app.js';

const KIND = { appointment: 'Letter of appointment', invitation: 'Invitation', acknowledgement: 'Acknowledgement', programme_approval: 'Programme approval', reminder: 'Reminder', recognition: 'Certificate of recognition', general: 'General letter' };
export async function render(root, params) {
  root.replaceChildren(sk.rows(4));
  try { if (params && params.id) await one(root, Number(params.id)); else if (app.user.is_hq) await hq(root); else await mine(root); } catch (e) { root.replaceChildren(empty('x', t('Letters did not load'), e.message)); }
}
async function one(root, id) {
  const d = await api('/letters/' + id); const l = d.letter; const note = h('textarea', { class: 'input', rows: 2, placeholder: t('A note to HQ (needed if you decline)') });
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px;max-width:780px' }, h('a', { class: 'linkbtn', href: '#/letters', text: '← ' + t('Letters') }),
    card(l.subject, [t(KIND[l.kind] || l.kind), l.sent_at ? fmtDate(l.sent_at) : '', d.mine ? '' : tf('to {1}', l.recipient)].filter(Boolean).join(' · '), h('div', { style: 'display:grid;gap:14px' },
      h('div', { style: 'white-space:pre-wrap;line-height:1.7;font-size:16px', text: l.body }), tag(l.status, l.status),
      l.responded_at ? h('small', { class: 'muted', text: tf('Answered on {1}', fmtDate(l.responded_at)) + (l.response_note ? ': ' + l.response_note : '') }) : null,
      d.mine && l.status === 'sent' ? h('div', { style: 'display:grid;gap:8px' }, note, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
        l.needs_reply ? action(l.kind === 'appointment' ? 'I accept' : 'Accept', () => api(`/letters/${id}/respond`, { response: 'accepted', note: note.value }), () => one(root, id)) : null,
        action('Acknowledge receipt', () => api(`/letters/${id}/respond`, { response: 'acknowledged', note: note.value }), () => one(root, id), 'btn btn--ghost btn--s'),
        l.needs_reply ? action('Decline', () => api(`/letters/${id}/respond`, { response: 'declined', note: note.value }), () => one(root, id), 'btn btn--quiet btn--s') : null)) : null))));
}
async function mine(root) {
  const d = await api('/letters');
  root.replaceChildren(card(t('Letters from WODDI Headquarters'), '', d.items.length ? table(['Letter', 'Received', 'Status'], d.items.map((l) => ({ l, cells: [h('b', { text: l.subject }), fmtDate(l.sent_at), tag(l.read_at ? l.status : 'New', l.read_at ? l.status : 'pending')] })), (r) => { location.hash = '#/letters/' + r.l.id; }) : empty('book', t('No letters yet'), '')));
}
async function hq(root) {
  const d = await api('/hq/letters'); const reload = () => hq(root);
  const pend = d.items.filter((l) => l.status === 'pending'); const sel = new Set();
  const people = await api('/hq/letters/people').catch(() => ({ items: [] }));
  const kind = h('select', { class: 'input', id: 'lt-kind' }, d.kinds.map((k) => h('option', { value: k.key, text: t(KIND[k.key] || k.key) + (k.approval ? ' (' + t('approved by a second person') + ')' : '') })));
  const f = form([{ k: 'subject', label: 'Subject (not needed for appointment letters)' }, { k: 'text', label: 'Text', type: 'textarea', rows: 6, max: 8000 }]);
  const search = h('input', { class: 'input', placeholder: t('Type to find people'), oninput: () => drawPick() }); const pick = h('div', { style: 'display:grid;gap:4px;max-height:240px;overflow:auto' }); const chosen = new Map();
  const all = people.items || [];
  function drawPick() { const q = search.value.toLowerCase(); pick.replaceChildren(...all.filter((p) => !q || p.name.toLowerCase().includes(q) || p.seat.toLowerCase().includes(q)).slice(0, 60).map((p) => { const c = h('input', { type: 'checkbox', checked: chosen.has(p.id) ? true : null, onchange: (e) => { e.target.checked ? chosen.set(p.id, p) : chosen.delete(p.id); } }); return h('label', { class: 'check', style: 'margin:0' }, c, h('span', { text: p.name + (p.seat ? ' · ' + p.seat : '') })); })); }
  drawPick();
  const compose = h('details', { class: 'panel', style: 'padding:10px 14px' }, h('summary', { style: 'cursor:pointer' }, h('b', { text: t('Write an official letter') })), h('div', { style: 'display:grid;gap:12px;margin-top:12px' },
    h('label', { class: 'field' }, h('span', { text: t('Kind of letter') }), kind), f.node, h('label', { class: 'field' }, h('span', { text: t('Who receives it (official leaders)') }), search), pick,
    action('Create the letters', () => api('/hq/letters', { kind: kind.value, ...f.values(), recipient_ids: [...chosen.keys()] }), (r) => { toast(tf('{1} letters created', r.created), r.needs_approval ? t('They wait for approval by a second HQ person.') : t('Sent.'), 'ok'); reload(); })));
  const pendBox = pend.length ? h('div', { style: 'display:grid;gap:10px' }, table(['', 'Letter', 'To', 'Written by'], pend.map((l) => ({ l, cells: [h('input', { type: 'checkbox', 'aria-label': t('Choose'), onchange: (e) => e.target.checked ? sel.add(l.id) : sel.delete(l.id) }), h('a', { href: '#/letters/' + l.id, text: l.subject }), l.recipient, l.author || 'WDOS'] }))),
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, action('Approve and send the ticked letters', () => api('/hq/letters/approve', { ids: [...sel] }), (r) => { toast(tf('{1} sent', r.done), r.skipped_own ? tf('{1} you wrote yourself need another person', r.skipped_own) : '', 'ok'); reload(); }),
      action('Approve and send all of them', () => api('/hq/letters/approve', { ids: pend.map((l) => l.id) }), (r) => { toast(tf('{1} sent', r.done), r.skipped_own ? tf('{1} you wrote yourself need another person', r.skipped_own) : '', 'ok'); reload(); }, 'btn btn--ghost btn--s'),
      action('Cancel the ticked letters', () => api('/hq/letters/approve', { ids: [...sel], reject: true }), reload, 'btn btn--quiet btn--s'))) : h('p', { class: 'muted', style: 'margin:0', text: t('Nothing waiting.') });
  const sent = d.items.filter((l) => l.status !== 'pending');
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(true, '#/letters'), compose, card(tf('Waiting for approval ({1})', pend.length), t('A letter is approved by an HQ person other than the one who wrote it. Approving sends it.'), pendBox),
    card(t('Sent letters'), t('Delivery, reading and the reply are recorded.'), sent.length ? table(['Letter', 'To', 'Status', 'Sent', 'Read', 'Answered'], sent.map((l) => ({ l, cells: [l.subject, l.recipient, tag(l.status, l.status), l.sent_at ? fmtDate(l.sent_at) : '—', l.read_at ? fmtDate(l.read_at) : '—', l.responded_at ? fmtDate(l.responded_at) + (l.response_note ? ': ' + l.response_note : '') : '—'] })), (r) => { location.hash = '#/letters/' + r.l.id; }) : empty('book', t('No letters sent yet'), ''))));
}
