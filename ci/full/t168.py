# v109.115 (Azeez, 15 Dec 2026): a woman who joins through a serving volunteer leader's own link joins as a volunteer leader candidate
# (she chooses a seat below the leader's), never as a plain member; a member's link still brings members. Women filed as members before
# this build get the leadership invitation on their own dashboard. The referral activation (Day 1 to Day 3) is easy: no pass mark,
# no marked quiz, no officer confirmation gate, one priority; v109.116: WDOS seats her itself once every step is in (HQ only when the seat is held). The open activation stays as it was.
# Synthetic data only.
import requests, subprocess
import subprocess as _sp; _sp.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -e "DELETE FROM policy_rules WHERE rule_key=\'leader_activation\'; INSERT INTO policy_rules (rule_key,rule_value,effective_from,note,created_at) VALUES (\'leader_activation\',\'on\',\'2020-01-01\',\'these tests cover the activation\',UTC_TIMESTAMP())"'])      # v109.128: the activation is off by default now
B='http://localhost:8080/api'; bad=0
def chk(n,c,e=''):
    global bad
    print(('PASS ' if c else 'FAIL ')+n, '' if c else str(e)[:600]); bad+=0 if c else 1
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
def S(e=None,p=None):
    s=requests.Session(); s.headers.update({'X-WDOS':'1'})
    if e: sql('delete from login_attempts'); r=s.post(B+'/auth/login',json={'email':e,'password':p}); assert r.ok, r.text
    return s
hq=S('hq@test.local','hq-password-1')
cs=hq.get(B+'/geo/countries').json()['countries']; ng=[c for c in cs if c['code']=='NG'][0]['id']
fct=[u for u in hq.get(B+f'/geo/children/{ng}').json()['units'] if 'Federal' in u['name']][0]
n=[900]
def reg(**kw):
    n[0]+=1; sql('delete from login_attempts'); s=S()
    b={'network':'WGMN','first_name':'Amina','last_name':f'L{n[0]}','dob':'1984-05-06','phone':f'+23481{30000000+n[0]}','country_id':ng,'state_id':fct['id'],'lga':'Bwari','community':'Kubwa','password':'246810','consent':True,'email':f'l{n[0]}@wdos-ci.org','lang':'en'}
    b.update(kw); r=s.post(B+'/auth/register',json=b); return s,r,b
def uid(email): return int(sql(f"select id from users where email='{email}'"))

# ---- a serving leader's own link
leader=S('leader@test.local','leader-pass-1')
d=leader.get(B+'/referrals').json(); own=[l for l in d['links'] if l['kind']=='member' and not l['position']]
chk('the leader has her own link, shown as a volunteer leader link', own and own[0]['lead'] is True, d['links'])
code=own[0]['code']
p=S().get(B+'/ref/'+code+'?peek=1').json()['link']
chk('the link says it brings a volunteer leader, with the seats below hers', p['lead'] is True and p['positions'] and 'country_rep' not in [x['code'] for x in p['positions']] and 'campus_ambassador' not in [x['code'] for x in p['positions']], p)
chk('the link names the referring leader and her title', p['owner'] and p['owner_title'], p)

s,r,b=reg(referral={'code':code})
chk('joining through a leader link without a position is refused (she must choose her seat)', r.status_code==422 and r.json().get('error')=='position', r.text)
s,r,b=reg(referral={'code':code,'position':'country_rep'})
chk('a seat at or above the leader\'s own is refused', r.status_code==422, r.text)
s,r,b=reg(referral={'code':code,'position':'state_coordinator'})
chk('joining with a position works', r.status_code in (200,201), r.text)
me=uid(b['email'])
a=sql(f"select route, position_code, org_unit_id, status from activations where user_id={me}").split('\t')
chk('she is a volunteer leader candidate: three-day activation for the seat she chose', a[:2]==['ref3','state_coordinator'] and a[3]=='in_progress', a)
chk('her seat is placed in her own state, not the leader\'s country unit', a[2]==str(fct['id']), (a, fct))
chk('the referral records the position', sql(f"select position_code from referrals where user_id={me}")=='state_coordinator')
chk('she is not filed as a member journey only', s.get(B+'/activation').json()['activation'] is not None)

# ---- a member's link still brings members
s2,r2,b2=reg()
mcode=s2.get(B+'/my/referrals').json()['referrals']['code']
chk('a member\'s link is not a leader link', S().get(B+'/ref/'+mcode+'?peek=1').json()['link']['lead'] is False)
s3,r3,b3=reg(referral={'code':mcode})
chk('joining through a member\'s link makes a member, no activation', r3.status_code in (200,201) and sql(f"select count(*) from activations where user_id={uid(b3['email'])}")=='0', r3.text)
chk('a member-referred woman gets no leadership invitation', s3.get(B+'/activation/offer').json()['offer'] is None)

# ---- women a leader brought in before this build (filed as members) get the invitation
s4,r4,b4=reg(); m4=uid(b4['email']); lid=sql(f"select id from referral_links where code='{code}'")
sql(f"insert into referrals (user_id,link_id,referrer_id,category,referrer_name,position_code,created_at) values ({m4},{lid},4,'volunteer_leader','Test Leader','',now())")
o=s4.get(B+'/activation/offer').json()['offer']
chk('the old leader-referred member sees the invitation on her dashboard', o and o['positions'] and o['referrer'], o)
r=s4.post(B+'/activation/offer',json={'position':'country_rep'}); chk('a seat not offered is refused', r.status_code==422, r.text)
sql(f"update users set lga='', community='' where id={m4}")
r=s4.post(B+'/activation/offer',json={'position':'chapter_lead'}); chk('a chapter seat asks for her LGA first', r.status_code==422 and r.json().get('error')=='lga', r.text)
r=s4.post(B+'/activation/offer',json={'position':'chapter_lead','lga':'Bwari','community':'Kubwa'}); chk('she accepts: her three-day activation starts', r.status_code==200, r.text)
chk('activation is ref3 for the chosen seat, place saved', sql(f"select concat(route,'|',position_code,'|',lga,'|',community) from activations where user_id={m4}")=='ref3|chapter_lead|Bwari|Kubwa')
chk('the invitation is gone once taken', s4.get(B+'/activation/offer').json()['offer'] is None)
r=s4.post(B+'/activation/offer',json={'position':'chapter_lead'}); chk('a second accept is refused, no second activation', r.status_code==409 and sql(f"select count(*) from activations where user_id={m4}")=='1', r.text)
chk('the leader is told', sql(f"select count(*) from notifications where user_id=4 and title like '%is joining as a volunteer leader'")!='0')

# ---- the easy three-day activation
sql(f"update users set has_photo=1 where id={me}")
v=s.get(B+'/activation').json()['activation']; f=v['fw']
chk('easy route: no pass mark, no officer-confirmation gate', f['easy'] is True and f['pass_mark'] is None and 'reporting' not in f['gates'], f['gates'])
chk('practice questions carry their answers', all('answer' in q for q in v['quiz_a']))
T=lambda k,body: s.post(B+'/activation/task/'+k,json=body)
r=T('setup',{'no_push':True}); chk('Day 1 setup (notifications fallback)', r.status_code==200, r.text)
r=T('consent',{'consent':True,'signature':'Amina L'}); chk('consent needs her consent tick and the rules tick', r.status_code==422, r.text)
r=T('consent',{'consent':True,'compliance':True,'signature':'Amina L'}); chk('consent: two ticks and her name, no kit tick needed', r.status_code==200 and r.json()['auto_score']==20, r.text)
r=T('orientation',{'read':False}); chk('orientation still needs the read tick', r.status_code==422, r.text)
r=T('orientation',{'read':True}); chk('orientation: read tick only, no quiz, full points', r.status_code==200 and r.json()['auto_score']==30, r.text)
off=v['officers'][0]['id']
r=T('contact',{'officer':off}); chk('contact: choosing her leader is enough, full points', r.status_code==200 and r.json()['auto_score']==20, r.text)
r=T('priorities',{'priorities':['Visit the women in my state','']}); chk('priorities: one is enough', r.status_code==200 and r.json()['auto_score']==10, r.text)
st=r.json()['state']
chk('every step done: passed with 100, no confirmation waited for', st['passed'] is True and st['score']==100, st)
aid=int(sql(f"select id from activations where user_id={me}"))
chk('v109.116: WDOS seats her itself when the last step is in', r.json().get('seated') and sql(f"select status from activations where id={aid}")=='completed', r.text)
chk('she now holds the seat', sql(f"select position_code from seats where user_id={me} and ends_at is null")=='state_coordinator')
chk('she is told by email', sql(f"select count(*) from mail_outbox where to_email='{b['email']}' and subject='You are now a WODDI volunteer leader'")=='1', sql(f"select subject from mail_outbox where to_email='{b['email']}'"))

# ---- a seat already held: WDOS never puts two women in one seat; HQ places her
s6,r6,b6=reg(referral={'code':code,'position':'state_coordinator'}); m6=uid(b6['email']); sql(f"update users set has_photo=1 where id={m6}")
T6=lambda k,body: s6.post(B+'/activation/task/'+k,json=body)
s6.get(B+'/activation'); T6('setup',{'no_push':True}); T6('consent',{'consent':True,'compliance':True,'signature':'X'}); T6('orientation',{'read':True})
off6=s6.get(B+'/activation').json()['activation']['officers'][0]['id']; T6('contact',{'officer':off6}); r=T6('priorities',{'priorities':['Meet the LGA leaders']})
aid6=int(sql(f"select id from activations where user_id={m6}"))
chk('the seat is held: she is not seated, she waits for HQ', not r.json().get('seated') and sql(f"select status from activations where id={aid6}")=='submitted' and sql(f"select count(*) from seats where user_id={m6} and ends_at is null")=='0', r.text)
chk('HQ is told once to place her', sql("select count(*) from notifications n join users u on u.id=n.user_id where u.role in ('hq_admin','super_admin') and n.title like 'Place a candidate:%'")!='0')
hq.get(B+'/hq/activations?route=ref3'); chk('the register sweep does not seat her or tell HQ twice', sql(f"select count(*) from seats where user_id={m6} and ends_at is null")=='0' and sql(f"select count(*) from activity_log where action='activation_seat_held' and ref_id={aid6}")=='1')
chk('the other woman\'s name is not shown to her', 'Seat already held' not in str(s6.get(B+'/activation').json()))

# ---- finished but without a photo: seated later by the sweep once it is added
s7,r7,b7=reg(referral={'code':code,'position':'district_coordinator'}); m7=uid(b7['email'])
T7=lambda k,body: s7.post(B+'/activation/task/'+k,json=body)
s7.get(B+'/activation'); T7('setup',{'no_push':True}); T7('consent',{'consent':True,'compliance':True,'signature':'X'}); T7('orientation',{'read':True})
off7=s7.get(B+'/activation').json()['activation']['officers'][0]['id']; T7('contact',{'officer':off7}); r=T7('priorities',{'priorities':['Map the wards']})
chk('no photo yet: every step in but not seated', not r.json().get('seated') and sql(f"select count(*) from seats where user_id={m7} and ends_at is null")=='0', r.text)
sql(f"update users set has_photo=1 where id={m7}"); hq.get(B+'/hq/activations?route=ref3')
chk('photo added: WDOS seats her on its next pass', sql(f"select position_code from seats where user_id={m7} and ends_at is null")=='district_coordinator')

# ---- the women filed as members before v109.115 are told once, in their language
s8,r8,b8=reg(lang='fr'); m8=uid(b8['email'])
sql(f"insert into referrals (user_id,link_id,referrer_id,category,referrer_name,position_code,created_at) values ({m8},{lid},4,'volunteer_leader','Test Leader','',now())")
w=hq.get(B+'/hq/activations/lead-invites').json(); ids=[x['id'] for x in w['people']]
chk('HQ sees who is waiting: the uninvited leader-referred member, not the member-referred one', m8 in ids and uid(b3['email']) not in ids, w)
chk('a leader cannot send the invitations', leader.post(B+'/hq/activations/lead-invites',json={}).status_code==403)
r=hq.post(B+'/hq/activations/lead-invites',json={}); chk('HQ sends', r.ok and r.json()['sent']==w['waiting'], r.text)
chk('she gets the notice in French, by name', sql(f"select title from notifications where user_id={m8} and url='#/?invite=lead'").endswith(', vous êtes invitée à servir comme responsable bénévole'))
chk('and an email in French', sql(f"select count(*) from mail_outbox where to_email='{b8['email']}' and subject='Vous êtes invitée à servir comme responsable bénévole'")=='1')
r=hq.post(B+'/hq/activations/lead-invites',json={}); chk('sending again tells nobody twice', r.json()['sent']==0 and sql(f"select count(*) from notifications where user_id={m8} and url='#/?invite=lead'")=='1', r.text)

# ---- the open activation (Day 1 to Day 7) is unchanged
s5,r5,b5=reg(); m5=uid(b5['email'])
r=hq.post(B+'/hq/activations/open',json={'email':b5['email'],'position':'district_coordinator','org_unit_id':fct['id'],'area_label':'Bwari'}); chk('HQ opens an open activation for a self-applicant', r.status_code==200, r.text)
v5=s5.get(B+'/activation').json()['activation']
chk('open7 keeps its pass mark and the officer gate', v5['route']=='open7' and v5['fw']['easy'] is False and v5['fw']['pass_mark']==80 and 'reporting' in v5['fw']['gates'] and 'answer' not in v5['quiz_a'][0])
sql(f"update users set has_photo=1 where id={m5}")
s5.post(B+'/activation/task/setup',json={'no_push':True}); s5.post(B+'/activation/task/consent',json={'consent':True,'compliance':True,'kit':True,'signature':'X'})
r=s5.post(B+'/activation/task/orientation',json={'read':True}); chk('open7 orientation still needs all 10 answers', r.status_code==422 and r.json().get('error')=='quiz', r.text)

print('FAILURES', bad)

# ---- v109.117: a leader's second (member) account brought women in; HQ moves those referrals to her seated account
bad_before=bad
s9,r9,b9=reg(first_name='Twin',last_name='Leader'); twin=uid(b9['email'])
s10,r10,b10=reg(first_name='Twin',last_name='Leader'); seatd=uid(b10['email'])
sql(f"insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at,acceptance) values ({seatd},'district_coordinator','WGMN',{fct['id']},'Bwari','appointed',now(),'accepted')")
tcode=s9.get(B+'/my/referrals').json()['referrals']['code']
s11,r11,b11=reg(referral={'code':tcode}); m11=uid(b11['email'])
chk('through the member twin: filed as member, no invitation yet', s11.get(B+'/activation/offer').json()['offer'] is None)
s12,r12,b12=reg(first_name='Other',last_name='Person'); other=uid(b12['email'])
r=hq.post(B+'/hq/referrals/move-to-leader',json={'from_user_id':twin,'to_user_id':other}); chk('names must match', r.status_code==422, r.text)
r=hq.post(B+'/hq/referrals/move-to-leader',json={'from_user_id':seatd,'to_user_id':twin}); chk('the target must hold a seat', r.status_code==422, r.text)
r=leader.post(B+'/hq/referrals/move-to-leader',json={'from_user_id':twin,'to_user_id':seatd}); chk('only HQ can move referrals', r.status_code==403, r.text)
r=hq.post(B+'/hq/referrals/move-to-leader',json={'from_user_id':twin,'to_user_id':seatd}); chk('HQ moves them', r.ok and r.json()['people']==1 and r.json()['links']==1, r.text)
chk('logged with both ids for reversal', sql(f"select count(*) from activity_log where action='referrals_moved' and subject_id={seatd}")=='1')
chk('she now gets the leadership invitation', s11.get(B+'/activation/offer').json()['offer'] is not None)
chk('and is on the HQ invitation list', m11 in [x['id'] for x in hq.get(B+'/hq/activations/lead-invites').json()['people']])
print('FAILURES', bad)
