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
 * Collect external video references from supported H5P activities.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

/**
 * Collect external video references from supported H5P activities.
 *
 * Does not download or inspect remote media.
 */
class external_h5p_video_collector {
    /**
     * Collect external video sources from H5P activities.
     *
     * @param \stdClass $course Moodle course.
     * @return array External video references grouped by activity.
     */
    public function collect(\stdClass $course): array {
        global $DB;

        $results = [];
        $modinfo = get_fast_modinfo($course);
        $deletingcms = $DB->get_records(
            'course_modules',
            [
                'course' => $course->id,
                'deletioninprogress' => 1,
            ],
            '',
            'id'
        );

        foreach ($modinfo->get_cms() as $cm) {
            if (isset($deletingcms[$cm->id])) {
                continue;
            }
            if (!in_array($cm->modname, ['hvp', 'h5pactivity'], true)) {
                continue;
            }

            $json = null;

            if ($cm->modname === 'hvp') {
                $record = $DB->get_record(
                    'hvp',
                    ['id' => $cm->instance],
                    'id,json_content'
                );

                if ($record) {
                    $json = $record->json_content;
                }
            } else {
                $json = $this->read_package_json($cm->id);
            }

            if (!is_string($json) || $json === '') {
                continue;
            }

            $data = json_decode($json, true);

            if (!is_array($data)) {
                continue;
            }

            // These are actual video sources, not copyright references.
            $sources = $data['interactiveVideo']['video']['files'] ?? [];

            if (!is_array($sources)) {
                continue;
            }

            $urls = [];

            foreach (array_slice($sources, 0, 20) as $source) {
                if (!is_array($source)) {
                    continue;
                }

                $url = $source['path'] ?? '';

                if (!is_string($url) || strlen($url) > 2048) {
                    continue;
                }

                if (!filter_var($url, FILTER_VALIDATE_URL)) {
                    continue;
                }

                $scheme = strtolower(
                    parse_url($url, PHP_URL_SCHEME) ?? ''
                );

                if (!in_array($scheme, ['http', 'https'], true)) {
                    continue;
                }

                $path = parse_url($url, PHP_URL_PATH) ?? '';
                $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

                if (
                    !in_array(
                        $extension,
                        ['mp4', 'webm', 'mov', 'm4v', 'ogv'],
                        true
                    )
                ) {
                    continue;
                }

                $urls[] = $url;
            }

            $urls = array_values(array_unique($urls));

            if (!$urls) {
                continue;
            }

            $results[] = [
                'cmid' => $cm->id,
                'name' => $cm->name,
                'modname' => $cm->modname,
                'urls' => $urls,
                'status' => 'external_unchecked',
            ];
        }

        return $results;
    }

    /**
     * Read H5P content.json from a Moodle package.
     *
     * @param int $cmid Course module ID.
     * @return string|null JSON content, if available.
     */
    private function read_package_json(int $cmid): ?string {
        $context = \context_module::instance($cmid);
        $storage = get_file_storage();

        $files = $storage->get_area_files(
            $context->id,
            'mod_h5pactivity',
            'package',
            false,
            'id',
            false
        );

        foreach ($files as $file) {
            // Limit processing of large H5P packages.
            if ($file->get_filesize() > 20 * 1024 * 1024) {
                continue;
            }

            $temp = tempnam(sys_get_temp_dir(), 'aid_h5p_');

            if ($temp === false) {
                continue;
            }

            try {
                if (!$file->copy_content_to($temp)) {
                    continue;
                }

                $zip = new \ZipArchive();

                if ($zip->open($temp) !== true) {
                    continue;
                }

                try {
                    $stat = $zip->statName('content/content.json');

                    if (
                        !$stat ||
                            $stat['size'] > 2 * 1024 * 1024
                    ) {
                        continue;
                    }

                    $json = $zip->getFromName(
                        'content/content.json'
                    );

                    if (is_string($json)) {
                        return $json;
                    }
                } finally {
                    $zip->close();
                }
            } finally {
                @unlink($temp);
            }
        }

        return null;
    }
}
