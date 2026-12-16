<?php
// This fixture runs only in the isolated release project, before activation.
if (PHP_SAPI !== 'cli' || getenv('SUPERPOWERS_E2E') !== '1' || getenv('GLPI_SMTP_HOST') !== 'mailpit') {
    exit(1);
}
require '/var/www/html/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();
global $DB;
$path = GLPI_PLUGIN_DOC_DIR . '/ticketmailer/42';
if ($argv[1] === 'seed') {
    foreach (['configs', 'reply_policies', 'logs'] as $suffix) {
        $DB->doQuery("CREATE TABLE glpi_plugin_ticketmailer_$suffix LIKE glpi_plugin_superpowers_$suffix");
    }
    mkdir($path, 0700, true);
    file_put_contents($path . '/probe', 'sample');
    Config::setConfigurationValues('plugin:ticketmailer', ['creation_42_0' => 'standard']);
    $DB->insert('glpi_plugin_ticketmailer_logs', [
        'id' => 77, 'tickets_id' => 42, 'users_id' => 2, 'sent_at' => '2025-01-02 12:00:00',
        'subject' => 'Legacy audit', 'recipients_to' => '[]', 'status' => 'sent',
        'attachments' => json_encode([['stored' => 'probe', 'name' => 'example.txt']]),
    ]);
} else {
    foreach (['ticketmailer', 'superpowers'] as $key) {
        $row = $DB->request(['FROM' => "glpi_plugin_{$key}_logs", 'WHERE' => ['id' => 77]])->current();
        if (!$row || $row['subject'] !== 'Legacy audit' || $row['status'] !== 'sent'
            || file_get_contents(GLPI_PLUGIN_DOC_DIR . "/$key/42/probe") !== 'sample'
            || Config::getConfigurationValues("plugin:$key")['creation_42_0'] !== 'standard') {
            throw new RuntimeException("Lost $key history");
        }
    }
    echo "Verified original and migrated audit, settings and file\n";
}
