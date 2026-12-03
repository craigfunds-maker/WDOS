/* v109.68: resource requests (area 34): asked for, approved by someone else at HQ, released, and accounted for with evidence. */
import { h, t, tf, card, toast, api, tag, table, form, action, opsNav, fmtDate, money, qs, upload } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { app } from '../app.js';

const ST = { submitted: 'Waiting for HQ', approved: 'Approved, not yet released', disbursed: 'Released, to be accounted for', accounted: 'Accounted for', rejected: 'Not approved' };
export async function render(root) {
  root.replaceChildren(sk.rows(5));
  let d; try { d = await api('/finance/requests'); } catch (e) { root.replaceChildren(empty('x', t('Resource requests did not load'), e.message)); return; }
  const reload = () => render(root); const pre = Number(qs().get('programme')) || '';
  const f = form([{ k: 'programme_id', label: 'For which programme', type: 'select', options: [['', 'Not for a programme'], ...d.programmes.map((p) => [p.id, p.name])], value: pre },
    { k: 'title', label: 'What is needed' }, { type: 'row', fields: [{ k: 'amount', label: 'Amount', type: 'number', min: 0, step: '0.01' }, { k: 'currency', label: 'Currency', value: 'NGN', max: 4 }] }, { k: 'purpose', label: 'Why it is needed and how it will be used', type: 'textarea' }]);
  const ack = h('input', { type: 'checkbox', id: 'fin-ack' });
  const newReq = h('details', { class: 'panel', style: 'padding:10px 14px', open: pre ? true : null }, h('summary', { style: 'cursor:pointer' }, h('b', { text: t('Request resources') })),
    h('div', { style: 'display:grid;gap:12px;margin-top:12px' }, f.node, h('div', { class: 'panel', style: 'display:grid;gap:6px' }, h('b', { text: t("WODDI's financial rules") }), h('ul', { style: 'margin:0' }, d.rules.map((r) => h('li', { text: t(r) }))),
      h('label', { class: 'check', for: 'fin-ack', style: 'margin:0' }, ack, h('span', { text: t('I have read these rules and I follow them.') }))),
      action('Send the request to HQ', () => api('/finance/requests', { ...f.values(), policy_ack: ack.checked }), () => { toast(t('Sent to HQ'), '', 'ok'); reload(); })));
  const rows = d.items.map((r) => {
    const tools = h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;align-items:flex-start' });
    if (d.can_decide && r.status === 'submitted') { const n = h('input', { class: 'input', placeholder: t('Note (required to refuse)'), style: 'min-width:180px' }); tools.append(n, action('Approve', () => api(`/hq/finance/requests/${r.id}/decide`, { decision: 'approve', note: n.value }), reload), action('Refuse', () => api(`/hq/finance/requests/${r.id}/decide`, { decision: 'reject', note: n.value }), reload, 'btn btn--ghost btn--s')); }
    if (d.can_decide && r.status === 'approved') tools.append(action('Record the release of funds', () => api(`/hq/finance/requests/${r.id}/decide`, { decision: 'disbursed' }), reload));
    if (r.status === 'disbursed' && (+r.requested_by === app.user.id || d.can_decide)) { const note = h('textarea', { class: 'input', rows: 2, placeholder: t('How it was spent') }); const file = h('input', { type: 'file', 'aria-label': t('Receipts or evidence') });
      tools.append(h('div', { class: 'panel', style: 'display:grid;gap:6px;min-width:240px' }, note, file, action('Account for it', async () => { if (!file.files[0]) throw new Error(t('Attach the receipts or evidence.')); return api(`/finance/requests/${r.id}/account`, { note: note.value, file_id: await upload(file.files[0]) }); }, reload))); }
    if (r.evidence_file_id) tools.append(h('a', { class: 'btn btn--quiet btn--s', href: `/api/finance/requests/${r.id}/evidence`, target: '_blank', rel: 'noopener', text: t('Evidence') }));
    return { cells: [h('div', {}, h('b', { text: r.title }), h('small', { class: 'muted', style: 'display:block', text: [r.programme, r.requester, fmtDate(r.requested_at)].filter(Boolean).join(' · ') }), r.purpose ? h('small', { style: 'display:block', text: r.purpose }) : null, r.decision_note ? h('small', { class: 'muted', style: 'display:block', text: tf('HQ: {1}', r.decision_note) }) : null), money(r.currency, r.amount), tag(ST[r.status] || r.status, r.status), tools] };
  });
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/finance'), newReq,
    card(t('Resource requests'), t('WDOS records each approval and the evidence. Money itself moves outside WDOS, through WODDI HQ only.'), rows.length ? table(['Request', 'Amount', 'Status', ''], rows) : empty('book', t('No requests yet'), ''))));
}
