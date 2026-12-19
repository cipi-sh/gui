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


async def main():
    async with signed_in() as page:
        await shield(page)
        await scanner(page)
        done(page)

asyncio.run(main())
