/* v109.138 (Azeez, 30 Dec 2026): "you don't have to show these on the dashboard". An HQ member's own role (what WODDI expects of her,
 * whom she reports to, who reports to her, what to watch and her pages) now has its own page under My role, not the HQ dashboard. */
import { h, t } from '../ui.js';
import { roleCard } from '../staffroles.js';

export async function render(root) {
  root.replaceChildren(roleCard(), h('p', { class: 'muted', style: 'margin:12px 4px 0', text: t('Your designation also signs every reply you send to leaders and members from WDOS.') }));
}
