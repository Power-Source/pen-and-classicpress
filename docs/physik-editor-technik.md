# Technisches Merkblatt: Universumsphysik V2

Dieses Dokument beschreibt den implementierten Stand der Universumsphysik.
Die Bedienungsanleitung steht im [Handbuch](handbuch/25-universumsphysik.md).

## Aufbau des Quellcodes

Die PHP-Module liegen nach Aufgaben getrennt unter `includes/`:

- `physics/`, `character/`, `npc/`, `adventure/`, `events/`: gemeinsame
  Physik, Figuren, Abenteuer und Ereignisse.
- `universe/`, `campaign/`, `rules/`, `game/`: Spielwelt, Kampagnen, Regeln
  und Spielablauf.
- `maps/`, `catalogue/`, `inventory/`, `economy/`, `handouts/`, `wiki/`:
  Spielinhalte und ihre Verwaltung.
- `interface/`, `design/`, `community/`, `exchange/`, `core/`: Oberfläche,
  Gestaltung, Kommunikation, Import/Export und gemeinsame Infrastruktur.

Der Plugin-Einstiegspunkt bindet die Fachmodule ausdrücklich ein. Das
Physikprogrammmodul lädt zusätzlich den Symbolindex, die Ereignisverarbeitung,
die Vorschauen und den Interpreter. Weitere Aufteilungen großer Dateien
sollten bestehende Belegformate und Speicher- beziehungsweise
Transaktionsgrenzen unverändert lassen.
Die Importvorbereitung lädt ihre Ereignisvalidierung aus
[`import-event-validation.php`](../includes/exchange/import-event-validation.php)
und die Referenzzuordnung aus
[`import-remap.php`](../includes/exchange/import-remap.php).
Das Kartenmodul bindet die geschützten Bildendpunkte aus
[`map-images.php`](../includes/maps/map-images.php) ein.

## Einstiegspunkte

- [`includes/physics/universe-physics-v2-ui.php`](../includes/physics/universe-physics-v2-ui.php):
  V2-Editor, REST-Routen und Vorschau.
- [`assets/program-editor.js`](../assets/program-editor.js):
  Bausteinpalette, Regelablauf, Live-Makroverweise und Editorinteraktionen.
- [`includes/physics/universe-physics-program.php`](../includes/physics/universe-physics-program.php):
  Programmschema, Regelcontainer und gemeinsame Quellen- und Wirkungshelfer.
- [`includes/physics/physics-interpreter.php`](../includes/physics/physics-interpreter.php):
  Auswertung der einzelnen Physikbausteine.
- [`includes/physics/physics-event-runtime.php`](../includes/physics/physics-event-runtime.php):
  Ereignis- und Regelauswahl, Wechselwirkungsketten und deren Wiederholung.
- [`includes/physics/physics-symbol-index.php`](../includes/physics/physics-symbol-index.php):
  Quellenbibliotheken, persistente Symbolkennungen und deren Synchronisierung.
- [`includes/physics/physics-character-preview.php`](../includes/physics/physics-character-preview.php)
  und [`includes/physics/physics-player-preview.php`](../includes/physics/physics-player-preview.php):
  Wiederholbare Figurenvorschau und berechtigte Spielervorschau.
- [`includes/physics/universe-physics-triggers.php`](../includes/physics/universe-physics-triggers.php):
  Ereignis-Tags, Auslöserdefinitionen, Speicherung und Ereignisabgleich.
- [`includes/physics/universe-physics-execution.php`](../includes/physics/universe-physics-execution.php):
  Vorschau, bestätigte Ausführung, Transaktionen und Ausführungsbelege.
- [`includes/physics/condition-effects.php`](../includes/physics/condition-effects.php):
  Planung und transaktionale Anwendung von Zustandswirkungen der Physik.
- [`includes/character/character-conditions.php`](../includes/character/character-conditions.php):
  Gemeinsame Zustandsverwaltung, Freigaben und Zusammenführung lokaler,
  universumsweiter und schwellenabhängiger Zustände.
- [`includes/npc/npcs.php`](../includes/npc/npcs.php) und
  [`includes/npc/npcs-ui.php`](../includes/npc/npcs-ui.php):
  NPC-Vorlagen und Kampagnenfiguren mit ihrer Verwaltung. Die Physik verwendet
  weiterhin dieselben Figuren und keine eigene NPC-Engine.
- [`includes/physics/physics-scopes.php`](../includes/physics/physics-scopes.php):
  Geltungsbereiche, kontextbezogene Editor-Endpunkte und Header-Generator.
  Beim Laden des Editors wird die unter den Bereichssperren gelesene NPC-Liste
  für Symbolabgleich, Index und Figurenauswahl innerhalb derselben Anfrage
  wiederverwendet; sie wird nicht anfrageübergreifend zwischengespeichert.
- [`includes/physics/target-selection.php`](../includes/physics/target-selection.php):
  Kandidatenprüfung, Physikbewertung und nachvollziehbare Zielauswahl.
- [`includes/physics/campaign-schedules.php`](../includes/physics/campaign-schedules.php):
  Kampagnen- und Rundentermine mit optionaler dynamischer Zielregel.
- [`includes/physics/physics-rulebook.php`](../includes/physics/physics-rulebook.php):
  Lesendes Spielleiter-Nachschlagewerk für die effektiv geltenden Regeln.
- [`includes/rules/game-rulebook.php`](../includes/rules/game-rulebook.php):
  Eigenständige schriftliche Regeln, Kategorien, Sichtbarkeit und optionale
  Physikverweise; keine automatische Aktivierung durch Verknüpfung.
- [`includes/physics/physics-context.php`](../includes/physics/physics-context.php):
  Gemeinsame Inventar- und Rasterkontexte mit rekonstruierbaren Momentaufnahmen.
- [`includes/inventory/item-use.php`](../includes/inventory/item-use.php) und
  [`includes/adventure/adventure-reactions.php`](../includes/adventure/adventure-reactions.php):
  V2-Ereignisdispatch für Gegenstandsgebrauch und NPC-Reaktionen.

## Gespeichertes Modell

### Dynamische Zielwahl bei lokalen Zeitplänen

Ein Zeitplan kann die UUID einer Zielregel und optional einen expliziten
Zielkreis speichern. Fehlt der Zielkreis, werden alle aktuell freigegebenen
Figuren und NPCs der Kampagne oder Runde außer der handelnden Figur geprüft.
Jede Bewertung nutzt die bestehende Physikvorschau und deren Quellen, Regeln
und Berechtigungen. Eine ganze Zahl ist die Priorität; `true` entspricht null,
`false` schließt aus. Bei Gleichstand entscheidet die niedrigere Kennung.
Fehlende Quellen, ungültige Ergebnisse, nicht mehr verfügbare ausdrücklich
gewählte Ziele oder Wirkungen beziehungsweise Nachrichten in der Zielregel
brechen den Termin sichtbar ab.

Vor der Übernahme werden alle beteiligten Figuren und ihre Verbindungen
gesperrt. Die Bewertungen werden mit den eingefrorenen Würfen und
Zeitmomentaufnahmen erneut durch die Engine ausgeführt. Eine Änderung des
Zielkreises oder einer Momentaufnahme verhindert die Ausführung. Auswahl,
Aktionswirkung, Beleg und Fortschritt des Zeitplans werden in derselben
Transaktion übernommen. Belege der Version 16 enthalten die reproduzierbaren
Bewertungen sämtlicher Kandidaten; ihre Figurenkennungen bleiben nach einem
Import historische Herkunftsangaben. Importierte Zeitpläne werden pausiert,
ihre ausdrücklich gewählten Zielkennungen werden auf neue Datensätze
abgebildet. Kartenobjekte sind noch kein dynamischer Kandidatentyp.

Das Universumsdokument speichert Makros unter `physics_programs` und
Ereignisauslöser unter `physics_triggers`. Makros können über UUID live
verschachtelt werden; fehlende oder zyklische Verweise werden abgewiesen.
Geordnete Abläufe werden direkt als Makros gebaut und kombiniert.

### Charakterzustände in Physikabläufen

Der `condition_effect`-Baustein verweist auf die UUID einer Zustandsvorlage
und bestimmt Rolle, Geltung und Operation. Die Vorlage wird im Symbolindex
und im Ausführungsbeleg festgehalten. Bei Vorschau und Ausführung wird die
für die Kampagne oder Runde gültige Vorlage verwendet.

Der Interpreter protokolliert die beabsichtigten Wirkungen zunächst nur im
Ablauf. `ps_pen_paper_physics_plan_condition_effects()` verarbeitet globale
Regeln, Hauptregel und Verkettungen in ihrer bestehenden Reihenfolge. Ein
virtueller Zustand je Zielbogen berücksichtigt bereits geplante Wirkungen,
ohne sie während der Vorschau zu speichern.

Bei der Übernahme prüft `ps_pen_paper_write_physics_conditions_locked()`
Ziel, Freigaben und Vorher-/Nachher-Zustände erneut. Die gemeinsame
Zustandsverwaltung schreibt die Änderungen unter den vorhandenen Sperren in
derselben Transaktion wie die anderen Physikwirkungen; Ereignisse erhalten
die Kennung der Physikausführung. Ein Fehler bricht die Aktion ab.

Der Operand `condition` referenziert `actor:<UUID>` oder `target:<UUID>`.
`physics_context_snapshot()` erfasst die aktiven lokalen, universumsweiten
und schwellenabhängigen Zustände als boolesche Fakten und friert sie für
Ausführung und Beleg ein. Eine fehlende Figur oder Vorlage ist ein Fehler.
Die Spielervorschau darf ausschließlich Zustände der eigenen Figur lesen.

Die Quellen bleiben während des gesamten Ablaufs unverändert: Erst nach der
Interpreterauswertung werden Zustandswirkungen geplant. Eine innerhalb
desselben Ablaufs gesetzte oder entfernte Folge ist daher erst bei einem
späteren Physiklauf als Quelle sichtbar. Eine veränderte Momentaufnahme
macht eine vorbereitete Übernahme ungültig.

Der `outcome`-Baustein prüft den aktuellen ganzzahligen Interpreterwert gegen
eine inklusive `min`/`max`-Spanne und führt danach `then` oder `else` aus.
Ergebnisse können dadurch als verschachtelte Bereiche modelliert werden,
ohne Würfe zu wiederholen. Beide Zweige durchlaufen dieselben Prüfungen für
Quellen, Symbole, Wirkungsziele, Berechtigungen und Wiedergabe wie
Bedingungszweige. Der Baustein bleibt im bestehenden V2-Schema optional und
erfordert keine Migration gespeicherter Physikregeln.

### Kampagnen- und Rundenkontext

`GET /campaigns/{id}/physics-editor?scope=round|campaign|universe` liefert
Editorprogramm, erlaubten Quellenindex, verfügbare Tischfiguren und
Regelbibliothek. Der entsprechende `POST` verarbeitet `save`, `preview`,
`prepare` und `execute`. Alle Pfade prüfen die zuständige Spielleitung,
Bereichsrechte, Revision und Scope-Epoch; die Übernahme benötigt zusätzlich
den einmal verwendbaren Vorschautoken.

Die Vorprüfung ermittelt nur Berechtigungen und Sperrbereiche. Der vollständige
Physikkontext wird unter den Bereichssperren erneut geprüft und aufgebaut.
Stimmen Spiel- und Bearbeitungsbereich überein, wird das bereits zusammengesetzte
Dokument innerhalb dieser Berechnung wiederverwendet; es gibt keinen
bereichsübergreifenden oder anfrageübergreifenden Kontext-Cache.

Kampagnen- und Rundenregeln stehen unter `_pspp_physics` als
`{revision, programs}`. Der effektive Laufzeitstand kombiniert Universum,
Quellkampagne und Runde. `programs` im Editorergebnis enthält die verfügbare
Bibliothek; `editablePrograms` nennt die im gewählten Bereich bearbeitbaren
UUIDs. Gespeichert werden ausschließlich dessen eigene Regeln. Fehlende
Abhängigkeiten, doppelte UUIDs und zyklische Aufrufe werden bei der
Komposition abgewiesen. Die isolierte Dokumentprüfung erlaubt Verweise auf
übergeordnete Bereiche, prüft aber lokale Zyklen.

Der Tisch-Endpunkt akzeptiert optional `action: {kind, tags}`. `kind` ist eine
stabile Aktionskennung; Tags grenzen passende globale `game_action`-Regeln ein.
Vorschau, Vorbereitung und Übernahme führen diese Ereignisse über denselben
Interpreter und Transaktionspfad wie manuelle Physikregeln aus. Der
Vorschautoken bindet den Aktionskontext; eine veränderte oder fehlende Aktion
macht die Übernahme ungültig.

Die Vorschau verwendet bei Rundenfiguren den aufgelösten Charakterzustand.
Bestätigte Wirkungen auf gemeinsam genutzte Ressourcen werden unter den
zugehörigen Figuren-, Basisbogen- und Bereichssperren auf den Basisbogen
geschrieben. Ein geänderter übergeordneter Regelstand invalidiert vorbereitete
Ausführungen. Gegenstandsgebrauch und NPC-Reaktionen verwenden denselben
zusammengesetzten Regelstand.

Der Rundexport liest Quellkampagne und Runde im selben SQL-Snapshot und
friert die Kampagnenregeln im exportierten lokalen Regeldokument ein.
Andere Daten der Quellkampagne werden dadurch nicht mitexportiert.
Universumsabhängigkeiten bleiben von der gewählten Exportvariante abhängig.

Schriftliche Regeln stehen unabhängig davon unter `_pspp_rulebook` als
`{revision, categories, entries}`. Kategorien und Regeln haben persistente
UUIDs; Kategorien verweisen über `parent` aufeinander. Einträge enthalten
`name`, `text`, `category`, `visibility` und optionale `physics`-UUIDs.
Speicherung erzeugt einen privaten `rulebook_saved`-Beleg. Die Anzeige erbt
Universum und Quellkampagne; Bearbeitung und Physikverweise bleiben auf
berechtigte Bereiche beziehungsweise eigene/übergeordnete Bausteine begrenzt.
Rundexporte frieren auch schriftliche Kampagnenregeln und Kategorien ein.

Der Tischquellenindex bietet keine universumsweiten Item-/NSC-Vorlagen an.
Inventarquellen werden anhand tatsächlicher aktiver Inventare gefiltert,
auch für Universumsverwalter. Gespeicherte Besitzbedingungen bleiben nach
Entfernung eines Items ausführbar und ergeben dann `false`.

Vorschau, bestätigte Ausführung und automatische Ereignisse verwenden
`physics_context_snapshot()` und `physics_context_facts()`. Unterstützt sind
Besitz nach Eintrags-UUID, Tag oder Kategorie, Slotbelegung, Name, Avatarstatus
und veröffentlichte Rasterdaten. Der Tisch-Endpunkt akzeptiert optional
`map_tokens: {actor: UUID|"", target: UUID|""}`; die Marker sind unabhängig
von ausgewählten Figuren und unterstützen auch NSCs und Objekte. Koordinaten
werden in Prozent × 100 gelesen. Die Luftlinie ist ein ganzzahlig nach oben
gerundeter Wert in Hundertstel Rasterzellen, ohne Gleitkomma-Grenzfehler.
Angelegte Instanzeigenschaften sind über
`actor|target:slot:<slot>:item:name|entry_tag|property:<name>|tag:<tag>|category:<name>`
lesbar. Die Quellen verwenden ausschließlich das im eingefrorenen
Inventar zugeordnete Exemplar, niemals einen gleichnamigen Katalogeintrag.
Zahlenkonvertierung entspricht den Katalogeigenschaften; fehlende Werte
erzeugen einen Fehler statt eines Nullwerts. Tag-/Kategorieprädikate sind
bei einem leeren Slot falsch.

Items und Bestiariumseinträge akzeptieren optionale eigene `slots` mit
`label, kind`; `*` ist nur bei diesen eigenen Slots ein beliebiger Typ.
Inventarsnapshots behalten ihre flache `items`-Liste und ergänzen optional
`placements: {ExemplarUUID: {container: ExemplarUUID, slot: Kennung}}`.
Alle Ebenen zählen gemeinsam zum bisherigen 100-Exemplar-Limit. Die Prüfung
verhindert Zyklen, doppelte Belegung, unpassende Typen und gleichzeitige
Zuordnung zu einem Charakter- und Behälterslot. Native Boni gelten weiterhin
nur für die direkte Charakterausrüstung.

Bestiariumseinträge speichern dieselbe Snapshotform unter `npc.inventory`.
Übernahmen kopieren konkrete Exemplare mit neuen UUIDs und schreiben alle
inneren Beziehungen um. Beim Import bleiben Exemplar-UUIDs bestehen;
Herkunftsbereiche und private Bildbezüge werden wie bei Charakterinventaren
umgeschrieben. Wiki-Stammdaten veröffentlichen keine Inventarinhalte.

`actor|target:inventory:instance:<UUID>:present|name|location|property:<Name>|slot:<Kennung>:occupied`
liest konkrete Charakterinventare einschließlich aller Verschachtelungsebenen.
Beim Inventarschreiben werden diese Quellen im zuständigen persistenten
Symbolregister ergänzt; der Tischfilter bietet nur dort vorhandene Exemplare an.
Belege enthalten den geprüften vollständigen Inventarstand.

Numerische `inventory:instance:<UUID>:property:<Name>`-Quellen sind außerdem
Ziele des bestehenden `effect`-Bausteins. Der Index liefert die tatsächlich
numerischen Schlüssel als `instance_effect_sources`; der Editor bietet
keine Text-, Slot- oder Rasterquelle als solches Ziel an. Nur vorhandene
Ganzzahleigenschaften zwischen −1.000.000 und 1.000.000 sind schreibbar.
Vorlagen, Herkunftsrevision und andere Exemplare bleiben unverändert.

Wirkungsziele werden auch ohne lesenden Operanden in `runtime_context.keys`
eingefroren und aus den Fakten in den veränderlichen Interpreterzustand
übernommen. Belege der Version 12 prüfen Anfangswerte und Zahlengrenzen gegen
diese Momentaufnahme und spielen anschließend dieselbe Regelfolge nach.
Weitere Zugriffe auf denselben Exemplar-Schlüssel lesen den aktuellen
Interpreterwert; andere Kontextquellen bleiben eingefrorene Fakten.

`physics_plan_inventory_effects()` prüft Inventarrevision, aktive Inhalte,
offene Ausrüstungsanträge sowie Handels- und Nutzungsreservierungen.
Nur der Dispatcher einer gerade autorisierten Gegenstandsnutzung darf die
Reservierung dieser eigenen Nutzung ausnehmen. Die Pläne verändern
ausschließlich `item.properties` des ausgewählten Exemplars und erhöhen die
Inventarrevision. Figuren-, Vorlagen-, Inventaränderungen und der Physikbeleg
werden in derselben vorhandenen Transaktion geschrieben.
`gear_saved` trägt die gemeinsame `physics_execution_id`; der bestehende
Dokumentschreiber leitet geteilte Inventare zum Basisbogen um. Der Nutzungs-
schreiber übernimmt zwischenzeitliche Physik-Inventaränderungen, ohne einen
bewussten Verbrauch rückgängig zu machen oder Nutzungsbelege zu verlieren.

### Konkrete NPC-Teilnehmer am Tisch

Die bestehenden ganzzahligen `actor`-/`target`-Teilnehmerkennungen dürfen in
Runden- und Kampagnenvorschauen auch private `pspp_npc`-Datensätze desselben
Kampagnenbereichs mit Status `figure` auswählen. Universumsvorlagen und fremde
Bereiche werden nicht als Ersatz verwendet. Charaktere behalten ihre bisherigen
Werte-, Ressourcen-, Freigabe- und Basisbogenwege.

`physics_npc_sources()` ergänzt persistente lokale Quellensymbole für
`actor|target:npc:value:<Name>`, `property:<Name>`, `kind`, optionale `level`/
`entry_tag` und Tag-/Kategoriebedingungen. Bereits vorhandene NPCs ergänzen
fehlende Symbole beim autorisierten Laden des Editors unter Bereichssperre
und Transaktion; erneutes Laden erzeugt keine weiteren Revisionen.
`participant_effect_sources` bietet nur numerische NPC-Ziele an.

`runtime_context.actors.<role>` kann zusätzlich `npc` enthalten. Diese
validierte NPC-Momentaufnahme enthält keine Beschreibung oder Geheimnotiz.
Ihr Inventar wird im vorhandenen `gear`-Format bereitgestellt und gegen
denselben eingefrorenen NPC-Stand geprüft. NPC-Rastermarker müssen ausdrücklich
ausgewählt werden; die Autorenschaft des Datensatzes ist kein Markerbesitz.
`physics_context_effect_targets()` und `physics_context_effect_state()` binden
native NPC- und Exemplarziele an dieselbe eingefrorene Startwertprüfung in v12.

`physics_plan_npc_effects()` vereint native Zahlenwirkungen und Änderungen des
konkreten NPC-Inventars in genau einem NPC-Dokumentplan. Die bestehenden
numerischen Schreiber berücksichtigen effektive Stufenwerte durch einen
Anker an der aktuellen Stufe. Der vorhandene Entitätenschreiber speichert
`npc_saved` mit `physics_execution_id` in derselben Transaktion wie
Charakterwirkungen und Ausführungsbeleg. Private Ausgaben an eine NPC-Rolle
verwenden `gm` statt die Autorenschaft des Datensatzes als Empfänger.

Die Teilnehmerwahl ist zunächst manuell; automatische Abenteuerreaktionen
verwenden weiterhin ihren eingefrorenen Reaktionskontext und erhalten keine
stillschweigende Live-NPC-Zuordnung. Schreibende Rasterwirkungen bleiben offen.

`_pspp_physics` akzeptiert optional `symbols` nach `revision, programs`.
Die persistenten lokalen Register verwenden den Namensraum `scope-<id>`,
werden mit den übergeordneten Registern komponiert und beim Rundenexport
mitgenommen. Der Namensraum ist eine persistierte Identität, keine
nachträglich aufzulösende Datenbankberechtigung. Quellenregistrierung und
Quelldokument werden in derselben bestehenden Transaktion geschrieben.
Universumsregeln dürfen keine lokalen Quellen referenzieren.

Optionale `wiki`-Quellstände an Items/NPCs enthalten URL, Titel,
Fingerprint, native Termidentitäten sowie getrennte Namen und Aliasse.
Nur ausdrückliche Übernahme eines aktuellen öffentlichen Artikels im
konfigurierten Universumsbaum erzeugt diesen Stand. Engine-Fakten,
Ereignisse und Katalogfilter verwenden die zusammengeführten Tags.
Termumbenennungen ergänzen die bestehenden Symbol-UUIDs um Aliasse;
Namenskollisionen werden abgelehnt. Native IDs sind ausschließlich
Vergleichsidentitäten innerhalb derselben verknüpften Artikel-URL,
keine importierbaren Rechte zum Lesen oder Überschreiben anderer Artikel.

Belegversion 12 ergänzt die bestehenden Sequenzbelege um `base_version`
(6–11) und `runtime_context`. Die Prüfung rekonstruiert zusätzliche Fakten
aus validierten Inventar-/Kartenmomentaufnahmen und gleicht die Quellenschlüssel
mit den relevanten Programmen ab; frei mitgelieferte Fakten werden nicht
akzeptiert. Alte Belege bleiben unverändert prüfbar. Die erneute Berechnung
unter den Ausführungssperren bindet den Vorschautoken auch an Inventar und
veröffentlichte Karte.

Für Spielaktionen mit ausgewähltem Gegenstand enthält Belegversion 13 zusätzlich
die Aktionskennung, Tags und das konkrete Inventarexemplar samt UUID. Die
Belegprüfung gleicht das Exemplar mit dem eingefrorenen Inventar und das daraus
erzeugte Ereignis mit dem gespeicherten Aktionsereignis ab. Auch wenn die Regel
keine Inventarquelle liest, wird diese Momentaufnahme für den Beleg erfasst.
Der generische numerische Zustand `actor:inventory:action_item:amount` ist
anfangs `1` für ein ausgewähltes Exemplar und sonst `0`. Eine Physikwirkung
von `1` auf `0` plant dessen Entfernung; Erzeugung und wiederholter Verbrauch
sind ausgeschlossen. Der Inventarplan prüft Reservierungen, Ausrüstung und
Behälterbeziehungen und wird mit den übrigen Wirkungen atomar gespeichert.
Nach dem Verbrauch ergeben Besitz- und Anwesenheitsquellen den simulierten
Inventarstand; nicht mehr vorhandene Exemplarwerte sind nicht lesbar. Der
Ereigniskontext bleibt dagegen eine Momentaufnahme der ausgelösten Aktion.
Neue Verbrauchsbelege binden die Exemplar-UUID zusätzlich an das Ereignis;
ältere Aktionsbelege ohne diese Ereigniskennung bleiben lesbar.

Belegversion 14 enthält zusätzlich einen Plan für numerische Eigenschaften des
ausgewählten Kartenobjekts. Laufzeitquellen des Objekts werden aus der
veröffentlichten Szene abgeleitet und erhalten stabile IDs aus ihren
Quellenschlüsseln. Die Ausführung prüft Szene, Revision, Veröffentlichung und
Objektstand erneut und schreibt die Wirkung als Szenenereignis atomar in
Entwurf und Veröffentlichung.

Wiki-Regelverknüpfungen und die optionale hierarchische Artikelanlage sind
implementiert. `_pspp_wiki.sync` enthält je Datenbereich `off`, `prepare`
oder `publish`; die Universumsleitung erteilt die universumsweite Freigabe.
Öffentliche Regeln stammen aus dem schriftlichen Handbuch, nicht aus privaten
Physikprogrammen. Charakteradapter exportieren ausschließlich aktive Namen.
Bestiarium und Gegenstände verwenden bestätigte Universumsvorlagen.

`write_document_event()` schreibt bei relevanten Quellen einen dauerhaften
`_pspp_wiki_sync_dirty`-Auftrag in derselben Transaktion. Der Worker läuft
erst nach dem Commit beziehungsweise über den vorhandenen Minutentakt und
verwendet sortierte Bereichssperren sowie eine eigene Wiki-Transaktion.
Auftragsbestätigung vergleicht den vollständigen Auftrag, damit eine neuere
Generation nicht gelöscht wird. Fehler bleiben sichtbar und wiederholbar.
Quellenrücknahmen berücksichtigen auch Statuswechsel und Löschungen.

Native Artikel tragen `_pspp_wiki_sync_universe` und `_pspp_wiki_managed`.
Die Zuordnung enthält Bereich und Quellkennung; Kategorie-UUIDs behalten
ihre Identität. Der Worker ersetzt ausschließlich das genau einmal vorhandene
Markierungspaar `pspp:stammdaten:start` / `pspp:stammdaten:end`, nachdem
der bisherige Abschnittshash geprüft wurde. Freigaben eines vorbereiteten
Standes prüfen zusätzlich dessen Quellhash. Native Benachrichtigungen der
unterstützten `pre_post_update`-/`post_updated`-Anbindungen werden während
der Transaktion ausgesetzt und erst nach erfolgreichem Commit zugestellt.
Backup-Importe aktivieren die externe Wiki-Anbindung nicht.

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
behalten ihre Berechtigungsprüfung. Einfache Wirkungen auf eigene numerische
Werte werden innerhalb der Vorschau simuliert und auf Wertgrenzen geprüft,
aber niemals gespeichert. Gruppenwirkungen, Regelaufrufe und Ereignisse
werden dort weiterhin abgewiesen.

Die Auslöser prüfen Ereignistyp, Ereignis-Tags, Eintrags-Tags und – je nach
Definition – Kategorien, Gegenstandsarten, Eigenschaften oder NPC-Ergebnis.
Gegenstandsnutzung und NPC-Reaktionen übergeben V2-Ereignisse an den
Dispatcher. Ausführung und Belege sind mit der jeweiligen Aktion
transaktional verbunden.

Der Rechenoperator `percent` berechnet den angegebenen ganzzahligen
Prozentsatz des aktuellen Werts mit der ausgewählten Rundung. Das Ergebnis
kann anschließend mit einem Wirkungsbaustein auf ein Zahlenziel angewendet
werden. Auch bei großen Zwischenprodukten gelten die regulären Ergebnisgrenzen.
Die Wirkungsoperatoren `percent_add` und `percent_subtract` berechnen den
gerundeten Anteil jeweils vom aktuellen Zielwert. Bei Gruppenwirkungen wird
dies für jedes Ziel einzeln berechnet; der Prozentwert bleibt derselbe.

Die optionale Universumszeit wird im Universumsdokument gespeichert. Ihre
benannten Einheiten verwenden feste Umrechnungsfaktoren, zusätzliche benannte
Zyklen eine Einheit, Länge und Verschiebung. Die Echtzeituhr speichert einen
Anker und ein ganzzahliges Verhältnis; ein Rest erhält die Teilfortschritte
beim Speichern. Ein Zeitplan im Universumsdokument enthält einen ersten Tick,
Abstand, Anzahl, nächsten Termin und optionale Universumsfiguren. Manuelle
Zeitsprünge und WordPress-Cron führen erreichte Termine aus; beim Zurückstellen
werden die nach dem neuen Tick liegenden Termine wieder vorgemerkt. Die
Ausführung und das Vorrücken des Zeitplans erfolgen in derselben Transaktion.
Zeitquellen im Beleg werden auf den Termin eingefroren. Beim Import werden
Figurenverweise umgeschrieben und bereits vergangene Termine nicht nachträglich
aktiviert. Das Anlegen zeitverteilter Wirkungen durch Spielereignisse und
Kalender mit wechselnden Periodenlängen sind noch nicht angebunden.

Kampagnen und Runden speichern eigene Zeitpläne im lokalen Physikdokument.
Diese verwenden dieselbe Ausführung mit konkreten NPC- oder Charakterrollen.
Der Fortschritt und sämtliche Wirkungen werden gemeinsam transaktional
geschrieben; ein Fehler lässt den Termin offen. Cron prüft die Berechtigungen
des einrichtenden Kontos erneut und meldet Fehler im Tischgenerator. In
pausierten Runden warten Termine; ein Zurückstellen der Uhr führt erledigte
Termine nicht erneut aus. Importierte Zeitpläne bleiben bis zum erneuten
Speichern pausiert und ihre Figuren- und Benutzerverweise werden zugeordnet.

Für Gegenstandsnutzungen kann ausdrücklich „Wirkung nur durch Physikregeln“
gewählt werden. Native Werteänderungen und temporäre native Wirkungen müssen
dazu entfernt werden; Freigabe, Probe, Ergebnisbereiche und Verbrauch bleiben
in der bisherigen Nutzungslogik. Eine erfolgreiche Nutzung benötigt ein
zugeordnetes Universum und mindestens eine passende aktive Physikregel, sonst
wird die Aktion abgebrochen. Bei fehlgeschlagener Probe gilt weiterhin die
konfigurierte Verbrauchsregel. Bestehende Gegenstände behalten ihren bisherigen
Modus; ihre Umstellung und die vollständige Ablösung der Nutzungslogik erfolgen
nicht automatisch.

## Ausführung und Grenzen

Kann ein gespeicherter Physikbeleg im Inventar wegen eines Zeit- oder
Speicherlimits nicht erneut geprüft werden, wird dies als vorübergehender
Prüffehler gemeldet und nicht als beschädigter Inventarstand ausgegeben.

Der Editor unterstützt Werte und Quellen, benannte Laufzeitvariablen,
Rechenoperationen, Bedingungen, Effekte, Grenzen, Würfe, Makroaufrufe,
globale Regeln und Ereigniswerte. Katalogwerte für Gegenstände und
Bestiariumseinträge werden über eindeutige Eintrags-Tags aufgelöst.
Numerische Werte von Katalogvorlagen können als Wirkungsziele in der
Figurenvorschau ausgewählt werden. Passende globale und lokale Regeln teilen
dabei denselben simulierten Zustand; nachfolgende Regeln lesen die bereits
veränderten Werte. Die Vorschau verändert weder die Vorlage noch vorhandene
Exemplare. Bei der manuellen verbindlichen Übernahme und angebundenen
Spielereignissen können die numerischen Vorlagenwirkungen ohne Weitergabe an
Exemplare transaktional gespeichert werden. Ein Beleg der Version 7 friert
den Ausgangswert und den Regelablauf für die nachträgliche Prüfung ein. Für
einen Bestiariumwert mit
Stufenentwicklung wird der wirksame Wert auf der aktuellen Stufe durch einen
Stufenschritt festgehalten; frühere Stufen bleiben unverändert und die
Entwicklung wirkt ab dieser Stufe weiter. Stufenänderungen selbst sind noch
nicht als Wirkungsziel verfügbar.

Globale Regeln mit dem Auslöser `value_changed` überwachen eine Quellen-UUID
oder ein Tag, eine bereichsgebundene Kategorie oder einen einzelnen
Katalogeintrag. Gruppenüberwachung erfasst Änderungen an den numerischen
Werten und Eigenschaften der jeweils passenden Vorlagen. Nach dem
ursprünglichen Regelablauf erzeugt jede tatsächliche
Wertänderung ein Ereignis mit Ziel, vorherigem und neuem Wert. Die Ereignisse
werden in Reihenfolge der Wirkungsschritte abgearbeitet; passende Regeln
laufen UUID-sortiert und können weitere Änderungen auslösen. Der gemeinsame
Zustand und geschützte Werte gelten über die gesamte Kette. Die Ausführung
bricht bei mehr als 100 Folgeregelausführungen, 10.000 Bausteinen oder 100
Würfeln ab. Belege der Version 8 enthalten die Folgeereignisse und
Regelläufe; ihre Würfe, Grenzen und der Endzustand werden beim Replay
überprüft. Belege älterer Versionen behalten ihre bisherige Semantik.
Belege der Version 10 frieren zusätzlich die für Gruppenwechselwirkungen
benötigten Mitgliedschaften und bei Kategorieüberwachung deren Katalogbereich
ein; ein optionaler Zeitsnapshot bleibt ebenfalls reproduzierbar. Das Ziel
`event:changed_target` löst sich im Wertänderungsereignis zum tatsächlich
geänderten Wert auf. Gruppenwechselwirkungen reagieren auf bestehende
Ereignisse, einschließlich geplanter Ausführungen; eine Weitergabe an
Exemplare ist noch nicht angebunden.

Der Baustein `group_effect` wählt Gegenstands- oder Bestiariumsvorlagen über
die Schnittmenge der angegebenen Tag- und Kategorie-UUIDs aus und verändert
den benannten numerischen Wert aller Treffer. Fehlende Eintragskennungen oder
Zahlenwerte brechen den Lauf ab. Die Auswahl wird für jede Ausführung neu
ermittelt; bei verbindlicher Übernahme wird eine geänderte Auswahl als
Konflikt erkannt. Belege der Version 11 frieren die Auswahl und ihre
Katalogquellen für Replay ein. Wirkungen erzeugen normale
Wertänderungsereignisse und werden zusammen mit anderen Wirkungen
transaktional gespeichert. Ein berechneter Wert gilt für alle ausgewählten
Vorlagen; individuelle Würfe pro Gruppenmitglied, automatische Zeitläufe und
die Weitergabe an Exemplare sind damit nicht umgesetzt.

Die Bibliothek „Universumszeit“ stellt konfigurierte Einheiten und Zyklen als
lesbare Quellen für die Figurenvorschau und angebundene Spielereignisse bereit,
nicht als Wirkungsziele oder Quellen der lesenden Spielervorschau. Zeitwerte
unterliegen wie andere numerische Physikwerte der Grenze von ±1.000.000; ein
verwendeter Wert außerhalb dieses Bereichs führt zu einem Fehler. Die Quellen
werden aus ihren Namen identifiziert: Eine Umbenennung oder Entfernung macht
bisherige Symbolverweise inaktiv und erfordert eine Anpassung der Regeln.
Neben den Positionen stehen die fortlaufenden Einheitenzahlen und die Nummern
der Zyklusumläufe zur Verfügung. Einheitenzahlen ergeben sich durch Abrunden
des Ticks auf die jeweilige Einheit. Die Umlaufnummer ist die abgerundete
Division aus Einheitenzahl zuzüglich Zyklusversatz und Zykluslänge. Die
Abrundung gilt auch vor dem Zeitursprung.

Zeitabhängige Ausführungen verwenden Belegversion 9 mit eingefrorener
Uhrkonfiguration, Abfragezeit und Quellenliste. Das Replay berechnet daraus die
Zeitwerte erneut; ältere Belegversionen bleiben unverändert gültig. Bei der
verbindlichen Übernahme einer Vorschau führen eine geänderte Uhrkonfiguration
oder ein inzwischen fortgeschrittener Tick zu einem Konflikt. Das Lesen der
Zeit implementiert weder automatische Termine noch über Zyklen verteilte
Wirkungen oder eine Änderung der Uhr durch Regeln.

Für jede Physikregel lässt sich die geplante Weitergabe an bestehende
Exemplare speichern: keine Weitergabe, dieselbe Wirkung auf die jeweiligen
eigenen Werte oder Übernahme des neuen Vorlagenwerts. Ältere Regeln ohne
Einstellung entsprechen „keine Weitergabe“. Die Einstellung hat noch keine
Auswirkung auf Exemplare; insbesondere werden sie bislang nicht verändert.
Eine verbindliche Ausführung wird abgewiesen, wenn eine ausgeführte
Vorlagenwirkung eine Weitergabe vorsieht. Aufgerufene Regeln behalten jeweils
ihre eigene Einstellung.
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
