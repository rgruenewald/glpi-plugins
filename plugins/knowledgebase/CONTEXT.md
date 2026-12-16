# Knowledge Base

GLPI 12.0.x plugin and gettext domain: knowledgebase. Namespace: GlpiPlugin\Knowledgebase.

- setup.php registers public/css/knowledge.css on knowbaseitem.form.php and helpdesk.faq.php only when enabled. The stylesheet changes reading mode, not stored article content.
- front/config.php requires a login, an active plugin and configuration update permission. src/Settings.php stores the knowledge switch as a string (1 or 0) in the settings JSON under plugin:knowledgebase. Missing means off.
- hook.php needs no schema. Deactivation retains the setting. Uninstall deletes only the plugin's settings entry.

[Usage](README.md) · [English](docs/wiki/Knowledgebase-EN.md) · [Deutsch](docs/wiki/Knowledgebase-DE.md)
