# GLPI plugins

Read [CONTEXT.md](CONTEXT.md), the affected plugin’s AGENTS.md and CONTEXT.md, and the relevant skill in .agents/skills/ before changing behavior. Plugin-relative paths in product guidance start at plugins/<name>/. Run commands from the repository root.

- Ship one plugin, superpowers, with independently selectable modules off by default. Never apply Ticketmailer's direct-delivery restrictions to Agent Notifications queue events.
- Keep runtime, translations, tests and product documentation under plugins/superpowers/. Keep shared toolchains, scripts, dependency manifests, CI and release automation at the root.
- For handbooks, edit the product sources or shared navigation, never the generated docs/wiki copy. Follow [the sync procedure](docs/repository-layout.md).
- Local .agent/ state is not a source of project rules. Never commit secrets, _files/, vendor or local .agent/ state.

## Layout / git

- This repo is already bare+worktree style; active work is under `main/` (or a feature worktree beside it).
- New worktrees: create **inside** the project folder; path = branch name (`wt switch --create …` or absolute `git worktree add`).
- Push the worktree branch only (`git push origin <branch>`), never force main casually.
- Do not override git author/committer env for commits.
- When a feature branch meets its acceptance criteria and integration is not
  already authorized, proactively recommend whether to merge it into `main`.
  Cite checks and blockers; if ready, ask for approval. A recommendation alone
  never authorizes a merge.

## Local development

- Use [isolated worktree stacks](docs/development/local-environment.md) for parallel manual checks. Keep data-changing automated tests on disposable stacks, not a developer's stack or template.
- Use synthetic scenarios. Never reset, replace or remove manually curated data without explicit approval. Test changes to development tooling with the corresponding lifecycle and isolation checks.

## After changes

Run relevant plugin checks. For shared tooling changes, check all affected paths. Verify handbook changes with scripts/sync-wiki --dry-run. Do not publish without approval.

## Global vs project

Global harness skills (TDD, review, guardrails, herdr, etc.) stay global. Project skills hold only plugin-specific guidance.

## Releases

- For GLPI Superpowers use ticketmailer-release for release PRs, versioning and package checks.
- Use ticketmailer-marketplace for catalog preparation and submission.
- Process and GitHub setup: docs/RELEASING.md. Never bypass failed gates.

## Pull requests and optional media

- Use ticketmailer-pr for normal PR descriptions and evidence; keep the global
  pr-description skill for generic drafting and Git inspection.
- Generated release PRs use ticketmailer-release, not a replacement PR body.
- Use ticketmailer-release-media for UI evidence and optional change videos.
  HyperFrames is not integrated; verify a pilot before introducing renderer APIs.
- Standards: .github/pull_request_template.md, docs/RELEASING.md and
  docs/RELEASE-MEDIA.md. Media is never a mandatory release gate.
