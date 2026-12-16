<!-- markdownlint-disable MD013 -->

# User guide: Ticketmailer (GLPI Superpowers)

[Documentation home](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Benutzerhandbuch-DE) · [Installation and administration](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN)

Write an email from a ticket, start a new conversation, or add an internal note without leaving GLPI. The Ticketmailer module must be enabled. GLPI Superpowers 3.x requires GLPI 12.0.x and PHP 8.3 or later. See [version notes](https://github.com/rgruenewald/glpi-superpowers/wiki/Version-Notes-EN) for differences between versions.

The screenshots below are examples from the 2.4.0 test instance with synthetic tickets and example.test recipients. Available actions and fields depend on your permissions and the administrator's configuration. Button names may differ with the GLPI language; the email reply action may also be labelled **Answer**.

## Quick start

1. Open a ticket and choose **Email reply** or the configured **Answer** action.
2. Leave **Email** selected. Check To, CC, and BCC.
3. Write a subject and message, and add the files the recipient needs.
4. Check **Status afterwards** and any recipient warnings.
5. Choose **Send email** once. Check the **Email delivery log**.

> **BCC is not private inside GLPI.** Every ticket reader can see the full BCC list in the ticket followup and audit detail. BCC recipients are excluded from the email's visible To/CC headers.

## 1. Reply from a ticket

**Answer** opens the email editor beside the ticket timeline. Scroll each pane independently. Drag the divider or use the arrow keys to resize the panes. Double-click the divider or press Enter to reset the split.

In a narrow workspace, switch between the timeline and the editor. In the docked editor, **Hide editor** keeps your input on the open ticket page. **Discard changes** clears both the email and the internal note after confirmation. Do not reload the page if you want to resume writing.

![Earlier email reply dialog with recipients, ticket routing marker, editor, attachment area, and status switches](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/images/current/compose-en.png)

Missing action? Email replies require the GLPI central interface, entity access, permission to read and update the ticket, and permission to add a followup. Ask your administrator to check the reply policy too. Self-Service users can still reply through GLPI where permitted.

### Choose recipients

- **To:** ticket requesters are filled in by default.
- **CC:** ticket observers are filled in by default.
- Assignees are not automatically added.
- **BCC:** add recipients when they must not appear in the email's visible headers. Remember that ticket readers can still see them.

Use **+ CC** or **+ BCC** to reveal empty fields. To, CC and BCC allow **50 entries combined** per email.

Use addresses separated by commas, semicolons, or line breaks. For GLPI users, type at least two characters of a login, name, or default email address, then choose a suggestion. Suggestions respect entity visibility. External email addresses are also supported.

Check the recipient chips before sending. Use a chip's **×** to remove an address, or the field's clear button to empty the field. At least one valid recipient across To, CC, or BCC is required; a BCC-only message is allowed. Invalid non-empty address tokens cause an error rather than being silently removed.

### Subject and conversation routing

Write the subject text beside the fixed **[GLPI #ticket-id]** marker. The marker is normally included in the outgoing subject so GLPI can associate replies with the ticket.

Only enable **Sending options → Start a new conversation** when you deliberately want to omit that marker. **Replies may create a new ticket.** This option does not itself create another ticket when replying from an existing ticket.

A subject and non-empty message are required. Depending on the entity configuration, a ticket template may supply subject text and an editable signature. Check both before sending.

### Templates and knowledge base

Open **Templates and knowledge base**. Selecting an answer template, solution template or knowledge article copies the text to the clipboard. Place the cursor where you want the text and paste it. Selecting an item neither replaces your message nor changes the ticket status. Available templates and sources depend on configuration.

## 2. Files, inline images, and public history

### Upload a new file

Choose **Attach files** or drag files into the attachment area. Check the displayed selection before sending. GLPI's configured upload limits apply; oversized or rejected files must be corrected before sending.

Since 2.6.2, new uploads from successfully sent emails are stored as ticket documents and linked to the followup. You can reuse them in later replies without duplicating existing documents.

For inline images, use the editor's image controls, paste a copied image, or drag an image into the message body. Check its appearance before sending.

### Reuse ticket attachments

Open **Ticket files**. With more than five files you can filter the list. The count includes selected files hidden by the filter. If the ticket or its public followups have attachments, select the individual files you want to include. Open a file's link in a separate tab to check it first. Files from private followups are never offered or sent through this selection.

### Include public ticket history

Use **Preview public history** to review what recipients would see. Only **Include public history as text** adds it to the message. This option is off by default. Select files separately.

For earlier Ticketmailer emails, the quote includes the message text, not the generated recipient list (including BCC) or download links. If a linked entry no longer has a recognizable message body, the quote omits that entry. Addresses written in the message remain visible.

Private followups and their documents are excluded. Review the public history too: public ticket content may still contain information you do not want to share with these recipients.

## 3. Internal notes and switching modes

Choose **Internal note** on the ticket or switch to it in the editor. Both open GLPI's native private-followup form in the same dock as Email. It has no Ticketmailer email recipient fields or generated email signature. Write the note, add files if needed, check the status options, and use **Add internal note**. When you start with a note, recipient validation waits until you switch to **Email**.

![Earlier internal-note dialog using GLPI's private-followup editor and native Add action](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/images/current/internal-note-en.png)

The note is private under GLPI's native permissions and visibility rules. **It does not enter Ticketmailer's SMTP or audit pipeline. GLPI's configured native followup notifications still apply**, so do not assume that adding a private note can never trigger an email notification.

Switching between Email and Internal note keeps each form's entered text and attachments while the editor stays on the page. These are not saved drafts: do not rely on recovery after reloading, leaving the ticket, or ending the session.

[Watch: switch Email → Internal note → Email](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/videos/switch-modes.mp4) (about 7 seconds, English UI, silent).

*The real UI clip shows the recipient fields disappearing in note mode and the email text returning after switching back. It is trimmed at the start and end, plays at original speed, and does not show a send.*

## 4. Choose ticket status

Choose the status separately from the message type. Email requires a recipient. Clearing all addresses does not let you save a public entry without sending. To leave a private message, switch to **Internal note** and enter the text there.

Review **Status afterwards** before sending the email or adding the note. Options depend on the mode, ticket status and your permissions:

- **Unchanged** keeps the current status, even on solved or closed tickets where GLPI permits followups.
- **Waiting** may be preselected for email based on entity or user preferences. Choose **Unchanged** to keep the current status instead.
- To move the ticket to the assigned status, choose **In progress** where available.
- To email a solution, choose **Solved**, then **Send and solve**. Ticketmailer adds the GLPI solution after sending and recording the email. There is no separate Ticketmailer solution button. Choosing a template alone does not solve the ticket.

If the ticket status changed while the editor was open, reload before sending. Status changes happen after successful delivery or note creation. An SMTP failure does not change the status. A status change that fails after delivery does not trigger another SMTP attempt.

## 5. Mail collector warning

A recipient matching an active GLPI mail collector's email login triggers a warning. Sending to a collector can feed mail back into GLPI.

1. Check the address and remove or correct it when appropriate.
2. If it is intentional, explicitly confirm the mailbox override.
3. Submit again only after reviewing the warning.

The server rechecks the address and confirmation before sending. **The guard is best effort:** it compares exact normalized email logins, not aliases, forwarding rules, or non-email collector logins. No warning does not prove that an address is safe.

## 6. Send and check the result

Choose **Send email** once after reviewing recipients, subject, body, files, history, and status options. Ticketmailer makes one SMTP attempt through GLPI's existing mail settings; there is no automatic retry or delivery queue.

| Outcome | What it means | What to do |
| --- | --- | --- |
| Sent and recorded | SMTP succeeded and the email was added as a ticket followup. | Check the timeline or sent-email detail. SMTP success is not proof that the recipient read the message or that it reached their inbox. |
| Failed | The SMTP attempt failed. | Open the secure send detail and ask your administrator to investigate. There is no automatic resend. |
| Incomplete | SMTP succeeded, but a later GLPI step failed: followup creation or document linking. A followup may already exist. | **Do not resend.** The email has already been sent. Ask your administrator to resolve the missing ticket record. |

If the outcome is unclear, check both **Delivery (SMTP)** and **Timeline** in the **Email delivery log**. If delivery is **Unconfirmed**, investigate before retrying. If it is **Sent**, do not resend, even if the timeline is still **Pending**. A failed status change is reported separately. Check the ticket status in that case, even if the timeline shows **Recorded**.

### Ticket timeline and send log

A complete email send creates a normal public ticket followup containing the sender, time, To/CC/BCC, subject, message, and secure attachment links. That email followup does not trigger a second GLPI-generated notification email.

Open the ticket's **Email delivery log** tab, then select a subject to see the audit detail, delivery information, and linked files. Only ticket readers can view message details or open stored outbound attachments. This includes the complete BCC list.

![Earlier sent-email detail showing the full BCC list, message, and stored attachment](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/images/current/sent-detail-en.png)

Private notes remain native GLPI followups and do not appear as Ticketmailer email audit entries.

## 7. Start a new email without an existing ticket

If your administrator enabled **Ticketmailer only**, choose **Create ticket** instead of **New email**. Enter the acknowledgement even for a phone call or an in-person report. Under **Ticket details**, select the actual request source. The section opens automatically when required information is missing. Check the defaults again after changing sender, type or category.

In standard mode, choose **Assistance → New email**. In German GLPI installations the menu may be named **Helpdesk**. This is different from **Start a new conversation** in a ticket reply.

![Earlier New email page with Sender entity selection, recipient fields, editor, and Send action](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/images/current/new-email-en.png)

1. Choose **Sender**: the list contains authorized entities with a configured sender email address.
2. Enter at least one **To** recipient. Add a subject, message and any files.
3. Check the selected entity and signature.
4. Choose **Create ticket and send** once.

Choose **Cancel** to return to the ticket list without creating a ticket. Sending creates the ticket in the selected sender entity, then sends and records the email. To recipients become requesters and CC recipients become observers. BCC recipients do not become observers, but remain visible to ticket readers in the sent record. The ticket description contains a single period (`.`) to satisfy required-description rules. The message body is in the timeline.

Changing Sender determines the ticket entity and signature without switching your active GLPI entity. The action requires ticket create, update, and read rights for an authorized entity. If no valid sender is available, ask an administrator to check the entity email configuration and your rights.

If a failure happens after ticket creation, check the created ticket and send log before trying anything again. Do not create duplicate tickets or resend an email whose SMTP attempt already succeeded.

## 8. Limits and troubleshooting

- Ticketmailer is an outbound composer, not an inbox. It does not fetch mail or synchronize IMAP.
- It does not save persistent drafts, queue sends, or retry automatically.
- Email transport is configured in GLPI, not in Ticketmailer.
- Buttons, templates, source controls, status defaults, and timeline ordering can be configured by an administrator.
- A stored file requires ticket-read access even if you know its download URL.

For a problem report, provide the ticket ID, time, displayed outcome, and redacted error text. Never include SMTP credentials, real recipient lists, or private ticket content in a public issue.

[Installation and administration](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN) · [Security policy](https://github.com/rgruenewald/glpi-superpowers/blob/main/SECURITY.md) · [Back to documentation home](https://github.com/rgruenewald/glpi-superpowers/wiki/Home)

## More help

- [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN)
- [Administrator guide](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN)
- [Troubleshooting](https://github.com/rgruenewald/glpi-superpowers/wiki/Troubleshooting-EN)
- [Version notes](https://github.com/rgruenewald/glpi-superpowers/wiki/Version-Notes-EN)
