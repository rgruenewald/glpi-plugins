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
    $inline = ($_POST['inline_save'] ?? '') === '1';
    if ($inline) {
        $id = array_key_first($_POST['prefs']);
        if (count($_POST['prefs']) !== 1 || !isset(Preferences::entities($user)[$id])
            || ($_POST['prefs'][$id]['complete'] ?? '') !== '1') {
            throw new AccessDeniedHttpException();
        }
    }
    Preferences::save($user, $_POST['prefs']);
    if ($inline) {
        ob_start();
        PreferenceTab::displayTabContentForItem(new Preference());
        $html = ob_get_clean();
        header('Content-Type: application/json');
        echo json_encode(['saved' => true, 'preferences' => $html], JSON_THROW_ON_ERROR);
        exit;
    }
    Session::addMessageAfterRedirect(__('Ticket notification preferences saved.', 'superpowers'), false, INFO);
}
Html::redirect($GLOBALS['CFG_GLPI']['root_doc'] . '/front/preference.php?forcetab=' . urlencode(PreferenceTab::class . '$1'));
