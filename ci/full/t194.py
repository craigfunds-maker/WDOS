# v109.144: public Live Q&A. Answers without sign-in, uses her name, logs every question for HQ, sends what it cannot answer to the WNNN desk.
import requests, subprocess, time, json, os
src=open('/home/claude/t185.py').read(); head=src[:src.index("  sc,sc_id=reg(")].split('\ntry:\n')
exec(head[0].replace('ADMIN_KEY=t185','ADMIN_KEY=t194'))
try:
  exec('if 1:\n'+head[1])
  v=requests.Session(); v.headers.update(H)
  e=v.get(B+'/public/liveqa/wnnn').json(); chk('the page opens without signing in', e.get('event',{}).get('network')=='WNNN' and 'desk' not in e['event'], e)
  chk('an unknown page is refused', v.get(B+'/public/liveqa/nope').status_code==404)
  r=v.post(B+'/public/liveqa/wnnn/ask',json={'text':'My name is Chioma. Who can join WNNN?'}).json()
  chk('a question WDOS knows is answered from the WNNN facts', r.get('answered') is True and '18 to 29' in r.get('answer',''), r)
  chk('she is called by her name', r.get('name')=='Chioma' and 'Chioma' in r['answer'])
  t=sql(f"select status, who, page, name from support_tickets where ref='{r['ref']}'")
  chk('the answered question is logged for HQ', t.startswith('ai\tvisitor\tLive Q&A') and t.endswith('Chioma'), t)
  r2=v.post(B+'/public/liveqa/wnnn/ask',json={'text':'Will leaders get a monthly allowance?','name':'Ada'}).json()
  chk('a question WDOS cannot answer is noted', r2.get('answered') is False and r2.get('noted') and 'noted and forwarded to WODDI Headquarters' in r2['answer'] and r2['answer'].startswith('Thank you, Ada'), r2)
  t2=sql(f"select status, desk, owner_id is not null from support_tickets where ref='{r2['ref']}'")
  chk('it waits at the WNNN desk with a staff member', t2=='pending\twnnn\t1', t2)
  chk('the staff member is notified', int(sql(f"select count(*) from notifications where title like '%{r2['ref']}%'"))>=1)
  hl=hq.get(B+'/hq/support?status=all&q=Live+Q%26A').json()
  chk('HQ finds every meeting question in Help and support', {r['ref'],r2['ref']} <= {x['ref'] for x in hl.get('rows',hl.get('items',[]))}, list(hl.keys()))
  chk('an empty question is refused', v.post(B+'/public/liveqa/wnnn/ask',json={'text':'a'}).status_code==422)
  chk('asking needs the WDOS app header', requests.post(B+'/public/liveqa/wnnn/ask',json={'text':'hello there'}).status_code==400)
  # test data can be deleted, as every test feature must allow
  for ref in (r['ref'],r2['ref']):
    tid=sql(f"select id from support_tickets where ref='{ref}'"); hq.post(B+f'/hq/support/{tid}/delete',json={'confirm':True})
  chk('the test questions can be deleted from HQ', sql(f"select count(*) from support_tickets where ref in ('{r['ref']}','{r2['ref']}')")=='0')
finally:
  os.killpg(os.getpgid(srv.pid),15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
