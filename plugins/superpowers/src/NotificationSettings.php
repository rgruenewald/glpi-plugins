<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use InvalidArgumentException;
use Profile;

final class NotificationSettings
{
    public const CONTEXT = 'plugin:superpowers';
    private static ?array $values = null;

    public static function loadSnapshot(array $config): void
    {
        $values = json_decode($config['notifications'] ?? '{}', true);
        self::$values = is_array($values) ? $values : [];
    }

    public static function get(string $key): string
    {
        if (self::$values === null) {
            self::loadSnapshot(Config::getConfigurationValues(self::CONTEXT, ['notifications']));
        }
        return self::$values[$key] ?? '';
    }

    public static function enabled(string $module): bool
    {
        return $module === 'notifications' && self::get($module) === '1'
            && Modules::enabled('notifications') && !self::mailConflicts();
    }

    // Profiles, groups and dynamic actors can overlap in any entity. Do not
    // guess recipient sets or change another plugin's rules. Fail closed.
    public static function mailConflicts(): array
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
        return array_unique($ids);
    }

    public static function profiles(): array
    {
        return array_column((new Profile())->find(['interface' => 'central'], 'name'), 'name', 'id');
    }

    // Persist one snapshot, never a partial mix of old recipients and new switches.
    public static function save(array $input): void
    {
        $values = ['notifications' => ($input['notifications'] ?? '') === '1' ? '1' : '0'];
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
        $alreadySelected = Modules::enabled('notifications') && self::get('notifications') === '1';
        if ($values['notifications'] === '1' && !$profiles) {
            // No checkbox can be submitted after all selected profiles disappear.
            // Preserve that snapshot; Preferences::profiles() excludes unavailable IDs.
            if ($alreadySelected && !array_intersect(explode(',', self::get('agent_profiles')), array_keys($allowed))) {
                return;
            }
            throw new InvalidArgumentException('recipients');
        }
        // A later conflict pauses delivery in enabled(), not unrelated settings changes.
        if ($values['notifications'] === '1' && !$alreadySelected && self::mailConflicts()) {
            throw new \DomainException('Conflicting GLPI mailing rules');
        }
        $values['agent_profiles'] = implode(',', array_unique($profiles));
        $json = json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        Config::setConfigurationValues(self::CONTEXT, ['notifications' => $json]);
        self::$values = null;
        if (Config::getConfigurationValues(self::CONTEXT)['notifications'] !== $json) {
            throw new \RuntimeException('Agent Notifications settings not saved');
        }
    }
}
