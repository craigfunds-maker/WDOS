/* v109.68: the Founder's Global Command Centre (area 38), the assistant that answers from WDOS records (39) and the morning briefing. */
import { h, t, tf, card, toast, api, kpiCard, meter, table, tag, action, opsNav, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';

export async function render(root) {
  root.replaceChildren(sk.rows(6));
  let d; try { d = await api('/hq/command'); } catch (e) { root.replaceChildren(empty('x', t('The command centre did not load'), e.message)); return; }
  const icons = { countries: 'globe', coverage: 'tree', chapters: 'grid', members: 'users', targets: 'award', wdos: 'chart' };
  const kpis = h('div', { class: 'row row--3' }, d.kpis.map((k) => kpiCard(icons[k.key] || 'chart', k.label, k.value === null ? null : k.value + (k.unit || '') + (k.of !== undefined ? ' / ' + k.of : ''), t(k.note || ''))));
  const att = h('div', { class: 'list' }, d.attention.map((a) => h('a', { class: 'list__link', href: a.link, style: 'display:flex;gap:12px;align-items:center' }, h('span', { class: 'grow', text: t(a.label) }), h('b', { style: 'font-size:20px;' + (a.n ? 'color:var(--accent)' : ''), text: String(a.n) }))));
  const perf = h('div', { style: 'display:grid;gap:14px' }, d.performance.map((p) => h('div', { style: 'display:grid;gap:6px' }, h('div', { style: 'display:flex;justify-content:space-between' }, h('b', { text: t(p.label) }), h('span', { text: p.value + '%' })), meter(p.value), p.note ? h('small', { class: 'muted', text: p.note }) : null)));
  const tg = d.targets.length ? h('div', { style: 'display:grid;gap:12px' }, d.targets.map((x) => h('a', { href: '#/targets', style: 'display:grid;gap:6px;text-decoration:none;color:inherit' },
    h('div', { style: 'display:flex;gap:8px;justify-content:space-between;flex-wrap:wrap' }, h('b', { text: x.title }), tag(x.state.replace('_', ' '), x.state)), meter(x.pct ?? 0),
    h('small', { class: 'muted', text: (x.pct === null ? t('Set the target number to measure it') : tf('{1}% achieved, {2} outstanding', x.pct, x.outstanding)) + ' · ' + tf('due {1}', fmtDate(x.due_on)) + (x.days_left >= 0 ? ' · ' + tf('{1} days left', x.days_left) : '') + (x.projected ? ' · ' + tf('projected {1}', fmtDate(x.projected)) : '') })))) : empty('award', t('No strategic targets yet'), '');
  // Ask WDOS
  const out = h('div'); const q = h('input', { class: 'input', id: 'ask-q', maxlength: 300, placeholder: t('For example: Which chapters have been inactive for the last 30 days?') });
  const show = (r) => out.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:10px' }, r.understood ? h('small', { class: 'muted', text: tf('Answering: {1}', t(r.understood)) }) : null, h('b', { text: r.answer }),
    r.rows && r.rows.length ? table(r.cols, r.rows.slice(0, 200).map((x) => ({ cells: x }))) : null, r.link ? h('a', { class: 'btn btn--ghost btn--s', href: r.link, text: t('Open the page behind this answer') }) : null));
  const ask = async (body) => { out.replaceChildren(sk.rows(2)); try { show(await api('/hq/command/ask', body)); } catch (e) { out.replaceChildren(h('p', { class: 'err', text: e.message })); } };
  const askBox = h('div', { style: 'display:grid;gap:12px' }, h('form', { style: 'display:flex;gap:8px;flex-wrap:wrap', onsubmit: (e) => { e.preventDefault(); if (q.value.trim()) ask({ q: q.value }); } }, h('div', { class: 'grow', style: 'min-width:240px' }, q), h('button', { class: 'btn', type: 'submit' }, t('Ask'))),
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, d.questions.map((x) => h('button', { type: 'button', class: 'btn btn--quiet btn--s', onclick: () => { q.value = t(x.q); ask({ key: x.key }); } }, t(x.q)))), out,
    h('small', { class: 'muted', text: t('Every answer is read from WDOS records at this moment. A question WDOS cannot answer from its records is refused, never guessed.') }));
  // briefing
  const b = d.briefing; const bBox = h('div', { style: 'display:grid;gap:12px' });
  const drawBrief = (br, day) => bBox.replaceChildren(...(br ? [h('small', { class: 'muted', text: tf('Briefing of {1}', fmtDate(day)) }),
    ...[['achievements', 'Since yesterday'], ['outstanding', 'Outstanding matters'], ['risks', 'Emerging risks'], ['decisions', 'Decisions waiting']].map(([k, l]) => h('div', {}, h('b', { text: t(l) }), (br[k] || []).length ? h('ul', { style: 'margin:6px 0 0' }, br[k].map((x) => h('li', { text: x }))) : h('p', { class: 'muted', style: 'margin:4px 0 0', text: t('Nothing.') })))] : [h('p', { class: 'muted', text: t('The first briefing is made at 07:00 Lagos time.') })]),
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, action('Make and send today\'s briefing now', () => api('/hq/briefing/now', {}), (r) => { toast(t('Briefing sent'), tf('{1} recipients', r.sent), 'ok'); drawBrief(r.briefing, new Date().toISOString()); }), recipients()));
  function recipients() {
    const slot = h('div', { style: 'flex-basis:100%' });
    return h('span', {}, h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => { if (slot.firstChild) { slot.replaceChildren(); return; } const s = await api('/hq/briefing/settings');
      const boxes = s.staff.map((p) => { const c = h('input', { type: 'checkbox', value: p.id, checked: s.to.includes(p.id) ? true : null }); return h('label', { class: 'check', style: 'margin:0' }, c, h('span', { text: p.name + (p.designation ? ' · ' + p.designation : '') })); });
      slot.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:8px;margin-top:10px' }, h('b', { text: t('Who receives the morning briefing by email') }), ...boxes,
        action('Save', () => api('/hq/briefing/settings', { to: boxes.map((x) => x.querySelector('input')).filter((c) => c.checked).map((c) => Number(c.value)) }), () => { toast(t('Saved'), '', 'ok'); slot.replaceChildren(); }))); } }, t('Who receives it')), slot);
  }
  drawBrief(b, b && b.made_on);
  root.replaceChildren(h('div', { style: 'display:grid;gap:20px' }, opsNav(true, '#/command'),
    h('p', { class: 'muted', style: 'margin:0', text: tf('As of {1}. Every figure opens the records behind it.', new Date(d.as_of.replace(' ', 'T') + 'Z').toLocaleString()) }),
    kpis, h('div', { class: 'row row--2' }, card(t('Matters requiring management attention'), '', att), card(t('Network performance'), '', perf)),
    card(t('Strategic targets'), t('Achievement, outstanding, days remaining and projected completion, calculated by WDOS.'), tg, h('a', { class: 'btn btn--ghost btn--s', href: '#/targets', text: t('All targets') })),
    card(t('Ask WDOS'), t('Management questions answered from verified WDOS records.'), askBox), card(t('Morning executive briefing'), t('Made every morning at 07:00 Lagos time and emailed to the people you choose.'), bBox)));
}
