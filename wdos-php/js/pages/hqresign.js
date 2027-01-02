/* v109.142: HQ > Resignations. Record that a leader, an Envoy, a Friend of WODDI or a member has resigned, with the date it took effect
 * and her letter. WDOS ends exactly that role on that date, so every dashboard counts the people WODDI has today. */
import { h, t, tf, card, fmtDate, toast, api, kpiCard, table, tag, nav, qs } from '../opsui.js';
import { field, said, empty, sk } from '../ui.js';
import { go } from '../app.js';

const BASE = '#/hq/resignations';
export async function render(root) {
  root.append(nav([[BASE, 'Resignations']], BASE));
  const box = h('div', { style: 'margin-top:14px' }, sk.rows(6)); root.append(box);
  try { await page(box); } catch (e) { box.replaceChildren(h('p', { class: 'err', text: e.message })); }
}
async function page(box) {
  const r = await api('/hq/resignations'); const N = r.people_now; const sum = (o) => Object.values(o || {}).reduce((a, b) => a + b, 0);
  const formBox = h('div', {}); recordForm(formBox, r);
  const undo = (x) => { let armed = false; const b = h('button', { class: 'btn btn--s btn--ghost', type: 'button', text: t('Undo'), onclick: async () => {
    if (!armed) { armed = true; b.textContent = t('Press again: recorded by mistake'); setTimeout(() => { armed = false; b.textContent = t('Undo'); }, 5000); return; }
    try { await api(`/hq/resignations/${x.id}/undo`, { confirm: true }); toast(t('Undone')); go(location.hash, true); } catch (e) { toast(t('Not undone'), e.message, 'bad'); } } }); return b; };
  box.replaceChildren(
    h('div', { class: 'row row--4' }, kpiCard('users', 'Active members', sum(N.members_active), tf('WGMN {1} · WNNN {2}', N.members_active.WGMN, N.members_active.WNNN)),
      kpiCard('tree', 'Serving leaders', sum(N.serving_leaders), tf('WGMN {1} · WNNN {2}', N.serving_leaders.WGMN, N.serving_leaders.WNNN)), kpiCard('globe', 'WODDI Envoys', N.envoys_active, tf('{1} Friends of WODDI', N.friends_active || 0)),
      kpiCard('logout', 'Resignations recorded', (N.resignations_recorded || {}).total || 0, tf('{1} this month', (N.resignations_recorded || {}).this_month || 0))),
    h('p', { class: 'muted', text: t(N.how_counted) }),
    card(t('Record a resignation'), t('Find the person, choose what she is resigning from, and give the date it took effect. Attach her letter if there is one.'), formBox, null),
    card(t('Resignation register'), Object.entries(r.by_role).map(([k, v]) => v + ' ' + t(({ leader: 'leaders', envoy: 'Envoys', friend: 'Friends', member: 'members' })[k] || k)).join(' · '),
      r.rows.length ? table(['Name', 'Member number', 'Resigned from', 'Country', 'Effective', 'Received by', 'Reason', 'Letter', 'Recorded by', ''],
        r.rows.map((x) => ({ cells: [h('b', { text: x.name }), x.member_no || '', x.position_code ? x.what : t(x.what), x.country || '', fmtDate(x.effective_on), t(x.source_label) + (x.received_on ? ' · ' + fmtDate(x.received_on) : ''), x.reason || '', x.letter_url ? h('a', { href: x.letter_url, target: '_blank', text: t('Open') }) : '',
          (x.by_name || '') + ' · ' + fmtDate(x.created_at), x.undone_at ? tag('Undone', '') : undo(x)] }))) : empty('logout', t('No resignations recorded'), ''), null),
    Object.keys(r.by_month).length ? card(t('By month and country'), null, h('div', { class: 'grid2' },
      table(['Month', 'Resignations'], Object.entries(r.by_month).reverse().map(([m, v]) => ({ cells: [m, v] }))), table(['Country', 'Resignations'], Object.entries(r.by_country).map(([c, v]) => ({ cells: [c || t('Not stated'), v] })))), null) : null);
}
function recordForm(box, meta) {
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Name, member number, email or phone') }); const found = h('div', { class: 'rsfound' }); let who = null;
  const step2 = h('div', { class: 'frform', hidden: true });
  const role = h('select', { class: 'input' }); const eff = h('input', { class: 'input', type: 'date', value: new Date().toISOString().slice(0, 10), max: new Date().toISOString().slice(0, 10) });
  const rec = h('input', { class: 'input', type: 'date', max: new Date().toISOString().slice(0, 10) });
  const src = h('select', { class: 'input' }, Object.entries(meta.sources).map(([k, l]) => h('option', { value: k, text: t(l) })));
  const reason = h('textarea', { class: 'input', rows: 2, maxlength: 500, placeholder: t('For example: personal commitments') }); const file = h('input', { type: 'file', accept: '.pdf,.jpg,.jpeg,.png,.doc,.docx' });
  const err = said(h('p', { class: 'err', role: 'alert' })); const who2 = h('p', { class: 'frnote' });
  let timer = null;
  q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(async () => {
    if (q.value.trim().length < 2) { found.replaceChildren(); return; }
    try { const r = await api('/hq/resignations/find?q=' + encodeURIComponent(q.value.trim()));
      found.replaceChildren(r.people.length ? h('ul', { class: 'suplist' }, r.people.map((p) => h('li', {}, h('a', { href: '#', onclick: (e) => { e.preventDefault(); pick(p); } },
        h('b', { text: p.name }), h('span', { class: 'muted', text: [p.member_no, p.network, p.country, p.status !== 'active' ? p.status : ''].filter(Boolean).join(' · ') }), h('span', { text: p.roles.map((x) => x.label).join(' · ') || t('No active role') }))))) : h('p', { class: 'muted', text: t('No one found') }));
    } catch (e) { found.replaceChildren(h('p', { class: 'err', text: e.message })); } }, 300); });
  function pick(p) {
    who = p; found.replaceChildren(); q.value = p.name; step2.hidden = false;
    who2.textContent = tf('{1}: {2}', p.name, p.roles.map((x) => x.label).join(' · ') || t('No active role'));
    role.replaceChildren(...p.roles.map((x, i) => h('option', { value: i, text: x.role === 'member' ? t('Leaves WODDI completely (every role and her chapter place end)') : tf('Resigns as {1}', x.label) })));
    if (!p.roles.length) role.append(h('option', { value: '', text: t('She has no active role to resign from') }));
  }
  const save = h('button', { class: 'btn', type: 'button', text: t('Record the resignation'), onclick: async () => {
    err.textContent = ''; if (!who || role.value === '') { err.textContent = t('Find the person and choose what she is resigning from.'); return; }
    const x = who.roles[Number(role.value)]; save.disabled = true;
    try {
      let fid = 0; if (file.files[0]) { const { packFile } = await import('../files.js'); const up = await api('/files', { name: file.files[0].name, data: await packFile(file.files[0]), purpose: 'resignation' }); fid = up.file.id; }
      const r = await api('/hq/resignations', { user_id: who.id, role: x.role, seat_id: x.seat_id || 0, effective_on: eff.value, received_on: rec.value, source: src.value, reason: reason.value, file_id: fid });
      toast(t('Resignation recorded'), r.what); go(location.hash, true);
    } catch (e) { err.textContent = e.message; save.disabled = false; }
  } });
  step2.append(who2, field(t('She is resigning from'), role), h('div', { class: 'row row--2' }, field(t('Date it took effect'), eff, t('Every count uses this date.')), field(t('Date WODDI received it (optional)'), rec)),
    field(t('How it was received'), src), field(t('Reason (optional)'), reason), field(t('Her letter (optional)'), file, t('A PDF, picture or Word file. Only HQ can open it.')), err, save);
  box.append(field(t('Find the person'), q), found, step2);
}
