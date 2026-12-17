<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Glpi\Plugin\Hooks;
use Session;
use Ticket;

final class Board
{
    public static function register(): void
    {
        global $CFG_GLPI, $PLUGIN_HOOKS;

        if (!Session::getLoginUserID() || Session::getCurrentInterface() !== 'central' || !Ticket::canView()) {
            return;
        }

        $agent = WorkspaceSettings::allows('details');
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $front = rtrim($CFG_GLPI['root_doc'], '/') . '/front/';
        $list = $path === $front . 'ticket.php';
        $form = $path === $front . 'ticket.form.php';
        if (($list || $form) && WorkspaceSettings::enabled('overview')) {
            $context = [
                'agent' => $agent,
                'user' => (int) Session::getLoginUserID(),
                'groups' => Navigation::searches()['groups'] ?? [],
            ];
            if ($list) {
                $context += self::entities();
                $context['manageGroups'] = Session::haveRight('config', UPDATE);
                $context['sidebar'] = [
                    'compact' => WorkspaceSettings::get('sidebar_compact') !== '0',
                    'tabs' => WorkspaceSettings::get('sidebar_tabs') === '1',
                    'counts' => WorkspaceSettings::get('sidebar_counts') !== '0',
                    'filter' => WorkspaceSettings::get('sidebar_filter') ?: 'auto',
                    'width' => WorkspaceSettings::get('sidebar_width') !== '0',
                    'visibility' => WorkspaceSettings::get('sidebar_visibility') !== '0',
                ];
            }
            $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['superpowers'][] = [
                'tag' => 'meta',
                'properties' => [
                    'name' => 'ticketworkspace-overview',
                    'data-list' => $list ? '1' : '0',
                    'content' => json_encode($context, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
                ],
            ];
            self::assets('overview');
        }
        if ($form && WorkspaceSettings::enabled('details') && self::positiveId($_GET['id'] ?? null)) {
            self::assets('details');
        }
    }

    private static function assets(string $module): void
    {
        global $PLUGIN_HOOKS;

        $PLUGIN_HOOKS[Hooks::ADD_CSS]['superpowers'][] = "css/$module.css";
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['superpowers'][] = "js/$module.js";
    }

    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }
        return (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    private static function entities(): array
    {
        $active = Session::getActiveEntities();
        $all = !empty($_SESSION['glpientity_fullstructure']);
        $multiple = count($active) > 1;
        if (!$multiple && !$all) {
            foreach ($_SESSION['glpiactiveprofile']['entities'] ?? [] as $entity) {
                if ((int) $entity['id'] !== (int) Session::getActiveEntity()
                    || (!empty($entity['is_recursive']) && count(getSonsOf('glpi_entities', $entity['id'])) > 1)
                ) {
                    $multiple = true;
                    break;
                }
            }
        }
        $name = $all ? sprintf(__('All entities (%d)', 'superpowers'), count($active))
            : getTreeLeafValueName('glpi_entities', Session::getActiveEntity());
        if (!$all && Session::getIsActiveEntityRecursive()) {
            $name .= ' + ' . __('Child entities', 'superpowers');
        }
        return ['multiple' => $multiple, 'all' => $all, 'entity' => $name];
    }
}
