# ticketmailer — project context

This repository ships two independent plugins. The contract below applies to Ticketmailer in `plugins/ticketmailer/`. [GLPI Superpowers](../superpowers/README.md) is optional, GLPI 12 only, and packaged separately. Its queued agent notifications never deliver composed Ticketmailer messages.

## Identity

- **Name:** `ticketmailer` (GLPI plugin directory / gettext domain)
- **Type:** GLPI 12 plugin
- **Runtime:** GLPI 12.0.x only, PHP ≥ 8.3 within the GLPI host range. Packaged gate: 12.0.3. Actual verification requires run evidence. GLPI is the external host, not a Composer dependency.
- **License:** GPL-3.0-or-later
- **Version constant:** `PLUGIN_TICKETMAILER_VERSION` in `setup.php` (currently 3.0.0) <!-- x-release-please-version -->

## One-liner

Ticket-context reply client with a proactive **New email** action: **Email** (default) sends once via GLPI’s configured direct mail transport, stores durable plugin audit, and records a public `ITILFollowup`; **Internal note** mounts GLPI’s native private `ITILFollowup` form/lifecycle without Ticketmailer audit/SMTP.

## Vocabulary

| Term | Meaning |
| --- | --- |
| Audit log | Row in `glpi_plugin_ticketmailer_logs` (intent + outcome) |
| Timeline followup | Standard GLPI `ITILFollowup` on the ticket (`_disablenotif=1`) |
| Reply policy | Per entity/(optional) profile mode: `available` \| `promoted` \| `hide_native` |
| Mailbox guard | Best-effort match of recipients vs active `glpi_mailcollectors.login` emails |
| Mailbox override | Explicit CSRF-protected POST flag when collector match exists |
| Actor defaults | Requesters → To; observers → CC; assignees not auto-added |
| Secure download | `front/download.php` streams by audit+attachment id after ticket view ACL |

## Hard invariants

1. Ticketmailer Email compose/send must **not** call GLPI notification-delivery APIs (`NotificationEvent::raiseEvent`, `Notification::raiseEvent`, `NotificationMailing::send`, etc.). Native Internal note preserves GLPI's configured followup notifications.
2. Email only: after validation, create audit intent (`status=pending`, `timeline_status=pending`) → **exactly one** SMTP attempt → no auto-resend.
3. Internal note posts GLPI's native private `ITILFollowup` form/controller/model; no Ticketmailer recipients, signature, audit, mailer, or outbound timeline formatter.
4. Email success requires `status=sent` **and** `timeline_status=recorded`. SMTP ok + followup fail → incomplete outcome, keep sent audit, set `timeline_status=failed`.
5. ACL: outbound email requires the central interface and the active GLPI profile’s ticket UPDATE right. Replies also require ticket/entity access, followup creation permission, and the applicable reply policy; download + audit detail need `Ticket::canViewItem()`. Login + CSRF on POST/AJAX.
6. Email recipients: server rejects malformed non-empty tokens (no silent drop). To, CC and BCC allow 50 entries combined. BCC-only replies are allowed; New email requires at least one To recipient. SMTP headers omit BCC from To/CC.
7. **BCC is ticket-visible** by design (timeline + audit detail). Not a privacy feature. UI warns before Email send.
8. Mailbox match → warn + require override; aliases/forwarding/non-email logins **not** detected.
9. GLPI 12 native Answer suppression uses `timeline_answer_actions`; the disabled-by-default global setting replaces the `answer` descriptor with `hide_in_menu=true` — never hide via DOM/CSS.
10. No plugin SMTP config UI; read GLPI core `smtp_*` only. No new editor library (GLPI-bundled rich text).
11. i18n: English + German catalogs must stay complete for UI strings.

## Architecture (pointers)

```
setup.php / hook.php     plugin meta, hooks, install/uninstall
inc/*.class.php          PluginTicketmailer* domain logic
front/*.php              compose, new, send, log, download
ajax/*.php               validate, upload, forward_preview
templates/*.html.twig    compose / log_entry UI
sql/                     install + versioned updates
locales/                 ticketmailer.{pot,en.po,de.po}
../../docker/ + compose  GLPI 12 + MariaDB + Mailpit
tests/                   PHPUnit acceptance
```

**Canonical product contract:** `docs/specifications/glpi-ticket-email-client-v2/spec.md`
**Historical (superseded on conflict):** `docs/archive/contracts/ticket-mailer/`
**Local planning state:** `.agent/` is ignored and is not required to build or verify the project.
**Locked decisions ADR:** `docs/adr/0001-v2-locked-product-decisions.md`; compatibility scope superseded by `docs/adr/0003-glpi-12-only.md`.

## Schema

- `glpi_plugin_ticketmailer_logs` — audit + SMTP + followup link + mailbox override and explicit new-conversation evidence
- `glpi_plugin_ticketmailer_reply_policies` — `entities_id`, nullable `profiles_id`, `mode`
- Fresh install: `sql/install.sql` · Latest upgrade: `sql/update-2.3.0.sql` · Drop: `sql/uninstall.sql`

## Non-goals

IMAP/inbound parse · drafts · queue/retry daemon · SMTP server/UI · core GLPI patches · notification-engine delivery of composed mail · guaranteed mailbox-loop detector · i18n beyond en/de as first-class.

## Skills (repository root)

| Skill | When |
| --- | --- |
| `.agents/skills/glpi-plugin-runtime/SKILL.md` | hooks, install, class map, docker mount |
| `.agents/skills/ticketmailer-compose-send/SKILL.md` | compose/send/timeline/mailbox/ACL/history |
| `.agents/skills/ticketmailer-verify/SKILL.md` | score.sh, PHPUnit, smoke |

## Verify (quick, repository root)

```bash
ROOT=. bash scripts/verify/score.sh
# optional: composer install && vendor/bin/phpunit
# optional: docker compose up -d --build → README smoke checks
```

## Submission boundaries

- `Composeform` builds the same email form on open and after validation errors. `Composer` validates fields and uploads. `public/js/compose-recipients.js` owns recipient controls and collector warnings.
- `History` quotes public message bodies without generated recipient headers or file links. An unrecognizable linked outbound entry is omitted, never replaced with an audit copy.

- Email and Internal note share the ticket dock, with separate text and no persistent drafts. Narrow layouts switch between timeline and editor. The direct compose page is a fallback, not a modal entry point.
- `Submission` resolves an email action (reply or create) and at most one target status. No public save without sending. Revalidate at the point of mutation.
- `Actionstate` owns reply tokens, filesystem locks, persisted phases and expiry. `Proactive` owns sender selection and ticket creation.
- `Ticketupdate` applies permitted native status changes after email delivery and recording. Without a transition the status stays unchanged. Waiting, assigned and solved depend on mode and rights. Choosing Solved for an email requests a native solution, not a separate plugin action. Only `Sendservice` delivers email. `Deliveryresult` distinguishes acceptance, documentation and status change. Native private notes bypass the email pipeline.

## Manual ticket creation

`PluginTicketmailerCreation` resolves `creation_<entity>_<profile>` in `plugin:ticketmailer` config, then profile 0 (entity default), then standard. Exclusive mode routes central creation to `front/new.php` and guards native form and Kanban adds. It is independent of reply policy. `PluginTicketmailerTicketDetails` resolves template constraints on display, refresh and submit. An explicitly chosen technician starts the ticket as assigned. During composer creation only, a nested GLPI assignment update for that ticket inherits notification suppression without changing the status chosen by GLPI.

## Proactive email

Central-interface users with ticket CREATE and UPDATE in the active entity can open **New email** under Assistance. Opening or cancelling creates no ticket. On send, To becomes requesters and CC becomes observers; BCC is delivery-only but remains visible in the audit and timeline. Existing unique active users are linked by email; otherwise GLPI email actors are used without creating accounts. The selected authorized sender entity determines the ticket entity and signature without changing the active GLPI entity. GLPI business rules and mandatory ticket-template fields remain effective; a mismatch between the created ticket and sender entity or missing post-create permission blocks delivery. The ticket description starts with a single period (`.`) and the sent email is the first message followup. Creation notifications are suppressed. A durable per-action state and filesystem lock prevent repeat ticket creation and SMTP retries. Interrupted creation is fail-closed and needs manual inspection. Temporary uploads expire after 24 hours and are cleaned on the next new-email visit; no draft body is stored. Replies and proactive messages share Sendservice.
