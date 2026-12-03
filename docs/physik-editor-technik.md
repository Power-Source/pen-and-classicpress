# Technisches Merkblatt: Universumsphysik V2

Dieses Dokument beschreibt den implementierten Stand der Universumsphysik.
Die Bedienungsanleitung steht im [Handbuch](handbuch/25-universumsphysik.md).

## Einstiegspunkte

- [`includes/universe-physics-v2-ui.php`](../includes/universe-physics-v2-ui.php):
  V2-Editor, REST-Routen und Vorschau.
- [`assets/program-editor.js`](../assets/program-editor.js):
  Bausteinpalette, Regelablauf, Live-Makroverweise und Editorinteraktionen.
- [`includes/universe-physics-program.php`](../includes/universe-physics-program.php):
  Programmschema, Interpreter, Quellenindex, Regelcontainer und Triggerauswahl.
- [`includes/universe-physics-triggers.php`](../includes/universe-physics-triggers.php):
  Ereignis-Tags, Auslöserdefinitionen, Speicherung und Ereignisabgleich.
- [`includes/universe-physics-execution.php`](../includes/universe-physics-execution.php):
  Vorschau, bestätigte Ausführung, Transaktionen und Ausführungsbelege.
- [`includes/item-use.php`](../includes/item-use.php) und
  [`includes/adventure-reactions.php`](../includes/adventure-reactions.php):
  V2-Ereignisdispatch für Gegenstandsgebrauch und NPC-Reaktionen.

## Gespeichertes Modell

Das Universumsdokument speichert Makros unter `physics_programs` und
Ereignisauslöser unter `physics_triggers`. Makros können über UUID live
verschachtelt werden; fehlende oder zyklische Verweise werden abgewiesen.
Geordnete Abläufe werden direkt als Makros gebaut und kombiniert.

## Symbolindex

Der Engine-Endpunkt liefert mit `GET /universes/{id}/physics-engine` einen
universumsbezogenen Symbolindex. Tags, Kategorien, Gruppen und dynamische
Laufzeitquellen erhalten persistent gespeicherte UUIDs in
`physics_symbols`; Anzeigenamen und Quellbeziehungen stehen getrennt davon im
API-Ergebnis. Physikregeln, Auslöser sowie eindeutig markierte
Katalogeinträge erscheinen ebenfalls als Symbole und verwenden ihre
vorhandenen UUIDs. Änderungen am Format werden über `symbol_index_version`
gekennzeichnet.

Wenn neue Tags oder Kategorien seit dem letzten Abgleich hinzugekommen sind,
oder neue Laufzeitquellen verfügbar werden, meldet der Index
`symbol_index_sync_required`. `POST` mit
`operation: "sync_index"` gleicht den Index revisionsgeprüft ab. Mit
`operation: "rename_symbol"` kann ein Symbol umbenannt werden, ohne seine UUID
zu ändern; der bisherige Quellname bleibt als Alias erhalten.
Eigene Tags aus dem Editor werden mit `operation: "create_symbol"` als
persistent gespeicherte Symbole angelegt.

Der Abgleich erfolgt beim Anlegen und Ändern des Universums sowie beim
Speichern von Universumsregelwerk, Charaktervorgaben, Ausrüstungsschema,
Währung, Gegenstands- und Bestiariumseinträgen. Er gehört zur gleichen
Transaktion wie die jeweilige Änderung; ein Fehler bricht diese ab. Der Editor
gleicht zusätzlich beim Öffnen ab, und über die API kann der Abgleich
ausdrücklich angestoßen werden. Ein neuer Registereintrag erhöht bei Änderungen
an externen Quelldokumenten auch die Universumsrevision.

Der Abgleich ergänzt neue Kennungen und lässt bestehende Kennungen bestehen.
Entfernte Quellen bleiben im Register, werden aber als inaktiv angezeigt; bei
Wiederherstellung mit demselben Quellschlüssel wird ihre UUID wiederverwendet.
Der Index liest die aktuellen Quelldaten bei jedem Abruf; er speichert keine
Kopie ihrer Werte. Direkte Datenbankänderungen und Wiederherstellungen außerhalb
dieser Speicherpfade benötigen den Abgleich beim Öffnen oder über die API.
Einige Quellschlüssel enthalten Eigenschaftsnamen. Wird ein solcher Name
geändert, entsteht bislang eine neue Quelle statt einer Umbenennung mit
UUID-Erhalt.

Neue Quellen-, Tag-, Kategorie- und Katalogwert-Referenzen im Editor werden als
Symbol-UUIDs in Makros gespeichert. Beim Öffnen wandelt der Editor bekannte
Legacy-Referenzen in UUIDs um; beim Speichern prüft der Server, ob jedes
referenzierte Symbol vorhanden und für diesen Baustein zulässig ist. Der
Interpreter löst Symbol-UUIDs für Operanden, Wirkungsziele und
Ereignisabfragen direkt auf. Das gilt für die lesende Spielervorschau, die
Figurenvorschau und verbindliche Spielereignisse. Ausführungsbelege der
Version 6 frieren die Symbole und Katalogdaten der ausgeführten lokalen und
passenden globalen Regeln sowie ihrer aufgerufenen Regeln ein. Beide Zweige
einer Bedingung werden dabei berücksichtigt. Fehlende Quellen in unbeteiligten
Regeln blockieren die Ausführung nicht; verwendete fehlende oder inaktive
Quellen werden weiterhin abgewiesen. Die Belegprüfung spielt den Ablauf mit
eingefrorenen Regeln, Auslösern, Ergebnissen und Würfeln unabhängig vom
aktuellen Index erneut ab. Ältere Belege der Versionen 2 bis 5 bleiben lesbar.
Nicht auflösbare freie Altquellen bleiben für Abwärtskompatibilität erhalten.
Die internen Zustands- und Ereignisstrukturen verwenden vorerst weiterhin ihre
bisherigen Schlüssel.

Die lesende Spielervorschau liest den Index intern, prüft aber weiterhin den
Zugang zur Kampagne und den eigenen aktiven Spielcharakter. Ohne
Universumsverwaltung sind symbolische Quellen auf verfügbare eigene
Figurendaten beschränkt; Inventarsymbole, Tags und Kategorien sind nur mit
bekanntem Wert oder aus dem eigenen Inventar nutzbar. Andere Symbole werden
nicht mit ihren privaten Katalogwerten ausgegeben. Normale Katalogzugriffe
behalten ihre Berechtigungsprüfung.

Die Auslöser prüfen Ereignistyp, Ereignis-Tags, Eintrags-Tags und – je nach
Definition – Kategorien, Gegenstandsarten, Eigenschaften oder NPC-Ergebnis.
Gegenstandsnutzung und NPC-Reaktionen übergeben V2-Ereignisse an den
Dispatcher. Ausführung und Belege sind mit der jeweiligen Aktion
transaktional verbunden.

## Ausführung und Grenzen

Der Editor unterstützt Werte und Quellen, benannte Laufzeitvariablen,
Rechenoperationen, Bedingungen, Effekte, Grenzen, Würfe, Makroaufrufe,
globale Regeln und Ereigniswerte. Katalogwerte für Gegenstände und
Bestiariumseinträge werden über eindeutige Eintrags-Tags aufgelöst.
Speichern, Vorschau, Vorbereitung und verbindliche Ausführung laufen über
`/universes/{id}/physics-engine`; die lesende Spielervorschau verwendet
`/campaigns/{id}/physics-engine`. Die früheren getrennten Vorschau-,
Container- und Admin-AJAX-Pfade sind entfernt.

Gegenstandsgebrauch verwendet weiterhin seine bisherige native
Nutzungsprüfung und native Effekte; das V2-Ereignis wird nach erfolgreicher
Nutzung ausgelöst. Die native Nutzungslogik ist damit noch nicht vollständig
durch Physikregeln ersetzt.

Nachrichtenschritte erzeugen weiterhin separate `physics_output`-Ereignisse.
Text als integriertes Feld des allgemeinen Regelresultats ist noch nicht
implementiert.

## Gezielte Prüfungen

```sh
node --check assets/admin.js
node --check assets/program-editor.js
node tests/program-library-ui.js
node tests/program-source-ui.js
php tests/physics-symbol-sync.php
php tests/physics-sync-write.php
php tests/physics-sync-catalogue.php
php tests/physics-program-runtime.php
php tests/physics-execution-preflight.php
php tests/physics-symbol-receipts.php
wp eval-file tests/universe-physics-calculation-integration.php
wp eval-file tests/universe-physics-integration.php
```

Die WP-CLI-Integrationstests benötigen eine Entwicklungsinstallation mit
`mysqli`. Die Tests verändern Daten und sollten nicht parallel auf derselben
Installation laufen.
