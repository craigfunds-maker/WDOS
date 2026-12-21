# v109.122: WDOS Live polls, breakout rooms, recording and deleting a meeting; the WDOS demo (demo country, demo accounts for
# HQ testers with demo designations, never counted, never seen by real leaders, email to the tester's inbox, one-tap open and
# back to HQ, reset, delete, delete everything). Synthetic people only.
import requests, subprocess, time, base64, json, os
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t174 CF_SFU_APP_ID=testapp CF_SFU_APP_TOKEN=test-sfu-token CF_SFU_API=http://127.0.0.1:8099/v1; exec php -d post_max_size=24M -S 127.0.0.1:8081 /home/claude/router.php >/tmp/php81.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8081'; B=O+'/api'; H={'X-WDOS':'1'}
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  def login(e,p):
    sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); assert r.ok,(e,r.text[:200]); return s
  hq=login('hq@test.local','hq-password-1'); hq_id=int(sql("select id from users where email='hq@test.local'"))
  sql("insert into privacy_switches (feature,country_code,state,updated_at) values ('email_tracking','','on',utc_timestamp()),('reminders','','on',utc_timestamp()),('recording','','on',utc_timestamp()),('ai_minutes','','on',utc_timestamp()) on duplicate key update state='on'")      # v109.126: these features are off unless HQ switches them on
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  def reg(first, net='WGMN'):
    sql("delete from login_attempts"); s=S(); e=f'{first.lower()}.{X}@example.org'
    r=s.post(B+'/auth/register',json={'network':net,'first_name':first,'last_name':'Tx'+X,'dob':('2001-03-04' if net=='WNNN' else '1985-03-04'),'phone':f'+234818{X}{len(first):02d}','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'email':e,'lang':'en'})
    assert r.ok, r.text[:300]; uid=r.json()['user']['id']
    assert hq.post(B+f'/hq/members/{uid}/seat',json={'position':'state_coordinator' if first!='Realtwo' else 'assistant_state_coordinator','org_unit_id':ak,'network':net}).ok; sql(f"update seats set acceptance='accepted' where user_id={uid}")
    return s, uid, e
  r1,r1_id,r1_e=reg('Realone'); r2,r2_id,r2_e=reg('Realtwo')
  # ================= WDOS Live: polls, breakout rooms, recording, delete =================
  m=hq.post(B+'/hq/live/instant',json={'kind':'video','audience':['leaders:WGMN'],'waiting_room':0}).json()['meeting']; code=m['code']; mid=m['id']
  def join(s, extra=None): r=s.post(B+f'/live/r/{code}/join',json=extra or {}); assert r.ok, r.text; return r.json()
  H1=join(hq); A=join(r1); Bq=join(r2); G=join(S(),{'name':'Guest Three','pwd':m['passcode'],'device':'g3'})
  X_=lambda j: {'X-Live': j['token']}
  for s,j in [(hq,H1),(r1,A),(r2,Bq)]: s.post(B+f'/live/r/{code}/relay/session',headers=X_(j),json={}); s.post(B+f'/live/r/{code}/relay/publish',headers=X_(j),json={'sdp':'v=0','tracks':[{'mid':'0','name':'mic'}]}); s.post(B+f'/live/r/{code}/state',headers=X_(j),json={'a':1,'v':0,'s':0,'tracks':['mic']})
  # polls
  r=r1.post(B+f'/live/r/{code}/polls',headers=X_(A),json={'action':'create','question':'Q','options':['a','b']}); chk('only the host makes polls', r.status_code==403)
  r=hq.post(B+f'/live/r/{code}/polls',headers=X_(H1),json={'action':'create','question':'Which day suits the outreach?','options':['Friday','Saturday','Sunday'],'launch':1}); pid_=r.json().get('id')
  chk('the host launches a poll', r.ok and pid_, r.text)
  ev=r1.get(B+f'/live/r/{code}/poll',headers=X_(A)).json()['events']; chk('participants are told a poll is open', any(e['k']=='poll' and e['t']=='open' for e in ev))
  ps=r1.get(B+f'/live/r/{code}/polls',headers=X_(A)).json()['polls']; chk('a participant sees the open poll, not its results', ps and ps[0]['status']=='open' and 'results' not in ps[0], ps)
  chk('one answer only on a single-choice poll', r1.post(B+f'/live/r/{code}/polls/{pid_}/vote',headers=X_(A),json={'choice':[0,1]}).status_code==422)
  chk('she votes', r1.post(B+f'/live/r/{code}/polls/{pid_}/vote',headers=X_(A),json={'choice':[1]}).ok)
  chk('the second leader votes', r2.post(B+f'/live/r/{code}/polls/{pid_}/vote',headers=X_(Bq),json={'choice':[1]}).ok)
  chk('the guest votes', S().post(B+f'/live/r/{code}/polls/{pid_}/vote',headers=X_(G),json={'choice':[0]}).ok)
  r1.post(B+f'/live/r/{code}/polls/{pid_}/vote',headers=X_(A),json={'choice':[2]})
  hp=hq.get(B+f'/live/r/{code}/polls',headers=X_(H1)).json()['polls'][0]
  chk('the host sees live results; changing a vote replaces it', hp['results']==[1,1,1] and hp['voted']==3, hp)
  hq.post(B+f'/live/r/{code}/polls',headers=X_(H1),json={'action':'end','id':pid_})
  chk('nobody can vote after the poll ends', r2.post(B+f'/live/r/{code}/polls/{pid_}/vote',headers=X_(Bq),json={'choice':[0]}).status_code==409)
  hq.post(B+f'/live/r/{code}/polls',headers=X_(H1),json={'action':'share','id':pid_})
  ps=r1.get(B+f'/live/r/{code}/polls',headers=X_(A)).json()['polls']; chk('shared results reach participants', ps and ps[0].get('results')==[1,1,1], ps)
  # breakout rooms
  r=hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'setup','count':2,'mode':'manual','names':['Budget','Outreach']}); chk('the host makes two named rooms', r.ok and [x['name'] for x in r.json()['bo']['rooms']]==['Budget','Outreach'], r.text)
  hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'assign','pid':A['pid'],'room':1})
  hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'assign','pid':Bq['pid'],'room':2})
  chk('a participant cannot open the rooms', r1.post(B+f'/live/r/{code}/breakout',headers=X_(A),json={'action':'open'}).status_code==403)
  chk('the host opens the rooms', hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'open'}).ok)
  chk('each is in her room', sql(f"select concat(room,'-') from live_participants where id={A['pid']}")=='1-' and sql(f"select room from live_participants where id={Bq['pid']}")=='2')
  r1.post(B+f'/live/r/{code}/chat',headers=X_(A),json={'text':'Budget room talk'})
  chk('chat stays in its room', not any(e.get('text')=='Budget room talk' for e in r2.get(B+f'/live/r/{code}/poll',headers=X_(Bq)).json()['events']))
  r=r1.post(B+f'/live/r/{code}/relay/pull',headers=X_(A),json={'items':[{'pid':Bq['pid'],'name':'mic'}]}); chk('she cannot hear someone in another room', r.ok and r.json()['tracks']==[], r.text)
  r=r1.post(B+f'/live/r/{code}/relay/pull',headers=X_(A),json={'items':[{'pid':H1['pid'],'name':'mic'}]}); chk('nor the host in the main room', r.json()['tracks']==[])
  hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'join','room':1})
  r=r1.post(B+f'/live/r/{code}/relay/pull',headers=X_(A),json={'items':[{'pid':H1['pid'],'name':'mic'}]}); chk('the host visits her room and is heard there', len(r.json()['tracks'])==1, r.text)
  hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'message','text':'Five minutes left'})
  chk('the host message reaches every room', any(e.get('t')=='bo_msg' for e in r2.get(B+f'/live/r/{code}/poll',headers=X_(Bq)).json()['events']))
  # speech in a room is labelled with the room
  import struct, math
  data=b''.join(struct.pack('<h',int(3000*math.sin(i/8))) for i in range(16000)); wav=base64.b64encode(b'RIFF'+struct.pack('<I',36+len(data))+b'WAVEfmt '+struct.pack('<IHHIIHH',16,1,1,16000,32000,2,16)+b'data'+struct.pack('<I',len(data))+data).decode()
  r1.post(B+f'/live/r/{code}/speech',headers=X_(A),json={'audio':wav})
  chk('the transcript says which room', sql(f"select name from live_transcript where meeting_id={mid} limit 1").endswith('(Budget)'), sql(f"select name from live_transcript where meeting_id={mid}"))
  hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'close','seconds':60})
  chk('closing gives a countdown', any(e.get('t')=='bo_closing' and e.get('seconds')==60 for e in r1.get(B+f'/live/r/{code}/poll',headers=X_(A)).json()['events']))
  sql(f"update live_meetings set settings=replace(settings, substring(settings, locate('closing_at', settings)+13, 25), '2020-01-01T00:00:00+00:00') where id={mid}")
  r2.get(B+f'/live/r/{code}/poll',headers=X_(Bq))
  chk('when the minute is up everyone is back in the main room', sql(f"select sum(room) from live_participants where meeting_id={mid}")=='0', sql(f"select settings from live_meetings where id={mid}"))
  hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'setup','count':3,'mode':'choose'}); hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'open'})
  chk('when allowed, a participant chooses her room', r2.post(B+f'/live/r/{code}/breakout',headers=X_(Bq),json={'action':'choose','room':3}).ok and sql(f"select room from live_participants where id={Bq['pid']}")=='3')
  hq.post(B+f'/live/r/{code}/breakout',headers=X_(H1),json={'action':'close','seconds':0})
  # recording
  chk('a participant cannot record', r1.post(B+f'/live/r/{code}/record',headers=X_(A),json={'on':1}).status_code==403)
  r=hq.post(B+f'/live/r/{code}/record',headers=X_(H1),json={'on':1,'mime':'video/webm;codecs=vp8,opus'}); rid=r.json().get('id'); chk('the host starts recording', r.ok and rid, r.text)
  p=r1.get(B+f'/live/r/{code}/poll',headers=X_(A)).json(); chk('everyone sees that the meeting is recorded', p['rec'] and p['rec']['by'].startswith('Azeez') and any(e.get('t')=='rec' and e.get('on')==1 for e in p['events']), p.get('rec'))
  piece=lambda seq,b: hq.post(B+f'/live/r/{code}/record/{rid}/piece?seq={seq}',headers={**H,**X_(H1),'Content-Type':'application/octet-stream'},data=b)
  chk('pieces are kept in order', piece(0,b'\x1aE\xdf\xa3'+b'A'*5000).ok and piece(1,b'B'*7000).ok)
  chk('a piece sent twice is not written twice', piece(1,b'B'*7000).json().get('skipped') is True)
  chk('a participant cannot send pieces', r1.post(B+f'/live/r/{code}/record/{rid}/piece?seq=2',headers={**H,**X_(A)},data=b'x'*100).status_code==403)
  hq.post(B+f'/live/r/{code}/record',headers=X_(H1),json={'on':0})
  chk('the recording is saved with its size', sql(f"select concat(status,'/',bytes,'/',pieces) from live_recordings where id={rid}")=='done/12004/2')
  v=hq.get(B+f'/live/recording/{rid}'); chk('HQ plays it', v.ok and len(v.content)==12004 and v.headers['Content-Type'].startswith('video/webm'))
  v=r1.get(B+f'/live/recording/{rid}',headers={'Range':'bytes=100-199'}); chk('an invited leader plays it, and the player can seek', v.status_code==206 and len(v.content)==100 and v.headers['Content-Range']=='bytes 100-199/12004', v.status_code)
  out_=reg('Outsidewnnn','WNNN')
  chk('someone not invited cannot', out_[0].get(B+f'/live/recording/{rid}').status_code==403)
  chk('signed out cannot', requests.get(B+f'/live/recording/{rid}').status_code==401)
  chk('the file itself is never served from the web folder', requests.get(O+f'/storage/live/rec-{rid}.bin').status_code==403)
  rl=r1.get(B+f'/live/{mid}/recordings').json(); chk('the meeting page lists the recording and the poll results', rl['recordings'][0]['id']==rid and rl['polls'][0]['results']==[1,1,1], rl)
  hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'end'})
  for i in range(20):
    if sql(f"select minutes_status from live_meetings where id={mid}")=='ready': break
    time.sleep(1)
  md=sql(f"select minutes_md from live_meetings where id={mid}")
  chk('the minutes include the poll and its results', '## Polls' in md and 'Which day suits the outreach?' in md and 'Saturday: **1** (33%)' in md, md[:900])
  r=hq.post(B+f'/hq/live/recording/{rid}/delete',json={}); chk('HQ deletes a recording, file and all', r.ok and not sql(f"select 1 from live_recordings where id={rid}") and not os.path.exists(f'/home/claude/wdos-php/storage/live/rec-{rid}.bin'))
  r=r1.post(B+f'/hq/live/{mid}/delete',json={}); chk('a leader cannot delete a meeting', r.status_code==403)
  r=hq.post(B+f'/hq/live/{mid}/delete',json={}); chk('HQ deletes a test meeting', r.ok, r.text)
  chk('and everything of it is gone', all(sql(f"select count(*) from {t} where meeting_id={mid}")=='0' for t in ['live_participants','live_events','live_attendance','live_transcript','live_polls','live_recordings']) and sql(f"select count(*) from live_meetings where id={mid}")=='0' and sql(f"select count(*) from notifications where url='#/live/{mid}'")=='0')
  # ================= the WDOS demo =================
  before=hq.get(B+'/hq/dashboard').json()['kpis']; glance=hq.get(B+'/hq/leaders-glance').json()
  r=r1.get(B+'/hq/demo'); chk('a leader cannot open the demo page', r.status_code==403)
  r=hq.post(B+'/hq/demo/setup',json={}); chk('HQ makes the demo', r.ok and len(r.json()['accounts'])==6, r.text)
  acc={a['first_name']:a for a in r.json()['accounts']}
  chk('the six testers are there', set(acc)=={'Founder','Azeez','Mfon','Ayo','Chibuzor','Prince'}, list(acc))
  chk('each has a demo designation', 'Country Representative' in acc['Founder']['designation'] and acc['Founder']['designation'].endswith('(Demo)') and acc['Prince']['kind']=='envoy' and acc['Chibuzor']['kind']=='leader', {k:v['designation'] for k,v in acc.items()})
  chk('Azeez is the WNNN country leader, Mfon WGMN state', acc['Azeez']['network']=='WNNN' and 'State' in acc['Mfon']['designation'], (acc['Azeez'], acc['Mfon']['designation']))
  chk('setting up again makes no copies', len(hq.post(B+'/hq/demo/setup',json={}).json()['accounts'])==6)
  chk('they live in the demo country', sql("select group_concat(distinct country_code) from users where is_demo=1")=='ZZ' and sql("select name from org_units where country_code='ZZ' and level='country'")=='WODDI Demo Country')
  chk('their seats are not counted', sql("select count(*) from seats s join users u on u.id=s.user_id where u.is_demo=1 and s.ends_at is null and s.dashboard_hidden=1")=='5')
  after=hq.get(B+'/hq/dashboard').json()['kpis']; glance2=hq.get(B+'/hq/leaders-glance').json()
  fixed=['members','wgmn','wnnn','countries','leaders','leaders_wgmn','leaders_wnnn','awaiting_profile']
  chk('the HQ dashboard figures do not change (members, countries, leaders by network)', all(after.get(k)==before.get(k) for k in fixed), [(k,before.get(k),after.get(k)) for k in fixed if after.get(k)!=before.get(k)])
  keys=['total','by_network','networks','envoys','countries','presence','by_country']
  chk('the leaders-at-a-glance figures do not change (totals, networks, envoys, countries, presence)', all(k in glance for k in keys) and all(json.dumps(glance[k],sort_keys=True)==json.dumps(glance2[k],sort_keys=True) for k in keys), [(k, glance.get(k), glance2.get(k)) for k in keys if json.dumps(glance.get(k),sort_keys=True)!=json.dumps(glance2.get(k),sort_keys=True)])
  cl=S().get(B+'/geo/countries').json()['countries']; chk('the demo country is never offered to people registering', not any(c['code']=='ZZ' for c in cl))
  chk('nor to a real leader', not any(c['code']=='ZZ' for c in r1.get(B+'/geo/countries').json()['countries']))
  chk('HQ sees it', any(c['code']=='ZZ' for c in hq.get(B+'/geo/countries').json()['countries']))
  # open a demo dashboard and come back
  fid=acc['Founder']['id']; br=S(); br.cookies.update(hq.cookies)
  r=br.post(B+f'/hq/demo/{fid}/enter',json={}); me=br.get(B+'/me').json()['user']
  chk('HQ opens the Founder\'s demo dashboard in one tap', r.ok and me['id']==fid and me['is_demo'] and me['demo_back'] and me['is_leader'], me.get('first_name'))
  chk('she sees what a new leader sees: the appointment to accept', me['todo']['appointment'] if 'todo' in me else me['seat']['acceptance']=='pending', me.get('seat'))
  chk('the demo account cannot reach HQ pages', br.get(B+'/hq/dashboard').status_code==403)
  chk('a real account cannot be opened this way', hq.post(B+f'/hq/demo/{r1_id}/enter',json={}).status_code==404)
  r=br.post(B+'/demo/back',json={}); me=br.get(B+'/me').json()['user']; chk('Back to HQ returns to the HQ account', r.json()['signed_in'] and me['id']==hq_id and me['is_hq'], me.get('id'))
  # what demo accounts receive: the same as volunteers, email to the tester's inbox
  hq.post(B+f'/hq/demo/{fid}/mail',json={'to':'founder.tester@example.org'})
  sql("delete from mail_outbox"); sql("delete from notifications")
  m2=hq.post(B+'/hq/live',json={'title':'Network call '+X,'starts_at':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime(time.time()+7200)),'ends_at':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime(time.time()+9000)),'audience':['leaders:WGMN'],'force':1}).json()['meeting']
  chk('a demo leader receives what WGMN leaders receive', sql(f"select count(*) from notifications where user_id={fid} and url='#/live/{m2['id']}'")=='1')
  chk('her email goes to the tester\'s inbox, marked as the demo', sql("select count(*) from mail_outbox where to_email='founder.tester@example.org' and subject like '[WDOS demo]%'")=='1', sql("select group_concat(to_email,':',subject) from mail_outbox"))
  chk('a demo account with no inbox set gets no email', sql(f"select count(*) from mail_outbox where to_email like '%@wdos-demo.test'")=='0')
  chk('real leaders are not told anything about the demo', sql(f"select count(*) from notifications where user_id in ({r1_id},{r2_id}) and (title like '%Demo%' or body like '%Demo%')")=='0')
  # a password for testing on a phone
  r=hq.post(B+f"/hq/demo/{acc['Mfon']['id']}/password",json={}); pw=r.json()['password']
  ph=S(); sql("delete from login_attempts"); r=ph.post(B+'/auth/login',json={'email':acc['Mfon']['email'],'password':pw}); chk('the tester signs in on a phone with the password shown once', r.ok and ph.get(B+'/me').json()['user']['first_name']=='Mfon', r.text[:200])
  chk('the password is kept only as a hash', pw not in sql(f"select password_hash from users where id={acc['Mfon']['id']}"))
  # logins for every tester at once (v109.123)
  r=hq.post(B+'/hq/demo/logins',json={}); L=r.json().get('logins',[])
  chk('HQ makes logins for every demo tester at once', r.ok and {l['first_name'] for l in L}>={'Founder','Azeez','Mfon','Ayo','Chibuzor','Prince'} and all(l['email'].endswith('@wdos-demo.test') and len(l['password'])>=10 and l['designation'] for l in L), r.text[:300])
  chk('each login carries the site address', r.json().get('site','').startswith('http'))
  ok=0
  for l in L:
    s2=S(); sql("delete from login_attempts"); rr=s2.post(B+'/auth/login',json={'email':l['email'],'password':l['password']})
    ok+= rr.ok and s2.get(B+'/me').json()['user']['first_name']==l['first_name']
  chk('every tester signs in with the login sent to them', ok==len(L), (ok,len(L)))
  sql("delete from login_attempts"); chk('the earlier password for Mfon no longer works', not S().post(B+'/auth/login',json={'email':acc['Mfon']['email'],'password':pw}).ok)
  chk('the phone signed in with the old password is signed out', ph.get(B+'/me').status_code in (401,403) or not ph.get(B+'/me').json().get('user'))
  chk('no readable password is kept for any tester', all(l['password'] not in sql(f"select password_hash from users where id={l['id']}") for l in L))
  m2=S(); sql("delete from login_attempts"); m2.post(B+'/auth/login',json={'email':L[0]['email'],'password':L[0]['password']})
  chk('a demo tester cannot make logins', m2.post(B+'/hq/demo/logins',json={}).status_code==403)
  # change a designation; the demo envoy
  r=hq.post(B+f"/hq/demo/{acc['Ayo']['id']}/role",json={'kind':'leader','position':'cluster_coordinator','network':'WNNN'}); chk('HQ changes a demo designation to test another dashboard', r.ok and 'WNNN' in sql(f"select network from seats where user_id={acc['Ayo']['id']} and ends_at is null"), r.text)
  r=hq.post(B+f"/hq/demo/{acc['Ayo']['id']}/role",json={'kind':'member','network':'WGMN'}); chk('or to an ordinary member', r.ok and sql(f"select count(*) from seats where user_id={acc['Ayo']['id']} and ends_at is null")=='0' and sql(f"select chapter_id is not null from users where id={acc['Ayo']['id']}")=='1')
  chk('the demo envoy has her referral link in the demo state', sql(f"select concat(country_code,'/',state_region) from envoys where user_id={acc['Prince']['id']}")=='ZZ/Demo State')
  # reset and delete
  pr=S(); pr.cookies.update(hq.cookies); pr.post(B+f"/hq/demo/{acc['Chibuzor']['id']}/enter",json={})
  pr.post(B+'/messages',json={'body':'Testing a message to HQ from the demo'}) ; pr.post(B+'/demo/back',json={})
  r=hq.post(B+f"/hq/demo/{acc['Chibuzor']['id']}/reset",json={}); nid=r.json().get('id')
  chk('a reset makes the account fresh with the same name and designation', r.ok and nid and sql(f"select first_name from users where id={nid}")=='Chibuzor' and 'Chapter' in r.json()['designation'] and sql(f"select count(*) from users where id={acc['Chibuzor']['id']}")=='0', r.text[:300])
  chk('nothing of the old account is left', sql(f"select count(*) from notifications where user_id={acc['Chibuzor']['id']}")=='0' and sql(f"select count(*) from seats where user_id={acc['Chibuzor']['id']}")=='0')
  r=hq.post(B+f"/hq/demo/{acc['Prince']['id']}/delete",json={}); chk('HQ deletes one demo account with all its records', r.ok and r.json()['accounts']==1 and sql(f"select count(*) from envoys where user_id={acc['Prince']['id']}")=='0' and sql(f"select count(*) from referral_links where owner_id={acc['Prince']['id']}")=='0')
  chk('a real account cannot be deleted this way', hq.post(B+f'/hq/demo/{r1_id}/delete',json={}).status_code==404 and sql(f"select count(*) from users where id={r1_id}")=='1')
  sql("update users set role='hq_admin' where email like 'outsidewnnn%'"); lim=login(f'outsidewnnn.{X}@example.org','member-pass-1')
  chk('only a super administrator deletes the whole demo', lim.post(B+'/hq/demo/wipe',json={'confirm':'DELETE'}).status_code==403)
  chk('it must be confirmed', hq.post(B+'/hq/demo/wipe',json={}).status_code==422)
  r=hq.post(B+'/hq/demo/wipe',json={'confirm':'DELETE'}); chk('the whole demo is deleted', r.ok and sql("select count(*) from users where is_demo=1")=='0' and sql("select count(*) from org_units where country_code='ZZ'")=='0' and sql("select count(*) from chapters where country_code='ZZ'")=='0', r.text)
  chk('real leaders are untouched', sql(f"select count(*) from users where id in ({r1_id},{r2_id}) and status='active'")=='2' and sql(f"select count(*) from seats where user_id in ({r1_id},{r2_id}) and ends_at is null")=='2')
  # ================= one country's leaders =================
  iso=lambda t: time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(t)); t0=time.time()+5*86400
  def sched(cc, title): return hq.post(B+'/hq/live',json={'title':title,'kind':'voice','starts_at':iso(t0),'ends_at':iso(t0+3600),'audience':['leaders:WGMN'],'country_code':cc})
  r=sched('NG','Nigeria leaders call '+X); ngm=r.json().get('meeting',{}); chk('HQ schedules a call for one country\'s leaders', r.ok and ngm.get('country_code')=='NG', r.text[:300])
  inv=hq.get(B+f"/hq/live/{ngm['id']}").json().get('invited',[]); ids={i['id'] for i in inv}
  chk('leaders whose seat is in that country are invited', r1_id in ids and r2_id in ids, len(inv))
  sql(f"update users set country_code='GB' where id={r2_id}"); inv=hq.get(B+f"/hq/live/{ngm['id']}").json().get('invited',[])
  chk('a Nigeria seat holder living abroad is still invited to the Nigeria call', r2_id in {i['id'] for i in inv}); sql(f"update users set country_code='NG' where id={r2_id}")
  chk('nobody from another country is invited', all(sql(f"select so.country_code from seats s join org_units so on so.id=s.org_unit_id where s.user_id={i['id']} and s.ends_at is null limit 1") in ('NG','') for i in inv if i['id']!=hq_id))
  chk('the label names the country', 'Nigeria' in ngm.get('audience_label',''), ngm.get('audience_label'))
  c=hq.post(B+'/hq/live/check',json={'title':'Check call','kind':'voice','starts_at':iso(t0),'ends_at':iso(t0+3600),'audience':['leaders:WGMN'],'country_code':'GH'}).json()
  chk('a Ghana call at the same time does not clash with the Nigeria call, apart from the same host', all(x['why']=='Same host' for x in c['clashes']) and c['invited']<len(inv), c)
  c=hq.post(B+'/hq/live/check',json={'title':'Check call','kind':'voice','starts_at':iso(t0),'ends_at':iso(t0+3600),'audience':['leaders:WGMN'],'country_code':'NG'}).json()
  chk('a second Nigeria call at the same time is a clash', any(x['why'].startswith('Same people') for x in c['clashes']), c)
  chk('HQ deletes the test call', hq.post(B+f"/hq/live/{ngm['id']}/delete",json={}).ok and sql(f"select count(*) from live_meetings where id={ngm['id']}")=='0')
  errs=[l for l in open('/tmp/php81.log').read().splitlines() if '[wdos]' in l or 'Fatal' in l]; chk('no server errors', not errs, errs[:3])
finally:
  os.killpg(srv.pid, 15)
print(f'\n{ok} passed, {bad} failed'); print('FAILURES', bad); raise SystemExit(1 if bad else 0)
