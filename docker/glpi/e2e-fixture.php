<?php
// Synthetic local fixtures. Never expose this entry point through HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require '/var/www/html/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();
if (getenv('SUPERPOWERS_E2E') !== '1' || getenv('GLPI_SMTP_HOST') !== 'mailpit') {
    throw new RuntimeException('E2E fixtures require the local Mailpit stack');
}
global $DB;
// Use GLPI's cron context for trusted CLI fixture creation, not an anonymous web session.
$_SESSION['glpicronuserrunning'] = 'e2e-fixtures';
Config::setConfigurationValues('core', [
    'admin_email' => 'glpi@example.test',
    'admin_email_name' => 'GLPI E2E',
    'replyto_email' => 'glpi@example.test',
]);
function addTicket(int $entity = 0): int {
    $id = (new Ticket())->add([
        'name' => 'Ticketmailer E2E ' . date('c'),
        'content' => 'Synthetic end-to-end test ticket.',
        'entities_id' => $entity,
        'status' => Ticket::INCOMING,
        '_users_id_requester' => 2,
        '_disablenotif' => true,
    ]);
    if (!$id) {
        throw new RuntimeException('Could not create E2E ticket');
    }
    return (int) $id;
}
function addDocument(int $item, string $type, string $marker): int {
    global $DB;
    $relative = '_tmp/e2e-' . bin2hex(random_bytes(12)) . '.txt';
    file_put_contents(GLPI_DOC_DIR . '/' . $relative, $marker);
    $DB->insert('glpi_documents', [
        'name' => $marker, 'filename' => $marker . '.txt', 'filepath' => $relative,
        'mime' => 'text/plain', 'entities_id' => 0,
    ]);
    $id = (int) $DB->insertId();
    $DB->insert('glpi_documents_items', ['documents_id' => $id, 'itemtype' => $type, 'items_id' => $item]);
    return $id;
}
if (($argv[1] ?? '') === 'policy') {
    echo json_encode([
        'stored' => PluginSuperpowersReplyPolicy::resolveStored((int) $argv[2], (int) $argv[3]),
        'effective' => PluginSuperpowersReplyPolicy::effectivePolicy((int) $argv[2], (int) $argv[3]),
    ], JSON_THROW_ON_ERROR) . PHP_EOL;
    exit;
}
$ticket = addTicket();
$result = ['ticket' => $ticket];
$scenario = $argv[1] ?? 'basic';
if ($scenario === 'recipients') {
    $suffix = bin2hex(random_bytes(5));
    $result['recipients'] = [];
    foreach (['named', 'login', 'unrelated'] as $kind) {
        $login = 'e2e-recipient-' . $kind . '-' . $suffix;
        $email = $login . '@example.test';
        $user = (new User())->add([
            'name' => $login,
            'firstname' => $kind === 'named' ? 'Ada' : '',
            'realname' => $kind === 'named' ? 'Lovelace' : '',
            'is_active' => 1,
        ]);
        if (!$user) {
            throw new RuntimeException('Could not create recipient fixture');
        }
        $entity = $kind === 'unrelated'
            ? (new Entity())->add(['name' => 'E2E unrelated ' . $suffix, 'entities_id' => 0])
            : 0;
        if ($entity === false) {
            throw new RuntimeException('Could not create unrelated entity');
        }
        $DB->delete('glpi_profiles_users', ['users_id' => $user]);
        (new Profile_User())->add(['users_id' => $user, 'profiles_id' => 4, 'entities_id' => $entity, 'is_recursive' => 1]);
        $DB->insert('glpi_useremails', ['users_id' => $user, 'email' => $email, 'is_default' => 1]);
        $recipient = ['query' => $login, 'label' => $kind === 'named' ? 'Ada Lovelace' : $login, 'email' => $email];
        if ($kind === 'unrelated') {
            $result['unrelated'] = $recipient;
        } else {
            $result['recipients'][] = $recipient;
        }
    }
}
if ($scenario === 'file-filter') {
    for ($i = 1; $i <= 6; ++$i) {
        addDocument($ticket, 'Ticket', 'E2E_FILTER_' . $i);
    }
}
if ($scenario === 'history') {
    $public = (new ITILFollowup())->add(['itemtype' => 'Ticket', 'items_id' => $ticket, 'content' => 'E2E_PUBLIC_CONTEXT', 'is_private' => 0, '_disablenotif' => true]);
    $private = (new ITILFollowup())->add(['itemtype' => 'Ticket', 'items_id' => $ticket, 'content' => 'E2E_PRIVATE_CONTEXT', 'is_private' => 1, '_disablenotif' => true]);
    if (!$public || !$private) {
        throw new RuntimeException('Could not create history');
    }
    $result['selected'] = addDocument($ticket, 'Ticket', 'E2E_SELECTED_FILE');
    $result['unselected'] = addDocument((int) $public, 'ITILFollowup', 'E2E_UNSELECTED_FILE');
    $result['private'] = addDocument((int) $private, 'ITILFollowup', 'E2E_PRIVATE_FILE');
    $result['foreign'] = addDocument(addTicket(), 'Ticket', 'E2E_FOREIGN_FILE');
}
if (in_array($scenario, ['acl', 'status-required'], true)) {
    $suffix = bin2hex(random_bytes(5));
    $entity = (new Entity())->add(['name' => 'E2E own ' . $suffix, 'entities_id' => 0]);
    $foreign = (new Entity())->add(['name' => 'E2E foreign ' . $suffix, 'entities_id' => 0]);
    $child = (new Entity())->add(['name' => 'E2E child ' . $suffix, 'entities_id' => $entity]);
    if (!$entity || !$foreign || !$child) {
        throw new RuntimeException('Could not create entities');
    }
    $result['ownTicket'] = addTicket((int) $entity);
    $result['foreignTicket'] = addTicket((int) $foreign);
    $result['childTicket'] = addTicket((int) $child);
    $result['entity'] = (int) $entity;
    $result['foreignDocument'] = addDocument($result['foreignTicket'], 'Ticket', 'E2E_FOREIGN_ENTITY_FILE');
    $result['users'] = [];
    foreach (['writer', 'reader'] as $role) {
        $profile = (new Profile())->add(['name' => 'E2E ' . $role . ' ' . $suffix, 'interface' => 'central']);
        if (!$profile) {
            throw new RuntimeException('Could not create profile');
        }
        // Only the writer can update tickets and add followups.
        foreach (['ticket' => Ticket::READALL | READ | ($role === 'writer' ? UPDATE : 0), 'followup' => $role === 'writer' ? ITILFollowup::ADDALLITEM : 0] as $name => $rights) {
            $DB->update('glpi_profilerights', ['rights' => $rights], ['profiles_id' => $profile, 'name' => $name]);
        }
        $login = 'e2e-' . $role . '-' . $suffix;
        $user = (new User())->add(['name' => $login, 'password' => 'E2E-local-only-123!', 'password2' => 'E2E-local-only-123!', 'is_active' => 1]);
        if (!$user) {
            throw new RuntimeException('Could not create user');
        }
        // User::add may assign a default profile; replace only this new fixture user's grants.
        $DB->delete('glpi_profiles_users', ['users_id' => $user]);
        (new Profile_User())->add(['users_id' => $user, 'profiles_id' => $profile, 'entities_id' => $entity, 'is_recursive' => 1, 'is_default_profile' => 1]);
        if ($role === 'writer') {
            $DB->update('glpi_profilerights', ['rights' => 0], ['profiles_id' => $profile, 'name' => 'user']);
            $DB->insert('glpi_useremails', ['users_id' => $user, 'email' => $login . '@example.test', 'is_default' => 1]);
        }
        $result['users'][$role] = ['login' => $login, 'profile' => (int) $profile];
    }
    $DB->insert('glpi_plugin_superpowers_reply_policies', ['entities_id' => $entity, 'profiles_id' => null, 'mode' => 'available']);
    if ($scenario === 'status-required') {
        $template = (new TicketTemplate())->add(['name'=>'E2E required location '.$suffix, 'entities_id'=>$entity]);
        $field = (new Ticket())->getSearchOptionIDByField('field', 'completename', 'glpi_locations');
        if (!$template || !$field) throw new RuntimeException('Missing required-field fixture');
        $result['location'] = (new Location())->add(['name'=>'E2E location '.$suffix, 'entities_id'=>$entity]);
        if (!$result['location']) throw new RuntimeException('Missing location fixture');
        $DB->insert('glpi_tickettemplatemandatoryfields', ['tickettemplates_id'=>$template, 'num'=>$field]);
        $DB->update('glpi_profiles', ['tickettemplates_id'=>$template], ['id'=>$result['users']['writer']['profile']]);
    }
}
if ($scenario === 'mailbox') {
    $address = 'collector-' . bin2hex(random_bytes(8)) . '@example.test';
    $DB->insert('glpi_mailcollectors', ['name' => 'E2E collector', 'login' => $address, 'is_active' => 1]);
    $result['mailbox'] = $address;
    $result['collector'] = (int) $DB->insertId();
}
echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
