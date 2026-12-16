# GLPI Superpowers 0.1

[English handbook](https://github.com/rgruenewald/glpi-plugins/wiki/Superpowers-EN) · [Deutsches Handbuch](https://github.com/rgruenewald/glpi-plugins/wiki/Superpowers-DE) · [All plugins](https://github.com/rgruenewald/glpi-plugins)

An independent, opt-in plugin for GLPI **12.0.x**. Install the extracted
`superpowers/` directory under GLPI's `plugins/`. From the GLPI root as the web server user, replace ADMIN with a GLPI administrator login:

    php bin/console plugin:install superpowers --username=ADMIN
    php bin/console plugin:activate superpowers

Open Setup → Plugins → GLPI Superpowers with configuration update permission.
New installs enable **no modules**. Deactivate the plugin to retain all settings;
uninstall deletes its settings and personal preferences. No core patches or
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
  for replies, tasks and documents. Superpowers does not move or duplicate
  Ticketmailer actions. If the tab layout is unfamiliar, use GLPI's tabs.
* Knowledge base removes a duplicate title when the article has its own H1
  and places native update metadata below the content in reading mode.
* Agent notifications require GLPI email notifications, working queue processing
  and at least one selected agent profile. Select only profiles authorized for
  incoming tickets. New tickets and public external replies without an assigned
  user go to agents in that entity. With assignees, replies go to those users;
  assignment notices go only to newly assigned users. Personal preferences
  control each case by entity, inheriting the closest override. Self changes,
  staff replies, private notes and suppressed followups are excluded. Queue
  events start with `superpowers_` and contain a link, not the ticket body.
  Existing GLPI rules are not edited or filtered. Any active Ticket mailing
  rule for new, add_followup or assign_user blocks this module (including
  default rules, even if recipients might differ). Check the listed rule IDs
  with the administrator. Preserve required deliveries: if a rule is needed,
  leave this module off. Subsequent conflicts pause the module. Already queued
  messages stay queued.

## Offline transition from ticketboard and agentnotifications

Back up the database, plugin directories and local settings. Test the restore.
Drain the queue and pause traffic, collectors, cron and workers. Keep the
legacy plugins installed with their original files. Configure the replacement
modules, agent profiles, entry and saved searches manually first. A running
legacy plugin pauses its corresponding modules. Do not copy deployment IDs
into the source tree. Run these commands from GLPI as its web server user for
each **active** legacy plugin separately (replace NAME with `ticketboard` or
`agentnotifications`):

    php plugins/superpowers/bin/legacy.php NAME check
    php plugins/superpowers/bin/legacy.php NAME switch --offline
    php plugins/superpowers/bin/legacy.php NAME check

The flag confirms that **you** have taken the system offline. The script does
not stop traffic. It verifies the old rule/template pairs, scope, mail mode
and targets. Only these verified rules are exempt from the conflict check
when switching. Resolve other conflicts before switching. The script imports missing
preferences without overwriting local changes and invokes GLPI deactivation,
not uninstall. The old plugin itself toggles its three rules. Repeating the
switch is safe. Stay offline on errors, inspect both plugin states and rules,
and restore the backup if a consistent state cannot be verified. For rollback:

    php plugins/superpowers/bin/legacy.php NAME rollback --offline
    php plugins/superpowers/bin/legacy.php NAME check

This resumes the old plugin with its original settings. Unchanged imported
copies are removed; subsequent Superpowers edits stay in Superpowers and are
not written into the legacy table. An explicit return to inheritance is retained
across later imports. Compare edits before switching again.
Verify with a fresh process, synthetic tickets and an isolated queue before
resuming traffic. Do not replay old events or uninstall to migrate.
