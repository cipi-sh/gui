#!/usr/bin/env python3
"""The panel's screenshots for cipi.sh, taken on the demo (see dev/README.md, "Screenshots").

    ./dev/demo.sh --reset                       # in another terminal: demo API + panel on :8000
    python3 dev/screenshots.py                  # every shot, light and dark, into docs/screenshots
    python3 dev/screenshots.py apps passkeys    # only these
    python3 dev/screenshots.py --list           # the names, with what each frames

Each shot frames the part of a page it is about — a few cards, a dialog, a list — never a whole page
squeezed into a column of the site: the text of the panel stays as large as it is in the panel. Pages are
rendered at 2x; `<name>.webp` is the dark one, `<name>-light.webp` the light one. A shot made for a card of
a landing page (`aspect`) has the card's proportions, so nothing of it is cut there.

Needs Python 3, Playwright (pip install playwright) and a Chrome or Chromium (CIPI_SHOTS_CHROME).
"""
import asyncio
import io
import json
import os
import sys
import urllib.request

from PIL import Image
from playwright.async_api import async_playwright

BASE = os.environ.get('CIPI_SHOTS_URL', 'http://127.0.0.1:8000').rstrip('/')
DEMO = os.environ.get('CIPI_SHOTS_DEMO', 'http://127.0.0.1:8787').rstrip('/')
OUT = os.environ.get('CIPI_SHOTS_OUT', os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'docs', 'screenshots'))
CHROME = os.environ.get('CIPI_SHOTS_CHROME') or next((p for p in ('/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/usr/bin/chromium', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome') if os.path.exists(p)), None)
SCALE = 2
TOTP_SECRET = os.environ.get('CIPI_SHOTS_TOTP', 'JBSWY3DPEHPK3PXP')  # php dev/demo/seed.php … --shots
_last_step = [0]


def totp() -> str:
    """The code of the demo's authenticator secret now — a new one each sign-in (the panel takes a code once)."""
    import base64, hashlib, hmac, struct, time
    step = int(time.time() // 30)
    while step <= _last_step[0]:
        time.sleep(1)
        step = int(time.time() // 30)
    _last_step[0] = step
    digest = hmac.new(base64.b32decode(TOTP_SECRET), struct.pack('>Q', step), hashlib.sha1).digest()
    o = digest[-1] & 15
    return str((struct.unpack('>I', digest[o:o + 4])[0] & 0x7FFFFFFF) % 1000000).zfill(6)
QUALITY = 90

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from screenshots_list import SETUP, SHOTS  # noqa: E402  (name → what to open, what to do, what to frame)

# Every text the shot names is found by its words, on the page as it is: the first line of a heading.
FRAME_JS = r"""
(spec) => {
  const vis = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(e).visibility !== 'hidden'; };
  const line = (e) => (e.innerText || '').split('\n')[0].trim();
  const card = (title) => {
    const h = [...document.querySelectorAll('h1, h2, h3, [data-slot=card-title]')].filter(vis).find((e) => line(e) === title);
    if (!h) throw new Error('no card titled ' + JSON.stringify(title));
    return h.closest('section, [data-slot=card], [role=dialog], figure, article') || h;
  };
  const els = [];
  for (const t of spec.cards || []) els.push(card(t));
  for (const s of spec.sel || []) {
    const found = [...document.querySelectorAll(s)].filter(vis);
    if (!found.length) throw new Error('nothing matches ' + s);
    els.push(...(spec.all ? found : [found[found.length - 1]]));
  }
  if (spec.dialog) { const d = [...document.querySelectorAll('[role=dialog], [role=alertdialog]')].filter(vis).pop(); if (!d) throw new Error('no dialog'); els.push(d); }
  if (spec.page) return { x1: 0, y1: 0, x2: innerWidth, y2: innerHeight, pageW: innerWidth, pageH: innerHeight };
  if (spec.main || !els.length) els.push(document.querySelector('main'));
  let x1 = Infinity, y1 = Infinity, x2 = -Infinity, y2 = -Infinity;
  for (const e of els) { const r = e.getBoundingClientRect(); x1 = Math.min(x1, r.left); y1 = Math.min(y1, r.top + scrollY); x2 = Math.max(x2, r.right); y2 = Math.max(y2, r.bottom + scrollY); }
  if (spec.head) {
    // The page's title and what is under it (its tabs): the shot reads as a page of the panel.
    const h1 = [...document.querySelectorAll('main h1')].find(vis);
    const head = h1 && (h1.closest('header') || h1.parentElement);
    if (head) { const r = head.getBoundingClientRect(); y1 = Math.min(y1, r.top + scrollY); x1 = Math.min(x1, r.left); }
  }
  if (spec.until) { const e = card(spec.until); const r = e.getBoundingClientRect(); y2 = Math.max(y2, r.bottom + scrollY); }
  return { x1, y1, x2, y2, pageW: document.documentElement.scrollWidth, pageH: document.documentElement.scrollHeight };
}
"""

QUIET = """
*, *::before, *::after { animation-duration: 0s !important; animation-delay: 0s !important; transition: none !important; caret-color: transparent !important; }
[data-sonner-toaster], [data-sonner-toast] { display: none !important; }
::-webkit-scrollbar { display: none; }
"""


def demo(method: str, path: str, body: dict | None = None, wait: float = 0) -> None:
    """Ask the demo's API: put a part of it back as it starts, or set up what a shot shows (a domain, a preview)."""
    req = urllib.request.Request(DEMO + path, method=method, data=json.dumps(body or {}).encode(), headers={'Content-Type': 'application/json', 'Accept': 'application/json', 'Authorization': 'Bearer screenshots'})
    try:
        answer = json.loads(urllib.request.urlopen(req, timeout=15).read() or b'{}')
        # A job of the demo moves on when it is asked about, as the panel does: ask until it is over.
        job = answer.get('job_id') if isinstance(answer, dict) else None
        for _ in range(20 if job else 0):
            ask = urllib.request.Request(DEMO + '/' + path.strip('/').split('/')[0] + '/api/jobs/' + job, headers={'Accept': 'application/json', 'Authorization': 'Bearer screenshots'})
            if json.loads(urllib.request.urlopen(ask, timeout=15).read())['data']['status'] not in ('pending', 'running'):
                break
            import time
            time.sleep(0.5)
    except Exception as e:  # noqa: BLE001 — a reset that is not there is not a reason to stop
        print('   (demo', method, path, 'failed:', e, ')')
    if wait:
        import time
        time.sleep(wait)


async def act(page, step):
    kind = step[0]
    if kind == 'click':          # ('click', 'Button name') — a button, else a tab, else the text
        name = step[1]
        for loc in (page.get_by_role('button', name=name, exact=True), page.get_by_role('tab', name=name, exact=True), page.get_by_role('link', name=name, exact=True), page.get_by_text(name, exact=True)):
            if await loc.count():
                await loc.first.click()
                break
        else:
            raise RuntimeError('nothing to click: ' + name)
    elif kind == 'css':          # ('css', 'selector') — click it
        await page.locator(step[1]).first.click()
    elif kind == 'fill':         # ('fill', 'selector', 'value')
        await page.locator(step[1]).first.fill(step[2])
    elif kind == 'select':       # ('select', '#id', 'value')
        await page.locator(step[1]).first.select_option(step[2])
    elif kind == 'press':        # ('press', 'Enter')
        await page.keyboard.press(step[1])
    elif kind == 'hover':        # ('hover', 'selector')
        await page.locator(step[1]).first.hover()
    elif kind == 'wait':         # ('wait', ms) or ('wait', 'text')
        if isinstance(step[1], int):
            await page.wait_for_timeout(step[1])
        else:
            await page.get_by_text(step[1], exact=False).first.wait_for(timeout=15000)
    elif kind == 'gone':         # ('gone', 'text') — until no longer shown
        await page.get_by_text(step[1], exact=False).first.wait_for(state='hidden', timeout=30000)
    elif kind == 'js':           # ('js', 'expression')
        await page.evaluate(step[1])
    elif kind == 'reset':        # ('reset', 'DELETE', '/fra1/api/six/_demo')
        demo(step[1], step[2])
    else:
        raise RuntimeError('unknown step ' + kind)
    await page.wait_for_timeout(step[2] if kind in ('click', 'css') and len(step) > 2 and isinstance(step[2], int) else 700)


async def shoot(ctx, name, spec, theme):
    page = await ctx.new_page()
    # A passkey of this "device": what Settings and the sign-in page show to a browser that has them.
    cdp = await ctx.new_cdp_session(page)
    await cdp.send('WebAuthn.enable')
    await cdp.send('WebAuthn.addVirtualAuthenticator', {'options': {'protocol': 'ctap2', 'transport': 'internal', 'hasResidentKey': True, 'hasUserVerification': True, 'isUserVerified': True}})
    vw, vh = spec.get('vw', 1280), spec.get('vh', 900)
    await page.set_viewport_size({'width': vw, 'height': vh})
    for r in spec.get('resets', []):
        demo(*r)
    await page.goto(BASE + spec['path'], wait_until='networkidle')
    await page.add_style_tag(content=QUIET)
    await page.wait_for_timeout(spec.get('settle', 1200))
    for step in spec.get('steps', []):
        await act(page, step)
    await page.wait_for_load_state('networkidle')
    if not spec.get('steps') or spec['steps'][-1][0] != 'hover':
        await page.mouse.move(0, 0)  # no hover left on the last thing clicked
    await page.wait_for_timeout(500)
    # Back to the top: a whole-page capture of a scrolled page draws the sticky sidebar and header where they were.
    if not spec.get('steps') or spec['steps'][-1][0] != 'hover':
        await page.evaluate('window.scrollTo(0, 0)')
        await page.wait_for_timeout(300)
    if spec.get('clip'):
        return await clip_shot(page, name, spec, theme)
    frame = spec.get('frame', {'main': True})
    f = await page.evaluate(FRAME_JS, frame)
    pad = spec.get('pad', 20 if frame.get('head') or frame.get('dialog') else 12)
    px, py = pad if isinstance(pad, tuple) else (pad, pad)  # (across, down) when they differ
    x1, y1 = max(0, f['x1'] - px), max(0, f['y1'] - py)
    x2, y2 = min(f['pageW'], f['x2'] + px), min(f['pageH'], f['y2'] + py)
    if 'max_h' in spec:
        y2 = min(y2, y1 + spec['max_h'])
    if 'aspect' in spec:         # width / height of the card it is shown in
        y2 = min(f['pageH'], y1 + (x2 - x1) / spec['aspect'])
    clip = {'x': x1, 'y': y1, 'width': x2 - x1, 'height': y2 - y1}
    png = await page.screenshot(clip=clip, full_page=True, animations='disabled')
    await page.close()
    im = Image.open(io.BytesIO(png)).convert('RGB')
    out = os.path.join(OUT, name + ('-light' if theme == 'light' else '') + '.webp')
    im.save(out, 'WEBP', quality=QUALITY, method=6)
    return im.size


CLIP_TARGETS: dict = {}


async def clip_shot(page, name, spec, theme):
    """A whole page (or the window, with a dialog open) for the clips of cipi.sh, and where in it, as fractions of
    its width and height, is each thing a clip's cursor points at."""
    size = await page.evaluate('({w: document.documentElement.scrollWidth, h: document.documentElement.scrollHeight})')
    w = spec.get('vw', 1440)
    h = size['h'] if not spec.get('window') else spec.get('vh', 900)
    h = min(h, spec.get('max_h', 2400))
    at = {}
    for key, sel in spec.get('targets', {}).items():
        try:
            box = await page.locator(sel).first.bounding_box(timeout=5000)
        except Exception:  # noqa: BLE001
            box = None
        if box is None:
            raise RuntimeError(f'target {key}: nothing visible at {sel}')
        sx, sy = await page.evaluate('[scrollX, scrollY]')
        at[key] = [round((box['x'] + sx + box['width'] / 2) / w, 3), round((box['y'] + sy + box['height'] / 2) / h, 3)]
    png = await page.screenshot(clip={'x': 0, 'y': 0, 'width': w, 'height': h}, full_page=not spec.get('window'), animations='disabled')
    await page.close()
    im = Image.open(io.BytesIO(png)).convert('RGB')
    im.save(os.path.join(OUT, name + ('-light' if theme == 'light' else '') + '.webp'), 'WEBP', quality=QUALITY, method=6)
    CLIP_TARGETS[name] = {'ar': round(im.size[1] / im.size[0], 4), 'at': at}
    return im.size


async def main():
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    if '--list' in sys.argv:
        for n, s in SHOTS.items():
            print(f"{n:34} {s['path']:44} {json.dumps(s.get('frame', {'main': True}))}")
        return
    only = set(args)
    shots = SHOTS
    if '--clips' in sys.argv:  # the clips of cipi.sh (assets/js/clips.js), and clips.json beside them
        from clips_list import CLIPS
        shots = {name: {**spec, 'clip': True} for name, spec in CLIPS.items()}
    themes = [t for t in ('light', 'dark') if f'--{"dark" if t == "light" else "light"}-only' not in sys.argv]
    os.makedirs(OUT, exist_ok=True)
    failed = []
    async with async_playwright() as p:
        browser = await p.chromium.launch(executable_path=CHROME, args=['--no-sandbox', '--hide-scrollbars', '--unsafely-treat-insecure-origin-as-secure=' + BASE])
        for theme in themes:
            for r in SETUP:
                demo(*r)
            ctx = await browser.new_context(color_scheme=theme, device_scale_factor=SCALE, viewport={'width': 1280, 'height': 900}, locale='en-GB', timezone_id='UTC', has_touch=False)
            page = await ctx.new_page()
            await page.goto(BASE + '/login', wait_until='networkidle')
            await page.fill('input[type=email]', 'admin@cipi.local')
            await page.fill('input[type=password]', 'admin')
            await page.keyboard.press('Enter')
            await page.wait_for_url(lambda u: '/login' not in u, timeout=15000)
            if '/2fa' in page.url:
                await page.fill('#code', totp())
                await page.keyboard.press('Enter')
                await page.wait_for_url(lambda u: '/2fa' not in u, timeout=15000)
            await page.close()
            anon = await browser.new_context(color_scheme=theme, device_scale_factor=SCALE, viewport={'width': 1280, 'height': 900}, locale='en-GB', timezone_id='UTC')
            for name, spec in shots.items():
                if only and name not in only:
                    continue
                if spec.get('themes') and theme not in spec['themes']:
                    continue
                try:
                    w, h = await shoot(anon if spec.get('anon') else ctx, name, spec, theme)
                    print(f'shot {name}{"-light" if theme == "light" else ""}  {w}x{h}')
                except Exception as e:  # noqa: BLE001
                    failed.append(f'{name} ({theme}): {str(e).splitlines()[0][:200]}')
                    print('FAILED', failed[-1])
            await ctx.close()
            await anon.close()
        await browser.close()
    if CLIP_TARGETS:
        path = os.path.join(OUT, 'clips.json')
        known = json.load(open(path)) if os.path.exists(path) else {}
        known.update(CLIP_TARGETS)
        json.dump(known, open(path, 'w'), indent=1, sort_keys=True)
        print('clips.json:', len(known), 'images')
    if failed:
        print('\n'.join(['', 'Failed:'] + failed))
        sys.exit(1)


asyncio.run(main())
