/* v109.124: what HQ sends to the networks, made richer and followed (Azeez, 20 Dec 2026).
 * HQ side: choose the groups (WGMN or WNNN leaders or members, envoys, HQ staff), see who it reaches and the languages they read,
 * add a large video (sent in pieces; its sound is read here, in HQ's browser, and written down as captions, then translated into the
 * leaders' languages), polls and a form, with or without each other.
 * Leader side: the video with captions in her language (she can switch, or read the transcript instead), the polls and the form. */
import { h, icon, toast, fmt, t, tf, LANG_NAMES } from './ui.js';
import { api } from './api.js';
import { app } from './app.js';

const SEND_LANGS = ['en', 'ar', 'fr', 'pt', 'sw'];
export const GROUPS = [['leaders:WGMN', 'WGMN leaders'], ['leaders:WNNN', 'WNNN leaders'], ['members:WGMN', 'WGMN members'], ['members:WNNN', 'WNNN members'], ['envoys', 'WODDI Envoys'], ['hq', 'WODDI HQ staff']];
const mb = (n) => (n / 1048576).toFixed(n < 10485760 ? 1 : 0) + ' MB';
const bar = () => { const fill = h('i', { style: 'display:block;height:100%;width:0;background:var(--brand,#D4006A);transition:width .3s' }); return { node: h('div', { style: 'height:8px;border-radius:4px;background:var(--sunken,#eee);overflow:hidden;margin:8px 0' }, fill), set: (p) => { fill.style.width = Math.max(0, Math.min(100, p)) + '%'; } }; };

/* ------------------------------------------------------------------ who it goes to -- */
export function groupPicker(onchange) {
  const boxes = GROUPS.map(([v, l]) => { const c = h('input', { type: 'checkbox', value: v, onchange: () => onchange && onchange() }); return [c, h('label', { class: 'chip', style: 'display:inline-flex;gap:8px;align-items:center;padding:8px 12px;border:1px solid var(--line);border-radius:999px;cursor:pointer' }, c, h('span', { text: l }))]; });
  const node = h('div', { class: 'field' }, h('span', { text: 'Who should receive it' }), h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, boxes.map((b) => b[1])),
    h('small', { text: 'Tick one or more. Leave all empty to use Network and Who below instead. The places below narrow it further (for one country, state or chapter).' }));
  return { node, get: () => boxes.filter(([c]) => c.checked).map(([c]) => c.value) };
}
/** "This reaches 312 people (296 leaders). They read: English 300, French 12 ... Emails: 310 of 4,120 left this month." */
export function previewLine() {
  const node = h('div', { class: 'notice', role: 'status', style: 'font-size:14px' }, t('Choose who should receive it to see how many people it reaches and the languages they read.'));
  let timer = null, last = null;
  const show = (r) => {
    last = r; const langs = Object.entries(r.langs || {}).map(([l, n]) => (LANG_NAMES[l] || l) + ' ' + fmt(n));
    const over = r.mail_on && r.emails > r.email_credits_left;
    node.replaceChildren(h('b', { text: tf('This reaches {1} people ({2} leaders).', fmt(r.people), fmt(r.leaders)) }), ' ',
      langs.length ? h('span', { text: tf('They read: {1}.', langs.join(', ')) }) : null, ' ',
      r.other_langs ? h('span', { text: tf('{1} of them read a language other than English: they get it in their language as well.', fmt(r.other_langs)) }) : null, ' ',
      r.mail_on ? h('span', { style: over ? 'color:var(--bad,#b00020);font-weight:600' : '', text: over ? tf('Emails: {1} needed but only {2} left this month. Leaders are emailed first; the others get it in the app and by phone notification.', fmt(r.emails), fmt(r.email_credits_left)) : tf('Emails: {1} (credits left this month: {2}).', fmt(r.emails), fmt(r.email_credits_left)) }) : h('span', { text: t('Email is not set up, so it goes in the app and by phone notification only.') }));
  };
  return { node, last: () => last, update: (audience) => { clearTimeout(timer); timer = setTimeout(async () => { try { show(await api('/hq/announcements/preview', audience)); } catch (e) { node.textContent = e.message; } }, 400); } };
}

/* ------------------------------------------------------------------ the video -- */
/** Read the sound of a video file here, at 16 kHz mono, and cut it at quiet moments into pieces of about 25 seconds. */
async function soundOf(file) {
  const AC = window.AudioContext || window.webkitAudioContext; if (!AC) throw new Error(t('This browser cannot read the sound of the video. Use Chrome or Edge, or give a subtitles file.'));
  const ctx = new AC({ sampleRate: 16000 });
  try { const buf = await ctx.decodeAudioData(await file.arrayBuffer()); const n = buf.length, ch = buf.numberOfChannels, out = new Float32Array(n);
    for (let c = 0; c < ch; c++) { const d = buf.getChannelData(c); for (let i = 0; i < n; i++) out[i] += d[i] / ch; }
    return { pcm: out, rate: buf.sampleRate };
  } finally { ctx.close().catch(() => {}); }
}
function cuts(pcm, rate) {
  const out = []; const want = 25 * rate, look = 4 * rate, frame = Math.round(rate / 10); let start = 0;
  while (start < pcm.length) {
    let end = Math.min(pcm.length, start + want);
    if (end < pcm.length) { let best = end, low = Infinity;      // the quietest tenth of a second in the last four seconds
      for (let f = end - look; f + frame <= end; f += frame) { let e = 0; for (let i = f; i < f + frame; i++) e += pcm[i] * pcm[i]; if (e < low) { low = e; best = f + (frame >> 1); } } end = best; }
    out.push([start, end]); start = end;
  }
  return out;
}
function wav(pcm, rate) {
  const b = new ArrayBuffer(44 + pcm.length * 2), v = new DataView(b), w = (o, s) => { for (let i = 0; i < s.length; i++) v.setUint8(o + i, s.charCodeAt(i)); };
  w(0, 'RIFF'); v.setUint32(4, 36 + pcm.length * 2, true); w(8, 'WAVEfmt '); v.setUint32(16, 16, true); v.setUint16(20, 1, true); v.setUint16(22, 1, true); v.setUint32(24, rate, true); v.setUint32(28, rate * 2, true); v.setUint16(32, 2, true); v.setUint16(34, 16, true); w(36, 'data'); v.setUint32(40, pcm.length * 2, true);
  for (let i = 0; i < pcm.length; i++) v.setInt16(44 + i * 2, Math.max(-1, Math.min(1, pcm[i])) * 0x7fff, true);
  return new Blob([b], { type: 'audio/wav' });
}
async function raw(path, blob, type) {
  for (let tryNo = 0; ; tryNo++) {
    try {
      const r = await fetch('/api' + path, { method: 'POST', credentials: 'same-origin', headers: { 'X-WDOS': '1', 'Content-Type': type }, body: blob });
      const d = await r.json().catch(() => ({}));
      if (r.ok && d.ok !== false) return d;
      if (r.status >= 500 && tryNo < 3 && r.status !== 507) { await new Promise((res) => setTimeout(res, 1500 * (tryNo + 1))); continue; }
      throw new Error(t(d.message || 'WDOS could not complete that. Please try again.'));
    } catch (e) { if (e instanceof TypeError && tryNo < 4) { await new Promise((res) => setTimeout(res, 2000 * (tryNo + 1))); continue; } throw e; }
  }
}
/** A picture from the video (one second in), for the player before it starts. */
function posterOf(file) {
  return new Promise((resolve) => {
    const v = document.createElement('video'); v.muted = true; v.preload = 'metadata'; v.src = URL.createObjectURL(file);
    const done = (x) => { URL.revokeObjectURL(v.src); resolve(x); };
    v.onloadedmetadata = () => { v.currentTime = Math.min(1, (v.duration || 2) / 2); };
    v.onseeked = () => { try { const c = document.createElement('canvas'); const s = Math.min(1, 960 / (v.videoWidth || 960)); c.width = Math.round((v.videoWidth || 640) * s); c.height = Math.round((v.videoHeight || 360) * s); c.getContext('2d').drawImage(v, 0, 0, c.width, c.height); done({ poster: c.toDataURL('image/jpeg', 0.8), seconds: Math.round(v.duration || 0) }); } catch { done({ poster: '', seconds: Math.round(v.duration || 0) }); } };
    v.onerror = () => done({ poster: '', seconds: 0 }); setTimeout(() => done({ poster: '', seconds: 0 }), 15000);
  });
}

export function videoBox() {
  let video = null, busy = false;
  const file = h('input', { type: 'file', accept: 'video/*', class: 'input' });
  const title = h('input', { class: 'input', maxlength: 190, placeholder: t('For example: A word from the Founder') });
  const speech = h('select', { class: 'input' }, SEND_LANGS.map((l) => h('option', { value: l, text: LANG_NAMES[l] })));
  const pr = bar(); const status = h('p', { class: 'muted', role: 'status', style: 'margin:4px 0' }); const caps = h('div'); const body = h('div');
  const set = (s) => { status.textContent = s; };
  const subs = h('input', { type: 'file', accept: '.srt,.vtt,text/vtt', class: 'input' });
  subs.addEventListener('change', async () => {
    if (!video || !subs.files[0]) return;
    try { const r = await api(`/hq/ann/videos/${video.id}/subs`, { text: await subs.files[0].text() }); video = r.video; toast(t('Subtitles added'), '', 'ok'); paintCaps(); } catch (e) { toast(t(e.message), '', 'bad'); }
  });
  async function makeCaptions(f) {
    if (!video) return; busy = true;
    try {
      set(t('Reading the sound of the video…'));
      let s; try { s = await soundOf(f); } catch (e) { set(t('This browser could not read the sound of this video. Give a subtitles file (.srt or .vtt) instead, or send it without captions.')); busy = false; paintCaps(); return; }
      const parts = cuts(s.pcm, s.rate); let i = 0;
      for (const [a, b] of parts) {
        set(tf('Writing down what is said: part {1} of {2}…', i + 1, parts.length)); pr.set(100 * i / parts.length);
        await raw(`/hq/ann/videos/${video.id}/sound?seq=${i}&start_ms=${Math.round(a * 1000 / s.rate)}&dur_ms=${Math.round((b - a) * 1000 / s.rate)}`, wav(s.pcm.subarray(a, b), s.rate), 'audio/wav'); i++;
      }
      pr.set(100);
      try { video = (await api(`/hq/ann/videos/${video.id}/captions`, { state: 'ready' })).video; set(t('Captions are ready. Translate them below, or WDOS translates them for each leader\'s language when you send.')); }
      catch (e) { set(t(e.message)); }
    } catch (e) { set(t(e.message)); }
    busy = false; paintCaps();
  }
  function paintCaps() {
    if (!video) { caps.replaceChildren(); return; }
    const have = (video.caption_langs || []).map((x) => x.lang);
    const row = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' });
    if (video.captions === 'ready') {
      row.append(h('b', { text: t('Captions:') }), ...have.map((l) => h('span', { class: 'tag', text: LANG_NAMES[l] || l })));
      SEND_LANGS.filter((l) => !have.includes(l)).forEach((l) => row.append(h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async (e) => {
        const btn = e.currentTarget; btn.disabled = true; busy = true;
        try { let left = 1; while (left > 0) { const r = await api(`/hq/ann/videos/${video.id}/translate`, { lang: l }); left = r.left; video = r.video; btn.textContent = tf('Translating into {1}… {2} lines left', LANG_NAMES[l], left); } toast(tf('Captions in {1} are ready', LANG_NAMES[l]), '', 'ok'); }
        catch (x) { toast(t(x.message), '', 'bad'); }
        busy = false; paintCaps(); } }, '+ ', LANG_NAMES[l])));
      row.append(h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => { video = (await api(`/hq/ann/videos/${video.id}/captions`, { state: 'none' })).video; paintCaps(); } }, t('Remove captions')));
    } else if (!busy) {
      row.append(h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { if (file.files[0]) makeCaptions(file.files[0]); } }, icon('mic', 15), ' ', t('Make captions from the sound')),
        h('span', { class: 'muted', text: t('or give a subtitles file:') }), subs);
    }
    caps.replaceChildren(row);
  }
  file.addEventListener('change', async () => {
    const f = file.files[0]; if (!f) return; if (busy) { toast(t('Wait for the current video to finish.'), '', 'info'); return; }
    if (video) { api(`/hq/ann/videos/${video.id}/delete`, {}).catch(() => {}); video = null; }
    busy = true; caps.replaceChildren(); pr.set(0);
    try {
      const st = await api('/hq/ann/storage');
      if (f.size > st.video_max) throw new Error(tf('This video is {1}. The limit is {2}. Shorten it or send it in parts.', mb(f.size), mb(st.video_max)));
      const start = await api('/hq/ann/videos', { file_name: f.name, size: f.size, mime: f.type || 'video/mp4', title: title.value, speech_lang: speech.value });
      video = start.video; const piece = start.piece; let seq = 0, sent = 0; const t0 = Date.now();
      while (sent < f.size) {
        const r = await raw(`/hq/ann/videos/${video.id}/piece?seq=${seq}`, f.slice(sent, Math.min(f.size, sent + piece)), 'application/octet-stream');
        seq = r.next; sent = r.received; pr.set(100 * sent / f.size);
        const secs = (Date.now() - t0) / 1000, left = sent ? Math.round(secs * (f.size - sent) / sent) : 0;
        set(tf('Sending the video: {1} of {2}', mb(sent), mb(f.size)) + (left > 5 ? ' · ' + tf('about {1} min left', Math.max(1, Math.round(left / 60))) : '') + ' · ' + t('keep this page open'));
      }
      set(t('Finishing…')); const pv = await posterOf(f);
      video = (await api(`/hq/ann/videos/${video.id}/done`, { seconds: pv.seconds, poster: pv.poster, title: title.value })).video;
      set(tf('The video has arrived ({1}).', mb(f.size)));
      body.replaceChildren(h('video', { controls: true, preload: 'metadata', src: video.stream, poster: video.poster ? `/api/ann/videos/${video.id}/poster` : null, style: 'width:100%;max-width:560px;border-radius:12px;background:#000' }),
        h('div', {}, h('button', { class: 'btn btn--ghost btn--s', type: 'button', style: 'margin-top:6px', onclick: async () => { if (busy) return; const id = video.id; video = null; try { await api(`/hq/ann/videos/${id}/delete`, {}); } catch { /* already gone */ } file.value = ''; status.textContent = t('The video was removed.'); pr.set(0); caps.replaceChildren(); body.replaceChildren(); } }, t('Remove this video'))));
      busy = false; await makeCaptions(f);
    } catch (e) { set(t(e.message)); toast(t('The video was not sent'), t(e.message), 'bad'); busy = false; }
  });
  const node = h('details', { class: 'panel' }, h('summary', { style: 'cursor:pointer;font-weight:650', text: t('Add a video (from the Founder or HQ staff)') }),
    h('p', { class: 'muted', style: 'font-size:13.5px', text: t('Any length up to the limit. It is sent in pieces, so a slow connection only makes it take longer. Leaders watch it inside WDOS with captions in their own language, and can read the words instead.') }),
    h('div', { class: 'grid2', style: 'margin-top:8px' }, h('label', { class: 'field' }, h('span', { text: 'Video title' }), title), h('label', { class: 'field' }, h('span', { text: 'Language spoken in the video' }), speech)),
    h('label', { class: 'field', style: 'margin-top:8px' }, h('span', { text: 'Video file' }), file), pr.node, status, body, caps);
  return { node, busy: () => busy, get: () => (video && video.status === 'ready' ? { id: video.id, title: title.value } : null),
    clear: () => { video = null; file.value = ''; title.value = ''; status.textContent = ''; pr.set(0); caps.replaceChildren(); body.replaceChildren(); node.open = false; } };
}

/* ------------------------------------------------------------------ polls and the form -- */
export function pollsBox() {
  const list = h('div', { style: 'display:grid;gap:12px' }); const polls = [];
  const add = () => {
    const q = h('input', { class: 'input', maxlength: 400, placeholder: t('Question') });
    const opts = h('textarea', { class: 'input', rows: 3, placeholder: t('One answer on each line') });
    const multi = h('input', { type: 'checkbox' }), show = h('input', { type: 'checkbox', checked: true });
    const p = { q, opts, multi, show }; polls.push(p);
    const el = h('div', { class: 'panel', style: 'display:grid;gap:8px' }, q, opts, h('label', { style: 'display:flex;gap:8px;align-items:center' }, multi, t('People may choose more than one answer')),
      h('label', { style: 'display:flex;gap:8px;align-items:center' }, show, t('Show the results to each person after she answers')),
      h('div', {}, h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { polls.splice(polls.indexOf(p), 1); el.remove(); } }, t('Remove this poll'))));
    list.append(el);
  };
  const node = h('details', { class: 'panel' }, h('summary', { style: 'cursor:pointer;font-weight:650', text: t('Add a poll') }), list,
    h('button', { class: 'btn btn--quiet btn--s', type: 'button', style: 'margin-top:8px', onclick: add }, '+ ', t('Add a poll')));
  node.addEventListener('toggle', () => { if (node.open && !polls.length) add(); });
  return { node, get: () => polls.map((p) => ({ question: p.q.value, options: p.opts.value.split('\n').map((s) => s.trim()).filter(Boolean), multi: p.multi.checked, show_results: p.show.checked })).filter((p) => p.question.trim() || p.options.length),
    clear: () => { polls.length = 0; list.replaceChildren(); node.open = false; } };
}
const QTYPES = [['text', 'Short answer'], ['long', 'Long answer'], ['choice', 'One choice'], ['multi', 'Several choices'], ['yesno', 'Yes or no'], ['number', 'A number'], ['date', 'A date'], ['rows', 'A table (several rows)'], ['referral', 'Referrals (yes or no, with her invitation link)']];
/* v109.127: the Founder's Leadership Commitment and Action Form (Video 1), ready to send. " !" marks an answer HQ must look at. */
export const COMMITMENT_FORM = {
  title: 'Leadership Commitment and Action Form',
  intro: 'Thank you for watching the Founder\'s message. Please complete this form within 72 hours. Your name, network, country, leadership level and area are taken from WDOS.',
  ack: 'Thank you for renewing your commitment. Ayo and the network officers will review your answers and contact you about the gaps, referrals, mobilisation targets and support you described. You can open this form again to update your answers.',
  questions: [
    { label: 'Are you committed to continuing your volunteer leadership role in 2027?', type: 'choice', required: true, options: ['Yes, I am ready to serve.', 'I am willing to serve but require support. !', 'My circumstances have changed, and I would like to discuss my role. !'] },
    { label: 'What vacant or inactive leadership positions have you identified within your area of responsibility?', type: 'rows', required: true, help: 'Give the location, leadership level and current status of each one.', columns: ['Location', 'Leadership level: Country | State or region | LGA or district | Community cluster | Chapter', 'Current status: Vacant | Inactive'], none_label: 'No gaps identified' },
    { label: 'Can you recommend suitable women for available leadership opportunities?', type: 'referral', required: true, help: 'Referrals go only through your official WDOS invitation link, so each woman agrees herself. Do not send anyone\'s details without her permission.' },
    { label: 'What realistic number of verified new members can you support by 31 January 2027?', type: 'number', required: true },
    { label: 'How many emerging or active chapters can you support by 31 January 2027, and in which communities?', type: 'long', required: true },
    { label: 'Can you introduce WODDI to communities, associations, institutions or African and diaspora countries where our networks have limited or no presence? Please give the location and the nature of the introduction.', type: 'long', required: false, flag_any: true },
    { label: 'What guidance, training, technical assistance or other support would enable you to deliver your agreed commitments?', type: 'long', required: false, flag_any: true },
  ],
};
export function formBox() {
  const title = h('input', { class: 'input', maxlength: 190, placeholder: t('Form title') }), intro = h('textarea', { class: 'input', rows: 2, placeholder: t('A few words to explain the form (optional)') });
  const ack = h('textarea', { class: 'input', rows: 2, maxlength: 1500, placeholder: t('What WDOS tells each leader once she sends it: thanks and the next steps (optional). Sent in the app and by email, in her language.') });
  const list = h('div', { style: 'display:grid;gap:10px' }); const qs = [];
  const add = (pre = {}) => {
    const label = h('input', { class: 'input', maxlength: 300, placeholder: t('Question'), value: pre.label || '' });
    const type = h('select', { class: 'input' }, QTYPES.map(([v, l]) => h('option', { value: v, text: l, selected: v === (pre.type || 'text') })));
    const opts = h('textarea', { class: 'input', rows: 3, placeholder: t('One choice on each line. End a choice with " !" when HQ must follow it up.'), value: (pre.options || []).join('\n') });
    const cols = h('textarea', { class: 'input', rows: 3, placeholder: t('One column on each line. For a choice: Status: Vacant | Inactive'), value: (pre.columns || []).join('\n') });
    const none = h('input', { class: 'input', maxlength: 120, placeholder: t('A box for "none", for example: No gaps identified'), value: pre.none_label || '' });
    const help = h('input', { class: 'input', maxlength: 400, placeholder: t('A short help line under the question (optional)'), value: pre.help || '' });
    const req = h('input', { type: 'checkbox', checked: pre.required !== false }), any = h('input', { type: 'checkbox', checked: !!pre.flag_any });
    const anyL = h('label', { style: 'display:flex;gap:8px;align-items:center' }, any, t('Any answer needs HQ\'s attention'));
    const sync = () => { opts.hidden = !['choice', 'multi'].includes(type.value); cols.hidden = none.hidden = type.value !== 'rows'; anyL.hidden = !['text', 'long', 'number', 'rows'].includes(type.value); };
    type.addEventListener('change', sync); sync();
    const q = { label, type, opts, cols, none, help, req, any }; qs.push(q);
    const el = h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('div', { class: 'grid2' }, label, type), help, opts, cols, none,
      h('div', { style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' }, h('label', { style: 'display:flex;gap:8px;align-items:center' }, req, t('An answer is required')), anyL,
        h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { qs.splice(qs.indexOf(q), 1); el.remove(); } }, t('Remove'))));
    list.append(el);
  };
  const lines = (el) => el.value.split('\n').map((x) => x.trim()).filter(Boolean);
  const useTemplate = () => { qs.length = 0; list.replaceChildren(); title.value = t(COMMITMENT_FORM.title); intro.value = t(COMMITMENT_FORM.intro); ack.value = t(COMMITMENT_FORM.ack); COMMITMENT_FORM.questions.forEach((q) => add(q)); };
  const node = h('details', { class: 'panel' }, h('summary', { style: 'cursor:pointer;font-weight:650', text: t('Add a form') }),
    h('p', { class: 'muted', style: 'font-size:13.5px', text: t('Send it with the video, or alone. Each leader fills it in inside WDOS, in her own language; you download everyone\'s answers.') }),
    h('div', {}, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: useTemplate }, icon('tasks', 15), ' ', t('Use the Leadership Commitment and Action Form (Founder\'s Video 1)'))),
    h('div', { style: 'display:grid;gap:8px;margin-top:8px' }, title, intro, ack), h('h4', { style: 'margin:12px 0 6px', text: t('Questions') }), list,
    h('button', { class: 'btn btn--quiet btn--s', type: 'button', style: 'margin-top:8px', onclick: () => add() }, '+ ', t('Add a question')));
  node.addEventListener('toggle', () => { if (node.open && !qs.length) add(); });
  return { node, get: () => { const q = qs.map((x) => ({ label: x.label.value, type: x.type.value, options: lines(x.opts), columns: x.type.value === 'rows' ? lines(x.cols) : [], none_label: x.none.value, help: x.help.value, required: x.req.checked, flag_any: x.any.checked })).filter((x) => x.label.trim());
      return q.length || title.value.trim() ? { title: title.value, intro: intro.value, ack: ack.value, questions: q } : null; },
    clear: () => { qs.length = 0; list.replaceChildren(); title.value = ''; intro.value = ''; ack.value = ''; node.open = false; } };
}

/* ------------------------------------------------------------------ what a leader sees -- */
const track = (a, event, detail = '') => api(`/announcements/${a.id}/track`, { event, detail }).catch(() => {});
function videoView(a, hq) {
  const v = a.video; const langs = (v.caption_langs || []).map((x) => x.lang);
  const el = h('video', { controls: true, preload: 'none', playsinline: true, src: v.stream, poster: v.poster_url || null, style: 'width:100%;max-width:760px;border-radius:14px;background:#000;display:block' });
  langs.forEach((l) => el.append(h('track', { kind: 'captions', srclang: l, label: LANG_NAMES[l] || l, src: `/api/ann/videos/${v.id}/captions/${l}.vtt`, default: l === v.caption_default ? true : null })));
  if (!hq) {
    const seen = new Set(); let played = false;
    el.addEventListener('play', () => { if (!played) { played = true; track(a, 'video_play'); } });
    el.addEventListener('timeupdate', () => { const d = el.duration || v.seconds; if (!d) return; const p = 100 * el.currentTime / d;
      for (const q of [25, 50, 75, 100]) if (p >= (q === 100 ? 97 : q) && !seen.has(q)) { seen.add(q); track(a, 'video_q', String(q)); } });
    el.textTracks && el.textTracks.addEventListener && el.textTracks.addEventListener('change', () => { for (const tt of el.textTracks) if (tt.mode === 'showing') track(a, 'captions', tt.language); });
  }
  const tr = h('div', { hidden: true, style: 'max-height:320px;overflow:auto;padding:10px 12px;border:1px solid var(--line);border-radius:12px;margin-top:8px;line-height:1.6' });
  const pick = h('select', { class: 'input', style: 'width:auto' }, langs.map((l) => h('option', { value: l, text: LANG_NAMES[l] || l })));
  if (v.caption_default) pick.value = v.caption_default;
  const loadTr = async () => { try { const r = await api(`/ann/videos/${v.id}/transcript?lang=${pick.value}`); tr.dir = r.lang === 'ar' ? 'rtl' : 'ltr';
    tr.replaceChildren(...r.lines.map((x) => h('p', { style: 'margin:0 0 6px' }, h('button', { class: 'linklike', type: 'button', style: 'color:var(--muted);font-size:12px;margin-inline-end:8px;background:none;border:0;cursor:pointer', onclick: () => { el.currentTime = x.at / 1000; el.play().catch(() => {}); } }, new Date(x.at).toISOString().substr(14, 5)), x.text))); } catch (e) { tr.textContent = e.message; } };
  pick.addEventListener('change', () => { if (!tr.hidden) loadTr(); });
  const trBtn = langs.length ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { tr.hidden = !tr.hidden; if (!tr.hidden) { loadTr(); if (!hq) track(a, 'transcript'); } } }, icon('book', 15), ' ', t('Read the words instead')) : null;
  return h('div', { style: 'display:grid;gap:8px' }, v.title ? h('b', { text: v.title }) : null, el,
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, trBtn, langs.length > 1 ? pick : null,
      h('a', { class: 'btn btn--quiet btn--s', href: v.stream + '?download=1' }, icon('download', 15), ' ', t('Download to watch later')),
      h('small', { class: 'muted', text: langs.length ? tf('Captions: {1}. Turn them on or change the language in the player (CC).', langs.map((l) => LANG_NAMES[l] || l).join(', ')) : '' })), tr);
}
function pollView(a, p, hq, repaint) {
  const res = p.results; const tot = res ? Math.max(1, res.voters) : 1;
  const bars = res ? h('div', { style: 'display:grid;gap:6px' }, p.options.map((o, i) => { const c = res.counts[i] || 0, pc = Math.round(100 * c / tot);
    return h('div', {}, h('div', { style: 'display:flex;justify-content:space-between;gap:8px' }, h('span', { text: o + ((p.mine || []).includes(i) ? ' ✓' : '') }), h('b', { text: `${c} (${pc}%)` })),
      h('div', { style: 'height:8px;border-radius:4px;background:var(--sunken,#eee);overflow:hidden' }, h('i', { style: `display:block;height:100%;width:${pc}%;background:var(--brand,#D4006A)` }))); }),
    h('small', { class: 'muted', text: tf('{1} answered', fmt(res.voters)) })) : null;
  if (hq) return h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: t('Poll') + ': ' + p.question }), bars);
  const inputs = p.options.map((o, i) => { const c = h('input', { type: p.multi ? 'checkbox' : 'radio', name: `poll-${a.id}-${p.id}`, value: String(i), checked: (p.mine || []).includes(i) }); return h('label', { style: 'display:flex;gap:10px;align-items:center;padding:8px 10px;border:1px solid var(--line);border-radius:10px;cursor:pointer' }, c, h('span', { text: o })); });
  const btn = h('button', { class: 'btn btn--s', type: 'button', onclick: async () => {
    const ch = inputs.map((l, i) => (l.firstChild.checked ? i : -1)).filter((i) => i >= 0); if (!ch.length) { toast(t('Choose an answer.'), '', 'info'); return; }
    btn.disabled = true; try { const r = await api(`/announcements/${a.id}/polls/${p.id}/vote`, { choice: ch }); toast(t('Thank you. Your answer is in.'), '', 'ok'); repaint(r); } catch (e) { toast(t(e.message), '', 'bad'); btn.disabled = false; } } }, t(p.mine ? 'Change my answer' : 'Submit'));
  return h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: p.question }), p.multi ? h('small', { class: 'muted', text: t('Choose any') }) : null, ...inputs, h('div', {}, btn), p.mine && bars ? bars : null);
}
/** v109.127: a small table she fills in row by row (for example the leadership gaps in her area), or ticks "none". */
function rowsInput(q, v) {
  const box = h('div', { style: 'display:grid;gap:8px' }); const rows = h('div', { style: 'display:grid;gap:8px' }); const cells = [];
  const none = q.none_label ? h('input', { type: 'checkbox', checked: v === 'none' }) : null;
  const addRow = (vals = []) => {
    const r = q.columns.map((c, i) => c.options && c.options.length
      ? h('select', { class: 'input', 'aria-label': c.label }, [h('option', { value: '', text: c.label + '…' }), ...c.options.map((o, k) => h('option', { value: String(k), text: o, selected: vals[i] === k }))])
      : h('input', { class: 'input', maxlength: 200, placeholder: c.label, 'aria-label': c.label, value: vals[i] ?? '' }));
    cells.push(r);
    const el = h('div', { style: 'display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr)) auto;gap:6px;align-items:center' }, ...r,
      h('button', { class: 'btn btn--ghost btn--s', type: 'button', 'aria-label': t('Remove this row'), onclick: () => { cells.splice(cells.indexOf(r), 1); el.remove(); } }, '×'));
    rows.append(el);
  };
  (Array.isArray(v) && v.length ? v : [[]]).forEach((x) => addRow(x));
  const more = h('button', { class: 'btn btn--quiet btn--s', type: 'button', style: 'justify-self:start', onclick: () => addRow() }, '+ ', t('Add a row'));
  const sync = () => { if (none) { rows.hidden = more.hidden = none.checked; } };
  if (none) none.addEventListener('change', sync); sync();
  box.append(rows, more, none ? h('label', { style: 'display:flex;gap:8px;align-items:center' }, none, q.none_label) : null);
  box.read = () => (none && none.checked ? 'none' : cells.map((r) => r.map((el, i) => (q.columns[i].options && q.columns[i].options.length ? (el.value === '' ? '' : Number(el.value)) : el.value))).filter((r) => r.some((x) => x !== '')));
  return box;
}
function formView(a, f, hq) {
  if (hq) return h('div', { class: 'panel' }, h('b', { text: t('Form') + ': ' + f.title }), h('p', { class: 'muted', style: 'margin:4px 0 0', text: tf('{1} responses so far. See them in the report.', fmt(f.responses || 0)) }));
  const mine = f.mine || {}; const inputs = {};
  const fields = f.questions.map((q) => {
    let inp; const v = mine[q.id];
    if (q.type === 'long') inp = h('textarea', { class: 'input', rows: 3, maxlength: 4000, value: v || '' });
    else if (q.type === 'number') inp = h('input', { class: 'input', type: 'number', value: v ?? '' });
    else if (q.type === 'date') inp = h('input', { class: 'input', type: 'date', value: v || '' });
    else if (q.type === 'rows') inp = rowsInput(q, v);
    else if (q.type === 'referral') inp = h('div', { style: 'display:grid;gap:8px' }, h('div', { style: 'display:flex;gap:10px' }, ['yes', 'no'].map((x) => h('label', { style: 'display:flex;gap:6px;align-items:center' }, h('input', { type: 'radio', name: `f${a.id}${q.id}`, value: x, checked: v === x }), t(x === 'yes' ? 'Yes' : 'No')))),
      h('a', { class: 'btn btn--quiet btn--s', href: '#/referrals', style: 'justify-self:start' }, icon('send', 15), ' ', t('Open my invitation link to share it')));
    else if (q.type === 'yesno') inp = h('div', { style: 'display:flex;gap:10px' }, ['yes', 'no'].map((x) => h('label', { style: 'display:flex;gap:6px;align-items:center' }, h('input', { type: 'radio', name: `f${a.id}${q.id}`, value: x, checked: v === x }), t(x === 'yes' ? 'Yes' : 'No'))));
    else if (q.type === 'choice' || q.type === 'multi') inp = h('div', { style: 'display:grid;gap:6px' }, q.options.map((o, i) => h('label', { style: 'display:flex;gap:8px;align-items:center' }, h('input', { type: q.type === 'multi' ? 'checkbox' : 'radio', name: `f${a.id}${q.id}`, value: String(i), checked: q.type === 'multi' ? (v || []).includes(i) : v === i }), h('span', { text: o }))));
    else inp = h('input', { class: 'input', maxlength: 400, value: v || '' });
    inputs[q.id] = [q, inp];
    return h('div', { class: 'field' }, h('span', {}, q.label, q.required ? h('b', { style: 'color:var(--brand,#D4006A)', 'aria-label': t('required'), text: ' *' }) : null), q.help ? h('small', { class: 'muted', style: 'display:block;margin:2px 0 4px', text: q.help }) : null, inp);
  });
  const read = () => { const out = {}; for (const [id, [q, inp]] of Object.entries(inputs)) {
    if (q.type === 'rows') out[id] = inp.read();
    else if (['choice', 'yesno', 'referral'].includes(q.type)) { const c = inp.querySelector('input:checked'); if (c) out[id] = q.type === 'choice' ? Number(c.value) : c.value; }
    else if (q.type === 'multi') out[id] = [...inp.querySelectorAll('input:checked')].map((c) => Number(c.value));
    else out[id] = inp.value; } return out; };
  const status = h('p', { role: 'status', class: 'okmsg' });
  const btn = h('button', { class: 'btn', type: 'button', disabled: f.closed, onclick: async () => { btn.disabled = true; status.className = 'okmsg'; status.textContent = '';
    try { await api(`/announcements/${a.id}/form`, { answers: read() }); status.textContent = f.ack || t('Thank you. Your answers are saved. You can change them here at any time.'); btn.textContent = t('Save my changes'); }
    catch (e) { status.className = 'err'; status.textContent = t(e.message); } btn.disabled = false; } }, t(f.mine ? 'Save my changes' : 'Send my answers'));
  const u = app.user || {}; const seat = u.seat || null;      // v109.127: what WDOS already knows, shown so she does not type it again
  const you = h('div', { style: 'display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:6px 14px;padding:10px 12px;border-radius:12px;background:var(--sunken,#f6f1f4);font-size:13.5px' },
    [[t('Name'), [u.first_name, u.last_name].filter(Boolean).join(' ')], [t('Network'), (seat && seat.network) || u.network || ''], [t('Country'), u.country || ''], [t('Leadership role'), seat ? seat.title : t('Not a leader')], [t('Level'), seat ? t({ country: 'Country', state_region: 'State or region', lga: 'LGA or district', community_cluster: 'Community cluster', chapter: 'Chapter' }[seat.level] || seat.level || '') : '']]
      .filter(([, v]) => v).map(([k, v]) => h('div', {}, h('small', { class: 'muted', style: 'display:block', text: k }), h('b', { text: v }))));
  return h('div', { class: 'panel', style: 'display:grid;gap:12px' }, h('b', { style: 'font-size:16px', text: f.title }), f.intro ? h('p', { style: 'margin:0;white-space:pre-wrap', text: f.intro }) : null, u.id ? you : null, ...fields,
    f.closed ? h('p', { class: 'notice', text: t('This form is closed.') }) : h('div', {}, btn), status, f.mine ? h('small', { class: 'muted', text: t('You have already answered. Change anything and save again.') }) : null);
}
/** The video, polls and form of one announcement. */
export function annExtras(a, hq) {
  const polls = h('div', { style: 'display:grid;gap:14px' });
  const paintPolls = (x) => { if (x && x.polls) a.polls = x.polls; polls.replaceChildren(...(a.polls || []).map((p) => pollView(a, p, hq, paintPolls))); };      // a vote refreshes the polls only, so a playing video goes on
  paintPolls();
  if (!(a.video || (a.polls || []).length || a.form)) return null;
  return h('div', { style: 'display:grid;gap:14px' }, a.video ? videoView(a, hq) : null, polls, a.form ? formView(a, a.form, hq) : null);
}
