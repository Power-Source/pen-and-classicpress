# 17. Gegner, NPCs und Universumsvorlagen

[← Handbuchübersicht](../handbuch.md) · [← Währung, Guthaben und Gegenstandsbindung](16-waehrung.md) · [Beutetabellen und bestätigte Vergabe →](18-beute.md)

## Auf dieser Seite

- [Das Bestiarium im Universum](#das-bestiarium-im-universum)
- [Eine Kampagnenfigur vorbereiten](#eine-kampagnenfigur-vorbereiten)
- [Ins Universum aufnehmen](#ins-universum-aufnehmen)
- [Vorlagen in einer anderen Kampagne verwenden](#vorlagen-in-einer-anderen-kampagne-verwenden)

Figuren sind private Werkzeuge der Spielleitung, unabhängig von PS Community
und PS Wiki. Eine Personenkarte bleibt eine Erzählnotiz; sie wird nicht
automatisch in einen Gegner oder NPC umgewandelt.
Das optionale Inventar konkreter Gegenstandsexemplare benötigt PS Community.

### Das Bestiarium im Universum

Die Universumsleitung kann Vorlagen unabhängig von einer Kampagne direkt im
Universum erstellen. Öffne **Universen → Universum öffnen →
Bestiarium**.

Die erlaubten Schlagwörter gelten auch für Gegenstände und Bestiariumseinträge.
Beide Kataloge bieten Suche und Filter; Details und Bearbeitung lassen sich
über die jeweilige Karte öffnen. Entfernte Schlagwörter bleiben an bestehenden
Einträgen erhalten und filterbar, können aber neuen Einträgen nicht mehr
zugewiesen werden. Die Universumsansicht hat dafür eigene Bereiche
**Itemkatalog** und **Bestiarium** neben den weiteren Verwaltungsbereichen.

Die Universumsleitung legt unter **Einstellungen → Galerie & Schlagwörter**
getrennte Kategorien für Bestiarium und Gegenstände an, etwa „Monster“ oder
„Waffen“. Im jeweiligen Editor können mehrere Kategorien gewählt und im
Katalog gefiltert werden. Entfernte Kategorien bleiben bei bestehenden
Einträgen erhalten, bis sie ausdrücklich abgewählt werden. Kategorien sind
bei angeschlossenen Physikauslösern für NPC-Reaktionen als Bedingungen
verwendbar, aber noch nicht allgemein für Abenteuerentscheidungen.

![Bestiarium mit Filtermöglichkeiten und einer Figur im Testuniversum](../images/40-universum-bestiarium.png)

Die Universumsleitung öffnet **Figuren und Vorlagen verwalten** und legt über
**Neue Universumsvorlage** einen NPC, Gegner oder eine spielbare Vorlage an.
Beschreibung, freie Eigenschaften und numerische Werte sind unabhängig vom
Charakterregelwerk; Geheimnisse bleiben der Spielleitung vorbehalten. Optional
kann eine Beutetabelle zugeordnet und ein geschütztes Bild hochgeladen werden.
Die Karte öffnet die Details und das Bearbeitungsformular.
Namen und daraus gebildete Kennungen müssen im Universum über Bestiarium
und Gegenstände hinweg eindeutig sein. Ähnliche Schreibweisen können
dieselbe Kennung ergeben. Bereits vorhandene Konflikte bleiben erhalten und
werden beim Bearbeiten angezeigt; eine Umbenennung löst sie. Ein Konflikt beim
Speichern wird am Namensfeld angezeigt. Neu gespeicherte Vorlagen erhalten
ein stabiles Eintrags-Tag, das bei Umbenennung und Übernahme erhalten bleibt.
Ältere Einträge erhalten es beim erneuten Speichern; bestehende vorbereitete
Reaktionen behalten ihren eingefrorenen Stand.

Eine optionale Stufe gehört zur Figur selbst und kann unabhängig vom
Charakterfortschritt von 0 bis 1000000 eingestellt werden. Bei einer Übernahme
werden die Stufe und ihre Entwicklung mitkopiert und können anschließend
unabhängig für die Kampagnenfigur geändert werden.

Unter **Stufenentwicklung der Werte** lassen sich für freie Zahlenwerte
Zuwächse je Stufe und feste Werte ab bestimmten Stufen kombinieren. Die
eingetragenen Zahlenwerte gelten auf Stufe 0. Beispiel: `Mut | 2` als Zuwachs
und `3 | Mut | 10` als Stufenwert ergeben bei einem Basiswert von 3 auf
Stufe 2 den Wert 7, auf Stufe 3 den Wert 10 und auf Stufe 4 den Wert 12.
Die Bezeichnung muss genau zu einem Zahlenwert passen. Berechnete Werte dürfen
den Bereich von -1000000 bis 1000000 nicht verlassen. Die Vorschau und neu
vorbereitete Storybuilder-Reaktionen verwenden den berechneten Wert; bereits
vorbereitete Reaktionen behalten ihren eingefrorenen Stand. Um die Stufe zu
entfernen, beide Entwicklungslisten und das Stufenfeld leeren. Bild und Beute
ändern sich noch nicht automatisch.

![Bestiariumskarte mit privaten Details und Bearbeitungsformular](../images/41-bestiarium-popup.png)

Spielbare Bestiariumsvorlagen können Startwerte für Zahlen- und Attributfelder
vorgeben. Bei der Auswahl für einen neuen Charakter werden diese Werte
übernommen; der Charakter bleibt danach unabhängig. Verteilungs- und
Fortschrittsfelder sind davon ausgenommen. Nicht mehr zum Regelwerk passende
Vorlagenwerte bleiben erhalten, bis sie ausdrücklich entfernt werden.

### Eine Kampagnenfigur vorbereiten

Figuren und Vorlagen können unter **Eigene Slots & Behälter** eigene Slots
erhalten, etwa `hand | Hand | waffe`. `*` erlaubt jeden Gegenstandstyp.
Nach dem ersten Speichern öffnet **Inventar & Slotbelegung** die Ausgabe aus
dem verfügbaren Katalog und die Zuordnung konkreter Exemplare.
Mit **Figur speichern** werden Ausgabe und Umpacken gemeinsam gespeichert.
Ausgegebene Behälter können weitere Items aufnehmen, auch auf mehreren Ebenen.

Ein belegter Figurenslot kann nicht einfach entfernt oder inkompatibel
umdefiniert werden: Zuerst seine Belegung ändern. Beim Kopieren einer Figur
entstehen eigenständige Exemplare mit neuen Kennungen; Vorlage und Kopie teilen
kein veränderliches Inventar. Gegenstandsinhalte erzeugen keine automatischen
Figurenboni und werden nicht als Beute ausgegeben. Öffentliche Wiki-Stammdaten
übertragen dieses private Inventar nicht.

1. **Spielleitermappe → Gegner und NPCs verwalten** öffnen.
2. **Neue Kampagnenfigur** wählen, die Art **NPC** oder **Gegner** einstellen.
3. Name, Beschreibung und getrennte Geheimnisse eintragen.
4. Eigenschaften als `Bezeichnung | Text`, Werte als `Bezeichnung | ganze Zahl`
   eintragen, jeweils eine Zeile pro Eintrag.
5. Optional eine Szene und ein geschütztes Bild auswählen.
6. **Figur speichern** wählen. Die Vorschau zeigt den gespeicherten Stand.

Beispiel für Eigenschaften:

```text
Aufgabe | Hafenlotsin
Haltung | Hilfsbereit
```

Beispiel für Werte:

```text
Ortskenntnis | 4
Überzeugen | 3
```

Es sind höchstens **30 Eigenschaften und 30 Werte** möglich. Zahlen liegen
zwischen **-1000000 und 1000000**; Nachkommastellen und doppelte Bezeichnungen
innerhalb einer Liste werden abgewiesen. Es gibt keine vorgeschriebene
Attributliste. Werte verändern keine Spielerbögen und lösen weder Kämpfe
noch Proben automatisch aus.

Bilder werden wie andere private Spielbilder gespeichert: PNG, JPEG oder
WebP bis 2 MiB und 3000 × 3000 Pixel, ohne öffentliche Mediathek-Adresse.
Eine Szenenzuordnung macht die Figur in der **privaten Regie des
Abenteuerplans** erreichbar. Sie veröffentlicht weder Beschreibung noch
Bild, Werte oder Geheimnisse für Spieler.

![Tessa Wolkensteg als private strukturierte NPC-Figur der Nebelhafen-Demo](../images/27-gegner-npc.png)

### Ins Universum aufnehmen

Bei einer zugeordneten Kampagne besitzt die gespeicherte Figur eine
ausdrücklich zu bestätigende Aufnahmeaktion. **Dabei werden auch Werte,
Bild und Geheimnisse mit der Universumsleitung geteilt.**

- Leitet dieselbe Person auch das Universum, erstellt **Ins Universum
  aufnehmen** direkt eine Vorlage.
- Andernfalls erzeugt **Aufnahme ins Universum vorschlagen** zunächst einen
  privaten Vorschlag. Andere Kampagnen sehen ihn noch nicht.
- Die Universumsleitung öffnet **Universen → Universum öffnen →
  Bestiarium → Figuren und Vorlagen verwalten**, prüft den Vorschlag und bestätigt **Aufnahme ins Universum
  bestätigen**. Sie kann dort auch eigene Vorlagen erstellen.

Wiederholtes Anbieten derselben Figur erzeugt keine weitere Vorlage, auch
nicht nach einer Umbenennung. Spätere Änderungen werden nicht ungefragt
übertragen. Eine ältere Kampagne ohne Universum behält ihre Figuren ausschließlich lokal.

![Bestätigte Universumsvorlage aus einer separaten temporären Prüfwelt](../images/28-universumsvorlage.png)

### Vorlagen in einer anderen Kampagne verwenden

1. Als Spielleitung einer zugeordneten Kampagne die Figurenverwaltung öffnen.
2. Unter **Vorlagen aus dem Universum** die Vorlage prüfen.
3. **Als Kampagnenfigur übernehmen** ausdrücklich bestätigen.
4. Name, aktuelle Werte und Szenenverknüpfung der lokalen Figur anpassen.

Jede Übernahme friert den Vorlagenstand ein und kopiert das geschützte Bild.
Die Szenenzuordnung ist zunächst leer. Eine verletzte lokale Wache verändert
keine anderen Wachen; spätere Vorlagenänderungen verändern keine bestehenden
Kopien. Nach einer gelösten Universumszuordnung verschwindet der Katalogzugriff,
die eigenen Kampagnenfiguren bleiben erhalten.

Nach Änderungen oder Freigaben durch eine andere Spielleitung
**Figuren und Vorlagen neu laden** verwenden. Veraltete Speicherformulare
überschreiben keine neueren Stände. Ohne erforderlichen Protokolleintrag
wird die Figurenänderung nicht übernommen.

Die Demo enthält **Tessa Wolkensteg – Hafenlotsin** und die optionale
**Zollwache an Dock 3**. Beide sind Dock 3 zugeordnet und bleiben privat.
Es wird kein Kampf gestartet. Eine Beutetabelle ist optional verknüpfbar.
Kampagneneigene Tabellen werden nicht in Universumsvorlagen übernommen.
Für bestätigte Universumsvorlagen kann seit 0.19.0 ein separater
öffentlicher Wiki-Artikel vorbereitet werden.
