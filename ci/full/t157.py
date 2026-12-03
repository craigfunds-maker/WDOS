# v109.80: meeting countdown every morning, the day itself, an hour before, 15 minutes before and "We are live" at the start.
import requests, subprocess, datetime
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
def wa(): return subprocess.run(['bash','-c','. /tmp/env.sh; php /home/claude/wa.php'],capture_output=True,text=True).stdout
ld=S('leader@test.local','leader-pass-1'); lid=ld.get(B+'/me').json()['user']['id']
now=datetime.datetime.now(datetime.UTC).replace(tzinfo=None); base={'mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['leaders:WGMN']}
def mk(title, start, created_today=False):
    r=hq.post(B+'/meetings',json={**base,'title':title,'starts_at':(now+datetime.timedelta(days=9)).strftime('%Y-%m-%dT%H:%M:%SZ'),'ends_at':(now+datetime.timedelta(days=9,hours=1)).strftime('%Y-%m-%dT%H:%M:%SZ')}); mid=r.json()['id']
    sql(f"update meetings set starts_at='{start:%Y-%m-%d %H:%M:%S}', ends_at='{start+datetime.timedelta(hours=2):%Y-%m-%d %H:%M:%S}'"+("" if created_today else f", created_at='{now-datetime.timedelta(days=2):%Y-%m-%d %H:%M:%S}'")+f" where id={mid}")
    return mid
def got(prefix): return int(sql(f"select count(*) from notifications where user_id={lid} and title like '{prefix}%'"))
four=now.replace(hour=15,minute=0,second=0)+datetime.timedelta(days=4)
mk('Countdown forum', four); mk('Tomorrow forum', now.replace(hour=20,minute=0,second=0)+datetime.timedelta(days=1))
if now.hour < 20: mk('Today forum', now+datetime.timedelta(hours=3) if (now+datetime.timedelta(hours=3)).date()==now.date() else now+datetime.timedelta(hours=2))
mk('Hour forum', now+datetime.timedelta(minutes=50)); mk('Soon forum', now+datetime.timedelta(minutes=10)); mk('Live forum', now+datetime.timedelta(seconds=60))
mk('New forum', now+datetime.timedelta(days=3), created_today=True)
sql("delete from notifications where title like '%forum%'"); o=wa()
morning=now.hour>=7
chk('a countdown goes out each morning: "4 days to go"', not morning or got('4 days to go: Countdown forum')==1, o)
chk('the day before it says Tomorrow', not morning or got('Tomorrow: Tomorrow forum')==1)
chk('on the day it says Today', now.hour>=20 or not morning or got('Today: Today forum')==1)
chk('an hour before', got('In one hour: Hour forum')==1)
chk('15 minutes before', got('In 15 minutes: Soon forum')==1)
chk('at the start time: We are live', got('We are live: Live forum')==1, sql(f"select title from notifications where user_id={lid} and title like '%Live forum%'"))
chk('a meeting invited today gets no countdown the same day', got('3 days to go: New forum')==0)
o2=wa(); chk('each reminder goes only once a day', got('4 days to go: Countdown forum')<=1 and got('We are live: Live forum')==1, o2)
# the next day the countdown goes out again with the new number
sql("update meetings set starts_at=DATE_SUB(starts_at, INTERVAL 1 DAY) where title='Countdown forum'"); wa()
chk('the next morning a new count goes out (3 days to go)', not morning or got('3 days to go: Countdown forum')==1)
chk('the host gets them too', int(sql("select count(*) from notifications n join users u on u.id=n.user_id where u.email='hq@test.local' and n.title like 'We are live: Live forum%'"))==1)
print('FAILURES', bad)
