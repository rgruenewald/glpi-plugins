<?php
/** Shared irreversible delivery boundary for replies and new outbound tickets. */
class PluginTicketmailerSendservice
{
    public static function deliver(Ticket $ticket, PluginTicketmailerSubmission $submission, array $action,
        array $payload, bool $mailbox_override, array $mailbox_matches): PluginTicketmailerDeliveryresult
    {
        if (!PluginTicketmailerRecipients::hasAny($payload['to'], $payload['cc'], $payload['bcc'])) {
            throw new InvalidArgumentException(__('At least one recipient is required (To, CC, or BCC).', 'ticketmailer'));
        }
        if (!$ticket->getFromDB((int) $ticket->getField('id')) || !PluginTicketmailerConfig::canSendOnTicket($ticket)) {
            throw new InvalidArgumentException(__('Not allowed.', 'ticketmailer'));
        }
        if (PluginTicketmailerRecipients::exceedsLimit($payload['to'], $payload['cc'], $payload['bcc'])) {
            throw new InvalidArgumentException(PluginTicketmailerRecipients::limitMessage());
        }
        $submission->validate($ticket);
        // Audit descriptors omit absolute paths.
        $audit_attachments = [];
        foreach ($payload['attachments'] as $a) {
            $audit_attachments[] = [
                'id'       => $a['id'],
                'stored'   => $a['stored'],
                'filename' => $a['filename'],
                'mime'     => $a['mime'],
                'source_documents_id' => $a['source_documents_id'] ?? null,
            ];
        }
        $audit_inline = [];
        foreach ($payload['inline_images'] as $i) {
            $audit_inline[] = [
                'id'     => $i['id'],
                'stored' => $i['stored'],
                'cid'    => $i['cid'],
                'mime'   => $i['mime'],
            ];
        }
        $tickets_id = (int) $ticket->getField('id');
        $original_status = (int) $ticket->getField('status');
        $subject = $payload['subject'];
        $recipients_to = $payload['to'];
        $recipients_cc = $payload['cc'];
        $recipients_bcc = $payload['bcc'];
        $log_id = PluginTicketmailerAudit::createIntent(
            $tickets_id,
            (int) Session::getLoginUserID(),
            $subject,
            $payload['body_html'],
            $payload['body_text'],
            $recipients_to,
            $recipients_cc,
            $recipients_bcc,
            $audit_attachments,
            $audit_inline,
            $mailbox_override && $mailbox_matches !== [],
            $mailbox_matches,
            $submission->newConversation,
        );

        if (!$log_id) { throw new RuntimeException('Could not persist audit intent; no email was sent.'); }
        PluginTicketmailerActionstate::saveState($action, ['phase'=>'sending', 'tickets_id'=>$tickets_id, 'log_id'=>$log_id]);
        $result = PluginTicketmailerMailer::send($payload);
        PluginTicketmailerAudit::markSmtpResult(
            $log_id,
            $result['status'],
            $result['error'],
            $result['msg_id'],
        );

        PluginTicketmailerActionstate::saveState($action, ['phase'=>$result['status'], 'tickets_id'=>$tickets_id, 'log_id'=>$log_id]);

        $status_updated = null;
        $timeline_recorded = false;
        $followups_id = 0;
        if ($result['status'] === 'sent') {
            $timeline = PluginTicketmailerTimeline::recordOutbound([
                'tickets_id'     => $tickets_id,
                'users_id'       => (int) Session::getLoginUserID(),
                'subject'        => $subject,
                'body_html'      => (string) $payload['body_html'],
                'body_text'      => (string) $payload['body_text'],
                'recipients_to'  => $recipients_to,
                'recipients_cc'  => $recipients_cc,
                'recipients_bcc' => $recipients_bcc,
                'attachments'    => $audit_attachments,
                'log_id'         => $log_id,
                'sent_at'        => date('Y-m-d H:i:s'),
                'from'           => (string) ($payload['from'] ?? ''),
                'requesttypes_id' => $submission->requestType,
                'new_conversation' => $submission->newConversation,
            ]);
            $followups_id = (int) ($timeline['followups_id'] ?? 0);
            if ($timeline['ok']) {
                PluginTicketmailerAudit::markTimelineResult(
                    $log_id,
                    'recorded',
                    $timeline['followups_id'],
                    null,
                );
                $timeline_recorded = true;
                if ($submission->target !== null) {
                    try {
                        $status_updated = PluginTicketmailerTicketupdate::applyStatus(
                            $ticket, $original_status, $submission->target, $submission->solution,
                        );
                    } catch (Throwable) {
                        // The email and followup are durable. Never offer to send again.
                        $status_updated = false;
                    }
                }
            } else {
                PluginTicketmailerAudit::markTimelineResult(
                    $log_id,
                    'failed',
                    $timeline['followups_id'],
                    $timeline['error'],
                );
            }
        } else {
            // A7: SMTP failed — no successful-send followup; timeline_status stays pending.
        }

        return new PluginTicketmailerDeliveryresult(
            $tickets_id, $submission->action === PluginTicketmailerSubmission::CREATE,
            $log_id, $result['status'], $timeline_recorded, $followups_id, $status_updated,
        );
    }
}
