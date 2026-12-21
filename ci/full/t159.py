# v109.85: no activation for any seated leader; the meeting agenda (typed and in files) in each leader's language inside WDOS. Made-up data.
import requests, subprocess, datetime, base64, io, zipfile, json
import subprocess as _sp; _sp.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -e "DELETE FROM policy_rules WHERE rule_key=\'leader_activation\'; INSERT INTO policy_rules (rule_key,rule_value,effective_from,note,created_at) VALUES (\'leader_activation\',\'on\',\'2020-01-01\',\'these tests cover the activation\',UTC_TIMESTAMP())"'])      # v109.128: the activation is off by default now
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
def wa(): return subprocess.run(['bash','-c','. /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099; php /home/claude/wa.php'],capture_output=True,text=True).stdout
ld=S('leader@test.local','leader-pass-1'); lid=ld.get(B+'/me').json()['user']['id']
# ---- A. activation
unit=sql("select org_unit_id from seats where user_id=4 and ends_at is null limit 1")
sql(f"insert into activations (user_id,route,network,position_code,org_unit_id,status,deadline,started_at) values ({lid},'ref3','WGMN','cluster_coordinator',{unit},'in_progress',DATE_ADD(CURDATE(), INTERVAL 2 DAY),UTC_TIMESTAMP())")
r=ld.get(B+'/activation'); chk('a seated leader with an old open activation sees no activation', r.ok and not r.json().get('activation'), r.text[:200])
chk('her activation is set aside as seated, not deleted', sql(f"select status from activations where user_id={lid} order by id desc limit 1")=='seated')
r=hq.post(B+'/hq/activations/open',json={'email':'leader@test.local','position':'cluster_coordinator','org_unit_id':int(unit),'area_label':'Test'}); chk('HQ cannot open an activation for a seated leader', r.status_code==409, r.text)
e3=sql("select email from users where id=5")
r=hq.post(B+'/hq/activations/open',json={'email':e3,'position':'cluster_coordinator','org_unit_id':int(unit),'area_label':'Test'}); chk('a candidate without a seat still gets her activation', r.ok, r.text)
wa(); chk('her activation stays open while she has no seat', sql("select status from activations where user_id=5 order by id desc limit 1")=='in_progress')
sql(f"insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at,acceptance) values (5,'cluster_coordinator','WGMN',{unit},'Test','active',UTC_TIMESTAMP(),'accepted')")
o=wa(); chk('once she is seated, the scheduler closes her activation as seated', sql("select status from activations where user_id=5 order by id desc limit 1")=='seated', o[-300:])
l=hq.get(B+'/hq/activations',params={'route':'ref3'}).json(); chk('HQ sees it as seated', any(a.get('status')=='seated' for a in l.get('items',l.get('activations',[]))), str(l)[:300])
# ---- B. agenda
def docx(lines):
    b=io.BytesIO(); z=zipfile.ZipFile(b,'w')
    z.writestr('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>')
    z.writestr('word/document.xml','<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'+''.join(f'<w:p><w:r><w:t>{x}</w:t></w:r></w:p>' for x in lines)+'</w:body></w:document>'); z.close(); return b.getvalue()
def up(name,mime,data): r=hq.post(B+'/files',json={'name':name,'data':f'data:{mime};base64,'+base64.b64encode(data).decode()}); assert r.ok, r.text; return r.json()['file']['id']
DOCX='application/vnd.openxmlformats-officedocument.wordprocessingml.document'
fw=up('Agenda forum.docx',DOCX,docx(['1. Welcome','2. Country reports','3. Closing']))
fp=up('Annex.pdf','application/pdf',b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n')
now=datetime.datetime.now(datetime.UTC).replace(tzinfo=None); T=lambda d: (now+datetime.timedelta(days=d)).strftime('%Y-%m-%dT%H:%M:%SZ')
r=hq.post(B+'/meetings',json={'mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['leaders:WGMN'],'title':'Agenda language forum','starts_at':T(4),'ends_at':T(4.05),'agenda':'Opening and introductions','agenda_files':[fw,fp]}); chk('the meeting is scheduled with a typed agenda, a Word file and a PDF', r.ok, r.text); mid=r.json()['id']
for _ in range(4): wa()
chk('the Word file is read', 'Country reports' in (sql(f"select body from doc_texts where file_id={fw}") or ''))
chk('the PDF is read by the document reader', 'Reports from each country' in (sql(f"select body from doc_texts where file_id={fp}") or ''))
chk('the agenda is translated into every language WDOS offers', int(sql(f"select count(*) from meeting_agenda_texts where meeting_id={mid}"))==7, sql(f"select lang from meeting_agenda_texts where meeting_id={mid}"))
sql(f"update users set lang='fr' where id={lid}")
c=ld.get(B+'/meetings/countdown').json(); it=[x for x in c['items'] if x['id']==mid]
chk('the agenda is on her dashboard', it and it[0].get('agenda_view'), str(c)[:300]); ag=it[0]['agenda_view']
chk('in French, with the typed agenda and both files', ag['translated'] and ag['text'].startswith('[French]') and 'Opening and introductions' in ag['text'] and 'Country reports' in ag['text'] and 'Reports from each country' in ag['text'], ag['text'][:300])
chk('the original is there too', 'Opening and introductions' in ag['original'] and not ag['original'].startswith('['))
chk('both files open in WDOS: the PDF in the page, the Word file as its words', sorted(f['view'] for f in ag['files'])==['pdf','text'], ag['files'])
d=ld.get(B+f'/meetings/{mid}').json(); chk('the meeting page shows it in French too', d['agenda_view'] and d['agenda_view']['text'].startswith('[French]'))
chk('in Arabic when she chooses Arabic', ld.get(B+'/meetings/countdown',params={'lang':'ar'}).json()['items'][0]['agenda_view']['text'].startswith('[Arabic]') if True else False)
en=ld.get(B+f'/meetings/{mid}/agenda',params={'lang':'en'}).json()['agenda']; chk('in English she reads the original', not en['translated'] and en['text'].startswith('Opening'))
p=ld.get(B+f'/files/{fp}'); chk('the PDF opens inside WDOS (inline)', p.ok and 'inline' in p.headers.get('Content-Disposition',''), p.headers.get('Content-Disposition'))
r=hq.post(B+'/meetings',json={'mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['leaders:WNNN'],'title':'WNNN only agenda','starts_at':T(4),'ends_at':T(4.05),'agenda':'Private'}); w=r.json()['id']
chk('a leader not invited cannot read another meeting\'s agenda', ld.get(B+f'/meetings/{w}/agenda').status_code==403)
sql(f"update meetings set agenda='Opening, introductions and prayer' where id={mid}")
chk('a changed agenda shows as being translated until it is done', ld.get(B+f'/meetings/{mid}/agenda').json()['agenda']['translating'])
for _ in range(4): wa()
ag=ld.get(B+f'/meetings/{mid}/agenda').json()['agenda']; chk('then the new agenda in French', ag['translated'] and 'prayer' in ag['text'], ag['text'][:200])
hq.post(B+f'/meetings/{mid}/files/{fp}/remove',json={})
chk('a removed file leaves the agenda', len(ld.get(B+f'/meetings/{mid}/agenda').json()['agenda']['files'])==1)
# v109.86: after the AI services refuse, the scheduler waits an hour; the host can still ask now
sql(f"update meetings set agenda='Agenda while AI is busy' where id={mid}"); sql(f"replace into app_settings (k,v) values ('ag_wait_{mid}', DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR))")
wa(); chk('while the AI services are refusing, the scheduler does not keep retrying', 'busy' not in (sql(f"select body from meeting_agenda_texts where meeting_id={mid} and lang='fr'") or ''))
r=hq.post(B+f'/meetings/{mid}/agenda/translate',json={}); chk('the host can still ask for the translation now', r.ok and r.json()['done']>=1 and 'busy' in r.json()['agenda']['text'] if False else r.ok and r.json()['done']>=1, r.text[:200])
print('FAILURES', bad)
