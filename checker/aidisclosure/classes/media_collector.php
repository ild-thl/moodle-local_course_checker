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
 * Collects media files from Moodle courses.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

use stdClass;

/**
 * Collects image and video files.
 */
class media_collector {
    /**
     * Collect media from known course file areas.
     *
     * @param stdClass $course Moodle course.
     * @return array Media information.
     */
    public function collect(stdClass $course): array {
        $fs = get_file_storage();
        $context = \context_course::instance($course->id);

        $checkimages = (bool)get_config(
            'coursechecker_aidisclosure',
            'checkimages'
        );
        $checkvideos = (bool)get_config(
            'coursechecker_aidisclosure',
            'checkvideos'
        );

        $media = [];

        foreach (['overviewfiles', 'summary'] as $area) {
            $files = $fs->get_area_files(
                $context->id,
                'course',
                $area,
                false,
                'filename',
                false
            );

            foreach ($files as $file) {
                $mimetype = $file->get_mimetype();

                $isimage = str_starts_with($mimetype, 'image/');
                $isvideo = str_starts_with($mimetype, 'video/');

                if (
                    (!$isimage || !$checkimages) &&
                    (!$isvideo || !$checkvideos)
                ) {
                    continue;
                }

                // AIDISCLOSURE_ACTIVE_SUMMARY_MEDIA_20261121
                // An unused stored_file is not necessarily present in the course.
                // Check summary references, not just the Moodle file area.
                if ($area === 'summary' && !$this->is_referenced_in_summary($file, (string)$course->summary)) {
                    continue;
                }

                $media[] = [
                    'filename' => $file->get_filename(),
                    'mimetype' => $mimetype,
                    'filearea' => $area,
                    'fileid' => $file->get_id(),
                ];
            }
        }

        return $media;
    }

    /**
     * Check whether a stored course-summary file is linked in the current HTML.
     * A file can remain in the summary file area after its HTML reference was removed.
     * We deliberately accept both embedded media and downloadable links.
     *
     * @param \stored_file $file Moodle stored file from the summary file area.
     * @param string $html Unformatted course summary HTML.
     * @return bool Whether the current summary references this file.
     */
    private function is_referenced_in_summary(\stored_file $file, string $html): bool {
        if (trim($html) === '') {
            return false;
        }

        // The editor normally stores references as @@PLUGINFILE@@/<path>.
        // Decoding permits encoded spaces, non-ASCII names and HTML-escaped URLs.
        $decoded = rawurldecode(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $relativepath = ltrim($file->get_filepath(), '/') . $file->get_filename();

        // Accept Moodle's placeholder and already-expanded pluginfile URLs.
        // Include the full relative file path to avoid matching similarly named files.
        $references = [
            '@@PLUGINFILE@@/' . $relativepath,
            '/course/summary/0/' . $relativepath,
            '/course/summary/' . $relativepath,
        ];

        foreach ($references as $reference) {
            if (str_contains($decoded, $reference)) {
                return true;
            }
        }

        return false;
    }
}
