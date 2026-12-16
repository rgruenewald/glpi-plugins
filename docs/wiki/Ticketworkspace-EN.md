# Ticket Workspace

[Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-DE) · [All plugins](https://github.com/rgruenewald/glpi-superpowers/wiki/Home)

Ticket Workspace works independently on GLPI 12.0.x. It requires the central interface and permission to view tickets. Select central agent profiles for shortcuts, landing and ticket details. **All modules are off on a new installation.**

## Install and try one module

Back up the database and plugin files. Place the extracted ticketworkspace directory under GLPI’s plugins directory. Check that `plugins/ticketworkspace/setup.php` exists. From the GLPI root, run as the web server user, replacing ADMIN with a GLPI administrator login:

    php bin/console plugin:install ticketworkspace --username=ADMIN
    php bin/console plugin:activate ticketworkspace

Open **Setup → Plugins → Ticket Workspace** with permission to update configuration. Enable Navigation, save and reload GLPI. In the central interface, click the logo: the ticket list should open. Restart long-running workers after configuration changes.

## Choose what changes

- **Navigation:** Selected central agent profiles also get shortcuts. Enable the separate landing option to open tickets instead of the dashboard once per session. Direct links with query parameters are preserved.
- **Ticket overview:** Expand or collapse groups of saved searches. Groups start expanded and the browser remembers collapsed groups. Search all tickets or filter the current view, reset filters, select entities and refresh idle results. If Ticket Workspace cannot read the search form, use GLPI’s filters.
- **Ticket details:** Agents use **Ticket options** to switch between GLPI tabs. If Ticket Workspace cannot identify the tabs, GLPI’s navigation stays visible. Use the timeline for replies, tasks and documents. The menu does not duplicate Ticketmailer actions.

### Group saved ticket searches

Enter JSON under **Saved ticket searches**. Replace the example IDs with local search IDs, using each in only one group. Zero as the landing value means the native ticket list. Use group names suitable for all central ticket viewers. GLPI still controls access to searches and entities.

    {"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}

## Remove the plugin

Deactivate Ticket Workspace to keep its configuration. Uninstalling deletes its settings, not GLPI’s saved searches.
