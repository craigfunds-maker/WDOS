# v109.104: on the dashboard countdown the host and HQ see how replies stand; an invited leader is asked "Will you attend?". Made-up people only.
import datetime
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
ld=S('leader@test.local','leader-pass-1')
now=datetime.datetime.now(datetime.UTC).replace(tzinfo=None); T=lambda d: (now+datetime.timedelta(days=d)).strftime('%Y-%m-%dT%H:%M:%SZ')
r=hq.post(B+'/meetings',json={'mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['leaders:WGMN'],'title':'Host view forum','starts_at':T(2),'ends_at':T(2.05)}); chk('the meeting is scheduled', r.ok, r.text); mid=r.json()['id']
lid=ld.get(B+'/me').json()['user']['id']
ld.post(B+f'/meetings/{mid}/rsvp',json={'answer':'yes'})
H=[m for m in hq.get(B+'/meetings/countdown').json()['items'] if m['id']==mid]
chk('the host sees the meeting with the host view', H and H[0]['host_view'] and H[0]['replies']['invited']>=1, H)
chk('the host view counts the replies', H and H[0]['replies']['yes']>=1, H and H[0]['replies'])
L=[m for m in ld.get(B+'/meetings/countdown').json()['items'] if m['id']==mid]
chk('an invited leader is asked to reply, with no host figures', L and not L[0]['host_view'] and L[0]['replies'] is None, L)
print('FAILURES', bad)
