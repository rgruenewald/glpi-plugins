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
        public const ADD_HEADER_TAG = 'add_header_tag';
        public const ADD_CSS = 'add_css';
        public const ADD_JAVASCRIPT = 'add_javascript';
        public const POST_INIT = 'post_init';
    }
}

namespace Glpi\Toolbox {
    final class FrontEnd {
        public static function getVersionCacheKey(string $version): string { return 'cache-' . $version; }
    }
}

namespace Glpi\UI {
    final class ThemeManager {
        public static function getInstance(): self { return new self(); }
        public function getCoreThemes(): array { return []; }
    }
}

namespace {
    use GlpiPlugin\Superpowers\Branding;
    use GlpiPlugin\Superpowers\Modules;

    require __DIR__ . '/../setup.php';
    require __DIR__ . '/../hook.php';
    foreach (['Modules', 'WorkspaceSettings', 'Navigation', 'Board', 'Branding', 'Notifications', 'NotificationSettings', 'KnowledgeSettings'] as $class) {
        require __DIR__ . '/../src/' . $class . '.php';
    }
    const UPDATE = 2;
    require __DIR__ . '/../inc/config.class.php';
    class Session {
        public static function getLoginUserID(): int { return 1; }
        public static function getCurrentInterface(): string { return 'central'; }
        public static function haveRight($key, $right): bool { return $key === 'config' && $right === UPDATE; }
    }
    class Html {
        public static function generateMenuSession(): array { return $_SESSION['glpimenu'] ?? []; }
    }
    class Ticket {
        public static function canCreate(): bool { return true; }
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
    class Profile {
        public function find($criteria, $order): array { return [['id' => 5, 'name' => 'Agent'], ['id' => 7, 'name' => 'Observer']]; }
    }
    class Config {
        public static function setConfigurationValues($context, $values): void { self::$values = $values + self::$values; }
        public static array $values = [];
        public static function getConfigurationValues($context, $keys = []): array { return self::$values; }
    }
    $DB = new class {
        public bool $transaction = false;
        public bool $locked = false;
        public function getLock(string $name): bool { return !$this->locked && ($this->locked = true); }
        public function releaseLock(string $name): void { $this->locked = false; }
        public function beginTransaction(): void { $this->transaction = true; }
        public function commit(): void { $this->transaction = false; }
        public function rollBack(): void { $this->transaction = false; }
        public function request($query): array { return []; }
    };
    function check(bool $valid, string $reason): void {
        if (!$valid) {
            throw new RuntimeException($reason);
        }
    }
    foreach ([[], ['complete' => '1', 'module' => 'unknown', 'enabled' => '1'],
              ['complete' => '1', 'module' => 'workspace', 'enabled' => 'yes']] as $invalid) {
        try {
            Modules::save('toggle', $invalid);
            throw new RuntimeException('Invalid toggle accepted');
        } catch (InvalidArgumentException $expected) {
            check(!$DB->transaction && !Config::$values, 'rejected toggle left a transaction or settings behind');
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
        $links = array_column(array_column($PLUGIN_HOOKS['add_header_tag']['superpowers'] ?? [], 'properties'), 'href');
        check(in_array('/plugins/superpowers/js/details.js?v=cache-' . PLUGIN_SUPERPOWERS_VERSION, $links, true) === $active['workspace'], 'preload only enabled ticket scripts');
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
    $defaults = ['shape' => 'rectangle', 'logo_action' => 'keep', 'light' => 'default', 'dark' => 'default'];
    $custom = ['light' => 'custom', 'shape' => 'circle', 'light_colors' => array_fill_keys(['menu','text','primary','accent','background'], '#123456')] + $defaults;
    $revision = Modules::revision();
    Modules::save('branding', $custom + ['complete'=>'1', 'revision'=>$revision]);
    check(Modules::revision() !== $revision, 'branding participates in revision');
    check(Branding::read()['light_colors']['menu'] === '#123456', 'custom colors persisted');
    foreach ([['light_colors'=>[]], ['light'=>'other'], ['shape'=>'bad'], ['logo_action'=>'replace', 'logo_png'=>'AAAA'], ['light_colors'=>['menu'=>'bad'] + $custom['light_colors']]] as $invalid) {
        try {
            Branding::save($invalid + $custom);
            throw new RuntimeException('invalid branding accepted');
        } catch (InvalidArgumentException $expected) {
            check($expected->getMessage() === 'branding' || $expected->getMessage() === 'image', 'invalid branding rejected');
        }
    }
    Branding::save(['light'=>'sp-github', 'dark'=>'sp-dracula'] + $defaults);
    check(Branding::read()['light'] === 'sp-github' && Branding::read()['light_colors']['menu'] === '#123456', 'preset preserves custom colors');
    $appearance = Branding::appearance();
    check($appearance['light'] === 'custom' && $appearance['light_colors']['menu'] === '#24292f', 'light preset resolved');
    check($appearance['dark'] === 'custom' && $appearance['dark_colors']['primary'] === '#bd93f9', 'dark preset resolved');
    try {
        Branding::save(['light'=>'sp-dracula'] + $defaults);
        throw new RuntimeException('dark preset accepted for light mode');
    } catch (InvalidArgumentException $expected) {
        check(Branding::read()['light'] === 'sp-github', 'wrong mode rejected');
    }
    Branding::save(['reset_branding'=>'1']);
    check(Branding::read() === [], 'clear overrides');
    $workspace = \GlpiPlugin\Superpowers\WorkspaceSettings::class;
    check($workspace::allows('landing') && $workspace::allows('details'), 'legacy profile inherited independently');
    check(count($workspace::shortcuts()) === 4, 'default shortcuts');
    $computer = 'm' . hash('fnv1a64', '/front/computer.php');
    $_SESSION['glpimenu'] = [['content' => [['page' => '/front/computer.php']]]];
    $workspace::save('layout', ['menu_source' => 'custom', 'header_mode' => 'expanded', 'menu_items' => "help,$computer,tickets"]);
    check($workspace::shortcuts() === ['help', $computer, 'tickets'], 'menu order');
    $_SESSION['glpimenu'] = [];
    $workspace::save('layout', ['menu_source' => 'standard', 'header_mode' => 'expanded', 'menu_items' => '']);
    check($workspace::headerMode() === 'standard' && $workspace::get('compact_header') === '0', 'native keeps density');
    check(count($workspace::shortcuts()) === 3, 'native keeps menu');
    foreach (['tickets,tickets', 'https://example.com', 'm0000000000000000', 'tickets', ['help']] as $invalid) {
        try {
            $workspace::save('layout', ['menu_source' => 'custom', 'header_mode' => 'compact', 'menu_items' => $invalid]);
            throw new RuntimeException('invalid menu accepted');
        } catch (InvalidArgumentException $expected) {
            check(count($workspace::shortcuts()) === 3, 'invalid menu unchanged');
        }
    }
    $_SESSION['glpimenu'] = [['content' => [['page' => '/front/computer.php']]]];
    $workspace::save('layout', ['menu_source' => 'custom', 'header_mode' => 'compact', 'menu_items' => '']);
    check($workspace::shortcuts() === [], 'empty menu');
    $workspace::save('layout', ['edit_shortcuts' => '1', 'shortcuts' => ['tickets', 'help']]);
    foreach (['compact' => ['1','1'], 'standard' => ['0','0'], 'expanded' => ['1','0']] as $mode => $flags) {
        $workspace::save('layout', ['header_mode' => $mode]);
        check([$workspace::get('navigation'), $workspace::get('compact_header')] === $flags, 'mode ' . $mode);
        check($workspace::headerMode() === $mode, 'read mode ' . $mode);
        check($workspace::allows('navigation'), 'profile retained');
    }
    try {
        $workspace::save('layout', ['header_mode' => 'bad']);
        throw new RuntimeException('invalid mode saved');
    } catch (InvalidArgumentException $expected) {
        check($workspace::headerMode() === 'expanded', 'invalid mode rejected');
    }
    $workspace::save('layout', ['compact_header' => '0']);
    check(array_values($workspace::shortcuts()) === ['tickets', 'help'], 'old forms preserve choices');
    try {
        $workspace::save('layout', ['edit_shortcuts' => '1', 'shortcuts' => ['invalid']]);
        throw new RuntimeException('invalid shortcut saved');
    } catch (InvalidArgumentException $expected) {
        check(count($workspace::shortcuts()) === 2, 'invalid shortcuts rejected');
    }
    $workspace::save('layout', ['edit_shortcuts' => '1']);
    check($workspace::shortcuts() === [], 'only more sections');
    check($workspace::get('compact_header') === '0', 'layout can disable compact header');
    $workspace::save('layout', []);
    $workspace::save('overview', ['compact_header' => '1']);
    check($workspace::get('compact_header') === '0', 'missing layout value and stale overview preserve header');
    $workspace::save('layout', ['compact_header' => '1']);
    check($workspace::get('compact_header') === '1', 'layout can restore compact header');
    $revision = Modules::revision();
    $workspace::save('audience', ['feature' => 'details', 'profiles' => ['7']]);
    check($workspace::allows('landing') && !$workspace::allows('details'), 'details do not change landing');
    try {
        Modules::save('details', ['revision' => $revision, 'complete' => '1']);
        throw new RuntimeException('stale form accepted');
    } catch (InvalidArgumentException $expected) {
        check($expected->getMessage() === 'stale', 'stale write rejected');
    }
    foreach (['overview', 'mailer', 'compact', 'knowledge', 'logo'] as $feature) {
        check($workspace::allows($feature), 'unrestricted by default');
        $workspace::save('audience', ['feature' => $feature, 'profiles' => []]);
        check(!$workspace::allows($feature), 'empty audience denies access');
    }
    check(!$DB->locked, 'released lock after stale request');
    try {
        Modules::save('audience', ['feature'=>'mailer', 'profiles'=>['5'], 'complete'=>'1']);
        throw new RuntimeException('missing revision accepted');
    } catch (InvalidArgumentException $expected) {
        check($expected->getMessage() === 'stale', 'revision required without JS');
    }
    foreach (['layout'=>['page_layout','vertical','horizontal'], 'overview'=>['default_dashboard_mini_ticket','disabled','mini_tickets']] as $tab => [$key,$original,$changed]) {
        Config::$values[$key] = $changed;
        try {
            Modules::save($tab, ['complete'=>'1','revision'=>Modules::revision(),'original_default'=>$original,$key=>$original]);
            throw new RuntimeException('stale GLPI default accepted');
        } catch (InvalidArgumentException $expected) {
            check($expected->getMessage() === 'default' && Config::$values[$key] === $changed, 'unrelated save preserves changed default');
        }
    }
    $DB->locked = true;
    try {
        Modules::save('audience', ['feature'=>'mailer', 'profiles'=>['5'], 'complete'=>'1']);
        throw new RuntimeException('concurrent write accepted');
    } catch (InvalidArgumentException $expected) {
        check($expected->getMessage() === 'stale' && $DB->locked && !$DB->transaction, 'competing writer rejected');
    }
    $DB->locked = false;
    $current = json_decode(Config::$values['workspace'], true);
    $current['profiles_details'] = '5';
    Config::$values['workspace'] = json_encode($current);
    $snapshot = Modules::formSnapshot();
    check($workspace::allows('details') && $snapshot['revision'] === Modules::revision(), 'rendered profiles match revision, not cached registration');
    Modules::save('audience', ['feature'=>'logo', 'profiles'=>[], 'complete'=>'1', 'revision'=>Modules::revision()]);
    check($workspace::allows('details') && !$DB->locked, 'read current profiles under lock');
    check(!Modules::enabled('mailer') && Modules::active('mailer'), 'mailer administration survives exclusion');
    $PLUGIN_HOOKS = [];
    plugin_init_superpowers();
    check(($PLUGIN_HOOKS['post_init']['superpowers'] ?? '') === 'plugin_superpowers_register_log_tab', 'history without composition');
    check(!isset($PLUGIN_HOOKS['timeline_actions']) && isset($PLUGIN_HOOKS['item_add']['superpowers'][Ticket::class]), 'queue independent of mailer audience');
    $workspace::save('audience', ['feature' => 'mailer', 'profiles' => ['5']]);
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
