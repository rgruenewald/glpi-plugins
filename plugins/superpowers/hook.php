<?php

declare(strict_types=1);

use GlpiPlugin\Superpowers\Notifications;
use GlpiPlugin\Superpowers\Settings;

function plugin_superpowers_install(): bool
{
    Notifications::install();
    return true;
}

function plugin_superpowers_uninstall(): bool
{
    Notifications::uninstall();
    Config::deleteConfigurationValues(Settings::CONTEXT, ['settings']);
    return true;
}
