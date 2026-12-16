<?php
/**
 * front/log_entry.php — full audit detail under ticket-read ACL.
 */

use Glpi\Application\View\TemplateRenderer;

require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$id = (int) ($_REQUEST['log_id'] ?? $_GET['id'] ?? 0);
$entry = $id > 0 ? PluginSuperpowersAudit::find($id) : null;
if ($entry === null) {
    PluginSuperpowersConfig::displayNotFoundError();
}

$ticket = new Ticket();
if (!$ticket->getFromDB((int) $entry['tickets_id']) || !PluginSuperpowersLogTab::canReadTicket($ticket)) {
    PluginSuperpowersConfig::displayRightError();
}

$recipients_to  = PluginSuperpowersAudit::decodeJson((string) $entry['recipients_to']);
$recipients_cc  = PluginSuperpowersAudit::decodeJson((string) $entry['recipients_cc']);
$recipients_bcc = PluginSuperpowersAudit::decodeJson((string) $entry['recipients_bcc']);
$attachments    = PluginSuperpowersAudit::decodeJson((string) $entry['attachments']);
$inline_images  = PluginSuperpowersAudit::decodeJson((string) $entry['inline_images']);
$mailbox_matches = PluginSuperpowersAudit::decodeJson((string) ($entry['mailbox_matches'] ?? ''));

if (!($superpowers_embedded ?? false)) {
    Html::header(
        PluginSuperpowersLogTab::getTypeName(),
        '',
        'ticket',
        'superpowerslog',
    );
}

$web = PluginSuperpowersConfig::getWebDir();
$sender = new User();
$sender_name = $sender->getFromDB((int) $entry['users_id']) ? $sender->getFriendlyName() : __('Unknown', 'superpowers');
$twig = TemplateRenderer::getInstance();
echo $twig->render('@superpowers/log_entry.html.twig', [
    'entry'            => $entry,
    'sender'           => $sender_name,
    'time'             => Html::convDateTime($entry['sent_at']),
    'ticket_url'       => Ticket::getFormURLWithID((int) $entry['tickets_id']),
    'outcome'          => PluginSuperpowersLogTab::outcome($entry['status'], $entry['timeline_status'] ?? 'pending'),
    'recipients_to'    => $recipients_to,
    'recipients_cc'    => $recipients_cc,
    'recipients_bcc'   => $recipients_bcc,
    'attachments'      => $attachments,
    'inline_images'    => $inline_images,
    'mailbox_matches'  => $mailbox_matches,
    'path_for_download'=> $web . '/front/download.php',
]);

if (!($superpowers_embedded ?? false)) {
    Html::footer();
}
