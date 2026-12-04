/* v109.80: leaders and dashboard access (Azeez, 3 Dec 2026). Every serving leader, whether she has signed in to her dashboard or not,
 * with her name, designation and region. Filter by network, level, country and status; export the list to PDF or Excel. HQ only. */
import { h, t, tf, icon, card, api, table, kpiCard, tag, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { reportCard } from '../hqreport.js';

export async function render(root) {
  const sel = (opts, label) => h('select', { class: 'input', 'aria-label': t(label), style: 'width:auto' }, opts.map(([v, l]) => h('option', { value: v, text: t(l) })));
  const state = sel([['', 'Everyone'], ['signed', 'Signed in'], ['never', 'Never signed in']], 'Show');
  const net = sel([['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], 'Network');
  const lvl = sel([['', 'Every level'], ['country', 'Country'], ['state_region', 'State / Region'], ['lga', 'LGA / District'], ['community_cluster', 'Community Cluster'], ['chapter', 'Chapter']], 'Level');
  const cc = h('input', { class: 'input', placeholder: t('Country code'), 'aria-label': t('Country code'), maxlength: 2, style: 'max-width:130px' });
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Find a leader, designation or region'), 'aria-label': t('Find a leader, designation or region'), style: 'max-width:260px' });
  const kpis = h('div', { class: 'row row--4' }); const list = h('div', {}, sk.rows(6)); const links = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' });
  const params = () => new URLSearchParams(Object.entries({ state: state.value, network: net.value, level: lvl.value, country: cc.value.toUpperCase(), q: q.value.trim() }).filter(([, v]) => v)).toString();
  async function load() {
    links.replaceChildren(h('a', { class: 'btn btn--s', href: '/api/hq/access/export?format=pdf&' + params() }, icon('download', 16), ' ', t('Export to PDF')),
      h('a', { class: 'btn btn--ghost btn--s', href: '/api/hq/access/export?format=xlsx&' + params() }, t('Export to Excel')),
      h('a', { class: 'btn btn--quiet btn--s', href: '#/hq/drive' }, icon('send', 16), ' ', t('Send sign-in details (Sign-in drive)')));
    let d; try { d = await api('/hq/access?' + params()); } catch (e) { list.replaceChildren(empty('x', t('Leaders did not load'), e.message)); return; }
    const c = d.counts;
    kpis.replaceChildren(kpiCard('users', 'Leaders', c.total, t('serving now, in these filters')), kpiCard('check', 'Signed in to their dashboard', c.signed, tf('{1}% of leaders', c.rate)),
      kpiCard('x', 'Never signed in', c.never, c.total ? tf('{1}% of leaders', 100 - c.rate) : ''), kpiCard('spark', 'Shown below', d.rows.length, ''));
    list.replaceChildren(d.rows.length ? table(['Name', 'Designation', 'Region', 'Dashboard access'], d.rows.map((r) => ({ r, cells: [
      h('div', {}, h('b', { text: r.name }), h('small', { class: 'faint', style: 'display:block', text: r.network })),
      r.designation, r.region,
      r.signed_in ? h('div', {}, tag(t('Signed in'), 'approved'), h('small', { class: 'faint', style: 'display:block', text: tf('Last sign-in {1}', fmtDate(r.last_seen_at)) }))
        : h('div', {}, tag(t('Never signed in'), 'overdue'), h('small', { class: 'faint', style: 'display:block', text: t(r.note) }))] })), (x) => { location.hash = '#/members/' + x.r.user_id; })
      : empty('users', t('No leader in this view'), ''));
  }
  [state, net, lvl].forEach((x) => x.addEventListener('change', load)); let tm; [q, cc].forEach((x) => x.addEventListener('input', () => { clearTimeout(tm); tm = setTimeout(load, 350); }));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, kpis,
    card('Leaders and dashboard access', 'Who has signed in to her dashboard and who has not, with her designation and region. Tap a leader to open her profile.',
      h('div', { style: 'display:grid;gap:12px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, state, net, lvl, cc, q), links, list)), reportCard()));
  load();
}
