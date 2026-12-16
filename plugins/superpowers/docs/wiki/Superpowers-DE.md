# GLPI Superpowers

[English](https://github.com/rgruenewald/glpi-plugins/wiki/Superpowers-EN) · [Alle Plugins](https://github.com/rgruenewald/glpi-plugins/wiki/Home)

Superpowers ergänzt GLPI 12.0.x um fünf optionale Module. Ticketmailer ist dafür nicht nötig. **Nach der Installation sind alle Module ausgeschaltet.**

## Installieren und ausprobieren

Sichern Sie die Datenbank und die Plugindateien. Entpacken Sie das Verzeichnis superpowers in das Pluginverzeichnis von GLPI. Prüfen Sie, ob `plugins/superpowers/setup.php` vorhanden ist. Führen Sie im GLPI-Stammverzeichnis als Webserverbenutzer folgende Befehle aus. Ersetzen Sie ADMIN durch den Anmeldenamen eines GLPI-Administrators:

    php bin/console plugin:install superpowers --username=ADMIN
    php bin/console plugin:activate superpowers

Öffnen Sie **Konfiguration → Plugins → GLPI Superpowers** mit dem Recht, die Konfiguration zu ändern. Aktivieren Sie die Navigation, speichern Sie und laden Sie die Seite neu. Ein Klick auf das Logo in der zentralen Oberfläche sollte die Ticketliste öffnen. Starten Sie nach Änderungen auch dauerhaft laufende Hintergrundprozesse neu.

## Module auswählen

- **Navigation:** Ausgewählte Agentenprofile erhalten zusätzliche Verknüpfungen. Mit der Startoption öffnet sich einmal pro Sitzung die Ticketliste statt des Dashboards. Direktlinks mit Abfrageparametern bleiben erhalten.
- **Ticketübersicht:** Gruppen gespeicherter Suchen sind anfangs geöffnet. Der Browser merkt sich geschlossene Gruppen. Sie können alle Tickets durchsuchen oder die aktuelle Ansicht filtern, Filter zurücksetzen, Einheiten auswählen und die Ergebnisse bei Inaktivität aktualisieren. Wenn Superpowers das Suchformular nicht erkennt, verwenden Sie die Filter von GLPI.
- **Ticketdetails:** Agenten wechseln über **Ticketoptionen** zwischen den GLPI-Reitern. Erkennt Superpowers die Reiter nicht, bleibt die normale Navigation sichtbar. Antworten, Aufgaben und Dokumente finden Sie direkt im Ticketverlauf. Das Menü übernimmt keine Aktionen aus Ticketmailer.
- **Wissensdatenbank:** Hat der Artikel eine eigene H1-Überschrift, entfällt im Lesemodus der doppelte Titel. Angaben zur Aktualisierung stehen unter dem Artikel.
- **Agentenbenachrichtigungen:** Prüfen Sie vor dem Einschalten die folgenden Hinweise zu E-Mail-Regeln.

### Gespeicherte Ticketsuchen gruppieren

Tragen Sie die Gruppen als JSON ein. Ersetzen Sie die Beispielnummern durch lokale Such-IDs. Jede ID darf nur in einer Gruppe stehen. Die Null bei `landing` steht für die normale Ticketliste. Wählen Sie Gruppennamen, die alle Ticketleser der zentralen Oberfläche sehen dürfen. GLPI prüft weiterhin den Zugriff auf Suchen und Einheiten.

    {"landing":0,"groups":[{"label":"Support","ids":[101,102]}]}

## Agentenbenachrichtigungen

Richten Sie zuerst E-Mail-Benachrichtigungen und die Verarbeitung der GLPI-Warteschlange ein. Wählen Sie mindestens ein zentrales Agentenprofil, das eingehende Tickets sehen darf. **Jede aktive Ticket-E-Mail-Regel für `new`, `add_followup` oder `assign_user` blockiert dieses Modul.** Das gilt auch für Standardregeln und abweichende Empfänger. Prüfen Sie die angezeigten Regel-IDs. Wenn Sie eine Regel benötigen, lassen Sie das Modul aus. Superpowers ändert keine Regeln. Spätere Konflikte pausieren das Modul. Bereits eingereihte Nachrichten bleiben in der Warteschlange.

- Bei neuen Tickets und öffentlichen externen Antworten ohne zugewiesenen Bearbeiter erhalten Agenten der Einheit eine Nachricht. Bei zugewiesenen Tickets gehen Antworten an die Bearbeiter.
- Nur neu zugewiesene Bearbeiter erhalten eine Zuweisungsmeldung. Eigene Änderungen, Antworten von Mitarbeitern, private Notizen und Folgeeinträge mit unterdrückter Benachrichtigung sind ausgenommen.
- Unter **Einstellungen → Ticketbenachrichtigungen** wählen Sie die Ereignisse je Einheit. Anfangs sind alle eingeschaltet. Untereinheiten übernehmen die jeweils nächste übergeordnete Einstellung. Stellen Sie die Vererbung wieder her, um eine eigene Einstellung aufzuheben.

Testen Sie mit Beispieltickets in einer isolierten Warteschlange. Die Ereignisnamen beginnen mit `superpowers_`. Die Nachricht enthält einen Ticketlink statt des Tickettexts. Fehlen Nachrichten, prüfen Sie Modulstatus, Profile, persönliche Einstellungen der Einheit, Regel-IDs und Warteschlangenverarbeitung.

## Wartung und Umstieg

Beim Deaktivieren bleiben die Einstellungen erhalten. Die Deinstallation löscht sie einschließlich der persönlichen Auswahl. Aktive Vorgängerplugins ticketboard und agentnotifications pausieren die entsprechenden Module. Folgen Sie beim Wechsel der [Anleitung für Offline-Umstieg und Rückkehr](https://github.com/rgruenewald/glpi-plugins/blob/main/plugins/superpowers/README.md#offline-transition-from-ticketboard-and-agentnotifications). Prüfen Sie die Wiederherstellung Ihrer Sicherung, leeren Sie die Warteschlange durch reguläre Verarbeitung und stoppen Sie Zugriffe und Hintergrundprozesse. Lassen Sie die Vorgänger installiert. Der Offline-Schalter selbst stoppt keine Zugriffe. Prüfen Sie vor der Freigabe beide Pluginzustände und testen Sie den Versand. Spielen Sie alte Ereignisse nicht erneut ein.
