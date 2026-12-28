/* HQ dashboard. Every figure is a count of real rows; an empty system shows empty states, never sample numbers. */
import { countdownCard } from '../flier.js';
import { celebrationsPanel } from '../celebrations.js';
import { leaderActivityPanel } from '../leaderactivity.js';
import { h, t, clear, icon, tf, avatar, flag, netTag, card, sk, empty, ago, fmt, greeting, fmtDate } from '../ui.js';
import { pushNudge } from '../pushnudge.js';
import { reportCard } from '../hqreport.js';
import { api } from '../api.js';
import { roleCard } from '../staffroles.js';      // v109.136: her own role, reporting line and pages
import { app } from '../app.js';
import { lineChart, donut, bars, sparkline, countUp, seriesColor, legend } from '../charts.js';
import { whenMine } from '../tz.js';

export function rangeSeg(days, onPick) {
  return h('div', { class: 'seg', role: 'group', 'aria-label': 'Period' }, [7, 30, 90].map((d) => h('button', { type: 'button', 'aria-pressed': String(d === days), onclick: () => onPick(d), text: tf('{1} days', d) })));
}
export function delta(now, prev, days) {
  if (!prev && !now) return h('span', { class: 'delta delta--flat' }, icon('flat', 14), 'No change');
  if (!prev) return h('span', { class: 'delta delta--up' }, icon('up', 14), tf('First {1} days', days));
  const p = Math.round(((now - prev) / prev) * 100);
  return h('span', { class: 'delta delta--' + (p > 0 ? 'up' : p < 0 ? 'down' : 'flat') }, icon(p > 0 ? 'up' : p < 0 ? 'down' : 'flat', 14), (p > 0 ? '+' : '') + p + '%');
}
export function kpi(ic, label, value, foot, href) {
  const v = h('div', { class: 'kpi__value', text: '0' }); if (typeof value === 'string' && isNaN(Number(value))) { v.textContent = value; if (value.length > 6) v.style.cssText = 'font-size:24px;line-height:1.3;letter-spacing:0'; } else countUp(v, value);
  return h(href ? 'a' : 'div', { class: 'card kpi reveal' + (href ? ' kpi--link' : ''), href: href || null }, h('div', { class: 'kpi__label' }, icon(ic, 17), label), v, h('div', { class: 'kpi__foot' }, foot));
}
export function peopleList(items, hrefFor) {
  return h('div', { class: 'list' }, items.map((p) => h(hrefFor ? 'a' : 'div', { class: hrefFor ? 'list__link' : '', href: hrefFor ? hrefFor(p) : null }, avatar(p, 40),
    h('div', { class: 'grow' }, h('b', { text: `${p.first_name} ${p.last_name}` }), h('small', { text: [p.state_region, p.member_no].filter(Boolean).join(' · ') })), flag(p.country_code), netTag(p.network), h('small', { class: 'hide-s', style: 'flex:none', text: ago(p.created_at) }))));
}
const ACTION = { registered: 'joined', appointed: 'was appointed', seat_closed: 'left a leadership seat', password_reset: 'had a password reset by HQ', suspended: 'was suspended', reinstated: 'was reinstated', hq_access_given: 'was given HQ access', hq_access_removed: 'had HQ access removed', announcement: 'HQ sent an announcement', report_submitted: 'submitted a report', details_corrected: 'had details corrected by HQ', import: 'Accounts were brought across' };

function liveCardsSlot() { const b = h('div'); import('../livecard.js').then(({ liveCards }) => b.replaceChildren(liveCards())).catch(() => {}); return b; }
export async function render(root) {
  /* v109.120: one box to search everything in WDOS */
  { const sq = h('input', { class: 'input', type: 'search', placeholder: t('Search everything in WDOS: people, places, documents, messages, tasks…'), 'aria-label': t('Search everything in WDOS'), style: 'flex:1;min-width:200px' });
    const goSearch = () => { const v = sq.value.trim(); if (v.length >= 2) location.hash = '#/hq/search?q=' + encodeURIComponent(v); };
    sq.addEventListener('keydown', (e) => { if (e.key === 'Enter') goSearch(); });
    root.append(h('div', { class: 'card', style: 'margin-bottom:16px' }, h('div', { class: 'card__body', style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap' }, icon('search', 20), sq, h('button', { class: 'btn', type: 'button', onclick: goSearch }, t('Search'))))); }
  root.append(h('div', {}, liveCardsSlot()));      // v109.121: WDOS Live meetings coming up
  const meet = h('div', {}, sk.rows(2));
  import('./meetings.js').then(({ countdown }) => api('/hq/meetings/summary').then((r) => { const row = (m) => h('a', { class: 'list__link', href: '#/meetings/' + m.id, style: 'flex-wrap:wrap' }, h('div', { class: 'nrow__ico' }, icon('calendar', 18)),
      h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { text: m.title }), h('small', { text: whenMine(m.starts_at) + ' · ' + m.scope_label }), m.upcoming ? countdown(m) : null),
      h('div', { class: 'tagrow' }, h('span', { class: 'tag', text: tf('{1} invited', fmt(m.invited)) }), m.upcoming ? h('span', { class: 'tag tag--wnnn', text: tf('{1} yes · {2} maybe · {3} no', m.rsvp.yes, m.rsvp.maybe, m.rsvp.no) }) : h('span', { class: 'tag ' + (m.present ? 'tag--wnnn' : 'tag--wgmn'), text: m.present + m.absent ? tf('{1} present · {2} absent', m.present, m.absent) : 'Attendance not marked' }), h('span', { class: 'tag', text: tf('{1} opened the link', fmt(m.opened_link)) })));
    const up = r.items.filter((m) => m.upcoming), past = r.items.filter((m) => !m.upcoming);
    meet.replaceChildren(r.items.length ? h('div', { style: 'display:grid;gap:14px' }, up.length ? h('div', { class: 'list list--stack' }, up.map(row)) : h('p', { class: 'muted', style: 'margin:0', text: 'No meeting is scheduled.' }), past.length ? h('div', {}, h('small', { class: 'eyebrow', text: 'Just held' }), h('div', { class: 'list list--stack' }, past.map(row))) : null, r.mail_on ? null : h('small', { class: 'faint', text: 'Email is switched off on the server, so invitations, reminders and minutes go in the app and by phone notification only.' }))
      : empty('calendar', 'No meetings yet', 'Schedule one and everyone invited is told and reminded automatically.')); })).catch((e) => meet.replaceChildren(empty('x', 'Meetings did not load', e.message)));
  let days = Number(sessionStorage.getItem('wdos.days')) || 30;
  const u = app.user;
  const seg = h('div');
  const hero = h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('h1', { class: 'display', text: tf('{1}, {2}', greeting(), u.first_name) }),
    h('p', { text: tf('{1}. Here is where both networks stand.', new Date().toLocaleDateString(loc(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })) })), seg);
  const kpis = h('div', { class: 'row row--4' }), presBox = h('div', {}, sk.rows(3));
  /* Operations: figures the readiness checklist asks HQ to watch. Each line says plainly when WDOS has nothing to measure yet. */
  const ops = h('div', {}, sk.rows(4)), terms = h('div', {}, sk.rows(3));
  const line = (label, value, note, tone) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: label }), note ? h('small', { text: note }) : null), h('span', { class: 'tag' + (tone ? ' tag--' + tone : ''), text: value }));
  const loadOps = () => api('/hq/operations').then((o) => {
    const a = o.automation, d = o.delivery, sp = o.support; const pw = h('input', { class: 'input', type: 'password', id: 'backup-pw', autocomplete: 'current-password', placeholder: 'Your password', style: 'max-width:220px' }); const bmsg = h('small', { class: 'muted', role: 'status' });
    const take = h('button', { class: 'btn btn--s', type: 'button', id: 'backup-go', onclick: async () => { bmsg.textContent = ''; take.disabled = true;
      try { const r = await fetch('/api/hq/backup', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WDOS': '1' }, body: JSON.stringify({ password: pw.value }) });
        if (!r.ok) { const j = await r.json().catch(() => ({})); throw new Error(j.message || 'The backup was not made.'); }
        const blob = await r.blob(); const name = (r.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/)?.[1] || 'wdos-backup.jsonl.gz'; const link = h('a', { href: URL.createObjectURL(blob), download: name }); document.body.append(link); link.click(); link.remove();
        pw.value = ''; bmsg.textContent = tf('Saved to this computer as {1} ({2} KB). Keep it somewhere private: it holds members\' details.', name, fmt(Math.round(blob.size / 1024))); loadOps();
      } catch (e) { bmsg.textContent = e.message; } take.disabled = false; } }, 'Take a backup now');
    ops.replaceChildren(h('div', { class: 'list list--stack' },
      line('Automation share of routine work', a.verified_share === null ? 'Not calculable yet' : tf('{1}% verified, {2}% declared', a.verified_share, a.declared_share), a.verified_share === null ? tf('{1} of {2} workflows have a weight. Enter minutes and weights on the Digital coverage page. Target {3}%.', a.weighted, a.workflows, a.target) : tf('Verified by a named person. Declared: {1}%. Target {2}%.', a.declared_share, a.target), a.verified_share !== null && a.verified_share >= a.target ? 'wnnn' : ''),
      line('Phone notifications, last 7 days', tf('{1} sent, {2} failed', fmt(d.push_sent_7d), fmt(d.push_failed_7d)), d.waiting ? tf('{1} waiting to go out.', fmt(d.waiting)) : 'Nothing waiting.', d.push_failed_7d ? 'bad' : ''),
      line('Email, last 7 days', d.email_on ? tf('{1} sent, {2} failed', fmt(d.mail_sent_7d), fmt(d.mail_failed_7d)) : 'Switched off', d.email_on ? '' : 'Email needs BREVO_API_KEY and MAIL_FROM in Render. Until then password reset by email and email reminders do not go out.', d.email_on ? (d.mail_failed_7d ? 'bad' : '') : 'bad'),
      line('Support: private reports open', fmt(sp.open_cases), sp.open_cases ? tf('The oldest has waited {1} days. {2} received in 30 days.', sp.oldest_open_days, fmt(sp.cases_30d)) : tf('{1} received in 30 days.', fmt(sp.cases_30d)), sp.open_cases ? 'bad' : ''),
      line('Uptime', 'Not measured here', o.uptime.note),
      line('Last backup', o.backup.last ? fmtDate(o.backup.last) : 'Never', o.backup.last ? tf('Taken by {1} (GMT {2}).', o.backup.by, o.backup.last) : 'No backup has been taken from WDOS yet.', o.backup.last ? '' : 'bad')),
      u.role === 'super_admin' || u.is_super ? h('div', { class: 'panel', style: 'margin-top:14px;display:grid;gap:10px' }, h('b', { text: 'Backup' }), h('small', { class: 'muted', text: 'One file with everything WDOS holds, for a super administrator only. It is made now, downloaded to this computer and not kept on the server. Type your password to confirm.' }), h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, pw, take), bmsg) : null);
  }).catch((e) => ops.replaceChildren(empty('x', 'This did not load', e.message)));
  const loadTerms = () => api('/hq/terms').then((r) => {
    const row = (x, ended) => h('a', { class: 'list__link', href: '#/members/' + x.user_id }, h('div', { class: 'grow' }, h('b', { text: x.name }), h('small', { text: [x.title, x.area, x.network].filter(Boolean).join(' · ') })), h('span', { class: 'tag' + (ended || x.days_left < 0 ? ' tag--bad' : ''), text: ended ? 'Ended ' + fmtDate(x.ended_at) : x.days_left < 0 ? tf('{1} days over', -x.days_left) : x.days_left === 0 ? 'Ends today' : tf('{1} days left', x.days_left) }));
    terms.replaceChildren(h('small', { class: 'muted', style: 'display:block;margin-bottom:10px', text: tf('{1} of {2} open appointments have an end date. ', fmt(r.with_end_date), fmt(r.open_seats)) + (r.rule === 'auto' ? 'Rule: a seat ends by itself on its last day.' : 'Rule: HQ is told, and the seat stays until HQ acts.') }),
      r.due.length || r.ended.length ? h('div', { class: 'list list--wrap' }, r.due.map((x) => row(x, false)), r.ended.map((x) => row(x, true))) : empty('award', 'No term is ending in the next 60 days', 'Set the last day of a term on the member\'s page, under Term of this appointment.'));
  }).catch((e) => terms.replaceChildren(empty('x', 'This did not load', e.message)));
  /* v109.2: minutes of leader video meetings land on the HQ dashboard */
  const minutesBox = h('div');
  api('/hq/meeting-minutes').then((r) => minutesBox.replaceChildren(r.items.length ? h('div', { class: 'list list--wrap' }, r.items.map((x) => h('a', { class: 'list__link', href: '#/meetings/requests/' + x.id },
    h('div', { class: 'grow' }, h('b', { text: x.title }), h('small', { text: [x.leader_name, x.country, x.network, tf('{1} attended', fmt(x.attendance_count)), x.leaders ? tf('{1} leaders named', fmt(x.leaders)) : null, x.files ? tf('{1} files', fmt(x.files)) : null].filter(Boolean).join(' · ') }),
      h('small', { class: 'faint', text: x.summary })), h('span', { class: 'tag', text: ago(x.minutes_at) })))) : empty('calendar', 'No minutes yet', 'When a leader sends the minutes of a video meeting, they appear here.')))
    .catch((e) => minutesBox.replaceChildren(empty('x', 'This did not load', e.message)));
  loadOps(); loadTerms();
  const feed = h('div');
  /* v109.35: volunteer leaders at a glance: every figure opens the list behind it */
  const glance = h('div', {}, sk.rows(4));
  const loadGlance = () => api('/hq/leaders-glance').then((g) => {
    // v109.62: only volunteer leaders on the official list (WGMN and WNNN) and WODDI Envoys; no ordinary members, HQ staff or activation candidates
    const C = '&counted=1';
    const L = (href, label, n, tone) => h('a', { class: 'list__link', href }, h('div', { class: 'grow' }, h('b', { text: t(label) })), h('span', { class: 'tag' + (tone ? ' tag--' + tone : ''), text: fmt(n) }), icon('chevright', 16));
    const N = g.networks, E = g.envoy;
    const P = g.presence || { total: 0, africa: 0, diaspora: 0, list: [] };
    kpis.replaceChildren(
      (() => { const k = kpi('globe', t('Countries we are in'), P.total, [h('span', { text: P.WGMN != null ? tf('WGMN {1} · WNNN {2} · both {3}', fmt(P.WGMN), fmt(P.WNNN), fmt(P.both)) : tf('Africa {1} · diaspora {2}', fmt(P.africa), fmt(P.diaspora)) })]); k.classList.add('kpi--link'); k.tabIndex = 0; k.setAttribute('role', 'button');
        const go = () => presBox.scrollIntoView({ behavior: 'smooth', block: 'start' }); k.addEventListener('click', go); k.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } }); return k; })(),
      /* v109.113: the Founder wants each network's countries in plain sight, as their own tiles */
      ...(P.WGMN != null ? [['WGMN', P.WGMN, P.WGMN_only], ['WNNN', P.WNNN, P.WNNN_only]].map(([net, n, only]) => {
        const k = kpi('globe', tf('{1} countries', net), n, [h('span', { text: tf('{1} {2} only · {3} with both networks', fmt(only), net, fmt(P.both)) })]); k.classList.add('kpi--link'); k.tabIndex = 0; k.setAttribute('role', 'button');
        const go = () => presBox.scrollIntoView({ behavior: 'smooth', block: 'start' }); k.addEventListener('click', go); k.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } }); return k; }).concat([kpi('globe', t('Both networks'), P.both, [h('span', { text: t('Countries with WGMN and WNNN, counted once in the total') })])]) : []),
      kpi('award', t('Volunteer leaders'), g.total, [h('span', { text: tf('WGMN {1} · WNNN {2}', fmt(N.WGMN.total), fmt(N.WNNN.total)) + ' · ' + (g.countries === 1 ? t('1 country') : tf('{1} countries', fmt(g.countries))) })], '#/members?kind=leaders' + C),
      ...['WGMN', 'WNNN'].map((net) => kpi('users', tf('{1} leaders', net), N[net].total, [h('span', { text: (N[net].countries === 1 ? t('1 country') : tf('{1} countries', fmt(N[net].countries))) + ' · ' + tf('Country level {1} · below {2} · {3} signed in this week', fmt(N[net].country), fmt(N[net].below), fmt(N[net].active_7d)) })], '#/members?kind=leaders&seat_network=' + net + C)),
      kpi('globe', t('WODDI Envoys'), E.total, [h('span', { text: tf('{1} signed in this week', fmt(E.active_7d)) + ' · ' + (E.countries === 1 ? t('1 country') : tf('{1} countries', fmt(E.countries))) })], '#/envoys'));
    const lv = h('div'); bars(lv, { rows: g.by_level.map((l) => ({ label: t(l.label), href: '#/members?kind=leaders&level=' + l.level + C, segments: [{ name: 'WGMN', color: seriesColor.WGMN, value: l.WGMN }, { name: 'WNNN', color: seriesColor.WNNN, value: l.WNNN }] })) });
    const ct = h('div'); bars(ct, { rows: g.by_country.map((c) => ({ label: c.name || c.code, lead: flag(c.code), href: '#/members?kind=leaders&seat_country=' + c.code + C, segments: [{ name: 'WGMN', color: seriesColor.WGMN, value: c.WGMN }, { name: 'WNNN', color: seriesColor.WNNN, value: c.WNNN }] })) });
    const stt = h('div'); bars(stt, { rows: g.by_state.map((c) => ({ label: c.state, lead: flag(c.code), href: '#/members?kind=leaders&seat_country=' + c.code + '&seat_state=' + encodeURIComponent(c.state) + C, segments: [{ name: 'WGMN', color: seriesColor.WGMN, value: c.WGMN }, { name: 'WNNN', color: seriesColor.WNNN, value: c.WNNN }] })) });
    const netTable = h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ['', 'Leaders', 'Country level', 'Below country', 'Countries', 'Signed in this week', 'Never signed in'].map((x) => h('th', { text: t(x) })))),
      h('tbody', {}, ['WGMN', 'WNNN'].map((net) => h('tr', { style: 'cursor:pointer', onclick: () => { location.hash = '#/members?kind=leaders&seat_network=' + net + C; } }, h('td', {}, netTag(net)),
        ...[N[net].total, N[net].country, N[net].below, N[net].countries, N[net].active_7d, N[net].never].map((v) => h('td', { class: 'num', text: fmt(v) })))),
        h('tr', {}, h('td', {}, h('b', { text: t('Both') })), ...[g.total, N.WGMN.country + N.WNNN.country, N.WGMN.below + N.WNNN.below, g.countries, g.active_7d, g.never_signed_in].map((v) => h('td', { class: 'num' }, h('b', { text: fmt(v) })))))));
    const nc = g.not_counted || [];
    glance.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, netTable,
      h('div', { class: 'row row--2' }, h('div', {}, h('small', { class: 'eyebrow', text: t('By leadership level') }), lv), h('div', {}, h('small', { class: 'eyebrow', text: t('By country') }), ct)),
      h('div', { class: 'row row--2' }, h('div', {}, h('small', { class: 'eyebrow', text: t('By state or region') }), g.by_state.length ? stt : h('p', { class: 'muted', text: t('No state seats yet.') })),
        h('div', {}, h('small', { class: 'eyebrow', text: t('Needs attention') }), h('div', { class: 'list list--stack' },
          L('#/hq/drive', 'Never signed in', g.never_signed_in, g.never_signed_in ? 'bad' : ''),
          L('#/members?kind=leaders&agreement=pending' + C, 'Agreement not yet accepted', g.agreement_pending, g.agreement_pending ? 'bad' : ''),
          L('#/members?kind=leaders&seen=7d' + C, 'Signed in this week', g.active_7d, ''),
          h('a', { class: 'list__link', href: '#/hq/activity' }, h('div', { class: 'grow' }, h('b', { text: t("Leaders' activity") }), h('small', { text: t('Tasks, messages, calls, meetings and reports') })), icon('chevright', 16))))),
      nc.length ? h('details', { class: 'panel', style: 'padding:10px 14px' }, h('summary', { style: 'cursor:pointer' }, h('b', { text: nc.length === 1 ? t('1 seat is not counted here') : tf('{1} seats are not counted here', nc.length) }), h('small', { class: 'muted', text: ' · ' + t('Not on the official leadership list. The seats themselves are unchanged.') })),
        h('div', { class: 'list', style: 'margin-top:8px' }, nc.map((x) => h('div', {}, h('a', { class: 'grow', href: '#/members/' + x.user_id }, h('b', { text: x.name }), h('small', { style: 'display:block', text: [x.title, x.area, x.network, x.note].filter(Boolean).join(' · ') })),
          u.role === 'super_admin' ? h('button', { type: 'button', class: 'btn btn--ghost btn--s', onclick: () => api('/hq/seats/' + x.seat_id + '/dashboard', { hidden: false }).then(loadGlance) }, t('Count again')) : null)))) : ''));
    /* v109.65: every country WODDI is in, with who is there */
    const chip = (c) => h('a', { class: 'panel', href: '#/members?kind=leaders&seat_country=' + c.code + C, style: 'display:flex;gap:10px;align-items:center;padding:10px 12px;text-decoration:none;color:inherit' },
      h('span', { style: 'font-size:20px' }, flag(c.code)), h('div', { class: 'grow', style: 'min-width:0' }, h('b', { style: 'display:block;overflow-wrap:anywhere', text: c.name }),
        h('small', { class: 'muted', text: [c.WGMN ? 'WGMN ' + fmt(c.WGMN) : '', c.WNNN ? 'WNNN ' + fmt(c.WNNN) : '', c.envoys ? tf('Envoys {1}', fmt(c.envoys)) : ''].filter(Boolean).join(' · ') || t('No leaders yet') })));
    const grp = (label, list) => list.length ? h('div', { style: 'display:grid;gap:10px' }, h('small', { class: 'eyebrow', text: tf('{1} ({2})', t(label), fmt(list.length)) }),
      h('div', { style: 'display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(210px,1fr))' }, list.map(chip))) : null;
    /* v109.112: the Founder wants each network's countries apart: WGMN, WNNN, and the countries with both counted once in the total */
    const G = P.groups || null; const inG = (k) => (c) => (G[k] || []).includes(c.code);
    const netTile = (label, n, sub, tone) => h('div', { class: 'panel', style: 'padding:12px 14px;display:grid;gap:2px;border-left:4px solid ' + tone }, h('small', { class: 'muted', text: t(label) }), h('b', { style: 'font-size:26px', text: fmt(n) }), h('small', { class: 'faint', text: sub }));
    presBox.replaceChildren(P.total ? h('div', { style: 'display:grid;gap:18px' },
      G ? h('div', { style: 'display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(170px,1fr))' },
        netTile('WGMN countries', P.WGMN, tf('{1} WGMN only · {2} with both', fmt(P.WGMN_only), fmt(P.both)), seriesColor.WGMN),
        netTile('WNNN countries', P.WNNN, tf('{1} WNNN only · {2} with both', fmt(P.WNNN_only), fmt(P.both)), seriesColor.WNNN),
        netTile('Both networks', P.both, t('Counted once in the total'), '#682e8c'),
        netTile('Countries we are in', P.total, P.envoys_only_n ? tf('{1} + {2} + {3} + {4} with only a WODDI Envoy', fmt(P.both), fmt(P.WGMN_only), fmt(P.WNNN_only), fmt(P.envoys_only_n)) : tf('{1} + {2} + {3}', fmt(P.both), fmt(P.WGMN_only), fmt(P.WNNN_only)), '#999')) : null,
      h('p', { class: 'muted', style: 'margin:0', text: tf('{1} countries in all: {2} in Africa and {3} in the diaspora. A country counts for WGMN or WNNN when an official leader of that network serves there; a country with both networks is counted once in the total, which also includes a country where only a WODDI Envoy lives.', fmt(P.total), fmt(P.africa), fmt(P.diaspora)) }),
      ...(G ? [grp('Both WGMN and WNNN', P.list.filter(inG('both'))), grp('WGMN only', P.list.filter(inG('WGMN_only'))), grp('WNNN only', P.list.filter(inG('WNNN_only'))), grp('Only a WODDI Envoy', P.list.filter(inG('envoys_only')))]
        : [grp('Africa', P.list.filter((c) => c.africa)), grp('Diaspora', P.list.filter((c) => !c.africa))])) : empty('globe', t('No country yet'), ''));
    const ec = h('div'); bars(ec, { rows: E.by_country.map((c) => ({ label: c.name || c.code || t('No country'), lead: c.code ? flag(c.code) : null, segments: [{ name: 'Envoys', color: seriesColor.WGMN, value: Number(c.n) }] })) });
    envoyBox.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, h('div', { class: 'row row--2' },
      h('div', { class: 'list list--stack' }, L('#/envoys', 'WODDI Envoys', E.total, ''), L('#/envoys', 'Signed in this week', E.active_7d, ''), L('#/envoys', 'Never signed in', E.never, E.never ? 'bad' : ''),
        L('#/envoys/forms', 'Appointment form accepted', E.accepted, E.accepted < E.total ? 'wgmn' : ''), L('#/referrals', 'People who joined through an envoy', E.referred, '')),
      h('div', {}, h('small', { class: 'eyebrow', text: t('By country') }), E.by_country.length ? ec : h('p', { class: 'muted', text: t('No envoys yet.') })))));
  }).catch((e) => { glance.replaceChildren(empty('x', 'This did not load', e.message)); kpis.replaceChildren(); });
  const envoyBox = h('div', {}, sk.rows(4));
  const aiSlot = h('div'); import('./oversight.js').then(({ execCard }) => aiSlot.replaceChildren(execCard())).catch(() => {});      // v109.71: the AI executive summary
  root.append(hero, roleCard(), countdownCard(), pushNudge(), kpis, aiSlot, reportCard(), card('Volunteer leaders', 'WGMN and WNNN leaders on the official list. Every figure opens the leaders behind it.', glance, legend([{ name: 'WGMN', color: seriesColor.WGMN }, { name: 'WNNN', color: seriesColor.WNNN }])),
    card('Countries we are in', 'Every country with an official WGMN or WNNN leader or a WODDI Envoy. Open a country to see its leaders.', presBox),
    card('WODDI Envoys', 'Who signed in, who accepted the appointment form, and where they are', envoyBox),
    card('Meetings', 'Coming up and just held: who was invited, who replied, who opened the link and who attended', meet, h('a', { class: 'btn btn--ghost btn--s', href: '#/meetings', text: 'Schedule or open meetings' })),
    card('Video meeting minutes', 'Minutes, the leaders who attended, documents and recordings sent by volunteer leaders', minutesBox, h('a', { class: 'btn btn--ghost btn--s', href: '#/meetings/requests', text: 'All video meetings' })),
    card("Leaders' activity", 'What volunteer leaders do with their teams in every country: tasks, messages, calls, group calls, meetings and reports', leaderActivityPanel()),
    card('Birthdays and inspiration', 'Birthday greetings, the thought for today and the weekly and monthly messages: who they reached in the app, by phone and by email', celebrationsPanel()),
    h('div', { class: 'row row--2' }, card('Operations', 'Automation share, delivery, support and backup', ops), card('Leader terms', 'Appointments with an end date, and seats that became vacant when a term ended', terms, h('a', { class: 'btn btn--ghost btn--s', href: '#/structure', text: 'Fill a vacant seat' }))),
    card('Recent activity', null, feed));

  async function load() {
    seg.replaceChildren(); kpis.replaceChildren(sk.kpi(), sk.kpi(), sk.kpi(), sk.kpi(), sk.kpi(), sk.kpi(), sk.kpi(), sk.kpi()); feed.replaceChildren(sk.rows(5));
    let d;
    try { d = await api('/hq/dashboard?days=' + days); }
    catch (e) { feed.replaceChildren(empty('x', 'Could not load this', e.message, h('button', { class: 'btn btn--quiet btn--s', onclick: load }, 'Try again'))); loadGlance(); return; }
    loadGlance();
    feed.replaceChildren(d.activity.length ? h('div', { class: 'list reveal' }, d.activity.map((a) => h(a.subject_id ? 'a' : 'div', { class: a.subject_id ? 'list__link' : '', href: a.subject_id ? '#/members/' + a.subject_id : null }, h('div', { class: 'nrow__ico' }, icon(a.action === 'registered' ? 'user' : a.action === 'announcement' ? 'megaphone' : a.action === 'appointed' ? 'award' : 'shield', 18)),
      h('div', { class: 'grow' }, h('b', { text: a.action === 'announcement' ? ACTION.announcement : `${a.subject} ${ACTION[a.action] || a.action}` }), h('small', { text: [a.detail, ago(a.created_at)].filter(Boolean).join(' · ') })))))
      : empty('clock', 'No activity yet', 'Registrations, appointments and HQ actions are recorded here.'));
    void fmtDate;
  }
  load();
  const onNote = (e) => { if (e.detail.some((n) => n.kind === 'appointment') && root.isConnected) loadGlance(); };
  window.addEventListener('wdos:notified', onNote);
}
