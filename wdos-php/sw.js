/* WDOS service worker: installable offline shell + push notifications.
 * Bump BUILD with every release. The page reloads itself once per build. */
const BUILD = 'v109.132';
const CACHE = 'wdos-' + BUILD;
const SHELL = ['/', '/index.html', '/manifest.json', '/assets/css/app.css', '/assets/favicon.svg',
  '/assets/fonts/inter-latin-wght-normal.woff2', '/assets/fonts/fraunces-latin-wght-normal.woff2',
  '/assets/logos/woddi.png', '/assets/logos/woddi-disc.png', '/assets/logos/wgmn-disc.png', '/assets/logos/wnnn-disc.png', '/assets/icons/icon-192.png', '/assets/icons/woddi-notify-192.png', '/assets/logos/woddi-email.png',
  '/js/app.js', '/js/api.js', '/js/ui.js', '/js/livecard.js', '/js/pages/live.js', '/js/live/room.js', '/assets/css/live.css', '/js/charts.js', '/js/install.js', '/js/tz.js', '/js/flier.js', '/js/flierfix.js', '/assets/icons/apple-touch-icon-180.png',
  '/js/pages/welcome.js', '/js/pages/joincohort.js', '/js/pages/tv.js', '/js/cohortdrive.js', '/js/pages/login.js', '/js/pages/hq.js', '/js/hqreport.js', '/js/pages/members.js', '/js/pages/announcements.js', '/js/annplus.js', '/js/pages/engagement.js',
  '/js/pages/leader.js', '/js/pages/home.js', '/js/pages/notifications.js', '/js/pages/settings.js', '/js/pages/reporting.js', '/js/pages/tasks.js', '/js/pages/messages.js', '/js/pages/library.js', '/js/pages/help.js', '/js/pages/voices.js', '/js/pages/staff.js', '/js/pages/cases.js', '/js/pages/calendar.js', '/js/pages/coverage.js', '/js/pages/handoff.js', '/js/pages/journey.js', '/js/pages/community.js', '/js/pages/leadership.js', '/js/pages/reports.js', '/js/pages/communications.js', '/js/pages/institute.js', '/js/pages/integrations.js', '/js/pages/invite.js', '/js/pages/chapter.js', '/js/pages/chapters.js', '/js/pages/rules.js', '/js/pages/meetings.js', '/js/pages/structure.js', '/js/pages/onboarding.js', '/js/pages/referrals.js', '/js/pages/activation.js', '/js/goodmother.js', '/js/goodmother_world.js', '/js/pages/calls.js', '/js/pages/meetreq.js', '/js/pushnudge.js', '/js/pages/inspiration.js', '/js/pages/documents.js', '/js/pages/seattracker.js', '/js/pages/staffinvite.js', '/js/opsui.js', '/js/staffsec.js', '/js/pages/command.js', '/js/pages/targets.js', '/js/pages/programmes.js', '/js/pages/finance.js', '/js/pages/impact.js', '/js/pages/stakeholders.js', '/js/pages/readiness.js', '/js/pages/myrole.js', '/js/pages/quality.js', '/js/pages/chapterhealth.js', '/js/pages/letters.js', '/js/pages/cohorts.js', '/js/pages/adoption.js', '/js/pages/register.js', '/js/pages/twostep.js', '/js/pages/privacyhq.js', '/js/pages/watch.js', '/js/pages/campaigns.js'];

self.addEventListener('install', (e) => { e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL.map((u) => new Request(u, { cache: 'reload' })))).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    // v109.114: an older build's copy is removed, and a file is only ever read from this build's copy (see fetch)
    const had = (await caches.keys()).filter((k) => k.startsWith('wdos-') && k !== CACHE);
    await Promise.all(had.map((k) => caches.delete(k)));
    await self.clients.claim();
    if (had.length) (await self.clients.matchAll({ type: 'window' })).forEach((c) => c.postMessage({ type: 'wdos:new-build', build: BUILD }));
  })());
});
self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin || url.pathname.startsWith('/api/')) return;   // the API is never cached
  if (e.request.mode === 'navigate') { e.respondWith(fetch(e.request).catch(() => caches.match('/index.html'))); return; }
  e.respondWith(caches.open(CACHE).then((c) => c.match(e.request)).then((hit) => hit || fetch(e.request, /\.(js|json|css)$/.test(url.pathname) ? { cache: 'no-cache' } : {}).then((res) => {   // code and texts are checked with the server, never taken from a stale browser copy

    if (res.ok && (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/js/'))) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(e.request, copy)); }
    return res;
  })));
});

self.addEventListener('push', (e) => {
  e.waitUntil((async () => {
    let d = null;
    try { d = e.data ? e.data.json() : null; } catch { d = null; }
    if (!d || !d.title) {   // a push with no readable body: ask the server what it was
      try { const r = await fetch('/api/push/latest', { credentials: 'same-origin', headers: { 'X-WDOS': '1' } }); d = (await r.json()).item; } catch { d = null; }
    }
    d = d || { title: 'WDOS', body: 'You have a new notification.', url: '#/notifications' };
    // v109.59: a meeting notice stays on the screen until she acts, buzzes longer, and opens the meeting in WDOS (so joining is recorded)
    const urgent = !!d.urgent;
    await self.registration.showNotification(d.title, { body: d.body || '', icon: '/assets/icons/woddi-notify-192.png', image: d.image || undefined, badge: '/assets/icons/icon-192.png', tag: d.id ? 'wdos-' + d.id : undefined, renotify: !!d.id, silent: false,
      requireInteraction: urgent, vibrate: urgent ? [400, 150, 400, 150, 400, 150, 700] : [200, 100, 200, 100, 300], actions: urgent ? [{ action: 'open', title: 'Open the meeting' }] : undefined, data: { url: d.url || '#/notifications' } });
    (await self.clients.matchAll({ type: 'window' })).forEach((c) => c.postMessage({ type: 'wdos:push' }));
  })());
});
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const target = '/' + (e.notification.data?.url || '#/notifications');
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const w of wins) { if (new URL(w.url).origin === location.origin) { await w.focus(); return w.navigate ? w.navigate(target) : null; } }
    return self.clients.openWindow(target);
  })());
});
