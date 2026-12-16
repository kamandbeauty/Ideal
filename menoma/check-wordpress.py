#!/usr/bin/env python3
"""Exercise Menoma on a disposable, loopback-only WordPress installation."""

import argparse
import http.cookiejar
import json
import os
import secrets
import struct
import zlib
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
from threading import Barrier
from html.parser import HTMLParser
from urllib.error import HTTPError
from urllib.parse import parse_qs, urlencode, urljoin, urlsplit
from urllib.request import HTTPRedirectHandler, HTTPCookieProcessor, ProxyHandler, Request, build_opener


def ensure(condition, message):
    if not condition:
        raise AssertionError(message)


def sample_png():
    def chunk(tag, data):
        return struct.pack('!I', len(data)) + tag + data + struct.pack('!I', zlib.crc32(tag + data))

    size = 8
    pixels = (b'\x00' + b'\x26\x93\x60' * size) * size
    return (b'\x89PNG\r\n\x1a\n'
            + chunk(b'IHDR', struct.pack('!IIBBBBB', size, size, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(pixels)) + chunk(b'IEND', b''))


class Inputs(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.forms = []
        self.tags = []
        self.form = None
        self.feed(html)

    def handle_starttag(self, tag, raw):
        attrs = dict(raw)
        self.tags.append((tag, attrs))
        if tag == 'form':
            self.form = {}
            self.forms.append(self.form)
        if self.form is not None and tag == 'input' and 'name' in attrs:
            self.form[attrs['name']] = attrs.get('value', '')

    def handle_endtag(self, tag):
        if tag == 'form':
            self.form = None

    def fields(self, action):
        return next(form for form in self.forms if form.get('action') == action)

    def tag(self, **expected):
        return next(attrs for _, attrs in self.tags
                    if all(attrs.get(k) == v for k, v in expected.items()))


def check(base, dashboard, concurrent=False, video=None, admin=None):
    class LocalRedirect(HTTPRedirectHandler):
        def redirect_request(self, req, fp, code, msg, headers, newurl):
            ensure(urlsplit(newurl)[:2] == urlsplit(base)[:2], 'Unexpected non-local redirect')
            return super().redirect_request(req, fp, code, msg, headers, newurl)

    def client():
        return build_opener(ProxyHandler({}), LocalRedirect(),
                            HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def request(browser, path, data=None, video_bytes=None, *, image_bytes=None):
        target = urljoin(base, path)
        ensure(urlsplit(target)[:2] == urlsplit(base)[:2], 'Unexpected non-local URL')
        body = None if data is None else urlencode(data).encode()
        headers = {}
        if video_bytes is not None or image_bytes is not None:
            ensure(video_bytes is None or image_bytes is None, 'Only one sample upload per request')
            field, filename, mime, content = (
                ('food_video', 'sample.mp4', 'video/mp4', video_bytes) if video_bytes is not None
                else ('food_image', 'qa-menu-photo.png', 'image/png', image_bytes))
            marker = secrets.token_hex(16)
            head = ''.join(f'--{marker}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'
                           for key, value in data.items())
            file_header = f'--{marker}\r\nContent-Disposition: form-data; name="{field}"; filename="{filename}"\r\nContent-Type: {mime}\r\n\r\n'
            body = (head + file_header).encode() + content + f'\r\n--{marker}--\r\n'.encode()
            headers['Content-Type'] = f'multipart/form-data; boundary={marker}'
        with browser.open(Request(target, data=body, headers=headers), timeout=20) as result:
            return result.read().decode('utf-8'), result.url

    def q(path, **args):
        return path + ('&' if '?' in path else '?') + urlencode(args)

    stamp = secrets.token_hex(4)
    restaurants = []
    for label in ('A', 'B'):
        manager = client()
        title = 'QA Restaurant ' + label + ' ' + stamp
        menu_item = 'QA Food ' + label + ' ' + stamp
        html, _ = request(manager, dashboard)
        signup = Inputs(html).fields('srm_register')
        signup.update(restaurant_name=title, email=label.lower() + stamp + '@example.invalid',
                      password=secrets.token_urlsafe(24))
        html, result = request(manager, '/wp-admin/admin-post.php', signup)
        rid = parse_qs(urlsplit(result).query).get('restaurant', [None])[0]
        ensure(rid and title in html, 'Manager could not register and open its own restaurant')
        food = Inputs(html).fields('srm_save_food')
        food.update(food_name=menu_item, price='45000', available='1', category='پیش‌غذا')
        html, _ = request(manager, '/wp-admin/admin-post.php', food)
        ensure(menu_item in html, 'Manager could not save sample food')

        qr, _ = request(manager, q('/', srm_qr=rid))
        qr_elements = Inputs(qr)
        menu = qr_elements.tag(id='srm-qr-form')['data-menu-url']
        ensure(parse_qs(urlsplit(menu).query)['srm_menu'] == [rid],
               'QR page points to the wrong restaurant')
        qr_elements.tag(id='srm-qr-canvas')
        restaurants.append((manager, rid, title, menu_item, menu))

    guests = client()
    buyers = ['QA Guest with table ' + stamp, 'QA Guest without table ' + stamp]
    receipt_ids = []
    for i, (_, rid, title, food, menu) in enumerate(restaurants):
        other = restaurants[1 - i]
        table = '۱۲' if i == 0 else ''
        menu_url = q(menu, srm_table=table) if table else menu
        html, _ = request(guests, menu_url)
        parsed = Inputs(html)
        ensure(title in html and food in html and other[3] not in html,
               'Public menu is not restaurant-specific')
        ensure('۴۵٬۰۰۰ تومان' in html and parsed.tag(**{'data-title': food})['data-price'] == '45000',
               'Price display should be Persian without changing the amount read by the cart')
        club = parsed.tag(**{'class': 'srm-promotion srm-club'})
        consent = parsed.tag(name='club_consent')
        phone = parsed.tag(name='club_phone')
        ensure(('details', club) in parsed.tags and 'open' not in club and
               'checked' not in consent and 'required' not in phone,
               'Club enrollment must start collapsed and opt-in; a phone is not required')
        inputs = parsed.fields('srm_order')
        ensure(inputs['table'] == table, 'QR table value not restored in checkout')
        fields = {'action': 'srm_order', 'restaurant': rid, 'srm_nonce': inputs['srm_nonce'],
                  'customer': buyers[i], 'table': table}
        quantity = next(name for name in inputs if name.startswith('qty['))
        fields[quantity] = '2'
        if 'srm_attempt' in inputs:
            fields['srm_attempt'] = inputs['srm_attempt']
        if concurrent:
            start = Barrier(2, timeout=5)

            def submit_together():
                other_guest = client()
                start.wait()
                try:
                    html, redirect = request(other_guest, '/wp-admin/admin-post.php', fields)
                    return 200, html, redirect
                except HTTPError as exc:
                    return exc.code, exc.read().decode('utf-8'), ''

            with ThreadPoolExecutor(max_workers=2) as pool:
                tasks = [pool.submit(submit_together) for _ in range(2)]
                result = sorted((task.result() for task in tasks), key=lambda response: response[0])
            ensure([response[0] for response in result] == [200, 409],
                   f'Concurrent sends must yield one success and one duplicate: {[r[0] for r in result]}')
            ensure('دوباره ثبت نشد' in result[1][1], 'Missing duplicate explanation')
            _, html, done = result[0]
        else:
            html, done = request(guests, '/wp-admin/admin-post.php', fields)
        query = parse_qs(urlsplit(done).query)
        ensure(query.get('srm_sent') == ['1'] and query.get('srm_menu') == [rid] and
               query.get('srm_table', [''])[0] == table and 'سفارش شما ثبت شد' in html,
               'Guest order did not finish in the correct menu')
        receipt = query.get('srm_confirmation', [''])[0]
        receipt_id = int(receipt.split('.')[0])
        receipt_ids.append(receipt_id)
        ensure(f'شمارهٔ سفارش: <bdi>{receipt_id}</bdi>' in html and buyers[i] not in html,
               'Confirmation should show the matching number without customer details')
        again, _ = request(guests, done)
        ensure(f'شمارهٔ سفارش: <bdi>{receipt_id}</bdi>' in again, 'Refresh should keep the confirmation without submitting again')
        back = Inputs(html).tag(**{'data-srm-receipt-menu': '1'})
        ensure(back and back.get('href'), 'Confirmation must offer a normal link back to its menu')
        back_query = parse_qs(urlsplit(back['href']).query)
        ensure(back_query == ({'srm_menu': [rid], 'srm_table': [table]} if table else {'srm_menu': [rid]}),
               'Return link must preserve only the original restaurant and optional table')
        back_html, _ = request(guests, back['href'])
        ensure('سفارش شما ثبت شد' not in back_html and 'name="srm_attempt"' in back_html,
               'Returning must dismiss the receipt and show a fresh order form')
        unfounded, _ = request(guests, q(menu, srm_sent='1'))
        ensure('سفارش شما ثبت شد' not in unfounded, 'An ordinary menu URL is not an order receipt')
        if table:
            wrong_table, _ = request(guests, q(menu, srm_table='۱۳', srm_confirmation=receipt))
            ensure('سفارش شما ثبت شد' not in wrong_table, 'Receipt belongs to the table used when ordering')
        wrong_menu, _ = request(guests, q(other[-1], srm_table=table, srm_confirmation=receipt))
        ensure('سفارش شما ثبت شد' not in wrong_menu, 'Receipt belongs only to its restaurant')
        try:
            request(guests, '/wp-admin/admin-post.php', fields)
        except HTTPError as exc:
            ensure(exc.code == 409, 'Repeated order must return a clear duplicate response')
            ensure('دوباره ثبت نشد' in exc.read().decode('utf-8'), 'Missing duplicate explanation')
        else:
            raise AssertionError('The same form was accepted twice')

    for i, (manager, rid, _, food, _) in enumerate(restaurants):
        html, _ = request(manager, q(dashboard, restaurant=rid))
        live = Inputs(html).tag(**{'data-srm-live': None, 'data-restaurant': rid})
        ensure(json.loads(live['data-ids']) == [receipt_ids[i]], 'Guest receipt must correspond to the one private order')
        result, _ = request(manager, '/wp-admin/admin-ajax.php',
                            {'action': 'srm_live_orders', 'restaurant': rid, 'nonce': live['data-nonce']})
        payload = json.loads(result)
        ensure(payload['success'] and len(payload['data']['ids']) == 1, 'Live order list failed')
        order = payload['data']['html']
        ensure(any(tag == 'label' and 'hidden' in attrs and 'data-srm-order-filter-label' in attrs
                   for tag, attrs in Inputs(html).tags), 'The filter must be hidden until JavaScript enables it')
        ensure('data-srm-order-state="new"' in order, 'The live response must expose the saved order state to the filter')
        ensure('جمع: ۹۰٬۰۰۰ تومان' in order, 'Restaurant order total should use the same Persian formatting')
        ensure(buyers[i] in order and buyers[1-i] not in order and
               food in order and restaurants[1-i][3] not in order,
               'Live orders are not isolated by restaurant')
        ensure(('۱۲' in order) == (i == 0), 'Order did not preserve the optional table')
    manager, rid, _, _, menu = restaurants[0]
    table = '۱۲'
    fresh, _ = request(guests, q(menu, srm_table=table))
    inputs = Inputs(fresh).fields('srm_order')
    quantity = next(name for name in inputs if name.startswith('qty['))
    checkout = {
        'action': 'srm_order', 'restaurant': rid, 'srm_nonce': inputs['srm_nonce'],
        'srm_attempt': inputs['srm_attempt'], 'customer': buyers[0], 'table': table, quantity: '2',
    }
    try:
        request(guests, '/wp-admin/admin-post.php', {**checkout, 'coupon': 'UNKNOWN-TEST-COUPON'})
    except HTTPError as exc:
        error = exc.read().decode('utf-8')
        ensure(exc.code == 400 and 'سفارش ثبت نشد' in error and 'بدون تخفیف' in error,
               'Invalid coupon must explain that no order was placed')
        reopened = Inputs(error).tag(**{'class': 'srm-refresh-menu'})['href']
    else:
        raise AssertionError('An unknown coupon was accepted')
    ensure(parse_qs(urlsplit(reopened).query) == {'srm_menu': [rid], 'srm_table': [table]},
           'Invalid coupon recovery must retain the Persian table and restaurant only')
    reopened_html, _ = request(guests, reopened)
    renewed = Inputs(reopened_html).fields('srm_order')
    ensure(renewed.get('table') == table and renewed['srm_attempt'] != checkout['srm_attempt'],
           'Invalid coupon recovery must open a new form for the original table')
    checkout.update(srm_nonce=renewed['srm_nonce'], srm_attempt=renewed['srm_attempt'])
    _, result = request(guests, '/wp-admin/admin-post.php', checkout)
    ensure(parse_qs(urlsplit(result).query).get('srm_sent') == ['1'],
           'A freshly opened form must accept another order with identical details')
    panel, _ = request(manager, q(dashboard, restaurant=rid))
    live = Inputs(panel).tag(**{'data-srm-live': None, 'data-restaurant': rid})
    ensure(len(json.loads(live['data-ids'])) == 2, 'The newly opened form should add exactly one order')
    # Open a valid cart, then change its price through the manager's own form.
    stale, _ = request(guests, q(menu, srm_table=table))
    inputs = Inputs(stale).fields('srm_order')
    quantity = next(name for name in inputs if name.startswith('qty['))
    food_id = quantity.removeprefix('qty[').removesuffix(']')
    edit = next(form for form in Inputs(panel).forms
                if form.get('action') == 'srm_save_food' and form.get('food') == food_id)
    edit.update(food_name=restaurants[0][3], price='46000', available='1', category='پیش‌غذا')
    request(manager, '/wp-admin/admin-post.php', edit)
    stale_request = {
        'action': 'srm_order', 'restaurant': rid, 'srm_nonce': inputs['srm_nonce'],
        'srm_attempt': inputs['srm_attempt'], 'customer': buyers[0], 'table': table,
        quantity: '1', 'quoted_total': '45000',
    }
    try:
        request(guests, '/wp-admin/admin-post.php', stale_request)
    except HTTPError as exc:
        ensure(exc.code == 409, 'Changed quote must stop submission')
        error = exc.read().decode('utf-8')
        ensure('قیمت غذا تغییر کرده است' in error, 'Missing price-change explanation')
        reopen = Inputs(error).tag(**{'class': 'srm-refresh-menu'})['href']
    else:
        raise AssertionError('Changed quote was accepted without review')
    destination = parse_qs(urlsplit(reopen).query)
    ensure(destination == {'srm_menu': [rid], 'srm_table': [table]},
           'Reopen link must retain the restaurant and table only')
    panel, _ = request(manager, q(dashboard, restaurant=rid))
    live = Inputs(panel).tag(**{'data-srm-live': None, 'data-restaurant': rid})
    ensure(len(json.loads(live['data-ids'])) == 2, 'Changed quote must not write an order')
    new_menu, _ = request(guests, reopen)
    fresh = Inputs(new_menu)
    fresh.tag(**{'data-price': '46000'})
    ensure(fresh.fields('srm_order')['table'] == table, 'Fresh menu must retain the optional table')
    ensure(not any(attrs.get('class') == 'srm-category-links' for _, attrs in fresh.tags),
           'A single-category menu should not add redundant navigation')
    new_item = next(form for form in Inputs(panel).forms
                    if form.get('action') == 'srm_save_food' and form.get('food') in ('', '0'))
    new_item.update(food_name='QA Beverage '+stamp, price='18000', available='1', category='نوشیدنی')
    request(manager, '/wp-admin/admin-post.php', new_item)
    multi_html, _ = request(guests, reopen)
    multi = Inputs(multi_html)
    multi.tag(**{'class': 'srm-category-links', 'aria-label': 'دسته‌بندی منو'})
    targets = {attrs['id'] for tag,attrs in multi.tags if tag=='h3' and attrs.get('class')=='srm-category'}
    fragments = [attrs['href'][1:] for tag,attrs in multi.tags
                 if tag=='a' and attrs.get('href','').startswith('#srm-menu-'+rid+'-')
                 and '-category-' in attrs['href']]
    ensure(len(fragments)==2 and set(fragments)==targets,
           'Each category shortcut should target exactly one heading in the same menu')
    for menu in (fresh, multi):
        checkout = next(attrs for tag, attrs in menu.tags if tag == 'h3' and 'data-srm-summary-heading' in attrs)
        ensure(checkout.get('tabindex') == '-1', 'Checkout heading accepts fragment focus')
        shortcut = menu.tag(**{'class': 'srm-order-shortcut'})
        ensure(shortcut['href'] == '#' + checkout['id'] and checkout['id'].startswith('srm-menu-'+rid+'-'),
               'Native checkout shortcut reaches the correct keyboard-focusable order heading')
        ensure(menu.fields('srm_order')['table'] == table, 'Checkout shortcuts must keep the original QR table')
    if video:
        panel, _ = request(manager, q(dashboard, restaurant=rid))
        edit = next(form for form in Inputs(panel).forms
                    if form.get('action') == 'srm_save_food' and form.get('food') == food_id)
        edit.update(food_name=restaurants[0][3], price='46000', available='1', category='پیش‌غذا')
        rejected, _ = request(manager, '/wp-admin/admin-post.php', {**edit, 'price':'99999'}, video_bytes=b'not a video')
        ensure('ویدئو باید MP4 معتبر' in rejected, 'Malformed video must be rejected before changing the food')
        menu_html, _ = request(guests, reopen)
        Inputs(menu_html).tag(**{'data-price': '46000'})
        request(manager, '/wp-admin/admin-post.php', edit, video_bytes=video)
        menu_html, _ = request(guests, reopen)
        display = Inputs(menu_html)
        display.tag(preload='none', **{'aria-label':'ویدئوی '+restaurants[0][3]})
        media_url = display.tag(type='video/mp4')['src']
        ensure(urlsplit(media_url)[:2] == urlsplit(base)[:2], 'Video must be a local media upload')
        other_html, _ = request(guests,restaurants[1][4])
        ensure(media_url not in other_html, 'Another restaurant must not show the first restaurant’s video')
        request(manager, '/wp-admin/admin-post.php', {**edit,'remove_video':'1'})
        menu_html, _ = request(guests,reopen)
        ensure(media_url not in menu_html and restaurants[0][3] in menu_html, 'Removing video must keep the food visible')
        print('Local MP4 upload, validation, lazy player, restaurant separation and removal passed.')
    # Mark one item in a mixed cart unavailable after the guest has opened it.
    before_html, _ = request(guests, reopen)
    before_cart = Inputs(before_html).fields('srm_order')
    available_quantity = next(key for key in before_cart
                              if key.startswith('qty[') and key != quantity)
    panel, _ = request(manager, q(dashboard, restaurant=rid))
    edit = next(form for form in Inputs(panel).forms
                if form.get('action') == 'srm_save_food' and form.get('food') == food_id)
    edit.update(food_name=restaurants[0][3], price='46000', category='پیش‌غذا')
    edit.pop('available', None)
    request(manager, '/wp-admin/admin-post.php', edit)
    mixed = {
        'action': 'srm_order', 'restaurant': rid, 'srm_nonce': before_cart['srm_nonce'],
        'srm_attempt': before_cart['srm_attempt'], 'customer': buyers[0], 'table': table,
        quantity: '1', available_quantity: '1', 'quoted_total': '64000',
    }
    try:
        request(guests, '/wp-admin/admin-post.php', mixed)
    except HTTPError as exc:
        error = exc.read().decode('utf-8')
        ensure(exc.code == 400 and 'سفارش ثبت نشد' in error and 'قابل سفارش نیست' in error,
               'Unavailable item must reject the entire cart with an explicit explanation')
        recovered_url = Inputs(error).tag(**{'class': 'srm-refresh-menu'})['href']
    else:
        raise AssertionError('Mixed cart with unavailable item was accepted')
    ensure(parse_qs(urlsplit(recovered_url).query) == {'srm_menu': [rid], 'srm_table': [table]},
           'Reopen link must retain only the restaurant and table')
    panel, _ = request(manager, q(dashboard, restaurant=rid))
    live = Inputs(panel).tag(**{'data-srm-live': None, 'data-restaurant': rid})
    ensure(len(json.loads(live['data-ids'])) == 2, 'No partial order from the stale cart')
    recovered_html, _ = request(guests, recovered_url)
    recovered = Inputs(recovered_html).fields('srm_order')
    ensure(quantity not in recovered and available_quantity in recovered and recovered['table'] == table,
           'Fresh menu must hide the unavailable item and preserve the table')
    ended, _ = request(guests, '/wp-admin/admin-post.php', {
        **mixed, 'srm_nonce': recovered['srm_nonce'], 'srm_attempt': recovered['srm_attempt'],
        quantity: '0', 'quoted_total': '18000',
    })
    ensure('سفارش شما ثبت شد' in ended, 'Fresh cart must accept the remaining available item')
    panel, _ = request(manager, q(dashboard, restaurant=rid))
    live = Inputs(panel).tag(**{'data-srm-live': None, 'data-restaurant': rid})
    ensure(len(json.loads(live['data-ids'])) == 3, 'Exactly one new order from the corrected cart')
    print('Unavailable item: no partial order; the updated menu retained the table and accepted a corrected cart.')
    # Explicit, tenant-scoped removal after a synthetic opted-in order.
    phone = '09000000001'
    club_buyer = 'QA Club Guest ' + stamp
    club_html, _ = request(guests, reopen)
    club_cart = Inputs(club_html).fields('srm_order')
    _, result = request(guests, '/wp-admin/admin-post.php', {
        'action': 'srm_order', 'restaurant': rid, 'srm_nonce': club_cart['srm_nonce'],
        'srm_attempt': club_cart['srm_attempt'], 'customer': club_buyer,
        'table': table, available_quantity: '1', 'club_phone': phone, 'club_consent': '1',
    })
    ensure(parse_qs(urlsplit(result).query).get('srm_sent') == ['1'], 'Synthetic club order failed')
    panel, _ = request(manager, q(dashboard, restaurant=rid))
    live = Inputs(panel).tag(**{'data-srm-live': None, 'data-restaurant': rid})
    order = str(max(json.loads(live['data-ids'])))
    status = next(form for form in Inputs(panel).forms
                  if form.get('action') == 'srm_update_order' and form.get('order') == order)
    panel, _ = request(manager, '/wp-admin/admin-post.php', {**status, 'state': 'served'})
    ensure(phone in panel and club_buyer in panel, 'Test contact should appear after service')
    remove = Inputs(panel).fields('srm_club_remove_contact')
    remove.pop('confirm_remove', None)  # Unchecked checkboxes are not sent by browsers.
    remove.update(order=order, club_phone=phone)
    unchanged, _ = request(manager, '/wp-admin/admin-post.php', remove)
    ensure(phone in unchanged, 'Missing confirmation must not remove the number')
    other_manager, other_rid, _, _, _ = restaurants[1]
    other_panel, _ = request(other_manager, q(dashboard, restaurant=other_rid))
    other_form = Inputs(other_panel).fields('srm_club_remove_contact')
    preview = {**Inputs(panel).fields('srm_club_preview_contact'), 'club_phone': phone}
    preview_html, preview_url = request(manager, '/wp-admin/admin-post.php', preview)
    ensure(phone not in preview_url and phone not in preview_html
           and Inputs(preview_html).tag(**{'data-srm-club-matches': '1'}),
           'Preview shows only the count, not the phone')
    preview_other = {**Inputs(other_panel).fields('srm_club_preview_contact'), 'club_phone': phone}
    other_count, _ = request(other_manager, '/wp-admin/admin-post.php', preview_other)
    ensure(Inputs(other_count).tag(**{'data-srm-club-matches': '0'}), 'Matching contact is not visible to other manager')
    for actor, submitted, codes in (
        (manager, {**preview, 'srm_nonce': 'wrong'}, {403}),
        (other_manager, preview, {403}),
        (guests, preview, {400, 403}),
    ):
        try:
            request(actor, '/wp-admin/admin-post.php', submitted)
        except HTTPError as exc:
            ensure(exc.code in codes, 'Invalid nonce, anonymous or foreign preview must be denied')
        else:
            raise AssertionError('The club preview accepted an unauthorized request')
    panel_after_preview, _ = request(manager, q(dashboard, restaurant=rid))
    ensure(phone in panel_after_preview and club_buyer in panel_after_preview, 'Preview must not change the order')
    for actor, submitted in (
        (manager, {**remove, 'srm_nonce': 'wrong', 'confirm_remove': '1'}),
        (other_manager, {**other_form, 'order': order, 'club_phone': phone, 'confirm_remove': '1'}),
    ):
        try:
            request(actor, '/wp-admin/admin-post.php', submitted)
        except HTTPError as exc:
            ensure(exc.code == 403, 'Invalid nonce or foreign order must be denied')
        else:
            raise AssertionError('The club removal accepted an unauthorized request')
    panel, result = request(manager, '/wp-admin/admin-post.php', {**remove, 'confirm_remove': '1'})
    ensure(parse_qs(urlsplit(result).query).get('srm_notice') == ['club_removed'] and phone not in result,
           'Removal must redirect safely without the phone')
    ensure(phone not in panel and club_buyer in panel and ('سفارش #' + order) in panel,
           'Only club details should disappear; order remains visible')
    final_count, _ = request(manager, '/wp-admin/admin-post.php', preview)
    ensure(Inputs(final_count).tag(**{'data-srm-club-matches': '0'}), 'Preview reflects the confirmed removal')
    ensure(not any(form.get('action') == 'srm_club_bulk_remove' for form in Inputs(final_count).forms),
           'Zero matches must not render a bulk removal form')
    bulk = Inputs(preview_html).fields('srm_club_bulk_remove')
    ensure(not bulk.get('club_phone') and bulk.get('club_proof'), 'Confirmation requires the phone to be typed again')
    stale, _ = request(manager, '/wp-admin/admin-post.php', {**bulk, 'club_phone': phone, 'confirm_remove': '1'})
    ensure(Inputs(stale).tag(**{'data-srm-club-removed': '0'}), 'Preview cannot be reused after a single removal')
    for actor, submitted, codes in (
        (manager, {**bulk, 'srm_nonce': 'wrong'}, {403}),
        (other_manager, bulk, {403}),
        (guests, bulk, {400, 403}),
    ):
        try:
            request(actor, '/wp-admin/admin-post.php', submitted)
        except HTTPError as exc:
            ensure(exc.code in codes, 'Unauthorized bulk confirmation must be denied')
        else:
            raise AssertionError('The bulk confirmation accepted an unauthorized request')
    for _ in range(2):
        club_html, _ = request(guests, reopen)
        club_cart = Inputs(club_html).fields('srm_order')
        _, accepted = request(guests, '/wp-admin/admin-post.php', {
            'action': 'srm_order', 'restaurant': rid, 'srm_nonce': club_cart['srm_nonce'],
            'srm_attempt': club_cart['srm_attempt'], 'customer': club_buyer,
            'table': table, available_quantity: '1', 'club_phone': phone, 'club_consent': '1',
        })
        ensure(parse_qs(urlsplit(accepted).query).get('srm_sent') == ['1'], 'Fresh synthetic club order failed')
    preview_html, _ = request(manager, '/wp-admin/admin-post.php', preview)
    ensure(Inputs(preview_html).tag(**{'data-srm-club-matches': '2'}), 'Two synthetic orders should match')
    bulk = Inputs(preview_html).fields('srm_club_bulk_remove')
    bulk.pop('confirm_remove', None)
    denied, _ = request(manager, '/wp-admin/admin-post.php', {**bulk, 'club_phone': phone})
    ensure(Inputs(denied).tag(**{'data-srm-club-removed': '0'}), 'Unchecked confirmation writes nothing')
    removed, result_url = request(manager, '/wp-admin/admin-post.php', {
        **bulk, 'club_phone': phone, 'confirm_remove': '1',
    })
    ensure(Inputs(removed).tag(**{'data-srm-club-removed': '2'}) and phone not in removed + result_url,
           'Confirmed batch clears both club contacts without displaying the phone')
    panel, _ = request(manager, q(dashboard, restaurant=rid))
    ensure(panel.count(club_buyer) >= 3, 'Order history is preserved')
    remaining, _ = request(manager, '/wp-admin/admin-post.php', preview)
    ensure(Inputs(remaining).tag(**{'data-srm-club-matches': '0'}), 'Confirmed contacts no longer match')
    # Sold-out last dish leaves an informative QR page, not an empty checkout.
    empty_panel, _ = request(manager, q(dashboard, restaurant=rid))
    last_id = available_quantity.removeprefix('qty[').removesuffix(']')
    last_dish = next(form for form in Inputs(empty_panel).forms
                     if form.get('action') == 'srm_save_food' and form.get('food') == last_id)
    last_dish.update(food_name='QA Beverage '+stamp, price='18000', category='نوشیدنی')
    last_dish.pop('available', None)
    request(manager, '/wp-admin/admin-post.php', last_dish)
    empty_html, empty_url = request(guests, reopen)
    empty_menu = Inputs(empty_html)
    ensure('/assets/cart.js' not in empty_html and '/assets/cart.css' in empty_html,
           'Read-only QR page keeps styling but does not request the cart script')
    ensure('فعلاً غذایی در منو موجود نیست' in empty_html, 'Empty QR menu should explain that there are no dishes')
    ensure(not any(form.get('action') == 'srm_order' for form in empty_menu.forms)
           and not any(attrs.get('class') == 'srm-order-shortcut' for _, attrs in empty_menu.tags),
           'An empty menu must not offer a cart or collect customer details')
    ensure('شمارهٔ میز این منو:' in empty_html and '<bdi>' + table + '</bdi>' in empty_html,
           'Empty menu shows the original table to the guest')
    public_html, _ = request(guests, restaurants[0][-1])
    ensure(not any('data-srm-menu-table' in attrs for _, attrs in Inputs(public_html).tags),
           'A general QR menu must not show a table badge')
    ensure(parse_qs(urlsplit(empty_url).query).get('srm_table') == [table],
           'Empty menu does not change the original table QR link')
    last_dish['available'] = '1'
    last_dish['food_name'] = 'سیب زمینی سرخ کرده'
    request(manager, '/wp-admin/admin-post.php', last_dish)
    restored, _ = request(guests, reopen)
    food_images = [attrs for tag, attrs in Inputs(restored).tags
                   if tag == 'img' and '/assets/food/fries.webp' in attrs.get('src', '')]
    ensure(len(food_images) == 1 and food_images[0].get('alt') == ''
           and 'سیب زمینی سرخ کرده</strong>' in restored and 'تصویر نمونه' in restored,
           'Food name remains readable once even when the decorative photo is present')
    ensure(restored.count('/assets/cart.js') == 1, 'Restocked QR menu loads the cart script exactly once')
    ensure('<bdi>' + table + '</bdi>' in restored and Inputs(restored).fields('srm_order')['table'] == table,
           'Restocking brings the order form back without changing the table')
    # Verify an ordinary image replacement and reset through the restaurant's panel.
    image_edit = dict(last_dish)
    image_edit.pop('remove_video', None)
    image_edit.pop('reset_image', None)
    custom_menu_url = reopen
    other_html, _ = request(guests, restaurants[1][-1])
    other_images = [attrs.get('src') for tag, attrs in Inputs(other_html).tags if tag == 'img']
    _, result = request(manager, '/wp-admin/admin-post.php', image_edit, image_bytes=sample_png())
    ensure(parse_qs(urlsplit(result).query).get('srm_notice') == ['saved'], 'Sample restaurant photo was not saved')
    custom_html, _ = request(guests, custom_menu_url)
    custom_url = next((attrs['src'] for tag, attrs in Inputs(custom_html).tags if tag == 'img'
                       and '/uploads/' in attrs.get('src', '') and 'qa-menu-photo' in attrs['src']), None)
    ensure(custom_url and '/assets/food/fries.webp' not in custom_html and 'تصویر نمونه' not in custom_html,
           'Custom photo should override the bundled sample and remove the sample label')
    photo_target = urljoin(base, custom_url)
    ensure(urlsplit(photo_target)[:2] == urlsplit(base)[:2], 'Photo must be served by the disposable site')
    with guests.open(photo_target, timeout=20) as response:
        ensure(response.headers.get_content_type() == 'image/png' and response.read(8) == b'\x89PNG\r\n\x1a\n',
               'The photo URL did not serve a PNG')

    # A rejected replacement must not discard the old image, even if reset was checked.
    image_edit['reset_image'] = '1'
    rejected_edit = dict(image_edit, food_name='QA unsaved dish rename', price='999999', available='0')
    html, result = request(manager, '/wp-admin/admin-post.php', rejected_edit, image_bytes=b'not an image')
    ensure(parse_qs(urlsplit(result).query).get('srm_notice') == ['invalid_image']
           and 'غذا تغییر نکرد' in html, 'Invalid photo should communicate that the dish was unchanged')
    preserved, _ = request(guests, custom_menu_url)
    ensure(custom_url in preserved and '/assets/food/fries.webp' not in preserved
           and 'data-title="سیب زمینی سرخ کرده"' in preserved
           and 'data-price="' + image_edit['price'] + '"' in preserved
           and 'QA unsaved dish rename' not in preserved,
           'Photo, name, price and availability must survive a rejected edit')

    panel, _ = request(manager, q(dashboard, restaurant=rid))
    new_dish = Inputs(panel).fields('srm_save_food')
    ensure(new_dish['food'] == '0', 'Expected the new dish form for image validation')
    new_dish.update(food_name='QA unsaved new dish', price='12345', available='1')
    html, result = request(manager, '/wp-admin/admin-post.php', new_dish, image_bytes=b'not an image')
    public, _ = request(guests, custom_menu_url)
    ensure(parse_qs(urlsplit(result).query).get('srm_notice') == ['invalid_image']
           and 'QA unsaved new dish' not in public and 'QA unsaved new dish' not in html,
           'An invalid image should not create a dish in public or in the manager list')

    request(manager, '/wp-admin/admin-post.php', image_edit)
    fallback, _ = request(guests, custom_menu_url)
    other_after, _ = request(guests, restaurants[1][-1])
    ensure('/assets/food/fries.webp' in fallback and 'تصویر نمونه' in fallback and custom_url not in fallback
           and '<bdi>' + table + '</bdi>' in fallback, 'Explicit reset should restore the bundled image on the same QR')
    ensure([attrs.get('src') for tag, attrs in Inputs(other_after).tags if tag == 'img'] == other_images
           and custom_url not in other_after, 'The second restaurant should be unaffected by photo changes')
    print('Food photos passed: upload, rejected replacement preserves the previous image, explicit reset, and restaurant separation.')

    # The customer's QR menu keeps each stated drink title and its own sample photo.
    drink_manager, drink_rid, _, _, drink_menu = restaurants[1]
    drinks = {
        'نوشابه قوطی ۳۳۰ میلی‌لیتر': 'cola-can',
        'نوشابه شیشه‌ای (۲۵۰ میلی لیتر)': 'cola-glass',
        'نوشابه بطری خانواده ۱٫۵ لیتر': 'cola-family',
    }
    for drink in drinks:
        panel, _ = request(drink_manager, q(dashboard, restaurant=drink_rid))
        drink_form = Inputs(panel).fields('srm_save_food')
        ensure(drink_form['food'] == '0', 'Expected the new dish form')
        drink_form.update(food_name=drink, price='24000', available='1', category='نوشیدنی')
        request(drink_manager, '/wp-admin/admin-post.php', drink_form)
    drinks_html, _ = request(guests, drink_menu)
    for title, key in drinks.items():
        card = drinks_html.split('data-title="' + title + '"', 1)
        ensure(len(card) == 2 and '/assets/food/' + key + '.webp' in card[1].split('</article>', 1)[0]
               and 'تصویر نمونه' in card[1].split('</article>', 1)[0],
               'Each drink must keep its own package image and sample label: ' + title)
    print('Drink photos passed: canned, glass and family size remain distinct on the public QR menu.')

    if admin:
        # Use the normal WordPress administrator form on a disposable install only.
        central = client()
        request(central, '/wp-login.php')
        request(central, '/wp-login.php', {'log': admin[0], 'pwd': admin[1],
                'testcookie': '1', 'redirect_to': urljoin(base, '/wp-admin/')})
        manager, rid, title, _, menu = restaurants[0]
        table_menu = q(menu, srm_table=table)
        second_menu = restaurants[1][-1]

        def current_orders():
            html, _ = request(manager, q(dashboard, restaurant=rid))
            live = Inputs(html).tag(**{'data-srm-live': None, 'data-restaurant': rid})
            return json.loads(live['data-ids'])

        def set_plan(plan, expires):
            html, _ = request(central, q('/wp-admin/admin.php', page='srm-central', s=title))
            matches = [form for form in Inputs(html).forms
                       if form.get('action') == 'srm_save_subscription' and form.get('restaurant') == rid]
            ensure(len(matches) == 1, 'Expected one admin form for the sample restaurant')
            form = matches[0]
            previous_expiry = form['expires']
            form.update(plan=plan, status='active', expires=expires)
            html, _ = request(central, '/wp-admin/admin-post.php', form)
            ensure('اشتراک ذخیره شد.' in html, 'Administrator could not save sample plan')
            return previous_expiry

        orders_before = current_orders()
        ensure(orders_before, 'The fixture must contain existing orders')
        pro_html, _ = request(guests, table_menu)
        pro_order = dict(Inputs(pro_html).fields('srm_order'))
        pro_order.update(customer='QA guest with an open cart', table=table)
        pro_order[next(name for name in pro_order if name.startswith('qty['))] = '1'
        other_before, _ = request(guests, second_menu)
        other_rid = Inputs(other_before).fields('srm_order')['restaurant']

        original_expiry = set_plan('menu', '')
        menu_only, _ = request(guests, table_menu)
        rendered = Inputs(menu_only)
        ensure(title in menu_only and 'سیب زمینی سرخ کرده' in menu_only and '<bdi>' + table + '</bdi>' in menu_only
               and ' تومان' in menu_only and '٬' in menu_only
               and '/assets/cart.css' in menu_only and '/assets/cart.js' not in menu_only,
               'Downgrade should keep the original QR, food layout and styling')
        ensure(not any(form.get('action') == 'srm_order' for form in rendered.forms)
               and not any(tag == 'input' and attrs.get('name') == 'customer' for tag, attrs in rendered.tags),
               'Menu-only customers are not offered checkout or asked for a name')
        try:
            request(guests, '/wp-admin/admin-post.php', pro_order)
        except HTTPError as exc:
            ensure(exc.code == 403 and 'سفارش‌گیری این رستوران فعال نیست.' in exc.read().decode('utf-8'),
                   'An open cart should explain that orders are disabled after the plan change')
        else:
            raise AssertionError('The open cart was accepted after downgrade')
        ensure(current_orders() == orders_before, 'Switching plans must preserve existing orders')
        other_after, _ = request(guests, second_menu)
        ensure(Inputs(other_after).fields('srm_order')['restaurant'] == other_rid,
               'Another restaurant must not lose ordering when the first plan changes')

        set_plan('pro', original_expiry)
        reopened, _ = request(guests, table_menu)
        ensure(Inputs(reopened).fields('srm_order')['table'] == table
               and reopened.count('/assets/cart.js') == 1 and current_orders() == orders_before,
               'Upgrade should restore checkout on the same QR without changing past orders')
        print('Manual plan switch passed: QR stays reachable, stale checkout is refused, orders and second restaurant are unchanged.')

    print('Manager-only club count preview: nonce and restaurant scope, no phone in result, no writes.')
    print('Manager-only club removal verified: explicit confirmation, nonce and restaurant scope; order remains.')
    print('Menoma WordPress acceptance passed: two managers, separate menus, QR targets, '
          'guest orders with/without table, no duplicate on refresh or repeated POST, fresh quote recovery.' + (' Concurrent submissions passed.' if concurrent else ''))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('origin', help='HTTP loopback origin of a disposable WordPress site')
    parser.add_argument('dashboard', help='Dashboard path/query, e.g. /?page_id=4')
    parser.add_argument('--concurrent', action='store_true',
                        help='Submit from two clients together; start WordPress with at least two workers')
    parser.add_argument('--video', type=Path, help='Small synthetic MP4 fixture to test upload and removal')
    parser.add_argument('--subscription-switch', action='store_true',
                        help='Exercise normal plan controls with MENOMA_QA_ADMIN and MENOMA_QA_PASSWORD from a disposable fixture')
    args = parser.parse_args()
    origin = urlsplit(args.origin)
    ensure(origin.scheme == 'http' and origin.hostname == '127.0.0.1' and origin.port
           and not origin.username and origin.path in ('', '/') and not origin.query
           and not origin.fragment, 'Use an explicit 127.0.0.1 port for a disposable site')
    admin = None
    if args.subscription_switch:
        admin = (os.environ.get('MENOMA_QA_ADMIN'), os.environ.get('MENOMA_QA_PASSWORD'))
        ensure(all(admin), 'Set the disposable WordPress administrator environment variables')
    check(args.origin.rstrip('/') + '/', args.dashboard, args.concurrent,
          args.video.read_bytes() if args.video else None, admin)
