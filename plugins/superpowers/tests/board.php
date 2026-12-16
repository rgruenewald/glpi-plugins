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
    final class WorkspaceSettings
    {
        public static array $config = [];
        public static array $modules = [];
        public static function get(string $key): string { return self::$config[$key] ?? ''; }
        public static function enabled(string $module): bool { return in_array($module, self::$modules, true); }
    }
}

namespace {
    use GlpiPlugin\Superpowers\Board;
    use GlpiPlugin\Superpowers\Navigation;
    require __DIR__ . '/../src/Navigation.php';
    use GlpiPlugin\Superpowers\WorkspaceSettings;

    require __DIR__ . '/../src/Board.php';

    const READ = 1;
    final class Session
    {
        public static function getLoginUserID(): int { return $_SESSION['user']; }
        public static function getCurrentInterface(): string { return $_SESSION['interface']; }
        public static function getActiveEntities(): array { return [0, 1]; }
    }
    final class Ticket
    {
        public static bool $visible = true;
        public static function canView(): bool { return self::$visible; }
    }
    final class SavedSearch
    {
        public array $fields;
        public static string $type = 'Ticket';
        public static bool $visible = true;
        public function can(int $id, int $right): bool
        {
            $this->fields = ['itemtype' => self::$type];
            return $right === READ && self::$visible;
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
        if (WorkspaceSettings::enabled('navigation')) {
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
    check(!isset(registerPage('ticket.form', ['id' => 42])['post']), 'direct link');
    $land = registerPage('central', ['superpowers' => 'overview'])['post']['superpowers'];
    check(is_callable($land), 'post_init');
    check(\GlpiPlugin\Superpowers\Navigation::landingUrl() === null, 'overview opt out');
    $land = registerPage('central')['post']['superpowers'];
    check(\GlpiPlugin\Superpowers\Navigation::landingUrl() === '/test/front/savedsearch.php?action=load&id=67', 'saved landing');
    check(\GlpiPlugin\Superpowers\Navigation::landingUrl() === null, 'once per session');
    foreach ([[false, 'Ticket'], [true, 'User']] as [$allowed, $type]) {
        SavedSearch::$visible = $allowed;
        SavedSearch::$type = $type;
        unset($_SESSION['ticketworkspace_landed']);
        check(\GlpiPlugin\Superpowers\Navigation::landingUrl() === '/test/front/ticket.php', 'landing fallback');
    }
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
