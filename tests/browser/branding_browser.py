"""Real branding PHP view and HTTP upload validation; simulated DB/transport.
Requires PHP, Chromium, Playwright and requests. No production data."""
import base64, hashlib, os, shutil, socket, subprocess, time
from pathlib import Path
import requests
from playwright.sync_api import sync_playwright, expect
root=Path(__file__).resolve().parents[2]
js=(root/'public/assets/app.js').read_text()
png=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
with socket.socket() as s:
    s.bind(('127.0.0.1',0));port=s.getsockname()[1]
origin=f'http://127.0.0.1:{port}'
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'tests/browser/upload_router.php')],cwd=root,env={**os.environ,'HD_BROWSER_TEST':'1'},stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
try:
    session=requests.Session()
    for i in range(50):
        try:session.get(origin+'/rs-connect-2/equipe?page=branding',timeout=.5).raise_for_status();break
        except requests.ConnectionError:time.sleep(.1)
    with sync_playwright() as p:
        browser=p.chromium.launch(executable_path=shutil.which('chromium'),args=['--no-sandbox']);page=browser.new_page();page.set_default_timeout(5000)
        def start(prefix='',image=None,remove=False):
            url=origin+prefix+'/rs-connect-2/equipe?page=branding';r=session.get(url,timeout=5);r.raise_for_status();page.set_content(r.text)
            page.evaluate('''({js,url})=>{window.calls=[];window.waiting=[];window.redirected=null;const loc=new URL(url);loc.assign=u=>window.redirected=u;const transport=(url,opts)=>new Promise((resolve,reject)=>{window.calls.push({url,opts});window.waiting.push({resolve,reject});});new Function('location','fetch',js)(loc,transport);}''',{'js':js,'url':url})
            f=page.locator('[data-brand-upload]');f.locator('[name=display_name]').fill('Suporte novo');f.locator('[name=accent]').select_option('#93456c')
            if image is not None:f.locator('[name=logo]').set_input_files({'name':'logo.png','mimeType':'image/png','buffer':image})
            if remove:f.locator('[name=remove_logo]').check()
            return f,url
        def send(f,url):
            f.locator('button[value="branding.save"]').click();page.wait_for_function('window.calls.length===1')
            c=page.evaluate('''async()=>{const x=window.calls[0];const fields=[];for(const [k,v] of x.opts.body)fields.push([k,typeof v==='string'?v:{name:v.name,type:v.type,bytes:Array.from(new Uint8Array(await v.arrayBuffer()))}]);return {url:x.url,headers:x.opts.headers,fields,multipart:x.opts.body instanceof FormData};}''')
            assert c['url']==url,c['url'];parts=[(k,(None,v) if isinstance(v,str) else (v['name'],bytes(v['bytes']),v['type'])) for k,v in c['fields']]
            r=session.post(url,files=parts if c['multipart'] else None,data=None if c['multipart'] else c['fields'],headers=c['headers'],timeout=5)
            page.evaluate('''({status,result})=>window.waiting[0].resolve({status,json:async()=>result})''',{'status':r.status_code,'result':r.json()});return r
        for prefix in ('','/helpdesk'):
            for image,remove in [(png,False),(None,False),(None,True)]:
                f,url=start(prefix,image,remove);r=send(f,url);assert r.status_code==200,r.text;j=r.json();assert j['tested_color']=='#93456c' and j['tested_name']=='Suporte novo';assert j['tested_sha256']==(hashlib.sha256(png).hexdigest() if image else None);assert j['tested_remove']==remove;page.wait_for_function('(u)=>window.redirected===u',arg=url);print('[OK]',prefix or '/', 'logo' if image else 'remover' if remove else 'somente cor/nome',flush=True)
        f,url=start(image=b'not an image');r=send(f,url);assert r.status_code==422;expect(f.locator('[data-brand-feedback]')).to_contain_text('Envie apenas');assert f.locator('[name=logo]').evaluate('x=>x.files.length')==1;expect(f.locator('button[value="branding.save"]')).to_be_enabled();print('[OK] Arquivo inválido rejeitado e formulário preservado',flush=True)
        f,url=start(image=b'x'*524289);f.locator('button[value="branding.save"]').click();expect(f.locator('[data-brand-feedback]')).to_contain_text('acima do limite');assert page.evaluate('window.calls.length')==0;print('[OK] Limite 512 KB no navegador',flush=True)
        f,url=start(image=png);f.locator('button[value="branding.save"]').click();page.wait_for_function('window.calls.length===1');page.evaluate('window.waiting[0].reject(new Error("network"))');expect(f.locator('[data-brand-feedback]')).to_contain_text('Não foi possível confirmar');expect(f.locator('button[value="branding.save"]')).to_be_enabled();assert f.locator('[name=logo]').evaluate('x=>x.files.length')==1;print('[OK] Falha de rede libera formulário e preserva imagem',flush=True)
        # Backend independently rejects invalid token and requester context in fixture.
        assert session.post(origin+'/rs-connect-2/equipe?page=branding',data={'action':'branding.save','accent':'#93456c'},headers={'X-Helpdesk-Upload':'1'},timeout=5).status_code==403
        print('[OK] CSRF inválido rejeitado',flush=True)
        browser.close()
finally:
    server.terminate();server.wait(timeout=5)
