# v109.138 (Azeez, 30 Dec 2026): HQ staff chat and calls; every role on the forms and no leader activation days; partner outreach emails with
# tracking, answers and opt-out; the M&E dashboard and leader learning; one joined video per meeting, the recap and the shorter minutes.
# Synthetic people and organisations only.
import requests, subprocess, time, json, os, base64, re
src=open('/home/claude/t185.py').read(); head=src[:src.index("  sc,sc_id=reg(")].split('\ntry:\n')
exec(head[0].replace('ADMIN_KEY=t185','ADMIN_KEY=t189'))
MAIL='/tmp/aimock-mail.jsonl'
def mails(pred):
  return [json.loads(l) for l in (open(MAIL).read().splitlines() if os.path.exists(MAIL) else []) if pred(l)]
try:
  exec('if 1:\n'+head[1])
  def staff(first,last,role):
    r=hq.post(B+'/hq/staff',json={'first_name':first,'last_name':last,'email':f'{first.lower()}.{X}@staff.example.org','designation':'','send_invite':False}); assert r.ok,r.text
    j=r.json(); uid=j['id'] if 'id' in j else int(sql(f"select id from users where email='{first.lower()}.{X}@staff.example.org'"))
    if role: assert hq.post(B+'/hq/staff/structure',json={'assign':{uid:role}}).ok
    sql(f"update users set must_change_password=0 where id={uid}"); return uid, j.get('temporary_password')
  sql("update users set staff_role=NULL, reports_to_role=NULL")
  cid,cpw=staff('Catherine','Odum','me_officer'); kid,kpw=staff('Ekene','Vivian Ezekeke','admin_ops'); rid_,rpw=staff('Random','Person','')
  cat=login(f'catherine.{X}@staff.example.org',cpw); ek=login(f'ekene.{X}@staff.example.org',kpw); rnd=login(f'random.{X}@staff.example.org',rpw)

  # ---------------- 1. staff chat, files, calls
  d=cat.get(B+'/hq/staffchat').json(); me=[s for s in d['staff'] if s['id']==kid]
  chk('HQ staff see each other in Staff chat, with designation', me and me[0].get('designation')=='Administrative Operations Officer (HQ)', me)
  th=cat.post(B+'/hq/staffchat/open',json={'user_id':kid}).json()['thread_id']
  fl=cat.post(B+'/files',json={'name':'M&E plan.csv','data':'data:text/csv;base64,'+base64.b64encode(b'Month,Visits\nJanuary,12\n').decode(),'purpose':'staffchat'})
  chk('a file is uploaded for the chat', fl.ok, fl.text[:200]); fid=fl.json()['file']['id']
  u0=ek.get(B+'/hq/staffchat/unread').json()['unread']
  r=cat.post(B+f'/hq/staffchat/t/{th}',json={'body':'Here is the plan: https://thewoddi.org/plan','files':[fid]})
  chk('she sends a message with a link and a file; Ekene is told', r.ok and r.json()['told']==1, r.text)
  chk('Ekene has one more unread', ek.get(B+'/hq/staffchat/unread').json()['unread']==u0+1)
  t=ek.get(B+f'/hq/staffchat/t/{th}').json(); m=t['messages'][-1]
  chk('Ekene reads it, with the file to open or download', m['body'].startswith('Here is the plan') and m['files'] and m['files'][0]['id']==fid, m)
  chk('then it is read', ek.get(B+'/hq/staffchat/unread').json()['unread']==u0)
  chk('the file opens for Ekene', ek.get(B+f'/files/{fid}').ok)
  chk('but not for staff outside the conversation', rnd.get(B+f'/files/{fid}').status_code in (403,404) and rnd.get(B+f'/hq/staffchat/t/{th}').status_code in (403,404), rnd.get(B+f'/files/{fid}').status_code)
  sh=ek.get(B+'/hq/staffchat/shared').json(); chk('the archive lists the file and the link', any(f['id']==fid for f in sh['files']) and any('thewoddi.org/plan' in l['url'] for l in sh['links']), sh)
  pr=ek.get(B+f'/hq/staffchat/person/{cid}').json()['person']; chk('her profile shows her designation and duties', 'Monitoring' in pr.get('designation','') and pr['role']['duties'], pr)
  team=cat.get(B+'/hq/staffchat').json()['team']['id']; chk('the team conversation reaches all HQ staff', cat.post(B+f'/hq/staffchat/t/{team}',json={'body':'Good morning team'}).json()['told']>=2)
  mem,mem_id=reg('Gchat'); chk('a member cannot open staff chat', mem.get(B+'/hq/staffchat').status_code==403)
  vc=cat.post(B+'/calls',json={'to':kid,'video':1}); chk('HQ staff can ring each other, with video', vc.ok and sql(f"select video from voice_calls where caller_id={cid} order by id desc limit 1")=='1', vc.text[:200])

  # ---------------- 2. every role on the forms, no activation days
  pos=[p['code'] for p in requests.get(B+'/positions').json()['positions']]
  chk('the registration form offers every role', all(c in pos for c in ['campus_ambassador','chapter_secretary','country_secretary','city_coordinator','assistant_chapter_lead','cluster_secretary']) and len(pos)==int(sql("select count(*) from positions")), pos)
  vr=[p['code'] for p in requests.get(B+'/public/volunteer-roles').json()['roles']]; chk('so does the volunteer form', set(vr)==set(pos))
  chk('the form notice speaks of appointment, not activation', 'appoints you' in requests.get(B+'/positions').json()['notice'])
  chk('the config says there is no leader activation', requests.get(B+'/config').json().get('leader_activation') is False)
  sql("insert into policy_rules (rule_key,value,updated_at) values ('leader_activation','on',utc_timestamp()) on duplicate key update value='on'")
  chk('even an old "on" setting brings no activation back', subprocess.run(['php','-r',"require '/home/claude/wdos-php/lib/journey_fns.php'; echo act_direct_on() ? 'yes' : 'no';"],capture_output=True,text=True).stdout.strip().endswith('yes'))
  sql("delete from policy_rules where rule_key='leader_activation'")

  # ---------------- 3. partner outreach
  chk('M&E has no outreach area', cat.get(B+'/hq/outreach').status_code==403)
  sql("delete from outreach_clicks; delete from outreach_responses; delete from outreach_notes; delete from outreach_sends; delete from outreach_campaigns; delete from outreach_orgs")
  rows=[{'list':'Directory','country':'Ghana','name':'Ghana Women Test Association '+X,'email':f'gh.{X}@org.example.org','fit':'Both','research':'Verified'},
        {'list':'Directory','country':'Senegal','name':'Association des Femmes Test '+X,'email':f'sn.{X}@org.example.org','fit':'WGMN','research':'Verified'},
        {'list':'Directory','country':'Egypt','name':'Egypt Young Women Test '+X,'email':f'eg.{X}@org.example.org','fit':'WNNN','research':'Verified'},
        {'list':'Directory','country':'Ghana','name':'Ghana Women Test Association '+X,'email':f'gh.{X}@org.example.org','fit':'Both'},
        {'list':'Directory','country':'Kenya','name':'No Address Org '+X,'email':'not-an-email'}]
  im=hq.post(B+'/hq/outreach/import',json={'rows':rows}).json(); chk('the contacts import, once each', im['added']==4 and im['updated']==1, im)
  lg_={r[0]:r[1] for r in [l.split('\t') for l in sql(f"select country, lang from outreach_orgs where name like '%{X}'").split('\n')]}
  chk('each organisation gets her working language', lg_.get('Senegal')=='fr' and lg_.get('Egypt')=='ar' and lg_.get('Ghana')=='en', lg_)
  pv=hq.get(B+'/hq/outreach/preview?lang=fr').json()['html']; pe=hq.get(B+'/hq/outreach/preview?lang=en').json()['html']; pa=hq.get(B+'/hq/outreach/preview?lang=ar').json()['html']
  chk('the email spells out every acronym', all(x in pe for x in ['Women of Divine Destiny Initiative','WODDI Good Mother Network','WODDI Nurture Next-Gen Network','WODDI Digital Operating System']), pe[:500])
  chk('it carries the four registration links and the round logos', pe.count('docs.google.com/forms')>=4 and 'wgmn-disc-160.png' in pe and 'wnnn-disc-160.png' in pe and 'woddi-disc-160.png' in pe)
  chk('it names the countries WODDI is in, or says where it is growing when none is counted yet', ('Nigeria' in pe) if hq.get(B+'/hq/outreach/preview?lang=en').json()['reach'] else '197' in pe, pe[:200])
  chk('French and Arabic versions; Arabic right to left', 'Bonjour' in pv or 'Madame' in pv or 'réseau' in pv.lower(), pv[:300]); chk('Arabic is right to left', 'dir="rtl"' in pa)
  au=hq.post(B+'/hq/outreach/audience',json={'audience':{}}).json(); chk('only organisations with an address are reached', au['count']==3, au)
  cp=hq.post(B+'/hq/outreach/campaigns',json={'title':'Partner invitation '+X,'reply_to':f'partners.{X}@thewoddi.example.org','per_hour':60,'audience':{}}).json(); camp=cp['id']
  chk('a campaign is prepared as a draft; nothing is sent', cp['recipients']==3 and not mails(lambda l: f'.{X}@org.example.org' in l), cp)
  tt=hq.post(B+f'/hq/outreach/campaigns/{camp}/test',json={'email':f'tester.{X}@example.org','lang':'fr'}); time.sleep(0.5)
  chk('a test goes to the address HQ gives, marked as a test', tt.ok and mails(lambda l: f'tester.{X}@example.org' in l and '[TEST]' in l), tt.text[:200])
  chk('starting needs a confirmation', hq.post(B+f'/hq/outreach/campaigns/{camp}/start',json={}).status_code==422)
  chk('with it, sending starts', hq.post(B+f'/hq/outreach/campaigns/{camp}/start',json={'confirm':True}).ok)
  for _ in range(6):
    hq.post(B+'/hq/outreach/sync',json={});
    if sql(f"select count(*) from outreach_sends where campaign_id={camp} and status='sent'")=='3': break
    time.sleep(1)
  sent=mails(lambda l: f'.{X}@org.example.org' in l)
  chk('the three organisations are emailed', len(sent)==3, len(sent))
  sn=[m for m in sent if m['to'][0]['email']==f'sn.{X}@org.example.org'][0]
  chk('each email is tracked: open picture, tracked links, opt-out header and tags', '/api/t/po/' in sn['htmlContent'] and '/api/t/pc/' in sn['htmlContent'] and 'List-Unsubscribe' in sn['headers'] and 'wdos-outreach' in sn['tags'] and sn['replyTo']['email']==f'partners.{X}@thewoddi.example.org', sn.get('headers'))
  chk('the Senegal email is in French', sn['subject'] and not sn['subject'].startswith('Invitation to partner'), sn['subject'])
  tok=sn['headers']['X-WDOS-Token']; O=B.rsplit('/api',1)[0]
  requests.get(B+f'/t/po/{tok}.gif'); chk('the open is counted', sql(f"select opens from outreach_sends where token='{tok}'")=='1')
  cl=requests.get(B+f'/t/pc/{tok}/wgmn_lead',allow_redirects=False); chk('a link click is counted and goes to the form', cl.status_code==302 and 'docs.google.com/forms' in cl.headers['Location'] and sql(f"select link from outreach_clicks k join outreach_sends s on s.id=k.send_id where s.token='{tok}'")=='wgmn_lead', cl.headers)
  pp=requests.get(B+f'/public/partner/{tok}',headers=H).json(); chk('the response page knows the organisation and her language', pp['org']['name'].startswith('Association des Femmes') and pp['lang']=='fr' and 'partner' in pp['choices'], pp)
  chk('an answer needs a contact name', requests.post(B+f'/public/partner/{tok}',json={'choice':'partner'},headers=H).status_code==422)
  ans=requests.post(B+f'/public/partner/{tok}',json={'choice':'partner','contact_name':'Awa Test','contact_role':'Director','email':f'awa.{X}@org.example.org','message':'We would like to talk.'},headers=H)
  chk('the organisation answers; HQ is told', ans.ok and sql(f"select count(*) from notifications where user_id={hq_id} and title like 'Association des Femmes Test {X}%answered%'")=='1', ans.text)
  chk('her status becomes interested', sql(f"select status from outreach_orgs where email='sn.{X}@org.example.org'")=='interested')
  gt=[m for m in sent if m['to'][0]['email']==f'gh.{X}@org.example.org'][0]['headers']['X-WDOS-Token']
  chk('an organisation can ask not to be written to', requests.post(B+f'/public/partner/{gt}/optout',json={},headers=H).ok and sql(f"select status from outreach_orgs where email='gh.{X}@org.example.org'")=='opted_out')
  chk('and is left out of the next audience', hq.post(B+'/hq/outreach/audience',json={'audience':{}}).json()['count']==2)
  egt=[m for m in sent if m['to'][0]['email']==f'eg.{X}@org.example.org'][0]['headers']['X-WDOS-Token']
  sql(f"update outreach_sends set message_id='<m-eg-{X}@mock>' where token='{egt}'")
  json.dump([{'messageId':f'<m-eg-{X}@mock>','event':'hardBounces','reason':'550 mailbox does not exist','date':'2026-12-30T10:00:00+01:00'}],open('/tmp/brevo_outreach_events.json','w'))
  hq.post(B+'/hq/outreach/sync',json={}); os.remove('/tmp/brevo_outreach_events.json')
  chk('a bounce is recorded with its reason', sql(f"select concat(status,'|',bounce,'|',error) from outreach_sends where token='{egt}'")=='failed|hardBounces|550 mailbox does not exist')
  oid=sql(f"select id from outreach_orgs where email='sn.{X}@org.example.org'")
  chk('HQ records a reply that came by email', hq.post(B+f'/hq/outreach/orgs/{oid}/note',json={'kind':'reply','note':'They wrote back to say yes.'}).ok and sql(f"select replied_at is not null from outreach_sends where token='{tok}'")=='1')
  st=hq.get(B+f'/hq/outreach/campaigns/{camp}').json()['campaign']['stats']
  chk('the campaign shows sent, opened, clicked, answered, replied and failed', st['sent']==2 and st['failed']==1 and st['failed_any']==1 and st['opened']==1 and st['clicked']==1 and st['responded']==1 and st['replied']==1, st)
  csv_=hq.get(B+f'/hq/outreach/campaigns/{camp}/export.csv'); chk('the campaign downloads for Excel', csv_.ok and 'Association des Femmes Test' in csv_.text and 'We would like to partner with WODDI' in csv_.text)
  chk('a made-up token opens nothing', requests.get(B+'/public/partner/'+'0'*24,headers=H).status_code==404)

  # ---------------- 4. the M&E dashboard and leader learning
  ld,ld_id=reg('Glearn'); seat(ld_id,'state_coordinator',ak)
  mn=cat.get(B+'/hq/mne').json(); chk('Catherine opens the M&E dashboard', 'leaders' in mn and mn['leaders']['total']>=1 and len(mn['trend'])==6, str(mn)[:300])
  base="from seats s join users u on u.id=s.user_id join positions p on p.code=s.position_code join org_units o on o.id=s.org_unit_id where s.ends_at is null and u.status='active' and s.dashboard_hidden=0 and u.is_demo=0"
  chk('its leader count is the database count', mn['leaders']['total']==int(sql(f"select count(distinct s.user_id) {base}")), (mn['leaders']['total']))
  chk('filters to a network and a level work', cat.get(B+'/hq/mne?network=WNNN&level=chapter').ok)
  chk('the exports download', all(cat.get(B+f'/hq/mne/export.csv?kind={k}').ok for k in ['countries','learning','reports','tasks']))
  ln=cat.get(B+'/hq/learning?q=Glearn').json(); me_=[x for x in ln['leaders'] if x['id']==ld_id]
  chk('a new leader shows as not started', me_ and me_[0]['status']=='not_started', ln['leaders'][:2])
  nt=cat.post(B+'/hq/learning/notify',json={'ids':[ld_id]}).json(); chk('HQ reminds her about the courses', nt['sent']==1 and sql(f"select url from notifications where user_id={ld_id} and kind='reminder' order by id desc limit 1")=='#/courses', nt)
  chk('not twice in one day', cat.post(B+'/hq/learning/notify',json={'ids':[ld_id]}).json()['skipped']==1)
  sql(f"insert into course_progress (user_id,course_no,module_no,completed_at) values ({ld_id},1,1,utc_timestamp())")
  chk('one lesson done makes her learning', [x for x in cat.get(B+'/hq/learning?q=Glearn').json()['leaders'] if x['id']==ld_id][0]['status']=='learning')
  tk=int(sql(f"insert into tasks (title,assigned_by,assignee_id,status,created_at,updated_at,submitted_at) values ('Ward visits report {X}',{hq_id},{ld_id},'submitted',utc_timestamp(),utc_timestamp(),utc_timestamp()); select last_insert_id()"))
  chk('the task waits in the verification queue', any(i['id']==tk for i in cat.get(B+'/hq/mne/verify?kind=task').json()['items']))
  chk('a query needs a note', cat.post(B+'/hq/mne/verify',json={'kind':'task','id':tk,'result':'queried'}).status_code==422)
  q_=cat.post(B+'/hq/mne/verify',json={'kind':'task','id':tk,'result':'queried','note':'Attach the attendance list.'})
  chk('M&E queries it; the leader is told, signed by Catherine', q_.ok and 'Catherine Odum' in sql(f"select body from notifications where user_id={ld_id} and title like '%WODDI HQ asked about your task%' order by id desc limit 1"))
  chk('Catherine cannot change the staff structure or open areas outside her role', cat.post(B+'/hq/staff/structure',json={'assign':{cid:'founder'}}).status_code==403 and cat.get(B+'/hq/outreach').status_code==403)
  chk('a member cannot open the M&E dashboard', mem.get(B+'/hq/mne').status_code==403 and mem.get(B+'/hq/learning').status_code==403)

  # ---------------- 5. one video per meeting, the recap, shorter minutes
  os.makedirs('/tmp/t189',exist_ok=True)
  ff=lambda *a: subprocess.run(['ffmpeg','-loglevel','error','-y',*a],check=True)
  ff('-f','lavfi','-i','testsrc=size=320x180:rate=15:duration=6','-f','lavfi','-i','sine=frequency=300:duration=6','-c:v','libvpx','-b:v','150k','-c:a','libopus','-shortest','/tmp/t189/a.webm')
  ff('-f','lavfi','-i','testsrc2=size=320x180:rate=15:duration=8','-f','lavfi','-i','sine=frequency=600:duration=8','-map','1:a','-map','0:v','-c:v','libvpx','-b:v','150k','-c:a','libopus','-shortest','/tmp/t189/b.webm')      # tracks the other way round, as Chrome sometimes does
  sql("insert into privacy_switches (feature,country_code,state,updated_at) values ('ai_minutes','','on',utc_timestamp()),('recording','','on',utc_timestamp()) on duplicate key update state='on'")
  iso=lambda t: time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(t)); t0=time.time()+600
  M=hq.post(B+'/hq/live',json={'title':'Outreach planning '+X,'kind':'video','agenda':'1. Outreach date','starts_at':iso(t0),'ends_at':iso(t0+3600),'audience':['leaders:WGMN']}).json()['meeting']; mid=M['id']; code=M['code']
  hj=hq.post(B+f'/live/r/{code}/join',json={'device':'hqdev'}).json(); LH={'X-WDOS':'1','X-Live':hj['token']}; pid=hj['pid']
  sql(f"update live_meetings set started_at=utc_timestamp() - interval 60 second where id={mid}")
  sql(f"insert into live_transcript (meeting_id,participant_id,name,at_ms,text,created_at) values ({mid},{pid},'Ada',5000,'The outreach will be on 10 January in Ikeja.',utc_timestamp()),({mid},{pid},'Bisi',20000,'I will book the hall, it holds 200 people.',utc_timestamp())")
  def record(path):
    r=hq.post(B+f'/live/r/{code}/record',json={'on':1,'mime':'video/webm;codecs=vp8,opus'},headers=LH); assert r.ok, r.text; i=r.json()['id']; b=open(path,'rb').read(); half=len(b)//2
    for s_,chunk in enumerate([b[:half],b[half:]]): assert requests.post(B+f'/live/r/{code}/record/{i}/piece?seq={s_}',data=chunk,headers={**LH,'Content-Type':'application/octet-stream'},cookies=hq.cookies).ok
    hq.post(B+f'/live/r/{code}/record',json={'on':0},headers=LH); return i
  r1=record('/tmp/t189/a.webm'); r2=record('/tmp/t189/b.webm')
  sql(f"update live_meetings set started_at=(select min(started_at) from live_recordings where meeting_id={mid}) where id={mid}")      # the recording began as the meeting began
  chk('a stop and start makes two parts while the meeting is on', len(hq.get(B+f'/live/{mid}/recordings').json()['recordings'])==2)
  hq.post(B+f'/live/r/{code}/host',headers=LH,json={'action':'end'})
  for _ in range(40):
    if sql(f"select minutes_status from live_meetings where id={mid}")=='ready': break
    time.sleep(0.5)
  requests.get(B+'/cron?key=t189')
  recs=hq.get(B+f'/live/{mid}/recordings').json()['recordings']
  chk('after the meeting: one video', len(recs)==1 and recs[0]['kind']=='full', recs)
  f=sql(f"select id from live_recordings where meeting_id={mid} and kind='full'"); path=f'/tmp/t189/full.webm'; open(path,'wb').write(hq.get(B+f'/live/recording/{f}').content)
  dur=float(subprocess.run(['ffprobe','-v','error','-show_entries','format=duration','-of','csv=p=0',path],capture_output=True,text=True).stdout or 0)
  chk('it plays both parts, one after the other, with its length known', 13.5 < dur < 15, dur)
  chk('it decodes from start to end', subprocess.run(['ffmpeg','-v','error','-i',path,'-f','null','-'],capture_output=True).returncode==0)
  chk('the parts are folded into it and their files removed', sql(f"select group_concat(status order by id) from live_recordings where meeting_id={mid} and kind='part'")=='merged,merged' and not os.path.exists(f'/home/claude/wdos-php/storage/live/rec-{r1}.bin'))
  rc=hq.get(B+f'/live/{mid}/recap').json(); R=rc['recap']
  chk('the recap: executive summary, two action points with owners, decisions', R and R['summary'] and [a['owner'] for a in R['actions']]==['Ada','Bisi'] and R['decisions'][0]['by']=='Ada', str(R)[:400])
  chk('its highlights are found in the one video, with the speaker', R['highlights'] and R['highlights'][0]['video_from_ms'] is not None and R['highlights'][0]['speaker']=='Ada', R['highlights'])
  chk('who said what, by speaker', any(p['speaker']=='Bisi' and '200' in p['point'] for p in R['points']))
  chk('the full recording is offered for download', rc['full'] and rc['full']['url'].endswith(f'/{f}'))
  vv=hq.post(B+f'/live/{mid}/recap/video',json={'mime':'video/webm'}).json()['id']
  b=open('/tmp/t189/a.webm','rb').read(); requests.post(B+f'/live/recap/{vv}/piece?seq=0',data=b,headers={**H,'Content-Type':'application/octet-stream'},cookies=hq.cookies)
  dn=hq.post(B+f'/live/recap/{vv}/done',json={'seconds':6}); rc=hq.get(B+f'/live/{mid}/recap').json()
  chk('a recap video is saved, with its length', dn.ok and rc['video'] and rc['video']['seconds']==6, (dn.text, rc.get('video')))
  vv2=hq.post(B+f'/live/{mid}/recap/video',json={'mime':'video/webm'}).json()['id']; requests.post(B+f'/live/recap/{vv2}/piece?seq=0',data=b,headers={**H,'Content-Type':'application/octet-stream'},cookies=hq.cookies); hq.post(B+f'/live/recap/{vv2}/done',json={})
  chk('making it again keeps one recap video', sql(f"select count(*) from live_recordings where meeting_id={mid} and kind='recap'")=='1')
  chk('someone not invited sees no recap', mem.get(B+f'/live/{mid}/recap').status_code==403)
  chk('a member cannot save a recap video', mem.post(B+f'/live/{mid}/recap/video',json={}).status_code==403)
  md=sql(f"select minutes_md from live_meetings where id={mid}")
  chk('the minutes are the short form', '## Executive summary' in md and '## Action points' in md and '## Proceedings' not in md, md[:500])
  chk('HQ can write the recap again without sending', hq.post(B+f'/hq/live/{mid}/recap/remake',json={}).ok)
  # deletable test data (Azeez: every test feature has a way to delete it)
  chk('the test meeting can be deleted with its videos', hq.post(B+f'/hq/live/{mid}/delete',json={}).ok and sql(f"select count(*) from live_recordings where meeting_id={mid}")=='0')
finally:
  os.killpg(os.getpgid(srv.pid),15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
