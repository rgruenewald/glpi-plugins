<?php
/**
 * ajax/upload_image.php — inline image under generated id.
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

if (empty($_FILES['image']) || (int) $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => __('File upload failed.', 'superpowers')]);
    exit;
}

$max = PluginSuperpowersConfig::uploadMaxSize();
if ((int) $_FILES['image']['size'] > $max) {
    http_response_code(413);
    echo json_encode(['error' => __('File is too large.', 'superpowers')]);
    exit;
}

$dest_dir = $context !== null ? PluginSuperpowersActionstate::directory($context) . '/uploads' : GLPI_PLUGIN_DOC_DIR . '/superpowers/' . $tickets_id;
if (!is_dir($dest_dir)) {
    mkdir($dest_dir, 0o755, true);
}
$id = bin2hex(random_bytes(16));
$stored = $id . '.img';
$path = $dest_dir . '/' . $stored;
if (!move_uploaded_file((string) $_FILES['image']['tmp_name'], $path)) {
    http_response_code(500);
    echo json_encode(['error' => __('Could not store uploaded file.', 'superpowers')]);
    exit;
}

$mime = PluginSuperpowersHook::trustedMime($path);
if (!str_starts_with($mime, 'image/')) {
    @unlink($path);
    http_response_code(415);
    echo json_encode(['error' => __('Only image files can be embedded inline.', 'superpowers')]);
    exit;
}
$cid = 'img-' . $id . '@superpowers';

echo json_encode([
    'id'     => $id,
    'stored' => $stored,
    'path'   => $stored,
    'cid'    => $cid,
    'mime'   => $mime,
    'size'   => (int) $_FILES['image']['size'],
    'csrf'   => Session::getNewCSRFToken(true),
]);
