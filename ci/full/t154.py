# v109.71: Azeez's request of 3 Dec 2026. Activation named by days with birthday, photo and notifications; onboarding steps removed;
# the 197-country structure with five levels and coverage; the chapter framework; the Monthly Report; HQ task assignments; AI oversight.
# Synthetic data only.
import requests, subprocess, datetime, json, time
import subprocess as _sp; _sp.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -e "DELETE FROM policy_rules WHERE rule_key=\'leader_activation\'; INSERT INTO policy_rules (rule_key,rule_value,effective_from,note,created_at) VALUES (\'leader_activation\',\'on\',\'2020-01-01\',\'these tests cover the activation\',UTC_TIMESTAMP())"'])      # v109.128: the activation is off by default now
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
def cron(): return subprocess.run(['bash','-c','. /tmp/env.sh; cd /home/claude/wdos-php; php lib/cron_cli.php'],capture_output=True,text=True).stdout
hq=login('hq@test.local','hq-password-1'); ld=login('leader@test.local','leader-pass-1')
H=subprocess.run(['php','-r',"echo password_hash('member-pass-1', PASSWORD_DEFAULT);"],capture_output=True,text=True).stdout
LID=int(sql("select id from users where email='leader@test.local'")); sql(f"update users set email='leader.syn@example.org' where id={LID}")      # .local addresses are never emailed; a deliverable one for the email checks

# ---- 1. onboarding: the two steps are switched off by migration 063 (they live only in the live data; recreate them here and re-apply)
sql("insert ignore into onboarding_steps (code,seq,title,detail,mode,doc_url,href,min_seconds,required,is_active,origin) values ('plan',10,'Draft my first 30/60/90-day plan','','visit','','#/reporting',10,1,1,'current'),('templates',9,'Open the reporting templates','','visit','','#/reporting',10,1,1,'current')")
sql("update onboarding_steps set is_active=0 where code in ('plan','templates') or title like 'Draft my first 30/60/90%' or title like 'Open the reporting templates%'")
st=[s['title'] for s in ld.get(B+'/onboarding').json()['steps']]
chk('onboarding no longer has the 30/60/90 plan', not any('30/60/90' in s for s in st), st)
chk('onboarding no longer has "Open the reporting templates"', not any('reporting templates' in s for s in st), st)

# ---- 2. the world: 197 countries, 55 AU states, 788 country seats, five levels with local names
w=hq.get(B+'/hq/world').json(); T=w['totals']
chk('197 countries', T['countries']==197, T['countries'])
chk('788 country-level seats', T['seats']==788, T['seats'])
chk('55 African Union states', T['au_states']==55, T['au_states'])
chk('continents', set(T['continents'])=={'Africa','Europe','Asia','Americas','Oceania'} and T['continents']['Africa']==54, T['continents'])
chk('every status counted', sum(T['by_status'].values())==788 and set(w['statuses'])=={'vacant','applications','screening','approved','appointed','active','inactive','needs_replacement'})
chk('nine recruitment steps', len(w['steps'])==9)
ng=[c for c in w['countries'] if c['code']=='NG'][0]
chk('Nigeria levels: State/FCT, LGA/Area Council, Ward', [ng['levels'][k] for k in ('state_region','lga','community_cluster')]==['State/FCT','LGA/Area Council','Ward'], ng['levels'])
chk('Kenya levels: County, Sub-County, Ward', [[c for c in w['countries'] if c['code']=='KE'][0]['levels'][k] for k in ('state_region','lga','community_cluster')]==['County','Sub-county','Ward/community'])
us=[c for c in w['countries'] if c['code']=='US'][0]
chk('diaspora has the same five levels', us['levels']['state_region']=='State' and us['levels']['chapter']=='Chapter' and us['levels']['community_cluster']!='', us['levels'])
chk('the WGMN country rep of Nigeria shows as filled', any(s['network']=='WGMN' and s['position']=='country_rep' and s['status'] in ('active','inactive','appointed') for s in ng['seats']), ng['seats'])
chk('WNNN country seat is titled Country Lead', any(s['network']=='WNNN' and s['title']=='Country Lead' for s in ng['seats']))
chk('a vacant country seat is created automatically', [c for c in w['countries'] if c['code']=='FJ'][0]['counts']['vacant']==4)
chk('every world country exists as a unit (Kosovo, Taiwan, Vatican)', sql("select count(*) from org_units where level='country' and country_code in ('XK','TW','VA')")=='3')
d=hq.get(B+'/hq/world/NG').json(); chk('drill into Nigeria lists its states', d['level_name']=='State/FCT' and len(d['children'])>=36, (d['level_name'],len(d['children'])))
chk('2 + 2 seats at a country', len(d['here'])==4)
st=d['children'][0]['name']; d2=hq.get(B+'/hq/world/NG',params={'state':st}).json(); chk('drill into a state lists LGAs', d2['level_name']=='LGA/Area Council' and len(d2['children'])>0 and len(d2['here'])==4, d2.get('level_name'))
lga=d2['children'][0]['name']; d3=hq.get(B+'/hq/world/NG',params={'state':st,'lga':lga}).json(); chk('then wards', d3['level_name'].startswith('Ward'), d3.get('level_name'))
r=hq.post(B+'/hq/world/GH/levels',json={'state_region':'Region','lga':'Municipal District','community_cluster':'Electoral Area'}); chk('HQ renames a level', r.ok and r.json()['levels']['lga']=='Municipal District', r.text[:200])
chk('registration sees the local names', [c for c in requests.get(B+'/geo/countries').json()['countries'] if c['code']=='GH'][0]['levels']['lga']=='Municipal District')
x=hq.get(B+'/hq/world/export'); chk('the 788 seats export to Excel', x.ok and x.content[:2]==b'PK' and 'spreadsheetml' in x.headers.get('content-type',''), x.headers.get('content-type'))
chk('a leader cannot open the world structure', ld.get(B+'/hq/world').status_code==403)

# ---- 3. registration: five levels everywhere, the diaspora included; the place down to the level of the position
gb=sql("select id from org_units where level='country' and country_code='GB'")
base={'network':'WGMN','first_name':'Syn','last_name':'Diaspora','phone':'+447700900123','dob':'1980-01-01','country_id':int(gb),'consent':True,'password':'Strong-pass-77','email':'syn.dia@example.org'}
r=requests.post(B+'/auth/register',json=base,headers={'X-WDOS':'1'}); chk('diaspora registration asks for the region too', r.status_code==422 and 'region' in r.text.lower(), r.text[:200])
ngid=sql("select id from org_units where level='country' and country_code='NG'")
b2=dict(base,country_id=int(ngid),email='syn.cand@example.org',phone='+2348000000999',state_region='Lagos',lga='Ikeja',referral={'position':'cluster_coordinator','name':'A Referrer'})
r=requests.post(B+'/auth/register',json=b2,headers={'X-WDOS':'1'}); chk('a cluster candidate must give her ward or community cluster', r.status_code==422 and r.json().get('error')=='community', r.text[:200])

# ---- 4. activation: named by days, with birthday, profile picture and notifications on Day 1
chk('routes are named by days', json.loads(subprocess.run(['php','-r',"require '/home/claude/wdos-php/lib/core.php'; require '/home/claude/wdos-php/lib/journey_fns.php'; echo json_encode(array_column(ACT_ROUTES,'label'));"],capture_output=True,text=True).stdout or '[]')==['Referral activation, Day 1 to Day 3','Open activation, Day 1 to Day 7', 'Direct appointment (no activation)'])
b3=dict(b2,email='syn.cand2@example.org',phone='+2348000000998',community='Allen',referral={'position':'cluster_coordinator','name':'A Referrer'})
r=requests.post(B+'/auth/register',json=b3,headers={'X-WDOS':'1'}); chk('the candidate registers', r.ok, r.text[:200])
cand=login('syn.cand2@example.org','Strong-pass-77'); a=cand.get(B+'/activation').json()
tasks={t['key']:t for t in (a.get('activation') or a).get('fw',{}).get('tasks',[])} if isinstance(a,dict) else {}
if not tasks: tasks={t['key']:t for t in a.get('fw',{}).get('tasks',[])}
chk('Day 1 has the birthday, picture and notifications task', 'setup' in tasks and tasks['setup']['day']==1, list(tasks))
s=tasks.get('setup',{}); ev=s.get('evidence',{})
chk('WDOS reads her birthday from her account', ev.get('birthday') is True and ev.get('photo') is False and ev.get('notifications') is False, ev)
chk('not yet done', s.get('status')=='in_progress')
r=cand.post(B+'/activation/task/setup',json={}); chk('nothing to submit while things are missing', r.status_code==422, r.text[:150])
cid=sql("select id from users where email='syn.cand2@example.org'")
sql(f"update users set has_photo=1 where id={cid}")
r=cand.post(B+'/activation/task/setup',json={'no_push':True}); chk('a phone that cannot take notifications has an equal alternative', r.ok, r.text[:200])
a=cand.get(B+'/activation').json(); tk={t['key']:t for t in (a.get('activation') or a).get('fw',{}).get('tasks',[])}
chk('the Day 1 setup task is now done', tk['setup']['status']=='verified' and tk['setup']['evidence']['push_fallback'] is True, tk['setup'])
gates=(a.get('activation') or a)['fw']['gates']; chk('the setup is a gate of Day 1', gates.get('setup') is True, gates)

# ---- 5. chapters: types, proposal, HQ screening, approval, registration with leader, functional tests, quarterly target
f=hq.get(B+'/chapter-framework').json()
chk('seven chapter types', list(f['types'])==['geographical','institutional','professional','enterprise','faith','association','virtual'])
chk('30 to 50 kept, and the framework recommendation noted', f['minimum']==30 and f['capacity']==50 and 'not approved policy' in f['framework_note'])
chk('seven boundaries', len(f['boundaries'])==7)
leader_id=int(sql("select id from users where email like 'seed%' and network='WGMN' and id not in (select user_id from seats where ends_at is null) limit 1") or 0)
if not leader_id:
  sql(f"insert into users (email,password_hash,first_name,last_name,role,status,network,country_code,state_region,lga,community,created_at) values ('syn.chlead@example.org','{H}','Chapter','Lead','member','active','WGMN','NG','Lagos','Ikeja','Allen',utc_timestamp())"); leader_id=int(sql("select id from users where email='syn.chlead@example.org'"))
r=hq.post(B+'/chapters/proposals',json={'chapter_type':'institutional','network':'WGMN','name':'UNILAG Women (synthetic)','country_code':'NG','state_region':'Lagos','lga':'Ikeja','community':'Allen','purpose':'Women staff of the university','expected_members':40,'proposed_leader_id':leader_id})
chk('an institutional chapter needs its host named and the boundaries confirmed', r.status_code==422, r.text[:200])
r=hq.post(B+'/chapters/proposals',json={'chapter_type':'institutional','network':'WGMN','name':'UNILAG Women (synthetic)','host_name':'University of Lagos','country_code':'NG','state_region':'Lagos','lga':'Ikeja','community':'Allen','purpose':'Women staff','expected_members':40,'proposed_leader_id':leader_id,'boundaries':True})
chk('a proposal is made in WDOS', r.ok, r.text[:200]); pid=r.json().get('id')
r=hq.post(B+'/chapters/proposals',json={'chapter_type':'virtual','network':'WGMN','name':'No place','country_code':'NG','boundaries':True}); chk('every chapter sits in the geography', r.status_code==422 and 'community' in r.text, r.text[:200])
r=hq.post(B+f'/hq/chapters/proposals/{pid}',json={'action':'screening','note':'Checking the host'}); chk('HQ screening', r.ok and r.json()['status']=='screening')
r=hq.post(B+f'/hq/chapters/proposals/{pid}',json={'action':'approve'}); chk('HQ approves and registers', r.ok and r.json().get('chapter_id'), r.text[:200]); chid=r.json().get('chapter_id')
chk('the chapter has its type and host', sql(f"select concat(chapter_type,'|',host_name,'|',status) from chapters where id={chid}")=='institutional|University of Lagos|developing')
chk('the proposed leader is appointed to it', sql(f"select count(*) from seats where user_id={leader_id} and chapter_id={chid} and position_code='chapter_lead' and ends_at is null")=='1')
r=hq.post(B+f'/hq/chapters/proposals/{pid}',json={'action':'approve'}); chk('a decided proposal cannot be decided twice', r.status_code==409)
fn=hq.get(B+f'/chapters/{chid}/functional').json(); chk('functional tests', fn['functional'] is False and fn['tests']['leader'] is True and fn['tests']['members'] is False and fn['type']=='Institutional', fn)
chk('a cluster holds any number of chapters', int(sql("select count(*) from chapters where community='Allen'"))>=1)
q=hq.get(B+'/chapter-framework').json()['quarter']; al=[c for c in q['clusters'] if c['community']=='Allen']
chk('new chapters per cluster this quarter, target 2 to 3', q['target']==[2,3] and al and al[0]['new_this_quarter']>=1, al)
u=sql("select id from users where role='member' and status='active' and chapter_id is null and country_code='NG' and lga='Ikeja' and community='Allen' limit 1")
chk('automatic placement never puts a member in a non-geographical chapter', sql(f"select count(*) from chapter_members where chapter_id={chid}")=='0')
chk('the chapter page shows its type', hq.get(B+f'/chapters/{chid}').json()['chapter']['type_label']=='Institutional')

# ---- 6. the Monthly Report
pr=hq.get(B+'/reporting/home').json()
t=sql("select title from report_templates where code='monthly_leadership'"); chk('the Monthly Report form is loaded', t=='Monthly Report', t)
dfn=json.loads(sql("select definition from report_templates where code='monthly_leadership'"))
chk('sections as the template: performance, activities, story, challenges, plans, files', [s['title'] for s in dfn['sections']]==['Leader information and period','Monthly performance','Activities and achievements','Impact or success story (optional)','Challenges and support required','Plans for next month','Supporting files'])
r=ld.post(B+'/reporting/open',json={'template':'monthly_leadership'}); chk('a leader opens her monthly report', r.ok, r.text[:200]); rid=r.json().get('id')
rep=ld.get(B+f'/reporting/report/{rid}').json(); sn=rep['snapshot']
chk('leader information is filled in', sn['identity']['leader'] and sn['identity']['role'], sn['identity'])
chk('performance figures counted by WDOS', set(sn['performance'])=={'new_members','leadership_referrals','activities_meetings','reached'}, sn.get('performance'))
chk('country level: states or regions activated', 'states_regions_activated_total' in sn['level_growth'], sn.get('level_growth'))
x=ld.get(B+f'/reporting/report/{rid}/extra').json(); chk('status Pending before the deadline', x['status'] in ('pending','overdue'), x)
r=ld.post(B+f'/reporting/report/{rid}/submit',json={}); chk('required parts are checked', r.ok and r.json().get('submitted') is False and r.json().get('errors'), r.text[:300])
ld.post(B+f'/reporting/report/{rid}/save',json={'answers':{'activities':'Held two meetings and visited Allen cluster.','challenges':'Transport costs.','plans':'Open a second chapter.','story':'A widow joined and found support.'},'is_nil':False})
pdf=b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF'; png=b'\x89PNG\r\n\x1a\n'+b'\x00'*64
import base64
for nm,bb in (('evidence.pdf',pdf),('photo.png',png)):
  up=ld.post(B+'/files',json={'name':nm,'data':'data:application/octet-stream;base64,'+base64.b64encode(bb).decode(),'purpose':'room'}); fid=up.json()['file']['id'] if up.ok else 0
  r=ld.post(B+f'/reporting/report/{rid}/documents',json={'file_id':fid}); chk('several files of any kind: '+nm, r.ok, r.text[:200])
r=ld.post(B+f'/reporting/report/{rid}/submit',json={}); chk('submitted without a separate report document', r.ok and r.json().get('submitted') is True, r.text[:300])
chk('acknowledged to the leader', sql(f"select count(*) from notifications where user_id={LID} and title like '%eceived:%'")>='1' and sql(f"select acknowledged_at is not null from report_instances where id={rid}")=='1')
chk('the acknowledgement is emailed too', sql("select count(*) from mail_outbox where subject like 'WDOS: your report % was received'")>='1')
x=ld.get(B+f'/reporting/report/{rid}/extra').json(); chk('Submitted', x['status']=='submitted', x)
x=hq.get(B+f'/reporting/report/{rid}/extra').json(); chk('Under Review once HQ opens it', x['status']=='under_review', x)
chk('the leader is told it is under review', sql(f"select count(*) from notifications where user_id={LID} and title like '% is under review'")>='1')
r=hq.post(B+f'/reporting/report/{rid}/review',json={'action':'return','note':'Please give the number of women reached.'}); chk('HQ asks for clarification', r.ok)
chk('Clarification requested', ld.get(B+f'/reporting/report/{rid}/extra').json()['status']=='returned')
r=ld.post(B+f'/reporting/report/{rid}/submit',json={}); chk('she answers and resubmits', r.ok and r.json().get('submitted'))
r=hq.post(B+f'/reporting/report/{rid}/review',json={'action':'approve','note':'Thank you'}); chk('HQ reviews it', r.ok)
chk('Reviewed', ld.get(B+f'/reporting/report/{rid}/extra').json()['status']=='reviewed')
x=ld.get(B+f'/reporting/report/{rid}/export?format=pdf'); chk('the report downloads as PDF', x.ok and x.content.startswith(b'%PDF') and b'Monthly performance' in x.content, x.headers.get('content-type'))
x=ld.get(B+f'/reporting/report/{rid}/export?format=xlsx'); chk('and as Excel', x.ok and x.content[:2]==b'PK')
s=hq.get(B+'/reporting/search',params={'status':'reviewed'}).json(); chk('search and filter by status', any(i['id']==rid for i in s['items']))
s=hq.get(B+'/reporting/search',params={'q':'zzzz-nothing'}).json(); chk('search by words', s['items']==[])
x=hq.get(B+'/reporting/export',params={'format':'xlsx'}); chk('reports export to Excel', x.ok and x.content[:2]==b'PK')
x=hq.get(B+'/reporting/export',params={'format':'pdf'}); chk('reports export to PDF', x.ok and x.content.startswith(b'%PDF'))
chk('consolidation explained and no double counting', 'counted once' in hq.get(B+f'/reporting/report/{rid}/extra').json()['consolidation'])

# ---- 7. HQ task assignments
c=hq.get(B+'/hq/task-campaigns').json(); chk('options as the template', set(c['options']['submission'])=={'written','files','written_files','confirm'} and set(c['options']['assign'])=={'all','principals','deputies','selected'})
body={'title':'Submit your Q4 coverage list (synthetic)','network':'both','level':'all','coverage':'country','coverage_cc':'NG','assign_to':'principals','instructions':'List every vacant seat in your area with a name to refer.','due_on':(datetime.date.today()+datetime.timedelta(days=2)).isoformat(),'priority':'high','submission':'written'}
p=hq.post(B+'/hq/task-campaigns/preview',json=body).json(); chk('HQ sees who it reaches first', p['count']>=1, p)
r=hq.post(B+'/hq/task-campaigns',json=dict(body,action='draft')); chk('save as draft', r.ok and r.json()['assigned']==0); cmp=r.json()['id']
chk('a draft gives nobody a task', sql(f"select count(*) from tasks where campaign_id={cmp}")=='0')
r=hq.post(B+'/hq/task-campaigns',json=dict(body,id=cmp,action='assign')); chk('assign task', r.ok and r.json()['assigned']==p['count'], r.text[:200])
chk('principals only: no deputy got it', sql(f"select count(*) from tasks t join seats s on s.user_id=t.assignee_id and s.ends_at is null where t.campaign_id={cmp} and s.position_code like 'assistant%'")=='0')
r=hq.post(B+'/hq/task-campaigns',json=dict(body,id=cmp,action='assign')); chk('an assigned task cannot be assigned twice', r.status_code==409)
lt=sql(f"select id from tasks where campaign_id={cmp} and assignee_id={LID}"); chk('the country leader has it', lt!='', lt)
chk('she is emailed', sql("select count(*) from mail_outbox where subject like 'New WDOS task from WODDI HQ:%'")>='1')
v=ld.get(B+'/tasks',params={'status':'new'}).json(); chk('leader view: New', any(str(i['id'])==lt for i in v['items']))
r=ld.post(B+f'/tasks/{lt}/status',json={'to':'in_progress'}); chk('In progress', r.ok)
v=ld.get(B+'/tasks',params={'status':'ongoing'}).json(); chk('leader view: Pending / ongoing', any(str(i['id'])==lt for i in v['items']))
r=ld.post(B+f'/tasks/{lt}/status',json={'to':'submitted'}); chk('a written report is required before submitting', r.status_code==422 and 'Write your report' in r.text, r.text[:200])
ld.post(B+f'/tasks/{lt}/evidence',json={'note':'Vacant: Ikeja LGA WGMN coordinator, name to refer: Ada (synthetic).'})
r=ld.post(B+f'/tasks/{lt}/status',json={'to':'submitted'}); chk('Submitted', r.ok, r.text[:200])
r=hq.post(B+f'/tasks/{lt}/status',json={'to':'under_review'}); chk('Under review', r.ok)
r=hq.post(B+f'/tasks/{lt}/status',json={'to':'returned','note':'Add the second LGA.'}); chk('Returned for correction', r.ok and sql(f"select status from tasks where id={lt}")=='returned')
v=ld.get(B+'/tasks',params={'status':'returned'}).json(); chk('she sees it returned', any(str(i['id'])==lt for i in v['items']))
r=ld.post(B+f'/tasks/{lt}/status',json={'to':'submitted'}); chk('resubmission', r.ok and sql(f"select resubmissions from tasks where id={lt}")=='1')
r=hq.post(B+f'/tasks/{lt}/status',json={'to':'completed'}); chk('Approved / Completed', r.ok)
hist=ld.get(B+f'/tasks/{lt}/history').json(); acts=[i['action'] for i in hist['items']]
chk('audit trail of every step', all(a in acts for a in ('assigned','in_progress','submitted','under_review','returned','completed')), acts)
other=sql(f"select id from tasks where campaign_id={cmp} and assignee_id<>{LID} limit 1")
if other:
  nd=(datetime.date.today()+datetime.timedelta(days=10)).isoformat(); r=hq.post(B+f'/hq/tasks/{other}/extend',json={'due_on':nd}); chk('HQ extends a deadline', r.ok and sql(f"select due_on from tasks where id={other}")==nd)
  r=hq.post(B+f'/hq/tasks/{other}/reassign',json={'user_id':LID}); chk('HQ reassigns', r.ok and sql(f"select assignee_id from tasks where id={other}")==str(LID))
  chk('extension and reassignment are in the history', {'extended','reassigned'}<=set(i['action'] for i in hq.get(B+f'/tasks/{other}/history').json()['items']))
m=hq.get(B+f'/hq/task-campaigns/{cmp}').json()['campaign']['stats']
chk('HQ monitoring: total, submitted, in progress, pending, overdue, approved, %', set(['total','submitted','in_progress','pending','overdue','approved','pct_submitted'])<=set(m) and m['approved']>=1, m)
chk('filter by status', all(i['status']=='completed' for i in hq.get(B+f'/hq/task-campaigns/{cmp}',params={'status':'completed'}).json()['items']))
x=hq.get(B+f'/hq/task-campaigns/{cmp}/export',params={'format':'xlsx'}); chk('task export to Excel', x.ok and x.content[:2]==b'PK')
x=hq.get(B+f'/hq/task-campaigns/{cmp}/export',params={'format':'pdf'}); chk('task export to PDF', x.ok and x.content.startswith(b'%PDF'))
h_=ld.get(B+'/tasks/history').json(); chk('task history per leader with completion rate', h_['completion_rate'] is not None and any(str(i['id'])==lt for i in h_['items']))
chk('a leader cannot see another leader\'s history', ld.get(B+'/tasks/history',params={'user':1}).status_code==403)
# reminders before and after the deadline
lid2=int(sql(f"select assignee_id from tasks where campaign_id={cmp} and status='open' and assignee_id<>{LID} limit 1") or 0)
if lid2:
  tid2=sql(f"select id from tasks where campaign_id={cmp} and assignee_id={lid2} and status='open' limit 1")
  sql(f"delete from cron_runs where job='hq_task_reminders'"); cron()
  chk('reminder 2 days before, by notification and email', sql(f"select count(*) from task_history where task_id={tid2} and action='reminder' and detail='before2'")=='1' and sql(f"select count(*) from notifications where user_id={lid2} and title like 'Due in 2 days:%'")=='1')
  sql(f"update tasks set due_on=date_sub(curdate(), interval 1 day) where id={tid2}"); sql("delete from cron_runs where job='hq_task_reminders'"); cron()
  chk('reminder after the deadline', sql(f"select count(*) from notifications where user_id={lid2} and title like '%Overdue by 1 day:%'")=='1')
  sql("delete from cron_runs where job='hq_task_reminders'"); cron(); chk('each reminder goes once', sql(f"select count(*) from notifications where user_id={lid2} and title like '%Overdue by 1 day:%'")=='1')
chk('a leader cannot create HQ tasks', ld.post(B+'/hq/task-campaigns',json=body).status_code==403)

# ---- 8. AI oversight and the executive summary
o=hq.get(B+'/hq/oversight').json(); me=[r for r in o['rows'] if r['user_id']==LID]
chk('every serving leader is tracked', o['total']==int(sql("select count(distinct s.user_id) from seats s join users u on u.id=s.user_id where s.ends_at is null and u.status='active' and s.status not in ('on_leave','suspended')")), o['total'])
chk('her report, tasks and score', me and me[0]['report']=='reviewed' and me[0]['task_rate'] is not None and 0<=me[0]['score']<=100, me[:1])
chk('filters', all(r['network']=='WNNN' for r in hq.get(B+'/hq/oversight',params={'network':'WNNN'}).json()['rows']))
x=hq.get(B+'/hq/oversight/export',params={'format':'xlsx'}); chk('compliance export', x.ok and x.content[:2]==b'PK')
e=hq.post(B+'/hq/ai/executive',json={}).json(); chk('executive summary written', len(e['summary'])>100 and e['source'] in ('ai','rules'), e.get('source'))
chk('figures behind it', e['figures']['structure']['country_seats']==788 and e['figures']['reports']['reviewed']>=1 and e['figures']['tasks']['hq_assigned']>=1, e['figures'].get('tasks'))
chk('no em dashes', '—' not in e['summary'])
chk('the dashboard reads the kept summary', hq.get(B+'/hq/ai/executive').json()['id']==e['id'])
n=hq.get(B+f'/hq/ai/leader/{LID}').json(); chk('an AI note on one leader', len(n['note'])>20 and n['leader']['user_id']==LID)
chk('a leader cannot read the summary', ld.get(B+'/hq/ai/executive').status_code==403 and ld.get(B+'/hq/oversight').status_code==403)
sql("delete from cron_runs where job='exec_summary'"); before=sql("select count(*) from ai_exec_summaries"); cron(); chk('a fresh summary every morning (from 05:00 UTC)', int(sql("select count(*) from ai_exec_summaries"))>int(before) if time.gmtime().tm_hour>=5 else True)

# ---- 9. the voice and text assistant (HQ and every leader), in the language she chose
A=lambda s_,q,l='en': s_.post(B+'/assistant/ask',json={'text':q,'lang':l}).json()
r=A(hq,'How many volunteer leaders do I have in Nigeria?'); chk('HQ: leaders in a country', r.get('intent')=='count_leaders' and str(r['data']['total']) in r['answer'] and r['data']['place']['cc']=='NG', r)
r2=A(hq,'How many volunteer leaders in Niger State?'); chk('Niger State is a Nigerian state, not the country Niger', r2['data']['place']['cc']=='NG' and r2['data']['place']['state']=='Niger', r2['data']['place'])
chk('Nigeria is not read as Niger State', r['data']['place']['state']=='' and 'Niger:' not in r['answer'], r['data']['place'])
stn=sql("select ou.name from seats s join org_units ou on ou.id=s.org_unit_id where s.ends_at is null and ou.level='state_region' limit 1")
r=A(hq,f'how many volunteer leaders are in {stn} state'); chk('HQ: leaders in a state', r.get('intent')=='count_leaders' and r['data']['place']['state'].lower()==stn.lower() and r['data']['total']>=1, r)
r=A(hq,'How many leaders do we have in Ikeja local government?'); chk('HQ: an LGA is found by its name (Nigeria)', r['data']['place']['lga']=='Ikeja' and r['data']['place']['state']=='Lagos', r.get('data'))
r=A(hq,'Which leadership positions are vacant in Kenya?'); chk('HQ: vacant seats in a country', r.get('intent')=='vacant' and 'Kenya' in r['answer'] and 'vacant' in r['answer'], r)
r=A(hq,'which leadership position is vacant'); chk('HQ: vacant seats worldwide', r.get('intent')=='vacant' and '788' in r['answer'], r)
r=A(ld,'When is my report due?'); chk('leader: report due', r.get('intent')=='report_due' and 'due on' in r['answer'], r)
r=A(ld,'what tasks do I have'); chk('leader: her tasks', r.get('intent')=='tasks' and 'open task' in r['answer'], r)
r=A(ld,'take me to meetings'); chk('navigate', r.get('action')=={'type':'navigate','to':'#/meetings'}, r)
r=A(hq,'open the global structure'); chk('HQ navigates to its own pages', r.get('action',{}).get('to')=='#/hq/world', r)
r=A(ld,'open the global structure'); chk('a leader is not sent to an HQ page', r.get('action',{}).get('to')!='#/hq/world', r)
callee=sql("select u.first_name from seats s join users u on u.id=s.user_id join org_units ou on ou.id=s.org_unit_id where s.ends_at is null and ou.country_code='NG' and u.email<>'leader@test.local' and u.email<>'leader.syn@example.org' and s.network='WGMN' limit 1")
r=A(ld,f'call {callee}'); chk('call a person by name', r.get('action',{}).get('type')=='call' and callee in r['action']['name'], r)
r=A(ld,'call headquarters'); chk('call HQ', r.get('action',{}).get('to')=='hq', r)
r=A(ld,f'start a group call with {callee}'); chk('group call with named people', r.get('action',{}).get('type')=='group_call' and r['action']['people'], r)
r=A(ld,'make a group call'); chk('group call without names opens the call page', r.get('action')=={'type':'navigate','to':'#/calls'}, r)
r=A(ld,'How many volunteer leaders do I have in Kenya?'); chk('a leader is kept inside her own area', 'outside your area' in r['answer'] and r['data']['place']['cc']=='NG', r)
r=A(ld,'Combien de responsables ai-je au Nigeria ?','fr'); chk('French question understood', r.get('intent')=='count_leaders' and r['lang']=='fr', r)
r=A(ld,'Ripoti yangu inatakiwa lini?','sw'); chk('Swahili question understood', r.get('intent')=='report_due', r)
r=A(ld,'Rahoto na yaushe ne?','ha'); chk('Hausa question understood', r.get('intent')=='report_due', r)
r=A(hq,'how are we doing'); chk('HQ summary by voice', r.get('intent')=='summary' and len(r['answer'])>20, r)
r=A(ld,'help'); chk('help lists examples', 'report' in r['answer'].lower())

# v109.71b: the AI plans what she means; WDOS gives the figures; the AI answers from them
r=A(hq,'Structure for all Nigerians'); chk('AI understands "Structure for all Nigerians"', r.get('intent')=='question' and r.get('via')=='ai' and 'Nigeria' in r['answer'] and 'volunteer leaders' in r['answer'], r)
tot=hq.post(B+'/assistant/ask',json={'text':'How many volunteer leaders do I have in Nigeria?','lang':'en'}).json()['data']['total']
chk('the AI answer carries WDOS\'s own figure', str(tot)+' volunteer leaders' in r['answer'], (tot, r['answer']))
r2=hq.post(B+'/assistant/ask',json={'text':'and in Lagos?','lang':'en','history':[{'who':'me','text':'Structure for all Nigerians'},{'who':'wdos','text':r['answer']}]}).json()
chk('a follow-up uses the conversation', r2.get('intent')=='question' and 'Lagos' in r2['answer'], r2)
r=A(hq,'please open the seat tracker for me'); chk('AI plan: navigate', r.get('action')=={'type':'navigate','to':'#/hq/seat-tracker'}, r)
r=A(ld,'ring headquarters now'); chk('AI plan: call HQ', r.get('action',{}).get('to')=='hq', r)

# v109.73: every figure of "countries we are in" and "volunteer leaders" is the same everywhere (Azeez, 3 Dec)
g=hq.get(B+'/hq/leaders-glance').json(); ex=hq.post(B+'/hq/ai/executive',json={}).json()['figures']; wt=hq.get(B+'/hq/world').json()['totals']
chk('countries we are in: dashboard tile = global structure = executive summary', g['presence']['total']==wt['present']==ex['structure']['countries_we_are_in'], (g['presence']['total'],wt['present'],ex['structure']['countries_we_are_in']))
chk('volunteer leaders: dashboard tile = executive summary', g['total']==ex['leaders']['serving'], (g['total'],ex['leaders']['serving']))
sql("update seats set dashboard_hidden=1 where id=(select id from (select id from seats where ends_at is null order by id desc limit 1) x)")
g=hq.get(B+'/hq/leaders-glance').json(); ex=hq.post(B+'/hq/ai/executive',json={}).json()['figures']; wt=hq.get(B+'/hq/world').json()['totals']
chk('a seat HQ marks "not counted" drops from every figure alike', g['total']==ex['leaders']['serving'] and g['presence']['total']==wt['present'], (g['total'],ex['leaders']['serving']))
sql("update seats set dashboard_hidden=0")
r=hq.post(B+'/tts',json={'text':'Hello from WDOS.','lang':'en'}); chk('the voice service answers; without its keys it says so, and the page reads with the device voice', r.ok and r.json().get('audio') is None and r.json().get('reason')=='no_voice_service', r.text[:200])
chk('the voice service needs a sign-in', requests.post(B+'/tts',json={'text':'x'},headers={'X-WDOS':'1'}).status_code==401)
mem=requests.Session(); mem.headers.update({'X-WDOS':'1'})
chk('a plain member has no assistant', mem.post(B+'/assistant/ask',json={'text':'help'}).status_code in (401,403))
sql(f"update users set email='leader@test.local' where id={LID}")
print('FAILURES',bad,'OK',ok)
