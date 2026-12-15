<?php

use Glpi\Application\View\TemplateRenderer;

/** All fields are assembled server-side. Never merge raw request data into the view. */
final class PluginTicketmailerComposeform
{
    public static function reply(Ticket $ticket, array $values): string
    {
        $preferences = PluginTicketmailerConfig::interfaceSettings();
        $unified = PluginTicketmailerConfig::unifiedReplies();
        $waiting = PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::WAITING);
        $solved = PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::SOLVED);
        $assigned = $unified && PluginTicketmailerTimeline::canChangeStatus($ticket, Ticket::ASSIGNED);
        return self::render([
            'ticket' => $ticket,
            'tickets_id' => (int) $ticket->getField('id'),
            'expected_status' => (int) $ticket->getField('status'),
            'unified_replies' => $unified,
            'can_assign_status' => $assigned,
            'can_set_waiting' => $waiting,
            'can_set_solved' => $solved,
            'set_assigned' => $assigned && !empty($values['set_assigned']),
            'set_waiting' => $waiting && !empty($values['set_waiting']),
            'set_solved' => $solved && !empty($values['set_solved']),
            'show_answer_templates' => $preferences['show_answer_templates'],
            'show_followup_source' => $preferences['show_followup_source'],
            'native_followup_form' => PluginTicketmailerTimelineAction::nativeFollowupForm($ticket),
            'history_attachments' => PluginTicketmailerHistory::availableAttachments($ticket),
            'followup_template_dropdown' => $preferences['show_answer_templates'] ? PluginTicketmailerTimelineAction::followupTemplateDropdown() : '',
            'solution_template_dropdown' => $preferences['show_solution_templates'] ? PluginTicketmailerTimelineAction::solutionTemplateDropdown() : '',
            'note_solution_template_dropdown' => $preferences['show_solution_templates'] ? PluginTicketmailerTimelineAction::solutionTemplateDropdown() : '',
            'followup_source_dropdown' => $preferences['show_followup_source'] ? PluginTicketmailerTimelineAction::followupSourceDropdown($values['requesttypes_id'] ?? null) : '',
            'followup_template_url' => PluginTicketmailerTimelineAction::followupTemplateUrl(),
            'solution_template_url' => PluginTicketmailerTimelineAction::solutionTemplateUrl(),
        ] + $values);
    }

    public static function newEmail(array $context, array $details, array $values = []): void
    {
        $title = PluginTicketmailerCreation::exclusive() ? __('Create ticket') : __('New email', 'ticketmailer');
        Html::header($title, $_SERVER['PHP_SELF'], 'helpdesk', 'PluginTicketmailerProactive');
        echo '<h1>' . htmlescape($title) . '</h1>';
        echo self::render([
            'editor_id' => 'ticketmailer-new-body',
            'proactive' => true,
            'new_conversation' => true,
            'compose_token' => $context['token'],
            'sender_options' => PluginTicketmailerProactive::senderOptions(),
            'sender_entity' => (int) $context['entities_id'],
            'ticket_details' => $details,
            'details_url' => PluginTicketmailerConfig::getWebDir() . '/ajax/ticket_details.php',
            'user_autocomplete_show_email' => false,
        ] + $values);
        Html::footer();
    }

    private static function render(array $values): string
    {
        $web = PluginTicketmailerConfig::getWebDir();
        $limit = PluginTicketmailerConfig::uploadMaxSizeLabel();
        return TemplateRenderer::getInstance()->render('@ticketmailer/compose.html.twig', [
            'attachment_max' => $limit,
            'upload_max_size_label' => $limit,
            'body_editor' => self::editor($values['body_html'] ?? '', $values['editor_id']),
            'csrf_token' => Session::getNewCSRFToken(),
            'ajax_csrf' => Session::getNewCSRFToken(true),
            'send_url' => $web . '/front/send.php',
            'upload_url' => $web . '/ajax/upload.php',
            'image_url' => $web . '/ajax/upload_image.php',
            'validate_url' => $web . '/ajax/validate_recipients.php',
            'user_autocomplete_url' => $web . '/ajax/autocomplete_users.php',
        ] + $values);
    }

    private static function editor(string $value, string $editor_id): string
    {
        return Html::textarea([
            'name' => 'body_html',
            'value' => $value,
            'editor_id' => $editor_id,
            'enable_richtext' => true,
            'enable_images' => true,
            'enable_fileupload' => false,
            'rows' => 14,
            'display' => false,
        ]);
    }
}
