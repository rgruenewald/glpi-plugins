<?php
// Exercise the actual migration SELECT against an isolated in-memory database.
declare(strict_types=1);

use GlpiPlugin\Superpowers\Preferences;

require __DIR__ . '/../../plugins/superpowers/src/Preferences.php';

$DB = new class extends SQLite3 {
    private int $changed;
    public function __construct() { parent::__construct(':memory:'); $this->enableExceptions(true); }
    public function tableExists(string $table): bool { return (bool) $this->querySingle("SELECT 1 FROM sqlite_master WHERE name='$table'"); }
    public function doQuery(string $query): bool {
        $ok = $this->exec($query);
        $this->changed = $this->changes();
        return $ok;
    }
    public function affectedRows(): int { return $this->changed; }
    public function delete(string $table, array $where): bool {
        if ($where !== ['imported' => 1]) {
            throw new RuntimeException('Unsafe rollback scope');
        }
        return $this->doQuery("DELETE FROM $table WHERE imported = 1");
    }
};
$old = Preferences::LEGACY;
$new = Preferences::TABLE;
$cols = 'users_id INTEGER, entities_id INTEGER, notify_new INTEGER, notify_assigned INTEGER, notify_assignment INTEGER';
$DB->exec("CREATE TABLE $new ($cols, imported INTEGER DEFAULT 0, UNIQUE(users_id, entities_id))");
$DB->exec("CREATE TABLE $old ($cols)");
$DB->exec("INSERT INTO $old VALUES (1,0,1,1,1), (2,1,0,1,0), (2,2,1,0,1)");
$DB->exec("INSERT INTO $new VALUES (1,0,0,0,0,0)");
if (Preferences::importLegacy() !== 2 || Preferences::importLegacy() !== 0
    || $DB->querySingle("SELECT notify_new FROM $new WHERE users_id=1") !== 0
    || $DB->querySingle("SELECT notify_assigned FROM $new WHERE entities_id=1") !== 1) {
    throw new RuntimeException('Import is not idempotent or overwrote preferences');
}
$DB->exec("UPDATE $new SET notify_new=1, imported=0 WHERE entities_id=1");
if (Preferences::rollbackLegacy() !== 1 || Preferences::rollbackLegacy() !== 0
    || $DB->querySingle("SELECT COUNT(*) FROM $new") !== 2
    || $DB->querySingle("SELECT COUNT(*) FROM $old") !== 3 || Preferences::importLegacy() !== 1) {
    throw new RuntimeException('Rollback must preserve edits and the legacy source');
}
$DB->exec("UPDATE $new SET imported=2 WHERE entities_id=2");
if (Preferences::rollbackLegacy() !== 0 || Preferences::importLegacy() !== 0
    || $DB->querySingle("SELECT imported FROM $new WHERE entities_id=2") !== 2) {
    throw new RuntimeException('Explicit inheritance must survive rollback and reimport');
}
echo "Notification migration passed.\n";
