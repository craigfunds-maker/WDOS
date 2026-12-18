/* v109.121: WDOS Live on every dashboard (leaders, envoys, members, HQ): the next meetings she is invited to, with the flier,
 * a ticking countdown and the Join button once the room opens (30 minutes before). Nothing shows when none is coming. */
import { h, t, icon } from './ui.js';
import { api } from './api.js';
export function liveCards() {
  const box = h('div');
  Promise.all([api('/live/mine'), import('./pages/live.js'), import('./live/room.js')]).then(([r, { liveRow }, { liveCss }]) => {
    const soon = (r.upcoming || []).slice(0, 3); if (!soon.length) return; liveCss();
    box.replaceChildren(h('section', { class: 'card', style: 'margin-bottom:20px' }, h('div', { class: 'card__head' }, h('h3', {}, icon('camera', 18), ' ', t('WDOS Live meetings')), h('a', { class: 'btn btn--quiet btn--s', href: '#/live' }, t('See all'))),
      h('div', { class: 'card__body', style: 'display:grid;gap:16px' }, soon.map((m) => liveRow(m, { hq: !!r.can_schedule })))));
  }).catch(() => {});
  return box;
}
