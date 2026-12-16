<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../inc/history.class.php';

final class HistoryTest extends TestCase
{
    #[Test]
    public function quotes_nested_legacy_messages_without_translated_headers_or_download_links(): void
    {
        $legacy = '<div class="ticketemailclient-followup"><dl><dd>hidden@example.test</dd></dl>'
            . '<div class="ticketemailclient-followup-body"><p>Grüße</p></div><a href="internal">file</a></div>';
        $outer = '<div class="superpowers-followup"><dl><dd>blind@example.test</dd></dl>'
            . '<div class="superpowers-followup-body">Reply<blockquote>' . $legacy . '</blockquote></div></div>';
        $migrated = str_replace('superpowers-followup', 'ticketmailer-followup', $outer);
        self::assertSame(PluginSuperpowersHistory::quoteContent($outer, true), PluginSuperpowersHistory::quoteContent($migrated, true));
        $damaged = str_replace(' class="ticketemailclient-followup"', '', $outer);
        self::assertSame('', PluginSuperpowersHistory::quoteContent($damaged, true));
        $stripped = '<div><p><strong>GLPI Superpowers</strong></p>'
            . '<dl><dt>BCC</dt><dd>blind@example.test</dd></dl><div>Old message</div></div>';
        self::assertSame('', PluginSuperpowersHistory::quoteContent(str_replace($legacy, $stripped, $outer), true));
        self::assertSame('', PluginSuperpowersHistory::quoteContent('<blockquote>' . $stripped . '</blockquote>'));
        $ordinary = '<dl><dt>Contact</dt><dd>author@example.test</dd></dl>';
        self::assertSame($ordinary, PluginSuperpowersHistory::quoteContent($ordinary));
        $quote = PluginSuperpowersHistory::quoteContent($outer . '<p>outside@example.test</p>', true);
        self::assertSame('', PluginSuperpowersHistory::quoteContent('<p>BCC: lost-marker@example.test</p>', true));
        self::assertStringContainsString('Grüße', $quote);
        self::assertStringContainsString('Reply', $quote);
        self::assertStringNotContainsString('@example.test', $quote);
        self::assertStringNotContainsString('internal', $quote);
        self::assertSame('', PluginSuperpowersHistory::quoteContent('<div class="superpowers-followup">metadata</div>'));
        self::assertSame('<p>Ordinary public message</p>', PluginSuperpowersHistory::quoteContent('<p>Ordinary public message</p>'));
    }

    #[Test]
    public function appends_public_history_after_the_authored_message(): void
    {
        $body = PluginSuperpowersHistory::appendToMessage(
            '<p>My message</p>',
            '<blockquote><p>Public ticket history</p></blockquote>',
        );

        $this->assertSame(
            '<p>My message</p><hr><blockquote><p>Public ticket history</p></blockquote>',
            $body,
        );
    }

    #[Test]
    public function leaves_the_message_unchanged_when_history_is_empty(): void
    {
        $this->assertSame(
            '<p>My message</p>',
            PluginSuperpowersHistory::appendToMessage('<p>My message</p>', ''),
        );
    }
}
