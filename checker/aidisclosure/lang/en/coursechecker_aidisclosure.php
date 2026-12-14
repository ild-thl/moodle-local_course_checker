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
 * English language strings.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['checkimages'] = 'Check images';
$string['checkimages_desc'] = 'Check images for AI provenance information and disclosures.';
$string['checkmetadata'] = 'Check metadata';
$string['checkmetadata_desc'] = 'Inspect available media provenance metadata.';
$string['checkvideos'] = 'Check videos';
$string['checkvideos_desc'] = 'Check videos for available AI provenance information and disclosures.';
$string['contentmedianotinline'] = 'Media file linked or provided without an unambiguously associated HTML image/video caption. Check visible disclosure manually.';
$string['courseimagehintfound'] = 'Explicit AI statement about the course cover image found in the course summary. Verify that learners can see it where the cover image appears.';
$string['courseimageneedsreview'] = 'No explicit AI statement linked to the course cover image found in the course summary. Manually review provenance and disclosure.';
$string['disclosureerror'] = 'H5P disclosure check could not be completed.';
$string['disclosurehintactivityintro'] = 'An AI disclosure related to the image was found in the displayed H5P activity description. Verify visibility for learners.';
$string['disclosurehintattribute'] = 'AI hint found in an H5P attribute or copyright comment. Visible disclosure not confirmed.';
$string['disclosurehintfound'] = 'AI disclosure hint found in an H5P image field. Visibility to learners has not been checked.';
$string['disclosureneedsreview'] = 'No AI hint found in supported H5P image fields. Manual review recommended.';
$string['disclosurenotlinked'] = 'Image reference not found in H5P content. Disclosure was not evaluated.';
$string['disclosureskipped'] = 'Disclosure check skipped because of package size.';
$string['externalh5pvideos'] = 'External H5P video in {$a->name} (type: {$a->modname}, activity {$a->cmid}). Video sources: {$a->sources}. Metadata: Not inspected (external source). Disclosure: Not automatically inspected. Manual review recommended.';
$string['gwdgapikey'] = 'GWDG API key';
$string['gwdgapikey_desc'] = 'API key for GWDG AcademicCloud. Not required for MyLab.';
$string['htmlerror'] = 'HTML disclosure inspection could not be completed.';
$string['htmlhintattribute'] = 'AI hint found in an image attribute. Visible disclosure has not been confirmed.';
$string['htmlhintfound'] = 'AI hint found in the associated image caption. Verify its visibility in the course.';
$string['htmlneedsreview'] = 'No AI hint found in supported image information. Manual review recommended.';
$string['htmlnotlinked'] = 'Image reference not found in the course summary. Disclosure not assessed.';
$string['hvperror'] = 'HVP image disclosure could not be inspected.';
$string['hvphintactivityintro'] = 'An image-specific AI statement was found in the HVP activity description configured for display. Please verify that learners can actually see it.';
$string['hvphintattribute'] = 'AI hint found in an HVP image attribute. Visible disclosure not confirmed.';
$string['hvphintfound'] = 'AI hint found in an associated HVP image field. Verify visibility in the course.';
$string['hvpneedsreview'] = 'No AI hint found in supported HVP image fields. Manual review recommended.';
$string['hvpnotlinked'] = 'Image reference not found in HVP content. Disclosure not assessed.';
$string['hvpskipped'] = 'HVP content too large. Disclosure not inspected.';
$string['llmenabled'] = 'Enable LLM checking';
$string['llmenabled_desc'] = 'Use a language model to check AI disclosure statements.';
$string['llmmodel'] = 'LLM model (optional)';
$string['llmmodel_desc'] = 'Leave empty for automatic model selection or specify a valid model ID for the selected provider.';
$string['llmprovider'] = 'LLM provider';
$string['llmprovider_desc'] = 'Select TH Lübeck MyLab or GWDG AcademicCloud.';
$string['mediafound'] = 'Media found: {$a->filename} (type: {$a->mimetype}, area: {$a->filearea}). AI provenance and disclosure have not yet been checked.';
$string['mediawithdisclosure'] = 'Media: {$a->filename} (type: {$a->mimetype}, area: {$a->filearea}). Metadata: {$a->status} Disclosure check: {$a->disclosure}';
$string['mediawithmetadata'] = 'Media: {$a->filename} (type: {$a->mimetype}, area: {$a->filearea}). Metadata: {$a->status} Disclosure in course content has not yet been checked.';
$string['metadatapreservationnotice'] = 'Metadata inspection notice (EXIF remover)';
$string['metadatapreservationnotice_desc'] = '<p><strong>Important: take action before uploading.</strong> In the tested Moodle environment, the enabled EXIF remover removed EXIF, IPTC, XMP and C2PA information relevant to AI provenance checks from the test files used.</p><p>To retain provenance metadata, Moodle administrators must adjust or disable the relevant metadata cleaning <strong>before uploading</strong> the affected media. Alternatively, inspect the unmodified original file outside the metadata-stripping upload process. <strong>Disabling the remover after upload does not restore metadata already removed.</strong> For previously stripped media, inspect the unmodified original or, with administrator approval, upload it again from the original.</p><p>Any such change must be approved by administrators with data protection in mind. This checker neither disables the EXIF remover nor changes media files. Missing provenance metadata neither proves nor rules out AI use. Removing EXIF alone does not necessarily remove IPTC or C2PA data.</p>';
$string['metadeclaredai'] = 'AI origin indicated.';
$string['metadeclaredother'] = 'Other origin type declared (not verified).';
$string['metadisabled'] = 'Metadata inspection is disabled.';
$string['metaerror'] = 'Metadata could not be read reliably.';
$string['metaevidencelabel'] = 'Provenance data';
$string['metalimitationslabel'] = 'Limitations';
$string['metamissing'] = 'File could not be loaded.';
$string['metaskipped'] = 'File skipped because of the size limit.';
$string['metaunavailable'] = 'Metadata utilities are missing or inspection was incomplete.';
$string['metaunknown'] = 'No supported AI provenance statement found.';
$string['metaunsupported'] = 'Metadata inspection for this file type is not yet implemented.';
$string['nomedia'] = 'No media were found in the currently supported course areas. Additional areas are not yet implemented.';
$string['notimplemented'] = 'AI media disclosure checking has not been implemented yet.';
$string['originconfirmationconflict'] = 'Clarify conflicting provenance statements and AI disclosures with the responsible person.';
$string['originconfirmationdeclaredai'] = 'Verify the reported AI provenance with the responsible person; ask which tool was used and how the media was created or edited.';
$string['originconfirmationrequest'] = 'Clarify the origin with the responsible person: Was AI used to create or edit the media? If so, ask which tool was used and how the media was edited.';
$string['pluginname'] = 'Media labelling';



$string['uiapplicabilityai'] = 'Legal note: Have any applicable legal AI-disclosure obligations assessed.';
$string['uiapplicabilityhint'] = 'Legal note: Have any applicable legal AI-disclosure obligations assessed.';
$string['uiapplicabilityunknown'] = 'Legal note: Once origin is clarified, have any applicable disclosure obligations assessed.';
$string['uiattributionauthor'] = 'Creator attribution';
$string['uiattributionfound'] = 'Found';
$string['uiattributionlicense'] = 'Licence statement';
$string['uiattributionnotfound'] = 'Not detected';
$string['uiattributionrightsnotice'] = 'Rights notice';
$string['uiattributionsource'] = 'Source attribution';
$string['uiattributiontitle'] = 'Additional media information (LLM assessment)';
$string['uiattributionunclear'] = 'Unclear';
$string['uiattributionothertitle'] = 'Additional media information';
$string['uiattributionnoassociated'] = 'No associated notice found';
$string['uiattributionnotext'] = 'No visible text context could be reliably associated with this image. Author, licence and source statements therefore could not be assessed automatically.';
$string['uiattributionunassessed'] = 'Undetermined';
$string['uiattributiondisabled'] = 'LLM assessment disabled.';
$string['uiattributionstatus'] = 'Assessment status';
$string['uiattributionerror'] = 'LLM assessment unavailable. Please run the check again.';

$string['uiexternaldisclosure'] = 'External disclosure not automatically checked.';
$string['uiexternalmetadata'] = 'External video; provenance metadata not automatically inspected.';
$string['uiexternalrecommendation'] = 'Open the external video and check its origin and visible AI notice.';
$string['uiexternalvideointro'] = 'AI disclosure for the video found in the activity description configured for display. Actual visibility is not confirmed.';
$string['uiexternalvideorecommend'] = 'Check the video AI notice in the learner view.';
$string['uilabelconfirmation'] = 'Origin confirmation';
$string['uilabeldisclosure'] = 'AI disclosure';
$string['uilabeledit'] = 'Edit activity';
$string['uilabelevidence'] = 'Provenance evidence';
$string['uilabellimitations'] = 'Limitations';
$string['uilabellocation'] = 'Location';
$string['uilabelmedium'] = 'Media';
$string['uilabelmetadata'] = 'Provenance metadata';
$string['uilabelnote'] = 'Important technical note';
$string['uilabelrecommendation'] = 'Next step';
$string['uilabelview'] = 'View';
$string['uilocationcontent'] = 'H5P content';
$string['uilocationcourse'] = 'Course summary / overview';
$string['uilocationh5p'] = 'H5P file';
$string['uilocationoverviewfiles'] = 'Course overview (course image)';
$string['uilocationpackage'] = 'H5P package file';
$string['uilocationsummary'] = 'Course description';
$string['uinoassessment'] = 'Automated disclosure checks are not yet supported for this area.';
$string['uinote'] = 'Metadata alone cannot reliably prove or rule out AI use.';
$string['uirecommendactivityintro'] = 'Check visibility and association of the AI notice in the learner view.';
$string['uirecommendlabel'] = 'Check whether an appropriate visible AI notice is needed.';
$string['uirecommendnotvisible'] = 'Notice found only in an attribute or comment. Check for a visible notice for learners.';
$string['uirecommendother'] = 'Clarify origin if needed; another provenance declaration does not reliably rule out AI use.';
$string['uirecommendunknown'] = 'Clarify origin manually; if AI use is confirmed, check whether a visible notice is needed.';
$string['uirecommendunknownconfirmed'] = 'If AI use is confirmed, check whether a visible AI notice is needed.';
$string['uirecommendverify'] = 'Check that the AI notice is visible and accurate in the learner view.';
$string['uiresultdisclosureai'] = 'An AI disclosure associated with this image was detected.';
$string['uiresultdisclosureattribution'] = 'An author, licence, source or rights statement associated with this image was detected. No explicit AI disclosure was detected; AI provenance remains unresolved.';
$string['uiresultlabel'] = 'Disclosure check result';
$string['uiresultsuccess'] = 'A disclosure statement associated with this image was detected.';
$string['uiverificationlabel'] = 'Limitations of this check';
$string['uiverificationnote'] = 'The actual origin and accuracy of the statements have not been independently confirmed. Visibility checks cover supported HTML rules, not the complete learner view.';
$string['videoerror'] = 'Video disclosure inspection could not be completed.';
$string['videohintattribute'] = 'AI hint found in a video attribute. Visible disclosure not confirmed.';
$string['videohintfound'] = 'AI hint found in the associated video caption. Verify visibility in the course.';
$string['videoneedsreview'] = 'No supported AI disclosure found for the video. Manual review recommended.';
$string['videonotlinked'] = 'Video reference not found in HTML. Disclosure not assessed.';
$string['exifremoverwarning'] = 'The EXIF remover is enabled in this Moodle installation. Certain metadata may be removed when images are uploaded. Impact on the check result: If the Course Checker finds no provenance metadata, it may have been absent from the original file or removed during processing. This does not automatically mean the image was created without AI. Which metadata is removed depends on the configuration. For unclear results, check the original file and visible disclosure.';
$string['htmlindeterminate'] = 'The AI disclosure assessment could not be completed (AI service unavailable or inconclusive result). A missing disclosure has not been established. Please check the disclosure manually.';
$string['uiexifnoticetitle'] = 'EXIF remover is enabled';
$string['uiexifnoticeintro'] = 'Automatic removal of certain image metadata is enabled in this Moodle installation.';
$string['uiexifnoticeimpactlabel'] = 'Impact on media checks';
$string['uiexifnoticeimpact'] = 'If the Course Checker finds no provenance metadata, it may have been absent from the original file or removed during processing. This does not prove that AI was not used.';
$string['uiexifnoticeactionlabel'] = 'Recommendation';
$string['uiexifnoticeaction'] = 'For unclear results, check the original file and the visible disclosure.';
$string['uiexifnoticenote'] = 'The metadata removed depends on Moodle settings. Enabling the EXIF remover alone does not automatically change images already stored.';

$string['verifyexternalsources'] = 'Verify external image sources';
$string['verifyexternalsources_desc'] = 'Checks associated external image sources using limited webpage requests and image comparison. Disabled by default. All unambiguously associated source candidates are considered. Image similarity does not verify authorship or licensing.';

$string['uiexternalsourcelabel'] = 'External image source';
$string['uiexternalsourceidentical'] = 'External image file is byte-identical; authorship and licence are not externally verified.';
$string['uiexternalsourcesimilarity'] = 'External image comparison: {$a}% similarity score. Not proof of authorship or licence.';
$string['uiexternalsourcecomparisonunknown'] = 'External image comparison returned no usable value.';
$string['uiexternalsourceunavailable'] = 'External image source could not be verified conclusively.';

$string['uiexternalauthor'] = 'Author – external comparison';
$string['uiexternallicense'] = 'Licence – external comparison';
$string['uiexternalstatus_supported'] = 'Image-specific source statement agrees (not legal proof).';
$string['uiexternalstatus_contradicted'] = 'Image-specific source statement contradicts the Moodle statement.';
$string['uiexternalstatus_unverifiable'] = 'Unverifiable: no clear agreement can be established.';

$string['uiexternalmoodletext'] = 'Compared Moodle statement';
$string['uiexternalcaptiontext'] = 'External image caption';
$string['uiexternalsourceurl'] = 'Examined source page';

$string['uivisibilitylabel'] = 'Visibility';
$string['uivisibilityvisible'] = 'Media disclosure visible.';
$string['uivisibilityunconfirmed'] = 'Not confirmed – further review required.';
$string['uiemptydisclosure'] = '';
$string['uirecommendbriefunknown'] = 'Clarify the origin of the media with the responsible person.';
