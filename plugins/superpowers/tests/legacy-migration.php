<?php

/** Standalone, synthetic database and private file tree. */
declare(strict_types=1);

use GlpiPlugin\Superpowers\LegacyMigration;

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/src/LegacyMigration.php';

final class Config
{
    public static array $data = [];

    public static function getConfigurationValues(string $context): array
    {
        return self::$data[$context] ?? [];
    }

    public static function setConfigurationValues(string $context, array $values): void
    {
        self::$data[$context] = $values + self::getConfigurationValues($context);
    }
}

final class MigrationDatabase
{
    private array $snapshot;
    public bool $fail = false;

    public function __construct(public array $tables) {}

    public function tableExists(string $table): bool
    {
        return isset($this->tables[$table]);
    }

    public function listFields(string $table): array
    {
        return $this->tables[str_replace('superpowers', 'ticketmailer', $table)][0];
    }

    public function request(array $query): array
    {
        $key = explode(' ', $query['ORDER'][0])[0];
        $after = $query['WHERE'][$key][1] ?? -1;
        return array_slice(array_filter($this->tables[$query['FROM']], static fn($row) => $row[$key] > $after), 0, $query['LIMIT']);
    }

    public function insert(string $table, array $row): void
    {
        if ($this->fail && str_ends_with($table, '_logs')) {
            throw new RuntimeException('Injected insert failure');
        }
        if (str_ends_with($table, '_preferences')) {
            $row['id'] = count($this->tables[$table]) + 1;
        }
        $this->tables[$table][] = $row;
    }

    public function beginTransaction(): void { $this->snapshot = [$this->tables, Config::$data]; }
    public function rollBack(): void { [$this->tables, Config::$data] = $this->snapshot; }
    public function commit(): void { $this->snapshot = []; }
}

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function blocked(string $reason): void
{
    global $DB;
    $before = [$DB->tables, Config::$data];
    try {
        LegacyMigration::run(true);
    } catch (RuntimeException $error) {
        check(str_contains($error->getMessage(), $reason), $error->getMessage());
        check($before === [$DB->tables, Config::$data], 'Unexpected database change');
        return;
    }
    throw new RuntimeException('Not blocked: ' . $reason);
}

define('GLPI_PLUGIN_DOC_DIR', sys_get_temp_dir() . '/superpowers-' . bin2hex(random_bytes(12)));
$root = GLPI_PLUGIN_DOC_DIR;
mkdir($root . '/ticketmailer/8', 0700, true);
try {
    $file = $root . '/ticketmailer/8/data';
    file_put_contents($file, 'sample');
    $tm = 'glpi_plugin_ticketmailer_';
    $sp = 'glpi_plugin_superpowers_';
    $standalone = 'glpi_plugin_agentnotifications_preferences';
    $preference = ['id' => 1, 'users_id' => 7, 'entities_id' => 0, 'notify_new' => 0, 'notify_assigned' => 1, 'notify_assignment' => 0];
    $DB = new MigrationDatabase([
        $tm . 'configs' => [['entities_id' => 0, 'signature_html' => '<i>test</i>']],
        $tm . 'logs' => array_map(static fn($id) => ['id' => $id, 'tickets_id' => 8, 'status' => 'sent',
            'attachments' => json_encode([['path' => $file]])], range(1, 105)),
        $tm . 'reply_policies' => [['id' => 99, 'profiles_id' => null, 'mode' => 'promoted']],
        $sp . 'logs' => [], $sp . 'configs' => [], $sp . 'reply_policies' => [],
        $sp . 'notification_preferences' => [], $standalone => [$preference],
        $sp . 'preferences' => [
            $preference + ['imported' => 1],
            ['id' => 2, 'entities_id' => 3, 'imported' => 2] + $preference,
            ['id' => 3, 'entities_id' => 4, 'imported' => 0] + $preference,
        ],
    ]);
    $context = 'plugin:superpowers';
    Config::$data = [
        $context => ['settings' => '{"navigation":"1","landing":"1","details":"1","agent_profiles":"7"}'],
        'plugin:ticketmailer' => ['creation_0_0' => 'exclusive'],
        'plugin:ticketworkspace' => ['settings' => '{"overview":"1","searches":"{}"}'],
        'plugin:knowledgebase' => ['settings' => '{"knowledge":"1"}'],
        'plugin:agentnotifications' => ['settings' => '{"notifications":"1","agent_profiles":"7"}'],
    ];
    $snapshot = [$DB->tables, Config::$data];
    check(LegacyMigration::run(false)['logs'] === 105, 'Paged preview');
    check($snapshot === [$DB->tables, Config::$data] && !file_exists($root . '/superpowers'), 'Preview wrote data');
    unset($DB->tables[$standalone]);
    blocked("Missing $standalone");
    $DB->tables = $snapshot[0];
    unset($DB->tables[$sp . 'preferences']);
    blocked('Missing glpi_plugin_superpowers_preferences');
    $DB->tables = $snapshot[0];
    $DB->tables[$standalone][0]['entities_id'] = 3;
    blocked('Conflicting notification preferences');
    $DB->tables[$standalone][0] = $preference;
    Config::$data['plugin:ticketworkspace']['settings'] = '{"navigation":"0"}';
    blocked('Conflicting legacy workspace.navigation');
    Config::$data = $snapshot[1];
    symlink($file, $root . '/ticketmailer/link');
    blocked('symbolic');
    unlink($root . '/ticketmailer/link');
    $DB->fail = true;
    blocked('Injected insert failure');
    $DB->fail = false;
    LegacyMigration::run(true);
    check(array_sum(LegacyMigration::run(true)) === 0, 'Non-idempotent copy');
    $dest = Config::$data[$context];
    $workspace = json_decode($dest['workspace'], true);
    check($workspace['navigation'] === '1' && $workspace['landing'] === '1' && $workspace['logo'] === 'tickets'
        && $workspace['searches'] === '{}' && $workspace['agent_profiles'] === '7', 'Workspace mapping');
    check($dest['creation_0_0'] === 'exclusive' && json_decode($dest['notifications'])->agent_profiles === '7'
        && json_decode($dest['knowledge'])->knowledge === '1', 'Plugin settings');
    check(array_values(json_decode($dest['modules'], true)) === array_fill(0, 6, false), 'Modules enabled');
    check(array_column($DB->tables[$sp . 'notification_preferences'], 'entities_id') === [0, 4], 'Inheritance or duplicate');
    check($DB->tables[$sp . 'configs'] === $DB->tables[$tm . 'configs']
        && $DB->tables[$sp . 'reply_policies'] === $DB->tables[$tm . 'reply_policies'], 'Mailer configuration');
    check($DB->tables[$sp . 'logs'][104]['attachments'] === '[{"stored":"data"}]', 'Absolute path');
    check($DB->tables[$tm . 'logs'] === $snapshot[0][$tm . 'logs'] && file_get_contents($file) === 'sample', 'Source modified');
    $copy = $root . '/superpowers/8/data';
    check(file_get_contents($copy) === 'sample', 'File copy');
    file_put_contents($copy, 'different');
    blocked('Conflicting file');
    file_put_contents($copy, 'sample');
    $DB->tables[$sp . 'logs'][0]['status'] = 'failed';
    blocked('Conflict in');
    Config::$data[$context]['creation_0_0'] = 'standard';
    blocked('Conflicting target configuration');
    echo "Legacy migration OK\n";
} finally {
    $files = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($files, RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
