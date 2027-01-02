/* The browser prints null, undefined and false as words when they are handed to append() and its relatives.
   Pages often pass "condition ? element : null", so those empty values are dropped here, once, for every page. */
for (const P of [Element.prototype, DocumentFragment.prototype]) for (const m of ['append', 'prepend', 'replaceChildren', 'after', 'before', 'replaceWith']) {
  const native = P[m]; if (typeof native !== 'function' || native.wdosGuard) continue;
  P[m] = function (...a) { return native.apply(this, a.flat(Infinity).filter((x) => x !== null && x !== undefined && x !== false)); }; P[m].wdosGuard = true;
}
/* Small DOM toolkit: elements, icons, avatars, toasts, skeletons, empty states. No framework. */
/* Languages. The dictionary is keyed by the English sentence, so a sentence with no translation yet simply stays in English. */
/* Alphabetical by the English name of the language: Arabic, English, French, Hausa, Igbo, Portuguese, Swahili, Yoruba. */
export const LANGS = { ar: 'العربية', en: 'English', fr: 'Français', ha: 'Hausa', ig: 'Igbo', pt: 'Português', sw: 'Kiswahili', yo: 'Yorùbá' };
export const LANG_NAMES = { ar: 'Arabic', en: 'English', fr: 'French', ha: 'Hausa', ig: 'Igbo', pt: 'Portuguese', sw: 'Swahili', yo: 'Yoruba' };
export const i18n = {
  lang: 'en', dict: null,
  saved() { try { const l = localStorage.getItem('wdos.lang'); return LANGS[l] ? l : 'en'; } catch { return 'en'; } },
  async load(lang) {
    this.lang = LANGS[lang] ? lang : 'en'; this.dict = null;
    if (this.lang !== 'en') { try { const r = await fetch(`/assets/i18n/${this.lang}.json`); if (r.ok) this.dict = await r.json(); } catch { /* stays English */ } }
    document.documentElement.lang = this.lang; document.documentElement.dir = this.lang === 'ar' ? 'rtl' : 'ltr';
  },
  async set(lang) { try { localStorage.setItem('wdos.lang', lang); } catch { /* private mode */ } await this.load(lang); },
};
export const t = (s) => { if (!i18n.dict || typeof s !== 'string') return s; const k = s.trim(); const v = k && i18n.dict[k]; return v ? s.replace(k, () => v) : s; };
/* A sentence with changing parts: tf('{1} of {2} members', a, b). The whole sentence is one dictionary entry, so each language orders the parts its own way. Named parts work too: tf('Age {a}.', { a }). */
export const tf = (s, ...a) => { const v = a.length === 1 && a[0] && typeof a[0] === 'object' ? a[0] : null; return String(t(s)).replace(/\{(\w+)\}/g, (m, k) => (v ? (v[k] ?? m) : (a[k - 1] ?? ''))); };
globalThis.tf = tf; globalThis.tr = t;
const T_ATTR = { placeholder: 1, 'aria-label': 1, title: 1, alt: 1, 'data-tip': 1 };
// v109.143: a saved address can never run script when clicked or loaded (javascript:, vbscript: or an HTML data: address)
const URL_ATTR = { href: 1, src: 1, action: 1, formaction: 1, poster: 1, 'xlink:href': 1 };
export const safeUrl = (v) => { const s = String(v).replace(/[\u0000-\u0020\u007f]+/g, '').toLowerCase(); return /^(javascript|vbscript):|^data:(?!image\/(png|jpe?g|gif|webp);|audio\/|video\/)/.test(s) ? '#' : v; };
export function h(tag, attrs = {}, ...kids) {
  const n = document.createElement(tag);
  for (let [k, v] of Object.entries(attrs || {})) {
    if (v === null || v === undefined || v === false) continue;
    if (T_ATTR[k] || k === 'text') v = t(v);
    if (k === 'class') n.className = v;
    else if (k === 'text') n.textContent = v;
    else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
    else if (k === 'value') n.value = v;
    else if (URL_ATTR[k]) n.setAttribute(k, safeUrl(v));
    else if (v === true) n.setAttribute(k, '');
    else n.setAttribute(k, v);
  }
  for (const k of kids.flat(Infinity)) if (k !== null && k !== undefined && k !== false) n.append(k.nodeType ? k : document.createTextNode(typeof k === 'string' ? t(k) : String(k)));
  return n;
}
export const clear = (n) => { while (n.firstChild) n.removeChild(n.firstChild); return n; };

const I = {
  refresh: ['M21 12a9 9 0 1 1-2.64-6.36', 'M21 3v6h-6'],
  share: ['M12 3v12', 'M8 7l4-4 4 4', 'M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7'], download: ['M12 3v12', 'M8 11l4 4 4-4', 'M5 19h14'],
  grid: ['r:3,3,7,7,1.5', 'r:14,3,7,7,1.5', 'r:14,14,7,7,1.5', 'r:3,14,7,7,1.5'],
  users: ['M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2', 'c:9,7,4', 'M22 21v-2a4 4 0 0 0-3-3.87', 'M16 3.13a4 4 0 0 1 0 7.75'],
  face: ['M8 3H5a2 2 0 0 0-2 2v3', 'M16 3h3a2 2 0 0 1 2 2v3', 'M8 21H5a2 2 0 0 1-2-2v-3', 'M16 21h3a2 2 0 0 0 2-2v-3', 'M9 9.5v1', 'M15 9.5v1', 'M12 9v4.5h-1', 'M9 16.5c1.8 1.3 4.2 1.3 6 0'],
  play: ['M7 4.5v15l12.5-7.5z'], pause: ['M7 4.5h3.5v15H7z', 'M13.5 4.5H17v15h-3.5z'], back: ['M15 5l-7 7 7 7'], fwd: ['M9 5l7 7-7 7'],
  mic: ['M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3z', 'M19 10v2a7 7 0 0 1-14 0v-2', 'M12 19v3'],
  phone: ['M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z'],
  volume: ['M11 5L6 9H2v6h4l5 4V5z', 'M15.5 8.5a5 5 0 0 1 0 7', 'M19 5a9 9 0 0 1 0 14'],
  megaphone: ['M3 11l18-5v12L3 14v-3z', 'M11.6 16.8a3 3 0 1 1-5.8-1.6'],
  spark: ['M12 3l1.9 5.6L19.5 10.5 13.9 12.4 12 18l-1.9-5.6L4.5 10.5l5.6-1.9z', 'M19 3v4', 'M21 5h-4', 'M5 17v3', 'M6.5 18.5h-3'],
  bell: ['M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9', 'M10.3 21a1.94 1.94 0 0 0 3.4 0'],
  sliders: ['M4 21v-7', 'M4 10V3', 'M12 21v-9', 'M12 8V3', 'M20 21v-5', 'M20 12V3', 'M1 14h6', 'M9 8h6', 'M17 16h6'],
  collapse: ['M11 17l-5-5 5-5', 'M18 17l-5-5 5-5'],
  menu: ['M3 12h18', 'M3 6h18', 'M3 18h18'],
  sun: ['c:12,12,4', 'M12 2v2', 'M12 20v2', 'M4.93 4.93l1.41 1.41', 'M17.66 17.66l1.41 1.41', 'M2 12h2', 'M20 12h2', 'M6.34 17.66l-1.41 1.41', 'M19.07 4.93l-1.41 1.41'],
  moon: ['M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9z'],
  logout: ['M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4', 'M16 17l5-5-5-5', 'M21 12H9'],
  search: ['c:11,11,8', 'M21 21l-4.3-4.3'],
  fingerprint: ['M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4', 'M14 13.12c0 2.38 0 6.38-1 8.88', 'M17.29 21.02c.12-.6.43-2.3.5-3.02', 'M2 12a10 10 0 0 1 18-6', 'M2 16h.01', 'M21.8 16c.2-2 .131-5.354 0-6', 'M5 19.5C5.5 18 6 15 6 12a6 6 0 0 1 .34-2', 'M8.65 22c.21-.66.45-1.32.57-2', 'M9 6.8a6 6 0 0 1 9 5.2v2'],
  up: ['M7 17L17 7', 'M7 7h10v10'], down: ['M7 7l10 10', 'M17 7v10H7'], flat: ['M5 12h14'],
  chevdown: ['M6 9l6 6 6-6'],
  eye: ['M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z', 'c:12,12,3'],
  check: ['M20 6L9 17l-5-5'], play: ['M6 4l14 8-14 8V4z'], chevright: ['M9 6l6 6-6 6'], x: ['M18 6L6 18', 'M6 6l12 12'], plus: ['M12 5v14', 'M5 12h14'],
  shield: ['M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z'],
  pin: ['M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z', 'c:12,10,3'],
  key: ['c:7.5,15.5,5.5', 'M21 2l-9.6 9.6', 'M15.5 7.5l3 3L22 7l-3-3'],
  user: ['M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2', 'c:12,7,4'],
  send: ['M22 2L11 13', 'M22 2l-7 20-4-9-9-4 20-7z'],
  inbox: ['M22 12h-6l-2 3h-4l-2-3H2', 'M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z'],
  globe: ['c:12,12,10', 'M2 12h20', 'M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z'],
  award: ['c:12,8,6', 'M15.5 12.9L17 22l-5-3-5 3 1.5-9.1'],
  chart: ['M3 3v18h18', 'M7 15l4-4 3 3 5-6'],
  camera: ['M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z', 'c:12,13,4'],
  cake: ['M20 21v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8', 'M4 16s.5-1 2-1 2.5 2 4 2 2.5-2 4-2 2.5 2 4 2 2-1 2-1', 'M2 21h20', 'M12 7v4', 'M12 3v1'],
  clock: ['c:12,12,10', 'M12 6v6l4 2'],
  tasks: ['M9 11l3 3L22 4', 'M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11'],
  calendar: ['r:3,4,18,18,2', 'M16 2v4', 'M8 2v4', 'M3 10h18'],
  tree: ['r:9,2,6,6,1', 'r:2,16,6,6,1', 'r:16,16,6,6,1', 'M12 8v4', 'M5 16v-2a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v2'],
  link: ['M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71', 'M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71'],
  book: ['M4 19.5A2.500 2.500 0 0 1 6.500 17H20', 'M6.500 2H20v20H6.500A2.500 2.500 0 0 1 4 19.500v-15A2.500 2.500 0 0 1 6.500 2z'],
  route: ['c:6,19,3', 'c:18,5,3', 'M9 19h8.500a3.500 3.500 0 0 0 0-7h-11a3.500 3.500 0 0 1 0-7H15'],
  edit: ['M12 20h9', 'M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z'],   // v109.54
  trash: ['M3 6h18', 'M8 6V4h8v2', 'M19 6l-1 14H6L5 6', 'M10 11v6', 'M14 11v6'],
  copy: ['r:9,9,12,12,2', 'M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1'],      // v109.123
  download: ['M12 3v12', 'M7 10l5 5 5-5', 'M5 21h14'],
};
const NS = 'http://www.w3.org/2000/svg';
export function icon(name, size = 20) {
  const s = document.createElementNS(NS, 'svg');
  s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', size); s.setAttribute('height', size);
  s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '1.75');
  s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round'); s.setAttribute('aria-hidden', 'true'); s.setAttribute('class', 'ico');
  for (const d of I[name] || I.grid) {
    let e;
    if (d.startsWith('c:')) { const [cx, cy, r] = d.slice(2).split(','); e = document.createElementNS(NS, 'circle'); e.setAttribute('cx', cx); e.setAttribute('cy', cy); e.setAttribute('r', r); }
    else if (d.startsWith('r:')) { const [x, y, w, ht, rx] = d.slice(2).split(','); e = document.createElementNS(NS, 'rect'); e.setAttribute('x', x); e.setAttribute('y', y); e.setAttribute('width', w); e.setAttribute('height', ht); e.setAttribute('rx', rx); }
    else { e = document.createElementNS(NS, 'path'); e.setAttribute('d', d); }
    s.append(e);
  }
  return s;
}
export function googleMark() {
  const d = h('span'); d.innerHTML = '<svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.6 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.2 5.5-4.7 7.2l7.6 5.9c4.4-4.1 7-10.1 7-17.6z"/><path fill="#FBBC05" d="M10.5 28.7c-.5-1.4-.8-3-.8-4.7s.3-3.3.8-4.7l-7.9-6.1C1 16.500 0 20.100 0 24s1 7.500 2.600 10.800l7.900-6.100z"/><path fill="#34A853" d="M24 48c6.300 0 11.700-2.100 15.600-5.700l-7.600-5.900c-2.100 1.400-4.800 2.300-8 2.300-6.300 0-11.600-4.100-13.500-9.800l-7.900 6.100C6.500 42.600 14.600 48 24 48z"/></svg>';
  return d.firstChild;
}
/* v109.47: online when WDOS saw her in the last five minutes (her app refreshes this every two minutes while it is open). */
export const isOnline = (p) => { const d = p && parse(p.last_seen_at); return !!d && Date.now() - d.getTime() < 5 * 60000; };
/** Her picture with a green dot when she is online and a grey one when she is not. */
export function avatarOn(p, size = 40) {
  const on = isOnline(p);
  return h('span', { class: 'av-on', style: `width:${size}px;height:${size}px`, title: on ? t('Online now') : (p.last_seen_at ? tf('Offline · seen {1}', agoIn(p.last_seen_at)) : t('Offline · not signed in yet')) },
    avatar(p, size), h('i', { class: 'av-dot ' + (on ? 'is-on' : 'is-off'), 'aria-label': on ? t('Online now') : t('Offline') }));
}
export function avatar(p, size = 40) {
  // v109.46: initials from first and last name, or from a full name where a page sends only that; never "?UNDEFINED"
  const parts = p.first_name || p.last_name ? [p.first_name, p.last_name] : String(p.name || '').trim().split(/\s+/);
  const ws = parts.map((x) => String(x || '').trim()).filter(Boolean);
  const initials = (ws.length ? (ws[0][0] + (ws.length > 1 ? ws[ws.length - 1][0] : '')) : '?').toUpperCase();
  if (p.has_photo && p.has_photo !== '0') {
    return h('img', { class: 'avatar', src: `/api/photo/${p.id}${p._v ? '?v=' + p._v : ''}`, alt: '', width: size, height: size, style: `width:${size}px;height:${size}px`, loading: 'lazy' });
  }
  return h('span', { class: 'avatar', style: `width:${size}px;height:${size}px;font-size:${Math.round(size * 0.36)}px`, 'aria-hidden': 'true', text: initials });
}
export const flag = (code) => code ? h('img', { class: 'flag', src: `/assets/flags/${String(code).toLowerCase()}.svg`, alt: '', loading: 'lazy' }) : null;
export const netTag = (n) => n ? h('span', { class: 'tag tag--' + n.toLowerCase(), text: n }) : null;
export const NETS = {
  WGMN: { name: 'WODDI Good Mother Network', short: 'WGMN', age: 'Ages 30 and above', line: 'Nurturing women. Shaping generations.', disc: '/assets/logos/wgmn-disc.png' },
  WNNN: { name: 'WODDI Nurture NextGen Network', short: 'WNNN', age: 'Ages 18 to 29', line: 'Becoming more. Becoming ready.', disc: '/assets/logos/wnnn-disc.png' },
};

/* time */
const parse = (s) => (s ? new Date(String(s).replace(' ', 'T') + 'Z') : null);
export const loc = () => (i18n.lang === 'en' ? undefined : i18n.lang === 'ar' ? 'ar-u-nu-latn' : i18n.lang);
globalThis.loc = loc;
export function ago(s) {
  const d = parse(s); if (!d) return t('Never');
  const m = Math.round((Date.now() - d) / 60000);
  if (m < 1) return t('Just now'); if (m < 60) return tf('{1} min ago', m);
  const hr = Math.round(m / 60); if (hr < 24) return hr === 1 ? tf('{1} hour ago', hr) : tf('{1} hours ago', hr);
  const dy = Math.round(hr / 24); if (dy < 7) return dy === 1 ? tf('{1} day ago', dy) : tf('{1} days ago', dy);
  return d.toLocaleDateString(loc(), { day: 'numeric', month: 'short', year: d.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' });
}
/** For use mid-sentence: 'seen 3 days ago', but dates keep their capitals. */
export const agoIn = (s) => { const d = parse(s); const x = ago(s); if (!d) return x; return Math.round(Math.round(Math.round((Date.now() - d) / 60000) / 60) / 24) < 7 ? (i18n.lang === 'en' ? x.toLowerCase() : x) : tf('on {1}', x); };
export const fmtDate = (s, o = { day: 'numeric', month: 'short', year: 'numeric' }) => { const d = parse(s && s.length === 10 ? s + ' 00:00:00' : s); return d ? d.toLocaleDateString(loc(), { timeZone: 'UTC', ...o }) : ''; };
export const fmt = (n) => Number(n || 0).toLocaleString();

/* toasts */
let tray;
export function toast(title, body = '', kind = 'info', onclick) {
  if (!tray) { tray = h('div', { class: 'toasts', role: 'status', 'aria-live': 'polite' }); document.body.append(tray); }
  const t = h('div', { class: 'toast toast--' + kind, onclick: () => { t.remove(); onclick && onclick(); } },
    icon(kind === 'ok' ? 'check' : kind === 'bad' ? 'x' : 'bell', 20), h('div', {}, h('b', { text: title }), body ? h('p', { text: body }) : null), h('span', { class: 'faint' }, icon('x', 16)));
  tray.append(t); setTimeout(() => t.remove(), kind === 'bad' ? 9000 : 6000);
}

/* empty states: one voice, always says what to do next */
export function empty(ic, title, text, action) {
  return h('div', { class: 'empty reveal' }, h('div', { class: 'empty__art' }, icon(ic, 28)), h('h3', { text: title }), h('p', { text }), action || null);
}
/* skeletons: the shape of what is coming, not a spinner */
export const sk = {
  kpi: () => h('div', { class: 'card kpi', 'aria-hidden': 'true' }, h('div', { class: 'sk sk--line', style: 'width:48%' }), h('div', { class: 'sk sk--num' }), h('div', { class: 'sk sk--line', style: 'width:70%' })),
  chart: (ht = 240) => h('div', { class: 'sk sk--chart', style: `height:${ht}px`, 'aria-hidden': 'true' }),
  rows: (n = 5) => h('div', { class: 'list', 'aria-hidden': 'true' }, Array.from({ length: n }, (_, i) => h('div', {}, h('div', { class: 'sk sk--dot' }), h('div', { class: 'grow', style: 'display:grid;gap:8px' }, h('div', { class: 'sk sk--line', style: `width:${62 - i * 6}%` }), h('div', { class: 'sk sk--line', style: `width:${38 - i * 3}%` }))))),
  bars: (n = 5) => h('div', { class: 'bars', 'aria-hidden': 'true' }, Array.from({ length: n }, (_, i) => h('div', { class: 'sk sk--line', style: `height:14px;width:${92 - i * 14}%` }))),
  table: (cols, n = 8) => Array.from({ length: n }, () => h('tr', { 'aria-hidden': 'true' }, Array.from({ length: cols }, (_, i) => h('td', {}, h('div', { class: 'sk sk--line', style: `width:${i === 0 ? 70 : 45 + (i * 13) % 40}%` }))))),
};
export function card(title, sub, body, right) {
  return h('section', { class: 'card' }, h('div', { class: 'card__head' }, h('div', { class: 'grow' }, h('h2', { text: title }), sub ? h('p', { text: sub }) : null), right || null), h('div', { class: 'card__body' }, body));
}
export const greeting = () => { const hr = new Date().getHours(); return t(hr < 12 ? 'Good morning' : hr < 17 ? 'Good afternoon' : 'Good evening'); };
export const theme = {
  get: () => document.documentElement.dataset.theme === 'light' ? 'light' : 'dark',
  set(t) { document.documentElement.dataset.theme = t; try { localStorage.setItem('wdos.theme', t); } catch { /* private mode */ } ambience.paint(); },
  toggle() { this.set(this.get() === 'light' ? 'dark' : 'light'); },
};
/* v109.40: ambiences, the mood of her workspace. Kept on this device. WODDI is the default and looks as before. */
export const AMBIENCES = [
  { k: 'woddi', name: 'WODDI', desc: 'Magenta and lime, as always', tint: '#D4006A', tint2: '#7CB518', light: '#FAF4F7', dark: '#130912' },
  { k: 'sunrise', name: 'Sunrise', desc: 'Warm coral and gold', tint: '#F26B3A', tint2: '#F2B13B', light: '#FFF6EF', dark: '#1A0F0B' },
  { k: 'garden', name: 'Garden', desc: 'Fresh greens', tint: '#7CB518', tint2: '#2E9E6B', light: '#F4F8EE', dark: '#0C130A' },
  { k: 'lavender', name: 'Lavender', desc: 'Calm violet', tint: '#8B5CF6', tint2: '#D4006A', light: '#F8F4FD', dark: '#120D1C' },
  { k: 'ocean', name: 'Ocean', desc: 'Cool teal', tint: '#0E9AA7', tint2: '#3F8FE0', light: '#F0F8F9', dark: '#081315' },
  { k: 'ankara', name: 'Ankara', desc: 'Rich earth and gold', tint: '#C77700', tint2: '#D4006A', light: '#FBF5EA', dark: '#170F07' },
];
export const ambience = {
  get: () => document.documentElement.dataset.ambience || 'woddi',
  set(k) { const d = document.documentElement; if (k && k !== 'woddi') d.dataset.ambience = k; else delete d.dataset.ambience; try { localStorage.setItem('wdos.ambience', k || 'woddi'); } catch { /* private mode */ } this.paint(); },
  motif: () => document.documentElement.dataset.motif !== 'off',
  setMotif(on) { const d = document.documentElement; if (on) delete d.dataset.motif; else d.dataset.motif = 'off'; try { localStorage.setItem('wdos.motif', on ? 'on' : 'off'); } catch { /* private mode */ } },
  paint() { const a = AMBIENCES.find((x) => x.k === this.get()) || AMBIENCES[0]; document.querySelector('meta[name=theme-color]')?.setAttribute('content', theme.get() === 'light' ? a.light : a.dark); window.dispatchEvent(new Event('wdos:theme')); },
};

/* An HQ inspiration message: picture on the right, words on the calm left side. The words are live text, never part of the picture. */
export const tonePhoto = (tone) => '/api/inspiration/photo?k=' + encodeURIComponent(`messages/${tone}.webp`);
/* The message card. The photograph is a royalty-free one HQ chose; when none is loaded the card stands on the brand colours.
 * The write-up opens in full on request, so a long message never crowds the dashboard. */
export function inspCard(c, full = false) {
  const birthday = c.kind === 'birthday'; const paras = String(c.body || '').split(/\n\s*\n|\r?\n/).map((x) => x.trim()).filter(Boolean);
  const body = paras.length ? h('div', { class: 'insp__body' + (full ? '' : ' is-clamped') }, paras.map((p) => h('p', { text: p }))) : null;
  const more = body && !full ? h('button', { class: 'insp__more', type: 'button', 'aria-expanded': 'false', onclick: () => { const open = body.classList.toggle('is-clamped') === false; more.setAttribute('aria-expanded', String(open)); more.textContent = t(open ? 'Show less' : 'Read the full message'); } }, 'Read the full message') : null;
  const img = c.image ? h('img', { src: c.image, alt: '', loading: 'lazy' }) : null; if (img) img.addEventListener('error', () => { img.remove(); card.classList.add('insp--plain'); });
  const card = h('section', { class: 'insp reveal' + (c.image ? '' : ' insp--plain'), 'aria-label': c.label }, img,
    h('div', { class: 'insp__text' }, h('div', { class: 'insp__label', text: c.label + (c.theme ? '. ' + c.theme : '') }),
      c.first_name ? h('div', { class: 'insp__dear', text: (birthday ? 'Happy birthday, ' : 'Dear ') + c.first_name + (birthday ? '.' : ',') }) : null,
      h('h2', { class: 'insp__head', text: c.headline }), c.key_thought ? h('p', { class: 'insp__thought', text: c.key_thought }) : null,
      body, more, c.reflection ? h('div', { class: 'insp__reflect' }, h('small', { text: 'Reflection' }), h('p', { text: c.reflection })) : null, h('div', { class: 'insp__sign', text: 'WODDI HQ' })));
  if (body && !full) requestAnimationFrame(() => { if (body.scrollHeight <= body.clientHeight + 4) { more.remove(); body.classList.remove('is-clamped'); } });
  return card;
}
export const TONES = [['celebration', 'Celebration'], ['gratitude', 'Gratitude'], ['courage', 'Courage'], ['calm', 'Calm'], ['growth', 'Growth'], ['purpose', 'Purpose']];

/* A document read inside WDOS. The text is fetched and placed in our own scroller, so we know when the reader reached the end. */
export function docReader(url, onEnd, title, sections) {
  const page = h('article', { class: 'doc' }, h('p', { class: 'muted', text: 'Opening the document…' }));
  const scroller = h('div', { class: 'doc__scroll', tabindex: '0' }, page); let told = false;
  const seen = () => { if (!told && scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 48) { told = true; onEnd && onEnd(); } };
  scroller.addEventListener('scroll', seen);
  fetch(url, { cache: 'no-cache' }).then((r) => { if (!r.ok) throw new Error(String(r.status)); return r.text(); }).then((html) => {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    doc.querySelectorAll('script, style, iframe, object, embed, link').forEach((x) => x.remove());
    let nodes = Array.from((doc.body && doc.body.childNodes.length ? doc.body : doc.documentElement).childNodes);
    if (sections && sections.length) { const want = sections.map((x) => String(x).trim().toLowerCase()); const keep = []; let on = false;   // only the sections named for this day
      for (const n of nodes) { if (n.nodeType === 1 && n.tagName === 'H2') { const tx = n.textContent.trim().toLowerCase(); on = want.some((w) => tx === w || tx.startsWith(w) || w.startsWith(tx)); } if (on) keep.push(n); }
      if (keep.length) nodes = keep; }
    page.replaceChildren(...nodes); setTimeout(seen, 60);
    // v109.118: the end is also reached when she scrolls the whole screen rather than the box, or the box does not scroll on her phone
    const mark = h('div', { 'aria-hidden': 'true', style: 'height:1px' }); page.append(mark);
    if ('IntersectionObserver' in window) { const io = new IntersectionObserver((es) => { if (es.some((e) => e.isIntersecting) && !told) { told = true; io.disconnect(); onEnd && onEnd(); } }); io.observe(mark); }
  }).catch(() => { page.replaceChildren(h('p', { text: 'This document could not be opened here. Open it in a new tab to read it, then continue.' })); told = true; onEnd && onEnd(); });
  return h('div', { class: 'docwrap' }, h('div', { class: 'doc__bar' }, h('b', { text: title || 'Read this document' }), h('a', { class: 'btn btn--ghost btn--s', href: url, target: '_blank', rel: 'noopener', text: 'Open in a new tab' })), scroller);
}
export const input = (attrs) => h('input', { class: 'input', ...attrs });
export const field = (label, node, hint) => h('label', { class: 'field' }, h('span', { text: label }), node, hint ? h('small', { text: hint }) : null);
/* v109.54: one way to change and to delete things everywhere on the HQ dashboard.
 * editForm: a small form filled with the current values; save(values) returns a promise, and its error is shown in the form.
 * delButton: pressed once it asks "Press again to delete"; the second press within five seconds deletes. */
export function editForm(title, fields, save, cancel) {
  const els = {}; const err = h('p', { class: 'err', role: 'alert' });
  const rows = fields.map((f) => {
    const n = f.type === 'textarea' ? h('textarea', { class: 'input', rows: f.rows || 4, maxlength: f.max || 4000 }) : f.type === 'select' ? h('select', { class: 'input' }, (f.options || []).map(([v, l]) => h('option', { value: v, text: t(l) })))
      : input({ type: f.type || 'text', maxlength: f.max || 190 });
    n.value = f.value ?? ''; els[f.k] = n; return field(t(f.label), n, f.hint ? t(f.hint) : null);
  });
  const ok = h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { err.textContent = ''; ok.disabled = true;
    try { await save(Object.fromEntries(Object.entries(els).map(([k, n]) => [k, n.value]))); } catch (e) { err.textContent = e.message; ok.disabled = false; } } }, t('Save changes'));
  return h('div', { class: 'panel', style: 'display:grid;gap:12px' }, h('b', { text: t(title) }), ...rows, err,
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, ok, cancel ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: cancel }, t('Cancel')) : null));
}
export function delButton(label, fn, cls = 'btn btn--ghost btn--s') {
  let armed = false, tm = 0;
  const b = h('button', { class: cls, type: 'button', style: 'color:var(--bad, #c0262d)', onclick: async () => {
    if (!armed) { armed = true; b.textContent = t('Press again to delete'); tm = setTimeout(() => { armed = false; b.textContent = t(label); }, 5000); return; }
    clearTimeout(tm); b.disabled = true; try { await fn(); } catch (e) { toast(t('Not deleted'), e.message, 'bad'); b.disabled = false; armed = false; b.textContent = t(label); } } }, t(label));
  return b;
}
export const tabs = (list, current, base) => h('div', { class: 'seg rtabs', role: 'tablist' }, list.map(([k, l]) => h('a', { role: 'tab', class: 'seg__a', 'aria-pressed': String(k === current), href: base + (k ? '/' + k : ''), text: l })));
export function langPicker(onPick) {
  const s = h('select', { class: 'input langpick', 'aria-label': 'Language' }, Object.entries(LANGS).map(([v, l]) => { const o = document.createElement('option'); o.value = v; o.textContent = l; return o; }));
  s.value = i18n.lang; s.addEventListener('change', () => onPick(s.value)); return s;
}
/* Language pills for the public pages. Languages still being prepared are listed but cannot be chosen yet. */
export const LANGS_SOON = ['Afrikaans', 'Amharic', 'Bambara', 'Chichewa', 'Fulfulde', 'Kinyarwanda', 'Kirundi', 'Lingala', 'Luganda', 'Malagasy', 'Oromo', 'Sesotho', 'Setswana', 'Shona', 'Somali', 'Tigrinya', 'Twi', 'Wolof', 'Xhosa', 'Zulu'];
export function langPills(onPick) {
  const order = Object.keys(LANGS);
  /* The handoff asks for a dropdown, first on the screen, in alphabetical order with each language's own name.
   * Languages still being prepared are listed under it and cannot be chosen yet. */
  const sel = h('select', { class: 'input langpick lpick', id: 'lang-first', 'aria-label': 'Language' }, order.map((code) => { const o = document.createElement('option'); o.value = code; o.lang = code; o.textContent = LANGS[code]; return o; }));
  const soon = document.createElement('optgroup'); soon.label = t('Other African Languages') + ' · ' + t('Being prepared'); LANGS_SOON.forEach((l) => { const o = document.createElement('option'); o.disabled = true; o.textContent = l; soon.append(o); }); sel.append(soon);
  sel.value = i18n.lang; sel.addEventListener('change', () => onPick(sel.value));
  return h('nav', { class: 'lpills', 'aria-label': 'Language' }, h('label', { class: 'lpick__wrap', for: 'lang-first' }, icon('globe', 20), h('span', { class: 'sr', text: 'Language' }), sel));
}
/* Text with any web address in it turned into a link that can be tapped. */
export function linkify(text) {
  const out = []; const re = /((?:https?:\/\/|www\.)[^\s<]+[^\s<.,;:!?)\]'"])/gi; let last = 0, m; const str = String(text || '');
  while ((m = re.exec(str))) { if (m.index > last) out.push(document.createTextNode(str.slice(last, m.index))); const a = document.createElement('a'); a.href = /^www\./i.test(m[1]) ? 'https://' + m[1] : m[1]; a.target = '_blank'; a.rel = 'noopener'; a.textContent = m[1]; a.className = 'tlink'; out.push(a); last = m.index + m[1].length; }
  if (last < str.length) out.push(document.createTextNode(str.slice(last)));
  return out;
}

/* Listen: the device reads the words aloud in the chosen language. It is optional help, uses no mobile data, and is the
 * device's own voice, not a recorded WODDI voice. Where a device has no voice, the button is not shown. */
const VOICE = { ar: 'ar-SA', en: 'en-GB', fr: 'fr-FR', ha: 'ha-NG', ig: 'ig-NG', pt: 'pt-PT', sw: 'sw-KE', yo: 'yo-NG' };
/* Listening. A language the phone has no voice for is never read out in the wrong language: she is told, and the words stay on the screen. */
const SAY_WDOS = { en: 'W Doss', fr: 'W Dosse', pt: 'W Dós', sw: 'Dablyu Dos', ar: 'دبليو دوس', ha: 'Dablyu Dos', yo: 'Dabulu Dọọsi', ig: 'Dabliu Dos' };
/* v109.75: the clearest voice the device has for the language: the exact locale first, a voice on the device before one fetched
 * over the network (network voices fall silent on a weak connection), then a natural or Google voice. undefined while voices load. */
const voiceFor = (lang) => { const vs = speechSynthesis.getVoices(); if (!vs.length) return undefined; const want = (VOICE[lang] || lang).toLowerCase();
  const mine = vs.filter((v) => (v.lang || '').toLowerCase().replace('_', '-').startsWith(lang)); if (!mine.length) return null;
  const score = (v) => ((v.lang || '').toLowerCase().replace('_', '-') === want ? 3 : 0) + (v.localService ? 5 : 0) + (/natural|neural/i.test(v.name) ? 2 : 0) + (/google/i.test(v.name) ? 1 : 0);
  return mine.sort((a, b) => score(b) - score(a))[0]; };
if (typeof speechSynthesis !== 'undefined') { try { speechSynthesis.getVoices(); speechSynthesis.addEventListener('voiceschanged', () => speechSynthesis.getVoices()); } catch { /* none */ } }
/** Read text aloud, sentence by sentence (one long utterance stops halfway in Chrome), after the engine has settled from any cancel
 *  (an utterance spoken in the same moment as a cancel can be dropped). If the device has not started within four seconds she is told
 *  to check her sound, so silence is never a mystery. Returns false when there is no voice for the language. */
let sayTimer = null, sayKeep = null, sayGen = 0, sayAudio = null;
/* v109.78: which speaker WDOS talks through. Some computers send all sound to a virtual device by default (screen recorders,
 * live-translation tools such as tranScreen or Palabra), so nothing reaches the person's ears. WDOS then picks the real speakers or
 * headphones, and the person can choose a speaker in Ask WDOS. The choice is kept on this device only. */
const VIRTUAL_OUT = /tranScreen|Palabra|VB-?Audio|CABLE|Virtual|Voicemeeter|BlackHole|Soundflower|Loopback|Krisp|NVIDIA Broadcast|Steam Streaming|Zoom|Teams|OBS/i;
export async function speakerList() {
  try { const d = await navigator.mediaDevices.enumerateDevices(); return d.filter((x) => x.kind === 'audiooutput' && x.deviceId !== 'communications'); } catch { return []; }
}
export function speakerChoice(id) { try { if (id === undefined) return localStorage.getItem('wdos.speaker') || ''; localStorage.setItem('wdos.speaker', id); } catch { /* private mode */ } return id || ''; }
async function pickSink() {
  if (!('setSinkId' in HTMLMediaElement.prototype)) return '';
  const outs = await speakerList(); if (!outs.length) return '';
  const chosen = speakerChoice(); if (chosen && outs.some((o) => o.deviceId === chosen)) return chosen;
  const def = outs.find((o) => o.deviceId === 'default'); if (!def || !def.label || !VIRTUAL_OUT.test(def.label)) return '';
  const real = outs.find((o) => o.deviceId !== 'default' && o.label && !VIRTUAL_OUT.test(o.label)); return real ? real.deviceId : '';
}
/** v109.77: read aloud with WODDI's own voice first (an MP3 from the WDOS voice service, played like any sound, so it works even where
 *  the device has no working voice), in parts that play one after the other, the next one fetched while the current one plays.
 *  Where the service cannot speak the language, the device's own voice reads it. */
export function sayAloud(text, lang = i18n.lang, onEnd = () => {}) {
  stopSay(); const gen = ++sayGen;
  const clean = String(text).replace(/[•#*_]/g, ' ').replace(/\s+/g, ' ').trim(); if (!clean) return false;
  const parts = []; let cur = '';
  (clean.match(/[^.!?؟]+[.!?؟]*/g) || [clean]).forEach((p) => { p = p.trim(); if ((cur + ' ' + p).length > 600 && cur) { parts.push(cur); cur = p; } else cur = (cur ? cur + ' ' : '') + p; }); if (cur) parts.push(cur);
  const fetchPart = (i) => fetch('/api/tts', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WDOS': '1' }, body: JSON.stringify({ text: parts[i], lang }) }).then((r) => r.ok ? r.json() : null).then((d) => (d && d.audio) || null).catch(() => null);
  let next = fetchPart(0);
  (async () => {
    for (let i = 0; i < parts.length; i++) {
      const src = await next; if (gen !== sayGen) return;
      if (!src) { if (i === 0) { deviceSay(clean, lang, onEnd, gen); return; } break; }      // no voice service for this language: the device reads it
      if (i + 1 < parts.length) next = fetchPart(i + 1);
      const sink = await pickSink(); if (gen !== sayGen) return;
      const ok = await new Promise(async (res) => { sayAudio = new Audio(src); sayAudio.onended = () => res(true); sayAudio.onerror = () => res(false); if (sink) { try { await sayAudio.setSinkId(sink); } catch { /* the default speaker plays it */ } }
        sayAudio.play().then(() => {}).catch(() => { toast(t('Your device did not play the sound'), t('Check that the sound is on, the volume is up and this tab is not muted.'), 'bad'); res(false); }); });
      if (!ok || gen !== sayGen) break;
    }
    if (gen === sayGen) { sayAudio = null; onEnd(); }
  })();
  return true;
}
function stopSay() { sayGen++; clearTimeout(sayTimer); clearInterval(sayKeep); if (sayAudio) { try { sayAudio.pause(); } catch { /* none */ } sayAudio = null; } try { speechSynthesis.cancel(); } catch { /* none */ } }
export { stopSay };
/** The device's own voice: sentence by sentence (one long utterance stops halfway in Chrome), kept going, and a clear message if it stays silent. */
function deviceSay(clean, lang, onEnd, gen) {
  if (!('speechSynthesis' in window) || typeof SpeechSynthesisUtterance === 'undefined') { toast(t('This device cannot read aloud'), t('The words are on the screen.')); onEnd(); return; }
  const v = voiceFor(lang); if (v === null && lang !== 'en') { toast(t('This phone has no voice for') + ' ' + LANGS[lang], t('The words are on the screen.')); onEnd(); return; }
  const said = clean.replace(/\bWDOS\b/g, SAY_WDOS[lang] || 'W Doss');
  const parts = []; (said.match(/[^.!?؟]+[.!?؟]*/g) || [said]).forEach((p) => { p = p.trim(); while (p.length > 220) { const i = p.lastIndexOf(' ', 220) > 80 ? p.lastIndexOf(' ', 220) : 220; parts.push(p.slice(0, i)); p = p.slice(i).trim(); } if (p) parts.push(p); });
  let started = false;
  sayTimer = setTimeout(() => { if (gen !== sayGen) return;
    parts.forEach((p, i) => { const u = new SpeechSynthesisUtterance(p); if (v) { u.voice = v; u.lang = v.lang; } else u.lang = VOICE[lang] || 'en-GB'; u.rate = 0.95; u.volume = 1;
      u.onstart = () => { started = true; };
      if (i === parts.length - 1) { u.onend = () => { clearInterval(sayKeep); onEnd(); }; u.onerror = () => { clearInterval(sayKeep); onEnd(); }; }
      speechSynthesis.speak(u); });
    sayKeep = setInterval(() => { if (!speechSynthesis.speaking) { clearInterval(sayKeep); return; } try { speechSynthesis.resume(); } catch { /* none */ } }, 5000);
    setTimeout(() => { if (gen === sayGen && !started && !speechSynthesis.speaking) { toast(t('Your device did not start reading aloud'), t('Check that the sound is on, the volume is up and this tab is not muted, then press Listen again.'), 'bad'); onEnd(); } }, 4000);
  }, 150);
}
let guideAudio = null;
const stopAllListening = () => { stopSay(); if (guideAudio) { guideAudio.pause(); guideAudio = null; }
  document.querySelectorAll('.listen[aria-pressed="true"]').forEach((x) => { x.setAttribute('aria-pressed', 'false'); x.lastChild.textContent = t(x.dataset.label || 'Listen'); }); };
function speak(b, raw, stop) {
  if (!('speechSynthesis' in window) || typeof SpeechSynthesisUtterance === 'undefined') { toast('This phone cannot read aloud', 'The words are on the screen.'); return false; }
  // the system's name is said "W-DOS" (the letter W, then DOS as one word), not spelled out letter by letter
  const text = (Array.isArray(raw) ? raw : [raw]).filter(Boolean).map((x) => t(String(x))).join('. ').replace(/\bWDOS\b/g, SAY_WDOS[i18n.lang] || 'W Doss');
  return sayAloud(text, i18n.lang, stop);
}
export function listenBtn(getText, label = 'Listen') {
  const b = h('button', { class: 'btn btn--quiet btn--s listen', type: 'button', 'aria-pressed': 'false', 'data-label': label }, icon('volume', 18), h('span', { text: label }));
  const stop = () => { b.setAttribute('aria-pressed', 'false'); b.lastChild.textContent = t(label); };
  b.addEventListener('click', () => {
    const on = b.getAttribute('aria-pressed') === 'true'; stopAllListening(); if (on) return;
    if (speak(b, typeof getText === 'function' ? getText() : getText, stop)) { b.setAttribute('aria-pressed', 'true'); b.lastChild.textContent = t('Stop'); }
  });
  return b;
}
/* The step-by-step guide to joining, spoken. English, French and Portuguese play a recorded synthetic voice that ships with WDOS,
 * so they sound the same on every phone. Arabic and Swahili use the phone's own voice where it has one. */
export const GUIDE = [
  'Welcome to the WODDI Digital Operating System. First, choose your language from the list. You can change it at any time. Then press Continue.',
  'Now choose your network. The WODDI Good Mother Network is for women aged thirty and above. The WODDI Nurture NextGen Network is for women aged eighteen to twenty-nine. Touch the network that matches your age, then press Continue.',
  'Type your first name and your surname. Choose your date of birth. Then type your phone number. If you have an email address, type it too. If you have no email, you sign in with your phone number. Then press Continue.',
  'Choose your country, then your state or region, then your local government area or district. Then choose your community cluster, which is your ward, and your chapter. If your chapter is not listed, WDOS places you in one near you. Then press Continue.',
  'Read the short agreement and tick the box to agree. Tell WODDI if you would like to volunteer. Then choose a PIN or password of at least six letters or numbers. Choose one you will remember. No code is sent to your phone. Then press Create my account.',
  'Your membership is created at once, and you receive your membership number. Your seven-day journey opens. Do one small step each day. If you miss a day, nothing is lost.',
  'If you forget your PIN, choose Forgot password on the sign-in page, or open Help. No woman is left out.',
];
export const GUIDE_AUDIO = ['ar', 'en', 'fr', 'pt', 'sw'];          // a recorded synthetic voice exists for these
export const GUIDE_VIDEO = ['ar', 'en', 'fr', 'ha', 'ig', 'pt', 'sw', 'yo'];      // Hausa, Igbo and Yoruba have captions and no voice yet
/* Which steps a person has recorded, per language. Asked once per visit. A person's recording always comes before a synthetic voice. */
export const GUIDE_INTRO = 'This guide shows you how to join the WODDI Digital Operating System, step by step.';
let recordedP = null;
export const guideRecorded = (fresh = false) => { if (fresh || !recordedP) recordedP = fetch('/api/public/guide-audio', { headers: { 'X-WDOS': '1' } }).then((r) => r.json()).then((d) => d.recorded || {}).catch(() => ({})); return recordedP; };
export function guideBtn(getStep, label = 'Listen') {
  const b = h('button', { class: 'btn btn--quiet btn--s listen', type: 'button', 'aria-pressed': 'false', 'data-label': label }, icon('volume', 18), h('span', { text: label }));
  const stop = () => { b.setAttribute('aria-pressed', 'false'); b.lastChild.textContent = t(label); };
  guideRecorded();
  b.addEventListener('click', async () => {
    const on = b.getAttribute('aria-pressed') === 'true'; stopAllListening(); if (on) return;
    const n = typeof getStep === 'function' ? getStep() : getStep; const started = () => { b.setAttribute('aria-pressed', 'true'); b.lastChild.textContent = t('Stop'); };
    const lang = i18n.lang; const rec = (await guideRecorded())[lang] || {}; const fallback = () => { guideAudio = null; if (speak(b, GUIDE[n], stop)) started(); else stop(); };
    const src = rec[n + 1] ? `/api/public/guide-audio/${lang}/${n + 1}?v=${rec[n + 1]}` : GUIDE_AUDIO.includes(lang) ? `/assets/audio/guide/${lang}-${n + 1}.mp3` : '';
    if (!src) {
      // no person has recorded this language yet and there is no synthetic voice for it: use the phone's own voice if it has one, otherwise say so plainly
      if (voiceFor(lang)) { fallback(); return; }
      toast(LANGS[lang] + ': ' + t('the voice has not been recorded yet'), 'The words are on the screen.'); return;
    }
    const a = new Audio(src); guideAudio = a; a.onended = stop; a.onerror = fallback; a.play().then(started).catch(fallback);
  });
  return b;
}
export { stopAllListening };
/* A capacity meter: members against the chapter's capacity, with the minimum marked. */
export function meter(n, cap, min) {
  const pct = Math.max(0, Math.min(100, Math.round((n / Math.max(1, cap)) * 100)));
  return h('div', { class: 'meter' + (n >= cap ? ' is-full' : n >= min ? ' is-ok' : ''), role: 'img', 'aria-label': tf('{1} of {2} members', n, cap) }, h('span', { style: `width:${pct}%` }), min && min < cap ? h('i', { style: `inset-inline-start:${Math.round((min / cap) * 100)}%` }) : null);
}
export const CH_TAG = { developing: '', eligible: 'tag--wgmn', active: 'tag--wnnn', full: 'tag--bad', merged: '', closed: '' };

/* The WDOS notification sound. One short chime, at a steady volume, when something new arrives while the app is open.
 * v109.44 (Azeez, 21 Nov 2026: "the notification tone doesn't play on mobile, only on PC"): phones only let a page make sound
 * after a touch, and only from a player that the touch itself started. So the first touch anywhere in WDOS quietly starts
 * (and stops) both the sound player and a Web Audio player with the tone already decoded; later chimes then play on phones too.
 * Web Audio is tried first because iPhones keep it unlocked more reliably than an <audio> element. */
const TONE = '/assets/audio/wdos-notify.mp3';
let chimeEl = null, chimeAt = 0, actx = null, abuf = null, unlocked = false;
export const soundOn = () => { try { return localStorage.getItem('wdos.sound') !== 'off'; } catch { return true; } };
function unlockSound() {
  if (unlocked) return; unlocked = true;
  try {
    const AC = window.AudioContext || window.webkitAudioContext;
    if (AC && !actx) {
      actx = new AC();
      const s = actx.createBufferSource(); s.buffer = actx.createBuffer(1, 1, 22050); s.connect(actx.destination); s.start(0);   // a silent tick inside the touch
      fetch(TONE).then((r) => r.arrayBuffer()).then((b) => new Promise((ok, no) => actx.decodeAudioData(b, ok, no))).then((d) => { abuf = d; }).catch(() => {});
    }
    if (actx && actx.state === 'suspended') actx.resume().catch(() => {});
  } catch { actx = null; }
  try {
    chimeEl = chimeEl || new Audio(TONE); chimeEl.preload = 'auto'; chimeEl.muted = true;
    const p = chimeEl.play(); if (p) p.then(() => { chimeEl.pause(); chimeEl.currentTime = 0; chimeEl.muted = false; }).catch(() => { chimeEl.muted = false; });
  } catch { /* no audio element here */ }
}
['pointerdown', 'touchend', 'keydown', 'click'].forEach((e) => window.addEventListener(e, unlockSound, { capture: true, passive: true }));
export function chime(force = false) {
  if (!force && (!soundOn() || Date.now() - chimeAt < 4000)) return; chimeAt = Date.now();
  try {
    if (actx && abuf) {
      if (actx.state === 'suspended') actx.resume().catch(() => {});
      const s = actx.createBufferSource(), g = actx.createGain(); g.gain.value = 0.9; s.buffer = abuf; s.connect(g); g.connect(actx.destination); s.start(0); return;
    }
  } catch { /* fall back to the audio element */ }
  try { chimeEl = chimeEl || new Audio(TONE); chimeEl.muted = false; chimeEl.volume = 0.9; chimeEl.currentTime = 0; chimeEl.play().catch(() => { /* before her first touch the phone keeps quiet */ }); } catch { /* no audio on this device */ }
  try { if (navigator.vibrate && /Android/i.test(navigator.userAgent)) navigator.vibrate([120, 80, 160]); } catch { /* */ }
}

/* A short list of choices as large touch rows (radio buttons), for questions where a drop-down would cut the words short on a phone.
   The returned element has .value like a select, and tells onchange when the choice moves. */
export function choices(id, question, options, onchange) {
  const box = h('div', { class: 'choices', id, role: 'radiogroup', 'aria-labelledby': id + '-q' }, h('span', { class: 'choices__q', id: id + '-q', text: question }),
    options.filter(Boolean).map(([v, label], i) => h('label', { class: 'choice' }, h('input', { type: 'radio', name: id, value: v, id: `${id}-${i}`, onchange: () => onchange && onchange(box.value) }), h('span', { text: label }))));
  Object.defineProperty(box, 'value', { get: () => box.querySelector('input:checked')?.value ?? '', set: (v) => { box.querySelectorAll('input').forEach((r) => { r.checked = r.value === String(v ?? ''); }); } });
  box.focus = () => (box.querySelector('input:checked') || box.querySelector('input'))?.focus();
  return box;
}

/* A message line whose text is always said in the chosen language, even when the words come from the server.
   Use on the element once; after that, el.textContent = 'English sentence' shows its translation. */
export function said(el) {
  const d = Object.getOwnPropertyDescriptor(Node.prototype, 'textContent');
  Object.defineProperty(el, 'textContent', { get() { return d.get.call(this); }, set(v) { d.set.call(this, v ? t(String(v)) : ''); } });
  return el;
}

/* v109.5: the leadership roles of the WGMN & WNNN Volunteer Leadership Framework, grouped by level, top to bottom.
 * WGMN titles say Coordinator, WNNN titles say Lead; both networks have a Country Representative and a Deputy. */
const ROLE_LEVELS = [['country', 'Country'], ['state_region', 'State / Region'], ['lga', 'LGA / District'], ['community_cluster', 'Ward / Community / Cluster'], ['chapter', 'Chapter']];
/* v109.138: every role is offered. Campus Ambassador is an institution outreach role, not a place in the hierarchy, so it has its own
 * group; the City roles are the diaspora's equivalent of the LGA or district roles and say so. */
const ROLE_OUTREACH = ['campus_ambassador'];
const ROLE_DIASPORA = ['city_coordinator', 'assistant_city_coordinator'];
export function roleOptions(roles, network) {
  const name = (p) => (network === 'WNNN' ? p.title_wnnn : p.title_wgmn) + (ROLE_DIASPORA.includes(p.code) ? ' (' + t('diaspora') + ')' : '');
  const groups = ROLE_LEVELS.map(([lv, label]) => [label, roles.filter((p) => p.level === lv && !ROLE_OUTREACH.includes(p.code))]).concat([['Institution outreach', roles.filter((p) => ROLE_OUTREACH.includes(p.code))]]);
  return groups.map(([label, rs]) => rs.length ? h('optgroup', { label: t(label) }, ...rs.map((p) => h('option', { value: p.code, text: name(p) }))) : null).filter(Boolean);
}

