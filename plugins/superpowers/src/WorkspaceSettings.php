<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use InvalidArgumentException;
use Profile;

final class WorkspaceSettings
{
    public const CONTEXT = 'plugin:superpowers';
    private const MODULES = ['navigation', 'overview', 'details'];
    private static ?array $values = null;

    public static function get(string $key): string
    {
        if (self::$values === null) {
            $config = Config::getConfigurationValues(self::CONTEXT, ['workspace']);
            $values = json_decode($config['workspace'] ?? '{}', true);
            self::$values = is_array($values) ? $values : [];
        }
        return self::$values[$key] ?? ($key === 'searches' ? '{}' : '');
    }

    public static function enabled(string $module): bool
    {
        return in_array($module, self::MODULES, true) && self::get($module) === '1'
            && Modules::enabled($module === 'navigation' ? 'navigation' : 'workspace');
    }

    public static function profiles(): array
    {
        return array_column((new Profile())->find(['interface' => 'central'], 'name'), 'name', 'id');
    }

    public static function save(array $input): void
    {
        $values = ['logo' => ($input['logo'] ?? '') === 'tickets' ? 'tickets' : 'default'];
        foreach (self::MODULES as $module) {
            $values[$module] = ($input[$module] ?? '') === '1' ? '1' : '0';
        }
        $values['landing'] = ($input['landing'] ?? '') === '1' ? '1' : '0';
        $profiles = $input['agent_profiles'] ?? [];
        if (!is_array($profiles)) {
            throw new InvalidArgumentException();
        }
        $allowed = self::profiles();
        foreach ($profiles as $id) {
            if (!is_string($id) || !isset($allowed[$id])) {
                throw new InvalidArgumentException();
            }
        }
        $values['agent_profiles'] = implode(',', array_unique($profiles));
        $values['searches'] = self::searches($input['searches'] ?? '{}');
        $json = json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        Config::setConfigurationValues(self::CONTEXT, ['workspace' => $json]);
        self::$values = null;
        if (Config::getConfigurationValues(self::CONTEXT)['workspace'] !== $json) {
            throw new \RuntimeException('Ticket Workspace settings not saved');
        }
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
            || !is_int($config->landing ?? 0) || ($config->landing ?? 0) < 0 || !is_array($config->groups ?? [])) {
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
