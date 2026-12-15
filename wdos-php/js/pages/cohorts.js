/* v109.68: WODDI Institute cohorts, recruitment, graduation and alumni (area 31). Leaders see numbers for their area, never academic detail. */
import { h, t, tf, card, toast, api, tag, table, form, formPanel, action, opsNav, fmtDate, meter } from '../opsui.js';
import { sk, empty } from '../ui.js';
import { app } from '../app.js';

export async function render(root) {
  root.replaceChildren(sk.rows(5));
  let d; try { d = await api('/cohorts'); } catch (e) { root.replaceChildren(empty('x', t('Cohorts did not load'), e.message)); return; }
  const reload = () => render(root); const ST = d.stages;
  const cohortFields = [{ k: 'name', label: 'Cohort name' }, { type: 'row', fields: [{ k: 'network', label: 'Network', type: 'select', options: [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']] }, { k: 'recruitment_target', label: 'Recruitment target', type: 'number', min: 0 }] },
    { type: 'row', fields: [{ k: 'starts_on', label: 'Starts', type: 'date' }, { k: 'ends_on', label: 'Ends', type: 'date' }] }, { k: 'status', label: 'Status', type: 'select', options: [['recruiting', 'Recruiting'], ['running', 'Running'], ['closed', 'Closed']] }];
  const cards = d.items.map((c) => {
    const stageLine = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, Object.entries(ST).map(([k, l]) => h('span', { class: 'tag', text: tf('{1}: {2}', t(l), c.stages[k] || 0) })));
    const nom = c.status !== 'closed' && d.can_nominate ? formPanel('Nominate someone', [{ type: 'row', fields: [{ k: 'name', label: 'Name' }, { k: 'email', label: 'Email', type: 'email' }] }, { type: 'row', fields: [{ k: 'phone', label: 'Phone' }, { k: 'institution', label: 'Institution or organisation' }] },
      ...(d.hq ? [{ type: 'row', fields: [{ k: 'country_code', label: 'Country code', max: 4 }, { k: 'state_region', label: 'State or region' }] }] : [])], (v) => api(`/cohorts/${c.id}/nominate`, v), reload) : null;
    const people = d.hq && c.people.length ? table(['Person', 'Place', 'Stage', ''], c.people.map((p) => { const sel = h('select', { class: 'input', 'aria-label': t('Stage') }, Object.entries(ST).map(([k, l]) => h('option', { value: k, text: t(l), selected: k === p.stage ? true : null }))); const note = h('input', { class: 'input', placeholder: t('After graduation: impact (optional)'), value: p.impact_note || '' });
      return { cells: [h('div', {}, h('b', { text: p.name }), h('small', { class: 'muted', style: 'display:block', text: [p.email, p.phone, p.institution].filter(Boolean).join(' · ') }), p.referred_by ? h('small', { class: 'muted', style: 'display:block', text: tf(p.source === 'link' ? 'Joined through the link of {1}' : 'Nominated by {1}', p.referred_by) }) : null), [p.state_region, p.country_code].filter(Boolean).join(', '), tag(ST[p.stage], p.stage),
        h('span', { style: 'display:flex;gap:6px;flex-wrap:wrap' }, sel, note, action('Save', () => api(`/hq/cohorts/people/${p.id}`, { stage: sel.value, impact_note: note.value }), reload, 'btn btn--quiet btn--s'))] }; })) : null;
    const canRemind = d.hq && c.status === 'recruiting' && c.days_left > 0;
    const remind = d.hq ? h('div', { class: 'panel', style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' }, h('div', { class: 'grow' }, h('b', { text: t('Referral reminders to leaders') }),
      h('p', { class: 'muted', style: 'margin:4px 0 0', text: c.remind_on ? (c.remind_last ? tf('On. Leaders are reminded every Monday and Thursday until the cohort starts. Last sent {1}.', fmtDate(c.remind_last)) : t('On. Leaders are reminded every Monday and Thursday until the cohort starts.')) : (canRemind ? t('Off. Switch on to send the first reminder now, then every Monday and Thursday, in the app, on the phone and by email.') : t('Off. Set a start date in the future and keep the cohort recruiting to use reminders.')) })),
      c.remind_on ? action('Switch reminders off', () => api(`/hq/cohorts/${c.id}/reminders`, { on: false }), reload, 'btn btn--ghost btn--s') : (canRemind ? action('Switch reminders on', () => api(`/hq/cohorts/${c.id}/reminders`, { on: true }), reload, 'btn btn--s') : null)) : null;
    return card(c.name, [c.network || t('Both networks'), c.starts_on ? tf('starts {1}', fmtDate(c.starts_on)) : '', t(c.status)].filter(Boolean).join(' · '), h('div', { style: 'display:grid;gap:12px' },
      c.recruitment_target ? h('div', { style: 'display:grid;gap:4px' }, meter(c.recruitment_pct || 0), h('small', { text: tf('{1} enrolled of a target of {2}', c.enrolled, c.recruitment_target) })) : null,
      stageLine, remind, nom, d.hq ? formPanel('Change the cohort', cohortFields, (v) => api('/hq/cohorts', { ...v, id: c.id }), reload, c) : null, people));
  });
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, opsNav(app.user.is_hq, '#/cohorts'),
    h('p', { class: 'muted', style: 'margin:0', text: d.integration === 'ready' ? t('The Institute connection is ready; stages are kept here until it sends them.') : t('The live connection to the WODDI Institute is not switched on yet, so HQ updates each person\'s stage here.') }),
    d.hq ? formPanel('Open a cohort', cohortFields, (v) => api('/hq/cohorts', v), reload, { status: 'recruiting' }) : null,
    ...(cards.length ? cards : [empty('book', t('No Institute cohort yet'), '')])));
}
