# v109.137: the Facebook ad Google Forms after the 28 Dec 2026 corrections (renamed questions, Sex, positions in full, no chapter questions
# on membership) still import into WDOS, and so do the older tabs. Synthetic people only.
import requests, subprocess, time, json, os, csv, io, re
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t188; exec php -S 127.0.0.1:8088 /home/claude/router.php >/tmp/php88.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8088'; B=O+'/api'; H={'X-WDOS':'1'}

# The response tab as Google keeps it after the 28 Dec corrections: renamed questions keep their column, removed ones keep an empty column, Sex comes last.
LHEAD=['Timestamp','Your age group','First name','Last name (surname)','Date of birth','Email address','Phone number (WhatsApp if you have it), with country code','Preferred language','Country of residence','State, region or province','LGA, district or city','Community cluster (ward or its equivalent in other countries)','Leadership level you are applying for','The place you would lead','Why do you want to serve as a volunteer leader?','Your leadership, community or volunteer experience','Hours you can give each week','Languages you speak','Have you led a group, association or project before?','How did you hear about WODDI?','Referred by (name or WODDI referral code)','Your agreement','Sex']
MHEAD=LHEAD[:12]+['Are you already in a WODDI chapter?','Name or place of your chapter','What interests you most?','Would you also like to serve as a volunteer leader later?','How did you hear about WODDI?','Referred by (name or WODDI referral code)','Your agreement','Sex']
NEWM=[h for h in MHEAD if h not in ('Are you already in a WODDI chapter?','Name or place of your chapter')]
def mk(head, rows):
  b=io.StringIO(); w=csv.writer(b); w.writerow(head); [w.writerow(r) for r in rows]; return b.getvalue()
def ph(n): return f'+234 80{sum(map(ord,n))%10} {X} {sum(i*ord(c) for i,c in enumerate(n))%1000:03d}'
def lead(first, dob, level, age='30 years or above', ref='', sex='Female'):
  return ['28/12/2026 10:00:00',age,first,'Ty'+X,dob,f'{first.lower()}.{X}@example.org',ph(first),'English','Nigeria','Enugu','Nsukka','Ward 4',level,'','I want to serve women where I live.','Chair of a women association','6 to 10 hours','English, Igbo','Yes','Facebook ad',ref,'I agree',sex]
def mem(first, dob, sex='Female', chapter=True):
  r=['28/12/2026 11:00:00','30 years or above',first,'Ty'+X,dob,f'{first.lower()}.{X}@example.org',ph(first),'French','Nigeria','Lagos','Ikeja','Allen']
  return r+(['',''] if chapter else [])+['Learning and skills','Maybe','Facebook ad','','I agree',sex]
def seat(uid): return sql(f"select position_code from seats where user_id={uid} and ends_at is null")
def uid(n): return sql(f"select id from users where email='{n.lower()}.{X}@example.org'")
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  sql("delete from login_attempts"); hq=S(); assert hq.post(B+'/auth/login',json={'email':'hq@test.local','password':'hq-password-1'}).ok
  sql("delete from intakes; delete from intake_log; delete from policy_rules where rule_key='leader_activation'")
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); en=int(sql(f"select id from org_units where parent_id={ng} and name='Enugu'"))
  sql(f"update seats set ends_at=now() where org_unit_id={en} and network='WGMN' and ends_at is null")
  rows=[lead('Obiageli','04/03/1980','State or Regional Coordinator, or Assistant State or Regional Coordinator',ref='Ngozi Tx (WGMN-REF-1)'),
        lead('Ifeoma','05/05/1981','I am not sure. Place me where WGMN needs a volunteer leader',sex='Female')]
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(LHEAD,rows),'onboard':True}); res=r.json() if r.ok else {}
  chk('the corrected WGMN leadership tab imports and onboards both', r.ok and res.get('onboarded')==2, r.text)
  i1=f"(select id from intakes where email='obiageli.{X}@example.org')"
  chk('"Country of residence" is read as her country', sql(f"select country_code from intakes where id={i1}")=='NG')
  chk('"Community cluster (ward ...)" is read as her community', sql(f"select community from intakes where id={i1}")=='Ward 4')
  chk('"Referred by" is read as her referral', sql(f"select referred_by from intakes where id={i1}")=='Ngozi Tx (WGMN-REF-1)')
  chk('Sex is kept with her answers', json.loads(sql(f"select extra from intakes where id={i1}") or '{}').get('Sex')=='Female')
  chk('the full position name "State or Regional Coordinator ..." seats her as State Coordinator', seat(uid('Obiageli'))=='state_coordinator', seat(uid('Obiageli')))
  chk('"I am not sure. Place me where WGMN needs ..." goes to HQ to place, not a seat', seat(uid('Ifeoma'))=='')
  # membership: with the old chapter columns left empty, and with no chapter columns at all
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_MEMBER','csv':mk(MHEAD,[mem('Adanna','06/06/1975')]),'onboard':True}); res=r.json() if r.ok else {}
  chk('the corrected membership tab imports with the old chapter columns empty', r.ok and res.get('onboarded')==1, r.text)
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_MEMBER','csv':mk(NEWM,[mem('Uzoamaka','07/07/1976',chapter=False)]),'onboard':True}); res=r.json() if r.ok else {}
  chk('a membership tab with no chapter questions at all imports too', r.ok and res.get('onboarded')==1, r.text)
  chk('WDOS places the new member in a chapter near her', sql(f"select count(*) from chapter_members cm join users u on u.id=cm.user_id where u.email='uzoamaka.{X}@example.org' and cm.ended_at is null")=='1')
  # WNNN: its own positions in full
  wrow=lead('Zainab','03/03/2001','Country Lead or Deputy Country Lead (Country Representative or Deputy Country Representative in the diaspora)',age='18 to 29 years')
  r=hq.post(B+'/hq/intakes/import',json={'form':'WNNN_LEAD','csv':mk(LHEAD,[wrow]),'onboard':False}); res=r.json() if r.ok else {}
  chk('a WNNN Country Lead applicant is read as applying at country level', r.ok and sql(f"select concat(network,'|',interest) from intakes where email='zainab.{X}@example.org'")=='WNNN|country_lead', r.text)
  # a missing question still names its new title
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk([h for h in LHEAD if h!='Country of residence'],[lead('Nneka','01/01/1980','Chapter Coordinator or Assistant Chapter Coordinator')[:8]+lead('Nneka','01/01/1980','x')[9:]])})
  chk('a file without the country question is refused, naming "Country of residence"', r.status_code==422 and 'Country of residence' in r.text, r.text)
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
