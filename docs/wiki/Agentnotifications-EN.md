# Agent Notifications

[Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-DE) · [All plugins](https://github.com/rgruenewald/glpi-superpowers/wiki/Home)

Agent Notifications sends email through the GLPI 12.0.x queue. Each message contains a subject and a ticket link, without ticket text or attachments.

## Install and enable

**For an existing deployment, back up files and data and plan an offline transition first.** Do not uninstall to upgrade. Agent Notifications reuses `glpi_plugin_agentnotifications_preferences` directly. It does not import from other tables or stop other senders.

For a fresh install, extract `agentnotifications/` under `plugins/`. From the GLPI root as the web server user, replace ADMIN with a GLPI administrator login:

    php bin/console plugin:install agentnotifications --username=ADMIN
    php bin/console plugin:activate agentnotifications

**Notifications start off.** Check GLPI email settings and queue processing. Open **Setup → Plugins → Agent Notifications** with configuration update permission.

Active Ticket mail rules for `new`, `add_followup` or `assign_user` block notifications, even if recipients differ. Review the listed rule IDs. If a rule is needed, leave notifications off in the plugin. The plugin never changes rules. Later conflicts also pause notifications.

Select only central profiles authorized for incoming tickets. Enable notifications and save. Reload open pages and restart long-lived workers.

## Who receives notifications?

- New tickets and public external replies to tickets without assigned users go to the selected profiles in the entity.
- External replies to assigned tickets go to the assigned users with notifications enabled.
- Only newly assigned users receive assignment notices.

You do not receive notices for your own actions. Staff replies, private notes and suppressed events do not trigger notifications.

In **Preferences → Ticket notifications**, adjust all three options per entity. All three are initially selected. Child entities inherit the nearest override. **Restore inheritance** removes your override for that entity.

Test with a synthetic ticket and an isolated queue. Check recipients and language for `agentnotifications_new`. Deactivation retains settings and preferences. Uninstall deletes both. Messages already queued stay queued.
