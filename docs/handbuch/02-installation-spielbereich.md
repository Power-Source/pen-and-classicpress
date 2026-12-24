# 2. Installation und Spielbereich

[← Handbuchübersicht](../handbuch.md) · [← Ist das schon spielbar?](01-ueberblick.md) · [Kampagnen und Mitglieder →](03-universen-kampagnen.md)

## Auf dieser Seite

- [Der Spieltisch](#der-spieltisch)
- [Anwesenheit und kurze Pausen](#anwesenheit-und-kurze-pausen)
- [Rundenchat](#rundenchat)

1. Plugin auf der gewünschten Website aktivieren. In einem Netzwerk auf die
   richtige Unterwebsite achten.
2. Eine normale Seite anlegen und genau einmal `[ps_pen_paper]` einfügen.
3. Standardmäßig erscheint der Spielbereich im normalen Inhaltsbereich des
   Theme-Seitenlayouts. Optional im Seiteneditor die Vorlage
   **„Pen & Desktop – Vollbild“** auswählen, wenn der Spielbereich unabhängig
   vom Theme als Vollbild laufen soll.
4. Die Seite veröffentlichen und angemeldet öffnen.
5. Bei Seiten-Caches oder CDNs die Seite **einschließlich ihrer
   Abfrageparameter vom Caching ausschließen**.

### Seitenlayout auswählen

Die Auswahl findest du im Seiteneditor unter **Seitenattribute → Vorlagen**:

- **Standardvorlage** zeigt den Spielbereich im normalen Inhaltsbereich des
  aktiven Themes.
- **Pen & Desktop – Vollbild** verwendet stattdessen das eigenständige
  Vollbildlayout des Plugins.

Die Einstellung gilt nur für die jeweilige Spielbereich-Seite. Sie verändert
weder die Kampagne noch den Spielstand.

Auf unserer Entwicklungswebsite besteht der
[Spielbereich](http://ps-dev.local/pen-paper/spielbereich/) bereits.
Das Plugin legt eine solche Seite nicht automatisch an.

Standardmäßig erhalten Gäste eine Anmeldeaufforderung. Die Spielleitung kann
einen separaten Teaser ausdrücklich freigeben; der Spieltisch bleibt trotzdem
geschützt. Eine öffentliche Spielseite macht interne Kampagnendaten nicht öffentlich.

![Automatisches Soloabenteuer auf dem Holztisch mit Szenenkarte, Maras Antwort und zwei Aktionen](../images/35-solo-spieltisch.png)

*Ausschnitt aus Maras echter Spieleransicht. Zusätzliche Einstellungen für
Spielleiter sind dort nicht eingeblendet.*

### Der Spieltisch

Der Einstieg ist die **Game-Lounge**. Bei mehreren Universen wählst du eine Welt
und öffnest deren Kampagnen. **Meine Kampagnen und laufenden Spiele · alle
Universen** bleibt unabhängig von dieser Auswahl sichtbar.

Die obere Bereichsauswahl trennt **Spielen** und **Spielleitung**.
Auch Administratoren beginnen unter **Spielen**. Verwaltungsformulare gehören
nicht in die Lounge oder die normale Rundenauswahl. **Spielleitung** erscheint
nur für Berechtigte; eine fremde Kampagne lässt sich damit nicht verwalten.
Unter **Spielleitung → Kampagnen → Vorbereiten** findest du Regeln, Szenen,
NPCs/Gegner, Spielleitermappe, Bögen, Spielangebote und Zugangseinstellungen.
**Spielrunden leiten** führt zu den Runden. Beim Speichern bleibt der Bereich
erhalten; über **Spielen** wechselst du bewusst zurück.

Unter **Spielen** erhältst du auch mit einem Leitungskonto keine eingebetteten
Vergabe-, Freigabe-, Guthaben- oder Auflagenwerkzeuge im Charakterbogen.
Die Würfelauswahl enthält nur eigene Figuren. Protokolle verbergen fremde private
und geheime Leitungseinträge; eigene private Würfe bleiben lesbar.
Gruppenstände setzen die eigene Teilnahme voraus. Auf Karten lassen sich hier
nur eigene zugewiesene Marker bewegen; diese Grenze gilt auch nach
automatischen Aktualisierungen. Entwurfsbilder bleiben im Leitungsbereich.

**Stand der Überarbeitung:** Getrennte Einstiege, Vorbereitungsbereiche und diese
verschachtelten Ansichten sind umgesetzt. Die abschließende Prüfung aller
Altansichten, weiterführende Automatik und die beiden weiteren
vereinfachten Spielerwege sind noch offen. Der direkte Soloeinstieg, Freundesgruppen und die
ansichtsbezogene Chatmoderation sowie vorbereitete NPC-Reaktionen sind umgesetzt;
siehe [Roadmap](../../ROADMAP.md).
Die älteren Abbildungen weiter unten zeigen teilweise noch die gemischte Ansicht.

#### Gemeinsame Spielfläche

Soloabenteuer, automatische Gruppen und geleitete Runden öffnen denselben
Spieltisch. Ohne hinterlegte Grafik bleibt eine Holzfläche sichtbar.
Im automatischen Abenteuer liegen die aktuelle Szene, die letzte öffentliche
NPC-Antwort und **Deine Aktionen** als getrennte Karten auf dem Tisch.
Eine Szenengrafik stammt aus dem gespeicherten freigegebenen Abenteuerstand,
nicht aus einem später bearbeiteten Entwurf. Geleitete Runden verwenden weiterhin
ihre freigegebene interaktive Karte, sofern eine ausgewählt wurde.

Eigene Werte und Ressourcen bleiben kompakt erreichbar; **Würfel**,
**Mitspieler** und **Rundenchat** öffnen die zugehörigen Werkzeuge.
**Runde & Teilnahme** enthält unter anderem Pause, Fortsetzen und Austritt.
Die vollständigen Verläufe und Durchlaufregeln sind zunächst eingeklappt.

Auf breiten Bildschirmen stehen Gruppe, Spielfläche und Sitzung nebeneinander.
Die beiden Seitenbereiche lassen sich oben ein- und ausblenden; ihre
Trennlinien können mit Maus oder Pfeiltasten verschoben werden. Chat, Würfel,
Handbuch, Handouts und Verlauf sind über die Sitzungsleiste erreichbar. Der
Charakterbogen öffnet sich über dem Tisch. Auf schmalen Bildschirmen liegen
die Werkzeuge in der unteren Leiste. Die Karte bleibt optional.

Beim Wechsel der Bereiche bleiben die geöffneten Inhalte auf der Seite.
Der Physikgenerator nutzt weiterhin die vorhandenen Schnittstellen der
Universumsphysik. Würfe, Änderungen an bestehenden unabhängig bearbeitbaren
Kampagnenbögen, Kampagnenauflagen, Charakterfreigaben und Inventaraktionen werden
ohne Seitenwechsel auf dem Server gespeichert. Feldrechte und ausstehende Freigaben
gelten weiterhin. Auflagen verändern nicht den gemeinsamen Basisbogen. Änderungen
in anderen Inventarformularen müssen vor einer Inventaraktion gespeichert werden.
Andere Formulare speichern noch nicht alle inline. Bleibt nach dem Speichern eine
Antwort aus, prüfe den aktuellen Stand, bevor du den Vorgang wiederholst.

![Spieleransicht der geleiteten Sturmlicht-Runde mit Juna, zwei Testpersonen und der Hafenszene](../images/46-sturmlicht-spieltisch.png)

*Frühere Browseraufnahme der lokalen Proberunde: Die Spielleitung hat die Hafenszene
angezeigt und eine Ausdauerwirkung für Juna bestätigt. Die abgebildeten
Spielerkonten sind Testkonten.*

**Mein Bogen** öffnet direkt die bereits gewählte Rundenfigur mit ihrem
Porträtbereich und den eingerichteten Ausrüstungsslots. Eine erneute
Charakterauswahl ist nicht nötig. **Bogen schließen** führt unmittelbar zum
selben Tisch zurück. Werte, Inventar und Bearbeitung bleiben eigene Bogenreiter.
Ohne hinterlegtes Porträt erscheint ein Platzhalter; leere Slots bleiben als
solche erkennbar. Berechtigte können im Leitungsbereich weiterhin fremde
Charaktere auswählen.

![Direkt geöffnete Rundenfigur mit Bogen-schließen-Schaltfläche und sechs leeren Ausrüstungsslots; Jona hat noch kein Porträt](../images/37-rundencharakter.png)

Bei schmalerem Browser stehen die eigenen Werte als kompakte Leiste über dem
Tisch; die Teilnehmerliste lässt sich über **Mitspieler** öffnen.
Die folgende Aufnahme zeigt den unveränderten Demostand bei 767 Pixeln
Browserbreite. Globale Debug-Einblendungen wurden nur für die Aufnahmen
ausgeblendet, nicht am Plugin oder an der Website abgeschaltet.

![Schmale Spieltischansicht mit kompakter Charakterleiste und getrennten Szenen- und Aktionskarten](../images/36-solo-spieltisch-schmal.png)

#### Ein Spiel beginnen

- **Meine Charaktere** öffnet dein Charakterprofil.
- **Weltwiki öffnen** erscheint, wenn ein Weltlexikon verknüpft ist.
- An den Kampagnen findest du **Story / Einleitung**, **Regelwerk**, **Handouts**
  und **Spielverlauf**.
- **Spielmodus wählen** zeigt nur die von der Leitung angebotenen Spielarten:
  **Mit Spielleiter**, **Solo-Abenteuer** und **Automatisches Gruppenabenteuer**.
  Automatische Abenteuer müssen für den jeweiligen Modus veröffentlicht sein.
- Unter **Solo-Abenteuer** wählst du Abenteuer und eigenen freigegebenen Charakter.
  **Solo spielen** beginnt direkt mit der ersten Szene, ohne Wartebereich.
  Unter **Meine laufenden Spiele** setzt du einen gespeicherten Stand fort.
- Unter **Automatisches Gruppenabenteuer** wählst du Abenteuer, eigene
  Universumsfigur und PS-Community-Freunde. Diese nehmen ihre Einladung in der
  **Game-Lounge** mit einer eigenen freigegebenen Figur desselben Universums an.
  Erst danach startet der Gastgeber das gemeinsame vorbereitete Spiel.
  Fehlender Kampagnenzugang benötigt weiterhin die vorgesehene Freigabe und Annahme.
- Bei geleiteten Spielen öffnest du weiterhin eine bestehende Runde
  oder legst, soweit erlaubt, einen **Wartebereich** an. Dort wählen die
  Teilnehmer ihre Charaktere; **Spiel starten** beginnt die Runde.
  Prüfe die automatisch angezeigte Szene: Unter **Vorbereiten & verwalten →
  Szenen, Karten & Abenteuer vorbereiten** kannst du eine andere freigegebene
  Szene mit **Am Tisch anzeigen** auswählen.
- **Einladungen** kannst du annehmen oder ablehnen. Vor der Annahme erhältst du
  keine internen Kampagnendaten.
- **Kampagne verlassen** beendet nach Bestätigung deine Mitgliedschaft und
  aktiven Rundenteilnahmen. Charaktere und bisheriger Verlauf bleiben erhalten.
  Eine einzelne neue Runde verlässt du dort über **Runde verlassen**.

Die Universumsleitung kann unter **Spielleitung → Universen → Universum bearbeiten**
eine optionale **Welteinleitung für die Game-Lounge** eintragen. Diese ist für
alle angemeldeten Personen sichtbar, denen die Welt angeboten wird. Geheimnisse
gehören ausschließlich in die getrennte **Interne Weltbeschreibung**.
Die Lounge übernimmt die optionalen Farben des ausgewählten Universums.

Unter **Spielarten anbieten** stellt die Leitung die angebotenen Modi ein und
erlaubt oder verbietet neue automatische Runden durch Spieler. Geleitete Runden
startet die Spielleitung; Solo spielt der Besitzer des gewählten Charakters.
Eine automatische Gruppe organisiert ihr Gastgeber, ohne dadurch Charaktere,
Regeln oder Geheimnisse verwalten zu dürfen. Jeder Teilnehmer kann eine
angebotene Abenteuerentscheidung direkt ausführen.

Die vorbereitete Kampagne bleibt eine Vorlage. Jede Runde erhält ihren eigenen
Spielstand, ihre Szenen, Karten, Spielzüge und Protokolle. Werte, Ressourcen und
Inventar deiner Figur bleiben mit ihrem Universumsbogen verbunden; beim Beitritt
entstehen keine Gegenstandskopien. Ein Charakter kann nur an einer laufenden
Runde gleichzeitig teilnehmen. Während einer Pause können Spieler beitreten,
austreten oder einen anderen passenden Charakter auswählen. Das Abschließen
einer Runde ersetzt nicht den tatsächlichen Erfolg eines unvollendeten Abenteuers.

Bereits vorhandene Spiele werden nicht automatisch umgebaut. Bei der
Wiederherstellung einer Rundensicherung werden frühere Rundenverknüpfungen
archiviert: Die importierte Kampagne wird nicht automatisch als laufende Runde
einer möglicherweise fremden Vorlage aktiviert.

Die Sitzungsleiste am Spieltisch führt zu Bögen, Würfeln, Handbuch,
Handouts, Verlauf und Mitspielern. Auf kleinen Bildschirmen erscheint sie unten
und lässt sich seitlich verschieben. Der Spieltisch nutzt das Browserfenster;
über „Spiele wechseln“ verlässt du ihn wieder. Eine aktive Szenenkarte bildet
die Arbeitsfläche, Szenentext und Kartenwerkzeuge liegen darüber. Ohne
aktive Szene bleibt die Fläche neutral oder zeigt das eingerichtete Hintergrundbild.
Unter der Karte stehen Erzählungen, Physiknachrichten und das scrollbare
Spielprotokoll. Über „Verlauf“ gelangst du direkt zum Protokoll.
„Mein Bogen“ öffnet den gegliederten Charakterbogen mit Profil,
Attributen und Ressourcen. Spielleiter sehen unter „Bögen“ auch die Bögen
ihrer Spieler und offene Anträge. Der Bogen öffnet sich über dem Spieltisch;
Würfel, Handbuch und Handouts erscheinen auf breiten Bildschirmen
in der Sitzungsleiste und auf schmalen über dem Tisch. Über „Schließen“
oder Escape kehrst du zum Tisch zurück. „Bogen öffnen / bearbeiten“ führt zum
privaten Detailbogen.
Das eigentliche Eingabeformular wird dort erst über „Bogen bearbeiten“ geöffnet.

![Spielleitungsansicht der Sturmlicht-Runde mit eingeblendetem Regelhandbuch](../images/47-sturmlicht-desktop.png)

*Die Aufnahme zeigt die frühere Anordnung der Werkzeugleiste.*

Die Spielleitung bestimmt unter „Wer ist am Zug?“ einen Teilnehmer oder
„Freies Spiel“. Der Zugmarker wird für die Gruppe aktualisiert und im
Protokoll festgehalten. Er ist keine automatische Initiativeberechnung.

### Anwesenheit und kurze Pausen

- „Anwesenheit teilen“ freiwillig aktivieren. Sonst steht dort „Nicht gemeldet“.
- Für eine Pause eine optionale kurze Notiz wie „Küche“ eingeben und
  „Kurze Pause / AFK“ drücken.
- Mit „Wieder da“ zur aktiven Anwesenheit zurückkehren.
- „Status nicht mehr teilen“ beendet die Anzeige.

Die Aktualisierung erfolgt bei sichtbarer Seite alle 30 Sekunden. Mehr als
zwei Minuten ohne Meldung bedeutet „Offline“, nicht zwingend eine Abmeldung.
AFK wird durch Hintergrundmeldungen nicht aufgehoben und überspringt keinen
Zug. Es gibt keine Anwesenheitshistorie; aktuelle Meldungen laufen nach
höchstens einem Tag aus. Verbindungs- und Browserpausen können die Anzeige
verzögern.

### Rundenchat

„Rundenchat“ öffnet die Chatbox in der Bildschirmecke. Auf breiten Bildschirmen
kannst du sie mit „Chat in die Sitzung einfügen“ in die Sitzungsleiste verschieben
und anschließend wieder auf die Spielfläche legen. Nachrichten und
Moderation stammen aus PS Chat. Leitungskonten moderieren ihren Raum nur im
bewusst geöffneten Bereich **Spielleitung**, nicht unter **Spielen**. Das gilt
auch bei nachgeladenen Nachrichten; der gemeinsame Raum bleibt unverändert.
Zugang haben nur aktuelle Kampagnenmitglieder sowie Website-Administratoren.
Eine getrennte Anmeldung zu einzelnen Sitzungen gibt es noch nicht.

![Echte Spielernachricht im eingebetteten PS Chat](../images/11-rundenchat.png)

Erforderlich ist PS Chat mit den im
[technischen Überblick](../../README.md#optionaler-rundenchat-mit-ps-chat)
beschriebenen Spieltisch-Schnittstellen. Ohne passende Integration erscheint
ein Hinweis. Chatverlauf und Spielprotokoll sind getrennt; Würfelergebnisse
werden nicht automatisch als Nachrichten übertragen.
