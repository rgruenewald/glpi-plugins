# GLPI Superpowers: one package, independent features

Install, version and release only `plugins/superpowers/`. GLPI remains unmodified. All six modules default to off. Module changes do not uninstall code, delete history or modify native rules. Administration requires configuration UPDATE. Deactivating the plugin keeps its data. Uninstalling it removes its own operational data; never uninstall to migrate.

| Module | Responsibility |
| --- | --- |
| Appearance | Compact central search results. No changes to article content or permissions. |
| Navigation | Logo target, optional shortcuts and once-per-session landing. No Ticket Workspace dependency. |
| Ticket Workspace | Saved search groups, overview and detail actions. Keep native tabs and filtering available. |
| Knowledge Base | Reading view styles on article and FAQ routes only. |
| Ticketmailer | Direct email, private-note integration, audit and ticket timeline. Never enqueue composed email. |
| Agent Notifications | Queue events, recipient profiles, personal entity overrides and conflict detection. Never deliver composed email. |

## Runtime contract

- Register hooks inside plugin initialization. GLPI permits only one handler per plugin, hook and item type. Compose shared callbacks explicitly. In particular, apply Ticketmailer suppression before evaluating assignments, preserve private-note semantics and skip suppressed public followups.
- The module registry reads a strict boolean map from `plugin:superpowers/modules`. Module settings are retained separately. Central navigation and the workspace share the central profile list and saved searches; notification recipients have a separate list. GLPI enforces ticket and saved-search permissions. Invalid or unavailable destinations must not grant access.
- Fail closed on overlapping active predecessor plugins. Disable and remove predecessor code from the web root before production use. A second sender cannot be made safe by UI settings alone.
- Keep alternative interfaces, direct and AJAX controllers, uploads, downloads and preferences subject to the same module and native permission checks. Scope scripts and styles by route. Do not copy native timeline actions.
- New features belong to the responsible module. Add another module only for an independently useful workflow. Test the default state, isolated module, combined hooks, module shutdown and recovery. No new plugin key or release process for an optional feature.

## Transition

Follow the [offline migration procedure](../plugins/superpowers/docs/migration.md). The import is explicit and verifies source and target; it never enables a sender. Do not replace historical releases or publish a catalog change as part of the migration.
