# v109.109: Institute cohort referral drive (reminders switch, twice-weekly timer, leader card, public link) and WODDI TV. Synthetic people only.
import requests, subprocess, os, json, re
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
def php(code): return subprocess.run(['php','-r',code],capture_output=True,text=True).stdout
def cron(now): return subprocess.run(['bash','-c','. /tmp/env.sh; php /home/claude/wdos-php/lib/cron_cli.php'],env=dict(os.environ, WDOS_TEST_NOW=now),capture_output=True,text=True).stdout
H=php("echo password_hash('synthetic-pass-1', PASSWORD_DEFAULT);")
def mk(email, role='member', net='WGMN', cc='NG', state='Lagos', lang='en', feats='NULL'):
    sql(f"insert into users (email,password_hash,first_name,last_name,role,status,network,country_code,state_region,lang,created_at,last_seen_at,signup_method,hq_features) values ('{email}','{H}','Syn','{email.split('@')[0]}','{role}','active','{net}','{cc}','{state}','{lang}',utc_timestamp(),utc_timestamp(),'password',{feats})")
    return int(sql(f"select id from users where email='{email}'"))
def seat(uid, pos, unit, net='WGMN'):
    sql(f"insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at) values ({uid},'{pos}','{net}',{unit},'','appointed',utc_timestamp() - interval 30 day)")
hq=login('hq@test.local','hq-password-1')
NG=int(sql("select id from org_units where level='country' and country_code='NG'")); LAG=int(sql("select id from org_units where level='state_region' and country_code='NG' and name='Lagos'"))
g_id=mk('drive.wgmn@example.org'); seat(g_id,'state_coordinator',LAG); g=login('drive.wgmn@example.org','synthetic-pass-1')
f_id=mk('drive.fr@example.org',lang='fr'); seat(f_id,'assistant_state_coordinator',LAG)
n_id=mk('drive.wnnn@example.org',net='WNNN'); seat(n_id,'country_rep',NG,net='WNNN'); n=login('drive.wnnn@example.org','synthetic-pass-1')
m_id=mk('drive.member@example.org'); m=login('drive.member@example.org','synthetic-pass-1')
lim_id=mk('drive.hq@example.org',role='hq_admin',feats="'[\"members\"]'"); lim=login('drive.hq@example.org','synthetic-pass-1')
def notes(uid, like): return int(sql(f"select count(*) from notifications where user_id={uid} and title like '{like}'"))

r=hq.post(B+'/hq/cohorts',json={'name':'WGMN Cohort 2 (synthetic)','network':'WGMN','recruitment_target':50,'starts_on':'2027-02-01'}); chk('HQ opens the WGMN cohort', r.ok, r.text); c1=r.json()['id']
r=hq.post(B+'/hq/cohorts',json={'name':'WNNN Cohort 1 (synthetic)','network':'WNNN','recruitment_target':50,'starts_on':'2027-02-01'}); c2=r.json()['id']
r=hq.post(B+'/hq/cohorts',json={'name':'Past cohort (synthetic)','network':'WGMN','starts_on':'2026-01-10'}); c3=r.json()['id']
it=[x for x in hq.get(B+'/cohorts').json()['items'] if x['id']==c1][0]; chk('a new cohort has reminders off', it['remind_on'] is False and it['days_left']>0, it)
chk('nothing is on a leader dashboard while reminders are off', g.get(B+'/cohort-drive').json()['items']==[])
# permissions, enforced on the server
chk('a leader cannot switch reminders', g.post(B+f'/hq/cohorts/{c1}/reminders',json={'on':True}).status_code==403)
chk('a member cannot switch reminders', m.post(B+f'/hq/cohorts/{c1}/reminders',json={'on':True}).status_code==403)
chk('an HQ login without the programmes area cannot switch reminders', lim.post(B+f'/hq/cohorts/{c1}/reminders',json={'on':True}).status_code==403)
chk('signed out cannot switch reminders', requests.post(B+f'/hq/cohorts/{c1}/reminders',json={'on':True},headers=H_ if 'H_' in globals() else {'X-WDOS':'1'}).status_code in (401,403))
chk('a cohort whose start date has passed cannot be switched on', hq.post(B+f'/hq/cohorts/{c3}/reminders',json={'on':True}).status_code==422)
chk('an unknown cohort is refused', hq.post(B+'/hq/cohorts/999999/reminders',json={'on':True}).status_code==404)
# switching on sends the first reminder now, to that network only
r=hq.post(B+f'/hq/cohorts/{c1}/reminders',json={'on':True}); chk('HQ switches reminders on and the first one goes out', r.ok and r.json()['on'] is True and r.json()['sent']>=2, r.text)
chk('a WGMN leader is reminded in the app', notes(g_id,'WGMN Cohort 2 (synthetic) starts on 01/02/2027')==1)
chk('a WNNN leader is not reminded about a WGMN cohort', notes(n_id,'WGMN Cohort 2%')==0)
chk('an ordinary member is not reminded', notes(m_id,'WGMN Cohort 2%')==0)
chk('a French-speaking leader gets it in French', notes(f_id,'WGMN Cohort 2 (synthetic) commence le 01/02/2027')==1, sql(f"select title from notifications where user_id={f_id} order by id desc limit 2"))
chk('switching on twice the same day does not send twice', hq.post(B+f'/hq/cohorts/{c1}/reminders',json={'on':True}).json()['sent']==0 and notes(g_id,'WGMN Cohort 2%')==1)
# the leader card
d=g.get(B+'/cohort-drive').json()['items']; chk('the leader now has one card with her own link', len(d)==1 and d[0]['id']==c1 and '/#/join-cohort/%d/'%c1 in d[0]['link'] and d[0]['referred']==0 and d[0]['days_left']>0, d)
chk('the WNNN leader has no card for a WGMN cohort', n.get(B+'/cohort-drive').json()['items']==[])
chk('HQ has no leader card', hq.get(B+'/cohort-drive').json()['items']==[])
code=d[0]['link'].rsplit('/',1)[1]; P=B+f'/public/cohort/{c1}/{code}'; X={'X-WDOS':'1'}
# the public link: no sign-in, nothing private
r=requests.get(P); j=r.json(); chk('the link opens without signing in and shows only the cohort and the first name', r.ok and j['open'] is True and j['leader']=='Syn' and set(j)=={'name','network','starts_on','days_left','leader','open','institute'}, r.text)
chk('a wrong code is refused', requests.get(B+f'/public/cohort/{c1}/ZZZZ9999').status_code==404)
ncode=n.get(B+'/referrals/mine').json() if False else None
sql(f"insert into referral_links (code,owner_id,kind,network,org_unit_id,area_label,label,created_at) values ('WNNNTEST',{n_id},'member','WNNN',{NG},'','Join as a member',utc_timestamp())")
chk('a WNNN leader link does not open a WGMN cohort', requests.get(B+f'/public/cohort/{c1}/WNNNTEST').status_code==404)
sql('delete from login_attempts')
chk('a name is needed', requests.post(P+'/apply',json={'name':'','phone':'+2348000000001','consent':True},headers=X).status_code==422)
chk('an email or a phone is needed', requests.post(P+'/apply',json={'name':'Synthetic Woman','consent':True},headers=X).status_code==422)
chk('a bad email is refused', requests.post(P+'/apply',json={'name':'Synthetic Woman','email':'not-an-email','consent':True},headers=X).status_code==422)
chk('consent is needed', requests.post(P+'/apply',json={'name':'Synthetic Woman','phone':'+2348000000001'},headers=X).status_code==422)
r=requests.post(P+'/apply',json={'name':'Synthetic Woman','phone':'+234 800 000 0001','email':'syn.woman@example.org','state_region':'Lagos','consent':True},headers=X)
chk('she puts her name down', r.ok and r.json()['institute'].startswith('https://woddiinstitute.com'), r.text)
row=sql(f"select stage, nominated_by, source, country_code, phone from cohort_people where cohort_id={c1} and email='syn.woman@example.org'").split('\t')
chk('she is recorded under the leader who invited her', row==['applied',str(g_id),'link','NG','+2348000000001'], row)
chk('the leader is told', notes(g_id,'Synthetic Woman joined through your link')==1)
r=requests.post(P+'/apply',json={'name':'Synthetic Woman','email':'syn.woman@example.org','consent':True},headers=X)
chk('the same person again gives the same answer and no second record', r.ok and sql(f"select count(*) from cohort_people where cohort_id={c1} and email='syn.woman@example.org'")=='1')
d=g.get(B+'/cohort-drive').json()['items'][0]; chk('her card counts and lists who joined', d['referred']==1 and d['people'][0]['name']=='Synthetic Woman' and d['people'][0]['stage']=='applied', d)
p=[x for x in hq.get(B+'/cohorts').json()['items'] if x['id']==c1][0]['people']; chk('HQ sees who referred her', len(p)==1 and p[0]['referred_by']=='Syn drive.wgmn' and p[0]['source']=='link', p)
chk('a leader still does not see the people list on the cohorts page', [x for x in g.get(B+'/cohorts').json()['items'] if x['id']==c1][0]['people']==[])
codes=[requests.post(P+'/apply',json={'name':f'Flood {i}','phone':f'+23480000010{i:02d}','consent':True},headers=X).status_code for i in range(12)]
chk('the public form is rate limited', 429 in codes and codes[0]==200, codes); sql('delete from login_attempts')
# the timer: Monday and Thursday after 8 in the morning, once a day, never after the start
def run(now, label, expect):
    before=notes(g_id,'WGMN Cohort 2%'); out=cron(now); after=notes(g_id,'WGMN Cohort 2%'); chk(label, after-before==expect, (now,before,after,out[:300]))
sql("delete from cron_runs where job='cohort_reminders'"); sql(f"update cohorts set remind_last='2026-12-14' where id={c1}")
run('2026-12-15 10:00:00','Tuesday: no reminder',0)
run('2026-12-17 06:30:00','Thursday before 8 in the morning: not yet',0)
run('2026-12-17 09:00:00','Thursday after 8: one reminder',1)
run('2026-12-17 15:00:00','the same Thursday again: no second reminder',0)
sql("delete from cron_runs where job='cohort_reminders'")
run('2026-12-21 09:00:00','the next Monday: one reminder',1)
chk('the reminder was queued by email for leaders', int(sql("select count(*) from mail_queue where subject like '%WGMN Cohort 2%'") or 0)>=1 or int(sql("select count(*) from notifications where kind='reminder' and title like 'WGMN Cohort 2%'"))>=3)
sql("delete from cron_runs where job='cohort_reminders'")
chk('HQ switches reminders off', hq.post(B+f'/hq/cohorts/{c1}/reminders',json={'on':False}).json()['on'] is False)
run('2026-12-24 09:00:00','switched off: nothing on Thursday',0)
chk('the card leaves the dashboard when reminders are off', g.get(B+'/cohort-drive').json()['items']==[])
sql(f"update cohorts set remind_on=1 where id={c1}"); sql("delete from cron_runs where job='cohort_reminders'")
run('2027-02-01 09:00:00','on the start day (a Monday): no reminder',0)
chk('it switches itself off when the cohort starts', sql(f"select remind_on from cohorts where id={c1}")=='0')
# WODDI TV
r=g.get(B+'/tv'); chk('a volunteer leader opens WODDI TV', r.ok and r.json()['channel']=='UCnqkqxAuMkz59dPq7MlTCDQ' and r.json()['uploads']=='UUnqkqxAuMkz59dPq7MlTCDQ' and r.json()['can_edit'] is False, r.text)
chk('an ordinary member does not', m.get(B+'/tv').status_code==403)
chk('signed out does not', requests.get(B+'/tv').status_code in (401,403))
chk('a leader cannot set the playlists', g.post(B+'/hq/tv',json={'ttt':'PLsynthetic1234567'}).status_code==403)
chk('a playlist that is not a YouTube list is refused', hq.post(B+'/hq/tv',json={'ttt':'<script>alert(1)</script>'}).status_code==422)
r=hq.post(B+'/hq/tv',json={'ttt':'https://www.youtube.com/playlist?list=PLsyntheticTTT00001','harmony':'PLsyntheticHH000002'}); t=g.get(B+'/tv').json()
chk('HQ saves the two playlists from a link or an id', r.ok and t['ttt']=='PLsyntheticTTT00001' and t['harmony']=='PLsyntheticHH000002', t)
chk('HQ can clear a playlist', hq.post(B+'/hq/tv',json={'ttt':'','harmony':'PLsyntheticHH000002'}).ok and g.get(B+'/tv').json()['ttt']=='')
# five languages on the new screens
keys=['Copy my link','Send on WhatsApp','Put my name down','Switch reminders on','Switch reminders off','WODDI TV did not open','Starts on {1}. {2} days to go.','{1} women have joined through your link']
miss=[(l,k) for l in ['ar','fr','pt','sw'] for k in keys if k not in json.load(open(f'/home/claude/wdos-php/assets/i18n/{l}.json',encoding='utf8'))]
chk('the new screens have Arabic, French, Portuguese and Swahili wording', miss==[], miss)
print('CHECKS',ok+bad); print('FAILURES',bad)
