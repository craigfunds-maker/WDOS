# v109.60: the institutional archive for HQ staff (WODDI Expanded Archive Framework + Archive Developer Handover).
import requests, subprocess, json, datetime, os, time, base64, io, re
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0].replace('n=[700]','n=[4300]'))
def login(e,p):
    sql('delete from login_attempts'); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); return s
def staff(fn, email):
    r=hq.post(B+'/hq/staff',json={'first_name':fn,'last_name':'Test','email':email}); d=r.json(); sql(f"update users set must_change_password=0 where id={d['id']}"); return d['id'], login(email,d['temporary_password'])
def pdf(text):
    body=f"BT /F1 12 Tf 72 712 Td ({text}) Tj ET".encode()
    return 'data:application/pdf;base64,'+base64.b64encode(b'%PDF-1.4\n1 0 obj<<>>endobj\n4 0 obj<< /Length '+str(len(body)).encode()+b' >>\nstream\n'+body+b'\nendstream\nendobj\ntrailer<<>>\n%%EOF\n').decode()
def up(s,name,text): return s.post(B+'/files',json={'name':name,'data':pdf(text),'purpose':'room'}).json()['file']['id']
hqid=int(sql("select id from users where email='hq@test.local'"))
ada,sa=staff('Ada','ada.fin@example.org'); bola,sb=staff('Bola','bola.prog@example.org'); chi,sc=staff('Chi','chi.prog@example.org')
dami,sd=staff('Dami','dami.mgmt@example.org'); eze,se=staff('Eze','eze.none@example.org'); fola,sf=staff('Fola','fola.it@example.org')
acc=lambda uid,**k: hq.post(B+'/archive/admin/access',json={'user_id':uid,**k})
chk('a super administrator gives archive access', acc(ada,department='finance',is_head=True,specialists=['finance']).ok and acc(bola,department='programmes').ok and acc(chi,department='programmes',is_head=True).ok
    and acc(dami,department='administration',is_management=True).ok and acc(fola,department='it',is_admin=True).ok)
# 1. default: no access
chk('an HQ login without archive access sees no archive', se.get(B+'/archive/home').json()['access'] is False and se.get(B+'/archive/records').status_code==403)
chk('a member cannot open the archive at all', not S().get(B+'/archive/home').ok)
h=sb.get(B+'/archive/home').json()
chk('the home shows seven pillars and the 30 collections', h['access'] and len(h['pillars'])==7 and len(h['collections'])==30 and h['collections'][0]['name']=="Founder's Office & Institutional Legacy" and h['collections'][29]['code']=='30')
chk('the 20-part programme structure is seeded under 12', len([s for s in h['subcollections'] if s['collection']=='12'])==20)
# 2. file a record
sub12=[s for s in h['subcollections'] if s['collection']=='12' and s['name'].startswith('17 ')][0]['id']
f1=up(sb,'wiws-report.pdf','Abuja summit budget and attendance')
r=sb.post(B+'/archive/records',json={'title':'WIWS 2027 RISE final report','collection':'12','subcollection_id':sub12,'record_type':'RPT','department':'programmes','programme':'WIWS','year':2027,'edition':'WIWS 2027 RISE, Abuja','country_code':'NG','classification':'department','keywords':'summit report','file_id':f1})
rid=r.json().get('id'); chk('a programme officer files a record with its metadata', r.ok and r.json()['ref']=='WODDI-WIWS-2027-RPT-0001' and r.json()['record']['status']=='draft', r.text)
chk('the same file cannot be filed twice', sb.post(B+'/archive/records',json={'title':'Again','collection':'12','record_type':'RPT','file_id':f1}).status_code==409)
f1b=up(sb,'copy.pdf','Abuja summit budget and attendance')
chk('an identical copy is flagged as a duplicate', sb.post(B+'/archive/records',json={'title':'Copy','collection':'12','record_type':'RPT','file_id':f1b}).status_code==409)
chk('a record must be classified properly', sb.post(B+'/archive/records',json={'title':'X','collection':'99','record_type':'RPT','body':'text'}).status_code==422 and sb.post(B+'/archive/records',json={'title':'Public one','collection':'30','record_type':'DOC','body':'x','classification':'public'}).status_code==422)
chk('another department cannot see a draft', sa.get(B+f'/archive/records/{rid}').status_code==404)
chk('the head of the department can see the draft', sc.get(B+f'/archive/records/{rid}').ok)
# 3. review
chk('she sends it for review', sb.post(B+f'/archive/records/{rid}/submit',json={}).ok and sql(f"select count(*) from notifications where user_id={chi} and title='Archive record to review'")=='1')
chk('the notice carries no record content', 'Abuja' not in sql(f"select concat(title,body) from notifications where user_id={chi} and title='Archive record to review'"))
chk('she cannot approve her own record', sb.post(B+f'/archive/records/{rid}/review',json={'outcome':'approved'}).status_code==403)
chk('another department head cannot review it', sa.post(B+f'/archive/records/{rid}/review',json={'outcome':'approved'}).status_code==403)
chk('returning needs a reason', sc.post(B+f'/archive/records/{rid}/review',json={'outcome':'returned'}).status_code==422)
r=sc.post(B+f'/archive/records/{rid}/review',json={'outcome':'returned','comment':'Add the edition location in the title.'}); chk('the head returns it with a note', r.ok and r.json()['record']['status']=='returned')
r=sb.post(B+f'/archive/records/{rid}/edit',json={'title':'WIWS 2027 RISE final report, Abuja'}); chk('she corrects it', r.ok and r.json()['record']['title'].endswith('Abuja'), r.text)
sb.post(B+f'/archive/records/{rid}/submit',json={}); r=sc.post(B+f'/archive/records/{rid}/review',json={'outcome':'approved'})
chk('the head approves it', r.ok and r.json()['record']['status']=='approved' and r.json()['record']['current_version']==1)
chk('an approved record cannot be edited', sb.post(B+f'/archive/records/{rid}/edit',json={'title':'Changed'}).status_code==403)
# 4. scopes after approval
chk('the department classification keeps other departments out', sa.get(B+f'/archive/records/{rid}').status_code==404 and not any(x['id']==rid for x in sa.get(B+'/archive/records').json()['items']))
chk('management sees it', sd.get(B+f'/archive/records/{rid}').ok)
d=sf.get(B+f'/archive/records/{rid}').json(); chk('the archive administrator sees the register entry, not the content', d.get('restricted') is True and 'body' not in d['record'] and 'versions' not in d)
chk('its file opens for management, not for another department, not for HQ without archive access',
    sd.get(B+f'/files/{f1}').status_code==200 and sa.get(B+f'/files/{f1}').status_code==404 and se.get(B+f'/files/{f1}').status_code==404)
chk('even a super administrator needs archive access to open it', hq.get(B+f'/files/{f1}').status_code==404)
r=sd.get(B+'/archive/records?q=attendance').json(); chk('search finds words inside the PDF', any(x['id']==rid for x in r['items']) and 'snippet' in [x for x in r['items'] if x['id']==rid][0], r)
chk('search finds nothing she may not see', not any(x['id']==rid for x in sa.get(B+'/archive/records?q=attendance').json()['items']))
chk('filters work', any(x['id']==rid for x in sd.get(B+'/archive/records?programme=WIWS&year_from=2027&pillar=3').json()['items']) and not sd.get(B+'/archive/records?programme=WHI').json()['items'])
# 5. versions
f2=up(sb,'wiws-report-v2.pdf','Abuja summit budget revised')
chk('a new version needs a note', sb.post(B+f'/archive/records/{rid}/versions',json={'file_id':f2}).status_code==422)
r=sb.post(B+f'/archive/records/{rid}/versions',json={'file_id':f2,'notes':'Corrected attendance figures'}); chk('a new version is added as a draft', r.ok and r.json()['version']==2)
chk('the approved version stays current meanwhile', sd.get(B+f'/archive/records/{rid}').json()['record']['current_version']==1)
sb.post(B+f'/archive/records/{rid}/submit',json={}); r=sc.post(B+f'/archive/records/{rid}/review',json={'outcome':'approved'})
d=sd.get(B+f'/archive/records/{rid}').json(); chk('approving it makes v2 current and v1 superseded', d['record']['current_version']==2 and [v['status'] for v in d['versions']]==['approved','superseded'])
# 6. finance specialist area
f3=up(sa,'voucher.pdf','Payment voucher 0042')
r=sa.post(B+'/archive/records',json={'title':'Payment voucher 0042','collection':'18','record_type':'VCH','department':'finance','classification':'department','file_id':f3}); fin=r.json()['id']
chk('finance records get the finance specialist area', r.json()['record']['specialist']=='finance')
sa.post(B+f'/archive/records/{fin}/submit',json={})
chk('management without the finance area cannot review or open it', sd.post(B+f'/archive/records/{fin}/review',json={'outcome':'approved'}).status_code==403)
acc(dami,department='administration',is_management=True,specialists=['finance'])
chk('given the finance area, management reviews it', sd.post(B+f'/archive/records/{fin}/review',json={'outcome':'approved'}).ok)
chk('the programmes head still cannot open it', sc.get(B+f'/archive/records/{fin}').status_code==404)
# 7. restricted, with named people
r=sc.post(B+'/archive/records',json={'title':'Confidential partner note','collection':'25','record_type':'DOC','department':'programmes','classification':'restricted','body':'Private terms under negotiation','people':[bola]}); rs=r.json()['id']
sc.post(B+f'/archive/records/{rs}/submit',json={}); sd.post(B+f'/archive/records/{rs}/review',json={'outcome':'approved'})
chk('a restricted record opens for the people named on it', sb.get(B+f'/archive/records/{rs}').ok and sa.get(B+f'/archive/records/{rs}').status_code==404)
# 8. delete, retire, legal hold
r=sb.post(B+'/archive/records',json={'title':'Scratch','collection':'29','record_type':'DOC','body':'draft text'}); dr=r.json()['id']
chk('a never-submitted draft is deleted by its maker', sb.post(B+f'/archive/records/{dr}/delete',json={'confirm':True}).ok)
chk('an approved record is never deleted', sb.post(B+f'/archive/records/{rid}/delete',json={'confirm':True}).status_code==403)
chk('retiring needs a reason', sd.post(B+f'/archive/records/{rid}/retire',json={}).status_code==422)
sd.post(B+f'/archive/records/{rid}/hold',json={'on':True}); chk('legal hold blocks retirement', sd.post(B+f'/archive/records/{rid}/retire',json={'reason':'Superseded by the 2028 report.'}).status_code==409)
sd.post(B+f'/archive/records/{rid}/hold',json={'on':False})
# 9. evidence set and completeness
r=sc.post(B+'/archive/sets',json={'template':'wiws','name':'WIWS 2027 RISE, Abuja','department':'programmes','programme':'WIWS','year':2027,'due_on':'2020-01-01'}); sid=r.json()['id']
d=sc.get(B+f'/archive/sets/{sid}').json(); items=d['items']; fin_item=[i for i in items if i['title']=='Final approved report'][0]
chk('a WIWS evidence set lists the 12 required items', len(items)==12 and d['set']['completeness']==0)
sb.post(B+f'/archive/sets/{sid}/items/{fin_item["id"]}',json={'action':'link','record':'WODDI-WIWS-2027-RPT-0001'})
chk('staff link a record; only a head verifies', sb.post(B+f'/archive/sets/{sid}/items/{fin_item["id"]}',json={'action':'verify'}).status_code==403)
r=sc.post(B+f'/archive/sets/{sid}/items/{fin_item["id"]}',json={'action':'verify'}); chk('verified: completeness counts it', r.ok and r.json()['set']['completeness']==8, r.text)
na=[i for i in items if i['title']=='Video recordings'][0]
chk('not applicable needs a reason', sc.post(B+f'/archive/sets/{sid}/items/{na["id"]}',json={'action':'na'}).status_code==422)
r=sc.post(B+f'/archive/sets/{sid}/items/{na["id"]}',json={'action':'na','justification':'No video coverage was approved for this edition.'}); chk('a justified not-applicable item leaves the count', r.json()['set']['applicable']==11 and r.json()['set']['completeness']==9)
dash=sd.get(B+'/archive/dashboard').json(); chk('the dashboard shows verified completeness and overdue evidence', dash['requirements']['verified']==1 and any(s['id']==sid for s in dash['overdue']), dash['requirements'])
o=subprocess.run(['bash','-c','. /tmp/env.sh; php /home/claude/wa.php'],capture_output=True,text=True).stdout
chk('the owner is reminded of overdue evidence', f'archive_overdue_{sid}' in o and sql(f"select count(*) from notifications where user_id={chi} and title like 'Archive evidence overdue%'")=='1', o[:200])
# 10. administration
chk('an archive administrator cannot raise access', sf.post(B+'/archive/admin/access',json={'user_id':bola,'department':'programmes','is_management':True}).status_code==403)
chk('an archive administrator adds a subcollection', sf.post(B+'/archive/admin/subcollections',json={'collection':'05','name':'Outgoing letters'}).ok)
chk('a non-administrator cannot', sb.post(B+'/archive/admin/subcollections',json={'collection':'05','name':'X'}).status_code==403)
adm=sf.get(B+'/archive/admin').json(); chk('the audit trail records views and downloads', any(a['action']=='opened_file' for a in adm['audit']) and any(a['action']=='approved' for a in adm['audit']))
# 11. capture from WDOS: minutes
r=hq.post(B+'/meetings',json={'title':'Management meeting','mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['hq_team:ALL'],'starts_at':'2026-12-01T09:00:00Z','ends_at':'2026-12-01T10:00:00Z'}); mid=r.json()['id']
hq.post(B+f'/meetings/{mid}/close',json={'minutes':'We approved the 2027 expansion plan.'})
cap=sql(f"select concat(collection_code,' ',record_type,' ',status,' ',source_type) from archive_records where source_type='meeting' and source_id='{mid}'")
chk('closing a meeting with minutes files an approved Minutes record in 04', cap=='04 MIN approved meeting', cap)
chk('it is captured once', sql(f"select count(*) from archive_records where source_type='meeting' and source_id='{mid}'")=='1')
# 12. revocation
acc(bola,revoke=True); chk('revoked access closes the archive at once', sb.get(B+'/archive/records').status_code==403)
r=hq.post(B+f'/hq/staff/{chi}/delete',json={'confirm':True,'reason':'Left WODDI'}); chk('deleting a staff login ends her archive access', sql(f"select revoked_at is not null from archive_access where user_id={chi}")=='1', r.text)
print('FAILURES',bad)
