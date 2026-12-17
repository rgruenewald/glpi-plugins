# Agent Notifications

[Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-DE) · [GLPI Superpowers](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN)

Agent Notifications uses GLPI’s queue to send a subject and a ticket link without ticket text or attachments. It never delivers Ticketmailer messages.

**Notifications start off.** Check GLPI email settings and queue processing. Open **Setup → Plugins → GLPI Superpowers** with configuration update permission. **Agent Notifications**: Active Ticket mail rules for `new`, `add_followup` or `assign_user` block notifications, even if recipients differ. Review the listed rule IDs. If a rule is needed, leave notifications off in the plugin. The plugin never changes rules. Later conflicts also pause notifications.

Open the **Agent notifications** tile. Select only central profiles authorized for incoming tickets. Wait for **Saved**, then turn on the module using the tile switch. Reload open pages and restart long-lived workers.

## Who receives notifications?

- New tickets and public external replies to tickets without assigned users go to the selected profiles in the entity.
- External replies to assigned tickets go to the assigned users with notifications enabled.
- Only newly assigned users receive assignment notices.

You do not receive notices for your own actions. Staff replies, private notes and suppressed events do not trigger notifications.

In **Preferences → Ticket notifications**, adjust all three options per entity. All three are initially selected. Child entities inherit the nearest override. Each row identifies your own setting, an inherited setting or the default. The parent name appears only if you have access. Changes take effect immediately. **Reset** removes your override and restores the inherited setting or the default.

Test with a synthetic ticket and an isolated queue. Check recipients and language for a new ticket. Deactivation retains settings and preferences. Uninstalling GLPI Superpowers deletes both. Messages already queued stay queued.
