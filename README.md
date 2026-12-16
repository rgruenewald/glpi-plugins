# GLPI Superpowers

Four independent plugins for **GLPI 12.0.x**. Install only the ones you need. No base plugin or core changes required. See the [product boundaries and offline transition](docs/plugin-strategy.md).

| Plugin | Use it to | Documentation |
| --- | --- | --- |
| [Ticketmailer](plugins/ticketmailer/README.md) | Compose outgoing mail from tickets and record delivery and timeline results separately. | [Install](plugins/ticketmailer/docs/INSTALLATION.md) · [English](plugins/ticketmailer/docs/wiki/User-Guide-EN.md) · [Deutsch](plugins/ticketmailer/docs/wiki/Benutzerhandbuch-DE.md) |
| [Ticket Workspace](plugins/ticketworkspace/README.md) | Customize ticket navigation, saved searches, the overview and ticket details. | [English](plugins/ticketworkspace/docs/wiki/Ticketworkspace-EN.md) · [Deutsch](plugins/ticketworkspace/docs/wiki/Ticketworkspace-DE.md) |
| [Agent Notifications](plugins/agentnotifications/README.md) | Notify agents about new tickets, replies and assignments through the GLPI queue. | [English](plugins/agentnotifications/docs/wiki/Agentnotifications-EN.md) · [Deutsch](plugins/agentnotifications/docs/wiki/Agentnotifications-DE.md) |
| [Knowledge Base](plugins/knowledgebase/README.md) | Simplify the reading view of knowledge base articles. | [English](plugins/knowledgebase/docs/wiki/Knowledgebase-EN.md) · [Deutsch](plugins/knowledgebase/docs/wiki/Knowledgebase-DE.md) |

**Ticketmailer:** All ticket readers can see BCC addresses. A validated message gets one direct SMTP attempt via GLPI. If SMTP succeeded but timeline recording failed, do not resend.

**Ticket Workspace, Agent Notifications and Knowledge Base:** All features start disabled. Optional agent notifications use GLPI's queue, never Ticketmailer's composer. Check existing notification rules before enabling them.

## Installation

Check [Releases](https://github.com/rgruenewald/glpi-superpowers/releases) for available packages. Install only the chosen plugin directory under GLPI’s `plugins/`, not the repository or a GitHub source archive. GLPI expects `plugins/<identifier>/setup.php`. Follow the individual guides for activation and upgrades.

## Development

Run shared commands from the repository root. `make dev`, `make test` and `make package` default to all plugins. Select one with `PLUGIN=ticketmailer`, `PLUGIN=ticketworkspace`, `PLUGIN=agentnotifications` or `PLUGIN=knowledgebase`. `make test-integration` checks the packaged plugins separately and together. `make catalog PLUGIN=ticketmailer` rebuilds the public release history locally. Start with [Contributing](CONTRIBUTING.md), the [repository layout](docs/repository-layout.md) and [local verification](docs/verification/docker-e2e.md). Report vulnerabilities privately using the [security policy](SECURITY.md).

[Handbooks](https://github.com/rgruenewald/glpi-superpowers/wiki) · [Release process](docs/RELEASING.md) · [GPL-3.0-or-later](LICENSE)
