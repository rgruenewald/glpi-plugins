<?php
/**
 * Direct compose URL fallback. The ticket timeline uses
 * PluginSuperpowersTimelineAction for the normal inline UI.
 */

require_once __DIR__ . '/../inc/bootstrap.php';

$plugin = new Plugin();
if (!$plugin->isInstalled('superpowers') || !$plugin->isActivated('superpowers')) {
    PluginSuperpowersConfig::displayNotFoundError();
}
Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$tickets_id = (int) ($_POST['tickets_id'] ?? $_GET['tickets_id'] ?? 0);
$ticket = new Ticket();
if ($tickets_id <= 0 || !$ticket->getFromDB($tickets_id)) {
    PluginSuperpowersConfig::displayNotFoundError();
}
if (!PluginSuperpowersTimelineAction::canUse($ticket)) {
    PluginSuperpowersConfig::displayRightError();
}

if (!isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    Html::header(
        __('Email reply', 'superpowers'),
        $_SERVER['PHP_SELF'],
        'helpdesk',
        'ticket',
    );
}
echo PluginSuperpowersTimelineAction::renderReply($ticket, false);
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    Html::footer();
}
