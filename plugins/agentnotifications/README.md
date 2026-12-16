# Agent Notifications

[English handbook](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-EN) · [Deutsches Handbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-DE)

Independent plugin for **GLPI 12.0.x**. Notifications start **off**. GLPI queues a localized subject and a ticket link, without ticket text or attachments.

For a **fresh install**, extract `agentnotifications/` under GLPI's `plugins/`. From the GLPI root as the web server user, replace ADMIN with a GLPI administrator login:

    php bin/console plugin:install agentnotifications --username=ADMIN
    php bin/console plugin:activate agentnotifications

For an existing deployment, back up files and data and plan an offline transition first. Never uninstall to upgrade. The plugin reuses `glpi_plugin_agentnotifications_preferences` directly. It does not import from other tables or stop other senders.

Enable GLPI email and queue processing. In **Setup → Plugins → Agent Notifications**, select central profiles authorized to receive incoming tickets, then enable notifications. Configuration update permission is required. Active Ticket mail rules for `new`, `add_followup` or `assign_user` block notifications. The plugin never changes rules. If a rule is needed, leave the plugin's notifications off.

New tickets and public external replies to unassigned tickets go to selected profiles in the entity. Replies to assigned tickets go to the assignees. Assignment notices go only to newly assigned users. Personal preferences inherit by entity. Deactivation retains settings and preferences; uninstall deletes both. Already queued messages remain queued.
