/* v109.65: HQ staff invitations by email, the WDOS owner and the kill switch (Staff and logins page). The server enforces every rule
 * here (super administrator to invite, owner for super administrator invitations, roles and the kill switch), so a hidden
 * button is never the only protection. */
import { h, t, tf, card, sk, empty, ago, fmtDate, toast, input, field } from './ui.js';
import { api } from './api.js';

const STATUS = { pending: ['Waiting', ''], accepted: ['Accepted', 'wnnn'], revoked: ['Cancelled', 'bad'], expired: ['Expired', 'bad'] };
const copy = async (txt) => { try { await navigator.clipboard.writeText(txt); toast(t('Copied'), '', 'ok'); } catch { toast(t('Copy it by hand'), '', 'bad'); } };
const pwInput = (id) => input({ type: 'password', id, autocomplete: 'current-password', placeholder: t('Your WDOS password') });
const armed = (label, fn, cls = 'btn btn--ghost btn--s') => { let on = false; const b = h('button', { class: cls, type: 'button', onclick: () => { if (!on) { on = true; b.textContent = t('Press again to confirm'); setTimeout(() => { on = false; b.textContent = label; }, 4000); return; } fn(b); } }, label); return b; };

/** Invite by email: the form and the list of invitations. */
export function inviteCard(onChange) {
  const host = h('div', {}, sk.rows(3)), linkBox = h('div');
  const showLink = (email, link, mailed) => { linkBox.replaceChildren(h('div', { class: 'panel', role: 'status', style: 'display:grid;gap:8px' },
    h('b', { text: mailed ? tf('Invitation emailed to {1}.', email) : tf('Email is not working right now. Send this link to {1} yourself, by a private message only.', email) }),
    h('small', { class: 'muted', text: t('The link works once, only for this email, for 7 days. Anyone holding it can open this login, so never post it in a group.') }),
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, h('code', { style: 'overflow-wrap:anywhere;font-size:13px', text: link }), h('button', { class: 'btn btn--s', type: 'button', onclick: () => copy(link) }, t('Copy link')),
      h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => linkBox.replaceChildren() }, t('Close'))))); };
  async function load() {
    let d; try { d = await api('/hq/staff/invites'); } catch (e) { host.replaceChildren(e.status === 403 ? h('p', { class: 'muted', style: 'margin:0', text: t('Only a super administrator invites HQ staff.') }) : empty('x', t('This did not load'), e.message)); return; }
    const F = { email: input({ type: 'email', maxlength: 190, autocomplete: 'off', name: 'invitee_email', id: 'inv-email', 'data-lpignore': 'true' }), first: input({ maxlength: 80, autocomplete: 'off', name: 'invitee_first', id: 'inv-first' }), des: input({ maxlength: 160, autocomplete: 'organization-title', name: 'invitee_designation', id: 'inv-des', placeholder: t('For example Assistant IT Lead') }) };
    const role = h('select', { class: 'input', id: 'inv-role' }, h('option', { value: 'hq_admin', text: t('HQ administrator: only the areas ticked below') }),
      d.is_owner ? h('option', { value: 'super_admin', text: t('Super administrator: every area, and manages staff logins') }) : null);
    const all = h('input', { type: 'checkbox', id: 'inv-all' });
    const boxes = Object.entries(d.features).map(([k, label]) => { const c = h('input', { type: 'checkbox' }); c.dataset.k = k; c.addEventListener('change', () => { if (!c.checked) all.checked = false; }); return h('label', { class: 'check', style: 'margin:0' }, c, h('span', { text: t(label) })); });
    all.addEventListener('change', () => boxes.forEach((b) => { b.querySelector('input').checked = all.checked; }));
    const areas = h('div', { style: 'display:grid;gap:8px' }, h('b', { text: t('What this login may open') }), h('label', { class: 'check', style: 'margin:0' }, all, h('b', { text: t('Every area') })), h('div', { class: 'grid2' }, boxes));
    const pw = pwInput('inv-pw'); const pwRow = field(t('Your password (needed to invite a super administrator)'), pw); const show = (el, on) => { el.style.display = on ? '' : 'none'; };
    const superNote = h('p', { class: 'err', style: 'margin:0;display:none', text: t('A super administrator sees and changes everything, including other staff logins. Give it only to someone you would trust with the whole system.') });
    role.addEventListener('change', () => { const s = role.value === 'super_admin'; show(areas, !s); show(pwRow, s); show(superNote, s); }); show(pwRow, false);
    const err = h('p', { class: 'err', role: 'alert' });
    const send = h('button', { class: 'btn', type: 'button', id: 'inv-send', onclick: async () => {
      err.textContent = ''; send.disabled = true;
      const features = boxes.map((b) => b.querySelector('input')).filter((c) => c.checked).map((c) => c.dataset.k);
      if (/@/.test(F.des.value)) { err.textContent = t('The designation looks like an email address. Your browser may have filled it in. Type the job title instead.'); send.disabled = false; F.des.focus(); return; }
      try { const r = await api('/hq/staff/invites', { email: F.email.value, first_name: F.first.value, designation: F.des.value, role: role.value, all: all.checked, features, confirm_password: pw.value });
        toast(t('Invitation sent'), F.email.value, 'ok'); showLink(F.email.value.trim().toLowerCase(), r.link, r.mailed); F.email.value = ''; F.first.value = ''; F.des.value = ''; pw.value = ''; load(); }
      catch (e) { err.textContent = e.message; } finally { send.disabled = false; } } }, t('Send the invitation'));
    const form = d.lockdown ? h('p', { class: 'err', text: t('WDOS is in lockdown. Lift it below before inviting anyone.') }) : h('div', { class: 'panel', style: 'display:grid;gap:14px' },
      h('b', { text: t('Invite a staff member by email') }),
      h('small', { class: 'muted', text: t('She gets an email with a button. She types her name and chooses a password, or accepts with Google. After that she signs in with either. The link works for 7 days.') }),
      h('div', { class: 'row row--2' }, field(t('Email address'), F.email), field(t('First name (optional)'), F.first)), field(t('Designation'), F.des),
      field(t('Level of access'), role), superNote, areas, pwRow, err, h('div', {}, send));
    const items = d.items;
    const list = items.length ? h('div', { class: 'list list--wrap' }, items.map((i) => { const [st, tone] = STATUS[i.status] || [i.status, ''];
      const tools = i.status === 'accepted' ? [] : [i.status === 'pending' ? armed(t('Cancel'), async () => { try { await api(`/hq/staff/invites/${i.id}/revoke`, {}); load(); } catch (e) { toast(t('Not changed'), e.message, 'bad'); } }) : null,
        h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { try { const r = await api(`/hq/staff/invites/${i.id}/resend`, {}); toast(t('Sent again'), i.email, 'ok'); showLink(i.email, r.link, r.mailed); load(); } catch (e) { toast(t('Not sent'), e.message, 'bad'); } } }, i.status === 'pending' ? t('Send again') : t('Send a new link'))];
      return h('div', { style: 'flex-wrap:wrap' }, h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { style: 'overflow-wrap:anywhere', text: i.accepted_name || i.first_name || i.email }),
        h('small', { style: 'overflow-wrap:anywhere', text: [i.email, t(i.role_label), i.designation].filter(Boolean).join(' · ') }), h('small', { class: 'faint', text: i.areas.map((a) => t(a)).join(', ') }),
        h('small', { class: 'faint', text: i.status === 'accepted' ? tf('Accepted {1} with {2}', ago(i.accepted_at), i.accepted_with === 'google' ? 'Google' : t('a password')) : tf('Invited by {1}, {2} · sent {3} time(s) · works until {4}', i.invited_by, ago(i.created_at), i.sent_count, fmtDate(i.expires_at)) })),
        h('span', { class: 'tag' + (tone ? ' tag--' + tone : ''), text: t(st) }), h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, ...tools)); })) : h('p', { class: 'muted', style: 'margin:0', text: t('No invitations yet.') });
    host.replaceChildren(h('div', { style: 'display:grid;gap:16px' }, form, linkBox, h('b', { text: t('Invitations') }), list));
    onChange && onChange();
  }
  load();
  return card(t('Invite WODDI staff'), t('Add a staff member to the HQ admin dashboard by email and choose what her login opens.'), host);
}

/** The owner, the kill switch and what to do when the owner account itself is taken over. */
export function securityCard(onChange) {
  const host = h('div', {}, sk.rows(3));
  async function load() {
    let d; try { d = await api('/hq/security'); } catch (e) { host.replaceChildren(e.status === 403 ? h('p', { class: 'muted', style: 'margin:0', text: t('Only a super administrator sees this.') }) : empty('x', t('This did not load'), e.message)); return; }
    const parts = [];
    parts.push(h('div', { class: 'panel', style: 'display:grid;gap:6px' }, h('b', { text: t('WDOS owner') }),
      h('span', { text: d.owner ? `${d.owner.name} · ${d.owner.email}` + (d.is_owner ? ' ' + t('(you)') : '') : t('No owner is set yet.') }),
      h('small', { class: 'muted', text: t('Nobody else can change, switch off, demote, reset or delete the owner account. Only the owner invites super administrators and uses the kill switch.') })));
    if (d.lockdown) {
      const boxes = d.locked.map((p) => { const c = h('input', { type: 'checkbox' }); c.value = p.id; return h('label', { class: 'check', style: 'margin:0' }, c, h('span', { text: `${p.name} · ${p.email}` + (p.designation ? ' · ' + p.designation : '') })); });
      const pw = pwInput('ld-lift-pw'); const err = h('p', { class: 'err', role: 'alert' });
      parts.push(h('div', { class: 'panel', role: 'alert', style: 'display:grid;gap:10px;border-color:var(--bad, #c62828)' }, h('b', { text: tf('Lockdown is on since {1}', fmtDate(d.lockdown.at)) }),
        h('small', { text: (d.lockdown.via === 'server' ? t('Switched on from the server.') + ' ' : '') + (d.lockdown.reason ? tf('Reason: {1}', d.lockdown.reason) : '') }),
        d.is_owner ? h('div', { style: 'display:grid;gap:10px' }, h('small', { class: 'muted', text: t('Tick only the people you trust. Everyone else stays switched off. Then lift the lockdown.') }),
          boxes.length ? h('div', { style: 'display:grid;gap:6px' }, boxes) : h('small', { class: 'muted', text: t('No login is waiting.') }), field(t('Your password'), pw), err,
          h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { err.textContent = '';
            const ids = boxes.map((b) => b.querySelector('input')).filter((c) => c.checked).map((c) => Number(c.value));
            try { const r = await api('/hq/security/restore', { ids, end: true, confirm_password: pw.value }); toast(t('Lockdown lifted'), tf('{1} logins switched back on', r.restored), 'ok'); load(); onChange && onChange(); } catch (e) { err.textContent = e.message; } } }, t('Switch the ticked back on and lift the lockdown')))) : null));
    } else if (d.is_owner) {
      const reason = input({ maxlength: 300, id: 'ld-reason', placeholder: t('For example: a staff member left and kept access') }); const pw = pwInput('ld-pw'); const err = h('p', { class: 'err', role: 'alert' });
      parts.push(h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('b', { text: t('Kill switch') }),
        h('small', { text: t('Use this if someone takes over WDOS or a staff member who left still has access. It switches off every HQ login except yours, signs them out on every device, signs you out on your other devices and cancels every unused invitation. Members, leaders and envoys are not affected. You then switch back on only the people you trust.') }),
        field(t('Reason (kept in the record)'), reason), field(t('Your password'), pw), err,
        h('div', {}, armed(t('Lock down WDOS now'), async (b) => { err.textContent = ''; b.disabled = true;
          try { const r = await api('/hq/security/lockdown', { confirm: true, reason: reason.value, confirm_password: pw.value }); toast(t('Lockdown is on'), tf('{1} logins switched off · {2} invitations cancelled', r.locked, r.invites_cancelled), 'ok'); load(); onChange && onChange(); }
          catch (e) { err.textContent = e.message; b.disabled = false; } }, 'btn btn--s'))));
      if (d.super_admins.length) {
        const sel = h('select', { class: 'input', id: 'own-to' }, d.super_admins.map((s) => h('option', { value: s.id, text: s.name }))); const opw = pwInput('own-pw'); const oerr = h('p', { class: 'err', role: 'alert' });
        parts.push(h('details', { class: 'panel', style: 'padding:10px 14px' }, h('summary', { style: 'cursor:pointer' }, h('b', { text: t('Hand the owner account to another super administrator') })),
          h('div', { style: 'display:grid;gap:10px;margin-top:10px' }, h('small', { class: 'muted', text: t('Do this only when you are leaving the role. You lose the kill switch the moment it is done.') }), field(t('New owner'), sel), field(t('Your password'), opw), oerr,
            h('div', {}, armed(t('Hand over'), async () => { oerr.textContent = ''; try { await api('/hq/security/owner', { user_id: Number(sel.value), confirm_password: opw.value }); toast(t('Owner changed'), '', 'ok'); load(); onChange && onChange(); } catch (e) { oerr.textContent = e.message; } })))));
      }
    }
    parts.push(h('details', { class: 'panel', style: 'padding:10px 14px' }, h('summary', { style: 'cursor:pointer' }, h('b', { text: t('If the owner account itself is taken over') })),
      h('div', { style: 'display:grid;gap:8px;margin-top:10px' },
        h('small', { text: t('Recovery then runs from the server, which only people with the cPanel login can reach. The emergency script switches off every other HQ login, signs everyone out (including whoever holds the owner account), removes the owner account\'s password, Google link and fingerprints, and emails a fresh password link to the owner email you give it.') }),
        h('small', { text: t('In cPanel, open Cron Jobs and add this once, with "Once Per Minute". Remove it after the email arrives (the script refuses to run twice within 30 minutes):') }),
        h('code', { style: 'overflow-wrap:anywhere;font-size:13px', text: '/opt/cpanel/ea-php83/root/usr/bin/php /home/woddicrm/public_html/lib/breakglass.php --confirm=RECOVER --owner-email=YOUR-EMAIL' }),
        h('small', { class: 'muted', text: t('Put your own email address in place of YOUR-EMAIL. This is the same PHP the regular WDOS cron line uses.') }),
        h('small', { class: 'muted', text: t('Then also change the cPanel password, the Google Cloud and email account passwords any former staff knew, and the HQ email address under System rules.') }))));
    if (d.events.length) parts.push(h('details', { class: 'panel', style: 'padding:10px 14px' }, h('summary', { style: 'cursor:pointer' }, h('b', { text: t('Recent security changes') })),
      h('div', { class: 'list', style: 'margin-top:8px' }, d.events.map((e) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: e.action.replace(/_/g, ' ') }), h('small', { style: 'overflow-wrap:anywhere', text: [e.actor, e.detail].filter(Boolean).join(' · ') })), h('small', { class: 'faint', text: ago(e.created_at) }))))));
    host.replaceChildren(h('div', { style: 'display:grid;gap:14px' }, ...parts));
  }
  load();
  const c = card(t('Security and the kill switch'), t('Who owns WDOS, and how to take it back if a login falls into the wrong hands.'), host);
  c.reload = load; return c;
}

/** The owner changes a staff login between HQ administrator and super administrator (asks for her password). */
export function roleButton(p, after) {
  const slot = h('div', { style: 'flex-basis:100%' });
  const to = p.role === 'super_admin' ? 'hq_admin' : 'super_admin';
  const b = h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => {
    if (slot.firstChild) { slot.replaceChildren(); return; }
    const pw = pwInput('role-pw-' + p.id); const err = h('p', { class: 'err', role: 'alert' });
    slot.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('b', { text: to === 'super_admin' ? tf('Make {1} a super administrator', p.name) : tf('Make {1} an HQ administrator', p.name) }),
      field(t('Your password'), pw), err, h('div', {}, h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { err.textContent = '';
        try { await api(`/hq/staff/${p.id}/role`, { role: to, confirm_password: pw.value }); toast(t('Saved'), p.name, 'ok'); slot.replaceChildren(); after && after(); } catch (e) { err.textContent = e.message; } } }, t('Change')))));
  } }, p.role === 'super_admin' ? t('Make HQ administrator') : t('Make super administrator'));
  return [b, slot];
}
