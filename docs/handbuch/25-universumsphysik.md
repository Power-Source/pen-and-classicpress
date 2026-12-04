# Universumsphysik

[← Handbuchübersicht](../handbuch.md) · [Regeln und Charakterfelder](04-regeln-charakterfelder.md)

In der **Universumsphysik** erstellst du Physikregeln für Ereignisse im
Universum. Regeln lassen sich aus Bausteinen zusammensetzen und andere
gespeicherte Regeln aufrufen. So kannst du gemeinsame Berechnungen wie
Nahkampfschaden definieren und sie in Regeln für Waffen, Gegenstände,
Bestiariumseinträge oder Situationen wiederverwenden.

## Physikregel erstellen

Eine Physikregel hat einen Namen, eine Beschreibung und einen Ablauf aus
Bausteinen. Die Bausteine werden von oben nach unten ausgewertet. Je nach
Regel kannst du Werte übernehmen, Variablen speichern, rechnen, Bedingungen
prüfen, würfeln, Werte begrenzen oder Figurenwerte verändern. Ein
Wenn-/Sonst-Baustein erlaubt unterschiedliche Abläufe für erfüllte und nicht
erfüllte Bedingungen.

Gespeicherte Regeln kannst du als Makro aufrufen. Makros werden beim Lauf
live aufgelöst und teilen ihre Laufzeitvariablen mit dem aufrufenden Ablauf.
Fehlende oder zyklische Aufrufe werden verhindert. Die Variablen gelten nur
während dieses Laufs.

## Einträge, Tags und Ereignisse

Gegenstands- und Bestiariumseinträge besitzen eindeutige Eintrags-Tags. Über
diese Kennungen kann eine Regel Werte, Eigenschaften und Tags des passenden
Eintrags auswählen. Kategorien und weitere Tags können zusätzlich als
Selektoren dienen. So kann eine Regel auf eine Eintragsgruppe oder auf einen
bestimmten Eintrag beschränkt werden.

Globale Regeln können bei passenden Spielereignissen automatisch mitlaufen.
Derzeit sind Gegenstandsgebrauch und NPC-Reaktionen angebunden. Ein Auslöser
kann Ereignis-Tags und Eintragsmerkmale prüfen; bei NPC-Reaktionen kann er
außerdem Ergebnis und Erfolg berücksichtigen. Passende Regeln werden im
Ereigniskontext der Aktion ausgeführt. Änderungen und V2-Belege gehören zur
gleichen Transaktion wie die Aktion.

Für eine Wechselwirkung wählst du bei einer globalen Regel den Auslöser
**Wertänderung** und einen Zahlenwert, ein Tag, eine Kategorie oder einen
Katalogeintrag. Bei Tags und Kategorien reagiert die Regel auf Änderungen
aller zugehörigen Gegenstands- und Bestiariumsvorlagen; Kategorien gelten
jeweils für ihren ausgewählten Katalogbereich. Der Ereignisbaustein kann den
vorherigen Wert, den neuen Wert oder das Ziel abfragen. Das Wirkungsziel
**Der gerade geänderte Wert** ist in einer solchen Wechselwirkung verfügbar
und bezieht sich auf den jeweils betroffenen Wert.
Die Regel reagiert nur auf tatsächliche Änderungen. Bedingungen und Wirkungen
können weitere Regeln auslösen, auch mehrfach.

Zuerst laufen die zum ursprünglichen Ereignis passenden globalen Regeln und
die lokale Regel. Ihre Änderungen werden danach in Ausführungsreihenfolge
abgearbeitet; passende Folgeregeln laufen nach ihrer Kennung sortiert und
teilen den aktuellen Zustand. Geschützte Werte bleiben dabei geschützt. Bei
mehr als 100 Folgeregelausführungen oder 100 Würfeln wird die gesamte Aktion
mit einer Fehlermeldung abgebrochen, statt einen Teilstand zu speichern.
Eine Änderung wird bei manuellen, zeitgesteuerten und angebundenen Ausführungen
überwacht. Bestehende Exemplare werden dabei noch nicht weitergeführt.

Mit **Gruppenwerte verändern** wirkt ein berechneter Zahlenwert auf alle
passenden Gegenstands- oder Bestiariumsvorlagen. Mehrere ausgewählte Tags und
Kategorien müssen gleichzeitig zutreffen. Gib den Namen einer numerischen
Eigenschaft oder eines Bestiariumswerts an. Fehlt bei einem passenden Eintrag
die Kennung oder der Zahlenwert, wird die ganze Ausführung abgebrochen. Die
Gruppe wird bei jeder Ausführung neu bestimmt. Der zuvor berechnete Wert gilt
für alle Treffer; ein Würfel davor wird nicht für jeden Eintrag erneut
geworfen. Bei einer prozentualen Wirkung wird der Anteil für jeden Treffer
aus dessen eigenem aktuellen Zielwert berechnet. Der Baustein läuft innerhalb
einer manuell gestarteten, zeitgesteuerten oder durch ein angebundenes
Spielereignis gestarteten Regel; er verändert keine Exemplare.

**Gegenstandsnutzung:** Du kannst für einen Gegenstand „Wirkung nur durch
Physikregeln“ wählen. Entferne dazu die nativen Werteänderungen und
temporären Wirkungsdauern. Bei erfolgreicher Nutzung muss mindestens eine
passende aktive Physikregel vorhanden sein, sonst wird die Aktion abgebrochen.
Freigabe, Probe, Ergebnisbereiche und Verbrauch werden weiterhin durch die
bisherige Nutzungslogik bestimmt; bei fehlgeschlagener Probe gilt die dort
eingestellte Verbrauchsregel. Bestehende Gegenstände bleiben unverändert, bis
du sie ausdrücklich umstellst. Die Nutzungslogik ist noch nicht vollständig
durch Physikregeln ersetzt.

## Würfe, Wirkungen und Nachrichten

Würfelbausteine verwenden die im Regelwerk erlaubten Würfelmechaniken.
Figurenwirkungen werden auf Feld- und Ressourcenlimits geprüft. Vorschauen
verändern keine Spielstände; verbindliche Spielereignisse prüfen Berechtigungen
und speichern ihre Ausführungsbelege.

Mit der Rechenart **Prozent des aktuellen Werts** kannst du einen Anteil
einer zuvor ausgewählten Quelle berechnen und anschließend als Wirkung
verwenden. Wähle beispielsweise den aktuellen Lebenswert oder dessen Maximum
als Quelle, berechne 100 Prozent und ziehe das Ergebnis vom gewünschten Ziel
ab. Alternativ kannst du bei **Wert verändern** oder **Gruppenwerte verändern**
einen Prozentsatz direkt zum aktuellen Zielwert addieren oder davon abziehen.
Die Rundung ist einstellbar.

### Universumszeit

In den Universumseinstellungen kannst du eigene Zeiteinheiten von klein nach
groß festlegen und zusätzliche, unabhängig wiederkehrende Zyklen definieren.
Jede kleinere Einheit hat eine feste Anzahl bis zur nächstgrößeren; die größte
Einheit läuft nicht um. Der Zeitwert ist auf ±1.000.000.000.000 kleinste
Einheiten begrenzt. Der Spielstand lässt sich manuell setzen oder in einem
einstellbaren Verhältnis zur Echtzeit fortschreiben. Unterschiedlich lange
Monate oder Schaltjahre werden derzeit nicht abgebildet. Die Zeitrechnung
benötigt 64-Bit-PHP.

Im Physikeditor stehen die aktuellen Werte der benannten Einheiten und Zyklen
als lesbare Quellen in der Bibliothek **Universumszeit** zur Verfügung.
So kann eine Regel bei einem bereits unterstützten Spielereignis beispielsweise
die Tagesphase prüfen. Zusätzlich gibt es fortlaufende Einheitenzahlen seit dem
Zeitursprung und die Nummer des aktuellen Zyklusumlaufs. Damit lassen sich auch
Einheiten und vollständige Zyklusumlaufgrenzen vergleichen; vor dem Zeitursprung
werden die Zahlen entsprechend negativ. Ein Zyklusversatz verschiebt auch den
Beginn seiner Umläufe. Die Zeit selbst ist noch kein Wirkungsziel. Beim
Umbenennen oder Entfernen einer Einheit oder eines Zyklus wird deren bisherige
Quelle inaktiv; betroffene Regeln müssen auf die neue Quelle umgestellt werden.
Zeitquellen stehen in der lesenden Spielervorschau noch nicht zur Verfügung.

Unter **Zeitgesteuerte Ausführung** kannst du für eine gespeicherte Regel
einen ersten Zeitpunkt und bis zu 1.000 Ausführungen festlegen. Der Zeitpunkt
und der Abstand verwenden die kleinste Zeiteinheit; für den Abstand lässt sich
auch die Länge eines eingerichteten Zyklus übernehmen. Optional wählst du
Universumsfiguren für die Rollen. Beim Anlegen werden bereits vergangene
Zeitpunkte nicht nachträglich ausgeführt. Beim Zurückstellen werden spätere
Termine wieder vorgemerkt. Ein manueller Zeitsprung führt erreichte Termine
aus; bei Echtzeitfortschritt prüft WordPress-Cron die Termine, dessen
Ausführung von Seitenaufrufen abhängt. Zeitquellen der Regel beziehen sich auf
den jeweiligen Termin, auch wenn mehrere Termine bei einem Zeitsprung erreicht
werden. Ein Fehler stoppt die betroffene Ausführung; die übrigen Termine
bleiben vorgemerkt.

Wiederholte Regeln verteilen ihre Wirkung nicht automatisch auf einen einmal
eingefrorenen Gesamtbetrag. Bezugswert und Rundung müssen in der Regel
festgelegt werden. Die automatische Anlage einer verzögerten Wirkung durch
einen anderen Auslöser ist noch nicht verfügbar.

In der Figurenvorschau kannst du auch numerische Eigenschaften von
Gegenstandsvorlagen und numerische Werte von Bestiariumsvorlagen verändern
und ihr Zusammenspiel mit Figurenwirkungen prüfen. Die Vorschau selbst speichert
nichts. Du kannst diese Vorlagenwirkungen anschließend manuell verbindlich
übernehmen. Passende globale Regeln können sie auch bei den angebundenen
Spielereignissen speichern, solange keine Weitergabe an bestehende Exemplare
ausgewählt ist.

Für jede Physikregel kannst du bereits festlegen, ob bestehende Exemplare
später unverändert bleiben, dieselbe Wirkung auf ihre eigenen Werte erhalten
oder den neuen Vorlagenwert übernehmen sollen. Diese Einstellung wird
gespeichert, aber die Weitergabe an Exemplare ist noch nicht implementiert.
Eine verbindliche Ausführung mit ausgewählter Weitergabe wird abgewiesen.

Ein Nachrichtenbaustein kann `{Ergebnis}` einsetzen und eine Sichtbarkeit
festlegen. Die Nachricht wird derzeit als separates `physics_output`-Ereignis
gespeichert. Text als integrierter Bestandteil des allgemeinen Regelresultats
ist noch nicht umgesetzt.

## Makros kombinieren

Makros können andere gespeicherte Makros aufrufen. So lassen sich kleine
Berechnungen und Abläufe wiederverwenden und schrittweise zu größeren
Physikregeln zusammensetzen.

Technische Details und Prüfhinweise stehen im
[Merkblatt zur Universumsphysik](../physik-editor-technik.md).
