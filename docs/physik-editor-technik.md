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
- [`includes/universe-physics-program.php`](../includes/universe-physics-program.php):
  V2-Interpreter, Makrospeicherung und Quellenindex.
- [`assets/program-editor.js`](../assets/program-editor.js): freie V2-Bausteinfolge,
  Drag-and-drop, Speicherung und Vorschau.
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

## V2-Makroeditor und Quellenindex

V2-Makros stehen unter `physics_programs` im Universumsdokument, mit UUID
und Versionsnummer im Programm. Das Speichern erfolgt transaktional mit
Universumsrevision und Berechtigungsprüfung. Import und normale
Universumsbearbeitung prüfen beziehungsweise erhalten diese Programme.
Im Editor wird ein solches Programm als Physikregel mit eigenem Ablauf
bearbeitet und kann über seine UUID als Baustein wiederverwendet werden.
Die Palette kann gespeicherte V2-Makros live referenzieren; fehlende oder
zyklische Verweise verhindern das Speichern. Der Editor benötigt JavaScript.
Der Quellenindex liefert bei eingerichteter Universumswährung deren Kennung,
Namen und Symbol für den Währungsreiter; beschädigte Währungsdaten werden als
Fehler gemeldet. Die eingefügten Werte sind Textbausteine, keine Schnittstelle
für Guthaben oder Buchungen.
Gespeicherte Regelcontainer stehen separat unter `physics_rule_containers`.
Sie enthalten eine geordnete Liste von Makrokennungen und einen erwarteten
Ergebnistyp. Die Vorschau führt die Makros im selben Interpreterlauf mit
gemeinsamen Variablen aus und lehnt fehlende oder typfremde Endergebnisse
ab. Die Makroverweise werden live aufgelöst; Import und Universumsbearbeitung
erhalten und validieren die Container. `POST /ps-pen-paper/v1/universes/{id}/rule-containers`
speichert sie oder simuliert einen gespeicherten Container mit vom Benutzer
eingegebenen Testwerten. Diese Simulation ist kein Spieltisch-Endpunkt und
wendet keine Wirkungen an; globale Ereignisregeln werden dabei noch nicht
ausgewertet.
Die Bibliothek filtert und paginiert die bereits geladenen V2-Makros im
Browser; sie ist keine serverseitig paginierte Datenbankabfrage. Such- und
Filteränderungen verändern weder das Makro noch einen vorbereiteten Beleg.
Die Vorschau kann wahlweise manuell eingegebene JSON-Testdaten oder die Werte
freigegebener Universumsfiguren verwenden; sie schreibt keine Spielstände.
Bei der Figurenvorschau werden Feld- und individuelle Ressourcenobergrenzen
für jede Wirkung geprüft. Dieselbe Figur kann noch nicht beide Rollen
einnehmen; Kampagnenbögen sind noch nicht angeschlossen. Katalogquellen
für Gegenstandseigenschaften und Tags sowie Bestiariumsstufe, Eigenschaften,
Werte und Tags werden
über stabile Eintrags-Tags aufgelöst. Die Figurenvorschau liest die
Vorlagen, nicht die tatsächlichen Inventar- oder NPC-Instanzen.
Quellenkennungen und Textwerte dürfen jeweils höchstens 200 UTF-8-Bytes
umfassen; längere Bestiariumswerte werden angezeigt, aber nicht als Quelle
angeboten.
Lokale IDs älterer Testquellen werden nicht als Identität geraten und müssen
neu ausgewählt werden.
Die AJAX-Vorschau bricht vor Erreichen der konfigurierten PHP-Zeit- oder
Speichergrenzen mit einer Meldung ab. Ist weder eine Zeit- noch eine
Speichergrenze konfiguriert, wird die Vorschau aus Sicherheitsgründen
abgelehnt.

Gespeicherte V2-Makros können nach verbindlicher Vorschau manuell auf
freigegebene Universumsfiguren angewendet werden. Vor der atomaren Übernahme
werden Berechtigungen, Revision, Epoche, Figuren, Regeln und gemeinsame
Bögen erneut geprüft. Würfe werden nicht neu erzeugt. Der V2-Protokollbeleg
enthält die verwendeten Regel- und Makrofassungen sowie den vollständigen
Ablauf und wird mit den gespeicherten Würfen deterministisch geprüft.
Bei Katalogquellen werden zusätzlich die verwendeten Vorlagenstände im
Beleg eingefroren und vor der Übernahme erneut geprüft. Eine
Bestätigung kann nicht zweimal übernommen werden. Kampagnenfiguren,
Gegenstands- und NPC-Aktionen sowie automatische Auslöser für V2 sind
weiterhin nicht angeschlossen.

`POST /ps-pen-paper/v1/campaigns/{id}/player-physics-preview` führt eine
lesende Vorschau für die eigene aktive Teilnahme aus. Der Server prüft
Rundenzugriff und Epoche, ermittelt den Charakter aus der Teilnahme und liest
ihn unter den bestehenden Charakter- und Bereichssperren einschließlich
gemeinsamer Basisbögen und aktiver Ausrüstung. Quellen sind `actor:<Feld-ID>`
für numerische Werte, `actor:name`, `actor:avatar:present`,
`actor:resource:<Feld-ID>:maximum`, `actor:slot:<Slot-ID>:occupied`,
`actor:inventory:entry:<Eintrags-UUID>` und `actor:inventory:tag:<Tag>`.
Der Endpunkt nimmt weder eine Charakter-ID noch Spielwerte entgegen und
verändert keine Daten. Wirkungen, Regelaufrufe und Ereignisse werden explizit
abgelehnt; gespeicherte Regeln und automatische Spielaktionen werden dort
noch nicht ausgeführt. Antworten sind privat und nicht cachebar.

Der Editor verwendet für diese Vorbereitung und Bestätigung
`POST /ps-pen-paper/v1/universes/{id}/program-execution`. Die Anfrage enthält
die Operation `prepare` oder `execute`, Makrokennung und gespeichertes Makro,
Universumsrevision und Epoche sowie die beiden Figurenkennungen. `execute`
benötigt zusätzlich den bei `prepare` ausgestellten Vorschau-Token. Die
optionale Ergebnisanforderung `result_type` (`any`, `number`, `text` oder
`boolean`) prüft den letzten Wert der lokalen Makrokette und wird an den
Vorschau-Token gebunden. Ohne Angabe gilt `any`. Diese Anforderung wird noch
nicht als Spielregel gespeichert oder bei Spielaktionen ausgewertet. Die
Schnittstelle ist auf Universumsleitungen beschränkt, prüft das Makro gegen
den gespeicherten Stand und verwendet die bestehenden Figuren- und
Belegprüfungen. Sie akzeptiert keine vom Client vorgegebenen Spielwerte.
Sie ist noch kein Spieltisch-Aktionsendpunkt und führt keine automatischen
Ereignisse oder kampagnenbezogenen Makros aus.

Der optionale Baustein `global` im Hauptablauf enthält `enabled`, eine
Auslöser-UUID und `priority` (`protect` oder `before`). Ein gesetzter
Auslöser muss im Universum vorhanden sein. Er wird für künftige
Ereignisvorschauen live aufgelöst. Der Baustein selbst ist bei einem
normalen Makroaufruf eine Metadatenmarkierung.

`ps_pen_paper_physics_program_event_preview()` simuliert ein übergebenes
Gegenstands-, NPC- oder manuelles Makroereignis: passende aktivierte globale Makros laufen
in aufsteigender UUID-Reihenfolge vor dem lokalen Makro auf gemeinsamem
Zustand. `protect` meldet spätere Änderungen an ihren Wirkungszielen als
kritischen Konflikt; `before` erlaubt sie. Die Ausgabe enthält Ereignis,
Ereignis-Tags, verwendete Auslöser und die einzelnen Programm- und
Makrofassungen mit Ablaufspuren. Das gemeinsame Würfellimit wird geprüft.
Im Editor ist diese Simulation mit einem optionalen JSON-Ereignis unter
„Beispielwerte“ verfügbar. Der Auslöser `program_execution` wird außerdem
bei manuellen Figurenvorschauen und der verbindlichen Übernahme ausgewertet.
Die gesamte Folge prüft Feldgrenzen und gemeinsame Bögen und wird atomar
übernommen. Belege der Version 3 enthalten die Regelfolge, Auslöser und den
eingefrorenen Programmkatalog. `ps_pen_paper_physics_program_event_replay()`
prüft die Folge mit den gespeicherten Würfen und erkennt ausgelassene oder
veränderte Schritte. Bestehende Belege bleiben gültig. Gegenstands- und
NPC-Aktionen sind noch nicht verbunden; diese benötigen einen berechtigten
Ereigniskontext, gemeinsame Konfliktprüfung und atomare Belege.

Der Baustein `event` liest aus dem übergebenen Ereigniskontext die
Ereignisart, Art oder Eintrags-Tag, die Zugehörigkeit zu einem Tag oder
einer Kategorie, eine Gegenstandseigenschaft oder das Ergebnis
beziehungsweise den Erfolg einer NPC-Reaktion. Ereignis-Basis-Tags und
Erfolgs-/Misserfolgs-Tags werden bei der Tagabfrage berücksichtigt.
Ganzzahlige Gegenstandseigenschaften werden als Zahlen bereitgestellt.
Fehlende oder ungültige Werte erzeugen einen Fehler am Baustein. Für
historische Belege wird derselbe eingefrorene Kontext erneut ausgewertet;
die Simulation allein autorisiert weder Quellen noch Spielaktionen.

`ps_pen_paper_physics_program_preview()` verarbeitet eine typisierte
Bausteinfolge mit Werten, Rechenoperationen, Bedingungen, Wirkungen,
Grenzen, Würfeln und Makroaufrufen auf einem übergebenen Zustand. Spätere
Bausteine lesen frühere Änderungen. Makroverweise werden vor dem Lauf
aufgelöst; fehlende oder zyklische Verweise werden abgewiesen. Das Ergebnis
enthält die Programmfassung, aufgelöste Makrofassungen, Eingabewerte,
Ausgangszustand, Würfel und Ablaufspur. Für die Prüfung eines bearbeiteten
gespeicherten Makros muss dessen UUID als `program_id` übergeben werden,
damit Zyklusprüfungen den Entwurf statt einer alten Fassung verwenden.

Die Quellenauswahl zeigt Namen aus dem berechtigten Quellenindex, speichert
aber weiterhin die technischen Schlüssel. Figurenwerte verwenden die Rollen
`actor` und `target`; konkrete Figuren werden erst für die Vorschau gewählt.
Gegenstands- und NPC-Schlüssel benötigen bisher ausdrücklich bereitgestellte
Beispielwerte. Unbekannte Schlüssel bleiben bearbeitbar, statt beim Öffnen
einer Regel verworfen zu werden. Die lesbare Vorschau verändert weder die
API-Antwort noch den gespeicherten Ablauf.

Der Baustein `variable` speichert den aktuellen Wert unter einem Namen.
Operanden vom Typ `variable` lesen ihn wieder. Der Speicher wird bei jeder
Programmausführung neu angelegt und von verschachtelten Makros desselben
Ablaufs geteilt; globale Regeln und das lokale Makro haben jeweils ihren
eigenen Speicher. Variable Werte werden nicht als Figurenwirkungen
geschrieben. Die Ablaufspur und das deterministische Replay umfassen auch
das Speichern und Lesen von Variablen.

Würfelbausteine mit `mechanic` und `threshold` verwenden die bestehende
Würfelmechanik für Pool, höchsten oder niedrigsten Würfel und prüfen die
Freigabe im Regelwerk. Ältere Bausteine ohne diese Schlüssel behalten ihre
Summen-Semantik. Die Ablaufspur bewahrt die Rohwürfel und ihre Summe;
`value` enthält das Ergebnis der gewählten Mechanik. Replay prüft beides
anhand der eingefrorenen Würfel und Regelwerksfassung.
Auch ältere Bausteine ohne explizite Mechanik benötigen für neue
Ausführungen die Freigabe der Würfelsumme. Bereits gespeicherte historische
Belege bleiben prüfbar, wenn diese Freigabe damals fehlte.

`ps_pen_paper_physics_source_index()` liest für die berechtigte
Universumsleitung das aktuelle Regelwerk, Feldkennungen, Stufen-/EP-Vorgaben,
Ereignis- und Galerie-Tags, Kategorien sowie freigegebene Gegenstands- und
Bestiariumsvorlagen einschließlich ihrer Werte. Einzelne Figurenwerte müssen
weiterhin im jeweiligen Spielkontext berechtigt aufgelöst werden.
Katalogeinträge ohne `entry_tag` haben noch keine portable Eintragskennung;
Eigenschafts- und Wertnamen besitzen derzeit keine eigenen stabilen IDs.
Die Abfrage liefert Fehler bei nicht verfügbarem Katalog statt einen
unvollständigen Index als vollständig auszugeben.

**Noch nicht angeschlossen:** Die eigenständige Ereignissimulation prüft
keine individuellen Feldgrenzen oder Rechte für Wirkungsziele und schreibt
keine Belege. Kontextabhängige Grenzen und globale Regeln bei automatischen
Aktionen fehlen weiterhin. Die alte Engine bleibt wegen bestehender
Gegenstands- und NPC-Verknüpfungen getrennt.

## Bisheriger Einzelregel-Editor und Datenfluss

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
node tests/program-source-ui.js
node tests/program-library-ui.js
```

Die WP-CLI-Integrationstests
[`tests/universe-physics-calculation-integration.php`](../tests/universe-physics-calculation-integration.php)
und [`tests/universe-physics-integration.php`](../tests/universe-physics-integration.php)
werden mit `wp eval-file` gegen eine geeignete Entwicklungsinstallation
ausgeführt. Der zweite Test legt isolierte Testdaten an und räumt sie auf;
in gemeinsam genutzten Umgebungen nicht parallel mit anderen
datenverändernden Integrationstests ausführen.
