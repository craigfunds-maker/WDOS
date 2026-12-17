# v109.120 (Azeez, 17 Dec 2026: "make the onboarding very easy, something they can finish in a go … encourage them, a little joke"):
# on a phone screen a leader taps through all eight live steps without waiting, sees her name, the key points, her reporting line on
# the step itself, a one-tap declaration, encouragement after each step and a celebration at the end. Then her repository opens.
# Uses the live step list (t169_livesteps.sql) and a synthetic leader.
from playwright.sync_api import sync_playwright
import subprocess, time
bad = 0
def chk(n, c, e=''):
    global bad
    print(('PASS ' if c else 'FAIL ') + n, '' if c else str(e)[:300]); bad += 0 if c else 1
def clear(pg):
    for _ in range(8):
        d = pg.locator('[role=dialog][aria-modal=true]'); vis = [i for i in range(d.count()) if d.nth(i).is_visible()]
        if not vis: return
        dl = d.nth(vis[0])
        for t in ['Not now', 'Later', 'Close', 'Skip']:
            b = dl.get_by_role('button', name=t)
            if b.count(): b.first.click(); pg.wait_for_timeout(500); break
        else: return
CARD = """()=>{const s=[...document.querySelectorAll('section.card')].find(x=>[...x.querySelectorAll('.tag')].some(t=>/^Step /.test(t.textContent))); if(!s) return null; return {step:s.querySelector('.tag').textContent, title:s.querySelector('h2').textContent, text:s.innerText}}"""
with sync_playwright() as p:
    b = p.chromium.launch(executable_path='/usr/bin/google-chrome'); c = b.new_context(viewport={'width': 390, 'height': 800}, is_mobile=True, has_touch=True, base_url='http://localhost:8080')
    c.request.post('/api/auth/login', data={'email': 'leader@test.local', 'password': 'leader-pass-1'}, headers={'X-WDOS': '1'})
    pg = c.new_page(); pg.goto('/#/onboarding'); pg.wait_for_timeout(4000); clear(pg)
    head = pg.evaluate("()=>document.querySelector('h2.display').textContent")
    chk('she is greeted by name', head.startswith('Welcome, '), head)
    t0 = time.time(); cheers = []; seen = []
    for i in range(10):
        cur = pg.evaluate(CARD)
        if not cur: break
        seen.append(cur['title'])
        if 'Conflict' in cur['title']: pg.get_by_role('button', name='I have no conflict of interest').click()
        elif 'reporting line' in cur['title']:
            chk('her reporting line is on the step itself', 'You report to' in cur['text'] or 'WODDI HQ' in cur['text'], cur['text'][:300])
            pg.get_by_role('button', name='Yes, that is my reporting line').click()
        else:
            if i == 0: chk('a reading step shows the key points, with the full document optional', 'In short' in cur['text'] and 'Read the full document (optional)' in cur['text'], cur['text'][:300])
            btn = pg.get_by_role('button', name='Got it, next step')
            if not btn.count(): btn = pg.get_by_role('button', name='Finish my onboarding')
            chk(f'step {i+1} can be done at once (nothing to wait for)', btn.first.is_enabled())
            btn.first.click()
        pg.wait_for_timeout(1800); clear(pg)
        msg = pg.evaluate("()=>{const n=document.querySelector('.card.nudge[role=status] b'); return n?n.textContent:''}")
        if msg: cheers.append(msg)
    chk('all eight steps done in one go, in well under two minutes', len(seen) == 8 and time.time() - t0 < 120, (len(seen), round(time.time() - t0)))
    chk('a word of encouragement and a light joke after the steps', len(set(cheers)) >= 5, cheers)
    end = pg.evaluate("()=>document.body.innerText")
    chk('a celebration at the end, by name', 'You are fully onboarded' in end and 'Congratulations, ' in end, end[:200])
    pg.screenshot(path='/tmp/ob_done.png')
    pg.goto('/#/repository'); pg.wait_for_timeout(3000); clear(pg)
    rp = pg.evaluate("()=>document.body.innerText")
    chk('her Leaders document repository opens', 'your documents' in rp or 'Leaders document repository' in rp, rp[:300])
    b.close()
done = subprocess.run(['mariadb', '--socket=/tmp/mdb.sock', '-uroot', 'wdos', '-N', '-e', "select count(*) from onboarding_progress p join users u on u.id=p.user_id where u.email='leader@test.local'"], capture_output=True, text=True).stdout.strip()
chk('all eight steps are saved', done == '8', done)
print('FAILURES', bad)
