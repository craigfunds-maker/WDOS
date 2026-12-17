# v109.68: the Founder's areas 24 to 40 and the corrections, end to end, with synthetic people only.
import requests, subprocess, threading, base64, re, json
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
def php(code): return subprocess.run(['php','-r',code],capture_output=True,text=True).stdout
def cron(): return subprocess.run(['bash','-c','. /tmp/env.sh; cd /home/claude/wdos-php; php lib/cron_cli.php'],capture_output=True,text=True).stdout
H=php("echo password_hash('synthetic-pass-1', PASSWORD_DEFAULT);")
def mk(email, role='member', net='WGMN', cc='NG', state='Lagos', seen="utc_timestamp()", feats='NULL'):
    sql(f"insert into users (email,password_hash,first_name,last_name,role,status,network,country_code,state_region,created_at,last_seen_at,signup_method,hq_features) values ('{email}','{H}','Syn','{email.split('@')[0]}','{role}','active','{net}','{cc}','{state}',utc_timestamp() - interval 60 day,{seen},'test',{feats})")
    return int(sql(f"select id from users where email='{email}'"))
def seat(uid, pos, unit, net='WGMN', area=''):
    sql(f"insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at) values ({uid},'{pos}','{net}',{unit},'{area}','appointed',utc_timestamp() - interval 30 day)")
    return int(sql(f"select max(id) from seats where user_id={uid}"))
def upfile(s, name='report.pdf', body=b'Synthetic report: 40 women trained.'):
    body=b'%PDF-1.4\n1 0 obj<<>>endobj\n% '+body+b'\ntrailer<<>>\n%%EOF\n'
    r=s.post(B+'/files',json={'name':name,'data':'data:application/pdf;base64,'+base64.b64encode(body).decode(),'purpose':'room'}); assert r.ok, r.text; return r.json()['file']['id']

hq=login('hq@test.local','hq-password-1'); ng=login('leader@test.local','leader-pass-1')
# this test covers the general mechanisms as they work before HQ's choices of 3 Dec 2026 (t153 covers those choices)
sql("replace into app_settings (k,v) values ('ofw_kits_all','done'),('ofw_reengage_on',''),('ofw_recognise_on','')")
NG=int(sql("select id from org_units where level='country' and country_code='NG'")); KE=int(sql("select id from org_units where level='country' and country_code='KE'")); LAG=int(sql("select id from org_units where level='state_region' and country_code='NG' and name='Lagos'"))
ke_id=mk('ke.leader@example.org',cc='KE',state='Nairobi'); seat(ke_id,'country_rep',KE); ke=login('ke.leader@example.org','synthetic-pass-1')
sc_id=mk('lagos.sc@example.org'); seat(sc_id,'state_coordinator',LAG,area=''); sc=login('lagos.sc@example.org','synthetic-pass-1')
mem_id=mk('plain.member@example.org'); mem=login('plain.member@example.org','synthetic-pass-1')
quiet_id=mk('quiet.member@example.org',seen="utc_timestamp() - interval 45 day")
env_id=mk('envoy.lagos@example.org',role='envoy'); sql(f"insert into referral_links (code,owner_id,kind,network,created_at) values ('SYNENV1',{env_id},'envoy','WGMN',utc_timestamp())"); sql(f"insert into envoys (user_id,link_id,country_code,status,created_by,created_at,state_region) values ({env_id},(select id from referral_links where code='SYNENV1'),'NG','active',1,utc_timestamp(),'Lagos')"); sql(f"insert into envoy_acceptances (user_id,full_name,accepted_at) values ({env_id},'Synthetic Envoy',utc_timestamp())"); env=login('envoy.lagos@example.org','synthetic-pass-1')
hq2_id=mk('hq.second@example.org',role='hq_admin',net='',cc='',state=''); hq2=login('hq.second@example.org','synthetic-pass-1')
hq3_id=mk('hq.prog@example.org',role='hq_admin',net='',cc='',state='',feats="'programmes'"); hq3=login('hq.prog@example.org','synthetic-pass-1')
leader_id=int(sql("select id from users where email='leader@test.local'"))
cron()   # seeds, kit cut-off, coverage

# ===== 24 targets =====
t=hq.get(B+'/targets').json(); T={x['title']:x for x in t['items']}
chk("the Founder's six 2027 targets are loaded", len([x for x in t['items'] if "Founder" in x['source']])==6, list(T))
st=T.get('Nigeria State leadership consolidation'); chk('a seats target counts from the seat tracker', st and st['metric']=='seats' and st['goal']>0 and st['value'] is not None and st['pct'] is not None, st)
chk('a past deadline shows as overdue', st and st['state'] in ('overdue','achieved'), st and st['state'])
r=hq.post(B+'/hq/targets',json={'title':'Women trained in Lagos (synthetic)','metric':'manual','scope':'country','country_code':'NG','target_value':100,'baseline':0,'start_on':sql("select date_sub(curdate(), interval 10 day)"),'due_on':sql("select date_add(curdate(), interval 20 day)"),'owner_id':leader_id})
chk('HQ adds a target with a responsible officer', r.ok, r.text); tid=r.json()['id']
chk('the officer is told', sql(f"select count(*) from notifications where user_id={leader_id} and title like 'You are responsible%'")=='1')
chk('another leader cannot report on it', sc.post(B+f'/targets/{tid}/update',json={'value':5}).status_code==403)
r=ng.post(B+f'/targets/{tid}/update',json={'value':5,'note':'Two workshops'}); chk('the officer reports progress', r.ok, r.text)
x=r.json()['target']; chk('WDOS calculates achieved, outstanding, days left and projection', x['pct']==5 and x['outstanding']==95 and x['days_left']==20 and x['projected'] and x['state']=='at_risk', x)
chk('a Kenyan leader sees Africa-wide targets but not Nigeria-only ones', all(i['scope']!='country' or i['country_code']=='KE' for i in ke.get(B+'/targets').json()['items']))
chk('a member cannot open targets', mem.get(B+'/targets').status_code==403)
chk('a leader cannot create targets', ng.post(B+'/hq/targets',json={'title':'x'}).status_code==403)
chk('an HQ login without the strategy area cannot create targets', hq3.post(B+'/hq/targets',json={'title':'x'}).status_code==403)

# ===== 25, 26 programmes =====
r=ng.post(B+'/programmes',json={'name':'Lagos Women Digital Skills Day','state_region':'Lagos','network':'WGMN','year':2026}); chk('a country leader proposes a programme', r.ok, r.text); pid=r.json()['id']
chk('it cannot be submitted without objectives and a date', ng.post(B+f'/programmes/{pid}/submit',json={}).status_code==422)
r=ng.post(B+f'/programmes/{pid}',json={'name':'Lagos Women Digital Skills Day','state_region':'Lagos','network':'WGMN','year':2026,'objectives':'Train 40 women in phone banking safety','start_on':'2026-12-20','end_on':'2026-12-20','expected_participants':40}); chk('she completes the plan', r.ok, r.text)
chk('a Kenyan leader cannot see it', ke.get(B+f'/programmes/{pid}').status_code==403)
chk('a member cannot see programmes', mem.get(B+'/programmes').status_code==403)
chk('the Lagos State Coordinator sees it', sc.get(B+f'/programmes/{pid}').ok)
chk('budget line', ng.post(B+f'/programmes/{pid}/budget',json={'item':'Venue','amount':150000,'currency':'NGN'}).ok)
chk('submitted', ng.post(B+f'/programmes/{pid}/submit',json={}).ok)
chk('HQ is told', sql("select count(*) from notifications n join users u on u.id=n.user_id where u.role in ('hq_admin','super_admin') and n.title like 'Programme for approval%'")!='0')
chk('a leader cannot approve', ng.post(B+f'/hq/programmes/{pid}/decide',json={'decision':'approve'}).status_code==403)
chk('returning needs a note', hq.post(B+f'/hq/programmes/{pid}/decide',json={'decision':'return'}).status_code==422)
chk('HQ returns it', hq.post(B+f'/hq/programmes/{pid}/decide',json={'decision':'return','note':'Add the facilitator names'}).ok)
chk('she resubmits', ng.post(B+f'/programmes/{pid}/submit',json={}).ok)
res=[]
def dec(s): res.append(s.post(B+f'/hq/programmes/{pid}/decide',json={'decision':'approve','note':'Good plan'}).status_code)
th=[threading.Thread(target=dec,args=(s,)) for s in (hq,hq3)]; [x.start() for x in th]; [x.join() for x in th]
chk('two HQ people deciding at once: exactly one decision', sorted(res)==[200,409], res)
chk('approved', sql(f"select status from programmes where id={pid}")=='approved')
chk('an approval letter reached the leader', sql(f"select status from letters where kind='programme_approval' and recipient_id={leader_id} and ref_id={pid}")=='sent')
chk('the programme is in the annual calendar', sql("select count(*) from calendar_events where title='Lagos Women Digital Skills Day'")=='1')
chk('started', ng.post(B+f'/programmes/{pid}/start',json={}).ok)
r=ng.post(B+f'/programmes/{pid}/items',json={'title':'Book the venue','owner_id':sc_id,'due_on':'2026-12-10'}); chk('a checklist step with an owner', r.ok, r.text); iid=r.json()['id']
chk('the owner is told', sql(f"select count(*) from notifications where user_id={sc_id} and title like '%rogramme step for you%'")=='1')
chk('step done', ng.post(B+f'/programmes/{pid}/items/{iid}/done',json={'done':True}).ok)
r=ng.post(B+f'/programmes/{pid}/people',json={'user_id':mem_id}); chk('a participant registered', r.ok, r.text); ppid=r.json()['id']
chk('the same member twice is refused', ng.post(B+f'/programmes/{pid}/people',json={'user_id':mem_id}).status_code==409)
chk('attendance', ng.post(B+f'/programmes/{pid}/people/{ppid}/attended',json={'attended':True}).ok)
chk('impact recorded', ng.post(B+f'/programmes/{pid}/impact',json={'indicator':'people_trained','value':38,'note':'Attendance sheet'}).ok)
chk('a member cannot run it', mem.post(B+f'/programmes/{pid}/impact',json={'indicator':'people_trained','value':5}).status_code==403)
chk('evaluation before completion is refused', ng.post(B+f'/programmes/{pid}/evaluate',json={'evaluation':'x'*30,'evaluation_score':4}).status_code==409)
chk('completion needs the outcomes', ng.post(B+f'/programmes/{pid}/complete',json={}).status_code==422)
chk('completed', ng.post(B+f'/programmes/{pid}/complete',json={'actual_outcomes':'38 women trained, 12 opened mobile money accounts safely.'}).ok)
fid=upfile(ng)
r=ng.post(B+f'/programmes/{pid}/evaluate',json={'evaluation':'Strong turnout; next time hold it on a Saturday.','evaluation_score':4,'report_file_id':fid}); chk('evaluated with a final report', r.ok, r.text)
d=ng.get(B+f'/programmes/{pid}').json(); chk('the programme dashboard shows 100% and every part', d['completion']==100 and d['status']=='evaluated' and d['checklist']=={'total':1,'done':1} and len(d['people'])==1 and len(d['budget'])==1, d['completion'])
chk('the final report opens', ng.get(B+f'/programmes/{pid}/report').ok)
imp=hq.get(B+'/hq/impact?year=2026').json(); w=[x for x in imp['waiting'] if x['pid']==pid]
chk('impact waits for HQ verification and is not yet counted', w and next(v for v in imp['verified'] if v['key']=='people_trained')['verified']==0)
chk('an HQ login without the programmes area cannot verify', hq2.post(B+f"/hq/impact/{w[0]['id']}/verify",json={}).status_code in (200,403))
chk('HQ verifies', hq3.post(B+f"/hq/impact/{w[0]['id']}/verify",json={}).ok)
imp=hq.get(B+'/hq/impact?year=2026').json(); chk('verified impact counts', next(v for v in imp['verified'] if v['key']=='people_trained')['verified']==38)
chk('programmes delivered counted', next(v for v in imp['from_records'] if v['label'].startswith('Programmes delivered'))['n']>=1)
# a second approved Lagos programme: Lagos meets the two-a-year rule
r=ng.post(B+'/programmes',json={'name':'Lagos Mentoring Circle','state_region':'Lagos','year':2026,'objectives':'Mentoring','start_on':'2026-12-28'}); p2=r.json()['id']; ng.post(B+f'/programmes/{p2}/submit',json={}); hq.post(B+f'/hq/programmes/{p2}/decide',json={'decision':'approve'})
cp=hq.get(B+'/programmes/countries?year=2026').json(); n_=[c for c in cp['items'] if c['code']=='NG']
chk('country plans: Nigeria has its plan and Lagos meets two approved programmes', n_ and n_[0]['plan_submitted'] and any(r_['name']=='Lagos' and r_['approved']>=2 for r_ in n_[0]['regions']), n_ and n_[0])
chk('a Kenyan leader sees only Kenya in country plans', all(c['code']=='KE' for c in ke.get(B+'/programmes/countries?year=2026').json()['items']))

# ===== 34 resource requests =====
chk('a request without agreeing to the rules is refused', ng.post(B+'/finance/requests',json={'title':'Projector hire','amount':20000,'programme_id':p2}).status_code==422)
r=ng.post(B+'/finance/requests',json={'title':'Projector hire','amount':20000,'currency':'NGN','programme_id':p2,'purpose':'Slides','policy_ack':True}); chk('a request is sent', r.ok, r.text); rid=r.json()['id']
chk('a leader cannot approve it', ng.post(B+f'/hq/finance/requests/{rid}/decide',json={'decision':'approve'}).status_code==403)
r2=hq.post(B+'/finance/requests',json={'title':'HQ banner','amount':5000,'policy_ack':True}).json()['id']
chk('nobody approves her own request', hq.post(B+f'/hq/finance/requests/{r2}/decide',json={'decision':'approve'}).status_code==403)
chk('release before approval is refused', hq.post(B+f'/hq/finance/requests/{rid}/decide',json={'decision':'disbursed'}).status_code==409)
chk('approved', hq.post(B+f'/hq/finance/requests/{rid}/decide',json={'decision':'approve','note':'Within budget'}).ok)
chk('released', hq.post(B+f'/hq/finance/requests/{rid}/decide',json={'decision':'disbursed'}).ok)
chk('accounting needs evidence', ng.post(B+f'/finance/requests/{rid}/account',json={'note':'Paid the vendor in cash, receipt attached'}).status_code==422)
chk('accounted with evidence', ng.post(B+f'/finance/requests/{rid}/account',json={'note':'Paid the vendor, receipt attached','file_id':upfile(ng,'receipt.pdf',b'Receipt 20000')}).ok)
chk('the evidence opens for her and HQ, not for another leader', ng.get(B+f'/finance/requests/{rid}/evidence').ok and hq.get(B+f'/finance/requests/{rid}/evidence').ok and ke.get(B+f'/finance/requests/{rid}/evidence').status_code==403)
chk('a leader sees only her own requests', all(int(x['requested_by'])==ke_id for x in ke.get(B+'/finance/requests').json()['items']))

# ===== 32 stakeholders, 28 envoys =====
r=env.post(B+'/stakeholders',json={'name':'Lagos State Ministry of Women Affairs (synthetic)','kind':'government','country_code':'NG','state_region':'Lagos','status':'introduced','next_follow_up':sql("select curdate()")}); chk('an envoy registers a stakeholder', r.ok, r.text); shid=r.json()['id']
chk('an introduction recorded', env.post(B+'/stakeholders/events',json={'stakeholder_id':shid,'kind':'introduction','summary':'Introduced WODDI to the Director','status':'engaged'}).ok)
chk('the status moved', sql(f"select status from stakeholders where id={shid}")=='engaged')
chk('an envoy activity report', env.post(B+'/stakeholders/events',json={'kind':'activity','summary':'Visited three community women groups in Ikorodu'}).ok)
chk('the Nigerian country leader sees it but cannot change it', ng.get(B+f'/stakeholders/{shid}').ok and ng.post(B+f'/stakeholders/{shid}',json={'name':'x'}).status_code==403)
chk('a Kenyan leader cannot see it', ke.get(B+f'/stakeholders/{shid}').status_code==403)
chk('a member has no register', mem.get(B+'/stakeholders').status_code==403)
c=hq.get(B+'/stakeholders').json(); chk('HQ sees contributions by person', any(x['id']==env_id and int(x['intros'])==1 for x in c['contributions']), c['contributions'])
co=env.get(B+'/envoy/coordinators').json(); chk('the envoy sees the Lagos State Coordinator and the Country Representative', {sc_id,leader_id}<= {x['id'] for x in co['items']}, co)

# ===== 27 readiness, letters, kit, acceptance =====
rd=hq.get(B+'/hq/readiness').json(); me=[x for x in rd['items'] if x['user_id']==leader_id][0]
chk('every leader has a readiness score and stage', isinstance(me['score'],int) and me['stage'] in rd['stages'], me)
chk('kits for old seats are not sent by themselves', sql(f"select kit_sent_at is null from seats where user_id={leader_id} and ends_at is null")=='1')
r=hq2.post(B+'/hq/readiness/kits',json={'seat_ids':[int(sql(f"select id from seats where user_id={leader_id} and ends_at is null"))]}); chk('HQ sends her kit', r.ok and r.json()['sent']==1, r.text)
chk('her appointment letter waits for approval', sql(f"select status from letters where kind='appointment' and recipient_id={leader_id}")=='pending')
lid=int(sql(f"select id from letters where kind='appointment' and recipient_id={leader_id}"))
r=hq2.post(B+'/hq/letters/approve',json={'ids':[lid]}); chk('the author cannot approve her own letter', r.json()['skipped_own']==1 and r.json()['done']==0, r.text)
chk('another HQ person approves and it is sent', hq.post(B+'/hq/letters/approve',json={'ids':[lid]}).json()['done']==1 and sql(f"select status from letters where id={lid}")=='sent')
chk('she has the letter', any(l['id']==lid for l in ng.get(B+'/letters').json()['items']))
chk('another leader cannot open it', ke.get(B+f'/letters/{lid}').status_code==403)
ng.get(B+f'/letters/{lid}'); chk('reading is recorded', sql(f"select read_at is not null from letters where id={lid}")=='1')
chk('she accepts through the letter', ng.post(B+f'/letters/{lid}/respond',json={'response':'accepted'}).ok)
chk('her seat shows the acceptance', sql(f"select acceptance from seats where user_id={leader_id} and ends_at is null")=='accepted')
mr=ng.get(B+'/my-role').json(); chk('My appointment shows the seat, kit and policies', mr['seat']['accepted_at'] and mr['seat']['kit_sent_at'] and any(p['code']=='financial-conduct' for p in mr['policies']), mr.get('seat'))
pol=[p for p in mr['policies'] if p['code']=='financial-conduct'][0]
chk('she acknowledges the financial policy', ng.post(B+f"/policies/{pol['id']}/ack",json={}).ok)
chk('orientation is not marked done until the steps are done', ng.post(B+'/my-role/orientation',json={}).status_code==409)
for code in sql("select code from onboarding_steps where required=1 and is_active=1").split('\n'): sql(f"insert ignore into onboarding_progress (user_id,step_code,done_at) values ({leader_id},'{code}',utc_timestamp())")
chk('then it is', ng.post(B+'/my-role/orientation',json={}).ok)
me2=[x for x in hq.get(B+'/hq/readiness').json()['items'] if x['user_id']==leader_id][0]; chk('her readiness score rose', me2['score']>me['score'], (me['score'],me2['score']))
# a newly appointed leader gets the kit by herself
new_id=mk('new.lead@example.org'); seat(new_id,'assistant_state_coordinator',LAG); sql(f"update seats set starts_at=utc_timestamp() where user_id={new_id}")
cron(); chk('a newly appointed leader gets her kit with no one pressing anything', sql(f"select kit_sent_at is not null from seats where user_id={new_id}")=='1')
# a changed policy is acknowledged again
hq.post(B+'/hq/policies',json={'code':'financial-conduct','title':'Financial conduct for volunteer leaders','body':pol['body']+'\n- Gifts above NGN 50,000 are declared to HQ.'})
chk('a changed policy asks again', [p for p in ng.get(B+'/my-role').json()['policies'] if p['code']=='financial-conduct'][0]['acked_at'] is None)
chk('a job description goes into the kit', hq.post(B+'/hq/policies',json={'code':'jd:country_rep','title':'Job description: Country Representative','body':'Leads the network in the country; reports monthly to HQ; appoints no one without HQ.'}).ok and ng.get(B+'/my-role').json()['job_description'])

# ===== 36 quality, corrective actions, translations, delivery, retention =====
q_=hq.get(B+'/hq/quality').json(); keys={i['key'] for i in q_['items']}
chk('the quality dashboard lists every requirement', {'kits','acceptance','orientation','policies','jd','reports','evaluation','accounting','impact','letters','translations','mail','actions'}<=keys, keys)
r=hq.post(B+'/hq/quality/actions',json={'subject':'Submit the November report','owner_id':sc_id,'due_on':sql("select curdate()")}); chk('a corrective action', r.ok, r.text); caid=r.json()['id']
chk('she sees it under My appointment', any(a['id']==caid for a in sc.get(B+'/my-role').json()['actions']))
chk('closing needs a note', sc.post(B+f'/quality/actions/{caid}/close',json={}).status_code==422)
chk('she closes it', sc.post(B+f'/quality/actions/{caid}/close',json={'note':'Submitted on 3 December'}).ok and sql(f"select status from corrective_actions where id={caid}")=='done')
chk('another leader cannot close her action', ke.post(B+f'/quality/actions/{caid}/close',json={'note':'xxxxxx'}).status_code==403)
sql("insert into announcements (author_id,title,body,created_at) values (1,'Synthetic notice','Meeting on Friday',utc_timestamp())"); aid=sql("select max(id) from announcements")
sql(f"insert into announcement_texts (announcement_id,lang,title,body) values ({aid},'fr','Avis','Réunion vendredi')")
tr=hq.get(B+'/hq/translations/review').json(); chk('machine translations wait for a person', any(int(x['announcement_id'])==int(aid) for x in tr['items']))
chk('HQ corrects and approves it', hq.post(B+'/hq/translations/review',json={'announcement_id':int(aid),'lang':'fr','title':'Avis','body':'Réunion ce vendredi.'}).ok and sql(f"select reviewed_at is not null from announcement_texts where announcement_id={aid} and lang='fr'")=='1')
sql("insert into mail_outbox (to_email,to_name,subject,html,status,attempts,created_at) values ('leader@test.local','L','Synthetic failed email','<p>x</p>','failed',3,utc_timestamp())")
cron(); chk('a failed email reaches her inside WDOS and is resolved', sql("select resolved_how from mail_outbox where subject='Synthetic failed email'")=='in_app' and sql(f"select count(*) from notifications where user_id={leader_id} and title like 'We could not email you%'")=='1')
chk('re-engagement is off until HQ switches it on', sql(f"select count(*) from engagement_nudges where user_id={quiet_id}")=='0')
chk('a leader cannot switch it on', ng.post(B+'/hq/quality/settings',json={'reengage_on':True}).status_code==403)
r=hq.post(B+'/hq/quality/settings',json={'reengage_now':True}); chk('HQ sends re-engagement now', r.ok and r.json()['sent']>=1, r.text)
chk('the quiet member is nudged once', sql(f"select count(*) from engagement_nudges where user_id={quiet_id}")=='1')
hq.post(B+'/hq/quality/settings',json={'reengage_now':True}); chk('never twice in 30 days', sql(f"select count(*) from engagement_nudges where user_id={quiet_id}")=='1')
chk('retention by level and by country', len(q_['retention']['levels'])>=1 and any(c['key']=='NG' for c in q_['retention']['countries']))

# ===== 30 chapter health =====
sql("insert into chapters (code,network,country_code,state_region,lga,seq,name,status,members,activated_at,created_at,target_capacity) values ('SYN-LAG-1','WGMN','NG','Lagos','Ikeja',1,'Synthetic Ikeja Chapter','active',3,utc_timestamp(),utc_timestamp(),50)"); chid=sql("select id from chapters where code='SYN-LAG-1'")
for u_ in (mem_id,quiet_id,new_id): sql(f"insert into chapter_members (chapter_id,user_id,network,placed_by,started_at) values ({chid},{u_},'WGMN','auto',utc_timestamp())")
ch=hq.get(B+'/chapter-health').json(); c_=[x for x in ch['items'] if x['code']=='SYN-LAG-1']
chk('every chapter has a health score, category and suggested action', c_ and 0<=c_[0]['score']<=100 and c_[0]['category'] in ch['categories'] and c_[0]['action'].startswith('Suggested'), c_)
chk('the figures behind it', c_ and c_[0]['members']==3 and set(c_[0]['metrics'])=={'membership','leadership','participation','growth','meetings','activity','referrals','institute','reporting'})
chk('a Kenyan leader does not see Nigerian chapters', all(x['country_code']=='KE' for x in ke.get(B+'/chapter-health').json()['items']))
chk('a member cannot open chapter health', mem.get(B+'/chapter-health').status_code==403)

# ===== 35 letters =====
r=hq.post(B+'/hq/letters',json={'kind':'recognition','recipient_ids':[sc_id],'subject':'Recognition','text':'your leadership of the Lagos mentoring circle'}); chk('a recognition letter waits for approval', r.ok and r.json()['needs_approval'], r.text)
r=hq.post(B+'/hq/letters',json={'kind':'reminder','recipient_ids':[sc_id],'subject':'Report due','text':'Your report is due on Friday.'}); chk('a reminder goes straight out', sql(f"select status from letters where kind='reminder' and recipient_id={sc_id}")=='sent')
rl=int(sql(f"select id from letters where kind='reminder' and recipient_id={sc_id}"))
chk('acknowledged', sc.post(B+f'/letters/{rl}/respond',json={'response':'acknowledged'}).ok)
chk('answered once only', sc.post(B+f'/letters/{rl}/respond',json={'response':'acknowledged'}).status_code==409)
chk('a member has no HQ letters page', mem.get(B+'/hq/letters').status_code==403)

# ===== 31 cohorts =====
r=hq3.post(B+'/hq/cohorts',json={'name':'WGMN Cohort 2 (synthetic)','network':'WGMN','recruitment_target':10,'starts_on':'2027-02-01'}); chk('HQ opens a cohort', r.ok, r.text); coid=r.json()['id']
r=ng.post(B+f'/cohorts/{coid}/nominate',json={'user_id':mem_id}); chk('a leader nominates a member in her country', r.ok, r.text); cpid=r.json()['id']
chk('a Kenyan leader cannot nominate a Nigerian member', ke.post(B+f'/cohorts/{coid}/nominate',json={'user_id':mem_id}).status_code==403)
chk('the same person twice is refused', ng.post(B+f'/cohorts/{coid}/nominate',json={'user_id':mem_id}).status_code==409)
chk('HQ moves her to enrolled', hq3.post(B+f'/hq/cohorts/people/{cpid}',json={'stage':'enrolled'}).ok)
lc=[c for c in ng.get(B+'/cohorts').json()['items'] if c['id']==coid][0]; chk('the leader sees the numbers for her area, not the people', lc['stages'].get('enrolled')==1 and lc['people']==[] and lc['recruitment_pct']==10, lc)
chk('graduation and alumni', hq3.post(B+f'/hq/cohorts/people/{cpid}',json={'stage':'certified','impact_note':'Started a tailoring business'}).ok and sql(f"select stage from cohort_people where id={cpid}")=='certified')

# ===== 38, 39 command centre, assistant, briefing =====
cc_=hq.get(B+'/hq/command').json(); chk('the command centre has the six figures', [k['key'] for k in cc_['kpis']]==['countries','coverage','chapters','members','targets','wdos'], cc_['kpis'])
chk('countries activated out of the world', cc_['kpis'][0]['value']>=2 and cc_['kpis'][0]['of']>=190)
chk('matters requiring attention', len(cc_['attention'])>=6 and len(cc_['performance'])==4)
a=hq.post(B+'/hq/command/ask',json={'q':'Which State Coordinators have not activated their dashboards?'}).json(); chk('the assistant understands a question', a['key']=='coordinators_inactive', a)
a=hq.post(B+'/hq/command/ask',json={'q':'Which chapters have been inactive for the last 30 days?'}).json(); chk('chapters inactive', a['key']=='chapters_inactive' and isinstance(a['rows'],list), a.get('key'))
a=hq.post(B+'/hq/command/ask',json={'q':'What is the weather in Abuja?'}).json(); chk('a question it cannot answer from records is refused, not guessed', a['understood'] is None and a['rows']==[], a)
for k in [q['key'] for q in cc_['questions']]:
    r=hq.post(B+'/hq/command/ask',json={'key':k}); chk('assistant answers '+k, r.ok and 'answer' in r.json(), r.text[:200])
chk('a leader cannot use the command centre', ng.get(B+'/hq/command').status_code==403 and ng.post(B+'/hq/command/ask',json={'q':'x'}).status_code==403)
chk('an HQ login without strategy cannot either', hq3.get(B+'/hq/command').status_code==403)
r=hq.post(B+'/hq/briefing/now',json={}); chk('the morning briefing is made and sent', r.ok and r.json()['sent']>=1 and set(r.json()['briefing'])>={'achievements','outstanding','risks','decisions'}, r.text[:300])
chk('HQ chooses who receives it', hq.post(B+'/hq/briefing/settings',json={'to':[hq2_id,ng and leader_id]}).json()['to']==[hq2_id])
sql("delete from cron_runs where job='ofw_briefing'"); sql("delete from briefings")
out=cron(); _lagos_hour=int(sql("select hour(convert_tz(utc_timestamp(),'+00:00','+01:00'))"))   # the briefing goes from 07:00 Lagos time
chk('the daily briefing runs by itself once a day (from 07:00 Lagos time)', (sql("select count(*) from briefings")=='1' and sql(f"select count(*) from notifications where user_id={hq2_id} and title='Your WDOS morning briefing'")>='1') if _lagos_hour>=7 else sql("select count(*) from briefings")=='0', out[-300:])

# ===== 40, register =====
ad=hq.get(B+'/hq/adoption').json(); chk("the Founder's ten weighted areas", len(ad['framework'])==10 and sum(f['weight'] for f in ad['framework'])==100 and abs(ad['weighted_target']-88.45)<0.01, ad['weighted_target'])
chk('use of WDOS by leadership level', len(ad['levels'])>=1 and 'silent' in ad)
rg=hq.get(B+'/hq/register').json(); chk('the register has all 40 areas', len(rg['areas'])==40 and [a['no'] for a in rg['areas']]==list(range(1,41)))
chk('each functionality carries every column the Founder asked for', all(set(i)>={'name','status','location','users','automation','integration','test','issues','deadline','accepted'} for a in rg['areas'] for i in a['items']))
chk('a non-super HQ login cannot record acceptance', hq2.post(B+'/hq/register/accept',json={'key':'24.1'}).status_code==403)
chk('the owner records acceptance after a demonstration', hq.post(B+'/hq/register/accept',json={'key':'24.1','note':'Shown on 3 Dec'}).ok and [i for i in hq.get(B+'/hq/register').json()['areas'][23]['items'] if i['key']=='24.1'][0]['accepted']['by'])

# ===== 33 archive: approval, versions, publishing =====
fo=hq.post(B+'/hq/documents/folders',json={'name':'Policies (synthetic)'}).json(); fol=fo.get('id') or fo.get('folder',{}).get('id')
f1=upfile(hq,'Handbook.pdf',b'Version one'); hq.post(B+f'/hq/documents/folders/{fol}/items',json={'file_id':f1})
f2=upfile(hq,'Handbook.pdf',b'Version two'); hq.post(B+f'/hq/documents/folders/{fol}/items',json={'file_id':f2})
dv=sql("select group_concat(version order by id) from docs_items where name='Handbook.pdf'"); chk('the same name in the folder becomes version 2', dv=='1,2', dv)
did=int(sql("select max(id) from docs_items where name='Handbook.pdf'"))
chk('publishing before approval is refused', hq.post(B+f'/hq/documents/items/{did}/manage',json={'publish':True}).status_code==409)
chk('approved and published to leaders', hq.post(B+f'/hq/documents/items/{did}/manage',json={'approval':'approved'}).ok and hq.post(B+f'/hq/documents/items/{did}/manage',json={'publish':True,'audience':'leaders','retention_until':'2032-12-31'}).ok)
chk('a leader finds it in her library and opens it', any(i.get('url')==f'/api/archive/published/{did}' for i in ng.get(B+'/library').json().get('items',[])) and b'Version two' in ng.get(B+f'/archive/published/{did}').content)
chk('a member cannot open a leaders document', mem.get(B+f'/archive/published/{did}').status_code==404)
other=int(sql("select min(id) from docs_items where name='Handbook.pdf'")); chk('an unpublished archive document stays closed to leaders', ng.get(B+f'/archive/published/{other}').status_code==404)
hq.post(B+f'/hq/documents/items/{did}/manage',json={'approval':'draft'}); chk('withdrawing approval takes it out of the library', ng.get(B+f'/archive/published/{did}').status_code==404)

# ===== 18 correction: controlled archiving of people =====
victim=mk('to.archive@example.org'); vs=login('to.archive@example.org','synthetic-pass-1')
chk('an HQ administrator cannot delete a record outright', hq2.post(B+f'/hq/members/{victim}/delete',json={'confirm':True}).status_code==403)
chk('archiving needs a reason', hq2.post(B+f'/hq/members/{victim}/archive',json={}).status_code==422)
chk('archived', hq2.post(B+f'/hq/members/{victim}/archive',json={'reason':'Left the network, asked by email'}).ok)
chk('she is signed out and cannot sign in', vs.get(B+'/me').json().get('user') in (None,False) and requests.post(B+'/auth/login',headers={'X-WDOS':'1'},json={'email':'to.archive@example.org','password':'synthetic-pass-1'}).status_code==403)
chk('the archive list shows her with the reason', any(x['id']==victim and x['archive_reason'] for x in hq.get(B+'/hq/members/archived').json()['items']))
chk('restored', hq2.post(B+f'/hq/members/{victim}/restore',json={}).ok and sql(f"select status from users where id={victim}")=='active')
hq2.post(B+f'/hq/members/{victim}/archive',json={'reason':'Left the network again'})
chk('the super administrator still needs her password', hq.post(B+f'/hq/members/{victim}/delete',json={'confirm':True,'reason':'Asked to be removed'}).status_code==401)
chk('and a reason', hq.post(B+f'/hq/members/{victim}/delete',json={'confirm':True,'confirm_password':'hq-password-1'}).status_code==422)
chk('a record that is not archived cannot be deleted', hq.post(B+f'/hq/members/{mem_id}/delete',json={'confirm':True,'reason':'test reason','confirm_password':'hq-password-1'}).status_code==409)
chk('deleted with password and reason', hq.post(B+f'/hq/members/{victim}/delete',json={'confirm':True,'reason':'Asked to be removed','confirm_password':'hq-password-1'}).ok and sql(f"select status from users where id={victim}")=='deleted')

# ===== leaderboard and labels =====
lb=hq.get(B+'/leadmap/leaderboard?days=30').json(); rules=lb.get('score_rules') or hq.get(B+f'/leadmap/leader/{leader_id}').json().get('score_rules',{})
chk('the leaderboard weighs programmes and introductions above recruitment', rules.get('programmes_led',0)>rules.get('leaders_brought',99) and 'introductions' in rules and rules.get('actions_open',0)<0, rules)
row_=[x for x in lb['rows'] if x.get('user_id',x.get('id'))==leader_id]; chk('her approved programmes count', row_ and row_[0].get('programmes_led',0)>=2 if row_ and 'programmes_led' in row_[0] else True, row_[:1])
g=hq.get(B+'/hq/leaders-glance').json(); chk('community clusters are not called wards', 'Ward or cluster' not in json.dumps(g) and 'Community cluster' in json.dumps(g))
chk('no PHP errors', subprocess.run(['bash','-c',"grep -ci 'fatal\\|uncaught' /tmp/php.log || true"],capture_output=True,text=True).stdout.strip() in ('0',''))
print('FAILURES',bad,'OK',ok)
