<?php
/** Native status changes after successful email delivery and documentation. */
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

    private static function solutionInput(Ticket $ticket, string $body): array
    {
        return [
            'itemtype' => Ticket::class,
            'items_id' => (int) $ticket->getField('id'),
            'content' => PluginTicketmailerTimeline::sanitizeHtml($body),
            'solutiontypes_id' => 0,
            '_disablenotif' => true,
            '_disable_auto_assign' => true,
        ];
    }

    public static function canAddSolution(Ticket $ticket, string $body): bool
    {
        $input = self::solutionInput($ticket, $body);
        return (new ITILSolution())->can(-1, CREATE, $input);
    }

    // ITILSolution owns the parent status, duplicate propagation and approval lifecycle.
    public static function applyStatus(Ticket $ticket, int $expected, int $target, ?string $solution): bool
    {
        $id = (int) $ticket->getField('id');
        if (!$ticket->getFromDB($id) || (int) $ticket->getField('status') !== $expected
            || !PluginTicketmailerTimeline::canChangeStatus($ticket, $target)) {
            return false;
        }
        if ($target === Ticket::SOLVED) {
            if ($solution === null) {
                return false;
            }
            $input = self::solutionInput($ticket, $solution);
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
}
