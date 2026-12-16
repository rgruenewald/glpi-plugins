#!/usr/bin/env bash
# Disposable GLPI 12 package integration. No shared dev volumes or external SMTP.
set -euo pipefail
cd "$(dirname "$0")/../.."
mkdir -p .cache
work=$(mktemp -d "$PWD/.cache/superpowers-test-XXXXXX")
export SP_PACKAGES="$work/plugins"
mkdir "$SP_PACKAGES"
# Base compose interpolation precedes !override; only the overlay mounts plugins.
export RELEASE_PLUGIN_DIR="$SP_PACKAGES" RELEASE_FIXTURE_DIR="$PWD/docker/glpi"
export RELEASE_HTTP_PORT=${SP_HTTP_PORT:-18763} RELEASE_MAIL_PORT=${SP_MAIL_PORT:-18764}
source scripts/toolchain.env
export RELEASE_GLPI_VERSION="$GLPI_PRIMARY" RELEASE_GLPI_SHA256="$GLPI_PRIMARY_SHA256"
dc() {
    docker --context "${RELEASE_DOCKER_CONTEXT:-${SUPERPOWERS_DOCKER_CONTEXT:-rootless}}" compose --env-file /dev/null -p "superpowers-test-$$" \
        -f scripts/release/compose.yml -f scripts/integration/compose.yml "$@"
}
cleanup() {
    dc down --volumes --rmi local >"$work/cleanup.log" 2>&1 || { echo "Check cleanup: $work" >&2; exit 1; }
    rm -rf -- "$work"
}
php() { dc exec -T --user www-data glpi php "$@"; }
plugin() { local op=$1; shift; php bin/console --no-interaction "plugin:$op" "$@"; }
lifecycle() { php -- "$@" < scripts/release/lifecycle.php; }
install() {
    plugin install "$1" --username=glpi
    plugin activate "$1"
}
ui() { node scripts/integration/ui.cjs "$1"; }
queue() { php /opt/suite/queue.php "$1"; }

dc config -q >/dev/null 2>&1
trap cleanup EXIT
source scripts/release/extract.sh
if [[ $# == 0 ]]; then
    RELEASE_ASSET_DIR="$work/mail"
    unset RELEASE_ARCHIVE_HASHES
    python3 scripts/release/release.py build --out "$RELEASE_ASSET_DIR"
elif [[ $* != --ci ]]; then
    echo "Usage: $0 [--ci]" >&2
    exit 2
else
    test -s "${RELEASE_ARCHIVE_HASHES:?CI archive hashes required}"
fi
python3 scripts/release/release.py verify --out "$RELEASE_ASSET_DIR"
extract_package "$RELEASE_ASSET_DIR/superpowers-$(<plugins/superpowers/VERSION).tar.gz" "$SP_PACKAGES"
dc up -d --build --wait --wait-timeout 120 >"$work/start.log" 2>&1 || { echo 'Disposable stack startup failed' >&2; exit 1; }
install superpowers
lifecycle superpowers:active
php -- seed < plugins/superpowers/tests/upgrade.php
plugin deactivate superpowers
plugin install superpowers --username=glpi --force
plugin activate superpowers
php -- verify < plugins/superpowers/tests/upgrade.php
plugin deactivate superpowers
plugin uninstall superpowers
lifecycle superpowers:uninstalled
plugin install superpowers --username=glpi
php -- seed < scripts/integration/legacy.php
php plugins/superpowers/bin/migrate.php check
php plugins/superpowers/bin/migrate.php import --offline
php plugins/superpowers/bin/migrate.php import --offline
php -- verify < scripts/integration/legacy.php
plugin activate superpowers
SP_FIXTURE=$(php /opt/suite/fixture.php)
export SP_FIXTURE
ui on
queue off
ui both
ui fallback
php /opt/suite/fixture.php standard
ui both
ui fallback
ui disable
queue enable
queue on
ui preferences
plugin deactivate superpowers
lifecycle superpowers:disabled
ui off
plugin activate superpowers
queue on
plugin deactivate superpowers
plugin uninstall superpowers
lifecycle superpowers:uninstalled
echo 'Packaged Superpowers integration OK'
