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

![Bestiarium mit Filtermöglichkeiten und einer Figur im Testuniversum](../images/40-universum-bestiarium.png)

Die Universumsleitung öffnet **Figuren und Vorlagen verwalten** und legt über
**Neue Universumsvorlage** einen NPC, Gegner oder eine spielbare Vorlage an.
Beschreibung, freie Eigenschaften und numerische Werte sind unabhängig vom
Charakterregelwerk; Geheimnisse bleiben der Spielleitung vorbehalten. Optional
kann eine Beutetabelle zugeordnet und ein geschütztes Bild hochgeladen werden.
Die Karte öffnet die Details und das Bearbeitungsformular.

![Bestiariumskarte mit privaten Details und Bearbeitungsformular](../images/41-bestiarium-popup.png)

Spielbare Bestiariumsvorlagen können Startwerte für Zahlen- und Attributfelder
vorgeben. Bei der Auswahl für einen neuen Charakter werden diese Werte
übernommen; der Charakter bleibt danach unabhängig. Verteilungs- und
Fortschrittsfelder sind davon ausgenommen. Nicht mehr zum Regelwerk passende
Vorlagenwerte bleiben erhalten, bis sie ausdrücklich entfernt werden.

### Eine Kampagnenfigur vorbereiten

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
