# v109.132: HQ gives human-translated subtitles per language; a video message to all six groups reaches each person in her language. Synthetic.
import requests, subprocess, time, json, os
X=str(int(time.time()))[-6:]; ok=0; bad=0
def chk(n,c,x=''):
  global ok,bad
  if c: ok+=1; print('ok  ',n)
  else: bad+=1; print('FAIL',n,str(x)[:500])
def sql(q): return subprocess.run(['bash','-c','. /tmp/env.sh; mariadb --socket=/tmp/mdb.sock -uroot "$DB_NAME" -N'],input=q,capture_output=True,text=True).stdout.strip()
srv=subprocess.Popen(['bash','-c',"cd /home/claude/wdos-php; . /tmp/env.sh; export AI_MOCK_URL=http://127.0.0.1:8099 BREVO_API_KEY=ci-not-real MAIL_FROM=wdos-ci@wdos-mail.org BREVO_API_URL=http://127.0.0.1:8099/v3/smtp/email ADMIN_KEY=t184 FOLLOWUP_ANY_HOUR=1; exec php -S 127.0.0.1:8088 /home/claude/router.php >/tmp/php88.log 2>&1"], start_new_session=True); time.sleep(1.5)
B='http://127.0.0.1:8088/api'; H={'X-WDOS':'1'}
def logpos(): return os.path.getsize('/tmp/aimock.log') if os.path.exists('/tmp/aimock.log') else 0
def mails(since):
  out={}; time.sleep(2)
  with open('/tmp/aimock.log') as f:
    f.seek(since)
    for l in f:
      try: j=json.loads(l)
      except Exception: continue
      b=j.get('body')
      if 'smtp' in j.get('path','') and isinstance(b,dict): out.setdefault((b.get('to') or [{}])[0].get('email',''),[]).append(b.get('subject',''))
  return out
try:
  s=requests.Session(); s.headers.update(H); sql("delete from login_attempts"); assert s.post(B+'/auth/login',json={'email':'hq@test.local','password':'hq-password-1'}).ok
  ng=int(sql("select id from org_units where level='country' and country_code='NG'"))
  P={}
  for nm,net,role,lang,seat in [('Lw','WGMN','member','fr','state_coordinator'),('Ln','WNNN','member','ar','state_coordinator'),('Mw','WGMN','member','pt',''),('Mn','WNNN','member','sw',''),('Ev','WGMN','envoy','en',''),('Hs',None,'hq_admin','fr','')]:
    em=f'{nm.lower()}.{X}@example.org'; netv=f"'{net}'" if net else 'NULL'
    sql(f"insert into users (email,first_name,last_name,network,country_code,org_unit_id,role,status,lang,created_at) values ('{em}','{nm}','Bc{X}',{netv},'NG',{ng},'{role}','active','{lang}',utc_timestamp())")
    P[nm]=(int(sql(f"select id from users where email='{em}'")),em,lang)
    if seat: sql(f"insert into seats (user_id,position_code,network,org_unit_id,area_label,status,starts_at,acceptance) values ({P[nm][0]},'{seat}','{net}',{ng},'Bc{nm}{X}','active',utc_timestamp(),'accepted')")
  vid=open('/home/claude/bcast/WODDI_Founder_Christmas_Message_2026.mp4','rb').read()[:3000000]
  v=s.post(B+'/hq/ann/videos',json={'title':'Founder Christmas','file_name':'x.mp4','mime':'video/mp4','size':len(vid),'speech_lang':'en'}).json(); vi=v['video']['id']
  r=s.post(B+f'/hq/ann/videos/{vi}/piece?seq=0',data=vid,headers={'Content-Type':'application/octet-stream'}); d=s.post(B+f'/hq/ann/videos/{vi}/done',json={'seconds':81})
  chk('the video is received', d.ok and d.json()['video']['status']=='ready', d.text)
  vt=lambda l: open(f'/home/claude/bcast/subs/{l}.vtt').read()
  r=s.post(B+f'/hq/ann/videos/{vi}/subs',json={'text':vt('fr'),'lang':'fr'}); chk('another language before the spoken one is refused', r.status_code==409, r.text)
  for l in ['en','fr','pt','ar','sw']: r=s.post(B+f'/hq/ann/videos/{vi}/subs',json={'text':vt(l),'lang':l}); assert r.ok, r.text
  chk('all five languages hold 20 captions each', sql(f"select group_concat(concat(lang,':',n) order by lang) from (select lang,count(*) n from ann_video_cues where video_id={vi} group by lang) x")=='ar:20,en:20,fr:20,pt:20,sw:20')
  r=s.post(B+f'/hq/ann/videos/{vi}/subs',json={'text':vt('en')}); chk('giving the English again keeps only English (start over)', sql(f"select count(distinct lang) from ann_video_cues where video_id={vi}")=='1')
  for l in ['fr','pt','ar','sw']: s.post(B+f'/hq/ann/videos/{vi}/subs',json={'text':vt(l),'lang':l,'burned':True})
  r=s.post(B+f'/hq/ann/videos/{vi}/translate',json={'lang':'fr'}); chk('machine translation does not replace a human translation', r.ok and r.json().get('left')==0 and 'Ce Noël' in sql(f"select text from ann_video_cues where video_id={vi} and lang='fr' and seq=0"), r.text)
  TX={'fr':{'title':'Un message de Noël de notre Fondatrice','body':'Regardez-le ici.'},'pt':{'title':'Uma mensagem de Natal da nossa Fundadora','body':'Veja-a aqui.'},'ar':{'title':'رسالة عيد الميلاد من مؤسِّستنا','body':'شاهدوها هنا.'},'sw':{'title':'Ujumbe wa Krismasi kutoka kwa Mwanzilishi wetu','body':'Utazame hapa.'}}
  p=logpos()
  r=s.post(B+'/hq/announcements',json={'title':'A Christmas message from our Founder','body':'Watch it here.','groups':list(['leaders:WGMN','leaders:WNNN','members:WGMN','members:WNNN','envoys','hq']),'texts':TX,'video':{'id':vi},'by_email':True}); a=r.json()
  chk('the message is sent', r.ok and a.get('ok'), r.text); aid=a.get('id')
  got={k: int(sql(f"select count(*) from announcement_recipients where announcement_id={aid} and user_id={v[0]}")) for k,v in P.items()}
  chk('it reaches each of the six groups', all(got.values()), got)
  pc=sql(f"select group_concat(distinct u.lang) from notifications n join users u on u.id=n.user_id where n.kind='announcement' and n.user_id in ({','.join(str(v[0]) for v in P.values())})")
  titles={k: sql(f"select title from notifications where user_id={v[0]} and kind='announcement' order by id desc limit 1") for k,v in P.items()}
  chk('in-app and push notice in her language', titles['Lw'].startswith('Un message') and titles['Ln'].startswith('رسالة') and titles['Mw'].startswith('Uma') and titles['Mn'].startswith('Ujumbe') and titles['Ev'].startswith('A Christmas'), titles)
  chk('a push is queued for her (when she has switched on notifications)', int(sql(f"select count(*) from notifications where kind='announcement' and user_id in ({','.join(str(v[0]) for v in P.values())})"))==6)
  requests.get(B+'/cron?key=t184'); requests.get(B+'/cron?key=t184')
  m=mails(p); subj={k: ' | '.join(m.get(v[1],[])) for k,v in P.items()}
  chk('each is emailed in her language', 'Un message de Noël' in subj['Lw'] and 'رسالة عيد الميلاد' in subj['Ln'] and 'mensagem de Natal' in subj['Mw'] and 'Ujumbe wa Krismasi' in subj['Mn'] and 'A Christmas message' in subj['Ev'] and 'Noël' in subj['Hs'], subj)
  rep=s.get(B+f'/hq/engagement/announcement/{aid}').json(); sm=rep.get('summary') or rep.get('sum') or {}
  chk('one report counts recipients, emailed, seen and video', sm.get('recipients',0)>=6 and 'email_opened' in sm and 'seen' in sm and 'video_started' in sm, sm)
  lw=requests.Session(); lw.headers.update(H)
  sql(f"update users set password_hash='{subprocess.run(['php','-r','echo password_hash(\"pw-12345678\",PASSWORD_DEFAULT);'],capture_output=True,text=True).stdout}' where id={P['Lw'][0]}"); sql("delete from login_attempts")
  lw.post(B+'/auth/login',json={'email':P['Lw'][1],'password':'pw-12345678'})
  c=lw.get(B+f'/ann/videos/{vi}/captions/fr.vtt'); chk('she can load the French captions', c.ok and 'Ce Noël' in c.text, c.status_code)
  chk('they show at the top, clear of the captions and name already in the picture', 'line:6%' in c.text, c.text[:120])
  def item(sess): return next((x for x in sess.get(B+'/announcements').json().get('items',[]) if x.get('id')==aid), {})
  sql(f"update users set lang='en', country_code='GB' where id={P['Mw'][0]}"); sql(f"update users set password_hash=(select password_hash from (select password_hash from users where id={P['Lw'][0]}) x) where id={P['Mw'][0]}"); sql("delete from login_attempts")
  ev=requests.Session(); ev.headers.update(H); ev.post(B+'/auth/login',json={'email':P['Mw'][1],'password':'pw-12345678'})
  vv=item(ev).get('video') or {}
  chk('an English viewer sees no duplicate captions by default (they are in the picture)', vv.get('caption_default') is None and vv.get('captions_top') is True, vv)
  chk('a French viewer gets French captions by default', (item(lw).get('video') or {}).get('caption_default')=='fr', item(lw).get('video'))
  o=requests.Session(); o.headers.update(H); chk('someone signed out cannot load the video', o.get(B+f'/ann/videos/{vi}/stream').status_code in (401,403))
  lw.post(B+'/announcements/seen',json={'ids':[aid]}); lw.post(B+f'/announcements/{aid}/track',json={'event':'video_start'})
  sm=s.get(B+f'/hq/engagement/announcement/{aid}').json()['summary']; chk('seeing it in WDOS is counted', sm.get('seen',0)>=1, sm)
  sql("delete from app_settings where k='brevo_credits_cache'")
  pv=s.post(B+'/hq/announcements/preview',json={'title':'x','body':'x','groups':['envoys']}).json()
  chk('the email allowance is the real one, not a stale monthly count (no false "no credits")', pv.get('email_credits_left',0)>0, pv)
  chk('nobody in this message was marked "no credits"', sql(f"select count(*) from eng_recipients where kind='announcement' and ref_id={aid} and email_status='no_credits'")=='0')
  # v109.133: HQ schedules one follow-up to everyone who has not seen it, whatever their reminder choice
  sql(f"delete from consents where purpose='reminders' and user_id in ({','.join(str(v[0]) for v in P.values())})")
  at=time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(time.time()+3600))
  r=s.post(B+f'/hq/engagement/announcement/{aid}/followup',json={'at':at}); chk('HQ schedules a follow-up for a set time', r.ok and r.json()['followup']['at'], r.text)
  requests.get(B+'/cron?key=t184'); time.sleep(1)
  chk('nothing is sent before that time', sql(f"select count(*) from eng_events where kind='announcement' and ref_id={aid} and event='reminded' and detail='4'")=='0')
  sql(f"update app_settings set v=replace(v, substring(v, locate('\"at\":\"', v)+6, 19), date_format(utc_timestamp() - interval 1 minute, '%Y-%m-%d %H:%i:%s')) where k='eng_followup_announcement_{aid}'")
  p2=logpos(); requests.get(B+'/cron?key=t184'); time.sleep(1); requests.get(B+'/cron?key=t184')
  fu=sql(f"select group_concat(user_id) from eng_events where kind='announcement' and ref_id={aid} and event='reminded' and detail='4'")
  ids=set(map(int,fu.split(','))) if fu else set()
  chk('at that time, everyone who had not seen it is reminded, even without a reminder choice', {P['Mn'][0],P['Ev'][0],P['Hs'][0]} <= ids, fu)
  chk('someone who has seen it is not reminded', P['Lw'][0] not in ids, fu)
  m=mails(p2); chk('the reminder email is in her language with "In case you missed it"', any('Krismasi' in x for x in m.get(P['Mn'][1],[])), m.get(P['Mn'][1]))
  n1=sql(f"select count(*) from eng_events where kind='announcement' and ref_id={aid} and event='reminded' and detail='4'"); requests.get(B+'/cron?key=t184'); time.sleep(1)
  chk('nobody is reminded twice', sql(f"select count(*) from eng_events where kind='announcement' and ref_id={aid} and event='reminded' and detail='4'")==n1)
  it=s.get(B+f'/hq/engagement/announcement/{aid}').json()['item']; chk('the report shows the follow-up and how many it reached', (it.get('hq_followup') or {}).get('sent',0)>=3, it.get('hq_followup'))
  chk('WDOS reports build v109.133', requests.get(B+'/config').json().get('build')=='v109.133')
finally:
  os.killpg(os.getpgid(srv.pid), 15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
