/* v109.141: HQ > Help and support. Every conversation with WDOS Help (answered by the AI or sent to HQ), the requests waiting for each
 * desk and staff member, each case's full history, and how staff are handling them. The server decides what each action may do. */
import { h, t, tf, card, fmtDate, toast, api, kpiCard, table, tag, nav, qs } from '../opsui.js';
import { field, said, empty, sk } from '../ui.js';
import { go } from '../app.js';

const BASE = '#/hq/support';
const TAGK = { pending: 'overdue', ongoing: 'in_progress', resolved: 'completed', ai: '' };
const WHO = { member: 'Member', leader: 'Volunteer leader', envoy: 'WODDI Envoy', friend: 'Friend of WODDI', hq: 'HQ staff', visitor: 'Visitor (not signed in)' };
const mins = (m) => m === null || m === undefined ? '' : m < 60 ? tf('{1} min', m) : m < 2880 ? tf('{1} h', Math.round(m / 6) / 10) : tf('{1} days', Math.round(m / 144) / 10);

export async function render(root, params = {}) {
  const tab = params.tab || '';
  root.append(nav([[BASE, 'Requests'], [BASE + '/all', 'Every conversation'], [BASE + '/staff', 'How staff are handling them'], [BASE + '/desks', 'Desks']],
    /^\d+$/.test(tab) ? BASE : ({ '': BASE, all: BASE + '/all', staff: BASE + '/staff', desks: BASE + '/desks' }[tab] || BASE)));
  const box = h('div', { style: 'margin-top:14px' }, sk.rows(6)); root.append(box);
  try {
    if (/^\d+$/.test(tab)) return await caseView(box, tab);
    if (tab === 'staff') return await staffView(box);
    if (tab === 'desks') return await desks(box);
    return await list(box, tab === 'all' ? 'all' : 'open');
  } catch (e) { box.replaceChildren(h('p', { class: 'err', text: e.message })); }
}

async function list(box, def) {
  const q = qs(); const p = { status: q.get('status') || def, desk: q.get('desk') || '', owner: q.get('owner') || '', who: q.get('who') || '', urgent: q.get('urgent') || '', q: q.get('q') || '' };
  const r = await api('/hq/support?' + new URLSearchParams(p)); const C = r.counts; const here = location.hash.split('?')[0];
  const set = (k, v) => { const n = new URLSearchParams(p); if (v) n.set(k, v); else n.delete(k); go(here + '?' + n.toString()); };
  const sel = (k, opts, v) => { const s = h('select', { class: 'input', 'aria-label': k }, opts.map(([a, b]) => h('option', { value: a, text: t(b) }))); s.value = v; s.onchange = () => set(k, s.value); return s; };
  const search = h('input', { class: 'input', type: 'search', placeholder: t('Reference, words or name'), value: p.q }); search.onchange = () => set('q', search.value.trim());
  box.replaceChildren(
    h('div', { class: 'row row--4' }, kpiCard('inbox', 'Pending', C.pending, tf('{1} waiting more than 48 hours', C.overdue), BASE + '?status=pending'), kpiCard('clock', 'On going', C.ongoing, tf('{1} for me', C.mine), BASE + '?status=ongoing&owner=me'),
      kpiCard('check', 'Resolved', C.resolved, r.avg_resolve_minutes === null ? '' : tf('Average time to resolve: {1}', mins(r.avg_resolve_minutes)), BASE + '?status=resolved'),
      kpiCard('spark', 'Answered by WDOS Help', C.ai, tf('{1} said it helped · {2} said it did not', C.helped, C.not_helped), BASE + '/all?status=ai')),
    C.urgent ? h('p', { class: 'frnote', text: tf('{1} urgent requests are open.', C.urgent) }) : null,
    h('div', { class: 'frfilters' },
      sel('status', [['open', 'Open (pending and on going)'], ['pending', 'Pending'], ['ongoing', 'On going'], ['resolved', 'Resolved'], ['ai', 'Answered by WDOS Help'], ['sent', 'Everything sent to HQ'], ['all', 'Every conversation']], p.status),
      sel('desk', [['', 'Every desk'], ...Object.entries(r.desks)], p.desk), sel('owner', [['', 'Any staff member'], ['me', 'Mine'], ['none', 'No owner']], p.owner),
      sel('who', [['', 'Everyone'], ...Object.entries(WHO)], p.who), search),
    r.rows.length ? table(['Reference', 'Question', 'From', 'Desk', 'Staff member', 'Status', 'Received', 'Updated'],
      r.rows.map((x) => ({ id: x.id, cells: [h('b', { text: x.ref }), (x.urgent == 1 ? '⚠ ' : '') + x.question.slice(0, 80) + (x.question.length > 80 ? '…' : ''), t(WHO[x.who] || x.who) + (x.name ? ' · ' + x.name : ''),
        t(x.desk_name), x.owner_name || '', x.overdue ? tag('Pending 48 h+', 'overdue') : tag(x.status_label, TAGK[x.status]), fmtDate(x.created_at), fmtDate(x.updated_at)] })), (row) => go(BASE + '/' + row.id))
      : empty('inbox', t('Nothing here'), t('No request matches these filters.')));
}

async function caseView(box, id) {
  const r = await api('/hq/support/' + id); const x = r.ticket; const err = said(h('p', { class: 'err', role: 'alert' }));
  const run = async (action, extra) => { err.textContent = ''; try { await api('/hq/support/' + id, { action, ...extra }); toast(t('Saved')); go(location.hash, true); } catch (e) { err.textContent = e.message; } };
  const text = h('textarea', { class: 'input', rows: 4, placeholder: t('Your reply to the person, or a private note') });
  const desk = h('select', { class: 'input' }, h('option', { value: '', text: t('Choose a desk') }), Object.entries(r.desks).map(([k, l]) => h('option', { value: k, text: t(l) })));
  const who = h('select', { class: 'input' }, h('option', { value: '0', text: t('Or choose a colleague') }), r.staff.map((s) => h('option', { value: s.id, text: s.name + (s.designation ? ' · ' + s.designation : '') })));
  const b = (label, fn, cls = 'btn btn--s btn--ghost') => h('button', { class: cls, type: 'button', text: t(label), onclick: fn });
  const a = r.account;
  const KIND = { question: 'Question', ai: 'WDOS Help (AI)', reply: 'Message from the person', staff: 'Reply from HQ', note: 'Private note', status: 'Status', assigned: 'Passed on', escalated: 'Sent to HQ', email: 'Email', rating: 'Feedback', reminder: 'Reminder' };
  box.replaceChildren(h('p', {}, h('a', { href: BASE, text: '← ' + t('All requests') })),
    h('div', { class: 'frcase' },
      card(x.ref + (x.urgent == 1 ? ' · ' + t('Urgent') : ''), tf('{1} · {2}', t(x.status_label), t(x.desk_name)), h('div', {},
        h('dl', { class: 'frdl' }, ...[['From', t(WHO[x.who] || x.who)], ['Name', x.name], ['Email', x.email || (a && a.email) || ''], ['Phone', x.phone || (a && a.phone) || ''],
          ['WDOS account', a ? `#${a.id} · ${a.role}${a.network ? ' · ' + a.network : ''}${a.member_no ? ' · ' + a.member_no : ''}${a.designation ? ' · ' + a.designation : ''}` : ''],
          ['Language', x.lang], ['Asked from', x.page], ['Staff member', x.owner_name || t('No owner')], ['Received', fmtDate(x.created_at)], ['Sent to HQ', x.escalated_at ? fmtDate(x.escalated_at) : ''],
          ['First staff action', x.first_staff_at ? fmtDate(x.first_staff_at) : ''], ['Resolved', x.resolved_at ? fmtDate(x.resolved_at) : '']].filter((p) => p[1]).flatMap(([k, v]) => [h('dt', { text: t(k) }), h('dd', { text: String(v) })])),
        h('h3', { text: t('History') }),
        h('ul', { class: 'frhist' }, r.events.map((e) => h('li', { class: e.private == 1 ? 'is-private' : '' }, h('span', { class: 'muted', text: `${fmtDate(e.created_at)} · ${t(KIND[e.kind] || e.kind)}${e.who_name ? ' · ' + e.who_name : ''}${e.private == 1 ? ' · ' + t('HQ only') : ''}` }), h('p', { text: e.body }))))), null),
      card(t('Work on this request'), x.overdue ? t('Pending for more than 48 hours') : '', h('div', { class: 'frform' },
        field(t('Text'), text, t('A reply goes to the person in WDOS and by email. A private note stays with HQ.')),
        h('div', { class: 'row', style: 'flex-wrap:wrap' }, b('Send reply', () => run('reply', { text: text.value }), 'btn btn--s'), b('Send reply and mark resolved', () => run('reply', { text: text.value, resolve: true })), b('Add a private note', () => run('note', { text: text.value }))),
        h('h3', { text: t('Status') }),
        h('div', { class: 'row', style: 'flex-wrap:wrap' }, ...['pending', 'ongoing', 'resolved'].map((s) => b(r.status[s], () => run('status', { status: s, text: text.value }), x.status === s ? 'btn btn--s' : 'btn btn--s btn--ghost'))),
        h('h3', { text: t('Pass it on') }), h('div', { class: 'row row--2' }, desk, who), b('Pass it on', () => run('assign', { desk: desk.value, owner_id: Number(who.value), text: text.value })),
        err), null)));
}

async function staffView(box) {
  const r = await api('/hq/support?status=sent');
  box.replaceChildren(card(t('How staff are handling help requests'), t('Requests sent to HQ, by the staff member who holds them.'),
    r.by_staff.length ? table(['Staff member', 'Role', 'Pending', 'On going', 'Resolved', 'Average time to resolve'], r.by_staff.map((s) => ({ cells: [s.name, s.designation || '', s.pending, s.ongoing, s.resolved, mins(s.avg_minutes === null ? null : Math.round(s.avg_minutes))] })))
      : empty('users', t('Nothing sent to HQ yet'), ''), null),
    card(t('By desk'), r.avg_first_minutes === null ? '' : tf('Average time to the first staff action: {1}', mins(r.avg_first_minutes)),
      r.by_desk.length ? table(['Desk', 'Pending', 'On going', 'Resolved'], r.by_desk.map((d) => ({ cells: [t(d.name), d.pending, d.ongoing, d.resolved] }))) : empty('inbox', t('Nothing sent to HQ yet'), ''), null));
}

async function desks(box) {
  const r = await api('/hq/support/desks'); const err = said(h('p', { class: 'err', role: 'alert' }));
  const rows = r.desks.map((d) => { const s = h('select', { class: 'input' }, r.roles.map((x) => h('option', { value: x.code, text: x.name + (x.filled ? '' : ' (' + t('nobody has this role yet') + ')') }))); s.value = d.role; s.dataset.k = d.key;
    return h('div', { class: 'supdesk' }, h('b', { text: t(d.name) }), h('p', { class: 'muted', text: d.covers }), field(t('Answered by'), s, d.owner ? tf('Now: {1}', d.owner) : '')); });
  const save = h('button', { class: 'btn btn--s', type: 'button', text: t('Save the desks'), onclick: async () => { const o = {}; rows.forEach((x) => { const s = x.querySelector('select'); o[s.dataset.k] = s.value; });
    try { await api('/hq/support/desks', { desks: o }); toast(t('Saved')); go(location.hash, true); } catch (e) { err.textContent = e.message; } } });
  box.replaceChildren(card(t('Desks'), t('WDOS Help sends each request to the desk it is about. A desk is answered by the staff member who holds its role. If nobody does, the official WDOS account (woddi.org@gmail.com) answers it. A request nobody has touched for 48 hours is sent again, to its owner and the official account.'),
    h('div', { class: 'frform' }, h('div', { class: 'grid2' }, ...rows), err, save), null));
}
