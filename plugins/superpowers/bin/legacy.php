<?php
/** Offline cutover only. No uninstall, no queue processing and no rule edits here. */
declare(strict_types=1);

use GlpiPlugin\Agentnotifications\NotificationSetup;
use GlpiPlugin\Superpowers\Preferences;
use GlpiPlugin\Superpowers\Settings;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
[$script, $name, $action, $confirmation] = array_pad($argv, 4, '');
if (!in_array($name, ['ticketboard', 'agentnotifications'], true)
    || !in_array($action, ['check', 'switch', 'rollback'], true)
    || ($action !== 'check' && $confirmation !== '--offline')) {
    fwrite(STDERR, "Usage: php bin/legacy.php ticketboard|agentnotifications check|switch|rollback [--offline]\n");
    exit(2);
}
require dirname(__DIR__, 3) . '/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();
$_SESSION['glpicronuserrunning'] = 'superpowers-migration';

function stateOf(string $name): bool
{
    $plugin = new Plugin();
    if (!$plugin->getFromDBbyDir($name)
        || !in_array((int) $plugin->fields['state'], [Plugin::ACTIVATED, Plugin::NOTACTIVATED], true)) {
        throw new RuntimeException("Install or update $name first");
    }
    return (int) $plugin->fields['state'] === Plugin::ACTIVATED;
}

// The old lifecycle hooks toggle all matching names. Refuse ambiguous, renamed,
// missing or partially disabled rules before GLPI invokes either hook.
function checkLegacyRules(bool $active): void
{
    global $DB;
    if (!$DB->tableExists(Preferences::LEGACY)) {
        throw new RuntimeException('Missing legacy preferences');
    }
    $setup = new ReflectionClass(NotificationSetup::class);
    foreach (['NEW_NAME' => 'new', 'FOLLOWUP_NAME' => 'add_followup', 'ASSIGN_NAME' => 'assign_user'] as $key => $event) {
        $label = $setup->getConstant($key);
        if (!$label) {
            throw new RuntimeException('Unknown legacy version');
        }
        $where = ['itemtype' => Ticket::class, 'name' => $label];
        $rules = (new Notification())->find($where);
        $templates = (new NotificationTemplate())->find($where);
        $rule = reset($rules);
        if (count($rules) !== 1 || count($templates) !== 1 || $rule['event'] !== $event
            || (bool) $rule['is_active'] !== $active
            || !countElementsInTable('glpi_notifications_notificationtemplates', [
                'notifications_id' => $rule['id'], 'notificationtemplates_id' => reset($templates)['id'],
            ])) {
            throw new RuntimeException("Check legacy rule and template for $event");
        }
    }
}

if (!stateOf('superpowers')) {
    throw new RuntimeException('Activate Superpowers with the relevant modules configured first');
}
$active = stateOf($name);
Plugin::load($name, true);
if ($name === 'agentnotifications') {
    checkLegacyRules($active);
}
printf("%s: %s\n", $name, $active ? 'active' : 'inactive');
if ($action === 'check') {
    exit(0);
}
$restore = $action === 'rollback';
if (!$restore && !array_filter(array_keys(Settings::LEGACY), static fn($key) =>
    Settings::LEGACY[$key] === $name && Settings::get($key) === '1')) {
    throw new RuntimeException('Configure the replacement modules before switching');
}
if ($active === $restore) {
    if ($restore && $name === 'agentnotifications') {
        Preferences::rollbackLegacy();
    }
    exit("Already in requested state.\n");
}
if (!$restore && $name === 'agentnotifications') {
    printf("Preferences imported: %d\n", Preferences::importLegacy());
}
$plugin = new Plugin();
if (!$plugin->getFromDBbyDir($name)
    || !($restore ? $plugin->activate($plugin->getID()) : $plugin->unactivate($plugin->getID()))
    || stateOf($name) !== $restore) {
    throw new RuntimeException('Legacy transition incomplete; stay offline');
}
if ($name === 'agentnotifications') {
    checkLegacyRules($restore);
    if ($restore) {
        printf("Unchanged imported rows removed: %d\n", Preferences::rollbackLegacy());
    }
}
echo "Transition checked. Verify in a new process before resuming traffic.\n";
