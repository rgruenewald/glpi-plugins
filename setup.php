<?php
/**
 * setup.php — plugin registration and metadata for the
 * `ticketmailer` plugin. Sourced by GLPI when the plugin
 * is loaded. Lifecycle callbacks live in `hook.php`.
 */

define('PLUGIN_TICKETMAILER_VERSION', '3.0.0'); // x-release-please-version
define('PLUGIN_TICKETMAILER_MIN_GLPI', '12.0.0');
define('PLUGIN_TICKETMAILER_MAX_GLPI', '12.0.99');

/**
 * Plugin version. Required by GLPI's plugin loader.
 *
 * @return array<string, mixed>
 */
function plugin_version_ticketmailer(): array
{
    return [
        'version'         => PLUGIN_TICKETMAILER_VERSION,
        'name'            => __('GLPI Ticket Email Client', 'ticketmailer'),
        'author'          => 'Ronny Gruenewald',
        'license'         => 'GPL-3.0-or-later',
        'minGlpiVersion'  => PLUGIN_TICKETMAILER_MIN_GLPI,
        'requirements'    => [
            'php' => ['min' => '8.3.0'],
            'glpi' => [
                'min' => PLUGIN_TICKETMAILER_MIN_GLPI,
                'max' => PLUGIN_TICKETMAILER_MAX_GLPI,
            ],
        ],
    ];
}

/**
 * Runtime init. GLPI includes setup.php inside a closure,
 * so hooks MUST be registered here (global $PLUGIN_HOOKS),
 * not at file top-level.
 */
function plugin_init_ticketmailer(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['ticketmailer'] = true;
    $PLUGIN_HOOKS['redefine_menus']['ticketmailer'] = 'PluginTicketmailerCreation::menu';
    $PLUGIN_HOOKS['menu_toadd']['ticketmailer'] = ['helpdesk' => 'PluginTicketmailerProactive'];
    // GLPI loads timeline tabs asynchronously into the ticket page. Register
    // against the hosting page, not the presence of a form in the initial DOM.
    // During plugin init SCRIPT_NAME may still point to GLPI's front controller.
    $path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? $_SERVER['SCRIPT_NAME'] ?? '', 2)[0]);
    $page = basename($path);
    if ($page !== 'ticket.form.php' && !str_ends_with(dirname($path), '/ticketmailer/front')) {
        $page = '';
    }
    if ($page === 'config.form.php') {
        $PLUGIN_HOOKS['add_javascript']['ticketmailer'] = ['public/js/settings.js'];
    } elseif (in_array($page, ['ticket.form.php', 'compose.php', 'new.php', 'send.php', 'log_entry.php'], true)) {
        $PLUGIN_HOOKS['add_css']['ticketmailer'] = 'public/css/ticketmailer.css';
        if ($page !== 'log_entry.php') {
            $scripts = ['public/js/compose-attachments.js', 'public/js/compose-recipients.js', 'public/js/composer.js', 'public/js/compose-workspace.js'];
            if (in_array($page, ['new.php', 'send.php'], true)) {
                array_unshift($scripts, 'public/js/proactive-images.js');
            }
            if ($page === 'ticket.form.php') {
                $scripts[] = 'public/js/ticket-timeline.js';
                $scripts[] = 'public/js/compose-modal.js';
                $scripts[] = 'public/js/compose-dock.js';
            }
            $PLUGIN_HOOKS['add_javascript']['ticketmailer'] = $scripts;
        }
    }

    PluginTicketmailerConfig::applyTimelineOrderForCurrentTicket();

    $PLUGIN_HOOKS['timeline_answer_actions']['ticketmailer']
        = 'PluginTicketmailerTimelineAction::getAnswerActions';
    $PLUGIN_HOOKS['timeline_actions']['ticketmailer']
        = 'PluginTicketmailerTimelineAction::displayActions';
    $PLUGIN_HOOKS['pre_item_update']['ticketmailer'] = [
        Ticket::class => 'PluginTicketmailerTicketDetails::suppressAssignmentNotification',
    ];
    $PLUGIN_HOOKS['pre_item_add']['ticketmailer'] = [
        Ticket::class => 'PluginTicketmailerCreation::guard',
        ITILFollowup::class => 'plugin_ticketmailer_force_internal_note_private',
        ITILSolution::class => 'PluginTicketmailerTicketupdate::prepareLinkedSolution',
    ];
    // Business rules can change the target entity during prepareInputForAdd.
    $PLUGIN_HOOKS['post_prepareadd']['ticketmailer'] = [
        Ticket::class => 'PluginTicketmailerCreation::guard',
        ITILFollowup::class => 'plugin_ticketmailer_prepare_internal_note',
    ];
    $PLUGIN_HOOKS['item_add']['ticketmailer'] = [
        ITILFollowup::class => 'plugin_ticketmailer_set_internal_note_solved',
    ];
    $PLUGIN_HOOKS['item_get_datas']['ticketmailer'] = [
        NotificationTargetTicket::class => 'plugin_ticketmailer_filter_notification_template_data',
    ];
    $PLUGIN_HOOKS['config_page']['ticketmailer'] = 'front/config.form.php';
    $PLUGIN_HOOKS['post_init']['ticketmailer'] = 'plugin_ticketmailer_post_init';
    $PLUGIN_HOOKS['item_purge']['ticketmailer'] = [
        'Ticket' => 'plugin_ticketmailer_item_purge',
    ];
}

/**
 * Plugin prerequisites. Required by GLPI's plugin loader.
 */
function plugin_ticketmailer_check_prerequisites(): bool
{
    if (version_compare(GLPI_VERSION, PLUGIN_TICKETMAILER_MIN_GLPI, 'lt')
        || version_compare(GLPI_VERSION, PLUGIN_TICKETMAILER_MAX_GLPI, 'gt')) {
        echo sprintf(
            __('This plugin requires GLPI %1$s through %2$s (you have %3$s).', 'ticketmailer'),
            PLUGIN_TICKETMAILER_MIN_GLPI,
            PLUGIN_TICKETMAILER_MAX_GLPI,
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
function plugin_ticketmailer_check_config($verbose = false): bool
{
    return true;
}
