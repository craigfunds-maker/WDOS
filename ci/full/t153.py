# v109.69: decisions of 3 Dec 2026 (D01 WNNN Country Lead, D03 chapters 30 to 50), re-engagement on, kits to every serving leader. Synthetic data.
import requests, subprocess
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
def cron(): return subprocess.run(['bash','-c','. /tmp/env.sh; cd /home/claude/wdos-php; php lib/cron_cli.php'],capture_output=True,text=True).stdout
hq=login('hq@test.local','hq-password-1')
chk('D01 recorded', 'Country Lead' in sql("select decision from decisions where code='D01'"))
chk('D03 recorded', '30' in sql("select decision from decisions where code='D03'") and '50' in sql("select decision from decisions where code='D03'"))
chk('WNNN country titles', sql("select concat(title_wnnn,'|',(select title_wnnn from positions where code='deputy_country_rep')) from positions where code='country_rep'")=='Country Lead|Deputy Country Lead')
chk('the leadership page shows D01 as decided', 'Country Lead' in hq.get(B+'/leadership/architecture').json().get('wnnn_title_decision',''))
r=hq.post(B+'/policy',json={'key':'chapter_capacity@NG','value':'60'}); chk('no country capacity once D03 is decided', r.status_code in (404,409), r.text[:200])
chk('re-engagement and recognition are on', sql("select group_concat(v order by k) from app_settings where k in ('ofw_reengage_on','ofw_recognise_on')")=='1,1')
# kits to every serving leader
serving=int(sql("select count(*) from seats s join users u on u.id=s.user_id where s.ends_at is null and u.status='active' and s.status not in ('on_leave','suspended') and s.dashboard_hidden=0"))
chk('kits are pending before the first run', sql("select v from app_settings where k='ofw_kits_all'")=='pending' and serving>0)
out=cron()
chk('every serving leader got her kit', sql("select count(*) from seats s join users u on u.id=s.user_id where s.ends_at is null and u.status='active' and s.status not in ('on_leave','suspended') and s.dashboard_hidden=0 and s.kit_sent_at is null")=='0', out[-300:])
chk('their appointment letters were approved and sent', sql("select count(*) from letters where kind='appointment' and status='pending'")=='0' and int(sql("select count(*) from letters where kind='appointment' and status='sent'"))>=serving)
chk('recorded as on the owner\'s instruction', sql("select count(*) from activity_log where action='kits_sent_all'")>='1')
chk('the job is finished and does not run again', sql("select v from app_settings where k='ofw_kits_all'").startswith('done'))
n=sql("select count(*) from letters"); cron(); chk('a second run sends nothing more', sql("select count(*) from letters")==n)
# D03: chapters are established only with 30 to 50 members
H=subprocess.run(['php','-r',"echo password_hash('x', PASSWORD_DEFAULT);"],capture_output=True,text=True).stdout
for code,n_ in (('SYN-30',30),('SYN-29',29)):
    sql(f"insert into chapters (code,network,country_code,state_region,lga,seq,name,status,members,activated_at,created_at,target_capacity) values ('{code}','WGMN','NG','Lagos','Ikeja',1,'{code}','active',{n_},utc_timestamp(),utc_timestamp(),50)")
    cid=sql(f"select id from chapters where code='{code}'")
    for i in range(n_):
        sql(f"insert into users (email,password_hash,first_name,last_name,role,status,network,country_code,state_region,created_at,last_seen_at) values ('{code.lower()}.{i}@example.org','{H}','M','{i}','member','active','WGMN','NG','Lagos',utc_timestamp(),utc_timestamp())")
        sql(f"insert into chapter_members (chapter_id,user_id,network,placed_by,started_at) select {cid}, id, 'WGMN','auto',utc_timestamp() from users where email='{code.lower()}.{i}@example.org'")
r=hq.post(B+'/hq/targets',json={'title':'Chapters (synthetic)','metric':'chapters','scope':'country','country_code':'NG','target_value':10,'start_on':sql("select date_sub(curdate(), interval 1 day)"),'due_on':'2027-12-31'})
t=[x for x in hq.get(B+'/targets').json()['items'] if x['title']=='Chapters (synthetic)'][0]
chk('a chapter with 30 members counts as established, one with 29 does not', t['value']==1, t)
ch={c['code']:c for c in hq.get(B+'/chapter-health').json()['items']}
chk('below 30 a chapter cannot be functional or thriving', ch['SYN-29']['category'] not in ('functional','thriving') and 'minimum of 30' in ch['SYN-29']['action'], ch['SYN-29'])
sql("insert into chapters (code,network,country_code,state_region,lga,seq,name,status,members,created_at,target_capacity) values ('SYN-DEV','WGMN','NG','Lagos','Ikeja',2,'SYN-DEV','developing',0,utc_timestamp(),50)")
chk('a developing chapter (the stage most live chapters are in) has a health score too', any(c['code']=='SYN-DEV' for c in hq.get(B+'/chapter-health').json()['items']))
print('FAILURES',bad,'OK',ok)
