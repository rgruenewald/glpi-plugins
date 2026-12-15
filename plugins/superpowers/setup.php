<?php

declare(strict_types=1);

use Glpi\Plugin\Hooks;
use GlpiPlugin\Superpowers\Board;
use GlpiPlugin\Superpowers\Notifications;
use GlpiPlugin\Superpowers\Settings;

function plugin_version_superpowers(): array
{
    return [
        'name' => 'GLPI Superpowers',
        'version' => '0.1.0', // x-release-please-version
        'author' => 'GLPI Superpowers contributors',
        'license' => 'GPLv3+',
        'requirements' => ['glpi' => ['min' => '12.0.0', 'max' => '12.0.99']],
    ];
}

function plugin_init_superpowers(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['csrf_compliant']['superpowers'] = true;
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['superpowers'] = 'front/config.php';
    }
    if (Settings::enabled('notifications')) {
        Notifications::register();
    }
    if (Settings::enabled('navigation') || Settings::enabled('overview') || Settings::enabled('details')) {
        Board::register();
    }
    if (Settings::enabled('knowledge') && in_array(basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? ''),
        ['knowbaseitem.form.php', 'helpdesk.faq.php'], true)) {
        $PLUGIN_HOOKS[Hooks::ADD_CSS]['superpowers'][] = 'css/knowledge.css';
    }
}

function plugin_superpowers_check_prerequisites(): bool
{
    return version_compare(GLPI_VERSION, '12.0.0', '>=') && version_compare(GLPI_VERSION, '12.1.0', '<');
}

function plugin_superpowers_check_config(bool $verbose = false): bool
{
    return true;
}
