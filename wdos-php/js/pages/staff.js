/* HQ: staff logins for the admin dashboard, and how each leader signs in. Passwords are never shown because WDOS does not keep them in a readable form. */
import { h, t, card, sk, empty, fmt, fmtDate, ago, toast, input, field, netTag, editForm, delButton } from '../ui.js';
import { api } from '../api.js';
import { download } from './coverage.js';
import { inviteCard, securityCard, roleButton } from '../staffsec.js';
import { activityCard } from '../staffactivity.js';      // v109.120
import { structureCard } from '../staffroles.js';      // v109.136

const csv = (rows) => rows.map((r) => r.map((v) => { const s = String(v ?? ''); return /[",\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; }).join(',')).join('\r\n');
/* A temporary password is shown once, with a copy button, and is gone when the box is closed. */
function showTemp(host, who, login, temp) {
  host.replaceChildren(h('div', { class: 'panel', role: 'status', style: 'display:grid;gap:8px' }, h('b', { text: 'Give these to ' + who + ' now. The password is shown only once.' }),
    h('div', { class: 'kv' }, h('div', {}, h('span', { text: 'Signs in with' }), h('b', { style: 'overflow-wrap:anywhere', text: login })), h('div', {}, h('span', { text: 'Temporary password' }), h('b', { style: 'font-family:ui-monospace,monospace;font-size:18px;letter-spacing:.04em', text: temp }))),
    h('small', { class: 'muted', text: 'At first sign-in WDOS asks for a new password. Pass this on in person or by a private message, never in a group.' }),
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { try { await navigator.clipboard.writeText(`WDOS sign-in: ${login}\nTemporary password: ${temp}\nhttps://${location.host}`); toast('Copied', '', 'ok'); } catch { toast('Copy it by hand', '', 'bad'); } } }, 'Copy'), h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => host.replaceChildren() }, 'I have passed it on'))));
  host.scrollIntoView({ block: 'center', behavior: 'smooth' });
}
export async function render(root) {
  const staff = h('div', {}, sk.rows(3)), leaders = h('div', {}, sk.rows(5)), tempBox = h('div'), formHost = h('div'); let leaderRows = [];
  const find = input({ type: 'search', placeholder: 'Find a leader by name, email or area', style: 'max-width:340px' });
  const access = h('div', {}, sk.rows(3));
  const sec = securityCard(() => { loadStaff(); loadAccess(); });
  root.append(tempBox, structureCard(() => { loadStaff(); loadAccess(); }), inviteCard(() => { loadStaff(); }), sec,
    card('HQ staff logins', 'People who can open the HQ admin dashboard', h('div', { style: 'display:grid;gap:16px;grid-template-columns:minmax(0,1fr)' }, staff, formHost)),
    card('What each staff login opens', 'A super administrator ticks the areas each person may use. The server refuses the others, so a hidden button is never the only protection.', access),
    activityCard(),
    card('How each leader signs in', 'WDOS does not keep any password in a form that can be read, so nobody, including HQ, can look one up. You can see what each leader signs in with, and give a new temporary password when she is locked out.', h('div', { style: 'display:grid;gap:12px;grid-template-columns:minmax(0,1fr)' }, h('a', { class: 'btn btn--ghost btn--s', href: '#/hq/logins', style: 'justify-self:start' }, t('Logins for many leaders at once, as a PDF')), find, leaders),
      h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => download('wdos-leader-sign-in.csv', csv([['Name', 'Position', 'Network', 'Area', 'Signs in with', 'Kind', 'Last seen (GMT)'], ...leaderRows.map((l) => [l.name, l.title, l.network, l.area, l.signs_in_with, l.kind, l.last_seen_at || 'Never'])])) }, 'Download the list')));
  const reset = async (p) => { try { const r = await api(`/hq/members/${p.id}/reset-password`, {}); showTemp(tempBox, p.name, p.signs_in_with, r.temporary_password); } catch (e) { toast('Not reset', e.message, 'bad'); } };
  const confirmBtn = (label, fn) => { let armed = false; const b = h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { if (!armed) { armed = true; b.textContent = 'Press again to confirm'; setTimeout(() => { armed = false; b.textContent = label; }, 4000); return; } fn(); } }, label); return b; };
  async function loadStaff() {
    let d; try { d = await api('/hq/staff'); } catch (e) { staff.replaceChildren(empty('x', 'The staff list did not load', e.message)); return; }
    staff.replaceChildren(h('div', { class: 'list list--wrap' }, d.items.map((p) => h('div', { style: 'flex-wrap:wrap' }, h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { text: p.name + (p.id === d.me ? ' (you)' : '') }), h('small', { style: 'overflow-wrap:anywhere', text: `${p.signs_in_with} · ${p.password}` }), h('small', { class: 'faint', text: 'Last seen ' + (p.last_seen_at ? ago(p.last_seen_at) : 'never') })),
      h('span', { class: 'tag ' + (p.role === 'super_admin' ? 'tag--wgmn' : ''), text: p.role === 'super_admin' ? 'Super administrator' : 'HQ staff' }), p.is_owner ? h('span', { class: 'tag tag--wnnn', text: t('Owner') }) : null, p.locked_by_lockdown && p.status === 'suspended' ? h('span', { class: 'tag tag--bad', text: t('Locked down') }) : null, p.status === 'suspended' ? h('span', { class: 'tag tag--bad', text: 'Switched off' }) : null,
      /* v109.54: change a staff login's name, email, phone or designation; delete it */
      (() => { const slot = h('div', { style: 'flex-basis:100%' });
        const edit = ((d.can_manage && !p.is_owner && (p.role !== 'super_admin' || d.is_owner)) || p.id === d.me) ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { if (slot.firstChild) { slot.replaceChildren(); return; }
          slot.replaceChildren(editForm('Change this staff login', [{ k: 'first_name', label: 'First name', value: p.first_name, max: 80 }, { k: 'last_name', label: 'Surname', value: p.last_name, max: 80 }, { k: 'email', label: 'Email (she signs in with it)', type: 'email', value: p.email }, { k: 'phone', label: 'Phone (optional)', type: 'tel', value: p.phone, max: 32 }, { k: 'designation', label: 'Designation', value: p.designation, max: 160 }],
            async (v) => { await api(`/hq/staff/${p.id}/edit`, v); toast(t('Saved'), `${v.first_name} ${v.last_name}`, 'ok'); slot.replaceChildren(); loadStaff(); loadAccess(); }, () => slot.replaceChildren())); } }, t('Edit')) : null;
        const tools = d.can_manage && p.id !== d.me && !p.is_owner && (p.role !== 'super_admin' || d.is_owner) ? [...(d.is_owner ? roleButton(p, () => { loadStaff(); loadAccess(); sec.reload(); }) : []), confirmBtn('New temporary password', () => reset(p)), confirmBtn(p.status === 'suspended' ? 'Switch back on' : 'Switch off', async () => { try { await api('/hq/staff/' + p.id, { active: p.status === 'suspended' }); loadStaff(); } catch (e) { toast('Not changed', e.message, 'bad'); } }),
          delButton('Delete login', async () => { await api(`/hq/staff/${p.id}/delete`, { confirm: true }); toast(t('Login deleted'), p.name, 'ok'); loadStaff(); loadAccess(); })] : [];
        return h('div', { style: 'display:contents' }, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, edit, ...tools), slot); })()))));
    if (!formHost.firstChild) {
      if (!d.can_manage) { formHost.append(h('p', { class: 'muted', style: 'margin:0', text: 'Only a super administrator can create, change, switch off or delete staff logins.' })); return; }
      const F = { first: input({ maxlength: 80, autocomplete: 'off' }), last: input({ maxlength: 80, autocomplete: 'off' }), email: input({ type: 'email', maxlength: 190, autocomplete: 'off' }), phone: input({ type: 'tel', maxlength: 32, autocomplete: 'off' }), designation: input({ maxlength: 160, autocomplete: 'off' }) }; const inv = h('input', { type: 'checkbox' }); inv.checked = true; const err = h('p', { class: 'err', role: 'alert' });
      formHost.append(h('div', { class: 'panel', style: 'display:grid;gap:14px' }, h('b', { text: 'Create a staff login' }), h('small', { class: 'muted', text: 'The new person sees everything HQ sees: every member, both networks and the confidential cases. Create a login only for WODDI staff who need that.' }),
        h('div', { class: 'row row--2' }, field('First name', F.first), field('Surname', F.last)), h('div', { class: 'row row--2' }, field('Email (she signs in with it)', F.email), field('Phone (optional)', F.phone)), field('Designation', F.designation), h('label', { class: 'check' }, inv, h('span', { text: 'Email a link to choose a password, instead of showing a temporary password' })), h('small', { class: 'muted', text: 'The new login opens every HQ area. Narrow it below under What each staff login opens.' }), err,
        h('div', {}, h('button', { class: 'btn', type: 'button', onclick: async () => { err.textContent = ''; try { const r = await api('/hq/staff', { first_name: F.first.value, last_name: F.last.value, email: F.email.value, phone: F.phone.value, designation: F.designation.value, send_invite: inv.checked }); if (r.invited) toast('Login created', 'A link to choose a password was emailed.', 'ok'); else showTemp(tempBox, F.first.value, r.email, r.temporary_password); loadAccess(); Object.values(F).forEach((x) => { x.value = ''; }); loadStaff(); } catch (e) { err.textContent = e.message; } } }, 'Create the login'))));
    }
  }
  const paint = () => { const q = find.value.trim().toLowerCase(); const list = leaderRows.filter((l) => !q || [l.name, l.signs_in_with, l.area, l.title].join(' ').toLowerCase().includes(q));
    leaders.replaceChildren(list.length ? h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ['Leader', 'Position', 'Signs in with', 'Password', 'Last seen', ''].map((c) => h('th', { text: c })))),
      h('tbody', {}, list.slice(0, 300).map((l) => h('tr', { style: 'cursor:default' }, h('td', {}, h('div', { class: 'who' }, h('div', {}, h('b', {}, h('a', { href: '#/members/' + l.id, text: l.name })), h('small', { text: l.member_no || '' })))), h('td', {}, h('div', {}, netTag(l.network), ' ', h('span', { text: l.title })), h('small', { class: 'muted', text: l.area })),
        h('td', {}, h('b', { style: 'overflow-wrap:anywhere', text: l.signs_in_with || 'Not recorded' }), h('small', { class: 'muted', style: 'display:block', text: l.kind + (l.fingerprint ? ' · fingerprint added' : '') })), h('td', {}, h('small', { text: l.password })), h('td', {}, h('small', { text: l.last_seen_at ? ago(l.last_seen_at) : 'Never' })),
        h('td', {}, confirmBtn('New temporary password', () => reset(l)))))))) : empty('users', q ? 'No leader matches' : 'No leader holds a seat yet', ''),
      ...(list.length > 300 ? [h('small', { class: 'faint', text: tf('Showing 300 of {1}. Type in the box to narrow the list.', fmt(list.length)) })] : [])); };
  find.addEventListener('input', paint);
  async function loadAccess() {
    let d; try { d = await api('/hq/staff/access'); } catch (e) { access.replaceChildren(empty('x', 'This list did not load', e.message)); return; }
    const feats = Object.entries(d.features); let names = {}; try { names = Object.fromEntries((await api('/hq/staff')).items.map((p) => [p.id, p])); } catch { names = {}; }
    const rows = d.staff.filter((s) => names[s.id]).map((s) => { const p = names[s.id]; const all = h('input', { type: 'checkbox', disabled: !d.can_manage || s.role === 'super_admin' }); all.checked = s.features === null;
      const boxes = feats.map(([k, label]) => { const c = h('input', { type: 'checkbox', disabled: !d.can_manage || s.role === 'super_admin' }); c.checked = s.features === null || s.features.includes(k); c.dataset.k = k; c.addEventListener('change', () => { if (!c.checked) all.checked = false; }); return h('label', { class: 'check', style: 'margin:0' }, c, h('span', { text: label })); });
      all.addEventListener('change', () => boxes.forEach((b) => { b.querySelector('input').checked = all.checked; }));
      const des = input({ maxlength: 160, value: s.designation || '', placeholder: 'Designation', disabled: !d.can_manage });
      return h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;align-items:center' }, h('b', { class: 'grow', text: p.name }), h('span', { class: 'tag' + (s.role === 'super_admin' ? ' tag--wgmn' : ''), text: s.role === 'super_admin' ? 'Super administrator: every area' : s.features === null ? 'Every area' : tf('{1} areas', s.features.length) })),
        field('Designation', des), h('label', { class: 'check', style: 'margin:0' }, all, h('b', { text: 'Every area' })), h('div', { class: 'grid2' }, boxes),
        d.can_manage && s.role !== 'super_admin' ? h('div', {}, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { const f = boxes.map((b) => b.querySelector('input')).filter((c) => c.checked).map((c) => c.dataset.k); try { await api('/hq/staff/' + s.id + '/access', { all: all.checked, features: f, designation: des.value }); toast('Saved', p.name, 'ok'); loadAccess(); } catch (e) { toast('Not saved', e.message, 'bad'); } } }, 'Save')) : null); });
    const roster = h('div', { class: 'list' }, d.roster.map((r) => h('div', { style: 'flex-wrap:wrap' }, h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { text: r.name }), h('small', { text: r.designation + ' · ' + r.email })),
      r.user_id ? h('span', { class: 'tag tag--wnnn', text: r.account_role === 'hq_admin' || r.account_role === 'super_admin' ? 'Has a staff login' : 'Has a WDOS account' }) : d.can_manage ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async (e) => { if (!confirm(tf('Create a staff login for {1} and email {2} a link to choose a password?', r.name, r.email))) return; e.currentTarget.disabled = true;
        try { const x = await api('/hq/staff', { first_name: r.first, last_name: r.last, email: r.email, designation: r.designation, all: r.features === null, features: r.features || [], send_invite: true }); if (!x.invited) showTemp(tempBox, r.first, x.email, x.temporary_password); else toast('Login created', tf('{1} has been emailed a link to choose a password.', r.email), 'ok'); loadAccess(); loadStaff(); } catch (x) { toast('Not created', x.message, 'bad'); e.currentTarget.disabled = false; } } }, 'Create login and email the link') : h('span', { class: 'tag', text: 'No login yet' }))));
    access.replaceChildren(h('div', { style: 'display:grid;gap:16px' }, h('p', { class: 'muted', style: 'margin:0', text: tf('Work that reaches HQ (reports, tasks, messages, meeting requests) is also emailed to {1}. Change it in System rules.', d.hq_inbox) }),
      d.roster.length ? h('b', { text: 'WODDI HQ staff' }) : null, d.roster.length ? roster : null, rows.length ? h('b', { text: 'Areas for each login' }) : null, ...rows));
  }
  loadAccess();
  loadStaff(); api('/hq/leader-logins').then((d) => { leaderRows = d.items; paint(); }).catch((e) => leaders.replaceChildren(empty('x', 'The list did not load', e.message)));
}
