# GLPI Superpowers

GLPI Superpowers is the project name, not a base plugin. Each plugin owns its
configuration, runtime, translations, tests, handbooks and release artifacts.
The repository shares development tools, CI and documentation navigation.

| Plugin | Identifier | Responsibility |
| --- | --- | --- |
| [Ticketmailer](../plugins/ticketmailer/) | `ticketmailer` | Direct outgoing email, audit and timeline recording. |
| [Ticket Workspace](../plugins/ticketworkspace/) | `ticketworkspace` | Navigation, saved searches, ticket overview and detail views. Timeline actions stay with their providers. |
| [Agent Notifications](../plugins/agentnotifications/) | `agentnotifications` | Agent selection, entity preferences, mail rule checks and GLPI queue events. |
| [Knowledge Base](../plugins/knowledgebase/) | `knowledgebase` | Simplify article reading mode. New navigation or article structures need separate validation. |

Start with a task on unmodified GLPI. Record what the user tried, what happened
and what they expected. Verify improvements with those users. Keep related
workflow changes together. Add a product only for a separate, independently
useful task. Ticket Workspace and Agent Notifications are still being refined.

The three new packages are development versions. Before their first public
release, validate directory keys, names and upgrade instructions. From the first
public release of each plugin, preserve its identity and document upgrades.
Ticketmailer's existing release contract is unchanged.

## One-time offline transition for the internal installation

Do not run old and new implementations together. No import or deactivation of
other plugins happens at installation. Do not uninstall a predecessor to upgrade.

1. Record plugin versions, enabled features, profile selections, saved search
   IDs and groups, landing options, notification rules and personal overrides.
   Identify the authoritative preferences table before proceeding. Rehearse on
   a restored copy with outbound mail isolated. Stop if the source is unclear.
2. Pause incoming traffic and collectors, drain queued mail, then stop cron
   and workers. Back up the database, configuration, files and plugin directories
   together. Verify restoration. Deactivate the installed predecessors with their
   original code still in place. Check whether any original mail rules remain active.
3. Move old code outside the web root. Extract the selected packages under
   GLPI's plugins directory. For an existing `agentnotifications` installation,
   run the GLPI installation hook again, even if the version number matches:

       php bin/console plugin:install agentnotifications --username=ADMIN --force
       php bin/console plugin:activate agentnotifications

   Replace ADMIN with an administrator login. Run as the web server user.
   The installer reuses `glpi_plugin_agentnotifications_preferences`. Check
   per-user and per-entity values before enabling delivery. If the combined
   plugin was authoritative instead, transfer its overrides manually from
   `glpi_plugin_superpowers_preferences`: imported 0 or 1 means an override,
   2 means inheritance (no target override). Reconcile stale overrides; do not
   merge conflicting choices blindly. Do not copy deployment data into Git.
4. Configure the plugins individually. Copy the saved searches and navigation
   profiles to Ticket Workspace. Review recipient profiles independently in
   Agent Notifications. Keep delivery off if required GLPI rules overlap.
   Verify the ticket list and details, article view, inherited preferences and
   exactly one expected queue delivery in the isolated rehearsal.
5. Restart workers and reopen traffic only after validation. If anything is
   inconsistent, stay offline and restore the matching database and files.
   Reconcile any mail already sent before restarting queue processing.
