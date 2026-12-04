/* v109.56: meeting fliers (Azeez, 25 Nov 2026). A flier is either the picture HQ uploaded, or one WDOS draws from the
 * meeting's details and the words HQ wrote, in the language the app is showing. The date and time are in the phone's own
 * time zone. The countdown card sits at the top of every dashboard, with one-touch replies. */
import { h, t, tf, i18n, icon, toast, fmt } from './ui.js';
import { api } from './api.js';
import { whenMine, timeIn } from './tz.js';

const when = (s) => (s instanceof Date ? s : new Date(String(s).replace(' ', 'T') + 'Z'));
const MAGENTA = '#D4006A', LEMON = '#7CB518', PLUM = '#2A0D1C';
const KIND = { meeting: 'Meeting', talk_show: 'Talk show' };
const MODE = { virtual: 'Online', in_person: 'In person', hybrid: 'In person and online' };
let logoP = null;
const logo = () => logoP || (logoP = new Promise((ok) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => ok(null); i.src = '/assets/logos/woddi-disc.png'; }));

/** Lines of text that fit a width; at most `max` lines, the last one ending in "…" when cut. */
function wrap(ctx, text, width, max) {
  const out = [];
  for (const para of String(text || '').split(/\n+/)) {
    let line = '';
    for (const w of para.split(/\s+/).filter(Boolean)) {
      const test = line ? line + ' ' + w : w;
      if (ctx.measureText(test).width > width && line) { out.push(line); line = w; } else line = test;
      if (out.length >= max) break;
    }
    if (line && out.length < max) out.push(line);
    if (out.length >= max) break;
  }
  const all = String(text || '').split(/\s+/).filter(Boolean).length, used = out.join(' ').split(/\s+/).filter(Boolean).length;
  if (used < all && out.length) { let l = out[out.length - 1]; while (l && ctx.measureText(l + '…').width > width) l = l.slice(0, -1); out[out.length - 1] = l + '…'; }
  return out;
}
function rrect(ctx, x, y, w, hh, r) { ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + hh, r); ctx.arcTo(x + w, y + hh, x, y + hh, r); ctx.arcTo(x, y + hh, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath(); }

let tplP = null;
/** The flier design HQ uploaded (a background made in Canva, for example), or null for WDOS's own background. */
export const flierTemplate = (fresh) => (!fresh && tplP) || (tplP = api('/meetings/flier-template').then((d) => d.url ? new Promise((ok) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => ok(null); i.src = d.url; }) : null).catch(() => null));
let qrMod = null;
/** A QR code drawn on the canvas: white card, dark modules, a caption under it. */
async function drawQr(x, url, left, top, size, caption) {
  try {
    const { default: qrcode } = await (qrMod || (qrMod = import('/js/vendor/qrcode.js')));
    const q = qrcode(0, 'M'); q.addData(url); q.make(); const n = q.getModuleCount(); const pad = 18, inner = size - 2 * pad, cell = inner / n;
    x.save(); x.shadowColor = 'rgba(0,0,0,.35)'; x.shadowBlur = 24; x.fillStyle = '#fff'; rrect(x, left, top, size, size + 44, 22); x.fill(); x.restore();
    x.fillStyle = PLUM; for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (q.isDark(r, c)) x.fillRect(Math.floor(left + pad + c * cell), Math.floor(top + pad + r * cell), Math.ceil(cell), Math.ceil(cell));
    x.save(); x.direction = 'ltr'; x.textAlign = 'center'; x.fillStyle = MAGENTA; let cz = 22; x.font = `800 ${cz}px Inter, Arial, sans-serif`; while (cz > 12 && x.measureText(caption).width > size - 16) { cz -= 1; x.font = `800 ${cz}px Inter, Arial, sans-serif`; } x.fillText(caption, left + size / 2, top + size + 26); x.restore();
  } catch { /* no QR code; the flier still works */ }
}

const imgCache = {};
const loadImg = (src) => imgCache[src] || (imgCache[src] = new Promise((ok) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => ok(null); i.src = src; }));
let mapP = null;
const africa = () => mapP || (mapP = fetch('/assets/geo/africa.json').then((r) => r.json()).catch(() => null));
const NET_DISC = { WGMN: '/assets/logos/wgmn-disc.png', WNNN: '/assets/logos/wnnn-disc.png' };
/** v109.58: the map of Africa, every country outlined, with the network's logo on it (Azeez, 25 Nov 2026). */
async function drawAfrica(x, left, top, size, net) {
  const d = await africa(); if (!d) return;
  const s = size / Math.max(d.w, d.h); x.save(); x.translate(left + (size - d.w * s) / 2, top + (size - d.h * s) / 2); x.scale(s, s);
  x.lineWidth = 1.6 / s * 0.6; x.strokeStyle = 'rgba(255,255,255,.55)'; x.fillStyle = net === 'WNNN' ? 'rgba(124,181,24,.55)' : 'rgba(212,0,106,.55)';
  for (const k of Object.keys(d.c)) { try { const p = new Path2D(d.c[k].d); x.fill(p); x.stroke(p); } catch { /* one shape */ } }
  x.restore();
  const disc = NET_DISC[net] ? await loadImg(NET_DISC[net]) : null;
  if (disc) { const r = size * 0.24; const cx = left + size * 0.2, cy = top + size * 0.8; x.save(); x.shadowColor = 'rgba(0,0,0,.4)'; x.shadowBlur = 16; x.beginPath(); x.arc(cx, cy, r, 0, Math.PI * 2); x.fillStyle = '#fff'; x.fill(); x.restore();
    x.save(); x.beginPath(); x.arc(cx, cy, r - 4, 0, Math.PI * 2); x.clip(); x.drawImage(disc, cx - r + 4, cy - r + 4, (r - 4) * 2, (r - 4) * 2); x.restore(); }
}

/** Draw the flier for a meeting on a 1080 x 1350 canvas (the shape social apps show best). Returns the canvas.
 *  The words are in the language the app is set to (the email pictures are drawn once per language). On HQ's design the words
 *  sit in the calm left part; the network's logo on the map of Africa top right; a QR code to the meeting bottom right.
 *  v109.58: an uploaded flier picture is placed inside, so its meeting still gets the words in each reader's language.
 *  opts.tz: draw the time in this zone (the email pictures use Nigeria time, with the zone named). */
export async function drawFlier(m, f = {}, opts = {}) {
  const W = 1080, H = 1350, P = 72; const c = document.createElement('canvas'); c.width = W; c.height = H; const x = c.getContext('2d');
  try { await Promise.all([document.fonts.load('700 70px Fraunces'), document.fonts.load('600 34px Inter')]); } catch { /* system fonts */ }
  const tpl = await flierTemplate(); const photo = f.image ? await loadImg(f.image) : null;
  const rtl = (i18n.lang || 'en') === 'ar'; x.direction = rtl ? 'rtl' : 'ltr'; x.textAlign = rtl ? 'right' : 'left';
  const TW = tpl && !photo ? 640 : W - 2 * P; const X = rtl ? P + TW : P;
  if (tpl) { const s = Math.max(W / tpl.naturalWidth, H / tpl.naturalHeight); x.drawImage(tpl, (W - tpl.naturalWidth * s) / 2, (H - tpl.naturalHeight * s) / 2, tpl.naturalWidth * s, tpl.naturalHeight * s);
    const sh = x.createLinearGradient(0, 0, W * 0.75, 0); sh.addColorStop(0, 'rgba(20,4,12,.55)'); sh.addColorStop(1, 'rgba(20,4,12,0)'); x.fillStyle = sh; x.fillRect(0, 0, W, H * 0.86);
    if (photo) { x.fillStyle = 'rgba(20,4,12,.55)'; x.fillRect(0, 0, W, H); } }
  else { const g = x.createLinearGradient(0, 0, W, H); g.addColorStop(0, MAGENTA); g.addColorStop(0.55, '#8E0A4A'); g.addColorStop(1, PLUM); x.fillStyle = g; x.fillRect(0, 0, W, H);
    x.globalAlpha = 0.10; x.fillStyle = '#fff'; x.beginPath(); x.arc(W - 120, 160, 260, 0, Math.PI * 2); x.fill(); x.beginPath(); x.arc(90, H - 260, 200, 0, Math.PI * 2); x.fill(); x.globalAlpha = 1; }
  // top: the WODDI logo and slogan; the network on the map of Africa
  const lg = await logo(); let y = P - 20; const s0 = 112; const lx = rtl ? W - P - s0 : P;
  if (lg) { x.save(); x.beginPath(); x.arc(lx + s0 / 2, y + s0 / 2, s0 / 2, 0, Math.PI * 2); x.fillStyle = '#fff'; x.fill(); x.clip(); x.drawImage(lg, lx, y, s0, s0); x.restore(); }
  const tx = rtl ? lx - 22 : lx + s0 + 22;
  x.fillStyle = '#C9F27A'; x.font = '800 23px Inter, Arial, sans-serif'; x.fillText(t('No Woman Is Left Out').toUpperCase(), tx, y + 46);
  x.fillStyle = '#fff'; x.font = '600 27px Inter, Arial, sans-serif'; x.fillText(m.network === 'WGMN' ? 'WODDI · WGMN' : m.network === 'WNNN' ? 'WODDI · WNNN' : 'WODDI', tx, y + 86);
  const ms = photo ? 210 : 260; await drawAfrica(x, rtl ? P - 10 : W - P - ms + 10, 26, ms, m.network);
  y = photo ? 300 : 230;
  if (photo) {          // the uploaded picture, whole, in a white frame
    const ph = 470, pw = W - 2 * P; const sc = Math.min(pw / photo.naturalWidth, ph / photo.naturalHeight); const dw = photo.naturalWidth * sc, dh = photo.naturalHeight * sc;
    x.save(); x.shadowColor = 'rgba(0,0,0,.45)'; x.shadowBlur = 22; x.fillStyle = '#fff'; rrect(x, (W - dw) / 2 - 8, y - 8, dw + 16, dh + 16, 18); x.fill(); x.restore();
    x.drawImage(photo, (W - dw) / 2, y, dw, dh); y += dh + 30;
  }
  x.font = '800 24px Inter, Arial, sans-serif'; const kind = t(KIND[m.kind] || 'Meeting').toUpperCase(); const kw = x.measureText(kind).width + 44;
  x.fillStyle = LEMON; rrect(x, rtl ? X - kw : X, y, kw, 46, 23); x.fill(); x.fillStyle = '#12210A'; x.fillText(kind, rtl ? X - 22 : X + 22, y + 32); y += 70;
  let fs = photo ? 56 : 74; const maxL = photo ? 2 : 4; x.font = `700 ${fs}px Fraunces, Georgia, serif`; let lines = wrap(x, f.headline || m.title, TW, maxL);
  if (!photo && lines.length > 3) { fs = 60; x.font = `700 ${fs}px Fraunces, Georgia, serif`; lines = wrap(x, f.headline || m.title, TW, 4); }
  x.fillStyle = '#fff'; x.save(); x.shadowColor = 'rgba(0,0,0,.35)'; x.shadowBlur = 12; for (const l of lines) { y += fs * 1.12; x.fillText(l, X, y); } x.restore(); y += 28;
  const st = when(m.starts_at), en = when(m.ends_at); const zone = opts.tz || null;
  const dateTxt = st.toLocaleDateString(i18n.lang || 'en', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', ...(zone ? { timeZone: zone } : {}) });
  const tline = timeIn(st, zone, { zone: false }) + ' ' + t('to') + ' ' + timeIn(en, zone) + (zone ? '' : ' · ' + t('your time'));
  const fit = (txt, size, wt) => { let z = size; x.font = `${wt} ${z}px Inter, Arial, sans-serif`; while (z > 18 && x.measureText(txt).width > TW - 60) { z -= 2; x.font = `${wt} ${z}px Inter, Arial, sans-serif`; } return z; };
  const ds = fit(dateTxt, photo ? 32 : 36, 800); const dW = x.measureText(dateTxt).width; const ts = fit(tline, photo ? 26 : 28, 600); const tW = x.measureText(tline).width;
  const dw = Math.min(TW, Math.max(dW, tW) + 60); const bh = photo ? 112 : 130;
  x.fillStyle = LEMON; rrect(x, rtl ? X - dw : X, y, dw, bh, 22); x.fill(); x.fillStyle = '#12210A'; const ix = rtl ? X - 30 : X + 30;
  x.font = `800 ${ds}px Inter, Arial, sans-serif`; x.fillText(dateTxt, ix, y + bh * 0.42); x.font = `600 ${ts}px Inter, Arial, sans-serif`; x.fillText(tline, ix, y + bh * 0.78); y += bh + 34;
  const where = m.mode === 'in_person' ? m.location : (m.link ? t(MODE[m.mode] || 'Online') + ' · ' + t('Join through WDOS') : t(MODE[m.mode] || 'Online'));
  const textW = Math.min(TW, W - 2 * P - 260);      // keep clear of the QR code
  x.fillStyle = '#fff'; x.font = '600 30px Inter, Arial, sans-serif'; for (const l of wrap(x, where, textW, 2)) { x.fillText(l, X, y); y += 42; } y += 10;
  const foot = H - 150;
  if (f.body) { x.font = '400 29px Inter, Arial, sans-serif'; x.fillStyle = 'rgba(255,255,255,.95)'; const room = Math.max(1, Math.floor((foot - y) / 40)); for (const l of wrap(x, f.body, textW, room)) { x.fillText(l, X, y + 8); y += 40; } }
  if (!tpl) { x.fillStyle = LEMON; x.fillRect(0, H - 120, W, 120); }
  x.fillStyle = tpl ? '#fff' : '#12210A'; x.font = '800 32px Inter, Arial, sans-serif'; const FX = rtl ? W - P : P; x.fillText(t('Open WDOS to reply and join'), FX, H - 92);
  x.font = '600 26px Inter, Arial, sans-serif'; x.fillStyle = tpl ? '#C9F27A' : '#12210A'; x.fillText(location.host + (m.id ? '/#/meetings/' + m.id : ''), FX, H - 52);
  const qs = 210; await drawQr(x, location.origin + '/' + (m.id ? '#/meetings/' + m.id : ''), rtl ? P - 20 : W - P - qs + 20, H - qs - 44 - 40, qs, t('Scan to open'));
  return c;
}

/** The flier as it shows on a page, in the reader's language: an uploaded picture with its words painted in her language
 *  (v109.59), or the flier WDOS draws. With a button to save it, and the original picture when there is one. */
export function flierView(m, f, opts = {}) {
  const box = h('div', { class: 'flier' });
  const save = (href, name, label) => h('a', { class: 'btn btn--ghost btn--s', href, download: name }, icon('download', 16), t(label || 'Save the flier'));
  const foot = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' });
  if (f && f.image) {
    box.append(h('img', { class: 'flier__img', src: f.image, alt: f.headline || m.title, loading: 'lazy' }));
    if (!opts.compact) { foot.append(save(f.image, 'flier-' + m.id + '-' + (i18n.lang || 'en') + '.jpg'), f.original && f.original !== f.image ? save(f.original, 'flier-' + m.id + '-original.jpg', 'Original picture') : ''); box.append(foot); }
    return box;
  }
  const img = h('img', { class: 'flier__img', alt: (f && f.headline) || m.title }); box.append(img); if (!opts.compact) box.append(foot);
  drawFlier(m, f || {}).then((c) => { const url = c.toDataURL('image/jpeg', 0.9); img.src = url; foot.replaceChildren(save(url, 'flier-' + m.id + '-' + (i18n.lang || 'en') + '.jpg')); })
    .catch(() => { box.replaceChildren(h('b', { text: (f && f.headline) || m.title })); });
  return box;
}

/* ---- v109.59: translating the words inside an uploaded flier picture (Azeez, 25 Nov 2026) ----------------------------
 * The browser reads the words on the picture (tesseract.js, English, all on the phone or computer; nothing goes to anyone
 * else), sends them to WDOS to be translated, then for each language covers each line of the original words with the colour
 * around it and paints the translation in the same place, in a matching colour. */
let ocrP = null;
const loadOcr = () => ocrP || (ocrP = new Promise((ok, no) => { if (window.Tesseract) { ok(window.Tesseract); return; } const sc = document.createElement('script'); sc.src = '/assets/vendor/ocr/tesseract.min.js'; sc.onload = () => ok(window.Tesseract); sc.onerror = () => { ocrP = null; no(new Error(t('The word reader could not load. Check the connection and try again.'))); }; document.head.append(sc); }));
/** Read the words on a picture: groups (paragraphs) of lines, each line [x0, y0, x1, y1, letters]. */
export async function readFlierWords(src, onStep = () => {}) {
  const T = await loadOcr(); const pic = await loadImg(src); if (!pic) throw new Error(t('That picture could not be read. Choose it again.'));
  const worker = await T.createWorker('eng', 1, { workerPath: '/assets/vendor/ocr/worker.min.js', corePath: '/assets/vendor/ocr', langPath: '/assets/vendor/ocr', gzip: true, workerBlobURL: false,
    logger: (e) => { if (e.status === 'recognizing text') onStep(tf('Reading the words on the flier… {1}%', Math.round((e.progress || 0) * 100))); } });
  try {
    // two passes: as it is, and in black and white with the colours turned round (light words on a coloured band read
    // badly otherwise). A resolution hint is needed, or big title letters are missed.
    await worker.setParameters({ user_defined_dpi: '300', tessedit_pageseg_mode: '3' });
    const bw = document.createElement('canvas'); bw.width = pic.naturalWidth; bw.height = pic.naturalHeight; const bx = bw.getContext('2d'); bx.drawImage(pic, 0, 0);
    const id = bx.getImageData(0, 0, bw.width, bw.height), pd = id.data; for (let i = 0; i < pd.length; i += 4) { const L = 255 - (0.299 * pd[i] + 0.587 * pd[i + 1] + 0.114 * pd[i + 2]); pd[i] = pd[i + 1] = pd[i + 2] = L > 120 ? 255 : 0; } bx.putImageData(id, 0, 0);
    const found = [];
    const take = (data) => { for (const b of data.blocks || []) for (const p of b.paragraphs || []) for (const l of p.lines || []) {
      const txt = (l.text || '').trim().replace(/\s+/g, ' '); const bb = l.bbox;
      if ((l.confidence || 0) < 38 || !/\p{L}{2}/u.test(txt) || (bb.y1 - bb.y0) < 8) continue;
      // v109.89: lines misread from a logo or a drawing ("The Po py —— @ Nurturing") are left as the picture has them
      if (/[—@®©=\\~_]/.test(txt) || !/\p{L}{3}/u.test(txt)) continue;
      const same = found.find((f) => { const ox = Math.min(f.b[2], bb.x1) - Math.max(f.b[0], bb.x0), oy = Math.min(f.b[3], bb.y1) - Math.max(f.b[1], bb.y0); return ox > 0 && oy > 0 && ox * oy > 0.4 * (bb.x1 - bb.x0) * (bb.y1 - bb.y0); });
      if (same) { if ((l.confidence || 0) > same.c) { same.t = txt; same.c = l.confidence; same.b = [bb.x0, bb.y0, bb.x1, bb.y1]; } continue; }
      found.push({ t: txt, c: l.confidence || 0, b: [bb.x0, bb.y0, bb.x1, bb.y1] }); } };
    onStep(t('Reading the words on the flier…')); take((await worker.recognize(bw, {}, { blocks: true })).data);
    take((await worker.recognize(src, {}, { blocks: true })).data);
    found.sort((a, b) => a.b[1] - b.b[1] || a.b[0] - b.b[0]);
    // v109.89: the lines of one title or paragraph (same size, one under the other, lined up) are translated together and the
    // translation spread back over them; a line with a number, a link or an address stays on its own (dates, times, links)
    const plain = (f) => !/\d|https?:|www\.|@/i.test(f.t);
    const groups = [];
    for (const f of found) {
      const g = groups[groups.length - 1]; const last = g && g.lines[g.lines.length - 1]; const h = f.b[3] - f.b[1];
      const join = g && g.plain && plain(f) && (() => { const lh = last[3] - last[1]; const gap = f.b[1] - last[3];
        const sizeOk = Math.max(h, lh) / Math.max(1, Math.min(h, lh)) < 1.45; const gapOk = gap > -0.3 * lh && gap < 0.75 * Math.max(h, lh);
        const lined = Math.abs(f.b[0] - last[0]) < 1.2 * lh || Math.abs((f.b[0] + f.b[2]) / 2 - (last[0] + last[2]) / 2) < 1.2 * lh;
        return sizeOk && gapOk && lined; })();
      if (join) { g.text += ' ' + f.t; g.lines.push([...f.b, f.t.length]); }
      else groups.push({ text: f.t, lines: [[...f.b, f.t.length]], plain: plain(f) });
    }
    groups.forEach((g) => { delete g.plain; });
    return { w: pic.naturalWidth, h: pic.naturalHeight, groups };
  } finally { worker.terminate(); }
}
const lum = (c) => 0.299 * c[0] + 0.587 * c[1] + 0.114 * c[2];
function sample(px, W, H, x0, y0, x1, y1) { const out = []; x0 = Math.max(0, Math.floor(x0)); y0 = Math.max(0, Math.floor(y0)); x1 = Math.min(W - 1, Math.ceil(x1)); y1 = Math.min(H - 1, Math.ceil(y1));
  const step = Math.max(1, Math.floor(((x1 - x0) * (y1 - y0)) / 4000)); for (let i = 0, y = y0; y <= y1; y++) for (let x = x0; x <= x1; x++, i++) { if (i % step) continue; const k = (y * W + x) * 4; out.push([px[k], px[k + 1], px[k + 2]]); } return out; }
const median = (a) => { if (!a.length) return [255, 255, 255]; const m = (i) => a.map((c) => c[i]).sort((p, q) => p - q)[Math.floor(a.length / 2)]; return [m(0), m(1), m(2)]; };
const css = (c) => `rgb(${c[0]},${c[1]},${c[2]})`;
/** Split a translation over the lines it replaces, in proportion to how long each original line was. */
function spread(text, lines) {
  const words = String(text).split(/\s+/).filter(Boolean); if (lines.length === 1) return [words.join(' ')];
  const total = lines.reduce((a, l) => a + (l[4] || 1), 0); const out = []; let i = 0;
  lines.forEach((l, k) => { const n = k === lines.length - 1 ? words.length - i : Math.max(1, Math.round(words.length * (l[4] || 1) / total)); out.push(words.slice(i, i + n).join(' ')); i += n; });
  return out;
}
/** v109.92: words that must stay as the picture has them. A logo or network name (WODDI, WGMN, WNNN) is never translated, and a
 *  time, a time zone or any line whose numbers came back changed keeps the original, so a translation can never move a meeting
 *  time or turn WAT into another zone (the Arabic model wrote UTC for WAT). */
const BRAND = /\b(WODDI|WGMN|WNNN|NNN|GOOD|MOTHER|NETWORK|NURTURE|NEXT[- ]?GEN|THE|NURTURER|GOOGLE|MEET)\b/gi;
const ZONE = /\b(WAT|GMT|UTC|CAT|EAT|SAST|CVT|MUT|SCT|WAST|CET|BST|EST|PST)\b|\d{1,2}(:\d{2})?\s*(AM|PM)\b|\b\d{1,2}:\d{2}\b|\b\d{1,2}h\d{2}\b/i;
function keepAsIs(orig, tr) {
  if (!/\p{L}{2}/u.test(String(orig).replace(BRAND, '').replace(/[^\p{L}]/gu, ''))) return true;
  if (ZONE.test(orig)) return true;
  // a misread logo or photo ("wéppl &", "hoo J"): the reader works in English, so accented letters or fewer than two real words mean noise
  if (/[^\x00-\x7F]/.test(String(orig).replace(/[«»•·–—’‘“”]/g, '')) || (String(orig).match(/\b[A-Za-z]{3,}\b/g) || []).length < 2) return true;
  const digits = (v) => (String(v).replace(/[\u0660-\u0669]/g, (d) => String(d.charCodeAt(0) - 0x660)).match(/\d+/g) || []).sort().join(',');
  return digits(orig) !== digits(tr);
}
/** v109.99: the meeting date in each language, written by WDOS from the meeting itself. The word reader can misread a date line
 *  (it read a calendar icon and "Tuesday" as "i] | Thc"), and the translator then guessed: Swahili came out "Septemba" for December
 *  and Wednesday for Monday. A date on a flier is now never translated from the picture. Hausa, Yoruba and Igbo are written here
 *  because browsers do not have their day and month names. */
const DATE_LINE = /\b(jan(uary)?|feb(ruary)?|mar(ch)?|apr(il)?|may|june?|july?|aug(ust)?|sep(t(ember)?)?|oct(ober)?|nov(ember)?|dec(ember)?)\b[^\n]*\b20\d\d\b|\b20\d\d\b[^\n]*\b(january|february|march|april|may|june|july|august|september|october|november|december)\b/i;
const OWN_DATES = {
  ha: { d: ['Lahadi', 'Litinin', 'Talata', 'Laraba', 'Alhamis', 'Jummaʼa', 'Asabar'], m: ['Janairu', 'Faburairu', 'Maris', 'Afirilu', 'Mayu', 'Yuni', 'Yuli', 'Agusta', 'Satumba', 'Oktoba', 'Nuwamba', 'Disamba'], f: (w, d, m, y) => `${w}, ${d} ${m}, ${y}` },
  yo: { d: ['Ọjọ́ Àìkú', 'Ọjọ́ Ajé', 'Ọjọ́ Ìsẹ́gun', 'Ọjọ́rú', 'Ọjọ́bọ', 'Ọjọ́ Ẹtì', 'Ọjọ́ Àbámẹ́ta'], m: ['Oṣù Kínní', 'Oṣù Kejì', 'Oṣù Kẹta', 'Oṣù Kẹrin', 'Oṣù Karùn-ún', 'Oṣù Kẹfà', 'Oṣù Keje', 'Oṣù Kẹjọ', 'Oṣù Kẹsàn-án', 'Oṣù Kẹwàá', 'Oṣù Kọkànlá', 'Oṣù Kejìlá'], f: (w, d, m, y) => `${w}, ${d} ${m} ${y}` },
  ig: { d: ['Sọndee', 'Mọnde', 'Tiuzdee', 'Wenezdee', 'Tọọzdee', 'Fraịdee', 'Satọdee'], m: ['Jenụwarị', 'Febrụwarị', 'Maachị', 'Epreel', 'Mee', 'Jun', 'Julaị', 'Ọgọọst', 'Septemba', 'Ọktoba', 'Novemba', 'Disemba'], f: (w, d, m, y) => `${w}, ${d} ${m} ${y}` },
};
/** A date line by its shape: a year and a day, no clock time, no link (the month itself may be misread, "Sdaimbir"). */
function isDateLine(t) { t = String(t); if (t.length > 50 || /\d:\d\d|\d\s*(am|pm)\b|https?:|www\.|@/i.test(t)) return false;
  return DATE_LINE.test(t) || /\b\d{1,2}(st|nd|rd|th)?\s+[A-Za-z]{3,10}\.?,?\s+20\d\d\b|\b[A-Za-z]{3,10}\.?\s+\d{1,2}(st|nd|rd|th)?,?\s+20\d\d\b/.test(t); }
export function flierDate(lang, when, tz = 'Africa/Lagos') {
  const s = String(when || ''); if (!s) return '';
  const dt = new Date(/[zZ]|[+-]\d\d:?\d\d$/.test(s) ? s : s.replace(' ', 'T') + 'Z'); if (isNaN(dt)) return '';
  const own = OWN_DATES[lang];
  if (own) { const p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'short', day: 'numeric', month: 'numeric', year: 'numeric' }).formatToParts(dt).map((x) => [x.type, x.value]));
    const wd = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(p.weekday); return own.f(own.d[wd], String(Number(p.day)), own.m[Number(p.month) - 1], p.year); }
  return new Intl.DateTimeFormat(lang === 'ar' ? 'ar-u-nu-latn' : lang, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: tz }).format(dt);
}
/** Paint one language's words over the picture. Returns a canvas the size of the picture. */
export async function paintFlierWords(src, words, texts, lang, opts = {}) {
  const pic = await loadImg(src); const W = pic.naturalWidth, H = pic.naturalHeight; const c = document.createElement('canvas'); c.width = W; c.height = H; const x = c.getContext('2d');
  x.drawImage(pic, 0, 0); const px = x.getImageData(0, 0, W, H).data; x.direction = lang === 'ar' ? 'rtl' : 'ltr'; x.textBaseline = 'middle';
  words.groups.forEach((g, gi) => {
    const isDate = opts.when && g.lines.length === 1 && isDateLine(g.text);
    const tr = isDate ? flierDate(lang, opts.when) : String((texts && texts[gi]) || '').trim(); if (!tr || tr === g.text) return;
    if (!isDate && keepAsIs(g.text, tr)) return;
    const parts = spread(tr, g.lines); const lefts = g.lines.map((l) => l[0]), mids = g.lines.map((l) => (l[0] + l[2]) / 2);
    const spreadOf = (a) => Math.max(...a) - Math.min(...a); let leftAligned = g.lines.length > 1 && spreadOf(lefts) + 4 < spreadOf(mids);
    // v109.89: one cover colour and one text size for the whole group, so a title does not come out in patches and mixed sizes
    const rings = []; g.lines.forEach(([x0, y0, x1, y1]) => { const pad = Math.max(2, (y1 - y0) * 0.12); rings.push(...sample(px, W, H, x0 - pad * 2, y0 - pad * 2, x1 + pad * 2, y0 - pad), ...sample(px, W, H, x0 - pad * 2, y1 + pad, x1 + pad * 2, y1 + pad * 2)); });
    const gbg = median(rings);
    const insideAll = []; g.lines.forEach(([x0, y0, x1, y1]) => insideAll.push(...sample(px, W, H, x0, y0, x1, y1)));
    insideAll.sort((p, q) => Math.abs(lum(q) - lum(gbg)) - Math.abs(lum(p) - lum(gbg)));
    const gfg = insideAll.length ? median(insideAll.slice(0, Math.max(3, Math.floor(insideAll.length * 0.12)))) : (lum(gbg) > 140 ? [20, 10, 20] : [255, 255, 255]);
    const gink = insideAll.filter((p) => Math.abs(lum(p) - lum(gbg)) > 60).length / Math.max(1, insideAll.length);
    // v109.96b: the reader's box for a line can run past the words onto the photo (the "Strategic" box went across a face),
    // so each box is trimmed to where the letters really are: it stops at the first gap wider than the letters are tall
    const isInk = (k) => Math.abs(lum([px[k], px[k + 1], px[k + 2]]) - lum(gfg)) < 70 && Math.abs(lum([px[k], px[k + 1], px[k + 2]]) - lum(gbg)) > 70;
    const tight = (l) => { const [x0, y0, x1, y1] = l.map(Math.round), hh = y1 - y0; let first = -1, last = -1;
      for (let cx = Math.max(0, x0); cx <= Math.min(W - 1, x1); cx++) { let n = 0;
        for (let cy = Math.max(0, y0 + 2); cy <= Math.min(H - 1, y1 - 2); cy += 2) if (isInk((cy * W + cx) * 4)) n++;
        if (n >= 2) { if (first < 0) first = cx; else if (cx - last > hh * 0.75) break; last = cx; } }
      return first < 0 || last - first < hh * 0.6 ? l : [Math.max(x0, first - 2), l[1], Math.min(x1, last + 3), l[3], l[4]]; };
    g = { ...g, lines: g.lines.map(tight) };
    { const lf = g.lines.map((l) => l[0]), md = g.lines.map((l) => (l[0] + l[2]) / 2); leftAligned = g.lines.length > 1 && spreadOf(lf) + 4 < spreadOf(md); }
    const wt = gink > 0.22 ? 800 : 600; const fam = 'Inter, Arial, sans-serif';
    const hs = g.lines.map((l) => l[3] - l[1]).sort((a, b) => a - b); const hMed = hs[Math.floor(hs.length / 2)];
    // v109.89b: fill the lines by their real width at the biggest size that fits the whole translation, so a title keeps its size
    // and its lines come out even (rather than splitting the words in proportion to the English lines)
    // v109.95: the words never reach past where the English title ended (wider went over the face beside it)
    const gx1 = Math.max(...g.lines.map((l) => l[2])), gx0 = Math.min(...g.lines.map((l) => l[0]));
    // v109.95b: and each line stays inside its own English line, which follows the edge of the photo
    const lim = (l) => (l[2] - l[0]) * 1.03;
    const words = tr.split(/\s+/).filter(Boolean); let gfs = 0, fitted = null;
    for (let fs = Math.round(hMed * 1.02); fs >= Math.max(6, Math.round(hMed * 0.45)); fs--) {
      x.font = `${wt} ${fs}px ${fam}`; const out = []; let k = 0;
      for (const l of g.lines) { const room = lim(l); let cur = '';
        while (k < words.length) { const test = cur ? cur + ' ' + words[k] : words[k]; if (cur && x.measureText(test).width > room) break; if (!cur && x.measureText(test).width > room) { cur = null; break; } cur = test; k++; }
        if (cur === null) break; out.push(cur); }
      if (out.length === g.lines.length && k >= words.length) { gfs = fs; fitted = out; break; }
    }
    // v109.92: a shorter translation is shared over every line (no empty cover left behind as a blank box)
    if (fitted && fitted.some((v) => !v) && words.length >= g.lines.length) {
      const bal = spread(tr, g.lines.map((l) => [...l.slice(0, 4), 1])); let fs = Math.round(hMed * 1.02);
      const fits = () => { x.font = `${wt} ${fs}px ${fam}`; return bal.every((v, i) => x.measureText(v).width <= lim(g.lines[i])); };
      while (fs > hMed * 0.45 && !fits()) fs--; fitted = bal; gfs = fs;
    }
    if (fitted) parts.splice(0, parts.length, ...fitted);
    else { gfs = Infinity; g.lines.forEach((l, li) => { const txt = parts[li] || ''; if (!txt) return; const w = l[2] - l[0]; let fs = Math.min(hMed, l[3] - l[1]) * 1.02;
      x.font = `${wt} ${fs}px ${fam}`; while (fs > hMed * 0.45 && x.measureText(txt).width > Math.min(lim(l), w * 1.12)) { fs -= 1; x.font = `${wt} ${fs}px ${fam}`; } gfs = Math.min(gfs, fs); }); if (!isFinite(gfs)) gfs = hMed; }
    // v109.92: never taller than the space between the lines (Arabic letters stand taller than Latin ones at the same size)
    if (g.lines.length > 1) { const cs = g.lines.map((l) => (l[1] + l[3]) / 2); let pitch = Infinity; for (let i = 1; i < cs.length; i++) pitch = Math.min(pitch, cs[i] - cs[i - 1]);
      const tall = () => { x.font = `${wt} ${gfs}px ${fam}`; return Math.max(...parts.filter(Boolean).map((v) => { const mm = x.measureText(v); return (mm.actualBoundingBoxAscent || gfs * 0.75) + (mm.actualBoundingBoxDescent || gfs * 0.2); })); };
      while (gfs > hMed * 0.4 && tall() > pitch * 0.94) gfs--; }
    // v109.90b: each line gets its own cover in the title's one colour, only as wide as its words (a single panel hid a face)
    // v109.93b: every cover first, then every line of words, so a cover never clips the tails of the line above (p, g, y)
    for (const pass of [0, 1]) g.lines.forEach((l, li) => {
      const [x0, y0, x1, y1] = l; const w = x1 - x0, hh = y1 - y0, pad = Math.max(2, hh * 0.12);
      const bg = gbg, fg = gfg;
      const txt = parts[li] || '';
      if (pass === 0) { x.fillStyle = css(bg); x.fillRect(x0 - pad, y0 - pad, w + pad * 2, hh + pad * 2); }
      if (!txt) return;
      const fs = gfs; x.font = `${wt} ${fs}px ${fam}`;
      const maxW = Math.min(W - 4, lim(l)); const tw = Math.min(maxW, x.measureText(txt).width); let cx, a0;
      // v109.92: Arabic in a left-aligned title is centred in the title's space (right-aligned it hugged the photo and left a blank panel)
      if (leftAligned && lang === 'ar') { x.textAlign = 'center'; cx = (x0 + x1) / 2; a0 = cx - tw / 2; }
      else if (leftAligned) { x.textAlign = 'left'; cx = x0; a0 = x0; } else { x.textAlign = 'center'; cx = (x0 + x1) / 2; a0 = cx - tw / 2; }
      // the cover follows where the words really sit, not centred on the old line (that spilled over the photo)
      if (pass === 0) { if (a0 < x0 || a0 + tw > x1) { x.fillStyle = css(bg); x.fillRect(Math.min(a0, x0) - pad, y0 - pad, Math.max(a0 + tw, x1) - Math.min(a0, x0) + pad * 2, hh + pad * 2); } return; }
      x.fillStyle = css(fg); x.fillText(txt, cx, (y0 + y1) / 2, maxW);
    });
  });
  return c;
}

/** v109.58: the host's browser draws the flier once per language (with the translated words, Nigeria time) and sends the
 *  pictures for the emails; then the invitations go out. onStep tells the screen how far it has got. */
export async function renderEmailFliers(id, m, onStep = () => {}, opts = {}) {
  const LANGS = ['en', 'fr', 'pt', 'sw', 'ar', 'ha', 'yo', 'ig'];
  let d = await api(`/meetings/${id}/flier/langs`);
  if (d.headline || d.text) for (let i = 0; i < 24 && d.ai_on && d.langs.some((l) => !l.ready); i++) { onStep(t('Translating the flier…')); await new Promise((r) => setTimeout(r, 5000)); d = await api(`/meetings/${id}/flier/langs`); }
  if (d.image) {                // v109.59: the uploaded picture itself, translated
    if (!d.words || opts.reread) {
      const w = await readFlierWords(d.image, onStep);
      await api(`/meetings/${id}/flier/words`, { words: w }); d = await api(`/meetings/${id}/flier/langs`);
    }
    if (d.words && d.ai_on) for (let i = 0; i < 30 && LANGS.slice(1).some((l) => !d.words_by_lang[l]); i++) { onStep(t('Translating the words on the flier…')); await new Promise((r) => setTimeout(r, 5000)); d = await api(`/meetings/${id}/flier/langs`); }
    const op = await loadImg(d.image); const oc = document.createElement('canvas'); oc.width = op.naturalWidth; oc.height = op.naturalHeight; oc.getContext('2d').drawImage(op, 0, 0); const orig = oc.toDataURL('image/jpeg', 0.9);
    for (const l of LANGS) {
      onStep(tf('Making the flier in {1}…', l.toUpperCase()));
      const texts = l === 'en' ? null : d.words_by_lang[l];
      const img = d.words && texts ? (await paintFlierWords(d.image, d.words, texts, l, { when: m && m.starts_at })).toDataURL('image/jpeg', 0.88) : orig;
      await api(`/meetings/${id}/flier/render/${l}`, { image: img });
    }
    if (opts.send) { onStep(t('Sending the invitations…')); return api(`/meetings/${id}/send-invites`, {}); }
    return { ok: true, words: d.words ? d.words.groups.length : 0 };
  }
  const keep = { lang: i18n.lang, dict: i18n.dict, html: document.documentElement.lang };
  try {
    for (const l of LANGS) {
      onStep(tf('Making the flier in {1}…', l.toUpperCase()));
      const tr = d.langs.find((x) => x.lang === l); const f = { headline: (tr && tr.headline) || d.headline || m.title, body: (tr && tr.ready ? tr.body : d.text) || '' };
      i18n.lang = l; i18n.dict = l === 'en' ? null : await fetch(`/assets/i18n/${l}.json`).then((r) => r.json()).catch(() => null); document.documentElement.lang = l;
      const c = await drawFlier({ ...m, id }, f, { tz: 'Africa/Lagos' });
      await api(`/meetings/${id}/flier/render/${l}`, { image: c.toDataURL('image/jpeg', 0.86) });
    }
  } finally { i18n.lang = keep.lang; i18n.dict = keep.dict; document.documentElement.lang = keep.html; }
  if (opts.send) { onStep(t('Sending the invitations…')); return api(`/meetings/${id}/send-invites`, {}); }
  return { ok: true };
}

/** A live countdown: "3 days 4 hours 10 minutes", then "Happening now". */
export function bigCountdown(m) {
  const el = h('div', { class: 'cdown', role: 'timer', 'aria-live': 'off' }); const st = when(m.starts_at).getTime(), en = when(m.ends_at).getTime();
  const cell = (n, l) => h('div', { class: 'cdown__cell' }, h('b', { text: String(n).padStart(2, '0') }), h('small', { text: t(l) }));
  let tm; const paint = () => {
    if (el.dataset.on && !el.isConnected) { clearInterval(tm); return; } el.dataset.on = '1'; const now = Date.now();
    if (now >= st && now <= en) { el.replaceChildren(h('b', { class: 'cdown__live', text: t('Happening now') })); return; }
    if (now > en) { el.replaceChildren(h('b', { text: t('Ended') })); clearInterval(tm); return; }
    let d = Math.floor((st - now) / 1000); const days = Math.floor(d / 86400); d -= days * 86400; const hr = Math.floor(d / 3600); d -= hr * 3600; const mi = Math.floor(d / 60); const se = d - mi * 60;
    el.replaceChildren(cell(days, 'days'), cell(hr, 'hours'), cell(mi, 'minutes'), cell(se, 'seconds'));
  };
  tm = setInterval(paint, 1000); paint(); return el;
}

/** One-touch reply: yes, maybe, no. */
export function replyButtons(m, mine, onDone) {
  const row = h('div', { class: 'reply' }, h('b', { text: t('Will you attend?') }));
  const btns = h('div', { class: 'reply__btns' });
  const paint = (cur) => btns.replaceChildren(...[['yes', 'Yes, I will attend'], ['maybe', 'Maybe'], ['no', 'No, I cannot attend']].map(([v, l]) => h('button', { type: 'button', class: 'btn btn--s ' + (cur === v ? '' : 'btn--ghost'), 'aria-pressed': String(cur === v),
    onclick: async () => { try { await api(`/meetings/${m.id}/rsvp`, { answer: v }); paint(v); toast(t('Thank you. Your reply is saved.'), '', 'ok'); if (onDone) onDone(v); } catch (e) { toast(t('Not saved'), e.message, 'bad'); } } }, t(l))));
  paint(mine || ''); row.append(btns); return row;
}

/** The countdown card at the top of a dashboard: the next meetings she is invited to. Nothing shows when there are none. */
export function countdownCard() {
  const slot = h('div', { class: 'cdcards' });
  api('/meetings/countdown?lang=' + encodeURIComponent(i18n.lang || 'en')).then((d) => {
    if (!d.items.length) return;
    slot.replaceChildren(...d.items.map((m) => h('section', { class: 'card cdcard' }, h('div', { class: 'card__body cdcard__body' },
      h('div', { class: 'cdcard__flier' }, m.flier ? flierView(m, m.flier, { compact: true }) : flierView(m, { headline: m.title }, { compact: true })),
      h('div', { class: 'cdcard__main' },
        h('small', { class: 'cdcard__kicker', text: m.kind === 'talk_show' ? t('Talk show coming up') : t('Meeting coming up') }),
        h('h2', { class: 'display', text: (m.flier && m.flier.headline) || m.title }),
        h('p', { class: 'muted', text: whenMine(when(m.starts_at), when(m.ends_at)) }),
        bigCountdown(m),
        m.host_view && m.replies ? h('div', { class: 'reply' }, h('b', { text: t('Replies so far') }),      // v109.104: the host's view
          h('div', { class: 'tagrow' }, h('span', { class: 'tag tag--wnnn', text: tf('{1} will attend', fmt(m.replies.yes)) }), h('span', { class: 'tag', text: tf('{1} maybe', fmt(m.replies.maybe)) }),
            h('span', { class: 'tag', text: tf('{1} cannot attend', fmt(m.replies.no)) }), h('span', { class: 'tag', text: tf('{1} not answered yet', fmt(Math.max(0, m.replies.invited - m.replies.yes - m.replies.maybe - m.replies.no))) }))) : replyButtons(m, m.mine),
        m.agenda_view ? agendaBlock(m.agenda_view, { compact: true }) : null,      // v109.85: the agenda on her dashboard, in her language
        h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, h('a', { class: 'btn btn--ghost btn--s', href: '#/meetings/' + m.id }, icon('calendar', 16), t('Open the meeting')),
          m.link ? h('a', { class: 'btn btn--s', href: m.link, target: '_blank', rel: 'noopener', onclick: () => { api(`/meetings/${m.id}/join`, {}).catch(() => {}); } }, icon('link', 16), t('Join meeting')) : null))))));
  }).catch(() => {});
  return slot;
}

/** Make a phone photo small enough for low data: at most 1080 px wide, JPEG. Returns a data: address. */
export function shrinkImage(file, max = 1080) {
  return new Promise((ok, no) => {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { no(new Error(t('Choose a JPG, PNG or WebP picture for the flier.'))); return; }
    const r = new FileReader(); r.onerror = () => no(new Error(t('That picture could not be read. Choose it again.')));
    r.onload = () => { const i = new Image(); i.onerror = () => no(new Error(t('That picture could not be read. Choose it again.')));
      i.onload = () => { const s = Math.min(1, max / i.width); const c = document.createElement('canvas'); c.width = Math.round(i.width * s); c.height = Math.round(i.height * s); c.getContext('2d').drawImage(i, 0, 0, c.width, c.height); ok(c.toDataURL('image/jpeg', 0.85)); };
      i.src = r.result; };
    r.readAsDataURL(file);
  });
}
export { tf };

/* v109.85 (Azeez, 4 Dec 2026): the agenda inside WDOS, in her own language. The typed agenda and the words of each agenda file are
 * translated by WDOS (a working translation, marked as such); the original is one tap away, and each file opens here: a PDF or a picture
 * in WDOS itself, a Word or PowerPoint file as its words in the agenda, with the file to download as well. */
export function openDoc(f, ag) {
  const close = () => { wrap.remove(); document.removeEventListener('keydown', esc); };
  const esc = (e) => { if (e.key === 'Escape') close(); };
  const src = '/api/files/' + f.id;
  const body = f.view === 'pdf' ? h('iframe', { src, title: f.name, style: 'width:100%;height:100%;border:0;background:#fff' })
    : f.view === 'image' ? h('div', { style: 'overflow:auto;height:100%;display:grid;place-items:center' }, h('img', { src, alt: f.name, style: 'max-width:100%;height:auto' }))
    : h('div', { style: 'overflow:auto;height:100%;padding:16px;background:#fff;color:#1b1b1f' },
      h('p', { style: 'color:#5c4a53;margin:0 0 10px', text: t('The words of this file are in the agenda, in your language.') }),
      ag && ag.text ? h('div', { class: 'mdbody', dir: i18n.lang === 'ar' && ag.translated ? 'rtl' : null, style: 'line-height:1.6' }, ...mdRender(ag.text)) : null);
  const wrap = h('div', { class: 'docview', role: 'dialog', 'aria-modal': 'true', 'aria-label': f.name, style: 'position:fixed;inset:0;z-index:10000;background:rgba(20,8,14,.94);display:grid;grid-template-rows:auto 1fr;padding:12px;gap:8px' },
    h('div', { style: 'display:flex;gap:8px;align-items:center;justify-content:space-between;color:#fff' },
      h('b', { style: 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap', text: f.name }),
      h('div', { style: 'display:flex;gap:8px' }, h('a', { class: 'btn btn--s', href: src + '?dl=1', style: 'background:#fff;color:#2A0D1C' }, icon('download', 16), t('Download')),
        h('button', { class: 'btn btn--s', type: 'button', onclick: close }, t('Close')))),
    h('div', { style: 'border-radius:12px;overflow:hidden;background:#fff;min-height:0' }, body));
  wrap.addEventListener('click', (e) => { if (e.target === wrap) close(); }); document.addEventListener('keydown', esc);
  document.body.append(wrap);
}
/** v109.87: the agenda's simple Markdown as formatted text: headings, **bold**, lists and tables. Built from text nodes only. */
export function mdRender(text) {
  const inline = (s) => { const out = []; String(s).split(/(\*\*[^*]+\*\*)/g).forEach((p) => { if (!p) return; out.push(/^\*\*[^*]+\*\*$/.test(p) ? h('b', { text: p.slice(2, -2) }) : document.createTextNode(p)); }); return out; };
  const lines = String(text || '').replace(/\r/g, '').split('\n'); const out = []; let i = 0;
  while (i < lines.length) {
    const l = lines[i].trimEnd(); const tl = l.trim();
    if (!tl) { i++; continue; }
    if (tl.startsWith('|')) {
      const rows = []; while (i < lines.length && lines[i].trim().startsWith('|')) { const r = lines[i].trim(); if (!/^\|(\s*:?-{3,}:?\s*\|)+$/.test(r)) rows.push(r.replace(/^\||\|$/g, '').split('|').map((c) => c.trim())); i++; }
      if (!rows.length) continue;
      const head = rows.length > 1 ? rows.shift() : null;
      out.push(h('div', { style: 'overflow-x:auto' }, h('table', { class: 'mdtable' }, head ? h('thead', {}, h('tr', {}, head.map((c) => h('th', {}, inline(c))))) : null,
        h('tbody', {}, rows.map((r) => h('tr', {}, r.map((c) => h('td', {}, inline(c)))))))));
      continue;
    }
    const hm = tl.match(/^(#{1,4})\s+(.*)$/);
    if (hm) { out.push(h(hm[1].length <= 1 ? 'h3' : 'h4', { class: 'mdh' }, inline(hm[2]))); i++; continue; }
    if (/^[-*•]\s+/.test(tl)) { const items = []; while (i < lines.length && /^[-*•]\s+/.test(lines[i].trim())) { items.push(h('li', {}, inline(lines[i].trim().replace(/^[-*•]\s+/, '')))); i++; } out.push(h('ul', { class: 'mdlist' }, items)); continue; }
    const para = []; while (i < lines.length && lines[i].trim() && !/^(#{1,4}\s|\||[-*•]\s)/.test(lines[i].trim())) { para.push(lines[i].trim()); i++; }
    out.push(h('p', { class: 'mdp' }, ...para.flatMap((x, k) => k ? [h('br'), ...inline(x)] : inline(x))));
  }
  return out;
}
/** The agenda: in her language when translated, with the original a tap away, and the files to open in WDOS. */
export function agendaBlock(ag, { compact = false } = {}) {
  if (!ag) return null;
  let showOriginal = false; let open = !compact;
  const rtl = i18n.lang === 'ar' && ag.translated;
  const textEl = h('div', { class: 'mdbody', dir: rtl ? 'rtl' : null, style: 'line-height:1.6;margin:0' });
  const note = h('small', { class: 'faint' });
  const origBtn = ag.translated ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { showOriginal = !showOriginal; paint(); } }) : null;
  const paint = () => {
    textEl.dir = showOriginal ? 'auto' : (rtl ? 'rtl' : '');
    textEl.replaceChildren(...mdRender(showOriginal ? ag.original : ag.text));
    note.textContent = showOriginal ? t('The agenda as it was written.') : ag.translated ? tf('Translated into {1} by WDOS. It is a working translation.', t(ag.lang_name)) : ag.translating ? t('The translation into your language is being prepared. Here is the agenda as it was written.') : '';
    if (origBtn) origBtn.textContent = showOriginal ? t('Show it in my language') : t('Show the original');
    textEl.hidden = !open || !ag.text; panel.hidden = !open;
  };
  const files = ag.files.length ? h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, ag.files.map((f) => h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => openDoc(f, ag) },
    icon(f.view === 'image' ? 'camera' : 'book', 16), ' ', tf('Open {1}', f.name)))) : null;
  const panel = h('div', { style: 'display:grid;gap:8px' }, note, textEl, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, origBtn), files);
  const toggle = compact ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { open = !open; toggle.textContent = open ? t('Hide the agenda') : t('Read the agenda'); paint(); } }, t('Read the agenda')) : null;
  paint();
  return h('div', { class: 'agenda', style: 'display:grid;gap:8px' }, compact ? toggle : h('b', { text: t('Agenda') }), panel);
}
