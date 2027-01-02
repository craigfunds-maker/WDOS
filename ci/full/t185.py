# v109.134: WhatsApp-style group features in region rooms, end to end: instant phone alerts for every message (not while she is
# reading, collapsed per room, her own alert when mentioned), replies, "seen by", polls, pins, voice notes, who may post, mutes,
# reports to the room's leaders and HQ, the HQ country rooms overview, and no leakage across networks. Synthetic data only.
import requests, subprocess, time, base64, json, os
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:500])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t185; exec php -S 127.0.0.1:8088 /home/claude/router.php >/tmp/php88.log 2>&1"], start_new_session=True); time.sleep(1.5)
B='http://127.0.0.1:8088/api'; H={'X-WDOS':'1'}
def S(): s=requests.Session(); s.headers.update(H); return s
def login(e,p):
  sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); assert r.ok,(e,r.text[:200]); return s
try:
  sql("update seats set ends_at=utc_timestamp() - interval 10 day where ends_at is null")
  hq=login('hq@test.local','hq-password-1'); hq_id=int(sql("select id from users where email='hq@test.local'"))
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  n=[0]
  def reg(first, lga='Uyo', comm='Etoi 1', net='WGMN', lang='en'):
    n[0]+=1; sql("delete from login_attempts"); s=S(); e=f'{first.lower()}{n[0]}.{X}@example.org'
    r=s.post(B+'/auth/register',json={'network':net,'first_name':first,'last_name':'Gf'+X,'dob':'2001-03-04' if net=='WNNN' else '1985-03-04','phone':f'+234818{X}{n[0]:02d}','country_id':ng,'state_id':ak,'lga':lga,'community':comm,'password':'member-pass-1','consent':True,'email':e,'lang':lang})
    assert r.ok, r.text[:300]; return s, r.json()['user']['id']
  def seat(uid,pos,unit,net='WGMN',**kw):
    r=hq.post(B+f'/hq/members/{uid}/seat',json={'position':pos,'org_unit_id':unit,'network':net,**kw}); assert r.ok, r.text; sql(f"update seats set acceptance='accepted' where user_id={uid} and ends_at is null")
  sc,sc_id=reg('Gstate'); seat(sc_id,'state_coordinator',ak)
  lg,lg_id=reg('Glga',lang='fr'); seat(lg_id,'district_coordinator',ak,area_label='Uyo')
  ek,ek_id=reg('Geket',lga='Eket'); seat(ek_id,'district_coordinator',ak,area_label='Eket')
  wn,wn_id=reg('Gwnnn',net='WNNN'); seat(wn_id,'state_coordinator',ak,net='WNNN')
  for uid in (sc_id,lg_id,ek_id,wn_id): sql(f"insert into push_subscriptions (user_id,endpoint_hash,endpoint,p256dh,auth,created_at) values ({uid},sha2('t185-{uid}-{X}',256),'https://push.invalid/t185/{uid}','p','a',utc_timestamp())")
  AK={'network':'WGMN','cc':'NG','state':'Akwa Ibom'}
  pushes=lambda uid: [json.loads(p) for p in sql(f"select o.payload from push_outbox o join push_subscriptions s on s.id=o.subscription_id where s.user_id={uid} and (o.payload like '%\"id\":\"room-%' or o.payload like '%\"id\":\"mention-%') order by o.id").split('\n') if p]
  idle=lambda: sql("update room_reads set active_at=utc_timestamp() - interval 1 hour")
  # 1. instant alerts
  r=lg.post(B+'/rooms/chat',json={**AK,'body':'Ward visits start Monday'}); chk('a leader sends a message', r.ok, r.text); m1=r.json()['id']
  chk('every other leader in the room gets a phone alert at once', len(pushes(sc_id))==1 and len(pushes(ek_id))==1 and r.json()['alerted']==2, (pushes(sc_id),r.json()))
  chk('the sender is not alerted, nor a leader of the other network', not pushes(lg_id) and not pushes(wn_id))
  p=pushes(sc_id)[0]; chk('the alert names the sender and the room and opens it', 'Glga' in p['title'] and 'Akwa Ibom' in p['title'] and p['body']=='Ward visits start Monday' and p['url'].startswith('#/rooms/r?network=WGMN&cc=NG&state=Akwa') and p['id'].startswith('room-'), p)
  chk('it is sent now, day or night (no morning hold)', sql(f"select count(*) from push_outbox o join push_subscriptions s on s.id=o.subscription_id where s.user_id={sc_id} and o.send_after is not null and o.payload like '%room-%'")=='0')
  ek.get(B+'/rooms/chat',params=AK)   # Eket has the room open
  r=lg.post(B+'/rooms/chat',json={**AK,'body':'Bring your registers'}); m2=r.json()['id']
  chk('someone reading the room right now is not buzzed', len(pushes(ek_id))==1 and len(pushes(sc_id))==2, (len(pushes(ek_id)),len(pushes(sc_id))))
  chk('the two alerts share one tag, so her phone shows the latest, not a pile', pushes(sc_id)[0]['id']==pushes(sc_id)[1]['id'])
  chk('in the app she has one room notice, kept fresh', sql(f"select count(*) from notifications where user_id={sc_id} and kind='room' and read_at is null")=='1' and sql(f"select body from notifications where user_id={sc_id} and kind='room' order by id desc limit 1")=='Bring your registers')
  r=lg.post(B+'/rooms/chat',json={**AK,'body':'@Geket Gf'+X+' please send the Eket list','mentions':[ek_id,wn_id]}); m3=r.json()['id']
  pe=pushes(ek_id); chk('a mentioned leader is alerted even while reading, with her own alert', len(pe)==2 and pe[-1]['id']==f'mention-{m3}' and 'mentioned you in' in pe[-1]['title'], pe)
  chk('only people in the room can be mentioned', sql(f"select mentions from room_msgs where id={m3}")==str(ek_id))
  sql(f"insert into notification_prefs (user_id,kind,in_app,push) values ({sc_id},'room',1,0) on duplicate key update push=0")
  idle(); before=len(pushes(sc_id)); lg.post(B+'/rooms/chat',json={**AK,'body':'one more'})
  chk('a leader who turned room alerts off in her settings keeps that choice', len(pushes(sc_id))==before)
  sql(f"delete from notification_prefs where user_id={sc_id} and kind='room'")
  # 2. reply and seen by
  r=sc.post(B+'/rooms/chat',json={**AK,'body':'Noted, thank you','reply_to':m1}); chk('a reply to a message', r.ok, r.text); m4=r.json()['id']
  c=lg.get(B+'/rooms/chat',params=AK).json(); mm={x['id']:x for x in c['messages']}
  chk('the reply shows the quoted message and who wrote it', mm[m4]['reply'] and mm[m4]['reply']['id']==m1 and mm[m4]['reply']['text']=='Ward visits start Monday' and mm[m4]['reply']['by'].startswith('Glga'), mm[m4])
  r=sc.post(B+'/rooms/chat',json={**AK,'body':'x','reply_to':999999999}); chk('a reply to a message in another room is sent as a plain message', r.ok and sql(f"select ifnull(reply_to,'null') from room_msgs where id={r.json()['id']}")=='null')
  ek.get(B+'/rooms/chat',params=AK); sc.get(B+'/rooms/chat',params=AK)
  st=lg.get(B+'/rooms/chat',params={**AK,'after':m4}).json()['state']
  chk('"seen by" counts the leaders who have read her message', st['seen'][str(m1)]==2 and st['of']==2, st)
  hq.get(B+'/rooms/chat',params=AK); st=lg.get(B+'/rooms/chat',params={**AK,'after':m4}).json()['state']; chk('HQ reading the room is not counted as a leader having seen it', st['seen'][str(m1)]==2 and st['of']==2, st)
  # 3. polls
  idle(); r=sc.post(B+'/rooms/poll',json={**AK,'question':'Which day for the state meeting?','options':['Saturday','Sunday','Saturday']}); chk('a poll with two choices (a repeated choice is dropped)', r.ok, r.text); pl=r.json()['id']
  chk('a poll needs two to six choices', sc.post(B+'/rooms/poll',json={**AK,'question':'q','options':['one']}).status_code==422)
  chk('everyone in the room is alerted to the poll, in her language', any(x['body'].startswith('Sondage: Which day') for x in pushes(lg_id)))
  lg.post(B+f'/rooms/msg/{pl}/vote',json={'option':1}); ek.post(B+f'/rooms/msg/{pl}/vote',json={'option':0}); r=lg.post(B+f'/rooms/msg/{pl}/vote',json={'option':0})
  chk('votes are counted, one per person, and she can change hers', r.ok and r.json()['poll']['counts']==[2,0] and r.json()['poll']['mine']==0, r.text)
  chk('a choice that does not exist is refused', lg.post(B+f'/rooms/msg/{pl}/vote',json={'option':5}).status_code==422)
  chk('a leader of the other network cannot vote', wn.post(B+f'/rooms/msg/{pl}/vote',json={'option':0}).status_code==403)
  c=ek.get(B+'/rooms/chat',params=AK).json(); pm=[x for x in c['messages'] if x['id']==pl][0]
  chk('the poll shows in the chat with its live counts', pm['poll']['options']==['Saturday','Sunday'] and c['state']['polls'][str(pl)]['total']==2, pm)
  # 4. pins
  chk('a leader who is not the room\'s leader cannot pin', lg.post(B+f'/rooms/msg/{m1}/pin',json={'on':True}).status_code==403)
  r=sc.post(B+f'/rooms/msg/{m1}/pin',json={'on':True}); st=ek.get(B+'/rooms/chat',params={**AK,'after':10**12}).json()['state']
  chk('the State Coordinator pins it to the top of the room for everyone', r.ok and [p['id'] for p in st['pins']]==[m1], st['pins'])
  for i in range(6): mid=sc.post(B+'/rooms/chat',json={**AK,'body':f'pin me {i}'}).json()['id']; sc.post(B+f'/rooms/msg/{mid}/pin',json={'on':True})
  st=ek.get(B+'/rooms/chat',params={**AK,'after':10**12}).json()['state']; chk('at most five pins; the oldest drops off', len(st['pins'])==5 and m1 not in [p['id'] for p in st['pins']], st['pins'])
  # 5. who may post
  chk('a leader who is not the room\'s leader cannot change who may post', lg.post(B+'/rooms/mode',json={**AK,'mode':'announce'}).status_code==403)
  r=sc.post(B+'/rooms/mode',json={**AK,'mode':'announce'}); chk('the room\'s leader sets "leaders only"', r.ok, r.text)
  r=lg.post(B+'/rooms/chat',json={**AK,'body':'can I?'}); chk('then other leaders cannot post', r.status_code==403 and r.json().get('code','announce') in ('announce',) or r.status_code==403, r.text)
  chk('nor start a forum topic', lg.post(B+'/rooms/forum',json={**AK,'title':'t','body':'b'}).status_code==403)
  chk('but they can still vote and read', lg.post(B+f'/rooms/msg/{pl}/vote',json={'option':1}).ok and lg.get(B+'/rooms/chat',params=AK).json()['state']['can_post'] is False)
  chk('the room\'s leader still posts', sc.post(B+'/rooms/chat',json={**AK,'body':'Announcement: meeting Saturday'}).ok)
  chk('only HQ locks a room', sc.post(B+'/rooms/mode',json={**AK,'mode':'locked'}).status_code==403)
  chk('HQ locks it', hq.post(B+'/rooms/mode',json={**AK,'mode':'locked'}).ok)
  chk('when locked even the room\'s leader cannot post', sc.post(B+'/rooms/chat',json={**AK,'body':'x'}).status_code==423)
  chk('nor unlock it', sc.post(B+'/rooms/mode',json={**AK,'mode':'open'}).status_code==403)
  chk('HQ can still post in a locked room', hq.post(B+'/rooms/chat',json={**AK,'body':'HQ: this room is paused for review'}).ok)
  hq.post(B+'/rooms/mode',json={**AK,'mode':'open'})
  # 6. mutes
  chk('a leader who is not the room\'s leader cannot mute', lg.post(B+'/rooms/mute',json={**AK,'user_id':ek_id,'days':1}).status_code==403)
  chk('the room\'s leader can mute for at most 7 days', sc.post(B+'/rooms/mute',json={**AK,'user_id':lg_id,'days':10}).status_code==422)
  r=sc.post(B+'/rooms/mute',json={**AK,'user_id':lg_id,'days':3,'reason':'off-topic selling'}); chk('she mutes a leader for 3 days', r.ok, r.text)
  r=lg.post(B+'/rooms/chat',json={**AK,'body':'buy my shoes'}); chk('the muted leader cannot post, and is told until when', r.status_code==403 and 'until' in r.text, r.text)
  chk('but can still read the room', lg.get(B+'/rooms/chat',params=AK).ok)
  rm=sc.get(B+'/rooms/room',params=AK).json()['room']; chk('the room\'s leader sees who is muted', [x['user_id'] for x in rm['mutes']]==[lg_id], rm.get('mutes'))
  sc.post(B+'/rooms/mute',json={**AK,'user_id':lg_id,'days':0}); chk('lifting the mute lets her post again', lg.post(B+'/rooms/chat',json={**AK,'body':'Back, thank you'}).ok)
  # 7. reports
  bad_id=lg.post(B+'/rooms/chat',json={**AK,'body':'rude words here'}).json()['id']
  chk('she cannot report her own message', lg.post(B+f'/rooms/msg/{bad_id}/report',json={}).status_code==422)
  r=ek.post(B+f'/rooms/msg/{bad_id}/report',json={'reason':'disrespectful'}); chk('another leader reports a message', r.ok, r.text)
  chk('the room\'s leader is told', sql(f"select count(*) from notifications where user_id={sc_id} and title like '%message was reported%'")=='1')
  rm=sc.get(B+'/rooms/room',params=AK).json()['room']; chk('the room\'s leader sees the report', len(rm['reports'])==1 and rm['reports'][0]['reason']=='disrespectful' and rm['reports'][0]['text']=='rude words here', rm.get('reports'))
  chk('other leaders do not see reports', 'reports' not in lg.get(B+'/rooms/room',params=AK).json()['room'])
  h1=hq.get(B+'/hq/rooms').json(); chk('HQ sees the open report on its country rooms page', h1['summary']['open_reports']>=1 and any(x['text']=='rude words here' for x in h1['reports']), h1['summary'])
  r=sc.post(B+f"/rooms/reports/{rm['reports'][0]['id']}",json={'action':'remove'}); chk('the room\'s leader removes the reported message', r.ok and sql(f"select hidden_at is not null from room_msgs where id={bad_id}")=='1' and sql(f"select status from room_reports where msg_id={bad_id}")=='closed', r.text)
  chk('it is gone from the chat', bad_id not in [x['id'] for x in ek.get(B+'/rooms/chat',params=AK).json()['messages']])
  chk('every moderation step is recorded', int(sql(f"select count(*) from activity_log where actor_id in ({sc_id},{hq_id}) and action in ('room_mode','room_mute','room_unmute','room_pin','room_report_removed')") or 0)>=5, sql("select action from activity_log order by id desc limit 5"))
  # 8. voice note
  vb=base64.b64encode(open('/tmp/voice.webm','rb').read()).decode()
  f=lg.post(B+'/files',json={'name':'voice-note.webm','data':'data:audio/webm;base64,'+vb,'purpose':'room'}); chk('a voice note uploads', f.ok, f.text)
  idle(); r=lg.post(B+'/rooms/chat',json={**AK,'body':'','files':[f.json()['file']['id']]}); vm=[x for x in sc.get(B+'/rooms/chat',params=AK).json()['messages'] if x['id']==r.json().get('id')]
  chk('it is sent as a message and plays for the others', r.ok and vm and vm[0]['files'][0]['mime'] in ('audio/webm','video/webm'), (r.text, vm))
  chk('the alert for a voice note says so in her language', pushes(sc_id)[-1]['body']=='Sent a file or voice note', pushes(sc_id)[-1])
  # 9. HQ sees every conversation
  h1=hq.get(B+'/hq/rooms').json(); ngr=[x for x in h1['rooms'] if x['key']=='WGMN:NG:::']
  chk('HQ\'s page lists the WGMN Nigeria country room with its leaders', ngr and ngr[0]['leaders']>=3 and ngr[0]['depth']==1, ngr)
  akr=[x for x in h1['rooms'] if x['name']=='Akwa Ibom' and x['network']=='WGMN']; chk('and the Akwa Ibom room, with this week\'s messages', akr and akr[0]['messages_7d']>=10, akr)
  chk('HQ reads the whole Akwa Ibom conversation', len(hq.get(B+'/rooms/chat',params=AK).json()['messages'])>=10)
  chk('the WNNN Nigeria room is listed separately', any(x['key']=='WNNN:NG:::' for x in h1['rooms']))
  chk('a leader cannot open the HQ page', lg.get(B+'/hq/rooms').status_code==403)
  chk('a WNNN leader cannot read the WGMN room', wn.get(B+'/rooms/chat',params=AK).status_code==403 and wn.post(B+'/rooms/chat',json={**AK,'body':'x'}).status_code==403)
  chk('nor report or pin in it', wn.post(B+f'/rooms/msg/{m1}/report',json={}).status_code==403 and wn.post(B+f'/rooms/msg/{m1}/pin',json={'on':True}).status_code==403)
  chk('WDOS reports the build in the code', requests.get(B+'/config').json().get('build')==__import__('re').search(r"WDOS_BUILD = '([^']+)'", open('/home/claude/wdos-php/lib/core.php').read()).group(1))
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
