<?php

declare(strict_types=1);

use GlpiPlugin\Superpowers\Modules;
use GlpiPlugin\Superpowers\NotificationSettings;
use GlpiPlugin\Superpowers\WorkspaceSettings;

require_once __DIR__ . '/../inc/bootstrap.php';
Session::checkLoginUser();
Session::checkRight('config', UPDATE);
if (!Plugin::isPluginActive('superpowers')) {
    throw new Glpi\Exception\Http\AccessDeniedHttpException();
}
$url = $GLOBALS['CFG_GLPI']['root_doc'] . '/plugins/superpowers/front/config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // GLPI 12 checks the request origin in CheckCsrfListener before dispatch.
    try {
        Modules::save($_POST);
        Session::addMessageAfterRedirect(__('Settings saved.', 'superpowers'), false, INFO);
    } catch (DomainException $error) {
        Session::addMessageAfterRedirect(__('Settings not saved. Resolve overlapping ticket email rules first.', 'superpowers'), false, ERROR);
    } catch (InvalidArgumentException $error) {
        Session::addMessageAfterRedirect(__('Check the search groups and agent profiles.', 'superpowers'), false, ERROR);
    }
    Html::redirect($url);
}
Html::header('GLPI Superpowers', $url, 'config', 'plugins');
$selected = Modules::selected();
$conflicts = NotificationSettings::mailConflicts();
$profiles = WorkspaceSettings::profiles();
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$labels = [
    'appearance' => __('Appearance: compact search results', 'superpowers'),
    'navigation' => __('Navigation', 'superpowers'),
    'workspace' => 'Ticket Workspace',
    'mailer' => 'Ticketmailer',
    'notifications' => __('Agent notifications via the GLPI queue', 'superpowers'),
    'knowledge' => __('Knowledge base: reading view', 'superpowers'),
];
$check = static function (string $name, string $label, bool $checked, string $value = '1') use ($escape): void { ?>
    <label class="form-check form-switch">
        <input type="checkbox" class="form-check-input" name="<?= $escape($name) ?>" value="<?= $escape($value) ?>" <?= $checked ? 'checked' : '' ?>>
        <span class="form-check-label"><?= $escape($label) ?></span>
    </label>
<?php };
?>
<form method="post" action="<?= $escape($url) ?>" class="card mx-auto" id="superpowers-settings">
    <h2 class="card-header">GLPI Superpowers</h2>
    <?php if (Modules::conflict()): ?>
        <p class="alert alert-danger"><?= $escape(__('Deactivate the predecessor plugins before using Superpowers.', 'superpowers')) ?></p>
    <?php else: ?>
    <div class="card-body row g-4">
        <fieldset class="col-12 col-xl-4">
            <legend><?= $escape(__('Modules', 'superpowers')) ?></legend>
            <?php foreach ($labels as $key => $label) {
                $check("modules[$key]", $label, $selected[$key]);
            } ?>
            <?php if ($selected['mailer']): ?>
                <a class="btn btn-outline-primary mt-2" href="config.form.php"><?= $escape(__('Outbound email', 'superpowers')) ?></a>
            <?php endif; ?>
        </fieldset>
        <fieldset class="col-12 col-xl-4">
            <legend><?= $escape(__('Navigation', 'superpowers')) ?></legend>
            <label class="form-label" for="sp-logo"><?= $escape(__('Logo destination', 'superpowers')) ?></label>
            <select class="form-select mb-3" id="sp-logo" name="logo">
                <option value="default"><?= $escape(__('GLPI standard', 'superpowers')) ?></option>
                <option value="tickets" <?= WorkspaceSettings::get('logo') === 'tickets' ? 'selected' : '' ?>><?= $escape(__('Ticket list', 'superpowers')) ?></option>
            </select>
            <?php
            $check('navigation', __('Agent shortcuts', 'superpowers'), WorkspaceSettings::get('navigation') === '1');
            $check('landing', __('Open tickets at sign-in for agents', 'superpowers'), WorkspaceSettings::get('landing') === '1');
            ?>
            <h3 class="mt-3"><?= $escape(__('Agent profiles for navigation and workspace', 'superpowers')) ?></h3>
            <?php foreach ($profiles as $id => $name) {
                $check('agent_profiles[]', $name, in_array((string) $id, explode(',', WorkspaceSettings::get('agent_profiles')), true), (string) $id);
            } ?>
        </fieldset>
        <fieldset class="col-12 col-xl-4">
            <legend><?= $escape(__('Ticket notifications', 'superpowers')) ?></legend>
            <?php if ($conflicts): ?>
                <p class="alert alert-warning"><?= $escape(__('Agent notifications blocked by GLPI email rules (IDs):', 'superpowers')) ?> <?= implode(', ', $conflicts) ?></p>
            <?php endif; ?>
            <h3><?= $escape(__('Recipient profiles', 'superpowers')) ?></h3>
            <?php foreach ($profiles as $id => $name) {
                $check('recipients[]', $name, in_array((string) $id, explode(',', NotificationSettings::get('agent_profiles')), true), (string) $id);
            } ?>
        </fieldset>
        <fieldset class="col-12">
            <legend>Ticket Workspace</legend>
            <?php
            $check('overview', __('Ticket overview: search groups, filters and refresh', 'superpowers'), WorkspaceSettings::get('overview') === '1');
            $check('details', __('Ticket details: agent actions', 'superpowers'), WorkspaceSettings::get('details') === '1');
            ?>
            <label class="form-label" for="sp-searches"><?= $escape(__('Saved ticket searches (JSON)', 'superpowers')) ?></label>
            <textarea id="sp-searches" class="form-control font-monospace" rows="3" name="searches" maxlength="12000"><?= $escape(WorkspaceSettings::get('searches')) ?></textarea>
            <p class="form-hint"><?= $escape(__('Use local search IDs, each in one group only. Example:', 'superpowers')) ?>
                <code>{"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}</code></p>
        </fieldset>
    </div>
    <div class="card-footer">
        <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>
        <input type="hidden" name="complete" value="1">
        <button class="btn btn-primary" type="submit"><?= $escape(__('Save', 'superpowers')) ?></button>
    </div>
    <?php endif; ?>
</form>
<?php Html::footer();
