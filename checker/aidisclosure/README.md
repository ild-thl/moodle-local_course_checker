# KI-Medienkennzeichnung (`coursechecker_aidisclosure`)

## Zweck

Das Subplugin `coursechecker_aidisclosure` erweitert den Moodle `local_course_checker` um eine Prüfung der KI-Medienkennzeichnung in Kursinhalten.

Es unterstützt Lehrende dabei, Hinweise auf KI-erstellte oder KI-bearbeitete Medien zu erkennen, vorhandene Herkunftsmetadaten auszuwerten und zu prüfen, ob den Medien entsprechende KI-Kennzeichnungen zugeordnet sind.

Zusätzlich können Urheber-, Lizenz-, Quellen- und Rechteangaben erkannt und, soweit technisch möglich, mit externen Bildquellen verglichen werden.

Die Ergebnisse werden übersichtlich dargestellt und bei Bedarf durch konkrete Handlungsempfehlungen ergänzt.

**Wichtig:** Das Subplugin ist kein verlässlicher KI- oder Deepfake-Detektor. Es kann nicht sicher feststellen, ob ein Medium mit oder ohne KI erstellt wurde, und trifft keine verbindliche rechtliche Entscheidung.

## Umfang (Fall 13)

| Teilaufgabe | Umsetzung |
| --- | --- |
| **13a – Herkunftsmetadaten** | Auslesen unterstützter EXIF-, IPTC-, XMP- und C2PA-Angaben. Erkannte KI-Herkunft wird von einer technisch bestätigten Herkunft unterschieden. C2PA-Validierungsprobleme werden gesondert angezeigt. |
| **13b – KI-Kennzeichnung** | Suche nach KI-Hinweisen in unterstützten Bildinformationen, Bildunterschriften und zugeordneten Moodle-Inhalten. Die Zuordnung zum jeweiligen Medium wird berücksichtigt. |
| **13c – Herkunftsbestätigung** | Bei ungeklärter Herkunft kann empfohlen werden, die verantwortliche Person nach KI-Einsatz, verwendetem Werkzeug und Art der Bearbeitung zu fragen. Eine automatische Rückfrage erfolgt nicht. |
| **13d – Rechtliche Prüfung** | Hinweise zur möglichen Notwendigkeit einer sichtbaren KI-Kennzeichnung. Es erfolgt keine automatische rechtliche Bewertung. |

## Unterstützte Kursbereiche

Die Medienerfassung berücksichtigt insbesondere folgende Moodle-Bereiche:

- Kursbild und Kursbeschreibung
- Abschnittsbeschreibungen
- Text- und Medienfelder
- Moodle-Seiten (`page`)
- Lektionen (`lesson`)
- Bücher und Buchkapitel (`book`)
- Glossareinträge (`glossary`)
- Datenbankeinträge (`data`)
- Fest zugeordnete Quizfragen (`quiz`)
- Ausgewählte H5P- und HVP-Inhalte

Für erkannte Medien werden die Fundstellen dokumentiert. Soweit technisch möglich und für die jeweilige Person zulässig, werden direkte Links zum Ansehen und Bearbeiten angezeigt.

Die genannten Bereiche wurden in der lokalen Entwicklungsumgebung anhand ausgewählter Testinhalte geprüft. Eine vollständige Unterstützung sämtlicher Inhalte oder Konfigurationen ist damit nicht garantiert.

## Prüfverfahren

### 1. Erfassung der Medien

Zunächst werden Medien aus den unterstützten Moodle-Kursbereichen gesammelt.

Dabei werden unter anderem folgende Informationen erfasst:

- Dateiname und Medientyp
- Fundstelle im Kurs
- Zugeordnete Inhalte beziehungsweise Textumgebung
- Vorhandene Medien- und Herkunftsmetadaten
- Verfügbare Ansehen- und Bearbeitungslinks

### 2. Auswertung der Herkunftsmetadaten

Der Checker untersucht unterstützte Herkunftsinformationen aus EXIF, IPTC, XMP und C2PA.

Beispielsweise können folgende Angaben erkannt werden:

- Hinweise auf KI-generierte Medien
- Hinweise auf KI-bearbeitete Medien
- C2PA-Manifeste
- Digitale Quellenarten gemäß IPTC
- Einschränkungen oder Probleme bei der Validierung

Mögliche Ergebnisse sind:

**KI-Herkunft angegeben**

Es wurden unterstützte Metadaten erkannt, die auf KI-Nutzung hinweisen.

**Keine unterstützte KI-Herkunftsangabe gefunden**

Es wurden keine entsprechenden Angaben erkannt.

Das Fehlen solcher Metadaten bedeutet nicht, dass bei der Erstellung keine KI verwendet wurde.

Bei vorhandenen C2PA-Validierungsproblemen werden diese zusätzlich ausgewiesen. Das bloße Vorhandensein eines C2PA-Manifests wird nicht mit einer erfolgreich verifizierten Herkunft gleichgesetzt.

### 3. Prüfung der KI-Kennzeichnung

Der Checker untersucht, ob einem Medium ein ausdrücklicher KI-Hinweis zugeordnet werden kann.

Dabei werden die jeweils unterstützten Texte und Medieninformationen berücksichtigt.

Beispiel für einen positiven Befund:

**KI-Kennzeichnung:** Ein dem Bild zugeordneter KI-Hinweis wurde erkannt.

Ein KI-Hinweis in einem Attribut, einem Copyright-Feld oder einer Aktivitätsbeschreibung ist nicht automatisch mit einer für Lernende sichtbaren Kennzeichnung gleichzusetzen.

Wenn die tatsächliche Sichtbarkeit nicht zuverlässig bestätigt werden kann, wird dies im Prüfergebnis berücksichtigt.

### 4. Zusätzliche Medienangaben durch LLM-Auswertung

Neben der KI-Kennzeichnung können allgemeine Informationen zu einem Bild ausgewertet werden.

Der Checker unterscheidet folgende Angaben:

| Angabe | Bedeutung |
| --- | --- |
| **Urheberhinweis** | Angabe zur Urheberschaft oder zur erstellenden Person |
| **Lizenzhinweis** | Angabe zu einer Lizenz, beispielsweise Creative Commons |
| **Quellenhinweis** | Angabe zur Quelle oder Herkunftsseite eines Bildes |
| **Rechtevermerk** | Hinweis zu Nutzungsrechten oder sonstigen Rechteangaben |

Die Ergebnisse werden beispielsweise so dargestellt:

- **Urheberhinweis:** Gefunden
- **Lizenzhinweis:** Gefunden
- **Quellenhinweis:** Gefunden
- **Rechtevermerk:** Nicht erkannt

„Gefunden“ bedeutet, dass eine entsprechende Angabe im ausgewerteten Text erkannt wurde. Die tatsächliche Richtigkeit wird dadurch nicht automatisch bestätigt.

„Nicht erkannt“ bedeutet, dass im unterstützten Prüfkontext keine entsprechende Angabe identifiziert wurde. Dies beweist nicht, dass die Information grundsätzlich fehlt.

Die LLM-Auswertung wird nur verwendet, wenn sie in den Plugin-Einstellungen aktiviert und entsprechend konfiguriert ist.

### 5. Externe Bildquellenprüfung

Soweit eine geeignete externe Quelle verfügbar ist, kann der Checker einen zusätzlichen Bild- und Angabenvergleich durchführen.

Dieser umfasst je nach verfügbarer Quelle:

- Abruf und Auswertung der externen Quellseite
- Identifikation geeigneter Bildkandidaten
- Vergleich zwischen Moodle-Bild und externem Bild
- Auswertung externer Bildunterschriften
- Abgleich erkannter Urheber- und Lizenzangaben
- Darstellung möglicher Übereinstimmungen oder Widersprüche

Dazu werden unter anderem die Klassen `source_fetcher.php`, `source_content_extractor.php`, `source_image_comparator.php` und `source_verifier.php` verwendet.

Ein hoher visueller Ähnlichkeitswert bedeutet lediglich, dass die verglichenen Bilder visuell weitgehend übereinstimmen. Daraus folgt kein eigenständiger Nachweis der Urheberschaft oder Lizenzgültigkeit.

Wenn eine externe Quelle nicht zuverlässig untersucht werden kann, wird dies als Einschränkung ausgewiesen.

Erkannte Urheber- oder Lizenzwidersprüche sollen bei der Bewertung berücksichtigt werden. Die abschließende Prüfung der Konfliktbehandlung ist Bestandteil der noch offenen Regressionstests.

## Ergebnisbewertung

Die Ergebnisse werden in der Course-Checker-Oberfläche nach dem erkannten Befund eingeordnet.

| Status | Bedeutung |
| --- | --- |
| **Grün – Erfolgreich** | Eine zugeordnete KI-Kennzeichnung oder eine allgemeine Medienangabe zu Urheber, Lizenz, Quelle oder Rechten wurde erkannt, ohne dass ein relevanter Konflikt festgestellt wurde. |
| **Gelb – Prüfbedarf** | Die Medienherkunft ist ungeklärt, auswertbare Angaben fehlen, die Sichtbarkeit eines KI-Hinweises ist nicht bestätigt oder ein Widerspruch beziehungsweise weiterer Prüfbedarf wurde festgestellt. |

### Interpretation der grünen Ergebnisse

Ein grünes Ergebnis kann beispielsweise bedeuten, dass ein zugeordneter KI-Hinweis erkannt wurde oder dass Angaben zur Urheberschaft, Lizenz beziehungsweise Quelle gefunden wurden.

Es bedeutet nicht automatisch, dass:

- Das Medium nachweislich ohne KI erstellt wurde.
- Die Herkunft rechtlich oder technisch bestätigt wurde.
- Die angegebenen Urheber tatsächlich die Rechteinhaber sind.
- Eine genannte Lizenz rechtlich gültig ist.
- Sämtliche gesetzlichen Anforderungen erfüllt sind.

### Interpretation der gelben Ergebnisse

Ein gelbes Ergebnis weist darauf hin, dass Informationen fehlen, ein Prüfverfahren nicht abgeschlossen werden konnte oder ein konkreter Klärungsbedarf besteht.

Bei ungeklärter Medienherkunft bleibt das Ergebnis gelb, auch wenn kein sicherer Nachweis für KI-Nutzung vorliegt.

Gelb ist daher nicht mit einem nachgewiesenen Rechtsverstoß gleichzusetzen.

## Ergebnisdarstellung und Handlungsempfehlungen

Die Ergebnisse werden je Medium strukturiert ausgegeben.

Je nach Prüfergebnis können folgende Informationen erscheinen:

- Medium und Fundstelle
- Ansehen- und Bearbeitungslinks
- Herkunftsmetadaten
- Erkannte Herkunftsdaten und Validierungseinschränkungen
- KI-Kennzeichnung
- Weitere Medienangaben
- Ergebnisse des externen Quellenabgleichs
- Sichtbarkeit beziehungsweise Prüfstatus
- Nächster Schritt

Ein Abschnitt **„Nächster Schritt“** wird nur dann angezeigt, wenn eine Handlungsempfehlung vorhanden ist.

Bei erfolgreich erkannten Angaben ohne weiteren festgestellten Handlungsbedarf entfällt die Empfehlung.

Bei ungeklärter Herkunft kann beispielsweise folgende Empfehlung erscheinen:

**Nächster Schritt:** Herkunft des Mediums bei der verantwortlichen Person klären.

Wenn Metadaten auf KI-Nutzung hinweisen, aber kein zugeordneter sichtbarer Hinweis gefunden wurde, kann eine Prüfung der erforderlichen Kennzeichnung empfohlen werden.

Technische Fehler, ungeklärte Sichtbarkeit und externe Widersprüche werden nach Möglichkeit getrennt von allgemeinen Herkunftshinweisen dargestellt.

Die allgemeine wiederholte Hinweismeldung zur Aussagekraft von Metadaten wird nicht mehr in der Ergebnisoberfläche angezeigt. Die fachliche Einschränkung bleibt in dieser Dokumentation festgehalten.

## Bekannte Einschränkungen

- **PDF-Inhalte:** Eingebettete KI-Medien innerhalb von PDF-Dateien werden nicht gesondert untersucht.
- **Externe Videos:** Extern verlinkte Videos werden nicht automatisch vollständig heruntergeladen und auf Herkunft oder sichtbare KI-Kennzeichnung geprüft.
- **SCORM:** Medien innerhalb von SCORM-Paketen sind nicht vollständig abgedeckt.
- **Quiz-Fragenpools:** Zufällig ausgewählte Fragen können nicht in allen Konstellationen eindeutig dem Kurs zugeordnet werden.
- **Drittanbieter-Aktivitäten:** Nicht alle Moodle-Aktivitätstypen und Plugins werden unterstützt.
- **H5P/HVP:** Komplexe Inhaltsstrukturen können Hinweise enthalten, deren tatsächliche Anzeige für Lernende nicht bestätigt werden kann.
- **Sichtbarkeit:** Eine vollständige technische Sichtbarkeitsprüfung für alle Rollen, Gruppen und Zugriffsbeschränkungen erfolgt nicht.
- **Metadatenverlust:** Metadaten können fehlen oder durch Upload- und Bildverarbeitungsprozesse entfernt werden. Bereits entfernte Informationen können durch das nachträgliche Deaktivieren eines EXIF-Removers nicht wiederhergestellt werden.
- **KI-Erkennung:** Fehlende Metadaten schließen KI-Nutzung nicht aus. Vorhandene Metadaten sind nicht in jedem Fall ein verifizierter Herkunftsnachweis.
- **LLM-Auswertung:** Die Erkennung von Textangaben kann unvollständig oder fehlerhaft sein und ist von der Verfügbarkeit des konfigurierten Dienstes abhängig.
- **Externe Quellen:** Externe Webseiten können nicht erreichbar sein oder ungeeignete beziehungsweise widersprüchliche Informationen enthalten.
- **Rechtliche Einordnung:** Eine verbindliche Bewertung von Kennzeichnungspflichten, Urheberrechten oder Lizenzbedingungen erfolgt nicht.

## Technische Einbindung

### Allgemeine Informationen

| Eigenschaft | Wert |
| --- | --- |
| **Komponente** | `coursechecker_aidisclosure` |
| **Verzeichnis** | `local/course_checker/checker/aidisclosure/` |
| **Übergeordnetes Plugin** | `local_course_checker` |
| **Getestete Umgebung** | Moodle 5.2, lokale Docker-Entwicklung |
| **Entwicklungsbranch** | `feature/aidisclosure-fall13` |

### Wichtige Komponenten

Die Implementierung umfasst insbesondere:

**Medienerfassung und Zuordnung**

- `classes/media_collector.php`
- `classes/course_content_media_collector.php`
- `classes/h5p_media_collector.php`
- `classes/external_h5p_video_collector.php`
- `classes/location_links.php`

**Metadaten und Herkunft**

- `classes/metadata_reader.php`
- `classes/provenance_reader.php`
- `classes/video_metadata_reader.php`
- `classes/c2pa_bridge.py`

**KI-Kennzeichnungsprüfung**

- `classes/disclosure_checker.php`
- `classes/llm_disclosure_checker.php`
- `classes/checker.php`

**Externe Quellenprüfung**

- `classes/source_fetcher.php`
- `classes/source_content_extractor.php`
- `classes/source_image_comparator.php`
- `classes/source_verifier.php`

**Konfiguration und Sprachdateien**

- `settings.php`
- `version.php`
- `lang/de/coursechecker_aidisclosure.php`
- `lang/en/coursechecker_aidisclosure.php`

### Anpassungen an der gemeinsamen Ergebnisdarstellung

Die strukturierte Darstellung nutzt zusätzlich Änderungen im übergeordneten Plugin:

- `local/course_checker/classes/output/check.php`
- `local/course_checker/classes/output/check_result.php`
- `local/course_checker/templates/check.mustache`
- `local/course_checker/templates/check_result.mustache`

Diese Dateien werden auch von anderen Checkern verwendet. Änderungen daran müssen deshalb auf mögliche Auswirkungen auf andere Prüfergebnisse getestet werden.

### Externe Werkzeuge und Dienste

Je nach Konfiguration und Serverumgebung können folgende Werkzeuge beziehungsweise Dienste benötigt werden:

- **ExifTool:** Auswertung unterstützter Medienmetadaten
- **FFprobe:** Technische Informationen zu Videodateien
- **C2PA-Bridge:** Verarbeitung unterstützter C2PA-Provenance-Daten
- **LLM-Dienst:** Optionale Textanalyse zur Erkennung von KI-Hinweisen und allgemeinen Medienangaben

Die LLM-Auswertung kann über den konfigurierten Anbieter erfolgen. In der lokalen Entwicklungsumgebung wurde unter anderem der GWDG-SAIA-Endpunkt mit einem unterstützten Modell getestet.

API-Schlüssel werden über die Plugin-Konfiguration bereitgestellt und dürfen nicht in das Git-Repository übernommen werden.

## Nutzung

1. Moodle öffnen und die Einstellungen des Course Checkers aufrufen.
2. Den Checker für KI-Medienkennzeichnung konfigurieren.
3. Optional die LLM-Auswertung aktivieren und den gewünschten Anbieter konfigurieren.
4. Den Course Checker für den gewünschten Kurs ausführen.
5. Die Ergebnisse nach erfolgreichen Prüfungen und Prüfbedarf durchsehen.
6. Bei gelben Ergebnissen die genannten Fundstellen und Handlungsempfehlungen überprüfen.

Die Prüfung unterstützt Lehrende bei der Kontrolle ihrer Kursinhalte. Eine manuelle Herkunftsbestätigung und gegebenenfalls eine rechtliche Prüfung können weiterhin erforderlich sein.

## Teststand

### Bisher beobachtete Ergebnisse

In der lokalen Moodle-5.2-Entwicklungsumgebung wurden unter anderem folgende Fälle überprüft:

| Testbereich | Beobachtetes Ergebnis |
| --- | --- |
| Kursbeschreibung mit erkanntem KI-Hinweis | Grünes Ergebnis |
| Bild mit IPTC-KI-Herkunftsangabe und sichtbarem Hinweis | Grünes Ergebnis |
| Bilder mit C2PA-KI-Herkunftsangabe und erkanntem Hinweis | Grünes Ergebnis; Validierungsprobleme werden zusätzlich angezeigt |
| Moodle-Seiten, Lektionen, Bücher, Glossare, Datenbank und Quiz | Testmedien werden mit Fundstellen erfasst |
| Urheber- und Rechteangaben ohne KI-Hinweis | Allgemeine Medienangaben werden separat ausgegeben |
| H5P/HVP-Bilder ohne eindeutiges Textumfeld | Gelbe Ergebnisse mit Handlungsempfehlung |
| KI-Hinweis ausschließlich in H5P-Attributen | Hinweis wird erkannt; Sichtbarkeit bleibt ungeklärt |
| Externe Bildquellen | Bildvergleich und Quellenabgleich in ausgewählten Fällen durchgeführt |
| Technisch unklare LLM-Prüfung | Entsprechender Prüfstatus wird angezeigt |

### Noch abschließend zu prüfen

Vor einer Veröffentlichung sollten insbesondere folgende Fälle erneut getestet werden:

- Externe Lizenz- und Urheberwidersprüche verhindern eine fälschlich erfolgreiche Gesamtbewertung.
- C2PA-Validierungsprobleme werden nicht als verifizierte Herkunft interpretiert.
- Technisch fehlgeschlagene LLM-Prüfungen werden nicht durch allgemeine Herkunftsempfehlungen verdeckt.
- KI-Hinweise in H5P-Attributen führen zu einer passenden Empfehlung bezüglich der Sichtbarkeit.
- Die gemeinsame Ergebnisdarstellung funktioniert weiterhin für andere Course Checker.
- Die deutschen und englischen Sprachtexte werden vollständig und korrekt angezeigt.

Die bisher durchgeführten Tests belegen das Verhalten in den geprüften lokalen Szenarien, nicht die vollständige Abdeckung aller möglichen Moodle-Inhalte oder Systemkonfigurationen.
