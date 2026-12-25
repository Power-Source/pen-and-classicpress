# 9. Farben anpassen

[← Handbuchübersicht](../handbuch.md) · [← Spielprotokoll lesen](08-spielprotokoll.md) · [Handy und Tablet →](10-mobil.md)

Als Universumsleitung unter **„Vorbereiten & verwalten“ → „Universen“ →
„Universumsdesign“**:

1. Hintergrund, Flächen, Text, Schaltflächen, Links und Rahmen auswählen.
2. Für das Plugin-Seitenlayout **„Pen & Desktop – Vollbild“** optional die
   Schriftgröße zwischen 14 und 22 Pixeln wählen (Standard: 16). Kampagnen
   übernehmen die Einstellung ihres Universums; nicht zugeordnete ältere
   Kampagnen können sie in ihren eigenen Stil-Einstellungen setzen.
   Im Theme-Layout gelten stattdessen die Schriftgrößen des Themes.
3. Im Feld **„Eigenes CSS“** bei Bedarf zusätzliche Gestaltung ergänzen.
   Selektoren gelten nur innerhalb dieses Spielbereichs. Externe URLs,
   `@`-Regeln und verschachtelte Blöcke sind nicht erlaubt.
   Unter **„Spieltisch und Charakterbogen“** lassen sich außerdem die
   Hintergrund- und Textfarben für Werkzeugleiste, Gruppenbereich, Sitzung,
   Spielverlauf, Bogen, normale Schaltflächen und Eingabefelder
   sowie den Hintergrund der Spielfläche getrennt festlegen. Rahmen und
   Trennlinien von Bogen, Verlauf und Seitenbereichen sowie die Rahmen normaler
   Schaltflächen und Eingabefelder einschließlich der Suchfelder am Spieltisch
   und in den Katalogen können eigene Farben
   erhalten; die Trennlinie der Sitzung erscheint am Desktop. Außerdem kannst
   du Schriftfamilie, Abstände und Ecken wählen. Unter **„Attributanzeige“**
   kannst du zusätzlich Punkte neben den Zahlen einblenden. Dies gilt für
   Attribute mit Minimum 0 und einem Maximum von 1 bis 10; andere Werte
   bleiben unverändert als Zahlen sichtbar.
   Leere Farbfelder und „Standard“ übernehmen die jeweilige Grundgestaltung.
   Der Farbwähler startet dann mit der zugehörigen Grundfarbe; für die
   Spielfläche dient die Hintergrundfarbe als Ausgangspunkt, für den
   Gruppenbereich die Desktop-Grundfarbe. Mobil kann die geerbte Farbe
   abweichen, solange keine eigene Farbe festgelegt ist.
   Die Vorschau und Kontrasthinweise berücksichtigen die Detailfarben und ihre
   übernommenen Grundfarben. Wähle einen Bereich direkt in der Vorschau, um
   zu seinen Farbeinstellungen zu springen. Prüfe die Darstellung zusätzlich
   im tatsächlichen Spielbereich: Eine ausgewählte Tischvorlage kann die Grundfarben des Tisches
   überschreiben und so andere Kontrastwerte ergeben.
   Hervorgehobene primäre Aktionen nutzen weiterhin die Grundfarbe
   „Schaltflächen“ und deren automatisch gewählte Schriftfarbe.
   **„Detailgestaltung zurücksetzen“** stellt nur diese Detailoptionen auf
   Übernahme beziehungsweise Standard; erst Speichern übernimmt die Änderung.
4. Farbvorschau und Kontrasthinweise prüfen.
5. **„Gestaltung speichern“** drücken.

![Live-Vorschau für Spieltisch und Charakterbogen](../images/57-universumsdesign-vorschau.png)

![Schriftgröße für das Plugin-Vollbild](../images/55-vollbild-schriftgroesse.png)

Hex-Farben haben sechs Stellen, etwa `#142b36`. Eigenes CSS ist optional und
wirkt nur im zugehörigen Spielbereich, den Kampagnenkarten und
Charakteransichten. Es kann weder andere Universen noch das aktive Theme
gestalten. Für Hintergrundbilder den geschützten Upload im Abschnitt
**„Universumshintergrund“** verwenden.
Die Schrift auf Schaltflächen wird automatisch schwarz oder weiß gewählt.
Der Kontrastrichtwert beträgt 4,5:1; Hinweise verhindern das Speichern nicht.
**„Standardfarben laden“** setzt zunächst nur die Eingaben zurück.
Die Farben gelten für die Kampagnen und Charakteransichten dieses Universums,
auch im eigenen PS-Community-Profil. Sie verändern nicht das Theme oder andere
Universen. Ohne eigene Farbauswahl gelten die Standardfarben.
Noch nicht zugeordnete Bestandskampagnen behalten bis zur kontrollierten
Universumszuordnung ihre bisherige Gestaltung.

### Universumshintergrund und Kampagnen-Override

Unter **„Universumsdesign“ → „Universumshintergrund“** ein PNG-, JPEG- oder
WebP-Bild auswählen und **„Universumshintergrund speichern“** drücken.
Kampagnen übernehmen es, solange sie kein eigenes Spieltischbild haben.
Erlaubt sind höchstens 2 MiB und 3000 × 3000 Pixel; SVG und externe
Bildadressen sind nicht zugelassen. Nur Bilder verwenden, für die die nötigen
Rechte vorliegen.

![Einstellungen für den geerbten Universumshintergrund](../images/49-universumsdesign-hintergrund.png)

Ein kampagneneigenes Bild hat Vorrang. Unter
**Rundeneinstellungen → Bild für den Spieltisch** kann die Spielleitung einer
Kampagne ein eigenes Bild geben; **„Hintergrund entfernen“** löscht dieses
Bild und stellt die Übernahme des Universumshintergrunds wieder her. Ohne
Universums- oder Kampagnenbild bleibt der Tisch ohne Bildhintergrund.

Die Bilder werden geschützt in der Datenbank gespeichert und nur an
berechtigte Betrachter ausgeliefert, nicht über öffentliche
Mediathek-Adressen. Ein Ersatzbild entfernt das vorherige; auch beim
endgültigen Löschen des Universums oder der Kampagne werden die zugehörigen
Bilddaten gelöscht.
Für schnelle mobile Darstellung möglichst kleine Dateien verwenden.
Private Charakterporträts und eigene Bogenhintergründe sind seit 0.14.0
vorhanden; siehe [Abschnitt 14](14-portraets.md). Für diese Bilder bleiben historische Stände
erhalten, anders als beim austauschbaren Spieltischhintergrund.
