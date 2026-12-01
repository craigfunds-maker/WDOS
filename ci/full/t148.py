# v109.61: the WDOS documents archive (HQ only). Every file that passes through WDOS is filed here by itself.
import requests, subprocess, base64, time
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0].replace('n=[700]','n=[4400]'))
def pdf(text):
    body=f"BT /F1 12 Tf 72 712 Td ({text}) Tj ET".encode()
    return 'data:application/pdf;base64,'+base64.b64encode(b'%PDF-1.4\n1 0 obj<<>>endobj\n4 0 obj<< /Length '+str(len(body)).encode()+b' >>\nstream\n'+body+b'\nendstream\nendobj\ntrailer<<>>\n%%EOF\n').decode()
def up(s,name,text,purpose='room'): r=s.post(B+'/files',json={'name':name,'data':pdf(text),'purpose':purpose}); return r.json()['file']['id']
def wa(): return subprocess.run(['bash','-c','. /tmp/env.sh; php /home/claude/wa.php'],capture_output=True,text=True).stdout
ld=S('leader@test.local','leader-pass-1'); lid=ld.get(B+'/me').json()['user']['id']
def find(q, **k): return hq.get(B+'/hq/documents',params={'q':q,**k}).json()
# 1. files from every corner of WDOS
rid=ld.post(B+'/reporting/open',json={'template':'monthly_leadership'}).json().get('id')
rf=up(ld,'November report.pdf','Uyo outreach reached ninety women','report'); ld.post(B+f'/reporting/report/{rid}/documents',json={'file_id':rf})
cf=up(ld,'ward plan.pdf','Ward visit plan for Calabar')
r=ld.post(B+'/rooms/chat',json={'network':'WGMN','cc':'NG','body':'The plan','files':[cf]}); chk('a leader posts a file in her region chat', r.ok, r.text)
r=hq.post(B+'/meetings',json={'title':'Archive forum','mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['hq_team:ALL'],'starts_at':'2026-12-03T09:00:00Z','ends_at':'2026-12-03T10:00:00Z'}); mid=r.json()['id']
sf=up(hq,'forum slides.pdf','Budget lines for the forum'); r=hq.post(B+f'/meetings/{mid}/files',json={'file_id':sf}); chk('slides attached to the meeting', r.ok, r.text)
hq.post(B+f'/meetings/{mid}/close',json={'minutes':'We agreed the Kano outreach and the Q1 budget.'})
loose=up(ld,'loose note.pdf','Nothing attached here')
lib=hq.post(B+'/library',json={'title':'Code of conduct','category':'General','audience':'leaders','data':pdf('Volunteers must respect confidentiality'),'file_name':'conduct.pdf'}).json().get('id')
wa(); chk('new documents are filed by themselves', int(sql('select count(*) from docs_items'))>=6, sql('select count(*) from docs_items'))
t=hq.get(B+'/hq/documents/tree').json(); secs={s['key']:s['n'] for s in t['sections']}
chk('the report document is filed under Reports', secs.get('reports')==1, secs)
chk('the chat file is filed under Leadership chats', secs.get('chats')==1, secs)
chk('meeting slides are filed under Meetings', secs.get('meetings',0)>=1, secs)
chk('the minutes are kept as a text document', secs.get('minutes')==1, secs)
chk('a library file is kept', secs.get('library')==1, secs)
chk('a file not attached to anything is under Other uploads', secs.get('uploads',0)>=1, secs)
rep=[s for s in t['sections'] if s['key']=='reports'][0]
chk('folders go network, then year, then month', rep['networks'][0]['key']=='WGMN' and rep['networks'][0]['years'][0]['months'][0]['month']>=1, rep)
# 2. search, including the words inside the files
d=find('ninety'); chk('search finds words inside a PDF', d['total']==1 and d['items'][0]['name']=='November report.pdf' and 'snippet' in d['items'][0], d)
chk('search finds by meeting name', find('Archive forum')['total']>=2)
chk('search finds the minutes text', find('Kano')['items'][0]['section']=='minutes')
chk('search finds by who uploaded it', find('Leader')['total']>=1 or find(ld.get(B+'/me').json()['user']['first_name'])['total']>=3)
chk('filters by folder', hq.get(B+'/hq/documents',params={'section':'chats','network':'WGMN'}).json()['total']==1)
chk('filters by kind', hq.get(B+'/hq/documents',params={'type':'image'}).json()['total']==0 and hq.get(B+'/hq/documents',params={'type':'pdf'}).json()['total']>=5)
item=d['items'][0]
r=hq.get(B[:-4]+item['url']); chk('HQ opens the document', r.status_code==200 and r.content[:4]==b'%PDF')
chk('the opening is logged', sql(f"select count(*) from activity_log where action='document_opened' and ref_id={item['id']}")=='1')
mi=find('Kano')['items'][0]; chk('the minutes open as text', 'Kano outreach' in hq.get(B[:-4]+mi['url']).text)
# 3. nobody outside HQ
chk('a leader cannot list the archive', ld.get(B+'/hq/documents').status_code==403 and ld.get(B+'/hq/documents/tree').status_code==403)
chk('a leader cannot open an archived document', ld.get(B[:-4]+item['url']).status_code==403)
chk('signed out: nothing', S().get(B+'/hq/documents').status_code in (401,403))
r=hq.post(B+'/hq/staff',json={'first_name':'Narrow','last_name':'Test','email':'narrow.docs@example.org','features':['reports']}); nid=r.json()['id']; sql(f"update users set must_change_password=0 where id={nid}")
sql('delete from login_attempts'); nr=S(); nr.post(B+'/auth/login',json={'email':'narrow.docs@example.org','password':r.json()['temporary_password']})
chk('an HQ login without the documents area is kept out', nr.get(B+'/hq/documents').status_code==403)
hq.post(B+f'/hq/staff/{nid}/access',json={'features':['reports','documents']}); chk('given the area, she gets in', nr.get(B+'/hq/documents').status_code==200)
# 4. HQ folders
r=hq.post(B+'/hq/documents/folders',json={'name':'Board pack 2026'}); fid=r.json()['id']; chk('HQ makes a folder', r.ok)
chk('no two folders with one name', hq.post(B+'/hq/documents/folders',json={'name':'Board pack 2026'}).status_code==409)
sub=hq.post(B+'/hq/documents/folders',json={'name':'Finance','parent_id':fid}).json()['id']
chk('puts documents in it', hq.post(B+f'/hq/documents/folders/{fid}/items',json={'items':[item['id'],mi['id']]}).ok and hq.get(B+'/hq/documents',params={'folder':fid}).json()['total']==2)
nf=up(hq,'board minutes.pdf','Signed board resolution'); r=hq.post(B+f'/hq/documents/folders/{sub}/items',json={'file_id':nf})
chk('uploads straight into a folder', r.ok and hq.get(B+'/hq/documents',params={'folder':sub}).json()['items'][0]['section']=='hq', r.text)
chk('the upload is searchable after the job reads it', (wa() or True) and find('resolution')['total']==1)
hq.post(B+f'/hq/documents/folders/{fid}/items',json={'items':[mi['id']],'remove':True})
chk('taking it out of a folder keeps it in the archive', hq.get(B+'/hq/documents',params={'folder':fid}).json()['total']==1 and find('Kano')['total']==1)
hq.post(B+f'/hq/documents/folders/{fid}',json={'name':'Board pack 2026 final'}); chk('renames a folder', any(f['name']=='Board pack 2026 final' for f in hq.get(B+'/hq/documents/tree').json()['folders']))
hq.post(B+f'/hq/documents/folders/{fid}',json={'delete':True})
chk('removing a folder removes its subfolders, never the documents', not hq.get(B+'/hq/documents/tree').json()['folders'] and find('resolution')['total']==1 and find('ninety')['total']==1)
# 5. originals deleted, the archive keeps its copy
hq.post(B+f'/library/{lib}/delete',json={'confirm':True}); hq.post(B+f'/meetings/{mid}/delete',json={'confirm':True,'reason':'test'})
chk('a deleted library file is still in the archive and opens', find('confidentiality')['total']==1 and hq.get(B[:-4]+find('confidentiality')['items'][0]['url']).content[:4]==b'%PDF')
chk('a deleted meeting keeps its minutes and slides here', find('Kano')['total']==1 and find('Budget lines')['total']==1)
ld.post(B+f'/reporting/report/{rid}/documents/{rf}/delete',json={})
chk('a document taken off a report stays in the archive', find('ninety')['total']==1)
chk('nothing is filed twice', sql("select count(*) from (select kind,ref_id from docs_items group by kind,ref_id having count(*)>1) x")=='0')
print('FAILURES',bad)
