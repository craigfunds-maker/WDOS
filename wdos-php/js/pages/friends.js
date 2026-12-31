/* v109.140: Friends of WODDI, the public page (woddicrm.org/friends and its QR code). It opens the form straight away, with no
 * WGMN or WNNN choice first. Men and women are welcome; no network, age band or membership number is asked for.
 * What she types is kept on this phone as she goes, so changing the language, losing the signal or signing in loses nothing.
 * Signed in, the same page shows her application, its reference and its stage. */
import { h, t, tf, icon, toast, field, said, choices, fmtDate, i18n } from '../ui.js';
import { api } from '../api.js';
import { app, signedIn, go } from '../app.js';
import { pubBar, pubFoot } from './welcome.js';

const DRAFT = 'wdos.friends.draft';
const getDraft = () => { try { return JSON.parse(localStorage.getItem(DRAFT) || '{}') || {}; } catch { return {}; } };
const putDraft = (d) => { try { localStorage.setItem(DRAFT, JSON.stringify(d)); } catch { /* private mode: the form still works */ } };
const dropDraft = () => { try { localStorage.removeItem(DRAFT); } catch { /* */ } };
const newIdem = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
const STAGE = ['submitted', 'review', 'clarify', 'approved'];

export async function render(root, params = {}) {
  const box = h('div', { class: 'card friends' }, h('p', { class: 'muted', text: t('Loading…') }));
  const right = app.user ? h('a', { class: 'btn btn--quiet', href: app.user.friend ? '#/friend' : '#/', text: app.user.friend ? t('My Friends dashboard') : t('My dashboard') })
    : h('a', { class: 'btn btn--quiet', href: '#/login', onclick: () => { try { sessionStorage.setItem('wdos.return', location.hash); } catch { /* */ } }, text: t('Sign in') });
  root.append(h('div', { class: 'public' }, pubBar(right), h('main', { class: 'signin friendsmain' }, box), pubFoot()));
  if (params.verify) return verify(box, params.verify);
  let kept = null; try { kept = JSON.parse(sessionStorage.getItem('wdos.fr.receipt') || 'null'); sessionStorage.removeItem('wdos.fr.receipt'); } catch { /* */ }
  if (kept && kept.a) return receipt(box, kept.a, kept.r || {});
  let info;
  try { info = await api('/friends/info?' + new URLSearchParams({ r: params.ref || getDraft().ref_code || '', src: params.qr ? 'qr' : '', peek: sessionStorage.getItem('wdos.fr.seen') ? '1' : '' })); try { sessionStorage.setItem('wdos.fr.seen', '1'); } catch { /* */ } }
  catch (e) { box.replaceChildren(h('h1', { class: 'display', text: t('Become a Friend of WODDI') }), h('p', { class: 'err', text: t(e.message) }), h('button', { class: 'btn', type: 'button', onclick: () => go(location.hash, true), text: t('Try again') })); return; }
  if (params.ref) { const d = getDraft(); d.ref_code = params.ref; putDraft(d); }
  if (app.user) {
    let mine = null; try { mine = await api('/friends/mine'); } catch { /* the form still opens */ }
    const open = (mine?.applications || []).filter((a) => ['submitted', 'review', 'clarify', 'approved', 'paused'].includes(a.status));
    if (open.length && !params.another) return status(box, mine, info);
    return form(box, info, mine);
  }
  form(box, info, null);
}

/* ----------------------------------------------------------------------------------------------------- the form */
function form(box, info, mine) {
  const d = getDraft(); if (!d.idem) { d.idem = newIdem(); putDraft(d); }
  const save = () => { const x = getDraft(); Object.assign(x, read()); putDraft(x); };
  const have = (mine?.applications || []).filter((a) => ['submitted', 'review', 'clarify', 'approved', 'paused'].includes(a.status)).map((a) => a.kind);
  const prof = mine?.profile || {};
  const inp = (id, attrs = {}, v = '') => { const i = h('input', { class: 'input', id, ...attrs }); i.value = d[id] ?? v; i.addEventListener('input', save); return i; };
  const area = (id, rows = 3, ph = '') => { const a = h('textarea', { class: 'input', id, rows, placeholder: ph }); a.value = d[id] ?? ''; a.addEventListener('input', save); return a; };
  const sel = (id, opts, first, v = '') => { const s = h('select', { class: 'input', id }, h('option', { value: '', text: first }), opts.map(([k, l]) => h('option', { value: k, text: l }))); s.value = d[id] ?? v; s.addEventListener('change', save); return s; };
  const tick = (id, def = false) => { const c = h('input', { type: 'checkbox', id }); c.checked = d[id] ?? def; c.addEventListener('change', save); return c; };
  const countries = info.countries.map((c) => [c.code, c.name]);

  const kind = choices('fr-kind', t('How would you like to become a Friend of WODDI?'), [
    have.includes('individual') ? null : ['individual', t('As an Individual Friend: in my own name')],
    have.includes('institution') ? null : ['institution', t('As an Institutional Friend: for an organisation I am authorised to represent')]], () => { save(); paint(); });
  kind.value = d['fr-kind'] || '';
  const F = {
    name: inp('fr-name', { autocomplete: 'name' }, prof.name || (app.user ? `${app.user.first_name || ''} ${app.user.last_name || ''}`.trim() : '')),
    country: sel('fr-country', countries, t('Choose your country'), prof.country_code || ''),
    lang: sel('fr-lang', [['ar', 'العربية'], ['en', 'English'], ['fr', 'Français'], ['pt', 'Português'], ['sw', 'Kiswahili']], t('Choose a language'), i18n.lang),
    method: choices('fr-method', t('How should Headquarters contact you?'), [['email', t('Email')], ['phone', t('Phone call')], ['whatsapp', 'WhatsApp']], () => { save(); paint(); }),
    email: inp('fr-email', { type: 'email', autocomplete: 'email', inputmode: 'email', autocapitalize: 'none' }, prof.email || ''),
    phone: inp('fr-phone', { type: 'tel', autocomplete: 'tel', inputmode: 'tel', placeholder: '+234…' }, prof.phone || ''),
    oname: inp('fr-oname', { autocomplete: 'organization' }), otype: sel('fr-otype', Object.entries(info.org_types).map(([k, l]) => [k, t(l)]), t('Choose the type')),
    ocountry: sel('fr-ocountry', countries, t('Choose the country')), opurpose: area('fr-opurpose', 3, t('What the organisation does, in a sentence or two')), oareas: inp('fr-oareas'),
    oemail: inp('fr-oemail', { type: 'email', inputmode: 'email', autocapitalize: 'none' }), ophone: inp('fr-ophone', { type: 'tel', inputmode: 'tel' }), oweb: inp('fr-oweb', { inputmode: 'url', placeholder: 'https://' }),
    orole: inp('fr-orole', { autocomplete: 'organization-title' }), authority: tick('fr-authority'),
    areas: inp('fr-areas', { placeholder: t('For example: Ghana, Kenya and the UK') }), about: area('fr-about', 3),
    terms: tick('fr-terms'), updates: tick('fr-updates'), publicity: tick('fr-publicity'),
    pw: h('input', { class: 'input', id: 'fr-pw', type: 'password', autocomplete: 'new-password', minlength: 8 }),
  };
  F.method.value = d['fr-method'] || '';
  const ways = h('fieldset', { class: 'frways' }, h('legend', { text: t('How would you like to help? Choose all that apply.') }),
    Object.entries(info.ways).map(([k, l]) => { const c = h('input', { type: 'checkbox', value: k, checked: (d.ways || []).includes(k) }); c.addEventListener('change', save); return h('label', { class: 'choice' }, c, h('span', { text: t(l) })); }));
  const read = () => ({ 'fr-kind': kind.value, 'fr-method': F.method.value, ways: [...ways.querySelectorAll('input:checked')].map((c) => c.value),
    ...Object.fromEntries(Object.values(F).filter((x) => x.id && x.id !== 'fr-pw' && !x.classList?.contains('choices')).map((x) => [x.id, x.type === 'checkbox' ? x.checked : x.value])) });

  const invited = info.invited_by ? h('p', { class: 'frnote' }, icon('share', 18), h('span', { text: tf('You were invited by {1}, a Friend of WODDI.', info.invited_by.name) })) : null;
  const orgPart = h('div', { class: 'frpart' },
    h('h2', { text: t('About the organisation') }),
    field(t('Organisation name'), F.oname), h('div', { class: 'row row--2' }, field(t('Type of organisation'), F.otype), field(t('Country where it is based'), F.ocountry)),
    field(t('Purpose'), F.opurpose), field(t('Areas it works in (optional)'), F.oareas),
    h('div', { class: 'row row--2' }, field(t('Official email'), F.oemail), field(t('Official telephone'), F.ophone, t('Give at least one of the two.'))), field(t('Website (optional)'), F.oweb),
    h('h2', { text: t('About you, the authorised contact') }), field(t('Your role in the organisation'), F.orole),
    h('label', { class: 'choice' }, F.authority, h('span', { text: t('I confirm that I am authorised to register this organisation and to act for it with WODDI.') })),
    h('p', { class: 'muted', text: t('WODDI never asks an organisation for its membership list. Headquarters may ask you for a letter or other document confirming your authority.') }));
  const contactHint = h('small', {});
  const emailF = field(t('Email address'), F.email); const phoneF = field(t('Phone number'), F.phone, t('With the country code, for example +2348012345678.'));
  const pwF = app.user ? null : field(t('Choose a password'), F.pw, t('At least 8 characters. You use it with your email or phone number to sign in and follow your application.'));
  const err = said(h('p', { class: 'err', role: 'alert' }));
  const btn = h('button', { class: 'btn btn--block', type: 'submit', text: t('Send my application') });
  const terms = h('details', { class: 'frterms' }, h('summary', { text: t('Read the participation terms and privacy notice') }),
    h('ul', {}, ['Friends of WODDI support WODDI\'s work as volunteers. Being a Friend is not an appointment, a membership of WGMN or WNNN, or a paid role.',
      'WODDI keeps what you give here to review your application, to contact you and to record the opportunities you share. It is never sold.',
      'Only introduce a person who has agreed to be contacted. For a local need, give no names, family records or photographs.',
      'You can correct your details, pause or withdraw at any time from your Friends dashboard, or by contacting WODDI.',
      'Messages about WODDI\'s news and being named or pictured in WODDI publicity are separate choices. You can say no and still be a Friend.'].map((x) => h('li', { text: t(x) }))),
    h('p', {}, h('a', { href: '/privacy?lang=' + (i18n.lang || 'en'), target: '_blank', rel: 'noopener', text: t('Full privacy notice') }), ' · ', h('span', { class: 'muted', text: tf('Version {1}', info.terms_version) })));

  const formEl = h('form', { class: 'frform', novalidate: true },
    h('h1', { class: 'display', text: t('Become a Friend of WODDI') }),
    h('p', { class: 'lead', text: t('Friends of WODDI are men and women, individuals and institutions, in any country, who help WODDI reach more women and young women.') }),
    invited, kind,
    h('div', { class: 'frpart frbody' },
      h('h2', { class: 'fr-indh', text: t('About you') }),
      field(t('Full name'), F.name, t('Your first name and surname.')), h('div', { class: 'row row--2' }, field(t('Country of residence'), F.country), field(t('Preferred language'), F.lang)),
      F.method, contactHint, emailF, phoneF),
    orgPart,
    h('div', { class: 'frpart frbody' }, ways, field(t('Countries or areas you can help with (optional)'), F.areas, t('This only tells Headquarters where you could help. It gives you no role in those places.')),
      field(t('Anything else Headquarters should know (optional)'), F.about)),
    h('div', { class: 'frpart frbody' }, terms,
      h('label', { class: 'choice' }, F.terms, h('span', { text: t('I have read and accept the participation terms and the privacy notice.') })),
      h('label', { class: 'choice' }, F.updates, h('span', { text: t('Send me WODDI news and updates (optional).') })),
      h('label', { class: 'choice' }, F.publicity, h('span', { text: t('WODDI may name or picture me in its publicity (optional).') })),
      pwF, app.user ? null : h('p', { class: 'muted' }, t('Already have a WDOS account?'), ' ', h('a', { href: '#/login', onclick: () => { try { sessionStorage.setItem('wdos.return', '#/friends'); } catch { /* */ } }, text: t('Sign in first: your answers stay here.') })),
      err, btn),
    h('p', { class: 'muted frhelp', text: tf('Help: call or WhatsApp {1}, or write to {2}.', info.support.phone, info.support.email) }));

  function paint() {
    const k = kind.value; const inst = k === 'institution';
    formEl.querySelectorAll('.frbody').forEach((p) => { p.hidden = !k; }); orgPart.hidden = !inst;
    formEl.querySelector('.fr-indh').textContent = inst ? t('About you, the person applying') : t('About you');
    const m = F.method.value; emailF.hidden = !k; phoneF.hidden = !k;
    emailF.querySelector('span').textContent = m === 'email' ? t('Email address') : t('Email address (optional)');
    phoneF.querySelector('span').textContent = m === 'email' || !m ? t('Phone number (optional)') : t('Phone number');
    contactHint.textContent = m === 'email' ? t('WDOS sends you a link to confirm your email address.') : m ? t('Headquarters confirms your number when they contact you.') : '';
  }
  paint();

  let busy = false;
  formEl.addEventListener('submit', async (e) => {
    e.preventDefault(); if (busy) return; err.textContent = '';
    const v = read(); const inst = v['fr-kind'] === 'institution';
    const body = { idem: getDraft().idem, kind: v['fr-kind'], full_name: v['fr-name'].trim(), country_code: v['fr-country'], lang: v['fr-lang'] || i18n.lang, contact_method: v['fr-method'],
      email: v['fr-email'].trim(), phone: v['fr-phone'].trim(), interests: v.ways, areas: v['fr-areas'], about: v['fr-about'], terms: v['fr-terms'], terms_version: info.terms_version,
      consent_updates: v['fr-updates'], consent_publicity: v['fr-publicity'], ref_code: getDraft().ref_code || '', password: F.pw.value, authority: inst && v['fr-authority'],
      org: inst ? { name: v['fr-oname'], type: v['fr-otype'], country_code: v['fr-ocountry'], purpose: v['fr-opurpose'], areas: v['fr-oareas'], email: v['fr-oemail'], phone: v['fr-ophone'], website: v['fr-oweb'], contact_role: v['fr-orole'] } : null };
    busy = true; btn.disabled = true; btn.textContent = t('Sending…');
    try {
      const r = await api('/friends/apply', body);
      dropDraft();
      if (r.new_account || !app.user) {      // signing her in re-draws the page: the receipt is kept for that next drawing
        try { sessionStorage.setItem('wdos.fr.receipt', JSON.stringify({ a: r.application, r: { repeat: r.repeat, existing: r.existing } })); sessionStorage.setItem('wdos.return', '#/friends'); } catch { /* */ }
        try { const me = await api('/me'); if (me.user) { await signedIn(me.user); return; } } catch { /* the receipt shows anyway */ }
      }
      receipt(box, r.application, r);
    } catch (ex) {
      err.textContent = t(ex.message); busy = false; btn.disabled = false; btn.textContent = t('Send my application');
      if (ex.code === 'account_exists') err.append(' ', h('a', { href: '#/login', onclick: () => { try { sessionStorage.setItem('wdos.return', '#/friends'); } catch { /* */ } }, text: t('Sign in') }));
      const bad = { full_name: F.name, country: F.country, contact_method: F.method, email: F.email, phone: F.phone, password: F.pw, terms: F.terms, org_name: F.oname, org_type: F.otype, org_country: F.ocountry, org_purpose: F.opurpose, org_contact: F.oemail, contact_role: F.orole, authority: F.authority, interests: ways, kind }[ex.code];
      if (bad) (bad.focus ? bad.focus() : bad.scrollIntoView({ block: 'center' }));
    }
  });
  box.replaceChildren(formEl);
}

/* ------------------------------------------------------------------------------------- after she sends it: the receipt */
function receipt(box, a, r = {}) {
  window.scrollTo(0, 0);
  box.replaceChildren(h('div', { class: 'frreceipt', role: 'status' },
    h('span', { class: 'frreceipt__ico' }, icon('check', 30)),
    h('h1', { class: 'display', text: t('Thank you for your interest in Friends of WODDI.') }),
    h('p', { class: 'frref' }, h('span', { text: t('Application reference') }), h('b', { text: a.ref })),
    h('p', { class: 'muted', text: tf('Received {1} · Status: {2}', fmtDate(a.created_at), t(a.status_label)) }),
    r.repeat || r.existing ? h('p', { class: 'frnote', text: t('We already have this application. This is the same reference: you do not need to apply again.') }) : null,
    h('p', { text: t('We have received your application. Please keep the reference shown above. Headquarters will contact you if we need any more information. You can check your progress in WDOS without applying again.') }),
    h('p', {}, h('b', { text: t('Next step:') }), ' ', t('Headquarters reviews your application. This reference confirms that we received it. It is not yet an approval: your Friend ID comes when your application is approved.')),
    a.contact_method === 'email' && !a.contact_verified ? h('p', { class: 'frnote', text: t('Check your email: open the link WDOS sent you to confirm your address.') }) : null,
    a.receipt === 'failed' ? h('p', { class: 'frnote', text: t('WDOS could not send your receipt by email just now. Your application is safe. Keep the reference on this page, or sign in later to see it.') }) : null,
    h('p', { class: 'muted', text: tf('Help: call or WhatsApp {1}, or write to {2}, quoting your reference.', a.support.phone, a.support.email) }),
    h('div', { class: 'row' }, h('button', { class: 'btn', type: 'button', onclick: () => window.print(), text: t('Print or save this receipt') }), h('a', { class: 'btn btn--ghost', href: '#/friends', onclick: () => setTimeout(() => go('#/friends', true), 0), text: t('See my application') }))));
}

/* --------------------------------------------------------------------------------------------- her application */
function status(box, mine, info) {
  const list = mine.applications;
  const one = (a) => {
    const at = STAGE.indexOf(a.status === 'clarify' ? 'clarify' : a.status);
    const steps = h('ol', { class: 'frsteps', 'aria-label': t('Stages') }, [['submitted', 'Received'], ['review', 'Under review'], ['approved', 'Approved']].map(([k, l], i) => h('li', { class: (at >= STAGE.indexOf(k) && at >= 0) || (k === 'review' && at >= 1) ? 'on' : '', text: t(l) })));
    const reply = a.can_reply ? (() => {
      const ta = h('textarea', { class: 'input', rows: 3, 'aria-label': t('Your answer') }); const fi = h('input', { type: 'file', accept: '.pdf,.jpg,.jpeg,.png,.doc,.docx' }); const e = said(h('p', { class: 'err', role: 'alert' }));
      const b = h('button', { class: 'btn', type: 'button', text: t('Send my answer'), onclick: async () => {
        e.textContent = ''; b.disabled = true;
        try {
          let fid = 0; if (fi.files[0]) { const { packFile } = await import('../files.js'); b.textContent = t('Uploading…'); const up = await api('/files', { name: fi.files[0].name, data: await packFile(fi.files[0]), purpose: 'friends' }); fid = up.file.id; }
          await api(`/friends/apps/${a.id}/reply`, { text: ta.value, file_id: fid }); toast(t('Sent to Headquarters')); go('#/friends', true);
        } catch (ex) { e.textContent = t(ex.message); b.disabled = false; b.textContent = t('Send my answer'); }
      } });
      return h('div', { class: 'frreply' }, field(t('Your answer'), ta), field(t('Attach a document (optional)'), fi, t('A PDF, picture or Word file. It goes only to Headquarters.')), e, b);
    })() : null;
    const wd = a.can_withdraw ? (() => { let armed = false; const b = h('button', { class: 'btn btn--ghost btn--s', type: 'button', text: t('Withdraw my application'), onclick: async () => {
      if (!armed) { armed = true; b.textContent = t('Press again to withdraw'); setTimeout(() => { armed = false; b.textContent = t('Withdraw my application'); }, 5000); return; }
      try { await api(`/friends/apps/${a.id}/withdraw`, {}); go('#/friends', true); } catch (ex) { toast(t('Not withdrawn'), ex.message, 'bad'); } } }); return b; })() : null;
    const again = a.contact_method === 'email' && !a.contact_verified && a.can_withdraw ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', text: t('Send the email confirmation again'), onclick: async (ev) => { ev.target.disabled = true; try { await api(`/friends/apps/${a.id}/verify-again`, {}); toast(t('Sent. Check your email.')); } catch (ex) { toast(ex.message, '', 'bad'); ev.target.disabled = false; } } }) : null;
    return h('section', { class: 'frapp' },
      h('p', { class: 'frref' }, h('span', { text: t(a.kind === 'institution' ? 'Institutional Friend' : 'Individual Friend') + (a.org ? ' · ' + a.org.name : '') }), h('b', { text: a.ref })),
      h('p', { class: 'frstatus' }, h('b', { text: t(a.status_label) }), ' · ', h('span', { class: 'muted', text: tf('Received {1}', fmtDate(a.created_at)) })),
      ['declined', 'withdrawn', 'paused'].includes(a.status) ? null : steps,
      h('p', { text: t(a.next) }),
      a.status === 'approved' ? h('a', { class: 'btn', href: '#/friend', text: t('Open my Friends dashboard') }) : null,
      a.events.length ? h('details', { class: 'frhist' }, h('summary', { text: t('History') }), h('ul', {}, a.events.map((ev) => h('li', {}, h('span', { class: 'muted', text: fmtDate(ev.at) + ' · ' }), ev.body)))) : null,
      reply, h('div', { class: 'row' }, again, wd));
  };
  const kinds = list.filter((a) => ['submitted', 'review', 'clarify', 'approved', 'paused'].includes(a.status)).map((a) => a.kind);
  box.replaceChildren(h('h1', { class: 'display', text: t('My Friends of WODDI application') }),
    h('p', { class: 'muted', text: t('Your reference confirms that Headquarters received your application. Your Friend ID comes with approval.') }),
    ...list.map(one),
    kinds.length < 2 ? h('p', {}, h('a', { href: '#/friends', onclick: (e) => { e.preventDefault(); form(box, info, mine); }, text: kinds.includes('institution') ? t('Also apply as an Individual Friend') : t('Also register an organisation as an Institutional Friend') })) : null,
    h('p', { class: 'muted frhelp', text: tf('Help: call or WhatsApp {1}, or write to {2}, quoting your reference.', info.support.phone, info.support.email) }));
}

async function verify(box, token) {
  try { const r = await api('/friends/verify/' + token); box.replaceChildren(h('h1', { class: 'display', text: t('Thank you: your email address is confirmed') }), h('p', { text: tf('Application reference {1}', r.ref) }), h('a', { class: 'btn', href: '#/friends', text: t('See my application') })); }
  catch (e) { box.replaceChildren(h('h1', { class: 'display', text: t('Confirm your email address') }), h('p', { class: 'err', text: t(e.message) }), h('a', { class: 'btn', href: '#/friends', text: t('Open the Friends of WODDI page') })); }
}
