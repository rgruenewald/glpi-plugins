# GLPI Ticket Email Client

Ticketmailer adds email replies, new outgoing conversations, and internal notes to GLPI tickets. / Ticketmailer ergänzt GLPI-Tickets um E-Mail-Antworten, neue ausgehende Konversationen und interne Notizen.

**Compatibility / Kompatibilität:** GLPI 12.0.x primary / Hauptplattform; GLPI 11.0.x supported / unterstützt. GLPI 10 unsupported / nicht unterstützt. PHP ≥ 8.2 plus host GLPI requirements / Anforderungen. Integration targets / Prüfziele: GLPI 12.0.3 and / und 11.0.14; actual run evidence records verification / Prüfnachweise dokumentieren tatsächliche Läufe.

**Documentation scope / Dokumentationsstand:** current source including unreleased changes / aktueller Quellstand einschließlich unveröffentlichter Änderungen. Check [Releases](https://github.com/rgruenewald/glpi-ticket-email-client/releases) for available packages. / Verfügbare Pakete finden Sie unter Releases.

## English

1. [User guide](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/User-Guide-EN): reply, forward, start a conversation, add internal notes.
2. [Installation and upgrades](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Installation-EN): requirements, package layout, activation, upgrade and removal.
3. [Administrator guide](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Administrator-Guide-EN): SMTP, entities, ticket creation, reply policy, permissions, templates and privacy.
4. [Troubleshooting](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Troubleshooting-EN): missing actions, recipient validation, delivery and partial failures.
5. [Version notes](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Version-Notes-EN): what changed since the old 2.4.0 guide.

## Deutsch

1. [Benutzerhandbuch](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Benutzerhandbuch-DE): antworten, weiterleiten, neue Konversationen und interne Notizen.
2. [Installation und Updates](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Installation-DE): Voraussetzungen, Paketstruktur, Aktivierung, Update und Entfernung.
3. [Administratorhandbuch](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Administratorhandbuch-DE): SMTP, Entitäten, Ticketerstellung, Antwortrichtlinie, Rechte, Vorlagen und Datenschutz.
4. [Fehlerbehebung](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Fehlerbehebung-DE): fehlende Aktionen, Empfängerprüfung, Versand und Teilfehler.
5. [Versionshinweise](https://github.com/rgruenewald/glpi-ticket-email-client/wiki/Versionshinweise-DE): Änderungen seit dem bisherigen Handbuch zu 2.4.0.

## Important / Wichtig

- **BCC is visible to every ticket reader** in the followup and audit detail. It is hidden only from the email’s To/CC headers. / **BCC ist für jeden Ticketleser sichtbar**, im Folgeeintrag und Auditdetail. Nur im To-/CC-Header der E-Mail bleibt BCC verborgen.
- Ticketmailer sends through GLPI’s configured SMTP transport, not the notification queue. / Ticketmailer versendet über den konfigurierten SMTP-Transport von GLPI, nicht über dessen Benachrichtigungswarteschlange.
- If SMTP shows **Sent**, do not resend to repair a missing timeline entry. / Zeigt der SMTP-Versand **Gesendet**, senden Sie die E-Mail auch bei fehlendem Verlaufseintrag nicht erneut.

## Project / Projekt

[Repository](https://github.com/rgruenewald/glpi-ticket-email-client) · [Releases](https://github.com/rgruenewald/glpi-ticket-email-client/releases) · [Changelog](https://github.com/rgruenewald/glpi-ticket-email-client/blob/main/CHANGELOG.md) · [Report a bug / Fehler melden](https://github.com/rgruenewald/glpi-ticket-email-client/issues)

The wiki is maintained in [docs/wiki](https://github.com/rgruenewald/glpi-ticket-email-client/tree/main/docs/wiki) and synchronized with the repository script. Change the repository sources rather than editing only the published wiki. / Das Wiki wird unter [docs/wiki](https://github.com/rgruenewald/glpi-ticket-email-client/tree/main/docs/wiki) gepflegt und mit dem Repository-Skript synchronisiert. Änderungen gehören in diese Quellen, nicht nur ins veröffentlichte Wiki.
