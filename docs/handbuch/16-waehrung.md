# 16. Währung, Guthaben und Gegenstandsbindung

[← Handbuchübersicht](../handbuch.md) · [← Community-Profil, Gegenstände und Ausrüstung](15-gegenstaende-ausruestung.md) · [Gegner, NPCs und Universumsvorlagen →](17-bestiarium.md)

## Auf dieser Seite

- [Währung und Kontomodell einstellen](#währung-und-kontomodell-einstellen)
- [Beträge vergeben oder abziehen](#beträge-vergeben-oder-abziehen)
- [Gegenstände binden](#gegenstände-binden)

Dieser Bereich benötigt aktives PS Community. Die Währung schreibt kein
Spielsystem vor: Name und Kürzel sind frei, Beträge bleiben **ganze Einheiten**.

### Währung und Kontomodell einstellen

- **Mit Universum:** Unter **Universen → Universum öffnen → Einstellungen →
  Währung & Guthaben** wählt die Universumsleitung beziehungsweise Administration
  Name, Kürzel und Kontomodell.
- **Ältere Kampagnen ohne Universum:** Unter **Rundeneinstellungen → Währung & Guthaben**
  richtet die Kampagnenleitung eine eigene Währung ein.
- Zugeordnete Kampagnen übernehmen standardmäßig die Währung und das gewählte
  Modell aus dem Universum. Bei bewusst lokaler Zuordnung bleiben stattdessen
  die Kampagnenwährung, bestehenden Konten und Handelsregeln erhalten.
  Es gibt keine automatische Umrechnung oder Verdoppelung von Guthaben.

| Kontomodell im Universum | Wirkung und Buchungsrechte |
|---|---|
| Getrennt je Kampagnencharakter | Jede Runde hat ein eigenes Guthaben, auch bei gemeinsamen Charaktergrundwerten. Es bucht die jeweilige Kampagnenleitung. |
| Gemeinsam am Universumscharakter | Gemeinsam aufgenommene Basisbögen verwenden dasselbe Konto. Nur Universumsleitung beziehungsweise Administration buchen. Lokale Bögen und unabhängige Kopien erhalten kein Ersatzkonto. |

Vor der ersten Buchung kann die Universumsleitung das Modell wechseln.
Danach bleibt es fest, damit Guthaben weder verschwinden noch doppelt
verwendet werden. Name und Kürzel bleiben änderbar. Ein Wechsel der
Universumszuordnung ist mit bewusst beibehaltenen lokalen Konten möglich.
Bestehende Universumskonten lassen sich damit nicht lokal übernehmen; für
solche Übertragungen und Währungsumrechnungen gemeinsamer Universumskonten fehlt
weiterhin die gesonderte Migration.

![Lokale Währungseinstellungen der Nebelhafen-Demo mit Dockmark und ganzen Einheiten](../images/25-waehrungseinstellungen.png)

### Beträge vergeben oder abziehen

1. Als zuständige Spielleitung den Charakterbogen öffnen.
2. Unter **Guthaben → Guthaben vergeben oder abziehen** die Buchungsart wählen.
3. Einen **ganzen Betrag ab 1** und eine Begründung eintragen.
4. Betrag und Buchungsart ausdrücklich bestätigen und
   **Guthabenbuchung speichern** wählen.

Ein Kontostand darf zwischen **0 und 999999999** liegen. Nachkommastellen,
Überziehung und Überschreitung der Grenze werden abgewiesen. Ein veraltetes
Formular fordert zum Neuladen auf; es führt keine zweite Buchung aus.
Ohne erforderlichen Protokolleintrag wird auch das Guthaben nicht geändert.
Guthabenbuchungen verändern keine Charakterattribute oder Ressourcen.

Spieler sehen ausschließlich Guthaben ihrer eigenen zugänglichen Charaktere,
auch im privaten Community-Profil, aber keine Buchungsschaltflächen.
Kampagnenbuchungen stehen privat im Protokoll für Besitzer und aktuelle
Spielleitung. Den Verlauf gemeinsamer Konten verwaltet die Universumsleitung
im Universum. Alte Buchungen behalten damalige Bezeichnungen und Begründungen.

![Maras privates Guthaben von zehn Dockmark ohne Buchungsformular](../images/26-charakterguthaben.png)

### Gegenstände binden

Beim Erstellen oder Bearbeiten einer Gegenstandsvorlage unter
**Gegenstandsbindung** wählen:

- **Charaktergebunden:** Das konkrete Exemplar gehört zu diesem Charakter.
- **Handelbar:** Das Exemplar kann nach den eingestellten Handelsregeln
  angeboten werden.

Beim Ausgeben wird die Auswahl im Exemplar festgehalten. Ein späterer
Vorlagenwechsel verändert vorhandene Exemplare nicht. Die Handelsfunktion
seit 0.20.0 berücksichtigt diese Bindung; siehe [Abschnitt 20](20-handel.md). Eine manuelle
Geldbuchung ist kein automatischer Kauf.

Der Ausgangsstand der Währungsdemo enthält **Dockmark (DM)**: Mara erhält
12 DM, davon werden 2 DM mit Begründung für Vorräte abgezogen; ihr damaliger Stand beträgt **10 DM**.
Jorin erhält getrennt **8 DM**. Mara besitzt zusätzlich einen gebundenen
**Bordausweis der Morgenröte** und einen handelbar gekennzeichneten
**Messingkompass vom Dock**, beide ohne neue Werteboni.
Spätere Beute und Handel verändern diesen Stand; der aktuelle Abschluss
steht in [Abschnitt 20](20-handel.md) und im Demobericht.

Ohne verwendbares PS Community sind wirtschaftliche Änderungen inaktiv;
gespeicherte Guthaben und Gegenstände werden nicht gelöscht.
