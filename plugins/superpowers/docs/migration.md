# Offline migration to GLPI Superpowers 3.0.0

Use this procedure on the **same GLPI 12 instance**, after installing the new
plugin and **before activating it**. A fresh installation without predecessors
needs no import. Installation does not run the importer. Never rename a plugin
directory as a substitute for migration or uninstall a predecessor to upgrade.

## Prepare and rehearse

1. Rehearse on a restored copy with outbound mail isolated. Record plugin
   versions, enabled features, agent profiles, saved searches, personal overrides,
   mail rules, audit counts and pending operations. Ticketmailer must already have
   the 3.0.0 schema. Identify the authoritative sources if both standalone and
   earlier combined versions were used.
2. Stop incoming requests and collectors. Drain queued mail, then stop cron,
   workers and any other writers. Resolve interrupted sends manually. Back up
   the database, configuration, plugin code and document storage together and
   verify restoration. Allow room for a second copy, transaction logs and staging.
3. Deactivate Ticketmailer, Ticket Workspace, Knowledge Base, Agent Notifications,
   Ticket Board and any previous Superpowers build where present, using their
   original code. Check for remaining active GLPI mail rules. Move old code
   outside the web root, **not** the documents or database tables. Extract the
   new build under `plugins/superpowers/`. For an older combined build the key
   is reused: replace the code, keep the old data and rerun installation.
4. From the GLPI root as the web server user, replace ADMIN with an administrator
   login. Do not start workers or enable the plugin yet.

~~~sh
php bin/console plugin:install superpowers --username=ADMIN --force
php plugins/superpowers/bin/migrate.php check
php plugins/superpowers/bin/migrate.php import --offline
php plugins/superpowers/bin/migrate.php check
~~~

Run one command at a time. Stop on any nonzero exit, unexpected count or missing
source. The first check scans without copying. Each command reports what was
missing **before** it ran. The final check must report only zeros. The offline
flag confirms that you have stopped writers; it does not stop them for you.
The script does not change plugin activation, GLPI rules, queues or deliveries.

## What moves

- Ticketmailer logs, entity configs and reply policies retain their keys,
  including audit IDs and entity 0. Configuration keys move unchanged to
  `plugin:superpowers`. The importer copies the tree under
  `GLPI_PLUGIN_DOC_DIR/ticketmailer` to its sibling `superpowers`, including
  hidden files. It checks SHA-256 digests and rejects symlinks. Historical
  absolute attachment paths under the matching ticket become relative names.
  Missing referenced files block import. Existing sessions are not resumed.
- The standalone JSON settings become `workspace`, `notifications` and
  `knowledge`. The old combined `plugin:superpowers` key `settings` is also
  read. Its profile list applies to both workspace and notifications. Navigation
  and landing stay in workspace; navigation on adds `logo=tickets`.
- If standalone Agent Notifications or historical combined settings are present,
  the corresponding preference table must exist, even if it is empty. Restore
  missing tables from the same backup before retrying.
- Preferences from `glpi_plugin_agentnotifications_preferences` and
  `glpi_plugin_superpowers_preferences` are matched by user and entity in
  `glpi_plugin_superpowers_notification_preferences`. Old combined provenance
  0 and 1 are overrides; 2 means inheritance and creates no row. A conflicting
  override blocks migration rather than reviving an inherited choice.
- The new `modules` object leaves mailer, workspace, notifications, knowledge,
  navigation and appearance **off**, even when a legacy feature was enabled.
  Ticket Board settings outside the combined snapshot require manual review.

## Conflicts, verification and recovery

Identical copies are reusable. Conflicting source values, changed target rows,
files or settings stop the import. Do not force a winner. Compare the original
snapshots with the recorded settings and resolve the discrepancy on the rehearsal
copy first. The importer never deletes legacy data. It preflights before writing
and verifies before committing the database transaction. File copies are not
transactional: an interruption can leave verified files or temporary staging
files. Keep writers stopped and rerun the check and import after resolving the
cause. Do not rerun after editing or enabling modules.

After verification run `php bin/console plugin:activate superpowers`. Review each
module before enabling it. Check historical downloads with an authorized account,
reply and creation policies, profile scopes, saved searches, landing page, article
view, notification overrides and inheritance. Verify that native mail rules do
not overlap and that one test event produces exactly one expected queue delivery
in the isolated rehearsal. Reopen traffic and resume workers only after sign-off.

If validation fails, stay offline. Restore the matching database, documents,
configuration and code together. Switching code alone does not roll back data.
After new writes, reconcile those changes and any mail already sent before a
restore or queue restart. Retire old data only in a separate approved operation.
