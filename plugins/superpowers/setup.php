<?php
/**
 * setup.php — plugin registration and metadata for the
 * `superpowers` plugin. Sourced by GLPI when the plugin
 * is loaded. Lifecycle callbacks live in `hook.php`.
 */

use GlpiPlugin\Superpowers\Board;
use GlpiPlugin\Superpowers\Branding;
use GlpiPlugin\Superpowers\WorkspaceSettings;
use GlpiPlugin\Superpowers\KnowledgeSettings;
use GlpiPlugin\Superpowers\Modules;
use GlpiPlugin\Superpowers\Navigation;
use GlpiPlugin\Superpowers\Notifications;
use GlpiPlugin\Superpowers\NotificationSettings;

define('PLUGIN_SUPERPOWERS_VERSION', '3.0.0'); // x-release-please-version
define('PLUGIN_SUPERPOWERS_MIN_GLPI', '12.0.0');
define('PLUGIN_SUPERPOWERS_MAX_GLPI', '12.0.99');

/**
 * Plugin version. Required by GLPI's plugin loader.
 *
 * @return array<string, mixed>
 */
function plugin_version_superpowers(): array
{
    return [
        'version'         => PLUGIN_SUPERPOWERS_VERSION,
        'name'            => __('GLPI Superpowers', 'superpowers'),
        'author'          => 'Ronny Gruenewald',
        'license'         => 'GPL-3.0-or-later',
        'minGlpiVersion'  => PLUGIN_SUPERPOWERS_MIN_GLPI,
        'requirements'    => [
            'php' => ['min' => '8.3.0'],
            'glpi' => [
                'min' => PLUGIN_SUPERPOWERS_MIN_GLPI,
                'max' => PLUGIN_SUPERPOWERS_MAX_GLPI,
            ],
        ],
    ];
}

/**
 * Runtime init. GLPI includes setup.php inside a closure,
 * so hooks MUST be registered here (global $PLUGIN_HOOKS),
 * not at file top-level.
 */
function plugin_init_superpowers(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['superpowers'] = true;
    $path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0]);
    $layoutEditor = false;
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS['config_page']['superpowers'] = 'front/config.php';
        if (str_ends_with($path, '/superpowers/front/config.php')) {
            $layoutEditor = ($_GET['section'] ?? '') === 'navigation' && ($_GET['tab'] ?? 'layout') === 'layout';
            if (($_GET['tab'] ?? '') === 'branding') {
                $PLUGIN_HOOKS['add_css']['superpowers'][] = 'css/brand-editor.css';
                $PLUGIN_HOOKS['add_javascript']['superpowers'][] = 'js/brand-editor.js';
            }
            $PLUGIN_HOOKS['add_css']['superpowers'][] = 'css/modules.css';
            $PLUGIN_HOOKS['add_javascript']['superpowers'][] = 'js/search-groups.js';
            $PLUGIN_HOOKS['add_javascript']['superpowers'][] = 'js/modules.js';
            $PLUGIN_HOOKS['add_javascript']['superpowers'][] = 'js/autosave.js';
        }
    }
    Modules::register(static fn(array $active) => plugin_superpowers_register_modules($active, $path));
    // GLPI emits plugin scripts at the end of the body. Start fetching only
    // the registered visual enhancements with the page's stylesheets.
    foreach (['', '_anonymous_page'] as $suffix) {
        foreach ($PLUGIN_HOOKS['add_javascript' . $suffix]['superpowers'] ?? [] as $script) {
            if (!in_array($script, ['js/navigation.js', 'js/header.js', 'js/overview.js', 'js/details.js', 'js/branding.js'], true)) {
                continue;
            }
            $root = rtrim($GLOBALS['CFG_GLPI']['root_doc'] ?? '', '/');
            $version = \Glpi\Toolbox\FrontEnd::getVersionCacheKey(PLUGIN_SUPERPOWERS_VERSION);
            $PLUGIN_HOOKS['add_header_tag' . $suffix]['superpowers'][] = [
                'tag' => 'link',
                'properties' => ['rel' => 'preload', 'as' => 'script', 'href' => "$root/plugins/superpowers/$script?v=$version"],
            ];
        }
    }
    // The editor also needs the native menu when the module or the current profile is disabled.
    if ($layoutEditor) {
        if (!in_array('js/navigation.js', $PLUGIN_HOOKS['add_javascript']['superpowers'] ?? [], true)) {
            $PLUGIN_HOOKS['add_javascript']['superpowers'][] = 'js/navigation.js';
        }
        $PLUGIN_HOOKS['add_javascript']['superpowers'][] = 'js/menu-editor.js';
    }
}

function plugin_superpowers_register_modules(array $active, string $path): void
{
    global $PLUGIN_HOOKS;

    if (!empty($active['mailer']) && !WorkspaceSettings::allows('mailer')) {
        // Profile selection controls composition, not audit retention or template privacy.
        $active['mailer'] = false;
        $PLUGIN_HOOKS['post_init']['superpowers'] = 'plugin_superpowers_register_log_tab';
        $PLUGIN_HOOKS['item_purge']['superpowers'] = [Ticket::class => 'plugin_superpowers_item_purge'];
        $PLUGIN_HOOKS['item_get_datas']['superpowers'] = [
            NotificationTargetTicket::class => 'plugin_superpowers_filter_notification_template_data',
        ];
        $PLUGIN_HOOKS['pre_item_add']['superpowers'] = [ITILFollowup::class => 'plugin_superpowers_reject_stale_note'];
        if (str_ends_with($path, '/superpowers/front/config.form.php')) {
            plugin_superpowers_mail_settings_assets();
        }
    }
    // Each agent owns a separate GLPI menu cache, including fuzzy search.
    if (empty($active['mailer']) && (!empty($_SESSION['superpowers_creation_menu'])
        || isset($_SESSION['glpimenu']['helpdesk']['content']['pluginsuperpowersproactive']))) {
        unset($_SESSION['glpimenu'], $_SESSION['superpowers_creation_menu']);
    }
    if (empty($active['mailer']) && isset($_SESSION['superpowers_timeline'])) {
        PluginSuperpowersConfig::restoreTimelineOrder();
    }
    if ($active === []) {
        return;
    }
    if ($active['mailer']) {
        plugin_superpowers_register_mailer();
    }
    if ($active['notifications'] && NotificationSettings::enabled('notifications')) {
        Notifications::register();
        if (str_ends_with($path, '/front/preference.php')) {
            $PLUGIN_HOOKS['add_javascript']['superpowers'][] = 'js/autosave.js';
        }
        if ($active['mailer']) {
            // GLPI has one callback per plugin, hook and item type. Run mail
            // suppression before the queue module inspects a nested update.
            $PLUGIN_HOOKS['pre_item_update']['superpowers'][Ticket::class] = 'plugin_superpowers_before_update';
            $PLUGIN_HOOKS['item_add']['superpowers'][ITILFollowup::class] = 'plugin_superpowers_followup_added';
        }
    }
    if ($active['appearance'] && WorkspaceSettings::allows('compact') && Session::getLoginUserID() && Session::getCurrentInterface() === 'central') {
        $PLUGIN_HOOKS['add_css']['superpowers'][] = 'css/compact.css';
    }
    if ($active['navigation']) {
        Branding::register();
        Navigation::register();
    }
    if ($active['workspace']) {
        Board::register();
    }
    if ($active['knowledge']
        && in_array(basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? ''),
            ['knowbaseitem.form.php', 'helpdesk.faq.php'], true)
        && KnowledgeSettings::enabled('knowledge') && WorkspaceSettings::allows('knowledge')) {
        $PLUGIN_HOOKS['add_css']['superpowers'][] = 'css/knowledge.css';
    }
}

// A note opened before a profile change must never become a public followup.
function plugin_superpowers_reject_stale_note(ITILFollowup $followup): void
{
    if (($followup->input['_superpowers_internal_note'] ?? null) === '1') {
        $followup->input = false;
    }
}

function plugin_superpowers_mail_settings_assets(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['add_css']['superpowers'][] = 'css/modules.css';
    $PLUGIN_HOOKS['add_javascript']['superpowers'] = ['public/js/settings.js', 'public/js/autosave.js'];
}

function plugin_superpowers_register_mailer(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['redefine_menus']['superpowers'] = 'PluginSuperpowersCreation::menu';
    $PLUGIN_HOOKS['menu_toadd']['superpowers'] = ['helpdesk' => 'PluginSuperpowersProactive'];
    // GLPI loads timeline tabs asynchronously into the ticket page. Register
    // against the hosting page, not the presence of a form in the initial DOM.
    // During plugin init SCRIPT_NAME may still point to GLPI's front controller.
    $path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? $_SERVER['SCRIPT_NAME'] ?? '', 2)[0]);
    $page = basename($path);
    if ($page !== 'ticket.form.php' && !str_ends_with(dirname($path), '/superpowers/front')) {
        $page = '';
    }
    if ($page === 'config.form.php') {
        plugin_superpowers_mail_settings_assets();
    } elseif (in_array($page, ['ticket.form.php', 'compose.php', 'new.php', 'send.php', 'log_entry.php'], true)) {
        $PLUGIN_HOOKS['add_css']['superpowers'][] = 'public/css/superpowers.css';
        if ($page !== 'log_entry.php') {
            $scripts = ['public/js/compose-attachments.js', 'public/js/compose-recipients.js', 'public/js/composer.js', 'public/js/compose-workspace.js'];
            if (in_array($page, ['new.php', 'send.php'], true)) {
                array_unshift($scripts, 'public/js/proactive-images.js');
            }
            if ($page === 'ticket.form.php') {
                $scripts[] = 'public/js/ticket-timeline.js';
                $scripts[] = 'public/js/compose-entry.js';
                $scripts[] = 'public/js/compose-dock.js';
            }
            $PLUGIN_HOOKS['add_javascript']['superpowers'] = $scripts;
        }
    }

    PluginSuperpowersConfig::applyTimelineOrderForCurrentTicket();

    $PLUGIN_HOOKS['timeline_answer_actions']['superpowers']
        = 'PluginSuperpowersTimelineAction::getAnswerActions';
    $PLUGIN_HOOKS['timeline_actions']['superpowers']
        = 'PluginSuperpowersTimelineAction::displayActions';
    $PLUGIN_HOOKS['pre_item_update']['superpowers'] = [
        Ticket::class => 'PluginSuperpowersTicketDetails::suppressAssignmentNotification',
    ];
    $PLUGIN_HOOKS['pre_item_add']['superpowers'] = [
        Ticket::class => 'PluginSuperpowersCreation::guard',
        ITILFollowup::class => 'plugin_superpowers_force_internal_note_private',
        ITILSolution::class => 'PluginSuperpowersTicketupdate::prepareLinkedSolution',
    ];
    // Business rules can change the target entity during prepareInputForAdd.
    $PLUGIN_HOOKS['post_prepareadd']['superpowers'] = [
        Ticket::class => 'PluginSuperpowersCreation::guard',
        ITILFollowup::class => 'plugin_superpowers_prepare_internal_note',
    ];
    $PLUGIN_HOOKS['item_add']['superpowers'] = [
        ITILFollowup::class => 'plugin_superpowers_set_internal_note_solved',
    ];
    $PLUGIN_HOOKS['item_get_datas']['superpowers'] = [
        NotificationTargetTicket::class => 'plugin_superpowers_filter_notification_template_data',
    ];
    $PLUGIN_HOOKS['post_init']['superpowers'] = 'plugin_superpowers_post_init';
    $PLUGIN_HOOKS['item_purge']['superpowers'] = [
        'Ticket' => 'plugin_superpowers_item_purge',
    ];
}

/**
 * Plugin prerequisites. Required by GLPI's plugin loader.
 */
function plugin_superpowers_check_prerequisites(): bool
{
    if (version_compare(GLPI_VERSION, PLUGIN_SUPERPOWERS_MIN_GLPI, 'lt')
        || version_compare(GLPI_VERSION, PLUGIN_SUPERPOWERS_MAX_GLPI, 'gt')) {
        echo sprintf(
            __('This plugin requires GLPI %1$s through %2$s (you have %3$s).', 'superpowers'),
            PLUGIN_SUPERPOWERS_MIN_GLPI,
            PLUGIN_SUPERPOWERS_MAX_GLPI,
            GLPI_VERSION,
        );
        return false;
    }
    return true;
}

/**
 * Plugin config check. Required by GLPI's plugin loader.
 * Returns true unconditionally: this plugin reads SMTP
 * from GLPI's core config and ships no plugin-side form
 * (per spec § A8 / A9).
 */
function plugin_superpowers_check_config($verbose = false): bool
{
    return true;
}
