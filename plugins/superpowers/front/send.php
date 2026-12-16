<?php
/**
 * front/send.php — v2 send pipeline:
 * parseRaw → mailbox guard → audit intent → SMTP once → timeline followup.
 */

require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

if (($_POST['delivery_mode'] ?? 'email') !== 'email' || ($_POST['reply_action'] ?? 'send') !== 'send') {
    $error = new \Glpi\Exception\Http\BadRequestHttpException();
    $error->setMessageToDisplay(__('Unsupported delivery mode.', 'superpowers'));
    throw $error;
}

$tickets_id = (int) ($_POST['tickets_id'] ?? 0);
$ticket = new Ticket();
$user_id = (int) Session::getLoginUserID();
$proactive_context = null;
if (!empty($_POST['compose_token'])) {
    $proactive_context = PluginSuperpowersProactive::context((string) $_POST['compose_token'], $user_id);
    if ($proactive_context === null || !PluginSuperpowersProactive::canUse((int) $proactive_context['entities_id'])) {
        PluginSuperpowersConfig::displayRightError();
    }
    $tickets_id = 0;
} elseif ($tickets_id <= 0 || !$ticket->getFromDB($tickets_id) || !PluginSuperpowersTimelineAction::canUse($ticket)) {
    PluginSuperpowersConfig::displayRightError();
}
$action = $proactive_context ?? PluginSuperpowersActionstate::replyContext(
    (string) ($_POST['reply_token'] ?? ''), $tickets_id, $user_id,
);
if (!$action) {
    PluginSuperpowersConfig::displayRightError();
}
// Keep the lock through validation, audit, SMTP and timeline documentation.
$lock = PluginSuperpowersActionstate::lock($action);
$state = PluginSuperpowersActionstate::state($action);
if ($state['phase'] !== 'open' || $action['expires'] <= time()) {
    Session::addMessageAfterRedirect(__('This message has already been submitted. Check the ticket before sending again.', 'superpowers'), true, WARNING);
    Html::redirect($state['tickets_id'] > 0 ? Ticket::getFormURLWithID((int) $state['tickets_id']) : Ticket::getSearchURL());
    exit;
}
if ($proactive_context !== null) {
    $entity = filter_var($_POST['sender_entity'] ?? $proactive_context['entities_id'], FILTER_VALIDATE_INT);
    if ($entity === false || !PluginSuperpowersProactive::canUse($entity)) { PluginSuperpowersConfig::displayRightError(); }
    $proactive_context = PluginSuperpowersProactive::selectEntity($action, $entity);
    PluginSuperpowersProactive::enterEntity($proactive_context);
}
$web = PluginSuperpowersConfig::getWebDir();
$errors = [];
$submission = null;
try {
    $submission = PluginSuperpowersSubmission::fromPost($_POST, $proactive_context !== null);
    if ($submission->action !== PluginSuperpowersSubmission::CREATE) {
        $submission->validate($ticket);
    }
} catch (InvalidArgumentException $error) {
    $errors[] = $error->getMessage();
}
$message = PluginSuperpowersComposer::readMessage($_POST, $tickets_id, $submission);
$errors = array_merge($errors, $message['errors']);
$recipients_to = $message['recipients_to'];
$recipients_cc = $message['recipients_cc'];
$body_html = $message['body_html'];
$selected_history_attachments = $message['selected_history_attachments'];

$mailbox_context = $proactive_context === null
    ? 'ticket:' . $tickets_id
    : 'new:' . $proactive_context['token'] . ':' . $proactive_context['entities_id'];
$mailbox = PluginSuperpowersComposer::checkMailbox($_POST, $message, $mailbox_context);
$mailbox_matches = $mailbox['mailbox_matches'];
$mailbox_override = $mailbox['mailbox_override'];
if ($mailbox_matches !== [] && !$mailbox_override) {
    $errors[] = sprintf(
        __('Recipient(s) match an active incoming mailbox login: %s. Confirm the override to send anyway. Aliases, forwarding, and non-email logins are not detected.', 'superpowers'),
        implode(', ', $mailbox_matches),
    );
}

if ($proactive_context === null && $selected_history_attachments !== []) {
    try {
        PluginSuperpowersHistory::validateSelectedAttachments($ticket, $selected_history_attachments);
    } catch (InvalidArgumentException) {
        $errors[] = __('A selected history attachment is no longer available.', 'superpowers');
    }
}

$sender = Config::getEmailSender((int) ($proactive_context['entities_id'] ?? $ticket->getField('entities_id')));
if (!filter_var($sender['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
    $errors[] = __('No valid sender is configured for the ticket entity.', 'superpowers');
}
$ticket_files = GLPI_PLUGIN_DOC_DIR . '/superpowers/';
$upload_root = $proactive_context === null
    ? $ticket_files . $tickets_id
    : PluginSuperpowersActionstate::directory($proactive_context) . '/uploads';
[$uploaded_attachments, $uploaded_images, $upload_errors] = PluginSuperpowersComposer::readUploads($_POST, $upload_root, $body_html);
$errors = array_merge($errors, $upload_errors);

if ($proactive_context !== null) {
    $details = PluginSuperpowersTicketDetails::resolve((int) $proactive_context['entities_id'], (array) ($_POST['details'] ?? []), true, ['cc' => $recipients_cc !== []]);
    $errors = array_merge($errors, $details['errors']);
}
if ($errors !== [] || $submission === null) {
    $values = $mailbox + compact('errors', 'body_html', 'uploaded_attachments', 'uploaded_images');
    $values['subject'] = $message['human_subject'];
    $values['recipients_to_raw'] = $message['recipients_to_raw'];
    $values['recipients_cc_raw'] = $message['recipients_cc_raw'];
    $values['recipients_bcc_raw'] = $message['recipients_bcc_raw'];
    if ($proactive_context !== null) {
        PluginSuperpowersComposeform::newEmail($proactive_context, $details, $values);
    } else {
        Html::header(__('Email reply', 'superpowers'), $_SERVER['PHP_SELF'], 'helpdesk', 'ticket');
        echo PluginSuperpowersComposeform::reply($ticket, $values + [
            'reply_token' => $action['token'],
            'editor_id' => 'body_html',
            'form_id' => 'superpowers-compose',
            'initial_mode' => 'email',
            'requesttypes_id' => $message['requesttypes_id'],
            'new_conversation' => !empty($_POST['new_conversation']),
            'include_history' => $message['include_history'],
            'selected_history_attachments' => $selected_history_attachments,
            'set_assigned' => $submission?->target === Ticket::ASSIGNED,
            'set_waiting' => $submission?->target === Ticket::WAITING,
            'set_solved' => $submission?->target === Ticket::SOLVED,
        ]);
        Html::footer();
    }
    exit;
}

if ($proactive_context !== null) {
    $tickets_id = PluginSuperpowersProactive::createTicket(
        $ticket, $proactive_context, $message['normalized_human_subject'], $recipients_to, $recipients_cc, $details,
    );
    if ($tickets_id <= 0) {
        Session::addMessageAfterRedirect(__('Could not create the ticket. No email was sent.', 'superpowers'), true, ERROR);
        Html::redirect($web . '/front/new.php');
        exit;
    }
    if (!$ticket->getFromDB($tickets_id) || !PluginSuperpowersConfig::canSendOnTicket($ticket)
        || (int) $ticket->getField('entities_id') !== (int) $proactive_context['entities_id']) {
        Session::addMessageAfterRedirect(__('Ticket created, but its entity or permissions changed. No email was sent.', 'superpowers'), true, ERROR);
        Html::redirect(Ticket::getSearchURL());
        exit;
    }
    PluginSuperpowersProactive::adoptUploads($proactive_context, $tickets_id);
}

try {
    $payload = PluginSuperpowersComposer::prepareDelivery(
        $ticket, $submission, $message, $uploaded_attachments, $uploaded_images,
    );
    if ($proactive_context === null && $selected_history_attachments !== []) {
        $payload['attachments'] = array_merge(
            $payload['attachments'],
            PluginSuperpowersHistory::copySelectedAttachments($ticket, $selected_history_attachments),
        );
    }
} catch (InvalidArgumentException $error) {
    Html::addErrorMessage($error->getMessage());
    Html::back();
    exit;
}

try {
    $delivery = PluginSuperpowersSendservice::deliver(
        $ticket, $submission, $action, $payload, $mailbox_override, $mailbox_matches,
    );
} catch (PluginSuperpowersAuditException | InvalidArgumentException $error) {
    $error_message = $error instanceof PluginSuperpowersAuditException
        ? PluginSuperpowersLogTab::outcome($error->smtpStatus, 'failed')['message']
        : $error->getMessage();
    Session::addMessageAfterRedirect($error_message, false, ERROR);
    Html::redirect(Ticket::getFormURLWithID($tickets_id));
    exit;
}
$delivery->report();
Html::redirect(
    $delivery->timelineRecorded
        ? Ticket::getFormURLWithID($delivery->ticketId)
        : $web . '/front/log_entry.php?id=' . $delivery->logId,
);
exit;
