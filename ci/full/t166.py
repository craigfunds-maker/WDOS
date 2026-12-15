# v109.111: messages to the networks carry files that leaders read inside WDOS, each leader gets the language copy that suits her
# (her WDOS language and her country's), the other network never receives it, and HQ sees who saw, opened and finished it. Synthetic data.
import requests, subprocess, io, zipfile, base64, re
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
hq=login('hq@test.local','hq-password-1')

def docx(title, lines):
    W='xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
    ps=f'<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>{title}</w:t></w:r></w:p>'
    ps+=''.join(f'<w:p><w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">{l} </w:t></w:r><w:r><w:t>&amp; more</w:t></w:r></w:p>' for l in lines)
    ps+='<w:tbl><w:tr><w:trPr><w:tblHeader/></w:trPr><w:tc><w:p><w:r><w:t>Item</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Owner</w:t></w:r></w:p></w:tc></w:tr><w:tr><w:tc><w:p><w:r><w:t>Plan</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>&lt;script&gt;x&lt;/script&gt;</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'
    b=io.BytesIO(); z=zipfile.ZipFile(b,'w',zipfile.ZIP_DEFLATED)
    z.writestr('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>')
    z.writestr('word/document.xml',f'<?xml version="1.0"?><w:document {W}><w:body>{ps}</w:body></w:document>')
    z.writestr('word/styles.xml',f'<?xml version="1.0"?><w:styles {W}><w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/></w:style></w:styles>')
    z.close(); return b.getvalue()

# four WGMN leaders and one WNNN leader, with known languages and countries
pw=sql("select password_hash from users where email='leader@test.local'")
def leader(net, n):
    return sql(f"select u.id from users u join seats s on s.user_id=u.id and s.ends_at is null where u.status='active' and u.network='{net}' and u.email<>'leader@test.local' group by u.id order by u.id limit 1 offset {n}")
ids={}
for key,net,n,lang,cc in [('ng_en','WGMN',0,'en','NG'),('sn_en','WGMN',1,'en','SN'),('ng_fr','WGMN',2,'fr','NG'),('cm_fr','WGMN',3,'fr','CM'),('wnnn','WNNN',0,'en','NG')]:
    i=leader(net,n); chk(f'a {net} leader to test with ({key})', i!='', key); ids[key]=i
    sql(f"update users set email='{key}@wdos-ci.org', password_hash='{pw}', lang='{lang}', country_code='{cc}', status='active' where id={i}")
S={k:login(f'{k}@wdos-ci.org','leader-pass-1') for k in ids}

# HQ uploads the English and French copies; a leader cannot upload
up=lambda name,data: hq.post(B+'/hq/announcements/files',json={'file_name':name,'data':base64.b64encode(data).decode()})
r1=up('Minutes EN.docx',docx('Synthetic minutes',['Attendance','Decisions'])); r2=up('Minutes (FR).docx',docx('Procès-verbal synthétique',['Présences']))
chk('HQ uploads a Word document', r1.ok and r2.ok, r1.text+r2.text)
f1=r1.json()['file']; f2=r2.json()['file']
chk('a leader cannot upload message files', S['ng_en'].post(B+'/hq/announcements/files',json={'file_name':'x.docx','data':base64.b64encode(b'x').decode()}).status_code in (401,403))
chk('a file that is not allowed is refused', up('x.exe',b'MZ\x90\x00'*50).status_code==422)

before=int(sql("select count(*) from mail_outbox"))
r=hq.post(B+'/hq/announcements',json={'title':'Minutes of the meeting','body':'Dear Leaders, please find the minutes attached.','network':'WGMN','role':'leaders','by_email':True,
  'texts':{'fr':{'title':'Procès-verbal de la réunion','body':'Chères responsables, veuillez trouver ci-joint le procès-verbal.'}},'files':[{'id':f1['id'],'lang':'en'},{'id':f2['id'],'lang':'fr'}]})
chk('HQ sends a message with two language copies', r.ok, r.text); aid=r.json()['id']
wg=int(sql("select count(distinct u.id) from users u join seats s on s.user_id=u.id and s.ends_at is null where u.status='active' and u.network='WGMN'"))
chk('the list of who it went to is kept: every WGMN leader, nobody else', int(sql(f"select count(*) from announcement_recipients where announcement_id={aid}"))==wg==r.json()['recipients'], (wg, r.json()['recipients']))
chk('no WNNN leader is on it', sql(f"select count(*) from announcement_recipients r join users u on u.id=r.user_id where r.announcement_id={aid} and u.network<>'WGMN'")=='0')
langs={k:sql(f"select langs from announcement_recipients where announcement_id={aid} and user_id={ids[k]}") for k in ids}
chk('Nigerian leader using English: English copy only', langs['ng_en']=='en', langs)
chk('Senegalese leader using English: both copies', langs['sn_en']=='en,fr', langs)
chk('Nigerian leader using French: both copies', langs['ng_fr']=='en,fr', langs)
chk('Cameroonian leader using French: both copies (bilingual country)', langs['cm_fr']=='en,fr', langs)
chk('the WNNN leader received nothing', langs['wnnn']=='', langs)
chk('in-app notification in her language', sql(f"select title from notifications where user_id={ids['cm_fr']} and kind='announcement' order by id desc limit 1")=='Procès-verbal de la réunion')
chk('English leaders get the English title', sql(f"select title from notifications where user_id={ids['ng_en']} and kind='announcement' order by id desc limit 1")=='Minutes of the meeting')
chk('emails are queued', int(sql("select count(*) from mail_outbox"))>before)
chk('the French email is in French', sql(f"select count(*) from mail_outbox where to_email='cm_fr@wdos-ci.org' and subject like '%Procès-verbal%'")!='0')

def mine(k): return next((a for a in S[k].get(B+'/announcements').json()['items'] if a['id']==aid), None)
a=mine('ng_en'); chk('the leader sees the message with her file', a and [x['id'] for x in a['files']]==[f1['id']], a)
a=mine('sn_en'); chk('the Senegalese leader sees both files', a and sorted(x['id'] for x in a['files'])==sorted([f1['id'],f2['id']]), a)
a=mine('cm_fr'); chk('French version of the cover note', a and a['title']=='Procès-verbal de la réunion', a)
chk('the WNNN leader does not see it', mine('wnnn') is None)
chk('the WNNN leader cannot open the file', S['wnnn'].get(B+f'/announcements/{aid}/files/{f1["id"]}').status_code==404)
chk('the English-only leader cannot open the French copy', S['ng_en'].get(B+f'/announcements/{aid}/files/{f2["id"]}').status_code==404)
chk('nor through the general file address', S['wnnn'].get(B+f'/files/{f1["id"]}').status_code==404)

S['ng_en'].post(B+'/announcements/seen',json={'ids':[aid]})
h=S['ng_en'].get(B+f'/announcements/{aid}/files/{f1["id"]}')
chk('the Word document opens inside WDOS as a page', h.ok and h.headers['Content-Type'].startswith('text/html') and '<h2>Synthetic minutes</h2>' in h.text and '<table>' in h.text, h.text[:300])
chk('bold, ampersand and table header kept', '<strong>Attendance </strong>' in h.text and '&amp; more' in h.text and '<th>Item</th>' in h.text, h.text[:600])
chk('text that looks like code is shown, never run', '<script>' not in h.text and '&lt;script&gt;' in h.text)
chk('the page may not run scripts', "default-src 'none'" in h.headers.get('Content-Security-Policy',''))
chk('the original file can be downloaded', S['ng_en'].get(B+f'/announcements/{aid}/files/{f1["id"]}?dl=1').content[:2]==b'PK')
S['ng_en'].post(B+f'/announcements/{aid}/files/{f1["id"]}/end',json={})
S['cm_fr'].get(B+f'/announcements/{aid}/files/{f2["id"]}')
d=hq.get(B+f'/hq/announcements/{aid}/reads').json()
s=d['summary']; chk('HQ tracker: counts', s['recipients']==wg and s['seen']==2 and s['opened']==2 and s['finished']==1, s)
p={x['id']:x for x in d['people']}
pe=p[int(ids['ng_en'])]; chk('HQ tracker: she saw it, opened and finished the English copy', pe['seen_at'] and pe['files'][0]['finished_at'] and pe['copies']==['en'], pe)
pc=p[int(ids['cm_fr'])]; chk('HQ tracker: she opened the French copy, not to the end, and has the English one unopened', any(f['lang']=='fr' and f['opened_at'] and not f['finished_at'] for f in pc['files']) and any(f['lang']=='en' and not f['opened_at'] for f in pc['files']), pc)
chk('a leader cannot see the tracker', S['ng_en'].get(B+f'/hq/announcements/{aid}/reads').status_code in (401,403))
csv=hq.get(B+f'/hq/announcements/{aid}/reads.csv'); chk('HQ downloads the list', csv.ok and 'Read a document to the end' in csv.text and 'Seen message' in csv.text)
lst=hq.get(B+'/hq/announcements').json()['items'][0]; chk('HQ list shows files and seen counts', lst['id']==aid and len(lst['files'])==2 and lst['seen']==2 and lst['opened']==2, {k:lst.get(k) for k in ['id','seen','opened']})
# a file cannot be reused on another message
r=hq.post(B+'/hq/announcements',json={'title':'Again','body':'Second message','network':'WNNN','role':'leaders','files':[{'id':f1['id'],'lang':''}]})
chk('the same file cannot go on a second message', r.status_code==422, r.text)
# a message to both networks with one file for everyone
r3=up('Photo.png',b'\x89PNG\r\n\x1a\n'+b'\x00'*200); fid=r3.json()['file']['id']
r=hq.post(B+'/hq/announcements',json={'title':'Both networks','body':'For everyone','network':'ALL','role':'leaders','files':[{'id':fid,'lang':''}]}); bid=r.json()['id']
chk('both networks receive a file for everyone', mine('wnnn') is None and any(x['id']==fid for x in next(a for a in S['wnnn'].get(B+'/announcements').json()['items'] if a['id']==bid)['files']))
chk('a picture opens inline', S['wnnn'].get(B+f'/announcements/{bid}/files/{fid}').headers['Content-Type']=='image/png')
# deleting removes the tracking and the link
hq.post(B+f'/hq/announcements/{bid}/delete',json={'confirm':True})
chk('deleting removes its recipients, reads and files', sql(f"select count(*) from announcement_recipients where announcement_id={bid}")=='0' and sql(f"select count(*) from doc_links where owner_type='announcement' and owner_id={bid} and removed_at is null")=='0')
chk('after deletion the file is closed to leaders', S['wnnn'].get(B+f'/files/{fid}').status_code==404)
print('FAILURES',bad)
