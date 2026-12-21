#!/usr/bin/env python3
"""Browser checks of the Integrations page.   dev/smoke/integrations.py"""
import asyncio
from playwright.async_api import expect
from common import BASE, check, done, signed_in


async def main():
    async with signed_in() as page:
        await page.goto(BASE + '/integrations', wait_until='networkidle')
        tiles = page.locator('[data-connector]')
        await expect(tiles.first).to_be_visible(timeout=8000)
        everything = await tiles.count()
        check('integrations: every provider is listed, group by group', everything > 20 and await page.locator('[data-connector-group]').count() >= 5, everything)

        # A group from the section column: the same list, shorter, and in the address.
        await page.get_by_role('link', name='Domains and DNS').first.click()
        await page.wait_for_url(lambda url: 'category=dns' in url, timeout=8000)
        await expect(page.locator('[data-connector=cloudflare]')).to_be_visible(timeout=8000)
        check('integrations: a group shows its providers only', await tiles.count() < everything and await page.locator('[data-connector-group]').count() == 1, await tiles.count())

        # A provider with no account opens on its form, with where to make the credentials.
        await page.locator('[data-connector=cloudflare]').click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_text('Where to make the credentials')).to_be_visible(timeout=8000)
        await dialog.get_by_role('button', name='Check & add').click()
        await expect(dialog.get_by_text('The name field is required.')).to_be_visible(timeout=8000)
        check('integrations: an empty form says what is missing', await dialog.get_by_role('alert').count() >= 2)
        token = dialog.locator('#conn-token')
        check('integrations: a secret is typed in a password field', await token.get_attribute('type') == 'password')
        await dialog.get_by_role('button', name='Done').click()
        await expect(dialog).to_have_count(0, timeout=8000)
        check('integrations: the dialog closes', True)
        done(page)

asyncio.run(main())
