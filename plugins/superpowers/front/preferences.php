<?php

declare(strict_types=1);

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Superpowers\Preferences;
use GlpiPlugin\Superpowers\PreferenceTab;
use GlpiPlugin\Superpowers\NotificationSettings;

if (!defined('GLPI_ROOT') || !isset($GLOBALS['DB'])) {
    http_response_code(403);
    exit;
}
Session::checkLoginUser();
$user = (int) Session::getLoginUserID();
if ($user <= 0 || !NotificationSettings::enabled('notifications')) {
    throw new AccessDeniedHttpException();
}
// CheckCsrfListener checks the request origin before dispatch in GLPI 12.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_array($_POST['prefs'] ?? null)) {
    Preferences::save($user, $_POST['prefs']);
    Session::addMessageAfterRedirect(__('Ticket notification preferences saved.', 'superpowers'), false, INFO);
}
Html::redirect($GLOBALS['CFG_GLPI']['root_doc'] . '/front/preference.php?forcetab=' . urlencode(PreferenceTab::class . '$1'));
