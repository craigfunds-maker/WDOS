# v109.128: (1) the leadership activation switched off: a woman who applies for a free seat is appointed at once; a held seat waits for
# HQ; HQ's one button seats everyone still on an activation; switched back on, the Day 1 to 3 / 1 to 7 activation returns.
# (2) the four Facebook-ad Google Forms imported into Forms received: routing, date of birth, duplicates, existing members, bad rows.
# (3) the sign-up link that fills in her details, and the intake marked Registered when she joins. Synthetic people only.
import requests, subprocess, time, json, os
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t181; exec php -S 127.0.0.1:8088 /home/claude/router.php >/tmp/php88.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8088'; B=O+'/api'; H={'X-WDOS':'1'}
def logpos(): return os.path.getsize('/tmp/aimock.log') if os.path.exists('/tmp/aimock.log') else 0
def sent(since, to):
  out=[]; time.sleep(1.5)
  with open('/tmp/aimock.log') as f:
    f.seek(since)
    for l in f:
      try: j=json.loads(l)
      except Exception: continue
      if 'smtp' in j.get('path','') and isinstance(j.get('body'),dict):
        b=j['body']
        if (b.get('to') or [{}])[0].get('email','')==to: out.append({'s':b.get('subject',''),'h':b.get('htmlContent','')})
  return out
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  sql("delete from login_attempts"); hq=S(); assert hq.post(B+'/auth/login',json={'email':'hq@test.local','password':'hq-password-1'}).ok
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  sql("delete from intakes; delete from intake_log; delete from app_settings where k='policy_leader_activation'")
  def reg(first, net='WGMN', pos=None, extra=None, email=None):
    sql("delete from login_attempts"); s=S(); e=email or f'{first.lower()}.{X}@example.org'
    b={'network':net,'first_name':first,'last_name':'Ac'+X,'dob':('2001-03-04' if net=='WNNN' else '1985-03-04'),'phone':f'+234815{X}{len(first):02d}','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'email':e,'lang':'en'}
    if pos: b['referral']={'position':pos}
    if extra: b.update(extra)
    r=s.post(B+'/auth/register',json=b); assert r.ok, r.text[:300]; return s, r.json()['user']['id'], e
  sql("delete from policy_rules where rule_key='leader_activation'")
  r=hq.post(B+'/policy',json={'key':'leader_activation','value':'sometimes'}); chk('the policy exists and only takes its two values', r.status_code==422, r.text)
  # ---- (1) no activation
  p=logpos(); s1,u1,e1=reg('Ada'+X[:2], pos='assistant_state_coordinator')
  a=sql(f"select concat(route,'|',status,'|',outcome) from activations where user_id={u1} order by id desc limit 1")
  chk('a woman applying for a free seat does no activation: recorded as a direct appointment', a=='direct|completed|selected', a)
  chk('she is appointed to the seat at once', sql(f"select concat(position_code,'|',network,'|',org_unit_id) from seats where user_id={u1} and ends_at is null")==f'assistant_state_coordinator|WGMN|{ak}')
  m=sent(p,e1); chk('she is told by email that she is now a volunteer leader, with no word of an activation', any('You are now <b>' in x['h'] and 'activation' not in x['h'].lower() for x in m), [x['s'] for x in m])
  chk('she has no activation to do', s1.get(B+'/me').json().get('todo',{}).get('activation') in (False, None))
  s2,u2,e2=reg('Bisi'+X[:2], pos='assistant_state_coordinator')
  a2=sql(f"select concat(route,'|',status) from activations where user_id={u2} order by id desc limit 1")
  chk('a second woman for the same seat is not put in it: she waits for HQ', a2=='direct|submitted' and sql(f"select count(*) from seats where user_id={u2} and ends_at is null")=='0', a2)
  chk('HQ is told once to place her', sql(f"select count(*) from activity_log where action='activation_seat_held' and subject_id={u2}")=='1')
  d=hq.get(B+'/hq/activations?route=direct').json(); chk('HQ sees her under Direct appointment, awaiting review', d['direct_on'] is True and any(x['user_id']==u2 and x['status']=='submitted' for x in d['items']), d.get('counts'))
  sql(f"update seats set ends_at=utc_timestamp() where user_id={u1}"); requests.get(B+'/cron?key=t181')
  chk('once the seat is free WDOS seats her by itself', sql(f"select count(*) from seats where user_id={u2} and ends_at is null")=='1')
  # v109.138: the switch is gone; activations left from before are still appointed with the one button
  r=hq.post(B+'/policy',json={'key':'leader_activation','value':'on','note':'test'}); chk('the activation switch is gone and cannot be put back on', r.status_code==422, r.text)
  s3,u3,e3=reg('Chi'+X[:2], pos='assistant_state_coordinator')
  a3=sql(f"select concat(route,'|',status) from activations where user_id={u3} order by id desc limit 1")
  chk('a new volunteer leader is still appointed directly, with no activation days', a3.startswith('direct|'), a3)
  sql(f"update seats set ends_at=utc_timestamp() where user_id in ({u2},{u3}) and ends_at is null")
  sql(f"insert into activations (user_id,route,network,position_code,org_unit_id,area_label,referrer_name,status,deadline,started_at) select {u3},'open7',network,position_code,org_unit_id,area_label,'','in_progress',curdate() + interval 3 day,utc_timestamp() from activations where user_id={u3} order by id desc limit 1")      # one left over from before (synthetic)
  n=hq.get(B+'/hq/activations?route=open7').json()['still_on_activation']
  r=hq.post(B+'/hq/activations/appoint-open',json={'expect':n+5}); chk('HQ must confirm how many will be appointed', r.status_code==409 and str(n) in r.text, r.text)
  r=hq.post(B+'/hq/activations/appoint-open',json={'expect':n}); chk('everyone still on an activation is appointed with one button', r.ok and r.json()['appointed']>=1 and sql(f"select count(*) from seats where user_id={u3} and ends_at is null")=='1', r.text)
  chk('her activation is closed as selected', sql(f"select concat(status,'|',outcome) from activations where user_id={u3} order by id desc limit 1")=='completed|selected')
  # ---- (2) Google Form import
  head=['Timestamp','Your age group','First name','Last name (surname)','Date of birth','Email address','Phone number (WhatsApp if you have it), with country code','Preferred language','Country where you live','State, region or province','LGA, district or city','Community, town or ward','Leadership level you are applying for','The place you would lead','Why do you want to serve as a volunteer leader?','Your leadership, community or volunteer experience','Hours you can give each week','Languages you speak','Have you led a group, association or project before?','How did you hear about WODDI?','Who referred you? (name or WODDI referral code)','Your agreement']
  import csv, io
  def mk(rows):
    b=io.StringIO(); w=csv.writer(b); w.writerow(head); [w.writerow(r) for r in rows]; return b.getvalue()
  base=['21/12/2026 10:00:00','30 years or above','Ngozi','Okeke','04/03/1980',f'ngozi.{X}@example.org','+234 803 111 2222','French','Nigeria','Enugu','Nsukka','Ward 4','State or region','','I want to organise women in Enugu, as I have done for ten years.','Women\'s association chair, 2015 to now','6 to 10 hours','Igbo, English','Yes','Facebook ad','','I agree...; I have read...']
  rows=[base,
    [*base[:2],'Grace','Mensah','1985-07-09',f'grace.{X}@example.org','+44 7700 900000','English','United Kingdom','England','London','Peckham',*base[12:]],
    [*base[:2],'Young','Lady','10/10/2001',f'young.{X}@example.org','+234 803 333 4444','English','Nigeria','Lagos','Ikeja','Allen',*base[12:]],
    [*base[:2],'Too','Young','01/01/2012',f'kid.{X}@example.org','+234 803 555 6666','English','Nigeria','Lagos','Ikeja','Allen',*base[12:]],
    ['21/12/2026 10:05:00','18 to 29 years']+['']*20,
    [*base[:2],'Bad','Country','01/01/1980',f'bad.{X}@example.org','+1 555 000','English','Atlantis','X','Y','Z',*base[12:]],
    [*base[:2],'Ngozi','Okeke-Updated','04/03/1980',f'ngozi.{X}@example.org','+234 803 111 2222','French','Nigeria','Enugu','Nsukka','Ward 5',*base[12:]],
    [*base[:2],'Ada','Ac'+X,'04/03/1985',e1,'+234 1','English','Nigeria','Akwa Ibom','Uyo','Etoi 1',*base[12:]]]
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_MEMBER','csv':mk(rows),'invite':False}); chk('a leadership file imported as a membership form is refused, saying it is a leadership form', r.status_code==422 and 'leadership form' in r.text, r.text)
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':'a,b\n1,2\n'}); chk('a file that is not the form is refused', r.status_code==422, r.text)
  p=logpos(); r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(rows),'invite':True}); res=r.json() if r.ok else {}
  chk('the WGMN leadership responses are imported', r.ok and res['added']==3 and res['updated']==1 and res['existing_members']==1, r.text)
  chk('the "wrong network" row and the under-18 row are skipped', res.get('skipped')==2, res)
  chk('a row with an unknown country is reported, not imported', any('Atlantis' in p_['issue'] for p_ in res.get('problems',[])), res.get('problems'))
  chk('an under-18 by her date of birth keeps nothing', sql(f"select count(*) from intakes where email='kid.{X}@example.org'")=='0')
  ng_=sql(f"select concat_ws('|',kind,network,country_code,region,district,community,lang,dob,first_name,last_name,channel,form_key,heard,status) from intakes where email='ngozi.{X}@example.org'")
  chk('Nigeria goes to African leadership, with everything WDOS sign-up needs', ng_==f'eoi_africa|WGMN|NG|Enugu|Nsukka|Ward 5|fr|1980-03-04|Ngozi|Okeke-Updated|fb|WGMN_LEAD|Facebook ad|invited', ng_)
  chk('the United Kingdom goes to diaspora leadership', sql(f"select kind from intakes where email='grace.{X}@example.org'")=='eoi_diaspora')
  chk('a 25-year-old on the WGMN form is moved to WNNN by her date of birth', sql(f"select concat(network,'|',network_choice) from intakes where email='young.{X}@example.org'")=='WNNN|WGMN')
  chk('her extra answers are kept for HQ', 'Hours each week' in sql(f"select extra from intakes where email='ngozi.{X}@example.org'"))
  chk('an existing member is linked, not invited', sql(f"select concat(status,'|',user_id) from intakes where email='{e1}'")==f'existing_member|{u1}')
  m=sent(p,f'ngozi.{X}@example.org'); link=''
  import re
  for x in m:
    mm=re.search(r'href="(http[^"]*\?i=[^"]+)"',x['h'])
    if mm: link=mm.group(1).replace('&amp;','&')
  chk('she is emailed a sign-up link in French that opens the WGMN leader sign-up', link!='' and link.endswith('#/join/WGMN') and any('candidature' in x['s'] for x in m), [x['s'] for x in m])
  tok=re.search(r'[?&]i=([A-Za-z0-9_-]+)',link).group(1) if link else 'x'*24
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(rows),'invite':False}); chk('importing the same file again counts nobody twice', r.ok and r.json()['added']==0 and sql("select count(*) from intakes")=='4', r.text)
  # membership form, date written month first
  mhead=head[:12]+['Are you already in a WODDI chapter?','Name or place of your chapter','What interests you most?','Would you also like to serve as a volunteer leader later?','How did you hear about WODDI?','Who referred you? (name or WODDI referral code)','Your agreement']
  b=io.StringIO(); w=csv.writer(b); w.writerow(mhead); w.writerow(['12/21/2026 9:00:00','18 to 29 years','Zainab','Bello','12/25/2003',f'zainab.{X}@example.org','+234 805 000 1111','Arabic','Ghana','Ashanti','Kumasi','Asafo','No, please place me in a chapter near me','','Learning and skills, Growing as a leader','Yes','Instagram','','ok'])
  r=hq.post(B+'/hq/intakes/import',json={'form':'WNNN_MEMBER','csv':b.getvalue(),'invite':False,'test':True})
  z=sql(f"select concat_ws('|',kind,network,dob,chapter_status,lang,channel,is_test) from intakes where email='zainab.{X}@example.org'")
  chk('a WNNN membership row: month-first date read right, chapter wish, language, Instagram, marked as a test', r.ok and z=='membership|WNNN|2003-12-25|no|ar|ig|1', (r.text, z))
  # ---- (3) the sign-up link fills in her details
  pre=requests.get(B+f'/public/intake/{tok}',headers=H).json().get('prefill',{})
  chk('her link fills in her name, birth date, email, phone, country and place', pre.get('first_name')=='Ngozi' and pre.get('dob')=='1980-03-04' and pre.get('email')==f'ngozi.{X}@example.org' and pre.get('country_id')==ng and pre.get('state')=='Enugu' and pre.get('lga')=='Nsukka' and pre.get('lead') is True, pre)
  chk('a made-up link fills in nothing', requests.get(B+'/public/intake/'+'A'*30,headers=H).status_code==404)
  en=int(sql("select id from org_units where level='state_region' and name='Enugu'") or ak)
  s5,u5,_=reg('Ngozi', pos='state_coordinator', email=f'ngozi.{X}@example.org', extra={'intake':tok,'state_id':en,'lga':'Nsukka','community':'Ward 5'})
  chk('when she registers, her form is linked to her account and marked Registered', sql(f"select concat(status,'|',user_id,'|',coalesce(invite_token,'none')) from intakes where email='ngozi.{X}@example.org'")==f'registered|{u5}|none')
  chk('and, choosing a free seat, she is appointed at once', sql(f"select count(*) from seats where user_id={u5} and ends_at is null")=='1')
  chk('her link cannot be used again', requests.get(B+f'/public/intake/{tok}',headers=H).status_code==404)
  p=logpos(); r=hq.post(B+'/hq/intakes/invite-all?kind=membership',json={}); chk('HQ sends the sign-up link to everyone listed who has not had it', r.ok and r.json()['sent']==1 and sql(f"select status from intakes where email='zainab.{X}@example.org'")=='invited', r.text)
  m=sent(p,f'zainab.{X}@example.org'); chk('a membership link opens the ordinary sign-up, in Arabic', any('#/"' in x['h'] and 'أكملي عضويتك' in x['s'] for x in m), [x['s'] for x in m])
  chk('the build is current', requests.get(B+'/config').json()['build']=='v109.135')
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
