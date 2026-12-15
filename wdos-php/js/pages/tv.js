/* v109.109: WODDI TV inside WDOS for volunteer leaders: Talk That Talk, Harmony Hub and everything on WODDI's own YouTube channel.
 * The videos play from YouTube in a privacy-enhanced player; nothing is copied into WDOS. HQ pastes the two playlist links once. */
import { h, t, card, toast, empty, sk } from '../ui.js';
import { api } from '../api.js';

const player = (list, title) => h('div', { style: 'position:relative;padding-top:56.25%;border-radius:14px;overflow:hidden;background:#000' },
  h('iframe', { src: 'https://www.youtube-nocookie.com/embed/videoseries?list=' + encodeURIComponent(list) + '&rel=0', title, loading: 'lazy', allowfullscreen: true, referrerpolicy: 'strict-origin-when-cross-origin',
    allow: 'accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen', style: 'position:absolute;inset:0;width:100%;height:100%;border:0' }));

export async function render(root) {
  root.replaceChildren(sk.rows(3));
  let d; try { d = await api('/tv'); } catch (e) { root.replaceChildren(empty('x', t('WODDI TV did not open'), e.message)); return; }
  const tabs = [['all', 'All WODDI TV', d.uploads], ['ttt', 'Talk That Talk', d.ttt], ['harmony', 'Harmony Hub', d.harmony]];
  const stage = h('div', { style: 'display:grid;gap:12px' }); const bar = h('div', { class: 'seg', role: 'tablist', style: 'display:flex;gap:8px;flex-wrap:wrap' });
  const show = (key) => {
    const [, label, list] = tabs.find((x) => x[0] === key);
    [...bar.children].forEach((b) => { const on = b.dataset.k === key; b.classList.toggle('btn--ghost', !on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    stage.replaceChildren(list ? player(list, t(label)) : empty('play', t('This programme is not linked yet'), t('WODDI HQ will add its playlist. You can still watch it on the WODDI TV channel.')),
      h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, h('a', { class: 'btn btn--quiet btn--s', href: list && key !== 'all' ? 'https://www.youtube.com/playlist?list=' + encodeURIComponent(list) : 'https://www.youtube.com/channel/' + d.channel, target: '_blank', rel: 'noopener', text: t('Open on YouTube') })));
  };
  tabs.forEach(([k, label]) => bar.append(h('button', { class: 'btn btn--s', type: 'button', role: 'tab', 'data-k': k, onclick: () => show(k), text: t(label) })));
  const parts = [card('WODDI TV', 'Talk That Talk, Harmony Hub and more from WODDI', h('div', { style: 'display:grid;gap:14px' }, bar, stage,
    h('p', { class: 'muted', style: 'margin:0', text: t('Videos play from YouTube and use your data. On a slow connection, tap the settings wheel in the player and choose a lower quality.') })))];
  if (d.can_edit) {
    const a = h('input', { class: 'input', id: 'tv-ttt', value: d.ttt ? 'https://www.youtube.com/playlist?list=' + d.ttt : '', placeholder: 'https://www.youtube.com/playlist?list=…' });
    const b = h('input', { class: 'input', id: 'tv-hh', value: d.harmony ? 'https://www.youtube.com/playlist?list=' + d.harmony : '', placeholder: 'https://www.youtube.com/playlist?list=…' });
    const save = h('button', { class: 'btn btn--s', type: 'button', text: t('Save playlists'), onclick: async () => { try { await api('/hq/tv', { ttt: a.value, harmony: b.value }); toast(t('Saved'), '', 'ok'); render(root); } catch (e) { toast(e.message, '', 'bad'); } } });
    parts.push(card('Playlists (HQ only)', 'Paste each playlist link from the WODDI TV channel', h('div', { style: 'display:grid;gap:12px' },
      h('label', { class: 'field', for: 'tv-ttt' }, h('span', { text: t('Talk That Talk playlist link') }), a), h('label', { class: 'field', for: 'tv-hh' }, h('span', { text: t('Harmony Hub playlist link') }), b), h('div', {}, save))));
  }
  root.replaceChildren(h('div', { style: 'display:grid;gap:18px' }, ...parts));
  show('all');
}
