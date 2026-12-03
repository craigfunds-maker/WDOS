/* v109.68: the health of every chapter (area 30), with a suggested action for each. */
import { h, t, tf, card, api, tag, table, opsNav, kpiCard, meter, qs } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { app } from '../app.js';

const M = { membership: 'Membership', leadership: 'Leadership', participation: 'Member participation', growth: 'Membership growth', meetings: 'Meetings', activity: 'Community activity', referrals: 'Referrals', institute: 'Institute engagement', reporting: 'Tasks completed' };
export async function render(root) {
  root.replaceChildren(sk.rows(6)); const cat = qs().get('category') || '';
  let d; try { d = await api('/chapter-health'); } catch (e) { root.replaceChildren(empty('x', t('Chapter health did not load'), e.message)); return; }
  const items = cat ? d.items.filter((c) => c.category === cat) : d.items;
  const open = h('div');
  const rows = items.map((c) => ({ c, cells: [h('div', {}, h('b', { text: c.name }), h('small', { class: 'muted', style: 'display:block', text: [c.network, c.lga, c.state_region, c.country_code].filter(Boolean).join(' · ') })), tf('{1} of {2}', c.members, c.capacity),
    h('div', { style: 'display:grid;gap:4px;min-width:110px' }, meter(c.score), h('small', { text: c.score + '%' })), tag(d.categories[c.category], c.category), h('small', { text: t(c.action) })] }));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/chapter-health'),
    h('div', { class: 'row row--5' }, Object.entries(d.categories).map(([k, l]) => kpiCard(k === 'thriving' || k === 'functional' ? 'award' : 'grid', l, d.counts[k] || 0, '', '#/chapter-health?category=' + k))),
    card(tf('Chapters ({1}), average health {2}%', items.length, d.average ?? '—'), t('Membership, leadership, participation, growth, meetings, activity, referrals, Institute engagement and tasks, each out of 100. Tap a chapter for its figures.'),
      h('div', { style: 'display:grid;gap:12px' }, cat ? h('a', { class: 'btn btn--ghost btn--s', href: '#/chapter-health', text: t('Show every chapter') }) : null, open,
        rows.length ? table(['Chapter', 'Members', 'Health', 'Category', 'Suggested action'], rows, (r) => { open.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('b', { text: r.c.name }),
          ...Object.entries(r.c.metrics).map(([k, v]) => h('div', { style: 'display:grid;grid-template-columns:200px 1fr 50px;gap:10px;align-items:center' }, h('span', { text: t(M[k] || k) }), meter(v), h('span', { text: v + '%' }))))); open.scrollIntoView({ behavior: 'smooth' }); }) : empty('grid', t('No chapters here'), '')))));
}
