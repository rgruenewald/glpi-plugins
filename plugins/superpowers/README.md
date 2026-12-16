# GLPI Superpowers

Install one GLPI plugin and choose your modules under **Setup → Plugins → GLPI Superpowers**. All modules are off on a fresh install.

- **Navigation** sets the logo destination (GLPI default or ticket list) and optional agent landing page. **Appearance** offers compact tables.
- [Ticket Workspace](docs/wiki/Ticketworkspace-EN.md) groups saved searches and adjusts the ticket overview and detail view.
- [Knowledge Base](docs/wiki/Knowledgebase-EN.md) simplifies article and FAQ reading without editing content or permissions.
- [Agent Notifications](docs/wiki/Agentnotifications-EN.md) uses GLPI’s queue for ticket events. Check conflicting notification rules before enabling it. This queue never delivers composed email.
- **Ticketmailer** sends email directly and records the result in GLPI.

[Administrator guide](docs/wiki/Administrator-Guide-EN.md) · [Administratorhandbuch](docs/wiki/Administratorhandbuch-DE.md)

## Ticketmailer

Give your GLPI support team a ticket-based email composer with **To, CC, BCC, rich text, and attachments**. Send through your existing GLPI SMTP settings and keep the outbound message in the ticket timeline and a durable send log.

<p align="center">
  <img src="assets/readme/ticketmailer-teaser.webp" width="960" alt="Animated Ticketmailer overview showing the GLPI email composer, ticket context, and audit workflow">
</p>

*16-second animated overview using an earlier interface and synthetic data, not a continuous send recording. [Watch or download the MP4](assets/readme/ticketmailer-teaser.mp4).*

[Install the plugin](docs/wiki/Installation-EN.md) · [User guide](docs/wiki/User-Guide-EN.md) · [Deutsches Handbuch](docs/wiki/Benutzerhandbuch-DE.md) · [Releases](https://github.com/rgruenewald/glpi-superpowers/releases)

### Why Ticketmailer?

A ticket reply often needs more than a notification: the right recipients, a clear subject, supporting files, and a record the next agent can follow. Ticketmailer brings that email workflow into the ticket itself.

- **Control the conversation.** Edit To, CC, BCC, and the subject instead of relying on notification recipients. Requesters default to To and observers to CC; assignees are not added automatically.
- **Keep the handover in the ticket.** A successful send becomes a standard GLPI timeline followup with the outbound content and secure attachment links. The audit log records send attempts and their outcomes.
- **Use the mail setup you already run.** Email goes through GLPI's configured SMTP transport, not the notification engine. The email's timeline followup does not trigger a second notification email.

## From ticket to email

Open a ticket and select **Email reply** or **Answer**. Write beside the timeline, or switch between the timeline and editor on narrow screens. Check recipients, attachments and **Status afterwards**, then select **Send email** once. The **Email delivery log** shows SMTP delivery and timeline recording separately.

<p align="center">
  <img src="assets/readme/email-compose-current.png" width="960" alt="Ticketmailer email composer in GLPI showing To, CC, BCC, subject, rich-text editor, public ticket history option, attachments, and Send action">
</p>

*Earlier email composer, captured locally with synthetic example data. See the [user guide](docs/wiki/User-Guide-EN.md) for everyday usage.*

## Ticketmailer features

- **A full email composer:** GLPI's built-in rich-text editor, inline images, normal attachments, and To/CC/BCC, with up to 50 entries combined. Ticket replies can use BCC alone; **New email** requires at least one To recipient.
- **Relevant ticket context:** optionally append public ticket history and select attachments from the ticket or public followups. Private followups and their documents are never offered or sent.
- **Start a conversation, too:** use **Assistance → New email** to create a ticket and send a proactive message in one workflow. The ticket description starts with a single period (`.`) to satisfy required-description fields; the email body is recorded in the timeline.
- **Email or internal note:** the same dock keeps the two texts separate while the page stays open. Email requires a recipient. Ticketmailer cannot save a public reply without sending it. Internal notes use GLPI's native private followup and its configured notifications.
- **Ticket status:** keep the current status or choose a permitted transition separately. To send a solution, choose **Solved** in Email mode. Ticketmailer records the email before adding the native solution.
- **Ticket-aware subjects:** keep the ticket routing marker, or explicitly start a new conversation with a warning that replies may create a new ticket.
- **Fit your team's workflow:** entity-specific ticket templates, entity/profile reply policies, and English and German interfaces.
- **Visible delivery outcomes:** a durable audit intent before SMTP, one send attempt, and distinct SMTP and timeline outcomes. No automatic resend.

## Before you install: security and privacy

- **BCC is not private within GLPI. Every ticket reader can see the full BCC list** in the timeline and audit detail. BCC recipients are excluded from the email's visible To/CC headers.
- Only ticket readers with entity access can view the send log, message details and stored attachments. Sending requires a central-interface profile with ticket update rights. Replies also require entity access, read and update access to the ticket, and permission to add a followup.
- A matching GLPI mail collector address triggers a warning and requires an explicit override. This guard is best effort: aliases, forwarding, and non-email collector logins are not detected.
- Each email gets exactly one SMTP attempt, with no automatic retry. If SMTP succeeds but the timeline followup fails, the result is **incomplete**, not a full success. **Do not resend:** the email has already been sent.

## Get started

**Supported:** GLPI Superpowers 3.x requires GLPI 12.0.x and PHP 8.3 or later within the range supported by GLPI. The packaged integration target is GLPI 12.0.3. Marketplace listing and acceptance have not been verified.

For existing standalone installations, follow the [offline migration guide](docs/migration.md) first. Do not uninstall or simply rename the old directory.

1. For a fresh install, extract the release package so GLPI finds `plugins/superpowers/setup.php`.
2. Install and enable **GLPI Superpowers** through GLPI’s plugin administration or run these commands from the GLPI root as the web server user, replacing ADMIN with a GLPI administrator login:

       php bin/console plugin:install superpowers --username=ADMIN
       php bin/console plugin:activate superpowers

3. Open the plugin configuration (`front/config.php`) with configuration update permission. Enable the required modules, save and reload GLPI.
4. For Ticketmailer, test GLPI’s SMTP configuration, open a synthetic ticket and select **Email reply**. Check both the test mailbox and the timeline.

Read the **[installation and administration guide](docs/INSTALLATION.md)** for prerequisites, CLI commands, upgrades, configuration, delivery outcomes, and development checks.

Ticketmailer is an outbound composer, not a mailbox: it has no inbound processing, IMAP sync, queue, automatic retries, or persistent draft storage. It adds no SMTP configuration of its own.

## Development

From the repository root in a checked-out worktree, one command installs the PHP and Node dependencies and starts an isolated GLPI/MariaDB/Mailpit stack:

```bash
./scripts/bootstrap-worktree
```

The bootstrap chooses free loopback ports and prints the GLPI and Mailpit URLs. Use only synthetic data: the bootstrap can copy the shared development database into a private volume. Stop the instance without deleting its data with the printed Compose command.

## Documentation

- [English user guide](docs/wiki/User-Guide-EN.md) · [Deutsches Handbuch](docs/wiki/Benutzerhandbuch-DE.md)
- [Installation and administration](docs/INSTALLATION.md)
- [Local development and end-to-end verification](../../docs/verification/docker-e2e.md)

## Contributing and security

Bug reports and contributions are welcome. When [opening an issue](https://github.com/rgruenewald/glpi-superpowers/issues), include your GLPI/PHP versions, reproduction steps, and redacted errors. Never include SMTP credentials, real recipient lists, or private ticket content.

See [CONTRIBUTING.md](../../CONTRIBUTING.md) for development and contribution rules. See [SECURITY.md](../../SECURITY.md) for vulnerability reporting.

## License

Copyright © Ronny Gruenewald.

Licensed under the [GNU General Public License, version 3 or later](../../LICENSE).
