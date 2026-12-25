# 20. Geschenke, Verkauf und Tausch

[← Handbuchübersicht](../handbuch.md) · [← Öffentliches Weltlexikon mit PS Wiki](19-weltlexikon.md) · [Solo- und Gruppenabenteuer →](21-abenteuer.md)

## Auf dieser Seite

- [Handelsregeln einstellen](#handelsregeln-einstellen)
- [Exemplare oder Geld anbieten](#exemplare-oder-geld-anbieten)
- [Zustimmen und abschließen](#zustimmen-und-abschließen)
- [Abbrechen, Grenzen und Demo](#abbrechen-grenzen-und-demo)
- [Kontrollierte Übertragungen innerhalb eines Universums](#kontrollierte-übertragungen-innerhalb-eines-universums)

Seit Version 0.20.0 gibt es kontrollierten Handel mit aktivem **PS Community**.
Die Regeln legt die Spielleitung fest, nicht das Plugin für jede Runde gleich.

### Handelsregeln einstellen

- **Ältere Kampagnen ohne Universum:** **Rundeneinstellungen → Handelsregeln** öffnen.
- **Mit Universum:** Die Universumsleitung öffnet **Universen → Universum öffnen →
  Einstellungen → Handelsregeln**. Kampagnen übernehmen diese Regeln
  unverändert und können sie nicht lokal überschreiben.
- **Geschenk**, **Verkauf**, **Tausch** und **Geldgeschenk** einzeln erlauben
  oder ausschalten. Geldgeschenke werden nicht automatisch mit aktiviert.
- Unter **Nach Zustimmung beider Besitzer** zusätzliche Spielleiterfreigabe
  verlangen oder den direkten Abschluss wählen.
- **Handelsregeln speichern**.

Standardmäßig sind **alle Arten ausgeschaltet** und die zusätzliche Freigabe
ist voreingestellt. Jede gespeicherte Regeländerung macht bisher offene
Angebote nicht mehr ausführbar, auch wenn dieselben Arten gewählt bleiben.
Diese Angebote zuerst zurückziehen oder ablehnen und bei Bedarf neu erstellen.
Der Hilfeknopf neben **Handel** zeigt die aktuell erlaubten Handelsarten und
ob eine zusätzliche Freigabe nötig ist.

![Unabhängig aktivierte Handelsarten und zusätzliche Spielleiterfreigabe in der Demo](../images/33-handelsregeln.png)

### Exemplare oder Geld anbieten

1. Im Spielbereich den **eigenen Charakterbogen** öffnen, alternativ den
   eigenen privaten **Pen-&-Paper-Profilbereich**.
2. Unter **Handel → Neues Angebot** die erlaubte Handelsart wählen.
3. Eigene **handelbare, abgelegte Exemplare** auswählen, höchstens 100.
   Beim **Geldgeschenk** keine Exemplare auswählen. Gebundene,
   bereits reservierte oder aktiv/in einem Ausrüstungsantrag angelegte
   Exemplare können nicht angeboten werden.
4. Einen freigegebenen Charakter eines **anderen Besitzers derselben
   Kampagne** wählen. Nur dessen freigegebener Name wird zur Auswahl gezeigt,
   nicht Bogenwerte, Inventar oder Guthaben.
5. Beim **Verkauf** einen ganzen **Gesamtpreis für alle ausgewählten
   Exemplare** ab 1 eintragen. Beim **Geldgeschenk** einen ganzen Betrag ab 1
   eintragen; der Anbieter zahlt an den Empfänger. Gegenstandsgeschenk und
   Tausch verwenden **0**. Es gilt die konfigurierte Währung.
6. Angebot und Bedingungen bestätigen und **Handelsangebot erstellen** wählen.

Angebotene Exemplare sind bis zum Abschluss oder zur Ablehnung reserviert
und können nicht angelegt oder nochmals angeboten werden. **Geld wird nicht
reserviert:** Das tatsächliche Guthaben wird erst beim Abschluss geprüft.

### Zustimmen und abschließen

- **Geschenk/Verkauf/Geldgeschenk:** Der Empfänger öffnet den eigenen Bogen,
  prüft die gespeicherten Exemplare beziehungsweise den Betrag und nimmt
  verbindlich an.
- **Tausch:** Der Empfänger wählt zunächst seine eigenen zulässigen
  Gegenexemplare und bestätigt dieses Gegenangebot. Anschließend muss der
  ursprüngliche Anbieter den jetzt vollständig bestimmten Tausch bestätigen.
- Ist zusätzliche Spielleiterfreigabe eingestellt, bleibt der Vorgang
  **Wartet auf Spielleiterfreigabe**. Erst die Spielleitung bestätigt am
  betreffenden Bogen **Handel freigeben und abschließen**.
- Ohne zusätzliche Freigabe erfolgt der Abschluss nach der letzten nötigen
  Besitzerzustimmung. Die Spielleitung kann diese Zustimmung nicht ersetzen.

**Abgeschlossen** bedeutet: Gegenstände, gegebenenfalls Geld und alle nötigen
Protokolle sind gemeinsam gespeichert. Schlägt etwas fehl, bleibt nichts
teilweise übertragen. Volle Inventare, fehlendes Guthaben, entzogene
Mitgliedschaft oder geänderte Bedingungen führen zu einem ausdrücklichen Fehler.
Die Gegenstands-UUID und der eingefrorene Stand bleiben erhalten; auch offene
Ausrüstungsanträge werden angepasst, damit eine spätere Freigabe nichts
verdoppelt oder zurückholt. Empfangene Exemplare bleiben abgelegt.
Verkäufe und Geldgeschenke verwenden je nach Kontomodell getrennte Kampagnenkonten oder die
ausdrücklich eingebundenen gemeinsamen Basisguthaben, keine Ersatzkonten.

Besitzer sehen ihre betreffenden Angebote und Abschlüsse; die Spielleitung
sieht die Kampagnenvorgänge und deren zentrale Historie. Weitere Inventarteile
und fremde Kontostände bleiben privat. Veraltete Abschlussformulare und
Neuladen übertragen nichts ein zweites Mal.

### Abbrechen, Grenzen und Demo

Der Anbieter kann ein offenes Angebot **zurückziehen**, der Empfänger
**ablehnen**, die Spielleitung **als Spielleitung ablehnen**. Das löst die
Reservierungen, auch wenn inzwischen die Handelsregeln geändert wurden.
Ohne Community bleiben Angebote und Nachweise gespeichert und im Spielbereich
lesbar; alle wirtschaftlichen Änderungen einschließlich Handelsentscheidungen
sind inaktiv.

Es gilt **höchstens 100 konkrete Exemplare je Seite, dieselbe Kampagne,
unterschiedliche Besitzer** für den Spielerhandel.

In der Nebelhafen-Demo verkauft Mara den **Messingkompass vom Dock** für
**3 DM** an Jorin. Beide Besitzer stimmen zu; die Demo-Spielleitung gibt frei.
Mara besitzt anschließend **13 DM**, Jorin **6 DM** und genau dasselbe
Kompass-Exemplar. Der gebundene Bordausweis bleibt bei Mara. Der alte
Beschreibungstext des ausgegebenen Kompasses bleibt bewusst unverändert.

![Abgeschlossener Verkauf mit konkretem Exemplar, drei Dockmark und bestätigter Historie](../images/34-handel-abschluss.png)

Weiterlesen: [Demorunde mit Ergebnissen und Prüfbericht](../demokampagne.md) ·
[Technischer Überblick](../../README.md) · [Roadmap](../../ROADMAP.md).

### Kontrollierte Übertragungen innerhalb eines Universums

1. Die Universumsleitung öffnet **Universen → Universum öffnen →
   Einstellungen → Handelsregeln** und aktiviert **Kontrollierte Übertragungen zwischen
   Kampagnen dieses Universums erlauben**. Einstellungen speichern.
   Standardmäßig ist diese Freigabe ausgeschaltet.
2. Als für **beide Kampagnen** berechtigte Spielleitung oder Administration
   den Quellcharakter öffnen.
3. Unter **In eine andere Kampagne dieses Universums übertragen** konkrete
   handelbare, abgelegte Exemplare auswählen. Gebundene, reservierte oder
   wirksam/beantragt angelegte Exemplare sind gesperrt.
4. **Zielkampagne und Empfänger** wählen. Auch eigene Figuren in einer
   anderen Kampagne desselben Universums sind zulässig.
5. Den **Geldbetrag** eintragen: **0** für reine Gegenstandsübertragung.
   Für reine Geldübertragung keine Exemplare auswählen.
6. Auswahl, Betrag und Empfänger ausdrücklich bestätigen und
   **Übertragung bestätigen** wählen.

Die Formulare zeigen nur Ziele, die ebenfalls von dir verwaltet werden und
zum selben Universum gehören. Eine allein für die Quellkampagne berechtigte
Spielleitung kann nicht einseitig in fremde Kampagnen übertragen.
Spieler können diesen Verwaltungsweg nicht selbst auslösen.

Gegenstandsidentitäten und eingefrorene Werte bleiben erhalten. Lokale
geschützte Bilder werden in die Zielkampagne kopiert. Auch offene
Ausrüstungsanträge werden angepasst, damit Freigaben nichts zurückholen oder
verdoppeln. Enthaltene Bonusfelder müssen zu den Zielregeln passen.

Geldübertragungen verwenden ausschließlich dieselbe Universumswährung und
die bisherigen Kontorechte, auch bei tatsächlichen Basisguthaben.
Lokale Währungen werden nicht umgerechnet. Zwei Bögen desselben gemeinsamen
Basiskontos brauchen keine Übertragung: Ein solcher Geldvorgang wird abgewiesen,
nicht als zweites Guthaben ausgezahlt.

Inventare, Geld und Protokolle werden vollständig zusammen gespeichert oder
zurückgerollt. Reine Geldübertragungen ändern keine Inventare. Veraltete
Formulare und geänderte Freigaben werden abgewiesen; erneutes Absenden zahlt
nicht doppelt. Der Wiederholungsschutz bleibt in nativen Sicherungen erhalten.
**Übertragungen zwischen getrennten Universen sind ausgeschlossen.**
