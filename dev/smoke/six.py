#!/usr/bin/env python3
"""Browser checks of what Cipi 6 added to the panel.   dev/smoke/six.py"""
import asyncio
import re
from playwright.async_api import expect
from common import BASE, check, done, signed_in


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


async def main():
    async with signed_in() as page:
        await shield(page)
        done(page)

asyncio.run(main())
