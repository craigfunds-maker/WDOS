/* Members. HQ sees everyone and can appoint, reset and suspend; a leader sees her own area, read-only. */
import { h, t, tf, clear, icon, avatar, flag, netTag, sk, empty, ago, fmt, fmtDate, toast, input, editForm, delButton } from '../ui.js';
import { api, squarePhoto } from '../api.js';
import { app, go } from '../app.js';

export async function render(root, params) {
  const leader = params.scope === 'leader'; const hq = !leader;
  const state = { q: '', network: '', kind: '', page: 1 };
  /* v109.35: the HQ dashboard opens this list already filtered (#/members?kind=leaders&seat_country=NG ...) */
  const FKEYS = ['country', 'seat_network', 'level', 'seat_country', 'seat_state', 'seen', 'agreement', 'dup', 'chapter', 'counted']; const extra = {};
  if (hq) { const qs = new URLSearchParams(location.hash.split('?')[1] || ''); if (qs.get('kind')) state.kind = qs.get('kind'); if (qs.get('network')) state.network = qs.get('network'); FKEYS.forEach((k) => { if (qs.get(k)) extra[k] = qs.get(k); }); }
  const tbody = h('tbody'); const pager = h('div', { class: 'pager' }); const holder = h('div');
  const cols = hq ? ['Member', 'Network', 'Location', 'Role', 'Joined'] : ['Member', 'Phone', 'Location', 'Joined'];
  const table = h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, cols.map((c, i) => h('th', { class: i > 1 && i < cols.length - 1 ? 'hide-s' : '', text: c })))), tbody));
  const search = h('input', { class: 'input', type: 'search', placeholder: hq ? 'Search name, email, phone or membership number' : 'Search name or membership number', 'aria-label': 'Search members' });
  let timer; search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { state.q = search.value.trim(); state.page = 1; load(); }, 280); });
  const segNet = h('div', { class: 'seg', role: 'group', 'aria-label': 'Network' }, [['', 'All'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']].map(([v, l]) => h('button', { type: 'button', 'aria-pressed': String(v === ''), onclick: (e) => { state.network = v; state.page = 1; segNet.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b === e.currentTarget))); load(); }, text: l })));
  const kind = h('select', { class: 'input', style: 'width:auto;min-width:170px', 'aria-label': 'Show' }, [['', 'Everyone'], ['leaders', 'Volunteer leaders'], ['hq', 'HQ staff'], ['suspended', 'Suspended']].map(([v, l]) => h('option', { value: v, text: l })));
  kind.addEventListener('change', () => { state.kind = kind.value; state.page = 1; load(); });
  const count = h('span', { class: 'faint', style: 'margin-left:auto;font-size:13.5px' });
  kind.value = state.kind; segNet.querySelectorAll('button').forEach((b, i) => b.setAttribute('aria-pressed', String(['', 'WGMN', 'WNNN'][i] === state.network)));
  const LV = { country: 'Country', state_region: 'State or region', lga: 'LGA or district', community_cluster: 'Community cluster', chapter: 'Chapter' };
  const words = Object.entries(extra).map(([k, v]) => k === 'dup' ? t('Phone used by two accounts') : k === 'chapter' ? t('Not in a chapter yet') : k === 'country' && v === 'none' ? t('No country') : k === 'level' ? t(LV[v] || v) : k === 'seen' ? (v === 'never' ? t('Never signed in') : t('Signed in this week')) : k === 'agreement' ? t('Agreement not yet accepted') : k === 'counted' ? t('On the official list') : v);
  const chip = Object.keys(extra).length ? h('div', { class: 'tagrow', style: 'justify-content:flex-start;margin-bottom:10px' }, h('span', { class: 'tag tag--wgmn', text: tf('Showing: {1}', words.join(' · ')) }),
    h('a', { class: 'btn btn--ghost btn--s', href: '#/members', onclick: () => { Object.keys(extra).forEach((k) => delete extra[k]); } }, t('Show everyone'))) : null;
  root.append(h('section', { class: 'card' }, chip, h('div', { class: 'toolbar' }, h('div', { class: 'search' }, icon('search', 18), search), hq ? segNet : null, hq ? kind : null, count), holder, pager));

  async function load() {
    holder.replaceChildren(table); tbody.replaceChildren(...sk.table(cols.length, 8)); pager.replaceChildren();
    let r;
    try { r = await api((hq ? '/hq/members?' : '/leader/members?') + new URLSearchParams({ q: state.q, network: state.network, kind: state.kind, page: state.page, ...(hq ? extra : {}), ...(params.as ? { as: params.as } : {}) })); }
    catch (e) { holder.replaceChildren(empty('x', 'Members did not load', e.message, h('button', { class: 'btn btn--quiet btn--s', onclick: load }, 'Try again'))); return; }
    count.textContent = fmt(r.total) + (r.total === 1 ? ' member' : ' members') + (r.scope ? ' · ' + r.scope : '');
    if (!r.items.length) {
      const filtered = state.q || state.network || state.kind;
      holder.replaceChildren(filtered ? empty('search', 'No one matches', 'Try a different name, or clear the filters.', h('button', { class: 'btn btn--quiet btn--s', onclick: () => { search.value = ''; state.q = ''; state.network = ''; state.kind = ''; kind.value = ''; segNet.querySelectorAll('button').forEach((b, i) => b.setAttribute('aria-pressed', String(i === 0))); load(); } }, 'Clear filters'))
        : empty('users', leader ? 'No members in your area yet' : 'No members yet', leader ? 'Members appear here as women in your area join your network.' : 'Members appear here as soon as they register on the network page.'));
      return;
    }
    tbody.replaceChildren(...r.items.map((m) => {
      const who = h('div', { class: 'who' }, avatar(m, 38), h('div', {}, h('b', { text: `${m.first_name} ${m.last_name}` }), h('small', { text: hq ? m.email : m.member_no || '' })));
      const loc = h('span', { style: 'display:inline-flex;align-items:center;gap:8px' }, flag(m.country_code), [m.lga, m.state_region].filter(Boolean).join(', '));
      const tr = hq ? h('tr', { tabindex: 0 }, h('td', {}, who), h('td', {}, netTag(m.network) || h('span', { class: 'faint', text: 'HQ' })), h('td', { class: 'hide-s' }, loc),
        h('td', { class: 'hide-s' }, m.status === 'suspended' ? h('span', { class: 'tag tag--bad', text: 'Suspended' }) : m.status === 'pending_profile' ? h('span', { class: 'tag', text: 'Profile not finished' }) : m.seat_title ? h('span', { text: m.seat_title }) : h('span', { class: 'faint', text: m.role === 'member' ? 'Member' : 'HQ administrator' })), h('td', { class: 'faint', text: ago(m.created_at) }))
        : h('tr', {}, h('td', {}, who), h('td', {}, h('a', { href: 'tel:' + m.phone, text: m.phone })), h('td', { class: 'hide-s' }, loc), h('td', { class: 'faint', text: ago(m.created_at) }));
      if (hq) { const open = () => { history.replaceState(null, '', '#/members/' + m.id); openMember(m.id, load); }; tr.addEventListener('click', open); tr.addEventListener('keydown', (e) => { if (e.key === 'Enter') open(); }); } else tr.style.cursor = 'default';
      return tr;
    }));
    pager.replaceChildren(h('span', { text: tf('Page {1} of {2}', r.page, r.pages) }), h('div', { style: 'display:flex;gap:8px' },
      h('button', { class: 'btn btn--ghost btn--s', disabled: r.page <= 1, onclick: () => { state.page--; load(); } }, 'Previous'), h('button', { class: 'btn btn--ghost btn--s', disabled: r.page >= r.pages, onclick: () => { state.page++; load(); } }, 'Next')));
  }
  await load();
  if (hq && params.id) openMember(params.id, load);
}

/* ---- HQ: one member in a side drawer ---- */
let drawer = null;
function closeDrawer() { if (!drawer) return; const d = drawer; drawer = null; d.classList.remove('is-open'); setTimeout(() => d.remove(), 320); if (location.hash.startsWith('#/members/')) history.replaceState(null, '', '#/members'); }
async function openMember(id, reload) {
  drawer?.remove();
  const body = h('div', { class: 'drawer__body' }, sk.rows(4));
  drawer = h('aside', { class: 'drawer', role: 'dialog', 'aria-label': 'Member' }, h('div', { class: 'drawer__head' }, h('b', { style: 'flex:1', text: 'Member' }), h('button', { class: 'iconbtn', 'aria-label': 'Close', onclick: closeDrawer }, icon('x'))), body);
  document.body.append(drawer); requestAnimationFrame(() => drawer?.classList.add('is-open'));
  const onEsc = (e) => { if (e.key === 'Escape') { closeDrawer(); document.removeEventListener('keydown', onEsc); } }; document.addEventListener('keydown', onEsc);
  const paint = async () => {
    let d; try { d = await api('/hq/members/' + id); } catch (e) { body.replaceChildren(empty('x', 'Could not open this member', e.message)); return; }
    const m = d.member; const me = app.user;
    const dl = (pairs) => h('dl', { class: 'dl' }, pairs.filter((p) => p[1]).flatMap(([k, v]) => [h('dt', { text: k }), h('dd', {}, v)]));
    const msg = h('p', { class: 'err', role: 'alert' });
    const act = async (fn, okText) => { msg.textContent = ''; try { const r = await fn(); if (okText) toast(okText, '', 'ok'); await paint(); reload(); return r; } catch (e) { msg.textContent = e.message; } };

    /* the state of the appointment: on leave, suspended, back, resigned, replaced. Access follows the state at once. */
    const seatStateBox = h('div');
    api(`/hq/members/${id}/seat-state`).then((ss) => { if (!ss.seat) return; const LAB = { appointed: 'Appointed', acting: 'Acting', pending: 'Candidate', on_leave: 'On leave', suspended: 'Suspended' };
      const sel = h('select', { class: 'input', style: 'max-width:240px' }, [['appointed', 'Appointed and active'], ['acting', 'Acting'], ['on_leave', 'On leave'], ['suspended', 'Suspended'], ['resigned', 'Resigned (seat becomes vacant)'], ['replaced', 'Replaced (seat becomes vacant)']].map(([v, l]) => h('option', { value: v, text: l }))); sel.value = ss.seat.status;
      const why = input({ maxlength: 200, placeholder: 'Reason', style: 'max-width:280px' });
      seatStateBox.replaceChildren(h('div', { class: 'panel' }, h('b', { text: 'Appointment state: ' + (LAB[ss.seat.status] || ss.seat.status) }), ss.seat.status_note ? h('small', { style: 'display:block', text: ss.seat.status_note }) : null, h('small', { class: 'muted', style: 'display:block;margin:4px 0 10px', text: 'On leave or suspended closes the leadership dashboard at once and keeps the appointment on record. Her membership is not affected.' }),
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, sel, why, h('button', { class: 'btn btn--ghost btn--s', onclick: () => act(() => api(`/hq/members/${id}/seat-state`, { state: sel.value, note: why.value }), 'Appointment state recorded') }, 'Record'))));
    }).catch(() => {});
    /* appoint to a seat */
    const pos = h('select', { class: 'input' }, h('option', { value: '', text: 'Choose a position' }), d.positions.map((p) => h('option', { value: p.code, 'data-level': p.level, text: m.network === 'WNNN' ? p.title_wnnn : p.title_wgmn })));
    const country = h('select', { class: 'input' }, h('option', { value: '', text: 'Country' })); const st = h('select', { class: 'input', hidden: true });
    const area = h('input', { class: 'input', placeholder: 'Name of the LGA, city, cluster or chapter', hidden: true });
    const chap = h('select', { class: 'input', hidden: true }, h('option', { value: '', text: 'Link to a chapter (optional)' })); const hfs = h('input', { type: 'checkbox', id: 'seat-hfs' });
    api(`/chapters?network=${m.network || ''}&country=${m.country_code || ''}&lga=${encodeURIComponent(m.lga || '')}`).then((r) => chap.append(...r.items.map((c) => h('option', { value: c.id, text: `${c.name} (${c.members} of ${c.capacity})` })))).catch(() => {});
    api('/geo/countries').then((r) => { country.append(...r.countries.map((c) => h('option', { value: c.id, 'data-code': c.code, 'data-children': c.children, text: c.name }))); const mine = r.countries.find((c) => c.code === m.country_code); if (mine) { country.value = mine.id; country.dispatchEvent(new Event('change')); } });
    country.addEventListener('change', async () => { const o = country.selectedOptions[0]; st.hidden = true; clear(st); if (o && Number(o.dataset.children) > 0) { const r = await api('/geo/children/' + o.value); st.append(h('option', { value: '', text: 'Whole country, or choose a state' }), ...r.units.map((x) => h('option', { value: x.id, text: x.name }))); st.hidden = false; const cur = r.units.find((x) => x.name === m.state_region); if (cur && pos.selectedOptions[0]?.dataset.level !== 'country') st.value = cur.id; } });
    pos.addEventListener('change', () => { const lvl = pos.selectedOptions[0]?.dataset.level; area.hidden = !['lga', 'community_cluster', 'chapter'].includes(lvl); chap.hidden = lvl !== 'chapter'; if (lvl === 'country') st.value = ''; });
    /* correct network and location (for accounts that came across without them) */
    const dNet = h('select', { class: 'input' }, [['', 'No network (HQ staff)'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']].map(([v, l]) => h('option', { value: v, text: l }))); dNet.value = m.network || '';
    const dCountry = h('select', { class: 'input' }, h('option', { value: '', text: 'Country' })); const dState = h('select', { class: 'input', hidden: true });
    const dStateText = h('input', { class: 'input', placeholder: 'State or region', value: m.state_region || '' }); const dLga = h('input', { class: 'input', placeholder: 'LGA or district', value: m.lga || '' });
    api('/geo/countries').then((r) => { dCountry.append(...r.countries.map((c) => h('option', { value: c.id, 'data-children': c.children, text: c.name }))); const mine = r.countries.find((c) => c.code === m.country_code); if (mine) { dCountry.value = mine.id; dCountry.dispatchEvent(new Event('change')); } });
    dCountry.addEventListener('change', async () => { const o = dCountry.selectedOptions[0]; dState.hidden = true; dStateText.hidden = false; if (o && Number(o.dataset.children) > 0) { const r = await api('/geo/children/' + o.value); dState.replaceChildren(h('option', { value: '', text: 'State or region' }), ...r.units.map((x) => h('option', { value: x.id, text: x.name }))); dState.hidden = false; dStateText.hidden = true; const cur = r.units.find((x) => x.name === m.state_region); if (cur) dState.value = cur.id; } });
    const seatStatus = h('select', { class: 'input' }, [['appointed', 'Appointed'], ['acting', 'Acting'], ['pending', 'Pending confirmation']].map(([v, l]) => h('option', { value: v, text: l })));
    const once = h('div'); const chHist = h('div', { class: 'panel', hidden: true });
    api(`/members/${id}/chapters`).then((r) => { if (!r.items.length) return; chHist.hidden = false; chHist.append(h('b', { text: 'Chapter assignment history' }), h('div', { class: 'list' }, r.items.map((x) => h('div', {}, h('div', { class: 'grow' }, h('a', { href: '#/chapter/' + x.chapter_id, text: x.name }), h('small', { text: [x.code, fmtDate(x.started_at) + (x.ended_at ? ' to ' + fmtDate(x.ended_at) : ' to today'), x.ended_at ? 'ended: ' + (x.end_reason || 'left') : '', x.reason, x.approval_ref, x.placed_by === 'auto' ? 'placed by WDOS' : ''].filter(Boolean).join(' · ') })))))); }).catch(() => {});

    let confirmEnd = null; const newTerm = h('input', { class: 'input', type: 'date', id: 'seat-newterm', min: new Date().toISOString().slice(0, 10), style: 'max-width:220px' });
    body.replaceChildren(
      h('div', { style: 'display:flex;gap:14px;align-items:center' }, avatar(m, 64), h('div', {}, h('div', { class: 'display', style: 'font-size:24px;line-height:1.15', text: `${m.first_name} ${m.last_name}` }), h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;align-items:center' }, flag(m.country_code), netTag(m.network), m.status === 'suspended' ? h('span', { class: 'tag tag--bad', text: 'Suspended' }) : null, m.is_hq ? h('span', { class: 'tag', text: 'HQ access' }) : null))),
      dl([['Membership no.', m.member_no], ['Person ID', m.person_id], ['Community cluster (ward)', m.community || null], ['Chapter chosen at joining', m.ward || null], ['Email', m.email_is_phone ? 'None. Signs in with the phone number.' : h('a', { href: 'mailto:' + m.email, text: m.email })], ['Phone', m.phone && h('a', { href: 'tel:' + m.phone, text: m.phone })], ['Date of birth', fmtDate(m.dob)], ['Location', [m.community, m.lga, m.state_region, m.country].filter(Boolean).join(', ')], ['Volunteering', m.volunteer_interest_label || (m.volunteer ? 'Volunteer in the chapter' : 'No choice made')], ['Leadership seat', m.seat?.title ? m.seat.title + (m.he_for_she ? ' (He-for-She Champion)' : '') : null], ['Chapter', m.chapter ? h('a', { href: '#/chapter/' + m.chapter.id, text: m.chapter.name }) : (m.network ? 'Pending placement' : null)], ['Seven-day journey', m.journey ? ({ active: 'Active member', in_progress: 'In progress', retry: 'Something to finish', review: 'In the exceptions list', restricted: 'Under review' }[m.journey.status] || m.journey.status) + ` (${m.journey.done} of ${m.journey.total})` : null], ['Joined', fmtDate(m.created_at) + ' by ' + (m.signup_method === 'google' ? 'Google' : m.signup_method === 'setup' ? 'setup page' : 'email')], ['Last active', ago(m.last_seen_at)], ['Devices', tf('{1} with notifications on, {2} with fingerprint', m.devices, m.fingerprints)]]),
      msg,
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet btn--s', href: '#/messages/new/' + id }, 'Send a message'), m.seat ? h('a', { class: 'btn btn--quiet btn--s', href: '#/leaders/' + id }, 'Open leadership dashboard') : null,
        (() => { const file = h('input', { type: 'file', accept: 'image/*', hidden: true });
          file.addEventListener('change', () => { if (file.files[0]) act(async () => api(`/hq/members/${id}/photo`, { data: await squarePhoto(file.files[0]) }), 'Photograph saved'); });
          return h('span', {}, file, h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => file.click() }, m.has_photo && m.has_photo !== '0' ? 'Change photograph' : 'Set photograph')); })()),
      chHist,
      seatStateBox,
      m.seat ? (() => { const d = h('input', { class: 'input', type: 'date', id: 'seat-term', value: m.seat.term_ends_on || '', min: new Date().toISOString().slice(0, 10), style: 'max-width:220px' });
        const left = m.seat.term_ends_on ? Math.floor((new Date(m.seat.term_ends_on) - new Date(new Date().toISOString().slice(0, 10))) / 86400000) : null;
        return h('div', { class: 'panel', id: 'term-panel' }, h('b', { text: 'Term of this appointment' }), h('p', { class: 'muted', style: 'margin:4px 0 10px', text: m.seat.term_ends_on ? (left < 0 ? tf('The term ended {1} days ago and the seat is still open.', -left) : left === 0 ? 'The term ends today.' : tf('The term ends in {1} days, on {2}.', left, fmtDate(m.seat.term_ends_on))) : 'No end date is set. The appointment runs until HQ ends it.' }),
          h('label', { class: 'field', for: 'seat-term' }, h('span', { text: 'Last day of the term' }), d, h('small', { text: 'HQ is told 30 days before and on the day. Leave empty for no end date.' })),
          h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;margin-top:10px' }, h('button', { class: 'btn btn--s', type: 'button', onclick: () => act(() => api(`/hq/seats/${m.seat.id}/term`, { term_ends_on: d.value }), d.value ? 'End date saved' : 'End date removed') }, 'Save end date'),
            h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { if (!confirmEnd.hidden) return; confirmEnd.hidden = false; } }, 'End this appointment'),
            confirmEnd = h('span', { hidden: true, style: 'display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap' }, h('small', { text: 'Leader access stops now and the seat becomes vacant. The membership stays.' }), h('button', { class: 'btn btn--s', type: 'button', id: 'end-term-yes', onclick: () => act(() => api(`/hq/seats/${m.seat.id}/end-term`, {}), 'Appointment ended. The seat is vacant.') }, 'Yes, end it')))); })() : null,
      m.network ? h('div', { class: 'panel' }, h('b', { text: m.seat ? 'Change leadership seat' : 'Appoint to a leadership seat' }), pos, country, st, area, chap, seatStatus, h('label', { class: 'field', for: 'seat-newterm' }, h('span', { text: 'Last day of the term (optional)' }), newTerm), h('label', { class: 'check', for: 'seat-hfs' }, hfs, h('span', { text: 'He-for-She Champion (deputy, assistant or administrative secretary only)' })),
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('button', { class: 'btn btn--s', onclick: () => act(() => api(`/hq/members/${id}/seat`, { position: pos.value, org_unit_id: Number(st.value || country.value), area_label: area.value, status: seatStatus.value, chapter_id: Number(chap.value) || 0, he_for_she: hfs.checked, term_ends_on: newTerm.value }), 'Seat recorded. The member has been notified.') }, m.seat ? 'Save new seat' : 'Appoint'),
          m.seat ? h('button', { class: 'btn btn--ghost btn--s', onclick: () => act(() => api(`/hq/members/${id}/seat`, { vacate: true }), 'Seat closed') }, 'Close this seat') : null)) : null,
      h('details', { class: 'panel', open: !m.country_code || (!m.network && !m.is_hq) }, h('summary', { style: 'cursor:pointer;font-weight:650', text: 'Correct network or location' }),
        h('div', { style: 'display:grid;gap:10px;margin-top:12px' }, dNet, dCountry, dState, dStateText, dLga,
          h('div', {}, h('button', { class: 'btn btn--quiet btn--s', onclick: () => act(() => api(`/hq/members/${id}/details`, { network: dNet.value, country_id: Number(dCountry.value) || 0, state_id: dState.hidden ? 0 : Number(dState.value) || 0, state_region: dStateText.value, lga: dLga.value, community: m.community || '' }), 'Details saved') }, 'Save details')))),
      /* v109.54: change her name, email or phone; delete her */
      (() => { const slot = h('div');
        return h('div', { class: 'panel', style: 'display:grid;gap:10px' }, h('b', { text: t('Name, email and phone') }),
          h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { if (slot.firstChild) { slot.replaceChildren(); return; }
            slot.replaceChildren(editForm('Change name, email or phone', [{ k: 'first_name', label: 'First name', value: m.first_name, max: 80 }, { k: 'last_name', label: 'Surname', value: m.last_name, max: 80 }, { k: 'email', label: 'Email', type: 'email', value: m.email_is_phone ? '' : m.email, hint: m.email_is_phone ? 'Leave empty: she signs in with her phone number.' : '' }, { k: 'phone', label: 'Phone', type: 'tel', value: m.phone || '', max: 32 }],
              async (v) => { await api(`/hq/members/${id}/contact`, v); toast(t('Saved'), `${v.first_name} ${v.last_name}`, 'ok'); slot.replaceChildren(); await paint(); reload(); }, () => slot.replaceChildren())); } }, t('Edit')),
            /* v109.68 (Founder's correction): archive first, restore any time; permanent deletion only by a super administrator, with a reason and her password */
            m.id !== me.id && !m.is_hq && !m.archived_at ? h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: () => { if (slot.firstChild) { slot.replaceChildren(); return; }
              const why = h('input', { class: 'input', maxlength: 500, placeholder: t('Reason for archiving') }); const err = h('p', { class: 'err', role: 'alert' });
              slot.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: t('Archive this record') }), h('small', { class: 'muted', text: t('She is signed out and leaves her chapter. Her record is kept and can be restored at any time.') }), why, err,
                h('div', {}, h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { err.textContent = ''; try { await api(`/hq/members/${id}/archive`, { reason: why.value }); toast(t('Archived'), `${m.first_name} ${m.last_name}`, 'ok'); await paint(); reload(); } catch (e) { err.textContent = e.message; } } }, t('Archive'))))); } }, t('Archive this record')) : null,
            m.archived_at ? h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { try { await api(`/hq/members/${id}/restore`, {}); toast(t('Restored'), `${m.first_name} ${m.last_name}`, 'ok'); await paint(); reload(); } catch (e) { toast(t('Not restored'), e.message, 'bad'); } } }, t('Restore this record')) : null,
            m.archived_at && me.role === 'super_admin' ? h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { if (slot.firstChild) { slot.replaceChildren(); return; }
              const why = h('input', { class: 'input', maxlength: 500, placeholder: t('Reason for deleting permanently') }); const pw = h('input', { class: 'input', type: 'password', autocomplete: 'current-password', placeholder: t('Your WDOS password') }); const err = h('p', { class: 'err', role: 'alert' });
              slot.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: t('Delete permanently') }), h('small', { class: 'muted', text: t('This cannot be undone. Her email and phone can be used again. What she did in WDOS stays on record.') }), why, pw, err,
                h('div', {}, h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { err.textContent = ''; try { await api(`/hq/members/${id}/delete`, { confirm: true, reason: why.value, confirm_password: pw.value }); toast(t('Deleted'), `${m.first_name} ${m.last_name}`, 'ok'); closeDrawer(); reload(); } catch (e) { err.textContent = e.message; } } }, t('Delete permanently'))))); } }, t('Delete permanently')) : null),
          /* v109.125: a privacy request received by email, phone or letter: a super administrator erases her personal data at once */
          !m.is_hq && !m.erased_at && me.role === 'super_admin' && m.id !== me.id ? h('div', {}, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { if (slot.firstChild) { slot.replaceChildren(); return; }
            const why = h('input', { class: 'input', maxlength: 500, placeholder: t('How and when she asked (for example: email of 3 March)') }); const pw = h('input', { class: 'input', type: 'password', autocomplete: 'current-password', placeholder: t('Your WDOS password') }); const err = h('p', { class: 'err', role: 'alert' });
            let armed = false; const go = h('button', { class: 'btn btn--danger btn--s', type: 'button', onclick: async () => { err.textContent = ''; if (!armed) { armed = true; go.textContent = t('Press again to erase now'); return; }
              try { await api(`/hq/members/${id}/erase`, { reason: why.value, confirm_password: pw.value }); toast(t('Personal data erased'), t('Her work records stay, shown as Deleted member.'), 'ok'); closeDrawer(); reload(); } catch (e) { err.textContent = e.message; armed = false; go.textContent = t('Erase her personal data'); } } }, t('Erase her personal data'));
            slot.replaceChildren(h('div', { class: 'panel', style: 'display:grid;gap:8px' }, h('b', { text: t('Erase personal data (privacy request)') }), h('small', { class: 'muted', text: t('Use this when she asked WODDI, outside WDOS, to delete her data. Her name, contacts, photo, sign-ins, learning and tracking are removed at once and cannot be restored. Reports, tasks and meetings stay, shown as Deleted member. Safeguarding cases are kept.') }), why, pw, err, h('div', {}, go))); } }, t('Erase personal data…'))) : null,
          m.erase_at ? h('p', { class: 'err', style: 'margin:0', text: tf('She asked WDOS to delete her account. Her data will be erased on {1} unless she signs in again before then.', fmtDate(m.erase_at)) }) : null,
          m.archived_at ? h('p', { class: 'err', style: 'margin:0', text: tf('Archived on {1}. Reason: {2}', fmtDate(m.archived_at), m.archive_reason || '') }) : h('small', { class: 'muted', text: t('Archiving keeps the record and can be undone. Only a super administrator can delete an archived record permanently.') }), slot); })(),
      h('div', { class: 'panel' }, h('b', { text: 'Sign-in' }), h('p', { class: 'muted', style: 'font-size:13.5px', text: 'WDOS never stores or shows an existing password. A reset creates a temporary one, shown here once, and signs the member out everywhere.' }), once,
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
          h('button', { class: 'btn btn--quiet btn--s', onclick: async () => { msg.textContent = ''; try { const r = await api(`/hq/members/${id}/reset-password`, {}); once.replaceChildren(h('div', { class: 'onceonly', text: r.temporary_password }), h('small', { class: 'faint', text: 'Copy it now. It will not be shown again.' })); } catch (e) { msg.textContent = e.message; } } }, icon('key', 16), 'Reset password'),
          m.id !== me.id && m.status !== 'pending_profile' ? h('button', { class: 'btn btn--s ' + (m.status === 'suspended' ? 'btn--quiet' : 'btn--danger'), onclick: () => act(() => api('/hq/members/' + id, { status: m.status === 'suspended' ? 'active' : 'suspended' }), m.status === 'suspended' ? 'Account reinstated' : 'Account suspended') }, m.status === 'suspended' ? 'Reinstate' : 'Suspend') : null,
          me.role === 'super_admin' && m.id !== me.id && m.role !== 'super_admin' ? h('button', { class: 'btn btn--ghost btn--s', onclick: () => act(() => api('/hq/members/' + id, { role: m.is_hq ? 'member' : 'hq_admin' }), m.is_hq ? 'HQ access removed' : 'HQ access given') }, icon('shield', 16), m.is_hq ? 'Remove HQ access' : 'Give HQ access') : null)),
      d.history.length ? h('div', {}, h('b', { text: 'Seat history' }), h('div', { class: 'list', style: 'margin-top:6px' }, d.history.map((s) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: `${s.title}, ${s.area_label || s.unit}` }), h('small', { text: `${fmtDate(s.starts_at)} to ${s.ends_at ? fmtDate(s.ends_at) : 'now'}` })), netTag(s.network))))) : null);
  };
  paint();
}
window.addEventListener('hashchange', () => { if (drawer && !location.hash.startsWith('#/members/')) { drawer.remove(); drawer = null; } });
