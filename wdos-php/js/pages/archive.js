/* v109.60: the WODDI Central Digital Archive, for HQ staff with archive access. The server decides who sees what; these screens only ask. */
import { h, t, tf, card, sk, empty, fmt, fmtDate, ago, toast, input, field, icon, tabs } from '../ui.js';
import { api } from '../api.js';
import { packFile, kb } from '../files.js';

let L = null;                         // lists from the server: pillars, collections, types, departments…
const sel = (opts, value, attrs = {}) => h('select', { class: 'input', ...attrs }, opts.map(([v, l]) => h('option', { value: v, text: l, selected: String(v) === String(value ?? '') })));
const ent = (o) => Object.entries(o || {});
const colName = (c) => { const x = L?.collections.find((k) => k.code === c); return x ? c + ' · ' + x.name : c; };
const STATUS = { draft: ['Draft', ''], in_review: ['Waiting for review', 'tag--warn'], returned: ['Returned for correction', 'tag--bad'], approved: ['Approved', 'tag--ok'], superseded: ['Superseded', ''], retired: ['Retired', 'tag--bad'] };
const stTag = (s) => h('span', { class: 'tag ' + (STATUS[s]?.[1] || ''), text: t(STATUS[s]?.[0] || s) });
const go = (p) => { location.hash = '#/archive' + (p ? '/' + p : ''); };
const btn = (label, fn, cls = 'btn btn--s') => h('button', { class: cls, type: 'button', onclick: fn }, t(label));
const confirmBtn = (label, fn) => { let armed = false; const b = h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { if (!armed) { armed = true; b.textContent = t('Press again to confirm'); setTimeout(() => { armed = false; b.textContent = t(label); }, 4000); return; } fn(); } }, t(label)); return b; };
const fail = (title) => (e) => toast(t(title), e.message, 'bad');

function nav(cur, me, pending) {
  const list = [['', 'Archive home'], ['search', 'Search'], ['new', 'File a record'], ['review', pending ? tf('Review ({1})', pending) : 'Review'], ['sets', 'Evidence sets'], ['dashboard', 'Dashboard']];
  if (me?.is_admin) list.push(['admin', 'Administration']);
  return h('div', { class: 'seg rtabs', role: 'tablist', style: 'margin-bottom:14px;flex-wrap:wrap' }, list.map(([k, l]) => h('a', { role: 'tab', class: 'seg__a', href: '#/archive' + (k ? '/' + k : ''), 'aria-selected': String(cur === k) }, t(l))));
}
function recRow(r) {
  return h('a', { href: '#/archive/r/' + r.id, style: 'display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap;text-decoration:none;color:inherit' },
    h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { text: r.title }), h('div', { class: 'faint', style: 'font-size:.85em', text: [r.ref, colName(r.collection), r.year].filter(Boolean).join(' · ') }),
      r.snippet ? h('small', { class: 'muted', style: 'display:block;margin-top:4px', text: r.snippet }) : null),
    r.specialist ? h('span', { class: 'tag', text: t('Specialist') + ': ' + (L?.specialist[r.specialist] || r.specialist) }) : null, stTag(r.status));
}
const recList = (items, none) => items.length ? h('div', { class: 'list list--wrap' }, items.map((r) => h('div', {}, recRow(r)))) : empty('book', t(none), '');

export async function render(root, params) {
  const a = params.a || ''; root.replaceChildren(sk.rows(5));
  let home; try { home = await api('/archive/home'); } catch (e) { root.replaceChildren(empty('x', t('The archive did not load'), e.message)); return; }
  if (!home.access) { root.replaceChildren(card(t('Institutional archive'), '', empty('shield', t('You do not have archive access yet'), t('The archive opens only for HQ staff a super administrator has placed in a department. Ask the archive administrator or a super administrator for access.')))); return; }
  L = home; const me = home.me; const top = nav(a === 'c' || a === 'r' ? '' : a, me, home.pending); const body = h('div');
  root.replaceChildren(top, body);
  try {
    if (a === '') return homeView(body, home);
    if (a === 'c') return search(body, { collection: params.b });
    if (a === 'search') return search(body, {});
    if (a === 'new') return fileForm(body, me);
    if (a === 'r') return record(body, params.b, me);
    if (a === 'review') return review(body);
    if (a === 'sets') return params.b ? setView(body, params.b) : sets(body, me);
    if (a === 'dashboard') return dashboard(body);
    if (a === 'admin') return admin(body);
    body.append(empty('x', t('Not found'), ''));
  } catch (e) { body.replaceChildren(empty('x', t('That did not load'), e.message)); }
}

function homeView(root, d) {
  const q = input({ type: 'search', placeholder: t('Search titles, references, keywords and the words inside files'), style: 'flex:1;min-width:220px' });
  const doSearch = () => { sessionStorage.setItem('arch_q', q.value); go('search'); };
  q.addEventListener('keydown', (e) => { if (e.key === 'Enter') doSearch(); });
  const pillars = ent(d.pillars).map(([n, name]) => {
    const cols = d.collections.filter((c) => c.pillar === Number(n));
    return h('details', { class: 'panel', style: 'padding:10px 14px' }, h('summary', { style: 'cursor:pointer;font-weight:700' }, tf('Pillar {1}: {2}', n, t(name)), h('span', { class: 'faint', style: 'font-weight:400', text: ' · ' + fmt(cols.reduce((s, c) => s + (d.counts[c.code] || 0), 0)) })),
      h('div', { class: 'list', style: 'margin-top:8px' }, cols.map((c) => h('a', { href: '#/archive/c/' + c.code, style: 'display:flex;gap:10px;text-decoration:none;color:inherit' },
        h('div', { class: 'grow' }, h('b', { text: c.code + ' · ' + c.name }), h('small', { class: 'muted', style: 'display:block', text: c.description })), h('span', { class: 'tag', text: fmt(d.counts[c.code] || 0) })))));
  });
  root.append(
    card(t('Central Digital Archive'), tf('{1} · {2}', t(d.me.department_name || 'No department'), t(d.me.is_management ? 'Management' : d.me.is_head ? 'Head of department' : 'Staff')),
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, q, btn('Search', doSearch), btn('File a record', () => go('new'), 'btn btn--quiet btn--s'))),
    d.pending ? card(t('Waiting for your review'), '', h('a', { class: 'btn btn--s', href: '#/archive/review', text: tf('{1} records to review', d.pending) })) : '',
    d.mine.length ? card(t('My drafts and records in review'), '', recList(d.mine, '')) : '',
    card(t('The seven pillars'), t('30 collections. Open one to see its records.'), h('div', { style: 'display:grid;gap:8px' }, pillars)),
    card(t('Recently added'), '', recList(d.recent, 'Nothing filed yet.')),
    d.department.length ? card(t('My department'), '', recList(d.department, '')) : '',
    d.saved.length ? card(t('Saved'), '', recList(d.saved, '')) : '',
    d.templates.length ? card(t('Approved templates'), '', recList(d.templates, '')) : '',
    d.history.length ? card(t('From our history'), '', recList(d.history, '')) : '');
}

async function search(root, preset) {
  const f = { q: sessionStorage.getItem('arch_q') || '', ...preset }; sessionStorage.removeItem('arch_q');
  const q = input({ type: 'search', value: f.q, placeholder: t('Words, a reference or a name'), style: 'flex:1;min-width:200px' });
  const pick = (k, opts) => sel([['', t('Any')], ...opts], f[k], { onchange: (e) => { f[k] = e.target.value; load(); } });
  const yf = input({ type: 'number', placeholder: t('From year'), value: f.year_from || '', style: 'width:110px' }), yt = input({ type: 'number', placeholder: t('To year'), value: f.year_to || '', style: 'width:110px' });
  const out = h('div'), more = h('div');
  const filters = h('div', { style: 'display:grid;gap:8px;grid-template-columns:repeat(auto-fill,minmax(180px,1fr))' },
    field(t('Collection'), pick('collection', L.collections.map((c) => [c.code, c.code + ' · ' + c.name]))), field(t('Pillar'), pick('pillar', ent(L.pillars))),
    field(t('Record type'), pick('type', ent(L.types))), field(t('Department'), pick('department', ent(L.departments))), field(t('Programme'), pick('programme', ent(L.programmes))),
    field(t('Network'), pick('network', [['WGMN', 'WGMN'], ['WNNN', 'WNNN']])), field(t('Status'), pick('status', ent(L.statuses))),
    field(t('Years'), h('div', { style: 'display:flex;gap:6px' }, yf, yt)),
    field(t('Show'), sel([['', t('Everything I may open')], ['saved', t('Saved')], ['mine', t('Filed by me')]], f.saved ? 'saved' : f.mine ? 'mine' : '', { onchange: (e) => { f.saved = e.target.value === 'saved' ? '1' : ''; f.mine = e.target.value === 'mine' ? '1' : ''; load(); } })));
  let page = 0;
  async function load(add = false) {
    f.q = q.value.trim(); f.year_from = yf.value; f.year_to = yt.value; if (!add) page = 0;
    const qs = new URLSearchParams(Object.entries({ ...f, page }).filter(([, v]) => v !== '' && v != null)).toString();
    if (!add) out.replaceChildren(sk.rows(4));
    try { const d = await api('/archive/records?' + qs);
      const list = recList(d.items, 'No records match. Try fewer words or clear a filter.');
      if (add) out.append(list); else out.replaceChildren(h('p', { class: 'muted', text: tf('{1} records', fmt(d.total)) }), list);
      more.replaceChildren((page + 1) * 50 < d.total ? btn('Show more', () => { page++; load(true); }, 'btn btn--quiet btn--s') : '');
    } catch (e) { out.replaceChildren(empty('x', t('Search did not work'), e.message)); }
  }
  q.addEventListener('keydown', (e) => { if (e.key === 'Enter') load(); }); [yf, yt].forEach((x) => x.addEventListener('change', () => load()));
  root.append(card(preset.collection ? colName(preset.collection) : t('Search the archive'), preset.collection ? (L.collections.find((c) => c.code === preset.collection)?.description || '') : t('Only records you are allowed to open are ever listed.'),
    h('div', { style: 'display:grid;gap:10px' }, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, q, btn('Search', () => load())), h('details', {}, h('summary', { style: 'cursor:pointer', text: t('Filters') }), filters))),
    card(t('Results'), '', h('div', {}, out, more)));
  load();
}

/* The metadata form, used to file a record and to correct a draft. */
function metaForm(r, me) {
  r = r || { department: me.department, classification: 'department', retention: 'permanent', language: 'en', year: new Date().getFullYear(), verified: true };
  const v = {}; const F = (k, label, node, hint) => { v[k] = node; return field(t(label), node, hint ? t(hint) : undefined); };
  const subSel = h('select', { class: 'input' });
  const fillSubs = (code) => { subSel.replaceChildren(h('option', { value: '', text: t('None') }), ...L.subcollections.filter((s) => s.collection === code).map((s) => h('option', { value: s.id, text: s.name, selected: s.id === r.subcollection_id }))); };
  const col = sel([['', t('Choose…')], ...L.collections.map((c) => [c.code, c.code + ' · ' + c.name])], r.collection, { onchange: (e) => fillSubs(e.target.value) }); fillSubs(r.collection);
  const grid = h('div', { style: 'display:grid;gap:10px;align-items:start;grid-template-columns:repeat(auto-fill,minmax(220px,1fr))' },
    F('title', 'Title', input({ value: r.title || '', required: true })), F('collection', 'Collection', col), F('subcollection_id', 'Subcollection', subSel),
    F('record_type', 'Record type', sel([['', t('Choose…')], ...ent(L.types)], r.record_type)), F('department', 'Owning department', sel(ent(L.departments), r.department)),
    F('classification', 'Who may open it', sel(ent(L.classes).filter(([k]) => k !== 'public'), r.classification), 'Department: your department and management. Restricted: the named people and specialist heads.'),
    F('specialist', 'Specialist area', sel([['', t('None (or the collection default)')], ...ent(L.specialist)], r.specialist), 'Finance, HR, legal and safeguarding records open only for people with that permission.'),
    F('network', 'Network', sel([['', t('Both or neither')], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], r.network)), F('programme', 'Programme', sel([['', t('None')], ...ent(L.programmes)], r.programme)),
    F('edition', 'Edition or event', input({ value: r.edition || '' })), F('year', 'Year', input({ type: 'number', value: r.year || '' })), F('activity_date', 'Date of the activity', input({ type: 'date', value: r.activity_date || '' })),
    F('country_code', 'Country code', input({ value: r.country_code || '', maxlength: 2, placeholder: 'NG' })), F('area', 'State, city or area', input({ value: r.area || '' })),
    F('keywords', 'Keywords', input({ value: r.keywords || '' })), F('source', 'Source', input({ value: r.source || '', placeholder: t('Where this came from') })),
    F('rights', 'Rights and consent', input({ value: r.rights || '', placeholder: t('e.g. photo consent on file') })), F('retention', 'Keep for', sel(ent(L.retention), r.retention)),
    F('language', 'Language', input({ value: r.language || 'en', maxlength: 5 })),
    F('verified', 'Checked', sel([['1', t('Yes, I checked it is complete and correct')], ['0', t('Not yet verified')]], r.verified ? '1' : '0')));
  const desc = h('textarea', { class: 'input', rows: 3, text: r.description || '' }); v.description = desc;
  const bodyT = h('textarea', { class: 'input', rows: 5, text: r.body || '', placeholder: t('Optional: the text of the record, for example minutes or a decision') }); v.body = bodyT;
  const node = h('div', { style: 'display:grid;gap:10px' }, grid, field(t('Description'), desc), field(t('Text'), bodyT));
  const read = () => { const o = {}; for (const [k, n] of Object.entries(v)) o[k] = n.value; o.subcollection_id = Number(o.subcollection_id) || null; o.year = Number(o.year) || null; o.verified = o.verified === '1'; return o; };
  return { node, read };
}

function fileForm(root, me) {
  const m = metaForm(null, me); let file = null;
  const state = h('small', { class: 'faint', 'aria-live': 'polite' });
  const pick = h('input', { type: 'file', accept: '.pdf,.doc,.docx,.xlsx,.pptx,.csv,.txt,.jpg,.jpeg,.png,.mp4,.webm,.mp3,.m4a,.ogg,.wav,image/*,video/mp4,audio/*' });
  pick.addEventListener('change', async () => {
    const f = pick.files[0]; if (!f) return; if (f.size > 15 * 1048576) { toast(t('That file is too large'), t('The limit is 15 MB for now. A longer video needs large-media storage, which is a decision still open.'), 'bad'); pick.value = ''; return; }
    state.textContent = tf('Uploading {1}…', f.name);
    try { const r = await api('/files', { name: f.name, data: await packFile(f, (p) => { state.textContent = tf('Uploading {1}… {2}%', f.name, p); }), purpose: 'room' }); file = r.file; state.textContent = tf('{1} uploaded ({2})', f.name, kb(f.size));
      const title = m.node.querySelector('input'); if (!title.value) title.value = f.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' '); }
    catch (e) { state.textContent = ''; toast(t('Not uploaded'), e.message, 'bad'); }
  });
  const save = async (submit, dup = false) => {
    const b = { ...m.read(), file_id: file?.id, submit, allow_duplicate: dup };
    try { const r = await api('/archive/records', b); toast(t(submit ? 'Filed and sent for review' : 'Saved as a draft'), r.ref, 'ok'); go('r/' + r.id); }
    catch (e) { if (e.code === 'duplicate' && confirm(e.message + '\n\n' + t('File it anyway as a separate record?'))) return save(submit, true); toast(t('Not filed'), e.message, 'bad'); }
  };
  root.append(card(t('File a record'), t('Upload the file, then describe it. A reference number is given when it is saved. It becomes the institution\'s evidence only after its department head or management approves it.'),
    h('div', { style: 'display:grid;gap:14px' }, field(t('File'), h('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap' }, pick, state), t('PDF, Word, Excel, PowerPoint, CSV, text, pictures, audio and video up to 15 MB. Or leave it empty and write the text below.')),
      m.node, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, btn('Send for review', () => save(true)), btn('Save as draft', () => save(false), 'btn btn--quiet btn--s')))));
}

function preview(f) {
  if (!f) return null; const m = f.mime || '';
  if (m === 'application/pdf') return h('iframe', { src: f.url, title: f.name, style: 'width:100%;height:520px;border:1px solid var(--line);border-radius:10px', loading: 'lazy' });
  if (m.startsWith('image/')) return h('img', { src: f.url, alt: f.name, style: 'max-width:100%;border-radius:10px' });
  if (m.startsWith('video/')) return h('video', { src: f.url, controls: true, preload: 'metadata', style: 'max-width:100%;border-radius:10px' });
  if (m.startsWith('audio/')) return h('audio', { src: f.url, controls: true, preload: 'metadata', style: 'width:100%' });
  return h('p', { class: 'muted', text: t('This kind of file opens after you download it.') });
}

async function record(root, id, me) {
  const d = await api('/archive/records/' + id); const r = d.record; const reload = () => { root.replaceChildren(sk.rows(4)); record(root, id, me); };
  if (d.restricted) { root.append(card(r.ref, r.title, h('p', { class: 'muted', text: t('You administer the archive, so you can see this entry in the register. Its content opens only for the people its access rules allow.') }))); return; }
  const cur = d.versions.find((v) => v.status === 'approved') || d.versions[0]; const file = cur?.file;
  const kv = [['Reference', r.ref], ['Collection', colName(r.collection)], ['Subcollection', r.subcollection], ['Record type', L.types[r.record_type]], ['Department', L.departments[r.department]], ['Network', r.network], ['Programme', L.programmes[r.programme]],
    ['Edition or event', r.edition], ['Year', r.year], ['Date of the activity', r.activity_date && fmtDate(r.activity_date)], ['Country', r.country_code], ['Area', r.area], ['Who may open it', L.classes[r.classification]], ['Specialist area', L.specialist[r.specialist]],
    ['Keywords', r.keywords], ['Source', r.source], ['Rights and consent', r.rights], ['Keep for', L.retention[r.retention]], ['Owner', r.owner], ['Filed by', r.creator], ['Approved', r.approved_at && fmtDate(r.approved_at) + (r.approved_by ? ' · ' + r.approved_by : '')],
    ['Checked', r.verified ? t('Yes') : t('Not yet verified')], ['Legal hold', r.legal_hold ? t('Yes') : '']].filter(([, x]) => x !== undefined && x !== null && x !== '');
  const acts = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' });
  const call = (path, b, ok) => api('/archive/records/' + id + path, b || {}).then(() => { if (ok) toast(t(ok), '', 'ok'); reload(); }).catch(fail('That did not work'));
  if (file) acts.append(h('a', { class: 'btn btn--s', href: file.url + '?dl=1', download: file.name }, icon('download', 16), t('Download')));
  acts.append(btn(d.saved ? 'Saved' : 'Save', () => call('/save', { on: !d.saved }), 'btn btn--quiet btn--s'));
  if (d.can.submit) acts.append(btn('Send for review', () => call('/submit', {}, 'Sent for review')));
  if (d.can.submit_version) acts.append(btn(tf('Send version {1} for review', d.pending_version.version), () => call('/submit', {}, 'Sent for review')));
  const extra = h('div');
  if (d.can.review) {
    const c = h('textarea', { class: 'input', rows: 2, placeholder: t('A note. Needed when you return it.') });
    extra.append(card(t('Your review'), d.pending_version ? tf('Version {1} is waiting.', d.pending_version.version) : t('This record is waiting for your decision.'), h('div', { style: 'display:grid;gap:8px' }, c,
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, btn('Approve', () => call('/review', { outcome: 'approved', comment: c.value }, 'Approved')), btn('Return for correction', () => call('/review', { outcome: 'returned', comment: c.value }, 'Returned'), 'btn btn--ghost btn--s')))));
  }
  if (d.can.edit) { const m = metaForm(r, me); extra.append(h('details', { class: 'card', style: 'padding:14px' }, h('summary', { style: 'cursor:pointer;font-weight:700', text: t('Correct the details') }), h('div', { style: 'display:grid;gap:10px;margin-top:10px' }, m.node, btn('Save the changes', () => api('/archive/records/' + id + '/edit', m.read()).then(() => { toast(t('Saved'), '', 'ok'); reload(); }).catch(fail('Not saved')))))); }
  if (d.can.version || d.can.edit) {
    const pick = h('input', { type: 'file' }), notes = input({ placeholder: t('What changed') }), st = h('small', { class: 'faint' });
    extra.append(h('details', { class: 'card', style: 'padding:14px' }, h('summary', { style: 'cursor:pointer;font-weight:700', text: t(d.can.edit ? 'Replace the file' : 'Add a new version') }),
      h('p', { class: 'muted', text: t(d.can.edit ? 'The draft gets the new file.' : 'The approved version stays exactly as it is. The new one goes through review and replaces it only when approved.') }),
      h('div', { style: 'display:grid;gap:8px' }, pick, notes, st, btn('Upload', async () => { const f = pick.files[0]; if (!f) return toast(t('Choose the file'), '', 'bad'); st.textContent = t('Uploading…');
        try { const up = await api('/files', { name: f.name, data: await packFile(f), purpose: 'room' }); await api('/archive/records/' + id + '/versions', { file_id: up.file.id, notes: notes.value }); toast(t('Uploaded'), '', 'ok'); reload(); } catch (e) { st.textContent = ''; toast(t('Not uploaded'), e.message, 'bad'); } }))));
  }
  if (d.can.link) {
    const tp = sel([['record', t('Another record (reference)')], ['meeting', t('A meeting (number)')], ['task', t('A task (number)')]], 'record'), tg = input({ placeholder: 'WODDI-…' }), rel = input({ placeholder: t('How it relates, e.g. supports'), value: 'related' });
    extra.append(h('details', { class: 'card', style: 'padding:14px' }, h('summary', { style: 'cursor:pointer;font-weight:700', text: t('Link to another record, meeting or task') }), h('div', { style: 'display:grid;gap:8px;margin-top:8px' }, tp, tg, rel, btn('Link', () => call('/links', { type: tp.value, target: tg.value, relation: rel.value }, 'Linked')))));
  }
  if (d.can.people) {
    const box = h('div', { style: 'display:grid;gap:8px' }); extra.append(h('details', { class: 'card', style: 'padding:14px' }, h('summary', { style: 'cursor:pointer;font-weight:700', text: t('People named on this record') }), box));
    api('/archive/staff').then((s) => { const p = sel([['', t('Choose a staff member')], ...s.items.map((x) => [x.id, x.name + (x.designation ? ' · ' + x.designation : '')])], '');
      box.append(h('p', { class: 'muted', text: t('For a restricted record, these are the only people beyond its makers who may open it.') }), d.people.length ? h('div', { class: 'list' }, d.people.map((x) => h('div', {}, h('span', { class: 'grow', text: x.name }), btn('Remove', () => call('/people', { user_id: x.id, remove: true }), 'btn btn--ghost btn--s')))) : '',
        h('div', { style: 'display:flex;gap:8px' }, p, btn('Add', () => call('/people', { user_id: Number(p.value) }, 'Added')))); }).catch(() => {});
  }
  if (d.can.hold) acts.append(btn(r.legal_hold ? 'Lift legal hold' : 'Place legal hold', () => call('/hold', { on: !r.legal_hold }), 'btn btn--ghost btn--s'));
  if (d.can.retire) acts.append(btn('Retire', () => { const why = prompt(t('Why is it being retired? Name the approved retention rule or the decision.')); if (why) call('/retire', { reason: why }, 'Retired'); }, 'btn btn--ghost btn--s'));
  if (d.can.delete) acts.append(confirmBtn('Delete this draft', () => api('/archive/records/' + id + '/delete', { confirm: true }).then(() => { toast(t('Draft deleted'), '', 'ok'); go(''); }).catch(fail('Not deleted'))));
  root.append(
    card(r.title, '', h('div', { style: 'display:grid;gap:12px' }, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, stTag(r.status), r.network ? h('span', { class: 'tag tag--' + r.network.toLowerCase(), text: r.network }) : '', h('span', { class: 'faint', text: r.ref })),
      r.description ? h('p', { text: r.description }) : '', r.retired_reason ? h('p', { class: 'muted', text: t('Retired') + ': ' + r.retired_reason }) : '', acts)),
    file ? card(t('The file'), file.name + ' · ' + kb(file.size) + ' · ' + tf('version {1}', cur.version), preview(file)) : '',
    r.body ? card(t('Text'), '', h('div', { style: 'white-space:pre-wrap', text: r.body })) : '',
    extra,
    card(t('Details'), '', h('div', { class: 'kv' }, kv.map(([k, x]) => h('div', {}, h('span', { text: t(k) }), h('b', { style: 'overflow-wrap:anywhere', text: String(x) }))))),
    card(t('Versions'), t('An approved version is never changed.'), h('div', { class: 'list list--wrap' }, d.versions.map((v) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: tf('Version {1}', v.version) }), h('small', { class: 'muted', style: 'display:block', text: [v.notes, v.by, v.created_at && ago(v.created_at)].filter(Boolean).join(' · ') })),
      stTag(v.status), v.file ? h('a', { class: 'btn btn--ghost btn--s', href: v.file.url + '?dl=1', download: v.file.name, text: t('Download') }) : '')))),
    d.links.length ? card(t('Linked'), '', h('div', { class: 'list' }, d.links.map((l) => h('div', {}, l.url ? h('a', { class: 'grow', href: l.url, target: l.type === 'file' ? '_blank' : null, text: l.label }) : h('span', { class: 'grow', text: l.label }), h('span', { class: 'tag', text: l.relation }))))) : '',
    d.reviews.length ? card(t('Review history'), '', h('div', { class: 'list' }, d.reviews.map((x) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: t({ submitted: 'Sent for review', approved: 'Approved', returned: 'Returned for correction', retired: 'Retired' }[x.outcome] || x.outcome) + ' · ' + x.who }), x.comment ? h('small', { class: 'muted', style: 'display:block', text: x.comment }) : ''), h('small', { class: 'faint', text: ago(x.created_at) }))))) : '');
}

async function review(root) {
  const d = await api('/archive/review');
  root.append(card(t('Waiting for your review'), t('Records and new versions from your department (management: every department), never your own.'),
    d.items.length ? h('div', { class: 'list list--wrap' }, d.items.map((r) => h('div', {}, recRow(r), h('small', { class: 'faint', text: tf('Version {1}', r.pending_version) + ' · ' + ago(r.sent) })))) : empty('check', t('Nothing waiting'), '')));
}

async function sets(root, me) {
  const d = await api('/archive/sets'); const can = me.is_head || me.is_management || me.is_admin;
  const list = d.items.length ? h('div', { class: 'list list--wrap' }, d.items.map((s) => h('a', { href: '#/archive/sets/' + s.id, style: 'display:flex;gap:10px;flex-wrap:wrap;text-decoration:none;color:inherit' },
    h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { text: s.name }), h('small', { class: 'muted', style: 'display:block', text: [s.template_name, s.department_name, s.owner, s.due_on && tf('due {1}', fmtDate(s.due_on))].filter(Boolean).join(' · ') })),
    s.overdue ? h('span', { class: 'tag tag--bad', text: t('Overdue') }) : '', h('span', { class: 'tag tag--ok', text: s.completeness === null ? '–' : s.completeness + '%' })))) : empty('tasks', t('No evidence sets yet'), '');
  root.append(card(t('Evidence sets'), t('A set lists the records an activity must leave behind. Completeness counts only items a head or management has verified against an approved record.'), list));
  if (can) {
    const nm = input({ placeholder: t('e.g. WIWS 2027 RISE, Abuja') }), tp = sel(ent(L.templates), 'programme'), dp = sel(ent(L.departments), me.department), pg = sel([['', t('None')], ...ent(L.programmes)], ''), yr = input({ type: 'number', value: new Date().getFullYear() }), due = input({ type: 'date' });
    root.append(card(t('Open an evidence set'), '', h('div', { style: 'display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(200px,1fr))' }, field(t('Name'), nm), field(t('Template'), tp), field(t('Department'), dp), field(t('Programme'), pg), field(t('Year'), yr), field(t('Due by'), due),
      h('div', { style: 'align-self:end' }, btn('Open the set', () => api('/archive/sets', { name: nm.value, template: tp.value, department: dp.value, programme: pg.value, year: Number(yr.value) || null, due_on: due.value }).then((r) => go('sets/' + r.id)).catch(fail('Not opened')))))));
  }
}

async function setView(root, id) {
  const d = await api('/archive/sets/' + id); const s = d.set; const reload = () => { root.replaceChildren(sk.rows(4)); setView(root, id); };
  const act = (qid, b) => api(`/archive/sets/${id}/items/${qid}`, b).then(reload).catch(fail('That did not work'));
  const ST = { missing: ['Missing', 'tag--bad'], submitted: ['Linked, to verify', 'tag--warn'], verified: ['Verified', 'tag--ok'], na: ['Not applicable', ''] };
  root.append(card(s.name, [s.template_name, s.department_name, s.owner, s.due_on && tf('due {1}', fmtDate(s.due_on))].filter(Boolean).join(' · '),
    h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;align-items:center' }, h('b', { style: 'font-size:1.6em', text: s.completeness === null ? '–' : s.completeness + '%' }), h('span', { class: 'muted', text: tf('{1} of {2} verified', s.counts.verified || 0, s.applicable) }), s.overdue ? h('span', { class: 'tag tag--bad', text: t('Overdue') }) : '')),
    card(t('Required records'), '', h('div', { class: 'list list--wrap' }, d.items.map((q) => {
      const ref = input({ placeholder: 'WODDI-…', style: 'width:200px' });
      return h('div', { style: 'flex-wrap:wrap' }, h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { text: q.seq + '. ' + q.title }), h('small', { class: 'muted', style: 'display:block', text: colName(q.collection) }),
        q.record ? h('a', { href: '#/archive/r/' + q.record.id, style: 'display:block', text: q.record.ref + ' · ' + q.record.title }) : '', q.justification ? h('small', { class: 'muted', style: 'display:block', text: q.justification }) : '',
        q.verified_by ? h('small', { class: 'faint', style: 'display:block', text: tf('Checked by {1}', q.verified_by) + ' · ' + fmtDate(q.verified_at) }) : ''),
        h('span', { class: 'tag ' + ST[q.status][1], text: t(ST[q.status][0]) }),
        q.status !== 'verified' && q.status !== 'na' ? h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap' }, ref, btn('Link', () => act(q.id, { action: 'link', record: ref.value }), 'btn btn--quiet btn--s')) : '',
        d.can_verify && q.status === 'submitted' ? btn('Verify', () => act(q.id, { action: 'verify' })) : '',
        d.can_verify && q.status !== 'na' && q.status !== 'verified' ? btn('Not applicable', () => { const why = prompt(t('Why does this item not apply? The reason is kept.')); if (why) act(q.id, { action: 'na', justification: why }); }, 'btn btn--ghost btn--s') : '',
        d.can_verify && (q.status === 'verified' || q.status === 'na') ? btn('Reopen', () => act(q.id, { action: 'reopen' }), 'btn btn--ghost btn--s') : '');
    }))));
}

async function dashboard(root) {
  const d = await api('/archive/dashboard');
  const tile = (n, l) => h('div', { class: 'panel', style: 'padding:12px' }, h('b', { style: 'font-size:1.6em;display:block', text: n === null || n === undefined ? '–' : String(n) }), h('small', { class: 'muted', text: t(l) }));
  const bar = (pct) => h('div', { style: 'height:8px;background:var(--line);border-radius:6px;overflow:hidden;min-width:120px;flex:1' }, h('div', { style: `height:100%;width:${pct || 0}%;background:var(--brand,#D4006A)` }));
  root.append(
    card(t('Archive dashboard'), t(d.scope === 'management' ? 'Across WODDI, for what you may open.' : 'For your department and what you may open.'), h('div', { style: 'display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(150px,1fr))' },
      tile(d.requirements.completeness === null ? null : d.requirements.completeness + '%', 'Verified completeness'), tile(fmt(d.total), 'Records'), tile(fmt(d.by_status.approved || 0), 'Approved'), tile(fmt(d.pending_reviews), 'Waiting for my review'),
      tile(fmt(d.requirements.missing), 'Required records missing'), tile(fmt(d.overdue.length), 'Overdue evidence sets'), tile(fmt(d.unverified), 'Not yet verified'), tile(d.subcollection_share === null ? null : d.subcollection_share + '%', 'Filed to a subcollection'))),
    d.departments_completeness.length ? card(t('Completeness by department'), t('Verified items against what applies, in open evidence sets.'), h('div', { class: 'list' }, d.departments_completeness.map((x) => h('div', { style: 'gap:10px' }, h('span', { style: 'min-width:180px', text: t(x.name) }), bar(x.completeness), h('b', { text: x.completeness === null ? '–' : x.completeness + '%' }))))) : '',
    card(t('Records by department'), '', d.by_department.length ? h('div', { class: 'list' }, d.by_department.map((x) => h('div', {}, h('span', { class: 'grow', text: t(x.name) }), h('small', { class: 'muted', text: tf('{1} approved · {2} in review', x.approved, x.review) }), h('b', { text: fmt(x.n) })))) : empty('book', t('Nothing filed yet'), '')),
    card(t('Records by pillar'), '', h('div', { class: 'list' }, d.by_pillar.map((x) => h('div', {}, h('span', { class: 'grow', text: x.pillar + '. ' + t(x.name) }), h('b', { text: fmt(x.n) }))))),
    d.overdue.length ? card(t('Overdue evidence'), '', h('div', { class: 'list' }, d.overdue.map((s) => h('a', { href: '#/archive/sets/' + s.id }, h('span', { class: 'grow', text: s.name }), h('small', { class: 'muted', text: s.owner + ' · ' + fmtDate(s.due_on) }))))) : '');
}

async function admin(root) {
  const d = await api('/archive/admin'); const reload = () => { root.replaceChildren(sk.rows(4)); admin(root); };
  const staff = h('div', { class: 'list list--wrap' }, d.staff.map((p) => {
    const ac = p.access || {}; const dp = sel([['', t('No access')], ...ent(L.departments)], ac.department || '');
    const ck = (label, on, dis) => { const c = h('input', { type: 'checkbox', checked: !!on, disabled: !!dis }); return [c, h('label', { style: 'display:flex;gap:4px;align-items:center;font-size:.9em' }, c, t(label))]; };
    const [head, hl] = ck('Head', ac.is_head, !d.is_super), [mg, ml] = ck('Management', ac.is_management, !d.is_super), [ad, al] = ck('Archive admin', ac.is_admin, !d.is_super);
    const specs = ent(L.specialist).map(([k, l]) => { const [c, lab] = ck(l, (ac.specialists || []).includes(k), !d.is_super); c.dataset.k = k; return [c, lab]; });
    const save = () => dp.value === '' ? api('/archive/admin/access', { user_id: p.id, revoke: true }).then(reload).catch(fail('Not saved'))
      : api('/archive/admin/access', { user_id: p.id, department: dp.value, is_head: head.checked, is_management: mg.checked, is_admin: ad.checked, specialists: specs.filter(([c]) => c.checked).map(([c]) => c.dataset.k) }).then(() => { toast(t('Access saved'), p.name, 'ok'); reload(); }).catch(fail('Not saved'));
    return h('div', { style: 'flex-wrap:wrap;gap:8px' }, h('div', { style: 'min-width:200px;flex:1' }, h('b', { text: p.name }), h('small', { class: 'muted', style: 'display:block', text: [p.designation, p.role === 'super_admin' ? t('Super administrator') : ''].filter(Boolean).join(' · ') })),
      dp, hl, ml, al, ...specs.map(([, l]) => l), btn('Save', save, 'btn btn--quiet btn--s'));
  }));
  const sc = sel(L.collections.map((c) => [c.code, c.code + ' · ' + c.name]), '01'), sn = input({ placeholder: t('Subcollection name') });
  root.append(
    card(t('Who can use the archive'), t(d.is_super ? 'Everyone starts with no access. Choose a department to give access; head, management, specialist areas and administration are your decision as super administrator.' : 'You can place staff in departments. A super administrator gives head, management, specialist and administration rights.'), staff),
    card(t('Add a subcollection'), '', h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, sc, sn, btn('Add', () => api('/archive/admin/subcollections', { collection: sc.value, name: sn.value }).then(() => { toast(t('Added'), '', 'ok'); sn.value = ''; }).catch(fail('Not added'))))),
    card(t('Register'), tf('{1} records · {2} retired · {3} under legal hold', d.counts.records, d.counts.retired, d.counts.held), h('div', { class: 'list' }, d.register.slice(0, 60).map((r) => h('div', {}, h('span', { class: 'grow', text: r.ref + ' · ' + r.title }), stTag(r.status))))),
    card(t('Audit trail'), t('Every view, download, search, change and decision.'), h('div', { class: 'list' }, d.audit.map((x) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: (x.who || '?') + ' · ' + x.action.replace(/_/g, ' ') }), h('small', { class: 'muted', style: 'display:block', text: [x.ref, x.detail].filter(Boolean).join(' · ') })), h('small', { class: 'faint', text: ago(x.created_at) }))))),
    d.captures.length ? card(t('Captured from WDOS'), '', h('div', { class: 'list' }, d.captures.map((x) => h('div', {}, h('span', { class: 'grow', text: x.action + ' · ' + (x.detail || '') }), h('small', { class: 'faint', text: ago(x.created_at) }))))) : '');
}
