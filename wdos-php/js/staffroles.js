/* v109.136: the approved WODDI HQ staff roles. On Staff and logins a super administrator links each role to its login (WDOS then sets the
 * designation and the areas of the role). On the HQ dashboard each staff member sees her own role: what WODDI expects, whom she reports to,
 * who reports to her, what to watch and the pages she uses. The server decides everything; these cards only draw what it sends. */
import { h, t, tf, card, sk, empty, toast, avatar, icon, netTag } from './ui.js';
import { api } from './api.js';

const people = (list) => list && list.length ? list.map((p) => p.name).join(', ') : t('no login linked yet');

export function structureCard(onChange) {
  const body = h('div', {}, sk.rows(4));
  async function load() {
    let d; try { d = await api('/hq/staff/structure'); } catch (e) { body.replaceChildren(empty('x', 'The staff structure did not load', e.message)); return; }
    const pick = {}, line = {};
    const rows = d.roles.map((r) => {
      const held = d.logins.filter((l) => l.staff_role === r.key).map((l) => l.id);
      const sel = h('select', { class: 'input', multiple: true, size: 3, disabled: !d.can_manage, 'aria-label': tf('Logins for {1}', r.designation) },
        d.logins.map((l) => { const o = h('option', { value: l.id, text: l.name + (l.designation ? ' · ' + l.designation : '') + (l.status === 'suspended' ? ' (switched off)' : '') });
          o.selected = held.includes(l.id) || (!held.length && r.suggest.includes(l.id) && !l.staff_role); return o; }));
      pick[r.key] = sel;
      const to = h('select', { class: 'input', disabled: !d.can_manage, 'aria-label': tf('Whom {1} reports to', r.designation) }, [['none', 'Leads WODDI (reports to nobody here)'], ...d.roles.filter((x) => x.key !== r.key).map((x) => [x.key, x.designation])].map(([v, l]) => h('option', { value: v, text: t(l) })));
      to.value = r.reports_to ? r.reports_to.key : 'none'; line[r.key] = to;
      return h('div', { class: 'panel', style: 'display:grid;gap:10px' },
        h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;align-items:center' }, h('div', { class: 'grow', style: 'min-width:220px' }, h('b', { text: r.designation }), h('small', { class: 'muted', style: 'display:block', text: r.name })),
          r.network ? netTag(r.network) : null, h('span', { class: 'tag' + (r.holders.length ? ' tag--wnnn' : ' tag--bad'), text: r.holders.length ? t('Linked') : t('No login linked') })),
        h('small', { class: 'faint', text: r.areas === 'every' ? t('Opens every area of WDOS.') : tf('Opens: {1}.', r.areas.join('; ')) }),
        h('div', { class: 'grid2' }, h('label', { style: 'display:grid;gap:4px' }, h('small', { text: t('Login (hold Ctrl to choose more than one)') }), sel), h('label', { style: 'display:grid;gap:4px' }, h('small', { text: t('Reports to') }), to)),
        r.also_reports_to ? h('small', { class: 'faint', text: tf('Also reports to the {1} for that part of the work.', r.also_reports_to.designation) }) : null);
    });
    const unlisted = d.logins.filter((l) => !l.staff_role && !d.roles.some((r) => r.suggest.includes(l.id)));
    const msg = h('small', { role: 'status', class: 'muted' });
    const save = d.can_manage ? h('button', { class: 'btn', type: 'button', onclick: async () => {
      const assign = {}; for (const l of d.logins) assign[l.id] = '';
      for (const [k, sel] of Object.entries(pick)) for (const o of sel.selectedOptions) assign[o.value] = k;
      const reports = Object.fromEntries(Object.entries(line).map(([k, s]) => [k, s.value]));
      save.disabled = true; msg.textContent = '';
      try { const r = await api('/hq/staff/structure', { assign, reports_to: reports }); toast(t('Staff structure saved'), tf('{1} changes. Each login now opens the areas of its role.', r.changed), 'ok'); load(); onChange && onChange(); }
      catch (e) { msg.textContent = e.message; save.disabled = false; } } }, t('Save the staff structure')) : null;
    body.replaceChildren(h('div', { style: 'display:grid;gap:14px' },
      h('p', { class: 'muted', style: 'margin:0', text: t('Each approved role, the login that holds it and whom it reports to. Saving sets each login\'s designation and the areas it opens; the server refuses the rest. Suggested logins are already chosen; check them before you save.') }),
      ...rows,
      unlisted.length ? h('div', { class: 'panel', style: 'display:grid;gap:8px;border-color:var(--bad)' }, h('b', { text: tf('{1} logins are not on the approved staff list', unlisted.length) }),
        h('small', { class: 'muted', text: t('They keep the areas they have now. Switch off a login that should not be used, from HQ staff logins below.') }),
        h('div', { class: 'list' }, unlisted.map((l) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: l.name }), h('small', { text: (l.designation || t('No designation')) + ' · ' + l.email })))))) : null,
      d.can_manage ? h('div', { style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' }, save, msg) : h('p', { class: 'muted', style: 'margin:0', text: t('Only a super administrator can change the staff structure.') })));
  }
  load();
  return card('WODDI HQ staff structure', 'The approved HQ roles, who holds each, and the reporting line', body);
}

/* Her own role on the HQ dashboard. Nothing is shown to a login that has no role yet. */
export function roleCard() {
  const slot = h('div');
  api('/hq/me/role').then((d) => {
    const r = d.role; if (!r) return;
    const who = (x) => x ? h('div', { class: 'list' }, x.people.length ? x.people.map((p) => h('div', {}, avatar(p, 34), h('div', { class: 'grow' }, h('b', { text: p.name }), h('small', { text: x.designation })))) : h('div', {}, h('div', { class: 'grow' }, h('b', { text: x.designation }), h('small', { class: 'faint', text: t('No login linked yet') })))) : null;
    slot.replaceChildren(card(tf('Your role: {1}', r.designation), t('What WODDI expects of you in WDOS'), h('div', { class: 'row row--2' },
      h('div', { style: 'display:grid;gap:14px;align-content:start' },
        h('div', {}, h('small', { class: 'eyebrow', text: t('Your responsibilities') }), h('ul', { style: 'margin:6px 0 0;padding-left:20px;display:grid;gap:4px' }, r.duties.map((x) => h('li', { text: t(x) })))),
        h('div', {}, h('small', { class: 'eyebrow', text: t('Watch these every week') }), h('ul', { style: 'margin:6px 0 0;padding-left:20px;display:grid;gap:4px' }, r.measures.map((x) => h('li', { text: t(x) }))))),
      h('div', { style: 'display:grid;gap:14px;align-content:start' },
        h('div', {}, h('small', { class: 'eyebrow', text: t('You report to') }), r.reports_to ? who(r.reports_to) : h('p', { style: 'margin:6px 0 0', text: t('You lead WODDI.') }), r.also_reports_to ? who(r.also_reports_to) : null),
        r.team.length ? h('div', {}, h('small', { class: 'eyebrow', text: t('Reporting to you') }), h('div', { style: 'display:grid;gap:6px' }, r.team.map((x) => who(x)))) : null,
        h('div', {}, h('small', { class: 'eyebrow', text: t('Your pages') }), h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin-top:6px' }, r.pages.map((p) => h('a', { class: 'btn btn--ghost btn--s', href: p.href }, icon('route', 14), h('span', { text: t(p.label) })))))))));
  }).catch(() => {});
  return slot;
}
