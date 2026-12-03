/* v109.71: the Global Leadership and Geographical Expansion Framework on screen. All 197 countries with continent and zone, the 788
 * country-level seats and their coverage status, the nine recruitment steps, the 55 African Union states, and a drill-down from any
 * country to its regions, districts, community clusters and chapters, each under that country's own level names. */
import { h, t, tf, card, api, fmt, toast, table, kpiCard, meter, qs, action, form } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { go } from '../app.js';

const TONE = { vacant: 'bad', applications: 'wgmn', screening: 'wgmn', approved: 'wgmn', appointed: 'wgmn', active: 'wnnn', inactive: 'bad', needs_replacement: 'bad' };
const stag = (k, label) => h('span', { class: 'tag' + (TONE[k] ? ' tag--' + TONE[k] : ''), text: t(label) });

export async function render(root, params) {
  if (params.id) return country(root, params.id);
  root.replaceChildren(sk.rows(6));
  let d; try { d = await api('/hq/world'); } catch (e) { root.replaceChildren(empty('x', t('The world structure did not load'), e.message)); return; }
  const T = d.totals; const q = qs(); let cont = q.get('continent') || ''; let only = q.get('show') || ''; let find = '';
  const list = h('div');
  const contSel = h('select', { class: 'input', 'aria-label': t('Continent'), style: 'width:auto' }, [['', 'Every continent'], ...Object.keys(T.continents).map((c) => [c, c]), ['AU', 'African Union (55)']].map(([v, l]) => h('option', { value: v, text: t(l), selected: v === cont || null })));
  const showSel = h('select', { class: 'input', 'aria-label': t('Show'), style: 'width:auto' }, [['', 'Every country'], ['present', 'Countries WODDI is in'], ['absent', 'Countries not yet reached'], ['vacant', 'With a vacant country seat']].map(([v, l]) => h('option', { value: v, text: t(l), selected: v === only || null })));
  const search = h('input', { class: 'input', type: 'search', placeholder: t('Find a country'), style: 'max-width:220px' });
  function draw() {
    const rows = d.countries.filter((c) => (!cont || (cont === 'AU' ? c.au : c.continent === cont)) && (!only || (only === 'present' ? c.present : only === 'absent' ? !c.present : c.counts.vacant > 0)) && (!find || c.name.toLowerCase().includes(find)));
    list.replaceChildren(rows.length ? table(['Country', 'Continent and zone', 'Level names', 'Country seats filled', 'Seat status', 'Leaders below', 'Chapters', 'Members'], rows.map((c) => ({ c, cells: [
      h('div', {}, h('b', { text: c.name }), c.au ? h('small', { class: 'faint', style: 'display:block', text: t('African Union') }) : null),
      h('small', { text: c.continent + ' · ' + c.zone }),
      h('small', { text: [c.levels.state_region, c.levels.lga, c.levels.community_cluster, 'Chapter'].join(' › ') + ' · ' + t({ hq: 'approved by HQ', framework: 'from the Global Framework', proposed: 'proposed, awaiting HQ approval' }[c.levels_source] || '') }),
      h('div', { style: 'display:grid;gap:4px;min-width:90px' }, meter(Math.round(100 * c.filled / 4)), h('small', { text: tf('{1} of {2}', c.filled, 4) })),
      h('div', { class: 'tagrow' }, Object.entries(c.counts).filter(([, n]) => n).map(([k, n]) => stag(k, d.statuses[k] + ' ' + n))),
      fmt(c.leaders_below), fmt(c.chapters), fmt(c.members)] })), (r) => go('#/hq/world/' + r.c.code)) : empty('globe', t('No country matches'), ''));
  }
  contSel.addEventListener('change', () => { cont = contSel.value; draw(); }); showSel.addEventListener('change', () => { only = showSel.value; draw(); });
  let tm; search.addEventListener('input', () => { clearTimeout(tm); tm = setTimeout(() => { find = search.value.trim().toLowerCase(); draw(); }, 200); });
  const steps = h('ol', { style: 'margin:0;padding-left:20px;display:grid;gap:4px' }, Object.entries(d.steps).map(([n, s]) => h('li', { text: t(s) + ' · ' + Object.entries(d.status_step).filter(([, x]) => String(x) === n).map(([k]) => t(d.statuses[k])).join(', ') })));
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' },
    h('div', { class: 'row row--4' }, kpiCard('globe', 'Countries WODDI is in', tf('{1} of {2}', T.present, T.countries), t('of the 197 countries of the world')),
      kpiCard('users', 'Country-level leaders', tf('{1} of {2}', T.filled, T.seats), t('2 seats per network in every country')),
      kpiCard('award', 'African Union states', tf('{1} of {2}', T.au_present, T.au_states), tf('{1} of {2} AU country seats filled', T.au_filled, T.au_seats)),
      kpiCard('tree', 'Vacant country seats', T.by_status.vacant, t('created automatically; each one is open for referrals'))),
    card('Coverage of the 788 country seats', 'Every country seat has one status, worked out by WDOS from the seats, activations and referrals.', h('div', { class: 'tagrow' }, Object.entries(T.by_status).map(([k, n]) => stag(k, d.statuses[k] + ': ' + fmt(n))))),
    card('The structure, the same in every country', 'Country, then Region, District, Community Cluster and Chapter, each country using its own names for the levels. Two seats per network at each unit (a principal and a deputy or assistant), one per network at a chapter. WODDI Envoys support the structure; they are not a level of it.',
      h('div', { style: 'display:grid;gap:10px' }, h('p', { style: 'margin:0', text: t('WGMN titles: Country Representative, State or Regional Coordinator, LGA or District Coordinator, Community Cluster Coordinator, Chapter Coordinator. WNNN titles: Country Lead, State or Regional Lead, LGA or District Lead, Community Cluster Lead, Chapter Lead.') }),
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet btn--s', href: '/api/hq/world/export', text: t('Export the 788 seats to Excel') }), h('a', { class: 'btn btn--ghost btn--s', href: '#/hq/seat-tracker', text: t('Seat tracker') }), h('a', { class: 'btn btn--ghost btn--s', href: '#/leadmap', text: t('Leadership map') })))),
    card('Leadership recruitment, steps 1 to 9', 'Where each coverage status sits in the recruitment process.', steps),
    card(tf('Countries ({1})', d.countries.length), 'Open a country to see its regions, districts, community clusters and chapters, with every seat.', h('div', { style: 'display:grid;gap:12px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, contSel, showSel, search), list))));
  draw();
}

async function country(root, cc) {
  const q = qs(); const path = { state: q.get('state') || '', lga: q.get('lga') || '', comm: q.get('comm') || '' };
  root.replaceChildren(sk.rows(5));
  let d; try { d = await api(`/hq/world/${cc}?` + new URLSearchParams(path)); } catch (e) { root.replaceChildren(empty('x', t('This country did not open'), e.message)); return; }
  const L = d.country.levels; const href = (p) => `#/hq/world/${cc}?` + new URLSearchParams(Object.fromEntries(Object.entries(p).filter(([, v]) => v)));
  const crumbs = [h('a', { href: '#/hq/world', text: t('World') }), ' › ', h('a', { href: href({}), text: d.country.name })];
  if (path.state) crumbs.push(' › ', h('a', { href: href({ state: path.state }), text: path.state })); if (path.lga) crumbs.push(' › ', h('a', { href: href({ state: path.state, lga: path.lga }), text: path.lga })); if (path.comm) crumbs.push(' › ', h('span', { text: path.comm }));
  const seats = table(['Network', 'Seat', 'Held by', 'Status'], d.here.map((s) => ({ cells: [s.network, s.title, s.holder || '—', stag(s.status, { vacant: 'Vacant', active: 'Filled', needs_replacement: 'Needs replacement' }[s.status] || s.status)] })));
  const childKey = ['state', 'lga', 'comm'][d.depth - 1];
  const kids = d.children.length ? table([L[d.level] || 'Place', 'Seats filled', 'Vacant'], d.children.map((c) => ({ c, cells: [h('b', { text: c.name }), tf('{1} of {2}', c.filled, c.seats), c.vacant] })), (r) => go(href({ ...path, [childKey]: r.c.name })))
    : d.chapters.length ? table(['Chapter', 'Network', 'Members', 'Status', 'Leader'], d.chapters.map((c) => ({ c, cells: [h('b', { text: c.name }), c.network, c.members, c.status, c.leader || '—'] })), (r) => go('#/chapter/' + r.c.id))
      : empty('tree', t('Nothing below yet'), t(d.note || 'No chapters here yet.'));
  const lv = form([{ type: 'row', fields: [{ k: 'state_region', label: 'Level 2 name', value: L.state_region }, { k: 'lga', label: 'Level 3 name', value: L.lga }] }, { k: 'community_cluster', label: 'Level 4 name', value: L.community_cluster }]);
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, h('nav', { class: 'faint', style: 'font-size:14px' }, ...crumbs),
    card(tf('{1}: {2} level', d.here_name || d.country.name, t(d.depth === 1 ? 'Country' : (L[['country', 'state_region', 'lga', 'community_cluster'][d.depth - 1]] || ''))), d.country.continent + ' · ' + d.country.zone + (d.country.au ? ' · ' + t('African Union') : ''), seats),
    card(d.children.length ? tf('{1}s', L[d.level] || 'Place') : t('Chapters'), d.children.length ? t('Tap one to go a level down.') : null, kids),
    d.depth === 1 ? h('details', { class: 'panel' }, h('summary', { style: 'cursor:pointer' }, h('b', { text: t('The local names of the levels in this country') + ' (' + t({ hq: 'approved by HQ', framework: 'from the Global Framework', proposed: 'proposed, awaiting HQ approval' }[d.country.levels_source] || '') + ')' })), h('div', { style: 'display:grid;gap:10px;margin-top:10px' }, lv.node,
      action('Save the names', () => api(`/hq/world/${cc}/levels`, lv.values()), () => { toast(t('Saved'), '', 'ok'); country(root, cc); }))) : null));
}
