<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * German language strings.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['checkimages'] = 'Bilder überprüfen';
$string['checkimages_desc'] = 'Bilder auf KI-Herkunftsangaben und Kennzeichnungen prüfen.';
$string['checkmetadata'] = 'Metadaten überprüfen';
$string['checkmetadata_desc'] = 'Vorhandene Herkunftsmetadaten der Medien untersuchen.';
$string['checkvideos'] = 'Videos überprüfen';
$string['checkvideos_desc'] = 'Videos auf verfügbare KI-Herkunftsangaben und Kennzeichnungen prüfen.';
$string['contentmedianotinline'] = 'Medien-Datei verlinkt oder bereitgestellt, aber ohne eindeutig zugeordnete HTML-Bild- oder Videobeschriftung. Sichtbare Kennzeichnung manuell prüfen.';
$string['courseimagehintfound'] = 'Expliziter KI-Hinweis zum Kursbild in der Kursbeschreibung gefunden. Bitte prüfen, ob er für Lernende beim Kursbild sichtbar ist.';
$string['courseimageneedsreview'] = 'Kein ausdrücklich dem Kursbild zugeordneter KI-Hinweis in der Kursbeschreibung gefunden. Kennzeichnung und Herkunft manuell prüfen.';
$string['disclosureerror'] = 'H5P-Kennzeichnungsprüfung konnte nicht abgeschlossen werden.';
$string['disclosurehintactivityintro'] = 'KI-Hinweis in der eingeblendeten H5P-Aktivitätsbeschreibung zum Bild gefunden. Die Sichtbarkeit für Teilnehmende bitte prüfen.';
$string['disclosurehintattribute'] = 'KI-Hinweis in H5P-Attribut oder Copyright-Kommentar gefunden. Sichtbare Kennzeichnung nicht bestätigt.';
$string['disclosurehintfound'] = 'KI-Hinweis in einem H5P-Bildfeld gefunden. Sichtbarkeit für Lernende nicht geprüft.';
$string['disclosureneedsreview'] = 'Kein KI-Hinweis in den unterstützten H5P-Bildfeldern gefunden. Manuelle Prüfung empfohlen.';
$string['disclosurenotlinked'] = 'Bildreferenz im H5P-Inhalt nicht gefunden. Kennzeichnung nicht bewertet.';
$string['disclosureskipped'] = 'Kennzeichnungsprüfung wegen der Paketgröße übersprungen.';
$string['externalh5pvideos'] = 'Externes H5P-Video in {$a->name} (Typ: {$a->modname}, Aktivität {$a->cmid}). Videoquellen: {$a->sources}. Metadaten: Nicht geprüft (externe Quelle). Kennzeichnung: Nicht automatisch geprüft. Manuelle Prüfung empfohlen.';
$string['gwdgapikey'] = 'GWDG API-Schlüssel';
$string['gwdgapikey_desc'] = 'API-Schlüssel für GWDG AcademicCloud. Für MyLab nicht erforderlich.';
$string['htmlerror'] = 'Die HTML-Kennzeichnungsprüfung konnte nicht abgeschlossen werden.';
$string['htmlhintattribute'] = 'KI-Hinweis in einem Bildattribut gefunden. Sichtbare Kennzeichnung nicht bestätigt.';
$string['htmlhintfound'] = 'KI-Hinweis in zugehöriger Bildunterschrift gefunden. Sichtbarkeit im Kurs prüfen.';
$string['htmlneedsreview'] = 'Kein KI-Hinweis in den unterstützten Bildinformationen gefunden. Manuelle Prüfung empfohlen.';
$string['htmlnotlinked'] = 'Bildreferenz in der Kursbeschreibung nicht gefunden. Kennzeichnung nicht bewertet.';
$string['hvperror'] = 'HVP-Bildkennzeichnung konnte nicht geprüft werden.';
$string['hvphintactivityintro'] = 'KI-Hinweis in der zur Anzeige eingestellten HVP-Aktivitätsbeschreibung zum Bild gefunden. Bitte die tatsächliche Sichtbarkeit für Lernende prüfen.';
$string['hvphintattribute'] = 'KI-Hinweis in einem HVP-Bildattribut gefunden. Sichtbare Kennzeichnung nicht bestätigt.';
$string['hvphintfound'] = 'KI-Hinweis in zugeordnetem HVP-Bildfeld gefunden. Sichtbarkeit im Kurs prüfen.';
$string['hvpneedsreview'] = 'Kein KI-Hinweis in den unterstützten HVP-Bildfeldern gefunden. Manuelle Prüfung empfohlen.';
$string['hvpnotlinked'] = 'Bildreferenz im HVP-Inhalt nicht gefunden. Kennzeichnung nicht bewertet.';
$string['hvpskipped'] = 'HVP-Inhalt zu groß. Kennzeichnung nicht geprüft.';
$string['llmenabled'] = 'LLM-Prüfung aktivieren';
$string['llmenabled_desc'] = 'KI-Kennzeichnungen in Texten mithilfe eines Sprachmodells prüfen.';
$string['llmmodel'] = 'LLM-Modell (optional)';
$string['llmmodel_desc'] = 'Leer lassen für die automatische Modellauswahl oder eine gültige Modell-ID des gewählten Anbieters eingeben.';
$string['llmprovider'] = 'LLM-Anbieter';
$string['llmprovider_desc'] = 'TH Lübeck MyLab oder GWDG AcademicCloud auswählen.';
$string['mediafound'] = 'Medium gefunden: {$a->filename} (Typ: {$a->mimetype}, Bereich: {$a->filearea}). Die KI-Herkunft und Kennzeichnung wurden noch nicht geprüft.';
$string['mediawithdisclosure'] = 'Medium: {$a->filename} (Typ: {$a->mimetype}, Bereich: {$a->filearea}). Metadaten: {$a->status} Kennzeichnungsprüfung: {$a->disclosure}';
$string['mediawithmetadata'] = 'Medium: {$a->filename} (Typ: {$a->mimetype}, Bereich: {$a->filearea}). Metadaten: {$a->status} Die KI-Kennzeichnung im Kursinhalt wurde noch nicht geprüft.';
$string['metadatapreservationnotice'] = 'Hinweis zur Metadatenprüfung (EXIF Remover)';
$string['metadatapreservationnotice_desc'] = '<p><strong>Wichtig: vor dem Hochladen beachten.</strong> In der getesteten Moodle-Umgebung hat der aktivierte EXIF Remover bei den verwendeten Testdateien auch für die KI-Herkunftsprüfung relevante EXIF-, IPTC-, XMP- und C2PA-Informationen entfernt.</p><p>Sollen die Herkunftsmetadaten erhalten bleiben, muss die betreffende Metadatenbereinigung <strong>bereits vor dem Upload</strong> durch die Moodle-Administration entsprechend angepasst oder für die betroffenen Uploads deaktiviert werden. Alternativ kann die unveränderte Originaldatei außerhalb des bereinigten Uploads geprüft werden. <strong>Eine erst nach dem Upload erfolgte Deaktivierung stellt bereits entfernte Metadaten nicht wieder her.</strong> Bereits bereinigte Medien müssen anhand der unveränderten Originaldatei geprüft oder nach administrativer Freigabe aus dem Original erneut hochgeladen werden.</p><p>Dies erfordert eine Entscheidung der Administration unter Berücksichtigung des Datenschutzes. Der Course Checker deaktiviert keinen EXIF Remover und verändert keine Mediendateien. Fehlende Herkunftsmetadaten beweisen weder KI-Nutzung noch deren Abwesenheit. Eine reine EXIF-Bereinigung entfernt zudem nicht zwangsläufig IPTC- oder C2PA-Daten.</p>';
$string['metadeclaredai'] = 'KI-Herkunft angegeben, nicht verifiziert.';
$string['metadeclaredother'] = 'Andere Herkunftsart deklariert (nicht verifiziert).';
$string['metadisabled'] = 'Metadatenprüfung ist deaktiviert.';
$string['metaerror'] = 'Metadaten konnten nicht zuverlässig gelesen werden.';
$string['metaevidencelabel'] = 'Herkunftsdaten';
$string['metalimitationslabel'] = 'Einschränkungen';
$string['metamissing'] = 'Datei konnte nicht geladen werden.';
$string['metaskipped'] = 'Datei wurde wegen der Größenbegrenzung übersprungen.';
$string['metaunavailable'] = 'Metadatenwerkzeuge fehlen oder die Untersuchung war nicht vollständig möglich.';
$string['metaunknown'] = 'Keine unterstützte KI-Herkunftsangabe gefunden.';
$string['metaunsupported'] = 'Metadatenprüfung für diesen Dateityp noch nicht implementiert.';
$string['nomedia'] = 'In den bisher unterstützten Kursbereichen wurden keine Medien gefunden. Weitere Bereiche sind noch nicht implementiert.';
$string['notimplemented'] = 'Die Prüfung der KI-Medienkennzeichnung ist noch nicht implementiert.';
$string['originconfirmationconflict'] = 'Widersprüchliche Herkunftsangaben und KI-Hinweise mit der verantwortlichen Person klären.';
$string['originconfirmationdeclaredai'] = 'Die angegebene KI-Herkunft bei der verantwortlichen Person überprüfen; verwendetes Werkzeug und Art der Bearbeitung erfragen.';
$string['originconfirmationrequest'] = 'Herkunft bei der verantwortlichen Person klären: Wurde KI bei der Erstellung oder Bearbeitung eingesetzt? Falls ja, verwendetes Werkzeug und Art der Bearbeitung erfragen.';
$string['pluginname'] = 'KI-Medienkennzeichnung';



$string['uiapplicabilityai'] = 'Rechtlicher Hinweis: Mögliche gesetzliche Kennzeichnungspflichten prüfen lassen.';
$string['uiapplicabilityhint'] = 'Rechtlicher Hinweis: Mögliche gesetzliche Kennzeichnungspflichten prüfen lassen.';
$string['uiapplicabilityunknown'] = 'Rechtlicher Hinweis: Nach Klärung der Herkunft mögliche Kennzeichnungspflichten prüfen lassen.';
$string['uiexternaldisclosure'] = 'Externe Kennzeichnung nicht automatisch geprüft.';
$string['uiexternalmetadata'] = 'Externe Videoquelle; Herkunftsmetadaten nicht automatisch untersucht.';
$string['uiexternalrecommendation'] = 'Externe Videoquelle öffnen und Herkunft sowie sichtbare KI-Kennzeichnung prüfen.';
$string['uiexternalvideointro'] = 'KI-Hinweis zum Video in der zur Anzeige eingestellten Aktivitätsbeschreibung gefunden. Tatsächliche Sichtbarkeit nicht bestätigt.';
$string['uiexternalvideorecommend'] = 'KI-Hinweis zum Video in der Teilnehmeransicht prüfen.';
$string['uilabelconfirmation'] = 'Herkunftsbestätigung';
$string['uilabeldisclosure'] = 'KI-Kennzeichnung';
$string['uilabeledit'] = 'Zum Bearbeiten';
$string['uilabelevidence'] = 'Herkunftsdaten';
$string['uilabellimitations'] = 'Einschränkungen';
$string['uilabellocation'] = 'Fundstelle';
$string['uilabelmedium'] = 'Medium';
$string['uilabelmetadata'] = 'Herkunftsmetadaten';
$string['uilabelnote'] = 'Wichtiger technischer Hinweis';
$string['uilabelrecommendation'] = 'Nächster Schritt';
$string['uilabelview'] = 'Ansehen';
$string['uilocationcontent'] = 'H5P-Inhalt';
$string['uilocationcourse'] = 'Kursbeschreibung / Kursübersicht';
$string['uilocationh5p'] = 'H5P-Datei';
$string['uilocationoverviewfiles'] = 'Kursübersicht (Kursbild)';
$string['uilocationpackage'] = 'H5P-Paketdatei';
$string['uilocationsummary'] = 'Kursbeschreibung';
$string['uinoassessment'] = 'Für diesen Bereich ist noch keine automatische Kennzeichnungsprüfung vorhanden.';
$string['uinote'] = 'Metadaten allein sind kein sicherer Beweis für oder gegen KI-Nutzung.';
$string['uirecommendactivityintro'] = 'KI-Hinweis in der Teilnehmeransicht auf Sichtbarkeit und Zuordnung prüfen.';
$string['uirecommendlabel'] = 'Prüfen, ob eine passende sichtbare KI-Kennzeichnung nötig ist.';
$string['uirecommendnotvisible'] = 'Hinweis nur in Attribut oder Kommentar gefunden. Sichtbare Kennzeichnung für Lernende prüfen.';
$string['uirecommendother'] = 'Herkunft bei Bedarf klären; andere Herkunftsangaben schließen KI-Nutzung nicht sicher aus.';
$string['uirecommendunknown'] = 'Herkunft manuell klären; bei bestätigter KI-Nutzung einen sichtbaren KI-Hinweis prüfen.';
$string['uirecommendverify'] = 'KI-Hinweis in der Teilnehmeransicht auf Sichtbarkeit und Richtigkeit prüfen.';
$string['videoerror'] = 'Die Video-Kennzeichnungsprüfung konnte nicht abgeschlossen werden.';
$string['videohintattribute'] = 'KI-Hinweis in einem Videoattribut gefunden. Sichtbare Kennzeichnung nicht bestätigt.';
$string['videohintfound'] = 'KI-Hinweis in zugehöriger Videobeschriftung gefunden. Sichtbarkeit im Kurs prüfen.';
$string['videoneedsreview'] = 'Keine unterstützte KI-Kennzeichnung beim Video gefunden. Manuelle Prüfung empfohlen.';
$string['videonotlinked'] = 'Videoreferenz im HTML nicht gefunden. Kennzeichnung nicht bewertet.';
