# Ticket Workspace

[Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-DE) · [GLPI Superpowers](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN)

Open **Setup → Plugins → GLPI Superpowers** with configuration update permission. Enable **Ticket Workspace** and select the features you need. Save, reload open pages and restart long-lived workers.

The central interface and ticket view rights are required. Select central agent profiles for ticket details. Configure the logo and landing page under [Navigation](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN).

## Ticket views

- **Ticket overview:** Expand or collapse groups of saved searches. Groups start expanded and the browser remembers collapsed groups. Search all tickets or filter the current view, reset filters, select entities and refresh idle results. If Ticket Workspace cannot read the search form, use GLPI’s filters.
- **Ticket details:** Agents use **Ticket options** to switch between GLPI tabs. If Ticket Workspace cannot identify the tabs, GLPI’s navigation stays visible. Use the timeline for replies, tasks and documents. The menu does not duplicate Ticketmailer actions.

### Group saved ticket searches

Enter JSON under **Saved ticket searches**. Replace the example IDs with local search IDs, using each in only one group. Zero as the landing value means the native ticket list. Use group names suitable for all central ticket viewers. GLPI still controls access to searches and entities.

    {"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}

Turning off the module does not delete GLPI saved searches.
