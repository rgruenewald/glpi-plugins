<?php

declare(strict_types=1);

use Glpi\Plugin\Hooks;
use GlpiPlugin\Knowledgebase\Settings;

function plugin_version_knowledgebase(): array
{
    return [
        'name' => 'Knowledge Base',
        'version' => '0.1.0', // x-release-please-version
        'author' => 'Knowledge Base contributors',
        'license' => 'GPLv3+',
        'requirements' => ['glpi' => ['min' => '12.0.0', 'max' => '12.0.99']],
    ];
}

function plugin_init_knowledgebase(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['csrf_compliant']['knowledgebase'] = true;
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['knowledgebase'] = 'front/config.php';
    }
    if (Settings::enabled('knowledge') && in_array(basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? ''),
        ['knowbaseitem.form.php', 'helpdesk.faq.php'], true)) {
        $PLUGIN_HOOKS[Hooks::ADD_CSS]['knowledgebase'][] = 'css/knowledge.css';
    }
}

function plugin_knowledgebase_check_prerequisites(): bool
{
    return version_compare(GLPI_VERSION, '12.0.0', '>=') && version_compare(GLPI_VERSION, '12.1.0', '<');
}

function plugin_knowledgebase_check_config(bool $verbose = false): bool
{
    return true;
}
