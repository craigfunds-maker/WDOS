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
  const top = h('div', { class: 'lv__top' }, h('span', { class: 'lv__title', text: M.title }), infoBtn, recChip, lockChip, netChip, h('span', { class: 'lv__sp' }), clock, voice ? null : viewBtn,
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
  const moreBtn = btn('more', 'More', (e) => moreMenu(e.currentTarget));
  const endBtn = h('button', { class: 'lv__btn lv__btn--end', type: 'button', onclick: (e) => host() ? endMenu(e.currentTarget) : leave() }, h('span', { text: t(host() ? 'End' : 'Leave') }));
  const bar = h('div', { class: 'lv__bar' }, micBtn, voice ? null : camBtn, pplBtn, chatBtn, shareBtn, reactBtn, moreBtn, endBtn);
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
    try { await postState(); } catch (e) { aOn = was; if (micTrack) micTrack.enabled = was; paintBar(); if (!quiet) toast(e.message, '', 'error'); }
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
      try { await postState(); } catch (e) { sharing = false; scrTrack.stop(); scrTrack = null; toast(e.message, '', 'error'); paintBar(); return; }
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
  const serial = (fn) => (queue = queue.then(fn).catch((e) => { console.warn('[live]', e); if (e && e.code === 'sfu_off') toast(e.message, '', 'error'); }));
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
      listen(info.pid, a.srcObject); return;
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
  const hostDo = (action, pid, value) => api('/host', { action, pid, value }).catch((e) => toast(e.message, '', 'error'));
  function reactMenu(anchor) {
    const mineP = people.find((p) => p.pid === me.pid) || {};
    menu(anchor, [h('div', { style: 'display:flex;gap:2px;padding:4px' }, REACTS.map((e) => h('button', { type: 'button', style: 'font-size:24px;justify-content:center;width:auto;padding:6px', onclick: () => { openMenu && openMenu.close(); api('/react', { e }).catch(() => {}); } }, e))),
      h('hr'), mi(mineP.h ? '✋ ' + t('Lower hand') : '✋ ' + t('Raise hand'), () => api('/hand', { up: !mineP.h }).then(() => poll()).catch(() => {}))]);
  }
  function moreMenu(anchor) {
    const items = [mi((capsOn ? '✓ ' : '') + t('Show captions'), () => { capsOn = !capsOn; caps.hidden = true; }), mi(t('Meeting info'), toggleInfo), mi(t('Rename'), renameMe)];
    if (!voice) items.push(mi(t(view === 'gallery' ? 'Speaker view' : 'Gallery view'), () => { view = view === 'gallery' ? 'speaker' : 'gallery'; pinned = 0; layout(); }));
    if (window.innerWidth <= 760 && navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia) items.push(mi(t(sharing ? 'Stop share' : 'Share screen'), () => setShare(!sharing)));
    if (host()) items.push(h('hr'), mi(t(locked ? 'Unlock meeting' : 'Lock meeting'), () => hostDo(locked ? 'unlock' : 'lock')), mi(t('Host settings'), () => openPanel('settings')));
    menu(anchor, items);
  }
  function endMenu(anchor) {
    menu(anchor, [mi(t('End meeting for all'), async () => { await hostDo('end'); exit(t('You ended the meeting. The minutes will be sent to everyone shortly.')); }, 'lv__sbtn--bad'), mi(t('Leave meeting'), leave)]);
  }
  async function renameMe() {
    const p = h('input', { class: 'lv__in', value: me.name, maxlength: 80 });
    note('', null); noteEl.firstChild.replaceWith(h('span', { style: 'display:flex;gap:8px;align-items:center' }, t('Your name') + ':', p, h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: async () => { try { await api('/rename', { name: p.value }); me.name = p.value; noteEl && noteEl.remove(); noteEl = null; poll(); } catch (e) { toast(e.message, '', 'error'); } } }, t('Save'))));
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
      const send = async () => { const text = box.value.trim(); if (!text) return; box.value = ''; try { await api('/chat', { text, to: chatTo || undefined }); poll(); } catch (e) { box.value = text; toast(e.message, '', 'error'); } };
      box.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
      pnl.replaceChildren(head(t('Meeting chat')), h('div', { class: 'lv__pbody' }, chatLog), h('div', { class: 'lv__chatin' }, h('label', { style: 'display:flex;gap:6px;align-items:center;font-size:12.5px;color:#aaa' }, t('To') + ':', to), box,
        h('button', { class: 'lv__sbtn lv__sbtn--pri', type: 'button', onclick: send }, t('Send'))));
      chatLog.parentNode.scrollTop = 1e9;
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
      people = r.people; settings = r.settings || {}; locked = !!r.locked; waiting = r.waiting || []; lockChip.hidden = !locked;
      if (r.me) { me.role = r.me.role; me.name = r.me.name; }
      if (!startedAt && r.started_at) startedAt = new Date(r.started_at);
      for (const e of r.events) { last = Math.max(last, e.id); handle(e); }
      endBtn.firstChild.textContent = t(host() ? 'End' : 'Leave');
      layout(); paintPanel(); serial(syncMedia);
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
