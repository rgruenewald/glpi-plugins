<?php
// Exercise the install hook against an existing table in the disposable stack.
use GlpiPlugin\Agentnotifications\Preferences;

if (PHP_SAPI !== 'cli' || getenv('TICKETMAILER_E2E') !== '1' || getenv('GLPI_SMTP_HOST') !== 'mailpit') {
    exit(1);
}
require '/var/www/html/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();
global $DB;
$user = new User();
if (!$user->getFromDBbyName('glpi')) {
    throw new RuntimeException('Missing synthetic administrator');
}
$id = (int) $user->getID();
$override = ['notify_new' => 0, 'notify_assigned' => 1, 'notify_assignment' => 0];
if ($argv[1] === 'seed') {
    if (Preferences::all($id) !== [] || !$DB->insert(Preferences::TABLE, ['users_id' => $id, 'entities_id' => 0] + $override)) {
        throw new RuntimeException('Cannot seed clean preferences table');
    }
} elseif ($argv[1] !== 'verify' || Preferences::all($id) !== [0 => $override]) {
    throw new RuntimeException('Reinstallation changed preferences');
} else {
    echo "Verified existing agent preferences after reinstall" . PHP_EOL;
}
