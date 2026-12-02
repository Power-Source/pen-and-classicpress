# 22. Kampagne sichern

[← Handbuchübersicht](../handbuch.md) · [← Solo- und Gruppenabenteuer](21-abenteuer.md) · [Private Importvorschau und Wiederherstellung →](23-wiederherstellung.md)

Seit **0.26.0** können Spielleitungen eine versionierte JSON-Sicherung
herunterladen:

1. Die Kampagne öffnen und **Rundeneinstellungen → Kampagne sichern** wählen.
   Dieselbe Funktion steht bei der Kampagne im Backend bereit.
2. Die **Exportvariante** auswählen:
   - **Lokale Kampagnendaten mit ausgewiesenen Abhängigkeiten:** Sichert
     ausschließlich die kampagneneigenen Plugin-Daten und Bilder. Gemeinsame
     Universumsdaten und zugeordnete Basisbögen werden nicht mitkopiert,
     sondern als benötigte, nicht enthaltene Abhängigkeiten ausgewiesen.
   - **Vollständig einschließlich benötigter Universumsdaten:** Sichert
     zusätzlich die Universumsdefinitionen und gemeinsamen Gegenstands-,
     NPC- und plugininternen Wiki-Kataloge, tatsächlich zugeordnete gemeinsame
     Basisbögen sowie benötigte Bilder und zugehörige Ereignisse. Dafür muss
     die exportierende Person auch das zugeordnete Universum verwalten dürfen.
     Bei älteren Beständen ohne Universumszuordnung werden nur die
     Kampagnendaten benötigt. Zur Wiederherstellung ist dennoch ein
     Zieluniversum ausdrücklich zu wählen.
3. Bestätigen, dass die Datei private Inhalte enthält und geschützt
   aufbewahrt wird.
4. **JSON-Sicherung herunterladen** wählen und die Datei an einem geschützten
   Ort speichern. Nicht in der öffentlichen Mediathek oder auf einer
   öffentlich erreichbaren Website ablegen.

Die Anfrage öffnet sich separat in einer neuen Registerkarte. Ungespeicherte
Eingaben und Änderungswarnungen auf der bisherigen Seite bleiben erhalten,
auch wenn die Exportanfrage einen Fehler meldet.

Gesichert werden unter anderem Regeln, Mitgliedschaftszuordnungen, Charaktere
mit freigegebenen und beantragten Ständen, Inventare, Guthaben, Kapitel,
Handouts, Szenen, NPCs, Beutetabellen, Handelsstände, Würfe, Ereignisse,
Soloabenteuer und Durchläufe sowie gespeicherte private Bilder. Geheimnisse,
Entwürfe und private Protokolle sind ausdrücklich enthalten. Der Export
verändert keine Spielstände, zahlt nichts aus und vergibt keine Gegenstände.
Die Datei wird direkt heruntergeladen, nicht öffentlich auf dem Server abgelegt.

Andere Kampagnen, unbeteiligte Universums-Basisbögen und deren private
Protokolle bleiben ausgeschlossen. Eine unabhängige Kampagnenkopie nimmt
ihren ursprünglichen Basisbogen nicht mit. Fehlende benötigte Bilder oder
Basisbögen verhindern den vollständigen Export; die lokale Variante hält die
entsprechenden Abhängigkeiten fest. Bereits gelöschte Bilder aus alten
Ereignisprotokollen werden als historische Fehlbestände ausgewiesen und
blockieren die Sicherung des aktuellen Stands nicht.

**Nicht enthalten:** Benutzerkonten und Zugangsdaten, Community-Profile,
Chatnachrichten sowie externe Wiki-Artikel und Kategorien. Ihre Verweise
beziehungsweise die vorhandenen plugininternen Wiki-Stände bleiben erhalten.
Sie müssen bei einer späteren Wiederherstellung kontrolliert zugeordnet
werden; fremde Konten oder Integrationsdaten werden nicht automatisch kopiert.

Die Datei enthält eine Formatversion und SHA-256-Prüfsumme. Diese erkennt
Beschädigungen, ersetzt aber keine Zugriffsprüfung und ist keine Signatur.
Die ursprünglichen Objekt- und Benutzer-IDs sind keine Erlaubnis zum
Überschreiben vorhandener Zieldaten.

Seit **0.29.0** können die Dateien kontrolliert wiederhergestellt werden.
Die JSON-Datei ersetzt weiterhin kein vollständiges Website-Backup.
