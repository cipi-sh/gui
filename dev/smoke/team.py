#!/usr/bin/env python3
"""Browser checks of the Team page: an invite made, its link used by someone else, the account's access edited, the account removed.
   dev/smoke/team.py"""
import asyncio, re, time
from playwright.async_api import expect
from common import BASE, check, done, signed_in


async def main():
    async with signed_in() as page:
        await page.goto(BASE + '/team', wait_until='networkidle')
        html = await page.content()

        # An invite: a user who may deploy one app and view a server.
        await page.get_by_role('button', name='Invite', exact=True).click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_role('checkbox', name='Deploy on shop', exact=True)).to_be_visible(timeout=15000)
        await dialog.locator('#invite-label').fill('Smoke — check')
        await dialog.get_by_role('checkbox', name='Deploy on shop', exact=True).click()
        await dialog.get_by_label('Access to clients').select_option('view')
        view = dialog.get_by_role('checkbox', name='View on bakery', exact=True)
        check('team: a server viewed shows its apps as viewed', await view.is_checked() and await view.is_disabled())
        await dialog.get_by_role('button', name='Create invite link').click()
        await expect(dialog.get_by_text('Invite link ready')).to_be_visible(timeout=8000)
        await dialog.get_by_role('button', name='Done').click()
        await expect(page.get_by_role('dialog')).to_have_count(0, timeout=8000)
        row = page.locator('tbody tr', has_text='Smoke — check')
        await expect(row).to_be_visible(timeout=8000)
        check('team: the invite is listed with what it gives', await row.get_by_text('1 server · 1 app').count() >= 1, await row.inner_text())

        # The list carries no token: the link is asked for, one invite at a time.
        html = await page.content()
        check('team: no invite link is in the page until asked for', '/invite/' not in html)
        await row.get_by_role('button', name='Show link').click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_text('Invite link', exact=True).first).to_be_visible(timeout=8000)
        link = re.search(r'https?://\S+/invite/[A-Za-z0-9]+', await dialog.inner_text())
        check('team: the link is shown when asked for', link is not None)
        await dialog.get_by_role('button', name='Done').click()

        # Someone else opens it and makes the account.
        email = 'smoke%d@cipi.local' % int(time.time())
        other = await page.context.browser.new_context()
        guest = await other.new_page()
        await guest.goto(link.group(0), wait_until='networkidle')
        await guest.locator('input[name=name], #name').first.fill('Smoke Check')
        await guest.locator('input[type=email]').fill(email)
        for field in await guest.locator('input[type=password]').all():
            await field.fill('Sm0ke-Check-Passw0rd!')
        await guest.keyboard.press('Enter')
        await guest.wait_for_url(lambda url: '/invite/' not in url, timeout=10000)
        check('team: the invite makes an account', '/invite/' not in guest.url, guest.url)
        await other.close()

        # The account is in the list; its access is what the invite gave, and can be changed.
        await page.reload(wait_until='networkidle')
        row = page.locator('tbody tr', has_text=email)
        await expect(row).to_be_visible(timeout=8000)
        check('team: the new account is listed with its access', await row.get_by_text('1 server · 1 app').count() >= 1, await row.inner_text())
        await row.get_by_role('button', name='Edit access').click()
        dialog = page.get_by_role('dialog')
        deploy = dialog.get_by_role('checkbox', name='Deploy on shop', exact=True)
        await expect(deploy).to_be_visible(timeout=15000)
        check('team: the editor opens on what the account has', await deploy.is_checked() and await dialog.get_by_label('Access to clients').input_value() == 'view')
        await dialog.get_by_role('checkbox', name='Logs on shop', exact=True).click()
        await dialog.get_by_role('checkbox', name='Deploy on blog', exact=True).click()
        await dialog.get_by_role('button', name='Save access').click()
        await expect(dialog).to_have_count(0, timeout=8000)
        await expect(row.locator('td').nth(3)).to_have_text('1 server · 2 apps', timeout=8000)
        check('team: access is saved', True)

        # Removed after a confirmation.
        await row.get_by_role('button', name='More actions for Smoke Check').click()
        await page.get_by_role('menuitem', name='Remove').click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_text('They can no longer sign in', exact=False)).to_be_visible(timeout=8000)
        await dialog.get_by_role('button', name='Remove').click()
        await expect(page.locator('tbody tr', has_text=email)).to_have_count(0, timeout=8000)
        check('team: the account is removed', True)

        # An invite is revoked after a confirmation.
        await page.get_by_role('button', name='Invite', exact=True).click()
        dialog = page.get_by_role('dialog')
        await dialog.locator('#invite-label').fill('Smoke — revoke')
        await dialog.get_by_role('button', name='Create invite link').click()
        await expect(dialog.get_by_text('Invite link ready')).to_be_visible(timeout=8000)
        await dialog.get_by_role('button', name='Done').click()
        row = page.locator('tbody tr', has_text='Smoke — revoke')
        await row.get_by_role('button', name='Revoke').click()
        await page.get_by_role('alertdialog').get_by_role('button', name='Revoke').click()
        await expect(page.locator('tbody tr', has_text='Smoke — revoke')).to_have_count(0, timeout=8000)
        check('team: an invite is revoked', True)
        done(page)

asyncio.run(main())
