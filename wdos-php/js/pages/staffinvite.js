/* v109.65: an invited WODDI staff member accepts her HQ invitation: her name and a password, or Google. The email is the one HQ
 * invited and cannot be changed here, so the link only ever opens a login for the person it was sent to. */
import { h, t, tf, googleMark, said, fmtDate } from '../ui.js';
import { api } from '../api.js';
import { app, signedIn } from '../app.js';
import { pubBar, pubFoot } from './welcome.js';

export async function render(root, params) {
  const tok = params.token || '';
  const card = h('div', { class: 'card', style: 'display:grid;gap:16px' }, h('p', { class: 'muted', text: t('Opening your invitation…') }));
  root.append(h('div', { class: 'public' }, pubBar(h('a', { class: 'btn btn--quiet', href: '#/login', text: t('Sign in') })), h('main', { class: 'signin' }, card), pubFoot()));
  let inv;
  try { inv = await api('/staff-invite/info?t=' + encodeURIComponent(tok)); }
  catch (e) { card.replaceChildren(h('h1', { class: 'display', text: t('This invitation cannot be used') }), h('p', { class: 'err', role: 'alert', text: e.message }), h('a', { class: 'btn btn--ghost', href: '#/login', text: t('Go to sign in') })); return; }

  const first = h('input', { class: 'input', id: 'si-first', maxlength: 80, autocomplete: 'given-name', value: inv.first_name || '', required: true });
  const last = h('input', { class: 'input', id: 'si-last', maxlength: 80, autocomplete: 'family-name', required: true });
  const email = h('input', { class: 'input', id: 'si-email', type: 'email', value: inv.email, readonly: true, autocomplete: 'username', 'aria-describedby': 'si-email-note' });
  const pw = h('input', { class: 'input', id: 'si-pw', type: 'password', minlength: 10, required: true, autocomplete: 'new-password', 'aria-describedby': 'si-pw-note' });
  const pw2 = h('input', { class: 'input', id: 'si-pw2', type: 'password', minlength: 10, required: true, autocomplete: 'new-password' });
  const err = said(h('p', { class: 'err', role: 'alert' }));
  const btn = h('button', { class: 'btn btn--block', type: 'submit', text: t('Accept and open the HQ dashboard') });
  const form = h('form', { style: 'display:grid;gap:14px', novalidate: true },
    h('div', { class: 'row row--2' }, h('label', { class: 'field', for: 'si-first' }, h('span', { text: t('First name') }), first), h('label', { class: 'field', for: 'si-last' }, h('span', { text: t('Surname') }), last)),
    h('label', { class: 'field', for: 'si-email' }, h('span', { text: t('Email (you sign in with it)') }), email, h('small', { id: 'si-email-note', text: t('This invitation is for this address only. Ask HQ to invite another address if it is wrong.') })),
    h('label', { class: 'field', for: 'si-pw' }, h('span', { text: t('Choose a password') }), pw, h('small', { id: 'si-pw-note', text: t('At least 10 characters. Do not reuse a password from another site.') })),
    h('label', { class: 'field', for: 'si-pw2' }, h('span', { text: t('Type the password again') }), pw2),
    err, btn);
  form.addEventListener('submit', async (e) => {
    e.preventDefault(); err.textContent = '';
    if (first.value.trim().length < 2 || last.value.trim().length < 2) { err.textContent = t('Enter your first name and surname.'); return; }
    if (pw.value.length < 10) { err.textContent = t('Choose a password of at least 10 characters.'); pw.focus(); return; }
    if (pw.value !== pw2.value) { err.textContent = t('The two passwords are not the same.'); pw2.focus(); return; }
    btn.disabled = true; btn.textContent = t('Opening your login…');
    try { const r = await api('/staff-invite/accept', { t: tok, first_name: first.value, last_name: last.value, password: pw.value }); signedIn(r.user); }
    catch (ex) { err.textContent = ex.message; btn.disabled = false; btn.textContent = t('Accept and open the HQ dashboard'); }
  });
  const g = inv.google && app.config.google ? [h('div', { class: 'or', text: t('or') }), h('a', { class: 'gbtn', href: '/api/auth/google/start?invite=' + encodeURIComponent(tok) }, googleMark(), t('Accept with Google')),
    h('small', { class: 'muted', style: 'text-align:center', text: tf('Choose the Google account for {1}.', inv.email) })] : [];
  card.replaceChildren(
    h('h1', { class: 'display', text: t('Join the WODDI HQ dashboard') }),
    h('p', { class: 'muted', style: 'margin:0', text: tf('{1} invited you as {2}.', inv.invited_by || 'WODDI HQ', t(inv.role_label)) + (inv.designation ? ' ' + inv.designation + '.' : '') }),
    h('div', { class: 'panel', style: 'display:grid;gap:6px' }, h('b', { text: t('What your login opens') }), h('small', { text: inv.areas.map((a) => t(a)).join(' · ') }),
      h('small', { class: 'faint', text: tf('This invitation works until {1}.', fmtDate(inv.expires_at)) })),
    inv.lockdown ? h('p', { class: 'err', role: 'alert', text: t('WDOS is in lockdown. No new HQ login can be opened until the owner lifts it.') }) : form, ...(inv.lockdown ? [] : g),
    h('p', { class: 'muted', style: 'font-size:14px;margin:0', text: t('Next time, sign in with your email and password, or with Continue with Google if this email is a Google account.') }));
}
