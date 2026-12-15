# GLPI plugin monorepo

- [Ticketmailer](plugins/ticketmailer/CONTEXT.md): direct outgoing email with audit and timeline recording. Its v2 specification and ADRs apply only to this plugin.
- [Superpowers](plugins/superpowers/CONTEXT.md): optional UI modules and agent notifications through GLPI's queue. No dependency on Ticketmailer.

Both target GLPI 12.0.x. Plugin identity, version, runtime, translations, tests and product documentation live under each plugin directory. Shared tooling, dependency locks, CI, release automation and the Pages site live at the repository root. See [repository layout](docs/repository-layout.md).
