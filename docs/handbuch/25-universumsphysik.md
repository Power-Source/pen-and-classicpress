# Universumsphysik: Formeln und manuelle Regeln

[← Handbuchübersicht](../handbuch.md) · [Regeln und Charakterfelder](04-regeln-charakterfelder.md)

Im Universum unter **Universumsphysik** kann die Universumsleitung
Formeln speichern und mit Beispielwerten sowie Werten freigegebener
Universumsfiguren testen. Regeln mit einer Ergebnisbedingung und mehreren
Wirkungen lassen sich ausdrücklich aktivieren und nach Prüfung einer Vorschau
manuell auf Universumsbasisbögen ausführen. Gegenstandseigenschaften und
Zahlenwerte aus Bestiariumsvorlagen sind als Rechenquellen verfügbar.
Aktive Regeln können außerdem manuell auf Kampagnenfiguren und verbundene
Kampagnenbögen angewendet werden. Gegenstandsaktionen und automatische
Spielabläufe sind noch nicht angebunden.

## Eine Formel erstellen

1. **Neuer Formelentwurf** öffnen und einen Namen eingeben.
2. Für jeden Rechenschritt Plus oder Minus und die Art auswählen:
   **Zahl**, **Variable**, **Würfel**, einen Figurenwert oder eine
   Gegenstandseigenschaft aus der Ausrüstung der handelnden oder betroffenen
   Figur oder einen Zahlenwert aus dem Bestiarium.
3. Eine ganze Zahl, einen Variablennamen oder einen Würfelausdruck wie `W6`
   eintragen. Für einen Figurenwert stattdessen das Charakterfeld auswählen.
   Für eine Gegenstandseigenschaft den Ausrüstungsslot auswählen und den
   Namen der Eigenschaft exakt eintragen. Für Bestiariumswerte den Namen des
   Zahlenwerts exakt eintragen.
   Leere Zahl-, Variablen- und Würfelschritte werden nicht gespeichert.
4. **Formelentwurf speichern** wählen. Über **Formel bearbeiten** können
   weitere Schritte ergänzt oder bestehende verändert werden.

Die Formel wird von oben nach unten berechnet. Es sind höchstens 20
Schritte und insgesamt 100 Würfel erlaubt. Jeder Zwischenwert muss zwischen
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

## Aktive Regeln manuell ausführen

Eine Formel mit mindestens einer Wirkung kann im Editor ausdrücklich auf
**Aktiv für manuelle Ausführung** gesetzt werden. Wähle die beteiligten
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

**Mit Beispielwerten testen** zeigt jeden Schritt, die einzelnen
Würfelergebnisse und das Gesamtergebnis. Gleich benannte Variablen verwenden
denselben Wert. Die Vorschau ist fünf Minuten verfügbar, ändert keine
Spieldaten und wird bei erneutem Test neu gewürfelt.

Ein mögliches Beispiel ist `W6 + Waffenwert + Geschick − Schutzwert`.
Waffen- oder Schutzwerte können aus einem ausgewählten Ausrüstungsslot
stammen. Kategoriefilter und die automatische Verknüpfung mit
Gegenstandsaktionen fehlen noch. Veränderbare Bestiariumsfiguren sind noch
nicht als Ziel von Wirkungen verfügbar.
