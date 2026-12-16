---
name: ticketmailer-compose-send
description: ticketmailer compose/send pipeline, recipients, audit intent, SMTP once, timeline followup, mailbox guard, ACL, public history.
---

# Skill: ticketmailer-compose-send

## When to use

- Compose UI, send POST, recipient validation, uploads, downloads
- Audit log shape, timeline followup, mailbox collision, reply policy UX
- Public ticket history and selected documents
- Anything touching ACs A1–A9-ish in the v2 contract

Paths below are relative to `plugins/ticketmailer/`. Canonical detail: `docs/specifications/glpi-ticket-email-client-v2/spec.md`.

## Entry surfaces

| Path | Role |
|---|---|
| `front/compose.php` | ticket dock content and direct fallback page |
| `front/send.php` | POST send |
| `front/new.php` | proactive email |
| `inc/composeform.class.php` | common initial and error form |
| `inc/composer.class.php` | message validation, uploads and delivery payload |
| `ajax/forward_preview.php` | public history preview, not a send action |
| `front/download.php` | attachment stream (ticket view ACL) |
| `front/log.php` / `log_entry.php` | audit list / detail |
| `ajax/validate_recipients.php` | live validation + mailbox warn |
| `ajax/upload.php` / `upload_image.php` | attachments / inline images |

## Ticket dock

- Email and Internal note use the same dock, never a modal. Keep their texts and files separate while mounted. No persistent drafts. Narrow layouts switch between timeline and editor.
- Email always requires a recipient. Reject obsolete public-save requests; never reinterpret one as a send. No unified replies switch or plugin Solution button.
- Native private notes bypass Ticketmailer recipients, audit and SMTP. Preserve GLPI private-followup permissions and notifications. Task and Document use native forms.
- Keep status unless a transition is selected. Validate at most one of waiting, assigned or solved against the current mode, ticket and rights. Changing recipients does not choose a transition. Recheck before delivery and before applying the status. For Solved by email, record the sent followup before creating the native solution. Never resend on status failure.

## Actor defaults (open compose)

- **To:** ticket requesters (alt email first, else default user email; skip empty)
- **CC:** observers only
- **Assignees:** not auto-added
- User may add internal users and external addresses to any field

## Recipient rules

- Split on supported delimiters; **reject** every malformed non-empty token (no silent drop)
- Normalize valid addresses; redisplay fields on error
- ≥1 valid address in To ∪ CC ∪ BCC required
- **BCC-only allowed for replies** (envelope recipient); proactive email requires To
- SMTP: BCC not placed on visible To/CC headers

## Mailbox guard

- Compare normalized recipients to active `glpi_mailcollectors` rows whose `login` is a valid email
- Best-effort only (no aliases/forwarding/non-email logins)
- AJAX: non-authoritative warning
- POST: recheck; require explicit override evidence; reject missing/false/forged/stale
- Audit stores override flag + matched logins JSON

## Send pipeline (order matters)

1. AuthZ (login + ticket update/followup) + CSRF
2. Validate subject, non-empty body, recipients, uploads, mailbox override
3. Create audit **intent**: `status=pending`, `timeline_status=pending`
4. **One** SMTP send via `PluginTicketmailerMailer` / GLPI SMTP config
5. On SMTP fail → `status=failed`, safe error, **no** success followup, surface failure
6. On SMTP ok → `status=sent`, store Message-ID
7. Create exactly one `ITILFollowup` (`itemtype=Ticket`) with full outbound content + secure attachment links, **`_disablenotif=1`**
8. On followup ok → `followups_id`, `timeline_status=recorded`
9. On followup fail → keep sent audit, `timeline_status=failed`, hard incomplete outcome (no SMTP retry)

**Forbidden on this path:** `NotificationEvent::raiseEvent`, `Notification::raiseEvent`, `NotificationMailing::send`, or other notification-delivery APIs.

## BCC visibility (locked)

- Full BCC list visible to every user who can read the ticket (timeline + audit detail)
- Compose UI must warn before send
- Not a privacy property — do not “fix” by hiding BCC from ticket readers

## Attachments

- Server-generated storage ids; user MIME/path not trusted
- Descriptors in audit JSON; URLs carry audit id + attachment id only
- `front/download.php`: resolve server-side; require `Ticket::canViewItem()` before stream
- Respect GLPI upload limits; no same-name overwrite of another attachment

## Reply policy

- Table: `glpi_plugin_ticketmailer_reply_policies`
- Precedence: exact entity+profile → entity default (`profiles_id` null) → global `available`
- Modes: `available` | `promoted` | `hide_native`
- Effective: if `hide_native` and no proven GLPI hide extension point → treat as `promoted` (never DOM/CSS hide)

## Public history (opt-in)

- Preview and send share History::render. Quote public messages, not the generated delivery headers, BCC or download links. Never substitute an audit body for a changed public followup.
- Attachments are selected separately. Never include private notes or their files.
- Preserve the reply token, raw fields, authorized uploads and current configuration after validation errors.

## UI / i18n

- GLPI-bundled rich text only
- Warn: BCC + attachments visible to all ticket readers
- Labels/errors: en + de gettext domain `ticketmailer`
