/* Help: self-service answers, the private report lane, and the member's own membership choices. */
import { h, card, sk, empty, fmtDate, toast, input, field, listenBtn, t, tf } from '../ui.js';
import { api } from '../api.js';
import { app, signOut } from '../app.js';

const TOPICS = [
  ['I forgot my PIN or password', 'On the sign-in page choose Forgot password. If you added your fingerprint or face, sign in with it and choose a new PIN in Settings. If neither works, write to WODDI HQ from another member\'s phone or ask your chapter leader to contact HQ. Nobody will ever ask you for a code.'],
  ['I share this phone with someone else', 'Always choose Sign out when you finish. After you sign out, nothing about you stays on this phone. The other person signs in with her own phone number and PIN.'],
  ['I have no chapter yet', 'You are still a full member. WDOS places you as soon as a chapter near you has room. Check that your LGA or city and your community are filled in under Settings.'],
  ['I missed a day of my seven days', 'Nothing is lost. Open My seven-day journey and continue from where you stopped. WDOS gives more time by itself. You do not need to call anyone.'],
  ['I cannot play the video or the audio', 'Every step also has words you can read. Reading is equal to listening. You will not be held back.'],
  ['I want a different language', 'Use the language list at the top of every screen. You can change it at any time.'],
  ['I moved to another place', 'Open Settings and change your state, LGA or city and community. WDOS moves you to a chapter in your new place and keeps your history.'],
  ['I want to stop messages for a while', 'Use Pause my membership below. You stay a member and you can come back at any time.'],
];
export async function render(root) {
  const mine = h('div', {}, sk.rows(2)), life = h('div', {}, sk.rows(2)); const u = app.user;
  const help = h('div', { class: 'list list--stack' }, TOPICS.map(([q, a]) => h('details', { class: 'list__link', style: 'display:block' }, h('summary', { style: 'cursor:pointer;font-weight:600;min-height:44px;display:flex;align-items:center', text: q }), h('p', { class: 'muted', style: 'margin:8px 0', text: a }), listenBtn(() => t(q) + '. ' + t(a)))));
  const cat = h('select', { class: 'input' }, h('option', { value: '', text: 'Choose one' })); const about = input({ maxlength: 190, placeholder: 'Name or membership number, if you know it' });
  const myLeader = h('input', { type: 'checkbox' }); const body = h('textarea', { class: 'input', rows: 5, maxlength: 6000, placeholder: 'Write what happened, in your own words' }); const err = h('p', { class: 'err', role: 'alert' });
  api('/cases/options').then((r) => cat.append(...Object.entries(r.categories).map(([k, l]) => h('option', { value: k, text: l })))).catch(() => {});
  const send = h('button', { class: 'btn', type: 'button', onclick: async () => {
    err.textContent = ''; if (!cat.value) { err.textContent = t('Choose what this is about.'); cat.focus(); return; }
    send.disabled = true;
    try { const r = await api('/cases', { category: cat.value, about: about.value, about_my_leader: myLeader.checked, body: body.value }); toast('Your private report was received', 'Reference ' + r.ref, 'ok'); body.value = ''; about.value = ''; myLeader.checked = false; cat.value = ''; loadMine(); }
    catch (e) { err.textContent = e.message; } finally { send.disabled = false; }
  } }, 'Send privately to WODDI HQ');
  const form = h('div', { style: 'display:grid;gap:14px' },
    h('p', { class: 'muted', style: 'margin:0', text: 'Only WODDI HQ case handlers can read this. Your chapter leader and other leaders cannot. If your report is about a person, that person never sees it. Nothing is decided automatically.' }),
    field('What is this about?', cat), field('Who is it about? (optional)', about), h('label', { style: 'display:flex;gap:10px;align-items:center;min-height:44px' }, myLeader, h('span', { text: 'It is about my chapter leader' })), field('What happened?', body), err, h('div', {}, send));
  async function loadMine() {
    try { const r = await api('/my/cases'); mine.replaceChildren(r.items.length ? h('div', { class: 'list' }, r.items.map((c) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: c.ref + ' · ' + t(c.category) }), h('small', { text: t('Sent') + ' ' + fmtDate(c.created_at) + (c.outcome ? ' · ' + c.outcome : '') })), h('span', { class: 'tag ' + (c.status === 'resolved' || c.status === 'closed' ? 'tag--wnnn' : 'tag--wgmn'), text: c.status_text })))) : empty('check', 'You have sent no private reports', '')); }
    catch (e) { mine.replaceChildren(empty('x', 'This did not load', e.message)); }
  }
  async function loadLife() {
    let d; try { d = await api('/me/lifecycle'); } catch (e) { life.replaceChildren(empty('x', 'This did not load', e.message)); return; }
    const pin = input({ type: 'password', autocomplete: 'current-password', placeholder: 'Your PIN or password', style: 'max-width:240px' }); const why = input({ maxlength: 200, placeholder: 'Reason (optional)', style: 'max-width:320px' }); const delBox = eraseBox();
    const closeBox = h('div', { hidden: true, style: 'display:grid;gap:10px;margin-top:10px' }, h('p', { class: 'muted', style: 'margin:0', text: d.is_leader ? 'You hold a leadership seat. Closing your membership also ends your appointment and your seat becomes vacant.' : 'Your membership number and your history are kept so that you can come back. You will be signed out on every phone.' }),
      pin, why, h('small', { class: 'muted', text: 'To delete your account and personal data instead, use Delete my account and data.' }),
      h('div', {}, h('button', { class: 'btn btn--danger', type: 'button', onclick: async () => { try { await api('/me/withdraw', { password: pin.value, reason: why.value }); toast('Your membership is closed', 'You can come back by writing to WODDI HQ.', 'ok'); signOut(); } catch (e) { toast('Not closed', e.message, 'bad'); } } }, 'Close my membership')));
    life.replaceChildren(h('div', { style: 'display:grid;gap:14px' }, h('div', { class: 'kv' }, h('div', {}, h('span', { text: 'My membership now' }), h('b', { text: d.text })), h('div', {}, h('span', { text: 'My Person ID' }), h('b', { text: u.person_id || '' }))),
      d.history.length ? h('div', { class: 'list' }, d.history.map((x) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: x.what })), h('small', { class: 'faint', text: fmtDate(x.at) })))) : null,
      h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' },
        h('button', { class: 'btn btn--ghost', type: 'button', onclick: async () => { try { await api('/me/pause', { pause: !d.paused }); toast(d.paused ? 'Welcome back' : 'Your membership is paused', d.paused ? '' : 'You will receive only security messages and replies from HQ.', 'ok'); loadLife(); } catch (e) { toast('Not saved', e.message, 'bad'); } } }, d.paused ? 'Come back to my membership' : 'Pause my membership'),
        h('button', { class: 'btn btn--ghost', type: 'button', onclick: async () => { try { const r = await api('/me/export'); const a = h('a', { href: URL.createObjectURL(new Blob([JSON.stringify(r, null, 2)], { type: 'application/json' })), download: 'my-wdos-record.json' }); document.body.append(a); a.click(); a.remove(); } catch (e) { toast('Not downloaded', e.message, 'bad'); } } }, 'Download everything WDOS holds about me'),
        h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => { closeBox.hidden = !closeBox.hidden; delBox.hidden = true; } }, 'Close my membership…'),
        h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => { delBox.hidden = !delBox.hidden; closeBox.hidden = true; if (!delBox.hidden) delBox.load(); } }, 'Delete my account and data…')), closeBox, delBox));
  }
  root.append(card('Answers you can use now', 'No call and no code needed', help), card('Send a private report', 'A complaint, a safeguarding concern, or a problem with your account', form), card('My private reports', 'Keep the reference. You can follow each one here.', mine), card('My membership', 'Pause, come back, download your record, close your membership, or delete your account and data', life));
  root.append(rightsCard());      // v109.126 (D06)
  loadMine(); loadLife();
}

/* v109.126 (D06): ask WODDI about your data. Every request is logged with the date it is due (30 days). */
const RIGHTS = { access: 'A copy of my data', correction: 'Correct something about me', deletion: 'Delete my data', objection: 'Stop a use of my data', withdrawal: 'Take back a consent', portability: 'My data in a file to take elsewhere', review: 'A person to review an automatic decision about me', other: 'Something else about my data' };
function rightsCard() {
  const sel = h('select', { class: 'input' }, h('option', { value: '', text: t('Choose one') }), ...Object.entries(RIGHTS).map(([k, l]) => h('option', { value: k, text: t(l) })));
  const txt = h('textarea', { class: 'input', rows: 3, maxlength: 4000, placeholder: t('Write what you are asking for') }); const err = h('p', { class: 'err', role: 'alert' }); const list = h('div', {}, sk.rows(1));
  const load = async () => { try { const r = await api('/me/rights'); list.replaceChildren(r.items.length ? h('div', { class: 'list' }, r.items.map((x) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: t(RIGHTS[x.request] || x.request) }), h('small', { text: t('Sent') + ' ' + fmtDate(x.received_on) + (x.status === 'open' ? ' · ' + t('answer due by') + ' ' + fmtDate(x.due_at) : '') + (x.outcome ? ' · ' + x.outcome : '') })), h('span', { class: 'tag ' + (x.status === 'open' ? 'tag--wgmn' : 'tag--wnnn'), text: t(x.status === 'open' ? 'Open' : 'Answered') })))) : h('small', { class: 'muted', text: t('You have made no privacy requests.') })); } catch (e) { list.replaceChildren(h('p', { class: 'err', text: e.message })); } };
  const send = h('button', { class: 'btn btn--ghost', type: 'button', onclick: async () => {
    err.textContent = ''; if (!sel.value) { err.textContent = t('Choose what you are asking for.'); return; }
    send.disabled = true; try { await api('/me/rights', { request: sel.value, details: txt.value }); toast(t('Your privacy request was received'), t('WODDI HQ will answer within 30 days.'), 'ok'); txt.value = ''; sel.value = ''; load(); } catch (e) { err.textContent = e.message; } finally { send.disabled = false; }
  } }, 'Send my request');
  load();
  return card('Ask WODDI about your data', 'Correction, objection, a person to review an automatic decision, or anything else. Answered within 30 days.',
    h('div', { style: 'display:grid;gap:10px' }, h('p', { class: 'muted', style: 'margin:0', text: t('To download or delete your data yourself, use the buttons under My membership.') }), sel, txt, err, h('div', {}, send), list));
}

/* v109.125: she deletes her own account and personal data. Confirmed with her PIN or password (or a fresh Google sign-in),
 * a box she ticks, and a second press. Erased after 14 days; signing in again before then cancels it. No pop-up dialogs. */
function eraseBox() {
  const box = h('div', { hidden: true, style: 'display:grid;gap:10px;margin-top:10px' });
  box.load = async () => {
    box.replaceChildren(sk.rows(2)); let d;
    try { d = await api('/me/erase'); } catch (e) { box.replaceChildren(h('p', { class: 'err', text: e.message })); return; }
    if (d.blocked) { box.replaceChildren(h('p', { class: 'muted', style: 'margin:0', text: d.blocked })); return; }
    const pts = ['Your name, email, phone number, date of birth and photo', 'Your sign-ins, devices, notifications and settings', 'Your seven-day journey, courses, certificates and community posts', 'Your answers to polls and forms, and the record of what you opened or watched'];
    const keep = ['Reports, tasks and meetings you took part in stay for the network, shown as "Deleted member"', 'Messages you sent to other people stay in their inboxes, shown as "Deleted member"', 'Private safeguarding reports are kept by WODDI HQ, as the privacy policy explains'];
    const pin = input({ type: 'password', autocomplete: 'current-password', placeholder: 'Your PIN or password', style: 'max-width:240px' });
    const ok = h('input', { type: 'checkbox' }); const err = h('p', { class: 'err', role: 'alert' });
    let armed = false;
    const go = h('button', { class: 'btn btn--danger', type: 'button', onclick: async () => {
      err.textContent = ''; if (!ok.checked) { err.textContent = t('Tick the box to show you understand what will be deleted.'); return; }
      if (d.uses_password && !pin.value) { err.textContent = t('Enter your PIN or password.'); pin.focus(); return; }
      if (!armed) { armed = true; go.textContent = t('Press again to delete my account'); return; }
      go.disabled = true;
      try { const r = await api('/me/erase', { password: pin.value, understand: true }); toast('Your account will be deleted', tf('On {1}. Sign in before then if you change your mind.', fmtDate(r.erase_at)), 'ok'); setTimeout(signOut, 1800); }
      catch (e) { err.textContent = e.message; armed = false; go.disabled = false; go.textContent = t('Delete my account and data'); }
    } }, 'Delete my account and data');
    box.replaceChildren(
      h('p', { style: 'margin:0', text: tf('WDOS will delete your account and personal data {1} days after you ask. You are signed out at once. If you change your mind, just sign in again before then and nothing is deleted.', d.grace_days) }),
      d.is_leader ? h('p', { class: 'err', style: 'margin:0', text: 'You hold a leadership seat. It becomes vacant on the day your data is deleted.' }) : null,
      h('b', { text: 'What is deleted' }), h('ul', { style: 'margin:0' }, pts.map((x) => h('li', { text: x }))),
      h('b', { text: 'What stays, without your name' }), h('ul', { style: 'margin:0' }, keep.map((x) => h('li', { text: x }))),
      h('small', { class: 'muted', text: 'Tip: download your record first with Download everything WDOS holds about me.' }),
      d.uses_password ? pin : (d.fresh_google ? null : h('p', { class: 'err', style: 'margin:0', text: 'For your safety, sign out, sign in again with Google, and come back here within 15 minutes.' })),
      h('label', { style: 'display:flex;gap:10px;align-items:center;min-height:44px' }, ok, h('span', { text: 'I understand that my account and personal data will be deleted and cannot be brought back after that day.' })),
      err, h('div', {}, go));
  };
  return box;
}
