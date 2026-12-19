#!/usr/bin/env python3
"""Browser checks of the panel on the demo API: sign in, open an app, use its page as a person would.
   dev/smoke/app.py            (GUI=http://127.0.0.1:8000, admin@cipi.local / admin, the demo servers seeded)
   Prints one line per check and exits 1 when one failed."""
import asyncio, os, sys
from playwright.async_api import async_playwright, expect

BASE = os.environ.get('GUI', 'http://127.0.0.1:8000')
CHROME = os.environ.get('CHROME', '/usr/bin/google-chrome')
failed = []


def check(name, ok, detail=''):
    print(('ok   ' if ok else 'FAIL ') + name + (' — ' + detail if detail and not ok else ''))
    if not ok:
        failed.append(name)


async def main():
    async with async_playwright() as p:
        browser = await p.chromium.launch(executable_path=CHROME, args=['--no-sandbox'])
        page = await (await browser.new_context(viewport={'width': 1440, 'height': 900})).new_page()
        errors = []
        page.on('pageerror', lambda e: errors.append('pageerror: %s' % e))
        page.on('console', lambda m: errors.append('console: ' + m.text) if m.type == 'error' else None)
        page.on('response', lambda r: errors.append('HTTP %s %s' % (r.status, r.url)) if r.status >= 500 else None)

        await page.goto(BASE + '/login', wait_until='networkidle')
        await page.fill('input[type=email]', 'admin@cipi.local')
        await page.fill('input[type=password]', 'admin')
        await page.keyboard.press('Enter')
        await page.wait_for_url(lambda url: '/login' not in url, timeout=8000)
        check('sign in', '/login' not in page.url)

        # The list of apps, filtered as one types.
        await page.goto(BASE + '/apps', wait_until='networkidle')
        await expect(page.get_by_role('link', name='shop', exact=True).first).to_be_visible(timeout=8000)
        await page.get_by_label('Search apps').fill('bakery')
        await page.wait_for_timeout(900)
        check('apps: search narrows the list', await page.get_by_role('link', name='shop', exact=True).count() == 0 and await page.get_by_role('link', name='bakery', exact=True).count() > 0)

        # An app: its sections are tabs of one screen, kept in the address.
        await page.goto(BASE + '/apps/shop?server=1', wait_until='networkidle')
        await expect(page.get_by_role('heading', name='shop', exact=True)).to_be_visible()
        await page.get_by_role('button', name='Routing').first.click()
        await expect(page.get_by_text('Whole-app redirect')).to_be_visible(timeout=8000)
        check('app: a section opens and is in the address', 'tab=routing' in page.url, page.url)

        # A path redirect: added, listed, removed after a confirmation.
        await page.fill('#pr-from', '/smoke/')
        await page.fill('#pr-to', 'https://example.com/smoke/')
        await page.get_by_role('button', name='Add redirect').click()
        added = page.locator('li', has_text='/smoke/')
        await expect(added).to_be_visible(timeout=8000)
        check('routing: a path redirect is added', True)
        await added.get_by_role('button', name='Remove').click()
        await page.get_by_role('alertdialog').get_by_role('button', name='Remove').click()
        await expect(added).to_have_count(0, timeout=8000)
        check('routing: it is removed after the confirmation', True)

        # The environment: a value typed is counted as a change and can be discarded.
        await page.get_by_role('button', name='Environment').first.click()
        value = page.get_by_label('Value of APP_NAME')
        await expect(value).to_be_visible(timeout=8000)
        before = await value.input_value()
        await value.fill(before + ' smoke')
        await expect(page.get_by_text('1 unsaved change')).to_be_visible(timeout=8000)
        check('env: a typed value is an unsaved change', await value.input_value() == before + ' smoke')
        await page.get_by_role('button', name='Discard').click()
        await expect(page.get_by_label('Value of APP_NAME')).to_have_value(before, timeout=8000)
        check('env: discard puts the value back', True)

        # A command: the job's output is shown while it runs and when it ends.
        await page.get_by_role('button', name='Artisan').first.click()
        await page.get_by_label('Artisan command').fill('about')
        await page.get_by_role('button', name='Run').click()
        overlay = page.get_by_role('dialog')
        await expect(overlay).to_be_visible(timeout=8000)
        await expect(overlay.get_by_role('button', name='Done')).to_be_visible(timeout=30000)
        check('artisan: the job runs and ends in its overlay', True)
        await overlay.get_by_role('button', name='Done').click()
        await expect(overlay).to_have_count(0, timeout=8000)

        # Metrics: a screen of its own inside the page, with its charts.
        await page.get_by_role('button', name='Metrics').first.click()
        await expect(page.get_by_text('Collected every minute')).to_be_visible(timeout=15000)
        check('metrics: charts are drawn', await page.locator('.recharts-surface').count() >= 3)
        await page.get_by_role('tab', name='7d').click()
        await page.wait_for_timeout(1500)
        check('metrics: the range changes', await page.get_by_role('tab', name='7d').get_attribute('aria-selected') == 'true')

        # Logs: another screen inside the page.
        await page.get_by_role('button', name='Logs').first.click()
        await expect(page.get_by_role('tab', name='Nginx')).to_be_visible(timeout=15000)
        await page.get_by_role('tab', name='Nginx').click()
        await page.wait_for_timeout(1200)
        check('logs: a kind of log is chosen', await page.get_by_role('tab', name='Nginx').get_attribute('aria-selected') == 'true')

        check('no error in the browser', errors == [], '; '.join(errors[:4]))
        await browser.close()
    sys.exit(1 if failed else 0)


asyncio.run(main())
