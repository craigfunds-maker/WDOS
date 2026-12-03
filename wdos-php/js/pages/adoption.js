/* v109.68: operational automation and adoption (area 40): the Founder's weighted framework and how each leadership level uses WDOS. */
import { h, t, tf, card, api, table, opsNav, kpiCard, meter } from '../opsui.js';
import { sk, empty } from '../ui.js';

export async function render(root) {
  root.replaceChildren(sk.rows(5));
  let d; try { d = await api('/hq/adoption'); } catch (e) { root.replaceChildren(empty('x', t('Adoption did not load'), e.message)); return; }
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(true, '#/adoption'),
    h('div', { class: 'row row--3' }, kpiCard('chart', 'WDOS operational coverage', d.weighted + '%', tf('Goal {1}%, management target {2}%', d.goal, d.weighted_target), '#/register'), kpiCard('book', 'Leader reports filed in WDOS', d.reports_filed === null ? '—' : d.reports_filed + '%', t('Last 90 days')), kpiCard('x', 'Leaders with no WDOS work in 30 days', d.silent.n, t('Where work is most likely done elsewhere'))),
    card(t("The Founder's weighted framework"), t('Coverage of each area is calculated from the Acceptance register: completed and fully automatic counts in full, partial or manual counts less.'), table(['Operational area', 'Weight', 'Target', 'Achieved', ''], d.framework.map((f) => ({ cells: [t(f.label), f.weight + '%', f.target + '%', f.coverage + '%', h('div', { style: 'min-width:120px' }, meter(f.coverage, f.coverage >= f.target ? 'ok' : ''))] })))),
    card(t('Use of WDOS by leadership level'), '', table(['Level', 'Leaders', 'Active in 7 days', 'Active in 30 days', 'Share active'], d.levels.map((l) => ({ cells: [t(l.level.replace('_', ' ')), String(l.leaders), String(l.active_7d), String(l.active_30d), l.rate_30d === null ? '—' : l.rate_30d + '%'] })))),
    card(t('Signs of work done outside WDOS'), t(d.note), d.silent.sample.length ? table(['Leader', 'Seat', 'Last seen'], d.silent.sample.map((s) => ({ cells: [s.name, s.title, s.last_seen_at || t('Never')] }))) : h('p', { class: 'muted', style: 'margin:0', text: t('Every serving leader did some work in WDOS in the last 30 days.') }))));
}
