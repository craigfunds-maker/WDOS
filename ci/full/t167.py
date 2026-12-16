# v109.112: each network's countries kept apart (the Founder, 16 Dec 2026). WGMN countries, WNNN countries and the countries with both
# networks come from the same seats as the WODDI total, and both + WGMN only + WNNN only + Envoy only always equals the total. Synthetic data.
import requests, subprocess, io
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
hq=login('hq@test.local','hq-password-1')

def truth():
    rows=sql("""select o.country_code, s.network from seats s join users u on u.id=s.user_id join positions p on p.code=s.position_code join org_units o on o.id=s.org_unit_id
      where s.ends_at is null and u.status='active' and s.dashboard_hidden=0 and o.country_code<>'' group by o.country_code, s.network""").splitlines()
    by={}
    for r in rows:
        cc,net=r.split('\t'); by.setdefault(cc,set()).add(net)
    env=set(x for x in sql("select distinct coalesce(e.country_code,u.country_code) from users u left join envoys e on e.user_id=u.id where u.role='envoy' and u.status='active' and coalesce(e.country_code,u.country_code)<>''").splitlines() if x)
    w=sum(1 for v in by.values() if 'WGMN' in v); n=sum(1 for v in by.values() if 'WNNN' in v); b=sum(1 for v in by.values() if v>={'WGMN','WNNN'})
    total=len(set(by)|env)
    return w,n,b,total

w,n,b,total=truth()
chk('the test data has both networks and countries with both', w>0 and n>0 and b>0, (w,n,b,total))
g=hq.get(B+'/hq/leaders-glance').json(); P=g['presence']
chk('dashboard: WGMN countries from the seats', P['WGMN']==w, (P['WGMN'],w))
chk('dashboard: WNNN countries from the seats', P['WNNN']==n, (P['WNNN'],n))
chk('dashboard: countries with both networks', P['both']==b, (P['both'],b))
chk('dashboard: the total is unchanged', P['total']==total, (P['total'],total))
chk('dashboard: both + WGMN only + WNNN only + Envoy only = total', P['both']+P['WGMN_only']+P['WNNN_only']+P['envoys_only_n']==P['total'])
chk('dashboard: each network = its only countries + both', P['WGMN']==P['WGMN_only']+P['both'] and P['WNNN']==P['WNNN_only']+P['both'])
chk('dashboard: network table uses the same counts', g['networks']['WGMN']['countries']==w and g['networks']['WNNN']['countries']==n)
chk('dashboard: every country in exactly one group', sorted(sum(P['groups'].values(),[]))==sorted(c['code'] for c in P['list']))

f=hq.get(B+'/hq/report/intelligence/figures').json(); W=f['world']
chk('report: WGMN and WNNN countries', W['countries_wgmn']==w and W['countries_wnnn']==n and W['countries_with_both_networks']==b, W)
chk('report: total still the countries we are in', W['countries_we_are_in']==total)
chk('report: each network section counts its countries', f['by_network']['WGMN']['countries']==w and f['by_network']['WNNN']['countries']==n)
chk('report: the new checks pass', all(ok for name,ok in f['checks']), [c for c in f['checks'] if not c[1]])
chk('report: the country lists name each group', len(W['country_groups']['both'])==b)
fw=hq.get(B+'/hq/report/intelligence/figures?network=WGMN').json()
chk('report for WGMN only: its countries', fw['by_network']['WGMN']['countries']==w and 'WNNN' not in fw['by_network'])
r=hq.get(B+'/hq/report/intelligence?format=pdf'); chk('PDF downloads', r.status_code==200 and r.content[:5]==b'%PDF-')
txt=subprocess.run(['pdftotext','-layout','-','-'],input=r.content,capture_output=True).stdout.decode('utf-8','replace')
chk('PDF shows WGMN countries and WNNN countries', 'WGMN countries' in txt and 'WNNN countries' in txt and 'Countries by network' in txt, txt[:800])
chk('PDF explains the overlap', f'WGMN is in {w} countries and WNNN in {n}' in txt.replace('\n',' ').replace('  ',' '))
r=hq.get(B+'/hq/report/intelligence?format=xlsx'); chk('Excel downloads', r.status_code==200 and r.content[:2]==b'PK')

# the executive summary written by WDOS itself (when the AI is off) gives the networks apart
s=hq.post(B+'/hq/ai/executive',json={}).json()
S=s.get('figures',{}).get('structure',{})
chk('AI material: each network apart', S.get('countries_wgmn')==w and S.get('countries_wnnn')==n, S)
text=s.get('summary','')
chk('the summary gives the networks apart', (f'WGMN is in {w} countries' in text) if s.get('source')!='ai' else ('WGMN' in text and 'WNNN' in text), text[:500])

# a leader moved to a new country in the other network changes the right figure only
cc=sql("select o.country_code from seats s join org_units o on o.id=s.org_unit_id where s.ends_at is null and s.network='WGMN' and o.country_code not in (select o2.country_code from seats s2 join org_units o2 on o2.id=s2.org_unit_id where s2.ends_at is null and s2.network='WNNN') limit 1")
sid=sql(f"select s.id from seats s join users u on u.id=s.user_id join org_units o on o.id=s.org_unit_id where s.ends_at is null and s.network='WNNN' and u.status='active' and s.dashboard_hidden=0 limit 1")
if cc and sid:
    unit=sql(f"select id from org_units where level='country' and country_code='{cc}' limit 1"); old=sql(f"select org_unit_id from seats where id={sid}")
    sql(f"update seats set org_unit_id={unit} where id={sid}")
    w2,n2,b2,t2=truth(); P2=hq.get(B+'/hq/leaders-glance').json()['presence']
    chk('moving a WNNN leader updates WNNN and both, from the data', P2['WNNN']==n2 and P2['both']==b2 and P2['WGMN']==w2 and P2['total']==t2, (P2['WNNN'],n2,P2['both'],b2))
    sql(f"update seats set org_unit_id={old} where id={sid}")
print('FAILURES',bad)
