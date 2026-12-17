<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Glpi\Plugin\Hooks;
use SavedSearch;
use SavedSearch_User;
use Session;
use Ticket;

final class Navigation
{
    public static function register(): void
    {
        global $CFG_GLPI, $PLUGIN_HOOKS;

        if (!Session::getLoginUserID() || Session::getCurrentInterface() !== 'central' || !Ticket::canView()) {
            return;
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $front = rtrim($CFG_GLPI['root_doc'], '/') . '/front/';
        if (WorkspaceSettings::effective('logo') === 'tickets' && WorkspaceSettings::allows('logo')) {
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['superpowers'][] = 'js/logo.js';
        }
        if (WorkspaceSettings::enabled('navigation')) {
            $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['superpowers'][] = [
                'tag' => 'meta',
                'properties' => ['name' => 'sp-shortcuts', 'content' => WorkspaceSettings::get('shortcuts')],
            ];
            $PLUGIN_HOOKS[Hooks::ADD_CSS]['superpowers'][] = 'css/navigation.css';
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['superpowers'][] = 'js/navigation.js';
            if (WorkspaceSettings::get('compact_header') !== '0') {
                $PLUGIN_HOOKS[Hooks::ADD_HEADER_TAG]['superpowers'][] = [
                    'tag' => 'meta',
                    'properties' => ['name' => 'superpowers-header', 'content' => Ticket::canCreate() ? 'create' : 'view'],
                ];
                $PLUGIN_HOOKS[Hooks::ADD_CSS]['superpowers'][] = 'css/header.css';
                $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['superpowers'][] = 'js/header.js';
            }
        }
        if ($path === $front . 'central.php' && WorkspaceSettings::effective('landing') === '1'
            && WorkspaceSettings::allows('landing')) {
            $PLUGIN_HOOKS[Hooks::POST_INIT]['superpowers'] = [self::class, 'land'];
        }
    }

    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }
        return (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    public static function searches(): array
    {
        $config = json_decode(WorkspaceSettings::get('searches'), true);
        return is_array($config) ? $config : [];
    }

    public static function landingChoice(): string
    {
        $preset = WorkspaceSettings::get('landing_preset');
        return $preset !== '' ? 'preset:' . $preset : (string) (self::searches()['landing'] ?? 0);
    }

    // Only shared searches can be a module default. Match sidebar order, including
    // optional built-in filters, without exposing personal bookmarks.
    public static function landingGroups(array $shared, string $others): array
    {
        $custom = self::searches()['groups'] ?? [];
        $groups = [];
        $take = static function (array $ids) use (&$shared): array {
            $options = [];
            foreach ($ids as $id) {
                if (isset($shared[$id])) {
                    $options[$id] = $shared[$id];
                    unset($shared[$id]);
                }
            }
            return $options;
        };
        if (class_exists(StandardFilters::class)) {
            $raw = WorkspaceSettings::get('standards');
            $take(StandardFilters::hidden($raw));
            $standard = StandardFilters::groups($raw);
            $names = StandardFilters::editor()['groups'];
            $assigned = [];
            foreach (array_merge($custom, $standard) as $group) {
                $assigned += array_fill_keys($group['ids'], true);
            }
            $matches = StandardFilters::matches();
            $sections = [];
            foreach (StandardFilters::available($matches) as $key => $filter) {
                $id = $filter['saved'];
                if ($id && isset($assigned[$id])) {
                    continue;
                }
                $value = isset($shared[$id]) ? $id : 'preset:' . $key;
                $sections[$filter['group']][$value] = $filter['label'];
                unset($shared[$id]);
            }
            foreach ($standard as $key => $group) {
                $label = $names[$key];
                $extra = $take($group['ids']);
                if ($group['enabled']) {
                    $groups[] = ['label' => $label, 'options' => ($sections[$label] ?? []) + $extra];
                }
            }
            $take(array_diff($matches, array_keys($assigned)));
        }
        foreach ($custom as $group) {
            $groups[] = ['label' => $group['label'], 'options' => $take($group['ids'])];
        }
        $groups[] = ['label' => $others, 'options' => $shared];
        return array_values(array_filter($groups, static fn($group) => $group['options'] !== []));
    }

    // Registered only on the central landing page. Never intercept forms or deep links.
    public static function land(): void
    {
        if (Modules::enabled('mailer')) {
            plugin_superpowers_post_init();
        }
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
        // GLPI returns the saved parameters without checking current access.
        $personal = SavedSearch_User::getDefault(Session::getLoginUserID(), Ticket::class);
        $ids = [self::positiveId($personal['savedsearches_id'] ?? null), self::positiveId(self::searches()['landing'] ?? null)];
        foreach (array_unique(array_filter($ids)) as $id) {
            $search = new SavedSearch();
            if ($search->can($id, READ) && $search->fields['itemtype'] === Ticket::class) {
                $target = '/front/savedsearch.php?action=load&id=' . $id;
                break;
            }
        }
        $preset = WorkspaceSettings::get('landing_preset');
        if ($target === '/front/ticket.php' && $preset !== '' && class_exists(StandardFilters::class)) {
            $filter = StandardFilters::available()[$preset] ?? null;
            if ($filter) {
                $target .= '?reset=reset&' . http_build_query($filter['query']);
            }
        }
        if ($personal && str_starts_with($target, '/front/ticket.php')) {
            // GLPI merges the personal defaults even on reset. Supply explicit ticket
            // criteria and clear the saved-search marker when the default was denied.
            if ($target === '/front/ticket.php') {
                $target .= '?reset=reset&' . http_build_query(Ticket::getDefaultSearchRequest());
            }
            $target .= '&savedsearches_id=0&is_deleted=0&as_map=0&start=0';
        }
        $_SESSION['ticketworkspace_landed'] = true;
        return rtrim($CFG_GLPI['root_doc'], '/') . $target;
    }

}
