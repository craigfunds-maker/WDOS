# v109.121: WDOS Live. HQ schedules a video meeting or voice call for WGMN leaders, WNNN leaders, both, envoys, HQ staff or guests
# by email, with a flier; it clashes with nothing for the same people (HQ-only meetings never overlap); those invited are told in
# the app and by email and see it on their dashboard; the room opens 30 minutes early; accounts join signed in, guests with the
# passcode through the waiting room; the Cloudflare relay (a stand-in here) carries sound and pictures; attendance is recorded;
# each speaker's own speech becomes captions and the transcript; when the meeting ends the AI minutes go to everyone invited, in
# her language, and to the guests who came; reminders count down; the existing meetings and voice calls are untouched.
# Synthetic data only.
import requests, subprocess, time, base64, io, json, os
from PIL import Image
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t172 CF_SFU_APP_ID=testapp CF_SFU_APP_TOKEN=test-sfu-token CF_SFU_API=http://127.0.0.1:8099/v1; exec php -d post_max_size=24M -S 127.0.0.1:8081 /home/claude/router.php >/tmp/php81.log 2>&1"], start_new_session=True); time.sleep(1.5)
B='http://127.0.0.1:8081/api'; H={'X-WDOS':'1'}
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  def login(e,p):
    sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); assert r.ok,(e,r.text[:200]); return s
  hq=login('hq@test.local','hq-password-1'); hq_id=int(sql("select id from users where email='hq@test.local'"))
  sql("insert into privacy_switches (feature,country_code,state,updated_at) values ('email_tracking','','on',utc_timestamp()),('reminders','','on',utc_timestamp()),('recording','','on',utc_timestamp()),('ai_minutes','','on',utc_timestamp()) on duplicate key update state='on'")      # v109.126: these features are off unless HQ switches them on
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  n=[0]
  def reg(first, net='WGMN', lang='en'):
    n[0]+=1; sql("delete from login_attempts"); s=S(); e=f'{first.lower()}{n[0]}.{X}@example.org'
    b={'network':net,'first_name':first,'last_name':'Lv'+X,'dob':('2001-03-04' if net=='WNNN' else '1985-03-04'),'phone':f'+234816{X}{n[0]:02d}','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'email':e,'lang':lang}
    r=s.post(B+'/auth/register',json=b); assert r.ok, r.text[:300]; return s, r.json()['user']['id'], e
  def seat(uid, pos, net='WGMN'):
    r=hq.post(B+f'/hq/members/{uid}/seat',json={'position':pos,'org_unit_id':ak,'network':net}); assert r.ok, r.text; sql(f"update seats set acceptance='accepted' where user_id={uid} and ends_at is null")
  g1,g1_id,g1_e=reg('Adalive'); seat(g1_id,'state_coordinator')
  g2,g2_id,g2_e=reg('Bisilive',lang='fr'); seat(g2_id,'assistant_state_coordinator')
  w1,w1_id,w1_e=reg('Wnnnlive',net='WNNN'); seat(w1_id,'state_coordinator','WNNN')
  mem,mem_id,_=reg('Memberlive')
  chk('the meeting tables are made by the migration', sql("show tables like 'live_meetings'")=='live_meetings' and sql("show tables like 'live_transcript'")=='live_transcript')
  # existing meetings and calls are not touched
  before_meet=sql("select count(*) from meetings"); before_calls=sql("select count(*) from voice_groups")
  def png():
    im=Image.new('RGB',(400,300),(212,0,106)); b=io.BytesIO(); im.save(b,'PNG'); return 'data:image/png;base64,'+base64.b64encode(b.getvalue()).decode()
  sql("delete from mail_outbox"); sql("delete from notifications")
  t0=time.time()+2*3600
  iso=lambda t: time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(t))
  form={'title':'WGMN Akwa Ibom planning '+X,'kind':'video','agenda':'1. Outreach\n2. Budget','starts_at':iso(t0),'ends_at':iso(t0+3600),'audience':['leaders:WGMN'],
        'guests':'partner.'+X+'@example.org','flier':png()}
  r=S().post(B+'/hq/live',json=form); chk('only WODDI HQ can schedule', r.status_code==401)
  r=g1.post(B+'/hq/live',json=form); chk('a leader cannot schedule a WDOS Live meeting', r.status_code==403, r.text)
  r=hq.post(B+'/hq/live',json=form); chk('HQ schedules a video meeting with a flier and a guest', r.ok, r.text); M=r.json()['meeting']; mid=M['id']; code=M['code']
  chk('it has a meeting ID and a 6-digit passcode', len(code)==12 and len(M['passcode'])==6 and M['flier'], M)
  chk('the invite link opens the room in WDOS with the passcode', M['link'].endswith('/#/meet/'+code+'?pwd='+M['passcode']), M['link'])
  chk('it counts the WGMN leaders invited', M['invited']>=2, M)
  who=sql(f"select group_concat(user_id order by user_id) from notifications where url='#/live/{mid}'").split(',')
  chk('WGMN leaders are told in the app', str(g1_id) in who and str(g2_id) in who, who)
  chk('the WNNN leader and the ordinary member are not told', str(w1_id) not in who and str(mem_id) not in who, who)
  mails=sql("select group_concat(to_email) from mail_outbox where subject like 'WDOS Live invitation:%' or subject like 'Invitation WDOS Live%'")
  chk('the invited leaders and the guest are emailed', g1_e in mails and g2_e in mails and 'partner.'+X+'@example.org' in mails and w1_e not in mails, mails)
  chk('the French-speaking leader gets the notice in French', sql(f"select title from notifications where url='#/live/{mid}' and user_id={g2_id}").startswith('Invitation WDOS Live'), sql(f"select title from notifications where user_id={g2_id}"))
  frm=sql(f"select concat(subject,'|',left(html,4000)) from mail_outbox where to_email='{g2_e}' and subject like 'Invitation WDOS Live%'")
  chk('and her email in French: subject, greeting, details', frm.startswith('Invitation WDOS Live') and 'Chère' in frm and 'Code d’accès' in frm and 'vous invite' in frm, frm[:300])
  html=sql(f"select html from mail_outbox where to_email='{g1_e}' and subject like 'WDOS Live invitation:%' limit 1")
  chk('the email carries the flier, the agenda, the meeting ID, the passcode and the join link', 'Meeting flier' in html and 'Outreach' in html and code in html and M['passcode'] in html and '#/meet/'+code in html, html[:400])
  # clashes
  r=hq.post(B+'/hq/live',json=dict(form,title='Overlap '+X,flier='')); chk('a second meeting for the same leaders at the same time is refused as a clash', r.status_code==409 and r.json().get('error')=='clash' and r.json()['clashes'][0]['id']==mid, r.text)
  r=hq.post(B+'/hq/live/check',json=dict(form,flier='')); chk('the form can check for clashes before saving', r.ok and r.json()['clashes'] and r.json()['invited']>=2, r.text)
  sql(f"update users set role='hq_admin' where id={mem_id}")      # a second HQ login
  hq2=login(f'memberlive{4}.{X}@example.org','member-pass-1') if False else None
  r=hq.post(B+'/hq/live',json={'title':'HQ staff huddle '+X,'kind':'voice','starts_at':iso(t0+86400),'ends_at':iso(t0+86400+1800),'audience':['hq']}); hqm=r.json()['meeting']
  chk('HQ schedules a voice call for HQ staff only', r.ok and hqm['kind']=='voice' and hqm['audience']==['hq'], r.text)
  r=hq.post(B+'/hq/live',json={'title':'HQ overlap '+X,'starts_at':iso(t0+86400+600),'ends_at':iso(t0+86400+2400),'audience':['hq']})
  chk('two HQ staff meetings never overlap', r.status_code==409 and r.json().get('error')=='clash', r.text)
  chk('HQ staff are told of the HQ meeting', sql(f"select count(*) from notifications where url='#/live/{hqm['id']}' and user_id={mem_id}")=='1')
  mine=g1.get(B+'/live/mine').json()
  chk('the leader sees the WGMN meeting on her list, not the HQ staff meeting', any(m['id']==mid for m in mine['upcoming']) and not any(m['id']==hqm['id'] for m in mine['upcoming']), mine)
  chk('the leader sees the flier and the start time for the countdown', [m for m in mine['upcoming'] if m['id']==mid][0]['starts_at'].endswith('Z') and [m for m in mine['upcoming'] if m['id']==mid][0]['flier'])
  chk('the leader is not shown the passcode or the settings', 'passcode' not in [m for m in mine['upcoming'] if m['id']==mid][0])
  chk('the WNNN leader does not see it', not any(m['id']==mid for m in w1.get(B+'/live/mine').json()['upcoming']))
  chk('a leader not invited cannot open it', w1.get(B+f'/live/{mid}').status_code==403)
  # the room: too early for leaders, the host may open it
  info=S().get(B+f'/live/r/{code}').json()['room']
  chk('anyone with the link sees the title, the flier and that a passcode is needed', info['title'].startswith('WGMN') and info['need_pass'] and info['open']=='early' and info['relay'])
  r=g1.post(B+f'/live/r/{code}/join',json={}); chk('two hours before, the room is not open yet for leaders', r.status_code==409 and r.json()['error']=='early', r.text)
  sql(f"update live_meetings set starts_at=utc_timestamp() + interval 5 minute, ends_at=utc_timestamp() + interval 65 minute where id={mid}")
  r=hq.post(B+f'/live/r/{code}/join',json={'device':'hqdev'}); H1=r.json()
  chk('the host joins straight in, as host', r.ok and H1['state']=='in' and H1['role']=='host' and H1['meeting']['invite']['passcode']==M['passcode'], r.text)
  chk('the meeting is live now', sql(f"select status from live_meetings where id={mid}")=='live')
  def X_(j): return {'X-Live':j['token']}
  r=g1.post(B+f'/live/r/{code}/join',json={'device':'g1dev'}); A=r.json()
  chk('an invited leader joins signed in, without the passcode, straight in', r.ok and A['state']=='in' and A['role']=='attendee' and A['name'].startswith('Adalive'), r.text)
  chk('she does not get the passcode', 'passcode' not in A['meeting']['invite'])
  r=S().post(B+f'/live/r/{code}/join',json={'name':'Guest Partner','email':'partner.'+X+'@example.org','pwd':'000000','device':'gdev'})
  chk('a guest with a wrong passcode is refused', r.status_code==403 and r.json()['error']=='passcode', r.text)
  r=S().post(B+f'/live/r/{code}/join',json={'name':'G','pwd':M['passcode'],'device':'gdev'}); chk('a guest must give her name', r.status_code==422)
  gs=S(); r=gs.post(B+f'/live/r/{code}/join',json={'name':'Guest Partner','email':'partner.'+X+'@example.org','pwd':M['passcode'],'device':'gdev'}); G=r.json()
  chk('a guest without an account joins with the passcode, into the waiting room', r.ok and G['state']=='waiting', r.text)
  chk('the guest is told to wait', gs.get(B+f'/live/r/{code}/poll',headers=X_(G)).json()['status']=='waiting')
  p=hq.get(B+f'/live/r/{code}/poll',headers=X_(H1)).json()
  chk('the host sees her in the waiting room', any(w['name']=='Guest Partner' for w in p['waiting']), p.get('waiting'))
  chk('the leader does not see the waiting room', 'waiting' not in g1.get(B+f'/live/r/{code}/poll',headers=X_(A)).json())
  r=g1.post(B+f'/live/r/{code}/host',headers=X_(A),json={'action':'admit','pid':G['pid']}); chk('a leader cannot admit people', r.status_code==403)
  r=hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'admit','pid':G['pid']}); chk('the host admits the guest', r.ok, r.text)
  gp=gs.get(B+f'/live/r/{code}/poll',headers=X_(G)).json(); chk('the guest is in the meeting and sees who is there', gp['status']=='in' and len(gp['people'])==3, gp)
  chk('a guest\'s email is never shown to other people', all('email' not in x for x in g1.get(B+f'/live/r/{code}/poll',headers=X_(A)).json()['people']))
  chk('a forged token is refused', S().get(B+f'/live/r/{code}/poll',headers={'X-Live':str(A['pid'])+'.'+'x'*30}).status_code==401)
  # the relay
  r=g1.post(B+f'/live/r/{code}/relay/session',headers=X_(A),json={}); chk('she opens a relay session', r.ok, r.text)
  r=g1.post(B+f'/live/r/{code}/relay/publish',headers=X_(A),json={'sdp':'v=0 offer','tracks':[{'mid':'0','name':'mic'},{'mid':'1','name':'cam'}]})
  chk('her sound and camera go to the relay', r.ok and r.json()['answer']['type']=='answer' and r.json()['tracks']==['mic','cam'], r.text)
  g1.post(B+f'/live/r/{code}/state',headers=X_(A),json={'a':1,'v':1,'s':0,'tracks':['mic','cam']})
  hq.post(B+f'/live/r/{code}/relay/session',headers=X_(H1),json={})
  r=hq.post(B+f'/live/r/{code}/relay/pull',headers=X_(H1),json={'items':[{'pid':A['pid'],'name':'mic'},{'pid':A['pid'],'name':'cam'},{'pid':A['pid'],'name':'scr'}]})
  j=r.json(); chk('the host receives her sound and picture (not a screen she is not sharing)', r.ok and len(j['tracks'])==2 and j['offer']['type']=='offer' and {t['name'] for t in j['tracks']}=={'mic','cam'}, r.text)
  chk('the host answers the relay', hq.post(B+f'/live/r/{code}/relay/answer',headers=X_(H1),json={'sdp':'v=0 answer'}).ok)
  chk('the host closes tracks she no longer wants', hq.post(B+f'/live/r/{code}/relay/close',headers=X_(H1),json={'mids':['1']}).ok)
  chk('the relay token never reaches a browser', 'test-sfu-token' not in json.dumps(H1)+json.dumps(A)+r.text)
  # chat, reactions, hands, host controls
  r=gs.post(B+f'/live/r/{code}/chat',headers=X_(G),json={'text':'Good morning from the partner'}); chk('the guest chats to everyone', r.ok, r.text)
  r=g1.post(B+f'/live/r/{code}/chat',headers=X_(A),json={'text':'Private hello','to':H1['pid']}); chk('a private chat to the host', r.ok)
  ev=gs.get(B+f'/live/r/{code}/poll',headers=X_(G)).json()['events']
  chk('everyone sees the public chat; a private chat stays private', any(e.get('text')=='Good morning from the partner' for e in ev) and not any(e.get('text')=='Private hello' for e in ev), [e for e in ev if e['k']=='chat'])
  chk('the host sees the private chat', any(e.get('text')=='Private hello' for e in hq.get(B+f'/live/r/{code}/poll',headers=X_(H1)).json()['events']))
  chk('reactions are shared', g1.post(B+f'/live/r/{code}/react',headers=X_(A),json={'e':'👏'}).ok and g1.post(B+f'/live/r/{code}/react',headers=X_(A),json={'e':'💩'}).status_code==422)
  g1.post(B+f'/live/r/{code}/hand',headers=X_(A),json={'up':1}); pp=hq.get(B+f'/live/r/{code}/poll',headers=X_(H1)).json()
  chk('a raised hand shows', [x for x in pp['people'] if x['pid']==A['pid']][0]['h'])
  hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'mute','pid':A['pid']})
  pa=g1.get(B+f'/live/r/{code}/poll',headers=X_(A)).json()
  chk('the host mutes her and she is told', not pa['me']['a'] and any(e['k']=='cmd' and e['t']=='mute' for e in pa['events']))
  hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'mute_all','value':0})
  r=g1.post(B+f'/live/r/{code}/state',headers=X_(A),json={'a':1,'v':1,'s':0}); chk('after "mute all" without self-unmute, she cannot unmute herself', r.status_code==403 and r.json()['error']=='no_unmute', r.text)
  hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'ask_unmute','pid':A['pid']})
  chk('when the host asks her to unmute, she can', g1.post(B+f'/live/r/{code}/state',headers=X_(A),json={'a':1,'v':1,'s':0}).ok)
  r=gs.post(B+f'/live/r/{code}/state',headers=X_(G),json={'a':0,'v':0,'s':1}); chk('a guest can share her screen when the host allows everyone', r.ok, r.text)
  hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'settings','value':{'share':'host','chat':'host'}})
  r=g1.post(B+f'/live/r/{code}/state',headers=X_(A),json={'a':1,'v':1,'s':1}); chk('when only the host may share, she cannot', r.status_code==403, r.text)
  r=g1.post(B+f'/live/r/{code}/chat',headers=X_(A),json={'text':'to all'}); chk('when chat is host-only, she cannot write to everyone', r.status_code==403)
  r=gs.post(B+f'/live/r/{code}/host',headers=X_(G),json={'action':'cohost','pid':G['pid']}); chk('a guest cannot make herself co-host', r.status_code==403)
  r=hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'cohost','pid':G['pid']}); chk('a guest without an account cannot be co-host', r.status_code==422)
  r=hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'rename','pid':G['pid'],'value':'Mrs Partner (UN Women)'}); chk('the host renames a participant', r.ok and sql(f"select name from live_participants where id={G['pid']}")=='Mrs Partner (UN Women)')
  hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'lock'})
  r=S().post(B+f'/live/r/{code}/join',json={'name':'Late Guest','pwd':M['passcode'],'device':'late'}); chk('a locked meeting lets nobody new in', r.status_code==423, r.text)
  hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'unlock'})
  # speech: captions and the transcript
  def wav(sec=1.0):
    import struct, math
    n_=int(16000*sec); data=b''.join(struct.pack('<h',int(3000*math.sin(i/8))) for i in range(n_))
    return base64.b64encode(b'RIFF'+struct.pack('<I',36+len(data))+b'WAVEfmt '+struct.pack('<IHHIIHH',16,1,1,16000,32000,2,16)+b'data'+struct.pack('<I',len(data))+data).decode()
  r=g1.post(B+f'/live/r/{code}/speech',headers=X_(A),json={'audio':wav(),'dur_ms':1000}); chk('her speech becomes text', r.ok and r.json().get('ok') and 'Lagos outreach' in r.json()['text'], r.text)
  chk('everyone sees it as a caption with her name', any(e['k']=='cap' and e['name'].startswith('Adalive') for e in gs.get(B+f'/live/r/{code}/poll',headers=X_(G)).json()['events']))
  hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'mute','pid':A['pid']})
  r=g1.post(B+f'/live/r/{code}/speech',headers=X_(A),json={'audio':wav()}); chk('nothing is transcribed while she is muted', r.ok and not r.json()['ok'] and r.json()['reason']=='muted', r.text)
  chk('the transcript is kept for the minutes', sql(f"select count(*) from live_transcript where meeting_id={mid}")=='1')
  # leaving, rejoining: attendance stretches
  g1.post(B+f'/live/r/{code}/leave',headers=X_(A),json={})
  r=g1.post(B+f'/live/r/{code}/join',json={'device':'g1dev'}); A=r.json(); chk('she rejoins', r.ok and A['state']=='in')
  chk('attendance has two stretches for her', sql(f"select count(*) from live_attendance where meeting_id={mid} and user_id={g1_id}")=='2')
  # a quiet phone counts as gone
  sql(f"update live_participants set last_seen_at=utc_timestamp() - interval 2 minute where id={G['pid']}")
  hq.get(B+f'/live/r/{code}/poll',headers=X_(H1))
  chk('a guest whose phone went quiet is marked as left', sql(f"select state from live_participants where id={G['pid']}")=='left')
  r=hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'remove','pid':A['pid']})
  r=g1.post(B+f'/live/r/{code}/join',json={'device':'g1dev'}); chk('someone the host removed cannot come back', r.status_code==403 and r.json()['error']=='removed', r.text)
  sql(f"update live_participants set state='in' where id={A['pid']}")      # back in for the end
  sql("delete from notifications"); sql("delete from mail_outbox")
  sql(f"update live_meetings set started_at=utc_timestamp() - interval 40 minute where id={mid}")
  r=hq.post(B+f'/live/r/{code}/host',headers=X_(H1),json={'action':'end'}); chk('the host ends the meeting for everyone', r.ok and r.json().get('ended'), r.text)
  time.sleep(2)
  chk('everyone in the room is told it ended', gs.get(B+f'/live/r/{code}/poll',headers=X_(G)).json()['status']=='ended')
  for i in range(20):
    if sql(f"select minutes_status from live_meetings where id={mid}")=='ready': break
    time.sleep(1)
  md=sql(f"select minutes_md from live_meetings where id={mid}")
  chk('the AI minutes are written as soon as it ends', 'Hold the Lagos outreach on 10 January' in md and '| Ada | Prepare the budget |' in md, md[:600])
  chk('the minutes carry the agenda and the attendance from WDOS', '## Agenda' in md and '## Attendance' in md and 'Mrs Partner (UN Women)' in md and 'Guest' in md, md)
  chk('the minutes are marked as written by AI', 'Written by AI' in md)
  who=sql(f"select group_concat(user_id) from notifications where title like 'WDOS Live minutes:%' or title like 'Compte rendu WDOS Live%'").split(',')
  chk('every invited leader gets the minutes, also one who did not come', str(g1_id) in who and str(g2_id) in who and str(hq_id) in who and str(w1_id) not in who, who)
  mails=sql("select group_concat(to_email) from mail_outbox where subject like 'WDOS Live minutes:%' or subject like 'Compte rendu WDOS Live%'")
  chk('the minutes are emailed to the leaders and to the guest who came', g1_e in mails and g2_e in mails and 'partner.'+X+'@example.org' in mails, mails)
  fr=sql(f"select html from mail_outbox where to_email='{g2_e}' and subject like 'Compte rendu WDOS Live%'")
  if not fr:      # already sent: the body is cleared from the outbox, so read what the email provider received
    fr=' '.join(l for l in open('/tmp/aimock.log').read().splitlines() if 'smtp' in l and g2_e in l and 'Compte rendu' in l)
  chk('the French-speaking leader gets them in French', '[French]' in fr, fr[:300])
  en=g1.get(B+f'/live/{mid}').json(); chk('she reads the minutes in WDOS', en['minutes'] and 'Decisions' in en['minutes'] and en['meeting']['attended'])
  d=hq.get(B+f'/hq/live/{mid}').json()
  chk('HQ sees attendance against the invitation list', any(x['id']==g2_id and not x['attended'] for x in d['invited']) and any(x['id']==g1_id and x['attended'] for x in d['invited']), d['invited'][:3])
  chk('HQ sees each person\'s time in the meeting', all('seconds' in a for a in d['attendance']) and len(d['attendance'])==3, d['attendance'])
  csv=hq.get(B+f'/hq/live/{mid}/attendance.csv'); chk('attendance downloads as a spreadsheet file', csv.ok and 'Times joined' in csv.text and 'Guest' in csv.text, csv.text[:200])
  r=hq.post(B+f'/hq/live/{mid}/minutes',json={'md':md.replace('10 January','12 January'),'send':1}); chk('HQ corrects the minutes and sends them again', r.ok and '12 January' in sql(f"select minutes_md from live_meetings where id={mid}"), r.text)
  r=g1.post(B+f'/live/r/{code}/join',json={}); chk('an ended meeting cannot be joined', r.status_code==410)
  # reminders: the countdown from the timer
  sql("delete from notifications"); sql("delete from mail_outbox")
  r=hq.post(B+'/hq/live',json=dict(form,title='Reminder test '+X,starts_at=iso(time.time()+50*60),ends_at=iso(time.time()+110*60),flier='',guests='')); rid=r.json()['meeting']['id']
  sql("delete from notifications"); sql("delete from mail_outbox")
  requests.get(B+'/cron?key=t172')
  chk('an hour before, leaders are reminded in the app and by email', sql(f"select count(*) from notifications where url='#/live/{rid}' and title like 'WDOS Live in one hour:%'")!='0' and sql("select count(*) from mail_outbox where subject like 'WDOS Live in one hour:%'")!='0')
  requests.get(B+'/cron?key=t172'); chk('a reminder is sent once only', sql(f"select count(*) from notifications where url='#/live/{rid}' and title like 'WDOS Live in one hour:%' and user_id={g1_id}")=='1')
  sql(f"update live_meetings set starts_at=utc_timestamp() + interval 1 minute where id={rid}"); requests.get(B+'/cron?key=t172')
  chk('when it starts, leaders are told it is starting now', sql(f"select count(*) from notifications where url='#/live/{rid}' and title like 'WDOS Live starting now:%' and user_id={g1_id}")=='1')
  # cancel and edit
  r=hq.post(B+f'/hq/live/{hqm["id"]}',json={'title':'HQ staff huddle (moved) '+X,'kind':'voice','starts_at':iso(t0+2*86400),'ends_at':iso(t0+2*86400+1800),'audience':['hq']})
  chk('HQ moves a meeting and HQ staff are told the new time', r.ok and sql(f"select count(*) from notifications where url='#/live/{hqm['id']}' and title like 'WDOS Live new time:%'")!='0', r.text)
  r=hq.post(B+f'/hq/live/{hqm["id"]}/cancel',json={'reason':'The Founder is travelling.'}); chk('HQ cancels it and staff are told', r.ok and sql(f"select count(*) from notifications where url='#/live/{hqm['id']}' and title like 'WDOS Live cancelled:%'")!='0')
  inst=hq.post(B+'/hq/live/instant',json={'kind':'voice','audience':['leaders:WNNN']}).json()['meeting']
  chk('HQ can start a call now for the WNNN leaders, who are told at once', inst['status']=='scheduled' and sql(f"select count(*) from notifications where url='#/live/{inst['id']}' and user_id={w1_id} and title like 'WDOS Live now:%'")=='1')
  lst=hq.get(B+'/hq/live?tab=past').json(); chk('HQ lists past meetings with attendance', any(m['id']==mid and m['attended']==3 for m in lst['meetings']), [ (m['id'],m['attended']) for m in lst['meetings']])
  chk('HQ staff meetings have their own list', all(m['audience']==['hq'] for m in hq.get(B+'/hq/live?tab=hq').json()['meetings']))
  chk('the existing meetings and voice calls are untouched', sql("select count(*) from meetings")==before_meet and sql("select count(*) from voice_groups")==before_calls)
finally:
  os.killpg(srv.pid, 15)
print(f'\n{ok} passed, {bad} failed'); print('FAILURES', bad); raise SystemExit(1 if bad else 0)
