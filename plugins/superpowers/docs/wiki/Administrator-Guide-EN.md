# Administrator guide

[Home](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN) · [User guide](https://github.com/rgruenewald/glpi-superpowers/wiki/User-Guide-EN)

## Configure modules

Open **Setup → Plugins → GLPI Superpowers** with configuration update permission. All six modules start off on a fresh install. Enable the modules you need and expand their options. Navigation and Ticket Workspace share agent profiles and saved searches. Select notification recipient profiles separately. The status reflects your current selection. “Incomplete” indicates missing options or profiles. “Blocked” means GLPI email rules prevent agent notifications. Save all module changes together. If validation fails, correct the highlighted section without re-entering the other settings. Reload open pages.

**Navigation:** Set the logo destination to the ticket list or keep the GLPI default. Selected central agent profiles also get shortcuts and can start on the ticket list once per session. Direct links with query parameters are preserved.

**Appearance:** Enable compact tables to fit more rows on screen. Save and reload the view.

Other module guides:

- [Ticket Workspace](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-EN)
- [Knowledge Base](https://github.com/rgruenewald/glpi-superpowers/wiki/Knowledgebase-EN)
- [Agent Notifications](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-EN)

## Ticketmailer: scope and permissions

Ticketmailer is a ticket-context email client, not a mailbox or notification engine. It has no IMAP reader, draft storage, or SMTP settings of its own. Recipient suggestions for visible GLPI users are available from two typed characters. Incoming replies still depend on your GLPI mail collectors and routing setup.

Sending requires native ticket `UPDATE` on the active central-interface profile. Replies also require entity access, read and update access to the ticket, and permission to add a followup. For **New email**, GLPI checks creation rights and verifies read and update access to the new ticket before delivery. Reply policy cannot grant rights. Administration requires GLPI configuration rights.

## Outbound transport and sender

Configure and test SMTP in GLPI’s core email settings. Ticketmailer uses `GLPIMailer` directly and does not queue the composed message through GLPI’s notification engine. It makes one SMTP attempt per send request; it is not a guaranteed exactly-once delivery service across user retries or network failures.

For a reply, GLPI resolves the From address and display name from the ticket’s entity. For a new outgoing conversation, the selected sender entity determines the sender, template, signature, preferences and eventual ticket entity. Users may select only accessible entities. An invalid sender or unavailable entity blocks sending.

Changing a sender entity rebuilds entity-specific defaults while preserving the typed subject, recipients and message. Advise users to check these fields again before sending.

## Global and entity settings

Open the plugin configuration from GLPI plugin administration. Use **Save global settings** for **Replies and timeline**, ticket actions and email editor controls. Under **Template by entity**, save each assignment separately. Choose **Inherit from parent** to use the parent entity’s template.

**Save each section separately.** With JavaScript enabled, changes to other sections stay on the open page. Save them before leaving. Without JavaScript, edit and save only one section at a time.

| Setting | Purpose |
| --- | --- |
| Notification template | Supplies the initial subject and editable signature without enabling notification-engine delivery. |
| Signature | Rich-text signature with supported variables. A non-empty signature is resolved through the entity ancestry. |
| Preselect waiting status | Sets **Status afterwards** to **Waiting** where permitted. |
| Newest timeline entry first | Controls the displayed timeline order. |
| Reply policy by profile | Makes the email action available, promotes it, or requests native-answer replacement. |

Where supported, users can save preferences for the effective template, signature and default Waiting behavior. These preferences are settings, **not drafts**. Entity configuration and user preferences can therefore explain why two users see different initial content.

Hiding fields changes neither permissions nor server validation. Check that required inputs are available or have valid defaults.

## Manual ticket creation

In **Ticket creation**, select an entity and save its default or an exception for a central profile. The profile setting takes precedence over the entity default. **GLPI standard** keeps native creation and **New email** separate. It is the initial setting and also restores native creation for an individual profile. The reply policy is independent.

With **Ticketmailer only**, **Create ticket** and the ticket list’s **Add** open the email composer. There is no separate **New email** entry or option to skip the acknowledgement. Native form submissions, Kanban quick creation and linked creation are blocked. Existing tickets, Self-Service, mail collectors, APIs and automated creation are unaffected.

Before enabling this mode, test the sender address, SMTP, ticket creation, read and update rights and the effective GLPI ticket templates for each affected profile. Start with one profile. If a template requires unsupported fields, creation stops rather than opening the native form.

## Reply policy and native Answer

Policies are evaluated for the ticket’s entity and active profile. Precedence is exact entity/profile policy, then entity-wide policy, then the global default (available).

| Mode | Effect |
| --- | --- |
| Available | Offers Ticketmailer alongside GLPI’s native reply. |
| Promoted | Presents Ticketmailer as the preferred reply action. |
| Hide native | Requests replacement through a supported GLPI extension point. If no verified extension point is available, the effective behavior falls back to promoted. |

Ticketmailer replaces native actions only through supported GLPI hooks. It neither patches core nor hides the native reply through DOM or CSS.

Email and Internal note share the ticket dock without a separate setting or another plugin. The two texts stay separate and are not saved as drafts. Ticketmailer requires a recipient for email and cannot save a public entry without sending. Task and Document use native GLPI forms. Native actions, including Solution, depend on GLPI permissions.

## Templates, signatures and followup source

Answer and solution templates copy text to the clipboard. Selecting one changes neither the email editor content nor the status.

Ticket, agent and entity variables are listed in **Available variables** in the settings UI. Values unavailable in the current context render empty. Template and signature HTML is sanitized. Verify templates with a synthetic ticket in each relevant language and entity.

The optional followup source must be active and allowed for followups. **Status afterwards → Solved**, not merely selecting solution-template text, performs the explicit solve action where GLPI permits it. Required fields and lifecycle rights are checked before delivery.

## Recipient defaults and mailbox guard

- To: ticket requesters. CC: ticket observers. BCC: empty. Assigned technicians are not added to CC automatically.
- Recipients are validated and deduplicated server-side, ignoring case, with To → CC → BCC precedence.
- A ticket reply needs at least one recipient in To, CC or BCC. A new outgoing conversation requires at least one To recipient. The limit is 50 entries across To, CC and BCC combined.
- A recipient matching an active GLPI collector’s valid-email login blocks sending until the user explicitly confirms the warning on a CSRF-protected submission.

The mailbox guard is **best effort**: aliases, forwarding, non-email logins, inactive collectors and some mailbox configurations are not detected. It is not loop prevention. Configure and monitor incoming mail separately.

## Timeline, status and notification behavior

A successful email is represented by a standard GLPI followup containing recipients, full subject, message and secure attachment links. The followup is created with `_disablenotif=1`: the composed SMTP email is the recipient delivery, and the followup must not fan out another native email.

Without a requested transition, replies and notes preserve the current ticket status. Waiting, assigned and solved depend on mode and native lifecycle rights. For email, Ticketmailer adds the native solution only after delivery and timeline recording, not via a separate plugin button. A stale form whose ticket status has changed is rejected before sending. An error after delivery is reported without an SMTP retry.

Internal notes are native private followups, without the email recipient fields or send audit. **Native private-followup notifications can still apply** to authorized internal users. Do not promise that notes generate no notifications at all.

## Attachments and storage

Uploads and selected ticket documents are subject to ticket/document access checks and GLPI’s upload-size limit. Followup download links enforce ticket read permission and do not expose raw storage paths.

Since 2.6.2, Ticketmailer also stores successfully sent uploads as GLPI ticket documents and links them to the created followup. Reused existing documents are not duplicated; automatic native notifications for these document links are suppressed. There is no migration that backfills older sent uploads into ticket documents.

A post-send document-link failure produces a partial-error result, keeps the existing followup link, and does not retry SMTP. Check both the timeline and the ticket’s documents before recovery.

## Privacy, retention and uninstall

**Full BCC addresses are visible to every ticket reader in the followup and audit detail.** BCC is excluded from the email’s visible To/CC headers only. Review this with data owners before deployment.

The plugin stores recipient lists, subject, sanitized HTML/plain text, attachment metadata, audit status, configuration and preferences in GLPI’s database. Files are stored under `GLPI_PLUGIN_DOC_DIR/superpowers/`; current code can additionally create core GLPI document records for sent files. Include the relevant database and GLPI files in backups. No automatic expiry or retention cleanup is provided.

Uninstalling drops plugin tables, including the audit log. Disabling retains them. Decide retention and export requirements before uninstalling. See [installation and removal](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN).

## Operational checks

Use [troubleshooting](https://github.com/rgruenewald/glpi-superpowers/wiki/Troubleshooting-EN) for failures and the [version notes](https://github.com/rgruenewald/glpi-superpowers/wiki/Version-Notes-EN) for version-specific behavior. Report bugs with versions, audit ID/status and sanitized reproduction steps, never SMTP credentials or real customer message contents.
