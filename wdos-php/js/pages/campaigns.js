/* v109.127: Video campaigns (#/hq/campaigns) and the forms received through them (#/hq/intakes).
 * A campaign is a public page with one video and its form. For each channel HQ copies a link or downloads a QR code; the figures
 * show visits, plays, how far people watched, forms opened and sent, per channel and per day, and what came of the forms.
 * The forms: filter, open one, move it through its stages (each with time, reason and who), assign it, send the sign-up link,
 * download them. Test campaigns and test forms can be deleted. */
import { h, icon, t, tf, fmt, toast, empty, sk, card, delButton } from '../ui.js';
import { api } from '../api.js';
import { app, go } from '../app.js';
import { videoBox } from '../annplus.js';

const when = (s) => (s ? new Date(s.replace(' ', 'T') + 'Z').toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '');
const pct = (a, b) => (b ? Math.round(100 * a / b) : 0) + '%';
const STATUS = { draft: 'Draft (only HQ can open it)', live: 'Live (open to the public)', closed: 'Closed' };
function tile(label, value, note) { return h('div', { class: 'panel', style: 'padding:12px 14px;border-left:4px solid var(--brand,#D4006A)' }, h('small', { class: 'muted', text: label }), h('div', { style: 'font-size:26px;font-weight:750;line-height:1.2', text: value }), note ? h('small', { class: 'muted', text: note }) : null); }
function barRow(label, n, of, colour = 'var(--brand,#D4006A)') {
  const p = of ? Math.min(100, Math.round(100 * n / of)) : 0;
  return h('div', { style: 'display:grid;grid-template-columns:minmax(140px,230px) 1fr 100px;gap:10px;align-items:center' }, h('span', { text: label }),
    h('div', { style: 'height:12px;border-radius:6px;background:var(--sunken,#eee);overflow:hidden' }, h('i', { style: `display:block;height:100%;width:${p}%;background:${colour}` })), h('b', { style: 'text-align:right', text: `${fmt(n)} (${p}%)` }));
}
const tabs = (cur) => h('div', { class: 'tabs', style: 'display:flex;gap:8px;flex-wrap:wrap;margin:8px 0 14px' },
  [['#/hq/campaigns', 'Campaigns', 'list'], ['#/hq/intakes', 'Forms received', 'forms'], ['#/hq/campaigns/owners', 'Who follows up', 'owners']].map(([href, l, k]) => h('a', { class: 'btn btn--s ' + (k === cur ? '' : 'btn--quiet'), href, text: t(l) })));

export async function render(root, params) {
  if (params.intake) return intakeOne(root, params.intake);
  if (params.intakes) return intakes(root);
  if (params.id === 'owners') return owners(root);
  if (params.id === 'new') return editor(root, null);
  if (params.id && params.edit) return editor(root, params.id);
  if (params.id) return detail(root, params.id);
  const box = h('div', {}, sk.rows(4));
  root.append(h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('h1', { class: 'display', text: t('Video campaigns') }),
    h('p', { text: t('A public page for each Founder\'s video, with the form that goes with it. Give every channel its own link or QR code, and see which channel brings people and what came of their forms.') })),
    h('a', { class: 'btn', href: '#/hq/campaigns/new' }, '+ ', t('New campaign'))), tabs('list'), box);
  let d; try { d = await api('/hq/campaigns'); } catch (e) { box.replaceChildren(empty('x', t('Campaigns did not load'), t(e.message))); return; }
  if (!d.campaigns.length) { box.replaceChildren(empty('play', t('No campaign yet'), t('Create one for each video: Membership (Video 2), African expansion (Video 3), Diaspora expansion (Video 4). Video 1 and the seasonal greetings go to leaders as announcements.'))); return; }
  box.replaceChildren(h('div', { style: 'display:grid;gap:10px' }, d.campaigns.map((c) => h('a', { class: 'panel', href: '#/hq/campaigns/' + c.id, style: 'display:grid;gap:6px;text-decoration:none;color:inherit' },
    h('div', { style: 'display:flex;gap:8px;align-items:center;flex-wrap:wrap' }, h('span', { class: 'tag' + (c.status === 'live' ? ' tag--wnnn' : ''), text: t(c.status === 'live' ? 'Live' : c.status === 'draft' ? 'Draft' : 'Closed') }), c.test ? h('span', { class: 'tag', text: t('Test') }) : null,
      h('b', { style: 'flex:1;min-width:200px', text: c.title }), h('small', { class: 'muted', text: t(c.kind_label) })),
    h('small', { class: 'muted', text: [tf('{1} visits', fmt(c.visits)), tf('{1} plays', fmt(c.plays)), tf('{1} watched half', fmt(c.half)), tf('{1} forms', fmt(c.forms))].join(' · ') })))));
}

/* ---------------------------------------------------------------- create or change a campaign -- */
async function editor(root, id) {
  const box = h('div', {}, sk.rows(4)); root.append(h('p', {}, h('a', { href: '#/hq/campaigns', text: '← ' + t('All campaigns') })), box);
  let c = null; if (id) { try { c = (await api('/hq/campaigns/' + id)).campaign; } catch (e) { box.replaceChildren(empty('x', t('This campaign did not load'), t(e.message))); return; } }
  let d; try { d = await api('/hq/campaigns'); } catch (e) { box.replaceChildren(empty('x', t(e.message), '')); return; }
  const title = h('input', { class: 'input', maxlength: 190, value: c ? c.title : '', placeholder: t('For example: There is a place for you') });
  const code = h('input', { class: 'input', maxlength: 40, value: c ? c.code : '', placeholder: 'founder-membership', dir: 'ltr' });
  title.addEventListener('input', () => { if (!c && !code.dataset.touched) code.value = title.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 40); });
  code.addEventListener('input', () => { code.dataset.touched = '1'; });
  const kind = h('select', { class: 'input' }, Object.entries(d.kinds).map(([v, l]) => h('option', { value: v, text: t(l), selected: c ? c.kind === v : v === 'membership' })));
  const net = h('select', { class: 'input' }, [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']].map(([v, l]) => h('option', { value: v, text: t(l), selected: (c ? c.network : '') === v })));
  const intro = h('textarea', { class: 'input', rows: 3, maxlength: 3000, value: c ? c.intro : '', placeholder: t('A few words under the title (optional)') });
  const cta = h('input', { class: 'input', maxlength: 190, value: c ? c.cta : '', placeholder: t('Button text, for example: Complete the Membership Registration Form') });
  const status = h('select', { class: 'input' }, Object.entries(STATUS).map(([v, l]) => h('option', { value: v, text: t(l), selected: (c ? c.status : 'draft') === v })));
  const test = h('input', { type: 'checkbox', checked: c ? c.test : false });
  const vb = videoBox(); let keepVideo = c && c.video_id ? c.video_id : null;
  const current = c && c.video ? h('div', { class: 'panel', style: 'display:grid;gap:6px' }, h('b', { text: t('Current video') + ': ' + (c.video.title || c.video.file_name) }),
    h('small', { class: 'muted', text: tf('Captions: {1}', (c.video.caption_langs || []).map((x) => x.lang).join(', ') || t('none')) }),
    h('small', { class: 'muted', text: t('To replace it, add another video below. The new one is used when you save.') })) : null;
  const err = h('p', { class: 'err', role: 'alert' });
  const save = h('button', { class: 'btn', type: 'button', onclick: async () => {
    if (vb.busy()) { toast(t('Wait for the video to finish.'), '', 'info'); return; }
    err.textContent = ''; save.disabled = true; const nv = vb.get();
    try { const r = await api('/hq/campaigns', { id: c ? c.id : 0, title: title.value, code: code.value, kind: kind.value, network: net.value, intro: intro.value, cta: cta.value, status: status.value, test: test.checked, video_id: nv ? nv.id : keepVideo });
      toast(t('Campaign saved'), '', 'ok'); go('#/hq/campaigns/' + r.campaign.id); }
    catch (e) { err.textContent = t(e.message); save.disabled = false; }
  } }, icon('check', 16), ' ', t('Save the campaign'));
  box.replaceChildren(h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('h1', { class: 'display', text: t(c ? 'Change the campaign' : 'New campaign') }))),
    card(t('The page'), t('What people see when they open the link'), h('div', { style: 'display:grid;gap:10px' },
      h('label', { class: 'field' }, h('span', { text: t('Title') }), title), h('label', { class: 'field' }, h('span', { text: t('Link name (letters, numbers and dashes)') }), code, h('small', { class: 'muted', text: location.origin + '/#/w/' + (code.value || '…') })),
      h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: t('Form that goes with the video') }), kind), h('label', { class: 'field' }, h('span', { text: t('Network shown') }), net)),
      h('label', { class: 'field' }, h('span', { text: t('Introduction') }), intro), h('label', { class: 'field' }, h('span', { text: t('Button') }), cta),
      h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: t('Status') }), status), h('label', { style: 'display:flex;gap:8px;align-items:center;margin-top:22px' }, test, t('Test campaign (its forms are marked as tests and deleted after 30 days)'))))),
    card(t('The video'), t('Upload the approved file from Prince. WDOS makes captions from the sound and translates them; people can also read the words instead.'), h('div', { style: 'display:grid;gap:10px' }, current, vb.node)),
    err, h('div', { style: 'display:flex;gap:8px' }, save, h('a', { class: 'btn btn--ghost', href: c ? '#/hq/campaigns/' + c.id : '#/hq/campaigns', text: t('Cancel') })));
  vb.node.open = !c || !c.video;
}

/* ---------------------------------------------------------------- one campaign: links, QR codes and figures -- */
async function qrPng(url, caption) {
  const { default: qrcode } = await import('/js/vendor/qrcode.js');
  const q = qrcode(0, 'M'); q.addData(url); q.make(); const n = q.getModuleCount(); const size = 900, pad = 70, cell = Math.floor((size - 2 * pad) / n), inner = cell * n, off = Math.floor((size - inner) / 2);
  const cv = document.createElement('canvas'); cv.width = size; cv.height = size + 120; const x = cv.getContext('2d');
  x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height); x.fillStyle = '#231019';
  for (let r = 0; r < n; r++) for (let cc = 0; cc < n; cc++) if (q.isDark(r, cc)) x.fillRect(off + cc * cell, off + r * cell, cell, cell);
  x.fillStyle = '#D4006A'; x.font = '800 40px Inter, Arial, sans-serif'; x.textAlign = 'center'; x.fillText(caption.slice(0, 40), size / 2, size + 50);
  x.fillStyle = '#7CB518'; x.fillRect(0, cv.height - 18, cv.width, 18);
  return cv.toDataURL('image/png');
}
async function detail(root, id) {
  const box = h('div', {}, sk.rows(6)); root.append(h('p', {}, h('a', { href: '#/hq/campaigns', text: '← ' + t('All campaigns') })), box);
  let d, all; try { [d, all] = await Promise.all([api('/hq/campaigns/' + id), api('/hq/campaigns')]); } catch (e) { box.replaceChildren(empty('x', t('This campaign did not load'), t(e.message))); return; }
  const c = d.campaign, T = d.totals, chs = all.channels;
  const pick = h('select', { class: 'input', style: 'width:auto' }, Object.entries(chs).filter(([k]) => k !== 'direct').map(([k, l]) => h('option', { value: k, text: t(l) })));
  const link = h('input', { class: 'input', readonly: true, dir: 'ltr', style: 'flex:1;min-width:240px' });
  const qrImg = h('img', { alt: t('QR code'), style: 'width:180px;height:auto;border-radius:10px;border:1px solid var(--line)' });
  const dl = h('a', { class: 'btn btn--quiet btn--s', download: '' }, icon('download', 15), ' ', t('Download the QR code (PNG)'));
  const paint = async () => { const url = location.origin + '/#/w/' + c.code + '/' + pick.value; link.value = url; try { const png = await qrPng(url, location.host + '/#/w/' + c.code); qrImg.src = png; dl.href = png; dl.download = `QR-${c.code}-${pick.value}.png`; } catch { qrImg.alt = t('The QR code could not be drawn'); } };
  pick.addEventListener('change', paint); paint();
  const copy = h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { try { await navigator.clipboard.writeText(link.value); toast(t('Link copied'), '', 'ok'); } catch { link.select(); } } }, icon('copy', 15), ' ', t('Copy'));
  const links = h('div', { style: 'display:grid;gap:10px' },
    c.status !== 'live' ? h('p', { class: 'notice', text: t('This page is not live. Only signed-in HQ staff can open it, and nothing is counted. Change the status to Live when Ayo confirms it is approved.') }) : null,
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center' }, h('span', { text: t('Channel') }), pick, link, copy),
    h('div', { style: 'display:flex;gap:14px;flex-wrap:wrap;align-items:flex-end' }, qrImg, h('div', { style: 'display:grid;gap:6px' }, dl, h('small', { class: 'muted', style: 'max-width:340px', text: t('Give Prince the QR code for the closing screen and the link for the caption, one per channel. Test each on a phone before release.') }), h('a', { class: 'btn btn--quiet btn--s', href: '#/w/' + c.code, target: '_blank' }, icon('eye', 15), ' ', t('Open the page')))));
  const fin = d.intakes;
  const delC = delButton('Delete this campaign', async () => { try { await api(`/hq/campaigns/${c.id}/delete`, {}); toast(t('Campaign deleted'), '', 'ok'); go('#/hq/campaigns'); } catch (e) { toast(t(e.message), '', 'bad'); } });
  const delBox = (!c.test && fin.total > 0) ? (() => { const inp = h('input', { class: 'input', placeholder: c.code, dir: 'ltr', style: 'max-width:240px' });
    return h('div', { style: 'display:grid;gap:6px' }, h('small', { class: 'muted', text: tf('This campaign has {1} forms. Deleting it deletes them too. Only a super administrator can, by typing the link name:', fmt(fin.total)) }),
      h('div', { style: 'display:flex;gap:8px' }, inp, delButton('Delete with its forms', async () => { try { await api(`/hq/campaigns/${c.id}/delete`, { confirm: inp.value }); toast(t('Campaign deleted'), '', 'ok'); go('#/hq/campaigns'); } catch (e) { toast(t(e.message), '', 'bad'); } }))); })() : delC;
  box.replaceChildren(
    h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('div', { style: 'display:flex;gap:6px' }, h('span', { class: 'tag' + (c.status === 'live' ? ' tag--wnnn' : ''), text: t(STATUS[c.status]) }), c.test ? h('span', { class: 'tag', text: t('Test') }) : null),
      h('h1', { class: 'display', style: 'margin-top:6px', text: c.title }), h('p', { text: t(c.kind_label) + (c.network ? ' · ' + c.network : '') })),
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet', href: `#/hq/campaigns/${c.id}/edit` }, icon('edit', 16), ' ', t('Change')), c.kind !== 'video' ? h('a', { class: 'btn btn--quiet', href: `#/hq/intakes?campaign=${c.id}` }, icon('tasks', 16), ' ', t('Its forms')) : null)),
    card(t('Links and QR codes'), t('One per channel, so the figures show where people came from. The links carry no personal information.'), links),
    h('div', { style: 'display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;margin:14px 0' },
      tile(t('Visits'), fmt(T.visit)), tile(t('Started the video'), fmt(T.play), pct(T.play, T.visit) + ' ' + t('of visits')), tile(t('Watched half'), fmt(T.q50)), tile(t('Watched to the end'), fmt(T.q100)),
      c.kind !== 'video' ? tile(t('Opened the form'), fmt(T.form_open)) : null, c.kind !== 'video' ? tile(t('People who sent the form'), fmt(fin.total), tf('{1} submissions', fmt(T.submit))) : null),
    card(t('How far it went'), t(d.note), h('div', { style: 'display:grid;gap:8px' }, barRow(t('Started the video'), T.play, T.visit), barRow(t('Watched a quarter'), T.q25, T.visit), barRow(t('Watched half'), T.q50, T.visit), barRow(t('Watched to the end'), T.q100, T.visit),
      barRow(t('Read the words instead'), T.transcript, T.visit, '#9b8fc4'), c.kind !== 'video' ? barRow(t('Opened the form'), T.form_open, T.visit, 'var(--lime,#7CB518)') : null, c.kind !== 'video' ? barRow(t('Sent the form'), T.submit, T.visit, 'var(--lime,#7CB518)') : null)),
    card(t('By channel'), t('Which channels bring people who act'), h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, [t('Channel'), t('Visits'), t('Plays'), t('Half'), t('Forms opened'), t('Forms sent'), t('Visit to form')].map((x) => h('th', { text: x })))),
      h('tbody', {}, d.channels.sort((a, b) => b.visit - a.visit).map((r) => h('tr', {}, h('td', { text: t(r.label) }), h('td', { text: fmt(r.visit) }), h('td', { text: fmt(r.play) }), h('td', { text: fmt(r.q50) }), h('td', { text: fmt(r.form_open) }), h('td', { text: fmt(r.submit) }), h('td', { text: pct(r.submit, r.visit) }))))))),
    c.kind !== 'video' && fin.total ? h('div', { class: 'row row--2' },
      card(t('What came of the forms'), t('Counted once per person. A form is never a verified member or an appointment by itself.'), h('div', { style: 'display:grid;gap:8px' }, fin.by_status.map((s) => barRow(t(s.label), s.n, fin.total, 'var(--lime,#7CB518)')), fin.by_network.map((s) => barRow(s.network, s.n, fin.total)))),
      card(t('By country and network'), '', h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, [t('Country'), t('Network'), t('Forms'), t('Moving forward')].map((x) => h('th', { text: x })))),
        h('tbody', {}, fin.by_country.map((r) => h('tr', {}, h('td', { text: r.country }), h('td', { text: r.network }), h('td', { text: fmt(r.n) }), h('td', { text: fmt(r.moving) })))))))) : null,
    d.days.length ? card(t('By day'), '', h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, [t('Day'), t('Visits'), t('Plays'), t('Forms sent')].map((x) => h('th', { text: x })))),
      h('tbody', {}, d.days.slice().reverse().slice(0, 60).map((r) => h('tr', {}, h('td', { text: r.day }), h('td', { text: fmt(r.visit) }), h('td', { text: fmt(r.play) }), h('td', { text: fmt(r.submit) }))))))) : null,
    card(t('Delete'), t('Deletes the page, its video file and its figures.'), delBox));
}

/* ---------------------------------------------------------------- who follows up -- */
async function owners(root) {
  const box = h('div', {}, sk.rows(3)); root.append(h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('h1', { class: 'display', text: t('Who follows up') }),
    h('p', { text: t('Each new form is assigned to the HQ officer chosen here for its kind and network, and she is told at once. Every morning WDOS reminds each officer of forms waiting more than three days.') }))), tabs('owners'), box);
  let d; try { d = await api('/hq/campaigns'); } catch (e) { box.replaceChildren(empty('x', t(e.message), '')); return; }
  const sel = (k) => { const s = h('select', { class: 'input' }, h('option', { value: '0', text: t('Nobody (stays unassigned)') }), d.staff.map((p) => h('option', { value: String(p.id), text: p.name, selected: d.owners[k] === p.id }))); s.dataset.k = k; return s; };
  const s = [['membership_WGMN', 'Membership forms, WGMN'], ['membership_WNNN', 'Membership forms, WNNN'], ['eoi_WGMN', 'Leadership interest forms, WGMN'], ['eoi_WNNN', 'Leadership interest forms, WNNN']].map(([k, l]) => [l, sel(k)]);
  const btn = h('button', { class: 'btn', type: 'button', onclick: async () => { const b = {}; s.forEach(([, el]) => { b[el.dataset.k] = Number(el.value); }); try { await api('/hq/campaigns/owners', b); toast(t('Saved'), '', 'ok'); } catch (e) { toast(t(e.message), '', 'bad'); } } }, t('Save'));
  box.replaceChildren(card(t('Officers'), t('Choose only staff who may see these applicants\' details.'), h('div', { style: 'display:grid;gap:10px;max-width:560px' }, ...s.map(([l, el]) => h('label', { class: 'field' }, h('span', { text: t(l) }), el)), h('div', {}, btn))));
}

/* ---------------------------------------------------------------- the forms received -- */
async function intakes(root) {
  const qs = new URLSearchParams((location.hash.split('?')[1]) || '');
  const box = h('div', {}, sk.rows(6));
  root.append(h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('h1', { class: 'display', text: t('Forms received') }),
    h('p', { text: t('Membership registrations and leadership applications from the Google Forms of the Facebook ads and the video campaigns. Onboard each person into WDOS: she is emailed at once with her position or membership and her place. A serving leader is never replaced.') }))), tabs('forms'), box);
  let d; try { d = await api('/hq/intakes?' + qs.toString()); } catch (e) { box.replaceChildren(empty('x', t('The forms did not load'), t(e.message))); return; }
  const set = (k, v) => { if (v) qs.set(k, v); else qs.delete(k); go('#/hq/intakes' + (qs.toString() ? '?' + qs : '')); };
  const mk = (k, opts, label) => h('select', { class: 'input', style: 'width:auto', 'aria-label': t(label), onchange: (e) => set(k, e.target.value) }, opts.map(([v, l]) => h('option', { value: v, text: t(l), selected: (qs.get(k) || '') === v })));
  const steps = Object.assign({}, d.steps.membership, d.steps.eoi);
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Name, reference, email or place'), value: qs.get('q') || '', style: 'max-width:240px', onchange: (e) => set('q', e.target.value.trim()) });
  const bar = h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px' },
    mk('kind', [['', 'Every form'], ['membership', 'Membership'], ['eoi', 'Leadership interest (all)'], ['eoi_africa', 'African leadership'], ['eoi_diaspora', 'Diaspora leadership']], 'Form'),
    mk('network', [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']], 'Network'),
    mk('status', [['', 'Every stage'], ...Object.entries(steps)], 'Stage'),
    mk('campaign', [['', 'Every campaign'], ...d.campaigns.map((c) => [String(c.id), c.title])], 'Campaign'),
    mk('open', [['', 'Open and closed'], ['1', 'Open only']], 'Open'), mk('overdue', [['', 'Any age'], ['1', 'Waiting more than 3 days']], 'Waiting'), mk('place', [['', 'Placed or not'], ['1', 'Needs placing'], ['late', 'Placement overdue (7 days)']], 'Placement'), q,
    h('a', { class: 'btn btn--quiet btn--s', href: '/api/hq/intakes.csv?' + qs.toString() }, icon('download', 15), ' ', t('Download (spreadsheet)')));
  const s = d.summary;
  /* v109.128: the four Google Forms of the Facebook ads */
  const gfPick = h('select', { class: 'input', style: 'width:auto' }, [['', 'Which Google Form?'], ['WGMN_LEAD', 'WGMN Leadership: Lead Where You Live'], ['WGMN_MEMBER', 'WGMN Membership: No Woman Is Left Out'], ['WNNN_LEAD', 'WNNN Leadership: Your Leadership Starts Here'], ['WNNN_MEMBER', 'WNNN Membership: Becoming More, Becoming Ready']].map(([v, l]) => h('option', { value: v, text: t(l) })));
  const gfFile = h('input', { type: 'file', accept: '.csv,text/csv', class: 'input' }); const gfNext = h('select', { class: 'input', style: 'width:auto' }, [['onboard', 'Onboard each new person into WDOS now and email her welcome (position and place)'], ['invite', 'Email each new person her WDOS sign-up link (her details filled in)'], ['none', 'Only import; HQ onboards later']].map(([v, l]) => h('option', { value: v, text: t(l) }))); const gfTest = h('input', { type: 'checkbox' });
  const gfOut = h('div', { role: 'status' });
  const gfBtn = h('button', { class: 'btn', type: 'button', onclick: async () => {
    if (!gfPick.value || !gfFile.files[0]) { toast(t('Choose the form and the CSV file.'), '', 'info'); return; }
    gfBtn.disabled = true; gfOut.textContent = t('Importing…');
    try { const csv = await gfFile.files[0].text(); const r = await api('/hq/intakes/import', { form: gfPick.value, csv, invite: gfNext.value === 'invite', onboard: gfNext.value === 'onboard', test: gfTest.checked });
      gfOut.replaceChildren(h('p', { style: 'margin:0', text: tf('{1} new, {2} updated, {3} already in WDOS, {4} skipped, {5} sign-up links sent.', r.added, r.updated, r.existing_members, r.skipped, r.invited) }),
        r.onboarded ? h('p', { style: 'margin:4px 0 0;font-weight:650', text: tf('{1} onboarded into WDOS and emailed: {2} appointed to a seat, {3} for HQ to place (seat held or details missing).', r.onboarded, r.appointed, r.hq_places) }) : null,
        r.problems.length ? h('ul', { style: 'margin:6px 0 0' }, r.problems.slice(0, 50).map((p) => h('li', { text: tf('Row {1}: {2}', p.line, p.issue) }))) : null,
        h('button', { class: 'btn btn--quiet btn--s', type: 'button', style: 'margin-top:8px', onclick: () => go('#/hq/intakes') }, t('Show the list')));
    } catch (e) { gfOut.replaceChildren(h('p', { class: 'err', text: t(e.message) })); }
    gfBtn.disabled = false;
  } }, icon('up', 16), ' ', t('Import'));
  const importCard = h('details', { class: 'panel', style: 'margin-bottom:12px' }, h('summary', { style: 'cursor:pointer;font-weight:650', text: t('Import Google Form responses (Facebook ads)') }),
    h('p', { class: 'muted', style: 'font-size:13.5px', text: t('In the response spreadsheet, open the tab of one form, then File > Download > Comma-separated values. Choose that form here and upload the file. Importing the same file again only updates people; nobody is counted twice.') }),
    h('div', { style: 'display:grid;gap:10px' }, gfPick, gfFile, h('label', { class: 'field' }, h('span', { text: t('Then') }), gfNext),
      h('small', { class: 'muted', text: t('Onboarding never replaces a serving leader: if her seat is held, she joins as a member and waits for HQ to place her.') }),
      h('label', { style: 'display:flex;gap:8px;align-items:center' }, gfTest, t('Test import (marked as tests, deleted after 30 days)')), h('div', {}, gfBtn), gfOut));
  const sendAll = h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { sendAll.disabled = true; try { const r = await api('/hq/intakes/invite-all?' + qs.toString(), {}); toast(tf('{1} sign-up links sent', r.sent), r.failed ? tf('{1} could not be sent', r.failed) : '', 'ok'); go('#/hq/intakes' + (qs.toString() ? '?' + qs : '')); } catch (e) { toast(t(e.message), '', 'bad'); sendAll.disabled = false; } } }, icon('send', 15), ' ', t('Send the sign-up link to everyone listed who has not had it'));
  let armed = false;
  const onAll = s.to_onboard ? h('button', { class: 'btn btn--s', type: 'button', onclick: async () => {
    if (!armed) { armed = true; onAll.textContent = tf('Click again to onboard {1} people', s.to_onboard); setTimeout(() => { armed = false; onAll.replaceChildren(icon('users', 15), ' ', tf('Onboard everyone listed into WDOS ({1})', s.to_onboard)); }, 6000); return; }
    onAll.disabled = true; onAll.textContent = t('Onboarding…');
    try { const r = await api('/hq/intakes/onboard-all?' + qs.toString(), { expect: s.to_onboard });
      toast(tf('{1} onboarded and emailed', r.onboarded), tf('{1} appointed, {2} for HQ to place, {3} not done', r.appointed, r.hq_places, r.not_done), 'ok'); go('#/hq/intakes' + (qs.toString() ? '?' + qs : ''));
    } catch (e) { toast(t(e.message), '', 'bad'); onAll.disabled = false; }
  } }, icon('users', 15), ' ', tf('Onboard everyone listed into WDOS ({1})', s.to_onboard)) : null;
  bar.append(sendAll); if (onAll) bar.append(onAll);
  const tiles = h('div', { style: 'display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;margin-bottom:12px' }, tile(t('Forms'), fmt(s.total)), tile(t('Open'), fmt(s.open)), tile(t('Waiting more than 3 days'), fmt(s.overdue)), tile(t('Needs placing'), fmt(s.to_place || 0)), tile(t('Placement overdue (7 days)'), fmt(s.place_late || 0)));
  if (!d.items.length) { box.replaceChildren(importCard, tiles, bar, empty('tasks', t('No form here yet'), t('Forms appear here as soon as people send them from a campaign page.'))); return; }
  const staff = Object.fromEntries(d.staff.map((p) => [p.id, p.name]));
  box.replaceChildren(importCard, tiles, bar, h('div', { class: 'tablewrap' }, h('table', { class: 'table' },
    h('thead', {}, h('tr', {}, [t('Reference'), t('Name'), t('Form'), t('Network'), t('Country'), t('Place'), t('Channel'), t('Stage'), t('Assigned to'), t('Sent')].map((x) => h('th', { text: x })))),
    h('tbody', {}, d.items.map((r) => h('tr', { style: 'cursor:pointer', onclick: () => go('#/hq/intakes/' + r.id) },
      h('td', {}, h('a', { href: '#/hq/intakes/' + r.id, text: r.ref }), r.test ? h('span', { class: 'tag', style: 'margin-inline-start:6px', text: t('Test') }) : null),
      h('td', { text: r.name }), h('td', { text: t(r.kind === 'membership' ? 'Membership' : r.kind === 'eoi_africa' ? 'African leadership' : 'Diaspora leadership') }), h('td', { text: r.network }), h('td', { text: r.country }), h('td', { text: [r.region, r.district].filter(Boolean).join(', ') }),
      h('td', { text: t(r.channel_label) }), h('td', {}, h('span', { class: 'tag' + (r.overdue ? '' : ' tag--wnnn'), style: r.overdue ? 'background:#fde7c0' : '', text: t(r.status_label) })), h('td', { text: r.assigned_to ? staff[r.assigned_to] || '' : '' }), h('td', { text: when(r.created_at) })))))));
}
async function intakeOne(root, id) {
  const box = h('div', {}, sk.rows(6)); root.append(h('p', {}, h('a', { href: '#/hq/intakes', text: '← ' + t('All forms') })), box);
  let r; try { r = await api('/hq/intakes/' + id); } catch (e) { box.replaceChildren(empty('x', t('This form did not load'), t(e.message))); return; }
  const row = (k, v) => (v ? h('div', { style: 'display:grid;grid-template-columns:200px 1fr;gap:10px;padding:6px 0;border-bottom:1px solid var(--line)' }, h('small', { class: 'muted', text: t(k) }), h('span', { style: 'white-space:pre-wrap', text: v })) : null);
  const status = h('select', { class: 'input' }, Object.entries(r.steps).map(([v, l]) => h('option', { value: v, text: t(l), selected: v === r.status })));
  const assign = h('select', { class: 'input' }, h('option', { value: '0', text: t('Nobody') }), r.staff.map((p) => h('option', { value: String(p.id), text: p.name, selected: r.assigned_to === p.id })));
  const note = h('textarea', { class: 'input', rows: 2, maxlength: 600, placeholder: t('What was done or why (kept with the record; required to decline, withdraw or mark not eligible)') });
  const save = h('button', { class: 'btn', type: 'button', onclick: async () => { save.disabled = true; try { await api('/hq/intakes/' + id, { status: status.value, note: note.value, assigned_to: Number(assign.value) }); toast(t('Saved'), '', 'ok'); go('#/hq/intakes/' + id); } catch (e) { toast(t(e.message), '', 'bad'); save.disabled = false; } } }, icon('check', 16), ' ', t('Save'));
  const invite = !r.user_id && r.email ? h('button', { class: 'btn btn--quiet', type: 'button', onclick: async () => { invite.disabled = true; try { await api(`/hq/intakes/${id}/invite`, {}); toast(t('Sign-up link sent by email'), '', 'ok'); go('#/hq/intakes/' + id); } catch (e) { toast(t(e.message), '', 'bad'); invite.disabled = false; } } }, icon('send', 16), ' ', t('Email her the sign-up link')) : null;
  const obOut = h('div', { role: 'status' });
  const onboard = !r.user_id && !['declined', 'withdrawn', 'not_eligible', 'duplicate'].includes(r.status) ? h('button', { class: 'btn', type: 'button', onclick: async () => { onboard.disabled = true;
    try { const o = await api(`/hq/intakes/${id}/onboard`, {});
      if (!o.ok) { obOut.replaceChildren(h('p', { class: 'err', text: t(o.issue || 'Not onboarded') })); onboard.disabled = false; return; }
      toast(o.seat ? tf('Onboarded and appointed: {1}', o.seat) : t('Onboarded into WDOS'), o.emailed ? t('Her welcome email is on its way.') : '', 'ok'); go('#/hq/intakes/' + id);
    } catch (e) { toast(t(e.message), '', 'bad'); onboard.disabled = false; } } }, icon('users', 16), ' ', t('Onboard to WDOS')) : null;
  const canDel = r.test || (app.user && app.user.role === 'super_admin');
  box.replaceChildren(
    h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('div', { style: 'display:flex;gap:6px;flex-wrap:wrap' }, h('span', { class: 'tag', text: t(r.kind_label) }), h('span', { class: 'tag tag--wnnn', text: t(r.status_label) }), r.test ? h('span', { class: 'tag', text: t('Test') }) : null, r.overdue ? h('span', { class: 'tag', style: 'background:#fde7c0', text: t('Waiting more than 3 days') }) : null),
      h('h1', { class: 'display', style: 'margin-top:6px', text: r.name }), h('p', { text: [r.ref, r.network, r.country].filter(Boolean).join(' · ') }))),
    h('div', { class: 'row row--2' },
      card(t('What she sent'), r.submissions > 1 ? tf('Sent {1} times; the latest details are shown.', r.submissions) : '', h('div', {},
        row('Network (by her age group)', r.network + (r.network_choice && r.network_choice !== r.network && r.network_choice !== 'unsure' ? ' · ' + tf('she chose {1}', r.network_choice) : '')), row('Age group', r.age_group),
        row('Contact by', t({ email: 'Email', phone: 'Phone call', whatsapp: 'WhatsApp' }[r.contact_method] || r.contact_method)), row('Email', r.email), row('Phone', r.phone),
        row('Country', r.country), row('State, region or city', r.region), row('District', r.district), row('Community', r.community), row('Language', r.lang),
        row('Chapter', r.chapter_status ? t({ yes: 'Already in a chapter', no: 'Wants a chapter', unsure: 'Not sure' }[r.chapter_status]) + (r.chapter_name ? ': ' + r.chapter_name : '') : ''),
        row('Area of interest', t(r.interest_label)), row('Why she wishes to serve', r.motivation), row('Time and support', r.capacity), row('Languages', r.languages),
        row('Date of birth', r.dob), row('Google Form', r.form_key), row('How she heard', r.heard), row('Referred by', r.referred_by),
        ...Object.entries(r.extra || {}).map(([k, v]) => row(k, String(v))),
        row('Came from', t(r.channel_label)), row('Privacy notice accepted', r.notice_version), row('Sent', when(r.created_at)),
        r.user_id ? h('p', {}, h('a', { href: '#/members/' + r.user_id, text: t('Open her WDOS profile') })) : null)),
      card(t('Next stage'), t('Move it on, assign it, and write what was done. Each change is kept with its time and who made it.'), h('div', { style: 'display:grid;gap:10px' },
        h('label', { class: 'field' }, h('span', { text: t('Stage') }), status), h('label', { class: 'field' }, h('span', { text: t('Assigned to') }), assign), note,
        h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, save, onboard, invite), obOut,
        onboard ? h('small', { class: 'muted', text: t('Onboard makes her WDOS account from these answers, seats a leadership applicant in the position she applied for if nobody holds it, and emails her at once. A serving leader is never replaced.') }) : null,
        r.kind !== 'membership' ? h('small', { class: 'muted', text: t('Approval is for HQ staff who manage the leadership structure. An approved candidate is appointed to her seat from the Leadership structure, which starts her appointment letter and induction.') }) : h('small', { class: 'muted', text: t('Registered means she created her WDOS account; WDOS then verifies and places her in a chapter or a pool by itself.') })))),
    r.needs_place ? placeCard(r) : (r.seat ? card(t('Her seat'), '', h('p', { style: 'margin:0;font-weight:650', text: r.seat })) : null),
    card(t('History'), '', h('ol', { style: 'margin:0;padding-inline-start:20px;display:grid;gap:6px' }, r.log.map((x) => h('li', {}, h('b', { text: t(x.label) }), ' · ', h('small', { class: 'muted', text: when(x.at) + ' · ' + x.by }), x.note ? h('div', { text: x.note }) : null)))),
    canDel ? card(t('Delete'), t(r.test ? 'A test form.' : 'Only when the person asks, or the form is wrong. It cannot be undone.'), delButton('Delete this form', async () => { try { await api(`/hq/intakes/${id}/delete`, {}); toast(t('Form deleted'), '', 'ok'); go('#/hq/intakes'); } catch (e) { toast(t(e.message), '', 'bad'); } })) : null);
}

/* v109.131: the placement protocol. Vacant seats only, in the agreed order; the server checks again when HQ offers one. */
function placeCard(r) {
  const LV = [['', 'The level she applied for'], ['country', 'Country'], ['state', 'State or region'], ['lga', 'LGA, district or city'], ['community', 'Ward or community'], ['chapter', 'Chapter']];
  const level = h('select', { class: 'input', style: 'width:auto' }, LV.map(([v, l]) => h('option', { value: v, text: t(l) })));
  const list = h('div', { style: 'display:grid;gap:10px' }, h('p', { class: 'muted', text: t('Loading the vacant seats…') }));
  const load = async () => {
    list.replaceChildren(h('p', { class: 'muted', text: t('Loading the vacant seats…') }));
    let d; try { d = await api(`/hq/placement/${r.user_id}` + (level.value ? '?level=' + level.value : '')); } catch (e) { list.replaceChildren(h('p', { class: 'err', text: t(e.message) })); return; }
    if (!d.ok) { list.replaceChildren(h('p', { class: 'err', text: t(d.issue || 'Not available') })); return; }
    const groups = {}; (d.options || []).forEach((o) => { (groups[o.group] = groups[o.group] || { label: o.group_label, items: [] }).items.push(o); });
    const out = [];
    if (d.waiting_for) out.push(h('p', { style: 'margin:0' }, t('She is on the waiting list for'), ' ', h('b', { text: d.waiting_for }), '. ', t('WDOS appoints her to it by itself when it becomes free.')));
    [1, 2, 3, 4].forEach((g) => { const G = groups[g]; if (!G) return;
      out.push(h('h4', { style: 'margin:6px 0 0', text: g + '. ' + t(G.label) }));
      G.items.forEach((o) => { const b = h('button', { class: 'btn btn--s', type: 'button', onclick: async () => {
        b.disabled = true; b.textContent = t('Offering…');
        try { const x = await api(`/hq/placement/${r.user_id}`, { key: o.key, level: level.value || d.level }); toast(tf('Offered: {1}', x.title), t('She has been emailed and accepts or declines through her Agreement.'), 'ok'); go('#/hq/intakes/' + r.id); }
        catch (e) { toast(t(e.message), '', 'bad'); load(); } } }, t('Offer this seat'));
        out.push(h('div', { style: 'display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:8px 10px;border:1px solid var(--line,#eadfe5);border-radius:10px' },
          h('div', {}, h('div', { style: 'font-weight:650', text: o.title }), h('small', { class: 'muted', text: t(o.note) })), b)); });
    });
    if (!(d.options || []).length) out.push(h('p', { class: 'muted', text: t('No vacant seat to offer at this level. Try another level, or leave her on the waiting list.') }));
    (d.notes || []).forEach((n) => out.push(h('small', { class: 'muted', text: t(n) })));
    list.replaceChildren(...out);
  };
  level.addEventListener('change', load); load();
  return card(t('Place her (placement protocol)'), t('Place her within 7 days. Offer one seat, in this order: same level nearby, one level below in her own area, Administrative Secretary, her chapter. Only vacant seats are listed; a serving leader is never moved. If she declines, she returns to the waiting list.'),
    h('div', { style: 'display:grid;gap:10px' }, h('label', { class: 'field' }, h('span', { text: t('Place her at') }), level), list));
}
