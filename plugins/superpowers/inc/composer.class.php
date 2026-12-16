<?php
/**
 * inc/composer.class.php — build an email payload from
 * the compose form. Produces both HTML and a plain-text
 * alternative (spec § A5). HTML→text extraction lives
 * here per the spec assumption "HTML→text extraction is
 * a server-side concern in composer.class.php".
 */
class PluginSuperpowersComposer
{
    /** Keep raw fields for correction even when one token or the selected action is invalid. */
    public static function readMessage(array $post, int $tickets_id, ?PluginSuperpowersSubmission $submission): array
    {
        $creating = $tickets_id === 0;
        $human_subject = trim((string) ($post['subject'] ?? ''));
        $errors = [];
        $subject_has_unsafe_header_characters = preg_match('/[\x00\r\n]/', $human_subject) === 1;
        $normalized_human_subject = PluginSuperpowersConfig::assembleSubject($human_subject, $tickets_id, true);
        $body_html = (string) ($post['body_html'] ?? '');
        $include_history = !$creating && !empty($post['include_history']);
        $selected_history_attachments = array_values(array_filter(
            (array) ($post['history_attachments'] ?? []),
            static fn (mixed $attachment): bool => is_scalar($attachment),
        ));

        $recipients_to_raw  = (string) ($post['recipients_to']  ?? '');
        $recipients_cc_raw  = (string) ($post['recipients_cc']  ?? '');
        $recipients_bcc_raw = (string) ($post['recipients_bcc'] ?? '');

        $parsed_to  = PluginSuperpowersRecipients::parseRaw($recipients_to_raw);
        $parsed_cc  = PluginSuperpowersRecipients::parseRaw($recipients_cc_raw);
        $parsed_bcc = PluginSuperpowersRecipients::parseRaw($recipients_bcc_raw);

        $recipients_to  = $parsed_to['valid'];
        $recipients_cc  = $parsed_cc['valid'];
        $recipients_bcc = $parsed_bcc['valid'];

        if (PluginSuperpowersRecipients::exceedsLimit($recipients_to, $recipients_cc, $recipients_bcc)) {
            $errors[] = PluginSuperpowersRecipients::limitMessage();
        }
        $requesttypes_id = $submission?->requestType ?? 0;
        if ($requesttypes_id !== 0) {
            $requesttype = new RequestType();
            if (!$requesttype->getFromDB($requesttypes_id)
                || empty($requesttype->fields['is_active'])
                || empty($requesttype->fields['is_itilfollowup'])
            ) {
                $requesttypes_id = null;
                $errors[] = __('Selected follow-up source is unavailable.', 'superpowers');
            }
        }
        if ($normalized_human_subject === '') {
            $errors[] = __('Subject is required.', 'superpowers');
        } elseif ($subject_has_unsafe_header_characters) {
            $errors[] = __('Subject contains invalid characters.', 'superpowers');
        }
        if (trim(strip_tags($body_html)) === '') {
            $errors[] = __('Body is required.', 'superpowers');
        }
        if ($creating && $recipients_to === []) {
            $errors[] = __('At least one To recipient is required.', 'superpowers');
        } elseif (!PluginSuperpowersRecipients::hasAny($recipients_to, $recipients_cc, $recipients_bcc)) {
            $errors[] = __('At least one recipient is required (To, CC, or BCC).', 'superpowers');
        }
        foreach ([
            'to'  => $parsed_to['invalid'],
            'cc'  => $parsed_cc['invalid'],
            'bcc' => $parsed_bcc['invalid'],
        ] as $field => $invalid) {
            if ($invalid !== []) {
                $errors[] = sprintf(
                    __('Field "%1$s" contains an invalid address: %2$s', 'superpowers'),
                    strtoupper($field),
                    implode(', ', $invalid),
                );
            }
        }
        return compact(
            'human_subject', 'normalized_human_subject', 'body_html', 'include_history', 'selected_history_attachments',
            'recipients_to_raw', 'recipients_cc_raw', 'recipients_bcc_raw', 'recipients_to', 'recipients_cc', 'recipients_bcc',
            'requesttypes_id', 'errors',
        );
    }

    /** Bind the confirmation to all submitted recipients and the authorized send context. */
    public static function checkMailbox(array $post, array $message, string $context): array
    {
        $recipients = array_values(array_unique(array_merge(
            $message['recipients_to'], $message['recipients_cc'], $message['recipients_bcc'],
        )));
        $mailbox_matches = PluginSuperpowersMailboxGuard::findMatches($recipients);
        $mailbox_override = PluginSuperpowersMailboxGuard::confirmed($post, $recipients, $mailbox_matches, $context);
        $mailbox_evidence = PluginSuperpowersMailboxGuard::evidence($recipients, $mailbox_matches, $context);
        return compact('mailbox_matches', 'mailbox_override', 'mailbox_evidence');
    }

    /** Resolve descriptors only under the authenticated ticket or temporary upload root. */
    public static function readUploads(array $post, string $upload_root, string $body_html): array
    {
        $uploaded_attachments = [];
        $uploaded_images = [];
        $errors = [];
        $missing_upload = __('An uploaded file is unavailable. Please attach it again.', 'superpowers');
        foreach (['attachments', 'inline_images'] as $field) {
            foreach ((array) ($post[$field] ?? []) as $file) {
                $stored = is_array($file) ? ($file['stored'] ?? $file['path'] ?? null) : null;
                $path = is_string($stored) && preg_match('/^[a-f0-9]{32}(?:\.[a-zA-Z0-9]*)?$/D', $stored)
                    ? PluginSuperpowersHook::safeResolveUnder($upload_root, $stored) : null;
                if ($path === null || !is_file($path) || !is_readable($path) || is_link($upload_root . '/' . $stored)) {
                    $errors[] = $missing_upload;
                    continue;
                }
                $id = substr($stored, 0, 32);
                $descriptor = ['id' => $id, 'stored' => $stored, 'path' => $stored, 'mime' => PluginSuperpowersHook::trustedMime($path)];
                if ($field === 'attachments') {
                    $descriptor['filename'] = is_string($file['filename'] ?? null) ? $file['filename'] : $stored;
                    $uploaded_attachments[] = $descriptor;
                } else {
                    if (!str_ends_with($stored, '.img') || !str_starts_with($descriptor['mime'], 'image/')) {
                        $errors[] = $missing_upload;
                        continue;
                    }
                    $descriptor['cid'] = 'img-' . $id . '@superpowers';
                    $uploaded_images[] = $descriptor;
                }
            }
        }

        // A rejected upload may leave an image reference in the restored editor.
        if (!self::hasAllInlineImages($body_html, $uploaded_images)
            && !in_array($missing_upload, $errors, true)
        ) {
            $errors[] = $missing_upload;
        }
        return [$uploaded_attachments, $uploaded_images, $errors];
    }

    /** HTML parsing decodes character references in src without matching quoted text. */
    public static function hasAllInlineImages(string $html, array $images): bool
    {
        if (stripos($html, '<img') === false) {
            return true;
        }
        $doc = new DOMDocument();
        if (!$doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return false;
        }
        $available = array_column($images, 'cid');
        foreach ($doc->getElementsByTagName('img') as $image) {
            $src = trim($image->getAttribute('src'));
            if (preg_match('/^cid:(img-[a-f0-9]{32}@superpowers)$/iD', $src, $match)
                && !in_array($match[1], $available, true)) {
                return false;
            }
        }
        return true;
    }

    /** Finalize paths only after proactive uploads have moved to the new ticket. */
    public static function prepareDelivery(
        Ticket $ticket,
        PluginSuperpowersSubmission $submission,
        array $message,
        array $attachments,
        array $images,
    ): array {
        $id = (int) $ticket->getField('id');
        $body = $message['body_html'];
        if ($submission->action === PluginSuperpowersSubmission::CREATE) {
            $signature = PluginSuperpowersConfig::contentForTicket($ticket)['signature'];
            if ($signature !== '') {
                $body .= '<div class="superpowers-signature">' . $signature . '</div>';
            }
        } elseif ($message['include_history']) {
            $body = PluginSuperpowersHistory::appendToMessage($body, PluginSuperpowersHistory::render($ticket));
        }
        $resolve = static function (array $file) use ($id): array {
            $file['path'] = GLPI_PLUGIN_DOC_DIR . '/superpowers/' . $id . '/' . $file['stored'];
            return $file;
        };
        return self::build(
            $id,
            (int) Session::getLoginUserID(),
            $message['recipients_to'], $message['recipients_cc'], $message['recipients_bcc'],
            PluginSuperpowersConfig::assembleSubject($message['human_subject'], $id, $submission->newConversation),
            $body,
            array_map($resolve, $attachments),
            array_map($resolve, $images),
        );
    }

    /**
     * @param list<string> $recipients_to
     * @param list<string> $recipients_cc
     * @param list<string> $recipients_bcc
     * @return array<string, mixed>
     */
    public static function build(
        int $tickets_id,
        int $users_id,
        array $recipients_to,
        array $recipients_cc,
        array $recipients_bcc,
        string $subject,
        string $body_html,
        array $attachments = [],
        array $inline_images = [],
    ): array {
        $body_html = strtr(
            $body_html,
            ['\\r\\n' => "\n", '\\n' => "\n", '\\r' => "\n", "\u{00C2}\u{00A0}" => "\u{00A0}"],
        );
        $ticket = new Ticket();
        if (!$ticket->getFromDB($tickets_id)) {
            throw new InvalidArgumentException(__('Ticket could not be loaded.', 'superpowers'));
        }
        $entities_id = (int) $ticket->getField('entities_id');
        $sender = Config::getEmailSender($entities_id);
        $from_email = (string) ($sender['email'] ?? '');
        $from_name = (string) ($sender['name'] ?? '');
        if (!filter_var($from_email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(__('No valid sender is configured for the ticket entity.', 'superpowers'));
        }

        return [
            'from'        => $from_email,
            'from_name'   => $from_name,
            'to'          => $recipients_to,
            'cc'          => $recipients_cc,
            'bcc'         => $recipients_bcc,
            'subject'     => $subject,
            'body_html'   => $body_html,
            'body_text'   => self::htmlToText($body_html),
            'is_html'     => true,
            'attachments' => $attachments,
            'inline_images' => $inline_images,
        ];
    }

    /**
     * Best-effort HTML → plain text conversion. Strips
     * tags, decodes common entities, normalises
     * whitespace. Good enough for an AltBody; not a
     * full HTML renderer.
     */
    public static function htmlToText(string $html): string
    {
        $text = preg_replace(
            '/<style\b[^>]*>.*?<\/style>/is',
            '',
            $html,
        ) ?? $html;
        $text = preg_replace(
            '/<script\b[^>]*>.*?<\/script>/is',
            '',
            $text,
        ) ?? $text;
        // Block-level closing tags get a newline.
        $text = preg_replace(
            '/<\/(p|div|br|tr|li|h[1-6])>/i',
            "\n",
            $text,
        ) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode(
            $text,
            ENT_QUOTES | ENT_HTML5,
            'UTF-8',
        );
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        return trim($text);
    }
}
