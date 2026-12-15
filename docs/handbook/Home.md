# GLPI plugins · GLPI-Plugins

Install either plugin independently or use both with GLPI 12.0.x. / Beide Plugins lassen sich unter GLPI 12.0.x einzeln oder gemeinsam einsetzen.

## Superpowers

[English handbook](https://github.com/rgruenewald/glpi-plugins/wiki/Superpowers-EN) · [Deutsches Handbuch](https://github.com/rgruenewald/glpi-plugins/wiki/Superpowers-DE)

Choose navigation, ticket overview, detail controls, knowledge base improvements or queued agent notifications. All modules start disabled. / Wählen Sie Navigation, Ticketübersicht, Ticketdetails, Wissensdatenbank oder Agentenbenachrichtigungen über die GLPI-Warteschlange. Anfangs sind alle Module aus.

## Ticketmailer

Ticketmailer adds email replies, new outgoing conversations, and internal notes to GLPI tickets. / Ticketmailer ergänzt GLPI-Tickets um E-Mail-Antworten, neue ausgehende Konversationen und interne Notizen.

**Ticketmailer 3.x:** GLPI 12.0.x · PHP ≥ 8.3 · **GLPI 11.0.x:** Ticketmailer 2.11.0

**Documentation scope / Dokumentationsstand:** current source including unreleased changes / aktueller Quellstand einschließlich unveröffentlichter Änderungen. Check [Releases](https://github.com/rgruenewald/glpi-plugins/releases) for available packages. / Verfügbare Pakete finden Sie unter Releases.

### English

1. [User guide](https://github.com/rgruenewald/glpi-plugins/wiki/User-Guide-EN): reply, forward, start a conversation, add internal notes.
2. [Installation and upgrades](https://github.com/rgruenewald/glpi-plugins/wiki/Installation-EN): requirements, package layout, activation, upgrade and removal.
3. [Administrator guide](https://github.com/rgruenewald/glpi-plugins/wiki/Administrator-Guide-EN): SMTP, entities, ticket creation, reply policy, permissions, templates and privacy.
4. [Troubleshooting](https://github.com/rgruenewald/glpi-plugins/wiki/Troubleshooting-EN): missing actions, recipient validation, delivery and partial failures.
5. [Version notes](https://github.com/rgruenewald/glpi-plugins/wiki/Version-Notes-EN): what changed since the old 2.4.0 guide.

### Deutsch

1. [Benutzerhandbuch](https://github.com/rgruenewald/glpi-plugins/wiki/Benutzerhandbuch-DE): antworten, weiterleiten, neue Konversationen und interne Notizen.
2. [Installation und Updates](https://github.com/rgruenewald/glpi-plugins/wiki/Installation-DE): Voraussetzungen, Paketstruktur, Aktivierung, Update und Entfernung.
3. [Administratorhandbuch](https://github.com/rgruenewald/glpi-plugins/wiki/Administratorhandbuch-DE): SMTP, Entitäten, Ticketerstellung, Antwortrichtlinie, Rechte, Vorlagen und Datenschutz.
4. [Fehlerbehebung](https://github.com/rgruenewald/glpi-plugins/wiki/Fehlerbehebung-DE): fehlende Aktionen, Empfängerprüfung, Versand und Teilfehler.
5. [Versionshinweise](https://github.com/rgruenewald/glpi-plugins/wiki/Versionshinweise-DE): Änderungen seit dem bisherigen Handbuch zu 2.4.0.

### Important / Wichtig

- **BCC is visible to every ticket reader** in the followup and audit detail. It is hidden only from the email’s To/CC headers. / **BCC ist für jeden Ticketleser sichtbar**, im Folgeeintrag und Auditdetail. Nur im To-/CC-Header der E-Mail bleibt BCC verborgen.
- Ticketmailer sends through GLPI’s configured SMTP transport, not the notification queue. / Ticketmailer versendet über den konfigurierten SMTP-Transport von GLPI, nicht über dessen Benachrichtigungswarteschlange.
- If SMTP shows **Sent**, do not resend to repair a missing timeline entry. / Zeigt der SMTP-Versand **Gesendet**, senden Sie die E-Mail auch bei fehlendem Verlaufseintrag nicht erneut.

## Project / Projekt

[Repository](https://github.com/rgruenewald/glpi-plugins) · [Releases](https://github.com/rgruenewald/glpi-plugins/releases) · [Changelog](https://github.com/rgruenewald/glpi-plugins/blob/main/plugins/ticketmailer/CHANGELOG.md) · [Report a bug / Fehler melden](https://github.com/rgruenewald/glpi-plugins/issues)

Edit the [handbook sources](https://github.com/rgruenewald/glpi-plugins/blob/main/docs/repository-layout.md), not the published wiki. / Ändern Sie die [Handbuchquellen](https://github.com/rgruenewald/glpi-plugins/blob/main/docs/repository-layout.md), nicht das veröffentlichte Wiki.
