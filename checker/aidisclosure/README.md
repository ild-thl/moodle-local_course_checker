# KI-Medienkennzeichnung (`coursechecker_aidisclosure`)

## Zweck

Dieses Subplugin für den Moodle `local_course_checker` unterstützt Lehrende dabei, Hinweise auf KI-erstellte oder KI-bearbeitete Medien in Kursinhalten zu prüfen. Es liest vorhandene Herkunftsangaben aus, sucht nach zugehörigen KI-Kennzeichnungen und empfiehlt die nötigen nächsten Schritte. **Es ist kein verlässlicher KI-/Deepfake-Detektor und trifft keine verbindliche rechtliche Entscheidung.**

## Umfang (Fall 13)

| Teilaufgabe | Umsetzung |
| --- | --- |
| **13a – Herkunftsmetadaten** | Auslesen unterstützter EXIF-, IPTC-, XMP- und C2PA-Angaben; Unterscheidung zwischen gefundenen Angaben und verifizierter Herkunft. C2PA-Validierungsprobleme werden ausgewiesen. |
| **13b – Offenlegung** | Suche nach KI-Hinweisen in unterstützten Bildinformationen, Bildunterschriften und zugeordneten Moodle-Inhalten. Die tatsächliche Sichtbarkeit für Lernende wird nicht allgemein automatisch bestätigt. |
| **13c – Herkunftsbestätigung** | Der Bericht empfiehlt, die verantwortliche Person nach KI-Einsatz, Werkzeug und Art der Bearbeitung zu fragen. Keine automatische Rückfrage und keine Speicherung einer Antwort. |
| **13d – Rechtliche Prüfung** | Hinweise, mögliche gesetzliche Kennzeichnungspflichten prüfen zu lassen. Keine automatische Rechtsbewertung. |

## Unterstützte Kursbereiche

Die bisherige Implementierung wurde insbesondere mit Kursbild und Kursbeschreibung, Abschnittsbeschreibungen, Text- und Medienfeldern, Moodle-Seiten, Lektionen, Buchkapiteln, Glossar- und Datenbankeinträgen sowie fest zugeordneten Quizfragen getestet. Es gibt außerdem Unterstützung für ausgewählte eingebettete Medien in H5P/HVP. Zu Fundstellen werden, soweit möglich und berechtigt, Ansehen- und Bearbeitungslinks ausgegeben.

Die Ergebnisse können die Herkunft und die vorhandene Kennzeichnung jeweils als **unbestätigt**, **vorhanden** oder **manuell zu prüfen** melden. Eine gefundene Metadatenangabe ist nicht automatisch ein Echtheitsnachweis.

## Bekannte Einschränkungen

- **PDF-Inhalte** werden noch nicht gesondert auf darin enthaltene KI-Medien untersucht; dies ist eine mögliche spätere Erweiterung.
- Extern verlinkte Videos werden nicht automatisch vollständig heruntergeladen und auf Herkunft oder sichtbare Kennzeichnung geprüft.
- SCORM-Paketinhalte, zufällig ausgewählte Fragen aus Quiz-Fragenpools und beliebige Drittanbieter-Aktivitäten sind nicht vollständig abgedeckt.
- Komplexe H5P-/HVP-Inhalte können Hinweise enthalten, deren tatsächliche Anzeige für Lernende nicht bestätigt ist.
- Eine allgemeine technische Sichtbarkeitsprüfung für alle Rollen, Gruppen und Einschränkungen findet nicht statt.
- Metadaten können fehlen oder beim Moodle-Upload durch andere Komponenten (z. B. einen EXIF-Remover) entfernt werden. Ein nachträgliches Deaktivieren stellt entfernte Metadaten nicht wieder her.
- Fehlende Metadaten schließen KI-Nutzung nicht aus; vorhandene Metadaten beweisen die Herkunft allein nicht immer.

## Technische Einbindung

- **Komponente:** `coursechecker_aidisclosure`
- **Verzeichnis:** `local/course_checker/checker/aidisclosure/`
- **Getestete Umgebung:** Moodle 5.2 (lokale Docker-Entwicklung)
- **Wichtige Bausteine:** Medienerfassung, Metadaten-/Provenance-Reader, C2PA-Bridge, Kennzeichnungsprüfung, Fundstellenlinks und optionaler LLM-Prüfpfad.
- Die strukturierte Ergebnisdarstellung nutzt außerdem Anpassungen in `local/course_checker/classes/output/check_result.php` und `local/course_checker/templates/check_result.mustache`.
- Je nach Konfiguration und Serverumgebung können externe Werkzeuge wie ExifTool, FFprobe und die C2PA-Bridge benötigt werden. Die LLM-Prüfung setzt einen konfigurierten Anbieter voraus.

## Nutzung und Interpretation

Den KI-Medienkennzeichnungs-Checker in den Course-Checker-Einstellungen konfigurieren und die Kursprüfung ausführen. Jede Fundstelle liefert, soweit verfügbar, eine Herkunftsangabe, eine Einschätzung zur KI-Kennzeichnung und konkrete nächste Schritte. Die Prüfung informiert Lehrende und unterstützt die manuelle Kontrolle; sie ersetzt keine Herkunftsbestätigung durch die verantwortliche Person oder eine rechtliche Bewertung.

## Teststand und Veröffentlichung

Erfolgreich geprüft wurden unter anderem die Erfassung von Medien in den oben genannten Moodle-Bereichen, passende Fundstellenlinks und Regressionstests für die Regeln 13c/13d. Die kompakte deutsch- und englischsprachige Ergebnisdarstellung wurde separat getestet. Die genannten Tests beziehen sich auf die lokale Entwicklungsumgebung und garantieren keine vollständige Abdeckung aller Moodle-Inhalte oder Deployment-Konfigurationen.

Vor Veröffentlichung: Staging-Änderungen kontrollieren, keine temporären Dateien oder Zugangsdaten committen, PHP-Syntax und Git-Diff prüfen und die gemeinsame Ergebnisdarstellung hinsichtlich anderer Checker testen.
