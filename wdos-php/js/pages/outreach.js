/* v109.138: Partner outreach. HQ emails organisations (the Global Organisation Contacts list) inviting them to join or partner with WGMN
 * and WNNN, and follows every email: queued, sent, delivered, opened, links clicked, bounced or failed (with the reason), replied, and the
 * answers organisations give on their WDOS response page. Nothing is sent until HQ presses Start and confirms. */
import { h, t, tf, icon, card, sk, empty, toast, fmtDate, agoIn } from '../ui.js';
import { api } from '../api.js';
import { kpiCard } from '../opsui.js';
import { app } from '../app.js';

const pct = (a, b) => b ? Math.round((100 * a) / b) + '%' : '–';
const when = (s) => s ? fmtDate(s, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';
const TILE_IC = { Organisations: 'globe', 'Emails sent': 'send', Sent: 'send', Delivered: 'check', Opened: 'eye', 'Clicked a link': 'link', Clicked: 'link', 'Answered on WDOS': 'users', 'Replied by email': 'send', 'Failed or bounced': 'bell', 'Asked not to be written to': 'shield' };
const tile = (label, n, sub, href) => kpiCard(TILE_IC[label] || 'chart', t(label), String(n), sub || '', href);
const LINKS = { wgmn_lead: 'WGMN leadership form', wgmn_member: 'WGMN membership form', wnnn_lead: 'WNNN leadership form', wnnn_member: 'WNNN membership form', wdos: 'WDOS registration', respond: 'Response page', website: 'thewoddi.org', optout: 'Opt-out' };
const LANGS = { en: 'English', fr: 'French', pt: 'Portuguese', ar: 'Arabic' };
const statusTag = (s) => h('span', { class: 'tag' + ({ sent: ' tag--wnnn', failed: ' tag--bad', queued: '', sending: '', skipped: ' tag--bad' }[s] || ''), text: t(s) });

export async function render(root, params = {}) {
  root.replaceChildren(sk.rows(6));
  if (params.id && /^\d+$/.test(params.id)) return campaign(root, +params.id);
  let d; try { d = await api('/hq/outreach'); } catch (e) { root.replaceChildren(empty('bell', t('Partner outreach did not load'), e.message)); return; }
  const tabs = h('div', { class: 'tabs', role: 'tablist' }); const body = h('div', {});
  const show = (k) => { [...tabs.children].forEach((b) => b.setAttribute('aria-selected', String(b.dataset.k === k))); body.replaceChildren(sk.rows(4)); ({ overview, orgs, create })[k](body, d, () => render(root, params)); };
  [['overview', 'Overview'], ['orgs', 'Organisations'], ['create', 'New campaign']].forEach(([k, l]) => tabs.append(h('button', { type: 'button', role: 'tab', 'data-k': k, class: 'tab', onclick: () => show(k) }, t(l))));
  root.replaceChildren(h('div', { style: 'display:grid;gap:14px' },
    !d.mail_ready ? h('p', { class: 'notice', text: t('Email is not set up on this server (Brevo). Campaigns can be prepared, but nothing can be sent until it is.') }) : null,
    d.credits !== null && d.credits < 100 ? h('p', { class: 'notice', text: tf('Brevo has {1} emails left at the moment. Sending pauses by itself below 40 and carries on when the credits come back.', d.credits) }) : null,
    tabs, body));
  show(d.orgs ? 'overview' : 'orgs');
}

function overview(box, d) {
  const T = d.totals;
  const kpis = h('div', { class: 'row row--4' }, tile('Organisations', d.orgs, tf('{1} with an email · {2} countries', d.with_email, d.countries)), tile('Emails sent', T.sent, tf('{1} waiting to send', T.queued)),
    tile('Opened', T.opened, pct(T.opened, T.sent) + ' ' + t('of those sent')), tile('Clicked a link', T.clicked, pct(T.clicked, T.sent)), tile('Answered on WDOS', T.responded, tf('{1} replied by email', T.replied)), tile('Failed or bounced', T.failed_any, t('See the reason on each campaign')), tile('Asked not to be written to', d.opted_out, ''));
  const camps = d.campaigns.length ? h('div', { class: 'list' }, d.campaigns.map((c) => h('a', { class: 'list__link', href: '#/hq/outreach/' + c.id }, h('div', { class: 'grow' }, h('b', { text: c.title }),
    h('small', { text: [t(c.status), tf('{1} organisations', c.stats.total), tf('{1} sent', c.stats.sent), tf('{1} opened', c.stats.opened), tf('{1} clicked', c.stats.clicked), tf('{1} answered', c.stats.responded), c.stats.failed_any ? tf('{1} failed', c.stats.failed_any) : null].filter(Boolean).join(' · ') })), icon('chevright', 18))))
    : empty('send', t('No campaign yet'), t('Import the organisations, then make a campaign under New campaign.'));
  const resp = d.responses.length ? h('div', { class: 'list' }, d.responses.map((r) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: r.org + (r.country ? ' · ' + r.country : '') }), h('small', { text: [t(d.choices[r.choice] || r.choice), r.contact_name, r.contact_role, r.email, r.phone, when(r.created_at)].filter(Boolean).join(' · ') }), r.message ? h('p', { style: 'margin:4px 0 0', text: r.message }) : null))))
    : empty('users', t('No answers yet'), t('Answers organisations give on their WDOS response page appear here, and HQ is told at once.'));
  box.replaceChildren(h('div', { style: 'display:grid;gap:14px' }, kpis, card(t('Campaigns'), null, camps), card(t('Answers from organisations'), null, resp)));
}

function orgs(box, d, reload) {
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Search by name, email or country') });
  const sel = (label, opts) => h('select', { class: 'input', 'aria-label': t(label) }, h('option', { value: '', text: t(label) }), opts.map(([v, l]) => h('option', { value: v, text: l })));
  const country = sel('All countries', d.country_list.map((c) => [c.code, `${c.name} (${c.n})`])); const fit = sel('Any network fit', [['WGMN', 'WGMN'], ['WNNN', 'WNNN'], ['BOTH', 'Both']]);
  const status = sel('Any status', d.by_status.map((s) => [s.v, `${t(s.v)} (${s.n})`])); const list = sel('Any list', d.by_list.map((s) => [s.v, `${s.v || '–'} (${s.n})`]));
  const out = h('div', {}, sk.rows(4)); const detail = h('div', {});
  const load = async () => {
    const qs = new URLSearchParams({ q: q.value.trim(), country: country.value, fit: fit.value, status: status.value, list: list.value });
    let r; try { r = await api('/hq/outreach/orgs?' + qs); } catch (e) { out.replaceChildren(empty('bell', t('Did not load'), e.message)); return; }
    out.replaceChildren(r.orgs.length ? h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ['Organisation', 'Country', 'Fit', 'Email', 'Status', 'Last email', 'Opened', 'Clicked', 'Answers'].map((x) => h('th', { text: t(x) })))),
      h('tbody', {}, r.orgs.map((o) => h('tr', { style: 'cursor:pointer', onclick: () => openOrg(o.id) }, h('td', {}, h('b', { text: o.name }), o.failure ? h('small', { class: 'err', style: 'display:block', text: o.failure }) : null), h('td', { text: o.country }), h('td', { text: o.fit || '–' }),
        h('td', { text: o.email || t('no email') }), h('td', {}, h('span', { class: 'tag' + (o.opted_out ? ' tag--bad' : ''), text: t(o.status) })), h('td', { text: o.last_sent ? agoIn(o.last_sent) : '' }), h('td', { text: o.opened ? '✓' : '' }), h('td', { text: o.clicked ? '✓' : '' }), h('td', { text: o.answers || '' }))))))
      : empty('search', t('No organisation found'), d.orgs ? t('Change the search.') : t('Import the Global Organisation Contacts list first.')));
  };
  const openOrg = async (id) => {
    detail.replaceChildren(sk.rows(3)); detail.scrollIntoView({ behavior: 'smooth' });
    let r; try { r = await api('/hq/outreach/orgs/' + id); } catch (e) { detail.replaceChildren(empty('bell', t('Did not load'), e.message)); return; }
    const o = r.org; const kind = h('select', { class: 'input' }, [['reply', 'They replied by email'], ['call', 'A call'], ['note', 'A note']].map(([v, l]) => h('option', { value: v, text: t(l) })));
    const st = h('select', { class: 'input' }, [['', 'Keep the status'], ['interested', 'Interested'], ['partner', 'Partner'], ['declined', 'Declined'], ['replied', 'Replied']].map(([v, l]) => h('option', { value: v, text: t(l) })));
    const note = h('textarea', { class: 'input', rows: 3, placeholder: t('What they said, or what was agreed') });
    detail.replaceChildren(card(o.name, [o.country, o.email, o.phone].filter(Boolean).join(' · '), h('div', { style: 'display:grid;gap:12px' },
      h('small', { class: 'muted', text: [o.list_name, o.network_fit && tf('Network fit: {1}', o.network_fit), o.research_status, o.outreach_level, tf('Writes in {1}', t(LANGS[o.lang] || o.lang))].filter(Boolean).join(' · ') }),
      o.approach ? h('p', { style: 'margin:0', text: o.approach }) : null, o.office ? h('small', { class: 'muted', text: o.office }) : null,
      h('b', { text: t('Emails') }), r.sends.length ? h('div', { class: 'list' }, r.sends.map((s) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: s.title }), h('small', { text: [t(s.status), s.sent_at && tf('sent {1}', when(s.sent_at)), s.delivered_at && t('delivered'), s.opened_at && tf('opened {1} times', s.opens), s.clicked_at && tf('{1} clicks', s.clicks), s.bounced_at && tf('bounced ({1})', s.bounce), s.replied_at && t('replied'), s.responded_at && t('answered on WDOS'), s.error].filter(Boolean).join(' · ') }))))) : h('small', { class: 'muted', text: t('Not emailed yet.') }),
      r.clicks.length ? h('small', { text: t('Links clicked') + ': ' + r.clicks.map((c) => t(LINKS[c.link] || c.link) + ' (' + when(c.at) + ')').join(', ') }) : null,
      r.responses.length ? h('div', { class: 'list' }, r.responses.map((x) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: t(d.choices[x.choice] || x.choice) }), h('small', { text: [x.contact_name, x.contact_role, x.email, x.phone, when(x.created_at)].filter(Boolean).join(' · ') }), x.message ? h('p', { style: 'margin:4px 0 0', text: x.message }) : null)))) : null,
      r.notes.length ? h('div', { class: 'list' }, r.notes.map((n) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: t({ reply: 'Reply by email', call: 'Call', note: 'Note' }[n.kind]) + ' · ' + (n.by_name || '') }), h('small', { text: when(n.created_at) }), h('p', { style: 'margin:4px 0 0', text: n.note }))))) : null,
      h('b', { text: t('Record a reply, a call or a note') }), h('div', { class: 'grid2' }, kind, st), note,
      h('div', {}, h('button', { class: 'btn', type: 'button', onclick: async (e) => { e.target.disabled = true; try { await api('/hq/outreach/orgs/' + id + '/note', { kind: kind.value, note: note.value, status: st.value }); toast(t('Saved'), '', 'ok'); openOrg(id); } catch (x) { toast(t('Not saved'), x.message, 'bad'); e.target.disabled = false; } } }, t('Save'))))));
  };
  // import a list: a CSV with the Directory's headings, or the JSON WDOS makes from the workbook
  const file = h('input', { type: 'file', accept: '.csv,.json', hidden: true });
  file.addEventListener('change', async () => {
    const f = file.files[0]; if (!f) return; const text = await f.text(); let rows;
    try { rows = f.name.endsWith('.json') ? JSON.parse(text) : csvRows(text); } catch { toast(t('That file could not be read'), '', 'bad'); return; }
    try { const r = await api('/hq/outreach/import', { rows }); toast(t('Imported'), tf('{1} added, {2} updated, {3} skipped.', r.added, r.updated, r.skipped), 'ok'); reload(); } catch (e) { toast(t('Not imported'), e.message, 'bad'); }
  });
  let deb; q.addEventListener('input', () => { clearTimeout(deb); deb = setTimeout(load, 300); }); [country, fit, status, list].forEach((x) => x.addEventListener('change', load));
  box.replaceChildren(h('div', { style: 'display:grid;gap:12px' }, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('button', { class: 'btn btn--ghost', type: 'button', onclick: () => file.click() }, icon('download', 16), ' ', t('Import organisations (CSV)')), file),
    h('div', { class: 'grid2' }, q, country), h('div', { class: 'grid2' }, h('div', { class: 'grid2' }, fit, status), list), out, detail));
  load();
}
/** A CSV with headings like the Directory sheet: Country, Organisation, Public email, Telephone, Office or location, Network fit, Research status, Outreach level, Published work and suggested approach. */
function csvRows(text) {
  const rows = []; let row = [], cell = '', q = false;
  for (let i = 0; i < text.length; i++) { const c = text[i];
    if (q) { if (c === '"' && text[i + 1] === '"') { cell += '"'; i++; } else if (c === '"') q = false; else cell += c; }
    else if (c === '"') q = true; else if (c === ',') { row.push(cell); cell = ''; } else if (c === '\n' || c === '\r') { if (c === '\r' && text[i + 1] === '\n') i++; row.push(cell); rows.push(row); row = []; cell = ''; } else cell += c; }
  if (cell || row.length) { row.push(cell); rows.push(row); }
  const head = rows.shift().map((x) => x.trim().toLowerCase()); const col = (...names) => head.findIndex((x) => names.some((n) => x.includes(n)));
  const m = { country: col('country', 'state'), name: col('organisation', 'branch', 'member association', 'name'), email: col('email'), phone: col('telephone', 'phone'), office: col('office', 'address', 'location'), fit: col('network fit'), research: col('research status'), level: col('outreach level'), approach: col('approach', 'published work'), list: col('list') };
  return rows.filter((r) => r.some((x) => x.trim())).map((r) => Object.fromEntries(Object.entries(m).map(([k, i]) => [k, i >= 0 ? (r[i] || '').trim() : ''])));
}

function create(box, d, reload) {
  const title = h('input', { class: 'input', maxlength: 190, value: 'WGMN and WNNN partner invitation, ' + new Date().toLocaleDateString(undefined, { month: 'long', year: 'numeric' }) });
  const reply = h('input', { class: 'input', type: 'email', maxlength: 190, value: d.reply_to_default || '', placeholder: 'name@thewoddi.org' });
  const per = h('input', { class: 'input', type: 'number', min: 10, max: 300, value: 40 });
  const checks = (name, items) => h('div', { style: 'display:flex;gap:8px 16px;flex-wrap:wrap' }, items.map(([v, l]) => h('label', { class: 'check', style: 'margin:0' }, h('input', { type: 'checkbox', name, value: v }), h('span', { text: l }))));
  const lists = checks('lists', d.by_list.map((x) => [x.v, `${x.v || '–'} (${x.n})`])); const fits = checks('fits', d.by_fit.map((x) => [x.v, `${x.v || t('Not stated')} (${x.n})`]));
  const research = checks('research', d.by_research.map((x) => [x.v, `${x.v || t('Not stated')} (${x.n})`]));
  const onlyNew = h('input', { type: 'checkbox', checked: true });
  const count = h('b', { text: '…' });
  const aud = () => { const v = (n) => [...box.querySelectorAll(`input[name=${n}]:checked`)].map((x) => x.value); return { lists: v('lists'), fits: v('fits'), research: v('research'), only_new: onlyNew.checked }; };
  const recount = async () => { try { const r = await api('/hq/outreach/audience', { audience: aud() }); count.textContent = tf('{1} organisations', r.count) + (r.by_lang.length ? ' (' + r.by_lang.map((x) => `${t(LANGS[x.lang] || x.lang)} ${x.n}`).join(', ') + ')' : ''); } catch (e) { count.textContent = e.message; } };
  box.addEventListener('change', (e) => { if (e.target.type === 'checkbox') recount(); });
  // the email as organisations will see it
  const frame = h('iframe', { title: t('Email preview'), style: 'width:100%;height:720px;border:1px solid var(--line,#ddd);border-radius:12px;background:#fff' });
  const subj = h('p', { style: 'margin:0' }); const lang = h('select', { class: 'input' }, Object.entries(LANGS).map(([k, l]) => h('option', { value: k, text: t(l) })));
  const fitSel = h('select', { class: 'input' }, [['BOTH', 'Organisation fits both networks'], ['WGMN', 'Fits WGMN (WGMN shown first)'], ['WNNN', 'Fits WNNN (WNNN shown first)']].map(([v, l]) => h('option', { value: v, text: t(l) })));
  const preview = async () => { try { const r = await api('/hq/outreach/preview?lang=' + lang.value + '&fit=' + fitSel.value); subj.replaceChildren(h('small', { class: 'muted', text: t('Subject') + ': ' }), h('b', { text: r.subject })); frame.srcdoc = '<!doctype html><meta charset="utf-8"><body style="margin:0;padding:16px;background:#f6f1f4">' + r.html + '</body>'; } catch (e) { subj.textContent = e.message; } };
  lang.addEventListener('change', preview); fitSel.addEventListener('change', preview);
  const err = h('p', { class: 'err', role: 'alert' });
  const make = h('button', { class: 'btn', type: 'button', onclick: async () => { err.textContent = ''; make.disabled = true;
    try { const r = await api('/hq/outreach/campaigns', { title: title.value, reply_to: reply.value, per_hour: +per.value, audience: aud() }); toast(t('Campaign prepared'), tf('{1} organisations listed. Nothing has been sent yet.', r.recipients), 'ok'); location.hash = '#/hq/outreach/' + r.id; }
    catch (e) { err.textContent = e.message; make.disabled = false; } } }, t('Prepare the campaign'));
  box.replaceChildren(h('div', { style: 'display:grid;gap:14px' },
    card(t('1. Who receives it'), t('Only organisations with an email address that have not asked to stop. Each address gets one email.'), h('div', { style: 'display:grid;gap:12px' },
      h('div', {}, h('small', { class: 'muted', text: t('Lists (none ticked means all)') }), lists), h('div', {}, h('small', { class: 'muted', text: t('Network fit') }), fits), h('div', {}, h('small', { class: 'muted', text: t('Research status') }), research),
      h('label', { class: 'check', style: 'margin:0' }, onlyNew, h('span', { text: t('Leave out organisations already emailed') })), h('p', { style: 'margin:0' }, h('span', { text: t('This reaches') + ' ' }), count))),
    card(t('2. The campaign'), null, h('div', { style: 'display:grid;gap:12px' }, h('label', { class: 'field' }, h('span', { text: t('Name (for HQ only)') }), title),
      h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: t('Replies go to (a WODDI mailbox HQ reads)') }), reply), h('label', { class: 'field' }, h('span', { text: t('Emails per hour (paced so they arrive in inboxes, not spam)') }), per)))),
    card(t('3. The email'), t('Written in the organisation\'s working language (English, French, Portuguese or Arabic), with the round WODDI, WGMN and WNNN logos, every acronym spelled out, the countries WODDI is in today from WDOS, and the four registration links.'), h('div', { style: 'display:grid;gap:10px' }, h('div', { class: 'grid2' }, lang, fitSel), subj, frame)),
    err, h('div', {}, make)));
  recount(); preview();
}

async function campaign(root, id) {
  let filter = '';
  const draw = async () => {
    let r; try { r = await api('/hq/outreach/campaigns/' + id + (filter ? '?filter=' + filter : '')); } catch (e) { root.replaceChildren(empty('bell', t('This campaign did not load'), e.message)); return; }
    const c = r.campaign; const S = c.stats;
    const testTo = h('input', { class: 'input', type: 'email', value: app.user.email || '', placeholder: t('Your email address') });
    const testLang = h('select', { class: 'input' }, Object.entries(LANGS).map(([k, l]) => h('option', { value: k, text: t(l) })));
    const confirm = h('input', { type: 'checkbox' });
    const act = (what, label, cls = 'btn') => h('button', { class: cls, type: 'button', onclick: async (e) => { e.target.disabled = true;
      try { await api(`/hq/outreach/campaigns/${id}/${what}`, { confirm: confirm.checked }); toast(t('Done'), '', 'ok'); draw(); } catch (x) { toast(t('Not done'), x.message, 'bad'); e.target.disabled = false; } } }, t(label));
    const controls = c.status === 'draft' || c.status === 'paused' ? h('div', { style: 'display:grid;gap:10px' },
      h('label', { class: 'check', style: 'margin:0' }, confirm, h('span', { text: tf('I have checked the test email, and these {1} emails may now go to the organisations.', S.queued) })),
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, act(c.status === 'draft' ? 'start' : 'resume', c.status === 'draft' ? 'Start sending' : 'Carry on sending'), act('cancel', 'Cancel the campaign', 'btn btn--ghost')))
      : c.status === 'sending' ? h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('p', { style: 'margin:0', text: tf('Sending about {1} an hour. {2} still to go.', c.per_hour, S.queued) }), act('pause', 'Pause', 'btn btn--ghost')) : h('p', { style: 'margin:0', text: tf('This campaign is {1}.', t(c.status)) });
    const fb = (k, l, n) => h('button', { type: 'button', class: 'tab', 'aria-selected': String(filter === k), onclick: () => { filter = k; draw(); } }, `${t(l)} (${n})`);
    root.replaceChildren(h('div', { style: 'display:grid;gap:14px' },
      h('a', { href: '#/hq/outreach', class: 'btn btn--ghost btn--s', style: 'justify-self:start' }, icon('back', 16), ' ', t('Partner outreach')),
      h('h2', { style: 'margin:0', text: c.title }), h('small', { class: 'muted', text: [tf('Prepared {1}', when(c.created_at)), c.started_at && tf('started {1}', when(c.started_at)), c.finished_at && tf('finished {1}', when(c.finished_at)), c.reply_to && tf('replies go to {1}', c.reply_to)].filter(Boolean).join(' · ') }),
      h('div', { class: 'row row--4' }, tile('Organisations', S.total, ''), tile('Sent', S.sent, tf('{1} waiting', S.queued)), tile('Delivered', S.delivered, pct(S.delivered, S.sent)), tile('Opened', S.opened, pct(S.opened, S.sent)), tile('Clicked', S.clicked, pct(S.clicked, S.sent)), tile('Answered on WDOS', S.responded, ''), tile('Replied by email', S.replied, t('Logged by HQ')), tile('Failed or bounced', S.failed_any, '')),
      card(t('Send'), null, h('div', { style: 'display:grid;gap:12px' },
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:end' }, h('label', { class: 'field grow', style: 'margin:0' }, h('span', { text: t('Send yourself a test first') }), testTo), h('div', { style: 'width:180px' }, testLang),
          h('button', { class: 'btn btn--ghost', type: 'button', onclick: async (e) => { e.target.disabled = true; try { const x = await api(`/hq/outreach/campaigns/${id}/test`, { email: testTo.value, lang: testLang.value }); toast(t('Test sent'), tf('As {1} would receive it.', x.as), 'ok'); } catch (x) { toast(t('Not sent'), x.message, 'bad'); } e.target.disabled = false; } }, t('Send the test'))),
        controls,
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--ghost btn--s', href: `/api/hq/outreach/campaigns/${id}/export.csv` }, t('Download as Excel (CSV)')),
          h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async (e) => { e.target.disabled = true; try { await api('/hq/outreach/sync', {}); draw(); } catch (x) { toast(t('Not updated'), x.message, 'bad'); e.target.disabled = false; } } }, t('Update from Brevo now'))))),
      r.links.length ? card(t('Links clicked'), null, h('div', { class: 'list' }, r.links.map((l) => h('div', {}, h('b', { class: 'grow', text: t(LINKS[l.link] || l.link) }), h('small', { text: tf('{1} clicks by {2} organisations', l.clicks, l.orgs) }))))) : null,
      r.responses.length ? card(t('Answers'), null, h('div', { class: 'list' }, r.responses.map((x) => h('div', {}, h('div', { class: 'grow' }, h('b', { text: x.org + (x.country ? ' · ' + x.country : '') }), h('small', { text: [t(x.choice_label || x.choice), x.contact_name, x.contact_role, x.email, x.phone, when(x.created_at)].filter(Boolean).join(' · ') }), x.message ? h('p', { style: 'margin:4px 0 0', text: x.message }) : null))))) : null,
      card(t('Every organisation'), null, h('div', { style: 'display:grid;gap:10px' },
        h('div', { class: 'tabs' }, fb('', 'All', S.total), fb('queued', 'Waiting', S.queued), fb('opened', 'Opened', S.opened), fb('unopened', 'Not opened', Math.max(0, S.sent - S.opened)), fb('clicked', 'Clicked', S.clicked), fb('responded', 'Answered', S.responded), fb('replied', 'Replied', S.replied), fb('failed', 'Failed', S.failed_any)),
        r.recipients.length ? h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ['Organisation', 'Language', 'Status', 'Sent', 'Delivered', 'Opened', 'Clicked', 'Answer'].map((x) => h('th', { text: t(x) })))),
          h('tbody', {}, r.recipients.map((s) => h('tr', {}, h('td', {}, h('b', { text: s.name }), h('small', { style: 'display:block', class: 'muted', text: [s.country, s.email].filter(Boolean).join(' · ') }), s.error ? h('small', { class: 'err', style: 'display:block', text: s.error }) : null, s.bounced_at ? h('small', { class: 'err', style: 'display:block', text: tf('Bounced: {1}', s.bounce) }) : null),
            h('td', { text: t(LANGS[s.lang] || s.lang) }), h('td', {}, statusTag(s.status)), h('td', { text: when(s.sent_at) }), h('td', { text: s.delivered_at ? '✓' : '' }), h('td', { text: s.opened_at ? tf('{1}×', s.opens) : '' }),
            h('td', { text: s.clicked_at ? (s.links || '').split(',').map((k) => t(LINKS[k] || k)).join(', ') : '' }), h('td', { text: s.responded_at ? t('Answered') : s.replied_at ? t('Replied') : '' }))))))
          : empty('search', t('Nobody here'), '')))));
  };
  root.replaceChildren(sk.rows(5)); await draw();
}
