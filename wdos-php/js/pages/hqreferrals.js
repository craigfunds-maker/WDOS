/* v109.142: HQ > Top referrals. Who referred the most, who they referred, and how far each of those people has gone. */
import { h, t, tf, card, fmtDate, toast, api, kpiCard, table, tag, nav, qs } from '../opsui.js';
import { empty, sk } from '../ui.js';
import { go } from '../app.js';

const BASE = '#/hq/referrals';
const STEP = ['registered', 'journey', 'chapter', 'leader'];
function ladder(p) {      // four dots: registered, seven days, chapter, leader
  return h('span', { class: 'rfladder', title: t(p.stage_label) }, STEP.map((s) => h('i', { class: p.stages[s] ? 'on' : '' })), h('span', { text: t(p.stage_label) }));
}
export async function render(root, params = {}) {
  root.append(nav([[BASE, 'Top referrals']], BASE));
  const box = h('div', { style: 'margin-top:14px' }, sk.rows(6)); root.append(box);
  try { if (params.id) return await person(box, params.id); return await board(box); } catch (e) { box.replaceChildren(h('p', { class: 'err', text: e.message })); }
}
async function board(box) {
  const q = qs(); const p = { from: q.get('from') || '', to: q.get('to') || '', network: q.get('network') || '', country: q.get('country') || '' };
  const r = await api('/hq/referrals?' + new URLSearchParams(p)); const F = r.funnel;
  const set = (k, v) => { const n = new URLSearchParams(p); if (v) n.set(k, v); else n.delete(k); go(BASE + '?' + n.toString()); };
  const per = h('select', { class: 'input', 'aria-label': t('Period') }, [['', 'All time'], [new Date(Date.now() - 30 * 864e5).toISOString().slice(0, 10), 'Last 30 days'], [new Date(Date.now() - 90 * 864e5).toISOString().slice(0, 10), 'Last 3 months'], [new Date().getFullYear() + '-01-01', 'This year']].map(([v, l]) => h('option', { value: v, text: t(l) })));
  per.value = p.from; per.onchange = () => set('from', per.value);
  const net = h('select', { class: 'input', 'aria-label': t('Network') }, [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']].map(([v, l]) => h('option', { value: v, text: t(l) }))); net.value = p.network; net.onchange = () => set('network', net.value);
  const cc = h('select', { class: 'input', 'aria-label': t('Country') }, h('option', { value: '', text: t('Every country') }), r.countries.map((c) => h('option', { value: c.code, text: c.name }))); cc.value = p.country; cc.onchange = () => set('country', cc.value);
  const pct = (a) => F.referred ? Math.round(100 * a / F.referred) + '%' : '';
  const settings = await api('/hq/referrals/settings').catch(() => null);
  box.replaceChildren(
    h('div', { class: 'frfilters' }, per, net, cc),
    h('div', { class: 'row row--4' }, kpiCard('users', 'People referred', F.referred, tf('by {1} referrers', r.referrers)), kpiCard('check', 'Completed the seven days', F.journey, pct(F.journey)), kpiCard('pin', 'Placed in a chapter', F.chapter, pct(F.chapter)), kpiCard('tree', 'Now leaders', F.leader, pct(F.leader) + (F.left ? ' · ' + tf('{1} have left', F.left) : ''))),
    card(t('Top referrals'), t('Ranked by people referred, then by how many became leaders. Demo accounts are never counted. Open a name to see each person she referred.'),
      r.board.length ? table(['#', 'Referrer', 'Who she is', 'Country', 'Referred', 'Seven days done', 'In a chapter', 'Now leaders', 'Left', 'Active in 30 days', 'Completion'],
        r.board.map((b, i) => ({ id: b.id, cells: [i + 1, h('b', { text: b.name || t('Name not given') }), t(b.kind) + (b.seat ? ': ' + b.seat : ''), b.where, b.referred, b.journey, b.chapter, b.leader, b.left, b.active_30d, b.conversion + '%'] })), (row) => row.id && go(BASE + '/' + row.id))
        : empty('users', t('No referrals in this period'), ''), null),
    settings ? card(t('What referrers see'), null, h('label', { class: 'choice' }, h('input', { type: 'checkbox', checked: settings.friends_see_names, onchange: async (e) => { try { await api('/hq/referrals/settings', { friends_see_names: e.target.checked }); toast(t('Saved')); } catch (ex) { toast(ex.message, '', 'bad'); e.target.checked = !e.target.checked; } } }),
      h('span', { text: t('Friends of WODDI and members see the first name and initial of each person they referred. Leaders and Envoys always do. Nobody sees contact details, and no referrer is told that an application was not approved.') })), null) : null);
}
async function person(box, id) {
  const r = await api('/hq/referrals/' + id); const R = r.referrer;
  box.replaceChildren(h('p', {}, h('a', { href: BASE, text: '← ' + t('Top referrals') })),
    card(R.name, [R.seat, R.network, R.country, R.member_no].filter(Boolean).join(' · '),
      r.people.length ? table(['Person', 'Member number', 'Network', 'Where', 'Referred', 'How far she has gone', 'Seven days', 'Chapter', 'Leader seat', 'Last on WDOS'],
        r.people.map((p) => ({ cells: [h('b', { text: p.name }), p.member_no || '', p.network || '', [p.state, p.country].filter(Boolean).join(', '), fmtDate(p.referred_at), ladder(p), p.journey_at ? fmtDate(p.journey_at) : '', p.chapter ? p.chapter + (p.chapter_at ? ' · ' + fmtDate(p.chapter_at) : '') : '', p.seat ? p.seat + ' · ' + fmtDate(p.seat_at) : '', p.last_seen_at ? fmtDate(p.last_seen_at) : t('Never')] })))
        : empty('users', t('No one referred yet'), ''), null),
    r.friends.length ? card(t('Friends of WODDI she invited'), null, table(['Name', 'Kind', 'Stage', 'Applied', 'Friend ID'], r.friends.map((f) => ({ cells: [f.full_name, t(f.kind === 'institution' ? 'Institutional' : 'Individual'), tag(f.status, f.status === 'approved' ? 'completed' : ''), fmtDate(f.created_at), f.friend_code || ''] }))), null) : null);
}
