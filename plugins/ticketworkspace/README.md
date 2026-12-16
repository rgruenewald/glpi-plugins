# Ticket Workspace 0.1

[English handbook](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-EN) · [Deutsches Handbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-DE) · [All plugins](https://github.com/rgruenewald/glpi-superpowers)

An independent, opt-in plugin for GLPI **12.0.x**. Install the extracted
`ticketworkspace/` directory under GLPI's `plugins/`. From the GLPI root as the web server user, replace ADMIN with a GLPI administrator login:

    php bin/console plugin:install ticketworkspace --username=ADMIN
    php bin/console plugin:activate ticketworkspace

Open Setup → Plugins → Ticket Workspace with configuration update permission.
New installs enable **no modules**. Deactivate the plugin to retain all settings;
uninstall deletes its settings. No core patches or
other plugins are required. Reload open pages and restart long-lived workers
after changing the configuration.

* Navigation links the central logo to tickets. Selected central profiles also
  get shortcuts and optionally land on tickets once per session. A direct link
  with query parameters is not redirected.
* Ticket overview groups the visible saved searches, initially expanded. Closed
  groups are remembered locally. Search all tickets or filter the active view,
  reset, select entities and refresh idle results. Group labels must be suitable
  for all central ticket viewers. Use local saved-search IDs, for example
  `{"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}`. Zero uses the
  native ticket list. GLPI still decides access to searches and entities.
* Ticket details give agents a compact menu for GLPI tabs. Use the timeline
  for replies, tasks and documents. Ticket Workspace does not move or duplicate
  Ticketmailer actions. If the tab layout is unfamiliar, use GLPI's tabs.
