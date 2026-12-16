# Versionshinweise

[Start](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [English](https://github.com/rgruenewald/glpi-superpowers/wiki/Version-Notes-EN) · [Releases](https://github.com/rgruenewald/glpi-superpowers/releases) · [Vollständiges Changelog](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/CHANGELOG.md)

Diese Hinweise erklären die für Benutzer und Administratoren relevanten Änderungen seit dem bisherigen Wiki zu 2.4.0. Sie ersetzen weder Release-Pakete noch das vollständige Changelog. Vor der Nutzung unveröffentlichter Funktionen die tatsächlich installierte Version prüfen.

## Noch nicht veröffentlicht: Antworten direkt im Ticket

E-Mail und native private Notiz nutzen denselben Editorbereich, behalten aber getrennte Texte. Der Schalter für einheitliche Antworten und das öffentliche Speichern ohne Versand entfallen. Den Status wählen Sie getrennt. Für eine Lösung wählen Sie im E-Mail-Modus **Gelöst** statt einer eigenen Lösungsschaltfläche von Ticketmailer.

## GLPI Superpowers 3.0.0

GLPI Superpowers benötigt GLPI 12.0.x und eine von GLPI unterstützte PHP-Version ab 8.3. Ticketmailer ist eines von sechs Modulen. Bei einer Neuinstallation sind alle Module aus. Für bisherige Einzelplugins gilt die Anleitung zur [Offline-Umstellung](https://github.com/rgruenewald/glpi-superpowers/blob/main/plugins/superpowers/docs/migration.md). Nicht deinstallieren. Prüfen Sie danach Einstellungen, Versandprotokoll und Anhänge.

Die folgenden Hinweise betreffen frühere Ticketmailer-Versionen.

## 2.11.0: manuelle Ticketerstellung

Administratoren können die manuelle Erstellung je Entität und zentralem Profil auf Ticketmailer umstellen. GLPI-Standard bleibt voreingestellt. Der Editor enthält jetzt Ticketdetails und prüft GLPI-Ticketvorlagen. Eine Schemamigration ist nicht nötig.

## Quellstand 2.9.0: verzögertes Laden und angedockter Editor

Prüfen Sie unter **Releases**, welches Paket verfügbar ist. Im Quellstand 2.9.0 gelten folgende Änderungen:

- Beim Öffnen eines Tickets wird nur das E-Mail-Formular vorab geladen, sofern es verfügbar ist. Lösung, interne Notiz und deren Editoren laden erst bei Bedarf; der erste Klick kann daher auf die Anfrage warten.
- Beim Einstieg als interne Notiz werden E-Mail-Empfänger erst beim Wechsel zu E-Mail geprüft.
- In breiten Ticketlayouts dockt der E-Mail-Editor neben der Timeline an. Die Trennlinie lässt sich ziehen oder mit Pfeiltasten verschieben und per Doppelklick oder Eingabetaste zurücksetzen. Bei wenig Platz wechselt man zwischen Verlauf und Entwurf; nicht unterstützte Layouts verwenden den Dialog.
- **Editor ausblenden** und **Eingaben verwerfen** gelten nur für die geöffnete Seite. Sie speichern keine dauerhaften Entwürfe.
- Das Versandprotokoll zeigt SMTP-Versand und Verlauf getrennt. Bei erfolgreichem Versand und fehlendem Verlaufseintrag nicht erneut senden.

## 2.8.0: Versandrechte und Empfänger

Für den Versand ist ein Profil mit Ticketänderungsrecht in der zentralen Oberfläche erforderlich. Im Self-Service bleibt die native Antwort verfügbar. An, CC und BCC erlauben zusammen höchstens 50 Einträge. Auf kleinen Bildschirmen sind die Ticketaktionen gruppiert.

## 2.7.x: GLPI 12 und neue Tickets

GLPI 12 ist seit 2.7.0 die Hauptplattform. 2.7.1 behebt einen Ladefehler unter GLPI 11. Seit 2.7.2 enthält die Beschreibung bei **Neue E-Mail** einen Punkt, damit das Pflichtfeld ausgefüllt ist. Der Nachrichtentext steht im Verlauf.

## 2.6.2: gesendete Anhänge

Neue Uploads erfolgreicher Sendungen werden auswählbare Ticketdokumente. Bereits vorhandene Dokumente werden nicht dupliziert, ältere Uploads nicht nachgetragen. Die automatische Verknüpfung löst keine native Benachrichtigung aus. Scheitert sie, bleibt der Verweis auf den erstellten Folgeeintrag erhalten. SMTP wird nicht wiederholt.

## 2.6.1: Statuserhalt und Lebenszyklusprüfung

- Antworten und interne Notizen erhalten den Ticketstatus ohne ausdrücklich gewählten Wechsel. Das gilt auch für gelöste oder geschlossene Tickets, sofern GLPI Kommunikation erlaubt.
- Native Folgeeintragsrechte, Statuswechsel und Pflichtfelder für das Lösen werden vor SMTP oder Notizerstellung geprüft.
- Gelöst bleibt bei fehlenden Voraussetzungen sichtbar, aber deaktiviert. Ein Formular mit veraltetem Ticketstatus wird abgewiesen.
- Ein erst nach Zustellung fehlgeschlagener Statuswechsel wird gemeldet, ohne die E-Mail erneut zu senden.

## 2.6.0: erweiterter Notizdialog

Interne Notizen können Anhänge, Folgeeintragsquelle und ausdrückliche Statusaktionen verwenden, abhängig von den nativen Rechten. Der Dialog bietet Folgeeintrags-, Aufgaben- und Lösungsvorlagen. Vorlagentext einzufügen legt weder eine Aufgabe an noch löst es das Ticket. Native Benachrichtigungen für private Folgeeinträge bleiben vom Versand der verfassten E-Mail getrennt.

## 2.5.0: konfigurierbare Oberfläche

Administratoren können Texte, Symbole, Tooltips und Sichtbarkeit von Dialogschaltflächen und Feldern konfigurieren. Die native Antwort lässt sich zu Ticketmailer umleiten. Sichtbarkeitseinstellungen umgehen weder Serverberechtigungen noch Validierung.

## 2.4.0: bisheriger Dokumentationsstand

Die vorhandenen Screenshot-Beispiele stammen aus dieser Dialoggeneration. Aktuelle Berechtigungen, Statusprüfungen und Anhangsspeicherung können von den abgebildeten Schaltern abweichen. Bei Abweichungen ist der Text dieser Seiten maßgeblich.
