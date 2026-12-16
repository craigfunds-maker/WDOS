/* v109.71: every serving leader's monthly report, tasks and compliance on one page, scored and filtered, with the AI executive
 * summary at the top and an AI note on any one leader. Exports to Excel and PDF. */
import { h, t, tf, icon, card, api, toast, table, kpiCard, meter, tag, fmtDate } from '../opsui.js';
import { sk, empty, listenBtn } from '../ui.js';

const REP = { pending: ['Pending', 'pending'], submitted: ['Submitted', 'submitted'], under_review: ['Under review', 'submitted'], reviewed: ['Reviewed', 'approved'], returned: ['Clarification requested', 'returned'], overdue: ['Overdue', 'overdue'] };

/* v109.72: the AI executive summary, designed: a coloured header, the key figures as tiles with meters, each part of the summary as its
 * own card with an icon, numbers picked out, and a Listen button that reads the whole summary aloud in her language. */
const SEC = { OVERVIEW: ['globe', 'Overview', 'wgmn'], REPORTS: ['book', 'Reports', 'wnnn'], TASKS: ['tasks', 'Tasks', 'wgmn'], COMPLIANCE: ['check', 'Compliance', 'wnnn'], CHAPTERS: ['grid', 'Chapters', 'wgmn'], 'LEADERS NEEDING ATTENTION': ['users', 'Leaders needing attention', 'bad'], ACTIONS: ['award', 'Actions for HQ', 'wnnn'] };
const bold = (txt) => { const out = []; String(txt).split(/(\d[\d,.]*%?)/).forEach((p, i) => out.push(i % 2 ? h('b', { class: 'aisum__n', text: p }) : p)); return out; };
function sumTiles(f) {
  if (!f) return null; const S = f.structure || {}, R = f.reports || {}, T = f.tasks || {}, L = f.leaders || {}, C = f.chapters || {};
  const pc = (a, b) => (b ? Math.round(100 * a / b) : 0);
  const tile = (ic, label, big, sub, p, tone) => h('div', { class: 'aisum__tile aisum__tile--' + tone }, h('div', { class: 'aisum__tl' }, icon(ic, 16), h('span', { text: t(label) })), h('div', { class: 'aisum__big', text: big }), h('small', { text: sub }), p === null ? null : meter(p, p >= 70 ? 'ok' : 'no'));
  return h('div', { class: 'aisum__tiles' },
    tile('globe', 'Countries we are in', `${S.countries_we_are_in ?? 0}/${S.countries_in_world ?? 197}`, (S.countries_wgmn != null ? tf('WGMN {1} · WNNN {2} · both {3}', S.countries_wgmn, S.countries_wnnn, S.countries_with_both_networks_counted_once) : tf('{1}% of the world · leader or Envoy there', pc(S.countries_we_are_in, S.countries_in_world))), pc(S.countries_we_are_in, S.countries_in_world), 'wgmn'),
    S.countries_wgmn != null ? tile('globe', 'WGMN countries', String(S.countries_wgmn), tf('{1} WGMN only · {2} with both', S.countries_wgmn_only ?? 0, S.countries_with_both_networks_counted_once ?? 0), pc(S.countries_wgmn, S.countries_we_are_in), 'wgmn') : null,
    S.countries_wnnn != null ? tile('globe', 'WNNN countries', String(S.countries_wnnn), tf('{1} WNNN only · {2} with both', S.countries_wnnn_only ?? 0, S.countries_with_both_networks_counted_once ?? 0), pc(S.countries_wnnn, S.countries_we_are_in), 'wnnn') : null,
    tile('users', 'Country seats filled', `${S.country_seats_filled ?? 0}/${S.country_seats ?? 788}`, tf('{1} volunteer leaders serving', L.serving ?? 0), pc(S.country_seats_filled, S.country_seats), 'wnnn'),
    tile('book', 'Monthly reports in', `${R.submitted ?? 0}/${R.expected ?? 0}`, tf('{1} overdue · {2} reviewed', R.overdue ?? 0, R.reviewed ?? 0), pc(R.submitted, R.expected), 'wgmn'),
    tile('tasks', 'HQ tasks submitted', (T.percent_submitted ?? 0) + '%', tf('{1} assigned · {2} overdue', T.hq_assigned ?? 0, T.overdue ?? 0), T.hq_assigned ? T.percent_submitted : null, 'wnnn'),
    tile('check', 'Average compliance', String(L.average_compliance_score ?? '—'), tf('{1} leaders below 50', L.below_50 ?? 0), L.average_compliance_score ?? 0, 'wgmn'),
    tile('grid', 'Chapters at 30+', `${C.at_minimum_30 ?? 0}/${C.total ?? 0}`, tf('{1} proposals waiting', C.proposals_waiting ?? 0), pc(C.at_minimum_30, C.total), 'wnnn'));
}
function sumSections(text) {
  const secs = []; let cur = null;
  String(text).split('\n').map((l) => l.trim()).filter(Boolean).forEach((l) => { const k = l.replace(/[:*#]/g, '').trim().toUpperCase();
    if (/^[A-Z][A-Z ,&]+$/.test(l.replace(/[:*#]/g, '').trim())) { cur = { k, items: [] }; secs.push(cur); } else { if (!cur) { cur = { k: 'OVERVIEW', items: [] }; secs.push(cur); } cur.items.push(l.replace(/^[-*•]\s*/, '')); } });
  return h('div', { class: 'aisum__grid' }, secs.map((sx) => { const m = SEC[sx.k] || ['spark', sx.k.charAt(0) + sx.k.slice(1).toLowerCase(), 'wgmn'];
    return h('section', { class: 'aisum__sec aisum__sec--' + m[2] + (sx.k === 'ACTIONS' || sx.k === 'LEADERS NEEDING ATTENTION' ? ' aisum__sec--wide' : '') }, h('h3', {}, h('span', { class: 'aisum__ic' }, icon(m[0], 16)), t(m[1])),
      h('ul', {}, sx.items.map((it) => h('li', {}, ...bold(it))))); }));
}
export function execCard() {
  const body = h('div', { class: 'aisum__body' }, sk.rows(5)); const meta = h('small', { class: 'aisum__meta' }); let last = null;
  const paint = (s) => { last = s; meta.replaceChildren(h('span', { class: 'aisum__pill', text: s.source === 'ai' ? t('Written by AI from live WDOS figures') : t('Written by WDOS from the figures') }), ' ' + fmtDate(s.created_at));
    body.replaceChildren(...[sumTiles(s.figures), sumSections(s.summary)].filter(Boolean)); };
  const refresh = h('button', { class: 'btn btn--ghost btn--s aisum__btn', type: 'button', onclick: async () => { refresh.disabled = true; body.replaceChildren(sk.rows(4)); try { paint(await api('/hq/ai/executive', {})); } catch (e) { body.replaceChildren(empty('x', t('The summary did not load'), e.message)); } finally { refresh.disabled = false; } } }, icon('spark', 16), ' ', t('Refresh'));
  const listen = listenBtn(() => last ? String(last.summary).replace(/^[-*•]\s*/gm, '') : '', 'Listen');
  api('/hq/ai/executive').then(paint).catch((e) => body.replaceChildren(empty('x', t('The summary did not load'), e.message)));
  return h('section', { class: 'card aisum' },
    h('header', { class: 'aisum__head' }, h('div', { class: 'aisum__orb' }, icon('spark', 24)),
      h('div', { class: 'grow' }, h('h2', { text: t('AI executive summary') }), h('p', { text: t('Every leader\'s reports, tasks and compliance, the structure and the chapters, summarised for the Founder and HQ. Refreshed every morning.') }), meta),
      h('div', { class: 'aisum__acts' }, listen, refresh, h('a', { class: 'btn btn--s aisum__btn', href: '#/hq/oversight' }, icon('users', 16), ' ', t('Every leader')))),
    body);
}

export async function render(root) {
  const sel = (opts, label) => h('select', { class: 'input', 'aria-label': t(label), style: 'width:auto' }, opts.map(([v, l]) => h('option', { value: v, text: t(l) })));
  const net = sel([['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], 'Network');
  const lvl = sel([['', 'Every level'], ['country', 'Country'], ['state_region', 'State / Region'], ['lga', 'LGA / District'], ['community_cluster', 'Community Cluster'], ['chapter', 'Chapter']], 'Level');
  const flag = sel([['', 'Every leader'], ['report', 'Report overdue or returned'], ['tasks', 'With overdue tasks'], ['low', 'Score below 50'], ['onboarding', 'Onboarding not finished']], 'Show');
  const cc = h('input', { class: 'input', placeholder: t('Country code'), maxlength: 2, style: 'max-width:130px' }); const q = h('input', { class: 'input', type: 'search', placeholder: t('Find a leader or place'), style: 'max-width:220px' });
  const kpis = h('div', { class: 'row row--4' }); const list = h('div', {}, sk.rows(6)); const note = h('div'); const links = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' });
  const params = () => new URLSearchParams(Object.entries({ network: net.value, level: lvl.value, flag: flag.value, country: cc.value.toUpperCase(), q: q.value.trim() }).filter(([, v]) => v)).toString();
  async function load() {
    links.replaceChildren(h('a', { class: 'btn btn--quiet btn--s', href: '/api/hq/oversight/export?format=xlsx&' + params(), text: t('Export to Excel') }), h('a', { class: 'btn btn--ghost btn--s', href: '/api/hq/oversight/export?format=pdf&' + params(), text: t('Export to PDF') }));
    let d; try { d = await api('/hq/oversight?' + params()); } catch (e) { list.replaceChildren(empty('x', t('Leaders did not load'), e.message)); return; }
    kpis.replaceChildren(kpiCard('users', 'Leaders in this view', d.total, d.average === null ? '' : tf('average score {1}', d.average)), kpiCard('book', 'Monthly reports in', d.counts.reports_in, tf('{1} overdue', d.counts.report_overdue)),
      kpiCard('tasks', 'With overdue tasks', d.counts.tasks_overdue, ''), kpiCard('x', 'Score below 50', d.counts.below_50, ''));
    list.replaceChildren(d.rows.length ? table(['Leader', 'Monthly report', 'Tasks handed in', 'Onboarding', 'Last sign-in', 'Score', 'Needs attention'], d.rows.map((r) => ({ r, cells: [
      h('div', {}, h('b', { text: r.name }), h('small', { class: 'faint', style: 'display:block', text: r.title + ' · ' + r.place })),
      tag(REP[r.report]?.[0] || r.report, REP[r.report]?.[1]), r.task_rate === null ? '—' : tf('{1}% ({2} overdue)', r.task_rate, r.tasks_overdue), r.onboarding + '%', r.last_seen_at ? fmtDate(r.last_seen_at) : t('Never'),
      h('div', { style: 'display:grid;gap:4px;min-width:80px' }, meter(r.score, r.score >= 70 ? 'ok' : 'no'), h('small', { text: String(r.score) })), h('small', { text: r.flags.map(t).join('; ') })] })), (x) => leaderNote(x.r)) : empty('users', t('No leader in this view'), ''));
    note.replaceChildren(h('small', { class: 'faint', text: t(d.scoring) }));
  }
  const noteBox = h('div');
  async function leaderNote(r) {
    noteBox.replaceChildren(card(r.name, r.title + ' · ' + r.place, sk.rows(3))); noteBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
    try { const n = await api('/hq/ai/leader/' + r.user_id);
      noteBox.replaceChildren(card(r.name, r.title + ' · ' + r.place, h('div', { style: 'display:grid;gap:6px' }, String(n.note).split('\n').filter(Boolean).map((l) => h('p', { style: 'margin:0', text: l.replace(/^[-*]\s*/, '• ') })),
        h('small', { class: 'faint', text: n.source === 'ai' ? t('Written by the WDOS AI from her figures') : t('Written by WDOS from her figures') }),
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet btn--s', href: '#/tasks/history?user=' + r.user_id, text: t('Her task history') }), h('a', { class: 'btn btn--ghost btn--s', href: '#/members/' + r.user_id, text: t('Her profile') }))))); }
    catch (e) { toast(t('The note did not load'), e.message, 'bad'); }
  }
  [net, lvl, flag].forEach((x) => x.addEventListener('change', load)); let tm; [q, cc].forEach((x) => x.addEventListener('input', () => { clearTimeout(tm); tm = setTimeout(load, 350); }));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, execCard(), kpis, noteBox,
    card('Every serving leader', 'Tap a leader for an AI note on her reports, tasks and compliance.', h('div', { style: 'display:grid;gap:12px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, net, lvl, flag, cc, q), links, list, note))));
  load();
}
