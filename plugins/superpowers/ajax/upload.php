<?php
/**
 * ajax/upload.php — store attachment under generated id (v2 A6).
 */
require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
header('Content-Type: application/json; charset=utf-8');

$tickets_id = (int) ($_POST['tickets_id'] ?? $_GET['tickets_id'] ?? 0);
$context = null;
if (!empty($_POST['compose_token'])) {
    $context = PluginSuperpowersProactive::context((string) $_POST['compose_token'], (int) Session::getLoginUserID());
    if ($context === null || !PluginSuperpowersProactive::canUse((int) $context['entities_id'])) {
        http_response_code(403);
        echo json_encode(['error' => __('Not allowed.', 'superpowers')]);
        exit;
    }
    $context_lock = PluginSuperpowersActionstate::lock($context);
    if (PluginSuperpowersActionstate::state($context)['phase'] !== 'open') {
        http_response_code(409);
        echo json_encode(['error' => __('This message has already been submitted.', 'superpowers')]);
        exit;
    }
} else {
    $ticket = new Ticket();
    if ($tickets_id <= 0 || !$ticket->getFromDB($tickets_id) || !PluginSuperpowersTimelineAction::canUse($ticket)) {
        http_response_code(403);
        echo json_encode(['error' => __('Not allowed.', 'superpowers')]);
        exit;
    }
}

if (empty($_FILES['file']) || (int) $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => __('File upload failed.', 'superpowers')]);
    exit;
}

$max = PluginSuperpowersConfig::uploadMaxSize();
if ((int) $_FILES['file']['size'] > $max) {
    http_response_code(413);
    echo json_encode(['error' => __('File is too large.', 'superpowers')]);
    exit;
}

$dest_dir = $context !== null ? PluginSuperpowersActionstate::directory($context) . '/uploads' : GLPI_PLUGIN_DOC_DIR . '/superpowers/' . $tickets_id;
if (!is_dir($dest_dir)) {
    mkdir($dest_dir, 0o755, true);
}
$id = bin2hex(random_bytes(16));
$orig = basename((string) $_FILES['file']['name']);
$ext = pathinfo($orig, PATHINFO_EXTENSION);
$stored = $id . ($ext !== '' ? ('.' . preg_replace('/[^A-Za-z0-9]+/', '', $ext)) : '');
$path = $dest_dir . '/' . $stored;
if (!move_uploaded_file((string) $_FILES['file']['tmp_name'], $path)) {
    http_response_code(500);
    echo json_encode(['error' => __('Could not store uploaded file.', 'superpowers')]);
    exit;
}

$mime = PluginSuperpowersHook::trustedMime($path);

echo json_encode([
    'id'       => $id,
    'stored'   => $stored,
    'path'     => $stored,
    'filename' => $orig,
    'mime'     => $mime,
    'size'     => (int) $_FILES['file']['size'],
    'csrf'     => Session::getNewCSRFToken(true),
]);
