<?php

// Run directly without a GLPI installation.
declare(strict_types=1);

namespace Glpi\Plugin {
    final class Hooks
    {
        public const ADD_CSS = 'css';
        public const CONFIG_PAGE = 'config';
    }
}

namespace {
    use GlpiPlugin\Knowledgebase\Settings;

    require __DIR__ . '/../src/Settings.php';
    require __DIR__ . '/../setup.php';
    require __DIR__ . '/../hook.php';

    const UPDATE = 2;

    final class Session
    {
        public static bool $admin = false;
        public static function haveRight(string $key, int $right): bool
        {
            return self::$admin && $key === 'config' && $right === UPDATE;
        }
    }

    final class Plugin
    {
        public static bool $active = true;
        public static function isPluginActive(string $name): bool
        {
            check($name === 'knowledgebase', 'unexpected plugin lookup');
            return self::$active;
        }
    }

    final class Config
    {
        public static array $data = [];
        public static function getConfigurationValues(string $context, array $keys): array
        {
            return array_intersect_key(self::$data[$context] ?? [], array_flip($keys));
        }
        public static function setConfigurationValues(string $context, array $values): void
        {
            self::$data[$context] = $values + (self::$data[$context] ?? []);
        }
        public static function deleteConfigurationValues(string $context, array $keys): void
        {
            foreach ($keys as $key) {
                unset(self::$data[$context][$key]);
            }
        }
    }

    function check(bool $ok, string $label): void
    {
        if (!$ok) {
            throw new RuntimeException($label);
        }
    }

    function page(string $path): array
    {
        global $PLUGIN_HOOKS;
        $PLUGIN_HOOKS = [];
        $_SERVER['REQUEST_URI'] = '/glpi/front/' . $path;
        plugin_init_knowledgebase();
        return $PLUGIN_HOOKS;
    }

    $article = 'knowbaseitem.form.php?id=42';
    $before = ['plugin:knowledgebase' => ['other' => 'keep'], 'plugin:other' => ['settings' => 'keep']];
    Config::$data = $before;
    check(plugin_knowledgebase_install() && Config::$data === $before, 'clean install');
    $hooks = page($article);
    check(!isset($hooks['css']) && !isset($hooks['config']), 'off by default and no configuration for readers');
    Session::$admin = true;
    check(page($article)['config']['knowledgebase'] === 'front/config.php', 'configuration right');
    Session::$admin = false;
    Settings::save(['knowledge' => '1', 'other' => 'ignore']);
    check(Config::$data['plugin:knowledgebase']['settings'] === '{"knowledge":"1"}', 'only knowledge persisted');
    check(is_file(__DIR__ . '/../public/css/knowledge.css'), 'stylesheet present');
    foreach ([$article, 'helpdesk.faq.php'] as $path) {
        check(page($path)['css']['knowledgebase'] === ['css/knowledge.css'], $path);
    }
    check(!isset(page('central.php?next=helpdesk.faq.php')['css']), 'no CSS outside article and FAQ');
    Plugin::$active = false;
    check(!isset(page($article)['css']) && Settings::get('knowledge') === '1', 'inactive but retained');
    Plugin::$active = true;
    Settings::save([]);
    check(Settings::get('knowledge') === '0' && !isset(page($article)['css']), 'unchecked');
    Settings::save(['knowledge' => '1']);
    check(plugin_knowledgebase_uninstall() && Config::$data === $before, 'only own settings deleted');
    check(!Settings::enabled('knowledge'), 'off after uninstall');
    echo "Knowledge Base checks passed.\n";
}
