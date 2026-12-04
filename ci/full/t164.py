# v109.105: HQ Leadership Intelligence Report (PDF + Excel) and the rebuilt Dashboard access export.
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
import io, subprocess, requests, openpyxl
ok = True
def chk(c, m):
    global ok; print(('PASS ' if c else 'FAIL ') + m); ok = ok and bool(c)
for net in ['', 'WGMN', 'WNNN']:
    f = hq.get(B + '/hq/report/intelligence/figures?network=' + net).json(); T = f['total']
    a = hq.get(B + '/hq/access?network=' + net).json()['counts']; o = hq.get(B + '/hq/oversight?network=' + net).json()
    tag = net or 'both'
    chk(T['leaders'] == a['total'] == o['total'], f'{tag}: leaders match Dashboard access and Leader compliance ({T["leaders"]})')
    chk(T['signed'] == a['signed'] and T['never'] == a['never'], f'{tag}: signed in / never match Dashboard access')
    chk(T['report_in'] == o['counts']['reports_in'] and T['report_overdue'] == o['counts']['report_overdue'], f'{tag}: reports in / overdue match Leader compliance')
    chk(T['below_50'] == o['counts']['below_50'] and T['leaders_with_overdue_tasks'] == o['counts']['tasks_overdue'], f'{tag}: below 50 and overdue-task leaders match')
    chk((o['average'] or 0) == T['avg_score'], f'{tag}: average score matches ({T["avg_score"]})')
    chk(all(c[1] for c in f['checks']), f'{tag}: every internal check passed')
    chk(sum(c['leaders'] for c in f['countries']) == T['leaders'], f'{tag}: countries add up')
fn = hq.get(B + '/hq/report/intelligence/figures?country=NG').json()
chk(fn['scope']['country'] == 'Nigeria' and all(c['code'] == 'NG' for c in fn['countries']), 'country filter keeps one country')
r = hq.get(B + '/hq/report/intelligence?format=pdf'); chk(r.status_code == 200 and r.content[:5] == b'%PDF-', 'PDF downloads')
open('/tmp/t164.pdf', 'wb').write(r.content); txt = subprocess.run(['pdftotext', '-layout', '/tmp/t164.pdf', '-'], capture_output=True, text=True).stdout
f = hq.get(B + '/hq/report/intelligence/figures').json()
for k in ['Executive summary', 'Every country at a glance', 'Monthly reports', 'Compliance', 'Leaderboard', 'Every serving leader', 'How these figures were checked', 'WGMN, WODDI Good Mother Network', 'WNNN, WODDI Nurture Next-Gen Network']: chk(k in txt, 'PDF has section: ' + k)
chk('DID NOT MATCH' not in txt, 'PDF shows no failed check')
chk(f"WODDI has {f['total']['leaders']} serving volunteer leaders" in txt.replace('\n', ' ').replace('  ', ' ') or str(f['total']['leaders']) in txt, 'PDF carries the leader total')
r = hq.get(B + '/hq/report/intelligence?format=xlsx'); chk(r.status_code == 200 and r.content[:2] == b'PK', 'Excel downloads')
wb = openpyxl.load_workbook(io.BytesIO(r.content)); chk(len(wb.sheetnames) == 12, 'workbook has 12 sheets: ' + ', '.join(wb.sheetnames))
chk(wb['Every leader'].max_row - 1 == f['total']['leaders'], 'Every leader sheet has every leader')
chk(wb['Never signed in'].max_row - 1 == f['total']['never'], 'Never signed in sheet matches')
chk(len(wb['Countries']._charts) == 2, 'Countries sheet has two charts')
chk(requests.get(B + '/hq/report/intelligence?format=pdf').status_code in (401, 403), 'not signed in: refused')
r = hq.get(B + '/hq/access/export?format=pdf'); chk(r.status_code == 200 and r.content[:5] == b'%PDF-', 'Dashboard access PDF downloads')
open('/tmp/t164a.pdf', 'wb').write(r.content); at = subprocess.run(['pdftotext', '-layout', '/tmp/t164a.pdf', '-'], capture_output=True, text=True).stdout
chk('By country' in at and 'Signed in to their dashboard' in at and 'Never signed in' in at, 'Dashboard access PDF is grouped and sectioned')
v = subprocess.run(['php', '-r', 'require "/home/claude/wdos-php/lib/hqreport_fns.php"; echo hr_verify("There are 16 leaders. There are 99 leaders. 13 signed in.", ["16"=>true,"13"=>true]);'], capture_output=True, text=True).stdout
chk(v == 'There are 16 leaders. 13 signed in.', 'a sentence with a number not in the figures is removed: ' + repr(v))
j = subprocess.run(['php', '-r', 'require "/home/claude/wdos-php/lib/hqreport_fns.php"; echo json_encode(hr_json("Here: {\\"executive\\": \\"One.\\nTwo.\\"} end"));'], capture_output=True, text=True).stdout
chk(j == '{"executive":"One.\\nTwo."}', 'an AI answer with a raw line break inside a string is still read: ' + j)
print('ALL PASS' if ok else 'SOME FAILED')
