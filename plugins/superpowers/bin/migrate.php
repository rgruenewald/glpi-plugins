<?php

declare(strict_types=1);

use GlpiPlugin\Superpowers\LegacyMigration;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
$args = array_slice($argv ?? [], 1);
if ($args !== ['check'] && $args !== ['import', '--offline']) {
    fwrite(STDERR, "Usage: php bin/migrate.php check | import --offline" . PHP_EOL);
    exit(2);
}

try {
    require dirname(__DIR__, 3) . '/vendor/autoload.php';
    (new Glpi\Kernel\Kernel())->boot();
    require_once dirname(__DIR__) . '/src/LegacyMigration.php';
    $plugin = new Plugin();
    if (!$plugin->getFromDBbyDir('superpowers') || (int) $plugin->fields['state'] !== Plugin::NOTACTIVATED) {
        throw new RuntimeException('Install Superpowers and leave it inactive before migrating.');
    }
    foreach (['ticketmailer', 'ticketworkspace', 'ticketboard', 'agentnotifications', 'knowledgebase'] as $name) {
        if (Plugin::isPluginActive($name)) {
            throw new RuntimeException("Deactivate $name before migrating.");
        }
    }
    $counts = LegacyMigration::run($args[0] === 'import');
    echo $args[0] . ' OK; missing before operation: ' . json_encode($counts, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration stopped: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
