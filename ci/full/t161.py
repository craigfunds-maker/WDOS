# v109.98: an address whose provider says it does not exist is shown as such, is never unblocked or emailed again, and HQ corrects it
# in the meeting's delivery card; Send again then emails her at the new address. Made-up people and addresses only.
import requests, subprocess, datetime, json
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
ld=S('leader@test.local','leader-pass-1')
wg=[r.split('\t') for r in sql("select distinct u.id, u.email from users u join seats s on s.user_id=u.id and s.ends_at is null where s.network='WGMN' and u.status='active' and u.id<>4 order by u.id limit 3").split('\n')]
(d1,_),(d2,_),(ok1,_)=wg; d1=int(d1); d2=int(d2)
sql(f"update users set email='no.such.person@example.org' where id={d1}"); sql(f"update users set email='full.box@example.org' where id={d2}"); sql(f"update users set email='fine.one@example.org' where id={ok1}")
sql("delete from app_settings where k like 'mail_dead_%' or k like 'mail_unblocked_%'"); sql("delete from ai_cache where feature='mail_check'")
json.dump({'blocked':{'no.such.person@example.org':'hardBounce'},'hardBounces':['no.such.person@example.org','full.box@example.org'],
  'reasons':{'no.such.person@example.org':'550-5.1.1 The email account that you tried to reach does not exist. NoSuchUser - gsmtp','full.box@example.org':'452 4.2.2 mailbox full'}},open('/tmp/brevo_blocked.json','w'))
now=datetime.datetime.now(datetime.UTC).replace(tzinfo=None); T=lambda d: (now+datetime.timedelta(days=d)).strftime('%Y-%m-%dT%H:%M:%SZ')
r=hq.post(B+'/meetings',json={'mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['leaders:WGMN'],'title':'Dead address forum','starts_at':T(4),'ends_at':T(4.05)}); chk('the meeting is scheduled', r.ok, r.text); mid=r.json()['id']
d=hq.get(B+f'/meetings/{mid}/delivery?fresh=1').json(); P={p['user_id']:p for p in d['people']}
chk('an address that does not exist is shown as not existing', P[d1]['email_state']=='dead' and 'does not exist' in P[d1]['email_why'], P[d1])
chk('it cannot be unblocked', not P[d1]['can_unblock'], P[d1])
chk('an ordinary bounce is still only a bounce', P[d2]['email_state']=='bounced', P[d2])
chk('the count of addresses that do not exist', d['counts']['email_dead']>=1, d['counts'])
r=hq.post(B+'/hq/mail/unblock',json={'email':'no.such.person@example.org'}); chk('HQ cannot unblock an address that does not exist', r.status_code==409 and 'does not exist' in r.text, r.text)
r=hq.post(B+f'/meetings/{mid}/delivery/unblock-all',json={}); chk('unblock all leaves it alone', r.ok and r.json()['unblocked']==0, r.text)
before=int(sql("select count(*) from mail_outbox where to_email='no.such.person@example.org'"))
hq.post(B+f'/meetings/{mid}/delivery/resend',json={})
sql(f"update meetings set title='Dead address forum (moved)' where id={mid}")
chk('WDOS sends nothing more to the address that does not exist', int(sql("select count(*) from mail_outbox where to_email='no.such.person@example.org'"))==before)
r=ld.post(B+f'/meetings/{mid}/delivery/email',json={'user_id':d1,'email':'right.address@example.org'}); chk('a leader cannot change someone\'s email', r.status_code==403, r.text)
r=hq.post(B+f'/meetings/{mid}/delivery/email',json={'user_id':d1,'email':'no.such.person@example.org'}); chk('the same dead address is refused', r.status_code==422, r.text)
r=hq.post(B+f'/meetings/{mid}/delivery/email',json={'user_id':d1,'email':'someone@gamil.com'}); chk('a mistyped address is refused', r.status_code==422 and 'gmail.com' in r.text, r.text)
r=hq.post(B+f'/meetings/{mid}/delivery/email',json={'user_id':d1,'email':'fine.one@example.org'}); chk('an address another account uses is refused', r.status_code==409, r.text)
r=hq.post(B+f'/meetings/{mid}/delivery/email',json={'user_id':d1,'email':'Right.Address@example.org'}); chk('HQ corrects her email', r.ok, r.text)
chk('it is saved in lower case', sql(f"select email from users where id={d1}")=='right.address@example.org')
P={p['user_id']:p for p in hq.get(B+f'/meetings/{mid}/delivery?fresh=1').json()['people']}
chk('the corrected address starts clean', P[d1]['email_state'] in ('none','failed'), P[d1])
r=hq.post(B+f'/meetings/{mid}/delivery/resend',json={}); chk('Send again emails her at the new address', r.ok and int(sql("select count(*) from mail_outbox where to_email='right.address@example.org'"))>=1, r.text)
chk('the change is in the activity log', int(sql(f"select count(*) from activity_log where subject_id={d1} and action='contact_corrected'") or 0)>=1)
print('FAILURES', bad)
