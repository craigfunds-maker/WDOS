/* v109.126 (D07): two-step sign-in for HQ staff. After the password or Google: a six-digit code from an authenticator app
 * (Google Authenticator, Microsoft Authenticator, Authy and others), or one of the backup codes. When WODDI requires it and the
 * login has not set it up yet, she sets it up here. No code is sent by SMS or email. */
import { h, t, tf, toast } from '../ui.js';
import { api } from '../api.js';
import { app, signedIn, signOut } from '../app.js';
import { pubBar, pubFoot } from './welcome.js';

export async function render(root) {
  const card = h('div', { class: 'card', style: 'max-width:460px;margin:24px auto' });
  root.append(h('div', { class: 'public' }, pubBar ? pubBar() : null, h('div', { class: 'signin' }, card), pubFoot ? pubFoot() : null));
  if (app.twoStep === 'enrol') return enrol(card);
  verify(card);
}

function codeInput() { return h('input', { class: 'input', inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: 11, placeholder: '123456', style: 'font-size:22px;letter-spacing:4px;text-align:center' }); }

function verify(card) {
  const code = codeInput(); const err = h('p', { class: 'err', role: 'alert' });
  const go = h('button', { class: 'btn', type: 'submit' }, 'Continue');
  const form = h('form', { style: 'display:grid;gap:14px' }, h('h1', { style: 'margin:0;font-size:24px', text: 'Two-step sign-in' }),
    h('p', { class: 'muted', style: 'margin:0', text: 'Open your authenticator app and type the six-digit code for WDOS. If you lost your phone, type one of your backup codes.' }),
    code, err, go, h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => { app.twoStep = null; signOut(); } }, 'Use a different login'));
  form.addEventListener('submit', async (e) => {
    e.preventDefault(); err.textContent = ''; go.disabled = true;
    try { const r = await api('/auth/two-step/verify', { code: code.value }); app.twoStep = null; signedIn(r.user); }
    catch (ex) { err.textContent = ex.message; go.disabled = false; code.select(); }
  });
  card.replaceChildren(h('div', { class: 'card__body' }, form)); code.focus();
}

async function enrol(card) {
  const body = h('div', { class: 'card__body', style: 'display:grid;gap:14px' }); card.replaceChildren(body);
  let s; try { s = await api('/auth/two-step/start', {}); } catch (ex) { body.append(h('p', { class: 'err', text: ex.message })); return; }
  body.append(...setupSteps(s, async (codes, user) => { app.twoStep = null; showCodes(body, codes, () => signedIn(user)); }));
}

/** The set-up steps, shared with Settings. */
export function setupSteps(s, done) {
  const code = codeInput(); const err = h('p', { class: 'err', role: 'alert' }); const btn = h('button', { class: 'btn', type: 'button' }, 'Turn on two-step sign-in');
  btn.onclick = async () => {
    err.textContent = ''; btn.disabled = true;
    try { const r = await api('/auth/two-step/confirm', { code: code.value }); toast(t('Two-step sign-in is on'), '', 'ok'); done(r.backup_codes, r.user); }
    catch (ex) { err.textContent = ex.message; btn.disabled = false; }
  };
  return [h('h1', { style: 'margin:0;font-size:22px', text: 'Set up two-step sign-in' }),
    h('p', { class: 'muted', style: 'margin:0', text: 'WODDI asks HQ staff for a second step when signing in, to protect members\' data.' }),
    h('ol', { style: 'margin:0;padding-inline-start:20px;display:grid;gap:8px' },
      h('li', { text: t('Install an authenticator app on your phone, for example Google Authenticator or Microsoft Authenticator.') }),
      h('li', {}, t('In the app, add an account and type this key:') + ' ', h('b', { style: 'font-family:monospace;font-size:16px;word-break:break-all', text: s.secret }), ' ', h('a', { href: s.uri, text: t('or open it in the app on this phone') })),
      h('li', { text: t('Type the six-digit code the app shows for WDOS.') })),
    code, err, btn];
}
export function showCodes(body, codes, onDone) {
  body.replaceChildren(h('h2', { style: 'margin:0', text: 'Your backup codes' }),
    h('p', { class: 'muted', style: 'margin:0', text: 'Each code works once if you lose your phone. Copy them now and keep them somewhere safe. They are not shown again.' }),
    h('div', { class: 'onceonly', style: 'font-family:monospace;font-size:16px;white-space:pre-wrap', text: codes.join('\n') }),
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('button', { class: 'btn btn--ghost', type: 'button', onclick: async () => { try { await navigator.clipboard.writeText(codes.join('\n')); toast(t('Copied'), '', 'ok'); } catch { /* she copies by hand */ } } }, 'Copy'),
      h('button', { class: 'btn', type: 'button', onclick: onDone }, tf('I have saved my {1} codes', codes.length))));
}
