/* Tasks: what I must do, what I assigned, and what is open in my area. Wording follows the current WDOS. */
import { h, icon, avatar, card, sk, empty, ago, fmt, fmtDate, toast, input, field, tabs, editForm, delButton } from '../ui.js';
import { checkCard } from '../workcheck.js';
import { api } from '../api.js';
import { app, go } from '../app.js';
import { kpi } from './hq.js';
import { uploadButton, docList } from '../files.js';

const SCOPES = [['', 'My tasks'], ['assigned', 'Assigned by me'], ['area', 'My area']];
export const TASK_ST = { open: ['Pending', ''], in_progress: ['In progress', 'wgmn'], submitted: ['Submitted', 'wgmn'], under_review: ['Under review', 'wgmn'], returned: ['Returned for correction', 'bad'], completed: ['Approved / Completed', 'wnnn'], cancelled: ['Cancelled', ''] };
const PRI = { low: 'Low', normal: 'Normal', high: 'High', urgent: 'Urgent' };
export const taskTag = (s) => h('span', { class: 'tag' + (TASK_ST[s]?.[1] ? ' tag--' + TASK_ST[s][1] : ''), text: TASK_ST[s]?.[0] || s });

export function taskRow(t, showWho = 'assignee') {
  return h('a', { class: 'list__link', href: '#/tasks/' + t.id }, avatar(t.assignee, 38),
    h('div', { class: 'grow' }, h('b', { text: t.title }), h('small', {}, `${t.ref} · ${t.scope} · `, showWho === 'by' ? tf('assigned by {1}', t.by.name) : tf('owner {1} {2}', t.assignee.first_name, t.assignee.last_name), t.due_on ? ` · ${t.overdue ? 'overdue since' : 'due'} ${fmtDate(t.due_on)}` : '', t.items ? ` · ${t.items_done}/${t.items} checked` : '')),
    h('div', { class: 'tagrow' }, t.priority === 'high' || t.priority === 'urgent' ? h('span', { class: 'tag tag--bad', text: PRI[t.priority] }) : null, t.overdue ? h('span', { class: 'tag tag--bad', text: 'Overdue' }) : null, t.requires_approval && t.status !== 'completed' ? h('span', { class: 'tag', text: 'Approval required' }) : null, t.evidence ? h('span', { class: 'tag tag--wnnn', text: 'Evidence' }) : null, taskTag(t.status)));
}

const tr = (x) => (globalThis.tr ? globalThis.tr(x) : x);
export async function render(root, params) {
  if (params.tab && /^\d+$/.test(params.tab)) return detail(root, params.tab);
  if (params.tab === 'history') return historyView(root, new URLSearchParams(location.hash.split('?')[1] || '').get('user'));
  const scope = SCOPES.some(([k]) => k === params.tab) ? params.tab || '' : '';
  const leader = app.user.is_hq || app.user.is_leader;
  const envoy = !!app.user.is_envoy && !leader;                  // an envoy sees only the tasks HQ gives her: no assigning, no review counts
  const kpis = h('div', { class: 'row row--4' }, sk.kpi(), sk.kpi(), sk.kpi(), sk.kpi());
  const status = h('select', { class: 'input', 'aria-label': 'Status', style: 'width:auto' }, [['active', 'Open tasks'], ['new', 'New'], ['ongoing', 'Pending / ongoing'], ['done', 'Submitted / completed'], ['returned', 'Returned for correction'], ['overdue', 'Overdue only'], ['', 'All statuses'], ['cancelled', 'Cancelled']].map(([v, l]) => h('option', { value: v, text: l })));
  const search = input({ type: 'search', placeholder: 'Search tasks…', 'aria-label': 'Search tasks', style: 'max-width:260px' });
  const list = h('div', {}, sk.rows(5)); const formSlot = h('div'); const extra = h('div', { class: 'tagrow', style: 'max-width:none;justify-content:flex-start' }); const chapFilter = h('select', { class: 'input', 'aria-label': 'Chapter', hidden: true }, h('option', { value: '', text: 'Every chapter' }));
  const newBtn = h('button', { class: 'btn', type: 'button', onclick: () => { if (formSlot.firstChild) formSlot.replaceChildren(); else formSlot.replaceChildren(newForm(leader, () => { formSlot.replaceChildren(); load(); })); } }, icon('plus', 18), 'New task');
  if (leader) root.append(tabs(SCOPES, scope, '#/tasks'));
  if (app.user.is_hq) root.append(h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet btn--s', href: '#/hq/task-assignments', text: tr('HQ task assignments and monitoring') }), h('a', { class: 'btn btn--ghost btn--s', href: '#/tasks/history', text: tr('My task history') })));
  else root.append(h('div', {}, h('a', { class: 'btn btn--ghost btn--s', href: '#/tasks/history', text: tr('My task history') })));
  if (envoy) kpis.className = 'row row--2';
  root.append(kpis, envoy ? '' : extra, formSlot, card(SCOPES.find(([k]) => k === scope)[1], null, list, h('div', { class: 'toolbar' }, search, status, chapFilter, envoy ? '' : newBtn)));
  if (leader) { api('/chapters').then((r) => { if (r.items.length) { chapFilter.append(...r.items.map((c) => h('option', { value: c.id, text: c.name }))); chapFilter.hidden = false; } }).catch(() => {}); chapFilter.addEventListener('change', load); }
  let timer;
  search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 300); }); status.addEventListener('change', load);
  async function load() {
    let r;
    try { r = await api(`/tasks?scope=${scope || 'mine'}&status=${status.value}&q=${encodeURIComponent(search.value)}` + (chapFilter.value ? '&chapter=' + chapFilter.value : '')); }
    catch (e) { kpis.replaceChildren(); list.replaceChildren(empty('x', 'Tasks did not load', e.message, h('button', { class: 'btn btn--quiet btn--s', onclick: load }, 'Try again'))); return; }
    const c = r.counts;
    kpis.replaceChildren(kpi('tasks', 'My open tasks', c.mine, [h('span', { text: 'Assigned to you' })]), kpi('clock', 'My overdue tasks', c.overdue, [h('span', { text: 'Past the due date' })]),
      ...(envoy ? [] : [kpi('inbox', 'Tasks awaiting your review', c.to_approve, [h('span', { text: 'Submitted by the people you assigned' })]), kpi('send', 'Open tasks I assigned', c.sent, [h('span', { text: 'Still with the assignee' })])]));
    extra.replaceChildren(h('span', { class: 'tag', text: tf('{1} in this view', fmt(r.total)) }), h('span', { class: 'tag', text: tf('{1} chapter-scoped', fmt(r.chapter_scoped)) }), h('span', { class: 'tag' + (r.escalations ? ' tag--bad' : ''), text: tf('{1} past due (escalations)', fmt(r.escalations)) }));
    list.replaceChildren(r.items.length ? h('div', { class: 'list reveal' }, r.items.map((t) => taskRow(t, scope === '' ? 'by' : 'assignee')), r.total > r.items.length ? h('p', { class: 'faint', style: 'padding:12px 4px', text: tf('Showing the first {1} of {2} tasks. Use the filters to narrow.', r.items.length, fmt(r.total)) }) : null)
      : empty('tasks', 'No tasks here', scope === 'assigned' ? 'Tasks you assign to other leaders are tracked here.' : 'Tasks in this view will appear as they are created.'));
  }
  load();
}

/* ---------------------------------------------------------------- new task -- */
export function peoplePicker(multi = true) {
  const picked = new Map(); const chips = h('div', { class: 'tagrow' }); const results = h('div', { class: 'picklist' });
  const q = input({ type: 'search', placeholder: 'Search by name', 'aria-label': 'Search people by name' });
  const paint = () => chips.replaceChildren(...[...picked.values()].map((p) => h('span', { class: 'tag' }, `${p.first_name} ${p.last_name}`, h('button', { class: 'tag__x', type: 'button', 'aria-label': 'Remove', onclick: () => { picked.delete(p.id); paint(); } }, icon('x', 12)))));
  let timer; const find = async () => {
    try { const r = await api('/tasks/people?q=' + encodeURIComponent(q.value));
      results.replaceChildren(...(r.people.length ? r.people.map((p) => h('button', { type: 'button', class: 'pick', onclick: () => { if (!multi) picked.clear(); picked.set(p.id, p); paint(); } }, avatar(p, 30), h('span', {}, h('b', { text: `${p.first_name} ${p.last_name}` }), h('small', { text: p.title || '' })))) : [h('p', { class: 'faint', text: 'No one found.' })]));
    } catch (e) { results.replaceChildren(h('p', { class: 'faint', text: e.message })); } };
  q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(find, 250); }); q.addEventListener('focus', () => { if (!results.firstChild) find(); });
  return { node: h('div', { style: 'display:grid;gap:8px' }, chips, q, results), ids: () => [...picked.keys()] };
}
function newForm(leader, done, opts = {}) {
  const title = input({ maxlength: 190, placeholder: 'Task title' }); const details = h('textarea', { class: 'input', rows: 3, placeholder: 'Start typing the details…' });
  const pri = h('select', { class: 'input' }, Object.entries(PRI).map(([v, l]) => h('option', { value: v, text: l }))); pri.value = 'normal';
  const due = input({ type: 'date' }); const approval = h('input', { type: 'checkbox' }); const checklist = h('textarea', { class: 'input', rows: 3, placeholder: 'One checklist item per line' });
  const who = h('select', { class: 'input' }, h('option', { value: 'me', text: 'Myself' }), leader ? h('option', { value: 'others', text: 'People in my area' }) : null, leader && !opts.parent ? h('option', { value: 'group', text: 'A group of leaders' }) : null);
  /* a group: every leader matching network, leadership level, position and country; each gets her own task */
  const gNet = h('select', { class: 'input' }, [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']].map(([v, l]) => h('option', { value: v, text: l })));
  const gLvl = h('select', { class: 'input' }, [['', 'Every level'], ['country', 'Country'], ['state', 'State or region'], ['lga', 'LGA, district or city'], ['community_cluster', 'Community cluster'], ['chapter', 'Chapter']].map(([v, l]) => h('option', { value: v, text: l })));
  const gPos = h('select', { class: 'input' }, h('option', { value: '', text: 'Every position' })); const gCty = h('select', { class: 'input', hidden: true }, h('option', { value: '', text: 'Every country' })); const gCount = h('p', { class: 'muted', style: 'margin:0', 'aria-live': 'polite' });
  if (leader) api('/dm/options').then((o) => { if (o.network) { gNet.replaceChildren(h('option', { value: o.network, text: o.network })); } gPos.append(...o.positions.map((p) => h('option', { value: p.code, text: p.title_wgmn === p.title_wnnn ? p.title_wgmn : `${p.title_wgmn} / ${p.title_wnnn}` }))); if (o.countries.length) { gCty.append(...o.countries.map((c) => h('option', { value: c.code, text: c.name }))); gCty.hidden = false; } }).catch(() => {});
  const gAud = () => ({ who: 'leaders', network: gNet.value, level: gLvl.value, position: gPos.value, country: gCty.value });
  let gt; const gCountNow = () => { clearTimeout(gt); gt = setTimeout(async () => { try { const r = await api('/dm/audience', gAud()); gCount.textContent = tf('{1} leaders will each get this task.', fmt(r.count)); } catch (e) { gCount.textContent = e.message; } }, 300); };
  [gNet, gLvl, gPos, gCty].forEach((x) => x.addEventListener('change', gCountNow));
  const groupWrap = h('div', { hidden: true, style: 'display:grid;gap:10px' }, h('div', { class: 'grid2' }, field('Network', gNet), field('Leadership level', gLvl), field('Position', gPos), field('Country', gCty)), gCount);
  const briefIds = []; const briefList = h('div');
  const briefUp = uploadButton('Attach a brief or template', 'task', async (f) => { briefIds.push(f.id); briefList.append(h('span', { class: 'tag', text: f.name })); });
  /* scope: one chapter, or every chapter (the wider area) */
  const chap = h('select', { class: 'input' }, h('option', { value: '', text: 'Not tied to one chapter' })); if (opts.chapter) chap.append(h('option', { value: opts.chapter, text: 'The chapter of the first task' })), (chap.value = String(opts.chapter));
  if (leader) api('/chapters').then((r) => chap.append(...r.items.filter((c) => c.id !== opts.chapter).map((c) => h('option', { value: c.id, text: c.name })))).catch(() => {});
  const picker = peoplePicker(true); const pickWrap = h('div', { hidden: true }, field('Who should receive this task', picker.node, 'Each person gets a separate task with its own tracked status. You can only reach people within your authority.'));
  const apprWrap = h('label', { class: 'check', hidden: true }, approval, h('span', {}, h('b', { text: 'Requires approval' }), h('br'), h('small', { class: 'faint', text: 'Only you or a leader over the unit can mark it completed.' })));
  who.addEventListener('change', () => { pickWrap.hidden = who.value !== 'others'; apprWrap.hidden = who.value === 'me'; groupWrap.hidden = who.value !== 'group'; if (who.value === 'group') gCountNow(); });
  const err = h('p', { class: 'err', role: 'alert' });
  const save = h('button', { class: 'btn', type: 'button', onclick: async () => {
    err.textContent = ''; let ids = who.value === 'others' ? picker.ids() : [app.user.id];
    if (who.value === 'others' && !ids.length) { err.textContent = 'Find recipients first.'; return; }
    save.disabled = true;
    try { if (who.value === 'group') { const g = await api('/dm/audience', { ...gAud(), with_ids: true }); ids = g.ids || []; if (!ids.length) { err.textContent = 'Nobody matches this group.'; save.disabled = false; return; } }
      const r = await api('/tasks', { title: title.value, details: details.value, priority: pri.value, due_on: due.value, requires_approval: approval.checked, assignees: ids, checklist: checklist.value.split('\n'), chapter_id: Number(chap.value) || 0, parent_id: opts.parent || 0, files: briefIds });
      toast(r.created > 1 ? tf('Task assigned to {1} leaders', r.created) : 'Task created', '', 'ok'); done(); }
    catch (e) { err.textContent = e.message; save.disabled = false; } } }, 'Create task');
  if (opts.parent && leader) { who.value = 'others'; who.dispatchEvent(new Event('change')); }
  return card(opts.parent ? 'Delegate part of this task' : 'New task', opts.parent ? 'The new task stays linked to this one. Each task has one person accountable for it.' : null, h('div', { style: 'display:grid;gap:14px' }, field('Task title', title), field('Details', details), h('div', { class: 'grid2' }, field('Priority', pri), field('Due date (optional)', due), field('Assign to', who), leader ? field('Chapter', chap) : null), pickWrap, groupWrap, apprWrap, field('Checklist (optional)', checklist), field('Documents (optional)', h('div', { style: 'display:grid;gap:8px' }, briefList, briefUp), 'A brief, a template or a form the person needs. Each person can open it from the task.'), err, h('div', {}, save)));
}

/* ------------------------------------------------------------------ detail -- */
async function detail(root, id) {
  const box = h('div', { style: 'display:grid;gap:20px' }, h('div', { class: 'card' }, sk.rows(4))); root.append(h('a', { class: 'btn btn--ghost btn--s', href: '#/tasks', style: 'justify-self:start;margin-bottom:12px' }, 'Back to tasks'), box);
  async function load() {
    let d; try { d = await api('/tasks/' + id); } catch (e) { box.replaceChildren(h('div', { class: 'card' }, empty('x', 'This task did not open', e.message))); return; }
    const t = d.task, r = d.rights; const act = h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' });
    const move = async (to, note) => { try { await api(`/tasks/${id}/status`, { to, note: note || '' }); toast('Task updated', '', 'ok'); load(); } catch (e) { toast('Not updated', e.message, 'bad'); } };
    const btn = (label, to, cls = 'btn', ask) => h('button', { class: cls, type: 'button', onclick: () => { if (ask) { const n = prompt(ask); if (n === null) return; move(to, n); } else move(to); } }, label);
    const active = ['open', 'in_progress', 'returned'].includes(t.status);
    const dSlot = h('div'); const canLead = app.user.is_hq || app.user.is_leader;
    if ((r.mine || r.manage) && active && canLead) act.append(h('button', { class: 'btn btn--ghost', type: 'button', onclick: () => { if (dSlot.firstChild) dSlot.replaceChildren(); else dSlot.replaceChildren(newForm(true, () => { dSlot.replaceChildren(); toast('Delegated', 'The new task is linked to this one.', 'ok'); }, { parent: t.id, chapter: t.chapter_id })); } }, 'Delegate part of this'));
    if (r.mine && ['open', 'returned'].includes(t.status)) act.append(btn(t.status === 'returned' ? 'Start correcting' : 'Start', 'in_progress', 'btn btn--quiet'));
    if (r.mine && active && t.requires_approval && !r.manage) { const sb = btn('Submit for review', 'submitted'); sb.dataset.tour = 'task-submit'; act.append(sb); }
    if (r.mine && active && (!t.requires_approval || r.manage)) act.append(btn('Mark completed', 'completed'));
    if (r.manage && !r.mine && t.status === 'submitted') act.append(btn('Start review', 'under_review', 'btn btn--quiet'));
    if (r.manage && ['submitted', 'under_review'].includes(t.status)) act.append(btn('Approve', 'completed'), btn('Return for correction', 'returned', 'btn btn--quiet', 'What needs to be corrected?'));
    if (r.manage && ['open', 'in_progress', 'submitted', 'under_review', 'returned'].includes(t.status)) act.append(btn('Cancel task', 'cancelled', 'btn btn--ghost'));
    /* v109.71: HQ extends a deadline or passes the task to another leader; both are kept in the task's history */
    if (app.user.is_hq && !['completed', 'cancelled'].includes(t.status)) {
      act.append(h('button', { class: 'btn btn--quiet', type: 'button', onclick: async () => { const v = prompt(tr('New deadline (YYYY-MM-DD)'), t.due_on || ''); if (!v) return; try { await api(`/hq/tasks/${id}/extend`, { due_on: v }); toast(tr('Deadline extended'), '', 'ok'); load(); } catch (e) { toast(tr('Not extended'), e.message, 'bad'); } } }, tr('Extend deadline')));
      act.append(h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => { if (dSlot.firstChild) { dSlot.replaceChildren(); return; } const pp = peoplePicker(false);
        dSlot.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('b', { text: tr('Reassign to') }), pp.node, h('div', {}, h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { const to = pp.ids()[0]; if (!to) { toast(tr('Choose a leader'), '', 'bad'); return; } try { await api(`/hq/tasks/${id}/reassign`, { user_id: to }); toast(tr('Task reassigned'), '', 'ok'); load(); } catch (e) { toast(tr('Not reassigned'), e.message, 'bad'); } } }, tr('Reassign'))))); } }, tr('Reassign')));
    }
    if (r.manage && ['completed', 'cancelled'].includes(t.status)) act.append(btn('Reopen', 'open', 'btn btn--quiet'));
    /* v109.54: whoever gave the task, a leader over that unit, or HQ changes it or deletes it */
    if (r.manage && active) act.append(h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => { if (dSlot.firstChild) { dSlot.replaceChildren(); return; }
      dSlot.replaceChildren(editForm('Change this task', [{ k: 'title', label: 'Task title', value: t.title }, { k: 'details', label: 'Details', type: 'textarea', value: t.details || '' },
        { k: 'priority', label: 'Priority', type: 'select', options: Object.entries(PRI), value: t.priority }, { k: 'due_on', label: 'Due date (optional)', type: 'date', value: t.due_on || '' }],
        async (v) => { await api(`/tasks/${id}/edit`, v); toast('Task changed', t.assignee && t.assignee.id !== app.user.id ? 'The person doing it has been told.' : '', 'ok'); load(); }, () => dSlot.replaceChildren())); } }, icon('edit', 16), ' Edit'));
    if (r.manage) act.append(delButton('Delete task', async () => { await api(`/tasks/${id}/delete`, { confirm: true }); toast('Task deleted', '', 'ok'); location.hash = '#/tasks'; }, 'btn btn--ghost'));
    const canEditItems = r.manage || t.by.id === t.assignee.id; const itemIn = input({ placeholder: 'Add a checklist item…', maxlength: 190 });
    const items = h('div', { style: 'display:grid;gap:8px' }, d.items.map((i) => { const cb = h('input', { type: 'checkbox', disabled: !active }); cb.checked = Number(i.done) === 1;
      cb.addEventListener('change', async () => { try { await api(`/tasks/${id}/item/${i.id}`, { done: cb.checked }); load(); } catch (e) { toast('Not saved', e.message, 'bad'); cb.checked = !cb.checked; } }); return h('label', { class: 'check' }, cb, h('span', { text: i.label })); }),
      canEditItems && active ? h('div', { style: 'display:flex;gap:8px' }, itemIn, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { try { await api(`/tasks/${id}/item`, { label: itemIn.value }); load(); } catch (e) { toast('Not added', e.message, 'bad'); } } }, 'Add')) : null,
      !d.items.length && !(canEditItems && active) ? h('p', { class: 'faint', text: 'No checklist on this task.' }) : null);
    const histBody = h('div', {}, sk.rows(1)); const histCard = card('Task history', 'Every change: assigned, started, submitted, reviewed, returned, approved, extended and reassigned.', histBody);
    const docsBody = h('div', { style: 'display:grid;gap:12px' }, sk.rows(1)); const docs = card('Documents', 'The brief from the person who gave the task, and the finished work. When the work is submitted, the person who gave the task and WODDI HQ are told by email.', docsBody); docs.id = 'task-docs';
    const cIn = h('textarea', { class: 'input', rows: 2, placeholder: 'Write a comment…' });
    const evNote = h('textarea', { class: 'input', rows: 2, placeholder: 'What was done' }), evUrl = input({ type: 'url', placeholder: 'Link to a document or photograph (optional), https://' });
    const evs = d.comments.filter((c) => c.kind === 'evidence'); d.comments = d.comments.filter((c) => c.kind !== 'evidence');
    const evidence = h('div', { style: 'display:grid;gap:12px' }, evs.length ? h('div', { class: 'list' }, evs.map((c) => h('div', {}, h('div', { class: 'nrow__ico' }, icon('check', 18)), h('div', { class: 'grow' }, h('b', { text: `${c.first_name} ${c.last_name}` }), h('p', { style: 'margin:2px 0;white-space:pre-wrap', text: c.body }), c.url ? h('a', { class: 'tlink', href: c.url, target: '_blank', rel: 'noopener', text: c.url }) : null, h('small', { style: 'display:block', text: ago(c.created_at) }))))) : h('p', { class: 'faint', style: 'margin:0', text: 'No evidence has been added yet.' }),
      (r.mine || r.manage) ? h('div', { style: 'display:grid;gap:8px' }, evNote, evUrl, h('div', {}, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { try { await api(`/tasks/${id}/evidence`, { note: evNote.value, url: evUrl.value }); toast('Evidence added', '', 'ok'); load(); } catch (e) { toast('Not added', e.message, 'bad'); } } }, 'Add evidence'))) : null);
    const comments = h('div', { style: 'display:grid;gap:12px' }, d.comments.length ? h('div', { class: 'list' }, d.comments.map((c) => h('div', {}, avatar({ id: c.user_id, first_name: c.first_name, last_name: c.last_name, has_photo: c.has_photo }, 34), h('div', { class: 'grow' }, h('b', { text: `${c.first_name} ${c.last_name}` }), h('p', { style: 'margin:2px 0;white-space:pre-wrap', text: c.body }), h('small', { text: ago(c.created_at) }))))) : h('p', { class: 'faint', text: 'No comments yet.' }),
      cIn, h('div', {}, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { try { await api(`/tasks/${id}/comment`, { body: cIn.value }); load(); } catch (e) { toast('Not sent', e.message, 'bad'); } } }, 'Comment')));
    box.replaceChildren(
      ...[checkCard(d.check, load)].filter(Boolean),
      h('section', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:14px' }, h('div', { class: 'tagrow' }, taskTag(t.status), t.overdue ? h('span', { class: 'tag tag--bad', text: 'Overdue' }) : null, h('span', { class: 'tag', text: 'Priority: ' + PRI[t.priority] }), t.requires_approval ? h('span', { class: 'tag', text: 'Approval required' }) : null, t.network ? h('span', { class: 'tag', text: t.network }) : null, t.chapter_id ? h('a', { class: 'tag', href: '#/chapter/' + t.chapter_id, text: 'Chapter task' }) : h('span', { class: 'tag', text: 'Area task' }), t.parent_id ? h('a', { class: 'tag', href: '#/tasks/' + t.parent_id, text: 'Delegated from another task' }) : null),
        h('small', { class: 'faint num', text: `${t.ref} · ${t.scope}` }), h('h2', { class: 'display', style: 'font-size:26px;margin:0', text: t.title }), dSlot, t.details ? h('p', { style: 'white-space:pre-wrap;margin:0', text: t.details }) : null,
        h('dl', { class: 'dl' }, [['Accountable owner', `${t.assignee.first_name} ${t.assignee.last_name}`], ['Assigned by', t.by.name], ['Due', t.due_on ? fmtDate(t.due_on) : 'No due date'], ['Created', fmtDate(t.created_at)], t.completed_at ? ['Completed', fmtDate(t.completed_at)] : null].filter(Boolean).flatMap(([k, v]) => [h('dt', { text: k }), h('dd', { text: v })])),
        t.from_report ? h('a', { href: '#/reporting/r/' + t.from_report, text: 'Open the report this task came from' }) : null, t.from_meeting ? h('a', { href: '#/meetings/' + t.from_meeting, text: 'Open the meeting this task came from' }) : null, act)),
      h('div', { class: 'row row--2' }, card(`Checklist (${t.items_done}/${t.items})`, null, items), card('Comments', null, comments)),
      card('Evidence', 'What shows the work was done. The person who assigned the task is told when evidence is added.', evidence), docs, histCard);
    api(`/tasks/${id}/history`).then((x) => { if (x.submission_label) histCard.prepend(h('p', { class: 'notice', style: 'margin:0 0 10px', text: tr('Expected submission') + ': ' + tr(x.submission_label) }));
      histBody.replaceChildren(x.items.length ? h('div', { class: 'list' }, x.items.map((i) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: tr(i.action.replace(/_/g, ' ')) }), h('small', { text: [i.detail, i.by_name].filter(Boolean).join(' · ') })), h('small', { style: 'flex:none', text: fmtDate(i.created_at) })))) : h('p', { class: 'faint', text: tr('No changes recorded yet.') })); }).catch(() => {});
    api(`/tasks/${id}/files`).then((f) => { const draw = (list) => docsBody.replaceChildren(docList(list, { canRemove: (x) => x.added_by_id === app.user.id || r.manage, onRemove: async (x) => { try { const n = await api(`/tasks/${id}/files/${x.id}/delete`, {}); draw(n.files); } catch (e) { toast('Not removed', e.message, 'bad'); } } }),
        f.can_add_work ? uploadButton('Upload the finished work', 'task', async (x) => { const n = await api(`/tasks/${id}/files`, { file_id: x.id, role: 'work' }); draw(n.files); toast('Document attached', x.name, 'ok'); }) : null, f.can_add_brief ? uploadButton('Add a brief or template', 'task', async (x) => { const n = await api(`/tasks/${id}/files`, { file_id: x.id, role: 'brief' }); draw(n.files); }, { cls: 'btn btn--ghost' }) : null);
      draw(f.files); }).catch((e) => docsBody.replaceChildren(h('p', { class: 'faint', text: e.message })));
  }
  load(); void go;
}

/* v109.71: a leader's task history: every task, its status and dates, and her completion rate (shown on performance dashboards) */
async function historyView(root, user) {
  root.append(h('a', { class: 'btn btn--ghost btn--s', href: '#/tasks', style: 'justify-self:start;margin-bottom:12px' }, tr('Back to tasks')));
  const box = h('div', {}, sk.rows(5)); root.append(box);
  let d; try { d = await api('/tasks/history' + (user ? '?user=' + encodeURIComponent(user) : '')); } catch (e) { box.replaceChildren(empty('x', 'Task history did not load', e.message)); return; }
  box.replaceChildren(card(tr('Task history') + ': ' + d.name, d.completion_rate === null ? tr('No tasks yet.') : tr('Completion rate') + ': ' + d.completion_rate + '%',
    d.items.length ? h('div', { class: 'list' }, d.items.map((t) => h('a', { class: 'list__link', href: '#/tasks/' + t.id }, h('div', { class: 'grow' }, h('b', { text: t.title }), h('small', { text: [t.ref, t.by.name, t.due_on ? tr('due') + ' ' + fmtDate(t.due_on) : '', t.submitted_at ? tr('submitted') + ' ' + fmtDate(t.submitted_at) : ''].filter(Boolean).join(' · ') })), taskTag(t.status), t.overdue ? h('span', { class: 'tag tag--bad', text: tr('Overdue') }) : null))) : empty('tasks', 'No tasks yet', '')));
}
