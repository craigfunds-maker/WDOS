/* v109.138 (Azeez, 30 Dec 2026): the meeting recap, "like the Google Meet video that gives a summary of who said what, what was said and the
 * action points, showing the people who spoke and what they said, and an executive summary". It is not the full length: the highlight
 * moments are played from the meeting's one video, each with the speaker's name and what she said on screen; the full recording is always
 * there to watch and download. The host or HQ can save the recap as a short video file that anyone invited can download. */
import { h, t, tf, icon, toast } from '../ui.js';
import { api } from '../api.js';

const clock = (ms) => { if (ms === null || ms === undefined) return ''; const s = Math.round(ms / 1000); const hh = Math.floor(s / 3600), mm = Math.floor((s % 3600) / 60), ss = s % 60; return (hh ? hh + ':' + String(mm).padStart(2, '0') : mm) + ':' + String(ss).padStart(2, '0'); };
const initials = (n) => String(n || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
const COLORS = ['#D4006A', '#7CB518', '#3B82F6', '#F59E0B', '#8B5CF6', '#0EA5A4', '#EF4444', '#64748B'];

export async function recapCard(m, hq) {
  let d; try { d = await api('/live/' + m.id + '/recap'); } catch { return null; }
  if (!d.recap && !d.full && !d.can_make) return null;
  const R = d.recap; const box = h('div', { class: 'card__body', style: 'display:grid;gap:16px' });
  const card = h('div', { class: 'card', style: 'margin-bottom:16px' }, h('div', { class: 'card__head' }, h('h3', { text: t('Meeting recap') }),
    d.full ? h('a', { class: 'btn btn--quiet btn--s', href: d.full.url + '?download=1' }, icon('download', 15), ' ', tf('Full recording ({1} MB)', d.full.mb)) : null,
    d.video ? h('a', { class: 'btn btn--s', href: d.video.url + '?download=1' }, icon('download', 15), ' ', tf('Recap video ({1} MB)', d.video.mb)) : null), box);
  const colorOf = {}; (R ? R.speakers : []).forEach((s, i) => { colorOf[s.name] = COLORS[i % COLORS.length]; });
  const chip = (name) => h('span', { style: 'display:inline-flex;align-items:center;gap:6px;font-weight:700' }, h('span', { style: `width:24px;height:24px;border-radius:50%;background:${colorOf[name] || '#64748B'};color:#fff;display:inline-grid;place-items:center;font-size:11px`, text: initials(name) }), name);

  // the player: the one video, with the highlight moments played in order and the speaker on screen
  let video = null, stage = null, playing = false;
  if (d.full) {
    video = h('video', { controls: true, preload: 'metadata', src: d.full.url, style: 'width:100%;display:block;background:#000;border-radius:12px', playsinline: true });
    const lower = h('div', { class: 'rc-lower', hidden: true }); const card0 = h('div', { class: 'rc-card', hidden: true });
    stage = h('div', { style: 'position:relative;max-width:900px' }, video, lower, card0);
    const showLower = (x, i, n) => { lower.replaceChildren(h('small', { text: tf('Highlight {1} of {2}', i + 1, n) }), h('div', {}, chip(x.speaker || t('Speaker'))), h('p', { text: x.caption })); lower.hidden = false; };
    const showCard = (title, lines, ms) => new Promise((res) => { card0.replaceChildren(h('b', { text: title }), ...lines.map((l) => h('p', { text: l }))); card0.hidden = false; setTimeout(() => { card0.hidden = true; res(); }, ms); });
    const hl = R ? R.highlights.filter((x) => x.video_from_ms !== null && x.video_from_ms !== undefined) : [];
    const playRecap = async () => {
      if (playing) return; playing = true; video.controls = false;
      try {
        await showCard(d.title, [R.summary], 6500);
        for (let i = 0; i < hl.length && playing; i++) {
          const x = hl[i]; video.currentTime = x.video_from_ms / 1000; await new Promise((r) => { const f = () => { video.removeEventListener('seeked', f); r(); }; video.addEventListener('seeked', f); setTimeout(f, 3000); });
          showLower(x, i, hl.length); await video.play().catch(() => {});
          await new Promise((r) => { const tick = () => { if (!playing || video.currentTime * 1000 >= x.video_to_ms || video.ended) { video.removeEventListener('timeupdate', tick); r(); } }; video.addEventListener('timeupdate', tick); });
          video.pause();
        }
        lower.hidden = true;
        if (playing && R.actions.length) await showCard(t('Action points'), R.actions.slice(0, 8).map((a) => a.owner + ': ' + a.action + (a.due ? ' (' + a.due + ')' : '')), 9000);
      } finally { playing = false; lower.hidden = true; card0.hidden = true; video.controls = true; }
    };
    const stop = () => { playing = false; video.pause(); };
    box.append(stage, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
      hl.length ? h('button', { class: 'btn btn--s', type: 'button', onclick: playRecap }, icon('play', 15), ' ', tf('Play the recap ({1} highlights)', hl.length)) : null,
      hl.length ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: stop }, t('Stop')) : null,
      d.can_make && hl.length ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: (e) => makeVideo(e.target, m.id, d, R, hl, colorOf) }, icon('camera', 15), ' ', t(d.video ? 'Make the recap video again' : 'Save the recap as a video')) : null));
  } else if (d.joining) box.append(h('p', { class: 'notice', style: 'margin:0', text: t('WDOS is joining the recording into one video. It is ready a few minutes after the meeting ends.') }));
  const jump = (ms) => ms === null || ms === undefined || !video ? null : h('button', { class: 'btn btn--quiet btn--s', type: 'button', title: t('Watch this moment'), onclick: () => { playing = false; video.currentTime = ms / 1000; video.play().catch(() => {}); stage.scrollIntoView({ behavior: 'smooth', block: 'center' }); } }, icon('play', 13), ' ', clock(ms));

  if (!R) {
    box.append(h('p', { class: 'muted', style: 'margin:0', text: t(m.minutes_status === 'working' || m.minutes_status === 'pending' ? 'The recap is being written with the minutes.' : 'There is no recap for this meeting yet.') }));
  } else {
    box.append(h('div', {}, h('h4', { style: 'margin:0 0 6px', text: t('Executive summary') }), h('p', { style: 'margin:0;line-height:1.6', text: R.summary })));
    if (R.actions.length) box.append(h('div', {}, h('h4', { style: 'margin:0 0 6px', text: tf('Action points ({1})', R.actions.length) }), h('div', { class: 'tablewrap' }, h('table', { class: 'table' },
      h('thead', {}, h('tr', {}, ['#', 'Owner', 'Action', 'Due', ''].map((x) => h('th', { text: t(x) })))),
      h('tbody', {}, R.actions.map((a, i) => h('tr', {}, h('td', { text: String(i + 1) }), h('td', {}, chip(a.owner)), h('td', { text: a.action }), h('td', { text: a.due || t('Not set') }), h('td', {}, jump(a.video_ms)))))))));
    if (R.decisions.length) box.append(h('div', {}, h('h4', { style: 'margin:0 0 6px', text: t('Decisions') }), h('ol', { style: 'margin:0;padding-inline-start:20px;display:grid;gap:6px' }, R.decisions.map((x) => h('li', {}, h('span', { text: x.decision + (x.by ? ' (' + x.by + ')' : '') + ' ' }), jump(x.video_ms))))));
    if (R.points.length) {
      const by = {}; R.points.forEach((p) => { (by[p.topic || t('Discussion')] ||= []).push(p); });
      box.append(h('div', {}, h('h4', { style: 'margin:0 0 6px', text: t('Who said what') }), ...Object.entries(by).map(([topic, ps]) => h('div', { style: 'margin-bottom:10px' }, h('b', { text: topic }),
        h('div', { style: 'display:grid;gap:8px;margin-top:6px' }, ps.map((p) => h('div', { style: 'display:flex;gap:10px;align-items:flex-start;flex-wrap:wrap' }, chip(p.speaker || t('A participant')), h('span', { class: 'grow', style: 'min-width:200px', text: p.point }), jump(p.video_ms))))))));
    }
    if (R.speakers.length > 1) { const tot = R.speakers.reduce((a, s) => a + s.share, 0) || 1;
      box.append(h('div', {}, h('h4', { style: 'margin:0 0 6px', text: t('Who spoke') }), h('div', { style: 'display:flex;height:12px;border-radius:6px;overflow:hidden' }, R.speakers.map((s) => h('i', { title: s.name, style: `width:${(100 * s.share / tot).toFixed(1)}%;background:${colorOf[s.name]}` }))),
        h('div', { style: 'display:flex;gap:12px;flex-wrap:wrap;margin-top:6px' }, R.speakers.slice(0, 12).map((s) => h('small', {}, chip(s.name), ' ' + Math.round(100 * s.share / tot) + '%'))))); }
  }
  if (hq && d.can_make && m.status === 'ended') box.append(h('div', {}, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async (e) => { e.target.disabled = true; e.target.textContent = t('Writing…');
    try { await api('/hq/live/' + m.id + '/recap/remake', {}); toast(t('The minutes and recap were written again. Nothing was sent.'), '', 'ok'); const n = await recapCard(m, hq); if (n) card.replaceWith(n); } catch (x) { toast(t(x.message), '', 'error'); e.target.disabled = false; e.target.textContent = t('Write the recap again with AI'); } } }, t(R ? 'Write the recap again with AI' : 'Write the recap with AI')),
    h('small', { class: 'muted', style: 'display:block;margin-top:4px', text: t('Also rewrites the minutes in the shorter form. Nothing is sent to anyone.') })));
  return card;
}

/* The recap as a video file: drawn in this browser from the one video (the title and summary, each highlight with the speaker's name, then the
   action points), recorded as it plays, and sent to WDOS. It takes as long as the recap lasts. */
async function makeVideo(btn, mid, d, R, hl, colorOf) {
  if (!window.MediaRecorder || !HTMLCanvasElement.prototype.captureStream) { toast(t('This browser cannot make videos. Use Chrome or Edge on a computer.'), '', 'error'); return; }
  const mime = ['video/webm;codecs=vp8,opus', 'video/webm'].find((x) => MediaRecorder.isTypeSupported(x)); if (!mime) { toast(t('This browser cannot make videos. Use Chrome or Edge on a computer.'), '', 'error'); return; }
  btn.disabled = true; const label = btn.textContent; const say = (x) => { btn.textContent = x; };
  const W = 1280, H = 720, cv = h('canvas', { width: W, height: H }), g = cv.getContext('2d');
  const v = h('video', { src: d.full.url, preload: 'auto', playsinline: true, crossOrigin: 'use-credentials' }); v.muted = false; v.volume = 1;
  const logos = await Promise.all(['woddi', 'wgmn', 'wnnn'].map((k) => new Promise((res) => { const im = new Image(); im.onload = () => res(im); im.onerror = () => res(null); im.src = `/assets/logos/email/${k}-disc-160.png`; })));
  const ac = new AudioContext(); const dest = ac.createMediaStreamDestination(); try { ac.createMediaElementSource(v).connect(dest); } catch { /* no sound */ }
  const stream = new MediaStream([...cv.captureStream(30).getVideoTracks(), ...dest.stream.getAudioTracks()]);
  const rec = new MediaRecorder(stream, { mimeType: mime, videoBitsPerSecond: 1500000, audioBitsPerSecond: 96000 });
  let rid; try { rid = (await api('/live/' + mid + '/recap/video', { mime })).id; } catch (x) { toast(t(x.message), '', 'error'); btn.disabled = false; ac.close().catch(() => {}); return; }
  let seq = 0, q = Promise.resolve(), bad = false;
  rec.ondataavailable = (e) => { if (!e.data || !e.data.size) return; const blob = e.data; q = q.then(async () => { for (let k = 0; k < 4; k++) { try { const r = await fetch('/api/live/recap/' + rid + '/piece?seq=' + seq, { method: 'POST', credentials: 'same-origin', headers: { 'X-WDOS': '1', 'Content-Type': 'application/octet-stream' }, body: blob }); const j = await r.json().catch(() => ({})); if (r.ok) { seq = j.next ?? seq + 1; return; } } catch { /* again */ } await new Promise((r) => setTimeout(r, 1500 * (k + 1))); } bad = true; }); };
  // drawing
  const wrap = (txt, x, y, maxW, lh, max = 6) => { const words = String(txt || '').split(/\s+/); let line = '', n = 0; for (const w of words) { const tt = line ? line + ' ' + w : w; if (g.measureText(tt).width > maxW && line) { g.fillText(line, x, y + n * lh); line = w; if (++n >= max) return; } else line = tt; } if (line) g.fillText(line, x, y + n * lh); };
  const brand = () => { g.fillStyle = '#D4006A'; g.fillRect(0, H - 10, W * 0.62, 10); g.fillStyle = '#7CB518'; g.fillRect(W * 0.62, H - 10, W * 0.38, 10); logos.forEach((im, i) => im && g.drawImage(im, W - 70 - i * 64, 22, 52, 52)); };
  const titleCard = () => { g.fillStyle = '#16101a'; g.fillRect(0, 0, W, H); brand(); g.fillStyle = '#D4006A'; g.font = 'bold 22px sans-serif'; g.fillText('WDOS · ' + t('Meeting recap'), 70, 90);
    g.fillStyle = '#fff'; g.font = 'bold 46px sans-serif'; wrap(d.title, 70, 170, W - 140, 56, 2); g.fillStyle = '#e8e0ea'; g.font = '26px sans-serif'; wrap(R.summary, 70, 320, W - 140, 38, 8); };
  const endCard = () => { g.fillStyle = '#16101a'; g.fillRect(0, 0, W, H); brand(); g.fillStyle = '#7CB518'; g.font = 'bold 40px sans-serif'; g.fillText(t('Action points'), 70, 110); g.font = '24px sans-serif';
    R.actions.slice(0, 9).forEach((a, i) => { g.fillStyle = colorOf[a.owner] || '#D4006A'; g.fillText((i + 1) + '. ' + a.owner, 70, 170 + i * 56); g.fillStyle = '#fff'; wrap(a.action + (a.due ? ' (' + a.due + ')' : ''), 330, 170 + i * 56, W - 400, 28, 1); });
    g.fillStyle = '#bbb'; g.font = '20px sans-serif'; g.fillText(t('NO WOMAN IS LEFT OUT') + '  ·  ' + t('The full recording and minutes are on WDOS.'), 70, H - 40); };
  let cur = null, idx = 0;
  const frame = () => { if (!cur) return; if (cur === 'title') titleCard(); else if (cur === 'end') endCard(); else {
      g.fillStyle = '#000'; g.fillRect(0, 0, W, H); if (v.videoWidth) { const r = Math.min(W / v.videoWidth, H / v.videoHeight); const vw = v.videoWidth * r, vh = v.videoHeight * r; g.drawImage(v, (W - vw) / 2, (H - vh) / 2, vw, vh); }
      const x = hl[idx]; g.fillStyle = 'rgba(15,10,20,.82)'; g.fillRect(40, H - 190, W - 80, 150); g.fillStyle = colorOf[x.speaker] || '#D4006A'; g.fillRect(40, H - 190, 8, 150);
      g.beginPath(); g.arc(100, H - 140, 30, 0, 7); g.fill(); g.fillStyle = '#fff'; g.font = 'bold 22px sans-serif'; g.textAlign = 'center'; g.fillText(initials(x.speaker), 100, H - 132); g.textAlign = 'left';
      g.font = 'bold 28px sans-serif'; g.fillText(x.speaker || '', 150, H - 135); g.font = '24px sans-serif'; g.fillStyle = '#eee'; wrap(x.caption, 150, H - 95, W - 230, 30, 2);
      g.fillStyle = '#D4006A'; g.font = 'bold 18px sans-serif'; g.fillText(tf('Highlight {1} of {2}', idx + 1, hl.length), 60, 50); brand(); } };
  const tick = setInterval(frame, 33);
  try {
    await new Promise((r) => { v.onloadedmetadata = r; v.onerror = r; v.load(); setTimeout(r, 8000); }); await ac.resume().catch(() => {});
    cur = 'title'; frame(); rec.start(4000); say(t('Making the recap video…'));
    await new Promise((r) => setTimeout(r, 7000));
    for (idx = 0; idx < hl.length; idx++) {
      const x = hl[idx]; say(tf('Highlight {1} of {2}…', idx + 1, hl.length));
      v.currentTime = x.video_from_ms / 1000; await new Promise((r) => { v.onseeked = r; setTimeout(r, 4000); }); cur = 'clip';
      await v.play().catch(() => {}); await new Promise((r) => { const f = () => { if (v.currentTime * 1000 >= x.video_to_ms || v.ended) { v.removeEventListener('timeupdate', f); r(); } }; v.addEventListener('timeupdate', f); setTimeout(r, (x.video_to_ms - x.video_from_ms) + 8000); }); v.pause();
    }
    cur = 'end'; frame(); await new Promise((r) => setTimeout(r, Math.min(15000, 5000 + R.actions.length * 1200)));
    await new Promise((r) => { rec.onstop = r; rec.stop(); }); await q;
    if (bad) throw new Error(t('Part of the video could not be sent. Try again.'));
    say(t('Saving…')); await api('/live/recap/' + rid + '/done', { seconds: Math.round((7000 + hl.reduce((a, x) => a + x.video_to_ms - x.video_from_ms, 0)) / 1000) });
    toast(t('The recap video is saved. Everyone invited can watch and download it from the meeting page.'), '', 'ok'); setTimeout(() => location.reload(), 1200);
  } catch (x) { toast(t(x.message || 'The recap video could not be made.'), '', 'error'); }
  finally { clearInterval(tick); cur = null; ac.close().catch(() => {}); btn.disabled = false; btn.textContent = label; }
}
