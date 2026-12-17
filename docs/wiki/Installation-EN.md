# Installation and upgrades

[Home](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE) · [Administrator guide](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN)

## Requirements

- GLPI 12.0.x and PHP 8.3 or later within GLPI’s supported range.
- Back up the database, configuration, plugin files and documents.
- Moving from standalone plugins? Plan the [offline migration](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/docs/migration.md) first. Do not uninstall, rename or run both versions together. The following steps are for fresh installs.

Use a versioned [release package](https://github.com/rgruenewald/glpi-superpowers/releases), not a branch snapshot, for production. Compare the installed version with the [version notes](https://github.com/rgruenewald/glpi-superpowers/wiki/Version-Notes-EN).

## 1. Install the package

1. Download `superpowers-<version>.tar.gz` from the chosen GitHub release and verify its published SHA-256 checksum from `SHA256SUMS`.
2. Extract the package into GLPI’s `plugins/` directory, or the `marketplace/` plugin directory used by your installation.
3. Keep the directory name exactly `superpowers`. Do not nest it inside a second `superpowers/` directory or use a version suffix.
4. Ensure the web server can read the plugin files and write to GLPI’s normal files directory. Follow your installation’s existing ownership and permission policy; do not make the plugin world-writable.

Expected layout, using `plugins/` as an example:

```text
<glpi>/plugins/superpowers/
├── setup.php
├── hook.php
├── inc/
├── front/
├── ajax/
├── templates/
├── src/
├── bin/migrate.php
├── public/
├── locales/
└── sql/
```

The package contains runtime files and compiled translations. Node.js, npm, Composer and source-build tooling are not required for package installation.

## 2. Install and enable in GLPI

1. Sign in as an administrator and open **Setup → Plugins**.
2. Find **GLPI Superpowers**, choose **Install**, then **Enable**.
3. All modules start off. Open the plugin configuration, use the tile switches to enable the modules you need.
4. Review the plugin configuration, entity settings and profile permissions using the [administrator guide](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN).

Menu names can vary with GLPI’s language. Missing translated strings may require GLPI’s usual cache refresh after an upgrade.

## 3. Verify before production use

Check enabled modules against their guides. For Ticketmailer, configure SMTP in GLPI first.

### Ticketmailer

Use a synthetic ticket and a controlled test mailbox, not customer data.

- Test a central-interface profile: replies require entity access, ticket read and update rights, and followup creation rights. Ticketmailer must not send without update permission.
- To defaults to requesters, CC to observers, BCC is empty.
- Send one test message and verify it in the receiving mailbox.
- Verify one corresponding email followup and the send log. The email followup must not cause an additional native notification.
- Open Email and Internal note in the same ticket dock. Verify that texts stay separate, **Unchanged** preserves status and only permitted transitions are available.
- From 2.6.2 onwards, verify that a sent upload appears among the ticket’s documents and can be selected in another reply.

Internal notes are different: native private-followup notifications may apply. Do not use a note test as proof that email replies suppress native notification delivery.

## Upgrade an existing GLPI Superpowers installation

1. Read the [version notes](https://github.com/rgruenewald/glpi-superpowers/wiki/Version-Notes-EN) and the [full changelog](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/CHANGELOG.md).
2. Back up the database and plugin files; schedule the update so nobody sends from an outdated form.
3. Disable the plugin, replace its files with the new package, then run the **Update** action if GLPI offers it.
4. Enable the plugin, refresh GLPI’s cache if required, and repeat the smoke checks above.

Do not click **Uninstall** as an upgrade step. Updating files does not retroactively convert old attachment records into ticket documents; check the release notes for the installed version.

## Disable or remove

Disabling the plugin stops its UI integration while retaining its tables. Uninstalling **drops plugin tables, including configuration, preferences and the audit log**. Preserve required audit data and backups before uninstalling. Ticket followups and GLPI documents are separate core records.

## Development setup

Contributors can use the repository’s Docker and SMTP-sink environment. See the rendered [repository installation guide](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/docs/INSTALLATION.md) and [contributing guide](https://github.com/rgruenewald/glpi-superpowers/blob/main/CONTRIBUTING.md). These development tools are not a production deployment method.
