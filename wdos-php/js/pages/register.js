/* v109.68: the WDOS Functional Implementation and Acceptance Register: all 40 areas, each functionality with its status, place in WDOS,
 * users, automation, integration, test, outstanding issues, deadline and management acceptance; and the weighted 80% calculation. */
import { h, t, tf, card, toast, api, tag, table, action, opsNav, kpiCard, meter, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';

const ST = { completed: 'Completed', partial: 'Partially completed', development: 'Under development', not_started: 'Not yet developed' };
const AU = { full: 'Fully automated', partial: 'Partly automated', manual: 'Manual' };
export async function render(root) {
  root.replaceChildren(sk.rows(6));
  let d; try { d = await api('/hq/register'); } catch (e) { root.replaceChildren(empty('x', t('The register did not load'), e.message)); return; }
  const all = d.areas.flatMap((a) => a.items); const n = (s) => all.filter((i) => i.status === s).length; const acc = all.filter((i) => i.accepted).length;
  const calc = h('div', { style: 'display:grid;gap:10px' }); const vals = {};
  function draw() { const tot = d.framework.reduce((s, f) => s + f.weight * (vals[f.key] ?? f.coverage) / 100, 0);
    calc.replaceChildren(h('b', { style: 'font-size:22px', text: tf('{1}% weighted', tot.toFixed(1)) + ' · ' + (tot >= 80 ? t('80% objective met') : t('below the 80% objective')) }),
      ...d.framework.map((f) => { const r = h('input', { type: 'range', min: 0, max: 100, value: vals[f.key] ?? f.coverage, 'aria-label': t(f.label), oninput: (e) => { vals[f.key] = Number(e.target.value); draw(); } });
        return h('div', { style: 'display:grid;grid-template-columns:minmax(0,1fr) 140px 60px;gap:10px;align-items:center' }, h('span', { text: tf('{1} ({2}%)', t(f.label), f.weight) }), r, h('span', { text: (vals[f.key] ?? f.coverage) + '%' })); }),
      h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { Object.keys(vals).forEach((k) => delete vals[k]); draw(); } }, t('Back to the measured figures'))); }
  draw();
  const areas = d.areas.map((a) => h('details', { class: 'panel', style: 'padding:10px 14px', open: a.new ? true : null },
    h('summary', { style: 'cursor:pointer;display:flex;gap:8px;align-items:center;flex-wrap:wrap' }, h('b', { class: 'grow', text: a.no + '. ' + t(a.title) }), a.new ? tag('Added after the Founder\'s review', 'submitted') : null,
      h('small', { text: tf('{1} of {2} completed', a.items.filter((i) => i.status === 'completed').length, a.items.length) })),
    h('div', { style: 'margin-top:10px' }, table(['Functionality', 'Status', 'Where in WDOS', 'Who uses it', 'Automation', 'Integration', 'Testing', 'Outstanding', 'Deadline', 'Management acceptance'], a.items.map((i) => ({ cells: [i.name, tag(ST[i.status], i.status === 'completed' ? 'approved' : i.status === 'not_started' ? 'overdue' : 'pending'), i.location, i.users, t(AU[i.automation]), i.integration, i.test ? tf('Passed ({1})', i.test) : t('Not tested'), i.issues || '—', i.deadline || (i.status === 'completed' ? '—' : t('To be set')),
      i.accepted ? h('span', { style: 'display:grid;gap:4px' }, tag('Accepted', 'approved'), h('small', { text: i.accepted.by + ', ' + fmtDate(i.accepted.at) }), d.can_accept ? action('Reopen', () => api('/hq/register/accept', { key: i.key, reopen: true }), () => render(root), 'btn btn--quiet btn--s') : null)
        : d.can_accept && i.status === 'completed' ? acceptBtn(i) : t('Not yet')] }))))));
  function acceptBtn(i) { const note = h('input', { class: 'input', placeholder: t('Demonstrated how (optional)') }); return h('span', { style: 'display:grid;gap:4px' }, note, action('Accept after demonstration', () => api('/hq/register/accept', { key: i.key, note: note.value }), () => { toast(t('Accepted'), i.name, 'ok'); render(root); }, 'btn btn--quiet btn--s')); }
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(true, '#/register'),
    h('div', { class: 'row row--4' }, kpiCard('check', 'Completed', n('completed'), tf('of {1} functionalities', all.length)), kpiCard('chart', 'Partially completed', n('partial'), ''), kpiCard('x', 'Not yet developed', n('not_started') + n('development'), ''), kpiCard('award', 'Accepted by management', acc, t('after demonstration'))),
    card(t('WDOS operational coverage calculator'), tf('Measured from this register: {1}%. Management target {2}%, objective 80%. Move a slider to test a scenario.', d.weighted, d.weighted_target), calc),
    card(t('Functional Implementation and Acceptance Register'), t('A functionality counts as completed only when the whole process works from start to finish and its test has passed. Management acceptance is recorded after a demonstration.'), h('div', { style: 'display:grid;gap:10px' }, ...areas))));
}
