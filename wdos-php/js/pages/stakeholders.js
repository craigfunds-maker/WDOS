/* v109.68: the stakeholder and partnership register (area 32), and the envoy's or leader's activity reports. */
import { h, t, tf, card, toast, api, tag, table, form, formPanel, action, opsNav, fmtDate, kpiCard, qs } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { app } from '../app.js';

export async function render(root, params) {
  root.replaceChildren(sk.rows(5));
  try { if (params && params.id) await one(root, Number(params.id)); else await list(root); } catch (e) { root.replaceChildren(empty('x', t('The register did not load'), e.message)); }
}
const shFields = (d) => [{ type: 'row', fields: [{ k: 'name', label: 'Institution or person' }, { k: 'kind', label: 'Kind', type: 'select', options: Object.entries(d.kinds) }] },
  { type: 'row', fields: [{ k: 'contact_name', label: 'Contact person' }, { k: 'contact_title', label: 'Their title' }] }, { type: 'row', fields: [{ k: 'email', label: 'Email', type: 'email' }, { k: 'phone', label: 'Phone' }] },
  { type: 'row', fields: [{ k: 'country_code', label: 'Country code (e.g. NG)', max: 4 }, { k: 'state_region', label: 'State or region' }] },
  { type: 'row', fields: [{ k: 'status', label: 'Where things stand', type: 'select', options: Object.entries(d.statuses) }, { k: 'next_follow_up', label: 'Next follow-up', type: 'date' }] },
  { k: 'network', label: 'Network', type: 'select', options: [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']] }, { k: 'notes', label: 'Notes', type: 'textarea' }];
async function list(root) {
  const p = qs(); const d = await api('/stakeholders?' + new URLSearchParams({ status: p.get('status') || '', q: p.get('q') || '' }));
  const reload = () => list(root); const today = new Date().toISOString().slice(0, 10);
  const rows = d.items.map((s) => ({ s, cells: [h('div', {}, h('b', { text: s.name }), h('small', { class: 'muted', style: 'display:block', text: [t(d.kinds[s.kind] || s.kind), s.contact_name, s.country_code, s.state_region].filter(Boolean).join(' · ') })),
    tag(d.statuses[s.status] || s.status, s.status === 'partner' || s.status === 'committed' ? 'approved' : ''), s.next_follow_up ? h('span', { style: s.next_follow_up <= today ? 'color:var(--bad);font-weight:600' : '', text: fmtDate(s.next_follow_up) }) : '—', s.owner, String(s.events)] }));
  const act = form([{ type: 'row', fields: [{ k: 'happened_on', label: 'Date', type: 'date', value: today }, { k: 'kind', label: 'Kind', type: 'select', options: [['activity', 'Activity report']] }] }, { k: 'summary', label: 'What you did, who you met, what came of it', type: 'textarea', rows: 4 }]);
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/stakeholders'),
    h('div', { class: 'row row--3' }, kpiCard('users', 'Stakeholders you manage', d.mine.stakeholders, ''), kpiCard('send', 'Introductions you made', d.mine.introductions, ''), kpiCard('book', 'Engagements recorded', d.mine.events, '')),
    formPanel('Add a stakeholder', shFields(d), (v) => api('/stakeholders', v), (r) => { location.hash = '#/stakeholders/' + r.id; }, { status: 'identified', kind: 'institution' }),
    card(t('Stakeholder and partnership register'), t('Governments, institutions, associations and partners, with every introduction, meeting, proposal, commitment and follow-up.'), h('div', { style: 'display:grid;gap:12px' },
      h('form', { style: 'display:flex;gap:8px;flex-wrap:wrap', onsubmit: (e) => { e.preventDefault(); location.hash = '#/stakeholders?q=' + encodeURIComponent(e.target.q.value); } }, h('input', { class: 'input', name: 'q', value: p.get('q') || '', placeholder: t('Search by name'), style: 'flex:1;min-width:200px' }), h('button', { class: 'btn btn--s', type: 'submit' }, t('Search'))),
      rows.length ? table(['Stakeholder', 'Status', 'Follow-up', 'Managed by', 'Engagements'], rows, (r) => { location.hash = '#/stakeholders/' + r.s.id; }) : empty('users', t('No stakeholders yet'), ''))),
    card(t('Activity reports'), t('Field work, community expansion and engagements that are not with one stakeholder. HQ sees them.'), h('div', { style: 'display:grid;gap:10px' }, act.node, action('Send the activity report', () => api('/stakeholders/events', { ...act.values(), kind: 'activity' }), () => { toast(t('Sent'), '', 'ok'); reload(); }),
      d.activity.length ? h('div', { class: 'list' }, d.activity.map((a) => h('div', {}, h('small', { class: 'faint', text: fmtDate(a.happened_on) }), h('span', { class: 'grow', text: a.summary })))) : null)),
    d.contributions.length ? card(t('Who is opening doors for WODDI'), t('Engagements and introductions recorded by each person.'), table(['Person', 'Role', 'Engagements', 'Introductions'], d.contributions.map((c) => ({ cells: [c.name, c.role, String(c.n), String(c.intros)] })))) : null));
}
async function one(root, id) {
  const d = await api('/stakeholders/' + id); const meta = await api('/stakeholders?q=__none__'); const s = d.item; const reload = () => one(root, id);
  const ev = form([{ type: 'row', fields: [{ k: 'kind', label: 'What happened', type: 'select', options: Object.entries(meta.events).filter(([k]) => k !== 'activity') }, { k: 'happened_on', label: 'Date', type: 'date', value: new Date().toISOString().slice(0, 10) }] },
    { k: 'summary', label: 'Details', type: 'textarea', rows: 4 }, { type: 'row', fields: [{ k: 'status', label: 'Where things stand now', type: 'select', options: [['', 'No change'], ...Object.entries(meta.statuses)] }, { k: 'next_follow_up', label: 'Next follow-up', type: 'date' }] }]);
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/stakeholders'), h('a', { class: 'linkbtn', href: '#/stakeholders', text: '← ' + t('The register') }),
    card(s.name, [t(meta.kinds[s.kind] || s.kind), t(meta.statuses[s.status] || s.status), tf('managed by {1}', s.owner)].join(' · '), h('div', { style: 'display:grid;gap:8px' },
      h('span', { text: [s.contact_name, s.contact_title, s.email, s.phone].filter(Boolean).join(' · ') || t('No contact details') }), s.notes ? h('p', { style: 'margin:0;white-space:pre-wrap', text: s.notes }) : null,
      s.next_follow_up ? h('b', { text: tf('Next follow-up: {1}', fmtDate(s.next_follow_up)) }) : null,
      d.can_edit ? formPanel('Change the details', shFields(meta), (v) => api('/stakeholders/' + id, v), reload, s) : null,
      d.can_edit ? action('Archive this stakeholder', () => api('/stakeholders/' + id, { archive: true }), () => { location.hash = '#/stakeholders'; }, 'btn btn--ghost btn--s') : null)),
    d.can_edit ? card(t('Record an engagement'), '', h('div', { style: 'display:grid;gap:10px' }, ev.node, action('Save', () => api('/stakeholders/events', { ...ev.values(), stakeholder_id: id }), () => { toast(t('Saved'), '', 'ok'); reload(); }))) : null,
    card(t('History'), '', d.events.length ? h('div', { class: 'list' }, d.events.map((e) => h('div', { style: 'align-items:flex-start' }, h('div', { class: 'grow' }, h('b', { text: t(meta.events[e.kind] || e.kind) }), h('p', { style: 'margin:4px 0 0;white-space:pre-wrap', text: e.summary })), h('small', { class: 'faint', text: e.who + ', ' + fmtDate(e.happened_on) })))) : h('p', { class: 'muted', style: 'margin:0', text: t('Nothing recorded yet.') }))));
}
