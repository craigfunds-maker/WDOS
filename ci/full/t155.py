# v109.79: the meeting agenda as a file (Word, PDF and the like), at scheduling and on the meeting page. Synthetic files only.
import requests, base64, datetime
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
def pdf(text):
    body=f"BT /F1 12 Tf 72 712 Td ({text}) Tj ET".encode()
    return 'data:application/pdf;base64,'+base64.b64encode(b'%PDF-1.4\n1 0 obj<<>>endobj\n4 0 obj<< /Length '+str(len(body)).encode()+b' >>\nstream\n'+body+b'\nendstream\nendobj\ntrailer<<>>\n%%EOF\n').decode()
def up(s,name,text): r=s.post(B+'/files',json={'name':name,'data':pdf(text)}); return r.json()['file']['id']
def tt(days): return (datetime.datetime.utcnow()+datetime.timedelta(days=days)).strftime('%Y-%m-%dT%H:%M:%SZ')
ld=S('leader@test.local','leader-pass-1')
base={'mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['leaders:WGMN']}
a1=up(hq,'Agenda forum.pdf','1. Welcome 2. Reports 3. Plans'); a2=up(hq,'Budget annex.pdf','Annex')
r=hq.post(B+'/meetings',json={**base,'title':'Agenda file forum','starts_at':tt(3),'ends_at':tt(3.05),'agenda':'','agenda_files':[a1,a2]}); chk('a meeting is scheduled with two agenda files and no typed agenda', r.ok, r.text); mid=r.json()['id']
d=hq.get(B+f'/meetings/{mid}').json(); ag=[f for f in d['files'] if f['role']=='agenda']
chk('both files are on the meeting as agenda files', sorted(f['name'] for f in ag)==['Agenda forum.pdf','Budget annex.pdf'], d['files'])
chk('an invited leader sees the agenda files', len([f for f in ld.get(B+f'/meetings/{mid}').json()['files'] if f['role']=='agenda'])==2)
chk('an invited leader can download the agenda', ld.get(B+f'/files/{a1}').status_code==200)
w1=up(hq,'WNNN agenda.pdf','Only for WNNN'); hq.post(B+'/meetings',json={**base,'audiences':['leaders:WNNN'],'title':'WNNN only','starts_at':tt(3),'ends_at':tt(3.05),'agenda_files':[w1]})
chk('a WGMN leader cannot open the agenda of a WNNN-only meeting', ld.get(B+f'/files/{w1}').status_code in (403,404))
lf=up(ld,'Not mine.pdf','x'); r=hq.post(B+'/meetings',json={**base,'title':'Stolen file','starts_at':tt(4),'ends_at':tt(4.05),'agenda_files':[lf]})
chk('a file someone else uploaded cannot be attached as an agenda', r.ok and not hq.get(B+f"/meetings/{r.json()['id']}").json()['files'])
many=[up(hq,f'a{i}.pdf','x') for i in range(7)]; r=hq.post(B+'/meetings',json={**base,'title':'Many','starts_at':tt(5),'ends_at':tt(5.05),'agenda_files':many})
chk('at most five agenda files are kept', len(hq.get(B+f"/meetings/{r.json()['id']}").json()['files'])==5)
a3=up(hq,'Revised agenda.pdf','Revised'); r=hq.post(B+f'/meetings/{mid}/files',json={'file_id':a3,'role':'agenda'})
chk('the host adds an agenda file on the meeting page', r.ok and any(f['name']=='Revised agenda.pdf' and f['role']=='agenda' for f in r.json()['files']), r.text)
s1=up(hq,'Slides.pdf','Slides'); r=hq.post(B+f'/meetings/{mid}/files',json={'file_id':s1}); chk('slides stay slides', [f['role'] for f in r.json()['files'] if f['name']=='Slides.pdf']==['document'])
r=ld.post(B+f'/meetings/{mid}/files',json={'file_id':lf,'role':'agenda'}); chk('a leader who is not the host cannot add an agenda file', r.status_code in (403,404), r.status_code)
r=hq.post(B+f'/meetings/{mid}/files/{a2}/remove',json={}); chk('the host removes an agenda file', r.ok and 'Budget annex.pdf' not in [f['name'] for f in r.json()['files']])
html=sql("select html from mail_outbox where subject like 'Meeting: Agenda file forum%' limit 1")
n=int(sql("select count(*) from mail_outbox where subject like 'Meeting: Agenda file forum%'") or 0)
chk('the invitation email names the agenda files (when emails are queued)', n==0 or 'Agenda forum.pdf' in html, html[:300])
print('FAILURES', bad)
