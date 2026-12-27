#!/usr/bin/env python3
"""The Academy drawer on the demo, including keyboard use and the narrow header."""
import asyncio

from playwright.async_api import expect

from common import BASE, check, done, signed_in


async def main():
    async with signed_in() as page:
        external = []
        page.on('request', lambda request: external.append(request.url) if request.url.startswith('https://cipi.sh/') else None)
        trigger = page.get_by_role('button', name='Cipi Academy')
        drawer = page.get_by_role('dialog', name='Cipi Academy')
        play = drawer.get_by_role('link', name='Watch on cipi.sh')
        for path, topic in [('/apps/shop?server=1&tab=deploy', 'deploy'), ('/server/1?tab=storage', 'storage')]:
            await page.goto(BASE + path, wait_until='networkidle')
            original = page.url
            await trigger.focus()
            await page.keyboard.press('Enter')
            await expect(play).to_have_attribute('href', 'https://cipi.sh/academy#watch-panel' + topic)
            await expect(play).to_have_attribute('rel', 'noopener noreferrer')
            check('context follows the active section', await drawer.locator('pre').inner_text() != '')
            await expect(drawer.get_by_role('button', pressed=True)).to_have_count(1)
            await drawer.get_by_role('button', name='Docker', exact=True).click()
            await expect(play).to_have_attribute('href', 'https://cipi.sh/academy#watch-paneldocker')
            await expect(drawer.locator('pre')).to_have_text('sudo cipi docker show pdf')
            await page.keyboard.press('Escape')
            await expect(drawer).to_have_count(0)
            await expect(trigger).to_be_focused()
            check('returns to the same section', page.url == original)
            await page.set_viewport_size({'width': 360, 'height': 740})

        await trigger.click()
        await expect(drawer.get_by_role('link', name='Exercises')).to_be_visible()
        check('fits the phone', await drawer.evaluate('d => d.scrollWidth <= d.clientWidth && d.getBoundingClientRect().width <= innerWidth'))
        check('no background requests to the Academy', not external)
        done(page)


if __name__ == '__main__':
    asyncio.run(main())
