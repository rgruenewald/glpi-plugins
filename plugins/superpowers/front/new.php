<?php
require_once __DIR__ . '/../inc/bootstrap.php';
Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$entity = (int) ($_SESSION['glpiactive_entity'] ?? 0);
if (!PluginSuperpowersProactive::canUse($entity)) {
    PluginSuperpowersConfig::displayRightError();
}
$context = PluginSuperpowersProactive::createContext($entity, (int) Session::getLoginUserID());
PluginSuperpowersComposeform::newEmail($context, PluginSuperpowersTicketDetails::resolve($entity, []));
