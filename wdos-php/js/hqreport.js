/* v109.105: the HQ Leadership Intelligence Report card (PDF and Excel). Every figure in it comes from the same records as the WDOS screens;
 * the write-ups are drafted by AI and every number in them is checked by WDOS before the file is made. HQ only (the server enforces it). */
import { h, t, icon, card } from './ui.js';

export function reportCard() {
  const net = h('select', { class: 'input', 'aria-label': t('Network'), style: 'width:auto' }, [['', 'Both networks'], ['WGMN', 'WGMN'], ['WNNN', 'WNNN']].map(([v, l]) => h('option', { value: v, text: t(l) })));
  const cc = h('input', { class: 'input', placeholder: t('Country code (blank for every country)'), 'aria-label': t('Country code'), maxlength: 2, style: 'max-width:240px' });
  const href = (f) => '/api/hq/report/intelligence?' + new URLSearchParams(Object.entries({ format: f, network: net.value, country: cc.value.trim().toUpperCase() }).filter(([, v]) => v)).toString();
  const pdf = h('a', { class: 'btn btn--s', href: href('pdf') }, icon('download', 16), ' ', t('Download PDF report'));
  const xls = h('a', { class: 'btn btn--ghost btn--s', href: href('xlsx') }, icon('download', 16), ' ', t('Download Excel workbook'));
  const upd = () => { pdf.href = href('pdf'); xls.href = href('xlsx'); };
  net.addEventListener('change', upd); cc.addEventListener('input', upd);
  return card('Leadership Intelligence Report', 'Every country, region, network and level: leaders, sign-in, monthly reports, tasks, compliance, leaderboard and vacancies, with charts and an AI analysis checked against the figures. It can take up to a minute.',
    h('div', { style: 'display:grid;gap:10px' }, h('div', { style: 'display:flex;gap:10px;flex-wrap:wrap' }, net, cc), h('div', { style: 'display:flex;gap:8px;flex-wrap:wrap' }, pdf, xls)));
}
