# v109.127: the Founder's videos. Video 1 to leaders as an announcement with the Leadership Commitment and Action Form (table and
# referral questions, answers HQ must follow up, acknowledgement, 72-hour first reminder, report by network and level with
# exceptions). Videos 2 to 4 as public campaign pages: links per channel, counts only, the three forms (membership, African and
# diaspora leadership interest), routing, duplicates, existing members, assignment, stages, invitation, deletion, keeping periods.
# Synthetic people only.
import requests, subprocess, time, json, os, base64, csv, io
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
open('/tmp/aimock.mode','w').write('up')
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t180 FOLLOWUP_ANY_HOUR=1 ANN_VIDEO_MAX_MB=60; exec php -d post_max_size=24M -S 127.0.0.1:8085 /home/claude/router.php >/tmp/php85.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8085'; B=O+'/api'; H={'X-WDOS':'1'}
def logpos(): return os.path.getsize('/tmp/aimock.log') if os.path.exists('/tmp/aimock.log') else 0
def sent(since, to):
  out=[]; time.sleep(1.5)
  with open('/tmp/aimock.log') as f:
    f.seek(since)
    for l in f:
      try: j=json.loads(l)
      except Exception: continue
      if 'smtp' in j.get('path','') and isinstance(j.get('body'),dict):
        b=j['body']; em=(b.get('to') or [{}])[0].get('email','')
        if em==to: out.append({'s':b.get('subject',''),'h':b.get('htmlContent','')})
  return out
def cron(): return requests.get(B+'/cron?key=t180').json()
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  def login(e,p):
    sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); return s,r
  hq,r=login('hq@test.local','hq-password-1'); assert r.ok
  hq_id=int(sql("select id from users where email='hq@test.local'"))
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  sql("delete from privacy_switches; delete from campaigns; delete from campaign_stats; delete from intakes; delete from intake_log")
  def reg(first, net='WGMN', seat=True, lang='en', pos=None):
    sql("delete from login_attempts"); s=S(); e=f'{first.lower()}.{X}@example.org'
    r=s.post(B+'/auth/register',json={'network':net,'first_name':first,'last_name':'Cv'+X,'dob':('2001-03-04' if net=='WNNN' else '1985-03-04'),'phone':f'+234817{X}{len(first):02d}','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'email':e,'lang':lang})
    assert r.ok, r.text[:300]; uid=r.json()['user']['id']
    if seat: assert hq.post(B+f'/hq/members/{uid}/seat',json={'position':pos or 'assistant_state_coordinator','org_unit_id':ak,'network':net}).ok; sql(f"update seats set acceptance='accepted' where user_id={uid}")
    sql(f"update users set lang='{lang}' where id={uid}")
    return s, uid, e

  # ================= Video 1: the Leadership Commitment and Action Form, to leaders =================
  l1,l1_id,l1_e=reg('Lea'+X[:2], pos='state_coordinator'); l2,l2_id,l2_e=reg('Lucy', lang='fr'); l3,l3_id,l3_e=reg('Lami')
  aud={'groups':['leaders:WGMN'],'country':'NG','state':'Akwa Ibom','lga':'Uyo','community':'Etoi 1'}
  form={'title':'Leadership Commitment and Action Form','intro':'Within 72 hours.','ack':'Thank you for renewing your commitment. Ayo will contact you about your answers.','questions':[
    {'label':'Are you committed to continuing your volunteer leadership role in 2027?','type':'choice','required':True,'options':['Yes, I am ready to serve.','I am willing to serve but require support. !','My circumstances have changed, and I would like to discuss my role. !']},
    {'label':'What vacant or inactive leadership positions have you identified?','type':'rows','required':True,'columns':['Location','Leadership level: Country | State or region | LGA or district | Community cluster | Chapter','Current status: Vacant | Inactive'],'none_label':'No gaps identified','help':'Location, level and status.'},
    {'label':'Can you recommend suitable women?','type':'referral','required':True},
    {'label':'How many verified new members can you support?','type':'number','required':True},
    {'label':'What support do you need?','type':'long','required':False,'flag_any':True}]}
  r=hq.post(B+'/hq/announcements',json={**aud,'title':'Table test','form':{'title':'T','questions':[{'label':'Gaps','type':'rows','columns':[]}]}}); chk('a table question with no columns is refused', r.status_code==422, r.text)
  r=hq.post(B+'/hq/announcements',json={**aud,'title':'From Commitment to Impact','body':'Please watch the Founder\'s message and complete the form within 72 hours.','form':form,'smart':True,'followup_after_h':72})
  chk('HQ sends Video 1 with the commitment form', r.ok, r.text); ann=r.json()['id']
  chk('the first reminder for this message waits 72 hours', sql(f"select first_after_h from eng_items where kind='announcement' and ref_id={ann}")=='72')
  fq=json.loads(sql(f"select questions from ann_forms where announcement_id={ann}"))
  chk('answers marked " !" are kept as answers HQ follows up, without the mark', fq[0]['flag']==[1,2] and fq[0]['options'][1]=='I am willing to serve but require support.', fq[0])
  chk('the table keeps its columns, choice columns with their choices', fq[1]['columns'][1]['options'][0]=='Country' and fq[1]['columns'][0]['options']==[] and fq[1]['none_label']=='No gaps identified', fq[1])
  chk('the acknowledgement is stored with the form', 'renewing your commitment' in sql(f"select ack_text from ann_forms where announcement_id={ann}"))
  d=l1.get(B+'/announcements').json(); items=d.get('items') or d.get('announcements') or []; f=next((x.get('form') for x in items if int(x['id'])==ann), None)
  chk('the leader sees the form with its acknowledgement, but not which answers HQ watches', f and f['ack'].startswith('Thank you') and 'flag' not in f['questions'][0] and 'flag_any' not in f['questions'][4], f)
  r=l1.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':0,'q2':[['Uyo',9,0]],'q3':'yes','q4':10}}); chk('a table cell outside its choices is refused', r.status_code==422, r.text)
  r=l1.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':0,'q3':'yes','q4':10}}); chk('the required table must be answered (rows or "none")', r.status_code==422, r.text)
  p=logpos()
  r=l1.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':1,'q2':[['Ikot Ekpene',2,0],['Eket',4,1],['','','']],'q3':'yes','q4':12,'q5':'Training on WDOS reports'}})
  chk('she sends her answers; it is her first time', r.ok and r.json().get('first') is True, r.text)
  stored=json.loads(sql(f"select answers from ann_form_answers a join ann_forms f on f.id=a.form_id where f.announcement_id={ann} and a.user_id={l1_id}"))
  chk('the table keeps her two rows and drops the empty one', stored['q2']==[['Ikot Ekpene',2,0],['Eket',4,1]], stored)
  m=sent(p,l1_e); chk('she is acknowledged by email with the next steps', any('We received your answers' in x['s'] and 'renewing your commitment' in x['h'] for x in m), [x['s'] for x in m])
  chk('and in the app', sql(f"select count(*) from notifications where user_id={l1_id} and title like '%received your answers%'")=='1')
  p=logpos(); r=l1.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':0,'q2':'none','q3':'no','q4':5}})
  chk('changing her answers later is saved, and "No gaps identified" is accepted', r.ok and r.json()['first'] is False and json.loads(sql(f"select answers from ann_form_answers a join ann_forms f on f.id=a.form_id where f.announcement_id={ann} and a.user_id={l1_id}"))['q2']=='none')
  chk('she is not acknowledged twice', not any('We received' in x['s'] for x in sent(p,l1_e)))
  r=l1.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':1,'q2':[['Ikot Ekpene',2,0]],'q3':'yes','q4':12,'q5':'Training'}}); assert r.ok
  p=logpos(); r=l2.post(B+f'/announcements/{ann}/form',json={'answers':{'q1':0,'q2':'none','q3':'yes','q4':3}}); chk('a French-speaking leader answers', r.ok, r.text)
  m=sent(p,l2_e); chk('her acknowledgement is in French', any('Nous avons reçu vos réponses' in x['s'] for x in m), [x['s'] for x in m])
  rep=hq.get(B+f'/hq/engagement/announcement/{ann}').json()
  chk('the report counts who responded and who did not', rep['summary']['form']==2 and rep['summary']['recipients']>=3, rep['summary'])
  chk('it lists the leader who needs support as an exception, with what she said', [e['name'].startswith('Lea') for e in rep['exceptions']]==[True] and any('require support' in x['answer'] for x in rep['exceptions'][0]['reasons']) and any('Training' in x['answer'] for x in rep['exceptions'][0]['reasons']), rep['exceptions'])
  lv={x['name']:x for x in rep['by']['level']}; chk('responses are broken down by leadership level', 'State or region' in lv and lv['State or region']['goal']==2, rep['by']['level'])
  chk('and by network', any(x['name']=='WGMN' for x in rep['by']['network']), rep['by']['network'])
  chk('each person carries her level and whether she needs attention', any(x['exception'] and x['level']=='State or region' for x in rep['people']))
  c=hq.get(B+f'/hq/engagement/announcement/{ann}/form.csv').content.decode('utf-8-sig'); chk('the answers download shows the table as readable text', 'Ikot Ekpene / LGA or district / Vacant' in c and 'No gaps identified' in c, c[:600])
  c=hq.get(B+f'/hq/engagement/announcement/{ann}/people.csv').content.decode('utf-8-sig'); chk('the people download has level and attention columns', next(csv.reader(io.StringIO(c)))[:4]==['Name','Group','Level','Needs HQ attention'], c[:200])
  # the first reminder waits 72 hours, the second three days after that
  sql("insert into privacy_switches (feature,country_code,state,updated_at) values ('reminders','','on',utc_timestamp())")
  sql(f"insert into consents (user_id,purpose,granted,notice_version,source,created_at) values ({l3_id},'reminders',1,'t','test',utc_timestamp())")
  sql(f"update announcements set sent_at=utc_timestamp()-interval 50 hour where id={ann}; update eng_items set sent_at=utc_timestamp()-interval 50 hour where kind='announcement' and ref_id={ann}")
  cron(); chk('no reminder after 50 hours when HQ asked for 72', sql(f"select reminders from eng_recipients where kind='announcement' and ref_id={ann} and user_id={l3_id}")=='0')
  sql(f"update announcements set sent_at=utc_timestamp()-interval 73 hour where id={ann}; update eng_items set sent_at=utc_timestamp()-interval 73 hour where kind='announcement' and ref_id={ann}")
  cron(); chk('after 72 hours the leader who has not answered is reminded', sql(f"select reminders from eng_recipients where kind='announcement' and ref_id={ann} and user_id={l3_id}")=='1')
  chk('those who answered are not', sql(f"select reminders from eng_recipients where kind='announcement' and ref_id={ann} and user_id={l1_id}")=='0')
  r=hq.post(B+f'/hq/engagement/announcement/{ann}/smart',json={'on':True,'after_h':48}); chk('HQ can change the wait afterwards', r.ok and sql(f"select first_after_h from eng_items where kind='announcement' and ref_id={ann}")=='48')
  hq.post(B+f'/hq/engagement/announcement/{ann}/smart',json={'on':True,'after_h':13}); chk('an odd wait is ignored', sql(f"select first_after_h from eng_items where kind='announcement' and ref_id={ann}")=='48')

  # ================= Videos 2 to 4: public campaign pages =================
  size=300000; body=os.urandom(size)
  r=hq.post(B+'/hq/ann/videos',json={'file_name':'video2.mp4','size':size,'mime':'video/mp4','title':'There is a place for you','speech_lang':'en'}); vid=r.json()['video']['id']; piece=r.json()['piece']
  hq.post(B+f'/hq/ann/videos/{vid}/piece?seq=0',data=body,headers={'Content-Type':'application/octet-stream'})
  r=hq.post(B+f'/hq/ann/videos/{vid}/done',json={'seconds':80,'poster':'data:image/jpeg;base64,'+base64.b64encode(b'\xff\xd8\xff\xe0'+b'0'*200+b'\xff\xd9').decode()}); chk('the campaign video is uploaded', r.ok and r.json()['video']['status']=='ready', r.text)
  hq.post(B+f'/hq/ann/videos/{vid}/subs',json={'text':"1\n00:00:00,000 --> 00:00:04,000\nThere is a place for you.\n\n2\n00:00:04,100 --> 00:00:08,000\nNo woman is left out.\n"})
  r=hq.post(B+'/hq/campaigns',json={'title':'There is a place for you','code':'Bad code!','kind':'membership'}); chk('a link name with odd characters is made safe or refused', r.ok is False or r.json()['campaign']['code']=='bad-code', r.text)
  sql("delete from campaigns")
  r=hq.post(B+'/hq/campaigns',json={'title':'There is a place for you','code':'place-'+X,'kind':'membership','network':'','video_id':vid,'status':'draft','cta':'Complete the Membership Registration Form'})
  chk('HQ creates the membership campaign as a draft with its video', r.ok and r.json()['campaign']['status']=='draft', r.text); camp=r.json()['campaign']; code=camp['code']
  r=hq.post(B+'/hq/campaigns',json={'title':'Copy','code':code,'kind':'video'}); chk('a link name already used is refused', r.status_code==409, r.text)
  r=hq.post(B+'/hq/campaigns',json={'title':'Video only','code':'vo-'+X,'kind':'video','status':'live'}); chk('a video-only page cannot go live without its video', r.status_code==422, r.text)
  anon=S()
  chk('a draft is not open to the public', anon.get(B+f'/public/w/{code}').status_code==404)
  r=hq.get(B+f'/public/w/{code}'); chk('HQ can preview the draft', r.ok and r.json()['preview'] is True)
  anon.post(B+f'/public/w/{code}/stat',json={'event':'visit','channel':'wa'}); chk('nothing is counted while it is a draft', sql(f"select count(*) from campaign_stats where campaign_id={camp['id']}")=='0')
  r=hq.post(B+'/hq/campaigns',json={**{k:camp[k] for k in ('id','title','code','kind','network','intro','cta')},'video_id':vid,'status':'live'}); chk('HQ makes it live', r.ok and r.json()['campaign']['status']=='live', r.text)
  pub=anon.get(B+f'/public/w/{code}').json()
  chk('the public page has the video with its captions', pub['video'] and pub['video']['captions']==['en'] and pub['video']['stream']==f'/api/public/w/{code}/stream', pub.get('video'))
  chk('the membership form offers every country, with whether each network is there', len(pub['countries'])>150 and all(set(x)>={'code','name','WGMN','WNNN'} for x in pub['countries']))
  chk('the page carries nothing about any person', 'email' not in json.dumps(pub) and 'phone' not in json.dumps(pub))
  r=anon.get(B+f'/public/w/{code}/stream',headers={'Range':'bytes=0-999'}); chk('anyone with the link can watch, from any point (ranges)', r.status_code==206 and len(r.content)==1000 and r.content==body[:1000], r.status_code)
  r=anon.get(B+f'/public/w/{code}/captions/en.vtt'); chk('the captions load', r.ok and 'WEBVTT' in r.text and 'No woman is left out' in r.text)
  r=anon.get(B+f'/public/w/{code}/transcript?lang=en'); chk('the words can be read instead', r.ok and len(r.json()['lines'])==2)
  r=anon.get(B+f'/ann/videos/{vid}/stream'); chk('the private video address still needs an account', r.status_code in (401,403))
  for ev,ch in [('visit','wa'),('visit','wa'),('visit','qr'),('play','wa'),('q50','wa'),('form_open','wa')]: anon.post(B+f'/public/w/{code}/stat',json={'event':ev,'channel':ch})
  anon.post(B+f'/public/w/{code}/stat',json={'event':'visit','channel':'<script>'})
  st=sql(f"select group_concat(concat(channel,':',event,'=',n) order by channel,event) from campaign_stats where campaign_id={camp['id']}")
  chk('visits, plays and the form opening are counted per channel', 'wa:visit=2' in st and 'qr:visit=1' in st and 'wa:play=1' in st and 'wa:q50=1' in st and 'wa:form_open=1' in st, st)
  chk('a channel WDOS does not know is counted as direct', 'direct:visit=1' in st, st)
  chk('a made-up event is refused', anon.post(B+f'/public/w/{code}/stat',json={'event':'like'}).status_code==422)
  chk('a form submission cannot be faked as a count', anon.post(B+f'/public/w/{code}/stat',json={'event':'submit'}).status_code==422)
  chk('the counts table holds no address, name or cookie', sql("select group_concat(column_name order by ordinal_position) from information_schema.columns where table_name='campaign_stats' and table_schema=database()")=='campaign_id,day,channel,event,n')
  # the membership form
  base={'full_name':'Amina Test'+X,'contact_method':'email','email':f'amina.{X}@example.org','phone':'+2348030001'+X[:3],'age_group':'30+','country':'NG','region':'Kano','district':'Nassarawa','community':'Gwagwarwa','chapter_status':'no','consent_contact':True,'privacy_ack':True,'lang':'fr','channel':'wa'}
  r=anon.post(B+f'/public/w/{code}/submit',json={**base,'consent_contact':False}); chk('without her permission to be contacted the form is refused', r.status_code==422 and 'contact' in r.text, r.text)
  r=anon.post(B+f'/public/w/{code}/submit',json={**base,'privacy_ack':False}); chk('without the privacy notice the form is refused', r.status_code==422, r.text)
  r=anon.post(B+f'/public/w/{code}/submit',json={**base,'age_group':'under18'}); chk('a girl under 18 is told kindly; nothing is kept', r.status_code==422 and 'under18' in r.text and sql("select count(*) from intakes")=='0', r.text)
  r=anon.post(B+f'/public/w/{code}/submit',json={**base,'district':''}); chk('the membership form asks for the district', r.status_code==422, r.text)
  r=anon.post(B+f'/public/w/{code}/submit',json={**base,'email':'not-an-email'}); chk('a broken email is refused', r.status_code==422, r.text)
  p=logpos(); r=anon.post(B+f'/public/w/{code}/submit',json=base); chk('she sends the membership form and gets a reference', r.ok and r.json()['ref'].startswith('WD-') and r.json()['again'] is False, r.text); ref1=r.json()['ref']
  row=sql(f"select concat_ws('|',kind,network,status,channel,country_code,lang,notice_version,dedupe_hash<>'') from intakes where ref='{ref1}'")
  chk('it is routed to WGMN by her age group, kept with its channel and the privacy notice version', row=='membership|WGMN|received|wa|NG|fr|2026-12-21|1', row)
  chk('the campaign page asks no birth date, so none is kept', sql(f"select coalesce(dob,'none') from intakes where ref='{ref1}'")=='none')
  m=sent(p,base['email']); chk('she is acknowledged in French with her reference and what happens next', any('nous avons reçu votre formulaire' in x['s'] and ref1 in x['h'] and 'membre vérifié' in x['h'] for x in m), [x['s'] for x in m])
  p=logpos(); r=anon.post(B+f'/public/w/{code}/submit',json={**base,'region':'Kaduna','channel':'qr'}); chk('the same person sending again keeps her reference', r.ok and r.json()['ref']==ref1 and r.json()['again'] is True, r.text)
  chk('she is counted once, her details updated', sql(f"select concat(count(*),'|',max(submissions),'|',max(region)) from intakes where kind='membership'")=='1|2|Kaduna')
  r=anon.post(B+f'/public/w/{code}/submit',json={**base,'full_name':'Young One','email':f'young.{X}@example.org','age_group':'18-29','network':'WGMN'})
  chk('a young woman who picked WGMN is routed to WNNN by her age, her choice kept beside it', sql(f"select concat(network,'|',network_choice) from intakes where email='young.{X}@example.org'")=='WNNN|WGMN')
  # an existing member: same reply on screen, told by email to sign in
  p=logpos(); r=anon.post(B+f'/public/w/{code}/submit',json={**base,'full_name':'Lami Cv','email':l3_e,'lang':'en'})
  chk('someone who already has an account gets exactly the same reply on screen', r.ok and set(r.json())=={'ok','ref','again'}, r.text)
  chk('she is marked as already a member, linked to her account', sql(f"select concat(status,'|',user_id) from intakes where email='{l3_e}'")==f'existing_member|{l3_id}')
  m=sent(p,l3_e); chk('her email tells her to sign in, not to register again', any('already have a WDOS account' in x['h'] for x in m), [x['h'][:200] for x in m])
  r=anon.post(B+f'/public/w/{code}/submit',json={**base,'email':f'bot.{X}@example.org','website':'http://spam'}); chk('a robot filling the hidden box gets a reply but nothing is kept', r.ok and sql(f"select count(*) from intakes where email='bot.{X}@example.org'")=='0')
  # African and diaspora leadership interest
  sql('delete from login_attempts')
  r=hq.post(B+'/hq/campaigns',json={'title':'Be the one to open the door','code':'africa-'+X,'kind':'eoi_africa','status':'live'}); af=r.json()['campaign']
  r=hq.post(B+'/hq/campaigns',json={'title':'Across borders, one purpose','code':'diaspora-'+X,'kind':'eoi_diaspora','status':'live','test':True}); di=r.json()['campaign']
  pa=anon.get(B+f'/public/w/{af["code"]}').json(); pd=anon.get(B+f'/public/w/{di["code"]}').json()
  chk('the African form lists the 55 African Union entries', len(pa['countries'])==55 and any(x['code']=='EH' for x in pa['countries']), len(pa['countries']))
  chk('the diaspora form lists every other country and no African one', len(pd['countries'])>=130 and not any(x['code'] in ('NG','KE','EH') for x in pd['countries']) and any(x['code']=='GB' for x in pd['countries']))
  chk('Nigeria shows WGMN already present (a leader serves there)', next(x for x in pa['countries'] if x['code']=='NG')['WGMN'] is True)
  hq.post(B+'/hq/campaigns/owners',json={'eoi_WGMN':hq_id,'eoi_WNNN':0})
  eoi={'full_name':'Grace Owusu'+X,'contact_method':'whatsapp','phone':'+23320555'+X,'age_group':'30+','network':'unsure','country':'GH','region':'Ashanti','interest':'country_lead','motivation':'I have led women\'s groups in Kumasi for ten years and know the associations.','capacity':'Ten hours a week; Twi and English.','languages':'Twi, English','consent_contact':True,'privacy_ack':True,'lang':'en','channel':'partner'}
  r=anon.post(B+f'/public/w/{af["code"]}/submit',json={**eoi,'country':'GB'}); chk('the African form refuses a country outside Africa', r.status_code==422 and 'African' in r.text, r.text)
  r=anon.post(B+f'/public/w/{af["code"]}/submit',json={**eoi,'motivation':'short'}); chk('it asks why she wishes to serve, in a few sentences', r.status_code==422, r.text)
  r=anon.post(B+f'/public/w/{af["code"]}/submit',json={**eoi,'phone':''}); chk('WhatsApp contact needs a phone number', r.status_code==422, r.text)
  r=anon.post(B+f'/public/w/{af["code"]}/submit',json=eoi); chk('she sends the African leadership interest form', r.ok, r.text); refA=r.json()['ref']
  chk('it is assigned to the officer HQ chose for WGMN leadership forms', sql(f"select assigned_to from intakes where ref='{refA}'")==str(hq_id))
  chk('the officer is told at once', sql(f"select count(*) from notifications where user_id={hq_id} and url like '#/hq/intakes/%' and title like '%Ghana%'")>='1')
  r=anon.post(B+f'/public/w/{di["code"]}/submit',json={**eoi,'country':'KE'}); chk('the diaspora form refuses an African country', r.status_code==422, r.text)
  r=anon.post(B+f'/public/w/{di["code"]}/submit',json={**eoi,'country':'GB','region':'London','email':f'grace.{X}@example.org','contact_method':'email','age_group':'18-29'}); chk('she can send the diaspora form too (it is a different form)', r.ok, r.text); refD=r.json()['ref']
  chk('a diaspora form from a test campaign is marked as a test, routed to WNNN by age and left unassigned', sql(f"select concat(is_test,'|',network,'|',coalesce(assigned_to,'none')) from intakes where ref='{refD}'")=='1|WNNN|none')
  # HQ: the queue, stages, invitations, downloads
  d=hq.get(B+'/hq/intakes?kind=eoi').json(); chk('HQ lists the leadership interest forms', {x['ref'] for x in d['items']}=={refA,refD} and d['summary']['open']==2, d['summary'])
  d=hq.get(B+'/hq/intakes?kind=membership&network=WNNN').json(); chk('and filters by form and network', len(d['items'])==1 and d['items'][0]['network']=='WNNN')
  iA=int(sql(f"select id from intakes where ref='{refA}'")); one=hq.get(B+f'/hq/intakes/{iA}').json()
  chk('one form shows everything she sent and its history', one['phone'].startswith('+23320555') and 'Kumasi' in one['motivation'] and one['log'][0]['status']=='received' and one['staff'], one.get('log'))
  r=hq.post(B+f'/hq/intakes/{iA}',json={'status':'declined','note':''}); chk('declining needs a reason', r.status_code==422, r.text)
  r=hq.post(B+f'/hq/intakes/{iA}',json={'status':'appointed_now','note':'x'}); chk('an unknown stage is refused', r.status_code==422)
  r=hq.post(B+f'/hq/intakes/{iA}',json={'status':'screening','note':'Profile fits Ghana country lead.','assigned_to':hq_id}); chk('HQ moves it to screening with a note', r.ok and r.json()['item']['status']=='screening' and r.json()['item']['log'][-1]['note'].startswith('Profile fits'), r.text)
  r=hq.post(B+f'/hq/intakes/{iA}',json={'status':'interview','note':'Call booked.'}); chk('each stage is kept with time and who', r.ok and len(r.json()['item']['log'])==3 and r.json()['item']['log'][-1]['by']!='WDOS')
  iM=int(sql(f"select id from intakes where ref='{ref1}'")); p=logpos(); r=hq.post(B+f'/hq/intakes/{iM}/invite',json={})
  chk('HQ emails a membership applicant her sign-up link', r.ok and r.json()['item']['status']=='invited', r.text)
  m=sent(p,base['email']); chk('the link opens WDOS sign-up with the campaign kept, in her language', any(f'?c={code}&amp;i=' in x['h'] and '#/"' in x['h'] and 'adhésion' in x['h'] for x in m), [x['h'][:300] for x in m])
  r=hq.post(B+f'/hq/intakes/{iA}/invite',json={}); chk('a WhatsApp-only applicant: HQ is given her volunteer leader sign-up link to send by WhatsApp (v109.128)', r.status_code==422 and '#/join/WGMN' in r.text and 'i=' in r.text, r.text)
  c=hq.get(B+'/hq/intakes.csv?kind=eoi').content.decode('utf-8-sig'); rows_=list(csv.reader(io.StringIO(c)))
  chk('the forms download, with stage and who follows up', rows_[0][0]=='Reference' and len(rows_)==3 and any(r_[21]=='Interview or assessment' and r_[23] for r_ in rows_[1:]), rows_[:3])
  rep=hq.get(B+f'/hq/campaigns/{camp["id"]}').json()
  chk('the campaign figures: visits, plays, forms, per channel', rep['totals']['visit']==4 and rep['totals']['play']==1 and rep['intakes']['total']==3 and any(x['channel']=='wa' and x['visit']==2 for x in rep['channels']), rep['totals'])
  chk('form submissions are counted, people once', rep['totals']['submit']==4 and rep['intakes']['total']==3)
  lst=hq.get(B+'/hq/campaigns').json(); chk('the list shows each campaign with its figures and who follows up', any(x['code']==code and x['visits']==4 and x['forms']==3 for x in lst['campaigns']) and lst['owners']['eoi_WGMN']==hq_id)
  # who may see it
  chk('a volunteer leader cannot open the forms', l1.get(B+'/hq/intakes').status_code==403 and l1.get(B+'/hq/campaigns').status_code==403)
  sql(f"update users set role='hq_admin', hq_features='communications' where email='hq@test.local'"); hq2,_=login('hq@test.local','hq-password-1')
  rr=hq2.get(B+'/hq/intakes'); sql("update users set role='super_admin', hq_features=NULL where email='hq@test.local'"); hq,_=login('hq@test.local','hq-password-1')
  chk('HQ staff without the campaigns area are refused by the server', rr.status_code==403, rr.status_code)
  # automations: the morning reminder to officers, keeping periods
  sql(f"update intakes set status_at=utc_timestamp()-interval 4 day where id={iA}; delete from app_settings where k like 'intake_digest_%'; delete from notifications where title like '%waiting more than 3 days%'")
  before=int(sql(f"select count(*) from notifications where user_id={hq_id} and title like '%waiting more than 3 days%'")); cron()
  chk('an officer with a form waiting more than three days is reminded once a day', int(sql(f"select count(*) from notifications where user_id={hq_id} and title like '%waiting more than 3 days%'"))==before+1)
  cron(); chk('not twice the same day', int(sql(f"select count(*) from notifications where user_id={hq_id} and title like '%waiting more than 3 days%'"))==before+1)
  young=sql(f"select id from intakes where email='young.{X}@example.org'")
  sql(f"update intakes set updated_at=utc_timestamp()-interval 13 month where id={young}"); sql(f"update intakes set created_at=utc_timestamp()-interval 31 day where ref='{refD}'"); cron()
  chk('a form that led nowhere is deleted after 12 months, with its history', sql(f"select count(*) from intakes where id={young}")=='0' and sql(f"select count(*) from intake_log where intake_id={young}")=='0')
  chk('test forms are deleted after 30 days', sql(f"select count(*) from intakes where ref='{refD}'")=='0')
  chk('other forms stay', sql(f"select count(*) from intakes where id in ({iA},{iM})")=='2')
  # deletion
  r=hq.post(B+f'/hq/campaigns/{camp["id"]}/delete',json={}); chk('a campaign with real forms needs its link name typed', r.status_code==422 and 'real forms' in r.text, r.text)
  r=hq.post(B+f'/hq/campaigns/{camp["id"]}/delete',json={'confirm':code}); chk('with it, the campaign is deleted with its forms', r.ok and r.json()['deleted_forms']==2 and sql(f"select count(*) from intakes where campaign_id={camp['id']}")=='0', r.text)
  chk('its video file and figures are gone too', not os.path.exists(f'/home/claude/wdos-php/storage/ann/video-{vid}.bin') and sql(f"select count(*) from campaign_stats where campaign_id={camp['id']}")=='0' and sql(f"select count(*) from ann_videos where id={vid}")=='0')
  chk('its page is closed', anon.get(B+f'/public/w/{code}').status_code==404)
  r=hq.post(B+f'/hq/campaigns/{di["id"]}/delete',json={}); chk('a test campaign is deleted straight away', r.ok)
  # erase: her own intake goes with her account
  sql(f"insert into intakes (ref,kind,full_name,dedupe_hash,status,status_at,user_id,created_at,updated_at) values ('WD-ER{X[:4]}','membership','Erase Me','{X}er','existing_member',utc_timestamp(),{l2_id},utc_timestamp(),utc_timestamp())")
  r=hq.post(B+f'/hq/members/{l2_id}/erase',json={'reason':'Privacy request (test), by email','confirm_password':'hq-password-1'})
  chk('erasing a person deletes the forms linked to her account', r.ok and sql(f"select count(*) from intakes where user_id={l2_id}")=='0', r.text)
  # the new pages load and pass the syntax check
  for pth in ['/js/pages/watch.js','/js/pages/campaigns.js','/js/annplus.js','/js/pages/engagement.js']:
    rr=requests.get(O+pth); chk(f'{pth} is served', rr.ok and len(rr.text)>2000)
  chk('the build is v109.127', requests.get(B+'/config').json()['build']=='v109.128')
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
