<?php
/**
 * hook.php — lifecycle hooks for superpowers v2.
 */

use GlpiPlugin\Superpowers\Modules;
use GlpiPlugin\Superpowers\Notifications;

function plugin_superpowers_before_update(Ticket $ticket): void
{
    PluginSuperpowersTicketDetails::suppressAssignmentNotification($ticket);
    Notifications::beforeUpdate($ticket);
}

function plugin_superpowers_followup_added(ITILFollowup $followup): void
{
    plugin_superpowers_set_internal_note_solved($followup);
    Notifications::added($followup);
}

function plugin_superpowers_install(): bool
{
    if (Modules::conflict() || !PluginSuperpowersHook::installSchema()) {
        return false;
    }
    Notifications::install();
    return true;
}

function plugin_superpowers_uninstall(): bool
{
    if (!PluginSuperpowersHook::uninstallSchema()) {
        return false;
    }
    Notifications::uninstall();
    $keys = array_keys(Config::getConfigurationValues('plugin:superpowers'));
    $policies = preg_grep('/^creation_[0-9]+_[0-9]+$/D', $keys);
    // Older installations can still have keys retired with the shared workspace.
    Config::deleteConfigurationValues('plugin:superpowers', array_merge(
        array_keys(PluginSuperpowersConfig::interfaceOptions()), $policies, ['unified_replies', 'show_action_solution', 'modules', 'workspace', 'branding', 'knowledge', 'notifications'],
    ));
    unset($_SESSION['glpimenu'], $_SESSION['superpowers_creation_menu']);
    $files_root = GLPI_PLUGIN_DOC_DIR . '/superpowers';
    if (is_dir($files_root)) {
        PluginSuperpowersHook::rmdirRecursive($files_root);
    }
    return true;
}

/**
 * Prevent native Ticket templates from exposing costs to users without
 * GLPI's dedicated ticket-cost permission.
 */
function plugin_superpowers_filter_notification_template_data(NotificationTargetTicket $target): void
{
    if (!PluginSuperpowersConfig::isComposeNotificationTarget($target) || Session::haveRight('ticketcost', READ)) {
        return;
    }

    foreach ([
        '##ticket.costfixed##',
        '##ticket.costmaterial##',
        '##ticket.costtime##',
        '##ticket.totalcost##',
        '##ticket.numberofcosts##',
    ] as $tag) {
        unset($target->data[$tag]);
    }
    unset($target->data['costs']);
}

/**
 * Keep followups submitted by Ticketmailer's native Internal-note form private.
 */
function plugin_superpowers_force_internal_note_private(ITILFollowup $followup): void
{
    if (($followup->input['_superpowers_internal_note'] ?? null) !== '1') {
        return;
    }
    $followup->input['is_private'] = 1;
    $ticket = new Ticket();
    $expected = filter_var($followup->input['_superpowers_expected_status'] ?? null, FILTER_VALIDATE_INT);
    $waiting = !empty($followup->input['pending']);
    $solved = ($followup->input['_superpowers_set_solved'] ?? null) === '1';
    try {
        if (($followup->input['itemtype'] ?? '') !== Ticket::class
            || !$ticket->getFromDB((int) ($followup->input['items_id'] ?? 0))) {
            throw new InvalidArgumentException(__('GLPI does not allow adding a followup to this ticket.', 'superpowers'));
        }
        PluginSuperpowersTimeline::validateSubmission($ticket, $expected === false ? -1 : $expected, $waiting, $solved);
        // Snapshot the explicit form action before native templates are expanded.
        $followup->input['_superpowers_target_status'] = $solved ? Ticket::SOLVED : ($waiting ? Ticket::WAITING : (int) $ticket->getField('status'));
        $followup->input = PluginSuperpowersTimeline::preserveStatus($followup->input);
    } catch (InvalidArgumentException $error) {
        Session::addMessageAfterRedirect($error->getMessage(), false, ERROR);
        $followup->input = false;
    }
}

/** Native templates and pending=0 must not turn a note into an implicit reopen. */
function plugin_superpowers_prepare_internal_note(ITILFollowup $followup): void
{
    if (($followup->input['_superpowers_internal_note'] ?? null) !== '1') {
        return;
    }
    $ticket = new Ticket();
    $expected = (int) ($followup->input['_superpowers_expected_status'] ?? -1);
    $target = (int) $followup->input['_superpowers_target_status'];
    $waiting = $target === Ticket::WAITING && $target !== $expected;
    $solved = $target === Ticket::SOLVED && $target !== $expected;
    try {
        if (!$ticket->getFromDB((int) $followup->input['items_id'])) {
            throw new InvalidArgumentException(__('GLPI does not allow adding a followup to this ticket.', 'superpowers'));
        }
        PluginSuperpowersTimeline::validateSubmission($ticket, $expected, $waiting, $solved);
        $followup->input = PluginSuperpowersTimeline::preserveStatus($followup->input);
        $followup->input['is_private'] = 1;
        $followup->input['_job'] = $ticket;
        if ($waiting) {
            $followup->input['pending'] = 1;
        }
    } catch (InvalidArgumentException $error) {
        Session::addMessageAfterRedirect($error->getMessage(), false, ERROR);
        $followup->input = false;
    }
}

/** Apply only an explicitly requested, still-permitted solution after the note. */
function plugin_superpowers_set_internal_note_solved(ITILFollowup $followup): void
{
    if (($followup->input['_superpowers_internal_note'] ?? null) !== '1'
        || $followup->getField('itemtype') !== Ticket::class) {
        return;
    }
    $expected = (int) $followup->input['_superpowers_expected_status'];
    $target = (int) $followup->input['_superpowers_target_status'];
    if ($target === $expected) {
        return;
    }
    $ticket = new Ticket();
    $ok = $ticket->getFromDB((int) $followup->getField('items_id'));
    if ($ok && $target === Ticket::SOLVED) {
        $ok = (int) $ticket->getField('status') === $expected
            && PluginSuperpowersTimeline::canChangeStatus($ticket, Ticket::SOLVED)
            && $ticket->update([
                'id' => (int) $ticket->getID(),
                'status' => Ticket::SOLVED,
                '_disablenotif' => true,
            ]) && $ticket->getFromDB((int) $ticket->getID());
    }
    if (!$ok || (int) $ticket->getField('status') !== $target) {
        Session::addMessageAfterRedirect(
            __('The internal note was added, but the ticket status could not be changed. Check the current ticket status.', 'superpowers'),
            false, ERROR,
        );
    }
}

function plugin_superpowers_post_init(): void
{
    PluginSuperpowersCreation::redirect();
    plugin_superpowers_register_log_tab();
}

function plugin_superpowers_register_log_tab(): void
{
    Plugin::registerClass(
        'PluginSuperpowersLogTab',
        ['addtabon' => ['Ticket']],
    );
}

function plugin_superpowers_item_purge(Ticket $ticket): void
{
    global $DB;
    $tickets_id = (int) $ticket->getField('id');
    $DB->delete(
        'glpi_plugin_superpowers_logs',
        ['tickets_id' => $tickets_id],
    );
}
