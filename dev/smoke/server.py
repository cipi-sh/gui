#!/usr/bin/env python3
"""Browser checks of a server's page: every section draws, and the ones with something to do, do it.
   dev/smoke/server.py"""
import asyncio
import re
from playwright.async_api import expect
from common import BASE, check, done, signed_in

# tab → words that are on the page only when its section drew
TABS = {
    'overview': 'Uptime', 'domain': "The server's domain", 'metrics': 'Apps', 'disk': 'Disk', 'php': 'PHP', 'node': 'Node',
    'engines': 'Databases', 'backups': 'What is backed up, by which profile', 'services': 'Services', 'health': 'Health',
    'monitor': 'Monitor', 'smtp': 'Triggers', 'search': 'Meilisearch', 'packages': 'Packages', 'aws': 'AWS for the apps of this server',
    'serverless': 'Lambda for the Laravel apps of this server', 'sync': 'Send apps to another server', 'ssh': 'Authorized keys',
    'firewall': 'Rules', 'certificates': 'Trusted certificate authorities', 'zt': 'Mesh network', 'ip': 'API access',
    'audit': 'Audit trail', 'updates': 'How this server updates Cipi',
}


async def open_tab(page, tab, server=1):
    await page.goto(f'{BASE}/server/{server}?tab={tab}', wait_until='networkidle')


async def main():
    async with signed_in() as page:
        # Every section of the server: its own words, no error notice, nothing left to a placeholder.
        for tab, words in TABS.items():
            await open_tab(page, tab)
            try:
                await expect(page.locator('main').get_by_text(words, exact=False).first).to_be_visible(timeout=12000)
                drawn = True
            except AssertionError:
                drawn = False
            body = await page.locator('main').inner_text()
            check(f'server: {tab} draws', drawn and 'could not be read' not in body and 'Not available on this server' not in body and 'being moved' not in body, body[:160].replace('\n', ' '))

        # Firewall: a port opened to one address is a rule that can be removed; a bad port says why.
        await open_tab(page, 'firewall')
        await expect(page.get_by_text('Open a port').first).to_be_visible(timeout=12000)
        await page.fill('#fw-port', '99999')
        await page.get_by_role('button', name='Open port').click()
        await expect(page.get_by_role('alert').first).to_be_visible(timeout=8000)
        check('firewall: a port that is not one is refused, with why', True)
        await page.fill('#fw-port', '8443')
        await page.fill('#fw-from', '198.51.100.7')
        await page.get_by_role('button', name='Open port').click()
        row = page.locator('tr', has_text='8443')
        await expect(row.first).to_be_visible(timeout=12000)
        check('firewall: a port opened to one address is listed', '198.51.100.7' in await row.first.inner_text())
        await row.first.get_by_role('button', name='Remove').click()
        await page.get_by_role('alertdialog').get_by_role('button', name='Remove').click()
        await expect(page.locator('tr', has_text='8443')).to_have_count(0, timeout=12000)
        check('firewall: and removed again', True)

        # Notifications: a channel is added, paused from its menu, and removed; triggers count what was ticked.
        await open_tab(page, 'smtp')
        await expect(page.get_by_text('Triggers').first).to_be_visible(timeout=12000)
        await page.get_by_role('button', name='Add channel').click()
        dialog = page.get_by_role('dialog')
        await dialog.get_by_role('radio', name=re.compile('^Discord')).click()
        await dialog.locator('#ch-id').fill('smoke')
        await dialog.locator('#ch-url').fill('https://discord.com/api/webhooks/1/abcdefghijklmnop')
        await dialog.get_by_role('button', name=re.compile('^Add Discord')).click()
        await expect(dialog).to_have_count(0, timeout=12000)
        row = page.locator('tr', has_text='smoke')
        await expect(row).to_be_visible(timeout=8000)
        check('notifications: a channel is added', 'Discord' in await row.inner_text())
        check('notifications: its secret address is not on the page', 'abcdefghijklmnop' not in await page.content())
        await row.get_by_role('button', name='Actions for smoke').first.click()
        await page.get_by_role('menuitem', name='Pause').click()
        await expect(row.get_by_text('paused')).to_be_visible(timeout=8000)
        check('notifications: paused from its menu', True)
        await row.get_by_role('button', name='Actions for smoke').first.click()
        await page.get_by_role('menuitem', name='Remove').click()
        await page.get_by_role('alertdialog').get_by_role('button', name='Remove').click()
        await expect(page.locator('tr', has_text='smoke')).to_have_count(0, timeout=12000)
        check('notifications: and removed', True)
        first = page.get_by_role('checkbox').first
        await first.click()
        await expect(page.get_by_text('1 unsaved change')).to_be_visible(timeout=8000)
        await page.get_by_role('button', name='Discard').click()
        await expect(page.get_by_text('unsaved change')).to_have_count(0, timeout=8000)
        check('notifications: a ticked trigger is counted, and discarded', True)

        # Backups: the profile form opens empty, says what is missing, and closes.
        await open_tab(page, 'backups')
        await page.get_by_role('button', name='New profile').click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_role('heading', name='New backup profile')).to_be_visible(timeout=8000)
        await dialog.get_by_role('button', name='Create profile').click()
        await expect(dialog.get_by_role('alert').first).to_be_visible(timeout=8000)
        check('backups: an empty profile says what is missing', True)
        await dialog.get_by_role('button', name='Cancel').click()
        await expect(dialog).to_have_count(0, timeout=8000)
        await page.get_by_role('button', name='Add an S3 bucket').click()
        await expect(page.locator('#s3-secret')).to_be_visible(timeout=8000)
        check('backups: the secret key of a bucket is typed in a password field', await page.locator('#s3-secret').get_attribute('type') == 'password')
        await page.get_by_role('button', name='Cancel').click()
        await page.get_by_role('button', name='List stored runs').click()
        await expect(page.get_by_role('button', name='List again')).to_be_visible(timeout=12000)
        check('backups: the stored runs are listed on demand', True)

        # Audit trail: the chains are verified, and a filter leaves its kind only.
        await open_tab(page, 'audit')
        await page.get_by_role('button', name='Verify the chains').click()
        await expect(page.get_by_text('intact').first).to_be_visible(timeout=12000)
        check('audit: the chains are verified', True)
        await page.select_option('#audit-kind', 'auth.denied')
        await page.get_by_role('button', name='Show', exact=True).click()
        await expect(page.locator('tbody tr').first).to_be_visible(timeout=12000)
        await page.wait_for_timeout(600)
        kinds = await page.locator('tbody tr').evaluate_all("rows => rows.map(r => r.querySelector('[data-slot=badge]')?.textContent.trim())")
        check('audit: a kind filters the list', len(kinds) > 0 and set(kinds) == {'refused'}, kinds[:5])

        # Zero Trust: a lock the server refuses is a disabled button with its reason beside it — never a click that fails.
        await open_tab(page, 'zt')
        await expect(page.get_by_text('Close the server to the world')).to_be_visible(timeout=12000)
        check('zero trust: the mesh says how the panel reaches the server', await page.get_by_text('This panel').count() > 0)

        # Transfer: nothing starts before the connection is checked.
        await open_tab(page, 'sync')
        start = page.get_by_role('button', name='Start the transfer')
        await expect(start).to_be_visible(timeout=12000)
        check('transfer: nothing starts before the connection is checked', await start.is_disabled() and await page.get_by_text('Check the connection first.').count() == 1)

        # A server with an older API: email only, and the sections it does not know say so.
        await open_tab(page, 'smtp', 3)
        await expect(page.get_by_text('Email notifications')).to_be_visible(timeout=12000)
        check('older server: notifications are the one SMTP form', await page.locator('#smtp-pass').get_attribute('type') == 'password')
        done(page)

asyncio.run(main())
