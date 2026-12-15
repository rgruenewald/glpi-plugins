<?php
/** Shared irreversible delivery boundary for replies and new outbound tickets. */
class PluginTicketmailerSendservice
{
    private static ?ITILSolution $activeSolution = null;

    public static function isSolutionUpdate(Ticket $ticket): bool
    {
        if (self::$activeSolution === null) {
            return false;
        }
        // GLPI recursively updates duplicate tickets with just id and status,
        // losing both _trigger and _disablenotif inside ITILSolution::add().
        return ($ticket->input['_trigger'] ?? null) === self::$activeSolution
            || in_array((int) ($ticket->input['status'] ?? 0), [Ticket::SOLVED, Ticket::CLOSED], true);
    }

    public static function prepareLinkedSolution(ITILSolution $record): void
    {
        if (self::$activeSolution !== null && !empty($record->input['_linked_ticket'])
            && ($record->input['itemtype'] ?? null) === Ticket::class) {
            $record->input['_disable_auto_assign'] = true;
            $record->input['_disablenotif'] = true;
        }
    }

    // ITILSolution owns the parent status, duplicate propagation and approval lifecycle.
    public static function applyStatus(Ticket $ticket, int $expected, int $target, ?string $solution): bool
    {
        $id = (int) $ticket->getField('id');
        if (!$ticket->getFromDB($id) || (int) $ticket->getField('status') !== $expected
            || !PluginTicketmailerTimeline::canChangeStatus($ticket, $target)) {
            return false;
        }
        if ($target === Ticket::SOLVED && $solution !== null) {
            $input = ['itemtype' => Ticket::class, 'items_id' => $id, 'content' => PluginTicketmailerTimeline::sanitizeHtml($solution),
                'solutiontypes_id' => 0, '_disablenotif' => true, '_disable_auto_assign' => true];
            $record = new ITILSolution();
            if (!$record->can(-1, CREATE, $input)) {
                return false;
            }
            self::$activeSolution = $record;
            try {
                return $record->add($input) && $ticket->getFromDB($id)
                    && in_array((int) $ticket->getField('status'), [Ticket::SOLVED, Ticket::CLOSED], true);
            } finally {
                self::$activeSolution = null;
            }
        }
        return $ticket->update(['id' => $id, 'status' => $target, '_disablenotif' => 1])
            && $ticket->getFromDB($id) && (int) $ticket->getField('status') === $target;
    }

    public static function deliver(Ticket $ticket, array $payload, array $audit_attachments, array $audit_inline,
        bool $mailbox_override, array $mailbox_matches, bool $new_conversation, int $requesttypes_id,
        bool $set_waiting, bool $set_solved, ?array $proactive_context = null, ?int $expected_status = null,
        ?string $solution = null, bool $assigned = false): array
    {
        if (!$ticket->getFromDB((int) $ticket->getField('id')) || !PluginTicketmailerConfig::canSendOnTicket($ticket)) {
            throw new InvalidArgumentException(__('Not allowed.', 'ticketmailer'));
        }
        if (PluginTicketmailerRecipients::exceedsLimit($payload['to'], $payload['cc'], $payload['bcc'])) {
            throw new InvalidArgumentException(PluginTicketmailerRecipients::limitMessage());
        }
        PluginTicketmailerTimeline::validateSubmission($ticket,
            $expected_status ?? (int) $ticket->getField('status'), $set_waiting, $set_solved);
        if ($assigned && ($set_waiting || $set_solved || !PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::ASSIGNED))) {
            throw new InvalidArgumentException(__('GLPI does not allow the selected ticket status change.', 'ticketmailer'));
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
            $new_conversation,
        );
        
        if (!$log_id) { throw new RuntimeException('Could not persist audit intent; no email was sent.'); }
        if ($proactive_context !== null) {
            PluginTicketmailerProactive::saveState($proactive_context, ['phase'=>'sending', 'tickets_id'=>$tickets_id, 'log_id'=>$log_id]);
        }
        $result = PluginTicketmailerMailer::send($payload);
        PluginTicketmailerAudit::markSmtpResult(
            $log_id,
            $result['status'],
            $result['error'],
            $result['msg_id'],
        );
        
        if ($proactive_context !== null) {
            PluginTicketmailerProactive::saveState($proactive_context, ['phase'=>$result['status'], 'tickets_id'=>$tickets_id, 'log_id'=>$log_id]);
        }
        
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
                'requesttypes_id' => $requesttypes_id,
                'new_conversation' => $new_conversation,
            ]);
            if ($timeline['ok']) {
                PluginTicketmailerAudit::markTimelineResult(
                    $log_id,
                    'recorded',
                    $timeline['followups_id'],
                    null,
                );
                $timeline_recorded = true;
                $followups_id = (int) $timeline['followups_id'];
                if ($set_waiting || $set_solved || $assigned) {
                    $target = $assigned ? Ticket::ASSIGNED : ($set_solved ? Ticket::SOLVED : Ticket::WAITING);
                    $status_updated = self::applyStatus($ticket, $original_status, $target, $solution);
                    if (!$status_updated) {
                        Session::addMessageAfterRedirect(
                            __('The email was sent, but the ticket status could not be changed. Check the current ticket status. Do not send the email again.', 'ticketmailer'),
                            false, ERROR,
                        );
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
        
        return ['log_id'=>$log_id, 'timeline_recorded'=>$timeline_recorded, 'followups_id'=>$followups_id, 'status'=>$result['status']];
    }
}
