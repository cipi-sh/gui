#!/usr/bin/env bash
# Local development host for cipi/gui (macOS/Linux).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
HOST="${ROOT}/dev/host"
PKG="${ROOT}"

echo "==> Cipi GUI — local dev setup"
echo "    Package: ${PKG}"
echo "    Host:    ${HOST}"

if ! command -v composer >/dev/null 2>&1; then
    echo "Error: composer not found." >&2
    exit 1
fi

if ! command -v php >/dev/null 2>&1; then
    echo "Error: php not found." >&2
    exit 1
fi

if [[ ! -f "${HOST}/artisan" ]]; then
    echo "==> Creating Laravel project..."
    rm -rf "${HOST}"
    composer create-project laravel/laravel "${HOST}" --no-interaction --prefer-dist
fi

echo "==> Linking cipi/gui from path repository..."
(cd "${HOST}" && composer config repositories.cipi-gui path "${PKG}")
(cd "${HOST}" && composer require cipi/gui:@dev --no-interaction)

echo "==> Configuring .env..."
ENV="${HOST}/.env"
if grep -q '^APP_ENV=' "${ENV}"; then
    sed -i.bak 's|^APP_ENV=.*|APP_ENV=local|' "${ENV}"
else
    echo 'APP_ENV=local' >> "${ENV}"
fi
if grep -q '^APP_DEBUG=' "${ENV}"; then
    sed -i.bak 's|^APP_DEBUG=.*|APP_DEBUG=true|' "${ENV}"
fi
sed -i.bak 's|^APP_NAME=.*|APP_NAME=Cipi|' "${ENV}"
if grep -q '^SESSION_DRIVER=' "${ENV}"; then
    sed -i.bak 's|^SESSION_DRIVER=.*|SESSION_DRIVER=file|' "${ENV}"
else
    echo 'SESSION_DRIVER=file' >> "${ENV}"
fi
rm -f "${ENV}.bak"

# Package registers routes; default welcome would conflict on GET /
echo '<?php' > "${HOST}/routes/web.php"

echo "==> Publishing config & migrating..."
(cd "${HOST}" && php artisan vendor:publish --tag=cipi-gui-config --force)
(cd "${HOST}" && php artisan migrate --force)
rm -rf "${HOST}/resources/views/vendor/cipi-gui" 2>/dev/null || true
(cd "${HOST}" && php artisan cipi:gui-refresh-theme 2>/dev/null) || (cd "${HOST}" && php artisan view:clear)

echo "==> Demo integrations hook..."
# The demo's stand-ins for the providers of the integrations (dev/demo/providers.php): loaded only
# when the host's .env says CIPI_DEMO_PROVIDERS=1 (./dev/demo.sh --providers writes it).
cat > "${HOST}/app/Providers/CipiDemoServiceProvider.php" <<'PHP'
<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class CipiDemoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $providers = dirname(base_path()).'/demo/providers.php';
        if (env('CIPI_DEMO_PROVIDERS') && is_file($providers)) {
            (require $providers)();
        }
    }
}
PHP
grep -q 'CipiDemoServiceProvider' "${HOST}/bootstrap/providers.php" || sed -i.bak 's|^\];|    App\\Providers\\CipiDemoServiceProvider::class,\n];|' "${HOST}/bootstrap/providers.php"
rm -f "${HOST}/bootstrap/providers.php.bak"

echo "==> Seeding admin user..."
(cd "${HOST}" && php artisan package:discover --ansi >/dev/null)
(cd "${HOST}" && php artisan cipi:seed-gui-user --password=admin)

echo ""
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
echo " Dev server ready."
echo ""
echo "   cd dev/host && php artisan serve"
echo "   Login: http://127.0.0.1:8000/login"
echo "   Email: admin@cipi.local  Password: admin"
echo ""
echo " Add a Cipi server under Connections (requires cipi api on target),
 or run ./dev/demo.sh for a demo fleet backed by the bundled demo API."
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
