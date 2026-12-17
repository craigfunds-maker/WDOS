# v109.118 (Azeez, 17 Dec 2026: "a lot of volunteer leaders seem to be stuck with onboarding progress"): on a phone screen, a leader
# can finish step 1 by scrolling the whole screen; a reload keeps her reading and her time; step 2 opens the page in the same tab with
# "Back to my onboarding", and the step stays opened when she returns. Uses the live step list (synthetic leader). Needs livesteps.sql loaded.
import subprocess
def clear(pg):
  seen=[]
  for _ in range(8):
    d=pg.locator('[role=dialog][aria-modal=true]')
    vis=[i for i in range(d.count()) if d.nth(i).is_visible()]
    if not vis: return seen
    dl=d.nth(vis[0]); seen.append(dl.get_attribute('aria-label'))
    for t in ['Not now','Later','Close','Skip','No thanks','Done','OK']:
      bt=dl.get_by_role('button',name=t)
      if bt.count(): bt.first.click(); pg.wait_for_timeout(700); break
    else:
      print('no dismiss in', seen[-1], dl.inner_text()[:200]); return seen
  return seen

from playwright.sync_api import sync_playwright
J="""()=>{const sec=[...document.querySelectorAll('section.card')].find(s=>[...s.querySelectorAll('.tag')].some(t=>/^Step /.test(t.textContent))); if(!sec) return null; const b=sec.querySelector(':scope > .card__body > div:last-child > button'); return {step:sec.querySelector('.tag').textContent, title:sec.querySelector('h2').textContent, btn:b?b.textContent+(b.disabled?' [off]':''):null}}"""
CLICK="""()=>{const sec=[...document.querySelectorAll('section.card')].find(s=>[...s.querySelectorAll('.tag')].some(t=>/^Step /.test(t.textContent))); sec.querySelector(':scope > .card__body > div:last-child > button').click()}"""
with sync_playwright() as p:
  b=p.chromium.launch(executable_path='/usr/bin/google-chrome'); c=b.new_context(viewport={'width':390,'height':800},is_mobile=True,has_touch=True,base_url='http://localhost:8080')
  c.request.post('/api/auth/login',data={'email':'leader@test.local','password':'leader-pass-1'},headers={'X-WDOS':'1'})
  pg=c.new_page(); pg.goto('/#/onboarding'); pg.wait_for_timeout(4500); clear(pg)
  st=lambda: pg.evaluate(J)
  r=st(); assert r['btn'].startswith('Read to the end'), r; print('PASS step 1 opens and waits for reading')
  pg.evaluate("()=>document.querySelectorAll('.doc__scroll').forEach(s=>s.style.maxHeight='none')"); pg.wait_for_timeout(300)
  pg.evaluate("()=>window.scrollTo(0, document.body.scrollHeight)"); pg.wait_for_timeout(1500)
  r=st(); assert r['btn'].startswith('Next (') and r['step']=='Step 1 of 8', r; print('PASS scrolling the whole screen counts as reading to the end')
  pg.reload(); pg.wait_for_timeout(4500); clear(pg)
  r=st(); assert r['btn'].startswith('Next ('), r; print('PASS a reload keeps her reading and her time')
  pg.evaluate("()=>{for (const k of Object.keys(localStorage)) if (k.startsWith('wdos.ob.') && k.endsWith('.role')) { const o=JSON.parse(localStorage.getItem(k)); o.start-=100000; localStorage.setItem(k, JSON.stringify(o)); }}")
  pg.reload(); pg.wait_for_timeout(4500); clear(pg); r=st(); assert r['btn']=='Next', r
  pg.evaluate(CLICK); pg.wait_for_timeout(3000); clear(pg)
  r=st(); assert r['step']=='Step 2 of 8' and r['btn'].startswith('Open the page first'), r; print('PASS step 1 saved')
  pg.get_by_role('link', name='Open the page').first.click(); pg.wait_for_timeout(3500); clear(pg)
  assert pg.url.endswith('#/structure') and pg.get_by_role('link', name='Back to my onboarding').count()==1; print('PASS step 2 opens the page in the same tab, with Back to my onboarding')
  pg.get_by_role('link', name='Back to my onboarding').first.click(); pg.wait_for_timeout(3500); clear(pg)
  r=st(); assert r['step']=='Step 2 of 8' and not r['btn'].startswith('Open the page first'), r; print('PASS back on onboarding, the page counts as opened')
  pg.wait_for_timeout(14000); r=st(); assert r['btn']=='Next', r
  pg.evaluate(CLICK); pg.wait_for_timeout(3000); clear(pg); r=st(); assert r['step']=='Step 3 of 8', r; print('PASS step 2 saved, on to step 3')
  b.close()
print('FAILURES 0')
