#!/usr/bin/env bash
# Run the panel against the bundled demo API: three fictional Cipi servers with
# Laravel, Node and custom apps, databases, monitor checks, deploy audit, …
#
#   ./dev/demo.sh            # demo API on :8787, panel on :8000
#   ./dev/demo.sh --reset    # also forget every change made in the demo
#   ./dev/demo.sh --providers   # also the integrations: Cloudflare, DigitalOcean, AWS, Webdock, Sentry,
#                               # Oh Dear, Aikido, Mailgun, Brevo, Hub, Mario, IndieStats, Newsletter
#                               # answered by dev/demo/providers.php
#   ./dev/demo.sh --shots       # also what the screenshots show: the admin's passkeys and
#                               # two-factor sign-in, a team and a pending invite (dev/screenshots.py)
#   CIPI_DEMO_SLOW='/disk=6,/mailer/check=4' ./dev/demo.sh
#                               # a server that takes its time on those reads (seconds); the demo API
#                               # and the panel run four workers each (PHP_CLI_SERVER_WORKERS)
#
# With Laravel Herd you can serve the demo API on real-looking hostnames:
#   (cd dev/demo/api && herd link cipi-demo && herd secure cipi-demo)
#   CIPI_DEMO_URL='https://{profile}.cipi-demo.test' ./dev/demo.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
HOST="${ROOT}/dev/host"
API_PORT="${CIPI_DEMO_API_PORT:-8787}"
GUI_PORT="${CIPI_DEMO_GUI_PORT:-8000}"
# Not in one ${…:-…}: the brace of {profile} would close it, and a URL given would end in "}".
DEFAULT_URL="http://127.0.0.1:${API_PORT}/{profile}"
URL_PATTERN="${CIPI_DEMO_URL:-$DEFAULT_URL}"

if [[ ! -f "${HOST}/artisan" ]]; then
    "${ROOT}/dev/setup.sh"
fi

PROVIDERS=false
SHOTS=false
for arg in "$@"; do
    [[ "$arg" == "--providers" ]] && PROVIDERS=true
    [[ "$arg" == "--shots" ]] && SHOTS=true
done
ENV_FILE="${HOST}/.env"
sed -i.bak '/^CIPI_DEMO_PROVIDERS=/d' "${ENV_FILE}" && rm -f "${ENV_FILE}.bak"
[[ "${PROVIDERS}" == true ]] && echo 'CIPI_DEMO_PROVIDERS=1' >> "${ENV_FILE}"

if [[ " $* " == *" --reset "* ]]; then
    rm -f "${ROOT}/dev/demo/storage/state.json"
    echo "==> Demo state reset"
fi
mkdir -p "${ROOT}/dev/demo/storage"

echo "==> Registering demo servers (${URL_PATTERN})"
php "${ROOT}/dev/demo/seed.php" "${URL_PATTERN}" $([[ "${PROVIDERS}" == true ]] && echo --providers) $([[ "${SHOTS}" == true ]] && echo --shots)

pids=()
cleanup() { for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null || true; done; }
trap cleanup EXIT INT TERM

if [[ "${URL_PATTERN}" == http://127.0.0.1:${API_PORT}/* ]]; then
    echo "==> Demo API on http://127.0.0.1:${API_PORT}"
    PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}" php -S "127.0.0.1:${API_PORT}" "${ROOT}/dev/demo/api/index.php" >/dev/null 2>&1 &
    pids+=($!)
fi

echo "==> Panel on http://127.0.0.1:${GUI_PORT}  (admin@cipi.local / admin)"
(cd "${HOST}" && PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}" php artisan serve --host=127.0.0.1 --port="${GUI_PORT}")
