# Troubleshooting

[Home](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Fehlerbehebung-DE) · [Administrator guide](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN)

## First: establish the delivery outcome

Check both columns in the **Email delivery log**. A browser error or missing followup is not proof of SMTP failure. Internal notes have no delivery log entry.

| Delivery (SMTP) | Timeline | Next step |
| --- | --- | --- |
| Unconfirmed | Pending | Investigate with an administrator before retrying. |
| Failed | Not recorded | Inspect the delivery error and correct the cause. |
| Sent | Recorded | The mail server accepted the email. If a status warning appeared, check the ticket status separately. |
| Sent | Pending or Failed | **Do not resend.** Check the timeline and ticket documents. |

SMTP success means the transport accepted the message, not guaranteed inbox delivery or a read receipt. After a crash, an interrupted request or an ambiguous transport result, reconcile with the mail system before a manual retry. Ticketmailer does not automatically retry partial failures.

With **New email**, the ticket may already exist even if delivery never started. Check the ticket ID or search by subject and creation time first. Do not create another ticket while the outcome is uncertain. A missing log entry alone does not resolve the outcome.

## Reply action missing or access denied

1. Confirm GLPI Superpowers and its Ticketmailer module are enabled and compatible with GLPI 12.0.x / PHP ≥ 8.3 plus GLPI host requirements.
2. Check the central interface, ticket UPDATE on the active profile, entity access, permission to read and update this ticket, and permission to add a followup.
3. Check entity/profile reply policy and global button visibility. A promoted or redirected native Answer may replace the separate entry point.
4. Reload after permission or configuration changes. Changing visibility does not bypass rights.

To email a solution, choose **Status afterwards → Solved** in the dock. There is no separate Ticketmailer Solution button. If **Solved** is unavailable, check status-transition rights, required fields and whether the ticket is already solved or closed. Do not change profile rights merely to bypass a correct lifecycle restriction.

## Create ticket opens email or blocks creation

Check **Ticket creation** for the active entity and profile, not the reply policy. In **Ticketmailer only**, start from **Create ticket**, not a linked item or Kanban. Check the sender, To address and required **Ticket details**. If the template cannot be applied, ask an administrator to check the category and template. After an SMTP error look for the existing ticket before trying again.

## Form rejected before sending

- **Invalid recipient:** use valid addresses and the documented separators. A malformed token rejects the whole request; it is not silently omitted. Limit To, CC and BCC to 50 entries combined.
- **No recipient:** ticket replies accept To, CC or BCC. New conversations require a To recipient.
- **Subject/body required:** provide a human subject and non-empty message. Hidden fields still need valid values.
- **Followup source unavailable:** select an active source that permits followups, or clear the optional selection.
- **Ticket status changed:** reload the form, review the current state and reapply the intended transition. A stale form is not sent.
- **Mailbox warning:** verify the matching active collector login. Confirm the override only if delivery to it is intentional.
- **Attachment too large or inaccessible:** reduce the combined size, check GLPI/PHP upload limits and verify access to the selected document. Removed or unreadable documents cannot be reused.

## SMTP fails or the message never arrives

Check GLPI’s SMTP host, port, TLS/authentication and the entity’s sender configuration. Ticketmailer has no separate credentials. Use the audit error and GLPI/mail-server logs to distinguish connection, authentication, sender-policy and downstream filtering problems.

Do not post credentials, tokens, full customer messages or unredacted recipient lists in an issue. SMTP success followed by spam filtering or a later bounce is not the same as an SMTP send failure.

## Message delivered, but ticket incomplete

Select the subject in the delivery log and check **Technical details**:

- **Followup creation:** the message was sent even if no timeline entry exists.
- **Document linking:** a followup may already exist. Since 2.6.2 its audit link is retained even when document linking fails.
- **Status change:** delivery or note creation may have succeeded while the requested status transition did not. Inspect the current ticket status and lifecycle rights.

Repair or document the missing GLPI state using normal authorized procedures. **Do not press Send again just to produce a followup, document link or status change.** For a new conversation, also check whether the new ticket already exists before starting another one.

## Sent attachment not offered in a later reply

Since 2.6.2, new uploads are saved as selectable ticket documents after sending. Upgrades do not backfill older uploads. Check document access, file readability and the followup link in the delivery log.

## Unexpected content, status or notifications

- Check entity defaults and personal preferences for template, signature and Waiting.
- If **Waiting** is preselected, choose **Unchanged** to preserve the current status.
- Without an explicit transition, 2.6.1 and later preserve status for replies and notes. Older code can behave differently.
- A solution template copies text to the clipboard. Paste it into the editor. Only **Status afterwards → Solved** requests the status change.
- Email followups suppress native notification delivery. Internal notes can still trigger native private-followup notifications.
- Full BCC visibility in the timeline and audit is intentional; see the [privacy policy](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN#privacy-retention-and-uninstall).

## Report a bug

Include plugin/GLPI/PHP versions, active profile/entity context, reproduction steps with synthetic data, expected/actual result, audit ID/status and whether SMTP delivery occurred. Use [GitHub Issues](https://github.com/rgruenewald/glpi-superpowers/issues). For security concerns, follow the [security policy](https://github.com/rgruenewald/glpi-superpowers/blob/main/SECURITY.md) instead of publishing sensitive details.
