<?php
/**
 * Global preferences and per-entity notification-template subject/signature.
 */
require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();
if (!\GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
Session::checkRight('config', UPDATE);

$entities_id = (int) ($_GET['entities_id'] ?? $_POST['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));
if (!Session::haveAccessToEntity($entities_id)) {
    PluginSuperpowersConfig::displayRightError();
}
global $CFG_GLPI;
$config_url = rtrim((string) ($CFG_GLPI['root_doc'] ?? ''), '/') . '/plugins/superpowers/front/config.form.php';
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = null;
    $saved = true;
    $redirect = $config_url . '?entities_id=' . $entities_id;
    if (isset($_POST['creation']) && is_array($_POST['creation'])) {
        PluginSuperpowersCreation::save($entities_id, $_POST['creation']);
        $message = __('Ticket creation settings saved.', 'superpowers');
        $redirect .= '#creation-' . $entities_id;
    } elseif (isset($_POST['save_template_assignment'])) {
        $assignment_entities_id = filter_var($_POST['assignment_entities_id'] ?? null, FILTER_VALIDATE_INT);
        if (!is_int($assignment_entities_id) || $assignment_entities_id < 0 || !Session::haveAccessToEntity($assignment_entities_id)) {
            PluginSuperpowersConfig::displayRightError();
        }
        $template = filter_var($_POST['notificationtemplates_id'] ?? null, FILTER_VALIDATE_INT);
        if (is_int($template) && PluginSuperpowersConfig::saveNotificationTemplateAssignment($assignment_entities_id, $template)) {
            $message = __('Template assignment saved.', 'superpowers');
        } else {
            $saved = false;
            $message = __('Could not save this template. Check your selection.', 'superpowers');
        }
        $redirect .= '#superpowers-assignment-' . $assignment_entities_id;
    } elseif (isset($_POST['save_global_settings'])) {
        PluginSuperpowersConfig::saveGlobalPreferences($_POST);
        $message = __('Global settings saved.', 'superpowers');
    }
    if (($_POST['inline_save'] ?? '') === '1') {
        header('Content-Type: application/json');
        echo json_encode(['saved' => $saved && $message !== null, 'message' => $message], JSON_THROW_ON_ERROR);
        exit;
    }
    if ($message !== null) {
        Session::addMessageAfterRedirect($message, false, $saved ? INFO : ERROR);
    }
    Html::redirect($redirect);
}

Html::header(__('Outbound email', 'superpowers'), $config_url, 'config', 'plugins');

$settings = PluginSuperpowersConfig::forEntity(0);
$footer = static function (string $label) use ($escape): void {
    echo '<div class="card-footer d-flex gap-3 flex-wrap align-items-center">'
        . '<button type="submit" class="btn btn-primary text-wrap text-break">' . $escape($label) . '</button>'
        . '<span role="status" data-unsaved hidden>' . $escape(__('Unsaved changes', 'superpowers')) . '</span>'
        . '<span role="status" data-result></span></div></form>';
};
echo '<a href="config.php#sp-mailer" class="btn btn-sm btn-outline-secondary mb-3">'
    . '<i class="ti ti-arrow-left" aria-hidden="true"></i>' . $escape(__('Back to modules', 'superpowers')) . '</a>';
echo '<div id="superpowers-settings" class="row g-3" data-error="'
    . $escape(__('Save could not be confirmed. Check the settings before trying again.', 'superpowers')) . '">';
echo '<div class="col-12 col-xl-6"><form class="card" method="post" action="' . $escape($config_url) . '">';
echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
echo Html::hidden('entities_id', ['value' => $entities_id]);
echo Html::hidden('save_global_settings', ['value' => 1]);
echo '<div class="card-header"><h2 class="card-title">' . __('Global settings', 'superpowers') . '</h2></div>';
$groups = [
    [__('Replies and timeline', 'superpowers'), __('The waiting status only takes effect when the reply is sent. Timeline order applies to all tickets.', 'superpowers'), [
        'set_waiting' => __('Preselect waiting status', 'superpowers'),
        'timeline_newest_first' => __('Newest timeline entries first', 'superpowers'),
    ]],
    [__('Ticket actions', 'superpowers'), __('Choose which actions appear as buttons on the ticket. Other actions stay in the GLPI menu.', 'superpowers'), [
        'show_action_reply' => __('Answer', 'superpowers'),
        'show_action_task' => __('Task', 'superpowers'),
        'show_action_document' => __('Document', 'superpowers'),
        'show_action_internal_note' => __('Internal note', 'superpowers'),
    ]],
    [__('Email dialog', 'superpowers'), __('Choose the available email and internal-note controls.', 'superpowers'), [
        'show_sender_entity_hierarchy' => __('Show full entity hierarchy in sender selection', 'superpowers'),
        'show_answer_templates' => __('Answer templates', 'superpowers'),
        'show_solution_templates' => __('Solution templates', 'superpowers'),
        'show_followup_source' => __('Followup source', 'superpowers'),
    ]],
];
foreach ($groups as $index => [$title, $description, $options]) {
    echo '<div class="card-body">';
    if ($index === 0) {
        echo '<h3 class="mb-2">' . $escape($title) . '</h3>';
    } else {
        echo '<details><summary class="h3 mb-0">' . $escape($title) . '</summary>';
    }
    echo '<p class="text-secondary mt-2">' . $escape($description) . '</p>';
    foreach ($options as $key => $label) {
        echo '<label class="form-check form-switch mb-2" for="superpowers-' . $key . '">'
            . '<input class="form-check-input" role="switch" type="checkbox" id="superpowers-' . $key
            . '" name="' . $key . '" value="1"' . ($settings[$key] ? ' checked' : '') . '>'
            . '<span class="form-check-label">' . $escape($label) . '</span></label>';
    }
    echo $index === 0 ? '</div>' : '</details></div>';
}
$footer(__('Save global settings', 'superpowers'));
echo '</div>';

global $DB;
$active_entities = array_values(array_unique(array_map('intval', Session::getActiveEntities())));
$active_entity = (int) ($_SESSION['glpiactive_entity'] ?? 0);
if (!in_array($active_entity, $active_entities, true) && Session::haveAccessToEntity($active_entity)) {
    $active_entities[] = $active_entity;
}
$entities = [];
if ($active_entities !== []) {
    foreach ($DB->request([
        'SELECT' => ['id', 'name', 'completename'],
        'FROM' => Entity::getTable(),
        'WHERE' => ['id' => $active_entities],
        'ORDERBY' => 'completename',
    ]) as $entity) {
        $entities[(int) $entity['id']] = $entity;
    }
}

echo '<div class="col-12 col-xl-6"><div class="card"><div class="card-header"><h2 class="card-title">'
    . __('Template by entity', 'superpowers') . '</h2></div><div class="card-body text-secondary">'
    . __('The selected template provides the initial subject and signature.', 'superpowers') . ' '
    . __('Without its own template, an entity can inherit one from a parent entity.', 'superpowers')
    . '</div>';
foreach ($entities as $matrix_entities_id => $entity) {
    $assignment = PluginSuperpowersConfig::notificationTemplateAssignmentForEntity($matrix_entities_id);
    $source = $entities[$assignment['source_entities_id']]['completename']
        ?? $entities[$assignment['source_entities_id']]['name']
        ?? (string) $assignment['source_entities_id'];
    $effective = __('No template', 'superpowers');
    if ($assignment['effective'] > 0) {
        $template = new NotificationTemplate();
        $effective = $template->getFromDB($assignment['effective'])
            ? $escape((string) $template->getName())
            : $escape(sprintf(__('Template #%d', 'superpowers'), $assignment['effective']));
        if ($assignment['source_entities_id'] !== $matrix_entities_id) {
            $effective .= '<div class="text-secondary">'
                . $escape(sprintf(__('Inherited from %s', 'superpowers'), (string) $source)) . '</div>';
        }
    }
    $form_id = 'superpowers-assignment-' . $matrix_entities_id;
    $name = (string) ($entity['name'] ?: $entity['completename']);
    echo '<form class="border-top text-break" id="' . $form_id . '" data-template="' . $assignment['direct']
        . '" method="post" action="' . $escape($config_url) . '">';
    echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
    echo Html::hidden('entities_id', ['value' => $entities_id]);
    echo Html::hidden('assignment_entities_id', ['value' => $matrix_entities_id]);
    echo Html::hidden('save_template_assignment', ['value' => 1]);
    echo '<div class="card-body"><h3>' . $escape((string) ($entity['completename'] ?: $name)) . '</h3>';
    $rand = mt_rand();
    echo '<label class="form-label" for="dropdown_notificationtemplates_id' . $rand . '">'
        . __('Assigned template', 'superpowers') . '</label>';
    NotificationTemplate::dropdown([
        'name'       => 'notificationtemplates_id',
        'rand'       => $rand,
        'value'      => $assignment['direct'],
        'width'      => '100%',
        'emptylabel' => $matrix_entities_id === 0 ? __('No template', 'superpowers') : __('Inherit from parent', 'superpowers'),
        'condition'  => ['itemtype' => Ticket::class],
    ]);
    echo '<div class="form-label mt-3">' . __('Effective template', 'superpowers') . '</div>'
        . '<div data-effective="' . $escape(__('Refresh after saving all changes to see the effective template.', 'superpowers')) . '">'
        . $effective . '</div></div>';
    $footer(sprintf(__('Save for %s', 'superpowers'), $name));
}
if ($entities === []) {
    echo '<div class="card-body">' . __('No accessible entities.', 'superpowers') . '</div>';
}
echo '</div></div>';
$profiles = PluginSuperpowersCreation::profiles();
$policies = Config::getConfigurationValues('plugin:superpowers');
echo '<section class="col-12"><h2>' . __('Ticket creation', 'superpowers') . '</h2><p>'
    . __('Exclusive mode requires ticket creation, read and update rights. Linked creation is unavailable.', 'superpowers') . '</p>';
foreach ($entities as $id => $entity) {
    echo '<form class="card mb-3" id="creation-' . $id . '" method="post" action="' . $escape($config_url) . '">'
        . Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()])
        . Html::hidden('entities_id', ['value' => $id])
        . '<h3 class="card-header">' . $escape($entity['completename']) . '</h3><div class="card-body row g-3">';
    foreach ($profiles as $profile => $name) {
        $mode = $policies[PluginSuperpowersCreation::key($id, $profile)] ?? ($profile ? 'inherit' : 'standard');
        $choices = $profile ? ['inherit' => __('Entity default', 'superpowers')] : [];
        $choices['standard'] = __('GLPI standard', 'superpowers');
        $choices['exclusive'] = __('Ticketmailer only', 'superpowers');
        echo '<label class="col-md-4">' . $escape($name) . '<select class="form-select" name="creation[' . $profile . ']">';
        foreach ($choices as $value => $label) {
            echo '<option value="' . $value . '"' . ($value === $mode ? ' selected' : '') . '>' . $escape($label) . '</option>';
        }
        echo '</select></label>';
    }
    echo '</div>';
    $footer(sprintf(__('Save for %s', 'superpowers'), $entity['completename']));
}
echo '</section></div>';
Html::footer();
