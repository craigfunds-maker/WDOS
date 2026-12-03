/* v109.68: the leader's own appointment page: her letter and acceptance, her kit, orientation, WODDI policies, readiness and corrective actions. */
import { h, t, tf, card, toast, api, tag, action, meter, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';

export async function render(root) {
  root.replaceChildren(sk.rows(5));
  let d; try { d = await api('/my-role'); } catch (e) { root.replaceChildren(empty('x', t('This page did not load'), e.message)); return; }
  const reload = () => render(root); const parts = [];
  if (d.seat) {
    const s = d.seat; const commit = h('input', { type: 'checkbox', id: 'mr-commit' });
    parts.push(card(s.title, tf('Serving since {1}', fmtDate(s.since)), h('div', { style: 'display:grid;gap:12px' },
      s.accepted_at ? h('p', { style: 'margin:0', text: tf('You accepted this appointment on {1}.', fmtDate(s.accepted_at)) }) : h('div', { class: 'panel', style: 'display:grid;gap:10px' },
        h('b', { text: t('Accept your appointment') }), d.letter ? h('a', { href: '#/letters/' + d.letter.id, text: t('Read your letter of appointment') }) : h('small', { class: 'muted', text: t('Your letter of appointment will appear here once HQ has approved it.') }),
        h('label', { class: 'check', for: 'mr-commit', style: 'margin:0' }, commit, h('span', { text: t('I accept this appointment, its responsibilities and WODDI\'s policies, and I will serve as a volunteer leader of WODDI.') })),
        action('Accept the appointment', () => api('/my-role/accept', { commit: commit.checked }), () => { toast(t('Accepted'), t('Thank you.'), 'ok'); reload(); })))));
    const r = d.readiness;
    parts.push(card(tf('Your readiness: {1} of 100', r.score), t('What makes you a fully operational leader.'), h('div', { style: 'display:grid;gap:10px' }, meter(r.score),
      h('div', { class: 'list' }, r.steps && Object.values(r.steps).filter((x) => x.points).map((x) => h('div', {}, h('span', { text: x.done ? '✓' : '○', 'aria-hidden': 'true', style: 'width:20px' }), h('span', { class: 'grow', text: t(x.label) }), tag(x.done ? 'Done' : 'To do', x.done ? 'approved' : 'pending')))))));
    parts.push(card(t('Your leadership kit'), '', h('div', { style: 'display:grid;gap:10px' },
      d.job_description ? h('details', { class: 'panel', style: 'padding:10px 14px' }, h('summary', { style: 'cursor:pointer' }, h('b', { text: t('Your job description') })), h('p', { style: 'white-space:pre-wrap;margin:10px 0 0', text: d.job_description.body })) : h('small', { class: 'muted', text: t('HQ has not yet written the job description for this role.') }),
      h('div', { class: 'list' }, d.kit.map(([l, href]) => h('a', { class: 'list__link', href, text: t(l) }))))));
  }
  if (d.policies.length) parts.push(card(t('WODDI policies'), t('Read each one and acknowledge it. When a policy changes you will be asked again.'), h('div', { style: 'display:grid;gap:10px' }, d.policies.map((p) => h('details', { class: 'panel', style: 'padding:10px 14px' },
    h('summary', { style: 'cursor:pointer;display:flex;gap:8px;align-items:center' }, h('b', { class: 'grow', text: p.title }), tag(p.acked_at ? 'Acknowledged' : 'To read', p.acked_at ? 'approved' : 'pending')),
    h('p', { style: 'white-space:pre-wrap;margin:10px 0', text: p.body }), p.acked_at ? h('small', { class: 'muted', text: tf('Acknowledged on {1}', fmtDate(p.acked_at)) }) : action('I have read and I follow this policy', () => api(`/policies/${p.id}/ack`, {}), reload))))));
  if (d.actions.length) parts.push(card(t('Corrective actions for you'), t('From WODDI Quality Assurance.'), h('div', { style: 'display:grid;gap:10px' }, d.actions.map((a) => { const n = h('textarea', { class: 'input', rows: 2, placeholder: t('What you did') });
    return h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: a.subject }), a.detail ? h('p', { style: 'margin:0', text: a.detail }) : null, a.due_on ? h('small', { text: tf('Due {1}', fmtDate(a.due_on)) }) : null, n, action('Mark it done', () => api(`/quality/actions/${a.id}/close`, { note: n.value }), reload)); }))));
  root.replaceChildren(parts.length ? h('div', { style: 'display:grid;gap:18px' }, ...parts) : empty('award', t('Nothing here for you yet'), t('Your appointment, kit and policies appear here when you hold a leadership seat.')));
}
