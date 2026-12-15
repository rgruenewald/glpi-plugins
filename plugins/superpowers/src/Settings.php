<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use InvalidArgumentException;
use Plugin;
use Profile;

final class Settings
{
    public const CONTEXT = 'plugin:superpowers';
    public const LEGACY = [
        'navigation' => 'ticketboard',
        'overview' => 'ticketboard',
        'details' => 'ticketboard',
        'notifications' => 'agentnotifications',
        'knowledge' => null,
    ];
    private static ?array $values = null;

    public static function get(string $key): string
    {
        if (self::$values === null) {
            $config = Config::getConfigurationValues(self::CONTEXT, ['settings']);
            $values = json_decode($config['settings'] ?? '{}', true);
            self::$values = is_array($values) ? $values : [];
        }
        return self::$values[$key] ?? ($key === 'searches' ? '{}' : '');
    }

    public static function enabled(string $module): bool
    {
        return array_key_exists($module, self::LEGACY) && self::get($module) === '1'
            && Plugin::isPluginActive('superpowers')
            && (self::LEGACY[$module] === null || !Plugin::isPluginActive(self::LEGACY[$module]))
            && ($module !== 'notifications' || !self::mailConflicts());
    }

    // Profiles, groups and dynamic actors can overlap in any entity. Do not
    // guess recipient sets or change another plugin's rules. Fail closed.
    public static function mailConflicts(array $verifiedLegacyIds = []): array
    {
        global $DB;
        $ids = [];
        foreach ($DB->request([
            'SELECT' => ['glpi_notifications.id'],
            'FROM' => 'glpi_notifications',
            'INNER JOIN' => ['glpi_notifications_notificationtemplates' => [
                'ON' => ['glpi_notifications_notificationtemplates' => 'notifications_id', 'glpi_notifications' => 'id'],
            ]],
            'WHERE' => [
                'glpi_notifications.itemtype' => 'Ticket', 'glpi_notifications.is_active' => 1,
                'glpi_notifications.event' => ['new', 'add_followup', 'assign_user'],
                'glpi_notifications_notificationtemplates.mode' => 'mailing',
            ],
        ]) as $row) {
            $ids[] = (int) $row['id'];
        }
        return array_unique(array_diff($ids, $verifiedLegacyIds));
    }

    public static function profiles(): array
    {
        return array_column((new Profile())->find(['interface' => 'central'], 'name'), 'name', 'id');
    }

    // Persist one snapshot, never a partial mix of old recipients and new switches.
    public static function save(array $input): void
    {
        $values = [];
        foreach (array_keys(self::LEGACY) as $module) {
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
        if ($values['notifications'] === '1' && !$profiles) {
            throw new InvalidArgumentException();
        }
        // While the old plugin is active this is only a staged configuration.
        // The offline switch checks every rule before changing the plugin state.
        if ($values['notifications'] === '1' && !Plugin::isPluginActive('agentnotifications') && self::mailConflicts()) {
            throw new \DomainException('Conflicting GLPI mailing rules');
        }
        $values['agent_profiles'] = implode(',', array_unique($profiles));
        $values['searches'] = self::searches($input['searches'] ?? '{}');
        $json = json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        Config::setConfigurationValues(self::CONTEXT, ['settings' => $json]);
        self::$values = null;
        if (Config::getConfigurationValues(self::CONTEXT)['settings'] !== $json) {
            throw new \RuntimeException('Superpowers settings not saved');
        }
    }

    private static function searches(mixed $raw): string
    {
        $config = is_string($raw) && strlen($raw) <= 12000 ? json_decode($raw, false, 6) : null;
        if (!is_object($config) || array_diff(array_keys((array) $config), ['landing', 'groups'])
            || !is_int($config->landing ?? 0) || ($config->landing ?? 0) < 0 || !is_array($config->groups ?? [])) {
            throw new InvalidArgumentException();
        }
        $seen = [];
        foreach ($config->groups ?? [] as $group) {
            if (!is_object($group) || count((array) $group) !== 2 || !is_string($group->label ?? null)
                || trim($group->label) === '' || !is_array($group->ids ?? null) || !$group->ids) {
                throw new InvalidArgumentException();
            }
            foreach ($group->ids as $id) {
                if (!is_int($id) || $id <= 0 || isset($seen[$id])) {
                    throw new InvalidArgumentException();
                }
                $seen[$id] = true;
            }
        }
        return json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
