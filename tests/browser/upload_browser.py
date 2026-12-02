"""Regression with real Chromium DOM/forms, PHP templates and local multipart HTTP.
The browser transport is intercepted and replayed via Python to allow testing even
when the browser has a network policy. MySQL reads/writes are simulated in router.
Requires Python, requests, Playwright, Chromium and PHP. No production connection.
"""
import base64, hashlib, os, shutil, socket, subprocess, time
from pathlib import Path
import requests
from playwright.sync_api import sync_playwright, expect
ROOT=Path(__file__).resolve().parents[2]
PNG=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
JS=(ROOT/'public/assets/app.js').read_text()
with socket.socket() as s:
    s.bind(('127.0.0.1',0)); port=s.getsockname()[1]
origin=f'http://127.0.0.1:{port}'
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'tests/browser/upload_router.php')],cwd=ROOT,env={**os.environ,'HD_BROWSER_TEST':'1'},stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
try:
    session=requests.Session()
    for _ in range(50):
        try:
            session.get(origin+'/rs-connect-2',timeout=.5).raise_for_status(); break
        except requests.ConnectionError: time.sleep(.1)
    with sync_playwright() as p:
        executable=os.environ.get('CHROMIUM_PATH') or shutil.which('chromium') or shutil.which('google-chrome')
        browser=p.chromium.launch(executable_path=executable,args=['--no-sandbox'])
        page=browser.new_page(); page.set_default_timeout(5000)
        errors=[]; page.on('pageerror',lambda e: errors.append(str(e)))
        def open_form(prefix='', action='ticket.create', image=True, body='Teste de envio'):
            team=action in ('ticket.note','team.reply')
            path=prefix+'/rs-connect-2'+('/equipe' if team else '')
            start=origin+path+('' if action=='ticket.create' else '?page=tickets&ticket=7')
            # Real PHP output; only the script tag is removed to execute it below with a transport spy.
            html=session.get(start,timeout=5); html.raise_for_status()
            import re
            page.set_content(re.sub(r'<script\s+defer\s+src="[^"]+"\s*></script>','',html.text))
            page.evaluate('''({source,start})=>{
              window.lastUpload=null;window.redirected=null;
              const simulatedLocation=new URL(start);simulatedLocation.assign=(value)=>window.redirected=value;
              window.requests=[];window.waiting=[];
              window.testStorage=window.testStorage||new Map();
              const store={getItem:k=>window.testStorage.get(k)||null,setItem:(k,v)=>window.testStorage.set(k,v),removeItem:k=>window.testStorage.delete(k)};
              const transport=(url,opts)=>new Promise((resolve,reject)=>{window.requests.push({url,opts});window.waiting.push({resolve,reject});});
              new Function('location','fetch','sessionStorage',source)(simulatedLocation,transport,store);
            }''',{'source':JS,'start':start})
            if action=='ticket.create':
                page.locator('[data-dialog="new-ticket"]').click()
                f=page.locator('#new-ticket form'); f.locator('[name=subject]').fill('Teste'); f.locator('[name=category_id]').select_option('1')
            else: f=page.locator('[data-reply]')
            f.locator('[name=body]').fill(body)
            if image:f.locator('[type=file]').set_input_files({'name':'teste.png','mimeType':'image/png','buffer':PNG})
            action='ticket.reply' if action=='team.reply' else action
            assert f.evaluate('(f)=>f.action instanceof HTMLButtonElement || f.action instanceof RadioNodeList'), 'Fixture no longer reproduces named property collision'
            return f, action, origin+path+'?page=tickets'+('' if action=='ticket.create' else '&ticket=7')
        def capture_request(index=0):
            page.wait_for_function('(i)=>window.requests.length>i',arg=index)
            return page.evaluate('''async(i)=>{const x=window.requests[i];const fields=[];for(const [key,v] of x.opts.body){fields.push([key,typeof v==='string'?v:{name:v.name,type:v.type,bytes:Array.from(new Uint8Array(await v.arrayBuffer()))}]);}return {method:x.opts.method,url:x.url,headers:x.opts.headers,fields,multipart:x.opts.body instanceof FormData};}''',index)
        def deliver(c,index=0,drop=False):
            parts=[(name,(None,value) if isinstance(value,str) else (value['name'],bytes(value['bytes']),value['type'])) for name,value in c['fields']]
            r=session.post(c['url'],files=parts if c['multipart'] else None,data=None if c['multipart'] else c['fields'],headers=c['headers'],timeout=5)
            if drop:page.evaluate('(i)=>window.waiting[i].reject(new Error("simulated lost response"))',index)
            else:page.evaluate('''({i,status,result})=>window.waiting[i].resolve({status,json:async()=>result})''',{'i':index,'status':r.status_code,'result':r.json()})
            return r
        def send(f,a,target):
            f.locator(f'button[value="{a}"]').click(); c=capture_request()
            assert c['url']==target,(c['url'],target)
            assert c['method']=='POST'
            return deliver(c)
        for prefix in ('','/helpdesk'):
            for action in ('ticket.create','ticket.reply','team.reply','ticket.note'):
                for image in (True,False):
                    f,a,target=open_form(prefix,action,image)
                    r=send(f,a,target); assert r.status_code==200,(r.status_code,r.text)
                    j=r.json(); assert j['tested_action']==a; assert j['tested_mime']==('image/png' if image else None); assert j['tested_sha256']==(hashlib.sha256(PNG).hexdigest() if image else None)
                    page.wait_for_function('(v)=>window.redirected===v',arg=target+('&ticket=7' if a=='ticket.create' else ''))
                    print('[OK]',prefix or '/',action,'PNG' if image else 'sem anexo',flush=True)
        f,a,target=open_form('/helpdesk',body='simular erro')
        r=send(f,a,target); assert r.status_code==422
        expect(f.locator('[data-upload-feedback]')).to_contain_text('Erro simulado')
        assert f.locator('[name=body]').input_value()=='simular erro' and f.locator('[type=file]').evaluate('(el)=>el.files.length')==1
        assert f.locator('button[value="ticket.create"]').is_enabled() and not f.get_attribute('aria-busy')
        print('[OK] Erro HTTP preserva anexo, texto e libera controles')
        f,a,target=open_form()
        f.evaluate("f=>f.setAttribute('action','https://example.invalid/upload')")
        f.locator('button[value="ticket.create"]').click()
        expect(f.locator('[data-upload-feedback]')).to_contain_text('Não foi possível iniciar')
        assert page.evaluate('window.requests.length')==0
        assert f.locator('button[value="ticket.create"]').is_enabled() and not f.get_attribute('aria-busy')
        assert f.locator('[type=file]').evaluate('(el)=>el.files.length')==1
        # Lost response after successful commit: confirmation finds the original receipt.
        f,a,target=open_form();f.locator(f'button[value="{a}"]').click();c=capture_request();r=deliver(c,drop=True);assert r.status_code==200
        status=capture_request(1);assert 'submission_status=1' in status['url'];assert dict(c['fields'])['_submission']==dict(status['fields'])['_submission'];assert deliver(status,1).json()['confirmed']
        page.wait_for_function('(v)=>window.redirected===v',arg=target+'&ticket=7');print('[OK] Resposta perdida: confirmação do registro original')
        # No response and no commit: retry preserves token and file.
        f,a,target=open_form();f.locator(f'button[value="{a}"]').click();c=capture_request();page.evaluate('window.waiting[0].reject(new Error("network"))');status=capture_request(1);assert not deliver(status,1).json()['confirmed'];expect(f.locator('[data-upload-feedback]')).to_contain_text('identificador de envio será mantido');expect(f.locator(f'button[value="{a}"]')).to_be_enabled();f.locator(f'button[value="{a}"]').click();retry=capture_request(2);assert dict(c['fields'])['_submission']==dict(retry['fields'])['_submission'];assert deliver(retry,2).status_code==200;page.wait_for_function('(v)=>window.redirected===v',arg=target+'&ticket=7');assert session.post(retry['url'],files=[(n,(None,v) if isinstance(v,str) else (v['name'],bytes(v['bytes']),v['type'])) for n,v in retry['fields']],headers=retry['headers'],timeout=5).json()['replay'];print('[OK] Sem confirmação: retry conserva chave; replay reconhecido no simulador')
        assert not errors,errors
        print('[OK] Destino inválido não bloqueia formulário; sem erros JS')
        browser.close()
finally:
    server.terminate();server.wait(timeout=5)
