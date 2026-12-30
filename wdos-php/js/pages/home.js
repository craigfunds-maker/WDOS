/* A member's home: her membership, what is left to set up, and the latest from HQ. */
import { countdownCard } from '../flier.js';
import { birthdayAsk } from '../birthday.js';
import { birthdayCard } from '../bdaycard.js';
import { photoNudge } from '../photoask.js';
import { h, t as tr, tf, icon, avatar, flag, netTag, card, sk, empty, ago, greeting, fmtDate, NETS, inspCard, toast, choices, roleOptions } from '../ui.js';
import { bio } from '../api.js';
import { pushNudge } from '../pushnudge.js';
import { goodMotherCard } from '../goodmother.js';
import { api, pushState } from '../api.js';
import { app, refreshUser, go as reload } from '../app.js';

import { liveCards } from '../livecard.js';      // v109.121
export async function render(root) {
  const u = app.user; const net = NETS[u.network] || NETS.WGMN;
  root.append(h('section', { class: 'hero' }, avatar(u, 76), h('div', { class: 'grow' }, h('h1', { class: 'display', text: tf('{1}, {2}', greeting(), u.first_name) }), h('p', { text: net.name }),
    h('div', { class: 'hero__meta' }, flag(u.country_code), netTag(u.network), u.member_no ? h('span', { class: 'tag num', text: u.member_no }) : null, h('span', { class: 'tag', text: [u.state_region, u.country].filter(Boolean).join(', ') }), h('span', { class: 'tag', text: 'Member since ' + fmtDate(u.created_at, { month: 'short', year: 'numeric' }) }))),
    h('img', { class: 'hero__disc', src: net.disc, alt: '' })));
  if (u.todo && u.todo.activation) root.append(h('section', { class: 'card nudge' }, h('div', { class: 'card__body', style: 'display:flex;gap:16px;align-items:center;flex-wrap:wrap' }, h('div', { class: 'grow' }, h('b', { text: 'My Activation' }), h('p', { class: 'muted', style: 'margin:4px 0 0', text: 'You are being considered for a volunteer leadership position. Continue your activation from where you stopped.' })), h('a', { class: 'btn', href: '#/activation', text: 'Open my activation' }))));
  root.append(liveCards());      // v109.121: WDOS Live meetings she is invited to, with the countdown
  /* v109.115: a woman a serving leader brought in before leaders' links made leaders: she takes up the leadership seat she was brought for */
  if (!(u.todo && u.todo.activation)) { const offerBox = h('div'); root.append(offerBox); api('/activation/offer').then((r) => { if (r.offer) offerBox.replaceChildren(leadOffer(r.offer, u)); }).catch(() => {}); }
  /* the member's own dashboard: chapter, journey, referrals, learning */
  const tiles = h('div', { class: 'row row--4' }); root.append(tiles);
  const tile = (ic, label, value, foot, href, ext) => h('a', { class: 'card kpi kpi--link', href, ...(ext ? { target: '_blank', rel: 'noopener' } : {}) }, h('div', { class: 'kpi__label' }, icon(ic, 17), h('span', { text: label })), h('div', { class: 'kpi__value', style: String(value).length > 6 ? 'font-size:21px;line-height:1.25;letter-spacing:0' : '', text: String(value) }), h('div', { class: 'kpi__foot' }, h('span', { text: foot })));
  const jr = u.journey; const paintTiles = (ref) => tiles.replaceChildren(
    tile('users', 'My chapter', u.chapter ? u.chapter.name : 'Pending', u.chapter ? (Number(u.chapter.members) === 1 ? tr('1 woman in your chapter') : tf('{1} women in your chapter', u.chapter.members)) : 'Open to see what is needed', '#/chapter'),
    tile('route', 'Seven-day journey', jr ? (jr.status === 'active' ? 'Active' : `${jr.done}/${jr.total}`) : 'Active', jr ? (jr.status === 'active' ? 'You completed your seven days' : 'Steps completed') : 'Member before the journey began', '#/journey'),
    tile('send', 'Referral progress', ref ? `${ref.registered}/${ref.target}` : '0/3', ref ? tf('{1} completed their seven days', ref.verified) : 'Invite three women', '#/invite'),
    tile('book', 'Learning', 'Personal development', '12 courses with a certificate', '#/courses'));
  root.append(h('a', { class: 'card nudge', href: '#/community', style: 'text-decoration:none;color:inherit' }, h('div', { class: 'card__body', style: 'display:flex;gap:14px;align-items:center' }, h('div', { class: 'nrow__ico' }, icon('spark', 18)), h('div', { class: 'grow' }, h('b', { text: 'WODDI Community' }), h('p', { class: 'muted', style: 'margin:2px 0 0', text: 'Your chapter, your network at every level, topic circles and events.' })))));
  paintTiles(null); api('/my/referrals').then((d) => paintTiles(d.referrals)).catch(() => {});
  if (jr && jr.status !== 'active') root.append(h('section', { class: 'card nudge' }, h('div', { class: 'card__body', style: 'display:flex;gap:16px;align-items:center;flex-wrap:wrap' }, h('div', { class: 'grow' }, h('b', { text: 'Your next step is ready' }), h('p', { class: 'muted', style: 'margin:4px 0 0', text: 'One short step each day for seven days. You can read it or listen to it.' })), h('a', { class: 'btn', href: '#/journey', text: 'Continue my seven days' }))));
  const LN = { ar: 'Arabic', en: 'English', fr: 'French', pt: 'Portuguese', sw: 'Swahili' };
  const go = (label, href, done) => h('a', { class: 'list__link', href }, h('span', { class: 'step__dot' + (done ? ' is-done' : ''), style: done ? 'background:var(--lime);color:#12210A;border-color:transparent' : '' }, done ? icon('check', 15) : null), h('div', { class: 'grow' }, h('b', { text: label })), h('span', { class: 'btn btn--ghost btn--s', text: 'Open' }));
  root.append(h('div', { class: 'row row--2' },
    card('Your next steps', null, h('div', { class: 'list' }, go('Continue your seven-day journey', '#/journey', jr ? jr.status === 'active' : true), go('Invite three friends to join WODDI', '#/invite', false), go('Visit your chapter community', '#/community', false)), h('span', { class: 'tag tag--wgmn', text: 'Priority' })),
    h('div', { style: 'display:grid;gap:18px;align-content:start' },
      card('My membership', null, h('div', { class: 'kv' }, [['Network', u.network], ['Role', u.seat ? u.seat.title : u.volunteer ? 'Member and volunteer' : 'Member'], ['Chapter', u.chapter ? u.chapter.name : 'Pending placement'], ['Language', LN[u.lang] || 'English'], ['Status', jr && jr.status !== 'active' ? 'On your seven days' : 'Active'], ['Person ID', u.person_id]].map(([a, b]) => h('div', {}, h('span', { text: a }), h('b', { text: b || '' }))))),
      card('Quick links', null, h('div', { class: 'list' }, go('Personal development courses', '#/courses', false), go('WODDI Community', '#/community', false), go('Chapters in my community', '#/chapter', false), go('Need help? Write to WODDI HQ', '#/messages/new', false))))));
  /* Volunteering: every member can say she wants to volunteer, or which leadership role interests her. It records interest; WODDI HQ appoints. */
  if (!u.seat) { const vol = choices('vol-choice', 'Would you like to volunteer with WODDI?', [u.volunteer ? null : ['', 'Not now. I am a member'], ['volunteer', 'Yes, I want to volunteer in my chapter'], ['lead', 'Yes, and I am interested in a leadership role']], (v) => { roleBox.hidden = v !== 'lead'; });
    const role = h('select', { class: 'input', id: 'vol-role', style: 'max-width:420px;font-size:15px' }, h('option', { value: '', text: 'Choose a role' })); const roleBox = h('label', { class: 'field', for: 'vol-role', hidden: true }, h('span', { text: 'Which role are you interested in?' }), role);
    const cur = u.volunteer_interest || ''; vol.value = cur === '' ? (u.volunteer ? 'volunteer' : '') : cur === 'volunteer' ? 'volunteer' : 'lead';
    api('/public/volunteer-roles').then((r) => { role.append(...roleOptions(r.roles, u.network)); if (vol.value === 'lead') { role.value = cur; roleBox.hidden = false; } }).catch(() => {});
    root.append(card('Volunteer with WODDI', 'Tell WODDI if you would like to volunteer, and in which role', h('div', { style: 'display:grid;gap:12px' }, u.volunteer ? h('p', { class: 'okmsg', style: 'margin:0' }, h('span', { text: 'You are a WODDI volunteer. Your development assignments are in your task list.' }), ' ', h('a', { href: '#/tasks', text: 'Open my assignments' })) : null, vol, roleBox,
      h('small', { class: 'muted', text: 'This records your interest. WODDI Headquarters appoints leaders after you are an active member.' }),
      h('div', {}, h('button', { class: 'btn', type: 'button', onclick: async () => { if (vol.value === 'lead' && !role.value) { toast('Choose a role', 'Choose the leadership role you are interested in.', 'bad'); role.focus(); return; } try { await api('/me/volunteer-role', { choice: vol.value === 'lead' ? role.value : vol.value }); await refreshUser(); toast('Your choice has been saved', vol.value ? 'Thank you. WODDI has recorded your choice.' : 'You are recorded as a member.', 'ok'); reload(location.hash); } catch (e) { toast('That did not save', e.message, 'bad'); } } }, 'Save my choice')))));
  }
  root.append(countdownCard(), pushNudge());
  if (u.network === 'WGMN' && u.country_code) root.append(goodMotherCard(u.country_code, u.country));
  const today = h('div', { hidden: true }); root.insertBefore(today, root.children[1] || null);   // v109.22: under the greeting, where she sees it first
  api('/inspiration/today?lang=' + document.documentElement.lang).then((r) => { const cs = r.cards && r.cards.length ? r.cards : (r.card ? [r.card] : []); if (cs.length) { today.hidden = false; today.style.cssText = 'display:grid;gap:16px'; cs.forEach((c) => today.append(inspCard(c))); } }).catch(() => {});
  if (!u.dob) today.after(birthdayAsk());
  today.before(birthdayCard(), photoNudge(u));   // v109.44: her birthday card on the day; the photo card until she adds one
  const steps = h('div', { class: 'steps' }, sk.rows(3)); const news = h('div', {}, sk.rows(3));
  root.append(h('div', { class: 'row row--2' }, card('Finish setting up', 'Three things that help your leaders reach you', steps), card('From WODDI HQ', 'Announcements for your network', news, h('a', { class: 'btn btn--ghost btn--s', href: '#/announcements', text: 'All announcements' }))));
  const [push, creds, ann] = await Promise.all([pushState().catch(() => 'off'), api('/webauthn/credentials').catch(() => ({ credentials: [] })), api('/announcements').catch(() => ({ items: [] }))]);
  const step = (done, title, text) => h('a', { class: 'step' + (done ? ' is-done' : ''), href: '#/settings' }, h('span', { class: 'step__dot' }, icon('check', 15)), h('div', {}, h('b', { text: title }), h('div', { class: 'faint', style: 'font-size:13.5px', text })));
  steps.replaceChildren(
    step(u.has_photo, 'Add your photograph', u.has_photo ? 'Done. Your leaders can recognise you.' : 'So your leaders and HQ can recognise you.'),
    step(push === 'on', 'Switch on notifications', push === 'on' ? 'Done on this device.' : push === 'unsupported' ? 'Not available in this browser. On iPhone, add WDOS to the Home Screen.' : 'Get announcements on this phone even when WDOS is closed.'),
    step(creds.credentials.length > 0, tf('Set up {1} sign-in', tr(bio().name)), creds.credentials.length ? 'Done. Sign in without typing a password.' : tf('Sign in with {1} next time.', tr(bio().name))));
  news.replaceChildren(ann.items.length ? h('div', { class: 'list reveal' }, ann.items.slice(0, 4).map((a) => h('a', { class: 'list__link', href: '#/announcements/' + a.id }, h('div', { class: 'nrow__ico' }, icon('megaphone', 18)), h('div', { class: 'grow' }, h('b', { text: a.title }), h('small', { text: ago(a.created_at) })))))
    : empty('megaphone', 'No announcements yet', 'When WODDI HQ writes to your network, you will read it here and get a notification.'));
}

/** v109.115: the volunteer leadership invitation, for a woman a serving leader brought in. She chooses her position and is appointed at once when the seat is free (v109.138). */
function leadOffer(o, u) {
  const pos = h('select', { class: 'input', id: 'lo-pos' }, h('option', { value: '', text: tr('Choose the position') }), ...roleOptions(o.positions, u.network));
  const lga = h('input', { class: 'input', id: 'lo-lga', maxlength: 120, value: o.lga || '' }); const comm = h('input', { class: 'input', id: 'lo-comm', maxlength: 120, value: o.community || '' });
  const place = h('div', { class: 'grid2', hidden: true }, h('label', { class: 'field', for: 'lo-lga' }, h('span', { text: tr('Your LGA or district') }), lga), h('label', { class: 'field', for: 'lo-comm' }, h('span', { text: tr('Your community or ward') }), comm));
  pos.addEventListener('change', () => { const p = o.positions.find((x) => x.code === pos.value); place.hidden = !p || !['lga', 'community_cluster', 'chapter'].includes(p.level); });
  const err = h('p', { class: 'err', role: 'alert' });
  const btn = h('button', { class: 'btn', type: 'button', onclick: async () => { err.textContent = ''; if (!pos.value) { err.textContent = tr('Choose the position you are joining for.'); pos.focus(); return; }
    btn.disabled = true; try { await api('/activation/offer', { position: pos.value, lga: lga.value, community: comm.value }); toast(tr('Thank you for joining as a volunteer leader'), tr('When the seat is free, WDOS appoints you at once. If a serving leader holds it, WODDI HQ places you and tells you.'), 'ok'); await refreshUser().catch(() => {}); location.hash = '#/'; } catch (e) { err.textContent = e.message; btn.disabled = false; } } }, tr('Join as a volunteer leader'));
  return h('section', { class: 'card nudge' }, h('div', { class: 'card__body', style: 'display:grid;gap:12px' },
    h('b', { text: tr('You are invited to serve as a volunteer leader') }),
    h('p', { class: 'muted', style: 'margin:0', text: tf('{1} ({2}) brought you into WODDI as a volunteer leader. Choose the position you are joining for. When the seat is free, WDOS appoints you at once.', o.referrer, o.referrer_title) }),
    h('label', { class: 'field', for: 'lo-pos' }, h('span', { text: tr('Position you are joining for') }), pos), place, err, h('div', {}, btn)));
}
