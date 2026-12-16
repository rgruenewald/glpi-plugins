<?php
/** One validated choice of action and target status, independent of the form's checkboxes. */
final readonly class PluginSuperpowersSubmission
{
    public const REPLY = 'reply';
    public const CREATE = 'create';

    private function __construct(
        public string $action,
        public ?int $expectedStatus,
        public ?int $target,
        public ?string $solution,
        public int $requestType,
        public bool $newConversation,
    ) {}

    public static function fromPost(array $post, bool $creating): self
    {
        // Never reinterpret a stale public-save form as permission to send.
        if (($post['reply_action'] ?? 'send') !== 'send') {
            throw new InvalidArgumentException(__('Not allowed.', 'superpowers'));
        }
        $source = (int) ($post['requesttypes_id'] ?? 0);
        if ($creating) {
            return new self(self::CREATE, null, null, null, $source, false);
        }
        $waiting = !empty($post['set_waiting']);
        $solved = !empty($post['set_solved']);
        $assigned = !empty($post['set_assigned']);
        if ($waiting && $solved) {
            throw new InvalidArgumentException(__('Choose either waiting or solved, not both.', 'superpowers'));
        }
        if ($assigned && ($waiting || $solved)) {
            throw new InvalidArgumentException(__('GLPI does not allow the selected ticket status change.', 'superpowers'));
        }
        $expected = filter_var($post['expected_status'] ?? null, FILTER_VALIDATE_INT);
        return new self(
            self::REPLY,
            $expected === false ? -1 : $expected,
            match (true) {
                $waiting => Ticket::WAITING,
                $solved => Ticket::SOLVED,
                $assigned => Ticket::ASSIGNED,
                default => null,
            },
            $solved ? (string) ($post['body_html'] ?? '') : null,
            $source,
            !empty($post['new_conversation']),
        );
    }

    public function validate(Ticket $ticket): void
    {
        PluginSuperpowersTimeline::validateSubmission(
            $ticket, $this->expectedStatus ?? (int) $ticket->getField('status'),
            $this->target === Ticket::WAITING, $this->target === Ticket::SOLVED,
        );
        if (($this->target === Ticket::ASSIGNED && !PluginSuperpowersTimeline::canChangeStatus($ticket, $this->target))
            || ($this->solution !== null && !PluginSuperpowersTicketupdate::canAddSolution($ticket, $this->solution))) {
            throw new InvalidArgumentException(__('GLPI does not allow the selected ticket status change.', 'superpowers'));
        }
    }
}
