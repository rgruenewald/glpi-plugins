<?php

// Run directly without a GLPI installation.
declare(strict_types=1);

namespace Glpi\Plugin {
    final class Hooks
    {
        public const ADD_CSS = 'add_css';
        public const CONFIG_PAGE = 'config_page';
    }
}

namespace {
    use GlpiPlugin\Superpowers\KnowledgeSettings;

    require __DIR__ . '/../src/WorkspaceSettings.php';
    require __DIR__ . '/../src/KnowledgeSettings.php';
    require __DIR__ . '/../src/Modules.php';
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
        public const ACTIVATED = 1;
        public function find(array $criteria): array { return []; }
        public static bool $active = true;
        public static function isPluginActive(string $name): bool
        {
            if ($name !== 'superpowers') return false;
            return self::$active;
        }
    }

    final class Config
    {
        public static array $data = [];
        public static function getConfigurationValues(string $context, array $keys = []): array
        {
            $values = self::$data[$context] ?? [];
            return $keys ? array_intersect_key($values, array_flip($keys)) : $values;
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
        plugin_init_superpowers();
        return $PLUGIN_HOOKS;
    }

    $article = 'knowbaseitem.form.php?id=42';
    $before = ['plugin:superpowers' => ['other' => 'keep'], 'plugin:other' => ['knowledge' => 'keep']];
    Config::$data = $before;

    $hooks = page($article);
    check(!isset($hooks['add_css']) && !isset($hooks['config_page']), 'off by default and no configuration for readers');
    Session::$admin = true;
    check(page($article)['config_page']['superpowers'] === 'front/config.php', 'configuration right');
    Session::$admin = false;
    Config::$data['plugin:superpowers']['modules'] = '{"knowledge":true}';
    KnowledgeSettings::save(['knowledge' => '1', 'other' => 'ignore']);
    check(Config::$data['plugin:superpowers']['knowledge'] === '{"knowledge":"1"}', 'only knowledge persisted');
    check(is_file(__DIR__ . '/../public/css/knowledge.css'), 'stylesheet present');
    foreach ([$article, 'helpdesk.faq.php'] as $path) {
        check(page($path)['add_css']['superpowers'] === ['css/knowledge.css'], $path);
    }
    check(!isset(page('central.php?next=helpdesk.faq.php')['add_css']), 'no CSS outside article and FAQ');
    \GlpiPlugin\Superpowers\WorkspaceSettings::save('knowledge', ['article_view' => '0']);
    check(!isset(page($article)['add_css']) && KnowledgeSettings::get('knowledge') === '1', 'standard view retains module');
    \GlpiPlugin\Superpowers\WorkspaceSettings::save('knowledge', ['article_view' => '1']);
    check(isset(page($article)['add_css']), 'enhanced view restored');
    Plugin::$active = false;
    check(!isset(page($article)['add_css']) && KnowledgeSettings::get('knowledge') === '1', 'inactive but retained');
    Plugin::$active = true;
    KnowledgeSettings::save([]);
    check(KnowledgeSettings::get('knowledge') === '0' && !isset(page($article)['add_css']), 'unchecked');
    KnowledgeSettings::save(['knowledge' => '1']);
    unset(Config::$data['plugin:superpowers']['modules']);
    check(!KnowledgeSettings::enabled('knowledge'), 'off after disabling module');
    echo "Knowledge Base checks passed.\n";
}
