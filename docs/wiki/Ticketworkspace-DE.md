# Ticket Workspace

[English](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-EN) · [GLPI Superpowers](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE)

Öffnen Sie **Konfiguration → Plugins → GLPI Superpowers** mit dem Recht, die Konfiguration zu ändern. Aktivieren Sie **Ticket Workspace** und wählen Sie die gewünschten Funktionen. Speichern Sie und laden Sie offene Seiten neu. Starten Sie dauerhaft laufende Hintergrundprozesse neu.

Sie benötigen die zentrale Oberfläche und Leserechte für Tickets. Wählen Sie für die Ticketdetails zentrale Agentenprofile aus. Logo und Startseite richten Sie unter [Navigation](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE) ein.

## Ticketansichten

- **Ticketübersicht:** Gruppen gespeicherter Suchen sind anfangs geöffnet. Der Browser merkt sich geschlossene Gruppen. Sie können alle Tickets durchsuchen oder die aktuelle Ansicht filtern, Filter zurücksetzen, Einheiten auswählen und die Ergebnisse bei Inaktivität aktualisieren. Wenn Ticket Workspace das Suchformular nicht erkennt, verwenden Sie die Filter von GLPI.
- **Ticketdetails:** Agenten wechseln über **Ticketoptionen** zwischen den GLPI-Reitern. Erkennt Ticket Workspace die Reiter nicht, bleibt die normale Navigation sichtbar. Antworten, Aufgaben und Dokumente finden Sie direkt im Ticketverlauf. Das Menü übernimmt keine Aktionen aus Ticketmailer.

### Gespeicherte Ticketsuchen gruppieren

Tragen Sie die Gruppen als JSON ein. Ersetzen Sie die Beispielnummern durch lokale Such-IDs. Jede ID darf nur in einer Gruppe stehen. Die Null bei `landing` steht für die normale Ticketliste. Wählen Sie Gruppennamen, die alle Ticketleser der zentralen Oberfläche sehen dürfen. GLPI prüft weiterhin den Zugriff auf Suchen und Einheiten.

    {"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}

Das Abschalten des Moduls löscht keine gespeicherten GLPI-Suchen.
