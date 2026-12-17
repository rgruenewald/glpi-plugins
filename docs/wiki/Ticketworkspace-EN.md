# Ticket Workspace

[Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-DE) · [GLPI Superpowers](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN)

Open **Setup → Plugins → GLPI Superpowers** with configuration update permission. Open the **Ticket Workspace** tile and select the features you need. Enable the module using the tile switch, reload open pages and restart long-lived workers.

The central interface and ticket view rights are required. Choose profiles separately for the ticket overview and ticket details. Configure the logo and landing page under [Navigation](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN).

## Ticket views

Choose **GLPI standard** or **Ticket Workspace** separately for **Ticket overview** and **Ticket details**. The choice applies to all listed extensions on that tab. Changes are saved immediately. Switching to the standard view preserves search groups and agent profiles. The mini dashboard is independent of this choice.

- **Ticket overview:** The sidebar starts open on wide screens and opens on demand on narrow screens. On desktop the browser can remember the width and whether the sidebar is open. Expand or collapse groups of saved searches. Groups start expanded and the browser remembers collapsed groups. Search all tickets or filter the current view, reset filters, select entities and refresh idle results. If Ticket Workspace cannot read the search form, use GLPI’s filters.
- **Ticket details:** Agents use **Ticket options** to switch between GLPI tabs. Native tabs remain available. Type, category and priority stay in view. Expand **More details** for secondary fields. Use the timeline for replies, tasks and documents. The menu does not duplicate Ticketmailer actions.

### Group saved ticket searches

Open **Ticket Workspace → Ticket overview** and select **Ticket Workspace**. With configuration update permission, **Manage search groups** in the ticket sidebar also leads here. **Manage filters** opens GLPI’s own management page. Configure the start view under **Navigation & Appearance → Start page & links**.

Click the image of the view you want. The magnifier opens a larger preview without changing your selection. The sidebar preview reflects the settings and uses sample counts. Edit group names directly in the **Search filters** list.

**Other searches** lists unassigned shared searches. **My searches** remain private. Select **+** next to **Search filters** to create a group. Name it and assign at least one saved ticket search. Drag filters into a group or use **+** next to the group name. To reorder groups or filters, drag their handles or focus a handle and press Alt with the up or down arrow. Selecting a filter immediately moves it from its previous group. **Other searches** disappears once all filters are assigned. Group names save on leaving the field and moves save on drop. Every group needs a name and at least one filter. Confirm manual changes to **Search filters (JSON)** with **Save**.

Only accessible shared searches are offered. Unavailable configured searches remain as IDs. Alternatively, edit the JSON directly, using each search ID in only one group. Use group names suitable for all central ticket viewers. GLPI still controls access to searches and entities.

    {"groups":[{"label":"Support","ids":[101,102]}]}

**Show mini dashboard** toggles the colored status bar above the ticket overview. Turning it back on uses the GLPI default dashboard. If you previously used another dashboard, select it again in GLPI settings. Like the menu position, this is a GLPI system default. Personal settings and permissions still apply. Disabling the module or plugin does not reset either default.

Turning off the module does not delete GLPI saved searches.
