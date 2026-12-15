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
 * AI media disclosure checker.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

use local_course_checker\db\model\check;
use local_course_checker\model\check_plugin_interface;
use stdClass;

/**
 * Checks AI media disclosure in Moodle courses.
 */
class checker implements check_plugin_interface {
    /** Plugin component. */
    private const COMPONENT = 'coursechecker_aidisclosure';

    /**
     * Look only for a statement explicitly identifying the course cover image.
     * A general AI note elsewhere in the summary is not evidence for the cover.
     * Even a match does not prove that the label is visible beside the cover.
     *
     * @param string $html Course summary HTML.
     * @return string Either hint_found or needs_review.
     */
    private function course_image_hint_status(string $html): string {
        return (new disclosure_checker())->inspect_course_cover_intro($html);
    }


    /**
     * Run the checker.
     *
     * @param stdClass $course Moodle course.
     * @param check $check Check result object.
     * @return void
     */
    public function run(stdClass $course, check $check): void {
        $collector = new media_collector();
        $h5pcollector = new h5p_media_collector();
        $contentcollector = new course_content_media_collector();
        $reader = new provenance_reader();
        $storage = get_file_storage();

        // Collect regular Moodle media and H5P media.
        $media = array_merge(
            $collector->collect($course),
            $h5pcollector->collect($course),
            $contentcollector->collect($course)
        );

        $checkmetadata = (bool)get_config(
            self::COMPONENT,
            'checkmetadata'
        );

        // Collect external H5P video references without downloading them.
        $checkvideos = (bool)get_config(
            self::COMPONENT,
            'checkvideos'
        );

        $externalvideos = $checkvideos
            ? (new external_h5p_video_collector())->collect($course)
            : [];

        if (empty($media) && empty($externalvideos)) {
            $check->add_warning(
                get_string('pluginname', self::COMPONENT),
                '',
                get_string('nomedia', self::COMPONENT)
            );
            return;
        }

        // Warn once per course check if Moodle's EXIF remover is enabled.
        // This does not change individual media assessment statuses.
        $exifremoverservice = new \core_files\redactor\services\exifremover_service();

        if ($exifremoverservice->is_enabled()) {
            $check->add_warning(
                get_string('pluginname', self::COMPONENT),
                '',
                get_string('exifremoverwarning', self::COMPONENT) . "\n[[COURSECHECKER_AIDISCLOSURE_EXIF_NOTICE_V1]]"
            );
        }

        $statuskeys = [
            'declared_ai' => 'metadeclaredai',
            'declared_other' => 'metadeclaredother',
            'unavailable' => 'metaunavailable',
            'unknown' => 'metaunknown',
            'unsupported' => 'metaunsupported',
            'skipped' => 'metaskipped',
            'error' => 'metaerror',
            'disabled' => 'metadisabled',
            'missing' => 'metamissing',
        ];

        // Reuse verification results for identical image/source pairs.
        $externalverificationcache = [];

        foreach ($media as $item) {
            $result = null;

            if (!$checkmetadata) {
                $status = 'disabled';
            } else {
                $file = $storage->get_file_by_id($item['fileid']);

                if (!$file) {
                    $status = 'missing';
                } else if (isset($item['entryname'])) {
                    // This media file is inside an H5P package.
                    $result = $this->inspect_h5p_media($file, $item);
                    $status = $result['status'];
                } else if (
                    str_starts_with(
                        $item['mimetype'],
                        'video/'
                    )
                ) {
                    // Inspect metadata of a regular Moodle video.
                    $result = $reader->inspect_file($file);
                    $status = $result['status'];
                } else {
                    // Inspect metadata of a regular Moodle image.
                    $result = $reader->inspect_file($file);
                    $status = $result['status'];
                }
            }

            $metadataresult = $result;
            $disclosurestatusforui = null;
            $disclosurestatus = null;

            $statuskey = $statuskeys[$status] ?? 'metaerror';

            $location = $item['filearea'];

            if (isset($item['entryname'])) {
                $location .= ' / ' . $item['package'];
                $location .= ' / ' . $item['entryname'];
                $location .= ' / Aktivität ' . $item['cmid'];
            }

            $statustext = get_string($statuskey, self::COMPONENT);

            if ($result !== null && !empty($result['evidence'])) {
                $statustext .= ' ' . get_string('metaevidencelabel', self::COMPONENT)
                    . ': ' . implode('; ', $result['evidence']) . '.';
            }

            if ($result !== null && !empty($result['limitations'])) {
                $statustext .= ' ' . get_string('metalimitationslabel', self::COMPONENT)
                    . ': ' . implode('; ', $result['limitations']) . '.';
            }

            $details = (object)[
                'filename' => s($item['filename']),
                'mimetype' => s($item['mimetype']),
                'filearea' => s($location),
                'status' => s($statustext),
            ];

            if (isset($item['entryname'])) {
                $h5pfile = $storage->get_file_by_id($item['fileid']);

                $disclosurestatus = $h5pfile
                    ? $this->inspect_h5p_disclosure(
                        $h5pfile,
                        $item['entryname'],
                        $course,
                        (int)$item['cmid']
                    )
                    : 'error';

                $disclosurekeys = [
                    'hint_found' => 'disclosurehintfound',
                    'hint_in_attribute' => 'disclosurehintattribute',
                    'hint_in_activity_intro' => 'disclosurehintactivityintro',
                    'needs_review' => 'disclosureneedsreview',
                    'not_linked' => 'disclosurenotlinked',
                    'skipped' => 'disclosureskipped',
                    'error' => 'disclosureerror',
                ];

                $details->disclosure = get_string(
                    $disclosurekeys[$disclosurestatus] ?? 'disclosureerror',
                    self::COMPONENT
                );

                $message = get_string(
                    'mediawithdisclosure',
                    self::COMPONENT,
                    $details
                );
            } else if (
                str_starts_with($item['filearea'], 'HVP /') &&
                str_starts_with($item['mimetype'], 'image/')
            ) {
                // Inspect disclosure of an image in a mod_hvp activity.
                $hvpfile = $storage->get_file_by_id($item['fileid']);

                $disclosurestatus = $hvpfile
                    ? $this->inspect_hvp_disclosure($course, $hvpfile)
                    : 'error';

                $disclosurekeys = [
                    'hint_found' => 'hvphintfound',
                    'hint_in_attribute' => 'hvphintattribute',
                    'hint_in_activity_intro' => 'hvphintactivityintro',
                    'needs_review' => 'hvpneedsreview',
                    'not_linked' => 'hvpnotlinked',
                    'skipped' => 'hvpskipped',
                    'error' => 'hvperror',
                ];

                $key = $disclosurekeys[$disclosurestatus] ?? 'hvperror';

                $details->disclosure = get_string(
                    $key,
                    self::COMPONENT
                );

                $message = get_string(
                    'mediawithdisclosure',
                    self::COMPONENT,
                    $details
                );
            } else if (array_key_exists('contenthtml', $item)) {
                // Section summaries, module introductions, Page/Book content,
                // and Resource/Folder media. Only inline HTML media can inherit
                // adjacent captions. Links/downloads require manual review.
                $source = (string)($item['contentsource'] ?? '');
                $disclosurekeys = str_starts_with($item['mimetype'], 'video/')
                    ? [
                        'hint_found' => 'videohintfound',
                        'hint_in_attribute' => 'videohintattribute',
                        'needs_review' => 'videoneedsreview',
                        'not_linked' => 'videonotlinked',
                        'error' => 'videoerror',
                    ]
                    : [
                        'hint_found' => 'htmlhintfound',
                        'hint_in_attribute' => 'htmlhintattribute',
                        'needs_review' => 'htmlneedsreview',
                        'indeterminate' => 'htmlindeterminate',
                        'not_linked' => 'htmlnotlinked',
                        'error' => 'htmlerror',
                    ];
                if ($source !== '') {
                    $disclosurechecker = new disclosure_checker();
                    $result = str_starts_with($item['mimetype'], 'video/')
                        ? $disclosurechecker->inspect_html_video((string)$item['contenthtml'], $source)
                        : $disclosurechecker->inspect_html_image((string)$item['contenthtml'], $source);
                    $disclosurestatusforui = $result['status'] ?? 'error';
                    $key = $disclosurekeys[$disclosurestatusforui] ?? 'htmlerror';
                    $details->disclosure = get_string($key, self::COMPONENT);
                } else {
                    // Do not label a download/linked media file as visibly disclosed.
                    $disclosurestatusforui = 'needs_review';
                    $details->disclosure = get_string('contentmedianotinline', self::COMPONENT);
                }
                $message = get_string('mediawithdisclosure', self::COMPONENT, $details);
            } else if (
                $item['filearea'] === 'summary' &&
                str_starts_with($item['mimetype'], 'video/')
            ) {
                // Inspect the disclosure of a course summary video.
                $disclosurechecker = new disclosure_checker();

                $result = $disclosurechecker->inspect_html_video(
                    $course->summary,
                    '@@PLUGINFILE@@/' . $item['filename']
                );

                $disclosurekeys = [
                    'hint_found' => 'videohintfound',
                    'hint_in_attribute' => 'videohintattribute',
                    'needs_review' => 'videoneedsreview',
                    'not_linked' => 'videonotlinked',
                    'error' => 'videoerror',
                ];

                $disclosurestatusforui = $result['status'] ?? 'error';
                $key = $disclosurekeys[$result['status']]
                    ?? 'videoerror';

                $details->disclosure = get_string(
                    $key,
                    self::COMPONENT
                );

                $message = get_string(
                    'mediawithdisclosure',
                    self::COMPONENT,
                    $details
                );
            } else if (
                $item['filearea'] === 'summary' &&
                str_starts_with($item['mimetype'], 'image/')
            ) {
                // Inspect disclosure associated with a course summary image.
                $disclosurechecker = new disclosure_checker();

                $result = $disclosurechecker->inspect_html_image(
                    $course->summary,
                    '@@PLUGINFILE@@/' . $item['filename']
                );

                $disclosurekeys = [
                    'hint_found' => 'htmlhintfound',
                    'hint_in_attribute' => 'htmlhintattribute',
                    'needs_review' => 'htmlneedsreview',
                        'indeterminate' => 'htmlindeterminate',
                    'not_linked' => 'htmlnotlinked',
                    'error' => 'htmlerror',
                ];

                $disclosurestatusforui = $result['status'] ?? 'error';
                $key = $disclosurekeys[$result['status']] ?? 'htmlerror';

                $details->disclosure = get_string(
                    $key,
                    self::COMPONENT
                );

                $message = get_string(
                    'mediawithdisclosure',
                    self::COMPONENT,
                    $details
                );
            } else if (
                // AIDISCLOSURE_COURSEIMAGE_13B_20261122.
                $item['filearea'] === 'overviewfiles' &&
                str_starts_with($item['mimetype'], 'image/')
            ) {
                // A cover image has no built-in visible caption in Moodle.
                // Check only a statement explicitly naming the course cover in
                // the course summary; final on-screen visibility needs review.
                $disclosurestatusforui = $this->course_image_hint_status(
                    (string)$course->summary
                );
                $key = $disclosurestatusforui === 'hint_found'
                    ? 'courseimagehintfound'
                    : 'courseimageneedsreview';
                $details->disclosure = get_string($key, self::COMPONENT);
                $message = get_string('mediawithdisclosure', self::COMPONENT, $details);
            } else {
                $message = get_string(
                    'mediawithmetadata',
                    self::COMPONENT,
                    $details
                );
            }

            // Structured UI only: does not change the existing finding or 13a/13b/13c checks.
            if ($disclosurestatusforui === null && isset($disclosurestatus)) {
                $disclosurestatusforui = $disclosurestatus;
            }
            // Request manual confirmation when evidence is absent, conflicting or
            // accompanied by C2PA validation problems. No automatic authenticity claim.
            $needsconfirmation = $this->needs_origin_confirmation(
                $checkmetadata,
                $status,
                $disclosurestatusforui,
                $metadataresult['evidence'] ?? []
            );

            $confirmationkey = 'originconfirmationrequest';
            if ($status === 'declared_ai') {
                $confirmationkey = 'originconfirmationdeclaredai';
            } else if ($status === 'declared_other') {
                $confirmationkey = 'originconfirmationconflict';
            }

            $confirmation = $needsconfirmation
                ? get_string($confirmationkey, self::COMPONENT)
                : '';
            $display = [
                'filename' => (string)$item['filename'],
                'mimetype' => (string)$item['mimetype'],
                'location' => (string)$location,
                'metadata' => get_string($statuskey, self::COMPONENT),
                'evidence' => array_map(
                    static fn($value): array => ['text' => (string)$value],
                    array_slice($metadataresult['evidence'] ?? [], 0, 8)
                ),
                'limitations' => array_map(
                    static fn($value): array => ['text' => (string)$value],
                    array_slice($metadataresult['limitations'] ?? [], 0, 5)
                ),
                'disclosure' => isset($details->disclosure) ? (string)$details->disclosure :
                    get_string('uinoassessment', self::COMPONENT),
                'recommendation' => $this->recommendation_for_ui(
                    $status,
                    $disclosurestatusforui
                ) . ' ' . $this->applicability_for_ui(
                    $status,
                    $disclosurestatusforui
                ),
                'confirmation' => $confirmation,
                'locationrefs' => $this->location_references_for_ui($course, $item),
            ];
            // Inspect author, licence and source declarations associated
            // with this exact inline image, independently of AI disclosure.
            $hasrecognizedattribution = false;
            $hasexternalconflict = false;
            $associatedhtml = '';
            $associatedsource = '';
            $associatedtext = null;

            if (str_starts_with((string)$item['mimetype'], 'image/')) {
                // Show one explanation when no associated image text exists.
                $display['attribution'] = [
                    'title' => get_string('uiattributionothertitle', self::COMPONENT),
                    'entries' => [
                        [
                            'label' => get_string('uiattributionstatus', self::COMPONENT),
                            'state' => get_string('uiattributionnotext', self::COMPONENT),
                        ],
                    ],
                ];

                $associatedhtml = '';
                $associatedsource = '';

                if (
                    array_key_exists('contenthtml', $item) &&
                    !empty($item['contentsource'])
                ) {
                    $associatedhtml = (string)$item['contenthtml'];
                    $associatedsource = (string)$item['contentsource'];
                } else if ($item['filearea'] === 'summary') {
                    $associatedhtml = (string)$course->summary;
                    $associatedsource = '@@PLUGINFILE@@/' . $item['filename'];
                }

                if ($associatedhtml !== '' && $associatedsource !== '') {
                    $textchecker = new disclosure_checker();
                    $associatedtext = $textchecker->get_associated_image_text(
                        $associatedhtml,
                        $associatedsource
                    );

                    if ($associatedtext !== null) {
                        $display['attribution'] = [
                            'title' => get_string('uiattributionothertitle', self::COMPONENT),
                            'entries' => [
                                [
                                    'label' => get_string('uiattributionstatus', self::COMPONENT),
                                    'state' => get_string('uiattributiondisabled', self::COMPONENT),
                                ],
                            ],
                        ];
                    }

                    if (
                        $associatedtext !== null &&
                        get_config('coursechecker_aidisclosure', 'llmenabled')
                    ) {
                        // Reuse results for identical associated texts.
                        static $attributioncache = [];
                        $cachekey = hash('sha256', $associatedtext);

                        if (!array_key_exists($cachekey, $attributioncache)) {
                            $llmchecker = new llm_disclosure_checker();
                            $attributioncache[$cachekey] =
                                $llmchecker->check_attribution($associatedtext);
                        }

                        if (is_array($attributioncache[$cachekey])) {
                            $attribution = $attributioncache[$cachekey];
                            $hasrecognizedattribution = ($attribution['author'] ?? null) === true
                                || ($attribution['license'] ?? null) === true
                                || ($attribution['source'] ?? null) === true
                                || ($attribution['rights_notice'] ?? null) === true;

                            $labels = [
                                'author' => 'uiattributionauthor',
                                'license' => 'uiattributionlicense',
                                'source' => 'uiattributionsource',
                                'rights_notice' => 'uiattributionrightsnotice',
                            ];
                            $entries = [];

                            foreach ($labels as $field => $labelkey) {
                                $value = $attributioncache[$cachekey][$field] ?? null;

                                if ($value === true) {
                                    $statekey = 'uiattributionfound';
                                } else if ($value === false) {
                                    $statekey = 'uiattributionnotfound';
                                } else {
                                    $statekey = 'uiattributionunclear';
                                }

                                $entries[] = [
                                    'label' => get_string($labelkey, self::COMPONENT),
                                    'state' => get_string($statekey, self::COMPONENT),
                                ];
                            }

                            $display['attribution'] = [
                                'title' => get_string('uiattributiontitle', self::COMPONENT),
                                'entries' => $entries,
                            ];
                        } else {
                            // Preserve all four fields as undetermined on API failure.
                            $display['attribution']['entries'][0]['state'] = get_string(
                                'uiattributionerror',
                                self::COMPONENT
                            );
                        }
                    }
                }
            }

            // AIDISCLOSURE_EXTERNAL_SOURCE_VERIFICATION.
            // Independent of the AI-origin and local attribution checks.
            if (
                get_config(self::COMPONENT, 'verifyexternalsources') &&
                in_array((string)$item['mimetype'], ['image/jpeg', 'image/png'], true) &&
                !isset($item['entryname']) &&
                !empty($associatedhtml) &&
                !empty($associatedsource) &&
                !empty($associatedtext)
            ) {
                $links = (new disclosure_checker())->get_associated_image_links(
                    $associatedhtml,
                    $associatedsource
                );

                $sources = [];
                foreach ($links as $link) {
                    if (
                        ($link['type'] ?? '') === 'source_candidate' &&
                            !empty($link['url'])
                    ) {
                        $sources[$link['url']] = $link['url'];
                    }
                }

                // Do not guess if multiple source candidates exist.
                if (count($sources) === 1) {
                    $sourceurl = reset($sources);
                    $storedimage = $storage->get_file_by_id((int)$item['fileid']);

                    if (
                        $storedimage && !$storedimage->is_directory() &&
                            $storedimage->get_filesize() <= 2097152
                    ) {
                        $cachekey = $storedimage->get_contenthash() . ':' .
                            hash('sha256', $sourceurl);

                        if (!array_key_exists($cachekey, $externalverificationcache)) {
                            try {
                                $externalverificationcache[$cachekey] =
                                    (new source_verifier())->verify(
                                        $storedimage->get_content(),
                                        $sourceurl
                                    );
                            } catch (\Throwable $exception) {
                                $externalverificationcache[$cachekey] = [
                                    'status' => 'unavailable',
                                ];
                            }
                        }

                        if (isset($externalverificationcache[$cachekey])) {
                            $verification = $externalverificationcache[$cachekey];
                            // AIDISCLOSURE_EXTERNAL_ATTRIBUTION_COMPARISON.
                            // Compare statements, not legal authenticity.
                            $caption = trim((string)($verification['image_caption'] ?? ''));

                            if (
                                $caption !== '' &&
                                $associatedtext !== null &&
                                get_config(self::COMPONENT, 'llmenabled') &&
                                (
                                    ($verification['status'] ?? '') === 'identical_file' ||
                                    (
                                        ($verification['status'] ?? '') === 'comparison_available' &&
                                        ($verification['image_candidate_status'] ?? '') === 'image_candidates' &&
                                        ($verification['comparison']['status'] ?? '') === 'compared' &&
                                        (float)($verification['comparison']['similarity'] ?? 0) >= 99.0
                                    )
                                )
                            ) {
                                $externalattribution = (
                                    new llm_disclosure_checker()
                                )->compare_external_attribution(
                                    $associatedtext,
                                    $caption
                                );

                                foreach (['author', 'license'] as $field) {
                                    $value = $externalattribution[$field] ?? 'unverifiable';
                                    if (in_array($value, ['contradicted', 'conflict', 'mismatch'], true)) {
                                        $hasexternalconflict = true;
                                    }

                                    $display['attribution']['entries'][] = [
                                        'label' => $field === 'author'
                                            ? get_string(
                                                'uiexternalauthor',
                                                self::COMPONENT
                                            )
                                            : get_string(
                                                'uiexternallicense',
                                                self::COMPONENT
                                            ),
                                        'state' => get_string(
                                            'uiexternalstatus_' . $value,
                                            self::COMPONENT
                                        ),
                                    ];
                                }

                                // Show the exact statements used for comparison.
                                // These are source claims, not legal evidence.
                                $display['attribution']['entries'][] = [
                                    'label' => get_string(
                                        'uiexternalmoodletext',
                                        self::COMPONENT
                                    ),
                                    'state' => mb_substr(
                                        trim($associatedtext),
                                        0,
                                        500
                                    ),
                                ];

                                $display['attribution']['entries'][] = [
                                    'label' => get_string(
                                        'uiexternalcaptiontext',
                                        self::COMPONENT
                                    ),
                                    'state' => mb_substr($caption, 0, 500),
                                ];
                            }

                            // Show the source page independently of LLM text comparison.
                            if (
                                !empty($sourceurl) &&
                                in_array(
                                    $verification['status'] ?? '',
                                    ['identical_file', 'comparison_available'],
                                    true
                                )
                            ) {
                                $display['attribution']['entries'][] = [
                                    'label' => get_string(
                                        'uiexternalsourceurl',
                                        self::COMPONENT
                                    ),
                                    'state' => mb_substr(
                                        (string)$sourceurl,
                                        0,
                                        600
                                    ),
                                    'externalsourcehref' => (
                                        filter_var($sourceurl, FILTER_VALIDATE_URL) &&
                                        in_array(
                                            strtolower((string)parse_url(
                                                $sourceurl,
                                                PHP_URL_SCHEME
                                            )),
                                            ['http', 'https'],
                                            true
                                        ) &&
                                        !empty(parse_url(
                                            $sourceurl,
                                            PHP_URL_HOST
                                        )) &&
                                        parse_url($sourceurl, PHP_URL_USER) === null &&
                                        parse_url($sourceurl, PHP_URL_PASS) === null
                                    ) ? $sourceurl : '',
                                ];
                            }

                            $verificationstatus = $verification['status'] ?? 'unavailable';

                            if ($verificationstatus === 'identical_file') {
                                $state = get_string('uiexternalsourceidentical', self::COMPONENT);
                            } else if ($verificationstatus === 'comparison_available') {
                                $similarity = $verification['comparison']['similarity'] ?? null;
                                $state = is_numeric($similarity)
                                    ? get_string(
                                        'uiexternalsourcesimilarity',
                                        self::COMPONENT,
                                        number_format((float)$similarity, 3, ',', '')
                                    )
                                    : get_string(
                                        'uiexternalsourcecomparisonunknown',
                                        self::COMPONENT
                                    );
                            } else {
                                $state = get_string('uiexternalsourceunavailable', self::COMPONENT);
                            }

                            $display['attribution']['entries'][] = [
                                'label' => get_string('uiexternalsourcelabel', self::COMPONENT),
                                'state' => $state,
                            ];
                        }
                    }
                }
            }

            // Provisional success for images with associated HTML labels.
            // Learner visibility and legal compliance remain unverified.
            $hashtmlcontext = $item['filearea'] === 'summary'
                || (
                    !empty($item['contenthtml'])
                    && !empty($item['contentsource'])
                    && !in_array(
                        $disclosurestatusforui,
                        ['error', 'not_linked', 'hint_in_attribute', 'hint_in_activity_intro'],
                        true
                    )
                );

            $iseligiblehtmlimage = $hashtmlcontext
                && str_starts_with((string)$item['mimetype'], 'image/');

            $hasaihint = $disclosurestatusforui === 'hint_found';

            // A declared AI origin needs an AI disclosure.
            // A non-AI declaration must not contradict an AI disclosure.
            $isconflicting = ($status === 'declared_ai' && !$hasaihint)
                || ($status === 'declared_other' && $hasaihint);

            $islabelledsummaryimage = $iseligiblehtmlimage
                && !$isconflicting
                && !in_array(
                    $disclosurestatusforui,
                    ['hint_in_attribute', 'hint_in_activity_intro'],
                    true
                )
                && ($hasaihint || $hasrecognizedattribution)
                && !$hasexternalconflict;

            // Present a successful label check without claiming that the
            // provenance, legal validity or learner visibility was verified.
            if ($islabelledsummaryimage) {
                $display['disclosure'] = get_string(
                    $hasaihint ? 'uiresultdisclosureai' : 'uiemptydisclosure',
                    self::COMPONENT
                );
                $display['labelrecommendation'] = '';
                $display['recommendation'] = '';
                $display['labelconfirmation'] = get_string(
                    'uiverificationlabel',
                    self::COMPONENT
                );
                $display['confirmation'] = '';
            } else if (
                !in_array($status, ['declared_ai', 'declared_other'], true)
                && !$hasaihint
                && $disclosurestatusforui !== 'error'
            ) {
                $display['recommendation'] = get_string(
                    'uirecommendbriefunknown',
                    self::COMPONENT
                );
                $display['confirmation'] = '';
            }

            // Static HTML visibility, not a full learner-browser test.
            if ($iseligiblehtmlimage) {
                $display['attribution']['entries'][] = [
                    'label' => get_string(
                        'uivisibilitylabel',
                        self::COMPONENT
                    ),
                    'state' => get_string(
                        (
                            $disclosurestatusforui === 'hint_found' ||
                            ($associatedtext !== null && $hasrecognizedattribution)
                        )
                            ? 'uivisibilityvisible'
                            : 'uivisibilityunconfirmed',
                        self::COMPONENT
                    ),
                ];
            }

            $message = $this->append_ui_data($message, $display);

            if ($islabelledsummaryimage) {
                $check->add_successful(
                    get_string('pluginname', self::COMPONENT),
                    '',
                    $message
                );
            } else {
                $check->add_warning(
                    get_string('pluginname', self::COMPONENT),
                    '',
                    $message
                );
            }
        }

        // Report external H5P videos separately.
        global $DB;

        foreach ($externalvideos as $activity) {
            $videodisclosure = 'needs_review';

            // Only supported H5P activity types are examined.
            if (in_array($activity['modname'], ['hvp', 'h5pactivity'], true)) {
                $cm = $DB->get_record(
                    'course_modules',
                    ['id' => (int)$activity['cmid']],
                    'id, instance, showdescription'
                );

                if ($cm && (int)$cm->showdescription === 1) {
                    $record = $DB->get_record(
                        $activity['modname'],
                        ['id' => (int)$cm->instance],
                        'id, intro'
                    );

                    if ($record && !empty($record->intro)) {
                        $disclosurechecker = new disclosure_checker();

                        $videodisclosure = $disclosurechecker->inspect_external_video_intro(
                            (string)$record->intro,
                            true
                        );
                    }
                }
            }
            $details = (object)[
                'name' => s($activity['name']),
                'cmid' => (int)$activity['cmid'],
                'modname' => s($activity['modname']),
                'sources' => s(implode(', ', $activity['urls'])),
            ];

            $message = get_string(
                'externalh5pvideos',
                self::COMPONENT,
                $details
            );

            $display = [
                'filename' => (string)$activity['name'],
                'mimetype' => (string)$activity['modname'],
                'location' => 'Aktivität ' . (int)$activity['cmid'],
                'metadata' => get_string('uiexternalmetadata', self::COMPONENT),
                'evidence' => [],
                'limitations' => [],
                'disclosure' => $videodisclosure === 'hint_in_activity_intro'
                    ? get_string('uiexternalvideointro', self::COMPONENT)
                    : get_string('uiexternaldisclosure', self::COMPONENT),

                'recommendation' => (
                    $videodisclosure === 'hint_in_activity_intro'
                        ? get_string('uiexternalvideorecommend', self::COMPONENT)
                        : get_string('uiexternalrecommendation', self::COMPONENT)
                ) . ' ' . (
                    $videodisclosure === 'hint_in_activity_intro'
                        ? get_string('uiapplicabilityhint', self::COMPONENT)
                        : get_string('uiapplicabilityunknown', self::COMPONENT)
                ),
                'confirmation' => $checkmetadata
                    ? get_string('originconfirmationrequest', self::COMPONENT)
                    : '',
                                'locationrefs' => [[
                    'type' => 'module',
                    'id' => (int)$activity['cmid'],
                    'label' => 'Aktivität ' . (int)$activity['cmid'],
                ]],
            ];
            $message = $this->append_ui_data($message, $display);

            $check->add_warning(
                get_string('pluginname', self::COMPONENT),
                '',
                $message
            );
        }
    }

    /**
     * Suggest a manual provenance request only when it is relevant.
     *
     * @param bool $checkmetadata Whether metadata checking is enabled.
     * @param string $status Provenance result status.
     * @param string|null $disclosurestatus Disclosure result status.
     * @param array $evidence Bounded provenance evidence strings.
     * @return bool Whether a person should be asked to confirm the origin.
     */
    private function needs_origin_confirmation(
        bool $checkmetadata,
        string $status,
        ?string $disclosurestatus,
        array $evidence
    ): bool {
        if (!$checkmetadata) {
            return false;
        }

        if (
            in_array($status, [
            'unknown', 'unavailable', 'unsupported', 'missing', 'error', 'skipped',
            ], true)
        ) {
            return true;
        }

        // Conflicting hints: a non-generative declaration and a positive AI notice.
        if (
            $status === 'declared_other' && in_array($disclosurestatus, [
            'hint_found', 'hint_in_attribute', 'hint_in_activity_intro',
            ], true)
        ) {
            return true;
        }

        // Declared AI provenance is not independently verified. Ask the
        // responsible person to confirm the origin, including for IPTC/XMP
        // declarations without reported C2PA validation problems.
        if ($status === 'declared_ai') {
            return true;
        }

        return false;
    }

    /**
     * Recommend a next step; missing provenance must never be treated as AI proof.
     *
     * @param string $status Metadata outcome.
     * @param string|null $disclosurestatus Visible disclosure outcome.
     * @return string Localised recommendation.
     */
    private function recommendation_for_ui(string $status, ?string $disclosurestatus): string {
        // AIDISCLOSURE_13B_VISIBLE_RECOMMENDATION_20261122.
        // An embedded/hidden declaration must not be mistaken for visible disclosure.
        if ($disclosurestatus === 'hint_in_attribute') {
            return get_string('uirecommendnotvisible', self::COMPONENT);
        }
        if ($disclosurestatus === 'hint_in_activity_intro') {
            return get_string('uirecommendactivityintro', self::COMPONENT);
        }
        $hint = in_array($disclosurestatus, ['hint_found', 'hint_in_attribute'], true);
        if ($status === 'declared_ai' && !$hint) {
            return get_string('uirecommendlabel', self::COMPONENT);
        }
        if ($hint) {
            return get_string('uirecommendverify', self::COMPONENT);
        }
        if ($status === 'declared_other') {
            return get_string('uirecommendother', self::COMPONENT);
        }
        return get_string('uirecommendunknown', self::COMPONENT);
    }

    /**
     * Identify a course or activity without building links inside the scheduled task.
     * The report renderer resolves access rights when the result is viewed.
     *
     * @param stdClass $course Course record.
     * @param array $item Collected media entry.
     * @return array Source references.
     */
    private function location_references_for_ui(stdClass $course, array $item): array {
        $cmid = (int)($item['cmid'] ?? 0);
        if (!$cmid && str_starts_with((string)$item['filearea'], 'HVP /')) {
            $file = get_file_storage()->get_file_by_id((int)$item['fileid']);
            if ($file) {
                $context = \context::instance_by_id($file->get_contextid(), IGNORE_MISSING);
                if ($context && $context->contextlevel === CONTEXT_MODULE) {
                    $cmid = (int)$context->instanceid;
                }
            }
        }
        if ($cmid) {
            $reference = [
                'type' => 'module',
                'id' => $cmid,
                'label' => 'Aktivität ' . $cmid,
            ];
            if (!empty($item['lessonpageid'])) {
                $reference['lessonpageid'] = (int)$item['lessonpageid'];
            }
            if (!empty($item['bookchapterid'])) {
                $reference['bookchapterid'] = (int)$item['bookchapterid'];
            }
            if (!empty($item['glossaryentryid'])) {
                $reference['glossaryentryid'] = (int)$item['glossaryentryid'];
            }
            if (!empty($item['datarecordid'])) {
                $reference['datarecordid'] = (int)$item['datarecordid'];
            }
            if (!empty($item['quizquestionid']) && !empty($item['quizslotid'])) {
                $reference['quizquestionid'] = (int)$item['quizquestionid'];
                $reference['quizslotid'] = (int)$item['quizslotid'];
            }
            return [$reference];
        }
        if (!empty($item['sectionid'])) {
            return [[
                'type' => 'section',
                'id' => (int)$item['sectionid'],
                'label' => (string)$item['filearea'],
            ]];
        }
        return [[
            'type' => 'course',
            'id' => (int)$course->id,
            'label' => get_string('uilocationcourse', self::COMPONENT),
        ]];
    }

    /**
     * Recommend a manual applicability assessment for AI disclosure requirements.
     *
     * This is not an automated legal determination.
     *
     * @param string $status Metadata outcome.
     * @param string|null $disclosurestatus Disclosure outcome.
     * @return string Localised applicability guidance.
     */
    private function applicability_for_ui(
        string $status,
        ?string $disclosurestatus
    ): string {
        if ($status === 'declared_ai') {
            return get_string('uiapplicabilityai', self::COMPONENT);
        }

        if (
            in_array(
                $disclosurestatus,
                ['hint_found', 'hint_in_attribute', 'hint_in_activity_intro'],
                true
            )
        ) {
            return get_string('uiapplicabilityhint', self::COMPONENT);
        }

        return get_string('uiapplicabilityunknown', self::COMPONENT);
    }


    /**
     * Store optional display fields alongside a plain-text fallback result.
     *
     * @param string $message Existing report message.
     * @param array $display UI fields.
     * @return string Report message with bounded JSON payload.
     */
    private function append_ui_data(string $message, array $display): string {
        // Keep all relevant guidance in one recommendation section.
        // Do not remove the origin confirmation decision.
        $confirmation = trim((string)($display['confirmation'] ?? ''));
        $islimitnote = ($display['labelconfirmation'] ?? '')
            === get_string('uiverificationlabel', self::COMPONENT);

        if ($confirmation !== '' && !$islimitnote) {
            $recommendation = trim((string)($display['recommendation'] ?? ''));

            // Avoid repeating "clarify origin" when a confirmation
            // request already provides the concrete action.
            $unknown = get_string('uirecommendunknown', self::COMPONENT);
            if (str_starts_with($recommendation, $unknown)) {
                $recommendation = get_string(
                    'uirecommendunknownconfirmed',
                    self::COMPONENT
                ) . substr($recommendation, strlen($unknown));
            }

            if (!str_contains($recommendation, $confirmation)) {
                $display['recommendation'] = trim(
                    $recommendation . ' ' . $confirmation
                );
            } else {
                $display['recommendation'] = $recommendation;
            }
            $display['confirmation'] = '';
        }

        $display += [
            'labelmedium' => get_string('uilabelmedium', self::COMPONENT),
            'labellocation' => get_string('uilabellocation', self::COMPONENT),
            'labelmetadata' => get_string('uilabelmetadata', self::COMPONENT),
            'labelevidence' => get_string('uilabelevidence', self::COMPONENT),
            'labellimitations' => get_string('uilabellimitations', self::COMPONENT),
            'labeldisclosure' => get_string('uilabeldisclosure', self::COMPONENT),
            'labelrecommendation' => get_string('uilabelrecommendation', self::COMPONENT),
            'labelconfirmation' => get_string('uilabelconfirmation', self::COMPONENT),
            'labelview' => get_string('uilabelview', self::COMPONENT),
            'labeledit' => get_string('uilabeledit', self::COMPONENT),
            'labelnote' => get_string('uilabelnote', self::COMPONENT),
            'note' => get_string('uinote', self::COMPONENT),
        ];
        $json = json_encode($display, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            $encoded = base64_encode($json);
            if (strlen($encoded) <= 16000) {
                $message .= "\n[[COURSECHECKER_AIDISCLOSURE_V1:" . $encoded . ']]';
            }
        }
        return $message;
    }

    /**
     * Inspect declared provenance metadata of an H5P media entry.
     *
     * @param \stored_file $package Moodle H5P package.
     * @param array $item Media information.
     * @return array Metadata inspection result.
     */
    private function inspect_h5p_media(
        \stored_file $package,
        array $item
    ): array {
        // Reuse the 13a metadata parser for ALL supported embedded media types.
        if ($package->get_filesize() > 100 * 1024 * 1024) {
            return ['status' => 'skipped'];
        }

        $temp = tempnam(sys_get_temp_dir(), 'aid_h5p_');

        if ($temp === false) {
            return ['status' => 'error'];
        }

        try {
            if (!$package->copy_content_to($temp)) {
                return ['status' => 'error'];
            }

            $zip = new \ZipArchive();

            if ($zip->open($temp) !== true) {
                return ['status' => 'error'];
            }

            try {
                $entry = $item['entryname'];
                $stat = $zip->statName($entry);

                if ($stat === false) {
                    return ['status' => 'missing'];
                }

                if ($stat['size'] > 20 * 1024 * 1024) {
                    return ['status' => 'skipped'];
                }

                $content = $zip->getFromName($entry);

                if ($content === false) {
                    return ['status' => 'error'];
                }

                return (new provenance_reader())->inspect_bytes(
                    $content,
                    $item['mimetype']
                );
            } finally {
                $zip->close();
            }
        } catch (\Throwable $exception) {
            return ['status' => 'error'];
        } finally {
            @unlink($temp);
        }
    }

    /**
     * Inspect disclosure for an image stored in a mod_hvp activity.
     *
     * @param stdClass $course Moodle course.
     * @param \stored_file $file Moodle media file.
     * @return string Disclosure status.
     */
    private function inspect_hvp_disclosure(
        stdClass $course,
        \stored_file $file
    ): string {
        global $DB;

        try {
            $context = \context::instance_by_id(
                $file->get_contextid()
            );

            if ($context->contextlevel !== CONTEXT_MODULE) {
                return 'not_linked';
            }

            $cm = get_fast_modinfo($course)->get_cm(
                $context->instanceid
            );

            if ($cm->modname !== 'hvp') {
                return 'not_linked';
            }

            $hvp = $DB->get_record(
                'hvp',
                ['id' => $cm->instance],
                'id,json_content,intro'
            );

            if (!$hvp || !is_string($hvp->json_content)) {
                return 'error';
            }

            $imagepath = ltrim(
                $file->get_filepath(),
                '/'
            ) . $file->get_filename();

            $checker = new disclosure_checker();

            $result = $checker->inspect_hvp_image_json(
                $hvp->json_content,
                $imagepath
            );

            // AIDISCLOSURE_13B_HVP_ACTIVITYINTRO_20261123.
            // A stored description is not necessarily shown to learners.
            // Reuse the conservative image-reference check already used by H5P.
            $status = $result['status'] ?? 'error';
            if (in_array($status, ['needs_review', 'hint_in_attribute'], true)) {
                $module = $DB->get_record('course_modules', [
                    'id' => $cm->id,
                    'course' => $course->id,
                    'deletioninprogress' => 0,
                ], 'id,showdescription');

                if (
                    $module && !empty($module->showdescription) &&
                    is_string($hvp->intro) && trim($hvp->intro) !== ''
                ) {
                    $introstatus = $checker->inspect_h5p_activity_intro(
                        $hvp->json_content,
                        $imagepath,
                        $hvp->intro
                    );
                    if ($introstatus === 'hint_in_activity_intro') {
                        $status = $introstatus;
                    }
                }
            }

            return $status;
        } catch (\Throwable $exception) {
            return 'error';
        }
    }

    /**
     * Inspect the disclosure associated with an H5P media entry.
     *
     * @param \stored_file $package H5P package.
     * @param string $entryname Media path inside the package.
     * @param stdClass $course Moodle course.
     * @param int $cmid Module id.
     * @return string Disclosure status.
     */
    private function inspect_h5p_disclosure(
        \stored_file $package,
        string $entryname,
        stdClass $course,
        int $cmid
    ): string {
        if (!class_exists(\ZipArchive::class)) {
            return 'error';
        }

        if ($package->get_filesize() > 100 * 1024 * 1024) {
            return 'skipped';
        }

        $temp = tempnam(sys_get_temp_dir(), 'aid_disclosure_');

        if ($temp === false) {
            return 'error';
        }

        try {
            $package->copy_content_to($temp);

            $zip = new \ZipArchive();

            if ($zip->open($temp) !== true) {
                return 'error';
            }

            try {
                $jsonpath = 'content/content.json';
                $stat = $zip->statName($jsonpath);

                if ($stat === false || $stat['size'] > 2 * 1024 * 1024) {
                    return 'error';
                }

                $json = $zip->getFromName($jsonpath);

                if ($json === false) {
                    return 'error';
                }

                $checker = new disclosure_checker();
                $result = $checker->inspect_h5p_media_image(
                    $json,
                    $entryname
                );

                // AIDISCLOSURE_13B_H5P_ACTIVITYINTRO_20261123.
                // Keep the existing image-level result unless an explicit and
                // displayed activity description can be linked unambiguously.
                $status = $result['status'] ?? 'error';
                if (in_array($status, ['needs_review', 'hint_in_attribute'], true)) {
                    global $DB;
                    try {
                        $cm = $DB->get_record('course_modules', [
                            'id' => $cmid,
                            'course' => $course->id,
                            'deletioninprogress' => 0,
                        ], 'id,instance,showdescription');
                        $cmdata = $cm ? get_fast_modinfo($course)->get_cm($cmid) : null;
                        if ($cm && $cm->showdescription && $cmdata && $cmdata->modname === 'h5pactivity') {
                            $activity = $DB->get_record('h5pactivity', [
                                'id' => $cm->instance,
                                'course' => $course->id,
                            ], 'id,intro');
                            if ($activity && is_string($activity->intro)) {
                                $introstatus = $checker->inspect_h5p_activity_intro(
                                    $json,
                                    $entryname,
                                    $activity->intro
                                );
                                if ($introstatus === 'hint_in_activity_intro') {
                                    $status = $introstatus;
                                }
                            }
                        }
                    // phpcs:disable Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                    } catch (\Throwable $exception) {
                        // An inaccessible activity is not proof of a visible hint.
                    }
                    // phpcs:enable Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                }
                return $status;
            } finally {
                $zip->close();
            }
        } catch (\Throwable $exception) {
            return 'error';
        } finally {
            @unlink($temp);
        }
    }
}
