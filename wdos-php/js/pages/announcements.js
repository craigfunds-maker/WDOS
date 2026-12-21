/* Announcements. HQ composes and sends (in-app + push in one step); everyone else reads what was addressed to them. */
import { h, icon, t, tf, card, sk, empty, ago, fmt, toast, netTag, TONES, tonePhoto, LANGS, LANG_NAMES, editForm, delButton } from '../ui.js';
import { api } from '../api.js';
import { app } from '../app.js';
import { annFiles, attachBox, readersPanel } from '../annfiles.js';
import { groupPicker, previewLine, videoBox, pollsBox, formBox, annExtras, GROUPS } from '../annplus.js';      // v109.124

export async function render(root, params) {
  const hq = app.user.is_hq; const leader = !hq && app.user.is_leader && !app.user.he_for_she; const list = h('div', {}, sk.rows(4)); let onlyNews = false;
  const load = async () => {
    let r; try { r = await api(hq ? '/hq/announcements' : '/announcements'); } catch (e) { list.replaceChildren(empty('x', 'Announcements did not load', e.message)); return; }
    if (!r.items.length) { list.replaceChildren(empty('megaphone', 'No announcements yet', hq ? 'Write the first one. It reaches every member it is addressed to, in the app and as a phone notification.' : 'When WODDI HQ writes to your network, it appears here.')); return; }
    const news = r.items.filter((a) => a.kind === 'newsletter'); const shown = onlyNews ? news : r.items;
    const filt = news.length ? h('div', { class: 'tagrow', style: 'margin-bottom:12px' }, h('button', { class: 'btn btn--s ' + (onlyNews ? 'btn--ghost' : ''), type: 'button', onclick: () => { onlyNews = false; load(); } }, 'Everything'), h('button', { class: 'btn btn--s ' + (onlyNews ? '' : 'btn--ghost'), type: 'button', id: 'only-news', onclick: () => { onlyNews = true; load(); } }, 'Newsletters')) : null;
    list.replaceChildren(filt, h('div', { class: 'reveal', style: 'display:grid;gap:14px' }, shown.map((a) => h('article', { class: 'panel', id: 'a' + a.id, style: String(params.id) === String(a.id) ? 'border-color:var(--accent)' : '' },
      a.tone ? h('img', { class: 'annpic', src: tonePhoto(a.tone), alt: '', loading: 'lazy', onerror: (e) => e.target.remove() }) : null,
      h('div', { style: 'display:flex;gap:10px;align-items:center;flex-wrap:wrap' }, h('b', { style: 'font-size:16px;flex:1;min-width:200px', text: a.title }), a.kind === 'newsletter' ? h('span', { class: 'tag tag--wgmn', text: 'Newsletter' }) : null, (a.groups || []).length ? (a.groups || []).map((g) => h('span', { class: 'tag', text: (GROUPS.find((x) => x[0] === g) || [g, g])[1] })) : [a.audience_network !== 'ALL' ? netTag(a.audience_network) : h('span', { class: 'tag', text: 'Both networks' }), a.audience_role === 'leaders' ? h('span', { class: 'tag', text: 'Leaders only' }) : null], a.audience_chapter ? h('span', { class: 'tag', text: 'Your chapter' }) : null, hq && [a.audience_state, a.audience_lga, a.audience_community].some(Boolean) ? h('span', { class: 'tag', text: [a.audience_community, a.audience_lga, a.audience_state].filter(Boolean).join(', ') }) : null, hq && a.audience_lang ? h('span', { class: 'tag', text: LANG_NAMES[a.audience_lang] || a.audience_lang }) : null),
      h('p', { style: 'white-space:pre-wrap;max-width:75ch', text: a.body }),
      annFiles(a, hq, !hq && String(params.id) === String(a.id)),
      annExtras(a, hq),
      h('div', { style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' }, h('small', { class: 'faint', text: [hq && !a.sent_at && a.scheduled_at ? 'Scheduled for ' + new Date(a.scheduled_at.replace(' ', 'T') + 'Z').toLocaleString() : ago(a.created_at), hq && a.author ? 'by ' + a.author : '', hq && a.sent_at ? tf('sent to {1} · acknowledged by {2}', fmt(a.recipients), fmt(a.acks)) : '', hq && a.langs ? 'also in ' + a.langs.split(',').map((l) => LANG_NAMES[l] || l).join(', ') : ''].filter(Boolean).join(' · ') }),
        !hq ? (Number(a.acked) ? h('span', { class: 'tag tag--wnnn', text: 'You confirmed you read this' }) : h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async (e) => { try { await api(`/announcements/${a.id}/ack`, {}); e.target.replaceWith(h('span', { class: 'tag tag--wnnn', text: 'You confirmed you read this' })); } catch (ex) { toast('Not saved', ex.message, 'bad'); } } }, 'I have read this')) : null),
      hq && a.sent_at ? (() => { const slot = h('div'); return h('div', { style: 'display:grid;gap:10px' }, h('div', { class: 'tagrow' },
        h('span', { class: 'tag', text: tf('Seen by {1}', fmt(a.seen || 0)) }), (a.files || []).length ? h('span', { class: 'tag', text: tf('Opened a document: {1}', fmt(a.opened || 0)) }) : null,
        a.tracked ? h('a', { class: 'btn btn--s', href: `#/hq/engagement/announcement/${a.id}` }, icon('chart', 16), ' ', 'Engagement report') : h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async () => { if (slot.firstChild) { slot.replaceChildren(); return; } slot.replaceChildren(await readersPanel(a)); } }, icon('users', 16), ' ', 'Who has seen and read it')), slot); })() : null,
      /* v109.54: HQ changes or deletes an announcement */
      hq ? (() => { const slot = h('div'); const toLocal = (x) => x ? new Date(new Date(x.replace(' ', 'T') + 'Z').getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '';
        return h('div', { style: 'display:grid;gap:10px' }, h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
          h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: () => { if (slot.firstChild) { slot.replaceChildren(); return; }
            slot.replaceChildren(editForm('Change this announcement', [{ k: 'title', label: 'Title', value: a.title, max: 160 }, { k: 'body', label: 'Message', type: 'textarea', value: a.body, rows: 6 },
              ...(!a.sent_at && a.scheduled_at ? [{ k: 'scheduled_at', label: 'Send at (your time)', type: 'datetime-local', value: toLocal(a.scheduled_at) }] : [])],
              async (v) => { await api(`/hq/announcements/${a.id}/edit`, { title: v.title, body: v.body, scheduled_at: v.scheduled_at ? new Date(v.scheduled_at).toISOString() : '' }); toast('Announcement changed', a.langs ? 'The other-language versions were removed because the wording changed.' : '', 'ok'); load(); }, () => slot.replaceChildren())); } }, icon('edit', 16), ' Edit'),
          delButton('Delete', async () => { await api(`/hq/announcements/${a.id}/delete`, { confirm: true }); toast('Announcement deleted', '', 'ok'); load(); })), slot); })() : null))));
    if (params.id) document.getElementById('a' + params.id)?.scrollIntoView({ block: 'center' });
    if (!hq && shown.length) api('/announcements/seen', { ids: shown.slice(0, 40).map((x) => x.id) }).catch(() => {});
  };
  if (hq || leader) {
    const title = h('input', { class: 'input', id: 'an-title', maxlength: 160, required: true });
    const kind = h('select', { class: 'input', id: 'an-kind' }, [['announcement', 'Announcement'], ['newsletter', 'Newsletter issue']].map(([v, l]) => h('option', { value: v, text: l })));
    const body = h('textarea', { class: 'input', id: 'an-body', maxlength: 4000, required: !hq });
    const net = h('select', { class: 'input', id: 'an-net' }, [['ALL', 'Both networks'], ['WGMN', 'WGMN only'], ['WNNN', 'WNNN only']].map(([v, l]) => h('option', { value: v, text: l })));
    const role = h('select', { class: 'input', id: 'an-role' }, [['all', 'Every member'], ['leaders', 'Volunteer leaders only']].map(([v, l]) => h('option', { value: v, text: l })));
    const country = h('select', { class: 'input', id: 'an-country' }, h('option', { value: '', text: 'All countries' }));
    api('/geo/countries').then((r) => country.append(...r.countries.map((c) => h('option', { value: c.code, text: c.name })))).catch(() => {});
    const state = h('input', { class: 'input', id: 'an-state', maxlength: 120, placeholder: 'Any' }), lga = h('input', { class: 'input', id: 'an-lga', maxlength: 120, placeholder: 'Any' }), community = h('input', { class: 'input', id: 'an-com', maxlength: 120, placeholder: 'Any' }), chapter = h('input', { class: 'input', id: 'an-ch', type: 'number', min: 1, placeholder: 'Any' });
    const lang = h('select', { class: 'input', id: 'an-lang' }, h('option', { value: '', text: 'Every language' }), Object.keys(LANGS).map((v) => h('option', { value: v, text: `${LANG_NAMES[v]} (${LANGS[v]})` })));
    const seat = app.user.seat; const scopeNote = leader ? h('p', { class: 'notice', text: app.user.chapter && seat && seat.level === 'chapter' ? 'This goes to the members of your own chapter only.' : tf('This goes to the {1} members in your own area only: {2}.', seat ? seat.network : '', seat ? seat.title : '') }) : null;
    const when = h('input', { class: 'input', id: 'an-when', type: 'datetime-local' }); const tr = {};
    const att = hq ? attachBox() : null;
    /* v109.124: groups, who it reaches and the languages they read, a video, polls and a form */
    const audience = () => ({ groups: grp ? grp.get() : [], network: net.value, role: role.value, country: country.value, state: state.value, lga: lga.value, community: community.value, chapter: Number(chapter.value) || 0, member: Number(one.value) || 0, lang: lang.value });
    const pv = hq ? previewLine() : null; const grp = hq ? groupPicker(() => pv.update(audience())) : null;
    const vbox = hq ? videoBox() : null, pbox = hq ? pollsBox() : null, fbox = hq ? formBox() : null;
    const autoTr = h('input', { type: 'checkbox', checked: true }), smart = h('input', { type: 'checkbox', checked: true });
    const waitH = h('select', { class: 'input', style: 'width:auto;display:inline-block;margin-inline-start:6px', 'aria-label': t('First reminder after') }, [[24, '1 day'], [48, '2 days'], [72, '3 days (72 hours)'], [96, '4 days']].map(([v, l]) => h('option', { value: String(v), text: t(l), selected: v === 48 })));      // v109.127
    const trBox = h('details', { class: 'panel' }, h('summary', { style: 'cursor:pointer;font-weight:650', text: 'Add this message in other languages (optional)' }), h('p', { class: 'muted', style: 'font-size:13.5px', text: 'Each member receives the version in the language she chose. Members whose language is left empty receive the main message.' }),
      hq ? h('div', { style: 'margin-top:8px' }, h('button', { class: 'btn btn--quiet btn--s', type: 'button', onclick: async (e) => {
        const want = ['ar', 'fr', 'pt', 'sw'].filter((l) => !(tr[l].title.value.trim() && tr[l].body.value.trim())); if (!title.value.trim()) { toast('Write the title first', '', 'info'); return; }
        const b = e.currentTarget; b.disabled = true; b.textContent = tf('Translating into {1}…', want.map((l) => LANG_NAMES[l]).join(', '));
        try { const r = await api('/hq/announcements/translate', { title: title.value, body: body.value, langs: want }); for (const [l, v] of Object.entries(r.texts)) { tr[l].title.value = v.title; tr[l].body.value = v.body; }
          toast('Translations ready', r.failed.length ? tf('Not done: {1}. Write them by hand or send without.', r.failed.map((l) => LANG_NAMES[l]).join(', ')) : 'Read them and correct anything before sending.', r.failed.length ? 'info' : 'ok'); }
        catch (x) { toast('Not translated', x.message, 'bad'); }
        b.disabled = false; b.textContent = 'Translate for me (then read and correct)'; } }, icon('globe', 15), ' ', 'Translate for me (then read and correct)')) : null,
      ['ar', 'fr', 'pt', 'sw'].map((l) => { tr[l] = { title: h('input', { class: 'input', maxlength: 160, placeholder: 'Title', lang: l, dir: l === 'ar' ? 'rtl' : 'ltr' }), body: h('textarea', { class: 'input', maxlength: 4000, placeholder: 'Message', rows: 3, lang: l, dir: l === 'ar' ? 'rtl' : 'ltr' }) }; return h('div', { class: 'field', style: 'margin-top:12px' }, h('span', { text: `${LANG_NAMES[l]} (${LANGS[l]})` }), tr[l].title, tr[l].body); }));
    const one = h('input', { class: 'input', id: 'an-one', type: 'number', min: 1, placeholder: 'Any' });
    let tone = '';
    const emailBox = h('input', { type: 'checkbox', checked: true });
    const tones = h('div', { class: 'tones', role: 'group', 'aria-label': 'Picture' });
    const pick = (v) => { tone = v; tones.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.v === v))); };
    tones.append(h('button', { type: 'button', class: 'tone tone--none', 'data-v': '', 'aria-pressed': 'true', onclick: () => pick('') }, 'No picture'),
      ...TONES.map(([v, l]) => h('button', { type: 'button', class: 'tone', 'data-v': v, 'aria-pressed': 'false', onclick: () => pick(v) }, h('img', { src: tonePhoto(v), alt: '', loading: 'lazy', onerror: (e) => { e.target.style.visibility = 'hidden'; } }), h('span', { text: l }))));
    const status = h('p', { class: 'okmsg', role: 'status' }); const btn = h('button', { class: 'btn', type: 'submit' }, icon('send', 17), 'Send announcement');
    const form = h('form', { style: 'display:grid;gap:14px' },
      hq ? h('label', { class: 'field', for: 'an-kind' }, h('span', { text: 'What is this?' }), kind, h('small', { text: 'A newsletter issue is sent the same way and is kept under the Newsletters filter for members to read again.' })) : null,
      h('label', { class: 'field', for: 'an-title' }, h('span', { text: 'Title' }), title), h('label', { class: 'field', for: 'an-body' }, h('span', { text: 'Message' }), body),
      grp ? grp.node : null,
      leader ? scopeNote : h('div', { class: 'grid2 grid3' }, h('label', { class: 'field', for: 'an-net' }, h('span', { text: 'Network' }), net), h('label', { class: 'field', for: 'an-role' }, h('span', { text: 'Who' }), role), h('label', { class: 'field', for: 'an-country' }, h('span', { text: 'Country' }), country),
        h('label', { class: 'field', for: 'an-state' }, h('span', { text: 'State or region' }), state), h('label', { class: 'field', for: 'an-lga' }, h('span', { text: 'LGA, district or city' }), lga), h('label', { class: 'field', for: 'an-com' }, h('span', { text: 'Community or cluster' }), community),
        h('label', { class: 'field', for: 'an-ch' }, h('span', { text: 'Chapter number' }), chapter, h('small', { text: 'The last part of the chapter code.' })), h('label', { class: 'field', for: 'an-lang' }, h('span', { text: 'Preferred language' }), lang), h('label', { class: 'field', for: 'an-one' }, h('span', { text: 'One member only' }), one, h('small', { text: 'The number at the end of the member\'s page address. Leave empty for a group.' }))),
      pv ? pv.node : null,
      vbox ? vbox.node : null, pbox ? pbox.node : null, fbox ? fbox.node : null,
      trBox, att ? att.node : null, hq ? h('label', { class: 'field', for: 'an-when' }, h('span', { text: 'Send later (optional)' }), when, h('small', { text: 'Leave empty to send now. A scheduled message goes out by itself at that time.' })) : null,
      h('div', { class: 'field' }, h('span', { text: 'Picture (optional)' }), tones),
      h('label', { style: 'display:flex;gap:10px;align-items:flex-start;cursor:pointer' }, emailBox, h('span', {}, h('b', { text: 'Also send it by email' }), h('small', { class: 'faint', style: 'display:block', text: 'Everyone also gets it by email in her language. Each email uses one of the monthly email credits, so keep it for important messages.' }))),
      hq ? h('label', { style: 'display:flex;gap:10px;align-items:flex-start;cursor:pointer' }, autoTr, h('span', {}, h('b', { text: 'Translate it for the leaders who read other languages' }), h('small', { class: 'faint', style: 'display:block', text: 'Anything you have not translated by hand above (the message, poll and form) is translated automatically for each language the receivers read. The video captions follow.' }))) : null,
      hq ? h('label', { style: 'display:flex;gap:10px;align-items:flex-start;cursor:pointer' }, smart, h('span', {}, h('b', { text: 'Follow up gently if too few respond' }), h('small', { class: 'faint', style: 'display:block', text: 'WDOS reminds only those who have not done it (opened it, watched the video, answered the poll or filled the form). Three days later, a second reminder only while fewer than 60% have done it. Never at night where she lives, never more than 3 reminders a week, never again once she has done it.' }),
        h('span', { style: 'display:flex;align-items:center;gap:6px;margin-top:6px;font-size:13.5px' }, t('First reminder after'), waitH))) : null,
      status, h('div', {}, btn));
    if (pv) { [net, role, country, state, lga, community, chapter, lang, one].forEach((el) => el.addEventListener('change', () => pv.update(audience()))); pv.update(audience()); }
    form.addEventListener('submit', async (e) => {
      e.preventDefault(); status.className = 'okmsg'; status.textContent = '';
      if (vbox && vbox.busy()) { status.className = 'err'; status.textContent = t('The video is still being sent or captioned. Wait until it finishes.'); return; }
      btn.disabled = true;
      try {
        const r = await api(hq ? '/hq/announcements' : '/leader/announcements', { title: title.value, body: body.value, kind: hq ? kind.value : 'announcement', ...audience(), tone, by_email: emailBox.checked,
          ...(hq ? { video: vbox.get(), polls: pbox.get(), form: fbox.get(), translate: autoTr.checked, smart: smart.checked, followup_after_h: Number(waitH.value) } : {}), scheduled_at: when.value ? new Date(when.value).toISOString() : '', files: att ? att.get() : [], texts: Object.fromEntries(Object.entries(tr).filter(([, v]) => v.title.value.trim() && v.body.value.trim()).map(([l, v]) => [l, { title: v.title.value, body: v.body.value }])) });
        if (r.scheduled_at) { status.textContent = 'Scheduled. It will go out by itself at the time you chose.'; title.value = ''; body.value = ''; when.value = ''; att?.clear(); load(); toast('Announcement scheduled', '', 'ok'); btn.disabled = false; return; }
        if (!hq) { status.textContent = (r.recipients === 1 ? tf('Sent to {1} member in the app and by phone notification.', fmt(r.recipients)) : tf('Sent to {1} members in the app and by phone notification.', fmt(r.recipients))); title.value = ''; body.value = ''; pick(''); load(); toast('Announcement sent', '', 'ok'); btn.disabled = false; return; }
        status.textContent = (r.recipients === 1 ? tf('Delivered to {1} in-app inbox. Sending phone notifications…', fmt(r.recipients)) : tf('Delivered to {1} in-app inboxes. Sending phone notifications…', fmt(r.recipients)));
        title.value = ''; body.value = ''; pick(''); att?.clear(); vbox?.clear(); pbox?.clear(); fbox?.clear(); load();
        let sent = 0, guard = 0, d;                       // send the queued pushes in batches until the queue is empty
        do { d = await api('/push/drain', {}); sent += d.sent; guard++; if (d.configured === false) break; } while (d.left > 0 && guard < 60);
        status.textContent = (r.recipients === 1 ? tf('Delivered to {1} in-app inbox', fmt(r.recipients)) : tf('Delivered to {1} in-app inboxes', fmt(r.recipients))) + (d.configured === false ? '. Phone notifications are off until the push keys are added in /api/setup.' : ` and ${fmt(sent)} ${sent === 1 ? 'device' : 'devices'}.`);
        if (r.id) status.append(' ', h('a', { href: `#/hq/engagement/announcement/${r.id}`, text: t('Follow it in the engagement report') }));      // v109.124
        toast('Announcement sent', '', 'ok');
      } catch (ex) { status.className = 'err'; status.textContent = ex.message; }
      btn.disabled = false;
    });
    root.append(h('div', { class: 'row row--2' }, card('New announcement', 'Goes to the app inbox and to every phone with notifications on. Sent does not mean read.', form), card(hq ? 'Sent' : 'Announcements', hq ? 'Most recent first' : 'To you and your area', list)));
  } else root.append(card('Announcements', 'From WODDI HQ to your network', list));
  load();
}
