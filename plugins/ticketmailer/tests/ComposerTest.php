<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

if (!function_exists('__')) {
    function __(string $message, string $domain = ''): string
    {
        return $message;
    }
}
if (!class_exists('Ticket')) {
    class Ticket extends CommonGLPI
    {
        public static function getSolvedStatusArray(): array { return [5]; }
        public static bool $loadable = true;
        public static int $entityId = 27;

        /** @param array<string, mixed> $fields */
        public function __construct(private array $fields = [])
        {
        }

        public function getFromDB(int $id): bool
        {
            return self::$loadable;
        }

        public function canViewItem(): bool
        {
            return true;
        }

        public function getField(string $field): mixed
        {
            if (array_key_exists($field, $this->fields)) {
                return $this->fields[$field];
            }
            return $field === 'entities_id' ? self::$entityId : null;
        }
    }
}

if (!class_exists('Config')) {
    class Config
    {
        public static array $configuration = [];
        public static function getConfigurationValues(string $context, array $keys): array {
            return array_intersect_key(self::$configuration[$context] ?? [], array_flip($keys));
        }
        public static function setConfigurationValues(string $context, array $values): void {
            self::$configuration[$context] = $values + (self::$configuration[$context] ?? []);
        }
        public static ?int $requestedEntity = null;
        public static array $sender = [
            'email' => 'entity-sender@example.test',
            'name' => 'Ticket Entity',
        ];

        public static function getEmailSender(?int $entities_id = null): array
        {
            self::$requestedEntity = $entities_id;
            return self::$sender;
        }
    }
}

require_once __DIR__ . '/../inc/config.class.php';
require_once __DIR__ . '/../inc/recipients.class.php';
require_once __DIR__ . '/../inc/composer.class.php';

final class ComposerTest extends TestCase
{
    #[Test]
    public function replies_require_recipients_even_when_solved_and_bcc_only_is_reply_only(): void
    {
        $post = ['subject'=>'Subject', 'body_html'=>'<p>Text</p>', 'set_solved'=>'1'];
        $empty = PluginTicketmailerComposer::readMessage($post, 42, null);
        self::assertSame(['At least one recipient is required (To, CC, or BCC).'], $empty['errors']);
        $post['recipients_bcc'] = 'blind@example.test';
        self::assertSame([], PluginTicketmailerComposer::readMessage($post, 42, null)['errors']);
        $new = PluginTicketmailerComposer::readMessage($post, 0, null);
        self::assertSame(['At least one To recipient is required.'], $new['errors']);
    }

    #[Test]
    public function inline_validation_uses_decoded_image_sources_only(): void
    {
        $cid = 'img-' . str_repeat('0', 32) . '@ticketmailer';
        $encoded = str_replace('@', '&#64;', $cid);
        $html = '<img src="cid:' . $encoded . '">';
        self::assertFalse(PluginTicketmailerComposer::hasAllInlineImages($html, []));
        self::assertTrue(PluginTicketmailerComposer::hasAllInlineImages($html, [['cid'=>$cid]]));
        self::assertTrue(PluginTicketmailerComposer::hasAllInlineImages('<p>src="cid:' . $cid . '"</p>', []));
    }

    #[Test]
    public function preserves_escaped_editor_text_in_the_html_part(): void
    {
        $payload = PluginTicketmailerComposer::build(
            1,
            1,
            ['recipient@example.test'],
            [],
            [],
            'Subject',
            "<p>&lt;strong&gt;example&lt;/strong&gt;</p>\\r\\n<p>\u{00C2}\u{00A0}</p>\\r\\n<p>123</p>",
        );

        $this->assertSame(
            "<p>&lt;strong&gt;example&lt;/strong&gt;</p>\n<p>\u{00A0}</p>\n<p>123</p>",
            $payload['body_html'],
        );
        $this->assertSame("<strong>example</strong>\n\n\u{00A0}\n\n123", $payload['body_text']);
    }

    #[Test]
    public function uses_the_ticket_entity_configured_sender_without_agent_fallback(): void
    {
        Ticket::$loadable = true;
        Ticket::$entityId = 27;
        Config::$sender = ['email' => 'entity-sender@example.test', 'name' => 'Ticket Entity'];
        // Production must call Config::getEmailSender() with this ticket entity.

        $payload = PluginTicketmailerComposer::build(
            91,
            4,
            ['recipient@example.test'],
            [],
            [],
            'Subject',
            '<p>Body</p>',
        );

        $this->assertSame(27, Config::$requestedEntity);
        $this->assertSame('entity-sender@example.test', $payload['from']);
        $this->assertSame('Ticket Entity', $payload['from_name']);
        $this->assertNotSame('sender@example.test', $payload['from']);
    }

    #[Test]
    public function accepts_the_sender_result_resolved_by_glpi_fallback(): void
    {
        Config::$sender = ['email' => 'global-sender@example.test', 'name' => 'Global Sender'];

        $payload = PluginTicketmailerComposer::build(
            91,
            4,
            ['recipient@example.test'],
            [],
            [],
            'Subject',
            '<p>Body</p>',
        );

        $this->assertSame('global-sender@example.test', $payload['from']);
        $this->assertSame('Global Sender', $payload['from_name']);
    }

    #[Test]
    public function rejects_a_missing_ticket_or_valid_sender(): void
    {
        Ticket::$loadable = false;
        try {
            PluginTicketmailerComposer::build(91, 4, [], [], [], 'Subject', '<p>Body</p>');
            $this->fail('Missing ticket must be rejected.');
        } catch (InvalidArgumentException) {
        }

        Ticket::$loadable = true;
        Config::$sender = ['email' => null, 'name' => null];
        $this->expectException(InvalidArgumentException::class);
        PluginTicketmailerComposer::build(91, 4, [], [], [], 'Subject', '<p>Body</p>');
    }
}
