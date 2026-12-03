# Technisches Merkblatt: Universumsphysik und Editor

Dieses Dokument beschreibt den **implementierten Stand**, nicht die
vollständige Vision einer frei kombinierbaren Universumsengine. Die
Bedienungsanleitung steht im [Handbuch](handbuch/25-universumsphysik.md).

## Einstiegspunkte

- [`includes/universe-physics-ui.php`](../includes/universe-physics-ui.php):
  Formular, Regelübersicht, Bausteinleiste, Speichern und Vorschau.
- [`assets/admin.js`](../assets/admin.js): Formularsteuerung,
  clientseitige Übersicht und Einfügen vorhandener Palettenbausteine.
- [`assets/physics-editor.js`](../assets/physics-editor.js): Texteditor,
  JSON-Prüfung, Synchronisierung, Drag-and-drop und Platzhalterreferenzen.
- [`includes/universe-physics-calculation.php`](../includes/universe-physics-calculation.php):
  Schema, Validierung, Rechenoperationen, Auslöser und Wirkungssimulation.
- [`includes/universe-physics-execution.php`](../includes/universe-physics-execution.php):
  Bestätigung, Transaktion, Belege und Ausgabe.
- [`includes/item-use.php`](../includes/item-use.php) und
  [`includes/adventure-reactions.php`](../includes/adventure-reactions.php):
  automatische Ausführung eingefrorener Gegenstands- bzw. NPC-Regelfassungen.

## Gespeichertes Modell

Die Regeln stehen im Universumsdokument `physics_formulas`, indiziert mit
UUIDs. `ps_pen_paper_universe_physics_prepare_formula()` verarbeitet
Formulardaten; `ps_pen_paper_universe_physics_valid_formula()` prüft das
gespeicherte Format. Die Prüfung erwartet **kanonische Schlüsselreihenfolgen**.
Änderungen daran müssen auch gespeicherte Fassungen, Import und Belege
berücksichtigen.
Für die Anzahl der Physikregeln gibt es keine feste Plugin-Grenze; verfügbare
Serverressourcen sowie die Upload- und Speichergrenzen für Sicherungen
gelten weiterhin.

Eine Formel enthält `name` und `terms`. Optional folgen, in dieser
Reihenfolge, `condition`, `effects`, `active`, `trigger` und danach die
Metadaten `trigger_definition`, `roll_visibility`, `description`,
`editor_comments`, `output`, `global`, `category`. Nicht alle Kombinationen
sind zulässig: Wirkungen benötigen eine Bedingung, automatische Auslöser
eine entsprechende aktive oder als Entwurf vorbereitete Wirkung. Der
Validator ist maßgeblich; ältere Formeln können optionale Felder auslassen.

Rechenschritte haben einen Operator, Typ und Wert; Slots und Rundung sind
abhängig vom Typ bzw. Operator. Wirkungen benennen Rolle und Figurenfeld und
addieren oder subtrahieren das Ergebnis oder einen festen Betrag; bei
Prozentwirkungen kommen Bezug und Rundung hinzu. Das optionale
`bounds: { min, max }` enthält ganze Zahlen oder `null`, aber nicht zweimal
`null`. Es begrenzt **das Ergebnis dieser einzelnen Figurenwirkung**. Die
Feld- und Ressourcengrenzen gelten anschließend weiterhin. Es ist keine
universumsweite Sperre und keine tagabhängige Grenze.
Beim Speichern wird eine Wirkungsuntergrenze oberhalb der Feldobergrenze
oder eine Wirkungsobergrenze unterhalb der Felduntergrenze als kritischer
Konflikt mit Korrekturhinweis abgewiesen. Das ist noch keine Konfliktprüfung
zwischen Regeln; bei Ressourcen kann zusätzlich das individuelle Maximum
einer Figur zur Laufzeit niedriger sein.

Die Kategorie ist ein optionaler Name an der Regel. Die Vorschlagsliste wird
aus gespeicherten Regeln abgeleitet; eine unbenutzte Kategorie existiert
deshalb nicht eigenständig. `global: true` ist derzeit nur im Entwurf
zulässig. Die Aktivierungssperre darf nicht entfernt werden, bevor globale
Ausführung und Konfliktprüfung tatsächlich angeschlossen sind.

## Editor und Datenfluss

Das Formular zeigt separate Bereiche für Auslöser, Berechnung, Bedingung,
Wirkungen und Freigabe. Die rechte Leiste bietet die tatsächlich
angeschlossenen Quellen, Rechenzeichen, Auslöservorgaben, Figurenwirkungen,
Regelparameter und Ausgabe an. Gespeicherte Regeln sind kategorisiert
sichtbar, aber deaktiviert: Es gibt **keine Live-Regelverknüpfungen**.
„Heilen“ und „Angriff“ sind derzeit Einfügehilfen für Additions- bzw.
Subtraktionswirkungen, keine eigenständigen Systemregeln.

Berechnungs- und Wirkungszeilen können jeweils innerhalb ihres Bereichs
verschoben werden. Die Textansicht ist eine JSON-Darstellung desselben
Formulars und verwendet Zeichenketten auch für Zahlen. Bei nicht
übernommenen Textänderungen sind Formular und Palette gesperrt. Beim
Verschieben oder Entfernen von Zeilen werden Ausgabetext-Platzhalter
umgestellt bzw. ungültig markiert. Der Text ist kein ausführbarer Code.
Die serverseitige Prüfung bleibt auch bei aktivem JavaScript verbindlich.
Für Berechnungs- und Wirkungszeilen gibt es keine feste Anzahlgrenze im
Plugin. Der JavaScript-Speicherweg überträgt sie als ein JSON-Formularfeld,
damit PHPs `max_input_vars` die Zeilen nicht abschneidet; ohne JavaScript
bleibt die Vollständigkeitsprüfung des normalen Formulars erhalten.
Servergrenzen für Anfragegröße und Speicher sowie das Würfellimit gelten
weiterhin. Die Textansicht prüft Regeltexte bis 131.072 Zeichen; größere
Regeln lassen sich nur über das Formular bearbeiten.

## Vorschau, Ausführung und Historie

`ps_pen_paper_create_universe_physics_preview()` prüft Berechtigung,
Universumsrevision und Kontext, löst Quellen auf und berechnet die Formel.
Zuerst laufen **alle Rechenschritte**, dann die eine Ergebnisbedingung,
danach die Figurenwirkungen nacheinander. Es gibt noch keine frei gemischte
Folge von Berechnung, Bedingungen und Wirkungen. Eine spätere Berechnung
kann daher keine vorherige Wirkung derselben Regel lesen.

Die Vorschau speichert unter anderem Regelfassung, Beteiligte, Zustände,
Regelwerk, Würfelergebnisse und gegebenenfalls Ausrüstung, NPCs und
gemeinsame Bögen. Vor der Bestätigung vergleicht
`ps_pen_paper_execute_universe_physics_preview()` die beteiligten Stände
erneut unter Locks, simuliert die Wirkungen erneut und schreibt Änderungen
und Ereignisse transaktional. Würfel werden bei der Bestätigung nicht neu
geworfen. Veraltete Vorschauen und Wiederholungen werden abgelehnt.

`physics_executed` enthält die ausgeführte Formelfassung, Rechenschritte und
Wirkungen. `ps_pen_paper_valid_physics_execution_event()` prüft den Beleg
einschließlich der Wirkungsergebnisse erneut. Feste Grenzen werden durch
`ps_pen_paper_physics_effect_after()` sowohl bei Simulation als auch bei
dieser Prüfung berücksichtigt. Historische Belege dürfen nicht nachträglich
an aktuelle Regelversionen angepasst werden.

Gegenstandsnutzung und NPC-Reaktionen speichern derzeit jeweils eine
eingefrorene Einzelregel-Zuordnung. Sie sind keine universumsweite
Mehrregel-Verarbeitung. Neue Live-Verweise benötigen neben Zyklus- und
Abhängigkeitsprüfung insbesondere eine atomare Mehrregel-Ausführung,
Revisionsprüfung, eingefrorene abhängige Regelfassungen in Belegen sowie
eine explizite Behandlung bestehender Item- und NPC-Snapshots.

## Erweiterungen sicher prüfen

Bei Änderungen an Schema oder Ausführung mindestens diese Übergänge prüfen:

1. Alte Formeln und historische Belege bleiben lesbar und unverändert gültig.
2. Formular, Texteditor, Servervalidierung und gespeichertes Modell stimmen
   einschließlich Fehlern und Schlüsselreihenfolge überein.
3. Vorschau, bestätigte Ausführung und automatische Ausführung verwenden
   dieselbe Semantik; Ausfälle hinterlassen keine Teiländerungen.
4. Rechte, Revisionen, Wiederholungen, gemeinsame Bögen, Würfel,
   Sichtbarkeit und Export/Import bleiben abgesichert.
5. Nicht implementierte Bausteine werden nicht als ausführbar dargestellt.

Gezielte JavaScript-Tests:

```sh
node tests/physics-editor.js
node tests/physics-tag-ui.js
node tests/physics-overview-ui.js
```

Die WP-CLI-Integrationstests
[`tests/universe-physics-calculation-integration.php`](../tests/universe-physics-calculation-integration.php)
und [`tests/universe-physics-integration.php`](../tests/universe-physics-integration.php)
werden mit `wp eval-file` gegen eine geeignete Entwicklungsinstallation
ausgeführt. Der zweite Test legt isolierte Testdaten an und räumt sie auf;
in gemeinsam genutzten Umgebungen nicht parallel mit anderen
datenverändernden Integrationstests ausführen.
