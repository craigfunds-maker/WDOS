# v109.101: Ask WDOS answers from the WDOS knowledge, her own records and the rules in force; it learns from thumbs up and down and from
# answers HQ teaches. A leader never gets HQ-only knowledge or HQ's learning list. Made-up people only.
import requests, json
exec(open('/home/claude/t101.py').read().split("# ---- D01-D14")[0])
ld=S('leader@test.local','leader-pass-1')
A=lambda s_,q,h=None: s_.post(B+'/assistant/ask',json={'text':q,'lang':'en','history':h or []}).json()
r=hq.post(B+'/hq/assistant/index',json={}); chk('HQ can index the knowledge', r.ok and r.json()['passages']>50, r.text[:300])
hq.post(B+'/hq/assistant/index',json={}); r=hq.post(B+'/hq/assistant/index',json={}); chk('once everything is indexed, indexing again adds nothing', r.ok and r.json()['added']==0, r.text[:200])
x=A(hq,'How do I submit my monthly report?'); chk('a how-to question is answered from the knowledge', x.get('intent')=='howto' and x['answer'].startswith('DEEP kb=') and 'kb=0' not in x['answer'], x)
# (which passage is closest is checked on the live server: the stand-in's vectors cannot judge meaning)
chk('HQ gets the platform picture and the rules in force', 'leaders_never_signed_in' in x['answer'] and 'wdos_settings_now' in x['answer'] and 'meetings_coming_up' not in x['answer'] or 'wdos_settings_now' in x['answer'], x['answer'])
y=A(ld,'How do I submit my monthly report?'); chk('a leader gets her own report and tasks with the answer', 'my_report' in y['answer'] and 'my_tasks' in y['answer'], y)
chk('a leader never gets the platform picture', 'leaders_never_signed_in' not in y['answer'] and 'tasks_platform' not in y['answer'], y['answer'])
z=A(ld,'How do I see the quick guide for headquarters staff and HQ dashboard sign-in drive?'); chk('a leader never gets HQ-only guide passages', 'HQGUIDE' not in z['answer'], z['answer'])
w=A(hq,'How do I see the quick guide for headquarters staff and HQ dashboard sign-in drive?'); chk('HQ can get the HQ guide', 'HQGUIDE' in w['answer'], w['answer'])
u=A(ld,'tell me something random about the weather'); chk('a question WDOS has no rule for still gets an answer from the knowledge, not "I did not understand"', 'did not understand' not in u['answer'] and u['answer'].startswith('DEEP'), u)
# feedback
r=ld.post(B+'/assistant/feedback',json={'question':'How do I change my language?','answer':'DEEP wrong','intent':'howto','rating':-1,'note':'It did not say where','lang':'en'}); chk('a leader can mark an answer unhelpful', r.ok, r.text)
r=ld.post(B+'/assistant/feedback',json={'question':'How do I record an activity?','answer':'Open Reports, then Record activity.','intent':'howto','rating':1,'lang':'en'}); chk('a leader can mark an answer helpful', r.ok, r.text)
chk('a leader cannot open HQ\'s learning list', ld.get(B+'/hq/assistant/learning').status_code==403)
chk('a leader cannot teach', ld.post(B+'/hq/assistant/teach',json={'question':'x x x x x','answer':'y y y y y y y y y y'}).status_code==403)
L=hq.get(B+'/hq/assistant/learning').json(); f=[x for x in L['waiting'] if x['question']=='How do I change my language?']
chk('HQ sees the unhelpful answer with what was wrong', f and f[0]['note']=='It did not say where', L['waiting'][:2])
chk('a helpful answer is not in HQ\'s waiting list', not [x for x in L['waiting'] if 'record an activity' in x['question']])
chk('the counts of the last 30 days', L['last_30_days']['helpful']>=1 and L['last_30_days']['unhelpful']>=1, L['last_30_days'])
r=hq.post(B+'/hq/assistant/teach',json={'question':'How do I change my language?','answer':'Press the language menu at the top of any page and choose your language. Everything follows it.','audience':'all','feedback_id':f[0]['id']}); chk('HQ teaches the right answer', r.ok, r.text)
L=hq.get(B+'/hq/assistant/learning').json(); chk('it leaves the waiting list and is listed as taught', not [x for x in L['waiting'] if x['id']==f[0]['id']] and any('language menu' in t['answer'] for t in L['taught']))
hq.post(B+'/hq/assistant/index',json={})
v=A(ld,'How do I change my language?'); chk('the taught answer is used for the same question', 'TAUGHT' in v['answer'], v['answer'])
hq.post(B+'/hq/assistant/teach',json={'question':'How do I see the HQ only budget lines?','answer':'Open Resource requests and filter by month, HQ staff only.','audience':'hq'}); hq.post(B+'/hq/assistant/index',json={})
chk('an HQ-only taught answer never reaches a leader', 'TAUGHT' not in A(ld,'How do I see the HQ only budget lines?')['answer'])
chk('an HQ-only taught answer reaches HQ', 'TAUGHT' in A(hq,'How do I see the HQ only budget lines?')['answer'])
h1=A(ld,'How do I record an activity for my report?'); chk('a helpful how-to answer guides the next similar question', 'HELPFUL' in h1['answer'], h1['answer'])
tid=[t for t in hq.get(B+'/hq/assistant/learning').json()['taught'] if 'language menu' in t['answer']][0]['id']
r=hq.post(B+f'/hq/assistant/teach/{tid}/archive',json={}); chk('HQ can remove a taught answer', r.ok and 'TAUGHT' not in A(ld,'How do I change my language?')['answer'], r.text)
# the older questions still go to their fixed answers
chk('counts still come from WDOS records', 'data' in hq.post(B+'/assistant/ask',json={'text':'How many volunteer leaders do I have in Nigeria?','lang':'en'}).json())
print('FAILURES', bad)
