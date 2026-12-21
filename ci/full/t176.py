# v109.124: announcements with a large video (pieces, captions, translated captions), polls and a form, sent to chosen groups,
# translated for the languages the leaders read, emailed to each person with tracked links; engagement recorded and reported
# (screen, CSV, PDF); gentle automatic follow-up; WDOS Live minutes tracked. Non-happy paths throughout. Synthetic people only.
import requests, subprocess, time, json, os, struct, math
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
def mock(mode): open('/tmp/aimock.mode','w').write(mode)
mock('up')
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t176 FOLLOWUP_ANY_HOUR=1 ANN_VIDEO_MAX_MB=60 STORAGE_MAX_MB=2000 CF_SFU_APP_ID=testapp CF_SFU_APP_TOKEN=test-sfu-token CF_SFU_API=http://127.0.0.1:8099/v1; exec php -d post_max_size=24M -S 127.0.0.1:8081 /home/claude/router.php >/tmp/php81.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8081'; B=O+'/api'; H={'X-WDOS':'1'}
def logpos(): return os.path.getsize('/tmp/aimock.log') if os.path.exists('/tmp/aimock.log') else 0
def sent(since, to=None):
  """Emails the stand-in Brevo received since a point in its log: WDOS clears its own copy once an email is sent."""
  out=[]; time.sleep(1.5)
  with open('/tmp/aimock.log') as f:
    f.seek(since)
    for l in f:
      try: j=json.loads(l)
      except Exception: continue
      if 'smtp' in j.get('path','') and isinstance(j.get('body'),dict):
        b=j['body']; em=(b.get('to') or [{}])[0].get('email','')
        if to is None or em==to: out.append({'to':em,'s':b.get('subject',''),'h':b.get('htmlContent','')})
  return out
def wav(seconds=3, rate=16000):
  n=rate*seconds; data=b''.join(struct.pack('<h', int(8000*math.sin(2*math.pi*220*i/rate))) for i in range(n))
  return b'RIFF'+struct.pack('<I',36+len(data))+b'WAVEfmt '+struct.pack('<IHHIIHH',16,1,1,rate,rate*2,2,16)+b'data'+struct.pack('<I',len(data))+data
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  def login(e,p):
    sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); assert r.ok,(e,r.text[:200]); return s
  hq=login('hq@test.local','hq-password-1'); hq_id=int(sql("select id from users where email='hq@test.local'"))
  sql("insert into privacy_switches (feature,country_code,state,updated_at) values ('email_tracking','','on',utc_timestamp()),('reminders','','on',utc_timestamp()),('recording','','on',utc_timestamp()),('ai_minutes','','on',utc_timestamp()) on duplicate key update state='on'")      # v109.126: these features are off unless HQ switches them on
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  def reg(first, net='WGMN', seat=True, lang='en'):
    sql("delete from login_attempts"); s=S(); e=f'{first.lower()}.{X}@example.org'
    r=s.post(B+'/auth/register',json={'network':net,'first_name':first,'last_name':'Tx'+X,'dob':('2001-03-04' if net=='WNNN' else '1985-03-04'),'phone':f'+234819{X}{len(first):02d}','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'email':e,'lang':lang})
    assert r.ok, r.text[:300]; uid=r.json()['user']['id']; sql(f"insert into consents (user_id,purpose,granted,notice_version,source,created_at) values ({uid},'email_tracking',1,'t','test',utc_timestamp()),({uid},'reminders',1,'t','test',utc_timestamp())")      # v109.126: she said yes
    if seat: assert hq.post(B+f'/hq/members/{uid}/seat',json={'position':'state_coordinator' if first.startswith('Ada') else 'assistant_state_coordinator','org_unit_id':ak,'network':net}).ok; sql(f"update seats set acceptance='accepted' where user_id={uid}")
    sql(f"update users set lang='{lang}' where id={uid}")
    return s, uid, e
  a1,a1_id,a1_e=reg('Adaone'); a2,a2_id,a2_e=reg('Bisitwo', lang='fr'); w1,w1_id,w1_e=reg('Chiwnnn','WNNN',seat=False)
  # only these two WGMN leaders are in Nigeria/Akwa Ibom for this send: narrow by state so the counts are exact
  aud={'groups':['leaders:WGMN'],'country':'NG','state':'Akwa Ibom','lga':'Uyo','community':'Etoi 1'}
  # ================= the video =================
  r=hq.post(B+'/hq/ann/videos',json={'file_name':'x.pdf','size':100,'mime':'application/pdf'}); chk('a file that is not a video is refused', r.status_code==422, r.text)
  r=hq.post(B+'/hq/ann/videos',json={'file_name':'big.mp4','size':70*1048576,'mime':'video/mp4'}); chk('a video over the size limit is refused before any upload', r.status_code==413, r.text)
  r=a1.post(B+'/hq/ann/videos',json={'file_name':'v.mp4','size':100,'mime':'video/mp4'}); chk('a leader cannot upload a broadcast video', r.status_code==403, r.status_code)
  body=os.urandom(5*1048576)+os.urandom(1048576+123); size=len(body)
  r=hq.post(B+'/hq/ann/videos',json={'file_name':'Founder message.mp4','size':size,'mime':'video/mp4','title':'A word from the Founder','speech_lang':'en'}); v=r.json().get('video',{}); vid=v.get('id')
  chk('HQ starts a video upload', r.ok and v.get('status')=='uploading', r.text)
  p0=body[:5*1048576]; p1=body[5*1048576:]
  r=hq.post(B+f'/hq/ann/videos/{vid}/piece?seq=1',data=p1,headers={'Content-Type':'application/octet-stream'}); chk('a piece out of order is not written', r.ok and r.json().get('skipped') and r.json()['next']==0, r.text)
  r=hq.post(B+f'/hq/ann/videos/{vid}/piece?seq=0',data=p0,headers={'Content-Type':'application/octet-stream'}); chk('the first piece arrives', r.ok and r.json()['next']==1, r.text)
  r=hq.post(B+f'/hq/ann/videos/{vid}/piece?seq=0',data=p0,headers={'Content-Type':'application/octet-stream'}); chk('a piece sent twice (lost answer) is not written twice', r.ok and r.json().get('skipped'), r.text)
  r=hq.post(B+f'/hq/ann/videos/{vid}/done',json={'seconds':42}); chk('the video cannot be finished before all of it arrived', r.status_code==409, r.text)
  r=hq.post(B+f'/hq/ann/videos/{vid}/piece?seq=1',data=p1,headers={'Content-Type':'application/octet-stream'}); chk('the last piece arrives', r.ok and r.json()['received']==size, r.text)
  import base64
  poster='data:image/jpeg;base64,'+base64.b64encode(b'\xff\xd8\xff\xe0'+b'0'*200+b'\xff\xd9').decode()
  r=hq.post(B+f'/hq/ann/videos/{vid}/done',json={'seconds':42,'poster':poster}); chk('the video is ready, with its picture', r.ok and r.json()['video']['status']=='ready' and r.json()['video']['poster'], r.text)
  f=sql(f"select 1") and os.path.getsize(f'/home/claude/wdos-php/storage/ann/video-{vid}.bin'); chk('the file on disk is exactly the video', f==size and open(f'/home/claude/wdos-php/storage/ann/video-{vid}.bin','rb').read()==body, f)
  chk('the video folder cannot be reached from the web', requests.get(O+f'/storage/ann/video-{vid}.bin').status_code in (403,404))
  # captions from the sound, piece by piece
  w=wav(3)
  r=hq.post(B+f'/hq/ann/videos/{vid}/sound?seq=0&start_ms=0&dur_ms=25000',data=w,headers={'Content-Type':'audio/wav'}); chk('the first piece of sound is written down as caption lines', r.ok and r.json()['lines']>=1, r.text)
  r=hq.post(B+f'/hq/ann/videos/{vid}/sound?seq=1&start_ms=25000&dur_ms=17000',data=w,headers={'Content-Type':'audio/wav'}); chk('the next piece adds its lines after it', r.ok, r.text)
  cues=sql(f"select count(*), min(start_ms), max(start_ms) from ann_video_cues where video_id={vid} and lang='en'").split('\t'); chk('caption lines are timed across the whole video', int(cues[0])>=2 and int(cues[1])==0 and int(cues[2])>=25000, cues)
  r=hq.post(B+f'/hq/ann/videos/{vid}/captions',json={'state':'ready'}); chk('HQ keeps the captions', r.ok and r.json()['video']['captions']=='ready')
  r=hq.post(B+f'/hq/ann/videos/{vid}/subs',json={'text':'not subtitles at all'}); chk('a file with no timed lines is refused and the captions stay', r.status_code==422 and int(sql(f"select count(*) from ann_video_cues where video_id={vid}"))>=2, r.text)
  srt="1\n00:00:00,000 --> 00:00:04,500\nWelcome, dear leaders.\n\n2\n00:00:04,600 --> 00:00:09,000\nNo woman is left out.\n\n3\n00:00:09,100 --> 00:00:12,000\nThank you for your service.\n"
  r=hq.post(B+f'/hq/ann/videos/{vid}/subs',json={'text':srt}); chk('HQ can give a subtitles file instead', r.ok and sql(f"select count(*) from ann_video_cues where video_id={vid} and lang='en'")=='3', r.text)
  mock('short'); r=hq.post(B+f'/hq/ann/videos/{vid}/translate',json={'lang':'fr'}); mock('up')
  fr=sql(f"select group_concat(text order by seq separator '|') from ann_video_cues where video_id={vid} and lang='fr'")
  chk('when the AI answer does not line up, each line is translated on its own (nothing guessed)', r.ok and r.json()['left']==0 and fr.count('[FR] ')==3 and 'No woman is left out' in fr, fr)
  r=hq.post(B+f'/hq/ann/videos/{vid}/translate',json={'lang':'xx'}); chk('an unknown language is refused', r.status_code==422)
  r=a1.get(B+f'/ann/videos/{vid}/stream'); chk('before it is sent, a leader cannot watch the video', r.status_code==403, r.status_code)
  # ================= before sending: who it reaches and the languages they read =================
  r=hq.post(B+'/hq/announcements/preview',json=aud); pv=r.json()
  chk('the preview counts the people, leaders and emails', r.ok and pv['people']==2 and pv['leaders']==2 and pv['emails']==2, pv)
  chk('the preview finds the leader who reads French', pv['other_langs']==1 and pv['langs'].get('fr')==1 and pv['langs'].get('en')==2, pv)
  r=hq.post(B+'/hq/announcements/translate',json={'title':'Founder message','body':'Please watch and answer the form.','langs':['fr','ar']}); tr=r.json()
  chk('HQ gets translations to read and correct before sending', r.ok and tr['texts']['fr']['title'].startswith('[FR]') and 'ar' in tr['texts'], tr)
  r=hq.post(B+'/hq/announcements',json={**aud,'groups':['leaders:WGMN','nonsense'],'title':'X','body':''}); chk('a message with nothing in it is refused', r.status_code==422, r.text)
  r=hq.post(B+'/hq/announcements',json={'groups':['envoys'],'country':'ZW','title':'Nobody there','body':'Hello there'}); chk('a mix that reaches nobody is refused', r.status_code==422, r.text)
  r=hq.post(B+'/hq/announcements',json={**aud,'title':'Poll test','polls':[{'question':'Which day?','options':['Friday']}]}); chk('a poll with one answer is refused', r.status_code==422, r.text)
  r=hq.post(B+'/hq/announcements',json={**aud,'title':'Form test','form':{'title':'Plan','questions':[{'label':'Pick','type':'choice','options':['A']}]}}); chk('a form choice with one option is refused', r.status_code==422, r.text)
  # ================= send =================
  sql("delete from mail_outbox"); sql("delete from notifications"); L0=logpos()
  form={'title':'Outreach plan','intro':'Tell us about your area.','questions':[{'label':'How many women can you reach?','type':'number','required':True},{'label':'Which month suits you?','type':'choice','options':['January','February'],'required':True},{'label':'Anything else?','type':'long'}]}
  r=hq.post(B+'/hq/announcements',json={**aud,'title':'Founder message '+X,'body':'Please watch the video and fill in the form.','by_email':True,'translate':True,'smart':True,
     'video':{'id':vid,'title':'A word from the Founder'},'polls':[{'question':'Will you attend the January training?','options':['Yes','No','Not sure']}],'form':form})
  ann=r.json().get('id'); chk('HQ sends the video, poll and form to WGMN leaders', r.ok and r.json()['recipients']==2, r.text)
  chk('it is followed: both leaders are on its list, with the languages they read', sql(f"select group_concat(concat(user_id,':',langs) order by user_id) from eng_recipients where kind='announcement' and ref_id={ann}")==f"{a1_id}:en,{a2_id}:fr,en", sql(f"select * from eng_recipients where ref_id={ann}"))
  chk('a WNNN member is not on it', sql(f"select count(*) from eng_recipients where ref_id={ann} and user_id={w1_id}")=='0')
  chk('the message was translated into French for the leader who reads it', sql(f"select concat(auto,'|',title) from announcement_texts where announcement_id={ann} and lang='fr'").startswith('1|[FR]'))
  chk('the poll and the form were translated too', sql(f"select count(*) from ann_item_texts where lang='fr' and ((owner='poll' and owner_id in (select id from ann_polls where announcement_id={ann})) or (owner='form' and owner_id in (select id from ann_forms where announcement_id={ann})))")=='2')
  for i in range(10):
    if sql("select count(*) from mail_outbox where status='queued'")=='0': break
    requests.get(B+'/cron?key=t176'); time.sleep(1)
  mails=sent(L0)
  m1=[m for m in mails if m['to']==a1_e]; m2=[m for m in mails if m['to']==a2_e]
  chk('each leader got one email', len(m1)==1 and len(m2)==1 and len(mails)==2, [m['to'] for m in mails])
  tok1=sql(f"select token from eng_recipients where kind='announcement' and ref_id={ann} and user_id={a1_id}")
  chk('her email carries her own tracked button and opening picture', '/api/t/c/'+tok1 in m1[0]['h'] and '/api/t/o/'+tok1+'.gif' in m1[0]['h'], m1[0]['h'][-500:])
  chk('the French reader gets French first, then English', m2[0]['s'].startswith('WDOS: [FR]') and m2[0]['h'].index('[FR]') < m2[0]['h'].index('Please watch the video'), m2[0]['s'])
  chk('the email button asks for what matters most (the form)', 'Fill in the form' in m1[0]['h'], '')
  chk('no second copy of the email was sent by the notification twin', sql(f"select count(*) from mail_outbox where to_email='{a1_e}'")=='1')
  # ================= the leader reads it =================
  it=[x for x in a2.get(B+'/announcements').json()['items'] if x['id']==ann][0]
  chk('the French reader sees the message, poll and form in French', it['title'].startswith('[FR]') and it['polls'][0]['question'].startswith('[FR]') and it['form']['questions'][1]['options'][0].startswith('[FR]'), it)
  chk('her captions default to French', it['video']['caption_default']=='fr', it['video'])
  r=a1.get(B+f'/ann/videos/{vid}/stream',headers={'Range':'bytes=100-199'}); chk('a leader it was sent to can watch, and seek (ranges)', r.status_code==206 and r.content==body[100:200], r.status_code)
  r=w1.get(B+f'/ann/videos/{vid}/stream'); chk('someone it was not sent to cannot watch', r.status_code==403, r.status_code)
  r=a2.get(B+f'/ann/videos/{vid}/captions/fr.vtt'); chk('French captions are served as WebVTT', r.ok and r.text.startswith('WEBVTT') and '[FR]' in r.text and '00:00:04.600 --> 00:00:09.000' in r.text, r.text[:200])
  r=a2.get(B+f'/ann/videos/{vid}/transcript?lang=fr'); chk('she can read the transcript instead of watching', r.ok and len(r.json()['lines'])==3)
  # ================= tracking =================
  requests.get(B+f'/t/o/{tok1}.gif'); r=requests.get(B+f'/t/c/{tok1}',allow_redirects=False)
  chk('the email button takes her to the message and is recorded', r.status_code==302 and r.headers['Location'].endswith(f'#/announcements/{ann}') and sql(f"select count(*) from eng_events where ref_id={ann} and user_id={a1_id} and event in ('email_open','email_click')")=='2', r.headers)
  chk('an unknown token records nothing', requests.get(B+'/t/c/'+'0'*24,allow_redirects=False).status_code==302 and requests.get(B+'/t/o/'+'0'*24+'.gif').headers['Content-Type']=='image/gif')
  for e,d in [('video_play',''),('video_q','25'),('video_q','50'),('captions','fr'),('transcript','')]: r=a1.post(B+f'/announcements/{ann}/track',json={'event':e,'detail':d})
  chk('watching is recorded in quarters', r.ok and sql(f"select group_concat(concat(event,detail) order by event,detail) from eng_events where ref_id={ann} and user_id={a1_id} and event like 'video%'")=='video_play,video_q25,video_q50')
  chk('a made-up event is refused', a1.post(B+f'/announcements/{ann}/track',json={'event':'hack','detail':'x'}).status_code==422)
  chk('a made-up quarter is refused', a1.post(B+f'/announcements/{ann}/track',json={'event':'video_q','detail':'33'}).status_code==422)
  chk('someone it was not sent to cannot record anything', w1.post(B+f'/announcements/{ann}/track',json={'event':'seen'}).status_code==404)
  pid=it['polls'][0]['id']
  chk('a poll answer that is not an option is refused', a1.post(B+f'/announcements/{ann}/polls/{pid}/vote',json={'choice':[7]}).status_code==422)
  chk('two answers on a one-answer poll are refused', a1.post(B+f'/announcements/{ann}/polls/{pid}/vote',json={'choice':[0,1]}).status_code==422)
  r=a1.post(B+f'/announcements/{ann}/polls/{pid}/vote',json={'choice':[0]}); chk('she answers the poll and sees the results', r.ok and r.json()['polls'][0]['results']['counts']==[1,0,0], r.text)
  r=a1.post(B+f'/announcements/{ann}/polls/{pid}/vote',json={'choice':[2]}); chk('she can change her answer; it is counted once', r.ok and r.json()['polls'][0]['results']['counts']==[0,0,1] and r.json()['polls'][0]['results']['voters']==1, r.text)
  chk('HQ cannot answer a poll', hq.post(B+f'/announcements/{ann}/polls/{pid}/vote',json={'choice':[0]}).status_code==403)
  r=a1.post(B+f'/announcements/{ann}/form',json={'answers':{'q2':0}}); chk('a required answer left empty is refused, naming the question', r.status_code==422 and 'How many women' in r.text, r.text)
  r=a1.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':'many','q2':0}}); chk('a word where a number is asked is refused', r.status_code==422, r.text)
  r=a1.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':'120','q2':1,'q3':'We will use the market day.'}}); chk('she fills in the form', r.ok, r.text)
  a1.post(B+f'/announcements/{ann}/ack',json={})
  # ================= the report =================
  r=hq.get(B+f'/hq/engagement/announcement/{ann}'); d=r.json(); s=d.get('summary',{})
  chk('the report counts what each did', r.ok and s['recipients']==2 and s['emailed']==2 and s['email_opened']==1 and s['email_clicked']==1 and s['video_started']==1 and s['video_half']==1 and s['voted']==1 and s['form']==1 and s['confirmed']==1, s)
  chk('the goal is the form: one of two did it, the other not reached yet', d['item']['goal']=='form' and s['goal']==1 and s['not_reached']==1 and s['other_langs']==1, (d['item'], s))
  p1=[x for x in d['people'] if x['id']==a1_id][0]; p2=[x for x in d['people'] if x['id']==a2_id][0]
  chk('each person shows her own story', p1['done'] and p1['video']==50 and p1['captions']=='fr' and p1['transcript'] and not p2['done'] and p2['langs']==['fr','en'] and p2['other_langs'], (p1,p2))
  chk('poll and form results are in the report', d['polls'][0]['counts']==[0,0,1] and d['form']['responses']==1 and d['form']['questions'][1]['counts']==[0,1], (d['polls'], d['form']))
  chk('the report breaks it down by language', any(b['name']=='French + English' and b['recipients']==1 for b in d['by']['lang']), d['by']['lang'])
  r=hq.get(B+f'/hq/engagement/announcement/{ann}/report.pdf'); chk('the report downloads as a PDF', r.ok and r.headers['Content-Type']=='application/pdf' and r.content[:5]==b'%PDF-' and len(r.content)>3000, (r.status_code, r.text[:300]))
  r=hq.get(B+f'/hq/engagement/announcement/{ann}/people.csv'); chk('and as a spreadsheet of people', r.ok and 'Adaone' in r.text and 'Email opened' in r.text)
  r=hq.get(B+f'/hq/engagement/announcement/{ann}/form.csv'); chk('the form answers download, with the chosen option written out', r.ok and 'We will use the market day.' in r.text and 'February' in r.text, r.text[:300])
  chk('a leader cannot read the reports', a1.get(B+'/hq/engagement').status_code==403 and a1.get(B+f'/hq/engagement/announcement/{ann}/report.pdf').status_code==403)
  lst=hq.get(B+'/hq/engagement').json()['items']; me=[x for x in lst if x['kind']=='announcement' and x['id']==ann]
  chk('it is in the list of everything sent, with its figures', me and me[0]['recipients']==2 and me[0]['goal_done']==1 and me[0]['engaged']==1, me)
  # ================= follow-up =================
  sql("delete from mail_outbox; delete from notifications; delete from cron_runs; delete from push_outbox")
  requests.get(B+'/cron?key=t176'); chk('nothing is sent before two days', sql(f"select count(*) from eng_events where ref_id={ann} and event='reminded'")=='0')
  sql(f"update eng_items set sent_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3 DAY) where kind='announcement' and ref_id={ann}"); sql(f"update announcements set sent_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3 DAY) where id={ann}")
  requests.get(B+'/cron?key=t176')
  chk('after two days, only the one who has not done it is reminded', sql(f"select group_concat(user_id) from eng_events where ref_id={ann} and event='reminded'")==str(a2_id), sql(f"select * from eng_events where ref_id={ann} and event='reminded'"))
  rm=sql(f"select group_concat(subject) from mail_outbox where to_email='{a2_e}'"); chk('her reminder email is in French and says so gently', "WDOS: Au cas où vous l'auriez manqué: [FR] Founder message" in rm, rm)
  chk('she gets an app notice too, in French', sql(f"select count(*) from notifications where user_id={a2_id} and title like '%Au cas%Founder message%'")=='1', sql(f"select title from notifications where user_id={a2_id}"))
  chk('the old 2-day reminder does not also fire for this message', sql(f"select count(*) from notifications where user_id={a2_id} and title like 'Reminder:%'")=='0')
  requests.get(B+'/cron?key=t176'); chk('the timer does not remind her twice', sql(f"select times from eng_events where ref_id={ann} and user_id={a2_id} and event='reminded'")=='1')
  sql(f"update eng_items set sent_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 6 DAY) where kind='announcement' and ref_id={ann}"); sql(f"update announcements set sent_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 6 DAY) where id={ann}"); sql(f"update eng_recipients set last_reminder_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 4 DAY) where ref_id={ann}")
  # fatigue: she already had three reminders this week from other things
  sql(f"insert into eng_recipients (kind,ref_id,user_id,langs,token,reminders,last_reminder_at) values ('announcement',990001,{a2_id},'fr','{'a'*24}',1,UTC_TIMESTAMP()),('announcement',990002,{a2_id},'fr','{'b'*24}',1,UTC_TIMESTAMP()),('announcement',990003,{a2_id},'fr','{'c'*24}',1,UTC_TIMESTAMP())")
  requests.get(B+'/cron?key=t176'); chk('no second reminder to someone who had three this week', sql(f"select reminders from eng_recipients where ref_id={ann} and user_id={a2_id}")=='1')
  sql("delete from eng_recipients where ref_id in (990001,990002,990003)")
  requests.get(B+'/cron?key=t176'); chk('after five days, with engagement low (50%), a second gentle reminder', sql(f"select reminders from eng_recipients where ref_id={ann} and user_id={a2_id}")=='2' and 'Un petit rappel' in sql(f"select group_concat(subject) from mail_outbox where to_email='{a2_e}'"))
  requests.get(B+'/cron?key=t176'); chk('never a third automatic reminder', sql(f"select reminders from eng_recipients where ref_id={ann} and user_id={a2_id}")=='2')
  a2.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':'40','q2':0}})
  r=hq.post(B+f'/hq/engagement/announcement/{ann}/remind',json={}); chk('once she has done it, HQ\'s reminder skips her', r.ok and r.json()['reminded']==0, r.text)
  r=hq.post(B+f'/hq/engagement/announcement/{ann}/smart',json={'on':False}); chk('HQ can switch the automatic follow-up off', r.ok and sql(f"select smart from eng_items where ref_id={ann} and kind='announcement'")=='0')
  # ================= HQ's manual reminder, a message with no video/poll/form =================
  r=hq.post(B+'/hq/announcements',json={**aud,'title':'Plain note '+X,'body':'Just so you know.','by_email':True}); ann2=r.json()['id']
  chk('a plain message is followed too: done means opened', r.ok and hq.get(B+f'/hq/engagement/announcement/{ann2}').json()['item']['goal']=='seen')
  a1.post(B+'/announcements/seen',json={'ids':[ann2]})
  r=hq.post(B+f'/hq/engagement/announcement/{ann2}/remind',json={}); chk('HQ reminds now only those who have not opened it', r.ok and r.json()['reminded']==1 and sql(f"select user_id from eng_recipients where ref_id={ann2} and kind='announcement' and reminders=1")==str(a2_id), r.text)
  r=hq.post(B+f'/hq/engagement/announcement/{ann2}/remind',json={}); chk('pressing it again the same day reminds nobody', r.ok and r.json()['reminded']==0, r.text)
  # ================= WDOS Live minutes are followed =================
  sql("delete from mail_outbox"); L1=logpos()
  m=hq.post(B+'/hq/live/instant',json={'kind':'voice','audience':['leaders:WGMN'],'country_code':'NG','waiting_room':0}).json()['meeting']; mid=m['id']
  a1.post(B+f"/live/r/{m['code']}/join",json={}); hj=hq.post(B+f"/live/r/{m['code']}/join",json={}).json()
  r=hq.post(B+f"/live/r/{m['code']}/host",headers={'X-Live':hj['token']},json={'action':'end'})
  for i in range(25):
    if sql(f"select minutes_sent from live_meetings where id={mid}") not in ('','0'): break
    time.sleep(1)
  chk('the minutes are followed like a message', sql(f"select count(*) from eng_items where kind='minutes' and ref_id={mid}")=='1' and int(sql(f"select count(*) from eng_recipients where kind='minutes' and ref_id={mid}"))>=2, r.text[:300])
  tok=sql(f"select token from eng_recipients where kind='minutes' and ref_id={mid} and user_id={a1_id}")
  mm=sent(L1, a1_e); chk('the minutes email carries her tracked button', tok and any('/api/t/c/'+tok in x['h'] for x in mm), (tok, [x['s'] for x in mm]))
  a1.get(B+f'/live/{mid}'); chk('opening the minutes in WDOS is recorded', sql(f"select count(*) from eng_events where kind='minutes' and ref_id={mid} and user_id={a1_id} and event='seen'")=='1')
  chk('the minutes report works', hq.get(B+f'/hq/engagement/minutes/{mid}').ok and hq.get(B+f'/hq/engagement/minutes/{mid}/report.pdf').content[:5]==b'%PDF-')
  # ================= deleting (test messages can always be removed) =================
  r=hq.post(B+f'/hq/announcements/{ann}/delete',json={'confirm':True})
  chk('deleting the message removes its video file, captions, polls, votes, form, answers and tracking', r.ok and not os.path.exists(f'/home/claude/wdos-php/storage/ann/video-{vid}.bin')
      and sql(f"select (select count(*) from ann_videos where id={vid})+(select count(*) from ann_video_cues where video_id={vid})+(select count(*) from ann_polls where announcement_id={ann})+(select count(*) from ann_poll_votes where poll_id={pid})+(select count(*) from ann_forms where announcement_id={ann})+(select count(*) from eng_recipients where kind='announcement' and ref_id={ann})+(select count(*) from eng_events where kind='announcement' and ref_id={ann})")=='0', r.text)
  chk('a deleted video is no longer served', a1.get(B+f'/ann/videos/{vid}/stream').status_code in (403,404))
  r=hq.post(B+'/hq/ann/videos',json={'file_name':'spare.mp4','size':1000,'mime':'video/mp4'}); v2=r.json()['video']['id']
  r=hq.post(B+f'/hq/ann/videos/{v2}/delete',json={}); chk('a video removed from the composer before sending is deleted too', r.ok and not os.path.exists(f'/home/claude/wdos-php/storage/ann/video-{v2}.bin'))
  errs=[l for l in open('/tmp/php81.log').read().splitlines() if 'PHP Warning' in l or 'Fatal' in l or 'PHP Notice' in l or 'Deprecated' in l]; chk('no server warnings', not errs, errs[:4])
finally:
  mock('up'); os.killpg(srv.pid, 15)
print(f'{ok} passed, {bad} failed'); print('FAILURES', bad); raise SystemExit(1 if bad else 0)
