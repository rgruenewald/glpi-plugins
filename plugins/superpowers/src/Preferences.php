<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use DBConnection;
use Entity;
use RuntimeException;
use Throwable;
use User;

final class Preferences
{
    public const TABLE = 'glpi_plugin_superpowers_preferences';
    public const LEGACY = 'glpi_plugin_agentnotifications_preferences';
    // imported column: 0 local override, 1 untouched legacy copy, 2 explicit
    // inheritance. Keep the key for 2 so a later import cannot resurrect it.
    private const INHERIT = 2;
    public const DEFAULTS = ['notify_new' => 1, 'notify_assigned' => 1, 'notify_assignment' => 1];

    public static function install(): void
    {
        global $DB;
        $sign = DBConnection::getDefaultPrimaryKeySignOption();
        $charset = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        if (!$DB->doQuery('CREATE TABLE IF NOT EXISTS ' . self::TABLE . " (
            id int {$sign} NOT NULL AUTO_INCREMENT,
            users_id int {$sign} NOT NULL,
            entities_id int {$sign} NOT NULL,
            notify_new tinyint NOT NULL DEFAULT 1,
            notify_assigned tinyint NOT NULL DEFAULT 1,
            notify_assignment tinyint NOT NULL DEFAULT 1,
            imported tinyint NOT NULL DEFAULT 0,
            PRIMARY KEY (id), UNIQUE KEY user_entity (users_id, entities_id), KEY (entities_id)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}")) {
            throw new RuntimeException('Cannot install notification preferences');
        }
    }

    public static function importLegacy(): int
    {
        global $DB;
        if (!$DB->tableExists(self::LEGACY)) {
            return 0;
        }
        // A single atomic insert. Never overwrite local choices, even on a retry.
        $columns = 'users_id, entities_id, notify_new, notify_assigned, notify_assignment';
        if (!$DB->doQuery('INSERT INTO ' . self::TABLE . " ($columns, imported)
            SELECT $columns, 1 FROM " . self::LEGACY . ' AS legacy
            WHERE NOT EXISTS (SELECT 1 FROM ' . self::TABLE . ' AS dest
                WHERE dest.users_id = legacy.users_id AND dest.entities_id = legacy.entities_id)')) {
            throw new RuntimeException('Cannot import notification preferences');
        }
        return $DB->affectedRows();
    }

    public static function rollbackLegacy(): int
    {
        global $DB;
        $DB->delete(self::TABLE, ['imported' => 1]);
        return $DB->affectedRows();
    }

    public static function purgeUser(User $item): void
    {
        global $DB;
        $DB->delete(self::TABLE, ['users_id' => (int) $item->getID()]);
    }

    public static function purgeEntity(Entity $item): void
    {
        global $DB;
        $DB->delete(self::TABLE, ['entities_id' => (int) $item->getID()]);
    }

    public static function profiles(): array
    {
        $ids = explode(',', Settings::get('agent_profiles'));
        return array_map('intval', array_intersect($ids, array_keys(Settings::profiles())));
    }

    public static function entities(int $user): array
    {
        global $DB;
        $profiles = array_keys(Settings::profiles());
        if (!$profiles || $user <= 0) {
            return [];
        }
        $ids = [];
        foreach ($DB->request([
            'FROM' => 'glpi_profiles_users',
            'WHERE' => ['users_id' => $user, 'profiles_id' => $profiles],
        ]) as $grant) {
            $id = (int) $grant['entities_id'];
            $ids[$id] = $id;
            if ($grant['is_recursive']) {
                $ids += getSonsOf(Entity::getTable(), $id);
            }
        }
        $entities = [];
        if ($ids) {
            foreach ($DB->request(['FROM' => Entity::getTable(), 'WHERE' => ['id' => array_values($ids)]]) as $row) {
                $entities[(int) $row['id']] = $row['completename'];
            }
        }
        natcasesort($entities);
        return $entities;
    }

    public static function all(int $user): array
    {
        global $DB;
        $rows = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['users_id' => $user]]) as $row) {
            if ((int) ($row['imported'] ?? 0) === self::INHERIT) {
                continue;
            }
            $rows[(int) $row['entities_id']] = array_map('intval', array_intersect_key($row, self::DEFAULTS));
        }
        return $rows;
    }

    public static function effective(array $rows, int $entity): array
    {
        global $DB;
        $seen = [];
        while ($rows && !isset($seen[$entity])) {
            if (isset($rows[$entity])) {
                return $rows[$entity];
            }
            if ($entity <= 0) {
                break;
            }
            $seen[$entity] = true;
            $parent = $DB->request([
                'SELECT' => ['entities_id'], 'FROM' => Entity::getTable(), 'WHERE' => ['id' => $entity],
            ])->current();
            if (!$parent) {
                break;
            }
            $entity = (int) $parent['entities_id'];
        }
        return self::DEFAULTS;
    }

    public static function save(int $user, array $input): void
    {
        global $DB;
        $allowed = self::entities($user);
        $rows = self::all($user);
        $DB->beginTransaction();
        try {
            foreach ($input as $id => $values) {
                // End marker prevents truncated POST data from disabling notifications.
                if (!isset($allowed[$id]) || !is_array($values) || ($values['complete'] ?? '') !== '1') {
                    continue;
                }
                $key = ['users_id' => $user, 'entities_id' => $id];
                if (($values['inherit'] ?? '') === '1') {
                    if (isset($rows[$id])) {
                        $DB->updateOrInsert(self::TABLE, self::DEFAULTS + ['imported' => self::INHERIT], $key);
                    }
                    continue;
                }
                $fields = [];
                foreach (self::DEFAULTS as $field => $_) {
                    $fields[$field] = (int) (($values[$field] ?? '') === '1');
                }
                // Compare against the original snapshot, not an already edited parent.
                if ($fields != self::effective($rows, $id)) {
                    $DB->updateOrInsert(self::TABLE, $fields + ['imported' => 0], $key);
                }
            }
            $DB->commit();
        } catch (Throwable $e) {
            $DB->rollBack();
            throw $e;
        }
    }
}
