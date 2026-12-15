<?php
require_once __DIR__ . '/../inc/bootstrap.php';
Session::checkLoginUser();
$entity = (int) ($_SESSION['glpiactive_entity'] ?? 0);
if (!PluginTicketmailerProactive::canUse($entity)) {
    PluginTicketmailerConfig::displayRightError();
}
$context = PluginTicketmailerProactive::createContext($entity, (int) Session::getLoginUserID());
PluginTicketmailerComposeform::newEmail($context, PluginTicketmailerTicketDetails::resolve($entity, []));
