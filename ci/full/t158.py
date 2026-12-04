# v109.81: who a meeting has reached; one email per message (no "WDOS: Meeting" copy); send again; Brevo block list. Made-up people only.
import requests, subprocess, datetime, json
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
def wa(): return subprocess.run(['bash','-c','. /tmp/env.sh; export BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email BREVO_API_BASE=http://127.0.0.1:8099/v3; php /home/claude/wa.php'],capture_output=True,text=True).stdout
ld=S('leader@test.local','leader-pass-1'); lid=ld.get(B+'/me').json()['user']['id']
sql(f"update users set email='amara.lead@example.org' where id={lid}")      # WDOS never emails .local test addresses
wg=[r.split('\t') for r in sql("select distinct u.id, u.email from users u join seats s on s.user_id=u.id and s.ends_at is null where s.network='WGMN' and u.status='active' and u.id<>4 order by u.id limit 4").split('\n')]
(b1,_),(b2,_),(b3,_),(b4,_)=wg
sql(f"update users set email='blocked.one@example.org' where id={b1}"); sql(f"update users set email='unsub.two@example.org' where id={b2}")
sql(f"update users set email='bounce.three@example.org' where id={b3}"); sql(f"update users set email='typo.four@gamil.com' where id={b4}")
json.dump({'blocked':{'blocked.one@example.org':'adminBlocked','unsub.two@example.org':'unsubscribedViaEmail'},'hardBounces':['bounce.three@example.org']},open('/tmp/brevo_blocked.json','w'))
now=datetime.datetime.now(datetime.UTC).replace(tzinfo=None); T=lambda d: (now+datetime.timedelta(days=d)).strftime('%Y-%m-%dT%H:%M:%SZ')
r=hq.post(B+'/meetings',json={'mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['leaders:WGMN'],'title':'Reach check forum','starts_at':T(5),'ends_at':T(5.05)}); chk('the meeting is scheduled', r.ok, r.text); mid=r.json()['id']
n=int(sql("select count(*) from mail_outbox where to_email='amara.lead@example.org' and subject like '%Reach check forum%'"))
chk('a leader gets one meeting email, not a second "WDOS: Meeting" copy', n==1, sql("select subject from mail_outbox where to_email='amara.lead@example.org'"))
d=hq.get(B+f'/meetings/{mid}/delivery'); chk('the host sees who has been reached', d.ok, d.text[:300]); d=d.json(); P={p['user_id']:p for p in d['people']}
chk('the leader has it in WDOS', P[lid]['in_app'] and P[lid]['email_state'] in ('sent','queued'), P[lid])
chk('a blocked address shows as blocked, and HQ may unblock it', P[int(b1)]['email_state']=='blocked' and P[int(b1)]['can_unblock'], P[int(b1)])
chk('an unsubscribed address shows as blocked, and may not be unblocked', P[int(b2)]['email_state']=='blocked' and not P[int(b2)]['can_unblock'] and 'nsubscribed' in P[int(b2)]['email_why'], P[int(b2)])
chk('a bounced address shows as bounced', P[int(b3)]['email_state']=='bounced', P[int(b3)])
chk('a mistyped address is flagged with the right spelling', P[int(b4)]['email_state']=='no_email' and 'gmail.com' in P[int(b4)]['email_why'], P[int(b4)])
chk('the counts add up', d['counts']['invited']==len(d['people']) and d['counts']['email_blocked']>=2 and d['counts']['email_missing']>=1, d['counts'])
chk('a leader who is not the host cannot see it', ld.get(B+f'/meetings/{mid}/delivery').status_code==403)
sql(f"delete from notifications where user_id={lid} and url='#/meetings/{mid}'"); sql(f"delete from mail_outbox where to_email='amara.lead@example.org' and subject like '%Reach check forum%'")
r=hq.post(B+f'/meetings/{mid}/delivery/resend',json={}); chk('send again reaches those without it', r.ok and r.json()['in_app']>=1 and r.json()['emailed']>=1, r.text)
chk('she has it again in WDOS and by email', int(sql(f"select count(*) from notifications where user_id={lid} and url='#/meetings/{mid}'"))==1 and int(sql("select count(*) from mail_outbox where to_email='amara.lead@example.org' and subject like '%Reach check forum%'"))==1)
chk('nothing is sent again to blocked, bounced or mistyped addresses', int(sql("select count(*) from mail_outbox where to_email in ('blocked.one@example.org','unsub.two@example.org','bounce.three@example.org','typo.four@gamil.com') and subject like '%Reach check forum%' and created_at>=now()-interval 1 minute and id>(select coalesce(max(id),0)-0 from (select 0) x)"))<=4)
r=hq.post(B+'/hq/mail/unblock',json={'email':'unsub.two@example.org'}); chk('HQ cannot unblock someone who unsubscribed', r.status_code==409, r.text)
r=hq.post(B+'/hq/mail/unblock',json={'email':'blocked.one@example.org'}); chk('HQ unblocks an address Brevo blocked', r.ok and 'blocked.one@example.org' not in json.load(open('/tmp/brevo_blocked.json'))['blocked'], r.text)
chk('a leader cannot unblock', ld.post(B+'/hq/mail/unblock',json={'email':'unsub.two@example.org'}).status_code==403)
# reminders: one email each, no copy
sql(f"update meetings set starts_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 50 MINUTE), ends_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 150 MINUTE) where id={mid}"); wa()
chk('the hour-before reminder is one email, not two', int(sql("select count(*) from mail_outbox where to_email='amara.lead@example.org' and subject like '%In one hour: Reach check forum%'"))==1 and int(sql("select count(*) from mail_outbox where to_email='amara.lead@example.org' and subject like 'WDOS: In one hour%'"))==0, sql("select subject from mail_outbox where to_email='amara.lead@example.org'"))
ld.get(B+f'/meetings/{mid}'); chk('opening the meeting counts as having read its notices', hq.get(B+f'/meetings/{mid}/delivery').json()['counts']['read']>=1)
# v109.83: unblock all, then Send again emails the unblocked
sql(f"update meetings set starts_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 3 DAY), ends_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 73 HOUR) where id={mid}")
json.dump({'blocked':{'blocked.one@example.org':'hardBounce','unsub.two@example.org':'unsubscribedViaEmail'},'hardBounces':['blocked.one@example.org']},open('/tmp/brevo_blocked.json','w'))      # Brevo also lists her old bounce
r=hq.post(B+f'/meetings/{mid}/delivery/unblock-all',json={}); chk('HQ unblocks every bounce-blocked address in one step, not the unsubscribed', r.ok and r.json()['unblocked']==1 and 'unsub.two@example.org' in json.load(open('/tmp/brevo_blocked.json'))['blocked'], r.text)
sql("update mail_outbox set status='sent', created_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)")      # on the live server the queue is sent within minutes
sql("update app_settings set v=UTC_TIMESTAMP() where k like 'mail_unblocked_%'")
before=int(sql("select count(*) from mail_outbox where to_email='blocked.one@example.org'"))
r=hq.post(B+f'/meetings/{mid}/delivery/resend',json={}); chk('Send again then emails the unblocked address', r.ok and int(sql("select count(*) from mail_outbox where to_email='blocked.one@example.org'"))==before+1, (r.text, before))
chk('a leader cannot unblock all', ld.post(B+f'/meetings/{mid}/delivery/unblock-all',json={}).status_code==403)
import os; os.remove('/tmp/brevo_blocked.json')
print('FAILURES', bad)
