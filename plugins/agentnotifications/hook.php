<?php

declare(strict_types=1);

use GlpiPlugin\Agentnotifications\Notifications;
use GlpiPlugin\Agentnotifications\Settings;

function plugin_agentnotifications_install(): bool
{
    Notifications::install();
    return true;
}

function plugin_agentnotifications_uninstall(): bool
{
    Notifications::uninstall();
    Config::deleteConfigurationValues(Settings::CONTEXT, ['settings']);
    return true;
}
