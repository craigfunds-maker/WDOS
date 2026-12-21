# v109.124 in a browser: HQ composes an announcement for WGMN leaders with a real video (sent in pieces, its sound read in the
# browser and written down as captions, captions translated), a poll, a form and a French version made by "Translate for me";
# a French-reading leader watches it with French captions, reads the transcript, answers the poll and the form; HQ opens the
# engagement report, filters it and sees the downloads. Synthetic people only; the AI is a stand-in.
from playwright.sync_api import sync_playwright
import subprocess, time, os, requests
bad = 0
def chk(n, c, e=''):
    global bad
    print(('PASS ' if c else 'FAIL ') + n, '' if c else str(e)[:400]); bad += 0 if c else 1
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
open('/tmp/aimock.mode','w').write('up')
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t177 CF_SFU_APP_ID=testapp CF_SFU_APP_TOKEN=test-sfu-token CF_SFU_API=http://127.0.0.1:8099/v1; exec php -d post_max_size=24M -S 127.0.0.1:8081 /home/claude/router.php >/tmp/php81.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8081'; B=O+'/api'; H={'X-WDOS':'1'}; X=str(int(time.time()))[-6:]
SHOTS='/tmp/t177'; os.makedirs(SHOTS, exist_ok=True); VIDEO='/tmp/t177.webm'
if not os.path.exists(VIDEO): subprocess.run(['ffmpeg','-y','-loglevel','error','-f','lavfi','-i','testsrc=size=640x360:rate=25:duration=8','-f','lavfi','-i','sine=frequency=330:duration=8','-c:v','libvpx','-b:v','300k','-c:a','libopus','-shortest',VIDEO], check=True)
errors=[]
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  def login(e,p): sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); assert r.ok,r.text; return s
  hq=login('hq@test.local','hq-password-1')
  sql("insert into privacy_switches (feature,country_code,state,updated_at) values ('email_tracking','','on',utc_timestamp()),('reminders','','on',utc_timestamp()),('recording','','on',utc_timestamp()),('ai_minutes','','on',utc_timestamp()) on duplicate key update state='on'")      # v109.126: these features are off unless HQ switches them on
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  def reg(first, lang):
    sql("delete from login_attempts"); s=S(); e=f'{first.lower()}.{X}@example.org'
    r=s.post(B+'/auth/register',json={'network':'WGMN','first_name':first,'last_name':'Tx'+X,'dob':'1985-03-04','phone':f'+234817{X}{len(first):02d}','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'email':e,'lang':lang})
    assert r.ok, r.text; uid=r.json()['user']['id']; sql(f"insert into consents (user_id,purpose,granted,notice_version,source,created_at) values ({uid},'email_tracking',1,'t','test',utc_timestamp()),({uid},'reminders',1,'t','test',utc_timestamp())")      # v109.126: she said yes
    assert hq.post(B+f'/hq/members/{uid}/seat',json={'position':'state_coordinator' if lang=='en' else 'assistant_state_coordinator','org_unit_id':ak,'network':'WGMN'}).ok
    sql(f"update seats set acceptance='accepted' where user_id={uid}; update users set lang='{lang}', profile_done_at=UTC_TIMESTAMP() where id={uid}"); return s, uid
  en, en_id = reg('Adaeze', 'en'); frl, fr_id = reg('Bintou', 'fr')
  with sync_playwright() as p:
    br = p.chromium.launch(args=['--autoplay-policy=no-user-gesture-required'])
    def ctx(session):
      c = br.new_context(viewport={'width':1280,'height':900}); c.add_cookies([{'name':k,'value':v,'url':O} for k,v in session.cookies.get_dict().items()]); return c
    def watch(pg): pg.on('pageerror', lambda e: errors.append(str(e)))
    def calm(pg):
      for _ in range(3):
        for lab in ['Not now']:
          b = pg.locator(f'button:has-text("{lab}")')
          if b.count() and b.first.is_visible(): b.first.click(); pg.wait_for_timeout(300)
    A=ctx(hq).new_page(); watch(A); A.goto(O+'/#/announcements'); A.wait_for_selector('#an-title', timeout=15000); calm(A)
    A.click('label.chip:has-text("WGMN leaders")'); A.select_option('#an-country','NG'); A.fill('#an-state','Akwa Ibom'); A.fill('#an-lga','Uyo'); A.fill('#an-com','Etoi 1'); A.locator('#an-com').dispatch_event('change')
    A.wait_for_selector('text=This reaches 2 people', timeout=8000)
    chk('HQ sees who it reaches and the languages they read before sending', 'French' in A.inner_text('[role=status].notice') and 'read a language other than English' in A.inner_text('[role=status].notice'), A.inner_text('[role=status].notice'))
    A.fill('#an-title', 'A word from the Founder '+X); A.fill('#an-body', 'Dear leaders, please watch the video and fill in the form.')
    A.click('summary:has-text("Add a video")'); A.fill('input[placeholder^="For example"]', 'Founder video')
    A.set_input_files('input[type=file][accept="video/*"]', VIDEO)
    A.wait_for_selector('text=Captions are ready', timeout=60000)
    chk('the video went up in pieces and its sound was written down as captions', sql("select concat(status,'/',captions,'/',has_poster) from ann_videos order by id desc limit 1")=='ready/ready/1' and int(sql("select count(*) from ann_video_cues where video_id=(select max(id) from ann_videos) and lang='en'"))>=1)
    A.screenshot(path=SHOTS+'/1-video-captions.png', full_page=False)
    A.click('button:has-text("+ French")'); A.wait_for_selector('text=Captions in French are ready', timeout=30000)
    chk('HQ translates the captions into French with one tap', sql("select count(*) from ann_video_cues where video_id=(select max(id) from ann_videos) and lang='fr'")!='0')
    A.click('summary:has-text("Add a poll")'); A.fill('details:has(summary:has-text("Add a poll")) input[placeholder="Question"]', 'Will you attend the January training?')
    A.fill('details:has(summary:has-text("Add a poll")) textarea', 'Yes\nNo\nNot sure')
    A.click('summary:has-text("Add a form")'); A.fill('input[placeholder="Form title"]', 'Outreach plan')
    fq=A.locator('details:has(summary:has-text("Add a form")) .panel input[placeholder="Question"]').first; fq.fill('How many women can you reach?')
    A.locator('details:has(summary:has-text("Add a form")) .panel select').first.select_option('number')
    A.click('summary:has-text("Add this message in other languages")'); A.click('button:has-text("Translate for me")')
    A.wait_for_function("() => [...document.querySelectorAll('input[lang=fr]')].some(i => i.value.startsWith('[FR]'))", timeout=20000)
    chk('"Translate for me" fills the French version for HQ to read and correct', A.locator('input[lang=fr]').input_value().startswith('[FR] A word from the Founder'))
    A.screenshot(path=SHOTS+'/2-compose.png', full_page=True)
    A.click('button:has-text("Send announcement")'); A.wait_for_selector('text=Follow it in the engagement report', timeout=30000)
    ann=int(sql("select max(id) from announcements"))
    chk('it was sent to the two leaders, followed, with the video, poll and form', sql(f"select count(*) from eng_recipients where kind='announcement' and ref_id={ann}")=='2' and sql(f"select count(*) from ann_polls where announcement_id={ann}")=='1' and sql(f"select count(*) from ann_forms where announcement_id={ann}")=='1' and sql(f"select announcement_id from ann_videos order by id desc limit 1")==str(ann))
    # ---- the French-reading leader (her whole screen is in French) ----
    L=ctx(frl).new_page(); watch(L); L.goto(O+f'/#/announcements/{ann}'); L.wait_for_selector('video[src*="/api/ann/videos/"]', timeout=15000); L.wait_for_timeout(1500)
    L.evaluate("document.querySelectorAll('.photoask').forEach(e => e.remove())")      # the profile-photo prompt is not under test (its 'Not now' goes to the dashboard)
    chk('she sees the message in French, the video title too', '[FR] A word from the Founder' in L.inner_text('body') and '[FR] Founder video' in L.inner_text('body'))
    trk=L.evaluate("[...document.querySelectorAll('video track')].map(t => t.srclang + (t.default ? '*' : '')).join(',')")
    chk('the video carries English and French captions, French chosen for her', 'fr*' in trk and 'en' in trk, trk)
    L.evaluate("(() => { const v = document.querySelector('video[src*=\"/api/ann/videos/\"]'); v.muted = true; return v.play(); })()"); L.wait_for_timeout(6500)
    L.evaluate("(() => { const v = document.querySelector('video[src*=\"/api/ann/videos/\"]'); v.currentTime = Math.max(0, v.duration - 0.2); })()"); L.wait_for_timeout(1500)
    ev=sql(f"select group_concat(concat(event,detail) order by event,detail) from eng_events where kind='announcement' and ref_id={ann} and user_id={fr_id} and event like 'video%'")
    chk('watching is recorded as she goes', 'video_play' in ev and 'video_q50' in ev, ev)
    L.click('button:has-text("Lire le texte à la place")'); L.wait_for_timeout(800)
    chk('she can read the words instead, in French', '[FR]' in L.inner_text('body'))
    L.click('label:has-text("[FR] Yes")'); L.click('button:text-is("Envoyer")'); L.wait_for_selector('text=1 (100%)', timeout=8000)
    chk('she answers the poll and sees the results', sql(f"select count(*) from ann_poll_votes where user_id={fr_id}")=='1')
    L.locator('input[type=number]').fill('85'); L.click('button:has-text("Envoyer mes réponses")'); L.wait_for_selector('text=Vos réponses sont enregistrées', timeout=8000)
    chk('she fills in the form', sql(f"select count(*) from ann_form_answers where user_id={fr_id}")=='1')
    L.screenshot(path=SHOTS+'/3-leader.png', full_page=True)
    # ---- HQ reads the report ----
    A.goto(O+'/#/hq/engagement'); A.wait_for_selector(f'a.panel:has-text("A word from the Founder {X}")', timeout=10000)      # the list itself, not the screen left from before
    chk('the report is listed with its figures', 'Filled in the form' in A.inner_text('body') and 'Sent to 2' in A.inner_text('body'), A.inner_text('main')[:700] if A.locator('main').count() else A.inner_text('body')[-900:])
    A.click(f'text=A word from the Founder {X}'); A.wait_for_selector('text=Each person', timeout=10000); A.wait_for_timeout(800)
    body=A.inner_text('body')
    chk('the report shows each step and each person', 'Started the video' in body and 'Answered the poll' in body and 'Bintou' in body and 'Adaeze' in body and 'French' in body, body[:600])
    A.select_option('select:has(option[value="not_done"])','not_done'); A.wait_for_timeout(300)
    rows=A.locator('table.table tbody tr').last.locator('xpath=..').locator('tr').count()
    chk('"Not done yet" lists only the leader who has not filled the form', 'Adaeze' in A.locator('table.table').last.inner_text() and 'Bintou' not in A.locator('table.table').last.inner_text())
    chk('the PDF and spreadsheet downloads are offered', A.locator(f'a[href="/api/hq/engagement/announcement/{ann}/report.pdf"]').count()==1 and A.locator(f'a[href="/api/hq/engagement/announcement/{ann}/form.csv"]').count()==1)
    r=requests.get(B+f'/hq/engagement/announcement/{ann}/report.pdf', cookies=hq.cookies, headers=H); chk('the PDF opens', r.content[:5]==b'%PDF-')
    A.screenshot(path=SHOTS+'/4-report.png', full_page=True)
    b=A.locator('button:has-text("Remind those who have not done it")'); b.click(); A.wait_for_timeout(300)
    chk('reminding asks for a second tap, naming how many', 'Tap again to remind the 1' in A.inner_text('body'))
    b2=A.locator('button:has-text("Tap again")'); b2.click(); A.wait_for_selector('text=Reminded: 1', timeout=8000)
    chk('HQ reminds the one who has not done it', sql(f"select user_id from eng_recipients where kind='announcement' and ref_id={ann} and reminders=1")==str(en_id))
    # Arabic, right to left: the report page and a leader's page still render
    L.evaluate("localStorage.setItem('wdos.lang','ar')"); L.goto(O+f'/#/announcements/{ann}'); L.reload(); L.wait_for_selector('video[src*="/api/ann/videos/"]', timeout=15000); L.wait_for_timeout(1500)
    chk('in Arabic the page renders right to left without errors', L.evaluate("document.documentElement.dir")=='rtl', L.evaluate("document.documentElement.dir"))
    br.close()
  chk('no page errors', not errors, errors[:3])
  errs=[l for l in open('/tmp/php81.log').read().splitlines() if 'PHP Warning' in l or 'Fatal' in l or 'Deprecated' in l]; chk('no PHP warnings', not errs, errs[:3])
finally:
  os.killpg(srv.pid, 15)
print('FAILURES', bad); raise SystemExit(1 if bad else 0)
