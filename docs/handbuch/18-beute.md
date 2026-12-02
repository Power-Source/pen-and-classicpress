# 18. Beutetabellen und bestätigte Vergabe

[← Handbuchübersicht](../handbuch.md) · [← Gegner, NPCs und Universumsvorlagen](17-bestiarium.md) · [Öffentliches Weltlexikon mit PS Wiki →](19-weltlexikon.md)

## Auf dieser Seite

- [Eine Tabelle vorbereiten](#eine-tabelle-vorbereiten)
- [Auswürfeln ist noch keine Vergabe](#auswürfeln-ist-noch-keine-vergabe)
- [Verknüpfung, Sichtbarkeit und Grenzen](#verknüpfung-sichtbarkeit-und-grenzen)
- [Gegenstandsgruppen, Untertabellen und mehrere Empfänger](#gegenstandsgruppen-untertabellen-und-mehrere-empfänger)

Seit Version 0.18.0 kann die Spielleitung Beute vorbereiten, auswürfeln und
anschließend bewusst vergeben. Das ist keine automatische Kampfbelohnung.
Die Verwaltung bleibt privat und benötigt für Änderungen aktives PS Community.

### Eine Tabelle vorbereiten

1. Als Kampagnenleitung **Spielleitermappe → Beutetabellen** öffnen und
   **Neue Beutetabelle** wählen.
2. Name und einen im Kampagnenregelwerk erlaubten Standardwürfel einstellen.
3. Für jeden Ausgang einen Bereich von/bis einschließlich und einen Namen
   eintragen. **Ausgang hinzufügen** ergänzt weitere Bereiche.
4. Optional eine Gegenstandsvorlage und Menge auswählen sowie einen
   Währungsbetrag eintragen. Ohne Gegenstand muss die Menge **0** sein.
5. **Beutetabelle speichern**.

Alle Würfelwerte müssen genau einmal vorkommen. Eine W6-Tabelle könnte
die Bereiche **1–2**, **3–4** und **5–6** enthalten: Jeder hat die Chance
**2/6**. Lücken, Überschneidungen und mehr als 30 Ausgänge werden abgelehnt.
Ein Ausgang kann keine Beute, einen Gegenstandstyp, Geld oder beides enthalten.

Mengen sind feste ganze Zahlen von **1 bis 100** oder ein erlaubter
Würfelausdruck wie **2W6**. Geld darf **0 bis 999999999** ergeben und benötigt
eine eingerichtete Kampagnen-/Universumswährung. Auch alle theoretisch
möglichen Würfelergebnisse müssen innerhalb der Grenzen liegen.
Nachkommastellen und negative Ergebnisse sind nicht erlaubt. **W3 ist derzeit
nicht unterstützt**; es gelten die vorhandenen Standardwürfel.
Weitere Ausgänge hinzufügen oder entfernen benötigt JavaScript.

Speichern friert die aktuellen Gegenstandsvorlagen samt Bindung ein.
Erneutes Speichern übernimmt den dann aktuellen Vorlagenstand für neue
Vorgänge, verändert aber keine bereits gespeicherten Beutevorschläge.

![Beutetabelle mit drei möglichen Ergebnissen in der Nebelhafen-Demo](../images/29-beutetabelle.png)

### Auswürfeln ist noch keine Vergabe

1. Die gespeicherte Tabelle öffnen.
2. Einen privaten Anlass eintragen.
3. **Beutevorschlag auswürfeln** wählen.
4. Ergebnis, Menge, Geldbetrag und gegebenenfalls Gegenstandsbindung prüfen.
5. Einen **Empfänger der gesamten Beute** auswählen.
6. Die Bestätigung setzen und **Beute verbindlich vergeben** wählen.

Der Vorschlag enthält den damaligen Tabellenstand sowie sämtliche Einzelwürfe.
Neuladen, späteres Öffnen und eine Wiederholung derselben Anfrage würfeln
nicht neu. **Ein bewusst neu gestarteter Wurf ist dagegen ein neuer Vorgang.**
Bis zur bestätigten Vergabe verändern sich weder Inventar noch Guthaben.
Ein Ergebnis ohne Belohnung wird mit **Ohne Beute abschließen** abgeschlossen.

Die gesamte Vergabe wird gemeinsam gespeichert: konkrete Gegenstandsexemplare,
Guthaben, Abschluss und erforderliche Protokolle. Scheitert ein Teil,
beispielsweise wegen eines vollen Inventars, bleibt auch das Geld unvergeben.
Ein abgeschlossener Vorgang kann nicht erneut auszahlen.
Ausgegebene Gegenstände sind nicht automatisch ausgerüstet.

Die bisherigen Buchungsrechte gelten unverändert: Bei gemeinsamem
Universumsguthaben benötigt die vergebende Kampagnenleitung zusätzlich das
zuständige Universumsrecht. Veraltete Empfänger-/Guthabenstände werden nicht
überschrieben; bei einem Konflikt den Vorgang neu laden und erneut prüfen.

![Einmalig abgeschlossener Beutevorgang für Jorin](../images/30-beutevergabe.png)

### Verknüpfung, Sichtbarkeit und Grenzen

Im Gegner-/NPC-Editor können Universumsvorlagen eine Universumstabelle und
Kampagnenfiguren eine Kampagnen- oder Universumstabelle verknüpfen. Der Link
öffnet die Tabelle für die Spielleitung; er startet keinen Wurf und keine
automatische Auszahlung. Die Referenz auf eine Universumstabelle bleibt bei der
Übernahme zwischen Universum und Kampagne erhalten. Eine kampagneneigene
Tabelle wird beim Vorschlag an das Universum nicht übernommen. Die Verknüpfung
verweist auf die aktuelle Tabelle; spätere Tabellenänderungen wirken sich daher
auf zukünftige Würfe aus.
Für die Wiederherstellung einer Kampagnenfigur mit Universumstabelle ist ein
vollständiger Export einschließlich Universum nötig. Ein lokaler Export enthält
die Tabelle nicht und weist bei der Wiederherstellung auf die fehlende
Abhängigkeit hin.

Tabellen, Chancen, private Anlässe und Vorschläge sehen nur Spielleitungen.
Charakterbesitzer sehen ihre erhaltenen Gegenstände und Guthabenbuchungen,
nicht die geheime Tabelle. Ohne aktives PS Community bleiben gespeicherte
Tabellen und Vorgänge erhalten; Änderungen sind gesperrt.

Die Universumsleitung pflegt gemeinsame **Beutetabellen** unter
**Universen → Universum öffnen → Weltwerkzeuge**.
Angeschlossene Kampagnen finden sie in ihrer Beuteverwaltung mit dem Hinweis
**Universumstabelle**. Die Kampagnenleitung kann diese Tabellen auswürfeln
und als Untertabellen oder Abenteuerbelohnungen verwenden, aber nicht
überschreiben. Eigene Kampagnentabellen bleiben separat bearbeitbar.
Im Universum selbst werden keine Vergaben an Kampagnencharaktere ausgeführt.
Bestehende Vorschläge behalten ihren eingefrorenen Stand, wenn die
Universumsleitung später Chancen oder Belohnungen ändert.
Es gibt keine automatische Währungsumrechnung; die bisherigen Kontorechte
gelten weiterhin. Vollständige Kampagnensicherungen enthalten auch den
Universumskatalog mit seinen verschachtelten Tabellen und gespeicherten Würfen.

Automatische Vergaben können
für freigegebene Abenteuerentscheidungen ausdrücklich eingerichtet werden.
In der Demo ist **Dock 3 – Fundkiste** mit der
Zollwache verknüpft. Der gespeicherte W6-Wurf **2** ergab **1 Dockmark**
für Jorin: Sein Guthaben stieg von **8 auf 9 DM**.

### Gegenstandsgruppen, Untertabellen und mehrere Empfänger

Ein Ausgang kann unter **Weitere Gegenstände** zusätzliche Vorlagen und Mengen
enthalten. **Untertabelle (ein zusätzlicher Wurf)** ergänzt einen weiteren
gespeicherten Tabellenwurf. Zyklen und überlange Verschachtelungen werden
abgelehnt; alle beteiligten Tabellenstände und Würfe bleiben eingefroren.

Bei der bestätigten Vergabe lassen sich die Mengen je Gegenstandskomponente
und der Geldbetrag auf mehrere Kampagnencharaktere verschiedener
Teilnehmer aufteilen. Alle ermittelten Mengen und Beträge müssen vollständig
zugeordnet werden. Die gesamte Aufteilung wird gemeinsam gespeichert oder
bei einem Fehler vollständig zurückgenommen.

Kampagnensicherungen erhalten auch diese Tabellen, Vorschläge und Aufteilungen.
Die Wiederherstellung ordnet Tabellen, Gegenstandsspeicher und Empfänger neu
zu, ohne Würfe zu wiederholen oder bereits vergebene Beute nochmals auszuzahlen.
Ein noch offener Vorschlag kann nach der Wiederherstellung ausdrücklich
vergeben werden. Die ursprüngliche Kampagne bleibt dabei unverändert.
