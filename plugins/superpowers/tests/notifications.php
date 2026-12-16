<?php
// Run standalone with PHP 8.3+. No GLPI bootstrap, network or mail transport.
declare(strict_types=1);

namespace {
    use GlpiPlugin\Superpowers\Notifications;
    use GlpiPlugin\Superpowers\Preferences;
    use GlpiPlugin\Superpowers\NotificationSettings;

    class_alias(TestModules::class, GlpiPlugin\Superpowers\Modules::class);
    class TestModules {
        public static function enabled(string $key): bool { return $key === 'notifications'; }
    }
    require __DIR__ . '/../src/NotificationSettings.php';
    require __DIR__ . '/../src/Preferences.php';
    require __DIR__ . '/../src/Notifications.php';
    const UPDATE = 2;
    class CommonGLPI {}
    class Preference extends CommonGLPI {}
    require __DIR__ . '/../src/PreferenceTab.php';
    function htmlescape(string $text): string { return htmlspecialchars($text); }
    class Session { public static function getLoginUserID(): int { return 11; } }
    class CommonITILActor { public const ASSIGN = 2; }
    class Entity { public static function getTable(): string { return 'entities'; } }
    class Plugin {
        public static function loadLang(...$args): void {}
        public static function isPluginActive(string $plugin): bool {
            check($plugin === 'superpowers', 'unexpected plugin dependency');
            return true;
        }
    }
    class Config {
        public static array $values = [];
        public static function getConfigurationValues($context, $keys = []): array { return self::$values[$context] ?? []; }
        public static function setConfigurationValues($context, $values): void { self::$values[$context] = $values; }
    }
    class NotificationSetting { public const ATTACH_NO_DOCUMENT = 0; }
    class Notification_NotificationTemplate { public const MODE_MAIL = 'mailing'; }
    class NotificationEventMailing {}
    class Profile {
        public static function haveUserRight($id, ...$args): bool { return $id === 15; }
        public static bool $available = true;
        public function find($criteria, $order): array { return self::$available ? [['id' => 7, 'name' => 'Synthetic']] : []; }
    }
    function __($text, $domain) { return $text; }
    function getEntitiesRestrictCriteria(...$args) { return []; }
    function getSonsOf($table, $id) { return [4 => 4]; }
    $TRANSLATE = new class {
        private string $locale = 'en_GB';
        public function getLocale(): string { return $this->locale; }
        public function setLocale($lang): void { $this->locale = $lang; }
    };
    $CFG_GLPI = ['root_doc' => '', 'use_notifications' => 1, 'notifications_mailing' => 1];
    $DB = new class {
        public array $rows = [];
        public array $rules = [];
        public array $entities = [['id' => 0, 'completename' => 'Root & Co'], ['id' => 4, 'completename' => 'Team']];
        public function tableExists($table): bool { return $table === 'glpi_plugin_superpowers_notification_preferences'; }
        public function fieldExists($table, $field): bool {
            return $this->tableExists($table) && in_array($field, [
                'id', 'users_id', 'entities_id', 'notify_new', 'notify_assigned', 'notify_assignment',
            ], true);
        }
        public function request($q): ArrayIterator
        {
            $user = $q['WHERE']['users_id'] ?? null;
            return new ArrayIterator(match ($q['FROM']) {
                'entities' => isset($q['WHERE']['id']) && is_array($q['WHERE']['id'])
                    ? $this->entities
                    : [['entities_id' => 0]],
                'glpi_profiles_users' => in_array($user, [11, 12, 13], true) ? [['entities_id' => 0, 'is_recursive' => 1]] : [],
                'glpi_notifications' => $this->rules,
                Preferences::TABLE => $this->rows[$user] ?? [],
            });
        }
        public function updateOrInsert($table, $fields, $where): void
        {
            foreach (array_keys($fields + $where) as $column) {
                check($this->fieldExists($table, $column), 'unknown column: ' . $column);
            }
            $this->rows[$where['users_id']][$where['entities_id']] = $fields + $where;
        }
        public function delete($table, $where): void { unset($this->rows[$where['users_id']][$where['entities_id']]); }
        public function beginTransaction(): void {}
        public function commit(): void {}
    };
    class User {
        public array $fields = [];
        public function getFromDB($id): bool { return $id > 0; }
    }
    class Ticket extends User {
        public static array $assigned = [];
        public array $input = [];
        public array $fields = ['entities_id' => 4, 'users_id_recipient' => 11];
        public function getID(): int { return 21; }
        public function isDeleted(): bool { return false; }
        public function getUsers($type): array { return self::$assigned; }
    }
    class Ticket_User {
        public function __construct(public array $fields, public array $input = []) {}
    }
    class ITILFollowup {
        public function __construct(public array $fields, public array $input = []) {}
    }
    class NotificationTargetTicket {
        public array $target = [];
        public function setMode($mode): self { return $this; }
        public function setEvent($event): void {}
        public function setAllowResponse($allow): void {}
        public function addForProfile($profile): void {
            foreach ([11, 12, 13, 12] as $id) { $this->addToRecipientsList(['users_id' => $id]); }
        }
        public function addToRecipientsList($data): void {
            $id = $data['users_id'];
            $this->target[$id] = ['users_id' => $id, 'email' => $id . '@example.invalid', 'username' => '', 'language' => 'de_DE'];
        }
        public function getSender(): array { return ['email' => 'test@example.invalid']; }
        public function getReplyTo(): array { return $this->getSender(); }
        public function getUrlBase(): string { return 'https://example.invalid'; }
        public function getSubjectPrefix(): string { return '[Ticket] '; }
        public function getMessageID(): string { return 'test'; }
    }
    class NotificationMailing {
        public static array $queue = [];
        public function sendNotification(array $mail): bool {
            self::$queue[] = [$mail['event'], (int) $mail['to']];
            return true;
        }
    }
    function check(bool $ok, string $message): void {
        if (!$ok) { throw new RuntimeException($message); }
    }
    function expectQueue(string $event, array $users): void {
        check(NotificationMailing::$queue === array_map(fn($id) => ['agentnotifications_' . $event, $id], $users), $event);
        NotificationMailing::$queue = [];
    }
    // Reinstall over the existing five preference fields, without rewriting rows.
    $existing = [12 => [4 => ['users_id' => 12, 'entities_id' => 4, 'notify_new' => 0,
        'notify_assigned' => 1, 'notify_assignment' => 1]]];
    $DB->rows = $existing;
    Preferences::install();
    Preferences::install();
    check($DB->rows === $existing && Preferences::all(12)[4]['notify_new'] === 0, 'preserve existing preference');
    $ticket = new Ticket();
    Notifications::added($ticket);
    expectQueue('default off', []);
    $input = ['notifications' => '1', 'agent_profiles' => ['7']];
    $DB->rules = [['id' => 8]];
    try {
        NotificationSettings::save($input);
        throw new RuntimeException('accepted conflicting mail rule');
    } catch (DomainException $expected) {
        check(Config::$values === [], 'rejected save changed settings');
    }
    $DB->rules = [];
    NotificationSettings::save($input);
    check(isset(Config::$values['plugin:superpowers']['notifications']), 'settings context');
    Notifications::added($ticket);
    expectQueue('new', [13]);
    function preferenceForm(): string {
        ob_start();
        GlpiPlugin\Superpowers\PreferenceTab::displayTabContentForItem(new Preference());
        return ob_get_clean();
    }
    $form = preferenceForm();
    check(substr_count($form, '>Default<') === 2 && !str_contains($form, 'data-superpowers-reset'), 'default rows');
    $DB->rows[11][0] = ['users_id' => 11, 'entities_id' => 0] + Preferences::DEFAULTS;
    $form = preferenceForm();
    check(str_contains($form, '>Own setting<') && str_contains($form, 'Inherited from Root &amp; Co'), 'saved root and inherited source');
    check(substr_count($form, 'data-superpowers-reset') === 1 && str_contains($form, 'Undo reset'), 'only own row can reset');
    check(str_contains($form, 'type="hidden" disabled name="prefs[0][inherit]"'), 'reset initially inactive');
    $root = $DB->entities[0];
    unset($DB->entities[0]);
    $form = preferenceForm();
    check(str_contains($form, '>Inherited<') && !str_contains($form, 'Root') && !str_contains($form, 'prefs[0]'), 'hide inaccessible source');
    $DB->entities[0] = $root;
    unset($DB->rows[11]);
    Profile::$available = false;
    NotificationSettings::save(['notifications' => '1']);
    check(NotificationSettings::get('agent_profiles') === '7', 'preserve unavailable profile');
    Notifications::added($ticket);
    expectQueue('unavailable profile', []);
    Profile::$available = true;
    try {
        NotificationSettings::save(['notifications' => '1']);
        throw new RuntimeException('accepted clearing all valid recipients');
    } catch (InvalidArgumentException $expected) {
    }
    Preferences::save(12, [4 => ['complete' => '1', 'inherit' => '1']]);
    check(Preferences::all(12) === [], 'restore inheritance after upgrade');
    $DB->rules = [['id' => 9]];
    NotificationSettings::save($input); // Saving another module must not reactivate this queue.
    Notifications::added($ticket);
    expectQueue('subsequent conflict', []);
    $DB->rules = [];
    Notifications::added($ticket);
    expectQueue('new', [12, 13]);
    check($TRANSLATE->getLocale() === 'en_GB', 'locale leaked');
    $reply = new ITILFollowup(['items_id' => 21, 'itemtype' => Ticket::class, 'users_id' => 16, 'is_private' => 0]);
    Notifications::added($reply);
    expectQueue('add_followup', [11, 12, 13]);
    $reply->input['_disablenotif'] = 1;
    Notifications::added($reply);
    $reply->input = [];
    $reply->fields['is_private'] = 1;
    Notifications::added($reply);
    $reply->fields['is_private'] = 0;
    foreach ([12, 15] as $internal) {
        $reply->fields['users_id'] = $internal;
        Notifications::added($reply);
    }
    expectQueue('private, internal or suppressed', []);
    $reply->fields['users_id'] = 16;
    Ticket::$assigned = [['users_id' => 12, 'use_notification' => 1], ['users_id' => 13, 'use_notification' => 0]];
    Notifications::added($reply);
    expectQueue('add_followup', [12]);
    $ticket->input = ['_users_id_assign' => [11, 12, 13]];
    Notifications::prepare($ticket);
    foreach ([11, 12, 13, 13] as $id) {
        $assignment = new Ticket_User(['type' => 2, 'tickets_id' => 21, 'users_id' => $id, 'use_notification' => 1],
            ['_from_object' => true, '_disablenotif' => true]);
        $assignment->input += $assignment->fields + ['items_id' => $id];
        Notifications::beforeActor($assignment);
        Notifications::added($assignment);
    }
    expectQueue('assign_user', [12, 13]);
    $ticket->input['_disablenotif'] = 1;
    Notifications::prepare($ticket);
    Notifications::added($assignment);
    Notifications::added($ticket);
    expectQueue('suppressed', []);
    Preferences::save(12, [0 => ['complete' => '1'], 4 => ['complete' => '1'] + array_fill_keys(array_keys(Preferences::DEFAULTS), '1'),
        99 => ['complete' => '1']]);
    check(array_keys($DB->rows[12]) === [0], 'do not freeze inherited preferences or write outside grants');
    check(array_sum(Preferences::effective(Preferences::all(12), 4)) === 0, 'all off inherited');
    Notifications::added($reply);
    expectQueue('disabled replies', []);
    Preferences::save(12, [4 => ['complete' => '1', 'notify_assigned' => '1']]);
    Notifications::added($reply);
    expectQueue('add_followup', [12]);
    Preferences::save(12, [4 => ['complete' => '1', 'inherit' => '1']]);
    Notifications::added($reply);
    NotificationSettings::save([]);
    $ticket->input = [];
    Notifications::added($ticket);
    expectQueue('reset or disabled', []);
    echo "Upgrade, settings, notification routing and inheritance passed.\n";
}
