/* v109.138 (Azeez, 30 Dec 2026): HQ staff chat. Every member of staff with her photo, designation and whether she is on WDOS now;
 * a direct conversation with anyone, one team conversation for all of HQ, voice and video calls, files, pictures, voice notes, videos
 * and links that open or download inside WDOS, everything shared kept in one searchable place, and each person's profile.
 * Routes: #/hq/chat (people), #/hq/chat/<id> (a conversation), #/hq/chat/shared (files and links), #/hq/chat/p/<id> (a profile). */
import { h, t, tf, icon, avatarOn, avatar, sk, empty, agoIn, fmtDate, toast, linkify } from '../ui.js';
import { api } from '../api.js';
import { app } from '../app.js';
import { packFile, kb } from '../files.js';
import { ring } from './calls.js';

const full = (p) => p.name || [p.first_name, p.last_name].filter(Boolean).join(' ');
const hhmm = (s) => { const d = new Date(String(s).replace(' ', 'T') + 'Z'); return isNaN(d) ? '' : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); };
const day = (s) => { const d = new Date(String(s).replace(' ', 'T') + 'Z'); if (isNaN(d)) return ''; const n = new Date(); const y = new Date(n.getTime() - 86400000);
  if (d.toDateString() === n.toDateString()) return t('Today'); if (d.toDateString() === y.toDateString()) return t('Yesterday'); return fmtDate(s); };
const fileUrl = (f, dl) => '/api/files/' + f.id + (dl ? '?dl=1' : '');
const kindOf = (m) => /^image\//.test(m) ? 'picture' : /^video\//.test(m) ? 'video' : /^audio\//.test(m) ? 'audio' : 'document';
let pollT = null;

export async function render(root, params = {}) {
  clearTimeout(pollT);
  const seg = (location.hash.replace(/^#\/?/, '').split('/'));      // hq, chat, <id|shared|p>, <id>
  const a = seg[2] || '', b = seg[3] || '';
  root.replaceChildren(sk.rows(6));
  let d; try { d = await api('/hq/staffchat'); } catch (e) { root.replaceChildren(empty('x', t('Staff chat did not load'), e.message)); return; }
  const wrap = h('div', { class: 'sc' }); const side = h('aside', { class: 'sc__side' }); const main = h('section', { class: 'sc__main' });
  wrap.append(side, main); root.replaceChildren(wrap);
  drawSide(side, d, a);
  if (a === 'shared') { wrap.classList.add('is-open'); return drawShared(main); }
  if (a === 'p' && /^\d+$/.test(b)) { wrap.classList.add('is-open'); return drawProfile(main, d, +b); }
  if (/^\d+$/.test(a)) { wrap.classList.add('is-open'); return drawThread(main, d, +a); }
  main.replaceChildren(h('div', { class: 'sc__hello' }, icon('send', 40), h('b', { text: t('WODDI HQ staff chat') }),
    h('p', { class: 'muted', text: t('Choose a colleague to message or call, or write to the whole HQ team. Files, pictures, voice notes, videos and links open and download inside WDOS.') })));
}

/* ---- the people ---- */
function drawSide(side, d, current) {
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Search staff'), 'aria-label': t('Search staff') });
  const list = h('div', { class: 'sc__list', role: 'list' });
  const row = (p, href, sub, unread, extra) => h('a', { class: 'sc__row' + (current && href.endsWith('/' + current) ? ' is-on' : ''), href, role: 'listitem' }, p,
    h('span', { class: 'sc__rowtxt' }, h('b', { text: extra.name }), h('small', { text: sub })), h('span', { class: 'sc__rowend' }, extra.at ? h('small', { text: agoIn(extra.at) }) : null, unread ? h('i', { class: 'sc__badge', text: String(unread) }) : null));
  const team = d.team;
  const draw = () => {
    const w = q.value.trim().toLowerCase();
    const people = d.staff.filter((p) => !p.me && (!w || (p.name + ' ' + p.designation).toLowerCase().includes(w)));
    people.sort((x, y) => String(y.last_at || '').localeCompare(String(x.last_at || '')) || x.name.localeCompare(y.name));
    list.replaceChildren(
      !w ? row(h('span', { class: 'sc__teamav' }, icon('users', 22)), '#/hq/chat/' + team.id, team.last_snippet || tf('{1} members of staff', team.members), team.unread, { name: t('WODDI HQ staff (everyone)'), at: team.last_at }) : null,
      ...people.map((p) => {
        const href = p.thread_id ? '#/hq/chat/' + p.thread_id : '#/hq/chat';
        const el = row(avatarOn(p, 44), href, p.last_snippet || p.designation, p.unread, { name: p.name, at: p.last_at });
        if (!p.thread_id) el.addEventListener('click', async (e) => { e.preventDefault(); try { const r = await api('/hq/staffchat/open', { user_id: p.id }); location.hash = '#/hq/chat/' + r.thread_id; } catch (x) { toast(t('Could not open the conversation'), x.message, 'bad'); } });
        el.title = p.designation; return el;
      }),
      people.length || !w ? null : empty('search', t('Nobody found'), t('Try another name or designation.')));
  };
  q.addEventListener('input', draw); draw();
  side.replaceChildren(h('div', { class: 'sc__sidehead' }, h('b', { text: t('Staff chat') }), h('a', { class: 'btn btn--ghost btn--s', href: '#/hq/chat/shared' }, icon('book', 16), ' ', t('Shared files and links'))), q, list);
}

/* ---- a conversation ---- */
async function drawThread(main, d, id) {
  main.replaceChildren(sk.rows(5));
  let T; try { T = await api('/hq/staffchat/t/' + id); } catch (e) { main.replaceChildren(empty('x', t('This conversation did not open'), e.message)); return; }
  const th = T.thread; const me = d.me; let msgs = T.messages; let replyTo = null; const files = [];
  const back = h('a', { class: 'iconbtn sc__back', href: '#/hq/chat', 'aria-label': t('Back to staff') }, icon('back', 20));
  const who = th.kind === 'team' ? h('div', { class: 'sc__who' }, h('span', { class: 'sc__teamav' }, icon('users', 20)), h('div', {}, h('b', { text: t('WODDI HQ staff (everyone)') }), h('small', { text: tf('{1} members of staff', th.members) })))
    : h('a', { class: 'sc__who', href: '#/hq/chat/p/' + th.person.id }, avatarOn(th.person, 40), h('div', {}, h('b', { text: th.person.name }), h('small', { text: th.person.designation + ' · ' + (th.person.online ? t('Online now') : th.person.last_seen_at ? tf('Seen {1}', agoIn(th.person.last_seen_at)) : t('Not signed in yet')) })));
  const tools = th.kind === 'direct' ? h('div', { class: 'sc__tools' },
    h('button', { class: 'iconbtn', type: 'button', 'aria-label': tf('Voice call {1}', th.person.name), title: t('Voice call'), onclick: () => ring(th.person.id, th.person.name, th.person.designation) }, icon('phone', 20)),
    h('button', { class: 'iconbtn', type: 'button', 'aria-label': tf('Video call {1}', th.person.name), title: t('Video call'), onclick: () => ring(th.person.id, th.person.name, th.person.designation, { video: true }) }, icon('camera', 20)),
    h('a', { class: 'iconbtn', href: '#/hq/chat/p/' + th.person.id, 'aria-label': t('Profile'), title: t('Profile') }, icon('users', 20))) : null;
  const log = h('div', { class: 'sc__log', 'aria-live': 'polite' });
  const more = T.more ? h('button', { class: 'btn btn--ghost btn--s sc__more', type: 'button', onclick: async () => { more.disabled = true; try { const r = await api('/hq/staffchat/t/' + id + '?before=' + msgs[0].id); msgs = [...r.messages, ...msgs]; draw(false); more.hidden = !r.more; } finally { more.disabled = false; } } }, t('Earlier messages')) : null;
  function bubble(m) {
    if (m.deleted) return h('div', { class: 'sc__msg' + (m.mine ? ' is-mine' : ''), 'data-id': m.id }, h('div', { class: 'sc__bub is-gone' }, h('i', { text: t('This message was deleted') })));
    const quoted = m.reply_to ? msgs.find((x) => x.id === m.reply_to) : null;
    const fileEls = m.files.map((f) => { const k = kindOf(f.mime);
      if (k === 'picture') return h('a', { class: 'sc__pic', href: fileUrl(f), target: '_blank', rel: 'noopener' }, h('img', { src: fileUrl(f), alt: f.name, loading: 'lazy' }));
      if (k === 'video') return h('video', { class: 'sc__vid', src: fileUrl(f), controls: true, preload: 'metadata', playsinline: true });
      if (k === 'audio') return h('audio', { class: 'sc__aud', src: fileUrl(f), controls: true, preload: 'metadata' });
      return h('div', { class: 'sc__doc' }, icon('book', 22), h('span', { class: 'grow' }, h('b', { text: f.name }), h('small', { text: kb(f.size) })),
        h('a', { class: 'btn btn--ghost btn--s', href: fileUrl(f), target: '_blank', rel: 'noopener' }, t('Open')), h('a', { class: 'btn btn--ghost btn--s', href: fileUrl(f, true) }, t('Download'))); });
    const extra = h('div', { class: 'sc__acts' },
      h('button', { type: 'button', class: 'sc__act', onclick: () => startReply(m) }, t('Reply')),
      m.mine ? h('button', { type: 'button', class: 'sc__act', onclick: async () => { try { await api('/hq/staffchat/m/' + m.id + '/delete', {}); m.deleted = true; draw(false); } catch (e) { toast(t('Not deleted'), e.message, 'bad'); } } }, t('Delete')) : null,
      m.files.filter((f) => kindOf(f.mime) !== 'document').map((f) => h('a', { class: 'sc__act', href: fileUrl(f, true) }, t('Download'))));
    const seen = m.mine && th.kind === 'direct' ? h('span', { class: 'sc__tick' + (th.seen_upto >= m.id ? ' is-seen' : ''), title: th.seen_upto >= m.id ? t('Seen') : t('Sent') }, th.seen_upto >= m.id ? '✓✓' : '✓') : null;
    return h('div', { class: 'sc__msg' + (m.mine ? ' is-mine' : ''), 'data-id': m.id },
      !m.mine && th.kind === 'team' ? avatar(m.sender, 30) : null,
      h('div', { class: 'sc__bub' },
        !m.mine && th.kind === 'team' ? h('div', { class: 'sc__from' }, h('b', { text: m.sender.name }), h('small', { text: m.sender.designation })) : null,
        quoted ? h('div', { class: 'sc__quote' }, h('b', { text: quoted.sender.name }), h('small', { text: (quoted.body || t('File')).slice(0, 140) })) : null,
        ...fileEls, m.body ? h('p', { class: 'sc__text' }, ...linkify(m.body)) : null,
        h('div', { class: 'sc__meta' }, h('small', { text: hhmm(m.created_at) }), seen), extra));
  }
  function draw(stick = true) {
    const near = log.scrollHeight - log.scrollTop - log.clientHeight < 120;
    const out = []; let lastDay = '';
    for (const m of msgs) { const dd = day(m.created_at); if (dd !== lastDay) { out.push(h('div', { class: 'sc__day' }, h('span', { text: dd }))); lastDay = dd; } out.push(bubble(m)); }
    log.replaceChildren(...(more ? [more] : []), ...(out.length ? out : [h('div', { class: 'sc__first', text: th.kind === 'team' ? t('Say hello to the whole HQ team.') : tf('This is the start of your conversation with {1}.', th.person.name) })]));
    if (stick || near) log.scrollTop = log.scrollHeight;
  }
  // the composer
  const text = h('textarea', { rows: 1, class: 'sc__input', placeholder: t('Message'), 'aria-label': t('Message') });
  const grow = () => { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 140) + 'px'; };
  const tray = h('div', { class: 'sc__tray', hidden: true }); const replyBar = h('div', { class: 'sc__replying', hidden: true });
  const startReply = (m) => { replyTo = m; replyBar.hidden = false; replyBar.replaceChildren(h('span', { class: 'grow' }, h('b', { text: m.sender.name }), h('small', { text: (m.body || t('File')).slice(0, 120) })), h('button', { type: 'button', class: 'iconbtn', 'aria-label': t('Cancel'), onclick: noReply }, icon('x', 16))); text.focus(); };
  const noReply = () => { replyTo = null; replyBar.hidden = true; };
  const drawTray = () => { tray.hidden = !files.length; tray.replaceChildren(...files.map((f, i) => h('span', { class: 'sc__chip' }, h('b', { text: f.name }), h('button', { type: 'button', 'aria-label': t('Remove'), onclick: () => { files.splice(i, 1); drawTray(); } }, '×')))); };
  const upload = async (list) => {
    for (const f of list) {
      if (f.size > d.max_mb * 1048576) { toast(t('That file is too large'), tf('The limit is {1} MB. Share a longer video as a link.', d.max_mb), 'bad'); continue; }
      if (files.length >= 10) { toast(t('Ten files at a time'), '', 'info'); break; }
      const st = h('span', { class: 'sc__chip is-up' }, h('b', { text: f.name + ' 0%' })); tray.hidden = false; tray.append(st);
      try { const r = await api('/files', { name: f.name, data: await packFile(f, (p) => { st.firstChild.textContent = `${f.name} ${p}%`; }), purpose: 'staffchat' }); files.push(r.file); }
      catch (e) { toast(t('Not uploaded'), e.message, 'bad'); }
      st.remove(); drawTray();
    }
  };
  const picker = h('input', { type: 'file', multiple: true, hidden: true }); picker.addEventListener('change', () => { upload([...picker.files]); picker.value = ''; });
  const sendBtn = h('button', { class: 'sc__send', type: 'button', 'aria-label': t('Send') }, icon('send', 20));
  const send = async () => {
    if (!text.value.trim() && !files.length) return; sendBtn.disabled = true;
    try { await api('/hq/staffchat/t/' + id, { body: text.value, files: files.map((f) => f.id), reply_to: replyTo ? replyTo.id : null }); text.value = ''; files.length = 0; drawTray(); noReply(); grow(); await poll(true); }
    catch (e) { toast(t('Not sent'), e.message, 'bad'); } finally { sendBtn.disabled = false; text.focus(); }
  };
  sendBtn.addEventListener('click', send);
  text.addEventListener('input', grow);
  text.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !('ontouchstart' in window)) { e.preventDefault(); send(); } });
  text.addEventListener('paste', (e) => { const f = [...(e.clipboardData ? e.clipboardData.files : [])]; if (f.length) { e.preventDefault(); upload(f); } });
  log.addEventListener('dragover', (e) => e.preventDefault()); log.addEventListener('drop', (e) => { e.preventDefault(); upload([...e.dataTransfer.files]); });
  const composer = h('div', { class: 'sc__compose' }, replyBar, tray, h('div', { class: 'sc__bar' },
    h('button', { class: 'iconbtn', type: 'button', 'aria-label': t('Add files, pictures, voice notes or videos'), title: t('Add a file'), onclick: () => picker.click() }, icon('plus', 22)), text, sendBtn), picker);
  main.replaceChildren(h('div', { class: 'sc__head' }, back, who, tools), log, composer);
  draw();
  // new messages: asked every four seconds while the conversation is open
  async function poll(now) {
    clearTimeout(pollT);
    if (!document.body.contains(log)) return;
    try {
      const last = msgs.length ? msgs[msgs.length - 1].id : 0;
      const r = await api('/hq/staffchat/t/' + id + '?after=' + last);
      th.seen_upto = r.thread.seen_upto; if (r.messages.length) { msgs = [...msgs, ...r.messages]; draw(); } else if (now) draw();
      else log.querySelectorAll('.sc__msg.is-mine .sc__tick').forEach((x) => { const mid = +x.closest('.sc__msg').dataset.id; if (th.seen_upto >= mid) { x.classList.add('is-seen'); x.textContent = '✓✓'; } });
    } catch { /* weak signal: ask again */ }
    pollT = setTimeout(() => poll(false), document.visibilityState === 'visible' ? 4000 : 15000);
  }
  pollT = setTimeout(() => poll(false), 4000);
  if (!('ontouchstart' in window)) text.focus();
}

/* ---- everything shared ---- */
async function drawShared(main) {
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Search files and links by name or person'), 'aria-label': t('Search') });
  const kind = h('select', { class: 'input', 'aria-label': t('Kind') }, [['', 'Everything'], ['document', 'Documents'], ['picture', 'Pictures'], ['video', 'Videos'], ['audio', 'Voice notes and audio'], ['link', 'Links']].map(([v, l]) => h('option', { value: v, text: t(l) })));
  const out = h('div', {}, sk.rows(4));
  const load = async () => {
    let r; try { r = await api('/hq/staffchat/shared?q=' + encodeURIComponent(q.value.trim()) + '&kind=' + kind.value); } catch (e) { out.replaceChildren(empty('x', t('Did not load'), e.message)); return; }
    const fl = r.files.map((f) => h('div', { class: 'sc__srow' }, f.type === 'picture' ? h('img', { class: 'sc__thumb', src: fileUrl(f), alt: '', loading: 'lazy' }) : h('span', { class: 'sc__thumb sc__thumb--i' }, icon(f.type === 'video' ? 'play' : f.type === 'audio' ? 'mic' : 'book', 20)),
      h('span', { class: 'grow' }, h('b', { text: f.name }), h('small', { text: [kb(f.size), f.by, f.where, fmtDate(f.at)].join(' · ') })),
      h('a', { class: 'btn btn--ghost btn--s', href: fileUrl(f), target: '_blank', rel: 'noopener' }, t('Open')), h('a', { class: 'btn btn--ghost btn--s', href: fileUrl(f, true) }, t('Download')), h('a', { class: 'btn btn--ghost btn--s', href: '#/hq/chat/' + f.thread_id }, t('Conversation'))));
    const ll = r.links.map((l) => h('div', { class: 'sc__srow' }, h('span', { class: 'sc__thumb sc__thumb--i' }, icon('send', 18)), h('span', { class: 'grow' }, h('a', { href: l.url, target: '_blank', rel: 'noopener', text: l.url }), h('small', { text: [l.by, l.where, fmtDate(l.at)].join(' · ') })), h('a', { class: 'btn btn--ghost btn--s', href: '#/hq/chat/' + l.thread_id }, t('Conversation'))));
    out.replaceChildren(...(fl.length ? [h('h3', { class: 'sc__h3', text: tf('Files ({1})', fl.length) }), ...fl] : []), ...(ll.length ? [h('h3', { class: 'sc__h3', text: tf('Links ({1})', ll.length) }), ...ll] : []),
      fl.length || ll.length ? null : empty('book', t('Nothing shared yet'), t('Files, pictures, voice notes, videos and links sent in staff chat appear here.')));
  };
  let deb; q.addEventListener('input', () => { clearTimeout(deb); deb = setTimeout(load, 300); }); kind.addEventListener('change', load);
  main.replaceChildren(h('div', { class: 'sc__head' }, h('a', { class: 'iconbtn sc__back', href: '#/hq/chat', 'aria-label': t('Back') }, icon('back', 20)), h('div', { class: 'sc__who' }, h('div', {}, h('b', { text: t('Shared files and links') }), h('small', { text: t('From your conversations. The full HQ archive is under Documents.') }))),
    h('a', { class: 'btn btn--ghost btn--s', href: '#/hq/documents' }, t('Document archive'))), h('div', { class: 'sc__pad' }, h('div', { class: 'grid2' }, q, kind), out));
  load();
}

/* ---- a profile ---- */
async function drawProfile(main, d, id) {
  main.replaceChildren(sk.rows(4));
  let r; try { r = await api('/hq/staffchat/person/' + id); } catch (e) { main.replaceChildren(empty('x', t('This profile did not load'), e.message)); return; }
  const p = r.person; const mine = d.staff.find((x) => x.id === id);
  const open = async () => { if (mine && mine.thread_id) { location.hash = '#/hq/chat/' + mine.thread_id; return; } const x = await api('/hq/staffchat/open', { user_id: id }); location.hash = '#/hq/chat/' + x.thread_id; };
  const role = p.role;
  main.replaceChildren(h('div', { class: 'sc__head' }, h('a', { class: 'iconbtn sc__back', href: '#/hq/chat', 'aria-label': t('Back') }, icon('back', 20)), h('div', { class: 'sc__who' }, h('div', {}, h('b', { text: t('Profile') })))),
    h('div', { class: 'sc__pad sc__profile' },
      h('div', { class: 'sc__pcard' }, avatarOn(p, 96), h('h2', { text: p.name }), h('p', { class: 'sc__desig', text: p.designation }),
        h('small', { class: 'muted', text: p.online ? t('Online now') : p.last_seen_at ? tf('Last on WDOS {1}', agoIn(p.last_seen_at)) : t('Not signed in yet') }),
        r.can_call ? h('div', { class: 'sc__pbtns' },
          h('button', { class: 'btn', type: 'button', onclick: open }, icon('send', 16), ' ', t('Message')),
          h('button', { class: 'btn btn--ghost', type: 'button', onclick: () => ring(p.id, p.name, p.designation) }, icon('phone', 16), ' ', t('Voice call')),
          h('button', { class: 'btn btn--ghost', type: 'button', onclick: () => ring(p.id, p.name, p.designation, { video: true }) }, icon('camera', 16), ' ', t('Video call'))) : h('small', { class: 'muted', text: t('This is you.') }),
        h('div', { class: 'kv' }, p.email ? h('div', {}, h('span', { text: t('Email') }), h('a', { href: 'mailto:' + p.email, text: p.email })) : null, p.phone ? h('div', {}, h('span', { text: t('Phone') }), h('a', { href: 'tel:' + p.phone, text: p.phone })) : null, h('div', {}, h('span', { text: t('On WDOS since') }), h('b', { text: fmtDate(p.since) })))),
      role ? h('div', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:10px' }, h('b', { text: tf('Role: {1}', role.designation) }),
        h('ul', { style: 'margin:0;padding-left:20px' }, role.duties.map((x) => h('li', { text: t(x) }))),
        role.reports_to ? h('p', { style: 'margin:0' }, h('small', { class: 'muted', text: t('Reports to') + ': ' }), h('b', { text: [role.reports_to.designation, role.reports_to.people.map((x) => x.name).join(', ')].filter(Boolean).join(' · ') })) : null,
        role.team.length ? h('p', { style: 'margin:0' }, h('small', { class: 'muted', text: t('Reporting to this role') + ': ' }), h('b', { text: role.team.map((x) => x.designation + (x.people.length ? ' (' + x.people.map((y) => y.name).join(', ') + ')' : '')).join('; ') })) : null)) : null));
}
