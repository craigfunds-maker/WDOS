/* v109.61: the WDOS documents archive (HQ only). Every file that passes through WDOS is filed here by itself, in folders by
 * where it came from, network, year and month. HQ can search the words inside the files and make folders of its own. */
import { h, t, tf, card, sk, empty, fmt, fmtDate, toast, input, field, icon, delButton } from '../ui.js';
import { api } from '../api.js';
import { packFile, kb } from '../files.js';

const MONTHS = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const kindIcon = (m) => m.startsWith('image/') ? '🖼️' : m.startsWith('video/') ? '🎬' : m.startsWith('audio/') ? '🎧' : m === 'application/pdf' ? '📕' : m.includes('word') ? '📘' : m.includes('sheet') || m.includes('excel') || m === 'text/csv' ? '📗' : m.includes('presentation') ? '📙' : '📄';
const sel = (opts, value, attrs = {}) => h('select', { class: 'input', ...attrs }, opts.map(([v, l]) => h('option', { value: v, text: l, selected: String(v) === String(value ?? '') })));

export async function render(root) {
  root.replaceChildren(sk.rows(5));
  let tree; try { tree = await api('/hq/documents/tree'); } catch (e) { root.replaceChildren(empty('x', t('The documents archive did not load'), e.message)); return; }
  const f = { q: '', type: '', country: '', from: '', to: '' };      // search and filters
  let place = {};                                                  // the folder she is in: {section, network, year, month} or {folder}
  let page = 0, picked = new Set();

  /* ---- the folder tree ---- */
  const treeBox = h('nav', { 'aria-label': t('Folders'), style: 'display:grid;gap:4px' });
  const node = (label, n, p, depth, kids) => {
    const here = JSON.stringify(p) === JSON.stringify(place);
    const a = h('button', { type: 'button', class: 'btn btn--ghost btn--s', style: `justify-content:space-between;width:100%;padding-left:${8 + depth * 14}px;${here ? 'background:var(--brand-soft,rgba(212,0,106,.12));font-weight:700' : ''}`, onclick: () => { place = p; page = 0; drawTree(); load(); } },
      h('span', { style: 'text-align:start;overflow:hidden;text-overflow:ellipsis;white-space:nowrap', text: (kids ? '📁 ' : '🗂️ ') + label }), h('small', { class: 'faint', text: fmt(n) }));
    if (!kids) return a;
    const open = JSON.stringify(place).startsWith(JSON.stringify(p).slice(0, -1));
    return h('details', { open: open || undefined }, h('summary', { style: 'list-style:none;cursor:pointer' }, a), h('div', { style: 'display:grid;gap:2px' }, kids()));
  };
  function drawTree() {
    const months = (s, nw, y) => () => y.months.map((m) => node(t(MONTHS[m.month]), m.n, { section: s.key, network: nw.key, year: y.year, month: m.month }, 3));
    const years = (s, nw) => () => nw.years.map((y) => node(String(y.year), y.n, { section: s.key, network: nw.key, year: y.year }, 2, months(s, nw, y)));
    const nets = (s) => () => s.networks.map((nw) => node(t(nw.name), nw.n, { section: s.key, network: nw.key }, 1, years(s, nw)));
    const auto = tree.sections.map((s) => node(t(s.name), s.n, { section: s.key }, 0, nets(s)));
    const mine = (parent, depth) => tree.folders.filter((x) => x.parent_id === parent).map((x) => { const kids = tree.folders.some((y) => y.parent_id === x.id); return node(x.name, x.n, { folder: x.id }, depth, kids ? () => mine(x.id, depth + 1) : null); });
    treeBox.replaceChildren(node(t('All documents'), tree.total, {}, 0),
      h('small', { class: 'faint', style: 'margin:10px 0 2px', text: t('Filed by WDOS') }), ...auto,
      h('small', { class: 'faint', style: 'margin:10px 0 2px', text: t('HQ folders') }), ...(tree.folders.length ? mine(null, 0) : [h('small', { class: 'muted', text: t('No folders yet.') })]),
      h('button', { type: 'button', class: 'btn btn--quiet btn--s', style: 'margin-top:8px', onclick: () => newFolder(place.folder || null) }, icon('plus', 16), t(place.folder ? 'New folder inside this one' : 'New folder')));
  }
  async function refreshTree() { tree = await api('/hq/documents/tree'); drawTree(); }
  async function newFolder(parent) {
    const name = prompt(t('Name the new folder')); if (!name) return;
    try { await api('/hq/documents/folders', { name, parent_id: parent }); toast(t('Folder made'), name, 'ok'); await refreshTree(); } catch (e) { toast(t('Not made'), e.message, 'bad'); }
  }

  /* ---- search, filters and the list ---- */
  const q = input({ type: 'search', placeholder: t('Search names, meetings, reports, people and the words inside files'), style: 'flex:1;min-width:200px' });
  q.addEventListener('keydown', (e) => { if (e.key === 'Enter') { f.q = q.value.trim(); page = 0; load(); } });
  const ty = sel([['', t('Any kind')], ...Object.entries(tree.types).map(([k, l]) => [k, t(l)])], '', { onchange: (e) => { f.type = e.target.value; page = 0; load(); } });
  const co = sel([['', t('Any country')], ...tree.countries.map((c) => [c, c])], '', { onchange: (e) => { f.country = e.target.value; page = 0; load(); } });
  const fr = input({ type: 'date', onchange: (e) => { f.from = e.target.value; page = 0; load(); } }), to = input({ type: 'date', onchange: (e) => { f.to = e.target.value; page = 0; load(); } });
  const head = h('div'), list = h('div'), more = h('div'), bulk = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' });
  const where = () => {
    if (place.folder) { const x = tree.folders.find((y) => y.id === place.folder); return x ? x.name : t('Folder'); }
    if (!place.section) return t('All documents');
    const s = tree.sections.find((y) => y.key === place.section); const parts = [t(s?.name || place.section)];
    if (place.network !== undefined) parts.push(place.network || t('Both networks or HQ')); if (place.year) parts.push(place.year); if (place.month) parts.push(t(MONTHS[place.month]));
    return parts.join(' › ');
  };
  const addTo = (ids) => !tree.folders.length ? '' : sel([['', t('Put in a folder…')], ...tree.folders.map((x) => [x.id, x.name])], '', { style: 'max-width:200px', onchange: async (e) => {
    const fid = e.target.value; if (!fid) return; try { await api(`/hq/documents/folders/${fid}/items`, { items: ids() }); toast(t('Added to the folder'), '', 'ok'); picked.clear(); await refreshTree(); load(); } catch (er) { toast(t('Not added'), er.message, 'bad'); } } });
  function row(d) {
    const box = h('input', { type: 'checkbox', 'aria-label': t('Choose') + ' ' + d.name, checked: picked.has(d.id), onchange: (e) => { e.target.checked ? picked.add(d.id) : picked.delete(d.id); drawBulk(); } });
    return h('div', { style: 'display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap' }, box,
      h('span', { 'aria-hidden': 'true', style: 'font-size:1.5em;line-height:1', text: kindIcon(d.mime) }),
      h('div', { class: 'grow', style: 'min-width:220px' },
        h('a', { href: d.url, target: '_blank', rel: 'noopener', style: 'font-weight:700;overflow-wrap:anywhere', text: d.name }),
        h('div', { class: 'faint', style: 'font-size:.85em' }, [t(d.section_name), d.network, d.country, d.owner, fmtDate(d.created_at), kb(d.size)].filter(Boolean).join(' · ')),
        d.context ? (d.context_url ? h('a', { href: d.context_url, style: 'font-size:.85em', text: d.context }) : h('small', { class: 'muted', text: d.context })) : '',
        d.snippet ? h('small', { class: 'muted', style: 'display:block;margin-top:4px', text: d.snippet }) : '',
        d.folders.length ? h('div', { style: 'display:flex;gap:4px;flex-wrap:wrap;margin-top:4px' }, d.folders.map((x) => h('span', { class: 'tag', text: '📁 ' + x.name }))) : '',
        manage(d)),
      h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap' },
        h('a', { class: 'btn btn--quiet btn--s', href: d.url + '?dl=1' }, icon('download', 16), t('Download')),
        place.folder ? h('button', { type: 'button', class: 'btn btn--ghost btn--s', onclick: async () => { await api(`/hq/documents/folders/${place.folder}/items`, { items: [d.id], remove: true }).catch(() => {}); await refreshTree(); load(); } }, t('Take out of this folder')) : addTo(() => [d.id])));
  }
  /* v109.68: version, approval, retention date and publishing an approved document to leaders */
  function manage(d) {
    const tags = h('div', { style: 'display:flex;gap:4px;flex-wrap:wrap;margin-top:6px;align-items:center' },
      h('span', { class: 'tag', text: tf('Version {1}', d.version) }), h('span', { class: 'tag' + (d.approval === 'approved' ? ' tag--wnnn' : ''), text: t({ draft: 'Not approved', approved: 'Approved', archived: 'Archived' }[d.approval] || d.approval) }),
      d.published ? h('span', { class: 'tag tag--wgmn', text: t('Published to leaders') }) : '', d.retention_until ? h('span', { class: 'tag', text: tf('Keep until {1}', fmtDate(d.retention_until)) }) : '');
    const slot = h('div');
    const go = async (body) => { try { await api(`/hq/documents/items/${d.id}/manage`, body); toast(t('Saved'), d.name, 'ok'); load(); } catch (e) { toast(t('Not saved'), e.message, 'bad'); } };
    const more = h('button', { type: 'button', class: 'linkbtn', style: 'font-size:.85em', onclick: () => { if (slot.firstChild) return slot.replaceChildren();
      const date = h('input', { type: 'date', class: 'input', style: 'width:auto', value: d.retention_until || '' });
      slot.replaceChildren(h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;margin-top:6px;align-items:center' },
        d.approval !== 'approved' ? h('button', { type: 'button', class: 'btn btn--s', onclick: () => go({ approval: 'approved' }) }, t('Approve')) : h('button', { type: 'button', class: 'btn btn--ghost btn--s', onclick: () => go({ approval: 'draft' }) }, t('Withdraw approval')),
        d.approval === 'approved' ? (d.published ? h('button', { type: 'button', class: 'btn btn--ghost btn--s', onclick: () => go({ publish: false }) }, t('Stop showing it to leaders')) : h('button', { type: 'button', class: 'btn btn--s', onclick: () => go({ publish: true, audience: 'leaders' }) }, t('Publish to leaders\' library'))) : '',
        h('span', { class: 'faint', style: 'font-size:.85em', text: t('Keep until') }), date, h('button', { type: 'button', class: 'btn btn--quiet btn--s', onclick: () => go({ retention_until: date.value }) }, t('Save date')))); } }, t('Approval, version and publishing'));
    return h('div', {}, tags, more, slot);
  }
  function drawBulk() {
    bulk.replaceChildren(picked.size ? h('b', { text: tf('{1} chosen', picked.size) }) : '', picked.size && tree.folders.length ? addTo(() => [...picked]) : '',
      picked.size ? h('button', { type: 'button', class: 'btn btn--ghost btn--s', onclick: () => { picked.clear(); load(); } }, t('Clear')) : '');
  }
  function drawHead() {
    const acts = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' });
    if (place.folder) {
      const fo = tree.folders.find((y) => y.id === place.folder);
      const pick = h('input', { type: 'file', style: 'display:none', multiple: true, onchange: async () => {
        for (const file of pick.files) { if (file.size > 15 * 1048576) { toast(t('Too large'), file.name + ': ' + t('the limit is 15 MB.'), 'bad'); continue; }
          try { const up = await api('/files', { name: file.name, data: await packFile(file), purpose: 'room' }); await api(`/hq/documents/folders/${place.folder}/items`, { file_id: up.file.id }); toast(t('Uploaded'), file.name, 'ok'); }
          catch (e) { toast(t('Not uploaded'), file.name + ': ' + e.message, 'bad'); } }
        await refreshTree(); load(); } });
      acts.append(pick, h('button', { type: 'button', class: 'btn btn--s', onclick: () => pick.click() }, icon('plus', 16), t('Upload into this folder')),
        h('button', { type: 'button', class: 'btn btn--ghost btn--s', onclick: async () => { const n = prompt(t('New name for the folder'), fo?.name || ''); if (!n) return; try { await api('/hq/documents/folders/' + place.folder, { name: n }); await refreshTree(); drawHead(); } catch (e) { toast(t('Not renamed'), e.message, 'bad'); } } }, t('Rename')),
        delButton(t('Remove folder'), async () => { await api('/hq/documents/folders/' + place.folder, { delete: true }); toast(t('Folder removed. The documents stay in the archive.'), '', 'ok'); place = {}; await refreshTree(); drawHead(); load(); }));
    }
    head.replaceChildren(h('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:space-between' }, h('h2', { style: 'margin:0;font-size:1.1em', text: where() }), acts));
  }
  async function load(add = false) {
    drawHead(); if (!add) { list.replaceChildren(sk.rows(4)); picked.clear(); drawBulk(); }
    const p = { ...place, ...f, page }; if (p.network === '') p.network = '_';   /* files that belong to both networks or HQ */
    const qs = new URLSearchParams(Object.entries(p).filter(([, v]) => v !== '' && v !== undefined && v !== null)).toString();
    try {
      const d = await api('/hq/documents?' + qs);
      const rows = d.items.length ? h('div', { class: 'list list--wrap' }, d.items.map((x) => h('div', {}, row(x)))) : empty('book', t(f.q ? 'Nothing matches those words' : 'No documents here yet'), t(f.q ? 'Try fewer words, or search all documents.' : ''));
      if (add) list.append(rows); else list.replaceChildren(h('p', { class: 'muted', style: 'margin:0 0 8px', text: d.total === 1 ? t('1 document') : tf('{1} documents', fmt(d.total)) }), rows);
      more.replaceChildren((page + 1) * 50 < d.total ? h('button', { type: 'button', class: 'btn btn--quiet btn--s', onclick: () => { page++; load(true); } }, t('Show more')) : '');
    } catch (e) { list.replaceChildren(empty('x', t('That did not load'), e.message)); }
  }

  drawTree();
  root.replaceChildren(
    card(t('Documents archive'), tf('Every file that passes through WDOS is kept here by itself, in folders. Only HQ can open it. {1} documents.', fmt(tree.total)) + (tree.waiting_to_read ? ' ' + tf('{1} still being read for search.', fmt(tree.waiting_to_read)) : ''),
      h('div', { style: 'display:grid;gap:10px' }, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, q, h('button', { type: 'button', class: 'btn btn--s', onclick: () => { f.q = q.value.trim(); page = 0; load(); } }, icon('search', 16), t('Search'))),
        h('div', { style: 'display:grid;gap:8px;grid-template-columns:repeat(auto-fill,minmax(160px,1fr))' }, field(t('Kind'), ty), field(t('Country'), co), field(t('From'), fr), field(t('To'), to)))),
    h('div', { style: 'display:flex;gap:14px;flex-wrap:wrap;align-items:flex-start' },
      h('section', { class: 'card', style: 'padding:12px;flex:1 1 260px;max-width:100%;max-height:75vh;overflow:auto' }, treeBox),
      h('section', { class: 'card', style: 'padding:14px;flex:3 1 420px;min-width:0;display:grid;gap:10px' }, head, bulk, list, more)));
  load();
}
