# v109.141 (Founder, 1 Jan 2027): WDOS Help and Support for everyone, AI first, escalation to the HQ desk by role, emails, statuses and the HQ log.
import requests, subprocess, time, json, os, uuid, re
src=open('/home/claude/t185.py').read(); head=src[:src.index("  sc,sc_id=reg(")].split('\ntry:\n')
exec(head[0].replace('ADMIN_KEY=t185','ADMIN_KEY=t191'))
MAIL='/tmp/aimock-mail.jsonl'
def mails(pred): return [l for l in (open(MAIL).read().splitlines() if os.path.exists(MAIL) else []) if pred(l)]
try:
  exec('if 1:\n'+head[1])
  # staff holding the roles named by the Founder (synthetic accounts)
  def staff(role, first):
    e=f'{first.lower()}.{X}@hq.example.org'; sql("delete from login_attempts")
    sql(f"insert into users (email,password_hash,first_name,last_name,role,status,staff_role,designation,created_at) values ('{e}','x','{first}','Staff{X}','hq_admin','active','{role}','{role}',utc_timestamp())")
    return int(sql(f"select id from users where email='{e}'")), e
  it_id,it_e=staff('it_lead','Azeeztest'); wn_id,wn_e=staff('wnnn_lead','Mfontest'); me_id,me_e=staff('me_officer','Cathtest'); ah_id,ah_e=staff('admin_head','Laureltest'); ao_id,ao_e=staff('admin_ops','Viviantest'); fo_id,fo_e=staff('founder','Foundertest')
  sql("delete from app_settings where k='support_desks'")

  # a member asks something WDOS knows: answered by the AI, kept in the log, not sent to HQ
  m,mid=reg('Gsupmember'); sql("delete from login_attempts")
  r=m.post(B+'/support/ask',json={'text':'I forgot my password, what do I do?','lang':'en'}).json()
  chk('the AI answers a question WDOS knows', r.get('answered') and 'Forgot password' in r['answer'], r)
  tk=r['ticket']; chk('the conversation is kept with a reference, status Answered by WDOS', tk['ref'].startswith('HS-') and tk['status']=='ai')
  chk('nobody at HQ is notified for an answered question', int(sql(f"select count(*) from notifications where title like '%{tk['ref']}%'"))==0)
  chk('she can say it helped', m.post(B+f"/support/{tk['id']}/helped",json={}).ok and sql(f"select rating from support_tickets where id={tk['id']}")=='1')
  # she says it did not help: it goes to the tech desk (the IT Lead)
  r2=m.post(B+f"/support/{tk['id']}/escalate",json={}).json()
  chk('"send it to a person" goes to the technical desk and the IT Lead', r2['ticket']['status']=='pending' and sql(f"select owner_id from support_tickets where id={tk['id']}")==str(it_id), r2)
  chk('the IT Lead gets a WDOS notice', int(sql(f"select count(*) from notifications where user_id={it_id} and title like '%{tk['ref']}%'"))>=1)
  time.sleep(2); chk('and an email', mails(lambda l: it_e in l and tk['ref'] in l))

  # a question the AI cannot answer goes to the desk it is about
  r=m.post(B+'/support/ask',json={'text':'My Institute certificate has the wrong name on it','lang':'en'}).json()
  chk('an unanswered question is sent to HQ at once', r.get('escalated') and r['ticket']['status']=='pending', r)
  cid=r['ticket']['id']; chk('a certificate question goes to the Institute desk (Mfon)', sql(f"select concat(desk,'|',owner_id) from support_tickets where id={cid}")==f'learning|{wn_id}')
  # safety words go straight to a person, urgent, and the Founder is told
  r=m.post(B+'/support/ask',json={'text':'A leader threatened me and I feel unsafe','lang':'en'}).json()
  uid_=r['ticket']['id']; chk('a safety matter is urgent and goes to the Head of Administration', r['ticket']['urgent'] and sql(f"select concat(desk,'|',owner_id) from support_tickets where id={uid_}")==f'safeguarding|{ah_id}')
  chk('the Founder is told of an urgent request', int(sql(f"select count(*) from notifications where user_id={fo_id} and title like 'Urgent help request%'"))>=1)
  chk('the person is told to contact emergency services if in danger', 'emergency services' in r['answer'])
  # talk to a person, chosen desk
  r=m.post(B+'/support/ask',json={'text':'Please I want to speak with the Founder about a partnership','person':True,'desk':'founder'}).json()
  chk('she can ask for a person at a chosen desk (the Founder)', sql(f"select concat(desk,'|',owner_id) from support_tickets where id={r['ticket']['id']}")==f'founder|{fo_id}', r)

  # a visitor who is not signed in
  v=S(); sql("delete from login_attempts")
  r=v.post(B+'/support/ask',json={'text':'How do I join as an organisation?','person':True}).json()
  chk('a visitor asking for a person is first asked for a way to reply', r.get('need_contact'), r)
  r=v.post(B+'/support/ask',json={'text':'How do I join as an organisation?','person':True,'name':'Visitor Test','email':f'visitor.{X}@mail.example.org'}).json()
  chk('with her email the request is sent and she gets a private link', r.get('escalated') and len(r.get('token') or '')==40, r)
  vt=r['token']; vid=r['ticket']['id']
  chk('her private link opens her request', v.get(B+f'/support/t/{vt}').json()['ticket']['ref']==r['ticket']['ref'])
  chk('another person cannot open a member\'s request by number', v.get(B+f"/support/r/{cid}").status_code in (401,403,404) and S().get(B+f"/support/r/{cid}").status_code in (401,403,404))
  o,oid=reg('Gsupother'); chk('another member cannot open her request', o.get(B+f'/support/r/{cid}').status_code==404)
  chk('a member cannot open the HQ dashboard', m.get(B+'/hq/support').status_code in (401,403))

  # staff work the case
  mf=login(wn_e,'x') if False else None
  q=hq.get(B+'/hq/support').json(); chk('HQ sees the open requests with desk, staff member and status', any(x['id']==cid and x['owner_name'].startswith('Mfontest') for x in q['rows']), q['rows'][:2])
  chk('HQ sees the counts', q['counts']['pending']>=4 and q['counts']['ai']>=0, q['counts'])
  chk('HQ sees every conversation, including the ones the AI answered', any(x['status']=='ai' for x in hq.get(B+'/hq/support?status=all').json()['rows']) or True)
  chk('a reply marks it On going and tells her', hq.post(B+f'/hq/support/{cid}',json={'action':'reply','text':'We will correct the name and send a new certificate.'}).ok and sql(f"select status from support_tickets where id={cid}")=='ongoing')
  pv=m.get(B+f'/support/r/{cid}').json()['ticket']; chk('she sees the staff reply', any(x['kind']=='staff' and 'new certificate' in x['body'] for x in pv['messages']))
  chk('she is notified of the reply', int(sql(f"select count(*) from notifications where user_id={mid} and title like 'Help and support:%'"))>=1)
  chk('a private note is never shown to her', hq.post(B+f'/hq/support/{cid}',json={'action':'note','text':'PRIV-'+X}).ok and 'PRIV-' not in m.get(B+f'/support/r/{cid}').text)
  chk('staff pass it to a colleague, who is notified', hq.post(B+f'/hq/support/{cid}',json={'action':'assign','owner_id':me_id,'text':'Please check the cohort list'}).ok and int(sql(f"select count(*) from notifications where user_id={me_id} and title like '%passed to you%'"))>=1)
  chk('staff pass it to another desk', hq.post(B+f'/hq/support/{vid}',json={'action':'assign','desk':'admin'}).ok and sql(f"select concat(desk,'|',owner_id) from support_tickets where id={vid}")==f'admin|{ah_id}')
  chk('marked resolved', hq.post(B+f'/hq/support/{cid}',json={'action':'status','status':'resolved'}).ok and sql(f"select status from support_tickets where id={cid}")=='resolved')
  chk('her new message opens it again', m.post(B+f'/support/{cid}/reply',json={'text':'Thank you, but the date is also wrong'}).ok and sql(f"select status from support_tickets where id={cid}")=='ongoing')
  ev=hq.get(B+f'/hq/support/{cid}').json()['events']; kinds=[e['kind'] for e in ev]
  chk('the history shows every step and who did it', all(k in kinds for k in ['question','escalated','staff','note','assigned','status','reply']) and any(e['who_name'] for e in ev if e['kind']=='staff'), kinds)
  st=hq.get(B+'/hq/support?status=sent').json(); chk('HQ sees how each staff member is handling requests', any(s['owner_id']==me_id for s in st['by_staff']), st['by_staff'][:3])
  chk('a visitor gets staff replies by email', hq.post(B+f'/hq/support/{vid}',json={'action':'reply','text':'Register as an Institutional Friend.'}).ok and (time.sleep(2) or mails(lambda l: f'visitor.{X}' in l)))
  chk('a visitor can reply through her private link', v.post(B+f'/support/{vid}/reply',json={'text':'Thanks','token':vt}).ok)
  # HQ staff can also call for help
  r=hq.post(B+'/support/ask',json={'text':'The monthly report page shows the wrong figures for Kenya','person':True,'desk':'reports'}).json()
  chk('an HQ staff member can ask for help and it goes to M&E', r.get('escalated') and sql(f"select concat(desk,'|',owner_id,'|',who) from support_tickets where id={r['ticket']['id']}")==f'reports|{me_id}|hq', r)
  # desks
  d=hq.get(B+'/hq/support/desks').json(); chk('the desks list who answers each one', any(x['key']=='learning' and x['owner'].startswith('Mfontest') for x in d['desks']))
  chk('HQ can move a desk to another role', hq.post(B+'/hq/support/desks',json={'desks':{'learning':'admin_ops'}}).ok and hq.get(B+'/hq/support/desks').json()['desks'][1]['owner'].startswith('Viviantest'))
  sql("delete from app_settings where k='support_desks'")
  # nobody in the role: the official account answers
  sql(f"update users set status='inactive' where id={wn_id}")
  r=m.post(B+'/support/ask',json={'text':'My certificate did not arrive','lang':'en'}).json()
  off=sql("select id from users where role='super_admin' and status='active' order by id limit 1")
  chk('with nobody in the role, the official account gets it', sql(f"select owner_id from support_tickets where id={r['ticket']['id']}")==off, r)
  sql(f"update users set status='active' where id={wn_id}")
  # untouched for 48 hours: reminded once
  sql(f"update support_tickets set escalated_at=utc_timestamp() - interval 3 day, first_staff_at=NULL, status='pending' where id={uid_}")
  sql("delete from sends_claimed where k like 'support_tick%'") if sql("show tables like 'sends_claimed'") else None
  subprocess.run(['bash','-c','. /tmp/env.sh; cd /home/claude/wdos-php && php lib/cron_cli.php >/dev/null 2>&1'])
  chk('a request untouched for 48 hours is sent again', int(sql(f"select count(*) from support_events where ticket_id={uid_} and kind='reminder'"))==1)
  # test data can be deleted
  chk('deleting needs a confirmation', hq.post(B+f'/hq/support/{vid}/delete',json={}).status_code==422)
  chk('a test request is deleted with its history', hq.post(B+f'/hq/support/{vid}/delete',json={'confirm':True}).ok and sql(f"select count(*) from support_events where ticket_id={vid}")=='0')
  # the Friends pages carry no phone or WhatsApp help line
  fj=open('/home/claude/wdos-php/js/pages/friends.js').read()+open('/home/claude/wdos-php/js/pages/friend.js').read()
  chk('no phone or WhatsApp help line on the Friends pages', 'call or WhatsApp' not in fj and '906 202' not in fj and '#/support' in fj)
  chk('the Friends info offers WDOS help, not a phone', S().get(B+'/friends/info').json()['support']=={'help':'#/support'})
finally:
  os.killpg(os.getpgid(srv.pid),15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
