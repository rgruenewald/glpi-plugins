---
name: ticketmailer-release
description: Prepare and verify GLPI Superpowers Release Please PRs, deterministic packages, release gates and failed-release recovery.
---

# ticketmailer-release

Read ../../../docs/RELEASING.md and ../../../release-please-config.json first. Resolve all commands from the repository root.

1. Inspect git status, current branch, remote main, tags and releases read-only. Never infer a published release from plugins/superpowers/setup.php alone.
2. Run python3 scripts/release/release.py check and the offline tests with python3 -m unittest discover -s plugins/superpowers/tests/release -v. Never manually increment only one version surface.
3. Run scripts/release/publish.py --dry-run once: it invokes ./scripts/ci all by default. CI builds the Superpowers archive once per run and records archives.sha256. Packaged integration uses that archive. The publisher stages and verifies the Superpowers assets from that successful run without rebuilding. Do not separately repeat the identical full CI pipeline on the unchanged candidate before the dry-run. This disposable verification checks the full PHP matrix, offline deterministic packaging, score.sh, and packaged integration without changing production or shared-dev data. The pre-push hook and mandatory publication gates remain unchanged.
4. For a release PR, inspect all generated version changes, changelog, compatibility and migration notes. Every required check must have passed. Do not merge, tag, publish or change GitHub protection without explicit task coverage.
5. For failures, distinguish a failed draft from a public release. Follow the recovery section; never move tags, overwrite published assets or manually publish around failed gates.
6. Report exact commit, version, commands/results and untested compatibility. Keep secrets and browser traces out of regular artifacts.

The executable script is the contract for package paths and metadata. Do not duplicate its allowlist or version calculation in prompts.

## Release-PR review standard

Read the release-PR checklist in ../../../docs/RELEASING.md. Keep Release Please's
machine-managed version, changelog and body markers intact. Put additional human
review evidence in a PR comment or linked verification record, not by replacing
the generated body. Administrator-facing release notes explain practical changes;
the technical changelog is not a substitute for upgrade instructions.

For optional screenshots/video load ../ticketmailer-release-media/SKILL.md.
Missing media is never a reason to bypass or delay technical release gates.
