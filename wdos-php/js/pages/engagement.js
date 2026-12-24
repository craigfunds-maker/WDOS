/* v109.124: Engagement reports (#/hq/engagement). For everything HQ sends to the networks (announcements, with their video, polls
 * and form; the minutes of WDOS Live meetings): who it reached, who opened the email, saw it in WDOS, watched the video and how far,
 * answered the poll, filled the form, confirmed it, and the reminders WDOS sent. Downloads as PDF and spreadsheet. */
import { h, icon, t, tf, fmt, toast, empty, sk, card, LANG_NAMES } from '../ui.js';
import { api } from '../api.js';

const pct = (a, b) => (b ? Math.round(100 * a / b) : 0) + '%';
const when = (s) => (s ? new Date(s.replace(' ', 'T') + 'Z').toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '');
const KIND = { announcement: 'Announcement', minutes: 'Meeting minutes' };
function tile(label, value, note) { return h('div', { class: 'panel', style: 'padding:12px 14px;border-left:4px solid var(--brand,#D4006A)' }, h('small', { class: 'muted', text: label }), h('div', { style: 'font-size:26px;font-weight:750;line-height:1.2', text: value }), note ? h('small', { class: 'muted', text: note }) : null); }
function barRow(label, n, of, colour = 'var(--brand,#D4006A)') {
  const p = of ? Math.round(100 * n / of) : 0;
  return h('div', { style: 'display:grid;grid-template-columns:minmax(140px,220px) 1fr 90px;gap:10px;align-items:center' }, h('span', { text: label }),
    h('div', { style: 'height:12px;border-radius:6px;background:var(--sunken,#eee);overflow:hidden' }, h('i', { style: `display:block;height:100%;width:${p}%;background:${colour}` })), h('b', { style: 'text-align:right', text: `${fmt(n)} (${p}%)` }));
}

export async function render(root, params) {
  if (params.kind && params.id) return detail(root, params.kind, params.id);
  const box = h('div', {}, sk.rows(5));
  root.append(h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('h1', { class: 'display', text: t('Engagement reports') }),
    h('p', { text: t('Everything WODDI HQ sends to the networks, and what the people it reached did with it. Open one for the full report, the list of people and the downloads.') }))), box);
  let r; try { r = await api('/hq/engagement'); } catch (e) { box.replaceChildren(empty('x', t('The reports did not load'), e.message)); return; }
  if (!r.items.length) { box.replaceChildren(empty('chart', t('Nothing sent yet'), t('Send an announcement from Announcements. Its report appears here at once.'))); return; }
  box.replaceChildren(h('div', { style: 'display:grid;gap:10px' }, r.items.map((it) => h('a', { class: 'panel', href: `#/hq/engagement/${it.kind}/${it.id}`, style: 'display:grid;gap:8px;text-decoration:none;color:inherit' },
    h('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap' }, h('span', { class: 'tag', text: t(KIND[it.kind] || it.kind) }), h('b', { style: 'flex:1;min-width:200px', text: it.title }), it.demo_only ? h('span', { class: 'tag', text: t('Demo') }) : null, h('small', { class: 'muted', text: when(it.sent_at) })),
    barRow(t({ form: 'Filled in the form', poll: 'Answered the poll', video: 'Watched half the video', seen: 'Opened it' }[it.goal] || 'Done'), it.goal_done, it.recipients, it.goal_done / Math.max(1, it.recipients) < r.policy_below / 100 ? '#e8a400' : 'var(--lime,#7CB518)'),
    h('small', { class: 'muted', text: [tf('Sent to {1}', fmt(it.recipients)), tf('engaged in any way: {1}', pct(it.engaged, it.recipients)), tf('emailed: {1}', fmt(it.emailed)), it.reminded ? tf('reminded: {1}', fmt(it.reminded)) : '', it.smart ? t('automatic follow-up on') : t('automatic follow-up off')].filter(Boolean).join(' · ') })))));
}

async function detail(root, kind, id) {
  const box = h('div', {}, sk.rows(6)); root.append(h('p', {}, h('a', { href: '#/hq/engagement', text: '← ' + t('All engagement reports') })), box);
  let d; try { d = await api(`/hq/engagement/${kind}/${id}`); } catch (e) { box.replaceChildren(empty('x', t('This report did not load'), e.message)); return; }
  const s = d.summary, n = s.recipients, it = d.item;
  const smart = h('input', { type: 'checkbox', checked: it.smart, onchange: async (e) => { try { await api(`/hq/engagement/${kind}/${id}/smart`, { on: e.target.checked }); toast(e.target.checked ? t('Automatic follow-up is on') : t('Automatic follow-up is off'), '', 'ok'); } catch (x) { toast(t(x.message), '', 'bad'); e.target.checked = !e.target.checked; } } });
  const waitSel = h('select', { class: 'input', style: 'width:auto', 'aria-label': t('First reminder after'), onchange: async (e) => { try { await api(`/hq/engagement/${kind}/${id}/smart`, { on: smart.checked, after_h: Number(e.target.value) }); toast(t('Saved'), '', 'ok'); } catch (x) { toast(t(x.message), '', 'bad'); } } },
    [[24, '1 day'], [48, '2 days'], [72, '3 days (72 hours)'], [96, '4 days']].map(([v, l]) => h('option', { value: String(v), text: t(l), selected: v === (it.first_after_h || 48) })));      // v109.127
  let armed = false; const remind = h('button', { class: 'btn btn--quiet', type: 'button', onclick: async () => {
    if (!armed) { armed = true; remind.textContent = tf('Tap again to remind the {1} who have not done it', fmt(n - s.goal)); setTimeout(() => { armed = false; remind.textContent = t('Remind those who have not done it'); }, 5000); return; }
    remind.disabled = true; try { const r = await api(`/hq/engagement/${kind}/${id}/remind`, {}); toast(tf('Reminded: {1}', fmt(r.reminded)), r.reminded ? t('In the app, by phone notification, and by email to those who had not opened the email.') : t('Nobody was due a reminder (each person gets at most one a day and three in all).'), 'ok'); } catch (x) { toast(t(x.message), '', 'bad'); }
    remind.disabled = false; armed = false; remind.textContent = t('Remind those who have not done it'); } }, icon('bell', 16), ' ', t('Remind those who have not done it'));
  const head = h('section', { class: 'hero' }, h('div', { class: 'grow' }, h('span', { class: 'tag', text: t(KIND[kind] || kind) }), h('h1', { class: 'display', style: 'margin-top:6px', text: it.title }),
    h('p', { text: tf('Sent {1}. What counts as done: {2}.', when(it.sent_at), t(it.goal_label).toLowerCase()) + (it.demo_only ? ' ' + t('This went only to WDOS demo accounts.') : ' ' + t('WDOS demo accounts are left out of every figure.')) }),
    h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
      h('a', { class: 'btn', href: `/api/hq/engagement/${kind}/${id}/report.pdf` }, icon('download', 16), ' ', t('Download the report (PDF)')),
      h('a', { class: 'btn btn--quiet', href: `/api/hq/engagement/${kind}/${id}/people.csv` }, icon('download', 16), ' ', t('People (spreadsheet)')),
      d.form ? h('a', { class: 'btn btn--quiet', href: `/api/hq/engagement/announcement/${id}/form.csv` }, icon('download', 16), ' ', t('Form answers (spreadsheet)')) : null,
      h('a', { class: 'btn btn--quiet', href: it.url }, icon('eye', 16), ' ', t('Open what was sent')), remind),
    it.hq_followup ? h('p', { class: 'note', style: 'margin-top:10px' }, icon('bell', 15), ' ', it.hq_followup.done
      ? tf('Scheduled follow-up done: {1} reminded.', fmt(it.hq_followup.sent || 0))
      : tf('Follow-up scheduled for {1} to everyone who has not seen it (in the app, by notification and by email, by day where each person lives). {2} reminded so far.', when(it.hq_followup.at), fmt(it.hq_followup.sent || 0))) : null,
    h('label', { style: 'display:flex;gap:10px;align-items:flex-start;margin-top:10px;cursor:pointer' }, smart, h('span', {}, h('b', { text: t('Follow up gently if too few respond') }),
      h('small', { class: 'muted', style: 'display:block', text: t('One reminder to those who have not done it, after the wait you choose; three days later a second only while fewer than 60% have. Never at night where she lives, never more than 3 reminders a week.') }),
      h('span', { style: 'display:flex;gap:6px;align-items:center;margin-top:6px;font-size:13.5px' }, t('First reminder after'), waitSel)))));
  const tiles = h('div', { style: 'display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px;margin-top:16px' },
    tile(t('Sent to'), fmt(n), tf('{1} read a language other than English', fmt(s.other_langs))), tile(t(it.goal_label), pct(s.goal, n), tf('{1} of {2}', fmt(s.goal), fmt(n))),
    tile(t('Engaged in any way'), pct(s.engaged, n), tf('{1} not reached yet', fmt(s.not_reached))), tile(t('Emailed'), fmt(s.emailed), tf('opened: {1} · pressed the button: {2}', fmt(s.email_opened), fmt(s.email_clicked))),
    tile(t('Seen in WDOS'), fmt(s.seen)), tile(t('Reminded'), fmt(s.reminded)));
  const funnel = h('div', { style: 'display:grid;gap:8px' }, barRow(t('Emailed'), s.emailed, n, '#9b8fc4'), barRow(t('Opened the email'), s.email_opened, n, '#9b8fc4'), barRow(t('Seen in WDOS'), s.seen, n),
    d.video ? barRow(t('Started the video'), s.video_started, n) : null, d.video ? barRow(t('Watched half'), s.video_half, n) : null, d.video ? barRow(t('Watched to the end'), s.video_end, n) : null, d.video ? barRow(t('Read the words instead'), s.transcript, n, '#9b8fc4') : null,
    d.polls.length ? barRow(t('Answered the poll'), s.voted, n, 'var(--lime,#7CB518)') : null, d.form ? barRow(t('Filled in the form'), s.form, n, 'var(--lime,#7CB518)') : null, kind === 'announcement' ? barRow(t('Pressed I have read this'), s.confirmed, n, 'var(--lime,#7CB518)') : null);
  const byTable = (rows, label) => h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, h('th', { text: label }), h('th', { text: t('Sent to') }), h('th', { text: t('Engaged') }), h('th', { text: t('Done') }))),
    h('tbody', {}, rows.map((r) => h('tr', {}, h('td', { text: r.name }), h('td', { text: fmt(r.recipients) }), h('td', { text: `${fmt(r.engaged)} (${pct(r.engaged, r.recipients)})` }), h('td', { text: `${fmt(r.goal)} (${pct(r.goal, r.recipients)})` }))))));
  const pollCards = d.polls.map((p) => h('div', { style: 'display:grid;gap:6px' }, h('b', { text: p.question }), ...p.options.map((o, i) => barRow(o, p.counts[i] || 0, Math.max(1, p.voters))), h('small', { class: 'muted', text: tf('{1} answered', fmt(p.voters)) })));
  const formCard = d.form ? h('div', { style: 'display:grid;gap:12px' }, h('p', { text: tf('{1} responses. Download them for every written answer.', fmt(d.form.responses)) }),
    ...d.form.questions.map((q) => h('div', { style: 'display:grid;gap:6px' }, h('b', { text: q.label }), q.counts ? q.options.map((o, i) => barRow(t(o), q.counts[i] || 0, Math.max(1, q.answered), 'var(--lime,#7CB518)')) : h('small', { class: 'muted', text: q.type === 'rows' ? tf('{1} answered · {2} rows listed · {3} said none', fmt(q.answered), fmt(q.rows || 0), fmt(q.none || 0)) : tf('{1} answered', fmt(q.answered)) })))) : null;
  // the people, with filters
  const filt = h('select', { class: 'input', style: 'width:auto' }, [['all', 'Everyone'], ['not_done', 'Not done yet'], ['exception', 'Needs HQ attention'], ['not_reached', 'Not reached at all'], ['done', 'Done'], ['other', 'Read another language'], ['reminded', 'Reminded']].map(([v, l]) => h('option', { value: v, text: l })));
  const q = h('input', { class: 'input', type: 'search', placeholder: t('Search a name or country'), style: 'max-width:260px' });
  const tbody = h('tbody'); const count = h('small', { class: 'muted' });
  const yes = (v) => (v ? '✓' : '');
  const paint = () => {
    const f = filt.value, s2 = q.value.trim().toLowerCase();
    const rows = d.people.filter((p) => (f === 'all' || (f === 'not_done' && !p.done) || (f === 'exception' && p.exception) || (f === 'not_reached' && !p.engaged) || (f === 'done' && p.done) || (f === 'other' && p.other_langs) || (f === 'reminded' && p.reminders > 0))
      && (!s2 || (p.name + ' ' + p.country + ' ' + p.group).toLowerCase().includes(s2)));
    count.textContent = tf('{1} people', fmt(rows.length));
    tbody.replaceChildren(...rows.slice(0, 1500).map((p) => h('tr', {}, h('td', {}, h('b', { text: p.name }), p.title ? h('small', { class: 'muted', style: 'display:block', text: p.title }) : null),
      h('td', { text: p.group }), h('td', { text: t(p.level || '') }), h('td', { text: p.country }), h('td', { text: p.langs.map((l) => LANG_NAMES[l] || l).join(', ') }),
      h('td', { text: p.email_opened ? t('opened') : (['queued', 'sent'].includes(p.email) ? t('sent') : t({ no_email: 'no email', no_credits: 'no credits left', mail_off: 'email off', not_sent: 'not sent' }[p.email] || '')) }),
      h('td', { text: p.seen ? when(p.seen) : '' }), d.video ? h('td', { text: p.video ? p.video + '%' : (p.video_started ? t('started') : '') }) : null,
      d.polls.length ? h('td', { text: yes(p.voted) }) : null, d.form ? h('td', { text: yes(p.form) }) : null, kind === 'announcement' ? h('td', { text: yes(p.confirmed) }) : null,
      h('td', { text: p.reminders ? String(p.reminders) : '' }), h('td', {}, h('span', { class: 'tag ' + (p.done ? 'tag--wnnn' : ''), text: p.done ? t('Done') : (p.engaged ? t('Partly') : t('Not yet')) })))));
  };
  filt.addEventListener('change', paint); q.addEventListener('input', paint); paint();
  const people = h('div', {}, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:10px' }, filt, q, count),
    h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, ...[t('Name'), t('Group'), t('Level'), t('Country'), t('Reads'), t('Email'), t('Seen'), d.video ? t('Video') : null, d.polls.length ? t('Poll') : null, d.form ? t('Form') : null, kind === 'announcement' ? t('Confirmed') : null, t('Reminders'), t('Status')].filter(Boolean).map((x) => h('th', { text: x })))), tbody)));
  box.replaceChildren(head, tiles, h('div', { class: 'row row--2', style: 'margin-top:16px' }, card(t('How far it went'), t('Out of everyone it was sent to'), funnel),
    card(t('By group'), '', byTable(d.by.group, t('Group')))),
    h('div', { class: 'row row--2' }, card(t('By network'), t('Responded and not yet, per network'), byTable(d.by.network || [], t('Network'))), card(t('By leadership level'), '', byTable((d.by.level || []).map((r) => ({ ...r, name: t(r.name) })), t('Level')))),
    (d.exceptions || []).length ? card(tf('Needs HQ attention ({1})', fmt(d.exceptions.length)), t('Answers the form marks for follow-up: a leader who needs support or whose circumstances changed, support requests and introductions. Ayo assigns the follow-up.'),
      h('div', { class: 'tablewrap' }, h('table', { class: 'table' }, h('thead', {}, h('tr', {}, [t('Name'), t('Network'), t('Country'), t('Level'), t('What she said')].map((x) => h('th', { text: x })))),
        h('tbody', {}, d.exceptions.map((x) => h('tr', {}, h('td', { text: x.name }), h('td', { text: x.network }), h('td', { text: x.country }), h('td', { text: t(x.level) }),
          h('td', {}, x.reasons.map((r) => h('div', { style: 'margin-bottom:6px' }, h('small', { class: 'muted', style: 'display:block', text: r.question }), h('span', { text: r.answer })))))))))) : null,
    h('div', { class: 'row row--2' }, card(t('By country'), '', byTable(d.by.country.slice(0, 40), t('Country'))), card(t('By the languages they read'), t('Each person reads the language she chose in WDOS and those of her country'), byTable(d.by.lang, t('Languages')))),
    pollCards.length ? card(t('Poll results'), '', h('div', { style: 'display:grid;gap:16px' }, pollCards)) : null, formCard ? card(t('Form: ') + d.form.title, '', formCard) : null,
    d.reminders.length ? card(t('Reminders WDOS sent'), '', h('ul', {}, d.reminders.map((r) => h('li', { text: tf('{1}: {2} people, from {3}', t({ 1: 'First reminder', 2: 'Second reminder (three days later, engagement low)', 3: 'Sent by HQ' }[r.stage] || r.stage), fmt(r.n), when(r.first_at)) })))) : null,
    card(t('Each person'), t('Email opening is counted only where her email service allows it, so the real number may be higher.'), people));
}
