=== PS Pen & Desktop ===
Contributors: PSOURCE
Tags: pen-and-paper, roleplaying, classicpress, wordpress, psource
Requires at least: 6.0
Requires CP: 2.7
WordPress: 7.1.4
ClassicPress: 2.8.0
Stable tag: 1.0.2
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ein universeller Pen-and-Paper-Baukasten für WordPress und ClassicPress. Spielleitungen gestalten eigene Universen, Regelwerke, Charaktere und Abenteuer.

== Description ==

**Beta-Version 1.0.2:** PS Pen & Desktop befindet sich in der Beta. Das Plugin ist für Tests und Rückmeldungen gedacht. Vor dem Einsatz mit wichtigen Spielständen bitte eine Sicherung anlegen.

PS Pen & Desktop gibt Spielleitungen Werkzeuge an die Hand, um eigene Pen-and-Paper-Welten und Kampagnen auf WordPress oder ClassicPress zu verwalten. Es schreibt weder ein bestimmtes Regelwerk noch eine Geschichte vor.

Funktionen umfassen:

* Universen mit zugeordneten Kampagnen und vererbbaren, festen oder freigegebenen Regeln.
* Konfigurierbare Charakterbögen, Attribute, Ressourcen, Ausrüstung und Zustände.
* Integrierte Würfelwürfe mit geschütztem Spielprotokoll.
* Szenen, Kapitel, Handouts, NPCs, Begegnungen und vorbereitete Abenteuer.
* Programmierbare Universumsphysik mit wiederverwendbaren Physikregeln, Ereignisauslösern und einem gemeinsamen Symbolindex.
* Spieltisch mit optionaler Karte, Gruppenmarkierungen und interaktiven Erzählungen.
* Freigaben und getrennte Verwaltungsansichten für Spielleitung und Spieler.
* Spielrunden, Solo- und Gruppenabenteuer sowie optionale Wirtschaft und Handel.
* Frontend-Spielbereich im Theme-Seitenlayout oder optional als Plugin-Vollbild.

Wirtschaft, Inventar, Handel und bestimmte Profilfunktionen benötigen das optionale Plugin PS Community. Ohne diese Integration bleiben die übrigen Kampagnen- und Spielwerkzeuge verfügbar.

== Beta-Status ==

Diese Version ist eine Beta und noch nicht für den produktiven Einsatz mit ungesicherten oder unersetzbaren Spielständen vorgesehen. Funktionen und Bedienabläufe können sich aufgrund von Testerfeedback ändern. Bitte melde Fehler mit einer Beschreibung der Schritte und der verwendeten WordPress- oder ClassicPress-Version.

Automatische Kämpfe sind nicht enthalten. Das Plugin ist ein Baukasten und liefert kein festes Regelwerk oder vorgefertigtes Rollenspiel.

== Installation ==

1. Das Plugin-Verzeichnis `pen-and-classicpress` in das Verzeichnis `/wp-content/plugins/` hochladen oder das Plugin-ZIP über die Plugin-Verwaltung installieren.
2. PS Pen & Desktop in der Plugin-Verwaltung aktivieren.
3. Eine Seite mit dem Shortcode `[ps_pen_paper]` als Spielbereich veröffentlichen. Standardmäßig wird das Theme-Seitenlayout verwendet; für Plugin-Vollbild im Seiteneditor die Vorlage „Pen & Desktop – Vollbild“ auswählen.
4. Berechtigungen, Universen und Kampagnen in der Plugin-Verwaltung einrichten.

Für optionale Freundes-, Profil-, Inventar-, Wirtschafts- und Handelsintegrationen PS Community installieren und die jeweils benötigten Module aktivieren.

== Frequently Asked Questions ==

= Ist ein bestimmtes Rollenspielsystem enthalten? =

Nein. Die Spielleitung erstellt eigene Regeln, Charakterfelder, Welten und Abenteuer.

= Ist PS Community erforderlich? =

Nein. Grundlegende Kampagnen-, Regel-, Würfel- und Abenteuerfunktionen arbeiten unabhängig. Bestimmte optionale soziale und wirtschaftliche Funktionen benötigen PS Community.

= Ist das Plugin bereits für produktive Spielstände vorgesehen? =

Die Version 1.0.2 ist eine Beta. Vor dem Testen und vor Änderungen an wichtigen Spielständen wird eine aktuelle Sicherung empfohlen.

== Changelog ==

= 1.0.2 =
* Handbuch in thematisch gegliederte Einzelseiten mit Inhaltsübersicht und Querverweisen aufgeteilt.
* Universumsansicht um eine Übersicht mit sichtbaren Kampagnen und Spielrunden sowie einen eigenen Einstellungsbereich ergänzt.
* Einstieg in ein Universum eindeutiger als „Universum öffnen“ bezeichnet.
* Für jedes verwaltbare Universum einen eigenen Untermenüpunkt im Plugin-Adminmenü mit getrennten Verwaltungsseiten für Kapitel, Kataloge, Regelwerk, Weltwerkzeuge und Einstellungen ergänzt.
* Kompakte Universums-Toolbar mit Bereichsnavigation, berechtigungsabhängiger Suche und integriertem Bereichsfilter, kontextbezogener Handbuchhilfe sowie Symbol-Schnellaktionen für Gegenstände und Bestiarium ergänzt.
* Universumseinstellungen in responsive Unterbereiche gegliedert; gemeinsame Charakter-, Freigabe- und Galerievorgaben bleiben beim Bereichswechsel erhalten und werden zusammen gespeichert.
* Responsive Universumsnavigation mit Symbolen und zugänglichen Beschriftungen ergänzt; auf schmalen Bildschirmen öffnet ein Menü die kompakten Symbole.
* Universumskapitel mit Schlagwörtern angelegt und Kampagnen organisatorisch zugeordnet, ohne deren Inhalte oder Mitgliedschaften zu verändern.
* Bestiariumsvorlagen können in der Kampagne vorgeschlagen oder direkt veröffentlicht werden; die Freigabe ist unabhängig von der Itemfreigabe einstellbar.
* Universumsphysik mit bearbeitbaren Ereignis-Tags und Auslöservorlagen, Tag- und Wertvergleichen sowie einer Regelübersicht ergänzt. Zahlenfelder und erlaubte Würfel lassen sich als Rechenschritte auswählen.
* Physikübersicht um Suche, Statusfilter, Vorlagenbeschreibungen und Pflichtbeschreibung für bearbeitete Regeln erweitert; ältere Regeln bleiben lesbar. Fehlgeschlagene Speichervorgänge werden im Editor angezeigt.
* Physikregeln können zusätzlich als strukturierter Text bearbeitet werden; Auswahlvorschläge, Prüfungen und Kommentare ergänzen die bestehenden Bausteine. Die Verarbeitung bleibt auf die bereits angeschlossenen Regeltypen beschränkt.
* Bearbeitbare Startentwürfe für Heilung und Angriff ergänzen einfache Figurenwirkungen; das betroffene Feld wird ausdrücklich gewählt.
* Prozentuale Figurenwirkungen mit wählbarem Bezugswert und Rundung ergänzt. Fehlermeldungen für Auslöser und Basis-Tags erscheinen im Dialog und markieren erkannte Feldfehler.
* Auslöser können alle erforderlichen, mindestens eines von alternativen und ausgeschlossene Tags gleichzeitig prüfen; bestehende Auslöserfassungen bleiben gültig.
* Eintragsfilter für Gegenstände und Bestiariumsreaktionen verwenden stabile Vorlagen-Tags. Ältere Gegenstandsexemplare können ihre Identität bei eindeutiger Herkunft zur Laufzeit auflösen; mehrdeutige Zuordnungen werden abgelehnt.
* Neue Belege für ausgelassene Gegenstandsphysik enthalten die geprüfte Regelfassung und den Filterkontext. Ältere Belege bleiben lesbar.
* Gemeinsame Engine um einen Symbolindex mit stabilen Kennungen für Tags, Kategorien, Quellen und Physikregeln sowie um verschachtelte, wiederverwendbare Regelabläufe erweitert.
* Physikregeln für Gegenstandsnutzung, NPC-Reaktionen, Erzählungsauswahl und Kartenereignisse angebunden; Vorschauen, Wirkungen und Belege verwenden die bestehende Engine.
* Geltung automatischer Universumsregeln für das gesamte Universum, ausgewählte Kapitel oder die Auswahl in Kampagnen konfigurierbar gemacht. Runden- und Kampagnenregeln lassen sich am Spieltisch inline bearbeiten.
* Universumsspezifische Zeitrechnung und zeitabhängige Physikabläufe ergänzt.
* Spieltisch mit Inline-Charakterbearbeitung und Freigaben, Inventaraktionen, Regelhandbuch und Physikgenerator ausgebaut. Optionaler PS-Chat bleibt auf der Spielfläche erreichbar.
* Szenen um neutrale Fläche, Bild- und interaktiven Kartenmodus, getrennte Rasteroptionen, vorbereitbare Gruppenmarkierungen und einstellbare Kartenhinweise erweitert. Tischvorlagen und Akzentfarbe sind pro Universum wählbar.
* Erzähltexte am Tisch mit Auswahlmöglichkeiten und optionalen Antworten ergänzt; Texte lassen sich in der Spielleitermappe oder im Universumskatalog zur Wiederverwendung sichern.
* Fehlerbehandlung und Integrationstests für Physik, Spieltisch, Freigaben, Kataloge und Sicherungen erweitert. Ein vollständiger Mehrspieler-Livetest steht noch aus.

= 1.0.1 =
* Plugin in PS Pen & Desktop umbenannt; bestehende technische Kennungen und Shortcodes bleiben erhalten.
* Universumsansicht um eigene Bereiche für Einstellungen, Itemkatalog und Bestiarium ergänzt.
* Geschützte Universumsgalerie mit konfigurierbaren Schlagwörtern und optional exklusiv vergebenen Avataren eingeführt.
* Galeriebilder für Gegenstände nach Item- und Slot-Schlagwörtern filterbar gemacht; ausgewählte Bilder werden geschützt kopiert.
* Zentralen Universums-Itemkatalog mit Suche, Filtern und Detail- und Bearbeitungsdialogen ergänzt. Kampagnenleitungen können Gegenstände je nach Universumseinstellung direkt anlegen oder zur Freigabe vorschlagen.
* Frei konfigurierbare Ausrüstungsslots, Slotbeschränkungen und Wertvoraussetzungen für Gegenstände erweitert.
* Bestiarium als Galerie mit Suche und Filtern, Details und Bearbeitung sowie spielbaren Vorlagen und optionalen Beutetabellen ausgebaut.
* Gegenstandsaktionen um konfigurierbare Würfelergebnisbereiche, unterschiedliche Wirkungen und Verbrauchsregeln sowie zufällige Erzähltexte erweitert. Erhaltene Gegenstände bleiben erneut verwendbar; Ergebnis und Text werden protokolliert.
* Gegenstandsproben mit Ergebnisbereichen auch für erlaubte Profilaktionen und nach erforderlicher Freigabe aktiviert.
* Sicherungen und Wiederherstellung um neue Galerie-, Avatar-, Gegenstands- und Bestiariumsdaten ergänzt.
* Handbuch mit Abbildungen und Integrationstests für Kataloge, Ausrüstung, Gegenstandswirkungen und Universumsgalerie erweitert.

= 1.0.0 (Beta) =
* Erste Beta-Version des universellen Pen-and-Paper-Baukastens.
* Universen, Kampagnen, Charaktere, Regeln, Würfel, Spielprotokolle und Abenteuerwerkzeuge.
* Feste und freigegebene Vererbung von Charakterregeln, Zuständen sowie Wirtschaft und Handelsregeln.
* Import und Export von Kampagnensicherungen mit Vorschau und Bestätigung.
