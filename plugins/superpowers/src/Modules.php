<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use Plugin;

final class Modules
{
    public const KEYS = ['appearance', 'navigation', 'workspace', 'mailer', 'notifications', 'knowledge'];
    public const CONTEXT = 'plugin:superpowers';
    private const PREDECESSORS = ['ticketmailer', 'ticketboard', 'agentnotifications', 'ticketworkspace', 'knowledgebase'];

    private static ?array $registration = null;

    public static function register(callable $register): void
    {
        $active = self::registrationConflict() ? [] : self::selected();
        // Share one consistent decision only while installing hooks. Endpoints,
        // queue callbacks and later config changes must recheck the live state.
        $previous = self::$registration;
        self::$registration = ['modules' => $active];
        try {
            $register($active);
        } finally {
            self::$registration = $previous;
        }
    }

    private static function registrationConflict(): bool
    {
        // During init GLPI queries the database for every isPluginActive call.
        // Screen out the common empty case, but let GLPI decide loadability.
        $candidates = (new Plugin())->find([
            'directory' => self::PREDECESSORS,
            'state' => Plugin::ACTIVATED,
        ]);
        return $candidates !== [] && self::conflict();
    }

    public static function conflict(): bool
    {
        foreach (self::PREDECESSORS as $key) {
            if (Plugin::isPluginActive($key)) {
                return true;
            }
        }
        return false;
    }

    public static function selected(): array
    {
        $config = Config::getConfigurationValues(self::CONTEXT, ['modules']);
        $values = json_decode($config['modules'] ?? '{}', true);
        $selected = [];
        foreach (self::KEYS as $key) {
            $selected[$key] = ($values[$key] ?? false) === true;
        }
        return $selected;
    }

    public static function enabled(string $key): bool
    {
        if (self::$registration !== null) {
            return (self::$registration['modules'][$key] ?? false)
                && (self::$registration['active'] ??= Plugin::isPluginActive('superpowers'));
        }
        return (self::selected()[$key] ?? false) && Plugin::isPluginActive('superpowers') && !self::conflict();
    }

    public static function save(array $input): void
    {
        global $DB;
        if (($input['complete'] ?? '') !== '1' || !is_array($input['modules'] ?? []) || self::conflict()) {
            throw new \InvalidArgumentException();
        }
        $selected = [];
        foreach (self::KEYS as $key) {
            $selected[$key] = ($input['modules'][$key] ?? '') === '1';
        }
        $DB->beginTransaction();
        try {
            WorkspaceSettings::save($input);
            NotificationSettings::save([
                'notifications' => $selected['notifications'] ? '1' : '0',
                'agent_profiles' => $input['recipients'] ?? [],
            ]);
            KnowledgeSettings::save(['knowledge' => $selected['knowledge'] ? '1' : '0']);
            $json = json_encode($selected, JSON_THROW_ON_ERROR);
            Config::setConfigurationValues(self::CONTEXT, ['modules' => $json]);
            if (self::selected() !== $selected) {
                throw new \RuntimeException('Module settings not saved');
            }
            $DB->commit();
            unset($_SESSION['glpimenu']);
        } catch (\Throwable $error) {
            $DB->rollBack();
            throw $error;
        }
    }
}
