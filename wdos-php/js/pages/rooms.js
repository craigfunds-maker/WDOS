/* v109.47: region chats and forums. One room for every region (country, state or region, LGA or district, ward or community cluster) in
 * each network. Its members are the leaders serving there; the State Envoy joins her country and state rooms; HQ opens every room.
 * Chat: messages with links, documents, photos and videos. Forum: topics with replies, for things to keep and come back to.
 * The server decides who may open what; this page draws what it is given. */
import { h, t, tf, icon, avatarOn, card, sk, empty, agoIn, fmtDate, toast, linkify, netTag, flag } from '../ui.js';
import { api } from '../api.js';
import { app, go } from '../app.js';
import { uploadButton, packFile } from '../files.js';
import { mapUrl } from './leadmap.js';

const KEYS = ['network', 'cc', 'state', 'lga', 'comm'];
const qs = () => new URLSearchParams(location.hash.split('?')[1] || '');
export const roomUrl = (net, place, extra = {}) => { const p = new URLSearchParams({ network: net }); ['cc', 'state', 'lga', 'comm'].forEach((k) => place[k] && p.set(k, place[k])); Object.entries(extra).forEach(([k, v]) => v && p.set(k, v)); return '#/rooms/r?' + p.toString(); };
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
function msgView(m, onRemove, mine, x = null) {
  // v109.134: x carries the group features: reply, pin, report, vote, and a place for "seen by"
  const parts = {};
  const name = `${m.author.first_name} ${m.author.last_name}`;
  const quote = m.reply ? h('button', { class: 'rm-quote', type: 'button', onclick: () => x && x.jump(m.reply.id) }, h('b', { text: m.reply.by }), h('span', { text: m.reply.removed ? t('This message was removed') : m.reply.text })) : null;
  const poll = m.poll ? (parts.poll = h('div', { class: 'rm-poll' })) : null;
  if (poll && x) x.drawPoll(poll, m.id, m.poll);
  parts.seen = mine && x ? h('small', { class: 'faint rm-seen' }) : null;
  parts.pin = h('span', { class: 'rm-pinmark', hidden: !m.pinned }, icon('pin', 12), ' ', t('Pinned'));
  const acts = x ? h('div', { class: 'rm-acts' },
    h('button', { class: 'btn btn--ghost btn--s rm-replybtn', type: 'button', onclick: () => x.reply(m) }, t('Reply')),
    x.mod ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => x.pin(m, !parts.pin.hidden) }, parts.pinBtn = h('span', { text: m.pinned ? t('Unpin') : t('Pin') })) : null,
    !mine ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => x.report(m) }, t('Report')) : null,
    m.can_remove ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => onRemove(m) }, t('Remove')) : null)
    : (m.can_remove ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', style: 'justify-self:start', onclick: () => onRemove(m) }, t('Remove')) : null);
  const el = h('div', { class: 'rm-msg' + (mine ? ' is-me' : '') + (x && m.mentions && m.mentions.includes(x.me) ? ' is-mentioned' : ''), id: 'rm-' + m.id }, avatarOn(m.author, 34),
    h('div', { class: 'rm-bubble' }, h('small', {}, h('b', { text: name }), ' · ' + agoIn(m.created_at), ' ', parts.pin),
      quote, m.poll ? h('p', {}, h('b', { text: '📊 ' + m.body })) : (m.body ? h('p', {}, linkify(m.body)) : null), poll, filesView(m.files), parts.seen, acts));
  el._parts = parts; return el;
}
/** v109.134: a short voice note recorded in the browser, sent as an audio file. */
function voiceButton(onFile) {
  const can = !!(navigator.mediaDevices && window.MediaRecorder);
  const btn = h('button', { class: 'btn btn--quiet', type: 'button', 'aria-label': t('Record a voice note'), hidden: !can }, icon('mic', 18), h('span', { text: t('Voice note') }));
  let rec = null, chunks = [], timer = null, secs = 0;
  btn.addEventListener('click', async () => {
    if (rec) { rec.stop(); return; }
    let stream; try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { toast(t('The microphone is not available'), t('Allow WDOS to use the microphone in your browser settings.'), 'bad'); return; }
    const type = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].find((x) => MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(x)) || '';
    rec = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 24000 } : {}); chunks = []; secs = 0;
    rec.ondataavailable = (e) => e.data.size && chunks.push(e.data);
    rec.onstop = async () => {
      clearInterval(timer); stream.getTracks().forEach((tr) => tr.stop()); btn.lastChild.textContent = t('Voice note'); btn.classList.remove('is-rec');
      const mime = (rec.mimeType || 'audio/webm').split(';')[0]; rec = null;
      const blob = new Blob(chunks, { type: mime }); if (blob.size < 800) return;
      const ext = mime.includes('mp4') ? 'm4a' : mime.includes('ogg') ? 'ogg' : 'webm';
      btn.disabled = true; try { await onFile(new File([blob], `voice-note.${ext}`, { type: mime })); } finally { btn.disabled = false; }
    };
    rec.start(); btn.classList.add('is-rec');
    timer = setInterval(() => { secs++; btn.lastChild.textContent = tf('Recording {1}s · tap to send', secs); if (secs >= 120) rec && rec.stop(); }, 1000);
    btn.lastChild.textContent = tf('Recording {1}s · tap to send', 0);
  });
  return btn;
}

export async function render(root, params) {
  if (params.room) return room(root);
  if (params.hq) return hqRooms(root);
  const box = h('div', {}, sk.rows(4));
  root.append(card('Region chats and forums', 'One chat and one forum for each region you serve in. Everyone serving in the region is in it. Share links, documents, photos and videos.', box));
  let d; try { d = await api('/rooms'); } catch (e) { box.replaceChildren(empty('send', 'Region chats did not open', e.message)); return; }
  if (!d.rooms.length) { box.replaceChildren(empty('send', 'No region chat yet', d.is_hq ? 'Open any region on the leadership map and choose Region chat. Rooms where something was said appear here.' : 'Your region chats appear when WODDI HQ records your seat.', d.is_hq ? h('a', { class: 'btn btn--quiet btn--s', href: '#/leadmap', text: 'Open the leadership map' }) : null)); return; }
  box.replaceChildren(h('div', { class: 'rm-list' }, d.rooms.map((r) => h('a', { class: 'rm-item', href: roomUrl(r.network, r.place) },
    h('div', { class: 'nrow__ico' }, icon('users', 20)),
    h('div', { class: 'grow', style: 'min-width:0' }, h('b', { text: `${r.name} · ${t(r.level)}` }), h('small', { class: 'faint', style: 'display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap', text: r.last ? `${r.last.by}: ${r.last.text} · ${agoIn(r.last.at)}` : tf('{1} leaders · nothing said yet', r.members_count) })),
    netTag(r.network), r.unread ? h('span', { class: 'rm-badge', text: String(r.unread) }) : null))));
}

async function room(root) {
  const q = qs(); const params = {}; KEYS.forEach((k) => q.get(k) && (params[k] = q.get(k)));
  const tab = q.get('tab') || 'chat'; const qstr = new URLSearchParams(params).toString();
  const head = h('div', { class: 'card' }, h('div', { class: 'card__body' }, sk.rows(1))); const body = h('div', { style: 'display:grid;gap:16px' });
  root.append(h('a', { class: 'btn btn--ghost btn--s', href: '#/rooms', style: 'justify-self:start;margin-bottom:12px', text: 'All my region chats' }), head, body);
  let R; try { R = (await api('/rooms/room?' + qstr)).room; } catch (e) { head.replaceChildren(h('div', { class: 'card__body' }, empty('send', 'This region chat did not open', e.message))); return; }
  head.replaceChildren(h('div', { class: 'card__body', style: 'display:grid;gap:12px' },
    h('div', { style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' }, flag(R.place.cc), h('div', { class: 'grow' }, h('h2', { class: 'display', style: 'margin:0;font-size:24px', text: R.name }),
      h('small', { class: 'faint', text: tf('{1} · {2} leaders · {3} online now', t(R.level), R.members.length, R.online) })), netTag(R.network),
      h('a', { class: 'btn btn--ghost btn--s', href: mapUrl(R.place, { network: R.network }), text: 'See this region on the map' })),
    h('div', { class: 'seg rtabs', role: 'tablist' }, [['chat', 'Group chat'], ['forum', 'Forum'], ['people', tf('Members ({1})', R.members.length)]].map(([k, l]) => h('a', { role: 'tab', class: 'seg__a', 'aria-pressed': String(k === tab), href: roomUrl(R.network, R.place, { tab: k }), text: l })))));
  const remove = async (m) => { if (!confirm(t('Remove this message from the room?'))) return; try { await api(`/rooms/msg/${m.id}/remove`, {}); toast(t('Removed'), '', 'ok'); refresh(); } catch (e) { toast(t('Not removed'), e.message, 'bad'); } };
  let refresh = () => {};
  if (tab === 'people') {
    // v109.134: the room's leaders and HQ review reports and mute people here; every action is recorded
    if (R.can_moderate && R.reports) {
      const act = async (r, action) => { try { await api(`/rooms/reports/${r.id}`, { action }); toast(action === 'remove' ? t('Message removed') : t('Report closed, message kept'), '', 'ok'); go(roomUrl(R.network, R.place, { tab: 'people', t: String(Date.now()) })); } catch (e) { toast(t('Not done'), e.message, 'bad'); } };
      body.append(card(tf('Reported messages ({1})', R.reports.length), 'Messages that people in this room reported. Keep them, or remove them from the room.', R.reports.length ? h('div', { class: 'list' }, R.reports.map((r) => h('div', { style: 'display:grid;gap:6px' },
        h('small', { class: 'faint', text: tf('Written by {1} · reported by {2} · {3}', r.author, r.by, agoIn(r.at)) }), h('p', { style: 'margin:0', text: r.removed ? t('This message was removed') : r.text }), r.reason ? h('small', { text: tf('Reason: {1}', r.reason) }) : null,
        h('div', { style: 'display:flex;gap:8px' }, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => act(r, 'keep') }, t('Keep it')), h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => act(r, 'remove') }, t('Remove it'))))))
        : empty('check', 'Nothing reported', 'Reports from this room appear here.')));
    }
    const muted = new Map((R.mutes || []).map((x) => [x.user_id, x]));
    const muteRow = (m) => {
      if (!R.can_moderate || m.id === app.user.id) return null;
      const mu = muted.get(m.id);
      if (mu) return h('div', { style: 'display:flex;gap:6px;align-items:center;flex-wrap:wrap' }, h('small', { class: 'tag tag--bad', text: tf('Muted until {1}', fmtDate(mu.until)) }),
        h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => { try { await api('/rooms/mute', { ...params, user_id: m.id, days: 0 }); toast(t('She can post again'), '', 'ok'); go(roomUrl(R.network, R.place, { tab: 'people', t: String(Date.now()) })); } catch (e) { toast(t('Not changed'), e.message, 'bad'); } } }, t('Lift the mute')));
      const days = h('select', { class: 'input', style: 'width:auto', 'aria-label': t('How long') }, (R.is_hq ? [1, 3, 7, 30, 90] : [1, 3, 7]).map((d) => h('option', { value: String(d), text: tf('{1} day(s)', d) })));
      const why = h('input', { class: 'input', style: 'width:auto;min-width:0;flex:1', placeholder: t('Reason'), 'aria-label': t('Reason') });
      return h('details', {}, h('summary', { class: 'faint', text: t('Mute in this room') }), h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;margin-top:6px' }, days, why,
        h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => { try { await api('/rooms/mute', { ...params, user_id: m.id, days: Number(days.value), reason: why.value }); toast(t('Muted'), t('She can still read the room.'), 'ok'); go(roomUrl(R.network, R.place, { tab: 'people', t: String(Date.now()) })); } catch (e) { toast(t('Not muted'), e.message, 'bad'); } } }, t('Mute'))));
    };
    body.append(card('Who is in this room', 'Green: online now. Grey: offline.', h('div', { class: 'list' }, R.members.map((m) => h('div', { style: 'flex-wrap:wrap' }, avatarOn(m, 40), h('div', { class: 'grow' }, h('b', { text: `${m.first_name} ${m.last_name}` }), h('small', { text: `${t(m.title)} · ${m.place}` })),
      h('small', { class: 'faint', text: m.last_seen_at ? agoIn(m.last_seen_at) : t('Not signed in yet') }), muteRow(m))))));
    return;
  }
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
  // v109.134: the group chat works like WhatsApp. New messages appear within seconds (at once when a phone alert arrives), with replies,
  // @mentions, pins, polls, voice notes, "seen by" and the room's posting rule. The server enforces every rule; this page draws them.
  const chat = h('div', { class: 'rm-chat', role: 'log', 'aria-live': 'polite' }, sk.rows(3)); let last = 0, timer = null, state = null, replyTo = null;
  const els = new Map(); const mentions = new Map();
  const X = {
    me: app.user.id, mod: !!R.can_moderate,
    canPost: () => !state || state.can_post,
    jump: (id) => { const e = document.getElementById('rm-' + id); if (e) { e.scrollIntoView({ behavior: 'smooth', block: 'center' }); e.classList.add('is-flash'); setTimeout(() => e.classList.remove('is-flash'), 1500); } },
    reply: (m) => { replyTo = m; replyBar.hidden = false; replyText.replaceChildren(h('b', { text: `${m.author.first_name} ${m.author.last_name}` }), h('span', { text: ' ' + (m.poll ? '📊 ' + m.body : (m.body || '📎')).slice(0, 120) })); text.focus(); },
    pin: async (m, isPinned) => { try { await api(`/rooms/msg/${m.id}/pin`, { on: !isPinned }); toast(isPinned ? t('Unpinned') : t('Pinned to the top of the room'), '', 'ok'); await poll(true); } catch (e) { toast(t('Not changed'), e.message, 'bad'); } },
    report: (m) => {
      const why = h('input', { class: 'input', placeholder: t('Why are you reporting it? (optional)'), 'aria-label': t('Why are you reporting it?') });
      const box = h('div', { class: 'rm-inline' }, h('b', { text: t('Report this message to the room\'s leaders and WODDI HQ') }), why,
        h('div', { style: 'display:flex;gap:8px' }, h('button', { class: 'btn btn--primary btn--s', type: 'button', onclick: async () => { try { await api(`/rooms/msg/${m.id}/report`, { reason: why.value }); toast(t('Reported'), t('The room\'s leaders and WODDI HQ will review it.'), 'ok'); box.remove(); } catch (e) { toast(t('Not reported'), e.message, 'bad'); } } }, t('Send the report')),
          h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => box.remove() }, t('Cancel'))));
      (els.get(m.id) || chat).append(box); why.focus();
    },
    drawPoll: (box, id, P) => {
      const total = P.total || 0;
      box.replaceChildren(...P.options.map((o, i) => { const n = P.counts[i] || 0, pct = total ? Math.round(n * 100 / total) : 0;
        return h('button', { class: 'rm-opt' + (P.mine === i ? ' is-mine' : ''), type: 'button', 'aria-pressed': String(P.mine === i), onclick: async () => { try { const r = await api(`/rooms/msg/${id}/vote`, { option: i }); X.drawPoll(box, id, r.poll); } catch (e) { toast(t('Vote not saved'), e.message, 'bad'); } } },
          h('span', { class: 'rm-opt__bar', style: `width:${pct}%` }), h('span', { class: 'rm-opt__t', text: o }), h('span', { class: 'rm-opt__n', text: `${n} · ${pct}%` })); }),
        h('small', { class: 'faint', text: tf('{1} votes · tap a choice to vote or change your vote', total) }));
    },
  };
  const removeMsg = async (m) => { try { await api(`/rooms/msg/${m.id}/remove`, {}); toast(t('Removed'), '', 'ok'); const e = els.get(m.id); if (e) e.remove(); } catch (e) { toast(t('Not removed'), e.message, 'bad'); } };
  const add = (ms, initial) => { if (initial) { chat.replaceChildren(); els.clear(); } ms.forEach((m) => { if (els.has(m.id)) return; const e = msgView(m, removeMsg, m.author.id === app.user.id, X); els.set(m.id, e); chat.append(e); last = Math.max(last, m.id); }); if (ms.length) { chat.scrollTop = chat.scrollHeight;
    if (window.matchMedia('(max-width: 900px)').matches) { const atEnd = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 160; if (initial || atEnd) requestAnimationFrame(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: initial ? 'auto' : 'smooth' })); } } };
  // pinned messages, the posting rule, "seen by", poll counts: refreshed with every check
  const pinBox = h('div', { class: 'rm-pins', hidden: true }); const ruleBox = h('div', { class: 'rm-rule', hidden: true });
  const applyState = (S) => {
    state = S;
    pinBox.hidden = !S.pins.length; pinBox.replaceChildren(...S.pins.map((p) => h('button', { class: 'rm-pin', type: 'button', onclick: () => X.jump(p.id) }, icon('pin', 14), h('span', { text: p.text }))));
    els.forEach((e, id) => { const pp = e._parts; if (!pp) return; const pinned = S.pins.some((p) => p.id === id); pp.pin.hidden = !pinned; if (pp.pinBtn) pp.pinBtn.textContent = pinned ? t('Unpin') : t('Pin');
      if (pp.seen && S.seen[id] !== undefined) pp.seen.textContent = S.seen[id] >= S.of && S.of > 0 ? t('Seen by everyone') : tf('Seen by {1} of {2}', S.seen[id], S.of);
      if (pp.poll && S.polls[id]) X.drawPoll(pp.poll, id, S.polls[id]); });
    ruleBox.hidden = S.mode === 'open' && S.can_post; ruleBox.textContent = !S.can_post ? S.why_not : S.mode === 'announce' ? t('Only the room\'s leaders can post right now. Everyone can read and vote.') : S.mode === 'locked' ? t('This room is locked by WODDI HQ.') : '';
    compose.hidden = !S.can_post; chat.classList.toggle('no-post', !S.can_post);
    if (modeSel) modeSel.value = S.mode;
  };
  refresh = async () => { try { const d = await api('/rooms/chat?' + qstr); last = 0; add(d.messages, true); applyState(d.state); if (!d.messages.length) chat.replaceChildren(empty('send', 'No message yet', 'Say hello to the leaders of this region.')); } catch (e) { chat.replaceChildren(empty('x', 'The chat did not open', e.message)); } };
  let busy = false;
  const poll = async (force) => { if (!chat.isConnected) { clearInterval(timer); navigator.serviceWorker && navigator.serviceWorker.removeEventListener('message', onPush); return; } if (document.hidden && !force) return; if (busy) return; busy = true;
    try { const d = await api('/rooms/chat?' + qstr + '&after=' + last); if (d.messages.length) { if (!last) chat.replaceChildren(); add(d.messages); } applyState(d.state); } catch { /* the next check tries again */ } finally { busy = false; } };
  const onPush = (e) => { if (e.data && e.data.type === 'wdos:push') poll(true); };
  if (navigator.serviceWorker) navigator.serviceWorker.addEventListener('message', onPush);
  document.addEventListener('visibilitychange', () => { if (!document.hidden && chat.isConnected) poll(true); });

  // what she writes: a reply bar, @mention, voice note, poll, files
  const files = []; const fileList = h('div', { class: 'rm-files' });
  const text = h('textarea', { class: 'input', rows: 2, placeholder: t('Write a message'), 'aria-label': t('Write a message') });
  const replyText = h('span', { class: 'grow' }); const replyBar = h('div', { class: 'rm-replybar', hidden: true }, icon('send', 14), replyText, h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { replyTo = null; replyBar.hidden = true; } }, t('Cancel')));
  const send = h('button', { class: 'btn btn--primary', type: 'button' }, icon('send', 16), h('span', { text: t('Send') }));
  const doSend = async () => {
    const body = text.value; if (!body.trim() && !files.length) return; send.disabled = true;
    const men = [...mentions.entries()].filter(([, nm]) => body.includes('@' + nm)).map(([id]) => id);
    try { await api('/rooms/chat', { ...params, body, files: [...files], reply_to: replyTo ? replyTo.id : null, mentions: men }); text.value = ''; files.length = 0; fileList.replaceChildren(); mentions.clear(); replyTo = null; replyBar.hidden = true; await poll(true); }
    catch (e) { toast(t('Not sent'), e.message, 'bad'); } finally { send.disabled = false; }
  };
  send.addEventListener('click', doSend);
  text.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) doSend(); });
  const up = uploadButton(t('Attach a document, photo or video'), 'room', async (f) => { files.push(f.id); fileList.append(h('span', { class: 'rm-file' }, icon('check', 14), h('span', { text: f.name }))); });
  const voice = voiceButton(async (file) => {
    try { const r = await api('/files', { name: file.name, data: await packFile(file, () => {}), purpose: 'room' });
      await api('/rooms/chat', { ...params, body: '', files: [r.file.id], reply_to: replyTo ? replyTo.id : null }); replyTo = null; replyBar.hidden = true; await poll(true); toast(t('Voice note sent'), '', 'ok'); }
    catch (e) { toast(t('Voice note not sent'), e.message, 'bad'); }
  });
  const others = R.members.filter((m) => m.id !== app.user.id);
  const mentionSel = h('select', { class: 'input', style: 'width:auto', 'aria-label': t('Mention a leader') }, h('option', { value: '', text: '@ ' + t('Mention a leader') }),
    others.map((m) => h('option', { value: String(m.id), text: `${m.first_name} ${m.last_name} · ${t(m.title)}` })));
  mentionSel.addEventListener('change', () => { const m = others.find((x) => String(x.id) === mentionSel.value); mentionSel.value = ''; if (!m) return; const nm = `${m.first_name} ${m.last_name}`; mentions.set(m.id, nm); text.value = (text.value ? text.value.replace(/\s*$/, ' ') : '') + '@' + nm + ' '; text.focus(); });
  const pollBtn = h('button', { class: 'btn btn--quiet', type: 'button' }, icon('chart', 18), h('span', { text: t('Poll') }));
  const pollForm = h('div', { class: 'rm-inline', hidden: true });
  pollBtn.addEventListener('click', () => {
    if (!pollForm.hidden) { pollForm.hidden = true; return; }
    const q = h('input', { class: 'input', placeholder: t('Question'), 'aria-label': t('Question') });
    const opts = h('div', { style: 'display:grid;gap:6px' }); const addOpt = () => { if (opts.children.length < 6) opts.append(h('input', { class: 'input', placeholder: tf('Choice {1}', opts.children.length + 1), 'aria-label': tf('Choice {1}', opts.children.length + 1) })); };
    addOpt(); addOpt();
    pollForm.replaceChildren(h('b', { text: t('New poll') }), q, opts, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
      h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: addOpt }, t('Add a choice')),
      h('button', { class: 'btn btn--primary btn--s', type: 'button', onclick: async () => { try { await api('/rooms/poll', { ...params, question: q.value, options: [...opts.children].map((i) => i.value) }); pollForm.hidden = true; await poll(true); } catch (e) { toast(t('Poll not sent'), e.message, 'bad'); } } }, t('Send the poll')),
      h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { pollForm.hidden = true; } }, t('Cancel'))));
    pollForm.hidden = false; q.focus();
  });
  const compose = h('div', { class: 'rm-compose rm-compose--chat' }, replyBar, h('div', { class: 'rm-compose__row' }, text, send), fileList,
    h('div', { class: 'rm-tools' }, up, voice, pollBtn, others.length ? mentionSel : null), pollForm,
    h('small', { class: 'faint', text: t('Paste a web link and it becomes tappable. A video larger than 15 MB: share its link instead.') }));
  // the room's leaders and HQ choose who may post
  const modeSel = X.mod ? h('select', { class: 'input', style: 'width:auto', 'aria-label': t('Who can post') },
    h('option', { value: 'open', text: t('Everyone in the room can post') }), h('option', { value: 'announce', text: t('Only the room\'s leaders can post') }), h('option', { value: 'locked', text: t('Locked: only WODDI HQ can post'), disabled: !R.is_hq })) : null;
  if (modeSel) modeSel.addEventListener('change', async () => { try { await api('/rooms/mode', { ...params, mode: modeSel.value }); toast(t('Saved'), '', 'ok'); await poll(true); } catch (e) { toast(t('Not changed'), e.message, 'bad'); if (state) modeSel.value = state.mode; } });
  body.append(card('Group chat', tf('Everyone serving in {1} ({2}) reads this. WODDI HQ can see this room.', R.name, R.network), h('div', { style: 'display:grid;gap:12px' },
    modeSel ? h('label', { class: 'rm-modeline' }, h('small', { class: 'faint', text: t('Who can post') }), modeSel) : null, pinBox, chat, ruleBox, compose)));
  await refresh(); timer = setInterval(poll, 3000);
}

/* v109.134: HQ sees every country room in both networks (Africa and diaspora), how alive each is, and every report. Any room opens in full. */
async function hqRooms(root) {
  const box = h('div', { style: 'display:grid;gap:16px' }, sk.rows(5)); root.append(box);
  let d; try { d = await api('/hq/rooms'); } catch (e) { box.replaceChildren(empty('x', 'Country rooms did not load', e.message)); return; }
  const S = d.summary; let net = '', only = '';
  const tile = (n, l) => h('div', { class: 'stat' }, h('b', { class: 'stat__n', text: String(n) }), h('small', { text: t(l) }));
  const list = h('div', { class: 'list' });
  const draw = () => {
    const rows = d.rooms.filter((r) => r.depth === 1 && (!net || r.network === net) && (!only || (only === 'quiet' ? r.quiet : only === 'reports' ? r.open_reports > 0 : r.lead_quiet)));
    list.replaceChildren(...(rows.length ? rows.map((r) => h('a', { class: 'rm-item', href: r.url },
      flag(r.place.cc), h('div', { class: 'grow', style: 'min-width:0' }, h('b', { text: r.name }),
        h('small', { class: 'faint', style: 'display:block', text: tf('{1} leaders · {2} messages this week · {3}', r.leaders, r.messages_7d, r.last_at ? tf('last {1}', agoIn(r.last_at)) : t('nothing said yet')) }),
        r.lead ? h('small', { class: 'faint', style: 'display:block', text: tf('Country leader: {1}', r.lead) }) : null),
      netTag(r.network), r.quiet ? h('span', { class: 'tag tag--bad', text: t('Quiet 14 days') }) : null, r.lead_quiet && !r.quiet ? h('span', { class: 'tag', text: t('Leader quiet') }) : null,
      r.mode !== 'open' ? h('span', { class: 'tag', text: r.mode === 'locked' ? t('Locked') : t('Leaders only') }) : null, r.open_reports ? h('span', { class: 'rm-badge', text: String(r.open_reports) }) : null))
      : [empty('check', 'No room matches', 'Change the filter above.')]));
  };
  const seg = (vals, cur, set) => h('div', { class: 'seg' }, vals.map(([v, l]) => h('button', { class: 'seg__a', type: 'button', 'aria-pressed': String(v === cur()), onclick: (e) => { set(v); [...e.target.parentNode.children].forEach((b) => b.setAttribute('aria-pressed', String(b === e.target))); draw(); } }, t(l))));
  const lower = d.rooms.filter((r) => r.depth > 1 && r.messages > 0);
  box.replaceChildren(
    card('Country rooms', 'Every country room in WGMN and WNNN, in Africa and the diaspora. Tap a room to read the whole conversation, moderate it or post as HQ.',
      h('div', { style: 'display:grid;gap:14px' }, h('div', { class: 'stats' }, tile(S.country_rooms, 'Country rooms'), tile(S.active_7d, 'Active this week'), tile(S.quiet, 'Quiet for 14 days'), tile(S.messages_7d, 'Messages this week'), tile(S.open_reports, 'Open reports')),
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, seg([['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], () => net, (v) => { net = v; }),
          seg([['', 'All'], ['quiet', 'Quiet'], ['lead', 'Leader quiet'], ['reports', 'Reported']], () => only, (v) => { only = v; })), list)),
    lower.length ? card('Other rooms with messages', 'State, LGA, ward and city rooms where something was said.', h('div', { class: 'list' }, lower.map((r) => h('a', { class: 'rm-item', href: r.url }, flag(r.place.cc),
      h('div', { class: 'grow' }, h('b', { text: `${r.name} · ${t(r.level)}` }), h('small', { class: 'faint', style: 'display:block', text: tf('{1} messages this week · {2}', r.messages_7d, r.last_at ? tf('last {1}', agoIn(r.last_at)) : '') })), netTag(r.network), r.open_reports ? h('span', { class: 'rm-badge', text: String(r.open_reports) }) : null)))) : null,
    card(tf('Open reports ({1})', d.reports.length), 'Messages reported by people in any room. Open the room to keep or remove each one.', d.reports.length ? h('div', { class: 'list' }, d.reports.map((r) => h('a', { class: 'rm-item', href: r.url, style: 'display:grid;gap:4px' },
      h('small', { class: 'faint', text: tf('Written by {1} · reported by {2} · {3}', r.author, r.by, agoIn(r.at)) }), h('span', { text: r.text }), r.reason ? h('small', { text: tf('Reason: {1}', r.reason) }) : null))) : empty('check', 'Nothing reported', 'Reports from every room appear here.')));
  draw();
}
