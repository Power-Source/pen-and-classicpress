# Universumsphysik: Formeln und Auslöser

[← Handbuchübersicht](../handbuch.md) · [Regeln und Charakterfelder](04-regeln-charakterfelder.md)

Im Universum unter **Universumsphysik** kann die Universumsleitung
Formeln speichern und mit Beispielwerten sowie Werten freigegebener
Universumsfiguren testen. Regeln mit einer Ergebnisbedingung und mehreren
Wirkungen lassen sich ausdrücklich aktivieren und nach Prüfung einer Vorschau
manuell auf Universumsbasisbögen ausführen. Gegenstandseigenschaften und
Zahlenwerte aus Bestiariumsvorlagen sind als Rechenquellen verfügbar.
Aktive Regeln können außerdem manuell auf Kampagnenfiguren und verbundene
Kampagnenbögen angewendet werden. Verbrauchbare Gegenstände können ausdrücklich
eine gespeicherte Regel auslösen. Vorbereitete NPC-Reaktionen in Solo- und
Gruppenabenteuern können eine dafür freigegebene Universumsregel auslösen.
Selbstständige NPC-Routinen und weitere automatische Auslöser fehlen noch.

## Physikregel bearbeiten

Eine **Physikregel** hat einen Namen, eine Beschreibung und einen eigenen
Ablauf. Ergänze Bausteine aus der Bibliothek per Klick oder Ziehen. Sie werden
von oben nach unten ausgeführt; Bedingungen besitzen Bereiche für „Wenn
erfüllt“ und „Sonst“. Gespeicherte Physikregeln können als Live-Verweis
hinzugefügt werden. Fehlende und zyklische Verweise werden abgewiesen.
Die Bausteine erscheinen als kompakte Liste: Zum Bearbeiten oder für die
bedingten Bereiche klappst du einen Eintrag auf. Ziehe Einträge an die
gewünschte Position; alternativ kannst du sie mit den Pfeilschaltflächen im
aufgeklappten Eintrag verschieben.

Mit **Variable speichern** kannst du den zuletzt ermittelten Wert benennen
und später als **Variable im Ablauf** wiederverwenden. Aufgerufene Physikregeln
teilen diese Variablen mit ihrem aufrufenden Ablauf. Sie gelten nur für
diesen Ablauf, verändern keine Figurenwerte und sind beim nächsten Lauf
nicht mehr vorhanden. Eine noch nicht gespeicherte Variable meldet einen
Fehler am betreffenden Baustein.

Die Bibliothek zeigt gespeicherte Physikregeln seitenweise. Suche nach Name,
Beschreibung oder Kennung und filtere nach globaler Geltung oder Auslöser.
Mit **Bearbeiten** öffnest du eine Regel; **Als Baustein hinzufügen** verweist
darauf im aktuellen Ablauf. Ihre Kennung kann auch als Wert eingefügt werden.
Beim Wechsel warnt der Browser vor ungespeicherten Änderungen.
Die bisherigen Einzelregeln stehen weiterhin getrennt darunter und werden
nicht automatisch in die neue Universumsphysik umgewandelt.

Werte und Wirkungsziele wählst du anhand ihrer Namen aus. Bei Figurenwerten
unterscheidet der Editor zwischen handelnder und betroffener Figur; welche
konkreten Figuren gemeint sind, wählst du für die Figurenvorschau darunter.
Eigenschaften und Tags von Gegenstandsvorlagen sowie Werte und Tags von
Bestiariumsvorlagen sind über deren Eintrags-Tags auswählbar. Die
Figurenvorschau liest die aktuellen Katalogwerte; ältere Verknüpfungen mit
lokaler ID müssen über den Namen des Eintrags neu ausgewählt werden.
Fehlende Verknüpfungen bleiben erhalten und werden zur Prüfung angezeigt.
In der Bausteinpalette findest du Berechnungen, Bestiarium, Gegenstände und
Tags in eigenen Reitern. Die Kataloge gruppieren Einträge nach Kategorien;
Eintrags-Tags, Kategorien und weitere Tags lassen sich als Werte oder
Ereignisprüfungen einfügen. Im Bestiarium werden auch vorhandene Stufen,
Eigenschaften und stufenberechnete Werte der Universumsvorlagen angezeigt.
Mit Eintrags-Tag können diese als Vorlagenquellen eingefügt werden. Ältere
Vorlagen ohne Eintrags-Tag zeigen ihre Werte und Tags trotzdem an; für eine
stabile Vorlagenquelle müssen sie erneut gespeichert werden.
Ist eine Quellenkennung oder ein Eigenschaftstext länger als 200 UTF-8-Bytes,
wird der Eintrag weiterhin angezeigt, aber nicht als Quelle angeboten.
Eigene Tags werden im Baustein gespeichert,
lösen aber noch keine Spielaktion aus. Kategorien werden derzeit über ihre
Bezeichnung geprüft, Einträge über ihr eindeutiges Tag.
Ist eine Universumswährung eingerichtet, zeigt der Reiter **Währung** deren
Kennung, Namen und Symbol als auswählbare Werte. Guthaben und Buchungen sind
noch nicht mit der Universumsphysik verbunden.

Die **Figurenvorschau** liest die Werte ausgewählter freigegebener
Universumsfiguren und prüft die Feld- und Ressourcenlimits. Alternativ
verwendet die Vorschau unter Beispielwerte eingegebene JSON-Testdaten.
Der Ablauf wird mit Ergebnissen und verständlichen Konfliktmeldungen
angezeigt. Bei Figurenwirkungen prüft die Vorschau auch verbundene
Kampagnenbögen auf passende Ressourcenlimits und Ausrüstung.
Beide Vorschauen verändern keine Spielstände. Für eine gespeicherte Physikregel kannst du
eine **verbindliche Vorschau vorbereiten** und anschließend ausdrücklich
übernehmen. Die ausgewählten Universumsfiguren werden gemeinsam geändert;
das Protokoll hält Regelfassungen, Würfel und Ablauf fest. Ändern sich
Regeln oder beteiligte Bögen vor der Übernahme, ist eine neue Vorschau nötig.
Vorbereitung und Übernahme laufen über eine geschützte Schnittstelle für die
Universumsleitung; Spielwerte werden dabei serverseitig gelesen.
Der Reiter **Spieler** bietet Bausteine für Zahlenfelder, Erfahrung und Stufe,
Ressourcenmaxima, Charaktername, vorhandenen Avatar, belegte Slots und
Gegenstände beziehungsweise deren Tags im Inventar. Unter **Vorschau mit
eigenem Spielcharakter** kann eine eigene aktive Teilnahme dieses Universums
ausgewählt werden. Die Vorschau liest den freigegebenen Charakterstand mit
Ausrüstungsboni aus der Runde; gemeinsame Basisbögen werden aufgelöst.
Name, Avatar, Ressourcenmaxima, Inventar- und Slotabfragen sind derzeit nur
in dieser Spielervorschau verfügbar, nicht in der Universumsfigurenvorschau.
Die Spielervorschau verändert keine Spielstände und unterstützt noch keine
Wirkungen, Regelaufrufe oder Ereignisse. Eine automatische Avataränderung nach
Stufe gibt es dort nicht.
Für die verbindliche Vorschau kannst du einen erwarteten Ergebnistyp wählen.
Stimmt der letzte Wert der Regelkette nicht dazu, wird keine Übernahme
vorbereitet. Diese Auswahl gilt nur für die aktuelle Vorschau; sie ist noch
keine gespeicherte Regel für Spielaktionen.
Die gleiche Figur kann noch nicht beide Rollen einnehmen;
Kampagnenfiguren und tatsächliche Ausrüstungs- oder NPC-Instanzen werden
bei der verbindlichen Universumsübernahme noch nicht automatisch aufgelöst.
Die Katalogwerte sind keine Simulation
einer ausgerüsteten Instanz. Automatische Auslöser für die neuen Physikregeln fehlen
noch; eine Vorschau bildet daher noch nicht alle Spieltischaktionen ab.
Erfahrung und Stufe sind als Figurenfelder lesbar, wenn sie im Regelwerk
vorhanden sind. Eine Erfahrungsänderung, die einen Stufenaufstieg auslöst,
kann die neue Physik noch nicht verbindlich durchführen; die Vorschau weist
solche zusätzlichen Figurenänderungen ab.
Die bisherigen Einzelregeln darunter bleiben für vorhandene Gegenstands-
und NPC-Verknüpfungen zuständig.

Bereits gespeicherte Container bleiben unter **Bisherige Regelcontainer
verwalten** zugänglich. Sie enthalten eine geordnete Liste von Regelverweisen
und einen erwarteten Ergebnistyp; ihre Testvorschau verändert keine
Spielstände. Sie sind noch nicht mit realen Spielaktionen, automatischen
globalen Regeln oder dem Spieltisch verbunden.

Für eine globale Regel füge im Hauptablauf den Baustein **Globale Regel**
hinzu, wähle **Global: Ja**, einen Auslöser und den Vorrang. „Wert schützen“
meldet widersprechende spätere Änderungen als kritischen Konflikt;
„Zuerst ausführen“ erlaubt sie. Globale Regeln laufen in der
Ereignis-Testvorschau vor der lokalen Physikregel, wenn ihr Auslöser zum Ereignis
passt. Unter **Beispielwerte** kannst du ein Beispielereignis einsetzen und
Tags oder Eigenschaften anpassen. Mehrere globale Regeln laufen dort nach
aufsteigender Kennung.

Der Auslöser **Physikregel manuell ausführen** aktiviert die globale Regel auch
bei der Figurenvorschau und der verbindlichen Figurenübernahme. Die
Vorschau zeigt zuerst alle passenden globalen Regeln und anschließend das
ausgewählte Physikregel; bei einem kritischen Konflikt wird nichts übernommen.
Der Beleg hält die verwendeten Fassungen und Würfe fest. Gegenstands- und
NPC-Aktionen sind noch nicht an globale V2-Regeln angeschlossen. Die
Beispielwertvorschau ohne Ereignis bleibt eine normale Regelvorschau.

Unter **System · Ereignis** steht der Baustein **Ereigniswert abfragen**.
Er kann unter anderem Gegenstandseigenschaften, Tags und Kategorien sowie
Ergebnis und Erfolg einer NPC-Reaktion lesen. Das Ergebnis steht den
folgenden Bausteinen zur Verfügung. Fehlt der benötigte Ereigniskontext
oder eine Eigenschaft, meldet die Vorschau den betroffenen Baustein.
Für die Beispielvorschau wird der Kontext unter **Beispielwerte** eingegeben;
die automatische Übergabe aus Gegenstands- und NPC-Aktionen fehlt noch.

Der Würfelbaustein unterstützt neben der Summe auch Würfelpool, höchsten
und niedrigsten Würfel. Die gewählte Mechanik muss im Regelwerk freigegeben
sein; dies gilt auch für ältere Würfelbausteine ohne ausdrücklich gewählte
Mechanik, die als Würfelsumme gelten. Frühere Belege bleiben prüfbar.
Im Baustein stehen die im Universum freigegebenen Würfel und Mechaniken zur
Auswahl. Bestehende, nicht mehr freigegebene Mechaniken bleiben sichtbar und
werden mit einem Hinweis gekennzeichnet. Zusammengesetzte Würfelausdrücke
können weiterhin direkt eingegeben werden.
Pool, höchster und niedrigster Würfel verwenden genau eine Würfelgruppe. Ein Pool zählt
Würfel ab der einstellbaren Erfolgsschwelle und erlaubt keinen Modifikator.
Würfe und ihre Auswertung werden für die Wiederholung eingefroren.

## Bisherige Einzelregeln

Die Übersicht **Vorhandene Physikregeln** zeigt kompakte Karten mit Beschreibung.
Suche, Status, Auslöser und Regelkategorie sowie Sortierung helfen bei der Auswahl;
je Seite erscheinen höchstens neun passende Karten. Über **Details und
Simulation** öffnest du die vollständige Beschreibung, den Editor und die
Simulation einer Regel. Ohne JavaScript sind alle Karten und ihre Details
weiterhin über die Links zugänglich. Über **Neue Physikregel hinzufügen**
öffnest du den bisherigen Einzelregel-Editor. Dort stehen Auslöser, Berechnung, Bedingung,
Wirkungen und Freigabe untereinander. Für einen Rechenschritt zuerst den Baustein wählen und mit
**+ Rechenschritt hinzufügen** ergänzen. Weitere Figurenwirkungen erscheinen
mit **+ Figurenwirkung hinzufügen**. Hinzugefügte Schritte und Wirkungen
können wieder entfernt werden. Jeder ausgefüllte Rechenschritt und jede
Wirkung kann einen Kommentar erhalten. Kommentare dienen der Dokumentation,
werden mit der Regelfassung gespeichert und exportiert und beeinflussen die
Berechnung nicht. Sie können auch in gespeicherten Regelfassungen und Belegen
enthalten sein; vertrauliche Informationen gehören nicht hinein.
Die Anzahl der Physikregeln ist nicht durch eine feste Plugin-Grenze
beschränkt; die Ressourcen und Sicherungsgrößen des Servers gelten weiterhin.
Ohne JavaScript erscheint
das gesamte Formular mit zusätzlichen leeren Zeilen. Die
Auswahl enthält derzeit nur tatsächlich angeschlossene Auslöser; etwa ein
automatischer Rettungswurf oder frei definierbare Engine-Ereignisse sind
noch nicht verfügbar. Frei verknüpfbare Zustände und mehrere wählbare
Textvarianten pro Regel sind ebenfalls noch nicht verfügbar.

Im Editor kannst du eine vorhandene **Regelkategorie** auswählen oder einen
neuen Namen eingeben. Die Kategorie wird mit der Regel gespeichert; die
Vorschlagsliste entsteht aus den Kategorien gespeicherter Regeln. Wird eine
Kategorie von keiner Regel mehr verwendet, entfällt sie aus der Vorschlagsliste.
Sie ist unabhängig vom Auslöser und beeinflusst die Ausführung nicht.

Die rechte Bausteinleiste bietet aufklappbare Kategorien und eine Suche.
Gespeicherte Regeln erscheinen dort nach Regelkategorie, aber noch deaktiviert:
Ihre Wiederverwendung als Live-Bausteine ist nicht angeschlossen.
Sie enthält numerische Charakterfelder nach Typ, erlaubte Würfel, Zahlenquellen
für Ausrüstung, verwendete Gegenstände und Bestiariumseinträge sowie Ausgabe
und Rechenzeichen. Für Gegenstände und Bestiarium muss der Name der benötigten
Eigenschaft im eingefügten Schritt eingegeben werden; die Leiste listet noch
keine einzelnen Katalogeinträge oder deren Eigenschaften auf. Die Quelle
„Verwendeter Gegenstand“ steht nur beim automatischen Gegenstandsgebrauch zur
Verfügung. Ein Klick
fügt einen Rechenschritt ein; bei Figurenwerten kann vorher zwischen
handelnder und betroffener Figur gewählt werden. Unter **System · Rechenzeichen** stehen Plus, Minus, Mal und
Geteilt durch als unveränderliche technische Rechenzeichen bereit. Ein Klick
fügt einen Schritt mit dem gewählten Rechenzeichen ein; anschließend wird sein
Wert oder seine Quelle gewählt. Das ersetzt keine universelle Tag-Engine.

## Text und Bausteine bearbeiten

Im bisherigen Einzelregel-Editor öffnet **Texteditor öffnen** eine JSON-Darstellung desselben
Entwurfs. Namen, Einstellungen, Berechnung, Bedingung, Wirkungen und die
Kommentare zu Rechenschritten und Wirkungen lassen sich dort ändern.
Alle Werte einschließlich Zahlen stehen in Anführungszeichen. Ein
mehrzeiliger Kommentar verwendet im Text `\n` für Zeilenumbrüche; im
Bausteinformular erscheint er wieder als normaler mehrzeiliger Text.

Während du einen Auswahlwert zwischen Anführungszeichen eingibst, erscheinen
passende Vorschläge aus den vorhandenen Auslösern, Figurenfeldern, Slots und
Systemauswahlen. Ein Klick fügt die technische Kennung ein. Das Prüfprotokoll
meldet Syntaxfehler, doppelte oder unbekannte Schlüssel, unbekannte Auswahlen
und verschiedene unzulässige Kombinationen. Frei eingegebene Variablen- und
Eigenschaftsnamen werden nicht gegen einen vollständigen Universumskatalog
geprüft; die benötigte Quelle muss bei der Ausführung tatsächlich vorhanden
sein.

Mit **Text in Bausteine übernehmen** werden gültige Textänderungen in das
Formular übertragen. Änderungen im Formular aktualisieren den Text. Solange
Textänderungen noch nicht übernommen sind, sind die Bausteine gesperrt;
**Text aus Bausteinen neu laden** verwirft diese Änderungen nach Rückfrage.
Beim Speichern wird offener Text zuerst übernommen und die Regel anschließend
wie bisher serverseitig geprüft. Weder der Texteditor noch das Speichern
führen die Regel aus. Der Text ist ein begrenztes Datenformat, kein
ausführbarer PHP- oder JavaScript-Code.

Berechnungsbausteine und Figurenwirkungen lassen sich aus der rechten Leiste
an eine Position im jeweiligen Bereich ziehen; per Klick werden sie ergänzt.
Auslöser und Ausgabe haben derzeit feste Bereiche. Rechenschritte und
Wirkungen können mit **Ziehen** oder den Schaltflächen **Nach oben** und
**Nach unten** innerhalb ihres jeweiligen Bereichs sortiert werden. Dabei
werden Ausgabetext-Platzhalter auf den verschobenen Baustein angepasst.
Die Ausführungsreihenfolge ändert sich entsprechend innerhalb der Berechnung
beziehungsweise der Wirkungen. Eine frei gemischte Abfolge dieser Bereiche
und eine Kombination eigener Regeln als verschachtelte Bausteine sind noch
nicht verfügbar.

Für eine Figurenwirkung können unter **Optionale feste Grenzen** eine Unter-
und/oder Obergrenze eingetragen werden. Die Wirkung begrenzt ihr Ergebnis
auf diese Werte; die regulären Grenzen des Charakterfelds bleiben zusätzlich
verbindlich. Die Grenzen gelten nur, wenn die Ergebnisbedingung der Regel
erfüllt ist. Es handelt sich noch nicht um frei kombinierbare, tagabhängige
Grenzbausteine oder eine globale Konfliktauflösung.
Eine Wirkungsuntergrenze oberhalb der Feldobergrenze oder eine
Wirkungsobergrenze unterhalb der Felduntergrenze wird beim Speichern als
kritischer Konflikt mit Korrekturhinweis angezeigt.
In der Seitenleiste fügt **System · Figurenwirkungen → Figurenwirkung mit
festen Grenzen** eine solche Wirkung hinzu. Wähle ihr Figurenfeld und trage
mindestens eine Grenze ein.

## Optionale Frontend-Nachricht

In der rechten Bausteinleiste fügt **Ausgabe → Frontend-Ausgabe** per Klick
oder Ziehen in den Regelaufbau einen optionalen Ausgabetext hinzu. Ohne
JavaScript ist der Baustein direkt im Formular sichtbar. Der Text und seine
Zielgruppe stehen unter **Status und Freigabe**: Gruppe, Spielleitung oder Besitzer der handelnden
beziehungsweise betroffenen Figur samt Spielleitung. Ohne Text entsteht keine
Nachricht. Bei automatischem Gegenstandsgebrauch und NPC-Reaktionen steht
derzeit nur die handelnde Figur zur Verfügung.

Die verfügbaren Platzhalter ergeben sich aus den ausgefüllten Bausteinen:
`{regel}` und `{ergebnis}`, für jeden Rechenschritt etwa `{schritt_1}` und
für jede Wirkung etwa `{wirkung_1_vorher}`, `{wirkung_1_nachher}` und
`{wirkung_1_aenderung}`. Die Nummer zählt nur ausgefüllte Bausteine.
Unbekannte oder nicht mehr vorhandene Platzhalter verhindern das Speichern.
Der Text ist Klartext, kein HTML und kein ausführbarer Code.

Nach bestätigter manueller Ausführung oder automatischer Ausführung erscheint
die Nachricht im Spielprotokoll und am Spieltisch bei den letzten Ereignissen.
Eine nicht erfüllte Bedingung zeigt für nicht angewendete Wirkungen
„nicht angewendet“, sofern deren Werte sichtbar wären. Geschützte Werte
erscheinen als „verborgen“: Figurenwerte sind nur für den jeweiligen Besitzer
und die Spielleitung sichtbar; Würfel zusätzlich nur entsprechend ihrer
Wurfsichtbarkeit. Gruppenmeldungen enthalten keine privaten Figuren- oder
NPC-Werte. Ein Gesamtergebnis bleibt verborgen, sobald eine seiner Quellen
geschützt ist. Variablen und NPC-Werte bleiben für Spieler vorsichtshalber
verborgen. Das gilt auch, wenn die Nachricht selbst für die Gruppe sichtbar
ist. Der fertige Text wird bei der Ausführung gespeichert und ändert sich
bei späteren Regeländerungen nicht.

## Figurenwirkungen

In der rechten Bausteinleiste unter **System · Figurenwirkungen** fügen
**Heilen** und **Angriff** eine Wirkung zur aktuellen Regel hinzu. Sie
addieren beziehungsweise subtrahieren das Berechnungsergebnis; wähle das
passende Figurenfeld und passe bei Bedarf Figur und Wert an. Speichern und
Aktivieren erfolgen ausdrücklich.
Für automatische Gegenstands- oder NPC-Auslöser muss die Wirkung auf die
handelnde Figur eingestellt und die Regel dem Inhalt zugeordnet werden.
Die Vorlagen verändern keine Gegenstände oder Bestiariumseinträge und legen
keine Zustände wie bewusstlos, tot oder defekt an. Feldgrenzen gelten weiterhin;
ein Wert wird nicht automatisch auf sein Maximum begrenzt.

## Globaler Geltungsbereich bisheriger Einzelregeln

Unter **System · Regelparameter** lässt sich der Baustein **Global: Ja oder
Nein** hinzufügen. Eine Regel mit **Ja** erscheint in der Übersicht unter
**Globale Physikregeln** und kann bisher nur als Entwurf gespeichert werden.
Bei diesen bisherigen Einzelregeln aktiviert der Baustein keine globale
Ausführung. Für den neuen Physikeditor gilt der oben beschriebene
separate globale Baustein.

## Auslöser verwalten

In der rechten Bausteinleiste wählt **System · Auslöservorgaben** eine
Auslöservorgabe direkt für die aktuelle Regel. Unter **Auslöser und
Basis-Tags verwalten** stehen bearbeitbare Vorlagen für
Gegenstandsgebrauch und NPC-Reaktionen bereit. Eigene Auslöser können dieselben
Ereignisse mit Tags und einem optionalen Zahlenvergleich kombinieren. Die
Liste **Alle Tags** verlangt jeden eingetragenen Begriff; bei **Mindestens
eines dieser Tags** genügt einer der Begriffe, und **Keines dieser Tags**
schließt Treffer aus. Die drei Listen gelten gleichzeitig; leere Listen
schränken nicht ein. Neben den Ereignis-Tags werden die
Schlagwörter des verwendeten Gegenstands beziehungsweise der NPC-Vorlage
berücksichtigt. In der Tag-Leiste wählst du zuerst die Zielliste; ein Klick
fügt den vorhandenen Begriff dort ein;
eigene Begriffe können direkt eingetragen werden.

Unter **Basis-Tags der Ereignisse bearbeiten** lassen sich die Tags der
angeschlossenen Ereignisse ergänzen, ändern oder entfernen. Bei einer
NPC-Reaktion kommen die Tags für Erfolg beziehungsweise Misserfolg zu den
Tags der Reaktion hinzu. Änderungen gelten für neu ausgewählte
Auslöserfassungen; vorhandene Regelfassungen behalten ihre bisherigen
Ereignis-Tags. Ältere Fassungen ohne eigene Tagliste verwenden weiterhin
die ursprünglichen Basis-Tags.

Die Ereignisauswahl und Rechenzeichen besitzen feste technische Kennungen,
die das Plugin serverseitig auswertet. Die bearbeitbaren Ereignis-Tags und
Universumsschlagwörter sind dagegen Filterbegriffe: Ein frei eingetragenes
Tag erzeugt keine neue Pluginfunktion. Ereignisse für Runde oder Zug sind
noch nicht allgemein als Physikauslöser angeschlossen.
Beim Gegenstandsgebrauch und bei NPC-Reaktionen prüft die Spielmechanik vor
der Tagprüfung auch die feste Ereigniskennung. Eine NPC-Reaktion kann dabei
eine allgemeine Reaktionsregel oder eine zum tatsächlichen Ergebnis passende
Erfolgs- beziehungsweise Misserfolgsregel auslösen.

Ein Auslöser kann zusätzlich auf eine **Hauptart** eingeschränkt werden.
Für Bestiariumsreaktionen stehen die festen Kennungen `npc` (NPC), `enemy`
(Gegner) und `playable` (spielbare Vorlage) zur Verfügung. Beim
Gegenstandsgebrauch wird die technische Gegenstandsart geprüft, beispielsweise
`tool` oder `supply`. Diese Prüfung verwendet die tatsächlich gespeicherte
Art, nicht einen frei veränderbaren Tag mit gleichem Namen. Ohne Angabe
gelten weiterhin alle Arten; ältere Auslöser bleiben unverändert.

Zusätzlich können **erforderliche Katalogkategorien** eingetragen werden,
beispielsweise „Pflanzen“ oder „Bosse“. Alle eingetragenen Kategorien
müssen dem Gegenstand beziehungsweise Bestiariumseintrag zugewiesen sein.
Die Kategorien werden unabhängig von den freien Schlagwörtern geprüft und
können von mehreren Einträgen gemeinsam verwendet werden. Die Tag-Leiste
zeigt die im Universum konfigurierten Kategorien; zum Einfügen zunächst
„Erforderliche Katalogkategorien“ als Ziel wählen. Bei vorbereiteten
NPC-Reaktionen werden die Kategorien mit dem Reaktionsstand eingefroren.

Mit **Bestimmter Katalogeintrag** kann ein Auslöser auf eine einzelne
Gegenstands- oder Bestiariumsvorlage eingeschränkt werden. Neue Vorlagen
erhalten dafür ein unveränderliches Eintrags-Tag. Es bleibt bei einer
Umbenennung erhalten und wird bei neuen Gegenstandsexemplaren beziehungsweise
vorbereiteten NPC-Reaktionen mit deren Stand gespeichert. Ein Export oder eine
Wiederherstellung übernimmt das Tag mit dem gespeicherten Inhalt. Eine
Universumskopie mit mehrfach vergebenem Eintrags-Tag wird beim Import
abgelehnt. Eine Begegnungsfigur, deren Herkunft bereits im Universumskatalog
steht, kann nicht als zweiter Eintrag mit derselben Identität angeboten werden.

Ältere Vorlagen erhalten ihr Tag beim nächsten Speichern; bereits ausgegebene
Exemplare und ältere vorbereitete Reaktionen werden nicht nachträglich
verändert. Bei einem Gegenstandsexemplar ohne Tag versucht die Ausführung,
seine Vorlage anhand der gespeicherten Herkunft eindeutig zu finden. Auch
Herkunftskennungen aus einer Wiederherstellung werden berücksichtigt. Das
gefundene Tag wird für die Prüfung und den Beleg verwendet. Fehlt die Vorlage
oder ihr Tag, oder ist die Herkunft mehrdeutig, wird die Aktion mit einer
Fehlermeldung abgebrochen. Ältere NPC-Reaktionen enthalten teilweise keine
eindeutige Herkunft; sie müssen in diesem Fall erneut vorbereitet werden.
Die Auswahl beschränkt nur den ausdrücklich zugeordneten Gegenstandsgebrauch
oder die NPC-Reaktion; sie aktiviert keine universelle Ereignisautomatik.

Beim Gegenstandsgebrauch vergleicht der Auslöser eine benannte ganzzahlige
Eigenschaft des verwendeten Gegenstands. Bei NPC-Reaktionen vergleicht er
das Reaktionsergebnis. Fehlt ein benötigter Gegenstandswert, wird die
gesamte Aktion abgebrochen. Trifft eine Tag- oder Wertbedingung nicht zu,
bleibt die Physikwirkung aus; ein verwendeter Gegenstand wird dennoch
verbraucht. Neue Belege halten bei einer ausgelassenen Physikwirkung die
geprüfte Regelfassung und den Filterkontext für die Validierung fest; ältere
Belege bleiben lesbar.

Eine Regel speichert die gewählte Auslöserfassung. Bearbeitungen an einer
Auslöservorlage ändern bestehende Regel- und Inhaltssnapshots nicht
nachträglich. Um eine neue Fassung zu verwenden, wähle den Auslöser erneut
in der Regel und ordne anschließend die aktualisierte Regel dem Gegenstand
oder der NPC-Reaktion zu.

## Eine Formel erstellen

1. **Neue Physikregel hinzufügen** öffnen, Namen und Beschreibung eingeben und bei Bedarf den
   universumsweiten Auslöser und die Sichtbarkeit der Physikwürfe wählen.
2. Für jeden Rechenschritt Plus, Minus, Mal oder Geteilt durch und die Art auswählen:
   **Zahl**, **Variable**, **Würfel**, einen Figurenwert oder eine
   Gegenstandseigenschaft aus der Ausrüstung der handelnden oder betroffenen
   Figur, eine Eigenschaft des verwendeten Gegenstands oder einen Zahlenwert
   aus dem Bestiarium.
   Die Rechnung beginnt bei null und führt die Schritte von oben nach unten
   aus. Für jede Division wird die Rundung einzeln gewählt: abrunden,
   aufrunden oder zur nächsten ganzen Zahl; halbe Werte werden von null weg
   gerundet. Division durch null bricht die Berechnung ohne Änderung ab.
3. Eine ganze Zahl, einen Variablennamen oder einen Würfelausdruck wie `W6`
   eintragen. Für einen Figurenwert stattdessen das Charakterfeld auswählen.
   Für eine Gegenstandseigenschaft den Ausrüstungsslot auswählen und den
   Namen der Eigenschaft exakt eintragen. Für den verwendeten Gegenstand ist
   kein Slot nötig. Für Bestiariumswerte den Namen des Zahlenwerts exakt eintragen.
   Leere Zahl-, Variablen- und Würfelschritte werden nicht gespeichert.
4. **Regel speichern** wählen. Über **Formel bearbeiten** können
   weitere Schritte ergänzt oder bestehende verändert werden.

   Bei einer Figurenwirkung können Werte auch prozentual addiert oder abgezogen
   werden. Pro Wirkung wählst du den aktuellen Wert unmittelbar vor dieser
   Wirkung oder den Maximalwert als Grundlage. Bei Ressourcen ist der
   Maximalwert das Maximum der Figur; bei anderen Zahlenfeldern die obere
   Feldgrenze. Mehrere Wirkungen werden der Reihe nach berechnet. Die
   prozentuale **Änderung** wird wahlweise abgerundet, aufgerundet oder zur
   nächsten ganzen Zahl gerundet; halbe Werte werden dabei von null weg
   gerundet. Beispiel: 25 Prozent von 5 abziehen ergibt eine Änderung von
   −1,25; abgerundet sind das −2, aufgerundet −1. Bei 100 Prozent Abzug vom
   aktuellen Wert wird dieser null, sofern die Feldgrenzen das zulassen.
   Diese Wirkungen ändern den gespeicherten Wert dauerhaft; sie legen selbst
   keinen Zustand an. Eine bereits konfigurierte Zustandsschwelle kann auf
   den neuen Ressourcenwert reagieren und beispielsweise Aktionen sperren.

Fehlende Pflichtangaben werden direkt am Feld angezeigt. Wenn das Speichern
serverseitig abgelehnt wird, zeigt der Editor mit JavaScript die Fehlermeldung
in einem Dialog und behält die Eingaben. Ohne JavaScript erscheint die
reguläre Fehlerseite. Bei einer unterbrochenen Verbindung vor einem erneuten
Versuch prüfen, ob die Regel bereits gespeichert wurde. Dasselbe gilt beim
Speichern von Auslösern und Basis-Tags. Erkannte Feldfehler, etwa ein
doppeltes Tag oder eine fehlende Gegenstandseigenschaft, werden zusätzlich
am betreffenden Feld mit einem Korrekturhinweis markiert.

Mit **Universumsweiter Auslöser** legt die Universumsleitung fest, ob eine
zugeordnete Regel beim Gegenstandsverbrauch oder bei einer NPC-Reaktion
ausgeführt werden soll. Bei NPC-Reaktionen kann sie zwischen jeder Reaktion,
Erfolg und Misserfolg wählen. Zusätzlich bestimmt die Ergebnisbedingung der
Formel, ob ihre Wirkungen eintreten. Der Auslöser allein verändert bestehende
Abenteuer und Gegenstände nicht: Die Regelfassung muss dem jeweiligen Inhalt
ausdrücklich zugeordnet und die Regel aktiviert sein.

Für Würfe kann pro Regel **Gruppe**, **privat** oder **nur Spielleitung**
gewählt werden. Die Sichtbarkeit muss bei der Ausführung im jeweiligen
Universums- beziehungsweise Kampagnenregelwerk erlaubt sein; andernfalls wird
die gesamte Aktion mit einer Fehlermeldung abgebrochen. Im Kampagnenprotokoll sehen bei privaten Würfen die ausführende
Person, die betroffene Figurenbesitzerin beziehungsweise der Figurenbesitzer
und die Spielleitung die Würfelergebnisse. Bei manuellen Regeln mit mehreren
Figuren gilt die gewählte Zielfigur als betroffen, sonst die handelnde Figur.
Das vollständige interne Physikprotokoll bleibt der Leitung vorbehalten;
der zusätzliche Würfelbeleg enthält keine Figuren- oder Gegenstandsquellen.
In Gegenstands- und Abenteuerbelegen werden verborgene Würfelergebnisse und
Rechenwege ausgeblendet. Eingetretene Figurenänderungen bleiben sichtbar und
können deshalb Rückschlüsse ermöglichen. Auf Universumsebene ist das Protokoll
weiterhin nur für die Universumsleitung zugänglich.
Ältere Regeln ohne diese Einstellung behalten ihre bisherige Darstellung.

Die Formel wird von oben nach unten berechnet, ohne Punkt-vor-Strich-Regel:
`Plus 2`, `Mal 3`, `Plus 1` ergibt 7. Für Rechenschritte und Wirkungen gibt
es keine feste Anzahlgrenze. Insgesamt sind 100 Würfel erlaubt; außerdem
gelten die Größen- und Speichergrenzen des Servers. Die Textansicht
verarbeitet höchstens 131.072 Zeichen. Jeder Zwischenwert muss zwischen
−1000000 und 1000000 liegen. Die Würfelnotation folgt den bestehenden
[Würfelregeln](06-wuerfeln.md); beim Test sind nur Würfel erlaubt, die im
Universumsregelwerk freigegeben sind.

## Mit Beispielwerten testen

Bei jeder Variablen einen ganzzahligen Beispielwert eingeben und
für Figurenwerte jeweils eine freigegebene Figur dieses Universums auswählen.
Bei Ressourcen wird der aktuelle Wert verwendet. Angelegte Ausrüstung und
aktive Zustände fließen über den bestehenden effektiven Charakterwert ein.
Ein fehlendes oder geändertes Feld führt zu einem Fehler statt zu einem
Ersatzwert; in diesem Fall die Formel bearbeiten und ein gültiges Feld wählen.
Eine Gegenstandseigenschaft muss beim angelegten Gegenstand als ganze Zahl
hinterlegt sein, etwa `Waffenwert | 4`. Verwendet wird der freigegebene
Inventarstand, nicht eine später geänderte Katalogvorlage. Fehlt der Slot,
Gegenstand oder Wert, wird die Berechnung abgelehnt. Wird die Ausrüstung
zwischen Vorschau und Bestätigung verändert, muss neu geprüft werden.
Für die Eigenschaft des verwendeten Gegenstands wird in der Vorschau ein
Beispielwert eingegeben. Diese Vorschau kann nicht verbindlich ausgeführt
werden; der echte Wert wird erst beim Verwenden eines zugeordneten Exemplars
gelesen.
Für Bestiariumswerte wählst du beim Test eine freigegebene Universumsvorlage.
Ihre Stufenentwicklung wird berücksichtigt. Fehlt der benannte Wert oder
wird die Vorlage vor der Bestätigung verändert, muss neu geprüft werden.
Die Bestiariumsvorlage selbst wird dabei nicht verändert.

Optional kannst du eine Bedingung für das Gesamtergebnis und bis zu zehn
Wirkungen festlegen. Jede Wirkung addiert oder subtrahiert wahlweise das
Formelergebnis oder einen eigenen festen Wert auf einem Zahlen-, Attribut-
oder Ressourcenfeld der handelnden oder betroffenen Figur. Bei Ressourcen
betrifft dies den aktuellen Wert.
Die Wirkungen werden in der angegebenen Reihenfolge auf dem freigegebenen
Basisstand simuliert; derselbe Charakter kann beide Rollen übernehmen. Die
Vorschau berücksichtigt Feldgrenzen und prüft den resultierenden Charakterbogen
sowie die vorhandene Ausrüstung.
Wirkungen, die zusätzlich abgeleitete Werte wie eine Stufe ändern würden,
werden derzeit mit einer Fehlermeldung abgelehnt. Die Vorschau verändert
keine Werte.

## Gegenstände mit Universumsphysik

Im Gegenstandseditor unter **Ausrüstung oder konfigurierbarer Verbrauch** eine
Verbrauchsvoraussetzung und unter **Universumsphysik bei Verbrauch** eine aktive
Regel auswählen. Die Regel darf Zahlen, Würfel, Werte und angelegte Gegenstände
der handelnden Figur sowie Eigenschaften des verwendeten Gegenstands verwenden
und nur diese Figur verändern. Variablen,
Bestiariumsquellen und andere Zielfiguren sind für diesen Auslöser noch nicht
verfügbar. Einfache Wirkungen und Ergebnisbereiche müssen leer und die
Wirkungsdauer dauerhaft sein.

Beispiel: Hinterlege beim Gegenstand die Eigenschaft `Stufe | 2`. Eine
wiederverwendbare Regel mit `Plus: Eigenschaft des verwendeten Gegenstands`
und dem Namen `Stufe`, gefolgt von `Mal: Zahl 3`, ergibt 6. Eine Wirkung
addiert dieses Ergebnis zum gewünschten Attribut. Ein anderes Exemplar mit
`Stufe | 1` ergibt 3. „Stufe“ ist hier eine frei benannte Eigenschaft,
kein eigenes typisiertes Itemlevel. Fehlende, nicht ganzzahlige oder außerhalb
von −1000000 bis 1000000 liegende Werte verhindern die gesamte Verwendung.

Der Gegenstand speichert die gewählte Regelfassung. Änderungen an der
Universumsregel oder am Katalog verändern bereits ausgegebene Exemplare nicht;
im Editor kann eine neuere Fassung ausdrücklich gewählt werden. Eine
SL-Freigabe oder eine ausgesetzte Runde wird weiterhin vor der Ausführung
abgewartet. Bei erlaubter Profilverwendung gelten die vorhandenen Profilregeln.
Bei erfolgreicher Verwendung werden Rechenweg, Würfel und Wirkungen im
Gegenstandsergebnis und im Leitungsprotokoll gespeichert; ihre Anzeige folgt
der gewählten Würfelsichtbarkeit. Ist die
Ergebnisbedingung der Physikregel nicht erfüllt, wird der Gegenstand dennoch
verbraucht, aber keine Physikwirkung angewendet.

Verbrauch, Charakteränderungen und Protokolleinträge bilden eine Transaktion.
Fehlende Quellen, Grenzen, offene Anträge oder unzulässige gemeinsame
Kampagnenbögen verhindern den gesamten Vorgang. Ein abgeschlossenes Exemplar
kann nicht erneut verwendet werden. Die Auswahl ist nur der Universumsleitung
zugänglich; eine reine Kampagnenleitung kann keine Regel eigenmächtig für einen
neuen Kataloggegenstand hinterlegen.

## Aktive Regeln manuell ausführen

Eine Formel mit mindestens einer Wirkung kann im Editor ausdrücklich auf
**Aktive Regel** gesetzt werden. Wähle die beteiligten
freigegebenen Universumsfiguren und teste die Formel. Ist die Bedingung
erfüllt, zeigt die Vorschau alle Wirkungen und **Wirkungen verbindlich
ausführen** an. Erst diese Bestätigung verändert die Basisbögen; ein
gewürfeltes Ergebnis wird dabei nicht erneut gewürfelt.

Alle Wirkungen werden gemeinsam gespeichert oder vollständig verworfen.
Eine abgelaufene Vorschau, geänderte Werte oder Regeln und offene
Charakteranträge verhindern die Ausführung. Wiederholte Bestätigungen
übernehmen die Wirkungen nicht doppelt. Gemeinsame Kampagnenbögen übernehmen
Änderungen ihres Basisbogens, soweit keine kampagneneigenen Auflagen gelten.
Die Vorschau nennt die Anzahl verbundener Bögen. Werden diese oder ihre
Regeln vor der Bestätigung verändert, ist eine neue Vorschau erforderlich.
Überschreitet die Änderung beispielsweise ein Kampagnenmaximum oder verletzt
sie die Ausrüstungsvorgaben eines verbundenen Bogens, wird die gesamte
Ausführung abgelehnt. Die Universumsleitung findet den Rechenweg, Würfel und
Wirkungen im Universumsprotokoll; die betroffenen Charakteränderungen werden
zusätzlich einzeln protokolliert.

### In einer Kampagne

Wer sowohl das zugeordnete Universum als auch die Kampagne leitet, findet
aktive Regeln unter **Universumsphysik** in der Kampagnenvorbereitung.
Universums- und Kampagnenregelwerk müssen dieselbe Charakterfeldstruktur
verwenden. Wähle die beteiligten Kampagnenbögen, prüfe die Vorschau und
bestätige die Änderungen. Bei verbundenen Bögen werden Zahlen- und
Attributwirkungen als Kampagnenauflagen gespeichert. Lokale Ressourcen
ändern nur ihren kampagneneigenen aktuellen Wert. Gemeinsame Ressourcen
ändern dagegen den Universumsbasisbogen und damit auch andere gemeinsame
Bögen ohne lokale Auflage. Diese Bögen werden vor dem Speichern geprüft:
Würde beispielsweise ein anderes Kampagnenmaximum überschritten, wird die
gesamte Ausführung verworfen. Unabhängige Kopien ändern ihren Basisbogen
nicht. Zwei verschiedene Bögen desselben Basisbogens können nicht zugleich
an einer Ausführung beteiligt sein. Das Ergebnis und die Wirkungen stehen im
Kampagnenprotokoll. Eine Kampagnenleitung ohne Zugriff auf das Universum kann
die Regeln hier derzeit nicht ausführen.

**Simulation mit Beispielwerten öffnen** zeigt in einem Popup jeden Schritt, die einzelnen
Würfelergebnisse und das Gesamtergebnis. Gleich benannte Variablen verwenden
denselben Wert. Die Vorschau ist fünf Minuten verfügbar, ändert keine
Spieldaten und wird bei erneutem Test neu gewürfelt. Getestet wird die
gespeicherte Fassung; Änderungen im Editor zuerst speichern. Eine angebotene
verbindliche Ausführung muss zusätzlich ausdrücklich bestätigt werden.

Ein mögliches Beispiel ist `W6 + Waffenwert + Geschick − Schutzwert`.
Waffen- oder Schutzwerte können aus einem ausgewählten Ausrüstungsslot
stammen. Kategoriefilter, selbstständige NPC-Routinen und veränderbare
Bestiariumsfiguren als Ziel von Wirkungen fehlen noch.

## NPC-Reaktionen in Abenteuern

Die Universumsleitung erstellt eine aktive Regel mit einem NPC-Auslöser.
Die Kampagnenleitung kann diese bei einer vorbereiteten NPC-Reaktion einer
Abenteuerentscheidung auswählen und den NPC-Namen und höchstens einen
Zahlenwert ausdrücklich freigeben. Ein in der Formel verwendeter
Bestiariumswert muss genau diesem ausgewählten Wert entsprechen. Die Regel
kann außerdem Zahlen, Würfel, Werte und Ausrüstung der ausführenden
Spielerfigur verwenden und nur diese Figur verändern. Andere Zielpersonen,
weitere NPC-Werte und freie Variablen werden für diesen Auslöser nicht
unterstützt.

Der im Universum gewählte Auslöser bestimmt, ob bei jeder NPC-Reaktion,
nur bei Erfolg oder nur bei Misserfolg der NPC-Probe gewürfelt wird. Die
Regel und der freigegebene NPC-Wert werden als feste Fassung im Abenteuer
gespeichert; laufende Veröffentlichungen ändern sich nicht nachträglich.
Die Reaktion folgt der Spielerentscheidung. Kosten, Physikwirkungen,
Protokoll und Abenteuerfortschritt werden zusammen gespeichert oder
vollständig zurückgerollt. Der Rechenweg und die Wirkungen stehen im
Reaktionsbeleg; fehlende Quellen oder unzulässige Werte verhindern die
Aktion. Dies ist eine vorbereitete Reaktion, keine eigenständige NPC-Routine.
