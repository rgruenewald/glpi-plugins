<?php
/** Optional original-plugin lifecycle test, disposable MariaDB only. */
use GlpiPlugin\Superpowers\Preferences;
use GlpiPlugin\Superpowers\Settings;

if (PHP_SAPI !== 'cli' || getenv('TICKETMAILER_E2E') !== '1' || getenv('GLPI_SMTP_HOST') !== 'mailpit') {
    exit(1);
}
require '/var/www/html/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();
global $DB;
$_SESSION['glpicronuserrunning'] = 'superpowers-test';
if ($argv[1] === 'prepare') {
    $DB->insert('glpi_profiles', ['name' => 'Agent', 'interface' => 'central']);
    exit;
}
$user = new User();
$user->getFromDBbyName('tech');
$id = (int) $user->getID();
$child = (int) array_key_first((new Entity())->find(['name' => 'Sample team']));
if (!$child || !$id || !isset(Preferences::entities($id)[$child])) {
    throw new RuntimeException('Missing technician grant');
}
$key = ['users_id' => $id, 'entities_id' => $child];
switch ($argv[1]) {
    case 'seed':
        if (Settings::enabled('notifications') || count(Settings::mailConflicts()) !== 3) {
            throw new RuntimeException('Unexpected coexistence');
        }
        $DB->insert(Preferences::LEGACY, $key + ['notify_new' => 0]);
        break;
    case 'scope':
    case 'response':
    case 'attachments':
    case 'restore':
        $DB->update('glpi_notifications', [
            'is_recursive' => (int) ($argv[1] !== 'scope'),
            'allow_response' => (int) ($argv[1] !== 'response'),
            'attach_documents' => $argv[1] === 'attachments' ? 0 : -2,
        ],
            ['id' => array_values(Settings::mailConflicts())]);
        break;
    case 'inherit':
        if ((Preferences::all($id)[$child]['notify_new'] ?? null) !== 0) {
            throw new RuntimeException('Missing legacy value');
        }
        Preferences::save($id, [$child => ['complete' => '1', 'inherit' => '1']]);
        // fall through
    case 'verify':
        $rows = Preferences::all($id);
        if (!Settings::enabled('notifications') || isset($rows[$child])
            || Preferences::effective($rows, $child)['notify_new'] !== 1
            || !countElementsInTable(Preferences::LEGACY, $key + ['notify_new' => 0])) {
            throw new RuntimeException('Lost inheritance or changed legacy source');
        }
        break;
    default:
        exit(1);
}
