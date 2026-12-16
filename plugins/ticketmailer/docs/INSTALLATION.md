# Installation and administration

[Deutsch](INSTALLATION-DE.md) · [English user guide](wiki/User-Guide-EN.md)

**Compatibility:** Ticketmailer 3.x requires GLPI 12.0.x and PHP 8.3 or later within the range supported by GLPI. For GLPI 11.0.x, use Ticketmailer 2.11.0. Packaged integration targets GLPI 12.0.3.

Back up the database, configuration, plugin files and documents. On GLPI 11, deactivate Ticketmailer, upgrade GLPI and PHP first, then update the plugin in place. Do not uninstall it. Verify the settings, delivery history and attachment access after activation.

Install from a GitHub release or the source repository. Marketplace publication has not been verified; the included catalog metadata is preparation, not proof of listing or acceptance.

## Security, privacy, and delivery boundaries

**Every ticket reader can see the full BCC list** in the ticket followup and audit detail. BCC stays out of the outgoing email's visible To/CC headers, but is not private within GLPI. Stored message and attachment access requires ticket-read permission. Private followups and their documents are excluded from public-history and ticket-attachment selection.

The mailbox guard is best effort: exact normalized email logins of active GLPI collectors are checked, not aliases, forwarding, or non-email logins. A match requires an explicit, server-checked override.

After validation, Ticketmailer stores a durable audit intent and makes exactly one SMTP attempt. A complete send requires both SMTP success and a recorded public ticket followup. The email followup suppresses a second GLPI notification email. If SMTP succeeds but recording fails, the result is **incomplete: do not resend**, because the email has already been sent. Investigate the missing record and safe error in GLPI. Pending or unclear outcomes must be investigated before any manual action. SMTP success does not prove inbox delivery or reading. There is no automatic retry.

Native internal notes are separate: they do not use Ticketmailer SMTP/audit, but GLPI's configured native followup notifications remain authoritative.

## Requirements

- GLPI 12.0.x.
- PHP 8.3 or later.
- A working GLPI core SMTP configuration.
- Email replies require the central interface, ticket UPDATE on the active profile, entity access, read and update access to the ticket, and permission to add a followup.
- Ticket readers can view the send log and stored attachments.
- Database permissions sufficient for GLPI plugin installation and upgrade.

## Installation

1. Download a release archive or clone this repository and use only `plugins/ticketmailer/`.
2. Place the source in the GLPI plugins directory as `ticketmailer`:

   ```text
   <glpi-root>/plugins/ticketmailer
   ```

3. Ensure the web-server user can read the plugin files and write GLPI's configured document directory.
4. From the GLPI root, install and enable the plugin:

   ```bash
   php bin/console plugin:install ticketmailer
   php bin/console plugin:enable ticketmailer
   ```

5. Configure SMTP under GLPI's core mail settings. GLPI Ticket Email Client has no SMTP host, credentials, or transport settings of its own.
6. Open a ticket as an authorized agent and verify that the configured email action opens the editor beside the timeline.

### Upgrade

1. Back up the GLPI database and document directory using your normal GLPI maintenance procedure.
2. Replace the plugin directory with the new release while preserving the directory name `ticketmailer`.
3. Run GLPI's plugin update flow from the administration UI or CLI.
4. Confirm that the plugin reports version `3.0.0` and execute the smoke checks below. <!-- x-release-please-version -->

The installer applies the versioned database migrations included in `sql/`. Do not edit plugin tables manually during an upgrade.

## Configuration

### SMTP

Configure email delivery in GLPI. The plugin has no separate mail settings.

### Per-entity preferences

Open the plugin configuration. Save global changes with **Save global settings**. Under **Template by entity**, save each assignment separately. Saving one section discards unsaved changes in other sections.

- **Ticket notification template** — choose one ticket template for each entity.
  - Child entities can inherit it.
  - It fills the subject and adds an editable signature.
  - Recipients still come from the email form.
  - Users only see data they are allowed to view.
- **Set ticket status to waiting after sending** — enabled by default.
- **Show newest ticket entries first** — enabled by default.
- **Hide GLPI native Answer action** — disabled by default. When enabled, the plugin uses GLPI 12's supported `timeline_answer_actions` hook to remove the duplicate action-bar entry. The native followup form remains mounted, so **Internal note** keeps GLPI's private followup lifecycle.

### New email

In **Assistance → New email**, write a proactive message without first creating a ticket. **Create ticket and send** creates the ticket in the entity selected in Sender, then sends and records the message. At least one To recipient is required. To recipients become requesters; CC recipients become observers. BCC recipients are visible to ticket readers but do not become observers. Sender lists authorized entities with their configured email address; its selection determines the ticket entity and signature without changing the active GLPI entity. This action requires ticket creation and update rights in the central interface. The entity signature is appended at send time. Cancelling creates no ticket. Ticket-template mandatory fields and business rules still apply; if creation or post-create authorization fails, no email is sent. Failed or uncertain delivery must be checked on the existing ticket before any manual retry. Incoming replies require a configured GLPI mail collector and reply routing; the ticket marker alone does not retrieve mail.

### Manual ticket creation

In **Ticket creation**, select an entity and save its default or an exception for a central profile. The profile setting takes precedence over the entity default. **GLPI standard** keeps native creation and **New email** separate. It is the initial setting and also restores native creation for an individual profile. The reply policy is independent.

With **Ticketmailer only**, **Create ticket** and the ticket list’s **Add** open the email composer. There is no separate **New email** entry or option to skip the acknowledgement. Native form submissions, Kanban quick creation and linked creation are blocked. Existing tickets, Self-Service, mail collectors, APIs and automated creation are unaffected.

Before enabling this mode, test the sender address, SMTP, ticket creation, read and update rights and the effective GLPI ticket templates for each affected profile. Start with one profile. If a template requires unsupported fields, creation stops rather than opening the native form.

### Configurable ticket actions

**Answer** and **Internal note** open the same ticket dock in the selected mode.
On narrow screens switch between timeline and editor. Task and Document open
native GLPI forms. Native actions remain subject to GLPI permissions. There is
no separate Ticketmailer Solution button or unified replies setting.

Answer templates, solution templates and followup source are independent global
UI switches. These affect only Ticketmailer's editor, not standalone GLPI forms.
The private-note form also follows the answer-template and followup-source switches.
Switches are stored in GLPI's plugin configuration namespace, without a schema migration.

To, CC and BCC suggest active GLPI users by login, first name, last name or default
email address after two characters. Results respect active entity visibility,
including recursive profile assignments; free email addresses remain supported.
Suggestions show the user name and email; selected chips show the user name.

The action bar uses short localized labels and native solid GLPI buttons.
Enabled replacements automatically remove duplicate native menu entries through
GLPI descriptors; disabled replacements keep their native entries. Settings are
grouped into Replies and timeline, Ticket actions and email editor controls.

## Email or Internal note

Open **Email reply**, then choose a mode. **Email** is selected by default. Each mode keeps its own entered text and attachments while the forms remain mounted. This is not persistent draft storage; do not rely on recovery after navigation, reload, or session expiry.

**Internal note** uses GLPI's native private-followup form, with private visibility enforced. Native permissions, CSRF, editor/uploads, templates, source, pending reasons/status, timeline/history, merged tickets, and notification configuration remain authoritative.

Ticketmailer cannot save a public entry without email delivery. Choose status separately: keep the current status or select waiting, assigned or solved where permitted for that mode. With **Solved** in Email mode, Ticketmailer adds a native solution after recording the sent email.

## Sending an email

1. Open a ticket and select **Email reply**.
2. Add at least one recipient (up to 50 entries across To, CC and BCC).
3. Check the subject and message.
4. Add files or public ticket history if needed.
5. Check **Status afterwards** and any warnings.
6. Select **Send email** once.

The send is complete only when SMTP succeeded and the email followup was recorded in the ticket history.

Check **Delivery (SMTP)** and **Timeline** in the **Email delivery log**. If SMTP shows **Sent**, do not resend, even if the timeline is pending or failed.

## Data stored by the plugin

The plugin stores sent messages, recipients, files, delivery results, and ticket-history links.

Only ticket readers can open this data. Set suitable backup, deletion, and retention rules for your organization.

## Non-goals

GLPI Ticket Email Client does not provide:

- inbound email processing, IMAP polling, or reply parsing;
- email drafts, scheduled delivery, a queue, or automatic retry;
- SMTP configuration or credentials separate from GLPI;
- a generic mail client or workflow engine;
- a GLPI core patch;
- a guaranteed mail-loop detector.

## Development and verification

Run these commands from the repository root. The shared local stack provides GLPI 12.0.3, MariaDB and Mailpit. No external SMTP
account is needed. GLPI listens on http://127.0.0.1:8080 (test login `glpi / glpi`),
and captured mail on http://127.0.0.1:8025. No relay is configured. Use synthetic
data only. The helper explicitly selects the `rootless` Docker context.

```bash
scripts/dev up
scripts/dev test
scripts/dev e2e
```

`test` runs PHPUnit, JavaScript checks and the v2 structural gate. `e2e` installs
the pinned browser dependencies and runs real Chromium scenarios: composition,
attachment delivery/download, audit/timeline, denied access and SMTP failure.
The outage test restarts Mailpit, clearing its in-memory inbox.

Starting another worktree switches the read-only plugin source mount without
deleting the shared database. Runtime data and encryption keys persist in named
volumes. See [the E2E recipe](../../../docs/verification/docker-e2e.md) for prerequisites,
rootless permissions, coverage limits and explicit reset instructions.

## Plugin layout (`plugins/ticketmailer/`)

```text
ajax/       Upload, recipient validation, and autocomplete endpoints
public/css/ Plugin styles
front/      GLPI front controllers
inc/        Plugin domain and integration classes
public/js/  Compose and ticket-timeline behavior
locales/    Gettext template and English/German catalogues
sql/        Fresh-install schema and upgrade migrations
templates/  Twig views
tests/      PHPUnit and browser-behavior tests
../../docker/  Local GLPI development image
```

[Back to the project overview](../README.md)
