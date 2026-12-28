# v109.136: the approved WODDI HQ staff roles (areas, designation, reporting line, the role card), HQ replies signed with the
# sender's name and designation, every leader reporting to the level directly above her, detailed AI minutes with a branded PDF,
# and meeting recordings kept in parts under 20 MB. Synthetic data only.
import requests, subprocess, time, json, os, base64
src=open('/home/claude/t185.py').read(); head=src[:src.index("  sc,sc_id=reg(")].split('\ntry:\n')
exec(head[0].replace('ADMIN_KEY=t185','ADMIN_KEY=t187'))
try:
  exec('if 1:\n'+head[1])
  # ---------------- staff roles
  def staff(first,last):
    r=hq.post(B+'/hq/staff',json={'first_name':first,'last_name':last,'email':f'{first.lower()}.{X}@staff.example.org','designation':'','send_invite':False}); assert r.ok,r.text
    j=r.json(); return j['id'] if 'id' in j else int(sql(f"select id from users where email='{first.lower()}.{X}@staff.example.org'")), j.get('temporary_password')
  sql("update users set staff_role=NULL, reports_to_role=NULL")
  lid,lpw=staff('Laurel','Ranjo'); eid,epw=staff('Ekene','Vivian Ezekeke'); fid,fpw=staff('Fatima','Tijjani Ahmed'); oid,opw=staff('Random','Person')
  sql(f"update users set must_change_password=0 where email like '%.{X}@staff.example.org'")      # as after her first sign-in
  d=hq.get(B+'/hq/staff/structure').json(); R={r['key']:r for r in d['roles']}
  chk('the ten approved roles are listed, without Deborah', len(d['roles'])==10 and not any('Deborah' in r['name'] for r in d['roles']) and R['wgmn_lead']['designation']=='WGMN Team Lead', [r['key'] for r in d['roles']])
  chk('logins are suggested by name', lid in R['admin_head']['suggest'] and eid in R['admin_ops']['suggest'] and fid in R['wgmn_lead']['suggest'], (R['admin_head']['suggest'],R['admin_ops']['suggest']))
  chk('a login on no list is not suggested anywhere', not any(oid in r['suggest'] for r in d['roles']))
  r=hq.post(B+'/hq/staff/structure',json={'assign':{lid:'admin_head',eid:'admin_ops',fid:'wgmn_lead'}}); chk('the super administrator saves the structure', r.ok and r.json()['changed']==3, r.text)
  row=sql(f"select staff_role,designation,hq_features from users where id={eid}").split('\t')
  chk('the login takes the role\'s designation and areas', row[0]=='admin_ops' and row[1]=='Administrative Operations Officer (HQ)' and row[2]=='members,tasks,communications,library,documents', row)
  e=login(f'ekene.{X}@staff.example.org',epw)
  chk('she is refused areas outside her role, by the server', e.get(B+'/hq/cases').status_code==403 and e.get(B+'/hq/seat-tracker').status_code==403, e.get(B+'/hq/cases').status_code)
  chk('and opens the areas of her role', e.get(B+'/messages').ok and e.get(B+'/tasks').ok)
  chk('she cannot change the structure', e.post(B+'/hq/staff/structure',json={'assign':{eid:'founder'}}).status_code==403)
  me=e.get(B+'/hq/me/role').json()['role']
  chk('her dashboard shows her role, duties and what to watch', me['designation']=='Administrative Operations Officer (HQ)' and len(me['duties'])==4 and len(me['measures'])==4, me)
  chk('and whom she reports to, by name', me['reports_to']['key']=='admin_head' and me['reports_to']['people'][0]['name']=='Laurel Ranjo', me['reports_to'])
  chk('her pages are only those her login opens', all(not p['href'].startswith('#/cases') for p in me['pages']) and any(p['href']=='#/messages' for p in me['pages']), me['pages'])
  l=login(f'laurel.{X}@staff.example.org',lpw); lr=l.get(B+'/hq/me/role').json()['role']
  chk('the head sees who reports to her', any(t['key']=='admin_ops' and t['people'][0]['name'].startswith('Ekene') for t in lr['team']), lr['team'])
  hq.post(B+'/hq/staff/structure',json={'reports_to':{'admin_ops':'field_head'}}); chk('HQ can change a reporting line', e.get(B+'/hq/me/role').json()['role']['reports_to']['key']=='field_head')
  hq.post(B+'/hq/staff/structure',json={'reports_to':{'admin_ops':'admin_head'}}); chk('and change it back', e.get(B+'/hq/me/role').json()['role']['reports_to']['key']=='admin_head')
  chk('an unknown role is refused', hq.post(B+'/hq/staff/structure',json={'assign':{oid:'store_keeper'}}).status_code==422)
  chk('a login with no role sees no role card', login(f'random.{X}@staff.example.org',opw).get(B+'/hq/me/role').json()['role'] is None)
  # ---------------- replies carry name and designation
  ms,ms_id=reg('Ama')
  r=ms.post(B+'/messages',json={'subject':'Help with my report','body':'I cannot find the monthly report.','category':'support'}); chk('a member writes to HQ', r.ok, r.text); tid=r.json().get('id') or int(sql(f"select max(id) from threads where user_id={ms_id}"))
  r=e.post(B+f'/messages/{tid}/reply',json={'body':'Open My reports and press Start monthly report.'}); chk('a staff member answers from her dashboard', r.ok, r.text)
  mm=ms.get(B+f'/messages/{tid}').json()['messages'][-1]
  chk('the member sees the name and designation of who answered', mm['sender_title']==f'Ekene Vivian Ezekeke, Administrative Operations Officer (HQ), WODDI HQ', mm)
  time.sleep(2); mail=''
  for _ in range(10):
    mail=''.join(l for l in (open('/tmp/aimock-mail.jsonl').read().splitlines() if os.path.exists('/tmp/aimock-mail.jsonl') else []) if f'{X}@example.org' in l and 'Help with my report' in l)
    if mail: break
    ms.get(B+'/notifications'); time.sleep(1)
  chk('the email says who wrote it, with her designation', 'Administrative Operations Officer (HQ)' in mail and 'Ekene Vivian Ezekeke' in mail, mail[:300])
  nt=sql(f"select body from notifications where user_id={ms_id} and kind='message' order by id desc limit 1"); chk('so does the notification', nt.startswith('Ekene Vivian Ezekeke, Administrative Operations Officer (HQ)'), nt)
  th=e.post(B+'/dm/send',json={'audience':{'people':[ms_id]},'body':'Hello Ama, did it work?'})
  dt=int(sql(f"select id from dm_threads where (lo_id={eid} and hi_id={ms_id}) or (lo_id={ms_id} and hi_id={eid})") or 0)
  if dt:
    sql("update dm_batches set undo_until=utc_timestamp() - interval 1 minute")
    e.post(B+f'/dm/{dt}/reply',json={'body':'One more thing.'}); sql("update dm_batches set undo_until=utc_timestamp() - interval 1 minute")
    dm=ms.get(B+f'/dm/{dt}').json()['messages']; chk('a private message from HQ is signed the same way', all(m['sender_title']==f'Ekene Vivian Ezekeke, Administrative Operations Officer (HQ), WODDI HQ' for m in dm if m['sender_id']==eid) and dm, dm)
  else: chk('a private message thread was made', False, th.text[:300])
  mr=ms.post(B+'/messages/'+str(tid)+'/reply',json={'body':'Thank you'}); mine=ms.get(B+f'/messages/{tid}').json()['messages'][-1]
  chk('a member\'s own message carries no HQ signature', mine['sender_title'] is None, mine)
  # ---------------- every level reports to the level directly above
  sql("update seats set ends_at=utc_timestamp() - interval 10 day where ends_at is null")
  cr,cr_id=reg('Cora'); sc,sc_id=reg('Sade'); ss,ss_id=reg('Sola'); lg,lg_id=reg('Lola'); wd,wd_id=reg('Wura'); aw,aw_id=reg('Awa'); ch,ch_id=reg('Chi')
  seat(cr_id,'country_rep',ng); seat(sc_id,'state_coordinator',ak); seat(ss_id,'state_secretary',ak); seat(lg_id,'district_coordinator',ak,area_label='Uyo')
  seat(wd_id,'cluster_coordinator',ak,area_label='Etoi 1',lga='Uyo'); seat(aw_id,'assistant_cluster_coordinator',ak,area_label='Etoi 1',lga='Uyo')
  chap=int(sql(f"select id from chapters where network='WGMN' and lga='Uyo' and community='Etoi 1' order by id limit 1") or 0)
  if not chap: hq.post(B+'/chapters',json={'network':'WGMN','country':'NG','state_region':'Akwa Ibom','lga':'Uyo','community':'Etoi 1','name':'Etoi WGMN '+X,'confirm':True}); chap=int(sql(f"select id from chapters where network='WGMN' and lga='Uyo' and community='Etoi 1' order by id limit 1") or 0)
  seat(ch_id,'chapter_lead',ak,chapter_id=chap)
  up=lambda s: (s.get(B+'/leader/dashboard').json().get('reports_to') or {}).get('first_name')
  chk('the chapter leader reports to her ward or cluster leader', up(ch)=='Wura', up(ch))
  chk('the assistant reports to the principal of her own place', up(aw)=='Wura', up(aw))
  chk('the cluster leader reports to her LGA leader', up(wd)=='Lola', up(wd)); chk('the LGA leader to her state leader, not the state secretary', up(lg)=='Sade', up(lg))
  chk('the state secretary to her state leader', up(ss)=='Sade', up(ss)); chk('the state leader to her country leader', up(sc)=='Cora', up(sc)); chk('the country leader to WODDI HQ', up(cr) is None)
  rep=lambda s: [u for u in s.get(B+'/reporting').json().get('units',[])] if False else s.get(B+'/reporting').json()
  rj=json.dumps(wd.get(B+'/reporting/home').json()); chk('the ward leader now files a monthly report, to her LGA leader', 'Lola' in rj, rj[:400])
  rj=json.dumps(ch.get(B+'/reporting/home').json()); chk('the chapter leader\'s report goes to the ward leader', 'Wura' in rj, rj[:400])
  hq.post(B+f'/hq/members/{wd_id}/seat',json={'vacate':True}); chk('when the ward seat is vacant, the chapter reports to the next level up', up(ch)=='Lola', up(ch))
  on=ch.get(B+'/onboarding').json(); chk('onboarding names the person she reports to first', on['reports_to'] and on['reports_to'][0]['name'].startswith('Lola'), on['reports_to'])
  # ---------------- detailed minutes and the PDF
  sql("insert into privacy_switches (feature,country_code,state,updated_at) values ('ai_minutes','','on',utc_timestamp()),('recording','','on',utc_timestamp()) on duplicate key update state='on'")
  iso=lambda t: time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(t)); t0=time.time()+600
  r=hq.post(B+'/hq/live',json={'title':'Lagos outreach planning '+X,'kind':'video','agenda':'1. Outreach date','starts_at':iso(t0),'ends_at':iso(t0+3600),'audience':['leaders:WGMN']})
  chk('HQ schedules a WDOS Live meeting', r.ok, r.text[:300]); M=r.json()['meeting']; mid=M['id']; code=M['code']
  hj=hq.post(B+f'/live/r/{code}/join',json={'device':'hqdev'}).json(); LH={'X-WDOS':'1','X-Live':hj['token']}; pid=hj['pid']
  hq.post(B+f'/live/r/{code}/host',headers=LH,json={'action':'unlock'})
  sql(f"insert into live_transcript (meeting_id,participant_id,name,at_ms,text,created_at) values ({mid},{pid},'Ada',5000,'The outreach will be on 10 January in Ikeja.',utc_timestamp()),({mid},{pid},'Bisi',9000,'Who pays for transport? The venue holds 200 people.',utc_timestamp())")
  # recording in parts
  rr=hq.post(B+f'/live/r/{code}/record',json={'on':1,'mime':'video/webm'},headers=LH); chk('recording starts as part 1, with its size limit', rr.ok and rr.json().get('part')==1 and rr.json().get('max_mb')==18.5, rr.text[:300])
  r1=rr.json().get('id'); big=b'\x1a'*(9*1048576)
  p0=requests.post(B+f'/live/r/{code}/record/{r1}/piece?seq=0',data=big,headers={**LH,'Content-Type':'application/octet-stream'},cookies=hq.cookies)
  p1=requests.post(B+f'/live/r/{code}/record/{r1}/piece?seq=1',data=big,headers={**LH,'Content-Type':'application/octet-stream'},cookies=hq.cookies)
  p2=requests.post(B+f'/live/r/{code}/record/{r1}/piece?seq=2',data=b'\x1a'*(2*1048576),headers={**LH,'Content-Type':'application/octet-stream'},cookies=hq.cookies)
  chk('the server refuses anything that would take a part past 19.5 MB', p0.ok and p1.ok and p2.status_code==413, (p0.status_code,p1.status_code,p2.status_code))
  rn=hq.post(B+f'/live/r/{code}/record',json={'on':1,'next_part':1,'mime':'video/webm'},headers=LH); chk('the next part begins without stopping the recording', rn.ok and rn.json().get('part')==2, rn.text[:300])
  hq.post(B+f'/live/r/{code}/record',json={'on':0},headers=LH)
  recs=hq.get(B+f'/live/{mid}/recordings').json()['recordings']; chk('the parts are listed in order, each under 20 MB', [x['part'] for x in recs]==[1] and all(x['mb']<20 for x in recs), recs)
  chk('the first part is closed as done', sql(f"select status from live_recordings where id={r1}")=='done')
  sql(f"update live_meetings set started_at=utc_timestamp() - interval 40 minute where id={mid}"); hq.post(B+f'/live/r/{code}/host',headers=LH,json={'action':'end'})
  for _ in range(40):
    if sql(f"select minutes_status from live_meetings where id={mid}")=='ready': break
    time.sleep(0.5)
  md=sql(f"select minutes_md from live_meetings where id={mid}")
  chk('the minutes record each speaker\'s contribution', '## Proceedings' in md and '- Ada said the outreach will be on 10 January in Ikeja.' in md and '**Ada:** Ada said' not in md, md[:800])
  chk('the check adds what the first pass left out', 'Bisi said the venue holds 200 people.' in md, md)
  chk('decisions name who made them, actions are in a table with owner and due date', '1. Hold the Lagos outreach on 10 January. (Ada)' in md and '| Ada | Prepare the budget | Not set |' in md, md)
  chk('questions carry who asked and who answered', '**Bisi asked:** Who pays for transport? **Answer (Ada):** HQ will.' in md, md)
  chk('announcements, figures and the opening are kept', '## Announcements' in md and '## Figures, dates and places mentioned' in md and '## Opening' in md)
  chk('attendance comes before the proceedings', md.index('## Attendance') < md.index('## Proceedings'))
  pd=hq.get(B+f'/live/{mid}/minutes.pdf'); chk('the minutes download as a PDF', pd.ok and pd.content[:5]==b'%PDF-' and 'application/pdf' in pd.headers.get('Content-Type',''), (pd.status_code,pd.text[:200]))
  open('/tmp/t187-minutes.pdf','wb').write(pd.content)
  txt=subprocess.run(['pdftotext','-layout','/tmp/t187-minutes.pdf','-'],capture_output=True,text=True).stdout
  chk('the PDF carries the proceedings, the action table and the full transcript', 'Proceedings' in txt and 'Prepare the budget' in txt and 'Annex: the full transcript' in txt and 'The venue holds 200 people' in txt, txt[:600])
  chk('the PDF has the round WODDI logo on its pages', '240   240' in subprocess.run(['pdfimages','-list','/tmp/t187-minutes.pdf'],capture_output=True,text=True).stdout)
  out,out_id=reg('Ota'); chk('someone not invited cannot download it', out.get(B+f'/live/{mid}/minutes.pdf').status_code==403)
  chk('signed out, nothing opens', requests.get(B+f'/live/{mid}/minutes.pdf').status_code==401)
finally:
  os.killpg(os.getpgid(srv.pid),15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
