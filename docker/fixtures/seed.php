<?php

use Glpi\Kernel\Kernel;
use GlpiPlugin\Superpowers\Modules;

// Run through PHP stdin. Reserve stdout for the ticket catalog.
if (PHP_SAPI !== 'cli' || getenv('SUPERPOWERS_E2E') !== '1' || getenv('GLPI_SMTP_HOST') !== 'mailpit') {
    file_put_contents('php://stderr', "Expected the local Mailpit E2E stack.\n");
    exit(1);
}

require '/var/www/html/vendor/autoload.php';
(new Kernel())->boot();
global $DB;

if (countElementsInTable('glpi_tickets') || countElementsInTable('glpi_users', ['name' => 'demo01'])) {
    file_put_contents('php://stderr', "Expected an empty demo database.\n");
    exit(1);
}

$_SESSION['glpicronuserrunning'] = 'golden';

function insertRow(string $table, array $data): int
{
    global $DB;
    if (!$DB->insert('glpi_' . $table, $data)) {
        throw new RuntimeException("Could not insert into glpi_$table");
    }
    return (int) $DB->insertId();
}

function addItem(string $type, array $data): int
{
    $id = (new $type())->add($data);
    if (!$id) {
        throw new RuntimeException("Could not create $type");
    }
    return $id;
}

function seedUsers(array $entities, array $groups): array
{
    global $DB;
    $firstNames = ['Lea', 'Amir', 'Lina', 'Erik', 'Mia', 'Tom', 'Zoë'];
    $lastNames = ['Müller', 'Grün', 'Jensen', 'Kaya', 'Martin'];
    $profiles = [6, 1, 2, 5, 7, 8, 3];
    $users = [];
    for ($i = 0; $i < 35; $i++) {
        $name = sprintf('demo%02d', $i + 1);
        $profile = $profiles[$i % 7];
        $user = addItem(User::class, [
            'name' => $name,
            'firstname' => $firstNames[$i % 7],
            'realname' => $lastNames[intdiv($i, 7)],
            'is_active' => (int) ($i !== 34),
            'password' => 'Nordlicht!42',
            'password2' => 'Nordlicht!42',
            'language' => 'de_DE',
        ]);

        // Replace automatic profiles. The first seven users span all entities.
        $DB->delete('glpi_profiles_users', ['users_id' => $user]);
        $membership = ['users_id' => $user, 'profiles_id' => $profile];
        insertRow('profiles_users', $membership + [
            'entities_id' => $i < 7 ? 0 : $entities[$i % count($entities)],
            'is_recursive' => (int) ($i < 7),
        ]);
        if ($i === 8) {
            insertRow('profiles_users', $membership + ['entities_id' => $entities[2]]);
        }
        // demo13 deliberately lacks an email address.
        if ($i !== 12) {
            insertRow('useremails', ['users_id' => $user, 'email' => "$name@example.test", 'is_default' => 1]);
        }
        insertRow('groups_users', ['users_id' => $user, 'groups_id' => $groups[$i % count($groups)]]);
        $users[] = $user;
    }
    return $users;
}

function seedKnowledgeBase(array $topics, array $shared): void
{
    $templates = [
        'solutiontemplates' => 'Die Funktion wurde wiederhergestellt.',
        'tasktemplates' => 'Konfiguration prüfen und Rückmeldung dokumentieren.',
        'itilfollowuptemplates' => 'Wann trat die Störung zuletzt auf?',
    ];
    for ($i = 0; $i < 30; $i++) {
        $topic = $topics[$i % count($topics)];
        $article = insertRow('knowbaseitems', $shared + [
            'name' => $topic . ' – ' . ($i < 20 ? 'Erste Schritte' : 'Häufige Fragen'),
            'answer' => "<p>Prüfe zuerst die Verbindung für $topic. Starte die Anwendung erneut und notiere die Uhrzeit, falls der Fehler wieder auftritt.</p>",
            'users_id' => 2,
            'is_faq' => 1,
        ]);
        insertRow('entities_knowbaseitems', $shared + ['knowbaseitems_id' => $article]);
        if ($i < 15) {
            foreach ($templates as $table => $text) {
                insertRow($table, $shared + ['name' => "$topic – $text", 'content' => "<p>$topic: $text</p>"]);
            }
        }
    }
}

function ticketStatuses(): array
{
    $statuses = [];
    foreach ([1 => 20, 2 => 30, 3 => 15, 4 => 20, 5 => 25, 6 => 40] as $status => $count) {
        $statuses = array_merge($statuses, array_fill(0, $count, $status));
    }
    // Swap one-based ticket numbers to preserve the overall status distribution.
    foreach ([14 => 67, 15 => 87, 16 => 22, 17 => 23, 19 => 24] as $a => $b) {
        [$statuses[$a - 1], $statuses[$b - 1]] = [$statuses[$b - 1], $statuses[$a - 1]];
    }
    return $statuses;
}

function seedActors(int $number, int $id, int $status, array $users, array $groups): void
{
    $requester = ['tickets_id' => $id, 'type' => 1, 'use_notification' => 1];
    insertRow('tickets_users', $requester + [
        'users_id' => $number === 11 ? $users[12] : $users[1 + 7 * ($number % 4)],
    ]);
    if (in_array($number, [8, 18], true)) {
        insertRow('tickets_users', $requester + ['users_id' => 0, 'alternative_email' => 'extern@example.test']);
    }
    if (in_array($number, [8, 19, 20], true)) {
        insertRow('tickets_users', [
            'tickets_id' => $id,
            'users_id' => $users[8],
            'type' => 3,
            'use_notification' => (int) ($number !== 19),
        ]);
    }
    $assignment = ['tickets_id' => $id, 'type' => 2];
    if ($status !== 1) {
        insertRow('tickets_users', $assignment + ['users_id' => $users[0]]);
        insertRow('groups_tickets', $assignment + ['groups_id' => $groups[$number % count($groups)]]);
    }
    if ($number === 16) {
        insertRow('groups_tickets', $assignment + ['groups_id' => $groups[0]]);
    }
}

function seedTimeline(int $number, array $item, array $ticket, string $topic, int $time, array $users): void
{
    $done = $ticket['date_mod'];
    if ($ticket['status'] >= 5) {
        insertRow('itilsolutions', $item + [
            'users_id' => $users[0],
            'content' => "<p>Konfiguration für $topic korrigiert und gemeinsam getestet.</p>",
            'status' => 3,
            'date_creation' => $done,
            'date_mod' => $done,
        ]);
    }
    if (in_array($ticket['status'], [3, 4], true)) {
        insertRow('tickettasks', [
            'tickets_id' => $item['items_id'],
            'users_id' => 2,
            'users_id_tech' => $users[0],
            'date' => $ticket['date'],
            'content' => 'Vor Ort prüfen',
            'state' => 1,
            'begin' => $done,
            'end' => date('Y-m-d H:i:s', $time + 88200),
            'uuid' => sprintf('00000000-0000-4000-8000-%012d', $number),
        ]);
    }

    $messages = [
        'Wir prüfen die Konfiguration.', 'Der Fehler tritt auch im Büro auf.',
        'Ein Ersatzgerät ist reserviert.', 'Bitte den nächsten Termin bestätigen.',
    ];
    $count = match ($number) {
        2 => 10,
        5 => 4,
        7 => 45,
        default => $number % 4,
    };
    for ($j = 0; $j < $count; $j++) {
        $stamp = date('Y-m-d H:i:s', $time + 600 * ($j + 1));
        $message = $messages[$j % count($messages)];
        insertRow('itilfollowups', $item + [
            'date' => $stamp,
            'date_creation' => $stamp,
            'date_mod' => $stamp,
            'users_id' => $users[$j % 2],
            'content' => "<p>$topic · " . ($j + 1) . ": $message</p>",
            'is_private' => (int) ($j % 3 === 2 && $number !== 2),
        ]);
    }
}

function phoneImage(): string
{
    $image = imagecreatetruecolor(400, 100);
    imagefill($image, 0, 0, imagecolorallocate($image, 20, 83, 115));
    imagestring($image, 5, 18, 40, 'Nordlicht IT | Telefonie offline', imagecolorallocate($image, 255, 255, 255));
    ob_start();
    imagepng($image);
    return ob_get_clean();
}

function seedDocument(array $item, array $ticket, string $filename, string $bytes, bool $image): void
{
    global $DB;
    // Match GLPI's content-addressed document layout.
    $hash = sha1($bytes);
    $ext = $image ? 'png' : 'txt';
    $relative = strtoupper($ext) . '/' . substr($hash, 0, 2) . '/' . substr($hash, 2) . '.' . $ext;
    $path = GLPI_DOC_DIR . '/' . $relative;
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0750, true);
    }
    if ($bytes === '' || file_put_contents($path, $bytes) !== strlen($bytes)) {
        throw new RuntimeException("Could not write $filename");
    }
    $doc = insertRow('documents', [
        'entities_id' => $ticket['entities_id'],
        'name' => $filename,
        'filename' => $filename,
        'filepath' => $relative,
        'filesize' => strlen($bytes),
        'sha1sum' => $hash,
        'mime' => $image ? 'image/png' : 'text/plain',
        'users_id' => 2,
    ]);
    insertRow('documents_items', $item + ['documents_id' => $doc]);
    if ($image) {
        $id = $item['items_id'];
        $html = sprintf('<img src="/front/document.send.php?docid=%d&amp;tickets_id=%d" alt="Telefonie">', $doc, $id);
        $DB->update('glpi_tickets', ['content' => $ticket['content'] . $html], ['id' => $id]);
    }
}

$DB->beginTransaction();
try {
    Config::setConfigurationValues('core', [
        'admin_email' => 'team@example.test',
        'admin_email_name' => 'Nordlicht IT',
        'replyto_email' => 'service@example.test',
        'language' => 'de_DE',
    ]);
    // Opt into every module only in this disposable demo database.
    Config::setConfigurationValues('plugin:superpowers', [
        'modules' => json_encode(array_fill_keys(Modules::KEYS, true), JSON_THROW_ON_ERROR),
    ]);

    $entities = [0];
    foreach (['Hamburg', 'Bremen', 'Kiel', 'Lübeck'] as $name) {
        $entities[] = addItem(Entity::class, ['entities_id' => 0, 'name' => 'Nordlicht ' . $name]);
    }
    $shared = ['entities_id' => 0, 'is_recursive' => 1];
    $groups = [];
    $teams = [
        'Service Desk', 'Netzwerk', 'Infrastruktur', 'Anwendungen', 'Aussendienst',
        'Vertrieb', 'Lager', 'Personal', 'Buchhaltung', 'Einkauf',
    ];
    foreach ($teams as $name) {
        $groups[] = addItem(Group::class, $shared + ['name' => $name, 'is_assign' => 1, 'is_requester' => 1]);
    }
    $locations = [];
    foreach (['Empfang', 'Konferenzraum', 'Technikraum', 'Labor', 'Lagerhalle', 'Büro Nord', 'Büro Süd', 'Homeoffice'] as $name) {
        $locations[] = addItem(Location::class, $shared + ['name' => $name]);
    }
    $topics = [
        'Drucker', 'VPN', 'WLAN', 'Telefonie', 'Outlook', 'Kalender', 'Dokumentenablage', 'Notebook',
        'Monitor', 'Headset', 'Videokonferenz', 'ERP', 'Zeiterfassung', 'Bestellung', 'Zutritt',
        'Netzlaufwerk', 'Arbeitsplatz', 'Scanner', 'Mobiltelefon', 'Intranet',
    ];
    $categories = [];
    foreach ($topics as $topic) {
        $categories[] = addItem(ITILCategory::class, $shared + ['name' => $topic, 'is_incident' => 1, 'is_request' => 1]);
    }
    for ($i = 1; $i <= 10; $i++) {
        insertRow('suppliers', $shared + ['name' => "Musterpartner $i", 'email' => "partner$i@example.test"]);
    }
    for ($i = 1; $i <= 50; $i++) {
        insertRow('computers', [
            'name' => sprintf('NL-PC-%03d', $i),
            'entities_id' => $entities[$i % count($entities)],
            'locations_id' => $locations[$i % count($locations)],
            'serial' => 'DEMO-' . $i,
        ]);
    }
    $users = seedUsers($entities, $groups);
    seedKnowledgeBase($topics, $shared);

    $actions = [
        'Einrichtung', 'Fehlerbehebung', 'Freigabe', 'Austausch', 'Verbindung prüfen',
        'Ersteinrichtung', 'Rückfrage', 'Störung',
    ];
    $special = [
        'Standardticket', 'Mailverlauf', 'Mehrere Anhänge', 'Eingebettetes Bild',
        'Öffentliche und private Notizen', 'Eingeschränkter Zugriff', 'Langer Verlauf', 'Mehrere Empfänger',
        'Andere Entität', 'Vorführung', 'Fehlende E-Mail-Adresse', 'Zürich – São Paulo – 東京',
        'HTML und Tabellen', 'Wartet mit Aufgabe', 'Lösung eingetragen', 'Zwei Teams', 'Überfällig',
        'Externer Kontakt', 'Benachrichtigungsoptionen', 'Mehrere Entitäten',
    ];
    $catalog = [];
    $documents = 0;
    foreach (ticketStatuses() as $index => $status) {
        $i = $index + 1;
        $n = $index % count($topics);
        $topic = $topics[$n];
        $entity = $entities[$i % count($entities)];
        if ($i <= 20) {
            $entity = in_array($i, [6, 9, 20], true) ? $entities[3] : 0;
        }
        $tag = sprintf('DEMO-%03d', $i);
        $title = $special[$index] ?? sprintf('%s / Arbeitsplatz %03d', $actions[intdiv($index, 20)], $i);
        $body = "<p>Guten Tag,</p><p>seit dem Umzug funktioniert der Bereich <strong>$topic</strong> nicht wie erwartet. Könnt ihr das bitte prüfen?</p><p>Vielen Dank!</p>";
        if ($i === 13) {
            $body .= str_repeat('<table><tr><th>Standort</th><th>Status</th></tr><tr><td>Kiel</td><td>Offen</td></tr></table>', 12);
        }
        $time = time() - 86400 * (4 + $i % 40);
        $date = date('Y-m-d H:i:s', $time);
        $done = date('Y-m-d H:i:s', $time + 86400);
        $ticket = [
            'name' => "[$tag] $topic: $title",
            'content' => $body,
            'entities_id' => $entity,
            'status' => $status,
            'date' => $date,
            'date_mod' => $done,
            'date_creation' => $date,
            'itilcategories_id' => $categories[$n],
            'locations_id' => $locations[$i % count($locations)],
            'type' => 1 + $i % 2,
            'users_id_recipient' => 2,
            'users_id_lastupdater' => 2,
            'priority' => 1 + $i % 5,
            'urgency' => 1 + $i % 5,
            'impact' => 1 + $i % 5,
        ];
        if ($status >= 5) {
            $ticket['solvedate'] = $done;
        }
        if ($status === 6) {
            $ticket['closedate'] = $done;
        }
        if ($i === 17) {
            $ticket['time_to_resolve'] = $done;
        }
        $id = insertRow('tickets', $ticket);
        $catalog[$tag] = ['id' => $id, 'name' => $ticket['name'], 'entity' => $entity];
        $item = ['itemtype' => 'Ticket', 'items_id' => $id];
        seedActors($i, $id, $status, $users, $groups);
        seedTimeline($i, $item, $ticket, $topic, $time, $users);

        // Fifty documents in total, including three on DEMO-003 and an inline PNG on DEMO-004.
        for ($k = 0; $k < ($i === 3 ? 3 : 1) && $documents < 50; $k++) {
            $image = $i === 4;
            $filename = "$tag-$k." . ($image ? 'png' : 'txt');
            $bytes = $image ? phoneImage() : "$tag: $title / $topic / Prüfprotokoll $k";
            seedDocument($item, $ticket, $filename, $bytes, $image);
            $documents++;
        }
    }
    $json = json_encode($catalog, JSON_THROW_ON_ERROR);
    $DB->commit();
    echo $json;
} catch (Throwable $ex) {
    $DB->rollBack();
    file_put_contents('php://stderr', $ex->getMessage() . ' line ' . $ex->getLine() . "\n");
    exit(1);
}
