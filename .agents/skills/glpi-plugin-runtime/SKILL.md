---
name: glpi-plugin-runtime
description: GLPI 12.0.x plugin bootstrap, hooks, install/migrate, class map, and docker mount for GLPI Superpowers.
---

# Skill: glpi-plugin-runtime

Product paths are relative to `plugins/superpowers/`. Run shared tools at the repository root.

## When to use

- Changing `setup.php`, `hook.php`, install/uninstall, migrations
- Adding hooks, tabs, rights checks, or new `inc/*.class.php` types
- Docker / local GLPI mount issues
- Version bumps or plugin enable/install flow

## Plugin identity

| Item | Value |
| --- | --- |
| Directory name | `superpowers` (must match GLPI plugins path) |
| Version defines | `PLUGIN_SUPERPOWERS_VERSION`, `MIN/MAX_GLPI` in `setup.php` |
| Gettext domain | `superpowers` |
| Composer | shared repository-root toolchain |

## Bootstrap rules

- GLPI loads `setup.php` inside a closure → register `$PLUGIN_HOOKS` **inside** `plugin_init_superpowers()`, not at file top-level.
- Lifecycle install/uninstall/check live in `hook.php` (and helpers), not scattered.
- Mark CSRF compliance via `$PLUGIN_HOOKS['csrf_compliant']['superpowers'] = true`; still validate tokens on POST handlers.
- Assets: `add_css` / `add_javascript` hooks point at `css/` and `js/`.
- Tabs and late registration: `post_init` → `plugin_superpowers_post_init`.
- Ticket purge cascade: `item_purge` on `Ticket`.

## Modules (src/)

- Modules owns the six opt-in switches and predecessor conflict detection. Keep administrative access available with everything disabled. A module must also guard direct endpoints.
- Navigation owns logo, shortcuts and landing. Board owns workspace views. Share profile scope and saved searches, not feature activation.
- Notifications owns the GLPI queue. Compose colliding callbacks with the mailer explicitly in setup.php and hook.php. Verify all 64 combinations with tests/modules.php.
- LegacyMigration is an explicit CLI-only offline copy, never an install hook.

## Class map (inc/)

| Class | Role |
| --- | --- |
| `PluginSuperpowers` | descriptor |
| `PluginSuperpowersConfig` | read GLPI `smtp_*` |
| `PluginSuperpowersMailer` | PHPMailer send |
| `PluginSuperpowersComposer` | compose payload / HTML→text |
| `PluginSuperpowersForwarder` | full-history forward body |
| `PluginSuperpowersAudit` | audit CRUD / intent |
| `PluginSuperpowersRecipients` | parse/validate To/CC/BCC |
| `PluginSuperpowersMailboxGuard` | collector login collision |
| `PluginSuperpowersReplyPolicy` | entity/profile modes |
| `PluginSuperpowersTimeline` | `ITILFollowup` write |
| `PluginSuperpowersTicketTab` / `LogTab` | ticket UI tabs |
| `PluginSuperpowersHook` | lifecycle helpers |

Naming: GLPI plugin style `PluginSuperpowers*`, files `inc/<name>.class.php`.

## Schema / migrate

- Greenfield: `sql/install.sql` (logs + reply_policies, v2 columns).
- Upgrade: GLPI Migration API in the lifecycle helper; versioned SQL records historical schema changes.
- Uninstall: GLPI Migration API.
- Install path must leave schema equivalent to latest `install.sql`.
- Table prefix pattern: `glpi_plugin_superpowers_*`.

## Local runtime

```bash
docker compose up -d --build
# GLPI http://localhost:8080  (glpi/glpi)
# plugin mounted at /var/www/html/plugins/superpowers
```

Fresh install only. For existing plugins follow plugins/superpowers/docs/migration.md before activating anything:

```bash
cp -R plugins/superpowers /var/www/glpi/plugins/superpowers
cd /var/www/glpi
php bin/console plugin:install superpowers
php bin/console plugin:activate superpowers
```

SMTP for the plugin always comes from GLPI core config. Use Mailpit for development; see `docs/verification/docker-e2e.md` at the repository root.

## Do not

- Ship a plugin-side SMTP settings form
- Patch GLPI core
- Register hooks at `setup.php` top-level
- Invent a second autoload layout beside existing `inc/` classes
