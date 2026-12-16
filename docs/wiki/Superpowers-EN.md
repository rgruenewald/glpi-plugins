# GLPI Superpowers

[Deutsch](https://github.com/rgruenewald/glpi-plugins/wiki/Superpowers-DE) · [All plugins](https://github.com/rgruenewald/glpi-plugins/wiki/Home)

Superpowers adds five optional modules to GLPI 12.0.x. You can use them without Ticketmailer. **All modules are off on a new installation.**

## Install and try one module

Back up the database and plugin files. Place the extracted superpowers directory under GLPI’s plugins directory. Check that `plugins/superpowers/setup.php` exists. From the GLPI root, run as the web server user, replacing ADMIN with a GLPI administrator login:

    php bin/console plugin:install superpowers --username=ADMIN
    php bin/console plugin:activate superpowers

Open **Setup → Plugins → GLPI Superpowers** with permission to update configuration. Enable Navigation, save and reload GLPI. In the central interface, click the logo: the ticket list should open. Restart long-running workers after configuration changes.

## Choose what changes

- **Navigation:** Selected central agent profiles also get shortcuts. Enable the separate landing option to open tickets instead of the dashboard once per session. Direct links with query parameters are preserved.
- **Ticket overview:** Expand or collapse groups of saved searches. Groups start expanded and the browser remembers collapsed groups. Search all tickets or filter the current view, reset filters, select entities and refresh idle results. If Superpowers cannot read the search form, use GLPI’s filters.
- **Ticket details:** Agents use **Ticket options** to switch between GLPI tabs. If Superpowers cannot identify the tabs, GLPI’s navigation stays visible. Use the timeline for replies, tasks and documents. The menu does not duplicate Ticketmailer actions.
- **Knowledge base:** In reading mode, an article with its own H1 does not need a duplicate heading. Update information moves below the article.
- **Agent notifications:** Read the rule checks below before enabling this module.

### Group saved ticket searches

Enter JSON under **Saved ticket searches**. Replace the example IDs with local search IDs, using each in only one group. Zero as the landing value means the native ticket list. Use group names suitable for all central ticket viewers. GLPI still controls access to searches and entities.

    {"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}

## Agent notifications

Enable GLPI email notifications and queue processing first. Select at least one central agent profile authorized to see incoming tickets. **Any active Ticket email rule for `new`, `add_followup` or `assign_user` blocks this module**, including default rules even with different recipients. Review the displayed IDs. If a rule is needed, keep the module off. Superpowers does not rewrite rules. New conflicts pause notifications but do not cancel queued mail.

- New tickets and public external replies without assignees notify agents in the entity. Replies to assigned tickets go to the assignees.
- Assignment notices go only to newly assigned users. Own changes, staff replies, private notes and suppressed followups are excluded.
- Under **Preferences → Ticket notifications**, choose each event per entity. All start on. Child entities inherit the closest setting. Restore inheritance to remove a local override.

Test with synthetic tickets in an isolated queue. Look for events beginning with `superpowers_` and a ticket link, not the ticket body. For missing mail, check module state, profiles, entity preferences, rule IDs and queue processing.

## Maintenance and migration

Deactivate to retain settings. Uninstalling deletes settings and personal preferences. Active ticketboard or agentnotifications plugins pause the corresponding modules. For migration, follow the [offline switch and rollback instructions](https://github.com/rgruenewald/glpi-plugins/blob/main/plugins/superpowers/README.md#offline-transition-from-ticketboard-and-agentnotifications). Back up and test restore, drain the queue, stop traffic and workers, and keep the original plugins installed. The offline flag does not stop traffic. Verify both plugin states and test before reopening. Do not replay old events.
