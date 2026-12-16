<?php

declare(strict_types=1);

use GlpiPlugin\Agentnotifications\Settings;

if (!defined('GLPI_ROOT') || !isset($GLOBALS['DB'])) {
    http_response_code(403);
    exit;
}

Session::checkLoginUser();
Session::checkRight('config', UPDATE);
if (!Plugin::isPluginActive('agentnotifications')) {
    throw new Glpi\Exception\Http\AccessDeniedHttpException();
}
$url = $GLOBALS['CFG_GLPI']['root_doc'] . '/plugins/agentnotifications/front/config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // GLPI 12's CheckCsrfListener checks the request origin before dispatch.
    try {
        Settings::save($_POST);
        Session::addMessageAfterRedirect(__('Settings saved.', 'agentnotifications'), false, INFO);
    } catch (DomainException $e) {
        Session::addMessageAfterRedirect(__('Settings not saved. Resolve overlapping ticket email rules first.', 'agentnotifications'), false, ERROR);
    } catch (InvalidArgumentException $e) {
        Session::addMessageAfterRedirect(__('Select at least one agent profile for notifications.', 'agentnotifications'), false, ERROR);
    }
    Html::redirect($url);
}

Html::header('Agent Notifications', $url, 'config', 'plugins');
$conflicts = Settings::mailConflicts();
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<form method="post" action="<?= $escape($url) ?>" class="card mx-auto" id="agentnotifications-settings">
    <h2 class="card-header">Agent Notifications</h2>
    <div class="card-body">
        <?php if ($conflicts): ?>
            <p class="alert alert-warning"><?= $escape(__('Agent notifications blocked by GLPI email rules (IDs):', 'agentnotifications')) ?>
                <?= implode(', ', $conflicts) ?></p>
        <?php endif; ?>
        <label class="form-check form-switch mb-4">
            <input type="checkbox" class="form-check-input" name="notifications" value="1"
                <?= Settings::get('notifications') === '1' ? 'checked' : '' ?>>
            <?= $escape(__('Agent notifications via the GLPI queue', 'agentnotifications')) ?>
        </label>
        <fieldset class="mb-4">
            <legend><?= $escape(__('Agent profiles', 'agentnotifications')) ?></legend>
            <?php foreach (Settings::profiles() as $id => $name): ?>
                <label class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="agent_profiles[]" value="<?= (int) $id ?>"
                        <?= in_array((string) $id, explode(',', Settings::get('agent_profiles')), true) ? 'checked' : '' ?>>
                    <?= $escape($name) ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
    </div>
    <div class="card-footer"><button class="btn btn-primary" type="submit"><?= $escape(__('Save', 'agentnotifications')) ?></button></div>
</form>
<?php Html::footer();
