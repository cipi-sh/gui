# Local development

`dev/setup.sh` creates a Laravel host app in `dev/host` (ignored by Git) that loads `cipi/gui` from this working tree through a Composer path repository, so changes to the package show up on the next request.

## Requirements

- PHP 8.3+ and Composer 2
- SQLite (the host uses Laravel's default SQLite database)

## Setup

```bash
./dev/setup.sh
```

## Run against the demo API

```bash
./dev/demo.sh            # demo API on :8787, panel on http://127.0.0.1:8000
./dev/demo.sh --reset    # forget every change made in the demo
```

Sign in with `admin@cipi.local` / `admin` (an admin). To try a user with limited access, invite one from Team: the link opens a sign-up form.

`dev/demo/api/index.php` answers the paths, payloads and status codes of `cipi api` 1.36 — it is what the panel's screenshots are taken from:

- **Three servers** in one process: `production` (fra1), `clients` (nyc1) and `staging`. The profile comes from the first label of the host (`fra1.cipi-demo.test`) or a path prefix (`http://127.0.0.1:8787/fra1`).
- **Realistic data** (`fixtures.php`): Laravel apps on FPM and Octane, Node SPA/static/SSR apps, a custom PHP site, redirects and proxies, `.env`, deploy ledgers, healthchecks, monitor checks, Meilisearch, Zero Trust, IP whitelist, disk usage per app and per database (`cipi disk`), and a `cipi.yml` plan per app (pending changes, in sync, blocked, invalid, a change that fails on apply, no file). Every app has an environment label (`env`, API 1.36): the staging server's apps are `staging` — `shopstg` ships a `cipi-staging.yml`, which the plan names — and the others are `production`. Domains use `example.com/org/net`, IPs the RFC 5737 documentation ranges.
- **Deploy logs** follow each app's ledger: one block per audit record, closed with the banner Cipi 5.6 writes (`===== deploy OK  app=x release=N duration=54s exit=0`) that the panel reads deploy times from. A failed deploy's banner names the release that stayed live, as on a real server.
- **Async jobs** move from `pending` to `running` to `completed` in about three seconds and return CLI-like output plus the parsed `result` (credentials on app create, backup file on database backup, …). App create, and app edit with a new repository or branch, also report `repository_access` like Cipi 5.6: a repository whose path contains `private` is refused (GitHub, GitLab and Bitbucket hosts get the `cipi git <forge>-token <token> && cipi git refresh <app>` hint), a branch other than `main`, `master`, `develop`, `staging` or `production` is missing, anything else is reachable. App create accepts `node_build` for Laravel apps with the CLI's rule and stores it as the app's asset build, and `env` (app edit too) with the API's rule — 422 when it does not match. A cipi.yml apply (`app-yml-apply`) returns the `outcome` of Cipi 5.6.4 (`applied`, `unchanged`, `partial`, `blocked`, `invalid`, `no-file`): applied changes leave the plan, and a change marked to fail makes the job partial once, then goes through on the next apply.
- **Transfers** (`/sync/*`): the three servers reach each other on the addresses of their fixtures. A check says *not trusted* until the source's key is on the target — which the panel does for a server it knows — and a finished transfer copies the apps into the target, where they show up on its pages. Any other address does not answer.
- **State** is stored in `dev/demo/storage/state.json`; delete it, or use `--reset`, to start over. A state saved by an older demo has no `disk`, `yml` or `env` data: reset once after updating.

It never runs `cipi` and never touches the machine — it only exists for development, demos and documentation.

### Nicer hostnames with Laravel Herd

```bash
(cd dev/demo/api && herd link cipi-demo && herd secure cipi-demo)
CIPI_DEMO_URL='https://{profile}.cipi-demo.test' ./dev/demo.sh
```

`herd unlink cipi-demo` removes the site again.

### Re-seed only

```bash
php dev/demo/seed.php 'https://{profile}.cipi-demo.test'
```

Registers the three demo servers (ids 1–3) and resets the admin user.

## Screenshots

The images in `docs/screenshots` (and the copies on cipi.sh, `website/img/gui`) come from the demo, taken by `dev/screenshots.py` — Python 3 with Playwright (`pip install playwright pillow`) and the Chrome installed on the machine. Each shot is one part of a page — a card, a dialog, a page's head and its cards — at its own size and twice the pixels, in light and dark (`<name>-light.webp`, `<name>.webp`), so that on the site it is shown at its own size and never stretched. What each shot opens, does and frames is in `dev/screenshots_list.py`; the states the captions on cipi.sh describe (the server's domain, an SFTP destination, HTTP/3 on…) are set first, through the demo API.

The demo is the one of the screenshots: the integrations (`--providers`), the admin's passkeys and two-factor sign-in, a team and a pending invite (`--shots`), and the demo API on port 80 of real-looking hostnames, so the panel shows `fra1.example.com` and not a port:

```bash
echo '127.0.0.1 fra1.example.com nyc1.example.com staging.example.com panel.example.com' | sudo tee -a /etc/hosts
sudo env CIPI_DEMO_STATE="$PWD/dev/demo/storage/state.json" php -S 0.0.0.0:80 dev/demo/api/index.php &
CIPI_DEMO_URL='http://{profile}.example.com' ./dev/demo.sh --reset --providers --shots

export CIPI_SHOTS_URL=http://panel.example.com:8000 CIPI_SHOTS_DEMO=http://127.0.0.1
python3 dev/screenshots.py                     # every shot, into docs/screenshots
python3 dev/screenshots.py apps app-deploy     # only these
python3 dev/screenshots.py --list              # the names, with what each frames
python3 dev/screenshots.py --clips             # the whole pages the clips of cipi.sh play (dev/clips_list.py)
```

The sign-in's second step takes a code of the demo's authenticator secret, computed by the script. Some shots change the demo (an app made, a deploy, a channel edited): run them on a fresh one, and `./dev/demo.sh --reset` afterwards. `databases-none` and `clip-databases-none` need a server without a database server: start the demo API with `CIPI_DEMO_NO_DB=staging`. `CIPI_SHOTS_CHROME` points at another Chrome, `CIPI_SHOTS_OUT` at another folder. On cipi.sh, the images go to `img/gui`; with `--clips`, `clips.json` goes to `_source/clips.json` and `python3 scripts/clips.py` writes the clips from it.

Without a Chrome at hand, GitHub does it: the **screenshots** workflow (Actions → screenshots → Run workflow, on any branch; an empty list is every shot) sets the demo up on a runner, takes the shots and commits the changed files to `docs/screenshots` on that branch. A push whose commit message has `[screenshots]` — or `[screenshots mesh-join mesh-joined]` for some of them — runs it too.

## Against a real server

Run `./dev/setup.sh`, then `cd dev/host && php artisan serve`, sign in, and add the server under **Connections** with a token from `cipi api token create` (the page shows the full command).

## Tests

```bash
composer install
composer test
```

The suite uses Orchestra Testbench with an in-memory SQLite database and `Http::fake()`; it does not need `dev/host`.

## Reset the host

```bash
rm -rf dev/host
./dev/setup.sh
```
