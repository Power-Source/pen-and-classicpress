# 11. Probleme und Grenzen

[← Handbuchübersicht](../handbuch.md) · [← Handy und Tablet](10-mobil.md) · [Szenen und Kartentisch →](12-szenen-kartentisch.md)

| Problem | Prüfen |
|---|---|
| Keine Kampagne sichtbar | Anmeldung, richtige Unterwebsite und Mitgliedschaft |
| Kampagne kann nicht erstellt werden | Berechtigung durch einen Website-Administrator |
| Spielleiter landet auf einer anderen Backend-Seite | Weiterleitungen anderer Website-Komponenten prüfen lassen; Frontend-Aktionen gesondert testen |
| Charakter fehlt beim Würfeln | Freigegebener Stand, Besitzerrechte und aktuelle Mitgliedschaft |
| Verdecktes Ergebnis fehlt | Für Spieler beabsichtigt, kein Anzeigefehler |
| Werteänderung wirkt noch nicht | Offenen Freigabeantrag prüfen |
| Würfeln deaktiviert | Mindestens einen Würfel und eine Sichtbarkeit erlauben |
| Speicherkonflikt | Neu laden und gültigen Stand mit eigenen Änderungen abgleichen |
| Sichere Datenbanktransaktion nicht verfügbar | Administrator: InnoDB für Beitrags-/Metadatentabelle, Standard-Datenbankverbindung und fremde Transaktionen prüfen |
| Administratorprüfung angefordert | Nicht blind erneut speichern; unvollständigen Vorgang prüfen lassen |

Benötigt eine Erzählungs- oder Kartenaktualisierung mindestens fünf Sekunden,
wartet die nächste regelmäßige Abfrage nach ihrem Abschluss mindestens fünf
Sekunden. Änderungen anderer Teilnehmender können dadurch später erscheinen;
eigene Spielaktionen werden durch diese Pause nicht verzögert.

Die zentrale Speicherung übernimmt Regel- und Charakteränderung samt
Protokolleintrag als Einheit: Vor dem Datenbankabschluss werden bei Fehlern
oder Abbruch beide zurückgenommen; nach dem Abschluss sind beide gespeichert.
Ohne geeignete Datenbankunterstützung wird die Änderung abgewiesen. Kann der
Abschluss nicht eindeutig bestätigt werden, erscheint ausdrücklich eine
Aufforderung zur Administratorprüfung. Dann nicht blind erneut speichern.
Das Protokoll ersetzt keine Datensicherung und ist kein manipulationssicheres
Audit-System.

### Was beim Abenteuerablauf noch fehlt

Der erste **Soloabenteuer-Ablauf** ist seit Version 0.21.0 vorhanden. Er
ergänzt den Story-Builder um private Einzeldurchläufe, freigegebene
Szenenpfade, Entscheidungen und optionale Zahlenproben. Seit 0.22.0 ergänzen
Mindestwerte und seit 0.23.0 optionale Ressourcenkosten diesen Ablauf.
Seit 0.24.0 sind feste und tabellenbasierte Belohnungen konfigurierbar.
Seit 0.25.0 lassen sich mehrere Wertebedingungen mit UND oder ODER verknüpfen.
Text- und Fortschrittsbedingungen sowie hybride Spielleiterfreigaben für
Einzeldurchläufe sind ergänzt. Gemeinsame Gruppendurchläufe mit konfigurierbaren
Entscheidungen, Teilnahme und Wiedereinstieg sind ebenfalls vorhanden.
Gegenstandsbedingungen, frei gesetzte Abenteuerzustände und Begegnungsphasen sind ergänzt;
Details stehen in [Abschnitt 21](21-abenteuer.md).
Der **Story-Builder** mit Szenen, getrennten Geheimnissen, Inhaltsvorschau,
Freigabe, Rücknahme und Protokollierung ist vorhanden.
Kapitel mit geordneter Szenenfolge, private Personen-/Orts-/Notizkarten und
Text-/Bild-Handouts sind seit 0.13.0 vorhanden. Community-gebundene Inventare
und Ausrüstung ergänzen seit 0.14.0 den Charakterbereich, kontrollierter Handel
seit 0.20.0. Redaktioneller Komfort und weitere Handoutdateiformate fehlen
noch. Eine normale Medien-URL ist nicht automatisch privat.
Auch die unterstützten WordPress-, ClassicPress- und PHP-Versionen müssen
noch verbindlich festgelegt und plattformübergreifend geprüft werden.
