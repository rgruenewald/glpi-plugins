<?php
/**
 * front/send.php — v2 send pipeline:
 * parseRaw → mailbox guard → audit intent → SMTP once → timeline followup.
 */

use Glpi\Application\View\TemplateRenderer;

require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();

$tickets_id = (int) ($_POST['tickets_id'] ?? 0);
$ticket = new Ticket();
$user_id = (int) Session::getLoginUserID();
$proactive_context = null;
if (!empty($_POST['compose_token'])) {
    $proactive_context = PluginTicketmailerProactive::context((string) $_POST['compose_token'], $user_id);
    if ($proactive_context === null || !PluginTicketmailerProactive::canUse((int) $proactive_context['entities_id'])) {
        PluginTicketmailerConfig::displayRightError();
    }
    $tickets_id = 0;
} elseif ($tickets_id <= 0 || !$ticket->getFromDB($tickets_id) || !PluginTicketmailerTimelineAction::canUse($ticket)) {
    PluginTicketmailerConfig::displayRightError();
}
$action = $proactive_context ?? PluginTicketmailerProactive::replyContext(
    (string) ($_POST['reply_token'] ?? ''), $tickets_id, $user_id,
);
if (!$action) {
    PluginTicketmailerConfig::displayRightError();
}
// Keep the lock through validation, audit, SMTP and timeline documentation.
$lock = PluginTicketmailerProactive::lock($action);
$state = PluginTicketmailerProactive::state($action);
if ($state['phase'] !== 'open' || $action['expires'] <= time()) {
    Session::addMessageAfterRedirect(__('This message has already been submitted. Check the ticket before sending again.', 'ticketmailer'), true, WARNING);
    Html::redirect($state['tickets_id'] > 0 ? Ticket::getFormURLWithID((int) $state['tickets_id']) : Ticket::getSearchURL());
    exit;
}
if ($proactive_context !== null) {
    $entity = filter_var($_POST['sender_entity'] ?? $proactive_context['entities_id'], FILTER_VALIDATE_INT);
    if ($entity === false || !PluginTicketmailerProactive::canUse($entity)) { PluginTicketmailerConfig::displayRightError(); }
    $proactive_context = PluginTicketmailerProactive::selectEntity($action, $entity);
    PluginTicketmailerProactive::enterEntity($proactive_context);
}
$web = PluginTicketmailerConfig::getWebDir();
$delivery_mode = (string) ($_POST['delivery_mode'] ?? 'email');
if ($delivery_mode !== 'email') {
    $error = new \Glpi\Exception\Http\BadRequestHttpException();
    $error->setMessageToDisplay(__('Unsupported delivery mode.', 'ticketmailer'));
    throw $error;
}
$human_subject = trim((string) ($_POST['subject'] ?? ''));
$new_conversation = $proactive_context === null && !empty($_POST['new_conversation']);
$subject_has_unsafe_header_characters = preg_match('/[\x00\r\n]/', $human_subject) === 1;
$normalized_human_subject = PluginTicketmailerConfig::assembleSubject($human_subject, $tickets_id, true);
$subject = PluginTicketmailerConfig::assembleSubject($human_subject, $tickets_id, $new_conversation);
$body_html = (string) ($_POST['body_html'] ?? '');
$body_text = (string) ($_POST['body_text'] ?? '');
$include_history = $proactive_context === null && !empty($_POST['include_history']);
$set_waiting = $proactive_context === null && !empty($_POST['set_waiting']);
$set_solved = $proactive_context === null && !empty($_POST['set_solved']);
$selected_history_attachments = array_values(array_filter(
    (array) ($_POST['history_attachments'] ?? []),
    static fn (mixed $attachment): bool => is_scalar($attachment),
));

$recipients_to_raw  = (string) ($_POST['recipients_to']  ?? '');
$recipients_cc_raw  = (string) ($_POST['recipients_cc']  ?? '');
$recipients_bcc_raw = (string) ($_POST['recipients_bcc'] ?? '');

$parsed_to  = PluginTicketmailerRecipients::parseRaw($recipients_to_raw);
$parsed_cc  = PluginTicketmailerRecipients::parseRaw($recipients_cc_raw);
$parsed_bcc = PluginTicketmailerRecipients::parseRaw($recipients_bcc_raw);

$recipients_to  = $parsed_to['valid'];
$recipients_cc  = $parsed_cc['valid'];
$recipients_bcc = $parsed_bcc['valid'];

$errors = [];
$unified = $proactive_context === null && PluginTicketmailerConfig::unifiedReplies();
$save_only = $unified && ($_POST['reply_action'] ?? '') === 'save';
$assigned = $unified && !empty($_POST['set_assigned']);
$solution = $unified && $set_solved ? $body_html : null;
if (($_POST['reply_action'] ?? '') === 'save' && !$unified) {
    PluginTicketmailerConfig::displayRightError();
}
if ($save_only && ($recipients_to_raw !== '' || $recipients_cc_raw !== '' || $recipients_bcc_raw !== ''
    || !isset($_POST['recipients_to'], $_POST['recipients_cc'], $_POST['recipients_bcc'])
    || $include_history || $selected_history_attachments || !empty($_POST['inline_images'])
    || preg_match('/<(?:img|picture|svg|image)\b/i', $body_html))) {
    $errors[] = __('Check recipients. History and embedded images require email delivery.', 'ticketmailer');
}
if ($assigned && ($set_waiting || $set_solved || !PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::ASSIGNED))) {
    $errors[] = __('GLPI does not allow the selected ticket status change.', 'ticketmailer');
}
if (PluginTicketmailerRecipients::exceedsLimit($recipients_to, $recipients_cc, $recipients_bcc)) {
    $errors[] = PluginTicketmailerRecipients::limitMessage();
}
$expected_status = filter_var($_POST['expected_status'] ?? null, FILTER_VALIDATE_INT);
if ($proactive_context === null) {
    try {
        PluginTicketmailerTimeline::validateSubmission($ticket, $expected_status === false ? -1 : $expected_status, $set_waiting, $set_solved);
    } catch (InvalidArgumentException $error) {
        $errors[] = $error->getMessage();
    }
}
if ($set_waiting && $set_solved) {
    $errors[] = __('Choose either waiting or solved, not both.', 'ticketmailer');
    $set_waiting = false;
    $set_solved = false;
}
$requesttypes_id = (int) ($_POST['requesttypes_id'] ?? 0);
if ($requesttypes_id !== 0) {
    $requesttype = new RequestType();
    if (!$requesttype->getFromDB($requesttypes_id)
        || empty($requesttype->fields['is_active'])
        || empty($requesttype->fields['is_itilfollowup'])
    ) {
        $errors[] = __('Selected follow-up source is unavailable.', 'ticketmailer');
    }
}
if ($normalized_human_subject === '') {
    $errors[] = __('Subject is required.', 'ticketmailer');
} elseif ($subject_has_unsafe_header_characters) {
    $errors[] = __('Subject contains invalid characters.', 'ticketmailer');
}
if (trim(strip_tags($body_html)) === '') {
    $errors[] = __('Body is required.', 'ticketmailer');
}
if ($proactive_context !== null && $recipients_to === []) {
    $errors[] = __('At least one To recipient is required.', 'ticketmailer');
} elseif (!$save_only && !PluginTicketmailerRecipients::hasAny($recipients_to, $recipients_cc, $recipients_bcc)) {
    $errors[] = __('At least one recipient is required (To, CC, or BCC).', 'ticketmailer');
}
foreach ([
    'to'  => $parsed_to['invalid'],
    'cc'  => $parsed_cc['invalid'],
    'bcc' => $parsed_bcc['invalid'],
] as $field => $invalid) {
    if ($invalid !== []) {
        $errors[] = sprintf(
            __('Field "%1$s" contains an invalid address: %2$s', 'ticketmailer'),
            strtoupper($field),
            implode(', ', $invalid),
        );
    }
}

$all_recipients = array_values(array_unique(array_merge(
    $recipients_to,
    $recipients_cc,
    $recipients_bcc,
)));
$mailbox_matches = PluginTicketmailerMailboxGuard::findMatches($all_recipients);
$mailbox_context = $proactive_context === null
    ? 'ticket:' . $tickets_id
    : 'new:' . $proactive_context['token'] . ':' . $proactive_context['entities_id'];
$mailbox_override = PluginTicketmailerMailboxGuard::confirmed($_POST, $all_recipients, $mailbox_matches, $mailbox_context);
$mailbox_evidence = PluginTicketmailerMailboxGuard::evidence($all_recipients, $mailbox_matches, $mailbox_context);
if ($mailbox_matches !== [] && !$mailbox_override) {
    $errors[] = sprintf(
        __('Recipient(s) match an active incoming mailbox login: %s. Confirm the override to send anyway. Aliases, forwarding, and non-email logins are not detected.', 'ticketmailer'),
        implode(', ', $mailbox_matches),
    );
}

if ($proactive_context === null && $selected_history_attachments !== []) {
    try {
        PluginTicketmailerHistory::validateSelectedAttachments($ticket, $selected_history_attachments);
    } catch (InvalidArgumentException) {
        $errors[] = __('A selected history attachment is no longer available.', 'ticketmailer');
    }
}

$uploaded_attachments = [];
$uploaded_images = [];
if ($proactive_context !== null) {
    $sender = Config::getEmailSender((int) $proactive_context['entities_id']);
    if (!filter_var($sender['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
        $errors[] = __('No valid sender is configured for the ticket entity.', 'ticketmailer');
    }
}
$ticket_files = GLPI_PLUGIN_DOC_DIR . '/ticketmailer/';
$upload_root = $proactive_context === null
    ? $ticket_files . $tickets_id
    : PluginTicketmailerProactive::directory($proactive_context) . '/uploads';
$missing_upload = __('An uploaded file is unavailable. Please attach it again.', 'ticketmailer');
foreach (['attachments', 'inline_images'] as $field) {
    foreach ((array) ($_POST[$field] ?? []) as $file) {
        $stored = is_array($file) ? ($file['stored'] ?? $file['path'] ?? null) : null;
        $path = is_string($stored) && preg_match('/^[a-f0-9]{32}(?:\.[a-zA-Z0-9]*)?$/D', $stored)
            ? PluginTicketmailerHook::safeResolveUnder($upload_root, $stored) : null;
        if ($path === null || !is_file($path) || !is_readable($path) || is_link($upload_root . '/' . $stored)) {
            $errors[] = $missing_upload;
            continue;
        }
        $id = substr($stored, 0, 32);
        $descriptor = ['id' => $id, 'stored' => $stored, 'path' => $stored, 'mime' => PluginTicketmailerHook::trustedMime($path)];
        if ($field === 'attachments') {
            $descriptor['filename'] = is_string($file['filename'] ?? null) ? $file['filename'] : $stored;
            $uploaded_attachments[] = $descriptor;
        } else {
            if (!str_ends_with($stored, '.img') || !str_starts_with($descriptor['mime'], 'image/')) {
                $errors[] = $missing_upload;
                continue;
            }
            $descriptor['cid'] = 'img-' . $id . '@ticketmailer';
            $uploaded_images[] = $descriptor;
        }
    }
}

// A rejected upload may leave an image reference in the restored editor.
if (!PluginTicketmailerComposer::hasAllInlineImages($body_html, $uploaded_images)
    && !in_array($missing_upload, $errors, true)
) {
    $errors[] = $missing_upload;
}

if ($proactive_context !== null) {
    $details = PluginTicketmailerTicketDetails::resolve((int) $proactive_context['entities_id'], (array) ($_POST['details'] ?? []), true, ['cc' => $parsed_cc['valid'] !== []]);
    $errors = array_merge($errors, $details['errors']);
}
if ($save_only && !$errors) {
    global $DB;
    // Only the local operation is transactional. Never roll back or retry SMTP.
    PluginTicketmailerProactive::saveState($action, ['phase' => 'saving', 'tickets_id' => $tickets_id]);
    $DB->beginTransaction();
    try {
        PluginTicketmailerTimeline::validateSubmission($ticket, (int) $expected_status, $set_waiting, $set_solved);
        if ($uploaded_attachments) {
            // Authorize creation and linkage before recording a followup or solving.
            PluginTicketmailerHistory::attachOutboundDocuments($ticket, $uploaded_attachments, true);
        }
        if ($set_solved) {
            $ok = PluginTicketmailerSendservice::applyStatus($ticket, (int) $expected_status, Ticket::SOLVED, $solution);
        } else {
            $followup = new ITILFollowup();
            $ok = (bool) $followup->add(PluginTicketmailerTimeline::preserveStatus([
                'itemtype' => Ticket::class, 'items_id' => $tickets_id, 'users_id' => $user_id,
                'content' => PluginTicketmailerTimeline::sanitizeHtml($body_html), 'is_private' => 0,
                'requesttypes_id' => $requesttypes_id, '_disablenotif' => 1,
            ]));
            if ($ok && ($assigned || $set_waiting)) {
                $ok = PluginTicketmailerSendservice::applyStatus($ticket, (int) $expected_status,
                    $assigned ? Ticket::ASSIGNED : Ticket::WAITING, null);
            }
        }
        if (!$ok) {
            throw new RuntimeException('Ticket update rejected.');
        }
    } catch (Throwable $failure) {
        $DB->rollBack();
        PluginTicketmailerProactive::saveState($action, ['phase' => 'open', 'tickets_id' => $tickets_id]);
        $errors[] = $failure instanceof InvalidArgumentException ? $failure->getMessage()
            : __('Save incomplete. Check the ticket before trying again.', 'ticketmailer');
    }
    if (!$errors) {
        $DB->commit();
        PluginTicketmailerProactive::saveState($action, ['phase' => 'saved', 'tickets_id' => $tickets_id]);
        Session::addMessageAfterRedirect(__('Saved without sending an email.', 'ticketmailer'), false, INFO);
        Html::redirect(Ticket::getFormURLWithID($tickets_id));
        exit;
    }
}
if ($errors !== [] && $proactive_context !== null) {
    $editor_id = 'ticketmailer-new-body';
    $body_editor = Html::textarea(['name'=>'body_html', 'value'=>$body_html, 'editor_id'=>$editor_id,
        'enable_richtext'=>true, 'enable_images'=>true, 'enable_fileupload'=>false, 'rows'=>14, 'display'=>false]);
    $creation_title = PluginTicketmailerCreation::exclusive() ? __('Create ticket') : __('New email', 'ticketmailer');
    Html::header($creation_title, $_SERVER['PHP_SELF'], 'helpdesk', 'PluginTicketmailerProactive');
    echo TemplateRenderer::getInstance()->render('@ticketmailer/compose.html.twig', [
        'ticket_details'=>$details, 'details_url'=>$web . '/ajax/ticket_details.php',
        'proactive'=>true, 'compose_token'=>$proactive_context['token'],
        'uploaded_attachments'=>$uploaded_attachments, 'uploaded_images'=>$uploaded_images,
        'mailbox_evidence' => $mailbox_evidence,
        'sender_options'=>PluginTicketmailerProactive::senderOptions(), 'sender_entity'=>(int) $proactive_context['entities_id'],
        'subject'=>$human_subject, 'new_conversation'=>true, 'body_editor'=>$body_editor, 'editor_id'=>$editor_id,
        'recipients_to_raw'=>$recipients_to_raw, 'recipients_cc_raw'=>$recipients_cc_raw, 'recipients_bcc_raw'=>$recipients_bcc_raw,
        'csrf_token'=>Session::getNewCSRFToken(), 'ajax_csrf'=>Session::getNewCSRFToken(true),
        'errors'=>$errors, 'mailbox_matches'=>$mailbox_matches, 'mailbox_override'=>$mailbox_override,
        'send_url'=>$web . '/front/send.php', 'upload_url'=>$web . '/ajax/upload.php', 'image_url'=>$web . '/ajax/upload_image.php',
        'validate_url'=>$web . '/ajax/validate_recipients.php', 'user_autocomplete_url'=>$web . '/ajax/autocomplete_users.php',
        'user_autocomplete_show_email'=>false,
        'upload_max_size_label'=>PluginTicketmailerConfig::uploadMaxSizeLabel(),
    ]);
    Html::footer();
    exit;
}
if ($errors !== []) {
    Html::header(
        __('Email reply', 'ticketmailer'),
        $_SERVER['PHP_SELF'],
        'helpdesk',
        'ticket',
    );
    $body_editor = Html::textarea([
        'name'              => 'body_html',
        'value'             => $body_html,
        'editor_id'         => 'body_html',
        'enable_richtext'   => true,
        'enable_images'     => true,
        'enable_fileupload' => false,
        'rows'              => 14,
        'display'           => false,
    ]);
    $editor_id = 'body_html';
    $entities_id = (int) $ticket->getField('entities_id');
    $profiles_id = isset($_SESSION['glpiactiveprofile']['id'])
        ? (int) $_SESSION['glpiactiveprofile']['id']
        : null;
    $twig = TemplateRenderer::getInstance();
    echo $twig->render('@ticketmailer/compose.html.twig', [
        'tickets_id'         => $tickets_id,
        'reply_token'        => $action['token'],
        'ticket'             => $ticket,
        'unified_replies' => $unified,
        'can_assign_status' => $unified && PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::ASSIGNED),
        'set_assigned' => $assigned,
        'recipients_to'      => $recipients_to,
        'recipients_cc'      => $recipients_cc,
        'recipients_bcc'     => $recipients_bcc,
        'uploaded_attachments' => $uploaded_attachments,
        'uploaded_images'      => $uploaded_images,
        'recipients_to_raw'  => $recipients_to_raw,
        'recipients_cc_raw'  => $recipients_cc_raw,
        'recipients_bcc_raw' => $recipients_bcc_raw,
        'subject'            => $human_subject,
        'new_conversation'   => $new_conversation,
        'body_editor'        => $body_editor,
        'editor_id'          => $editor_id,
        'followup_template_dropdown' => PluginTicketmailerTimelineAction::followupTemplateDropdown(),
        'solution_template_dropdown' => PluginTicketmailerTimelineAction::solutionTemplateDropdown(),
        'followup_source_dropdown' => PluginTicketmailerTimelineAction::followupSourceDropdown(),
        'followup_template_url' => PluginTicketmailerTimelineAction::followupTemplateUrl(),
        'solution_template_url' => PluginTicketmailerTimelineAction::solutionTemplateUrl(),
        'errors'             => $errors,
        'csrf_token'         => Session::getNewCSRFToken(),
        'ajax_csrf'          => Session::getNewCSRFToken(true),
        'send_url'           => $web . '/front/send.php',
        'upload_url'         => $web . '/ajax/upload.php',
        'image_url'          => $web . '/ajax/upload_image.php',
        'validate_url'       => $web . '/ajax/validate_recipients.php',
        'attachment_max'     => PluginTicketmailerConfig::uploadMaxSizeLabel(),
        'upload_max_size_label' => PluginTicketmailerConfig::uploadMaxSizeLabel(),
        'user_autocomplete_url' => $web . '/ajax/autocomplete_users.php',
        'effectivePolicy'    => PluginTicketmailerReplyPolicy::effectivePolicy($entities_id, $profiles_id),
        'mailbox_override'   => $mailbox_override,
        'mailbox_matches'    => $mailbox_matches,
        'mailbox_evidence'   => $mailbox_evidence,
        'include_history'    => $include_history,
        'expected_status'    => (int) $ticket->getField('status'),
        'can_set_waiting'    => PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::WAITING),
        'can_set_solved'     => PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::SOLVED),
        'set_waiting'        => $set_waiting && PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::WAITING),
        'set_solved'         => $set_solved && PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::SOLVED),
        'history_attachments' => PluginTicketmailerHistory::availableAttachments($ticket),
        'selected_history_attachments' => $selected_history_attachments,
        'native_followup_form' => PluginTicketmailerTimelineAction::nativeFollowupForm($ticket),
    ]);
    Html::footer();
    exit;
}

// The durable "creating" state prevents a repeated POST from creating another ticket after a crash.
if ($proactive_context !== null) {
    $entity = (int) $proactive_context['entities_id'];
    if (!PluginTicketmailerProactive::canUse($entity)) {
        PluginTicketmailerConfig::displayRightError();
    }
    $ticket_input = PluginTicketmailerProactive::ticketInput(
        $entity, $normalized_human_subject, $parsed_to['valid'], $parsed_cc['valid'],
    );
    $ticket_input = PluginTicketmailerTicketDetails::apply($ticket, $ticket_input, $details);
    $create_input = $ticket_input;
    if (!$ticket->can(-1, CREATE, $create_input)) {
        PluginTicketmailerConfig::displayRightError();
    }
    PluginTicketmailerProactive::saveState($proactive_context, ['phase'=>'creating', 'tickets_id'=>0]);
    $tickets_id = PluginTicketmailerTicketDetails::add($ticket, $ticket_input);
    if ($tickets_id <= 0) {
        PluginTicketmailerProactive::saveState($proactive_context, ['phase'=>'open', 'tickets_id'=>0]);
        Session::addMessageAfterRedirect(__('Could not create the ticket. No email was sent.', 'ticketmailer'), true, ERROR);
        Html::redirect($web . '/front/new.php');
        exit;
    }
    PluginTicketmailerProactive::saveState($proactive_context, ['phase'=>'created', 'tickets_id'=>$tickets_id]);
    if (!$ticket->getFromDB($tickets_id) || !PluginTicketmailerConfig::canSendOnTicket($ticket)
        || (int) $ticket->getField('entities_id') !== (int) $proactive_context['entities_id']) {
        Session::addMessageAfterRedirect(__('Ticket created, but its entity or permissions changed. No email was sent.', 'ticketmailer'), true, ERROR);
        Html::redirect(Ticket::getSearchURL());
        exit;
    }
    PluginTicketmailerProactive::adoptUploads($proactive_context, $tickets_id);
    $subject = PluginTicketmailerConfig::assembleSubject($human_subject, $tickets_id, false);
    $signature = PluginTicketmailerConfig::contentForTicket($ticket)['signature'];
    if ($signature !== '') {
        $body_html .= '<div class="ticketmailer-signature">' . $signature . '</div>';
    }
}

$attachments = $uploaded_attachments;
$inline_images = $uploaded_images;
$files_root = $ticket_files . $tickets_id;
foreach ($attachments as $index => $attachment) {
    $attachments[$index]['path'] = $files_root . '/' . $attachment['stored'];
}
foreach ($inline_images as $index => $image) {
    $inline_images[$index]['path'] = $files_root . '/' . $image['stored'];
}

if ($include_history) {
    $body_html = PluginTicketmailerHistory::appendToMessage(
        $body_html,
        PluginTicketmailerHistory::render($ticket),
    );
}
if ($proactive_context === null && $selected_history_attachments !== []) {
    $attachments = array_merge(
        $attachments,
        PluginTicketmailerHistory::copySelectedAttachments($ticket, $selected_history_attachments),
    );
}

// Audit descriptors omit absolute paths.
$audit_attachments = [];
foreach ($attachments as $a) {
    $audit_attachments[] = [
        'id'       => $a['id'],
        'stored'   => $a['stored'],
        'filename' => $a['filename'],
        'mime'     => $a['mime'],
        'source_documents_id' => $a['source_documents_id'] ?? null,
    ];
}
$audit_inline = [];
foreach ($inline_images as $i) {
    $audit_inline[] = [
        'id'     => $i['id'],
        'stored' => $i['stored'],
        'cid'    => $i['cid'],
        'mime'   => $i['mime'],
    ];
}

try {
    $payload = PluginTicketmailerComposer::build(
        $tickets_id,
        (int) Session::getLoginUserID(),
        $recipients_to,
        $recipients_cc,
        $recipients_bcc,
        $subject,
        $body_html,
        $attachments,
        $inline_images,
    );
} catch (InvalidArgumentException $error) {
    Html::addErrorMessage($error->getMessage());
    Html::back();
    exit;
}

try {
    $delivery = PluginTicketmailerSendservice::deliver($ticket, $payload, $audit_attachments, $audit_inline,
        $mailbox_override, $mailbox_matches, $new_conversation, $requesttypes_id, $set_waiting, $set_solved, $action,
        $proactive_context === null ? (int) $expected_status : null, $solution, $assigned);
} catch (PluginTicketmailerAuditException | InvalidArgumentException $error) {
    $message = $error instanceof PluginTicketmailerAuditException
        ? PluginTicketmailerLogTab::outcome($error->smtpStatus, 'failed')['message']
        : $error->getMessage();
    Session::addMessageAfterRedirect($message, false, ERROR);
    Html::redirect(Ticket::getFormURLWithID($tickets_id));
    exit;
}
$log_id = $delivery['log_id'];
$timeline_recorded = $delivery['timeline_recorded'];
if ($proactive_context !== null) {
    $message = match (true) {
        $timeline_recorded => __('Ticket #%d created. Email sent.', 'ticketmailer'),
        $delivery['status'] === 'sent' => __('Ticket #%d created. Email sent, but the timeline is incomplete. Do not send again.', 'ticketmailer'),
        default => __('Ticket #%d created. Email could not be sent.', 'ticketmailer'),
    };
    Session::addMessageAfterRedirect(sprintf($message, $tickets_id), false, $timeline_recorded ? INFO : ERROR);
}

Html::redirect(
    $timeline_recorded
        ? Ticket::getFormURLWithID($tickets_id)
        : $web . '/front/log_entry.php?id=' . $log_id,
);
