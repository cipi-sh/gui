#!/usr/bin/env python3
"""Browser checks of the Databases page on the demo API.   dev/smoke/databases.py"""
import asyncio
import re
from playwright.async_api import expect
from common import BASE, check, done, signed_in


async def main():
    async with signed_in() as page:
        await page.goto(BASE + '/databases', wait_until='networkidle')
        rows = page.locator('tbody tr')
        await expect(rows.first).to_be_visible(timeout=8000)
        total = await rows.count()
        check('databases: every server is listed', total >= 9, total)

        # The engine filter, then the search, narrow the list; the footer says how many are shown.
        await page.get_by_role('button', name='Engine').click()
        await page.get_by_role('menuitemradio', name='PostgreSQL').click()
        await expect(rows).to_have_count(2, timeout=8000)
        check('databases: the engine filter narrows the list', await rows.count() == 2)
        await page.get_by_role('button', name='Engine').click()
        await page.get_by_role('menuitemradio', name='All engines').click()
        await expect(rows).to_have_count(total, timeout=8000)
        await page.get_by_label('Search databases').fill('bakery')
        await expect(rows).to_have_count(1, timeout=8000)
        check('databases: the search narrows the list', await page.get_by_text('1 of %d databases' % total).count() == 1)
        await page.get_by_label('Search databases').fill('')
        await expect(rows).to_have_count(total, timeout=8000)

        # A server picked from a row: only its databases, said in the heading.
        await page.get_by_title('Only the databases on staging').first.click()
        await expect(page.get_by_text('Show every server')).to_be_visible(timeout=8000)
        check('databases: a server narrows the page', await rows.count() < total and 'Databases · staging' in await page.title(), await page.title())
        await page.get_by_text('Show every server').click()
        await expect(rows).to_have_count(total, timeout=8000)

        # A new database: the job runs in its overlay and shows the password once.
        await page.get_by_role('button', name='New database').click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_text('Create database').first).to_be_visible()
        await dialog.get_by_role('button', name='Create database').click()
        await expect(dialog.get_by_text('required', exact=False).first).to_be_visible(timeout=8000)
        check('databases: a name is asked for', True)
        await dialog.locator('#db-name').fill('smokedb')
        await dialog.get_by_role('button', name='Create database').click()
        await expect(page.get_by_text('smokedb').first).to_be_visible(timeout=20000)
        await page.wait_for_timeout(2500)
        body = await page.locator('body').inner_text()
        check('databases: the new database is created by a job', 'smokedb' in body, body[-300:])
        close = page.get_by_role('button', name='Close')
        if await close.count():
            await close.first.click()

        # Restore asks for the database's name before it replaces anything.
        await page.goto(BASE + '/databases', wait_until='networkidle')
        await page.get_by_role('button', name='Restore analytics').click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_text('The dump replaces the current contents of')).to_be_visible(timeout=8000)
        await dialog.get_by_role('button', name='Restore').click()
        await page.wait_for_timeout(1200)
        check('databases: restore wants the name typed', await dialog.count() == 1 and await dialog.locator('p.text-destructive, [data-slot=field-error]').count() > 0, await dialog.inner_text())
        await dialog.get_by_role('button', name='Cancel').click()
        await expect(dialog).to_have_count(0, timeout=8000)

        # A dump from this computer: sent in pieces, then restored by a job that deletes it.
        import gzip, os, tempfile
        dump = os.path.join(tempfile.mkdtemp(), 'analytics_smoke.sql.gz')
        with gzip.open(dump, 'wb') as f:
            f.write(b'-- smoke\n' + os.urandom(1024 * 300))
        await page.get_by_role('button', name='Restore analytics').click()
        dialog = page.get_by_role('dialog')
        await dialog.get_by_role('tab', name='Upload a dump').click()
        await expect(dialog.locator('#restore-upload')).to_be_visible(timeout=8000)
        await dialog.locator('#restore-upload').set_input_files(dump)
        await dialog.get_by_role('button', name='Upload and restore').click()
        await expect(dialog.get_by_text('Type the database name to confirm.')).to_be_visible(timeout=8000)
        check('databases: an upload wants the name typed too', True)
        await dialog.locator('#restore-confirm').fill('analytics')
        await dialog.get_by_role('button', name='Upload and restore').click()
        await expect(page.get_by_text('Uploaded dump deleted')).to_be_visible(timeout=30000)
        check('databases: a dump is uploaded in pieces and restored', True)
        await page.get_by_role('button', name='Done').click()

        # A database is shown as an app's, and the label is taken off again.
        await page.goto(BASE + '/databases', wait_until='networkidle')
        await page.get_by_role('button', name='Link analytics to an app').click()
        dialog = page.get_by_role('dialog')
        await dialog.locator('#link-app').select_option('shop')
        await dialog.get_by_role('button', name='Link', exact=True).click()
        row = page.locator('tbody tr', has_text='analytics')
        await expect(row.get_by_text('linked', exact=True)).to_be_visible(timeout=8000)
        check('databases: a database is linked to an app', await row.get_by_role('link', name='shop').count() == 1)
        await page.get_by_role('button', name='Link analytics to an app').click()
        await page.get_by_role('dialog').get_by_role('button', name='Remove the link').click()
        await expect(row.get_by_text('linked', exact=True)).to_have_count(0, timeout=8000)
        check('databases: and the link is removed', True)

        # A backup: where its dump is, and the dump itself on this computer — where the panel's token may.
        await page.goto(BASE + '/databases', wait_until='networkidle')
        await page.get_by_role('button', name='Back up analytics').click()
        dialog = page.get_by_role('dialog')
        await expect(dialog.get_by_text('The dump is on the server')).to_be_visible(timeout=20000)
        async with page.expect_download(timeout=15000) as coming:
            await dialog.get_by_role('button', name='Download').click()
        download = await coming.value
        with gzip.open(await download.path()) as f:
            text = f.read().decode()
        check('databases: the dump of a backup is downloaded, whole', re.fullmatch(r'mariadb_analytics_\d{8}_\d{6}\.sql\.gz', download.suggested_filename) and text.startswith('-- Cipi demo: analytics') and text.rstrip().endswith(';'), download.suggested_filename)
        check('databases: … and the dialog is still there', await dialog.get_by_text('The dump is on the server').count() == 1)
        await dialog.get_by_role('button', name='Done').click()
        await page.locator('tbody tr', has_text='staging').first.get_by_role('button', name=re.compile('^Back up ')).click()
        await expect(dialog.get_by_text('has to name the dbs-download permission')).to_be_visible(timeout=20000)
        check('databases: a token without the permission: what to run, and no button', await dialog.get_by_role('button', name='Download').count() == 0 and await dialog.get_by_text('--abilities=dbs-download').count() == 1)
        await dialog.get_by_role('button', name='Done').click()

        # A new password is asked twice: the row's button, then the confirmation.
        await page.get_by_role('button', name='New password for analytics').click()
        confirm = page.get_by_role('alertdialog')
        await expect(confirm.get_by_text('Generate a new password for analytics?')).to_be_visible(timeout=8000)
        await confirm.get_by_role('button', name='Cancel').click()
        await expect(confirm).to_have_count(0, timeout=8000)
        check('databases: a new password is confirmed first', True)
        done(page)

asyncio.run(main())
