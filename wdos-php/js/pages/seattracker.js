/* v109.63: the seat tracker (HQ). Every country, state or region, LGA or district and ward or community, with its two seats per
 * network: filled as leaders are appointed, vacant until then. Nothing here is typed in: the server works it out from the seats each time. */
import { h, t, tf, card, sk, empty, fmt, flag, netTag, icon, ago } from '../ui.js';
import { api } from '../api.js';

const LV = [['country', 'Country'], ['state_region', 'State / Region'], ['lga', 'LGA / District'], ['community_cluster', 'Ward / Community']];
const pct = (f, s) => (s ? Math.round((100 * f) / s) : 0);
const qs = () => new URLSearchParams(location.hash.split('?')[1] || '');
const go = (p) => { const q = new URLSearchParams(Object.entries(p).filter(([, v]) => v)); location.hash = '#/hq/seat-tracker' + (q.toString() ? '?' + q : ''); };
const bar = (f, s) => h('div', { style: 'height:6px;background:var(--line);border-radius:4px;overflow:hidden;margin-top:4px', role: 'img', 'aria-label': tf('{1}% filled', pct(f, s)) },
  h('div', { style: `height:100%;width:${Math.min(100, pct(f, s))}%;background:var(--brand,#D4006A)` }));
const cell = (f, s, official = true, extra = 0, other = 0) => official === false
  ? h('td', { class: 'num' }, h('b', { text: fmt(f) }), h('small', { class: 'muted', style: 'display:block', text: t('filled · no official list') }))
  : h('td', { class: 'num', style: 'min-width:120px' }, h('b', { text: fmt(f) }), h('span', { class: 'muted', text: ' / ' + fmt(s) }), extra ? h('small', { class: 'bad', style: 'display:block', text: extra === 1 ? t('+1 extra holder') : tf('+{1} extra holders', extra) }) : '', other ? h('small', { class: 'muted', style: 'display:block', text: other === 1 ? t('+1 other role') : tf('+{1} other roles', other) }) : '', bar(f, s));
const netSeg = (net, onPick) => h('div', { class: 'seg', role: 'group', 'aria-label': t('Network') }, ['WGMN', 'WNNN'].map((n) => h('button', { type: 'button', 'aria-pressed': String(n === net), onclick: () => onPick(n), text: n })));

export async function render(root) {
  const p = qs(); const net = p.get('network') === 'WNNN' ? 'WNNN' : 'WGMN';
  root.replaceChildren(sk.rows(6));
  try { if (p.get('cc')) await place(root, net, { cc: p.get('cc'), state: p.get('state') || '', lga: p.get('lga') || '', comm: p.get('comm') || '' }); else await overview(root, net); }
  catch (e) { root.replaceChildren(empty('x', t('The seat tracker did not load'), e.message)); }
}

async function overview(root, net) {
  const d = await api('/hq/seat-tracker?network=' + net); const T = d.totals;
  const af = d.countries.filter((c) => c.africa), dia = d.countries.filter((c) => !c.africa);
  const head = h('thead', {}, h('tr', {}, h('th', { text: t('Country') }), ...LV.map(([, l]) => h('th', { class: 'num', text: t(l) })), h('th', { class: 'num', text: t('Not on the official list') })));
  const row = (c) => h('tr', { style: 'cursor:pointer', onclick: () => go({ network: net, cc: c.code }) }, h('td', {}, flag(c.code), ' ', h('b', { text: c.name })),
    ...LV.map(([k]) => cell(c.levels[k].filled, c.levels[k].seats, c.levels[k].official, c.levels[k].extra, c.levels[k].other)), h('td', { class: 'num', text: c.off_list.length ? fmt(c.off_list.length) : '' }));
  const search = h('input', { class: 'input', type: 'search', placeholder: t('Find a country'), style: 'max-width:260px', oninput: () => { const q = search.value.toLowerCase(); [...body.children].forEach((tr, i) => { tr.hidden = !af[i].name.toLowerCase().includes(q); }); } });
  const body = h('tbody', {}, af.map(row));
  const kpis = h('div', { class: 'row row--4' }, LV.map(([k, l]) => h('div', { class: 'card kpi', style: 'margin:0' }, h('div', { class: 'kpi__label' }, icon('award', 17), t(l)),
    h('div', { class: 'kpi__value num', text: fmt(T[k].filled) }), h('div', { class: 'kpi__foot' }, h('span', { text: tf('of {1} seats · {2}% filled · {3} places', fmt(T[k].seats), pct(T[k].filled, T[k].seats), fmt(T[k].places)) + (T[k].extra || T[k].other ? ' · ' + tf('{1} extra holders, {2} other roles', fmt(T[k].extra), fmt(T[k].other)) : '') })))));
  root.replaceChildren(
    card(t('Seat tracker'), tf('{1}: every seat at every level in Africa, two per place (the leader and the assistant). Filled as leaders are appointed; vacant until then.', net),
      h('div', { style: 'display:grid;gap:14px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between' }, netSeg(net, (n) => go({ network: n })), search), kpis,
        d.off_list ? h('p', { class: 'muted', style: 'margin:0', text: (d.off_list === 1 ? t('1 leader sits in a place that is not on the official place lists') : tf('{1} leaders sit in places that are not on the official place lists', fmt(d.off_list))) + ' ' + t('(for example "Region to be confirmed"). They are not in the totals above; open the country to see them.') }) : '')),
    card(t('Africa'), t('Open a country to see every state or region, LGA or district and ward, and who holds each seat.'), h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, head, body))),
    card(t('Diaspora'), t('In the diaspora WODDI leads by country and city: the two country seats are fixed, and city leaders are counted as they come.'),
      h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, h('th', { text: t('Country') }), h('th', { class: 'num', text: t('Country seats') }), h('th', { class: 'num', text: t('Leaders in cities') }))),
        h('tbody', {}, dia.map((c) => h('tr', { style: 'cursor:pointer', onclick: () => go({ network: net, cc: c.code }) }, h('td', {}, flag(c.code), ' ', h('b', { text: c.name })), cell(c.levels.country.filled, c.levels.country.seats), h('td', { class: 'num', text: fmt(c.below.length) }))))))),
    h('p', { class: 'muted', style: 'font-size:.85em', text: t('Places come from the same official lists the registration form offers (Nigeria: the 37 states, 774 LGAs and 8,809 INEC wards; elsewhere the electoral commission or government administrative lists). Where a country has no official ward list, ward leaders are counted as they come, with no fixed number. A few countries\' lists mix two levels (for example Morocco, Burkina Faso and Guinea), so their totals are larger than their real number of regions or districts.') }));
}

function slotsView(slots) {
  return h('div', { style: 'display:grid;gap:4px' }, slots.map((s) => h('div', { style: 'display:flex;gap:6px;align-items:baseline;flex-wrap:wrap' },
    h('small', { class: 'muted', style: 'min-width:150px', text: t(s.title) }),
    s.holders.length ? h('span', {}, ...s.holders.map((x, i) => h('a', { href: '#/members/' + x.id, style: 'font-weight:600' }, (i ? ', ' : '') + x.name)), s.holders.length > 1 ? h('small', { class: 'bad', text: ' ' + t('(more than one holder)') }) : '')
      : h('span', { class: 'tag tag--bad', text: t('Vacant') }))));
}

async function place(root, net, n) {
  const q = new URLSearchParams({ network: net, cc: n.cc, state: n.state, lga: n.lga, comm: n.comm });
  const d = await api('/hq/seat-tracker/place?' + q); const P = d.place, C = d.country, L = C.levels;
  const crumbs = [h('a', { href: '#/hq/seat-tracker?network=' + net, text: t('All countries') }), ' › ', h('a', { href: '#', onclick: (e) => { e.preventDefault(); go({ network: net, cc: P.cc }); }, text: C.name })];
  if (P.state) crumbs.push(' › ', h('a', { href: '#', onclick: (e) => { e.preventDefault(); go({ network: net, cc: P.cc, state: P.state }); }, text: P.state }));
  if (P.lga) crumbs.push(' › ', h('a', { href: '#', onclick: (e) => { e.preventDefault(); go({ network: net, cc: P.cc, state: P.state, lga: P.lga }); }, text: P.lga }));
  if (P.comm) crumbs.push(' › ', h('span', { text: P.comm }));
  const here = P.comm || P.lga || P.state || C.name;
  const top = card(here, tf('{1} · {2} seats here', d.level_name, net), h('div', { style: 'display:grid;gap:12px' },
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:space-between' }, h('div', {}, ...crumbs), netSeg(net, (m) => go({ ...n, network: m }))),
    slotsView(d.slots),
    d.depth === 1 && C.africa ? h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ...LV.map(([, l]) => h('th', { class: 'num', text: t(l) })))), h('tbody', {}, h('tr', {}, ...LV.map(([k]) => cell(L[k].filled, L[k].seats, L[k].official, L[k].extra, L[k].other)))))) : '',
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
      h('a', { class: 'btn btn--quiet btn--s', href: '/api/hq/seat-tracker/export?' + new URLSearchParams({ network: net, cc: P.cc }) }, icon('download', 16), tf('Download every seat in {1} (Excel/CSV)', C.name)),
      h('a', { class: 'btn btn--ghost btn--s', href: '#/leadmap?' + new URLSearchParams({ cc: P.cc, state: P.state, lga: P.lga, comm: P.comm }) }, t('Open in the leadership map')))));
  const parts = [top];
  if (!C.africa) {
    parts.push(card(t('Leaders in cities'), t('Counted as they come.'), C.below.length ? h('div', { class: 'list' }, C.below.map((x) => h('a', { class: 'list__link', href: '#/members/' + x.user_id }, h('div', { class: 'grow' }, h('b', { text: x.name }), h('small', { text: [x.title, x.place].join(' · ') }))))) : empty('award', t('No city leaders yet'), '')));
  } else if (d.children.length) {
    const kids = d.children; const cl = d.child_level_name; const lowerL = d.depth === 1; const lowerW = d.depth <= 2 && d.wards_official;
    const filter = h('select', { class: 'input', style: 'max-width:220px', onchange: () => draw() }, [['', t('Every place')], ['vacant', t('Places with a vacant seat')], ['filled', t('Places with a leader')]].map(([v, l]) => h('option', { value: v, text: l })));
    const find = h('input', { class: 'input', type: 'search', placeholder: t('Search by name'), style: 'max-width:240px', oninput: () => draw() });
    const tb = h('tbody');
    const draw = () => { const fq = find.value.toLowerCase(), fv = filter.value;
      const show = kids.filter((k) => (!fq || k.name.toLowerCase().includes(fq)) && (!fv || (fv === 'vacant' ? k.own.filled < 2 : k.own.filled > 0)));
      tb.replaceChildren(...show.map((k) => {
        const name = d.depth < 3 ? h('a', { href: '#', style: 'font-weight:700', onclick: (e) => { e.preventDefault(); go({ network: net, cc: P.cc, state: k.place.state, lga: k.place.lga }); }, text: k.name }) : h('b', { text: k.name });
        const cells = [h('td', {}, name), h('td', {}, slotsView(k.slots)), cell(k.own.filled, 2)];
        if (lowerL) cells.push(cell(k.lga.filled, 2 * k.lga.places));
        if (lowerW) cells.push(cell(k.ward.filled, 2 * k.ward.places));
        return h('tr', {}, ...cells);
      }));
    };
    draw();
    const filledHere = kids.reduce((a, k) => a + k.own.filled, 0);
    parts.push(card(tf('{1} in {2}', t(cl), here), tf('{1} places · {2} of {3} seats filled at this level', fmt(kids.length), fmt(filledHere), fmt(2 * kids.length)),
      h('div', { style: 'display:grid;gap:10px' }, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, find, filter),
        h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, h('th', { text: t(cl) }), h('th', { text: t('Who holds the seats') }), h('th', { class: 'num', text: t('Seats here') }),
          lowerL ? h('th', { class: 'num', text: t('LGA / District seats below') }) : null, lowerW ? h('th', { class: 'num', text: t('Ward / Community seats below') }) : null)), tb)))));
  } else if (d.depth < 4) parts.push(card(t('Places below'), '', empty('award', d.depth === 3 && !d.wards_official ? t('No official ward list for this country yet') : t('No official places below this one'), d.depth === 3 && !d.wards_official ? t('Ward leaders appear in the leadership map as they are appointed.') : '')));
  if (d.off_list.length) parts.push(card(t('Leaders whose place is not on the official list'), t('They hold a seat, but the place written on it does not match the official list (for example "Region to be confirmed"). Correct the place on the seat and they move into the counts above.'),
    h('div', { class: 'list' }, d.off_list.map((x) => h('a', { class: 'list__link', href: '#/members/' + x.user_id }, h('div', { class: 'grow' }, h('b', { text: x.name }), h('small', { text: [x.title, x.level_name, x.place].join(' · ') })))))));
  root.replaceChildren(...parts);
  void ago; void netTag;
}
