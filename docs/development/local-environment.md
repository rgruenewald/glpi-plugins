# Isolated GLPI development stacks

Run commands at the repository root in a trusted checkout. Use Linux, Git,
Python 3.11+ with PyYAML, ACL tools and Docker Compose v2 with the local
**rootless** context. If your pinned Python lacks PyYAML, set
`SUPERPOWERS_DEV_PYTHON` to an interpreter with PyYAML installed. No global
CLI installation is required. The first run may build the local GLPI image.

## Work on a feature

~~~sh
scripts/dev doctor
scripts/dev worktree start
scripts/dev worktree status --json
scripts/dev worktree stop
~~~

Use the printed GLPI and Mailpit URLs in a browser supporting *.localhost.
Unique hostnames isolate login cookies; changing ports alone does not.
Only loopback ports are published. Never forward these services to a public
interface. Use synthetic data only. The local administrator is glpi / glpi.

Each worktree has its own Compose project, ports, database, config, files and
Mailpit. Starting again resumes the existing stack. Stop retains the volumes;
Mailpit messages are ephemeral. Use `worktree restart` to restart services,
`worktree reset` to replace all local data with a fresh copy (new URLs), and
`worktree finish` to remove that stack without deleting the Git checkout.
Replacement and removal require typing `delete`. They remove stack-local
pre-update backups too. A failed replacement import leaves the old stack intact.

`scripts/bootstrap-worktree --managed` also installs dependencies and the
pre-push hook. The legacy bootstrap without this flag still uses its own
project/port overrides and may copy the shared database. The legacy shared
stack and its test commands are separate; see the [E2E recipe](../verification/docker-e2e.md).
Do not point destructive test suites at curated stacks.

## Build a reusable template

Use a stable checkout (normally main) for these steps. The template retains
its original checkout's bind mounts. Finish it before removing that checkout.

~~~sh
scripts/dev fixtures seed
scripts/dev fixtures status --json
# Edit synthetic records in the template's GLPI instance.
scripts/dev snapshot create
scripts/dev snapshot list
scripts/dev fixtures stop
~~~

The generator creates 35 demo users, 150 tickets, 50 documents, 30 knowledge
articles and sample groups, templates and assets. It enables all modules only
in this demo database. Try demo01 (technician) or demo02 (self-service),
password Nordlicht!42. The first 20 tickets are reference cases: DEMO-003
has multiple attachments, DEMO-004 an inline image, DEMO-005 a private note,
DEMO-007 a long timeline and DEMO-017 an overdue ticket. The original IDs are
in catalog.json. No database or uploaded documents are versioned.

- `fixtures seed` refuses to replace an existing template. `fixtures start`
  resumes it, or creates one from the default snapshot or fresh fixtures.
  `fixtures finish` removes the template stack but keeps published snapshots.
- `snapshot create` briefly stops the template web service, exports SQL,
  config and files (excluding transient directories), then verifies a separate
  restore, record counts and active document hashes before changing the default.
- `snapshot validate [ID]` repeats the disposable restore. `snapshot restore [ID]`
  replaces the template, **not** the default. Omit ID for the current snapshot.
  Create another snapshot to publish edits. Existing worktrees do not change.
- Without a default snapshot, new worktrees and resets generate fresh fixtures.

## Maintenance

`scripts/dev environments` lists managed projects and resource usage.
`scripts/dev stop-all` stops all managed projects including the template.
`scripts/dev cleanup` asks before removing an orphan or incomplete build.
Commands serialize changes across the checkout's worktrees. Never run cleanup
with a temporarily unmounted checkout. Unmanaged Docker projects are out of scope.

Keep the private state directory outside Git. It defaults to
`$XDG_STATE_HOME/superpowers-worktrees/<repository-hash>/` (fallback
`~/.local/state`). It contains instance metadata, private diagnostics and
snapshots with database contents and encryption keys. Restore only trusted
local snapshots. Checksums detect corruption, not malicious replacements.
Do not edit Compose metadata or change the daemon behind a managed stack.
Schema changes trigger a private backup before plugin reinstallation; plugin
downgrades and edited recorded migrations are rejected. After Docker image
source changes rebuild the local tag with the version in docker/glpi/Dockerfile:

~~~sh
docker --context rootless build -t glpi-sp-local:12.0.3 docker/glpi
~~~

Run `python3 -m unittest discover -s scripts/development -v` for offline tests.
For a real smoke test use a separate temporary XDG_STATE_HOME, seed, create a
snapshot, start two worktrees and verify independent tickets and Mailpit inboxes.
Reset one, check the other is unchanged, then finish the two stacks and template
before removing the temporary state directory.
