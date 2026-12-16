"""Capture the WordPress client with offline guest data in four viewports."""
from pathlib import Path
import json
import shutil
from playwright.sync_api import sync_playwright

assets = Path('wordpress/ideal-core').resolve()
output = Path('visual-results')
output.mkdir(exist_ok=True)
issues = []
shell = """<!doctype html><html dir="rtl" lang="fa"><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="ideal.css"><body class="ideal-shell"><main id="ideal-app"></main>
<script>window.idealConfig={requestCode:'/otp',loginLogo:'apartano-logo.svg',
siteHome:'/',accountEntry:'/?ideal_app=1'}</script><script src="ideal.js"></script></body></html>"""


def local_only(route):
    path = route.request.url.split('?')[0].removeprefix('http://localhost/')
    if not path:
        return route.fulfill(content_type='text/html', body=shell)
    asset = (assets / path).resolve()
    if asset.parent == assets and asset.is_file() and asset.suffix in {'.js','.css','.woff2','.svg','.webp','.png'}:
        return route.fulfill(path=asset)
    if route.request.resource_type in ('fetch','xhr'):
        issues.append('Unexpected network request in guest flow')
    route.abort()


def capture(page, name, width):
    page.evaluate('document.fonts.ready')
    page.screenshot(path=output / f'{width}-{name}.png', full_page=True, animations='disabled')
    report = page.evaluate("""() => {
      const visible = el => el.getClientRects().length > 0;
      const controls = [...document.querySelectorAll('button,select,input,summary')].filter(visible);
      const short = controls.filter(el=>el.offsetHeight<44).map(el=>el.innerText.slice(0,32)||el.tagName);
      return {overflow:document.documentElement.scrollWidth-innerWidth, short, controls:controls.length};
    }""")
    print(width, name, json.dumps(report, ensure_ascii=False))
    if report['overflow'] > 0:
        issues.append(f"{width} {name} horizontal overflow: {report['overflow']}px")


with sync_playwright() as runtime:
    browser = runtime.chromium.launch(executable_path=shutil.which('google-chrome'))
    for width, height in [(320,720),(390,844),(768,1024),(1440,900)]:
        page = browser.new_page(viewport={'width':width,'height':height}, locale='fa-IR', timezone_id='Asia/Tehran')
        page.on('pageerror', lambda error: issues.append(str(error)))
        page.route('**/*', local_only)
        page.goto('http://localhost/?ideal_app=1')
        capture(page, 'login', width)
        page.get_by_role('button', name='ورود مهمان').first.click()
        capture(page, 'building-picker', width)
        page.locator('[data-page=building_open]').first.click()
        capture(page, 'dashboard', width)
        if not page.locator('[data-page=unit_statement]').first.is_visible():
            page.locator('[data-page=menu_toggle]').click()
        page.locator('[data-page=unit_statement]').first.click()
        capture(page, 'statement-picker', width)
        page.locator('[data-statement-unit]').select_option(index=1)
        page.locator('.ideal-account-columns').wait_for()
        capture(page, 'statement', width)
        if not page.locator('[data-page=cash_documents]').first.is_visible():
            page.locator('[data-page=menu_toggle]').click()
        page.locator('[data-page=cash_documents]').first.click()
        page.locator('[data-ledger-filter=query]').focus()
        capture(page, 'cash-documents', width)
        page.locator('.ideal-ledger-actions [data-page=expense]').first.click()
        page.locator('form').first.wait_for()
        capture(page, 'expense-form', width)
        if not page.locator('[data-page=units]').first.is_visible():
            page.locator('[data-page=menu_toggle]').click()
        page.locator('[data-page=units]').first.click()
        page.locator('[data-directory-query]').fill('۱')
        capture(page, 'units', width)
        page.close()
    browser.close()
(output / 'issues.json').write_text(json.dumps(issues, ensure_ascii=False, indent=2))
if issues:
    raise RuntimeError(issues)
