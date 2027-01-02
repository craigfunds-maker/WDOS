# v109.135: members in the groups. Each country has a members' group per network (every registered member with her leaders) beside the
# leaders' room, and each chapter has its own. Covers: who may open what, privacy of the leaders' room, alerts, muting, links, meetings,
# minutes, reactions, who has seen, search, shared files, invitations, welcome line, HQ oversight. Synthetic data only.
import requests, subprocess, time, json, os, base64
from datetime import datetime, timedelta, timezone
src=open('/home/claude/t185.py').read(); head=src[:src.index("  sc,sc_id=reg(")].split('\ntry:\n')
exec(head[0].replace('ADMIN_KEY=t185','ADMIN_KEY=t186'))
try:
  exec('if 1:\n'+head[1])
  cm=[l.split('\t') for l in sql("select id,country_code from org_units where level='country' and country_code in ('GH','GB')").split('\n')]; cid={c:int(i) for i,c in cm}
  def regc(first,cc,net='WNNN',lang='en'):
    n[0]+=1; sql("delete from login_attempts"); s=S(); e=f'{first.lower()}{n[0]}.{X}@example.org'
    r=s.post(B+'/auth/register',json={'network':net,'first_name':first,'last_name':'Gm'+X,'dob':'2001-03-04' if net=='WNNN' else '1985-03-04','phone':f'+44771{X}{n[0]:02d}' if cc=='GB' else f'+23324{X[-5:]}{n[0]:02d}','country_id':cid[cc],'state_region':'Ashanti' if cc=='GH' else 'London','state':'Ashanti' if cc=='GH' else 'London','lga':'Kumasi','community':'Bantama','password':'member-pass-1','consent':True,'email':e,'lang':lang})
    assert r.ok, r.text[:400]; return s, r.json()['user']['id']
  ld,ld_id=regc('Efua','GH'); r=hq.post(B+f'/hq/members/{ld_id}/seat',json={'position':'country_rep','org_unit_id':cid['GH'],'network':'WNNN'}); assert r.ok,r.text; sql(f"update seats set acceptance='accepted' where user_id={ld_id} and ends_at is null")
  a,a_id=regc('Ama','GH'); b,b_id=regc('Yaa','GH',lang='fr'); g,g_id=regc('Adwoa','GH','WGMN'); uk,uk_id=regc('Dela','GB')
  for uid in (ld_id,a_id,b_id,g_id,uk_id): sql(f"insert into push_subscriptions (user_id,endpoint_hash,endpoint,p256dh,auth,created_at) values ({uid},sha2('t186-{uid}-{X}',256),'https://push.invalid/t186/{uid}','p','a',utc_timestamp())")
  pushes=lambda uid: [json.loads(p) for p in sql(f"select o.payload from push_outbox o join push_subscriptions s on s.id=o.subscription_id where s.user_id={uid} and (o.payload like '%\"id\":\"room-%' or o.payload like '%\"id\":\"mention-%') order by o.id").split('\n') if p]
  idle=lambda: sql("update room_reads set active_at=utc_timestamp() - interval 1 hour")
  G={'network':'WNNN','cc':'GH','aud':'all'}; L={'network':'WNNN','cc':'GH'}
  # who is in
  rs=a.get(B+'/rooms').json()['rooms']; chk("a member sees her country's group, and no leaders' room", [(x['network'],x['name'],x['aud']) for x in rs if not x['place']['chapter']]==[('WNNN','Ghana','all')], rs)
  rl=ld.get(B+'/rooms').json()['rooms']; chk('the Country Lead sees both: the members\' group and the leaders\' room', sorted(x['aud'] for x in rl if x['name']=='Ghana')==['','all'], rl)
  rm=a.get(B+'/rooms/room',params=G).json()['room']; chk('the group holds every WNNN member in Ghana and her leader, nobody else', {m['id'] for m in rm['members']}>={ld_id,a_id,b_id} and not {g_id,uk_id}&{m['id'] for m in rm['members']}, [m['first_name'] for m in rm['members']])
  chk('no phone number or email is shown', not any(k in json.dumps(rm) for k in ('phone','email','example.org')))
  chk('leaders come first, with their title', rm['members'][0]['id']==ld_id and 'Country' in rm['members'][0]['title'], rm['members'][0])
  # the leaders' room stays private
  ld.post(B+'/rooms/chat',json={**L,'body':'Leaders only: budget note'})
  chk("a member cannot read the leaders' room", a.get(B+'/rooms/chat',params=L).status_code==403 and a.get(B+'/rooms/room',params=L).status_code==403 and a.post(B+'/rooms/chat',json={**L,'body':'x'}).status_code==403)
  chk('nor find its words by search or shared files', a.get(B+'/rooms/search',params={**L,'q':'budget'}).status_code==403 and a.get(B+'/rooms/media',params=L).status_code==403)
  chk('nothing from it appears in the members\' group', not any('budget' in m['body'] for m in a.get(B+'/rooms/chat',params=G).json()['messages']))
  chk('a WGMN member in Ghana cannot open the WNNN group', g.get(B+'/rooms/chat',params=G).status_code==403)
  chk('a WNNN member in the UK cannot open Ghana, and has her own diaspora group', uk.get(B+'/rooms/chat',params=G).status_code==403 and [x['name'] for x in uk.get(B+'/rooms').json()['rooms'] if not x['place']['chapter']]==['United Kingdom'], uk.get(B+'/rooms').json())
  chk('a forged state or empty audience does not open more', a.get(B+'/rooms/chat',params={**L,'state':'Ashanti'}).status_code==403 and a.get(B+'/rooms/chat',params={**L,'aud':'x'}).status_code==403)
  chk('signed out, nothing opens', requests.get(B+'/rooms/chat',params=G,headers=H).status_code==401)
  # messages, links, alerts
  idle(); r=ld.post(B+'/rooms/chat',json={**G,'body':'Welcome! Register: https://woddicrm.org and www.example.org/form'}); m1=r.json()['id']
  chk('the leader writes to everyone, with links', r.ok, r.text); chk('both members are alerted at once', len(pushes(a_id))==1 and len(pushes(b_id))==1 and r.json()['alerted']==2, r.json())
  chk('members elsewhere are not', not pushes(g_id) and not pushes(uk_id))
  p=pushes(a_id)[0]; chk('the alert opens the members\' group', p['url']=='#/rooms/r?network=WNNN&cc=GH&aud=all' and 'Efua' in p['title'] and 'Ghana (WNNN)' in p['title'], p)
  c=ld.get(B+'/rooms/chat',params=G).json(); chk('the writer sees how many phones it alerted', [m['alerted'] for m in c['messages'] if m['id']==m1]==[2]); chk('other members do not', [m['alerted'] for m in a.get(B+'/rooms/chat',params=G).json()['messages'] if m['id']==m1]==[None])
  idle(); r=a.post(B+'/rooms/chat',json={**G,'body':'Thank you Efua'}); m2=r.json()['id']; chk('a member writes, and her leader is alerted', r.ok and len(pushes(ld_id))==1, r.text)
  b.post(B+'/rooms/quiet',json={**G,'on':True}); idle(); nb=len(pushes(b_id)); a.post(B+'/rooms/chat',json={**G,'body':'one more'}); chk('a member who muted the group is not alerted', len(pushes(b_id))==nb and b.get(B+'/rooms/chat',params=G).json()['state']['quiet'] is True)
  idle(); a.post(B+'/rooms/chat',json={**G,'body':'@Yaa Gm'+X+' are you there','mentions':[b_id,uk_id]}); chk('but a mention reaches her, in French', len(pushes(b_id))==nb+1 and 'mentionnée' in pushes(b_id)[-1]['title'], pushes(b_id)[-1:])
  chk('someone outside the group cannot be mentioned', not pushes(uk_id))
  # reactions
  r=a.post(B+f'/rooms/msg/{m1}/react',json={'r':'love'}); b.post(B+f'/rooms/msg/{m1}/react',json={'r':'love'}); st=a.get(B+'/rooms/chat',params=G).json()['state']['reacts'][str(m1)]; chk('reactions are counted, one each', r.ok and st=={'love':[2,True]}, st)
  a.post(B+f'/rooms/msg/{m1}/react',json={'r':'pray'}); st=b.get(B+'/rooms/chat',params=G).json()['state']['reacts'][str(m1)]; chk('changing hers replaces it', st=={'love':[1,True],'pray':[1,False]}, st)
  chk('an unknown reaction or an outsider is refused', a.post(B+f'/rooms/msg/{m1}/react',json={'r':'<b>'}).status_code==422 and g.post(B+f'/rooms/msg/{m1}/react',json={'r':'love'}).status_code==403)
  # meetings
  at=(datetime.now(timezone.utc)+timedelta(days=2)).strftime('%Y-%m-%dT%H:%M:%SZ'); r=ld.post(B+'/rooms/meet',json={**G,'title':'January planning','at':at,'link':'https://example.org/meet'}); chk('the leader calls a meeting', r.ok, r.text); mt=r.json()['id']
  chk('a member cannot call one', a.post(B+'/rooms/meet',json={**G,'title':'x','at':at}).status_code==403)
  chk('a past date or a script link is refused', ld.post(B+'/rooms/meet',json={**G,'title':'x','at':'2020-01-01T10:00:00Z'}).status_code==422 and ld.post(B+'/rooms/meet',json={**G,'title':'x','at':at,'link':'javascript:alert(1)'}).status_code==422)
  a.post(B+f'/rooms/msg/{mt}/vote',json={'option':0}); r=b.post(B+f'/rooms/msg/{mt}/vote',json={'option':1}); chk('members say whether they will come', r.json()['poll']['counts']==[1,1], r.text)
  mm=[m for m in a.get(B+'/rooms/chat',params=G).json()['messages'] if m['id']==mt][0]; chk('the meeting carries its time and link', mm['meet']['link']=='https://example.org/meet' and mm['meet']['at'].startswith(at[:10]), mm)
  r=a.post(B+'/rooms/poll',json={**G,'question':'Which day?','options':['Sat','Sun']}); chk('any member can start a poll', r.ok, r.text)
  # minutes and shared files
  pdf=base64.b64encode(b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF').decode(); f=ld.post(B+'/files',json={'name':'Minutes January.pdf','data':'data:application/pdf;base64,'+pdf,'purpose':'room'}); chk('a document uploads', f.ok, f.text); fid=f.json()['file']['id']
  r=ld.post(B+'/rooms/chat',json={**G,'body':'Agreed: outreach on 9 January','files':[fid],'tag':'minutes'}); chk('the leader posts the minutes', r.ok, r.text); chk('a member cannot post minutes', a.post(B+'/rooms/chat',json={**G,'body':'x','tag':'minutes'}).status_code==403)
  md=a.get(B+'/rooms/media',params=G).json(); chk('minutes, documents and links are collected for the group', len(md['minutes'])==1 and md['minutes'][0]['files'][0]['id']==fid and any(l['url']=='https://woddicrm.org' for l in md['links']), md)
  chk('a member opens the document; someone outside cannot', a.get(B+f'/files/{fid}').ok and uk.get(B+f'/files/{fid}').status_code in (403,404) and g.get(B+f'/files/{fid}').status_code in (403,404))
  chk('search finds words in the group', [x['by'].split()[0] for x in a.get(B+'/rooms/search',params={**G,'q':'outreach'}).json()['found']]==['Efua'])
  # seen
  a.get(B+'/rooms/chat',params=G); b.get(B+'/rooms/chat',params=G); r=ld.get(B+f'/rooms/msg/{m1}/seen').json(); chk('the writer sees who has read it', {x['id'] for x in r['seen']}=={a_id,b_id} and r['of']>=2, r)
  chk('a member cannot see who read someone else\'s message', a.get(B+f'/rooms/msg/{m1}/seen').status_code==403)
  before=ld.get(B+f'/rooms/msg/{m1}/seen').json()['of']; hq.get(B+'/rooms/chat',params=G); r=ld.get(B+f'/rooms/msg/{m1}/seen').json(); chk('HQ reading the group is not counted', len(r['seen'])==2 and r['of']==before and hq_id not in [x['id'] for x in r['seen']], r)
  # moderation
  chk('a member cannot pin, mute, lock or delete another\'s message', a.post(B+f'/rooms/msg/{m1}/pin',json={'on':True}).status_code==403 and a.post(B+'/rooms/mute',json={**G,'user_id':b_id,'days':1}).status_code==403 and a.post(B+'/rooms/mode',json={**G,'mode':'announce'}).status_code==403 and a.post(B+f'/rooms/msg/{m1}/remove',json={}).status_code==403)
  chk('the Country Lead pins and sets "only leaders"', ld.post(B+f'/rooms/msg/{m1}/pin',json={'on':True}).ok and ld.post(B+'/rooms/mode',json={**G,'mode':'announce'}).ok)
  chk('then members read but cannot write', a.post(B+'/rooms/chat',json={**G,'body':'x'}).status_code==403 and a.get(B+'/rooms/chat',params=G).json()['state']['can_post'] is False); ld.post(B+'/rooms/mode',json={**G,'mode':'open'})
  r=ld.post(B+f'/rooms/msg/{m2}/remove',json={}); s2=a.get(B+'/rooms/chat',params={**G,'after':10**11}).json()['state']; chk('a removed message disappears on open screens too', r.ok and m2 in s2['gone'], s2['gone'])
  # paging
  for i in range(85): sql(f"insert into room_msgs (room,room_net,room_place,kind,user_id,body,created_at) values ('WNNN:GH#all','WNNN','{{\"cc\":\"GH\",\"state\":\"\",\"lga\":\"\",\"comm\":\"\",\"aud\":\"all\",\"chapter\":0}}','chat',{a_id},'bulk {i}',utc_timestamp())")
  c=a.get(B+'/rooms/chat',params=G).json(); o=a.get(B+'/rooms/chat',params={**G,'before':c['messages'][0]['id']}).json(); chk('earlier messages load when asked', c['more'] and len(c['messages'])==80 and o['messages'] and o['messages'][-1]['id']<c['messages'][0]['id'])
  l=a.get(B+'/rooms/chat',params={**G,'after':c['messages'][-1]['id'],'light':1}).json(); chk('the frequent check is light when nothing is new', l['messages']==[] and 'state' not in l, l)
  # inviting
  r=a.get(B+'/rooms/invite',params=G).json(); chk('a member shares her own registration link', r['path'].startswith('#/r/') and r['name']=='WNNN Ghana', r); r=ld.get(B+'/rooms/invite',params=G).json(); chk('a leader shares the open registration page', r['path']=='', r)
  # welcome line
  requests.get(B+'/cron?key=t186'); sql("update app_settings set v='2020-01-01 00:00:00' where k='room_welcome_since'"); nw,nw_id=regc('Abena','GH'); requests.get(B+'/cron?key=t186'); requests.get(B+'/cron?key=t186'); time.sleep(1)
  j=sql(f"select room,count(*) from room_msgs where kind='sys' and user_id={nw_id} group by room"); chk('a new member is introduced once, in her country\'s group', j=='WNNN:GH#all\t1', j or sql("select v from app_settings where k='room_welcome_since'")); chk('she opens the group straight after registering', nw.get(B+'/rooms/chat',params=G).ok)
  # chapter group
  sql(f"insert into chapters (code,network,country_code,state_region,lga,community,name,status,created_at) values ('T{X}','WNNN','GH','Ashanti','Kumasi','Bantama','Bantama Chapter 1','active',utc_timestamp())"); ch=int(sql(f"select id from chapters where code='T{X}'")); sql(f"update users set chapter_id={ch} where id={a_id}")
  C={'network':'WNNN','cc':'GH','aud':'all','chapter':ch}; r=a.post(B+'/rooms/chat',json={**C,'body':'Hello chapter'}); chk('a member writes in her chapter\'s group', r.ok, r.text); chk('she sees both groups in her list', {x['name'] for x in a.get(B+'/rooms').json()['rooms']}=={'Ghana','Bantama Chapter 1'})
  chk('a member of no chapter cannot open it; the Country Lead can, and moderates it', b.get(B+'/rooms/chat',params=C).status_code==403 and ld.get(B+'/rooms/chat',params=C).json()['state']['can_moderate'] is True)
  # HQ
  h=hq.get(B+'/hq/rooms').json(); ks={x['key']:x for x in h['rooms']}; chk('HQ lists the members\' group and the leaders\' room, Africa and diaspora', all(k in ks for k in ('WNNN:GH#all','WNNN:GH:::','WNNN:GB#all')), list(ks)); chk('and reads every conversation', len(hq.get(B+'/rooms/chat',params=G).json()['messages'])==80)
  chk('HQ sees a chapter group once something is said', f'WNNN#ch{ch}' in ks and ks[f'WNNN#ch{ch}']['url'].endswith(f'chapter={ch}&aud=all'), ks.get(f'WNNN#ch{ch}'))
  # suspended
  sql(f"update users set status='suspended' where id={b_id}"); chk('a suspended member loses the group', not b.get(B+'/rooms/chat',params=G).ok)
  # many people at once
  import concurrent.futures as cf
  vals=','.join(f"('bulk{i}.{X}@example.org','B{i}','T','WNNN','GH','member','active',utc_timestamp())" for i in range(800)); sql(f"insert into users (email,first_name,last_name,network,country_code,role,status,created_at) values {vals}"); sql(f"insert into push_subscriptions (user_id,endpoint_hash,endpoint,p256dh,auth,created_at) select id,sha2(concat('b',id),256),'https://push.invalid/b','p','a',utc_timestamp() from users where email like 'bulk%.{X}@example.org'")
  t0=time.time(); r=ld.post(B+'/rooms/chat',json={**G,'body':'To everyone'}); dt=time.time()-t0; chk(f'a message to more than 800 people is stored and queued quickly ({dt:.1f}s)', r.ok and r.json()['alerted']>=800, r.text)
  chk('WDOS reports the build in the code', requests.get(B+'/config').json().get('build')==__import__('re').search(r"WDOS_BUILD = '([^']+)'", open('/home/claude/wdos-php/lib/core.php').read()).group(1))
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
