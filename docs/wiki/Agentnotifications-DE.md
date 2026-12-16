# Agent Notifications

[English](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-EN) · [Alle Plugins](https://github.com/rgruenewald/glpi-superpowers/wiki/Home)

Agent Notifications informiert Agenten per E-Mail über Tickets in GLPI 12.0.x. Die Nachrichten enthalten einen Betreff und einen Link zum Ticket, aber keinen Tickettext und keine Anhänge.

## Installieren und einschalten

**Bei einem Wechsel zuerst offline sichern und die Umstellung planen.** Deinstallieren Sie das bisherige Plugin nicht. Agent Notifications verwendet die vorhandene Tabelle `glpi_plugin_agentnotifications_preferences` direkt. Das Plugin übernimmt keine Daten aus anderen Tabellen und stoppt keine anderen Absender.

Bei einer Neuinstallation entpacken Sie das Verzeichnis `agentnotifications/` unter `plugins/`. Führen Sie im GLPI-Stammverzeichnis als Webserverbenutzer folgende Befehle aus. Ersetzen Sie ADMIN durch den Anmeldenamen eines GLPI-Administrators:

    php bin/console plugin:install agentnotifications --username=ADMIN
    php bin/console plugin:activate agentnotifications

**Der Versand bleibt zunächst aus.** Prüfen Sie die E-Mail-Einstellungen und die Verarbeitung der GLPI-Warteschlange. Öffnen Sie **Konfiguration → Plugins → Agent Notifications** mit dem Recht, die Konfiguration zu ändern.

Aktive E-Mail-Regeln für Tickets mit den Ereignissen `new`, `add_followup` oder `assign_user` blockieren den Versand, auch bei anderen Empfängern. Prüfen Sie die angezeigten Regel-IDs. Benötigen Sie eine dieser Regeln, lassen Sie den Versand im Plugin ausgeschaltet. Das Plugin ändert keine Regeln. Auch später auftretende Konflikte unterbrechen den Versand.

Wählen Sie nur zentrale Profile aus, die neue Tickets erhalten dürfen. Aktivieren Sie die Benachrichtigungen und speichern Sie. Laden Sie offene Seiten neu und starten Sie dauerhaft laufende Hintergrundprozesse neu.

## Wer erhält welche Nachricht?

- Neue Tickets und öffentliche externe Antworten auf Tickets ohne zugewiesenen Benutzer gehen an die ausgewählten Profile der jeweiligen Einheit.
- Bei Tickets mit zugewiesenen Benutzern erhalten diese die externen Antworten, sofern ihre Benachrichtigungen aktiv sind.
- Bei einer Zuweisung erhalten nur neu zugewiesene Benutzer eine Nachricht.

Sie erhalten keine Nachricht über Ihre eigenen Aktionen. Interne Antworten, private Notizen und ausdrücklich unterdrückte Ereignisse lösen keine Benachrichtigungen aus.

Unter **Persönliche Einstellungen → Ticketbenachrichtigungen** können Sie die drei Fälle je Einheit ändern. Anfangs sind alle drei ausgewählt. Untereinheiten übernehmen die nächste übergeordnete Einstellung. **Vererbung wiederherstellen** entfernt die eigene Einstellung für diese Einheit.

Testen Sie mit einem Beispielticket und einer isolierten Warteschlange. Prüfen Sie Empfänger und Sprache beim Ereignis `agentnotifications_new`. Beim Deaktivieren bleiben die Einstellungen erhalten. Die Deinstallation löscht auch die persönlichen Einstellungen. Bereits eingereihte Nachrichten bleiben in der Warteschlange.
