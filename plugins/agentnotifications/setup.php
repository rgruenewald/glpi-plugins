<?php

declare(strict_types=1);

use Glpi\Plugin\Hooks;
use GlpiPlugin\Agentnotifications\Notifications;
use GlpiPlugin\Agentnotifications\Settings;

function plugin_version_agentnotifications(): array
{
    return [
        'name' => 'Agent Notifications',
        'version' => '0.1.0', // x-release-please-version
        'author' => 'Agent Notifications contributors',
        'license' => 'GPLv3+',
        'requirements' => ['glpi' => ['min' => '12.0.0', 'max' => '12.0.99']],
    ];
}

function plugin_init_agentnotifications(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['csrf_compliant']['agentnotifications'] = true;
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['agentnotifications'] = 'front/config.php';
    }
    if (Settings::enabled('notifications')) {
        Notifications::register();
    }
}

function plugin_agentnotifications_check_prerequisites(): bool
{
    return version_compare(GLPI_VERSION, '12.0.0', '>=') && version_compare(GLPI_VERSION, '12.1.0', '<');
}

function plugin_agentnotifications_check_config(bool $verbose = false): bool
{
    return true;
}
