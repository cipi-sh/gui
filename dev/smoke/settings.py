#!/usr/bin/env python3
"""Browser checks of the Settings page.   dev/smoke/settings.py"""
import asyncio
from playwright.async_api import expect
from common import BASE, check, done, signed_in


async def main():
    async with signed_in() as page:
        await page.goto(BASE + '/settings', wait_until='networkidle')
        for heading in ['Panel', 'Profile', 'Password', 'Two-factor authentication', 'Passkeys', 'About']:
            await expect(page.get_by_role('heading', name=heading, exact=True)).to_be_visible(timeout=8000)
        check('settings: every section is drawn, the passkeys one included', True)

        # The language of the account: saved with the profile, and the page is read again in it.
        await page.select_option('#profile-locale', 'it')
        await page.get_by_role('button', name='Save profile').click()
        await page.wait_for_function("document.documentElement.lang === 'it'", timeout=8000)
        check('settings: the language chosen is the page\'s', await page.evaluate('document.documentElement.lang') == 'it')
        check('settings: and stays chosen', await page.input_value('#profile-locale') == 'it')
        await page.select_option('#profile-locale', '')
        await page.locator('form:has(#profile-locale) button[type=submit]').click()
        await page.wait_for_function("document.documentElement.lang === 'en'", timeout=8000)
        check('settings: back to the browser\'s language', await page.input_value('#profile-locale') == '')

        # The time zone: the browser's is offered, a zone saved is the one times are shown in.
        await page.select_option('#profile-timezone', 'Europe/Rome')
        await page.get_by_role('button', name='Save profile').click()
        await page.wait_for_timeout(1500)
        await page.reload(wait_until='networkidle')
        check('settings: the time zone is saved', await page.input_value('#profile-timezone') == 'Europe/Rome')
        await page.select_option('#profile-timezone', 'UTC')
        await page.get_by_role('button', name='Save profile').click()
        await page.wait_for_timeout(1500)

        # A password change says what is missing, under its field.
        await page.get_by_role('button', name='Change password').click()
        await expect(page.locator('form:has(#pw-current) [role=alert]').first).to_be_visible(timeout=8000)
        check('settings: an empty password form says what is missing', True)

        # 2FA: the setup shows a QR code and its key; cancelled, nothing is turned on.
        await page.get_by_role('button', name='Set up 2FA').click()
        await expect(page.get_by_alt_text('QR code for the authenticator app')).to_be_visible(timeout=8000)
        key = await page.get_by_text('Setup key', exact=True).count()
        await page.get_by_role('button', name='Turn on 2FA').click()
        await expect(page.locator('form:has(#tfa-code) [role=alert]').first).to_be_visible(timeout=8000)
        await page.get_by_role('button', name='Cancel').click()
        await expect(page.get_by_role('button', name='Set up 2FA')).to_be_visible(timeout=8000)
        check('settings: 2FA setup opens, wants a code, and can be cancelled', key == 1)

        # The panel's settings are the admins': saved, the page comes back with them.
        await page.select_option('#panel-server-nav', 'picker')
        await page.get_by_role('button', name='Save panel settings').click()
        await page.wait_for_timeout(1500)
        await page.wait_for_load_state('networkidle')
        check('settings: the panel settings are saved', await page.input_value('#panel-server-nav') == 'picker')
        await page.select_option('#panel-server-nav', 'sidebar')
        await page.get_by_role('button', name='Save panel settings').click()
        await page.wait_for_timeout(1500)
        done(page)

asyncio.run(main())
