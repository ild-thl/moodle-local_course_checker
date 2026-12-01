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
 * Collects media entries from H5P packages.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

use stdClass;

/**
 * H5P media collector.
 */
class h5p_media_collector {
    /**
     * Collect media entries from H5P activity packages.
     *
     * @param stdClass $course Moodle course.
     * @return array Media entries.
     */
    public function collect(stdClass $course): array {
        global $DB;

        if (!class_exists(\ZipArchive::class)) {
            return [];
        }

        $checkimages = (bool)get_config(
            'coursechecker_aidisclosure',
            'checkimages'
        );
        $checkvideos = (bool)get_config(
            'coursechecker_aidisclosure',
            'checkvideos'
        );

        $sql = "SELECT f.id, f.filename, cm.id AS cmid
                  FROM {files} f
                  JOIN {context} ctx ON ctx.id = f.contextid
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid
                 WHERE cm.course = :courseid
                   AND cm.deletioninprogress = :deletioninprogress
                   AND ctx.contextlevel = :contextlevel
                   AND f.component = :component
                   AND f.filearea = :filearea
                   AND f.filename <> :directory";

        $packages = $DB->get_records_sql($sql, [
            'courseid' => $course->id,
            'deletioninprogress' => 0,
            'contextlevel' => CONTEXT_MODULE,
            'component' => 'mod_h5pactivity',
            'filearea' => 'package',
            'directory' => '.',
        ]);

        $types = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            'm4v' => 'video/x-m4v',
            'ogv' => 'video/ogg',
        ];

        $storage = get_file_storage();
        $media = [];

        foreach ($packages as $package) {
            $file = $storage->get_file_by_id($package->id);

            if (!$file) {
                continue;
            }

            $temp = tempnam(sys_get_temp_dir(), 'h5p_');

            if ($temp === false) {
                continue;
            }

            try {
                $file->copy_content_to($temp);

                $zip = new \ZipArchive();

                if ($zip->open($temp) !== true) {
                    continue;
                }

                try {
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entry = $zip->getNameIndex($i);

                        if (!str_starts_with($entry, 'content/')) {
                            continue;
                        }

                        $extension = strtolower(
                            pathinfo($entry, PATHINFO_EXTENSION)
                        );

                        if (!isset($types[$extension])) {
                            continue;
                        }

                        $mimetype = $types[$extension];
                        $isimage = str_starts_with($mimetype, 'image/');
                        $isvideo = str_starts_with($mimetype, 'video/');

                        if (
                            ($isimage && !$checkimages) ||
                                ($isvideo && !$checkvideos)
                        ) {
                            continue;
                        }

                        $media[] = [
                            'filename' => basename($entry),
                            'mimetype' => $mimetype,
                            'filearea' => 'H5P',
                            'fileid' => $file->get_id(),
                            'entryname' => $entry,
                            'package' => $package->filename,
                            'cmid' => (int)$package->cmid,
                        ];
                    }
                } finally {
                    $zip->close();
                }
            } finally {
                unlink($temp);
            }
        }

        // Collect individual media files from mod_hvp activities.
        // Unlike mod_h5pactivity, mod_hvp stores media directly.
        $hvpsql = "SELECT f.id, f.filename, f.mimetype,
                          f.filepath, cm.id AS cmid
                     FROM {files} f
                     JOIN {context} ctx ON ctx.id = f.contextid
                     JOIN {course_modules} cm ON cm.id = ctx.instanceid
                     JOIN {modules} m ON m.id = cm.module
                    WHERE cm.course = :courseid
                      AND cm.deletioninprogress = :deletioninprogress
                      AND ctx.contextlevel = :contextlevel
                      AND m.name = :modname
                      AND f.component = :component
                      AND f.filearea = :filearea
                      AND f.filename <> :directory";

        $hvpfiles = $DB->get_records_sql($hvpsql, [
            'courseid' => $course->id,
            'deletioninprogress' => 0,
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'hvp',
            'component' => 'mod_hvp',
            'filearea' => 'content',
            'directory' => '.',
        ]);

        foreach ($hvpfiles as $hvpfile) {
            $mimetype = (string)$hvpfile->mimetype;

            $isimage = str_starts_with($mimetype, 'image/');
            $isvideo = str_starts_with($mimetype, 'video/');

            // Ignore files that are not supported media.
            if (!$isimage && !$isvideo) {
                continue;
            }

            // Respect the existing plugin settings.
            if (
                ($isimage && !$checkimages) ||
                    ($isvideo && !$checkvideos)
            ) {
                continue;
            }

            $media[] = [
                'filename' => $hvpfile->filename,
                'mimetype' => $mimetype,
                'filearea' => 'HVP / Aktivität '
                    . (int)$hvpfile->cmid
                    . ' / ' . ltrim($hvpfile->filepath, '/'),
                'fileid' => (int)$hvpfile->id,
            ];
        }

        return $media;
    }
}
