# 3. Kampagnen und Mitglieder

[← Handbuchübersicht](../handbuch.md) · [← Installation und Spielbereich](02-installation-spielbereich.md) · [Regeln und Charakterfelder →](04-regeln-charakterfelder.md)

## Auf dieser Seite

- [Übersichtliche Verwaltungsbereiche](#übersichtliche-verwaltungsbereiche)
- [Hilfetexte für den Spielbereich](#hilfetexte-für-den-spielbereich)
- [Universum anlegen und Kampagnen zuordnen](#universum-anlegen-und-kampagnen-zuordnen)
- [Regelvorlage und Basisbögen verwenden](#regelvorlage-und-basisbögen-verwenden)
- [Kampagnenbezogene Handicaps und Stufen](#kampagnenbezogene-handicaps-und-stufen)
- [Gemeinsamen Bogen unabhängig weiterführen](#gemeinsamen-bogen-unabhängig-weiterführen)
- [Eigene Universumsbögen beantragen und freigeben](#eigene-universumsbögen-beantragen-und-freigeben)
- [Eine unabhängige Kopie wieder verbinden](#eine-unabhängige-kopie-wieder-verbinden)
- [Später auf Englisch übersetzen](#später-auf-englisch-übersetzen)
- [Als Spieler anmelden und einen Bogen erstellen](#als-spieler-anmelden-und-einen-bogen-erstellen)
- [Gäste, Vorschau und Beitrittsanfragen](#gäste-vorschau-und-beitrittsanfragen)

Unter **Pen & Desktop → Universum → Kapitel & Kampagnen** im Backend oder unter **Kampagnen**
im Frontend-Spielbereich:

1. Als Website-Administrator eine Kampagne erstellen oder einem Benutzer die
   Berechtigung **„Kampagnen erstellen“** geben.
2. Name und gemeinsame Beschreibung speichern.
3. Bereits vorhandene Mitglieder dieser Website als **Spieler** oder
   **Spielleiter** aufnehmen.
4. Regelwerk einrichten, bevor die ersten Charaktere entstehen.

Im Frontend führt die Anlage direkt zum **Regelwerk** der neuen Runde.
Unter **Rundeneinstellungen** kann die Spielleitung Name, Beschreibung
und Archivstatus speichern sowie vorhandene Website-Benutzer als Spieler
oder Spielleiter hinzufügen und entfernen. Das **Regelwerk** am Spieltisch
ist für die Spielleitung bearbeitbar, für Spieler weiterhin nur lesbar.
Speichern führt zurück in den jeweiligen Frontend-Bereich; ein Backend-Zugang
ist für diese Vorbereitung nicht erforderlich.

Kampagnenleitungen können eine Kampagne in den Kampagneneinstellungen als Entwurf zurückziehen oder in den Papierkorb verschieben und wiederherstellen. Entwürfe und Papierkorbeinträge sind einschließlich ihrer Spielrunden für Spieler nicht zugänglich. Beim Wiederherstellen bleibt ein vorheriger Entwurfsstatus erhalten. Veröffentlichte Wiki-Artikel aus der Kampagne müssen zuvor zurückgezogen werden.

Eine Kampagne im Papierkorb kann nach gesonderter Bestätigung endgültig gelöscht
werden. Dabei werden auch ihre Spielrunden und deren interne Spielstände,
Charaktere, Bilder und Protokolle unwiderruflich entfernt. Ein Universum im
Papierkorb kann ebenfalls nach gesonderter Bestätigung endgültig gelöscht werden.
Sind noch Kampagnen oder Spielrunden zugeordnet, müssen sie im Papierkorb liegen
und ihr Mitlöschen ausdrücklich bestätigt werden. Erhaltene Kampagnen benötigen
ihr Universum weiterhin; solange sie nicht im Papierkorb liegen, wird dessen
endgültiges Löschen abgelehnt.

Verknüpfungen zu PS-Wiki-Artikeln können mit einer zusätzlichen Bestätigung
gelöst werden, wenn du alle betroffenen Artikel bearbeiten darfst. Die Artikel
und ihre Inhalte bleiben im Wiki erhalten, werden aber nicht mehr synchronisiert.
Veröffentlichte Wiki-Artikel müssen vor dem Verschieben in den Papierkorb wie
bisher zurückgezogen werden. Beim endgültigen Löschen werden zugehörige
PS-Chat-Nachrichten, archivierte Verläufe, Präsenzdaten, Sitzungsmetadaten und
Upload-Dateien automatisch entfernt. Ist PS Chat für vorhandene Chatdaten nicht
verfügbar oder kann die sichere Bereinigung nicht durchgeführt werden, wird das
Löschen abgelehnt. Geschützte Wiederherstellungssicherungen können ebenfalls
mit einer zusätzlichen Bestätigung mitgelöscht werden; dafür ist Zugriff auf
jede betroffene Sicherung erforderlich. Externe Kommentare und fremde
Zuordnungen können das Löschen ebenfalls blockieren. PS-Events-Termine und
Benutzerkonten werden nicht gelöscht.
Die Datenbankänderungen werden transaktional ausgeführt. Chat-Uploads liegen im
Dateisystem und werden nach erfolgreichem Commit entfernt; falls das fehlschlägt,
weist die Oberfläche ausdrücklich darauf hin, dass die Administration die
verbliebenen Dateien prüfen muss.

Auch Universen können als Entwurf zurückgezogen oder nach Bestätigung in den
Papierkorb verschoben und wiederhergestellt werden. Beim Verschieben kann die
Universumsleitung wählen, ob zugeordnete Kampagnen und Spielrunden erhalten
bleiben oder mit in den Papierkorb kommen. Erhaltene Kampagnen können weiterhin
ihre benötigten Universumsdaten verwenden. Für das Mitverschieben und gemeinsame
Wiederherstellen sind Verwaltungsrechte für alle betroffenen Kampagnen und
Spielrunden erforderlich. Ein Entwurf und seine zugeordneten Kampagnen sind nur
für berechtigte Leitungen und Administratoren sichtbar. Zuvor veröffentlichte
Wiki-Artikel müssen für einen solchen Rückzug zurückgezogen werden.

Die Kampagnenrolle ist nicht dieselbe wie die WordPress-Benutzerrolle.
Ein Benutzer kann in einer Kampagne Spielleiter und in einer anderen Spieler
sein. Der Ersteller bleibt Spielleiter und kann nicht entfernt werden.
Administratoren können alle Kampagnen verwalten.
Netzwerk-Superadmins sehen und verwalten auch ohne Mitgliedschaft auf der
jeweiligen Unterwebsite sämtliche dortigen Kampagnen, Bögen, Protokolle und Chats.

Aufnahme und Entfernung erscheinen jetzt mit damaligem Anzeigenamen,
Benutzerkennung und Rolle im Spielprotokoll – ausschließlich für aktuelle
Spielleiter und Administratoren. Veraltete Mitgliederformulare werden mit
einer Konfliktmeldung abgewiesen; dann neu laden und den aktuellen Stand prüfen.
Scheitert die zugehörige Protokollierung, bleibt die Mitgliedschaft unverändert.
Frühere Mitgliedschaftsänderungen werden nicht nachträglich eingetragen.

### Übersichtliche Verwaltungsbereiche

Im Backend unter **Pen & Desktop**:

- **Übersicht:** verwaltbare Universen und Einstieg in die Game-Lounge.
- **Universen:** Welten, Regelvorlagen und Basisbögen verwalten; Kampagnen zuordnen.
- **Kapitel & Kampagnen:** im jeweiligen Universum Kapitel verwalten und Kampagnen anlegen oder zuordnen. Neue Kampagnen stehen zunächst unter **Ohne Kapitel**.
- **Charakterverwaltung:** im jeweiligen Universum sichtbare Basis- und Kampagnenbögen finden.
- **Einstellungen:** Universum aufklappen und dessen Welt, Farben,
  Charaktervorgaben sowie Währung und Handel verwalten. Unter
  **Kampagneneinstellungen** eine zugehörige Kampagne auswählen und öffnen;
  dort liegen ihr Zugang, Anfragen und Bilder. Je nach Berechtigung sind nur
  Kampagneneinstellungen verfügbar. Ältere unzugeordnete Kampagnen erscheinen
  gesondert zur ausdrücklichen Zuordnung. Globale Erstellberechtigungen bleiben
  im Backend.

Ältere Kampagnen ohne Universum sowie zugängliche Kampagnen in nicht selbst
verwalteten Universen bleiben auf der Übersicht gesondert erreichbar. Im
Frontend stehen unter **Spielleitung** zusätzlich die bisherigen
universenübergreifenden Kampagnen- und Charakteransichten zur Verfügung.

Jedes verwaltbare Universum erhält im Backend einen eigenen Untermenüpunkt
unter **Pen & Desktop**. Alternativ unter **Universen** beim gewünschten
Universum **Universum öffnen** wählen. Im Backend führen die Bereichslinks
zu eigenen Verwaltungsseiten; im Frontend wechseln sie zwischen den
Bereichen **Übersicht**, **Kapitel & Kampagnen**, **Charakterverwaltung**, **Itemkatalog**,
**Bestiarium**, **Regelwerk & Basisbögen**, **Weltwerkzeuge** und
**Einstellungen**. Die Übersicht zählt sichtbare Kampagnen und
Spielrunden; offene Spielrunden umfassen wartende, aktive und pausierte Runden.
Die Kataloge zeigen Karten mit Such- und Filtermöglichkeiten, keine
tabellarische Ansicht.

Die **Universumseinstellungen** sind in Allgemein & Gestaltung, Zugang &
Freigaben, Charaktere & Zustände, Galerie sowie Wirtschaft & Handel gegliedert.
Auf schmalen Bildschirmen lässt sich die Leiste seitlich scrollen. Die
Charakter-, Freigabe- und Galerievorgaben gehören zu einem gemeinsamen
Formular: **Vorgaben speichern** sichert Änderungen aus allen drei Bereichen.
Ungespeicherte Eingaben bleiben beim Wechsel zwischen den Bereichen erhalten.
Regelwerk und Basisbögen sowie Slots, Seltenheiten und Gegenstandsaktionen
liegen weiterhin in ihren jeweiligen Universumsbereichen und sind verlinkt.
Ohne JavaScript erscheinen alle Einstellungsbereiche untereinander.

### Hilfetexte für den Spielbereich

Unter **Einstellungen → Allgemein & Gestaltung → Hilfetexte für den
Spielbereich** kann die Universumsleitung für einzelne Bereiche eigene
Hinweise eintragen. In den **Kampagneneinstellungen** kann die jeweilige
Spielleitung zusätzliche Hinweise für ihre Kampagne ergänzen. Jeder Text
ist auf 4000 Bytes begrenzt; Umlaute benötigen mehrere Bytes.

![Aufgeklapptes Eingabefeld für die Inventarhilfe](../images/54-spielbereich-hilfetexte.png)

Die Hilfe erscheint am jeweiligen Spielbereich über ein kleines Hilfesymbol,
sobald ein eigener Hinweis für diesen Bereich hinterlegt ist. Universums-
und Kampagnentext werden zusammen angezeigt. Inventar und Handel zeigen dort
zusätzlich automatisch die jeweils geltenden Einstellungen. Eigene Hinweise
werden nicht automatisch an geänderte Regeln angepasst.

Die Texte sind für Spieler sichtbar und nicht für geheime Notizen geeignet.
Laufende Spielrunden übernehmen Änderungen ihrer Ausgangskampagne. Beim Export
einer einzelnen Runde wird deren aktueller Kampagnentext für die spätere
eigenständige Wiederherstellung mitgesichert.

Die Universums-Toolbar durchsucht Kapitel, sichtbare Kampagnennamen,
Gegenstände, Bestiarium, Regelwerk, Einstellungen, Weltlexikon und
Beutetabellen. Der Bereichsfilter direkt im Suchfeld grenzt die Ergebnisse ein; Groß- und
Kleinschreibung sowie Umlaute werden bei der Suche berücksichtigt.
Kampagneninhalte und ihre Geheimnisse werden dabei nicht durchsucht.
Ergebnisse öffnen den jeweiligen Bereich oder Eintrag. Ist ein Bereich
nicht verfügbar, zeigt die Suche eine entsprechende Meldung.

Über die Symbol-Schaltflächen der Toolbar lassen sich Gegenstände und Bestiariumseinträge
mit denselben Formularen wie im Katalog anlegen. Gegenstände benötigen
PS Community und mindestens eine konfigurierte Seltenheitsstufe.
Die Hilfe-Schaltfläche öffnet die passende Handbuchseite direkt im Dialog;
Querverweise führen zu weiteren Handbuchseiten.
Auf schmalen Bildschirmen öffnet das Suchsymbol das Suchfeld mit Filter.
Die Schaltfläche **Universumsbereiche** in der Toolbar öffnet
das kompakte Symbolmenü. Die Bereiche behalten ihre Beschriftungen für
Screenreader; auf größeren Bildschirmen erscheinen Symbole und Text zusammen.
Ohne JavaScript bleiben Navigation, Suche und aufklappbare Formulare nutzbar.

Unter **Kapitel & Kampagnen** lassen sich Universumskapitel mit Namen und
Schlagwörtern anlegen und sichtbare, selbst verwaltete Kampagnen zuordnen.
Diese Kapitel dienen der Organisation im Universum und ändern weder
Mitgliedschaften noch die Kapitel innerhalb einer Kampagne.
Vor dem Speichern einer geänderten Kapitelzuordnung zeigt eine Vorschau,
welche kapitelabhängigen Physikregeln dadurch für die automatische Auslösung
hinzukommen oder wegfallen. Die Änderung muss danach bestätigt werden.
Auch Spielrunden können einzeln neu zugeordnet werden. Kapitel lassen sich als
Entwurf zurückziehen, in den Papierkorb verschieben und wiederherstellen.
Zugeordnete Kampagnen und Spielrunden sind bei einem Entwurf oder Papierkorbeintrag
nur für ihre Leitungen und Administratoren sichtbar. Bei der Auswahl **Mit in
den Papierkorb** erhalten sie auch selbst den Papierkorbstatus; beim
Wiederherstellen des Kapitels wird ihr vorheriger Status wiederhergestellt.
Bereits einzeln wiederhergestellte oder zuvor unabhängig gelöschte Kampagnen
bleiben unverändert. Für das Mitlöschen und die gemeinsame Wiederherstellung
benötigst du Verwaltungsrechte für alle betroffenen Kampagnen und Spielrunden.
Veröffentlichte Wiki-Artikel der zugeordneten Kampagnen müssen
vorher zurückgezogen werden. Wer Kampagnen beim Verschieben sichtbar behalten
möchte, muss zunächst jede Kampagne und Spielrunde ausdrücklich neu zuordnen und
die jeweilige Vorschau bestätigen. Ein Kapitel im Papierkorb lässt sich nach
separater Bestätigung endgültig löschen, sobald keine Kampagne oder Spielrunde
mehr zugeordnet ist und keine Physikregel das Kapitel in ihrer Geltung nennt.

### Universum anlegen und Kampagnen zuordnen

Neue Kampagnen benötigen immer ein vorhandenes Universum: zuerst unter
**Universen** die Welt erstellen, danach im Universum unter **Kapitel &
Kampagnen** eine Kampagne anlegen und bei Bedarf einem Kapitel zuordnen.
Im Universum ist dieses bereits ausgewählt; im allgemeinen Kampagnenformular
wird bei genau einem verwaltbaren Universum automatisch zugeordnet, bei
mehreren ist eine ausdrückliche Auswahl erforderlich.
Ohne verwaltbares Universum führt der Einstieg direkt zur Welterstellung.
Ältere, unzugeordnete Kampagnen werden nicht automatisch verändert; ihre
Zuordnung erfolgt bewusst über die folgende Vorschau.

1. Als Administrator oder mit der Erstellberechtigung unter **Universen**
   einen Namen und eine interne Weltbeschreibung speichern.
2. Unter der Kampagnenzuordnung die eigene Kampagne und das
   Zieluniversum wählen. Eine Kampagne kann nicht ohne Universum gespeichert werden.
   Unter **Währung und Handelsregeln** wählen, ob die Zieluniversumseinstellungen
   gelten oder **Lokale Währung und Handelsregeln behalten** werden.
   Die lokale Variante erhält vorhandene Kampagnenkonten und Guthaben unverändert.
3. **Zuordnung prüfen** öffnet die Vorschau. Die bisherige Zuordnung bleibt
   dabei unverändert.
4. Die Vorschau lesen, das Bestätigungsfeld markieren und **Zuordnung bestätigen**
   wählen. Veraltete Zuordnungen oder zwischenzeitlich geänderte Zieluniversen
   erfordern eine neue Vorschau.

Nur Ersteller und Administration verwalten ein Universum. Zum Zuordnen sind
zusätzlich Verwaltungsrechte für die Kampagne und gegebenenfalls das bisherige
Universum erforderlich. Ein Universum zeigt ausschließlich Kampagnen, auf die
die angemeldete Person ohnehin Zugriff hat. Mitgliedschaften und Chat-Rechte
werden nicht vererbt; Spieler sehen auch nicht die interne Weltbeschreibung.

Universumsänderungen stehen im eigenen Änderungsverlauf, Zuordnungen nur für
die Spielleitung im jeweiligen Kampagnenprotokoll. Die Universumsansicht zeigt
die letzten 20 Änderungen; ältere Datensätze bleiben gespeichert.

Die Zuordnung allein verändert weiterhin keine Regeln, Bögen oder Freigaben.
Nutzt eine Kampagne gemeinsame Basisbögen, ist das Lösen oder Wechseln gesperrt,
bis diese ausdrücklich unabhängig weitergeführt werden. Unabhängige Kopien
dürfen ihre Universumszuordnung dagegen verlieren, sofern bestehende Konten
weiter zu ihrer Währung passen.

### Regelvorlage und Basisbögen verwenden

1. Das Universum öffnen und **Regelwerk & Basisbögen** wählen.
2. **Universumsregelwerk bearbeiten** aufklappen. Felder, Wertebereiche, Startwerte,
   erlaubte Würfel und Wurfsichtbarkeiten festlegen und speichern. Unter
   **Feste und flexible Universumsregeln** die kampagnenindividuellen Freigaben
   und gegebenenfalls Feldgrenzen bestimmen; alle übrigen Vorgaben sind fest.
   Die Spielerbearbeitung ist eine Vorgabe für spätere Kampagnen; Basisbögen
   bearbeitet unabhängig davon ausschließlich die Universumsleitung.
3. Einen **Basischarakter** für ein leseberechtigtes Mitglied dieser Website
   anlegen. Der Besitz öffnet noch keine Kampagne und keine Universumsverwaltung.
4. Eine neue Kampagne im Universum anlegen und den Besitzer dort als Teilnehmer
   aufnehmen. Das vorhandene Regelwerk wird beim Anlegen übernommen. Die
   persönliche Aufnahme erfolgt weiterhin im Backend, alternativ entscheidet
   die Spielleitung über einen Beitrittsantrag.
5. Bei einer bereits zugeordneten Kampagne ohne gespeichertes Regelwerk und ohne
   Charaktere die **Regelvorlage übernehmen** ausdrücklich bestätigen. Die
   Feldkennungen bleiben erhalten. Diese Übernahme erzeugt zunächst eine
   unabhängige Kopie. Stimmen die Kampagnenregeln mit den Universumsvorgaben
   überein, kann anschließend im Kampagnenregelwerk die **Regelvererbung
   aktiviert** werden. Die Vorschau und Bestätigung erfordern Verwaltungsrechte
   an Kampagne und Universum; Charakterwerte bleiben unverändert.
6. Einen freigegebenen Basisbogen wählen, **Gemeinsamer Basisstand** oder
   **Unabhängige Kampagnenkopie** auswählen und die Übernahme bestätigen.

Bei einer strukturellen Regelmigration prüft die Vorschau auch angelegte
Ausrüstung, offene Gegenstandsnutzungsanträge und aktive temporäre Wirkungen.
Unpassende Anträge und Wirkungen müssen zunächst geklärt werden. Lokale
Gegenstandsvorlagen und Beutetabellen mit verschachtelten Tabellen und
eingebetteten Gegenstandsregeln werden auf die neuen Regeln geprüft; bei
anderen vorbereiteten Inhalten kann die Übernahme weiterhin vorsorglich gesperrt
bleiben.

![Universumsregelvorlage, Basisbogen und Übernahme in getrennte Kampagnen](../images/13-universum-basisboegen.png)

*Die getrennte Prüfwelt besitzt einen Basisbogen und zwei zugeordnete Runden.
Die ausdrücklich gewählte Übernahme ändert keine Mitgliedschaften.*

**Gemeinsamer Basisstand:** Änderungen am freigegebenen Basisbogen erscheinen
auch in seinen gemeinsamen Kampagnenbögen. Grundwerte und Ressourcen werden im
Universum bearbeitet, nicht im Kampagnenbogen. Offene Basisanträge bleiben privat.

**Unabhängige Kampagnenkopie:** Nur der aktuelle freigegebene Stand wird
übernommen. Die Kopie hat danach eigene Bearbeitung und Freigaben entsprechend
dem Kampagnenregelwerk; späterer Basisfortschritt verändert sie nicht.
Sie bleibt auch bei fehlender Basis oder gelöster Universumszuordnung nutzbar.

Zur Übernahme muss dieselbe Person Universum und Kampagne verwalten dürfen;
die Feldkennungen und Wertebereiche müssen zusammenpassen. Bestehende
Kampagnen werden nicht automatisch migriert oder überschrieben.

### Kampagnenbezogene Handicaps und Stufen

Die Kampagnenleitung öffnet den übernommenen Bogen und klappt unter
**Kampagnenkontext** den Bereich **Kampagnenauflagen bearbeiten** auf.
Für Zahlen- und Attributfelder lassen sich absolute ganze Werte innerhalb
der Regelgrenzen eintragen, beispielsweise Mut 2 oder Stufe 1.
**Kampagnenauflagen freigeben** macht diese Werte nur in dieser Kampagne wirksam.
Ein leeres Feld übernimmt wieder den Grundwert. Das gilt für gemeinsame Bögen
und unabhängige Kopien gleichermaßen.

![Effektiver Charakterstand und kampagnenbezogene Auflagen](../images/14-kampagnenauflagen.png)

*Elins Basis besitzt Mut 8 und Stufe 3. In der gemeinsamen Proberunde gelten
wegen ihrer lokalen Auflagen Mut 2 und Stufe 1. Andere Runden bleiben unverändert.*

Angezeigt und gewürfelt wird mit dem effektiven Stand. Basis und andere Runden
werden nicht überschrieben; auch bei einer Bearbeitung der Kopie bleiben ihre
gesonderten Auflagen erhalten. Notiz und Änderungshistorie sehen nur Besitzer,
aktuelle Spielleitung und Administration. Nur die Kampagnenleitung erteilt
Auflagen; dafür sind keine Verwaltungsrechte am Universum erforderlich.
Basisänderungen stehen dagegen in der geschützten Universumshistorie.

### Gemeinsamen Bogen unabhängig weiterführen

Die Kampagnenleitung öffnet am Bogen unter **Kampagnenkontext** den Bereich
**Als unabhängigen Kampagnenbogen weiterführen**. Die Vorschau zeigt den
freigegebenen Grundstand einschließlich Kampagnenauflagen, aber ohne
Ausrüstungsboni. Nach Bestätigung **Basisverbindung lösen** wählen.

Die vorhandene Figur bleibt bestehen: Werte, Ressourcen, Notiz, Ausrüstung,
Inventar und persönliche Kampagnenkonten werden erhalten. Die bisherigen
Auflagen werden eigene Grundwerte, nicht erneut angewendet. Offene Basisanträge
werden nicht übernommen. Spätere Basisänderungen gelten hier nicht mehr;
Basisbogen und andere Kampagnen bleiben unverändert. Der Moduswechsel wird
mit Vorher/Nachher nur für Besitzer und Spielleitung protokolliert.
Eine automatische Rückverbindung ist nicht möglich.

Ein gemeinsames Universumskonto sperrt die Umstellung bis zu einer gesonderten
Kontenmigration. Es wird kein Ersatzkonto erstellt und kein Guthaben kopiert.
Nach dem Ablösen aller gemeinsamen Bögen kann die Universumszuordnung zu einem
anderen Universum geändert, aber nicht entfernt werden; die bestehenden
Währungs- und Kontenschutzregeln gelten weiterhin.

### Eigene Universumsbögen beantragen und freigeben

Ein aufgenommenes Kampagnenmitglied öffnet bei den Charakteren
**Neuen eigenen Universumsbogen beantragen**, füllt die Universumsvorlage aus
und reicht sie ein. Das ist auch ohne bereits vorhandenen Basisbogen möglich.
Der neue Bogen bleibt bis zur Freigabe ohne gültigen Stand.

Die Universumsleitung öffnet den Antrag unter **Universen → Universum öffnen →
Regelwerk & Basisbögen** und genehmigt oder verwirft ihn. Kampagnenleitung allein
genügt dafür nicht. Erst ein freigegebener eigener Basisbogen kann anschließend
für eine Kampagne beantragt oder durch deren Leitung übernommen werden.
Die beiden Freigaben gewähren keine Teilnahme an anderen Kampagnen.

### Eine unabhängige Kopie wieder verbinden

Unter **Kampagnenkontext → Mit dem aktuellen Basisbogen wieder verbinden**
zeigt die Vorschau abweichende Werte. Für jeden Konflikt eine Lösung wählen:
den Basiswert übernehmen oder bei Zahlen und Attributen den Kopiewert als
Kampagnenauflage erhalten. Ressourcen können als eigene Kampagnenwerte erhalten
bleiben. Andere abweichende Werte müssen ausdrücklich durch
den Basiswert ersetzt werden. Inventar und Ausrüstung bleiben erhalten.
Die Rückverbindung erfolgt nur nach Bestätigung, nie automatisch.

Bei kostenpflichtigen Abenteuerentscheidungen wird eine gemeinsame
Basisressource einmalig am Universumsbasisbogen verbraucht. Andere damit
verbundene Runden sehen denselben neuen Stand. Offene Basisanträge und veraltete
Verbrauchsvorschauen sperren den Vorgang; Wiederholen zahlt nicht nochmals.

Unter **Kampagnenkontext → Kampagnenauflagen bearbeiten** stellt die Leitung
für jede Ressource das Modell ein:

- **Grundstand übernehmen:** keine zusätzliche Ressourcenauflage.
- **Eigene Werte für diese Kampagne:** aktueller Wert und Maximum gehören
  ausschließlich zu diesem Kampagnenbogen. Verbrauch und Heilung ändern
  weder Basisbogen noch andere Runden.
- **Gemeinsamer Vorrat, eigenes Maximum:** bei gemeinsamem Basisbogen bleibt
  der aktuelle Vorrat gemeinsam; diese Kampagne kann sein Maximum begrenzen.
  Verbrauch und Heilung ändern den Basisbogen, aber nie über dieses Maximum hinaus.

Ein Maximum darf vorhandene Werte nicht abschneiden oder über dem
Basismaximum liegen. Ändert sich der Basisstand später unvereinbar, wird
der Konflikt ausdrücklich angezeigt. Die Leitung kann den betroffenen Bogen
weiter öffnen und das Maximum korrigieren oder eigene Werte wählen.
Beim unabhängigen Weiterführen werden Auflagen zu Grundwerten.
Universumsweite Mitgliedschaften bleiben ein gesondertes Ausbauziel.
Optionale Erfahrungs-/Stufenschwellen berechnen eine frei benannte numerische
Stufe aus dem Erfahrungsstand. Eine fehlende gemeinsame Basis erzeugt einen
sichtbaren Fehler statt eines veralteten Ersatzbogens.

### Später auf Englisch übersetzen

Die Textdomain heißt **`ps-pen-paper`**. Aus
[`languages/ps-pen-paper.pot`](../../languages/ps-pen-paper.pot) lässt sich etwa mit
Poedit ein englischer Katalog erstellen. Diesen als
`languages/ps-pen-paper-en_US.po` und die kompilierte
`languages/ps-pen-paper-en_US.mo` speichern; für britisches Englisch `en_GB`
verwenden. WordPress beziehungsweise ClassicPress wählt die Übersetzung anhand
der Website- oder Benutzersprache.

Noch wird kein fertiger englischer Katalog ausgeliefert. Nicht übersetzte
Plugintexte bleiben deutsch. Selbst verfasste Weltbeschreibungen, Regelbegriffe
und Spielinhalte werden nicht automatisch übersetzt.

### Als Spieler anmelden und einen Bogen erstellen

1. Ein Benutzerkonto beim Website-Betreiber erhalten oder dessen normale
   Registrierung verwenden, falls diese freigegeben ist. Das Plugin selbst
   bietet noch keine Kontoregistrierung an.
2. Im Spielbereich **Anmelden** wählen.
3. Den Kampagnenlink von der Spielleitung öffnen.
4. Falls angeboten, **Teilnahme beantragen** wählen und die Entscheidung abwarten.
   Sonst nimmt die Spielleitung dich persönlich auf.
5. Nach der Aufnahme die Runde unter **Kampagnen** öffnen.
6. **Ersten Charakter erstellen** beziehungsweise **Mein Bogen → Neuen Charakter
   erstellen** öffnen, den Bogen ausfüllen und speichern.
7. Wenn das Regelwerk es verlangt, die Freigabe durch die Spielleitung abwarten.

Eine offene Anfrage gewährt noch keinen Spiel- oder Chat-Zugang.
Die Aufnahme als Spieler gewährt keine Spielleiterrechte.

### Gäste, Vorschau und Beitrittsanfragen

Unter **Rundeneinstellungen → Zugang & Privatsphäre** entscheidet die Spielleitung:

- **Geschlossen:** keine Kampagnendaten für Gäste und Nichtmitglieder.
- **Titel und separaten Teaser freigeben:** nur diese zwei Angaben sind über den
  Kampagnenlink öffentlich sichtbar. Die interne Beschreibung wird nie übernommen.
- **Anfragen erlauben:** angemeldete Mitglieder dieser Website können bei
  freigegebener Vorschau eine Aufnahme beantragen.
- **Persönliche Aufnahme:** die Spielleitung fügt vorhandene Benutzer selbst hinzu.

![Zugangseinstellungen mit getrennter Vorschau und Aufnahmeentscheidung](../images/12-zugang.png)

Teilnehmerliste, Anwesenheit, Hintergrundbild, Bögen, Würfe, Protokoll und Chat
bleiben geschützt. Es gibt keine öffentliche Kampagnenübersicht; die Vorschau
wird über den weitergegebenen Link geöffnet. Unter **Beitrittsanfragen** nimmt
die Spielleitung Antragsteller als Spieler auf oder lehnt sie ab. Bereits offene
Anfragen lassen sich auch nach Schließen der Vorschau noch entscheiden.
Nach einer Ablehnung oder beendeten Teilnahme ist eine erneute automatische
Anfrage gesperrt; für eine spätere Aufnahme die Spielleitung kontaktieren.

Auch Anfrage, Annahme und Ablehnung werden nur für die Spielleitung protokolliert.
Antragsstatus, gegebenenfalls erteilte Spielerrolle und Protokolleintrag werden
als Einheit gespeichert. Scheitert die Speicherung einer Entscheidung,
bleibt die Anfrage offen; es wird weder unbemerkt eine Rolle vergeben noch
eine Ablehnung übernommen.
Der Antragsteller sieht weiterhin nur den eigenen Antragsstatus, nicht die
private Mitgliederhistorie.

Einladungen und die automatische Aufnahme in eine Netzwerk-Unterwebsite sind
noch nicht enthalten. Benutzer müssen dort bereits Mitglied sein.
**„Archiviert“ ist derzeit nur eine Kennzeichnung, keine Schreibsperre.**

**Praxishinweis zur Entwicklungswebsite:** Der normale Demo-Spielleiter wurde
beim Backend-Zugriff umgeleitet. Zugang, Beitrittsanfragen, Bilder und Farben
sind inzwischen direkt im Frontend erreichbar; Anträge, Freigaben und Würfe funktionieren
über den Frontend-Spielbereich auch für die normalen Demokonten.
Für selbstständige Spielleiter muss dieser Backend-Zugriff vor einem Einsatz
auf dieser Website geklärt werden. Nicht pauschal Administratorrechte vergeben.
