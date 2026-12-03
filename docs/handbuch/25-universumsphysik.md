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
**Wertänderung** und den zu überwachenden Zahlenwert. Der Ereignisbaustein
kann den vorherigen Wert, den neuen Wert oder das Ziel abfragen. Die Regel
reagiert nur auf tatsächliche Änderungen. Bedingungen und Wirkungen können
weitere Regeln auslösen, auch mehrfach.

Zuerst laufen die zum ursprünglichen Ereignis passenden globalen Regeln und
die lokale Regel. Ihre Änderungen werden danach in Ausführungsreihenfolge
abgearbeitet; passende Folgeregeln laufen nach ihrer Kennung sortiert und
teilen den aktuellen Zustand. Geschützte Werte bleiben dabei geschützt. Bei
mehr als 100 Folgeregelausführungen oder 100 Würfeln wird die gesamte Aktion
mit einer Fehlermeldung abgebrochen, statt einen Teilstand zu speichern.
Der Auslöser überwacht bislang einen konkret ausgewählten Wert, nicht
automatisch alle Exemplare einer Gruppe.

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
ab. Die Rundung ist einstellbar. Zeitgesteuerte Wirkungen über mehrere Zyklen
sind damit noch nicht eingerichtet.

### Universumszeit

In den Universumseinstellungen kannst du eigene Zeiteinheiten von klein nach
groß festlegen und zusätzliche, unabhängig wiederkehrende Zyklen definieren.
Jede kleinere Einheit hat eine feste Anzahl bis zur nächstgrößeren; die größte
Einheit läuft nicht um. Der Zeitwert ist auf ±1.000.000.000.000 kleinste
Einheiten begrenzt. Der Spielstand lässt sich manuell setzen oder in einem
einstellbaren Verhältnis zur Echtzeit fortschreiben. Unterschiedlich lange
Monate oder Schaltjahre werden derzeit nicht abgebildet. Die Zeitrechnung
benötigt 64-Bit-PHP.

Die Zeitrechnung ist noch nicht mit Physikregeln verbunden: Termine und
verzögerte Wirkungen werden dadurch noch nicht ausgelöst.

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
