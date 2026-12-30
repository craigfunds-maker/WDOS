/* v109.138: Leader learning (HQ). Who has not started the Personal Development Courses, who is learning and who is certified (all 12),
 * with filters, and a reminder HQ can send to the leaders chosen: in WDOS, on the phone and by email, at most one a day per leader. */
import { h, t, tf, icon, card, sk, empty, toast, fmtDate, agoIn, avatarOn } from '../ui.js';
import { api } from '../api.js';
import { kpiCard, meter } from '../opsui.js';
import { bars, seriesColor, legend } from '../charts.js';

const ST = { not_started: 'Not started', learning: 'Learning', certified: 'Certified' };
const F = { status: '', network: '', country: '', level: '', q: '' };

export async function render(root) {
  const body = h('div', {}, sk.rows(6));
  root.replaceChildren(h('div', { style: 'display:grid;gap:16px' }, h('div', {}, h('h1', { class: 'display', style: 'margin:0', text: t('Leader learning') }),
    h('p', { class: 'muted', style: 'margin:4px 0 0', text: t('The WODDI Volunteer Leadership Personal Development Courses: 12 courses of 5 lessons each, with a certificate for every course passed. Choose leaders and send them a reminder.') })), body));
  let deb;
  const load = async () => {
    let d; try { d = await api('/hq/learning?' + new URLSearchParams(F)); } catch (e) { body.replaceChildren(empty('bell', t('Leader learning did not load'), e.message)); return; }
    const S = d.summary; const pick = new Set();
    const kp = (st, ic, label, n, foot) => { const c = kpiCard(ic, label, n, foot, null); c.style.cursor = 'pointer'; if (F.status === st) c.style.outline = '2px solid var(--accent)'; c.addEventListener('click', () => { F.status = F.status === st ? '' : st; load(); }); return c; };
    const nb = h('div'); bars(nb, { rows: ['WGMN', 'WNNN'].map((n) => ({ label: n, segments: [{ name: t('Certified'), color: 'var(--s-wnnn)', value: d.by_network[n].certified }, { name: t('Learning'), color: 'var(--s-wgmn)', value: d.by_network[n].learning }, { name: t('Not started'), color: 'var(--line)', value: d.by_network[n].not_started }] })) });
    const sel = (k, opts, label) => { const s = h('select', { class: 'input', 'aria-label': t(label) }, opts.map(([v, l]) => h('option', { value: v, text: t(l), selected: F[k] === v }))); s.addEventListener('change', () => { F[k] = s.value; load(); }); return s; };
    const q = h('input', { class: 'input', type: 'search', value: F.q, placeholder: t('Search by name, position, area or country') });
    q.addEventListener('input', () => { clearTimeout(deb); deb = setTimeout(() => { F.q = q.value.trim(); load().then(() => { const n = body.querySelector('input[type=search]'); if (n) { n.focus(); n.setSelectionRange(n.value.length, n.value.length); } }); }, 350); });
    const count = h('b', { text: '0' }); const note = h('input', { class: 'input', maxlength: 600, placeholder: t('Add a line of your own (optional)') });
    const send = h('button', { class: 'btn', type: 'button', disabled: true, onclick: async () => { send.disabled = true;
      try { const r = await api('/hq/learning/notify', { ids: [...pick], note: note.value }); toast(t('Reminders sent'), tf('{1} leaders reminded ({2} by email). {3} left out: certified, or already reminded today.', r.sent, r.mailed, r.skipped), 'ok'); load(); }
      catch (e) { toast(t('Not sent'), e.message, 'bad'); send.disabled = false; } } }, icon('bell', 16), ' ', t('Send a reminder'));
    const upd = () => { count.textContent = String(pick.size); send.disabled = !pick.size; };
    const can = (r) => r.status !== 'certified';
    const all = h('input', { type: 'checkbox', 'aria-label': t('Choose all shown') }); all.addEventListener('change', () => { body.querySelectorAll('input[data-id]').forEach((c) => { c.checked = all.checked; all.checked ? pick.add(+c.dataset.id) : pick.delete(+c.dataset.id); }); upd(); });
    const rows = d.leaders.map((r) => {
      const c = can(r) ? h('input', { type: 'checkbox', 'data-id': r.id, 'aria-label': r.name }) : null; if (c) c.addEventListener('change', () => { c.checked ? pick.add(r.id) : pick.delete(r.id); upd(); });
      return h('tr', {}, h('td', {}, c), h('td', {}, h('div', { style: 'display:flex;gap:8px;align-items:center' }, avatarOn ? avatarOn(r, 30) : null, h('div', {}, h('b', { text: r.name }), h('small', { class: 'muted', style: 'display:block', text: [r.network, r.title, r.area, r.country].filter(Boolean).join(' · ') })))),
        h('td', {}, h('span', { class: 'tag' + (r.status === 'certified' ? ' tag--wnnn' : r.status === 'learning' ? ' tag--wgmn' : ''), text: t(ST[r.status]) })),
        h('td', { style: 'min-width:120px' }, h('small', { text: tf('{1} of {2} lessons', r.modules, d.modules_total) }), meter(Math.round(100 * r.modules / d.modules_total), r.status === 'certified' ? 'ok' : '')),
        h('td', { text: tf('{1} of {2}', r.certificates, d.courses) }), h('td', { text: r.last_learning ? agoIn(r.last_learning) : '' }), h('td', { text: r.last_seen_at ? agoIn(r.last_seen_at) : t('never') }),
        h('td', { text: r.nudged_at ? tf('{1} ({2}×)', agoIn(r.nudged_at), r.nudges) : '' }));
    });
    body.replaceChildren(h('div', { style: 'display:grid;gap:16px' },
      h('div', { class: 'row row--4' }, kp('', 'users', 'Leaders', S.leaders, tf('{1} lessons and {2} certificates in all', S.modules, S.certificates)), kp('not_started', 'bell', 'Not started', S.not_started, t('No lesson yet')), kp('learning', 'book', 'Learning', S.learning, t('Started, not all 12 certificates')), kp('certified', 'award', 'Certified', S.certified, t('All 12 certificates'))),
      card(t('By network'), null, h('div', {}, legend([{ name: t('Certified'), color: 'var(--s-wnnn)' }, { name: t('Learning'), color: 'var(--s-wgmn)' }, { name: t('Not started'), color: 'var(--line)' }]), nb)),
      card(t('Leaders'), tf('{1} shown', d.shown), h('div', { style: 'display:grid;gap:12px' },
        h('div', { style: 'display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:8px;align-items:center' }, q, sel('status', [['', 'Any status'], ['not_started', 'Not started'], ['learning', 'Learning'], ['certified', 'Certified']], 'Status'),
          sel('network', [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], 'Network'), sel('country', [['', 'All countries'], ...d.countries.map((c) => [c.code, c.name || c.code])], 'Country'),
          sel('level', [['', 'All levels'], ['country', 'Country'], ['state_region', 'State or region'], ['lga', 'LGA or district'], ['community_cluster', 'Community cluster'], ['chapter', 'Chapter']], 'Level'),
          h('a', { class: 'btn btn--ghost btn--s', href: '/api/hq/mne/export.csv?' + new URLSearchParams({ kind: 'learning', network: F.network, country: F.country, level: F.level }) }, icon('download', 16), ' ', t('Download (CSV)'))),
        h('div', { class: 'card', style: 'padding:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;position:sticky;top:8px;z-index:2' }, h('span', {}, count, ' ', t('chosen')), h('div', { class: 'grow', style: 'min-width:220px' }, note), send),
        d.leaders.length ? h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, h('th', {}, all), ...['Leader', 'Status', 'Lessons', 'Certificates', 'Last lesson', 'Last in WDOS', 'Last reminder'].map((x) => h('th', { text: t(x) })))), h('tbody', {}, rows)))
          : empty('search', t('No leader matches'), t('Change the filters.'))))));
  };
  load();
}
