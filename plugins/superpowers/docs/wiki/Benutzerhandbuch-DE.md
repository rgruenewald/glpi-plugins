<!-- markdownlint-disable MD013 -->

# Benutzerhandbuch: Ticketmailer (GLPI Superpowers)

[Dokumentationsstart](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [English](https://github.com/rgruenewald/glpi-superpowers/wiki/User-Guide-EN) · [Installation und Administration](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE)

Mit Ticketmailer schreiben Sie E-Mails aus einem Ticket, beginnen eine neue Unterhaltung oder erfassen eine interne Notiz direkt in GLPI. Das Modul Ticketmailer muss aktiviert sein. GLPI Superpowers 3.x benötigt GLPI 12.0.x und PHP ab 8.3. Die [Versionshinweise](https://github.com/rgruenewald/glpi-superpowers/wiki/Versionshinweise-DE) helfen beim Vergleich mit Ihrer installierten Version.

Die Bilder stammen als Beispiele aus der Testinstanz zu Version 2.4.0 mit synthetischen Tickets und Empfängern unter example.test. Sichtbare Aktionen und Felder hängen von Ihren Rechten und der Konfiguration ab. Je nach GLPI-Sprache und Konfiguration heißt die E-Mail-Aktion auch **Antworten**.

## Schnellstart

1. Öffnen Sie ein Ticket und wählen Sie **E-Mail antworten** oder die konfigurierte Aktion **Antworten**.
2. Lassen Sie **E-Mail** ausgewählt. Prüfen Sie An, CC und BCC.
3. Schreiben Sie Betreff und Nachricht. Fügen Sie die benötigten Dateien hinzu.
4. Prüfen Sie **Status danach** und mögliche Empfängerwarnungen.
5. Wählen Sie einmal **E-Mail senden**. Prüfen Sie das Ergebnis im **Versandprotokoll**.

> **BCC ist innerhalb von GLPI nicht vertraulich.** Jeder mit Leserecht auf das Ticket sieht die vollständige BCC-Liste im Ticketbeitrag und im Versanddetail. In den sichtbaren An-/CC-Kopfzeilen der E-Mail erscheinen BCC-Empfänger nicht.

## 1. Aus einem Ticket antworten

**Antworten** öffnet den E-Mail-Editor neben dem Ticketverlauf. Sie können beide Bereiche unabhängig voneinander scrollen. Ziehen Sie die Trennlinie oder verschieben Sie sie mit den Pfeiltasten. Ein Doppelklick oder die Eingabetaste stellt die ursprüngliche Aufteilung wieder her.

Bei wenig Platz wechseln Sie zwischen Verlauf und Editor. Im angedockten Editor bleiben Ihre Eingaben mit **Editor ausblenden** auf der geöffneten Ticketseite erhalten. Mit **Eingaben verwerfen** löschen Sie nach Bestätigung sowohl die E-Mail als auch die interne Notiz. Laden Sie die Seite nicht neu, wenn Sie weiterschreiben möchten.

![Früherer E-Mail-Dialog mit Empfängern, Ticketkennung im Betreff, Editor, Anhängen und Statusschaltern](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/images/current/compose-de.png)

Fehlt die Aktion? Für eine E-Mail-Antwort benötigen Sie die zentrale GLPI-Oberfläche, Zugriff auf die Einheit, Lese- und Änderungsrechte am Ticket sowie das Recht, einen Folgeeintrag hinzuzufügen. Lassen Sie auch die Antwortrichtlinie prüfen. Im Self-Service bleibt die native GLPI-Antwort verfügbar, soweit Ihre Rechte dies erlauben.

### Empfänger auswählen

- **An:** Antragsteller des Tickets werden vorbelegt.
- **CC:** Beobachter des Tickets werden vorbelegt.
- Zugewiesene Bearbeiter werden nicht automatisch hinzugefügt.
- **BCC:** Empfänger hinzufügen, die nicht in den sichtbaren Kopfzeilen der E-Mail stehen sollen. Ticketleser können sie trotzdem sehen.

Leere Felder blenden Sie mit **+ CC** oder **+ BCC** ein. An, CC und BCC dürfen zusammen höchstens **50 Einträge** enthalten.

Trennen Sie mehrere Adressen durch Komma, Semikolon oder Zeilenumbruch. Für GLPI-Benutzer geben Sie mindestens zwei Zeichen eines Anmeldenamens, Namens oder einer Standard-E-Mail-Adresse ein und wählen einen Vorschlag. Die Vorschläge berücksichtigen die Sichtbarkeit der Einheiten. Externe E-Mail-Adressen sind ebenfalls möglich.

Prüfen Sie die Empfängermarken vor dem Versand. Über **×** entfernen Sie eine Adresse; die Löschschaltfläche des Feldes leert das Feld. Mindestens ein gültiger Empfänger in An, CC oder BCC ist erforderlich. Versand ausschließlich an BCC ist erlaubt. Ungültige, nicht leere Adresseingaben führen zu einem Fehler und werden nicht stillschweigend entfernt.

### Betreff und Zuordnung von Antworten

Schreiben Sie den Betreff neben der festen Kennung **[GLPI #Ticketnummer]**. Diese Kennung bleibt normalerweise im versendeten Betreff, damit GLPI eingehende Antworten dem Ticket zuordnen kann.

Aktivieren Sie unter **Versandoptionen** die Option **Neue Konversation beginnen** nur, wenn Sie die Kennung bewusst weglassen möchten. **Antworten können dadurch ein neues Ticket erzeugen.** Die Option selbst erstellt beim Antworten aus einem bestehenden Ticket kein weiteres Ticket.

Betreff und Nachricht dürfen nicht leer sein. Je nach Einheitskonfiguration kann eine Ticketvorlage Betrefftext und eine bearbeitbare Signatur liefern. Prüfen Sie beides vor dem Versand.

### Vorlagen und Wissensdatenbank

Öffnen Sie **Vorlagen und Wissensdatenbank**. Die Auswahl einer Antwortvorlage, einer Lösungsvorlage oder eines Wissensartikels kopiert den Text in die Zwischenablage. Setzen Sie den Cursor an die gewünschte Stelle und fügen Sie den Text ein. Die Auswahl ersetzt weder Ihre Nachricht noch ändert sie den Ticketstatus. Welche Vorlagen und Quellen verfügbar sind, hängt von der Konfiguration ab.

## 2. Dateien, eingebettete Bilder und öffentlicher Verlauf

### Neue Datei hochladen

Wählen Sie **Dateien anhängen** oder ziehen Sie Dateien in den Anhangsbereich. Prüfen Sie die angezeigte Auswahl. Es gelten die Uploadgrenzen von GLPI. Zu große oder abgewiesene Dateien müssen vor dem Versand korrigiert werden.

Seit 2.6.2 speichert GLPI neue Uploads nach erfolgreichem Versand als Ticketdokumente und verknüpft sie mit dem Folgeeintrag. Sie können sie in späteren Antworten wiederverwenden. Vorhandene Dokumente werden nicht dupliziert.

Für eingebettete Bilder nutzen Sie die Bildfunktionen des Editors, fügen ein kopiertes Bild ein oder ziehen ein Bild in den Nachrichtentext. Kontrollieren Sie die Darstellung vor dem Versand.

### Vorhandene Ticketanhänge verwenden

Öffnen Sie **Ticketdateien**. Bei mehr als fünf Dateien können Sie die Liste filtern. Der Zähler zeigt auch ausgewählte Dateien, die der Filter ausblendet. Wenn am Ticket oder an öffentlichen Ticketbeiträgen Dateien hängen, können Sie die gewünschten Dateien einzeln auswählen. Öffnen Sie einen Dateilink zum Prüfen in einem eigenen Tab. Anhänge privater Ticketbeiträge werden über diese Auswahl weder angeboten noch versendet.

### Öffentlichen Ticketverlauf hinzufügen

Prüfen Sie unter **Öffentlichen Verlauf anzeigen**, welche Inhalte die Empfänger sehen würden. Erst **Öffentlichen Ticketverlauf als Text einfügen** ergänzt die Nachricht. Die Option ist zunächst aus. Dateien wählen Sie separat aus.

Bei früheren Ticketmailer-E-Mails wird nur der Nachrichtentext zitiert, nicht die automatisch eingefügte Empfängerliste mit BCC oder die Downloadlinks. Lässt sich der Text eines verknüpften Eintrags nicht mehr erkennen, fehlt dieser Eintrag im Zitat. Adressen im Nachrichtentext bleiben sichtbar.

Private Ticketbeiträge und deren Dokumente bleiben ausgeschlossen. Prüfen Sie auch den öffentlichen Verlauf: Er kann Informationen enthalten, die Sie diesen Empfängern nicht weitergeben möchten.

## 3. Interne Notizen und Moduswechsel

Wählen Sie **Interne Notiz** direkt im Ticket oder wechseln Sie im Editor zu dieser Option. Das native GLPI-Formular für private Ticketbeiträge öffnet sich im selben Bereich wie die E-Mail. Es enthält keine Ticketmailer-Empfängerfelder und keine automatisch erzeugte E-Mail-Signatur. Schreiben Sie die Notiz, fügen Sie bei Bedarf Dateien hinzu, prüfen Sie die Statusoptionen und wählen Sie **Interne Notiz hinzufügen**. Die Empfängerprüfung beginnt beim direkten Einstieg erst, wenn Sie zu **E-Mail** wechseln.

![Früherer Dialog für eine interne Notiz mit nativem GLPI-Editor und der Aktion Hinzufügen](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/images/current/internal-note-de.png)

Die Notiz ist nach den nativen GLPI-Rechten und Sichtbarkeitsregeln privat. **Sie durchläuft weder den SMTP-Versand noch das Versandprotokoll von Ticketmailer. Die in GLPI konfigurierten Benachrichtigungen für Ticketbeiträge gelten jedoch weiterhin.** Eine private Notiz bedeutet deshalb nicht grundsätzlich, dass keine Benachrichtigungs-E-Mail entstehen kann.

Beim Wechsel zwischen E-Mail und interner Notiz bleiben die Eingaben und Anhänge der beiden Formulare erhalten, solange der Editor auf der Seite bleibt. Das sind keine gespeicherten Entwürfe. Verlassen Sie sich nach Neuladen, Verlassen des Tickets oder Sitzungsende nicht auf eine Wiederherstellung.

[Video: E-Mail → Interne Notiz → E-Mail](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/videos/switch-modes.mp4) (etwa 7 Sekunden, englische Oberfläche, ohne Ton).

*Die echte Bildschirmaufnahme zeigt, wie die Empfängerfelder im Notizmodus verschwinden und der E-Mail-Text beim Zurückwechseln wieder erscheint. Anfang und Ende sind gekürzt. Die Aufnahme läuft in Originalgeschwindigkeit und zeigt keinen Versand.*

## 4. Ticketstatus wählen

Wählen Sie den Status getrennt von der Art des Beitrags. Eine E-Mail braucht mindestens einen Empfänger. Auch mit leeren Empfängerfeldern können Sie in Ticketmailer keinen öffentlichen Beitrag ohne Versand speichern. Für einen privaten Beitrag wechseln Sie zu **Interne Notiz** und schreiben den Text dort.

Prüfen Sie **Status danach**, bevor Sie die E-Mail senden oder die Notiz hinzufügen. Die Auswahl hängt vom Modus, dem Ticketstatus und Ihren Rechten ab:

- **Unverändert** behält den aktuellen Status bei, auch bei gelösten oder geschlossenen Tickets, sofern GLPI Folgeeinträge erlaubt.
- **Wartend** kann bei E-Mails je nach Einheit und persönlichen Einstellungen vorausgewählt sein. Wählen Sie stattdessen **Unverändert**, wenn Sie den Status beibehalten möchten.
- Mit **In Bearbeitung** wechseln Sie zum Status Zugewiesen, sofern GLPI das erlaubt.
- Um eine Lösung per E-Mail zu schicken, wählen Sie **Gelöst** und dann **Senden und lösen**. Erst nach dem Versand und dem Eintrag im Verlauf legt Ticketmailer die Lösung in GLPI an. Eine eigene Lösungsschaltfläche gibt es in Ticketmailer nicht. Die Auswahl einer Vorlage allein löst das Ticket nicht.

Hat sich der Status seit dem Öffnen geändert, laden Sie das Formular vor dem Senden neu. Statusänderungen erfolgen nach erfolgreichem Versand oder Anlegen der Notiz. Ein SMTP-Fehler ändert den Status nicht. Scheitert der Statuswechsel erst nach Zustellung, wird die E-Mail nicht erneut gesendet.

## 5. Warnung vor einem GLPI-Postfach

Stimmt ein Empfänger mit der E-Mail-Anmeldung eines aktiven GLPI-Mail-Kollektors überein, erscheint eine Warnung. Der Versand an einen Kollektor kann E-Mails wieder in GLPI einspeisen.

1. Prüfen Sie die Adresse. Entfernen oder korrigieren Sie sie bei Bedarf.
2. Ist sie beabsichtigt, bestätigen Sie ausdrücklich den Versand trotz Postfachtreffer.
3. Senden Sie erst nach Prüfung der Warnung erneut ab.

Der Server prüft Adresse und Bestätigung vor dem Versand nochmals. **Die Erkennung ist nicht vollständig:** Sie vergleicht exakte, normalisierte E-Mail-Anmeldungen, aber keine Aliasse, Weiterleitungen oder Kollektor-Anmeldungen ohne E-Mail-Format. Keine Warnung ist kein Nachweis für eine sichere Adresse.

## 6. Senden und Ergebnis prüfen

Prüfen Sie Empfänger, Betreff, Text, Dateien, Verlauf und Statusoptionen. Wählen Sie anschließend einmal **E-Mail senden**. Ticketmailer unternimmt einen SMTP-Versuch über die vorhandenen GLPI-Mail-Einstellungen. Es gibt weder automatische Wiederholung noch Versandwarteschlange.

| Ergebnis | Bedeutung | Nächster Schritt |
| --- | --- | --- |
| Gesendet und protokolliert | SMTP war erfolgreich und die E-Mail wurde als Ticketbeitrag gespeichert. | Verlauf oder Versanddetail prüfen. SMTP-Erfolg beweist weder den Eingang im Postfach noch das Lesen durch den Empfänger. |
| Fehlgeschlagen | Der SMTP-Versuch ist fehlgeschlagen. | Geschütztes Versanddetail öffnen und die Ursache administrativ prüfen lassen. Es gibt keinen automatischen Neuversand. |
| Unvollständig | SMTP war erfolgreich, aber ein späterer GLPI-Schritt schlug fehl: Folgeeintrag, Dokumentverknüpfung. Ein Folgeeintrag kann bereits existieren. | **Nicht erneut senden.** Die E-Mail wurde bereits versendet. Lassen Sie den fehlgeschlagenen GLPI-Schritt prüfen. |

Bei unklarem Ergebnis prüfen Sie im **Versandprotokoll** beide Angaben: **Versand (SMTP)** und **Verlauf**. Steht der Versand auf **Offen**, klären Sie den Versuch vor einer Wiederholung. Bei **Gesendet** nicht erneut senden, auch wenn der Verlauf noch **Ausstehend** ist. Ein fehlgeschlagener Statuswechsel wird separat gemeldet. Prüfen Sie in diesem Fall den Ticketstatus, auch wenn der Verlauf als **Erfasst** angezeigt wird.

### Ticketverlauf und Versandprotokoll

Ein vollständiger E-Mail-Versand erzeugt einen normalen öffentlichen Ticketbeitrag mit Absender, Zeit, An/CC/BCC, Betreff, Nachricht und geschützten Dateilinks. Dieser E-Mail-Beitrag löst keine zweite GLPI-Benachrichtigungs-E-Mail aus.

Öffnen Sie im Ticket **Versandprotokoll** und wählen Sie einen Betreff. Die Detailansicht zeigt Protokoll, Versandinformationen und Dateien. Nur Ticketleser können Nachrichtendetails und gespeicherte ausgehende Anhänge öffnen. Dazu gehört auch die vollständige BCC-Liste.

![Früheres Versanddetail mit vollständiger BCC-Liste, Nachricht und gespeichertem Anhang](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/images/current/sent-detail-de.png)

Private Notizen bleiben native GLPI-Ticketbeiträge und erscheinen nicht als E-Mail-Einträge im Ticketmailer-Versandprotokoll.

## 7. Neue E-Mail ohne vorhandenes Ticket

Ist **Nur Ticketmailer** aktiv, wählen Sie **Ticket erstellen** statt **Neue E-Mail**. Schreiben Sie auch bei telefonischen oder persönlichen Meldungen eine Bestätigung. Wählen Sie unter **Ticketdetails** die tatsächliche Anfragequelle. Fehlen Pflichtangaben, öffnet sich der Bereich automatisch. Prüfen Sie nach einem Wechsel von Absender, Typ oder Kategorie die Vorgaben erneut.

Im Standardmodus wählen Sie **Helpdesk → Neue E-Mail**. In der englischen GLPI-Oberfläche heißt das Menü **Assistance → New email**. Diese Aktion ist etwas anderes als **Neue Konversation beginnen** in einer Ticketantwort.

![Frühere Seite Neue E-Mail mit Absendereinheit, Empfängerfeldern, Editor und Senden](https://raw.githubusercontent.com/wiki/rgruenewald/glpi-superpowers/images/current/new-email-de.png)

1. Wählen Sie **Absender**. Die Liste enthält berechtigte Einheiten mit einer konfigurierten Absenderadresse.
2. Geben Sie mindestens einen Empfänger in **An** ein. Ergänzen Sie Betreff, Nachricht und bei Bedarf Dateien.
3. Prüfen Sie die ausgewählte Einheit und Signatur.
4. Wählen Sie einmal **Ticket erstellen und senden**.

Mit **Abbrechen** kehren Sie zur Ticketliste zurück, ohne ein Ticket anzulegen. Beim Senden wird das Ticket in der gewählten Absendereinheit erstellt. Danach wird die E-Mail versendet und protokolliert. An-Empfänger werden Antragsteller, CC-Empfänger Beobachter. BCC-Empfänger werden keine Beobachter, bleiben aber für Ticketleser im Versanddatensatz sichtbar. Die Ticketbeschreibung enthält einen Punkt (`.`), damit das Pflichtfeld ausgefüllt ist. Der Nachrichtentext steht im Verlauf.

Die Absenderauswahl bestimmt Ticketeinheit und Signatur, ohne Ihre aktive GLPI-Einheit umzuschalten. Die Aktion benötigt Rechte zum Erstellen, Aktualisieren und Lesen von Tickets in einer berechtigten Einheit. Fehlt ein gültiger Absender, lassen Sie Einheitsadresse und Rechte prüfen.

Tritt nach der Ticketerstellung ein Fehler auf, prüfen Sie das erstellte Ticket und das Versandprotokoll, bevor Sie etwas wiederholen. Erzeugen Sie keine doppelten Tickets und versenden Sie keine E-Mail erneut, deren SMTP-Versuch bereits erfolgreich war.

## 8. Grenzen und Fehlersuche

- Ticketmailer ist ein ausgehender E-Mail-Editor, kein Posteingang. Es ruft keine E-Mails ab und synchronisiert kein IMAP.
- Es speichert keine dauerhaften Entwürfe, stellt keine Versandaufträge in eine Warteschlange und wiederholt den Versand nicht automatisch.
- Der Mailtransport wird in GLPI eingerichtet, nicht in Ticketmailer.
- Schaltflächen, Vorlagen, Quellenauswahl, Statusvorgaben und Reihenfolge des Verlaufs sind administrativ konfigurierbar.
- Auch mit bekannter Downloadadresse benötigen gespeicherte Anhänge ein Ticketleserecht.

Nennen Sie bei einer Fehlermeldung Ticketnummer, Zeitpunkt, angezeigtes Ergebnis und bereinigten Fehlertext. Veröffentlichen Sie keine SMTP-Zugangsdaten, echten Empfängerlisten oder privaten Ticketinhalte in öffentlichen Issues.

[Installation und Administration](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE) · [Sicherheitsrichtlinie](https://github.com/rgruenewald/glpi-superpowers/blob/main/SECURITY.md) · [Zur Dokumentationsstartseite](https://github.com/rgruenewald/glpi-superpowers/wiki/Home)

## Weitere Hilfe

- [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE)
- [Administratorhandbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Administratorhandbuch-DE)
- [Fehlerbehebung](https://github.com/rgruenewald/glpi-superpowers/wiki/Fehlerbehebung-DE)
- [Versionshinweise](https://github.com/rgruenewald/glpi-superpowers/wiki/Versionshinweise-DE)
