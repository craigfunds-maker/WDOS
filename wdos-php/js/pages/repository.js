/* v109.120 (Azeez, 17 Dec 2026): the Leaders Document Repository. Every document, video, audio file and picture WODDI HQ has sent
 * her, in its original form (PDF, Word, PowerPoint, MP4, MP3 …), newest first, with what it is about and why it matters. Word
 * documents and PDFs open here, videos and audio play here, everything downloads as the original file. She can ask the AI about a
 * file; the answer comes from that file only. Opening a file is recorded so HQ knows who has seen what. */
import { h, card, sk, empty, icon, toast, docReader, t, tf, fmtDate } from '../ui.js';
import { api } from '../api.js';

const ICON = { pdf: 'book', word: 'book', slides: 'chart', excel: 'chart', video: 'play', audio: 'mic', image: 'camera', other: 'link' };
const FILTERS = [['all', 'Everything'], ['new', 'Not opened yet'], ['docs', 'Documents'], ['video', 'Videos'], ['audio', 'Audio'], ['image', 'Pictures']];
const kb = (n) => n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';

export async function render(root) {
  const box = h('div', { style: 'display:grid;gap:20px' }, h('div', { class: 'card' }, sk.rows(4))); root.append(box);
  let d; try { d = await api('/repository'); } catch (e) { box.replaceChildren(h('div', { class: 'card' }, empty('x', 'Your repository did not load', e.message))); return; }
  let filter = d.not_opened ? 'new' : 'all';
  const list = h('div', { style: 'display:grid;gap:12px' });
  const chips = h('div', { class: 'chips', role: 'tablist', style: 'display:flex;gap:8px;flex-wrap:wrap' });
  const paintChips = () => chips.replaceChildren(...FILTERS.map(([k, l]) => h('button', { class: 'btn btn--s ' + (filter === k ? '' : 'btn--ghost'), type: 'button', role: 'tab', 'aria-selected': String(filter === k), onclick: () => { filter = k; paintChips(); paint(); } },
    t(l) + (k === 'new' && d.not_opened ? ` (${d.not_opened})` : ''))));
  const match = (it) => filter === 'all' || (filter === 'new' && !it.opened_at) || (filter === 'docs' && ['pdf', 'word', 'slides', 'excel', 'other'].includes(it.kind)) || it.kind === filter;
  function paint() {
    const items = d.items.filter(match);
    list.replaceChildren(...(items.length ? items.map(itemCard) : [empty('book', filter === 'new' ? t('You have opened everything. Well done!') : t('Nothing here yet'), filter === 'new' ? '' : t('Documents, videos and other files WODDI HQ sends you will be kept here, ready whenever you need them.'))]));
  }
  function itemCard(it) {
    const reader = h('div'); const status = h('span', { class: 'tag ' + (it.opened_at ? 'tag--wnnn' : 'tag--wgmn'), text: it.finished_at ? t('Read') : it.opened_at ? t('Opened') : t('New') });
    const mark = () => { if (!it.opened_at) { it.opened_at = new Date().toISOString(); d.not_opened = Math.max(0, d.not_opened - 1); status.textContent = t('Opened'); status.className = 'tag tag--wnnn'; paintChips(); } };
    const open = () => {
      const close = h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => reader.replaceChildren() }, t('Close'));
      let view;
      if (it.kind === 'word') view = docReader(it.url, () => { api(`/announcements/${it.ann_id}/files/${it.file_id}/end`, {}).catch(() => {}); }, it.name.replace(/\.docx$/i, ''));
      else if (it.kind === 'pdf') view = h('iframe', { src: it.url, title: it.name, style: 'width:100%;height:70vh;border:0;border-radius:10px;background:#fff' });
      else if (it.kind === 'image') view = h('img', { src: it.url, alt: it.name, style: 'max-width:100%;border-radius:10px' });
      else if (it.kind === 'video') view = h('video', { src: it.url, controls: true, preload: 'metadata', playsinline: true, style: 'width:100%;max-height:70vh;border-radius:10px;background:#000' });
      else if (it.kind === 'audio') view = h('audio', { src: it.url, controls: true, preload: 'metadata', style: 'width:100%' });
      else { window.open(it.download, '_blank', 'noopener'); mark(); return; }      // PowerPoint, Excel and others open in her phone's own app
      reader.replaceChildren(h('div', { style: 'display:grid;gap:10px' }, view, h('div', {}, close))); mark();
      reader.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };
    const ask = h('div', { hidden: true, style: 'display:grid;gap:8px' });
    if (d.ai) { const q = h('input', { class: 'input', maxlength: 500, placeholder: t('For example: what should I do first?') }); const ans = h('p', { style: 'margin:0;white-space:pre-wrap' });
      const go = h('button', { class: 'btn btn--s', type: 'button' }, t('Ask'));
      go.addEventListener('click', async () => { if (q.value.trim().length < 3) { q.focus(); return; } go.disabled = true; ans.textContent = t('Thinking…');
        try { const r = await api(`/repository/${it.ann_id}/${it.file_id}/ask`, { question: q.value }); ans.textContent = r.answer; } catch (e) { ans.textContent = ''; toast(t('No answer yet'), e.message, 'bad'); } go.disabled = false; });
      ask.append(h('label', { class: 'field' }, h('span', { text: t('Ask the AI about this file') }), q), h('div', {}, go), ans); }
    const playable = ['word', 'pdf', 'image', 'video', 'audio'].includes(it.kind);
    return h('section', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:10px' },
      h('div', { style: 'display:flex;gap:12px;align-items:flex-start' }, h('span', { class: 'annfile__ic', style: 'flex:none' }, icon(ICON[it.kind] || 'link', 20)),
        h('div', { class: 'grow', style: 'min-width:0' }, h('b', { style: 'overflow-wrap:anywhere', text: it.name }),
          h('small', { class: 'faint', style: 'display:block', text: [t(it.kind_label), kb(it.size), tf('sent {1}', fmtDate(it.sent_at)), it.from].join(' · ') }),
          it.message ? h('small', { class: 'muted', style: 'display:block', text: tf('With the message: {1}', it.message) }) : null), status),
      it.why ? h('p', { style: 'margin:0', text: '⭐ ' + it.why }) : null,
      it.summary ? h('details', {}, h('summary', { text: t('What it says, in short') }), h('p', { class: 'muted', style: 'margin:8px 0 0;white-space:pre-wrap', text: it.summary })) : null,
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
        h('button', { class: 'btn btn--s', type: 'button', onclick: open }, playable ? (it.kind === 'video' ? t('Watch') : it.kind === 'audio' ? t('Listen') : t('Open')) : t('Open the file')),
        h('a', { class: 'btn btn--ghost btn--s', href: it.download, download: it.name, onclick: mark, text: t('Download the original') }),
        d.ai ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { ask.hidden = !ask.hidden; } }, t('Ask the AI')) : null),
      ask, reader));
  }
  const first = d.first_name || '';
  box.replaceChildren(
    h('section', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:10px' },
      h('h2', { class: 'display', style: 'font-size:24px;margin:0', text: first ? tf('{1}, your documents', first) : t('Leaders document repository') }),
      h('p', { class: 'muted', style: 'margin:0', text: d.not_opened ? tf('Everything WODDI HQ has sent you is kept here. {1} not opened yet: a few minutes each, and you will lead with confidence.', d.not_opened) : t('Everything WODDI HQ has sent you is kept here, in its original form. Come back any time.') }),
      chips)),
    list);
  paintChips(); paint();
}
