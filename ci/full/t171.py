# v109.120 (Azeez, 17 Dec 2026): easy onboarding, the Leaders Document Repository with HQ tracking and reminders, HQ search,
# the staff activity log, personal notifications with quiet hours, and the archive folder for files sent to leaders. Synthetic data.
import requests, subprocess, io, zipfile, base64, time, datetime
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
hq=login('hq@test.local','hq-password-1')

def zipf(kind):
    b=io.BytesIO(); z=zipfile.ZipFile(b,'w')
    if kind=='docx':
        W='xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
        z.writestr('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>')
        z.writestr('word/document.xml',f'<?xml version="1.0"?><w:document {W}><w:body><w:p><w:r><w:t>Chapter meeting plan: welcome new members, share the programme calendar.</w:t></w:r></w:p></w:body></w:document>')
    else:
        z.writestr('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>'); z.writestr('ppt/presentation.xml','<p:presentation xmlns:p="x"/>')
    z.close(); return b.getvalue()
PDF=b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n'
MP4=b'\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom'+b'\x00'*400
MP3=b'ID3\x03\x00\x00\x00\x00\x00\x00'+b'\xff\xfb\x90\x00'*200

pw=sql("select password_hash from users where email='leader@test.local'")
def leader(net, n): return sql(f"select u.id from users u join seats s on s.user_id=u.id and s.ends_at is null where u.status='active' and u.network='{net}' and u.email<>'leader@test.local' group by u.id order by u.id limit 1 offset {n}")
ids={}
for key,net,n,lang in [('a','WGMN',0,'en'),('b','WGMN',1,'fr'),('c','WNNN',0,'en')]:
    i=leader(net,n); ids[key]=i; sql(f"update users set email='{key}@wdos-ci.org', password_hash='{pw}', lang='{lang}', status='active', paused_at=NULL, first_name='Lead{key.upper()}', tz='Africa/Lagos' where id={i}")
S={k:login(f'{k}@wdos-ci.org','leader-pass-1') for k in ids}

# ---- migration
chk('migration 069 ran', sql("select count(*) from migrations where name='069_repository_audit_search.sql'")=='1')

# ---- easy onboarding
L=S['a']; d=L.get(B+'/onboarding').json()
chk('onboarding greets her by name and shows her reporting line', d['first_name']=='LeadA' and isinstance(d['reports_to'],list), {k:d.get(k) for k in ['first_name','reports_to','seat']})
steps=[s for s in d['steps'] if not s['done_at']]
for s in steps:
    if s['mode']=='declare':
        r=L.post(B+f"/onboarding/{s['code']}",json={'seconds':0,'note':''}); chk('the declaration still needs a yes or no', r.status_code==422, r.text)
        r=L.post(B+f"/onboarding/{s['code']}",json={'seconds':0,'note':'none'})
    else: r=L.post(B+f"/onboarding/{s['code']}",json={'seconds':0})
    if not r.ok: break
chk('every step finishes at once: no timers, no forced scrolling', r.ok and all(x['done_at'] for x in L.get(B+'/onboarding').json()['steps']), r.text)

# ---- files sent to leaders
up=lambda name,data: hq.post(B+'/hq/announcements/files',json={'file_name':name,'data':base64.b64encode(data).decode()}).json()['file']
f=[up('Chapter plan.docx',zipf('docx')), up('Guide.pdf',PDF), up('Welcome.mp4',MP4), up('Anthem.mp3',MP3), up('Briefing.pptx',zipf('pptx'))]
chk('PDF, Word, PowerPoint, MP4 and MP3 are all accepted', [x['mime'] for x in f]==['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/pdf','video/mp4','audio/mpeg','application/vnd.openxmlformats-officedocument.presentationml.presentation'], [x['mime'] for x in f])
r=hq.post(B+'/hq/announcements',json={'title':'December pack','body':'Dear Leaders, here is your December pack.','network':'WGMN','role':'leaders','files':[{'id':x['id'],'lang':''} for x in f]})
chk('HQ sends the message with five files', r.ok, r.text); aid=r.json()['id']
time.sleep(1)
rep=S['a'].get(B+'/repository').json()
chk('the leader sees all five in her repository, newest first, none opened', len([i for i in rep['items'] if i['ann_id']==aid])==5 and rep['not_opened']>=5, rep.get('not_opened'))
kinds={i['name']:i['kind'] for i in rep['items'] if i['ann_id']==aid}
chk('each keeps its original form', kinds=={'Chapter plan.docx':'word','Guide.pdf':'pdf','Welcome.mp4':'video','Anthem.mp3':'audio','Briefing.pptx':'slides'}, kinds)
chk('the other network does not receive them', not [i for i in S['c'].get(B+'/repository').json()['items'] if i['ann_id']==aid])
vid=[i for i in rep['items'] if i['ann_id']==aid and i['kind']=='video'][0]
r=S['a'].get(B+vid['url'].replace('/api',''),headers={'Range':'bytes=0-99'})
chk('the video plays (byte ranges for phones)', r.status_code==206 and r.headers.get('Content-Type')=='video/mp4', (r.status_code, r.headers.get('Content-Type')))
r=S['a'].get(B+[i for i in rep['items'] if i['ann_id']==aid and i['kind']=='slides'][0]['download'].replace('/api',''))
chk('the PowerPoint downloads as the original file', r.ok and r.content[:2]==b'PK' and 'attachment' in r.headers.get('Content-Disposition',''), r.headers.get('Content-Disposition'))
rep=S['a'].get(B+'/repository').json(); op={i['name']:bool(i['opened_at']) for i in rep['items'] if i['ann_id']==aid}
chk('opening is recorded for her', op['Welcome.mp4'] and op['Briefing.pptx'] and not op['Guide.pdf'], op)
chk('another leader cannot open a file not sent to her', S['c'].get(B+vid['url'].replace('/api','')).status_code==404)

hl=hq.get(B+'/hq/leader-docs').json(); mp4=[i for i in hl['items'] if i['ann_id']==aid and i['kind']=='video'][0]
chk('HQ sees when, who sent it, how many it went to and who opened it', mp4['sender'] and mp4['sent_at'] and mp4['sent_to']>=2 and mp4['opened']==1, mp4)
pp=hq.get(B+f"/hq/leader-docs/{aid}/{mp4['file_id']}").json()['people']
chk('HQ sees person by person', any(p['id']==int(ids['a']) and p['opened_at'] for p in pp) and any(p['id']==int(ids['b']) and not p['opened_at'] for p in pp), [(p['name'],p['opened_at']) for p in pp][:4])
r=hq.get(B+f"/hq/leader-docs/{aid}/{mp4['file_id']}/people.csv"); chk('and as a spreadsheet', r.ok and 'Read to the end' in r.text)
chk('a leader cannot see HQ tracking', S['a'].get(B+'/hq/leader-docs').status_code==403)
pdf=[i for i in hl['items'] if i['ann_id']==aid and i['kind']=='pdf'][0]
r=hq.post(B+f"/hq/leader-docs/{aid}/{pdf['file_id']}/why",json={'why':'This guide shows you how to welcome new members in your first month.','summary':'- Welcome\n- Calendar'})
chk('HQ writes why it matters', r.ok and hq.get(B+'/hq/leader-docs').json()['items'][0] is not None)
mine=[i for i in S['a'].get(B+'/repository').json()['items'] if i['ann_id']==aid and i['kind']=='pdf'][0]
chk('the leader sees why it matters and the summary', mine['why'].startswith('This guide') and 'Welcome' in mine['summary'], mine)
r=hq.post(B+f"/hq/leader-docs/{aid}/{f[0]['id']}/why",json={'ai':True}); chk('the AI drafts why it matters, marked as the AI\'s', r.ok and r.json()['why_by']=='ai' and r.json()['why'], r.text)
r=S['a'].post(B+f"/repository/{aid}/{f[0]['id']}/ask",json={'question':'What should I do first?'}); chk('a leader can ask the AI about a file', r.ok and r.json()['answer'], r.text)

# reminders: HQ reminds now; personal, in her language, once per gap
before=int(sql(f"select count(*) from notifications where user_id={ids['b']}"))
r=hq.post(B+f"/hq/leader-docs/{aid}/{pdf['file_id']}/remind",json={}); chk('HQ reminds those who have not opened it', r.ok and r.json()['reminded']>=2, r.text)
n=sql(f"select title from notifications where user_id={ids['b']} order by id desc limit 1")
chk('the French leader is reminded in French, by name', n.startswith('LeadB, merci d’ouvrir'), n)
na=sql(f"select concat(title,'|',body) from notifications where user_id={ids['a']} order by id desc limit 1")
chk('the English reminder names the file and why it matters', na.startswith('LeadA, please open “Guide”') and 'welcome new members' in na, na)
r=hq.post(B+f"/hq/leader-docs/{aid}/{pdf['file_id']}/remind",json={}); chk('a second press reminds nobody again so soon', r.json()['reminded']==0, r.text)
chk('HQ sees the reminders', [i for i in hq.get(B+'/hq/leader-docs').json()['items'] if i['ann_id']==aid and i['kind']=='pdf'][0]['reminders']>=2)
# the hourly run: only after the waiting days, in her daytime, never twice in the gap
sql(f"update announcements set sent_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3 DAY) where id={aid}"); sql("delete from leader_doc_nudges"); sql("delete from app_settings where k='ld_nudge_last'")
hour=datetime.datetime.now(__import__('zoneinfo').ZoneInfo('Africa/Lagos')).hour; day=9<=hour<=18
sql(f"update users set tz='Africa/Lagos' where id in ({ids['a']},{ids['b']})")
o=subprocess.run(['bash','-c',". /tmp/env.sh; export ADMIN_KEY; php /home/claude/wdos-php/lib/cron_cli.php"],capture_output=True,text=True)
got=int(sql(f"select count(*) from leader_doc_nudges where user_id={ids['a']}"))
chk('the hourly run reminds her only in her daytime', (got>0)==day, (hour, got, o.stdout[-200:], o.stderr[-300:]))

# ---- archive folder
sql("update docs_items set section='uploads' where section='sent'")
hq.get(B+'/hq/documents/tree')
chk('files sent to leaders are filed in their own archive folder', int(sql("select count(*) from docs_items where section='sent'"))>=5, sql("select section, count(*) from docs_items group by section"))

# ---- search
r=hq.get(B+'/hq/search?q=LeadA').json(); chk('search finds people', any(g['key']=='people' and any('LeadA' in i['title'] for i in g['items']) for g in r['groups']), r)
r=hq.get(B+'/hq/search?q=December pack').json(); chk('search finds messages', any(g['key']=='messages' for g in r['groups']), r)
r=hq.get(B+'/hq/search?q=Guide').json(); chk('search finds documents', any(g['key']=='documents' for g in r['groups']), [g['key'] for g in r['groups']])
r=hq.get(B+'/hq/search?q=tasks').json(); chk('search finds pages of WDOS', any(g['key']=='pages' for g in r['groups']), [g['key'] for g in r['groups']])
chk('a leader cannot use HQ search', S['a'].get(B+'/hq/search?q=Lead').status_code==403)

# ---- staff activity log
hqid=sql("select id from users where email='hq@test.local'")
chk('every HQ change is written down', int(sql(f"select count(*) from staff_audit where actor_id={hqid} and path like '/hq/leader-docs/%/remind'"))>=1)
chk('a leader\'s actions are not in the staff log', sql(f"select count(*) from staff_audit where actor_id={ids['a']}")=='0')
a=hq.get(B+'/hq/staff/activity').json(); chk('HQ reads the log: who, what, when', a['items'] and any('Documents sent to leaders' in i['what'] for i in a['items']), a['items'][:3])
r=hq.get(B+'/hq/staff/activity.csv'); chk('and downloads it', r.ok and 'Staff member' in r.text)
chk('a leader cannot read the staff log', S['a'].get(B+'/hq/staff/activity').status_code==403)

# ---- personal notifications: by name, no repeats, quiet at night
sql(f"delete from notifications where user_id={ids['a']}")
for _ in range(2): hq.post(B+'/tasks',json={'title':'Visit two chapters','details':'x','assignees':[int(ids['a'])],'due_on':'2027-01-10'})
rows=sql(f"select title from notifications where user_id={ids['a']} and kind='task'").splitlines()
chk('a notice calls her by name', rows and rows[0]=='LeadA, new task: Visit two chapters', rows)
chk('the same notice twice within minutes arrives once', len(rows)==1, rows)
hqn=sql(f"select title from notifications where user_id={hqid} order by id desc limit 1")
chk('HQ notices are not prefixed with a name', not hqn.startswith('HQ,'), hqn)
if sql(f"select count(*) from push_subscriptions where user_id={ids['b']}")=='0':
    sql(f"insert into push_subscriptions (user_id,endpoint_hash,endpoint,p256dh,auth,created_at) values ({ids['b']},sha2('ci{ids['b']}',256),'https://push.example.invalid/{ids['b']}','p','a',now())")
from zoneinfo import ZoneInfo
ZS=['Pacific/Kiritimati','Pacific/Auckland','Asia/Tokyo','Asia/Kolkata','Europe/London','America/New_York','America/Los_Angeles','Pacific/Honolulu','Pacific/Pago_Pago']
hr=lambda z: datetime.datetime.now(ZoneInfo(z)).hour
night=[z for z in ZS if not (7<=hr(z)<21)]; day=[z for z in ZS if 8<=hr(z)<20]
def push_after(tz, title):
    sql(f"update users set tz='{tz}' where id={ids['b']}"); hq.post(B+'/tasks',json={'title':title,'details':'x','assignees':[int(ids['b'])]})
    return sql(f"select coalesce(send_after,'NONE') from push_outbox o join push_subscriptions s on s.id=o.subscription_id where s.user_id={ids['b']} order by o.id desc limit 1")
if night: chk('a notice that can wait does not ring her phone at night', push_after(night[0],'Night task')!='NONE', night[0])
if day: chk('in her daytime it goes at once', push_after(day[0],'Day task')=='NONE', day[0])
print('FAILURES', bad)
