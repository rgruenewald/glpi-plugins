<?php

declare(strict_types=1);

use GlpiPlugin\Knowledgebase\Settings;

function plugin_knowledgebase_install(): bool
{
    return true;
}

function plugin_knowledgebase_uninstall(): bool
{
    Config::deleteConfigurationValues(Settings::CONTEXT, ['settings']);
    return true;
}
