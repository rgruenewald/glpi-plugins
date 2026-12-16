# Ticket Workspace

[Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-DE) · [GLPI Superpowers](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN)

Open **Setup → Plugins → GLPI Superpowers** with configuration update permission. Enable **Ticket Workspace** and select the features you need. Save, reload open pages and restart long-lived workers.

The central interface and ticket view rights are required. Select central agent profiles for ticket details. Configure the logo and landing page under [Navigation](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN).

## Ticket views

- **Ticket overview:** The sidebar starts open on wide screens and opens on demand on narrow screens. At intermediate widths the browser remembers your choice. Expand or collapse groups of saved searches. Groups start expanded and the browser remembers collapsed groups. Search all tickets or filter the current view, reset filters, select entities and refresh idle results. If Ticket Workspace cannot read the search form, use GLPI’s filters.
- **Ticket details:** Agents use **Ticket options** to switch between GLPI tabs. Native tabs remain available. Type, category and priority stay in view. Expand **More details** for secondary fields. Use the timeline for replies, tasks and documents. The menu does not duplicate Ticketmailer actions.

### Group saved ticket searches

Expand **Start view and search groups**. Choose the initial view for sign-in with Navigation. Select **Add group**, name it and assign at least one saved ticket search. Use the arrows to reorder searches and groups. **Move here** moves a search from another group. Remove empty groups before saving.

Only accessible shared searches are offered. Unavailable configured searches remain as IDs. Alternatively, edit the JSON directly, using each search ID in only one group. Zero as the landing value means the native ticket list. Use group names suitable for all central ticket viewers. GLPI still controls access to searches and entities.

    {"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}

Turning off the module does not delete GLPI saved searches.
