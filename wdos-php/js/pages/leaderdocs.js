/* v109.120 (Azeez, 17 Dec 2026): HQ's view of every document, video and other file sent to volunteer leaders: when, who sent it,
 * how many it went to, who saw the message, who opened the file and who read it to the end, the reminders WDOS sent, and the
 * person-by-person list (also as a spreadsheet). HQ writes why each file matters, or lets the AI draft it; the reminders use it. */
import { h, card, sk, empty, icon, toast, t, tf, fmtDate, fmt } from '../ui.js';
import { api } from '../api.js';

const ICON = { pdf: 'book', word: 'book', slides: 'chart', excel: 'chart', video: 'play', audio: 'mic', image: 'camera', other: 'link' };
const kb = (n) => n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
const pct = (a, b) => b ? Math.round((100 * a) / b) + '%' : '–';

export async function render(root) {
  const box = h('div', { style: 'display:grid;gap:20px' }, h('div', { class: 'card' }, sk.rows(5))); root.append(box);
  let d; try { d = await api('/hq/leader-docs'); } catch (e) { box.replaceChildren(h('div', { class: 'card' }, empty('x', 'This page did not load', e.message))); return; }
  const T = d.totals; const find = h('input', { class: 'input', type: 'search', placeholder: t('Find a file or message'), 'aria-label': t('Find a file or message') });
  const kind = h('select', { class: 'input', style: 'max-width:200px', 'aria-label': t('Type of file') }, [['', 'Every type'], ['pdf', 'PDF'], ['word', 'Word'], ['slides', 'PowerPoint'], ['excel', 'Excel'], ['video', 'Video'], ['audio', 'Audio'], ['image', 'Pictures']].map(([v, l]) => h('option', { value: v, text: t(l) })));
  const list = h('div', { style: 'display:grid;gap:12px' });
  const tile = (label, value, sub) => h('div', { class: 'card kpi' }, h('div', { class: 'kpi__label', text: t(label) }), h('div', { class: 'kpi__value num', text: value }), h('div', { class: 'kpi__foot', text: sub || '' }));
  function paint() {
    const q = find.value.trim().toLowerCase();
    const items = d.items.filter((it) => (!kind.value || it.kind === kind.value) && (!q || [it.name, it.message, it.sender].join(' ').toLowerCase().includes(q)));
    list.replaceChildren(...(items.length ? items.map(row) : [empty('book', t('No file matches'), t('Files you attach to a message to the networks appear here once it is sent.'))]));
  }
  function row(it) {
    const more = h('div');
    const bar = (a, b) => h('div', { class: 'pbar', title: `${a}/${b}` }, h('span', { style: `width:${b ? Math.round((100 * a) / b) : 0}%` }));
    return h('section', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:10px' },
      h('div', { style: 'display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap' }, h('span', { class: 'annfile__ic', style: 'flex:none' }, icon(ICON[it.kind] || 'link', 20)),
        h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { style: 'overflow-wrap:anywhere', text: it.name }),
          h('small', { class: 'faint', style: 'display:block', text: [t(it.kind_label), kb(it.size), it.lang ? tf('{1} copy', it.lang.toUpperCase()) : t('For everyone'), it.network].join(' · ') }),
          h('small', { class: 'muted', style: 'display:block', text: tf('Sent {1} by {2} with “{3}”', fmtDate(it.sent_at), it.sender, it.message) })),
        h('a', { class: 'btn btn--ghost btn--s', href: it.download, download: it.name, text: t('Original') })),
      h('div', { class: 'grid2' },
        h('div', {}, h('small', { text: tf('Opened: {1} of {2} ({3})', fmt(it.opened), fmt(it.sent_to), pct(it.opened, it.sent_to)) }), bar(it.opened, it.sent_to)),
        h('div', {}, h('small', { text: tf('Read to the end: {1} ({2})', fmt(it.finished), pct(it.finished, it.sent_to)) }), bar(it.finished, it.sent_to))),
      h('small', { class: 'faint', text: tf('Saw the message: {1} · Not opened yet: {2} · Reminders sent: {3} to {4} leaders', fmt(it.saw_message), fmt(it.not_opened), fmt(it.reminders), fmt(it.reminded_people)) }),
      it.why ? h('p', { style: 'margin:0', text: '⭐ ' + it.why + (it.why_by === 'ai' ? ' ' + t('(drafted by the AI)') : '') }) : h('p', { class: 'faint', style: 'margin:0', text: t('No “why it matters” yet. WDOS reminders use it.') }),
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
        h('button', { class: 'btn btn--s', type: 'button', onclick: () => people(it, more) }, t('Who opened it')),
        h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => whyForm(it, more) }, t('Why it matters')),
        it.not_opened ? remindBtn(it) : null),
      more));
  }
  function remindBtn(it) {
    let armed = false; const b = h('button', { class: 'btn btn--ghost btn--s', type: 'button' }, tf('Remind the {1} who have not opened it', fmt(it.not_opened)));
    b.addEventListener('click', async () => { if (!armed) { armed = true; b.textContent = t('Press again to send the reminders'); setTimeout(() => { armed = false; b.textContent = tf('Remind the {1} who have not opened it', fmt(it.not_opened)); }, 5000); return; }
      b.disabled = true; try { const r = await api(`/hq/leader-docs/${it.ann_id}/${it.file_id}/remind`, {}); toast(t('Reminders sent'), tf('{1} leaders were reminded, each in her own language and by name.', fmt(r.reminded)), 'ok'); it.reminders += r.reminded; } catch (e) { toast(t('Not sent'), e.message, 'bad'); b.disabled = false; } });
    return b;
  }
  async function people(it, more) {
    if (more.dataset.v === 'people') { more.replaceChildren(); more.dataset.v = ''; return; } more.dataset.v = 'people'; more.replaceChildren(sk.rows(3));
    let r; try { r = await api(`/hq/leader-docs/${it.ann_id}/${it.file_id}`); } catch (e) { more.replaceChildren(empty('x', 'The list did not load', e.message)); return; }
    const when = (s) => s ? fmtDate(s, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '–';
    more.replaceChildren(h('div', { style: 'display:grid;gap:8px' },
      h('div', {}, h('a', { class: 'btn btn--ghost btn--s', href: `/api/hq/leader-docs/${it.ann_id}/${it.file_id}/people.csv`, text: t('Download as a spreadsheet') })),
      h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ['Leader', 'Saw message', 'Opened', 'Times', 'Read to end', 'Reminders'].map((c) => h('th', { text: t(c) })))),
        h('tbody', {}, r.people.map((p) => h('tr', {}, h('td', {}, h('a', { href: '#/members/' + p.id, text: p.name }), h('small', { class: 'faint', style: 'display:block', text: [p.title, p.network, p.country].filter(Boolean).join(' · ') })),
          h('td', { text: when(p.saw_at) }), h('td', { text: when(p.opened_at) }), h('td', { class: 'num', text: String(p.times || 0) }), h('td', { text: when(p.finished_at) }), h('td', { text: p.reminders ? tf('{1} (last {2})', p.reminders, when(p.reminded_at)) : '–' }))))))));
  }
  function whyForm(it, more) {
    if (more.dataset.v === 'why') { more.replaceChildren(); more.dataset.v = ''; return; } more.dataset.v = 'why';
    const why = h('textarea', { class: 'input', rows: 2, maxlength: 600, placeholder: t('For example: this is the plan for your first chapter meeting, so your members know what to expect.') }); why.value = it.why || '';
    const sum = h('textarea', { class: 'input', rows: 4, maxlength: 1200, placeholder: t('What it says, in a few short lines (optional)') }); sum.value = it.summary || '';
    const save = h('button', { class: 'btn btn--s', type: 'button' }, t('Save'));
    save.addEventListener('click', async () => { save.disabled = true; try { await api(`/hq/leader-docs/${it.ann_id}/${it.file_id}/why`, { why: why.value, summary: sum.value }); it.why = why.value; it.why_by = 'hq'; it.summary = sum.value; toast(t('Saved'), t('Leaders see it in their repository and in reminders.'), 'ok'); paint(); } catch (e) { toast(t('Not saved'), e.message, 'bad'); save.disabled = false; } });
    const ai = d.ai ? h('button', { class: 'btn btn--ghost btn--s', type: 'button' }, icon('spark', 16), ' ', t('Let the AI draft it')) : null;
    if (ai) ai.addEventListener('click', async () => { ai.disabled = true; try { const r = await api(`/hq/leader-docs/${it.ann_id}/${it.file_id}/why`, { ai: true }); why.value = r.why; if (r.summary) sum.value = r.summary; it.why = r.why; it.why_by = 'ai'; if (r.summary) it.summary = r.summary; toast(t('Drafted'), t('Check it, change anything, then save.'), 'ok'); } catch (e) { toast(t('No draft'), e.message, 'bad'); } ai.disabled = false; });
    more.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('label', { class: 'field' }, h('span', { text: t('Why it matters to a leader (one or two sentences)') }), why),
      h('label', { class: 'field' }, h('span', { text: t('What it says, in short') }), sum), h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, save, ai)));
  }
  find.addEventListener('input', paint); kind.addEventListener('change', paint);
  const R = d.reminder_rules;
  box.replaceChildren(
    card('Documents sent to leaders', 'Every document, video and other file sent to volunteer leaders, and who has seen it', h('div', { style: 'display:grid;gap:14px' },
      h('div', { class: 'row row--4' }, tile('Files sent', fmt(T.files)), tile('Copies delivered', fmt(T.sent_to)), tile('Opened', fmt(T.opened), tf('{1}% of copies', T.open_rate)), tile('Reminders sent', fmt(T.reminders))),
      h('p', { class: 'muted', style: 'margin:0', text: tf('Leaders find these in their Leaders Document Repository. A leader who has not opened a file gets a reminder in her language and by name, {1} days after it was sent, at most once every {2} days and {3} times for each file, only in her daytime, and never more often than once every {4} days in all.', R.wait_days, R.gap_days, R.max, R.person_gap_days) }),
      h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, find, kind),
      h('a', { class: 'btn btn--quiet btn--s', style: 'justify-self:start', href: '#/announcements', text: t('Send a new file with a message') }))),
    list);
  paint();
}
