# Changelog

## Unreleased

* Email and native private notes share one ticket dock with separate text. Narrow layouts switch between the timeline and editor. No persistent drafts.
* Removed the unified replies setting and public save without sending. Email requires a recipient.
* Choose status separately: keep the current status or select waiting, assigned or solved where permitted. To send a solution, select Solved instead of using a separate plugin button. Task and Document still use native GLPI forms.

## [3.0.0]

### Breaking change

* Ticketmailer now requires GLPI 12.0.x and PHP 8.3 or later, within the PHP range supported by your GLPI release. Version 2.11.0 is the last package for GLPI 11.0.x.

### Changes

* Separate public saves, native ticket updates and outbound delivery. The reply dialog still switches between Save and Send based on recipients when combined replies are enabled. Private notes remain native to GLPI.
* Report delivery, timeline and status outcomes separately. Do not resend a message accepted by the mail server if a later step fails.

### Upgrade notes

* Back up the database, configuration, plugin files and documents. On GLPI 11, deactivate Ticketmailer and upgrade GLPI and PHP first. Update the plugin in place, then activate it and check existing settings, delivery logs and attachment access. Do not uninstall: that removes plugin data. No new schema migration is required from 2.11.0.

## [2.11.0](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.10.0...v2.11.0) (2026-12-15)

### Features

* Enable **Combine replies and solutions** under Ticket actions to put Answer and Internal note side by side. Choose Solved in the reply to record a GLPI solution. With no To, CC or BCC address, Save records a public entry without email. Use Internal note for private information. Embedded images and mail history require recipients.
* Optionally use Ticketmailer for manual ticket creation by entity and profile. Standard creation remains the default. Collector and API requests stay on their original paths.

### Upgrade notes

* Finish drafts and back up the database, plugin files and documents. Replace the plugin, run the GLPI plugin upgrade and reload open pages. Neither feature is enabled automatically. No new schema migration or SMTP configuration is needed from 2.10.0.
* GLPI 12.0.x remains primary and 11.0.x remains supported. Check the ticket and delivery log before retrying an incomplete operation.

## [2.10.0](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.9.1...v2.10.0) (2026-12-15)

### Features

* View the timeline beside the reply on wide workspaces, above it at medium widths, or switch between timeline and draft on small screens. Resizing keeps the current draft, recipients, attachments and options in place.
* Switch between email and internal notes with a segmented control. Find templates and sending options above the editor, and preview public history by enabling **Include history** beside the attachment controls. Turn it off again to omit the history. Ticket files remain a separate selection.

### Upgrade notes

* Finish open drafts, back up the database and plugin files, replace the package and run the GLPI plugin upgrade. Reload open ticket pages to pick up the updated styles and scripts.
* No database migration or changes to permissions or SMTP configuration are required. GLPI 12.0.x remains primary and 11.0.x remains supported.

## [2.9.1](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.9.0...v2.9.1) (2026-12-13)

### Fixes

* Keep valid attachments and inline images after validation errors. Missing uploads now block sending instead of being silently omitted.
* Reject stale mailbox confirmations and repeated submissions of the same reply form. A new form is a separate send action.
* Report SMTP acceptance even when recording the outcome fails. Check the ticket and delivery log rather than resending.

### Upgrade notes

* Back up the database and plugin files, finish open messages before upgrading, replace the package and run the GLPI plugin upgrade. Reopen any old reply forms to obtain a submission token.
* No new schema migration, permission or SMTP configuration is required. GLPI 12.0.x remains primary and 11.0.x remains supported.

## [2.9.0](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.8.0...v2.9.0) (2026-12-13)

### Changes

* Opening a ticket now prefetches only the email form when available. Solution, note requests and their editors wait for a click, so the first solution or internal-note click waits for that request. A private note does not validate email recipients until you switch to email.

### Upgrade notes

* Back up the database and plugin files, replace the package and run the GLPI plugin upgrade. No new schema migration, permission or SMTP configuration is required.
* GLPI 12.0.x remains primary and 11.0.x remains supported.

## [2.8.0](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.7.3...v2.8.0) (2026-11-26)

### Security

* Enforce native GLPI permissions for outbound email and scope recipient lookup and validation to an authorized compose context. Self-Service users retain native ticket replies.
* Sanitize stored email HTML when saving and displaying audit records, including older records, and enforce ticket and entity visibility on audit endpoints.
* Limit each outgoing email to 50 To, CC and BCC recipient entries combined.

### Changes

* Group ticket email actions on mobile.
* Warn senders that BCC recipients remain visible to ticket readers even though they are hidden from other mail recipients.

### Upgrade notes

* Back up the database and plugin files before replacing the package and running the GLPI plugin upgrade. GLPI handles schema migrations; no manual SQL or additional plugin permission is required.
* Verify that the central-interface profiles expected to send have native ticket UPDATE and access to the relevant tickets and entities. GLPI 12 remains primary and GLPI 11 remains supported.

## [2.7.3](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.7.2...v2.7.3) (2026-11-16)

### Build and verification

* Reduce local release verification time by overlapping independent security, PHP and GLPI checks after isolated UI performance measurements. Split each GLPI version across two independent test stacks, with serial tests inside each stack and checked exhaustive coverage.
* Isolate release assets and browser evidence per run, record per-step timings, and avoid redundant full verification immediately before a publisher dry-run. Mandatory pre-push and publication checks remain unchanged.
* Wait for the authenticated landing page before compose E2E tests navigate again.

### Upgrade notes

* This release changes development and release tooling, not runtime ticket or email behavior. No database migration or administrator configuration change is required. Back up the database and plugin files before replacing the package as usual.
* GLPI 12 remains primary and GLPI 11 remains supported; compatibility requirements are unchanged. The release gate targets GLPI 12.0.2 and 11.0.8, with unit tests on PHP 8.2–8.5.
* Developers running local verification now use four isolated GLPI stacks by default. Resource-constrained machines can select the documented serial settings without dropping any gate.

## [2.7.2](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.7.1...v2.7.2) (2026-11-16)

### Bug Fixes

* **compose:** initialize descriptions of tickets created through New email with a single period (`.`), instead of an empty value, so a required description does not block subsequent ticket edits. The email body remains in the timeline without duplication.

### Upgrade notes

* Back up the database and plugin files before replacing the plugin package. No database migration or configuration change is required. Existing tickets are unchanged; manually fill their description if it is empty and required by the ticket template.
* GLPI 12 remains primary and GLPI 11 remains supported; compatibility requirements are unchanged.

## [2.7.1](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.7.0...v2.7.1) (2026-11-16)

### Bug Fixes

* **glpi:** fix a fatal inheritance error when loading the plugin on GLPI 11. Remove plugin redeclarations of `CommonGLPI::$rightname` so the log tab and plugin descriptor inherit the untyped GLPI 11 or typed GLPI 12 property. Explicit access checks remain in place.

### Upgrade notes

* GLPI 11 installations affected by an HTTP 500 after enabling 2.7.0 should upgrade to 2.7.1. Back up the database and plugin files before replacing the plugin package. No new database migration or configuration change is required.
* GLPI 12 remains the primary runtime; GLPI 11 remains supported. Regression tests cover both parent-property definitions. The release gate targets GLPI 12.0.2 and 11.0.8; GLPI 11.0.11 was the reported failing production version and is not a separate automated test target.

### Build and verification

* Harden the local release toolchain with pinned inputs, PHP 8.2–8.5 checks, local security analysis, packaged GLPI 12/11 integration and deterministic package/SBOM verification.

## [2.7.0](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.6.2...v2.7.0) (2026-11-13)


### Features

* **glpi:** add GLPI 12 support and migrate test instance ([#72](https://github.com/rgruenewald/glpi-ticket-email-client/issues/72)) ([8fe0d3c](https://github.com/rgruenewald/glpi-ticket-email-client/commit/8fe0d3c04bba661b00dda9bcda4fc852cbbcbb75))


### Bug Fixes

* **compose:** enable Escape dismissal and readable sender options ([4ba431a](https://github.com/rgruenewald/glpi-ticket-email-client/commit/4ba431af7343019c79739f45e21b5faee20a16ed))

## [2.6.2](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.6.1...v2.6.2) (2026-10-29)


### Bug Fixes

* **attachments:** persist sent files as ticket documents ([#63](https://github.com/rgruenewald/glpi-ticket-email-client/issues/63)) ([d674911](https://github.com/rgruenewald/glpi-ticket-email-client/commit/d67491126e5fe99b1b9944279de4420693098168))

## [2.6.1](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.6.0...v2.6.1) (2026-10-22)


### Bug Fixes

* **timeline:** preserve ticket status during replies and notes ([#56](https://github.com/rgruenewald/glpi-ticket-email-client/issues/56)) ([106c22d](https://github.com/rgruenewald/glpi-ticket-email-client/commit/106c22da1db1c55060b0956f9e9d66681ac22c2a))

## [2.6.0](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.5.1...v2.6.0) (2026-10-21)


### Features

* **compose:** configure sender entity hierarchy labels ([871e198](https://github.com/rgruenewald/glpi-ticket-email-client/commit/871e198e1bf9a3a0d24056ff2221f50529450177))
* **compose:** configure sender entity hierarchy labels ([fc1ea09](https://github.com/rgruenewald/glpi-ticket-email-client/commit/fc1ea099ad2fe94c6fada823fa05f189312403bf))

## [2.5.1](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.5.0...v2.5.1) (2026-10-21)


### Bug Fixes

* align catalog license and tags with directory schema ([7cceecf](https://github.com/rgruenewald/glpi-ticket-email-client/commit/7cceecf280c38cc260af77043928e84284b85f6d))
* align catalog license and tags with directory schema ([bf6475f](https://github.com/rgruenewald/glpi-ticket-email-client/commit/bf6475f0eccd627d459d308ad94d301778717906))
* **compose:** show names and email addresses in recipient lookup ([c55734d](https://github.com/rgruenewald/glpi-ticket-email-client/commit/c55734d59bb4e16685df5f7dd3b8ad165e6c46e3))
* **compose:** show names and email addresses in recipient lookup ([aa91eee](https://github.com/rgruenewald/glpi-ticket-email-client/commit/aa91eee51f74c14cf4c2cfb18b13659967b0af1a))
* emit directory description language elements ([08743bc](https://github.com/rgruenewald/glpi-ticket-email-client/commit/08743bcab70288ed57c9275d5f149158d5cc904f))
* emit directory description language elements ([0bf0d04](https://github.com/rgruenewald/glpi-ticket-email-client/commit/0bf0d0451b5d4c3fd4dc73f4bb881c4d0f43e34c))

## [2.5.0](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.4.0...v2.5.0) (2026-10-19)


### Features

* prepare verified GLPI directory catalog updates ([20df4fa](https://github.com/rgruenewald/glpi-ticket-email-client/commit/20df4fa4f8efb563ad80a06977a1e145934f92a4))
* prepare verified GLPI directory catalog updates ([11f4678](https://github.com/rgruenewald/glpi-ticket-email-client/commit/11f467812200f3ee722baedc315fdd6266ebc1ce))


### Bug Fixes

* align email and internal note compose toolbars ([e99cb3d](https://github.com/rgruenewald/glpi-ticket-email-client/commit/e99cb3d626cab1b0137fab674011c8756c9b8096))
* align email and internal note compose toolbars ([de5ba99](https://github.com/rgruenewald/glpi-ticket-email-client/commit/de5ba99836776cbfd34bdd1e120e533bd39f3221))
* prevent stretched ticket timeline action buttons ([4a73eaa](https://github.com/rgruenewald/glpi-ticket-email-client/commit/4a73eaa0fe3ee23be77ec62ce839922a7a1c6dde))
* prevent stretched ticket timeline action buttons ([358a911](https://github.com/rgruenewald/glpi-ticket-email-client/commit/358a9111465d467e5599316b75ae4576b6ea9f63))

## [2.4.0](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.3.2...v2.4.0) (2026-10-19)


### Features

* **dev:** add foreground environment with guarded schema updates ([dbe1aed](https://github.com/rgruenewald/glpi-ticket-email-client/commit/dbe1aed52be913eb0cb8f76b657a1cd5ee17ff5d))
* **dev:** add foreground environment with guarded schema updates ([c4e822e](https://github.com/rgruenewald/glpi-ticket-email-client/commit/c4e822e133d678dba809d0e3b8e6cbb071d6d6d2))

## [2.3.2](https://github.com/rgruenewald/glpi-ticket-email-client/compare/v2.3.1...v2.3.2) (2026-10-19)


### Bug Fixes

* **ci:** route anonymous requests through integration base URL ([a54ff31](https://github.com/rgruenewald/glpi-ticket-email-client/commit/a54ff31ddde3d426ebbfce4875283be5d29cb86c))
* **ci:** use configured endpoint for anonymous browser check ([a07fbb5](https://github.com/rgruenewald/glpi-ticket-email-client/commit/a07fbb57ab4a95f355eca164bd16d8b14dcbe894))
* **release:** synchronize canonical version file with Release Please ([648fa32](https://github.com/rgruenewald/glpi-ticket-email-client/commit/648fa3240885aa46efefe3f768be64930877064e))
* **release:** synchronize canonical version file with Release Please ([83f1ce7](https://github.com/rgruenewald/glpi-ticket-email-client/commit/83f1ce71636e7c5c54e9749c9847920a511f1648))

## Changelog

Release Please maintains entries for releases created by this process.
The initial development baseline is 2.3.1, not a previously published release.
No historical tags or release notes have been reconstructed.
