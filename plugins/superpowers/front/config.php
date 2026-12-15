<?php

declare(strict_types=1);

use GlpiPlugin\Superpowers\Settings;

if (!defined('GLPI_ROOT') || !isset($GLOBALS['DB'])) {
    http_response_code(403);
    exit;
}

Session::checkLoginUser();
Session::checkRight('config', UPDATE);
if (!Plugin::isPluginActive('superpowers')) {
    throw new Glpi\Exception\Http\AccessDeniedHttpException();
}
$url = $GLOBALS['CFG_GLPI']['root_doc'] . '/plugins/superpowers/front/config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // GLPI 12's CheckCsrfListener checks the request origin before dispatch.
    try {
        Settings::save($_POST);
        Session::addMessageAfterRedirect(__('Settings saved.', 'superpowers'), false, INFO);
    } catch (DomainException $e) {
        Session::addMessageAfterRedirect(__('Settings not saved. Resolve overlapping ticket email rules first.', 'superpowers'), false, ERROR);
    } catch (InvalidArgumentException $e) {
        Session::addMessageAfterRedirect(__('Check the search groups and select at least one agent profile for notifications.', 'superpowers'), false, ERROR);
    }
    Html::redirect($url);
}

Html::header('GLPI Superpowers', $url, 'config', 'plugins');
$conflicts = Plugin::isPluginActive('agentnotifications') ? [] : Settings::mailConflicts();
$labels = [
    'navigation' => __('Navigation: ticket logo link and agent shortcuts', 'superpowers'),
    'overview' => __('Ticket overview: search groups, filters and refresh', 'superpowers'),
    'details' => __('Ticket details: agent actions', 'superpowers'),
    'notifications' => __('Agent notifications via the GLPI queue', 'superpowers'),
    'knowledge' => __('Knowledge base: avoid duplicate headings and move update information below the article', 'superpowers'),
    'landing' => __('Open tickets instead of the central dashboard for agents (requires navigation)', 'superpowers'),
];
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<form method="post" action="<?= $escape($url) ?>" class="card mx-auto" id="superpowers-settings">
    <h2 class="card-header">GLPI Superpowers</h2>
    <div class="card-body">
        <?php if ($conflicts): ?>
            <p class="alert alert-warning"><?= $escape(__('Agent notifications blocked by GLPI email rules (IDs):', 'superpowers')) ?>
                <?= implode(', ', $conflicts) ?></p>
        <?php endif; ?>
        <fieldset class="mb-4">
            <legend><?= $escape(__('Modules', 'superpowers')) ?></legend>
            <?php foreach ($labels as $key => $label): ?>
                <label class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" name="<?= $key ?>" value="1"
                        <?= Settings::get($key) === '1' ? 'checked' : '' ?>>
                    <?= $escape($label) ?>
                    <?php if (isset(Settings::LEGACY[$key]) && Plugin::isPluginActive(Settings::LEGACY[$key])): ?>
                        <strong class="text-warning"><?= $escape(__('Paused while the previous plugin is active.', 'superpowers')) ?></strong>
                    <?php endif; ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <fieldset class="mb-4">
            <legend><?= $escape(__('Agent profiles', 'superpowers')) ?></legend>
            <?php foreach (Settings::profiles() as $id => $name): ?>
                <label class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="agent_profiles[]" value="<?= (int) $id ?>"
                        <?= in_array((string) $id, explode(',', Settings::get('agent_profiles')), true) ? 'checked' : '' ?>>
                    <?= $escape($name) ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <label class="form-label" for="sp-searches"><?= $escape(__('Saved ticket searches (JSON)', 'superpowers')) ?></label>
        <textarea id="sp-searches" class="form-control font-monospace" rows="4" name="searches" maxlength="12000"><?= $escape(Settings::get('searches')) ?></textarea>
        <p class="form-hint"><?= $escape(__('Use local search IDs, each in one group only. Example:', 'superpowers')) ?>
            <code>{"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}</code></p>
    </div>
    <div class="card-footer"><button class="btn btn-primary" type="submit"><?= $escape(__('Save', 'superpowers')) ?></button></div>
</form>
<?php Html::footer();
