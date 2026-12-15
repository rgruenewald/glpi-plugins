<?php
/** Native ticket changes, with a transaction only for a public entry without email. */
final class PluginTicketmailerTicketupdate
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

    public static function save(Ticket $ticket, PluginTicketmailerSubmission $submission, array $action,
        string $body_html, array $uploaded_attachments): ?string
    {
        global $DB;
        if ($submission->action !== PluginTicketmailerSubmission::SAVE || $submission->expectedStatus === null) {
            throw new LogicException('Expected a public entry on an existing ticket.');
        }
        $tickets_id = (int) $ticket->getField('id');
        $expected = $submission->expectedStatus;
        $target = $submission->target;
        PluginTicketmailerActionstate::saveState($action, ['phase' => 'saving', 'tickets_id' => $tickets_id]);
        $DB->beginTransaction();
        try {
            $submission->validate($ticket);
            if ($uploaded_attachments) {
                PluginTicketmailerHistory::attachOutboundDocuments($ticket, $uploaded_attachments, true);
            }
            if ($target === Ticket::SOLVED) {
                $ok = self::applyStatus($ticket, $expected, $target, $submission->solution);
            } else {
                $followup = new ITILFollowup();
                $ok = (bool) $followup->add(PluginTicketmailerTimeline::preserveStatus([
                    'itemtype' => Ticket::class, 'items_id' => $tickets_id, 'users_id' => (int) Session::getLoginUserID(),
                    'content' => PluginTicketmailerTimeline::sanitizeHtml($body_html), 'is_private' => 0,
                    'requesttypes_id' => $submission->requestType, '_disablenotif' => 1,
                ]));
                if ($ok && $target !== null) {
                    $ok = self::applyStatus($ticket, $expected, $target, null);
                }
            }
            if (!$ok) {
                throw new RuntimeException('Ticket update rejected.');
            }
        } catch (Throwable $failure) {
            $DB->rollBack();
            PluginTicketmailerActionstate::saveState($action, ['phase' => 'open', 'tickets_id' => $tickets_id]);
            return $failure instanceof InvalidArgumentException ? $failure->getMessage()
                : __('Save incomplete. Check the ticket before trying again.', 'ticketmailer');
        }
        $DB->commit();
        PluginTicketmailerActionstate::saveState($action, ['phase' => 'saved', 'tickets_id' => $tickets_id]);
        return null;
    }
}
