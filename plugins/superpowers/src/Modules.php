<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use InvalidArgumentException;
use Plugin;
use Throwable;

final class Modules
{
    // Keep the six legacy feature flags for lossless upgrades. The UI has one master for navigation and appearance.
    public const KEYS = ['appearance', 'navigation', 'workspace', 'mailer', 'notifications', 'knowledge'];
    public const CONTEXT = 'plugin:superpowers';
    private const PREDECESSORS = ['ticketmailer', 'ticketboard', 'agentnotifications', 'ticketworkspace', 'knowledgebase'];

    private static ?array $registration = null;
    private static ?bool $formLegacyNavigation = null;

    public static function register(callable $register): void
    {
        $active = self::registrationConflict() ? [] : self::selected();
        if ($active) {
            $active['appearance'] = $active['interface'] && $active['appearance'];
            $active['legacy_navigation'] = $active['navigation'];
            $active['navigation'] = $active['interface'];
        }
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

    public static function selected(?array $config = null): array
    {
        $config ??= Config::getConfigurationValues(self::CONTEXT, ['modules']);
        $values = json_decode($config['modules'] ?? '{}', true);
        $selected = [];
        foreach (self::KEYS as $key) {
            $selected[$key] = ($values[$key] ?? false) === true;
        }
        $selected['interface'] = isset($values['interface']) ? $values['interface'] === true
            : $selected['navigation'] || $selected['appearance'];
        return $selected;
    }

    public static function legacyNavigation(): bool
    {
        return self::$registration['modules']['legacy_navigation'] ?? self::$formLegacyNavigation ?? self::selected()['navigation'];
    }

    public static function enabled(string $key): bool
    {
        return self::active($key) && ($key !== 'mailer' || WorkspaceSettings::allows('mailer'));
    }

    // Administration and ticket-readable audit history are not compose actions.
    public static function active(string $key): bool
    {
        if (self::$registration !== null) {
            return (self::$registration['modules'][$key] ?? false)
                && (self::$registration['active'] ??= Plugin::isPluginActive('superpowers'));
        }
        $selected = self::selected();
        if ($key === 'navigation') {
            $key = 'interface';
        } elseif ($key === 'appearance' && !$selected['interface']) {
            return false;
        }
        return ($selected[$key] ?? false) && Plugin::isPluginActive('superpowers') && !self::conflict();
    }

    // Refuse stale forms, including edits made in another tab to the same JSON document.
    public static function revision(?array $config = null): string
    {
        $config ??= self::configuration();
        return hash('sha256', serialize([$config['modules'] ?? '', $config['workspace'] ?? '', $config['notifications'] ?? '', $config['branding'] ?? '']));
    }

    private static function configuration(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, ['modules', 'workspace', 'notifications', 'branding']);
    }

    // Read the revision and form data in one SELECT, replacing any earlier hook caches.
    public static function formSnapshot(): array
    {
        $config = self::configuration();
        WorkspaceSettings::loadSnapshot($config);
        NotificationSettings::loadSnapshot($config);
        $settings = self::selected($config);
        self::$formLegacyNavigation = $settings['navigation'];
        return ['revision' => self::revision($config), 'settings' => $settings, 'branding' => Branding::read($config)];
    }

    public static function save(string $section, array $input): array
    {
        global $DB;
        if (($input['complete'] ?? '') !== '1' || self::conflict()) {
            throw new InvalidArgumentException();
        }
        // Serialize even first-time writes, when no config row exists to lock yet.
        if (!$DB->getLock('superpowers.settings')) {
            throw new InvalidArgumentException('stale');
        }
        try {
            return self::saveLocked($section, $input);
        } finally {
            $DB->releaseLock('superpowers.settings');
        }
    }

    private static function saveLocked(string $section, array $input): array
    {
        global $DB;
        $DB->beginTransaction();
        try {
            $config = self::configuration();
            $original = null;
            if (($input['revision'] ?? null) !== self::revision($config)) {
                throw new InvalidArgumentException('stale');
            }
            NotificationSettings::loadSnapshot($config);
            if ($section === 'toggle') {
                self::toggle($input['module'] ?? '', $input['enabled'] ?? '');
            } elseif ($section === 'branding') {
                Branding::save($input);
            } elseif ($section === 'notifications') {
                NotificationSettings::save([
                    'notifications' => self::selected()['notifications'] ? '1' : '0',
                    'agent_profiles' => $input['recipients'] ?? [],
                ]);
            } else {
                $original = WorkspaceSettings::save($section, $input);
                if ($section === 'layout') {
                    $selected = self::selected();
                    $selected['appearance'] = ($input['compact'] ?? '') === '1';
                    self::store($selected);
                }
            }
            $revision = self::revision();
            $DB->commit();
            unset($_SESSION['glpimenu']);
            return ['revision' => $revision, 'original' => $original];
        } catch (Throwable $error) {
            $DB->rollBack();
            throw $error;
        }
    }

    private static function toggle(mixed $key, mixed $enabled): void
    {
        if (!in_array($key, ['interface', 'workspace', 'mailer', 'notifications', 'knowledge'], true) || !in_array($enabled, ['0', '1'], true)) {
            throw new InvalidArgumentException();
        }
        $selected = self::selected();
        $selected[$key] = $enabled === '1';
        if ($key === 'notifications') {
            $profiles = explode(',', NotificationSettings::get('agent_profiles'));
            NotificationSettings::save([
                'notifications' => $enabled,
                'agent_profiles' => array_intersect($profiles, array_keys(NotificationSettings::profiles())),
            ]);
        } elseif ($key === 'knowledge') {
            KnowledgeSettings::save(['knowledge' => $enabled]);
        }
        self::store($selected);
    }

    private static function store(array $selected): void
    {
        $json = json_encode($selected, JSON_THROW_ON_ERROR);
        Config::setConfigurationValues(self::CONTEXT, ['modules' => $json]);
        if (self::selected() !== $selected) {
            throw new \RuntimeException('Module settings not saved');
        }
    }
}
