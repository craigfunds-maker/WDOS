# v109.63: the seat tracker. Every official place has two seats per network; filled as leaders are appointed. Synthetic people only.
import requests, csv, io
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
hq=login('hq@test.local','hq-password-1'); ld=login('leader@test.local','leader-pass-1')
def person(tag, cc):
    sql(f"insert into users (email,first_name,last_name,network,country_code,role,status,signup_method,created_at) values ('{tag}@example.org','Test','{tag}','WGMN','{cc}','member','active','email',utc_timestamp())")
    return int(sql(f"select id from users where email='{tag}@example.org'"))
def unit(name, level, cc, parent):
    sql(f"insert into org_units (parent_id,level,name,country_code,path) select {parent},'{level}','{name}','{cc}',concat(path,'x/') from org_units where id={parent}")
    return int(sql(f"select id from org_units where name='{name}' and country_code='{cc}' and level='{level}' order by id desc limit 1"))
def seat(uid, code, net, ou, lga='', comm='', hidden=0):
    sql(f"insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at,lga,community,dashboard_hidden) values ({uid},'{code}','{net}',{ou},'','appointed',utc_timestamp(),'{lga}','{comm}',{hidden})")
sql("update seats set ends_at=utc_timestamp() where ends_at is null")      # start from no serving seats
ng=int(sql("select id from org_units where level='country' and country_code='NG'")); kano=int(sql("select id from org_units where level='state_region' and name='Kano'")); lagos=int(sql("select id from org_units where level='state_region' and name='Lagos'"))
seat(person('ngcr','NG'),'country_rep','WGMN',ng)
seat(person('kano1','NG'),'state_coordinator','WGMN',kano)
seat(person('kano2','NG'),'state_coordinator','WGMN',kano)                 # a second holder of the same seat
seat(person('fagge','NG'),'district_coordinator','WGMN',kano,'Fagge')
seat(person('faggeb','NG'),'cluster_coordinator','WGMN',kano,'Fagge','Fagge B')
seat(person('lagosh','NG'),'state_coordinator','WGMN',lagos,'','',1)      # left out of the counts by HQ
seat(person('wnnnk','NG'),'state_coordinator','WNNN',kano)                # the other network
seat(person('kanosec','NG'),'state_secretary','WGMN',kano)                 # another role at the same place
tbc=unit('Region to be confirmed','state_region','NG',ng); seat(person('tbc','NG'),'assistant_state_coordinator','WGMN',tbc)
ug=int(sql("select id from org_units where level='country' and country_code='UG'")); cen=unit('Central Region','state_region','UG',ug)
seat(person('ugr','UG'),'state_coordinator','WGMN',cen); seat(person('ugk','UG'),'district_coordinator','WGMN',cen,'Kampala'); seat(person('ugc','UG'),'cluster_coordinator','WGMN',cen,'Kampala','Central Division')
gb=int(sql("select id from org_units where level='country' and country_code='GB'")); seat(person('gbcr','GB'),'country_rep','WGMN',gb); seat(person('gbl','GB'),'district_coordinator','WGMN',gb,'London')
d=hq.get(B+'/hq/seat-tracker',params={'network':'WGMN'}).json(); C={c['code']:c for c in d['countries']}
N=C['NG']['levels']
chk('Nigeria: 37 states, 774 LGAs and 8,809 wards, two seats each', (N['state_region']['places'],N['lga']['places'],N['community_cluster']['places'])==(37,774,8809) and N['community_cluster']['seats']==17618, N)
chk('country seat filled', N['country']['filled']==1 and N['country']['seats']==2)
chk('a seat with two holders counts once, the second holder is flagged', N['state_region']['filled']==1 and N['state_region']['extra']==1, N['state_region'])
chk('a seat HQ left out is not counted', not any('lagosh' in x['name'] for x in C['NG']['off_list']))
chk('the other network is not counted', d['network']=='WGMN' and N['state_region']['filled']==1)
chk('LGA and ward seats fill as leaders come', N['lga']['filled']==1 and N['community_cluster']['filled']==1, (N['lga'],N['community_cluster']))
chk('another role (a secretary) is shown, never lost', N['state_region']['other']==1)
chk('every counted holder is accounted for: filled + extra + other + not on the list', sum(v['filled']+v['extra']+v['other'] for c in d['countries'] for v in c['levels'].values())+d['off_list']==int(sql("select count(*) from seats s join users u on u.id=s.user_id where s.ends_at is null and u.status='active' and s.network='WGMN' and s.dashboard_hidden=0")))
chk('a place not on the official list is shown apart, not in the totals', len(C['NG']['off_list'])==1 and C['NG']['off_list'][0]['place']=='Region to be confirmed', C['NG']['off_list'])
U=C['UG']['levels']
chk('Uganda: 4 regions, districts under them, sub-counties as wards', U['state_region']['places']==4 and U['state_region']['filled']==1 and U['lga']['filled']==1 and U['community_cluster']['filled']==1, U)
chk('the diaspora counts country seats and city leaders as they come', C['GB']['africa'] is False and C['GB']['levels']['country']['filled']==1 and len(C['GB']['below'])==1)
chk('Africa totals leave the diaspora out', d['totals']['country']['places']==len([c for c in d['countries'] if c['africa']]) and d['diaspora']['country']['filled']==1)
w=hq.get(B+'/hq/seat-tracker',params={'network':'WNNN'}).json(); chk('WNNN has its own count', {c['code']:c for c in w['countries']}['NG']['levels']['state_region']['filled']==1)
# drill down
k=hq.get(B+'/hq/seat-tracker/place',params={'network':'WGMN','cc':'NG','state':'kano'}).json()
chk('a state opens with its own seats, spelt any way', k['place']['state']=='Kano' and [s['filled'] for s in k['slots']]==[True,False,True] and k['slots'][2]['title']=='State Secretary' and len(k['slots'][0]['holders'])==2)
f=[c for c in k['children'] if c['name']=='Fagge'][0]
chk('each LGA shows its seats and the wards filled below it', f['own']['filled']==1 and f['ward']['filled']==1 and f['ward']['places']==len(__import__('json').load(open('/home/claude/wdos-php/assets/geo/ng/kano/fagge.json'))), f)
chk('every LGA of Kano is listed', len(k['children'])==44)
fw=hq.get(B+'/hq/seat-tracker/place',params={'network':'WGMN','cc':'NG','state':'Kano','lga':'Fagge'}).json()
chk('an LGA opens on its wards, vacant and filled', any(c['name']=='Fagge B' and c['own']['filled']==1 for c in fw['children']) and any(c['own']['filled']==0 for c in fw['children']))
chk('a place not on the list is refused', hq.get(B+'/hq/seat-tracker/place',params={'network':'WGMN','cc':'NG','state':'Atlantis'}).status_code==404)
# export
r=hq.get(B+'/hq/seat-tracker/export',params={'network':'WGMN','cc':'NG'}); rows=list(csv.reader(io.StringIO(r.content.decode('utf-8-sig'))))
chk('the download lists every seat: 2 x (1 + 37 + 774 + 8,809), the extra holder and the off-list seat', len(rows)==1+19242+1+1+1, len(rows))
chk('filled seats carry the holder', sum(1 for x in rows if x[7]=='Filled')==6 and sum(1 for x in rows if x[7]=='Vacant')==19242-4, (sum(1 for x in rows if x[7]=='Filled'),))
# access
chk('a leader cannot open the tracker', ld.get(B+'/hq/seat-tracker').status_code in (401,403) and ld.get(B+'/hq/seat-tracker/export',params={'cc':'NG'}).status_code in (401,403))
print('FAILURES',bad)
