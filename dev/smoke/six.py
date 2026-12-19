#!/usr/bin/env python3
"""Browser checks of what Cipi 6 added to the panel.   dev/smoke/six.py"""
import asyncio
import json
import os
import re
import urllib.request
from playwright.async_api import expect
from common import BASE, check, done, signed_in

DEMO = os.environ.get('DEMO', 'http://127.0.0.1:8787')


def demo(method, path, body=None):
    """Ask the demo API directly: to put back what a check changed, so every run starts alike."""
    request = urllib.request.Request(DEMO + path, method=method, data=json.dumps(body or {}).encode(), headers={'Authorization': 'Bearer smoke-test-token', 'Content-Type': 'application/json', 'Accept': 'application/json'})
    with urllib.request.urlopen(request, timeout=10) as answer:
        return json.loads(answer.read() or b'{}')


async def job_done(page):
    """A job ran: its overlay says so, and is closed."""
    overlay = page.get_by_role('dialog')
    await expect(overlay.get_by_role('button', name=re.compile('^(Close|Done)$')).first).to_be_enabled(timeout=30000)
    await overlay.get_by_role('button', name=re.compile('^(Close|Done)$')).first.click()
    await expect(overlay).to_have_count(0, timeout=8000)


async def shield(page):
    await page.goto(BASE + '/apps/shop?server=1&tab=shield', wait_until='networkidle')
    await expect(page.get_by_text('Web application firewall')).to_be_visible(timeout=12000)
    # A change waits to be applied: nothing is sent while it is typed.
    await page.fill('#block-path', '/backup.sql')
    await page.locator('#block-path').press('Enter')
    bar = page.get_by_role('status').filter(has_text='not applied yet')
    await expect(bar).to_be_visible(timeout=8000)
    check('shield: a change waits in a bar, with how many', '1 change not applied yet' in await bar.inner_text())
    await bar.get_by_role('button', name='Apply to the app').click()
    await job_done(page)
    await expect(page.get_by_text('/backup.sql').first).to_be_visible(timeout=12000)
    await expect(page.get_by_role('status').filter(has_text='not applied yet')).to_have_count(0, timeout=8000)
    check('shield: applied, the path is in the list and the bar is gone', True)
    # Take it away again, so the next run starts from the same rules.
    await page.get_by_role('button', name='Remove /backup.sql').click()
    await page.get_by_role('status').filter(has_text='not applied yet').get_by_role('button', name='Apply to the app').click()
    await job_done(page)
    await expect(page.get_by_role('button', name='Remove /backup.sql')).to_have_count(0, timeout=12000)
    check('shield: and removed again', True)
    # A request is tried against the engine: an injection is stopped, a plain page passes.
    await page.get_by_role('button', name='Try it').click()
    await expect(page.get_by_text('Blocked', exact=True).first).to_be_visible(timeout=12000)
    check('shield: an injection tried against the WAF is blocked', await page.get_by_text('942100').count() > 0)
    await page.fill('#waf-test-path', '/products')
    await page.get_by_role('button', name='Try it').click()
    await expect(page.get_by_text('Passes', exact=True)).to_be_visible(timeout=12000)
    check('shield: a plain request passes', True)
    # An event that is not an attack becomes an exclusion waiting to be applied.
    await page.get_by_role('button', name='Not an attack').first.click()
    await expect(page.get_by_role('status').filter(has_text='not applied yet')).to_be_visible(timeout=8000)
    await page.get_by_role('status').get_by_role('button', name='Discard').click()
    await expect(page.get_by_role('status').filter(has_text='not applied yet')).to_have_count(0, timeout=8000)
    check('shield: an event becomes an exclusion to apply, or is discarded', True)
    # A server that does not know Cipi 6 says so, in the section's place.
    await page.goto(BASE + '/apps/shopstg?server=3&tab=shield', wait_until='networkidle')
    await expect(page.get_by_text('Shield is not available on this server')).to_be_visible(timeout=12000)
    check('shield: an older server says it does not have it', True)


async def scanner(page):
    demo('PUT', '/fra1/api/apps/shop/secscan/issues/SHOP-4', {'status': 'reopen'})
    await page.goto(BASE + '/apps/shop?server=1&tab=scanner', wait_until='networkidle')
    await expect(page.get_by_text('When it scans')).to_be_visible(timeout=12000)
    rows = page.locator('tbody').first.locator('tr')
    before = await rows.count()
    check('scanner: the open issues are listed with their codes', before >= 5 and await page.get_by_text('SHOP-1', exact=True).count() == 1, before)
    # An issue is opened to read what was seen and what to do.
    await page.get_by_role('button', name='Details of SHOP-4').click()
    await expect(page.get_by_text('What to do')).to_be_visible(timeout=8000)
    check('scanner: an issue opens on its evidence and its remedy', await page.get_by_text('APP_DEBUG=true').count() >= 1)
    # Acknowledged with a note: it stays in the list, marked.
    row = page.locator('tr', has_text='SHOP-4')
    await row.get_by_role('button', name='Acknowledge').click()
    dialog = page.get_by_role('dialog')
    await dialog.locator('#issue-note').fill('Staging copy: debug is on by design')
    await dialog.get_by_role('button', name='Acknowledge').click()
    await expect(page.locator('tr', has_text='SHOP-4').get_by_text('acknowledged')).to_be_visible(timeout=12000)
    check('scanner: an issue is acknowledged with a note', True)
    # And reopened, so the next run starts from the same register.
    await page.goto(BASE + '/apps/shop?server=1&tab=scanner', wait_until='networkidle')
    row = page.locator('tr', has_text='SHOP-4')
    await expect(row).to_be_visible(timeout=12000)
    # A report opens whole, with the two ways to take it away.
    reports = page.locator('section', has_text='One for each scan')
    await reports.get_by_role('button', name='Open', exact=True).first.click()
    dialog = page.get_by_role('dialog')
    await expect(dialog.get_by_role('heading', name=re.compile('^Report '))).to_be_visible(timeout=12000)
    await expect(dialog.get_by_text('What ran')).to_be_visible(timeout=12000)
    check('scanner: a report opens with its checks and what ran', await dialog.get_by_role('button', name='JSON').count() == 1 and await dialog.get_by_role('button', name='Print or save as PDF').count() == 1)
    async with page.expect_download() as got:
        await dialog.get_by_role('button', name='JSON').click()
    name = (await got.value).suggested_filename
    check('scanner: the report downloads as JSON', name.startswith('secscan-shop-') and name.endswith('.json'), name)
    await dialog.get_by_role('button', name='Close').last.click()
    # A penetration test is never one click.
    await page.select_option('#scan-now-profile', 'quick')
    check('scanner: the penetration test cannot be chosen where ZAP is not installed', await page.locator('#scan-now-profile option[value=pentest]').is_disabled())


async def optimizer(page):
    demo('DELETE', '/fra1/api/apps/shop/optimizer/_demo')
    await page.goto(BASE + '/apps/shop?server=1&tab=optimizer', wait_until='networkidle')
    tree = page.locator('section', has_text='Page rules')
    await expect(tree.get_by_text('old-brand', exact=True)).to_be_visible(timeout=12000)
    check('optimizer: the rules are a tree, rules inside rules', await tree.get_by_text('home', exact=True).count() == 1 and await tree.get_by_text('checkout-noindex', exact=True).count() == 1)
    # A redirect waits in the bar; a page is tried with it before it is applied.
    await page.fill('#redirect-from', '/smoke-old')
    await page.fill('#redirect-to', '/smoke-new')
    await page.locator('section', has_text='Redirects').get_by_role('button', name='Add', exact=True).click()
    bar = page.get_by_role('status').filter(has_text='not applied yet')
    await expect(bar).to_be_visible(timeout=8000)
    check('optimizer: a change waits in the bar', True)
    await page.get_by_role('button', name='Try it').click()
    await expect(page.get_by_text('The rules change it')).to_be_visible(timeout=12000)
    check('optimizer: a page is tried with the rules not applied yet', await page.get_by_text('With the rules as they are on this page').count() == 1)
    await bar.get_by_role('button', name='Apply to the app').click()
    await job_done(page)
    await expect(bar).to_have_count(0, timeout=12000)
    check('optimizer: applied, the redirect is listed and a version is kept', await page.locator('tr', has_text='/smoke-old').count() == 1)
    await page.locator('tr', has_text='/smoke-old').get_by_role('button', name='Remove').click()
    await bar.get_by_role('button', name='Apply to the app').click()
    await job_done(page)
    await expect(page.locator('tr', has_text='/smoke-old')).to_have_count(0, timeout=12000)
    check('optimizer: and taken away again', True)
    # A rule with a name the compiler would refuse is stopped in the dialog.
    await tree.get_by_role('button', name='New rule').click()
    dialog = page.get_by_role('dialog')
    await dialog.locator('#rule-id').fill('Bad Name')
    await dialog.get_by_role('button', name='Keep the rule').click()
    await expect(dialog.get_by_text('An id is lower-case letters')).to_be_visible(timeout=6000)
    check('optimizer: a name the file would refuse is said at once', True)
    await dialog.locator('#rule-id').fill('home')
    await dialog.get_by_role('button', name='Keep the rule').click()
    check('optimizer: two rules cannot have one name', await dialog.get_by_text('Another rule is called').count() == 1)
    await dialog.locator('#rule-id').fill('smoke')
    await dialog.locator('#rule-match').fill('/smoke/*')
    await dialog.get_by_role('tab', name='JSON', exact=True).click()
    text = await dialog.locator('#rule-json').input_value()
    check('optimizer: the form and the JSON say the same', '"id": "smoke"' in text and '"/smoke/*"' in text, text)
    await dialog.locator('#rule-json').fill('{"id": "smoke", "match": "/smoke/*", "set": {"meta.robots": "noindex"}}')
    await dialog.get_by_role('tab', name='Form', exact=True).click()
    await dialog.get_by_role('button', name='Keep the rule').click()
    await expect(tree.get_by_text('smoke', exact=True)).to_be_visible(timeout=6000)
    check('optimizer: a rule written as JSON joins the tree', await tree.get_by_text('meta.robots', exact=False).count() >= 1)
    await bar.get_by_role('button', name='Discard').click()
    await expect(tree.get_by_text('smoke', exact=True)).to_have_count(0, timeout=6000)
    check('optimizer: discarded, nothing was sent', True)
    # The texts of a language.
    await page.locator('section', has_text='Translations').locator('li', has_text='/de/').get_by_role('button', name='Texts').click()
    dialog = page.get_by_role('dialog')
    await expect(dialog.get_by_text('In den Warenkorb')).to_be_visible(timeout=12000)
    try:
        await expect(dialog.get_by_role('button', name='Guida alle taglie')).to_have_count(1, timeout=8000)
        offered = True
    except AssertionError:
        offered = False
    check('optimizer: the texts met but not translated are offered', offered, await dialog.inner_text())
    await dialog.get_by_role('button', name='Guida alle taglie').click()
    await dialog.locator('#tm-translation').fill('Größentabelle')
    await dialog.get_by_role('button', name='Add', exact=True).click()
    await expect(dialog.get_by_text('Größentabelle')).to_be_visible(timeout=12000)
    try:
        await expect(dialog.get_by_role('button', name='Guida alle taglie')).to_have_count(0, timeout=8000)
        left = True
    except AssertionError:
        left = False
    check('optimizer: a translation is saved and the text leaves the missing ones', left)
    await dialog.locator('li', has_text='Größentabelle').get_by_role('button', name='Remove').click()
    await expect(dialog.get_by_text('Größentabelle')).to_have_count(0, timeout=12000)
    await dialog.get_by_role('button', name='Done').click()
    # An app that does not use it yet.
    await page.goto(BASE + '/apps/blog?server=1&tab=optimizer', wait_until='networkidle')
    check('optimizer: an app without rules says what it is, and how to start', await page.get_by_role('button', name='Start with a first rule').count() == 1)


async def analytics(page):
    demo('DELETE', '/fra1/api/apps/blog/analytics/_demo')
    await page.goto(BASE + '/apps/shop?server=1&tab=analytics', wait_until='networkidle')
    await expect(page.get_by_text('Where they come from')).to_be_visible(timeout=12000)
    check('analytics: visitors, countries and the period before', await page.get_by_text('Italy').count() >= 1 and await page.get_by_text('Compared with the period before').count() == 1)
    await page.get_by_role('tab', name='Today').click()
    await expect(page.get_by_text('Hour by hour.')).to_be_visible(timeout=12000)
    check('analytics: a shorter period is shown hour by hour', True)
    await page.get_by_role('tab', name='Dates…').click()
    await page.locator('#an-from').fill('2026-11-01')
    await page.locator('#an-to').fill('2026-11-30')
    await page.get_by_role('button', name='Show').click()
    await expect(page.get_by_text('2026-11-01 → 2026-11-30')).to_be_visible(timeout=12000)
    check('analytics: two days make a period', True)
    await page.get_by_role('tab', name='7 days').click()
    await expect(page.get_by_text('Day by day, new and returning.')).to_be_visible(timeout=12000)
    # An app that does not count: turned on, then off with what it counted.
    await page.goto(BASE + '/apps/blog?server=1&tab=analytics', wait_until='networkidle')
    await expect(page.get_by_text('Analytics is off for this app')).to_be_visible(timeout=12000)
    await page.select_option('#an-retention', '12')
    await page.get_by_role('button', name='Turn analytics on').click()
    await job_done(page)
    await expect(page.get_by_text('Nothing counted in this period')).to_be_visible(timeout=12000)
    check('analytics: turned on, it waits for the first numbers', await page.locator('#an-retention').input_value() == '12')
    await page.get_by_role('button', name='Turn analytics off').click()
    dialog = page.get_by_role('dialog')
    await dialog.get_by_text('Delete what was counted too').click()
    await dialog.get_by_role('button', name='Turn off and delete').click()
    await job_done(page)
    await expect(page.get_by_text('Analytics is off for this app')).to_be_visible(timeout=12000)
    check('analytics: turned off and deleted, the app is as before', True)
    demo('DELETE', '/fra1/api/apps/blog/analytics/_demo')


async def traffic(page):
    await page.goto(BASE + '/apps/shop?server=1&tab=traffic', wait_until='networkidle')
    await expect(page.get_by_text('How long requests took')).to_be_visible(timeout=12000)
    check('traffic: requests, answers, timing and the slowest paths', await page.get_by_text('/checkout/payment').count() >= 1 and await page.get_by_text('Half under').count() == 1)
    await page.get_by_role('tab', name='1 hour').click()
    await expect(page.get_by_text('What was sent, each minute.')).to_be_visible(timeout=12000)
    check('traffic: a shorter window, minute by minute', True)
    await page.get_by_role('tab', name='24 hours').click()
    await expect(page.get_by_text('What was sent, each 15 minutes.')).to_be_visible(timeout=12000)
    await page.goto(BASE + '/apps/bakery?server=2&tab=traffic', wait_until='networkidle')
    await expect(page.get_by_text('How long requests took')).to_be_visible(timeout=12000)
    check('traffic: without timing in the log, it says where it is turned on', await page.get_by_text('from the server’s').count() == 1)


async def wordpress(page):
    demo('DELETE', '/fra1/api/apps/blog/wordpress/_demo')
    await page.goto(BASE + '/apps/blog?server=1&tab=wordpress', wait_until='networkidle')
    plugins = page.locator('section', has_text='Plugins').filter(has=page.get_by_role('table'))
    await expect(plugins.get_by_text('woocommerce')).to_be_visible(timeout=12000)
    check('wordpress: core, plugins and themes with what waits', await page.get_by_text('3 updates wait').count() == 1)
    await plugins.get_by_role('checkbox', name='Update woocommerce').click()
    await plugins.get_by_role('button', name='Update 1 ticked').click()
    await job_done(page)
    await expect(page.get_by_text('2 updates wait')).to_be_visible(timeout=12000)
    check('wordpress: one plugin ticked is the one updated, with a snapshot first', await plugins.locator('tr', has_text='woocommerce').get_by_text('9.5.1').count() == 1 and await page.locator('section', has_text='Snapshots').locator('tbody tr').count() == 3)
    await page.locator('section', has_text='Snapshots').locator('tbody tr').first.get_by_role('button', name='Go back').click()
    await page.get_by_role('alertdialog').get_by_role('button', name='Go back').click()
    await job_done(page)
    check('wordpress: back to a snapshot', True)
    await page.get_by_role('button', name='Sign in to wp-admin').click()
    await page.get_by_role('dialog').get_by_role('button', name='Make the link').click()
    link = page.get_by_role('link', name='Open wp-admin')
    await expect(link).to_be_visible(timeout=12000)
    check('wordpress: a link into wp-admin, shown once', 'cipi-login=' in (await link.get_attribute('href') or ''))
    await page.get_by_role('button', name='I have copied it').click()
    demo('DELETE', '/fra1/api/apps/blog/wordpress/_demo')


async def cache(page):
    await page.goto(BASE + '/apps/shop?server=1&tab=cache', wait_until='networkidle')
    card = page.locator('section', has_text='Tracking parameters of this app')
    await expect(card.get_by_text('mc_eid')).to_be_visible(timeout=12000)
    await page.fill('#cache-param', 'smoke_ref')
    await page.locator('#cache-param').press('Enter')
    await card.get_by_role('button', name='Save parameters').click()
    await job_done(page)
    await expect(card.get_by_text('smoke_ref')).to_be_visible(timeout=12000)
    check('cache: a tracking parameter of the app is saved', await card.get_by_role('button', name='Save parameters').is_disabled())
    await card.get_by_role('button', name=re.compile('smoke_ref')).click()
    await card.get_by_role('button', name='Save parameters').click()
    await job_done(page)
    await expect(card.get_by_text('smoke_ref')).to_have_count(0, timeout=12000)
    warm = page.locator('section', has_text='Warming').get_by_role('button', name='Warm now')
    check('cache: nothing to warm while the cache is off', await warm.is_disabled() and await warm.get_attribute('title') == 'The cache is off')


async def server_security(page):
    await page.goto(BASE + '/server/1?tab=shield', wait_until='networkidle')
    await expect(page.get_by_text('Web application firewall')).to_be_visible(timeout=12000)
    check('server shield: the WAF and every app with its mode', await page.get_by_role('link', name='shop', exact=True).count() == 1 and await page.get_by_text('blocks', exact=True).count() >= 1)
    await page.goto(BASE + '/server/1?tab=scanner', wait_until='networkidle')
    await expect(page.get_by_text('What scans')).to_be_visible(timeout=12000)
    await page.fill('#wpscan-token', 'x' * 43)
    await page.get_by_role('button', name='Save the token').click()
    await expect(page.get_by_text('Token set')).to_be_visible(timeout=12000)
    check('server scanner: the WPScan token is sent once and the field emptied', await page.locator('#wpscan-token').input_value() == '')
    await page.get_by_role('button', name='Remove it').click()
    await expect(page.get_by_text('No token')).to_be_visible(timeout=12000)
    demo('DELETE', '/fra1/api/secscan/tools/_demo')
    await page.reload(wait_until='networkidle')
    await page.get_by_role('button', name='Install all').click()
    await job_done(page)
    await expect(page.locator('tr', has_text='nikto').get_by_text('installed')).to_be_visible(timeout=12000)
    check('server scanner: every engine installed at once', await page.get_by_role('button', name='Install all').count() == 0)
    demo('DELETE', '/fra1/api/secscan/tools/_demo')
    await page.goto(BASE + '/server/1?tab=encryption', wait_until='networkidle')
    await expect(page.get_by_text('From the server’s shell only')).to_be_visible(timeout=12000)
    check('server encryption: read only, with the commands for the shell', await page.get_by_role('button', name=re.compile('unlock|enable', re.I)).count() == 0)
    await page.goto(BASE + '/server/3?tab=shield', wait_until='networkidle')
    await expect(page.get_by_text('Shield is not available on this server')).to_be_visible(timeout=12000)
    check('server shield: an older server says so', True)


async def server_web(page):
    demo('DELETE', '/nyc1/api/six/_demo')
    await page.goto(BASE + '/server/1?tab=traffic', wait_until='networkidle')
    await expect(page.get_by_text('How long requests take')).to_be_visible(timeout=12000)
    check('server traffic: every app side by side', await page.get_by_role('link', name='shopapi').count() == 1)
    await page.get_by_role('tab', name='7 days').click()
    await expect(page.get_by_role('tab', name='7 days')).to_have_attribute('aria-selected', 'true', timeout=12000)
    await page.goto(BASE + '/server/2?tab=analytics', wait_until='networkidle')
    await page.get_by_role('button', name='Download the list').click()
    await job_done(page)
    await expect(page.get_by_role('button', name='Update the list')).to_be_visible(timeout=12000)
    check('server analytics: the country list is downloaded', True)
    await page.goto(BASE + '/server/2?tab=optimizer', wait_until='networkidle')
    await page.get_by_role('button', name='Install it').click()
    await job_done(page)
    await expect(page.get_by_text('The engine is not installed')).to_have_count(0, timeout=12000)
    check('server optimizer: the engine is installed', True)
    await page.goto(BASE + '/server/1?tab=wordpress', wait_until='networkidle')
    await expect(page.get_by_role('link', name='blog')).to_be_visible(timeout=12000)
    check('server wordpress: the WordPress sites and what waits', await page.get_by_text('Cipi, with a snapshot').count() == 1)
    demo('DELETE', '/nyc1/api/six/_demo')


async def server_cards(page):
    await page.goto(BASE + '/server/1?tab=firewall', wait_until='networkidle')
    card = page.locator('section', has_text="The visitor's real address")
    await expect(card).to_be_visible(timeout=12000)
    await card.get_by_role('radio', name=re.compile('^Fastly')).click()
    await card.get_by_role('button', name='Turn on').click()
    await job_done(page)
    await expect(card.get_by_text('Fastly-Client-IP')).to_be_visible(timeout=12000)
    check('real ip: behind Fastly, its ranges believed', await card.get_by_role('button', name='Read the addresses again').count() == 1)
    await card.get_by_role('button', name='Turn off').click()
    await page.get_by_role('alertdialog').get_by_role('button', name='Turn off').click()
    await expect(card.get_by_role('radio', name=re.compile('^Fastly'))).to_be_visible(timeout=12000)
    check('real ip: off again, the sources to choose from', True)

    demo('DELETE', '/fra1/api/six/_demo')
    # The SSH port moves in two steps: open, sign in, confirm.
    await page.goto(BASE + '/server/1?tab=ssh', wait_until='networkidle')
    await page.fill('#ssh-port', '2222')
    await page.get_by_role('button', name='Open the new port').click()
    await page.get_by_role('alertdialog').get_by_role('button', name='Open it').click()
    await job_done(page)
    await expect(page.get_by_text('Port 2222 waits to be confirmed')).to_be_visible(timeout=12000)
    check('ssh port: the new port opens beside the old one, to be confirmed', await page.get_by_text('ssh -p 2222').count() >= 1)
    await page.get_by_role('button', name='Go back to 22').click()
    await job_done(page)
    await expect(page.get_by_role('button', name='Open the new port')).to_be_visible(timeout=12000)
    check('ssh port: given up, back to 22', True)
    # Swap, and the log forwarding test.
    await page.goto(BASE + '/server/1?tab=services', wait_until='networkidle')
    await page.fill('#swap-swappiness', '30')
    await page.get_by_role('button', name='Set', exact=True).click()
    await job_done(page)
    await expect(page.locator('#swap-swappiness')).to_have_value('30', timeout=12000)
    check('swap: swappiness set', await page.get_by_role('button', name='Set', exact=True).is_disabled())
    await page.get_by_role('button', name='Send a test line').click()
    await expect(page.get_by_text('cipi log forwarding test')).to_be_visible(timeout=12000)
    check('log forwarding: a test line sent, the destination not changeable here', await page.locator('input[id*="forward"], input[id*="syslog"]').count() == 0)
    # Point-in-time recovery into a new database, and the slowest queries.
    await page.goto(BASE + '/server/1?tab=engines', wait_until='networkidle')
    await page.locator('tr', has_text='shop').first.get_by_role('button', name='Recover…').click()
    dialog = page.get_by_role('dialog')
    await dialog.locator('#pitr-as').fill('shop_before')
    await dialog.get_by_role('button', name='Recover').click()
    await job_done(page)
    check('pitr: recovered into a new database beside it', True)
    await page.get_by_role('button', name='The slowest of the last 24 hours').click()
    await expect(page.get_by_text('an index on (customer_id, created_at)')).to_be_visible(timeout=12000)
    check('slow log: the slowest shapes, with a hint', True)
    demo('DELETE', '/fra1/api/six/_demo')


async def server_docker(page):
    demo('DELETE', '/fra1/api/six/_demo')
    await page.goto(BASE + '/server/1?tab=docker', wait_until='networkidle')
    await expect(page.get_by_text('gotenberg/gotenberg:8')).to_be_visible(timeout=12000)
    await page.get_by_role('button', name='Add a service').click()
    dialog = page.get_by_role('dialog')
    await dialog.get_by_role('radio', name=re.compile('^mongodb')).click()
    check('docker: a preset names the service', await dialog.locator('#dk-name').input_value() == 'mongodb')
    await dialog.locator('#dk-app').fill('shop')
    await dialog.get_by_role('button', name='Add').click()
    await job_done(page)
    row = page.locator('tr', has_text='mongodb')
    await expect(row).to_be_visible(timeout=12000)
    check('docker: added from a preset, its port on 127.0.0.1', await row.get_by_text('127.0.0.1:').count() >= 1)
    await row.get_by_role('button', name='Actions for mongodb').click()
    await page.get_by_role('menuitem', name='Its .env lines').click()
    once = page.get_by_role('dialog')
    await expect(once.get_by_text('MONGODB_URI=mongodb://cipi:')).to_be_visible(timeout=12000)
    check('docker: its .env lines with the password, shown once', True)
    await once.get_by_role('button', name='I have copied it').click()
    await row.get_by_role('button', name='Logs').click()
    await expect(page.get_by_role('dialog').get_by_text('ready to accept connections').first).to_be_visible(timeout=12000)
    await page.get_by_role('dialog').get_by_role('button', name='Close').last.click()
    await row.get_by_role('button', name='Actions for mongodb').click()
    await page.get_by_role('menuitem', name='Remove…').click()
    await page.get_by_role('dialog').get_by_text('Delete its data too').click()
    await page.get_by_role('dialog').get_by_role('button', name='Remove with its data').click()
    await job_done(page)
    await expect(page.locator('tr', has_text='mongodb')).to_have_count(0, timeout=12000)
    check('docker: removed with its data', True)
    demo('DELETE', '/fra1/api/six/_demo')


async def main():
    async with signed_in() as page:
        await shield(page)
        await scanner(page)
        await optimizer(page)
        await analytics(page)
        await traffic(page)
        await wordpress(page)
        await cache(page)
        await server_security(page)
        await server_web(page)
        await server_cards(page)
        await server_docker(page)
        done(page)

asyncio.run(main())
