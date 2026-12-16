# Fehlerbehebung

[Start](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [English](https://github.com/rgruenewald/glpi-superpowers/wiki/Troubleshooting-EN) · [Administratorhandbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE)

## Zuerst den Versandstatus klären

Prüfen Sie im **Versandprotokoll** beide Spalten. Ein Browserfehler oder fehlender Folgeeintrag beweist keinen SMTP-Fehler. Interne Notizen haben keinen Eintrag im Versandprotokoll.

| Versand (SMTP) | Verlauf | Nächster Schritt |
| --- | --- | --- |
| Offen | Ausstehend | Der Versand ist nicht bestätigt. Vor einer Wiederholung mit dem Administrator klären. |
| Fehlgeschlagen | Nicht erfasst | Fehler im Versanddetail prüfen und Ursache beheben. |
| Gesendet | Erfasst | Der Mailserver hat die E-Mail angenommen. Bei einer Statuswarnung den Ticketstatus separat prüfen. |
| Gesendet | Ausstehend oder Fehlgeschlagen | **Nicht erneut senden.** Verlauf und Dokumente prüfen. |

SMTP-Erfolg bedeutet Annahme durch den Transport, keine garantierte Posteingangszustellung oder Lesebestätigung. Nach Absturz, unterbrochener Anfrage oder unklarem Transportergebnis vor einer manuellen Wiederholung mit dem Mailsystem abgleichen. Ticketmailer wiederholt Teilfehler nicht automatisch.

Bei **Neue E-Mail** kann das Ticket bereits existieren, obwohl der Versand noch nicht begonnen hat. Prüfen Sie zuerst die Ticketnummer oder suchen Sie nach Betreff und Erstellungszeit. Legen Sie bei unklarem Ergebnis kein zweites Ticket an. Ein fehlender Protokolleintrag allein klärt den Vorgang nicht.

## Antwortaktion fehlt oder Zugriff verweigert

1. Aktivierung von GLPI Superpowers und dem Modul Ticketmailer sowie Kompatibilität mit GLPI 12.0.x / PHP ab 8.3 und die PHP-Anforderungen von GLPI prüfen.
2. Zentrale Oberfläche, Ticketänderungsrecht im aktiven Profil, Einheitszugriff, Lese- und Änderungsrechte am Ticket sowie das Recht für Folgeeinträge prüfen.
3. Antwortrichtlinie und globale Schaltflächensichtbarkeit prüfen. Eine hervorgehobene oder umgeleitete native Antwort kann den separaten Einstieg ersetzen.
4. Nach Rechte- oder Konfigurationsänderungen neu laden. Sichtbarkeit umgeht keine Berechtigungen.

Für eine Lösung per E-Mail wählen Sie im Editor **Status danach → Gelöst**. Eine eigene Lösungsschaltfläche hat Ticketmailer nicht. Ist **Gelöst** nicht verfügbar, Statuswechselrechte, Pflichtfelder und einen bereits gelösten oder geschlossenen Ticketstatus prüfen. Profilrechte nicht nur zum Umgehen einer korrekten Lebenszyklusbeschränkung ändern.

## Ticket erstellen öffnet den E-Mail-Editor oder ist gesperrt

Prüfen Sie **Ticketerstellung** für die aktive Entität und das Profil, nicht die Antwortrichtlinie. Starten Sie bei **Nur Ticketmailer** über **Ticket erstellen**, nicht über ein verknüpftes Objekt oder Kanban. Prüfen Sie Absender, An-Adresse und Pflichtangaben unter **Ticketdetails**. Lassen Sie bei einer unpassenden Vorlage Kategorie und Vorlage prüfen. Suchen Sie nach einem SMTP-Fehler zuerst das bereits erstellte Ticket.

## Formular wird vor dem Versand abgewiesen

- **Ungültiger Empfänger:** gültige Adressen und die dokumentierten Trennzeichen verwenden. Ein ungültiger Eintrag weist die gesamte Anfrage ab und wird nicht still entfernt. An, CC und BCC zusammen auf höchstens 50 Einträge begrenzen.
- **Kein Empfänger:** bei Ticketantworten genügt To, CC oder BCC. Neue Konversationen benötigen einen To-Empfänger.
- **Betreff/Nachricht erforderlich:** lesbaren Betreff und nicht leeren Nachrichtentext angeben. Ausgeblendete Felder brauchen weiterhin gültige Werte.
- **Quelle des Folgeeintrags nicht verfügbar:** eine aktive, für Folgeeinträge zugelassene Quelle wählen oder die optionale Auswahl leeren.
- **Ticketstatus geändert:** Formular neu laden, aktuellen Zustand prüfen und gewünschten Wechsel erneut wählen. Ein veraltetes Formular wird nicht gesendet.
- **Postfachwarnung:** passenden aktiven Kollektor-Login prüfen. Nur bestätigen, wenn der Versand dorthin beabsichtigt ist.
- **Anhang zu groß oder nicht zugänglich:** Gesamtgröße reduzieren, GLPI-/PHP-Uploadlimits und Dokumentzugriff prüfen. Entfernte oder unlesbare Dokumente sind nicht wiederverwendbar.

## SMTP schlägt fehl oder die Nachricht kommt nicht an

SMTP-Host, Port, TLS/Authentifizierung und Entitätsabsender in GLPI prüfen. Ticketmailer hat keine eigenen Zugangsdaten. Mit Auditfehler und GLPI-/Mailserver-Logs zwischen Verbindungs-, Anmelde-, Absenderregel- und nachgelagerten Filterproblemen unterscheiden.

Keine Zugangsdaten, Tokens, vollständigen Kundennachrichten oder unbereinigten Empfängerlisten in Issues veröffentlichen. SMTP-Erfolg mit späterem Spamfilter oder Rückläufer ist nicht dasselbe wie ein SMTP-Versandfehler.

## Nachricht zugestellt, Ticket aber unvollständig

Öffnen Sie den Betreff im Versandprotokoll und prüfen Sie **Technische Details**:

- **Folgeeintrag:** Die Nachricht wurde auch dann versendet, wenn kein Timeline-Eintrag vorhanden ist.
- **Dokumentverknüpfung:** Ein Folgeeintrag kann bereits existieren. Seit 2.6.2 bleibt dessen Auditverknüpfung trotz Fehler bei der Dokumentverknüpfung erhalten.
- **Statuswechsel:** Versand oder Notizerstellung können erfolgreich gewesen sein, der gewünschte Statuswechsel jedoch nicht. Aktuellen Status und Lebenszyklusrechte prüfen.

Fehlende GLPI-Daten mit den regulären berechtigten Verfahren korrigieren oder dokumentieren. **Nicht erneut auf Senden klicken, nur um Folgeeintrag, Dokumentverknüpfung oder Statuswechsel herzustellen.** Bei neuen Konversationen außerdem prüfen, ob das neue Ticket bereits existiert.

## Gesendeter Anhang fehlt bei einer späteren Antwort

Seit 2.6.2 werden neue Uploads nach dem Versand als auswählbare Ticketdokumente gespeichert. Ein Update ergänzt ältere Uploads nicht rückwirkend. Prüfen Sie Dokumentrechte, Lesbarkeit und die Verknüpfung im Versandprotokoll.

## Unerwarteter Inhalt, Status oder Benachrichtigungen

- Entitätsvorgaben und persönliche Einstellungen für Vorlage, Signatur und Wartend prüfen.
- Ist **Wartend** vorausgewählt, wählen Sie für den bisherigen Status **Unverändert**.
- Ohne gewählten Wechsel erhalten Version 2.6.1 und neuer den Status bei Antworten und Notizen. Älterer Code kann anders reagieren.
- Eine Lösungsvorlage kopiert Text in die Zwischenablage. Fügen Sie ihn im Editor ein. Nur **Status danach → Gelöst** fordert den Statuswechsel an.
- E-Mail-Folgeeinträge unterdrücken native Benachrichtigungen. Interne Notizen können weiterhin native Benachrichtigungen für private Folgeeinträge auslösen.
- Vollständige BCC-Sichtbarkeit in Timeline und Audit ist beabsichtigt. Siehe [Datenschutz](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE#datenschutz-aufbewahrung-und-deinstallation).

## Fehler melden

Plugin-/GLPI-/PHP-Version, aktives Profil und Entitätskontext, Schritte mit synthetischen Daten, erwartetes und tatsächliches Ergebnis, Audit-ID/-Status und tatsächlichen SMTP-Versand angeben. Dafür [GitHub Issues](https://github.com/rgruenewald/glpi-superpowers/issues) verwenden. Bei Sicherheitsproblemen stattdessen der [Sicherheitsrichtlinie](https://github.com/rgruenewald/glpi-superpowers/blob/main/SECURITY.md) folgen und keine vertraulichen Details veröffentlichen.
