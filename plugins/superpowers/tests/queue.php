<?php
/** Real GLPI lifecycle and queue. Only the local disposable stack is supported. */
use GlpiPlugin\Superpowers\Preferences;
use GlpiPlugin\Superpowers\NotificationSettings;

if (PHP_SAPI !== 'cli' || getenv('SUPERPOWERS_E2E') !== '1' || getenv('GLPI_SMTP_HOST') !== 'mailpit') {
    exit(1);
}
require '/var/www/html/vendor/autoload.php';
(new Glpi\Kernel\Kernel())->boot();
global $DB, $CFG_GLPI;
$_SESSION['glpicronuserrunning'] = 'agentnotifications-test';
$profile = array_search('Technician', NotificationSettings::profiles(), true);
if ($argv[1] === 'enable') {
    $input = ['notifications' => '1', 'agent_profiles' => [(string) $profile]];
    $rules = NotificationSettings::mailConflicts();
    if (!$rules) {
        throw new RuntimeException('Expected standard mailing rules');
    }
    try {
        NotificationSettings::save($input);
        throw new RuntimeException('Overlapping rules accepted');
    } catch (DomainException $expected) {
        if (NotificationSettings::mailConflicts() !== $rules || NotificationSettings::get('notifications') === '1') {
            throw new RuntimeException('Rejected configuration changed state');
        }
    }
    // Simulate explicit operator resolution only in the disposable test DB.
    $DB->update('glpi_notifications', ['is_active' => 0], ['id' => array_values($rules)]);
    NotificationSettings::save($input);
    Config::setConfigurationValues('plugin:superpowers', ['modules' => '{"mailer":true,"notifications":true}']);
    $DB->update('glpi_notifications', ['is_active' => 1], ['id' => array_values($rules)]);
    if (NotificationSettings::enabled('notifications')) {
        throw new RuntimeException('New conflicts must pause delivery');
    }
    $DB->update('glpi_notifications', ['is_active' => 0], ['id' => array_values($rules)]);
    exit(0);
}
$active = $argv[1] === 'on';
if (NotificationSettings::enabled('notifications') !== $active) {
    throw new RuntimeException('Unexpected module state');
}
$CFG_GLPI['use_notifications'] = $CFG_GLPI['notifications_mailing'] = 1;
$entity = (int) array_key_first((new Entity())->find(['name' => 'Sample team']));
if (!$entity || !$profile) {
    throw new RuntimeException('Missing synthetic fixtures');
}
$run = bin2hex(random_bytes(3));
$agents = [];
foreach (['first', 'second', 'third', 'outside'] as $name) {
    $login = $run . '-' . $name;
    $id = (new User())->add(['name' => $login, 'is_active' => 1, 'language' => $name === 'second' ? 'de_DE' : 'en_GB']);
    $DB->delete('glpi_profiles_users', ['users_id' => $id]);
    (new Profile_User())->add(['users_id' => $id, 'profiles_id' => $profile,
        'entities_id' => $name === 'third' ? $entity : 0, 'is_recursive' => $name === 'outside' ? 0 : 1]);
    $DB->insert('glpi_useremails', ['users_id' => $id, 'email' => $login . '@example.test', 'is_default' => 1]);
    $agents[$name] = (int) $id;
}
function verifyQueue(string $event, array $expected): void
{
    global $DB, $run;
    $actual = [];
    foreach ($DB->request(['FROM' => 'glpi_queuednotifications']) as $row) {
        if (str_starts_with($row['recipient'], $run . '-')) {
            if ($row['event'] === 'agentnotifications_new' && str_contains($row['recipient'], '-second@')
                && !str_contains($row['name'], 'Neues Ticket')) {
                throw new RuntimeException('German notification missing');
            }
            $actual[] = $row['event'] . ':' . explode('@', substr($row['recipient'], strlen($run) + 1))[0];
            $DB->delete('glpi_queuednotifications', ['id' => $row['id']]);
        }
    }
    $expected = array_map(fn($name) => 'agentnotifications_' . $event . ':' . $name, $expected);
    sort($expected);
    sort($actual);
    if ($expected !== $actual) {
        throw new RuntimeException(json_encode(compact('event', 'expected', 'actual')));
    }
    echo $event . ': ' . count($actual) . " OK\n";
}
$_SESSION['glpiID'] = $agents['first'];
$ticket = new Ticket();
$id = $ticket->add(['name' => 'Queue test', 'content' => 'Example', 'entities_id' => $entity]);
if (!$id) {
    throw new RuntimeException('Ticket creation failed');
}
verifyQueue('new', $active ? ['second', 'third'] : []);
if (!$active) {
    exit(0);
}
$external = new User();
$external->getFromDBbyName('post-only');
$answer = function ($author, array $extra = []) use ($id) {
    $_SESSION['glpiID'] = $author;
    if (!(new ITILFollowup())->add($extra + ['itemtype' => Ticket::class, 'items_id' => $id,
        'users_id' => $author, 'content' => 'Sample reply', 'is_private' => 0])) {
        throw new RuntimeException('Followup failed');
    }
};
$answer($external->getID());
verifyQueue('add_followup', ['first', 'second', 'third']);
$answer($agents['first']);
$answer($external->getID(), ['is_private' => 1]);
$answer($external->getID(), ['_disablenotif' => 1]);
if (GlpiPlugin\Superpowers\Modules::enabled('mailer')) {
    $result = PluginSuperpowersTimeline::recordOutbound([
        'tickets_id' => $id, 'users_id' => $external->getID(), 'subject' => 'Suppressed',
        'body_html' => '<p>Example</p>', 'recipients_to' => ['sample@example.test'],
    ]);
    if (!$result['ok']) {
        throw new RuntimeException('Ticketmailer timeline failed');
    }
}
verifyQueue('suppressed', []);
$_SESSION['glpiID'] = $agents['first'];
if (!$ticket->update(['id' => $id, '_users_id_assign' => [$agents['first'], $agents['second']]])) {
    throw new RuntimeException('Cannot assign agents');
}
verifyQueue('assign_user', ['second']);
$answer($external->getID());
verifyQueue('add_followup', ['first', 'second']);
Preferences::save($agents['second'], [0 => ['complete' => '1']]);
$answer($external->getID());
verifyQueue('add_followup', ['first']);
$_SESSION['glpiID'] = $agents['first'];
if (!$ticket->update(['id' => $id, '_users_id_assign' => array_values(array_slice($agents, 0, 3))])) {
    throw new RuntimeException('Cannot extend assignment');
}
verifyQueue('assign_user', ['third']);
foreach (['single', 'batch'] as $path) {
    foreach (['silent', 'enabled', 'opted-out', 'content', 'restricted', 'restricted-enabled'] as $case) {
        $target = $agents[$case === 'opted-out' ? 'second' : 'third'];
        $probe = new Ticket();
        $probeId = $probe->add(['name' => 'Assignment', 'content' => 'Test', 'entities_id' => $entity]);
        verifyQueue('new', ['third']);
        $update = $path === 'single'
            ? ['_itil_assign' => ['_type' => 'user', 'users_id' => $target], '_auto_update' => true]
            : ['_users_id_assign' => [$target]];
        if ($case === 'silent') {
            $update['_disablenotif'] = true;
        }
        if ($case === 'content') {
            $update += ['content' => 'Changed content', '_content' => []];
        }
        $session = $_SESSION;
        if (str_starts_with($case, 'restricted')) {
            unset($_SESSION['glpicronuserrunning'], $update['_auto_update']);
            $_SESSION['glpiactiveprofile'] = ['interface' => 'central', 'ticket' => Ticket::ASSIGN | Ticket::READALL];
            $_SESSION['glpiactive_entity'] = $entity;
            $_SESSION['glpiactiveentities'] = [$entity => $entity];
            $_SESSION['glpiactiveentities_string'] = (string) $entity;
            if (!Session::haveRight('ticket', Ticket::ASSIGN) || Session::haveRight('ticket', UPDATE)) {
                throw new RuntimeException('Expected ASSIGN without UPDATE');
            }
            if ($case === 'restricted') {
                $update['_disablenotif'] = true;
            }
        }
        echo "$path $case: ";
        if (!$probe->update(['id' => $probeId] + $update)
            || !countElementsInTable('glpi_tickets_users', ['tickets_id' => $probeId,
                'type' => CommonITILActor::ASSIGN, 'users_id' => $target])) {
            throw new RuntimeException("Assignment failed: $path $case");
        }
        $_SESSION = $session;
        verifyQueue('assign_user', str_ends_with($case, 'enabled') ? ['third'] : []);
    }
}
