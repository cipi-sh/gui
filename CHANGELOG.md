# Changelog

Versions 2.2.2 and earlier are not listed here: see the Git history.

## [Unreleased]

### Developers

- Screenshots and clips of what 5.6.0 added, for cipi.sh and `docs/screenshots`: the marketplace (the list, the result, the box in *Overview*), a database elsewhere, a server without a database server, Brevo. `dev/README.md` says which ones need `CIPI_DEMO_NO_DB=staging`.

## [5.6.0] — 2026-12-31

For Cipi 6.3.0 and cipi/api 1.67: a marketplace of ready-made applications, and an app can have its database elsewhere. The Databases page is right with an older server too.

### Added

- **Marketplace, in New app.** 26 open source applications, installed and configured by Cipi: Boogle, BookStack, Checkin, Flarum, FreeScout, Grocy, Hackly, IndieStats, Jirafeau, Kanboard, Kimai, Matomo, MediaWiki, Moodle, Newsletter, osTicket, PHP Server Monitor, phpMyAdmin, phpMyFAQ, PrivateBin, Roundcube, Shlink, SnappyMail, Snipe-IT, Tiny File Manager and WordPress. Choose one and the form says what it is for, its licence, and what it needs on the server: what is there already and what will be installed with it. Then a name, a domain and, if you like, the administrator's email or login.
- **How to sign in comes with the result.** The job shows the address, the administrator and the password Cipi made, once: the panel does not keep them. An app from the marketplace has a box in its *Overview* with *New password* (for Shlink, *New API key*) and, for an application that is files and not a repository, *Update*.
- **Brevo, among the integrations** (34 now; Resend was there already). Its sending domains with their DNS records, published on Cloudflare in one click (a DMARC policy the domain already has is kept), *Authenticate*, and the SMTP `.env` of an app; the senders, confirmed with the code Brevo mails them; the log of the last seven days, by event; the blocked addresses, to send to again. Brevo has no API for SMTP keys: the `.env` says where to make one.
- **New app asks where the database is.** *On this server*, *SQLite* (a file of the app, kept across deploys) or *Elsewhere*: a managed database or another server's, with its address and login. For Laravel, WordPress, Symfony, Laravel Rust and Laravel Go. The server tries the connection before it creates the app. The password goes in the app's `.env` on the server: the panel sends it once and does not keep it.
- **On a server without a database server the form starts from what works there**: SQLite, or for WordPress the address of a database elsewhere. On an older Cipi it says to update the server first: a Laravel app would be given a database that is not there.
- **Where an app's database is**, in *Apps* and in the app's *Overview* and *Health*: SQLite, or MySQL or PostgreSQL elsewhere.

### Fixed

- **Databases said that a server without a database server "did not answer".** Installed with none, or after the last one was removed, its list is an error on Cipi 6.2.0 and before. The page now explains it: there is no MariaDB, MySQL or PostgreSQL on that machine, its apps are on SQLite or read a database elsewhere, and where to install one. *New database* is not offered for it.

### Tests

- `tests/standalone-infrastructure.php` (215): Brevo's records, `.env`, log and blocked addresses, and a DMARC policy that is there already. `tests/Feature/InfrastructureTest.php`: its account and its page.
- `tests/Feature/MarketplaceTest.php` (15): what is sent to the server for each kind of application, the database here, on SQLite and elsewhere, wrong input, an older server, someone who does not manage the server, the result, the box in the Overview.
- PHPUnit: a server without a database server, on an API that answers with an error and on one that answers with an empty list; no database created there; a server that is down is still an error; New app on SQLite, on a database elsewhere, on an older server, with a wrong address, by type of app; the password sent once and gone from the form.

### Developers

- The demo has the marketplace, and `hours`, an app that came from it.
- The demo: `CIPI_DEMO_NO_DB=fra1,staging ./dev/demo.sh` has those servers without a database server (*staging* is an older Cipi).

## [5.5.1] — 2026-12-28

### Fixed

- **The `.env` of a Mario user that must connect over TLS had no `MYSQL_ATTR_SSL_CA`.** A new user with *Refuse connections that are not encrypted*, or a new password for one: Laravel connected in the clear with that `.env`, and Mario refused it. The line is there now, with the authorities of the system, and a note on the file to use where Mario signs its own certificate. *Database and user for an app* had it already.
- **The command that makes a token on Mario's server** is `sudo mario token you@example.com`. Without `sudo` it stopped and asked for it.

### Tests

- `tests/standalone-infrastructure.php` (204): the `.env` of a Mario user that must come over TLS, and of one that need not.

## [5.5.0] — 2026-12-28

**Cipi Academy next to your apps, four more integrations you host yourself (Hub, Mario, IndieStats and Newsletter), and the webhook of a custom PHP app with a click.** The webhook, and what the panel says of an app on Hub, are for Cipi 6.2.0 and cipi/api 1.66.

### Added

- **Cipi Academy** in the top bar (#63). Open a lesson beside an app or server, read a worked example and compare it with a read-only command. Deploy, Previews, Routing, Analytics, Cache, Docker, Storage and Balancers open their own example. Videos and exercises open on cipi.sh only when you follow a link. The panel sends no server names, app names or referring URL.
- **Hub, your own Git host, among the integrations** ([hub.web.ap.it](https://hub.web.ap.it)), in a group of its own, *Code*. Give the panel Hub's address and an access token that may use its API, and see the repositories it reaches, their branches and their last 50 pipelines. For the projects you own or maintain: the webhooks a push calls, with whether the last call was answered, why not, and a test call; and the deploy tokens, made, shown once and deleted. *Deploy with Cipi* gives the address to paste in *New app* and the commands for the server. It needs a Hub with its API.
- **Three more that you host yourself, among the integrations**: 33 in all.
  - **Mario**, your own MariaDB server ([mario.web.ap.it](https://mario.web.ap.it)), under *Clouds and servers*. *Database and user for an app* makes both and shows the `.env` once, open only to the server you name. For each database: its size and limit, who gets in and from where, a server of the panel let in by its name, a copy made now, the copies with whether each can be put back. The users of MariaDB, with a new password shown once, and the work in the background, to follow or stop.
  - **IndieStats**, your own web analytics ([indiestats.web.ap.it](https://indiestats.web.ap.it)), under *Monitoring and errors*: the sites, a new one with the code for its pages, the visitors of a period against the one before, who is there now, pages, sources, countries and the other lists, goals.
  - **Newsletter**, your own email campaigns ([newsletter.web.ap.it](https://newsletter.web.ap.it)), under *Email*: the messages of each campaign with their report, a sending to pause and go on with, subscribers by address, tag or status, tags, segments, automations, the last 30 days.
- **A custom PHP app from before gets its webhook with a click** (App → Deploy → Git webhook), on a server with a domain of its own. For the Cipi and cipi/api that say an app can have one.

### Changed

- **A custom PHP app without a webhook says what is missing, and where to set it.** Nothing in such an app answers a push: Cipi does, on the server's domain. Without one the card sends you to *Server → Domain*, which now also says to use a domain no app uses: when an app's domain moves, expires or goes behind a proxy, the webhooks stay where they are.
- **The deploy key of an app on Hub** says that its repository is read over https with a deploy token, and that the key is not used there. It said that the app had no repository.
- *New app* says that a repository on Hub is given by its https address.

### Tests

- `tests/standalone-infrastructure.php` (202): 19 for Hub, from the address as it is typed to a webhook that does not answer; 44 for Mario, IndieStats and Newsletter.
- PHPUnit: the pages of Hub, Mario, IndieStats and Newsletter, with an account checked and saved; a custom PHP app with its webhook to turn on, and on a server without a domain; the deploy key of an app on Hub.

### Developers

- The demo has a Hub, a Mario, an IndieStats and a Newsletter (`dev/demo.sh --providers`), and a custom app made on a server without a domain no longer gets the webhook of `cipi/agent`.

## [5.4.0] — 2026-12-23

**A server can keep for its own shell what gives access to it** (#50, proposed by [donniewr](https://github.com/donniewr)). Where it does (`sudo cipi api access-commands off`, the default of a panel installed from now on), the panel shows the command to run there in place of the form. For Cipi 6.1.0 and cipi/api 1.65.

### Added

- **Where the form was, the command to run on the server**, copied with a click: an SSH key (*SSH*), a transfer (*Transfer*), a mesh network and Tailscale SSH (*Zero Trust*), a backup destination and the encryption key (*Backups*), an address let into a restricted API (*API access*). What gives nothing away stays here: a key is removed, a destination tested, a network left, Tailscale SSH turned off, the updates made stricter.
- ***API access* → What this panel may do to the server**: allowed or off, what that means, and the command that changes it. It is changed at the shell of the server only.
- **The Overview says when nobody has chosen**: a server that had a panel before its update keeps the commands on until somebody turns them off, or on.
- **A transfer to a server that takes keys at its shell only**: the panel cannot hand it the key, so the page shows the key and the command to run there, then checks the connection as for a server outside the panel.

A server that does not say (an older Cipi, a token without the ability) has its forms as before; what it refuses is shown with its own words, which name the command.

### Developers

- `CipiApiClient::accessCommands()`, `CipiApiException::accessOff()`, `Screens\Concerns\ReadsAccessCommands` (asked once for the page, again by Refresh); `components/on-the-server.tsx`: `accessOff`, `OnTheServer`, `ServerCommand`.
- The demo: on for *production*, off for *clients*, an older Cipi on *staging*; `CIPI_DEMO_ACCESS=kept|off|on` for all three.

### Tests

- `AccessCommandsTest` (6): the sections that know it, asked once; a server that does not say; a refusal said with the server's words; a target trusted by hand; someone who only views the server. PHPUnit 646, standalone 480.
- `dev/smoke/access.py`, in the browser on the demo: each section with the commands on, off and on an older server, and on a phone.

## [5.3.0] — 2026-12-22

**The dump of a backup, on your computer** (cipi-sh/cipi#642): **Databases → Backup** says where the dump is on the server, and now has a **Download** next to it. For Cipi 6.0.5 and cipi/api 1.64; on an older server the dialog is as it was.

### Added

- **Download the dump of a finished backup**, for who manages the server. The file goes from the server to the browser through the panel, a piece at a time: a dump of 57 MB took 1 MB of memory. The address is good for the account that asked, for 5 minutes. The server refuses a dump over 1 GB and the dialog says so, with the path to copy it from.
- **It is off until the server says otherwise.** The panel's token on that server has to name the `dbs-download` permission, and full access does not cover it: no server you have connected gives its databases out because the panel was updated. Without it the dialog has the command that makes such a token; put it in **Servers → Edit or rotate token**.

### Fixed

- The Backup button and the Restore dialog named `/home/cipi/backups` as the folder of the dumps. `cipi db backup` saves them in `/var/log/cipi/backups`.

### Changed

- From Cipi 6.0.5 a server installs the releases of the panel, not the tip of `main`: what is merged here reaches a panel with the next release.

### Tests

- `tests/Feature/DbDumpTest.php` (9): the dump byte for byte, at the panel's address and never the server's; a token without the permission, an older server, a dump over the limit, an answer that is not a link; another session, five minutes later, another role, signed out. PHPUnit 640. `dev/smoke/databases.py` downloads one in a real browser.

## [5.2.0] — 2026-12-21

**A server and an account are named by their UUID**, wherever the panel shows them: `/server/1` became `/server/3f2a…`, `?server=2` became `?server=9c1e…`. The numbers told how many servers there are and which came first. Nothing that was there before stops working.

### Changed

- **Every server and every account has a UUID**: a migration gives one to each row there is, and every new one gets its own as it is made — by the panel, single sign-on, an invite or the host app itself. The number stays the key every table joins on: grants, invites, passkeys, connections and the screens' own state point at a server or an account as they did.
- **The addresses**: a server's page is `/server/<uuid>`; the apps and the databases of one server are `?server=<uuid>`, and a Transfer's target `?to=<uuid>`; every link the panel writes — the sidebar, the header, the Dashboard, an app's page, the Databases' "no database server" links — carries the UUID.
- **What a page sends back**: the Dashboard, Servers, Apps, Databases, Team, the server page's picker, the header's switch, a Transfer's target, a dump being uploaded — a server and an account are named by their UUID, and found by it.
- **A UUID is never read as a number**: `(int)` of `1e2b…` is 1, which could be another server. A name that is neither a UUID of the panel nor a number is no server at all.

### Kept

- **`/server/1`, `?server=2`, `?to=3`**: a bookmark or a link from before opens the same page, written at its address now (`/server/1?tab=disk` → `/server/<uuid>?tab=disk`), only for someone who may open it — to anyone else it is refused as before, without saying the UUID.
- **A page loaded before the update** still sends numbers: they are read as they were.
- **Before `php artisan migrate`** there is no UUID yet: every page opens as before, by number, and nothing redirects.

### Tests

- `PublicIdTest` (9): every server and account has its UUID, one from before is given one; a UUID is never read as a number; `/server/<uuid>`, `/server/<number>` redirected with its query, an unknown UUID refused, a number someone may not open refused without its UUID; `?server=` by UUID or by number, the address written with the UUID; the switch by either; the Dashboard, Servers and server page send UUIDs back; the Team names accounts and servers by UUID and keeps the grants by number, a key that is neither left out.
- The tests that read ids read UUIDs (rows, links, menus, connection tests). PHPUnit 631, standalone 480 — and in the browser: on the demo before the migration every page opens by number; after it, `/server/1?tab=disk` opens at its UUID, no link names a server by number, `/apps?server=1` is written with the UUID, access given from the Team editor is saved; the smoke scripts of the server, apps, databases, team, settings and Cipi 6 sections pass.

## [5.1.0] — 2026-12-21

**The panel answers at once.** A section clicked is marked and shown at once, while the server is asked; a section still being read lets go as soon as another is clicked; the answers a section needs are asked together. The sections of a server and of an app are grouped anew. With Cipi 6.0.1, Mailer and Disk no longer seem to hang.

### Changed

- **A section shows at once.** The section clicked in the column is marked, and says it is being read, before the server answers — on a server's page and on an app's.
- **A section being read gives way to the next one.** The page sent one call after the other, each waiting for the one before: a section that took long — the Disk of a large server, the Mailer's check — held every click after it, and the page seemed to hang. Opening a section is now a read (`load`): one still under way is let go as soon as another is asked for, and one still waiting its turn is not sent. A change is never let go: it waits for its turn, as before. The deploy status an app's page asks every few seconds is not asked while the page is already waiting for an answer, so asks no longer pile up behind a slow one.
- **The answers a section needs are asked together.** Each is a `sudo cipi …` on the server, and a section waited for their sum. Now:
  - the reads of a Cipi 6 section (the Security scanner of an app reads four, its Optimizer four, its Shield three) and of a server's Cipi 6 cards are asked at once;
  - the Disk's two measures — the apps, and every database — are asked at once;
  - any other section is read as before the first time, and what it read is kept (the paths only, never an answer, in the cache, for 30 days): the next time those reads are asked together. A section that reads differently is kept as it read last; a read kept that the section no longer makes costs one answer nobody takes.
  - Asked ahead or not, each answer is asked once, taken by the read that needs it, and its error said where it was before.
- **Mailer**: "Can this server send mail?" is no longer read with the section: the section shows the service at once, and the check — the DNS, the reverse DNS, the blocklists, port 25 — is asked once it is on the screen, saying that it is under way. "Check again" asks it again.
- **The sections, grouped anew.**
  - A server: *General* (Overview, Domain), *Monitoring* (Metrics, Disk, Health, Monitor, Notifications), *Web* (Traffic, Analytics, Optimizer, Balancers), *Stack* (PHP, Node, Databases, Services, Packages), *Add-ons* (Docker, Search, Mailer, Storage), *Security* (Firewall, Shield, Security scanner, Certificates, Encryption), *Access* (SSH, Zero Trust, API access, Audit trail), *Operations* (Backups, Transfer, Updates, WordPress), *Cloud* (AWS, Lambda). Disk was under Operations, Notifications between Monitor and SSH, Mailer and Storage among the backups.
  - An app: *General* (Overview, Logs), *Monitoring* (Health, Metrics, Traffic, Analytics), *Web* (Domains & SSL, Routing, Cache, Optimizer), *Deploy* (Deploy, Previews, cipi.yml), *Configuration* (Environment, PHP, Octane, Composer auth), *Security* (Shield, Security scanner, SBOM, Access), *Cloud* (AWS, Lambda), *Tools* (WordPress, Artisan, Commands). The SBOM — what a release is made of — is a security matter, beside the scanner, not a step of the deploy.
- **Notifications** is `?tab=notifications`: it was `?tab=smtp`, a name from when the section was only the SMTP form. An address with the old name still opens it.
- **The pointer** on whatever can be clicked: Tailwind 4 gives a button the arrow, and the sections of a server and of an app, a switch, a tab, an option of a menu or of a list showed it.

### Developers

- `CipiApiClient::prefetch()` takes `[path, query, timeout]`, skips a path already asked ahead, and keeps what it asked while a block of `CipiApiClient::held()` runs (a loader inside that forgets its own no longer drops the section's); `prefetchOps()` asks reads of the operations' table; `recorded()` says which GETs a block made. `Screens\Concerns\ReadsTogether` keeps a section's reads.
- `useScreen()` has `load()` beside `call()`; `SectionLayout` takes `active`.
- The demo: `CIPI_DEMO_SLOW='/disk=6,/mailer/check=4' ./dev/demo.sh` for a server that takes its time; the demo API and the panel run four workers each (`PHP_CLI_SERVER_WORKERS`). PHP's own server may still hold a request a worker has taken behind the one it is answering: timings there are an indication, a server with PHP-FPM answers them side by side.

### Tests

- `ReadsTogetherTest`: the Disk's two measures once each; a section's reads kept (paths only) and asked together the next time, each once; the Mailer read without its check, which the page asks after; an app's Security scanner, its four reads once each; what is asked ahead held by the block that asked it, and forgotten after.
- `BusyFeedbackTest`: a read gives way to the next, a change never does; every section switch is a read. `NotificationsTest`: `?tab=smtp` and `setTab('smtp')` open Notifications.
- PHPUnit 622, standalone 480. Against a demo server whose Disk takes 6 s a measure and whose mail check 5: the client asks the Disk's two measures in 6.1 s, where one after the other takes 12; in the browser a section is marked in 0.1 s, PHP shows in 0.2 s while the Disk is still being read, Mailer in 0.2 s with its check after (5.6 s).

## [5.0.1] — 2026-12-21

### Fixed

- **The red line above the page stayed after the error had gone**: "Panel API error (HTTP 500)…" remained above an app's or a server's page until it was opened again, even when what came after worked. Now it goes as soon as the server takes work again: a job it accepts, or an operation it answers. The 500 itself, on turning analytics on and on every Cipi 6 job, came from the server: it is fixed in cipi/api 1.63.1 (`sudo cipi api update`).

## [5.0.0] — 2026-12-19

**The panel of Cipi 6, rewritten in React.** Every page is now React 19 with shadcn/ui and Tailwind 4, served through Inertia by the same Laravel package — the same routes, the same accounts, the same rules on the server side. Everything Cipi 6 adds is in it, on a server with Cipi 6.0.0+ (cipi/api 1.63+). A server with an older Cipi keeps working: what it cannot do is said where it would be, with what to update.

### Changed

- **The whole panel in React** (Inertia + React 19 + shadcn/ui + Tailwind 4): dashboard, apps, the page of an app and of a server, databases, connections, integrations, team, settings, the sign-in pages. A screen is a PHP class that keeps its state on the server, signed, and that React draws: what the browser holds is what the page shows, never a whole model; a value a page decides is locked; a secret typed in a form is sent once and kept by no screen.
- **The sign-in pages fit the window**, without scrolling, on a phone too, beside an abstract picture in Cipi's colours that moves slowly (and stands still for who asked their system for less motion).
- **Layouts that hold at every width**: cards and tables answer to the width of their card, not of the window; rows keep the page's rhythm; a phone never scrolls sideways. An alignment check of every page at eleven widths is in `dev/smoke/align.py`.
- **The job overlay** says what a job left behind in its words — "The dump is on the server", with its path, for a database dump (#642: it said the opposite). Downloading a dump from the panel is not in this release.
- **Livewire and the Blade views are gone**: `livewire/livewire` is no longer a dependency, and the one Blade view left is Inertia's root. The pages ship built in `dist/`, so a server needs no Node. `cipi-gui:refresh-theme` and the cache of the compiled views follow the built pages.
- **Filter menus with many entries** (servers, types, databases) have a search field again, as in 4.x.

### Fixed — found while moving the tests to the new pages

- A guest who opened a page of the panel was sent to the host app's `/login`, not the panel's, when the host app set its own redirect later.
- A form sent a second time kept the errors of the first one beside the new ones.
- Settings gave a member's page the panel's single sign-on and address settings, which only an admin sees (the page did not show them, but the browser had them).
- Server → Overview showed an IPv6 address the server sent without checking it was one.
- The page of an app linked to pages of its server (PHP, packages, the domain, AWS) for a person who cannot open that server: the links are plain text for them, as in 4.x.
- Connections no longer said which command opens a restricted API whitelist to the panel (`sudo cipi api ip-whitelist add <panel IP>`).
- Three actions of Integrations — "Disable backups" (DigitalOcean, Hetzner) and Hetzner's rescue mode — were drawn without their icon.
- When a provider's background work ended with only a message, the dialog that offered to check again stayed open and still said the provider was working on it. It closes now, and the toast says how it ended.

### Added — Cipi 6

- **Shield and the WAF** per app (rate limits, addresses, blocked paths, bots, Coraza in detect or block, its events), and the server's WAF engine.
- **The Security Scanner** per app: scans by profile and schedule, reports (JSON, and HTML/PDF from the panel), a register of issues with their state, errors from the logs, notifications.
- **Balancers**: HTTP and TCP, backends, health checks, drain, maintenance, canary, their domain.
- **The Optimizer** per app: rules edited in the page, preview, versions and rollback, translations, images.
- **Traffic and analytics** per app, the encryption state of the server, **WordPress** updates with a snapshot and a way back, point-in-time recovery and the slow query log, the SSH port in two steps, swap, log forwarding, the visitor's real address behind any proxy, CDN or tunnel.
- **Docker services**: a preset; any image — a private registry's too, with Docker signed in from the page (**Private registries**, the token typed once and sent to `docker login` on the server); or a **Compose project** of your own, from a Git repository (its deploy key shown for a private one) or from a compose file pasted or loaded, which the server reads and checks before anything runs: **Check** says what it would run, or each thing it will not take (privileged, a capability, a device, the host's network, a folder of the server…). A project's containers and their state are listed; its logs are read all together or one container at a time; **Update from the repository** reads it again.
- **Cipi Mailer** (domains, DKIM and DNS checks, users, relay, queue, log) and **Cipi Storage** (buckets, keys and scopes, apps linked, lifecycle, CORS, public buckets, the endpoint), and a backup profile that keeps the buckets.
- **Each person chooses their time zone and their language** (Settings): dates and times are shown in theirs. The panel is ready for English — the default — and 38 European languages; the catalogs of the other languages are to be filled.
- **Webdock** joins the integrations (29 connectors), with the clouds and VPS. Its servers — start, reboot, stop, a snapshot, a new profile after Webdock's own check of what it would warn about and charge, delete — their shell users, the account's snapshots (restored, or deleted when Webdock does not keep them itself), SSH keys, scripts and events. **A new server can install Cipi as it starts**: the panel writes a script to the Webdock account for the key of the `cipi` user (one per key, used again), which brings Ubuntu up to date and runs the installer unattended, as the docs ask; it is refused on an image with a web server and without a key, and a key that is not one OpenSSH line never reaches it. What Webdock goes on with after its answer — a new server, a snapshot, a restore — is followed by its callback until it ends ("Check again"). A legacy LXD server of Webdock is told apart: Cipi's installer stops on a container.

### For developers

- **The tests follow the pages**: the PHPUnit suite (614 tests) checks a screen through the data its page is given, the React source of the page (`assertPageSays`), the lists it shows (`assertListed`) and what it refuses (`assertForbidden`); the Livewire dimension of the CI matrix is gone. A front-end job type-checks the pages, builds them and fails when `dist/` is not the build of the sources.
- **`npm run lang`** keeps the language catalogs: `npm run lang -- it` writes `resources/lang/it.json` with every text of the pages and the screens (4,000-odd), the translations already there kept. The same catalogs translate `__()` on the server (sign-in errors, the connectors' labels); a catalog in the host app's own `lang/` wins. CI checks that an existing catalog lacks no text.
- `dev/demo.sh` runs the panel against a demo API of three servers that answers every page, Cipi 6 included (`--providers`: the integrations; `--shots`: what the screenshots show). `dev/smoke/` checks the pages in a browser; `dev/screenshots.py` takes the screenshots of the docs, light and dark, at twice the resolution.

### Not in the panel

- A disk's key, the WAF's removal, SSH moved in one step, where the logs are forwarded, a compose file or folder of the server for a Docker project, the deletion of the recovery bases, the mail service or the storage removed: the server's shell.

## [4.28.0] — 2026-12-18

**The PHP settings from the panel, and the cookies that skip an app's page cache.** Upload size, memory, timeouts, the time zone — the `php.ini` values almost every site changes — are set for a server and for each app without opening a terminal. And an app that shows a different page to who has chosen a currency or a language names the cookie that says so. On a server with Cipi 5.35.0+ (cipi/api 1.63+).

### Added

- **Server → PHP → PHP settings** (for who manages the server): the `php.ini` values of the server, for every PHP installed, web requests and the command line alike.
  - The ones almost every site changes come first — `upload_max_filesize`, `post_max_size`, `memory_limit`, `max_execution_time`, `max_input_time`, `max_input_vars`, `max_file_uploads`, `date.timezone` — and the rest (errors, sessions, OPcache) is folded under them.
  - Each says its value and who set it: *Set here*, *Cipi* (what a server starts with) or *PHP default*.
  - **Save changes** sends only what was changed, as one job: PHP-FPM restarts once. An upload size takes `post_max_size` and `memory_limit` with it when they would cap it — the server does it, and the job says so.
  - **Reset** on a value set here takes it back to PHP's own.
  - The settings are the ones the server says it writes. `open_basedir`, `disable_functions`, extensions and the like are not among them: Cipi manages those, and the panel has no field for them.
- **App → PHP** (a new tab for PHP apps; changing needs the Edit ability on the app): the same settings for one app. It follows the server's unless it has a value of its own, and the server's is shown beside each. An app's values are for its web requests — queue workers, artisan and cron run on PHP's command line, with the server's — and the tab says so; for an app PHP-FPM does not serve (Octane), it says that a value written here would not reach its requests.
- **App → Cache → Cookies that skip the cache** (Edit on the app): the cookies of its own that keep a request out of the page cache, one per line — `wmc_current_currency`, or `pll_*` for every name that starts so — on top of the logins and sessions Cipi already knows. Saved on its own, with the cache on or off; a refusal of the server (a name, `nginx -t`) is shown in its words and nothing changes.

### Changed

- The API client has `phpIni()`, `setPhpIni()`, `unsetPhpIni()` (the server's with no app, an app's with its name) and `setPageCacheCookies()`.

### For older servers

- A server without the PHP settings' route gets a line in the card saying what to update; the rest of Server → PHP is as before.
- The cookies card appears only on a server that says an app's cookies.

### Not in the panel

- Putting every server-wide value back to what Cipi installs (`sudo cipi ini reset`) and the functions PHP may not call server-wide (`sudo cipi ini disable`) stay on the server. An app's disabled functions are where they were, on its Access tab.
- A setting that is not on the server's list cannot be written from the panel, by design.

### Demo

- The demo API answers the PHP settings of a server and of an app (set and unset as jobs, an upload size raising the two limits above it) and an app's cache cookies.
- `dev/screenshots.mjs` knows `server-php-ini` (dark and light), `app-php-ini` and `app-cache-cookies`. No image in `docs/screenshots` changed in this release: they are taken by the screenshots workflow.

## [4.27.0] — 2026-12-17

**The deploy key of an app, a deploy that says what it is doing, and a server with no database server of its own.** The key is shown where the app deploys, and a new one can be made also when the Git forge refuses it — the regeneration that could not be done. A deploy or a rollback can be started with `-v`, `-vv` or `-vvv`. And Server → Databases uninstalls MariaDB, MySQL or PostgreSQL: replaced by the other one, or removed, for apps whose database is on Amazon RDS. On a server with Cipi 5.34.0+ (cipi/api 1.62+).

### Added

- **App → Deploy → Deploy key** (for whoever sees the app; a new key needs Deploy):
  - The key the app reads its repository with, copied with a click, with its fingerprint and type, the repository and the branch.
  - Whether Cipi added it to the repository on the forge (GitHub, GitLab…), or — when it did not — the lines that say where to add it by hand, and that the server has no token for that forge when that is why.
  - **Regenerate** asks first, and says what it costs: with a token for the forge, Cipi adds the new key to the repository and takes the old one off, and nothing changes if the forge refuses; without one, deploys fail until you add the new key yourself.
  - **When the forge refuses** — a saved token that cannot manage that repository's deploy keys answers HTTP 404 — its reason is shown, nothing has changed, and **Make it anyway — I add it to the repository by hand** makes the key without asking the forge. The card then shows the new key, where to add it, and the fingerprint of the old one to remove from the repository.
  - After a new key the forge took: whether the old one was taken off, and whether the server reads the repository and the branch with the new one.
  - Not while a deploy of the app is running. Any other refusal of the server is shown in its words.
- **App → Deploy → Output**: how much Deployer says in the deploy or the rollback started from the tab — *Normal*, `-v` (the commands it runs), `-vv` (the commands and their output), `-vvv` (everything). For a deploy that waits or stops without saying why: the job's output, and the deploy log, then show the command it is on. The job is named after it (`Deploy shop -vv`).
- **Server → Databases → Uninstall…** on an installed MariaDB, MySQL or PostgreSQL (for who manages the server). The server says what it would do before anything is asked of it:
  - **Replace it with MySQL** (or with MariaDB, where MySQL runs): on a server with no databases and no apps on port 3306, because the data is not converted. Elsewhere the choice is there, greyed, with the reason and how many databases and apps are in the way. PostgreSQL has nothing to be replaced with.
  - **Remove it from this server**: its databases are listed; a last dump of each is kept on the server and the data directory is moved aside, not deleted. *No last dump* is a box to tick — and the only way for a server that does not answer, which the dialog says.
  - **The apps that still read this server** are named: they stop working without it, and removing it all the same is one more box to tick. The apps that read their database elsewhere are listed as not touched.
  - What the default engine will be afterwards — or that no database server is left on the machine.
  - A removal is confirmed by typing the server's name. Both run as a job; a finished removal shows where the dumps and the data directory are, and the default engine now.
- **No database server on this machine**: Server → Databases and the Databases page say so on a server that reports it, instead of an empty list — its apps read their database elsewhere, and MariaDB, MySQL or PostgreSQL can be installed again from Server → Databases.

### Changed

- The MariaDB card of Server → Databases points at **Uninstall…** for MySQL in place of MariaDB (and back), where the server can do it from the panel; on an older server it still gives the command to run there.
- The API client keeps `forge_refused` of a refused request (`CipiApiException::forgeRefused()`).

### For older servers

- A server that does not have the deploy key's route gets a line saying what to update, no *Regenerate*, and no *Output* choice: a verbosity it would not read is never sent to it.
- *Uninstall…* and the *No database server* state appear only on a server whose list of engines says whether the machine has one.

### Not in the panel

- The token that lets Cipi add deploy keys to a forge is saved on the server (`sudo cipi git github-token <token>`, `sudo cipi git gitlab-token <token>`).
- The dumps and the data directory a removal leaves are read, restored or deleted on the server.

### Demo

- The demo API answers the deploy key (GitHub refuses a new one for `docs`, so the way by hand can be tried), `verbose` on a deploy, the engines' `local`, and the plan and the job of an uninstall.
- `dev/screenshots.mjs` knows two more shots, `app-deploy-key` and `server-engine-uninstall` (dark and light). No image in `docs/screenshots` changed in this release: they are taken by the screenshots workflow.

## [4.26.0] — 2026-12-15

**Server → Certificates: the certificate authorities of a private network.** For a server the internet cannot reach — in a VPC, on premises — whose apps, panels and Git server have certificates of a CA of the company's own. And durations that read like Cipi's own: `9m 14s`, on one line.

### Added

- **Server → Certificates** (under Security; ability `ssl-manage`):
  - **Where certificates come from**: Let's Encrypt, or the ACME server of your CA (step-ca, Vault PKI, EJBCA…) — every certificate the server asks for from then on, apps, previews, this panel and the API. The card says whether that server answers, the key id of the account binding when there is one, and the certificates that renew from it. The server asks it for its directory before anything is saved: what it refuses is shown in its words, and nothing changes. The HMAC key is typed in a password field, kept in the server's vault, emptied from the form once saved and never shown again. *Back to Let's Encrypt* asks first.
  - **Trusted certificate authorities**: the CAs of your own the server trusts besides the public ones — curl and the health check after a deploy, PHP, Git, Composer and certbot then trust what they sign. Paste the CA's certificate (PEM; a private key, or two certificates at once, is told before anything is sent), with a name or the one from the certificate. Each row has its subject, SHA-256 and expiry; *Remove* asks first.
  - A note on what else works on a private network: a certificate of your own per app and for the panels, Let's Encrypt over Cloudflare DNS, and that the panel trusts what the server it runs on trusts.

### Changed

- **Durations read like Cipi's own**: `45s`, `9m 14s`, `1h 5m` — a zero part left out (`2m`, `1h`) — with a space that does not break, so a duration never ends a line with `9m` and starts the next with `14s`. The deploy banner, the audit's *Took*, the last deploy and its average, the toasts, and the clocks that count while a deploy or a job runs (the job's clock showed seconds alone: `554s`). One helper in the page (`cipiDuration`) for the clocks, `DeployLog::format` for the rest.

## [4.25.1] — 2026-12-11

### Fixed

- **How long a deploy took was not shown at some widths** (App → Deploy, the audit). *Took* is the first column to leave when the table has no room — under about 46rem of card, or sooner in a table with long branch names or commit titles — and unlike *Origin* and *By*, which are then said under the event, nothing said it in its place. Between that width and the one where each row becomes a block (which shows every cell again), the time of every deploy was gone. It is now after the date, in the cell that stays: `2026-12-11 14:30 · took 9m49s`, and `· 7m24s so far` for a deploy that is running. Where the column is there, nothing is added.

## [4.25.0] — 2026-12-10

**An app's database on RDS, its cache on ElastiCache and its jobs on SQS, from the panel** — and CrowdSec without its rescue listener. On a server set up for AWS, App → AWS moves the database to RDS with the server's own engine and version, keeps the cache on Valkey on ElastiCache and runs the jobs on SQS queues of the app's own. Each one can go on an instance the server's apps share, or on one of the app's own.

### Added — App → AWS: database, cache, jobs

On a server set up for AWS (Server → AWS), with the fourth IAM policy attached to its role.

- **Database on RDS** (Laravel, Symfony, WordPress):
  - The engine and version are the server's (MariaDB, MySQL or PostgreSQL), so moving the database is a copy: a dump on the server, a restore on RDS. The app gets a database, a user and a password of its own on the instance, read over TLS.
  - **The instance**: by default the one the server's apps share, or *an instance of the app's own*. Class and storage apply to an instance created now. Creating one takes 5 to 15 minutes, AWS bills it by the hour, and the job follows it.
  - **The data**:
    - *copy the app's database from the server* (the default);
    - *copy it over what RDS holds from the last time*;
    - *do not copy*.
  - A Laravel app is in maintenance mode during the copy. A Symfony or WordPress app has no maintenance mode, so copying it is asked for with a box to tick.
  - The section shows where the database is (instance, engine, class, status, endpoint), since when, and whether it is still waiting for its instance. In that case, **Turn on again** finishes the move.
  - **Back to the server's database** asks first. The app gets the database on the server back, as it was when it moved. What the app wrote on RDS since then stays there and is not copied back.
- **Cache on ElastiCache** (Laravel, Symfony): Valkey over TLS, on the shared instance or one of the app's own.
  - On the shared instance, the app's user reaches only its own keys.
  - *Sessions on ElastiCache too* is for Laravel apps; everyone signed in signs in again once.
  - **Turn off** puts the cache back on Valkey on the server.
- **Jobs on SQS** (Laravel, Symfony): 1 to 10 queues of the app's own, the first one being the default.
  - Each has a dead-letter queue, which keeps a job after 5 failed tries.
  - The section lists the queues with the jobs waiting and those being run.
  - The names given replace the app's. A queue taken away stays on SQS with its jobs.
  - Not with Horizon: the server says so.
- Every change runs as a job, needs Edit and asks first. What the server would refuse is said under the field before anything is sent: a class that is not `db.*` or `cache.*`, storage outside 20–6000 GB, a queue name that is not one.
- A job that stops part way, for example while an instance is still being created or when RDS already holds tables, leaves the section showing where it stopped.

### Added — Server → AWS

- **RDS and ElastiCache**: the server's instances, shared or of one app, with their engine, class, status and the apps on each, plus the private subnets and the security group they are reached through.
- The **Apps** list gets a *Data* column: RDS, ElastiCache and SQS for each app, grey when turned off.
- The fourth policy, `cipi-server-data`, is shown when the server gives it, and the set-up steps say it goes on the same role. The boundary's description names the apps' SQS queues.

### Added — Firewall: CrowdSec without its rescue listener

On a server that reports it (cipi-sh/cipi#627):

- **Enable CrowdSec** offers *Without the rescue listener*. The rescue listener is the extra port, and the one-shot link in the notification mailbox, that lifts a ban.
  - With the option ticked, the tab lists the ways back after a ban that the server finds: a mesh network, SSH through the Cloudflare Tunnel, addresses on the allowlist.
  - It also lists the panel itself: the panel's address goes on the allowlist, and from another server the panel can lift a ban.
  - *The provider's console is my way back too* can be ticked as well.
- **Where CrowdSec runs**, *Rescue* says whether the listener is off by your choice, and how you get back after a ban.
  - **Turn the rescue off** asks first, and the server refuses when there is no way back. *The provider's console is my way back* is offered when the server finds none.
  - **Turn the rescue on** asks first. The server then mails the new link.
- A server that does not report the choice is never sent one, since it would start the listener all the same.

### Not in the panel

- Reading or rotating the rescue token stays at the server (`sudo cipi crowdsec rescue token|rotate`).
- Deleting a database, a cache or queues on AWS, and deleting an instance, are the server's shell. The sections give the commands: `sudo cipi aws database|cache|queues <app> destroy --confirm=<app>` and `sudo cipi aws instances destroy <id> --confirm=<id>`.
- On a server that does not know RDS, ElastiCache and SQS yet, App → AWS says what to run to update it.

## [4.24.0] — 2026-12-10

**A Laravel app on AWS Lambda too, from the panel.** A few routes on a function and the rest on the server, or the whole app behind CloudFront with the server as the fallback: turned on, deployed, checked and cut over from the app's page. And in the Firewall, one ban lifted at a time — the repeat offenders' week (recidive) without the rest.

### Added — Lambda

On a server set up for AWS (Server → AWS), with the third IAM policy attached to its role.

- **Server → Lambda** (Stack, next to AWS): what the server set up for the functions — their private subnet, the server's private address, their way out to the internet (through the server, or a NAT gateway), the proxy that nginx sends offloaded routes to, the bucket of the packages, and the ports open to the functions alone, with what each is for. It lists the apps on Lambda, each with its mode and live version, linked to the app. **Set up Lambda**, with the choice of the way out, is for who manages the server and runs as a job; run again, it puts back what is missing. When AWS is not set up yet, the section says so and links to Server → AWS.
- **App → Lambda** (Services; Laravel apps):
  - **Offload**: the URL prefixes the function answers (up to 10), sent there by nginx with the app's basic auth.
  - **Primary**: the whole app behind CloudFront and API Gateway. The section shows the certificate's DNS records (copied with a click) until AWS issues it, then the CloudFront address to try before moving the DNS. **Cutover** and **Failback** run as jobs, and the job's output gives the DNS records to change: Cipi never changes the DNS itself.
  - **Settings**: memory, timeout (at most 28 seconds in primary mode), concurrency, the files of `public/` served from S3, and the prefixes kept on the server. Wrong values are refused under their field, as the server would refuse them.
  - **What is live**: the version and release, when it was deployed, and the environment (how many secrets are in SSM and how many settings are inline). A warning appears when the server runs a release Lambda does not have yet.
  - **Deploy on Lambda** and **Sync the environment** need Deploy.
  - **What the app needs** checks Bref and its bridge, PHP, sessions, cache and database, the sizes, and the live version.
  - **The function's logs** (web or artisan, from 15 minutes to a week) need Logs.
  - **A serverless.yml for plain Bref** shows the same function and settings, to copy, in case the app leaves Cipi.
  - Turning Lambda on, changing its settings and turning it off need Edit. Turning it off is not offered while the app is cut over. Every change runs as a job and asks first.
- **Server → AWS** shows the third policy, `cipi-server-lambda`, when the server gives it. The set-up steps say it goes on the same role.

### Changed — Firewall: one ban lifted at a time

- **Banned now** shows, for each address, every ban it has: `sshd · failed SSH logins`, `recidive · repeat offenders` (amber: banned again and again within a day, kept out for a week), `CrowdSec`. Each comes with what is left of it ("6d 23h left", "for good").
- **×** on one of them lifts that ban only, and the address's other bans stay. It asks first. This is `fail2ban-client set recidive unbanip <IP>` from the panel, without a shell. **Lift** (one ban) or **Lift all** (several) takes away every ban of the address, as *Unban* did, and asks first too.
- On a server whose API cannot lift one ban at a time, the × is not offered: the API there would lift them all.
- Numbered steps (Server → AWS, Lambda, Zero Trust) show their numbers again: the base CSS took the marker off every list, and the utilities those lists name were missing.

### Not in the panel

- Artisan on Lambda (`sudo cipi serverless run <app> -- …`) and removing Lambda from the server (`sudo cipi serverless uninstall`) are the server's shell. Both sections give the command.

### CI

- **The test matrix installs again when Laravel has an advisory with no fixed release yet.** Composer (2.9+) blocks every version with a security advisory. On 2026-12-10, `laravel/framework`'s advisories blocked every version, so no PHPUnit job could install:
  - every 12.x, including 12.76.0, the latest, because some ranges, such as `<12.76.0|<13.46.0`, take in the whole 12.x series;
  - every 13.x as well, for about an hour.
- The workflow now exempts `laravel/framework` alone from blocking. This applies in CI only; `composer.json` is unchanged, so the apps that install the panel still block as before.
- A new step, **Security advisories**, runs `composer audit` and shows what it finds as a warning, without failing the job.
- The panel's code is the same: nothing changed for who installs it.

## [4.23.0] — 2026-12-10

**The audit trail shows what was done on the server too, and where people were.** Changes made with `sudo cipi` over SSH, by cron or by a timer are in the list next to the panel's, with the user who logged in, the SSH key and the address of the session. A panel record shows the address of the person signed in, not only the panel's own. The row of filters lines up.

### Added

- **Changes made on the server** (with a server whose API reads them): `sudo cipi …` over SSH, cron, timers — newest first among the panel's records, with a badge for where they came from (SSH, cron, timer, console), **who** (the user who logged in, and the SSH key of the session by its name in `authorized_keys`, its fingerprint on hover), **from** (the address of the SSH session), **what** (what Cipi did) and the command, without its secrets. Their numbers start with S: they are the server's own ledger.
- **Where**: everywhere (the default), this panel, the API and MCP, or the server alone — the server alone lists what the panel itself ran there too. **Kind**: *changes on the server* next to changes through the API, secrets read, MCP tools and refused requests.
- **Who opened this page**: unticked by default — opening the trail is a read of it and is recorded, but no longer fills the list; tick it to see who looked.
- **Verify the chains**: the panel's and API's trail, and the server's ledger, each said on its own line — intact, empty, broken (with where to compare on the server) or not available on this server, and why.
- A server whose API does not read the server's changes yet says so above the list, with the commands to update it.

### Changed

- **From**: every call to a server carries the address of the browser of who is signed in (`X-Cipi-Actor-Ip`), next to `X-Cipi-Actor`. The panel calls the API from its own machine — `127.0.0.1` when they share it — so the list shows the person's address, *via* the panel's below it. Like the person, it is what the panel says: the server keeps it apart from what it saw. Never sent from a job or a command.
- **The row of filters**: a label over each field, and **Show** on the line of the inputs (`field-action`, as the other rows of the panel) instead of the line of the labels.

### Added — AWS: mail through SES and files on S3

On a server that runs on EC2. Nothing is typed in: the server uses the role of its instance and gives each app an IAM user of its own.

- **Server → AWS** (Stack): whether the server is on EC2 and set up, the account, the role, and whether only root may use it. It also lists the apps that use SES or S3. Before the set-up, the steps in the AWS console come with the two IAM policies to copy, filled in with the server's account. **Set up AWS** is for who manages the server and runs as a job.
- **App → AWS** (Services; Laravel, Symfony and WordPress): **Mail through SES** from a domain, with the three DKIM records to add at the DNS (copied with a click), a warning while the account is still in the SES sandbox, and its daily quota. **Files on S3**: a bucket of the app's own, readable only under the public prefixes given, which can be changed later; existing files are copied from a folder of `~/shared`, and nothing is deleted. **What the app's code needs** checks the packages or WordPress plugins, the firewall rule and the domain. **Rotate the access key.** Who may view the app sees all of it; who may edit it turns things on and off. Every change runs as a job and asks first.
- **Off is not delete**: the app's earlier settings come back, and the identity, the bucket and its files stay. The panel has no button to delete them; both sections give the command to run on the server.

## [4.22.0] — 2026-12-09

**What an app is made of, and who did what.** A section of an app lists every component of its live release — Composer, Cargo, Go, npm, WordPress core, plugins and themes — and hands it over as CycloneDX or SPDX. The server has an **Audit trail**: what was changed, read or refused through the panel, the API and MCP, by which token, from which address, and for whom — the panel now tells the server who is signed in.

### Added

- **App → SBOM** (Deploy, for who may view the app): the components of the live release, read on the server from the files its package managers left in it — nothing is fetched — by ecosystem, with versions and licenses; filtered as you type; development dependencies at a click. **CycloneDX** and **SPDX** downloads, `<app>-<release>.cdx.json` / `.spdx.json`, for Dependency-Track, OSV-Scanner, Grype, a customer or an auditor. What the server warns about (a `composer.json` without its lock file, a `yarn.lock` it does not read) is said. Read again after a deploy.
- **Server → Audit trail** (Security): every request that changed something, read a secret (an app's `.env`, its `auth.json`, the backup key) or was refused, and every MCP tool call — newest first, with the token, the address, the person the client acted for, the app and the result; filtered by days, app and kind (changes, secrets read, MCP, refused), paged. **Verify the chain** walks its hash chain: each record carries the hash of the one before it, so a record changed or taken out shows. The view says where root keeps its own copy on the server, and the ability a token needs (`audit-view`).
- **Every call to a server says who is signed in**: the panel sends the e-mail of the user as `X-Cipi-Actor`; the server's audit trail keeps it next to the panel's token. One line, at most 190 characters; nothing is sent outside a request (a job, a command).

### Notes

- Both need the server's Cipi and API up to date; a token made before the audit trail existed has no `audit-view`: create a new one from Connections. A server that cannot answer yet says why in the section.
- `tests/standalone.php`: the Deploy group of an app's sections now lists `sbom` after `yml`.

## [4.21.0] — 2026-12-09

### Added

- **PHP functions disabled for one app**, in the Access tab of an app ([cipi-sh/cipi#617](https://github.com/cipi-sh/cipi/issues/617)): what is turned off in the app's PHP-FPM pool, for web requests (queue workers, artisan and cron run on PHP's CLI). Who edits the app adds functions — typed, or what Cipi's webhook pools disable in one click; both ask first, as PHP-FPM restarts and every app on its PHP version is interrupted for a moment. An async job, over `POST /api/apps/{name}/disable-functions`; the list is read again when it ends.
- **The panel never takes a function off the list**: the card says the command for the server, `sudo cipi ini disable remove <function> --app=<app>`. The client has no call for it, and neither has the API.
- An API or a server that cannot answer yet says why in the card, not as an error of the page.

## [4.20.0] — 2026-12-08

### Changed

- **The infrastructure connectors are a package of their own, `cipi/connectors`**, in `packages/connectors`, so Cipi Desktop draws its Infrastructure pages from the same definitions. Namespace `CipiGui\Infrastructure` → `Cipi\Connectors`; the panel still autoloads them, nothing to install. They no longer read the panel's models: the panel hands them its servers, the connectors it has accounts of and their clients through `Cipi\Connectors\Context`. Nothing changes on the pages.

### Added

- **`packages/connectors/bin/cipi-connectors`**: the connectors for a program that is not Laravel — one JSON request a line on standard input (`catalog`, `context`, `verify`, `sections`, `list`, `options`, `run`, `poll`), credentials sent with each request and kept nowhere. `tests/standalone-infrastructure.php` checks it.

## [4.19.0] — 2026-12-06

**An app keeps what it writes, whatever its type.** Uploads in `public/uploads`, the folder of an SQLite file, a Symfony app's `var/data`: name them under **Shared directories** and every release links them from `shared/`, so a deploy no longer starts them empty.

**How an app is doing inside** has a section of its own, **Health**: the last run of the scheduler, the processes beside the app, the size of its databases and of its Valkey, and what is wrong in its `.env`.

### Added

- **Shared directories**, in an app's **Configuration**, for every type deployed in releases — Laravel, Symfony, WordPress, Laravel Rust, Laravel Go, Node. Folders the app writes to while it runs, one per line, inside the repository; the hint says what the type shares already (`storage/`, `var/log` and `var/sessions`, the uploads folder). Saved with the other fields, applied at the next deploy; a folder taken off the list keeps its files in `shared/`. The **Details** card lists them. The create form has the same field, under *Shared directories*.
- **Deploy switch**, for an app with a server of its own (Node SSR, Laravel Rust, Laravel Go): *Blue/green* — the new release starts beside the one serving — or *Stop, then start*, for an app that cannot run twice at once (an SQLite file, a lock, a fixed port). The site answers 502 for the seconds in between, and the old release is started again when the new one does not start. In **Configuration**, in the **Details** card and in the create form.
- **Health**, under General, for every app:
  - **Checks** first: what is wrong in the `.env` or the setup — `APP_DEBUG` on in production, no `APP_KEY`, a queue with no worker to run it, Horizon not running, an SQLite file inside the release that the next deploy would lose — each *to fix* or *to look at*, or *All good*.
  - **Scheduler**: running on time, late, last run failed, no run yet, or off; when it last ran and its exit code.
  - **Processes**: every program Supervisor runs for the app — queue workers, Horizon, Reverb, Octane, its own server — with its state.
  - **Databases**: the size and tables of each. **Valkey**: memory used of its limit, keys.
  - Measured when the section opens; *Check again* measures again.
- **Actions → Clone app**, for a Laravel or a custom app, for who manages the server: a copy as an app of its own on another domain — a staging copy, a demo. The dialog takes the domain, a name (from the domain when empty), the environment (`staging`), the branch for a Laravel app, and whether to copy the data.
  - A custom app's copy gets its files and, for each of its databases, one of its own: its user signs in with the source's password, and the lines of the copied files that name the database — `wp-config.php`, an `.env` — are pointed at the copy's, so the clone never writes into the source's data. The job result lists the databases and what still names the source's.
  - Node, Laravel Rust, Laravel Go, WordPress and Symfony apps are copied as the preview of a branch: **Previews**.
- **Apps: the title of the commit** that went live, under the time of the last deploy, cut to the column; the whole line, with the commit, in its tooltip.

### Notes

- A server that does not report shared directories or the switch shows neither field; **Health** and cloning a custom app ask for an up-to-date Cipi on a server that does not have them.

## [4.18.1] — 2026-12-05

**The sign-in is no longer free to try again and again.** A wrong password, a wrong authenticator code or a made-up invite link now makes the next try wait — and a code that was used once is not good a second time. (Issue #34.)

### Added

- **Failed sign-ins are counted.** After 5 wrong passwords for an email from an address the next try waits, even with the right password; 30 failures from one address — whatever the emails — stop that address the same way. The page says how long to wait. A good sign-in starts the count again.
- **Failed 2FA codes are counted per account.** After 5 wrong codes the sixth is not tried, whatever it is. A right code starts the count again. (The passkey routes had limits of their own since 4.8.0 and keep them.)
- **The invite link and its form are limited per address**: 20 requests a minute. The token is 48 random characters; this is a second wall.
- **An authenticator code is good once.** The time step of the last code taken is kept, and the same code — or an older one — is refused, so six digits seen over a shoulder or read from a log open nothing a second time. The code that confirms a new secret counts as taken. Needs the migration of this release (a column on `users`, `two_factor_last_step`); until it runs the old check stays.
- **Settings of the limits**, in `config/cipi-gui.php` under `throttle` and in the `.env`: `CIPI_GUI_THROTTLE_LOGIN` (5), `CIPI_GUI_THROTTLE_LOGIN_IP` (30), `CIPI_GUI_THROTTLE_2FA` (5), `CIPI_GUI_THROTTLE_LOCKOUT` (300 s — how long a failure counts, and so the longest a lockout lasts), `CIPI_GUI_THROTTLE_INVITE` (20).

### Notes

- Run `php artisan migrate` after updating (`sudo cipi gui update` does it).
- The counters live in the application cache: with the `file`, `redis` or `database` driver they hold across requests, as on a panel installed by Cipi.
- A password in front of the whole panel (basic auth) is a matter of the web server's configuration, which Cipi writes: it is not part of the panel.
## [4.18.0] — 2026-12-04

**Laravel Go apps.** The create form makes one — compiled with `go build` at every deploy and switched blue/green, like a Laravel Rust app — and the Node tab of a server shows its Go and the Go each app runs on.

**An app can be served with a certificate of your own** — one bought from a certificate authority, issued by your company's, or made by hand — instead of the Let's Encrypt one the server issues and renews. It is installed, replaced and removed from **Domains & SSL**.

### Added

- **New app: Laravel Go**, next to Laravel Rust in the type picker. It takes what a Laravel Rust app takes — the repository (required), a database named like the app (or none) and its engine, the Node version, the frontend build and the health path, the queue worker and the scheduler (on unless turned off), Inertia server-side rendering — and a **main package**, for a repository whose program is not in its root (`./cmd/server`).
  - Where the database is not PostgreSQL the form says that the deploy adds its driver to the build: nothing to change in the repository.
  - Inertia SSR is not one app per server for Laravel Go: each app has an SSR server of its own, and the form says so.
- **Laravel Go everywhere an app has a type**: the list of apps and its Type filter, the app's page (runtime *Go · blue/green*), its own log first in Logs, its `.env`, its deploy options (releases kept, the two clocks, migrations), the commands worth running in it (a list of its own under Settings), and moving it to another server.
- **Server → Node: Go.** The server's stable Go — installed or not, older than Laravel Go asks for — and every Laravel Go app with what runs beside it and **the Go its binary was built with**: the server's, or *its own* when its `go.mod` asks for a newer one. *Update* and *Install Go* are jobs; *Clean build caches* removes one app's module cache and build cache. No card on a server that does not report it.
- **Domains & SSL: Certificate of your own**, in the SSL card, for whoever may edit the app.
  - **Install a certificate** opens three fields: the certificate in PEM with its chain after it (a `fullchain.pem`), its private key, and the chain when it is a file of its own.
  - Once installed, the card says what is served: the names the certificate is valid for, who issued it (and whether it is self-signed), **when it expires** — green, amber in the last 30 days, red once expired — and how long its chain is. What the server only warned about is under it: an alias the certificate does not cover, an expiry that is near, a certificate without its chain.
  - **Install the next one** puts a new certificate over the one installed, the same way. Nothing renews a certificate of your own, and the card says so.
  - **Remove** goes back to the Let's Encrypt certificate — which stays on the server and keeps renewing all along — or to `http://` for an app that has none.
  - **Replace with Let's Encrypt** takes the place of *Issue / renew certificate* while the app is served with its own: Let's Encrypt's is issued first, and yours is removed once it is. *Issue / renew* never replaces a certificate of your own by itself.
- **The private key is not kept by the panel.** It is the argument of the one request that installs the certificate — never a property of the page, so it is in nothing the browser holds between requests — and the field it was typed in is emptied when that request answers, whatever the answer. The server hands it to Cipi on standard input and keeps it nowhere else. A certificate the server refuses stays in the form with the server's reason; only the key is pasted again.
- What can be told from the text is said under its field before anything is sent: what is not a PEM certificate (with what to do with a `.p12`), a key pasted with the certificate, a key with a passphrase, a key in the chain. The server checks the rest — the key is the certificate's, the dates, the app's domain — and its refusal is shown in its words.

### Notes

- A server that does not know these routes shows the SSL card as it was, with one line under it that says what it needs. Nothing else on the page changes.
- The token of the server needs the `ssl-manage` ability it already needs for the Let's Encrypt certificate.
- The certificates of the panel's own address and of a server's API are commands of the server (`sudo cipi gui ssl`, `sudo cipi api ssl`): a page cannot replace the certificate it is served over.
- The demo API answers the three routes (and refuses the Let's Encrypt install over a certificate of your own unless asked), keeping no key.
- No migration, no new setting.
- `tests/Feature/LaravelGoTest.php`: the create form for a Laravel Go app — the payload, the main package and what is refused as one, what does not follow to another type, the driver note — and the Go card of a server: the Go each app runs on, the jobs, a server that does not report it. The type counts of the 4.15.0 and 4.17.0 tests have one more type.
- `dev/screenshots.mjs` takes `app-ssl-custom` and `app-ssl-custom-light`: the SSL card with a certificate installed on the demo.
- `tests/standalone.php` (604 checks): the checks of the text, the expiry in words, that the key is never a property of the page. `tests/Feature/Release4180Test.php`: the card for an app with and without a certificate of its own, an install, a refusal, text that never leaves the panel, Replace and Remove, a server that does not know the routes.

## [4.17.0] — 2026-12-02

**In the list of apps, the previews of a branch are under the app they are of.** A preview is an app on the server, and the list showed it as one more app, wherever its name put it. Now it is a row of its app — called by its branch, on a line that comes down from the app — and it is apps that the list counts.

**The sidebar has one entry for what the panel is connected to: Connections.** *Integrations* was a second entry right under it, and the two opened pages with the same section column. That column is how one goes from the servers to the providers and back: the sidebar no longer says it twice.

### Changed

- **Apps: a preview is a row of its app.**
  - Right under the app, in the order of their branches, joined to it by a line; there is no rule between an app and its previews, so they read as one block.
  - The row is called by **its branch** — the name of the preview is its tooltip, its address is under it as for any app — and shows what is its own: environment, runtime, database, last deploy, status, and the same actions (Deploy, Manage, the menu). Its type and its server are the app's and are not said again: the Type column says *Preview*.
  - **Apps are what is counted**: the line under the list (`4 of 4 apps on 2 servers · 2 previews of a branch`) and the counts of the Server and Type menus. A type shows the apps made as it, each with its previews.
  - **Search** finds a preview by its branch too. A preview that matches is shown under its app, even when the app itself does not match; an app that matches keeps its previews.
  - On a phone, a preview is a card under its app's, indented, on the same line.
  - A preview whose app is not in the list — the user may see the preview and not the app, or the server no longer has the app — stays a row of its own, with *Preview* next to its type, as before.
- **Sidebar: Connections alone.** The *Integrations* entry is gone from the Panel group. *Connections* opens the servers, as it did, and its section column has *Servers* and, under *Integrations*, every provider and each group — unchanged. The entry is the current one on the Integrations page too, and *Connections* above that page's title is a link back to the servers.

### Notes

- Nothing more is asked of a server: the list is grouped by `preview_of`, which the apps already carried. A server that does not report it has no previews to group.
- `/integrations` is where it was, and so are the links to it (Settings, an integration's page, the section column).
- No migration, no new setting.
- `Support\AppGroups` makes the groups without the framework: `tests/Unit/AppGroupsTest.php`, and `tests/standalone.php` (579 checks). `tests/Feature/Release4170Test.php`: the list with two previews of an app — the rows, the counts, a search, a type, a preview without its app — and the sidebar on the pages of Connections and Integrations. The 4.15.0 test of the sidebar follows.

## [4.16.0] — 2026-12-02

**Each type of app has what is its own**: its commands, its log, its `.env`, its deploy options. And the server gets **a domain of its own** — one wildcard record — under which Cipi answers every app's Git webhook, so the `cipi/agent` package is optional, and makes **previews of a branch**.

### Added

- **Commands: a list for each type of app.** The one-click commands above the input were one list for the whole panel — Composer and npm, whatever the app was. Now:
  - **WordPress**: WP-CLI — `wp core version`, `wp plugin list`, `wp theme list`, `wp cache flush`, `wp rewrite flush`, `wp cron event list`, `wp core verify-checksums`, `wp db check` — and Composer. The tab says where WP-CLI comes from (Server → Packages) and that its interactive commands are refused.
  - **Symfony**: the console — `php bin/console about`, `cache:clear`, `cache:warmup`, `doctrine:migrations:status`, `doctrine:migrations:migrate --no-interaction`, `messenger:stats`, `debug:router` — Composer and npm.
  - **Node**, **Laravel Rust** and **custom** apps: npm and node; npm for the frontend; git, Composer and php.
  - **Each list is edited on its own** by the panel's admins, from the tab of an app of that type. Laravel's is the list the panel always had: one that was edited is still there.
  - The tab says where a command runs — the release being served, or the folder of a custom app — and what the type's commands are.
- **Logs: the app's own log, whatever the app is.** The tabs are the logs the app has, its own first: **Symfony** (`var/log`), **WordPress** (its debug log), **Node** and **Rust** (what the process prints) next to Laravel — and no Laravel tab on an app that is not one. *All* reads the app's own log with the server's. The tabs have names for people (Workers, PHP-FPM), and a log that is not there yet says when it is written: Symfony when Monolog writes to a file, WordPress once `WP_DEBUG_LOG` names one — with the line to put in the `.env`.
- **Environment for WordPress, Symfony, Node and Laravel Rust apps.** The tab was Laravel's alone, though each of these has a `.env` of its own (`shared/.env`). The same editor — row by row, as text, pasted — and a line that says when a change applies: at once for WordPress, on the next deploy or `cache:clear` for Symfony, when the process starts for Node and Laravel Rust.
- **Deploy options for WordPress, Symfony and Laravel Rust apps**, in the Deploy pipeline card that Laravel and Node apps had: releases kept, the database snapshot and the two time limits for all; **migrations** on or off for Symfony (Doctrine) and Laravel Rust; the **asset build** for WordPress and Symfony. Only what the type's recipe takes is shown, and sent.
- **Server → Domain.** One wildcard DNS record that points at the server: `*.example.com`, or a level down, `*.cipi.example.com`. The section says what Cipi does with it:
  - **Deploy on push for every app, with nothing to install**: the Git webhook of each app is answered by Cipi at `https://webhooks.<domain>/<app>`. A Laravel app no longer needs the `cipi/agent` package to deploy on push; where the package is installed, its own webhook comes first.
  - **Previews** of a branch, below.
  - **A name for the API**: a server whose API is installed without a domain is offered `api.<domain>`.
  - Setting it is a job, followed live: the DNS is checked before anything changes, the certificate issued, the webhooks Cipi registered moved to the new address. *Skip the DNS check* is for a server behind a proxy; a missing certificate is said, with what to do. Removing it is refused while previews live under it. For who manages the server.
- **App → Previews.** A branch of the app's repository on an address of its own — `<app>-<branch>-<random>.<domain>` — with **its own database** (new and empty, a copy of the app's, or none) and HTTPS. It deploys at every push to the branch and **is removed when the branch is deleted from the repository**, or from the panel; *Keep* holds it past its branch.
  - Made like the app it comes from — type, PHP, build, the `.env` without what is the app's own. Its environment is `preview`: a `cipi-preview.yml` in the repository is read before `cipi.yml`.
  - For Laravel, WordPress, Symfony, Node and Laravel Rust apps. A preview is an app: it has its page, and says whose preview it is there and in the list of apps.
  - Creating one creates an app: for who manages the server. A server with no domain yet says where to set it.
- **Deploy → Git webhook, for every type of app.** The block had two buttons. Now it says who answers a push (the app's package, or Cipi — on the server's domain or the app's), the payload URL, and whether the Git provider has it; and it has:
  - **Deploy automatically on push**, on unless turned off. Off, a push is ignored and the app deploys when asked — from the panel, or the server.
  - **The secret**, shown when asked for and hidden again; **New secret** makes another one and registers it on the provider — or says that the provider still has the old one, and shows the new one to paste.
  - What is missing when a push cannot deploy yet (a certificate, the package).
- **A public repository that is not yours.** A checkbox under the repository in the create form and in an app's configuration: the repository is read over `https`, with no deploy key. Only its owner can add a webhook to it, so pushes cannot deploy the app — the form, the Deploy card and the webhook block all say so — and it deploys when you ask.

### Changed

- **The default commands are written for where they run.** A command runs in the release being served, which is an archive of the repository: `git status` found no repository there, and `du -sh current shared logs` named folders of the home above it. The defaults are now `ls -al` and `du -sh .` in their place. A list that was edited keeps what it has.
- **The Deploy card says whether pushes deploy**: automatically, not while automatic deploys are off, never for a public repository that is not yours.

### Notes

- **What needs an up-to-date Cipi says so where it is**: the Domain section, Previews, the webhook block (which keeps *Recreate* and *Rotate secret* meanwhile), and the logs and `.env` of the other types, which the server refuses until then. Nothing else changes on a server that is not updated.
- **Abilities**: the webhook block needs *Edit* on the app; previews and the server's domain need *Manage* on the server. The panel's token needs no new ability.
- No migration. Each new list of commands is a setting of its own (`run_wordpress_presets`, `run_symfony_presets`, …), made when the list is first edited.
- `tests/standalone.php`: 565 checks. `tests/Feature/Release4160Test.php`: the new sections rendered with what a server answers — the Environment, Commands and Deploy tabs of a WordPress and a Symfony app, the webhook card, Previews, Server → Domain, the log tabs.
- The demo API (`dev/demo`) answers the new routes: the server's domain, an app's webhook, previews.

## [4.15.0] — 2026-12-02

**The filters of a list are menus.** Apps had a row of pills per filter — *All, server 1, server 2, server 3* and *All, Laravel, Node, Custom* — that grew with the servers and put WordPress and Symfony under *Custom*. **Server** and **Type** are two menus now: any number of servers, with a field to find one, and every type on its own.

**Integrations has a page of its own, under Connections** in the sidebar — it was a card at the bottom of Settings — and the two share a section column, as a server and an app have one.

**A table fits the room it has.** It gives up columns as the window narrows and is a list of blocks on a phone, where it was cut at the edge of the page.

### Added

- **Integrations** (admins): `/integrations`, in the sidebar right under Connections. Every provider the panel can drive, in the six groups they had in Settings — clouds and servers, domains and DNS, object storage, email, monitoring and errors, security — whole, or one group at a time (`?category=dns`). Accounts are added, checked, edited and removed there, as before; an integration with an account still gets its entry in the sidebar, under Infrastructure.
- **A section column for Connections and Integrations**: *Servers* (with how many) on one side, *All integrations* and each group (with how many are connected) on the other. One click from the servers to the providers and back; on a narrow window it is the *Section* drawer, like everywhere else.
- **`<x-cipi::filter-menu>`**: a button that says what a list is narrowed to, and the choices under it, each with its count. With more than eight choices it has a field that finds one by its name — or, for a server, its host. Arrow keys move through it, Enter picks, Esc closes.

### Changed

- **Apps → Type has six entries, each its own**: Laravel, Laravel Rust, Symfony, WordPress, Node, Custom PHP. A type with no app is listed, dimmed, with its zero. `?type=` takes the six (`laravel-rust`, `symfony`, `wordpress` are new). **`?type=custom` is now the custom PHP apps alone** — it included WordPress and Symfony — and **`?type=node` no longer includes Laravel Rust**: a link kept from before shows fewer apps. What an app can do is decided as it was (a WordPress is still a custom app to the server, a Laravel Rust app a Node server); only what is shown and filtered changed.
- **Apps and Databases → Server is a menu**, with each server's host, its dot and how many apps or databases it has. **Databases → Engine** too.
- **An integration's page** (Cloudflare, AWS, Resend…) has its lists in a section column — *Zones, Workers, Pages, R2 buckets, Tunnels* — where it had one or two rows of tabs, with *Integrations* as the way back. Its accounts are a menu instead of a row of pills. *Accounts* opens the Integrations page on the provider's group.
- **Settings** no longer lists the integrations: admins have a link to their page next to the one to Team.
- **A table shows the columns it has room for** — its own room, not the screen's: the same table is narrower next to a section column than on a page without one. It is measured in the browser. With room for everything it keeps everything; without, it gives up its columns one set at a time, in an order each table has — in Apps *Database* and *Branch* first, then *Runtime* and *Last deploy*, then *Server* and *Type*, which move under the app's name — and gets them back as soon as they fit. So a server with a long name, or a branch named after a ticket, costs a column instead of the page; and a table of few, narrow columns keeps them where a wide one could not. One with nothing left to give up scrolls inside its card, as every table did.
- **Under 34rem of room a table is a list of blocks** — the name, then each value with its label, then the actions — in Databases, Connections, Team, the integrations and their accounts, the firewall, notifications, and most tables of a server's and an app's tabs. Apps keeps its cards on a phone. The backup matrix of a server still scrolls: it is a grid.
- **App → Deploy**: where the audit has no room for *Origin* and *By* — next to the Deploy card it rarely has — they are under the event (*panel · alice*) instead of off the edge of a table to scroll sideways.
- Long server names in a row are cut, whole in their title.
- **A menu stays on the screen**: the actions of a last row open upward, a menu near a side is moved in, and one taller than the room it has scrolls. On a phone the choices of a filter are as wide as the bar the filters are in.
- **The sidebar is a drawer under 1024px** (it was 768px): a tablet held upright has the whole screen for the page, where a 250px sidebar left it the width of a large phone and every grid of the panel was laid out for more.
- **Dashboard**: a server card has its four figures in a row where the card itself is wide enough, in two rows where two cards sit side by side.

### Fixed

- **The report**: Apps at about 1050px with several servers — the table ran off the page, *Manage* cut at the edge. The same on Databases, Connections, a server's Zero Trust tab and an app's Cache and Deploy tabs; on a phone, on a server's Backups, Services and Monitor tabs and an app's Cache and Deploy tabs.
- **App → Deploy**: the steps of the pipeline overlapped at widths between a phone and a desktop.
- **A long command or path inside a sentence** (`<code>`) pushed its card wider than a phone.
- **Server → Sync**: the button that starts from another server widened the page when that server had a long name.

### Notes

- No migration, no new setting. The accounts of the integrations are the same rows; `/infrastructure/<provider>` is unchanged.
- Before a table is measured — the first instant of a page — its width decides (70, 58 and 46rem of room), which needs container queries (every browser since 2023); the measuring does not, so a table fits either way.
- Checked on the demo at 390, 768, 1024, 1280 and 1440px — every page and tab, 390 and 1280 in the light theme too — and with twelve servers, one of them with a long name: no page wider than the screen, no table that has to scroll. `tests/Feature/Release4150Test.php` and `tests/standalone.php` hold the rest — among it, that every table of the panel fits, stacks, or says it scrolls on purpose.

## [4.14.3] — 2026-12-02

**A Laravel Rust app on MariaDB needs nothing changed in its repository**, and the create form says so. Cipi now gives the build the database driver it lacks; the form warned of a first deploy that stops.

### Changed

- **The note on the database driver in the create form of a Laravel Rust app.** The driver is compiled into the app, and Laravel's skeleton builds PostgreSQL's alone. On another engine the form said to add `database-mysql` to `Cargo.toml` *before the first deploy, which stops without it* — a commit to a repository that is often Laravel's own. With a Cipi that adds the driver to the build (`cargo build --features laravel-rust/database-mysql`), the note says that: the deploy adds it, nothing to change in the repository, and `Cargo.toml` is where it goes to be in one's own builds too. A note, no longer a warning; the way round through PostgreSQL is gone from it.
- **A deploy that stops for want of a driver says so as its error**, with hints of its own, where it had `Deploy failed (exit 255)` — or the line of the fix below — and the five hints about keys and repositories: *This build has no driver for the app's database: MariaDB needs the database-mysql feature of laravel-rust* — then the update that makes Cipi add it, and the ways out where it cannot be added. The same hints for a build that went through without the driver and failed at its first query (`uses an unsupported or disabled driver`).

### Fixed

- **The error of a failed deploy was `Stopped unexpectedly at deploy.sh:502 in _deploy_run() …`** on a Cipi that printed that line above every `Deploy failed` (fixed there). The panel takes the first `[ERROR]` of the output as the error of the job: that line, when it is followed by another, is passed over. A stop reported from anywhere else, or with nothing after it, is still the error.

### Notes

- **What the note says is what an up-to-date Cipi does.** On a server that has not been updated the deploy still stops at `rust:driver` — and its error and hints, above, name the update.
- No migration, no new setting. `tests/standalone.php` and the unit test of the parser run both over the output of the report, word for word.

## [4.14.2] — 2026-12-02

**Copy and MD in the output of a finished job work again.** After a job had been followed live — an app being created, a deploy — the two buttons of its summary did nothing.

**A new app deploys a branch its repository has.** The create form filled in `main` and sent it, whatever the repository called its branches.

### Changed

- **The branch of a new app is the repository's, unless one is typed.** An app made for a repository whose default branch is not `main` — Laravel's own Rust skeleton has `0.x` alone — failed its first deploy at `fatal: not a valid object name: main`, and its domain answered 502 for want of a release. The field is empty now and says what empty means: nothing is sent, and the server takes `main` when the repository has it, otherwise the repository's default branch (Cipi 5.23.2; a server before it takes `main`, as it did when the form sent it). A branch that is typed is the branch.
- **A failed deploy says which of two things it was**, where it had the same five hints for everything: a branch the repository does not have — with where to change it — and a deploy key the Git host refused — the key to add, and the `https://` address of a public repository.

### Fixed

- **The report**: *Copy* and *MD* in the terminal titled `cipi · app-create`, once the app was created. The console said `Alpine Expression Error: raw is not defined`. The text to copy was Alpine state of the terminal (`x-data="{ md: …, raw: … }"`), and the overlay draws three things in the same place, one after the other: the wait, the output as it comes — inside a wrapper — and the output of the finished job, without one. Livewire patched the wrapper into the final terminal and the live terminal into its header, and the buttons were left asking a state that was no longer above them. On Livewire 3 and 4 alike; a job with no live output (an older API, or one that ends at once) was not affected, which is why it did not show everywhere.
  - **What the buttons copy is an attribute of the terminal** (`data-copy`), read when a button is pressed: it is the server's last word after every update, whatever was patched into what. Each button keeps its own *Copied*.
  - **The four things the overlay can show have a key each** (`wire:key`): one is drawn new, never patched into the next.
- **A terminal that is drawn again copied its first text** on Livewire 3, which reads an `x-data` once: the output of a running job (the first lines, however many had come since), a log after paging or after choosing another one (the page or the log read first), the last lines of a running deploy. The same fix: every terminal of the panel is that one partial.
- **The clock of a finished job kept counting** on Livewire 3 — its end was Alpine state too. It reads when the job started and ended from the page at every tick, stops with the job, and its timer goes when the overlay is closed while the job runs.
- **MD on an output that has ` ``` ` in it** closed the block at that line: the fence is now longer than any run of backticks in the text.

### Notes

- **Looked at and left as they are**, each tested through Livewire's own update:
  - the other buttons that copy (*Copy* next to a credential, an IP, a command) carry their text in the button itself and follow every update;
  - a `wire:click` that changes on a row drawn again without a key is read again: *Remove* removes the row it is on;
  - an input whose `wire:model` changes in place is not let go by the property it was bound to first — what is typed goes to both — unless the input has a key or an id. Every input of the panel bound to a name built in the view has one, on itself or on its row (20 of them);
  - six `x-data` still take a value from the server, each for a reason: a default the visitor then owns, a row with a key, two routes.
  `tests/standalone.php` holds the two lists: a new entry has to be looked at before it passes.
- **How it was tested**: the markup of the overlay and of the log viewer through Livewire's own update, in a headless Chrome with the published `livewire.js` of 3.8.12 and of 4.4.10 and a stand-in for the server — the wait, live output for one and for many polls, the final output with and without credentials, a finished job opened directly, one finished job after another, an output with a fence; a log paged, another log, none, one again. The overlay before: 12 wrong steps on Livewire 3, 5 on Livewire 4. After: none, with the keys and without them. That harness is not in the repository (it needs a browser and Livewire's bundle); what is, is `tests/Feature/AppPageExtrasTest.php` (the attribute after each poll and at the end, the keys, the clock) and `tests/standalone.php`.
- `tests/Feature/CreateAppTest.php`: an empty branch is not sent, for every type that has a repository; a typed one is.
- Not looked at in a real panel on a real server.

## [4.14.1] — 2026-12-02

**A new Laravel Rust app starts from PostgreSQL where the server has it.** The driver of an app's database is compiled into its binary — a Cargo feature of `laravel-rust` — and the skeleton Laravel publishes builds PostgreSQL's alone. The form sent the server's default engine, MariaDB on most servers: the first deploy of that skeleton compiled for minutes and then could not open its database.

### Changed

- **Laravel Rust, the database engine**: on a server with PostgreSQL the form starts from it when the type is chosen; the server's default is still one click away, and a choice made is kept. Moving to another type goes back to the server's default. The other types start where they did.
- **An engine that is not PostgreSQL is said in the form**, not by the first deploy: the feature to add to `laravel-rust` in `Cargo.toml` (`database-mysql`), and the other way — PostgreSQL, chosen below or installed first. The note follows the engine chosen and goes away with *No database*.

### Notes

- With a current Cipi the first deploy of such an app stops before anything is built and says the same; this is the form saying it earlier.
- `tests/Feature/CreateAppTest.php`: PostgreSQL as the start where the server has it and the request that follows, the engine going back to the default with the type, the note on a server without PostgreSQL.

## [4.14.0] — 2026-12-01

**WordPress, Symfony and Laravel Rust in the create form.** Three more app types next to Laravel, Node and Custom PHP — the ones a server with the matching Cipi and cipi/api creates with `framework`. On an older server the create job is refused with the server's own words.

**A server's and an app's sections in a column, not a row that scrolls sideways.**

### Added

- **WordPress** — from Git, with zero-downtime releases. The form asks what the type takes: the repository (required), the PHP version, *Bedrock* (a roots.io project, served from `web/`), an optional build command for the theme's assets, and the database: one named like the app is made with it, another name can be given, or *No database*. No engine to choose: WordPress runs on MySQL/MariaDB. A note says where plugins and themes come from — the repository — and why.
- **Symfony** — from Git, with zero-downtime releases: the repository, the PHP version, the document root when it is not `public`, an optional build command (Encore, Vite), and its database — named like the app unless a name is given or *No database* is ticked, on the engine chosen where the server has two. Two switches, off unless ticked: a *Messenger worker* (`messenger:consume async`) and the *Scheduler* (a worker on `scheduler_default`) made with the app.
- **Laravel Rust** — marked beta: the repository, the Node version and the command of the frontend build, the health path (`/up` unless said), the database (named like the app unless *No database*, on the engine chosen), and two switches, on by default: the queue worker and the scheduler. Only what is turned off is sent. A third switch, off unless ticked: *Inertia server-side rendering*, with its note that one app per server can have it.
- **A repository is required** for the three, as for a Laravel app, and the form says so under the field and in its error: a site uploaded over SFTP, with no repository, is a Custom PHP app — whose hint no longer names WordPress as its example.
- **The lists and the app page name the type**: *WordPress*, *Symfony*, *Laravel Rust* in place of *Custom PHP* and *Node SSR*, from the `framework` the server reports. The filters are unchanged — a WordPress or a Symfony app is under *Custom* and a Laravel Rust app under *Node*, as the server itself has them — and so is everything that asks whether an app is a Node or a custom one (`appKind()`): the tabs of each app are the ones it had.
- **Rust toolchain**, on the Node tab of a server: the server's stable Rust and cargo, the toolchains a repository pins with `rust-toolchain.toml`, and each Laravel Rust app with its toolchain and what runs beside it (queue worker, scheduler, Inertia SSR, Reverb). With Manage access: *Install Rust*, *Update*, *Remove unused* toolchains and *Clean build cache* for an app — each a job. Nothing in the panel removes Rust. The card is there once the server reports it.
- **Names under another app's wildcard**, on the Firewall tab: the names the server holds until they have HTTPS of their own — `crm.example.com` under another app's `*.example.com` — with the wildcard, the two apps, where each is refused and a link to the app whose certificate ends it. *None held* is the normal state. *Check again* (Manage access) has the server write its guard again after a vhost was changed by hand.
- **Transfer** moves WordPress, Symfony and Laravel Rust apps: a Laravel Rust app is no longer greyed out with the Node apps (the server creates it again on the target, then puts its data over it). A plain Node app is still not moved.

### Changed

- **Server and app pages: the sections are a column next to the content, grouped.** The row of tabs went past the edge of the page on a server (19 sections) and had to be scrolled sideways to find one. The sections are now a column that stays in view while the page scrolls, with a way back at the top (*Dashboard* for a server, the server's *Apps* for an app). The current section is scrolled into view when the page opens on it.
  - **Server:** *General* (Overview, Metrics, Health, Monitor), *Stack* (PHP, Node, Databases, Services, Search, Packages), *Security* (SSH, Firewall, Zero Trust, API access), *Operations* (Backups, Transfer, Updates, Notifications, Disk).
  - **App:** *General* (Overview, Metrics, Logs), *Web* (Domains & SSL, Routing, Cache, Octane, Access), *Deploy* (Deploy, cipi.yml, Environment, Composer auth), *Tools* (Artisan, Commands). The counts next to Domains & SSL and Routing stay.
  - A section in no group is listed under *More*, so none is left out of the menu.
- **Next to that column the sidebar is a rail of icons, and it opens when pointed at.** Pointed at, or reached with the keyboard, it opens over the column — the whole sidebar, with its names, its headings and *Docs ↗* — and closes when left. Nothing moves when it opens: the icons stay where they are and the names come in beside them; a server's dot sits on its icon. The rail scrolls like the sidebar it is, open or not, so every server and connector of a long list is within reach. On every other page — and on a server or app page while there is no column (no server, an app still loading or not available) — the sidebar is as before.
- **Where nothing hovers** (a tablet) there is no rail: the sidebar stays whole, and the column shows from 1280px, where both have room.
- **Where the column has no room** — below 1024px, and below 1280px where nothing hovers — a *Section* button opens the same list in a drawer from the left, like the main menu on phones.
- `Support\Sections::group()`: the tabs under their headings. `ServerManage::TAB_GROUPS`, `AppDetail::TAB_GROUPS`. `partials/section-nav` (the list), `partials/section-nav-drawer` (the button and its drawer), `<x-cipi::drawer>` — the drawer the main menu on phones uses too. Icon `chevron-left`.
- Screenshots of the server and app pages retaken (`job-deploy` and `app-env` not: their step in `dev/screenshots.mjs` reaches the wrong Livewire component, as on 4.13.1), and `server-sidebar-open` (new): the rail pointed at. `dev/screenshots.mjs` starts Chrome with a mouse: a headless Chrome on a machine without one — a GitHub runner — answers that nothing hovers, and its shots were a tablet's. That one shot is of the window as it is (`beyond: false`): a capture beyond the window lays the page out again and can lose what the pointer is over.
- `tests/Feature/SectionNavTest.php` (new): the grouping, every tab of a server and of an app in a group, the column and the drawer on both pages, no column without a server. `tests/standalone.php`: the same in the code and the views.

### Notes

- The app page of a WordPress or a Symfony app is still a custom app's: deploys, rollback, the `.env`, SSL, aliases, logs and backups work; texts that describe a custom app's in-place deploy are not rewritten for releases yet. A Laravel Rust app has the Node tab (slots, restart, logs); its worker and scheduler switches after creation are in the API (`PUT /api/apps/{name}`), not in the page yet.
- `tests/Feature/CreateAppTest.php`: twelve new tests — each type's payload, the repository required, Bedrock, the database three ways, Symfony's workers, Inertia SSR, what is forgotten when the type changes. `tests/Feature/RustAndWildcardsTest.php` (new): the two cards, their jobs, what a viewer can do, a server that does not report them. `tests/standalone.php`: the same read from the code and the views.

## [4.13.1] — 2026-11-29

**An app's logs: an empty file is shown, and no log yet is not a server to update.**

### Fixed

- **An empty log was dropped.** The log viewer left out every file with no lines on the page: an app whose `laravel.log` is empty since its last rotation got *Laravel logs were not returned by the server API. On the server run: sudo cipi self-update && sudo cipi api update…* — the server had sent the file. A file with no lines is now shown with its path: *empty* and *Empty — nothing has been written to it since it was created or last rotated.* A page older than a file shows the file and *No older lines in this file.*
- **No log of a kind yet** — the PHP-FPM log of an app that never had a PHP error, the Laravel log before its first entry — no longer tells to update the server. The hint says when that log appears: PHP writes `php-fpm-error.log` at the first error a request raises (a Laravel app logs its own errors under *Laravel*), Laravel writes `storage/logs/laravel.log` at its first entry. When the server did not answer, its own warning is shown, as before, and no hint over it.
- With cipi/api 1.51.1 the server no longer sends that warning when it answered with no file; Cipi 5.22.1 creates the PHP-FPM error log of every PHP app, empty, so the filter shows the file.
- `tests/Feature/LogViewerEmptyTest.php` (new): an empty `laravel.log`, no PHP-FPM log, no Laravel log, a server that did not answer, a page older than the file. `tests/standalone.php`: the same in the code and the views.

## [4.13.0] — 2026-11-29

**HTTP/2 and HTTP/3, from the Firewall tab.** Each is one setting for the whole server, off until someone turns it on. For Cipi 5.22.0 and cipi/api 1.51; on a server without them the card says to update Cipi.

### Added

- **Server → Firewall → HTTP/2 and HTTP/3.** Two rows, each with *Turn on* and *Turn off* (asked first):
  - **HTTP/2** — every HTTPS site of the server: the apps, the panel and its API.
  - **HTTP/3** — every app with a certificate, over QUIC on 443/udp: how many of the apps on HTTPS answer it, the ones left out (a vhost not written the way Cipi writes it), and its port. The port is *open in this firewall*; *closed with 80/443* by the Zero Trust lock that holds them, named (Cloudflare, Tailscale, NetBird) — it opens with them at the unlock; *not filtered* when no firewall is active on the server; or *closed*, in red, with **Check it again**, which has the server go over the vhosts and the port once more. While HTTP/2 is off the row says what a visitor without UDP gets.
  - **Not offered** where the server would refuse: an nginx that lacks the latest security fixes or is the build of Ubuntu's archive (the card says so, with `sudo cipi nginx upgrade`), an nginx that cannot do it (the server's own reason), QUIC already set up by hand (the files named). HTTP/2 turned on in configuration Cipi did not write is named too.
  - **nginx's nightly update off** while one of the two is on: the card says so, with `sudo cipi autoupdate on nginx` — its next security fixes would wait for someone to install them.
  - The server's refusal — nginx refusing the configuration, 443/udp held by another program — is shown as it said it; nothing changed on the server.
- **The rules list**: 443/udp reads **HTTP/3** — the feature that owns it — and not *Kept open*; it closes when HTTP/3 is turned off.
- `CipiApiClient::firewallProtocol()` (`PUT|DELETE /api/firewall/http2`, `/api/firewall/http3`). `Support\Firewall::protocols()`: the card's state from `protocols` of `GET /api/firewall` — what may be turned on, who holds the port. `Firewall::setProtocol()` takes one of the two and nothing else, on only when the server says it may be, off only when it is on, with Manage on the server.
- Demo API: `protocols`, on and off, 443/udp as HTTP/3's own rule, closed by a lock of the demo's Zero Trust. Screenshots: `firewall-protocols`, `firewall-protocols-light` (the card, both on).

## [4.12.0] — 2026-11-29

**The Cache tab of an app.** The page cache can keep its pages in memory, and next to it each app gets the cache that fits it: a **WordPress** its object cache on a Valkey of its own, a **Laravel** app its Valkey — shared or its own, turned on from its own page. For Cipi 5.20.0 and cipi/api 1.50; on a server without them, the tab is the page cache as before.

### Added

- **Page cache → Keep the pages: on disk or in memory.** In memory is a tmpfs of the app's own on the same folder: the card says the RAM it takes (its size and a quarter more), the server's RAM, what every cache in memory may take together (a quarter) and what the other caches take — and says before saving when it would be more than that. A server that refuses (its own count of the RAM) is shown in the card, nothing changed. Memory asked and not mounted is said, with the command to look at it. The *storage* field is sent only to a server whose page cache says where it keeps its pages.
- **Object cache · WordPress** (custom apps): on with a memory of its own (32 MB to 1 GB, or any size the server takes), off, *Empty it now*; the keys, the memory used and the share of reads found. Where WordPress is: *One step in WordPress* (install Redis Object Cache, *Settings → Redis → Enable Object Cache*) until the drop-in is there, then *On — WordPress uses it*; another plugin's drop-in, Cipi's lines gone from wp-config.php, a Valkey that is not running, a `WP_REDIS_` constant of the site's own — each said, with what to do. Off while the drop-in is still in wp-content: *Remove Cipi's line* once it is gone. On, off and the memory need Edit on the app; emptying it, Deploy or Edit — like the page cache. No password goes through the panel.
- **Valkey** (Laravel apps), on the app's page: own, shared, elsewhere or not used; *Give it a Valkey of its own* (asked first: maintenance mode for the seconds its keys take to copy, workers restarted — a job), *Restart*, *Share again*. For whoever manages the server, as on Server → Services.
- `CipiApiClient`: `objectCache()`, `setObjectCache()`, `flushObjectCache()`. `Support\ObjectCache` (the memory as the server takes it, the state of the card); `PageCache::tmpfsMb()`, `STORAGES`. Demo API: storage on the page cache, the object cache of the WordPress of the demo (`blog`, on and in use). Screenshots: `app-object-cache`, `app-page-cache-memory`, `app-valkey` (one card each).

### Changed

- The app tab **Page cache** is **Cache**. *What is never cached* says the links of a campaign are one page; *When the content changes* says a clear is immediate.

## [4.11.1] — 2026-11-28

**Environment → Edit as text is the file itself.** The text was the list of values written back as `KEY=value` lines: comments, blank lines and the spaces of the file were not there, a value that already had quotes got new ones around them, and blanks after a value ended up inside quotes. Now the text is the `.env` as the server has it, and **Save .env** writes exactly what is typed — nothing quoted, trimmed or moved. For Cipi 5.19.2 and cipi/api 1.49.1; on a server without them, *Edit as text* is the list as text, as before.

### Changed

- **Environment → Edit as text** reads the file (`GET /api/apps/{name}/env/raw`) into a textarea that keeps its columns (no wrapping), and saves it with its own **Save .env** (`PUT …/env/raw`): what is sent is the text as typed. Nothing to save when the text did not change; an empty text is refused. The list, its Save and Discard are hidden while the file is open, and the file is not opened over unsaved changes in the list.
- **Every `cipi` command the panel shows is `sudo cipi …`**, as the `cipi` user types it: the token card of Connections (its copy button and its terminal, now `cipi@your-server`), the hints of every tab, the messages that ask for an update (`sudo cipi self-update && sudo cipi api update`).

### Added

- `CipiApiClient`: `showEnvRaw()`, `updateEnvRaw()`. Demo API: `GET|PUT /apps/{name}/env/raw`, the text kept as written.

## [4.11.0] — 2026-11-28

**Backups set up and managed from the panel — on the server first, then S3 buckets and SFTP servers on a par.** A server without backups is set up from the Backups tab: a nightly profile takes every app and database and keeps them on the server. Then S3 buckets are added, changed, tested and removed exactly like SFTP servers — choosing, as each one is added, which profiles send their runs there too. The encryption key is shown and rotated; the retention previewed and applied. A secret key is sent to the server once, on the CLI's standard input, and never kept by the panel. **Signed releases** are said to be not available yet. For Cipi 5.19.0/5.19.1 and cipi/api 1.49.

### Added

- **Backups → Set up backups**: a server where backups are not set up offers one button — the local folder and the nightly profile, on the server (`cipi backup configure`). Before, the card said to run it on the server. While backups are only on the server, the tab says so: a copy there is lost with it.
- **Backups → Add an S3 bucket**, on a par with *Add an SFTP server*: a provider (AWS, Hetzner Object Storage, Cloudflare R2, DigitalOcean Spaces, Backblaze B2, Scaleway, any S3-compatible service) fills in the endpoint and the region and says what to change; then the name (`s3` first, as `sftp` for an SFTP server), the bucket and the keys. The server reaches the bucket with the keys **before it saves anything** — a wrong key changes nothing, and the panel says why. The secret is a password field, sent once and cleared from the form after every save and every refusal. Each S3 destination has *Test*, *Edit* — an empty key or secret keeps the one the server has — and, when no profile uses it, *Remove*, like the SFTP ones; there is no "default bucket" any more.
- **Send these profiles there too**: adding an S3 bucket or an SFTP server lists the profiles, the ones that keep their runs on the server only ticked (Cipi 5.19.1+).
- **Backups → Encryption key**: *Show the key* (asked first: the server logs it and notifies its owner), *Hide*, *Rotate* (asked first: the archives already made keep needing the old key, which stays on the server).
- **Backups → Stored runs**: *Preview the retention* (what it would delete) and *Apply the retention* (asked first), as a job.
- `CipiApiClient`: `createS3Destination()`, `updateS3Destination()` (`profiles` on both create calls), `configureBackups()`, `backupKey()`, `rotateBackupKey()`, `pruneBackups()`. `Support\BackupS3` — the providers and the fields checked as the server checks them, without the framework (`tests/standalone.php`).
- Demo API: the setup (the staging server has no backups yet), S3 buckets and SFTP servers on a par with `profiles`, the key, the retention as a job.

### Changed

- **Server → Updates → Install only signed releases** cannot be ticked while no release is signed — *not available yet*, with the delay as the safeguard to use meanwhile — and a save that asks for it is refused before it is sent.
- A new profile's *Where* starts with this server and every destination (it was the default bucket, or this server).
- A profile's *Where* names an SFTP destination as `sftp://host` (it read `s3://`).

## [4.10.0] — 2026-11-27

The mesh network of Zero Trust — Tailscale or NetBird — **managed from the Zero Trust tab**: join a network, close SSH and 80/443 to the world, Tailscale SSH, leave. **Apps moved from one server to another from the panel** (Server → Transfer). The time a deploy step may take, a database with a custom or Node app, and a Firewall that says who holds a lock. For Cipi 5.18.0 and cipi/api 1.48. New token abilities: `zt-manage`, `sync-manage`, `updates-view`, `updates-manage`.

### Added

- **Backups → Add an SFTP server**: a destination reached over SSH — a VPS with a backup user, a **Hetzner Storage Box** (a button fills port 23 and its address). Name, host, port, user, folder; Cipi makes a key for it on the server and the panel shows the public half with how to install it: `ssh-copy-id -p 23 -s …` for a Storage Box, the `authorized_keys` line for a server of yours. Nothing secret passes through the panel. Each SFTP destination has *Key*, *Test*, *Edit* (and *Save with a new key*) and, when no profile uses it, *Remove*; profiles choose it in *Where* like any other destination.
- **Server → Updates**: how the server updates Cipi — *Install only signed releases* and *Wait before installing a new release* (6 hours to a week; 12 hours recommended). Both off unless turned on. The first trust shows the keys shipped with the release and takes the fingerprint you compared with the one on cipi.sh. The card beside says what is trusted, what is waiting and why the last update was held. The panel never starts an update.
- Token abilities: `updates-view`, `updates-manage` in the token command.

- **Page cache → Purge some pages** — the pages typed, one per line, and nothing else: `/blog/hello-world/` (every domain of the app, http and https, its `?utm_…` variants), `/category/news/*` (every page under it), a URL of the app. Checked as the server checks them before anything is sent; up to 500. With the cache on, for whoever may empty it (Deploy or Edit).
- **Page cache → WordPress and PHP**: the **Cipi Cache** plugin ([cipi-sh/cache-wp](https://github.com/cipi-sh/cache-wp)) — what it purges and the `wp plugin install` line for this app — in place of the five-line snippet; the **cipi/cache** package ([cipi-sh/cache-php](https://github.com/cipi-sh/cache-php)) for Laravel and any PHP app; and the command for some pages next to the one for all.
- `CipiApiClient::purgePageCache()`; demo API `POST /apps/{name}/cache/purge`.

- **Server → Zero Trust → Mesh network**: the private side of Zero Trust, under Cloudflare's card. Cloudflare Tunnel publishes the sites; a mesh is how the people who run the server reach it — SSH, the panel, the API — on an address only the devices of the network can route to.
  - **Join a network** (Manage access): **Tailscale** or **NetBird**, the auth key or setup key — typed as a secret, sent to the server once and cleared from the form whatever the answer — and, under *More options*, the machine's name on the network, **tags** (Tailscale: a tagged machine has a key that never expires), the **coordination server** when it is not the vendor's (a Headscale, a self-hosted NetBird), **direct connections**, the network's DNS and routes, **Tailscale SSH**. The form says where each key is made. The server installs the client and signs in; the page waits and says so. Joining closes nothing.
  - **What it is now**: which network, **connected or not** with the client's own word for it, the server's **address and name** on the network, peers online, the **node key's expiry** (Tailscale: *does not expire*, or the day and the days left — amber, then red once expired), how to SSH in over it, the **last SSH login the server saw come over the mesh**, the two locks, the server's warnings, and **how this panel reaches the server** — over the mesh, through the Cloudflare tunnel, on the public address, or from the server itself.
  - **Close the server to the world**: **SSH**, and **HTTP 80/443**, each with its own button and each reopened the same way. Every change asks first, in words: what stops answering, and for whom.
  - **Tailscale SSH** on and off (Tailscale only).
  - **Leave the network**: what its locks closed is reopened first.
  - **A button the server would refuse is greyed out, with the server's reason beside it**: nobody has signed in over the mesh yet (do it once: `ssh cipi@<address>`), the node key can expire, UFW is off, an app renews its certificate over HTTP-01, the panel reaches the server on the public address the lock would close, the panel comes over the very network it would leave. The server decides — the page only shows it before the click — and an action sent anyway gets the same refusal back.
  - **A panel on the server it manages** (`cipi gui`): the page sends the browser's address along, and the server refuses to close 80/443 while you are looking at the panel on its public address — the page would close itself. Open the panel over the mesh, or through the tunnel, and the button is there.
  - Without Manage access: the status, and neither form nor buttons. A server that says nothing of a mesh says it needs an update.
- **Firewall: a Zero Trust lock is named by who holds it.** "80/443 to Cloudflare", "SSH to the Tailscale network", or both — each with its own unlock command, and for the mesh network's locks **a link to the Zero Trust tab**, where they are reopened. The notice used to say Cloudflare whatever held the port.
- **Connections**: `zt-manage` in the token command.
- `CipiApiClient`: `ztMeshJoin()`, `ztMeshLeave()`, `ztMeshLock()`, `ztMeshUnlock()`, `ztMeshSsh()`; `ztStatus()` takes the browser's address. `Livewire\Concerns\ManagesMesh`. `Support\Mesh` (the join form's rules, what each button may do, the panel's route in words), `Support\Firewall::mesh()` and `Support\Firewall::zeroTrustLocks()` — all without the framework (`tests/standalone.php`).
- Demo API: the mesh routes. The first server is on a tailnet next to its tunnel, with SSH closed to the world; the second has neither and offers the join form; the third is an older server.
- **Create app → Custom PHP**: under the repository field, what an app without one starts with — files over SFTP, and a *Coming soon* page at the domain until its own `index.php` or `index.html` is in the document root (Cipi 5.18.0).
- **The open tab is in view.** The server page's tab strip scrolls sideways: a page opened on one of the last tabs (Zero Trust, API access) now shows which tab it is on.
- **Screenshots without a Mac**: the `screenshots` workflow sets the demo up on a GitHub runner, runs `dev/screenshots.mjs` with the runner's Chrome and commits the changed files to `docs/screenshots` — from the Actions page, or by a push whose message has `[screenshots]` (`[screenshots mesh-join mesh-joined]` for some). `dev/screenshots.mjs` finds Chrome on Linux, takes `CIPI_SHOTS_CHROME_FLAGS`, and can shoot one card (`mesh-join`, `mesh-joined`); new shots: `server-zero-trust`, `server-firewall`. The demo's firewall follows the Zero Trust locks.

- **Create app → Custom PHP / Node: a database with the app.** *New database (optional)*: a name, and the app is created with a database of that name — a user of the same name, a generated password shown once in the result of the job — linked to it, so it shows as the app's in Databases. With more than one engine on the server, which one. A Laravel app is created with its own, as before, and is not offered the field.
- **App → Deploy → Deploy pipeline: how long a deploy step may run.** Two numbers, in seconds, with the minutes beside them: the **asset build** (60 to 3600; 1800 unless changed) and **every other step** — the clone, Composer, the migrations (60 to 1800; 300 unless changed). They are what `cipi app deploy-config --build-timeout / --step-timeout` and `deploy.build_timeout` / `deploy.step_timeout` in `cipi.yml` set. Shown, and sent back, only to a server that reports them.
- **A Node app has a Deploy pipeline card**: the releases kept, the database snapshot before a deploy, and the two numbers — here the first is for installing the packages and for the build, each. Its build command stays on the Node tab.
- **Server → Transfer: the apps of a server sent to another one** — `cipi sync` as a wizard, for a move to a bigger machine, a copy of production on staging, a second server kept ready.
  - **What**: every app of the server or the ones ticked, with their **databases** and their **uploaded files** (`shared/storage`) or without. Without both, what travels is the app itself: settings, `.env`, deploy recipe, workers, crons. Laravel and custom apps travel; **Node apps are listed as not moved** — `cipi sync` does not recreate them yet — and are never counted or sent.
  - **Where**: a server of this panel that you manage, or any other Cipi server by address — the address *the source* reaches it on over SSH (a public IP, or a private or mesh one) and the port. For a server of the panel the address is suggested and stays editable.
  - **Check the connection** before anything moves: the source is asked whether the target accepts its key and runs a Cipi that can take the transfer, and the answer is said in words — not trusted yet, no SSH answer at that address, a host key that changed, SSH but no Cipi, a Cipi too old. The start button stays off until the check says yes for that very address and port.
  - **Trust, managed**: a target that is in the panel is handed the source's key by the panel when the connection is checked, and the key is **taken out again when the transfer ends**, whatever its end — unless *Keep this server trusted* is ticked, for transfers that repeat. A key that was trusted before the wizard is left where it was. *Remove the key now* is there at any time. For a server outside the panel the page shows the key, its fingerprint and the command to run there (`cipi sync trust`).
  - **Encryption, managed**: the archive is encrypted on the source (AES-256) with a passphrase the source makes for that one transfer and hands to the target's import over the same SSH connection. There is no passphrase field: it is never shown, never stored and never passes through the panel or the API. The archive is removed from both servers when the import ends.
  - **The transfer is a job** with the command's output live, like a deploy: export, send, import. Apps that are not on the target are created there; apps that are, updated. Nothing is removed or stopped on the source, and DNS is yours to move.
  - **Bring apps here**: on the server that receives, the card lists the other servers of the panel — a click opens *their* Transfer tab with this server chosen as the target.
  - Needs Manage on the source (and on a target of the panel) and a token with `sync-manage`. Without the ability, or on a server that needs an update, the tab says which of the two it is.
- **Connections**: `sync-manage` in the token command.
- `CipiApiClient`: `syncKey()`, `syncCheck()`, `syncTrust()`, `syncUntrust()`, `syncPush()`. `Livewire\Concerns\ManagesSync`. `Support\Sync` (the form's rules, what the check found in words, the sentence of the confirmation).
- Demo API: `/sync/key`, `/sync/check`, `/sync/trust`, `/sync/push`. The three servers reach each other on their addresses, a transfer copies the apps into the target, and any other address does not answer.

### Fixed

- **Create app → Custom PHP with the document root left empty stopped at once on the server**: *Stopped unexpectedly at common.sh in read_input() (exit 1): read -r input*. The panel sent no docroot for an app served from `htdocs` itself, and Cipi asked for one with no terminal to answer. The panel now always sends it — `/` for `htdocs` — so it works with a server on an older Cipi too (Cipi 5.18.0 no longer asks without a terminal).
- **A deploy stopped on the clock is said as that.** When a step ran out of time — the frontend build, most of the time: `The command "… node-build.sh …" exceeded the timeout of 300 seconds` — the overlay said *Deploy failed (exit 1)* and listed what to check on the Git repository: the deploy key, the trusted host. It now names the step and how long it ran (*The build (cipi:node_build) ran for 5 minutes, the most it is given, and was stopped*), and the hints are the ones for that case: update the server, where the build has 30 minutes of its own; or, for a build that used its 30 minutes, where to look. A deploy job the API closed after its time shows the line the API left, and how to ask the server whether the deploy is still running. Every other failed deploy keeps its error and its hints. `JobOutputParser::deployTimeout()`, `deployTimeoutError()`, `deployHints($output)`.

### Security

- **Every action needs Manage on the server**, checked at the moment of the request; the state the card reads is locked (the browser cannot send it back changed).
- **The key of a join is never kept**: not in the panel's database, not in the session, not in a log; it leaves the form as soon as the server has answered.
- **`zt-manage` is as strong as `ssh-manage`**: whoever holds a token with it can put the server on a network of their own. A token made with the command on Connections before this version does not have it — make it again (or use `--full-access`, which has every ability).
- **`sync-manage` is as strong as `ssh-manage`** too: whoever holds a token with it can have the server send its apps — databases included — to a host of their choosing, and can let another server's key sign in as `cipi`. Tokens made before this version do not have it.
- **A transfer needs Manage on both sides**: on the source for every step, and on the target before the panel adds or removes a key there. A server the user only views is not offered as a target.
- **No passphrase passes through the panel**: the wizard has no field for one and sends none; the source makes it and the target reads it from the SSH connection, not from a command line.
- **What the wizard relies on is locked**: the result of the check, the key, the list of apps and the server the key was added to cannot be sent back changed by the browser; the target of a check and of a start are compared again on the server.

### Notes

- **Tokens**: a connection whose token has no `zt-manage` still shows the mesh; the first change says the ability is missing and where to add it.
- **Transfer**: the key added on a target of the panel is taken out when the page sees the job end. Close the page while a transfer runs and the key stays — the tab has *Remove the key now* for that, and `cipi sync untrust` on the target does the same.
- **Transfer**: exports made by hand (`cipi sync export`, `import`, `list`) stay at the server's shell: they ask for a passphrase and leave an archive behind, which is not something a panel should hold.
- **Cloudflare's side stays read-only**: enabling the tunnel, hostnames, Access and its locks are `cipi zt …` at the server's shell.
- On a server that says nothing of a mesh (an older Cipi or API) the tab shows Cloudflare's card and a line on what an update brings.

## [4.9.0] — 2026-11-26

The page cache and Octane of an app, Valkey per app, the server's own name wherever servers are listed, and how notifications are written. For Cipi 5.17.0 and cipi/api 1.47. No new token ability: what the panel's token has covers it.

### Added

- **App → Page cache** (every PHP app; not a Node app): nginx's page cache — on and off, **how long a page is kept** (1 minute to 7 days in the form; any other time at the server), **how much disk** it may take, whether it is **emptied after every deploy and rollback**, and **Empty the cache now**. With the cache on: pages kept now, bytes on disk, the time. Turning it on or off needs *Edit* on the app; emptying it comes with *Deploy* too. A refusal — nginx's own, or a value — is shown with the server's words, and nothing has changed.
  - **What it is, in the tab.** *Not OPcache — the other cache*: OPcache is on already and keeps PHP's compiled code, but PHP still runs at every request; the page cache keeps the page itself, and PHP does not start. *What you get*: WordPress, WooCommerce, blogs, catalogues and landing pages in about a millisecond; traffic peaks; pages still served while PHP or the database is down; nothing to install in the app. *What is never cached*: signed-in visitors and carts, anything but GET and HEAD, admin paths, an `Authorization` header, query strings (tracking parameters apart), whatever the app marks private or answers with a cookie — and, for a Laravel app, that it caches only the routes it marks public (`cache.headers`). How to check a page: `X-Cache-Status`.
  - **Paths that are never cached.** The app's own, on top of the rules for every app: a page that is different for each visitor with no cookie saying so, a feed, a page with a counter. One path per line — `/cart*` is everything that starts so, `/feed` the path itself — checked before it leaves (letters, digits, `. _ ~ % - /` and `*`; fifty at most; `/*` is the cache off, and said so), saved on its own (*Edit* on the app) and kept while the cache is off. Shown by a server that sends the list.
  - **When the content changes.** After a Cipi deploy: nothing to add. In a deploy recipe of your own, a CI job or a cron: one command, as the app's user — `sudo /usr/local/bin/cipi-cache-clear <app>` — shown with the app's name, in a Deployer `after('deploy:symlink', …)`, over SSH, and in a WordPress `save_post` hook, each ready to copy.
- **App → Octane** (an app on Octane): the PHP that **answers the requests** (inside its FrankenPHP build, with the build's id) next to the PHP that **runs the rest** (Composer, artisan, cron, workers). *Two PHP versions in one app* is said in words, with **Put everything on PHP X.Y**. **Switch PHP** by its number, among the versions installed on the server — the build that carries it is fetched when the server has none, Octane is restarted and checked, and the previous build comes back when it does not answer. **Restart Octane**, **Update the build** (the newest FrankenPHP on the PHP the app has, never another version). Why an Octane app has two PHP, and the same commands for the server's shell. Changing needs *Edit* on the app.
- **Server → Services → Valkey per app**: every Laravel app with what its `.env` points at — *Its own* instance (port, memory, keys), *Shared* (the server's, whose password every app on it holds), *Elsewhere* — and how many are still on the shared one. **Isolate** one app, or **all** of them in one job; **Share again**; **Restart** an instance; and, once no app uses the shared instance, **Empty the shared instance** (its keys deleted, its password changed — the new one stays on the server). No password travels through the panel. *Manage* access to the server.
- **The server's own name.** A server has the name the panel gives it (`production`) and the one the machine has (`vmi12334`) — which is what a notification says. The hostname is now kept from the server's status and shown, set apart: a **Hostname column in Connections**, the header and the System card of the server page, the dashboard's cards, the server switcher. Migration `add_hostname_to_cipi_servers_table` (`php artisan migrate`); filled at the next status read or connection test.
- **Notifications → Written as** (Cipi 5.17.0): the **server name** notifications use — empty for the hostname, or **Use "production", the name it has in this panel** in one click; subjects then carry the name and bodies `name (hostname)` — and the **time zone** of their `Time:` line (the server's own, usually UTC, or any other: for notifications only). The card shows how the next notification reads.
- `CipiApiClient`: `pageCache()`, `setPageCache()`, `clearPageCache()`, `octane()`, `octanePhp()`, `octaneRestart()`, `frankenphpUpgrade()`, `valkey()`, `valkeyIsolate()`, `valkeyShare()`, `valkeyRestart()`, `valkeyFlushShared()`, `notificationSettings()`, `updateNotificationSettings()`. `CipiServer::rememberHostname()`, `machine_name`. `Support\PageCache`.
- Demo API: the page cache with its excluded paths, Octane (the first server's `shop` runs two PHP versions until switched) and Valkey per app.

### Notes

- **Nothing to do with tokens.** The new pages use abilities the panel's token already has: `nginx-*` for the page cache, `php-*` for Octane, `services-*` for Valkey, `notifications-*` for *Written as*.
- On a server older than Cipi 5.17.0 the Page cache and Octane tabs say that the server needs an update. The Valkey card is not shown by an API that does not have it, and says what is missing when the API has it and the core does not; *Written as* is shown by a server that sends its settings.

## [4.8.0] — 2026-11-26

The providers around your servers, from the panel — clouds and VPS, domains and DNS (records pointed at a server by its name), object storage, email, monitoring and security scanners, 28 connectors — passkeys to sign in, and a server's Cloudflare Tunnel in full. For Cipi 5.16.0 and cipi/api 1.46.

### Added

- **Infrastructure connectors** (admins), the same framework as [Studio](https://github.com/andreapollastri/studio)'s: a provider describes its lists, columns, forms and actions; one page renders and runs them, keeps what it read for two minutes and forgets it after anything done from there. Lists can be filtered by a choice or by text (a CloudWatch log search).
  - **Cloudflare** — zones (add, pause and resume, check activation, delete), **DNS records** (create, edit, proxy on/off, delete, export as BIND), cache purge (everything or URLs), SSL/TLS and security settings, **IP access rules** (block, challenge or allow an address, a range, a country, an AS), Workers, Pages, R2 buckets and tunnels. A token reaching several Cloudflare accounts lists each one's resources.
  - **DigitalOcean**, **Hetzner** and **AWS** (EC2, every kind of Lightsail resource, RDS, S3, Route 53, CloudFront, the cost of the month), as in Studio.
  - New: **Google Cloud** (a service account's JSON key: Compute Engine instances — create Ubuntu 24.04 ones, start, stop, reset, delete — firewall rules, static addresses, disks and snapshots, Cloud DNS, Cloud SQL, Storage buckets), **Microsoft Azure** (a service principal: virtual machines — start, restart, power off, deallocate, delete — resource groups, public IPs, network security groups and their rules, DNS zones and records of every common type, storage accounts), **OVHcloud** (application key, secret and consumer key, every request signed: VPS, dedicated servers, Public Cloud projects and instances, DNS zones and records, published after each change), **Vultr**, **Akamai (Linode)** and **Scaleway**.
  - New VPS: **Contabo** (the Control Panel's API credentials: instances — start, restart, shut down, power off, rename — their snapshots, taken, rolled back and deleted, object storages, SSH keys; servers are still ordered in the Control Panel) and **UpCloud** (an API token or a subaccount: servers created from a template with an SSH key, power, delete, firewall rules from "22, 80, 443", storages and backups, IP addresses and reverse DNS).
  - **Domains and registrars**: **Porkbun** (domains, nameservers, DNS records), **Gandi** (a personal access token: domains, auto-renewal, nameservers, LiveDNS record sets) and **Namecheap** (an API key from an allowlisted address: domains, nameservers — Namecheap's, custom — and host records, written back all at once with the mail setting kept). Each has **Point to Cloudflare**: the domain's nameservers set to the ones of its Cloudflare zone.
  - **Object storage**: **Johnny** (your S3, through its panel's API: buckets with quotas, CORS and expiry rules, keys with one scope per bucket or for all, a bucket and its key for an app in one call with the `.env` Laravel reads, connections to other providers, imports, exports and scheduled syncs), **Backblaze B2** (B2's own API: buckets public or private, CORS, old versions, files folder by folder with links that expire, application keys per bucket), **Wasabi** (buckets in every region, their objects, CORS, keys for one bucket). Cloudflare **R2** gains custom domains, the public r2.dev address, CORS and expiry rules; DigitalOcean gains **Spaces** (buckets by region and their files, with a Spaces key, and Spaces keys scoped to a bucket, with the token alone); AWS **S3** gains objects, links that expire, CORS and **keys an app can use on one bucket only** (an IAM user under `/cipi/` with a policy for that bucket; Wasabi's IAM too). Every key comes with the `.env` of a Laravel app.
  - **Email**: **Postmark** (servers with the `.env` of the app, 30-day figures and bounces; domains with DKIM — the pending key while it rotates — and Return-Path; sender signatures), **Mailgun** (US or EU: domains, verification, 30-day figures, a sending key and the `.env`, bounces, complaints and unsubscribes) and **Resend** (domains, verification, tracking, sending keys per domain), and **Amazon SES** in AWS (identities, quota, suppressed addresses). **Publish DNS on Cloudflare** writes the records a domain asks for into its Cloudflare zone, on whichever account of the panel has it: records already there are kept, a CNAME pointing elsewhere is reported, never overwritten.
  - **Monitoring**: **Boogle** (your errors and uptime: projects with the client's `.env`, uptime on and off, exceptions to read, fix and close), **Oh Dear** (monitors and every check, runs on demand, snoozes, maintenance windows, 30 days of uptime, certificates, broken links, status page updates), **Better Stack** (monitors, 30-day availability, heartbeats, incidents to acknowledge and resolve, status pages), **Sentry** (sentry.io US or EU, or self-hosted: issues to resolve — now or in the next release — ignore or reopen, the latest event's stack, projects with their DSN, releases and deploys), **Datadog** (any site: monitors muted with a downtime and back, downtimes, hosts, dashboards, SLOs), and **CloudWatch** in AWS (alarms — actions off and on, a test notification — log groups, their retention and recent events).
  - **Security**: **Aikido** (any region: open issue groups by severity and kind with how to fix them, snooze, ignore; repositories and scans on demand; containers; domains scanned from outside; Zen firewall apps, blocking or only detecting) and **Hackly** (your scanner: the posture score, targets with their ownership TXT published on Cloudflare, repositories, findings to acknowledge, fix or mark false positive, as Markdown or a prompt for an AI, every scan with its report).
  - **A DNS record pointed at a server of the panel by its name**: type `mozart` and the record gets its IP (Connections → the server's IP), refused when the family does not match (an AAAA to an IPv4 server) or for a CNAME. Every list of records — Cloudflare, DigitalOcean, Hetzner, Route 53, Cloud DNS, Azure, OVHcloud, Vultr, Akamai, Scaleway, Porkbun, Gandi, Namecheap — shows which server an address is (`203.0.113.10 → mozart`). Also in Cloudflare's IP access rules.
  - **Settings → Connectors**, in groups — clouds and servers, domains and DNS, object storage, email, monitoring, security; AWS, Cloudflare and DigitalOcean also show where their S3, SES, CloudWatch, R2 and Spaces belong: each provider's accounts, any number, with where to make the credentials and the permissions they need, step by step. An account is checked with the provider before it is saved, stored encrypted, never sent back to the page. A provider with an account appears in the sidebar under **Infrastructure**. Every action is logged with who did it (`cipi-gui.infrastructure`).
- **Passkeys** — Face ID, Touch ID, Windows Hello, a phone or a security key, next to the password and 2FA:
  - **sign in with a passkey alone** from the login page (and offered by the browser as the email field is filled): a passkey is two factors in one — the device, and the face, finger or PIN that unlocks it — so no code is asked after it;
  - **or as the second step** after the password, instead of the authenticator's code (the 2FA page offers both when the account has both);
  - added, renamed and removed in **Settings → Passkeys**; one can be set up instead of an authenticator app where an admin requires 2FA, and it counts as 2FA there (Team, the policy, `cipi compliance`'s control); the last one is kept while it is the account's only second factor under that policy. An admin's **Reset 2FA** removes the account's passkeys too.
  - No library: the panel checks WebAuthn itself — the challenge (once, five minutes), the origin, the relying party (the panel's host, or `CIPI_GUI_PASSKEYS_RP_ID`), user presence and verification, the signature and its counter. ES256 and RS256; no attestation asked. `CIPI_GUI_PASSKEYS=false` turns them off; off where only SSO signs in.
- **Server → Zero Trust, in full** (Cipi 5.16.0): the tunnel as Cloudflare sees it (healthy, degraded, down) and every connector with its addresses — which one is this server, the others its replicas — what is closed (80/443 to Cloudflare's addresses or closed, port 22), and each hostname with its domains, **Access** (the paths it covers and who: people, `@domains`, service tokens only), service tokens, previews of a branch and whether a deploy purges Cloudflare's cache; the panel and the API, TCP services, SSH and its short-lived certificates; what is not on the tunnel yet. Still read-only.
- **A server's API behind Cloudflare Access**: Connections → the server → *Behind Cloudflare Access*, the service token's id and secret (`cipi zt service-token create panel --for=api`), sent with every call; the secret encrypted, never shown again, kept when left empty.
- Demo API: the Zero Trust details on the first server. `docs/screenshots`: Cloudflare's records, the connectors by group and a provider's dialog, a mail domain's DNS published on Cloudflare, the sidebar, passkeys, the login page, the Zero Trust tab.
- CI: the standalone checks (`tests/standalone.php`, `tests/standalone-infrastructure.php` — every connector's lists and forms against answers shaped like each provider's — and `tests/standalone-passkeys.php` — a software authenticator with real P-256 and RSA keys) run with the PHPUnit matrix.

### Notes

- Three migrations: `cipi_connector_accounts`, `cipi_passkeys`, and the Cloudflare Access columns of `cipi_servers`. Nothing to fill: no connector and no passkey until someone adds one.
- Cloudflare DNS from the panel uses a token saved in the panel; the servers' Zero Trust token (`cipi zt token set`) stays on each server and is a different one.

## [4.7.1] — 2026-11-25

### Fixed

- **Notifications → a channel's *What it receives*:** the label of each box and its count — and *Urgent*'s note, "failures and security" — were separate items of the row: in a column of three, *Urgent* broke into two misaligned lines. Each box now holds one line of text, which wraps as text when it must.

### Changed

- `docs/screenshots`: Notifications with the *Receives* column, the add dialog with *What it receives*, a channel's events, and the Firewall tab's Cloudflare real IP card (on the README's Firewall row).

## [4.7.0] — 2026-11-25

Cloudflare's real IP from the Firewall tab, what each notification channel receives, MySQL named where port 3306 runs it, the heartbeat as a field like the others — and a panel that names no version of Cipi or of its API: where a server lacks something, it says to update it.

### Added

- **Firewall tab: Cloudflare real IP** (`cipi nginx real-ip`, ability `firewall-manage`) — a card of its own for domains proxied by Cloudflare: on, nginx, the logs, fail2ban, CrowdSec and the apps see the visitor instead of Cloudflare, believing `CF-Connecting-IP` from Cloudflare's ranges only.
  - **Turn on** (tested with `nginx -t` first, nothing changes when nginx refuses), **Fetch the ranges again**, and the ranges trusted, when they were fetched, and who keeps it on;
  - **Turn off** only when the server says it may (`can_disable`): kept by Zero Trust, it says so instead; with fail2ban or CrowdSec running, the question says they could ban Cloudflare itself — and the sites behind it — while a domain is still proxied. The server refuses it too when the panel reaches its API through Cloudflare;
  - a server that does not report it yet says to update Cipi, and how to turn it on at the server meanwhile.
- **Notifications: what each channel receives.** A channel takes **everything** (as before) or **only some events**: **Urgent** (failures and security events) and the categories of the triggers — Security, Deploy, Backup, Monitor, Health, SSL… — so that one channel gets every notification, another only the alarms, another only the deploys. A **Receives** column in the list; in the form, *Everything* or *Only some events* with a box per kind and how many triggers it holds. Single triggers set at the server (`cipi notification events <id> backup_fail`) are shown and kept as they are. Sent only when it changed, never empty. Shown only where the server keeps it (it lists its `categories`).
- Demo API: `real_ip` on the firewall, on and off.

### Changed

- **Databases: MySQL where port 3306 runs MySQL.** The engine filter (*All · MariaDB*), its card and the page's intro said MariaDB on a server switched to MySQL (`cipi db switch mysql`), while the rows said MySQL. They now say what each server in view runs: MySQL, MariaDB, or *MariaDB / MySQL* across a fleet that has both.
- **Metrics: the heartbeat is a field like the retention's.** *Heartbeat URL* and *Every* are labelled, side by side, on the line of the retention fields; what it is (off, or where it calls and how the last call went) under them, the buttons below; OpenMetrics the same way.
- **No version of Cipi or of its API in the panel's text.** "It grants the 59 abilities the panel uses with API 1.39. On API 1.39+…", "Needs API 1.31+ / Cipi 5.2.2+", "Requires Cipi 5.6.4+ and cipi/api 1.35+", *Built for Cipi API 1.44+* in Settings, and the rest: where a server lacks a feature the panel says to update Cipi on it (`cipi self-update && cipi api update`) and which abilities the token needs — never which release has it. The servers' own messages lose their numbers too: "The firewall from the panel needs Cipi 5.14.0+ — this server runs Cipi 5.13.1" reads "The firewall from the panel needs an update of Cipi on this server (cipi self-update && cipi api update)" (`versionless()`, in every API error the panel shows). The versions a server reports running are still on its page, and the panel's own in the sidebar.

### Fixed

- **A MySQL client's warning listed as a database** — "mysql: [Warning] Using a password on the command line interface can be insecure.", with Backup, Restore and New password next to it, on a server switched to MySQL. Cipi 5.15.0 fixes the cause; the page drops such a line from any server meanwhile (`Databases::isClientNoise()`).

## [4.6.0] — 2026-11-25

Two-factor authentication an admin can require for every account, the firewall of each server — UFW, fail2ban, CrowdSec — from its page, its optional packages installed and removed from the panel, and the app page saying which user and which IP to connect to, the `.env` edited as text, an app's nginx directives and a job's output while it runs. For Cipi 5.14.0 and cipi/api 1.44; the 2FA requirement and the app page need nothing on the servers.

### Added

- **Two-factor authentication required for every account** (Team → Two-factor authentication; setting `enforce_2fa`, off by default) — for policies that ask it of every account (ISO 27001, NIS2) without chasing people one by one:
  - an account that signs in with a password and has no 2FA is taken to **its setup before anything else** — a page of its own, `/2fa/setup`: QR code, setup key, the first code to confirm, a way to sign out — and then to the page it had asked for;
  - **a session already open** when the requirement is turned on is taken there at its next page; a Livewire action from a page left open is refused the same way (the 2FA middleware is now a persistent Livewire middleware — it also covers the code step of accounts that have 2FA);
  - an invite link opens on the setup; `cipi gui reset-user` and **Reset 2FA** (below) send the account back to it at its next sign-in;
  - while it is required, 2FA cannot be turned off in Settings: it can be **moved to a new device** (the old one works until a code of the new one checks out — also available when it is optional);
  - **sign-ins through SSO are left to the identity provider's MFA**, as they always were: the panel never asks for its code after SSO, so it does not ask an SSO session to set one up either. The same account signing in with its password is asked;
  - an admin turns it on only once their own session passes it (2FA on, or signed in through SSO) — otherwise the next page would take them to the setup too;
  - Team shows the requirement, who has not set 2FA up yet (*Setup pending*; *Via SSO* for linked accounts) and, per account, **Reset 2FA** — after a lost phone, instead of `cipi gui reset-user` at the server. Not for your own account (Settings).
  - `cipi compliance` (Cipi 5.14.0), control `gui_2fa`, reads the policy: required and everyone enrolled is a pass.
- **Firewall tab** on the server page (`?tab=firewall`; `Livewire\Firewall`, a component of its own) — Cipi 5.14.0, cipi/api 1.44:
  - at a glance: UFW active or not and its default policy, the ports always kept open (SSH, 80, 443), fail2ban and its threshold, CrowdSec, how many addresses are banned; the Zero Trust locks when there are;
  - **rules** in UFW's order — port or range, protocol, action, source, IPv4/IPv6 — with *Kept open* on what keeps the server reachable, the Cipi feature that owns a rule (Zero Trust, Metrics, CrowdSec rescue) and **Remove** on what may be removed;
  - **open a port** or a range, TCP or UDP, to everyone or to one address or range;
  - **blocked addresses** — every port refused to them, ahead of every allow, until unblocked — with **Block** and **Unblock**;
  - **banned now**: fail2ban's jails and CrowdSec's decisions in one list, an address once with everything that bans it, **Unban** lifting all of it;
  - **SSH login attempts** before a ban, back to the default, and a warning when fail2ban still runs an older value or is not running;
  - **CrowdSec**: enable (a job of a few minutes; what would stop it — RAM, a reverse proxy without real_ip — is said before trying, and the button waits), its bouncer and rescue listener, the addresses it never bans (add, remove), disable (a job; fail2ban stays).
  - Reading needs a level on the server, changing needs Manage. Every action takes only what the page lists — a removable rule, a ban, a block, an allowlist entry — and the server refuses what keeps it reachable whatever is sent: its SSH port, 80, 443, a Zero Trust lock, the panel's own address. An older server shows *not available* with what to update.
- `firewall-view` and `firewall-manage` in the token command on Connections.
- Demo API: the firewall, with its jobs.
- **Packages tab: install and remove** — Cipi 5.14.0, cipi/api 1.44, ability `packages-manage`. The tab was read-only; it now lists the server's whole catalog, twenty entries in 5.14.0 (image optimisers, AVIF, ffmpeg, ImageMagick, poppler-utils, **browsershot**, CJK fonts, pdftk, headless LibreOffice, pandoc, Tesseract OCR, and the `sec-*` security scanners [Hackly](https://github.com/andreapollastri/hackly) runs), each with:
  - the commands it brings (`ffmpeg, ffprobe`), or **Libraries** for entries with none (browsershot, CJK fonts), and for browsershot that Chrome itself comes from Puppeteer in the app;
  - for a partial install, what is missing, and **Complete install**;
  - for an *Upstream* entry — a release Cipi pins by version and SHA-256 (`sec-nuclei`, `sec-zap`, `sec-nikto`, `sec-wpscan`, `sec-trivy`, `sec-semgrep`, `sec-checkov`) — its version, and when an older one is installed *Update available* with **Update to x.y.z**;
  - **Install** and **Remove**, confirmed, as jobs (apt takes from seconds to a few minutes). Removing takes only what no other package on the server still needs; the server computes it.
  - Changing needs Manage on the server; every action takes only an id the page lists, and the server's catalog is closed whatever is sent. An older server answers with the Cipi version it needs, and one whose API has no route for it yet (cipi/api before 1.44) gets what to update instead of "route not found".
- `packages-manage` in the token command on Connections.
- Demo API: the whole catalog, installed and removed as jobs.
- **App page: the user and the server's IP** — the page showed the server's name and the app's home, never the two things an SFTP client or a terminal asks for:
  - Overview → Details has **User** (the app's Linux user, the one that signs in over SSH and SFTP — on Cipi it is named after the app), **Server IP** and, made of the two, the **SSH** command (`ssh shop@203.0.113.24`); each copies itself with a click, like the IP on the server page;
  - the IP is also in the header, next to the server's name, on every tab;
  - the address is the one the panel already keeps for the server (typed on Connections, or read from the server's status on the dashboard): nothing more is asked of the server, and it works with every Cipi and API version. A server whose address the panel does not know yet says so, and no command is offered;
  - only an IP address and a user name ever reach the command — anything else is dropped (`AppDetail::serverIp()`, `AppDetail::sshCommand()`, `user` in `normalizeApp()`).
  - Whoever may view the app sees them, as they see the server's IP on the dashboard. The command is `ssh` on the default port: with another port, add `-p`.
- Demo API: every app answers with its `user`.
- **Routing tab: Nginx directives** — cipi/api 1.44, Cipi 5.14.0, abilities `nginx-view` / `nginx-manage`. The text an app adds to its own nginx server block (headers, caching, limits, rewrites, `location` blocks), which Cipi keeps and includes in the vhost:
  - a card under the proxies with the text, **Save and reload nginx** and **Remove** (confirmed), and *Live* when the vhost includes it;
  - saving is synchronous: the server tests with `nginx -t` before the reload. A refused text **changes nothing**: the card lists the reasons line by line (`line 2: unknown directive "boom"`, or the directive the API does not take) and keeps what you typed;
  - from the panel, as from the API, a subset of nginx's language — no log path, `include`, `listen`, `server_name`, `*_pass`, certificates; the card says so, and where the whole language is (`cipi nginx edit <app>` on the server);
  - **for whoever manages the server.** nginx configuration sits next to every other app's and a wrong line takes a site down: every ability on the app is not enough, the card is not drawn and its actions refuse (checked on each call, like the Packages tab);
  - an older server says what it needs (cipi/api 1.44 and Cipi 5.14.0, or a new token); the rest of the tab works as before.
- `nginx-view` and `nginx-manage` in the token command on Connections. `CipiApiException` keeps the `reasons` of a refused change.
- Demo API: an app's nginx directives, with a refusal.
- **Environment tab: the `.env` as text.** Variables that arrive as a block — from a README, a chat, another `.env` — no longer have to be typed one row at a time:
  - **Paste variables** takes `KEY=value` lines and splits them into the list: keys already there take the new value in place, new ones go to the end, nothing is removed;
  - **Edit as text** shows the whole list as text to edit by hand; what is applied replaces the list — a line taken out removes that key, the order of the lines becomes the order of the file;
  - quotes, `export`, comments, blank lines, an inline ` # comment`, CRLF and the fence of a pasted code block are understood (`Support\EnvText`, read the way Laravel's dotenv reads a file and written the way `cipi app env --set` writes it); a line that is not `KEY=value`, an open quote or a value over several lines is refused with its line number;
  - either way only the rows change: the page says how many keys were added, changed and removed, and **Save .env** sends them as it does for a row edited by hand.
- **The overlay of a running job shows its output as it comes** — it said "output appears when the job finishes" while the deploy log moved on the page behind it. On cipi/api 1.44 every job (a deploy, an install, a backup) says what its command has printed so far, and the overlay follows its last 200 lines, staying on the newest unless you scroll up; the whole output replaces them when the job ends. A deploy on an older API (1.37–1.43) is followed through the last lines of `deploy.log`, which the page already read.
- **Deploy tab: the title of each commit** under its release and short hash in the audit list (Cipi 5.14.0 reads it from the app's clone). An older server, or a commit its clone no longer has, shows the hash alone.
- **Deploy pipeline: which worker hook applies.** `queue:restart` and `horizon:terminate` are both on by default and looked like a contradiction, since an app runs either queue workers or Horizon. Nothing was wrong with the deploys — `horizon:terminate` runs only where `laravel/horizon` is installed, and Cipi restarts the app's workers after every deploy anyway — but the page did not say so. It now says which of the two matters for this app (it reads `horizon` from the app), and the card of the other says *Skipped: no Horizon here*.
- **Server page: Public IPv6**, when the server has one (cipi/api 1.44 `system.ipv6`) — for a domain's AAAA record, since every vhost listens on IPv6 too.
- Demo API: running jobs print as they go, deploys have commit titles, one server has an IPv6 address, one app runs Horizon.

### Fixed

- **Fields that did not line up.** *Expected status* sat lower than *URL* in the healthcheck form: the row was aligned to the bottom, and the hint under the URL pushed its neighbour down. The same happened wherever a validation error appeared under one field of a row (the proxy form, *Disable 2FA*). Every such row — healthcheck, proxies, the two redirect forms, SSH login attempts, Node install, Disable 2FA — is now aligned on the labels, and what has no label (a button, a checkbox) takes `.field-action` to sit on the line of the inputs. `tests/standalone.php` checks that no view aligns fields to the bottom.
- **Team → access editor: the abilities of each app were glued together** — “View☐ Deploy☐ Edit…”, each checkbox stuck to the label before it, rows wrapping anywhere. The editor used spacing utilities the panel's stylesheet does not have (`gap-x-3`, `gap-x-4`, `gap-y-1`, `sm:ml-auto`). Each app is now its name and domain, then its abilities as toggles of their own — spaced, wrapping cleanly on a phone, highlighted when on. The two roles (User, Admin) share the row instead of two thirds of it. `tests/standalone.php` checks that every class of the editor exists in the stylesheet.

### Changed

- `TwoFactorService::qrCodeSvg()` draws the QR code for Settings and the setup page; `TwoFactorService::setupRequired()`.
- `Theme::VERSION` 4.6.0, `Theme::API` 1.44.
- `config/cipi-gui.php`: `assets_version` said to bump it after a CSS change; nothing reads it. The stylesheet is inlined and fingerprinted (`Theme::fingerprint`), so a CSS change reaches the browser without a bump — the comment says so now.

## [4.5.1] — 2026-11-24

### Fixed

- **Environment tab: after a drag and drop the values did not follow their rows** — a moved row showed, and on typing wrote, the value of the row now in its old place, and its trash button removed that other row. The rows were keyed by their variable name only, so Livewire moved the existing elements, and it does not re-read a `wire:` attribute (`wire:model="envRows.<n>.value"`, `wire:click`) that a morph changes. Every row is now keyed by its place as well (`env-<place>-<KEY>`): a row that changes place is drawn again with the binding of its new place. The same off-by-one hit the rows below one removed with the trash button.
- The page tells the server keys, never positions: `moveEnvKey($key, $target)` for drag and drop and the arrow keys, `removeEnvKey($key)` for the trash button — a page drawn before the last change can never move or remove the wrong row. `moveEnvRow()` and `removeEnvRow()` stay.

## [4.5.0] — 2026-11-24

For Cipi 5.13.0 and cipi/api 1.43: the `.env` in the order you want it, the commit whose automatic deploy failed, basic auth read right, MySQL where a server runs it, and paths left out of the backups. Every change degrades to what the panel did before on an older server.

### Added

- **`.env` tab: drag and drop.** Each row has a handle (⠿): drag it to move the variable, or focus it and use **↑/↓**. The new order is counted as one unsaved change (*“… · new order”*), shown before saving, and sent with the other changes in the same save (`order` on `PUT /api/apps/{name}/env`); comments above a key move with it on the server. A key added at the end is not a reorder; one moved up is. The handles are off while the list is filtered. An API before 1.43 that saves the values and drops the order is told apart (a warning instead of “saved”), and one that refuses an order-only save says what to update.
- **The paused commit** (Cipi 5.13.0): when an automatic deploy fails, the webhook no longer retries the same commit, and the next push deploys as usual. The app page says so above the tabs — *Automatic deploys paused on commit `a1b2c3d4e5f6`* — with **Deploy now** and **Resume automatic deploys**; on the Deploy tab the unlock button becomes **Resume automatic deploys** while a commit is paused (`POST …/deploy/unlock` removes a stuck lock and resumes).
- **Backups: paths to leave out** (`exclude_paths`, Cipi 5.13.0): a field in the profile form — relative to the app, comma-separated, `shop:storage/app/uploads` for some apps only — validated as the CLI does (never absolute, never the whole app), and *“N paths left out”* on the profile card. The field is sent only to set paths or to clear the ones a profile had, so an older server is never sent it.
- **MySQL**: where `cipi db switch mysql` replaced MariaDB on a server, the panel says **MySQL** — app page, Apps and Databases lists, the create forms, the Engines tab (with a note on the CLI-only switch). The engine id stays `mariadb`; what runs on port 3306 is read from `GET /api/dbs/engines` (`server`, API 1.43) and remembered per server for 12 hours; the app page asks for it together with its other reads, once.
- `grip` icon.

### Fixed

- **Access tab: `[1mBasic auth — app[0m ━━━ Status [2mdisabled[0m` on every app.** That was the output of `cipi basicauth status`, which on Cipi 5.11–5.12 exited 1 after printing it, passed on by the API as an error. The panel now reads the state from it (enabled, users) on an older API instead of showing it, cipi/api 1.43 reads `--json`, and Cipi 5.13.0 fixes the exit status.
- Error messages from the CLI never show terminal colours or the rule under a title — neither escaped (`\e[1m`) nor left bare (`[0m`) — in toasts, on the page, or as a server's last error.
- Enabling basic auth on Cipi 5.11–5.12 (which also exited 1 after enabling it) shows the API's notice as a warning instead of an error.

### Changed

- `CipiApiClient::updateEnv($name, $set, $unset, ?array $order = null)`.
- `Theme::VERSION` 4.5.0, `Theme::API` 1.43.

## [4.4.0] — 2026-11-23

Notifications, all of them. The server page had an Email tab with the SMTP form; Cipi 5.12.0 and cipi/api 1.42 let the panel manage every channel and every trigger, and the tab (still `?tab=smtp`) now does.

### Added

- **Notifications tab** — `Livewire\Notifications`, a component of its own:
  - **Channels**: every channel of the server with its state and where it sends (secrets never shown): SMTP, Resend, Amazon SES, Slack, Discord, Mattermost, Google Chat, Telegram, ntfy, Pushover, webhook. **Add** with a type picker that shows only the fields of the type and suggests an id; **Edit** sends only what changed — an empty secret keeps the stored one, a webhook can stop signing; **Pause / Turn on**, **Test** (the result stays on the row: a refused test shows the channel's reason), **Test all**, **Remove**. Validated like the CLI: https for chat webhooks, numeric Telegram chat ids, email recipients, a free id.
  - **Triggers**: every trigger by category, with a switch each, a filter, *all* / *none* per category, *All on* / *All off*, *Defaults*; changes are kept on the page, counted, and sent in **one save** (`PUT /api/notifications/triggers`).
  - Server viewers see everything and change nothing.
- `Support\Notifications`: types, fields, secrets, targets — checked by `tests/standalone.php`.
- The token abilities shown on Connections include `notifications-view`, `notifications-manage`, `metrics-view`, `metrics-manage`. Tokens with `smtp-view` / `smtp-manage` keep working on the new routes.

### Changed

- The tab is named **Notifications**. On a server whose API is older than 1.42, or whose Cipi is older than 5.12, it shows the SMTP form of before with a note on what to update.
- `Theme::VERSION` 4.4.0, `Theme::API` 1.42.

## [4.3.0] — 2026-11-23

Metrics, with charts. Cipi 5.11.0 keeps a history on each server — host CPU, memory, load, network; per app CPU, memory, PHP-FPM, requests and 5xx per minute, queue workers and the healthcheck's status and time, every minute for 7 days and in 15-minute rollups for 30 — and cipi/api 1.41 serves it. The panel draws it.

### Added

- **A Metrics tab on the server page** (second, after Overview) — `Livewire\Metrics`, a component of its own:
  - **Tiles** with the latest minute: CPU and disk with a bar, memory with MB and swap, load, network in and out, healthchecks passing; each with a sparkline of the range.
  - **Charts** of CPU, memory, load and network over **1h, 6h, 24h, 7d or 30d**: the average as a line, the peak of each point as a band, gaps where no minute was recorded (the server was off, the cron stopped) instead of a line across them. **Deploys and incidents are marked** on every chart — blue for a release put live, red for a healthcheck incident or a monitor check going critical, green for a recovery — and a **tooltip** follows the pointer (touch too) with the time, each value, the peak and what happened then.
  - **Apps**: per app the healthcheck's last status and time, CPU, memory, requests and 5xx per minute, uptime over 24 hours and 30 days coloured like a status page (≥ 99.9 % green, ≥ 99 % amber, red below), and the last hour of requests as a sparkline. A row opens the app's Metrics tab.
  - **Uptime — 30 days**: one bar per day per app, with the day's uptime on hover.
  - **Events**: the timeline of monitor checks changing state, healthcheck incidents, releases and heartbeat failures.
  - **Collection & retention** (server managers): how much the history takes on the server; raw minutes, rollup resolution, rollups and events kept — validated as the CLI does (rollups never shorter than the minutes); the per-minute healthcheck probe; the collector on or off; the **heartbeat** URL and interval, a test call and turning it off; whether the OpenMetrics endpoint is on (turning it on stays on the server: it opens a port).
- **A Metrics tab on the app page** (second, for anyone who may view the app): uptime 24h with 7d and 30d, response time, requests and 5xx per minute, CPU (of one core) and memory now; charts of requests with 5xx, response time, CPU, memory, **PHP-FPM children against `pm.max_children`** with the minutes the pool hit it, and queue workers running against configured; 30-day uptime bars, minutes down, average response and the incidents; the app's events.
- **Live**: while the tab is on screen it is read again every **30 seconds** (every 2 minutes for 7 and 30 days, where a new minute changes nothing visible): `wire:poll.visible`, so a tab in the background asks nothing. **Live / Paused** switches it. The four reads a refresh needs are sent together.
- **Charts without a library**: `partials/chart-script` (in the layout) turns an element with `data-cipi-chart` into an SVG that fills its width and redraws on resize and on a theme change; colours are the theme's tokens. No build step and nothing loaded from elsewhere, like the rest of the panel.
- **Access tab → basic auth**: whether the **cipi/agent routes** (`/cipi/` or `CIPI_ROUTE_PREFIX`) are left out of basic auth — they check their own tokens, and a Git provider cannot send the site's password — with a button to protect them too or leave them out again (`GET|PUT /api/apps/{name}/basicauth/agent`). An API without the route shows nothing about it.
- `Support\Metrics`: ranges, polling interval, chart shape, markers, sparklines, uptime bars and number formats — pure, checked by `tests/standalone.php`.

### Changed

- The panel is written against cipi/api **1.41** (`Theme::API`).
- The token recommended in the README carries `metrics-view` and `metrics-manage`. A token created before has neither (abilities are not added to existing tokens): the tab then says what to do, as other sections do.

### Not available

- On a server older than Cipi 5.11.0, or an API older than 1.41, or with a token without `metrics-view`, the tab says so — with the server's own answer — and polls nothing.

### Tests

- `tests/Feature/MetricsTest.php` (10 tests): the server tab and what it reads; the app tab without settings; a longer range polls less often, a range the tab does not offer falls back, Paused stops polling; a manager changes the retention, and rollups shorter than the minutes are refused; the heartbeat; a viewer reads and changes nothing; an API without the routes, and a core older than 5.11.0 with its reason.
- `tests/standalone.php`: 16 more checks (the helpers of `Support\Metrics`, and what the views must contain).
- The PHPUnit suite was **not** run for this release: this environment had no network to install the dependencies. The views were compiled with a stand-in Blade compiler and rendered with sample data in Chrome, dark and light, to check the charts; `tests/standalone.php` passes (63).

## [4.2.2] — 2026-11-19

PHP 8.6, and the legacy versions a server may still have.

The panel keeps no list of PHP versions of its own. What can be installed on the Server page is the `installable` list of `GET /api/php`, and what an app can run on is what the server has installed — a server on Cipi 5.9.1 with API 1.39.2 lists 8.6, and the panel shows it. Nothing had to change for that.

What did have to change is the other end of the list. A server installed before Cipi 4.5.4 can still have PHP 7.4–8.2, with apps on it; Cipi lists those versions and neither installs them nor gives them to an app any more (Deployer 8 needs PHP 8.3). The panel offered every installed version alike.

### Fixed

- **A legacy version is not offered to an app.** The PHP select of the new-app form and of an app's configuration listed everything installed, 8.1 next to 8.5; choosing it ended in the API's `422`. Only the versions the server still gives to apps are offered. A version is legacy when it is installed and older than everything in `installable` — `CipiGui\Support\PhpVersions`, no version written in the panel.
- **A new app is not proposed a legacy default.** On a server whose `php` command is still 8.2 the form opened on 8.2. It opens on the newest version an app can use, and says which installed ones are legacy.
- **An app on a legacy version keeps it, and can be edited.** Its configuration form shows `PHP 8.1 (legacy)` as the current choice, with a line on what that means (it keeps running; a server with Deployer 8 refuses to deploy it; once moved it cannot go back). Saving a branch or a domain leaves the PHP alone — `php` is sent only when it changes, and is no longer checked when it does not. Moving the app to another legacy version is refused in the form, with the versions to pick from.
- **Server → PHP marks legacy versions** with a badge and a note under the table: what they are, that the apps on them can be moved from their configuration, and the command that removes one no app uses (`cipi php remove`, on the host as before).

An API that sends no `installable` list (before 1.15) is shown as before: every installed version, nothing called legacy.

### Tests

- `tests/Feature/LegacyPhpTest.php` (8 tests): what counts as legacy; the Server page; the new-app form on a server whose default is legacy; an app on 8.1 edited, moved to 8.5, refused 8.2; an app on a current version; a server without the list.
- `tests/Feature/Php86Test.php` (4 tests): the Server page offers and installs 8.6 when the server lists it and does not when it doesn't; the reason an older core gives (`PHP 8.6 needs Cipi 5.9.1+ …`) is shown; a new app keeps the server's default PHP when 8.6 is installed next to it, and can be put on 8.6.
- CI matrix: PHP 8.6 next to 8.3–8.5, with Laravel 13 only. Laravel 12 (12.73.0, the last of the line when this was written) is not PHP 8.6-compatible upstream — its `ArraySessionHandler` lacks the `create_sid()` PHP 8.6 requires of `SessionHandlerInterface` implementations and its container still calls the deprecated `spl_object_hash()` — so the 8.6 × Laravel 12 jobs errored on the first test that resolved a session (`AppEnvTest`, by test order) while every other combination passed. Those two jobs are excluded rather than the deprecations silenced: a user on Laravel 12 + PHP 8.6 would hit the same upstream errors outside the test suite.
- The suite passes on PHP 8.6.0RC5 (the build at hand when 8.6.0 came out; it was not run on 8.6.0) with Laravel 13 and Livewire 4, both with the locked dependencies and with freshly resolved ones. A lock older than 20 October 2026 does not install on 8.6 (`nette/schema` < 1.3.7 and `nette/utils` < 4.1.6 allow PHP up to 8.5): `composer update` resolves it.

### Left as they are

- `php_versions` in `config/cipi-gui.php` (`8.4`, `8.5`) and the `8.3, 8.4, 8.5` the Server page falls back to: both are used only when the server's API cannot list its versions, and such an API does not accept 8.6.
- Removing a PHP version and changing the server's default stay on the host (`cipi php remove`, `cipi php switch`): the API has no route for either.

## [4.2.1] — 2026-11-16

Three things the panel said that were not true.

### Fixed

- **"Backups are not configured on this server" was shown for any answer the panel could not read.** The Backups tab drew that card whenever the status it had was empty — and it was empty not only when the server said `configured: false`, but also when the read failed with anything other than a 403/404/503 (a 500, a 502 from the proxy, a 429, a 422) or when the API answered 200 with a body that carried no status. A server with backups configured could look like one where `cipi backup configure` had never been run, with the real cause in a toast that was gone in a few seconds. Now only the server can say "not configured": an answer without `configured` in it is a failed read, a failed read is shown in the tab — **The backup status could not be read**, with what the server answered, the command to read the same on the server and **Try again** — and the page drawn from empty data is not shown at all.
- **The "not configured" card says where the answer comes from**: that it is what `cipi backup status --json` answered, on which host (API 1.39.1+), that the file it looks for is `/etc/cipi/backup.json`, and the two commands to compare on the server — `ls -l /etc/cipi/backup.json` and `sudo -u www-data sudo -n /usr/local/bin/cipi backup status --json`, the second being exactly what the panel runs. With **Check again**.
- **"Not available on this server" shows what the server answered.** Every tab of the Server page said the same sentence for a missing route, a missing ability, an older core and an API that could not be reached; the reason the API gave (`… needs Cipi 5.9.0+ — this server runs Cipi 5.8.5`, `sudo: a password is required`, `Unable to connect to server`) is now printed under it, with **Check again**.
- **A tab whose read failed says so above what it shows** — *This section could not be read*, with the answer and **Try again** — instead of an empty list and a toast.
- **Settings → About showed "Cipi API 1.31 ready"**, a line typed into the view many releases ago. It now reads **Built for Cipi API 1.39+** from a constant (`Theme::API`), and says where the real number is: the Server page shows, next to the Cipi version, the API version the server reports (`system.api` in `GET /api/status`, API 1.39.1+; nothing is shown for an older API).
- **The browser tab said "Laravel".** The title ended with `config('app.name')`, which is `Laravel` on every install where nobody set `APP_NAME` — and `cipi gui` does not set it. The title is now `<page> — Cipi`, whatever `APP_NAME` holds.
- **A new two-factor enrolment is filed under "Cipi"** in the authenticator when `APP_NAME` is empty or still `Laravel`; an `APP_NAME` somebody chose is kept. Existing enrolments are not affected: the name is only a label in the QR code.

### Tests

- `tests/Feature/Release421Test.php` (15 tests): "not configured" only from the server, the three shapes of an answer without a status, four failing statuses, try again, a poll that fails, the reason of a refused section, another tab whose read fails, the API version on the Server page, Settings, the title of both layouts with `APP_NAME=Laravel`, the authenticator label.
- `tests/standalone.php`: 15 more checks (47), among them the Backups loader run against each answer without the framework.

## [4.2.0] — 2026-11-16

A security report, verified and closed in this release. It came in through the private channel of Cipi's SECURITY.md and had not been shared elsewhere; thanks to the researcher who sent it.

Livewire applies whatever the browser sends back to every public property of a component that is not locked. App detail computed what the signed-in user may do on the app once, in `mount()`, kept it in a public `$can`, and every action read it; the app's name, the server and the id of the job being polled were public properties too. So a panel user with nothing but **View** on one app could send its own page back with `can` set to every ability and `appName` set to any other app of a server it could open, and call any action: the panel then did it with its own API token — read and write `.env`, run Artisan, change repository and branch, delete the app, rotate the webhook secret. Not reachable without an account; with one, the grants an admin gave were no boundary at all on that server.

The rest of the release is what people who use the panel every day asked for. Most of it needs Cipi 5.9.0 and API 1.39.0 on the server; a server that is older keeps every page it had, and the new parts say what they need.

### Security

- **What a user may do on an app is asked of the grants at every request, never taken from the page.** Every action of app detail checks its ability with `Access::can()` for the signed-in user, the server and the app in use; every call the page makes to a server goes through one method that requires **View** on that app first, so nothing is sent with the panel's token for an app the user may not open. `$can` is still what the view shows and hides with, read again from the grants on every request: a grant taken away stops the page the user still has open (403 once **View** is gone), a grant given appears without a reload.
- **The browser can no longer write what identifies the target.** `appName` and `can` on app detail, `appName` on the log viewer, `serverId` on every page that talks to a server, and `activeJobId` / `jobRunning` wherever a job is polled are `#[Locked]`: a request that carries a change to one of them is refused whole and nothing is done. With the job id writable, a request could make the panel fetch any job of the server whose id it knew — and a job's output can hold one-time database and SSH passwords.
- **The log viewer checks the Logs ability on every read.** It read with the panel's token and checked nothing: the page around it showing the tab only to users with **Logs** was all there was, and the viewer's own `appName` was writable. It now asks `Access` for **Logs** on that app before every read; a user who loses it sees the refusal in place of the lines, and the 5-second refresh stops.
- **The server page needs a level on the server, also without an id in the URL.** `/server/{id}` already answered 403 to a user whose only grant is an app on that server; `/server` looked the server up from the session — where the app page had left it — and showed its page, read-only. The page now resolves its server only when the user has **View** or **Manage** on it, asked on every request.
- **Team and Connections ask for an admin on every request.** The route's admin middleware covers the page load; an account that stopped being an admin could go on acting from a page it still had open.

### Added

- **A confirmation dialog of the panel's own.** The thirty questions the panel asked with the browser's `confirm()` — an unstyled box that names the site, cannot say what it is about to do and that some browsers let you silence for good — are asked in a dialog: the question as the title, the consequence below it, the action's own word on the button ("Remove", "Restart", "Roll back"), red when it destroys something, and then the focus is on Cancel so Enter does not confirm by reflex. A button asks with `data-confirm="…"`; the click is held and, once confirmed, goes through as it was.
- **The last deploy in the app list** — when, how it went (OK, failed, a rollback), with release, duration and who started it in the tooltip. Asked after the list is on the page, of every server at once.
- **Deploy durations that stay.** The Deploy tab took them from `deploy.log`, which the server rotates every night: a deploy kept its time until the first rotation, and one started by a Git push — looked at the day after — never showed any. They come from the server's deploy history now (rotated logs included). An older server gets what it got before.
- **Backups** (Server → Backups): a matrix of every app and database against the backup profiles — what each profile takes, where it sends it, how long it keeps it, when it last ran and how, whether it is overdue or running — with the rows nobody backs up marked. Create, edit, pause, run now (in the background on the server), verify and delete profiles; test the destinations; list the stored runs. Buckets are added on the server (`cipi backup destination add`): their secret key does not go through the panel.
- **Node runtimes** (Server → Node): install a major, upgrade to the latest patch (the SSR apps move to the new binary blue/green, without downtime), choose the server default, remove one nothing uses.
- **A dump from your computer** in the Restore dialog, next to "a file on the server": `.sql` or `.sql.gz`, cut into chunks in the browser and handed on to the server one at a time — the panel keeps nothing, so a dump of any size passes through request limits that were never meant for it — up to the size the server allows, with a progress bar and a Stop. A chunk that fails is tried again; a stopped upload is deleted on the server.
- **Databases belong to apps.** The Databases page shows the app of each database — the one it was created with, or the one it is linked to — and links or unlinks one from its row; "Create database" takes an app. A WordPress on a custom app has its database in the app list.
- **Saved commands.** The one-click commands above the Artisan and Commands inputs are a list the panel's admins edit from the tab: add the commands the team runs (or the one in the input), remove the ones it never does — the defaults included — and go back to the defaults. One list for every app and everyone.

### Changed

- **Pages are sent before the servers answer.** Server and the log viewer now load like Dashboard, Apps and Databases did: the page first, its data after. What a page still asks before it renders — the app page's overview, the Server overview — is asked in one round instead of one request after the other; each is a `sudo cipi …` on the server, and the page waited for their sum.
- The token command on Connections lists the abilities of API 1.39 (`node-runtimes-manage`, `backups-view`, `backups-manage`), and mentions `--full-access`.

### Not cached, on purpose

- What a server says is not kept between requests. A panel that shows a PHP version, a worker or a backup that is no longer there is worse than one that takes a moment; what made pages slow was asking one thing after the other and before sending the page, and that is what changed.

### Ecosystem

- The security fix needs nothing on the servers, and changes nothing for admins or for users with **Manage** on a server: every ability they had, they have. The new pages need **Cipi 5.9.0** and **cipi/api 1.39.0** there (`cipi self-update`, `cipi api update`); a token created with a list of abilities needs `node-runtimes-manage`, `backups-view` and `backups-manage` added, or is a full-access token.
- `cipi gui update` installs it.
- Tests: `tests/Feature/LockedStateTest.php` (the security fix) — the report's request (refused, nothing sent for the other app), a grant changed while the page is open, the log viewer, the job id, `/server` without an id, a demoted admin, and the control: a user with every ability deploys and polls as before. `tests/Feature/Release420Test.php` covers the new pages, `tests/Feature/ViewsCompileTest.php` compiles every view, and `php tests/standalone.php` runs 32 checks without `vendor/`.

## [4.1.1] — 2026-10-29

From the field: in the IP tab you press Add and nothing moves until the server answers — and so on most buttons of the panel. A handful had a `wire:loading` state of their own; the other hundred and fifty went silent for the length of the round-trip, and a second click queued a second call.

### Added

- **A time zone per account.** Settings → Profile has a time zone next to name and email (every IANA zone, grouped by region, with a *Use my browser's* shortcut), UTC until one is chosen. Every absolute time the panel shows follows it: the deploy in progress ("Started 18:32:49"), the deploy audit and the deploy log modal, the dashboard's "Updated" clock. Each server reports its timestamps with its own offset and the panel kept showing them as they came — two servers in two zones, two clocks on one page. Now one clock, the account's, named where the times are ("Times in Europe/Rome (CET, UTC+1)"). Relative times ("3 minutes ago") are unchanged. Migration: `users.timezone`, nullable; `cipi gui update` runs it.

### Changed

- **Every button that calls the server shows that it is working.** The element that fired a `wire:click` or `wire:submit` — the clicked button, or the submit button of its form — ignores further clicks as soon as the request leaves, and when the answer takes longer than 150 ms its label gives way to a spinner that keeps the button's size and colours until the response arrives. One Livewire action interceptor does it for the whole panel (`partials/busy-script`, on Livewire 4's `interceptAction`); buttons that bring their own `wire:loading` keep it, polls and model updates are left alone, and a row or card that carries a `wire:click` is not a button and is not touched. A click on a busy button is cancelled before it becomes a request. Nothing changes on Livewire 3.
- `node dev/busy-check.mjs` drives the demo panel in headless Chrome with the server's answers held back and checks all of it: the spinner after 150 ms, the cancelled second click, the cleared state after the answer, a `wire:confirm` button, a tab switch, a button with its own `wire:loading`, and polls that never mark anything busy.

### Ecosystem

- Cipi 5.8.5: `cipi api ip-whitelist add|remove|set|allow-all` write the list atomically and explain a read-only `/etc/cipi` instead of the `mv: inter-device move failed … Read-only file system` the IP tab showed; they also stop looking the server's public IP up (a `curl` of up to 5 seconds) when the panel calls them, so the tab answers faster.

## [4.1.0] — 2026-10-29

From the field: a push to the repository deploys through the webhook, and the panel showed nothing of it — no sign that a deploy was running, nothing when it ended, the ledger updated only when the tab was next opened. Someone looking at the app while a colleague's commit went live had no way to know. Cipi 5.8.4 adds `cipi deploy <app> --status`, which says whether a deploy is running right now — whoever started it — and cipi/api 1.37.0 exposes it; the panel now follows every deploy with it. Three smaller things from the same report: the app page had no link to its own server, the audit table had no way to the log of a deploy, and a post-deploy healthcheck took a user by surprise.

### Added

- **A deploy in progress is shown, whoever started it.** App detail polls `GET /api/apps/{name}/deploy/status` (cipi/api 1.37+, Cipi 5.8.4+; every 10 seconds, every 3 while something is on) and shows a banner under the header on every tab: *Deploying — started by a Git push* (or the command line, the panel, a rollback, cipi/agent), the branch, how long it has been running, which phase — Deployer building the release, with the release that stays live until then, or the post-deploy steps, cipi.yml and the healthcheck once the new release is live — and the last lines of the deploy log, live, in a collapsible terminal. A push the webhook accepted and the per-minute cron has not started yet shows as *Deploy queued*. While a deploy runs the Deploy buttons are off (Deployer's lock would refuse them anyway) and the Deploy tab's audit table opens with an *in progress* row. **When the run ends, a toast says how it went** — *Deploy by a Git push finished in 1m35s: release 63 is live*, or failed with the release still live — and the page reloads exactly as after one of its own jobs: the app, the ledger, the tab in view, the Logs tab. A deploy the panel itself started is reported once, by its job. A run that never wrote its end banner — a reboot, a killed process — is a warning with the Unlock action. An older API (no route) or an older Cipi (503) turns the feature off quietly: nothing is shown, nothing is polled.
- **The log of each deploy, from the audit table.** Every row has a Log action that opens that deploy's lines of the deploy log in a modal — from its start banner to the post-deploy steps, cipi.yml apply and healthcheck verdict that followed its end banner. The panel reads the last 1000 lines of the log, and the 1000 before them when the deploy is not in the first page; an older one says so and gives the `cipi deploy <app> --log=5000` to run on the server. `CipiGui\Support\DeployLog::sections()` delimits the deploys a log holds, `matchIndexes()` joins them to the ledger as the Took column already did, `slice()` cuts one out.
- **A link to the server** from the app page: next to the domain in the header, and *Server: <name>* in the Actions menu, both to the server's own page. The eyebrow still goes to the apps of that server.

### Changed

- **The HTTP healthcheck card says what enabling it means**: probed every 5 minutes *and right after every deploy*, with the deploy's verdict reporting it — a user who turned it on expecting a periodic check found a *Healthcheck FAILED* in the next deploy's log. Under the URL: Laravel answers `/up` only with the health route on (`bootstrap/app.php`: `health: '/up'`), otherwise the check gets a 404. The server page's healthcheck table says the same.
- The demo API (`dev/demo`) answers `GET /apps/{name}/deploy/status`: running while a demo deploy or rollback job of the app is in flight, idle with the last run otherwise.

## [4.0.2] — 2026-10-28

### Added

- **Single sign-on over OpenID Connect**, opt-in — "Sign in with Microsoft Entra ID" (or Google Workspace, Okta, Keycloak, Authentik: anything that speaks OIDC) on the login page, next to the password form or instead of it. The panel runs the authorization-code flow with PKCE against the provider's discovery document (`<issuer>/.well-known/openid-configuration`, cached for an hour), exchanges the code server-side and reads the identity from the **userinfo endpoint** — a server-to-server call over TLS — after checking the ID token's nonce, audience and issuer; no JWT library, no new dependency (`CipiGui\Services\OidcClient`, `SsoController`). Who gets in: the account already linked to the identity (`users.sso_subject`, new column), else the account with the same email, linked on first sign-in (an email linked to another identity is refused), else — only when the email's domain is in `CIPI_GUI_SSO_DOMAINS` — a new **user** with no access, for an admin to grant in Team; anyone else is told to ask for an invite link. An email the provider marks unverified is refused, and `preferred_username` is never taken as an email. **The identity provider is the authority for MFA**: after SSO the panel's own 2FA step is not asked for. Configured from the server, where the panel's `.env` is written: `cipi gui sso set --issuer=… --client-id=… --client-secret=…` (`CIPI_GUI_SSO_ISSUER`, `CIPI_GUI_SSO_CLIENT_ID`, `CIPI_GUI_SSO_CLIENT_SECRET`; optional `CIPI_GUI_SSO_LABEL`, `CIPI_GUI_SSO_DOMAINS`, `CIPI_GUI_SSO_SCOPES` — default `openid email profile`), `cipi gui sso only on|off` turns password sign-in off or back on for everyone (`CIPI_GUI_SSO_ONLY`; `cipi gui reset-user` on the server stays the break-glass), `cipi gui sso status`, `cipi gui sso disable` — Cipi 5.8.2+; on an older server the same keys go into the panel's `.env` by hand. The redirect URI to register at the provider is `{APP_URL}/auth/sso/callback` (routes `/auth/sso` and `/auth/sso/callback`, 404 while SSO is off). Settings → Panel shows the state read-only — provider, SSO-only, auto-provisioned domains, the redirect URI — and Team marks SSO-linked accounts. `cipi gui update` runs the migration.

### Fixed

- **The header's server switcher did not show a server just added** — nor one renamed, removed, enabled or disabled, nor a test that changed its state (the dot) — until the page was reloaded; in fleet view the same went for the sidebar's entry per server. Both were plain partials of the layout, outside every Livewire component. They are now components of their own (`cipi-gui.header`, `cipi-gui.nav`) that re-render on the `servers-changed` event the Connections page dispatches after every such change; the markup is the same.
- **The name in the header** did not follow Settings → Profile until a reload; the header re-renders on `profile-changed`.
- **A job closed with "Run in background" was forgotten**: polling stopped with the overlay, so the list, card or tab behind it never learned that the job had finished. The job is now polled on while hidden; when it finishes the page reloads its data and shows the usual toast, and the overlay comes back only when a toast cannot carry the outcome — the job failed, or it returned one-time credentials (a database password, a new app's SSH access).
- **A failed job left the page as it was** on Apps, Databases and the Server page, although a create, delete, install or restart may have changed the server partway. They now reload what they show after a failed job, as after a completed one.
- **App → Deploy kept an old ledger** when a deploy was started from the header while another tab was open: the tab had its audit cached and did not read it again. Every finished job — completed or failed, the ledger records failed deploys too — invalidates it: the Deploy tab reloads it when open and reads it again when next opened.
- **App → Logs** did not refresh after a deploy or a command run from the same page; the log viewer reloads when a job of the app finishes.
- **App → Deploy, the By column** was empty for every deploy the panel or a Git push started: it printed only the login user root could establish (an SSH session), and read the actor an app reports under keys that do not exist. It now shows that user when there is one, otherwise the actor the app's own code reported (the pusher of a webhook, an MCP client), marked as reported and with its source, and "—" only when nothing is known.
- **Connections → Create a token on the server** showed two lines (`$ cipi api`, then the token command) and the terminal's Copy button copied both with their `$ ` prompts. One line now, and Copy (and MD) give the command alone, ready to paste.

### Changed

- **Connections**: whenever a connection test succeeds, the panel makes sure the address it calls the API from (the `client_ip` the server reports) is on that server's API IP whitelist (`cipi api ip-whitelist`), adding it when missing, so restricting the list later never locks the panel out; the test result says when it did. An API that cannot answer (older release, token without `ip-whitelist-manage`) leaves the test result as it is. The form's "IP address" is now labelled "Server IP" with a hint: it is the address shown in the list, not an access rule.

## [4.0.1] — 2026-10-27

### Fixed

- **A deploy that published and whose command then failed** is told apart from a failed deploy. Cipi before 5.8.1 exited 1 after every successful deploy started from the API, so the job overlay showed **Failed** with `✓ Deploy completed` quoted as the error and the Git-key hints under it. When the output says the release went live (`Successfully deployed!`), the overlay now says so as a warning, quotes the post-deploy error or the exit code, lists what to check (the post-deploy steps of cipi.yml, the deploy log, `cipi self-update` on a server before 5.8.1), and the Deploy tab reloads its audit so the new release shows. The job keeps the status the API reports.

## [4.0.0] — 2026-10-27

Two things change for everyone who signs in, hence the major version: the panel has **roles** (admins and users with granted access) and a **fleet view** across every server, both set from Settings. Existing accounts become admins when the migration runs (`cipi gui update` runs it); nothing else is needed. Everything works with cipi/api 1.31+; deploy times need **Cipi 5.6.0+** on the server. The **environment** label needs **cipi/api 1.36.0+** (and Cipi 5.8.0+) to be stored and to pick `cipi-<env>.yml`; older servers ignore the field and the panel shows every app as production — nothing else changes for them.

### Added

- **Environment label** on apps (`env`): `production` by default, or `staging`, `development`, `testing` or any word of up to 32 lowercase letters, digits, `-` and `_` (`CipiGui\Support\AppEnv`, the API's own rule). Deploys read `cipi-<env>.yml` at the root of the release before `cipi.yml`.
- **Create app** — an Environment field with the usual labels suggested (a datalist; anything matching the rule is accepted), sent as `env` on `POST /api/apps`. A non-default label counts as a draft when the dialog is closed.
- **App → Overview → Configuration** — the same field, pre-filled; sent on `PUT /api/apps/{name}` only when it changed, like every other field. The Details card names the environment and the files a deploy reads.
- **Badges** — the environment of every app in the Apps list (fleet view and single server, desktop and phone) and in the app page header: production muted, anything else highlighted so a staging app stands out. The label is searchable in the list.
- **App → cipi.yml** — says which environment the plan is for and which file the server reads first (`cipi-staging.yml`, then `cipi.yml`), from the `env` the endpoint returns next to `file` (API 1.36+; the app's label on older servers). The help text mentions `deploy.branch`, the branch the app deploys from, among what the file can set — and what auto-apply hands to whoever can commit.
- Demo API 1.36: `env` on app create (validated, 422 when it does not match), on app edit, in app objects and in the cipi.yml plan; the staging server's apps are `staging` and `shopstg` ships a `cipi-staging.yml`. `./dev/demo.sh --reset` once to pick them up in an existing demo state.
- **Roles and granted access** — every account is an *admin* (sees and does everything: connections, API tokens, the team, the panel settings) or a *user* with what an admin granted: a level on whole servers — **View** (the server page read-only, its apps and databases listed, apps opened read-only) or **Manage** (everything on that server, apps included) — and abilities on single apps: **View, Deploy, Edit, Environment** (.env and Composer auth.json), **Logs, Commands** (Artisan and whitelisted commands) and **Delete**. Pages, tabs, buttons and actions follow the grants; a refused action says so. Tables `cipi_server_grants`, `cipi_app_grants`; column `users.role` (`CipiGui\Services\Access`).
- **Team** (admins): the accounts with role, 2FA and a summary of their access; edit anyone's role and grants; remove accounts. An admin cannot take the admin role from themselves or remove their own account, so a panel always keeps one.
- **Invite links** — Team → Invite picks the role and the grants and gives a link to copy (`/invite/{token}`): whoever opens it creates the account with that access. One account per link, links expire after 7 days, pending ones can be revoked. Nothing is emailed.
- **Settings → Panel** (admins, for everyone): **Fleet view** on by default — Apps and Databases list every connected server in one place, with a server column, a server filter and search by server; no server switcher in the header. Off, the panel works as before: one server at a time, picked from the header. And how the **Server page** is reached in fleet view: one sidebar entry per server (default) or a single entry with a picker on the page. Table `cipi_settings` (`CipiGui\Support\Panel`).
- Apps and Databases in fleet view fetch every server concurrently (`CipiApiClient::getForMany`, like the dashboard). A server that does not answer is reported above the list, with the reason, without hiding the others. `?server=` narrows a list to one server — the Dashboard cards, the Server page and the app pages' breadcrumb link there. The pages paint first and load after (`wire:init`).
- Row actions run on the row's server, and job titles say which one ("Deploy shop on fra1") when more than one is in view. The create dialogs (app, database) have a server picker among the servers the user manages; PHP versions, database engines and Node runtimes are the chosen server's.
- **Deploy time** on App → Deploy: the audit table has a **Took** column, and the Deploy card says how long the last deploy took and the average over the loaded ledger. Cipi 5.6+ ends every deploy in the deploy log with `===== deploy OK  app=x release=N duration=54s exit=0`; the panel reads the most recent 1000 lines of `GET /api/apps/{name}/logs?type=deploy` with the ledger and joins them by release (`CipiGui\Support\DeployLog`). A failed deploy's banner names the release that stayed live, so it is matched to the release the ledger shows as live just before it; every banner is used once, newest first. Deploys older than the log, and servers before 5.6, show "—" with a note on what is needed.
- **Click to copy an IP** on the Dashboard cards, the Connections table, and the Server page header and System card (`x-cipi::copyable`).
- Demo API: the deploy log of every app is derived from its ledger, with the Cipi 5.6 banners, so Took and the deploy times show on the demo (no reset needed).
- `dev/screenshots.mjs` takes the README screenshots on the demo (headless Chrome over the DevTools protocol, no dependencies).

### Changed

- Dialogs with a form — create app, create or restore a database, add or edit a connection, invite, edit access — no longer close on a click outside them; Cancel, the X and Escape do. The create-app form keeps what was typed when it is closed, until the app is created or the form is cleared from the dialog; after a failed create job the draft stays too, so a refused name or domain can be fixed and resent.
- Sidebar in fleet view: Dashboard, Apps and Databases under **Fleet**, the servers under **Servers**, then Connections and Team (admins) and Settings. With fleet view off: the sections of 3.x.
- Switching server from the header (fleet view off) on an app page opens that server's apps (`/apps?server=`); on a list, a fleet-wide list stays fleet-wide and one narrowed to the old server is narrowed to the new one.
- App changes remembered in the session between the app page and the list are keyed by server as well as name, so the same app name on two servers no longer shares them.
- An app the API answers without a body is reported as not found instead of a broken page.
- `cipi:seed-gui-user` creates and resets the admin with the admin role.

## [3.3.0] — 2026-10-22

Aligned with Cipi API 1.35 / Cipi 5.6.4: cipi.yml from the panel. Needs **cipi/api ≥ 1.35.0** and **Cipi ≥ 5.6.4** on the server (5.6.4 adds the `--json` outputs the API reads, and is also the release where auto-apply works on Git webhook deploys), plus the new token abilities `yml-view` and `yml-manage`, which existing tokens do not get automatically. Older servers and narrower tokens get an explanation on the tab instead.

### Added

- **App → cipi.yml** — the `cipi.yml` of the live release next to what this server has now, from `GET /api/apps/{name}/yml` (`cipi yml plan --json`): the file path (or that the release has none, with the `cipi yml generate` command to start one), whether it is valid with the parser's errors and warnings, the plan — every change `apply` would make by its summary, the blockers that stop it, the after-deploy notes — and the in-sync state.
- **Apply now** (`POST /api/apps/{name}/yml/apply`, job `app-yml-apply`) runs in the job overlay like a deploy; the result shows the outcome — applied, unchanged, partial with the changes that failed, blocked with what blocks it, invalid with the errors, no file — stays on the tab after the overlay closes, and the plan is reloaded. A partial, blocked or invalid apply fails the job but still shows its result. The button is disabled without a file, with an invalid file, while blockers remain and when everything is in sync.
- **Auto-apply** on and off (`POST /api/apps/{name}/yml/auto/enable` and `…/disable`): apply cipi.yml after every successful deploy — CLI, panel and Git webhook. Turning it on asks for confirmation and says what it means: anyone who can commit to the repository can then change the app's aliases, PHP settings, limits, workers, deploy recipe, scheduled commands, databases and backup schedule (for Node apps also mode, version, build and start). A missing sudo rule for webhook deploys is flagged.
- `yml-view` and `yml-manage` in the token command on Connections (`token_abilities`). A 403 on the tab names the missing ability; a 404 or 503 says the server needs Cipi 5.6.4+ and cipi/api 1.35+, with the server's own message when there is one.
- Demo API 1.35: `GET /api/apps/{name}/yml`, apply and auto on/off, with plans for six apps — pending changes (shop, shopstg), in sync (shopapi), blocked by a missing Node major (console), invalid (launch), and a change that fails so the apply ends partial (bakery); the other apps have no file. `./dev/demo.sh --reset` once to pick them up in an existing demo state.

## [3.2.0] — 2026-10-15

Aligned with Cipi API 1.34 / Cipi 5.6.0: build command at creation and the repository access check. Both need **cipi/api ≥ 1.34.0** and **Cipi ≥ 5.6.0** on the server; older servers ignore the field and send no check, and the panel shows nothing extra.

### Added

- **Build command when creating a Laravel app** (FPM and Octane): optional, placeholder `npm ci && npm run build`, sent as `node_build` on `POST /api/apps` only when filled in. Cipi runs it inside every deploy, after `composer install` and before the release goes live — the same setting as the asset build under Deploy → Deploy pipeline. Checked in the panel with the CLI's own rule before the request (`CipiGui\Support\BuildCommand`, mirroring `nodeBuildError()` in cipi/api): starts with npm, npx, yarn, pnpm, bun or node, `&&` and `;` allowed, no pipes, redirects, backticks or `$( )`, 200 characters at most. Not shown for custom and Node apps (Node apps keep their own build field).
- **Repository access in the job overlay** — after app create, and after app edit when the repository or branch changed, the `repository_access` of the job result: reachable (with the branch), reachable without the branch, or refused, with the warning that the first deploy fails until it is fixed, the line Git printed and Cipi's fix (e.g. `cipi git github-token <token> && cipi git refresh myapp`) with a copy button — the API cannot save Git tokens, so the fix runs on the server over SSH. Absent on older servers and on apps without a repository.
- The `build` of the app-create result (the Laravel asset build or the Node build command) is shown in the overlay.
- Demo API 1.34: `node_build` on app create (same validation, 422 on custom and Node apps), `build` and `repository_access` in app-create results and in app-edit results when the repository or branch changes (a repository path containing `private` is refused, an unusual branch name is missing). New demo apps no longer get an asset build unless one is given.

### Changed

- The asset build under **Deploy → Deploy pipeline** is checked with the same rule before saving (it was only limited to 500 characters, and the CLI refused the rest on save).

## [3.1.0] — 2026-10-09

Aligned with Cipi API 1.33: disk usage.

### Added

- **Server → Disk** — who is filling the disk, the figures of `cipi disk` and `cipi disk db`: the filesystem `/home` is on, every app largest first with files, database, total, share of the disk and its soft limit (apps over the limit or past 90% of it are flagged, like the monitor's `app_disk` check), the all-apps and everything-else totals, and every database per engine — MariaDB and PostgreSQL in MB, Valkey databases with keys and memory, Meilisearch indexes with documents. Reads `GET /api/disk` and `GET /api/disk/dbs` (API 1.33+; Cipi 5.5.2+ for the API sudoers) and shows "not available" on older servers. The server measures sizes when the tab opens, so these two requests get their own timeout (`http_disk_timeout`, `CIPI_GUI_HTTP_DISK_TIMEOUT`, default 180 s).
- The Overview resources card and the Databases tab link to the Disk tab instead of pointing at the host command.
- `disk-view` in the token command on Connections (`token_abilities`).
- Demo API 1.33: `/api/disk` and `/api/disk/dbs` with fixtures for the three servers (`./dev/demo.sh --reset` once to pick them up in an existing demo state).

### Changed

- `CipiApiClient` requests accept a per-call timeout.

## [3.0.0] — 2026-10-07

A redesign of the whole panel around the Cipi "paper" design system, aligned with Cipi API 1.31.

### Added

- **Global server switcher** in the header: pick the current server from any page; app links carry `?server=` so they can be shared and bookmarked.
- **Dashboard** loads after the first paint and queries every server concurrently (`Http::pool`), with a fleet summary (servers online, apps, services, Cipi versions) and per-server CPU / memory / disk thresholds.
- **Connections**: edit a server, rotate its token, disable or enable it, test it, and a ready-to-copy `cipi api token create` command with the 44 abilities of API 1.31.
- **Apps**: type filter, search, deploy and suspend from the list, a phone layout, and a create dialog with a type picker and the same Node framework presets as `cipi app create --node`.
- **One-time credentials** after app create, database create, password rotation and webhook rotation are listed with reveal and copy buttons instead of being buried in CLI output.
- **App detail**: header with status, runtime and quick actions; tabs bound to the URL (`?tab=deploy`); Node runtime card; typed confirmation before deleting.
- **Deploy audit** shows sequence, relative time, event, release and commit, origin and trigger, operator, IP and claim notes, with a period selector.
- **Environment editor**: masked secrets with reveal, key filter, highlighted changes, unsaved-change counter and discard.
- **Databases**: backup and restore (API endpoints that were not exposed before), engine summary and filter, search.
- **Server** page: new Overview (system, resources, attention list, services, PHP-FPM) and **Health** tab (`GET /api/health`); each section reports "not available" on its own instead of hiding the whole page.
- **Settings**: profile, password change (same policy as the `cipi gui` installer, other sessions signed out), redesigned 2FA setup, version information.
- Demo environment: `dev/demo.sh` and `dev/demo/api`, a stateful stand-in for `cipi api` 1.31 used for development and documentation screenshots.
- Test suite (Orchestra Testbench + PHPUnit) and a CI matrix for PHP 8.3–8.5, Laravel 12/13 and Livewire 3/4.

### Changed

- New theme: lime "signal" accent, Space Grotesk headings, complete utility layer (several layout classes used by the views were missing before, so grids collapsed to one column and the menu button showed on desktop), light and dark themes, reduced-motion support.
- Reusable Blade components (`<x-cipi::icon>`, `page-header`, `alert`, `modal`, `empty`, `copy`, `secret`).
- Job overlay with elapsed time, job type and colour-coded output; terminals copy as text or Markdown.
- Livewire `^3.6 || ^4.0`, `pragmarx/google2fa` `^8.0 || ^9.0`, Laravel 12 or 13.
- The package no longer depends on host classes (`App\Models\User`, `App\Http\Controllers\Controller`); the user model comes from `auth.providers.users.model`.
- `cipi:seed-gui-user` hashes passwords explicitly; `cipi:gui-version` prints package, Laravel and Livewire versions and migration checks.

### Fixed

- Custom PHP apps were listed as Laravel: `GET /api/apps` does not return `custom`, so the type is now derived from `engine` and `node` (reliable since Cipi 4.8).
- 404/409/422 answers no longer mark a server as broken; only connection errors, 401, IP-whitelist 403 and 5xx do.
- Monitor checks in `warn` state were shown as failures.
- The API client no longer writes to the database on every request.
- `dev/setup.sh` could fail to seed the admin right after clearing caches.

### Removed

- The unused `JobMonitor` component and the per-page server selectors (replaced by the header switcher).
- `stubs/cipi-cli/` — `cipi gui` lives in [cipi-sh/cipi](https://github.com/cipi-sh/cipi/blob/master/lib/gui.sh); see `docs/CIPI_CLI.md`.
