<?php

declare(strict_types=1);

use GlpiPlugin\Superpowers\Branding;
use GlpiPlugin\Superpowers\Modules;
use GlpiPlugin\Superpowers\Navigation;
use GlpiPlugin\Superpowers\NotificationSettings;
use GlpiPlugin\Superpowers\WorkspaceSettings;

require_once __DIR__ . '/../inc/bootstrap.php';
Session::checkLoginUser();
Session::checkRight('config', UPDATE);
if (!Plugin::isPluginActive('superpowers')) {
    throw new Glpi\Exception\Http\AccessDeniedHttpException();
}
$url = $GLOBALS['CFG_GLPI']['root_doc'] . '/plugins/superpowers/front/config.php';
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$labels = [
    'navigation' => __('Navigation & Appearance', 'superpowers'),
    'workspace' => 'Ticket Workspace',
    'mailer' => 'Ticketmailer',
    'notifications' => __('Agent notifications', 'superpowers'),
    'knowledge' => __('Knowledge base', 'superpowers'),
];
$icons = [
    'navigation' => 'compass', 'workspace' => 'layout-dashboard',
    'mailer' => 'mail', 'notifications' => 'bell', 'knowledge' => 'book',
];
$descriptions = [
    'navigation' => __('Choose the menu position and table spacing. Set up shortcuts and the start page for agents.', 'superpowers'),
    'workspace' => __('Group saved ticket searches in the sidebar. Agents can reply, create tasks and add documents directly in the ticket timeline.', 'superpowers'),
    'mailer' => __('Write emails and replies directly in a ticket. Sent messages appear in the timeline. Use private notes for internal discussions.', 'superpowers'),
    'notifications' => __('Choose which agent profiles receive automatic emails about new tickets, external replies and assignments.', 'superpowers'),
    'knowledge' => __('Articles and FAQs that start with a main heading no longer show an extra title. Update details appear below the text.', 'superpowers'),
];
$section = $_GET['section'] ?? '';
$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$audience = new \GlpiPlugin\Superpowers\Audience();
$pages = [
    'workspace' => ['overview' => __('Ticket overview', 'superpowers'), 'details' => __('Ticket details', 'superpowers')],
    'navigation' => ['layout' => __('Menu & layout', 'superpowers'), 'branding' => __('Logo & colors', 'superpowers'), 'start' => __('Start page & links', 'superpowers')],
];
if (!$posted) {
    $section = match ($section) {
        'appearance' => 'navigation', 'profiles', 'searches' => 'workspace', default => $section,
    };
}
$tabs = is_string($section) ? ($pages[$section] ?? []) : [];
$tab = $_GET['tab'] ?? array_key_first($tabs);
if (!$posted && $tabs && ($tab === 'profiles' || ($_GET['section'] ?? '') === 'profiles')) {
    $tab = $section === 'workspace' ? 'details' : 'layout';
}
$audiencePost = $posted && isset($_POST['feature']) && in_array($section, ['navigation', 'workspace', 'knowledge', 'mailer'], true);
if (!is_string($section) || (!isset($labels[$section]) && $section !== '' && !($posted && $section === 'toggle'))
    || ($tab !== null && (!is_string($tab) || !isset($tabs[$tab])))
    || ($posted && !$audiencePost && !$tabs && !in_array($section, ['toggle', 'notifications', 'knowledge'], true))) {
    throw new Glpi\Exception\Http\BadRequestHttpException();
}
$inline = $posted && ($_POST['inline_save'] ?? '') === '1' && $section !== 'toggle';
$error = '';
if ($posted) {
    try {
        $result = Modules::save($audiencePost ? 'audience' : ($tab ?? $section), $_POST);
        if (!$inline) {
            if ($audiencePost && $section === 'mailer') {
                Html::redirect($GLOBALS['CFG_GLPI']['root_doc'] . '/plugins/superpowers/front/config.form.php');
                exit;
            }
            Session::addMessageAfterRedirect(__('Settings saved.', 'superpowers'), false, INFO);
            $anchor = $section === 'toggle' ? $_POST['module'] : $section;
            Html::redirect($url . ($section === 'toggle' ? '#sp-' . ($anchor === 'interface' ? 'navigation' : $anchor)
                : '?section=' . $section . ($tab ? '&tab=' . $tab : '')));
            exit;
        }
    } catch (DomainException $exception) {
        $error = __('Settings not saved. Resolve overlapping ticket email rules first.', 'superpowers');
    } catch (InvalidArgumentException $exception) {
        $error = match ($exception->getMessage()) {
            'branding' => __('Check the shape, color values and palette.', 'superpowers'),
            'image' => __('Choose a valid PNG, JPEG or WebP image up to 2 MB.', 'superpowers'),
            'stale' => __('Settings changed elsewhere. Reload the page before editing.', 'superpowers'),
            'default' => __('Check the GLPI default. Reload if it was changed elsewhere.', 'superpowers'),
            'hidden' => __('Keep unavailable searches in their original group.', 'superpowers'),
            'searches' => __('Check the JSON format, start view and search groups.', 'superpowers'),
            'group' => __('Each group needs a name and at least one search.', 'superpowers'),
            'ids' => __('Use positive search IDs, each in one group only.', 'superpowers'),
            'recipients' => __('Choose at least one recipient profile.', 'superpowers'),
            default => __('Settings were not saved.', 'superpowers'),
        };
    }
    if ($inline && $error !== '') {
        header('Content-Type: application/json');
        echo json_encode(['saved' => false, 'message' => $error], JSON_THROW_ON_ERROR);
        exit;
    }
    if ($section === 'toggle') {
        // A failed activation must show the saved profiles, not an empty toggle POST.
        $section = ($_POST['module'] ?? '') === 'notifications' ? 'notifications' : '';
        $posted = false;
    }
}
$snapshot = Modules::formSnapshot();
$revision = $snapshot['revision'];
if ($error !== '' && ($_POST['revision'] ?? null) !== $revision) {
    $posted = false;
}
$settings = $snapshot['settings'];
$saved = array_intersect_key($settings, $labels);
$saved['navigation'] = $settings['interface'];
$profiles = WorkspaceSettings::profiles();
$conflicts = NotificationSettings::mailConflicts();
$missing = static fn(string $feature): bool => !array_intersect(array_keys($profiles), WorkspaceSettings::audience($feature) ?? array_keys($profiles));
$recipients = array_intersect(explode(',', NotificationSettings::get('agent_profiles')), array_keys($profiles));
$needsAgents = WorkspaceSettings::effective('navigation') === '1' || WorkspaceSettings::effective('landing') === '1';
$issues = [];
if (!$settings['appearance'] && !$snapshot['branding'] && !$needsAgents && WorkspaceSettings::effective('logo') !== 'tickets') {
    $issues['navigation'] = __('Select at least one feature.', 'superpowers');
} elseif ((WorkspaceSettings::effective('navigation') === '1' && $missing('navigation'))
    || (WorkspaceSettings::effective('landing') === '1' && $missing('landing'))
    || ($settings['appearance'] && $missing('compact'))
    || (WorkspaceSettings::effective('logo') === 'tickets' && $missing('logo'))) {
    $issues['navigation'] = __('Select profiles for the enabled features.', 'superpowers');
}
if (WorkspaceSettings::get('details') !== '1' && WorkspaceSettings::get('overview') !== '1') {
    $issues['workspace'] = __('Select a ticket view.', 'superpowers');
} elseif ((WorkspaceSettings::get('details') === '1' && $missing('details'))
    || (WorkspaceSettings::get('overview') === '1' && $missing('overview'))) {
    $issues['workspace'] = __('Select profiles for the enabled features.', 'superpowers');
}
if ($missing('mailer')) {
    $issues['mailer'] = __('Select profiles for the enabled features.', 'superpowers');
}
if (WorkspaceSettings::get('article_view') !== '0' && WorkspaceSettings::audience('knowledge') === []) {
    $issues['knowledge'] = __('Select profiles for the enabled features.', 'superpowers');
}
if (!$recipients || $conflicts) {
    $issues['notifications'] = __('Choose at least one recipient profile.', 'superpowers');
}
$status = static fn(string $key): array => match (true) {
    !$saved[$key] => [__('Inactive', 'superpowers'), 'secondary'],
    $key === 'notifications' && (bool) $conflicts => [__('Blocked', 'superpowers'), 'danger'],
    isset($issues[$key]) => [__('Incomplete', 'superpowers'), 'warning'],
    default => [__('Active', 'superpowers'), 'success'],
};
if ($inline && isset($result)) {
    [$state, $color] = $status($section);
    header('Content-Type: application/json');
    echo json_encode([
        'branding' => $tab === 'branding' ? Branding::appearance() : null,
        'saved' => true, 'revision' => $result['revision'], 'original' => $result['original'], 'state' => $state, 'color' => $color,
        'issue' => $saved[$section] && $section !== 'notifications' ? ($issues[$section] ?? '') : '',
    ], JSON_THROW_ON_ERROR);
    exit;
}
Html::header('GLPI Superpowers', $url, 'config', 'plugins');
$value = static fn(string $key): string => $posted
    ? (is_string($_POST[$key] ?? null) ? $_POST[$key] : '')
    : (in_array($key, ['logo', 'navigation', 'landing'], true) ? WorkspaceSettings::effective($key) : WorkspaceSettings::get($key));
$imageBase = $GLOBALS['CFG_GLPI']['root_doc'] . '/plugins/superpowers/img/';
$locale = str_starts_with($_SESSION['glpilanguage'] ?? '', 'de') ? 'de' : 'en';
$standard = __('GLPI standard', 'superpowers');
$pictureChoice = static function (string $name, string $selected, array $choices) use ($escape, $imageBase, $locale): void { ?>
    <div class="sp-pictures">
        <?php foreach ($choices as $key => [$title, $file]):
            $src = $escape($imageBase . $file . '-' . $locale . '.png'); ?>
            <div class="sp-picture">
                <label>
                    <input type="radio" name="<?= $name ?>" value="<?= $key ?>" <?= (string) $key === $selected ? 'checked' : '' ?>>
                    <span><?= $escape($title) ?></span>
                    <img src="<?= $src ?>" alt="">
                </label>
                <a class="sp-zoom" href="<?= $src ?>" target="_blank" rel="noopener"
                   aria-label="<?= $escape(__('Enlarge preview', 'superpowers') . ': ' . $title) ?>"><i aria-hidden="true" class="ti ti-zoom-in"></i></a>
            </div>
        <?php endforeach; ?>
    </div>
<?php };
$csrf = static fn(): string => Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
$check = static function (string $name, string $label, bool $checked, string $value = '1') use ($escape): void { ?>
    <label class="form-check form-switch mb-1">
        <input type="checkbox" role="switch" class="form-check-input" name="<?= $escape($name) ?>" value="<?= $escape($value) ?>" <?= $checked ? 'checked' : '' ?>>
        <span class="form-check-label"><?= $escape($label) ?></span>
    </label>
<?php };
?>
<div id="superpowers-settings" class="text-break" data-revision="<?= $revision ?>">
    <?php if (Modules::conflict()): ?>
        <p class="alert alert-danger"><?= $escape(__('Deactivate the predecessor plugins before using Superpowers.', 'superpowers')) ?></p>
    <?php elseif ($section === ''): ?>
        <h2 class="sp-page-title mb-3"><i class="ti ti-rocket me-2" aria-hidden="true"></i>GLPI Superpowers</h2>
        <?php if ($error): ?><p role="alert" class="alert alert-danger"><?= $escape($error) ?></p><?php endif; ?>
        <div class="sp-tiles">
            <?php foreach ($labels as $key => $label):
                $enabled = $saved[$key];
                [$state, $color] = $status($key);
                $href = $key === 'mailer' && $enabled ? 'config.form.php' : '?section=' . $key;
                ?>
                <article class="card card-body gap-3" id="sp-<?= $key ?>">
                    <h3 class="m-0"><a class="stretched-link text-reset d-flex align-items-center gap-2" href="<?= $href ?>">
                        <i class="ti ti-<?= $icons[$key] ?> fs-2" aria-hidden="true"></i><?= $escape($label) ?>
                        <span class="badge bg-<?= $color ?>-lt"><span class="text-body"><?= $escape($state) ?></span></span>
                        <i aria-hidden="true" class="ti ti-chevron-right ms-auto text-secondary"></i>
                    </a></h3>
                    <p class="mb-auto"><?= $escape($descriptions[$key]) ?></p>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <form method="post" action="?section=toggle">
                            <input type="hidden" name="revision" value="<?= $revision ?>">
                            <?= $csrf() ?>
                            <input type="hidden" name="module" value="<?= $key === 'navigation' ? 'interface' : $key ?>">
                            <input type="hidden" name="enabled" value="<?= $enabled ? '0' : '1' ?>">
                            <input type="hidden" name="complete" value="1">
                            <button type="submit" role="switch" aria-checked="<?= $enabled ? 'true' : 'false' ?>" aria-label="<?= $escape($label) ?>"
                                class="sp-switch d-flex gap-2 align-items-center border-0 bg-transparent text-reset">
                                <?= $escape($enabled ? __('On', 'superpowers') : __('Off', 'superpowers')) ?>
                                <span aria-hidden="true"></span>
                            </button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else:
        $action = '?section=' . $section . ($tabs ? '&tab=' . $tab : '');
        $enabled = $saved[$section];
        [$state, $color] = $status($section);
        ?>
        <form method="post" action="<?= $escape($action) ?>" class="card sp-detail sp-settings" <?= $tabs || in_array($section, ['notifications', 'knowledge'], true) ? 'data-autosave' : '' ?>>
            <input type="hidden" name="revision" value="<?= $revision ?>">
            <div class="card-header gap-2 py-2">
                <?php $back = $escape(__('Back to modules', 'superpowers')); ?>
                <a class="btn btn-icon btn-ghost-secondary flex-shrink-0" href="config.php#sp-<?= $section ?>"
                   aria-label="<?= $back ?>" title="<?= $back ?>"><i class="ti ti-arrow-left fs-2" aria-hidden="true"></i></a>
                <h2 class="mb-0"><i class="ti ti-<?= $icons[$section] ?> me-2" aria-hidden="true"></i><?= $escape($labels[$section]) ?></h2>
                <span data-state class="badge bg-<?= $color ?>-lt"><span class="text-body"><?= $escape($state) ?></span></span>
            </div>
            <?php if ($tabs): ?>
                <nav class="nav nav-tabs px-2" aria-label="<?= $escape($labels[$section]) ?>">
                    <?php foreach ($tabs as $name => $title): ?>
                        <a class="nav-link <?= $name === $tab ? 'active' : '' ?>" <?= $name === $tab ? 'aria-current="page"' : '' ?> href="?section=<?= $section ?>&amp;tab=<?= $name ?>"><?= $escape($title) ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <div class="card-body">
                <?php if ($error): ?>
                    <p id="sp-error-<?= $section ?>" role="alert" tabindex="-1" autofocus class="alert alert-danger"><?= $escape($error) ?></p>
                <?php elseif ($enabled && isset($issues[$section]) && $section !== 'notifications'): ?>
                    <p data-issue class="alert alert-warning"><?= $escape($issues[$section]) ?></p>
                <?php elseif (!$enabled && $section !== 'mailer'): ?>
                    <p class="alert alert-info"><?= $escape(__('Module off. Enable it on the overview to use its features.', 'superpowers')) ?></p>
                <?php endif; ?>
                <?php if (!isset($issues[$section]) && $enabled): ?>
                    <p data-issue hidden class="alert alert-warning"></p>
                <?php endif; ?>
                <?php if (in_array($tab, ['overview', 'details'], true)):
                    $overview = $tab === 'overview';
                    $enhanced = $value($tab) === '1';
                    $features = $overview ? [
                        [
                            __('Saved filters', 'superpowers'),
                            __('Open a saved search in the left sidebar to see matching tickets.', 'superpowers'),
                        ],
                        [
                            __('Search or filter', 'superpowers'),
                            __('Enter a term above the results. Search covers all tickets in the active entities. Filter narrows the current results.', 'superpowers'),
                        ],
                        [
                            __('Entity selector above results', 'superpowers'),
                            __('If you have access to several entities, switch above the results instead of opening your profile menu.', 'superpowers'),
                        ],
                        [
                            __('More ticket actions', 'superpowers'),
                            __('Above the results, open More to choose columns, export tickets or open the trash.', 'superpowers'),
                        ],
                        [
                            __('Automatic refresh', 'superpowers'),
                            __('The visible overview refreshes every 15 seconds when idle. Editing filters or selecting tickets pauses updates.', 'superpowers'),
                        ],
                    ] : [
                        [
                            __('Ticket options menu', 'superpowers'),
                            __('Open Ticket options at the top right to switch tabs without leaving the ticket.', 'superpowers'),
                        ],
                        [
                            __('Ticket fields at a glance', 'superpowers'),
                            __('Type, category and priority stay visible. Open More details to see the other fields.', 'superpowers'),
                        ],
                        [
                            __('Replies in the timeline', 'superpowers'),
                            __('Use Reply below the timeline to respond in the ticket.', 'superpowers'),
                        ],
                        [
                            __('Tasks and documents', 'superpowers'),
                            __('Use the arrow next to Reply to add a task or attach a document to the timeline.', 'superpowers'),
                        ],
                    ]; ?>
                    <fieldset class="sp-view mb-3">
                        <legend class="h3 mb-1"><?= $escape($overview ? __('Which ticket overview should GLPI show?', 'superpowers') : __('How should agents work on tickets?', 'superpowers')) ?></legend>
                        <?php $pictureChoice($tab, $enhanced ? '1' : '0', [
                            1 => ['Ticket Workspace', $overview ? 'workspace-marked' : 'details-workspace'],
                            0 => [$standard, $overview ? 'standard' : 'details-standard'],
                        ]); ?>
                        <div class="mt-3 pt-3 border-top sp-key">
                            <h4 class="mb-2"><?= $escape(__('Ticket Workspace features', 'superpowers')) ?></h4>
                            <ul class="sp-features list-unstyled m-0 sp-explained">
                                <?php $number = 0; foreach ($features as $feature): ?>
                                    <li>
                                        <b class="sp-number"><?= ++$number ?></b>
                                        <span><?= $escape($feature[0]) ?></span>
                                        <span class="d-block text-secondary fw-normal mt-1"><?= $escape($feature[1]) ?></span>
                                        <i aria-hidden="true" class="ti ti-check text-success sp-on"></i>
                                        <i aria-hidden="true" class="ti ti-minus sp-off"></i>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php $audience->panel($tab, 'Ticket Workspace', $tab, true); ?>
                    </fieldset>
                <?php endif; ?>
                <?php if ($tab === 'overview'):
                    $dashboard = WorkspaceSettings::systemDefault('default_dashboard_mini_ticket');
                    $groups = ['groups' => Navigation::searches()['groups'] ?? []];
                    ?>
                    <section class="sp-card" data-depends="overview" aria-labelledby="sp-filter-title">
                        <h3 id="sp-filter-title" class="h3"><?= $escape(__('Search filter sidebar', 'superpowers')) ?></h3>
                        <div class="sp-columns sp-pair">
                            <fieldset data-depends="overview" id="sp-sidebar-settings">
                                <legend class="visually-hidden"><?= $escape(__('Sidebar', 'superpowers')) ?></legend>
                                <?php foreach ([
                                    'sidebar_compact' => __('Simplified sidebar', 'superpowers'),
                                    'sidebar_tabs' => __('Tabs for tickets and other areas', 'superpowers'),
                                    'sidebar_counts' => __('Show result counts per filter', 'superpowers'),
                                    'sidebar_width' => __('Remember sidebar width', 'superpowers'),
                                    'sidebar_visibility' => __('Remember whether the sidebar is open', 'superpowers'),
                                ] as $key => $label) {
                                    $check($key, $label, $value($key) === '1');
                                } ?>
                                <div class="sp-filter-row">
                                    <label for="sp-sidebar-filter"><?= $escape(__('Show search field', 'superpowers')) ?></label>
                                    <select class="form-select" name="sidebar_filter" id="sp-sidebar-filter">
                                        <?php foreach (['auto' => __('From 8 filters', 'superpowers'), 'always' => __('Always', 'superpowers'), 'never' => __('Never', 'superpowers')] as $key => $label): ?>
                                            <option value="<?= $key ?>" <?= $value('sidebar_filter') === $key ? 'selected' : '' ?>><?= $escape($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </fieldset>
                            <section class="sp-pane" id="sp-sidebar-demo">
                                <h3><?= $escape(__('Sidebar preview', 'superpowers')) ?></h3>
                                <div class="sp-sidebar-window">
                                    <strong class="sp-compact-only"><?= $escape(__('Search filters', 'superpowers')) ?> <i class="ti ti-dots ms-auto"></i><i class="ti ti-layout-sidebar-left-collapse"></i></strong>
                                    <strong class="sp-expanded-only"><i class="ti ti-bookmarks"></i> <?= $escape(__('Saved searches', 'superpowers')) ?><i class="ti ti-settings ms-auto"></i><i class="ti ti-x"></i></strong>
                                    <div data-depends="sidebar_tabs">Tickets　·　<?= $escape(__('Other areas', 'superpowers')) ?></div>
                                    <div data-filter-sample><i class="ti ti-search"></i> <?= $escape(__('Filter saved searches', 'superpowers')) ?></div>
                                    <div id="sp-group-preview"></div>
                                </div>
                                <small class="text-secondary" data-memory></small>
                            </section>
                        </div>
                        <fieldset data-depends="overview" id="sp-groups" class="sp-divider">
                            <legend class="visually-hidden"><?= $escape(__('Search filters', 'superpowers')) ?></legend>
                            <div id="sp-group-editor" data-searches="<?= $escape(json_encode((object) WorkspaceSettings::sharedSearches(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) ?>"></div>
                            <details open id="sp-advanced">
                                <summary><?= $escape(__('Search filters (JSON)', 'superpowers')) ?></summary>
                                <textarea id="sp-searches" class="form-control font-monospace mt-2" rows="3" name="searches" maxlength="12000" aria-label="<?= $escape(__('Search filters (JSON)', 'superpowers')) ?>" <?= $error ? 'aria-invalid="true" aria-describedby="sp-error-workspace"' : '' ?>><?= $escape($posted ? $value('searches') : json_encode($groups, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?></textarea>
                                <button type="button" class="btn btn-primary mt-2" data-save-json hidden><?= $escape(__('Save', 'superpowers')) ?></button>
                            </details>
                        </fieldset>
                    </section>
                    <fieldset class="sp-card">
                        <legend class="h3"><?= $escape(__('Mini dashboard', 'superpowers')) ?></legend>
                        <?php $pictureChoice('show_mini', $posted ? $value('show_mini') : ($dashboard === 'disabled' ? '0' : '1'), [
                            1 => [__('With mini dashboard', 'superpowers'), 'dashboard-on'],
                            0 => [__('Without mini dashboard', 'superpowers'), 'dashboard-off'],
                        ]); ?>
                        <input type="hidden" name="original_default" value="<?= $escape($dashboard) ?>">
                    </fieldset>
                <?php elseif ($tab === 'layout'):
                    $rows = $locale === 'de' ? 'Zeilen' : 'rows';
                    $layout = WorkspaceSettings::systemDefault('page_layout'); ?>
                    <fieldset class="sp-card">
                        <legend class="h3"><?= $escape(__('Main menu position', 'superpowers')) ?></legend>
                        <?php $pictureChoice('page_layout', $posted ? $value('page_layout') : $layout, [
                            'vertical' => [__('Left', 'superpowers'), 'layout-left'],
                            'horizontal' => [__('Top', 'superpowers'), 'layout-top'],
                        ]); ?>
                        <input type="hidden" name="original_default" value="<?= $escape($layout) ?>">
                    </fieldset>
                    <fieldset class="sp-card">
                        <legend class="h3"><?= $escape(__('Table spacing', 'superpowers')) ?></legend>
                        <?php $pictureChoice('compact', $posted ? $value('compact') : ($settings['appearance'] ? '1' : '0'), [
                            1 => [__('Compact', 'superpowers') . ' · 8 ' . $rows, 'density-compact'],
                            0 => [$standard . ' · 7 ' . $rows, 'density-standard'],
                        ]); ?>
                        <?php $audience->panel('compact', __('Compact tables', 'superpowers'), 'compact', true); ?>
                    </fieldset>
                    <fieldset class="sp-card sp-header-preview">
                        <legend class="h3"><?= $escape(__('Header & navigation', 'superpowers')) ?></legend>
                        <?php $mode = $posted ? $value('header_mode') : (WorkspaceSettings::get('compact_header') === '0' ? 'expanded' : 'compact');
                        $source = $posted ? $value('menu_source') : (WorkspaceSettings::effective('navigation') === '1' ? 'custom' : 'standard');
                        $pictureChoice('menu_source', $source, [
                            'custom' => ['Superpowers', $mode === 'expanded' ? 'header-standard' : 'header-compact'],
                            'standard' => [$standard, 'header-glpi'],
                        ]); ?>
                        <div id="sp-menu-editor" data-depends="menu_source">
                            <div class="d-flex align-items-center gap-3 flex-wrap my-3">
                                <h3 class="mb-0" id="sp-menu-title"><?= $escape(__('Customize menu bar', 'superpowers')) ?></h3>
                                <div class="sp-header-modes" role="radiogroup" aria-labelledby="sp-menu-title">
                                    <?php foreach (['compact' => __('Compact', 'superpowers'), 'expanded' => __('Expanded', 'superpowers')] as $key => $title): ?>
                                        <input class="btn-check" type="radio" name="header_mode" id="sp-mode-<?= $key ?>" value="<?= $key ?>" <?= $mode === $key ? 'checked' : '' ?>>
                                        <label for="sp-mode-<?= $key ?>">
                                            <i class="ti ti-<?= $key === 'compact' ? 'layout-navbar' : 'layout-rows' ?>" aria-hidden="true"></i>
                                            <?= $escape($title) ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="menu_items" disabled value="<?= $escape(implode(',', WorkspaceSettings::shortcuts())) ?>">
                            <div data-menu-canvas></div>
                        </div>
                        <?php $audience->panel('navigation', __('Header & navigation', 'superpowers'), 'menu_source', true); ?>
                    </fieldset>
                <?php elseif ($tab === 'branding'):
                    $brand = $snapshot['branding'];
                    $de = $locale === 'de';
                    $demoTickets = [
                        [1084, $de ? 'VPN-Zugang einrichten' : 'Set up VPN access', 'Mia Berger', 'new', '09:42'],
                        [1083, $de ? 'Drucker im Empfangsbereich offline' : 'Reception printer offline', 'Alex Roth', 'active', '09:28'],
                        [1082, $de ? 'Zugriff auf Projektordner' : 'Project folder access', 'Kim Weber', 'waiting', '09:15'],
                        [1081, $de ? 'Notebook für neuen Arbeitsplatz' : 'Laptop for new workstation', 'Sam Koch', 'active', '08:53'],
                        [1080, $de ? 'Kalender synchronisiert nicht' : 'Calendar not syncing', 'Robin Wolf', 'new', '08:36'],
                    ];
                    $demoStatus = $de ? ['new' => 'Neu', 'active' => 'In Bearbeitung', 'waiting' => 'Wartend']
                        : ['new' => 'New', 'active' => 'In progress', 'waiting' => 'Pending'];
                    $defaults = [
                        'light' => ['#2f3f64', '#f4f6fa', '#fec95c', '#fec95c', '#f5f7fb'],
                        'dark' => ['#162236', '#f4f6fa', '#fec95c', '#fec95c', '#111827'],
                    ];
                    $colorNames = [__('Menu', 'superpowers'), __('Text and icons', 'superpowers'), __('Buttons', 'superpowers'), __('Active items', 'superpowers'), __('Workspace background', 'superpowers')];
                    ?>
                    <div id="sp-brand-editor" data-standard="<?= $escape($GLOBALS['CFG_GLPI']['root_doc'] . '/pics/logos/logo-GLPI-100-white.png') ?>" data-logo="<?= $escape($brand['image'] ?? '') ?>">
                        <section class="sp-card">
                            <h3><?= $escape(__('Logo', 'superpowers')) ?></h3>
                            <div id="sp-logo-drop" class="d-flex align-items-center flex-wrap gap-2 mb-3">
                                <i class="ti ti-cloud-upload fs-1" aria-hidden="true"></i>
                                <div class="me-2">
                                    <strong><?= $de ? 'Logo hier ablegen' : 'Drop logo here' ?></strong>
                                    <small class="d-block text-secondary">PNG, JPG, WebP · max. 2 MB</small>
                                </div>
                                <button type="button" class="btn btn-outline-secondary" id="sp-choose"><i class="ti ti-folder me-2" aria-hidden="true"></i><?= $escape(__('Choose logo', 'superpowers')) ?></button>
                                <button type="button" class="btn btn-outline-secondary" id="sp-link-toggle" aria-expanded="false" aria-controls="sp-link-panel"><i class="ti ti-link me-2" aria-hidden="true"></i><?= $de ? 'Aus URL' : 'From URL' ?></button>
                                <input hidden type="file" id="sp-upload" accept="image/png,image/jpeg,image/webp">
                                <button type="button" class="btn btn-outline-secondary" id="sp-clear-logo"><?= $escape(__('Use GLPI logo', 'superpowers')) ?></button>
                                <div id="sp-link-panel" hidden>
                                    <input type="url" class="form-control" id="sp-logo-url" placeholder="https://…/logo.png" aria-label="<?= $de ? 'Bild-URL' : 'Image URL' ?>" autocomplete="off" spellcheck="false">
                                    <button type="button" class="btn btn-primary" id="sp-import-logo"><?= $de ? 'Logo übernehmen' : 'Import logo' ?></button>
                                </div>
                                <div id="sp-url-error" class="text-danger w-100" role="alert" hidden><?= $de ? 'Bild nicht abrufbar. Direkten HTTPS-Bildlink prüfen oder Datei hier ablegen.' : 'Cannot load image. Check the direct HTTPS image URL or drop the file here.' ?></div>
                                <input type="hidden" name="logo_action" value="keep">
                                <input type="hidden" name="logo_png">
                            </div>
                            <p id="sp-image-error" class="text-danger" role="alert" hidden><?= $escape(__('Choose a valid PNG, JPEG or WebP image up to 2 MB.', 'superpowers')) ?></p>
                            <div class="sp-pictures sp-shapes">
                                <?php foreach (Branding::SHAPES as $index => $shape): ?>
                                    <div class="sp-picture"><label>
                                        <input type="radio" name="shape" value="<?= $shape ?>" <?= ($brand['shape'] ?? 'rectangle') === $shape ? 'checked' : '' ?>>
                                        <span><?= $escape([__('Rectangular', 'superpowers'), __('Rounded', 'superpowers'), __('Circular', 'superpowers')][$index]) ?></span>
                                        <b class="sp-brand-mark" data-shape="<?= $shape ?>"></b>
                                    </label></div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                        <section class="sp-card">
                            <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
                                <h3 class="mb-0" id="sp-color-title"><?= $escape(__('Color scheme', 'superpowers')) ?></h3>
                                <?php $modes = ['light' => __('Light mode', 'superpowers'), 'dark' => __('Dark mode', 'superpowers')]; ?>
                                <div class="sp-header-modes sp-brand-switch" role="radiogroup" aria-labelledby="sp-color-title">
                                    <?php foreach ($modes as $mode => $title): ?>
                                        <button type="button" class="btn" data-switch="<?= $mode ?>" aria-controls="sp-palettes-<?= $mode ?>" aria-pressed="<?= $mode === 'light' ? 'true' : 'false' ?>">
                                            <i aria-hidden="true" class="ti ti-<?= $mode === 'light' ? 'sun' : 'moon' ?>"></i><?= $escape($title) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php foreach (Branding::palettes() as $mode => $themes):
                                $colors = $brand[$mode . '_colors'] ?? array_combine(Branding::COLORS, $defaults[$mode]); ?>
                                <fieldset class="sp-brand-mode" id="sp-palettes-<?= $mode ?>" data-mode="<?= $mode ?>" <?= $mode === 'dark' ? 'hidden' : '' ?>>
                                    <legend class="visually-hidden"><?= $escape($modes[$mode]) ?></legend>
                                    <div class="sp-pictures sp-palettes">
                                        <?php foreach (['default' => 'GLPI', 'custom' => __('Custom colors', 'superpowers')] + $themes as $key => $title): ?>
                                            <div class="sp-picture sp-palette"><label>
                                                <input type="radio" name="<?= $mode ?>" value="<?= $escape($key) ?>"
                                                    <?php if ($preset = Branding::preset($mode, $key)): ?>data-preset="<?= $escape(json_encode($preset, JSON_THROW_ON_ERROR)) ?>"<?php endif; ?>
                                                    <?= ($brand[$mode] ?? 'default') === $key ? 'checked' : '' ?>>
                                                <span><?= $escape($title) ?></span>
                                                <b class="sp-swatch" aria-hidden="true"><i>Aa</i><em>+</em></b>
                                            </label></div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="sp-paint" hidden>
                                        <?php foreach (Branding::COLORS as $index => $key): ?>
                                            <div>
                                                <label for="sp-<?= $mode ?>-<?= $key ?>"><?= $escape($colorNames[$index]) ?></label>
                                                <div class="input-group">
                                                    <input class="form-control form-control-color" type="color" name="<?= $mode ?>_colors[<?= $key ?>]" aria-label="<?= $escape($colorNames[$index]) ?>" value="<?= $escape($colors[$key]) ?>">
                                                    <input class="form-control" id="sp-<?= $mode ?>-<?= $key ?>" data-color="<?= $key ?>" required pattern="#[0-9a-fA-F]{6}" maxlength="7" value="<?= $escape($colors[$key]) ?>">
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="sp-brand-demo" role="img" aria-label="<?= $escape(__('Ticket overview', 'superpowers')) ?>">
                                        <div class="sp-demo-header">
                                            <b class="sp-brand-mark"></b>
                                            <i class="ti ti-menu"></i>
                                            <strong><i class="ti ti-ticket"></i> Tickets</strong>
                                            <span class="sp-demo-wide"><i class="ti ti-book"></i> <?= $de ? 'Wissensdatenbank' : 'Knowledge base' ?></span>
                                            <span class="sp-demo-wide"><i class="ti ti-layout-dashboard"></i> <?= $de ? 'Übersicht' : 'Dashboard' ?></span>
                                            <span class="sp-demo-action">+ <?= $escape(__('New ticket', 'superpowers')) ?></span>
                                            <i class="ti ti-bell sp-demo-wide"></i><span class="sp-demo-avatar sp-demo-wide">AM</span>
                                        </div>
                                        <div class="sp-demo-workspace">
                                            <div class="sp-demo-filters">
                                                <div><?= $de ? 'Suchfilter' : 'Search filters' ?><i class="ti ti-layout-sidebar"></i></div>
                                                <div><i class="ti ti-caret-down-filled"></i> Service Desk</div>
                                                <div class="sp-demo-current"><?= $de ? 'Offen' : 'Open' ?><span>24</span></div>
                                                <div><?= $de ? 'Meine Tickets' : 'My tickets' ?><span>8</span></div>
                                                <div><?= $demoStatus['waiting'] ?><span>3</span></div>
                                                <div><?= $de ? 'Abgeschlossen' : 'Closed' ?><span>56</span></div>
                                            </div>
                                            <div class="sp-demo-list">
                                                <div class="sp-demo-search">
                                                    <span class="sp-demo-wide"><i class="ti ti-layers-intersect"></i> <?= $de ? 'Alle Einheiten' : 'All entities' ?> ⌄</span>
                                                    <span><i class="ti ti-filter"></i> Filter</span>
                                                    <span class="sp-demo-wide"><i class="ti ti-list-details"></i> <?= $de ? 'Gruppieren' : 'Group by' ?> ⌄</span>
                                                    <span class="sp-demo-query"><?= $de ? 'Tickets durchsuchen …' : 'Search tickets …' ?></span>
                                                    <span class="sp-demo-action"><?= $de ? 'Suchen' : 'Search' ?></span>
                                                    <i class="ti ti-dots"></i>
                                                </div>
                                                <div class="sp-demo-row sp-demo-columns">
                                                    <span>#</span><span><?= $de ? 'Anliegen' : 'Title' ?></span><span>Status</span>
                                                    <span class="sp-demo-wide"><?= $de ? 'Geändert' : 'Updated' ?> ▾</span>
                                                    <span class="sp-demo-wide"><?= $de ? 'Zuständig' : 'Assigned to' ?></span>
                                                </div>
                                                <?php foreach ($demoTickets as [$number, $title, $name, $status, $time]): ?>
                                                    <div class="sp-demo-row sp-demo-ticket">
                                                        <span><?= $number ?></span>
                                                        <span><?= $escape($title) ?><small><?= $escape($name) ?> · Service Desk</small></span>
                                                        <span><i class="sp-demo-dot" data-status="<?= $status ?>"></i><?= $demoStatus[$status] ?></span>
                                                        <span class="sp-demo-wide"><?= $time ?></span>
                                                        <span class="sp-demo-wide"><?= $status === 'new' ? '–' : 'Alex Meyer' ?></span>
                                                    </div>
                                                <?php endforeach; ?>
                                                <div class="sp-demo-pages">1–5 / 24 <i class="ti ti-chevron-left"></i><span class="sp-demo-action">1</span> 2 3 … 5 <i class="ti ti-chevron-right"></i></div>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="alert alert-warning mt-2 mb-0" role="alert" hidden><?= $escape(__('Low contrast. Adjust the menu, text or accent color.', 'superpowers')) ?></p>
                                </fieldset>
                            <?php endforeach; ?>
                        </section>
                        <?= $csrf() ?>
                        <input type="hidden" name="complete" value="1">
                    </div>
                <?php elseif ($tab === 'start'):
                    $searches = WorkspaceSettings::sharedSearches();
                    $landing = Navigation::landingChoice();
                    $groups = Navigation::landingGroups($searches, $locale === 'de' ? 'Weitere Suchen' : 'Other searches');
                    $base = [0 => __('Ticket overview', 'superpowers')];
                    $selection = $base[$landing] ?? null;
                    foreach ($groups as $group) {
                        if (isset($group['options'][$landing])) {
                            $selection = $group['label'] . ' · ' . $group['options'][$landing];
                        }
                    }
                    if ($selection === null) {
                        $selection = $base[$landing] = __('Keep current selection', 'superpowers');
                    }
                    array_unshift($groups, ['label' => '', 'options' => $base]); ?>
                    <?php $destinations = [
                        __('Ticket overview', 'superpowers'), $standard,
                    ]; ?>
                    <fieldset class="sp-card">
                        <legend class="h3"><?= $escape(__('Logo destination', 'superpowers')) ?></legend>
                        <?php $pictureChoice('logo', $value('logo') === 'tickets' ? 'tickets' : 'default', [
                            'tickets' => [$destinations[0], 'workspace'], 'default' => [$destinations[1], 'home'],
                        ]);
                        $audience->panel('logo', __('Logo destination', 'superpowers'), 'logo', true); ?>
                    </fieldset>
                    <fieldset class="sp-card">
                        <legend class="h3"><?= $escape(__('Start page', 'superpowers')) ?></legend>
                        <?php $pictureChoice('landing', $value('landing') === '1' ? '1' : '0', [
                            '1' => [$destinations[0], 'workspace'], '0' => [$destinations[1], 'home'],
                        ]); ?>
                        <fieldset data-depends="landing" class="mt-3">
                            <details id="sp-landing" class="<?= WorkspaceSettings::get('sidebar_compact') === '1' ? 'sp-compact' : '' ?>">
                                <summary>
                                    <i class="ti ti-filter" aria-hidden="true"></i>
                                    <span><?= $escape(__('Start view', 'superpowers')) ?>:</span>
                                    <strong><?= $escape($selection) ?></strong>
                                    <i class="ti ti-chevron-down ms-auto" aria-hidden="true"></i>
                                </summary>
                                <div class="sp-filter-list">
                                    <?php foreach ($groups as $group): ?>
                                        <?php if ($group['label'] !== ''): ?>
                                            <details open>
                                                <summary><?= $escape($group['label']) ?></summary>
                                        <?php endif; ?>
                                        <?php foreach ($group['options'] as $id => $label): ?>
                                            <label>
                                                <input class="visually-hidden" type="radio" name="landing_id" value="<?= $escape((string) $id) ?>" <?= (string) $id === $landing ? 'checked' : '' ?>>
                                                <span><?= $escape($label) ?></span>
                                                <i class="ti ti-check ms-auto" aria-hidden="true"></i>
                                            </label>
                                        <?php endforeach; ?>
                                        <?php if ($group['label'] !== ''): ?></details><?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        </fieldset>
                        <?php $audience->panel('landing', __('Start page', 'superpowers'), 'landing', true); ?>
                    </fieldset>
                <?php elseif ($section === 'notifications'): ?>
                    <?php if ($conflicts): ?>
                        <p class="alert alert-warning"><?= $escape(__('Agent notifications blocked by GLPI email rules (IDs):', 'superpowers')) ?> <?= implode(', ', $conflicts) ?></p>
                    <?php endif; ?>
                    <details class="sp-card sp-profiles">
                        <summary><i class="ti ti-chevron-right" aria-hidden="true"></i>
                            <span class="me-auto fw-semibold"><?= $escape(__('Recipient profiles', 'superpowers')) ?></span>
                            <output class="sp-chip" data-profile-count><?= count($recipients) ?> / <?= count($profiles) ?></output>
                        </summary>
                        <p class="text-secondary"><?= $escape(__('Choose who may receive ticket links by email. This does not change access to other features.', 'superpowers')) ?></p>
                        <?php $selected = $posted ? (array) ($_POST['recipients'] ?? []) : $recipients; ?>
                        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-2">
                            <?php foreach ($profiles as $id => $name): ?>
                                <div class="col"><?php $check('recipients[]', $name, in_array((string) $id, $selected, true), (string) $id); ?></div>
                            <?php endforeach; ?>
                        </div>
                    </details>
                    <section class="sp-card">
                        <h3><?= $escape(__('When does GLPI send an email?', 'superpowers')) ?></h3>
                        <ul class="list-unstyled sp-scope my-3">
                            <?php foreach (['ticket' => __('New ticket', 'superpowers'), 'message-reply' => __('External reply', 'superpowers'), 'user-check' => __('Assignment to an agent', 'superpowers')] as $icon => $event): ?>
                                <li class="d-flex gap-2 align-items-center"><i class="ti ti-<?= $icon ?>" aria-hidden="true"></i><?= $escape($event) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="text-secondary mb-0"><?= $escape(__('Users can adjust these events per entity in their preferences.', 'superpowers')) ?></p>
                    </section>
                <?php elseif ($section === 'knowledge'): ?>
                    <fieldset class="sp-card">
                        <legend class="h3"><?= $escape(__('Article view', 'superpowers')) ?></legend>
                        <?php $pictureChoice('article_view', $value('article_view') === '0' ? '0' : '1', [
                            1 => ['Superpowers', 'kb-enhanced'],
                            0 => [$standard, 'kb-standard'],
                        ]); ?>
                        <p class="mt-2 mb-0"><?= $escape($descriptions[$section]) ?></p>
                        <?php $audience->panel('knowledge', $labels['knowledge'], 'article_view', true); ?>
                    </fieldset>
                <?php elseif ($section === 'mailer' && $saved['mailer']): ?>
                    <a class="btn btn-outline-secondary" href="config.form.php"><?= $escape(__('Outbound email', 'superpowers')) ?></a>
                <?php elseif ($section === 'mailer'): ?>
                    <section class="sp-card">
                        <p><?= $escape($descriptions[$section]) ?></p>
                        <a class="btn btn-outline-secondary text-wrap" href="config.php#sp-mailer"><?= $escape(__('Enable Ticketmailer on the module overview to configure outbound email.', 'superpowers')) ?></a>
                    </section>
                <?php endif; ?>
            </div>
            <?php if (($tabs && $tab !== 'branding') || in_array($section, ['notifications', 'knowledge'], true)): ?>
                <div data-fallback class="card-footer sticky-bottom bg-body d-flex align-items-center gap-3 flex-wrap">
                    <?= $csrf() ?>
                    <input type="hidden" name="complete" value="1">
                    <button class="btn btn-primary text-wrap order-last ms-auto" type="submit"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i><?= $escape(__('Save', 'superpowers')) ?></button>
                    <span role="status" data-unsaved <?= $posted ? '' : 'hidden' ?>><?= $escape(__('Unsaved changes', 'superpowers')) ?></span>
                </div>
            <?php endif; ?>
        </form>
        <?php $audience->forms($action, $revision); ?>
    <?php endif; ?>
</div>
<?php Html::footer();
