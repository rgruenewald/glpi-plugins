<?php
/** SMTP acceptance, documentation and a requested status change can fail independently. */
final readonly class PluginSuperpowersDeliveryresult
{
    public function __construct(
        public int $ticketId,
        public bool $ticketCreated,
        public int $logId,
        public string $status,
        public bool $timelineRecorded,
        public int $followupId,
        public ?bool $statusUpdated,
    ) {}

    public function report(): void
    {
        if ($this->statusUpdated === false) {
            Session::addMessageAfterRedirect(
                __('The email was sent, but the ticket status could not be changed. Check the current ticket status. Do not send the email again.', 'superpowers'),
                false, ERROR,
            );
        }
        if ($this->ticketCreated) {
            $message = match (true) {
                $this->timelineRecorded => __('Ticket #%d created. Email sent.', 'superpowers'),
                $this->status === 'sent' => __('Ticket #%d created. Email sent, but the timeline is incomplete. Do not send again.', 'superpowers'),
                default => __('Ticket #%d created. Email could not be sent.', 'superpowers'),
            };
            Session::addMessageAfterRedirect(sprintf($message, $this->ticketId), false, $this->timelineRecorded ? INFO : ERROR);
        }
    }
}
