<?php

// Isolated registration/landing contract. Run directly, without GLPI.
declare(strict_types=1);

namespace Glpi\Plugin {
    final class Hooks
    {
        public const ADD_CSS = 'css';
        public const ADD_JAVASCRIPT = 'js';
        public const ADD_HEADER_TAG = 'header';
        public const POST_INIT = 'post';
    }
}

namespace GlpiPlugin\Superpowers {
    final class StandardFilters
    {
        public static function matches(): array { return ['open' => 67]; }
        public static function available(?array $matches = null): array
        {
            return [
                'open' => ['group'=>'Team', 'label'=>'Open', 'saved'=>67, 'query'=>[]],
                'free' => ['group'=>'Team', 'label'=>'Free', 'saved'=>null, 'query'=>['sort'=>[19]]],
            ];
        }
        public static function groups(string $raw): array { return ['team'=>['enabled'=>true,'ids'=>[12]]]; }
        public static function editor(): array { return ['groups'=>['team'=>'Team']]; }
        public static function hidden(string $raw): array { return [13]; }
    }
    final class WorkspaceSettings
    {
        public static array $config = [];
        public static array $modules = [];
        public static function get(string $key): string { return self::$config[$key] ?? ''; }
        public static function allows(string $feature): bool
        {
            $selection = self::$config['profiles_' . $feature] ?? (in_array($feature, ['details', 'landing', 'navigation'], true)
                ? self::get('agent_profiles') : null);
            return $selection === null || in_array((string) $_SESSION['glpiactiveprofile']['id'], array_map('trim', explode(',', $selection)), true);
        }
        public static function effective(string $key): string { return self::get($key); }
        public static function enabled(string $module): bool { return in_array($module, self::$modules, true) && self::allows($module); }
    }
}

namespace {
    use GlpiPlugin\Superpowers\Board;
    use GlpiPlugin\Superpowers\Navigation;
    require __DIR__ . '/../src/Navigation.php';
    use GlpiPlugin\Superpowers\WorkspaceSettings;

    require __DIR__ . '/../src/Board.php';

    const READ = 1;
    const UPDATE = 2;
    final class Session
    {
        public static function haveRight($key, $right): bool { return !empty($_SESSION['config']); }
        public static function getLoginUserID(): int { return $_SESSION['user']; }
        public static function getCurrentInterface(): string { return $_SESSION['interface']; }
        public static function getActiveEntities(): array { return [0, 1]; }
    }
    final class Ticket
    {
        public static bool $visible = true;
        public static function canCreate(): bool { return false; }
        public static function getDefaultSearchRequest(): array { return ['criteria'=>[['field'=>12,'value'=>'notold']]]; }
        public static function canView(): bool { return self::$visible; }
    }
    final class SavedSearch_User
    {
        public static int $favorite = 0;
        public static function getDefault(int $user, string $type): array|false
        {
            return $user === $_SESSION['user'] && $type === 'Ticket' && self::$favorite
                ? ['savedsearches_id' => self::$favorite] : false;
        }
    }
    final class SavedSearch
    {
        public array $fields;
        public static string $type = 'Ticket';
        public static bool $visible = true;
        public function can(int $id, int $right): bool
        {
            $this->fields = ['itemtype' => self::$type];
            return $right === READ && self::$visible && $id !== 99;
        }
    }
    function __(string $message, string $domain): string { return $message; }
    function check(bool $ok, string $label): void
    {
        if (!$ok) {
            throw new RuntimeException($label);
        }
    }
    function registerPage(string $page, array $query = []): array
    {
        global $PLUGIN_HOOKS;
        $PLUGIN_HOOKS = [];
        $_GET = $query;
        $_SERVER['REQUEST_URI'] = '/test/front/' . $page . '.php?' . http_build_query($query);
        if (in_array('navigation', WorkspaceSettings::$modules, true)) {
            Navigation::register();
        }
        Board::register();
        foreach (['css', 'js'] as $type) {
            foreach ($PLUGIN_HOOKS[$type]['superpowers'] ?? [] as $asset) {
                check(is_file(__DIR__ . '/../public/' . $asset), $asset);
            }
        }
        return $PLUGIN_HOOKS;
    }
    $CFG_GLPI = ['root_doc' => '/test/'];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SESSION = ['user' => 72, 'interface' => 'central', 'glpiactiveprofile' => ['id' => 83], 'glpientity_fullstructure' => true];
    $groups = [['label' => '<Group>', 'ids' => [67, 68]]];
    WorkspaceSettings::$config = ['logo' => 'tickets', 'landing' => '1', 'searches' => json_encode(['groups' => $groups, 'landing' => 67])];
    check(registerPage('ticket') === [], 'disabled');
    WorkspaceSettings::$modules = ['navigation', 'details'];
    check(registerPage('central')['js']['superpowers'] === ['js/logo.js'], 'no agent profiles');
    WorkspaceSettings::$config['agent_profiles'] = '183, 83';
    WorkspaceSettings::$config['profiles_navigation'] = '';
    check(isset(registerPage('central')['post']) && !isset(registerPage('central')['css']), 'landing independent of shortcuts');
    unset(WorkspaceSettings::$config['profiles_navigation']);
    check(in_array('js/header.js', registerPage('central')['js']['superpowers'], true), 'compact for allowed profiles');
    WorkspaceSettings::$config['compact_header'] = '0';
    $expanded = registerPage('central')['js']['superpowers'];
    check(in_array('js/navigation.js', $expanded, true) && !in_array('js/header.js', $expanded, true), 'expanded');
    check(!isset(registerPage('ticket.form', ['id' => 42])['post']), 'direct link');
    $land = registerPage('central', ['superpowers' => 'overview'])['post']['superpowers'];
    check(is_callable($land), 'post_init');
    check(\GlpiPlugin\Superpowers\Navigation::landingUrl() === null, 'overview opt out');
    $land = registerPage('central')['post']['superpowers'];
    check(\GlpiPlugin\Superpowers\Navigation::landingUrl() === '/test/front/savedsearch.php?action=load&id=67', 'saved landing');
    check(\GlpiPlugin\Superpowers\Navigation::landingUrl() === null, 'once per session');
    foreach ([42 => 42, 99 => 67] as $favorite => $expected) {
        unset($_SESSION['ticketworkspace_landed']);
        SavedSearch_User::$favorite = $favorite;
        check(GlpiPlugin\Superpowers\Navigation::landingUrl() === '/test/front/savedsearch.php?action=load&id=' . $expected, 'personal default before shared fallback');
    }
    SavedSearch_User::$favorite = 0;
    foreach ([[false, 'Ticket'], [true, 'User']] as [$allowed, $type]) {
        SavedSearch::$visible = $allowed;
        SavedSearch::$type = $type;
        unset($_SESSION['ticketworkspace_landed']);
        check(\GlpiPlugin\Superpowers\Navigation::landingUrl() === '/test/front/ticket.php', 'landing fallback');
    }
    unset($_SESSION['ticketworkspace_landed']);
    SavedSearch_User::$favorite = 99;
    parse_str(parse_url(GlpiPlugin\Superpowers\Navigation::landingUrl(), PHP_URL_QUERY), $params);
    check($params['criteria'][0]['value'] === 'notold' && $params['reset'] === 'reset' && $params['savedsearches_id'] === '0', 'discard inaccessible defaults');
    SavedSearch_User::$favorite = 0;
    $original = WorkspaceSettings::$config['searches'];
    WorkspaceSettings::$config['searches'] = json_encode(['groups'=>[['label'=>'Support','ids'=>[18,14]]]]);
    $choices = Navigation::landingGroups([12=>'One', 13=>'Hidden', 14=>'Two', 18=>'First', 67=>'Old', 81=>'Other'], 'Others');
    check($choices === [
        ['label'=>'Team','options'=>[67=>'Open','preset:free'=>'Free',12=>'One']],
        ['label'=>'Support','options'=>[18=>'First',14=>'Two']],
        ['label'=>'Others','options'=>[81=>'Other']],
    ], 'sidebar order, shared filters and presets');
    WorkspaceSettings::$config['landing_preset'] = 'free';
    SavedSearch::$type = 'Ticket';
    foreach ([0 => '/test/front/ticket.php?reset=reset&sort%5B0%5D=19', 42 => '/test/front/savedsearch.php?action=load&id=42'] as $favorite => $expected) {
        unset($_SESSION['ticketworkspace_landed']);
        SavedSearch_User::$favorite = $favorite;
        check(Navigation::landingUrl() === $expected, 'preset fallback after personal default');
    }
    unset(WorkspaceSettings::$config['landing_preset']);
    WorkspaceSettings::$config['searches'] = $original;
    WorkspaceSettings::$modules = ['details'];
    check(registerPage('ticket.form') === [], 'new ticket unchanged');
    check(registerPage('ticket.form', ['id' => 42])['js']['superpowers'] === ['js/details.js'], 'independent details');
    WorkspaceSettings::$config['agent_profiles'] = '183';
    check(registerPage('ticket.form', ['id' => 42]) === [], 'exact profile');
    WorkspaceSettings::$modules = ['overview'];
    $hooks = registerPage('ticket');
    check($hooks['js']['superpowers'] === ['js/overview.js'], 'independent overview');
    $context = json_decode($hooks['header']['superpowers'][0]['properties']['content'], true);
    check(!$context['agent'] && $context['groups'] === $groups && $context['multiple'], 'context');
    check(!$context['manageGroups'], 'no configuration shortcut without update permission');
    $_SESSION['config'] = true;
    $context = json_decode(registerPage('ticket')['header']['superpowers'][0]['properties']['content'], true);
    check($context['manageGroups'], 'configuration shortcut with update permission');
    check(registerPage('central') === [], 'overview route');
    WorkspaceSettings::$modules = ['navigation', 'overview', 'details'];
    $_SESSION['interface'] = 'helpdesk';
    check(registerPage('ticket') === [], 'helpdesk');
    $_SESSION['interface'] = 'central';
    Ticket::$visible = false;
    check(registerPage('ticket') === [], 'ticket rights');
    Ticket::$visible = true;
    $_SESSION['user'] = 0;
    check(registerPage('ticket') === [], 'anonymous');
    echo "Board registration and landing OK\n";
}
