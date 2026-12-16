<?php
/**
 * Builds the public ticket context and resolves only the source documents a
 * sender explicitly chose for an outbound email.
 */
class PluginSuperpowersHistory
{
    /** @return array<int, string> Document ID => first public source. */
    private static function publicDocuments(int $ticketId, ?array $requested = null): array
    {
        global $DB;

        $item_ids = [
            'Ticket' => [$ticketId],
            'ITILFollowup' => [],
        ];
        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM' => 'glpi_itilfollowups',
            'WHERE' => [
                'items_id' => $ticketId,
                'itemtype' => 'Ticket',
                'is_private' => 0,
            ],
        ]) as $followup) {
            $item_ids['ITILFollowup'][] = (int) $followup['id'];
        }

        $documents = [];
        foreach ($item_ids as $itemtype => $ids) {
            if ($ids === []) {
                continue;
            }
            $links_by_item = [];
            foreach ($DB->request([
                'SELECT' => ['items_id', 'documents_id'],
                'FROM' => 'glpi_documents_items',
                'WHERE' => [
                    'itemtype' => $itemtype,
                    'items_id' => $ids,
                    ...($requested === null ? [] : ['documents_id' => $requested]),
                ],
            ]) as $link) {
                $links_by_item[(int) $link['items_id']][] = (int) $link['documents_id'];
            }
            // Keep source order, including ties in the final filename sort.
            foreach ($ids as $items_id) {
                foreach ($links_by_item[$items_id] ?? [] as $documents_id) {
                    $documents[$documents_id] ??= $itemtype;
                }
            }
        }

        return $documents;
    }

    /** @return array<int, array{filename:string, mime:string, path:string, date:string, source:string}> */
    private static function files(int $ticketId, ?array $requested = null): array
    {
        global $DB;
        if ($requested === []) {
            return [];
        }
        $sources = self::publicDocuments($ticketId, $requested);
        $files = [];
        foreach (array_chunk(array_keys($sources), 500) as $ids) {
            $rows = [];
            foreach ($DB->request([
                'SELECT' => ['id', 'filename', 'name', 'filepath', 'mime', 'date_creation'],
                'FROM' => 'glpi_documents',
                'WHERE' => ['id' => $ids],
            ]) as $row) {
                $rows[(int) $row['id']] = $row;
            }
            foreach ($ids as $id) {
                $row = $rows[$id] ?? null;
                if (!$row || ($path = self::documentPath((string) $row['filepath'])) === null) {
                    continue;
                }
                $files[$id] = [
                    'filename' => (string) ($row['filename'] ?: ($row['name'] ?: __('Attachment', 'superpowers'))),
                    'mime' => (string) ($row['mime'] ?: 'application/octet-stream'),
                    'path' => $path,
                    'date' => (string) $row['date_creation'],
                    'source' => $sources[$id],
                ];
            }
        }
        return $files;
    }

    /** @return list<array{id:int, filename:string, mime:string, preview_url:string, origin:string, size:string, date:string}> */
    public static function availableAttachments(Ticket $ticket): array
    {
        $available = [];
        $url = PluginSuperpowersConfig::getWebDir() . '/front/history_attachment.php'
            . '?tickets_id=' . (int) $ticket->getField('id') . '&documents_id=';
        foreach (self::files((int) $ticket->getField('id')) as $id => $file) {
            $available[] = [
                'id' => $id,
                'filename' => $file['filename'],
                'mime' => $file['mime'],
                'origin' => $file['source'] === 'Ticket' ? __('Ticket', 'superpowers') : __('Public followup', 'superpowers'),
                'date' => $file['date'],
                'size' => number_format((int) filesize($file['path']) / 1024, 1) . ' KiB',
                'preview_url' => $url . $id,
            ];
        }
        usort($available, static fn (array $left, array $right): int => strnatcasecmp($left['filename'], $right['filename']));
        return $available;
    }

    /** @return array{filename:string, mime:string, path:string}|null */
    public static function resolveAttachment(Ticket $ticket, int $documents_id): ?array
    {
        $file = self::files((int) $ticket->getField('id'), [$documents_id])[$documents_id] ?? null;
        return $file === null ? null : [
            'filename' => $file['filename'], 'mime' => $file['mime'], 'path' => $file['path'],
        ];
    }

    /**
     * @param list<int|string> $selected_ids
     * @return list<array{id:string, stored:string, path:string, filename:string, mime:string, source_documents_id:int}>
     */
    public static function copySelectedAttachments(Ticket $ticket, array $selected_ids): array
    {
        $selected = self::selectedAttachments($ticket, $selected_ids);

        $destination_root = GLPI_PLUGIN_DOC_DIR . '/superpowers/' . (int) $ticket->getField('id');
        if (!is_dir($destination_root) && !mkdir($destination_root, 0o755, true) && !is_dir($destination_root)) {
            throw new RuntimeException('Unable to prepare attachment storage.');
        }

        $attachments = [];
        $created_paths = [];
        try {
            foreach ($selected as $documents_id => $attachment) {
                $document = new Document();
                if (!$document->getFromDB($documents_id)) {
                    throw new RuntimeException('A selected history attachment is no longer available.');
                }
                $source = self::documentPath((string) $document->getField('filepath'));
                if ($source === null) {
                    throw new RuntimeException('A selected history attachment is no longer available.');
                }
                $stored = bin2hex(random_bytes(16));
                $destination = $destination_root . '/' . $stored;
                $created_paths[] = $destination;
                if (!copy($source, $destination)) {
                    throw new RuntimeException('Unable to copy a selected history attachment.');
                }
                $attachments[] = [
                    'id' => bin2hex(random_bytes(8)),
                    'stored' => $stored,
                    'path' => $destination,
                    'filename' => $attachment['filename'],
                    'mime' => $attachment['mime'],
                    'source_documents_id' => $documents_id,
                ];
            }
        } catch (Throwable $exception) {
            foreach ($created_paths as $path) {
                @unlink($path);
            }
            throw $exception;
        }

        return $attachments;
    }

    /**
     * Register sent uploads as ordinary ticket documents, keeping audit copies intact.
     * @param list<array{stored:string, filename:string, source_documents_id?:int|null}> $attachments
     */
    public static function attachOutboundDocuments(Ticket $ticket, array $attachments, bool $checkRights = false): void
    {
        $existing = array_filter(array_column($attachments, 'source_documents_id'));
        $public = self::files((int) $ticket->getField('id'), array_values(array_unique(array_map('intval', $existing))));
        foreach ($attachments as $attachment) {
            // Selected public documents already exist. Never duplicate them on each reply.
            if (!empty($attachment['source_documents_id'])) {
                if (!isset($public[(int) $attachment['source_documents_id']])) {
                    throw new RuntimeException('A selected history attachment is no longer available.');
                }
                continue;
            }
            $root = GLPI_PLUGIN_DOC_DIR . '/superpowers/' . (int) $ticket->getField('id');
            $source = PluginSuperpowersHook::safeResolveUnder($root, (string) ($attachment['stored'] ?? ''));
            if ($source === null || !is_file($source)) {
                throw new RuntimeException('Sent attachment storage is unavailable.');
            }
            $filename = basename(str_replace('\\', '/', (string) $attachment['filename']));
            $prefix = bin2hex(random_bytes(16)) . '_';
            $temporary = GLPI_TMP_DIR . '/' . $prefix . $filename;
            try {
                if (!copy($source, $temporary)) {
                    throw new RuntimeException('Unable to prepare a sent document.');
                }
                $document = new Document();
                // Do not pass itemtype/items_id: Document::post_addItem would notify
                // and change ticket status. Link explicitly with notifications disabled.
                $document_input = [
                    'name' => $filename,
                    'entities_id' => (int) $ticket->getField('entities_id'),
                    'is_recursive' => 0,
                    '_filename' => [$prefix . $filename],
                    '_prefix_filename' => [$prefix],
                    '_only_if_upload_succeed' => 1,
                ];
                if ($checkRights && !$document->can(-1, CREATE, $document_input)) {
                    throw new RuntimeException('Document creation denied.');
                }
                $documents_id = $document->add($document_input);
                if (!$documents_id) {
                    throw new RuntimeException('Unable to create a sent GLPI document.');
                }
                $link = new Document_Item();
                $link_input = [
                    'documents_id' => (int) $documents_id,
                    'itemtype' => 'Ticket',
                    'items_id' => (int) $ticket->getField('id'),
                    '_do_notif' => false,
                    '_disablenotif' => 1,
                ];
                if (($checkRights && !$link->can(-1, CREATE, $link_input)) || !$link->add($link_input)) {
                    throw new RuntimeException('Unable to attach a sent GLPI document to the ticket.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }

    /** Quote only the public message, including inside previously quoted legacy mail. */
    public static function quoteContent(string $html, bool $outbound = false): string
    {
        if (stripos($html, 'superpowers-followup') === false
            && stripos($html, 'ticketmailer-followup') === false
            && stripos($html, 'ticketemailclient-followup') === false
            && stripos($html, '<dl') === false
        ) {
            return $outbound ? '' : $html;
        }
        $document = new DOMDocument();
        if (!$document->loadHTML('<meta charset="utf-8"><body>' . $html . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return '';
        }
        // Work from the innermost message out. Never fall back to a damaged envelope.
        $xpath = new DOMXPath($document);
        $hasMarker = static fn (string $suffix): string =>
            "contains(concat(' ', normalize-space(@class), ' '), ' superpowers-followup{$suffix} ')"
            . " or contains(concat(' ', normalize-space(@class), ' '), ' ticketmailer-followup{$suffix} ')"
            . " or contains(concat(' ', normalize-space(@class), ' '), ' ticketemailclient-followup{$suffix} ')";
        $marker = $hasMarker('');
        $bodyMarker = $hasMarker('-body');
        // A stripped inner wrapper can leave recipient headers beside an orphaned body.
        if ($xpath->query("//*[$bodyMarker][not(parent::div[$marker])]")->length > 0) {
            return '';
        }
        // Older quoted mail can lose both CSS classes. Do not guess where the
        // message starts when a delivery header survives outside its wrapper.
        $header = "preceding-sibling::p/strong[normalize-space(.)='GLPI Superpowers' or normalize-space(.)='GLPI Ticket Email Client']"
            . " or dt[translate(normalize-space(.), 'bc', 'BC')='BCC']";
        if ($xpath->query("//dl[$header][not(parent::div[$marker])]")->length > 0) {
            return '';
        }
        $envelopes = $xpath->query("//div[$marker]");
        $root = null;
        if ($outbound) {
            $roots = $xpath->query("/html/body/div[$marker]");
            if ($roots->length !== 1) {
                return '';
            }
            $root = $roots->item(0);
        }
        foreach (array_reverse(iterator_to_array($envelopes)) as $envelope) {
            $bodies = $xpath->query("./div[$bodyMarker]", $envelope);
            $body = $bodies->length === 1 ? $bodies->item(0) : null;
            if ($body) {
                $body->removeAttribute('class');
                if ($envelope === $root) {
                    return $document->saveHTML($body);
                }
                $envelope->parentNode->replaceChild($body, $envelope);
            } else {
                $envelope->parentNode->removeChild($envelope);
            }
        }
        if ($outbound) {
            return '';
        }
        $result = '';
        foreach ($xpath->query('/html/body/node()') as $child) {
            $result .= $document->saveHTML($child);
        }
        return $result;
    }

    public static function render(Ticket $ticket): string
    {
        global $DB;

        // Identify edited outbound entries without retrieving audit bodies or private followups.
        $outbound = [];
        foreach ($DB->request([
            'SELECT' => ['followups_id'],
            'FROM' => 'glpi_plugin_superpowers_logs',
            'WHERE' => ['tickets_id' => (int) $ticket->getField('id'), 'followups_id' => ['>', 0]],
        ]) as $log) {
            $outbound[(int) $log['followups_id']] = true;
        }
        $authors = [];
        $author = static function (int $id) use (&$authors): string {
            return $authors[$id] ??= self::userDisplayName($id);
        };
        $entries = [[
            'date' => (string) $ticket->getField('date_creation'),
            'author' => $author((int) $ticket->getField('users_id')),
            'content' => (string) $ticket->getField('content'),
        ]];
        foreach ($DB->request([
            'SELECT' => ['id', 'date', 'users_id', 'content'],
            'FROM' => 'glpi_itilfollowups',
            'WHERE' => [
                'items_id' => (int) $ticket->getField('id'),
                'itemtype' => 'Ticket',
                'is_private' => 0,
            ],
            'ORDER' => 'date ASC',
        ]) as $followup) {
            $entries[] = [
                'date' => (string) $followup['date'],
                'author' => $author((int) $followup['users_id']),
                'content' => (string) $followup['content'],
                'outbound' => isset($outbound[(int) $followup['id']]),
            ];
        }

        $html = '<p>' . htmlspecialchars(sprintf(
            __('Ticket #%1$d: %2$s', 'superpowers'),
            (int) $ticket->getField('id'),
            (string) $ticket->getField('name'),
        ), ENT_QUOTES, 'UTF-8') . '</p>';
        foreach ($entries as $entry) {
            $quote = self::quoteContent($entry['content'], $entry['outbound'] ?? false);
            if ($quote === '') {
                continue;
            }
            $html .= sprintf(
                '<p><small>%s</small></p><blockquote>%s</blockquote>',
                htmlspecialchars(sprintf(
                    __('On %1$s, %2$s wrote:', 'superpowers'),
                    $entry['date'],
                    $entry['author'],
                ), ENT_QUOTES, 'UTF-8'),
                $quote,
            );
        }
        return $html;
    }

    /**
     * @param list<int|string> $selected_ids
     */
    public static function validateSelectedAttachments(Ticket $ticket, array $selected_ids): void
    {
        self::selectedAttachments($ticket, $selected_ids);
    }

    /**
     * @param list<int|string> $selected_ids
     * @return array<int, array{id:int, filename:string, mime:string}>
     */
    private static function selectedAttachments(Ticket $ticket, array $selected_ids): array
    {
        $ids = [];
        foreach ($selected_ids as $selected_id) {
            $id = filter_var($selected_id, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                throw new InvalidArgumentException('A selected history attachment is no longer available.');
            }
            $ids[$id] = $id;
        }
        $files = self::files((int) $ticket->getField('id'), array_values($ids));
        $selected = [];
        foreach ($ids as $id) {
            $file = $files[$id] ?? throw new InvalidArgumentException('A selected history attachment is no longer available.');
            $selected[$id] = ['id' => $id, 'filename' => $file['filename'], 'mime' => $file['mime']];
        }
        return $selected;
    }

    public static function appendToMessage(string $body_html, string $history_html): string
    {
        return $history_html === '' ? $body_html : $body_html . '<hr>' . $history_html;
    }

    private static function documentPath(string $filepath): ?string
    {
        $documents_root = realpath(GLPI_DOC_DIR);
        $path = $documents_root === false ? false : realpath($documents_root . '/' . $filepath);
        if ($path === false || !is_file($path) || !str_starts_with($path, $documents_root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $path;
    }

    private static function userDisplayName(int $users_id): string
    {
        if ($users_id <= 0) {
            return __('Unknown', 'superpowers');
        }
        $user = new User();
        return $user->getFromDB($users_id) ? (string) $user->getFriendlyName() : __('Unknown', 'superpowers');
    }
}
