/* v109.140: a Friend of WODDI's dashboard. "Share an opportunity" comes first: six routes, each to its own HQ desk.
 * She sees totals and the progress of what she shared, never the people who joined through her links, and never a decision
 * about someone she introduced. Her other WODDI roles (member, leader, Envoy) are untouched. */
import { h, t, tf, icon, toast, field, said, choices, fmtDate, card, empty, sk } from '../ui.js';
import { api } from '../api.js';
import { app, go } from '../app.js';

const OPP_ICON = { woman: 'users', leader: 'tree', friend: 'share', institution: 'globe', expertise: 'award', need: 'pin' };
const STATUS = { new: 'Received', in_progress: 'Being followed up', done: 'Completed', closed: 'Closed' };
const tabHref = (k) => (app.user.role === 'friend' && !k ? '#/' : '#/friend' + (k ? '/' + k : ''));

export async function render(root, params = {}) {
  const box = h('div', {}, sk.rows(6)); root.append(box);
  let d;
  try { d = await api('/friends/dash' + (sessionStorage.getItem('wdos.fr.role') ? '?role=' + sessionStorage.getItem('wdos.fr.role') : '')); }
  catch (e) { box.replaceChildren(empty('share', t('Friends of WODDI'), e.message), h('p', {}, h('a', { class: 'btn', href: '#/friends', text: t('See my application') }))); return; }
  const tab = params.tab || '';
  const tabs = h('div', { class: 'seg rtabs', role: 'tablist' }, [['', 'Overview'], ['share', 'Share an opportunity'], ['resources', 'Guides and sample messages'], ['profile', 'My Friend profile']]
    .map(([k, l]) => h('a', { role: 'tab', class: 'seg__a', 'aria-pressed': String(k === tab), href: tabHref(k), text: t(l) })));
  const roleSel = d.roles.length > 1 ? (() => { const s = h('select', { class: 'input', 'aria-label': t('Friend role') }, d.roles.map((r) => h('option', { value: r.id, text: (r.org ? r.org : t('In my own name')) + ' · ' + r.code })));
    s.value = String(d.friend.id); s.addEventListener('change', () => { try { sessionStorage.setItem('wdos.fr.role', s.value); } catch { /* */ } go(location.hash, true); }); return s; })() : null;
  const head = h('div', { class: 'frhead' },
    h('div', {}, h('h1', { class: 'display', text: d.org ? d.org.name : t('My Friends dashboard') }),
      h('p', { class: 'muted' }, h('span', { text: t(d.friend.kind === 'institution' ? 'Institutional Friend' : 'Individual Friend') + ' · ' }), h('b', { text: tf('Friend ID {1}', d.friend.code) }), h('span', { text: ' · ' + tf('since {1}', fmtDate(d.friend.since)) }))),
    roleSel);
  const paused = d.friend.status !== 'active' ? h('div', { class: 'frnote', role: 'status' }, h('b', { text: t('Your participation is paused.') }), ' ', t('Your links are switched off. Resume in My Friend profile when you are ready.')) : null;
  const body = h('div', {});
  box.replaceChildren(head, paused, tabs, body);
  if (tab === 'share') return share(body, d);
  if (tab === 'resources') return resources(body, d);
  if (tab === 'profile') return profile(body, d);
  overview(body, d);
}

function overview(body, d) {
  const T = d.totals;
  const kpi = (n, l) => h('div', { class: 'frkpi' }, h('b', { text: String(n) }), h('span', { text: t(l) }));
  body.append(
    h('a', { class: 'frcta', href: tabHref('share') }, icon('share', 26), h('div', {}, h('b', { text: t('Share an opportunity') }), h('span', { text: t('Introduce a woman, suggest a leader, invite a Friend, connect an institution, offer expertise or tell us about a local need.') })), h('span', { class: 'frcta__go' }, icon('chevdown', 20))),
    h('div', { class: 'frkpis' }, kpi(T.introductions, 'Opportunities shared'), kpi(T.completed, 'Completed by HQ'), kpi(T.joined_through_links, 'Joined WODDI through my links'), kpi(T.friends_invited, 'Friends I invited'), kpi(T.visits, 'Visits to my links')),
    d.org_totals ? card(t('My organisation'), tf('{1} · {2}', t(d.org.type), d.org.country), h('p', { text: tf('Opportunities shared by the organisation: {1}. Completed: {2}.', d.org_totals.introductions, d.org_totals.completed) }), null) : null,
    card(t('What I have shared'), t('Headquarters updates each one as it is followed up.'), d.introductions.length ? h('ul', { class: 'frlist' }, d.introductions.map((i) => h('li', {},
      icon(OPP_ICON[i.opportunity] || 'share', 18), h('div', {}, h('b', { text: t(d.ways[i.opportunity] || i.opportunity) }), h('span', { class: 'muted', text: ` · ${i.ref} · ${fmtDate(i.at)}` }),
        h('p', { class: 'frlist__s', text: t(i.repeat ? 'Already introduced: counted once' : STATUS[i.status] || i.status) + (i.update ? ' · ' + i.update : '') }))))) : empty('share', t('Nothing shared yet'), t('Use Share an opportunity to send your first introduction.')), null),
    h('p', { class: 'muted frhelp' }, h('a', { href: '#/support', text: t('Need help? Ask WDOS Help and support') })));
}

/* ---------------------------------------------------------------------------------------- Share an opportunity */
function share(body, d) {
  if (d.friend.status !== 'active') { body.append(empty('share', t('Your participation is paused'), t('Resume in My Friend profile to share opportunities.'))); return; }
  const pick = h('div', { class: 'frpick' }, Object.entries(d.ways).map(([k, l]) => h('button', { class: 'frway', type: 'button', onclick: () => open(k) }, icon(OPP_ICON[k] || 'share', 24), h('span', { text: t(l) }))));
  const pane = h('div', {});
  body.append(h('p', { class: 'lead', text: t('What would you like to share?') }), pick, pane);
  function open(k) {
    pick.querySelectorAll('.frway').forEach((b, i) => b.setAttribute('aria-pressed', String(Object.keys(d.ways)[i] === k)));
    pane.replaceChildren(({ woman: woman, leader: leader, friend: friendInvite, institution: inst, expertise: expert, need: need })[k](d)); pane.scrollIntoView({ block: 'start', behavior: 'smooth' });
  }
}
function linkBox(l, caption, msg) {
  const url = h('input', { class: 'input', readonly: true, value: l.url, 'aria-label': t('Your link') });
  const qr = h('img', { class: 'frqr', alt: t('QR code for your link') }); const dl = h('a', { class: 'btn btn--ghost btn--s', text: t('Download the QR code') });
  qrPng(l.url, caption).then((png) => { qr.src = png; dl.href = png; dl.download = 'Friends of WODDI QR ' + l.code + '.png'; }).catch(() => qr.remove());
  const text = msg ? msg.replace('{link}', l.url) : l.url;
  return h('div', { class: 'frlink' }, field(t('Your link'), url, t('It carries your Friend code only: no personal details are in it.')),
    h('div', { class: 'row' }, h('button', { class: 'btn btn--s', type: 'button', text: t('Copy the message'), onclick: async () => { try { await navigator.clipboard.writeText(text); toast(t('Copied')); } catch { url.select(); } } }),
      h('a', { class: 'btn btn--s btn--ghost', href: 'https://wa.me/?text=' + encodeURIComponent(text), target: '_blank', rel: 'noopener', text: t('Share on WhatsApp') }),
      navigator.share ? h('button', { class: 'btn btn--s btn--ghost', type: 'button', text: t('Share'), onclick: () => navigator.share({ text }).catch(() => {}) }) : null, dl),
    msg ? h('details', {}, h('summary', { text: t('See the message') }), h('p', { class: 'frmsg', text })) : null, qr,
    h('p', { class: 'muted', text: tf('Visits to this link: {1}', l.visits) }));
}
async function qrPng(url, caption) {
  const { default: qrcode } = await import('/js/vendor/qrcode.js');
  const q = qrcode(0, 'M'); q.addData(url); q.make(); const n = q.getModuleCount(); const size = 720, cell = Math.floor((size - 100) / n), off = Math.floor((size - cell * n) / 2);
  const cv = document.createElement('canvas'); cv.width = size; cv.height = size + 90; const x = cv.getContext('2d');
  x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height); x.fillStyle = '#231019';
  for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (q.isDark(r, c)) x.fillRect(off + c * cell, off + r * cell, cell, cell);
  x.fillStyle = '#D4006A'; x.font = '800 32px Inter, Arial, sans-serif'; x.textAlign = 'center'; x.fillText(caption.slice(0, 40), size / 2, size + 40);
  x.fillStyle = '#7CB518'; x.fillRect(0, cv.height - 14, cv.width, 14);
  return cv.toDataURL('image/png');
}
const sample = (d, key, fallback) => { const r = (d.resources || []).find((x) => x.kind === 'sample' && x.title.toLowerCase().includes(key)); return r && r.body.includes('{link}') ? r.body : t(fallback); };

function woman(d) {
  const l = d.links.woman;
  return h('div', { class: 'frpane' }, h('h2', { text: t('Introduce a woman to WGMN or WNNN') }),
    h('p', { text: t('Send her your link. She chooses for herself: WGMN for women aged 30 and above, WNNN for young women aged 18 to 29. Only send it to someone who would welcome it.') }),
    l ? linkBox(l, 'Friends of WODDI', sample(d, 'woman', 'I would love you to join the WODDI women\'s network. WGMN is for women aged 30 and above and WNNN is for young women aged 18 to 29. Register here: {link}')) : null,
    h('hr'), h('h3', { text: t('Or ask WODDI to contact her') }), introForm(d, 'woman', [['network', 'net']], true));
}
function leader(d) {
  const l = d.links.leader; const net = choices('fr-lnet', t('Network'), [['WGMN', 'WGMN'], ['WNNN', 'WNNN']], () => load());
  const cc = h('select', { class: 'input' }, h('option', { value: '', text: t('Choose the country') })); const list = h('div', {});
  api('/friends/openings').then((r) => cc.append(...r.countries.map((c) => h('option', { value: c.code, text: c.name })))).catch(() => {});
  cc.addEventListener('change', load);
  async function load() {
    if (!net.value || !cc.value) return; list.replaceChildren(sk.rows(2));
    try { const r = await api('/friends/openings?' + new URLSearchParams({ network: net.value, country: cc.value }));
      list.replaceChildren(r.openings.length ? h('div', {}, h('p', { class: 'muted', text: t('Open volunteer leadership positions in WDOS today:') }), h('ul', { class: 'frlist' }, r.openings.map((o) => h('li', {}, h('b', { text: o.title }), h('span', { class: 'muted', text: ' · ' + tf('{1} of {2} open', o.open, o.of) })))),
        introForm(d, 'leader', [], true, { network: net.value, country_code: cc.value, positions: r.openings }))
        : empty('tree', t('No open position found'), t('WDOS shows no open country or state position in this network and country today.')));
    } catch (e) { list.replaceChildren(h('p', { class: 'err', text: t(e.message) })); }
  }
  return h('div', { class: 'frpane' }, h('h2', { text: t('Suggest a volunteer leader') }),
    h('p', { text: t('Suggest someone for an open volunteer leadership position. A suggestion is not an appointment: WODDI Field Operations and the network desk consider her.') }),
    net, field(t('Country'), cc), list,
    l ? h('details', {}, h('summary', { text: t('Or send her your volunteer leader link') }), linkBox(l, 'Friends of WODDI', sample(d, 'leader', 'WODDI is looking for volunteer leaders. Register here and choose the position you would like to be considered for: {link}'))) : null);
}
function friendInvite(d) {
  const l = d.links.friend;
  return h('div', { class: 'frpane' }, h('h2', { text: t('Invite another Friend of WODDI') }),
    h('p', { text: t('Send this link to a man or woman, or an organisation, who would like to support WODDI. Their application goes to the Friends registration team.') }),
    l ? linkBox(l, 'Friends of WODDI', sample(d, 'friend', 'Become a Friend of WODDI and help women and young women in your community. Apply here: {link}')) : null);
}
function inst(d) { return h('div', { class: 'frpane' }, h('h2', { text: t('Connect an institution') }), h('p', { text: t('Tell us about an institution that could work with WODDI. The institutional liaison team follows it up.') }), introForm(d, 'institution', [['org_name', 'text', 'Institution name'], ['link_kind', 'kind']], true)); }
function expert(d) { return h('div', { class: 'frpane' }, h('h2', { text: t('Offer expertise') }), h('p', { text: t('Offer your time and skills. The programme team will contact you.') }), introForm(d, 'expertise', [['type', 'etype'], ['subject', 'text', 'Subject'], ['audience', 'text', 'Who it is for (optional)'], ['availability', 'text', 'When you are available (optional)']], false)); }
function need(d) { return h('div', { class: 'frpane' }, h('h2', { text: t('Identify a local need') }), h('p', { class: 'frnote', text: t('Describe the need only. Give no names, family records or photographs of anyone.') }), introForm(d, 'need', [['need_type', 'text', 'What kind of need (for example: training, health, skills)'], ['description', 'area', 'Describe the need']], false, { place: true })); }

function introForm(d, opp, extra, person, opts = {}) {
  const F = {}; const e = said(h('p', { class: 'err', role: 'alert' })); const parts = [];
  for (const [k, type, label] of extra) {
    if (type === 'net') F[k] = choices('fr-i-' + k, t('Which network?'), [['WGMN', t('WGMN: women aged 30 and above')], ['WNNN', t('WNNN: young women aged 18 to 29')]]);
    else if (type === 'kind') F[k] = choices('fr-i-' + k, t('What kind of connection?'), [['friend', t('It could become an Institutional Friend')], ['affiliation', t('It could work with WODDI as a partner')], ['project', t('It could support a project')]]);
    else if (type === 'etype') F[k] = h('select', { class: 'input' }, [['mentoring', 'Mentoring'], ['teaching', 'Teaching or training'], ['media', 'Media'], ['technical', 'Technical support'], ['other', 'Other']].map(([v, l]) => h('option', { value: v, text: t(l) })));
    else F[k] = h(type === 'area' ? 'textarea' : 'input', { class: 'input', rows: 3 });
    parts.push(type === 'net' || type === 'kind' ? F[k] : field(t(label || (type === 'etype' ? 'Type of help' : k)), F[k]));
  }
  if (opp === 'leader') { F.position = h('select', { class: 'input' }, h('option', { value: '', text: t('Choose the position') }), opts.positions.map((o) => h('option', { value: o.code, text: o.title }))); F.place = h('input', { class: 'input' }); parts.push(field(t('Position'), F.position), field(t('State or area (optional)'), F.place)); }
  if (opp !== 'leader' && opp !== 'woman') {
    F.country = h('select', { class: 'input' }, h('option', { value: '', text: t(opts.place ? 'Choose the country' : 'Country (optional)') })); api('/friends/openings').then((r) => F.country.append(...r.countries.map((c) => h('option', { value: c.code, text: c.name })))).catch(() => {});
    F.place = h('input', { class: 'input' }); parts.push(h('div', { class: 'row row--2' }, field(t('Country'), F.country), field(t(opts.place ? 'Town, community or area' : 'Town or area (optional)'), F.place)));
  }
  if (person) {
    F.consent = h('input', { type: 'checkbox' }); F.cn = h('input', { class: 'input', autocomplete: 'off' }); F.ce = h('input', { class: 'input', type: 'email', inputmode: 'email', autocapitalize: 'none' }); F.cp = h('input', { class: 'input', type: 'tel', inputmode: 'tel' });
    const who = h('div', { hidden: true }, field(t(opp === 'institution' ? 'Contact person' : 'Her name'), F.cn), h('div', { class: 'row row--2' }, field(t('Email (optional)'), F.ce), field(t('Phone (optional)'), F.cp)));
    F.consent.addEventListener('change', () => { who.hidden = !F.consent.checked; });
    parts.push(h('label', { class: 'choice' }, F.consent, h('span', { text: t(opp === 'institution' ? 'The contact person has agreed that WODDI may contact them.' : 'She has agreed that WODDI may contact her, and I can give her details.') })), who);
  }
  F.note = h('textarea', { class: 'input', rows: 2 }); parts.push(field(t('Note for Headquarters (optional)'), F.note));
  const b = h('button', { class: 'btn', type: 'submit', text: t('Send to Headquarters') });
  const f = h('form', { class: 'frform', novalidate: true }, ...parts, e, b);
  f.addEventListener('submit', async (ev) => {
    ev.preventDefault(); e.textContent = ''; b.disabled = true;
    const v = (x) => (x ? x.value : '');
    const bodyData = { opportunity: opp, role: d.friend.id, network: opts.network || v(F.network), country_code: opts.country_code || v(F.country), place: v(F.place), position: v(F.position), note: v(F.note),
      consent: F.consent ? F.consent.checked : false, contact_name: v(F.cn), contact_email: v(F.ce), contact_phone: v(F.cp) };
    for (const k of Object.keys(F)) if (!(k in bodyData)) bodyData[k] = v(F[k]);
    try { const r = await api('/friends/intros', bodyData);
      f.replaceWith(h('div', { class: 'frreceipt', role: 'status' }, icon('check', 26), h('h3', { text: r.repeat ? t('Thank you. Headquarters already has this introduction.') : t('Thank you. Sent to Headquarters.') }), h('p', {}, h('b', { text: r.ref }), ' · ', tf('Desk: {1}', t(r.desk))), h('p', { class: 'muted', text: t('You can follow it on your dashboard. Headquarters does not share decisions about the people you introduce.') }), h('a', { class: 'btn btn--ghost', href: tabHref(''), text: t('Back to my dashboard') })));
    } catch (ex) { e.textContent = t(ex.message); b.disabled = false; }
  });
  return f;
}

function resources(body, d) {
  const rs = d.resources || [];
  const sec = (kind, title) => { const list = rs.filter((r) => r.kind === kind); return list.length ? card(t(title), null, h('div', { class: 'frres' }, list.map((r) => h('details', {}, h('summary', { text: r.title }),
    r.body ? h('p', { class: 'frmsg', text: r.body }) : null, r.body ? h('button', { class: 'btn btn--s btn--ghost', type: 'button', text: t('Copy'), onclick: () => navigator.clipboard.writeText(r.body).then(() => toast(t('Copied'))).catch(() => {}) }) : null,
    r.url ? h('a', { class: 'btn btn--s', href: r.url, target: '_blank', rel: 'noopener', text: t('Open') }) : null, r.file_id ? h('a', { class: 'btn btn--s', href: '/api/files/' + r.file_id, text: t('Download') }) : null)))) : null; };
  const any = rs.length;
  body.append(any ? h('div', {}, sec('sample', 'Sample messages'), sec('guide', 'Guides'), sec('link', 'Useful links')) : empty('book', t('Guides are being prepared'), t('Headquarters will add sample messages and guides here.')),
    card(t('Recording consent'), null, h('p', { text: t('Before you share anyone\'s details, ask them. Tick the consent box only when they have agreed. For a local need, never share names or photographs.') }), null));
}

function profile(body, d) {
  const act = (path, label, cls = 'btn btn--ghost') => { let armed = false; const b = h('button', { class: cls, type: 'button', text: t(label), onclick: async () => {
    if (path !== 'resume' && !armed) { armed = true; b.textContent = t('Press again to confirm'); setTimeout(() => { armed = false; b.textContent = t(label); }, 5000); return; }
    try { await api('/friends/me/' + path, { role: d.friend.id }); toast(t('Done')); if (path === 'withdraw') location.hash = '#/friends'; else go(location.hash, true); } catch (e) { toast(t('Not changed'), e.message, 'bad'); } } }); return b; };
  body.append(card(t('My Friend profile'), null, h('div', { class: 'frprof' },
      h('p', {}, h('b', { text: tf('Friend ID {1}', d.friend.code) })),
      h('p', { text: t('To correct your name, phone number or language, open Settings. To correct an organisation\'s details, write to Headquarters quoting your Friend ID.') }),
      h('div', { class: 'row' }, h('a', { class: 'btn', href: '#/settings', text: t('Open Settings') }), h('a', { class: 'btn btn--ghost', href: '#/friends', text: t('My application') }))), null),
    card(t('Pause or withdraw'), t('Your other WODDI roles stay as they are.'), h('div', { class: 'row' },
      d.friend.status === 'active' ? act('pause', 'Pause my participation') : act('resume', 'Resume my participation', 'btn'),
      act('withdraw', 'Withdraw from Friends of WODDI', 'btn btn--ghost')), null),
    card(t('Help'), null, h('div', {}, h('p', { text: t('Ask WDOS Help and support. If it cannot answer, it sends your question to the right person at WODDI Headquarters. Never send a password in a message.') }), h('a', { class: 'btn btn--s', href: '#/support', text: t('Open Help and support') })), null));
}
