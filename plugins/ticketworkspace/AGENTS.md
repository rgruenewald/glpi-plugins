# Ticket Workspace

Read CONTEXT.md, README.md, the affected code and its tests before changing behavior. Keep the plugin independently installable and all features off by default. Preserve central interface, ticket, profile, saved search and entity checks. Leave timeline actions to their providers. Do not change other plugins or their settings.

Maintain locales/ticketworkspace.pot, en_GB.po, de_DE.po and both compiled catalogs together. Update docs/wiki/Ticketworkspace-EN.md and Ticketworkspace-DE.md together. From the repository root run:

    php plugins/ticketworkspace/tests/board.php
    node --test plugins/ticketworkspace/tests/board.test.mjs
