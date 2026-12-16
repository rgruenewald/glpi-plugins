# Repository layout

| Location | Purpose |
| --- | --- |
| [plugins/ticketmailer](../plugins/ticketmailer/) | Runtime, version, changelog, translations, assets, tests and product docs including the [v2 contract](../plugins/ticketmailer/docs/specifications/glpi-ticket-email-client-v2/spec.md), ADRs, archived contracts and historical performance/UI evidence |
| [plugins/ticketworkspace](../plugins/ticketworkspace/) | Ticket Workspace. Customize ticket navigation, saved searches, the overview and ticket details. |
| [plugins/agentnotifications](../plugins/agentnotifications/) | Agent Notifications. Notify agents about new tickets, replies and assignments through the GLPI queue. |
| [plugins/knowledgebase](../plugins/knowledgebase/) | Knowledge Base. Simplify the reading view of knowledge base articles. |
| `scripts/`, `docker/`, root manifests and locks | Shared commands, local CI, packaging and development environments |
| [verification](verification/), [releases](RELEASING.md), [media](RELEASE-MEDIA.md) | Repository-wide processes |
| `.agents/skills/`, root and plugin AGENTS.md and CONTEXT.md | Maintained guidance. The ignored `.agent/` directory is local state only. |

Run tool commands from the repository root. File names inside the product contracts are relative to that plugin unless noted. Historical reports describe their original checkout.

## Handbooks, GitHub Pages and Wiki

Edit [shared navigation](handbook/), or the relevant plugin’s `plugins/<identifier>/docs/wiki/` pages and assets. The wiki uses one flat page namespace. Use unique page slugs and unique top-level asset directory names. Keep absolute GitHub Wiki links so the Pages layout can rewrite them locally.

1. Run `scripts/sync-wiki --refresh-pages`. It **replaces** the generated `docs/wiki/` tree. Include that copy with source changes because the branch-based Pages build reads only `docs/`.
2. Run `scripts/sync-wiki --dry-run` to check the copy, links and regression tests without publishing. The Pages entry point includes the shared Home page; existing Ticketmailer page URLs stay unchanged.
3. Only when explicitly authorized, run `scripts/sync-wiki --publish` to mirror the checked tree to the GitHub Wiki. Wiki-only edits will be overwritten.
