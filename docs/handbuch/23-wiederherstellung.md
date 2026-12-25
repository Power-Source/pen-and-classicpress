# 23. Private Importvorschau und Wiederherstellung

[← Handbuchübersicht](../handbuch.md) · [← Kampagne sichern](22-sicherung.md) · [Spieltermine mit PS Events →](24-spieltermine.md)

Seit **0.27.0** kann berechtigte Administration oder Spielleitung eine
Sicherung prüfen und Zuordnungen vorbereiten:

1. **Einstellungen → Sicherung prüfen und Wiederherstellung vorbereiten**
   im Spielbereich oder Backend öffnen.
2. Eine private JSON-Kampagnensicherung auswählen und **Datei prüfen und
   Vorschau öffnen** wählen. Es gelten die angezeigten Hostgrenzen.
3. **Pro Vorgang selbst auswählen:** neue Kampagne oder Ersatz einer bestehenden
   verwaltbaren Kampagne. Neue Kampagnen und Universen benötigen die
   ausdrücklich vergebene Erstellungsberechtigung.
4. Enthaltene Universumsdaten getrennt wiederherstellen oder ein verwaltbares
   vorhandenes Universum zuordnen. Eine Quelluniversumsverbindung wird nicht
   still entfernt; eine eigenständige Kampagne ist ohne diese Abhängigkeit möglich.
5. Quellbenutzer ausdrücklich bestehenden Websitekonten zuordnen. Rein
   historische Konten dürfen ohne aktive Mitgliedschaft bleiben;
   Charakterbesitzer und benötigte Autorisierungen brauchen eine Zuordnung.
   Es werden keine Konten erstellt oder globale Rollen vergeben.
6. Bei einem bestehenden Universum **Zuordnungen und Konflikte prüfen** wählen,
   um dessen Basisbögen auszuwählen, danach erneut prüfen. Basisbogen,
   Universum und zugeordneter Besitzer müssen zusammenpassen.
7. Konflikte und Hinweise lesen. Bei Ersatz kann die aktuelle Zielkampagne
   über **Aktuelle Zielkampagne vor dem Ersatz sichern** heruntergeladen werden.
   **Private Vorschau verwerfen** entfernt die eigene Vorschau.
8. Zugang auswählen: standardmäßig **privat und geschlossen**, oder die
   ursprünglichen Zugangseinstellungen ausdrücklich übernehmen. Unbekannte
   Plugin-Metadaten dürfen nur mit Zustimmung privat archiviert werden,
   niemals als aktive Einstellungen. Bekannte ungültige Daten sperren weiterhin
   den Vorgang.
9. Ziel, Konten und Übernahme privater Spielstände bestätigen, anschließend
   **Als neue Kampagne wiederherstellen** oder **Zielkampagne gesichert ersetzen**
   wählen. Neue Inhalte bekommen neue IDs; beim Ersatz bleiben Kampagnen-ID
   und bisheriger Ersteller erhalten. Das ausführende Konto bleibt Spielleitung.
10. Nach Erfolg die Kampagne öffnen. Bei Ersatz kann die automatisch gesicherte
    ursprüngliche Kampagne privat heruntergeladen und mit demselben Ablauf
    erneut als neue Kampagne oder bestätigter Ersatz wiederhergestellt werden.

Die Vorschau zeigt Quelle, Exportversion, Prüfsumme und enthaltene Datentypen.
Seit **0.28.0** zeigt sie zusätzlich die **Fachdokumentprüfung**: Unterstützte
Regel-, Charakter-, Story- und Wirtschaftsdokumente werden mit denselben
Fachvalidatoren wie im Plugin geprüft. Ungültige Werte erscheinen als Konflikte;
die Originalwerte werden nicht korrigiert oder überschrieben.
Seit **0.29.0** prüft die vollständige Aufbereitung zusätzlich Protokolle,
Metadaten und typisierte ID-Zuordnungen, bevor die Speicherbestätigung erscheint.
Dateiformat, Struktur, Bilddaten und Kampagnenabgrenzung werden geprüft;
fehlende Bilder, nicht passende Feldstrukturen oder lokale Guthabenwährungen
werden nicht still ersetzt beziehungsweise umgerechnet. Zugeordnete bestehende
Universumsdaten, Basiswerte und gemeinsame Guthaben bleiben unverändert.
Ein lokaler Export kann Gegenstandsabbilder ohne Bild aus dem verknüpften
Quelluniversum enthalten, etwa in Abenteuerbedingungen. Beim ausdrücklichen
Zuordnen eines vorhandenen Universums werden diese Abbilder darauf bezogen.
Ein aktiver Bildverweis aus dem gebundenen Universum wird nicht still entfernt;
er muss vor dem Import aufgelöst werden.

Die Originaldatei und Optionen bleiben privat an Konto und Website gebunden.
Die Vorschau ist höchstens eine Stunde verfügbar; erneutes Prüfen verlängert
die Frist nicht. Es wird keine öffentliche Datei oder Mediathekanlage erstellt.

**Eine Vorschau allein ändert noch keine Spielstände.** Erst die ausdrückliche
Bestätigung speichert die aufbereiteten Inhalte gemeinsam in einer sicheren
Datenbanktransaktion. Geänderte Ziel-/Universumsstände verlangen eine erneute
Prüfung; ältere Formulare müssen nach einem Ersatz neu geladen werden.
Wiederholte identische Bestätigungen erzeugen keine zweite Kampagne und vergeben
keine Belohnungen erneut. Auch ein späterer Ersatz macht alte Bestätigungen
nicht wieder verwendbar. Bei einem nicht eindeutig bestätigten Abschluss
informiere die Administration, statt blind einen zweiten Import zu starten.

Die Zielsicherung und alten lokalen Datensätze liegen privat, nicht als spielbare
Kampagne oder öffentliche Mediathekdatei. Herunterladen dürfen nur der bisherige
Ersteller, die ausführende Person und die Administration; neu importierte
Spielleitungen bekommen nicht automatisch Zugriff auf alte Zielgeheimnisse.
Inventare, Guthaben und laufende Abenteuer werden übernommen, wirtschaftliche
Aktionen und historische Würfe nicht erneut ausgeführt. Externe Wiki-Verknüpfungen
bleiben deaktiviert; Konten, globale Rollen, Chat- und Community-Daten benötigen
eigene Verwaltung beziehungsweise Backups.

Nach einem Ersatz beginnt die Runde eine getrennte Chatsitzung und Anwesenheit.
Alte Formulare und offene Spieltische müssen neu geladen werden; sie dürfen den
neuen Stand nicht mit alten Eingaben ändern. Bereits gespeicherte externe
Chatgespräche werden nicht gelöscht oder neuen Mitgliedern zugeordnet.
