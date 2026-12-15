<?php
/**
 * Global preferences and per-entity notification-template subject/signature.
 */
require_once __DIR__ . '/../inc/bootstrap.php';

Session::checkLoginUser();
Session::checkRight('config', UPDATE);

$entities_id = (int) ($_GET['entities_id'] ?? $_POST['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));
if (!Session::haveAccessToEntity($entities_id)) {
    PluginTicketmailerConfig::displayRightError();
}
global $CFG_GLPI;
$config_url = rtrim((string) ($CFG_GLPI['root_doc'] ?? ''), '/') . '/plugins/ticketmailer/front/config.form.php';
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $redirect = $config_url . '?entities_id=' . $entities_id;
    if (isset($_POST['creation']) && is_array($_POST['creation'])) {
        PluginTicketmailerCreation::save($entities_id, $_POST['creation']);
        Session::addMessageAfterRedirect(__('Ticket creation settings saved.', 'ticketmailer'), false, INFO);
        $redirect .= '#creation-' . $entities_id;
    } elseif (isset($_POST['save_template_assignment'])) {
        $assignment_entities_id = filter_var($_POST['assignment_entities_id'] ?? null, FILTER_VALIDATE_INT);
        if (!is_int($assignment_entities_id) || $assignment_entities_id < 0 || !Session::haveAccessToEntity($assignment_entities_id)) {
            PluginTicketmailerConfig::displayRightError();
        }
        $template = filter_var($_POST['notificationtemplates_id'] ?? null, FILTER_VALIDATE_INT);
        if (is_int($template) && PluginTicketmailerConfig::saveNotificationTemplateAssignment($assignment_entities_id, $template)) {
            Session::addMessageAfterRedirect(__('Template assignment saved.', 'ticketmailer'), false, INFO);
        } else {
            Session::addMessageAfterRedirect(__('Could not save this template. Check your selection.', 'ticketmailer'), false, ERROR);
        }
        $redirect .= '#ticketmailer-assignment-' . $assignment_entities_id;
    } elseif (isset($_POST['save_global_settings'])) {
        PluginTicketmailerConfig::saveGlobalPreferences($_POST);
        Session::addMessageAfterRedirect(__('Global settings saved.', 'ticketmailer'), false, INFO);
    }
    Html::redirect($redirect);
}

Html::header(__('Outbound email', 'ticketmailer'), $config_url, 'config', 'plugins');

$settings = PluginTicketmailerConfig::forEntity(0);
$settings['unified_replies'] = PluginTicketmailerConfig::unifiedReplies();
echo '<div id="ticketmailer-settings" class="row g-3" data-discard="'
    . $escape(__('Saving this section will discard unsaved changes in other sections. Continue?', 'ticketmailer')) . '">';
echo '<div class="col-12 col-xl-6"><form class="card" method="post" action="' . $escape($config_url) . '">';
echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
echo Html::hidden('entities_id', ['value' => $entities_id]);
echo Html::hidden('save_global_settings', ['value' => 1]);
echo '<div class="card-header"><h2 class="card-title">' . __('Global settings', 'ticketmailer') . '</h2></div>';
$groups = [
    [__('Replies and timeline', 'ticketmailer'), __('The waiting status only takes effect when the reply is sent. Timeline order applies to all tickets.', 'ticketmailer'), [
        'set_waiting' => __('Preselect waiting status', 'ticketmailer'),
        'timeline_newest_first' => __('Newest timeline entries first', 'ticketmailer'),
    ]],
    [__('Ticket actions', 'ticketmailer'), __('Choose which actions appear as buttons on the ticket. Other actions stay in the GLPI menu.', 'ticketmailer'), [
        'unified_replies' => __('Combine replies and solutions; allow saving without recipients', 'ticketmailer'),
        'show_action_reply' => __('Answer', 'ticketmailer'),
        'show_action_task' => __('Task', 'ticketmailer'),
        'show_action_solution' => __('Solution', 'ticketmailer'),
        'show_action_document' => __('Document', 'ticketmailer'),
        'show_action_internal_note' => __('Internal note', 'ticketmailer'),
    ]],
    [__('Email dialog', 'ticketmailer'), __('Choose the available email and internal-note controls.', 'ticketmailer'), [
        'show_sender_entity_hierarchy' => __('Show full entity hierarchy in sender selection', 'ticketmailer'),
        'show_answer_templates' => __('Answer templates', 'ticketmailer'),
        'show_solution_templates' => __('Solution templates', 'ticketmailer'),
        'show_followup_source' => __('Followup source', 'ticketmailer'),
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
        echo '<label class="form-check form-switch mb-2" for="ticketmailer-' . $key . '">'
            . '<input class="form-check-input" role="switch" type="checkbox" id="ticketmailer-' . $key
            . '" name="' . $key . '" value="1"' . ($settings[$key] ? ' checked' : '') . '>'
            . '<span class="form-check-label">' . $escape($label) . '</span></label>';
    }
    echo $index === 0 ? '</div>' : '</details></div>';
}
echo '<div class="card-footer"><button type="submit" class="btn btn-primary">'
    . __('Save global settings', 'ticketmailer') . '</button></div></form></div>';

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
    . __('Template by entity', 'ticketmailer') . '</h2></div><div class="card-body text-secondary">'
    . __('The selected template provides the initial subject and signature.', 'ticketmailer') . ' '
    . __('Without its own template, an entity can inherit one from a parent entity.', 'ticketmailer')
    . '</div>';
foreach ($entities as $matrix_entities_id => $entity) {
    $assignment = PluginTicketmailerConfig::notificationTemplateAssignmentForEntity($matrix_entities_id);
    $source = $entities[$assignment['source_entities_id']]['completename']
        ?? $entities[$assignment['source_entities_id']]['name']
        ?? (string) $assignment['source_entities_id'];
    $effective = __('No template', 'ticketmailer');
    if ($assignment['effective'] > 0) {
        $template = new NotificationTemplate();
        $effective = $template->getFromDB($assignment['effective'])
            ? $escape((string) $template->getName())
            : $escape(sprintf(__('Template #%d', 'ticketmailer'), $assignment['effective']));
        if ($assignment['source_entities_id'] !== $matrix_entities_id) {
            $effective .= '<div class="text-secondary">'
                . $escape(sprintf(__('Inherited from %s', 'ticketmailer'), (string) $source)) . '</div>';
        }
    }
    $form_id = 'ticketmailer-assignment-' . $matrix_entities_id;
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
        . __('Assigned template', 'ticketmailer') . '</label>';
    NotificationTemplate::dropdown([
        'name'       => 'notificationtemplates_id',
        'rand'       => $rand,
        'value'      => $assignment['direct'],
        'width'      => '100%',
        'emptylabel' => $matrix_entities_id === 0 ? __('No template', 'ticketmailer') : __('Inherit from parent', 'ticketmailer'),
        'condition'  => ['itemtype' => Ticket::class],
    ]);
    echo '<div class="form-label mt-3">' . __('Effective template', 'ticketmailer') . '</div>' . $effective . '</div>';
    echo '<div class="card-footer"><button type="submit" class="btn btn-primary text-wrap text-break">'
        . $escape(sprintf(__('Save for %s', 'ticketmailer'), $name)) . '</button></div></form>';
}
if ($entities === []) {
    echo '<div class="card-body">' . __('No accessible entities.', 'ticketmailer') . '</div>';
}
echo '</div></div>';
$profiles = PluginTicketmailerCreation::profiles();
$policies = Config::getConfigurationValues('plugin:ticketmailer');
echo '<section class="col-12"><h2>' . __('Ticket creation', 'ticketmailer') . '</h2><p>'
    . __('Exclusive mode requires ticket creation, read and update rights. Linked creation is unavailable.', 'ticketmailer') . '</p>';
foreach ($entities as $id => $entity) {
    echo '<form class="card mb-3" id="creation-' . $id . '" method="post" action="' . $escape($config_url) . '">'
        . Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()])
        . Html::hidden('entities_id', ['value' => $id])
        . '<h3 class="card-header">' . $escape($entity['completename']) . '</h3><div class="card-body row g-3">';
    foreach ($profiles as $profile => $name) {
        $mode = $policies[PluginTicketmailerCreation::key($id, $profile)] ?? ($profile ? 'inherit' : 'standard');
        $choices = $profile ? ['inherit' => __('Entity default', 'ticketmailer')] : [];
        $choices['standard'] = __('GLPI standard', 'ticketmailer');
        $choices['exclusive'] = __('Ticketmailer only', 'ticketmailer');
        echo '<label class="col-md-4">' . $escape($name) . '<select class="form-select" name="creation[' . $profile . ']">';
        foreach ($choices as $value => $label) {
            echo '<option value="' . $value . '"' . ($value === $mode ? ' selected' : '') . '>' . $escape($label) . '</option>';
        }
        echo '</select></label>';
    }
    echo '</div><div class="card-footer"><button class="btn btn-primary" type="submit">' . __('Save') . '</button></div></form>';
}
echo '</section></div>';
Html::footer();
