/* v109.68: small shared pieces for the operations pages (targets, programmes, readiness, quality, letters, impact, cohorts,
 * stakeholders, command centre, register). Plain words, icons with labels, one column on a phone. */
import { h, t, tf, icon, card, fmt, fmtDate, toast } from './ui.js';
import { api } from './api.js';

export const qs = () => new URLSearchParams(location.hash.split('?')[1] || '');
export const pctText = (v) => v === null || v === undefined ? t('Not measured') : v + '%';
export function meter(p, tone) {
  const v = Math.max(0, Math.min(100, Number(p) || 0));
  return h('div', { class: 'meter' + (tone === 'ok' || (tone === undefined && v >= 80) ? ' is-ok' : ''), role: 'img', 'aria-label': v + '%' }, h('span', { style: `width:${v}%` }));
}
export function kpiCard(ic, label, value, foot, href) {
  return h(href ? 'a' : 'div', { class: 'card kpi' + (href ? ' kpi--link' : ''), href: href || null },
    h('div', { class: 'kpi__label' }, icon(ic, 17), t(label)), h('div', { class: 'kpi__value', text: value === null || value === undefined ? '—' : String(value) }), h('div', { class: 'kpi__foot', text: foot || '' }));
}
export const TONE = { completed: 'wnnn', evaluated: 'wnnn', approved: 'wnnn', accepted: 'wnnn', operational: 'wnnn', thriving: 'wnnn', achieved: 'wnnn', on_track: 'wnnn', functional: 'wnnn', sent: '', certified: 'wnnn', graduated: 'wnnn', accounted: 'wnnn',
  submitted: 'wgmn', pending: 'wgmn', in_progress: 'wgmn', developing: '', returned: 'bad', rejected: 'bad', declined: 'bad', overdue: 'bad', at_risk: 'bad', inactive: 'bad', intervention: 'bad', cancelled: 'bad', open: 'wgmn' };
export const tag = (text, key) => h('span', { class: 'tag' + (TONE[key] ? ' tag--' + TONE[key] : ''), text: t(text) });
export function table(cols, rows, onRow) {
  return h('div', { style: 'overflow-x:auto' }, h('table', { class: 'table table--stack-s' },
    h('thead', {}, h('tr', {}, cols.map((c) => h('th', { scope: 'col', text: t(c) })))),
    h('tbody', {}, rows.map((r) => { const tr = h('tr', { tabindex: onRow ? 0 : null }, r.cells.map((c, i) => h('td', { 'data-label': t(cols[i] || '') }, c instanceof Node ? c : String(c ?? ''))));
      if (onRow) { tr.addEventListener('click', (e) => { if (!e.target.closest('button,a,input,select')) onRow(r); }); tr.addEventListener('keydown', (e) => { if (e.key === 'Enter') onRow(r); }); } else tr.style.cursor = 'default';
      return tr; }))));
}
/** A form from a list of fields. values() returns what was entered, keyed as the API expects. */
export function form(fields, data = {}) {
  const els = {};
  const node = h('div', { style: 'display:grid;gap:12px' }, fields.map((f) => {
    if (f.type === 'row') return h('div', { class: 'row row--2' }, f.fields.map((g) => one(g)));
    return one(f);
  }));
  function one(f) {
    const id = 'f-' + f.k + '-' + Math.random().toString(36).slice(2, 7); let el;
    const v = data[f.k] ?? f.value ?? '';
    if (f.type === 'textarea') el = h('textarea', { class: 'input', id, rows: f.rows || 3, maxlength: f.max || 4000 }, String(v));
    else if (f.type === 'select') { el = h('select', { class: 'input', id }, (f.options || []).map(([ov, ol]) => h('option', { value: ov, text: t(ol), selected: String(ov) === String(v) ? true : null }))); }
    else if (f.type === 'check') { el = h('input', { type: 'checkbox', id, checked: v ? true : null }); els[f.k] = el; return h('label', { class: 'check', for: id, style: 'margin:0' }, el, h('span', { text: t(f.label) })); }
    else el = h('input', { class: 'input', id, type: f.type || 'text', value: v === null ? '' : String(v), maxlength: f.max || 190, min: f.min ?? null, step: f.step ?? null, placeholder: f.placeholder ? t(f.placeholder) : null, autocomplete: 'off' });
    els[f.k] = el;
    return h('label', { class: 'field', for: id }, h('span', { text: t(f.label) }), el, f.hint ? h('small', { text: t(f.hint) }) : null);
  }
  return { node, els, values: () => Object.fromEntries(Object.entries(els).map(([k, e]) => [k, e.type === 'checkbox' ? e.checked : e.value])) };
}
/** A button that calls the API, shows the error under it, and runs then() on success. */
export function action(label, fn, then, cls = 'btn btn--s') {
  const err = h('p', { class: 'err', role: 'alert', style: 'margin:0' });
  const b = h('button', { class: cls, type: 'button', onclick: async () => { err.textContent = ''; b.disabled = true; try { const r = await fn(); if (then) await then(r); } catch (e) { err.textContent = e.message; } finally { b.disabled = false; } } }, t(label));
  return h('span', { style: 'display:inline-grid;gap:4px' }, b, err);
}
/** A form inside a collapsible panel: "Add a stakeholder", "Propose a programme". */
export function formPanel(title, fields, send, done, data, open = false) {
  const f = form(fields, data);
  return h('details', { class: 'panel', style: 'padding:10px 14px', open: open ? true : null }, h('summary', { style: 'cursor:pointer' }, h('b', { text: t(title) })),
    h('div', { style: 'display:grid;gap:12px;margin-top:12px' }, f.node, h('div', {}, action('Save', () => send(f.values()), async (r) => { toast(t('Saved'), '', 'ok'); if (done) await done(r); }))));
}
export const money = (cur, n) => (cur || '') + ' ' + Number(n || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
export const when = (s) => s ? fmtDate(s) : '';
export const nav = (items, current) => h('div', { class: 'seg rtabs', role: 'tablist', style: 'flex-wrap:wrap' }, items.map(([href, label]) => h('a', { href, role: 'tab', class: 'seg__a', 'aria-pressed': String(href === current), text: t(label) })));
export async function upload(file) {
  const { packFile } = await import('./files.js');
  if (file.size > 15 * 1048576) throw new Error(t('The limit is 15 MB.'));
  const up = await api('/files', { name: file.name, data: await packFile(file), purpose: 'room' }); return up.file.id;
}
export { h, t, tf, icon, card, fmt, fmtDate, toast, api };
/** The operations pages, one row of links at the top of each, so HQ moves between them in one tap. */
export const OPS_HQ = [['#/command', 'Command centre'], ['#/targets', 'Targets'], ['#/programmes', 'Programmes'], ['#/programmes/countries', 'Country plans'], ['#/finance', 'Resource requests'], ['#/impact', 'Impact'],
  ['#/readiness', 'Leadership readiness'], ['#/chapter-health', 'Chapter health'], ['#/quality', 'Quality'], ['#/letters', 'Letters'], ['#/stakeholders', 'Stakeholders'], ['#/cohorts', 'Institute cohorts'], ['#/adoption', 'Adoption'], ['#/register', 'Acceptance register']];
export const OPS_LEADER = [['#/my-role', 'My appointment'], ['#/targets', 'Targets'], ['#/programmes', 'Programmes'], ['#/finance', 'Resource requests'], ['#/stakeholders', 'Stakeholders'], ['#/chapter-health', 'Chapter health'], ['#/cohorts', 'Institute cohorts'], ['#/letters', 'Letters']];
export const opsNav = (hq, current) => nav(hq ? OPS_HQ : OPS_LEADER, current);
