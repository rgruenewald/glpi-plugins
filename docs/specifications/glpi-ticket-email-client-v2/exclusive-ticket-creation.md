# Exclusive manual ticket creation (A14 extension)

Status: implemented in 2.11.0.
This document does not change the shipped A14 contract. Ticketmailer 3.x targets GLPI 12 only. The dual-version evidence below describes 2.x.

## Feasibility and limits

Static inspection of the release sources [12.0.3](https://github.com/glpi-project/glpi/tree/12.0.3)
and [11.0.14](https://github.com/glpi-project/glpi/tree/11.0.14). References below are
relative to those trees, in that order. Lines identify integration candidates, not a
stable API guarantee.

| Surface | Evidence (12 / 11) | Consequence |
| --- | --- | --- |
| Create ticket and list plus | src/Ticket.php:152 / 145, src/CommonGLPI.php:543 / 475, src/Html.php:1233 / 1647 | Use redefine_menus on the central menu to change create_ticket.page and ticket.links.add together. Remove only the plugin's duplicate entry. |
| Cached menu and search | src/Html.php:1042,5846 / 1456,6342 | Menu search reads the session cache. A header change alone does not prove that stale links or duplicate results disappear. Test warm sessions. |
| Native controller | front/ticket.form.php:76,277-296 / 75,285-304 | The same endpoint handles add POST, existing items, contextual creation and global Kanban. Never redirect by filename or missing ID alone. |
| Initialization | src/Glpi/Kernel/ListenersPriority.php:79-83 / 75-78, src/Plugin.php:431 / 433 | Session starts before post_init. Probe a narrow redirect for authenticated central creation GETs. This is a boot hook, not a dedicated route override. Verify request identity and session validity before relying on it. |
| Native writes | src/CommonDBTM.php:1348 / 1345 | pre_item_add can stop an add by clearing input. It applies to other channels too. Prove a guard restricted to native interactive creation, never a global ban on Ticket::add. |
| Ticket templates | src/CommonITILObject.php:2475,3017,8449 / 2461,3062,8519 | Resolve effective template from entity, type and category (including category 0). Apply enforceReadonlyFields as native add does. The mandatory branch uses getTemplateFormFieldName() and checks defined fields; missing keys cannot be assumed safe. |

Pre-change baseline: setup.php registers menu_toadd. PluginTicketmailerProactive::getMenuContent
links to front/new.php. Its ticketInput builds actors, title, placeholder description,
entity and notification suppression, but supplies neither category nor template key.
front/send.php:305-313 checks CREATE and calls add without the native controller's
explicit readonly step. This is a verification gap against A14, not proof that all
rules are bypassed. Test a mandatory field outside the current payload first.

## Implementation and evidence

The plugin stores creation policy in GLPI Config under plugin:ticketmailer,
using creation_<entity>_<profile> (profile 0 is the entity default). No new
schema or migration is needed. No setting means standard. The configuration
page saves each entity separately; reply settings are independent.

The central menu hook and post_init redirect point at front/new.php.
The Ticket add hooks check the native ticket controller and ajax/kanban.php
before preparation and after business rules. Linked creation is refused, not
converted to an unrelated outbound message. The composer uses the same
server-side details resolver for display, changes and send, including standard
mode's New email action. Assignment supports a single authorized technician.
Templates requiring unsupported fields or conflicting with the A14 payload
block submission. This is intentionally more restrictive than the native form.

On 12.0.3 and 11.0.14, tests/e2e/exclusive-creation.spec.js covers cached menu
and search, the direct URL, contextual links, stale native add, single and bulk
Kanban writes, sender changes, category selection, retention of valid user edits
during refresh, new defaults after invalidating a location, mandatory location and its focus recovery, hidden impact, readonly
urgency, invalid and authorized assignment, the stored phone source, Mailpit,
public followup and rollback via the configuration form. With native email
notifications enabled, manual and category assignment queue nothing and an ordinary update queues
mail. The suite also covers expired sessions, forged targets and SMTP outage. The full
tests/e2e/compose.spec.js suite also passed on both versions, including validation
recovery, single delivery, SMTP outage and channel isolation.

Additional live probes on both versions confirmed:

- A temporary /glpi prefix served the composer link, created the ticket and
  delivered its acknowledgement; the temporary Apache configuration was removed.
- A central profile switch changed the entry according to the selected profile's
  policy while an explicit standard profile kept the native form.
- Logged-out expired sessions redirected to Access Denied and created nothing,
  with and without the remember-me cookie.
- A forged native add targeting an exclusive child entity from a standard entity
  was stopped with an error and created no ticket.
- An API ticket create and update and a POP3 MailCollector import from a known
  sender completed unchanged, with zero Ticketmailer audit logs or mails.
- An SMTP outage during exclusive creation left one ticket, one failed pending
  audit and no public followup, and surfaced the failure to the user.

The subdirectory, profile and noninteractive route checks in
tests/interface-regressions.php remain doubles. Prefix, profile switch, API and collector probes are local
fixture evidence, not automated in CI. Repeat them for release candidates.

## Acceptance criteria

### C1. Policy and permissions

- Configuration requires GLPI configuration UPDATE and CSRF protection. Two modes:
  GLPI standard (current parallel entries) and Ticketmailer only. Resolve exact
  entity/profile, then entity default, then standard. An explicit standard override
  beats an exclusive entity default. Keep reply policy independent. Installation and
  upgrade must preserve existing behavior until explicitly enabled.
- Evaluate the central user's active profile and entity for entry. Recheck the
  actual target entity on submission, including a different authorized sender or
  native target. A change of profile, entity or policy must not allow stale forms to
  bypass restrictions. Never alter the session's active entity permanently.
- Require existing proactive rights, including ticket creation, read and update.
  Warn administrators about incompatible profiles. If access is lost in exclusive
  mode, deny creation with an explanation, not a silent fallback to native creation.

### C2. One interactive entry

- In exclusive mode the central menu, ticket list plus, menu search and direct
  native new-ticket links open the existing composer as Create ticket. Show no
  separate New email entry. Opening or cancelling writes no ticket and sends nothing.
- A stale native add POST cannot create a ticket or send a notification. Do not
  redirect a POST into a send. No client-supplied exemption flag, core patch or
  CSS/DOM hiding. Recheck normal operation after disabling the policy.
- Test creation from a user or asset (_add_fromitem), promotion of a followup or
  task (_promoted_fup_id, _promoted_task_id), modal links and any available
  Kanban quick-create action. Preserve authorized context and links. Never copy
  private source text into outbound mail automatically. Block unsupported contexts
  explicitly rather than silently dropping links or exposing the native form.
- Existing ticket views, edits, global Kanban display, replies, self-service,
  collector, APIs and automated creation remain unchanged. Inventory additional
  central manual paths on GLPI 12 before claiming exclusivity.

### C3. Ticket details and validation

- Reuse the composer. Require at least one valid To address, subject and message;
  no create-only action or notification opt-out. The creation email itself is the
  acknowledgement, even for phone and in-person reports.
- Ticket details collapse when optional; expand and focus missing requirements.
  Offer type, category, request source, urgency, impact, priority and assignment
  using GLPI choices and permissions. Preserve the actual intake source independently
  of email delivery. Use GLPI priority calculation unless manual override is allowed.
- Recompute template defaults, hidden, readonly and mandatory fields on changes of
  sender entity, type or category and independently on POST. Retain valid user edits.
  Use GLPI template resolution and native controls where possible. Whitelist input,
  validate actor and entity access, never trust submitted template IDs or permissions.
- Reject missing, omitted or unauthorized values before creation. If a template
  cannot be satisfied, identify the conflict and do not create or send. Do not
  silently overwrite A14 title, description or recipients. Preserve entered values
  on correctable validation errors without persistent drafts. Keep GLPI business rules.

### C4. Delivery and failure semantics

- Use A14's existing action lock, recipient mapping, notification suppression,
  ticket reload and authorization, audit and one SMTP attempt. Keep the new ticket
  number in the subject. One public followup on success. No second confirmation.
- An entity or permission mismatch after creation stops delivery. SMTP failure
  leaves the ticket and failed audit; timeline failure after send does not resend.
  Distinguish created but not sent from sent but not recorded. Show the ticket link
  only when authorized. Replays never create a second ticket or repeat delivery.

## Verification before enabling exclusive mode

1. On isolated GLPI 12 fixtures, prove C2 routing and POST isolation first.
   Include subdirectory installs, session expiry, cached menus, profile switches,
   direct links, contextual creation and negative controls for noninteractive paths.
   If safe isolation fails, keep the option unavailable; do not ship menu-only enforcement.
2. Compare native and plugin creation with the same templates: category 0,
   category-specific defaults, required location omitted from POST, readonly value,
   unauthorized assignee and a change of sender entity. Verify stored fields and
   business-rule effects, not only the displayed controls.
3. For a phone report verify one ticket with phone source, one Mailpit message
   bearing its ID, one audit and one public followup. Check the GLPI notification
   queue for duplicates. Repeat with invalid To, double submit, SMTP outage and
   timeline failure. Test policy migration, standard mode and rollback separately.
