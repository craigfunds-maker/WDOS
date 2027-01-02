/* WDOS front end entry: session, router, shell (collapsible sidebar, top bar, notification bell). */
import { h, clear, icon, avatar, toast, ago, theme, ambience, empty, i18n, t, tf, langPicker, chime, listenBtn, LANGS } from './ui.js';
import { pushSync } from './api.js';
import { canInstall, installApp, installNudge, standalone } from './install.js';
import { api } from './api.js';
import { reportTz } from './tz.js';

export const app = { user: null, config: { google: false, push: false, vapid: '', mail: false, build: '' }, unread: 0, latest: 0 };
const root = document.getElementById('app');
const store = { get: (k, d) => { try { return localStorage.getItem(k) ?? d; } catch { return d; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* ignore */ } } };

const KIND_ICON = { message: 'send', task: 'tasks', meeting: 'calendar', call: 'phone', activation: 'route', welcome: 'award', registration: 'user', announcement: 'megaphone', appointment: 'award', account: 'shield', birthday: 'cake', reminder: 'clock', digest: 'chart', inspiration: 'spark', report: 'chart' };
export const kindIcon = (k) => KIND_ICON[k] || 'bell';

/* ---------------------------------------------------------------- routes -- */
const pages = {
  welcome: () => import('./pages/welcome.js'), watch: () => import('./pages/watch.js'), campaigns: () => import('./pages/campaigns.js'), joincohort: () => import('./pages/joincohort.js'), tv: () => import('./pages/tv.js'), login: () => import('./pages/login.js'), staffinvite: () => import('./pages/staffinvite.js'), command: () => import('./pages/command.js'), world: () => import('./pages/world.js'), chapterfw: () => import('./pages/chapterfw.js'), taskassign: () => import('./pages/taskassign.js'), oversight: () => import('./pages/oversight.js'), access: () => import('./pages/access.js'), targets: () => import('./pages/targets.js'), programmes: () => import('./pages/programmes.js'), finance: () => import('./pages/finance.js'), impact: () => import('./pages/impact.js'), stakeholders: () => import('./pages/stakeholders.js'), readiness: () => import('./pages/readiness.js'), myrole: () => import('./pages/myrole.js'), quality: () => import('./pages/quality.js'), chapterhealth: () => import('./pages/chapterhealth.js'), letters: () => import('./pages/letters.js'), cohorts: () => import('./pages/cohorts.js'), adoption: () => import('./pages/adoption.js'), register: () => import('./pages/register.js'), envoyjoin: () => import('./pages/envoyjoin.js'), envoyguide: () => import('./pages/envoyguide.js'), bday: () => import('./pages/bday.js'), envoyform: () => import('./pages/envoyform.js'), envoyforms: () => import('./pages/envoyforms.js'), leadmap: () => import('./pages/leadmap.js'), rooms: () => import('./pages/rooms.js'), leaderboard: () => import('./pages/leaderboard.js'), leaderfile: () => import('./pages/leaderfile.js'), system: () => import('./pages/system.js'), drive: () => import('./pages/drive.js'), placement: () => import('./pages/placement.js'),
  hq: () => import('./pages/hq.js'), members: () => import('./pages/members.js'), announcements: () => import('./pages/announcements.js'),
  leader: () => import('./pages/leader.js'), home: () => import('./pages/home.js'),
  reporting: () => import('./pages/reporting.js'), tasks: () => import('./pages/tasks.js'), meetings: () => import('./pages/meetings.js'), live: () => import('./pages/live.js'), demo: () => import('./pages/demo.js'), engagement: () => import('./pages/engagement.js'), meet: () => import('./pages/meet.js'), structure: () => import('./pages/structure.js'),
  onboarding: () => import('./pages/onboarding.js'), repository: () => import('./pages/repository.js'), leaderdocs: () => import('./pages/leaderdocs.js'), search: () => import('./pages/search.js'), referrals: () => import('./pages/referrals.js'), activation: () => import('./pages/activation.js'), inspiration: () => import('./pages/inspiration.js'), messages: () => import('./pages/messages.js'), journey: () => import('./pages/journey.js'), community: () => import('./pages/community.js'), leadership: () => import('./pages/leadership.js'), reports: () => import('./pages/reports.js'), communications: () => import('./pages/communications.js'), institute: () => import('./pages/institute.js'), integrations: () => import('./pages/integrations.js'), ai: () => import('./pages/ai.js'), inbox: () => import('./pages/inbox.js'), envoy: () => import('./pages/envoy.js'), envoys: () => import('./pages/envoys.js'), meetreq: () => import('./pages/meetreq.js'), guide: () => import('./pages/guide.js'), invite: () => import('./pages/invite.js'), chapter: () => import('./pages/chapter.js'), chapters: () => import('./pages/chapters.js'), rules: () => import('./pages/rules.js'), library: () => import('./pages/library.js'), help: () => import('./pages/help.js'), twostep: () => import('./pages/twostep.js'), privacyhq: () => import('./pages/privacyhq.js'), voices: () => import('./pages/voices.js'), staff: () => import('./pages/staff.js'), cases: () => import('./pages/cases.js'), calendar: () => import('./pages/calendar.js'), coverage: () => import('./pages/coverage.js'), handoff: () => import('./pages/handoff.js'), calls: () => import('./pages/calls.js'), team: () => import('./pages/team.js'), birthdays: () => import('./pages/birthdays.js'), leaderactivity: () => import('./pages/leaderactivity.js'), logins: () => import('./pages/logins.js'), firstpw: () => import('./pages/firstpw.js'),
  notifications: () => import('./pages/notifications.js'), settings: () => import('./pages/settings.js'),
  partner: () => import('./pages/partner.js'),
  staffchat: () => import('./pages/staffchat.js'), outreach: () => import('./pages/outreach.js'), mne: () => import('./pages/mne.js'), learning: () => import('./pages/learning.js'), hqrole: () => import('./pages/hqrole.js'),      // v109.138
  hqreferrals: () => import('./pages/hqreferrals.js'), hqresign: () => import('./pages/hqresign.js'), referred: () => import('./pages/referred.js'),      // v109.142
  liveqa: () => import('./pages/liveqa.js'),      // v109.144: the public Live Q&A page
  support: () => import('./pages/support.js'), hqsupport: () => import('./pages/hqsupport.js'),      // v109.141: Help and support
  friends: () => import('./pages/friends.js'), friend: () => import('./pages/friend.js'), hqfriends: () => import('./pages/hqfriends.js'),      // v109.140: Friends of WODDI
  legacy: () => import('./pages/legacy.js'), documents: () => import('./pages/documents.js'), seattracker: () => import('./pages/seattracker.js'), courses: () => import('./pages/courses.js'), certificate: () => import('./pages/certificate.js'), verify: () => import('./pages/verify.js'),
};
function resolve(path) {
  const seg = path.split('/').filter(Boolean); const u = app.user;
  const pub = (name, params = {}) => ({ name, params, shell: false });
  if (seg[0] === 'verify') return pub('verify', { code: seg[1] || '' });
  if (seg[0] === 'ask') return pub('liveqa', { code: seg[1] || 'wnnn' });      // v109.144: Live Q&A in a meeting room, no sign-in
  if (seg[0] === 'w' && seg[1]) return pub('watch', { code: seg[1], channel: seg[2] || '' });      // v109.127: a Founder's video campaign page, signed in or not
  if (seg[0] === 'meet') return pub('meet', { code: (seg[1] || '').toLowerCase() });
  if (seg[0] === 'partner' && seg[1]) return pub('partner', { token: seg[1], optout: seg[2] === 'optout' });      // v109.138: an organisation answers WODDI's partner invitation      // v109.121: the WDOS Live room, signed in or not
  if (seg[0] === 'join-cohort' && seg[1] && seg[2]) return pub('joincohort', { cohort: seg[1], code: seg[2] });      // v109.109: a leader's Institute cohort link, signed in or not
  if (seg[0] === 'support' && (!u || seg[1] === 't')) return u ? sh('support', 'Help and support', { token: seg[2] || '' }) : pub('support', { token: seg[1] === 't' ? (seg[2] || '') : '' });      // v109.141: help for everyone, signed in or not
  if (seg[0] === 'friends' && seg[1] === 'verify' && seg[2]) return pub('friends', { verify: seg[2] });      // v109.140: Friends of WODDI
  if (seg[0] === 'friends' && (!u || u.role === 'friend' || !seg[1] || seg[1] === 'r')) return pub('friends', { ref: seg[1] === 'r' ? (seg[2] || '').split('?')[0] : '', qr: /[?&]src=qr/.test(location.hash) });
  if (seg[0] === 'staff-invite') return pub('staffinvite', { token: seg[1] || '' });      // v109.65: an HQ staff invitation, signed in or not      // anyone, signed in or not, can check a certificate's QR code
  if (!u) {
    if (app.twoStep) return pub('twostep');      // v109.126: HQ staff: the code after the password or Google
    if (seg[0] === 'login') return pub('login');
    if (seg[0] === 'envoy' && seg[1] === 'join') return pub('envoyjoin');
    if (seg[0] === 'reset') return pub('login', { reset: seg[1] });
    if (seg[0] === 'r' && seg[1]) return pub('welcome', { ref: seg[1] });
    if (seg[0] === 'join' && seg[1]) return pub('welcome', { network: seg[1], leader: true });
    return pub('welcome', { network: '' });
  }
  if (u.status === 'pending_profile' && u.role === 'envoy') return pub('envoyjoin', { complete: true });
  if (u.status === 'pending_profile') return pub('welcome', { complete: true, network: u.network || '' });
  const sh = (name, title, params = {}) => ({ name, title, params, shell: true });
  // v109.32: only HQ staff must choose their own password before anything else (their logins open everyone's records).
  // Envoys and leaders go straight to their dashboard and change it in Settings when they want (Azeez, 19 Nov).
  if (u.is_hq && u.must_change_password && u.has_password !== false) return sh('firstpw', 'Choose your own password');
  // v109.45: until she accepts her appointment, every page is her Acceptance & Commitment Form (the server refuses the rest too)
  if (u.is_envoy && u.envoy_form_needed && seg[0] !== 'settings') return sh('envoyform', 'WODDI Envoy appointment', { gate: true });
  if (seg[0] === 'support') return sh('support', 'Help and support', { id: seg[1] === 'r' ? (seg[2] || '') : '' });      // v109.141: every person, every role
  if (seg[0] === 'referred') return sh('referred', 'People I referred');      // v109.142
  if (u.role === 'friend') {      // v109.140: a Friend of WODDI who has no other WODDI role sees only her Friends pages
    if (seg[0] === 'notifications') return sh('notifications', 'Notifications');
    if (seg[0] === 'settings') return sh('settings', 'Settings');
    if (seg[0] === 'inbox') return sh('inbox', 'Messages', { tab: seg[1], id: seg[2] });
    if (seg[0] === 'help') return sh('help', 'Help and private reports');
    return u.friend ? sh('friend', 'My Friends dashboard', { tab: seg[0] === 'friend' ? (seg[1] || '') : '' }) : pub('friends', {});
  }
  if (seg[0] === 'friend' && u.friend) return sh('friend', 'My Friends dashboard', { tab: seg[1] || '' });      // v109.140: her Friends role beside her other roles
  if (u.is_envoy) {                    // a WODDI Envoy has a limited dashboard: her link, the people she referred, messages to them, notifications, settings
    if (seg[0] === 'inbox') return sh('inbox', 'Messages', { tab: seg[1], id: seg[2] });
    if (seg[0] === 'notifications') return sh('notifications', 'Notifications');
    if (seg[0] === 'settings') return sh('settings', 'Settings');
    if (seg[0] === 'help') return sh('help', 'Help and private reports');
    if (seg[0] === 'envoy-guide') return sh('envoyguide', 'Video guide');
    if (seg[0] === 'envoy-form') return sh('envoyform', 'My appointment form');     // v109.45
    if (seg[0] === 'live') return sh('live', 'WDOS Live meetings');      // v109.121
    if (seg[0] === 'calls') return sh('calls', 'Voice calls', { id: seg[1] });         // v109.45: she rings HQ and the people she referred
    if (seg[0] === 'rooms') return sh('rooms', 'Groups', { room: seg[1] === 'r' });      // v109.47: her country and state chats and forums, both networks
    if (seg[0] === 'leadmap') return sh('leadmap', 'Leadership in my state');      // v109.46: both state teams, filled and vacant seats, a link for each vacant one
    if (seg[0] === 'stakeholders') return sh('stakeholders', 'Stakeholders and introductions', { id: seg[1] });      // v109.68
    if (seg[0] === 'letters') return sh('letters', 'Letters', { id: seg[1] });
    if (seg[0] === 'birthday') return sh('bday', 'My birthday card');     // v109.44     // v109.34: the envoy's own video guide (Azeez, 20 Nov)
    return sh('envoy', 'My envoy dashboard');      // v109.31: no Tasks and no How to use WDOS for envoys (Azeez, 19 Nov)
  }
  switch (seg[0]) {
    /* v109.68: the Founder's areas 24 to 40 */
    case 'command': return u.is_hq ? sh('command', 'Command centre') : sh('home', 'Home');
    case 'chapter-framework': return (u.is_hq || u.is_leader) ? sh('chapterfw', 'Chapter framework') : sh('home', 'Home');      // v109.71
    case 'targets': return (u.is_hq || u.is_leader) ? sh('targets', 'Strategic targets') : sh('home', 'Home');
    case 'programmes': return (u.is_hq || u.is_leader) ? sh('programmes', seg[1] === 'countries' ? 'Country programme plans' : 'Programmes', { id: seg[1] }) : sh('home', 'Home');
    case 'finance': return (u.is_hq || u.is_leader) ? sh('finance', 'Resource requests') : sh('home', 'Home');
    case 'impact': return u.is_hq ? sh('impact', 'Impact') : sh('home', 'Home');
    case 'stakeholders': return (u.is_hq || u.is_leader) ? sh('stakeholders', 'Stakeholders', { id: seg[1] }) : sh('home', 'Home');
    case 'readiness': return u.is_hq ? sh('readiness', 'Leadership readiness') : sh('home', 'Home');
    case 'my-role': return u.is_hq ? sh('hqrole', 'My role') : sh('myrole', 'My appointment');      // v109.138: an HQ member's role, off the dashboard
    case 'quality': return u.is_hq ? sh('quality', 'Quality and compliance', { tab: seg[1] }) : sh('home', 'Home');
    case 'chapter-health': return (u.is_hq || u.is_leader) ? sh('chapterhealth', 'Chapter health') : sh('home', 'Home');
    case 'letters': return sh('letters', 'Letters', { id: seg[1] });
    case 'tv': return (u.is_hq || u.is_leader || u.is_envoy) ? sh('tv', 'WODDI TV') : sh('home', 'Home');      // v109.109
    case 'cohorts': return (u.is_hq || u.is_leader) ? sh('cohorts', 'Institute cohorts') : sh('home', 'Home');
    case 'adoption': return u.is_hq ? sh('adoption', 'Adoption of WDOS') : sh('home', 'Home');
    case 'register': return u.is_hq ? sh('register', 'Acceptance register') : sh('home', 'Home');
    case 'birthday': return sh('bday', 'My birthday card');     // v109.44: her card from WODDI HQ and her spoken message
    case 'leaders': if (!u.is_hq) return sh(u.is_leader ? 'leader' : 'home', u.is_leader ? 'Leadership dashboard' : 'Home');
      return !seg[1] ? sh('leader', 'Leader dashboards', { pick: true }) : seg[2] === 'members' ? sh('members', 'Members in this leader\'s area', { scope: 'leader', as: seg[1] }) : sh('leader', 'Leader dashboard', { as: seg[1] });
    // v109.46: a leader above chapter level sees the volunteer leaders under her, by place; a chapter leader keeps her chapter's members (Azeez, 22 Nov)
    case 'members': return u.is_hq ? sh('members', 'Members', { id: seg[1] }) : u.is_leader ? (u.seat && u.seat.level === 'chapter' ? sh('members', 'My chapter members', { scope: 'leader' }) : sh('leadmap', 'Leaders in my area')) : sh('home', 'Home');
    case 'leadmap': if (!(u.is_hq || u.is_leader)) return sh('home', 'Home');
      return seg[1] === 'board' ? sh('leaderboard', 'Volunteer leader leaderboard') : sh('leadmap', u.is_hq ? 'Leadership map' : 'Leaders in my area');
    case 'rooms': return sh('rooms', 'Groups', { room: seg[1] === 'r' });      // v109.47; members too since v109.135
    case 'members-area': return u.is_leader ? sh('members', 'Members in my area', { scope: 'leader' }) : sh('home', 'Home');      // v109.47: the members tile on her dashboard
    case 'leader-file': return (u.is_hq || u.is_leader) ? sh('leaderfile', 'Leader activity file', { id: seg[1] }) : sh('home', 'Home');
    case 'announcements': return sh('announcements', 'Announcements', { id: seg[1] });
    case 'reporting': return (u.is_hq || u.is_leader) ? sh('reporting', 'Reporting and accountability', { tab: seg[1], id: seg[2] }) : sh('home', 'Home');
    case 'inspiration': return u.is_hq ? sh('inspiration', 'Inspiration messages', { tab: seg[1] }) : sh(u.is_leader ? 'leader' : 'home', u.is_leader ? 'Leadership dashboard' : 'Home');
    case 'messages': return sh('messages', u.is_hq ? 'Messages' : 'Messages with HQ', { tab: seg[1], id: seg[2] });
    case 'library': return sh('library', 'Document library');
    case 'journey': return sh('journey', 'My seven-day journey');
    case 'community': return sh('community', 'WODDI Community', { tab: seg[1] });
    case 'leadership': return sh('leadership', 'Leadership', { tab: seg[1] });
    case 'reports': return (u.is_hq || (u.is_leader && !u.he_for_she)) ? sh('reports', 'Reports') : sh('home', 'Home');
    case 'communications': return u.is_hq ? sh('communications', 'Communications') : sh('announcements', 'Announcements', {});
    case 'institute': return sh('institute', 'Institute');
    case 'courses': return u.is_hq && !seg[1] ? sh('learning', 'Leader learning') : sh('courses', 'Personal development', { course: seg[1], part: seg[2] });      // v109.138: HQ follows the leaders' learning
    case 'certificate': return sh('certificate', 'Certificate', { code: seg[1] });
    case 'integrations': return u.is_hq ? sh('integrations', 'Integrations') : sh('home', 'Home');
    case 'ai': return u.is_hq ? sh('ai', 'AI assistant') : sh('home', 'Home');
    case 'invite': return sh('invite', 'My 3 referrals');
    case 'chapter': return sh('chapter', seg[1] ? 'Chapter' : 'My chapter', { id: seg[1] });
    case 'chapters': return (u.is_hq || u.is_leader || u.zone_supervisor) ? sh('chapters', 'Chapters') : sh('chapter', 'My chapter', {});
    case 'rules': return u.is_hq ? sh('rules', 'System rules') : sh('home', 'Home');
    case 'help': return sh('help', 'Help and private reports');
    case 'voices': return u.is_hq ? sh('voices', 'Guide voices') : sh('home', 'Home');
    case 'staff': return u.is_hq ? sh('staff', 'Staff and logins') : sh('home', 'Home');
    case 'calendar': return sh('calendar', 'Annual calendar');
    case 'cases': return u.is_hq ? sh('cases', 'Confidential cases') : sh('help', 'Help and private reports');
    case 'coverage': return u.is_hq ? sh('coverage', 'Digital coverage') : sh('home', 'Home');
    case 'handoff': return u.is_hq ? sh('handoff', 'Handoff register') : sh('home', 'Home');
    case 'repository': return sh('repository', 'Leaders document repository');      // v109.120: everyone sees what was sent to her
    case 'hq': if (u.is_hq && seg[1] === 'demo') return sh('demo', 'WDOS demo');      // v109.122: HQ staff test WDOS as volunteers
      if (u.is_hq && seg[1] === 'engagement') return sh('engagement', 'Engagement reports', { kind: seg[2], id: seg[3] });      // v109.124
      if (u.is_hq && seg[1] === 'rooms') return sh('rooms', 'Country groups', { hq: true });      // v109.134
      if (u.is_hq && seg[1] === 'chat') return sh('staffchat', 'Staff chat');      // v109.138: HQ staff message and call each other
      if (u.is_hq && seg[1] === 'referrals') return sh('hqreferrals', 'Top referrals', { id: seg[2] || '' });      // v109.142
      if (u.is_hq && seg[1] === 'resignations') return sh('hqresign', 'Resignations');
      if (u.is_hq && seg[1] === 'support') return sh('hqsupport', 'Help and support', { tab: seg[2] || '' });      // v109.141
      if (u.is_hq && seg[1] === 'friends') return sh('hqfriends', 'Friends of WODDI', { tab: seg[2] || '', id: seg[3] || '' });      // v109.140
      if (u.is_hq && seg[1] === 'outreach') return sh('outreach', 'Partner outreach', { id: seg[2] });      // v109.138
      if (u.is_hq && seg[1] === 'mne') return sh('mne', 'Monitoring and evaluation', { tab: seg[2] || '' });      // v109.138
      if (u.is_hq && seg[1] === 'learning') return sh('learning', 'Leader learning');      // v109.138
      if (u.is_hq && seg[1] === 'privacy') return sh('privacyhq', 'Data protection', { tab: seg[2] || '' });      // v109.126
      if (u.is_hq && seg[1] === 'campaigns') return sh('campaigns', 'Video campaigns', { id: seg[2], edit: seg[3] === 'edit' });      // v109.127
      if (u.is_hq && seg[1] === 'intakes') return sh('campaigns', 'Forms received', { intakes: !seg[2], intake: seg[2] });
      if (u.is_hq && seg[1] === 'leader-docs') return sh('leaderdocs', 'Documents sent to leaders'); if (u.is_hq && seg[1] === 'search') return sh('search', 'Search everything');
      if (u.is_hq && seg[1] === 'world') return sh('world', 'Global leadership structure', { id: seg[2] }); if (u.is_hq && seg[1] === 'task-assignments') return sh('taskassign', 'HQ task assignments', { id: seg[2] }); if (u.is_hq && seg[1] === 'oversight') return sh('oversight', 'Leader reports, tasks and compliance'); if (u.is_hq && seg[1] === 'access') return sh('access', 'Leaders and dashboard access'); if (u.is_hq && seg[1] === 'documents') return sh('documents', 'Documents archive'); if (u.is_hq && seg[1] === 'seat-tracker') return sh('seattracker', 'Seat tracker'); if (u.is_hq && seg[1] === 'drive') return sh('drive', 'Sign-in drive'); if (u.is_hq && seg[1] === 'placement') return sh('placement', 'Members waiting for a chapter'); if (u.is_hq && (seg[1] === 'system' || seg[1] === 'health')) return sh('system', 'System health', { part: seg[2] }); if (u.is_hq && seg[1] === 'birthdays') return sh('birthdays', 'Members with no date of birth'); if (u.is_hq && seg[1] === 'activity') return sh('leaderactivity', "Leaders' activity", { leader: seg[2] }); if (u.is_hq && seg[1] === 'logins') return sh('logins', seg[2] === 'envoys' ? 'Envoy sign-in details' : 'Leader logins', { only: seg[2] === 'envoys' ? 'envoy' : '' }); return u.is_hq ? sh('hq', 'HQ dashboard') : sh(u.is_leader ? 'leader' : 'home', u.is_leader ? 'Leadership dashboard' : 'Home');
    case 'team': return (u.is_hq || u.is_leader) ? sh('team', seg[1] ? 'Leader' : 'My leaders', { id: seg[1] }) : sh('home', 'Home');
    case 'live': return sh('live', 'WDOS Live meetings');      // v109.121: video meetings and voice calls inside WDOS
    case 'calls': return (u.is_hq || u.is_leader || u.can_call) ? sh('calls', 'Voice calls', { id: seg[1] }) : sh('home', 'Home');
    case 'tasks': return sh('tasks', 'Tasks', { tab: seg[1] });
    case 'meetings': return seg[1] === 'requests' ? sh('meetreq', 'Video meetings', { id: seg[2] }) : sh('meetings', 'Meetings', { tab: seg[1] });
    case 'inbox': return sh('inbox', 'Messages', { tab: seg[1], id: seg[2] });
    case 'envoys': if (u.is_hq && seg[1] === 'forms') return sh('envoyforms', 'Envoy appointment forms');      // v109.45
      if (u.is_hq && seg[2] === 'form') return sh('envoyform', 'Envoy appointment form', { hq: true, id: seg[1] });
      return u.is_hq ? sh('envoys', 'WODDI Envoys', { id: seg[1] }) : sh('home', 'Home');
    case 'guide': return sh('guide', 'How to use WDOS');
    case 'legacy': return u.role === 'super_admin' ? sh('legacy', 'Old WDOS records') : sh('home', 'Home');
    case 'structure': return (u.is_hq || u.is_leader) ? sh('structure', 'Leadership structure') : sh('home', 'Home');
    case 'referrals': return (u.is_hq || u.is_leader) ? sh('referrals', 'Referral and activation', { tab: seg[1], id: seg[2] }) : sh('home', 'Home');
    case 'onboarding': return (u.is_hq || u.is_leader) ? sh('onboarding', 'Onboarding', { user: seg[1] }) : sh('home', 'Home');
    case 'appointment': return sh('onboarding', 'Your appointment', { appointment: true });
    case 'activation': return sh('activation', 'My Activation');
    case 'notifications': return sh('notifications', 'Notifications');
    case 'settings': return sh('settings', 'Settings');
    case 'login': case 'join': case 'r': location.hash = '#/'; // signed in already
    // falls through
    default: return u.is_hq ? sh('hq', 'HQ dashboard') : u.is_leader ? sh('leader', 'Leadership dashboard') : sh('home', 'Home');
  }
}
let shellEls = null, navToken = 0;
/* v109.48: native-app behaviour on a phone. A detail page has a back arrow; going back returns her to where she was on the page before. */
const TAB_ROOTS = new Set(['#/', '#/members', '#/reporting', '#/notifications', '#/tasks', '#/inbox', '#/chapter', '#/messages', '#/calls', '#/settings']);
const scrollAt = new Map(); let restoreNext = null, inAppSteps = 0, lastHash = location.hash || '#/';
const isDeep = () => { const hh = location.hash || '#/'; return !TAB_ROOTS.has(hh) && (hh.split('?')[0].split('/').filter(Boolean).length > 2 || hh.includes('?')); };
window.addEventListener('hashchange', () => { scrollAt.set(lastHash, window.scrollY); lastHash = location.hash || '#/'; inAppSteps++; });
function goBack() { if (inAppSteps > 0 && history.length > 1) { inAppSteps -= 2; history.back(); window.addEventListener('hashchange', () => { restoreNext = { y: scrollAt.get(location.hash || '#/') || 0 }; }, { once: true, capture: true }); } else { inAppSteps = 0; location.hash = '#/'; } }
function tabTap(e) {
  try { if (navigator.vibrate && /Android/i.test(navigator.userAgent)) navigator.vibrate(6); } catch { /* not allowed */ }
  if (e.currentTarget.getAttribute('href') === (location.hash || '#/')) { e.preventDefault(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
}
/* When the phone keyboard is open, the bottom bar steps aside so the box she is typing in stays in view. */
if (window.visualViewport) { const kb = () => document.documentElement.classList.toggle('kb-open', window.innerHeight - window.visualViewport.height > 140); window.visualViewport.addEventListener('resize', kb); }
/* Pull down at the top of a page to refresh it, in the installed app (the browser has its own). */
(() => {
  let y0 = null, pulled = 0, el = null;
  const ready = () => standalone() && shellEls && window.scrollY <= 0 && !document.querySelector('.hwpanel,.vcall,.callstage,.drawer.is-open,.shell.nav-open');
  window.addEventListener('touchstart', (e) => { if (e.touches.length === 1 && ready()) { y0 = e.touches[0].clientY; pulled = 0; } else y0 = null; }, { passive: true });
  window.addEventListener('touchmove', (e) => {
    if (y0 === null) return; pulled = Math.max(0, e.touches[0].clientY - y0); if (window.scrollY > 0) { y0 = null; return; }
    if (!el) { el = h('div', { class: 'ptr', 'aria-hidden': 'true' }, icon('refresh', 20)); document.body.append(el); }
    const d = Math.min(pulled, 110); el.style.transform = `translate(-50%, ${d - 46}px) rotate(${d * 3}deg)`; el.classList.toggle('is-ready', pulled > 80);
  }, { passive: true });
  window.addEventListener('touchend', () => {
    if (y0 === null || !el) { y0 = null; return; } const go2 = pulled > 80; y0 = null;
    if (go2) { el.classList.add('is-spin'); el.style.transform = 'translate(-50%, 20px)'; Promise.resolve(render()).finally(() => setTimeout(() => { el?.remove(); el = null; }, 350)); }
    else { el.remove(); el = null; }
  });
})();
const pageText = () => { const m = document.querySelector('main'); return m ? m.innerText.replace(/\s*\n+\s*/g, '. ').slice(0, 4000) : ''; };
/* The language list keeps its place first and its alphabetical order; on a phone it shows as a small button with the language code. */
function topLang() { const sel = langPicker(setLanguage); return h('label', { class: 'top__lang' }, h('span', { class: 'top__langcode', 'aria-hidden': 'true' }, icon('globe', 18), h('b', { text: (i18n.lang || 'en').toUpperCase() })), sel); }
async function render() {
  const token = ++navToken;
  const path = (location.hash || '#/').slice(1).split('?')[0];
  const r = resolve(path);
  let outlet;
  if (r.shell) { if (!shellEls) buildShell(); shellEls.title.textContent = t(r.title); markNav(path); outlet = shellEls.page; shellEls.shell.classList.remove('nav-open'); shellEls.shell.classList.toggle('is-deep', isDeep()); shellEls.shell.classList.toggle('is-home', (location.hash || '#/') === '#/'); }
  else { shellEls = null; clear(root); outlet = root; }
  document.title = (r.title ? t(r.title) + ' · ' : '') + 'WDOS';
  try {
    const mod = await pages[r.name]();
    if (token !== navToken) return;                    // a newer navigation won
    clear(outlet); const back = restoreNext; restoreNext = null; window.scrollTo(0, 0);
    if (r.shell) { outlet.classList.remove('page-in', 'page-back'); void outlet.offsetWidth; outlet.classList.add(back ? 'page-back' : 'page-in'); }
    await mod.render(outlet, r.params);
    if (r.shell) obBackBar(outlet, r.name);
    if (r.shell && app.user && app.user.is_demo) demoBar(outlet);      // v109.122
    if (back && back.y) requestAnimationFrame(() => window.scrollTo(0, back.y));
  } catch (e) {
    if (token !== navToken) return;
    console.error(e); clear(outlet);
    outlet.append(h('div', { class: 'card' }, empty('x', 'This page did not load', e.message || 'Check your connection and try again.', h('button', { class: 'btn btn--quiet', onclick: render }, 'Try again'))));
  }
}
/* v109.118 (Azeez, 17 Dec 2026: leaders stuck after step 1 of onboarding): a leader sent from an onboarding step to another WDOS page
 * gets a clear way back, on every page, until she returns. */
/* v109.122: inside a demo account, every page says so, with the way back to the HQ account. */
function demoBar(outlet) {
  const u = app.user;
  outlet.prepend(h('div', { class: 'card', role: 'status', style: 'margin-bottom:14px;border:2px dashed var(--lime);background:var(--lime-soft)' }, h('div', { class: 'card__body', style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap;padding:10px 14px' },
    icon('eye', 18), h('span', { class: 'grow', style: 'min-width:200px' }, h('b', { text: t('WDOS demo') + ': ' }), tf('you are using WDOS as {1}, {2}. Nothing here touches real leaders or figures.', u.first_name + ' ' + u.last_name, u.designation || (u.seat ? u.seat.title : t('member')))),
    h('button', { class: 'btn btn--s', type: 'button', onclick: async () => { try { const r = await api('/demo/back', {}); location.hash = r.signed_in ? '#/hq/demo' : '#/login'; location.reload(); } catch (e) { toast(e.message, '', 'error'); } } }, u.demo_back ? t('Back to HQ') : t('Sign out of the demo')))));
}
function obBackBar(outlet, name) {
  let back = null; try { back = localStorage.getItem('wdos.ob.back'); } catch { /* private mode */ }
  if (!back || name === 'onboarding') return;
  outlet.prepend(h('div', { class: 'card nudge', role: 'status', style: 'margin-bottom:14px' }, h('div', { class: 'card__body', style: 'display:flex;gap:12px;align-items:center;flex-wrap:wrap' },
    h('span', { style: 'flex:1;min-width:180px', text: t('Look at this page, then go back to your onboarding to continue.') }),
    h('a', { class: 'btn', href: '#/onboarding', text: t('Back to my onboarding') }))));
}
export const go = (hash) => { if (location.hash === hash) render(); else location.hash = hash; };
export async function refreshUser() { app.user = (await api('/me')).user; return app.user; }
export async function setLanguage(lang) { await i18n.set(lang); if (app.user) api('/me/lang', { lang }).catch(() => {}); shellEls = null; render(); }
export async function signOut() { stopPulse(); await api('/auth/logout', {}).catch(() => {}); try { localStorage.removeItem('wdos.join'); sessionStorage.clear(); if (window.caches) { for (const k of await caches.keys()) if (/api|data|runtime/i.test(k)) await caches.delete(k); } } catch { /* nothing kept */ } app.user = null; shellEls = null; go('#/login'); }
// the language she chose follows her account: a new phone or computer opens in it as soon as she signs in
async function followAccountLanguage() {
  let chosen = null; try { chosen = localStorage.getItem('wdos.lang'); } catch { /* private mode */ }
  const l = app.user?.lang;
  if (!chosen && l && l !== i18n.lang && LANGS[l]) await i18n.set(l);                       // a new phone: open in her account's language
  else if (chosen && LANGS[chosen] && chosen !== l && app.user) api('/me/lang', { lang: chosen }).catch(() => {});   // she chose here: her account follows
}
export async function signedIn(user) { app.user = user; try { sessionStorage.removeItem('wdos.photoask'); } catch { /* */ } await followAccountLanguage(); shellEls = null; startPulse(); pushSync(app.config.vapid); reportTz(); let back = ''; try { back = sessionStorage.getItem('wdos.return') || ''; sessionStorage.removeItem('wdos.return'); } catch { /* private mode */ } go(/^#\/friends(\/|$)/.test(back) ? back : '#/'); afterSignIn(); }      // v109.140: back to the Friends form she was filling in
export function reshell() { shellEls = null; render(); }
/* v109.33: no profile photo yet: ask for one first (camera or upload), then the walkthrough if she has not seen it */
/* v109.37: then, if this device does not get notifications yet, ask to switch them on */
function maybePush() { const u = app.user; if (!u || u.status === 'pending_profile' || !('Notification' in window || /iPhone|iPad/.test(navigator.userAgent))) return maybeGuide(); import('./pushask.js').then(async (m) => { if (await m.needsPushAsk()) m.askPush(() => maybeGuide()); else maybeGuide(); }).catch(() => maybeGuide()); }
export function afterSignIn() { const u = app.user; if (u && u.envoy_form_needed) return; if (u && u.role === 'friend' && !u.friend) return;      /* v109.140: a Friends applicant keeps her receipt on screen; the prompts wait for approval */   /* v109.45: her appointment form comes first; the photo and other prompts after */
  if (u && !u.is_hq && u.role !== 'friend' && !u.has_photo && u.status !== 'pending_profile') import('./photoask.js').then((m) => { if (m.needsPhoto(app.user)) m.askPhoto(() => maybePush()); else maybePush(); }).catch(() => maybePush()); else maybePush(); }
/* A leader or envoy who has not seen the walkthrough yet gets it once, after sign-in. It stays under How to use WDOS. */
/* v109.2: a device clock that is hours off (for example a computer set to another country's time zone, with the hour typed in by hand)
 * makes every meeting time and countdown wrong. Compare with the server once per sign-in and say so plainly. */
export async function checkClock() {
  try {
    const t0 = Date.now(); const r = await fetch('/api/health', { cache: 'no-store' }); const j = await r.json(); const rtt = Date.now() - t0;
    const server = Date.parse(String(j.time).replace(' ', 'T') + 'Z') + rtt / 2; const off = Date.now() - server;
    if (Math.abs(off) < 10 * 60e3) return;
    const hrs = Math.round(Math.abs(off) / 360e4 * 2) / 2; const zone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
    toast(t('Your device clock is wrong'), tf('It is about {1} hours {2}. Meeting times and countdowns will show wrong. Open your phone or computer settings and switch on "Set time automatically" and "Set time zone automatically". Time zone now: {3}', hrs, off > 0 ? t('ahead') : t('behind'), zone), 'bad');
  } catch { /* offline: say nothing */ }
}
export function maybeGuide() { checkClock(); const u = app.user; if (!u || u.guide_seen || u.is_hq || u.is_envoy || u.role === 'friend' || u.must_change_password || u.status === 'pending_profile') return;
  if (/^#\/(onboarding|appointment|activation)/.test(location.hash || '')) return;      /* v109.118: never pulled off a step she is working on; the tour waits for her next sign-in */
  setTimeout(() => import('./pages/guide.js').then((m) => m.openGuide(true)), 900); }

/* ----------------------------------------------------------------- shell -- */
/* An HQ login limited to some areas sees only those areas in the menu. The server refuses the rest anyway. */
const HQ_AREA = { '#/hq/referrals': 'referrals', '#/hq/resignations': 'resignations', '#/hq/support': 'support', '#/hq/friends': 'friends', '#/hq/mne': 'monitoring', '#/hq/learning': 'monitoring', '#/hq/outreach': 'outreach', '#/hq/privacy': 'privacy', '#/hq/campaigns': 'campaigns', '#/hq/intakes': 'campaigns', '#/hq/leader-docs': 'documents', '#/hq/world': 'structure', '#/chapter-framework': 'chapters', '#/hq/task-assignments': 'tasks', '#/hq/oversight': 'strategy', '#/hq/access': 'members', '#/hq/seat-tracker': 'structure', '#/hq/documents': 'documents', '#/leadmap': 'structure', '#/leadmap/board': 'structure', '#/envoys/forms': 'referrals', '#/hq/drive': 'members', '#/hq/placement': 'chapters', '#/members': 'members', '#/hq/logins': 'members', '#/hq/activity': 'members', '#/leaders': 'members', '#/leadership': 'structure', '#/structure': 'structure', '#/chapters': 'chapters', '#/referrals': 'referrals', '#/envoys': 'referrals', '#/reports': 'reports', '#/reporting': 'reports',
  '#/tasks': 'tasks', '#/meetings': 'tasks', '#/live': 'tasks', '#/meetings/requests': 'tasks', '#/calendar': 'tasks', '#/communications': 'communications', '#/inspiration': 'communications', '#/messages': 'communications', '#/cases': 'cases',
  '#/rules': 'administration', '#/handoff': 'administration', '#/legacy': 'administration', '#/coverage': 'administration', '#/ai': 'administration', '#/integrations': 'administration', '#/voices': 'administration', '#/command': 'strategy', '#/targets': 'strategy', '#/readiness': 'strategy', '#/quality': 'strategy', '#/letters': 'strategy', '#/adoption': 'strategy', '#/register': 'strategy', '#/programmes': 'programmes', '#/finance': 'programmes', '#/impact': 'programmes', '#/stakeholders': 'programmes', '#/cohorts': 'programmes', '#/chapter-health': 'chapters' };
function hqAllowed(u, items) {
  items = items.filter(Boolean);
  if (!Array.isArray(u.hq_features)) return items;
  const out = items.filter((it) => it.length === 1 || !HQ_AREA[it[0]] || u.hq_features.includes(HQ_AREA[it[0]]));
  return out.filter((it, i) => it.length > 1 || (out[i + 1] && out[i + 1].length > 1));        // drop a heading left with nothing under it
}
function navItems() { const items = navItemsBase(); const u = app.user;      // v109.140: her Friends of WODDI role sits beside her other roles
  if (u.friend && u.role !== 'friend' && !(u.is_envoy && u.envoy_form_needed)) { const at = items.findIndex((it, i) => i > 0 && it.length === 1); items.splice(at < 0 ? items.length : at, 0, ['#/friend', 'share', 'Friends of WODDI']); }
  if (!u.is_hq && !items.some((it) => it[0] === '#/referred')) { const at = items.findIndex((it) => it[0] === '#/settings'); items.splice(at < 0 ? items.length : at, 0, ['#/referred', 'users', 'People I referred']); }      // v109.142
  if (!items.some((it) => it[0] === '#/support')) { const at = items.findIndex((it) => it[0] === '#/settings'); items.splice(at < 0 ? items.length : at, 0, ['#/support', 'shield', 'Help and support']); }      // v109.141: for everyone
  return items;
}
function navItemsBase() {
  const u = app.user; const comm = [['Communication'], ['#/community', 'spark', 'WODDI Community'], (u.is_leader || u.is_hq) ? ['#/tv', 'play', 'WODDI TV'] : null, ['#/courses', 'award', 'Personal development'], ['#/inbox', 'send', 'Messages'], ['#/messages', 'inbox', u.is_hq ? 'Help desk messages' : 'Messages with HQ'], ['#/announcements', 'megaphone', 'Announcements'], u.is_hq ? ['#/hq/rooms', 'users', 'Country groups (all chats)'] : null, u.is_hq ? ['#/hq/engagement', 'chart', 'Engagement reports'] : null, u.is_hq ? ['#/hq/campaigns', 'play', 'Video campaigns'] : null, u.is_hq ? ['#/hq/intakes', 'tasks', 'Forms received'] : null, u.is_hq ? ['#/hq/privacy', 'key', 'Data protection'] : null, ['#/library', 'book', 'Document library'], ['#/notifications', 'bell', 'Notifications'], ['Account'], u.is_hq ? null : ['#/guide', 'award', 'How to use WDOS'], ['#/help', 'book', 'Help and private reports'], ['#/settings', 'sliders', 'Settings']].filter(Boolean);
  if (u.role === 'friend') return [['Friends of WODDI'], ['#/', 'grid', 'My Friends dashboard'], ['#/friend/share', 'share', 'Share an opportunity'], ['#/friend/resources', 'book', 'Guides and sample messages'], ['#/friend/profile', 'user', 'My Friend profile'], ['Account'], ['#/notifications', 'bell', 'Notifications'], ['#/help', 'shield', 'Help'], ['#/settings', 'sliders', 'Settings']];      // v109.140
  if (u.is_envoy && u.envoy_form_needed) return [['WODDI Envoy'], ['#/', 'award', 'My appointment form'], ['Account'], ['#/settings', 'sliders', 'Settings']];
  if (u.is_envoy) return [['WODDI Envoy'], ['#/', 'grid', 'My dashboard'], ['#/leadmap', 'tree', 'Leadership in my state'], ['#/stakeholders', 'users', 'Stakeholders and introductions'], ['#/letters', 'send', 'Letters'], ['#/rooms', 'send', 'Groups'], ['#/live', 'camera', 'WDOS Live meetings'], ['#/calls', 'phone', 'Voice calls'], ['#/inbox', 'send', 'Messages'], ['#/notifications', 'bell', 'Notifications'], ['#/envoy-guide', 'play', 'Video guide'], ['Account'], ['#/envoy-form', 'award', 'My appointment form'], ['#/help', 'book', 'Help and private reports'], ['#/settings', 'sliders', 'Settings']];
  if (u.is_hq) return hqAllowed(u, [['Overview'], ['#/', 'grid', 'Dashboard'], ['#/hq/chat', 'send', 'Staff chat'], ['#/my-role', 'award', 'My role'], ['#/hq/mne', 'chart', 'M&E dashboard'], ['#/hq/learning', 'award', 'Leader learning'], ['#/hq/search', 'search', 'Search everything'], ['#/hq/leader-docs', 'book', 'Documents sent to leaders'], ['#/command', 'chart', 'Command centre'], ['#/hq/oversight', 'spark', 'Leader compliance (AI)'], ['#/hq/access', 'check', 'Dashboard access'], ['#/members', 'users', 'Members'], ['#/leaders', 'eye', 'Leader dashboards'], ['#/hq/world', 'globe', 'Global structure (197)'], ['#/leadmap', 'tree', 'Leadership map'], ['#/hq/seat-tracker', 'tree', 'Seat tracker'], ['#/leadmap/board', 'award', 'Leader leaderboard'], ['#/rooms', 'send', 'Groups'], ['#/leadership', 'tree', 'Leadership'], ['#/structure', 'users', 'Who holds each seat'], ['#/chapters', 'grid', 'Chapters'], ['#/chapter-framework', 'grid', 'Chapter framework'], ['#/referrals', 'route', 'Referral and activation'], ['#/envoys', 'users', 'WODDI Envoys'], ['#/envoys/forms', 'award', 'Envoy appointment forms'], ['#/hq/drive', 'send', 'Sign-in drive'], ['Operations'], ['#/targets', 'award', 'Strategic targets'], ['#/programmes', 'calendar', 'Programmes'], ['#/finance', 'book', 'Resource requests'], ['#/impact', 'chart', 'Impact'], ['#/readiness', 'users', 'Leadership readiness'], ['#/chapter-health', 'grid', 'Chapter health'], ['#/quality', 'check', 'Quality and compliance'], ['#/letters', 'send', 'Official letters'], ['#/stakeholders', 'users', 'Stakeholders'], ['#/cohorts', 'award', 'Institute cohorts'], ['#/adoption', 'chart', 'Adoption of WDOS'], ['#/register', 'check', 'Acceptance register'], ['Work'], ['#/reports', 'chart', 'Reports'], ['#/reporting', 'book', 'Leader reports'], ['#/tasks', 'tasks', 'Tasks'], ['#/hq/task-assignments', 'send', 'HQ task assignments'], ['#/meetings', 'calendar', 'Meetings'], ['#/meetings/requests', 'calendar', 'Video meetings'], ['#/live', 'camera', 'WDOS Live meetings'], ['#/calls', 'phone', 'Voice calls'], ['#/calendar', 'calendar', 'Annual calendar'], ['Communication'], ['#/communications', 'megaphone', 'Communications'], ['#/inspiration', 'award', 'Inspiration messages'], ['#/hq/outreach', 'globe', 'Partner outreach'], ['#/hq/friends', 'share', 'Friends of WODDI'], ['#/hq/support', 'inbox', 'Help and support requests'], ['#/hq/referrals', 'award', 'Top referrals'], ['#/hq/resignations', 'logout', 'Resignations'], ...comm.slice(1, -3).filter((x) => !x || x[0] !== '#/courses'), ['Administration'], ['#/staff', 'users', 'Staff and logins'], ['#/hq/demo', 'eye', 'WDOS demo (test as a volunteer)'], ['#/hq/logins', 'key', 'Leader logins'], ['#/voices', 'volume', 'Guide voices'], ['#/rules', 'sliders', 'System rules'], ['#/handoff', 'check', 'Handoff register'], ['#/hq/documents', 'book', 'Documents archive'], u.role === 'super_admin' ? ['#/legacy', 'book', 'Old WDOS records'] : null, ['#/coverage', 'chart', 'Digital coverage'], ['#/cases', 'eye', 'Confidential cases'], ['#/ai', 'spark', 'AI assistant'], ['#/integrations', 'link', 'Integrations'], ...comm.slice(-3)]);
  if (u.is_leader) return [['My leadership'], ['#/', 'grid', 'Dashboard'], ['#/repository', 'book', 'Leaders document repository'], ['#/my-role', 'award', 'My appointment'], u.seat && u.seat.level === 'chapter' ? ['#/members', 'users', 'My chapter members'] : ['#/leadmap', 'tree', 'Leaders in my area'], ['#/team', 'award', 'My leaders'], ['#/rooms', 'send', 'Groups'], ['#/leadmap/board', 'chart', 'Leaderboard'], ['#/chapters', 'grid', 'Chapters'], ['#/chapter-framework', 'grid', 'Chapter framework'], u.chapter || (u.seat && u.seat.level === 'chapter') ? ['#/chapter', 'users', 'My chapter'] : null, ['#/leadership', 'tree', 'Leadership'], ['#/structure', 'users', 'Who holds each seat'], ['#/referrals', 'route', 'Referral links'], ['#/onboarding', 'book', 'Onboarding'], ['Operations'], ['#/targets', 'award', 'Targets'], ['#/programmes', 'calendar', 'Programmes'], ['#/finance', 'book', 'Resource requests'], ['#/stakeholders', 'users', 'Stakeholders'], ['#/chapter-health', 'grid', 'Chapter health'], ['#/cohorts', 'award', 'Institute cohorts'], ['#/letters', 'send', 'Letters'], ['Work'], u.he_for_she ? null : ['#/reports', 'chart', 'Reports'], ['#/reporting', 'book', 'My reports'], ['#/tasks', 'tasks', 'Tasks'], ['#/meetings', 'calendar', 'Meetings'], ['#/meetings/requests', 'calendar', 'Video meetings'], ['#/live', 'camera', 'WDOS Live meetings'], ['#/calls', 'phone', 'Voice calls'], ['#/calendar', 'calendar', 'Annual calendar'], ...comm].filter(Boolean);
  return [['My network'], ['#/', 'grid', 'Home'], ['#/rooms', 'send', 'Groups'], u.journey ? ['#/journey', 'route', 'My seven-day journey'] : null, ['#/chapter', 'users', 'My chapter'], ['#/invite', 'send', 'My 3 referrals'], ['#/leadership', 'tree', 'Leadership'], u.zone_supervisor ? ['#/chapters', 'grid', 'My zone chapters'] : null, u.todo && u.todo.activation ? ['#/activation', 'route', 'My Activation'] : null, ['#/tasks', 'tasks', 'Tasks'], ['#/meetings', 'calendar', 'Meetings'], ['#/live', 'camera', 'WDOS Live meetings'], ['#/calendar', 'calendar', 'Annual calendar'], ['#/letters', 'send', 'Letters'], ...comm].filter(Boolean);
}
function markNav(path) {
  const first = '#/' + (path.split('/').filter(Boolean)[0] || '');
  [...shellEls.nav.querySelectorAll('a'), ...shellEls.tabbar.querySelectorAll('a')].forEach((a) => { if (a.getAttribute('href') === first) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
}
function buildShell() {
  clear(root); const u = app.user;
  const disc = u.network === 'WNNN' ? '/assets/logos/wnnn-disc.png' : '/assets/logos/wgmn-disc.png';
  const nav = h('nav', { class: 'nav', 'aria-label': 'Main' }, navItems().map((it) => it.length === 1 ? h('div', { class: 'nav__group', text: it[0] })
    : h('a', { href: it[0], 'data-tip': it[2] }, icon(it[1]), h('span', { text: it[2] }), it[0] === '#/notifications' ? h('i', { class: 'nav__count', hidden: true, 'data-unread': '' }) : null)));
  const shell = h('div', { class: 'shell' + (store.get('wdos.side', '') === 'min' ? ' is-min' : '') });
  const toggle = h('button', { class: 'side__toggle', type: 'button', 'aria-label': 'Collapse or expand the menu', onclick: () => { const min = shell.classList.toggle('is-min'); store.set('wdos.side', min ? 'min' : 'full'); toggle.setAttribute('aria-expanded', String(!min)); window.dispatchEvent(new Event('resize')); } }, icon('collapse'), h('span', { text: 'Collapse menu' }));
  toggle.setAttribute('aria-expanded', String(!shell.classList.contains('is-min')));
  const side = h('aside', { class: 'side', id: 'side' },
    h('div', { class: 'side__brand' }, h('img', { class: 'side__mark', src: u.is_hq ? '/assets/icons/icon-192.png' : disc, alt: '' }), h('div', { class: 'side__word' }, h('b', { text: 'WDOS' }), h('span', { text: u.is_hq ? 'WODDI Headquarters' : (u.network || '') + ' network' }))),
    nav,
    h('div', { class: 'side__motto' }, h('b', { text: 'No Woman Is Left Out' }), h('span', { text: 'Low-data · Chapter-first · Automated support' })),
    h('div', { class: 'side__foot' }, h('a', { class: 'side__me', href: '#/settings', style: 'color:inherit;text-decoration:none' }, avatar(u, 38), h('div', {}, h('b', { text: `${u.first_name} ${u.last_name}` }), h('small', { text: u.is_envoy ? (u.designation || t('WODDI Envoy')) : u.seat ? u.seat.title : u.is_hq ? (u.designation || 'WODDI HQ') : u.member_no || '' }))), toggle));
  const title = h('h1', {});
  const badge = h('i', { class: 'badge', hidden: true, 'data-unread': '' });
  const bellWrap = h('div', { style: 'position:relative' });
  const bell = h('button', { class: 'iconbtn', type: 'button', 'data-tour': 'bell', 'aria-label': 'Notifications', 'aria-haspopup': 'true', onclick: (e) => { e.stopPropagation(); togglePop(bellWrap, bellPanel); } }, icon('bell'), badge);
  bellWrap.append(bell);
  const meWrap = h('div', { style: 'position:relative' });
  meWrap.append(h('button', { class: 'iconbtn', type: 'button', 'aria-label': 'Your account', onclick: (e) => { e.stopPropagation(); togglePop(meWrap, mePanel); } }, avatar(u, 34)));
  const themeBtn = h('button', { class: 'iconbtn', type: 'button', 'aria-label': 'Switch between dark and light', onclick: () => { theme.toggle(); themeBtn.replaceChildren(icon(theme.get() === 'light' ? 'moon' : 'sun')); } }, icon(theme.get() === 'light' ? 'moon' : 'sun'));
  const page = h('div', { class: 'page', id: 'page' });
  /* v109.48: on a phone a page opened from another page has a back arrow, as in a native app */
  const backBtn = h('button', { class: 'iconbtn top__back', type: 'button', 'aria-label': 'Back', onclick: goBack }, icon('back'));
  const main = h('div', { class: 'main' },
    h('header', { class: 'top' }, h('button', { class: 'iconbtn top__menu', type: 'button', 'aria-label': 'Open the menu', 'aria-controls': 'side', onclick: () => shell.classList.add('nav-open') }, icon('menu')),
      backBtn, h('img', { class: 'top__brand', src: u.is_hq ? '/assets/icons/icon-192.png' : disc, alt: '' }), title, h('div', { class: 'grow' }),
      h('span', { class: 'top__desk' }, listenBtn(pageText, 'Listen to this page')), topLang(), h('span', { class: 'top__desk' }, themeBtn, bellWrap), meWrap),
    h('main', {}, installNudge(), page));
  /* On a phone the main destinations sit in a bar at the bottom, as in a native app. "More" opens the full menu. */
  const tabs = u.role === 'friend' ? [['#/', 'grid', 'Dashboard'], ['#/friend/share', 'share', 'Share'], ['#/notifications', 'bell', 'Alerts'], ['#/settings', 'sliders', 'Settings']]      // v109.140
    : u.is_envoy && u.envoy_form_needed ? [['#/', 'award', 'My form'], ['#/settings', 'sliders', 'Settings']] : u.is_envoy ? [['#/', 'grid', 'Dashboard'], ['#/calls', 'phone', 'Calls'], ['#/inbox', 'send', 'Messages'], ['#/notifications', 'bell', 'Alerts'], ['#/settings', 'sliders', 'Settings']]
    : u.is_hq ? [['#/', 'grid', 'Dashboard'], ['#/members', 'users', 'Members'], ['#/reporting', 'chart', 'Reporting'], ['#/notifications', 'bell', 'Alerts']]
    : u.is_leader ? [['#/', 'grid', 'Dashboard'], ['#/rooms', 'send', 'Groups'], ['#/tasks', 'tasks', 'Tasks'], ['#/reporting', 'chart', 'Reporting'], ['#/inbox', 'inbox', 'Messages']]
    : [['#/', 'grid', 'Home'], ['#/rooms', 'send', 'Groups'], ['#/chapter', 'users', 'Chapter'], ['#/messages', 'inbox', 'Messages'], ['#/notifications', 'bell', 'Alerts']];
  const tabbar = h('nav', { class: 'tabbar', 'aria-label': 'Quick menu' }, tabs.map((it) => h('a', { href: it[0], onclick: tabTap }, h('span', { class: 'tabbar__ico' }, icon(it[1], 22), it[0] === '#/notifications' ? h('i', { class: 'tabbar__n', hidden: true, 'data-unread': '' }) : null), h('span', { text: it[2] }))),
    h('button', { type: 'button', 'data-tour': 'more', 'aria-controls': 'side', onclick: () => shell.classList.add('nav-open') }, h('span', { class: 'tabbar__ico' }, icon('menu', 22)), h('span', { text: 'More' })));
  shell.append(side, h('div', { class: 'scrim', onclick: () => shell.classList.remove('nav-open') }), main, tabbar);
  root.append(shell);
  shellEls = { shell, nav, title, page, tabbar };
  paintUnread();
}
let openPop = null;
function closePop() { openPop?.remove(); openPop = null; popAnchor = null; }
let popAnchor = null;
/* On a phone the panel is a sheet at the bottom of the screen, so it hangs from the page itself: the frosted top bar would otherwise hold it inside its own 64 pixels. */
function togglePop(anchor, build) { const was = openPop && popAnchor === anchor; closePop(); if (was) return; openPop = build(); popAnchor = anchor; (window.matchMedia('(max-width: 900px)').matches ? document.body : anchor).append(openPop); }
document.addEventListener('click', (e) => { if (openPop && !openPop.contains(e.target)) closePop(); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { closePop(); shellEls?.shell.classList.remove('nav-open'); } });

function mePanel() {
  const u = app.user;
  return h('div', { class: 'pop menu', style: 'width:240px' }, h('div', { style: 'padding:10px 12px 12px;border-bottom:1px solid var(--line-soft);margin-bottom:6px' }, h('b', { text: `${u.first_name} ${u.last_name}` }), h('div', { class: 'faint', style: 'font-size:13px;overflow-wrap:anywhere', text: u.email })),
    h('a', { href: '#/settings', onclick: closePop }, icon('sliders', 18), 'Settings'),
    /* v109.48: on a phone these leave the top bar and live here */
    h('button', { type: 'button', class: 'm-only', onclick: () => { closePop(); if (window.speechSynthesis && speechSynthesis.speaking) { speechSynthesis.cancel(); return; } listenBtn(pageText, 'Listen to this page').click(); } }, icon('volume', 18), t(window.speechSynthesis && speechSynthesis.speaking ? 'Stop' : 'Listen to this page')),
    h('button', { type: 'button', class: 'm-only', onclick: () => { theme.toggle(); closePop(); } }, icon(theme.get() === 'light' ? 'moon' : 'sun', 18), t(theme.get() === 'light' ? 'Dark screen' : 'Light screen')),
    canInstall() ? h('button', { type: 'button', onclick: () => { closePop(); installApp(); } }, icon('download', 18), t('Install the WDOS app')) : null,
    h('button', { type: 'button', onclick: () => { closePop(); signOut(); } }, icon('logout', 18), 'Sign out'));
}
export function notifRow(n, onOpen) {
  return h('a', { class: 'nrow' + (n.read_at ? '' : ' is-new'), href: n.url || '#/notifications', onclick: () => { if (!n.read_at) api('/notifications/read', { ids: [n.id] }).then((r) => setUnread(r.unread)).catch(() => {}); onOpen && onOpen(); } },
    h('div', { class: 'nrow__ico' }, icon(kindIcon(n.kind), 18)), h('div', {}, h('b', { text: n.title }), n.body ? h('p', { text: n.body }) : null, h('time', { text: ago(n.created_at) })));
}
function bellPanel() {
  const list = h('div', { class: 'pop__list' }, h('div', { style: 'padding:8px 16px' }, Array.from({ length: 3 }, () => h('div', { class: 'sk sk--line', style: 'height:44px;margin:10px 0' }))));
  const pop = h('div', { class: 'pop', role: 'dialog', 'aria-label': 'Notifications' }, h('div', { class: 'pop__head' }, h('b', { text: 'Notifications' }),
    h('button', { class: 'btn btn--ghost btn--s', type: 'button', onclick: async () => { const r = await api('/notifications/read', {}); setUnread(r.unread); list.querySelectorAll('.is-new').forEach((x) => x.classList.remove('is-new')); } }, 'Mark all read')), list,
    h('div', { style: 'padding:10px 16px;text-align:center' }, h('a', { href: '#/notifications', onclick: closePop, text: 'See all notifications' })));
  api('/notifications').then((r) => { clear(list); setUnread(r.unread);
    if (!r.items.length) list.append(empty('bell', 'Nothing yet', 'Announcements, appointments and reminders will appear here.'));
    else r.items.slice(0, 8).forEach((n) => list.append(notifRow(n, closePop)));
  }).catch((e) => { clear(list); list.append(empty('x', 'Could not load', e.message)); });
  return pop;
}

/* ------------------------------------------------- in-app notifications -- */
function paintUnread() { document.querySelectorAll('[data-unread]').forEach((b) => { b.hidden = app.unread < 1; b.textContent = app.unread > 99 ? '99+' : String(app.unread); }); if (navigator.setAppBadge) (app.unread ? navigator.setAppBadge(app.unread) : navigator.clearAppBadge()).catch(() => {}); }
export function setUnread(n) { app.unread = Number(n) || 0; paintUnread(); }
let pulseTimer = null;
async function pulse(announce = true) {
  if (!app.user || document.hidden) return;
  try {
    const r = await api('/notifications/pulse?after=' + app.latest);
    setUnread(r.unread);
    if (announce && app.latest) r.fresh.slice().reverse().forEach((n) => toast(n.title, n.body, 'info', () => go(n.url || '#/notifications')));
    if (announce && app.latest && r.fresh.length) chime();
    if (r.fresh.length) window.dispatchEvent(new CustomEvent('wdos:notified', { detail: r.fresh }));
    app.latest = Math.max(app.latest, r.latest);
  } catch { /* offline or signed out: the next tick tries again */ }
}
function startPulse() { stopPulse(); app.latest = 0; pulse(false); pulseTimer = setInterval(pulse, 25000); if (app.user && (app.user.is_hq || app.user.is_leader || app.user.can_call)) import('./pages/calls.js').then((m) => m.ringWatch()).catch(() => {}); if (app.user && (app.user.is_hq || app.user.is_leader || app.user.is_envoy)) import('./assistant.js').then((m) => m.mountAssistant()).catch(() => {}); }   // v109.13: incoming voice calls
function stopPulse() { clearInterval(pulseTimer); pulseTimer = null; app.unread = 0; }
document.addEventListener('visibilitychange', () => { if (!document.hidden) pulse(); });
navigator.serviceWorker?.addEventListener('message', (e) => {
  if (e.data?.type === 'wdos:push') pulse();                       // a push landed while the app is open: refresh the bell now
  if (e.data?.type === 'wdos:new-build') { try { if (sessionStorage.getItem('wdos.build') !== e.data.build) { sessionStorage.setItem('wdos.build', e.data.build); location.reload(); } } catch { /* ignore */ } }
});
// v109.45: the server says her envoy form comes first: show it
window.addEventListener('wdos:envoy-form', () => { if (app.user && app.user.is_envoy && !app.user.envoy_form_needed) { app.user.envoy_form_needed = true; reshell(); } });
window.addEventListener('wdos:signed-out', () => { if (app.user) { app.user = null; shellEls = null; stopPulse(); toast('You have been signed out', 'Sign in again to continue.', 'bad'); go('#/login'); } });

/* ------------------------------------------------------------------ boot -- */
ambience.paint();   // v109.40: the phone's top bar takes the room's colour
window.addEventListener('hashchange', render);
(async function boot() {
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});
  await i18n.load(i18n.saved());
  try {
    const [cfg, me] = await Promise.all([api('/config'), api('/me')]);
    app.config = cfg; app.user = me.user; app.twoStep = me.user ? null : (me.two_step || null);
    if (app.user) { pushSync(cfg.vapid); reportTz(); }    // v109.53: her phone's time zone, for meeting times in her own time
    await followAccountLanguage();
  } catch (e) {
    clear(root).append(h('div', { class: 'public' }, h('div', { class: 'signin' }, h('div', { class: 'card' }, empty('x', 'WDOS cannot start', e.message, h('button', { class: 'btn', onclick: () => location.reload() }, 'Reload'))))));
    return;
  }
  if (app.user) startPulse();
  render(); afterSignIn();
})();
