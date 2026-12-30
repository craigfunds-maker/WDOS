/* v109.138: an organisation answers WODDI's partner invitation (the button in the email), or asks not to be written to again.
 * Signed in or not. The page speaks the email's language: English, French, Portuguese or Arabic. */
import { h, icon } from '../ui.js';
import { api } from '../api.js';

const T = {
  en: { title: 'Partner with WODDI', lede: 'Thank you for reading our invitation. Tell WODDI Headquarters how {org} would like to work with the WODDI Good Mother Network (WGMN, women aged 30 and above) and the WODDI Nurture Next-Gen Network (WNNN, young women aged 18 to 29).',
    q: 'Your answer', name: 'Name of the person we should contact', role: 'Their role in the organisation', email: 'Email', phone: 'Phone or WhatsApp, with the country code', msg: 'Anything you would like to tell us (optional)', send: 'Send to WODDI Headquarters',
    done: 'Thank you. Your answer is with WODDI Headquarters, and we will be in touch soon.', again: 'You have already answered. You can send another answer if something has changed.', links: 'The registration links for women',
    out_t: 'Stop emails from WODDI', out_p: 'Press the button and WODDI will not write to {org} again.', out_b: 'Do not write to us again', out_ok: 'Done. WODDI will not write to {org} again.', bad: 'This link is not valid. Write to WODDI Headquarters instead.', need: 'Choose an answer.',
    c: { partner: 'We would like to partner with WODDI', share: 'We will share the invitation with our members and networks', introduce: 'We can introduce women to WGMN or WNNN', leaders: 'We can recommend women for volunteer leadership', call: 'Please contact us to arrange a call', not_now: 'Not at the moment' },
    f: { wgmn_lead: 'WGMN leadership: Lead Where You Live', wgmn_member: 'WGMN membership: No Woman Is Left Out', wnnn_lead: 'WNNN leadership: Your Leadership Starts Here', wnnn_member: 'WNNN membership: Becoming More, Becoming Ready' } },
  fr: { title: 'Devenir partenaire de WODDI', lede: 'Merci d\'avoir lu notre invitation. Dites au siège de WODDI comment {org} souhaite travailler avec le WODDI Good Mother Network (WGMN, femmes de 30 ans et plus) et le WODDI Nurture Next-Gen Network (WNNN, jeunes femmes de 18 à 29 ans).',
    q: 'Votre réponse', name: 'Nom de la personne à contacter', role: 'Sa fonction dans l\'organisation', email: 'E-mail', phone: 'Téléphone ou WhatsApp, avec l\'indicatif du pays', msg: 'Ce que vous souhaitez nous dire (facultatif)', send: 'Envoyer au siège de WODDI',
    done: 'Merci. Votre réponse est arrivée au siège de WODDI et nous vous contacterons bientôt.', again: 'Vous avez déjà répondu. Vous pouvez envoyer une nouvelle réponse si quelque chose a changé.', links: 'Les liens d\'inscription pour les femmes',
    out_t: 'Ne plus recevoir d\'e-mails de WODDI', out_p: 'Appuyez sur le bouton et WODDI n\'écrira plus à {org}.', out_b: 'Ne plus nous écrire', out_ok: 'C\'est fait. WODDI n\'écrira plus à {org}.', bad: 'Ce lien n\'est pas valide. Écrivez plutôt au siège de WODDI.', need: 'Choisissez une réponse.',
    c: { partner: 'Nous souhaitons devenir partenaire de WODDI', share: 'Nous partagerons l\'invitation avec nos membres et nos réseaux', introduce: 'Nous pouvons présenter des femmes au WGMN ou au WNNN', leaders: 'Nous pouvons recommander des femmes pour des postes de responsables bénévoles', call: 'Contactez-nous pour organiser un appel', not_now: 'Pas pour le moment' },
    f: { wgmn_lead: 'Leadership WGMN : Lead Where You Live', wgmn_member: 'Adhésion WGMN : No Woman Is Left Out', wnnn_lead: 'Leadership WNNN : Your Leadership Starts Here', wnnn_member: 'Adhésion WNNN : Becoming More, Becoming Ready' } },
  pt: { title: 'Ser parceira da WODDI', lede: 'Obrigada por ler o nosso convite. Diga à sede da WODDI como a {org} gostaria de trabalhar com a WODDI Good Mother Network (WGMN, mulheres com 30 anos ou mais) e a WODDI Nurture Next-Gen Network (WNNN, jovens mulheres dos 18 aos 29 anos).',
    q: 'A sua resposta', name: 'Nome da pessoa a contactar', role: 'A sua função na organização', email: 'E-mail', phone: 'Telefone ou WhatsApp, com o indicativo do país', msg: 'O que nos quiser dizer (opcional)', send: 'Enviar à sede da WODDI',
    done: 'Obrigada. A sua resposta chegou à sede da WODDI e entraremos em contacto em breve.', again: 'Já respondeu. Pode enviar outra resposta se algo tiver mudado.', links: 'As ligações de inscrição para as mulheres',
    out_t: 'Deixar de receber e-mails da WODDI', out_p: 'Carregue no botão e a WODDI não voltará a escrever à {org}.', out_b: 'Não voltem a escrever-nos', out_ok: 'Feito. A WODDI não voltará a escrever à {org}.', bad: 'Esta ligação não é válida. Escreva antes à sede da WODDI.', need: 'Escolha uma resposta.',
    c: { partner: 'Gostaríamos de ser parceiras da WODDI', share: 'Vamos partilhar o convite com os nossos membros e redes', introduce: 'Podemos apresentar mulheres à WGMN ou à WNNN', leaders: 'Podemos recomendar mulheres para a liderança voluntária', call: 'Contactem-nos para marcar uma chamada', not_now: 'Por agora não' },
    f: { wgmn_lead: 'Liderança WGMN: Lead Where You Live', wgmn_member: 'Adesão WGMN: No Woman Is Left Out', wnnn_lead: 'Liderança WNNN: Your Leadership Starts Here', wnnn_member: 'Adesão WNNN: Becoming More, Becoming Ready' } },
  ar: { title: 'الشراكة مع WODDI', lede: 'شكرًا لقراءتكم دعوتنا. أخبروا مقر WODDI كيف تودّ {org} العمل مع شبكة الأمهات الصالحات WGMN (للنساء في سن الثلاثين فما فوق) وشبكة رعاية الجيل القادم WNNN (للشابات من 18 إلى 29 عامًا).',
    q: 'إجابتكم', name: 'اسم الشخص الذي نتواصل معه', role: 'دوره في المنظمة', email: 'البريد الإلكتروني', phone: 'الهاتف أو واتساب مع رمز البلد', msg: 'ما تودّون إخبارنا به (اختياري)', send: 'إرسال إلى مقر WODDI',
    done: 'شكرًا لكم. وصلت إجابتكم إلى مقر WODDI وسنتواصل معكم قريبًا.', again: 'لقد أجبتم من قبل. يمكنكم إرسال إجابة أخرى إن تغيّر شيء.', links: 'روابط التسجيل للنساء',
    out_t: 'إيقاف رسائل WODDI', out_p: 'اضغطوا الزر ولن تكتب WODDI إلى {org} مرة أخرى.', out_b: 'لا تكتبوا إلينا مرة أخرى', out_ok: 'تم. لن تكتب WODDI إلى {org} مرة أخرى.', bad: 'هذا الرابط غير صالح. اكتبوا إلى مقر WODDI بدلًا من ذلك.', need: 'اختاروا إجابة.',
    c: { partner: 'نودّ الشراكة مع WODDI', share: 'سنشارك الدعوة مع عضواتنا وشبكاتنا', introduce: 'يمكننا تعريف النساء بشبكة WGMN أو WNNN', leaders: 'يمكننا ترشيح نساء للقيادة التطوعية', call: 'تواصلوا معنا لترتيب مكالمة', not_now: 'ليس الآن' },
    f: { wgmn_lead: 'قيادة WGMN: Lead Where You Live', wgmn_member: 'عضوية WGMN: No Woman Is Left Out', wnnn_lead: 'قيادة WNNN: Your Leadership Starts Here', wnnn_member: 'عضوية WNNN: Becoming More, Becoming Ready' } },
};

export async function render(root, params = {}) {
  const tok = String(params.token || '').toLowerCase();
  let d; try { d = await api('/public/partner/' + tok); } catch (e) { root.append(h('main', { class: 'verify-page' }, h('section', { class: 'card', style: 'padding:24px' }, h('p', { text: T.en.bad })))); return; }
  const L = T[d.lang] || T.en; const org = d.org.name; const sub = (s) => s.replaceAll('{org}', org);
  const logos = h('div', { style: 'display:flex;gap:10px;justify-content:center' }, ['woddi-disc', 'wgmn-disc', 'wnnn-disc'].map((f) => h('img', { src: `/assets/logos/email/${f}-160.png`, alt: f.split('-')[0].toUpperCase(), style: 'width:64px;height:64px;border-radius:50%' })));
  const box = h('section', { class: 'card', style: 'display:grid;gap:14px;padding:clamp(16px,2.4vw,26px);max-width:640px;margin:0 auto' });
  const page = h('main', { class: 'verify-page' }, h('div', { style: 'text-align:center;display:grid;gap:8px;margin-bottom:12px' }, logos, h('b', { style: 'color:#D4006A;letter-spacing:.5px', text: 'NO WOMAN IS LEFT OUT' })), box,
    h('p', { class: 'faint', style: 'text-align:center', text: 'Women of Divine Destiny Initiative (WODDI) · thewoddi.org' }));
  page.dir = d.lang === 'ar' ? 'rtl' : 'ltr'; page.lang = d.lang;      // this page only: the rest of WDOS keeps the visitor's own language and direction
  root.append(page);
  if (params.optout) {
    const msg = h('p', { role: 'status' });
    const b = h('button', { class: 'btn', type: 'button', onclick: async () => { b.disabled = true; try { await api('/public/partner/' + tok + '/optout', {}); box.replaceChildren(h('h1', { class: 'display', style: 'margin:0', text: L.out_t }), h('p', { text: sub(L.out_ok) })); } catch (e) { msg.textContent = e.message; b.disabled = false; } } }, L.out_b);
    box.replaceChildren(h('h1', { class: 'display', style: 'margin:0', text: L.out_t }), h('p', { class: 'muted', style: 'margin:0', text: sub(L.out_p) }), d.opted_out ? h('p', { text: sub(L.out_ok) }) : h('div', {}, b), msg);
    return;
  }
  const opts = Object.keys(L.c).map((k) => h('label', { class: 'check', style: 'margin:0' }, h('input', { type: 'radio', name: 'pc', value: k }), h('span', { text: L.c[k] })));
  const inp = (label, type = 'text', max = 160) => { const i = h('input', { class: 'input', type, maxlength: max }); return [h('label', { class: 'field' }, h('span', { text: label }), i), i]; };
  const [fn, iName] = inp(L.name); const [fr, iRole] = inp(L.role); const [fe, iEmail] = inp(L.email, 'email', 190); const [fp, iPhone] = inp(L.phone, 'tel', 80);
  const msgIn = h('textarea', { class: 'input', rows: 4, maxlength: 3000 }); const err = h('p', { class: 'err', role: 'alert' });
  const send = h('button', { class: 'btn', type: 'button', onclick: async () => {
    err.textContent = ''; const ch = box.querySelector('input[name=pc]:checked'); if (!ch) { err.textContent = L.need; return; }
    send.disabled = true;
    try { await api('/public/partner/' + tok, { choice: ch.value, contact_name: iName.value, contact_role: iRole.value, email: iEmail.value, phone: iPhone.value, message: msgIn.value });
      box.replaceChildren(h('div', { style: 'display:grid;justify-items:center;gap:10px;text-align:center' }, icon('check', 40), h('h1', { class: 'display', style: 'margin:0', text: L.title }), h('p', { text: L.done })), linksBox()); }
    catch (e) { err.textContent = e.message; send.disabled = false; } } }, L.send);
  const linksBox = () => h('div', { style: 'display:grid;gap:6px' }, h('b', { text: L.links }), ...['wgmn_lead', 'wgmn_member', 'wnnn_lead', 'wnnn_member'].map((k) => h('a', { href: d.forms[k], target: '_blank', rel: 'noopener', text: L.f[k] })));
  box.replaceChildren(h('h1', { class: 'display', style: 'margin:0', text: L.title }), h('p', { class: 'muted', style: 'margin:0', text: sub(L.lede) }), d.answered ? h('p', { class: 'notice', text: L.again }) : null,
    h('fieldset', { style: 'display:grid;gap:8px;border:0;padding:0;margin:0' }, h('legend', { style: 'font-weight:700;margin-bottom:6px', text: L.q }), ...opts),
    h('div', { class: 'grid2' }, fn, fr, fe, fp), h('label', { class: 'field' }, h('span', { text: L.msg }), msgIn), err, h('div', {}, send), linksBox());
}
