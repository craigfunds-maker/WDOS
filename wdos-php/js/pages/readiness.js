/* v109.68: leadership activation and readiness (area 27): every leader from identified to fully operational, with a readiness score. */
import { h, t, tf, card, toast, api, tag, table, action, opsNav, kpiCard, meter, qs, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';

export async function render(root) {
  root.replaceChildren(sk.rows(6)); const p = qs();
  let d; try { d = await api('/hq/readiness?' + new URLSearchParams({ network: p.get('network') || '', country: p.get('country') || '' })); } catch (e) { root.replaceChildren(empty('x', t('Readiness did not load'), e.message)); return; }
  const stage = p.get('stage') || ''; const items = stage ? d.items.filter((x) => x.stage === stage) : d.items;
  const funnel = h('div', { style: 'display:grid;gap:8px' }, Object.entries(d.stages).map(([k, l]) => h('a', { href: '#/readiness?stage=' + k, style: 'display:grid;grid-template-columns:minmax(0,1fr) 60px;gap:10px;align-items:center;text-decoration:none;color:inherit' },
    h('div', { style: 'display:grid;gap:4px' }, h('span', { style: stage === k ? 'font-weight:700' : '', text: t(l) }), meter(Math.min(100, Math.round(100 * (d.counts[k] || 0) / Math.max(1, ...Object.values(d.counts)))), k === 'inactive' ? 'bad' : k === 'operational' ? 'ok' : '')), h('b', { style: 'text-align:end', text: String(d.counts[k] || 0) }))));
  const rows = items.map((x) => ({ cells: [h('div', {}, h('b', { text: x.name }), h('small', { class: 'muted', style: 'display:block', text: x.title })), tag(d.stages[x.stage], x.stage),
    h('div', { style: 'display:grid;gap:4px;min-width:110px' }, meter(x.score), h('small', { text: x.score + ' / 100' })),
    h('small', { text: x.steps ? Object.values(x.steps).filter((s) => !s.done).map((s) => t(s.label)).join(', ') || t('Nothing outstanding') : '' }), x.last_seen_at ? fmtDate(x.last_seen_at) : t('Never'),
    x.kit_sent ? t('Sent') : action('Send kit', () => api('/hq/readiness/kits', { seat_ids: [x.seat_id] }), () => render(root), 'btn btn--quiet btn--s')] }));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(true, '#/readiness'),
    h('div', { class: 'row row--3' }, kpiCard('award', 'Average readiness score', d.average + ' / 100', ''), kpiCard('users', 'Fully operational leaders', d.counts.operational || 0, ''), kpiCard('x', 'Inactive, needing intervention', d.counts.inactive || 0, '', '#/readiness?stage=inactive')),
    d.no_kit ? h('div', { class: 'panel', style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' }, h('span', { class: 'grow', text: tf('{1} serving leaders have not had their leadership kit (appointment letter, job description, links, policies). New leaders get it by themselves; these were appointed before.', d.no_kit) }),
      action('Send the kit to all of them', () => api('/hq/readiness/kits', { all: true }), (r) => { toast(t('Kits sent'), tf('{1} leaders. Their appointment letters wait for approval under Letters.', r.sent), 'ok'); render(root); })) : null,
    !d.policies ? h('p', { class: 'muted', style: 'margin:0', text: t('No WODDI policy is active for leaders yet. Add them under Quality, Policies.') }) : null,
    card(t('From identification to fully operational'), t('Tap a stage to see the leaders in it.'), funnel, stage ? h('a', { class: 'btn btn--ghost btn--s', href: '#/readiness', text: t('Show every stage') }) : null),
    card(tf('Leaders ({1})', items.length), t('Lowest readiness first. The score: accepted 20, opened the dashboard 15, orientation 20, policies 15, reporting on time 15, active in 30 days 15.'), items.length ? table(['Leader', 'Stage', 'Readiness', 'Still to do', 'Last seen', 'Kit'], rows) : empty('users', t('Nobody at this stage'), ''))));
}
