"""Chromium, actual PHP templates; simulated database reads and inbox transport."""
from pathlib import Path
import subprocess, shutil
from playwright.sync_api import sync_playwright, expect
root=Path(__file__).resolve().parents[2]
js=(root/'public/assets/app.js').read_text()
with sync_playwright() as p:
    b=p.chromium.launch(executable_path=shutil.which('chromium'),args=['--no-sandbox'])
    count=0
    for mode,role,view in [('global','super_admin','inbox'),('team','admin','branding'),('team','technician','inbox'),('portal','requester','profile')]:
        html=subprocess.check_output(['php',str(root/'tests/browser/release_layout.php'),mode,role,view],text=True)
        for width,height in [(1366,768),(390,700)]:
            page=b.new_page(viewport={'width':width,'height':height})
            page.set_content(html)
            page.evaluate('''source=>{window.fetch=async url=>({ok:true,status:200,json:async()=>url.includes('inbox_feed')?{unread:3,latest:11}:{unread:[],counts:{open:0},messages:[]}});new Function(source)();}''',js)
            expect(page.locator('[data-inbox-count]')).to_have_text('3')
            if width<800:page.locator('.menu-toggle').click()
            result=page.locator('.sidebar nav a').evaluate_all('links=>links.map(a=>a.getBoundingClientRect().height)')
            assert result and all(30<=h<=55 for h in result),(mode,role,width,result)
            assert page.locator('.sidebar-bottom .logout').is_visible()
            assert page.locator('.sidebar-bottom .logout').bounding_box()['y']<height
            if width<800:page.locator('.menu-toggle').click()
            assert page.locator('h1').is_visible()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth+2'),(mode,width)
            page.close(); count+=1; print('[OK]',mode,role,view,width)
    b.close(); print(f'{count} cenários de menu, página e contador no Chromium OK (dados simulados).')
