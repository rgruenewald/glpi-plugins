<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use FilesystemIterator;
use Generator;
use RuntimeException;
use Throwable;

/** Explicit offline copy. No hooks, delivery, schema changes or source updates. */
final class LegacyMigration
{
    private const CONTEXT = 'plugin:superpowers';
    private const PREFERENCES = 'glpi_plugin_superpowers_notification_preferences';
    private const MAILER = ['logs' => 'id', 'configs' => 'entities_id', 'reply_policies' => 'id'];
    private const SETTINGS = [
        'workspace' => ['ticketworkspace', ['navigation', 'overview', 'details', 'landing', 'agent_profiles', 'searches']],
        'notifications' => ['agentnotifications', ['notifications', 'agent_profiles']],
        'knowledge' => ['knowledgebase', ['knowledge']],
    ];

    public static function run(bool $import): array
    {
        global $DB;
        $missing = self::scan(false);
        if (!$import || !array_sum($missing)) {
            return $missing;
        }
        $DB->beginTransaction();
        try {
            self::scan(true);
            if (array_sum(self::scan(false))) {
                throw new RuntimeException('Incomplete import');
            }
            $DB->commit();
        } catch (Throwable $e) {
            $DB->rollBack();
            throw $e;
        }
        return $missing;
    }

    private static function scan(bool $write): array
    {
        global $DB;
        $missing = ['configuration' => self::configuration($write), 'preferences' => self::preferences($write)];
        $sources = 0;
        foreach (self::MAILER as $suffix => $key) {
            $source = 'glpi_plugin_ticketmailer_' . $suffix;
            $target = 'glpi_plugin_superpowers_' . $suffix;
            if (!$DB->tableExists($target)) {
                throw new RuntimeException("Missing $target");
            }
            if ($DB->tableExists($source)) {
                ++$sources;
                $missing[$suffix] = self::mailer($source, $target, $key, $write);
            }
        }
        $root = GLPI_PLUGIN_DOC_DIR . '/ticketmailer';
        if (file_exists($root) && !is_dir($root)) {
            throw new RuntimeException('Invalid Ticketmailer document directory');
        }
        if ($sources !== count(self::MAILER) && ($sources || file_exists($root) || Config::getConfigurationValues('plugin:ticketmailer'))) {
            throw new RuntimeException('Incomplete Ticketmailer installation');
        }
        $missing['files'] = self::files($root, GLPI_PLUGIN_DOC_DIR . '/superpowers', $write);
        return $missing;
    }

    private static function object(string $json): array
    {
        $value = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        if (!is_object($value)) {
            throw new RuntimeException('Expected a settings object');
        }
        return (array) $value;
    }

    private static function configuration(bool $write): int
    {
        $target = Config::getConfigurationValues(self::CONTEXT);
        $combined = self::object($target['settings'] ?? '{}');
        $values = Config::getConfigurationValues('plugin:ticketmailer');
        if (array_intersect(array_keys($values), ['settings', 'modules', ...array_keys(self::SETTINGS)])) {
            throw new RuntimeException('Reserved Ticketmailer configuration key');
        }
        // Module enablement is a separate, post-migration decision.
        $values['modules'] = json_encode(array_fill_keys([
            'mailer', 'workspace', 'notifications', 'knowledge', 'navigation', 'appearance',
        ], false), JSON_THROW_ON_ERROR);
        foreach (self::SETTINGS as $module => [$plugin, $keys]) {
            $source = Config::getConfigurationValues('plugin:' . $plugin);
            $settings = self::object($source['settings'] ?? '{}');
            foreach (array_intersect_key($combined, array_flip($keys)) as $key => $value) {
                if (array_key_exists($key, $settings) && $settings[$key] !== $value) {
                    throw new RuntimeException("Conflicting legacy $module.$key");
                }
                $settings[$key] = $value;
            }
            if (!$settings) {
                continue;
            }
            foreach ($settings as $key => $value) {
                if (!is_string($value) || (in_array($key, ['navigation', 'overview', 'details', 'landing', 'notifications', 'knowledge'], true)
                    && !in_array($value, ['0', '1'], true))) {
                    throw new RuntimeException("Invalid $module.$key");
                }
            }
            if (isset($settings['searches'])) {
                self::object($settings['searches']);
            }
            if ($module === 'workspace' && ($settings['navigation'] ?? '') === '1') {
                if (($settings['logo'] ?? 'tickets') !== 'tickets') {
                    throw new RuntimeException('Conflicting workspace.logo');
                }
                $settings['logo'] = 'tickets';
            }
            $values[$module] = json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        foreach (array_intersect_key($values, $target) as $key => $value) {
            if ($target[$key] === $value) {
                continue;
            }
            if (isset(self::SETTINGS[$key]) || $key === 'modules') {
                $actual = self::object($target[$key]);
                $expected = self::object($value);
                ksort($actual);
                ksort($expected);
                if ($actual === $expected) {
                    continue;
                }
            }
            throw new RuntimeException("Conflicting target configuration: $key");
        }
        $missing = array_diff_key($values, $target);
        if ($write && $missing) {
            Config::setConfigurationValues(self::CONTEXT, $missing);
        }
        return count($missing);
    }

    /** Read in primary-key order, including entity zero. Never reassign audit IDs. */
    private static function rows(string $table, string $key): Generator
    {
        global $DB;
        $after = null;
        do {
            $query = ['FROM' => $table, 'ORDER' => [$key . ' ASC'], 'LIMIT' => 100];
            if ($after !== null) {
                $query['WHERE'] = [$key => ['>', $after]];
            }
            $count = 0;
            foreach ($DB->request($query) as $row) {
                $after = $row[$key];
                ++$count;
                yield $after => $row;
            }
        } while ($count === 100);
    }

    private static function mailer(string $source, string $target, string $key, bool $write): int
    {
        global $DB;
        $fields = $DB->listFields($source);
        $expected = $DB->listFields($target);
        if (array_diff_key($fields, $expected) || array_diff_key($expected, $fields)) {
            throw new RuntimeException("Upgrade $source to the matching schema first");
        }
        $existing = self::rows($target, $key);
        $missing = 0;
        foreach (self::rows($source, $key) as $id => $row) {
            if ($source === 'glpi_plugin_ticketmailer_logs') {
                self::attachments($row);
            }
            if ($existing->valid() && $existing->key() <= $id) {
                $current = $existing->current();
                ksort($current);
                ksort($row);
                if ($current !== $row) {
                    throw new RuntimeException("Conflict in $target at " . $existing->key());
                }
                $existing->next();
                continue;
            }
            ++$missing;
            if ($write) {
                $DB->insert($target, $row);
            }
        }
        if ($existing->valid()) {
            throw new RuntimeException("Unexpected rows in $target");
        }
        return $missing;
    }

    /** Legacy absolute descriptors must resolve under this ticket, never the old directory. */
    private static function attachments(array &$row): void
    {
        $root = GLPI_PLUGIN_DOC_DIR . '/ticketmailer/' . (int) $row['tickets_id'] . '/';
        foreach (['attachments', 'inline_images'] as $column) {
            if (($row[$column] ?? '') === '') {
                continue;
            }
            $files = json_decode($row[$column], true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($files)) {
                throw new RuntimeException('Invalid audit descriptors');
            }
            $changed = false;
            foreach ($files as $index => $file) {
                $name = $file['stored'] ?? $file['path'] ?? '';
                if (str_starts_with($name, $root)) {
                    $name = substr($name, strlen($root));
                    $files[$index]['stored'] = $name;
                    unset($files[$index]['path']);
                    $changed = true;
                }
                if ($name === '' || basename($name) !== $name || !is_file($root . $name)) {
                    throw new RuntimeException('Missing or unsafe audit file for log ' . $row['id']);
                }
            }
            if ($changed) {
                $row[$column] = json_encode($files, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
    }

    private static function preferences(bool $write): int
    {
        global $DB;
        $combined = 'glpi_plugin_superpowers_preferences';
        $choices = [];
        $required = [
            $combined => isset(Config::getConfigurationValues(self::CONTEXT)['settings']),
            'glpi_plugin_agentnotifications_preferences' => isset(Config::getConfigurationValues('plugin:agentnotifications')['settings']),
            self::PREFERENCES => true,
        ];
        foreach ($required as $table => $mandatory) {
            if (!$DB->tableExists($table)) {
                if ($mandatory) {
                    throw new RuntimeException("Missing $table");
                }
                continue;
            }
            foreach (self::rows($table, 'id') as $row) {
                $key = $row['users_id'] . ':' . $row['entities_id'];
                $choice = array_intersect_key($row, array_flip([
                    'users_id', 'entities_id', 'notify_new', 'notify_assigned', 'notify_assignment',
                ]));
                ksort($choice);
                if (count($choice) !== 5 || array_diff(
                    [$choice['notify_new'], $choice['notify_assigned'], $choice['notify_assignment']],
                    ['0', '1']
                )) {
                    throw new RuntimeException("Invalid preferences in $table");
                }
                if ($table === $combined) {
                    // 2 is explicit inheritance, not an override with default flags.
                    $choice = match ((string) ($row['imported'] ?? '')) {
                        '0', '1' => $choice,
                        '2' => null,
                        default => throw new RuntimeException("Unknown preference provenance: $key"),
                    };
                }
                if (array_key_exists($key, $choices) && $choices[$key] !== $choice) {
                    throw new RuntimeException("Conflicting notification preferences: $key");
                }
                if ($table === self::PREFERENCES) {
                    if (!array_key_exists($key, $choices)) {
                        throw new RuntimeException("Unexpected notification preference: $key");
                    }
                    unset($choices[$key]);
                } else {
                    $choices[$key] = $choice;
                }
            }
        }
        $missing = array_filter($choices);
        if ($write) {
            foreach ($missing as $row) {
                $DB->insert(self::PREFERENCES, $row);
            }
        }
        return count($missing);
    }

    private static function files(string $source, string $target, bool $write): int
    {
        if (is_link($source) || is_link($target)) {
            throw new RuntimeException('Refusing symbolic links');
        }
        if (!file_exists($source)) {
            return 0;
        }
        if (is_dir($source)) {
            if (file_exists($target) && !is_dir($target)) {
                throw new RuntimeException('Expected a destination directory');
            }
            if ($write && !is_dir($target) && !mkdir($target, 0700)) {
                throw new RuntimeException('Cannot create destination directory');
            }
            $missing = 0;
            foreach (new FilesystemIterator($source) as $file) {
                $missing += self::files($file->getPathname(), $target . '/' . $file->getFilename(), $write);
            }
            return $missing;
        }
        if (!is_file($source) || ($hash = hash_file('sha256', $source)) === false) {
            throw new RuntimeException('Invalid source file');
        }
        if (file_exists($target)) {
            if (!is_file($target) || hash_file('sha256', $target) !== $hash) {
                throw new RuntimeException("Conflicting file: $target");
            }
            return 0;
        }
        if ($write) {
            // Publish a verified copy without replacing even a concurrently created file.
            $temp = tempnam(dirname($target), '.migration-');
            if ($temp === false) {
                throw new RuntimeException('Cannot stage file');
            }
            try {
                if (!copy($source, $temp) || hash_file('sha256', $temp) !== $hash || !link($temp, $target)) {
                    throw new RuntimeException('Cannot publish file');
                }
            } finally {
                unlink($temp);
            }
        }
        return 1;
    }
}
