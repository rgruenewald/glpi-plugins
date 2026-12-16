# GLPI Superpowers

**GLPI 12.0.x · PHP ≥ 8.3**

Install **GLPI Superpowers** once. All modules start off. Under **Setup → Plugins → GLPI Superpowers**, choose Navigation, Appearance, Ticket Workspace, Knowledge Base, Ticketmailer or Agent Notifications. You can combine modules.

Installieren Sie **GLPI Superpowers** einmal. Alle Module sind zunächst ausgeschaltet. Wählen Sie unter **Konfiguration → Plugins → GLPI Superpowers** die gewünschten Module: Navigation, Erscheinungsbild, Ticket Workspace, Knowledge Base, Ticketmailer oder Agent Notifications. Sie können die Module kombinieren.

**Documentation scope / Dokumentationsstand:** current source including unreleased changes / aktueller Quellstand einschließlich unveröffentlichter Änderungen. Check [Releases](https://github.com/rgruenewald/glpi-superpowers/releases) for available packages. / Verfügbare Pakete finden Sie unter Releases.

## English

1. [User guide](https://github.com/rgruenewald/glpi-superpowers/wiki/User-Guide-EN): reply, forward, start a conversation, add internal notes.
2. [Installation and upgrades](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN): requirements, package layout, activation, upgrade and removal.
3. [Administrator guide](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN): modules, SMTP, entities, ticket creation, reply policy, permissions, templates and privacy.
4. [Troubleshooting](https://github.com/rgruenewald/glpi-superpowers/wiki/Troubleshooting-EN): missing actions, recipient validation, delivery and partial failures.
5. [Version notes](https://github.com/rgruenewald/glpi-superpowers/wiki/Version-Notes-EN): what changed since the old 2.4.0 guide.

## Deutsch

1. [Benutzerhandbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Benutzerhandbuch-DE): antworten, weiterleiten, neue Konversationen und interne Notizen.
2. [Installation und Updates](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE): Voraussetzungen, Paketstruktur, Aktivierung, Update und Entfernung.
3. [Administratorhandbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE): Module, SMTP, Entitäten, Ticketerstellung, Antwortrichtlinie, Rechte, Vorlagen und Datenschutz.
4. [Fehlerbehebung](https://github.com/rgruenewald/glpi-superpowers/wiki/Fehlerbehebung-DE): fehlende Aktionen, Empfängerprüfung, Versand und Teilfehler.
5. [Versionshinweise](https://github.com/rgruenewald/glpi-superpowers/wiki/Versionshinweise-DE): Änderungen seit dem bisherigen Handbuch zu 2.4.0.

## Modules / Module

### Navigation · Appearance / Erscheinungsbild

[Logo, agent landing page and compact tables](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN#configure-modules) · [Logo, Agentenstartseite und kompakte Tabellen](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE#module-einrichten)

### Ticketmailer

[Email and internal notes](https://github.com/rgruenewald/glpi-superpowers/wiki/User-Guide-EN) · [E-Mail und interne Notizen](https://github.com/rgruenewald/glpi-superpowers/wiki/Benutzerhandbuch-DE)

### Ticket Workspace

[English handbook](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-EN) · [Deutsches Handbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-DE)

### Agent Notifications

[English handbook](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-EN) · [Deutsches Handbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-DE)

### Knowledge Base

[English handbook](https://github.com/rgruenewald/glpi-superpowers/wiki/Knowledgebase-EN) · [Deutsches Handbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Knowledgebase-DE)

## Important / Wichtig

- **BCC is visible to every ticket reader** in the followup and audit detail. It is hidden only from the email’s To/CC headers. / **BCC ist für jeden Ticketleser sichtbar**, im Folgeeintrag und Auditdetail. Nur im To-/CC-Header der E-Mail bleibt BCC verborgen.
- Ticketmailer sends through GLPI’s configured SMTP transport, not the notification queue. / Ticketmailer versendet über den konfigurierten SMTP-Transport von GLPI, nicht über dessen Benachrichtigungswarteschlange.
- If SMTP shows **Sent**, do not resend to repair a missing timeline entry. / Zeigt der SMTP-Versand **Gesendet**, senden Sie die E-Mail auch bei fehlendem Verlaufseintrag nicht erneut.

## Project / Projekt

[Repository](https://github.com/rgruenewald/glpi-superpowers) · [Releases](https://github.com/rgruenewald/glpi-superpowers/releases) · [Changelog](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/CHANGELOG.md) · [Report a bug / Fehler melden](https://github.com/rgruenewald/glpi-superpowers/issues)

Edit the [handbook sources](https://github.com/rgruenewald/glpi-superpowers/blob/main/docs/repository-layout.md), not the published wiki. / Ändern Sie die [Handbuchquellen](https://github.com/rgruenewald/glpi-superpowers/blob/main/docs/repository-layout.md), nicht das veröffentlichte Wiki.
