<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../inc/history.class.php';
require_once __DIR__ . '/../inc/mailboxguard.class.php';
require_once __DIR__ . '/fixtures/frequent-actions.php';

final class FrequentActionsTest extends TestCase
{
    private mixed $previousDatabase;
    private bool $hadDatabase;

    protected function setUp(): void
    {
        static $file;
        $file ??= frequentActionsFile();
        $this->hadDatabase = array_key_exists('DB', $GLOBALS);
        $this->previousDatabase = $GLOBALS['DB'] ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->hadDatabase) {
            $GLOBALS['DB'] = $this->previousDatabase;
        } else {
            unset($GLOBALS['DB']);
        }
        Document::$records = [];
    }

    #[Test]
    public function mailbox_confirmation_requires_fresh_evidence_for_the_current_collision(): void
    {
        $all = ['a@example.test', 'b@example.test'];
        $matches = [$all[0]];
        $proof = PluginTicketmailerMailboxGuard::evidence($all, $matches, 'ticket:1');
        $post = ['mailbox_override' => '1', 'mailbox_evidence' => $proof];
        self::assertTrue(PluginTicketmailerMailboxGuard::confirmed($post, array_reverse($all), $matches, 'ticket:1'));
        self::assertFalse(PluginTicketmailerMailboxGuard::confirmed($post, $all, $all, 'ticket:1'));
        self::assertFalse(PluginTicketmailerMailboxGuard::confirmed($post, $matches, $matches, 'ticket:1'));
        self::assertFalse(PluginTicketmailerMailboxGuard::confirmed($post, $all, $matches, 'ticket:2'));
        foreach (['0', 'yes', ['1']] as $flag) {
            self::assertFalse(PluginTicketmailerMailboxGuard::confirmed(['mailbox_override' => $flag] + $post, $all, $matches, 'ticket:1'));
        }
        $expired = PluginTicketmailerMailboxGuard::evidence($all, $matches, 'ticket:1', time() - 1801);
        foreach (['', $proof . 'x', $expired, null] as $invalid) {
            self::assertFalse(PluginTicketmailerMailboxGuard::confirmed(['mailbox_evidence' => $invalid] + $post, $all, $matches, 'ticket:1'));
        }
        unset($_SESSION['ticketmailer_mailbox_key']);
        self::assertFalse(PluginTicketmailerMailboxGuard::confirmed($post, $all, $matches, 'ticket:1'));
    }

    #[Test]
    public function mailbox_matches_keep_database_order_and_normalize_both_sides(): void
    {
        $GLOBALS['DB'] = new FrequentActionsDatabase(['glpi_mailcollectors' => [
            ['is_active' => 1, 'login' => ' SECOND@EXAMPLE.TEST '],
            ['is_active' => 1, 'login' => 'invalid'],
            ['is_active' => 0, 'login' => 'hidden@example.test'],
            ['is_active' => 1, 'login' => 'First@example.test'],
            ['is_active' => 1, 'login' => 'SECOND@example.test'],
            ['is_active' => 1, 'login' => 'other@example.test'],
        ]]);
        self::assertSame(['SECOND@example.test', 'First@example.test'],
            PluginTicketmailerMailboxGuard::findMatches([
                ' First@Example.Test ', 'second@example.test', 'hidden@example.test',
            ]));
        self::assertSame([], PluginTicketmailerMailboxGuard::findMatches([]));
        self::assertSame(1, $GLOBALS['DB']->queries);
    }

    #[Test]
    public function attachment_selection_preserves_order_deduplication_and_public_boundary(): void
    {
        $GLOBALS['DB'] = new FrequentActionsDatabase([
            'glpi_itilfollowups' => [
                ['id' => 20, 'itemtype' => 'Ticket', 'items_id' => 7, 'is_private' => 0],
                ['id' => 21, 'itemtype' => 'Ticket', 'items_id' => 7, 'is_private' => 1],
                ['id' => 22, 'itemtype' => 'Ticket', 'items_id' => 7, 'is_private' => 0],
                ['id' => 23, 'itemtype' => 'Ticket', 'items_id' => 8, 'is_private' => 0],
            ],
            'glpi_documents_items' => [
                ['itemtype' => 'ITILFollowup', 'items_id' => 22, 'documents_id' => 3],
                ['itemtype' => 'Ticket', 'items_id' => 7, 'documents_id' => 1],
                ['itemtype' => 'ITILFollowup', 'items_id' => 20, 'documents_id' => 2],
                ['itemtype' => 'ITILFollowup', 'items_id' => 20, 'documents_id' => 1],
                ['itemtype' => 'ITILFollowup', 'items_id' => 21, 'documents_id' => 4],
                ['itemtype' => 'ITILFollowup', 'items_id' => 23, 'documents_id' => 5],
                ['itemtype' => 'Ticket', 'items_id' => 7, 'documents_id' => 6],
                ['itemtype' => 'Ticket', 'items_id' => 7, 'documents_id' => 7],
            ],
        ]);
        foreach ([1, 2, 3, 4, 5] as $id) {
            Document::$records[$id] = ['id' => $id, 'filename' => $id . '.txt', 'filepath' => 'fixture.txt'];
        }
        Document::$records[7] = ['filename' => '', 'filepath' => '../outside.txt'];
        $attachments = PluginTicketmailerHistory::availableAttachments(new Ticket(['id' => 7]));
        self::assertSame([1, 2, 3], array_column($attachments, 'id'));
        self::assertSame(['1.txt', '2.txt', '3.txt'], array_column($attachments, 'filename'));
        self::assertSame('application/octet-stream', $attachments[0]['mime']);
        self::assertSame(4, $GLOBALS['DB']->queries);
        self::assertSame('glpi_documents', $GLOBALS['DB']->requests[3][0]);
    }

    #[Test]
    public function tickets_without_public_followups_still_return_direct_attachments(): void
    {
        $GLOBALS['DB'] = new FrequentActionsDatabase([
            'glpi_documents_items' => [
                ['itemtype' => 'Ticket', 'items_id' => 7, 'documents_id' => 1],
            ],
        ]);
        Document::$records[1] = ['filename' => 'direct.txt', 'filepath' => 'fixture.txt'];
        self::assertSame([1], array_column(
            PluginTicketmailerHistory::availableAttachments(new Ticket(['id' => 7])), 'id'));
        self::assertSame(3, $GLOBALS['DB']->queries);
    }
    #[Test]
    public function equal_filenames_preserve_source_order_and_selected_document_metadata(): void
    {
        $GLOBALS['DB'] = new FrequentActionsDatabase([
            'glpi_itilfollowups' => [
                ['id' => 20, 'itemtype' => 'Ticket', 'items_id' => 7, 'is_private' => 0],
                ['id' => 22, 'itemtype' => 'Ticket', 'items_id' => 7, 'is_private' => 0],
            ],
            'glpi_documents_items' => [
                ['itemtype' => 'ITILFollowup', 'items_id' => 22, 'documents_id' => 3],
                ['itemtype' => 'ITILFollowup', 'items_id' => 20, 'documents_id' => 2],
                ['itemtype' => 'Ticket', 'items_id' => 7, 'documents_id' => 1],
            ],
        ]);
        foreach ([1, 2, 3] as $id) {
            Document::$records[$id] = [
                'filename' => 'same.txt', 'filepath' => 'fixture.txt', 'mime' => 'text/plain',
            ];
        }
        $ticket = new Ticket(['id' => 7]);
        $attachments = PluginTicketmailerHistory::availableAttachments($ticket);
        self::assertSame([1, 2, 3], array_column($attachments, 'id'));
        self::assertSame('text/plain', $attachments[0]['mime']);
        self::assertSame('/plugins/ticketmailer/front/history_attachment.php?tickets_id=7&documents_id=1',
            $attachments[0]['preview_url']);
        self::assertNull(PluginTicketmailerHistory::resolveAttachment($ticket, 999));
        self::assertSame('same.txt', PluginTicketmailerHistory::resolveAttachment($ticket, 2)['filename']);
        $requests = $GLOBALS['DB']->requests;
        self::assertSame([2], end($requests)[1]['WHERE']['id']);
    }

    #[Test]
    public function document_metadata_is_loaded_in_bounded_batches_without_individual_loads(): void
    {
        $links = [];
        for ($id = 1; $id <= 501; ++$id) {
            $links[] = ['itemtype' => 'Ticket', 'items_id' => 7, 'documents_id' => $id];
            Document::$records[$id] = ['filename' => $id . '.txt', 'filepath' => 'fixture.txt'];
        }
        $db = $GLOBALS['DB'] = new FrequentActionsDatabase(['glpi_documents_items' => $links]);
        $before = Document::$loads;
        $ticket = new Ticket(['id' => 7]);
        self::assertCount(501, PluginTicketmailerHistory::availableAttachments($ticket));
        self::assertSame($before, Document::$loads);
        self::assertSame(4, $db->queries);
        self::assertCount(500, $db->requests[2][1]['WHERE']['id']);
        self::assertSame([501], $db->requests[3][1]['WHERE']['id']);
        PluginTicketmailerHistory::validateSelectedAttachments($ticket, [501, 1, 501]);
        self::assertSame([1, 501], $db->requests[6][1]['WHERE']['id']);
        unset(Document::$records[501]);
        $this->expectException(InvalidArgumentException::class);
        PluginTicketmailerHistory::validateSelectedAttachments($ticket, [501]);
    }

}
