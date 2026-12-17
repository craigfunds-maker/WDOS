/* v109.120 (Azeez, 17 Dec 2026): "now that we brought WODDI staff to the HQ dashboard, the system should have a log to know the
 * staff who carried out an activity." Every change an HQ login makes is written down by the server (who, what, when, and whether
 * WDOS accepted it), with the named actions WDOS already keeps. A super administrator sees everyone; other staff see their own. */
import { h, card, sk, empty, t, tf, fmt, fmtDate } from './ui.js';
import { api } from './api.js';

export function activityCard() {
  const body = h('div', { style: 'display:grid;gap:12px' }, sk.rows(4));
  const who = h('select', { class: 'input', style: 'max-width:240px', 'aria-label': t('Staff member') });
  const from = h('input', { class: 'input', type: 'date', style: 'max-width:170px', 'aria-label': t('From') });
  const to = h('input', { class: 'input', type: 'date', style: 'max-width:170px', 'aria-label': t('To') });
  const q = h('input', { class: 'input', type: 'search', placeholder: t('What, for example "deleted" or "Messages"'), style: 'max-width:260px' });
  const list = h('div'); const summary = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }); const csv = h('a', { class: 'btn btn--ghost btn--s', text: t('Download as a spreadsheet') });
  let first = true;
  async function load() {
    const p = new URLSearchParams(); if (who.value) p.set('actor', who.value); if (from.value) p.set('from', from.value); if (to.value) p.set('to', to.value); if (q.value.trim()) p.set('q', q.value.trim());
    csv.href = '/api/hq/staff/activity.csv?' + p.toString(); list.replaceChildren(sk.rows(4));
    let d; try { d = await api('/hq/staff/activity?' + p.toString()); } catch (e) { list.replaceChildren(empty('x', 'The log did not load', e.message)); return; }
    if (first) { first = false; from.value = d.from; to.value = d.to;
      who.replaceChildren(...(d.can_see_all ? [h('option', { value: '', text: t('Every staff member') }), ...d.staff.map((s) => h('option', { value: String(s.id), text: s.name }))] : [h('option', { value: '', text: t('My own activity') })])); who.disabled = !d.can_see_all; }
    summary.replaceChildren(...Object.entries(d.by_staff).slice(0, 8).map(([n, c]) => h('span', { class: 'tag', text: `${n}: ${fmt(c)}` })));
    list.replaceChildren(d.items.length ? h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ['When', 'Staff member', 'What', 'About', 'Result'].map((c) => h('th', { text: t(c) })))),
      h('tbody', {}, d.items.map((r) => h('tr', {}, h('td', { text: fmtDate(r.at, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) }), h('td', { text: r.who }),
        h('td', {}, h('b', { text: r.what }), r.detail ? h('small', { class: 'faint', style: 'display:block;overflow-wrap:anywhere', text: r.detail }) : null), h('td', { text: r.subject || '' }),
        h('td', {}, h('span', { class: 'tag ' + (Number(r.status) >= 400 ? 'tag--wgmn' : 'tag--wnnn'), text: Number(r.status) >= 400 ? t('Refused') : t('Done') }))))))) : empty('clock', t('Nothing in this period'), ''),
      d.total > d.items.length ? h('small', { class: 'faint', text: tf('Showing the latest {1} of {2}. Narrow the dates or download the spreadsheet.', fmt(d.items.length), fmt(d.total)) }) : null);
  }
  let timer = 0; [who, from, to].forEach((x) => x.addEventListener('change', load)); q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 350); });
  body.replaceChildren(h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;align-items:center' }, who, from, to, q, csv), summary, list);
  load();
  return card('Staff activity log', 'Who did what on the HQ dashboard, and when. Kept by the server for every HQ login; nothing anyone types in a form is stored here.', body);
}
