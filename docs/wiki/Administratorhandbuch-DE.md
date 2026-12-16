# Administratorhandbuch

[Start](https://github.com/rgruenewald/glpi-superpowers/wiki/Home) · [English](https://github.com/rgruenewald/glpi-superpowers/wiki/Administrator-Guide-EN) · [Installation](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE) · [Benutzerhandbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Benutzerhandbuch-DE)

## Module einrichten

Öffnen Sie **Konfiguration → Plugins → GLPI Superpowers** mit dem Recht, die Konfiguration zu ändern. Alle sechs Module sind nach einer Neuinstallation ausgeschaltet. Aktivieren Sie die benötigten Module und öffnen Sie die zugehörigen Optionen. Navigation und Ticket Workspace teilen sich die Agentenprofile und die gespeicherten Suchen. Die Empfängerprofile für Benachrichtigungen wählen Sie separat. Der Status zeigt die aktuelle Auswahl im Formular. „Unvollständig“ weist auf fehlende Optionen oder Profile hin. „Blockiert“ bedeutet, dass GLPI-E-Mail-Regeln den Versand der Agentenbenachrichtigungen verhindern. Speichern Sie alle Moduländerungen gemeinsam. Bei einem Eingabefehler bleiben die übrigen Angaben im Formular erhalten. Laden Sie offene Seiten neu.

**Navigation:** Wählen Sie als Ziel für das Logo die Ticketliste oder den GLPI-Standard. Ausgewählte zentrale Agentenprofile erhalten zusätzliche Verknüpfungen. Für diese Profile können Sie die Ticketliste einmal pro Sitzung als Startseite öffnen. Direktlinks mit Abfrageparametern bleiben erhalten.

**Erscheinungsbild:** Aktivieren Sie kompakte Tabellen, wenn Sie mehr Zeilen auf dem Bildschirm sehen möchten. Speichern Sie und laden Sie die Ansicht neu.

Anleitungen für die weiteren Module:

- [Ticket Workspace](https://github.com/rgruenewald/glpi-superpowers/wiki/Ticketworkspace-DE)
- [Knowledge Base](https://github.com/rgruenewald/glpi-superpowers/wiki/Knowledgebase-DE)
- [Agent Notifications](https://github.com/rgruenewald/glpi-superpowers/wiki/Agentnotifications-DE)

## Ticketmailer: Umfang und Berechtigungen

Ticketmailer ist ein E-Mail-Client im Ticketkontext, kein Postfach und keine Benachrichtigungs-Engine. Es gibt keinen IMAP-Leser, keine Entwurfsspeicherung und keine eigene SMTP-Konfiguration. Empfängervorschläge für sichtbare GLPI-Benutzer stehen ab zwei eingegebenen Zeichen bereit. Eingehende Antworten hängen weiterhin von GLPI-Mailkollektoren und der Routing-Konfiguration ab.

Für den Versand benötigt das aktive Profil in der zentralen GLPI-Oberfläche das Ticketrecht `UPDATE`. Antworten erfordern zusätzlich Einheitszugriff, Lese- und Änderungsrechte am Ticket sowie das Recht für Folgeeinträge. Für **Neue E-Mail** prüft GLPI die Erstellberechtigung und vor dem Versand den Lese- und Änderungszugriff auf das neue Ticket. Die Antwortrichtlinie ersetzt keine Rechte. Für die Konfiguration sind GLPI-Konfigurationsrechte erforderlich.

## Versandtransport und Absender

SMTP in den zentralen E-Mail-Einstellungen von GLPI konfigurieren und testen. Ticketmailer verwendet `GLPIMailer` direkt und stellt die verfasste Nachricht nicht in die Benachrichtigungswarteschlange. Pro Sendeanfrage erfolgt ein SMTP-Versuch. Das garantiert keine einmalige Zustellung über manuelle Wiederholungen oder Netzwerkfehler hinweg.

Bei Antworten ermittelt GLPI Absenderadresse und Anzeigenamen aus der Ticketentität. Bei einer neuen ausgehenden Konversation bestimmt die gewählte Absendereinheit Absender, Vorlage, Signatur, Einstellungen und die spätere Ticketentität. Nur zugängliche Entitäten sind wählbar. Ein ungültiger Absender oder eine nicht verfügbare Entität verhindert den Versand.

Ein Wechsel der Absendereinheit lädt entitätsspezifische Vorgaben neu. Eingegebener Betreff, Empfänger und Nachricht bleiben erhalten. Diese Felder danach erneut prüfen lassen.

## Globale und entitätsspezifische Einstellungen

Öffnen Sie die Plugin-Konfiguration über die GLPI-Pluginverwaltung. Speichern Sie Änderungen an **Antworten und Ticketverlauf**, Ticketaktionen und E-Mail-Editor mit **Global speichern**. Unter **Vorlage je Einheit** speichern Sie jede Zuordnung einzeln. Mit **Von übergeordneter Einheit erben** übernehmen Sie die Vorlage der übergeordneten Einheit.

**Speichern Sie jeden Bereich einzeln.** Mit JavaScript bleiben Änderungen in den anderen Bereichen auf der geöffneten Seite erhalten. Speichern Sie diese ebenfalls, bevor Sie die Seite verlassen. Ohne JavaScript bearbeiten und speichern Sie jeweils nur einen Bereich.

| Einstellung | Zweck |
| --- | --- |
| Benachrichtigungsvorlage | Liefert Betreff und bearbeitbare Signatur, ohne den Versand über die Benachrichtigungs-Engine zu aktivieren. |
| Signatur | Rich-Text-Signatur mit unterstützten Variablen. Eine nicht leere Signatur wird entlang der Entitätshierarchie gesucht. |
| Wartend vorauswählen | Belegt **Status danach** mit **Wartend** vor, sofern zulässig. |
| Neueste Timeline-Einträge zuerst | Steuert die Anzeigereihenfolge der Timeline. |
| Antwortrichtlinie je Profil | Bietet die E-Mail-Aktion an, hebt sie hervor oder fordert das Ersetzen der nativen Antwort an. |

Benutzer können, soweit angeboten, eigene Vorgaben für Vorlage, Signatur und Wartend speichern. Diese Vorgaben sind Einstellungen, **keine Entwürfe**. Entitätskonfiguration und Benutzervorgaben können erklären, warum zwei Benutzer unterschiedliche Anfangsinhalte sehen.

Ausgeblendete Felder ändern weder Rechte noch Serverprüfungen. Prüfen Sie nach einer Änderung, ob alle Pflichtangaben im Editor verfügbar oder gültig vorbelegt sind.

## Manuelle Ticketerstellung

Wählen Sie unter **Ticketerstellung** den **Standard der Entität** oder eine Ausnahme für ein Profil der zentralen Oberfläche. Speichern Sie jede Entität einzeln. Die Profilregel hat Vorrang. **GLPI-Standard** lässt die native Erstellung und **Neue E-Mail** getrennt. Das ist die Voreinstellung. Damit können Sie die native Erstellung auch für ein einzelnes Profil wiederherstellen. Die Antwortrichtlinie bleibt unabhängig.

Bei **Nur Ticketmailer** öffnen **Ticket erstellen** und das Plus in der Ticketliste den E-Mail-Editor. Der separate Menüpunkt **Neue E-Mail** entfällt. Die Bestätigung ist verpflichtend. Ticketmailer blockiert das Absenden des nativen Formulars, die Schnellerstellung im Kanban und die verknüpfte Erstellung. Bestehende Tickets, Self-Service, Mailkollektoren, APIs und automatische Erstellung bleiben unverändert.

Prüfen Sie vor der Aktivierung Absenderadresse, SMTP, Rechte zum Erstellen, Lesen und Ändern von Tickets sowie die wirksamen GLPI-Ticketvorlagen. Beginnen Sie mit einem Profil. Verlangt eine Vorlage nicht unterstützte Felder, stoppt die Erstellung, statt das native Formular zu öffnen.

## Antwortrichtlinie und native Antwort

Die Auswertung verwendet Ticketentität und aktives Profil. Vorrang hat die genaue Entitäts-/Profilrichtlinie, danach die entitätsweite Richtlinie und zuletzt die globale Vorgabe Verfügbar.

| Modus | Wirkung |
| --- | --- |
| Verfügbar | Bietet Ticketmailer neben der nativen GLPI-Antwort an. |
| Hervorgehoben | Stellt Ticketmailer als bevorzugte Antwortaktion dar. |
| Nativ ausblenden | Fordert das Ersetzen über einen unterstützten GLPI-Erweiterungspunkt an. Ohne verifizierten Erweiterungspunkt gilt als Rückfall Hervorgehoben. |

Ticketmailer ersetzt native Aktionen nur über die unterstützten GLPI-Erweiterungspunkte. Es ändert weder den GLPI-Kern noch blendet es die native Antwort per DOM oder CSS aus.

E-Mail und interne Notiz öffnen sich ohne zusätzlichen Schalter oder weiteres Plugin im selben Bereich des Tickets. Die Texte bleiben getrennt. Ticketmailer speichert sie nicht als Entwürfe. Eine E-Mail braucht einen Empfänger. Öffentliches Speichern ohne Versand ist in Ticketmailer nicht möglich. Aufgabe und Dokument öffnen native GLPI-Formulare. Für native Aktionen einschließlich Lösung gelten die GLPI-Rechte.

## Vorlagen, Signaturen und Quelle des Folgeeintrags

Antwort- und Lösungsvorlagen kopieren Text in die Zwischenablage. Die Auswahl ändert weder den Inhalt des E-Mail-Editors noch den Status.

Die Einstellungen zeigen unterstützte Ticket-, Bearbeiter- und Entitätsvariablen unter **Verfügbare Variablen**. Nicht verfügbare Werte werden leer dargestellt. HTML aus Vorlagen und Signaturen wird bereinigt. Vorlagen mit synthetischen Tickets in jeder relevanten Sprache und Entität prüfen.

Eine optionale Quelle des Folgeeintrags muss aktiv und für Folgeeinträge zugelassen sein. Erst **Status danach → Gelöst**, nicht die Auswahl eines Lösungstextes, führt die ausdrückliche Lösungsaktion aus, sofern GLPI sie erlaubt. Pflichtfelder und Lebenszyklusrechte werden vor dem Versand geprüft.

## Empfängervorgaben und Postfachwarnung

- To: Ticket-Anforderer. CC: Ticket-Beobachter. BCC: leer. Zugewiesene Bearbeiter werden nicht automatisch in CC aufgenommen.
- Der Server validiert und dedupliziert ohne Beachtung der Groß- und Kleinschreibung. Vorrang: To → CC → BCC.
- Eine Ticketantwort benötigt mindestens einen Empfänger in To, CC oder BCC. Eine neue ausgehende Konversation benötigt mindestens einen To-Empfänger. Für An, CC und BCC zusammen gilt ein Limit von 50 Einträgen.
- Entspricht ein Empfänger dem gültigen E-Mail-Login eines aktiven GLPI-Kollektors, ist vor dem Versand eine ausdrückliche Bestätigung über eine CSRF-geschützte Anfrage nötig.

Die Warnung arbeitet nach **Best Effort**. Aliasse, Weiterleitungen, nicht als E-Mail-Adresse geführte Logins, inaktive Kollektoren und bestimmte Postfachkonfigurationen werden nicht erkannt. Sie ist kein Schutz vor allen Mail-Schleifen. Eingehende Post separat konfigurieren und überwachen.

## Timeline, Status und Benachrichtigungen

Eine erfolgreiche E-Mail wird als regulärer GLPI-Folgeeintrag mit Empfängern, vollständigem Betreff, Nachricht und sicheren Anhangslinks dargestellt. Dieser entsteht mit `_disablenotif=1`: Die SMTP-E-Mail ist die Zustellung an die Empfänger; der Folgeeintrag darf keine zusätzliche native E-Mail auslösen.

Ohne gewählten Statuswechsel bleibt der aktuelle Ticketstatus bei Antworten und Notizen erhalten. Ob Wartend, Zugewiesen oder Gelöst verfügbar sind, hängt vom Modus und den GLPI-Rechten ab. Bei E-Mails legt Ticketmailer die native Lösung erst nach Versand und Eintrag im Verlauf an. Eine eigene Lösungsschaltfläche hat Ticketmailer nicht. Hat sich der Ticketstatus seit dem Öffnen geändert, wird das veraltete Formular vor dem Versand abgewiesen. Fehler nach der Zustellung lösen keine SMTP-Wiederholung aus.

Interne Notizen sind native private Folgeeinträge ohne E-Mail-Empfängerfelder und Versand-Audit. **Native Benachrichtigungen für private Folgeeinträge können weiterhin gelten**, beschränkt auf berechtigte interne Benutzer. Keine vollständige Benachrichtigungsstille zusichern.

## Anhänge und Speicherung

Uploads und ausgewählte Ticketdokumente unterliegen Ticket-/Dokumentrechten und dem GLPI-Uploadlimit. Downloadlinks im Folgeeintrag prüfen das Ticketleserecht und geben keine rohen Speicherpfade preis.

Seit 2.6.2 speichert Ticketmailer erfolgreich gesendete Uploads zusätzlich als GLPI-Ticketdokumente und verknüpft sie mit dem Folgeeintrag. Bereits vorhandene Dokumente werden nicht dupliziert. Automatische native Benachrichtigungen für diese Dokumentverknüpfungen werden unterdrückt. Ältere gesendete Uploads werden nicht durch eine Migration nachträglich zu Ticketdokumenten.

Scheitert die Dokumentverknüpfung nach dem Versand, wird ein Teilfehler gemeldet. Die vorhandene Verknüpfung zum Folgeeintrag bleibt bestehen, SMTP wird nicht wiederholt. Vor einer Korrektur Timeline und Ticketdokumente prüfen.

## Datenschutz, Aufbewahrung und Deinstallation

**Vollständige BCC-Adressen sind für jeden Ticketleser im Folgeeintrag und Auditdetail sichtbar.** Nur in den sichtbaren To-/CC-Headern der E-Mail wird BCC nicht aufgeführt. Dies vor dem Einsatz mit den Verantwortlichen für die Daten klären.

Das Plugin speichert Empfängerlisten, Betreff, bereinigtes HTML/Klartext, Anhangsmetadaten, Auditstatus, Konfiguration und Benutzervorgaben in der GLPI-Datenbank. Dateien liegen unter `GLPI_PLUGIN_DOC_DIR/superpowers/`. Der aktuelle Code kann zusätzlich GLPI-Dokumentdatensätze für gesendete Dateien anlegen. Datenbank und relevante GLPI-Dateien in Backups aufnehmen. Es gibt keine automatische Ablauf- oder Aufbewahrungsbereinigung.

Eine Deinstallation löscht die Plugin-Tabellen einschließlich Auditprotokoll. Deaktivieren erhält sie. Aufbewahrung und Export vor einer Deinstallation klären. Siehe [Installation und Entfernung](https://github.com/rgruenewald/glpi-superpowers/wiki/Installation-DE).

## Prüfung im Betrieb

Für Fehlerfälle die [Fehlerbehebung](https://github.com/rgruenewald/glpi-superpowers/wiki/Fehlerbehebung-DE), für versionsabhängiges Verhalten die [Versionshinweise](https://github.com/rgruenewald/glpi-superpowers/wiki/Versionshinweise-DE) verwenden. Fehlermeldungen mit Versionen, Audit-ID/-Status und bereinigten Reproduktionsschritten melden, niemals mit SMTP-Zugangsdaten oder echten Kundennachrichten.
