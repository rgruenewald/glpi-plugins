<?php
/** Ticket-scoped delivery log. */
require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();

$tickets_id = (int) ($_GET['tickets_id'] ?? 0);
if ($tickets_id <= 0 || !PluginTicketmailerLogTab::isVisible(Ticket::class, $tickets_id)) {
    PluginTicketmailerConfig::displayRightError();
}
Html::header(PluginTicketmailerLogTab::getTypeName(), '', 'ticket', 'ticketmailerlog');
PluginTicketmailerLogTab::displayList($tickets_id, PluginTicketmailerConfig::getWebDir() . '/front/log_entry.php?id=');
Html::footer();
