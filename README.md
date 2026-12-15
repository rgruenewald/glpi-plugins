# GLPI plugins

Two independent plugins for **GLPI 12.0.x**. Install either one or both. Neither requires changes to GLPI core.

| Plugin | Use it to | Documentation |
| --- | --- | --- |
| [Ticketmailer](plugins/ticketmailer/README.md) | Compose outgoing mail from tickets and record delivery and timeline results separately. | [Install](plugins/ticketmailer/docs/INSTALLATION.md) · [English](plugins/ticketmailer/docs/wiki/User-Guide-EN.md) · [Deutsch](plugins/ticketmailer/docs/wiki/Benutzerhandbuch-DE.md) |
| [Superpowers](plugins/superpowers/README.md) | Enable navigation, ticket overview, detail controls, knowledge base improvements or agent notifications individually. | [English](plugins/superpowers/docs/wiki/Superpowers-EN.md) · [Deutsch](plugins/superpowers/docs/wiki/Superpowers-DE.md) |

**Ticketmailer:** All ticket readers can see BCC addresses. A validated message gets one direct SMTP attempt via GLPI. If SMTP succeeded but timeline recording failed, do not resend.

**Superpowers:** All modules start disabled. Optional agent notifications use GLPI's queue, never Ticketmailer's composer. Check existing notification rules before enabling them.

## Installation

Check [Releases](https://github.com/rgruenewald/glpi-plugins/releases) for available packages. Install only the chosen plugin directory under GLPI’s `plugins/`, not the repository or a GitHub source archive. The expected paths are `plugins/ticketmailer/setup.php` and `plugins/superpowers/setup.php`. Follow the individual guides for activation and upgrades.

## Development

Run shared commands from the repository root. `make dev`, `make test` and `make package` default to both plugins. Add `PLUGIN=ticketmailer` or `PLUGIN=superpowers` to select one. `make test-integration` checks the packaged plugins separately and together. `make catalog PLUGIN=ticketmailer` rebuilds the public release history locally. Start with [Contributing](CONTRIBUTING.md), the [repository layout](docs/repository-layout.md) and [local verification](docs/verification/docker-e2e.md). Report vulnerabilities privately using the [security policy](SECURITY.md).

[Handbooks](https://github.com/rgruenewald/glpi-plugins/wiki) · [Release process](docs/RELEASING.md) · [GPL-3.0-or-later](LICENSE)
