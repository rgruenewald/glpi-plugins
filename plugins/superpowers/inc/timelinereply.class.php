<?php

final class PluginSuperpowersTimelineReply
{
    public function renderForm(Ticket $ticket, bool $inline = true): string
    {
        return PluginSuperpowersTimelineAction::renderReply($ticket, $inline);
    }
}
