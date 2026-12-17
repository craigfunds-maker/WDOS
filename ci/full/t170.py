# v109.119: the one-time "onboarding works again" notice reaches seated leaders who signed in but did not finish, once, in their language.
import requests, subprocess
B='http://localhost:8080/api'; bad=0
def chk(n,c,e=''):
    global bad
    print(('PASS ' if c else 'FAIL ')+n, '' if c else str(e)[:400]); bad+=0 if c else 1
def sql(q): return subprocess.run(['mariadb','--socket=/tmp/mdb.sock','-uroot','wdos','-N'],input=q,capture_output=True,text=True).stdout.strip()
def S(e,p):
    s=requests.Session(); s.headers.update({'X-WDOS':'1'}); sql('delete from login_attempts'); r=s.post(B+'/auth/login',json={'email':e,'password':p}); assert r.ok, r.text; return s
hq=S('hq@test.local','hq-password-1'); leader=S('leader@test.local','leader-pass-1')
lid=int(sql("select id from users where email='leader@test.local'"))
sql(f"update users set lang='fr' where id={lid}")
w=hq.get(B+'/hq/onboarding/fixed-notice').json()
chk('the signed-in leader who has not finished is waiting', w['waiting']>=1 and w['by_lang'].get('fr',0)>=1, w)
chk('a leader cannot send it', leader.post(B+'/hq/onboarding/fixed-notice',json={}).status_code==403)
r=hq.post(B+'/hq/onboarding/fixed-notice',json={}); chk('HQ sends', r.ok and r.json()['sent']==w['waiting'], r.text)
chk('she gets it in French, pointing at her onboarding', sql(f"select concat(title,'|',url) from notifications where user_id={lid} and url like '#/onboarding?fixed%'").endswith(', votre intégration fonctionne à nouveau|#/onboarding?fixed=1'))
r=hq.post(B+'/hq/onboarding/fixed-notice',json={}); chk('a second send tells nobody twice', r.json()['sent']==0, r.text)
steps=sql("select code from onboarding_steps where is_active=1 and required=1").split()
for c in steps: sql(f"insert ignore into onboarding_progress (user_id,step_code,done_at,seconds,note) values ({lid},'{c}',now(),99,'none')")
sql(f"delete from notifications where user_id={lid} and url='#/onboarding?fixed=1'")
chk('a leader who has finished is not told', hq.get(B+'/hq/onboarding/fixed-notice').json()['waiting']==0)
print('FAILURES', bad)
