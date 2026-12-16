# Repository layout

| Location | Purpose |
| --- | --- |
| [plugins/superpowers](../plugins/superpowers/) | GLPI Superpowers runtime, version, changelog, translations, assets, tests and product docs. The [v2 contract](../plugins/superpowers/docs/specifications/glpi-ticket-email-client-v2/spec.md) governs Ticketmailer, not queued agent notifications. |
| `scripts/`, `docker/`, root manifests and locks | Shared commands, local CI, packaging and development environments |
| [verification](verification/), [releases](RELEASING.md), [media](RELEASE-MEDIA.md) | Repository-wide processes |
| `.agents/skills/`, root and plugin AGENTS.md and CONTEXT.md | Maintained guidance. The ignored `.agent/` directory is local state only. |

Run tool commands from the repository root. File names inside the product contracts are relative to that plugin unless noted. Historical reports describe their original checkout.

## Handbooks, GitHub Pages and Wiki

Edit [shared navigation](handbook/), or the plugin’s `plugins/superpowers/docs/wiki/` pages and assets. The wiki uses one flat page namespace. Use unique page slugs and unique top-level asset directory names. Keep absolute GitHub Wiki links so the Pages layout can rewrite them locally.

1. Run `scripts/sync-wiki --refresh-pages`. It **replaces** the generated `docs/wiki/` tree. Include that copy with source changes because the branch-based Pages build reads only `docs/`.
2. Run `scripts/sync-wiki --dry-run` to check the copy, links and regression tests without publishing. The Pages entry point includes the shared Home page; existing handbook page URLs stay unchanged.
3. Only when explicitly authorized, run `scripts/sync-wiki --publish` to mirror the checked tree to the GitHub Wiki. Wiki-only edits will be overwritten.
