/* v109.68: programmes from proposal to impact (area 25) and the country programme framework (area 26). */
import { h, t, tf, card, toast, api, meter, tag, table, form, formPanel, action, opsNav, fmtDate, money, qs, upload } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { app } from '../app.js';

export async function render(root, params) {
  const id = params && params.id;
  root.replaceChildren(sk.rows(6));
  try { if (id === 'countries') await countries(root); else if (id) await detail(root, Number(id)); else await list(root); }
  catch (e) { root.replaceChildren(empty('x', t('Programmes did not load'), e.message)); }
}
const progFields = (d) => [{ k: 'name', label: 'Programme name' },
  ...(d.me.hq ? [{ type: 'row', fields: [{ k: 'kind', label: 'Kind', type: 'select', options: [['country', 'Country or regional programme'], ['flagship', 'WODDI flagship programme']] }, { k: 'code', label: 'Flagship', type: 'select', options: [['', '—'], ...Object.entries(d.flagship)] }] },
    { type: 'row', fields: [{ k: 'country_code', label: 'Country', type: 'select', options: [['', '—'], ...d.countries.map((c) => [c.code, c.name])] }, { k: 'state_region', label: 'State or region (empty for the whole country)' }] }]
    : d.me.level === 'country' ? [{ k: 'state_region', label: 'State or region (empty for the whole country)' }] : []),
  { type: 'row', fields: [{ k: 'network', label: 'Network', type: 'select', options: [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']] }, { k: 'year', label: 'Year', type: 'number', min: 2024 }] },
  { type: 'row', fields: [{ k: 'start_on', label: 'Start', type: 'date' }, { k: 'end_on', label: 'End', type: 'date' }] },
  { type: 'row', fields: [{ k: 'venue', label: 'Venue or platform' }, { k: 'expected_participants', label: 'Expected participants', type: 'number', min: 0 }] },
  { k: 'objectives', label: 'Objectives', type: 'textarea' }, { k: 'description', label: 'What will happen', type: 'textarea' }, { k: 'expected_outcomes', label: 'Expected outcomes', type: 'textarea' }];

async function list(root) {
  const p = qs(); const f = new URLSearchParams(); ['status', 'year', 'country', 'kind'].forEach((k) => p.get(k) && f.set(k, p.get(k)));
  const d = await api('/programmes?' + f.toString());
  const filt = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet btn--s', href: '#/programmes', text: t('All') }),
    ...Object.entries(d.statuses).map(([k, l]) => h('a', { class: 'btn btn--quiet btn--s' + (p.get('status') === k ? ' is-on' : ''), href: '#/programmes?status=' + k, text: t(l) })));
  const rows = d.items.map((x) => ({ x, cells: [h('div', {}, h('b', { text: x.name }), h('small', { class: 'muted', style: 'display:block', text: [x.code, x.network, x.country, x.state_region].filter(Boolean).join(' · ') })), tag(x.status_label, x.status),
    x.start_on ? fmtDate(x.start_on) : '—', x.officer || '—', h('div', { style: 'min-width:120px;display:grid;gap:4px' }, meter(x.completion), h('small', { text: x.completion + '%' }))] }));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/programmes'),
    d.can_create ? formPanel('Propose a programme', progFields(d), (v) => api('/programmes', v), (r) => { location.hash = '#/programmes/' + r.id; }, { year: new Date().getFullYear(), network: d.me.hq ? '' : d.me.net }) : null,
    card(t('Programmes'), t('Every programme from proposal and HQ approval to implementation, evaluation and impact.'), h('div', { style: 'display:grid;gap:12px' }, filt,
      rows.length ? table(['Programme', 'Status', 'Starts', 'Accountable officer', 'Completion'], rows, (r) => { location.hash = '#/programmes/' + r.x.id; }) : empty('calendar', t('No programmes here yet'), '')))));
}

async function countries(root) {
  const y = Number(qs().get('year')) || new Date().getFullYear(); const d = await api('/programmes/countries?year=' + y);
  const rows = d.items.map((c) => ({ c, cells: [h('b', { text: c.name }), c.plan_submitted ? tag('Submitted', 'approved') : tag('No plan yet', 'overdue'), tf('{1} of {2}', c.regions_met, c.regions_led),
    String(c.programmes_live), c.pending ? tag(tf('{1} waiting', c.pending), 'submitted') : '—', h('div', { style: 'min-width:110px;display:grid;gap:4px' }, meter(Math.round(100 * c.months_engaged / Math.max(1, c.months_so_far))), h('small', { text: tf('{1} of {2} months', c.months_engaged, c.months_so_far) }))] }));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/programmes/countries'),
    card(tf('Country programme plans, {1}', y), t(d.rule), h('div', { style: 'display:grid;gap:12px' }, h('div', { style: 'display:flex;gap:8px' }, [y - 1, y, y + 1].map((x) => h('a', { class: 'btn btn--quiet btn--s', href: '#/programmes/countries?year=' + x, text: String(x) }))),
      rows.length ? table(['Country', 'Annual plan', 'Regions with two approved programmes', 'Approved programmes', 'Waiting for HQ', 'Monthly engagement'], rows, (r) => { location.hash = '#/programmes?country=' + r.c.code + '&year=' + y; }) : empty('globe', t('No country has leaders yet'), '')))));
}

async function detail(root, id) {
  const d = await api('/programmes/' + id); const reload = () => detail(root, id); const c = d.can;
  const head = h('div', { class: 'card', style: 'display:grid;gap:10px;padding:18px 20px' },
    h('div', { style: 'display:flex;gap:10px;justify-content:space-between;flex-wrap:wrap;align-items:center' }, h('h2', { style: 'margin:0', text: d.name }), tag(d.status_label, d.status)),
    h('small', { class: 'muted', text: [d.kind === 'flagship' ? t('WODDI flagship') : t('Country programme'), d.code, d.network || t('Both networks'), d.country, d.state_region, d.year].filter(Boolean).join(' · ') }),
    meter(d.completion), h('small', { text: tf('{1}% complete · accountable officer: {2} · proposed by {3}', d.completion, d.officer || t('not set'), d.created_by) }),
    d.decision_note ? h('p', { class: d.status === 'approved' ? 'muted' : 'err', style: 'margin:0', text: tf('HQ: {1}', d.decision_note) }) : null, actions());
  function actions() {
    const box = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start' });
    if (c.edit && ['draft', 'returned'].includes(d.status)) box.append(action('Submit to HQ for approval', () => api(`/programmes/${id}/submit`, {}), reload));
    if (c.decide && d.status === 'submitted') { const note = h('input', { class: 'input', placeholder: t('Note to the team (required to return or reject)'), style: 'min-width:260px' });
      box.append(note, action('Approve', () => api(`/hq/programmes/${id}/decide`, { decision: 'approve', note: note.value }), reload), action('Return for changes', () => api(`/hq/programmes/${id}/decide`, { decision: 'return', note: note.value }), reload, 'btn btn--ghost btn--s'), action('Reject', () => api(`/hq/programmes/${id}/decide`, { decision: 'reject', note: note.value }), reload, 'btn btn--ghost btn--s')); }
    if (c.run && d.status === 'approved') box.append(action('Start the programme', () => api(`/programmes/${id}/start`, {}), reload));
    return box;
  }
  const parts = [];
  parts.push(card(t('The plan'), '', h('div', { style: 'display:grid;gap:10px' }, ...[['Objectives', d.objectives], ['What will happen', d.description], ['Expected outcomes', d.expected_outcomes]].map(([l, v]) => v ? h('div', {}, h('b', { text: t(l) }), h('p', { style: 'margin:4px 0 0;white-space:pre-wrap', text: v })) : null),
    h('small', { class: 'muted', text: [d.start_on ? tf('From {1}', fmtDate(d.start_on)) : '', d.end_on ? tf('to {1}', fmtDate(d.end_on)) : '', d.venue, d.expected_participants ? tf('{1} participants expected', d.expected_participants) : ''].filter(Boolean).join(' · ') }),
    c.edit ? formPanel('Change the plan', progFields(d.meta), (v) => api(`/programmes/${id}`, v), reload, d) : null)));
  // checklist
  const people = [['', '—'], ...d.people_choices.map((p) => [p.id, p.name])];
  parts.push(card(tf('Implementation checklist ({1} of {2} done)', d.checklist.done, d.checklist.total), t('Each step with the person responsible and the date. WDOS reminds her the day before.'), h('div', { style: 'display:grid;gap:10px' },
    d.items.length ? h('div', { class: 'list' }, d.items.map((i) => h('div', {}, c.run ? h('input', { type: 'checkbox', checked: i.done_at ? true : null, 'aria-label': i.title, onchange: async (e) => { try { await api(`/programmes/${id}/items/${i.id}/done`, { done: e.target.checked }); reload(); } catch (x) { toast(t('Not saved'), x.message, 'bad'); } } }) : null,
      h('div', { class: 'grow' }, h('span', { style: i.done_at ? 'text-decoration:line-through' : '', text: i.title }), h('small', { class: 'muted', style: 'display:block', text: [i.owner, i.due_on ? tf('due {1}', fmtDate(i.due_on)) : ''].filter(Boolean).join(' · ') }))))) : h('p', { class: 'muted', style: 'margin:0', text: t('No steps yet.') }),
    c.run && !['evaluated', 'rejected'].includes(d.status) ? formPanel('Add a step', [{ k: 'title', label: 'Step' }, { type: 'row', fields: [{ k: 'owner_id', label: 'Responsible', type: 'select', options: people }, { k: 'due_on', label: 'Due', type: 'date' }] }], (v) => api(`/programmes/${id}/items`, v), reload) : null)));
  // participants
  const att = d.people.filter((p) => +p.attended).length;
  parts.push(card(tf('Participants ({1} registered, {2} attended)', d.people.length, att), '', h('div', { style: 'display:grid;gap:10px' },
    d.people.length ? table(['Name', 'Category', 'Contact', 'Attended'], d.people.map((p) => ({ cells: [p.name, t(p.category), [p.phone, p.email].filter(Boolean).join(' · '), c.run ? h('input', { type: 'checkbox', checked: +p.attended ? true : null, 'aria-label': t('Attended'), onchange: async (e) => { await api(`/programmes/${id}/people/${p.id}/attended`, { attended: e.target.checked }); } }) : (+p.attended ? t('Yes') : t('No'))] }))) : h('p', { class: 'muted', style: 'margin:0', text: t('Participants are registered once the programme is approved.') }),
    c.run && ['approved', 'in_progress', 'completed'].includes(d.status) ? formPanel('Register a participant', [{ k: 'user_id', label: 'A WDOS member (or leave empty and type the name)', type: 'select', options: people }, { type: 'row', fields: [{ k: 'name', label: 'Name' }, { k: 'category', label: 'Category', type: 'select', options: [['participant', 'Participant'], ['speaker', 'Speaker or facilitator'], ['volunteer', 'Volunteer'], ['guest', 'Guest']] }] }, { type: 'row', fields: [{ k: 'phone', label: 'Phone' }, { k: 'email', label: 'Email' }] }], (v) => api(`/programmes/${id}/people`, v), reload) : null)));
  // budget and resource requests
  const total = d.budget.reduce((s, b) => s + Number(b.amount), 0);
  parts.push(card(t('Budget and resources'), t('The budget goes with the proposal. Money is requested, approved, released and accounted for under Resource requests.'), h('div', { style: 'display:grid;gap:10px' },
    d.budget.length ? table(['Item', 'Amount', ''], [...d.budget.map((b) => ({ cells: [b.item, money(b.currency, b.amount), c.run && ['draft', 'returned', 'approved', 'in_progress'].includes(d.status) ? action('Remove', () => api(`/programmes/${id}/budget`, { remove: b.id }), reload, 'btn btn--quiet btn--s') : ''] })), { cells: [h('b', { text: t('Total') }), h('b', { text: money(d.budget[0].currency, total) }), ''] }]) : h('p', { class: 'muted', style: 'margin:0', text: t('No budget lines.') }),
    c.run && ['draft', 'returned', 'approved', 'in_progress'].includes(d.status) ? formPanel('Add a budget line', [{ type: 'row', fields: [{ k: 'item', label: 'Item' }, { k: 'amount', label: 'Amount', type: 'number', min: 0, step: '0.01' }] }, { k: 'currency', label: 'Currency', value: 'NGN', max: 4 }], (v) => api(`/programmes/${id}/budget`, v), reload) : null,
    d.requests.length ? h('div', { class: 'list' }, d.requests.map((r) => h('a', { class: 'list__link', href: '#/finance' }, h('span', { class: 'grow', text: r.title }), h('span', { text: money(r.currency, r.amount) }), tag(r.status, r.status)))) : null,
    h('a', { class: 'btn btn--ghost btn--s', href: '#/finance?programme=' + id, text: t('Request resources for this programme') }))));
  // impact
  parts.push(card(t('Impact'), t('Figures count in WODDI\'s impact totals once HQ has verified them.'), h('div', { style: 'display:grid;gap:10px' },
    d.impact.length ? table(['Indicator', 'Number', 'Note', 'Verified'], d.impact.map((i) => ({ cells: [t(d.indicators[i.indicator] || i.indicator), String(i.value), i.note, i.verified_at ? tag('Verified', 'approved') : (c.verify ? h('span', { style: 'display:flex;gap:6px' }, action('Verify', () => api(`/hq/impact/${i.id}/verify`, {}), reload), action('Reject', () => api(`/hq/impact/${i.id}/verify`, { reject: true }), reload, 'btn btn--quiet btn--s')) : tag('Waiting for HQ', 'pending'))] }))) : h('p', { class: 'muted', style: 'margin:0', text: t('No impact recorded yet.') }),
    c.run && ['in_progress', 'completed', 'evaluated'].includes(d.status) ? formPanel('Record impact', [{ type: 'row', fields: [{ k: 'indicator', label: 'What was achieved', type: 'select', options: Object.entries(d.indicators) }, { k: 'value', label: 'Number', type: 'number', min: 1 }] }, { k: 'note', label: 'How it was counted (the evidence)', type: 'textarea' }], (v) => api(`/programmes/${id}/impact`, v), reload) : null)));
  // outcomes and evaluation
  const fin = h('div', { style: 'display:grid;gap:10px' });
  if (d.actual_outcomes) fin.append(h('div', {}, h('b', { text: t('What actually happened') }), h('p', { style: 'margin:4px 0 0;white-space:pre-wrap', text: d.actual_outcomes })));
  if (d.evaluation) fin.append(h('div', {}, h('b', { text: tf('Evaluation (score {1} of 5)', d.evaluation_score) }), h('p', { style: 'margin:4px 0 0;white-space:pre-wrap', text: d.evaluation })));
  if (d.report_file_id) fin.append(h('a', { class: 'btn btn--ghost btn--s', href: `/api/programmes/${id}/report`, target: '_blank', rel: 'noopener', text: t('Open the final report') }));
  if (c.run && ['approved', 'in_progress'].includes(d.status)) fin.append(formPanel('Complete the programme', [{ k: 'actual_outcomes', label: 'What actually happened and what came of it', type: 'textarea', rows: 5 }], (v) => api(`/programmes/${id}/complete`, v), reload));
  if (c.run && d.status === 'completed') {
    const f = form([{ k: 'evaluation', label: 'Evaluation: what worked, what did not, what to change next time', type: 'textarea', rows: 6 }, { k: 'evaluation_score', label: 'Score', type: 'select', options: [['5', '5, excellent'], ['4', '4, good'], ['3', '3, fair'], ['2', '2, weak'], ['1', '1, poor']] }]);
    const file = h('input', { type: 'file', 'aria-label': t('Final report') });
    fin.append(h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('b', { text: t('Evaluation and final report') }), f.node, h('label', { class: 'field' }, h('span', { text: t('Final report (optional)') }), file),
      action('Close the programme with this evaluation', async () => { const v = f.values(); if (file.files[0]) v.report_file_id = await upload(file.files[0]); return api(`/programmes/${id}/evaluate`, v); }, reload)));
  }
  if (fin.childNodes.length) parts.push(card(t('Outcomes, evaluation and final report'), '', fin));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/programmes'), h('a', { class: 'linkbtn', href: '#/programmes', text: '← ' + t('All programmes') }), head, ...parts));
}
