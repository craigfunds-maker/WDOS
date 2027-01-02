/* v109.142: People I referred. A leader, an Envoy, a Friend of WODDI or a member sees the people she brought to WODDI and how far each
 * has gone: registered, the seven days done, placed in a chapter, appointed as a leader. Names are shortened; no contact details. */
import { h, t, tf, fmtDate, sk, empty, card } from '../ui.js';
import { api } from '../api.js';

const STEPS = [['registered', 'Registered'], ['journey', 'Seven days done'], ['chapter', 'In a chapter'], ['leader', 'Leader']];
export async function render(root) {
  const box = h('div', { class: 'rfmine' }, sk.rows(5)); root.append(box);
  let r; try { r = await api('/my/referred'); } catch (e) { box.replaceChildren(empty('users', t('People I referred'), t(e.message))); return; }
  const C = r.counts;
  const kpi = (n, l) => h('div', { class: 'frkpi' }, h('b', { text: String(n) }), h('span', { text: t(l) }));
  box.replaceChildren(h('h1', { class: 'display', text: t('People I referred') }),
    h('p', { class: 'lead', text: t('Everyone who joined WODDI through your link or named you when registering, and how far each has come.') }),
    h('div', { class: 'frkpis' }, kpi(C.referred, 'Referred'), kpi(C.journey, 'Completed the seven days'), kpi(C.chapter, 'In a chapter'), kpi(C.leader, 'Now leaders')),
    r.people.length ? h('ul', { class: 'rflist' }, r.people.map((p) => h('li', { class: 'rfcard' + (p.stage === 'left' ? ' is-left' : '') },
      h('div', { class: 'rfcard__top' }, h('b', { text: p.name }), h('span', { class: 'muted', text: [p.network, p.state, p.country].filter(Boolean).join(' · ') })),
      h('ol', { class: 'rfsteps', 'aria-label': t('How far she has come') }, STEPS.map(([k, l]) => h('li', { class: p.stages[k] ? 'on' : '', text: t(l) }))),
      h('p', { class: 'muted rfcard__meta', text: [tf('Referred {1}', fmtDate(p.referred_at)), p.stage === 'left' ? t('She has left WODDI') : '', p.chapter ? tf('Chapter: {1}', p.chapter) : '', p.seat ? p.seat : '', p.active_30d ? t('Active on WDOS this month') : ''].filter(Boolean).join(' · ') }))))
      : empty('users', t('No one yet'), t('Share your link. When someone joins with it, she appears here.')),
    r.friends.length ? card(t('Friends of WODDI I invited'), null, h('ul', { class: 'frlist' }, r.friends.map((f) => h('li', {}, h('div', {}, h('b', { text: f.name }), h('p', { class: 'frlist__s', text: t(f.status) + ' · ' + fmtDate(f.at) }))))), null) : null);
}
