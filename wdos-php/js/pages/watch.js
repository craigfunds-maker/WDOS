/* v109.127: the public page of a Founder's video campaign (#/w/<code> or #/w/<code>/<channel>), signed in or not.
 * The language dropdown comes first. The video plays with captions in the chosen language, or she reads the words instead. Under it,
 * the form that goes with the video: Membership Registration (Video 2), African or Diaspora Leadership Expression of Interest
 * (Videos 3 and 4). What she does is counted only as numbers per channel (no name, no cookie). Sending gives her a reference; the
 * page says the same thing to everyone, so it never reveals whether someone already has an account. */
import { h, t, tf, icon, said, LANG_NAMES, i18n } from '../ui.js';
import { api } from '../api.js';
import { pubBar, pubFoot } from './welcome.js';

const FORM_HEAD = { membership: 'WODDI Membership Registration Form', eoi_africa: 'WODDI African Leadership Expression of Interest Form', eoi_diaspora: 'WODDI Diaspora Leadership Expression of Interest Form' };
const CLOSING = { membership: 'THERE IS A PLACE FOR YOU.', eoi_africa: 'BE THE ONE TO OPEN THE DOOR.', eoi_diaspora: 'ACROSS BORDERS, ONE PURPOSE.' };

export async function render(root, params) {
  const box = h('div', { class: 'card', style: 'display:grid;gap:16px' }, h('p', { class: 'muted', text: t('Opening…') }));
  root.append(h('div', { class: 'public' }, pubBar(h('a', { class: 'btn btn--quiet', href: '#/login', text: t('Sign in') })), h('main', { class: 'signin', style: 'max-width:820px' }, box), pubFoot()));
  const code = String(params.code || '').toLowerCase(), ch = String(params.channel || '').toLowerCase();
  let c; try { c = await api('/public/w/' + encodeURIComponent(code)); }
  catch (e) { box.replaceChildren(h('h1', { class: 'display', text: t('This page is not open') }), h('p', { class: 'err', role: 'alert', text: t(e.message) })); return; }
  const stat = (event) => { if (!c.preview) api(`/public/w/${c.code}/stat`, { event, channel: ch }).catch(() => {}); };
  const once = new Set(); const stat1 = (e) => { if (!once.has(e)) { once.add(e); stat(e); } };
  stat1('visit');
  const parts = [];
  if (c.preview) parts.push(h('p', { class: 'notice', text: t('Preview for HQ: this page is not open to the public yet, and nothing you do here is counted.') }));
  if (c.test) parts.push(h('p', { class: 'notice', text: t('Test page. Forms sent here are marked as tests and deleted after 30 days.') }));
  parts.push(h('div', {}, h('small', { class: 'cdcard__kicker', text: c.network === 'WNNN' ? 'WODDI Nurture Next-Gen Network' : c.network === 'WGMN' ? 'WODDI Good Mother Network' : 'WODDI' }), h('h1', { class: 'display', style: 'margin:4px 0 6px', text: c.title }),
    c.intro ? h('p', { style: 'margin:0;white-space:pre-wrap', text: c.intro }) : null));
  if (c.video) parts.push(player(c, stat1, stat));
  if (c.kind !== 'video') {
    const fbox = h('div'); const openBtn = h('button', { class: 'btn btn--block', type: 'button', style: 'white-space:normal;height:auto;min-height:48px;padding:10px 16px;line-height:1.3;display:flex;gap:8px;align-items:center;justify-content:center;text-align:center', onclick: () => { openBtn.remove(); stat1('form_open'); fbox.replaceChildren(form(c, ch)); fbox.querySelector('input,select')?.focus(); } },
      icon('tasks', 18), ' ', c.cta || t(FORM_HEAD[c.kind]));
    parts.push(h('div', { style: 'display:grid;gap:8px;padding:14px;border-radius:14px;border:2px solid var(--brand,#D4006A)' }, h('b', { style: 'font-size:18px;letter-spacing:.02em', text: t(CLOSING[c.kind] || '') }),
      h('p', { style: 'margin:0', text: tf('Complete the {1}. It takes about five minutes, in your language.', t(FORM_HEAD[c.kind])) }), openBtn, fbox));
    if (c.kind === 'eoi_diaspora' || c.kind === 'eoi_africa') parts.push(h('p', { class: 'muted', style: 'font-size:13.5px', text: t('Only want to join as a member, not to lead? Use the WODDI membership registration instead.') }, ' ', h('a', { href: '#/', text: t('Join WODDI') })));
  }
  parts.push(h('div', { style: 'display:grid;gap:2px;text-align:center;margin-top:6px' }, h('b', { text: 'WODDI Good Mother Network' }), h('small', { class: 'muted', text: t('No Woman Is Left Out.') }),
    h('b', { style: 'margin-top:6px', text: 'WODDI Nurture Next-Gen Network' }), h('small', { class: 'muted', text: t('Becoming More, Becoming Ready.') })));
  box.replaceChildren(...parts);
}

function player(c, stat1, stat) {
  const v = c.video; const langs = v.captions || []; const pick0 = langs.includes(i18n.lang) ? i18n.lang : (langs.includes(v.speech_lang) ? v.speech_lang : langs[0]);
  const el = h('video', { controls: true, preload: 'metadata', playsinline: true, src: v.stream, poster: v.poster || null, style: 'width:100%;border-radius:14px;background:#000;display:block' });
  langs.forEach((l) => el.append(h('track', { kind: 'captions', srclang: l, label: LANG_NAMES[l] || l, src: `/api/public/w/${c.code}/captions/${l}.vtt`, default: l === pick0 ? true : null })));
  el.addEventListener('play', () => stat1('play'));
  el.addEventListener('timeupdate', () => { const d = el.duration || v.seconds; if (!d) return; const p = 100 * el.currentTime / d; for (const q of [25, 50, 75, 100]) if (p >= (q === 100 ? 97 : q)) stat1('q' + q); });
  if (el.textTracks && el.textTracks.addEventListener) el.textTracks.addEventListener('change', () => { for (const tt of el.textTracks) if (tt.mode === 'showing') stat1('captions'); });
  const tr = h('div', { hidden: true, style: 'max-height:320px;overflow:auto;padding:10px 12px;border:1px solid var(--line);border-radius:12px;line-height:1.6' });
  const pick = h('select', { class: 'input', style: 'width:auto', 'aria-label': t('Language of the words') }, langs.map((l) => h('option', { value: l, text: LANG_NAMES[l] || l, selected: l === pick0 })));
  const loadTr = async () => { try { const r = await api(`/public/w/${c.code}/transcript?lang=${pick.value}`); tr.dir = r.lang === 'ar' ? 'rtl' : 'ltr'; tr.replaceChildren(...r.lines.map((x) => h('p', { style: 'margin:0 0 6px', text: x.text }))); } catch (e) { tr.textContent = t(e.message); } };
  pick.addEventListener('change', () => { if (!tr.hidden) loadTr(); });
  return h('div', { style: 'display:grid;gap:8px' }, el,
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' },
      langs.length ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { tr.hidden = !tr.hidden; if (!tr.hidden) { loadTr(); stat1('transcript'); } } }, icon('book', 15), ' ', t('Read the words instead')) : null,
      langs.length > 1 ? pick : null,
      h('small', { class: 'muted', text: langs.length ? tf('Captions: {1}. Turn them on or change the language in the player (CC).', langs.map((l) => LANG_NAMES[l] || l).join(', ')) : t('Slow connection? The video starts at once and loads as it plays.') })), tr);
}

function form(c, ch) {
  const k = c.kind; const lead = k !== 'membership';
  const fld = (label, el, help) => h('label', { class: 'field' }, h('span', { text: t(label) }), help ? h('small', { class: 'muted', style: 'display:block;margin-bottom:4px', text: t(help) }) : null, el);
  const inp = (a = {}) => h('input', { class: 'input', maxlength: 160, ...a });
  const radios = (name, opts) => h('div', { role: 'radiogroup', style: 'display:grid;gap:6px' }, opts.map(([v, l]) => h('label', { style: 'display:flex;gap:10px;align-items:center;padding:8px 10px;border:1px solid var(--line);border-radius:10px;cursor:pointer' }, h('input', { type: 'radio', name, value: v }), h('span', { text: t(l) }))));
  const val = (name) => (root.querySelector(`input[name="${name}"]:checked`) || {}).value || '';
  const name = inp({ autocomplete: 'name' });
  const method = radios('w-method', [['email', 'Email'], ['phone', 'Phone call'], ['whatsapp', 'WhatsApp']]);
  const email = inp({ type: 'email', maxlength: 190, autocomplete: 'email' }), phone = inp({ type: 'tel', maxlength: 40, autocomplete: 'tel', placeholder: '+234…' });
  const age = radios('w-age', [['18-29', '18 to 29 years'], ['30+', '30 years and above'], ['under18', 'Under 18']]);
  const net = radios('w-net', [['WGMN', 'WODDI Good Mother Network (WGMN, 30 and above)'], ['WNNN', 'WODDI Nurture Next-Gen Network (WNNN, 18 to 29)'], ['unsure', 'I am not sure: route me to the right one']]);
  const country = h('select', { class: 'input' }, h('option', { value: '', text: t('Choose…') }), (c.countries || []).map((x) => h('option', { value: x.code, text: x.name + (lead && !x.WGMN && !x.WNNN ? ' · ' + t('no network yet') : '') })));
  const presence = h('small', { class: 'muted', role: 'status' });
  country.addEventListener('change', () => { const x = (c.countries || []).find((y) => y.code === country.value); presence.textContent = !x || !lead ? '' : !x.WGMN && !x.WNNN ? t('Neither network is in this country yet: country leadership is open for both.') : tf('Already present: {1}. Opportunities may still be open; HQ will tell you which.', [x.WGMN ? 'WGMN' : '', x.WNNN ? 'WNNN' : ''].filter(Boolean).join(', ')); });
  const region = inp({ maxlength: 120 }), district = inp({ maxlength: 120 }), community = inp({ maxlength: 120 });
  const chap = radios('w-chap', [['yes', 'Yes, I am in a chapter'], ['no', 'No, please link me to a chapter or a new one'], ['unsure', 'I am not sure']]);
  const chapName = inp({ maxlength: 160, placeholder: t('Name or place of the chapter') }); const chapF = fld('Which chapter?', chapName); chapF.hidden = true;
  chap.addEventListener('change', () => { chapF.hidden = val('w-chap') !== 'yes'; });
  const interest = radios('w-int', Object.entries(c.interest || {}));
  const motivation = h('textarea', { class: 'input', rows: 4, maxlength: 3000 }), capacity = h('textarea', { class: 'input', rows: 3, maxlength: 3000 });
  const langs = inp({ maxlength: 190, placeholder: t('For example: English, Hausa') });
  const consent = h('input', { type: 'checkbox' }), privacy = h('input', { type: 'checkbox' });
  const trap = h('input', { name: 'website', tabindex: '-1', autocomplete: 'off', 'aria-hidden': 'true', style: 'position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);opacity:0;pointer-events:none' });      // no offset: in Arabic a left offset widens the page
  const err = said(h('p', { class: 'err', role: 'alert' })); const btn = h('button', { class: 'btn btn--block', type: 'submit', text: t('Send my form') });
  const fields = [h('h2', { style: 'margin:0', text: t(FORM_HEAD[k]) }),
    fld('Your full name', name), fld('How should we contact you?', method), fld('Email address', email, 'Needed if you chose email. We send your reference here.'), fld('Phone or WhatsApp number, with the country code', phone),
    fld('Your age group', age, 'We ask the group only, never your date of birth. WGMN is for women of 30 and above; WNNN for young women of 18 to 29.'),
    lead ? fld('Network of interest', net) : null,
    fld(k === 'eoi_diaspora' ? 'Country where you live now' : 'Country', country), presence,
    fld(k === 'eoi_diaspora' ? 'City or region' : 'State, region or province', region),
    fld(k === 'membership' ? 'District or local government area' : 'District or locality (optional)', district), fld('Community (optional)', community)];
  if (k === 'membership') fields.push(fld('Are you already connected to a WODDI chapter?', chap), chapF);
  else fields.push(fld('Area of interest', interest), fld(k === 'eoi_diaspora' ? 'Why do you wish to serve, and what experience or African diaspora community connections can you bring?' : 'Why do you wish to serve, and what experience or community connections can help you establish the network?', motivation),
    fld(k === 'eoi_diaspora' ? 'What time, practical support and local opportunities can you contribute?' : 'What time, support and local language capacity can you bring to the role?', capacity), fld('Languages you speak', langs));
  fields.push(h('label', { style: 'display:flex;gap:10px;align-items:flex-start' }, consent, h('span', { text: t(k === 'membership' ? 'WODDI may contact me about my membership placement using these details.' : 'WODDI may contact me about this leadership interest using these details.') })),
    h('label', { style: 'display:flex;gap:10px;align-items:flex-start' }, privacy, h('span', {}, t('I have read the privacy notice.'), ' ', h('a', { href: '/privacy?lang=' + i18n.lang, target: '_blank', rel: 'noopener', text: t('Read it') }))),
    h('p', { class: 'muted', style: 'font-size:13px;margin:0', text: t(lead ? 'This form does not promise an appointment. HQ reviews every expression of interest.' : 'Sending this form does not yet make you a verified member. The WODDI team will contact you.') }), trap, err, btn);
  const root = h('form', { style: 'display:grid;gap:14px;margin-top:10px', novalidate: true }, ...fields);
  root.addEventListener('submit', async (e) => {
    e.preventDefault(); err.textContent = ''; btn.disabled = true;
    const body = { full_name: name.value, contact_method: val('w-method') || 'email', email: email.value, phone: phone.value, age_group: val('w-age'), network: val('w-net'), country: country.value, region: region.value, district: district.value, community: community.value,
      chapter_status: val('w-chap'), chapter_name: chapName.value, interest: val('w-int'), motivation: motivation.value, capacity: capacity.value, languages: langs.value, consent_contact: consent.checked, privacy_ack: privacy.checked, lang: i18n.lang, channel: ch, website: trap.value };
    try {
      const r = await api(`/public/w/${c.code}/submit`, body);
      root.replaceChildren(h('div', { role: 'status', style: 'display:grid;gap:10px' }, h('h2', { style: 'margin:0', text: t('Thank you. Your form has arrived.') }),
        h('p', { style: 'font-size:18px;margin:0' }, t('Your reference:'), ' ', h('b', { text: r.ref })),
        h('p', { style: 'margin:0', text: t(r.again ? 'You had sent this form before, so your details were updated. Your reference stays the same.' : 'Keep this reference. If you gave an email address, we have sent it to you with the next steps.') }),
        h('p', { style: 'margin:0', text: t(lead ? 'The WODDI team will review your interest and contact you if your profile fits an open opportunity.' : 'The WODDI team for your network and area will contact you about joining, your chapter and your first activity.') })));
      root.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (x) { err.textContent = t(x.message); btn.disabled = false; }
  });
  return root;
}
