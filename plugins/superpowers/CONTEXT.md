# GLPI Superpowers

GLPI 12.0.x plugin, identifier and translation domain: superpowers. [Usage and migration](README.md) · [English](docs/wiki/Superpowers-EN.md) · [Deutsch](docs/wiki/Superpowers-DE.md).

- setup.php registers optional modules. src/Settings.php stores configuration in plugin:superpowers. All modules start disabled. Deactivation retains settings; uninstall removes settings and preferences.
- src/Board.php provides navigation, ticket overview and detail actions. The knowledge module adjusts article reading mode. The details menu links only to GLPI tabs. Timeline actions stay with GLPI or the plugin providing them.
- src/Notifications.php uses GLPI's queue for agent notifications, not Ticketmailer's direct SMTP path. Preserve entity and profile boundaries, exclusions, personal preference inheritance and blocking of conflicting active Ticket mail rules.
- Active ticketboard or agentnotifications pauses corresponding modules. bin/legacy.php is for explicit offline transitions only. Never uninstall to migrate.
