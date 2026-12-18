/* v109.121: #/meet/CODE?pwd=123456. The page before the WDOS Live room, like Zoom's: the meeting's title and flier, a
 * countdown when it is not open yet, her camera and microphone to check, her name (a guest types it; an account is known),
 * the passcode (filled from the link), then Join. Anyone with the link can come; signed-in WDOS accounts need no passcode. */
import { h, t, tf, toast } from '../ui.js';
import { app } from '../app.js';
import { openRoom, liveCss, liveApi, ic } from '../live/room.js';

const store = { get: (k) => { try { return localStorage.getItem(k) || ''; } catch { return ''; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* private mode */ } } };
const device = () => { let d = store.get('wdos.live.dev'); if (!d) { d = Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join(''); store.set('wdos.live.dev', d); } return d; };
const whenText = (iso) => new Date(iso).toLocaleString([], { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });

export async function render(root, { code }) {
  liveCss();
  const box = h('div', { class: 'lvj' }); root.append(box);
  const center = (...kids) => box.replaceChildren(h('div', { class: 'lvj__card', style: 'grid-template-columns:1fr;max-width:560px;text-align:center' }, ...kids));
  const pwd = (new URLSearchParams((location.hash.split('?')[1] || ''))).get('pwd') || '';
  if (!code) return askCode();
  let info;
  try { info = (await liveApi(code)('')).room; }
  catch (e) { return center(h('h1', { text: t('Meeting not found') }), h('p', { class: 'muted', text: e.message }), h('a', { class: 'lvj__join', style: 'display:block;text-decoration:none', href: '#/meet' }, t('Enter a meeting ID'))); }
  document.title = info.title + ' · WDOS Live';
  if (info.open === 'cancelled' || info.open === 'ended') {
    return center(h('h1', { text: info.title }), h('p', { class: 'muted', text: t(info.open === 'cancelled' ? 'This meeting was cancelled.' : 'This meeting has ended.') }),
      app.user ? h('a', { class: 'lvj__join', style: 'display:block;text-decoration:none', href: '#/live' }, t('Open my meetings')) : null);
  }
  if (!info.relay) return center(h('h1', { text: info.title }), h('p', { class: 'muted', text: t('WDOS Live needs the Cloudflare call relay, which is not set up. WODDI HQ can set it up.') }));
  const voice = info.kind === 'voice';
  /* the camera and microphone check */
  let stream = null, aOn = true, vOn = !voice, meterT = null;
  const video = h('video', { autoplay: true, playsinline: true, muted: true }); video.muted = true;
  const meterBar = h('i'), meter = h('div', { class: 'lvj__meter', title: t('Microphone level') }, meterBar);
  const micB = h('button', { class: 'lvj__round', type: 'button', 'aria-label': t('Microphone'), onclick: () => { aOn = !aOn; paint(); } });
  const camB = h('button', { class: 'lvj__round', type: 'button', 'aria-label': t('Camera'), onclick: async () => { vOn = !vOn; if (vOn && !(stream && stream.getVideoTracks().length)) await getMedia(); paint(); } });
  const prevNote = h('div', { style: 'color:#bbb;padding:20px;text-align:center' });
  const prev = h('div', { class: 'lvj__prev' }, prevNote, video, meter, h('div', { class: 'lvj__tools' }, micB, voice ? null : camB));
  function paint() {
    micB.replaceChildren(ic(aOn ? 'mic' : 'micoff')); micB.classList.toggle('is-off', !aOn);
    camB.replaceChildren(ic(vOn ? 'cam' : 'camoff')); camB.classList.toggle('is-off', !vOn);
    stream && stream.getAudioTracks().forEach((tk) => { tk.enabled = aOn; }); stream && stream.getVideoTracks().forEach((tk) => { tk.enabled = vOn; });
    const hasV = vOn && stream && stream.getVideoTracks().length; video.hidden = !hasV;
    prevNote.textContent = voice ? t('Voice call: only your voice is sent.') : hasV ? '' : t('Your camera is off.');
  }
  async function getMedia() {
    try { stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true }, video: voice ? false : { width: { ideal: 640 }, height: { ideal: 360 }, frameRate: { ideal: 24 } } }); }
    catch {
      try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); vOn = false; toast(t('WDOS cannot use your camera'), t('You can still join with your voice.'), 'info'); }
      catch { stream = null; aOn = false; vOn = false; prevNote.textContent = t('WDOS cannot use your microphone or camera. You can still join to watch and listen, and allow them later in your browser settings.'); }
    }
    if (stream) { video.srcObject = stream; startMeter(); }
  }
  function startMeter() {
    try {
      const c = new (window.AudioContext || window.webkitAudioContext)(); const an = c.createAnalyser(); an.fftSize = 256; c.createMediaStreamSource(stream).connect(an); const d = new Uint8Array(an.frequencyBinCount);
      meterT = setInterval(() => { if (!document.body.contains(meterBar)) { clearInterval(meterT); c.close().catch(() => {}); return; } an.getByteFrequencyData(d); const v = d.reduce((a, b) => a + b, 0) / d.length; meterBar.style.width = (aOn ? Math.min(100, v * 1.6) : 0) + '%'; }, 90);
    } catch { meter.hidden = true; }
  }
  /* her name and the passcode */
  const name = h('input', { class: 'lv__in', maxlength: 80, autocomplete: 'name', value: store.get('wdos.live.name'), placeholder: t('Your full name') });
  const email = h('input', { class: 'lv__in', type: 'email', maxlength: 190, autocomplete: 'email', value: store.get('wdos.live.email'), placeholder: t('So the minutes can reach you (optional)') });
  const pass = h('input', { class: 'lv__in', inputmode: 'numeric', maxlength: 8, value: pwd, placeholder: '123456' });
  const err = h('p', { class: 'lvj__err', role: 'alert' });
  const joinB = h('button', { class: 'lvj__join', type: 'button', onclick: () => join() }, t(voice ? 'Join the call' : 'Join the meeting'));
  const count = h('div', { class: 'lvj__count' }); let countT = null;
  const early = info.open === 'early';
  const side = h('div', {},
    h('p', { class: 'muted', style: 'margin:0;font-size:12.5px;letter-spacing:.04em;text-transform:uppercase', text: t(voice ? 'WDOS Live voice call' : 'WDOS Live video meeting') }),
    h('h1', { text: info.title }), h('p', { class: 'muted', text: whenText(info.starts_at) + ' · ' + tf('Host: {1}', info.host) }),
    info.flier ? h('img', { class: 'lvj__flier', src: info.flier, alt: t('Meeting flier') }) : null,
    early ? h('div', {}, h('p', { class: 'muted', style: 'margin:8px 0 0', text: t('The room opens 30 minutes before the start. Starts in') }), count) : null,
    info.me ? h('p', { text: tf('Signed in as {1}', info.me.name) }) : h('div', {}, h('label', { text: t('Your name') }), name, h('label', { text: t('Your email') }), email),
    info.need_pass ? h('div', {}, h('label', { text: t('Passcode') }), pass) : null,
    !info.me && !info.guests ? h('p', { class: 'muted', text: t('This meeting is for WDOS accounts only.') }) : null,
    !info.me ? h('p', { class: 'muted', style: 'font-size:12.5px' }, t('Have a WDOS account?') + ' ', h('a', { href: '#/login', style: 'color:#ff8fc4', onclick: () => { try { sessionStorage.setItem('wdos.after', location.hash); } catch { /* none */ } } }, t('Sign in first'))) : null,
    info.ai ? h('p', { class: 'muted', style: 'font-size:12.5px' }, t('This meeting is transcribed while your microphone is on, so WDOS can send everyone accurate minutes.')) : null,
    joinB, err);
  box.replaceChildren(h('div', { class: 'lvj__card' }, h('div', {}, prev, h('p', { class: 'muted', style: 'font-size:12.5px;margin:8px 0 0', text: t('Check how you look and sound before you join. You can change this in the meeting.') })), side));
  paint(); getMedia().then(paint);
  if (early) {
    const opens = new Date(info.opens_at), start = new Date(info.starts_at); joinB.disabled = !(info.me && info.me.invited && app.user && app.user.is_hq);
    const step = () => { const s = Math.max(0, Math.round((start - Date.now()) / 1000)); count.textContent = (s >= 86400 ? Math.floor(s / 86400) + 'd ' : '') + String(Math.floor(s / 3600) % 24).padStart(2, '0') + ':' + String(Math.floor(s / 60) % 60).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
      if (Date.now() >= opens.getTime()) { clearInterval(countT); joinB.disabled = false; count.textContent = t('The room is open'); } };
    step(); countT = setInterval(step, 1000);
  }
  let body = null;
  async function join() {
    err.textContent = ''; joinB.disabled = true; joinB.textContent = t('Joining…');
    body = { device: device(), pwd: pass.value };
    if (!info.me) { body.name = name.value.trim(); body.email = email.value.trim(); store.set('wdos.live.name', body.name); store.set('wdos.live.email', body.email); }
    try {
      const j = await liveApi(code)('/join', body);
      clearInterval(countT);
      if (j.state === 'waiting') return waitRoom(j);
      enter(j);
    } catch (e) {
      err.textContent = e.message; joinB.disabled = false; joinB.textContent = t(voice ? 'Join the call' : 'Join the meeting');
      if (e.code === 'early' && e.data && e.data.opens_at) err.textContent += ' ' + tf('It opens at {1}.', new Date(e.data.opens_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
    }
  }
  function waitRoom(j) {
    box.replaceChildren(h('div', { class: 'lvj__card', style: 'grid-template-columns:1fr;max-width:520px;text-align:center' }, h('div', { class: 'lv__spin', style: 'margin:10px auto' }),
      h('h1', { text: t('Please wait. The host will let you in soon.') }), h('p', { class: 'muted', text: info.title }),
      h('button', { class: 'lv__sbtn', type: 'button', style: 'margin:12px auto 0', onclick: () => { liveApi(code, j.token)('/leave', {}).catch(() => {}); clearInterval(wt); location.hash = '#/meet/' + code + (pwd ? '?pwd=' + pwd : ''); location.reload(); } }, t('Leave'))));
    const api = liveApi(code, j.token);
    const wt = setInterval(async () => {
      try { const r = await api('/poll?after=0'); if (r.status === 'in') { clearInterval(wt); enter(Object.assign({}, j, { state: 'in' })); } else if (r.status === 'removed') { clearInterval(wt); finish(t('The host did not let you in.')); } else if (r.status === 'ended') { clearInterval(wt); finish(t('This meeting has ended.')); } }
      catch { /* try again */ }
    }, 2500);
  }
  function enter(j) {
    clearInterval(meterT);
    openRoom({ code, j, stream, audioOn: aOn && !(j.meeting.mute_on_entry && j.role === 'attendee'), videoOn: vOn, rejoin: async () => liveApi(code)('/join', body), onExit: finish });
    if (j.meeting.mute_on_entry && j.role === 'attendee' && aOn) toast(t('You joined muted'), t('Tap Unmute when you want to speak.'), 'info');
  }
  function finish(msg) {
    center(h('h1', { text: msg }), h('p', { class: 'muted', text: info.title }), info.ai ? h('p', { class: 'muted', text: t('The minutes will reach everyone invited, in the app and by email.') }) : null,
      h('div', { style: 'display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:10px' }, h('button', { class: 'lv__sbtn', type: 'button', onclick: () => location.reload() }, t('Rejoin')),
        app.user ? h('a', { class: 'lv__sbtn lv__sbtn--pri', href: '#/live', style: 'text-decoration:none' }, t('Back to WDOS')) : null));
  }
  function askCode() {
    const id = h('input', { class: 'lv__in', placeholder: 'abc-defg-hjk', maxlength: 16 }), pw = h('input', { class: 'lv__in', inputmode: 'numeric', placeholder: t('Passcode'), maxlength: 8 });
    center(h('h1', { text: t('Join a WDOS Live meeting') }), h('label', { text: t('Meeting ID') }), id, h('label', { text: t('Passcode') }), pw,
      h('button', { class: 'lvj__join', type: 'button', onclick: () => { const c = id.value.trim().toLowerCase().replace(/\s+/g, ''); if (c) { location.hash = '#/meet/' + c + (pw.value ? '?pwd=' + encodeURIComponent(pw.value.trim()) : ''); } } }, t('Continue')));
  }
}
