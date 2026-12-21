/* Settings: profile and photograph, password, fingerprint devices, notifications on this device and per type, theme. */
import { h, t, tf, icon, avatar, card, sk, toast, agoIn, theme, ambience, AMBIENCES, langPicker, chime, soundOn } from '../ui.js';
import { api, squarePhoto, fingerprintSupported, fingerprintEnroll, deviceLabel, pushState, pushEnable, pushDisable, bio } from '../api.js';
import { app, refreshUser, setLanguage } from '../app.js';
import { sendTest } from '../pushnudge.js';
import { isIos, isInstalled } from '../api.js';

const sw = (checked, onchange, label) => { const i = h('input', { type: 'checkbox', 'aria-label': label }); i.checked = !!checked; i.addEventListener('change', () => onchange(i.checked, i)); return h('label', { class: 'switch' }, i, h('i')); };

export async function render(root) {
  const u = app.user;
  /* profile */
  const pic = h('div', {}, avatar(u, 84)); const file = h('input', { type: 'file', accept: 'image/*', hidden: true });
  file.addEventListener('change', async () => { if (!file.files[0]) return; try { const data = await squarePhoto(file.files[0]); const r = await api('/me/photo', { data }); await refreshUser(); app.user._v = r.v; pic.replaceChildren(avatar(app.user, 84)); toast('Photograph saved', '', 'ok'); } catch (e) { toast('Photograph not saved', e.message, 'bad'); } file.value = ''; });
  const f = { first_name: h('input', { class: 'input', id: 's-fn', value: u.first_name, maxlength: 80 }), last_name: h('input', { class: 'input', id: 's-ln', value: u.last_name, maxlength: 80 }), phone: h('input', { class: 'input', id: 's-ph', type: 'tel', value: u.phone, maxlength: 24, disabled: !!u.email_is_phone }), lga: h('input', { class: 'input', id: 's-lga', value: u.lga, maxlength: 120 }), community: h('input', { class: 'input', id: 's-com', value: u.community, maxlength: 120 }), ward: h('input', { class: 'input', id: 's-ward', value: u.ward || '', maxlength: 120 }) };
  const dobIn = h('input', { class: 'input', id: 's-dob', type: 'date', value: u.dob || '', disabled: !!u.dob, max: new Date(Date.now() - 18 * 365.25 * 864e5).toISOString().slice(0, 10) });   // v109.22
  const pBtn = h('button', { class: 'btn', type: 'submit', text: 'Save changes' });
  /* v109.37: country and state, only while they are missing (so WDOS can count her and place her in a chapter) */
  const needPlace = !u.is_hq && !u.is_envoy && (!u.country_code || !String(u.state_region || '').trim());
  const cSel = h('select', { class: 'input', id: 's-country' }, h('option', { value: '', text: t('Choose your country') })), sSel = h('select', { class: 'input', id: 's-state' }, h('option', { value: '', text: t('Choose your state or region') }));
  if (needPlace) {
    const states = async (cid) => { sSel.replaceChildren(h('option', { value: '', text: t('Choose your state or region') })); if (!cid) return; try { const r = await api('/geo/children/' + cid); sSel.append(...r.units.map((x) => h('option', { value: x.id, text: x.name }))); } catch { /* none */ } };
    api('/geo/countries').then((r) => { cSel.append(...r.countries.map((c) => h('option', { value: c.id, text: c.name }))); const mine = r.countries.find((c) => c.code === u.country_code); if (mine) { cSel.value = mine.id; cSel.disabled = true; states(mine.id); } }).catch(() => {});
    cSel.addEventListener('change', () => states(cSel.value));
  }
  const placeBox = needPlace ? h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('b', { text: t('Where you live') }), h('small', { class: 'muted', text: t('Add your country and state so WODDI can count you in your country and place you in a chapter near you.') }),
    h('div', { class: 'grid2' }, h('label', { class: 'field', for: 's-country' }, h('span', { text: t('Country') }), cSel), h('label', { class: 'field', for: 's-state' }, h('span', { text: t('State or region') }), sSel))) : null;
  const pForm = h('form', { style: 'display:grid;gap:16px' }, h('div', { class: 'photo' }, pic, h('div', {}, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => file.click() }, icon('camera', 16), u.has_photo ? 'Change photograph' : 'Add photograph'), h('div', { class: 'faint', style: 'font-size:13px;margin-top:6px', text: 'A clear photo of your face. It is cropped to a square.' })), file),
    h('div', { class: 'grid2' }, h('label', { class: 'field', for: 's-fn' }, h('span', { text: 'First name' }), f.first_name), h('label', { class: 'field', for: 's-ln' }, h('span', { text: 'Surname' }), f.last_name), h('label', { class: 'field', for: 's-ph' }, h('span', { text: u.email_is_phone ? 'Phone (you sign in with it)' : 'Phone' }), f.phone, u.email_is_phone ? h('small', { text: 'To change the number you sign in with, write to WODDI HQ from Help.' }) : null), u.is_envoy ? null : h('label', { class: 'field', for: 's-dob' }, h('span', { text: 'Date of birth' }), dobIn, h('small', { text: u.dob ? 'To correct it, write to WODDI HQ from Help.' : 'Add it so WODDI can celebrate you on your birthday.' })), u.email_is_phone ? null : h('label', { class: 'field' }, h('span', { text: 'Email' }), h('input', { class: 'input', value: u.email, disabled: true })),
      u.is_envoy && u.designation ? h('div', { class: 'field' }, h('span', { text: 'Designation' }), h('div', { class: 'input', style: 'display:flex;align-items:center', text: u.designation }), h('small', { text: 'Set by WODDI HQ.' })) : null,
      (u.is_hq && !u.network) || u.is_envoy ? null : h('label', { class: 'field', for: 's-lga' }, h('span', { text: u.diaspora ? 'City' : 'LGA or district' }), f.lga), (u.is_hq && !u.network) || u.is_envoy ? null : h('label', { class: 'field', for: 's-com' }, h('span', { text: u.diaspora ? 'Community cluster (ward, optional)' : 'Community cluster (ward)' }), f.community), (u.is_hq && !u.network) || u.is_envoy ? null : h('label', { class: 'field', for: 's-ward' }, h('span', { text: 'Chapter' }), f.ward, h('small', { text: 'The chapter you chose, or your polling unit where it is listed.' })), u.is_envoy ? null : h('div', { class: 'field' }, h('span', { text: 'WODDI Person ID' }), h('div', { class: 'input num', style: 'display:flex;align-items:center', text: u.person_id || '' }), h('small', { text: 'One number for you across WDOS, the Community and the Institute.' }))),
    placeBox, h('div', {}, pBtn));
  pForm.addEventListener('submit', async (e) => { e.preventDefault(); pBtn.disabled = true; try { if (!u.dob && dobIn.value) await api('/me/birthday', { dob: dobIn.value }); await api('/me', { ...Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v.value])), ...(needPlace ? { country_id: Number(cSel.value) || 0, state_id: Number(sSel.value) || 0 } : {}) }); await refreshUser(); toast('Changes saved', '', 'ok'); } catch (ex) { toast('Not saved', ex.message, 'bad'); } pBtn.disabled = false; });

  /* password */
  const cur = h('input', { class: 'input', id: 's-cur', type: 'password', autocomplete: 'current-password' }), nw = h('input', { class: 'input', id: 's-new', type: 'password', autocomplete: 'new-password', minlength: 6 });
  const pwMsg = h('p', { class: 'err', role: 'alert' }); const pwBtn = h('button', { class: 'btn btn--quiet', type: 'submit', text: u.has_password ? 'Change password' : 'Set a password' });
  const pwForm = h('form', { style: 'display:grid;gap:14px' }, u.must_change_password ? h('p', { class: 'okmsg', text: 'You signed in with a temporary password from HQ. Choose your own now.' }) : null,
    u.has_password ? h('label', { class: 'field', for: 's-cur' }, h('span', { text: u.must_change_password ? 'Temporary password' : 'Current password' }), cur) : h('p', { class: 'muted', style: 'font-size:14px', text: 'You joined with Google. Setting a password lets you also sign in with your email.' }),
    h('label', { class: 'field', for: 's-new' }, h('span', { text: 'New password' }), nw, h('small', { text: 'At least 6 letters or numbers. If you forget it, sign in with your fingerprint and choose a new one here; the current one is then not needed.' })), pwMsg, h('div', {}, pwBtn));
  pwForm.addEventListener('submit', async (e) => { e.preventDefault(); pwMsg.textContent = ''; pwBtn.disabled = true; try { await api('/me/password', { current_password: cur.value, new_password: nw.value }); cur.value = nw.value = ''; await refreshUser(); toast('Password changed', '', 'ok'); } catch (ex) { pwMsg.textContent = ex.message; } pwBtn.disabled = false; });

  /* fingerprint */
  const fpList = h('div', {}, sk.rows(1)); const fpMsg = h('p', { class: 'err', role: 'alert' });
  const loadFp = async () => { const r = await api('/webauthn/credentials').catch(() => ({ credentials: [] })); fpList.replaceChildren(r.credentials.length ? h('div', { class: 'list' }, r.credentials.map((c) => h('div', {}, h('div', { class: 'nrow__ico' }, icon(bio().icon, 18)), h('div', { class: 'grow' }, h('b', { text: c.label }), h('small', { text: tf('Added {1}', agoIn(c.created_at)) + (c.last_used_at ? ', last used ' + agoIn(c.last_used_at) : ', not used yet') })), h('button', { class: 'btn btn--ghost btn--s', onclick: async () => { await api(`/webauthn/credentials/${c.id}/delete`, {}); loadFp(); } }, 'Remove'))))
    : h('p', { class: 'muted', style: 'font-size:14px', text: tf('No device is set up yet. Add this one to sign in with {1} instead of a password.', t(bio().name)) })); };
  const fpBtn = h('button', { class: 'btn btn--quiet', type: 'button', disabled: !fingerprintSupported(), onclick: async () => { fpMsg.textContent = ''; fpBtn.disabled = true; try { await fingerprintEnroll(deviceLabel()); toast(tf('{1} sign-in is on', t(bio().name)), tf('Use "Sign in with {1}" next time on this device.', t(bio().name)), 'ok'); loadFp(); } catch (e) { fpMsg.textContent = e.name === 'NotAllowedError' ? tf('Setup was cancelled, or this device has no {1} or screen lock set.', t(bio().name)) : e.name === 'InvalidStateError' ? 'This device is already set up.' : e.message; } fpBtn.disabled = false; } }, icon(bio().icon, 18), tf('Set up {1} on this device', t(bio().name)));
  const security = h('div', { style: 'display:grid;gap:22px' }, pwForm, h('div', { style: 'display:grid;gap:12px;border-top:1px solid var(--line-soft);padding-top:18px' }, h('b', { text: tf('{1} sign-in', t(bio().name)) }), fpList, fpMsg, h('div', {}, fpBtn), fingerprintSupported() ? null : h('small', { class: 'faint', text: tf('This browser does not support {1} sign-in.', t(bio().name)) })));

  /* notifications */
  const devRow = h('div', {}, sk.rows(1)); const prefs = h('div', {}, sk.rows(4));
  const paintDevice = async () => {
    const st = await pushState();
    const text = { on: 'On for this device', off: 'Off for this device', blocked: 'Blocked in this browser. Allow notifications from the padlock beside the address.', unsupported: isIos() && !isInstalled() ? 'On an iPhone, notifications only reach an installed app. Tap the Share button, choose Add to Home Screen, open WDOS from the new icon, then switch notifications on there.' : 'Not available in this browser.' }[st];
    devRow.replaceChildren(h('div', { style: 'display:flex;gap:14px;align-items:center;flex-wrap:wrap' }, h('div', { class: 'nrow__ico' }, icon('bell', 18)), h('div', { style: 'flex:1;min-width:180px' }, h('b', { text: 'Phone and desktop notifications' }), h('div', { class: 'faint', style: 'font-size:13.5px', text })),
      st === 'on' || st === 'off' ? sw(st === 'on', async (on, input) => { try { if (on) await pushEnable(app.config.vapid); else await pushDisable(); } catch (e) { toast('Notifications not switched on', e.message, 'bad'); input.checked = false; } paintDevice(); }, 'Notifications on this device') : null,
      st === 'on' ? h('button', { class: 'btn btn--ghost btn--s', onclick: async (e) => { e.currentTarget.disabled = true; try { const r = await sendTest(); if (r.devices.some((d) => d.gone)) paintDevice(); } catch (ex) { toast('Test not sent', ex.message, 'bad'); } e.target.disabled = false; } }, 'Send a test') : null));
  };
  const loadPrefs = async () => { const r = await api('/notifications/prefs');
    prefs.replaceChildren(h('div', { class: 'prefrow prefhead' }, h('span', { text: 'Tell me about' }), h('span', { text: 'In app' }), h('span', { text: 'Push' })), ...r.prefs.map((p) => { const st = { in_app: p.in_app, push: p.push }; const save = () => api('/notifications/prefs', { kind: p.kind, ...st }).catch((e) => toast('Not saved', e.message, 'bad'));
      return h('div', { class: 'prefrow' }, h('span', { text: p.label }), p.kind === 'account' ? h('span', { class: 'faint', style: 'font-size:12.5px', text: 'Always' }) : sw(p.in_app, (v) => { st.in_app = v; save(); }, p.label + ' in the app'), sw(p.push, (v) => { st.push = v; save(); }, p.label + ' by push')); }),
      r.push_configured ? null : h('p', { class: 'faint', style: 'font-size:13px;margin-top:10px', text: 'Push keys are not set on the server yet, so only in-app notifications are being delivered.' })); };

  /* appearance */
  const soundBox = h('input', { type: 'checkbox', id: 's-sound' }); soundBox.checked = soundOn(); soundBox.addEventListener('change', () => { try { localStorage.setItem('wdos.sound', soundBox.checked ? 'on' : 'off'); } catch { /* private mode */ } if (soundBox.checked) chime(true); });
  const soundRow = h('div', { style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' }, h('label', { class: 'check', for: 's-sound', style: 'flex:1;min-width:220px' }, soundBox, h('span', { text: 'Play the WDOS sound when something new arrives while WDOS is open' })), h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => chime(true) }, icon('volume', 16), 'Hear it'));
  const themeSeg = h('div', { class: 'seg', role: 'group', 'aria-label': 'Theme' }, [['dark', 'Dark', 'moon'], ['light', 'Light', 'sun']].map(([v, l, ic]) => h('button', { type: 'button', 'aria-pressed': String(theme.get() === v), style: 'display:inline-flex;gap:8px;align-items:center', onclick: (e) => { theme.set(v); themeSeg.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b === e.currentTarget))); } }, icon(ic, 16), l)));

  /* v109.40: the mood of her workspace */
  const ambGrid = h('div', { class: 'ambgrid', role: 'group', 'aria-label': t('Ambience') }, AMBIENCES.map((a) => h('button', { type: 'button', class: 'amb', 'data-k': a.k, 'aria-pressed': String(ambience.get() === a.k),
    onclick: () => { ambience.set(a.k); ambGrid.querySelectorAll('.amb').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.k === a.k))); } },
    h('span', { class: 'amb__sw', style: `background:radial-gradient(120% 120% at 0 0, ${a.tint}55, transparent 60%), radial-gradient(120% 120% at 100% 100%, ${a.tint2}40, transparent 60%), ${theme.get() === 'light' ? a.light : a.dark}` }, h('i'), h('i', { style: 'background:' + a.tint2 })),
    h('span', { class: 'amb__name', text: t(a.name) }), h('span', { class: 'amb__desc', text: t(a.desc) }))));
  const motifBox = h('input', { type: 'checkbox', id: 's-motif' }); motifBox.checked = ambience.motif(); motifBox.addEventListener('change', () => ambience.setMotif(motifBox.checked));
  const ambCard = card('Ambience', 'Choose the mood of your workspace. Only you see it, on this device.', h('div', { style: 'display:grid;gap:14px' }, ambGrid,
    h('label', { class: 'check', for: 's-motif' }, motifBox, h('span', { text: t('Show a soft pattern in the background') }))));
  window.addEventListener('wdos:theme', () => ambGrid.querySelectorAll('.amb').forEach((b) => { const a = AMBIENCES.find((x) => x.k === b.dataset.k); b.firstChild.style.background = `radial-gradient(120% 120% at 0 0, ${a.tint}55, transparent 60%), radial-gradient(120% 120% at 100% 100%, ${a.tint2}40, transparent 60%), ${theme.get() === 'light' ? a.light : a.dark}`; }));
  root.append(h('div', { class: 'setgrid' }, card('Your profile', u.member_no ? 'Membership number ' + u.member_no : null, pForm), card('Sign-in and security', null, security),
    card('Notifications', 'Choose what reaches you, and where', h('div', { style: 'display:grid;gap:16px' }, devRow, soundRow, prefs)), ambCard, card('Appearance', 'Saved on this device', h('div', { style: 'display:grid;gap:16px' }, themeSeg, h('label', { class: 'field' }, h('span', { text: 'Language' }), langPicker(setLanguage), h('small', { text: 'The screens are translated. Some long notices, and messages written by HQ, are still in English.' })))), card('Privacy and your data', 'What WDOS keeps about you, who can see it, how long it is kept, and your rights. You can download or delete your data yourself.', h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet', href: '/privacy?lang=' + (document.documentElement.lang || 'en'), target: '_blank', rel: 'noopener' }, 'Read the privacy and data policy'), h('a', { class: 'btn btn--quiet', href: '#/help' }, 'Download or delete my data')))));
  loadFp(); paintDevice(); loadPrefs();
  root.append(choicesCard()); if (app.user.is_hq) root.append(twoStepCard());      // v109.126
}

/* v109.126 (D03, D05): her optional choices, each with a switch, and the record of every change. */
function choicesCard() {
  const body = h('div', { style: 'display:grid;gap:12px' }, sk.rows(2));
  const paint = (d) => {
    body.replaceChildren(
      ...d.choices.map((c) => { const box = h('input', { type: 'checkbox', checked: c.granted });
        box.onchange = async () => { box.disabled = true; try { paint(await api('/me/consents', { purpose: c.purpose, granted: box.checked })); toast(t(box.checked ? 'Saved: yes' : 'Saved: no'), '', 'ok'); } catch (e) { toast(t('Not saved'), e.message, 'bad'); box.checked = !box.checked; box.disabled = false; } };
        return h('label', { class: 'check' }, box, h('span', { text: c.label })); }),
      h('small', { class: 'muted', text: 'Saying no takes effect at once and does not change your membership.' }),
      d.history.length ? h('details', {}, h('summary', { style: 'cursor:pointer', text: t('Record of your choices') }), h('div', { class: 'list' }, d.history.map((x) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: t(LABELS[x.purpose] || x.purpose) + ': ' + t(x.granted ? 'Yes' : 'No') }), h('small', { class: 'faint', text: agoIn(x.created_at) + ' · ' + t('notice version') + ' ' + x.notice_version + ' · ' + (x.lang || '') })))))) : null);
  };
  api('/me/consents').then(paint).catch((e) => body.replaceChildren(h('p', { class: 'err', text: e.message })));
  return card('Your privacy choices', 'Optional. Nothing here is switched on unless you say yes.', body);
}
const LABELS = { terms: 'Membership guidance and Code of Conduct', privacy_notice: 'Privacy and data policy read', email_tracking: 'Email open and click tracking', reminders: 'Gentle reminders', photo_publication: 'Photo on celebration cards' };

/* v109.126 (D07): two-step sign-in for an HQ login. */
function twoStepCard() {
  const body = h('div', { style: 'display:grid;gap:12px' }, sk.rows(1));
  const load = async () => {
    let d; try { d = await api('/me/two-step'); } catch (e) { body.replaceChildren(h('p', { class: 'err', text: e.message })); return; }
    if (!d.on) {
      body.replaceChildren(h('p', { style: 'margin:0', text: d.policy === 'required' ? t('WODDI requires two-step sign-in for HQ staff.') : t('Protect your HQ login: after your password, WDOS also asks for a code from an authenticator app on your phone.') }),
        h('div', {}, h('button', { class: 'btn', type: 'button', onclick: async () => { const tw = await import('./twostep.js'); let s; try { s = await api('/auth/two-step/start', {}); } catch (e) { toast(t('Not started'), e.message, 'bad'); return; }
          body.replaceChildren(...tw.setupSteps(s, (codes) => tw.showCodes(body, codes, load))); } }, 'Set up two-step sign-in')));
      return;
    }
    const pw = h('input', { class: 'input', type: 'password', autocomplete: 'current-password', placeholder: t('Your WDOS password'), style: 'max-width:260px' });
    body.replaceChildren(h('p', { style: 'margin:0' }, h('b', { text: t('Two-step sign-in is on.') }), ' ', tf('{1} backup codes left.', d.backup_left)), pw,
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
        h('button', { class: 'btn btn--ghost', type: 'button', onclick: async () => { try { const r = await api('/me/two-step/codes', { confirm_password: pw.value }); const tw = await import('./twostep.js'); tw.showCodes(body, r.backup_codes, load); } catch (e) { toast(t('Not done'), e.message, 'bad'); } } }, 'New backup codes'),
        d.policy === 'required' ? null : h('button', { class: 'btn btn--quiet', type: 'button', onclick: async () => { try { await api('/me/two-step/off', { confirm_password: pw.value }); toast(t('Two-step sign-in is off'), '', 'ok'); load(); } catch (e) { toast(t('Not done'), e.message, 'bad'); } } }, 'Turn it off')));
  };
  load();
  return card('Two-step sign-in', 'For HQ staff logins', body);
}
