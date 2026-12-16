<?php
/** Ticket-scoped delivery log. */
require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$tickets_id = (int) ($_GET['tickets_id'] ?? 0);
if ($tickets_id <= 0 || !PluginSuperpowersLogTab::isVisible(Ticket::class, $tickets_id)) {
    PluginSuperpowersConfig::displayRightError();
}
Html::header(PluginSuperpowersLogTab::getTypeName(), '', 'ticket', 'superpowerslog');
PluginSuperpowersLogTab::displayList($tickets_id, PluginSuperpowersConfig::getWebDir() . '/front/log_entry.php?id=');
Html::footer();
