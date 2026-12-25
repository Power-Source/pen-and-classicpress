# 12. Szenen und Kartentisch

[← Handbuchübersicht](../handbuch.md) · [← Probleme und Grenzen](11-probleme-grenzen.md) · [Spielleitermappe, Kapitel und Handouts →](13-kapitel-handouts.md)

## Auf dieser Seite

- [Ein Abenteuer am Tisch leiten](#ein-abenteuer-am-tisch-leiten)
- [Probespiel: Von Dock 3 zur Morgenröte](#probespiel-von-dock-3-zur-morgenröte)
- [Als Spielleitung vorbereiten](#als-spielleitung-vorbereiten)
- [Bewusst freigeben und anzeigen](#bewusst-freigeben-und-anzeigen)
- [Gemeinsam auf der Karte spielen](#gemeinsam-auf-der-karte-spielen)
- [Bildschutz und Aufbewahrung](#bildschutz-und-aufbewahrung)
- [Zu den Abbildungen](#zu-den-abbildungen)

### Ein Abenteuer am Tisch leiten

Seit **0.15.0** öffnet **Abenteuer & Szenen** zuerst den privaten Abenteuerplan:

1. Kapitel erscheinen mit der in der Spielleitermappe festgelegten Szenenfolge.
   Nicht zugeordnete Szenen stehen gesondert darunter.
2. **Jetzt am Tisch** markiert die aktive freigegebene Szene. Die folgende Szene
   ist als **Nächste Szene im Kapitel** gekennzeichnet. Die Reihenfolge zwingt
   keinen Lösungsweg auf: Die Spielleitung entscheidet selbst, wohin es geht.
3. **Vorbereiten / Vorschau / Freigabe** öffnet den Szeneneditor. Der Plan ist
   beim Bearbeiten eines gespeicherten Entwurfs zunächst eingeklappt.
4. **Am Tisch anzeigen** wechselt zur bereits freigegebenen Fassung und führt
   zurück zum Plan. Ein privater Entwurf bietet diese Schaltfläche nicht.
   Ein Hinweis kennzeichnet Abweichungen zwischen Entwurf und Spielstand;
   auch bewegte Marker können solche Abweichungen verursachen.
5. Unter **Aktuelle Szene leiten** stehen die gespeicherten Geheimnisse und
   direkt mit dieser Szene verknüpfte Personen, Orte, Notizen und Handouts.
   Alles in diesem Bereich bleibt ausschließlich für die Spielleitung sichtbar.
6. Einen noch privaten Hinweis aufklappen, die Freigabe ausdrücklich bestätigen
   und **Handout auf den Tisch legen** wählen. Nur Titel, Text und optionales
   Bild werden übernommen, niemals die geheimen Ergänzungen. Die Gruppe findet
   den Hinweis danach unter **Handouts**. Änderungen und Rücknahmen bereits
   veröffentlichter Handouts erfolgen weiterhin in der Spielleitermappe.

![Privater Abenteuerplan der Nebelhafen-Demo mit aktiver Szene, privatem Folgeentwurf und verknüpftem Handout](../images/23-abenteuerplan.png)

*Die Kapitelreihenfolge ist eine Orientierung für die Spielleitung, kein
automatischer Questablauf. Plan, Entwurfstitel und Geheimnisse erscheinen
nicht in der Spieleransicht.*

Der Plan zeigt den Stand beim Laden. Wenn eine weitere Spielleitung etwas
ändert, **Abenteuerplan und Notizen neu laden** verwenden. Die Spielerszene
aktualisiert sich weiterhin wie im Abschnitt zum Kartentisch beschrieben.

### Probespiel: Von Dock 3 zur Morgenröte

Die bestehende Nebelhafen-Demo steht jetzt in **Die Laterne an Dock 3**.
Die Spielleitung hat die **Bordkarte für Kiste 17** ausdrücklich freigegeben;
Mara und Jorin sehen sie zusammen mit dem bisherigen Brief unter **Handouts**.
**An Bord der Morgenröte** ist die nächste Szene im Kapitel, bleibt aber
ein privater Entwurf ohne Schaltfläche zum Anzeigen am Tisch.

![Spieleransicht mit dem bisherigen Brief und der neu freigegebenen Bordkarte](../images/24-bordkarte.png)

*Die geheimen Ergänzungen aus der Spielleitungsansicht fehlen hier vollständig.
Der Hinweis legt keine automatische Verladung, Abreise oder Probe fest.*

Für diese Fortsetzung wurde kein neuer Wurf benötigt. Maras bereits
gespeicherte Probe 13 bleibt der Ausgangspunkt; Charaktere, Ausrüstung
und Regeln wurden nicht verändert.

### Als Spielleitung vorbereiten

1. Im Spielbereich **Abenteuer & Szenen** öffnen. Im Backend befindet sich derselbe
   Editor in der Kampagnenverwaltung.
2. Unter **Neue Szene** Titel und freizugebenden Text eintragen.
3. **Geheimnisse – nur Spielleitung** getrennt ausfüllen. Dieses Feld erscheint
   weder in der Spielervorschau noch in den Kartenantworten für Spieler.
   Für eine reine Erzählszene direkt zu Schritt 7 gehen: Neue Szenen beginnen
   ohne Raster; ohne Bild und Marker wird keine leere Kartenfläche angezeigt.
   Die folgenden Kartenfelder liegen unter **Optionale Karte und Figurenmarker**.
4. Optional ein PNG-, JPEG- oder WebP-Kartenbild hochladen: höchstens 2 MiB und
   3000 × 3000 Pixel. Ohne Bild ist eine neutrale Kartenfläche möglich.
5. **Quadratraster** auf 10–500 Bildpixel setzen; **0** bedeutet ohne Raster
   und ohne Einrasten.
6. Über **Marker hinzufügen** bis zu 30 Figuren oder Gegenstände anlegen:
   sichtbarer Name, Typ, Farbe, Bewegungsberechtigter und Startposition.
   X und Y sind Prozentwerte von 0 bis 100; 50 bedeutet die Kartenmitte.
7. **Entwurf speichern** und **Gespeicherten Entwurf als Spieler ansehen** öffnen.
   Diese private Inhaltsvorschau ist ohne Figurensteuerung und zeigt nur den
   gespeicherten Stand, nicht ungespeicherte Eingaben.

![Szenenvorbereitung mit privater Inhaltsvorschau und getrennten Geheimnissen](../images/15-szenenvorbereitung.png)

*Die schematische Prüfkarte ist ein Beispiel, kein mitgeliefertes Spielsystem.*

### Bewusst freigeben und anzeigen

1. Das Bestätigungsfeld lesen und **Gespeicherten Entwurf freigeben** wählen.
   Das veröffentlicht noch keine andere Szene am Tisch.
2. **Freigegebene Szene am Tisch anzeigen** wechselt die gemeinsame Ansicht.
3. Neue Änderungen zunächst wieder als Entwurf speichern. Der bisherige
   veröffentlichte Stand bleibt sichtbar, bis du erneut freigibst.
4. **Freigabe zurücknehmen** sperrt weitere Spielerabrufe dieser Szene und ihres
   Bildes. Die Spielansicht kehrt nach der nächsten Aktualisierung zur Einleitung
   zurück. **Zur Rundeneinleitung wechseln** lässt sich auch unabhängig davon nutzen.

**Wichtig:** Am Tisch hinzugefügte Figuren und ihre Bewegungen werden auch im
gespeicherten Entwurf nachgeführt. Andere vorbereitete Änderungen bleiben bis
zur erneuten Freigabe privat. Jede Bewegung erhöht die Szenenrevision. War ein Bearbeitungsformular bereits
offen, kann sein Speichern deshalb eine Aktualisierung verlangen; fremde Änderungen
werden nicht still überschrieben.

### Gemeinsam auf der Karte spielen

- **Größer**, **Kleiner** und **Gesamt** steuern den Ausschnitt. Die Karte lässt sich
  ziehen; Mausrad oder zwei Finger verändern den Zoom.
- Eine zugewiesene Figur wählen und ihr Ziel antippen oder die Figur ziehen.
  Alternativ **Position** öffnen und X/Y eingeben.
  Per Tastatur lässt sich der Figurenmarker mit Eingabe oder Leertaste auswählen;
  danach sind die Positionsfelder fokussiert.
- Die Spielleitung bewegt alle Marker. Spieler bewegen ausschließlich ihre
  ausdrücklich zugewiesenen Marker, nicht automatisch jede Spielerfigur.
- Über **Figuren & Gegenstände** setzt die Spielleitung aktive Spielfiguren und angelegte
  NPCs der Runde auf die Karte: Figur anklicken und auf die Karte klicken oder
  direkt auf die Karte ziehen. Alternativ lässt sich eine gewählte Figur in
  die Kartenmitte setzen und anschließend über **Position** bewegen. Jede
  dieser Figuren ist mit ihrem tatsächlichen Datensatz verknüpft. Die Marker
  zeigen verfügbare Bilder aus dem Bestiarium oder Gegenstandskatalog.
  Spielerporträts erscheinen nur nach ausdrücklicher Freigabe. Ohne verfügbares
  Bild bleibt der Anfangsbuchstabe sichtbar.
- Aus demselben Menü kann die Spielleitung eine Gegenstandsvorlage auswählen
  und ein eigenständiges Exemplar auf die Karte setzen. Nach Auswahl des
  Exemplars zeigt **Objekt** seine Eigenschaften und die vorhandenen
  Behälterslots. In freie Slots können passende Gegenstände aus dem Katalog
  eingelegt und Eigenschaften geändert werden. Verschachtelte Slots bleiben
  erhalten; der Inhalt ist nur für die Spielleitung sichtbar. Einzelne Inhalte
  können nach Bestätigung gelöscht werden. Beim interaktiven Spielen können
  passende Inhalte aus sichtbaren Kartenobjekten außerdem direkt in das
  Charakterinventar übernommen werden; siehe [Solo- und Gruppenabenteuer](21-abenteuer.md).
- **Objekt löschen** entfernt das Exemplar mit seinem gesamten Inhalt erst nach
  ausdrücklicher Bestätigung. Im Szeneneditor kann es nicht versehentlich
  durch Entfernen der Markerzeile gelöscht werden.
- Eine Figur kann zunächst nur für die Spielleitung sichtbar sein und später
  für die Gruppe gezeigt oder wieder verborgen werden. Die Auswahl der
  verfügbaren Figuren und verborgene Figuren bleiben der Spielleitung vorbehalten.
  Entfernen löscht nur die Kartenfigur, nicht den Charakter oder NPC.
- In einer aktiven geleiteten Runde lässt sich ein sichtbarer verknüpfter NPC
  durch Anklicken auf der Karte als Ziel einer Spielaktion auswählen. Ist das
  Ziel nicht mehr sichtbar, muss die Auswahl erneuert werden.
- **Ping setzen** wählen und auf die Karte tippen. Der Hinweis trägt den
  tatsächlichen Absender und läuft nach spätestens 15 Sekunden aus. Abgelaufene
  Hinweise werden beim nächsten Kartenabruf bereinigt und nicht exportiert.

Die aktuelle Karte wird auf sichtbaren Browserseiten alle fünf Sekunden
aktualisiert. Bewegungen und Szenenwechsel erscheinen deshalb gegebenenfalls
leicht verzögert. Positionen bleiben über Neuladen und Abmelden hinaus gespeichert.
Eine Mitgliedschaftsänderung wird bei neuen Abrufen und Bewegungen geprüft.
Ändern sich die aktive Szene oder deine Berechtigung vor einem Ping oder einer
Markierung, wird die Aktion abgelehnt. Aktualisiere die Karte und versuche es erneut.

Die Physik ordnet verknüpfte Spielfiguren und NPCs ihren Kartenpositionen zu,
wenn sie als handelnde oder betroffene Figur gewählt sind. Ältere, nicht
verknüpfte Marker bleiben nutzbar; ihre Zuordnung erfolgt weiterhin nur bei
eindeutigem Besitzer oder durch ausdrückliche Markerauswahl. Raster und Bewegung
prüfen nicht selbstständig Reichweite oder Kollisionen. Bei einer geleiteten
Spielaktion können Spieler sichtbare Kartenobjekte als Ziel wählen. Die
Eigenschaften, Tags und Kategorien der veröffentlichten Objektwurzeln stehen
der Physikregel als Quellen zur Verfügung; numerische Eigenschaften lassen sich
durch Wirkungen ändern. Zur Ausführung werden die Quellen am tatsächlich
gewählten Objekt geprüft. Der neue Stand wird atomar in Entwurf und
Veröffentlichung der Szene gespeichert. Verschachtelte Inhalte sind noch keine
eigenständigen Physikziele. In Solo- und Gruppenabenteuern werden eigene
Objektkopien angelegt; sichtbare Inhalte können dort über die Szenenaktionen
ins jeweilige Charakterinventar übernommen werden. Der Gruppenstand entfernt
übernommene Inhalte gemeinsam, während jeder Teilnehmende nur das eigene
Inventar erhält.
Nebel des Krieges und Zeichenwerkzeuge sind ebenfalls noch nicht vorhanden.

### Bildschutz und Aufbewahrung

Kartenbilder liegen in privaten Datensätzen ohne öffentliche Mediathek-Adresse.
Spieler erhalten nur das Bild der aktuellen freigegebenen Szene. Alte Bildstände
bleiben geschützt für die Historie gespeichert und werden beim endgültigen
Löschen der Kampagne entfernt. Kleine Dateien verwenden und die Datenbank sichern.
Bereits betrachtete oder heruntergeladene Inhalte können durch eine Rücknahme
nicht nachträglich aus fremden Browsern oder Kopien entfernt werden.

### Zu den Abbildungen

Die Bilder zeigen echte angemeldete Rollenansichten und gespeicherte Demodaten.
Browsernavigation und fremde Debug-Einblendungen sind für die Abbildungen
ausgespart beziehungsweise nur während der Aufnahme ausgeblendet.

## Darstellung, Raster, Markierungen und Kartenhinweise

**Darstellung am Tisch:** Im Szenenentwurf wählst du pro Szene zwischen
*Neutrale Fläche* (nur Text), *Kampagnenbild* (Bild ohne Figuren, Raster und
Hinweise) und *Interaktive Karte*. Bestehende Szenen behalten ihre bisherige
Darstellung; gespeicherte Figuren und Raster gehen beim Umschalten nicht verloren.

**Raster:** Rasterweite, Sichtbarkeit und Einrasten sind getrennt einstellbar.
Ohne Einrasten bleiben Figuren genau dort, wo sie abgelegt werden.

**Gruppenmarkierungen:** Die Spielleitung trägt einen Namen ein, wählt
„Gruppenmarkierung setzen“ und tippt auf die Karte. Markierungen lassen sich
ziehen und entfernen, bleiben gespeichert und sind für alle sichtbar. Beim
erneuten Freigeben der Szene gilt wieder der vorbereitete Stand.

**Kartenhinweise (Pings):** Pro Szene einstellbar: alle Mitspielenden, nur
Spielleitung oder aus. Ein Hinweis erscheint 15 Sekunden lang. Erweiterungen
können sich über die Aktion `ps_pen_paper_map_ping` einklinken.

**Markierungen im Entwurf:** Im Szenenentwurf trägst du vorbereitete
Markierungen als Zeilen ein: `Name | X | Y | Größe` (X und Y in Prozent von 0
bis 100, Komma als Dezimaltrenner erlaubt). Ungültige Zeilen werden abgelehnt.

**Physik-Trigger:** Hinweise und Markierungen lösen die Ereignisse „Karte:
Hinweis gesetzt“ und „Karte: Gruppenmarkierung gesetzt“ aus. Universumsphysik-
Regeln können darauf über dieselbe Engine reagieren. Bei Markierungen gilt der
Name als Tag, sofern er ein gültiges Tag ist.
Als handelnde Figur dient in einer Runde ausschließlich die aktive Figur der
Person, die den Hinweis oder die Markierung setzt. Außerhalb einer Runde wird
ihre eigene Figur verwendet. Gibt es keine eigene Figur oder ist die Zuordnung
bei mehreren eigenen Figuren nicht eindeutig, können Regeln ohne Figurenbezug
trotzdem laufen. Benötigt eine passende Regel eine handelnde Figur, wird die
Aktion mit einer Fehlermeldung abgebrochen, statt eine Figur willkürlich
auszuwählen oder die Figur einer anderen Person zu verändern.
Stimmen die Charakterfelder der Kampagne nicht mit denen des verknüpften
Universums überein, wird das Ereignis mit einem Physikkonflikt abgelehnt,
statt die Regeln unbemerkt zu überspringen.

**Tischgestaltung:** Im Universum wählst du eine Vorlage (neutral, Pergament,
Nacht, Wald, Glut) und optional eine Akzentfarbe. Sie gilt für alle Tische des
Universums.
