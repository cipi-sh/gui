#!/usr/bin/env python3
"""Measure a page as the browser lays it out and say what does not line up.
   dev/smoke/align.py [--width=1440,834,390] [--shots] [--sweep] <path> ...      (GUI=http://127.0.0.1:8000)

   --sweep: eleven widths from 1440 to 360 of each page from one load, the window resized between them —
   the widths in between are where a card beside the menus is at its narrowest.

   Checked: the page never scrolls sideways; controls that share a line (inputs, selects, buttons) share its
   centre and, when they are of one kind, its height; fields of a row have their labels on one line and their
   controls on the next; cards of a row begin and end together and their headings are one height; a table's
   columns stand under their headings, begin and end where its card's heading does, hold their text and stay
   in sight; a class that answers to a container has one above it; text that is cut ("…") is listed, to decide
   whether it should be. Exit code 1 when something is out of line."""
import asyncio, os, re, sys
from playwright.async_api import async_playwright

BASE = os.environ.get('GUI', 'http://127.0.0.1:8000')
CHROME = os.environ.get('CHROME', '/usr/bin/google-chrome')
args = sys.argv[1:]
widths = [1440, 834, 390]
for a in args:
    if a.startswith('--width='):
        widths = [int(x) for x in a.split('=', 1)[1].split(',')]
shots = '--shots' in args
sweep = '--sweep' in args
if sweep and not any(a.startswith('--width=') for a in args):
    widths = [1440, 1280, 1152, 1024, 900, 834, 768, 640, 480, 390, 360]
paths = [a for a in args if not a.startswith('--')]

AUDIT = r"""
() => {
  const out = [];
  const root = document.querySelector('main') || document.body;
  const vis = el => { const r = el.getBoundingClientRect(); const cs = getComputedStyle(el); return r.width > 1 && r.height > 1 && cs.visibility !== 'hidden' && cs.display !== 'none' && r.bottom > 0; };
  const name = el => { const t = (el.getAttribute('aria-label') || el.getAttribute('placeholder') || el.id || el.textContent || el.tagName).trim().replace(/\s+/g, ' '); return el.tagName.toLowerCase() + '“' + t.slice(0, 28) + '”'; };
  const de = document.documentElement;
  if (de.scrollWidth > de.clientWidth + 1) {
    // Who pushes it: the innermost elements that end past the right edge and are not inside something that scrolls.
    const wide = [];
    for (const el of document.body.querySelectorAll('*')) {
      const r = el.getBoundingClientRect();
      if (r.width < 2 || r.right <= de.clientWidth + 1) continue;
      let scrolls = false;
      for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) { const o = getComputedStyle(p).overflowX; if (o === 'auto' || o === 'scroll' || o === 'hidden' || o === 'clip') { scrolls = true; break; } }
      if (scrolls) continue;
      if ([...el.children].some(c => c.getBoundingClientRect().right > de.clientWidth + 1)) continue;
      wide.push(`${name(el)} [${(el.className && el.className.baseVal === undefined ? String(el.className) : '').slice(0, 60)}] ends at ${Math.round(r.right)}`);
    }
    out.push(`page scrolls sideways (${de.scrollWidth}px in ${de.clientWidth}px): ` + wide.slice(0, 4).join(' | '));
  }

  // A class that answers to its container (`@xl:table-cell`) with no container above it never applies: the column would never show.
  const orphan = new Set();
  for (const el of root.querySelectorAll('[class*="@"]')) {
    const cls = String(el.className && el.className.baseVal === undefined ? el.className : '');
    const hit = cls.split(/\s+/).filter(c => /^@(max-)?(\[[^\]]+\]|[0-9a-z]+):/.test(c) || /:@(max-)?(\[[^\]]+\]|[0-9a-z]+):/.test(c));
    if (!hit.length) continue;
    let held = false;
    for (let p = el.parentElement; p; p = p.parentElement) { const ct = getComputedStyle(p).containerType; if (ct && ct !== 'normal') { held = true; break; } }
    if (!held) orphan.add(hit[0]);
  }
  if (orphan.size) out.push(`classes that answer to a container, with no container above them: ${[...orphan].slice(0, 5).join(' ')}`);

  // Anything wider than the page's column.
  const col = root.getBoundingClientRect();
  for (const el of root.querySelectorAll('section, form, table, pre, [data-fields], [data-cards]')) {
    if (!vis(el)) continue;
    const r = el.getBoundingClientRect();
    let clipped = false;
    for (let p = el.parentElement; p && p !== root; p = p.parentElement) { const o = getComputedStyle(p).overflowX; if (o !== 'visible') { clipped = true; break; } }
    if (!clipped && r.right > col.right + 1) out.push(`${name(el)} is ${Math.round(r.right - col.right)}px wider than the page`);
  }

  // Controls on one line: one centre; one height for inputs and selects, and for buttons of one size.
  const kind = el => el.matches('input, select, [role=combobox]') ? 'field' : 'button';
  const controls = [...root.querySelectorAll('input:not([type=checkbox]):not([type=radio]):not([type=hidden]):not([type=range]), select, button, a[data-slot=button], [role=combobox]')]
    .filter(vis).filter(el => getComputedStyle(el).position !== 'absolute' && !el.closest('nav') && !el.closest('[role=tablist]') && !el.closest('[data-env-grip]') && !el.closest('summary'));
  const scope = el => el.closest('[data-fields], form, [data-slot=dialog-content], [role=dialog], header, section > div, section') || root;
  const seen = new Set();
  controls.forEach((a, i) => {
    const ra = a.getBoundingClientRect();
    for (let j = i + 1; j < controls.length; j++) {
      const b = controls[j];
      if (scope(a) !== scope(b)) continue;
      const rb = b.getBoundingClientRect();
      const overlap = Math.min(ra.bottom, rb.bottom) - Math.max(ra.top, rb.top);
      if (overlap < 0.6 * Math.min(ra.height, rb.height)) continue;
      // Only neighbours: nothing wide between them.
      if (Math.abs(ra.left - rb.left) > 900) continue;
      const dc = Math.abs((ra.top + ra.height / 2) - (rb.top + rb.height / 2));
      const key = name(a) + '|' + name(b);
      if (dc > 1 && !seen.has(key)) { seen.add(key); out.push(`off one line by ${dc.toFixed(1)}px: ${name(a)} and ${name(b)}`); }
      else if (Math.abs(ra.height - rb.height) > 1 && !seen.has(key) && Math.min(ra.height, rb.height) >= 26 && a.dataset.slot !== 'checkbox' && b.dataset.slot !== 'checkbox' && !a.closest('td') && !b.closest('td') && (Math.abs(ra.right - rb.left) < 80 || Math.abs(rb.right - ra.left) < 80)) {
        seen.add(key); out.push(`heights ${Math.round(ra.height)} and ${Math.round(rb.height)} on one line: ${name(a)} and ${name(b)}`);
      }
    }
  });

  // Fields of a row: labels on one line, controls on the next.
  for (const grid of root.querySelectorAll('[data-fields]')) {
    if (!vis(grid)) continue;
    const rows = new Map();
    for (const f of grid.querySelectorAll(':scope > [data-field]')) {
      if (!vis(f)) continue;
      const top = Math.round(f.getBoundingClientRect().top);
      if (!rows.has(top)) rows.set(top, []);
      rows.get(top).push(f);
    }
    for (const fields of rows.values()) {
      const tops = fields.map(f => f.children[1] && f.children[1].getBoundingClientRect().top).filter(v => v !== undefined);
      if (Math.max(...tops) - Math.min(...tops) > 1) out.push(`controls of a row of fields start ${(Math.max(...tops) - Math.min(...tops)).toFixed(1)}px apart near ${name(fields[0])}`);
    }
  }

  // Cards of a row: begin and end together, headings of one height.
  for (const grid of root.querySelectorAll('[data-cards]')) {
    if (!vis(grid)) continue;
    const rows = new Map();
    for (const c of grid.querySelectorAll(':scope > section')) {
      if (!vis(c)) continue;
      const top = Math.round(c.getBoundingClientRect().top);
      if (!rows.has(top)) rows.set(top, []);
      rows.get(top).push(c);
    }
    for (const cards of rows.values()) {
      if (cards.length < 2) continue;
      const bottoms = cards.map(c => c.getBoundingClientRect().bottom);
      const heads = cards.map(c => c.children[0].getBoundingClientRect().bottom);
      if (Math.max(...bottoms) - Math.min(...bottoms) > 1) out.push(`cards of a row end ${(Math.max(...bottoms) - Math.min(...bottoms)).toFixed(0)}px apart near ${name(cards[0].querySelector('h2') || cards[0])}`);
      if (Math.max(...heads) - Math.min(...heads) > 1) out.push(`headings of a row of cards are ${(Math.max(...heads) - Math.min(...heads)).toFixed(0)}px apart near ${name(cards[0].querySelector('h2') || cards[0])}`);
    }
  }

  // Left edges: the cards and notices of the page's column start on one line.
  const lefts = new Map();
  for (const el of root.querySelectorAll('section, [role=alert], [role=status]')) {
    if (!vis(el) || el.closest('[data-slot=dialog-content], [role=dialog]')) continue;
    if (el.parentElement.closest('section')) continue;
    const left = Math.round(el.getBoundingClientRect().left);
    lefts.set(left, (lefts.get(left) || 0) + 1);
  }

  // Tables: what a column holds begins (or, in a right-aligned column, ends) where its heading does.
  // The ink is measured, not the box: a button with no border at rest counts from its icon or its text.
  const ink = cell => {
    let left = Infinity, right = -Infinity;
    const box = cell.getBoundingClientRect();
    const take = r => { if (r.width > 0.5) { left = Math.min(left, Math.max(r.left, box.left)); right = Math.max(right, Math.min(r.right, box.right)); } };
    const walk = el => {
      if (!vis(el)) return;
      const cs = getComputedStyle(el);
      const clear = c => c === 'transparent' || /rgba?\([^)]*,\s*0\)$/.test(c) || /\/\s*0\)$/.test(c);
      const boxed = el !== cell && (!clear(cs.backgroundColor) || (parseFloat(cs.borderRightWidth) > 0 && cs.borderRightStyle !== 'none' && !clear(cs.borderRightColor)));
      if (boxed || /^(svg|IMG|INPUT|SELECT)$/.test(el.tagName)) { take(el.getBoundingClientRect()); return; }
      for (const n of el.childNodes) {
        if (n.nodeType === 3 && n.textContent.trim()) { const range = document.createRange(); range.selectNodeContents(n); for (const r of range.getClientRects()) take(r); }
        else if (n.nodeType === 1) walk(n);
      }
    };
    walk(cell);
    return { left, right };
  };
  for (const table of root.querySelectorAll('table')) {
    if (!vis(table)) continue;
    const heads = [...table.querySelectorAll('thead th')];
    const rows = [...table.querySelectorAll('tbody tr')].filter(vis);
    heads.forEach((th, c) => {
      if (!vis(th)) return;
      const h = ink(th);
      if (!isFinite(h.left)) return;
      const end = getComputedStyle(th).textAlign === 'right' || getComputedStyle(th).textAlign === 'end';
      const off = [];
      for (const tr of rows) {
        const td = tr.children[c];
        if (!td || td.colSpan > 1 || !vis(td)) continue;
        const i = ink(td);
        if (!isFinite(i.left)) continue;
        const d = end ? i.right - h.right : i.left - h.left;
        if (Math.abs(d) > 1.5) off.push(Math.round(d * 10) / 10);
      }
      if (off.length) out.push(`table column "${th.textContent.trim() || c + 1}": ${off.length} of ${rows.length} rows ${end ? 'end' : 'begin'} ${[...new Set(off)].slice(0, 4).join(', ')}px off its heading`);
    });
  }

  // A cell holds what is in it: text that runs out of its cell is drawn over the next column.
  for (const table of root.querySelectorAll('table')) {
    if (!vis(table)) continue;
    const over = [...table.querySelectorAll('td, th')].filter(c => vis(c) && c.scrollWidth > c.clientWidth + 1);
    if (over.length) out.push(`table: ${over.length} cells hold more than they are wide (text over the next column), e.g. "${over[0].textContent.trim().slice(0, 40)}"`);
    const wrap = table.parentElement;
    if (wrap && getComputedStyle(wrap).overflowX !== 'visible' && wrap.scrollWidth > wrap.clientWidth + 1 && !table.closest('[data-scrolls]')) out.push(`table: ${wrap.scrollWidth - wrap.clientWidth}px of it are out of sight to the right`);
  }

  // A table in a card with a heading: its first column begins, and its last ends, where the heading's line does.
  for (const section of root.querySelectorAll('section')) {
    const head = section.querySelector(':scope > div > div > h2, :scope > div h2');
    const table = section.querySelector('table');
    if (!head || !table || !vis(table) || !vis(head)) continue;
    const box = head.closest('section > div');
    if (!box || box.contains(table)) continue;
    const cs = getComputedStyle(box), r = box.getBoundingClientRect();
    const left = r.left + parseFloat(cs.paddingLeft), right = r.right - parseFloat(cs.paddingRight);
    // A table in a box of its own inside the card: it is the box that begins where the heading does.
    let boxed = null;
    for (let p = table.parentElement; p && p !== section; p = p.parentElement) { if (parseFloat(getComputedStyle(p).borderLeftWidth) > 0) { boxed = p; break; } }
    if (boxed) {
      const b = boxed.getBoundingClientRect();
      if (Math.abs(b.left - left) > 1.5 && !boxed.closest('[data-fields], [role=tabpanel]')) out.push(`boxed table under "${head.textContent.trim()}": its box begins ${Math.round((b.left - left) * 10) / 10}px off the heading`);
      continue;
    }
    const heads = [...table.querySelectorAll('thead th')].filter(vis);
    if (!heads.length) continue;
    const first = ink(heads[0]), last = ink(heads[heads.length - 1]);
    const lastEnds = ['right', 'end'].includes(getComputedStyle(heads[heads.length - 1]).textAlign);
    if (isFinite(first.left) && Math.abs(first.left - left) > 1.5) out.push(`table under "${head.textContent.trim()}": its first column begins ${Math.round((first.left - left) * 10) / 10}px off the heading`);
    if (lastEnds && isFinite(last.right) && Math.abs(last.right - right) > 1.5) out.push(`table under "${head.textContent.trim()}": its last column ends ${Math.round((last.right - right) * 10) / 10}px off the heading's line`);
  }

  // Text that is cut.
  const cut = [];
  for (const el of root.querySelectorAll('*')) {
    if (!vis(el) || el.children.length > 2) continue;
    const cs = getComputedStyle(el);
    if (cs.textOverflow === 'ellipsis' && el.scrollWidth > el.clientWidth + 1) cut.push(name(el));
    else if (el.matches('input[type=text], input:not([type])') && el.value && el.scrollWidth > el.clientWidth + 2) cut.push('value of ' + name(el));
  }
  return { issues: out, cut: [...new Set(cut)].slice(0, 12) };
}
"""


def report(width, path, result):
    """One line per page and width; under it one line per kind of fault — a list of forty rows says it once, with how many times."""
    print(f"{'ok  ' if not result['issues'] else 'FIX '}{width:>5}  {path}", flush=True)
    kinds = {}
    for issue in result['issues']:
        kinds.setdefault(re.sub(r'“[^”]*”', '“…”', issue), []).append(issue)
    for same in kinds.values():
        print('          · ' + same[0] + (f'   (×{len(same)})' if len(same) > 1 else ''))
    if result['cut'] and not sweep:
        print('          cut: ' + '; '.join(result['cut']))
    return len(result['issues'])


async def signed_in(browser, width):
    ctx = await browser.new_context(viewport={'width': width, 'height': 900}, device_scale_factor=2 if shots else 1)
    page = await ctx.new_page()
    await page.goto(BASE + '/login', wait_until='networkidle')
    await page.fill('input[type=email]', 'admin@cipi.local')
    await page.fill('input[type=password]', 'admin')
    await page.keyboard.press('Enter')
    await page.wait_for_url(lambda url: '/login' not in url, timeout=8000)
    return ctx, page


async def main():
    bad = 0
    async with async_playwright() as p:
        browser = await p.chromium.launch(executable_path=CHROME, args=['--no-sandbox'])
        if sweep:
            # Every width of one page from one load: the window is resized, and the page answers as it would to a hand on its edge.
            ctx, page = await signed_in(browser, widths[0])
            for spec in paths:
                # path##Button text: that button pressed first — a balancer opened, a dialog shown — and swept as it then is.
                path, _, click = spec.partition('@@')[0].partition('##')
                await page.set_viewport_size({'width': widths[0], 'height': 900})
                await page.goto(BASE + path, wait_until='networkidle')
                await page.wait_for_timeout(1800)
                if click:
                    await page.get_by_role('button', name=click, exact=True).first.click()
                    await page.wait_for_timeout(1500)
                    path = f'{path} → {click}'
                for width in widths:
                    await page.set_viewport_size({'width': width, 'height': 900})
                    await page.wait_for_timeout(350)
                    bad += report(width, path, await page.evaluate(AUDIT))
            await ctx.close()
            await browser.close()
            sys.exit(1 if bad else 0)
        for width in widths:
            ctx, page = await signed_in(browser, width)
            for spec in paths:
                path, _, shot = spec.partition('@@')
                await page.goto(BASE + path, wait_until='networkidle')
                await page.wait_for_timeout(1800)
                bad += report(width, path, await page.evaluate(AUDIT))
                if shots:
                    os.makedirs('/tmp/gshots', exist_ok=True)
                    await page.screenshot(path=f"/tmp/gshots/{shot or path.strip('/').replace('/', '_').replace('?', '_').replace('&', '_').replace('=', '-') or 'home'}-{width}.png", full_page=True)
            await ctx.close()
        await browser.close()
    sys.exit(1 if bad else 0)


asyncio.run(main())
