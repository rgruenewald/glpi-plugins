<?php
// Fresh GLPI process after each lifecycle transition in a disposable stack.
require '/var/www/html/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();
global $DB;

$tables = [
    'ticketmailer' => ['logs', 'configs', 'reply_policies'],
    'agentnotifications' => ['preferences'],
    'ticketworkspace' => [],
    'knowledgebase' => [],
];
if ($argc < 2) {
    throw new InvalidArgumentException('Lifecycle expectations required');
}
foreach (array_slice($argv, 1) as $expectation) {
    [$name, $state] = explode(':', $expectation);
    $expected = match ($state) {
        'active' => Plugin::ACTIVATED,
        'disabled' => Plugin::NOTACTIVATED,
        'uninstalled' => Plugin::NOTINSTALLED,
    };
    $plugin = new Plugin();
    if (!$plugin->getFromDBByCrit(['directory' => $name])
        || (int) $plugin->fields['state'] !== $expected
        || Plugin::isPluginActive($name) !== ($state === 'active')) {
        throw new RuntimeException("Expected $expectation");
    }
    foreach ($tables[$name] as $suffix) {
        $table = "glpi_plugin_{$name}_$suffix";
        if ($DB->tableExists($table) !== ($state !== 'uninstalled')) {
            throw new RuntimeException("Unexpected table state for $table ($expectation)");
        }
    }
    if ($state === 'uninstalled' && Config::getConfigurationValues("plugin:$name")) {
        throw new RuntimeException("Plugin configuration remains: $name");
    }
    echo "Verified $expectation and schema\n";
}
