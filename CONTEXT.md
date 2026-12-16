# GLPI Superpowers

[Product boundaries and offline transition](docs/plugin-strategy.md). The current plugins are:

- [Ticketmailer](plugins/ticketmailer/CONTEXT.md): direct outgoing email with audit and timeline recording. Its v2 specification and ADRs apply only to this plugin.
- [Ticket Workspace](plugins/ticketworkspace/CONTEXT.md): Customize ticket navigation, saved searches, the overview and ticket details.
- [Agent Notifications](plugins/agentnotifications/CONTEXT.md): Notify agents about new tickets, replies and assignments through the GLPI queue.
- [Knowledge Base](plugins/knowledgebase/CONTEXT.md): Simplify the reading view of knowledge base articles.

All target GLPI 12.0.x. Plugin identity, version, runtime, translations, tests and product documentation live under each plugin directory. Shared tooling, dependency locks, CI, release automation and the Pages site live at the repository root. See [repository layout](docs/repository-layout.md).
