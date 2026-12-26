# 21. Solo- und Gruppenabenteuer

[← Handbuchübersicht](../handbuch.md) · [← Geschenke, Verkauf und Tausch](20-handel.md) · [Kampagne sichern →](22-sicherung.md)

## Auf dieser Seite

- [Abenteuer vorbereiten und freigeben](#abenteuer-vorbereiten-und-freigeben)
- [Mindestwerte für Entscheidungen](#mindestwerte-für-entscheidungen)
- [Hybride Entscheidungen mit Spielleiterfreigabe](#hybride-entscheidungen-mit-spielleiterfreigabe)
- [Gemeinsame und hybride Gruppenabenteuer](#gemeinsame-und-hybride-gruppenabenteuer)
- [Abenteuer ohne Dateiübernahme spielen](#abenteuer-ohne-dateiübernahme-spielen)
- [Kapitel, Zugang und Wiederholungsbelohnungen](#kapitel-zugang-und-wiederholungsbelohnungen)
- [Mehrere Wertebedingungen mit UND oder ODER](#mehrere-wertebedingungen-mit-und-oder-oder)
- [Ressourcenkosten pro Entscheidung](#ressourcenkosten-pro-entscheidung)
- [Belohnungen pro Entscheidung](#belohnungen-pro-entscheidung)
- [Solo spielen](#solo-spielen)
- [Abschluss, Gewinne und Verluste](#abschluss-gewinne-und-verluste)
- [Mit Freunden spielen](#mit-freunden-spielen)
- [NPC-/Gegnerreaktionen vorbereiten](#npc-gegnerreaktionen-vorbereiten)

Seit Version **0.21.0** kann die Spielleitung aus freigegebenen Szenen ein
kleines, individuell gespieltes Abenteuer vorbereiten. Jeder Charakter erhält
einen eigenen privaten Durchlauf. Dieser Ablauf ist eine Ergänzung zum
gemeinsam geleiteten Spieltisch, kein automatisches Regelwerk und keine
Änderung an der aktiven Gruppenszene.

### Abenteuer vorbereiten und freigeben

1. Öffne als Spielleitung **Abenteuer & Szenen** und bearbeite die gewünschten
   Szenen wie gewohnt. Soloabenteuer dürfen ausschließlich auf Szenen
   verweisen, die regulär freigegeben sind.
2. Unter **Soloabenteuer** einen Titel und eine freigegebene Startszene
   auswählen und den privaten Entwurf speichern.
3. Für jede Entscheidung einen sichtbaren Entscheidungstext und eine
   freigegebene Folgeszene festlegen. Alternativ kann die Entscheidung den
   Durchlauf beenden.
4. Optional eine Probe mit einem im Kampagnenregelwerk erlaubten
   Würfelausdruck, einem Zahlenattribut oder einem festen Zahlenwert und
   Zielwert konfigurieren. Erfolgs- und Misserfolgsfolgen müssen jeweils auf
   eine freigegebene Szene oder das Ende verweisen.
5. Den Entwurf prüfen und **Soloabenteuer freigeben**. Das Freigeben speichert
   einen eigenen Szenen- und Entscheidungsstand samt Regelrevision. Neue oder
   geänderte Entwürfe werden erst nach ausdrücklicher erneuter Freigabe für
   neu begonnene Durchläufe verwendet. Bereits freigegebene Würfelproben
   bleiben in laufenden Durchläufen zulässig, auch wenn die aktuellen
   erlaubten Würfel später geändert werden.

Die aktuelle Umsetzung ist absichtlich begrenzt: höchstens 30 Szenen und
100 Entscheidungen pro Abenteuer, ohne Zyklen. Proben werten nur die gespeicherten erlaubten
Würfelgruppen und Zahlenattribute aus. Der Abenteuereditor selbst enthält keine
freie Skriptsprache: Er verändert Ressourcen und Bestände über ausdrücklich
konfigurierte Kosten und Belohnungen. Zusätzlich können passende Ereignisse,
etwa NPC-Reaktionen oder die Nutzung von Gegenständen, separat konfigurierte
Physikregeln auslösen.

### Mindestwerte für Entscheidungen

Seit **0.22.0** kann eine Entscheidung zusätzlich eine Voraussetzung besitzen:

1. Unter **Entscheidung oder Probe ergänzen → Optionale Wertebedingungen**
   ein Zahlen- oder Attributfeld wählen. Seit 0.25.0 ersetzt dieser Bereich
   die einfache Mindestwerteingabe für neue Entscheidungen.
2. Den Vergleich **mindestens (≥)** und einen ganzzahligen **Vergleichswert**
   zwischen −1000000 und 1000000 wählen. **Keine Bedingung** mit Vergleichswert
   0 lässt eine Zeile ungenutzt; ohne ausgewählte Felder gibt es keine Bedingung.
   Für eine Entscheidung ohne Würfelprobe den Würfelausdruck und das
   Probe-Attribut leer lassen, den Erfolgszielwert auf 0 lassen und bei
   Misserfolg **Abenteuer beenden** wählen.
3. Entscheidung speichern und den Abenteuerentwurf ausdrücklich freigeben.
   Begonnene Durchläufe behalten ihre bisherigen Entscheidungen.

Die Voraussetzung ist unabhängig von der optionalen Würfelprobe. Beispiel:
**Tür aufbrechen** erfordert Stärke mindestens 5; erst dann darf die
Entscheidung gewählt und gegebenenfalls gewürfelt werden.
Der aktuelle freigegebene Charakterwert einschließlich wirksamer Ausrüstung
zählt, nicht ein offener Änderungsantrag. Die ältere einfache Mindestwertstruktur
gilt nur für Zahlen-/Attributfelder; die neuen Wertebedingungen unterstützen
zusätzlich Ressourcen. Die Prüfung selbst verbraucht nichts.

Bei einem zu niedrigen Wert bleiben Entscheidung, Voraussetzung und aktueller
Wert sichtbar, aber die Schaltfläche ist gesperrt. Nach einer Wertefreigabe
den Bogen neu laden. Auch ein zuvor geöffnetes, noch auswählbares Formular
wird serverseitig abgewiesen, wenn der Wert inzwischen zu niedrig ist.
Sind alle Entscheidungen gesperrt, bleibt der Durchlauf stehen; das Plugin
erfindet keine Ausweichentscheidung und senkt keine Mindestwerte.

Eine erfolgreiche Entscheidung speichert Feld, damaligen Wert und Mindestwert
gemeinsam mit dem Fortschritt und Pflichtereignis. Spätere Werteänderungen
schreiben diesen privaten Nachweis nicht um. Ältere Abenteuer, Durchläufe
und Ereignisse ohne Voraussetzungen bleiben lesbar und unverändert.

### Hybride Entscheidungen mit Spielleiterfreigabe

Unter **Entscheidung oder Probe ergänzen** kann die Spielleitung
**Diese Entscheidung benötigt ausdrücklich eine Spielleiterfreigabe**
aktivieren. Nach dem Speichern den Abenteuerentwurf wie gewohnt freigeben.

Der Besitzer wählt die Entscheidung zunächst als Anfrage. Sie erscheint unter
**Abenteuer & Szenen → Ausstehende Abenteuerentscheidungen** bei der Spielleitung,
die ausdrücklich freigibt oder ablehnt. Bis dahin bleiben Fortschritt,
Ressourcen und Belohnungen unverändert; auch die Probe wird noch nicht gewürfelt.
Nach Freigabe lädt der Besitzer seinen Bogen neu und führt die Entscheidung aus.
Voraussetzungen und aktuelle Berechtigungen werden dabei erneut geprüft.

Der Besitzer kann eine Anfrage oder ungenutzte Freigabe zurückziehen und erneut
anfragen. Das ermöglicht auch eine neue Prüfung nach entzogenen
Spielleiterrechten. Erfolgreiche Ausführung verbraucht die Freigabe genau einmal
und dokumentiert sie privat im Verlauf. Schlägt die Ausführung fehl, bleiben
Freigabe und Ressourcen erhalten. Import und Wiederherstellung übernehmen diese
Zustände samt ausdrücklicher Benutzerzuordnung; sie führen keine Entscheidung aus.
Gruppendurchläufe beachten dieselbe ausdrücklich konfigurierte Freigabepflicht.

### Gemeinsame und hybride Gruppenabenteuer

1. Bereite das Abenteuer wie oben unter **Abenteuer & Szenen → Soloabenteuer**
   vor und gib es frei. Diese Szenen- und Entscheidungsdefinition wird auch
   für Gruppen verwendet; ein bestehender Solodurchlauf wird nicht umgewandelt.
2. Öffne **Abenteuer → Gruppendurchlauf anlegen**, vergib einen Namen
   und wähle die Entscheidungsregel: ein Teilnehmer, Mehrheit der aktiven
   Teilnehmer, alle aktiven Teilnehmer oder ausdrückliche Spielleiterfreigabe.
3. Jeder Besitzer wählt eine eigene freigegebene Figur und betätigt
   **Teilnehmen / wieder einsteigen**. Pro Benutzer kann eine Figur zugleich
   aktiv teilnehmen; bis zu 100 Figuren einschließlich früherer Teilnehmer
   bleiben zugeordnet. Vor eigener Teilnahme sieht ein normales Kampagnenmitglied
   keine Gruppenszenen oder Historie.
4. Ein Teilnehmer schlägt eine Entscheidung mit seiner Figur vor. Der Vorschlag
   zählt als eigene Zustimmung; andere stimmen zu oder ziehen ihre Zustimmung
   zurück. Bei Mehrheit müssen mehr als die Hälfte der aktiven Teilnehmer
   zustimmen, bei Einstimmigkeit alle. Eine für die Entscheidung zusätzlich
   konfigurierte Spielleiterfreigabe bleibt in jedem Modus verpflichtend.
5. Sobald Zustimmung und gegebenenfalls Freigabe vorliegen, führt ausschließlich
   der vorgeschlagene Besitzer **Vereinbarte Gruppenentscheidung ausführen** aus.
   Erst jetzt prüft der Server alle Bedingungen und Berechtigungen erneut,
   würfelt, verbraucht persönliche Ressourcen und vergibt persönliche Belohnungen.
   Fehler lassen weder Teilfortschritt noch Teilverbrauch zurück.
6. Alle Teilnehmer sehen dieselbe Folgeszene und den gemeinsamen Verlauf. Die
   nächste Entscheidung darf eine andere Figur ausführen und voraussetzen,
   dass eine frühere Gruppenentscheidung tatsächlich ausgeführt wurde.

Der gemeinsame Fortschritt gehört diesem Durchlauf, nicht der allgemeinen
Kampagnenszene oder anderen Gruppen. Fremde Zahlen-, Text- und Ressourcenwerte
werden nicht an andere Teilnehmer ausgeliefert; die Spielleitung behält ihre
bestehenden Einsichtsrechte. Gruppenereignisse mit persönlichen Nachweisen
bleiben spielleiterprivat.

### Kartenobjekte und Inventarübernahme

Abenteuer übernehmen eine eigene Kopie der freigegebenen Szene und ihrer
Kartenobjekte. Am Spieltisch zeigt eine interaktive Szene die sichtbaren Figuren
und Markierungen an ihren gespeicherten Positionen. Wähle ein Objekt auf der
Karte, um seine Inhalte und Aktionen zu öffnen. Die Ansicht zeigt den
Szenenstand des Durchlaufs; Figuren lassen sich dort nicht bewegen. Sichtbare
Kartenobjekte und NPC-Figuren zeigen ihr bei der Abenteuerfreigabe gespeichertes
Katalogbild, sofern eines vorhanden ist. Es wird erst beim Anzeigen der Karte
geschützt nachgeladen. Ältere Abenteuer ohne gespeicherte NPC-Bilder erhalten
sie erst durch eine neue Freigabe; bestehende Durchläufe bleiben unverändert.
Ist ein sichtbarer Figurenmarker mit der teilnehmenden Spielfigur verknüpft,
zeigt er deren für die Runde freigegebenes Porträt. Ein vorbereiteter Marker
ohne Figurenbindung wird ebenfalls zugeordnet, wenn ihm genau ein aktives
Mitglied als Besitzer zugewiesen ist und dessen Marker auf der Szene eindeutig
ist. Solche Platzhalter bleiben beim Kopieren in eine Spielrunde erhalten;
konkret verknüpfte Spielerfiguren werden nicht aus der Vorlage übernommen. Die
Zuordnung verändert weder den gespeicherten Abenteuerstand noch die Position.
Ohne passenden Platzhalter wird kein Marker automatisch platziert. Nach Widerruf
kann das Porträt nicht erneut geladen werden und verschwindet bei der nächsten
Tischaktualisierung. Physiknachrichten und Spielverlauf stehen unter dem
Abenteuerbereich. Außerhalb des
Spieltischs und bei nicht interaktiven Szenen stehen die Aktionen weiterhin
unter **Objekte in dieser Szene**.

Der Besitzer eines Solodurchlaufs kann einen Inhalt mit **Ins
Charakterinventar übernehmen** verschieben. In einem Gruppenabenteuer kann das
jedes aktive Mitglied mit der eigenen Figur tun, solange kein
Entscheidungsvorschlag offen ist.

Die Übernahme verschiebt das konkrete Exemplar einschließlich verschachtelter
Inhalte; sie erzeugt keine zusätzliche Beutekopie. Das Objekt und sein
Inventar werden im jeweiligen Durchlauf aktualisiert und der Gegenstand im
Inventar der handelnden Figur gespeichert. Im Gruppenabenteuer sehen alle
Teilnehmenden denselben veränderten Objektstand, aber nur die betreffende
Figur erhält den Inhalt. Inventargrenzen, aktuelle Mitgliedschaft,
Figurenrechte und Versionskonflikte werden erneut geprüft. Bei einem Fehler
bleiben Karte und Inventar unverändert.

Sichtbare Kartenobjekte können außerdem mit **Objekt verwenden** interaktiv
ausgelöst werden. Das Abenteuer sendet dabei die Eigenschaften, Tags und
Kategorien des Objektwurzelexemplars als `item_use`-Ereignis an dieselbe
Universumsphysik-Engine wie andere Spielaktionen. Passende Physikregeln können
Werte der handelnden Figur und numerische Eigenschaften des Abenteuerobjekts
verändern. Änderungen am Objekt gelten nur für diesen Solo- oder
Gruppendurchlauf; die aktive Kampagnenszene bleibt davon unberührt. Für die
Aktion muss eine passende Physikregel aktiv sein. Die Übernahme eines Inhalts
bleibt davon getrennt und kopiert nicht automatisch den Objektzustand.

**Teilnahme beenden**, **Gruppendurchlauf pausieren**, Wiedereinstieg und Änderungen
der Entscheidungsregel erhalten Szene und Historie, verwerfen aber offene
Vorschläge, Stimmen und Freigaben. Die Spielleitung kann auch ungültig gewordene
Teilnahmen beenden. Pausierte Durchläufe erlauben Wiedereinstieg, aber keine
Entscheidungen. Nach **Gruppendurchlauf fortsetzen** kann die Gruppe weitergehen.
Auch das Verlassen aller Teilnehmer löscht den bisherigen Fortschritt nicht.

Import und Wiederherstellung übernehmen laufende Gruppen, Teilnehmer,
historische Wählerschaft, Stimmen und Freigaben mit ausdrücklichen Benutzer-
und Objektzuordnungen. Sie würfeln nicht und zahlen keine Belohnung erneut aus.
Benutzerzusammenlegungen mit Doppelstimmen oder kollidierenden aktiven
Teilnahmen werden abgewiesen. Nach der Übernahme zählen die aktuellen Rechte
der örtlichen Spielleitung und tatsächlichen Besitzer.

Kosten und Belohnungen betreffen ausschließlich die jeweils ausführende Figur.
Gegenstandsbedingungen, frei gesetzte Abenteuerzustände und Begegnungsphasen
ergänzen die vorbereiteten Entscheidungen.

### Abenteuer ohne Dateiübernahme spielen

Spielleitung/Admin stellt Universen, Kampagnen und Abenteuer auf der Website
bereit und legt Regeln, Spielmodus, Teilnahme und Freigaben fest.
Spieler öffnen ihre Kampagne und nutzen die dort freigegebenen Abenteuer mit
ihrem Charakter. Eine separate Paketbibliothek und Abenteuerdatei-Importe oder
-Downloads gehören nicht zum Spielablauf.

### Kapitel, Zugang und Wiederholungsbelohnungen

Unter **Abenteuer & Szenen → Abenteuer und Szenarien vorbereiten** legt die
Spielleitung die Szenarioeinstellungen fest und gibt den gespeicherten Entwurf
anschließend ausdrücklich frei.

- **Lose Szenarien:** Kapitel und Vorgänger leer lassen. Die Anzeigeordnung
  sortiert nur die Liste und erzwingt keinen Spielablauf.
- **Kapitelgeschichte:** Optional ein Kapitel der Spielleitermappe zuordnen.
  Für Kapitel 2 beispielsweise Kapitel 1 als Voraussetzung mit **gewonnen**
  auswählen. **Abgeschlossen** akzeptiert auch ein verlorenes oder neutrales
  Ende. Nur der ausgewählte Kapiteltitel wird für Spieler sichtbar, nicht
  der private Kapiteltext.
- **Mindestwert:** Ein eigenes Zahlen- oder Attributfeld, etwa Stufe oder Rang,
  und dessen Mindestwert wählen. Es gibt kein fest eingebautes Levelsystem.
- **Spielweise:** Einzelspiel, Gruppenspiel oder beides zulassen. Die vorhandene
  Spielleiterfreigabe bleibt für hybride Entscheidungen verfügbar.
- **Wiederholung:** Erlauben oder sperren. Belohnungen nur im ersten Durchlauf,
  in jedem Durchlauf gleich oder ab Wiederholung anders vergeben. Für den
  letzten Fall pro Entscheidung eine alternative Belohnung einrichten;
  ohne Alternative gibt es dort ab dem zweiten Durchlauf keine Belohnung.

Bei einer Entscheidung bestimmt die Spielleitung das Ergebnis für Erfolg
und Misserfolg getrennt: gewonnen, verloren oder neutral. Es zählt erst, wenn
der Durchlauf endet; ein bestandener Würfelwurf allein ist kein Szenariosieg.
Spieler sehen Voraussetzungen und die tatsächlich vorgesehene Belohnung vor
dem Versuch. Am Spieltisch führt **Abenteuer** zum eigenen Charakterdurchlauf
oder zu den gemeinsamen Durchläufen.

**Wichtig:** Der erste gestartete beziehungsweise erstmals beigetretene
Durchlauf zählt je Spielerkonto und Szenario, nicht je Figur. Auch ein verlorener
erster Durchlauf verbraucht die Erstbelohnungsberechtigung. Ein anderer Charakter,
ein Wechsel zwischen Einzel- und Gruppenspiel oder erneutes Veröffentlichen
setzt den Zähler nicht zurück. Ein Wiedereinstieg in dieselbe Gruppe zählt nicht
nochmals. Die Belohnungsrichtlinie gilt für alle Entscheidungen des jeweiligen
Durchlaufs; sie ersetzt nicht die bestehende Vergaberegel pro Entscheidung.
Gemeinsame Belohnungen erhält weiterhin nur die ausführende Figur.

Neue über den Editor angelegte Szenarien beginnen ohne Wiederholung und mit
Erstbelohnung. Bestehende Abenteuer behalten ihr bisheriges Verhalten, bis die
Spielleitung Szenarioeinstellungen ausdrücklich speichert und veröffentlicht.
Neue Fassungen verändern weder laufende Durchläufe noch frühere Vergaben.

#### Voraussetzungen zwischen Kampagnen

Unter **Spielarten anbieten → Kampagnenübergreifende Voraussetzungen** kann die
Leitung abgeschlossene oder gewonnene Abenteuer anderer selbst verwalteter
Kampagnen desselben Universums auswählen. Alle ausgewählten Voraussetzungen
müssen erfüllt sein. Ohne Auswahl bleibt der Zugang unverändert; eine feste
Reihenfolge wird nicht vorgegeben.

Für Solo und automatische Gruppen zählt der Abschluss je Spielerkonto, auch
mit einer anderen eigenen Figur. Bei Gruppen zählt der Abschluss nur für
Personen, die bei der abschließenden Entscheidung teilgenommen haben. Vor
einem Gruppenstart und beim neuen Beitritt wird jede Person einzeln geprüft.
Geleitete Runden sind von dieser Einstellung nicht betroffen.

Änderungen gelten für neue Starts und neue Beitritte; bereits laufende
Durchläufe werden nicht abgebrochen. Gelöschte oder nicht mehr zugeordnete
Vorgänger sperren den automatischen Zugang, bis die Leitung die Einstellung
aktualisiert. Beim Import werden nicht auflösbare Verweise ebenfalls gesperrt
und müssen neu zugeordnet oder ausdrücklich entfernt werden.

### Mehrere Wertebedingungen mit UND oder ODER

Seit **0.25.0** kann jede Entscheidung bis zu 20 Wertebedingungen erhalten.
Die Spielleitung entscheidet unter **Bedingungen verknüpfen**, ob **alle**
erfüllt sein müssen (UND) oder **mindestens eine** genügt (ODER).
Mit **Weitere Bedingung** lassen sich zusätzliche Zeilen ergänzen und wieder
entfernen. Ohne JavaScript stehen zwei Eingabezeilen zur Verfügung.

Jede Zeile wählt ein Feld, den Wertbestandteil, einen Vergleich und einen
Vergleichswert. Zahlenvergleiche verwenden ganze Zahlen von −1000000 bis 1000000.
Textfelder unterstützen **gleich**, **ungleich**, **enthält Text** und
**enthält Text nicht** mit bis zu 2000 Zeichen; Groß-/Kleinschreibung wird
beachtet. **Vorherige Entscheidung** prüft ausschließlich den eigenen Durchlauf:
1 bedeutet ausgeführt, 0 bedeutet nicht ausgeführt. Die Entscheidung muss bereits
im Entwurf existieren; der gespeicherte Nachweis wird später nicht umgeschrieben.
Für Zahlen und Ressourcen stehen die bisherigen Vergleiche zur Verfügung:

- Zahlen und Attribute: den aktuellen freigegebenen wirksamen Wert verwenden.
- Ressourcen: **aktuellen Wert** oder persönliches **Maximum** wählen.
- Vergleiche: **mindestens (≥)**, **größer als (>)**, **höchstens (≤)**,
  **kleiner als (<)**, **gleich (=)** oder **ungleich (≠)**.

Beispiele: Stärke mindestens 6 **UND** Ausdauer aktuell mindestens 3;
oder Verstand mindestens 8 **ODER** Geschicklichkeit mindestens 7.
Offene Werteanträge zählen nicht. Aktive Ausrüstungsboni wirken auf Zahlen-
und Attributbedingungen genauso wie auf Proben. Ressourcenprüfungen ziehen
keine Punkte ab; etwaige Kosten werden separat und erst danach abgerechnet.
Eine zusätzlich vorhandene ältere Mindestwert-Voraussetzung muss unabhängig
von der neuen UND-/ODER-Gruppe ebenfalls erfüllt sein.

Alle Bedingungen bleiben mit freigegebenem Wert und Vergleichsergebnis
sichtbar. Bei ODER dürfen einzelne Bedingungen unerfüllt sein, solange eine
andere genügt. Ist die gesamte Gruppe nicht erfüllt, bleibt die Entscheidung
gesperrt; ein veraltetes Formular kann die erneute Serverprüfung nicht umgehen.
Es entstehen dabei weder Kosten, Belohnungen noch Fortschritt.

Der private Verlauf speichert die Gruppe mit allen damaligen Werten und
Einzelergebnissen, auch die unerfüllten Bedingungen einer erfolgreichen
ODER-Gruppe. Neufreigaben ändern laufende Durchläufe nicht; ältere Durchläufe
werden nicht migriert. Text-, Gegenstands- und verschachtelte Bedingungsgruppen
sind nicht Teil dieses Ausbaus.

### Ressourcenkosten pro Entscheidung

Seit **0.23.0** können Entscheidungen unabhängig von Mindestwerten und Proben
optionale Kosten erhalten. Die Spielleitung legt die Spielregel je Entscheidung
fest; keine Ressource oder feste Verbrauchsregel wird vorgegeben.

1. Unter **Entscheidung oder Probe ergänzen** bei **Optionale Ressourcenkosten**
   ein Ressourcenfeld wählen, beispielsweise Mana, Ausdauer oder Vorräte.
2. Positive ganzzahlige Kosten bis 1000000 angeben. Ohne Ressource den Betrag
   auf **0** lassen; dann verändert die Entscheidung keine Ressourcen.
3. Unter **Wann werden Kosten abgezogen?** wählen:
   - **Bei jedem ausgeführten Versuch, auch bei Misserfolg**: Eine misslungene
     Probe kostet genauso viel wie eine erfolgreiche.
   - **Nur bei Erfolg; ohne Würfelprobe immer**: Eine misslungene Probe
     verbraucht nichts. Eine Entscheidung ohne Probe bezahlt die Kosten immer.
4. Entscheidung speichern und den Abenteuerentwurf ausdrücklich freigeben.
   Bereits begonnene Durchläufe behalten ihren gespeicherten Kostenstand.

Die Ressource muss **vor jedem Versuch** reichen, auch bei erfolgsabhängigen
Kosten. Es gibt keine Überziehung: Der Rest darf weder unter 0 noch unter
die konfigurierte positive Ressourcen-Untergrenze fallen. Zu teure
Entscheidungen bleiben mit Betrag, Bestand und Kostenzeitpunkt sichtbar,
aber gesperrt; auch veraltete Formulare werden serverseitig erneut geprüft.

Der erste Ausbau unterstützt **eigenständige lokale Bögen und unabhängige
Kampagnenkopien**. Eine Kopie verbraucht nur ihren eigenen Bestand, nicht den
Universums-Basisbogen. Kostenpflichtige Versuche mit gemeinsamen Basisbögen
sind vorläufig gesperrt; kostenfreie Alternativen bleiben spielbar.
Ein offener Werteantrag muss vor einem kostenpflichtigen Versuch freigegeben
oder abgelehnt werden, damit er bereits abgezogene Kosten nicht später ersetzt.

Verbrauch verändert nur den aktuellen Wert der gewählten Ressource und die
Charakterrevision. Maximum, übrige Werte, Inventar und Basisverbindung bleiben
unverändert. Verbrauch, Durchlauf und private Pflichtereignisse werden gemeinsam
gespeichert: Scheitert eine Pflichtänderung, werden weder Kosten noch Fortschritt
übernommen. Wiederholtes Absenden zieht nichts ein zweites Mal ab.
Der Verlauf hält die damaligen Kosten und Vorher-/Nachherwerte fest; bei einer
misslungenen erfolgsabhängigen Probe zeigt er ausdrücklich den Nichtverbrauch.
Ältere kostenfreie Abenteuer und Durchläufe bleiben unverändert nutzbar.

### Belohnungen pro Entscheidung

Seit **0.24.0** kann die Spielleitung jede Entscheidung unabhängig von
Voraussetzung, Probe und Kosten mit einer optionalen Belohnung versehen.
Gegenstände und Währung benötigen **PS Community**; der erzählerische Ablauf
ohne Belohnungen bleibt davon unabhängig.

1. Unter **Optionale Abenteuerbelohnung → Belohnungsart** wählen:
   - **Keine Belohnung**: Alle zusätzlichen Auswahlen/Beträge auf 0 lassen.
   - **Feste Gegenstände und/oder Währung**: Einen Kataloggegenstand mit
     positiver Anzahl bis 100 und/oder einen ganzzahligen Währungsbetrag bis
     999999999 wählen. Ohne Gegenstand die Anzahl auf 0 lassen; keine Tabelle wählen.
   - **Vorhandene Beutetabelle**: Eine Tabelle der Kampagne wählen. Feste
     Gegenstandsauswahl, Anzahl und Währungsbetrag auf 0 lassen. Die Tabelle
     liefert den Ausgang und ihre bereits konfigurierten Mengen-/Geldwürfe.
2. Den Auslöser je Entscheidung festlegen: **Nach jeder ausgeführten
   Entscheidung, auch bei Misserfolg** oder **Nur bei Erfolg; ohne
   Würfelprobe immer**. Eine misslungene erfolgsabhängige Probe vergibt nichts.
3. Entscheidung speichern und das Abenteuer ausdrücklich freigeben.
   Eine Belohnung an der letzten Entscheidung kann den Abenteuerabschluss belohnen.

Beim Speichern der Entscheidung wird der gewählte Gegenstands- oder
Tabellenstand eingefroren, einschließlich Gegenstandsbindung und Währungsbezug.
Spätere Vorlagen-/Tabellenänderungen schreiben weder laufende Durchläufe noch
deren Vergaben um. **Mit der Abenteuerfreigabe wird der gewählte Stand Teil des
für berechtigte Spieler lesbaren Soloabenteuers.** Keine vertraulichen
Tabellendaten dafür auswählen; andere Tabellen und manuelle Beutevorgänge
bleiben privat.

Vor jedem Versuch müssen das aktive und gegebenenfalls beantragte Inventar
sowie das Guthaben **jedes mögliche Ergebnis** aufnehmen können. So wird eine
Tabelle bei vollem Inventar nicht so lange neu gewürfelt, bis ein kleineres
Ergebnis passt. Eine gesperrte Entscheidung bleibt mit Belohnungsregel und
Fehlermeldung sichtbar. Belohnungen werden ins Inventar gelegt, nicht ausgerüstet;
ein offener Ausrüstungsantrag erhält dieselben neuen Exemplare.

Gemeinsame Universumsguthaben benötigen bei der Abenteuerfreigabe die
Autorisierung der Universumsleitung oder Administration. Diese Berechtigung
wird vor der Auszahlung erneut geprüft. Lokale Bögen und unabhängige Kopien
erhalten bei einem gemeinsamen Kontomodell kein Ersatzkonto. Währungswechsel,
fehlende Community oder entzogene Vergaberechte werden ausdrücklich abgewiesen.

Kosten, tatsächliche Belohnung, Bestandsereignisse und Fortschritt werden
gemeinsam gespeichert oder vollständig zurückgenommen. Dieselbe Entscheidung
kann im Charakterdurchlauf nicht erneut auszahlen; es gibt keine Wiederholung
oder Rücksetzung des Durchlaufs. Der private Verlauf zeigt erhaltene Gegenstände,
Betrag, gegebenenfalls Tabellenwurf oder die ausgebliebene Belohnung bei Misserfolg.
Ältere Abenteuer ohne Belohnungen bleiben unverändert nutzbar.

### Solo spielen

1. Öffne in der **Game-Lounge** die Kampagne und **Solo-Abenteuer**.
   Die Spielleitung muss Solo und das Anlegen eigener Spiele freigegeben haben.
2. Wähle ein freigegebenes Abenteuer und deinen eigenen passenden,
   freigegebenen Universumscharakter. **Solo spielen** führt direkt zur ersten
   Szene. Ohne passende Figur erhältst du den Weg ins Charakterprofil.
   Ein Durchlauf gehört genau diesem Charakter und kann nicht zurückgesetzt werden.
3. Die angezeigte Szene lesen und eine der verfügbaren Entscheidungen wählen.
   Proben werden serverseitig durchgeführt; der gespeicherte Verlauf enthält
   Entscheidung, Würfelergebnis, verwendeten Zahlenwert und Szenenübergang.
4. Bei einer abgeschlossenen Szene ohne weitere Entscheidungen ist der
   Durchlauf beendet. Ein Neuladen oder wiederholtes Absenden erzeugt keinen
   zweiten Fortschritt.
5. Du kannst die Seite verlassen und dich abmelden. Über **Meine laufenden
   Spiele** in der Lounge öffnest du nach erneuter Anmeldung die gespeicherte
   Szene samt Verlauf. Aktionen führen nicht in die Bogenverwaltung zurück.

Erstellung, Charakterteilnahme und Spielbeginn werden gemeinsam gespeichert.
Eine veraltete Eingabe oder ein Speicherfehler lässt weder eine halbfertige Runde
noch einen zusätzlichen Durchlauf zurück. Ein bereits in einer anderen laufenden
Runde verwendeter Charakter lässt sich nicht gleichzeitig erneut starten.
Dieser Einstieg führt vorbereitete Entscheidungen und ausdrücklich eingerichtete
NPC-Reaktionen aus. Er ersetzt keine eigenständige Kampf- oder Simulationsengine.

### Abschluss, Gewinne und Verluste

Nach dem Rundenende steht **Deine Abschlussübersicht** direkt auf dem Spieltisch.
Sie zeigt das Abenteuerergebnis und die persönliche Bilanz der gespielten Figur:

- Ressourcen sowie weitere Zahlenwerte, etwa selbst definierte Erfahrungspunkte.
- Gewonnene, abgegebene oder verbrauchte Gegenstandsexemplare.
- Veränderungen am Guthaben, ohne unterschiedliche Währungen zu vermischen.
- Hinzugekommene und aufgehobene Charakterfolgen, getrennt nach rundenbezogen,
  dauerhaft und ressourcenabhängig.

Bei neuen Runden werden Anfang und Ende jedes Teilnahmeabschnitts privat
gespeichert. Die Bilanz enthält auch freigegebene Änderungen der Leitung.
Ein Austritt schließt den Abschnitt; beim Wiedereinstieg beginnt ein neuer.
Änderungen während der Abwesenheit und spätere Profiländerungen werden nicht
nachträglich eingerechnet. Es handelt sich um **Nettoänderungen**, nicht um eine
erneute Vergabe und nicht um ein vorgeschriebenes Belohnungs- oder Todesregelwerk.
Geleitete Runden ohne festgelegten Abenteuerabschluss erhalten kein erfundenes
Sieg-/Niederlagenetikett.

Bei älteren Runden fehlen diese Vergleichsstände. Dann zählt die Übersicht nur
belegte Abenteuerkosten und tatsächlich ausgegebene Belohnungen. **Keine
Änderungen belegt** bedeutet dort nicht, dass andere Veränderungen ausgeschlossen
sind. Die Erläuterung steht unter **Wie diese Bilanz entsteht**. Ein nachträglich
angelegtes Zahlenfeld oder ein geändertes Guthabenmodell wird ebenfalls nicht
mit einem erfundenen Anfangswert verrechnet.

Mit **Zurück zur Lounge** gelangst du unmittelbar zur Spielauswahl. Die Runde
ist bereits beendet; der Button verlässt weder die Kampagne noch deine
Mitgliedschaft. Unter **Abgeschlossene Runden → Ergebnis ansehen** öffnest du
denselben gespeicherten Abschluss später wieder. **Meinen Charakterbogen
ansehen** öffnet den aktuellen Bogen; dessen heutiger Stand kann sich vom
gespeicherten Rundenende unterscheiden.

Die fertig gespielte Solo-Demo zeigt **Gewonnen** und **−3 Ausdauer**; Jona steht
danach bei **7/10**. Gegenstands-, Geld- oder Erfahrungsbelohnungen waren nicht
vorbereitet und werden deshalb nicht hinzugefügt.

![Abschlussübersicht der gewonnenen Solo-Demo mit drei verbrauchten Ausdauerpunkten und Lounge-Rückweg](../images/38-rundenabschluss.png)

### Mit Freunden spielen

1. Die Leitung veröffentlicht ein automatisch als Gruppe spielbares Abenteuer
   ohne erforderliche manuelle Spielleiterentscheidungen. Unter **Spielarten
   anbieten** erlaubt sie automatische Gruppen und das Anlegen eigener Spiele.
   PS Community und dessen Freundschaftsmodul müssen aktiviert sein.
2. Öffne in der **Game-Lounge** die Kampagne und **Automatisches Gruppenabenteuer**.
   Wähle Abenteuer, eigene freigegebene Figur und bestätigte Freunde dieser
   Website. **Gruppe vorbereiten und Freunde einladen** speichert Runde,
   Gastgeberteilnahme und Einladungen gemeinsam.
3. Freunde finden die Einladung unter **Einladungen zu Freundesgruppen** in der
   Lounge. Fehlt der Kampagnenzugang, wird dafür der bestehende Einladungsprozess
   verwendet: gegebenenfalls zuerst Leitungsfreigabe, dann persönliche Annahme
   der Kampagneneinladung. Freundschaft erteilt selbst keine Mitgliedschaft.
4. **Einladung öffnen und Charakter wählen** zeigt ausschließlich eigene
   freigegebene Charaktere aus dem Universum dieser Kampagne. Ein Charakter aus
   einer anderen Welt bleibt ausgeschlossen, auch bei identischen Regeln.
   **Einladung annehmen und mit diesem Charakter teilnehmen** bestätigt die
   Teilnahme; alternativ lässt sich die Gruppeneinladung ablehnen.
5. Unter **Eingeladene Freunde** sieht der Gastgeber den Stand. Er wartet auf
   Antworten oder zieht offene Gruppeneinladungen ausdrücklich zurück.
   Anschließend beginnt **Spiel starten** das gemeinsame Abenteuer.
6. Die Spieler verwenden die bestehenden vorbereiteten Entscheidungen und
   NPC-Reaktionen. Nach erneuter Anmeldung lässt sich die Runde über
   **Meine laufenden Spiele** fortsetzen.

Blockierungen gelten in beiden Richtungen und werden vor einer neuen Teilnahme
erneut geprüft. Die Rundeneinladung ersetzt weder Charakterfreigabe noch
Besitzer-, Universums- oder Revisionsprüfung. Unbeteiligte Kampagnenmitglieder
können eine solche geschlossene Freundesrunde nicht öffnen oder ihr beitreten.
Die Leitung öffnet die Verwaltung ausdrücklich über **Spielleitung**.
Ablehnen oder Zurückziehen einer Gruppeneinladung ändert keine gesonderte
Kampagnenmitgliedschaft oder Kampagneneinladung.

Die Freundschaften selbst werden ausschließlich in PS Community verwaltet;
die Spieleinladungen erscheinen in der Game-Lounge. Vorhandene offene
Gruppenrunden bleiben unverändert.

### NPC-/Gegnerreaktionen vorbereiten

1. Öffne unter **Spielleitung** die Kampagnenvorbereitung und lege deine NPCs
   oder Gegner mit frei benannten Zahlenwerten an.
2. Öffne dein Abenteuer. Unter **Abenteuerzustände und Begegnungsabläufe**
   kannst du beispielsweise den Zustand „Tor“ mit Startwert „geschlossen“ anlegen.
3. Öffne **Entscheidung oder Probe ergänzen** und darin
   **Vorbereitete NPC-/Gegnerreaktion (optional)**.
   Wähle die Figur mit genau dem Zahlenwert, der verwendet werden darf.
4. Lege fest, wann die Reaktion auslöst: nach jeder Entscheidung, nur nach
   Spielererfolg oder nur nach gescheiterter Spielerprobe. Eine Entscheidung
   ohne Spielerprobe zählt als erfolgreich.
5. Wähle optional eine **Physikregel für die NPC-Entscheidung**. Ihr Ergebnis
   bestimmt die Reaktion: Eine Zahl wird mit dem Zielwert verglichen; ein
   Wahrheitswert bestimmt Erfolg oder Misserfolg direkt. Der freigegebene
   NPC-Zahlenwert ist als Ereigniseigenschaft `npc_value` und, sofern möglich,
   unter seinem Namen verfügbar.
   Die Physikregel kann selbst würfeln und Wirkungen ausführen; der separate
   NPC-Würfelausdruck muss dann leer bleiben. Ohne ausgewählte Physikregel
   gilt weiterhin der Vergleich aus NPC-Wert und optionalem Serverwurf.
6. Trage öffentliche Reaktionstexte und gewünschte Zustandsfolgen ein.
   Hier beziehen sich **Bei Erfolg** und **Bei Misserfolg** auf die NPC-Reaktion.
   Normale Entscheidungsfolgen werden zuerst angewendet, danach die NPC-Folgen.
   Weitere Aktionen können diese Zustände als Voraussetzungen nutzen.
   Unter **Charakterfolgen und Rettungsaktionen** lassen sich außerdem bestehende
   Charakterzustände bei Erfolg oder Misserfolg der NPC-Reaktion setzen oder
   aufheben. Das gilt auch für Ergebnisse einer ausgewählten Physikregel.
   Dauerhafte Folgen am Universumscharakter erfordern weiterhin die Freigabe der
   Universumsleitung. Der Physikbaustein **Charakterzustand verändern** kann
   Zustände ebenfalls direkt setzen oder entfernen.
   Eine [globale Physikregel](25-universumsphysik.md#einträge-tags-und-ereignisse)
   kann anschließend auf die NPC-Reaktion, ihren Erfolg oder Misserfolg
   reagieren. Diese globalen Regeln werden anhand ihrer Auslöser automatisch
   ausgewählt und gelten zusätzlich zur ausgewählten Entscheidungsregel.
   Sie verwenden die zum Ausführungszeitpunkt verfügbaren Physikregeln.
7. Bestätige ausdrücklich die Freigabe und speichere die Entscheidung.
   Die **Automatikprüfung des Entwurfs** nennt Entscheidungen, eingerichtete
   Reaktionen und notwendige Spielleiterfreigaben. Abenteuer mit solchen
   manuellen Freigaben werden nicht für automatische Starts angeboten.
8. Veröffentliche das Abenteuer. Der gewählte NPC-Name, die Art, Tags,
   Kategorien, Eintragskennung und höchstens ein Zahlenwert werden als feste
   Kopie übernommen, nicht Geheimnisse oder der vollständige NPC-Bogen. Auch
   die ausgewählte Entscheidungsregel wird als Fassung gespeichert. Sie muss
   beim Ausführen weiterhin in der Kampagne gelten und verfügbar sein. Spätere
   Änderungen am NPC verändern weder die gespeicherte Reaktion noch laufende
   Durchläufe. Von der Entscheidungsregel aufgerufene Regeln und zusätzliche
   globale Regeln werden zur Ausführung geladen und können spätere Ergebnisse
   beeinflussen. Für eine andere vorbereitete
   Reaktion entfernst du die Entscheidung aus dem Entwurf und legst sie mit
   neuer Auswahl erneut an.

**Beispiel:** Eine Torwache verwendet „Aufmerksamkeit 4“ und W6, Zielwert 5.
Ihre erfolgreiche Reaktion setzt „Tor“ auf „offen“. Die folgende Entscheidung
„Durch das offene Tor gehen“ verlangt diesen Zustand. Spielerzug, Würfelbeleg
und NPC-Folgen bleiben auch nach erneuter Anmeldung erhalten; bei einem
Speicherfehler wird der gesamte Zug einschließlich seiner Kosten zurückgenommen.

Pro Entscheidung ist eine Reaktion möglich. Sie wirkt auf die Zustände des
jeweiligen Solo- beziehungsweise Gruppendurchlaufs, nicht auf andere Spiele.
Eine bloße NPC-Zuordnung zu einer Begegnung löst keine Reaktion aus.
Eigene Initiativeabläufe, mehrere selbstständige NPC-Züge oder direkte
NPC-Ressourcenänderungen sind damit nicht eingeführt.

Unabhängig von diesen Abenteuerreaktionen kann die Spielleitung am Tisch
eine NPC-Kampagnenfigur als handelnde Figur einer Physikregel auswählen.
Die Regel kann aktuelle NPC-Werte prüfen und Werte des NPCs und einer
betroffenen Figur verändern. Für weitere Handlungen wird jeweils eine neue
Vorschau vorbereitet und ausdrücklich übernommen. Die Entscheidung innerhalb
der Regel kann sich dabei mit dem Figurenstand ändern.

Mit eingerichteter Universumszeit kann die Spielleitung im Physikgenerator am
Tisch unter **Zeitgesteuerte Ausführung** auch wiederholte Termine für eine
gespeicherte lokale Regel anlegen und den NPC als handelnde Figur auswählen.
Die Regel entscheidet bei jedem Termin anhand des dann aktuellen Figurenstands.
Die Ausführung erfolgt über WordPress-Cron und kann sich deshalb verzögern;
pausierte Runden führen keine Termine aus und holen sie beim Fortsetzen nach.
Die Spielleitung kann den Zeitplan entfernen.

Für einen kampagnen- oder rundenlokalen Zeitplan kann sie zusätzlich eine
**dynamische Zielregel** und optional einen Zielkreis aus freigegebenen
Figuren und NPCs wählen. Ohne Einschränkung prüft die Regel alle verfügbaren
Figuren außer der handelnden Figur. Bei jedem Termin bewertet die gemeinsame
Physikregel die aktuellen Werte jedes Ziels erneut: Eine Zahl ist seine
Priorität, `Ja` lässt es mit Priorität null zu und `Nein` schließt es aus.
Bei gleichen Prioritäten entscheidet die niedrigere Figurenkennung. Die Regel
kann würfeln und Ereigniswerte lesen, aber keine Wirkungen oder Nachrichten
ausführen; diese gehören in die eigentliche Aktionsregel.

Die Zielregel muss für jedes Mitglied des Zielkreises auswertbar sein. Fehlt
eine benötigte Quelle oder wird kein Ziel zugelassen, bleibt der Termin offen
und die Spielleitung erhält eine Fehlermeldung. Auswahl, Würfe und Wirkung
werden gemeinsam geprüft und im Beleg festgehalten. Nach einem Import sind
Zeitpläne pausiert und müssen überprüft und erneut gespeichert werden.
Kartenobjekte als dynamische Ziele und eine allgemeine Initiativeautomatik
werden damit noch nicht unterstützt.

Durchläufe und ihre Würfe sind nur für den Charakterbesitzer und die aktuelle
Spielleitung sichtbar. Das Entfernen aus der Kampagne entzieht den Zugriff;
ein erneuter Beitritt gewährt dem Besitzer wieder Zugriff auf den eigenen
Durchlauf. Die Spielleitung kann neue Starts pausieren oder wieder zulassen,
ohne laufende Durchläufe zu löschen. Ein pausiertes, bereits begonnenes
Abenteuer kann weitergespielt werden. Der Spielstand speichert keinen
separaten Charakterbogen: Zahlenproben verwenden den bei der Entscheidung
aktuellen, freigegebenen Zahlenwert des Charakters.

**Keine ungefragten Änderungen:** Ein Soloabenteuer verändert die aktive
Kampagnenszene nicht. Ressourcenverbrauch und Gegenstands-/Geldvergaben erfolgen
ausschließlich nach ausdrücklich konfigurierten und freigegebenen Regeln.
Es benötigt keine Gruppenentscheidung und
funktioniert unabhängig von PS Community. Teamdurchläufe, Rücksetzen,
Voraussetzungen jenseits der beschriebenen Wertebedingungen, automatische
Ressourcenregeneration bleiben spätere, getrennt zu planende
Erweiterungen.

In der Nebelhafen-Demo ist **Die Wetterkapsel vor dem Ablegen** als
Soloabenteuer freigegeben. Jorins Durchlauf endete nach einer erfolgreichen
Verstandprobe mit 9 gegen Zielwert 7 an der Szene **Auf dem Servicesteg**.
Die aktive Gruppenszene und Jorins Charakterbogen blieben dabei unverändert.
