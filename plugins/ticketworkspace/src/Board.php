<?php

declare(strict_types=1);

namespace GlpiPlugin\Ticketworkspace;

use Glpi\Plugin\Hooks;
use SavedSearch;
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

        $agent = self::agent();
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $front = rtrim($CFG_GLPI['root_doc'], '/') . '/front/';
        if (Settings::enabled('navigation')) {
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['ticketworkspace'][] = 'js/logo.js';
            if ($agent) {
                self::assets('navigation');
                if ($path === $front . 'central.php' && Settings::get('landing') === '1') {
                    $PLUGIN_HOOKS[Hooks::POST_INIT]['ticketworkspace'] = [self::class, 'land'];
                }
            }
        }

        $list = $path === $front . 'ticket.php';
        $form = $path === $front . 'ticket.form.php';
        if (($list || $form) && Settings::enabled('overview')) {
            $context = [
                'agent' => $agent,
                'user' => (int) Session::getLoginUserID(),
                'groups' => self::searches()['groups'] ?? [],
            ];
            if ($list) {
                $context += self::entities();
            }
            $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['ticketworkspace'][] = [
                'tag' => 'meta',
                'properties' => [
                    'name' => 'ticketworkspace-overview',
                    'content' => json_encode($context, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
                ],
            ];
            self::assets('overview');
        }
        if ($form && $agent && Settings::enabled('details') && self::positiveId($_GET['id'] ?? null)) {
            self::assets('details');
        }
    }

    private static function assets(string $module): void
    {
        global $PLUGIN_HOOKS;

        $PLUGIN_HOOKS[Hooks::ADD_CSS]['ticketworkspace'][] = "css/$module.css";
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['ticketworkspace'][] = "js/$module.js";
    }

    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }
        return (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    private static function agent(): bool
    {
        $profile = self::positiveId($_SESSION['glpiactiveprofile']['id'] ?? null);
        return $profile && in_array((string) $profile, array_map('trim', explode(',', Settings::get('agent_profiles'))), true);
    }

    private static function searches(): array
    {
        $config = json_decode(Settings::get('searches'), true);
        return is_array($config) ? $config : [];
    }

    // Registered only on the central landing page. Never intercept forms or deep links.
    public static function land(): void
    {
        $url = self::landingUrl();
        if ($url !== null) {
            // POST_INIT runs before the HTTP kernel can catch Html::redirect().
            header('Location: ' . $url, true, 302);
            exit;
        }
    }

    public static function landingUrl(): ?string
    {
        global $CFG_GLPI;

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || $_GET || !empty($_SESSION['ticketworkspace_landed'])) {
            return null;
        }
        $target = '/front/ticket.php';
        $id = self::positiveId(self::searches()['landing'] ?? null);
        if ($id) {
            $search = new SavedSearch();
            if ($search->can($id, READ) && $search->fields['itemtype'] === Ticket::class) {
                $target = '/front/savedsearch.php?action=load&id=' . $id;
            }
        }
        $_SESSION['ticketworkspace_landed'] = true;
        return rtrim($CFG_GLPI['root_doc'], '/') . $target;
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
        $name = $all ? sprintf(__('All entities (%d)', 'ticketworkspace'), count($active))
            : getTreeLeafValueName('glpi_entities', Session::getActiveEntity());
        if (!$all && Session::getIsActiveEntityRecursive()) {
            $name .= ' + ' . __('Child entities', 'ticketworkspace');
        }
        return ['multiple' => $multiple, 'all' => $all, 'entity' => $name];
    }
}
