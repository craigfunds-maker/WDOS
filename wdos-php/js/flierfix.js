// v109.87 (Azeez, 4 Dec 2026: "update the time for the WGMN meeting to 7pm ... it also means the flier time will change, kindly fix it").
// When the host moves a meeting, the times printed on an uploaded flier picture move with it: every "6:00 PM", "18h00" or "18:00 WAT"
// on the picture is moved by the same amount, the picture is repainted (only those words change), the original is kept as a private
// file for the host, and the flier is made again in every language. Dates on the picture are not changed: if a time crosses midnight,
// the host is told which lines to check.
import { api } from './api.js';
import { t, tf } from './ui.js';
import { paintFlierWords, renderEmailFliers } from './flier.js';

const AMPM = /(\b\d{1,2})(?:[:.](\d{2}))?\s*([AaPp])\.?\s*[Mm](?![a-z])\.?/g;      // also "5:00PMGMT", as text recognition reads it
const FRH = /\b(\d{1,2})\s?h\s?(\d{2})\b/g;
const H24 = /\b([01]?\d|2[0-3]):([0-5]\d)(?!\s*[AaPp]\.?\s*[Mm](?![a-z]))(?=\s*[A-Z]{2,5}\b)/g;      // "19:00 WAT", never a time with AM or PM

/** Every time in a line of text moved by `mins` minutes. Returns [text, crossedMidnight]. */
export function shiftTimes(text, mins) {
  let crossed = false;
  const mv = (h, m) => { let v = h * 60 + m + mins; if (v < 0 || v >= 1440) crossed = true; v = ((v % 1440) + 1440) % 1440; return [Math.floor(v / 60), v % 60]; };
  let out = String(text).replace(/\s[¢•·]\s/g, ' • ').replace(AMPM, (all, hh, mm, ap, at, whole) => {
    let h = +hh % 12; if (ap.toLowerCase() === 'p') h += 12; const [nh, nm] = mv(h, +(mm || 0));
    const pm = nh >= 12; const h12 = nh % 12 || 12; const lower = ap === ap.toLowerCase();
    const glued = /[A-Za-z]/.test(whole.charAt(at + all.length));      // "PMCVT" becomes "PM CVT"
    return `${h12}:${String(nm).padStart(2, '0')} ${lower ? (pm ? 'pm' : 'am') : (pm ? 'PM' : 'AM')}` + (glued ? ' ' : '');
  });
  out = out.replace(FRH, (all, hh, mm) => { const [nh, nm] = mv(+hh, +mm); return `${nh}h${String(nm).padStart(2, '0')}`; });
  out = out.replace(H24, (all, hh, mm) => { const [nh, nm] = mv(+hh, +mm); return `${String(nh).padStart(2, '0')}:${String(nm).padStart(2, '0')}`; });
  return [out, crossed];
}

/** Move the times on the meeting's flier picture by `mins` minutes and make the flier again in every language.
 *  Returns { skipped } when there is no picture or no time on it, otherwise { changed: [[old,new]...], crossed, original }. */
export async function refreshFlierTimes(id, m, mins, onStep = () => {}) {
  if (!mins) return { skipped: 'no_change' };
  let d = await api(`/meetings/${id}/flier/langs`);
  if (!d.image) return { skipped: 'no_picture' };
  if (!d.words) { onStep(t('Reading the words on the flier…')); await renderEmailFliers(id, m, onStep, { reread: true }); d = await api(`/meetings/${id}/flier/langs`); if (!d.words) return { skipped: 'no_words' }; }
  let crossed = false; const changed = [];
  const texts = d.words.groups.map((g) => { const [n, c] = shiftTimes(g.text, mins); if (n !== g.text) { changed.push([g.text, n]); crossed = crossed || c; } return n; });
  if (!changed.length) return { skipped: 'no_times' };
  onStep(t('Moving the times on the flier…'));
  // keep the original picture, privately, before it is replaced
  let original = null;
  try {
    const blob = await fetch(d.image, { credentials: 'same-origin' }).then((r) => r.blob());
    const data = await new Promise((res, rej) => { const fr = new FileReader(); fr.onload = () => res(fr.result); fr.onerror = rej; fr.readAsDataURL(blob); });
    const f = await api('/files', { name: `Flier before the time change, meeting ${id}.${blob.type.includes('png') ? 'png' : 'jpg'}`, data });
    original = f.file && f.file.id;
  } catch { /* the new picture is still made; the original stays only in the email copies already sent */ }
  const pic = (await paintFlierWords(d.image, d.words, texts, 'en')).toDataURL('image/jpeg', 0.92);
  await api(`/meetings/${id}/flier`, { image: pic });
  onStep(t('Making the flier again in every language…'));
  await renderEmailFliers(id, m, onStep, { reread: true });
  return { changed, crossed, original };
}

/** The message to show the host afterwards. */
export function flierTimesNote(r) {
  if (!r || r.skipped) return '';
  const lines = r.changed.map(([a, b]) => `${a.trim()} → ${b.trim()}`).join('\n');
  return tf('The times on the flier were moved:\n{1}', lines) + (r.crossed ? '\n' + t('One of the times now falls on another day. Check the date on the flier.') : '');
}
