#!/usr/bin/env bash
# Disposable GLPI 12 package integration. No shared dev volumes or external SMTP.
set -euo pipefail
cd "$(dirname "$0")/../../.."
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
    docker --context "${RELEASE_DOCKER_CONTEXT:-${TICKETMAILER_DOCKER_CONTEXT:-rootless}}" compose --env-file /dev/null -p "superpowers-test-$$" \
        -f scripts/release/compose.yml -f plugins/superpowers/tests/compose.yml "$@"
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
ui() { node plugins/superpowers/tests/ui.cjs "$1"; }
queue() { php /opt/superpowers-tests/queue.php "$1"; }

dc config -q >/dev/null 2>&1
trap cleanup EXIT
source scripts/release/extract.sh
if [[ $# == 0 ]]; then
    RELEASE_ASSET_DIR="$work/mail"
    SUPERPOWERS_ASSET_DIR="$work/tools"
    unset RELEASE_ARCHIVE_HASHES
    python3 scripts/release/release.py build --out "$RELEASE_ASSET_DIR"
    python3 scripts/release/superpowers.py build --out "$SUPERPOWERS_ASSET_DIR"
elif [[ $* != --ci ]]; then
    echo "Usage: $0 [--ci]" >&2
    exit 2
else
    test -s "${RELEASE_ARCHIVE_HASHES:?CI archive hashes required}"
fi
archive=$(python3 scripts/release/superpowers.py verify --out "$SUPERPOWERS_ASSET_DIR")
extract_package "$archive" "$SP_PACKAGES"
[[ ! -e $SP_PACKAGES/ticketmailer ]]
dc up -d --build --wait --wait-timeout 120 >"$work/start.log" 2>&1
install superpowers
lifecycle superpowers:active
SP_FIXTURE=$(php /opt/superpowers-tests/fixture.php)
export SP_FIXTURE
ui on
queue off
python3 scripts/release/release.py verify --out "$RELEASE_ASSET_DIR"
extract_package "$RELEASE_ASSET_DIR/ticketmailer-$(<plugins/ticketmailer/VERSION).tar.gz" "$SP_PACKAGES"
install ticketmailer
lifecycle superpowers:active ticketmailer:active
ui both
plugin deactivate ticketmailer
lifecycle ticketmailer:disabled superpowers:active
ui fallback
plugin activate ticketmailer
ui disable
queue enable
queue on
ui preferences
plugin deactivate superpowers
lifecycle superpowers:disabled ticketmailer:active
ui off
plugin activate superpowers
queue on
lifecycle superpowers:active ticketmailer:active
if [[ -n ${SP_LEGACY_DIR:-} ]]; then
    fixture() { php /opt/superpowers-tests/legacy.php "$1"; }
    transition() { php plugins/superpowers/bin/legacy.php agentnotifications "$1" --offline; }
    fixture prepare
    cp -R -- "$SP_LEGACY_DIR" "$SP_PACKAGES/agentnotifications"
    install agentnotifications
    fixture seed
    transition check
    for change in scope response attachments; do
        fixture "$change"
        if transition switch >"$work/rejected" 2>&1; then exit 1; fi
        grep -q 'Check legacy rule' "$work/rejected"
        fixture restore
        transition check | grep 'agentnotifications: active' >/dev/null
        echo "Rejected modified legacy rule: $change"
    done
    transition switch
    transition switch
    fixture inherit
    transition rollback
    transition rollback
    transition switch
    fixture verify
fi
plugin deactivate ticketmailer
plugin uninstall ticketmailer
lifecycle ticketmailer:uninstalled superpowers:active
plugin deactivate superpowers
lifecycle superpowers:disabled
plugin uninstall superpowers
lifecycle superpowers:uninstalled ticketmailer:uninstalled
echo 'Packaged Superpowers integration OK'
