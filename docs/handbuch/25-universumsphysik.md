# Universumsphysik: Formelentwürfe

[← Handbuchübersicht](../handbuch.md) · [Regeln und Charakterfelder](04-regeln-charakterfelder.md)

Im Universum unter **Universumsphysik** kann die Universumsleitung
Formelentwürfe speichern und mit Beispielwerten sowie Werten freigegebener
Universumsfiguren testen. Eine Ergebnisbedingung und mehrere Wirkungen lassen
sich als Vorschlag simulieren. Diese Entwürfe sind noch keine ausführbaren
Spielregeln: Sie verändern keine Werte und sind weder mit Bestiarium noch mit
automatischen Spielabläufen verbunden.

## Eine Formel erstellen

1. **Neuer Formelentwurf** öffnen und einen Namen eingeben.
2. Für jeden Rechenschritt Plus oder Minus und die Art auswählen:
   **Zahl**, **Variable**, **Würfel**, **Wert der handelnden Figur** oder
   **Wert der betroffenen Figur**.
3. Eine ganze Zahl, einen Variablennamen oder einen Würfelausdruck wie `W6`
   eintragen. Für einen Figurenwert stattdessen das Charakterfeld auswählen.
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

Optional kannst du eine Bedingung für das Gesamtergebnis und bis zu zehn
Wirkungen festlegen. Jede Wirkung addiert oder subtrahiert dasselbe
Formelergebnis auf einem Zahlen-, Attribut- oder Ressourcenfeld der handelnden
oder betroffenen Figur. Bei Ressourcen betrifft dies den aktuellen Wert.
Die Wirkungen werden in der angegebenen Reihenfolge auf dem freigegebenen
Basisstand simuliert; derselbe Charakter kann beide Rollen übernehmen. Die
Vorschau berücksichtigt Feldgrenzen und prüft den resultierenden Charakterbogen
sowie die vorhandene Ausrüstung.
Wirkungen, die zusätzlich abgeleitete Werte wie eine Stufe ändern würden,
werden derzeit mit einer Fehlermeldung abgelehnt. Keine dieser Änderungen
wird gespeichert oder ausgeführt.

**Mit Beispielwerten testen** zeigt jeden Schritt, die einzelnen
Würfelergebnisse und das Gesamtergebnis. Gleich benannte Variablen verwenden
denselben Wert. Die Vorschau ist fünf Minuten verfügbar, ändert keine
Spieldaten und wird bei erneutem Test neu gewürfelt.

Ein mögliches Beispiel ist `W6 + Waffenwert + Geschick − Schutzwert`.
Waffen- oder Schutzwerte als eigenständige Gegenstandseigenschaften und
Kategoriefilter müssen weiterhin manuell als Variablen eingegeben werden.
Die Auswahl verwendet Universumsfiguren, noch keine Kampagnenfiguren oder
Bestiariumseinträge.
