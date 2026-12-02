# v109.65: HQ staff invitations by email, the WDOS owner, the kill switch, emergency recovery, and the countries figure. Synthetic data only.
import requests, subprocess, threading, re
exec(open('/home/claude/t128.py').read().split("hq=login(")[0])
def php(args): return subprocess.run(['bash','-c','. /tmp/env.sh; cd /home/claude/wdos-php; php lib/breakglass.php '+args],capture_output=True,text=True)
hq=login('hq@test.local','hq-password-1')
anon=requests.Session(); anon.headers.update({'X-WDOS':'1'})

# ---- countries we are in
g=hq.get(B+'/hq/leaders-glance').json(); P=g['presence']
want=int(sql("""select count(*) from (select o.country_code c from seats s join users u on u.id=s.user_id join org_units o on o.id=s.org_unit_id where s.ends_at is null and u.status='active' and s.dashboard_hidden=0 and o.country_code<>''
  union select coalesce(e.country_code,u.country_code) from users u left join envoys e on e.user_id=u.id where u.role='envoy' and u.status='active' and coalesce(e.country_code,u.country_code)<>'') x"""))
chk('countries we are in = leader countries plus envoy countries, each once', P['total']==want, (P['total'],want))
chk('Africa and diaspora add up', P['africa']+P['diaspora']==P['total'], P)
chk('every country listed once with its counts', len(P['list'])==P['total'] and len({c['code'] for c in P['list']})==P['total'] and all(k in P['list'][0] for k in ['code','name','WGMN','WNNN','envoys','africa']))
chk('at least as many as the leader countries alone', P['total']>=g['countries'])

# ---- the owner
st=hq.get(B+'/hq/staff').json(); chk('the first super administrator is the owner', st['is_owner'] and any(p['is_owner'] and p['id']==st['me'] for p in st['items']), st.get('is_owner'))
feats=hq.get(B+'/hq/staff/invites').json()['features']; fk=list(feats)
chk('HQ areas offered for an invitation', 'members' in fk and 'structure' in fk, fk)

# ---- invite an HQ administrator with two areas
r=hq.post(B+'/hq/staff/invites',json={'email':'Amaka.Staff@Example.org','first_name':'Amaka','designation':'Assistant IT Lead','role':'hq_admin','features':['members','documents']})
chk('invitation created', r.ok, r.text); inv=r.json(); tok=inv['link'].split('/staff-invite/')[1]
chk('only a hash of the link is stored', sql(f"select count(*) from staff_invites where token_hash='{tok}'")=='0' and sql("select length(token_hash) from staff_invites order by id desc limit 1")=='64')
chk('the address is kept in lower case', sql("select email from staff_invites order by id desc limit 1")=='amaka.staff@example.org')
i=anon.get(B+'/staff-invite/info',params={'t':tok}); chk('the invited person sees her invitation', i.ok and i.json()['email']=='amaka.staff@example.org' and i.json()['role_label']=='HQ administrator' and len(i.json()['areas'])==2, i.text)
chk('a wrong link shows nothing', anon.get(B+'/staff-invite/info',params={'t':'x'*43}).status_code==404)
chk('a weak password is refused', anon.post(B+'/staff-invite/accept',json={'t':tok,'first_name':'Amaka','last_name':'Obi','password':'short'}).status_code==422)
chk('a missing surname is refused', anon.post(B+'/staff-invite/accept',json={'t':tok,'first_name':'Amaka','last_name':'','password':'a-long-password-1'}).status_code==422)
s1=requests.Session(); s1.headers.update({'X-WDOS':'1'})
r=s1.post(B+'/staff-invite/accept',json={'t':tok,'first_name':'Amaka','last_name':'Obi','password':'a-long-password-1'}); chk('she accepts and is signed in', r.ok and r.json()['user']['is_hq'], r.text)
u=sql("select concat_ws('|',role,status,hq_features,designation,signup_method,must_change_password) from users where email='amaka.staff@example.org'")
chk('her login has exactly the level and areas chosen', u=='hq_admin|active|members,documents|Assistant IT Lead|staff_invite|0', u)
chk('she opens an area she was given', s1.get(B+'/hq/members').ok)
chk('the server refuses an area she was not given', s1.get(B+'/hq/seat-tracker').status_code==403)
rr=anon.post(B+'/staff-invite/accept',json={'t':tok,'first_name':'Xena','last_name':'Yaro','password':'another-password-1'}); chk('the link works only once', rr.status_code==409, rr.text)
chk('the used link says it was accepted', anon.get(B+'/staff-invite/info',params={'t':tok}).status_code==410)
chk('she signs in again with her password', login('amaka.staff@example.org','a-long-password-1').get(B+'/hq/members').ok)
chk('an HQ administrator cannot invite', s1.post(B+'/hq/staff/invites',json={'email':'x@example.org','all':True}).status_code==403)
chk('an existing account cannot be invited again', hq.post(B+'/hq/staff/invites',json={'email':'amaka.staff@example.org','all':True}).status_code==409)
chk('a designation that is an email is refused', hq.post(B+'/hq/staff/invites',json={'email':'z@example.org','all':True,'designation':'someone@gmail.com'}).status_code==422)
chk('the inviter is told', sql("select count(*) from notifications where title like '%accepted the HQ invitation%'")=='1')

# ---- two people press the same link at once: only one login
r=hq.post(B+'/hq/staff/invites',json={'email':'race@example.org','all':True}); t2=r.json()['link'].split('/staff-invite/')[1]; res=[]
def go(n): res.append(requests.post(B+'/staff-invite/accept',headers={'X-WDOS':'1'},json={'t':t2,'first_name':'Race','last_name':'Test'+str(n),'password':'race-password-1'}).status_code)
th=[threading.Thread(target=go,args=(n,)) for n in range(6)]; [x.start() for x in th]; [x.join() for x in th]
chk('six presses at once make exactly one login', res.count(200)==1 and sql("select count(*) from users where email='race@example.org'")=='1', res)

# ---- cancel, resend, expiry
r=hq.post(B+'/hq/staff/invites',json={'email':'later@example.org','all':True}); iid=r.json()['id']; t3=r.json()['link'].split('/staff-invite/')[1]
chk('cancel', hq.post(B+f'/hq/staff/invites/{iid}/revoke',json={}).ok)
chk('a cancelled link cannot be used', anon.get(B+'/staff-invite/info',params={'t':t3}).status_code==410 and anon.post(B+'/staff-invite/accept',json={'t':t3,'first_name':'La','last_name':'Ter','password':'later-password-1'}).status_code==409)
r=hq.post(B+f'/hq/staff/invites/{iid}/resend',json={}); t4=r.json()['link'].split('/staff-invite/')[1]
chk('sending again gives a new link and the old one stays dead', r.ok and t4!=t3 and anon.get(B+'/staff-invite/info',params={'t':t4}).ok and anon.get(B+'/staff-invite/info',params={'t':t3}).status_code==404)
sql(f"update staff_invites set expires_at=utc_timestamp() - interval 1 minute where id={iid}")
chk('an expired link is refused', anon.get(B+'/staff-invite/info',params={'t':t4}).status_code==410 and anon.post(B+'/staff-invite/accept',json={'t':t4,'first_name':'La','last_name':'Ter','password':'later-password-1'}).status_code==409)
lst=hq.get(B+'/hq/staff/invites').json()['items']; chk('the list shows each status', {'accepted','expired'}<= {x['status'] for x in lst}, [x['status'] for x in lst])

# ---- a super administrator invitation: owner only, with her password
chk('no super administrator invitation without the password', hq.post(B+'/hq/staff/invites',json={'email':'deputy@example.org','role':'super_admin'}).status_code==401)
chk('a wrong password is refused', hq.post(B+'/hq/staff/invites',json={'email':'deputy@example.org','role':'super_admin','confirm_password':'nope'}).status_code==401)
r=hq.post(B+'/hq/staff/invites',json={'email':'deputy@example.org','role':'super_admin','confirm_password':'hq-password-1'}); chk('the owner invites a super administrator', r.ok, r.text)
t5=r.json()['link'].split('/staff-invite/')[1]; sa=requests.Session(); sa.headers.update({'X-WDOS':'1'})
chk('accepted', sa.post(B+'/staff-invite/accept',json={'t':t5,'first_name':'Deputy','last_name':'Admin','password':'deputy-password-1'}).ok)
chk('she is a super administrator', sql("select role from users where email='deputy@example.org'")=='super_admin')
owner=st['me']; dep=int(sql("select id from users where email='deputy@example.org'")); amaka=int(sql("select id from users where email='amaka.staff@example.org'"))
chk('the owner is emailed or told about a new super administrator', sql("select count(*) from notifications where user_id=%d and title like '%%super administrator%%'"%owner)!='0')
# a second super administrator cannot take over
chk('she cannot switch off the owner', sa.post(B+f'/hq/staff/{owner}',json={'active':False}).status_code==403)
chk('she cannot change the owner email', sa.post(B+f'/hq/staff/{owner}/edit',json={'first_name':'X','last_name':'Y','email':'thief@example.org'}).status_code==403)
chk('she cannot reset the owner password', sa.post(B+f'/hq/members/{owner}/reset-password',json={}).status_code==403)
chk('she cannot suspend the owner from Members', sa.post(B+f'/hq/members/{owner}',json={'status':'suspended'}).status_code==403)
chk('she cannot demote the owner', sa.post(B+f'/hq/members/{owner}',json={'role':'member'}).status_code==403)
chk('she cannot delete the owner', sa.post(B+f'/hq/staff/{owner}/delete',json={'confirm':True}).status_code==403)
chk('she cannot use the kill switch', sa.post(B+'/hq/security/lockdown',json={'confirm':True,'confirm_password':'deputy-password-1'}).status_code==403)
chk('she cannot invite another super administrator', sa.post(B+'/hq/staff/invites',json={'email':'x2@example.org','role':'super_admin','confirm_password':'deputy-password-1'}).status_code==403)
chk('she cannot make herself owner', sa.post(B+'/hq/security/owner',json={'user_id':dep,'confirm_password':'deputy-password-1'}).status_code==403)
chk('she can still invite an HQ administrator', sa.post(B+'/hq/staff/invites',json={'email':'helper@example.org','features':['members']}).ok)
chk('the owner is unchanged', sql(f"select concat_ws('|',email,status,role) from users where id={owner}")=='hq@test.local|active|super_admin')
# the owner changes a role
chk('role change needs the password', hq.post(B+f'/hq/staff/{amaka}/role',json={'role':'super_admin'}).status_code==401)
chk('the owner makes her a super administrator', hq.post(B+f'/hq/staff/{amaka}/role',json={'role':'super_admin','confirm_password':'hq-password-1'}).ok and sql(f"select role from users where id={amaka}")=='super_admin')
chk('and back', hq.post(B+f'/hq/staff/{amaka}/role',json={'role':'hq_admin','confirm_password':'hq-password-1'}).ok and sql(f"select role from users where id={amaka}")=='hq_admin')
s1=login('amaka.staff@example.org','a-long-password-1')

# ---- the kill switch
pend=hq.post(B+'/hq/staff/invites',json={'email':'pending@example.org','all':True}).json()['link'].split('/staff-invite/')[1]
hq2=login('hq@test.local','hq-password-1')    # the owner on a second device
r=hq.post(B+'/hq/security/lockdown',json={'confirm':True,'reason':'Test: a staff member left','confirm_password':'hq-password-1'}); chk('the owner locks down', r.ok, r.text)
chk('every other HQ login is switched off', sql(f"select count(*) from users where role in ('hq_admin','super_admin') and status='active' and id<>{owner}")=='0' and int(sql("select count(*) from users where locked_by_lockdown=1"))>=3)
chk('they are signed out at once', s1.get(B+'/hq/members').status_code==401 and sa.get(B+'/hq/staff').status_code==401)
chk('they cannot sign in again', requests.post(B+'/auth/login',headers={'X-WDOS':'1'},json={'email':'deputy@example.org','password':'deputy-password-1'}).status_code==403)
chk('the owner stays signed in here', hq.get(B+'/hq/security').ok)
chk('the owner is signed out on her other device', hq2.get(B+'/hq/staff').status_code==401)
chk('unused invitations are cancelled', anon.get(B+'/staff-invite/info',params={'t':pend}).status_code==410)
chk('no invitation can be sent during lockdown', hq.post(B+'/hq/staff/invites',json={'email':'new@example.org','all':True}).status_code==423)
sec=hq.get(B+'/hq/security').json(); chk('the security card shows the lockdown and who is waiting', sec['lockdown'] and len(sec['locked'])>=3 and sec['is_owner'], sec.get('lockdown'))
chk('leaders are not touched', sql("select count(*) from users where role='member' and status='suspended' and locked_by_lockdown=1")=='0')
chk('lifting needs the password', hq.post(B+'/hq/security/restore',json={'ids':[amaka],'end':True}).status_code==401)
r=hq.post(B+'/hq/security/restore',json={'ids':[amaka],'end':True,'confirm_password':'hq-password-1'}); chk('only the trusted one is switched back on', r.ok and r.json()['restored']==1, r.text)
chk('she is back, the others stay off', sql(f"select status from users where id={amaka}")=='active' and sql(f"select status from users where id={dep}")=='suspended')
chk('lockdown lifted', not hq.get(B+'/hq/security').json()['lockdown'])
chk('logged', sql("select count(*) from activity_log where action in ('security_lockdown','security_lockdown_lifted')")=='2')

# ---- a deleted login never comes back (also not through Google)
sql(f"update users set google_sub='g-deputy' where id={dep}")
chk('the owner deletes the super administrator', hq.post(B+f'/hq/staff/{dep}/delete',json={'confirm':True}).ok)
chk('her Google link is removed', sql(f"select coalesce(google_sub,'') from users where id={dep}")=='')
tokd='deadsess'+'x'*30
import hashlib; sql(f"insert into sessions (token_hash,user_id,method,user_agent,created_at,expires_at) values ('{hashlib.sha256(tokd.encode()).hexdigest()}',{dep},'google','t',utc_timestamp(),utc_timestamp()+interval 1 day)")
chk('a session of a deleted login opens nothing', requests.get(B+'/me',cookies={'wdos_sid':tokd}).json().get('user') in (None,False) or requests.get(B+'/hq/staff',cookies={'wdos_sid':tokd}).status_code==401)

# ---- emergency recovery from the server
r=php('--owner-email=owner.new@example.org'); chk('nothing happens without --confirm=RECOVER', r.returncode==2 and sql(f"select email from users where id={owner}")=='hq@test.local', r.stdout+r.stderr)
r=php('--confirm=RECOVER --owner-email=owner.new@example.org --print-link'); out=r.stdout
chk('the script runs', r.returncode==0 and 'Done.' in out, out+r.stderr)
chk('the owner account is reset: new email, no password, no Google link', sql(f"select concat_ws('|',email,coalesce(password_hash,'none'),coalesce(google_sub,''),role,status,is_owner) from users where id={owner}")=='owner.new@example.org|none||super_admin|active|1')
chk('everyone is signed out, the owner too', hq.get(B+'/hq/security').status_code==401 and sql("select count(*) from sessions s join users u on u.id=s.user_id where u.role in ('hq_admin','super_admin')")=='0')
chk('every other HQ login is switched off again', sql(f"select count(*) from users where role in ('hq_admin','super_admin') and status='active' and id<>{owner}")=='0')
link=re.search(r'#/reset/(\S+)',out); chk('a one-time password link was made', bool(link), out)
if link:
  chk('the link sets a new password', requests.post(B+'/auth/reset',headers={'X-WDOS':'1'},json={'token':link.group(1),'password':'recovered-pass-1'}).ok)
  o=login('owner.new@example.org','recovered-pass-1'); chk('the owner is back in, with the kill switch', o.get(B+'/hq/security').json()['is_owner'])
r=php('--confirm=RECOVER'); chk('a second run within 30 minutes is refused', r.returncode==3, r.stdout)
chk('recovery is logged', sql("select count(*) from activity_log where action='security_breakglass'")=='1')
chk('the script cannot run from the web', requests.get('http://localhost:8080/lib/breakglass.php').status_code in (403,404))

print('FAILURES',bad,'OK',ok)
