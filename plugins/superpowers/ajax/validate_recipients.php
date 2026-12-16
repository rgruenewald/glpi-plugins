<?php
/**
 * ajax/validate_recipients.php — live validation + mailbox warning.
 */
require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
header('Content-Type: application/json; charset=utf-8');

$entity = PluginSuperpowersTimelineAction::recipientContextEntity($_POST);
if ($entity === null) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    exit;
}

$raw = (string) ($_POST['value'] ?? '');
// Also accept combined fields for mailbox scan.
$raw_to  = (string) ($_POST['recipients_to']  ?? $raw);
$raw_cc  = (string) ($_POST['recipients_cc']  ?? '');
$raw_bcc = (string) ($_POST['recipients_bcc'] ?? '');

$parsed = PluginSuperpowersRecipients::parseRaw($raw !== '' ? $raw : $raw_to);
$all = array_merge(
    PluginSuperpowersRecipients::parseRaw($raw_to)['valid'],
    PluginSuperpowersRecipients::parseRaw($raw_cc)['valid'],
    PluginSuperpowersRecipients::parseRaw($raw_bcc)['valid'],
);
if ($raw !== '' && $raw_to === $raw && $raw_cc === '' && $raw_bcc === '') {
    $all = $parsed['valid'];
}
$mailbox_matches = PluginSuperpowersMailboxGuard::findMatches($all);

echo json_encode([
    'ok'              => $parsed['invalid'] === [],
    'count'           => count($parsed['valid']),
    'invalid'         => $parsed['invalid'],
    'mailbox'         => $mailbox_matches !== [],
    'mailbox_matches' => $mailbox_matches,
    'mailbox_evidence' => PluginSuperpowersMailboxGuard::evidence(
        $all, $mailbox_matches, !empty($_POST['compose_token'])
            ? 'new:' . $_POST['compose_token'] . ':' . $entity
            : 'ticket:' . (int) $_POST['tickets_id'],
    ),
    'csrf'            => Session::getNewCSRFToken(true),
    'mailbox_note'    => __(
        'Match is best-effort against active collector logins that look like emails. Aliases, forwarding, and non-email logins are not detected.',
        'superpowers',
    ),
]);
