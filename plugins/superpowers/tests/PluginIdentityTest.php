<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PluginIdentityTest extends TestCase
{
    private const REPO_ROOT = __DIR__ . '/..';

    public static function hostVersions(): array
    {
        return [['11.0.14', false], ['12.0.0', true], ['12.0.3', true], ['12.1.0', false]];
    }

    #[Test]
    #[DataProvider('hostVersions')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function only_glpi_12_0_is_accepted(string $version, bool $supported): void
    {
        define('GLPI_VERSION', $version);
        if (!function_exists('__')) {
            function __(string $message, string $domain): string { return $message; }
        }
        require_once self::REPO_ROOT . '/setup.php';
        $requirements = plugin_version_superpowers()['requirements'];
        self::assertSame(['min' => '12.0.0', 'max' => '12.0.99'], $requirements['glpi']);
        self::assertSame('8.3.0', $requirements['php']['min']);
        ob_start();
        $accepted = plugin_superpowers_check_prerequisites();
        $message = ob_get_clean();
        self::assertSame($supported, $accepted);
        self::assertSame(!$supported, str_contains($message, $version));
    }

    #[Test]
    public function assets_follow_the_host_page_even_behind_the_front_controller(): void
    {
        require_once self::REPO_ROOT . '/setup.php';
        require_once self::REPO_ROOT . '/inc/config.class.php';
        $server = $_SERVER;
        $previous = $GLOBALS['PLUGIN_HOOKS'] ?? null;
        try {
            $_SERVER['SCRIPT_NAME'] = '/index.php';
            foreach ([
                '/front/central.php?next=ticket.form.php' => [],
                '/front/config.form.php' => [],
                '/plugins/other/front/new.php' => [],
                '/glpi/plugins/superpowers/front/config.form.php' => ['settings', 'autosave'],
                '/marketplace/superpowers/front/new.php' => ['proactive-images', 'compose-attachments', 'compose-recipients', 'composer', 'compose-workspace'],
                '/plugins/superpowers/front/compose.php' => ['compose-attachments', 'compose-recipients', 'composer', 'compose-workspace'],
                '/front/ticket.form.php?id=42' => ['compose-attachments', 'compose-recipients', 'composer', 'compose-workspace', 'ticket-timeline', 'compose-entry', 'compose-dock'],
            ] as $uri => $scripts) {
                $_SERVER['REQUEST_URI'] = $uri;
                $GLOBALS['PLUGIN_HOOKS'] = [];
                plugin_superpowers_register_mailer();
                self::assertSame(array_map(static fn ($name) => "public/js/$name.js", $scripts),
                    $GLOBALS['PLUGIN_HOOKS']['add_javascript']['superpowers'] ?? [], $uri);
                $styles = in_array('composer', $scripts, true) ? ['public/css/superpowers.css']
                    : ($scripts === ['settings', 'autosave'] ? ['css/modules.css'] : []);
                self::assertSame($styles, $GLOBALS['PLUGIN_HOOKS']['add_css']['superpowers'] ?? [], $uri);
            }
        } finally {
            $_SERVER = $server;
            $GLOBALS['PLUGIN_HOOKS'] = $previous;
        }
    }

    #[Test]
    public function superpowers_is_the_only_active_bootstrap_identity(): void
    {
        $setup = (string) file_get_contents(self::REPO_ROOT . '/setup.php');
        $hooks = (string) file_get_contents(self::REPO_ROOT . '/hook.php');

        $this->assertStringContainsString("PLUGIN_SUPERPOWERS_VERSION', '" . trim(file_get_contents(self::REPO_ROOT . '/VERSION')) . "'", $setup);
        $this->assertStringContainsString('function plugin_version_superpowers()', $setup);
        $this->assertStringContainsString('GLPI Superpowers', $setup);
        $this->assertStringNotContainsString('ticketemailclient', $setup);
        $this->assertStringContainsString('function plugin_superpowers_install()', $hooks);
        $this->assertStringNotContainsString('function plugin_ticketemailclient_', $hooks);
    }

    #[Test]
    public function durable_documentation_reports_the_canonical_plugin_version(): void
    {
        foreach (['CONTEXT.md', 'docs/INSTALLATION.md'] as $path) {
            $documentation = (string) file_get_contents(self::REPO_ROOT . '/' . $path);

            $this->assertStringContainsString(trim(file_get_contents(self::REPO_ROOT . '/VERSION')), $documentation, $path);
            $this->assertStringNotContainsString('2.0.0', $documentation, $path);
        }
    }

    #[Test]
    public function compatibility_methods_keep_their_public_static_signatures(): void
    {
        require_once self::REPO_ROOT . '/inc/audit.class.php';
        require_once self::REPO_ROOT . '/inc/recipients.class.php';
        require_once self::REPO_ROOT . '/inc/config.class.php';

        $expected = [
            'PluginSuperpowersAudit::record' => 'int $tickets_id, int $users_id, string $subject, ?string $body_html, ?string $body_text, array $recipients_to, array $recipients_cc, array $recipients_bcc, array $attachments, array $inline_images, string $status, ?string $error_message, ?string $remote_msg_id, string $timeline_status = pending, ?int $followups_id = null, ?string $timeline_error = null, bool $mailbox_override = false, array $mailbox_matches = [], bool $new_conversation = false: int',
            'PluginSuperpowersRecipients::normalise' => 'string $raw: array',
            'PluginSuperpowersRecipients::hasInvalid' => 'array $addresses: bool',
            'PluginSuperpowersConfig::smtpUsername' => ': string',
        ];

        foreach ($expected as $callable => $signature) {
            [$class, $methodName] = explode('::', $callable);
            $method = new ReflectionMethod($class, $methodName);

            $this->assertTrue($method->isPublic(), $callable);
            $this->assertTrue($method->isStatic(), $callable);
            $this->assertSame($signature, self::methodSignature($method), $callable);
        }
    }

    #[Test]
    public function greenfield_schema_uses_the_stable_superpowers_tables(): void
    {
        $install = (string) file_get_contents(self::REPO_ROOT . '/sql/install.sql');

        foreach ([
            'glpi_plugin_superpowers_logs',
            'glpi_plugin_superpowers_reply_policies',
            'glpi_plugin_superpowers_configs',
        ] as $table) {
            $this->assertStringContainsString($table, $install);
        }
        $this->assertStringNotContainsString('glpi_plugin_ticketemailclient_', $install);
    }

    private static function methodSignature(ReflectionMethod $method): string
    {
        $parameters = array_map(static function (ReflectionParameter $parameter): string {
            $signature = (string) $parameter->getType() . ' $' . $parameter->getName();
            if (!$parameter->isDefaultValueAvailable()) {
                return $signature;
            }

            $default = $parameter->getDefaultValue();
            return $signature . ' = ' . match (true) {
                $default === null => 'null',
                $default === true => 'true',
                $default === false => 'false',
                $default === [] => '[]',
                default => (string) $default,
            };
        }, $method->getParameters());

        return implode(', ', $parameters) . ': ' . (string) $method->getReturnType();
    }
}
