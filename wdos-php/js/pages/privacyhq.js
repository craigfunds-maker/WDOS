/* v109.126: HQ data protection (section 10B, D01 to D08). Registers, switches and staff access review on one page.
 * The forms are drawn from the register definitions the server sends, so the server decides what can be stored. */
import { h, t, tf, card, sk, toast, empty, fmtDate, agoIn } from '../ui.js';
import { api } from '../api.js';
import { app, go } from '../app.js';

const TABS = [['', 'Overview and switches'], ['country', 'Countries'], ['provider', 'Providers and transfers'], ['processing', 'Processing inventory'], ['rights', 'Privacy requests'], ['incident', 'Incidents'], ['govreq', 'Government requests'], ['election', 'Elections'], ['access_review', 'Staff access']];
const COLS = { country: ['law', 'regulator'], provider: ['name', 'storage_countries'], processing: ['activity', 'lawful_basis'], rights: ['person', 'request'], incident: ['title', 'severity'], govreq: ['authority', 'decision'], election: ['name', 'held_on'], access_review: ['findings'] };

let ROOT = null;
const again = (tab) => { if (!ROOT) return; ROOT.replaceChildren(); render(ROOT, { tab }); };
export async function render(root, params) {
  ROOT = root; const tab = params.tab || ''; let cfg;
  const bar = h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px' }, TABS.map(([k, l]) => h('a', { class: 'btn btn--s ' + (k === tab ? '' : 'btn--ghost'), href: '#/hq/privacy' + (k ? '/' + k : ''), text: t(l) })));
  const out = h('div', {}, sk.rows(4)); root.append(bar, out);
  try { cfg = await api('/hq/privacy'); } catch (e) { out.replaceChildren(empty('x', 'This did not load', e.message)); return; }
  if (!tab) return overview(out, cfg);
  if (tab === 'access_review') return access(out, cfg);
  register(out, cfg, tab);
}

function cname(cfg, cc) { const c = cfg.countries.find((x) => x[0] === cc); return c ? c[1] : (cc || t('All countries')); }
function countrySel(cfg, value, withAll) { return h('select', { class: 'input' }, withAll ? h('option', { value: '', text: t('All countries') }) : h('option', { value: '', text: t('Choose the country') }), ...cfg.countries.map(([c, n]) => h('option', { value: c, text: n, selected: c === value }))); }

/* ---- overview: what is due, and what is switched on ---- */
function overview(out, cfg) {
  const k = cfg.kinds; const c = cfg.counts;
  const due = h('div', { class: 'kv' }, ...[['rights', 'Privacy requests open'], ['incident', 'Incidents open'], ['govreq', 'Government requests open']].map(([kind, l]) => h('div', {}, h('span', { text: t(l) }), h('b', { text: String(c[kind]?.open || 0) + ((c[kind]?.late) ? ' · ' + tf('{1} late', c[kind].late) : '') }))),
    h('div', {}, h('span', { text: t('Last staff access review') }), h('b', { text: cfg.last_access_review ? fmtDate(cfg.last_access_review) : t('Never') })),
    h('div', {}, h('span', { text: t('Two-step sign-in for HQ') }), h('b', { text: t(cfg.two_step_policy === 'required' ? 'Required' : 'Optional') })));
  const sw = h('div', { style: 'display:grid;gap:14px' });
  for (const [f, s] of Object.entries(cfg.switches)) {
    const set = async (cc, state) => { try { await api('/hq/privacy/switch', { feature: f, country_code: cc, state }); toast(t('Saved'), '', 'ok'); again(''); } catch (e) { toast(t('Not saved'), e.message, 'bad'); } };
    const ccSel = countrySel(cfg, '', false); const ccState = h('select', { class: 'input', style: 'max-width:120px' }, h('option', { value: 'on', text: t('On') }), h('option', { value: 'off', text: t('Off') }));
    sw.append(h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: t(s.label) }),
      s.needs_consent ? h('small', { class: 'muted', text: t('Also needs each person\'s own yes in Settings or at sign-up.') }) : null,
      h('div', { style: 'display:flex;gap:8px;align-items:center;flex-wrap:wrap' }, h('span', { text: t('All countries:') }), h('b', { text: t(s.all ? 'On' : 'Off') }),
        cfg.is_super ? h('button', { class: 'btn btn--s btn--ghost', type: 'button', onclick: () => set('', s.all ? 'off' : 'on') }, t(s.all ? 'Switch off' : 'Switch on')) : null),
      Object.keys(s.countries).length ? h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap' }, Object.entries(s.countries).map(([cc, st]) => h('span', { class: 'tag ' + (st === 'on' ? 'tag--wnnn' : 'tag--wgmn') }, cname(cfg, cc) + ': ' + t(st === 'on' ? 'On' : 'Off'), cfg.is_super ? h('button', { class: 'btn btn--s btn--quiet', type: 'button', title: t('Use the all-countries setting'), onclick: () => set(cc, '') }, '×') : null))) : null,
      cfg.is_super ? h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap' }, ccSel, ccState, h('button', { class: 'btn btn--s btn--quiet', type: 'button', onclick: () => { if (!ccSel.value) { toast(t('Choose the country'), '', 'bad'); return; } set(ccSel.value, ccState.value); } }, t('Set for this country'))) : null));
  }
  out.replaceChildren(card('What needs attention', 'Requests are due in 30 days; the regulator deadline for an incident is 72 hours from discovery.', due),
    card('Optional processing, by country', 'Off unless switched on here. A country setting overrides the all-countries setting. Only a super administrator can change these.', sw),
    card('Two-step sign-in and the privacy policy', '', h('div', { style: 'display:grid;gap:8px' }, h('p', { style: 'margin:0', text: t('Make two-step sign-in required for every HQ login under System rules (HQ staff sign-in).') }), h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--ghost btn--s', href: '#/rules', text: t('Open System rules') }), h('a', { class: 'btn btn--ghost btn--s', href: '/privacy', target: '_blank', rel: 'noopener', text: t('Read the privacy and data policy') })), h('small', { class: 'muted', text: tf('Privacy notice version {1}', cfg.notice_version) }))));
}

/* ---- one register ---- */
async function register(out, cfg, kind) {
  const def = cfg.kinds[kind]; if (!def) { out.replaceChildren(empty('x', 'Unknown register', '')); return; }
  let items; try { items = (await api('/hq/privacy/' + kind)).items; } catch (e) { out.replaceChildren(empty('x', 'This did not load', e.message)); return; }
  const slot = h('div'); const cols = COLS[kind] || [];
  const label = (k, v) => { const f = def.fields[k]; if (!f) return v; if (f[1] === 'select' && f[2] && f[2][v]) return t(f[2][v]); return v; };
  const tagFor = (it) => {
    if (kind === 'country') { const acts = ['act_recruitment', 'act_processing']; const st = acts.map((a) => it.data[a] || 'UNVERIFIED'); return st.includes('HOLD') ? ['tag--wgmn', 'Hold'] : st.every((x) => x === 'CLEARED') ? ['tag--wnnn', 'Cleared'] : ['', 'Unverified or conditional']; }
    if (it.due_at && !it.done_at && !['done', 'refused', 'closed'].includes(it.status) && new Date(it.due_at.replace(' ', 'T') + 'Z') < new Date()) return ['tag--wgmn', 'Late'];
    if (def.statuses && def.statuses[it.status]) return [it.status === 'open' ? 'tag--wgmn' : 'tag--wnnn', def.statuses[it.status]];
    return null;
  };
  const list = items.length ? h('div', { class: 'list' }, items.map((it) => { const tg = tagFor(it);
    return h('a', { href: '#', class: 'list__link', onclick: (e) => { e.preventDefault(); slot.replaceChildren(form(it)); slot.scrollIntoView({ behavior: 'smooth' }); } },
      h('div', { class: 'grow' }, h('b', { text: (def.by_country ? cname(cfg, it.country_code) + ' · ' : '') + (label(cols[0], it.data[cols[0]] || '') || t('(no title)')) }),
        h('small', { text: [cols[1] ? label(cols[1], it.data[cols[1]] || '') : '', it.due_at && !it.done_at ? t('due') + ' ' + fmtDate(it.due_at) : '', t('updated') + ' ' + agoIn(it.updated_at)].filter(Boolean).join(' · ') })),
      tg ? h('span', { class: 'tag ' + tg[0], text: t(tg[1]) }) : null); })) : empty('check', 'Nothing recorded yet', '');
  function form(it) {
    it = it || { data: {}, status: '', country_code: '' };
    const inputs = {}; const err = h('p', { class: 'err', role: 'alert' });
    const cc = def.by_country ? countrySel(cfg, it.country_code, false) : null;
    const st = Object.keys(def.statuses || {}).length ? h('select', { class: 'input' }, Object.entries(def.statuses).map(([k, l]) => h('option', { value: k, text: t(l), selected: k === it.status }))) : null;
    const fields = Object.entries(def.fields).map(([k, f]) => {
      const v = it.data[k] ?? ''; let el;
      if (f[1] === 'select') el = h('select', { class: 'input' }, h('option', { value: '', text: t('Choose one') }), ...Object.entries(f[2]).map(([o, l]) => h('option', { value: o, text: t(l), selected: o === v })));
      else if (f[1] === 'textarea') el = h('textarea', { class: 'input', rows: 3, maxlength: 4000 }, v);
      else el = h('input', { class: 'input', type: f[1] === 'date' ? 'date' : f[1] === 'datetime' ? 'datetime-local' : f[1] === 'number' ? 'number' : 'text', value: f[1] === 'datetime' && v ? v.replace(' ', 'T') : v, maxlength: 300 });
      inputs[k] = el; return h('label', { class: 'field' }, h('span', { text: t(f[0]) }), el);
    });
    const save = h('button', { class: 'btn', type: 'button', onclick: async () => {
      err.textContent = ''; save.disabled = true;
      const data = {}; for (const [k, el] of Object.entries(inputs)) { let v = el.value; if (def.fields[k][1] === 'datetime' && v) v = new Date(v).toISOString(); data[k] = v; }
      try { await api('/hq/privacy/' + kind, { id: it.id || 0, country_code: cc ? cc.value : '', status: st ? st.value : '', data }); toast(t('Saved'), '', 'ok'); register(out, cfg, kind); }
      catch (e) { err.textContent = e.message; save.disabled = false; }
    } }, 'Save');
    const del = it.id && cfg.is_super && !['rights', 'incident', 'govreq', 'access_review'].includes(kind) ? h('button', { class: 'btn btn--quiet', type: 'button', onclick: async (e) => { if (e.target.dataset.armed !== '1') { e.target.dataset.armed = '1'; e.target.textContent = t('Press again to delete'); return; } try { await api(`/hq/privacy/${kind}/${it.id}/delete`, {}); toast(t('Deleted'), '', 'ok'); register(out, cfg, kind); } catch (x) { toast(t('Not deleted'), x.message, 'bad'); } } }, t('Delete')) : null;
    return card(it.id ? 'Change this entry' : 'Add an entry', kind === 'incident' && it.due_at ? tf('Regulator deadline: {1}', fmtDate(it.due_at)) : '', h('div', { style: 'display:grid;gap:10px' },
      cc ? h('label', { class: 'field' }, h('span', { text: t('Country') }), cc) : null, st ? h('label', { class: 'field' }, h('span', { text: t('Status') }), st) : null, ...fields, err,
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, save, h('button', { class: 'btn btn--quiet', type: 'button', onclick: () => slot.replaceChildren() }, t('Cancel')), del)));
  }
  out.replaceChildren(card(def.title, def.help, h('div', { style: 'display:grid;gap:12px' }, h('div', {}, h('button', { class: 'btn btn--s', type: 'button', onclick: () => { slot.replaceChildren(form(null)); slot.scrollIntoView({ behavior: 'smooth' }); } }, t('Add'))), list)), slot);
}

/* ---- staff access review and two-step sign-in ---- */
async function access(out, cfg) {
  let items = []; try { items = (await api('/hq/privacy/access_review')).items; } catch { /* shown empty */ }
  const pw = h('input', { class: 'input', type: 'password', autocomplete: 'current-password', placeholder: t('Your WDOS password (for a reset)'), style: 'max-width:280px' });
  const staff = h('div', { class: 'list' }, cfg.staff.map((s) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: s.name + ' · ' + t(s.role === 'super_admin' ? 'Super administrator' : 'HQ administrator') }),
      h('small', { text: [s.email, (s.areas || []).map((a) => t(a)).join(', '), t(s.two_step ? 'Two-step on' : 'Two-step off'), s.status !== 'active' ? t(s.status) : '', s.last_seen_at ? t('seen') + ' ' + agoIn(s.last_seen_at) : t('never signed in')].filter(Boolean).join(' · ') })),
    cfg.is_super && s.two_step && s.id !== app.user.id ? h('button', { class: 'btn btn--s btn--quiet', type: 'button', onclick: async () => { try { await api(`/hq/staff/${s.id}/two-step/reset`, { confirm_password: pw.value }); toast(t('Two-step sign-in was reset'), s.name, 'ok'); again('access_review'); } catch (e) { toast(t('Not reset'), e.message, 'bad'); } } }, t('Reset two-step')) : null)));
  const notes = h('textarea', { class: 'input', rows: 3, maxlength: 4000, placeholder: t('What you checked and what you changed') }); const err = h('p', { class: 'err', role: 'alert' });
  const rec = cfg.is_super ? h('div', { style: 'display:grid;gap:8px' }, notes, err, h('div', {}, h('button', { class: 'btn', type: 'button', onclick: async () => { err.textContent = ''; try { await api('/hq/privacy/access_review', { data: { findings: notes.value } }); toast(t('Access review recorded'), '', 'ok'); access(out, cfg); } catch (e) { err.textContent = e.message; } } }, t('Record this review')))) : h('small', { class: 'muted', text: t('A super administrator records the review.') });
  out.replaceChildren(card('HQ logins and their areas', 'Check that each person still needs her access, and that two-step sign-in is on. Change areas under Staff and logins.', h('div', { style: 'display:grid;gap:10px' }, cfg.is_super ? pw : null, staff, h('div', {}, h('a', { class: 'btn btn--ghost btn--s', href: '#/staff', text: t('Open Staff and logins') })))),
    card('Record the access review', cfg.last_access_review ? tf('Last review {1}. Due every 90 days.', fmtDate(cfg.last_access_review)) : t('No review recorded yet. Due every 90 days.'), rec),
    items.length ? card('Earlier reviews', '', h('div', { class: 'list' }, items.map((it) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: fmtDate(it.created_at) }), h('small', { text: it.data.findings || '' })))))) : h('div'));
}
