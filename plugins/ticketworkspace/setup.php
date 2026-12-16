<?php

declare(strict_types=1);

use Glpi\Plugin\Hooks;
use GlpiPlugin\Ticketworkspace\Board;
use GlpiPlugin\Ticketworkspace\Settings;

function plugin_version_ticketworkspace(): array
{
    return [
        'name' => 'Ticket Workspace',
        'version' => '0.1.0', // x-release-please-version
        'author' => 'Ticket Workspace contributors',
        'license' => 'GPLv3+',
        'requirements' => ['glpi' => ['min' => '12.0.0', 'max' => '12.0.99']],
    ];
}

function plugin_init_ticketworkspace(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['csrf_compliant']['ticketworkspace'] = true;
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['ticketworkspace'] = 'front/config.php';
    }
    if (Settings::enabled('navigation') || Settings::enabled('overview') || Settings::enabled('details')) {
        Board::register();
    }
}

function plugin_ticketworkspace_check_prerequisites(): bool
{
    return version_compare(GLPI_VERSION, '12.0.0', '>=') && version_compare(GLPI_VERSION, '12.1.0', '<');
}

function plugin_ticketworkspace_check_config(bool $verbose = false): bool
{
    return true;
}
