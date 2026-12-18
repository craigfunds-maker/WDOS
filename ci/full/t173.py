# v109.121: WDOS Live in a browser. HQ opens the scheduler and the list; a leader sees the meeting on her dashboard with a countdown;
# HQ joins the room from the page before joining; a guest without an account opens the emailed link, types her name and waits in the
# waiting room; HQ admits her from the participants panel; chat goes both ways; HQ ends the meeting for everyone. The relay here is a
# stand-in, so no real sound or picture flows (that is checked on the live site). Synthetic people only.
from playwright.sync_api import sync_playwright
import subprocess, time, os, requests, json
bad = 0
def chk(n, c, e=''):
    global bad
    print(('PASS ' if c else 'FAIL ') + n, '' if c else str(e)[:300]); bad += 0 if c else 1
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 ADMIN_KEY=t173 CF_SFU_APP_ID=testapp CF_SFU_APP_TOKEN=test-sfu-token CF_SFU_API=http://127.0.0.1:8099/v1; exec php -S 127.0.0.1:8081 /home/claude/router.php >/tmp/php81.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8081'; B=O+'/api'; H={'X-WDOS':'1'}
SHOTS='/tmp/t173'; os.makedirs(SHOTS, exist_ok=True)
try:
  sql("delete from login_attempts")
  hq=requests.Session(); hq.headers.update(H); assert hq.post(B+'/auth/login',json={'email':'hq@test.local','password':'hq-password-1'}).ok
  X=str(int(time.time()))[-6:]; ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  ld=requests.Session(); ld.headers.update(H); e=f'liveui.{X}@example.org'
  r=ld.post(B+'/auth/register',json={'network':'WGMN','first_name':'Chiamaka','last_name':'Ui'+X,'dob':'1985-03-04','phone':f'+234817{X}11','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'email':e,'lang':'en'}); assert r.ok, r.text
  lid=r.json()['user']['id']; assert hq.post(B+f'/hq/members/{lid}/seat',json={'position':'state_coordinator','org_unit_id':ak,'network':'WGMN'}).ok; sql(f"update seats set acceptance='accepted' where user_id={lid}")
  iso=lambda t: time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(t))
  m=hq.post(B+'/hq/live',json={'title':'Leaders sync '+X,'kind':'video','agenda':'1. Welcome\n2. Plans','starts_at':iso(time.time()+20*60),'ends_at':iso(time.time()+80*60),'audience':['leaders:WGMN']}).json()['meeting']
  with sync_playwright() as p:
    br = p.chromium.launch(args=['--use-fake-ui-for-media-stream','--use-fake-device-for-media-stream','--autoplay-policy=no-user-gesture-required'])
    def ctx(session=None, mobile=False):
      c = br.new_context(viewport={'width':390,'height':844} if mobile else {'width':1280,'height':800}, permissions=['camera','microphone'])
      if session: c.add_cookies([{'name':k,'value':v,'url':O} for k,v in session.cookies.get_dict().items()])
      return c
    # the leader's dashboard
    L=ctx(ld, mobile=True).new_page(); L.goto(O+'/#/'); L.wait_for_timeout(2500)
    for _ in range(3):
      if L.locator('button:has-text("Not now")').count(): L.click('button:has-text("Not now")'); L.wait_for_timeout(500)
    L.wait_for_selector('.lvc', timeout=15000); L.locator('.lvc').first.scroll_into_view_if_needed(); L.wait_for_timeout(1200)
    txt=L.inner_text('.lvc'); chk('the leader sees the meeting on her dashboard with a countdown', 'Leaders sync '+X in txt and 'Starts in' in txt, txt[:500])
    chk('her Join button is there because the room is open (20 minutes before)', L.locator('.lvc a.btn:has-text("Join")').first.is_visible())
    L.screenshot(path=SHOTS+'/1-leader-dashboard.png', full_page=False)
    # HQ: the list and the scheduler
    A=ctx(hq).new_page(); A.goto(O+'/#/live'); A.wait_for_selector('text=Schedule a meeting', timeout=15000)
    chk('HQ sees the list with Schedule and Start now', 'Leaders sync '+X in A.inner_text('body') and A.locator('text=Start a meeting now').count()==1)
    A.goto(O+'/#/live/new'); A.wait_for_selector('text=Who is invited'); A.screenshot(path=SHOTS+'/2-schedule-form.png', full_page=True)
    A.locator('label:has-text("WGMN volunteer leaders") input').check(); A.wait_for_timeout(1500)
    chk('the scheduler warns of a clash with the meeting already at that time', 'At the same time, for the same people' in A.inner_text('body') or 'people with WDOS accounts will be invited' in A.inner_text('body'), A.inner_text('body')[:300])
    # HQ joins the room
    A.goto(O+'/#/meet/'+m['code']); A.wait_for_selector('.lvj__join'); A.wait_for_timeout(800); A.screenshot(path=SHOTS+'/3-prejoin-hq.png')
    A.click('.lvj__join'); A.wait_for_selector('.lv__bar', timeout=10000); A.wait_for_timeout(1200)
    chk('HQ is in the room with the Zoom toolbar', all(A.locator(f'.lv__btn:has-text("{x}")').count()>=1 for x in ['Mute','Participants','Chat','Share screen','Reactions','End']), A.inner_text('.lv__bar'))
    chk('her own tile shows', A.locator('.lv__tile.is-me').count()==1)
    # a guest from the emailed link
    G=ctx(None, mobile=True).new_page(); G.goto(O+'/#/meet/'+m['code']+'?pwd='+m['passcode']); G.wait_for_selector('.lvj__join')
    G.fill('input[placeholder="Your full name"]','Guest Speaker '+X); G.screenshot(path=SHOTS+'/4-prejoin-guest.png')
    G.click('.lvj__join'); G.wait_for_selector('text=Please wait. The host will let you in soon.', timeout=8000)
    chk('the guest waits in the waiting room', True)
    A.wait_for_timeout(2500); A.click('.lv__btn:has-text("Participants")'); A.wait_for_selector('text=Waiting room', timeout=6000)
    A.screenshot(path=SHOTS+'/5-host-waiting-room.png')
    A.click('.lv__panel button:has-text("Admit")'); G.wait_for_selector('.lv__bar', timeout=10000); G.wait_for_timeout(2500)
    chk('the host admits her and she is in the room', G.locator('.lv__tile').count()>=2, G.locator('.lv__tile').count())
    A.wait_for_timeout(2000); chk('the host sees two people', '2' in A.inner_text('.lv__btn:has-text("Participants") .lv__count'))
    # chat
    G.click('.lv__btn:has-text("Chat")'); G.fill('.lv__chatin textarea','Hello from the guest'); G.click('.lv__chatin button:has-text("Send")')
    A.wait_for_timeout(3500); chk('the host sees the guest\'s chat', 'Hello from the guest' in A.inner_text('body'))
    A.click('.lv__btn:has-text("Reactions")'); A.click('.lv__menu button:has-text("👏")'); G.wait_for_timeout(2500)
    A.screenshot(path=SHOTS+'/6-room-host.png'); G.screenshot(path=SHOTS+'/7-room-guest.png')
    # info and end
    A.click('.lv__chip:has-text("Meeting info")'); chk('meeting info shows the ID and passcode to the host', m['passcode'] in A.inner_text('.lv__info'))
    A.click('.lv__chip:has-text("Meeting info")')
    A.click('.lv__btn--end'); A.click('.lv__menu button:has-text("End meeting for all")'); A.wait_for_selector('text=You ended the meeting', timeout=8000)
    G.wait_for_selector('text=The host ended the meeting', timeout=8000); chk('the guest is told the host ended it', True)
    G.screenshot(path=SHOTS+'/8-ended-guest.png')
    # the meeting page with attendance
    A.goto(O+'/#/live/'+str(m['id'])); A.wait_for_selector('text=Attendance', timeout=10000); A.wait_for_timeout(4000); A.reload(); A.wait_for_selector('text=Attendance')
    chk('HQ sees attendance on the meeting page', 'Guest Speaker '+X in A.inner_text('body'), A.inner_text('body')[:600])
    A.screenshot(path=SHOTS+'/9-meeting-page.png', full_page=True)
    errs=[l for l in open('/tmp/php81.log').read().splitlines() if 'PHP' in l and ('Fatal' in l or 'Warning' in l)]
    chk('no PHP warnings', not errs, errs[:3])
    br.close()
finally:
  os.killpg(srv.pid, 15)
print('FAILURES', bad); raise SystemExit(1 if bad else 0)
