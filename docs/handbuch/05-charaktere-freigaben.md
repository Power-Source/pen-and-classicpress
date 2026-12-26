# 5. Charaktere und Freigaben

[← Handbuchübersicht](../handbuch.md) · [← Regeln und Charakterfelder](04-regeln-charakterfelder.md) · [Würfeln →](06-wuerfeln.md)

Spieler öffnen ihre Kampagne im Spielbereich und erstellen dort ihren eigenen
Charakter. Spielleiter können auch Charaktere für andere Mitglieder erstellen.
Name und Felder werden serverseitig geprüft.

Die Spielleitung wählt die Vorgabe pro Kampagne; eigene Feldrechte können
diese Vorgabe für einzelne Werte ersetzen:

- **Mit Freigabe:** Spieleränderungen bleiben zunächst ein Antrag.
- **Direkt:** Spieleränderungen werden unmittelbar gültig.
- **Nur Spielleiter:** Ohne ausdrücklich freigegebene Einzelfelder können
  Spieler ihre Bögen lesen, aber nicht bearbeiten.

Im Freigabemodus zeigt die Charakterseite **„Gültiger Stand“** und gegebenenfalls
**„Offener Antrag“** getrennt. Spielleiter können **„Freigeben“** oder
**„Antrag verwerfen“** wählen. Eine Ablehnung verändert den gültigen Stand nicht.
Ein noch nicht freigegebener neuer Charakter kann nicht für Attributwürfe
verwendet werden.

![Protokoll der Erstanlage mit noch offenem Charakterantrag](../images/03-charakterfreigabe.png)

*Dies ist die historische Vorher-/Nachher-Ansicht von Maras Erstanlage:
Der Antrag war gespeichert, aber noch kein Wert freigegeben. Die spätere
Freigabe ist ein eigener Protokolleintrag.*

Neue Eingaben ersetzen die entsprechenden beantragten Werte. Direkte
Spieleränderungen genehmigen andere offene Werte nicht. Eine direkte Speicherung
durch den Spielleiter übernimmt die Werte sofort und entfernt einen offenen
Antrag. Ein Wechsel der Bearbeitungspolitik allein genehmigt keine Anträge.

Charakterbögen sehen derzeit nur Besitzer und aktuelle Spielleiter
beziehungsweise Administratoren, nicht automatisch die ganze Gruppe.
Gewöhnliche Bögen bleiben kampagnengebunden. Aus einem Universum übernommene
Bögen folgen dem ausdrücklich gewählten gemeinsamen oder unabhängigen Modus
und können zusätzliche lokale Zahlenauflagen besitzen; siehe [Abschnitt 3](03-universen-kampagnen.md).

Am geleiteten Spieltisch öffnet die Spielleitung unter **Bögen** einen
Charakter. Mit **Andere Charakterbögen öffnen** gelangt sie zurück zur
Auswahl. Bei gemeinsamen Basisbögen bleiben Grundwerte und lokale Auflagen
entsprechend den bestehenden Universums- und Kampagnenrechten getrennt.

### Verletzung, Gefangenschaft, Tod und andere Charakterfolgen

Unter **Universen → Universum öffnen → Einstellungen → Charaktere & Zustände →
Charakterzustände, Verletzung und Tod selbst regeln**
bestimmt die Universumsleitung die Regeln ihrer Welt. Es sind keine Zustände
und insbesondere keine Todesregel vorgegeben.

Vorhandene Zustände stehen als aufklappbare Karten bereit. Mit **Neuen Zustand
hinzufügen** öffnet sich ein leerer Editor. Die Berechtigungen und die
Abenteuerautomatik befinden sich getrennt oberhalb der Zustandskarten; der
Speicherknopf übernimmt weiterhin alle Änderungen gemeinsam.
Die Links **Basiswerte und Ressourcen bearbeiten** und **Erfahrung und Stufen
bearbeiten** führen direkt zu den entsprechenden Abschnitten des gemeinsamen
Universumsregelwerks.

Für jeden frei benannten Zustand lassen sich festlegen:

- Beschreibung der Folgen und verbleibenden Möglichkeiten.
- Normale Spielaktionen sperren und/oder neue Rundenbeitritte verhindern.
- Zahlenwerte und Attribute verändern, ohne Grundwerte zu überschreiben.
  Mit JavaScript lassen sich Feld und Änderung auswählen und hinzufügen.
  Alternativ gilt die Schreibweise pro Zeile: `Mut | -2`. Gleichnamige Felder
  lassen sich mit ihrer Feld-ID unterscheiden.
- Optional zusätzlich wirksam werden, **solange** eine bestimmte Ressource
  höchstens den gewählten Grenzwert hat. Erholung beendet diese automatische
  Wirkung wieder. **Null Punkte bedeuten ohne solche Regel nichts Zusätzliches.**

Gespeicherte Folgen funktionieren anders als diese dynamischen Ressourcenregeln:
Ein ausdrücklich gesetzter Zustand bleibt bis zu seiner Aufhebung erhalten,
auch wenn Ressourcen später steigen. Das eignet sich beispielsweise für einen
bleibenden Tod, eine Verletzung oder Gefangenschaft. Wer den automatischen
Schwellenzustand beenden will, muss die zugehörige Ressource erholen oder die
Regel ändern; bloßes Entfernen einer gespeicherten Folge ersetzt das nicht.

Die Universumsleitung entscheidet getrennt, ob Kampagnenleitungen **lokale**
Folgen und/oder **dauerhafte Universumsfolgen** setzen und aufheben dürfen.
Vorbereitete Abenteuerautomatik und Rettungsausnahmen müssen ausdrücklich
zugelassen werden. Die Universumsleitung behält ihre eigene Korrekturbefugnis.
Spieler können geschützte Folgen nicht durch Bearbeiten ihres Bogens entfernen.
Automatische Wirkungen aus Physikregeln benötigen dieselben Freigaben.

Im Universumsregelwerk kann die Leitung zusätzlich **Kampagnenabhängige
Zustandsvorlagen** freigeben. Dann kann die Kampagnenleitung eigene Vorlagen
innerhalb der Universumsbefugnisse bearbeiten und ausdrücklich auf die
Universumsvorgaben zurücksetzen. Gespeicherte Charakterfolgen bleiben dabei
erhalten. Wird die Freigabe entzogen, sperrt eine lokale Abweichung neue
Spiele, bis sie zurückgesetzt oder erneut freigegeben wird.

Neue Spielrunden erhalten beim Anlegen einen eigenen Stand der Zustandsvorlagen.
Spätere Änderungen der Vorlagen gelten für neu angelegte Runden, nicht
nachträglich für deren bereits vorbereitete Definitionen. Widerruft die
Universumsleitung eine Befugnis oder die Automatik, gilt dieser Widerruf auch
für bestehende Runden. Ältere Runden ohne gespeicherten Vorlagenstand verwenden
weiterhin die aktuellen Universumsregeln. Bereits gespeicherte dauerhafte
Folgen bleiben am gemeinsamen Universumsbogen bestehen.

**Lokal** bezieht sich auf genau diesen Kampagnen-/Rundenbogen; eine andere Runde
übernimmt diese Folge nicht. **Dauerhaft** schreibt am verbundenen Universumsbogen
und wirkt dadurch auch in dessen anderen gemeinsamen Bögen. Unabhängige Kopien
und Bögen ohne gemeinsame Basisverbindung schreiben keine vermeintlich
dauerhaften Folgen an eine fremde oder ehemalige Quelle.
Ist derselbe Zustand gleichzeitig lokal und dauerhaft gespeichert, wird er
nur einmal wirksam; der dauerhafte Stand hat Vorrang. Beide Zuordnungen bleiben
getrennt korrigierbar, das Aufheben einer Zuordnung entfernt die andere nicht.

In der Spielverwaltung zeigt der Charakterbogen unter **Charakter** die
berechtigten Korrekturformulare. „Zustand aufheben / heilen / wiederbeleben“
entfernt die gewählte gespeicherte Folge, löscht aber niemals die Figur.
Vorlagenänderungen überschreiben keine bereits gespeicherten Folgen:
Diese lassen sich ausdrücklich aktualisieren oder aufheben.

Bei einer Abenteuerentscheidung enthält **Charakterfolgen und Rettungsaktionen**
die Voraussetzungen, gezielten Ausnahmen von Aktionssperren und Folgen bei
Ausführung, Erfolg oder Misserfolg. Diese betreffen nur die handelnde Figur,
nicht automatisch die ganze Gruppe. Beispielsweise kann eine misslungene Probe
„Gefangen“ setzen und eine spätere Fluchtentscheidung gerade diese Sperre
überwinden und den Zustand aufheben. In einer Gruppe müssen gesunde Mitspieler
den Zustand des Handelnden nicht selbst haben, um seine Rettung zu unterstützen.
Ändert die Universumsleitung Befugnisse oder die verwendete Zustandsschablone,
müssen nicht mehr passende automatische Folgen für neu vorbereitete Runden
neu vorbereitet/veröffentlicht werden; sie werden nicht still durch
Ersatzregeln ausgeführt.

Am Spieltisch und Bogen bleiben eigene Folgen sichtbar. Unzulässige Aktionen
sind gesperrt; gültige vorbereitete Rettungsaktionen bleiben nutzbar.
In einer Spielrunde aktualisiert der Spieltisch die eigenen Folgen regelmäßig
über seine geschützte Schnittstelle, auch wenn sie anderswo geändert wurden.
Andere Teilnehmende erhalten darüber keine privaten Folgen deiner Figur.
**Gewonnen**, **Verloren** und **Neutral abgeschlossen** sind davon unabhängig:
Ein Ziel kann scheitern, obwohl alle überleben, oder erreicht werden, obwohl
eine Figur stirbt. Ressourcen, Folgen und Verlauf bleiben nach Abschluss bestehen.
Sicherungen enthalten die neuen Vorgaben, gespeicherten Folgen und Protokolle.
Die Solo-Demo wurde durch diese Erweiterung nicht umgeschrieben. Auf einen
späteren ausdrücklichen Spielauftrag wurde sie regulär gewonnen abgeschlossen;
Jona hat danach Ausdauer 7/10.
