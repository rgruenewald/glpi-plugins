<?php

declare(strict_types=1);

use GlpiPlugin\Ticketworkspace\Settings;

if (!defined('GLPI_ROOT') || !isset($GLOBALS['DB'])) {
    http_response_code(403);
    exit;
}

Session::checkLoginUser();
Session::checkRight('config', UPDATE);
if (!Plugin::isPluginActive('ticketworkspace')) {
    throw new Glpi\Exception\Http\AccessDeniedHttpException();
}
$url = $GLOBALS['CFG_GLPI']['root_doc'] . '/plugins/ticketworkspace/front/config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // GLPI 12's CheckCsrfListener checks the request origin before dispatch.
    try {
        Settings::save($_POST);
        Session::addMessageAfterRedirect(__('Settings saved.', 'ticketworkspace'), false, INFO);
    } catch (InvalidArgumentException $e) {
        Session::addMessageAfterRedirect(__('Check the search groups and agent profiles.', 'ticketworkspace'), false, ERROR);
    }
    Html::redirect($url);
}

Html::header('Ticket Workspace', $url, 'config', 'plugins');
$labels = [
    'navigation' => __('Navigation: ticket logo link and agent shortcuts', 'ticketworkspace'),
    'overview' => __('Ticket overview: search groups, filters and refresh', 'ticketworkspace'),
    'details' => __('Ticket details: agent actions', 'ticketworkspace'),
    'landing' => __('Open tickets instead of the central dashboard for agents (requires navigation)', 'ticketworkspace'),
];
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<form method="post" action="<?= $escape($url) ?>" class="card mx-auto" id="ticketworkspace-settings">
    <h2 class="card-header">Ticket Workspace</h2>
    <div class="card-body">
        <fieldset class="mb-4">
            <legend><?= $escape(__('Modules', 'ticketworkspace')) ?></legend>
            <?php foreach ($labels as $key => $label): ?>
                <label class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" name="<?= $key ?>" value="1"
                        <?= Settings::get($key) === '1' ? 'checked' : '' ?>>
                    <?= $escape($label) ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <fieldset class="mb-4">
            <legend><?= $escape(__('Agent profiles', 'ticketworkspace')) ?></legend>
            <?php foreach (Settings::profiles() as $id => $name): ?>
                <label class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="agent_profiles[]" value="<?= (int) $id ?>"
                        <?= in_array((string) $id, explode(',', Settings::get('agent_profiles')), true) ? 'checked' : '' ?>>
                    <?= $escape($name) ?>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <label class="form-label" for="sp-searches"><?= $escape(__('Saved ticket searches (JSON)', 'ticketworkspace')) ?></label>
        <textarea id="sp-searches" class="form-control font-monospace" rows="4" name="searches" maxlength="12000"><?= $escape(Settings::get('searches')) ?></textarea>
        <p class="form-hint"><?= $escape(__('Use local search IDs, each in one group only. Example:', 'ticketworkspace')) ?>
            <code>{"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}</code></p>
    </div>
    <div class="card-footer"><button class="btn btn-primary" type="submit"><?= $escape(__('Save', 'ticketworkspace')) ?></button></div>
</form>
<?php Html::footer();
