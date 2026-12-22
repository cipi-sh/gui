"""The commands that give access to a server (cipi api access-commands): the forms where the server lets
   the panel (production), the command to run at its shell where it does not (clients), nothing said where
   it runs an older Cipi (staging). SHOTS=<dir> keeps a picture of each section, light and dark."""
import asyncio
import os

from common import BASE, check, done, signed_in

SHOTS = os.environ.get('SHOTS')


# The three servers of the demo, in the order they are seeded (dev/demo/seed.php).
URLS = {name: f'{BASE}/server/{n}' for n, name in enumerate(('production', 'clients', 'staging'), 1)}


async def main():
    async with signed_in(1440, 1000) as page:
        async def body(name, tab):
            await page.goto(f'{URLS[name]}?tab={tab}', wait_until='networkidle')
            await page.wait_for_timeout(500)
            if SHOTS and name == 'clients':
                for theme in ('light', 'dark'):
                    await page.evaluate('t => document.documentElement.classList.toggle("dark", t === "dark")', theme)
                    await page.screenshot(path=f'{SHOTS}/{tab}-{theme}.png', full_page=True)
                await page.evaluate('() => document.documentElement.classList.remove("dark")')
            return await page.inner_text('main')

        for tab, command in {
            'ssh': 'sudo cipi ssh add', 'zt': 'sudo cipi zt', 'sync': 'sudo cipi sync push --host=', 'backups': 'sudo cipi backup destination add',
        }.items():
            text = await body('clients', tab)
            check(f'clients, {tab}: the command to run on the server', command in text and 'Done on the server, not from here' in text, text[:400])
            check(f'production, {tab}: as before', 'Done on the server, not from here' not in await body('production', tab))
        text = await body('clients', 'backups')
        check('backups: the key is not shown from here, a destination is not added or edited', 'sudo cipi backup key show' in text and 'Add an S3 bucket' not in text and 'Show the key' not in text)
        text = await body('clients', 'ip')
        check('API access: the switch, off, and how to change it', 'What this panel may do to the server' in text and 'sudo cipi api access-commands on' in text)
        check('updates: only stricter from here', 'can only be made stricter' in await body('clients', 'updates'))
        text = await body('production', 'ip')
        check('API access, allowed: how to turn it off', 'sudo cipi api access-commands off' in text)
        check('an older server says nothing of it', 'What this panel may do' not in await body('staging', 'ip'))

        # A phone: nothing wider than the screen.
        await page.set_viewport_size({'width': 390, 'height': 844})
        for tab in ('ssh', 'sync', 'backups', 'ip'):
            await body('clients', tab)
            wide = await page.evaluate('() => document.documentElement.scrollWidth - innerWidth')
            check(f'{tab} on a phone: no sideways scroll', wide <= 0, wide)
        done(page)


asyncio.run(main())
