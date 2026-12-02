# 4. Regeln und Charakterfelder

[← Handbuchübersicht](../handbuch.md) · [← Kampagnen und Mitglieder](03-universen-kampagnen.md) · [Charaktere und Freigaben →](05-charaktere-freigaben.md)

## Auf dieser Seite

- [Bearbeitungsrechte je Feld](#bearbeitungsrechte-je-feld)
- [Optionale Erfahrung und Stufen](#optionale-erfahrung-und-stufen)
- [Zusätzliche Würfelmechaniken](#zusätzliche-würfelmechaniken)
- [Bestehende Regeln ändern](#bestehende-regeln-ändern)

Im **Regelwerk** werden Name, Beschreibung, erlaubte Würfel, Wurfsichtbarkeiten
und die Bearbeitungspolitik für Charaktere festgelegt.

Im Universum stehen Würfel, Würfelmechaniken und Wurfsichtbarkeiten unter
**Einstellungen → Würfel**. Die Würfelbühnenvorschau testet die aktuell
ausgewählten Würfel und Mechaniken, auch vor dem Speichern. Anzahl und
Erfolgsschwelle eines Würfelpools lassen sich dort einstellen. Der Test findet
im Browser statt, ist kein Spielwurf und wird nicht protokolliert. Ohne
JavaScript bleiben die Einstellungen nutzbar.
In Kampagnen werden diese Vorgaben weiterhin im Kampagnenregelwerk bearbeitet,
soweit das Universum Änderungen erlaubt.

![Regelwerks-Editor mit Bearbeitungsmodus, Würfeln und Sichtbarkeiten](../images/02-regelwerk.png)

*Ausschnitt aus der Verwaltung: In der Demo sind W6 und W20 sowie alle drei
Sichtbarkeiten erlaubt.*

Bis zu 30 Felder sind möglich:

| Feldtyp | Verwendung |
|---|---|
| Kurzer Text | Herkunft, Beruf oder andere frei benannte Angaben |
| Langer Text | Hintergrundgeschichte und ausführliche Notizen |
| Auswahl | Eine der ausdrücklich konfigurierten Optionen |
| Zahl | Ganzzahliger Wert mit Grenzen und Startwert |
| Attribut | Ganzzahliger Wert, auch zum Addieren bei Würfen |
| Ressource | Aktueller Wert und persönliches Maximum |

Bezeichnungen, Erläuterungen und Reihenfolge sind frei. Bei Zahlenfeldern
liegen Minimum, Maximum und Startwert zwischen −1000000 und 1000000.
Felder werden über Schaltflächen hinzugefügt, verschoben und entfernt.

Auswahlfelder erhalten unter **Auswahlmöglichkeiten (eine pro Zeile)** ihre
zulässigen Werte. Ein anderer Wert wird beim Speichern abgelehnt.
Unter **Optionale Attribut-Punkteverteilung** kann die Spielleitung Attribute
auswählen und eine Gesamtsumme festlegen. Diese Attribute müssen zusammen
genau die konfigurierte Punktzahl ergeben; es sind keine zusätzlichen Punkte
oberhalb ihrer Startwerte. Ohne aktivierte Punkteverteilung gilt kein Punktepool:
bei der eigenen Erstellung bleiben Zahlenwerte auf den Vorgaben der Leitung.
Name, Hintergrund und erlaubte Auswahlen können selbst eingegeben werden;
Lebenspunkte, Ressourcenmaxima, Erfahrung und Level nicht.

Für ein Levelsystem **Startpunkte und Punkte je Level** auswählen:

1. Die Attribute markieren, auf die Spieler Punkte verteilen dürfen.
2. **Startpunkte** und **Zusätzliche Punkte je Levelaufstieg** festlegen.
3. Stufenregeln ab Level 1 und dem Erfahrungsminimum verwenden.

Beispiel: 10 Startpunkte und 2 Punkte je Aufstieg erlauben auf Level 1
insgesamt 10, auf Level 2 insgesamt 12 und auf Level 3 insgesamt 14 Punkte.
Der Bogen zeigt die noch verfügbaren Punkte während der Eingabe an.
Die Leitung vergibt Erfahrung; das erreichte Level bestimmt das Budget.
Ein Aufstieg erzwingt keine sofortige Verteilung: offene Punkte bleiben
verfügbar. Feldgrenzen und gegebenenfalls die Attributfreigabe gelten weiter.
Manipulierte Formulare können weder zusätzliche Punkte noch eigene
Ressourcen-, Erfahrungs- oder Levelwerte erzeugen.

### Bearbeitungsrechte je Feld

Unter **Bearbeitungsrecht** wählt die Spielleitung je Feld **Spieler direkt**,
**Mit Freigabe** oder **Nur Spielleitung**. **Vorgabe des Regelwerks** erhält
die bisherige Kampagnenpolitik; diese gilt auch für den Charakternamen.
So kann der Hintergrund direkt bearbeitbar sein, während Erfahrung eine
Freigabe benötigt und Lebenspunkte ausschließlich die Leitung ändert.
Geschützte Werte werden auch bei manipulierten Formularen serverseitig gesperrt.

Direkte Änderungen werden im gültigen Stand und im bestehenden Antrag
nachgeführt. Andere beantragte Werte bleiben offen; eine Ablehnung nimmt
direkte Änderungen nicht zurück. Ein neuer Bogen mit Freigabefeldern benötigt
eine vollständige Erstfreigabe. Gemeinsame Basisbögen bleiben leitungsverwaltet.
Diese Rechte betreffen Charakterfelder, nicht die getrennt verwalteten Geldkonten.

### Optionale Erfahrung und Stufen

1. Zwei Zahlen-/Attributfelder für Erfahrung und Stufe anlegen und speichern.
2. Unter **Optionale Erfahrung und Stufen** die Berechnung aktivieren und
   diese beiden unterschiedlichen Felder auswählen.
3. Schwellen als **Erfahrung : Stufe** eingeben, eine Zeile je Schwelle,
   beispielsweise `0 : 1`, `100 : 2`, `300 : 3`.
4. Bei vorhandenen Bögen zuerst die Änderungsvorschau prüfen und ausdrücklich
   bestätigen. Gültiger Stand und Antrag werden getrennt angepasst.

Die erste Schwelle beginnt beim Minimum des Erfahrungsfeldes. Erfahrung und
Stufen müssen aufsteigend sein und innerhalb ihrer Feldgrenzen liegen.
Punkteverteilungsfelder sind ausgeschlossen. Die Stufe entspricht der höchsten
erreichten Schwelle des jeweiligen Erfahrungsstandes; sinkende Erfahrung kann
auch die Stufe senken. Beantragte Erfahrung verändert nur die beantragte Stufe.
Dies gilt für Stufenregeln ohne Level-Punktepool. Mit **Startpunkte und Punkte
je Level** vergibt ausschließlich die Leitung Erfahrung; andere Zahlenwerte
außerhalb des Attributpools sind ebenfalls leitungsverwaltet.
Das Stufenfeld ist nicht manuell editierbar. Klassen und Attributboni werden
nicht vergeben; Erfahrung und Stufe erhalten keine Ausrüstungsboni oder
Kampagnenauflagen. Beim Ausschalten bleiben vorhandene Werte erhalten.
Bei einem aktiven Level-Punktepool muss dieser vor dem Ausschalten ausdrücklich
auf eine feste Punkteverteilung oder **Nicht verwenden** umgestellt werden.
Leitungskonten erhalten im Spielerprofil dieselben eingeschränkten
Spieler-Eingaben; administrative Korrekturen erfolgen in der Spielverwaltung.

### Zusätzliche Würfelmechaniken

Unter **Erlaubte Würfelmechaniken** gibt die Leitung einzelne Varianten frei.
Ohne neue Konfiguration bleibt die bisherige Würfelsumme erhalten.

- **Würfelpool:** genau eine Gruppe, etwa `4W6`, und eine Erfolgsschwelle
  zwischen 1 und der Seitenzahl. Jeder Würfel ab dieser Schwelle zählt einmal;
  keine Modifikatoren oder Attributaddition.
- **Bestes/schlechtestes Ergebnis:** höchster/niedrigster Einzelwürfel einer
  Gruppe. Bei `2W20 + 2` wird nur einer der beiden Würfel verwendet, danach
  werden Modifikator und gegebenenfalls der gewählte Attributwert addiert.

Einzelwürfe, Mechanik und Poolschwelle bleiben im geschützten Wurfprotokoll
gespeichert. Spätere Regeländerungen ändern alte Ergebnisse nicht.
Diese Varianten gelten für die Würfelbühne; Abenteuerproben und Beutetabellen
behalten ihre bisherige Würfelsumme.

Die eigenständige Live-Demorunde **Regelprobe – Werkstatt von Nebelhafen**
wurde mit demomann über echte Browserformulare eingerichtet und geprüft:
100 Erfahrung ergaben zunächst Stufe 2; die bestätigte Schwellenmigration
änderte sie auf Stufe 3. Der Reparaturpool `4W6` mit Schwelle 4 ergab aus
3, 6, 4, 6 genau drei Erfolge. Höchster und niedrigster Würfel wurden ebenfalls
mit Modifikator und Handwerkswert geprüft. Bestehende Demorunden blieben unverändert.

### Bestehende Regeln ändern

- **Umbenennen** erhält die interne Feldkennung und vorhandene Werte.
- **Neue Startwerte** überschreiben keine bestehenden Charakterwerte.
- Änderungen an verwendeten Feldlisten, Typen, Pflichtstatus und Wertebereichen
  benötigen eine Vorschau für gültige Charakterstände und offene Anträge.
  Die Vorschau zeigt unverträgliche Werte und die vorgesehene Konfliktlösung.
  Passt diese nicht, zuerst den Entwurf ändern und eine neue Vorschau öffnen.
  Erst die ausdrückliche Bestätigung **Vorschau migrieren und Regelwerk speichern**
  übernimmt den angezeigten Stand.
- Neue Regeländerungen werden mit Vorher-/Nachher-Ständen protokolliert.
- Bei einem Konflikt die Seite neu laden und die Änderung erneut prüfen.

Strukturelle Änderungen werden niemals ohne Bestätigung übernommen.
In der Demo wurde „Dampf“ nach dem Spielen zu „Kesseldruck“ umbenannt:
Die Ressource blieb erhalten.
