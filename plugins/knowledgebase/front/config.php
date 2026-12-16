<?php

declare(strict_types=1);

use GlpiPlugin\Knowledgebase\Settings;

if (!defined('GLPI_ROOT') || !isset($GLOBALS['DB'])) {
    http_response_code(403);
    exit;
}

Session::checkLoginUser();
Session::checkRight('config', UPDATE);
if (!Plugin::isPluginActive('knowledgebase')) {
    throw new Glpi\Exception\Http\AccessDeniedHttpException();
}
$url = $GLOBALS['CFG_GLPI']['root_doc'] . '/plugins/knowledgebase/front/config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // GLPI 12's CheckCsrfListener checks the request origin before dispatch.
    Settings::save($_POST);
    Session::addMessageAfterRedirect(__('Settings saved.', 'knowledgebase'), false, INFO);
    Html::redirect($url);
}

Html::header('Knowledge Base', $url, 'config', 'plugins');
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<form method="post" action="<?= $escape($url) ?>" class="card mx-auto" id="knowledgebase-settings">
    <h2 class="card-header">Knowledge Base</h2>
    <div class="card-body">
        <label class="form-check form-switch">
            <input type="checkbox" class="form-check-input" name="knowledge" value="1"
                <?= Settings::get('knowledge') === '1' ? 'checked' : '' ?>>
            <?= $escape(__('Knowledge base: avoid duplicate headings and move update information below the article', 'knowledgebase')) ?>
        </label>
    </div>
    <div class="card-footer"><button class="btn btn-primary" type="submit"><?= $escape(__('Save', 'knowledgebase')) ?></button></div>
</form>
<?php Html::footer();
