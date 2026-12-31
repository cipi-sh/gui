"""What `dev/screenshots.py --clips` takes: the images of the clips on cipi.sh (assets/js/clips.js, the home page's
"the real panel, in motion"), each a whole page of the panel at 1440 px — or the window, with a dialog open — in
light and dark, and the things a clip's cursor points at in it.

    targets  name → a selector (Playwright's: :has-text, :visible, >> nth=1); its centre, as fractions of the
             image's width and height, goes to clips.json beside the images, which scripts/clips.py on the site
             reads to place the cursor and the camera.
    window   the window only (vh tall), not the whole page: a dialog
    max_h    the tallest the image may be, in CSS pixels (2400)

Run on a fresh demo, after the shots: some images change it (a channel edited, an app made).
"""

W = 1440

# Kimai from the marketplace, up to the button that installs it; and the app it makes, taken away before.
MARKET = [('DELETE', '/fra1/api/apps/time', None, 3), ('DELETE', '/nyc1/api/apps/time', None, 3)]
KIMAI = [
    ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Marketplace")'), ('wait', 'Snipe-IT'), ('css', '[aria-labelledby=market-label] button:has-text("Kimai")'),
    ('fill', '#app-user', 'time'), ('fill', '#app-domain', 'time.example.com'), ('fill', '#market-email', 'alice@example.com'),
]

CLIPS = {
    # Create an app
    'clip-apps': dict(path='/apps', vw=W, resets=[('DELETE', '/nyc1/api/apps/shop2', None, 3)], targets={'new': 'button:has-text("New app")', 'list': 'tbody tr >> nth=3'}),
    'clip-create-app': dict(path='/apps', vw=W, vh=1500, window=True, resets=[('DELETE', '/nyc1/api/apps/shop2', None, 3)], steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Laravel")'),
        ('fill', '#app-user', 'shop2'), ('fill', '#app-domain', 'shop2.example.com'), ('fill', '#app-repo', 'git@github.com:example-agency/shop2.git'),
    ], targets={'type': '[role=dialog] button:has-text("Laravel")', 'name': '#app-user', 'submit': '[role=dialog] button[type=submit]'}),
    'clip-job-credentials': dict(path='/apps', vw=W, vh=1500, window=True, resets=[('DELETE', '/fra1/api/apps/shop2', None, 3), ('DELETE', '/nyc1/api/apps/shop2', None, 3)], steps=[
        ('click', 'New app', 1500), ('fill', '#app-user', 'shop2'), ('fill', '#app-domain', 'shop2.example.com'), ('fill', '#app-repo', 'git@github.com:example-agency/shop2.git'),
        ('css', '[role=dialog] button[type=submit]', 1500), ('wait', 7000),
    ], targets={'check': '[role=dialog] :text("The deploy key reads")', 'copy': '[role=dialog] button[aria-label^="Copy"]:visible >> nth=1'}),

    # Install an application from the marketplace
    'clip-marketplace': dict(path='/apps', vw=W, vh=1500, window=True, resets=MARKET, steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Marketplace")'), ('wait', 'Snipe-IT'),
    ], targets={'type': '[role=dialog] button:has-text("Marketplace")', 'app': '[aria-labelledby=market-label] button:has-text("BookStack")'}),
    'clip-marketplace-form': dict(path='/apps', vw=W, vh=1500, window=True, resets=MARKET, steps=KIMAI, targets={
        'chosen': '[aria-labelledby=market-label] button:has-text("Kimai")', 'domain': '#app-domain', 'submit': '[role=dialog] button[type=submit]'}),
    'clip-marketplace-result': dict(path='/apps', vw=W, vh=1500, window=True, resets=MARKET, steps=KIMAI + [('css', '[role=dialog] button[type=submit]', 1500), ('wait', 7000)],
                                    targets={'address': '[role=dialog] button[aria-label^="Copy"]:visible >> nth=0', 'password': '[role=dialog] button[aria-label^="Copy"]:visible >> nth=2'}),
    'clip-app-marketplace': dict(path='/apps/hours?server=2', vw=W, targets={'box': 'h2:has-text("From the marketplace")', 'password': 'main button:has-text("New password")', 'update': 'main button:text-is("Update")'}),

    # Deploy and audit
    'clip-app-deploy': dict(path='/apps/shop?server=1&tab=deploy', vw=W, targets={
        'deploy': 'button:has-text("Deploy now")', 'audit': 'button[aria-label="Log of this deploy"]', 'pipeline': 'h2:has-text("Deploy pipeline")'}),
    'clip-job-deploy': dict(path='/apps/shop?server=1&tab=deploy', vw=W, vh=1000, window=True, steps=[('click', 'Deploy now', 1200), ('wait', 7000)],
                            targets={'log': '[role=dialog] :text("Generating optimized autoload files")', 'done': '[role=dialog] button:has-text("Done")'}),

    # Edit the environment
    'clip-app-env': dict(path='/apps/shop?server=1&tab=env', vw=W, targets={'secret': 'button[aria-label="Show value"]', 'value': '[aria-label="Value of LOG_LEVEL"]'}),
    'clip-app-env-dirty': dict(path='/apps/shop?server=1&tab=env', vw=W, steps=[('fill', '[aria-label="Value of LOG_LEVEL"]', 'debug')],
                               targets={'value': '[aria-label="Value of LOG_LEVEL"]', 'save': 'button:has-text("Save .env")'}),

    # Domains and HTTPS
    'clip-app-domains': dict(path='/apps/shop?server=1&tab=domains', vw=W, targets={'renew': 'button:has-text("Issue / renew certificate")', 'www': 'button:has-text("www → apex")'}),

    # Databases
    'clip-databases': dict(path='/databases', vw=W, targets={'restore': 'button[aria-label="Restore shop"]', 'new': 'button:has-text("New database")'}),

    # A database elsewhere, and a server without one (CIPI_DEMO_NO_DB=staging)
    'clip-create-app-database': dict(path='/apps', vw=W, vh=1500, window=True, steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Laravel")'), ('fill', '#app-user', 'api'), ('fill', '#app-domain', 'api.example.com'),
        ('fill', '#app-repo', 'git@github.com:example-agency/api.git'), ('select', '#app-db-where', 'external'), ('fill', '#app-ext-host', 'db.example.com'),
        ('fill', '#app-ext-name', 'api'), ('fill', '#app-ext-user', 'api'), ('fill', '#app-ext-password', 'demo-password'), ('js', 'document.activeElement.blur()'),
        ('js', "document.querySelector('#app-ext-password').closest('.grid.border').scrollIntoView({ block: 'end' })"),
    ], targets={'where': '#app-db-where', 'host': '#app-ext-host', 'password': '#app-ext-password'}),
    'clip-databases-none': dict(path='/databases', vw=W, max_h=900, targets={'note': ':text("No database server on staging")'}),

    # Brevo
    'clip-brevo': dict(path='/infrastructure/brevo?tab=domains', vw=W, targets={'domain': 'main table tr:has-text("example.org")', 'actions': 'main table tr:has-text("example.org") button'}),
    'clip-brevo-dns': dict(path='/infrastructure/brevo?tab=domains', vw=W, vh=900, window=True, steps=[('css', 'main table tr:has-text("example.org") button', 800), ('css', '[role=menuitem]:has-text("DNS records")', 1500)],
                           targets={'records': '[role=dialog] pre, [role=dialog] :text("brevo-code")'}),
    'clip-brevo-env': dict(path='/infrastructure/brevo?tab=domains', vw=W, vh=900, window=True, steps=[('css', 'main table tr:has-text("example.com") button', 800), ('css', '[role=menuitem]:has-text(".env of an app")', 1500)],
                           targets={'env': '[role=dialog] :text("MAIL_HOST")'}),
    'clip-brevo-log': dict(path='/infrastructure/brevo?tab=log', vw=W, targets={'bounce': 'main table tr:has-text("old.address")'}),

    # Server health
    'clip-dashboard': dict(path='/', vw=W, targets={'open': 'button:has-text("Manage") >> nth=1'}),
    'clip-server-overview': dict(path='/server/1', vw=W, targets={'resources': 'h2:has-text("Resources")', 'restart': 'button:has-text("Restart")'}),

    # Metrics & uptime
    'clip-server-metrics': dict(path='/server/1?tab=metrics', vw=W, max_h=2900, targets={
        'range': '[role=tab]:has-text("30d")', 'chart': '[data-shot=chart-cpu]', 'uptime': 'h2:has-text("Uptime — 30 days")',
        'retention': 'h2:has-text("Collection & retention")'}),
    'clip-metrics-hover': dict(path='/server/1?tab=metrics', vw=W, max_h=1100, steps=[('hover', '[data-shot=chart-cpu] .recharts-surface')],
                               targets={'tip': '[data-shot=chart-cpu] .recharts-tooltip-wrapper'}),
    'clip-app-metrics': dict(path='/apps/shop?server=1&tab=metrics', vw=W, targets={'requests': '[data-shot=chart-requests]'}),

    # Notifications
    'clip-notifications': dict(path='/server/1?tab=notifications', vw=W, targets={
        'oncall': 'tr:has-text("oncall") td >> nth=2', 'test': 'tr:has-text("oncall") button:has-text("Test")',
        'add': 'button:has-text("Add channel")', 'triggers': 'h2:has-text("Triggers")'}),
    'clip-notifications-add': dict(path='/server/1?tab=notifications', vw=W, vh=1200, window=True, steps=[
        ('click', 'Add channel', 1500), ('css', '[role=dialog] [role=radio]:has-text("Telegram")')],
        targets={'type': '[role=dialog] [role=radio]:has-text("Telegram")', 'secret': '[role=dialog] input[type=password]:visible'}),
    'clip-notifications-events': dict(path='/server/1?tab=notifications', vw=W, vh=1200, window=True, steps=[
        ('css', 'tr:has-text("oncall") button:has-text("Edit")', 1500), ('css', '[role=dialog] [role=tab]:has-text("Only some events")', 800)],
        targets={'mode': '[role=dialog] [role=tab]:has-text("Only some events")', 'urgent': '[role=dialog] label:has-text("Urgent")'}),
    # the fourth trigger of Deploy (the page's checkboxes start with the triggers), turned on: one save for the lot
    'clip-notifications-dirty': dict(path='/server/1?tab=notifications', vw=W, steps=[('css', 'button[role=checkbox] >> nth=3', 800)],
                                     targets={'switch': 'button[role=checkbox] >> nth=3', 'save': 'button:has-text("Discard") + button'}),

    # Not in a clip: a page the video "A tour of the web panel" shows (_source/explainers/storyboards/web-panel.js)
    'clip-server-firewall': dict(path='/server/1?tab=firewall', vw=W, max_h=1400, targets={'rules': 'h2:has-text("Rules")'}),

    # Invite a teammate
    'clip-team': dict(path='/team', vw=W, targets={'accounts': 'h2:has-text("Accounts")', 'invite': 'button:has-text("Invite")'}),
    'clip-team-invite': dict(path='/team', vw=W, vh=1500, window=True, steps=[('click', 'Invite', 1500)], targets={
        'role': '[role=dialog] :text("Only the servers and apps picked below")', 'grant': '[role=dialog] li:has-text("shop.example.com") button[role=checkbox] >> nth=1',
        'copy': '[role=dialog] button:has-text("Create invite link")'}),
}
