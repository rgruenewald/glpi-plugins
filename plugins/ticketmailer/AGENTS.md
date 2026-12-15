# AGENTS.md — ticketmailer

Project operating rules for agents. Product facts live in `CONTEXT.md` and the v2 contract — do not restate them here.

## Source of truth

1. **Behavior / ACs:** `docs/specifications/glpi-ticket-email-client-v2/spec.md`
2. **Kernel facts:** `CONTEXT.md`
3. **Locked product decisions:** `docs/adr/0001-v2-locked-product-decisions.md`; compatibility: `docs/adr/0003-glpi-12-only.md` (GLPI 12.0.x only, PHP ≥ 8.3)
4. **v1 contract** (`docs/archive/contracts/ticket-mailer/`): historical only; ignore when it conflicts with v2
5. **Local `.agent/` state:** unversioned working material, not a source of project rules

## Before changing behavior

- Read the owning v2 acceptance criterion and the relevant skill under the repository root’s `.agents/skills/`.
- Prefer existing `PluginTicketmailer*` classes and GLPI APIs over new abstractions.
- Do not add: SMTP config UI, notification-engine delivery on the compose path, draft storage, IMAP, editor libraries, or DOM/CSS hiding of native reply.
- UI strings: update `locales/ticketmailer.pot` + `en` + `de` together.

## After changes

- From the repository root run the verify skill: `.agents/skills/ticketmailer-verify/SKILL.md`
- Structural gate: v2 `score.sh` must stay green for touched surfaces.
- Do not commit secrets, `_files/`, vendor, or any local `.agent/` state.

## Class / file conventions

- PHP classes: `PluginTicketmailer…` in `inc/*.class.php` (GLPI plugin naming).
- Front controllers under `front/`; AJAX under `ajax/`; Twig under `templates/`.
- SQL migrations: one file per version bump; keep `install.sql` equivalent to latest greenfield schema.
