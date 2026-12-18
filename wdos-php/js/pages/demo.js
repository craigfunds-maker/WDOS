/* v109.122 (Azeez, 18 Dec 2026): #/hq/demo. HQ staff test every WDOS feature as a volunteer would, in a demo country, with
 * demo accounts (Ayo, Azeez, Mfon, the Founder, Prince, Chibuzor, and any others), without involving real volunteer leaders.
 * Open a demo dashboard in one tap; change a designation to see another dashboard; send an account's emails to a real inbox;
 * set a password for a phone; reset an account to fresh; delete one account or the whole demo. */
import { h, t, tf, toast, empty, sk, icon, ago } from '../ui.js';
import { api } from '../api.js';

const KIND = { leader: 'Volunteer leader', envoy: 'WODDI Envoy', member: 'Member' };
const LEVEL = { country: 'Country', state_region: 'State or region', lga: 'LGA or district', community_cluster: 'Ward or community cluster', chapter: 'Chapter' };

function twice(label, fn, cls = 'btn btn--ghost btn--s') {
  let armed = false, tm = null;
  const b = h('button', { class: cls, type: 'button', onclick: async () => {
    if (!armed) { armed = true; b.textContent = t('Tap again to confirm'); tm = setTimeout(() => { armed = false; b.textContent = label; }, 5000); return; }
    clearTimeout(tm); b.disabled = true; try { await fn(); } catch (x) { toast(t(x.message), '', 'error'); } b.disabled = false; armed = false; b.textContent = label; } }, label);
  return b;
}

function loginMessage(l, site) {
  return [tf('Hello {1},', l.first_name), '', t('Here is your WDOS demo login for testing. It is a test account in the WODDI Demo Country, so nothing you do touches real leaders or figures.'), '',
    t('Website') + ': ' + site, t('Email') + ': ' + l.email, t('Password') + ': ' + l.password, t('Your demo role') + ': ' + l.designation, '',
    t('If you are already signed in to WDOS with your own account on this phone, sign out first, or open the site in a private (incognito) tab.'),
    t('Please note anything that does not work, with a screenshot.')].join('\n');
}
async function copy(text, btn) {
  try { await navigator.clipboard.writeText(text); } catch {
    const ta = h('textarea', { style: 'position:fixed;opacity:0' }); ta.value = text; document.body.append(ta); ta.select(); try { document.execCommand('copy'); } catch { /* the reader can still select it */ } ta.remove();
  }
  const was = btn.textContent; btn.textContent = t('Copied'); setTimeout(() => { btn.textContent = was; }, 1800);
}
function loginsCard(r) {
  const all = r.logins.map((l) => loginMessage(l, r.site)).join('\n\n------------------------------\n\n');
  const allBtn = h('button', { class: 'btn btn--s', type: 'button', onclick: (e) => copy(all, e.currentTarget) }, icon('copy', 15), ' ', t('Copy all the logins'));
  return h('div', { class: 'card', style: 'border:2px solid var(--brand);margin-bottom:16px' }, h('div', { class: 'card__body' },
    h('h3', { style: 'margin-top:0', text: t('Logins to send to the testers') }),
    h('p', { style: 'margin:0 0 6px', html: '' }, h('b', { text: t('Copy them now. WDOS shows these passwords only once and keeps no readable copy.') }), ' ', t('Send each login privately to that person, not in a group chat. To stop a login working, make the logins again or make a new password for that person.')),
    h('div', { style: 'margin:10px 0 14px' }, allBtn),
    h('div', { style: 'display:grid;gap:12px' }, r.logins.map((l) => {
      const msg = loginMessage(l, r.site);
      return h('div', { style: 'border:1px solid var(--line);border-radius:12px;padding:12px' },
        h('b', { text: l.name }), h('small', { class: 'muted', style: 'display:block', text: l.designation }),
        h('div', { style: 'display:grid;grid-template-columns:auto 1fr;gap:4px 12px;margin:8px 0;font-size:15px' },
          h('span', { class: 'muted', text: t('Email') }), h('b', { text: l.email, style: 'word-break:break-all' }),
          h('span', { class: 'muted', text: t('Password') }), h('b', { text: l.password, style: 'font-family:ui-monospace,monospace;letter-spacing:1px' })),
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
          h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: (e) => copy(msg, e.currentTarget) }, icon('copy', 15), ' ', t('Copy the message')),
          h('a', { class: 'btn btn--quiet btn--s', href: 'https://wa.me/?text=' + encodeURIComponent(msg), target: '_blank', rel: 'noopener' }, t('Send on WhatsApp'))));
    }))));
}

export async function render(root) {
  const box = h('div', {}, sk.rows(4));
  root.append(h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('h1', { class: 'display', text: t('WDOS demo') }),
    h('p', { text: t('Test every WDOS feature exactly as a volunteer sees it, without involving real volunteer leaders. Demo accounts live in the WODDI Demo Country, are never counted in any figure, and real leaders never see them.') }))), box);
  let d;
  const load = async () => { try { d = await api('/hq/demo'); paint(); } catch (e) { box.replaceChildren(h('div', { class: 'card' }, empty('x', t('This page did not load'), e.message))); } };
  let logins = null;      // v109.123: shown once, kept only on this screen
  const reply = (r) => { if (r && r.accounts) d.accounts = r.accounts; paint(); };
  function roleForm(a, done) {
    const kind = h('select', { class: 'input' }, Object.entries(KIND).map(([k, l]) => h('option', { value: k, text: t(l) }))); kind.value = a ? a.kind : 'leader';
    const net = h('select', { class: 'input' }, ['WGMN', 'WNNN'].map((n) => h('option', { value: n, text: n }))); net.value = a ? a.network : 'WGMN';
    const pos = h('select', { class: 'input' });
    const fill = () => { const v = pos.value; pos.replaceChildren(...d.positions.map((p) => h('option', { value: p.code, text: t(LEVEL[p.level] || p.level) + ': ' + p[net.value] }))); pos.value = v || (a && a.position) || 'state_coordinator'; if (!pos.value) pos.selectedIndex = 0; };
    fill(); net.addEventListener('change', fill);
    const posWrap = h('label', { class: 'field' }, h('span', { text: t('Designation') }), pos);
    const sync = () => { posWrap.hidden = kind.value !== 'leader'; }; kind.addEventListener('change', sync); sync();
    return h('div', { style: 'display:grid;gap:10px;margin-top:10px' }, h('div', { class: 'row row--2' }, h('label', { class: 'field' }, h('span', { text: t('Type of account') }), kind), h('label', { class: 'field' }, h('span', { text: t('Network') }), net)), posWrap,
      h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { try { reply(await done({ kind: kind.value, network: net.value, position: pos.value })); toast(t('Saved. Open the dashboard to see it.'), '', 'ok'); } catch (x) { toast(t(x.message), '', 'error'); } } }, t('Save the designation')));
  }
  function card(a) {
    const mail = h('input', { class: 'input', type: 'email', value: a.mail_to || '', placeholder: t('A real inbox, for example your own') });
    const pwOut = h('div');
    const more = h('details', { style: 'margin-top:10px' }, h('summary', { text: t('Change, email, password, reset or delete'), style: 'cursor:pointer' }),
      h('h4', { text: t('Change the designation'), style: 'margin:12px 0 0' }), roleForm(a, (b) => api('/hq/demo/' + a.id + '/role', b)),
      h('h4', { text: t('Where this account\'s emails go'), style: 'margin:16px 0 6px' }), h('p', { class: 'muted', style: 'margin:0 0 6px', text: t('Every email WDOS sends this account goes to this inbox, marked [WDOS demo]. Leave it empty to send none.') }),
      h('div', { style: 'display:flex;gap:8px' }, mail, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { try { await api('/hq/demo/' + a.id + '/mail', { to: mail.value }); toast(t('Saved.'), '', 'ok'); } catch (x) { toast(t(x.message), '', 'error'); } } }, t('Save'))),
      h('h4', { text: t('Sign in on a phone'), style: 'margin:16px 0 6px' }), h('p', { class: 'muted', style: 'margin:0 0 6px', text: tf('Email: {1}. Make a password, then sign in with both on any phone. The password is shown once.', a.email) }),
      h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { try { const r = await api('/hq/demo/' + a.id + '/password', {}); pwOut.replaceChildren(h('p', {}, t('Email') + ': ', h('b', { text: r.email }), ' · ' + t('Password') + ': ', h('b', { text: r.password, style: 'font-family:ui-monospace,monospace' }))); } catch (x) { toast(t(x.message), '', 'error'); } } }, t(a.has_password ? 'Make a new password' : 'Make a password')), pwOut,
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin-top:16px' },
        twice(t('Reset to fresh'), async () => { reply(await api('/hq/demo/' + a.id + '/reset', {})); toast(t('Reset. The account starts again with the same name and designation.'), '', 'ok'); }),
        twice(t('Delete this demo account'), async () => { reply(await api('/hq/demo/' + a.id + '/delete', {})); toast(t('Deleted, with everything it did.'), '', 'ok'); })));
    return h('div', { class: 'card' }, h('div', { class: 'card__body' },
      h('div', { style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' }, h('div', { class: 'avatar', style: 'width:46px;height:46px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#D4006A,#7CB518);color:#fff;font-weight:700', text: a.first_name.slice(0, 1) }),
        h('div', { class: 'grow', style: 'min-width:200px' }, h('b', { text: a.name }), h('small', { style: 'display:block', text: a.designation }),
          h('small', { class: 'muted', text: [t(KIND[a.kind]), a.network, a.acceptance === 'pending' ? t('appointment not accepted yet') : '', a.last_seen_at ? tf('last used {1}', ago(a.last_seen_at)) : t('not used yet')].filter(Boolean).join(' · ') })),
        h('button', { class: 'btn', type: 'button', onclick: async () => { try { await api('/hq/demo/' + a.id + '/enter', {}); location.hash = '#/'; location.reload(); } catch (x) { toast(t(x.message), '', 'error'); } } }, icon('eye', 16), ' ', tf('Open {1}\'s dashboard', a.first_name))),
      more));
  }
  function paint() {
    const parts = [];
    if (!d.accounts.length) parts.push(h('div', { class: 'card' }, h('div', { class: 'card__body' }, h('p', { text: tf('Make the {1} and demo accounts for {2}, each with a demo designation. Nothing real is changed.', d.country_name, d.people.map((p) => p.first_name).join(', ')) }),
      h('button', { class: 'btn', type: 'button', onclick: async (e) => { e.target.disabled = true; try { reply(await api('/hq/demo/setup', {})); toast(t('The demo is ready.'), '', 'ok'); } catch (x) { toast(t(x.message), '', 'error'); e.target.disabled = false; } } }, t('Make the demo')))));
    else {
      if (logins) parts.push(loginsCard(logins));
      const some = d.accounts.some((a) => a.has_password);
      parts.push(h('div', { class: 'card', style: 'margin-bottom:16px' }, h('div', { class: 'card__body', style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' },
        h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { text: t('Logins for the testers') }), h('small', { class: 'muted', style: 'display:block', text: some ? t('Makes a new email-and-password login for every demo account, with a message ready to send. Logins sent before stop working.') : t('Makes an email-and-password login for every demo account, with a message ready to send on WhatsApp or by email.') })),
        (some ? (fn) => twice(t('Make logins for all testers'), fn, 'btn') : (fn) => h('button', { class: 'btn', type: 'button', onclick: (e) => { e.currentTarget.disabled = true; fn().finally(() => { e.currentTarget && (e.currentTarget.disabled = false); }); } }, t('Make logins for all testers')))(async () => {
          try { const r = await api('/hq/demo/logins', {}); logins = r; reply(r); toast(t('Logins made. Copy them now.'), '', 'ok'); window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (x) { toast(t(x.message), '', 'error'); }
        }))));
      parts.push(h('p', { class: 'muted', text: tf('{1} demo accounts in the {2}. Open one, test, then tap Back to HQ at the top of the page.', d.accounts.length, d.country_name) }), h('div', { style: 'display:grid;gap:14px' }, d.accounts.map(card)));
    }
    const fname = h('input', { class: 'input', placeholder: t('First name of the tester'), maxlength: 80 });
    parts.push(h('details', { class: 'card', style: 'margin-top:16px' }, h('summary', { class: 'card__body', style: 'cursor:pointer', text: t('Add another demo account') }),
      h('div', { class: 'card__body' }, h('label', { class: 'field' }, h('span', { text: t('First name') }), fname), roleForm(null, (b) => api('/hq/demo/add', Object.assign({ first_name: fname.value }, b))))));
    if (d.accounts.length && d.can_wipe) {
      const conf = h('input', { class: 'input', placeholder: 'DELETE', style: 'max-width:160px' });
      parts.push(h('div', { class: 'card', style: 'margin-top:16px' }, h('div', { class: 'card__body' }, h('h3', { text: t('Delete the whole demo'), style: 'margin-top:0' }),
        h('p', { class: 'muted', text: t('Deletes every demo account and everything they did, the demo chapters and the demo country. Real leaders and figures are not touched. Type DELETE to confirm.') }),
        h('div', { style: 'display:flex;gap:8px' }, conf, h('button', { class: 'btn btn--ghost', type: 'button', onclick: async () => { try { const r = await api('/hq/demo/wipe', { confirm: conf.value.trim() }); toast(tf('Deleted: {1} demo accounts and {2} records.', r.accounts, r.rows), '', 'ok'); load(); } catch (x) { toast(t(x.message), '', 'error'); } } }, t('Delete the demo'))))));
    }
    box.replaceChildren(...parts);
  }
  load();
}
