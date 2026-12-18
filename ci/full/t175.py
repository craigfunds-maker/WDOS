# v109.122 in a browser: polls (host launches, a guest answers, results), breakout rooms (host makes two rooms, opens them, a
# participant is moved and told, the host closes them), recording (the host records a few seconds; the file is on the meeting
# page with a player), delete a meeting with the two-tap button, and the WDOS demo page (make the demo, open a demo dashboard,
# the demo banner, back to HQ). The relay is a stand-in, so no real picture flows. Synthetic people only.
from playwright.sync_api import sync_playwright
import subprocess, time, os, requests
bad = 0
def chk(n, c, e=''):
    global bad
    print(('PASS ' if c else 'FAIL ') + n, '' if c else str(e)[:300]); bad += 0 if c else 1
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 ADMIN_KEY=t175 CF_SFU_APP_ID=testapp CF_SFU_APP_TOKEN=test-sfu-token CF_SFU_API=http://127.0.0.1:8099/v1; exec php -d post_max_size=24M -S 127.0.0.1:8081 /home/claude/router.php >/tmp/php81.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8081'; B=O+'/api'; H={'X-WDOS':'1'}
SHOTS='/tmp/t175'; os.makedirs(SHOTS, exist_ok=True)
errors=[]
try:
  sql("delete from login_attempts")
  hq=requests.Session(); hq.headers.update(H); assert hq.post(B+'/auth/login',json={'email':'hq@test.local','password':'hq-password-1'}).ok
  sql("insert into privacy_switches (feature,country_code,state,updated_at) values ('email_tracking','','on',utc_timestamp()),('reminders','','on',utc_timestamp()),('recording','','on',utc_timestamp()),('ai_minutes','','on',utc_timestamp()) on duplicate key update state='on'")      # v109.126: these features are off unless HQ switches them on
  m=hq.post(B+'/hq/live/instant',json={'kind':'video','audience':['leaders:WGMN'],'waiting_room':0,'allow_guests':1}).json()['meeting']
  with sync_playwright() as p:
    br = p.chromium.launch(args=['--use-fake-ui-for-media-stream','--use-fake-device-for-media-stream','--autoplay-policy=no-user-gesture-required'])
    def ctx(session=None, mobile=False):
      c = br.new_context(viewport={'width':390,'height':844} if mobile else {'width':1280,'height':800}, permissions=['camera','microphone'])
      if session: c.add_cookies([{'name':k,'value':v,'url':O} for k,v in session.cookies.get_dict().items()])
      return c
    def watch(pg): pg.on('pageerror', lambda e: errors.append(str(e)))
    A=ctx(hq).new_page(); watch(A); A.goto(O+'/#/meet/'+m['code']); A.wait_for_selector('.lvj__join'); A.click('.lvj__join'); A.wait_for_selector('.lv__bar', timeout=12000)
    chk('the host has Polls, Breakout rooms and Record on the toolbar', all(A.locator(f'.lv__btn:has-text("{x}")').count()==1 for x in ['Polls','Breakout rooms','Record']), A.inner_text('.lv__bar'))
    G=ctx(None).new_page(); watch(G); G.goto(O+'/#/meet/'+m['code']+'?pwd='+m['passcode']); G.wait_for_selector('.lvj__join')
    G.fill('input[placeholder="Your full name"]','Guest Voter'); G.click('.lvj__join'); G.wait_for_selector('.lv__bar', timeout=12000); G.wait_for_timeout(2000)
    chk('a participant has Polls but not Breakout rooms or Record', G.locator('.lv__btn:has-text("Polls")').count()==1 and not G.locator('.lv__btn:has-text("Breakout rooms")').is_visible() and not G.locator('.lv__btn:has-text("Record")').is_visible())
    # polls
    A.click('.lv__btn:has-text("Polls")'); A.wait_for_selector('.lv__panel >> text=New poll')
    A.fill('.lv__panel input[placeholder="Question"]','Which day suits the outreach?')
    ins=A.locator('.lv__panel input[placeholder^="Answer"]'); ins.nth(0).fill('Friday'); ins.nth(1).fill('Saturday')
    A.click('.lv__panel button:has-text("Launch now")'); A.wait_for_timeout(800); A.screenshot(path=SHOTS+'/1-host-poll.png')
    G.wait_for_selector('.lv__panel >> text=Which day suits the outreach?', timeout=8000)
    chk('the poll opens on the participant\'s screen by itself', True); G.screenshot(path=SHOTS+'/2-guest-poll.png')
    G.click('.lv__panel label:has-text("Saturday")'); G.click('.lv__panel button:has-text("Submit")'); G.wait_for_timeout(1500)
    A.click('.lv__panel button:has-text("End poll")'); A.wait_for_timeout(1000)
    chk('the host sees the results', '1 (100%)' in A.inner_text('.lv__panel'), A.inner_text('.lv__panel')[:400])
    A.click('.lv__panel button:has-text("Share results")'); G.wait_for_timeout(3500)
    chk('shared results reach the participant', '1 (100%)' in G.inner_text('.lv__panel'), G.inner_text('.lv__panel')[:300])
    # breakout rooms
    A.click('.lv__btn:has-text("Breakout rooms")'); A.wait_for_selector('.lv__panel button:has-text("Make the rooms")', timeout=6000)
    A.locator('.lv__panel input[type=number]').fill('2'); A.locator('.lv__panel select').select_option('manual'); A.click('.lv__panel button:has-text("Make the rooms")')
    A.wait_for_selector('.lv__panel button:has-text("Open all rooms")', timeout=6000)
    A.locator('.lv__panel .lv__person select').first.select_option(label='Room 1'); A.wait_for_timeout(800); A.screenshot(path=SHOTS+'/3-host-breakout.png')
    A.click('.lv__panel button:has-text("Open all rooms")'); G.wait_for_timeout(4000)
    gt=G.inner_text('body'); chk('the participant is told and moved to her room', 'Breakout rooms are open' in gt or 'moved you to' in gt, gt[-400:])
    A.wait_for_timeout(1500); chk('the host, in the main room, no longer sees her tile', A.locator('.lv__tile:not(.is-me)').count()==0, A.locator('.lv__tile').count())
    A.click('.lv__panel button:has-text("Close all rooms")'); G.wait_for_timeout(2500)
    chk('the participant sees the closing countdown', 'Breakout rooms close in' in G.inner_text('body'))
    G.screenshot(path=SHOTS+'/4-guest-countdown.png')
    # recording (closing the rooms takes 60 s; record meanwhile)
    A.click('.lv__btn:has-text("Record")'); A.wait_for_timeout(3000)
    chk('everyone sees that the meeting is recorded', G.locator('.lv__recording').is_visible() or 'started recording' in G.inner_text('body'))
    A.wait_for_timeout(9000); A.click('.lv__btn:has-text("Stop recording")'); A.wait_for_timeout(4000)
    rec=sql(f"select concat(status,'/',bytes) from live_recordings where meeting_id={m['id']} order by id desc limit 1")
    chk('the recording is kept on the server', rec.startswith('done/') and int(rec.split('/')[1])>10000, rec)
    A.wait_for_timeout(52000); chk('after the countdown everyone is back in the main room', A.locator('.lv__tile:not(.is-me)').count()==1, A.locator('.lv__tile').count())
    A.click('.lv__btn:has-text("End")'); A.wait_for_timeout(800)
    A.click('text=End meeting for all'); A.wait_for_timeout(800)
    if A.locator('button:has-text("End the meeting for everyone")').count(): A.click('button:has-text("End the meeting for everyone")')
    A.wait_for_timeout(2500)
    # the meeting page
    A.goto(O+f"/#/live/{m['id']}"); A.wait_for_selector('text=Recordings (1)', timeout=10000); A.wait_for_timeout(1500)
    chk('the meeting page has the recording with a player and Download', A.locator('video[src*="/api/live/recording/"]').count()==1 and A.locator('a:has-text("Download")').count()>=1)
    chk('and the poll results', 'Which day suits the outreach?' in A.inner_text('body'))
    A.screenshot(path=SHOTS+'/5-meeting-page.png', full_page=True)
    dur=A.evaluate("(async()=>{const v=document.querySelector('video[src*=\"/api/live/recording/\"]'); for(let i=0;i<40&&v.readyState<1;i++) await new Promise(r=>setTimeout(r,250)); return v.readyState})()")
    chk('the recording opens in the player', dur>=1, dur)
    b=A.locator('button:has-text("Delete this meeting")').element_handle(); b.click(); A.wait_for_timeout(300)
    chk('delete asks for a second tap, not a pop-up', 'Tap again' in b.inner_text() and sql(f"select count(*) from live_meetings where id={m['id']}")=='1')
    b.click(); A.wait_for_timeout(2500)
    chk('the second tap deletes the meeting and its recording', sql(f"select count(*) from live_meetings where id={m['id']}")=='0' and sql(f"select count(*) from live_recordings where meeting_id={m['id']}")=='0')
    # the WDOS demo page
    A.goto(O+'/#/hq/demo'); A.wait_for_selector('button:has-text("Make the demo")', timeout=10000); A.screenshot(path=SHOTS+'/6-demo-empty.png')
    A.click('button:has-text("Make the demo")'); A.wait_for_selector('text=Open Mfon', timeout=15000)
    t=A.inner_text('body'); chk('six demo accounts are listed with their demo designations', all(f'Open {n}' in t for n in ['Founder','Azeez','Mfon','Ayo','Chibuzor','Prince']) and '(Demo)' in t, t[:600])
    A.screenshot(path=SHOTS+'/7-demo-accounts.png', full_page=True)
    A.click('button:has-text("Open Mfon")'); A.wait_for_timeout(4000)
    for _ in range(3):
      if A.locator('button:has-text("Not now")').count(): A.click('button:has-text("Not now")'); A.wait_for_timeout(400)
    t=A.inner_text('body'); chk('HQ is now inside Mfon\'s demo dashboard, with the demo banner', 'you are using WDOS as Mfon' in t and A.locator('button:has-text("Back to HQ")').count()==1, t[:400])
    A.screenshot(path=SHOTS+'/8-demo-dashboard.png')
    # the demo banner itself says "WDOS demo", so wait for the HQ demo page's own list, not for that text
    A.click('button:has-text("Back to HQ")')
    try: A.wait_for_selector('button:has-text("Open Mfon")', timeout=15000)
    except Exception: pass
    chk('Back to HQ returns to the HQ account on the demo page', 'Open Mfon' in A.inner_text('body') and A.locator('button:has-text("Back to HQ")').count()==0)
    A.click('button:has-text("Make logins for all testers")'); A.wait_for_selector('text=Logins to send to the testers', timeout=10000); A.wait_for_timeout(600)
    cards=A.locator('a:has-text("Send on WhatsApp")'); href=cards.first.get_attribute('href') or ''
    from urllib.parse import unquote
    chk('six logins are shown, each with a WhatsApp message holding the email and password', cards.count()==6 and '@wdos-demo.test' in unquote(href) and 'Password: ' in unquote(href), (cards.count(), unquote(href)[:200]))
    A.context.grant_permissions(['clipboard-read','clipboard-write']); A.click('button:has-text("Copy all the logins")'); A.wait_for_timeout(400)
    clip=A.evaluate("navigator.clipboard.readText()")
    chk('Copy all puts every login on the clipboard', clip.count('@wdos-demo.test')==6 and clip.count('Password: ')==6, clip[:200])
    A.screenshot(path=SHOTS+'/9-demo-logins.png', full_page=True)
    chk('no card says Invalid Date', 'Invalid Date' not in A.inner_text('body'))
    A.click('button:has-text("Make logins for all testers")'); A.wait_for_timeout(300)
    chk('making them again asks for a second tap (logins already sent stop working)', 'Tap again' in A.inner_text('body'))
    br.close()
  chk('no page errors', not errors, errors[:3])
  errs=[l for l in open('/tmp/php81.log').read().splitlines() if 'PHP Warning' in l or 'Fatal' in l]; chk('no PHP warnings', not errs, errs[:3])
finally:
  sql("delete from users where is_demo=1"); os.killpg(srv.pid, 15)
print('FAILURES', bad); raise SystemExit(1 if bad else 0)
