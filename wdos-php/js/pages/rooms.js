/* v109.47: region chats and forums. One room for every region (country, state or region, LGA or district, ward or community cluster) in
 * each network. Its members are the leaders serving there; the State Envoy joins her country and state rooms; HQ opens every room.
 * Chat: messages with links, documents, photos and videos. Forum: topics with replies, for things to keep and come back to.
 * The server decides who may open what; this page draws what it is given. */
import { h, t, tf, icon, avatarOn, card, sk, empty, agoIn, fmtDate, toast, linkify, netTag, flag } from '../ui.js';
import { api } from '../api.js';
import { app, go } from '../app.js';
import { uploadButton, packFile } from '../files.js';
import { mapUrl } from './leadmap.js';

const KEYS = ['network', 'cc', 'state', 'lga', 'comm', 'chapter', 'aud'];
const qs = () => new URLSearchParams(location.hash.split('?')[1] || '');
export const roomUrl = (net, place, extra = {}) => { const p = new URLSearchParams({ network: net }); (place.aud === 'all' ? ['cc', 'chapter', 'aud'] : ['cc', 'state', 'lga', 'comm']).forEach((k) => place[k] && p.set(k, place[k])); Object.entries(extra).forEach(([k, v]) => v && p.set(k, v)); return '#/rooms/r?' + p.toString(); };
const kb = (n) => n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';

function filesView(files) {
  if (!files || !files.length) return null;
  return h('div', { class: 'rm-files' }, files.map((f) => {
    const url = '/api/files/' + f.id;
    if (/^image\//.test(f.mime)) return h('a', { href: url, target: '_blank', rel: 'noopener' }, h('img', { src: url, alt: f.name, loading: 'lazy' }));
    if (/^video\//.test(f.mime)) return h('video', { src: url, controls: true, preload: 'metadata' });
    if (/^audio\//.test(f.mime)) return h('audio', { src: url, controls: true, preload: 'none' });
    return h('a', { class: 'rm-file', href: url + '?dl=1', target: '_blank', rel: 'noopener' }, icon('book', 16), h('span', { text: `${f.name} · ${kb(f.size)}` }));
  }));
}
/** What she is about to send: the text, the files she attached. */
function composer(placeholder, onSend, opts = {}) {
  const files = []; const list = h('div', { class: 'rm-files' });
  const title = opts.title ? h('input', { class: 'input', placeholder: t('Topic title'), 'aria-label': t('Topic title') }) : null;
  const text = h('textarea', { class: 'input', rows: opts.rows || 2, placeholder: t(placeholder), 'aria-label': t(placeholder) });
  const up = uploadButton(t('Attach a document, photo or video'), 'room', async (f) => { files.push(f.id); list.append(h('span', { class: 'rm-file' }, icon('check', 14), h('span', { text: f.name }))); });
  const send = h('button', { class: 'btn btn--primary', type: 'button' }, icon('send', 16), h('span', { text: opts.title ? t('Post the topic') : t('Send') }));
  send.addEventListener('click', async () => {
    send.disabled = true;
    try { await onSend({ title: title ? title.value : '', body: text.value, files: [...files] }); text.value = ''; if (title) title.value = ''; files.length = 0; list.replaceChildren(); }
    catch (e) { toast(t('Not sent'), e.message, 'bad'); } finally { send.disabled = false; }
  });
  if (!opts.title) text.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) send.click(); });
  return h('div', { class: 'rm-compose' + (opts.title ? '' : ' rm-compose--chat') }, title, h('div', { class: 'rm-compose__row' }, text, send), list, up,
    h('small', { class: 'faint', text: 'Paste a web link and it becomes tappable. A video larger than 10 MB: share its link instead.' }));
}
function msgView(m, onRemove, mine) {      // a forum reply
  return h('div', { class: 'rm-msg' + (mine ? ' is-me' : ''), id: 'rm-' + m.id }, avatarOn(m.author, 34),
    h('div', { class: 'rm-bubble' }, h('small', {}, h('b', { text: full(m.author) }), ' · ' + agoIn(m.created_at)), m.body ? h('p', {}, linkify(m.body)) : null, filesView(m.files),
      m.can_remove ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', style: 'justify-self:start', onclick: () => onRemove(m) }, t('Remove')) : null));
}

/* ---- v109.135: the groups look and work like the chat apps everyone knows (the Founder, 27 Dec 2026): a list of chats, a full-height chat
 * with bubbles, times and ticks, a round button that records or sends, and everything about the group behind its name. ---------------- */
const full = (p) => `${p.first_name} ${p.last_name}`.trim();
const REACTS = { like: '👍', love: '❤️', laugh: '😂', wow: '😮', sad: '😢', pray: '🙏' };
const EMOJI = '😀 😁 😂 😊 😍 🥰 😘 😎 🤗 🤔 😮 😢 😭 😡 🙏 👍 👎 👏 🙌 💪 🤝 👋 ✌️ 👌 ❤️ 💖 💜 💚 🔥 ✨ 🌟 🎉 🎂 🌸 🌍 ☀️ 🌙 ☕ 📚 📅 📌 📣 📷 🎤 ✅ ❌ ❗ ❓'.split(' ');
const utc = (s) => new Date(String(s).replace(' ', 'T') + 'Z');
const loc = () => document.documentElement.lang || undefined;
const hm = (s) => utc(s).toLocaleTimeString(loc(), { hour: '2-digit', minute: '2-digit' });
const dayName = (d) => { const a = new Date(); a.setHours(0, 0, 0, 0); const b = new Date(d); b.setHours(0, 0, 0, 0); const n = Math.round((a - b) / 86400000);
  return n === 0 ? t('Today') : n === 1 ? t('Yesterday') : d.toLocaleDateString(loc(), n < 7 && n > 0 ? { weekday: 'long' } : { day: 'numeric', month: 'long', year: 'numeric' }); };
const listTime = (s) => { const d = utc(s); return dayName(d) === t('Today') ? hm(s) : dayName(d) === t('Yesterday') ? t('Yesterday') : d.toLocaleDateString(loc(), { day: '2-digit', month: '2-digit', year: '2-digit' }); };
const HUES = [336, 262, 205, 170, 95, 28, 300, 230]; const hueOf = (id) => HUES[id % HUES.length];
const svg = (d, s = 20, fill) => { const e = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); e.setAttribute('viewBox', '0 0 24 24'); e.setAttribute('width', s); e.setAttribute('height', s); e.setAttribute('aria-hidden', 'true');
  const p = document.createElementNS('http://www.w3.org/2000/svg', 'path'); p.setAttribute('d', d); p.setAttribute('fill', fill ? 'currentColor' : 'none'); if (!fill) { p.setAttribute('stroke', 'currentColor'); p.setAttribute('stroke-width', '2'); p.setAttribute('stroke-linecap', 'round'); p.setAttribute('stroke-linejoin', 'round'); } e.append(p); return e; };
const I = { back: 'M15 5l-7 7 7 7', smile: 'M12 21a9 9 0 100-18 9 9 0 000 18zM8.5 14.5s1.2 2 3.5 2 3.5-2 3.5-2M9 9.5v.01M15 9.5v.01', clip: 'M20 11.5l-8 8a5 5 0 01-7-7l8.5-8.5a3.3 3.3 0 014.7 4.7L9.8 17a1.7 1.7 0 01-2.4-2.4L15 7', send: 'M3 20.5l19-8.5L3 3.5v6.6L15.5 12 3 13.9z', down: 'M6 9l6 6 6-6',
  tick: 'M4 13l5 5L20 6', ticks: 'M2 13l4.5 5L16 7M11.5 17l1 1L22 7', close: 'M6 6l12 12M18 6L6 18', mute: 'M6 9a6 6 0 0110-4.5M18 11c0 5 2 6 2 6H8M4 17s2-1 2-6M10 21h4M3 3l18 18', doc: 'M14 3H7a1 1 0 00-1 1v16a1 1 0 001 1h10a1 1 0 001-1V7zM14 3v4h4M9 12h6M9 16h6', pic: 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15 9.5v.01' };
I.pushpin = 'M9 4h6l-1 6 3.5 3.5h-11L10 10zM12 13.5V20';
const isTouch = () => window.matchMedia('(hover: none)').matches;
const groupTitle = (r) => r.aud === 'all' ? (r.place.chapter ? r.name : `${r.network} ${r.name}`) : tf('{1} leaders', `${r.network} ${r.name}`);
const groupPic = (r, s = 48) => h('span', { class: 'wg-pic' + (r.network === 'WNNN' ? ' is-nnn' : '') + (r.aud === 'all' ? '' : ' is-lead'), style: `width:${s}px;height:${s}px` }, r.place.chapter ? icon('users', s * .46) : flag(r.place.cc), r.aud === 'all' ? null : h('i', {}, icon('award', 12)));

/* the list of groups: newest first, with the last words, the time and how many are unread */
function groupList(d, current) {
  d.rooms.forEach((r) => { if (r.key === current) r.unread = 0; });
  const box = h('div', { class: 'wg-list' }); const q = h('input', { class: 'wg-search', type: 'search', placeholder: t('Search groups'), 'aria-label': t('Search groups') });
  const rows = [...d.rooms].sort((a, b) => String((b.last || {}).at || '').localeCompare(String((a.last || {}).at || '')) || (b.aud === 'all') - (a.aud === 'all'));
  const draw = () => box.replaceChildren(...rows.filter((r) => groupTitle(r).toLowerCase().includes(q.value.trim().toLowerCase())).map((r) => {
    const L = r.last; const text = !L ? t('Say hello to the group') : L.kind === 'sys' ? tf('{1} joined', L.by) : `${L.mine ? t('You') : L.by}: ${L.kind === 'poll' ? '📊 ' : L.kind === 'meet' ? '📅 ' : ''}${L.text || '📎 ' + t('File or voice note')}`;
    return h('a', { class: 'wg-row' + (current === r.key ? ' is-on' : ''), href: roomUrl(r.network, r.place), 'aria-current': current === r.key ? 'page' : null }, groupPic(r),
      h('span', { class: 'wg-row__t' }, h('span', { class: 'wg-row__a' }, h('b', { text: groupTitle(r) }), L ? h('time', { class: r.unread ? 'is-new' : '', text: listTime(L.at) }) : null),
        h('span', { class: 'wg-row__b' }, h('span', { text }), r.unread ? h('i', { class: 'wg-n', 'aria-label': tf('{1} unread', r.unread), text: r.unread > 99 ? '99+' : String(r.unread) }) : null)));
  }));
  q.addEventListener('input', draw); draw();
  return h('div', { class: 'wg-side' }, h('div', { class: 'wg-side__h' }, h('b', { text: t('Groups') }), app.user.is_hq ? h('a', { class: 'btn btn--ghost btn--s', href: '#/hq/rooms', text: 'All country groups' }) : null), h('div', { class: 'wg-side__q' }, q), box);
}
export async function render(root, params) {
  if (params.room) return room(root);
  if (params.hq) return hqRooms(root);
  const box = h('div', { class: 'wg wg--list' }, sk.rows(6)); root.append(box);
  let d; try { d = await api('/rooms'); } catch (e) { box.replaceChildren(empty('send', 'Your groups did not open', e.message)); return; }
  if (!d.rooms.length) { box.replaceChildren(h('div', { class: 'wg-none' }, empty('send', 'No group yet', d.is_hq ? 'Open any group from Country groups. Groups where something was said appear here.' : 'Your country group opens as soon as your country and network are recorded in your profile.', d.is_hq ? h('a', { class: 'btn btn--quiet btn--s', href: '#/hq/rooms', text: 'All country groups' }) : null))); return; }
  const tm = setInterval(async () => { if (!box.isConnected) { clearInterval(tm); return; } if (document.hidden || (box.querySelector('.wg-search') || {}).value) return; try { const n = await api('/rooms'); const l = box.querySelector('.wg-list'), y = l ? l.scrollTop : 0; box.replaceChild(groupList(n, ''), box.firstChild); box.querySelector('.wg-list').scrollTop = y; } catch { /* later */ } }, 10000);
  box.replaceChildren(groupList(d, ''), h('div', { class: 'wg-blank' }, h('div', {}, icon('send', 40), h('b', { text: t('WDOS Groups') }), h('p', { text: t('Choose a group to read and write. Your country, your chapter and your leaders are here.') }))));
}

const sheetClose = () => document.querySelectorAll('.wm-sheet').forEach((e) => e.remove());
/** A small menu: from the bottom on a phone, beside the message on a computer. */
function sheet(at, ...kids) {
  sheetClose(); const card = h('div', { class: 'wm-sheet__c', role: 'dialog', 'aria-modal': 'true' }, kids);
  const s = h('div', { class: 'wm-sheet', onclick: (e) => { if (e.target === s) s.remove(); } }, card); document.body.append(s);
  const esc = (e) => { if (e.key === 'Escape') { s.remove(); } if (!s.isConnected) document.removeEventListener('keydown', esc); }; document.addEventListener('keydown', esc);
  if (at && window.innerWidth > 900) { s.classList.add('is-pop'); const r = at.getBoundingClientRect(), w = card.offsetWidth, hh = card.offsetHeight; card.style.left = Math.max(8, Math.min(window.innerWidth - w - 8, r.right - w)) + 'px'; card.style.top = Math.max(8, Math.min(window.innerHeight - hh - 8, r.bottom + 4)) + 'px'; }
  const f = card.querySelector('button,input,textarea'); if (f && !isTouch()) f.focus(); return s;
}
const act = (ic, label, fn, bad) => h('button', { class: 'wm-act' + (bad ? ' is-bad' : ''), type: 'button', onclick: () => { sheetClose(); fn(); } }, ic, h('span', { text: label }));

async function room(root) {
  const q = qs(); const params = {}; KEYS.forEach((k) => q.get(k) && (params[k] = q.get(k)));
  const tab = q.get('tab') || 'chat'; const qstr = new URLSearchParams(params).toString();
  if (tab === 'forum' || tab === 'people' || tab === 'info') return groupPage(root, params, qstr, tab === 'people' ? 'info' : tab, q);
  const pane = h('section', { class: 'wm' }); const wrap = h('div', { class: 'wg wg--room' }, h('div', { class: 'wg-side' }, sk.rows(6)), pane); root.append(wrap);
  pane.append(h('div', { class: 'wm-load' }, sk.rows(3)));
  document.body.classList.add('in-chat'); window.addEventListener('hashchange', () => { document.body.classList.remove('in-chat'); sheetClose(); }, { once: true });
  const side = () => { if (window.innerWidth <= 900 || (wrap.querySelector('.wg-search') || {}).value) return; api('/rooms').then((d) => { wrap.replaceChild(groupList(d, R ? R.key : ''), wrap.firstChild); }).catch(() => {}); };
  let R = null; try { R = (await api('/rooms/room?' + qstr)).room; } catch (e) { pane.replaceChildren(h('div', { class: 'wg-none' }, empty('send', 'This group did not open', e.message, h('a', { class: 'btn btn--quiet btn--s', href: '#/rooms', text: 'All my groups' })))); return; }
  side(); const info = roomUrl(R.network, R.place, { tab: 'info' }); const byId = new Map(R.members.map((m) => [m.id, m])); const me = app.user.id;
  let last = 0, first = 0, state = null, replyTo = null, timer = null, busy = false, tick = 0, more = false, lastSeenDay = '';
  const els = new Map(); const data = new Map(); const mentions = new Map(); const files = [];

  /* the messages */
  const log = h('div', { class: 'wm-log', role: 'log', 'aria-live': 'polite', tabindex: '0' }); const older = h('button', { class: 'wm-older', type: 'button', hidden: true, onclick: () => loadOlder() }, t('Earlier messages'));
  const jumpBtn = h('button', { class: 'wm-jump', type: 'button', hidden: true, 'aria-label': t('Go to the newest message'), onclick: () => { log.scrollTop = log.scrollHeight; } }, svg(I.down, 22));
  const atEnd = () => log.scrollHeight - log.scrollTop - log.clientHeight < 120;
  let stick = true; const toEnd = () => { stick = true; log.scrollTop = log.scrollHeight; }; const keep = () => { if (stick) log.scrollTop = log.scrollHeight; };
  log.addEventListener('scroll', () => { stick = atEnd(); jumpBtn.hidden = stick; }, { passive: true });
  if (window.ResizeObserver) new ResizeObserver(keep).observe(log);      // the keyboard, the reply bar or a growing message box never hides the newest message
  const jump = async (id) => { let e = els.get(id); for (let i = 0; !e && more && i < 8; i++) { await loadOlder(); e = els.get(id); } if (!e) { toast(t('That message is further back'), '', 'info'); return; } e.scrollIntoView({ behavior: 'smooth', block: 'center' }); e.classList.add('is-flash'); setTimeout(() => e.classList.remove('is-flash'), 1600); };
  const linkCard = (body) => { const u = (String(body || '').match(/(?:https?:\/\/|www\.)[^\s<]+[^\s<.,;:!?)\]'"]/i) || [])[0]; if (!u) return null; let x; try { x = new URL(/^www\./i.test(u) ? 'https://' + u : u); } catch { return null; }
    return h('a', { class: 'wm-link', href: x.href, target: '_blank', rel: 'noopener' }, h('span', { class: 'wm-link__i' }, icon('link', 18)), h('span', {}, h('b', { text: x.hostname.replace(/^www\./, '') }), h('small', { text: (x.pathname + x.search).length > 1 ? decodeURI((x.pathname + x.search).slice(0, 70)) : t('Open the link') }))); };
  const drawPoll = (box, m, P) => {
    const total = P.total || 0, meet = m.kind === 'meet';
    box.replaceChildren(...P.options.map((o, i) => { const n = P.counts[i] || 0, pct = total ? Math.round(n * 100 / total) : 0;
      return h('button', { class: 'wm-opt' + (P.mine === i ? ' is-mine' : ''), type: 'button', 'aria-pressed': String(P.mine === i), onclick: async () => { try { const r = await api(`/rooms/msg/${m.id}/vote`, { option: i }); drawPoll(box, m, r.poll); } catch (e) { toast(t('Vote not saved'), e.message, 'bad'); } } },
        h('span', { class: 'wm-opt__r' }, P.mine === i ? svg(I.tick, 13) : null), h('span', { class: 'wm-opt__t', text: meet ? t(o) : o }), h('span', { class: 'wm-opt__n', text: String(n) }), h('span', { class: 'wm-opt__b' }, h('i', { style: `width:${pct}%` }))); }),
      h('small', { text: meet ? tf('{1} answered', total) : tf('{1} votes · tap to vote or change', total) }));
  };
  const reactsOf = (id) => (state && state.reacts[id]) || {};
  const drawReacts = (box, id) => { const r = reactsOf(id); const ks = Object.keys(r); box.hidden = !ks.length; box.replaceChildren(...ks.map((k) => h('button', { class: r[k][1] ? 'is-mine' : '', type: 'button', 'aria-label': `${t(k)} ${r[k][0]}`, onclick: () => react(id, r[k][1] ? '' : k) }, REACTS[k], r[k][0] > 1 ? ' ' + r[k][0] : ''))); };
  const react = async (id, r) => { try { await api(`/rooms/msg/${id}/react`, { r }); await poll(true); } catch (e) { toast(t('Not saved'), e.message, 'bad'); } };
  const view = (m, prev) => {
    if (m.kind === 'sys') return h('div', { class: 'wm-sys', id: 'rm-' + m.id }, h('span', {}, '👋 ', tf('{1} joined the group', full(m.author))));
    const mine = m.author.id === me; const run = prev && prev.kind !== 'sys' && prev.author.id === m.author.id && utc(m.created_at) - utc(prev.created_at) < 600000; const who = byId.get(m.author.id);
    const p = {};
    p.menu = h('button', { class: 'wm-more', type: 'button', 'aria-label': t('Message options'), onclick: () => menu(m, p.menu) }, svg(I.down, 16));
    p.reacts = h('div', { class: 'wm-reacts', hidden: true }); p.tick = mine ? h('button', { class: 'wm-tick', type: 'button', onclick: () => seenBy(m) }, svg(I.tick, 15)) : null;
    p.pin = h('span', { class: 'wm-pinned', hidden: !m.pinned }, svg(I.pushpin, 11)); p.poll = m.poll ? h('div', { class: 'wm-poll' }) : null; if (p.poll) drawPoll(p.poll, m, m.poll);
    const media = m.files.filter((f) => /^(image|video)\//.test(f.mime) && !/^audio/.test(f.mime)), rest = m.files.filter((f) => !media.includes(f));
    const bubble = h('div', { class: 'wm-b' }, !mine && !run ? h('div', { class: 'wm-who', style: `--h:${hueOf(m.author.id)}` }, h('b', { text: full(m.author) }), m.author.hq_title ? h('small', { text: m.author.hq_title }) : who && who.rank < 900 ? h('small', { text: t(who.title) }) : m.author.id === me || who ? null : h('small', { text: 'WODDI HQ' })) : null,
      m.reply ? h('button', { class: 'wm-q', type: 'button', onclick: () => jump(m.reply.id) }, h('b', { text: m.reply.by }), h('span', { text: m.reply.removed ? t('This message was deleted') : m.reply.text })) : null,
      m.minutes ? h('div', { class: 'wm-tagline' }, icon('book', 14), t('Meeting minutes')) : null,
      m.kind === 'meet' ? meetCard(m) : m.kind === 'poll' ? h('p', { class: 'wm-ask' }, h('b', { text: m.body })) : null,
      media.length ? h('div', { class: 'wm-media n' + Math.min(4, media.length) }, media.map((f) => /^image\//.test(f.mime) ? h('a', { href: '/api/files/' + f.id, target: '_blank', rel: 'noopener' }, h('img', { src: '/api/files/' + f.id, alt: f.name, loading: 'lazy', onload: () => keep() })) : h('video', { src: '/api/files/' + f.id, controls: true, preload: 'metadata' }))) : null,
      rest.map((f) => /^audio\//.test(f.mime) ? h('div', { class: 'wm-voice' }, icon('mic', 18), h('audio', { src: '/api/files/' + f.id, controls: true, preload: 'none' })) : h('a', { class: 'wm-doc', href: '/api/files/' + f.id + (f.mime === 'application/pdf' ? '' : '?dl=1'), target: '_blank', rel: 'noopener' }, h('span', { class: 'wm-doc__i' }, svg(I.doc, 22)), h('span', {}, h('b', { text: f.name }), h('small', { text: `${(f.name.split('.').pop() || '').toUpperCase().slice(0, 5)} · ${kb(f.size)}` })))),
      m.kind === 'chat' && m.body ? linkCard(m.body) : null, m.kind === 'chat' && m.body ? h('p', { class: 'wm-text' + (!m.files.length && /^(?:\p{Extended_Pictographic}[\uFE0F\u200D]*\s*){1,3}$/u.test(m.body) ? ' is-big' : '') }, linkify(m.body)) : null, p.poll,
      h('div', { class: 'wm-meta' }, p.pin, h('time', { text: hm(m.created_at), title: fmtDate(m.created_at) }), p.tick), p.menu, p.reacts);
    const el = h('div', { class: 'wm-m' + (mine ? ' is-me' : '') + (run ? ' is-run' : '') + (m.mentions.includes(me) ? ' is-you' : ''), id: 'rm-' + m.id }, mine ? null : run ? h('span', { class: 'wm-av' }) : h('span', { class: 'wm-av' }, avatarOn(m.author, 30)), bubble);
    // a long press opens the same menu on a phone
    let hold; const off = () => clearTimeout(hold); bubble.addEventListener('touchstart', (e) => { if (e.target.closest('a,audio,video,input')) return; hold = setTimeout(() => { if (navigator.vibrate) navigator.vibrate(12); menu(m, p.menu); }, 480); }, { passive: true }); ['touchend', 'touchmove', 'touchcancel'].forEach((x) => bubble.addEventListener(x, off, { passive: true }));
    bubble.addEventListener('dblclick', () => { if (!isTouch()) startReply(m); });
    el._p = p; return el;
  };
  const meetCard = (m) => { const at = utc(m.meet.at); const lk = m.meet.link; return h('div', { class: 'wm-meet' }, h('div', { class: 'wm-meet__d' }, h('b', { text: String(at.getDate()) }), h('small', { text: at.toLocaleDateString(loc(), { month: 'short' }) })), h('div', {}, h('b', { text: m.body }),
    h('small', { text: at.toLocaleString(loc(), { weekday: 'long', hour: '2-digit', minute: '2-digit' }) + ' · ' + t('your time') }), lk ? h('a', { class: 'btn btn--primary btn--s', href: lk, target: '_blank', rel: 'noopener', text: 'Join the meeting' }) : null)); };
  const place = (ms) => { ms.forEach((m) => { if (els.has(m.id)) return; const d = dayName(utc(m.created_at)); if (d !== lastSeenDay) { log.append(h('div', { class: 'wm-day' }, h('span', { text: d }))); lastSeenDay = d; }
    const ids = [...data.keys()]; const prev = data.get(ids[ids.length - 1]); const e = view(m, prev && dayName(utc(prev.created_at)) === d ? prev : null); data.set(m.id, m); els.set(m.id, e); log.append(e); last = Math.max(last, m.id); first = first ? Math.min(first, m.id) : m.id; }); };
  const loadOlder = async () => { if (!first) return; older.disabled = true; try { const d = await api('/rooms/chat?' + qstr + '&before=' + first); more = d.more; const keep = [...data.values()]; const from = log.scrollHeight - log.scrollTop;
      els.clear(); data.clear(); lastSeenDay = ''; first = 0; log.replaceChildren(older); place([...d.messages, ...keep]); older.hidden = !more; if (state) applyState(state); log.scrollTop = log.scrollHeight - from; } catch (e) { toast(t('Not loaded'), e.message, 'bad'); } finally { older.disabled = false; } };

  /* what can be done with a message */
  const menu = (m, at) => {
    const mine = m.author.id === me, can = !state || state.can_post, pinned = state && state.pins.some((p) => p.id === m.id), mineR = Object.entries(reactsOf(m.id)).find(([, v]) => v[1]);
    sheet(at, h('div', { class: 'wm-emo' }, Object.entries(REACTS).map(([k, e]) => h('button', { type: 'button', class: mineR && mineR[0] === k ? 'is-mine' : '', 'aria-label': t(k), onclick: () => { sheetClose(); react(m.id, mineR && mineR[0] === k ? '' : k); } }, e))),
      can ? act(icon('send', 18), t('Reply'), () => startReply(m)) : null,
      m.body ? act(icon('copy', 18), t('Copy'), async () => { try { await navigator.clipboard.writeText(m.body); toast(t('Copied'), '', 'ok'); } catch { toast(t('Not copied'), '', 'bad'); } }) : null,
      mine || R.can_moderate ? act(icon('eye', 18), t('Who has seen it'), () => seenBy(m)) : null,
      R.can_moderate ? act(svg(I.pushpin, 18), pinned ? t('Unpin') : t('Pin'), async () => { try { await api(`/rooms/msg/${m.id}/pin`, { on: !pinned }); await poll(true); } catch (e) { toast(t('Not changed'), e.message, 'bad'); } }) : null,
      !mine ? act(icon('shield', 18), t('Report'), () => report(m)) : null,
      m.can_remove ? act(icon('trash', 18), t('Delete for everyone'), () => sheet(null, h('b', { class: 'wm-sheet__h', text: t('Delete this message for everyone?') }), act(icon('trash', 18), t('Delete'), async () => { try { await api(`/rooms/msg/${m.id}/remove`, {}); gone(m.id); } catch (e) { toast(t('Not removed'), e.message, 'bad'); } }, true), act(svg(I.close, 18), t('Cancel'), () => {})), true) : null);
  };
  const gone = (id) => { const e = els.get(id); if (!e || e._gone) return; e._gone = true; const b = e.querySelector('.wm-b'); if (b) b.replaceChildren(h('p', { class: 'wm-gone' }, '🚫 ', t('This message was deleted'))); e._p = null; };
  const report = (m) => { const why = h('input', { class: 'input', placeholder: t('Why are you reporting it? (optional)'), 'aria-label': t('Why are you reporting it?') });
    sheet(null, h('b', { class: 'wm-sheet__h', text: t('Report this message to the group\'s leaders and WODDI HQ') }), why, h('button', { class: 'btn btn--primary', type: 'button', onclick: async () => { try { await api(`/rooms/msg/${m.id}/report`, { reason: why.value }); sheetClose(); toast(t('Reported'), t('The group\'s leaders and WODDI HQ will review it.'), 'ok'); } catch (e) { toast(t('Not reported'), e.message, 'bad'); } } }, t('Send the report'))); };
  const seenBy = async (m) => { let d; try { d = await api(`/rooms/msg/${m.id}/seen`); } catch (e) { toast(t('Not loaded'), e.message, 'bad'); return; }
    sheet(null, h('b', { class: 'wm-sheet__h', text: tf('Seen by {1} of {2}', d.seen.length, d.of) }), d.alerted !== null ? h('small', { class: 'faint', text: tf('{1} phones were alerted', d.alerted) }) : null, h('div', { class: 'wm-people' }, d.seen.length ? d.seen.map((x) => h('div', {}, avatarOn(x, 32), h('span', { text: full(x) }))) : h('p', { class: 'faint', text: t('Nobody has opened it yet.') }))); };

  /* pins, rule, ticks, polls, reactions: refreshed as the group is used */
  const pinBar = h('button', { class: 'wm-pinbar', type: 'button', hidden: true }); const rule = h('div', { class: 'wm-rule', hidden: true }); let pinAt = 0;
  const applyState = (S) => {
    state = S; pinBar.hidden = !S.pins.length; if (S.pins.length) { const p = S.pins[pinAt % S.pins.length]; pinBar.replaceChildren(svg(I.pushpin, 15), h('span', {}, h('b', { text: S.pins.length > 1 ? tf('Pinned {1} of {2}', pinAt % S.pins.length + 1, S.pins.length) : t('Pinned') }), h('small', { text: p.text }))); pinBar.onclick = () => { jump(p.id); pinAt++; applyState(state); }; }
    (S.gone || []).forEach(gone);
    els.forEach((e, id) => { const p = e._p; if (!p) return; p.pin.hidden = !S.pins.some((x) => x.id === id); drawReacts(p.reacts, id); if (p.poll && S.polls[id]) drawPoll(p.poll, data.get(id), S.polls[id]);
      if (p.tick && S.seen[id] !== undefined) { const n = S.seen[id], all = S.of > 0 && n >= S.of; if (p.tick._n !== n) { p.tick._n = n; p.tick.replaceChildren(svg(n ? I.ticks : I.tick, 16)); p.tick.classList.toggle('is-all', all); const w = tf('Seen by {1} of {2}', n, S.of); p.tick.title = w; p.tick.setAttribute('aria-label', w); } } });
    rule.hidden = S.can_post; rule.textContent = S.can_post ? '' : t(S.why_not); compose.hidden = !S.can_post; muted.hidden = !S.quiet;
  };
  const poll = async (force) => { if (!log.isConnected) { stop(); return; } if ((document.hidden && !force) || busy) return; busy = true; tick++; if (tick % 5 === 0) side();
    try { const stay = atEnd(); const d = await api('/rooms/chat?' + qstr + '&after=' + last + (force || tick % 3 === 0 ? '' : '&light=1')); if (d.messages.length) { const none = log.querySelector('.wm-hello'); if (none) none.remove(); place(d.messages); } if (d.state) applyState(d.state);
      if (d.messages.length) { if (stay || d.messages.some((m) => m.author.id === me)) toEnd(); else jumpBtn.hidden = false; } } catch { /* the next check tries again */ } finally { busy = false; } };
  const onPush = (e) => { if (e.data && e.data.type === 'wdos:push') poll(true); }; const onVis = () => { if (!document.hidden) poll(true); };
  const vv = window.visualViewport; const fit = () => { if (!vv || window.innerWidth > 900) { wrap.style.height = ''; wrap.style.top = ''; return; } wrap.style.height = vv.height + 'px'; wrap.style.top = vv.offsetTop + 'px'; };
  const stop = () => { clearInterval(timer); if (navigator.serviceWorker) navigator.serviceWorker.removeEventListener('message', onPush); document.removeEventListener('visibilitychange', onVis); if (vv) { vv.removeEventListener('resize', fit); vv.removeEventListener('scroll', fit); } sheetClose(); };

  /* writing */
  const text = h('textarea', { rows: 1, placeholder: t('Message'), 'aria-label': t('Message') }); const grow = () => { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 132) + 'px'; goBtn(); };
  const replyBar = h('div', { class: 'wm-replying', hidden: true }); const tray = h('div', { class: 'wm-tray', hidden: true }); const suggest = h('div', { class: 'wm-suggest', hidden: true }); const emo = h('div', { class: 'wm-emoji', hidden: true }, EMOJI.map((e) => h('button', { type: 'button', onclick: () => { put(e); } }, e)));
  const put = (s) => { const a = text.selectionStart, b = text.selectionEnd; text.value = text.value.slice(0, a) + s + text.value.slice(b); text.selectionStart = text.selectionEnd = a + s.length; grow(); if (!isTouch()) text.focus(); };
  const startReply = (m) => { replyTo = m; replyBar.hidden = false; replyBar.replaceChildren(h('span', {}, h('b', { text: full(m.author) }), h('small', { text: (m.body || '📎 ' + t('File or voice note')).slice(0, 120) })), h('button', { type: 'button', 'aria-label': t('Cancel'), onclick: noReply }, svg(I.close, 18))); text.focus(); }; const noReply = () => { replyTo = null; replyBar.hidden = true; };
  const drawTray = () => { tray.hidden = !files.length; tray.replaceChildren(...files.map((f, i) => h('span', {}, svg(/^image|^video/.test(f.mime) ? I.pic : I.doc, 16), h('b', { text: f.name }), h('button', { type: 'button', 'aria-label': t('Remove'), onclick: () => { files.splice(i, 1); drawTray(); } }, svg(I.close, 14))))); goBtn(); };
  const send = async (over = {}) => { const body = text.value; if (!over.files && !body.trim() && !files.length) return; go1.disabled = true;
    const men = [...mentions.entries()].filter(([, nm]) => body.includes('@' + nm)).map(([id]) => id);
    try { await api('/rooms/chat', { ...params, body, files: files.map((f) => f.id), reply_to: replyTo ? replyTo.id : null, mentions: men, ...over }); if (!over.files) { text.value = ''; files.length = 0; mentions.clear(); drawTray(); } noReply(); emo.hidden = true; grow(); busy = false; await poll(true); }
    catch (e) { toast(t('Not sent'), e.message, 'bad'); } finally { go1.disabled = false; } };
  const upload = async (list) => { for (const f of list) { if (f.size > 15 * 1048576) { toast(t('That file is too large'), t('The limit is 15 MB. Share a longer video as a link.'), 'bad'); continue; } if (files.length >= 6) { toast(t('Six files at a time'), '', 'info'); break; }
    const st = h('span', { class: 'is-up' }, h('i', { class: 'spin' }), h('b', { text: f.name })); tray.hidden = false; tray.append(st); try { const r = await api('/files', { name: f.name, data: await packFile(f, (p) => { st.lastChild.textContent = `${f.name} ${p}%`; }), purpose: 'room' }); files.push(r.file); } catch (e) { toast(t('Not uploaded'), e.message, 'bad'); } drawTray(); } };
  const picker = (accept) => { const i = h('input', { type: 'file', accept, multiple: true, hidden: true }); i.addEventListener('change', () => { upload([...i.files]); i.remove(); }); wrap.append(i); i.click(); };
  text.addEventListener('paste', (e) => { const f = [...(e.clipboardData ? e.clipboardData.files : [])]; if (f.length) { e.preventDefault(); upload(f); } });
  log.addEventListener('dragover', (e) => e.preventDefault()); log.addEventListener('drop', (e) => { e.preventDefault(); if (state && state.can_post) upload([...e.dataTransfer.files]); });
  /* @ suggests the people in the group */
  text.addEventListener('input', () => { grow(); const m = text.value.slice(0, text.selectionStart).match(/(?:^|\s)@([^\s@]{0,20})$/); if (!m) { suggest.hidden = true; return; } const w = m[1].toLowerCase(); const found = R.members.filter((p) => p.id !== me && full(p).toLowerCase().includes(w)).slice(0, 6); suggest.hidden = !found.length;
    suggest.replaceChildren(...found.map((p) => h('button', { type: 'button', onclick: () => { const a = text.selectionStart, cut = a - m[1].length; mentions.set(p.id, full(p)); text.value = text.value.slice(0, cut) + full(p) + ' ' + text.value.slice(a); suggest.hidden = true; text.focus(); grow(); } }, avatarOn(p, 30), h('span', {}, h('b', { text: full(p) }), h('small', { text: t(p.title) }))))); });
  text.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !isTouch()) { e.preventDefault(); if (!suggest.hidden) suggest.firstChild.click(); else send(); } if (e.key === 'Escape') { suggest.hidden = true; noReply(); } });
  /* a poll, a meeting, minutes */
  const field = (label, el) => h('label', { class: 'wm-f' }, h('span', { text: label }), el);
  const newPoll = () => { const qn = h('input', { class: 'input', maxlength: 300, 'aria-label': t('Question') }), opts = h('div', { class: 'wm-f' }); const addO = () => { if (opts.children.length < 6) opts.append(h('input', { class: 'input', maxlength: 120, placeholder: tf('Choice {1}', opts.children.length + 1), 'aria-label': tf('Choice {1}', opts.children.length + 1) })); }; addO(); addO();
    sheet(null, h('b', { class: 'wm-sheet__h', text: t('New poll') }), field(t('Question'), qn), opts, h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: addO }, t('Add a choice')), h('button', { class: 'btn btn--primary', type: 'button', onclick: async () => { try { await api('/rooms/poll', { ...params, question: qn.value, options: [...opts.children].map((i) => i.value) }); sheetClose(); busy = false; await poll(true); } catch (e) { toast(t('Poll not sent'), e.message, 'bad'); } } }, t('Send the poll'))); };
  const newMeet = () => { const ti = h('input', { class: 'input', maxlength: 190 }), at = h('input', { class: 'input', type: 'datetime-local' }), li = h('input', { class: 'input', type: 'url', placeholder: 'https://' });
    sheet(null, h('b', { class: 'wm-sheet__h', text: t('New meeting') }), field(t('What is it about?'), ti), field(t('Day and time (your time)'), at), field(t('Meeting link (Zoom, Google Meet or WDOS Live)'), li), h('button', { class: 'btn btn--primary', type: 'button', onclick: async () => { const d = new Date(at.value); try { await api('/rooms/meet', { ...params, title: ti.value, at: isNaN(d) ? '' : d.toISOString(), link: li.value.trim() }); sheetClose(); busy = false; await poll(true); } catch (e) { toast(t('Meeting not sent'), e.message, 'bad'); } } }, t('Send to the group'))); };
  const newMinutes = () => { const tx = h('textarea', { class: 'input', rows: 6, placeholder: t('What was agreed, who will do it, and by when') }); let mf = null; const nm = h('small', { class: 'faint' });
    sheet(null, h('b', { class: 'wm-sheet__h', text: t('Meeting minutes') }), field(t('Minutes'), tx), uploadButton(t('Attach the minutes'), 'room', async (f) => { mf = f; nm.textContent = f.name; }), nm, h('button', { class: 'btn btn--primary', type: 'button', onclick: async () => { try { await api('/rooms/chat', { ...params, body: tx.value, files: mf ? [mf.id] : [], tag: 'minutes' }); sheetClose(); busy = false; await poll(true); } catch (e) { toast(t('Not sent'), e.message, 'bad'); } } }, t('Send to the group'))); };
  const plus = h('button', { class: 'wm-ib', type: 'button', 'aria-label': t('Attach'), onclick: () => sheet(plus, h('div', { class: 'wm-grid' }, [
    ['pic', svg(I.pic, 24), t('Photo or video'), () => picker('image/*,video/mp4,video/webm')], ['doc', svg(I.doc, 24), t('Document'), () => picker('.pdf,.doc,.docx,.xlsx,.pptx,.csv,.mp3,.m4a')], ['poll', icon('chart', 24), t('Poll'), newPoll],
    R.is_leader ? ['meet', icon('calendar', 24), t('Meeting'), newMeet] : null, R.is_leader ? ['min', icon('book', 24), t('Minutes'), newMinutes] : null, ['inv', icon('link', 24), t('Invite'), () => invite(R, qstr)]].filter(Boolean).map(([c, ic, l, fn]) => h('button', { type: 'button', class: 'is-' + c, onclick: () => { sheetClose(); fn(); } }, h('i', {}, ic), h('span', { text: l }))))) }, svg(I.clip, 22));
  /* the round button: a microphone until something is written, then a paper plane */
  const go1 = h('button', { class: 'wm-go', type: 'button' }); const canRec = !!(navigator.mediaDevices && window.MediaRecorder); let rec = null, chunks = [], recT = null, secs = 0, keepRec = true;
  const goBtn = () => { const has = text.value.trim() || files.length || rec || !canRec; go1.replaceChildren(has ? svg(I.send, 22, true) : icon('mic', 22)); go1.setAttribute('aria-label', has ? t('Send') : t('Record a voice note')); };
  const recBar = h('div', { class: 'wm-rec', hidden: true }); const recTime = h('b', { text: '0:00' }); recBar.append(h('i'), recTime, h('span', { text: t('Recording…') }), h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { keepRec = false; if (rec) rec.stop(); } }, icon('trash', 16), t('Cancel')));
  const record = async () => { let stream; try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { toast(t('The microphone is not available'), t('Allow WDOS to use the microphone in your browser settings.'), 'bad'); return; }
    const type = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].find((x) => MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(x)) || ''; rec = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 24000 } : {}); chunks = []; secs = 0; keepRec = true; recTime.textContent = '0:00';
    rec.ondataavailable = (e) => e.data.size && chunks.push(e.data);
    rec.onstop = async () => { clearInterval(recT); stream.getTracks().forEach((x) => x.stop()); const mime = (rec.mimeType || 'audio/webm').split(';')[0]; rec = null; recBar.hidden = true; pill.hidden = false; goBtn(); const blob = new Blob(chunks, { type: mime }); if (!keepRec || blob.size < 800) return;
      go1.disabled = true; try { const r = await api('/files', { name: `voice-note.${mime.includes('mp4') ? 'm4a' : mime.includes('ogg') ? 'ogg' : 'webm'}`, data: await packFile(new File([blob], 'voice-note', { type: mime }), () => {}), purpose: 'room' }); await send({ body: '', files: [r.file.id], mentions: [] }); } catch (e) { toast(t('Voice note not sent'), e.message, 'bad'); } finally { go1.disabled = false; } };
    rec.start(); recBar.hidden = false; pill.hidden = true; goBtn(); recT = setInterval(() => { secs++; recTime.textContent = `${Math.floor(secs / 60)}:${String(secs % 60).padStart(2, '0')}`; if (secs >= 120 && rec) rec.stop(); }, 1000); };
  go1.addEventListener('click', () => { if (rec) rec.stop(); else if (text.value.trim() || files.length) send(); else if (canRec) record(); });
  const pill = h('div', { class: 'wm-pill' }, h('button', { class: 'wm-ib', type: 'button', 'aria-label': t('Emoji'), onclick: () => { emo.hidden = !emo.hidden; } }, svg(I.smile, 23)), text, plus);
  const compose = h('div', { class: 'wm-compose' }, suggest, emo, replyBar, tray, h('div', { class: 'wm-line' }, pill, recBar, go1)); goBtn();

  /* the bar at the top */
  const muted = h('span', { class: 'wm-muted', hidden: true, title: t('Muted') }, svg(I.mute, 15)); const online = R.online > 0 ? ' · ' + tf('{1} online', R.online) : '';
  const find = () => { const i = h('input', { class: 'input', type: 'search', placeholder: t('Search this group'), 'aria-label': t('Search this group') }), out = h('div', { class: 'wm-found' }); let w; i.addEventListener('input', () => { clearTimeout(w); w = setTimeout(async () => { if (i.value.trim().length < 2) { out.replaceChildren(); return; } try { const d = await api('/rooms/search?' + qstr + '&q=' + encodeURIComponent(i.value.trim()));
    out.replaceChildren(...(d.found.length ? d.found.map((x) => h('button', { type: 'button', onclick: () => { sheetClose(); jump(x.id); } }, h('b', { text: x.by }), h('small', { text: listTime(x.at) }), h('span', { text: x.text }))) : [h('p', { class: 'faint', text: t('Nothing found') })])); } catch { /* typing goes on */ } }, 300); }); sheet(null, h('b', { class: 'wm-sheet__h', text: t('Search this group') }), i, out); i.focus(); };
  const top = h('header', { class: 'wm-top' }, h('a', { class: 'wm-ib wm-back', href: '#/rooms', 'aria-label': t('All my groups') }, svg(I.back, 24)), h('a', { class: 'wm-top__g', href: info }, groupPic(R, 42), h('span', {}, h('b', { text: groupTitle(R) }), h('small', { text: tf('{1} people', R.members.length) + online + ' · ' + t('tap for group info') }))), muted,
    h('button', { class: 'wm-ib', type: 'button', 'aria-label': t('Search this group'), onclick: find }, icon('search', 21)), h('a', { class: 'wm-ib', href: info, 'aria-label': t('Group info') }, icon('users', 21)));
  pane.replaceChildren(top, pinBar, h('div', { class: 'wm-mid' }, log, jumpBtn), rule, compose);
  try { const d = await api('/rooms/chat?' + qstr); more = d.more; log.append(older); older.hidden = !more; if (!d.messages.length) log.append(h('div', { class: 'wm-hello' }, h('b', { text: groupTitle(R) }), h('p', { text: R.aud === 'all' ? t('Every registered member here and their leaders are in this group. Say hello.') : t('The leaders serving here are in this group. Say hello.') }))); place(d.messages); applyState(d.state); } catch (e) { log.replaceChildren(empty('x', 'The chat did not open', e.message)); return; }
  log.append(h('div', { class: 'wm-priv' }, icon('eye', 13), ' ', t('WODDI HQ can see this group, to keep everyone safe.'))); log.prepend(log.lastChild);
  requestAnimationFrame(() => { log.scrollTop = log.scrollHeight; }); setTimeout(() => { if (!q.get('m')) log.scrollTop = log.scrollHeight; }, 350); if (q.get('m')) jump(Number(q.get('m')));
  if (navigator.serviceWorker) navigator.serviceWorker.addEventListener('message', onPush); document.addEventListener('visibilitychange', onVis); if (vv) { vv.addEventListener('resize', fit); vv.addEventListener('scroll', fit); fit(); }
  timer = setInterval(poll, 3000);
}

/** Bring someone new: her link opens registration; when she finishes, her country's group is waiting for her. */
async function invite(R, qstr) {
  let d; try { d = await api('/rooms/invite?' + qstr); } catch (e) { toast(t('Not loaded'), e.message, 'bad'); return; }
  const url = location.origin + '/' + d.path; const words = tf('Join {1} on WDOS. Register here and our group opens for you: {2}', d.name, url); const wa = 'https://wa.me/?text=' + encodeURIComponent(words);
  sheet(null, h('b', { class: 'wm-sheet__h', text: t('Invite someone to register') }), h('p', { class: 'faint', style: 'margin:0', text: t('Send her this link. When she finishes registering, she joins the group by herself.') }), h('div', { class: 'wm-url' }, url),
    navigator.share ? act(icon('share', 18), t('Share the link'), () => navigator.share({ text: words }).catch(() => {})) : null, h('a', { class: 'wm-act', href: wa, target: '_blank', rel: 'noopener', onclick: () => setTimeout(sheetClose, 100) }, icon('send', 18), h('span', { text: t('Send it on WhatsApp') })),
    act(icon('copy', 18), t('Copy the invitation'), async () => { try { await navigator.clipboard.writeText(words); toast(t('Copied'), '', 'ok'); } catch { toast(t('Not copied'), '', 'bad'); } }));
}

/** Everything about a group: who is in it, what was shared, alerts, who may post, reports, its forum. */
async function groupPage(root, params, qstr, tab, q) {
  const body = h('div', { style: 'display:grid;gap:16px;grid-template-columns:minmax(0,1fr)' }); const head = h('div', { class: 'card' }, h('div', { class: 'card__body' }, sk.rows(1)));
  root.append(h('a', { class: 'btn btn--ghost btn--s', href: '#/rooms/r?' + qstr, style: 'justify-self:start;margin-bottom:12px', text: 'Back to the chat' }), head, body);
  let R; try { R = (await api('/rooms/room?' + qstr)).room; } catch (e) { head.replaceChildren(h('div', { class: 'card__body' }, empty('send', 'This group did not open', e.message))); return; }
  const again = () => go(roomUrl(R.network, R.place, { tab: 'info', t: String(Date.now()) }));
  head.replaceChildren(h('div', { class: 'card__body wi-head' }, groupPic(R, 76), h('h2', { class: 'display', text: groupTitle(R) }), h('small', { class: 'faint', text: tf('{1} people · {2} online now', R.members.length, R.online) }),
    h('div', { class: 'seg rtabs', role: 'tablist' }, [['chat', 'Chat'], ['info', 'Group info'], R.aud === 'all' ? null : ['forum', 'Forum']].filter(Boolean).map(([k, l]) => h('a', { role: 'tab', class: 'seg__a', 'aria-pressed': String(k === tab), href: k === 'chat' ? '#/rooms/r?' + qstr : roomUrl(R.network, R.place, { tab: k }), text: l })))));
  const remove = async (m) => { if (!confirm(t('Remove this message from the room?'))) return; try { await api(`/rooms/msg/${m.id}/remove`, {}); toast(t('Removed'), '', 'ok'); refresh(); } catch (e) { toast(t('Not removed'), e.message, 'bad'); } };
  let refresh = () => {};
  if (tab === 'forum') {
    const topicId = q.get('topic');
    if (topicId) {
      const tb = h('div', {}, sk.rows(3)); body.append(h('a', { class: 'btn btn--ghost btn--s', href: roomUrl(R.network, R.place, { tab: 'forum' }), style: 'justify-self:start', text: 'All topics' }), tb);
      refresh = async () => {
        let d; try { d = await api('/rooms/topic/' + encodeURIComponent(topicId)); } catch (e) { tb.replaceChildren(empty('x', 'This topic did not open', e.message)); return; }
        const T = d.topic;
        tb.replaceChildren(card(T.title, tf('Started by {1} {2}, {3}', T.author.first_name, T.author.last_name, fmtDate(T.created_at)), h('div', { style: 'display:grid;gap:14px' },
          h('div', { class: 'rm-bubble' }, T.body ? h('p', {}, linkify(T.body)) : null, filesView(T.files), T.can_remove ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', style: 'justify-self:start', onclick: () => remove(T) }, t('Remove the topic')) : null),
          h('b', { text: tf('{1} replies', d.replies.length) }), h('div', { class: 'rm-chat', style: 'max-height:none' }, d.replies.map((m) => msgView(m, remove, m.author.id === app.user.id))),
          composer('Write your reply', async (x) => { await api(`/rooms/topic/${T.id}/reply`, { body: x.body, files: x.files }); refresh(); }, { rows: 3 }))));
      };
      refresh(); return;
    }
    const list = h('div', { class: 'rm-list' }, sk.rows(3));
    body.append(card('Start a topic', 'For plans, reports and questions the whole region should see and come back to. Everyone in the room is told.', composer('What is it about?', async (x) => { const r = await api('/rooms/forum', { ...params, title: x.title, body: x.body, files: x.files }); go(roomUrl(R.network, R.place, { tab: 'forum', topic: r.id })); }, { title: true, rows: 4 })),
      card('Topics', null, list));
    refresh = async () => {
      let d; try { d = await api('/rooms/forum?' + qstr); } catch (e) { list.replaceChildren(empty('x', 'The forum did not open', e.message)); return; }
      list.replaceChildren(...(d.topics.length ? d.topics.map((T) => h('button', { class: 'rm-topic', type: 'button', onclick: () => go(roomUrl(R.network, R.place, { tab: 'forum', topic: T.id })) },
        h('b', { text: T.title }), h('small', { class: 'faint', text: tf('{1} {2} · {3} replies · last {4}', T.author.first_name, T.author.last_name, T.replies, agoIn(T.last_at)) }), T.files.length ? h('small', { class: 'faint', text: tf('{1} file(s) attached', T.files.length) }) : null))
        : [empty('book', 'No topic yet', 'Start the first one above.')]));
    };
    refresh(); return;
  }

  /* group info */
  let S = null; try { S = (await api('/rooms/chat?' + qstr + '&after=999999999999')).state; } catch { S = null; }
  const quiet = h('input', { type: 'checkbox', checked: !!(S && S.quiet) }); quiet.addEventListener('change', async () => { try { await api('/rooms/quiet', { ...params, on: quiet.checked }); toast(quiet.checked ? t('Alerts are off for this group') : t('Alerts are on for this group'), quiet.checked ? t('You are still told when someone mentions you.') : '', 'ok'); } catch (e) { quiet.checked = !quiet.checked; toast(t('Not changed'), e.message, 'bad'); } });
  const mode = R.can_moderate ? h('select', { class: 'input', 'aria-label': t('Who can send messages') }, h('option', { value: 'open', text: t('Everyone in the group') }), h('option', { value: 'announce', text: t('Only the group\'s leaders') }), h('option', { value: 'locked', text: t('Locked: only WODDI HQ'), disabled: !R.is_hq })) : null;
  if (mode) { mode.value = R.mode; mode.addEventListener('change', async () => { try { await api('/rooms/mode', { ...params, mode: mode.value }); toast(t('Saved'), '', 'ok'); } catch (e) { toast(t('Not changed'), e.message, 'bad'); mode.value = R.mode; } }); }
  body.append(h('div', { class: 'card' }, h('div', { class: 'card__body wi-set' }, h('button', { class: 'btn btn--primary', type: 'button', onclick: () => invite(R, qstr) }, icon('plus', 18), t('Invite someone')), h('label', { class: 'wi-sw' }, h('span', {}, h('b', { text: t('Mute alerts from this group') }), h('small', { class: 'faint', text: t('Mentions still reach you.') })), quiet),
    mode ? h('label', { class: 'wi-sw' }, h('b', { text: t('Who can send messages') }), mode) : null)));
    if (R.can_moderate && R.reports) {
      const act = async (r, action) => { try { await api(`/rooms/reports/${r.id}`, { action }); toast(action === 'remove' ? t('Message removed') : t('Report closed, message kept'), '', 'ok'); again(); } catch (e) { toast(t('Not done'), e.message, 'bad'); } };
      body.append(card(tf('Reported messages ({1})', R.reports.length), 'Messages that people in this room reported. Keep them, or remove them from the room.', R.reports.length ? h('div', { class: 'list' }, R.reports.map((r) => h('div', { style: 'display:grid;gap:6px' },
        h('small', { class: 'faint', text: tf('Written by {1} · reported by {2} · {3}', r.author, r.by, agoIn(r.at)) }), h('p', { style: 'margin:0', text: r.removed ? t('This message was removed') : r.text }), r.reason ? h('small', { text: tf('Reason: {1}', r.reason) }) : null,
        h('div', { style: 'display:flex;gap:8px' }, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => act(r, 'keep') }, t('Keep it')), h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => act(r, 'remove') }, t('Remove it'))))))
        : empty('check', 'Nothing reported', 'Reports from this room appear here.')));
    }

  const shared = h('div', {}, sk.rows(2)); body.append(card('Shared in this group', 'Minutes, documents, photos, voice notes and links, newest first.', shared));
  api('/rooms/media?' + qstr).then((d) => { const pics = d.files.filter((f) => /^(image|video)\//.test(f.mime)), docs = d.files.filter((f) => !/^(image|video)\//.test(f.mime)); let on = d.minutes.length ? 'min' : pics.length ? 'pics' : docs.length ? 'docs' : 'links'; const out = h('div');
    const line = (ic, title, sub, href) => h('a', { class: 'wi-line', href, target: '_blank', rel: 'noopener' }, ic, h('span', {}, h('b', { text: title }), h('small', { class: 'faint', text: sub })));
    const draw = () => out.replaceChildren(on === 'pics' ? (pics.length ? h('div', { class: 'wi-pics' }, pics.map((f) => h('a', { href: '/api/files/' + f.id, target: '_blank', rel: 'noopener' }, /^image/.test(f.mime) ? h('img', { src: '/api/files/' + f.id, alt: f.name, loading: 'lazy' }) : h('span', {}, icon('play', 26))))) : empty('camera', 'No photo yet', 'Photos and videos sent in the group appear here.'))
      : on === 'docs' ? (docs.length ? h('div', {}, docs.map((f) => line(/^audio/.test(f.mime) ? icon('mic', 20) : svg(I.doc, 20), f.name, `${kb(f.size)} · ${f.by} · ${agoIn(f.at)}`, '/api/files/' + f.id + '?dl=1'))) : empty('book', 'No document yet', 'Documents and voice notes sent in the group appear here.'))
      : on === 'links' ? (d.links.length ? h('div', {}, d.links.map((l) => line(icon('link', 20), l.url.replace(/^https?:\/\//, '').slice(0, 80), `${l.by} · ${agoIn(l.at)}`, l.url))) : empty('link', 'No link yet', 'Links sent in the group appear here.'))
      : (d.minutes.length ? h('div', {}, d.minutes.map((m) => h('div', { class: 'wi-min' }, h('small', { class: 'faint', text: `${m.by} · ${fmtDate(m.at)}` }), m.text ? h('p', { text: m.text }) : null, filesView(m.files), h('a', { class: 'btn btn--ghost btn--s', href: roomUrl(R.network, R.place, { m: m.id }), text: 'Open in the chat' })))) : empty('book', 'No minutes yet', 'Leaders add minutes from the attach button in the chat.')));
    const seg = h('div', { class: 'seg' }, [['min', tf('Minutes ({1})', d.minutes.length)], ['pics', tf('Photos ({1})', pics.length)], ['docs', tf('Documents ({1})', docs.length)], ['links', tf('Links ({1})', d.links.length)]].map(([k, l]) => h('button', { class: 'seg__a', type: 'button', 'aria-pressed': String(k === on), onclick: (e) => { on = k; [...seg.children].forEach((b) => b.setAttribute('aria-pressed', String(b === e.currentTarget))); draw(); } }, l))); shared.replaceChildren(h('div', { style: 'display:grid;gap:12px' }, seg, out)); draw(); }).catch((e) => shared.replaceChildren(empty('x', 'Not loaded', e.message)));
    const muted = new Map((R.mutes || []).map((x) => [x.user_id, x]));
    const muteRow = (m) => {
      if (!R.can_moderate || m.id === app.user.id) return null;
      const mu = muted.get(m.id);
      if (mu) return h('div', { style: 'display:flex;gap:6px;align-items:center;flex-wrap:wrap' }, h('small', { class: 'tag tag--bad', text: tf('Muted until {1}', fmtDate(mu.until)) }),
        h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => { try { await api('/rooms/mute', { ...params, user_id: m.id, days: 0 }); toast(t('She can post again'), '', 'ok'); again(); } catch (e) { toast(t('Not changed'), e.message, 'bad'); } } }, t('Lift the mute')));
      const days = h('select', { class: 'input', style: 'width:auto', 'aria-label': t('How long') }, (R.is_hq ? [1, 3, 7, 30, 90] : [1, 3, 7]).map((d) => h('option', { value: String(d), text: tf('{1} day(s)', d) })));
      const why = h('input', { class: 'input', style: 'width:auto;min-width:0;flex:1', placeholder: t('Reason'), 'aria-label': t('Reason') });
      return h('details', {}, h('summary', { class: 'faint', text: t('Mute in this room') }), h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;margin-top:6px' }, days, why,
        h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => { try { await api('/rooms/mute', { ...params, user_id: m.id, days: Number(days.value), reason: why.value }); toast(t('Muted'), t('She can still read the room.'), 'ok'); again(); } catch (e) { toast(t('Not muted'), e.message, 'bad'); } } }, t('Mute'))));
    };
    const box = h('div', { class: 'list' }); const find = h('input', { class: 'input', type: 'search', placeholder: t('Search people'), 'aria-label': t('Search people') }); let only = ''; let shown = 60;
    const waiting = R.members.filter((m) => !m.joined).length;
    const row = (m) => h('div', { style: 'flex-wrap:wrap' }, avatarOn(m, 42), h('div', { class: 'grow' }, h('b', { text: full(m) + (m.id === app.user.id ? ' · ' + t('You') : '') }), h('small', { text: [t(m.title), m.place].filter(Boolean).join(' · ') })),
      m.rank < 900 ? h('span', { class: 'tag', text: t('Leader') }) : null, R.can_moderate && !m.joined ? h('a', { class: 'btn btn--ghost btn--s', href: '#/inbox/to/' + m.id, text: 'Remind her' }) : null, R.is_leader && m.last_seen_at ? h('small', { class: 'faint', text: agoIn(m.last_seen_at) }) : null, muteRow(m));
    const draw = () => { const w = find.value.trim().toLowerCase(); const list = R.members.filter((m) => (!only || (only === 'wait' ? !m.joined : m.rank < 900)) && (full(m) + ' ' + m.place).toLowerCase().includes(w)); box.replaceChildren(...(list.length ? list.slice(0, shown).map(row) : [empty('users', 'Nobody found', '')]), ...(list.length > shown ? [h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { shown += 200; draw(); } }, tf('Show more ({1})', list.length - shown))] : [])); };
    find.addEventListener('input', draw);
    const seg = h('div', { class: 'seg' }, [['', 'Everyone'], ['lead', 'Leaders'], R.can_moderate && waiting ? ['wait', tf('Not signed in yet ({1})', waiting)] : null].filter(Boolean).map(([k, l]) => h('button', { class: 'seg__a', type: 'button', 'aria-pressed': String(k === only), onclick: (e) => { only = k; [...seg.children].forEach((b) => b.setAttribute('aria-pressed', String(b === e.currentTarget))); draw(); } }, t(l))));
    body.append(card(tf('People ({1})', R.members.length), 'Green: online now. Phone numbers and emails are never shown here.', h('div', { style: 'display:grid;gap:12px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, find, seg), box))); draw();

}

/* v109.134: HQ sees every country room in both networks (Africa and diaspora), how alive each is, and every report. Any room opens in full. */
async function hqRooms(root) {
  const box = h('div', { style: 'display:grid;gap:16px' }, sk.rows(5)); root.append(box);
  let d; try { d = await api('/hq/rooms'); } catch (e) { box.replaceChildren(empty('x', 'Country groups did not load', e.message)); return; }
  const S = d.summary; let net = '', only = '', kind = '';
  const tile = (n, l) => h('div', { class: 'stat' }, h('b', { class: 'stat__n', text: String(n) }), h('small', { text: t(l) }));
  const list = h('div', { class: 'list' });
  const draw = () => {
    const rows = d.rooms.filter((r) => r.depth === 1 && (!net || r.network === net) && (!kind || (kind === 'all') === (r.aud === 'all')) && (!only || (only === 'quiet' ? r.quiet : only === 'reports' ? r.open_reports > 0 : r.lead_quiet)));
    list.replaceChildren(...(rows.length ? rows.map((r) => h('a', { class: 'rm-item', href: r.url },
      groupPic(r, 40), h('div', { class: 'grow', style: 'min-width:0' }, h('b', { text: groupTitle(r) }),
        h('small', { class: 'faint', style: 'display:block', text: tf('{1} people · {2} messages this week · {3}', r.leaders, r.messages_7d, r.last_at ? tf('last {1}', agoIn(r.last_at)) : t('nothing said yet')) }),
        r.lead ? h('small', { class: 'faint', style: 'display:block', text: tf('Country leader: {1}', r.lead) }) : null),
      netTag(r.network), r.quiet ? h('span', { class: 'tag tag--bad', text: t('Quiet 14 days') }) : null, r.lead_quiet && !r.quiet ? h('span', { class: 'tag', text: t('Leader quiet') }) : null,
      r.mode !== 'open' ? h('span', { class: 'tag', text: r.mode === 'locked' ? t('Locked') : t('Leaders only') }) : null, r.open_reports ? h('span', { class: 'rm-badge', text: String(r.open_reports) }) : null))
      : [empty('check', 'No room matches', 'Change the filter above.')]));
  };
  const seg = (vals, cur, set) => h('div', { class: 'seg' }, vals.map(([v, l]) => h('button', { class: 'seg__a', type: 'button', 'aria-pressed': String(v === cur()), onclick: (e) => { set(v); [...e.target.parentNode.children].forEach((b) => b.setAttribute('aria-pressed', String(b === e.target))); draw(); } }, t(l))));
  const lower = d.rooms.filter((r) => r.depth > 1 && r.messages > 0);
  box.replaceChildren(
    card('Country groups', 'Every country group in WGMN and WNNN, in Africa and the diaspora. Tap a group to read the whole conversation, moderate it or post as HQ.',
      h('div', { style: 'display:grid;gap:14px' }, h('div', { class: 'stats' }, tile(S.country_rooms, 'Country groups'), tile(S.active_7d, 'Active this week'), tile(S.quiet, 'Quiet for 14 days'), tile(S.messages_7d, 'Messages this week'), tile(S.open_reports, 'Open reports')),
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, seg([['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], () => net, (v) => { net = v; }), seg([['', 'All groups'], ['all', 'Members'], ['lead', 'Leaders']], () => kind, (v) => { kind = v; }),
          seg([['', 'All'], ['quiet', 'Quiet'], ['lead', 'Leader quiet'], ['reports', 'Reported']], () => only, (v) => { only = v; })), list)),
    lower.length ? card('Other rooms with messages', 'State, LGA, ward and city rooms where something was said.', h('div', { class: 'list' }, lower.map((r) => h('a', { class: 'rm-item', href: r.url }, flag(r.place.cc),
      h('div', { class: 'grow' }, h('b', { text: `${r.name} · ${t(r.level)}` }), h('small', { class: 'faint', style: 'display:block', text: tf('{1} messages this week · {2}', r.messages_7d, r.last_at ? tf('last {1}', agoIn(r.last_at)) : '') })), netTag(r.network), r.open_reports ? h('span', { class: 'rm-badge', text: String(r.open_reports) }) : null)))) : null,
    card(tf('Open reports ({1})', d.reports.length), 'Messages reported by people in any room. Open the room to keep or remove each one.', d.reports.length ? h('div', { class: 'list' }, d.reports.map((r) => h('a', { class: 'rm-item', href: r.url, style: 'display:grid;gap:4px' },
      h('small', { class: 'faint', text: tf('Written by {1} · reported by {2} · {3}', r.author, r.by, agoIn(r.at)) }), h('span', { text: r.text }), r.reason ? h('small', { text: tf('Reason: {1}', r.reason) }) : null))) : empty('check', 'Nothing reported', 'Reports from every room appear here.')));
  draw();
}
