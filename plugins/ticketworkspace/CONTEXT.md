# Ticket Workspace

Independent GLPI 12.0.x plugin. Identifier and translation domain: ticketworkspace. Namespace: GlpiPlugin\Ticketworkspace. [Usage](README.md) · [English](docs/wiki/Ticketworkspace-EN.md) · [Deutsch](docs/wiki/Ticketworkspace-DE.md).

- setup.php registers the configuration page for users with configuration update permission. src/Settings.php stores one JSON snapshot under plugin:ticketworkspace / settings. Deactivation retains it; uninstall removes it.
- src/Board.php registers navigation, overview and details independently. All require a signed-in central user with ticket read permission. Selected central profiles get shortcuts, optional landing and details. GLPI controls access to saved searches and entities.
- Keep native tabs and filtering available when the page structure is unfamiliar. Never duplicate timeline actions.
