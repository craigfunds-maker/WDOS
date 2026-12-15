/* v109.109: the Institute cohort referral drive on a volunteer leader's dashboard. One card per cohort HQ is running reminders for:
 * the days left, her own link to copy or send, and the women who have joined through it. Nothing shows when no drive is on. */
import { h, t, tf, icon, toast, fmtDate } from './ui.js';
import { api } from './api.js';

export function cohortDriveCards() {
  const slot = h('div', { class: 'cohortdrive', style: 'display:grid;gap:16px' }); slot.hidden = true;
  api('/cohort-drive').then((d) => {
    if (!d.items || !d.items.length) return;
    slot.hidden = false;
    slot.replaceChildren(...d.items.map((c) => {
      const msg = tf('{1} starts on {2}. Join here: {3}', c.name, fmtDate(c.starts_on, { day: 'numeric', month: 'long', year: 'numeric' }), c.link);
      const link = h('input', { class: 'input', readonly: true, value: c.link, 'aria-label': t('Your referral link for this cohort'), onfocus: (e) => e.target.select() });
      const copy = h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { try { await navigator.clipboard.writeText(c.link); } catch (e) { link.select(); document.execCommand('copy'); } toast(t('Link copied'), '', 'ok'); } }, icon('link', 16), h('span', { text: t('Copy my link') }));
      const wa = h('a', { class: 'btn btn--ghost btn--s', href: 'https://wa.me/?text=' + encodeURIComponent(msg), target: '_blank', rel: 'noopener', text: t('Send on WhatsApp') });
      const people = c.people.length ? h('details', {}, h('summary', { text: tf('See who joined through your link ({1})', c.referred) }),
        h('ul', { class: 'list', style: 'margin:8px 0 0;padding-inline-start:18px' }, c.people.map((p) => h('li', {}, h('b', { text: p.name }), h('small', { class: 'muted', text: ' · ' + t((d.stages || {})[p.stage] || p.stage) + ' · ' + fmtDate(p.created_at) }))))) : null;
      return h('section', { class: 'card nudge', 'data-cohort': c.id }, h('div', { class: 'card__body', style: 'display:grid;gap:12px' },
        h('small', { class: 'cdcard__kicker', text: t('WODDI Institute') }),
        h('h2', { class: 'display', style: 'margin:0', text: c.name }),
        h('p', { style: 'margin:0', text: c.days_left === 1 ? tf('Starts on {1}. 1 day to go.', fmtDate(c.starts_on, { day: 'numeric', month: 'long', year: 'numeric' })) : tf('Starts on {1}. {2} days to go.', fmtDate(c.starts_on, { day: 'numeric', month: 'long', year: 'numeric' }), c.days_left) }),
        h('p', { class: 'muted', style: 'margin:0', text: t('Use your referral link to invite women to this cohort. Everyone who joins through it is recorded under your name.') }),
        link, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, copy, wa, h('span', { class: 'tag tag--wnnn', text: c.referred === 1 ? t('1 woman has joined through your link') : tf('{1} women have joined through your link', c.referred) })),
        people));
    }));
  }).catch(() => {});
  return slot;
}
