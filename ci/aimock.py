# a stand-in AI provider for local tests only: OpenAI-shaped chat and embeddings, and a log of what it was sent
import json,sys,hashlib
from http.server import BaseHTTPRequestHandler,HTTPServer
LOG='/tmp/aimock.log'
class H(BaseHTTPRequestHandler):
    def log_message(self,*a): pass
    def sfu(self,b):
        # a stand-in for Cloudflare Realtime SFU (v109.27 tests): sessions, publish, pull, renegotiate, close
        import uuid
        if self.headers.get('Authorization')!='Bearer test-sfu-token': return 401,{'errorCode':'unauthorized'}
        p=self.path
        if p.endswith('/sessions/new'): return 201,{'sessionId':uuid.uuid4().hex}
        if p.endswith('/tracks/new'):
            if b.get('sessionDescription'): return 200,{'sessionDescription':{'type':'answer','sdp':'v=0 mock-answer'},'tracks':[{'mid':t.get('mid'),'trackName':t.get('trackName')} for t in b.get('tracks',[])]}
            return 200,{'requiresImmediateRenegotiation':True,'sessionDescription':{'type':'offer','sdp':'v=0 mock-offer'},'tracks':[{'mid':str(i+1),'trackName':t.get('trackName')} for i,t in enumerate(b.get('tracks',[]))]}      # like Cloudflare: no sessionId echoed
        if p.endswith('/renegotiate'): return 200,{}
        if p.endswith('/tracks/close'): return 200,{'tracks':[{'mid':t.get('mid')} for t in b.get('tracks',[])]}
        return 404,{'errorCode':'not_found'}
    # v109.81: a stand-in for Brevo's block list and bounce report (made-up addresses), for the meeting delivery check
    def bj(self,code,obj): b=json.dumps(obj).encode(); self.send_response(code); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(b)
    def brevo_state(self):
        import os
        f='/tmp/brevo_blocked.json'
        if not os.path.exists(f): return {}
        return json.load(open(f))
    def do_GET(self):
        if '/v3/smtp/blockedContacts' in self.path:
            st=self.brevo_state(); off=int((self.path.split('offset=')+['0'])[1].split('&')[0] or 0)
            items=[{'email':e,'reason':{'code':c,'message':c},'blockedAt':'2026-12-01T00:00:00Z'} for e,c in st.get('blocked',{}).items()][off:off+100]
            return self.bj(200,{'contacts':items,'count':len(items)})
        if '/v3/smtp/statistics/events' in self.path:
            if 'tags=wdos-outreach' in self.path:      # v109.138: what Brevo saw happen to the partner emails, as the test sets it
                import os
                f='/tmp/brevo_outreach_events.json'
                return self.bj(200,{'events':json.load(open(f)) if os.path.exists(f) else []})
            st=self.brevo_state(); ev='hardBounces' if 'hardBounces' in self.path else 'softBounces'
            why=st.get('reasons',{})      # v109.98: the provider's answer for a bounce ("550 5.1.1 ... does not exist")
            return self.bj(200,{'events':[{'email':e,'event':ev,'reason':why.get(e,'')} for e in st.get(ev,[])]})
        if self.path.startswith('/v3/account'): return self.bj(200,{'plan':[{'type':'payAsYouGo','credits':0,'creditsType':'sendLimit'},{'type':'subscription','credits':3021,'creditsType':'sendLimit'}]})
        return self.bj(404,{'message':'not found'})
    def do_DELETE(self):
        if '/v3/smtp/blockedContacts/' in self.path:
            import urllib.parse; e=urllib.parse.unquote(self.path.rsplit('/',1)[1]); st=self.brevo_state(); st.get('blocked',{}).pop(e,None); json.dump(st,open('/tmp/brevo_blocked.json','w'))
            open(LOG,'a').write(json.dumps({'path':self.path,'method':'DELETE'})+'\n'); self.send_response(204); self.end_headers(); return
        return self.bj(404,{'message':'not found'})
    def do_PUT(self): self.do_POST()
    def do_POST(self):
        if self.path.endswith('/audio/transcriptions'):      # v109.121: speech to text for WDOS Live (multipart upload)
            raw=self.rfile.read(int(self.headers.get('Content-Length',0)))
            txt='We agreed to hold the Lagos outreach on 10 January and Ada will prepare the budget.' if b'RIFF' in raw else ''
            open(LOG,'a').write(json.dumps({'path':self.path,'method':'POST','bytes':len(raw)})+'\n')
            return self.bj(200,{'text':txt})
        if self.path.endswith('/tomarkdown'):      # v109.85: a stand-in for Cloudflare's document reader (PDF and pictures)
            raw=self.rfile.read(int(self.headers.get('Content-Length',0)))
            name=(raw.split(b'filename="')[1].split(b'"')[0].decode() if b'filename="' in raw else 'file')
            open(LOG,'a').write(json.dumps({'path':self.path,'method':'POST','file':name})+'\n')
            r={'success':True,'result':[{'name':name,'format':'text','data':'1. Opening prayer\n2. Reports from each country\n3. Plans for 2027'}]}
            d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
        b=json.loads(self.rfile.read(int(self.headers.get('Content-Length',0))) or b'{}'); open(LOG,'a').write(json.dumps({'path':self.path,'method':self.command,'body':b})+'\n')
        if '/v1/apps/' in self.path:
            c,r=self.sfu(b); d=json.dumps(r).encode(); self.send_response(c); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
        if open('/tmp/aimock.mode').read().strip()=='down' and 'smtp' not in self.path: self.send_response(503); self.end_headers(); self.wfile.write(b'{"error":{"message":"busy"}}'); return
        if 'smtp' in self.path:
            try: open('/tmp/aimock-mail.jsonl','a').write(json.dumps(b)+'\n')      # v109.136: tests read what was sent
            except Exception: pass
            d=b'{"messageId":"mock"}'; self.send_response(201); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
        if self.path.endswith('/chat/completions'):
            sysm=b['messages'][0]['content']; usr=b['messages'][1]['content']
            def _reply(content):
                d=json.dumps({'choices':[{'message':{'role':'assistant','content':content}}]}).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d)
            if 'You translate a message that WODDI HQ sends' in sysm:      # v109.124: announcement, polls and form
                lang=sysm.split('from English into ')[1].split('.')[0]; tag='['+lang[:2].upper()+'] '
                def tr(x): return {k:tr(v) for k,v in x.items()} if isinstance(x,dict) else ([tr(v) for v in x] if isinstance(x,list) else (tag+x if isinstance(x,str) and x else x))
                _reply(json.dumps(tr(json.loads(usr)),ensure_ascii=False)); return
            if 'You translate the captions of a video' in sysm:      # v109.124
                lang=sysm.split(' into ')[1].split('.')[0]; src=json.loads(usr)
                if open('/tmp/aimock.mode').read().strip()=='short': src=src[:-1]      # a misaligned answer: WDOS must not guess
                _reply(json.dumps(['['+lang[:2].upper()+'] '+x for x in src],ensure_ascii=False)); return
            if 'Translate this caption line of a WODDI video' in sysm:
                lang=sysm.split(' into ')[1].split('.')[0]; _reply('['+lang[:2].upper()+'] '+usr); return
            if 'words printed on a WODDI meeting flier into' in sysm:
                lang=sysm.split('flier into ')[1].split('.')[0]; src=json.loads(usr)
                out=json.dumps([('['+lang[:2].upper()+'] '+x) for x in src],ensure_ascii=False)
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You translate a WODDI meeting agenda into' in sysm:      # v109.85
                lang=sysm.split('agenda into ')[1].split('.')[0]
                r={'choices':[{'message':{'role':'assistant','content':'['+lang+'] '+usr}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You translate a WODDI meeting flier into' in sysm:
                lang=sysm.split('flier into ')[1].split('.')[0]; src=json.loads(usr)
                out=json.dumps({'headline':'['+lang+'] '+src.get('headline',''),'body':'['+lang+'] '+src.get('body','')},ensure_ascii=False)
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You write the concise minutes and recap of a WODDI meeting' in sysm and 'notes of each part' in sysm:      # v109.138: the merge
                out=json.dumps({'summary':'The meeting planned the Lagos outreach on 10 January and shared out the work. Ada will prepare the budget; Bisi will book the hall.','decisions':[{'decision':'Hold the Lagos outreach on 10 January.','by':'Ada','at':'00:05'}],'actions':[{'owner':'Ada','action':'Prepare the budget','due':'5 January','at':'00:12'},{'owner':'Bisi','action':'Book the hall in Ikeja','due':'','at':'00:20'}],'highlights':[{'from':'00:05','to':'00:25','speaker':'Ada','caption':'Ada set the outreach for 10 January.'}]})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You write the concise minutes and recap of a WODDI meeting' in sysm:      # v109.138: the notes of one part
                out=json.dumps({'topics':[{'topic':'Lagos outreach','points':[{'speaker':'Ada','point':'The outreach will be on 10 January in Ikeja.','at':'00:05'},{'speaker':'Bisi','point':'The hall holds 200 people.','at':'00:20'}],'outcome':'The date was agreed.'}],'decisions':[{'decision':'Hold the Lagos outreach on 10 January.','by':'Ada','at':'00:05'}],'actions':[{'owner':'Ada','action':'Prepare the budget','due':'5 January','at':'00:12'},{'owner':'Bisi','action':'Book the hall in Ikeja','due':'','at':'00:20'}],'questions':[{'asked_by':'Bisi','question':'Who pays for transport?','answered_by':'Ada','answer':'HQ will.'}],'highlights':[{'from':'00:05','to':'00:25','speaker':'Ada','caption':'Ada set the outreach for 10 January.'},{'from':'00:20','to':'00:35','speaker':'Bisi','caption':'Bisi will book the hall in Ikeja.'}],'summary':'The meeting planned the Lagos outreach on 10 January. Ada will prepare the budget and Bisi will book the hall.','next_meeting':'Next Thursday.'})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You check minutes for completeness' in sysm:      # v109.136
                out=json.dumps({'missing':['Bisi said the venue holds 200 people.']})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You are the secretary of a WODDI meeting' in sysm and 'From the detailed minutes given' in sysm:      # v109.136
                out=json.dumps({'summary':'The meeting planned the Lagos outreach.','decisions':[{'decision':'Hold the Lagos outreach on 10 January.','by':'Ada'}],'actions':[{'owner':'Ada','task':'Prepare the budget','due':''}]})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You are the secretary of a WODDI meeting' in sysm:      # v109.136: the detailed minutes of one part
                out=json.dumps({'proceedings':[{'topic':'Lagos outreach','account':'The meeting discussed the outreach in Lagos.','contributions':[{'speaker':'Ada','said':'Ada said the outreach will be on 10 January in Ikeja.'}],'outcome':'The date was agreed.'}],'decisions':[{'decision':'Hold the Lagos outreach on 10 January.','by':'Ada'}],'actions':[{'owner':'Ada','task':'Prepare the budget','due':''}],'questions':[{'asked_by':'Bisi','question':'Who pays for transport?','answered_by':'Ada','answer':'HQ will.'}],'announcements':['The WIWS summit is in March.'],'figures':['10 January: the outreach date'],'opening':'Ada opened the meeting with a welcome.','closing':'','next_meeting':''})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You write the minutes of a WODDI meeting' in sysm:      # v109.121
                out=json.dumps({'summary':'The meeting planned the Lagos outreach.','discussion':[{'topic':'Lagos outreach','points':['The outreach will be on 10 January.']}],'decisions':['Hold the Lagos outreach on 10 January.'],'actions':[{'owner':'Ada','task':'Prepare the budget','due':''}],'questions':[],'next_meeting':''})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'Translate these meeting minutes into' in sysm:
                lang=sysm.split('minutes into ')[1].split('.')[0]
                r={'choices':[{'message':{'role':'assistant','content':'['+lang+']\n'+usr}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'WDOS ASSISTANT PLANNER' in sysm:
                msg=usr.split('Her message')[-1].split(':',1)[-1].strip().lower(); hist=usr.lower()
                plan={'intent':'question','country':'','state':'','lga':'','ward':'','network':'','page':'','people':[],'question_en':msg}
                if 'nigeria' in msg or 'nigerian' in msg or 'naija' in msg: plan['country']='Nigeria'
                if 'lagos' in msg: plan['state']='Lagos'
                if msg.startswith('and in') and 'nigeria' in hist and not plan['country']: plan['country']='Nigeria'
                if 'open' in msg and 'seat tracker' in msg: plan.update(intent='navigate',page='#/hq/seat-tracker')
                if 'open' in msg and 'global structure' in msg: plan.update(intent='navigate',page='#/hq/world')
                if 'ring' in msg and 'headquarters' in msg: plan.update(intent='call',people=['HQ'])
                if msg.startswith('how do i') or msg.startswith('have i') or 'what does' in msg: plan['intent']='howto'
                known=('structure' in msg or 'nigerians' in msg or msg.startswith('and in') or plan['intent']!='question')
                out=json.dumps(plan) if known else 'I am not sure.'
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You are the friendly voice of WDOS' in sysm:      # v109.144: Live Q&A. Answers the age question from the facts, picks up a name, cannot answer "allowance"
                qn=usr.split('Their question:')[-1].strip().lower(); nm=''
                import re as _re
                m=_re.search(r'my name is ([a-z]+)',qn)
                if m: nm=m.group(1).capitalize()
                if 'allowance' in qn: out=json.dumps({'answered':False,'answer':'','name':nm})
                else:
                    ok_=('18 to 29' in usr); out=json.dumps({'answered':ok_,'answer':('Thank you for that question'+(', '+nm if nm else '')+'. WNNN is for young women aged 18 to 29.') if ok_ else '','name':nm})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You are WDOS Help, the support assistant' in sysm:      # v109.141: answers "forgot password" from the facts; anything with "refund" it cannot answer
                qn=usr.split('Their question:')[-1].strip().lower()
                if 'password' in qn: out=json.dumps({'answered':True,'answer':'On the sign-in page choose Forgot password and follow the steps. No one from WODDI will ask for your password.','desk':'tech','urgent':False})
                elif 'certificate' in qn: out=json.dumps({'answered':False,'answer':'I am passing this to the right person.','desk':'learning','urgent':False})
                else: out=json.dumps({'answered':False,'answer':'I am passing this to the right person.','desk':'membership','urgent':False})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You are ASK WDOS' in sysm:      # v109.101: echo what it was given, so tests can check the context
                c=json.loads(usr.split('=== WDOS MATERIAL ===')[1].split('=== END ===')[0])
                kb=c.get('how_wdos_works',[]); live=c.get('her_live_picture',{})
                out='DEEP kb='+str(len(kb))+' first='+(kb[0][:90] if kb else '')+' | live='+','.join(sorted(live.keys()))+(' | HQGUIDE' if any('Quick guide for HQ' in x for x in kb) else '')+(' | TAUGHT' if any('Answer from WODDI HQ' in x for x in kb) else '')+(' | HELPFUL' if c.get('answers_people_found_helpful_before') else '')
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You are the WDOS ASSISTANT for WODDI' in sysm:
                f=json.loads(usr.split('=== WDOS FIGURES ===')[1].split('=== END ===')[0])
                out='In '+f['place']+', WDOS records '+str(f['volunteer_leaders']['total'])+' volunteer leaders and '+str(f['registered_members'])+' registered members.'
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            if 'You check volunteer work' in sysm:
                out=json.dumps({'verdict':'needs_correction','summary':'The attendance list asked for is missing.','points':['Attach the attendance list for the meeting.','Say how many women attended.']}) if 'MOCK-INCOMPLETE' in usr else json.dumps({'verdict':'ok','summary':'Complete.','points':[]})
                r={'choices':[{'message':{'role':'assistant','content':out}}]}; d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d); return
            out='ready' if 'one word' in sysm else ('DONE\n- Mock digest line.\nSTUCK\n- Mock.\nREPEATING ISSUES\n- Mock.' if 'DONE' in sysm else 'GROWTH\n- Mock.\nACTIVITY\n- Mock.\nCONCERNS\n- Mock.\nWINS\n- Mock.')
            r={'choices':[{'message':{'role':'assistant','content':out}}]}
        else:
            def vec(t):
                v=[0.0]*16
                for w in t.lower().replace('.',' ').split():
                    w={'money':'finance','budget':'finance','funds':'finance','conduct':'behaviour','behave':'behaviour'}.get(w,w); v[int(hashlib.md5(w.encode()).hexdigest(),16)%16]+=1.0
                return v
            r={'data':[{'embedding':vec(t)} for t in b['input']]}
        d=json.dumps(r).encode(); self.send_response(200); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(d)
open('/tmp/aimock.mode','w').write('up'); HTTPServer(('127.0.0.1',8099),H).serve_forever()
