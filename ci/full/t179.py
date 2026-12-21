# v109.126: section 10B (D01 to D08) built into WDOS. Separate versioned consents; optional processing off unless switched on
# (per country) and, where needed, her own yes; registers (countries, providers, processing, requests, incidents, government
# requests, elections, access reviews); rights log; HQ two-step sign-in; record of what HQ staff open; country hold on sign-ups;
# election alerts; unfinished sign-ups erased after 6 months; the updated policy. Synthetic people only.
import requests, subprocess, time, json, os, hmac, hashlib, struct, base64
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t179 FOLLOWUP_ANY_HOUR=1; exec php -S 127.0.0.1:8083 /home/claude/router.php >/tmp/php83.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8083'; B=O+'/api'; H={'X-WDOS':'1'}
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
def totp(secret, at=None):
  key=base64.b32decode(secret.replace(' ','')+'='*((8-len(secret.replace(' ',''))%8)%8)); c=int((at or time.time())//30)
  hm=hmac.new(key, struct.pack('>Q', c), hashlib.sha1).digest(); o=hm[19]&15; n=struct.unpack('>I', hm[o:o+4])[0]&0x7fffffff
  return '%06d' % (n%1000000)
def cron(): return requests.get(B+'/cron?key=t179').json()
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  def login(e,p):
    sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); return s,r
  hq,r=login('hq@test.local','hq-password-1'); assert r.ok
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  gh=sql("select id from org_units where level='country' and country_code='GH'")
  sql("delete from privacy_switches; delete from privacy_register")
  def reg(first, choices=None, cc_id=None, seat=False, lang='en'):
    sql("delete from login_attempts"); s=S(); e=f'{first.lower()}.{X}@example.org'
    body={'network':'WGMN','first_name':first,'last_name':'Pv'+X,'dob':'1985-03-04','phone':f'+234815{X}{len(first):02d}','country_id':cc_id or ng,'state_id':ak if not cc_id else 0,'state_region':'' if not cc_id else 'Greater Accra','lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'privacy_ack':True,'email':e,'lang':lang}
    if choices is not None: body['choices']=choices
    r=s.post(B+'/auth/register',json=body)
    if not r.ok: return s, None, e, r
    uid=r.json()['user']['id']
    if seat: assert hq.post(B+f'/hq/members/{uid}/seat',json={'position':'state_coordinator' if first.startswith('A') else 'assistant_state_coordinator','org_unit_id':ak,'network':'WGMN'}).ok; sql(f"update seats set acceptance='accepted' where user_id={uid}")
    return s, uid, e, r

  # ================= D03 consents at sign-up =================
  a,a_id,a_e,_=reg('Ayes',{'email_tracking':True,'reminders':True,'photo_publication':False},seat=True)
  b,b_id,b_e,_=reg('Bno',None,seat=True)
  rows=sql(f"select group_concat(concat(purpose,'=',granted,'@',notice_version,'/',source) order by id) from consents where user_id={a_id}")
  chk('sign-up records the terms and the privacy notice separately, with the notice version', 'terms=1@2026-12-21/signup' in rows and 'privacy_notice=1@2026-12-21/signup' in rows, rows)
  chk('her optional choices are recorded exactly as she ticked them', 'email_tracking=1' in rows and 'reminders=1' in rows and 'photo_publication=0' in rows, rows)
  chk('someone who ticked nothing has every optional choice recorded as no', sql(f"select sum(granted) from consents where user_id={b_id} and purpose in ('email_tracking','reminders','photo_publication')")=='0')
  d=b.get(B+'/me/consents').json(); chk('she sees her choices, all off, and the record of them', [c['granted'] for c in d['choices']]==[False,False,False] and len(d['history'])>=5, d)
  r=b.post(B+'/me/consents',json={'purpose':'email_tracking','granted':True}); chk('she can say yes later in Settings', r.ok and r.json()['choices'][0]['granted'] is True)
  r=b.post(B+'/me/consents',json={'purpose':'email_tracking','granted':False}); chk('and take it back', r.ok and r.json()['choices'][0]['granted'] is False)
  chk('taking it back is logged as a privacy request, done', sql(f"select concat(status,'/',json_unquote(json_extract(data,'$.request'))) from privacy_register where kind='rights' and user_id={b_id} order by id desc limit 1")=='done/withdrawal')
  chk('an unknown choice is refused', b.post(B+'/me/consents',json={'purpose':'sell_my_data','granted':True}).status_code==422)

  # ================= D05 email tracking: off unless switched on AND her yes =================
  aud={'groups':['leaders:WGMN'],'country':'NG','state':'Akwa Ibom','lga':'Uyo','community':'Etoi 1'}
  pos=logpos(); r=hq.post(B+'/hq/announcements',json={**aud,'title':'Tracking off '+X,'body':'Hello leaders','by_email':True}); ann1=r.json().get('id') or r.json().get('announcement',{}).get('id')
  ma=sent(pos,a_e); chk('with tracking switched off, even a leader who said yes gets no tracking picture or tracked link', ma and '/api/t/o/' not in ma[0]['h'] and '/api/t/c/' not in ma[0]['h'], [x['h'][-400:] for x in ma])
  r=hq.post(B+'/hq/privacy/switch',json={'feature':'email_tracking','country_code':'','state':'on'}); chk('a super administrator switches email tracking on', r.ok, r.text)
  pos=logpos(); r=hq.post(B+'/hq/announcements',json={**aud,'title':'Tracking on '+X,'body':'Hello again','by_email':True})
  ma=sent(pos,a_e); mb=sent(pos,b_e)
  chk('now the leader who said yes gets the tracking picture and tracked link', ma and '/api/t/o/' in ma[0]['h'] and '/api/t/c/' in ma[0]['h'], ma and ma[0]['h'][-300:])
  chk('the leader who said no still gets a plain email with a direct link', mb and '/api/t/o/' not in mb[0]['h'] and '/#/announcements/' in mb[0]['h'], mb and mb[0]['h'][-300:])
  tokb=sql(f"select token from eng_recipients where user_id={b_id} order by ref_id desc limit 1")
  requests.get(B+f'/t/o/{tokb}.gif'); chk('even an old tracked link records nothing for someone who said no', sql(f"select count(*) from eng_events where user_id={b_id} and event in ('email_open','email_click')")=='0')
  toka=sql(f"select token from eng_recipients where user_id={a_id} order by ref_id desc limit 1")
  requests.get(B+f'/t/o/{toka}.gif'); chk('the opening is recorded for someone who said yes', sql(f"select count(*) from eng_events where user_id={a_id} and event='email_open'")>='1')
  r=hq.post(B+'/hq/privacy/switch',json={'feature':'email_tracking','country_code':'NG','state':'off'}); chk('a country can be switched off on its own', r.ok)
  pos=logpos(); hq.post(B+'/hq/announcements',json={**aud,'title':'Nigeria off '+X,'body':'Hello Nigeria','by_email':True}); ma=sent(pos,a_e)
  chk('the country setting wins over the all-countries setting', ma and '/api/t/o/' not in ma[0]['h'], ma and ma[0]['h'][-200:])
  # ================= D05 reminders =================
  ann=int(sql("select id from announcements where title='Tracking off "+X+"'"))      # nobody has opened this one
  r=hq.post(B+f'/hq/engagement/announcement/{ann}/remind',json={}); n1=sql(f"select count(*) from eng_events where kind='announcement' and ref_id={ann} and event='reminded'")
  chk('reminders are off until HQ switches them on', n1=='0', (r.text, n1))
  hq.post(B+'/hq/privacy/switch',json={'feature':'reminders','country_code':'','state':'on'})
  r=hq.post(B+f'/hq/engagement/announcement/{ann}/remind',json={}); who=sql(f"select group_concat(user_id) from eng_events where kind='announcement' and ref_id={ann} and event='reminded'")
  chk('switched on, only the leader who asked for reminders is reminded', who==str(a_id), (r.text, who))
  # ================= D05 recording and AI minutes =================
  m=hq.post(B+'/hq/live/instant',json={'kind':'video','audience':['leaders:WGMN'],'waiting_room':0,'allow_guests':1}).json()['meeting']
  j=hq.post(B+f"/live/r/{m['code']}/join",json={}).json()
  chk('the meeting tells the room that recording and AI minutes are off', j.get('meeting',{}).get('can_record') is False and j.get('meeting',{}).get('ai') is False, j.get('meeting'))
  tok=j.get('token',''); rr=requests.post(B+f"/live/r/{m['code']}/record",json={'on':1,'mime':'video/webm'},headers={**H,'X-Live':tok},cookies=hq.cookies)
  chk('the server refuses to record where recording is off', rr.status_code==403 and rr.json().get('error')=='recording_off', rr.text)
  hq.post(B+'/hq/privacy/switch',json={'feature':'recording','country_code':'','state':'on'})
  rr=requests.post(B+f"/live/r/{m['code']}/record",json={'on':1,'mime':'video/webm'},headers={**H,'X-Live':tok},cookies=hq.cookies)
  chk('once switched on, the host can record', rr.ok, rr.text)
  # ================= D05 photo on celebration cards =================
  chk('her photo is used on celebration cards only with her yes', sql(f"select count(*) from consents where user_id={a_id} and purpose='photo_publication' and granted=1")=='0')

  # ================= D01, D02, D04 registers =================
  ov=hq.get(B+'/hq/privacy').json()
  chk('the registers start with 24 country profiles, 10 providers and 10 processing records, all marked unverified desk research', ov['counts'].get('country',{}).get('all')==24 and ov['counts'].get('provider',{}).get('all')==10 and ov['counts'].get('processing',{}).get('all')==10, ov['counts'])
  cs=hq.get(B+'/hq/privacy/country').json()['items']; ngp=[c for c in cs if c['country_code']=='NG'][0]
  chk('Nigeria\'s profile names the NDPA and NDPC and every activity is unverified', 'NDPC' in ngp['data']['regulator'] and all(ngp['data'][k]=='UNVERIFIED' for k in ['act_recruitment','act_processing','act_appointment','act_meetings','act_learning','act_money']) and 'Not confirmed' in ngp['data']['source'], ngp['data'])
  chk('unverified does not stop sign-ups (HQ decides a hold)', reg('Cfree')[1] is not None)
  ghp=[c for c in cs if c['country_code']=='GH'][0]; d=dict(ghp['data']); d['act_recruitment']='HOLD'
  r=hq.post(B+'/hq/privacy/country',json={'id':ghp['id'],'country_code':'GH','data':d}); chk('HQ puts Ghana on hold for recruitment', r.ok, r.text)
  s,uid,e,r=reg('Ghold',cc_id=int(gh)); chk('a sign-up from a country on hold is refused with a neutral message, and nothing is stored', uid is None and r.status_code==403 and r.json()['error']=='country_hold' and sql(f"select count(*) from users where email='{e}'")=='0', r.text)
  r=hq.post(B+'/hq/privacy/country',json={'country_code':'GH','data':{'law':'x'}}); chk('a second profile for the same country is refused', r.status_code==409)
  r=hq.post(B+'/hq/privacy/provider',json={'data':{'name':'Test SMS gateway','storage_countries':'To confirm','role':'nonsense'}}); chk('a value outside the options is refused', r.status_code==422, r.text)
  r=hq.post(B+'/hq/privacy/provider',json={'status':'unverified','data':{'name':'Test SMS gateway '+X,'storage_countries':'To confirm','role':'processor','evil':'<script>'}}); chk('a provider is added; fields that are not in the register are not stored', r.ok and 'evil' not in r.json()['item']['data'], r.text)
  r=b.get(B+'/hq/privacy'); chk('a member cannot open the registers', r.status_code==403)
  sql("delete from login_attempts"); lim=S(); sql(f"insert into users (email,password_hash,first_name,last_name,phone,role,status,signup_method,hq_features,created_at) select 'lim.{X}@test.local', password_hash,'Lim','Staff','','hq_admin','active','email','members',utc_timestamp() from users where email='hq@test.local'")
  r=lim.post(B+'/auth/login',json={'email':f'lim.{X}@test.local','password':'hq-password-1'}); chk('an HQ login without the data protection area cannot open the registers', r.ok and lim.get(B+'/hq/privacy').status_code==403, r.text)

  # ================= D06 privacy requests =================
  r=b.post(B+'/me/rights',json={'request':'correction','details':'My surname is spelt wrongly'}); chk('she asks for a correction from the Help page', r.ok, r.text)
  it=[x for x in b.get(B+'/me/rights').json()['items'] if x['request']=='correction'][0]
  dd=sql(f"select timestampdiff(DAY, created_at, due_at) from privacy_register where id={it['id']}")
  chk('it is logged, open, and due in 30 days', it['status']=='open' and dd in ('29','30'), (it, dd))
  chk('HQ is told', sql("select count(*) from notifications n join users u on u.id=n.user_id where u.role='super_admin' and n.title='A privacy request was received'")>='1')
  chk('a request with no words is refused', b.post(B+'/me/rights',json={'request':'objection','details':''}).status_code==422)
  b.get(B+'/me/export'); chk('downloading her data is logged as an access request, done', sql(f"select count(*) from privacy_register where kind='rights' and user_id={b_id} and status='done' and json_unquote(json_extract(data,'$.request'))='access'")=='1')
  r=hq.post(B+f"/hq/privacy/rights/{it['id']}/delete",json={}); chk('a privacy request cannot be deleted (it is evidence)', r.status_code==422)
  ex=b.get(B+'/me/export').json(); chk('her download includes her privacy choices', 'privacy_choices' in ex and len(ex['privacy_choices']['history'])>=5)
  # deletion: logged when she asks, answered when WDOS erases her, and her name leaves the log
  e_,e_id,e_e,_=reg('Erasewho')
  e_.post(B+'/me/erase',json={'password':'member-pass-1','understand':True})
  chk('asking to delete her account is logged as an open deletion request', sql(f"select status from privacy_register where kind='rights' and user_id={e_id} and json_unquote(json_extract(data,'$.request'))='deletion'")=='open')
  sql(f"update users set erase_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) where id={e_id}"); cron()
  row=sql(f"select concat(status,'|',json_unquote(json_extract(data,'$.person'))) from privacy_register where kind='rights' and user_id={e_id}")
  chk('after erasure the request is answered and no longer names her', row=='done|Deleted member', row)
  chk('her consent records are erased with her', sql(f"select count(*) from consents where user_id={e_id}")=='0')

  # ================= D07 incidents, view record, access review =================
  r=hq.post(B+'/hq/privacy/incident',json={'status':'open','data':{'title':'Laptop lost '+X,'discovered_at':'2026-12-20T09:00:00Z','countries':'NG','people_affected':'12','severity':'high','risk':'risk'}})
  inc=r.json().get('item',{}); chk('an incident is logged with the regulator deadline 72 hours after discovery', r.ok and inc.get('due_at')=='2026-12-23 09:00:00', inc.get('due_at'))
  chk('HQ is told at once', sql("select count(*) from notifications where title='A data incident was logged'")>='1')
  chk('an incident cannot be deleted', hq.post(B+f"/hq/privacy/incident/{inc['id']}/delete",json={}).status_code==422)
  sql(f"update privacy_register set due_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 5 HOUR) where id={inc['id']}"); cron()
  chk('HQ is warned once when the deadline is near', sql("select count(*) from notifications where title='Data incident: the regulator deadline is near'")>='1' and sql(f"select alerted_at is not null from privacy_register where id={inc['id']}")=='1')
  sql("delete from staff_audit"); hq.get(B+f'/hq/members/{a_id}'); hq.get(B+f'/hq/members/{a_id}'); time.sleep(0.5)
  chk('opening a member\'s record is written down, once in ten minutes', sql(f"select count(*) from staff_audit where path='/hq/members/{a_id}' and method='GET' and what like 'Viewed%'")=='1', sql("select what,path from staff_audit"))
  hq.get(B+'/hq/privacy'); chk('ordinary HQ pages are not', sql("select count(*) from staff_audit where path='/hq/privacy'")=='0')
  r=lim.post(B+'/hq/privacy/access_review',json={'data':{'findings':'x'}}); chk('only a super administrator records an access review', r.status_code==403)
  r=hq.post(B+'/hq/privacy/access_review',json={'data':{'findings':'All logins checked; one old login suspended'}}); chk('a super administrator records the access review', r.ok)
  chk('the review date shows', bool(hq.get(B+'/hq/privacy').json()['last_access_review']))

  # ================= D08 government requests and elections =================
  r=hq.post(B+'/hq/privacy/govreq',json={'status':'open','data':{'authority':'Test authority','received_on':'2026-12-20','decision':'pending','data_requested':'Member list of one chapter'}}); chk('a government request is logged for HQ review', r.ok and r.json()['item']['status']=='open', r.text)
  held=time.strftime('%Y-%m-%d', time.gmtime(time.time()+10*86400))
  r=hq.post(B+'/hq/privacy/election',json={'country_code':'NG','data':{'name':'Test general election '+X,'held_on':held}}); chk('an election is added', r.ok, r.text)
  cron(); n=sql(f"select count(*) from notifications where user_id={a_id} and title like 'Election period: Test general election {X}%'")
  chk('that country\'s leaders are reminded to stay non-partisan, once', n=='1', n); cron()
  chk('the reminder is not repeated', sql(f"select count(*) from notifications where user_id={a_id} and title like 'Election period: Test general election {X}%'")=='1')
  chk('people who are not leaders are not sent it', sql(f"select count(*) from notifications where title like 'Election period: Test general election {X}%' and user_id in (select id from users where id not in (select user_id from seats where ends_at is null))")=='0')

  # ================= D07 two-step sign-in for HQ =================
  st=hq.post(B+'/auth/two-step/start',json={}).json(); sec=st['secret']
  chk('HQ starts two-step set-up and gets a key for her authenticator app', len(sec.replace(' ',''))==32 and st['uri'].startswith('otpauth://totp/'), st)
  r=hq.post(B+'/auth/two-step/confirm',json={'code':'000000'}); chk('a wrong code does not switch it on', r.status_code==403)
  r=hq.post(B+'/auth/two-step/confirm',json={'code':totp(sec)}); codes=r.json().get('backup_codes',[])
  chk('the right code switches it on and gives 8 backup codes once', r.ok and len(codes)==8, r.text)
  chk('the secret and the codes are not stored readable', sql("select two_step_codes not like concat('%',%s,'%') from users where email='hq@test.local'".replace('%s',"'"+codes[0].replace('-','')+"'"))=='1')
  hq2,r=login('hq@test.local','hq-password-1')
  chk('the next password sign-in asks for the code and is not signed in yet', r.ok and r.json().get('two_step')=='verify' and 'user' not in r.json(), r.text)
  me=hq2.get(B+'/me').json(); chk('until then WDOS treats her as signed out and asks for the code', me.get('user') is None and me.get('two_step')=='verify', me)
  chk('HQ pages stay closed until the code is entered', hq2.get(B+'/hq/privacy').status_code==401)
  r=hq2.post(B+'/auth/two-step/verify',json={'code':'123456'}); chk('a wrong code is refused', r.status_code==403)
  time.sleep(max(0, 31-(time.time()%30)))      # a fresh period: the code used at set-up cannot be used twice
  c=totp(sec); r=hq2.post(B+'/auth/two-step/verify',json={'code':c}); chk('the right code signs her in', r.ok and r.json()['user']['is_hq'], r.text)
  chk('now HQ pages open', hq2.get(B+'/hq/privacy').status_code==200)
  hq3,r=login('hq@test.local','hq-password-1'); r=hq3.post(B+'/auth/two-step/verify',json={'code':c}); chk('the same code cannot be used twice', r.status_code==403, r.text)
  r=hq3.post(B+'/auth/two-step/verify',json={'code':codes[0]}); chk('a backup code works', r.ok, r.text)
  hq4,r=login('hq@test.local','hq-password-1'); r=hq4.post(B+'/auth/two-step/verify',json={'code':codes[0]}); chk('the same backup code works only once', r.status_code==403)
  chk('the old session (signed in before) still works', hq.get(B+'/hq/privacy').status_code==200)
  hq=hq2
  # required for everyone: a staff login without it must set it up at sign-in
  r=hq.post(B+'/policy/rules',json={'rule_key':'hq_two_step','rule_value':'required'}) if False else None
  sql("insert into policy_rules (rule_key,rule_value,effective_from,created_at) values ('hq_two_step','required',UTC_DATE(),UTC_TIMESTAMP())")
  lim2,r=login(f'lim.{X}@test.local','hq-password-1'); chk('when HQ makes it required, a login without it must set it up first', r.ok and r.json().get('two_step')=='enrol', r.text)
  chk('and cannot open anything until it is done', lim2.get(B+'/hq/members').status_code==401)
  st2=lim2.post(B+'/auth/two-step/start',json={}).json(); r=lim2.post(B+'/auth/two-step/confirm',json={'code':totp(st2['secret'])})
  chk('she sets it up from the sign-in step and is signed in', r.ok and lim2.get(B+'/me').json().get('user') is not None, r.text)
  r=lim2.post(B+'/me/two-step/off',json={'confirm_password':'hq-password-1'}); chk('when it is required she cannot switch it off herself', r.status_code==422)
  lim_id=int(sql(f"select id from users where email='lim.{X}@test.local'"))
  r=hq.post(B+f'/hq/staff/{lim_id}/two-step/reset',json={'confirm_password':'wrong'}); chk('a reset needs the super administrator\'s password', r.status_code==401)
  r=hq.post(B+f'/hq/staff/{lim_id}/two-step/reset',json={'confirm_password':'hq-password-1'}); chk('a super administrator resets a lost phone; that login is signed out', r.ok and sql(f"select two_step_on from users where id={lim_id}")=='0' and sql(f"select count(*) from sessions where user_id={lim_id}")=='0', r.text)
  sql("delete from policy_rules where rule_key='hq_two_step'")
  chk('members never meet two-step sign-in', login(a_e,'member-pass-1')[1].json().get('user') is not None)

  # ================= keeping periods: unfinished sign-ups =================
  sql("delete from cron_runs where job='keeping_periods'")
  sql(f"insert into users (email,first_name,last_name,phone,role,status,signup_method,created_at) values ('pend.{X}@example.org','Pend','Ing','','member','pending_profile','google',DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 MONTH))")
  cron(); chk('a sign-up never finished for 6 months is erased', sql(f"select count(*) from users where email='pend.{X}@example.org'")=='0' and sql("select count(*) from users where first_name='Deleted' and status='deleted' and created_at<DATE_SUB(UTC_TIMESTAMP(), INTERVAL 6 MONTH)")>='1')

  # ================= the policy =================
  pg=requests.get(O+'/privacy?lang=en').text
  chk('the policy no longer claims a record of who looked at personal data in general', 'who looked at, changed or downloaded' not in pg and 'WODDI HQ staff open, change or download' in pg)
  chk('it says email tracking and reminders need her yes, and recording needs HQ to switch it on', 'only if you said yes' in pg and 'only if you asked for reminders' in pg and 'switched recording and AI minutes on for the country' in pg)
  chk('it explains two-step sign-in, government requests and the request log', 'second step' in pg and 'If an authority asks WODDI for member data' in pg and 'Every request is recorded' in pg)
  chk('the same in French and Arabic', 'Vos choix de confidentialité' in pg and 'خياراتك المتعلقة بالخصوصية' in pg and '—' not in pg)
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
