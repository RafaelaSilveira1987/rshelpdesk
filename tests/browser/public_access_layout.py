from pathlib import Path
import subprocess, shutil
from playwright.sync_api import sync_playwright, expect
root=Path(__file__).resolve().parents[2]
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path=shutil.which('chromium'),args=['--no-sandbox'])
    count=0
    for stage,mode in [('', 'hybrid'),('', 'public'),('new','hybrid'),('follow','hybrid'),('verify','public')]:
        html=subprocess.check_output(['php',str(root/'tests/browser/public_access_layout.php'),stage,mode],text=True)
        for width,height in [(1366,768),(390,700)]:
            page=browser.new_page(viewport={'width':width,'height':height});page.set_content(html)
            expect(page.locator('.public-access h2')).to_be_visible()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth + 2')
            if stage=='new': expect(page.locator('#public-name')).to_be_visible()
            if stage=='follow': assert page.locator('#public-name').count()==0
            if stage=='verify': expect(page.locator('#public-code')).to_have_attribute('maxlength','8')
            if mode=='public': assert page.locator('input[type=password]').count()==0
            page.close();count+=1;print('[OK]',stage or 'entrada',mode,width)
    browser.close();print(f'{count} cenários de interface pública OK (template real, sem HTTP/SMTP/MySQL).')
