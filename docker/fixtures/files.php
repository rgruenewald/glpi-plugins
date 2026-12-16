<?php

// Hash the document contents in ID order, independent of the database row order.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

require '/var/www/html/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();
global $DB;

$root = realpath(GLPI_DOC_DIR);
$files = [];
foreach ($DB->request(['FROM' => 'glpi_documents', 'WHERE' => ['is_deleted' => 0]]) as $doc) {
    if (empty($doc['filepath'])) {
        continue;
    }

    $file = realpath(GLPI_DOC_DIR . '/' . $doc['filepath']);
    if ($root === false || $file === false || !str_starts_with($file, $root . '/') || !is_readable($file)) {
        exit(2);
    }
    $hash = hash_file('sha256', $file);
    if ($hash === false) {
        exit(2);
    }
    $files[$doc['id']] = $hash;
}

ksort($files);
echo hash('sha256', json_encode($files, JSON_THROW_ON_ERROR));
