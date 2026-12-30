/* v109.121: WDOS Live pages inside WDOS.
 *   #/live            everyone: her meetings (countdown, Join, minutes). HQ: also Schedule, Start now, and the HQ staff list.
 *   #/live/new        HQ: schedule a video meeting or voice call (who is invited, flier, guests, options), checking for clashes
 *   #/live/ID         the meeting: details, Join; for HQ the link and passcode, attendance against the invitation list,
 *                     the minutes (correct and send again, or have the AI write them again), the chat
 *   #/live/ID/edit    HQ: change or cancel a meeting that has not started */
import { h, t, tf, toast, empty, sk, icon, fmt } from '../ui.js';
import { api } from '../api.js';
import { app, go } from '../app.js';
import { liveCss } from '../live/room.js';

const when = (iso) => new Date(iso).toLocaleString([], { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
const zone = () => { try { return Intl.DateTimeFormat().resolvedOptions().timeZone; } catch { return ''; } };
export function countdownText(m) {
  const s = Math.round((new Date(m.starts_at) - Date.now()) / 1000);
  if (m.status === 'live' || (s <= 0 && new Date(m.ends_at) > Date.now())) return null;
  const d = Math.floor(s / 86400), hh = Math.floor(s / 3600) % 24, mm = Math.floor(s / 60) % 60, ss = s % 60;
  return d ? tf('{1}d {2}h {3}m', d, hh, mm) : hh ? tf('{1}h {2}m {3}s', hh, mm, ss) : tf('{1}m {2}s', mm, ss);
}
export const canJoin = (m) => m.status === 'live' || (m.status === 'scheduled' && Date.now() >= new Date(m.starts_at) - 30 * 60000 && Date.now() < new Date(m.ends_at).getTime() + 3600000);
export function liveRow(m, opts = {}) {
  const cd = h('span', { class: 'lvc__time' }), tag = h('span');
  const paint = () => { const c = countdownText(m); if (m.status === 'live' || (!c && canJoin(m))) { tag.className = 'lvc__live'; tag.textContent = t('Live now'); cd.textContent = ''; } else if (c) { tag.textContent = ''; cd.textContent = tf('Starts in {1}', c); } else { cd.textContent = ''; } joinB.hidden = !canJoin(m); };
  const joinB = h('a', { class: 'btn', href: m.join_url, hidden: true }, icon(m.kind === 'voice' ? 'phone' : 'camera', 16), ' ', t('Join'));
  const el = h('div', { class: 'lvc' }, m.flier ? h('img', { class: 'lvc__img', src: m.flier, alt: t('Meeting flier'), loading: 'lazy' }) : h('div', { class: 'lvc__ico' }, icon(m.kind === 'voice' ? 'phone' : 'camera', 34)),
    h('div', { class: 'grow', style: 'min-width:200px' }, h('a', { href: '#/live/' + m.id, style: 'color:inherit;text-decoration:none' }, h('b', { text: m.title })),
      h('small', { style: 'display:block', text: t(m.kind === 'voice' ? 'Voice call' : 'Video meeting') + ' · ' + when(m.starts_at) + (opts.hq ? ' · ' + m.audience_label : '') }),
      h('div', { style: 'margin-top:4px;display:flex;gap:10px;align-items:center;flex-wrap:wrap' }, tag, cd, m.minutes_status === 'ready' ? h('a', { class: 'tag tag--wnnn', href: '#/live/' + m.id }, t('Minutes ready')) : null,
        opts.hq && m.attended !== undefined && m.status !== 'scheduled' ? h('span', { class: 'tag', text: tf('{1} attended', m.attended) }) : null)),
    joinB);
  paint(); const tm = setInterval(() => { if (!document.body.contains(el)) clearInterval(tm); else paint(); }, 1000);
  return el;
}

export async function render(root, params) {
  liveCss();
  const seg = (location.hash.split('?')[0].replace(/^#\/live\/?/, '')).split('/').filter(Boolean);
  if (seg[0] === 'new') return form(root, null);
  if (seg[0] && seg[1] === 'edit') return form(root, Number(seg[0]));
  if (seg[0]) return detail(root, Number(seg[0]));
  return list(root, params);
}

async function list(root) {
  const hq = app.user.is_hq; const tab = new URLSearchParams(location.hash.split('?')[1] || '').get('tab') || 'upcoming';
  const body = h('div', {}, sk.rows(3));
  const head = h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('h1', { class: 'display', text: t('WDOS Live meetings') }),
    h('p', { text: t('Video meetings and voice calls inside WDOS. Join from here or from your dashboard when the room opens, 30 minutes before the start.') })),
    hq ? h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn', href: '#/live/new' }, icon('plus', 16), ' ', t('Schedule a meeting')), h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => startNow() }, icon('camera', 16), ' ', t('Start a meeting now'))) : null);
  root.append(head, hq ? h('div', { class: 'seg rtabs', role: 'tablist', style: 'margin-bottom:14px' }, [['upcoming', 'Upcoming'], ['past', 'Past'], ['hq', 'HQ staff only']].map(([k, l]) => h('a', { role: 'tab', class: 'seg__a', 'aria-pressed': String(k === tab), href: '#/live?tab=' + k }, t(l)))) : null, body);
  try {
    if (hq) {
      const r = await api('/hq/live?tab=' + tab);
      if (!r.relay) body.before(h('div', { class: 'card nudge', style: 'margin-bottom:14px' }, h('div', { class: 'card__body', text: t('WDOS Live needs the Cloudflare call relay, which is not set up. WODDI HQ can set it up.') })));
      body.replaceChildren(r.meetings.length ? h('div', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:18px' }, r.meetings.map((m) => liveRow(m, { hq: true }))))
        : h('div', { class: 'card' }, empty('calendar', t(tab === 'past' ? 'No past meetings yet' : 'No meetings scheduled'), t('Schedule one for WGMN leaders, WNNN leaders, envoys, HQ staff or guests.'))));
    } else {
      const r = await api('/live/mine'); const list_ = tab === 'past' ? r.past : r.upcoming;
      root.insertBefore(h('div', { class: 'seg rtabs', role: 'tablist', style: 'margin-bottom:14px' }, [['upcoming', 'Upcoming'], ['past', 'Past']].map(([k, l]) => h('a', { role: 'tab', class: 'seg__a', 'aria-pressed': String(k === tab), href: '#/live?tab=' + k }, t(l)))), body);
      body.replaceChildren(list_.length ? h('div', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:18px' }, list_.map((m) => liveRow(m))))
        : h('div', { class: 'card' }, empty('calendar', t(tab === 'past' ? 'No past meetings yet' : 'No meeting coming up'), t('When WODDI HQ invites you to a meeting, it shows here and on your dashboard with a countdown.'))));
    }
  } catch (e) { body.replaceChildren(h('div', { class: 'card' }, empty('x', t('This page did not load'), e.message))); }
}

async function startNow() {
  const aud = await pickAudience(t('Start a meeting now'), t('Who should be called in now?'));
  if (!aud) return;
  try { const r = await api('/hq/live/instant', aud); location.hash = r.meeting.join_url; }
  catch (e) { toast(t(e.message), '', 'error'); }
}
function pickAudience(title, q) {
  return new Promise((res) => {
    const kind = h('select', { class: 'input' }, h('option', { value: 'video', text: t('Video meeting') }), h('option', { value: 'voice', text: t('Voice call') }));
    const boxes = Object.entries(AUD).map(([k, l]) => { const c = h('input', { type: 'checkbox', value: k }); return [c, h('label', { style: 'display:flex;gap:8px;align-items:center;margin:6px 0' }, c, t(l))]; });
    const dlg = h('dialog', { class: 'card', style: 'max-width:440px;width:92vw;padding:0' }, h('div', { class: 'card__body' }, h('h3', { text: title, style: 'margin-top:0' }), h('p', { class: 'muted', text: q }), kind, ...boxes.map((b) => b[1]),
      h('div', { style: 'display:flex;gap:8px;justify-content:flex-end;margin-top:14px' }, h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => { dlg.close(); dlg.remove(); res(null); } }, t('Cancel')),
        h('button', { class: 'btn', type: 'button', onclick: () => { const a = boxes.filter((b) => b[0].checked).map((b) => b[0].value); if (!a.length) { toast(t('Choose who is invited.'), '', 'error'); return; } dlg.close(); dlg.remove(); res({ kind: kind.value, audience: a }); } }, t('Start now')))));
    document.body.append(dlg); dlg.showModal();
  });
}
const AUD = { 'leaders:WGMN': 'WGMN volunteer leaders', 'leaders:WNNN': 'WNNN volunteer leaders', envoys: 'WODDI Envoys', hq: 'WODDI HQ staff', 'members:WGMN': 'WGMN members', 'members:WNNN': 'WNNN members' };

/* ---- schedule or change a meeting ---- */
const pad = (n) => String(n).padStart(2, '0');
const localValue = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
function shrink(file) {
  return new Promise((res, rej) => {
    const img = new Image(); const url = URL.createObjectURL(file);
    img.onload = () => { const max = 1600, sc = Math.min(1, max / Math.max(img.width, img.height)); const c = document.createElement('canvas'); c.width = Math.round(img.width * sc); c.height = Math.round(img.height * sc);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url); let q = 0.86, d = c.toDataURL('image/jpeg', q); while (d.length > 1300000 && q > 0.4) { q -= 0.12; d = c.toDataURL('image/jpeg', q); } res(d); };
    img.onerror = () => { URL.revokeObjectURL(url); rej(new Error(t('That picture could not be read. Choose it again.'))); }; img.src = url;
  });
}
async function form(root, id) {
  if (!app.user.is_hq) { root.append(h('div', { class: 'card' }, empty('shield', t('Only WODDI HQ schedules WDOS Live meetings.'), ''))); return; }
  let m = null;
  if (id) { try { m = (await api('/hq/live/' + id)).meeting; } catch (e) { root.append(h('div', { class: 'card' }, empty('x', t('This page did not load'), e.message))); return; } }
  const start0 = m ? new Date(m.starts_at) : new Date(Math.ceil((Date.now() + 3600000) / 1800000) * 1800000);
  const dur0 = m ? Math.round((new Date(m.ends_at) - new Date(m.starts_at)) / 60000) : 60;
  const title = h('input', { class: 'input', maxlength: 190, value: m ? m.title : '', placeholder: t('For example: WGMN Nigeria monthly leaders meeting') });
  const kind = h('select', { class: 'input' }, h('option', { value: 'video', text: t('Video meeting') }), h('option', { value: 'voice', text: t('Voice call') })); kind.value = m ? m.kind : 'video';
  const start = h('input', { class: 'input', type: 'datetime-local', value: localValue(start0) });
  const dur = h('select', { class: 'input' }, ...[30, 45, 60, 90, 120, 180, 240, 360].map((n) => h('option', { value: String(n), text: n < 60 ? tf('{1} minutes', n) : n === 60 ? t('1 hour') : tf('{1} hours', n / 60) }))); dur.value = String([30, 45, 60, 90, 120, 180, 240, 360].includes(dur0) ? dur0 : 60);
  const agenda = h('textarea', { class: 'input', rows: 5, maxlength: 8000, placeholder: t('One item per line') }); agenda.value = m ? m.agenda : '';
  const checks = Object.entries(AUD).map(([k, l]) => { const c = h('input', { type: 'checkbox', value: k, onchange: check }); if (m && m.audience.includes(k)) c.checked = true; return [c, h('label', { style: 'display:flex;gap:8px;align-items:center;margin:6px 0' }, c, t(l))]; });
  const country = h('select', { class: 'input', onchange: check }, h('option', { value: '', text: t('All countries') }));
  api('/geo/countries').then((r) => { r.countries.forEach((c) => country.append(h('option', { value: c.code, text: c.name }))); if (m) country.value = m.country_code || ''; }).catch(() => {});
  const guests = h('textarea', { class: 'input', rows: 3, placeholder: t('partner@example.org, speaker@example.org') }); guests.value = m ? (m.guests || []).join(', ') : ''; guests.addEventListener('change', check);
  let flier = ''; const flierImg = h('img', { style: 'max-width:240px;border-radius:10px;display:' + (m && m.flier ? 'block' : 'none'), src: m && m.flier ? m.flier : '', alt: '' });
  const flierIn = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', onchange: async (e) => { const f = e.target.files[0]; if (!f) return; try { flier = await shrink(f); flierImg.src = flier; flierImg.style.display = 'block'; } catch (x) { toast(t(x.message), '', 'error'); } } });
  const opt = (k, label, on) => { const c = h('input', { type: 'checkbox' }); c.checked = m ? !!m[k] : on; return [k, c, h('label', { style: 'display:flex;gap:8px;align-items:flex-start;margin:8px 0' }, c, h('span', { text: t(label) }))]; };
  const opts = [opt('waiting_room', 'Waiting room for guests without a WDOS account (the host lets them in)', true), opt('allow_guests', 'People without a WDOS account can join with the link and passcode', true),
    opt('mute_on_entry', 'Participants join muted', true), opt('ai_minutes', 'Transcribe the meeting and send AI minutes to everyone invited when it ends', true)];
  const status = h('div', { 'aria-live': 'polite' });
  const save = h('button', { class: 'btn', type: 'button', onclick: () => submit(false) }, t(m ? 'Save and tell everyone' : 'Schedule and invite'));
  const payload = () => {
    const s = new Date(start.value); const e = new Date(s.getTime() + Number(dur.value) * 60000);
    return { title: title.value, kind: kind.value, agenda: agenda.value, starts_at: s.toISOString(), ends_at: e.toISOString(), audience: checks.filter((c) => c[0].checked).map((c) => c[0].value),
      country_code: country.value, guests: guests.value, ...Object.fromEntries(opts.map(([k, c]) => [k, c.checked ? 1 : 0])), ...(flier ? { flier } : {}) };
  };
  let ct = null;
  function check() { clearTimeout(ct); ct = setTimeout(async () => {
    const p = payload(); if (!p.audience.length && !p.guests.trim()) { status.replaceChildren(); return; } if (isNaN(new Date(start.value))) return;
    try { const r = await api('/hq/live/check', Object.assign(p, { id: id || 0, title: p.title || 'check', flier: undefined }));
      status.replaceChildren(h('p', { class: 'muted', text: tf('{1} people with WDOS accounts will be invited.', fmt(r.invited)) }), ...(r.clashes.length ? [clashBox(r.clashes)] : [])); } catch { /* the save will say */ }
  }, 500); }
  [start, dur].forEach((x) => x.addEventListener('change', check));
  function clashBox(list) { return h('div', { class: 'card nudge', style: 'margin:8px 0' }, h('div', { class: 'card__body' }, h('b', { text: t('At the same time, for the same people:') }), h('ul', {}, list.map((c) => h('li', { text: c.title + ' · ' + when(c.starts_at) + ' · ' + t(c.why) }))))); }
  async function submit(force) {
    save.disabled = true;
    try {
      const r = await api(m ? '/hq/live/' + m.id : '/hq/live', Object.assign(payload(), force ? { force: 1 } : {}));
      toast(t(m ? 'Saved. Everyone invited has been told.' : 'Scheduled. Everyone invited has been told in the app and by email.'), '', 'ok'); go('#/live/' + r.meeting.id);
    } catch (e) {
      save.disabled = false;
      if (e.code === 'clash') status.replaceChildren(clashBox(e.data.clashes || []), h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => submit(true) }, t('Schedule anyway')));
      else toast(t(e.message), '', 'error');
    }
  }
  const fld = (label, node, hint) => h('label', { class: 'field' }, h('span', { text: t(label) }), node, hint ? h('small', { text: hint }) : null);
  root.append(h('section', { class: 'hero' }, h('h1', { class: 'display', text: t(m ? 'Change the meeting' : 'Schedule a WDOS Live meeting') })),
    h('div', { class: 'row row--2-1' },
      h('div', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:12px' }, fld('Title', title), fld('Type', kind),
        h('div', { class: 'row row--2' }, fld('Starts', start, tf('Your time ({1}). Everyone sees it in her own time.', zone())), fld('Length', dur)), fld('Agenda', agenda),
        h('fieldset', { style: 'border:1px solid var(--line);border-radius:12px;padding:10px 14px' }, h('legend', { text: t('Who is invited') }), ...checks.map((c) => c[1]), fld('Call one country only', country), h('small', { class: 'muted', style: 'display:block;margin-top:4px', text: t('Choose a country to invite only the leaders whose seat is in that country, and the envoys and members who live there. Leave All countries to invite everyone you ticked.') }),
          fld('Guests by email (no WDOS account needed)', guests, t('They get the link and passcode by email, and the minutes if they attend.'))),
        status, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, save, m ? h('button', { class: 'btn btn--ghost', type: 'button', onclick: async () => { try { await api('/hq/live/' + m.id + '/cancel', { reason: '' }); toast(t('Cancelled. Everyone invited has been told.'), '', 'ok'); go('#/live'); } catch (e) { toast(t(e.message), '', 'error'); } } }, t('Cancel the meeting')) : null, h('a', { class: 'btn btn--quiet', href: m ? '#/live/' + m.id : '#/live' }, t('Back'))))),
      h('div', { class: 'card' }, h('div', { class: 'card__body', style: 'display:grid;gap:10px' }, h('b', { text: t('Meeting flier') }), flierImg, flierIn, h('small', { class: 'muted', text: t('It shows on dashboards, in the reminders and in the emails.') }), h('hr'), h('b', { text: t('Options') }), ...opts.map((o) => o[2])))));
  check();
}

/* ---- one meeting ---- */
function mdHtml(md) {
  const esc = (s) => s.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
  const inl = (s) => esc(s).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/(^|[^*\w])\*(?!\s)(.+?)\*(?!\w)/g, '$1<i>$2</i>');
  let out = '', list = false, table = [];
  const flush = () => { if (!table.length) return; out += '<table>' + table.map((r, i) => '<tr>' + r.map((c) => i ? '<td>' + inl(c) + '</td>' : '<th>' + inl(c) + '</th>').join('') + '</tr>').join('') + '</table>'; table = []; };
  for (const raw of String(md || '').split('\n')) {
    const l = raw.trimEnd(); let x;
    if ((x = l.match(/^\|(.+)\|$/))) { if (!/^\|[-|\s]+\|$/.test(l)) table.push(x[1].split('|').map((c) => c.trim())); continue; }
    flush();
    if ((x = l.match(/^- (.*)$/))) { if (!list) { out += '<ul>'; list = true; } out += '<li>' + inl(x[1]) + '</li>'; continue; }
    if (list) { out += '</ul>'; list = false; }
    if ((x = l.match(/^(#{1,3}) (.*)$/))) { out += '<h' + x[1].length + '>' + inl(x[2]) + '</h' + x[1].length + '>'; continue; }
    if (l === '---') { out += '<hr>'; continue; }
    if (l.trim()) out += '<p>' + inl(l.trim()) + '</p>';
  }
  flush(); if (list) out += '</ul>'; return out;
}
const mdNode = (md) => { const d = h('div', { class: 'lvmd' }); d.innerHTML = mdHtml(md); return d; };
const mins = (s) => { const m = Math.round(s / 60); return m < 1 ? t('under a minute') : m === 1 ? t('1 minute') : tf('{1} minutes', m); };

/** A delete button that asks for a second tap instead of a pop-up. */
function twice(label, fn, hint) {
  let armed = false, tm = null;
  const b = h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => {
    if (!armed) { armed = true; b.textContent = t('Tap again to delete for good'); b.classList.add('btn--danger'); tm = setTimeout(() => { armed = false; b.textContent = label; b.classList.remove('btn--danger'); }, 5000); return; }
    clearTimeout(tm); b.disabled = true; try { await fn(); } catch (x) { toast(t(x.message), '', 'error'); b.disabled = false; armed = false; b.textContent = label; } } }, label);
  return hint ? h('span', { style: 'display:inline-flex;gap:10px;align-items:center;flex-wrap:wrap' }, b, h('small', { class: 'muted', text: hint })) : b;
}
let detailReload = () => {};
async function detail(root, id) {
  detailReload = () => { root.replaceChildren(); detail(root, id); };
  const hq = app.user.is_hq; let d;
  try { d = hq ? await api('/hq/live/' + id) : await api('/live/' + id); }
  catch (e) { if (hq && e.status === 403) { try { d = await api('/live/' + id); } catch (x) { root.append(h('div', { class: 'card' }, empty('x', t('This page did not load'), x.message))); return; } } else { root.append(h('div', { class: 'card' }, empty('x', t('This page did not load'), e.message))); return; } }
  const m = d.meeting;
  const copy = async (text) => { try { await navigator.clipboard.writeText(text); toast(t('Copied'), '', 'ok'); } catch { toast(t('Copy it by hand'), text, 'info'); } };
  root.append(h('div', { class: 'card', style: 'margin-bottom:16px' }, h('div', { class: 'card__body' }, liveRow(m, { hq }),
    m.agenda ? h('div', { style: 'margin-top:12px' }, h('b', { text: t('Agenda') }), h('p', { style: 'white-space:pre-wrap;margin:4px 0 0', text: m.agenda })) : null,
    m.can_manage && m.link ? h('div', { style: 'margin-top:14px;display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, h('span', { class: 'tag', text: t('Meeting ID') + ': ' + m.code }), h('span', { class: 'tag', text: t('Passcode') + ': ' + m.passcode }),
      h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => copy(tf('You are invited to a WDOS Live {1}: {2}', t(m.kind === 'voice' ? 'voice call' : 'video meeting'), m.title) + '\n' + when(m.starts_at) + '\n' + t('Join') + ': ' + m.link + '\n' + t('Meeting ID') + ': ' + m.code + '\n' + t('Passcode') + ': ' + m.passcode) }, t('Copy invitation')),
      m.status === 'scheduled' ? h('a', { class: 'btn btn--quiet btn--s', href: '#/live/' + m.id + '/edit' }, t('Change or cancel')) : null,
      h('span', { class: 'muted', text: tf('{1} people with WDOS accounts invited', fmt(m.invited)) + ((m.guests || []).length ? ' · ' + tf('{1} guests by email', m.guests.length) : '') })) : null)));
  // the minutes
  const minutesMd = hq ? d.minutes : d.minutes;
  if (m.status === 'ended') {
    const mc = h('div', { class: 'card__body' });
    const paintMin = (md) => {
      mc.replaceChildren(md ? mdNode(md) : empty('book', t(m.minutes_status === 'working' || m.minutes_status === 'pending' ? 'The minutes are being written' : 'No minutes'), t(m.minutes_status === 'none' ? 'Nobody attended this meeting.' : 'They are sent to everyone invited as soon as they are ready.')));
      if (hq && m.can_manage) {
        const ed = h('textarea', { class: 'input', rows: 18, style: 'font-family:ui-monospace,monospace;font-size:13px;display:none' }); ed.value = md || '';
        mc.append(h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin-top:14px' },
          h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { ed.style.display = ed.style.display === 'none' ? 'block' : 'none'; } }, t('Correct the minutes')),
          h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async (e) => { e.target.disabled = true; try { const r = await api('/hq/live/' + m.id + '/minutes', { redo: 1 }); paintMin(r.minutes); toast(t('The AI wrote the minutes again and they were sent.'), '', 'ok'); } catch (x) { toast(t(x.message), '', 'error'); } e.target.disabled = false; } }, t('Write again with AI and send')),
          d.minutes_note ? h('small', { class: 'muted', text: t(d.minutes_note) }) : null), ed,
          h('button', { class: 'btn btn--s', type: 'button', style: 'margin-top:8px', onclick: async () => { try { await api('/hq/live/' + m.id + '/minutes', { md: ed.value, send: 1 }); toast(t('Corrected minutes sent to everyone invited.'), '', 'ok'); paintMin(ed.value); } catch (x) { toast(t(x.message), '', 'error'); } } }, t('Save and send again')));
      }
    };
    root.append(h('div', { class: 'card', style: 'margin-bottom:16px' }, h('div', { class: 'card__head' }, h('h3', { text: t('Minutes') }), m.minutes_status === 'ready' ? h('a', { class: 'btn btn--s', href: '/api/live/' + m.id + '/minutes.pdf', target: '_blank', rel: 'noopener', 'data-tour': 'minutes-pdf' }, icon('download', 15), ' ', t('Download the minutes (PDF)')) : null,      /* v109.136 */ hq && d.minutes_sent ? h('small', { class: 'muted', text: tf('Sent to {1} people', fmt(d.minutes_sent)) }) : null, hq && d.minutes_sent ? h('a', { class: 'btn btn--quiet btn--s', href: `#/hq/engagement/minutes/${m.id}` }, icon('chart', 15), ' ', t('Who read them')) : null),      /* v109.124 */ mc));
    paintMin(minutesMd);
  }
  // v109.138: the meeting recap (summary, who said what, decisions, action points, highlights from the one video), above the minutes
  if (m.status === 'ended') { const rc = h('div'); const minutesCard = root.lastElementChild; minutesCard && minutesCard.before(rc); import('./liverecap.js').then((x) => x.recapCard(m, hq)).then((n) => { if (n) rc.replaceWith(n); else rc.remove(); }).catch(() => rc.remove()); }
  // v109.122: recordings and poll results
  const extra = h('div'); root.append(extra);
  api('/live/' + m.id + '/recordings').then((x) => {
    const out = [];
    if (x.recordings.length) out.push(h('div', { class: 'card', style: 'margin-bottom:16px' }, h('div', { class: 'card__head' }, h('h3', { text: tf('Recordings ({1})', x.recordings.length) })),
      h('div', { class: 'card__body', style: 'display:grid;gap:14px' }, x.recordings.map((r) => h('div', {}, h('video', { controls: true, preload: 'metadata', src: r.url, style: 'width:100%;max-width:820px;border-radius:12px;background:#000' }),
        h('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:6px' }, h('small', { class: 'muted', text: (r.kind === 'full' ? t('The whole meeting, one video') + ' · ' : r.kind === 'recap' ? t('Recap video') + ' · ' : r.part && x.recordings.length > 1 ? t('Being joined into one video') + ' · ' : '') + when(r.started_at) + ' · ' + mins(r.seconds) + ' · ' + r.mb + ' MB' }),      /* v109.138 */
          h('a', { class: 'btn btn--quiet btn--s', href: r.url + '?download=1' }, icon('download', 15), ' ', t('Download')),
          x.can_delete && hq ? twice(t('Delete the recording'), async () => { await api('/hq/live/recording/' + r.id + '/delete', {}); toast(t('Recording deleted.'), '', 'ok'); detailReload(); }) : null))))));
    if (x.polls.length) out.push(h('div', { class: 'card', style: 'margin-bottom:16px' }, h('div', { class: 'card__head' }, h('h3', { text: tf('Polls ({1})', x.polls.length) })),
      h('div', { class: 'card__body', style: 'display:grid;gap:16px' }, x.polls.map((p) => h('div', {}, h('b', { text: p.question }), h('small', { class: 'muted', style: 'display:block', text: tf('{1} answered', p.voted) }),
        ...p.options.map((o, i) => { const c = (p.results || [])[i] || 0, pc = p.voted ? Math.round(c * 100 / p.voted) : 0;
          return h('div', { style: 'margin-top:6px' }, h('div', { style: 'display:flex;justify-content:space-between' }, h('span', { text: o }), h('b', { text: c + ' (' + pc + '%)' })), h('div', { style: 'height:8px;border-radius:4px;background:var(--sunken);overflow:hidden' }, h('i', { style: 'display:block;height:100%;width:' + pc + '%;background:var(--brand)' }))); }))))));
    extra.replaceChildren(...out);
  }).catch(() => {});
  if (hq && m.can_manage && m.status !== 'live') root.append(h('div', { style: 'margin:6px 0 18px' }, twice(t('Delete this meeting'), async () => { await api('/hq/live/' + m.id + '/delete', {}); toast(t('The meeting and everything in it was deleted.'), '', 'ok'); go('#/live'); }, t('Deletes the meeting, its attendance, chat, transcript, minutes, polls and recordings. For test meetings and mistakes.'))));
  if (!hq || !d.attendance) return;
  // attendance against the invitation list
  const att = d.attendance, absent = (d.invited || []).filter((p) => !p.attended);
  root.append(h('div', { class: 'card', style: 'margin-bottom:16px' }, h('div', { class: 'card__head' }, h('h3', { text: tf('Attendance ({1})', att.length) }),
    h('a', { class: 'btn btn--quiet btn--s', href: '/api/hq/live/' + m.id + '/attendance.csv' }, icon('download', 15), ' ', t('Download'))),
    h('div', { class: 'card__body' }, att.length ? h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ...['Name', 'Role', 'Joined', 'Time in the meeting', 'Times joined'].map((x) => h('th', { text: t(x) })))),
      h('tbody', {}, att.map((a) => h('tr', {}, h('td', { text: a.name }), h('td', { text: t(a.title) }), h('td', { text: new Date(a.first_in).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }), h('td', { text: mins(a.seconds) }), h('td', { text: String(a.times) }))))))
      : h('p', { class: 'muted', text: t(m.status === 'scheduled' ? 'Attendance is recorded when people join.' : 'Nobody joined.') }),
      m.status !== 'scheduled' && absent.length ? h('details', { style: 'margin-top:12px' }, h('summary', { text: tf('Invited but did not attend ({1})', absent.length) }), h('ul', {}, absent.slice(0, 500).map((p) => h('li', { text: p.name + ' · ' + t(p.title) })))) : null)));
  if (d.chat && d.chat.length) root.append(h('div', { class: 'card' }, h('div', { class: 'card__head' }, h('h3', { text: t('Meeting chat') })), h('div', { class: 'card__body', style: 'display:grid;gap:8px' }, d.chat.map((c) => h('div', {}, h('b', { text: c.name + ': ' }), c.text)))));
}
