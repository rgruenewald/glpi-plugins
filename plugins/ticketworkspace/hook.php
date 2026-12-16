<?php

declare(strict_types=1);

use GlpiPlugin\Ticketworkspace\Settings;

function plugin_ticketworkspace_install(): bool
{
    return true;
}

function plugin_ticketworkspace_uninstall(): bool
{
    Config::deleteConfigurationValues(Settings::CONTEXT, ['settings']);
    return true;
}
