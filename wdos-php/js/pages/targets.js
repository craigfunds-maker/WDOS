/* v109.68: strategic targets (area 24). WDOS calculates achievement, what is outstanding, days left and projected completion. */
import { h, t, tf, card, toast, api, meter, tag, form, formPanel, action, opsNav, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { app } from '../app.js';

const METRIC = [['seats', 'Leadership seats filled (counted from the seat tracker)'], ['chapters', 'Chapters opened (counted by WDOS)'], ['members', 'Members joined (counted by WDOS)'], ['programmes', 'HQ-approved programmes (counted by WDOS)'], ['manual', 'Reported by the responsible officer']];
const SCOPE = [['country', 'One country'], ['africa', 'All of Africa'], ['all', 'Every country']];
const STATE = { on_track: 'On track', at_risk: 'At risk', overdue: 'Past the deadline', achieved: 'Achieved', closed: 'Closed', active: 'Active' };

export async function render(root) {
  root.replaceChildren(sk.rows(5));
  let d; try { d = await api('/targets'); } catch (e) { root.replaceChildren(empty('x', t('Targets did not load'), e.message)); return; }
  const fields = (x = {}) => [{ k: 'title', label: 'Target', max: 190 },
    { type: 'row', fields: [{ k: 'metric', label: 'How it is measured', type: 'select', options: METRIC }, { k: 'scope', label: 'Where', type: 'select', options: SCOPE }] },
    { type: 'row', fields: [{ k: 'country_code', label: 'Country (when one country)', type: 'select', options: [['', '—'], ...d.countries.map((c) => [c.code, c.name])] }, { k: 'level', label: 'Leadership level (for seats)', type: 'select', options: [['', '—'], ...Object.entries(d.levels)] }] },
    { type: 'row', fields: [{ k: 'network', label: 'Network', type: 'select', options: [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']] }, { k: 'owner_id', label: 'Responsible officer', type: 'select', options: [['', '—'], ...d.staff.map((s) => [s.id, s.name])] }] },
    { type: 'row', fields: [{ k: 'target_value', label: 'Target number (empty: every seat at that level)', type: 'number', min: 0 }, { k: 'baseline', label: 'Starting figure', type: 'number', min: 0 }] },
    { type: 'row', fields: [{ k: 'start_on', label: 'Start', type: 'date' }, { k: 'due_on', label: 'Deadline', type: 'date' }] }, { k: 'notes', label: 'Notes', type: 'textarea' }];
  const list = d.items.length ? h('div', { style: 'display:grid;gap:14px' }, d.items.map(one)) : empty('award', t('No strategic targets yet'), '');
  function one(x) {
    const more = h('div');
    const body = h('div', { class: 'card', style: 'display:grid;gap:10px;padding:16px 18px' },
      h('div', { style: 'display:flex;gap:10px;justify-content:space-between;flex-wrap:wrap;align-items:center' }, h('b', { style: 'font-size:16px', text: x.title }), tag(STATE[x.state] || x.state, x.state)),
      meter(x.pct ?? 0),
      h('div', { style: 'display:flex;gap:18px;flex-wrap:wrap;font-size:14px' },
        h('span', { text: tf('Achieved: {1}', x.pct === null ? t('not measured yet') : x.pct + '%') }), h('span', { text: tf('Now: {1} of {2}', x.value ?? '—', x.goal ?? t('target not set')) }),
        x.outstanding !== null ? h('span', { text: tf('Outstanding: {1}', x.outstanding) }) : null, h('span', { text: tf('Deadline: {1}', fmtDate(x.due_on)) + (x.days_left >= 0 ? ' (' + tf('{1} days left', x.days_left) + ')' : ' (' + tf('{1} days late', -x.days_left) + ')') }),
        x.projected ? h('span', { text: tf('Projected completion: {1}', fmtDate(x.projected)) }) : null, h('span', { text: tf('Responsible: {1}', x.owner || t('not assigned')) })),
      h('small', { class: 'muted', text: t(x.how) + (x.source ? ' · ' + x.source : '') }),
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
        d.can_edit ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { if (more.firstChild) return more.replaceChildren();
          more.replaceChildren(formPanel('Change this target', fields(), (v) => api(`/hq/targets/${x.id}`, v), () => render(root), x, true),
            h('div', { style: 'display:flex;gap:8px;margin-top:8px;flex-wrap:wrap' }, ['achieved', 'closed', 'active'].filter((s) => s !== x.status).map((s) => action({ achieved: 'Mark achieved', closed: 'Close it', active: 'Reopen' }[s], () => api(`/hq/targets/${x.id}`, { status: s }), () => render(root), 'btn btn--ghost btn--s')))); } }, t('Change')) : null,
        x.metric === 'manual' && (d.can_edit || x.owner_id === app.user.id) ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { if (more.firstChild) return more.replaceChildren();
          const f = form([{ k: 'value', label: 'Figure achieved so far', type: 'number', min: 0 }, { k: 'note', label: 'Note (what changed, the evidence)', type: 'textarea' }]);
          const u = await api(`/targets/${x.id}/updates`);
          more.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:10px' }, f.node, action('Report progress', () => api(`/targets/${x.id}/update`, f.values()), () => { toast(t('Saved'), '', 'ok'); render(root); }),
            u.items.length ? h('div', { class: 'list' }, u.items.map((i) => h('div', {}, h('b', { text: String(i.value) }), h('span', { class: 'grow', text: i.note }), h('small', { class: 'faint', text: i.who + ', ' + fmtDate(i.created_at) })))) : null)); } }, t('Report progress')) : null),
      more);
    return body;
  }
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/targets'),
    d.can_edit ? formPanel('Add a strategic target', fields(), (v) => api('/hq/targets', v), () => render(root), { metric: 'seats', scope: 'country', start_on: new Date().toISOString().slice(0, 10) }) : null,
    card(t('Strategic targets'), t('Every approved objective as a measurable deliverable. WDOS updates the figures by itself.'), list)));
}
