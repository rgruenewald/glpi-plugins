# Ticket Workspace

[English](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-EN) · [Alle Plugins](https://github.com/rgruenewald/glpi-superpowers/wiki/Home)

Ticket Workspace funktioniert eigenständig unter GLPI 12.0.x. Sie benötigen die zentrale Oberfläche und Leserechte für Tickets. Wählen Sie für Kurzmenü, Startoption und Ticketdetails zentrale Agentenprofile aus. **Nach der Installation sind alle Module ausgeschaltet.**

## Installieren und ausprobieren

Sichern Sie die Datenbank und die Plugindateien. Entpacken Sie das Verzeichnis ticketworkspace in das Pluginverzeichnis von GLPI. Prüfen Sie, ob `plugins/ticketworkspace/setup.php` vorhanden ist. Führen Sie im GLPI-Stammverzeichnis als Webserverbenutzer folgende Befehle aus. Ersetzen Sie ADMIN durch den Anmeldenamen eines GLPI-Administrators:

    php bin/console plugin:install ticketworkspace --username=ADMIN
    php bin/console plugin:activate ticketworkspace

Öffnen Sie **Konfiguration → Plugins → Ticket Workspace** mit dem Recht, die Konfiguration zu ändern. Aktivieren Sie die Navigation, speichern Sie und laden Sie die Seite neu. Ein Klick auf das Logo in der zentralen Oberfläche sollte die Ticketliste öffnen. Starten Sie nach Änderungen auch dauerhaft laufende Hintergrundprozesse neu.

## Module auswählen

- **Navigation:** Ausgewählte Agentenprofile erhalten zusätzliche Verknüpfungen. Mit der Startoption öffnet sich einmal pro Sitzung die Ticketliste statt des Dashboards. Direktlinks mit Abfrageparametern bleiben erhalten.
- **Ticketübersicht:** Gruppen gespeicherter Suchen sind anfangs geöffnet. Der Browser merkt sich geschlossene Gruppen. Sie können alle Tickets durchsuchen oder die aktuelle Ansicht filtern, Filter zurücksetzen, Einheiten auswählen und die Ergebnisse bei Inaktivität aktualisieren. Wenn Ticket Workspace das Suchformular nicht erkennt, verwenden Sie die Filter von GLPI.
- **Ticketdetails:** Agenten wechseln über **Ticketoptionen** zwischen den GLPI-Reitern. Erkennt Ticket Workspace die Reiter nicht, bleibt die normale Navigation sichtbar. Antworten, Aufgaben und Dokumente finden Sie direkt im Ticketverlauf. Das Menü übernimmt keine Aktionen aus Ticketmailer.

### Gespeicherte Ticketsuchen gruppieren

Tragen Sie die Gruppen als JSON ein. Ersetzen Sie die Beispielnummern durch lokale Such-IDs. Jede ID darf nur in einer Gruppe stehen. Die Null bei `landing` steht für die normale Ticketliste. Wählen Sie Gruppennamen, die alle Ticketleser der zentralen Oberfläche sehen dürfen. GLPI prüft weiterhin den Zugriff auf Suchen und Einheiten.

    {"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}

## Plugin entfernen

Deaktivieren Sie Ticket Workspace, um die Einstellungen zu behalten. Die Deinstallation löscht die Einstellungen, nicht die gespeicherten Suchen in GLPI.
