/* v109.68: WODDI's impact (area 37): verified programme outcomes, figures WDOS counts from its own records, and what leaders reported. */
import { h, t, tf, card, api, table, action, opsNav, kpiCard, qs, fmt } from '../opsui.js';
import { sk, empty } from '../ui.js';

export async function render(root) {
  root.replaceChildren(sk.rows(5)); const y = Number(qs().get('year')) || new Date().getFullYear();
  let d; try { d = await api('/hq/impact?year=' + y); } catch (e) { root.replaceChildren(empty('x', t('Impact did not load'), e.message)); return; }
  const reload = () => render(root);
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(true, '#/impact'),
    h('div', { style: 'display:flex;gap:8px' }, [y - 1, y, y + 1].map((x) => h('a', { class: 'btn btn--quiet btn--s', href: '#/impact?year=' + x, text: String(x) }))),
    card(tf('Verified impact, {1}', y), t('Entered by the people who ran each programme and checked by HQ.'), h('div', { class: 'row row--3' }, d.verified.map((v) => kpiCard('award', v.label, fmt(v.verified), v.waiting ? tf('{1} more waiting for verification', fmt(v.waiting)) : '')))),
    card(t('Counted by WDOS from its own records'), '', h('div', { class: 'row row--3' }, d.from_records.map((v) => kpiCard('chart', v.label, fmt(v.n), '')))),
    card(t('Reported by leaders in their activity records'), t('Not verified by HQ, so kept apart from the totals above.'), h('p', { style: 'margin:0;font-size:22px', text: tf('{1} people reached', fmt(d.leader_reported)) })),
    d.by_country.length ? card(t('Verified impact by country'), '', table(['Country', 'Verified figures'], d.by_country.map((c) => ({ cells: [c.name || c.code || '—', fmt(c.value)] })))) : null,
    card(tf('Waiting for verification ({1})', d.waiting.length), '', d.waiting.length ? table(['Programme', 'Indicator', 'Number', 'Evidence', ''], d.waiting.map((w) => ({ cells: [h('a', { href: '#/programmes/' + w.pid, text: w.programme }), t(d.indicators[w.indicator] || w.indicator), fmt(w.value), w.note + ' · ' + w.who,
      h('span', { style: 'display:flex;gap:6px' }, action('Verify', () => api(`/hq/impact/${w.id}/verify`, {}), reload), action('Reject', () => api(`/hq/impact/${w.id}/verify`, { reject: true }), reload, 'btn btn--quiet btn--s'))] }))) : h('p', { class: 'muted', style: 'margin:0', text: t('Nothing waiting.') }))));
}
