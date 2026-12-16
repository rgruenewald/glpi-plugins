<?php
/** Registration matrix without a GLPI installation. */
declare(strict_types=1);

namespace Glpi\Plugin {
    final class Hooks
    {
        public const ITEM_PURGE = 'item_purge';
        public const PRE_ITEM_UPDATE = 'pre_item_update';
        public const POST_PREPAREUPDATE = 'post_prepareupdate';
        public const PRE_ITEM_ADD = 'pre_item_add';
        public const ITEM_ADD = 'item_add';
        public const ADD_CSS = 'add_css';
        public const ADD_JAVASCRIPT = 'add_javascript';
        public const POST_INIT = 'post_init';
    }
}

namespace {
    use GlpiPlugin\Superpowers\Modules;

    require __DIR__ . '/../setup.php';
    require __DIR__ . '/../hook.php';
    foreach (['Modules', 'WorkspaceSettings', 'Navigation', 'Board', 'Notifications', 'NotificationSettings', 'KnowledgeSettings'] as $class) {
        require __DIR__ . '/../src/' . $class . '.php';
    }
    const UPDATE = 2;
    require __DIR__ . '/../inc/config.class.php';
    class Session {
        public static function getLoginUserID(): int { return 1; }
        public static function getCurrentInterface(): string { return 'central'; }
        public static function haveRight($key, $right): bool { return $key === 'config' && $right === UPDATE; }
    }
    class Ticket {
        public static function canView(): bool { return true; }
    }
    class Plugin {
        public const ACTIVATED = 1;
        public static string $legacy = '';
        public function find(array $criteria): array {
            return $criteria['state'] === self::ACTIVATED && in_array(self::$legacy, $criteria['directory'], true)
                ? [['directory' => self::$legacy]] : [];
        }
        public static int $checks = 0;
        public static function isPluginActive($key): bool {
            ++self::$checks;
            return $key === 'superpowers' || $key === self::$legacy;
        }
        public static function registerClass(...$args): void {}
    }
    class Config {
        public static array $values = [];
        public static function getConfigurationValues($context, $keys = []): array { return self::$values; }
    }
    $DB = new class {
        public function request($query): array { return []; }
    };
    function check(bool $valid, string $reason): void {
        if (!$valid) {
            throw new RuntimeException($reason);
        }
    }
    $CFG_GLPI = ['root_doc' => ''];
    $_SERVER['REQUEST_URI'] = '/front/ticket.form.php?id=42';
    $_GET = ['id' => 42];
    $_SESSION['glpiactiveprofile']['id'] = 5;
    plugin_init_superpowers();
    $base = $PLUGIN_HOOKS;
    check(array_keys($base) === ['csrf_compliant', 'config_page'], 'only administration on a clean install');
    Config::$values = [
        'workspace' => '{"details":"1","logo":"tickets","agent_profiles":"5"}',
        'notifications' => '{"notifications":"1","agent_profiles":"5"}',
        'knowledge' => '{"knowledge":"1"}',
    ];
    for ($mask = 0; $mask < (1 << count(Modules::KEYS)); ++$mask) {
        $active = [];
        foreach (Modules::KEYS as $bit => $key) {
            $active[$key] = (bool) ($mask & (1 << $bit));
        }
        Config::$values['modules'] = json_encode($active);
        $PLUGIN_HOOKS = [];
        Plugin::$checks = 0;
        plugin_init_superpowers();
        check(Plugin::$checks <= 1, 'at most one activation check without predecessors');
        $scripts = $PLUGIN_HOOKS['add_javascript']['superpowers'] ?? [];
        $css = $PLUGIN_HOOKS['add_css']['superpowers'] ?? [];
        check(in_array('js/logo.js', $scripts, true) === $active['navigation'], 'independent logo');
        check(in_array('js/details.js', $scripts, true) === $active['workspace'], 'workspace');
        check(in_array('css/compact.css', $css, true) === $active['appearance'], 'appearance');
        check(in_array('public/js/compose-dock.js', $scripts, true) === $active['mailer'], 'mailer');
        check(!in_array('css/knowledge.css', $css, true), 'no article CSS on tickets');
        check(isset($PLUGIN_HOOKS['item_add']['superpowers'][Ticket::class]) === $active['notifications'], 'queue');
        if ($active['mailer'] && $active['notifications']) {
            check($PLUGIN_HOOKS['pre_item_update']['superpowers'][Ticket::class] === 'plugin_superpowers_before_update', 'update collision');
            check($PLUGIN_HOOKS['item_add']['superpowers'][ITILFollowup::class] === 'plugin_superpowers_followup_added', 'followup collision');
        }
    }
    try {
        Modules::register(static function (): void {
            throw new LogicException('interrupted registration');
        });
    } catch (LogicException $error) {
        check($error->getMessage() === 'interrupted registration', 'propagate registration errors');
    }
    Plugin::$legacy = 'ticketboard';
    check(!Modules::enabled('mailer'), 'no registration snapshot after exception');
    Plugin::$legacy = '';
    check(Modules::enabled('mailer'), 'live state after conflict clears');
    // A settings change by one administrator cannot clear another user's session.
    $agent = ['superpowers_creation_menu' => true, 'glpimenu' => ['exclusive']];
    $_SESSION = ['glpimenu' => ['native']];
    $enabled = Config::$values['modules'];
    Config::$values['modules'] = '{}';
    plugin_init_superpowers();
    check($_SESSION['glpimenu'] === ['native'], 'native menu retained');
    $_SESSION = $agent;
    plugin_init_superpowers();
    check($_SESSION === [], 'cached exclusive menu cleared on next agent request');
    $_SESSION = ['glpitimeline_order' => 'reverse', 'superpowers_timeline' => ['original' => 'natural', 'applied' => 'reverse']];
    plugin_init_superpowers();
    check($_SESSION === ['glpitimeline_order' => 'natural'], 'restore native order after deactivation');
    $_SESSION['glpimenu']['helpdesk']['content']['pluginsuperpowersproactive'] = ['page' => 'new.php'];
    plugin_init_superpowers();
    check(!isset($_SESSION['glpimenu']), 'standard mail menu cleared on next agent request');
    $agent += ['glpitimeline_order' => 'reverse', 'superpowers_timeline' => ['original' => null, 'applied' => 'reverse']];
    Config::$values['modules'] = $enabled;
    foreach (['ticketmailer','agentnotifications','ticketworkspace','knowledgebase','ticketboard'] as $old) {
        Plugin::$legacy = $old;
        $_SESSION = $agent;
        $PLUGIN_HOOKS = [];
        plugin_init_superpowers();
        check($_SESSION === [], 'cached menu cleared on conflict');
        check($PLUGIN_HOOKS === $base && !Modules::enabled('mailer'), 'legacy overlap: ' . $old);
    }
    echo "64 module combinations and predecessor exclusions passed.\n";
}
