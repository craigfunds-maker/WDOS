/* v109.68: Quality assurance and compliance (area 36), retention (29), policies and job descriptions, human review of translations, and delivery. */
import { h, t, tf, card, toast, api, tag, table, form, formPanel, action, opsNav, fmtDate, kpiCard, nav } from '../opsui.js';
import { sk, empty } from '../ui.js';

const SUB = [['#/quality', 'Overview'], ['#/quality/policies', 'Policies and job descriptions'], ['#/quality/translations', 'Translation review'], ['#/quality/delivery', 'Delivery of messages']];
export async function render(root, params) {
  root.replaceChildren(sk.rows(5)); const tab = params && params.tab;
  const frame = (cur, ...kids) => root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(true, '#/quality'), nav(SUB, cur), ...kids));
  try {
    if (tab === 'policies') return await policies(frame); if (tab === 'translations') return await translations(frame); if (tab === 'delivery') return await delivery(frame);
    await overview(frame, root);
  } catch (e) { root.replaceChildren(empty('x', t('Quality did not load'), e.message)); }
}
async function overview(frame, root) {
  const d = await api('/hq/quality'); const staff = await api('/hq/briefing/settings'); const reload = () => render(root);
  const items = h('div', { class: 'list' }, d.items.map((i) => h('a', { class: 'list__link', href: i.link, style: 'display:flex;gap:12px' }, h('span', { class: 'grow', text: t(i.label) }), h('b', { style: i.n ? 'color:var(--accent)' : '', text: String(i.n) }))));
  const owners = [['', '—'], ...staff.staff.map((s) => [s.id, s.name])];
  const acts = d.actions.length ? table(['Action', 'Responsible', 'Due', 'Status', ''], d.actions.map((a) => { const n = h('input', { class: 'input', placeholder: t('What was done') });
    return { cells: [h('div', {}, h('b', { text: a.subject }), a.detail ? h('small', { style: 'display:block', text: a.detail }) : null, a.closed_note ? h('small', { class: 'muted', style: 'display:block', text: a.closed_note }) : null), a.owner, a.due_on ? fmtDate(a.due_on) : '—', tag(a.status, a.status === 'open' && a.due_on && a.due_on < new Date().toISOString().slice(0, 10) ? 'overdue' : a.status),
      a.status === 'open' ? h('span', { style: 'display:flex;gap:6px' }, n, action('Close', () => api(`/quality/actions/${a.id}/close`, { note: n.value }), reload)) : ''] }; })) : h('p', { class: 'muted', style: 'margin:0', text: t('No corrective actions.') });
  const R = d.retention;
  const sw = (k, on, label) => action(on ? tf('{1}: on. Switch off', t(label)) : tf('{1}: off. Switch on', t(label)), () => api('/hq/quality/settings', { [k]: !on }), reload, on ? 'btn btn--s' : 'btn btn--ghost btn--s');
  frame('#/quality',
    card(t('Outstanding compliance requirements'), t('Counted by WDOS now. Each opens the records behind it.'), items),
    card(t('Corrective actions'), t('The responsible person is told, sees it under My appointment and is reminded when it falls due.'), h('div', { style: 'display:grid;gap:12px' },
      formPanel('Open a corrective action', [{ k: 'subject', label: 'What must be corrected' }, { k: 'detail', label: 'Details', type: 'textarea' }, { type: 'row', fields: [{ k: 'owner_id', label: 'Responsible person (HQ, or type a leader\'s WDOS number below)', type: 'select', options: owners }, { k: 'due_on', label: 'Due', type: 'date' }] }, { k: 'ref_id', label: 'Or a leader\'s WDOS account number (from Members)', type: 'number', min: 1 }],
        (v) => api('/hq/quality/actions', { ...v, owner_id: v.owner_id || v.ref_id, ref_kind: v.ref_id ? 'user' : '' }), reload), acts)),
    card(t('Volunteer engagement and retention'), t('Active means signed in within 30 days. Quiet means not seen for 30 days, or never signed in two weeks after joining.'), h('div', { style: 'display:grid;gap:14px' },
      h('div', { class: 'row row--3' }, kpiCard('users', 'People gone quiet', R.quiet, ''), kpiCard('send', 'Re-engagement messages, 30 days', R.nudged_30d, ''), kpiCard('award', 'Leadership levels measured', R.levels.length, '')),
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, sw('reengage_on', R.reengage_on, 'Automatic re-engagement messages'), sw('recognise_on', R.recognise_on, 'Monthly recognition of the top leaders'),
        action('Send re-engagement messages now (up to 80)', () => api('/hq/quality/settings', { reengage_now: true }), (r) => { toast(t('Sent'), tf('{1} people', r.sent), 'ok'); reload(); }, 'btn btn--quiet btn--s')),
      h('small', { class: 'muted', text: t('Each person gets at most one re-engagement message in 30 days, in the app, by phone notification and by email.') }),
      table(['Leadership level', 'Leaders', 'Active in 30 days', 'Retention'], R.levels.map((l) => ({ cells: [t(l.level.replace('_', ' ')), String(l.leaders), String(l.active), l.rate === null ? '—' : l.rate + '%'] }))),
      table(['Country', 'Members and envoys', 'Active', 'Never signed in', 'Retention', 'Leader retention'], R.countries.map((c) => ({ cells: [c.name || c.key || '—', String(c.total), String(c.active), String(c.never), c.rate === null ? '—' : c.rate + '%', c.leader_rate === null ? '—' : c.leader_rate + '%'] }))))),
    card(t('Scheduled alerts today'), t('Prayer, inspiration and birthday messages. A missed one is sent again by the delivery check.'), table(['Alert', 'Sent', 'When'], d.alerts.map((a) => ({ cells: [t(a.label), a.sent === null ? '—' : tag(a.sent ? 'Sent' : 'Not yet', a.sent ? 'approved' : 'pending'), a.when || ''] })))));
}
async function policies(frame) {
  const d = await api('/hq/policies');
  const re = () => { location.hash = '#/quality/policies?r=' + Date.now(); };
  frame('#/quality/policies',
    card(t('WODDI policies for leaders'), tf('{1} serving leaders. Each acknowledges every active policy; a changed policy is acknowledged again.', d.leaders), h('div', { style: 'display:grid;gap:12px' },
      d.items.length ? table(['Policy', 'Version', 'Acknowledged', ''], d.items.map((p) => ({ cells: [h('b', { text: p.title }), String(p.version), tf('{1} of {2}', p.acked, d.leaders), formPanel('Change', [{ k: 'title', label: 'Title' }, { k: 'body', label: 'Full text', type: 'textarea', rows: 8, max: 20000 }, { k: 'inactive', label: 'Withdraw this policy', type: 'check' }], (v) => api('/hq/policies', { ...v, code: p.code, audience: p.audience }), re, p)] }))) : h('p', { class: 'muted', style: 'margin:0', text: t('No policies yet.') }),
      formPanel('Add a policy', [{ type: 'row', fields: [{ k: 'code', label: 'Short code (e.g. code-of-conduct)', max: 40 }, { k: 'audience', label: 'Who acknowledges it', type: 'select', options: [['leaders', 'Volunteer leaders'], ['all', 'Everyone']] }] }, { k: 'title', label: 'Title' }, { k: 'body', label: 'Full text', type: 'textarea', rows: 8, max: 20000 }], (v) => api('/hq/policies', v), re))),
    card(t('Job descriptions'), t('Each leadership role\'s job description goes into the leader\'s kit. Write them in the words HQ has approved.'), h('div', { style: 'display:grid;gap:10px' }, d.roles.map((r) => h('div', { class: 'panel', style: 'display:grid;gap:8px' },
      h('div', { style: 'display:flex;gap:8px;align-items:center' }, h('b', { class: 'grow', text: r.title_wgmn + (r.title_wnnn && r.title_wnnn !== r.title_wgmn ? ' / ' + r.title_wnnn : '') }), tag(r.jd ? 'Written' : 'Missing', r.jd ? 'approved' : 'overdue')),
      formPanel(r.jd ? 'Change the job description' : 'Write the job description', [{ k: 'body', label: 'Responsibilities, reporting line, expected results', type: 'textarea', rows: 8, max: 20000 }], (v) => api('/hq/policies', { code: 'jd:' + r.code, title: 'Job description: ' + r.title_wgmn, body: v.body }), re, r.jd || {}))))));
}
async function translations(frame) {
  const d = await api('/hq/translations/review');
  frame('#/quality/translations', card(t('Machine translations waiting for a person'), t('Announcements go out in five languages. Check the wording here; your corrected text replaces the machine translation.'),
    d.items.length ? h('div', { style: 'display:grid;gap:14px' }, d.items.map((x) => { const f = form([{ k: 'title', label: tf('Title in {1}', x.lang) }, { k: 'body', label: tf('Text in {1}', x.lang), type: 'textarea', rows: 5, max: 8000 }], x);
      return h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('small', { class: 'muted', text: tf('English: {1}', x.en_title) }), h('p', { style: 'margin:0;white-space:pre-wrap;color:var(--ink-3)', text: x.en_body }), f.node,
        action('Approve this translation', () => api('/hq/translations/review', { ...f.values(), announcement_id: x.announcement_id, lang: x.lang }), () => { toast(t('Saved'), '', 'ok'); location.hash = '#/quality/translations?r=' + Date.now(); })); })) : empty('check', t('Nothing waiting'), '')));
}
async function delivery(frame) {
  const d = await api('/hq/delivery-watch');
  frame('#/quality/delivery', card(t('Delivery of messages'), tf('{1} emails failed in 7 days; {2} not yet resolved. A failed email reaches the person inside WDOS instead.', d.counts.failed_7d, d.counts.unresolved), h('div', { style: 'display:grid;gap:12px' },
    action('Run the delivery check now', () => api('/hq/delivery-watch/run', {}), (r) => { toast(t('Done'), JSON.stringify(r.done), 'ok'); location.hash = '#/quality/delivery?r=' + Date.now(); }),
    table(['Alert', 'Sent today', 'When'], d.alerts.map((a) => ({ cells: [t(a.label), a.sent === null ? '—' : tag(a.sent ? 'Sent' : 'Not yet', a.sent ? 'approved' : 'pending'), a.when || ''] }))),
    d.failed.length ? table(['To', 'Subject', 'Error', 'Resolved'], d.failed.map((m) => ({ cells: [m.to_email, m.subject, m.last_error || '', m.resolved_at ? tf('{1}, {2}', m.resolved_how.replace('_', ' '), fmtDate(m.resolved_at)) : t('Not yet')] }))) : h('p', { class: 'muted', style: 'margin:0', text: t('No failed emails.') }))));
}
