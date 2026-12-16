<?php
use Glpi\Application\View\TemplateRenderer;
require_once __DIR__ . '/../inc/bootstrap.php';
Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
header('Content-Type: application/json; charset=utf-8');
$entity = empty($_POST['compose_token']) ? null : PluginSuperpowersTimelineAction::recipientContextEntity($_POST);
if ($entity === null) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    exit;
}
$details = PluginSuperpowersTicketDetails::resolve($entity, (array) ($_POST['details'] ?? []));
echo json_encode([
    'html' => TemplateRenderer::getInstance()->render('@superpowers/ticket_details.html.twig', ['ticket_details' => $details]),
    'open' => $details['open'] || $details['errors'],
    'blocked' => $details['blocked'],
    'csrf' => Session::getNewCSRFToken(true),
]);
