<?php
/**
 * front/log_entry.php — full audit detail under ticket-read ACL.
 */

use Glpi\Application\View\TemplateRenderer;

require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();

$id = (int) ($_REQUEST['log_id'] ?? $_GET['id'] ?? 0);
$entry = $id > 0 ? PluginTicketmailerAudit::find($id) : null;
if ($entry === null) {
    PluginTicketmailerConfig::displayNotFoundError();
}

$ticket = new Ticket();
if (!$ticket->getFromDB((int) $entry['tickets_id']) || !PluginTicketmailerLogTab::canReadTicket($ticket)) {
    PluginTicketmailerConfig::displayRightError();
}

$recipients_to  = PluginTicketmailerAudit::decodeJson((string) $entry['recipients_to']);
$recipients_cc  = PluginTicketmailerAudit::decodeJson((string) $entry['recipients_cc']);
$recipients_bcc = PluginTicketmailerAudit::decodeJson((string) $entry['recipients_bcc']);
$attachments    = PluginTicketmailerAudit::decodeJson((string) $entry['attachments']);
$inline_images  = PluginTicketmailerAudit::decodeJson((string) $entry['inline_images']);
$mailbox_matches = PluginTicketmailerAudit::decodeJson((string) ($entry['mailbox_matches'] ?? ''));

if (!($ticketmailer_embedded ?? false)) {
    Html::header(
        PluginTicketmailerLogTab::getTypeName(),
        '',
        'ticket',
        'ticketmailerlog',
    );
}

$web = PluginTicketmailerConfig::getWebDir();
$sender = new User();
$sender_name = $sender->getFromDB((int) $entry['users_id']) ? $sender->getFriendlyName() : __('Unknown', 'ticketmailer');
$twig = TemplateRenderer::getInstance();
echo $twig->render('@ticketmailer/log_entry.html.twig', [
    'entry'            => $entry,
    'sender'           => $sender_name,
    'time'             => Html::convDateTime($entry['sent_at']),
    'ticket_url'       => Ticket::getFormURLWithID((int) $entry['tickets_id']),
    'outcome'          => PluginTicketmailerLogTab::outcome($entry['status'], $entry['timeline_status'] ?? 'pending'),
    'recipients_to'    => $recipients_to,
    'recipients_cc'    => $recipients_cc,
    'recipients_bcc'   => $recipients_bcc,
    'attachments'      => $attachments,
    'inline_images'    => $inline_images,
    'mailbox_matches'  => $mailbox_matches,
    'path_for_download'=> $web . '/front/download.php',
]);

if (!($ticketmailer_embedded ?? false)) {
    Html::footer();
}
