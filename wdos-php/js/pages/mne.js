/* v109.138: the M&E dashboard for the Programme, Monitoring & Evaluation Officer and HQ heads. Both networks, every level down to the
 * chapter: leaders, members and chapters, reports, tasks, meetings, learning, programmes, targets and partner outreach, a six-month trend,
 * a table by country, a verification queue (Verified or Queried, with the leader told what to correct) and CSV exports. */
import { h, t, tf, icon, card, sk, empty, toast, fmtDate } from '../ui.js';
import { api } from '../api.js';
import { kpiCard, meter, table, nav, pctText } from '../opsui.js';
import { lineChart, bars, donut, seriesColor, legend } from '../charts.js';

const LEVELS = [['', 'All levels'], ['country', 'Country'], ['state_region', 'State or region'], ['lga', 'LGA or district'], ['community_cluster', 'Community cluster'], ['chapter', 'Chapter']];
const iso = (d) => d.toISOString().slice(0, 10);
const when = (s) => s ? fmtDate(s, { day: 'numeric', month: 'short', year: 'numeric' }) : '';
const F = { network: '', country: '', level: '', from: iso(new Date(Date.now() - 29 * 864e5)), to: iso(new Date()) };

export async function render(root, params = {}) {
  const tab = ['verify', 'countries'].includes(params.tab) ? params.tab : 'overview';
  const head = h('div', { style: 'display:grid;gap:12px' },
    h('div', {}, h('h1', { class: 'display', style: 'margin:0', text: t('Monitoring & Evaluation') }), h('p', { class: 'muted', style: 'margin:4px 0 0', text: t('Every figure is counted from WDOS records: both networks, every level down to the chapter. Demo accounts and seats left out of the official counts are not counted.') })),
    nav([['#/hq/mne', 'Overview'], ['#/hq/mne/verify', 'Verification'], ['#/hq/mne/countries', 'By country']], location.hash.split('?')[0] === '#/hq/mne' ? '#/hq/mne' : '#/hq/mne/' + tab));
  const body = h('div', {}, sk.rows(6));
  root.replaceChildren(h('div', { style: 'display:grid;gap:16px' }, head, body));
  if (tab === 'verify') return verify(body);
  const filters = h('div', { class: 'card', style: 'padding:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:end' });
  body.before(filters);
  const load = async () => {
    body.replaceChildren(sk.rows(6));
    let d; try { d = await api('/hq/mne?' + new URLSearchParams(F)); } catch (e) { body.replaceChildren(empty('bell', t('The dashboard did not load'), e.message)); return; }
    drawFilters(filters, d, load);
    (tab === 'countries' ? countries : overview)(body, d);
  };
  load();
}

function drawFilters(box, d, load) {
  const sel = (k, opts, label) => { const s = h('select', { class: 'input', 'aria-label': t(label) }, opts.map(([v, l]) => h('option', { value: v, text: t(l), selected: F[k] === v }))); s.addEventListener('change', () => { F[k] = s.value; load(); }); return h('label', { class: 'field', style: 'margin:0' }, h('small', { text: t(label) }), s); };
  const date = (k, label) => { const i = h('input', { class: 'input', type: 'date', value: F[k] }); i.addEventListener('change', () => { if (i.value) { F[k] = i.value; load(); } }); return h('label', { class: 'field', style: 'margin:0' }, h('small', { text: t(label) }), i); };
  const ex = (kind, label) => h('a', { class: 'btn btn--ghost btn--s', href: '/api/hq/mne/export.csv?' + new URLSearchParams({ ...F, kind }) }, icon('download', 16), ' ', t(label));
  box.replaceChildren(sel('network', [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], 'Network'),
    sel('country', [['', 'All countries'], ...d.countries.map((c) => [c.code, c.name || c.code])], 'Country'), sel('level', LEVELS, 'Leadership level'),
    date('from', 'From'), date('to', 'To'),
    h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;margin-inline-start:auto' }, ex('countries', 'Countries (CSV)'), ex('learning', 'Learning (CSV)'), ex('reports', 'Reports (CSV)'), ex('tasks', 'Tasks (CSV)')));
}

function overview(box, d) {
  const L = d.leaders, M = d.members, R = d.reports, T = d.tasks, G = d.meetings, P = d.learning;
  const k = (ic, l, v, f, href) => kpiCard(ic, l, v, f, href);
  const sect = (title, sub, ...kids) => card(t(title), sub ? t(sub) : null, h('div', { style: 'display:grid;gap:14px' }, ...kids));
  const grid = (...x) => h('div', { class: 'row row--4' }, ...x);
  const rate = (label, v) => h('div', { style: 'display:grid;gap:6px' }, h('div', { style: 'display:flex;justify-content:space-between' }, h('small', { text: t(label) }), h('b', { text: pctText(v) })), v === null ? null : meter(v));
  // trend
  const tr = h('div'); const tr2 = h('div');
  const lv = h('div'); bars(lv, { rows: L.by_level.map((l) => ({ label: t(l.label), segments: [{ name: 'WGMN', color: seriesColor.WGMN, value: l.WGMN }, { name: 'WNNN', color: seriesColor.WNNN, value: l.WNNN }] })) });
  const lrn = h('div'); donut(lrn, { label: t('leaders'), items: [{ name: t('Certified'), value: P.certified, color: 'var(--s-wnnn)' }, { name: t('Learning'), value: P.learning, color: 'var(--s-wgmn)' }, { name: t('Not started'), value: P.not_started, color: 'var(--line)' }] });
  box.replaceChildren(h('div', { style: 'display:grid;gap:16px' },
    h('small', { class: 'muted', text: tf('{1} to {2} · updated {3}', when(d.from), when(d.to), fmtDate(d.as_of, { hour: '2-digit', minute: '2-digit' })) }),
    sect('Volunteer leaders', 'Serving leaders on their seats.', grid(k('users', 'Leaders', L.total, tf('WGMN {1} · WNNN {2}', L.WGMN, L.WNNN), '#/members?kind=leaders'), k('check', 'Active this week', L.active_7d, tf('{1} in the last 30 days', L.active_30d)),
      k('bell', 'Never signed in', L.never_signed_in, t('Follow up with them'), '#/hq/learning'), k('award', 'Appointed in this period', L.appointed_in_period, tf('{1} agreements not yet accepted', L.agreement_pending)), k('globe', 'Countries with leaders', L.countries, tf('{1} envoys', L.envoys))),
      h('div', { class: 'grid2' }, h('div', {}, h('b', { text: t('Leaders at each level') }), legend([{ name: 'WGMN', color: seriesColor.WGMN }, { name: 'WNNN', color: seriesColor.WNNN }]), lv),
        h('div', {}, h('b', { text: t('Personal Development Courses') }), lrn, h('a', { href: '#/hq/learning', class: 'btn btn--ghost btn--s', style: 'margin-top:8px' }, t('Open Leader learning'))))),
    sect('Members and chapters', null, grid(k('users', 'Members', M.total, tf('{1} joined in this period', M.new_in_period), '#/members'), k('check', 'Members active this week', M.active_7d, ''),
      k('grid', 'Chapters', M.chapters, tf('{1} active', M.chapters_active), '#/chapters'), k('pin', 'In a chapter', M.in_chapter, tf('{1} waiting for a chapter', M.waiting_for_chapter)))),
    sect('Reports from leaders', 'Monthly reports due and sent in the period, and what M&E has verified.', grid(k('tasks', 'Due in this period', R.due_in_period, '', '#/reporting'), k('send', 'Sent in this period', R.submitted_in_period, tf('{1} on time', R.on_time_in_period)),
      k('bell', 'Overdue', R.overdue, t('Drafts and returned reports past the due date')), k('eye', 'Waiting for review', R.awaiting_review, '', '#/hq/mne/verify'), k('shield', 'Verified by M&E', R.verified, tf('{1} queried', R.queried))),
      h('div', { class: 'grid2' }, rate('Submission rate', R.submission_rate), rate('On-time rate', R.on_time_rate))),
    sect('Tasks', null, grid(k('tasks', 'Assigned in this period', T.assigned_in_period, '', '#/tasks'), k('check', 'Completed in this period', T.completed_in_period, ''), k('clock', 'Open', T.open, tf('{1} overdue', T.overdue)), k('eye', 'Waiting for approval', T.awaiting_approval, '')), rate('Completion rate', T.completion_rate)),
    sect('Meetings', null, grid(k('camera', 'WDOS meetings held', G.live_held, G.avg_attendance !== null ? tf('{1} people on average', G.avg_attendance) : '', '#/live'), k('users', 'Attendance', G.live_attendees, ''), k('book', 'Minutes ready', G.minutes_ready, ''), k('calendar', 'Leaders\u2019 meetings', G.leader_meetings, ''))),
    sect('Programmes, targets and partners', null, grid(...d.programmes.by_status.map((p) => k('route', tf('Programmes {1}', t(String(p.status).replace(/_/g, ' '))), p.c, '', '#/programmes')),
      k('bell', 'Completed, not evaluated', d.programmes.completed_without_evaluation, d.programmes.average_score !== null ? tf('Average score {1}', d.programmes.average_score) : ''),
      k('chart', 'Targets', d.targets.total, tf('{1} due in 30 days · {2} past due', d.targets.due_30d, d.targets.past_due), '#/targets'),
      k('globe', 'Partner organisations emailed', d.outreach.sent, tf('{1} opened · {2} clicked · {3} answered', d.outreach.opened, d.outreach.clicked, d.outreach.responded), '#/hq/outreach'))),
    sect('The last six months', null, legend([{ name: t('New members'), color: seriesColor.WGMN }, { name: t('Leaders appointed'), color: seriesColor.WNNN }]), tr,
      legend([{ name: t('Reports sent'), color: seriesColor.WGMN }, { name: t('Tasks completed'), color: seriesColor.WNNN }, { name: t('Certificates'), color: 'var(--accent)' }]), tr2)));
  lineChart(tr, { labels: d.trend.map((x) => x.month), series: [{ name: t('New members'), color: seriesColor.WGMN, values: d.trend.map((x) => x.members) }, { name: t('Leaders appointed'), color: seriesColor.WNNN, values: d.trend.map((x) => x.leaders) }] });
  lineChart(tr2, { labels: d.trend.map((x) => x.month), series: [{ name: t('Reports sent'), color: seriesColor.WGMN, values: d.trend.map((x) => x.reports) }, { name: t('Tasks completed'), color: seriesColor.WNNN, values: d.trend.map((x) => x.tasks_done) }, { name: t('Certificates'), color: 'var(--accent)', values: d.trend.map((x) => x.certificates) }] });
}

function countries(box, d) {
  box.replaceChildren(d.by_country.length ? card(t('By country'), tf('Leaders now, and reports and tasks completed from {1} to {2}.', when(d.from), when(d.to)),
    table(['Country', 'WGMN leaders', 'WNNN leaders', 'Active this week', 'Members', 'Reports sent', 'Tasks completed'], d.by_country.map((c) => ({ cells: [c.name || c.code, c.WGMN, c.WNNN, c.active_7d, c.members, c.reports, c.tasks_done] }))))
    : empty('globe', t('No leaders match these filters'), t('Change the network, country or level.')));
}

async function verify(box) {
  let kind = 'report';
  const draw = async () => {
    const list = h('div', {}, sk.rows(5));
    box.replaceChildren(h('div', { style: 'display:grid;gap:12px' }, h('p', { class: 'muted', style: 'margin:0', text: t('Open the record, check it against the evidence, then mark it Verified, or Queried with what needs correcting. A query is sent to the leader responsible, signed with your name and role.') }),
      h('div', { class: 'tabs' }, [['report', 'Reports'], ['task', 'Tasks'], ['programme', 'Programmes']].map(([k, l]) => h('button', { type: 'button', class: 'tab', 'aria-selected': String(kind === k), onclick: () => { kind = k; draw(); } }, t(l)))), list));
    let r; try { r = await api('/hq/mne/verify?kind=' + kind); } catch (e) { list.replaceChildren(empty('bell', t('Did not load'), e.message)); return; }
    if (!r.items.length) { list.replaceChildren(empty('check', t('Nothing waiting'), t('Records appear here when leaders send them in.'))); return; }
    list.replaceChildren(h('div', { class: 'list' }, r.items.map((it) => {
      const note = h('textarea', { class: 'input', rows: 2, maxlength: 2000, placeholder: t('Note (needed for a query)') }); const err = h('small', { class: 'err' });
      const mark = (res) => h('button', { class: res === 'verified' ? 'btn btn--s' : 'btn btn--ghost btn--s', type: 'button', onclick: async (e) => { err.textContent = ''; e.target.disabled = true;
        try { await api('/hq/mne/verify', { kind, id: it.id, result: res, note: note.value }); toast(t(res === 'verified' ? 'Marked verified' : 'Query sent'), '', 'ok'); draw(); } catch (x) { err.textContent = x.message; e.target.disabled = false; } } }, t(res === 'verified' ? 'Verified' : 'Query'));
      const c = it.check;
      return h('div', { style: 'display:grid;gap:8px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;align-items:center' },
        h('div', { class: 'grow' }, h('a', { href: it.url, text: it.title || ('#' + it.id) }), h('small', { style: 'display:block', class: 'muted', text: [it.network, it.unit_label, it.who, t(String(it.status).replace(/_/g, ' ')), it.due_on && tf('due {1}', when(it.due_on)), it.submitted_at && tf('sent {1}', when(it.submitted_at)), it.on_time === 0 || it.on_time === '0' ? t('late') : null].filter(Boolean).join(' · ') })),
        c ? h('span', { class: 'tag' + (c.result === 'verified' ? ' tag--wnnn' : ' tag--bad'), title: [c.by_name, when(c.created_at), c.note].filter(Boolean).join(' · '), text: t(c.result === 'verified' ? 'Verified' : 'Queried') }) : h('span', { class: 'tag', text: t('Not checked') })),
        c && c.note ? h('small', { text: c.by_name + ': ' + c.note }) : null, note, h('div', { style: 'display:flex;gap:8px' }, mark('verified'), mark('queried')), err);
    })));
  };
  draw();
}
