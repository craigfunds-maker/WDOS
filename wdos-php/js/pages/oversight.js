/* v109.71: every serving leader's monthly report, tasks and compliance on one page, scored and filtered, with the AI executive
 * summary at the top and an AI note on any one leader. Exports to Excel and PDF. */
import { h, t, tf, card, api, toast, table, kpiCard, meter, tag, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';

const REP = { pending: ['Pending', 'pending'], submitted: ['Submitted', 'submitted'], under_review: ['Under review', 'submitted'], reviewed: ['Reviewed', 'approved'], returned: ['Clarification requested', 'returned'], overdue: ['Overdue', 'overdue'] };

export function execCard() {
  const body = h('div', {}, sk.rows(5)); const meta = h('small', { class: 'faint' });
  const paint = (s) => { meta.textContent = (s.source === 'ai' ? t('Written by the WDOS AI from the figures') : t('Written by WDOS from the figures (the AI service did not answer)')) + ' · ' + fmtDate(s.created_at);
    body.replaceChildren(h('div', { class: 'aisum', style: 'display:grid;gap:4px' }, String(s.summary).split('\n').filter((l) => l.trim()).map((l) => /^[A-Z][A-Z ,&]+$/.test(l.trim()) ? h('b', { style: 'margin-top:8px', text: t(l.trim()) }) : h('p', { style: 'margin:0', text: l.replace(/^[-*]\s*/, '• ') })))); };
  const refresh = h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => { refresh.disabled = true; body.replaceChildren(sk.rows(4)); try { paint(await api('/hq/ai/executive', {})); } catch (e) { body.replaceChildren(empty('x', t('The summary did not load'), e.message)); } finally { refresh.disabled = false; } } }, t('Write it again now'));
  api('/hq/ai/executive').then(paint).catch((e) => body.replaceChildren(empty('x', t('The summary did not load'), e.message)));
  return card('AI executive summary', 'Every leader\'s reports, tasks and compliance, the structure and the chapters, summarised for the Founder and HQ. Refreshed every morning.', h('div', { style: 'display:grid;gap:10px' }, body, h('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap' }, refresh, h('a', { class: 'btn btn--quiet btn--s', href: '#/hq/oversight', text: t('Every leader, one by one') }), meta)));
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
