# v109.125: a member deletes her own account and personal data; a super administrator erases for a privacy request;
# the keeping periods of the privacy and data policy; the new policy page in five languages. Synthetic people only.
import requests, subprocess, time, json, os, re
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:600])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t178 FOLLOWUP_ANY_HOUR=1; exec php -S 127.0.0.1:8082 /home/claude/router.php >/tmp/php82.log 2>&1"], start_new_session=True); time.sleep(1.5)
O='http://127.0.0.1:8082'; B=O+'/api'; H={'X-WDOS':'1'}
def logpos(): return os.path.getsize('/tmp/aimock.log') if os.path.exists('/tmp/aimock.log') else 0
def sent(since, to):
  out=[]; time.sleep(1.5)
  with open('/tmp/aimock.log') as f:
    f.seek(since)
    for l in f:
      try: j=json.loads(l)
      except Exception: continue
      if 'smtp' in j.get('path','') and isinstance(j.get('body'),dict):
        b=j['body']; em=(b.get('to') or [{}])[0].get('email','')
        if em==to: out.append({'s':b.get('subject',''),'h':b.get('htmlContent','')})
  return out
def cron(): return requests.get(B+f'/cron?key=t178').json()
try:
  def S(): s=requests.Session(); s.headers.update(H); return s
  def login(e,p):
    sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/login',json={'email':e,'password':p}); return s,r
  hq,r=login('hq@test.local','hq-password-1'); assert r.ok
  ng=int(sql("select id from org_units where level='country' and country_code='NG'")); ak=int(sql(f"select id from org_units where parent_id={ng} and name='Akwa Ibom'"))
  def reg(first, net='WGMN', lang='en', seat=False):
    sql("delete from login_attempts"); s=S(); e=f'{first.lower()}.{X}@example.org'
    r=s.post(B+'/auth/register',json={'network':net,'first_name':first,'last_name':'Er'+X,'dob':('2001-03-04' if net=='WNNN' else '1985-03-04'),'phone':f'+234818{X}{len(first):02d}','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-1','consent':True,'email':e,'lang':lang})
    assert r.ok, r.text[:300]; uid=r.json()['user']['id']; sql(f"update users set lang='{lang}', status='active' where id={uid}")
    if seat: assert hq.post(B+f'/hq/members/{uid}/seat',json={'position':'state_coordinator','org_unit_id':ak,'network':net}).ok; sql(f"update seats set acceptance='accepted' where user_id={uid}")
    return s, uid, e
  # a closed membership from 25 months ago, and old tracking: the keeping periods remove them on the first timer run of the day
  sql("delete from cron_runs where job='keeping_periods'")
  _,old_id,old_e=reg('Oldclosed'); sql(f"update users set status='withdrawn', withdrawn_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 25 MONTH) where id={old_id}")
  _,recent_id,_=reg('Recentclosed'); sql(f"update users set status='withdrawn', withdrawn_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 3 MONTH) where id={recent_id}")
  sql(f"insert into notifications (user_id,kind,title,body,url,read_at,created_at) values ({recent_id},'account','old read','x','#/',DATE_SUB(UTC_TIMESTAMP(), INTERVAL 13 MONTH),DATE_SUB(UTC_TIMESTAMP(), INTERVAL 13 MONTH)),({recent_id},'account','old unread','x','#/',NULL,DATE_SUB(UTC_TIMESTAMP(), INTERVAL 13 MONTH))")

  # ================= she deletes her own account =================
  m,m_id,m_e=reg('Amaka', lang='fr', seat=True)
  sql(f"insert into user_photos (user_id,mime,bytes,updated_at) values ({m_id},'image/jpeg','abc',UTC_TIMESTAMP())"); sql(f"update users set has_photo=1 where id={m_id}")
  r=hq.post(B+'/tasks',json={'title':'Visit the Etoi chapter '+X,'assignee_id':m_id,'due_on':'2027-01-30'}); task_id=(r.json().get('task') or r.json()).get('id') if r.ok else None
  if not task_id: task_id=int(sql(f"insert into tasks (title,assignee_id,status,created_at) values ('Visit {X}',{m_id},'open',UTC_TIMESTAMP()); select last_insert_id();") or 0)
  d=m.get(B+'/me/erase').json()
  chk('she sees what deletion means: allowed, PIN or password, she holds a seat', d.get('blocked')=='' and d.get('uses_password') is True and d.get('is_leader') is True and d.get('grace_days')==14, d)
  r=m.post(B+'/me/erase',json={'password':'member-pass-1'}); chk('nothing happens without the box ticked', r.status_code==422 and r.json()['error']=='understand', r.text)
  r=m.post(B+'/me/erase',json={'password':'wrong-pass','understand':True}); chk('a wrong PIN or password is refused (someone else on a shared phone)', r.status_code==403 and r.json()['error']=='bad_credentials', r.text)
  chk('after a wrong try nothing is scheduled', sql(f"select erase_at is null from users where id={m_id}")=='1')
  pos=logpos(); r=m.post(B+'/me/erase',json={'password':'member-pass-1','understand':True})
  chk('with her PIN or password and the box ticked, deletion is scheduled', r.ok and r.json().get('erase_at'), r.text)
  days=sql(f"select timestampdiff(DAY, UTC_TIMESTAMP(), erase_at) from users where id={m_id}"); chk('the erasure date is 14 days ahead', days in ('13','14'), days)
  chk('she is signed out at once', m.get(B+'/me').json().get('user') is None)
  chk('she is signed out on every phone', sql(f"select count(*) from sessions where user_id={m_id}")=='0')
  chk('her messages are paused meanwhile', sql(f"select paused_at is not null from users where id={m_id}")=='1')
  ms=sent(pos, m_e); chk('she gets an email in her language (French) with the date', any('supprimé' in x['s'] for x in ms) and any('Connectez-vous' in x['h'] or 'connectez-vous' in x['h'] for x in ms), [x['s'] for x in ms])
  chk('HQ is told, with the date and the seat that will fall vacant', sql(f"select count(*) from notifications n join users u on u.id=n.user_id where u.role='super_admin' and n.title='A member asked WDOS to delete her account' and n.body like '%becomes vacant%'")>='1')
  chk('the deletion request is in the record of changes', sql(f"select count(*) from activity_log where subject_id={m_id} and action='erase_requested'")=='1')
  hm=hq.get(B+f'/hq/members/{m_id}').json()['member']; chk('HQ sees the date on her record', bool(hm.get('erase_at')) and not hm.get('erased_at'), hm.get('erase_at'))
  # she changes her mind: signing in cancels it
  pos=logpos(); m,r=login(m_e,'member-pass-1')
  chk('she can still sign in during the 14 days', r.ok, r.text)
  chk('signing in cancels the deletion', sql(f"select erase_at is null and erase_requested_at is null from users where id={m_id}")=='1')
  chk('her messages are no longer paused', sql(f"select paused_at is null from users where id={m_id}")=='1')
  chk('she is told it was cancelled (in WDOS and by email)', sql(f"select count(*) from notifications where user_id={m_id} and title='Your account will not be deleted'")=='1' and any('ne sera pas supprimé' in x['s'] for x in sent(pos, m_e)))
  # she asks again, and the day comes
  r=m.post(B+'/me/erase',json={'password':'member-pass-1','understand':True}); chk('she asks again', r.ok)
  sql(f"update users set erase_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) where id={m_id}")
  c=cron(); chk('the timer erases her on the day', c.get('ok') and c['automations'].get('erased',0)>=1, c.get('automations'))
  u=sql(f"select concat_ws('|',first_name,last_name,email,phone,ifnull(dob,'-'),has_photo,ifnull(member_no,'-'),status,erased_at is not null,lga,community,'end') from users where id={m_id}").split('|')
  chk('her profile now says Deleted member, with no contacts, birthday or photo', u[:8]==['Deleted','member',f'erased-{m_id}@deleted.wdos.invalid','','-','0','-','deleted'] and u[8]=='1' and u[9]=='' and u[10]=='', u)
  chk('her photo is gone from the database', sql(f"select count(*) from user_photos where user_id={m_id}")=='0')
  chk('her notifications, sessions and settings are gone', sql(f"select (select count(*) from notifications where user_id={m_id})+(select count(*) from sessions where user_id={m_id})+(select count(*) from notification_prefs where user_id={m_id})")=='0')
  chk('her seat has ended and is vacant', sql(f"select count(*) from seats where user_id={m_id} and ends_at is null")=='0' and sql(f"select count(*) from seats where user_id={m_id} and end_reason='erased'")>='1')
  chk('work she was given stays for the network, without her name', task_id and sql(f"select count(*) from tasks where id={task_id} and assignee_id={m_id}")=='1', task_id)
  chk('the record of changes keeps what happened, not her details', sql(f"select count(*) from activity_log where subject_id={m_id} and detail<>'' and action<>'personal_data_erased'")=='0' and sql(f"select count(*) from activity_log where subject_id={m_id} and action='personal_data_erased'")=='1')
  _,r=login(m_e,'member-pass-1'); chk('her old sign-in no longer works', r.status_code==401, r.status_code)
  sql("delete from login_attempts"); s=S(); r=s.post(B+'/auth/register',json={'network':'WGMN','first_name':'Amaka','last_name':'Again','dob':'1985-03-04','phone':f'+234817{X}01','country_id':ng,'state_id':ak,'lga':'Uyo','community':'Etoi 1','password':'member-pass-2','consent':True,'email':m_e})
  chk('her email is free: she can join again later as a new person', r.ok and r.json()['user']['id']!=m_id, r.text[:200])
  c=cron(); chk('the timer does nothing twice', c['automations'].get('erased',0)==0)

  # ================= who may not delete here =================
  d=hq.get(B+'/me/erase').json(); chk('an HQ staff or owner login is told it cannot be deleted here', 'super administrator' in d.get('blocked','') or 'owner account' in d.get('blocked',''), d)
  r=hq.post(B+'/me/erase',json={'password':'hq-password-1','understand':True}); chk('an HQ staff login cannot delete itself here', r.status_code==422 and sql("select erase_at is null from users where email='hq@test.local'")=='1', r.text)
  g,g_id,g_e=reg('Googleonly'); sql(f"update users set password_hash=NULL, google_sub='g-{X}' where id={g_id}")
  r=g.post(B+'/me/erase',json={'understand':True}); chk('with no password, an old sign-in is not enough (she must sign in with Google again)', r.status_code==403 and r.json()['error']=='fresh_signin', r.text)
  sql(f"update sessions set method='google', created_at=UTC_TIMESTAMP() where user_id={g_id}")
  r=g.post(B+'/me/erase',json={'understand':True}); chk('right after a Google sign-in she can ask', r.ok, r.text)
  sql(f"update users set erase_at=NULL, erase_requested_at=NULL where id={g_id}")
  chk('nobody can ask for someone else: the request is always her own signed-in account', S().post(B+'/me/erase',json={'understand':True}).status_code in (401,403))

  # ================= a super administrator erases for a privacy request =================
  p,p_id,p_e=reg('Privreq')
  r=p.post(B+f'/hq/members/{g_id}/erase',json={'reason':'test request','confirm_password':'member-pass-1'}); chk('a member cannot erase anyone', r.status_code in (401,403), r.status_code)
  r=hq.post(B+f'/hq/members/{p_id}/erase',json={'reason':'','confirm_password':'hq-password-1'}); chk('HQ must say how and when she asked', r.status_code==422 and r.json()['error']=='reason', r.text)
  r=hq.post(B+f'/hq/members/{p_id}/erase',json={'reason':'Email of 20 Dec 2026','confirm_password':'wrong'}); chk('HQ must confirm with the password', r.status_code==401, r.text)
  chk('nothing was erased by the refused tries', sql(f"select erased_at is null from users where id={p_id}")=='1')
  r=hq.post(B+f'/hq/members/{p_id}/erase',json={'reason':'Email of 20 Dec 2026','confirm_password':'hq-password-1'}); chk('a super administrator erases at once', r.ok and sql(f"select status, first_name from users where id={p_id}")=='deleted\tDeleted', r.text)
  r=hq.post(B+f'/hq/members/{p_id}/erase',json={'reason':'again please','confirm_password':'hq-password-1'}); chk('an erased record cannot be erased twice', r.status_code==404)
  r=hq.post(B+f'/hq/members/1/erase',json={'reason':'try staff','confirm_password':'hq-password-1'}); chk('a staff login is not erased this way', r.status_code==422, r.text)

  # ================= keeping periods =================
  chk('a membership closed 25 months ago is erased by the timer', sql(f"select status, erased_at is not null from users where id={old_id}")=='deleted\t1')
  chk('a membership closed 3 months ago is kept', sql(f"select status, erased_at is null from users where id={recent_id}")=='withdrawn\t1')
  chk('read notifications older than 12 months are removed, unread ones stay', sql(f"select group_concat(title) from notifications where user_id={recent_id} and title like 'old%'")=='old unread')
  chk('the keeping periods run once a day', sql("select count(*) from cron_runs where job='keeping_periods'")=='1')

  # ================= the policy page =================
  pg=requests.get(O+'/privacy?lang=fr').text
  chk('the policy page has five languages', pg.count('<article class="pv"')==5)
  chk('it is the privacy and data policy, dated 21 December 2026', 'Privacy and data policy' in pg and 'Politique de confidentialité et des données' in pg and '21 December 2026' in pg)
  chk('it no longer says WDOS does not record calls', 'does not record calls' not in pg and 'WDOS hairekodi' not in pg)
  chk('it tells people how to delete their account and data in WDOS', 'Delete my account and data' in pg and 'Supprimer mon compte et mes données' in pg and 'Futa akaunti yangu na taarifa zangu' in pg)
  chk('it names regulators across the expansion countries and the 72-hour breach rule', 'NDPC' in pg and 'ODPC' in pg and 'POTRAZ' in pg and '72' in pg)
  chk('the Arabic version reads right to left', 'lang="ar" dir="rtl"' in pg)
  chk('no long dashes in the text', '—' not in pg)
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); print('FAILURES', bad); raise SystemExit(1 if bad else 0)
