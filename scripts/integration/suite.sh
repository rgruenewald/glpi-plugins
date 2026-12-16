#!/usr/bin/env bash
# Disposable GLPI 12 package integration. No shared dev volumes or external SMTP.
set -euo pipefail
cd "$(dirname "$0")/../.."
mkdir -p .cache
work=$(mktemp -d "$PWD/.cache/superpowers-test-XXXXXX")
export SP_PACKAGES="$work/plugins"
mkdir "$SP_PACKAGES" "$work/staging"
# Base compose interpolation precedes !override; only the overlay mounts plugins.
export RELEASE_PLUGIN_DIR="$SP_PACKAGES" RELEASE_FIXTURE_DIR="$PWD/docker/glpi"
export RELEASE_HTTP_PORT=${SP_HTTP_PORT:-18763} RELEASE_MAIL_PORT=${SP_MAIL_PORT:-18764}
source scripts/toolchain.env
export RELEASE_GLPI_VERSION="$GLPI_PRIMARY" RELEASE_GLPI_SHA256="$GLPI_PRIMARY_SHA256"
dc() {
    docker --context "${RELEASE_DOCKER_CONTEXT:-${TICKETMAILER_DOCKER_CONTEXT:-rootless}}" compose --env-file /dev/null -p "superpowers-test-$$" \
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
    SUPERPOWERS_ASSET_DIR="$work/tools"
    unset RELEASE_ARCHIVE_HASHES
    python3 scripts/release/release.py build --out "$RELEASE_ASSET_DIR"
    python3 scripts/release/plugins.py build --out "$SUPERPOWERS_ASSET_DIR"
elif [[ $* != --ci ]]; then
    echo "Usage: $0 [--ci]" >&2
    exit 2
else
    test -s "${RELEASE_ARCHIVE_HASHES:?CI archive hashes required}"
fi
addons=(ticketworkspace agentnotifications knowledgebase)
for addon in "${addons[@]}"; do
    archive=$(python3 scripts/release/plugins.py verify --plugin "$addon" --out "$SUPERPOWERS_ASSET_DIR")
    extract_package "$archive" "$work/staging"
done
[[ ! -e $SP_PACKAGES/ticketmailer ]]
dc up -d --build --wait --wait-timeout 120 >"$work/start.log" 2>&1 || { echo 'Disposable stack startup failed' >&2; exit 1; }
# Only the selected package is present during each isolated lifecycle.
for addon in "${addons[@]}"; do
    mv "$work/staging/$addon" "$SP_PACKAGES/"
    install "$addon"
    lifecycle "$addon:active"
    if [[ $addon == agentnotifications ]]; then
        php -- seed < plugins/agentnotifications/tests/upgrade.php
        plugin deactivate "$addon"
        plugin install "$addon" --username=glpi --force
        plugin activate "$addon"
        php -- verify < plugins/agentnotifications/tests/upgrade.php
    fi
    plugin deactivate "$addon"
    plugin uninstall "$addon"
    lifecycle "$addon:uninstalled"
    mv "$SP_PACKAGES/$addon" "$work/staging/"
done
for addon in "${addons[@]}"; do
    mv "$work/staging/$addon" "$SP_PACKAGES/"
    install "$addon"
done
lifecycle ticketworkspace:active agentnotifications:active knowledgebase:active
SP_FIXTURE=$(php /opt/suite/fixture.php)
export SP_FIXTURE
ui on
queue off
python3 scripts/release/release.py verify --out "$RELEASE_ASSET_DIR"
extract_package "$RELEASE_ASSET_DIR/ticketmailer-$(<plugins/ticketmailer/VERSION).tar.gz" "$SP_PACKAGES"
install ticketmailer
lifecycle ticketworkspace:active agentnotifications:active knowledgebase:active ticketmailer:active
ui both
plugin deactivate ticketmailer
lifecycle ticketmailer:disabled ticketworkspace:active agentnotifications:active knowledgebase:active
ui fallback
plugin activate ticketmailer
ui disable
queue enable
queue on
ui preferences
plugin deactivate ticketworkspace
lifecycle ticketworkspace:disabled ticketmailer:active agentnotifications:active knowledgebase:active
ui off
plugin activate ticketworkspace
plugin deactivate agentnotifications
lifecycle agentnotifications:disabled ticketworkspace:active knowledgebase:active ticketmailer:active
plugin activate agentnotifications
queue on
plugin deactivate ticketmailer
plugin uninstall ticketmailer
lifecycle ticketmailer:uninstalled ticketworkspace:active agentnotifications:active knowledgebase:active
for addon in "${addons[@]}"; do
    plugin deactivate "$addon"
    lifecycle "$addon:disabled"
    plugin uninstall "$addon"
done
lifecycle ticketworkspace:uninstalled agentnotifications:uninstalled knowledgebase:uninstalled ticketmailer:uninstalled
echo 'Packaged Superpowers integration OK'
