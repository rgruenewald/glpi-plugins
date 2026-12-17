<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use Glpi\Dashboard\Dashboard;
use Glpi\Dashboard\Grid;
use InvalidArgumentException;
use Session;
use Profile;

final class WorkspaceSettings
{
    public const CONTEXT = 'plugin:superpowers';
    private const MODULES = ['navigation', 'overview', 'details'];
    private const SIDEBAR_DEFAULTS = [
        'sidebar_compact' => '1',
        'sidebar_tabs' => '0',
        'sidebar_counts' => '1',
        'sidebar_width' => '1',
        'sidebar_visibility' => '1',
        'sidebar_filter' => 'auto',
    ];
    private static ?array $values = null;

    public const AUDIENCES = ['overview', 'details', 'navigation', 'landing', 'compact', 'logo', 'knowledge', 'mailer'];

    public static function loadSnapshot(array $config): void
    {
        $values = json_decode($config['workspace'] ?? '{}', true);
        self::$values = is_array($values) ? $values : [];
    }

    public static function get(string $key): string
    {
        if (self::$values === null) {
            self::loadSnapshot(Config::getConfigurationValues(self::CONTEXT, ['workspace']));
        }
        return self::$values[$key] ?? self::SIDEBAR_DEFAULTS[$key] ?? ($key === 'searches' ? '{}' : '');
    }

    // Before the merge, appearance alone must not activate saved but dormant navigation options.
    public static function effective(string $key): string
    {
        $flag = $key === 'navigation' ? 'layout_saved' : 'start_saved';
        return self::get($flag) === '1' || Modules::legacyNavigation() ? self::get($key) : '';
    }

    public static function enabled(string $module): bool
    {
        return in_array($module, self::MODULES, true) && ($module === 'navigation' ? self::effective($module) : self::get($module)) === '1'
            && self::allows($module)
            && Modules::enabled($module === 'navigation' ? 'navigation' : 'workspace');
    }

    // Null means unrestricted by this plugin. An explicit empty selection means nobody.
    public static function audience(string $feature): ?array
    {
        if (!in_array($feature, self::AUDIENCES, true)) {
            throw new InvalidArgumentException();
        }
        $legacy = self::get('agent_profiles');
        $key = 'profiles_' . $feature;
        if (!array_key_exists($key, self::$values)) {
            if (!in_array($feature, ['details', 'navigation', 'landing'], true)) {
                return null;
            }
            $selection = $legacy;
        } else {
            $selection = self::get($key);
        }
        return array_values(array_filter(array_map('trim', explode(',', $selection)), 'strlen'));
    }

    public static function allows(string $feature): bool
    {
        $selection = self::audience($feature);
        if ($selection === null) {
            return true;
        }
        $id = $_SESSION['glpiactiveprofile']['id'] ?? null;
        return (is_int($id) || is_string($id)) && in_array((string) $id, $selection, true);
    }

    public static function profiles(string $feature = ''): array
    {
        return array_column((new Profile())->find($feature === 'knowledge' ? [] : ['interface' => 'central'], 'name'), 'name', 'id');
    }

    private static function saveSidebar(array &$values, array $input): void
    {
        $filter = $input['sidebar_filter'] ?? null;
        if ($filter !== null && !in_array($filter, ['auto', 'always', 'never'], true)) {
            throw new InvalidArgumentException();
        }
        foreach (array_keys(self::SIDEBAR_DEFAULTS) as $name) {
            // An older form or a disabled fieldset sends none of the options.
            if ($filter === null) {
                $values[$name] = self::get($name);
            } else {
                $values[$name] = $name === 'sidebar_filter' ? $filter : (($input[$name] ?? '') === '1' ? '1' : '0');
            }
        }
    }

    private const SHORTCUTS = ['tickets', 'knowledge', 'overview', 'help'];

    public static function headerMode(): string
    {
        if (self::effective('navigation') !== '1') {
            return 'standard';
        }
        return self::get('compact_header') === '0' ? 'expanded' : 'compact';
    }

    public static function shortcuts(): array
    {
        return match ($stored = self::get('shortcuts')) {
            '' => self::SHORTCUTS,
            'none' => [],
            default => explode(',', $stored),
        };
    }

    /** Match only menu destinations from the current session, never persist URLs or user-specific labels. */
    private static function saveMenu(array &$values, array $input): void
    {
        $source = $input['menu_source'];
        $mode = $input['header_mode'] ?? '';
        if (!in_array($source, ['custom', 'standard'], true) || !in_array($mode, ['compact', 'expanded'], true)) {
            throw new InvalidArgumentException();
        }
        $values['navigation'] = $source === 'custom' ? '1' : '0';
        if ($source === 'standard') {
            return;
        }
        $values['compact_header'] = $mode === 'compact' ? '1' : '0';
        if (!array_key_exists('menu_items', $input)) {
            return;
        }
        $raw = $input['menu_items'];
        if (!is_string($raw) || strlen($raw) > 12000) {
            throw new InvalidArgumentException();
        }
        $items = $raw === '' ? [] : explode(',', $raw);
        $allowed = self::SHORTCUTS;
        // Modules::save invalidates glpimenu after each write, even on consecutive inline saves.
        foreach (\Html::generateMenuSession() as $group) {
            $pages = [$group['default_dashboard'] ?? '', $group['default'] ?? ''];
            foreach ($group['content'] ?? [] as $item) {
                $pages[] = $item['page'] ?? '';
            }
            foreach ($pages as $page) {
                if (is_string($page) && $page !== '' && !in_array($page, ['/front/ticket.php', '/front/knowbaseitem.php'], true)) {
                    $allowed[] = 'm' . hash('fnv1a64', '/' . ltrim($page, '/'));
                }
            }
        }
        $unavailable = array_diff(self::shortcuts(), $allowed);
        if ($items !== array_unique($items) || array_diff($items, $allowed, $unavailable)
            || array_diff($unavailable, $items)) {
            throw new InvalidArgumentException();
        }
        $values['shortcuts'] = $raw === '' ? 'none' : $raw;
    }

    public static function save(string $section, array $input): ?string
    {
        // Registration may have cached an older snapshot before the writer acquired the lock.
        self::$values = null;
        // Only fields owned by this page may replace stored values.
        self::get('logo');
        $values = self::$values;
        $original = null;
        $checked = static fn(string $key): string => ($input[$key] ?? '') === '1' ? '1' : '0';
        if ($section === 'layout') {
            // Keep the existing keys so older layouts and the saved profile selection survive.
            if (array_key_exists('menu_source', $input)) {
                self::saveMenu($values, $input);
            } elseif (array_key_exists('header_mode', $input)) {
                [$values['navigation'], $values['compact_header']] = match ($input['header_mode']) {
                    'compact' => ['1', '1'],
                    'expanded' => ['1', '0'],
                    'standard' => ['0', '0'],
                    default => throw new InvalidArgumentException(),
                };
            } else {
                $values['navigation'] = $checked('navigation');
                if (isset($input['compact_header'])) {
                    if (!in_array($input['compact_header'], ['0', '1'], true)) {
                        throw new InvalidArgumentException();
                    }
                    $values['compact_header'] = $input['compact_header'];
                }
            }
            $values['layout_saved'] = '1';
            if (!isset($input['menu_source']) && ($input['header_mode'] ?? '') !== 'standard' && ($input['edit_shortcuts'] ?? '') === '1') {
                $links = $input['shortcuts'] ?? [];
                if (!is_array($links) || !array_is_list($links) || count($links) > count(self::SHORTCUTS)) {
                    throw new InvalidArgumentException();
                }
                foreach ($links as $link) {
                    if (!in_array($link, self::SHORTCUTS, true)) {
                        throw new InvalidArgumentException();
                    }
                }
                $values['shortcuts'] = $links ? implode(',', array_unique($links)) : 'none';
            }
            $original = self::saveDefault('page_layout', $input);
        } elseif ($section === 'start') {
            $values['logo'] = ($input['logo'] ?? '') === 'tickets' ? 'tickets' : 'default';
            $values['landing'] = $checked('landing');
            $values['start_saved'] = '1';
            if ($values['landing'] === '1' && isset($input['landing_id'])) {
                $choice = $input['landing_id'];
                if (!is_string($choice) && !is_int($choice)) {
                    throw new InvalidArgumentException('ids');
                }
                $choice = (string) $choice;
                if ($choice !== '0' && $choice !== Navigation::landingChoice()) {
                    $groups = Navigation::landingGroups(self::sharedSearches(), '');
                    if (!array_filter($groups, static fn($group) => isset($group['options'][$choice]))) {
                        throw new InvalidArgumentException('ids');
                    }
                }
                $values['landing_preset'] = str_starts_with($choice, 'preset:') ? substr($choice, 7) : '';
                $searches = Navigation::searches();
                $searches['landing'] = (int) $choice;
                $values['searches'] = self::searches(json_encode($searches, JSON_THROW_ON_ERROR));
            }
        } elseif ($section === 'overview') {
            $values['overview'] = $checked('overview');
            self::saveSidebar($values, $input);
            if ($values['overview'] === '1' && isset($input['searches'])) {
                $values['searches'] = self::mergeGroups($input['searches']);
            }
            $original = self::saveDefault('default_dashboard_mini_ticket', $input);
        } elseif ($section === 'details') {
            $values['details'] = $checked('details');
        } elseif ($section === 'knowledge') {
            if (!in_array($input['article_view'] ?? null, ['0', '1'], true)) {
                throw new InvalidArgumentException();
            }
            $values['article_view'] = $input['article_view'];
        } elseif ($section === 'audience') {
            $feature = $input['feature'] ?? '';
            $profiles = $input['profiles'] ?? [];
            if (!in_array($feature, self::AUDIENCES, true) || !is_array($profiles)) {
                throw new InvalidArgumentException();
            }
            $allowed = self::profiles($feature);
            foreach ($profiles as $id) {
                if (!is_string($id) || !isset($allowed[$id])) {
                    throw new InvalidArgumentException();
                }
            }
            // An edit may only change the profiles present in this administrator's list.
            $hidden = array_diff(self::audience($feature) ?? [], array_keys($allowed));
            $values['profiles_' . $feature] = implode(',', array_unique(array_merge($hidden, $profiles)));
        } else {
            throw new InvalidArgumentException();
        }
        $json = json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        Config::setConfigurationValues(self::CONTEXT, ['workspace' => $json]);
        self::$values = null;
        if (Config::getConfigurationValues(self::CONTEXT)['workspace'] !== $json) {
            throw new \RuntimeException('Ticket Workspace settings not saved');
        }
        return $original;
    }

    public static function dashboards(): array
    {
        return array_filter(Dashboard::getAll(true, true, 'mini_core'),
            static fn($key): bool => Grid::canViewSpecificicDashboard($key), ARRAY_FILTER_USE_KEY);
    }

    public static function systemDefault(string $name): string
    {
        return Config::getConfigurationValues('core', [$name])[$name] ?? '';
    }

    private static function saveDefault(string $name, array $input): ?string
    {
        if (!isset($input['original_default'])) {
            return null;
        }
        if (self::systemDefault($name) !== $input['original_default']) {
            throw new InvalidArgumentException('default');
        }
        $next = $input[$name] ?? $input['original_default'];
        if ($name === 'default_dashboard_mini_ticket') {
            // GLPI stores the dashboard key and the disabled state in the same field.
            $next = $input['original_default'];
            if (($input['show_mini'] ?? '') !== '1') {
                $next = 'disabled';
            } elseif ($next === 'disabled') {
                $next = 'mini_tickets';
            }
        }
        if ($next === $input['original_default']) {
            return null;
        }
        if (!is_string($next) || !Session::haveRight('config', UPDATE) || Session::getCurrentInterface() !== 'central') {
            throw new InvalidArgumentException('default');
        }
        if ($name === 'page_layout' ? !in_array($next, ['horizontal', 'vertical'], true)
            : ($next !== 'disabled' && !isset(self::dashboards()[$next]))) {
            throw new InvalidArgumentException('default');
        }
        Config::setConfigurationValues('core', [$name => $next]);
        if (self::systemDefault($name) !== $next) {
            throw new \RuntimeException('GLPI default not saved');
        }
        return $next;
    }

    private static function mergeGroups(mixed $raw): string
    {
        $old = Navigation::searches();
        $new = json_decode(self::searches($raw), true);
        if (isset($new['landing']) && $new['landing'] !== ($old['landing'] ?? 0)) {
            throw new InvalidArgumentException('searches');
        }
        // Keep legacy labels readable, but don't accept new multiline names via JSON.
        $previous = array_column($old['groups'] ?? [], 'label');
        foreach ($new['groups'] ?? [] as $group) {
            if (preg_match('/\R/u', $group['label']) && !in_array($group['label'], $previous, true)) {
                throw new InvalidArgumentException('group');
            }
        }
        $visible = self::sharedSearches();
        // A hidden search cannot be inserted, removed or reassigned through the advanced editor.
        $hidden = static function (array $groups) use ($visible): array {
            $result = [];
            foreach ($groups as $group) {
                foreach ($group['ids'] as $id) {
                    if (!isset($visible[$id])) {
                        $result[$id] = $group['label'];
                    }
                }
            }
            ksort($result);
            return $result;
        };
        if ($hidden($old['groups'] ?? []) !== $hidden($new['groups'] ?? [])) {
            throw new InvalidArgumentException('hidden');
        }
        $old['groups'] = $new['groups'] ?? [];
        return self::searches(json_encode($old, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** Shared searches only: private searches always stay in GLPI's personal group. */
    public static function sharedSearches(): array
    {
        global $DB;
        if (!\Ticket::canView() || !\Session::haveRight(\SavedSearch::$rightname, READ)) {
            return [];
        }
        $table = \SavedSearch::getTable();
        $names = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'name'],
            'FROM' => $table,
            'WHERE' => ['itemtype' => \Ticket::class, 'is_private' => 0]
                + getEntitiesRestrictCriteria($table, '', '', true),
            'ORDERBY' => ['name', 'id'],
        ]) as $row) {
            $names[(int) $row['id']] = $row['name'];
        }
        return $names;
    }

    private static function searches(mixed $raw): string
    {
        $config = is_string($raw) && strlen($raw) <= 12000 ? json_decode($raw, false, 6) : null;
        if (!is_object($config) || array_diff(array_keys((array) $config), ['landing', 'groups'])
            || (property_exists($config, 'landing') && (!is_int($config->landing) || $config->landing < 0))
            || (property_exists($config, 'groups') && !is_array($config->groups))) {
            throw new InvalidArgumentException('searches');
        }
        $seen = [];
        foreach ($config->groups ?? [] as $group) {
            if (!is_object($group) || count((array) $group) !== 2 || !is_string($group->label ?? null)
                || trim($group->label) === '' || !is_array($group->ids ?? null) || !$group->ids) {
                throw new InvalidArgumentException('group');
            }
            foreach ($group->ids as $id) {
                if (!is_int($id) || $id <= 0 || isset($seen[$id])) {
                    throw new InvalidArgumentException('ids');
                }
                $seen[$id] = true;
            }
        }
        return json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
