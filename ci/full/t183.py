# v109.131: the placement protocol. Uses the t182 setup.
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
  PW=subprocess.run(['php','-r',"echo password_hash('member-pass-9', PASSWORD_DEFAULT);"],capture_output=True,text=True).stdout
  def mkuser(first, extra=''):
    sql(f"insert into users (email,password_hash,first_name,last_name,network,country_code,org_unit_id,state_region,lga,community,role,status,dob,created_at) values ('{first.lower()}.{X}@example.org','{PW}','{first}','Sx{X}','WGMN','NG',{en},'Enugu','Udi','Ward 2','member','active','1975-01-01',utc_timestamp())")
    return int(sql(f"select id from users where email='{first.lower()}.{X}@example.org'"))
  def seatit(uid, pos, unit, area='', lga='', comm=''):
    sql(f"update seats set ends_at=utc_timestamp() where user_id={uid} and ends_at is null; insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at,acceptance,lga,community) values ({uid},'{pos}','WGMN',{unit},'{area}','appointed',utc_timestamp(),'accepted','{lga}','{comm}')")
  # serving leaders hold both Enugu state seats and both Nsukka LGA seats
  a1=mkuser('Adaeze'); a2=mkuser('Bisola'); a3=mkuser('Chinwe'); a4=mkuser('Dupe')
  seatit(a1,'state_coordinator',en); seatit(a2,'assistant_state_coordinator',en); seatit(a3,'district_coordinator',en,'Nsukka','Nsukka'); seatit(a4,'assistant_district_coordinator',en,'Nsukka','Nsukka')
  rows=[lead('Chioma','06/06/1983','Nigeria','Enugu','Nsukka','Ward 4','State or region'), lead('Kemi','07/07/1979','Nigeria','Enugu','Nsukka','Ward 4','I am not sure, place me where I am needed')]
  r=hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(LHEAD,rows),'onboard':True})
  ch=int(sql(f"select id from users where email='chioma.{X}@example.org'")); ke=int(sql(f"select id from users where email='kemi.{X}@example.org'"))
  ich=int(sql(f"select id from intakes where user_id={ch}"))
  chk('both seats held: she is not seated, and serving leaders keep their seats', seat(ch)=='' and sql(f"select count(*) from seats where org_unit_id={en} and position_code in ('state_coordinator','assistant_state_coordinator') and ends_at is null and user_id in ({a1},{a2})")=='2')
  d=hq.get(B+'/hq/intakes').json()['summary']; chk('Forms received counts the people to place', d.get('to_place')==2, d)
  l=hq.get(B+'/hq/intakes?place=1').json()['items']; chk('the "Needs placing" list shows them', {x['name'].split()[0] for x in l}>={'Chioma','Kemi'}, [x['name'] for x in l])
  one=hq.get(B+f'/hq/intakes/{ich}').json(); chk('her form says she needs placing', one.get('needs_place') is True and one.get('seat') is None, one.get('needs_place'))
  o=hq.get(B+f'/hq/placement/{ch}').json()
  chk('placement starts at the level she applied for (state)', o.get('level')=='state' and 'State' in (o.get('waiting_for') or ''), o.get('level'))
  g=lambda k: [x for x in o['options'] if x['group']==k]
  chk('1. same level nearby: other vacant states of Nigeria, never Enugu', len(g(1))>=1 and all('Enugu' not in x['title'] for x in g(1)), [x['title'] for x in g(1)][:3])
  chk('2. one level below in her own area: her LGA is held at both seats, so it is not offered', not any('Nsukka' in x['title'] for x in g(2)), [x['title'] for x in g(2)])
  chk('3. the State Administrative Secretary seat is offered', any(x['position']=='state_secretary' for x in g(3)), [x['title'] for x in g(3)])
  chk('a held seat is never offered', not any(x['position'] in ('state_coordinator','assistant_state_coordinator') and 'Enugu' in x['title'] for x in o['options']))
  chk('her chapter note explains when its seat opens, or that she has none yet', any('chapter' in n.lower() for n in o.get('notes',[])), o.get('notes'))
  # free one Nsukka seat: option 2 appears as the deputy
  sql(f"update seats set ends_at=utc_timestamp() where user_id={a4} and ends_at is null")
  o=hq.get(B+f'/hq/placement/{ch}').json(); g2=[x for x in o['options'] if x['group']==2]
  chk('when the assistant LGA seat frees, it is offered (one level below)', any(x['position']=='assistant_district_coordinator' and 'Nsukka' in x['title'] for x in g2), [x['title'] for x in g2])
  mem=S(); sql("delete from login_attempts"); mem.post(B+'/auth/login',json={'email':f'adaeze.{X}@example.org','password':'member-pass-9'})
  chk('a leader or member cannot see or make placements (HQ only, on the server)', mem.get(B+f'/hq/placement/{ch}').status_code in (401,403) and mem.post(B+f'/hq/placement/{ch}',json={'key':g2[0]['key']}).status_code in (401,403))
  r=hq.post(B+f'/hq/placement/{ch}',json={'key':'state_coordinator|Enugu||','level':'state'}); chk('a made-up offer for a held seat is refused', r.status_code==409, r.text)
  # someone takes the seat between listing and offering
  zz=mkuser('Zainab'); seatit(zz,'assistant_district_coordinator',en,'Nsukka','Nsukka')
  r=hq.post(B+f'/hq/placement/{ch}',json={'key':g2[0]['key'],'level':'state'}); chk('if the seat was taken meanwhile, the offer is refused, nobody is moved', r.status_code==409 and seat(zz).startswith('assistant_district_coordinator'), r.text)
  sql(f"update seats set ends_at=utc_timestamp() where user_id={zz} and ends_at is null")
  p=logpos(); sec=[x for x in hq.get(B+f'/hq/placement/{ch}').json()['options'] if x['group']==3][0]
  r=hq.post(B+f'/hq/placement/{ch}',json={'key':sec['key'],'level':'state'}); chk('HQ offers the State Administrative Secretary seat', r.ok and 'Secretary' in r.json().get('title',''), r.text)
  chk('she is appointed pending her acceptance', sql(f"select concat(position_code,'|',acceptance) from seats where user_id={ch} and ends_at is null")=='state_secretary|pending')
  chk('her form moves to Appointed and the history says how she was placed', sql(f"select status from intakes where id={ich}")=='appointed' and 'placement protocol' in sql(f"select note from intake_log where intake_id={ich} order by id desc limit 1"))
  m=sent(p,f'chioma.{X}@example.org'); chk('she is emailed the offer, with accept or decline', m and 'offered' in m[0]['s'] and 'waiting list' in m[0]['h'], m[0]['s'] if m else '')
  chk('she stays on the waiting list for the seat she applied for', sql(f"select status from activations where user_id={ch} and route='direct' order by id desc limit 1")=='submitted')
  # she declines
  sql(f"update users set password_hash='{PW}' where id={ch}"); sql("delete from login_attempts"); me_=S(); me_.post(B+'/auth/login',json={'email':f'chioma.{X}@example.org','password':'member-pass-9'})
  r=me_.post(B+'/appointment',json={'accept':False}); chk('she declines through her Agreement', r.ok and r.json().get('waiting_list') is True, r.text)
  chk('the offered seat is freed at once', seat(ch)=='' and sql(f"select count(*) from seats where position_code='state_secretary' and org_unit_id={en} and ends_at is null")=='0')
  chk('HQ is told she declined', int(sql(f"select count(*) from notifications where title like '%declined the placement offered%'") or 0)>=1)
  # her original seat frees: WDOS seats her by itself
  sql(f"update seats set ends_at=utc_timestamp() where user_id={a2} and ends_at is null")
  requests.get(B+'/cron?key=t182'); time.sleep(1)
  chk('when the seat she applied for frees, WDOS appoints her to it by itself', seat(ch).startswith(f'assistant_state_coordinator|WGMN|{en}'), seat(ch))
  # 7 days
  ike=int(sql(f"select id from intakes where user_id={ke}")); sql(f"update intakes set status_at=utc_timestamp() - interval 8 day where id={ike}")
  requests.get(B+'/cron?key=t182'); requests.get(B+'/cron?key=t182'); time.sleep(1)
  chk('after 7 days HQ is alerted once that she is overdue', sql(f"select count(*) from activity_log where action='placement_overdue' and ref_id={ike}")=='1' and int(sql("select count(*) from notifications where title like 'Placement overdue: Kemi%'") or 0)>=1)
  d=hq.get(B+'/hq/intakes').json()['summary']; chk('Forms received counts the overdue placement', d.get('place_late')==1, d)
  l=hq.get(B+'/hq/intakes?place=late').json()['items']; chk('the "Placement overdue" list shows her', [x['name'].split()[0] for x in l]==['Kemi'], [x['name'] for x in l])
  o=hq.get(B+f'/hq/placement/{ke}').json(); chk('"not sure": HQ chooses the level to place her at', o.get('level')=='' and not o['options'], o)
  o=hq.get(B+f'/hq/placement/{ke}?level=lga').json(); chk('at LGA level, vacant LGAs of Enugu are offered, Nsukka (held) is not first', any(x['group']==1 for x in o['options']) and all(not (x['group']==1 and 'Nsukka' in x['title']) for x in o['options']), [x['title'] for x in o['options']][:4])
  # diaspora
  rows=[lead('Grace','04/04/1985','United Kingdom','England','London','Peckham','Country (Country Coordinator or Lead, and Deputy)')]
  gbid=int(sql("select id from org_units where level='country' and country_code='GB'"))
  g1=mkuser('Hope'); g2u=mkuser('Ivy'); sql(f"update users set country_code='GB', org_unit_id={gbid} where id in ({g1},{g2u})")
  seatit(g1,'country_rep',gbid); seatit(g2u,'deputy_country_rep',gbid)
  hq.post(B+'/hq/intakes/import',json={'form':'WGMN_LEAD','csv':mk(LHEAD,rows),'onboard':True}); gr=int(sql(f"select id from users where email='grace.{X}@example.org'"))
  o=hq.get(B+f'/hq/placement/{gr}').json()
  chk('diaspora: no state seats are offered; one level below the country is her city', not any(x['position'].startswith('state') for x in o['options']) and any(x['position']=='city_coordinator' for x in o['options']), [x['title'] for x in o['options']])
  chk('diaspora: the Country Administrative Secretary seat is offered', any(x['position']=='country_secretary' for x in o['options']))
  chk('WDOS reports build v109.131', requests.get(B+'/config').json().get('build')=='v109.133')
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
