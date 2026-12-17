/* v109.120 (Azeez, 17 Dec 2026): search everything in WDOS from the HQ dashboard: people, places, chapters, documents (also the
 * words inside them), messages to the networks, tasks, meetings and the pages of WDOS. Results respect the areas a staff login may open. */
import { h, card, empty, icon, t, tf, sk } from '../ui.js';
import { api } from '../api.js';

const ICON = { people: 'users', places: 'globe', chapters: 'tree', documents: 'book', messages: 'megaphone', tasks: 'tasks', meetings: 'calendar', pages: 'grid' };

export async function render(root, params) {
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Search people, places, chapters, documents, messages, tasks, meetings…'), 'aria-label': t('Search everything in WDOS'), style: 'font-size:17px', autocomplete: 'off' });
  const out = h('div', { style: 'display:grid;gap:16px' });
  root.append(card('Search everything', 'Type at least two letters. Every word you type must match.', h('div', { style: 'display:grid;gap:12px' }, q)), out);
  let timer = 0, token = 0;
  const run = async () => {
    const text = q.value.trim(); const my = ++token;
    try { history.replaceState(null, '', '#/hq/search' + (text ? '?q=' + encodeURIComponent(text) : '')); } catch { /* */ }
    if (text.length < 2) { out.replaceChildren(); return; }
    out.replaceChildren(h('div', { class: 'card' }, sk.rows(3)));
    let r; try { r = await api('/hq/search?q=' + encodeURIComponent(text)); } catch (e) { if (my === token) out.replaceChildren(empty('x', 'The search did not run', e.message)); return; }
    if (my !== token) return;
    if (!r.total) { out.replaceChildren(h('div', { class: 'card' }, empty('search', tf('Nothing found for “{1}”', text), t('Try fewer words, or part of a name.')))); return; }
    out.replaceChildren(h('small', { class: 'faint', text: tf('{1} results', r.total) }), ...r.groups.map((g) => card(g.label, null, h('div', { class: 'list' }, g.items.map((it) =>
      h('a', { href: it.url, ...(it.external ? { target: '_blank', rel: 'noopener' } : {}), style: 'display:flex;gap:12px;align-items:flex-start;text-decoration:none;color:inherit' },
        h('span', { class: 'annfile__ic', style: 'flex:none' }, icon(ICON[g.key] || 'search', 18)),
        h('div', { class: 'grow', style: 'min-width:0' }, h('b', { style: 'overflow-wrap:anywhere', text: it.title }), it.sub ? h('small', { class: 'faint', style: 'display:block', text: it.sub }) : null,
          it.snippet ? h('small', { class: 'muted', style: 'display:block', text: it.snippet }) : null)))))));
  };
  q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 300); });
  const start = params && params.q ? params.q : (new URLSearchParams((location.hash.split('?')[1] || ''))).get('q') || '';
  if (start) { q.value = start; run(); }
  setTimeout(() => q.focus(), 50);
}
