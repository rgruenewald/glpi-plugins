# Version notes

[Home](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Deutsch](https://github.com/rgruenewald/glpi-superpowers/wiki/Versionshinweise-DE) · [Releases](https://github.com/rgruenewald/glpi-superpowers/releases) · [Full changelog](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/CHANGELOG.md)

These notes explain the behavior relevant to users and administrators since the previous wiki, which described 2.4.0. They are not a replacement for release artifacts or the full changelog. Check your installed version before assuming an unreleased feature is available.

## Unreleased: replies in the ticket dock

Email and native private notes use the same dock but keep separate text. The unified replies setting and public save without sending are gone. Choose status separately. To send a solution, choose **Solved** in Email mode instead of looking for a Ticketmailer Solution button.

## GLPI Superpowers 3.0.0

GLPI Superpowers requires GLPI 12.0.x and PHP 8.3 or later within GLPI’s supported range. Ticketmailer is one of six modules, all off on a fresh install. For standalone installations follow the [offline migration](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/docs/migration.md) guide. Do not uninstall. Verify settings, delivery history and attachment access afterwards.

The remaining notes describe earlier Ticketmailer versions.

## 2.11.0: manual ticket creation

Administrators can route manual creation through Ticketmailer by entity and central profile. The default remains GLPI standard. The composer now includes ticket details and checks GLPI ticket templates. No schema migration is required.

## 2.9.0 source tree: deferred compose loading and docked editor

Check **Releases** for available packages. The 2.9.0 source tree includes these changes:

- Opening a ticket preloads only the email form when it is available. Solution, internal-note and their editors load when requested; the first such click can therefore wait for the request.
- Starting with an internal note does not validate email recipients until the user switches to Email.
- On wide ticket layouts, the email editor docks beside the timeline. The divider can be resized with dragging or arrow keys and reset with double-click or Enter. Narrow layouts switch between Timeline and Draft; unsupported layouts use the dialog.
- Hide editor and Discard changes apply to the current page only. They do not create persistent drafts.
- The delivery log separates SMTP delivery from timeline recording. Do not resend a sent email to repair a missing timeline entry.

## 2.8.0: sending permissions and recipients

Sending requires a central-interface profile with ticket update rights. Self-Service retains native replies. To, CC and BCC allow 50 entries combined. Ticket actions are grouped on small screens.

## 2.7.x: GLPI 12 and new tickets

GLPI 12 became the primary platform in 2.7.0. Version 2.7.1 fixes a loading error on GLPI 11. Since 2.7.2, **New email** sets the description to a single period to satisfy required-description rules. The message body is in the timeline.

## 2.6.2: sent attachments

New uploads from successful sends become reusable ticket documents. Existing documents are not duplicated and old uploads are not backfilled. Automatic document linking suppresses native notifications. If linking fails, the existing followup reference is retained and SMTP is not repeated.

## 2.6.1: status preservation and lifecycle checks

- Replies and internal notes preserve the ticket status unless an explicit transition is selected, including on solved/closed tickets where GLPI allows communication.
- Native followup rights, lifecycle transitions and required solve fields are validated before SMTP or note creation.
- Solved remains visible but disabled when unavailable. A form based on an outdated ticket status is rejected.
- A status change that fails after delivery is reported without resending the email.

## 2.6.0: expanded internal-note composer

Internal notes can use attachments, followup source and explicit status actions, subject to native rights. The composer offers followup, task and solution templates. Inserting template text is not equivalent to creating a task or solving the ticket. Native private-followup notifications remain distinct from composed-email delivery.

## 2.5.0: interface configuration

Administrators can configure labels, icons, tooltips and visibility for compose buttons and fields. Native Answer can be routed to Ticketmailer. Visibility settings do not bypass server-side permissions or validation.

## 2.4.0: documentation baseline

The existing screenshot examples originate from this generation of the composer. Current permissions, status validation and attachment persistence may differ from the pictured controls. The text in these pages takes precedence over screenshot details.
