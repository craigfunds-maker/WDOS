/* v109.71: the Chapter-Level Structure and Operational Framework. The seven chapter types, every chapter placed in the geographical
 * structure, unlimited chapters per cluster, the establishment process (proposal in WDOS, HQ screening and approval, registration and
 * leader, activation), what makes a chapter functional, the quarterly target of 2 to 3 new chapters per cluster, and the boundaries. */
import { h, t, tf, card, api, toast, table, kpiCard, tag, action, form, fmtDate } from '../opsui.js';
import { sk, empty } from '../ui.js';

export async function render(root) {
  root.replaceChildren(sk.rows(6));
  let d; try { d = await api('/chapter-framework'); } catch (e) { root.replaceChildren(empty('x', t('The chapter framework did not load'), e.message)); return; }
  const Q = d.quarter; const open = d.proposals.filter((p) => ['submitted', 'screening'].includes(p.status)).length;
  const steps = h('ol', { style: 'margin:0;padding-left:20px;display:grid;gap:4px' }, ['Identify a community or membership group, mobilise eligible members and identify a suitable chapter leader.', 'A leader (Community Cluster or above) or HQ proposes the chapter in WDOS, naming its type and its place in the structure.', 'WODDI HQ screens the proposal.', 'HQ approves it: WDOS registers the chapter in its cluster and appoints the proposed leader.', tf('The chapter becomes active when it reaches {1} members, and is full at {2}.', d.minimum, d.capacity)].map((s) => h('li', { text: t(s) })));
  const types = table(['Type', 'What it is', 'Chapters'], Object.entries(d.types).map(([k, l]) => ({ cells: [h('b', { text: t(l) }), h('small', { text: t(d.type_hints[k]) }), d.type_counts[k] || 0] })));
  const prop = d.can_propose ? proposalForm(d, () => render(root)) : null;
  const props = d.proposals.length ? h('div', { style: 'display:grid;gap:12px' }, d.proposals.map((p) => proposalCard(p, d.is_hq, () => render(root)))) : empty('grid', t('No chapter proposals yet'), '');
  const quarter = Q.clusters.length ? table(['Community cluster', 'Chapters', 'Members', tf('New in {1}', Q.quarter), 'Target'], Q.clusters.slice(0, 300).map((c) => ({ cells: [h('div', {}, h('b', { text: c.community }), h('small', { class: 'faint', style: 'display:block', text: [c.lga, c.state_region, c.country_code].filter(Boolean).join(' · ') })), c.chapters, c.members, c.new_this_quarter, tag(c.met ? 'Met' : tf('{1} to {2}', Q.target[0], Q.target[1]), c.met ? 'achieved' : 'pending')] })))
    : empty('grid', t('No community cluster has a chapter yet'), '');
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' },
    h('div', { class: 'row row--4' }, kpiCard('grid', 'Functional chapters', tf('{1} of {2}', d.functional.functional, d.functional.of_open), t('of the open chapters')),
      kpiCard('award', 'Clusters on target this quarter', tf('{1} of {2}', Q.met, Q.total), tf('{1} to {2} new chapters per cluster, {3}', Q.target[0], Q.target[1], Q.quarter)),
      kpiCard('send', 'Proposals waiting', open, d.is_hq ? t('for HQ screening') : t('in your area')), kpiCard('users', 'Members per chapter', tf('{1} to {2}', d.minimum, d.capacity), t('decision D03'))),
    h('p', { class: 'notice', style: 'margin:0', text: t(d.framework_note) }),
    card('How a chapter is established', 'Every chapter sits in the geographical structure (country, region, district, community cluster). A cluster can hold any number of chapters.', steps),
    card('The seven chapter types', null, types),
    card('A functional chapter', 'A chapter is not functional simply because a leader is appointed. WDOS checks these for every open chapter and shows them on each chapter page.', h('ul', { style: 'margin:0;padding-left:20px' }, ['An officially approved chapter leader', tf('At least {1} verified, registered members', d.minimum), 'Regular engagement: a meeting or activity in the last 30 days', "Consistent monthly reporting: last month's report submitted", 'Membership growth and retention over the last 90 days', 'Open: eligible, active or full'].map((x) => h('li', { text: t(x) })))),
    card('What a chapter may not do', 'Every proposal confirms these boundaries.', h('ul', { style: 'margin:0;padding-left:20px' }, d.boundaries.map((b) => h('li', { text: t('A chapter may not ' + b + '.') })))),
    prop ? card('Propose a chapter', d.is_hq ? t('HQ may also register a chapter directly from Chapters.') : t('Your proposal goes to WODDI HQ for screening.'), prop) : null,
    card(tf('Chapter proposals ({1})', d.proposals.length), null, props),
    card(tf('New chapters per community cluster, {1}', Q.quarter), tf('The target is {1} to {2} new chapters in each cluster every quarter.', Q.target[0], Q.target[1]), quarter)));
}

function proposalForm(d, done) {
  const me = d.my_place || {};
  const f = form([{ type: 'row', fields: [{ k: 'chapter_type', label: 'Chapter type', type: 'select', options: Object.entries(d.types) }, d.is_hq ? { k: 'network', label: 'Network', type: 'select', options: [['WGMN', 'WGMN'], ['WNNN', 'WNNN']] } : { k: 'network_fixed', label: 'Network', value: me.network || '', type: 'text' }] },
    { type: 'row', fields: [{ k: 'name', label: 'Chapter name' }, { k: 'host_name', label: 'Institution, profession, enterprise, faith community or association (not needed for geographical or virtual)' }] },
    { type: 'row', fields: [{ k: 'country_code', label: 'Country code (e.g. NG)', value: me.cc || '', max: 2 }, { k: 'state_region', label: 'State or region', value: me.state || '' }] },
    { type: 'row', fields: [{ k: 'lga', label: 'LGA or district', value: me.lga || '' }, { k: 'community', label: 'Community cluster', value: me.comm || '' }] },
    { type: 'row', fields: [{ k: 'expected_members', label: 'Expected members', type: 'number', min: 0 }, { k: 'proposed_leader_id', label: 'Proposed leader: the digits at the end of her membership number (optional)', type: 'number', min: 0 }] },
    { k: 'purpose', label: 'Purpose: why this chapter, and who it will serve', type: 'textarea' },
    { k: 'boundaries', label: 'I confirm the chapter will not collect dues, hold money, raise funds, sign contracts or make appointments in WODDI\'s name', type: 'check' }]);
  if (f.els.network_fixed) f.els.network_fixed.disabled = true;
  return h('div', { style: 'display:grid;gap:12px' }, f.node, h('div', {}, action('Send the proposal', () => { const v = f.values(); delete v.network_fixed; return api('/chapters/proposals', v); }, () => { toast(t('Proposal sent'), t('WODDI HQ has been told.'), 'ok'); done(); })));
}

function proposalCard(p, hq, done) {
  const note = h('input', { class: 'input', placeholder: t('Note to the proposer (needed when declining)'), maxlength: 1000 });
  const tone = { approved: 'approved', declined: 'declined', screening: 'pending', submitted: 'submitted' }[p.status];
  return h('div', { class: 'panel', style: 'display:grid;gap:8px' },
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, h('b', { text: p.name }), tag(p.status_label, tone), h('span', { class: 'tag', text: t(p.type_label) }), h('span', { class: 'tag', text: p.network })),
    h('small', { class: 'faint', text: [p.host_name, p.community, p.lga, p.state_region, p.country].filter(Boolean).join(' · ') + ' · ' + tf('proposed by {1} on {2}', p.proposed_by, fmtDate(p.created_at)) }),
    p.purpose ? h('p', { style: 'margin:0;white-space:pre-wrap', text: p.purpose }) : null,
    p.leader ? h('small', { text: tf('Proposed leader: {1}', p.leader.name) }) : null, p.screening_note ? h('small', { text: tf('HQ: {1}', p.screening_note) }) : null,
    p.chapter_id ? h('a', { href: '#/chapter/' + p.chapter_id, text: t('Open the chapter') }) : null,
    hq && ['submitted', 'screening'].includes(p.status) ? h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:start' }, note,
      p.status === 'submitted' ? action('Start screening', () => api(`/hq/chapters/proposals/${p.id}`, { action: 'screening', note: note.value }), done, 'btn btn--quiet btn--s') : null,
      action('Approve and register', () => api(`/hq/chapters/proposals/${p.id}`, { action: 'approve', note: note.value }), (r) => { toast(t('Chapter registered'), r.note || '', 'ok'); done(); }),
      action('Decline', () => api(`/hq/chapters/proposals/${p.id}`, { action: 'decline', note: note.value }), done, 'btn btn--ghost btn--s')) : null);
}
