# v109.62: the HQ dashboard counts only volunteer leaders on the official list (WGMN, WNNN) and WODDI Envoys. Synthetic data.
import requests, subprocess
import subprocess as _sp; _sp.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -e "DELETE FROM policy_rules WHERE rule_key=\'leader_activation\'; INSERT INTO policy_rules (rule_key,rule_value,effective_from,note,created_at) VALUES (\'leader_activation\',\'on\',\'2020-01-01\',\'these tests cover the activation\',UTC_TIMESTAMP())"'])      # v109.128: the activation is off by default now
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
hq=login('hq@test.local','hq-password-1'); ld=login('leader@test.local','leader-pass-1')
g0=hq.get(B+'/hq/leaders-glance').json()
seat=sql("select s.id from seats s join users u on u.id=s.user_id join positions p on p.code=s.position_code where s.ends_at is null and u.status='active' and s.network='WGMN' and p.level='country' order by s.id limit 1")
chk('there is a WGMN country seat to test with', seat!='')
net0=g0['networks']['WGMN']
chk('figures by network: total, country level, below, countries, sign-ins', all(k in net0 for k in ['total','country','below','countries','active_7d','never']), net0)
chk('envoy figures are there', all(k in g0['envoy'] for k in ['total','active_7d','never','accepted','referred','by_country']), g0['envoy'])
chk('no activation figures on the dashboard', 'in_activation' not in g0 and 'awaiting_review' not in g0)
chk('the total counts leaders only, never ordinary members or HQ staff', g0['total']==int(sql("select count(distinct s.user_id) from seats s join users u on u.id=s.user_id where s.ends_at is null and u.status='active' and s.dashboard_hidden=0")))
# a seat not on the official list
r=hq.post(B+f'/hq/seats/{seat}/dashboard',json={'hidden':True,'note':'Not on the WGMN directory of 10 Nov 2026'}); chk('a super administrator leaves a seat out of the counts', r.ok, r.text)
g1=hq.get(B+'/hq/leaders-glance').json()
chk('the WGMN figure drops by one', g1['networks']['WGMN']['total']==net0['total']-1 and g1['networks']['WGMN']['country']==net0['country']-1, (g1['networks']['WGMN'],net0))
chk('the seat is listed as not counted, with the reason', any(str(x['seat_id'])==seat and 'directory' in x['note'] for x in g1['not_counted']))
chk('the seat itself is unchanged', sql(f"select ends_at is null from seats where id={seat}")=='1')
m=hq.get(B+'/hq/members?kind=leaders&counted=1').json(); chk('the figure opens exactly the counted leaders', m['total']==g1['total'], (m['total'],g1['total']))
chk('the full leaders list still shows everyone', hq.get(B+'/hq/members?kind=leaders').json()['total']==g0['total'])
chk('a leader cannot change it', ld.post(B+f'/hq/seats/{seat}/dashboard',json={'hidden':False}).status_code in (401,403))
hq.post(B+f'/hq/seats/{seat}/dashboard',json={'hidden':False}); g2=hq.get(B+'/hq/leaders-glance').json()
chk('counted again, the figure returns', g2['networks']['WGMN']['total']==net0['total'] and not g2['not_counted'])
chk('the change is logged', sql("select count(*) from activity_log where action in ('seat_not_counted','seat_counted')")=='2')
print('FAILURES',bad)
