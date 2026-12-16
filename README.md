# GLPI Superpowers

One plugin for **GLPI 12.0.x** and PHP 8.3 or later within GLPI’s supported range. **All six modules start off.** Enable only what your team needs. No core patches required.

| Module | What changes | English | Deutsch |
| --- | --- | --- | --- |
| Navigation | Choose the logo destination and the agent landing page. | [Guide](plugins/superpowers/docs/wiki/Administrator-Guide-EN.md) | [Anleitung](plugins/superpowers/docs/wiki/Administratorhandbuch-DE.md) |
| Appearance | Use compact tables. | [Guide](plugins/superpowers/docs/wiki/Administrator-Guide-EN.md) | [Anleitung](plugins/superpowers/docs/wiki/Administratorhandbuch-DE.md) |
| Ticket Workspace | Group saved searches and customize the overview and ticket details. | [Guide](plugins/superpowers/docs/wiki/Ticketworkspace-EN.md) | [Anleitung](plugins/superpowers/docs/wiki/Ticketworkspace-DE.md) |
| Knowledge Base | Simplify the reading view of articles and FAQs. | [Guide](plugins/superpowers/docs/wiki/Knowledgebase-EN.md) | [Anleitung](plugins/superpowers/docs/wiki/Knowledgebase-DE.md) |
| Ticketmailer | Compose email from a ticket and record delivery and timeline results separately. | [Guide](plugins/superpowers/docs/wiki/User-Guide-EN.md) | [Anleitung](plugins/superpowers/docs/wiki/Benutzerhandbuch-DE.md) |
| Agent Notifications | Notify agents about new tickets, external replies and assignments via the GLPI queue. | [Guide](plugins/superpowers/docs/wiki/Agentnotifications-EN.md) | [Anleitung](plugins/superpowers/docs/wiki/Agentnotifications-DE.md) |

**Ticketmailer:** All ticket readers can see BCC addresses. A validated message gets one direct SMTP attempt via GLPI, without automatic retries. If SMTP succeeded but timeline recording failed, do not resend. Agent Notifications never delivers composed messages.

## Installation

Moving from a standalone plugin? Follow the [offline migration guide](plugins/superpowers/docs/migration.md) first. Do not uninstall to upgrade.

For a fresh install, check [Releases](https://github.com/rgruenewald/glpi-superpowers/releases) for a packaged build. Extract only `superpowers/` under GLPI’s `plugins/`, not this repository. Install and enable **GLPI Superpowers** under **Setup → Plugins**, open its configuration and save your module selection.

[Plugin details](plugins/superpowers/README.md) · [Installation](plugins/superpowers/docs/wiki/Installation-EN.md) · [Installation auf Deutsch](plugins/superpowers/docs/wiki/Installation-DE.md)

## Development

Run `make dev`, `make test` and `make package` from the repository root. Start with [Contributing](CONTRIBUTING.md), the [repository layout](docs/repository-layout.md) and [local verification](docs/verification/docker-e2e.md). Report vulnerabilities privately using the [security policy](SECURITY.md).

[Handbooks](https://github.com/rgruenewald/glpi-superpowers/wiki) · [Release process](docs/RELEASING.md) · [GPL-3.0-or-later](LICENSE)
