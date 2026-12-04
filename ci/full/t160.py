# v109.87: the agenda keeps its layout (headings, tables, bold) and the host can edit it in WDOS. Made-up data.
import requests, subprocess, datetime, base64, io, zipfile
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
def wa(): return subprocess.run(['bash','-c','. /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099; php /home/claude/wa.php'],capture_output=True,text=True).stdout
ld=S('leader@test.local','leader-pass-1')
W='xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
def p(t,style=None,bold=False): return '<w:p>'+(f'<w:pPr><w:pStyle w:val="{style}"/></w:pPr>' if style else '')+'<w:r>'+('<w:rPr><w:b/></w:rPr>' if bold else '')+f'<w:t xml:space="preserve">{t}</w:t></w:r></w:p>'
def tc(t,b=False): return '<w:tc>'+p(t,bold=b)+'</w:tc>'
def tbl(rows,hb=False): return '<w:tbl>'+''.join('<w:tr>'+''.join(tc(c, hb and i==0) for c in r)+'</w:tr>' for i,r in enumerate(rows))+'</w:tbl>'
body=p('Women Forum','Title')+p('End-of-Year Meeting','Heading1')+tbl([['Date','Monday, 7 December 2026'],['Time','7:00 PM WAT'],['Venue','Zoom / 90 minutes']])+p('Meeting agenda','Heading2')+tbl([['S/N','Agenda item','Duration'],['1','Opening prayer and welcome','5 mins'],['2','Founder opening remarks','10 mins']],True)+p('Please be on time.')
b=io.BytesIO(); z=zipfile.ZipFile(b,'w'); z.writestr('word/document.xml',f'<?xml version="1.0"?><w:document {W}><w:body>{body}</w:body></w:document>'); z.close()
f=hq.post(B+'/files',json={'name':'Forum_Agenda.docx','data':'data:application/vnd.openxmlformats-officedocument.wordprocessingml.document;base64,'+base64.b64encode(b.getvalue()).decode()}).json()['file']['id']
now=datetime.datetime.now(datetime.UTC).replace(tzinfo=None); T=lambda d:(now+datetime.timedelta(days=d)).strftime('%Y-%m-%dT%H:%M:%SZ')
mid=hq.post(B+'/meetings',json={'mode':'virtual','location':'https://meet.google.com/abc-defg-hij','audiences':['leaders:WGMN'],'title':'Layout forum','starts_at':T(4),'ends_at':T(4.05),'agenda_files':[f]}).json()['id']
for _ in range(3): wa()
en=ld.get(B+f'/meetings/{mid}/agenda',params={'lang':'en'}).json()['agenda']['text']
chk('the title and headings keep their place', en.startswith('# Women Forum') and '## End-of-Year Meeting' in en and '### Meeting agenda' in en, en[:300])
chk('a two-column details table reads as "Label: value" lines', '**Date:** Monday, 7 December 2026' in en and '**Time:** 7:00 PM WAT' in en, en[:500])
chk('the agenda table stays a table, one row per item', '| S/N | Agenda item | Duration |' in en and '| 1 | Opening prayer and welcome | 5 mins |' in en and '| --- | --- | --- |' in en, en)
chk('one agenda file: no file name heading in front', 'Forum_Agenda' not in en and 'Forum Agenda' not in en)
r=ld.get(B+f'/meetings/{mid}/agenda/edit'); chk('a leader who is not the host cannot edit the agenda', r.status_code==403)
d=hq.get(B+f'/meetings/{mid}/agenda/edit').json(); chk('the host starts editing from the agenda as read', d['md']==en and not d['edited'])
new=en.replace('5 mins','10 mins')+'\n\n- Bring your 2026 report'
r=hq.post(B+f'/meetings/{mid}/agenda/edit',json={'md':new}); chk('the host saves an edited agenda', r.ok and r.json()['edited'], r.text[:200])
chk('leaders read the edited agenda', ld.get(B+f'/meetings/{mid}/agenda',params={'lang':'en'}).json()['agenda']['text']==new)
for _ in range(3): wa()
fr=ld.get(B+f'/meetings/{mid}/agenda',params={'lang':'fr'}).json()['agenda']
chk('the edited agenda is translated', fr['translated'] and 'Bring your 2026 report' in fr['text'])
r=hq.post(B+f'/meetings/{mid}/agenda/edit',json={'md':''}); chk('the host can go back to the agenda from the file', r.ok and not r.json()['edited'] and ld.get(B+f'/meetings/{mid}/agenda',params={'lang':'en'}).json()['agenda']['text']==en)
r=hq.post(B+f'/meetings/{mid}/agenda/edit',json={'md':'x'*13000}); chk('a very long agenda is refused', r.status_code==422)
print('FAILURES', bad)
