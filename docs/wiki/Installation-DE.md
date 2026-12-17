# Installation und Updates

[Start](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [English](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-EN) · [Administratorhandbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE)

## Voraussetzungen

- GLPI 12.0.x und eine von GLPI unterstützte PHP-Version ab 8.3.
- Sichern Sie Datenbank, Konfiguration, Plugin-Dateien und Dokumente.
- Bei bisherigen Einzelplugins zuerst die [Offline-Umstellung](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/docs/migration.md) planen. Nicht deinstallieren, umbenennen oder parallel betreiben. Die folgenden Schritte gelten für eine Neuinstallation.

Für den Produktivbetrieb ein versioniertes [Release-Paket](https://github.com/rgruenewald/glpi-superpowers/releases) verwenden, keinen Branch-Snapshot. Vergleichen Sie die installierte Version mit den [Versionshinweisen](https://github.com/rgruenewald/glpi-superpowers/wiki/Versionshinweise-DE).

## 1. Paket installieren

1. `superpowers-<version>.tar.gz` aus dem gewünschten GitHub-Release herunterladen und die veröffentlichte SHA-256-Prüfsumme aus `SHA256SUMS` prüfen.
2. Das Paket in das Verzeichnis `plugins/` von GLPI entpacken, alternativ in das von der Installation verwendete Plugin-Verzeichnis `marketplace/`.
3. Der Ordner muss genau `superpowers` heißen. Kein zusätzliches Unterverzeichnis `superpowers/` und keinen Versionssuffix verwenden.
4. Der Webserver muss die Plugin-Dateien lesen und in das reguläre GLPI-Dateiverzeichnis schreiben können. Bestehende Eigentümer- und Rechtevorgaben der Installation beibehalten; das Plugin nicht für alle beschreibbar machen.

Erwartete Struktur am Beispiel `plugins/`:

```text
<glpi>/plugins/superpowers/
├── setup.php
├── hook.php
├── inc/
├── front/
├── ajax/
├── templates/
├── src/
├── bin/migrate.php
├── public/
├── locales/
└── sql/
```

Das Paket enthält die Laufzeitdateien und kompilierten Übersetzungen. Node.js, npm, Composer und Werkzeuge zum Bauen aus dem Quellcode sind für die Paketinstallation nicht erforderlich.

## 2. In GLPI installieren und aktivieren

1. Als Administrator **Konfiguration → Plugins** öffnen.
2. **GLPI Superpowers** auswählen, **Installieren** und danach **Aktivieren** ausführen.
3. Alle Module sind zunächst aus. Öffnen Sie die Plugin-Konfiguration, schalten Sie die gewünschten Module auf den Kacheln ein.
4. Plugin-Konfiguration, Entitätseinstellungen und Profilrechte anhand des [Administratorhandbuchs](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE) prüfen.

Die Menübezeichnungen hängen von der GLPI-Sprache ab. Fehlen nach einem Update übersetzte Texte, kann die übliche GLPI-Cache-Aktualisierung nötig sein.

## 3. Vor dem Produktivbetrieb prüfen

Prüfen Sie die aktivierten Module anhand der jeweiligen Anleitung. Für Ticketmailer zuerst den SMTP-Versand in GLPI konfigurieren.

### Ticketmailer

Ein synthetisches Ticket und ein kontrolliertes Testpostfach verwenden, keine Kundendaten.

- Mit einem Profil der zentralen Oberfläche prüfen: Eine Antwort erfordert Einheitszugriff, Lese- und Änderungsrechte am Ticket und das Recht für Folgeeinträge. Ohne Änderungsrecht darf Ticketmailer nicht senden.
- To enthält anfangs die Anforderer, CC die Beobachter, BCC ist leer.
- Genau eine Testnachricht senden und im Zielpostfach prüfen.
- Den zugehörigen E-Mail-Folgeeintrag und das Versandprotokoll prüfen. Der E-Mail-Folgeeintrag darf keine zusätzliche native Benachrichtigung auslösen.
- E-Mail und interne Notiz im selben Ticket öffnen. Prüfen, dass die Texte getrennt bleiben, **Unverändert** den Status erhält und nur erlaubte Wechsel möglich sind.
- Ab 2.6.2 prüfen, ob ein gesendeter Upload als Ticketdokument erscheint und in einer weiteren Antwort auswählbar ist.

Interne Notizen verhalten sich anders: Native Benachrichtigungen für private Folgeeinträge können gelten. Ein Notiztest belegt daher nicht die Unterdrückung nativer Benachrichtigungen bei E-Mail-Antworten.

## GLPI Superpowers aktualisieren

1. [Versionshinweise](https://github.com/rgruenewald/glpi-superpowers/wiki/Versionshinweise-DE) und [vollständiges Changelog](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/CHANGELOG.md) lesen.
2. Datenbank und Plugin-Dateien sichern. Das Update so planen, dass niemand aus einem veralteten Formular sendet.
3. Plugin deaktivieren, Dateien durch das neue Paket ersetzen und die Aktion **Aktualisieren** ausführen, falls GLPI sie anbietet.
4. Plugin aktivieren, bei Bedarf den GLPI-Cache aktualisieren und die obigen Prüfungen wiederholen.

**Deinstallieren** ist kein Update-Schritt. Ein Dateiaustausch wandelt alte Anhangsdatensätze nicht nachträglich in Ticketdokumente um. Die Hinweise der installierten Version beachten.

## Deaktivieren oder entfernen

Deaktivieren beendet die UI-Integration, die Tabellen bleiben erhalten. Eine Deinstallation **löscht die Plugin-Tabellen einschließlich Konfiguration, Benutzereinstellungen und Auditprotokoll**. Benötigte Auditdaten und Backups vorher sichern. Ticket-Folgeeinträge und GLPI-Dokumente sind eigenständige Core-Datensätze.

## Entwicklungsumgebung

Für die Mitarbeit gibt es eine Docker-Umgebung mit SMTP-Sink. Siehe die gerenderte [Installationsanleitung im Repository](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/docs/INSTALLATION-DE.md) und [CONTRIBUTING](https://github.com/rgruenewald/glpi-superpowers/blob/main/CONTRIBUTING.md). Diese Werkzeuge sind kein Produktiv-Deployment.
