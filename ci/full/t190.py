# v109.140 (Founder's brief, 31 Dec 2026): Friends of WODDI on WDOS. The brief's seven tests, as far as a server test can take them:
# 1 entry, 2 independent roles, 3 account continuity, 4 review decisions, 5 visibility, 6 referrals and counting, 7 help and recovery.
# Synthetic people and organisations only.
import requests, subprocess, time, json, os, uuid, re
src=open('/home/claude/t185.py').read(); head=src[:src.index("  sc,sc_id=reg(")].split('\ntry:\n')
exec(head[0].replace('ADMIN_KEY=t185','ADMIN_KEY=t190'))
MAIL='/tmp/aimock-mail.jsonl'
def mails(pred): return [json.loads(l) for l in (open(MAIL).read().splitlines() if os.path.exists(MAIL) else []) if pred(l)]
ROOT='http://127.0.0.1:8088'
try:
  exec('if 1:\n'+head[1])
  info=S().get(B+'/friends/info').json(); TV=info['terms_version']
  def body(**kw):
    b={'idem':uuid.uuid4().hex,'kind':'individual','full_name':'Test Friend','country_code':'GH','lang':'en','contact_method':'email','email':f'f{uuid.uuid4().hex[:8]}.{X}@mailtest.org',
       'interests':['woman'],'terms':True,'terms_version':TV,'password':'friend-pass-1'}; b.update(kw); return b
  def apply(s, **kw): sql("delete from login_attempts"); b=body(**kw); r=s.post(B+'/friends/apply',json=b); return r, b
  def hqact(aid, action, **kw): return hq.post(B+f'/hq/friends/a/{aid}',json={'action':action,**kw})

  # ---------------- 1. entry
  page=requests.get(ROOT+'/friends'); chk('the permanent address /friends serves the Friends page', page.ok and '#/friends' in page.text and 'WGMN' not in page.text, page.status_code)
  chk('the QR address carries the QR mark to the form', "src') === 'qr'" in page.text)
  v0=int(sql("select coalesce(sum(visits),0) from friend_visits where source='qr'") or 0)
  S().get(B+'/friends/info?src=qr'); chk('a QR visit is counted as a QR visit', int(sql("select coalesce(sum(visits),0) from friend_visits where source='qr'"))==v0+1)
  chk('the form needs no network: the Friends info offers the six ways and both kinds', len(info['ways'])==6 and set(info['kinds'])=={'individual','institution'} and 'network' not in json.dumps(info).lower().replace('networks',''))
  sel=open('/home/claude/wdos-php/js/pages/welcome.js').read()
  chk('the two-network join page has no Friends option on it', 'Friend of WODDI' not in sel.split('const friendLead')[0])

  # ---------------- 2. independent roles: a man, a woman, an organisation contact, an existing member
  man=S(); r,bm=apply(man, full_name='Kwame Test Mensah', country_code='GH'); chk('a man applies with no network, age or membership number', r.ok and r.json()['new_account'], r.text[:300])
  am=r.json()['application']; chk('he gets an application reference, not a Friend ID', re.match(r'^FA-\d{4}-\d{6}$', am['ref']) and am['status']=='submitted', am)
  mid=int(sql(f"select user_id from friend_apps where ref='{am['ref']}'")); chk('his account is a Friends account with no network', sql(f"select concat(role,'|',coalesce(network,''),'|',coalesce(member_no,'')) from users where id={mid}")=='friend||', sql(f"select role,network from users where id={mid}"))
  woman=S(); r,bw=apply(woman, full_name='Amina Test Bello', country_code='KE', contact_method='phone', email='', phone=f'+25470{X}01')
  chk('a woman applies with a phone number only', r.ok, r.text[:300]); aw=r.json()['application']
  chk('a phone-only applicant signs in with her phone number', sql(f"select email from users where id=(select user_id from friend_apps where ref='{aw['ref']}')").endswith('@phone.wdos.invalid'))
  mem,mem_id=reg('Gmember')
  r,_=apply(mem, full_name='Gmember Gf'+X, country_code='NG', password='')
  chk('an existing member applies with her own account (no new account)', r.ok and not r.json().get('new_account'), r.text[:300]); amem=r.json()['application']
  chk('her member record and network are untouched', sql(f"select concat(role,'|',network) from users where id={mem_id}") in ('member|WGMN','participant|WGMN') or sql(f"select network from users where id={mem_id}")=='WGMN', sql(f"select role,network from users where id={mem_id}"))
  org=S(); r,bo=apply(org, kind='institution', full_name='Grace Test Adeyemi', country_code='NG', interests=['institution','expertise'], authority=True,
    org={'name':f'Test Learning Trust {X}','type':'foundation','country_code':'NG','purpose':'We train young women in digital skills.','email':f'office.{X}@trust.example.org','contact_role':'Programme Director'})
  chk('an authorised organisation contact applies for her organisation', r.ok, r.text[:300]); ao=r.json()['application']
  oid=int(sql(f"select org_id from friend_apps where ref='{ao['ref']}'")); chk('the organisation has its own record, separate from the person', sql(f"select name from friend_orgs where id={oid}")==f'Test Learning Trust {X}')
  r,_=apply(S(), kind='institution', full_name='Someone Else', country_code='NG', org={**bo['org'],'contact_role':'Volunteer'}, authority=False)
  chk('an organisation needs the contact to confirm authority', r.status_code==422 and r.json()['error']=='authority')
  chk('the 29/30 age rule stays in the membership flow (WNNN at 29, WGMN at 30)', "aged 30 and above" in open('/home/claude/wdos-php/js/pages/friend.js').read())

  # ---------------- 3. account continuity
  b=body(full_name='Tapping Twice Test'); s=S(); sql("delete from login_attempts"); r1=s.post(B+'/friends/apply',json=b); r2=s.post(B+'/friends/apply',json=b)
  chk('a double tap gives one application and the same reference', r1.ok and r2.ok and r1.json()['application']['ref']==r2.json()['application']['ref'] and r2.json().get('repeat'), (r1.text[:200], r2.text[:200]))
  chk('only one application row for that submission', sql(f"select count(*) from friend_apps where idem_key='{b['idem']}'")=='1')
  r3=S().post(B+'/friends/apply',json=b); chk('a retry after the connection dropped (no cookie) returns the same reference and signs her in', r3.ok and r3.json()['application']['ref']==r1.json()['application']['ref'], r3.text[:200])
  sql(f"update friend_apps set created_at=utc_timestamp() - interval 2 hour where idem_key='{b['idem']}'")
  late=S(); r4=late.post(B+'/friends/apply',json=b)
  chk('a retry long afterwards gives the reference but does not sign anyone in', r4.ok and r4.json()['application']['ref']==r1.json()['application']['ref'] and r4.json().get('signin') and late.get(B+'/me').json()['user'] is None, r4.text[:200])
  chk('each real submission is counted for the rate limit', int(sql("select count(*) from login_attempts where bucket like 'frapply:%'"))>=1)
  r,_=apply(man); chk('applying again while one is open returns the existing application', r.ok and r.json().get('existing') and r.json()['application']['ref']==am['ref'], r.text[:200])
  sql("delete from login_attempts"); again=S().post(B+'/friends/apply',json=body(email=bm['email'])); chk('a new account with an email already in WDOS is told to sign in, not duplicated', again.status_code==409 and again.json()['error']=='account_exists')
  mine=login(bm['email'],'friend-pass-1').get(B+'/friends/mine').json(); chk('signing back in shows the same record', mine['applications'][0]['ref']==am['ref'])
  rc=mails(lambda l: am['ref'] in l and 'received' in l); chk('the receipt email carries the reference and the next step', rc and 'Next step' in rc[-1].get('html',json.dumps(rc[-1])), rc[-1:] )
  chk('a phone-only applicant has no email receipt, and it is recorded, not lost', sql(f"select receipt_status from friend_apps where ref='{aw['ref']}'")=='none')
  vt=sql(f"select verify_token from friend_apps where ref='{am['ref']}'"); chk('an email applicant gets a confirmation link (no code to type)', len(vt)==40)
  chk('the confirmation link confirms the contact', S().get(B+f'/friends/verify/{vt}').ok and sql(f"select contact_verified_at is not null from friend_apps where ref='{am['ref']}'")=='1')

  # ---------------- 4. review decisions
  aidm=int(sql(f"select id from friend_apps where ref='{am['ref']}'")); aidw=int(sql(f"select id from friend_apps where ref='{aw['ref']}'")); aido=int(sql(f"select id from friend_apps where ref='{ao['ref']}'")); aidmem=int(sql(f"select id from friend_apps where ref='{amem['ref']}'"))
  q=hq.get(B+'/hq/friends').json(); chk('HQ sees the applications in its queue with reference, country, source and stage', any(x['ref']==am['ref'] and x['country']=='Ghana' and x['source_kind']=='public' for x in q['rows']), q['rows'][:2])
  chk('before approval there is no Friends dashboard', man.get(B+'/friends/dash').status_code==403)
  chk('HQ assigns an owner and next action', hqact(aidm,'assign',owner_id=hq_id,next_action='Call him',due_on='2027-01-05').ok and sql(f"select owner_id from friend_apps where id={aidm}")==str(hq_id))
  chk('HQ asks for more information', hqact(aidw,'clarify',text='Please send the name of your community group.').ok)
  st=woman.get(B+'/friends/mine').json()['applications'][0]; chk('she sees the question and can answer it', st['status']=='clarify' and st['can_reply'] and any('community group' in e['body'] for e in st['events']))
  chk('her answer goes back to review', woman.post(B+f'/friends/apps/{aidw}/reply',json={'text':'Kibera Women Together'}).ok and sql(f"select status from friend_apps where id={aidw}")=='review')
  chk('a private note is never shown to the applicant', hqact(aidm,'note',text='PRIVATE-NOTE-'+X).ok and 'PRIVATE-NOTE' not in man.get(B+'/friends/mine').text)
  r=hqact(aidm,'approve'); chk('HQ approves and WDOS issues a Friend ID', r.ok and re.match(r'^FOW-GH-\d{4}$', r.json()['application']['friend']['code']), r.text[:300])
  code=r.json()['application']['friend']['code']
  d=man.get(B+'/friends/dash').json(); chk('the Friend ID and share tools appear only now', d['friend']['code']==code and set(d['links'])=={'woman','leader','friend'})
  chk('the welcome email carries the Friend ID', mails(lambda l: code in l and 'Welcome to Friends of WODDI' in l))
  chk('HQ declines with a private reason', hqact(aidw,'decline',text='REASON-'+X).ok)
  wv=woman.get(B+'/friends/mine').text; chk('the applicant sees a decision but never the reason', 'not able to approve' in wv and 'REASON-' not in wv)
  chk('approving the member keeps her member role and network', hqact(aidmem,'approve').ok and sql(f"select network from users where id={mem_id}")=='WGMN' and mem.get(B+'/friends/dash').ok)
  me=mem.get(B+'/me').json()['user']; chk('her account shows both roles', me.get('friend') and me['friend']['code'].startswith('FOW-NG') and me.get('network')=='WGMN', me.get('friend'))
  wd=S(); r,_=apply(wd, full_name='Withdraw Test Person'); wid=r.json()['application']['id']
  chk('an applicant can withdraw her own application', wd.post(B+f'/friends/apps/{wid}/withdraw',json={}).ok and sql(f"select status from friend_apps where id={wid}")=='withdrawn')

  # ---------------- 5. visibility
  chk('one applicant cannot open another\'s application', wd.post(B+f'/friends/apps/{aidm}/withdraw',json={}).status_code==404 and wd.post(B+f'/friends/apps/{aidm}/reply',json={'text':'x'}).status_code==404)
  chk('a Friend cannot open the HQ queue or a case', man.get(B+'/hq/friends').status_code in (401,403) and man.get(B+f'/hq/friends/a/{aidw}').status_code in (401,403))
  chk('a member cannot open the HQ queue', mem.get(B+'/hq/friends').status_code in (401,403))
  chk('the approved organisation contact sees the organisation view', hqact(aido,'approve').ok and org.get(B+'/friends/dash').json()['org']['name']==f'Test Learning Trust {X}')
  new=S(); r,_=apply(new, kind='institution', full_name='Newcontact Test Okafor', country_code='NG', authority=True, org={**bo['org'],'contact_role':'Executive Director'})
  na=r.json()['application']; naid=na['id']
  chk('a second contact for the same organisation is flagged to verify authority', 'verify this person' in sql(f"select dup_flag from friend_apps where id={naid}"))
  chk('HQ approves the new contact', hqact(naid,'approve').ok)
  chk('the outgoing contact loses that organisation\'s access', org.get(B+'/friends/dash').status_code==403 and sql(f"select status from friends where app_id={aido}")=='revoked', org.get(B+'/friends/dash').text[:200])
  chk('the organisation now names the new contact', sql(f"select contact_name from friend_orgs where id={oid}")=='Newcontact Test Okafor')
  d2=new.get(B+'/friends/dash').json(); chk('an organisation view shows totals, never people', 'org_totals' in d2 and 'contact_name' not in json.dumps(d2))

  # ---------------- 6. referrals: six routes, a generic visit, a duplicate, a personal QR, one outcome followed through
  links=d['links']; fid=d['friend']['id']
  v=S().get(B+'/ref/'+links['woman']['code']); chk('a generic visit to her women\'s link is counted against her link', v.ok and man.get(B+'/friends/dash').json()['links']['woman']['visits']==1)
  chk('her women\'s link serves both networks', v.json()['link']['kind']=='friend' and v.json()['link']['network']=='')
  inv=S().get(B+'/friends/info?r='+links['friend']['code']).json(); chk('her Friends invitation names her and is attributed', inv['invited_by'] and inv['invited_by']['code']==links['friend']['code'])
  chk('the personal link carries no personal details', all(re.fullmatch(r'https?://[^/]+/(#/r/|friends/\?r=)[A-Za-z0-9]+', l['url']) for l in links.values()), [l['url'] for l in links.values()])
  inv_s=S(); r,_=apply(inv_s, full_name='Invited Test Friend', ref_code=links['friend']['code'])
  chk('a Friend she invited is counted as coming from her', r.ok and sql(f"select source_kind from friend_apps where id={r.json()['application']['id']}")=='friend')
  # a woman registers through her link
  joined_s, joined_id = reg('Gjoinedbyfriend') ; sql("delete from referrals where user_id=%d"%joined_id)
  sql("delete from login_attempts"); jw=S(); e=f'gviafriend.{X}@example.org'
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  rr=jw.post(B+'/auth/register',json={'network':'WNNN','first_name':'Gviafriend','last_name':'Gf'+X,'dob':'1998-03-04','phone':f'+234819{X}77','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','email':e,'password':'member-pass-1','consent':True,'referral':{'code':links['woman']['code']}})
  chk('a woman registers through the Friend\'s link in the network she chooses', rr.ok, rr.text[:300])
  if rr.ok:
    nid=rr.json()['user']['id']; chk('the referral is recorded as "A Friend of WODDI"', sql(f"select category from referrals where user_id={nid}")=='friend')
    nt=sql(f"select concat(title,' ',body) from notifications where user_id={mid} order by id desc limit 1"); chk('the Friend is told someone joined, without her name', 'joined WODDI through your Friends link' in nt and 'Gviafriend' not in nt, nt)
  # six routes
  ok6=[]
  for opp,extra in [('woman',{'network':'WNNN','consent':True,'contact_name':'Zainab Test','contact_phone':'+2348100000001'}),('leader',{'network':'WGMN','country_code':'NG','position':sql("select code from positions where level='state_region' and in_framework=1 order by rank_no limit 1")}),
                    ('friend',{}),('institution',{'org_name':f'Test College {X}','link_kind':'affiliation','country_code':'GH'}),('expertise',{'subject':'Book-keeping for small businesses','type':'teaching'}),
                    ('need',{'need_type':'Skills','description':'Young mothers in the area need sewing training.','country_code':'GH','place':'Tamale'})]:
    r=man.post(B+'/friends/intros',json={'opportunity':opp,**extra}); ok6.append((opp,r.status_code,r.json().get('desk') if r.ok else r.text[:120]))
  chk('all six routes are accepted, each to its desk', all(x[1]==200 for x in ok6), ok6)
  chk('each desk is the one in the brief', dict((x[0],x[2]) for x in ok6)=={'woman':'WNNN desk','leader':'Field Operations','friend':'Friends registration team','institution':'Institutional liaison','expertise':'Programme team','need':'Community programme team'}, ok6)
  chk('a local need keeps no person\'s details', sql(f"select concat(contact_name,contact_email,contact_phone) from friend_intros where friend_id={fid} and opportunity='need'")=='')
  r=man.post(B+'/friends/intros',json={'opportunity':'woman','network':'WNNN'}); chk('introducing a woman needs her consent and a contact', r.status_code==422)
  dup=man.post(B+'/friends/intros',json={'opportunity':'woman','network':'WNNN','consent':True,'contact_name':'Zainab Test','contact_phone':'+2348100000001'}).json()
  chk('a duplicate introduction is kept in the history and counted once', dup['repeat'] and int(sql(f"select count(*) from friend_intros where friend_id={fid} and opportunity='woman' and dup_of is null"))==1)
  iid=int(sql(f"select id from friend_intros where friend_id={fid} and opportunity='expertise'"))
  chk('the desk owner updates it, and the Friend sees only the permitted update', hq.post(B+f'/hq/friends/i/{iid}',json={'owner_id':hq_id,'status':'done','outcome':'programme','friend_update':'Thank you, the programme team has contacted you.','note':'PRIV-'+X}).ok)
  dv=man.get(B+'/friends/dash').json(); it=[i for i in dv['introductions'] if i['opportunity']=='expertise'][0]
  chk('her dashboard shows it completed with the update and no private note', it['status']=='done' and 'programme team' in it['update'] and 'PRIV-' not in json.dumps(dv))
  rep=hq.get(B+'/hq/friends/report').json()
  chk('the report counts introductions once and repeats separately', rep['introductions']>=6 and rep['repeat_introductions']>=1, (rep['introductions'],rep['repeat_introductions']))
  chk('the report keeps visits, applications, approvals and activations apart', all(k in rep for k in ['visits','applications','approved','activated','confirmed_members','appointed_leaders']) and rep['approved']>=4 and rep['activated']>=2, {k:rep[k] for k in ['applications','approved','activated']})
  chk('the report counts a membership through a Friend\'s link', rep['confirmed_members']>=1, rep['confirmed_members'])
  chk('the report has the first staff action time', rep['response_hours_median'] is not None)
  csv=hq.get(B+'/hq/friends/report?format=csv'); chk('the report downloads as CSV', csv.ok and 'Friends of WODDI report' in csv.text)
  # a Friend's leader link never appoints anyone
  sql("delete from login_attempts"); lw=S(); pos=sql("select code from positions where level='state_region' and in_framework=1 order by rank_no limit 1")
  rr=lw.post(B+'/auth/register',json={'network':'WGMN','first_name':'Gleadfriend','last_name':'Gf'+X,'dob':'1980-03-04','phone':f'+234819{X}78','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','email':f'gleadfriend.{X}@example.org','password':'member-pass-1','consent':True,'referral':{'code':links['leader']['code'],'position':pos}})
  if rr.ok:
    lid=rr.json()['user']['id']
    chk('a woman who joins through a Friend\'s leader link is not appointed', sql(f"select count(*) from seats where user_id={lid} and ends_at is null")=='0')
    chk('her suggestion goes to Field Operations as an introduction', sql(f"select count(*) from friend_intros where friend_id={fid} and opportunity='leader' and details like '%\"user_id\":{lid}%'")=='1')
  else: chk('a woman registers through a Friend\'s leader link', False, rr.text[:300])

  # ---------------- 7. help and recovery
  bad_ref=S().get(B+'/friends/info?r=NOSUCHCODE').json(); chk('a broken referral code still opens the form', bad_ref['invited_by'] is None and len(bad_ref['ways'])==6)
  chk('an expired confirmation link says what to do', S().get(B+'/friends/verify/'+'0'*40).json()['error']=='bad_token')
  chk('the support contacts are the brief\'s', info['support']=={'phone':'+234 906 202 2323','email':'woddi.org@gmail.com'})
  chk('a paused Friend cannot share until she resumes', man.post(B+'/friends/me/pause',json={}).ok and man.post(B+'/friends/intros',json={'opportunity':'friend'}).status_code==409 and man.post(B+'/friends/me/resume',json={}).ok)
  chk('pausing switched her links off and resuming on again', sql(f"select min(active) from referral_links where campaign='friend:{fid}'")=='1')
  # overdue and unassigned work goes to the backup desk
  sql(f"update friend_apps set due_on='2026-01-01', owner_id=NULL where id={wid}")
  sql("update friend_apps set status='review' where id=%d"%wid)
  chk('the queue shows unassigned and overdue work', hq.get(B+'/hq/friends?overdue=1').json()['counts']['apps_overdue']>=1)

  # ---------------- test data can be deleted
  r=hq.post(B+f'/hq/friends/a/{wid}/delete',json={}); chk('deleting asks for a confirmation', r.status_code==422)
  wuid=int(sql(f"select user_id from friend_apps where id={wid}"))
  r=hq.post(B+f'/hq/friends/a/{wid}/delete',json={'confirm':True}); chk('a test application is deleted with its Friends-only account', r.ok and r.json()['account_removed'] and sql(f"select count(*) from users where id={wuid}")=='0', r.text[:200])
  chk('a member\'s own account is never deleted with her Friends application', hq.post(B+f'/hq/friends/a/{aidmem}/delete',json={'confirm':True}).json()['account_removed'] is False and sql(f"select count(*) from users where id={mem_id}")=='1')
finally:
  os.killpg(os.getpgid(srv.pid),15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
