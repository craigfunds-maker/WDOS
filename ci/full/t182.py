# v109.129: HQ onboards the Facebook-ad Google Form applicants into WDOS from their answers. Each is emailed at once with what she now is
# (position and place, or member and place). A serving leader is never replaced. Works for any country, not only Nigeria. Synthetic people only.
import requests, subprocess, time, json, os, csv, io, re
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t182; exec php -S 127.0.0.1:8088 /home/claude/router.php >/tmp/php88.log 2>&1"], start_new_session=True); time.sleep(1.5)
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
LHEAD=['Timestamp','Your age group','First name','Last name (surname)','Date of birth','Email address','Phone number (WhatsApp if you have it), with country code','Preferred language','Country where you live','State, region or province','LGA, district or city','Community, town or ward','Leadership level you are applying for','The place you would lead','Why do you want to serve as a volunteer leader?','Your leadership, community or volunteer experience','Hours you can give each week','Languages you speak','Have you led a group, association or project before?','How did you hear about WODDI?','Who referred you? (name or WODDI referral code)','Your agreement']
MHEAD=LHEAD[:12]+['Are you already in a WODDI chapter?','Name or place of your chapter','What interests you most?','Would you also like to serve as a volunteer leader later?','How did you hear about WODDI?','Who referred you? (name or WODDI referral code)','Your agreement']
def mk(head, rows):
  b=io.StringIO(); w=csv.writer(b); w.writerow(head); [w.writerow(r) for r in rows]; return b.getvalue()
def lead(first, dob, country, state, lga, comm, level, lang='English', place='', email=None):
  return ['21/12/2026 10:00:00','30 years or above',first,'Tx'+X,dob,email or f'{first.lower()}.{X}@example.org',f'+234 80{sum(map(ord,first))%10} {X} {sum(i*ord(c) for i,c in enumerate(first))%1000:03d}','%s'%lang,country,state,lga,comm,level,place,'I want to serve women where I live.','Chair of a women association','6 to 10 hours','English','Yes','Facebook ad','','I agree']
def seat(uid): return sql(f"select concat(position_code,'|',network,'|',org_unit_id,'|',area_label) from seats where user_id={uid} and ends_at is null")
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  sql("delete from login_attempts"); hq=S(); assert hq.post(B+'/auth/login',json={'email':'hq@test.local','password':'hq-password-1'}).ok
  sql("delete from intakes; delete from intake_log; delete from policy_rules where rule_key='leader_activation'")
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); en=int(sql(f"select id from org_units where parent_id={ng} and name='Enugu'"))
  # ---- the four kinds of answer in one leadership file
  rows=[lead('Ngozi','04/03/1980','Nigeria','Enugu State','Nsukka','Ward 4','State or region'),
        lead('Amaka','05/05/1982','Nigeria','enugu','Nsukka','Ward 4','State or region'),
        lead('Chioma','06/06/1983','Nigeria','Enugu','Nsukka','Ward 4','State or region'),
        lead('Kemi','07/07/1979','Nigeria','Lagos','Ikeja','Allen','I am not sure, place me where I am needed'),
        lead('Halima','08/08/1981','Nigeria','Kano','Nassarawa','Gama','LGA or district', place='Fagge, Kano'),
        lead('Fatou','09/09/1978','Nigeria','Narnia','X','Y','State or region', lang='Arabic')]
  p=logpos(); r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(LHEAD,rows),'onboard':True}); res=r.json() if r.ok else {}
  chk('the import onboards everyone at once and says how many were seated', r.ok and res.get('onboarded')==6 and res.get('appointed')==2 and res.get('hq_places')==4, r.text)
  U={n: sql(f"select id from users where email='{n.lower()}.{X}@example.org'") for n in ['Ngozi','Amaka','Chioma','Kemi','Halima','Fatou']}
  chk('each has one WDOS account, with no password yet', all(U.values()) and sql(f"select count(*) from users where email like '%.{X}@example.org' and password_hash is null")=='6', U)
  chk('her account carries what WDOS sign-up needs: name, birth date, network, country, state, district, community, language, member number',
      sql(f"select concat(first_name,'|',last_name,'|',dob,'|',network,'|',country_code,'|',org_unit_id,'|',state_region,'|',lga,'|',community,'|',role,'|',status,'|',member_no) from users where id={U['Ngozi']}")==f"Ngozi|Tx{X}|1980-03-04|WGMN|NG|{en}|Enugu|Nsukka|Ward 4|member|active|WGMN-NG-{int(U['Ngozi']):06d}")
  chk('"Enugu State" is matched to Enugu in the structure', sql(f"select org_unit_id from users where id={U['Ngozi']}")==str(en))
  chk('the first applicant for the state is appointed State Coordinator', seat(U['Ngozi'])==f'state_coordinator|WGMN|{en}|', seat(U['Ngozi']))
  chk('the second (her state typed "enugu") gets the deputy seat, as the principal is taken', seat(U['Amaka'])==f'assistant_state_coordinator|WGMN|{en}|', seat(U['Amaka']))
  chk('the third is not seated: both seats are held, nobody is replaced', seat(U['Chioma'])=='' and sql(f"select count(*) from seats where org_unit_id={en} and network='WGMN' and ends_at is null and position_code in ('state_coordinator','assistant_state_coordinator')")=='2')
  chk('she waits under Direct appointment for HQ', sql(f"select concat(route,'|',status) from activations where user_id={U['Chioma']} order by id desc limit 1")=='direct|submitted')
  chk('"not sure" is a member for HQ to place, and HQ is told', seat(U['Kemi'])=='' and int(sql(f"select count(*) from notifications where title like 'Place a leader: Kemi%'") or 0)>=1)
  chk('a place to lead that is not where she lives goes to HQ', seat(U['Halima'])=='' and 'Fagge' in sql(f"select note from intake_log l join intakes i on i.id=l.intake_id where i.user_id={U['Halima']} order by l.id desc limit 1"))
  chk('a state that matches nothing goes to HQ, and she is still a member', seat(U['Fatou'])=='' and sql(f"select concat(state_region,'|',org_unit_id) from users where id={U['Fatou']}")==f'Narnia|{ng}')
  st=sql(f"select group_concat(concat(u.first_name,':',i.status) order by i.id) from intakes i join users u on u.id=i.user_id where u.email like '%.{X}@example.org'")
  chk('Forms received shows each as Appointed or Registered in WDOS', st=='Ngozi:appointed,Amaka:appointed,Chioma:registered,Kemi:registered,Halima:registered,Fatou:registered', st)
  # ---- the email
  m=sent(p,f'ngozi.{X}@example.org')
  chk('one email only for the appointed leader (no separate approval email)', len(m)==1, [x['s'] for x in m])
  chk('it thanks her and names the position and the place', m and 'Coordinator, Enugu' in m[0]['s'] and 'Thank you' in m[0]['h'] and 'Coordinator, Enugu' in m[0]['h'], m[0]['s'] if m else '')
  chk('it carries her link to choose a password, and the Leadership Agreement step', m and '/#/reset/' in m[0]['h'] and 'Volunteer Leadership Agreement' in m[0]['h'])
  chk('the email is in WODDI magenta and lemon green', m and '#D4006A' in m[0]['h'] and '#7CB518' in m[0]['h'])
  m=sent(p,f'chioma.{X}@example.org'); chk('the applicant whose seat is held is told kindly, with the position she applied for', m and 'serving leader already holds' in m[0]['h'] and 'Coordinator' in m[0]['h'], m[0]['h'][:400] if m else '')
  m=sent(p,f'kemi.{X}@example.org'); chk('the "not sure" applicant is told HQ is reviewing', m and 'reviewing your leadership application' in m[0]['h'])
  m=sent(p,f'fatou.{X}@example.org'); chk('her email is in her language (Arabic, right to left)', m and 'dir="rtl"' in m[0]['h'] and 'مرحبًا' in m[0]['s'], m[0]['s'] if m else '')
  # the link works, then sign in
  m=sent(p,f'ngozi.{X}@example.org'); tok=re.search(r'/#/reset/([A-Za-z0-9_-]+)', m[0]['h']).group(1)
  r=S().post(B+'/auth/reset',json={'token':tok,'password':'chosen-pass-9'}); chk('she chooses her password from the link', r.ok, r.text)
  sql("delete from login_attempts"); s1=S(); r=s1.post(B+'/auth/login',json={'email':f'ngozi.{X}@example.org','password':'chosen-pass-9'})
  chk('and signs in to WDOS as the leader', r.ok and 'Coordinator, Enugu' in json.dumps(s1.get(B+'/me').json()), r.text)
  chk('the link expires in 14 days, not 1 hour', sql(f"select timestampdiff(day, utc_timestamp(), max(expires_at)) from password_resets where user_id={U['Amaka']}") in ('13','14'))
  # ---- a serving leader is never replaced, also at country level
  srv_u=int(sql(f"select id from users where email='ngozi.{X}@example.org'"))
  rows=[lead('Bola','01/01/1975','Nigeria','Oyo','Ibadan North','Agodi','Country (Country Coordinator or Lead, and Deputy)'),
        lead('Uche','02/02/1976','Nigeria','Imo','Owerri','Ikenegbu','Country (Country Coordinator or Lead, and Deputy)'),
        lead('Ngozi','04/03/1980','Nigeria','Enugu','Nsukka','Ward 4','Country (Country Coordinator or Lead, and Deputy)')]
  held=sql("select count(*) from seats where position_code='country_rep' and network='WGMN' and ends_at is null")
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(LHEAD,rows),'onboard':True}); res=r.json() if r.ok else {}
  chk('an existing account is not given a second one', sql(f"select count(*) from users where email='ngozi.{X}@example.org'")=='1')
  chk('a leader already seated keeps her seat (onboarding does not move her)', seat(srv_u)==f'state_coordinator|WGMN|{en}|', seat(srv_u))
  b_=int(sql(f"select id from users where email='bola.{X}@example.org'")); u_=int(sql(f"select id from users where email='uche.{X}@example.org'"))
  if held=='0': chk('country level: the first is Country Representative, the next the Deputy', seat(b_).startswith('country_rep|WGMN|'+str(ng)) and seat(u_).startswith('deputy_country_rep|WGMN|'+str(ng)), (seat(b_),seat(u_)))
  else: chk('country level: the serving Country Representative is kept; the applicant takes the Deputy seat if free', seat(b_).startswith('deputy_country_rep') or seat(b_)=='', seat(b_))
  # ---- any country: Ghana (no state units yet) and the diaspora (city tier)
  rows=[lead('Abena','03/03/1984','Ghana','Ashanti Region','Kumasi','Asafo','State or region'),
        lead('Grace','04/04/1985','United Kingdom','England','London','Peckham','LGA or district')]
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(LHEAD,rows),'onboard':True})
  ab=int(sql(f"select id from users where email='abena.{X}@example.org'")); gr=int(sql(f"select id from users where email='grace.{X}@example.org'"))
  gh_unit=sql(f"select concat(s.level,'|',s.name) from users u join org_units s on s.id=u.org_unit_id where u.id={ab}")
  chk('Ghana: her region is created in the structure from the official list, so its seats have a home', gh_unit.startswith('state_region|Ashanti'), gh_unit)
  chk('and she is appointed for that region', seat(ab).startswith('state_coordinator|WGMN|'), seat(ab))
  gk=sql(f"select ki.kind from intakes ki where ki.user_id={gr}")
  chk('the United Kingdom applicant is in the diaspora leadership queue', gk=='eoi_diaspora', gk)
  chk('the diaspora district tier is the city: City Coordinator, London', seat(gr).startswith('city_coordinator|WGMN|') and seat(gr).endswith('|London'), seat(gr))
  rows=[lead('Fiona','05/05/1986','United Kingdom','England','Leeds','Headingley','State or region')]
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(LHEAD,rows),'onboard':True}); fi=int(sql(f"select id from users where email='fiona.{X}@example.org'"))
  chk('a diaspora "state or region" applicant is not given a state seat (the diaspora has none): HQ places her', seat(fi)=='' and 'Country, City and Chapter' in sql(f"select note from intake_log l join intakes i on i.id=l.intake_id where i.user_id={fi} order by l.id desc limit 1"))
  # ---- membership forms
  mrow=['12/21/2026 9:00:00','18 to 29 years','Zainab','Bello','12/25/2003',f'zainab.{X}@example.org','+234 805 000 1111','English','Nigeria','Enugu','Nsukka','Ward 4','No, please place me in a chapter near me','','Learning and skills','Yes','Instagram','','ok']
  p=logpos(); r=hq.post(B+'/hq/intakes/import',json={'form':'WNNN_MEMBER','csv':mk(MHEAD,[mrow])})
  iid=int(sql(f"select id from intakes where email='zainab.{X}@example.org'"))
  chk('importing without onboarding leaves her for HQ', sql(f"select concat(status,'|',ifnull(user_id,'-')) from intakes where id={iid}")=='received|-')
  d=hq.get(B+'/hq/intakes').json(); n=d['summary']['to_onboard']
  chk('the list counts the people not yet in WDOS', n>=1, d['summary'])
  sql("delete from login_attempts"); mem=S(); mem.post(B+'/auth/login',json={'email':f'ngozi.{X}@example.org','password':'chosen-pass-9'})
  r=mem.post(B+f'/hq/intakes/{iid}/onboard',json={}); chk('a member or leader cannot onboard anyone (HQ only, on the server)', r.status_code in (401,403), r.status_code)
  r=hq.post(B+f'/hq/intakes/{iid}/onboard',json={}); o=r.json()
  zid=o.get('user_id'); chk('HQ onboards one person with one click', r.ok and o.get('ok') and o.get('new_account'), r.text)
  chk('she is a WNNN member with her member number', sql(f"select concat(network,'|',role,'|',member_no) from users where id={zid}")==f'WNNN|member|WNNN-NG-{zid:06d}')
  chk('she is placed in a chapter or the waiting pool, as at sign-up', sql(f"select count(*) from users where id={zid} and chapter_id is not null")=='1' or sql(f"select count(*) from chapter_pool where user_id={zid}")!='0')
  chk('her first-week journey starts', int(sql(f"select count(*) from member_journeys where user_id={zid}") or 0)>=1)
  chk('her consent from the form is recorded, with the form as its source', sql(f"select count(*) from consents where user_id={zid} and purpose='terms' and granted=1 and source='google-form'")=='1')
  m=sent(p,f'zainab.{X}@example.org'); chk('she is emailed: a member of the WODDI Nurture Next-Gen Network, in her place, with her number', m and 'member of the WODDI Nurture Next-Gen Network' in m[0]['s'] and 'Nsukka' in m[0]['h'] and f'WNNN-NG-{zid:06d}' in m[0]['h'], m[0]['s'] if m else '')
  r=hq.post(B+f'/hq/intakes/{iid}/onboard',json={}); chk('onboarding the same form twice does nothing', r.ok and r.json().get('ok') is False, r.text)
  # ---- onboard everyone listed
  more=[[*mrow[:2],'Rahma','Ali','01/02/2002',f'rahma.{X}@example.org','+254 700 000 001','Swahili','Kenya','Nairobi','Westlands','Parklands',*mrow[12:]],
        [*mrow[:2],'Lina','Sousa','01/02/2002','','+244 900 000 001','Portuguese','Angola','Luanda','Belas','Talatona',*mrow[12:]]]
  hq.post(B+'/hq/intakes/import',json={'form':'WNNN_MEMBER','csv':mk(MHEAD,more)})
  n=hq.get(B+'/hq/intakes?kind=membership').json()['summary']['to_onboard']
  r=hq.post(B+'/hq/intakes/onboard-all?kind=membership',json={'expect':n+3}); chk('onboarding everyone needs the count HQ saw', r.status_code==409, r.text)
  p=logpos(); r=hq.post(B+'/hq/intakes/onboard-all?kind=membership',json={'expect':n}); res=r.json() if r.ok else {}
  chk('everyone listed is onboarded; one with no email is reported, not onboarded', r.ok and res['onboarded']>=1 and res['not_done']>=1 and any('email' in x['issue'] for x in res['problems']), r.text)
  m=sent(p,f'rahma.{X}@example.org'); chk('the Kenyan member is emailed in Swahili', m and 'Karibu WODDI' in m[0]['s'], m[0]['s'] if m else '')
  chk('Kenya: her county is created in the structure', sql(f"select s.level from users u join org_units s on s.id=u.org_unit_id where u.email='rahma.{X}@example.org'")=='state_region')
  # ---- tests can be deleted, with the account they made
  trow=[*mrow[:2],'Testa','Person','01/02/2001',f'testa.{X}@example.org','+234 805 999 0000','English','Nigeria','Enugu','Nsukka','Ward 4',*mrow[12:]]
  r=hq.post(B+'/hq/intakes/import',json={'form':'WNNN_MEMBER','csv':mk(MHEAD,[trow]),'onboard':True,'test':True})
  ti=int(sql(f"select id from intakes where email='testa.{X}@example.org'")); tu=int(sql(f"select user_id from intakes where id={ti}"))
  chk('a test import onboards a test account', sql(f"select is_demo from users where id={tu}")=='1')
  r=hq.post(B+f'/hq/intakes/{ti}/delete',json={}); chk('deleting the test form also deletes the test account it made', r.ok and sql(f"select count(*) from users where id={tu} and email='testa.{X}@example.org' and erased_at is null")=='0', r.text)
  # ---- the page loads
  chk('WDOS reports build v109.130', requests.get(B+'/config').json().get('build')=='v109.131')
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
