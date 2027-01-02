# v109.143 security fixes: proxy header spoofing, admin-key guessing, password change, security headers, unsafe links.
import requests, subprocess, time, json, os, uuid, random
src=open('/home/claude/t185.py').read(); head=src[:src.index("  sc,sc_id=reg(")].split('\ntry:\n')
exec(head[0].replace('ADMIN_KEY=t185','ADMIN_KEY=t193'))
try:
  exec('if 1:\n'+head[1])
  php=lambda code: subprocess.run(['php','-r',"require '/home/claude/wdos-php/lib/core.php'; "+code],capture_output=True,text=True,cwd='/home/claude/wdos-php').stdout.strip()
  # client_ip on its own, as PHP sees each case
  cip=lambda ra,xff='': php(f"$_SERVER['REMOTE_ADDR']='{ra}'; $_SERVER['HTTP_X_FORWARDED_FOR']='{xff}'; echo client_ip();")
  chk('a public visitor cannot choose her address with X-Forwarded-For', cip('41.58.1.2','9.9.9.9')=='41.58.1.2', cip('41.58.1.2','9.9.9.9'))
  chk('behind a private proxy the address the proxy saw counts, not a made-up one', cip('10.0.0.5','9.9.9.9, 41.58.1.2')=='41.58.1.2', cip('10.0.0.5','9.9.9.9, 41.58.1.2'))
  chk('a broken header falls back to the connection', cip('10.0.0.5','not-an-ip')=='10.0.0.5')
  # the login limit per address holds even when every request claims a different address (the local server is a private proxy)
  sql("delete from login_attempts"); codes=[]
  for i in range(42):
    codes.append(requests.post(B+'/auth/login',headers={**H,'X-Forwarded-For':f'{random.randint(1,200)}.{random.randint(1,200)}.1.{i}, 8.8.4.4'},json={'email':f'nobody{i}.{X}@example.org','password':'wrong-pass-1'}).status_code)
  chk('42 sign-in guesses from one address are stopped, whatever address they claim', codes.count(429)>=1 and codes[:40].count(429)==0, codes[-4:])
  sql("delete from login_attempts")
  # admin key: setup page and cron URL share one limit
  cs=[requests.post(B+'/setup',headers=H,json={'key':f'guess-{i}','action':'status'}).status_code for i in range(11)]
  chk('wrong admin keys on the setup page are limited to 10 an hour', cs[:10].count(429)==0 and cs[10]==429, cs)
  chk('the cron address is limited too', requests.get(B+'/cron?key=guess').status_code==429)
  chk('the right key is also held during the wait (no guessing in the gap)', requests.post(B+'/setup',headers=H,json={'key':'t193','action':'status'}).status_code==429)
  sql("delete from login_attempts")
  chk('the right key works once the wait is over', requests.post(B+'/setup',headers=H,json={'key':'t193','action':'status'}).json().get('ok') is True)
  # password change
  a,aid=reg('Gpwchange'); em=sql(f"select email from users where id={aid}")
  b=requests.Session(); b.headers.update(H); b.post(B+'/auth/login',json={'email':em,'password':'member-pass-1'})
  chk('she is signed in on a second phone', bool((b.get(B+'/me').json() or {}).get('user')))
  r=a.post(B+'/me/password',json={'current_password':'member-pass-1','new_password':'member-pass-2'})
  chk('she changes her password', r.ok, r.text[:200])
  chk('the other phone is signed out', not (b.get(B+'/me').json() or {}).get('user'))
  chk('the phone she changed it on stays signed in', bool((a.get(B+'/me').json() or {}).get('user')))
  cc=[a.post(B+'/me/password',json={'current_password':f'bad-{i}','new_password':'member-pass-3'}).status_code for i in range(7)]
  chk('guessing her current password is limited', cc[:6].count(429)==0 and cc[6]==429, cc)
  # headers
  r=requests.get(B+'/health'); hd=r.headers
  chk('API replies cannot be framed by other sites', "frame-ancestors 'self'" in hd.get('Content-Security-Policy','') and 'thewoddi.org' in hd.get('Content-Security-Policy',''), hd.get('Content-Security-Policy'))
  chk('API replies carry nosniff and a referrer rule', hd.get('X-Content-Type-Options')=='nosniff' and hd.get('Referrer-Policy')=='strict-origin-when-cross-origin')
  ht=open('/home/claude/wdos-php/.htaccess').read()
  chk('the static pages get the same rules from .htaccess', 'frame-ancestors' in ht and 'Strict-Transport-Security' in ht)
  # links
  js=subprocess.run(['node','--input-type=module','-e',"import('/home/claude/wdos-php/js/ui.js').catch(e=>{})"],capture_output=True,text=True)
  ui=open('/home/claude/wdos-php/js/ui.js').read(); i=ui.index('export const safeUrl'); fn=ui[i:ui.index('\n',i)].replace('export const','const')
  out=subprocess.run(['node','-e',fn+"; console.log(JSON.stringify(['javascript:alert(1)',' jAvA\\tscript:x','data:text/html,x','data:image/svg+xml,x','https://woddicrm.org','#/x','data:image/png;base64,AA'].map(safeUrl)))"],capture_output=True,text=True).stdout
  chk('saved links cannot run script; ordinary links and pictures still work', json.loads(out)==['#','#','#','#','https://woddicrm.org','#/x','data:image/png;base64,AA'], out)
  chk('every link the pages make goes through the guard', "URL_ATTR[k]) n.setAttribute(k, safeUrl(v))" in ui)
finally:
  os.killpg(os.getpgid(srv.pid),15)
print(f'\n{ok} passed, {bad} failed'); raise SystemExit(1 if bad else 0)
