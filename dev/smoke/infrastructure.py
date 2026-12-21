#!/usr/bin/env python3
"""Browser checks of an integration's page, on the demo's stand-in Boogle (dev/demo/api/boogle.php).
   dev/smoke/infrastructure.py"""
import asyncio, os, time
from playwright.async_api import expect
from common import BASE, check, done, signed_in

DEMO = os.environ.get('DEMO', 'http://127.0.0.1:8787')
PROJECT = 'smoke %d' % int(time.time())


async def main():
    async with signed_in() as page:
        # An account of the provider: checked against it before it is saved.
        await page.goto(BASE + '/integrations?category=monitoring', wait_until='networkidle')
        await page.locator('[data-connector=boogle]').click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_role('heading', name='Boogle')).to_be_visible(timeout=8000)
        await page.wait_for_timeout(400)
        if await dialog.get_by_role('button', name='Add another account').count():
            # Left by a run that stopped half way: start again from none.
            await dialog.get_by_role('button', name='Remove Boogle — demo').click()
            await page.get_by_role('alertdialog').get_by_role('button', name='Remove').click()
            await expect(dialog.locator('#conn-name')).to_be_visible(timeout=8000)
        if True:
            await dialog.locator('#conn-name').fill('Boogle — demo')
            await dialog.locator('#conn-url').fill(DEMO + '/boogle')
            await dialog.locator('#conn-token').fill('demo-token-0001')
            await dialog.get_by_role('button', name='Check & add').click()
            await expect(dialog.get_by_role('cell', name='Boogle — demo', exact=True)).to_be_visible(timeout=15000)
            check('infrastructure: an account is checked with the provider and saved', await dialog.get_by_text('6 projects', exact=False).count() >= 1, await dialog.inner_text())
            html = await page.content()
            check('infrastructure: the token typed is not in the page once saved', 'demo-token-0001' not in html)
            await dialog.get_by_role('button', name='Done').click()
        await expect(page.get_by_role('dialog')).to_have_count(0, timeout=8000)

        # Its page: the sections the connector describes, the first one open.
        await page.goto(BASE + '/infrastructure/boogle', wait_until='networkidle')
        rows = page.locator('tbody tr')
        await expect(page.get_by_role('heading', name='Projects')).to_be_visible(timeout=8000)
        await expect(rows.first).to_be_visible(timeout=8000)
        check('infrastructure: the list is read from the provider', await rows.count() >= 5 and await page.get_by_role('link', name='https://shop.example.com').count() == 1, await rows.count())
        html = await page.content()
        check('infrastructure: what the provider keeps secret stays out of the page', 'bgl_' not in html and 'api_token' not in html)

        # The search narrows the list as one types.
        await page.get_by_label('Search Projects').fill('bakery')
        await expect(rows).to_have_count(1, timeout=8000)
        check('infrastructure: the search narrows the list', True)
        await page.get_by_label('Search Projects').fill('')
        await expect(rows.nth(4)).to_be_visible(timeout=8000)

        # A list action with a form: a project made, its .env shown once.
        await page.get_by_role('button', name='New project').click()
        dialog = page.get_by_role('dialog')
        await dialog.get_by_role('button', name='New project').click()
        await expect(dialog.get_by_role('alert').first).to_be_visible(timeout=8000)
        check('infrastructure: a form says what is missing', True)
        await dialog.locator('#infra-title').fill(PROJECT)
        await dialog.locator('#infra-group_id').select_option(label='Clients')
        await dialog.get_by_role('button', name='New project').click()
        result = page.get_by_role('dialog')
        await expect(result.get_by_text('BOOGLE_PROJECT_KEY', exact=False)).to_be_visible(timeout=15000)
        check('infrastructure: the answer of an action is shown', True)
        await result.get_by_role('button', name='Done').click()
        row = page.locator('tbody tr', has_text=PROJECT)
        await expect(row).to_be_visible(timeout=8000)

        # A row action that runs at once, one that asks first.
        await row.get_by_role('button', name='Actions').click()
        await page.get_by_role('menuitem', name='Stop checking uptime').click()
        await expect(row.locator('td').nth(2)).to_have_text('no', timeout=8000)
        check('infrastructure: a row action runs and the list is read again', True)
        await row.get_by_role('button', name='Actions').click()
        await page.get_by_role('menuitem', name='Delete').click()
        confirm = page.get_by_role('alertdialog')
        await expect(confirm.get_by_text('Delete the project and its exceptions?')).to_be_visible(timeout=8000)
        await confirm.get_by_role('button', name='Delete').click()
        await expect(page.locator('tbody tr', has_text=PROJECT)).to_have_count(0, timeout=8000)
        check('infrastructure: a dangerous action asks first', True)

        # A row opens a list of its own, and the way back.
        await page.locator('tbody tr', has_text='shopapi').get_by_role('button', name='Exceptions').click()
        await expect(page.get_by_role('heading', name='Exceptions · shopapi')).to_be_visible(timeout=8000)
        check('infrastructure: a row opens its own list, kept in the address', 'tab=project-exceptions' in page.url, page.url)
        await page.reload(wait_until='networkidle')
        await expect(page.get_by_role('heading', name='Exceptions · shopapi')).to_be_visible(timeout=8000)
        check('infrastructure: the address opens that list again', await page.locator('tbody tr').count() >= 1 and '[object' not in page.url, page.url)
        await page.get_by_role('button', name='Projects').first.click()
        await expect(page.get_by_role('heading', name='Projects')).to_be_visible(timeout=8000)

        # Another section, from the section column; its filter reads the list again.
        await page.get_by_role('button', name='Open exceptions').first.click()
        await expect(page.get_by_role('heading', name='Open exceptions')).to_be_visible(timeout=8000)
        opened = await rows.count()
        await page.get_by_label('Status').select_option('')
        await page.wait_for_timeout(1500)
        check('infrastructure: a filter reads the list again', await rows.count() > opened, '%d → %d' % (opened, await rows.count()))

        # The account is removed from the panel after a confirmation; the page of the integration then says there is none.
        await page.goto(BASE + '/integrations?category=monitoring', wait_until='networkidle')
        await page.locator('[data-connector=boogle]').click()
        dialog = page.get_by_role('dialog')
        await dialog.get_by_role('button', name='Remove Boogle — demo').click()
        await page.get_by_role('alertdialog').get_by_role('button', name='Remove').click()
        await expect(dialog.locator('#conn-name')).to_be_visible(timeout=8000)
        await dialog.get_by_role('button', name='Done').click()
        await page.goto(BASE + '/infrastructure/boogle', wait_until='networkidle')
        await expect(page.get_by_text('No Boogle account yet')).to_be_visible(timeout=8000)
        check('infrastructure: an account is removed, and its page says there is none', True)

        # The demo keeps an account of the stand-in, for whoever opens the page next.
        await page.get_by_role('link', name='Add an account').click()
        await page.locator('[data-connector=boogle]').click()
        dialog = page.get_by_role('dialog')
        await dialog.locator('#conn-name').fill('Boogle — demo')
        await dialog.locator('#conn-url').fill(DEMO + '/boogle')
        await dialog.locator('#conn-token').fill('demo-token-0001')
        await dialog.get_by_role('button', name='Check & add').click()
        await expect(dialog.get_by_role('cell', name='Boogle — demo', exact=True)).to_be_visible(timeout=15000)
        check('infrastructure: the empty page leads to where an account is added', True)
        done(page)

asyncio.run(main())
