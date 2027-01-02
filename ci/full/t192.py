# v109.142: resignations recorded by HQ keep every count right; top referrals; people I referred; the AI's live figures; the Monday digest.
import requests, subprocess, time, json, os, uuid, re
src=open('/home/claude/t185.py').read(); head=src[:src.index("  sc,sc_id=reg(")].split('\ntry:\n')
exec(head[0].replace('ADMIN_KEY=t185','ADMIN_KEY=t192'))
try:
  exec('if 1:\n'+head[1])
  ng=int(sql("select id from org_units where level='country' and country_code='NG'"))
  # a leader with a link refers three women
  L,lid=reg('Gleadref'); sql(f"insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at) values ({lid},(select code from positions where level='state_region' and in_framework=1 order by rank_no limit 1),'WGMN',{ng},'Lagos','appointed',utc_timestamp())")
  code='LR'+X; sql(f"insert into referral_links (code,owner_id,kind,network,label,active,created_at) values ('{code}',{lid},'leader','WGMN','test',1,utc_timestamp())")
  link=int(sql(f"select id from referral_links where code='{code}'"))
  kids=[]
  for i in range(3):
    s,k=reg(f'Gkid{i}'); kids.append(k); sql(f"insert into referrals (user_id,link_id,referrer_id,category,created_at) values ({k},{link},{lid},'volunteer_leader',utc_timestamp())")
  sql(f"insert into member_journeys (user_id,status,started_at,deadline,decided_at) values ({kids[0]},'active',utc_timestamp(),curdate(),utc_timestamp()),({kids[1]},'active',utc_timestamp(),curdate(),utc_timestamp()) on duplicate key update status='active', decided_at=utc_timestamp()")
  sql(f"insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at) values ({kids[0]},(select code from positions where level='lga' order by rank_no limit 1),'WGMN',{ng},'Ikeja','appointed',utc_timestamp())")
  demo,did=reg('Gdemokid'); sql(f"update users set is_demo=1 where id={did}"); sql(f"insert into referrals (user_id,link_id,referrer_id,created_at) values ({did},{link},{lid},utc_timestamp())")
  b=hq.get(B+'/hq/referrals').json(); me=[x for x in b['board'] if x['id']==lid]
  chk('the leaderboard lists the referrer with her people counted', me and me[0]['referred']==3 and me[0]['journey']>=2 and me[0]['leader']==1, me)
  chk('a demo account is never counted', me and me[0]['referred']==3)
  chk('the funnel counts each stage', b['funnel']['referred']>=3 and b['funnel']['leader']>=1)
  d=hq.get(B+f'/hq/referrals/{lid}').json(); chk('HQ sees who she referred and how far each has gone', len(d['people'])==3 and sum(p['stage']=='leader' for p in d['people'])==1 and all('member_no' in p for p in d['people']), [p['stage'] for p in d['people']])
  m=L.get(B+'/my/referred').json(); chk('the older invite summary still answers', 'referrals' in L.get(B+'/my/referrals').json())
  chk('the leader sees the people she referred, with their progress', m['counts']=={'referred':3,'journey':2,'chapter':int(sql(f"select count(*) from chapter_members where ended_at is null and user_id in ({','.join(map(str,kids))})")),'leader':1}, m['counts'])
  chk('names are shortened and no contact details are shown', all(re.fullmatch(r'\S+ \S\.', p['name']) for p in m['people']) and 'email' not in json.dumps(m) and 'phone' not in json.dumps(m))
  o,oid=reg('Gnoref'); chk('someone else sees none of them', o.get(B+'/my/referred').json()['counts']['referred']==0)
  chk('a member cannot open the HQ leaderboard', L.get(B+'/hq/referrals').status_code in (401,403))
  # resignations
  N0=hq.get(B+'/hq/resignations').json()['people_now']; lead0=N0['serving_leaders']['WGMN']; mem0=N0['members_active']['WGMN']
  f=hq.get(B+'/hq/resignations/find?q=Gleadref').json()['people']; chk('HQ finds the person with her current roles', f and any(r['role']=='leader' for r in f[0]['roles']) and any(r['role']=='member' for r in f[0]['roles']), f[:1])
  seat=[r for r in f[0]['roles'] if r['role']=='leader'][0]['seat_id']
  chk('the seat is named with its title and place', [r for r in f[0]['roles'] if r['role']=='leader'][0]['label'].startswith('State') and 'Lagos' in [r for r in f[0]['roles'] if r['role']=='leader'][0]['label'], f[0]['roles'])
  chk('her people show their seat titles', all(p['seat'] is None or not p['seat'].startswith(',') for p in L.get(B+'/my/referred').json()['people']))
  chk('a future date is refused', hq.post(B+'/hq/resignations',json={'user_id':lid,'role':'leader','seat_id':seat,'effective_on':'2099-01-01'}).status_code==422)
  r=hq.post(B+'/hq/resignations',json={'user_id':lid,'role':'leader','seat_id':seat,'effective_on':time.strftime('%Y-%m-%d',time.gmtime(time.time()-86400*2)),'reason':'Personal commitments','source':'email'}).json()
  chk('a leader resignation is recorded', r.get('ok'), r)
  chk('her seat ends on the date it took effect', sql(f"select date(ends_at) from seats where id={seat}")==time.strftime('%Y-%m-%d',time.gmtime(time.time()-86400*2)) and sql(f"select end_reason from seats where id={seat}")=='resigned')
  N1=hq.get(B+'/hq/resignations').json()['people_now']
  chk('serving leaders drop by one, members do not', N1['serving_leaders']['WGMN']==lead0-1 and N1['members_active']['WGMN']==mem0, (lead0,N1['serving_leaders'],mem0,N1['members_active']))
  chk('she stays a member', sql(f"select status from users where id={lid}")=='active')
  mn=hq.get(B+'/hq/mne').json() if hq.get(B+'/hq/mne').ok else None
  chk('the register shows it', any(x['user_id']==lid and x['role']=='leader' for x in hq.get(B+'/hq/resignations').json()['rows']))
  chk('she is told it was recorded', int(sql(f"select count(*) from notifications where user_id={lid} and title like '%resignation has been recorded'"))==1)
  rid=r['id']; chk('undo needs a confirmation', hq.post(B+f'/hq/resignations/{rid}/undo',json={}).status_code==422)
  u_=hq.post(B+f'/hq/resignations/{rid}/undo',json={'confirm':True}); chk('undo puts her seat back', u_.ok and sql(f"select ends_at is null from seats where id={seat}")=='1', u_.text[:200])
  chk('and leaders are counted as before', hq.get(B+'/hq/resignations').json()['people_now']['serving_leaders']['WGMN']==lead0)
  # a whole membership
  r=hq.post(B+'/hq/resignations',json={'user_id':kids[2],'role':'member','effective_on':time.strftime('%Y-%m-%d'),'source':'letter'}).json()
  chk('a member who leaves WODDI is recorded', r.get('ok') and sql(f"select status from users where id={kids[2]}")=='withdrawn', r)
  chk('members drop by one', hq.get(B+'/hq/resignations').json()['people_now']['members_active']['WGMN']==mem0-1)
  chk('her referrer sees she has left', any(p['stage']=='left' for p in L.get(B+'/my/referred').json()['people']))
  r2=[x for x in hq.get(B+'/hq/resignations').json()['rows'] if x['user_id']==kids[2]][0]
  chk('undoing a member exit brings her back and finds her a chapter place', hq.post(B+f"/hq/resignations/{r2['id']}/undo",json={'confirm':True}).ok and sql(f"select status from users where id={kids[2]}")=='active' and int(sql(f"select count(*) from chapter_members where ended_at is null and user_id={kids[2]}"))==1)
  hq.post(B+'/hq/resignations',json={'user_id':kids[2],'role':'member','effective_on':time.strftime('%Y-%m-%d')})
  chk('she cannot be recorded twice', hq.post(B+'/hq/resignations',json={'user_id':kids[2],'role':'member','effective_on':time.strftime('%Y-%m-%d')}).status_code==409)
  # an Envoy
  e,eid=reg('Genvres'); sql(f"update users set role='envoy', network=NULL where id={eid}"); sql(f"insert into envoys (user_id,link_id,country_code,status,created_by,created_at) values ({eid},0,'NG','active',{hq_id},utc_timestamp())")
  ev0=hq.get(B+'/hq/resignations').json()['people_now']['envoys_active']
  chk('an Envoy resignation is recorded', hq.post(B+'/hq/resignations',json={'user_id':eid,'role':'envoy','effective_on':time.strftime('%Y-%m-%d')}).ok and sql(f"select status from envoys where user_id={eid}")=='resigned')
  chk('Envoys drop by one', hq.get(B+'/hq/resignations').json()['people_now']['envoys_active']==ev0-1)
  chk('someone who is not an Envoy cannot be recorded as one', hq.post(B+'/hq/resignations',json={'user_id':oid,'role':'envoy','effective_on':time.strftime('%Y-%m-%d')}).status_code==409)
  chk('an HQ account is not ended here', hq.post(B+'/hq/resignations',json={'user_id':hq_id,'role':'member','effective_on':time.strftime('%Y-%m-%d')}).status_code==422)
  chk('a member cannot record resignations', L.post(B+'/hq/resignations',json={'user_id':oid,'role':'member','effective_on':time.strftime('%Y-%m-%d')}).status_code in (401,403))
  mn=hq.get(B+'/hq/mne?network=WGMN').json(); chk('leaders are counted exactly as on the M&E dashboard', hq.get(B+'/hq/resignations').json()['people_now']['serving_leaders']['WGMN']==mn['leaders']['total'], mn['leaders']['total'])
  sql(f"update seats set dashboard_hidden=1 where user_id={kids[0]} and ends_at is null"); mn=hq.get(B+'/hq/mne?network=WGMN').json()
  chk('a seat hidden from the official counts is left out here too', hq.get(B+'/hq/resignations').json()['people_now']['serving_leaders']['WGMN']==mn['leaders']['total'])
  # the AI reads the same figures
  src2=open('/home/claude/wdos-php/lib/kb_fns.php').read(); chk('the AI is given the live people figures', 'people_and_analytics_now' in src2 and 'people_she_referred' in src2)
  # the Monday digest
  chk('the Monday digest is wired to the timer', 'people_digest_tick' in open('/home/claude/wdos-php/api/index.php').read())
finally:
  os.killpg(os.getpgid(srv.pid),15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
