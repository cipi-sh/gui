"""What dev/screenshots.py takes: one entry a shot, by the name of its file on cipi.sh (img/gui/<name>.webp).

    path    the page, signed in as the demo's admin (anon: True for the sign-in page)
    steps   what to do first: ('click', 'Button'), ('css', 'selector'), ('fill', '#id', 'text'), ('wait', 'text'|ms), ...
    frame   what to frame: cards (titles of cards), sel (CSS), dialog, main; head adds the page's title above;
            until (a card's title: down to its bottom)
    vw      the width of the window (1280: the panel with its column of sections, cards 728 px wide)
    aspect  width/height of the box of a landing page it is shown in (16/10: .cp-shot on cipi.sh)
    max_h   the tallest the shot may be, in CSS pixels
    pad     the margin around the frame (12; 20 with head or a dialog); (across, down) when they differ
    resets  demo parts to put back first: ('DELETE', '/fra1/api/six/_demo')

Run on a fresh demo (./dev/demo.sh --reset --providers): some shots change it (an app made, a deploy, a
destination added), in the order they are listed.
"""
LP = 16 / 10  # .cp-shot on cipi.sh: the box a landing page shows a screenshot in

CF_RECORDS = '/infrastructure/cloudflare?tab=records&scope%5Bzone%5D=z1&scope%5Bzone_name%5D=example.com'

# What the demo is set to before the shots (each theme): the states the captions on cipi.sh describe.
SETUP = [
    ('PUT', '/fra1/api/server/domain', {'domain': '*.example.com', 'ssl': True}, 5),       # the server's domain, its webhooks and previews
    ('POST', '/fra1/api/backups/destinations', {'type': 'sftp', 'name': 'storagebox', 'host': 'u123456.your-storagebox.de', 'port': 23, 'user': 'u123456', 'path': 'cipi'}),
    ('PUT', '/fra1/api/ssl/acme', {'server': 'https://ca.internal:9000/acme/acme/directory'}),
    ('PUT', '/fra1/api/firewall/http2', None, 3),
    ('PUT', '/fra1/api/firewall/http3', None, 3),
    ('PUT', '/fra1/api/firewall/real-ip', None, 3),
    ('PUT', '/fra1/api/self-update/policy', {'delay_hours': 12}),
]

SHOTS = {
    # ── Fleet ──
    'academy': dict(path='/apps/shop?server=1&tab=deploy', vw=1180, vh=780, steps=[('css', 'button[aria-label="Cipi Academy"]')], frame=dict(dialog=True), pad=0),
    'dashboard': dict(path='/', vw=1180, frame=dict(main=True), max_h=760),
    'apps': dict(path='/apps', vw=1100, frame=dict(main=True), max_h=1900),
    'apps-lp': dict(path='/apps', vw=1100, frame=dict(main=True), aspect=LP),
    'databases': dict(path='/databases', vw=1100, frame=dict(main=True), max_h=760),
    'connections': dict(path='/servers', frame=dict(sel=['[data-shot=content]']), max_h=900),
    'team': dict(path='/team', vw=1100, frame=dict(cards=['Accounts', 'Pending invites'])),
    'team-invite': dict(path='/team', vw=1180, steps=[('click', 'Invite', 1500)], frame=dict(dialog=True), vh=1500, pad=0),
    'team-invite-lp': dict(path='/team', vw=1180, steps=[('click', 'Invite', 1500)], frame=dict(dialog=True), vh=1500, pad=0, aspect=LP),
    'create-app': dict(path='/apps', vw=1180, steps=[('click', 'New app', 1500)], frame=dict(dialog=True), vh=1500, pad=0),
    'create-app-symfony': dict(path='/apps', vw=1180, steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Symfony")'), ('fill', '#app-user', 'billing'), ('fill', '#app-domain', 'billing.example.com'),
        ('fill', '#app-repo', 'git@github.com:example-agency/billing.git'),
    ], frame=dict(dialog=True), vh=1500, pad=0),
    'create-app-wordpress': dict(path='/apps', vw=1180, steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("WordPress")'), ('fill', '#app-user', 'journal'), ('fill', '#app-domain', 'journal.example.org'),
        ('fill', '#app-repo', 'git@github.com:example-agency/journal.git'),
    ], frame=dict(dialog=True), vh=1500, pad=0),
    'create-app-marketplace': dict(path='/apps', vw=1180, steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Marketplace")'), ('wait', 'Snipe-IT'), ('css', '[aria-labelledby=market-label] button:has-text("Kimai")'),
        ('fill', '#app-domain', 'hours.example.com'), ('fill', '#market-email', 'alice@example.com'),
    ], frame=dict(dialog=True), vh=1500, pad=0),

    # The marketplace, from the choice to the box in the app's Overview. The job is the last thing done: the app it makes stays.
    'marketplace-list': dict(path='/apps', vw=1180, steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Marketplace")'), ('wait', 'Snipe-IT'),
    ], frame=dict(dialog=True), vh=1500, pad=0),
    'marketplace-result': dict(path='/apps', vw=1180, vh=1500, resets=[('DELETE', '/fra1/api/apps/time', None, 3), ('DELETE', '/nyc1/api/apps/time', None, 3)], steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Marketplace")'), ('wait', 'Snipe-IT'), ('css', '[aria-labelledby=market-label] button:has-text("Kimai")'),
        ('fill', '#app-user', 'time'), ('fill', '#app-domain', 'time.example.com'), ('fill', '#market-email', 'alice@example.com'),
        ('css', '[role=dialog] button[type=submit]', 1500), ('wait', 7000),
    ], frame=dict(dialog=True), pad=0),
    'app-overview-marketplace': dict(path='/apps/hours?server=2', frame=dict(head=True, cards=['Details', 'From the marketplace'])),
    # Where the database is. databases-none needs a server without one: CIPI_DEMO_NO_DB=staging ./dev/demo.sh …
    'databases-none': dict(path='/databases', vw=1100, frame=dict(main=True), max_h=640),
    'create-app-database-elsewhere': dict(path='/apps', vw=1180, steps=[
        ('click', 'New app', 1500), ('css', '[role=dialog] button:has-text("Laravel")'), ('fill', '#app-user', 'api'), ('fill', '#app-domain', 'api.example.com'),
        ('fill', '#app-repo', 'git@github.com:example-agency/api.git'), ('select', '#app-db-where', 'external'), ('fill', '#app-ext-host', 'db.example.com'),
        ('fill', '#app-ext-name', 'api'), ('fill', '#app-ext-user', 'api'), ('fill', '#app-ext-password', 'demo-password'), ('js', 'document.activeElement.blur()'),
    ], frame=dict(sel=['[role=dialog] .grid.gap-4:has(#app-db-where)']), vh=2600, pad=(20, 16)),

    # ── An app ──
    'app-overview': dict(path='/apps/shop?server=1', frame=dict(head=True, cards=['Details', 'Configuration', 'HTTP healthcheck'])),
    'app-deploy': dict(path='/apps/shop?server=1&tab=deploy', frame=dict(head=True, cards=['Deploy'])),
    'app-deploy-lp': dict(path='/apps/shop?server=1&tab=deploy', frame=dict(head=True, cards=['Deploy']), aspect=LP),
    'app-webhook': dict(path='/apps/shop?server=1&tab=deploy', frame=dict(sel=['[data-shot=webhook]']), pad=(24, 12)),
    'app-previews': dict(path='/apps/shop?server=1&tab=previews', resets=[
        ('PUT', '/fra1/api/server/domain', {'domain': '*.example.com', 'ssl': True}, 5),
        ('POST', '/fra1/api/apps/shop/previews', {'branch': 'feature/new-cart', 'db': 'copy'}, 5),
        ('POST', '/fra1/api/apps/shop/previews', {'branch': 'fix/checkout-tax', 'keep': True}, 5),
    ], frame=dict(head=True, cards=['Previews', 'New preview'])),
    'app-domains': dict(path='/apps/shop?server=1&tab=domains', frame=dict(head=True, cards=['Domains', 'SSL certificate'])),
    'app-ssl-custom': dict(path='/apps/docs?server=1&tab=domains', vw=1600, resets=[('PUT', '/fra1/api/apps/docs/ssl/custom', {
        'certificate': '-----BEGIN CERTIFICATE-----\nMIIDemo\n-----END CERTIFICATE-----\n', 'chain': '-----BEGIN CERTIFICATE-----\nMIIDemoCA\n-----END CERTIFICATE-----\n',
        'private_key': '-----BEGIN PRIVATE KEY-----\nMIIEDemo\n-----END PRIVATE KEY-----\n'})], frame=dict(cards=['SSL certificate'])),
    'app-routing': dict(path='/apps/shop?server=1&tab=routing', frame=dict(head=True, cards=['Whole-app redirect', 'Path redirects', 'Prefix reverse proxies'])),
    'app-env': dict(path='/apps/shop?server=1&tab=env', frame=dict(head=True, cards=['Environment']), max_h=860),
    'app-logs': dict(path='/apps/shop?server=1&tab=logs', frame=dict(sel=['[data-shot=content]']), max_h=820),
    'app-metrics': dict(path='/apps/shop?server=1&tab=metrics', frame=dict(sel=['[data-shot=content]']), max_h=900),
    'app-page-cache': dict(path='/apps/blog?server=1&tab=cache', resets=[('PUT', '/fra1/api/apps/blog/cache', {'enabled': True}, 3)], frame=dict(head=True, cards=['Page cache', 'Object cache · WordPress'])),
    'app-page-cache-memory': dict(path='/apps/blog?server=1&tab=cache', resets=[('PUT', '/fra1/api/apps/blog/cache', {'enabled': False}, 3)], steps=[('select', '#cache-storage', 'memory')], frame=dict(cards=['Page cache'])),
    'app-object-cache': dict(path='/apps/blog?server=1&tab=cache', frame=dict(cards=['Object cache · WordPress'])),
    'app-valkey': dict(path='/apps/shop?server=1&tab=cache', frame=dict(cards=['Valkey'])),
    'app-commands-symfony': dict(path='/apps/billing?server=2&tab=run', frame=dict(head=True, cards=['Commands'])),
    'app-commands-wordpress': dict(path='/apps/journal?server=2&tab=run', frame=dict(head=True, cards=['Commands'])),

    # ── A server ──
    'server-overview': dict(path='/server/1', frame=dict(head=True, cards=['System', 'Resources', 'Attention'])),
    'server-monitor': dict(path='/server/1?tab=monitor', frame=dict(head=True, cards=['System monitor'])),
    'server-metrics': dict(path='/server/1?tab=metrics', frame=dict(sel=['[data-shot=content]']), max_h=900),
    'metrics-hover': dict(path='/server/1?tab=metrics', vw=1600, steps=[('hover', '[data-shot=chart-cpu] .recharts-surface')], frame=dict(sel=['[data-shot=chart-cpu]'])),
    'metrics-uptime': dict(path='/server/1?tab=metrics', vw=1600, frame=dict(cards=['Uptime — 30 days']), max_h=390),
    'metrics-events': dict(path='/server/1?tab=metrics', vw=1600, frame=dict(cards=['Events']), max_h=520),
    'metrics-settings': dict(path='/server/1?tab=metrics', frame=dict(cards=['Collection & retention'])),
    'server-firewall': dict(path='/server/1?tab=firewall', frame=dict(head=True, cards=['Rules', 'Open a port'])),
    'firewall-real-ip': dict(path='/server/1?tab=firewall', frame=dict(cards=['Cloudflare real IP'])),
    'firewall-protocols': dict(path='/server/1?tab=firewall', frame=dict(cards=['HTTP/2 and HTTP/3'])),
    'server-domain': dict(path='/server/1?tab=domain', frame=dict(head=True, cards=["The server's domain", 'What Cipi does with it'])),
    'server-certificates': dict(path='/server/1?tab=certificates', frame=dict(head=True, cards=['Where certificates come from', 'On a private network', 'Trusted certificate authorities'])),
    'server-updates': dict(path='/server/1?tab=updates', frame=dict(head=True, cards=['How this server updates Cipi', 'Now'])),
    'server-transfer': dict(path='/server/1?tab=sync', frame=dict(head=True, cards=['Send apps to another server'])),
    'server-zero-trust': dict(path='/server/1?tab=zt', frame=dict(head=True, cards=['Cloudflare Zero Trust', 'Hostnames', 'Mesh network', 'Close the server to the world'])),
    'server-zero-trust-lp': dict(path='/server/1?tab=zt', frame=dict(head=True, cards=['Cloudflare Zero Trust', 'Mesh network']), aspect=LP),
    'mesh-joined': dict(path='/server/1?tab=zt', frame=dict(cards=['Mesh network', 'Close the server to the world'])),
    'mesh-join': dict(path='/server/2?tab=zt', frame=dict(cards=['Mesh network', 'In three steps'])),
    'notifications': dict(path='/server/1?tab=notifications', frame=dict(head=True, cards=['Channels', 'Written as', 'Triggers']), max_h=2000),
    'notifications-lp': dict(path='/server/1?tab=notifications', frame=dict(head=True, cards=['Channels', 'Written as']), aspect=LP),
    'notifications-add': dict(path='/server/1?tab=notifications', steps=[('click', 'Add channel', 1500), ('css', '[role=dialog] [role=radio]:has-text("Telegram")')], frame=dict(dialog=True), vh=1500, pad=0),
    'notifications-events': dict(path='/server/1?tab=notifications', steps=[('css', 'button[aria-label="Actions for oncall"]:visible', 800), ('css', '[role=menuitem]:has-text("Edit")', 1500), ('css', '[role=dialog] [role=tab]:has-text("Only some events")', 800), ('css', '[role=dialog] label:has-text("Security"):not(:has-text("Urgent"))')], frame=dict(dialog=True), vh=1500, pad=0),
    'server-backups-setup': dict(path='/server/3?tab=backups', resets=[('DELETE', '/staging/api/backups/_demo')], frame=dict(sel=['[data-shot=content]']), max_h=420),
    'server-backups-s3': dict(path='/server/3?tab=backups', resets=[('DELETE', '/staging/api/backups/_demo')], steps=[('click', 'Set up backups', 1500), ('wait', 'Add an S3 bucket'), ('click', 'Add an S3 bucket', 1200)], frame=dict(cards=['Destinations']), max_h=880),
    'server-backups-sftp': dict(path='/server/1?tab=backups', frame=dict(cards=['Destinations'])),

    # ── Cipi 6 (the docs of each feature) ──
    'app-shield': dict(path='/apps/shop?server=1&tab=shield', frame=dict(head=True, cards=['Web application firewall', 'Try a request']), max_h=1100),
    'app-scanner': dict(path='/apps/shop?server=1&tab=scanner', frame=dict(head=True, cards=['When it scans', 'Issues']), max_h=1300),
    'app-optimizer': dict(path='/apps/shop?server=1&tab=optimizer', frame=dict(head=True, cards=['Page rules', 'Redirects']), max_h=1200),
    'app-analytics': dict(path='/apps/shop?server=1&tab=analytics', frame=dict(head=True, cards=['Visitors', 'Requests']), max_h=1100),
    'app-wordpress': dict(path='/apps/blog?server=1&tab=wordpress', frame=dict(head=True, cards=['Core', 'Plugins']), max_h=1100),
    'server-balancers': dict(path='/server/1?tab=balancers', frame=dict(head=True, cards=['Balancers'])),
    'server-pitr': dict(path='/server/1?tab=engines', frame=dict(cards=['Point-in-time recovery', 'Slow query log'])),
    'server-mailer': dict(path='/server/1?tab=mailer', frame=dict(head=True, cards=['Domains', 'Users']), max_h=1100),
    'server-storage': dict(path='/server/1?tab=storage', frame=dict(head=True, cards=['Buckets', 'Keys']), max_h=1100),
    'server-docker': dict(path='/server/1?tab=docker', frame=dict(head=True, cards=['Services', 'Private registries'])),
    'server-docker-compose': dict(path='/server/1?tab=docker', steps=[
        ('click', 'Add a service', 1200), ('css', '[role=dialog] [role=tab]:text-is("Compose")'), ('fill', '#dk-name', 'analytics'),
        ('fill', '#dk-compose', 'services:\n  umami:\n    image: ghcr.io/umami-software/umami:postgresql-latest\n    ports: ["3000"]\n    environment:\n      DATABASE_URL: postgresql://umami:${DB_PASSWORD}@db:5432/umami\n    depends_on: [db]\n  db:\n    image: postgres:16-alpine\n    environment:\n      POSTGRES_PASSWORD: ${DB_PASSWORD:?}\n    volumes: ["db:/var/lib/postgresql/data"]\nvolumes:\n  db: {}\n'), ('fill', '#dk-env', 'DB_PASSWORD=9f2c41e7b05a83d6'), ('click', 'Check'), ('wait', 'Taken: what it will run'), ('wait', 400),
    ], frame=dict(dialog=True), vh=1700, pad=0),

    # ── The panel ──
    'passkeys': dict(path='/settings', vw=1100, frame=dict(cards=['Passkeys'])),
    'passkeys-lp': dict(path='/settings', vw=1100, frame=dict(cards=['Passkeys']), aspect=LP),
    'settings-2fa': dict(path='/settings', vw=1100, frame=dict(cards=['Two-factor authentication'])),
    'login-passkey': dict(path='/login', anon=True, vw=1024, vh=720, frame=dict(page=True), pad=0),

    # ── On a phone (the README of cipi/gui) ──
    'mobile-apps': dict(path='/apps', vw=390, vh=844, frame=dict(page=True), pad=0),
    'mobile-app': dict(path='/apps/shop?server=1', vw=390, vh=844, frame=dict(page=True), pad=0),
    'mobile-nav': dict(path='/apps', vw=390, vh=844, steps=[('css', 'button[aria-label="Open menu"]', 900)], frame=dict(page=True), pad=0),

    # ── Integrations (dev/demo/providers.php) ──
    'infra-connectors': dict(path='/integrations', frame=dict(head=True, cards=['All integrations']), max_h=1400),
    'infra-cloudflare-dns': dict(path=CF_RECORDS, frame=dict(head=True, cards=['DNS records'])),
    'infra-cloudflare-dns-lp': dict(path=CF_RECORDS, frame=dict(head=True, cards=['DNS records']), aspect=LP),
    'infra-cloudflare-record': dict(path=CF_RECORDS, steps=[('click', 'New record', 1500)], frame=dict(dialog=True), vh=1500, pad=0),
    'infra-cloudflare-record-lp': dict(path=CF_RECORDS, steps=[('click', 'New record', 1500)], frame=dict(dialog=True), vh=1500, pad=0, aspect=1.0),
    'infra-digitalocean': dict(path='/infrastructure/digitalocean?tab=droplets', frame=dict(head=True, cards=['Droplets'])),
    'infra-digitalocean-lp': dict(path='/infrastructure/digitalocean?tab=droplets', frame=dict(head=True, cards=['Droplets']), aspect=LP),
    'infra-webdock': dict(path='/infrastructure/webdock?tab=servers', frame=dict(head=True, cards=['Servers'])),
    'infra-webdock-new': dict(path='/infrastructure/webdock?tab=servers', steps=[('click', 'New server', 1500)], frame=dict(dialog=True), vh=1500, pad=0),
    'infra-aws-ec2': dict(path='/infrastructure/aws?tab=ec2', frame=dict(head=True, cards=['EC2 instances'])),
    'infra-aws-ec2-lp': dict(path='/infrastructure/aws?tab=ec2', frame=dict(head=True, cards=['EC2 instances']), aspect=LP),
    'infra-sentry': dict(path='/infrastructure/sentry?tab=issues', frame=dict(head=True, cards=['Issues'])),
    'infra-sentry-lp': dict(path='/infrastructure/sentry?tab=issues', frame=dict(head=True, cards=['Issues']), aspect=LP),
    'infra-ohdear': dict(path='/infrastructure/ohdear?tab=monitors', frame=dict(head=True, cards=['Monitors'])),
    'infra-ohdear-lp': dict(path='/infrastructure/ohdear?tab=monitors', frame=dict(head=True, cards=['Monitors']), aspect=LP),
    'infra-aikido': dict(path='/infrastructure/aikido?tab=issues', frame=dict(head=True, cards=['Issues'])),
    'infra-aikido-lp': dict(path='/infrastructure/aikido?tab=issues', frame=dict(head=True, cards=['Issues']), aspect=LP),
    'infra-brevo': dict(path='/infrastructure/brevo?tab=domains', frame=dict(sel=['[data-shot=content]'], head=True)),
    'infra-brevo-dns': dict(path='/infrastructure/brevo?tab=domains', steps=[('css', 'main table tr:has-text("example.org") button', 800), ('css', '[role=menuitem]:has-text("DNS records")', 1500)], frame=dict(dialog=True), vh=1500, pad=0),
    'infra-brevo-env': dict(path='/infrastructure/brevo?tab=domains', steps=[('css', 'main table tr:has-text("example.com") button', 800), ('css', '[role=menuitem]:has-text(".env of an app")', 1500)], frame=dict(dialog=True), vh=1500, pad=0),
    'infra-brevo-log': dict(path='/infrastructure/brevo?tab=log', frame=dict(sel=['[data-shot=content]'], head=True)),
    'infra-publish-dns': dict(path='/infrastructure/mailgun?tab=domains', steps=[('css', '[data-shot=row-mg-example-org] button[aria-label=Actions]', 800), ('css', '[role=menuitem]:has-text("Publish DNS on Cloudflare")', 800), ('css', '[role=alertdialog] button:has-text("Publish DNS on Cloudflare")', 3000)], frame=dict(dialog=True), vh=1500, pad=0),
    'infra-publish-dns-lp': dict(path='/infrastructure/mailgun?tab=domains', steps=[('css', '[data-shot=row-mg-example-org] button[aria-label=Actions]', 800), ('css', '[role=menuitem]:has-text("Publish DNS on Cloudflare")', 800), ('css', '[role=alertdialog] button:has-text("Publish DNS on Cloudflare")', 3000)], frame=dict(dialog=True), vh=1500, pad=0),

    # ── Last: these change the demo ──
    'job-deploy': dict(path='/apps/shop?server=1&tab=deploy', steps=[('click', 'Deploy now', 1200), ('wait', 7000)], frame=dict(dialog=True), vh=1500, pad=0),
    'job-credentials': dict(path='/apps', vw=1180, resets=[('DELETE', '/fra1/api/apps/shop2', None, 4)], steps=[
        ('click', 'New app', 1500), ('fill', '#app-user', 'shop2'), ('fill', '#app-domain', 'shop2.example.com'), ('fill', '#app-repo', 'git@github.com:example-agency/shop2.git'),
        ('css', '[role=dialog] button[type=submit]', 1500), ('wait', 7000),
    ], frame=dict(dialog=True), vh=1500, pad=0),
}
