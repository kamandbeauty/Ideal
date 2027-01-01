"""Capture the WordPress client with offline guest data in four viewports."""
from pathlib import Path
import gzip
import json
import re
import mimetypes
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import shutil
import zipfile
import xml.etree.ElementTree as ET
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



def statement_acceptance(browser, width, height):
    """Check the rendered account and actual downloads, using an isolated manager fixture."""
    fixture = {
        'id': 'acceptance', 'name': 'ساختمان آزمون', 'canManage': True,
        'floors': [{'id': 'f1', 'name': 'اول'}, {'id': 'f2', 'name': 'دوم'}],
        'units': [{'id': 'empty', 'number': '12', 'block': 'A', 'floor': 'f1', 'area': 70},
                  {'id': 'active', 'number': '12', 'block': 'B', 'floor': 'f2', 'area': 70},
                  {'id': 'advance-only', 'number': '13', 'block': 'C', 'floor': 'f2', 'area': 70},
                  {'id': 'mixed', 'number': '14', 'block': 'C', 'floor': 'f2', 'area': 70}],
        'tenancy_periods': [{'id': 'old', 'unit': 'active', 'role': 'resident',
                             'start': '2025-01-01', 'end': '2026-01-01'},
                            {'id': 'new', 'unit': 'active', 'role': 'resident', 'start': '2026-01-02'}],
        'events': [
            {'id': 'old', 'type': 'invoice', 'unit': 'active', 'role': 'resident', 'tenancy': 'old',
             'number': 1, 'title': 'سند دوره قبلی', 'amount': 50000, 'at': '2025-12-01T08:00:00Z'},
            {'id': 'opening', 'type': 'invoice', 'unit': 'active', 'role': 'resident', 'tenancy': 'new',
             'number': 2, 'title': 'شارژ پذیرش', 'amount': 120000, 'at': '2026-03-21T08:00:00Z'},
            {'id': 'received', 'type': 'payment', 'target': 'opening', 'unit': 'active', 'role': 'resident',
             'tenancy': 'new', 'number': 3, 'amount': 30000, 'method': 'cash', 'at': '2026-03-22T08:00:00Z'},
            {'id': 'later', 'type': 'invoice', 'unit': 'active', 'role': 'resident', 'tenancy': 'new',
             'number': 4, 'title': 'خارج از بازه', 'amount': 10000, 'at': '2026-03-23T08:00:00Z'},
            {'id': 'credit1', 'type': 'advance_deposit', 'unit': 'advance-only', 'role': 'owner',
             'number': 5, 'title': 'پیش دریافت مستقل', 'method': 'cash', 'amount': 100000, 'at': '2026-03-21T08:00:00Z'},
            {'id': 'credit2', 'type': 'advance_deposit', 'unit': 'advance-only', 'role': 'owner',
             'number': 6, 'title': 'ذخیره واحد', 'method': 'pos', 'amount': 25000, 'at': '2026-03-22T08:00:00Z'},
            {'id': 'credit-reverse', 'type': 'financial_reverse', 'unit': 'advance-only', 'role': 'owner',
             'number': 7, 'source_type': 'advance_deposit', 'reverses': 'credit2', 'cash_delta': -25000,
             'amount': 25000, 'at': '2026-03-23T08:00:00Z'},
            {'id': 'mixed-bill', 'type': 'invoice', 'unit': 'mixed', 'role': 'resident',
             'number': 8, 'title': 'شارژ و اعتبار', 'amount': 120000, 'at': '2026-03-21T08:00:00Z'},
            {'id': 'mixed-credit', 'type': 'advance_deposit', 'unit': 'mixed', 'role': 'resident',
             'number': 9, 'amount': 90000, 'method': 'cash', 'at': '2026-03-21T08:00:00Z'},
            {'id': 'mixed-apply', 'type': 'advance_apply', 'unit': 'mixed', 'role': 'resident',
             'number': 10, 'target': 'mixed-bill', 'amount': 40000, 'at': '2026-03-22T08:00:00Z'}]
    }
    page = browser.new_page(viewport={'width': width, 'height': height}, locale='fa-IR',
                            timezone_id='Asia/Tehran', accept_downloads=True)
    page.on('pageerror', lambda error: issues.append(str(error)))
    def manager_route(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:true,requestCode:'/otp'"))
        if route.request.url == 'http://localhost/test' and route.request.method == 'GET':
            return route.fulfill(json=[fixture])
        return local_only(route)
    page.route('**/*', manager_route)
    page.add_init_script("""(() => {
      window.printedRows = [];
      window.print = () => { window.printedRows = [...document.querySelectorAll('.ideal-statement-paper tbody tr')].map(tr=>[...tr.cells].map(td=>td.textContent)); };
      window.pdfLines = [];
      const draw = CanvasRenderingContext2D.prototype.fillText;
      CanvasRenderingContext2D.prototype.fillText = function(text,...args) {
        window.pdfLines.push(String(text)); return draw.call(this,text,...args);
      };
    })()""")
    page.goto('http://localhost/?ideal_app=1')
    page.locator('.ideal-building-context').wait_for()
    if not page.locator('[data-page=unit_statement]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=unit_statement]').first.click()
    search = page.locator('[data-unit-search]')
    search.focus()
    page.keyboard.press('Tab')
    assert page.locator('[data-statement-block]').evaluate('(el)=>el===document.activeElement && getComputedStyle(el).outlineStyle==="solid"')
    page.locator('[data-statement-block]').select_option('B')
    page.locator('[data-statement-floor]').select_option('f2')
    picker = page.locator('[data-statement-unit]')
    picker.focus()
    picker.press('ArrowDown')
    page.wait_for_function("document.querySelector('[data-statement-unit]').value === 'active'")
    assert picker.evaluate('(el)=>el===document.activeElement')
    resident = page.get_by_role('region', name='حساب ساکن')
    resident.locator('[data-statement-tenancy]').select_option('1')
    old = resident.locator('[data-period-index="0"]')
    current = resident.locator('[data-period-index="1"]')
    assert not old.is_visible() and current.is_visible()
    for selector in ['[data-period-start]', '[data-period-end]']:
        field = page.locator(selector)
        field.fill('۱۴۰۵/۰۱/۰۲')
        field.press('Escape')
    page.locator('[data-page=statement_filter]').press('Enter')
    print('Filter details:', page.evaluate('''() => ({from:document.querySelector('[data-period-start]').value,to:document.querySelector('[data-period-end]').value,error:document.querySelector('[data-period-error]').textContent,rows:[...document.querySelectorAll('.ideal-statement-ledger tr[data-posted]')].map(r=>[r.dataset.posted,r.hidden,getComputedStyle(r).display])})'''))
    rows = current.locator('tr[data-posted]')
    assert rows.count() == 3 and rows.nth(1).is_visible()
    assert not rows.nth(0).is_visible() and not rows.nth(2).is_visible(), 'Filtered rows leak into the visual ledger'
    assert '۱۲۰٬۰۰۰' in current.locator('[data-period-balance]').inner_text()
    assert '۹۰٬۰۰۰' in current.locator('[data-period-balance]').inner_text()
    capture(page, 'statement-filtered', width)
    current.locator('[data-page=statement_print]').click()
    printed = page.evaluate('window.printedRows')
    assert len(printed) == 3 and printed[0][-1] == '۱۲۰٬۰۰۰' and printed[-1][-1] == '۹۰٬۰۰۰'
    assert printed[1][3:] == ['۳۰٬۰۰۰', '۹۰٬۰۰۰']
    for extension in ['xlsx', 'pdf']:
        with page.expect_download() as info:
            current.locator('[data-page=statement_'+extension+']').click()
        target = output / f'{width}-statement.{extension}'
        info.value.save_as(target)
        assert info.value.suggested_filename == 'apartano-statement-resident.'+extension
        if extension == 'xlsx':
            ns = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
            with zipfile.ZipFile(target) as book:
                assert book.testzip() is None
                sheet = ET.fromstring(book.read('xl/worksheets/sheet1.xml'))
                cells = {c.attrib['r']: c for c in sheet.findall('.//s:c', ns)}
                for ref, amount in [('E4',120000), ('C5',0), ('D5',30000), ('E5',90000), ('E6',90000)]:
                    assert cells[ref].attrib['t'] == 'n' and int(cells[ref].find('s:v', ns).text) == amount
                assert len(sheet.findall('.//s:row', ns)) == 6
                assert 'ساختمان آزمون' in ''.join(sheet.itertext())
        else:
            pdf = target.read_bytes()
            assert pdf.startswith(b'%PDF-') and pdf.rstrip().endswith(b'%%EOF')
            xref = int(re.search(rb'startxref\s+(\d+)', pdf).group(1))
            assert pdf[xref:xref+4] == b'xref' and b'/Subtype /Image' in pdf
            lines = ' '.join(page.evaluate('window.pdfLines'))
            assert '۱۲۰٬۰۰۰' in lines and '۳۰٬۰۰۰' in lines and '۹۰٬۰۰۰' in lines
            assert 'خارج از بازه' not in lines and 'سند دوره قبلی' not in lines
    page.locator('[data-page=statement_reset]').click()
    assert all(rows.nth(i).is_visible() for i in range(3))
    page.locator('[data-statement-block]').select_option('')
    page.locator('[data-statement-floor]').select_option('')
    picker.select_option('empty')
    assert page.locator('.ideal-statement-ledger').count() == 0
    assert 'شارژ پذیرش' not in page.locator('#ideal-app').inner_text()
    picker.select_option('advance-only')
    owner = page.get_by_role('region', name='حساب مالک')
    advance = owner.locator('[data-statement-kind=advance]')
    assert advance.locator('tr[data-posted]').count() == 3
    assert owner.locator('[data-statement-kind=invoice]').count() == 0
    for selector in ['[data-period-start]', '[data-period-end]']:
        field = page.locator(selector)
        field.fill('۱۴۰۵/۰۱/۰۲')
        field.press('Escape')
    page.locator('[data-page=statement_filter]').press('Enter')
    assert advance.locator('tr[data-posted]:visible').count() == 1
    assert '۱۲۵٬۰۰۰' in advance.inner_text()
    capture(page, 'statement-advance', width)
    owner.locator('[data-page=statement_print]').click()
    printed = page.evaluate('window.printedRows')
    assert printed[0][-1] == '۱۰۰٬۰۰۰' and printed[1][3:] == ['۲۵٬۰۰۰', '۱۲۵٬۰۰۰']
    assert printed[-1][-1] == '۱۲۵٬۰۰۰'
    for extension in ['xlsx', 'pdf']:
        page.evaluate('window.pdfLines = []')
        with page.expect_download() as info:
            owner.locator('[data-page=statement_'+extension+']').click()
        target = output / f'{width}-statement-advance.{extension}'
        info.value.save_as(target)
        if extension == 'xlsx':
            with zipfile.ZipFile(target) as book:
                assert book.testzip() is None
                sheet = ET.fromstring(book.read('xl/worksheets/sheet1.xml'))
                cells = {c.attrib['r']: c for c in sheet.findall('.//s:c', ns)}
                for ref, amount in [('E4',100000), ('C5',0), ('D5',25000), ('E5',125000), ('E6',125000)]:
                    assert cells[ref].attrib['t'] == 'n' and int(cells[ref].find('s:v', ns).text) == amount
                assert 'اعتبار پیش‌پرداخت' in book.read('xl/workbook.xml').decode()
        else:
            pdf = target.read_bytes()
            assert pdf.startswith(b'%PDF-') and pdf.rstrip().endswith(b'%%EOF')
            lines = ' '.join(page.evaluate('window.pdfLines'))
            assert '۱۰۰٬۰۰۰' in lines and '۱۲۵٬۰۰۰' in lines and '۲۵٬۰۰۰' in lines
            assert 'برگشت' not in lines and 'شارژ پذیرش' not in lines
    page.locator('[data-page=statement_reset]').click()
    picker.select_option('mixed')
    mixed = page.get_by_role('region', name='حساب ساکن')
    assert mixed.locator('.ideal-statement-ledger').count() == 2
    with page.expect_download() as info:
        mixed.locator('[data-page=statement_xlsx]').click()
    target = output / f'{width}-statement-mixed.xlsx'
    info.value.save_as(target)
    with zipfile.ZipFile(target) as book:
        assert book.testzip() is None
        for num, row, amount in [(1,7,80000),(2,7,50000)]:
            sheet = ET.fromstring(book.read(f'xl/worksheets/sheet{num}.xml'))
            cell = sheet.find(f'.//s:c[@r="E{row}"]/s:v', ns)
            assert int(cell.text) == amount
    page.close()
    print(f'{width}: keyboard, date visibility, print, XLSX and PDF records match')


def role_acceptance(browser, width, height):
    """Select an authorized role and verify that a revoked choice never opens."""
    manager = {'id': 'manager', 'name': 'ساختمان مدیر', 'canManage': True, 'units': [], 'events': []}
    resident = {'id': 'resident', 'name': 'ساختمان ساکن', 'canManage': False,
                'units': [{'id': 'u1', 'number': '1', 'area': 70, 'roles': ['resident']}], 'events': []}
    guard = {'id': 'guard', 'name': 'ساختمان نگهبان', 'canManage': False,
             'units': [], 'events': [], 'staff': {'roles': ['guard'], 'bookings': []}}
    workspace = [manager, resident, guard]
    requests = []
    page = browser.new_page(viewport={'width': width, 'height': height}, locale='fa-IR', timezone_id='Asia/Tehran')
    page.on('pageerror', lambda error: issues.append(str(error)))

    def route_workspace(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:false,requestCode:'/otp'"))
        if route.request.url == 'http://localhost/test':
            requests.append(route.request.method)
            assert route.request.method == 'GET'
            return route.fulfill(json=workspace)
        return local_only(route)

    page.route('**/*', route_workspace)
    page.goto('http://localhost/?ideal_app=1')
    chooser = page.locator('[data-building-role]')
    chooser.wait_for()
    capture(page, 'role-picker', width)
    assert chooser.evaluate('(el)=>el.offsetHeight>=44')
    chooser.select_option('resident')
    assert chooser.evaluate('(el)=>el===document.activeElement')
    assert page.get_by_role('button', name=manager['name']).count() == 0
    capture(page, 'role-filtered', width)
    page.get_by_role('button', name=resident['name']).click()
    page.locator('.ideal-building-context').wait_for()
    assert page.locator('.ideal-access-tag').inner_text() == 'ساکن'
    assert page.locator('[data-page=payment]').count() == 0
    page.get_by_role('button', name='انتخاب نقش').click()
    chooser.wait_for()
    chooser.select_option('manager')
    workspace.remove(manager)
    page.get_by_role('button', name=manager['name']).click()
    page.get_by_text('نقش انتخاب‌شده یا دسترسی به این ساختمان تغییر کرده است. دوباره انتخاب کنید.').wait_for()
    assert page.locator('.ideal-building-context').count() == 0
    assert 'manager' not in chooser.locator('option').evaluate_all('(options)=>options.map(o=>o.value)')
    assert requests == ['GET'] * 4
    capture(page, 'role-revoked', width)
    page.close()
    print(f'{width}: authorized role selection, revoked choice and fresh GET-only access passed')


def scoped_role_acceptance(browser, width, height):
    from urllib.parse import urlparse, parse_qs
    base = dict(id='qa-mixed', name='ساختمان چندنقشی', canManage=False, view_roles=['owner','resident'])
    page = browser.new_page(viewport={'width': width, 'height': height}, locale='fa-IR', timezone_id='Asia/Tehran')
    page.on('pageerror', lambda error: issues.append(str(error)))
    selected = []
    revoked = False
    updated = False

    def route_workspace(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:false,requestCode:'/otp'"))
        parsed = urlparse(route.request.url)
        if parsed.path == '/test':
            query = parse_qs(parsed.query)
            role = query.get('view_role', [''])[0]
            assert route.request.method == 'GET'
            if role:
                assert query.get('view_building') == [base['id']]
                selected.append(role)
                if revoked:
                    return route.fulfill(status=403, json={'code':'ideal_view_scope','message':'Access revoked'})
            unit = dict(id='u', number='1', area=80, roles=[role] if role else base['view_roles'])
            events = [dict(id=role, number=1, type='invoice', unit='u', role=role, amount=90000 if role=='owner' else (135000 if updated else 120000),
                           title='شارژ مالک' if role=='owner' else 'شارژ ساکن', at='2026-12-17T08:00:00Z')] if role else []
            return route.fulfill(json=[dict(base, view_role=role, units=[unit], events=events)])
        return local_only(route)

    page.route('**/*', route_workspace)
    page.goto('http://localhost/?ideal_app=1')
    chooser = page.locator('[data-building-role]')
    chooser.wait_for()
    page.get_by_role('button', name=base['name']).click()
    page.get_by_text('برای این ساختمان ابتدا یکی از نقش‌های مجاز را انتخاب کنید.').wait_for()
    capture(page, 'multi-role-picker', width)
    chooser.select_option('owner')
    page.get_by_role('button', name=base['name']).click()
    page.locator('.ideal-building-context').wait_for()
    assert page.locator('.ideal-access-tag').inner_text() == 'مالک'
    capture(page, 'multi-role-owner', width)
    page.get_by_role('button', name='انتخاب نقش').click()
    chooser.wait_for()
    chooser.select_option('resident')
    page.get_by_role('button', name=base['name']).click()
    page.locator('.ideal-building-context').wait_for()
    assert page.locator('.ideal-access-tag').inner_text() == 'ساکن'
    assert page.locator('[data-page=payment]').count() == 0
    assert selected == ['owner','resident']
    capture(page, 'multi-role-resident', width)
    refresh = page.locator('[data-page=dashboard_refresh]')
    status = page.locator('[data-dashboard-refresh-status]')
    page.context.set_offline(True)
    refresh.click()
    assert 'اینترنت قطع است' in status.inner_text()
    assert selected == ['owner','resident']
    page.context.set_offline(False)
    updated = True
    refresh.click()
    page.get_by_text('اطلاعات داشبورد به‌روز شد.').wait_for()
    assert selected == ['owner','resident','resident']
    assert page.locator('.ideal-kpis').get_by_text('۱۳۵٬۰۰۰ تومان').count() > 0
    capture(page, 'dashboard-refreshed', width)
    revoked = True
    refresh.click()
    page.get_by_role('button', name='بازخوانی نقش‌ها').wait_for()
    assert page.locator('.ideal-emerald-dashboard').count() == 0
    assert page.get_by_text('۱۳۵٬۰۰۰ تومان', exact=True).count() == 0
    page.close()
    print(f'{width}: same-building exclusive role views passed')


def block_manager_acceptance(browser, width, height):
    """Exercise a block manager in Chromium using only an isolated API fixture."""
    from urllib.parse import urlparse, parse_qs
    fixture = dict(id='qa-block-building', name='ساختمان آزمون بلوک', canManage=False,
                   view_roles=['block_manager'], block_scope=dict(id='qa-block', name='بلوک اول', balance=-15000),
                   units=[dict(id='u', number='1', area=70)],
                   block_invoices=[dict(id='inv', unit='u', role='resident', title='شارژ', due=20000)],
                   events=[], plan=dict(read_only=False))
    attempts, writes = [], []
    page = browser.new_page(viewport={'width':width,'height':height}, locale='fa-IR', timezone_id='Asia/Tehran')
    page.on('pageerror', lambda error: issues.append(str(error)))
    page.on('request', lambda request: attempts.append(request.url) if request.method == 'POST' else None)
    page.on('dialog', lambda dialog: dialog.accept())

    def block_route(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:false,signout:'/signout',requestCode:'/otp'"))
        parsed = urlparse(route.request.url)
        if parsed.path == '/test':
            if route.request.method == 'GET':
                role = parse_qs(parsed.query).get('view_role', [''])[0]
                return route.fulfill(json=[dict(fixture, view_role=role)])
            entry = route.request.post_data_json
            assert entry['view_role'] == 'block_manager' and entry['block_id'] == 'qa-block'
            assert entry['type'] == 'block_expense'
            writes.append(entry)
            fixture['block_scope']['balance'] -= entry['amount']
            fixture['events'].append(dict(entry, type='expense', block_action='block_expense',
                                          at='2026-12-17T08:00:00Z', number=1, fund='qa-block'))
            return route.fulfill(json={'saved':True})
        return local_only(route)

    page.route('**/*', block_route)
    page.goto('http://localhost/?ideal_app=1')
    page.locator('.ideal-block-balance, [data-page=building_open]').first.wait_for()
    if not page.locator('.ideal-block-balance').is_visible():
        page.get_by_role('button',name=fixture['name']).click()
    balance = page.locator('.ideal-block-balance bdi')
    balance.wait_for()
    assert balance.inner_text() == '−۱۵٬۰۰۰'
    assert balance.evaluate("""e => {
      const a=document.createRange(), b=document.createRange();
      a.setStart(e.firstChild,0);a.setEnd(e.firstChild,1);
      b.setStart(e.firstChild,1);b.setEnd(e.firstChild,2);
      return a.getBoundingClientRect().left < b.getBoundingClientRect().left && getComputedStyle(e).direction==='ltr';
    }""")
    assert page.locator('[data-block-op=block_topup], [data-page=invoice], [data-page=unit_save]').count() == 0
    search = page.locator('[data-block-unit-search]')
    search.fill('۹۹۹')
    assert page.locator('[data-block-op=block_payment] select[name=target]').input_value() == ''
    search.fill('۱')
    choices = page.get_by_role('group', name='نتایج جست‌وجوی واحد')
    assert choices.get_by_role('button').count() == 1
    search.press('Enter')
    assert not attempts and not writes
    choices.get_by_role('button').click()
    assert page.locator('[data-block-op=block_payment] select[name=target]').input_value() == 'inv'
    assert not attempts and not writes
    capture(page, 'block-manager-negative', width)
    form = page.locator('[data-block-op=block_expense]')
    form.locator('[name=title]').fill('تعمیر بلوک')
    form.locator('[name=amount]').fill('۲۰۰۰')
    page.context.set_offline(True)
    page.wait_for_function('navigator.onLine === false')
    form.locator('button').click()
    assert 'اینترنت' in form.inner_text()
    assert form.locator('[name=title]').input_value() == 'تعمیر بلوک'
    assert form.locator('[name=amount]').input_value() == '۲۰۰۰'
    assert not writes and not attempts
    page.context.set_offline(False)
    page.wait_for_function('navigator.onLine === true')
    form.locator('button').click()
    page.wait_for_function("document.querySelector('.ideal-block-balance bdi')?.textContent === '−۱۷٬۰۰۰'")
    assert len(writes) == len(attempts) == 1
    assert writes[0]['amount'] == 2000
    capture(page, 'block-manager-saved', width)
    page.close()
    print(f'{width}: RTL negative sign, scoped role, offline preservation and one expense write passed (mock API)')


def login_connectivity_acceptance(browser, width, height):
    """Check OTP and signout browser flow without sending real messages."""
    page = browser.new_page(viewport={'width': width, 'height': height}, locale='fa-IR', timezone_id='Asia/Tehran')
    page.on('pageerror', lambda error: issues.append(str(error)))
    sent, verified, signouts = [], [], []
    signed_in = False
    fixture = dict(id='qa-login', name='ساختمان آزمون ورود', canManage=True, units=[], floors=[], events=[])

    def route_login(route):
        nonlocal signed_in
        path = route.request.url.split('?')[0]
        if path == 'http://localhost/':
            extra = "verifyCode:'/verify',signout:'/signout'," + ("url:'/test',manager:false," if signed_in else "")
            return route.fulfill(content_type='text/html', body=shell.replace("requestCode:'/otp'", extra + "requestCode:'/otp'"))
        if path.endswith('/otp'):
            sent.append(route.request.post_data_json)
            return route.fulfill(json={'sent':True})
        if path.endswith('/verify'):
            verified.append(route.request.post_data_json)
            if verified[-1]['code'] != '123456':
                return route.fulfill(status=401, json={'message':'کد نامعتبر است.'})
            signed_in = True
            return route.fulfill(json={'verified':True})
        if path.endswith('/test'):
            assert signed_in and route.request.method == 'GET'
            return route.fulfill(json=[fixture])
        if path.endswith('/signout'):
            signouts.append(route.request.post_data_json)
            signed_in = False
            return route.fulfill(json={'saved':True})
        return local_only(route)

    page.route('**/*', route_login)
    page.goto('http://localhost/?ideal_app=1')
    page.get_by_label('شماره موبایل').fill('09000009999')
    page.get_by_role('button', name='دریافت کد در بله').click()
    code = page.get_by_label('کد ۶ رقمی بله')
    code.wait_for()
    assert page.locator('[data-page=otp-repeat]').is_disabled()
    code.fill('111111')
    page.context.set_offline(True)
    page.get_by_role('button', name='تأیید و ورود').click()
    assert code.input_value() == '111111' and not verified
    page.context.set_offline(False)
    page.get_by_role('button', name='تأیید و ورود').click()
    page.get_by_text('کد نامعتبر است.', exact=True).wait_for()
    assert code.input_value() == '111111' and len(verified) == 1
    code.fill('123456')
    page.get_by_role('button', name='تأیید و ورود').click()
    page.locator('.ideal-building-context').wait_for()
    assert len(sent) == 1 and len(verified) == 2
    signout = page.get_by_role('button', name='خروج از حساب')
    page.context.set_offline(True)
    signout.click()
    assert not signouts and page.locator('.ideal-building-context').count() == 1
    page.context.set_offline(False)
    signout.click()
    page.get_by_label('شماره موبایل').wait_for()
    assert len(signouts) == 1 and page.locator('.ideal-building-context').count() == 0
    page.close()
    print(f'{width}: OTP offline, invalid code, successful session and explicit signout passed')


def expense_connectivity_acceptance(browser, width, height):
    """Use Chromium's offline mode; a disconnected click must not send a write."""
    fixture = {'id': 'expense-test', 'name': 'ساختمان آزمون', 'canManage': True,
               'floors': [], 'units': [], 'events': []}
    attempts, writes = [], []
    page = browser.new_page(viewport={'width': width, 'height': height}, locale='fa-IR', timezone_id='Asia/Tehran')
    page.on('pageerror', lambda error: issues.append(str(error)))
    page.on('request', lambda request: attempts.append(request.url) if request.method == 'POST' else None)

    def expense_route(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:true,requestCode:'/otp'"))
        if route.request.url == 'http://localhost/test':
            if route.request.method == 'GET':
                return route.fulfill(json=[fixture])
            assert route.request.method == 'POST'
            entry = route.request.post_data_json
            writes.append(entry)
            fixture['events'].append({**entry, 'at': '2026-12-17T08:00:00Z'})
            return route.fulfill(json={'saved': True})
        return local_only(route)

    page.route('**/*', expense_route)
    page.goto('http://localhost/?ideal_app=1')
    page.locator('.ideal-building-context').wait_for()
    if not page.locator('[data-page=expense]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=expense]').first.click()
    form = page.locator('[data-expense-form]')
    title = form.get_by_label('عنوان', exact=True)
    amount = form.get_by_label('مبلغ به تومان')
    submit = form.get_by_role('button', name='ثبت هزینه')
    title.fill('سرویس آسانسور')
    amount.fill('۲۵۰٬۰۰۰')
    page.context.set_offline(True)
    page.wait_for_function('navigator.onLine === false')
    submit.click()
    notice = form.locator('[data-expense-connection-status]')
    assert 'اینترنت قطع است. هزینه هنوز ثبت نشده است.' in notice.inner_text()
    assert 'لطفاً دوباره سعی کنید' in notice.inner_text()
    assert notice.evaluate("(el)=>el.previousElementSibling?.matches('button:not([type]),button[type=submit]')")
    assert page.get_by_role('alert').inner_text() == ''
    assert title.input_value() == 'سرویس آسانسور' and amount.input_value() == '۲۵۰٬۰۰۰'
    assert submit.is_enabled() and not attempts and not writes
    capture(page, 'expense-offline', width)
    submit.click()
    assert not attempts and not writes
    page.context.set_offline(False)
    page.wait_for_function('navigator.onLine === true')
    assert not attempts and not writes and title.input_value() == 'سرویس آسانسور'
    submit.click()
    page.locator('[data-expense-form] [data-form-status=success]').wait_for()
    assert 'اطلاعات شما ثبت شد' in notice.inner_text()
    assert notice.evaluate("(el)=>el.previousElementSibling?.matches('button:not([type]),button[type=submit]')")
    page.wait_for_function("document.querySelector('[role=alert]')?.textContent === 'ثبت شد'")
    assert page.locator('[role=alert]').get_attribute('data-form-status') == 'success'
    assert len(attempts) == len(writes) == len(fixture['events']) == 1
    assert writes[0]['title'] == 'سرویس آسانسور' and writes[0]['amount'] == 250000
    page.close()
    print(f'{width}: offline expense form preserved; exactly one manual write after reconnection')




def ledger_paging_acceptance(browser):
    """Page mounted rows, but export the entire filtered financial dataset."""
    fixture = {'id':'large','name':'ساختمان بزرگ','canManage':True,'units':[],
               'events':[{'id':f'e{i}','type':'expense','title':('دسته الف' if i<60 else 'دسته ب')+f' {i}',
                          'fund':'default','amount':i+1,'at':'2026-03-22T08:00:00Z'} for i in range(75)]}
    page = browser.new_page(viewport={'width':390,'height':844}, locale='fa-IR', timezone_id='Asia/Tehran', accept_downloads=True)
    page.on('pageerror', lambda error: issues.append(str(error)))

    def manager_route(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:true,requestCode:'/otp'"))
        if route.request.url == 'http://localhost/test' and route.request.method == 'GET':
            return route.fulfill(json=[fixture])
        return local_only(route)

    page.route('**/*', manager_route)
    page.goto('http://localhost/?ideal_app=1')
    page.locator('.ideal-building-context').wait_for()
    if not page.locator('[data-page=cash_documents]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=cash_documents]').first.click()
    rows = page.locator('tr[data-ledger-id]')
    assert rows.count() == 50 and '۷۵' in page.locator('[data-ledger-count]').inner_text()
    search = page.locator('[data-ledger-filter=query]')
    search.fill('دسته الف')
    search.press('Tab')
    assert rows.count() == 50 and '۶۰' in page.locator('[data-ledger-count]').inner_text()
    page.locator('[data-page=ledger_next]').click()
    assert rows.count() == 10 and '۵۱' in page.locator('[data-ledger-count]').inner_text()
    assert page.locator('[data-page=ledger_next]').is_disabled()
    capture(page,'cash-documents-page2',390)
    with page.expect_download() as info:
        page.locator('[data-page=ledger_xlsx]').click()
    target = output / '390-cash-documents-all-filtered.xlsx'
    info.value.save_as(target)
    ns = {'s':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    with zipfile.ZipFile(target) as book:
        assert book.testzip() is None
        sheet = ET.fromstring(book.read('xl/worksheets/sheet1.xml'))
        assert len(sheet.findall('.//s:row',ns)) == 61
        values = [int(c.find('s:v',ns).text) for c in sheet.findall('.//s:c',ns)
                  if re.fullmatch(r'E[0-9]+',c.attrib['r']) and c.attrib.get('t') == 'n']
        assert sorted(values) == list(range(1,61))
    assert rows.count() == 10
    page.locator('[data-page=ledger_prev]').click()
    assert rows.count() == 50
    page.close()
    print('Large financial ledger: 50 mounted rows, 60 filtered results exported in one XLSX.')



def receipt_batch_acceptance(browser, width, height):
    """Download the actual template, fill its cells, and import a compressed XLSX."""
    fixture = {'id':'batch','name':'ساختمان آزمون دریافت','canManage':True,
               'units':[{'id':'u','number':'12','block':'A'},{'id':'v','number':'12','block':'B'},{'id':'w','number':'13'}],
               'events':[{'id':f'invoice{i}','type':'invoice','unit':unit,'role':role,
                          'number':i+1,'title':f'شارژ آزمایشی {i+1}','amount':100000,
                          'at':'2026-12-17T08:00:00Z'} for i,(unit,role) in enumerate([('u','resident'),('v','owner'),('w','resident')])]}
    page = browser.new_page(viewport={'width':width,'height':height}, locale='fa-IR', timezone_id='Asia/Tehran', accept_downloads=True)
    page.on('pageerror', lambda error: issues.append(str(error)))
    calls = []

    def manager_route(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:true,requestCode:'/otp'"))
        if route.request.url == 'http://localhost/test':
            if route.request.method == 'GET':
                return route.fulfill(json=[fixture])
            data = route.request.post_data_json
            calls.append(data)
            if data['type'] == 'receipt_batch_preview':
                entries = {e['id']:e for e in fixture['events'] if e['type']=='invoice'}
                units = {u['id']:u for u in fixture['units']}
                rows = []
                for row in data['rows']:
                    e = entries[row['target']]
                    u = units[e['unit']]
                    rows.append({**row,'number':e['number'],'unit':u['number'],'block':u.get('block',''),
                                 'floor':'','role':e['role'],'tenancy':'','invoice':e['title'],
                                 'due_before':e['amount'],'due_after':e['amount']-row['amount']})
                return route.fulfill(json={'rows':rows,'count':len(rows),'total':sum(r['amount'] for r in rows),
                                           'token':'QA-preview','fund_name':'صندوق اصلی'})
            assert data['type']=='receipt_batch_issue' and data['receipt_token']=='QA-preview'
            fixture['events'].extend({**row,'id':data['id'] if i==0 else 'payment2','type':'payment',
                                      'fund':data['fund'],'receipt_batch_id':data['id'],'number':4+i,
                                      'at':'2026-12-17T08:00:00Z'} for i,row in enumerate(data['rows']))
            return route.fulfill(json={'saved':True,'count':len(data['rows'])})
        return local_only(route)

    page.route('**/*', manager_route)
    page.goto('http://localhost/?ideal_app=1')
    page.locator('.ideal-building-context').wait_for()
    if not page.locator('[data-page=receipt_batch]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=receipt_batch]').first.click()
    capture(page,'receipt-batch-import',width)
    with page.expect_download() as info:
        page.locator('[data-page=receipt_batch_template]').click()
    template = output / f'{width}-receipt-template.xlsx'
    info.value.save_as(template)
    ns = {'s':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    prefix = '{'+ns['s']+'}'
    filled = output / f'{width}-receipt-filled.xlsx'
    with zipfile.ZipFile(template) as original, zipfile.ZipFile(filled,'w',compression=zipfile.ZIP_DEFLATED) as new:
        assert original.testzip() is None
        for part in original.namelist():
            contents = original.read(part)
            if part == 'xl/worksheets/sheet1.xml':
                sheet = ET.fromstring(contents)
                rows = sheet.findall('.//s:row',ns)
                assert len(rows) == 4
                for i, values in [(2,['۵۰٬۰۰۰','نقدی','۰۰۱','بابت شارژ']),
                                  (3,['۳۵۰۰۰','بانکی','B-002','تعمیر'])]:
                    for column,value in zip('BCDE',values):
                        cell = sheet.find(f'.//s:c[@r="{column}{i}"]',ns)
                        assert cell is not None
                        cell.set('t','inlineStr')
                        for child in list(cell):
                            cell.remove(child)
                        ET.SubElement(ET.SubElement(cell,prefix+'is'),prefix+'t').text=value
                contents = ET.tostring(sheet,encoding='utf-8',xml_declaration=True)
            new.writestr(part,contents)
    page.locator('[name=receipt_file]').set_input_files(str(filled))
    page.get_by_role('button',name='پیش‌نمایش دریافت‌ها').click()
    confirm = page.get_by_role('button',name='تأیید و ثبت گروهی دریافت')
    confirm.wait_for()
    assert len(calls)==1 and len(calls[0]['rows'])==2 and len(fixture['events'])==3
    assert calls[0]['rows'][0]['reference']=='001' and calls[0]['rows'][0]['amount']==50000
    assert '۸۵٬۰۰۰' in page.locator('[data-receipt-batch-total]').inner_text()
    assert page.locator('[data-receipt-batch-confirm] tbody tr').count()==2
    capture(page,'receipt-batch-preview',width)
    page.get_by_role('button',name='بازگشت و اصلاح').click()
    assert page.locator('[name=receipt_file]').evaluate('(el)=>el.files.length')==1
    page.get_by_role('button',name='پیش‌نمایش دریافت‌ها').click()
    confirm.wait_for()
    page.context.set_offline(True)
    page.wait_for_function('navigator.onLine === false')
    confirm.click()
    assert 'اینترنت قطع است' in page.locator('[data-receipt-batch-confirm] [data-form-status]').inner_text()
    assert len(calls)==2 and len(fixture['events'])==3
    page.context.set_offline(False)
    page.wait_for_function('navigator.onLine === true')
    confirm.click()
    page.wait_for_function("document.querySelector('[role=alert]')?.textContent === 'ثبت شد'")
    assert [c['type'] for c in calls]==['receipt_batch_preview','receipt_batch_preview','receipt_batch_issue']
    assert len(fixture['events'])==5
    page.close()
    print(f'{width}: filled compressed Excel imported, blank row skipped, preview and offline confirm verified.')


def slow_connection_acceptance(browser):
    """Use real HTTP, compressed static assets and Chrome network throttling.
    This is not a measurement of the production WordPress host or cache."""
    requests = []

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass

        def do_GET(self):
            path = self.path.split('?')[0].lstrip('/')
            if not path:
                body, content_type = shell.encode(), 'text/html; charset=utf-8'
            else:
                asset = (assets / path).resolve()
                if asset.parent != assets or not asset.is_file():
                    self.send_error(404)
                    return
                body = asset.read_bytes()
                content_type = mimetypes.guess_type(asset.name)[0] or 'application/octet-stream'
            compressed = not path or path.endswith(('.js', '.css', '.svg'))
            if compressed:
                body = gzip.compress(body)
            requests.append((path, len(body)))
            self.send_response(200)
            self.send_header('Content-Type', content_type)
            self.send_header('Content-Length', str(len(body)))
            if compressed:
                self.send_header('Content-Encoding', 'gzip')
            self.end_headers()
            self.wfile.write(body)

    server = ThreadingHTTPServer(('127.0.0.1', 0), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    context = browser.new_context(viewport={'width':390,'height':844}, locale='fa-IR', timezone_id='Asia/Tehran')
    # An explicit browser data-saver preference makes the artwork test stable
    # even if Chrome estimates its effective network type differently.
    context.add_init_script("Object.defineProperty(navigator,'connection',{value:{saveData:true,effectiveType:'2g'}})")
    page = context.new_page()
    page.on('pageerror', lambda error: issues.append(str(error)))
    cdp = context.new_cdp_session(page)
    cdp.send('Network.enable')
    cdp.send('Network.emulateNetworkConditions', {'offline':False,'latency':600,
             'downloadThroughput':50000,'uploadThroughput':20000,'connectionType':'cellular2g'})
    begin = time.monotonic()
    try:
        page.goto(f'http://127.0.0.1:{server.server_port}/?ideal_app=1', wait_until='domcontentloaded', timeout=45000)
        page.get_by_role('button', name='ورود مهمان').first.click(timeout=45000)
        page.locator('[data-page=building_open]').first.click(timeout=45000)
        page.locator('.ideal-emerald-dashboard').wait_for(timeout=45000)
        assert page.locator('#ideal-app').get_attribute('data-ideal-lite') is not None
        assert page.locator('.ideal-fund-card').is_visible()
        assert 'url(' not in page.locator('.ideal-emerald-welcome').evaluate('(el)=>getComputedStyle(el).backgroundImage')
        assert 'url(' not in page.locator('.ideal-fund-card').evaluate('(el)=>getComputedStyle(el).backgroundImage')
        assert not any(path in ('emerald-building.webp','emerald-safe.webp') for path, _ in requests)
        capture(page, 'dashboard-slow-data-saver', 390)
        report = {'profile':'400 kbps download / 600 ms latency, data saver',
                  'elapsedSeconds':round(time.monotonic()-begin,2),
                  'responses':requests, 'bytes':sum(size for _,size in requests)}
        (output / 'slow-connection.json').write_text(json.dumps(report, indent=2))
        print('Slow connection:',json.dumps(report))
    finally:
        context.close()
        server.shutdown()
        server.server_close()


def unit_directory_acceptance(browser, width, height):
    """Use actual downloads, synthetic contacts and no external network."""
    first = {
        'id': 'directory-a', 'name': 'ساختمان آزمون فهرست', 'canManage': True,
        'floors': [{'id': 'f1', 'name': 'اول'}, {'id': 'f2', 'name': 'دوم'}],
        'units': [
            {'id': 'u1', 'number': '1', 'block': 'A', 'floor': 'f1', 'area': 70, 'occupants': 2,
             'parking': 0, 'storage': 1, 'default_charge': 175000, 'owner_name': '=2+2',
             'owner_phone': '09120000000', 'tenant_name': 'مستأجر آزمایشی',
             'contact_history': [{'at': '2026-12-01T10:00:00Z', 'changes': {'owner_name': {
                 'before': 'مالک محرمانه قبلی', 'after': '=2+2'}}}]},
            {'id': 'u2', 'number': '1', 'block': 'B', 'floor': 'f1', 'area': 80, 'occupants': 0,
             'owner_name': 'مالک بلوک دیگر'},
            {'id': 'u3', 'number': '3', 'block': 'A', 'floor': 'f2', 'area': 90,
             'owner_name': 'مالک طبقه دیگر'},
        ] + [
            {'id': 'batch-'+str(i), 'number': str(100+i), 'block': 'B', 'floor': 'f2',
             'area': 90+i, 'occupants': 2, 'owner_name': 'مالک نمونه '+str(i),
             'owner_phone': '09120000000', 'parking': 1, 'storage': 0}
            for i in range(45)
        ], 'events': [
            {'id':'print-invoice','type':'invoice','number':41,'unit':'u1','role':'owner',
             'amount':123456,'title':'شارژ آزمایشی','at':'2026-12-01T10:00:00Z'},
            {'id':'print-payment','type':'payment','number':42,'target':'print-invoice',
             'amount':23456,'method':'cash','at':'2026-12-02T10:00:00Z'}
        ],
        'print_profile': {'issuer':'مدیر آزمایشی ساختمان','phone':'09120000000','footer':'نمونه گزارش آزمایشی'}
    }
    other = {'id': 'directory-b', 'name': 'ساختمان دیگر', 'canManage': True, 'floors': [],
             'units': [{'id': 'foreign', 'number': '9', 'area': 90, 'owner_name': 'مالک ساختمان دیگر'}],
             'events': []}
    requests = []
    owner_only = False
    def route_directory(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:false,requestCode:'/otp'"))
        if route.request.url.startswith('http://localhost/test'):
            requests.append(route.request.method)
            assert route.request.method == 'GET'
            if owner_only:
                return route.fulfill(json=[{**first, 'canManage': False,
                    'units': [{'id': 'u1', 'number': '1', 'area': 70, 'people': [], 'roles': ['owner']}]}])
            return route.fulfill(json=[first, other])
        return local_only(route)
    page = browser.new_page(viewport={'width': width, 'height': height}, locale='fa-IR',
                            timezone_id='Asia/Tehran', accept_downloads=True)
    page.on('pageerror', lambda error: issues.append(str(error)))
    page.route('**/*', route_directory)
    page.add_init_script("""(() => {
      window.directoryPdfLines=[];window.directoryPdfBounds=[];
      const draw=CanvasRenderingContext2D.prototype.fillText;
      CanvasRenderingContext2D.prototype.fillText=function(text,...args){
        window.directoryPdfLines.push(String(text));
        const [x,y]=args,transform=this.getTransform(),w=this.measureText(text).width;
        if(x-w < -1 || x>this.canvas.width/transform.a+1 || y<0 || y>this.canvas.height/transform.d-5)window.directoryPdfBounds.push(String(text));
        return draw.call(this,text,...args);
      };
    })()""")
    page.goto('http://localhost/?ideal_app=1')
    page.get_by_role('button', name=first['name'], exact=True).click()
    page.locator('.ideal-building-context').wait_for()
    if not page.locator('[data-page=units]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=units]').first.click()
    page.locator('[data-directory-block]').select_option('A')
    page.locator('[data-directory-floor]').select_option('f1')
    page.locator('[data-directory-occupancy]').select_option('occupied')
    assert page.locator('[data-directory-list]>details:not([hidden])').count() == 1
    capture(page, 'directory-export', width)
    initial_requests = list(requests)
    page.context.set_offline(True)
    ns = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    for private in [False, True]:
        if private:
            page.locator('[data-directory-contacts]').check()
            page.locator('[data-directory-charge]').check()
        with page.expect_download() as info:
            page.locator('[data-page=directory_xlsx]').click()
        target = output / f'{width}-unit-directory-{"contacts" if private else "basic"}.xlsx'
        info.value.save_as(target)
        assert info.value.suggested_filename.startswith('apartano-units-')
        with zipfile.ZipFile(target) as book:
            assert book.testzip() is None
            summary = ET.fromstring(book.read('xl/worksheets/sheet1.xml'))
            sheet = ET.fromstring(book.read('xl/worksheets/sheet2.xml'))
            assert len(sheet.findall('.//s:row', ns)) == 2
            assert 'ساختمان آزمون فهرست' in ''.join(summary.itertext())
            cells = {c.attrib['r']: c for c in sheet.findall('.//s:c', ns)}
            assert cells['A2'].attrib['t'] == 'inlineStr' and ''.join(cells['A2'].itertext()) == '1'
            assert cells['D2'].attrib['t'] == 'n' and cells['D2'].find('s:v', ns).text == '70'
            assert cells['G2'].attrib['t'] == 'n' and cells['G2'].find('s:v', ns).text == '0'
            contents = ''.join(sheet.itertext())
            assert all(value not in contents for value in ['مالک محرمانه قبلی','مالک بلوک دیگر','مالک طبقه دیگر','مالک ساختمان دیگر'])
            assert sheet.find('.//s:f', ns) is None
            if private:
                assert cells['I2'].attrib['t'] == 'inlineStr' and ''.join(cells['I2'].itertext()) == '=2+2'
                assert cells['J2'].attrib['t'] == 'inlineStr' and ''.join(cells['J2'].itertext()) == '09120000000'
                assert cells['M2'].attrib['t'] == 'n' and cells['M2'].find('s:v', ns).text == '175000'
                assert 'مستأجر آزمایشی' in contents
            else:
                assert len(cells) == 16 and '09120000000' not in contents and '=2+2' not in contents
                assert 'شارژ پیشنهادی' not in contents
    with page.expect_download() as info:
        page.locator('[data-page=directory_pdf]').click()
    target = output / f'{width}-unit-directory.pdf'
    info.value.save_as(target)
    pdf = target.read_bytes()
    assert pdf.startswith(b'%PDF-') and pdf.rstrip().endswith(b'%%EOF')
    xref = int(re.search(rb'startxref\s+(\d+)', pdf).group(1))
    assert pdf[xref:xref+4] == b'xref' and b'/Subtype /Image' in pdf
    lines = ' '.join(page.evaluate('window.directoryPdfLines'))
    assert '09120000000' in lines and '۱۷۵٬۰۰۰' in lines and 'مستأجر آزمایشی' in lines
    assert all(value not in lines for value in ['مالک محرمانه قبلی','مالک بلوک دیگر','مالک طبقه دیگر','مالک ساختمان دیگر'])
    page.locator('[data-directory-query]').fill('ناموجود')
    assert page.locator('[data-page=directory_xlsx]').is_disabled()
    assert page.locator('[data-page=directory_pdf]').is_disabled()
    assert requests == initial_requests
    if width == 1440:
        page.locator('[data-directory-query]').fill('')
        page.locator('[data-directory-block]').select_option('B')
        page.locator('[data-directory-floor]').select_option('f2')
        page.locator('[data-directory-occupancy]').select_option('')
        assert page.locator('[data-directory-list]>details:not([hidden])').count() == 45
        page.evaluate('window.directoryPdfLines=[]')
        with page.expect_download() as info:
            page.locator('[data-page=directory_pdf]').click()
        target = output / '1440-unit-directory-multipage.pdf'
        info.value.save_as(target)
        data = target.read_bytes()
        count = int(re.search(rb'/Type /Pages /Count (\d+)', data).group(1))
        assert count >= 2
        drawn = page.evaluate('window.directoryPdfLines')
        assert drawn.count('واحد') >= 3 and '144' in drawn and 'مالک نمونه 44' in ' '.join(drawn)
        assert 'مالک محرمانه قبلی' not in ' '.join(drawn)
        print('Graphical directory pagination:', count, 'pages, repeated table headers and last record')
    if not page.locator('[data-page=list]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=list]').first.click()
    invoice_card = page.locator('details:has([data-page=print][data-target=print-invoice])').first
    invoice_card.locator('summary').first.click()
    invoice_card.locator('[data-page=print][data-target=print-invoice]').click()
    for thermal in [False, True]:
        if thermal:
            page.locator('[data-page=print_thermal]').click()
        paper = page.locator('article.ideal-print')
        assert paper.locator('.ideal-document-balance').inner_text().find('۱۰۰٬۰۰۰') >= 0
        capture(page, 'invoice-thermal-graphic' if thermal else 'invoice-a4-graphic', width)
        page.evaluate('window.directoryPdfLines=[]')
        with page.expect_download() as info:
            page.locator('[data-page=download_pdf]').click()
        target = output / f'{width}-invoice-{"thermal" if thermal else "a4"}-graphic.pdf'
        info.value.save_as(target)
        data = target.read_bytes()
        assert data.startswith(b'%PDF-') and data.rstrip().endswith(b'%%EOF')
        assert (b'/MediaBox [0 0 226.77 566.93]' if thermal else b'/MediaBox [0 0 595.28 841.89]') in data
        drawn = ' '.join(page.evaluate('window.directoryPdfLines'))
        assert all(v in drawn for v in ['۱۲۳٬۴۵۶','۲۳٬۴۵۶','۱۰۰٬۰۰۰','QR صورتحساب','مدیر آزمایشی ساختمان'])
        assert ('محل مهر ساختمان' in drawn) == (not thermal)
        assert ('محل امضای صادرکننده' in drawn) == (not thermal)
    assert requests == initial_requests
    assert page.evaluate('window.directoryPdfBounds') == []
    page.close()
    owner_only = True
    owner = browser.new_page(viewport={'width': width, 'height': height}, locale='fa-IR', timezone_id='Asia/Tehran')
    owner.route('**/*', route_directory)
    owner.goto('http://localhost/?ideal_app=1')
    owner.locator('.ideal-building-context').wait_for()
    if not owner.locator('[data-page=units]').first.is_visible():
        owner.locator('[data-page=menu_toggle]').click()
    owner.locator('[data-page=units]').first.click()
    assert owner.locator('[data-unit-directory-export]').count() == 0
    assert owner.locator('[data-page=directory_xlsx]').count() == 0
    owner.close()
    print('Unit directory downloads verified:', width, 'XLSX/PDF, filtered scope, text phone/formula, private opt-in, owner exclusion')


def workspace_dialog_acceptance(browser, width, height):
    """Native dialog geometry, touch controls, offline draft, and in-place refresh."""
    fixture = {'id': 'dialog-test', 'name': 'ساختمان آزمون', 'canManage': True,
               'floors': [{'id': 'f', 'name': 'اول'}],
               'units': [{'id': 'u1', 'number': '12', 'area': 80, 'floor': 'f', 'occupants': 1}],
               'events': [{'id':'check-old','type':'check_create','direction':'issued','reference':'QA-OLD','bank':'بانک آزمون','party':'طرف حساب','fund':'default','due':'2026-12-22','amount':5000,'target':'','at':'2026-12-21T09:00:00Z'}], 'structure_receipts': [],
               'tenancy_periods': [{'id':'period-old','unit':'u1','role':'resident','start':'2026-01-01','end':'','phone':'09000000003'}],
               'notifications': [{'id':'notice','title':'اعلان تست','at':'2026-12-21T08:00:00Z','page':'home','target':'','read':False}],
               'payment_receipts': [{'id':'r1','unit':'u1','target':'i1','amount':50000,'reference':'1200','at':'2026-12-21T08:00:00Z','status':'pending'}, {'id':'r2','unit':'u1','target':'i2','amount':70000,'reference':'1300','at':'2026-12-21T08:00:00Z','status':'pending'}],
               'messages': [{'id': 'thread', 'unit': 'u1', 'role': 'owner', 'member': '09000000003', 'active': True, 'unread': 0,
                             'messages': [{'id':'old','body':'پیام نمونه','side':'manager','at':'2026-12-21T08:00:00Z'}]}]}
    writes = []
    recovery = {'fail_next_read': False, 'failed_reads': 0}
    page = browser.new_page(viewport={'width': width, 'height': height}, locale='fa-IR', timezone_id='Asia/Tehran')
    page.on('pageerror', lambda error: issues.append(str(error)))

    def dialog_route(route):
        if route.request.url == 'http://localhost/?ideal_app=1':
            return route.fulfill(content_type='text/html', body=shell.replace(
                "requestCode:'/otp'", "url:'/test',manager:true,requestCode:'/otp'"))
        if route.request.url == 'http://localhost/test':
            if route.request.method == 'GET':
                if recovery['fail_next_read']:
                    recovery['fail_next_read'] = False
                    recovery['failed_reads'] += 1
                    return route.abort('failed')
                return route.fulfill(json=[fixture])
            entry = route.request.post_data_json
            writes.append(entry)
            if entry['type'] == 'unit_save':
                if entry['target'] == 'u1':
                    fixture['units'][0]['area'] = entry['area']
                else:
                    assert entry['target'] == ''
                    fixture['units'].append({'id':entry['id'], 'number':entry['title'], 'area':entry['area'], 'floor':entry['floor'], 'occupants':entry.get('occupants',0)})
                fixture['structure_receipts'].append({'id': entry['id'], 'type': entry['type'], 'target': entry['target'] or entry['id']})
            elif entry['type'] == 'building_save':
                assert entry['target'] == fixture['id'] and entry['previous_title'] == fixture['name']
                fixture['name'] = entry['title']
                fixture['structure_receipts'].append({'id':entry['id'], 'type':entry['type'], 'target':entry['target']})
            elif entry['type'] == 'floor_save':
                assert entry['target'] == ''
                fixture['floors'].append({'id':entry['id'], 'name':entry['title']})
                fixture['structure_receipts'].append({'id':entry['id'], 'type':entry['type'], 'target':entry['id']})
                # Simulate the write completing before a lost response.
                return route.abort('failed')
            elif entry['type'] == 'space_save':
                assert entry['days'] and isinstance(entry['active'], bool)
                event = dict(entry, space_id=entry['target'] or entry['id'], at='2026-12-21T09:00:00Z', number=len(fixture['events'])+1)
                del event['target']
                fixture['events'].append(event)
                return route.abort('failed')
            elif entry['type'] == 'reminder_settings':
                fixture['reminder_days'] = int(entry['days'])
                fixture['structure_receipts'].append({'id':entry['id'],'type':entry['type'],'target':entry['id']})
                return route.abort('failed')
            elif entry['type'] == 'notice_read':
                assert entry['target'] == 'notice'
                fixture['notifications'][0]['read'] = True
            elif entry['type'] in ('receipt_approve','receipt_reject'):
                receipt = next(r for r in fixture['payment_receipts'] if r['id'] == entry['target'])
                assert receipt['status'] == 'pending'
                receipt['status'] = 'approved' if entry['type'] == 'receipt_approve' else 'rejected'
                fixture['structure_receipts'].append({'id': entry['id'], 'type': entry['type'], 'target': entry['target']})
                if entry['type'] == 'receipt_approve':
                    # Server committed the operation but the browser receives neither
                    # the write response nor the first authorized read.
                    recovery['fail_next_read'] = True
                    return route.abort('failed')
            elif entry['type'] == 'print_profile_save':
                assert 'target' not in entry
                fixture['print_profile'] = {key: entry[key] for key in ('issuer', 'address', 'registration', 'phone', 'footer')}
                fixture['structure_receipts'].append({'id': entry['id'], 'type': entry['type'], 'target': entry['id']})
            elif entry['type'] == 'check_create':
                assert entry['direction'] == 'received' and 'target' not in entry and entry['due'] == '2026-12-22'
                fixture['events'].append(dict(entry, target='', at='2026-12-21T09:00:00Z', number=len(fixture['events'])+1))
                fixture['structure_receipts'].append({'id':entry['id'],'type':entry['type'],'target':entry['id']})
            elif entry['type'] in ('check_clear','check_return'):
                check = next(c for c in fixture['events'] if c['id']==entry['target'] and c['type']=='check_create')
                event = {'id':entry['id'],'type':'check_return' if entry['type']=='check_return' else 'payment','check_id':check['id'],'at':'2026-12-21T09:00:00Z','number':len(fixture['events'])+1}
                if entry['type']=='check_clear':
                    event.update({'fund':check['fund'],'amount':check['amount'],'target':'','check_independent':True,'method':'bank','reference':'CHECK-'+check['id'],'title':'وصول چک مستقل'})
                fixture['events'].append(event)
                fixture['structure_receipts'].append({'id':entry['id'],'type':entry['type'],'target':entry['target']})
                if entry['type']=='check_clear':
                    recovery['fail_next_read'] = True
                    return route.abort('failed')
            elif entry['type'] in ('fund_create','fund_transfer'):
                assert 'target' not in entry
                fixture['events'].append(dict(entry, at='2026-12-21T09:00:00Z', number=len(fixture['events'])+1))
                fixture['structure_receipts'].append({'id': entry['id'], 'type': entry['type'], 'target': entry['id']})
                if entry['type'] == 'fund_transfer':
                    recovery['fail_next_read'] = True
                    return route.abort('failed')
            elif entry['type'] == 'fund_reconcile':
                assert 'target' not in entry and entry['fund'] == 'default'
                fixture['events'].append({'id':entry['id'], 'type':entry['type'], 'fund':entry['fund'],
                    'actual':entry['actual'], 'expected':0, 'difference':entry['actual'], 'reason':entry['reason'],
                    'at':'2026-12-21T09:00:00Z', 'number':1})
                fixture['structure_receipts'].append({'id': entry['id'], 'type': entry['type'], 'target': entry['id']})
                # Exact acknowledgment and event in the next authorized read prove that the write was accepted.
                return route.abort('failed')
            elif entry['type'] == 'membership':
                assert entry['unit'] == 'u1' and entry['role'] == 'owner' and entry['grant'] is True
                fixture['structure_receipts'].append({'id':entry['id'], 'type':entry['type'], 'target':entry['id']})
                return route.fulfill(json={'saved':True,'invite':'http://localhost/?ideal_app=1#invite=synthetic-fixture'})
            elif entry['type'] == 'tenancy_change':
                assert entry['unit'] == 'u1' and entry['role'] == 'resident'
                fixture['tenancy_periods'][0]['end'] = '2026-12-22'
                fixture['tenancy_periods'].append({'id':entry['id'],'unit':'u1','role':'resident','start':'2026-12-22','end':'','phone':entry['member']})
                fixture['structure_receipts'].append({'id':entry['id'], 'type':entry['type'], 'target':entry['id']})
                # An acknowledged lost response cannot recover the one-time invite.
                return route.abort('failed')
            else:
                assert entry['type'] == 'message_send' and entry['target'] == 'thread'
                fixture['messages'][0]['messages'].append({'id':entry['id'],'body':entry['body'],'side':'manager','at':'2026-12-21T09:00:00Z'})
            return route.fulfill(json={'saved': True})
        return local_only(route)

    page.route('**/*', dialog_route)
    page.goto('http://localhost/?ideal_app=1')
    page.locator('.ideal-building-context').wait_for()
    if not page.locator('[data-page=units]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=units]').first.click()
    page.locator('[data-directory-query]').fill('12')
    page.evaluate("window.dialogList=document.querySelector('[data-directory-list]');window.dialogHeader=document.querySelector('.ideal-workspace-header')")
    card = page.locator('[data-directory-unit=u1]')
    card.locator(':scope > summary').click()
    card.locator('[data-page=unit_save]').click()
    dialog = page.get_by_role('dialog')
    dialog.wait_for()
    assert dialog.evaluate("(d)=>d.matches(':modal')")
    assert page.evaluate("window.dialogHeader.hasAttribute('inert')")
    assert page.evaluate("document.activeElement.id === 'ideal-dialog-title'")
    bounds = dialog.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1
    assert bounds['y'] + bounds['height'] <= height + 1
    if width <= 600:
        assert abs(bounds['y'] + bounds['height'] - height) <= 2
        assert abs(bounds['width'] - width) <= 2
    else:
        assert abs(bounds['x'] + bounds['width']/2 - width/2) <= 2, (width, bounds)
    assert dialog.evaluate("(d)=>d.scrollWidth <= d.clientWidth + 1")
    assert dialog.locator('[data-dialog-close]').bounding_box()['height'] >= 44
    assert dialog.locator('.ideal-dialog-body').evaluate("(el)=>el.scrollHeight >= el.clientHeight")
    field = dialog.get_by_label('متراژ')
    field.fill('۹۵')
    page.context.set_offline(True)
    page.wait_for_function('navigator.onLine === false')
    dialog.get_by_role('button', name='ذخیره').click()
    dialog.get_by_text('اینترنت قطع است.', exact=False).wait_for()
    assert field.input_value() == '۹۵' and not writes
    page.evaluate('document.fonts.ready')
    page.screenshot(path=output / f'{width}-edit-dialog-offline.png', animations='disabled')
    page.context.set_offline(False)
    page.wait_for_function('navigator.onLine === true')
    assert not writes
    dialog.get_by_role('button', name='ذخیره').click()
    dialog.wait_for(state='detached')
    assert len(writes) == 1 and writes[0]['area'] == 95
    assert page.evaluate("window.dialogList===document.querySelector('[data-directory-list]') && window.dialogHeader===document.querySelector('.ideal-workspace-header')")
    assert page.locator('[data-directory-query]').input_value() == '12'
    assert '95' in card.locator(':scope > summary').inner_text()
    assert card.get_attribute('open') is not None
    assert page.evaluate("document.activeElement.dataset.page === 'unit_save' && !window.dialogHeader.hasAttribute('inert')")
    assert page.locator('[role=alert]').inner_text() == 'ثبت شد'
    if not page.locator('[data-page=unit_receipt]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=unit_receipt]').first.click()
    page.locator('[data-direct-unit-search]').fill('۱۲ اول')
    choices = page.get_by_role('group', name='نتایج جست‌وجوی واحد')
    choices.wait_for()
    assert choices.get_by_role('button').count() == 1
    choices.get_by_role('button').click()
    assert page.locator('[data-unit-receipt] select[name=unit]').input_value() == 'u1'
    assert len(writes) == 1
    if not page.locator('[data-page=messages]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=messages]').first.click()
    thread = page.locator('[data-message-list] details').first
    thread.locator(':scope > summary').click()
    page.evaluate("window.dialogMessageList=document.querySelector('[data-message-list]')")
    thread.locator('[data-page=message_thread]').click()
    chat = page.get_by_role('dialog')
    chat.get_by_label('متن پیام').fill('پیام آزمایشی تازه')
    chat.get_by_role('button', name='ارسال پیام').click()
    chat.get_by_text('پیام شما ارسال شد.').wait_for()
    assert chat.get_by_label('متن پیام').input_value() == ''
    assert page.evaluate("window.dialogMessageList===document.querySelector('[data-message-list]')")
    assert 'پیام آزمایشی تازه' in page.locator('[data-message-list]').inner_text()
    assert len(writes) == 2
    page.screenshot(path=output / f'{width}-message-dialog.png', animations='disabled')
    chat.get_by_role('button', name='بستن پنجره').click()
    chat.wait_for(state='detached')
    page.locator('.ideal-header-alerts').click()
    notice = page.locator('[data-notice-id=notice]')
    notice.wait_for()
    notice.locator(':scope > summary').click()
    page.evaluate("window.noticeList=document.querySelector('[data-notice-list]');window.noticeHeader=document.querySelector('.ideal-header-alerts')")
    notice.locator('[data-page=notice_detail]').click()
    notice_dialog = page.get_by_role('dialog')
    notice_dialog.get_by_role('button', name='علامت‌گذاری خوانده‌شده').click()
    notice_dialog.get_by_text('وضعیت خواندن ثبت شد.').wait_for()
    assert len(writes) == 3
    assert page.evaluate("window.noticeList===document.querySelector('[data-notice-list]') && window.noticeHeader===document.querySelector('.ideal-header-alerts')")
    assert page.locator('[data-notice-count]').inner_text().endswith('۰')
    assert notice_dialog.get_by_role('button', name='علامت‌گذاری خوانده‌شده').count() == 0
    page.screenshot(path=output / f'{width}-notice-dialog.png', animations='disabled')
    notice_dialog.get_by_role('button', name='رفتن به بخش مرتبط').click()
    notice_dialog.wait_for(state='detached')
    if not page.locator('[data-page=payment_receipts]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=payment_receipts]').first.click()
    first_receipt = page.locator('[data-payment-receipt=r1]')
    first_receipt.locator(':scope > summary').click()
    page.evaluate("window.receiptList=document.querySelector('[data-payment-receipt-list]')")
    first_receipt.locator('[data-page=receipt_approve]').click()
    review = page.get_by_role('dialog')
    review.get_by_label('صندوق دریافت').wait_for()
    assert len(writes) == 3
    page.screenshot(path=output / f'{width}-receipt-dialog.png', animations='disabled')
    review.get_by_role('button', name='تأیید نهایی و ثبت دریافت').click()
    review.get_by_text('اینترنت', exact=False).wait_for()
    assert len(writes) == 4 and recovery['failed_reads'] == 1
    assert first_receipt.locator('[data-status=pending]').count() == 1
    assert review.get_by_label('صندوق دریافت').input_value() == 'default'
    review.get_by_role('button', name='تأیید نهایی و ثبت دریافت').click()
    review.wait_for(state='detached')
    assert len(writes) == 4
    assert first_receipt.locator('[data-status=approved]').count() == 1
    assert page.evaluate("window.receiptList===document.querySelector('[data-payment-receipt-list]')")
    assert page.evaluate("document.activeElement===document.querySelector('[data-payment-receipt=r1] > summary')")
    second_receipt = page.locator('[data-payment-receipt=r2]')
    second_receipt.locator(':scope > summary').click()
    second_receipt.locator('[data-page=receipt_reject]').click()
    page.get_by_role('dialog').get_by_role('button', name='رد نهایی رسید').click()
    page.get_by_role('dialog').wait_for(state='detached')
    assert second_receipt.locator('[data-status=rejected]').count() == 1
    assert len(writes) == 5
    if not page.locator('[data-page=reports]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=reports]').first.click()
    qr = page.locator('[name=qr]')
    qr.fill('APARTANO:example')
    page.evaluate("window.profileSummary=document.querySelector('[data-print-profile-summary]');window.qrField=document.querySelector('[name=qr]');window.profileHeader=document.querySelector('.ideal-workspace-header')")
    page.locator('[data-page=print_profile_save]').click()
    profile = page.get_by_role('dialog')
    profile.get_by_label('نام مدیر یا صادرکننده').fill('مدیر آزمون')
    bounds = profile.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-print-profile-dialog.png', animations='disabled')
    profile.get_by_role('button', name='ذخیره تنظیمات چاپ').click()
    profile.wait_for(state='detached')
    assert len(writes) == 6 and writes[-1]['issuer'] == 'مدیر آزمون'
    assert page.locator('[data-print-profile-summary]').inner_text() == 'صادرکننده: مدیر آزمون'
    assert qr.input_value() == 'APARTANO:example'
    assert page.evaluate("window.profileSummary===document.querySelector('[data-print-profile-summary]') && window.qrField===document.querySelector('[name=qr]') && window.profileHeader===document.querySelector('.ideal-workspace-header') && document.activeElement===document.querySelector('[data-page=print_profile_save]')")
    if not page.locator('[data-page=funds]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=funds]').first.click()
    balances = page.locator('[data-fund-section=balances]')
    balances.locator('details').first.locator('summary').click()
    total_before = page.locator('[data-fund-total]').inner_text()
    page.evaluate("window.fundBalances=document.querySelector('[data-fund-section=balances]');window.fundHistory=document.querySelector('[data-fund-section=reconciliations]');window.fundHeader=document.querySelector('.ideal-workspace-header')")
    page.locator('[data-page=fund_reconcile]').click()
    fund = page.get_by_role('dialog')
    fund.get_by_label('موجودی واقعی به تومان').fill('-۱۰۰۰')
    fund.get_by_label('توضیح مغایرت').fill('بررسی بانک')
    bounds = fund.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-fund-reconciliation-dialog.png', animations='disabled')
    fund.get_by_role('button', name='ثبت تطبیق حساب').click()
    fund.wait_for(state='detached')
    assert len(writes) == 7 and writes[-1]['actual'] == -1000
    assert page.locator('[data-fund-total]').inner_text() == total_before
    assert balances.locator('details').first.get_attribute('open') is not None
    history = page.locator('[data-fund-section=reconciliations]')
    assert history.locator('[data-fund-record]').count() == 1
    assert page.evaluate("document.activeElement===document.querySelector('[data-page=fund_reconcile]')")
    history.locator('summary').click()
    assert 'بررسی بانک' in history.inner_text()
    assert page.evaluate("window.fundBalances===document.querySelector('[data-fund-section=balances]') && window.fundHistory===document.querySelector('[data-fund-section=reconciliations]') && window.fundHeader===document.querySelector('.ideal-workspace-header')")
    if not page.locator('[data-page=units]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=units]').first.click()
    page.locator('[data-directory-query]').fill('12')
    page.locator('[data-property-floor=f] > summary').click()
    page.evaluate("window.structureList=document.querySelector('[data-directory-list]');window.structureSetup=document.querySelector('[data-property-setup]');window.structureHeader=document.querySelector('.ideal-workspace-header');window.structureContext=document.querySelector('.ideal-building-context > strong')")
    page.locator('[data-page=building_save]').click()
    rename = page.get_by_role('dialog')
    rename.get_by_label('نام ساختمان').fill('ساختمان به‌روز')
    rename.get_by_role('button', name='ذخیره').click()
    rename.wait_for(state='detached')
    assert len(writes) == 8
    assert page.locator('.ideal-building-context > strong').inner_text() == 'ساختمان به‌روز'
    page.locator('[data-page=floor_save][data-target=""]').click()
    floor = page.get_by_role('dialog')
    floor.get_by_role('heading', name='افزودن طبقه').wait_for()
    floor.get_by_label('عنوان طبقه').fill('طبقه دوم')
    bounds = floor.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-add-floor-dialog.png', animations='disabled')
    floor.get_by_role('button', name='ذخیره').click()
    floor.wait_for(state='detached')
    assert len(writes) == 9
    floor_id = writes[-1]['id']
    assert page.locator(f'[data-property-floor="{floor_id}"] > summary').inner_text() == 'طبقه دوم'
    assert page.locator('[data-property-floor=f]').get_attribute('open') is not None
    assert page.evaluate("document.activeElement.dataset.page==='floor_save' && document.activeElement.dataset.target===''")
    add_unit = page.locator('[data-page=unit_save][data-target=""]')
    if width >= 1050:
        nav_bounds = page.locator('#ideal-feature-menu').bounding_box()
        button_bounds = add_unit.bounding_box()
        assert button_bounds['x'] + button_bounds['width'] <= nav_bounds['x'] + 1, (nav_bounds, button_bounds)
    add_unit.click()
    unit = page.get_by_role('dialog')
    unit.get_by_role('heading', name='افزودن واحد').wait_for()
    unit.get_by_label('شماره واحد').fill('۱۳')
    unit.get_by_label('طبقه').select_option(floor_id)
    unit.get_by_label('متراژ').fill('۹۰')
    bounds = unit.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-add-unit-dialog.png', animations='disabled')
    unit.get_by_role('button', name='ذخیره').click()
    unit.wait_for(state='detached')
    assert len(writes) == 10 and writes[-1]['floor'] == floor_id
    assert page.locator('[data-directory-query]').input_value() == '12'
    assert page.evaluate("window.structureList===document.querySelector('[data-directory-list]') && window.structureSetup===document.querySelector('[data-property-setup]') && window.structureHeader===document.querySelector('.ideal-workspace-header') && window.structureContext===document.querySelector('.ideal-building-context > strong')")
    assert page.evaluate("document.activeElement.dataset.page==='unit_save' && document.activeElement.dataset.target===''")
    page.locator('[data-directory-query]').fill('13')
    assert page.locator(f'[data-directory-unit="{writes[-1]["id"]}"]').count() == 1
    assert page.locator('[data-directory-floor] option').filter(has_text='طبقه دوم').count() == 1
    page.locator('[data-page=membership][data-target=""]').click()
    access = page.get_by_role('dialog')
    access.locator('[data-direct-unit-search]').fill('۱۲ اول')
    choices = access.get_by_role('group', name='نتایج جست‌وجوی واحد')
    assert choices.get_by_role('button').count() == 1
    choices.get_by_role('button').click()
    assert access.locator('[name=unit]').input_value() == 'u1'
    access.get_by_label('شماره موبایل').fill('۰۹۰۰۰۰۰۰۰۰۵')
    bounds = access.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-access-dialog.png', animations='disabled')
    access.get_by_role('button', name='ثبت',exact=True).click()
    field = access.get_by_label('پیوند دعوت')
    field.wait_for()
    assert field.input_value() == 'http://localhost/?ideal_app=1#invite=synthetic-fixture'
    assert len(writes) == 11
    assert page.locator('[data-directory-query]').input_value() == '13'
    assert page.evaluate("window.structureList===document.querySelector('[data-directory-list]') && window.structureHeader===document.querySelector('.ideal-workspace-header')")
    assert 'synthetic-fixture' not in page.locator('[role=alert]').inner_text()
    access.locator('[data-dialog-close]').first.click()
    access.wait_for(state='detached')
    assert page.locator('[value*="synthetic-fixture"]').count() == 0
    assert page.evaluate("document.activeElement.dataset.page==='membership' && document.activeElement.dataset.target===''")
    page.locator('[data-directory-query]').fill('12')
    card = page.locator('[data-directory-unit=u1]')
    card.locator(':scope > summary').click()
    card.locator('[data-page=tenancies]').click()
    periods = page.locator('[data-tenancy-list]')
    periods.locator('[data-tenancy-period=period-old] > summary').click()
    page.evaluate("window.tenancyList=document.querySelector('[data-tenancy-list]');window.tenancyHeader=document.querySelector('.ideal-workspace-header')")
    page.locator('[data-page=tenancy_change][data-target=u1]').click()
    tenancy = page.get_by_role('dialog')
    assert tenancy.locator('[name=unit]').input_value() == 'u1'
    tenancy.locator('[name=member]').fill('09000000006')
    bounds = tenancy.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-tenancy-dialog.png', animations='disabled')
    page.once('dialog', lambda d: d.accept())
    tenancy.get_by_role('button', name='ثبت نهایی تغییر دوره').click()
    tenancy.get_by_text('امکان بازیابی همان پیوند وجود ندارد', exact=False).wait_for()
    assert len(writes) == 12
    assert tenancy.get_by_label('پیوند دعوت').count() == 0
    assert periods.locator('[data-tenancy-period=period-old]').get_attribute('open') is not None
    assert 'پایان‌یافته' in periods.locator('[data-tenancy-period=period-old] > summary').inner_text()
    assert periods.locator(f'[data-tenancy-period="{writes[-1]["id"]}"]').count() == 1
    assert page.evaluate("window.tenancyList===document.querySelector('[data-tenancy-list]') && window.tenancyHeader===document.querySelector('.ideal-workspace-header')")
    tenancy.locator('[data-dialog-close]').first.click()
    tenancy.wait_for(state='detached')
    assert page.evaluate("document.activeElement.dataset.page==='tenancy_change' && document.activeElement.dataset.target==='u1'")
    if not page.locator('[data-page=funds]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=funds]').first.click()
    page.evaluate("window.fundBase=document.querySelector('[data-fund-section=balances]');window.transferHistory=document.querySelector('[data-fund-section=transfers]');window.fundHeader=document.querySelector('.ideal-workspace-header')")
    page.locator('[data-fund-record=default] > summary').click()
    page.locator('[data-page=fund_create]').click()
    create = page.get_by_role('dialog')
    create.get_by_label('نام صندوق').fill('بانک آزمون')
    create.get_by_label('نوع').select_option('bank')
    create.get_by_label('مانده اولیه (تومان)').fill('۷۵۰۰۰')
    bounds = create.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-fund-create-dialog.png', animations='disabled')
    create.get_by_role('button', name='ایجاد صندوق').click()
    create.wait_for(state='detached')
    assert len(writes) == 13 and writes[-1]['amount'] == 75000
    bank_id = writes[-1]['id']
    assert '۷۵٬۰۰۰' in page.locator(f'[data-fund-record="{bank_id}"] > summary').inner_text()
    assert page.locator('[data-fund-record=default]').get_attribute('open') is not None
    assert page.evaluate("document.activeElement.dataset.page==='fund_create'")
    before_total = page.locator('[data-fund-total]').inner_text()
    page.locator('[data-page=fund_transfer]').click()
    transfer = page.get_by_role('dialog')
    transfer.get_by_label('صندوق مبدا').select_option(bank_id)
    transfer.get_by_label('صندوق مقصد').select_option('default')
    transfer.get_by_label('مبلغ به تومان').fill('۲۵۰۰۰')
    transfer.get_by_label('توضیح').fill('انتقال آزمون')
    bounds = transfer.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-fund-transfer-dialog.png', animations='disabled')
    transfer.get_by_role('button', name='ثبت انتقال وجه').click()
    transfer.get_by_text('اینترنت', exact=False).wait_for()
    assert len(writes) == 14 and transfer.get_by_label('مبلغ به تومان').input_value() == '۲۵۰۰۰'
    assert page.locator('[data-fund-section=transfers] [data-fund-record]').count() == 0
    transfer.get_by_role('button', name='ثبت انتقال وجه').click()
    transfer.wait_for(state='detached')
    assert len(writes) == 14
    assert page.locator('[data-fund-total]').inner_text() == before_total
    assert '۵۰٬۰۰۰' in page.locator(f'[data-fund-record="{bank_id}"] > summary').inner_text()
    assert page.locator('[data-fund-record=default]').get_attribute('open') is not None
    assert page.locator('[data-fund-section=transfers] [data-fund-record]').count() == 1
    assert page.evaluate("window.fundBase===document.querySelector('[data-fund-section=balances]') && window.transferHistory===document.querySelector('[data-fund-section=transfers]') && window.fundHeader===document.querySelector('.ideal-workspace-header') && document.activeElement.dataset.page==='fund_transfer'")
    if not page.locator('[data-page=checks]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=checks]').first.click()
    page.evaluate("window.checkList=document.querySelector('[data-check-list]');window.checkSettings=document.querySelector('.ideal-check-reminder-settings');window.checkHeader=document.querySelector('.ideal-workspace-header')")
    page.locator('[data-check-record=check-old] > summary').click()
    page.locator('[data-page=check_create]').click()
    check = page.get_by_role('dialog')
    assert check.locator('[name=target]').input_value() == '' and check.locator('[name=target]').get_attribute('required') is None
    check.get_by_label('شماره چک').fill('QA-INDEPENDENT')
    check.locator('[name=bank]').fill('بانک آزمون')
    check.get_by_label('طرف حساب').fill('حامی ساختمان')
    check.get_by_label('سررسید (شمسی)').fill('۱۴۰۵/۱۰/۰۱')
    check.get_by_label('مبلغ به تومان').fill('۳۰۰۰۰')
    bounds = check.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-check-create-dialog.png', animations='disabled')
    check.get_by_role('button', name='ثبت چک', exact=True).click()
    check.wait_for(state='detached')
    assert len(writes) == 15
    check_id = writes[-1]['id']
    card = page.locator(f'[data-check-record="{check_id}"]')
    card.locator('summary').click()
    assert 'دریافت مستقل، بدون صورتحساب' in card.inner_text()
    card.locator('[data-page=check_clear]').click()
    clear = page.get_by_role('dialog')
    assert 'دریافت مستقل در صندوق' in clear.inner_text()
    bounds = clear.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    page.screenshot(path=output / f'{width}-check-clear-dialog.png', animations='disabled')
    clear.get_by_role('button', name='تأیید نهایی وصول / پرداخت').click()
    clear.get_by_text('اینترنت', exact=False).wait_for()
    assert len(writes) == 16 and 'در انتظار وصول' in card.inner_text()
    clear.get_by_role('button', name='تأیید نهایی وصول / پرداخت').click()
    clear.wait_for(state='detached')
    assert len(writes) == 16 and 'وصول شده' in card.inner_text()
    assert card.locator('[data-page=check_return]').count() == 0
    assert page.evaluate("(id)=>document.activeElement===Array.from(document.querySelectorAll('[data-check-record]')).find(n=>n.dataset.checkRecord===id).querySelector('summary')",check_id)
    old = page.locator('[data-check-record=check-old]')
    assert old.get_attribute('open') is not None
    old.locator('[data-page=check_return]').click()
    returned = page.get_by_role('dialog')
    page.screenshot(path=output / f'{width}-check-return-dialog.png', animations='disabled')
    returned.get_by_role('button', name='تأیید نهایی برگشت').click()
    returned.wait_for(state='detached')
    assert len(writes) == 17 and 'برگشت خورده' in old.inner_text()
    assert page.evaluate("window.checkList===document.querySelector('[data-check-list]') && window.checkSettings===document.querySelector('.ideal-check-reminder-settings') && window.checkHeader===document.querySelector('.ideal-workspace-header')")
    if not page.locator('[data-page=funds]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('[data-page=funds]').first.click()
    assert '۱۰۵٬۰۰۰' in page.locator('[data-fund-total]').inner_text()
    if not page.locator('nav [data-page=spaces]').first.is_visible():
        page.locator('[data-page=menu_toggle]').click()
    page.locator('nav [data-page=spaces]').first.click()
    page.evaluate("window.spacePanel=document.querySelector('[data-compact-origin=spaces]')")
    page.locator('[data-page=space_save][data-target=""]').click()
    editor = page.get_by_role('dialog')
    editor.get_by_label('نام فضا').fill('سالن آزمون')
    weekdays = editor.locator('.ideal-space-days label')
    assert weekdays.count() == 7
    assert all(label.bounding_box()['height'] >= 44 for label in weekdays.all())
    bounds = editor.bounding_box()
    assert bounds['x'] >= -1 and bounds['y'] >= -1 and bounds['x'] + bounds['width'] <= width + 1 and bounds['y'] + bounds['height'] <= height + 1
    assert editor.locator('.ideal-dialog-body').evaluate("(el)=>el.scrollWidth <= el.clientWidth + 1")
    page.screenshot(path=output / f'{width}-space-create-dialog.png', animations='disabled')
    editor.get_by_role('button', name='ذخیره تنظیمات مشاعات').click()
    editor.wait_for(state='detached')
    assert len(writes) == 18 and writes[-1]['type'] == 'space_save'
    assert page.evaluate("window.spacePanel===document.querySelector('[data-compact-origin=spaces]')")
    assert 'سالن آزمون' in page.locator('[data-compact-origin=spaces]').inner_text()
    page.locator('.ideal-header-alerts').click()
    page.locator('[data-page=reminder_settings]').wait_for()
    page.evaluate("window.noticePanel=document.querySelector('[data-notice-list]')")
    page.locator('[data-page=reminder_settings]').click()
    editor = page.get_by_role('dialog')
    editor.get_by_label('یادآوری خودکار بدهی').select_option('14')
    page.screenshot(path=output / f'{width}-reminder-settings-dialog.png', animations='disabled')
    editor.get_by_role('button', name='ذخیره تنظیم یادآوری').click()
    editor.wait_for(state='detached')
    assert len(writes) == 19 and writes[-1]['type'] == 'reminder_settings'
    assert '۱۴ روز' in page.locator('[data-reminder-summary]').inner_text()
    assert page.evaluate("window.noticePanel===document.querySelector('[data-notice-list]')")
    page.close()
    print(f'{width}: native dialogs fit viewport; retained offline drafts and background DOM; live unit choice, message, receipt, fund, setup and access/tenancy updates; one-time invite and lost-response recovery without replay')


def admin_table_acceptance(browser):
    """Check isolated admin table templates with long synthetic RTL data."""
    tables = []
    for source in ('community.php', 'plans.php'):
        markup = (assets / source).read_text(encoding='utf-8')
        tables.extend(re.findall(r'<div style="overflow:auto" tabindex="0" role="region".*?<tbody>', markup))
    assert len(tables) >= 4
    html = '<!doctype html><html dir="rtl"><style>table{width:100%;border-collapse:collapse}th,td{padding:9px}</style>'
    for table in tables:
        values = ['نمونه' * 35, '09000000001', 'مدیر همکار', '۱۴۰۴/۰۱/۰۱ ۰۳:۳۰', 'فعال', '۵۰٬۰۰۰', 'صفر']
        cells = ''.join(f'<td>{value}</td>' for value in values[:table.count('<th>')])
        html += table + '<tr>' + cells + '</tr></tbody></table></div>'
    for width in (320, 390, 1366):
        page = browser.new_page(viewport={'width': width, 'height': 820})
        page.set_content(html + '</html>')
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        for region in page.get_by_role('region').all():
            page.keyboard.press('Tab')
            assert region.evaluate('e => e === document.activeElement')
            if region.evaluate('e => e.scrollWidth > e.clientWidth'):
                assert region.evaluate('e => { e.scrollLeft = -500; return e.scrollLeft < 0 }')
        page.close()
        print('Isolated admin tables passed at', width, flush=True)


with sync_playwright() as runtime:
    browser = runtime.chromium.launch(executable_path=shutil.which('google-chrome') or shutil.which('chromium'))
    admin_table_acceptance(browser)
    for width, height in [(320,720),(390,844),(768,1024),(1440,900)]:
        page = browser.new_page(viewport={'width':width,'height':height}, locale='fa-IR', timezone_id='Asia/Tehran')
        page.on('pageerror', lambda error: issues.append(str(error)))
        page.route('**/*', local_only)
        page.goto('http://localhost/?ideal_app=1')
        capture(page, 'login', width)
        page.get_by_role('button', name='ورود مهمان').first.click()
        capture(page, 'building-picker', width)
        page.get_by_role('button', name='حساب کاربری').click()
        capture(page, 'account-profile', width)
        name = page.get_by_label('نام و نام خانوادگی')
        assert page.get_by_label('شماره موبایل ورود').get_attribute('readonly') is not None
        name.fill('نام آزمایشی')
        page.get_by_role('button', name='ذخیره تغییرات').click()
        assert 'نمی‌توانید چیزی ذخیره کنید' in page.get_by_role('alert').inner_text()
        assert page.get_by_label('نام و نام خانوادگی').input_value() == 'آقای فلاحی'
        page.get_by_role('button', name='بازگشت', exact=True).click()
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
        if not page.locator('[data-page=payment]').first.is_visible():
            page.locator('[data-page=menu_toggle]').click()
        page.locator('[data-page=payment]').first.click()
        search = page.locator('[data-payment-unit-search]')
        search.wait_for()
        search.fill('۱')
        page.get_by_label('توضیحات (اختیاری)').fill('بابت شارژ ماهانه')
        capture(page, 'payment-search', width)
        if not page.locator('[data-page=unit_receipt]').first.is_visible():
            page.locator('[data-page=menu_toggle]').click()
        page.locator('[data-page=unit_receipt]').first.click()
        page.locator('[data-direct-unit-search]').fill('۱')
        page.locator('[data-unit-receipt] select[name=unit]').select_option(index=1)
        page.get_by_label('روش دریافت').select_option('pos')
        page.get_by_label('مبلغ به تومان').fill('۲۵۰۰۰')
        page.get_by_label('توضیحات (اختیاری)').fill('بابت شارژ ماهانه')
        capture(page, 'direct-unit-receipt', width)
        page.get_by_role('button', name='ثبت دریافت مستقل').click()
        assert 'نمی‌توانید چیزی ذخیره کنید' in page.get_by_role('alert').inner_text()
        if not page.locator('[data-page=unit_payout]').first.is_visible():
            page.locator('[data-page=menu_toggle]').click()
        page.locator('[data-page=unit_payout]').first.click()
        page.locator('[data-direct-unit-search]').fill('۱')
        page.locator('[data-unit-payout] select[name=unit]').select_option(index=1)
        page.get_by_label('نام دریافت‌کننده').fill('ساکن نمونه')
        page.get_by_label('مبلغ به تومان').fill('۱۰۰۰')
        page.get_by_label('شرح پرداخت').fill('بابت تعمیر')
        page.get_by_label('شناسه یکتای سند یا رهگیری').fill('QA-GUEST-PAYOUT')
        page.locator('[data-unit-payout] input[name=confirmed]').check()
        capture(page, 'unit-payout', width)
        page.get_by_role('button', name='ثبت پرداخت به اهالی', exact=True).click()
        assert 'نمی‌توانید چیزی ذخیره کنید' in page.get_by_role('alert').inner_text()
        if not page.locator('[data-page=units]').first.is_visible():
            page.locator('[data-page=menu_toggle]').click()
        page.locator('[data-page=units]').first.click()
        page.locator('[data-directory-query]').fill('۱')
        capture(page, 'units', width)
        page.close()
    for width, height in [(320,720),(390,844),(768,1024),(1440,900)]:
        statement_acceptance(browser, width, height)
        role_acceptance(browser, width, height)
        scoped_role_acceptance(browser, width, height)
        expense_connectivity_acceptance(browser, width, height)
        workspace_dialog_acceptance(browser, width, height)
    for width, height in [(390,844),(1440,900)]:
        login_connectivity_acceptance(browser,width,height)
        block_manager_acceptance(browser,width,height)
    ledger_paging_acceptance(browser)
    for width, height in [(390,844),(1440,900)]:
        receipt_batch_acceptance(browser,width,height)
        unit_directory_acceptance(browser,width,height)
    slow_connection_acceptance(browser)
    browser.close()
(output / 'issues.json').write_text(json.dumps(issues, ensure_ascii=False, indent=2))
if issues:
    raise RuntimeError(issues)
