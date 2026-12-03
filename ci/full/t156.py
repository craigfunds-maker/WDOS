# v109.80: leaders and dashboard access (signed in / never), with name, designation and region; PDF and Excel export. HQ only.
import requests
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
ld=S('leader@test.local','leader-pass-1')
r=hq.get(B+'/hq/access'); chk('HQ opens the access list', r.ok, r.text[:300]); d=r.json(); c=d['counts']
chk('the counts add up', c['total']==c['signed']+c['never'] and c['total']>0, c)
chk('every row has a name, designation and region', all(x['name'] and x['designation'] and x['region'] for x in d['rows']), [x for x in d['rows'] if not (x['name'] and x['designation'] and x['region'])][:2])
me=[x for x in d['rows'] if x['user_id']==ld.get(B+'/me').json()['user']['id']]
chk('a leader who has signed in shows as signed in', me and me[0]['signed_in'] and me[0]['last_seen_at'], me)
never=hq.get(B+'/hq/access',params={'state':'never'}).json()
chk('the never filter lists only those who never signed in, each with a reason', never['rows'] and all(not x['signed_in'] and x['note'] for x in never['rows']), never['rows'][:2])
chk('the signed filter lists only those who signed in', all(x['signed_in'] for x in hq.get(B+'/hq/access',params={'state':'signed'}).json()['rows']))
w=hq.get(B+'/hq/access',params={'network':'WNNN'}).json(); chk('the network filter works', all(x['network']=='WNNN' for x in w['rows']))
p=hq.get(B+'/hq/access/export',params={'format':'pdf'}); chk('the PDF downloads', p.ok and p.content[:5]==b'%PDF-' and 'pdf' in p.headers.get('Content-Type',''), p.headers)
chk('the PDF has both lists', b'Never signed in' in p.content and b'Signed in to their dashboard' in p.content)
x=hq.get(B+'/hq/access/export',params={'format':'xlsx'}); chk('the Excel file downloads', x.ok and x.content[:2] in (b'PK',b'Na'), x.content[:20])
chk('a leader cannot see the list', ld.get(B+'/hq/access').status_code in (401,403))
chk('a leader cannot export it', ld.get(B+'/hq/access/export').status_code in (401,403))
print('FAILURES', bad)
