# Universumsphysik

[← Handbuchübersicht](../handbuch.md) · [Regeln und Charakterfelder](04-regeln-charakterfelder.md)

In der **Universumsphysik** erstellst du Physikregeln für Ereignisse im
Universum. Regeln lassen sich aus Bausteinen zusammensetzen und andere
gespeicherte Regeln aufrufen. So kannst du gemeinsame Berechnungen wie
Nahkampfschaden definieren und sie in Regeln für Waffen, Gegenstände,
Bestiariumseinträge oder Situationen wiederverwenden.

## Physikregel erstellen

Eine Physikregel hat einen Namen, eine Beschreibung und einen Ablauf aus
Bausteinen. Die Bausteine werden von oben nach unten ausgewertet. Je nach
Regel kannst du Werte übernehmen, Variablen speichern, rechnen, Bedingungen
prüfen, würfeln, Werte begrenzen oder Figurenwerte verändern. Ein
Wenn-/Sonst-Baustein erlaubt unterschiedliche Abläufe für erfüllte und nicht
erfüllte Bedingungen.

Gespeicherte Regeln kannst du als Makro aufrufen. Makros werden beim Lauf
live aufgelöst und teilen ihre Laufzeitvariablen mit dem aufrufenden Ablauf.
Fehlende oder zyklische Aufrufe werden verhindert. Die Variablen gelten nur
während dieses Laufs.

## Einträge, Tags und Ereignisse

Gegenstands- und Bestiariumseinträge besitzen eindeutige Eintrags-Tags. Über
diese Kennungen kann eine Regel Werte, Eigenschaften und Tags des passenden
Eintrags auswählen. Kategorien und weitere Tags können zusätzlich als
Selektoren dienen. So kann eine Regel auf eine Eintragsgruppe oder auf einen
bestimmten Eintrag beschränkt werden.

Globale Regeln können bei passenden Spielereignissen automatisch mitlaufen.
Derzeit sind Gegenstandsgebrauch und NPC-Reaktionen angebunden. Ein Auslöser
kann Ereignis-Tags und Eintragsmerkmale prüfen; bei NPC-Reaktionen kann er
außerdem Ergebnis und Erfolg berücksichtigen. Passende Regeln werden im
Ereigniskontext der Aktion ausgeführt. Änderungen und V2-Belege gehören zur
gleichen Transaktion wie die Aktion.

**Wichtige Grenze:** Der Gegenstandsgebrauch führt weiterhin zuerst die
bisherige native Nutzungsprüfung und native Effekte aus. Die Physikregeln
reagieren anschließend auf das erfolgreiche Ereignis; sie ersetzen diese
native Nutzungslogik noch nicht vollständig.

## Würfe, Wirkungen und Nachrichten

Würfelbausteine verwenden die im Regelwerk erlaubten Würfelmechaniken.
Figurenwirkungen werden auf Feld- und Ressourcenlimits geprüft. Vorschauen
verändern keine Spielstände; verbindliche Spielereignisse prüfen Berechtigungen
und speichern ihre Ausführungsbelege.

Ein Nachrichtenbaustein kann `{Ergebnis}` einsetzen und eine Sichtbarkeit
festlegen. Die Nachricht wird derzeit als separates `physics_output`-Ereignis
gespeichert. Text als integrierter Bestandteil des allgemeinen Regelresultats
ist noch nicht umgesetzt.

## Makros kombinieren

Makros können andere gespeicherte Makros aufrufen. So lassen sich kleine
Berechnungen und Abläufe wiederverwenden und schrittweise zu größeren
Physikregeln zusammensetzen.

Technische Details und Prüfhinweise stehen im
[Merkblatt zur Universumsphysik](../physik-editor-technik.md).
