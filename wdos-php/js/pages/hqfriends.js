/* v109.140: HQ's Friends of WODDI work: the applications queue, introductions by desk, each case with its history, the public
 * link and QR code, monthly/quarterly/annual reports, and the desks and resources HQ can change. Server rules decide what
 * each action may do; this page only shows them. */
import { h, t, tf, icon, card, fmtDate, toast, api, kpiCard, table, tag, nav, qs } from '../opsui.js';
import { field, said, empty, sk } from '../ui.js';
import { go } from '../app.js';

const BASE = '#/hq/friends';
const ITAG = { new: 'open', in_progress: 'in_progress', done: 'completed', closed: '' };
const ISTAT = { new: 'New', in_progress: 'In progress', done: 'Completed', closed: 'Closed' };
const OUTCOMES = [['', 'No outcome yet'], ['member', 'Joined as a member'], ['leader', 'Appointed as a leader'], ['friend', 'Became a Friend'], ['partner', 'Became a partner'], ['programme', 'Took part in a programme'], ['support', 'Support arranged'], ['none', 'No result']];

export async function render(root, params = {}) {
  const tab = params.tab || 'apps';
  root.append(nav([[BASE, 'Applications'], [BASE + '/intros', 'Introductions'], [BASE + '/report', 'Reports'], [BASE + '/links', 'Link and QR code'], [BASE + '/settings', 'Desks and resources']],
    { apps: BASE, a: BASE, intros: BASE + '/intros', i: BASE + '/intros', report: BASE + '/report', links: BASE + '/links', settings: BASE + '/settings' }[tab] || BASE));
  const box = h('div', { style: 'margin-top:14px' }, sk.rows(6)); root.append(box);
  try {
    if (tab === 'a' && params.id) return await appCase(box, params.id);
    if (tab === 'i' && params.id) return await introCase(box, params.id);
    if (tab === 'intros') return await queue(box, 'intros');
    if (tab === 'report') return await report(box);
    if (tab === 'links') return await links(box);
    if (tab === 'settings') return await settings(box);
    return await queue(box, 'apps');
  } catch (e) { box.replaceChildren(h('p', { class: 'err', text: e.message })); }
}

async function queue(box, type) {
  const q = qs(); const p = { type, status: q.get('status') || 'open', country: q.get('country') || '', owner: q.get('owner') || '', overdue: q.get('overdue') || '', q: q.get('q') || '', desk: q.get('desk') || '' };
  const r = await api('/hq/friends?' + new URLSearchParams(p));
  const C = r.counts; const here = type === 'apps' ? BASE : BASE + '/intros';
  const set = (k, v) => { const n = new URLSearchParams(p); n.delete('type'); if (v) n.set(k, v); else n.delete(k); go(here + '?' + n.toString()); };
  const status = h('select', { class: 'input', 'aria-label': t('Stage') }, (type === 'apps' ? [['open', 'Open'], ...Object.entries(r.status), ['all', 'All']] : [['open', 'Open'], ...Object.entries(ISTAT), ['all', 'All']]).map(([k, l]) => h('option', { value: k, text: t(l) })));
  status.value = p.status; status.onchange = () => set('status', status.value);
  const owner = h('select', { class: 'input', 'aria-label': t('Owner') }, [['', 'Any owner'], ['me', 'Mine'], ['none', 'No owner']].map(([k, l]) => h('option', { value: k, text: t(l) }))); owner.value = p.owner; owner.onchange = () => set('owner', owner.value);
  const desk = type === 'intros' ? h('select', { class: 'input', 'aria-label': t('Desk') }, h('option', { value: '', text: t('Every desk') }), Object.entries(r.desks).filter(([k]) => !['applications', 'backup'].includes(k)).map(([k, l]) => h('option', { value: k, text: t(l) }))) : null;
  if (desk) { desk.value = p.desk; desk.onchange = () => set('desk', desk.value); }
  const search = h('input', { class: 'input', type: 'search', placeholder: t(type === 'apps' ? 'Reference, name, email or organisation' : 'Reference, place or Friend ID'), value: p.q }); search.onchange = () => set('q', search.value.trim());
  const over = h('label', { class: 'choice' }, h('input', { type: 'checkbox', checked: !!p.overdue, onchange: (e) => set('overdue', e.target.checked ? '1' : '') }), h('span', { text: t('Overdue or with no owner') }));
  const rows = r.rows.map((x) => type === 'apps'
    ? { id: x.id, cells: [h('b', { text: x.ref }), x.full_name + (x.org_name ? ' · ' + x.org_name : ''), t(x.kind === 'institution' ? 'Institutional' : 'Individual'), x.country, t(x.source_kind), fmtDate(x.created_at),
        tag(r.status[x.status] || x.status, x.status), x.owner_name || h('i', { class: 'muted', text: t('No owner') }), x.next_action || '', x.overdue ? tag('Overdue', 'overdue') : (x.due_on ? fmtDate(x.due_on) : ''),
        x.dup_flag ? tag('Check duplicate', 'at_risk') : ''] }
    : { id: x.id, cells: [h('b', { text: x.ref }), t(r.ways[x.opportunity] || x.opportunity), t(x.desk_name), x.network || '', x.country || '', x.friend_code, fmtDate(x.created_at),
        x.dup_of ? tag('Repeat', '') : tag(ISTAT[x.status] || x.status, ITAG[x.status]), x.owner_name || h('i', { class: 'muted', text: t('No owner') }), x.next_action || '', x.overdue ? tag('Overdue', 'overdue') : (x.due_on ? fmtDate(x.due_on) : '')] });
  box.replaceChildren(
    h('div', { class: 'row row--4' }, kpiCard('inbox', 'Open applications', C.apps_open, tf('{1} overdue or with no owner', C.apps_overdue), BASE), kpiCard('share', 'Open introductions', C.intros_open, tf('{1} overdue or with no owner', C.intros_overdue), BASE + '/intros'), kpiCard('users', 'Active Friends', C.friends, '')),
    h('div', { class: 'frfilters' }, status, owner, desk, search, over),
    rows.length ? table(type === 'apps' ? ['Reference', 'Applicant', 'Kind', 'Country', 'Source', 'Received', 'Stage', 'Owner', 'Next action', 'Due', 'Flag'] : ['Reference', 'Opportunity', 'Desk', 'Network', 'Country', 'Friend', 'Received', 'Status', 'Owner', 'Next action', 'Due'],
      rows, (row) => go(BASE + (type === 'apps' ? '/a/' : '/i/') + row.id)) : empty('inbox', t('Nothing here'), t('No case matches these filters.')));
}

function staffSel(staff, v) { const s = h('select', { class: 'input' }, h('option', { value: '0', text: t('No owner') }), staff.map((x) => h('option', { value: x.id, text: x.name + (x.designation ? ' · ' + x.designation : '') }))); s.value = String(v || 0); return s; }
const dl = (pairs) => h('dl', { class: 'frdl' }, pairs.filter((p) => p && p[1] !== null && p[1] !== undefined && p[1] !== '').flatMap(([k, v]) => [h('dt', { text: t(k) }), h('dd', {}, v instanceof Node ? v : String(v))]));

async function appCase(box, id) {
  const r = await api('/hq/friends/a/' + id); const a = r.application; const err = said(h('p', { class: 'err', role: 'alert' }));
  const run = async (action, extra = {}) => { err.textContent = ''; try { await api('/hq/friends/a/' + id, { action, ...extra }); toast(t('Saved')); go(location.hash, true); } catch (e) { err.textContent = e.message; } };
  const owner = staffSel(r.staff, a.owner_id); const next = h('input', { class: 'input', value: a.next_action || '' }); const due = h('input', { class: 'input', type: 'date', value: a.due_on || '' });
  const text = h('textarea', { class: 'input', rows: 3, placeholder: t('A note, a question for the applicant, or the reason for a decision') });
  const open = ['submitted', 'review', 'clarify'].includes(a.status);
  const btn = (label, fn, cls = 'btn btn--s btn--ghost') => h('button', { class: cls, type: 'button', text: t(label), onclick: fn });
  const del = (() => { let armed = false; const b = h('button', { class: 'btn btn--s btn--ghost', type: 'button', style: 'color:var(--bad,#c0262d)', text: t('Delete (test data only)'), onclick: async () => {
    if (!armed) { armed = true; b.textContent = t('Press again to delete for good'); setTimeout(() => { armed = false; b.textContent = t('Delete (test data only)'); }, 5000); return; }
    try { const x = await api(`/hq/friends/a/${id}/delete`, { confirm: true }); toast(t('Deleted'), x.account_removed ? t('Its Friends-only account was removed too.') : ''); go(BASE); } catch (e) { err.textContent = e.message; } } }); return b; })();
  box.replaceChildren(h('p', {}, h('a', { href: BASE, text: '← ' + t('All applications') })),
    h('div', { class: 'frcase' },
      card(a.ref + ' · ' + a.full_name, tf('{1} · {2}', t(a.kind === 'institution' ? 'Institutional Friend' : 'Individual Friend'), t(r.status[a.status] || a.status)), h('div', {},
        a.dup_flag ? h('p', { class: 'frnote', text: t('Possible duplicate. WDOS never merges records: check, then note what you found.') + ' ' + a.dup_flag }) : null,
        dl([['Country of residence', a.country], ['Language', a.lang], ['Contact method', a.contact_method], ['Email', a.email], ['Phone', a.phone], ['Contact confirmed', a.contact_verified_at ? fmtDate(a.contact_verified_at) : t('Not yet')],
          ['Ways to help', a.ways.map((w) => t(r.ways[w] || w)).join(', ')], ['Areas', a.areas], ['About', a.about], ['Source', a.source], ['Terms', tf('Version {1}, accepted {2}', a.terms_version, fmtDate(a.terms_at))],
          ['WODDI news', a.consent_updates == 1 ? t('Yes') : t('No')], ['Publicity', a.consent_publicity == 1 ? t('Yes') : t('No')], ['Receipt', a.receipt_status], ['WDOS account', a.account ? `#${a.account.id} · ${a.account.role}${a.account.network ? ' · ' + a.account.network : ''}${a.account.member_no ? ' · ' + a.account.member_no : ''}` : ''],
          ['Friend ID', a.friend ? `${a.friend.code} (${a.friend.status})` : ''], ['Evidence', r.evidence_url ? h('a', { href: r.evidence_url, target: '_blank', text: t('Open the document') }) : '']]),
        a.org ? h('div', {}, h('h3', { text: t('Organisation') }), dl([['Name', a.org.name], ['Type', r.org_types[a.org.org_type] ? t(r.org_types[a.org.org_type]) : a.org.org_type], ['Country', a.org.country], ['Purpose', a.org.purpose], ['Areas', a.org.areas],
          ['Official email', a.org.official_email], ['Official phone', a.org.official_phone], ['Website', a.org.website], ['Contact role', a.org.contact_role], ['Authority confirmed', a.authority_confirmed == 1 ? t('Yes') : t('No')], ['Status', a.org.status]])) : null,
        r.other_applications.length ? h('p', { class: 'muted', text: tf('Other applications from this account: {1}', r.other_applications.map((o) => o.ref + ' (' + o.status + ')').join(', ')) }) : null), null),
      card(t('Work on this case'), a.overdue ? t('Overdue') : '', h('div', { class: 'frform' },
        h('div', { class: 'row row--2' }, field(t('Owner'), owner), field(t('Due'), due)), field(t('Next action'), next),
        btn('Save owner and next action', () => run('assign', { owner_id: Number(owner.value), next_action: next.value, due_on: due.value }), 'btn btn--s'),
        field(t('Text'), text), h('div', { class: 'row', style: 'flex-wrap:wrap' },
          btn('Add a private note', () => run('note', { text: text.value })),
          open ? btn('Ask the applicant for more information', () => run('clarify', { text: text.value })) : null,
          a.contact_verified_at ? null : btn('Mark contact as confirmed', () => run('verify_contact', { text: text.value })),
          open || a.status === 'paused' ? btn('Approve and issue a Friend ID', () => run('approve'), 'btn btn--s') : null,
          open ? btn('Decline (reason stays private)', () => run('decline', { text: text.value })) : null,
          a.status === 'approved' ? btn('Pause', () => run('pause', { text: text.value })) : null,
          a.status === 'paused' ? btn('Resume', () => run('resume')) : null,
          ['approved', 'paused'].includes(a.status) ? btn('End participation', () => run('withdraw', { text: text.value })) : null),
        err, h('hr'), del), null)),
    card(t('History'), t('Private entries are seen only by HQ.'), h('ul', { class: 'frhist' }, r.events.map((e) => h('li', { class: e.private == 1 ? 'is-private' : '' }, h('span', { class: 'muted', text: `${fmtDate(e.created_at)} · ${e.who || 'WDOS'} · ${e.kind}${e.private == 1 ? ' · ' + t('private') : ''}` }), h('p', { text: e.body })))), null));
}

async function introCase(box, id) {
  const r = await api('/hq/friends/i/' + id); const i = r.intro; const d = i.details_obj || {}; const err = said(h('p', { class: 'err', role: 'alert' }));
  const owner = staffSel(r.staff, i.owner_id); const desk = h('select', { class: 'input' }, Object.entries(r.desks).filter(([k]) => !['applications', 'backup'].includes(k)).map(([k, l]) => h('option', { value: k, text: t(l) }))); desk.value = i.desk;
  const st = h('select', { class: 'input' }, Object.entries(ISTAT).map(([k, l]) => h('option', { value: k, text: t(l) }))); st.value = i.status;
  const out = h('select', { class: 'input' }, OUTCOMES.map(([k, l]) => h('option', { value: k, text: t(l) }))); out.value = i.outcome || '';
  const next = h('input', { class: 'input', value: i.next_action || '' }); const due = h('input', { class: 'input', type: 'date', value: i.due_on || '' });
  const upd = h('input', { class: 'input', value: i.friend_update || '', placeholder: t('For example: Thank you, we have contacted her.') }); const note = h('textarea', { class: 'input', rows: 2 });
  const save = h('button', { class: 'btn btn--s', type: 'button', text: t('Save'), onclick: async () => { err.textContent = '';
    try { await api('/hq/friends/i/' + id, { owner_id: Number(owner.value), desk: desk.value, status: st.value, outcome: out.value, next_action: next.value, due_on: due.value, friend_update: upd.value, note: note.value }); toast(t('Saved')); go(location.hash, true); } catch (e) { err.textContent = e.message; } } });
  box.replaceChildren(h('p', {}, h('a', { href: BASE + '/intros', text: '← ' + t('All introductions') })),
    h('div', { class: 'frcase' },
      card(i.ref + ' · ' + t(i.way), tf('From Friend {1} · {2}', i.friend_code, fmtDate(i.created_at)), h('div', {},
        i.dup_ref ? h('p', { class: 'frnote', text: tf('Repeat of {1}: kept in the history and counted once.', i.dup_ref) }) : null,
        dl([['Desk', t(i.desk_name)], ['Network', i.network], ['Country', i.country], ['Place', i.place], ['Position', d.position_title || d.position], ['Registered member', d.user_id ? '#' + d.user_id : ''],
          ['Institution', d.org_name], ['Connection', d.link_kind], ['Subject', d.subject], ['Type of help', d.type], ['Audience', d.audience], ['Availability', d.availability], ['Kind of need', d.need_type], ['Need', d.description], ['Note', d.note],
          ['Contact agreed', i.contact_consent == 1 ? t('Yes') : t('No')], ['Contact name', i.contact_name], ['Contact email', i.contact_email], ['Contact phone', i.contact_phone],
          ['Repeats', i.repeats.length ? i.repeats.map((x) => x.ref).join(', ') : '']])), null),
      card(t('Work on this introduction'), null, h('div', { class: 'frform' },
        h('div', { class: 'row row--2' }, field(t('Owner'), owner), field(t('Desk'), desk)), h('div', { class: 'row row--2' }, field(t('Status'), st), field(t('Outcome'), out)),
        h('div', { class: 'row row--2' }, field(t('Next action'), next), field(t('Due'), due)),
        field(t('Update the Friend sees'), upd, t('Never name the person or say what was decided about them.')), field(t('Private note (optional)'), note), err, save), null)),
    card(t('History'), null, h('ul', { class: 'frhist' }, r.events.map((e) => h('li', {}, h('span', { class: 'muted', text: `${fmtDate(e.created_at)} · ${e.who || 'WDOS'}` }), h('p', { text: e.body })))), null));
}

async function report(box) {
  const q = qs(); const per = q.get('period') || 'month'; const date = q.get('date') || new Date().toISOString().slice(0, 10);
  const r = await api('/hq/friends/report?' + new URLSearchParams({ period: per, date }));
  const ps = h('select', { class: 'input' }, [['month', 'Monthly'], ['quarter', 'Quarterly'], ['year', 'Annual']].map(([k, l]) => h('option', { value: k, text: t(l) }))); ps.value = per;
  const dt = h('input', { class: 'input', type: 'date', value: date });
  const apply = () => go(BASE + '/report?' + new URLSearchParams({ period: ps.value, date: dt.value })); ps.onchange = apply; dt.onchange = apply;
  const csv = h('a', { class: 'btn btn--s btn--ghost', href: '/api/hq/friends/report?' + new URLSearchParams({ period: per, date, format: 'csv' }), text: t('Download CSV') });
  const src = Object.entries(r.by_source).map(([k, v]) => `${t(k)}: ${v}`).join(' · ') || t('None');
  box.replaceChildren(h('div', { class: 'frfilters' }, ps, dt, csv), h('h2', { text: tf('Friends of WODDI: {1}', r.label) }),
    h('p', { class: 'muted', text: t('Each figure is counted separately: a visit is not an application, an approval is not an activation, and an introduction is not a membership or an appointment. A repeat introduction is counted once.') }),
    h('div', { class: 'row row--4' },
      kpiCard('globe', 'Visits to the public link', r.visits.public, tf('{1} from the QR code', r.visits.qr)), kpiCard('share', 'Visits to Friends\' personal links', r.visits.personal, ''),
      kpiCard('inbox', 'Applications', r.applications, tf('{1} individual · {2} institutional', r.applications_by_kind.individual, r.applications_by_kind.institution)),
      kpiCard('check', 'Approved', r.approved, tf('{1} institutions', r.approved_institutions)), kpiCard('user', 'Activated', r.activated, t('Opened their dashboard')),
      kpiCard('send', 'Introductions', r.introductions, tf('{1} repeats not counted', r.repeat_introductions)), kpiCard('users', 'Confirmed memberships', r.confirmed_members, t('Through Friends\' links')),
      kpiCard('tree', 'Leaders appointed', r.appointed_leaders, t('Through Friends\' links')), kpiCard('clock', 'Time to first staff action', r.response_hours_median === null ? null : tf('{1} h', r.response_hours_median), tf('Median of {1} applications', r.responded)),
      kpiCard('tasks', 'Unresolved at period end', r.unresolved.applications + r.unresolved.introductions, tf('{1} applications · {2} introductions', r.unresolved.applications, r.unresolved.introductions))),
    card(t('Applications by source'), null, h('p', { text: src }), null),
    card(t('By opportunity'), tf('WGMN {1} · WNNN {2}', r.by_network.WGMN, r.by_network.WNNN), table(['Opportunity', 'Introductions', 'Repeats', 'Open', 'Done'], r.by_opportunity.map((o) => ({ cells: [t(o.way), o.introductions, o.repeats, o.open, o.done] }))), null),
    card(t('By country'), null, r.by_country.length ? table(['Country', 'Applications', 'Introductions'], r.by_country.map((c) => ({ cells: [c.country, c.applications, c.introductions] }))) : empty('globe', t('Nothing in this period'), ''), null));
}

async function links(box) {
  const r = await api('/hq/friends?type=apps&status=open');
  const one = (label, url, caption, file) => {
    const img = h('img', { class: 'frqr', alt: tf('QR code for {1}', url) }); const a = h('a', { class: 'btn btn--s', text: t('Download the QR code (PNG)') });
    qr(url, caption).then((p) => { img.src = p; a.href = p; a.download = file; }).catch(() => img.remove());
    return card(t(label), null, h('div', {}, h('p', {}, h('b', { text: url })), h('div', { class: 'row' }, h('button', { class: 'btn btn--s btn--ghost', type: 'button', text: t('Copy the link'), onclick: () => navigator.clipboard.writeText(url).then(() => toast(t('Copied'))).catch(() => {}) }), a), img), null);
  };
  box.replaceChildren(h('p', { class: 'muted', text: t('The permanent public Friends of WODDI link opens the Friends form directly, with no WGMN or WNNN choice first. The QR code is the same link, marked so the report can count QR visits.') }),
    h('div', { class: 'grid2' }, one('Public Friends link', r.public_url, 'woddicrm.org/friends', 'Friends of WODDI link.png'), one('QR code for print and the welcome pack', r.qr_url, 'woddicrm.org/friends', 'Friends of WODDI QR code.png')));
}
async function qr(url, caption) {
  const { default: qrcode } = await import('/js/vendor/qrcode.js');
  const q = qrcode(0, 'M'); q.addData(url); q.make(); const n = q.getModuleCount(); const size = 1200, cell = Math.floor((size - 140) / n), off = Math.floor((size - cell * n) / 2);
  const cv = document.createElement('canvas'); cv.width = size; cv.height = size + 150; const x = cv.getContext('2d');
  x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height); x.fillStyle = '#231019';
  for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (q.isDark(r, c)) x.fillRect(off + c * cell, off + r * cell, cell, cell);
  x.fillStyle = '#D4006A'; x.font = '800 54px Inter, Arial, sans-serif'; x.textAlign = 'center'; x.fillText('Friends of WODDI', size / 2, size + 50); x.fillStyle = '#231019'; x.font = '600 40px Inter, Arial, sans-serif'; x.fillText(caption, size / 2, size + 105);
  x.fillStyle = '#7CB518'; x.fillRect(0, cv.height - 20, cv.width, 20);
  return cv.toDataURL('image/png');
}

async function settings(box) {
  const r = await api('/hq/friends/settings'); const err = said(h('p', { class: 'err', role: 'alert' }));
  const desks = Object.entries(r.desk_names).map(([k, l]) => { const s = h('select', { class: 'input' }, r.staff_roles.map((x) => h('option', { value: x.code, text: x.name + (x.filled ? '' : ' (' + t('nobody has this role yet') + ')') }))); s.value = r.desks[k]; s.dataset.k = k; return field(t(l), s); });
  const saveDesks = h('button', { class: 'btn btn--s', type: 'button', text: t('Save the desks'), onclick: async () => { const dd = {}; desks.forEach((f) => { const s = f.querySelector('select'); dd[s.dataset.k] = s.value; }); try { await api('/hq/friends/settings', { desks: dd }); toast(t('Saved')); } catch (e) { err.textContent = e.message; } } });
  const kind = h('select', { class: 'input' }, [['sample', 'Sample message'], ['guide', 'Guide'], ['link', 'Link']].map(([k, l]) => h('option', { value: k, text: t(l) })));
  const title = h('input', { class: 'input' }); const body = h('textarea', { class: 'input', rows: 4, placeholder: t('For a sample message, write {link} where the Friend\'s own link goes.') }); const url = h('input', { class: 'input', placeholder: 'https://' });
  const add = h('button', { class: 'btn btn--s', type: 'button', text: t('Add'), onclick: async () => { try { await api('/hq/friends/settings', { resource: { kind: kind.value, title: title.value, body: body.value, url: url.value } }); toast(t('Added')); go(location.hash, true); } catch (e) { err.textContent = e.message; } } });
  box.replaceChildren(
    card(t('Desks'), t('Each kind of work goes to the first active member of HQ with this staff role. With nobody, it goes to the backup desk. Ayo (Field Operations) confirms the final assignments.'), h('div', { class: 'frform' }, h('div', { class: 'grid2' }, ...desks), saveDesks), null),
    card(t('Sample messages, guides and links'), t('Prince (Communications) supplies the final sample messages from the welcome pack.'), h('div', { class: 'frform' },
      r.resources.length ? h('ul', { class: 'frlist' }, r.resources.map((x) => h('li', {}, h('div', {}, h('b', { text: x.title }), h('span', { class: 'muted', text: ' · ' + t(x.kind) + (x.active == 1 ? '' : ' · ' + t('hidden')) })),
        h('button', { class: 'btn btn--s btn--ghost', type: 'button', text: t('Delete'), onclick: async () => { try { await api('/hq/friends/settings', { delete_resource: x.id }); go(location.hash, true); } catch (e) { err.textContent = e.message; } } })))) : h('p', { class: 'muted', text: t('None yet.') }),
      h('h3', { text: t('Add one') }), h('div', { class: 'row row--2' }, field(t('Kind'), kind), field(t('Title'), title)), field(t('Text'), body), field(t('Link (optional)'), url), add), null),
    card(t('Terms and contact'), null, dl([['Terms version', r.terms_version], ['Support phone and WhatsApp', r.support.phone], ['Support email', r.support.email]]), null), err);
}
