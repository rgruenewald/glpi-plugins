<?php
/** Standalone probes: lifecycle uses doubles; template mode uses the host's real Twig. */
declare(strict_types=1);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (($argv[1] ?? '') === 'template') {
    require $argv[2];
    $source = (string) file_get_contents(__DIR__ . '/../templates/compose.html.twig');
    preg_match_all('/data-show-(?:answer-templates|followup-source)="[^"\n]*"/', $source, $matches);
    check(count($matches[0]) === 2, 'Both setting attributes must be tested');
    $twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(), ['strict_variables' => true]);
    $template = $twig->createTemplate(implode(' ', $matches[0]));
    foreach ([false, true, null] as $setting) {
        $context = $setting === null ? [] : ['show_answer_templates' => $setting, 'show_followup_source' => $setting];
        $value = $setting === false ? '0' : '1';
        check($template->render($context) === 'data-show-answer-templates="' . $value . '" data-show-followup-source="' . $value . '"',
            'False must remain disabled; true and undefined must remain enabled');
    }
    echo "PASS real Twig boolean switches\n";
    exit;
}

if (!function_exists('__')) {
    function __(string $message, string $domain = ''): string { return $message; }
}
class Config
{
    public static array $values = [];
    public static function getConfigurationValues(string $context, array $keys = []): array
    {
        if (!$keys) return self::$values[$context] ?? [];
        return array_intersect_key(self::$values[$context] ?? [], array_flip($keys));
    }
    public static function setConfigurationValues(string $context, array $values): void
    {
        self::$values[$context] = $values + (self::$values[$context] ?? []);
    }
    public static function deleteConfigurationValues(string $context, array $keys): void
    {
        self::$values[$context] = array_diff_key(self::$values[$context] ?? [], array_flip($keys));
    }
}
class TestModules {
    public static function conflict(): bool { return false; }
}
class TestNotifications {
    public static function install(): void {}
    public static function uninstall(): void {}
}
class_alias(TestModules::class, GlpiPlugin\Superpowers\Modules::class);
class_alias(TestNotifications::class, GlpiPlugin\Superpowers\Notifications::class);
class PluginSuperpowersHook
{
    public static function installSchema(): bool { return true; }
    public static function uninstallSchema(): bool { return true; }
    public static function rmdirRecursive(string $path): void { throw new RuntimeException('Unexpected file deletion'); }
}
define('GLPI_PLUGIN_DOC_DIR', sys_get_temp_dir() . '/superpowers-nonexistent-' . bin2hex(random_bytes(8)));
require __DIR__ . '/../inc/config.class.php';
require __DIR__ . '/../hook.php';
require __DIR__ . '/../inc/creation.class.php';

class Session
{
    public static string $interface = 'central';
    public static function getCurrentInterface(): string { return self::$interface; }
    public static function addMessageAfterRedirect(string $message, bool $check, int $type): void {}
}
class Ticket {
    public array $input = [];
    public array $fields = [];
    public function enforceReadonlyFields(array $input, bool $add): array {
        check($add && $input === ['name' => 'Phone', 'urgency' => 1], 'Pass merged ticket fields in add mode');
        return ['name' => 'Phone', 'urgency' => 5];
    }
}
const ERROR = 1;
$CFG_GLPI = ['root_doc' => '/glpi'];
$_SESSION = ['glpiactive_entity' => 0, 'glpiactiveprofile' => ['id' => 1]];
check(!PluginSuperpowersCreation::exclusive(), 'No policy must mean standard');
Config::$values['plugin:superpowers'] = ['creation_0_0' => 'exclusive', 'creation_0_2' => 'standard'];
require __DIR__ . '/../inc/ticketdetails.class.php';
$applied = PluginSuperpowersTicketDetails::apply(new Ticket(), ['name' => 'Phone'], ['values' => ['urgency' => 1]]);
check($applied === ['name' => 'Phone', 'urgency' => 5], 'Use the native template result');
echo "PASS GLPI 12 native readonly enforcement (double)\n";
$ticket = new Ticket();
$input = ['entities_id' => 0, '_auto_import' => 1];
foreach (['/glpi/front/ticket.form.php?add=1', '/glpi/ajax/kanban.php', '/glpi/index.php/front/ticket.form.php'] as $uri) {
    $_SERVER['REQUEST_URI'] = $uri;
    $ticket->input = $input;
    PluginSuperpowersCreation::guard($ticket);
    check($ticket->input === [], 'Manual route must block even with import flag: ' . $uri);
}
foreach (['', '/glpi/apirest.php/Ticket', '/glpi/api.php', '/glpi/front/mailcollector.form.php',
          '/glpi/plugins/superpowers/front/send.php', '/glpi/front/cron.php?next=/front/ticket.form.php'] as $uri) {
    $_SERVER['REQUEST_URI'] = $uri;
    $ticket->input = $input;
    PluginSuperpowersCreation::guard($ticket);
    check($ticket->input === $input, 'Non-native route must remain untouched: ' . $uri);
}
$_SERVER['REQUEST_URI'] = '/glpi/front/ticket.form.php';
Session::$interface = 'helpdesk';
PluginSuperpowersCreation::guard($ticket);
check($ticket->input === $input, 'Self-service must remain untouched');
Session::$interface = 'central';
$_SESSION['glpiactiveprofile']['id'] = 2;
PluginSuperpowersCreation::guard($ticket);
check($ticket->input === $input, 'New profile must override exclusive entity default');
$_SESSION['glpiactiveprofile']['id'] = 1;
$_SESSION['glpiactive_entity'] = 7;
PluginSuperpowersCreation::guard($ticket);
check(!$ticket->input, 'Exclusive target must be checked even from a standard entity');
echo "PASS creation rules, subdirectory and channel isolation (doubles)\n";

Config::$values = ['plugin:superpowers' => ['unrelated' => 'keep', 'creation_0_1' => 'exclusive'], 'core' => ['unrelated' => 'keep']];
PluginSuperpowersConfig::saveInterfaceSettings([]);
check(!in_array(true, PluginSuperpowersConfig::interfaceSettings(), true), 'Settings must start disabled');
check(plugin_superpowers_uninstall(), 'Uninstall must succeed');
check(Config::$values['plugin:superpowers'] === ['unrelated' => 'keep'], 'Uninstall must remove only owned interface keys');
check(Config::$values['core'] === ['unrelated' => 'keep'], 'Core settings must remain intact');
check(plugin_superpowers_uninstall(), 'Repeated uninstall must succeed');
check(plugin_superpowers_install(), 'Reinstall must succeed');
check(!in_array(false, PluginSuperpowersConfig::interfaceSettings(), true), 'Reinstall must restore enabled defaults');
echo "PASS uninstall/reinstall interface lifecycle\n";
