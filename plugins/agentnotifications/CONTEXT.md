# Agent Notifications

GLPI 12.0.x. Identifier and translation domain: agentnotifications. Namespace: GlpiPlugin\Agentnotifications.

- setup.php registers configuration for config UPDATE and notification hooks only when enabled. src/Settings.php stores notifications and agent_profiles together under plugin:agentnotifications / settings. Active overlapping Ticket mail rules block delivery.
- src/Notifications.php uses GLPI's queue. Preserve suppression flags, actor exclusions, profile and entity boundaries, and recipient language.
- src/Preferences.php reuses glpi_plugin_agentnotifications_preferences in place. Restore inheritance by removing only the user's override for that entity. Deactivation retains data. Uninstall deletes settings and preferences.

[Setup](README.md) · [English](docs/wiki/Agentnotifications-EN.md) · [Deutsch](docs/wiki/Agentnotifications-DE.md)
