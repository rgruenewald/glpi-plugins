<?php

use Glpi\Application\View\TemplateRenderer;

/**
 * inc/log_tab.class.php — the "Ticket Email Client" tab that
 * lists audit log entries for the current ticket,
 * newest first (spec § A12). Links to the full
 * read-only detail view (front/log_entry.php).
 */
class PluginTicketmailerLogTab extends CommonGLPI
{
    // Inherit CommonGLPI::$rightname. Ticket-read ACL is checked explicitly below.

    public static function getTypeName($nb = 0): string
    {
        return __('Email delivery log', 'ticketmailer');
    }

    public static function canView(): bool
    {
        $ticket = self::getCurrentTicket();
        return $ticket instanceof Ticket && self::canReadTicket($ticket);
    }

    public static function isVisible(string $itemtype, int $items_id): bool
    {
        if ($itemtype !== 'Ticket') {
            return false;
        }
        $ticket = new Ticket();
        return $ticket->getFromDB($items_id) && self::canReadTicket($ticket);
    }

    public static function canReadTicket(Ticket $ticket): bool
    {
        return Session::haveAccessToEntity((int) $ticket->getField('entities_id')) && $ticket->canViewItem();
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string|array
    {
        if (!($item instanceof Ticket) || !self::isVisible($item::class, (int) $item->getField('id'))) {
            return '';
        }
        return self::createTabEntry(
            self::getTypeName(2),
            icon: 'ti ti-mail',
        );
    }

    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0,
    ): bool {
        if (!($item instanceof Ticket) || !self::isVisible($item::class, (int) $item->getField('id'))) {
            return false;
        }
        $tickets_id = (int) $item->getField('id');
        $log_id = (int) ($_REQUEST['log_id'] ?? 0);
        if ($log_id > 0) {
            $entry = PluginTicketmailerAudit::find($log_id);
            if ($entry !== null && (int) $entry['tickets_id'] === $tickets_id) {
                $ticketmailer_embedded = true;
                require __DIR__ . '/../front/log_entry.php';
                return true;
            }
        }
        self::displayList($tickets_id, Ticket::getFormURLWithID($tickets_id)
            . '&forcetab=PluginTicketmailerLogTab$1&tab_params[log_id]=');
        return true;
    }

    public static function displayList(int $tickets_id, string $detail_url): void
    {
        $entries = [];
        foreach (PluginTicketmailerAudit::listForTicket($tickets_id) as $row) {
            $entries[] = [
                'url' => $detail_url . (int) $row['id'],
                'subject' => $row['subject'],
                'time' => Html::convDateTime($row['sent_at']),
                'to' => count(PluginTicketmailerAudit::decodeJson($row['recipients_to'])),
                'cc' => count(PluginTicketmailerAudit::decodeJson($row['recipients_cc'])),
                'bcc' => count(PluginTicketmailerAudit::decodeJson($row['recipients_bcc'])),
                'outcome' => self::outcome($row['status'], $row['timeline_status'] ?? 'pending'),
            ];
        }
        echo TemplateRenderer::getInstance()->render('@ticketmailer/log_entry.html.twig', [
            'entries' => $entries,
            'tickets_id' => $tickets_id,
        ]);
    }

    /** @return array{smtp:string,timeline:string,tone:string,message:string} */
    public static function outcome(string $status, string $timeline): array
    {
        // SMTP failure leaves the timeline pending in storage, but no followup will run.
        if ($status === 'failed') {
            return [
                'smtp' => __('Failed', 'ticketmailer'),
                'timeline' => __('Not recorded', 'ticketmailer'),
                'tone' => 'danger',
                'message' => __('Unable to send email.', 'ticketmailer'),
            ];
        }
        if ($status !== 'sent') {
            return [
                'smtp' => __('Unconfirmed', 'ticketmailer'),
                'timeline' => __('Pending', 'ticketmailer'),
                'tone' => 'warning',
                'message' => __('Sending is not confirmed. Check the log before trying again.', 'ticketmailer'),
            ];
        }
        return ['smtp' => __('Sent', 'ticketmailer')] + match ($timeline) {
            'recorded' => [
                'timeline' => __('Recorded', 'ticketmailer'),
                'tone' => 'success',
                'message' => __('The mail server accepted the email. The timeline entry was recorded.', 'ticketmailer'),
            ],
            'failed' => [
                'timeline' => __('Failed', 'ticketmailer'),
                'tone' => 'danger',
                'message' => __('The mail server accepted the email, but the timeline entry is incomplete. Do not send again. Check the ticket timeline.', 'ticketmailer'),
            ],
            default => [
                'timeline' => __('Pending', 'ticketmailer'),
                'tone' => 'warning',
                'message' => __('The mail server accepted the email. The timeline entry is still pending. Do not send again.', 'ticketmailer'),
            ],
        };
    }

    private static function getCurrentTicket(): ?Ticket
    {
        $items_id = (int) ($_GET['id'] ?? 0);
        if ($items_id <= 0) {
            return null;
        }
        $ticket = new Ticket();
        return $ticket->getFromDB($items_id) ? $ticket : null;
    }
}
