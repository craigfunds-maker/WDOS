/* v109.71: the Task Assignment Template. HQ creates a task with its title, network, leadership level, geographic coverage, who within it,
 * instructions, deadline, priority, expected submission and supporting materials; saves it as a draft or assigns it. WDOS gives every
 * leader within the criteria her own task, reminds her before and after the deadline, and HQ monitors, extends, reassigns and exports. */
import { h, t, tf, card, api, toast, table, kpiCard, meter, tag, action, form, upload, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { go } from '../app.js';
import { peoplePicker, taskTag } from './tasks.js';

export async function render(root, params) {
  if (params.id && /^\d+$/.test(params.id)) return one(root, params.id);
  root.replaceChildren(sk.rows(6));
  let d; try { d = await api('/hq/task-campaigns'); } catch (e) { root.replaceChildren(empty('x', t('HQ tasks did not load'), e.message)); return; }
  const S = d.stats; const slot = h('div');
  const newBtn = h('button', { class: 'btn', type: 'button', onclick: () => { slot.firstChild ? slot.replaceChildren() : slot.replaceChildren(editor(d.options, null, () => render(root, {}))); } }, t('Create a task'));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' },
    card('Monitoring every HQ task', 'Across every task HQ has assigned. Overdue counts tasks past their deadline that are not yet submitted.', h('div', { style: 'display:grid;gap:12px' },
      h('div', { class: 'row row--4' }, kpiCard('tasks', 'Total tasks', S.total, ''), kpiCard('check', 'Submitted', S.submitted, tf('{1}% submitted', S.pct_submitted)), kpiCard('clock', 'In progress', S.in_progress, tf('{1} pending', S.pending)), kpiCard('x', 'Overdue', S.overdue, tf('{1} approved', S.approved))),
      h('div', { style: 'display:grid;gap:4px' }, meter(S.pct_submitted), h('small', { text: tf('{1}% of tasks submitted', S.pct_submitted) })))),
    h('div', {}, newBtn), slot,
    card(tf('HQ tasks ({1})', d.items.length), null, d.items.length ? table(['Task', 'Who', 'Deadline', 'Status', 'Submitted'], d.items.map((c) => ({ c, cells: [
      h('div', {}, h('b', { text: c.title }), h('small', { class: 'faint', style: 'display:block', text: [c.network === 'both' ? 'WGMN and WNNN' : c.network, t(c.level_label), t(c.coverage_label) + (c.coverage_place ? ': ' + c.coverage_place : '')].join(' · ') })),
      h('small', { text: t(c.assign_label) }), c.due_on ? fmtDate(c.due_on) : '—', tag(c.status === 'draft' ? 'Draft' : 'Assigned', c.status === 'draft' ? '' : 'sent'),
      c.stats ? h('div', { style: 'display:grid;gap:4px;min-width:100px' }, meter(c.stats.pct_submitted), h('small', { text: tf('{1}% of {2}', c.stats.pct_submitted, c.stats.total) })) : '—'] })), (r) => go('#/hq/task-assignments/' + r.c.id)) : empty('tasks', t('No HQ task yet'), t('Create the first one above.')))));
}

function editor(o, c, done) {
  const v = c || {};
  const f = form([{ k: 'title', label: 'Task title', value: v.title || '' },
    { type: 'row', fields: [{ k: 'network', label: 'Network', type: 'select', options: [['both', 'Both (WGMN and WNNN)'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], value: v.network || 'both' }, { k: 'level', label: 'Leadership level', type: 'select', options: Object.entries(o.levels), value: v.level || 'all' }] },
    { type: 'row', fields: [{ k: 'coverage', label: 'Geographic coverage', type: 'select', options: Object.entries(o.coverage), value: v.coverage || 'global' }, { k: 'assign_to', label: 'Assign to', type: 'select', options: Object.entries(o.assign), value: v.assign_to || 'all' }] },
    { type: 'row', fields: [{ k: 'coverage_cc', label: 'Country code (e.g. NG)', value: v.coverage_cc || '', max: 2 }, { k: 'coverage_state', label: 'State or region', value: v.coverage_state || '' }] },
    { type: 'row', fields: [{ k: 'coverage_lga', label: 'LGA or district', value: v.coverage_lga || '' }, { k: 'coverage_community', label: 'Community cluster', value: v.coverage_community || '' }] },
    { k: 'coverage_chapter', label: 'Chapter number (for one chapter)', type: 'number', value: v.coverage_chapter || '' },
    { k: 'instructions', label: 'Task description and instructions', type: 'textarea', rows: 6, max: 8000, value: v.instructions || '' },
    { type: 'row', fields: [{ k: 'due_on', label: 'Deadline', type: 'date', value: v.due_on || '' }, { k: 'priority', label: 'Priority', type: 'select', options: Object.entries(o.priorities), value: v.priority || 'normal' }] },
    { k: 'submission', label: 'Expected submission', type: 'select', options: Object.entries(o.submission), value: v.submission || 'written_files' }]);
  const pp = peoplePicker(true); const ppBox = h('div', { class: 'panel', hidden: f.els.assign_to.value !== 'selected' }, h('b', { text: t('Selected individuals') }), pp.node);
  f.els.assign_to.addEventListener('change', () => { ppBox.hidden = f.els.assign_to.value !== 'selected'; });
  const place = () => { const cv = f.els.coverage.value; const need = { global: [], country: ['coverage_cc'], region: ['coverage_cc', 'coverage_state'], district: ['coverage_cc', 'coverage_state', 'coverage_lga'], cluster: ['coverage_cc', 'coverage_state', 'coverage_lga', 'coverage_community'], chapter: ['coverage_chapter'] }[cv] || [];
    ['coverage_cc', 'coverage_state', 'coverage_lga', 'coverage_community', 'coverage_chapter'].forEach((k) => { f.els[k].closest('label').hidden = !need.includes(k); }); };
  f.els.coverage.addEventListener('change', place); place();
  const files = [...(v.files || [])]; const fileList = h('small', { class: 'faint', text: files.length ? tf('{1} file(s) attached', files.length) : '' });
  const pick = h('input', { type: 'file', multiple: true, hidden: true, onchange: async () => { for (const x of pick.files) { try { files.push(await upload(x)); fileList.textContent = tf('{1} file(s) attached', files.length); } catch (e) { toast(t('Not uploaded'), e.message, 'bad'); } } pick.value = ''; } });
  const preview = h('small', { class: 'faint', 'aria-live': 'polite' });
  const body = () => ({ ...f.values(), people: pp.ids(), files, id: v.id || 0 });
  const check = async () => { try { const r = await api('/hq/task-campaigns/preview', body()); preview.textContent = tf('This reaches {1} serving leaders', r.count) + (r.sample.length ? ': ' + r.sample.join(', ') + (r.count > r.sample.length ? '…' : '') : '.'); } catch (e) { preview.textContent = e.message; } };
  return card(c ? 'Change the draft' : 'Create a task', 'Each leader within the criteria gets her own task, with reminders before and after the deadline by notification and email.', h('div', { style: 'display:grid;gap:12px' }, f.node, ppBox,
    h('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap' }, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => pick.click() }, t('Add supporting materials')), pick, fileList),
    h('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap' }, h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: check }, t('Who does this reach?')), preview),
    h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, action('Save as draft', () => api('/hq/task-campaigns', { ...body(), action: 'draft' }), () => { toast(t('Draft saved'), '', 'ok'); done(); }, 'btn btn--quiet btn--s'),
      action('Assign task', () => api('/hq/task-campaigns', { ...body(), action: 'assign' }), (r) => { toast(t('Task assigned'), tf('{1} leaders have it now.', r.assigned), 'ok'); done(); }))));
}

async function one(root, id) {
  root.replaceChildren(sk.rows(6));
  let d; try { d = await api('/hq/task-campaigns/' + id + location.hash.replace(/^[^?]*/, '')); } catch (e) { root.replaceChildren(empty('x', t('This task did not open'), e.message)); return; }
  const c = d.campaign, S = c.stats; const slot = h('div');
  const status = h('select', { class: 'input', 'aria-label': t('Status'), style: 'width:auto' }, [['', 'Every status'], ['open', 'Pending'], ['in_progress', 'In progress'], ['submitted', 'Submitted'], ['under_review', 'Under review'], ['returned', 'Returned for correction'], ['completed', 'Approved / Completed'], ['overdue', 'Overdue']].map(([v, l]) => h('option', { value: v, text: t(l) })));
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Find a leader'), style: 'max-width:220px' }); const list = h('div');
  const draw = (items) => list.replaceChildren(items.length ? table(['Leader', 'Status', 'Deadline', 'Submitted', 'Resubmissions'], items.map((x) => ({ x, cells: [h('div', {}, h('b', { text: x.assignee.first_name + ' ' + x.assignee.last_name }), h('small', { class: 'faint', style: 'display:block', text: x.title_of })), h('div', { class: 'tagrow' }, taskTag(x.status), x.overdue ? h('span', { class: 'tag tag--bad', text: t('Overdue') }) : null), x.due_on ? fmtDate(x.due_on) : '—', x.submitted_at ? fmtDate(x.submitted_at) : '—', x.resubmissions] })), (r) => go('#/tasks/' + r.x.id)) : empty('tasks', t('No leader in this view'), ''));
  const reload = async () => { try { const r = await api(`/hq/task-campaigns/${id}?status=${status.value}&q=${encodeURIComponent(q.value)}`); draw(r.items); } catch (e) { toast(t('Did not load'), e.message, 'bad'); } };
  status.addEventListener('change', reload); let tm; q.addEventListener('input', () => { clearTimeout(tm); tm = setTimeout(reload, 300); });
  draw(d.items);
  let opts = null;
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, h('a', { href: '#/hq/task-assignments', text: t('Back to HQ tasks') }),
    card(c.title, [c.network === 'both' ? 'WGMN and WNNN' : c.network, t(c.level_label), t(c.coverage_label) + (c.coverage_place ? ': ' + c.coverage_place : ''), t(c.assign_label), c.due_on ? tf('deadline {1}', fmtDate(c.due_on)) : '', t('priority') + ' ' + c.priority].filter(Boolean).join(' · '),
      h('div', { style: 'display:grid;gap:12px' }, h('p', { style: 'margin:0;white-space:pre-wrap', text: c.instructions }), h('small', { text: tf('Expected submission: {1}', t(c.submission_label)) }),
        d.files.length ? h('div', { class: 'tagrow' }, d.files.map((f) => h('a', { class: 'tag', href: '/api/files/' + f.id, target: '_blank', text: f.name }))) : null,
        c.status === 'draft' ? h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { opts = opts || (await api('/hq/task-campaigns')).options; slot.replaceChildren(editor(opts, c, () => one(root, id))); } }, t('Change or assign')),
          action('Delete the draft', () => api(`/hq/task-campaigns/${id}/delete`, {}), () => go('#/hq/task-assignments'), 'btn btn--ghost btn--s')) : null, slot)),
    S ? card('Monitoring', null, h('div', { style: 'display:grid;gap:12px' }, h('div', { class: 'row row--4' }, kpiCard('tasks', 'Total', S.total, ''), kpiCard('check', 'Submitted', S.submitted, tf('{1}% submitted', S.pct_submitted)), kpiCard('clock', 'In progress', S.in_progress, tf('{1} pending', S.pending)), kpiCard('x', 'Overdue', S.overdue, tf('{1} approved', S.approved))),
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet btn--s', href: `/api/hq/task-campaigns/${id}/export?format=xlsx`, text: t('Export to Excel') }), h('a', { class: 'btn btn--ghost btn--s', href: `/api/hq/task-campaigns/${id}/export?format=pdf`, text: t('Export to PDF') })))) : null,
    c.status === 'assigned' ? card('Leaders', 'Open a leader to review her submission, return it for correction, approve it, extend the deadline or reassign it.', h('div', { style: 'display:grid;gap:12px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, status, q), list)) : null));
}
