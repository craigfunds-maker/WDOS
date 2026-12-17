/* v109.111: files on messages to the networks. Leaders read Word documents, PDFs, pictures, audio and video inside WDOS;
 * HQ attaches them (each for everyone, or as one language's copy) and sees who has seen the message, opened and finished each file. */
import { h, icon, toast, fmt, docReader, LANG_NAMES } from './ui.js';
import { api } from './api.js';
import { packFile, kb } from './files.js';

const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
const tr = (s) => (globalThis.tr ? globalThis.tr(s) : s);
const tf = (s, ...a) => (globalThis.tf ? globalThis.tf(s, ...a) : s);
const kindOf = (m) => m === DOCX ? 'doc' : m === 'application/pdf' ? 'pdf' : /^image\//.test(m) ? 'img' : /^audio\//.test(m) ? 'audio' : /^video\//.test(m) ? 'video' : 'file';
const LABEL = { doc: 'Read', pdf: 'Read', img: 'View', audio: 'Listen', video: 'Watch', file: 'Download' };
const ICON = { doc: 'book', pdf: 'book', img: 'camera', audio: 'mic', video: 'play', file: 'link' };
export const COPY_LANGS = [['', 'Everyone'], ['en', 'English copy'], ['fr', 'French copy'], ['pt', 'Portuguese copy'], ['ar', 'Arabic copy'], ['sw', 'Swahili copy']];

/** The files of one message, with a reader that opens under them. autoOpen opens the first document (she came from a notification). */
export function annFiles(a, hq, autoOpen) {
  const files = a.files || []; if (!files.length) return null;
  const reader = h('div'); const url = (f) => `/api/announcements/${a.id}/files/${f.id}`;
  const open = (f) => {
    const k = kindOf(f.mime); const close = h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => reader.replaceChildren() }, tr('Close'));
    if (k === 'file') { window.open(url(f) + '?dl=1', '_blank', 'noopener'); return; }
    let view;
    if (k === 'doc') view = docReader(url(f), () => { if (!hq) api(`/announcements/${a.id}/files/${f.id}/end`, {}).catch(() => {}); }, f.name.replace(/\.docx$/i, ''));
    else if (k === 'pdf') view = h('div', { class: 'docwrap' }, h('div', { class: 'doc__bar' }, h('b', { text: f.name }), h('a', { class: 'btn btn--ghost btn--s', href: url(f), target: '_blank', rel: 'noopener', text: tr('Open in a new tab') })),
      h('iframe', { src: url(f), title: f.name, style: 'width:100%;height:70vh;border:0;border-radius:10px;background:#fff' }));
    else if (k === 'img') view = h('img', { src: url(f), alt: f.name, style: 'max-width:100%;border-radius:10px' });
    else view = h(k, { src: url(f), controls: true, preload: 'metadata', style: 'width:100%;max-height:70vh', ...(k === 'audio' ? {} : { playsinline: true }) });
    reader.replaceChildren(h('div', { style: 'display:grid;gap:10px' }, view, h('div', {}, close)));
    reader.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  };
  const rows = files.map((f) => { const k = kindOf(f.mime);
    return h('div', { class: 'annfile' }, h('span', { class: 'annfile__ic' }, icon(ICON[k], 18)),
      h('div', { class: 'grow' }, h('b', { text: f.name }), h('small', { class: 'faint', text: [hq ? (f.lang ? (LANG_NAMES[f.lang] || f.lang) : tr('For everyone')) : '', kb(f.size)].filter(Boolean).join(' · ') })),
      h('button', { class: 'btn btn--s', type: 'button', onclick: () => open(f) }, tr(LABEL[k])),
      k !== 'file' ? h('a', { class: 'btn btn--ghost btn--s', href: url(f) + '?dl=1', download: f.name, 'aria-label': tr('Download') + ' ' + f.name, text: tr('Download') }) : null); });
  if (autoOpen) { const first = files.find((f) => kindOf(f.mime) === 'doc') || files.find((f) => kindOf(f.mime) !== 'file'); if (first) setTimeout(() => open(first), 300); }
  return h('div', { class: 'annfiles' }, h('small', { class: 'annfiles__head', text: files.length === 1 ? tr('Attached document') : tf('{1} attached files', files.length) }), ...rows, reader);
}

/** HQ: the files chosen for the message being written. get() gives [{id, lang}] for sending; clear() empties it. */
export function attachBox() {
  const list = h('div', { style: 'display:grid;gap:8px' }); const chosen = []; const status = h('small', { class: 'faint' });
  const guess = (n) => /\(fr\)|proc[eè]s|fran[cç]ais|_fr\b|-fr\b/i.test(n) ? 'fr' : /\(pt\)|portugu/i.test(n) ? 'pt' : /\(ar\)|arab/i.test(n) ? 'ar' : /\(sw\)|swahili/i.test(n) ? 'sw' : '';
  const paint = () => list.replaceChildren(...chosen.map((c, i) => h('div', { class: 'annfile' }, h('span', { class: 'annfile__ic' }, icon(ICON[kindOf(c.mime)], 18)),
    h('div', { class: 'grow' }, h('b', { text: c.name }), h('small', { class: 'faint', text: kb(c.size) })),
    (() => { const s = h('select', { class: 'input', style: 'max-width:170px', 'aria-label': tr('Who receives this file') }, COPY_LANGS.map(([v, l]) => h('option', { value: v, text: tr(l) }))); s.value = c.lang; s.onchange = () => { c.lang = s.value; }; return s; })(),
    h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { chosen.splice(i, 1); paint(); } }, tr('Remove')))));
  const input = h('input', { type: 'file', multiple: true, hidden: true, accept: '.docx,.pdf,.doc,.xlsx,.pptx,.ppt,.csv,.jpg,.jpeg,.png,.mp3,.m4a,.ogg,.wav,.mp4,.webm,image/*,audio/*,video/mp4,video/webm' });
  input.onchange = async () => {
    for (const file of [...input.files]) {
      status.textContent = tf('Uploading {1}…', file.name);
      try { const data = await packFile(file, (p) => { status.textContent = tf('Uploading {1}… {2}%', file.name, p); });
        const r = await api('/hq/announcements/files', { data, file_name: file.name }); chosen.push({ ...r.file, lang: guess(file.name) }); paint(); }
      catch (e) { toast(tr('Not attached'), file.name + ': ' + e.message, 'bad'); }
    }
    status.textContent = chosen.length ? tr('Choose who receives each file. A language copy goes to the leaders who use that language in WDOS or whose country speaks it.') : ''; input.value = '';
  };
  const box = h('div', { class: 'field' }, h('span', { text: tr('Attachments (optional)') }), list,
    h('div', {}, h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => input.click() }, icon('link', 16), ' ', tr('Attach documents, pictures, audio or video'))), input, status,
    h('small', { text: tr('Leaders get each file in its original form (PDF, Word, PowerPoint, MP4, MP3 and more) in their Leaders Document Repository. Files up to 40 MB.') }));
  return { node: box, get: () => chosen.map((c) => ({ id: c.id, lang: c.lang })), clear: () => { chosen.length = 0; paint(); status.textContent = ''; } };
}

/** HQ: who received it, who saw it, who opened and finished each file. */
export async function readersPanel(a) {
  const box = h('div', { class: 'panel', style: 'display:grid;gap:12px' }, h('p', { class: 'muted', text: tr('Loading…') }));
  let d; try { d = await api(`/hq/announcements/${a.id}/reads`); } catch (e) { box.replaceChildren(h('p', { class: 'err', text: e.message })); return box; }
  const s = d.summary; const pct = (n) => s.recipients ? Math.round(100 * n / s.recipients) + '%' : '0%';
  let filter = 'all'; const tbody = h('tbody');
  const when = (x) => x ? new Date(x.replace(' ', 'T') + 'Z').toLocaleString([], { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';
  const paint = () => {
    const ppl = d.people.filter((p) => filter === 'all' || (filter === 'unseen' && !p.seen_at) || (filter === 'unopened' && d.files.length && !p.files.some((f) => f.opened_at)) || (filter === 'finished' && p.files.some((f) => f.finished_at)));
    tbody.replaceChildren(...ppl.map((p) => h('tr', {}, h('td', { text: p.name }), h('td', { text: p.network }), h('td', { text: p.country || '' }), h('td', { text: (p.copies || []).map((l) => (LANG_NAMES[l] || l)).join(', ') || (LANG_NAMES[p.lang] || p.lang || '') }),
      h('td', { text: p.seen_at ? when(p.seen_at) : '—' }),
      h('td', {}, p.files.length ? p.files.map((f) => h('div', { style: 'white-space:nowrap' }, h('span', { class: 'tag ' + (f.finished_at ? 'tag--wnnn' : f.opened_at ? '' : 'tag--bad'), text: f.finished_at ? tr('Read to the end') : f.opened_at ? tr('Opened') : tr('Not opened') }), ' ', h('small', { class: 'faint', text: (f.lang ? (LANG_NAMES[f.lang] || f.lang) + ' · ' : '') + (f.opened_at ? when(f.opened_at) : '') }))) : '—'),
      h('td', { text: p.confirmed_at ? when(p.confirmed_at) : '' }))));
    if (!ppl.length) tbody.replaceChildren(h('tr', {}, h('td', { colspan: 7, class: 'muted', text: tr('Nobody in this view.') })));
  };
  const seg = h('div', { class: 'tagrow' }, [['all', 'Everyone'], ['unseen', 'Not seen yet'], ['unopened', 'Not opened the document'], ['finished', 'Read to the end']].map(([k, l]) =>
    h('button', { class: 'btn btn--s ' + (k === filter ? '' : 'btn--ghost'), type: 'button', onclick: (e) => { filter = k; seg.querySelectorAll('button').forEach((b) => b.classList.add('btn--ghost')); e.target.classList.remove('btn--ghost'); paint(); } }, tr(l))));
  paint();
  box.replaceChildren(
    h('div', { class: 'tagrow' }, h('span', { class: 'tag', text: tf('Sent to {1}', fmt(s.recipients)) }), h('span', { class: 'tag', text: tf('Seen by {1} ({2})', fmt(s.seen), pct(s.seen)) }),
      d.files.length ? h('span', { class: 'tag', text: tf('Opened by {1} ({2})', fmt(s.opened), pct(s.opened)) }) : null, d.files.length ? h('span', { class: 'tag tag--wnnn', text: tf('Read to the end by {1}', fmt(s.finished)) }) : null,
      h('span', { class: 'tag', text: tf('Confirmed by {1}', fmt(s.confirmed)) }), h('a', { class: 'btn btn--ghost btn--s', href: `/api/hq/announcements/${a.id}/reads.csv`, download: '' }, tr('Download the list'))),
    seg, h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ['Name', 'Network', 'Country', 'Copies', 'Seen', 'Documents', 'Confirmed'].map((x) => h('th', { text: tr(x) })))), tbody)));
  return box;
}
