# Universumsphysik

[← Handbuchübersicht](../handbuch.md) · [Regeln und Charakterfelder](04-regeln-charakterfelder.md)

In der **Universumsphysik** erstellst du Physikregeln für Ereignisse im
Universum. Regeln lassen sich aus Bausteinen zusammensetzen und andere
gespeicherte Regeln aufrufen. So kannst du gemeinsame Berechnungen wie
Nahkampfschaden definieren und sie in Regeln für Waffen, Gegenstände,
Bestiariumseinträge oder Situationen wiederverwenden.

## Schriftliche Regeln zuerst

Eine **Spielregel ist zunächst Text**. Das Regel-Handbuch funktioniert auch
ohne Universumsverknüpfung und ohne Physikprogramm. Du kannst Regeln für
Universum, Kampagne oder Runde anlegen, bearbeiten, durchsuchen und
hierarchischen Kategorien zuordnen. Umbenennungen erhalten die Kennungen und
Kategoriezuordnungen. Regeln sind entweder für die Spielgruppe oder nur für
die Spielleitung sichtbar.

Im Regelhandbuch lässt sich die Textsuche mit dem Kategorienfilter kombinieren.
Eine übergeordnete Kategorie zeigt auch Regeln ihrer Unterkategorien. Die
Auswahl enthält nur Kategorien, zu denen mindestens eine sichtbare Regel gehört.

Im Handbuch kannst du einer schriftlichen Regel **optional Physikbausteine**
zuordnen. Die Verknüpfung aktiviert und startet nichts. Sie führt zum
nachschlagbaren Ablauf; ausgeführt wird dieser weiterhin über den Generator
oder einen ausdrücklich konfigurierten Ereignisauslöser. Im geführten Spiel
entscheidet die Spielleitung auch über Ausnahmen und nicht automatisierte Fälle.

## Am Spieltisch und in der Vorbereitung

### Gemeinsam erfinden

Über **Neu …** öffnet die Spielleitung eine Inline-Werkstatt, ohne den Tisch
zu verlassen. Zuerst wählt sie ausdrücklich **Runde**, **Kampagne** oder
**Universum**; sichtbar sind nur verwaltbare Geltungsbereiche. Anschließend
stehen dieselben Gegenstands- und Bestiariumsformulare wie in der Vorbereitung
zur Verfügung. Nach dem Speichern bleibt der Eintrag am Tisch weiter bearbeitbar.
Schriftliche Regeln und der optionale Physikgenerator sind von dort erreichbar.

Kampagnenvorlagen stehen auch den zugehörigen Runden zur Verfügung;
Rundenvorlagen werden nicht in den Katalog anderer Runden übernommen.
Für Items gelten die eingerichteten Slots und Seltenheitsstufen des gewählten
Bereichs. Das vorhandene Inventar benötigt weiterhin PS Community.
Ausgegebene Exemplare bleiben eigenständig. Bei geteilten Bögen gehört
das Inventar weiterhin zum Universumscharakter: Der Katalog-Geltungsbereich
ist keine zusätzliche Sperre für den Transport bereits ausgegebener Exemplare.

Verknüpfte Wiki-Tags und Kategorien können zusammen mit den eigenen
Tags für Inventarbedingungen und Ereignisse verwendet werden. Die lokale
Symboltabelle speichert ihre Kennungen im gewählten Geltungsbereich;
lokale Quellen verändern nicht die universumsweite Symboltabelle.

### Auswahlfelder von Figuren

Auswahlfelder und Textfelder mit vorgegebenen Auswahlmöglichkeiten stehen
für die handelnde und die betroffene Figur als Textquellen bereit. Eine
Physikregel kann ihren Wert etwa mit einer Bedingung auf Gleichheit prüfen.
Nach Änderungen an den Feldern kann eine Synchronisierung der Symboltabelle
erforderlich sein. Die Auswahl allein löst keine Regel aus und erzeugt keine
dauerhaften Wirkungen. Die Quellen benötigen einen passenden Charakterbogen;
NPCs ohne ein entsprechendes Charakterfeld liefern keinen Ersatzwert.

### Werte angelegter Gegenstände

Neben **Slot belegt** kann die Physik den Namen, die Eintragskennung,
Eigenschaften, Tags und Kategorien des tatsächlich in diesem Slot
angelegten Exemplars lesen. Ganze Zahlen in Eigenschaften werden dabei
als Zahlen bereitgestellt. So lässt sich beispielsweise mit der Reichweite
der tatsächlich angelegten Waffe rechnen, statt mit einer beliebigen
Katalogvorlage. Die Quellenauswahl zeigt nur Eigenschaften angelegter
Gegenstände am aktuellen Tisch.

Leere Slots haben keine erfundenen Standardwerte: Namen und Eigenschaften
sind dann nicht verfügbar; Tag-/Kategoriebedingungen ergeben `false`.
Solche Rechnungen sollten zuerst die Slotbelegung prüfen. Bestätigungen
und Protokolle binden diese Quellen an den eingefrorenen Inventarstand.
Zusätzlich sind konkrete Inventarexemplare am aktuellen Tisch über ihre
Kennung auswählbar, auch innerhalb verschachtelter Behälter. Die Physik liest
ihren Namen, Zahlen-/Texteigenschaften, Lagerplatz und die Belegung eigener
Slots. Diese Quellen verwenden keine Katalogwerte als Ersatz. Vor dem Lesen
einer Eigenschaft nennt **Vorhanden** das weiterhin vorhandene Exemplar.
Konkrete NPC-Kampagnenfiguren können ihre eigenen Slots und verschachtelten
Inventare ebenfalls als handelnde oder betroffene Physikteilnehmer verwenden.

### Eigenschaften konkreter Exemplare verändern

Im Baustein **Wert verändern** sind die vorhandenen **numerischen Eigenschaften
konkreter Inventarexemplare** als Ziele auswählbar. Das funktioniert auch in
verschachtelten Behältern. Beispielsweise kann eine Regel die Haltbarkeit einer
bestimmten Axt um `1` verringern. Die Vorlage und andere ausgegebene Äxte
bleiben unverändert. Eine spätere Abfrage derselben Exemplarquelle im Ablauf
liest bereits den berechneten neuen Wert.

Die Auswahl bindet die Regel an die Exemplar-Kennung und an die handelnde
oder betroffene Figur, nicht an einen Anzeigenamen. Die Quelle für einen
angelegten Slot bleibt dagegen eine lesende Momentaufnahme. Namen, Texte,
Tags und Lagerplätze sind keine numerischen Wirkungsziele. Es werden nur
vorhandene ganzzahlige Eigenschaften im Bereich −1.000.000 bis 1.000.000
verändert; neue Eigenschaften werden nicht stillschweigend angelegt.

Die manuelle Übernahme entscheidet die Spielleitung über die verbindliche
Vorschau. Geänderte Inventare machen diese ungültig. Offene Ausrüstungsanträge
müssen zuerst geklärt werden; für Handel oder eine andere Gegenstandsnutzung
reservierte Exemplare sind gesperrt. Die gerade bestätigte Gegenstandsnutzung
darf ihre eigene Physik ausführen. Automatische Spielereignisse verwenden
dieselben Wirkungen und Prüfungen. Bei einem Fehler bleiben auch gleichzeitig
berechnete Figurenänderungen unverändert.

### Aktionsgegenstand verbrauchen

Eine Spielaktionsregel kann unter **Wert verändern** das Ziel
**Aktionsgegenstand · Anzahl (0 oder 1)** wählen. Es bezeichnet immer das bei
der Aktion ausgewählte Exemplar, nicht eine bestimmte Vorlage. Mit dem Wert
`1` und der Wirkung **Abziehen** wird es verbraucht; ohne ausgewählten
Gegenstand ist die Anzahl `0`. Bedingungen und Würfelergebnisse können
entscheiden, ob die Wirkung überhaupt ausgeführt wird.

Die Vorschau entfernt nichts. Erst die bestätigte Übernahme speichert den
Verbrauch zusammen mit den anderen Wirkungen und dem Protokoll. Angelegte,
verschachtelte, mit Gegenständen belegte oder reservierte Exemplare müssen
zuvor freigegeben beziehungsweise ausgeräumt werden. Nach einem Verbrauch
zeigen Inventarbedingungen den berechneten neuen Stand; Eigenschaften des
verbrauchten Exemplars sind nicht mehr lesbar. Ereigniseigenschaften beschreiben
weiterhin den Gegenstand zum Zeitpunkt des Aktionsversuchs.

Geteilte Inventare werden am bestehenden Universumsbasisbogen gespeichert.
Eine automatische Gegenstandsnutzung erhält sowohl die Exemplarwirkung
als auch ihren Verbrauch und Nutzungsbeleg. Inventaränderungen sind im
Eigentümerprotokoll mit dem Physikbeleg verknüpft.

### NPCs als Handelnde und Ziele

Am Spieltisch lassen sich gespeicherte lokale Regeln zusätzlich zeitgesteuert
mit NPCs und Charakteren ausführen. Voraussetzung ist eine eingerichtete
Universumszeit. Der Zeitplan gehört zur konkreten Kampagne oder Runde und
läuft nur mit den weiterhin gültigen Rechten der einrichtenden Spielleitung.
WordPress-Cron prüft fällige Termine; seine Ausführung kann sich verzögern.
Eine pausierte Runde führt keine Termine aus; beim Fortsetzen werden fällige
Termine nachgeholt. Bereits ausgeführte Termine bleiben beim Zurückstellen der
Zeit erledigt. Nach einem Import sind solche Zeitpläne pausiert und müssen
überprüft und erneut gespeichert werden. Änderungen an der gespeicherten
Physikregel gelten für künftige Termine. Vor dem Verschieben der Regel in einen
anderen Bereich muss ihr Zeitplan entfernt werden.

Für lokale Zeitpläne kann eine zweite Physikregel das Ziel bei jedem Termin
neu bestimmen. Sie bewertet alle verfügbaren Figuren oder einen ausdrücklich
gewählten Zielkreis aus Charakteren und NPCs. Eine ganze Zahl ist die Priorität;
`Ja` lässt ein Ziel zu, `Nein` schließt es aus. Die höchste Priorität gewinnt,
bei Gleichstand die niedrigere Figurenkennung. Auch Würfe sind möglich und
werden im Beleg eingefroren. Die Zielregel darf keine Wirkungen oder
Nachrichten ausführen. Fehlt bei einem Ziel eine benötigte Quelle oder ist
kein Ziel zugelassen, bleibt der Termin mit einer Fehlermeldung offen.
Kartenobjekte können noch nicht dynamisch ausgewählt werden.

Im Tischgenerator für **Runden- und Kampagnenregeln** erscheinen konkrete
Bestiariumsfiguren mit dem Zusatz **NPC** in derselben Figurenauswahl wie
Charaktere. Beide Rollen dürfen NPCs sein. Figuren anderer Kampagnen oder
Runden und Universumsvorlagen sind keine austauschbaren Teilnehmer.

Die Quellen **Handelnde/Betroffene Figur · NPC** liefern die eigenen Zahlenwerte,
Eigenschaften, Art, vorhandene Stufe, Eintragskennung, Tags und Kategorien.
Die Zahlenwerte berücksichtigen die konfigurierte Stufenentwicklung.
**Wert verändern** kann diese Zahlenwerte, ganzzahlige Eigenschaften und
numerische Eigenschaften konkreter NPC-Inventargegenstände verändern.
Es gilt jeweils die Grenze von −1.000.000 bis 1.000.000; fehlende Werte werden
nicht erfunden. Änderungen betreffen nur die ausgewählte Kampagnenfigur,
nicht deren Universumsvorlage oder andere Figurenkopien.

Auch gemischte Charakter-/NPC-Wirkungen werden gemeinsam bestätigt und
vollständig zurückgerollt, wenn ein Teil nicht gespeichert werden kann.
Geänderte NPC-Daten machen eine vorbereitete Übernahme ungültig.
Der Beleg friert die benötigten NPC-Daten ohne Beschreibung und Geheimnotiz ein.
Private Ausgaben an einen NPC erhält ausschließlich die Spielleitung.

Diese Teilnehmerauswahl gilt für die manuelle Vorschau und für lokale
Zeitpläne. Vorbereitete Abenteuerreaktionen behalten ihre bisherigen
eingefrorenen Reaktionsdaten; sie werden nicht automatisch an eine lebende
NPC-Figur gebunden.

### Physikgenerator

Die Universumsverwaltung ist die Werkstatt für komplexere Regeln,
Basisberechnungen und Automatisierungen. Am geleiteten Spieltisch öffnet die
Spielleitung den Generator über das **Universumsphysik-Icon im Spielheader**.
Geschlossen belegt er keinen Platz auf der Spielfläche. Schließen oder Escape
blendet ihn aus und erhält die aktuelle Bearbeitung; das ist noch kein Speichern.

Vor dem Speichern wählst du den **Geltungsbereich**:

- **Nur diese Runde:** Die Regel bleibt auf diese Spielrunde beschränkt.
- **Ganze Kampagne, einschließlich ihrer Runden:** Die Regel wird in den
  zugehörigen Runden mitverwendet.
- **Ganzes Universum, einschließlich anderer Kampagnen:** Die Regel gilt
  universumsweit. Dafür sind Universums-Verwaltungsrechte erforderlich.

Angeboten werden nur Bereiche, die du verwalten darfst. Übergeordnete Regeln
erscheinen als wiederverwendbare Bausteine, können aber nicht aus dem
untergeordneten Bereich heraus bearbeitet werden. Eine Rundenregel darf
Kampagnen- und Universumsregeln aufrufen, nicht umgekehrt. Rundenregeln werden
nicht in andere Runden kopiert.

![Inline-Generator mit Geltungsbereich und Bausteinbibliothek](../images/44-physik-generator.png)

### Eine neue Regel anwenden

1. Namen, Beschreibung und Ablauf anlegen und **Physikregel speichern** wählen.
   Mit **Spielenden am Tisch als Aktion anbieten** gibst du die Regel für die
   Aktionsauswahl frei. Ohne diese Freigabe bleibt sie dort unsichtbar.
2. **Vorschau mit Figuren am Tisch** öffnen und die handelnde sowie
   gegebenenfalls eine andere betroffene Figur auswählen.
   Für eine Spielaktion kannst du zusätzlich eine Aktionskennung wie
   `attack`, `spell` oder `skill` und optionale kommagetrennte Tags angeben.
   Die Kennung beginnt mit einem kleinen lateinischen Buchstaben und enthält
   nur kleine lateinische Buchstaben, Ziffern, Bindestriche oder Unterstriche.
   Tags benötigen eine Aktionskennung.
   In einer aktiven geleiteten Runde können Teilnehmende unter **Spielaktionen**
   eine freigegebene, in der Runde geltende Regel anklicken oder in **Dein
   Vorhaben** ziehen und, falls angeboten, eine Variante auswählen. Ein
   **Freier Versuch** bleibt ebenfalls möglich. Dazu können sie einen Versuch
   mit optionalem Ziel und Gegenstand einreichen. Ist eine Regel am Tisch nicht
   ausführbar, erscheint ein Hinweis und sie kann nicht eingereicht werden.
   Die Auswahl
   zeigt das eigene aktuelle Inventar; entfällt ein gewähltes Exemplar,
   erscheint ein Hinweis und du musst die Auswahl ausdrücklich erneuern. Die Spielleitung
   kann den Vorschlag im Generator öffnen, vorbereiten und übernehmen oder am Tisch
   ablehnen; die einreichende Person kann ihn zurückziehen. Neue und erledigte
   Anträge werden im geöffneten Generator beim Aktualisieren des Tisches
   nachgeführt. Ist ein ausgewählter Antrag nicht mehr offen, verfällt seine
   vorbereitete Vorschau. Bei einem offenen
   Ziel bestimmt die Spielleitung die betroffene Figur. Die Auswahl desselben
   Charakters als handelnde und betroffene Figur wird noch nicht unterstützt.
   Passende globale Spielaktionsregeln laufen dann im selben Physikablauf mit.
   Bleibt die Kennung leer, wird die Physikregel wie bisher manuell ausgeführt.
3. Die Vorschau prüfen. Sie verändert noch keinen Spielstand.
4. **Verbindliche Vorschau vorbereiten** wählen und den berechneten Ablauf
   kontrollieren.
5. Erst **Vorschau verbindlich übernehmen** speichert die Wirkungen und ihren
   Ausführungsbeleg. Derselbe Übernahmebeleg kann nicht zweimal benutzt werden.

Die lesende Spielervorschau kann einfache Wirkungen auf eigene Zahlenwerte
simulieren, ohne sie zu speichern. Gruppenwirkungen, Regelaufrufe und
Ereignisse unterstützt sie noch nicht. Eine verbindliche Übernahme erfolgt
weiterhin über die Spielleitung.

Beispiel: Ein Sprung kostet zwei Ausdauer. Der Ablauf übernimmt die Zahl `2`,
zieht sie vom Ausdauerfeld der handelnden Figur ab und gibt
`Der Sprung kostet {Ergebnis} Ausdauer.` aus. Im geprüften Beispiel bleibt
die Figur während der Vorschau bei **10 / 20**, nach der bestätigten Ausführung
steht sie bei **8 / 20**.

In der lokalen Sturmlicht-Proberunde ruft die Rundenregel **Sturmsprung am
Hafen** den universellen Baustein **Sturmsprung** auf. Für Juna zeigt die
verbindliche Vorschau `Ausdauer: 8 → 6`; erst die anschließende Übernahme
ändert ihren gemeinsam genutzten Basisbogen.

![Echte Vorschau der Sturmlicht-Physikregel mit Junas Ausdaueränderung von acht auf sechs](../images/45-sturmlicht-physikvorschau.png)

Bei gemeinsam genutzten Charakteren kann die Wirkung auch den zugehörigen
Universumsbasisbogen verändern. Geänderte Regeln oder Spielstände machen eine
veraltete verbindliche Vorschau ungültig; bereite sie dann erneut vor.
Ungespeicherte Änderungen und laufende Anfragen werden beim Wechsel des
Geltungsbereichs berücksichtigt.

### Regeln nachschlagen und Verlauf lesen

Das **Spielregel-Handbuch-Icon im Header** öffnet die geltenden Spielregeln.
Die Spielleitung kann Physikregeln nach Text und Geltungsbereich filtern,
ihre Abläufe lesen und aufgerufene Regeln direkt öffnen. Das Nachschlagen
führt keine Regel aus. Die Bearbeitung des klassischen Regelwerks befindet
sich darunter in einem getrennten aufklappbaren Bereich.

**Verlauf** öffnet das Spielprotokoll. Einladungen und Rundenverwaltung stehen
in den Werkzeugmenüs statt mitten auf der Spielfläche.

Bei einer Rundensicherung werden benötigte Kampagnenregeln als fester
Regelstand mitgesichert, einschließlich schriftlicher Regeln und ihrer
Kategoriehierarchie; das stellt nicht die aktive Verbindung zur
ursprünglichen Kampagne wieder her. Ein lokaler Export benötigt weiterhin
das passende Universum für universumsweite Bausteine.

### Tatsächliches Inventar und Rastertisch

Die Tischpalette bietet Inventarbedingungen nur für Gegenstände, Tags und
Kategorien an, die in den tatsächlichen Inventaren dieses Tisches vorkommen.
Das gilt auch für die Universumsleitung. Universumsweite Katalogvorlagen
werden dort nicht als konkrete Tischobjekte angeboten. Eine bereits
gespeicherte Besitzbedingung ergibt nach dem Entfernen des Gegenstands
`Nein`, statt die Regel unbenutzbar zu machen.

Beispiel **„Mit Stock doppelt so weit springen“**: Grundweite als Variable
speichern, die Besitzquelle für den entsprechenden Eintrag übernehmen,
mit `Ja` vergleichen und im erfüllten Zweig die Grundweite mit `2`
multiplizieren. Im anderen Zweig bleibt die Grundweite unverändert.
Das ist eine frei gebaute Inventarbedingung, keine eingebaute Stock-Sonderregel.
Manuelle Ausführungen und passende automatische Spielereignisse lesen dafür
dieselben tatsächlichen Inventardaten.

Rasterquellen lesen ausschließlich die veröffentlichte aktive Karte. In der
Figurenvorschau wählst du Ausgangs- und Zielmarker ausdrücklich aus; sie dürfen
auch NSCs oder Objekte ohne Spielerbesitzer sein. Die Luftlinie wird in
**Hundertstel Rasterzellen, aufgerundet**, geliefert. `700` entspricht sieben
Rasterzellen. Es werden weder Meter noch eine diagonale Bewegungsregel
unterstellt. Ohne Raster oder passende Marker meldet die Berechnung einen
Fehler. Bei automatischen Ereignissen ist eine besitzerbezogene Markerzuordnung
nur möglich, wenn sie eindeutig ist.

Inventar- und veröffentlichte Kartenänderungen machen vorbereitete
Übernahmen ungültig. Ausführungsbelege frieren die verwendeten Daten ein und
prüfen den Ablauf daraus nach; spätere Inventaränderungen schreiben alte
Belege nicht um.

### Noch offene Ausbaustufen

Der Header-Generator verwendet das vorhandene Bausteinmodell. Eine vollständig
situationsgeführte Oberfläche bleibt ein weiterer Ausbau. Inventarquellen
liefern Besitzbedingungen, Slotbelegung, Namen, Avatarstatus und konkrete
Eigenschaften. Numerische Exemplarwirkungen und manuelle NPC-Wirkungen sind
angebunden; weitere Exemplaraktionen und die Live-NPC-Zuordnung automatischer
Abenteuerreaktionen bleiben offen. Rasterquellen
berechnen Daten, bewegen aber keine Marker automatisch.

Öffentliche Wiki-Artikel können mit Physikregeln verknüpft werden.
Für schriftliche Spielgruppenregeln, Bestiarium und Gegenstände gibt es
zusätzlich einen hierarchischen Stammdatenabgleich; bei Basischarakteren
wird ausschließlich der bestätigte Name übertragen. Die Universumsleitung
wählt je Datenbereich zwischen deaktiviert, vorbereiten und automatisch
veröffentlichen. Redaktioneller Text außerhalb des markierten Abschnitts
bleibt erhalten. Einzelheiten stehen im [Weltlexikon-Handbuch](19-weltlexikon.md#stammdaten-automatisch-abgleichen).

## Physikregel erstellen

Eine Physikregel hat einen Namen, eine Beschreibung und einen Ablauf aus
Bausteinen. Die Bausteine werden von oben nach unten ausgewertet. Je nach
Regel kannst du Werte übernehmen, Variablen speichern, rechnen, Bedingungen
prüfen, würfeln, Werte begrenzen oder Figurenwerte verändern. Ein
Wenn-/Sonst-Baustein erlaubt unterschiedliche Abläufe für erfüllte und nicht
erfüllte Bedingungen.

Mit **Charakterzustand verändern** setzt oder entfernst du eine vorhandene
Zustandsvorlage für die handelnde oder betroffene Figur. Wähle **Kampagne**
für den aktuellen Kampagnen- oder Rundenbogen oder **universumsweit** für den
verbundenen Universumsbogen. Die Auswahl verwendet die dauerhafte Kennung der
Vorlage, nicht ihren Namen. Im Universumseditor ist nur die universumsweite
Wirkung auf Universumsfiguren möglich.

Die Vorschau verändert nichts; bei Übernahme werden Regeln, Vorlage,
Berechtigungen und betroffene Figuren erneut geprüft. Automatische Wirkungen
benötigen die Automatikfreigabe sowie die jeweilige Freigabe für lokale oder
universumsweite Folgen. Fehlt die passende Figur oder die gemeinsame Basis,
bricht die ganze Aktion ab. Die Änderungen werden mit der Physikausführung
protokolliert.

Mit der Operandenquelle **Aktiver Charakterzustand** prüfst du, ob eine
Vorlage bei der handelnden oder betroffenen Figur aktiv ist. Berücksichtigt
werden lokale, universumsweite und durch Schwellen ausgelöste Zustände. In
der Spielervorschau sind nur Zustände des eigenen Charakters verfügbar.
Fehlen Figur oder Vorlage, wird die Vorschau mit einem Fehler abgebrochen.

Der abgefragte Zustand wird zu Beginn des Physiklaufs festgehalten. Setzt
oder entfernt derselbe Ablauf einen Zustand, ist diese Änderung erst in einem
späteren Lauf als Quelle sichtbar. Ändert sich der Zustand vor der Übernahme,
muss die Vorschau erneut erstellt werden.

Gespeicherte Physikregeln kannst du aus anderen Regeln aufrufen. Sie werden beim Lauf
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
Angebunden sind Gegenstandsgebrauch, NPC-Reaktionen, Spielaktionen am Tisch,
Auswahlen in Erzählungen sowie Kartenhinweise und Gruppenmarkierungen. Ein
Auslöser kann Ereignis-Tags und Eintragsmerkmale prüfen; bei NPC-Reaktionen
kann er außerdem Ergebnis und Erfolg berücksichtigen. Passende Regeln werden
im Ereigniskontext der Aktion ausgeführt. Änderungen und V2-Belege gehören
zur gleichen Transaktion wie die Aktion.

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

Mit **Ergebnisbereich** prüfst du, ob der aktuelle ganzzahlige Wert innerhalb
einer inklusiven Spanne liegt. Lege zum Beispiel nach einem W20 die Bereiche
`1–5` für einen Fehlschlag, `6–14` für einen Treffer und `15–20` für einen
kritischen Treffer an. Verschachtle weitere Ergebnisbereiche unter **Sonst**,
damit jede Spanne den vorherigen Bereich ausschließt. In jedem passenden Zweig
kannst du Werte verändern und mit **Frontend-Ausgabe** eine optionale
Erzählung veröffentlichen, etwa „Der Angriff verfehlt“ oder
„Treffer für {Ergebnis} Schaden“. Der Platzhalter zeigt den aktuellen
Berechnungswert; setze vor einer Schadensausgabe also zuerst den gewünschten
Schadenswert. Ein späterer Ergebnisbereich verwendet weiterhin denselben
Wurf; er würfelt nicht erneut.

Der Baustein benötigt zuvor einen ganzzahligen Würfel- oder Rechenwert. Bei
einem nicht passenden Bereich läuft **Sonst** weiter. Achte daher darauf, die
gewünschten Würfelergebnisse vollständig abzudecken oder im letzten
**Sonst**-Zweig eine klare Ausgabe für alle übrigen Ergebnisse einzurichten.
Für einen Angriff wählt die Spielleitung im Tischgenerator die handelnde und
betroffene Figur; **Wert verändern** kann dann beispielsweise deren
Lebensressource senken. Würfelprobe, Schaden und Erzähltext bleiben
universumsspezifisch statt durch ein festes Kampfsystem vorgegeben zu sein.
Der Baustein funktioniert außerdem in Regeln, die an bereits angebundene
Spielereignisse geknüpft sind.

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

## Physikregeln kombinieren

Physikregeln können andere gespeicherte Physikregeln aufrufen. So lassen sich kleine
Berechnungen und Abläufe wiederverwenden und schrittweise zu größeren
Physikregeln zusammensetzen.

## Geltung von Universumsregeln

Wo eine Regel gespeichert ist und wo sie gilt, sind getrennt. Unter
**Kapitel & Kampagnen** legt die Universumsleitung je Universumsregel fest, ob
sie

- im ganzen Universum gilt (Standard),
- nur in Kampagnen ausgewählter Universumskapitel automatisch auslöst oder
- nur zur Auswahl durch Kampagnenleitungen freigegeben ist.

Eine freigegebene Regel wirkt in einer Kampagne erst, wenn die Kampagnenleitung
sie im Spielregel-Handbuch unter **Regeln dieser Kampagne auswählen** anhakt.
Die Geltung betrifft nur die automatische Auslösung. Die Regel bleibt
gespeichert, im Handbuch sichtbar und kann von der Spielleitung weiterhin
ausdrücklich ausgeführt oder von anderen Regeln aufgerufen werden.

Technische Details und Prüfhinweise stehen im
[Merkblatt zur Universumsphysik](../physik-editor-technik.md).

## Regeln übernehmen

Eine am Tisch oder in einer Runde erfundene Regel lässt sich im Regelbuch mit „In die Kampagne übernehmen“ oder „Ins Universum übernehmen“ in einen größeren Bereich verschieben. Die Regel behält ihre Kennung und liegt danach nur noch im Zielbereich. Voraussetzung sind die passenden Rechte (Kampagnen- bzw. Universumsleitung) und dass alle Quellen und aufgerufenen Regeln im Zielbereich verfügbar sind. Beide Änderungen werden gemeinsam gespeichert oder gar nicht.
