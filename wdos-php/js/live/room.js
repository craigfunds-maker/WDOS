/* v109.121 (Azeez, 18 Dec 2026): the WDOS Live room, laid out and worked like Zoom.
 * Gallery and speaker view, mute and video, screen share, participants (waiting room, host controls), chat to everyone or to
 * one person, reactions and raised hands, live captions, meeting info, lock, end for all. Sound and pictures go through the
 * Cloudflare relay: each person has one connection, sends her microphone, camera and screen, and receives what she needs.
 * Her own browser also turns her own speech (only while her microphone is on) into text for the captions and the minutes. */
import { h, t, tf, toast } from '../ui.js';

const SVG = 'http://www.w3.org/2000/svg';
const P = {
  mic: ['M12 3a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V6a3 3 0 0 0-3-3z', 'M19 11a7 7 0 0 1-14 0', 'M12 18v3'],
  micoff: ['M15 9.3V6a3 3 0 0 0-5.7-1.3', 'M9 9v3a3 3 0 0 0 5.1 2.1', 'M19 11a7 7 0 0 1-1.1 3.8', 'M5 11a7 7 0 0 0 11.2 5.6', 'M12 18v3', 'M3 3l18 18'],
  cam: ['M15 10l5-3v10l-5-3z', 'r:3,6,12,12,2'],
  camoff: ['M15 10l5-3v10l-5-3', 'M3 6h9a3 3 0 0 1 3 3v6', 'M15 18H5a2 2 0 0 1-2-2V8', 'M3 3l18 18'],
  share: ['r:3,4,18,13,2', 'M12 14V8', 'M9 10.5l3-3 3 3', 'M8 21h8'],
  users: ['c:9,8,3.5', 'M2.5 20a6.5 6.5 0 0 1 13 0', 'M16 4.5a3.5 3.5 0 0 1 0 7', 'M18 14.5a6 6 0 0 1 3.5 5.5'],
  chat: ['M4 5h16v11H9l-5 4z'], smile: ['c:12,12,9', 'M8.5 14.5a4.5 4.5 0 0 0 7 0', 'M9 9.5h.01', 'M15 9.5h.01'],
  more: ['c:5,12,1.2', 'c:12,12,1.2', 'c:19,12,1.2'], x: ['M6 6l12 12', 'M18 6L6 18'], lock: ['r:5,11,14,10,2', 'M8 11V8a4 4 0 0 1 8 0v3'],
  info: ['c:12,12,9', 'M12 11v6', 'M12 7.5h.01'], cc: ['r:3,5,18,14,2', 'M10 10.5a2 2 0 1 0 0 3', 'M17 10.5a2 2 0 1 0 0 3'],
  grid: ['r:3,3,8,8,1', 'r:13,3,8,8,1', 'r:3,13,8,8,1', 'r:13,13,8,8,1'], speaker: ['r:3,3,18,12,1', 'r:3,17,5,4,1', 'r:10,17,5,4,1', 'r:17,17,4,4,1'],
  pin: ['M9 4h6l-1 6 3 3H7l3-3z', 'M12 16v5'], copy: ['r:8,8,12,12,2', 'M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3'],
  phone: ['M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2'], expand: ['M4 9V4h5', 'M20 9V4h-5', 'M4 15v5h5', 'M20 15v5h-5'],
  poll: ['M5 20V10', 'M12 20V4', 'M19 20v-7', 'M3 20h18'], rooms: ['r:3,3,8,8,1', 'r:13,3,8,8,1', 'r:3,13,8,8,1', 'r:13,13,8,8,1', 'M7 7h.01', 'M17 17h.01'], rec: ['c:12,12,8', 'c:12,12,3.5'],
  hand: ['M8 13V6a1.5 1.5 0 0 1 3 0v5', 'M11 11V4.5a1.5 1.5 0 0 1 3 0V11', 'M14 11V6a1.5 1.5 0 0 1 3 0v8a7 7 0 0 1-12.6 4.2L2.5 15a1.6 1.6 0 0 1 2.4-2.1L8 15'],
};
export function ic(name, size = 22) {
  const s = document.createElementNS(SVG, 'svg'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', size); s.setAttribute('height', size);
  s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '1.8'); s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round'); s.setAttribute('aria-hidden', 'true');
  for (const d of P[name] || P.info) {
    let e;
    if (d.startsWith('c:')) { const [cx, cy, r] = d.slice(2).split(','); e = document.createElementNS(SVG, 'circle'); e.setAttribute('cx', cx); e.setAttribute('cy', cy); e.setAttribute('r', r); }
    else if (d.startsWith('r:')) { const [x, y, w, hh, rx] = d.slice(2).split(','); e = document.createElementNS(SVG, 'rect'); Object.entries({ x, y, width: w, height: hh, rx }).forEach(([k, v]) => e.setAttribute(k, v)); }
    else { e = document.createElementNS(SVG, 'path'); e.setAttribute('d', d); }
    s.append(e);
  }
  return s;
}
export function liveCss() { if (!document.getElementById('lv-css')) document.head.append(h('link', { id: 'lv-css', rel: 'stylesheet', href: '/assets/css/live.css' })); }
export function liveApi(code, token) {
  return async (path, body, method) => {
    const r = await fetch('/api/live/r/' + code + path, { method: method || (body === undefined ? 'GET' : 'POST'), credentials: 'same-origin',
      headers: Object.assign({ 'X-WDOS': '1' }, token ? { 'X-Live': token } : {}, body === undefined ? {} : { 'Content-Type': 'application/json' }), body: body === undefined ? undefined : JSON.stringify(body) });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) { const e = new Error(d.message || t('WDOS did not answer. Check your connection.')); e.code = d.error; e.status = r.status; e.data = d; throw e; }
    return d;
  };
}
const COLORS = ['#D4006A', '#7CB518', '#3F8FE0', '#C77700', '#8E44AD', '#16A085', '#E74C3C', '#2C3E50'];
const initials = (n) => String(n || '?').trim().split(/\s+/).slice(0, 2).map((w) => w[0] || '').join('').toUpperCase();
export const avBox = (name, pid) => h('div', { class: 'lv__av', style: 'background:' + COLORS[(pid || 0) % COLORS.length], text: initials(name) });
const gathered = (pc) => new Promise((res) => { if (pc.iceGatheringState === 'complete') return res(); const tm = setTimeout(res, 1500); pc.addEventListener('icegatheringstatechange', () => { if (pc.iceGatheringState === 'complete') { clearTimeout(tm); res(); } }); });
const REACTS = ['👏', '👍', '❤️', '😂', '😮', '🎉', '🙏'];

/** Open the room. j: the answer of /join. stream: what the page before joining got (may hold no tracks). */
export function openRoom({ code, j, stream, audioOn, videoOn, rejoin, onExit }) {
  liveCss();
  let api = liveApi(code, j.token);
  const M = j.meeting, voice = M.kind === 'voice';
  const me = { pid: j.pid, role: j.role, name: j.name };
  let allPeople = [], myRoom = 0, bo = null, rec = null, recorder = null, pollsCache = [], recStop = () => {};      // v109.122
  let people = [], waiting = [], settings = {}, locked = false, startedAt = M.started_at ? new Date(M.started_at) : null, last = j.last_event || 0, ended = false;
  let aOn = !!audioOn, vOn = !!videoOn && !voice, sharing = false, view = voice ? 'gallery' : 'gallery', pinned = 0, capsOn = !!M.ai, unread = 0, panel = '', chatTo = 0, talking = 0;
  let micTrack = stream && stream.getAudioTracks()[0] || null, camTrack = stream && stream.getVideoTracks()[0] || null, scrTrack = null;
  const host = () => me.role === 'host' || me.role === 'cohost';
  /* ---- the frame ---- */
  const clock = h('span', { class: 'lv__clock', text: '00:00' }), netChip = h('span', { class: 'lv__chip', hidden: true, text: t('Reconnecting…') });
  const recChip = M.ai ? h('span', { class: 'lv__chip lv__chip--rec', title: t('What is said is turned into text for the captions and the AI minutes.'), text: t('AI minutes on') }) : null;
  const viewBtn = h('button', { class: 'lv__chip lv__hide-s', type: 'button', onclick: () => { view = view === 'gallery' ? 'speaker' : 'gallery'; pinned = 0; layout(); } });
  const infoBtn = h('button', { class: 'lv__chip', type: 'button', onclick: () => toggleInfo() }, ic('info', 15), h('span', { text: t('Meeting info') }));
  const lockChip = h('span', { class: 'lv__chip', hidden: true }, ic('lock', 14), h('span', { text: t('Locked') }));
  const recShow = h('span', { class: 'lv__chip lv__chip--rec lv__recording', hidden: true });
  const top = h('div', { class: 'lv__top' }, h('span', { class: 'lv__title', text: M.title }), infoBtn, recChip, recShow, lockChip, netChip, h('span', { class: 'lv__sp' }), clock, voice ? null : viewBtn,
    h('button', { class: 'lv__chip lv__hide-s', type: 'button', title: t('Full screen'), onclick: () => { document.fullscreenElement ? document.exitFullscreen() : wrap.requestFullscreen && wrap.requestFullscreen().catch(() => {}); } }, ic('expand', 14)));
  const grid = h('div', { class: 'lv__grid' }), main = h('div', { class: 'lv__main', hidden: true }), strip = h('div', { class: 'lv__strip', hidden: true });
  const caps = h('div', { class: 'lv__caps', hidden: true, 'aria-live': 'polite' }), fly = h('div');
  const stage = h('div', { class: 'lv__stage' }, grid, main, strip, caps, fly);
  const pnl = h('aside', { class: 'lv__panel', hidden: true });
  const sounds = h('div', { hidden: true });
  const btn = (name, label, fn, cls = '') => { const b = h('button', { class: 'lv__btn ' + cls, type: 'button', onclick: fn }, ic(name), h('span', { class: 'lv__lbl', text: t(label) })); return b; };
  const micBtn = btn('mic', 'Mute', () => setMic(!aOn)); const camBtn = btn('cam', 'Stop video', () => setCam(!vOn));
  const caret = (fn) => h('button', { class: 'lv__caret', type: 'button', 'aria-label': t('Choose a device'), onclick: (e) => { e.stopPropagation(); fn(e.currentTarget); } }, '▲');
  micBtn.append(caret((el) => deviceMenu(el, 'audioinput'))); camBtn.append(caret((el) => deviceMenu(el, 'videoinput')));
  const pplBtn = btn('users', 'Participants', () => openPanel(panel === 'people' ? '' : 'people')); const pplCount = h('span', { class: 'lv__count', text: '1' }); pplBtn.append(pplCount);
  const chatBtn = btn('chat', 'Chat', () => openPanel(panel === 'chat' ? '' : 'chat')); const chatCount = h('span', { class: 'lv__count', hidden: true }); chatBtn.append(chatCount);
  const shareBtn = btn('share', 'Share screen', () => setShare(!sharing), 'lv__btn--share lv__hide-s');
  const reactBtn = btn('smile', 'Reactions', (e) => reactMenu(e.currentTarget));
  const pollBtn = btn('poll', 'Polls', () => openPanel(panel === 'polls' ? '' : 'polls'), 'lv__hide-s'); const pollDot = h('span', { class: 'lv__count', hidden: true, text: '1' }); pollBtn.append(pollDot);
  const boBtn = btn('rooms', 'Breakout rooms', () => openPanel(panel === 'bo' ? '' : 'bo'), 'lv__hide-s');
  const recBtn = btn('rec', 'Record', () => setRecord(!recorder), 'lv__hide-s');
  const moreBtn = btn('more', 'More', (e) => moreMenu(e.currentTarget));
  const endBtn = h('button', { class: 'lv__btn lv__btn--end', type: 'button', onclick: (e) => host() ? endMenu(e.currentTarget) : leave() }, h('span', { text: t(host() ? 'End' : 'Leave') }));
  const bar = h('div', { class: 'lv__bar' }, micBtn, voice ? null : camBtn, pplBtn, chatBtn, shareBtn, pollBtn, boBtn, recBtn, reactBtn, moreBtn, endBtn);
  const wrap = h('div', { class: 'lv', role: 'application', 'aria-label': tf('Meeting: {1}', M.title) }, top, h('div', { class: 'lv__body' }, stage, pnl), bar, sounds);
  document.body.append(wrap); document.body.classList.add('in-call');
  let wake = null; try { navigator.wakeLock && navigator.wakeLock.request('screen').then((w) => { wake = w; }).catch(() => {}); } catch { /* not offered */ }

  /* ---- tiles ---- */
  const tiles = new Map();       // 'p:pid' or 's:pid' → {el, video, av, name, hand, pid, screen}
  function tile(key, pid, screen = false) {
    let x = tiles.get(key); if (x) return x;
    const video = h('video', { autoplay: true, playsinline: true, muted: true, class: pid === me.pid && !screen ? 'is-mirror' : '' }); video.muted = true;
    const nm = h('span', { class: 'lv__name' }); const hand = h('span', { class: 'lv__hand', hidden: true, text: '✋' });
    const av = screen ? h('div', { class: 'lv__av', text: '⧉' }) : avBox('', pid);
    const pin = h('button', { class: 'lv__pin', type: 'button', title: t('Pin'), onclick: () => { pinned = pinned === pid ? 0 : pid; if (pinned) view = 'speaker'; layout(); } }, ic('pin', 15));
    const el = h('div', { class: 'lv__tile' + (screen ? ' is-screen' : '') + (pid === me.pid ? ' is-me' : '') }, av, video, nm, hand, screen || voice ? null : pin);
    video.hidden = true;
    x = { el, video, av, nm, hand, pid, screen }; tiles.set(key, x); return x;
  }
  function paintTile(x, p) {
    if (x.screen) { x.nm.replaceChildren(ic('share', 14), h('span', { text: tf('{1} is sharing', p.name) })); return; }
    const mine = p.pid === me.pid, a = mine ? aOn : p.a, v = mine ? vOn : p.v;
    x.av.textContent = initials(p.name);
    x.nm.replaceChildren(a ? ic('mic', 14) : h('span', { class: 'lv__muted' }, ic('micoff', 14)), h('span', { text: (mine ? t('You') + ' · ' : '') + p.name + (p.role === 'host' ? ' (' + t('Host') + ')' : p.role === 'cohost' ? ' (' + t('Co-host') + ')' : '') }));
    x.hand.hidden = !p.h;
    const has = x.video.srcObject && x.video.srcObject.getVideoTracks().some((tk) => tk.readyState === 'live');
    x.video.hidden = !(v && has); x.av.hidden = !x.video.hidden;
    x.el.classList.toggle('is-talk', talking === p.pid && a);
  }
  const fit = (n, W, Hh) => { let best = [1, n, 0]; for (let c = 1; c <= n; c++) { const r = Math.ceil(n / c); const w = Math.min(W / c - 8, ((Hh / r) - 8) * 16 / 9); if (w > best[2]) best = [c, r, w]; } return best; };
  function layout() {
    const all = [Object.assign({}, people.find((p) => p.pid === me.pid) || { pid: me.pid, name: me.name, role: me.role })].concat(people.filter((p) => p.pid !== me.pid));
    const sharer = people.find((p) => p.s && (p.pid === me.pid ? sharing : remote.has(p.pid + '/scr')));
    const spot = Number(settings.spot || 0);
    viewBtn.replaceChildren(ic(view === 'gallery' ? 'speaker' : 'grid', 14), h('span', { text: t(view === 'gallery' ? 'Speaker view' : 'Gallery view') }));
    const order = all.slice().sort((a, b) => (b.pid === talking) - (a.pid === talking));
    const keep = new Set();
    if (sharer || view === 'speaker' || spot) {
      grid.hidden = true; main.hidden = false; strip.hidden = false;
      let big;
      if (sharer && sharer.pid !== me.pid) big = tile('s:' + sharer.pid, sharer.pid, true);
      else { const who = (spot && all.find((p) => p.pid === spot)) || (pinned && all.find((p) => p.pid === pinned)) || all.find((p) => p.pid === talking && p.pid !== me.pid) || all.find((p) => p.pid !== me.pid) || all[0]; big = tile('p:' + who.pid, who.pid); }
      keep.add(big); if (main.firstChild !== big.el) main.replaceChildren(big.el);
      const rest = order.map((p) => tile('p:' + p.pid, p.pid)).filter((x) => x !== big).slice(0, 12);
      rest.forEach((x) => keep.add(x)); strip.replaceChildren(...rest.map((x) => x.el));
    } else {
      grid.hidden = false; main.hidden = true; strip.hidden = true;
      const shown = order.slice(0, 25).map((p) => tile('p:' + p.pid, p.pid)); shown.forEach((x) => keep.add(x));
      const W = stage.clientWidth - 16, Hh = stage.clientHeight - 16;
      const [cols, , w] = fit(shown.length + (order.length > 25 ? 1 : 0), Math.max(200, W), Math.max(150, Hh));
      grid.style.gridTemplateColumns = 'repeat(' + cols + ',' + Math.max(120, Math.floor(w)) + 'px)';
      const more = order.length > 25 ? [h('div', { class: 'lv__tile' }, h('div', { class: 'lv__av', style: 'background:#333', text: '+' + (order.length - 25) }))] : [];
      grid.replaceChildren(...shown.map((x) => x.el), ...more);
    }
    for (const [k, x] of tiles) { const p = all.find((q) => q.pid === x.pid); if (!p || (x.screen && !(sharer && sharer.pid === x.pid))) { if (!p) { x.el.remove(); tiles.delete(k); } continue; } paintTile(x, p); }
    tiles.forEach((x) => { if (x.video.srcObject && x.video.paused) x.video.play().catch(() => {}); });
    pplCount.textContent = String(all.length);
  }
  window.addEventListener('resize', layout);
  let fitT = null; const ro = window.ResizeObserver ? new ResizeObserver(() => { clearTimeout(fitT); fitT = setTimeout(layout, 60); }) : null; if (ro) ro.observe(stage);

  /* ---- my microphone, camera and screen ---- */
  const local = tile('p:' + me.pid, me.pid);
  if (camTrack) local.video.srcObject = new MediaStream([camTrack]);
  function paintBar() {
    micBtn.classList.toggle('is-off', !aOn); micBtn.firstChild.replaceWith(ic(aOn ? 'mic' : 'micoff')); micBtn.querySelector('.lv__lbl').textContent = t(aOn ? 'Mute' : 'Unmute');
    camBtn.classList.toggle('is-off', !vOn); camBtn.firstChild.replaceWith(ic(vOn ? 'cam' : 'camoff')); camBtn.querySelector('.lv__lbl').textContent = t(vOn ? 'Stop video' : 'Start video');
    shareBtn.querySelector('.lv__lbl').textContent = t(sharing ? 'Stop share' : 'Share screen'); shareBtn.classList.toggle('is-on', sharing);
  }
  const pubNames = () => ['mic', 'cam', 'scr'].filter((n) => senders[n] && (n !== 'scr' || sharing));
  const postState = () => api('/state', { a: aOn ? 1 : 0, v: vOn ? 1 : 0, s: sharing ? 1 : 0, tracks: pubNames() });
  async function setMic(on, quiet = false) {
    if (on && !micTrack) { try { micTrack = (await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } })).getAudioTracks()[0]; } catch { toast(t('WDOS cannot use your microphone'), t('Allow the microphone for this site in your browser settings, then try again.'), 'error'); return; } serial(() => publish(['mic'])); listenMe(); }
    const was = aOn; aOn = on; if (micTrack) micTrack.enabled = on; paintBar(); layout();
    try { await postState(); } catch (e) { aOn = was; if (micTrack) micTrack.enabled = was; paintBar(); if (!quiet) toast(t(e.message), '', 'error'); }
  }
  async function setCam(on) {
    if (on) {
      try { camTrack = (await navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 640 }, height: { ideal: 360 }, frameRate: { ideal: 24 }, deviceId: camId ? { exact: camId } : undefined } })).getVideoTracks()[0]; }
      catch { toast(t('WDOS cannot use your camera'), t('Allow the camera for this site in your browser settings, then try again.'), 'error'); return; }
      local.video.srcObject = new MediaStream([camTrack]); local.video.play().catch(() => {});
      if (senders.cam) await senders.cam.replaceTrack(camTrack); else await serial(() => publish(['cam']));
    } else { if (camTrack) camTrack.stop(); camTrack = null; if (senders.cam) await senders.cam.replaceTrack(null).catch(() => {}); local.video.srcObject = null; }
    vOn = on; paintBar(); layout(); postState().catch(() => {});
  }
  async function setShare(on) {
    if (on) {
      if (!navigator.mediaDevices.getDisplayMedia) { toast(t('This phone cannot share its screen'), t('Share from a computer instead.'), 'info'); return; }
      if (!host() && settings.share !== 'all') { toast(t('Only the host can share the screen in this meeting.'), '', 'info'); return; }
      try { scrTrack = (await navigator.mediaDevices.getDisplayMedia({ video: { frameRate: 15 }, audio: false })).getVideoTracks()[0]; } catch { return; }
      scrTrack.contentHint = 'detail'; scrTrack.onended = () => setShare(false);
      sharing = true;
      try { await postState(); } catch (e) { sharing = false; scrTrack.stop(); scrTrack = null; toast(t(e.message), '', 'error'); paintBar(); return; }
      if (senders.scr) await senders.scr.replaceTrack(scrTrack); else await serial(() => publish(['scr']));
      postState().catch(() => {});
    } else {
      sharing = false; if (scrTrack) { scrTrack.onended = null; scrTrack.stop(); } scrTrack = null;
      if (senders.scr) await senders.scr.replaceTrack(null).catch(() => {}); postState().catch(() => {});
    }
    paintBar(); layout();
  }
  let micId = '', camId = '', outId = '';
  async function deviceMenu(anchor, kind) {
    let list = []; try { list = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === kind || (kind === 'audioinput' && d.kind === 'audiooutput')); } catch { /* none */ }
    const pick = async (d) => {
      close();
      if (d.kind === 'audiooutput') { outId = d.deviceId; sounds.querySelectorAll('audio').forEach((a) => a.setSinkId && a.setSinkId(outId).catch(() => {})); return; }
      try {
        const s = await navigator.mediaDevices.getUserMedia(d.kind === 'audioinput' ? { audio: { deviceId: { exact: d.deviceId }, echoCancellation: true, noiseSuppression: true } } : { video: { deviceId: { exact: d.deviceId }, width: { ideal: 640 }, height: { ideal: 360 } } });
        if (d.kind === 'audioinput') { const old = micTrack; micTrack = s.getAudioTracks()[0]; micTrack.enabled = aOn; micId = d.deviceId; if (senders.mic) await senders.mic.replaceTrack(micTrack); old && old.stop(); listenMe(); }
        else { const old = camTrack; camTrack = s.getVideoTracks()[0]; camId = d.deviceId; if (!vOn) { camTrack.stop(); camTrack = null; return; } local.video.srcObject = new MediaStream([camTrack]); if (senders.cam) await senders.cam.replaceTrack(camTrack); old && old.stop(); }
      } catch { toast(t('That device could not be used.'), '', 'error'); }
    };
    const sec = (k, label) => { const ds = list.filter((d) => d.kind === k); return ds.length ? [h('small', { text: t(label) }), ...ds.map((d, i) => h('button', { type: 'button', onclick: () => pick(d) }, ((k === 'audioinput' && d.deviceId === micId) || (k === 'videoinput' && d.deviceId === camId) || (k === 'audiooutput' && d.deviceId === outId) ? '✓ ' : '') + (d.label || (t('Device') + ' ' + (i + 1)))))] : []; };
    const { close } = menu(anchor, kind === 'videoinput' ? sec('videoinput', 'Camera') : [...sec('audioinput', 'Microphone'), ...sec('audiooutput', 'Speaker')]);
  }

  /* ---- the relay ---- */
  let pc = null, queue = Promise.resolve(); const senders = {}; const remote = new Map(); const midInfo = new Map(); const notYet = new Map();
  const serial = (fn) => (queue = queue.then(fn).catch((e) => { console.warn('[live]', e); if (e && e.code === 'sfu_off') toast(t(e.message), '', 'error'); }));
  const trackOf = (n) => n === 'mic' ? micTrack : n === 'cam' ? camTrack : scrTrack;
  async function connect() {
    if (!M.relay) { note(t('WDOS Live needs the Cloudflare call relay, which is not set up. WODDI HQ can set it up.')); return; }
    pc = new RTCPeerConnection({ iceServers: j.ice, bundlePolicy: 'max-bundle' });
    pc.ontrack = (e) => { const info = midInfo.get(e.transceiver.mid); if (info) attach(info, e.track); };
    pc.onconnectionstatechange = () => { if (pc && pc.connectionState === 'failed') { netChip.hidden = false; serial(reconnect); } else if (pc && pc.connectionState === 'connected') netChip.hidden = true; };
    await api('/relay/session', {});
    const first = ['mic', 'cam'].filter((n) => trackOf(n)); if (first.length) await publish(first);
  }
  async function publish(names) {
    if (!pc) return; const add = [];
    for (const n of names) { if (senders[n]) continue; const tk = trackOf(n); if (!tk) continue; const tx = pc.addTransceiver(tk, { direction: 'sendonly' }); add.push([n, tx]); }
    if (!add.length) return;
    await pc.setLocalDescription(await pc.createOffer()); await gathered(pc);
    const r = await api('/relay/publish', { sdp: pc.localDescription.sdp, tracks: add.map(([n, tx]) => ({ mid: tx.mid, name: n })) });
    await pc.setRemoteDescription(r.answer);
    for (const [n, tx] of add) {
      senders[n] = tx.sender;
      if (n !== 'mic') { try { const prm = tx.sender.getParameters(); prm.encodings = [{ maxBitrate: n === 'scr' ? 1500000 : 600000 }]; await tx.sender.setParameters(prm); } catch { /* browser decides */ } }
    }
    await postState().catch(() => {});
  }
  function want() {
    const out = []; let cams = 0;
    const order = people.filter((p) => p.pid !== me.pid).sort((a, b) => (b.pid === talking) - (a.pid === talking));
    for (const p of order) {
      const tr = p.tracks || [];
      if (tr.includes('mic')) out.push(p.pid + '/mic');
      if (!voice && tr.includes('cam') && cams < 24) { out.push(p.pid + '/cam'); cams++; }
      if (tr.includes('scr') && p.s) out.push(p.pid + '/scr');
    }
    return new Set(out);
  }
  async function syncMedia() {
    if (!pc || ended) return;
    const w = want();
    const gone = [...remote.keys()].filter((k) => !w.has(k));
    if (gone.length) {
      const mids = gone.map((k) => remote.get(k).mid);
      gone.forEach((k) => { const r = remote.get(k); remote.delete(k); midInfo.delete(r.mid); detach(k); });
      await api('/relay/close', { mids }).catch(() => {});
    }
    // a track the relay could not find yet (still starting) is asked for again after 15 seconds, not on every heartbeat
    const add = [...w].filter((k) => !remote.has(k) && Date.now() - (notYet.get(k) || 0) > 15000).slice(0, 20);
    if (!add.length) return;
    const r = await api('/relay/pull', { items: add.map((k) => { const [pid, name] = k.split('/'); return { pid: Number(pid), name }; }) });
    r.tracks.forEach((x) => { midInfo.set(x.mid, { pid: x.pid, name: x.name }); remote.set(x.pid + '/' + x.name, { mid: x.mid }); });
    add.filter((k) => !remote.has(k)).forEach((k) => notYet.set(k, Date.now()));
    if (r.offer) { await pc.setRemoteDescription(r.offer); await pc.setLocalDescription(await pc.createAnswer()); await gathered(pc); await api('/relay/answer', { sdp: pc.localDescription.sdp }); }
  }
  function attach(info, track) {
    if (info.name === 'mic') {
      let a = sounds.querySelector('[data-pid="' + info.pid + '"]'); if (!a) { a = h('audio', { autoplay: true, 'data-pid': String(info.pid) }); sounds.append(a); }
      a.srcObject = new MediaStream([track]); if (outId && a.setSinkId) a.setSinkId(outId).catch(() => {}); a.play().catch(() => note(t('Tap anywhere to hear the meeting.'), () => sounds.querySelectorAll('audio').forEach((x) => x.play().catch(() => {}))));
      listen(info.pid, a.srcObject); if (recMix) recMix(a.srcObject); return;
    }
    const x = tile((info.name === 'scr' ? 's:' : 'p:') + info.pid, info.pid, info.name === 'scr');
    x.video.srcObject = new MediaStream([track]); x.video.play().catch(() => {});
    track.onunmute = () => layout(); layout();
  }
  function detach(k) {
    const [pid, name] = k.split('/');
    if (name === 'mic') { const a = sounds.querySelector('[data-pid="' + pid + '"]'); if (a) a.remove(); meters.delete(Number(pid)); return; }
    const x = tiles.get((name === 'scr' ? 's:' : 'p:') + pid); if (x) { x.video.srcObject = null; if (name === 'scr') { x.el.remove(); tiles.delete('s:' + pid); } }
    layout();
  }
  async function reconnect() {
    if (ended) return;
    try { pc && pc.close(); } catch { /* gone */ }
    pc = null; Object.keys(senders).forEach((k) => delete senders[k]); [...remote.keys()].forEach(detach); remote.clear(); midInfo.clear();
    try { await connect(); if (sharing && scrTrack) await publish(['scr']); netChip.hidden = true; } catch (e) { console.warn('[live] reconnect', e); setTimeout(() => serial(reconnect), 4000); }
  }

  /* ---- who is speaking (green frame), and my own speech for the captions and minutes ---- */
  let ctx = null; const meters = new Map();
  const ac = () => { if (!ctx) { try { ctx = new (window.AudioContext || window.webkitAudioContext)(); } catch { ctx = null; } } if (ctx && ctx.state === 'suspended') ctx.resume().catch(() => {}); return ctx; };
  function listen(pid, ms) { const c = ac(); if (!c) return; try { const an = c.createAnalyser(); an.fftSize = 512; c.createMediaStreamSource(ms).connect(an); meters.set(pid, an); } catch { /* not possible here */ } }
  const buf = new Float32Array(512);
  const level = (an) => { an.getFloatTimeDomainData(buf); let s = 0; for (let i = 0; i < buf.length; i++) s += buf[i] * buf[i]; return Math.sqrt(s / buf.length); };
  let talkSince = 0;
  const talkTimer = setInterval(() => {
    let best = 0, who = 0;
    for (const [pid, an] of meters) { if (pid === me.pid && !aOn) continue; const l = level(an); if (l > 0.03 && l > best) { best = l; who = pid; } }
    if (who && who !== talking && Date.now() - talkSince > 1200) { talking = who; talkSince = Date.now(); if (view === 'speaker' && !pinned) layout(); else tiles.forEach((x) => { const p = people.find((q) => q.pid === x.pid); if (p && !x.screen) paintTile(x, p); }); }
  }, 300);
  let scribe = null;
  function listenMe() {
    if (!micTrack) return; const c = ac(); if (!c) return;
    try { if (meters.has(me.pid)) meters.delete(me.pid); const src = c.createMediaStreamSource(new MediaStream([micTrack])); const an = c.createAnalyser(); an.fftSize = 512; src.connect(an); meters.set(me.pid, an); if (M.ai) startScribe(src, c); } catch { /* not possible */ }
  }
  function startScribe(src, c) {
    if (scribe) { try { scribe.disconnect(); } catch { /* gone */ } }
    const node = c.createScriptProcessor(4096, 1, 1), mute = c.createGain(); mute.gain.value = 0; src.connect(node); node.connect(mute); mute.connect(c.destination); scribe = node;
    let parts = [], len = 0, quiet = 0, voiced = 0;
    const rate = c.sampleRate, maxLen = rate * 14, gap = rate * 0.8;
    node.onaudioprocess = (e) => {
      if (!aOn || ended) { if (len) flush(); return; }
      const d = e.inputBuffer.getChannelData(0); let s = 0; for (let i = 0; i < d.length; i++) s += d[i] * d[i]; const rms = Math.sqrt(s / d.length);
      const speaking = rms > 0.012;
      if (speaking) { voiced += d.length; quiet = 0; } else quiet += d.length;
      if (speaking || len) { parts.push(new Float32Array(d)); len += d.length; }
      if (len && (quiet > gap || len > maxLen)) flush();
    };
    function flush() {
      const n = len, v = voiced, all = parts; parts = []; len = 0; quiet = 0; voiced = 0;
      if (v < rate * 0.6) return;                           // too little speech to send
      const out = new Float32Array(n); let o = 0; all.forEach((p) => { out.set(p, o); o += p.length; });
      const wav = toWav(out, rate); const ms = Math.round(n / rate * 1000);
      const fr = new FileReader(); fr.onload = () => api('/speech', { audio: String(fr.result).split(',')[1], dur_ms: ms }).catch(() => {}); fr.readAsDataURL(wav);
    }
  }
  function toWav(f32, rate) {
    const r = 16000, ratio = rate / r, n = Math.floor(f32.length / ratio), pcm = new Int16Array(n);
    for (let i = 0; i < n; i++) { const x = f32[Math.floor(i * ratio)]; pcm[i] = Math.max(-1, Math.min(1, x)) * 0x7fff; }
    const b = new ArrayBuffer(44 + pcm.length * 2), v = new DataView(b), w = (o, s) => [...s].forEach((ch, i) => v.setUint8(o + i, ch.charCodeAt(0)));
    w(0, 'RIFF'); v.setUint32(4, 36 + pcm.length * 2, true); w(8, 'WAVE'); w(12, 'fmt '); v.setUint32(16, 16, true); v.setUint16(20, 1, true); v.setUint16(22, 1, true);
    v.setUint32(24, r, true); v.setUint32(28, r * 2, true); v.setUint16(32, 2, true); v.setUint16(34, 16, true); w(36, 'data'); v.setUint32(40, pcm.length * 2, true);
    new Int16Array(b, 44).set(pcm); return new Blob([b], { type: 'audio/wav' });
  }

  /* ---- menus, notes, panels ---- */
  let openMenu = null;
  function menu(anchor, items) {
    if (openMenu) openMenu.close();
    const m = h('div', { class: 'lv__menu', role: 'menu' }, ...items); wrap.append(m);
    const r = anchor.getBoundingClientRect(), W = wrap.clientWidth;
    m.style.left = Math.max(8, Math.min(W - 240, r.left)) + 'px'; m.style.bottom = (wrap.clientHeight - r.top + 6) + 'px';
    if (r.top < 200) { m.style.bottom = ''; m.style.top = (r.bottom + 6) + 'px'; }
    const close = () => { m.remove(); document.removeEventListener('pointerdown', out, true); openMenu = null; };
    const out = (e) => { if (!m.contains(e.target) && e.target !== anchor && !anchor.contains(e.target)) close(); };
    setTimeout(() => document.addEventListener('pointerdown', out, true)); openMenu = { close }; return openMenu;
  }
  const mi = (label, fn, cls = '') => h('button', { type: 'button', class: cls, role: 'menuitem', onclick: () => { openMenu && openMenu.close(); fn(); } }, label);
  let noteEl = null;
  function note(text, action, label) {
    if (noteEl) noteEl.remove();
    noteEl = h('div', { class: 'lv__note', role: 'status' }, h('span', { text }), action ? h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: () => { noteEl.remove(); noteEl = null; action(); } }, label || t('OK')) : null,
      h('button', { class: 'lv__x', type: 'button', 'aria-label': t('Close'), onclick: () => { noteEl.remove(); noteEl = null; } }, ic('x', 16)));
    stage.append(noteEl); const mine = noteEl; if (!action) setTimeout(() => { if (noteEl === mine) { mine.remove(); noteEl = null; } }, 6000);
  }
  const hostDo = (action, pid, value) => api('/host', { action, pid, value }).catch((e) => toast(t(e.message), '', 'error'));
  function reactMenu(anchor) {
    const mineP = people.find((p) => p.pid === me.pid) || {};
    menu(anchor, [h('div', { style: 'display:flex;gap:2px;padding:4px' }, REACTS.map((e) => h('button', { type: 'button', style: 'font-size:24px;justify-content:center;width:auto;padding:6px', onclick: () => { openMenu && openMenu.close(); api('/react', { e }).catch(() => {}); } }, e))),
      h('hr'), mi(mineP.h ? '✋ ' + t('Lower hand') : '✋ ' + t('Raise hand'), () => api('/hand', { up: !mineP.h }).then(() => poll()).catch(() => {}))]);
  }
  function moreMenu(anchor) {
    const items = [mi((capsOn ? '✓ ' : '') + t('Show captions'), () => { capsOn = !capsOn; caps.hidden = true; }), mi(t('Meeting info'), toggleInfo), mi(t('Rename'), renameMe)];
    if (!voice) items.push(mi(t(view === 'gallery' ? 'Speaker view' : 'Gallery view'), () => { view = view === 'gallery' ? 'speaker' : 'gallery'; pinned = 0; layout(); }));
    if (window.innerWidth <= 760 && navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia) items.push(mi(t(sharing ? 'Stop share' : 'Share screen'), () => setShare(!sharing)));
    if (window.innerWidth <= 760 || !host()) items.push(mi(t('Polls'), () => openPanel('polls')));
    if (!host() && bo && bo.open && bo.choose) items.push(mi(t('Breakout rooms'), () => openPanel('bo')));
    if (host()) items.push(h('hr'), mi(t(locked ? 'Unlock meeting' : 'Lock meeting'), () => hostDo(locked ? 'unlock' : 'lock')), mi(t('Host settings'), () => openPanel('settings')));
    if (host() && window.innerWidth <= 760) { items.push(mi(t('Breakout rooms'), () => openPanel('bo'))); if (M.can_record !== false) items.push(mi(t(recorder ? 'Stop recording' : 'Record'), () => setRecord(!recorder))); }
    menu(anchor, items);
  }
  function endMenu(anchor) {
    menu(anchor, [mi(t('End meeting for all'), async () => { await hostDo('end'); exit(t('You ended the meeting. The minutes will be sent to everyone shortly.')); }, 'lv__sbtn--bad'), mi(t('Leave meeting'), leave)]);
  }
  async function renameMe() {
    const p = h('input', { class: 'lv__in', value: me.name, maxlength: 80 });
    note('', null); noteEl.firstChild.replaceWith(h('span', { style: 'display:flex;gap:8px;align-items:center' }, t('Your name') + ':', p, h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: async () => { try { await api('/rename', { name: p.value }); me.name = p.value; noteEl && noteEl.remove(); noteEl = null; poll(); } catch (e) { toast(t(e.message), '', 'error'); } } }, t('Save'))));
    p.focus();
  }
  let infoEl = null;
  function toggleInfo() {
    if (infoEl) { infoEl.remove(); infoEl = null; return; }
    const inv = M.invite || {};
    const text = tf('You are invited to a WDOS Live {1}: {2}', voice ? t('voice call') : t('video meeting'), M.title) + '\n' + t('Join') + ': ' + inv.link + '\n' + t('Meeting ID') + ': ' + M.code + (inv.passcode ? '\n' + t('Passcode') + ': ' + inv.passcode : '');
    infoEl = h('div', { class: 'lv__info' }, h('b', { text: M.title }), h('dl', {}, h('dt', { text: t('Meeting ID') }), h('dd', { text: M.code }), h('dt', { text: t('Host') }), h('dd', { text: M.host }),
      inv.passcode ? h('dt', { text: t('Passcode') }) : null, inv.passcode ? h('dd', { text: inv.passcode }) : null, h('dt', { text: t('Invite link') }), h('dd', { text: inv.link })),
      h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: async () => { try { await navigator.clipboard.writeText(text); toast(t('Invitation copied'), t('Paste it into WhatsApp, a text or an email.'), 'ok'); } catch { toast(t('Copy it by hand'), text, 'info'); } } }, ic('copy', 15), ' ', t('Copy invitation')));
    wrap.append(infoEl);
  }
  /* participants, chat and host settings in the side panel */
  const chatLog = h('div', { class: 'lv__msgs' }); const msgs = [];
  function openPanel(which) {
    panel = which; pnl.hidden = !which; if (which === 'chat') { unread = 0; chatCount.hidden = true; }
    if (which === 'polls') loadPolls(); if (which === 'bo') { boData = null; }
    paintPanel(); setTimeout(layout, 50);
  }
  function personRow(p, isWaiting) {
    const tags = [p.pid === me.pid ? t('me') : '', p.role === 'host' ? t('Host') : p.role === 'cohost' ? t('Co-host') : '', p.guest ? t('Guest') : ''].filter(Boolean).join(', ');
    const more = (host() && p.pid !== me.pid && !isWaiting) ? h('button', { class: 'lv__x', type: 'button', 'aria-label': t('More'), onclick: (e) => personMenu(e.currentTarget, p) }, ic('more', 18)) : null;
    return h('div', { class: 'lv__person' }, avBox(p.name, p.pid), h('div', { style: 'flex:1;min-width:0' }, h('b', { text: p.name + (tags ? ' (' + tags + ')' : '') }), p.email && host() ? h('small', { text: p.email }) : null),
      isWaiting ? h('div', { class: 'lv__icons' }, h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: () => hostDo('admit', p.pid).then(poll) }, t('Admit')), h('button', { class: 'lv__sbtn', type: 'button', onclick: () => hostDo('deny', p.pid).then(poll) }, t('Remove')))
        : h('div', { class: 'lv__icons' }, p.h ? h('span', { text: '✋' }) : null, voice ? null : ic(p.v ? 'cam' : 'camoff', 17), p.a ? ic('mic', 17) : h('span', { class: 'lv__muted' }, ic('micoff', 17)), more));
  }
  function personMenu(anchor, p) {
    const items = [p.a ? mi(t('Mute'), () => hostDo('mute', p.pid)) : mi(t('Ask to unmute'), () => hostDo('ask_unmute', p.pid))];
    if (!voice && p.v) items.push(mi(t('Stop video'), () => hostDo('stop_video', p.pid)));
    if (p.s) items.push(mi(t('Stop share'), () => hostDo('stop_share', p.pid)));
    if (p.h) items.push(mi(t('Lower hand'), () => hostDo('lower_hand', p.pid)));
    if (!voice) items.push(mi(Number(settings.spot) === p.pid ? t('Remove spotlight') : t('Spotlight for everyone'), () => hostDo('spotlight', Number(settings.spot) === p.pid ? 0 : p.pid)));
    items.push(mi(t('Chat privately'), () => { chatTo = p.pid; openPanel('chat'); }));
    if (p.role !== 'host' && !p.guest) items.push(mi(p.role === 'cohost' ? t('Remove co-host') : t('Make co-host'), () => hostDo(p.role === 'cohost' ? 'uncohost' : 'cohost', p.pid)));
    items.push(mi(t('Rename'), () => { const nn = h('input', { class: 'lv__in', value: p.name }); note('', null); noteEl.firstChild.replaceWith(h('span', { style: 'display:flex;gap:8px;align-items:center' }, nn, h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: () => { hostDo('rename', p.pid, nn.value).then(poll); noteEl.remove(); noteEl = null; } }, t('Save')))); }));
    if (p.role !== 'host') items.push(h('hr'), mi(t('Remove from the meeting'), () => hostDo('remove', p.pid).then(poll), 'lv__sbtn--bad'));
    menu(anchor, items);
  }
  let search = '';
  function paintPanel() {
    if (!panel) return;
    const head = (title) => h('div', { class: 'lv__phead' }, h('span', { text: title }), h('button', { class: 'lv__x', type: 'button', 'aria-label': t('Close'), onclick: () => openPanel('') }, ic('x', 18)));
    if (panel === 'people') {
      const q = h('input', { class: 'lv__in', placeholder: t('Search'), value: search, oninput: (e) => { search = e.target.value; paintPanel(); q.focus(); } });
      const list = people.filter((p) => p.name.toLowerCase().includes(search.toLowerCase())).sort((a, b) => (b.pid === me.pid) - (a.pid === me.pid) || (!!b.h - !!a.h));
      const foot = host() ? h('div', { class: 'lv__pfoot' }, h('button', { class: 'lv__sbtn', type: 'button', onclick: () => hostDo('mute_all', 0, 1) }, t('Mute all')),
        h('button', { class: 'lv__sbtn', type: 'button', onclick: () => hostDo(locked ? 'unlock' : 'lock') }, t(locked ? 'Unlock meeting' : 'Lock meeting')),
        people.some((p) => p.h) ? h('button', { class: 'lv__sbtn', type: 'button', onclick: () => hostDo('lower_all') }, t('Lower all hands')) : null,
        h('button', { class: 'lv__sbtn', type: 'button', onclick: () => openPanel('settings') }, t('Host settings')))
        : h('div', { class: 'lv__pfoot' }, h('button', { class: 'lv__sbtn', type: 'button', onclick: () => api('/hand', { up: !(people.find((p) => p.pid === me.pid) || {}).h }).then(poll) }, '✋ ' + t((people.find((p) => p.pid === me.pid) || {}).h ? 'Lower hand' : 'Raise hand')), h('button', { class: 'lv__sbtn', type: 'button', onclick: renameMe }, t('Rename')));
      pnl.replaceChildren(head(tf('Participants ({1})', people.length)), h('div', { style: 'padding:8px 8px 0' }, q),
        h('div', { class: 'lv__pbody' }, host() && waiting.length ? h('div', {}, h('div', { class: 'lv__sec', style: 'display:flex;justify-content:space-between;align-items:center' }, h('span', { text: tf('Waiting room ({1})', waiting.length) }),
          h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: () => hostDo('admit_all').then(poll) }, t('Admit all'))), ...waiting.map((p) => personRow(p, true))) : null,
          h('div', { class: 'lv__sec', text: tf('In the meeting ({1})', people.length) }), ...list.map((p) => personRow(p, false))), foot);
    } else if (panel === 'chat') {
      const opts = [h('option', { value: '0', text: t('Everyone') }), ...people.filter((p) => p.pid !== me.pid && (host() || settings.chat !== 'host' || p.role !== 'attendee')).map((p) => h('option', { value: String(p.pid), text: p.name + (p.role !== 'attendee' ? ' (' + t(p.role === 'host' ? 'Host' : 'Co-host') + ')' : '') }))];
      const to = h('select', { 'aria-label': t('Send to'), onchange: (e) => { chatTo = Number(e.target.value); } }, ...opts); to.value = String(chatTo); if (to.value !== String(chatTo)) chatTo = 0;
      const box = h('textarea', { placeholder: settings.chat === 'none' && !host() ? t('The host has switched off chat.') : t('Type a message…'), disabled: settings.chat === 'none' && !host(), maxlength: 2000 });
      const send = async () => { const text = box.value.trim(); if (!text) return; box.value = ''; try { await api('/chat', { text, to: chatTo || undefined }); poll(); } catch (e) { box.value = text; toast(t(e.message), '', 'error'); } };
      box.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
      pnl.replaceChildren(head(t('Meeting chat')), h('div', { class: 'lv__pbody' }, chatLog), h('div', { class: 'lv__chatin' }, h('label', { style: 'display:flex;gap:6px;align-items:center;font-size:12.5px;color:#aaa' }, t('To') + ':', to), box,
        h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: send }, t('Send'))));
      chatLog.parentNode.scrollTop = 1e9;
    } else if (panel === 'polls') { paintPolls(head);
    } else if (panel === 'bo') { paintBo(head);
    } else if (panel === 'settings') {
      const sel = (key, label, opts) => h('label', { style: 'display:block;margin:10px 4px' }, h('span', { text: t(label), style: 'display:block;margin-bottom:4px;color:#cfcfd6' }),
        h('select', { class: 'lv__in', onchange: (e) => hostDo('settings', 0, { [key]: /^\d$/.test(e.target.value) ? Number(e.target.value) : e.target.value }).then(poll) }, ...opts.map(([v, l]) => { const o = h('option', { value: String(v), text: t(l) }); if (String(settings[key]) === String(v)) o.selected = true; return o; })));
      pnl.replaceChildren(head(t('Host settings')), h('div', { class: 'lv__pbody' },
        sel('share', 'Who can share the screen', [['all', 'Everyone'], ['host', 'Host and co-hosts only']]),
        sel('chat', 'Participants can chat with', [['all', 'Everyone'], ['host', 'Host and co-hosts only'], ['none', 'No one']]),
        sel('unmute', 'Participants can unmute themselves', [[1, 'Yes'], [0, 'No (they raise a hand)']]),
        sel('rename', 'Participants can rename themselves', [[1, 'Yes'], [0, 'No']]),
        h('div', { style: 'margin:14px 4px' }, h('button', { class: 'lv__sbtn', type: 'button', onclick: () => hostDo(locked ? 'unlock' : 'lock').then(poll) }, t(locked ? 'Unlock meeting' : 'Lock meeting')))));
    }
  }
  function addMsg(e) {
    const mine = e.from === me.pid, priv = !!e.to;
    const who = mine ? (priv ? tf('You to {1}', e.to_name || '') : t('You')) : (priv ? tf('{1} to you', e.name) : e.name);
    chatLog.append(h('div', { class: 'lv__msg' }, h('small', {}, who, priv ? h('i', { text: ' (' + t('privately') + ')' }) : null, ' · ' + new Date(e.at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })), h('p', { text: e.text })));
    msgs.push(e);
    if (panel !== 'chat' && !mine) { unread++; chatCount.hidden = false; chatCount.textContent = String(unread); note(e.name + ': ' + String(e.text).slice(0, 80), () => openPanel('chat'), t('Open chat')); }
    if (panel === 'chat') chatLog.parentNode.scrollTop = 1e9;
  }
  function sysLine(text) { chatLog.append(h('div', { class: 'lv__msg lv__msg--sys', text })); }
  const capLines = [];
  function caption(e) {
    if (!capsOn) return; capLines.push(e); if (capLines.length > 2) capLines.shift();
    caps.replaceChildren(...capLines.map((c) => h('div', {}, h('b', { text: c.name + ': ' }), c.text))); caps.hidden = false;
    clearTimeout(caption.tm); caption.tm = setTimeout(() => { caps.hidden = true; capLines.length = 0; }, 7000);
  }
  function flyReact(e) { const x = h('div', { class: 'lv__fly', style: 'left:' + (10 + Math.random() * 70) + '%' }, e.e, h('small', { text: e.name })); fly.append(x); setTimeout(() => x.remove(), 3500); }

  /* ---- polls (v109.122) ---- */
  async function loadPolls() { try { pollsCache = (await api('/polls')).polls; } catch { /* next time */ } if (panel === 'polls') paintPanel(); }
  function pollEvent(e) {
    if (e.t === 'open' && !host()) { pollDot.hidden = false; openPanel('polls'); }
    loadPolls();
  }
  function bars(p) {
    const tot = p.voted || 0;
    return h('div', { style: 'display:grid;gap:6px;margin:8px 0' }, p.options.map((o, i) => { const c = (p.results || [])[i] || 0, pc = tot ? Math.round(c * 100 / tot) : 0;
      return h('div', {}, h('div', { style: 'display:flex;justify-content:space-between;font-size:13px' }, h('span', { text: o }), h('b', { text: c + ' (' + pc + '%)' })),
        h('div', { style: 'height:8px;border-radius:4px;background:#2a2a32;overflow:hidden' }, h('i', { style: 'display:block;height:100%;width:' + pc + '%;background:#D4006A' })),
        p.who && p.who[i] && p.who[i].length ? h('small', { style: 'color:#9a9aa5', text: p.who[i].join(', ') }) : null); }));
  }
  // the panel repaints whenever the polls reload; the host's unfinished poll and a participant's unsent choice live here so a repaint keeps them
  let pollForm = null; const pollPick = {};
  function paintPolls(head) {
    pollDot.hidden = true;
    const list = pollsCache.map((p) => {
      const card = h('div', { style: 'border:1px solid #2c2c35;border-radius:10px;padding:10px;margin-bottom:10px' }, h('b', { text: p.question }),
        h('small', { style: 'display:block;color:#9a9aa5', text: [t(p.status === 'open' ? 'Open' : p.status === 'draft' ? 'Not launched' : 'Ended'), p.multi ? t('Choose any') : t('Choose one'), p.anonymous ? t('Anonymous') : '', tf('{1} answered', p.voted)].filter(Boolean).join(' · ') }));
      if (!host() && p.status === 'open') {
        const picks = p.options.map((o, i) => { const inp = h('input', { type: p.multi ? 'checkbox' : 'radio', name: 'poll' + p.id, value: String(i), onchange: () => { pollPick[p.id] = picks.map((l, j) => l.firstChild.checked ? j : -1).filter((j) => j >= 0); } }); if ((pollPick[p.id] || p.mine || []).includes(i)) inp.checked = true; return h('label', { style: 'display:flex;gap:8px;align-items:center;margin:6px 0' }, inp, h('span', { text: o })); });
        card.append(...picks, h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: async () => { const ch = picks.map((l, i) => l.firstChild.checked ? i : -1).filter((i) => i >= 0); try { await api('/polls/' + p.id + '/vote', { choice: ch }); delete pollPick[p.id]; toast(t('Thank you. Your answer is in.'), '', 'ok'); loadPolls(); } catch (x) { toast(t(x.message), '', 'error'); } } }, t(p.mine ? 'Change my answer' : 'Submit')));
      }
      if (p.results) card.append(bars(p));
      if (host()) {
        const act = (a, label) => h('button', { class: 'lv__sbtn', type: 'button', onclick: () => api('/polls', { action: a, id: p.id }).then(loadPolls).catch((x) => toast(t(x.message), '', 'error')) }, t(label));
        card.append(h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;margin-top:6px' }, p.status !== 'open' ? act('launch', p.status === 'draft' ? 'Launch' : 'Launch again') : act('end', 'End poll'),
          p.status === 'closed' ? act(p.shared ? 'unshare' : 'share', p.shared ? 'Stop sharing results' : 'Share results') : null, act('delete', 'Delete')));
      }
      return card;
    });
    let form = null;
    if (host() && pollForm) form = pollForm;
    else if (host()) {
      const qn = h('input', { class: 'lv__in', placeholder: t('Question'), maxlength: 400 });
      const opts = h('div', { style: 'display:grid;gap:6px' }); const addOpt = (v = '') => opts.append(h('input', { class: 'lv__in', placeholder: tf('Answer {1}', opts.children.length + 1), maxlength: 120, value: v }));
      addOpt(); addOpt();
      const multi = h('input', { type: 'checkbox' }), anon = h('input', { type: 'checkbox' });
      const make = async (launch) => { try { await api('/polls', { action: 'create', question: qn.value, options: [...opts.children].map((x) => x.value), multi: multi.checked ? 1 : 0, anonymous: anon.checked ? 1 : 0, launch: launch ? 1 : 0 }); pollForm = null; loadPolls(); } catch (x) { toast(t(x.message), '', 'error'); } };
      form = h('details', { open: !pollsCache.length, style: 'margin-top:6px' }, h('summary', { text: t('New poll'), style: 'cursor:pointer;margin-bottom:8px' }), h('div', { style: 'display:grid;gap:8px' }, qn, opts,
        h('button', { class: 'lv__sbtn', type: 'button', onclick: () => addOpt() }, '+ ' + t('Add an answer')),
        h('label', { style: 'display:flex;gap:8px;align-items:center' }, multi, t('People may choose more than one answer')), h('label', { style: 'display:flex;gap:8px;align-items:center' }, anon, t('Anonymous (names are not shown)')),
        h('div', { style: 'display:flex;gap:6px' }, h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: () => make(true) }, t('Launch now')), h('button', { class: 'lv__sbtn', type: 'button', onclick: () => make(false) }, t('Save for later')))));
      pollForm = form;
    }
    const ae = document.activeElement, keep = form && form.contains(ae) ? ae : null, sel = keep && typeof keep.selectionStart === 'number' ? [keep.selectionStart, keep.selectionEnd] : null;
    pnl.replaceChildren(head(t('Polls')), h('div', { class: 'lv__pbody' }, ...(list.length ? list : [h('p', { style: 'color:#9a9aa5', text: t(host() ? 'No poll yet. Write one below.' : 'No poll is open.') })]), form));
    if (keep) { keep.focus(); if (sel) try { keep.setSelectionRange(sel[0], sel[1]); } catch { /* not a text box */ } }
  }
  /* ---- breakout rooms (v109.122) ---- */
  let boData = null;
  async function loadBo() { try { boData = await api('/breakout'); } catch { boData = null; } if (panel === 'bo') paintPanel(); }
  function paintBo(head) {
    if (!boData) { loadBo(); pnl.replaceChildren(head(t('Breakout rooms')), h('div', { class: 'lv__pbody' }, h('div', { class: 'lv__spin', style: 'margin:20px auto' }))); return; }
    const d = boData, rooms = d.bo.rooms || [], open = !!d.bo.open, act = (body) => api('/breakout', body).then(loadBo).catch((x) => toast(t(x.message), '', 'error'));
    const body = h('div', { class: 'lv__pbody' });
    if (!host()) {
      body.append(h('p', { style: 'color:#9a9aa5', text: t('Choose the room you want to join.') }), ...rooms.map((r) => h('div', { class: 'lv__person' }, h('b', { text: r.name, style: 'flex:1' }), h('small', { text: tf('{1} people', d.people.filter((p) => p.room === r.id).length) }),
        h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: () => act({ action: 'choose', room: r.id }).then(poll) }, t(d.me === r.id ? 'You are here' : 'Join')))),
        d.me ? h('button', { class: 'lv__sbtn', type: 'button', onclick: () => act({ action: 'choose', room: 0 }).then(poll) }, t('Back to the main room')) : null);
    } else if (!rooms.length) {
      const n = h('input', { class: 'lv__in', type: 'number', min: 1, max: 50, value: Math.max(2, Math.min(50, Math.ceil((allPeople.length - 1) / 4))) });
      const mode = h('select', { class: 'lv__in' }, h('option', { value: 'auto', text: t('Share people out at random') }), h('option', { value: 'manual', text: t('I will put people in rooms') }), h('option', { value: 'choose', text: t('Let participants choose a room') }));
      body.append(h('label', { style: 'display:block;margin:6px 0' }, t('How many rooms'), n), h('label', { style: 'display:block;margin:6px 0' }, t('How people are placed'), mode),
        h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: () => act({ action: 'setup', count: Number(n.value), mode: mode.value }) }, t('Make the rooms')));
    } else {
      const plan = d.bo.plan || {};
      const where = (p) => open ? p.room : Number(plan[p.pid] || 0);
      const pick = (p) => { const sel = h('select', { class: 'lv__in', style: 'width:auto;padding:4px', onchange: (e) => act({ action: 'assign', pid: p.pid, room: Number(e.target.value) }) }, h('option', { value: '0', text: t('Main room') }), ...rooms.map((r) => h('option', { value: String(r.id), text: r.name }))); sel.value = String(where(p)); return sel; };
      const others = d.people.filter((p) => p.pid !== me.pid);
      body.append(...[{ id: 0, name: t('Main room') }, ...rooms].map((r) => h('div', { style: 'border:1px solid #2c2c35;border-radius:10px;padding:8px;margin-bottom:8px' },
        h('div', { style: 'display:flex;align-items:center;gap:8px' }, h('b', { text: r.name, style: 'flex:1' }), open ? h('button', { class: 'lv__sbtn', type: 'button', onclick: () => act({ action: 'join', room: r.id }).then(poll) }, t(myRoom === r.id ? 'You are here' : r.id ? 'Join' : 'Back to the main room')) : null),
        ...others.filter((p) => where(p) === r.id).map((p) => h('div', { class: 'lv__person', style: 'padding:4px 2px' }, h('span', { text: p.name, style: 'flex:1;font-size:13px' }), pick(p))))));
      if (!open) body.append(h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap' }, h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: () => act({ action: 'open' }).then(poll) }, t('Open all rooms')), h('button', { class: 'lv__sbtn', type: 'button', onclick: () => act({ action: 'setup', count: 0, mode: 'manual' }).then(() => { boData.bo.rooms = []; paintPanel(); }) }, t('Start again'))));
      else {
        const msg = h('input', { class: 'lv__in', placeholder: t('Message to every room'), maxlength: 500 });
        body.append(h('div', { style: 'display:flex;gap:6px;margin:6px 0' }, msg, h('button', { class: 'lv__sbtn', type: 'button', onclick: () => { if (msg.value.trim()) act({ action: 'message', text: msg.value }).then(() => { msg.value = ''; }); } }, t('Send'))),
          h('button', { class: 'lv__sbtn lv__sbtn--bad', type: 'button', onclick: () => act({ action: 'close', seconds: 60 }) }, t('Close all rooms (60 seconds)')));
      }
    }
    pnl.replaceChildren(head(t('Breakout rooms')), body);
  }
  let cdT = null;
  function countdownNote(sec) {
    clearInterval(cdT); let left = sec || 0;
    const say = () => note(tf('Breakout rooms close in {1} seconds. You will come back to the main room.', left));
    say(); cdT = setInterval(() => { left -= 1; if (left <= 0) { clearInterval(cdT); poll(); return; } if (left % 10 === 0) say(); }, 1000);
  }
  /* ---- recording (v109.122): the host's browser films the meeting and sends it every five seconds ---- */
  let recMix = null;
  function paintRec() {
    recShow.hidden = !rec; if (rec) recShow.textContent = tf('Recording ({1})', rec.by);
    recBtn.classList.toggle('is-off', !!recorder); recBtn.querySelector('.lv__lbl').textContent = t(recorder ? 'Stop recording' : 'Record');
  }
  async function setRecord(on) {
    if (!on) { if (recorder) { recStop(); } return; }
    if (rec) { toast(tf('{1} is already recording this meeting.', rec.by), '', 'info'); return; }
    if (!window.MediaRecorder) { toast(t('This browser cannot record. Use Chrome or Edge on a computer.'), '', 'error'); return; }
    const W = 960, Hh = 540, cv = h('canvas', { width: W, height: Hh }), g = cv.getContext('2d');
    const mime = ['video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4'].find((x) => MediaRecorder.isTypeSupported(x)) || '';
    let rid, partMax = 18.5;
    try { const r0 = await api('/record', { on: 1, mime }); rid = r0.id; partMax = r0.max_mb || 18.5; } catch (x) { toast(t(x.message), '', 'error'); return; }
    // the picture: the shared screen if there is one, otherwise up to nine people, with their names
    const draw = () => {
      g.fillStyle = '#0f0f12'; g.fillRect(0, 0, W, Hh);
      const scr = [...tiles.values()].find((x) => x.screen && x.el.isConnected && x.video.srcObject);
      const list = scr ? [scr] : [...tiles.values()].filter((x) => !x.screen && x.el.isConnected).slice(0, 9);
      const n = list.length || 1, cols = Math.ceil(Math.sqrt(n)), rows = Math.ceil(n / cols), cw = W / cols, ch = Hh / rows;
      list.forEach((x, i) => {
        const cx = (i % cols) * cw, cy = Math.floor(i / cols) * ch, p = allPeople.find((q) => q.pid === x.pid) || {};
        g.fillStyle = '#1d1d23'; g.fillRect(cx + 4, cy + 4, cw - 8, ch - 8);
        if (!x.video.hidden && x.video.videoWidth) { const r = Math.min((cw - 8) / x.video.videoWidth, (ch - 8) / x.video.videoHeight); const vw = x.video.videoWidth * r, vh = x.video.videoHeight * r; g.drawImage(x.video, cx + (cw - vw) / 2, cy + (ch - vh) / 2, vw, vh); }
        else { g.fillStyle = '#D4006A'; g.beginPath(); g.arc(cx + cw / 2, cy + ch / 2, Math.min(cw, ch) / 6, 0, 7); g.fill(); g.fillStyle = '#fff'; g.font = 'bold ' + Math.round(Math.min(cw, ch) / 8) + 'px sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(initials(p.name), cx + cw / 2, cy + ch / 2); }
        g.textAlign = 'left'; g.textBaseline = 'alphabetic'; g.font = '16px sans-serif'; const label = scr ? tf('{1} is sharing', p.name || '') : (p.name || '');
        g.fillStyle = 'rgba(0,0,0,.6)'; g.fillRect(cx + 10, cy + ch - 36, g.measureText(label).width + 16, 26); g.fillStyle = '#fff'; g.fillText(label, cx + 18, cy + ch - 18);
      });
    };
    const drawT = setInterval(draw, 66); draw();
    // the sound: everyone heard in the room, and her own microphone
    const c = ac(); const dest = c.createMediaStreamDestination(); const mixed = new Set();
    recMix = (ms) => { if (!ms || mixed.has(ms)) return; mixed.add(ms); try { c.createMediaStreamSource(ms).connect(dest); } catch { /* not this one */ } };
    sounds.querySelectorAll('audio').forEach((a) => recMix(a.srcObject)); if (micTrack) recMix(new MediaStream([micTrack]));
    const stream = new MediaStream([...cv.captureStream(15).getVideoTracks(), ...dest.stream.getAudioTracks()]);
    /* v109.138 (Azeez: "one single consolidated video, no matter how long the meeting takes"): one recording from start to stop, sent every
       five seconds. If it is stopped and started again, or the browser reconnects, WDOS joins the parts into one video after the meeting. */
    let seq = 0, q2 = Promise.resolve(), failed = 0, partBytes = 0, rolling = false, stopping = false;
    const send = (blob) => { const myRid = rid; q2 = q2.then(async () => {
      for (let tries = 0; tries < 4; tries++) {
        try { const r = await fetch('/api/live/r/' + code + '/record/' + myRid + '/piece?seq=' + seq, { method: 'POST', credentials: 'same-origin', headers: { 'X-WDOS': '1', 'X-Live': j.token, 'Content-Type': 'application/octet-stream' }, body: blob });
          const d = await r.json().catch(() => ({})); if (r.ok) { seq = d.next ?? seq + 1; partBytes += blob.size; return; } if (r.status === 413 || r.status === 507) { toast(d.message || t('The recording stopped.'), '', 'error'); stopping = true; recorder && recorder.state !== 'inactive' && recorder.stop(); return; } }
        catch { /* the network: try again */ }
        await new Promise((res) => setTimeout(res, 1500 * (tries + 1)));
      }
      failed++; if (failed === 1) toast(t('Part of the recording could not be sent. WDOS keeps trying.'), '', 'error');
    }); };
    const begin = () => {
      recorder = new MediaRecorder(stream, Object.assign({ videoBitsPerSecond: 360000, audioBitsPerSecond: 48000 }, mime ? { mimeType: mime } : {}));
      recorder.ondataavailable = (e) => { if (e.data && e.data.size) { send(e.data); } };
      recorder.onstop = () => {
        if (rolling && !stopping && !ended) { q2.then(async () => { try { const r = await api('/record', { on: 1, next_part: 1, mime }); rid = r.id; seq = 0; partBytes = 0; rolling = false; begin(); } catch (x) { rolling = false; stopping = true; finish(); toast(t(x.message), '', 'error'); } }); return; }
        finish();
      };
      recorder.start(5000); paintRec();
    };
    recStop = () => { stopping = true; if (recorder && recorder.state !== 'inactive') recorder.stop(); };
    const finish = () => { clearInterval(drawT); recMix = null; recorder = null; paintRec(); q2.then(() => api('/record', { on: 0 }).catch(() => {})).then(() => { if (!ended) toast(t('Recording saved. It is on the meeting page in WDOS.'), '', 'ok'); }); };
    begin();
  }

  /* ---- the heartbeat: every second and a half ---- */
  let pollT = null, fails = 0, busy = false;
  // every 1.5 s, slower in a big room so shared hosting keeps up (2.5 s from 26 people, 3.5 s from 61)
  const beat = () => { if (ended) return; poll().finally(() => { pollT = setTimeout(beat, people.length > 60 ? 3500 : people.length > 25 ? 2500 : 1500); }); };
  async function poll() {
    if (ended || busy) return; busy = true;
    try {
      const r = await api('/poll?after=' + last); fails = 0; netChip.hidden = !!(pc && pc.connectionState === 'connected') || !pc ? netChip.hidden : netChip.hidden;
      if (r.status === 'ended') return exit(t('The host ended the meeting.') + (r.minutes ? ' ' + t(r.minutes) : ''));
      if (r.status === 'removed') return exit(t('The host removed you from this meeting.'));
      if (r.status === 'left') { if (rejoin) { const nj = await rejoin(); api = liveApi(code, nj.token); me.pid = nj.pid; me.role = nj.role; serial(reconnect); } return; }
      if (r.status === 'waiting') return;
      allPeople = r.people; myRoom = r.me ? (r.me.room || 0) : 0; people = allPeople.filter((p) => (p.room || 0) === myRoom);      // v109.122: you see and hear your own breakout room
      settings = r.settings || {}; locked = !!r.locked; waiting = r.waiting || []; lockChip.hidden = !locked;
      bo = settings.bo || null; rec = r.rec || null; paintRec();
      if (r.me) { me.role = r.me.role; me.name = r.me.name; }
      if (!startedAt && r.started_at) startedAt = new Date(r.started_at);
      for (const e of r.events) { last = Math.max(last, e.id); handle(e); }
      endBtn.firstChild.textContent = t(host() ? 'End' : 'Leave'); boBtn.hidden = !host(); recBtn.hidden = !host() || M.can_record === false;      // v109.126: only where recording is switched on
      // the Polls and Breakout panels repaint from their own data when it changes; repainting them on every beat wiped what the host was typing
      layout(); if (panel !== 'polls' && panel !== 'bo') paintPanel(); serial(syncMedia);
    } catch (e) {
      if (e.status === 410) return exit(t('This meeting has ended.'));
      if (e.status === 401) { if (rejoin) { try { const nj = await rejoin(); api = liveApi(code, nj.token); me.pid = nj.pid; serial(reconnect); } catch { exit(t('You were disconnected. Join again from the link.')); } } return; }
      if (++fails > 1) netChip.hidden = false;
    } finally { busy = false; }
  }
  function handle(e) {
    const toMe = e.to === me.pid;
    if (e.k === 'chat') return addMsg(e);
    if (e.k === 'cap') return caption(e);
    if (e.k === 'react') return flyReact(e);
    if (e.k === 'poll') { pollEvent(e); return; }
    if (e.k === 'sys') {
      const txt = { joined: tf('{1} joined', e.name), left: tf('{1} left', e.name), hand: tf('{1} raised a hand', e.name), waiting: tf('{1} is in the waiting room', e.name), renamed: tf('{1} is now {2}', e.old, e.name), cohost: tf('{1} is now a co-host', e.name), uncohost: tf('{1} is no longer a co-host', e.name), lock: t('The meeting is locked'), unlock: t('The meeting is unlocked') }[e.t];
      if (txt) sysLine(txt);
      if (e.t === 'waiting' && host()) note(txt, () => openPanel('people'), t('See waiting room'));
      if (e.t === 'hand' && host() && e.from !== me.pid) note(txt);
      return;
    }
    if (e.k === 'cmd') {
      if (e.t === 'end') return exit(t('The host ended the meeting.'));
      if ((e.t === 'mute' && toMe) || (e.t === 'mute_all' && !host())) { if (aOn) setMic(false, true); note(t('The host muted you.')); }
      if (e.t === 'ask_unmute' && toMe) note(t('The host asks you to unmute.'), () => setMic(true), t('Unmute'));
      if (e.t === 'stop_video' && toMe && vOn) { setCam(false); note(t('The host stopped your video.')); }
      if (e.t === 'stop_share' && toMe && sharing) { setShare(false); note(t('The host stopped your screen share.')); }
      if ((e.t === 'lower_hand' && toMe) || e.t === 'lower_all') { /* the list shows it */ }
      if (e.t === 'removed' && toMe) return exit(t('The host removed you from this meeting.'));
      if (e.t === 'spotlight') { if (e.pid) view = 'speaker'; }
      if (e.t === 'bo_open') { if (!host()) note(e.choose ? t('Breakout rooms are open. Choose a room.') : t('Breakout rooms are open. You are moving to your room.'), e.choose ? () => openPanel('bo') : null, t('Choose a room')); }
      if (e.t === 'bo_moved' && toMe) note(tf('The host moved you to {1}.', e.name));
      if (e.t === 'bo_msg') note(tf('Message from {1}: {2}', e.name, e.text));
      if (e.t === 'bo_closing') countdownNote(e.seconds);
      if (e.t === 'bo_closed') note(t('Breakout rooms are closed. You are back in the main room.'));
      if (/^bo_/.test(e.t) && panel === 'bo') loadBo();
      if (e.t === 'rec') note(e.on ? tf('{1} started recording this meeting.', e.by) : t('Recording stopped.'));
    }
  }
  const tick = setInterval(() => { if (!startedAt) return; const s = Math.max(0, Math.floor((Date.now() - startedAt) / 1000)); const hh = Math.floor(s / 3600); clock.textContent = (hh ? hh + ':' : '') + String(Math.floor(s / 60) % 60).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); }, 1000);
  const keys = (e) => {
    if (!e.altKey) return; const k = e.key.toLowerCase();
    const act = { a: () => setMic(!aOn), v: () => !voice && setCam(!vOn), s: () => setShare(!sharing), h: () => openPanel(panel === 'chat' ? '' : 'chat'), u: () => openPanel(panel === 'people' ? '' : 'people'), y: () => api('/hand', { up: !(people.find((p) => p.pid === me.pid) || {}).h }).then(poll) }[k];
    if (act) { e.preventDefault(); act(); }
  };
  document.addEventListener('keydown', keys);

  /* ---- leaving ---- */
  async function leave() { await api('/leave', {}).catch(() => {}); exit(t('You left the meeting.')); }
  function exit(msg) {
    if (ended) return; ended = true;
    clearTimeout(pollT); clearInterval(tick); clearInterval(talkTimer); document.removeEventListener('keydown', keys); window.removeEventListener('resize', layout); if (ro) ro.disconnect();
    try { scribe && scribe.disconnect(); } catch { /* gone */ }
    if (recorder) { try { recorder.stop(); } catch { /* gone */ } }
    [micTrack, camTrack, scrTrack].forEach((tk) => tk && tk.stop()); try { pc && pc.close(); } catch { /* gone */ } try { ctx && ctx.close(); } catch { /* gone */ }
    try { wake && wake.release(); } catch { /* gone */ }
    wrap.remove(); document.body.classList.remove('in-call'); onExit && onExit(msg);
  }
  window.addEventListener('pagehide', () => { if (!ended) navigator.sendBeacon && fetch('/api/live/r/' + code + '/leave', { method: 'POST', keepalive: true, headers: { 'X-WDOS': '1', 'X-Live': j.token, 'Content-Type': 'application/json' }, body: '{}' }).catch(() => {}); });

  /* ---- start ---- */
  if (micTrack) { micTrack.enabled = aOn; listenMe(); } else aOn = false;
  if (!camTrack) vOn = false;
  paintBar(); layout(); postState().catch(() => {});
  serial(connect); beat();
  if (M.ai) setTimeout(() => note(t('This meeting is transcribed for the captions and the AI minutes while your microphone is on.')), 1500);
  return { leave, exit };
}
