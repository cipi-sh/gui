#!/usr/bin/env python3
"""Browser checks of the Webdock page, on the demo's stand-in (dev/demo/providers.php): the demo run with
   --providers (./dev/demo.sh --providers) and seeded with them (php dev/demo/seed.php … --providers).
   dev/smoke/webdock.py"""
import asyncio
from playwright.async_api import expect
from common import BASE, check, done, signed_in


async def main():
    async with signed_in() as page:
        await page.goto(BASE + '/infrastructure/webdock', wait_until='networkidle')
        rows = page.locator('tbody tr')
        await expect(page.get_by_role('heading', name='Servers')).to_be_visible(timeout=8000)
        await expect(rows.first).to_be_visible(timeout=8000)
        check('webdock: the servers, every status', await rows.count() == 4, await rows.count())
        check('webdock: an address that is a server of the panel says which', await page.locator('tbody tr', has_text='staging').first.get_by_text('203.0.113.77 → staging').count() >= 1)
        check('webdock: a legacy container is told apart', await page.locator('tbody tr', has_text='legacy-shop').get_by_text('container').count() >= 1)

        # A new server that installs Cipi: no key, refused before anything is made.
        await page.get_by_role('button', name='New server').click()
        dialog = page.get_by_role('dialog')
        await dialog.locator('#infra-name').fill('web-3')
        await dialog.locator('#infra-locationId').select_option(index=1)
        await dialog.locator('#infra-profileSlug').select_option(index=1)
        check('webdock: the image is Ubuntu Noble and Cipi is ticked', await dialog.locator('#infra-imageSlug').input_value() == 'webdock-ubuntu-noble-cloud' and await dialog.get_by_role('checkbox', name='Install Cipi as it starts').is_checked())
        await dialog.get_by_role('button', name='New server').click()
        await expect(page.get_by_text('Choose the key of the cipi user', exact=False).first).to_be_visible(timeout=8000)
        check('webdock: Cipi without a key is refused, in words', True)

        # With the key: Webdock goes on, the page follows its callback.
        await dialog.locator('#infra-key').select_option(label='ops laptop')
        await dialog.get_by_role('button', name='New server').click()
        result = page.get_by_role('dialog')
        await expect(result.get_by_role('heading', name='Webdock is creating web-3')).to_be_visible(timeout=15000)
        text = await result.inner_text()
        check('webdock: what happens next, and how to log in', 'ssh cipi@203.0.113.120' in text and '/var/log/cipi-install.log' in text and 'still working on it' in text, text)
        await result.get_by_role('button', name='Check again').click()
        await expect(page.get_by_text('Webdock: Server provisioned').first).to_be_visible(timeout=8000)
        await expect(page.get_by_role('dialog')).to_have_count(0, timeout=8000)
        check('webdock: once Webdock is done, the dialog closes and says so', True)

        # The script the panel wrote for that key, as Webdock keeps it.
        await page.goto(BASE + '/infrastructure/webdock?tab=scripts', wait_until='networkidle')
        script = page.locator('tbody tr', has_text='Cipi install · ops laptop')
        await expect(script).to_be_visible(timeout=8000)
        await script.get_by_role('button', name='Actions').click()
        await page.get_by_role('menuitem', name='Show').click()
        shown = page.get_by_role('dialog')
        await expect(shown.get_by_text('SSH_PUBKEY', exact=False)).to_be_visible(timeout=8000)
        body = await shown.inner_text()
        check('webdock: the script brings Ubuntu up to date, then installs Cipi with the key', 'full-upgrade' in body and 'https://cipi.sh/setup.sh' in body and body.index('full-upgrade') < body.index('setup.sh'), body[:200])
        await shown.get_by_role('button', name='Done').click()

        # Snapshots: Webdock's own daily ones cannot be deleted from here.
        await page.goto(BASE + '/infrastructure/webdock?tab=snapshots', wait_until='networkidle')
        await expect(page.locator('tbody tr', has_text='before-php-8.5')).to_be_visible(timeout=8000)
        daily = page.locator('tbody tr', has_text='daily')
        await daily.get_by_role('button', name='Actions').click()
        check('webdock: a snapshot Webdock keeps offers no Delete', await page.get_by_role('menuitem', name='Delete').count() == 0 and await page.get_by_role('menuitem', name='Restore').count() == 1)
        await page.keyboard.press('Escape')

        await page.goto(BASE + '/infrastructure/webdock?tab=events', wait_until='networkidle')
        await expect(page.locator('tbody tr', has_text='Provisioning server')).to_be_visible(timeout=8000)
        check('webdock: the events of the account', await page.locator('tbody tr').count() == 3)
        done(page)

asyncio.run(main())
