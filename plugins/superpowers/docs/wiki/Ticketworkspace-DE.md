# Ticket Workspace

[English](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-EN) · [GLPI Superpowers](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE)

Öffnen Sie **Konfiguration → Plugins → GLPI Superpowers** mit dem Recht, die Konfiguration zu ändern. Öffnen Sie die Kachel **Ticket Workspace** und wählen Sie die gewünschten Funktionen. Schalten Sie das Modul auf der Kachel ein und laden Sie offene Seiten neu. Starten Sie dauerhaft laufende Hintergrundprozesse neu.

Sie benötigen die zentrale Oberfläche und Leserechte für Tickets. Wählen Sie für Ticketübersicht und Ticketdetails jeweils die gewünschten Profile aus. Logo und Startseite richten Sie unter [Navigation](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE) ein.

## Ticketansichten

Wählen Sie für **Ticketübersicht** und **Ticketdetails** getrennt zwischen **GLPI-Standard** und **Ticket Workspace**. Die Auswahl gilt für alle aufgeführten Erweiterungen des jeweiligen Reiters. Änderungen werden sofort gespeichert. Beim Wechsel zum Standard bleiben Suchgruppen und Agentenprofile erhalten. Das Mini-Dashboard ist unabhängig davon.

- **Ticketübersicht:** Auf breiten Bildschirmen ist die Seitenleiste zunächst offen, auf schmalen öffnen Sie sie bei Bedarf. Auf dem Desktop kann sich der Browser Breite und geöffneten Zustand merken. Gruppen gespeicherter Suchen sind anfangs geöffnet. Der Browser merkt sich geschlossene Gruppen. Sie können alle Tickets durchsuchen oder die aktuelle Ansicht filtern, Filter zurücksetzen, Einheiten auswählen und die Ergebnisse bei Inaktivität aktualisieren. Wenn Ticket Workspace das Suchformular nicht erkennt, verwenden Sie die Filter von GLPI.
- **Ticketdetails:** Agenten wechseln über **Ticketoptionen** zwischen den GLPI-Reitern. Die normalen Reiter bleiben verfügbar. Typ, Kategorie und Priorität stehen direkt im Ticket. Unter **Weitere Angaben** finden Sie zusätzliche Felder. Antworten, Aufgaben und Dokumente finden Sie direkt im Ticketverlauf. Das Menü übernimmt keine Aktionen aus Ticketmailer.

### Gespeicherte Ticketsuchen gruppieren

Öffnen Sie **Ticket Workspace → Ticketübersicht**. Wählen Sie **Ticket Workspace**. Mit Konfigurationsrecht führt auch **Suchgruppen verwalten** in der Ticketseitenleiste direkt hierher. **Filter verwalten** öffnet die GLPI-Verwaltung. Die Startansicht finden Sie unter **Navigation & Darstellung → Startseite & Links**.

Klicken Sie auf das Bild der gewünschten Ansicht. Mit der Lupe vergrößern Sie das Bild, ohne die Auswahl zu ändern. Die Vorschau der Seitenleiste zeigt die eingestellten Optionen mit Beispielzahlen. Unter **Suchfilter** bearbeiten Sie Gruppennamen direkt in der Liste.

Unter **Weitere Suchen** stehen noch nicht zugeordnete gemeinsame Suchen. **Eigene Suchen** bleiben privat. Über **+** neben **Suchfilter** legen Sie eine Gruppe an. Geben Sie einen Namen ein und ordnen Sie mindestens eine gespeicherte Ticketsuche zu. Ziehen Sie Filter in die gewünschte Gruppe oder verwenden Sie **+** neben dem Gruppennamen. Ziehen Sie am Griff, um Gruppen oder Filter umzusortieren. Mit der Tastatur verwenden Sie am Griff Alt und die Pfeiltasten nach oben oder unten. Die Auswahl im Dropdown übernimmt den Filter sofort in die Gruppe und entfernt ihn aus seiner bisherigen Gruppe. Sind alle Filter zugeordnet, entfällt **Weitere Suchen**. Gruppennamen werden beim Verlassen des Felds gespeichert, Verschiebungen beim Ablegen. Jede Gruppe braucht einen Namen und mindestens einen Filter. Änderungen unter **Suchfilter (JSON)** bestätigen Sie mit **Speichern**.

Die Auswahl zeigt nur freigegebene Suchen mit Zugriff. Bereits konfigurierte, nicht verfügbare Suchen bleiben als ID erhalten. Alternativ bearbeiten Sie die JSON-Daten direkt. Jede ID darf nur in einer Gruppe stehen. Wählen Sie Gruppennamen, die alle Ticketleser der zentralen Oberfläche sehen dürfen. GLPI prüft weiterhin den Zugriff auf Suchen und Einheiten.

    {"groups":[{"label":"Support","ids":[101,102]}]}

**Mini-Dashboard anzeigen** schaltet die farbige Statusleiste über der Ticketübersicht ein oder aus. Beim Wiedereinschalten verwendet GLPI das Standarddashboard. Falls Sie zuvor ein anderes Dashboard verwendet haben, wählen Sie es in den GLPI-Einstellungen erneut aus. Wie die Menüposition ist dies ein GLPI-Systemstandard. Persönliche Einstellungen und Berechtigungen bleiben maßgeblich. Das Abschalten des Moduls oder Plugins setzt beide Standards nicht zurück.

Das Abschalten des Moduls löscht keine gespeicherten GLPI-Suchen.
