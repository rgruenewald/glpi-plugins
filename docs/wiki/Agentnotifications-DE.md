# Agent Notifications

[English](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-EN) · [GLPI Superpowers](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE)

Agent Notifications verschickt über die GLPI-Warteschlange einen Betreff und einen Ticketlink ohne Tickettext oder Anhänge. Das Modul versendet keine Nachrichten aus Ticketmailer.

**Der Versand ist zunächst aus.** Prüfen Sie die GLPI-Mailkonfiguration und die Verarbeitung der Warteschlange. Öffnen Sie **Konfiguration → Plugins → GLPI Superpowers** mit dem Recht, die Konfiguration zu ändern. **Agent Notifications**: Aktive E-Mail-Regeln für Tickets mit den Ereignissen `new`, `add_followup` oder `assign_user` blockieren den Versand, auch bei anderen Empfängern. Prüfen Sie die angezeigten Regel-IDs. Benötigen Sie eine dieser Regeln, lassen Sie den Versand im Plugin ausgeschaltet. Das Plugin ändert keine Regeln. Auch später auftretende Konflikte unterbrechen den Versand.

Öffnen Sie die Kachel **Agentenbenachrichtigungen**. Wählen Sie nur zentrale Profile aus, die neue Tickets erhalten dürfen. Warten Sie auf **Gespeichert** und schalten Sie das Modul auf der Kachel ein. Laden Sie offene Seiten neu und starten Sie dauerhaft laufende Hintergrundprozesse neu.

## Wer erhält welche Nachricht?

- Neue Tickets und öffentliche externe Antworten auf Tickets ohne zugewiesenen Benutzer gehen an die ausgewählten Profile der jeweiligen Einheit.
- Bei Tickets mit zugewiesenen Benutzern erhalten diese die externen Antworten, sofern ihre Benachrichtigungen aktiv sind.
- Bei einer Zuweisung erhalten nur neu zugewiesene Benutzer eine Nachricht.

Sie erhalten keine Nachricht über Ihre eigenen Aktionen. Interne Antworten, private Notizen und ausdrücklich unterdrückte Ereignisse lösen keine Benachrichtigungen aus.

Unter **Persönliche Einstellungen → Ticketbenachrichtigungen** können Sie die drei Fälle je Einheit ändern. Anfangs sind alle drei ausgewählt. Untereinheiten übernehmen die nächste übergeordnete Einstellung. Die Zeile zeigt die eigene Einstellung, die Herkunft der geerbten Werte oder den Standard. Der Name der übergeordneten Einheit erscheint nur bei ausreichendem Zugriff. Änderungen gelten sofort. **Zurücksetzen** entfernt Ihre eigene Einstellung. Danach gilt wieder die geerbte Einstellung oder der Standard.

Testen Sie mit einem Beispielticket und einer isolierten Warteschlange. Prüfen Sie Empfänger und Sprache bei einem neuen Ticket. Beim Deaktivieren bleiben die Einstellungen erhalten. Die Deinstallation von GLPI Superpowers löscht auch die persönlichen Einstellungen. Bereits eingereihte Nachrichten bleiben in der Warteschlange.
