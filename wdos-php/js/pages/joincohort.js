/* v109.109: the page a woman opens from a leader's cohort link. She leaves her name and a way to reach her; WDOS records her under
 * the leader who invited her, then sends her on to the WODDI Institute. No account is needed. */
import { h, t, tf, said, fmtDate } from '../ui.js';
import { api } from '../api.js';
import { pubBar, pubFoot } from './welcome.js';

export async function render(root, params) {
  const box = h('div', { class: 'card', style: 'display:grid;gap:16px' }, h('p', { class: 'muted', text: t('Opening the invitation…') }));
  root.append(h('div', { class: 'public' }, pubBar(h('a', { class: 'btn btn--quiet', href: '#/login', text: t('Sign in') })), h('main', { class: 'signin' }, box), pubFoot()));
  const path = `/public/cohort/${encodeURIComponent(params.cohort)}/${encodeURIComponent(params.code)}`;
  let c;
  try { c = await api(path); }
  catch (e) { box.replaceChildren(h('h1', { class: 'display', text: t('This link cannot be used') }), h('p', { class: 'err', role: 'alert', text: e.message })); return; }
  const date = c.starts_on ? fmtDate(c.starts_on, { day: 'numeric', month: 'long', year: 'numeric' }) : '';
  const head = [h('small', { class: 'cdcard__kicker', text: t('WODDI Institute') }), h('h1', { class: 'display', text: c.name }),
    h('p', { text: date ? tf('{1} invites you to join. It starts on {2}.', c.leader, date) : tf('{1} invites you to join.', c.leader) })];
  if (!c.open) { box.replaceChildren(...head, h('p', { class: 'err', role: 'alert', text: t('This cohort is no longer taking names.') }), h('a', { class: 'btn btn--ghost', href: c.institute, target: '_blank', rel: 'noopener', text: t('Open the WODDI Institute') })); return; }
  const f = (id, label, attrs) => { const i = h('input', { class: 'input', id, ...attrs }); return [i, h('label', { class: 'field', for: id }, h('span', { text: t(label) }), i)]; };
  const [name, nameL] = f('jc-name', 'Your full name', { maxlength: 190, autocomplete: 'name', required: true });
  const [phone, phoneL] = f('jc-phone', 'Phone or WhatsApp number', { maxlength: 40, type: 'tel', autocomplete: 'tel' });
  const [email, emailL] = f('jc-email', 'Email address (if you have one)', { maxlength: 190, type: 'email', autocomplete: 'email' });
  const [place, placeL] = f('jc-place', 'Your state or region', { maxlength: 120 });
  const consent = h('input', { type: 'checkbox', id: 'jc-consent' });
  const err = said(h('p', { class: 'err', role: 'alert' }));
  const btn = h('button', { class: 'btn btn--block', type: 'submit', text: t('Put my name down') });
  const form = h('form', { style: 'display:grid;gap:14px', novalidate: true }, nameL, phoneL, emailL, placeL,
    h('label', { for: 'jc-consent', style: 'display:flex;gap:10px;align-items:flex-start' }, consent, h('span', { text: t('WODDI may contact me about this cohort using these details.') })), err, btn);
  form.addEventListener('submit', async (e) => {
    e.preventDefault(); err.textContent = ''; btn.disabled = true;
    try {
      const r = await api(path + '/apply', { name: name.value, phone: phone.value, email: email.value, state_region: place.value, consent: consent.checked });
      box.replaceChildren(h('h1', { class: 'display', text: t('Thank you. Your name is down.') }), h('p', { text: tf('{1} and WODDI HQ can now see that you joined. The next step is to register at the WODDI Institute.', c.leader) }),
        h('a', { class: 'btn btn--block', href: r.institute, target: '_blank', rel: 'noopener', text: t('Continue to the WODDI Institute') }));
    } catch (x) { err.textContent = x.message; btn.disabled = false; }
  });
  box.replaceChildren(...head, form);
}
