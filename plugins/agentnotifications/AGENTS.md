# Agent Notifications

Read CONTEXT.md, README.md and the affected runtime and tests before changes. Keep this plugin independently installable and off by default. Never edit GLPI mail rules automatically. Preserve existing preferences on upgrade.

Run `php plugins/agentnotifications/tests/notifications.php` from the repository root. Run tests/queue.php only with synthetic fixtures in the isolated integration environment. Maintain locales/agentnotifications.pot, en_GB and de_DE PO and MO files, and both docs/wiki/Agentnotifications handbooks.
