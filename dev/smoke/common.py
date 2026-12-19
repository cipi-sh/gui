"""What every browser check of the panel shares: a signed-in page on the demo API, and the tally.
   GUI=http://127.0.0.1:8000 (admin@cipi.local / admin, the demo servers seeded)."""
import os
from contextlib import asynccontextmanager
from playwright.async_api import async_playwright

BASE = os.environ.get('GUI', 'http://127.0.0.1:8000')
CHROME = os.environ.get('CHROME', '/usr/bin/google-chrome')
failed = []


def check(name, ok, detail=''):
    print(('ok   ' if ok else 'FAIL ') + name + (' — ' + str(detail) if detail and not ok else ''))
    if not ok:
        failed.append(name)


@asynccontextmanager
async def signed_in(width=1440, height=900):
    """A page signed in as the demo admin; `page.errors` collects what the browser complained about."""
    async with async_playwright() as p:
        browser = await p.chromium.launch(executable_path=CHROME, args=['--no-sandbox'])
        page = await (await browser.new_context(viewport={'width': width, 'height': height})).new_page()
        page.errors = []
        page.on('pageerror', lambda e: page.errors.append('pageerror: %s' % e))
        page.on('console', lambda m: page.errors.append('console: ' + m.text) if m.type == 'error' else None)
        page.on('response', lambda r: page.errors.append('HTTP %s %s' % (r.status, r.url)) if r.status >= 500 else None)
        await page.goto(BASE + '/login', wait_until='networkidle')
        await page.fill('input[type=email]', 'admin@cipi.local')
        await page.fill('input[type=password]', 'admin')
        await page.keyboard.press('Enter')
        await page.wait_for_url(lambda url: '/login' not in url, timeout=8000)
        try:
            yield page
        finally:
            await browser.close()


def done(page):
    check('no browser error', not page.errors, ' | '.join(page.errors[:4]))
    raise SystemExit(1 if failed else 0)
