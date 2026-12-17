# Administrator guide

[Home](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN) · [User guide](https://github.com/rgruenewald/glpi-superpowers/wiki/User-Guide-EN)

## Configure modules

Open **Setup → Plugins → GLPI Superpowers** with configuration update permission. All five modules start off on a fresh install. Click a tile to open the module settings. The switch on a tile turns the module on or off immediately. Turning a module off preserves its settings. Reload any open pages.

Expand the profile row on each feature to select profiles. The count stays visible when the list is collapsed. On upgrade, shortcuts, the start page and ticket details inherit the former shared selection. You can then change them independently. Previously unrestricted features remain available to all eligible profiles. Profile switches never grant GLPI rights. Menu position and the mini dashboard remain GLPI system defaults.

**Incomplete** indicates missing options or profiles. **Blocked** means GLPI email rules prevent agent notifications. Open the tile to see the cause.

**Navigation & Appearance → Menu & layout:** Place the main menu on the left or at the top. This directly changes the GLPI system default for the central interface. Personal settings take precedence. The page reloads after saving the menu position or header. Table spacing previews compare single-line results in the same space. The actual row count depends on the content.

Under **Header & navigation**, choose **Superpowers** or **GLPI standard**. With Superpowers, **Compact** puts shortcuts in a single row for the top menu where all page actions remain accessible. **Expanded** keeps the second row. **GLPI standard** restores native navigation without changing Ticket Workspace, logo or colors. Profiles outside the selection use GLPI navigation. Switching to the standard keeps the selected profiles and shortcuts for later use.

In the editor, select **+** to search available GLPI main menu entries and click a result to pin it. Remove a shortcut with **×** or drag it to reorder. On the keyboard, focus its handle and use **Alt + Left/Right**. Edits save immediately. Existing shortcuts are retained.

The selection applies to all assigned profiles. Only destinations available to the current profile appear. Use **GLPI menu** to access the original menu, including items that do not fit, and **Superpowers** to switch back.

**Logo & colors:** Drop a PNG, JPG or WebP file (up to 2 MB) onto the logo area or click **Choose logo**. Alternatively, enter a direct HTTPS image link under **From URL** and click **Import logo**. The browser fetches the image once. If the image server blocks access, upload the file instead. The logo is public, but the URL is not stored. Preview rectangular, rounded and circular shapes. GLPI Superpowers stores only a scaled PNG copy. **Use GLPI logo** removes the custom logo without changing colors.

Logo, shape and color changes save immediately for the central interface, self-service and sign-in page. Reload other open pages to see them. **Light mode** and **Dark mode** switch only the palette being edited. Select a color tile, **Custom colors** or **GLPI** to follow personal GLPI preferences. Check contrast warnings when choosing custom colors. Disabling the module suspends overrides without deleting them.

**Start page & links:** Choose **Ticket overview** or **GLPI standard** separately for the logo destination and the start page. Set profiles directly under each picture selection. Once per session, selected profiles start with their personal default ticket search if accessible. Otherwise, the configured start view applies. Open **Start view** and select a filter from the ticket overview groups. The selection saves immediately. Private searches are not available here. If that search is inaccessible too, the ticket overview opens. Direct links with query parameters are preserved.

Select a view by clicking its picture. A green border and check mark indicate your selection. Use the magnifier to enlarge an image without selecting it. Pictures, switches and lists save changes immediately. Wait for **Saved**. If saving fails, check your selection and choose **Retry**. Use **Save** for manual changes to **Search filters (JSON)**.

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

Select Ticketmailer profiles under **Replies and timeline**. Other profiles use native GLPI ticket actions. The selection does not change agent notification recipients or read access to existing delivery history.

Under **Template by entity**, changes apply immediately to the selected entity. Choose **Inherit from parent** to use the parent entity’s template.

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

In **Ticket creation**, choose an entity default or an exception for a central profile. The profile setting takes precedence over the entity default. **GLPI standard** keeps native creation and **New email** separate. It is the initial setting and also restores native creation for an individual profile. The reply policy is independent.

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
