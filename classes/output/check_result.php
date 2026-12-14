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

namespace local_course_checker\output;

use local_course_checker\db\model\check_result as check_result_model;
use local_course_checker\translation_manager;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * Templatable and renderable wrapper for a single check result entry.
 *
 * Converts a persistent check result record into Mustache-ready data, including icon and status formatting.
 *
 * @package    local_course_checker
 * @copyright  2025 Stefan Dani, Fernfachhochschule Schweiz (FFHS) <stefan.dani@ffhs.ch>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_result implements renderable, templatable {
    /**
     * @var check_result_model The persistent model for the individual check result.
     */
    private check_result_model $checkresult;

    /**
     * check_result constructor.
     *
     * @param check_result_model $checkresult The persistent check result instance.
     */
    public function __construct(check_result_model $checkresult) {
        $this->checkresult = $checkresult;
    }

    /**
     * Prepare the check result data for use in a Mustache template.
     *
     * Translates title/message if necessary, resolves status-based styling and icon.
     *
     * @param renderer_base $output Moodle renderer used for generating the status icon.
     * @return stdClass Template-compatible object with formatted check result data.
     */
    public function export_for_template(renderer_base $output) {
        $data = [
            'title' => translation_manager::resolve($this->checkresult->get('title')),
            'link' => $this->checkresult->get('link'),
            'message' => translation_manager::resolve($this->checkresult->get('message')),
            'timestamp' => userdate($this->checkresult->get('timestamp'), '%A, %x %R'),
        ];

        // Decode optional structured output only for CurrentClaims messages.
        // Never interpret this value as HTML; Mustache escapes its fields.
        $rawmessage = (string)$this->checkresult->get('message');
        $marker = "
[[COURSECHECKER_CURRENTCLAIMS_V1:";
        $markerposition = strrpos($rawmessage, $marker);
        if ($markerposition !== false && str_ends_with($rawmessage, ']]')) {
            $encoded = substr($rawmessage, $markerposition + strlen($marker), -2);
            if (strlen($encoded) <= 16000) {
                $json = base64_decode($encoded, true);
                $structured = $json === false ? null : json_decode($json, true);
                if (
                    is_array($structured) &&
                    isset($structured['original'], $structured['claim'], $structured['status'])
                ) {
                    // Source links are URL-scheme-checked before appearing in href attributes.
                    $sources = [];
                    foreach ($structured['sources'] ?? [] as $source) {
                        $url = is_array($source) ? (string)($source['url'] ?? '') : '';
                        if (str_starts_with($url, 'https://')) {
                            $sources[] = $source;
                        }
                    }
                    $structured['sources'] = $sources;
                    $structured['hassources'] = !empty($sources);
                    $structured['locationlinks'] = $this->get_currentclaims_location_links($structured);
                    $structured['haslocationlinks'] = !empty($structured['locationlinks']);
                    $data['currentclaims'] = $structured;
                    $data['message'] = translation_manager::resolve(substr($rawmessage, 0, $markerposition));
                } else if (is_array($structured) && ($structured['manual'] ?? false) === true) {
                    $data['currentclaimslocationlinks'] = $this->get_currentclaims_location_links($structured);
                    $data['message'] = translation_manager::resolve(substr($rawmessage, 0, $markerposition));
                }
            }
        }
        // Aidisclosure reports use the same safe structured display technique as CurrentClaims.
        // Fields are plain text; hyperlinks are resolved only from saved local source IDs.
        $aidmarker = "\n[[COURSECHECKER_AIDISCLOSURE_V1:";
        $aidposition = strrpos($rawmessage, $aidmarker);
        if ($aidposition !== false && str_ends_with($rawmessage, ']]')) {
            $encoded = substr($rawmessage, $aidposition + strlen($aidmarker), -2);
            if (strlen($encoded) <= 16000) {
                $json = base64_decode($encoded, true);
                $structured = $json === false ? null : json_decode($json, true);
                if (
                    is_array($structured) && isset(
                        $structured['filename'],
                        $structured['metadata'],
                        $structured['recommendation']
                    ) && is_array($structured['locationrefs'] ?? null)
                ) {
                    // AIDISCLOSURE_LOCATION_LOCALISATION_20261121
                    // Human-readable location only: keep stored area IDs and navigation references unchanged.
                    $arealabels = [
                        'overviewfiles' => get_string('uilocationoverviewfiles', 'coursechecker_aidisclosure'),
                        'summary' => get_string('uilocationsummary', 'coursechecker_aidisclosure'),
                        'package' => get_string('uilocationpackage', 'coursechecker_aidisclosure'),
                        'content' => get_string('uilocationcontent', 'coursechecker_aidisclosure'),
                        'H5P' => get_string('uilocationh5p', 'coursechecker_aidisclosure'),
                    ];
                    $rawlocation = (string)($structured['location'] ?? '');
                    foreach ($arealabels as $areacode => $arealabel) {
                        if ($rawlocation === $areacode || str_starts_with($rawlocation, $areacode . ' / ')) {
                            $structured['location'] = $arealabel . substr($rawlocation, strlen($areacode));
                            break;
                        }
                    }
                    $structured['locationlinks'] = [];
                    if (class_exists(\coursechecker_aidisclosure\location_links::class)) {
                        $structured['locationlinks'] = \coursechecker_aidisclosure\location_links::for_report(
                            $structured['locationrefs'],
                            (int)$this->checkresult->get('check_id')
                        );
                    }
                    $structured['haslocationlinks'] = !empty($structured['locationlinks']);
                    $structured['hasevidence'] = !empty($structured['evidence']);
                    $structured['haslimitations'] = !empty($structured['limitations']);
                    $structured['hasdisclosure'] =
                        trim((string)($structured['disclosure'] ?? '')) !== '';
                    $structured['hasrecommendation'] =
                        trim((string)($structured['recommendation'] ?? '')) !== '';
                    $structured['hasconfirmation'] = !empty($structured['confirmation']);
                    $data['aidisclosure'] = $structured;
                    $data['message'] = translation_manager::resolve(substr($rawmessage, 0, $aidposition));
                }
            }
        }

        // Structured presentation only for the aidisclosure EXIF notice.
        $exifmarker = "\n[[COURSECHECKER_AIDISCLOSURE_EXIF_NOTICE_V1]]";
        if (str_ends_with($rawmessage, $exifmarker)) {
            $component = 'coursechecker_aidisclosure';
            $data['aidisclosureexifnotice'] = [
                'title' => get_string('uiexifnoticetitle', $component),
                'intro' => get_string('uiexifnoticeintro', $component),
                'impactlabel' => get_string('uiexifnoticeimpactlabel', $component),
                'impact' => get_string('uiexifnoticeimpact', $component),
                'actionlabel' => get_string('uiexifnoticeactionlabel', $component),
                'action' => get_string('uiexifnoticeaction', $component),
                'note' => get_string('uiexifnoticenote', $component),
            ];
            $data['message'] = '';
        }

        $data['link_checker_additional'] = $this->get_link_checker_additional();

        switch ($this->checkresult->get('status')) {
            default:
            case "error":
                $data['text_class'] = 'text-danger';
                $data['icon'] = $output->pix_icon('req', 'error', 'core');
                break;
            case "failed":
                $data['text_class'] = 'text-danger';
                $data['icon'] = $output->pix_icon('f/error', 'failed', 'tool_brickfield');
                break;
            case "warning":
                $data['text_class'] = 'text-warning';
                $data['icon'] = $output->pix_icon('partial', 'warning', 'tool_policy');
                break;
            case "successful":
                $data['text_class'] = 'text-success';
                $data['icon'] = $output->pix_icon('f/done', 'successful', 'tool_brickfield');
                break;
        }
        return (object)$data;
    }

    /**
     * Resolve CurrentClaims locations for the user viewing the saved result.
     *
     * @param array $structured Decoded report metadata.
     * @return array Location labels and permitted Moodle URLs.
     */
    private function get_currentclaims_location_links(array $structured): array {
        if (empty($structured['locationrefs']) || !is_array($structured['locationrefs'])) {
            return [];
        }
        if (!class_exists(\coursechecker_currentclaims\location_links::class)) {
            return [];
        }
        return \coursechecker_currentclaims\location_links::for_report(
            $structured['locationrefs'],
            (int)$this->checkresult->get('check_id')
        );
    }

    /**
     * Prepare url's for the link checker to use in a Mustache template.
     *
     * @return array Prepared URLs.
     */
    private function get_link_checker_additional(): array {
        $rawmessage = $this->checkresult->get('message');

        if (empty($rawmessage) || !is_string($rawmessage)) {
            return [];
        }

        preg_match_all('/\{.*?\}(?=\s*\{|\s*$)/s', $rawmessage, $matches);

        if (empty($matches[0])) {
            return [];
        }

        $jsonobjects = $matches[0];

        $urls = [];

        foreach ($jsonobjects as $json) {
            $decoded = json_decode($json);
            if (json_last_error() === JSON_ERROR_NONE && isset($decoded->a->url)) {
                $urls[] = $decoded->a->url;
            }
        }
        return $urls;
    }
}
