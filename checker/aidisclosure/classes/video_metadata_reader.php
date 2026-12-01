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
 * Reads provenance hints from video metadata using FFprobe.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

/**
 * Video metadata reader.
 */
class video_metadata_reader {
    /** Maximum video size for the existing FFprobe fallback. */
    private const MAX_FILE_SIZE = 100 * 1024 * 1024;

    /**
     * Inspect a Moodle stored video.
     *
     * @param \stored_file $file Video file.
     * @return array Inspection result.
     */
    public function inspect_file(\stored_file $file): array {
        return (new provenance_reader())->inspect_file($file);
    }

    /**
     * Inspect a local video using the shared provenance reader.
     *
     * @param string $path Local video path.
     * @return array Inspection result.
     */
    public function inspect_path(string $path): array {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $types = [
            'mp4' => 'video/mp4',
            'mov' => 'video/quicktime',
            'm4v' => 'video/x-m4v',
            'webm' => 'video/webm',
            'ogv' => 'video/ogg',
        ];
        return (new provenance_reader())->inspect_path($path, $types[$extension] ?? 'video/mp4');
    }

    /**
     * Retained FFprobe-only reader for the offline metadata fallback.
     *
     * @param string $path Local video path.
     * @return array FFprobe result.
     */
    public function inspect_ffprobe_path(string $path): array {
        if (
            !is_file($path) ||
                filesize($path) > self::MAX_FILE_SIZE
        ) {
            return [
                'status' => 'skipped',
                'message' => 'Videodatei fehlt oder ist zu groß.',
            ];
        }

        if (
            !function_exists('proc_open') ||
                !is_executable('/usr/bin/ffprobe') ||
                !is_executable('/usr/bin/timeout')
        ) {
            return [
                'status' => 'unsupported',
                'message' => 'FFprobe kann nicht ausgeführt werden.',
            ];
        }

        // Use an argument array to avoid shell interpolation.
        $command = [
            '/usr/bin/timeout',
            '-k', '2s',
            '10s',
            '/usr/bin/ffprobe',
            '-v', 'error',
            '-protocol_whitelist', 'file',
            '-show_entries', 'format_tags:stream_tags',
            '-of', 'json',
            $path,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        try {
            $process = proc_open($command, $descriptors, $pipes);

            if (!is_resource($process)) {
                return [
                    'status' => 'error',
                    'message' => 'FFprobe konnte nicht gestartet werden.',
                ];
            }

            fclose($pipes[0]);

            $output = stream_get_contents($pipes[1], 1024 * 1024 + 1);
            fclose($pipes[1]);

            stream_get_contents($pipes[2], 64 * 1024);
            fclose($pipes[2]);

            $exitcode = proc_close($process);

            if (
                $exitcode !== 0 ||
                    $output === false ||
                    strlen($output) > 1024 * 1024
            ) {
                return [
                    'status' => 'error',
                    'message' => 'FFprobe konnte das Video nicht vollständig prüfen.',
                ];
            }

            $data = json_decode($output, true);

            if (!is_array($data)) {
                return [
                    'status' => 'error',
                    'message' => 'Ungültige FFprobe-Ausgabe.',
                ];
            }

            $taggroups = [$data['format']['tags'] ?? []];

            foreach ($data['streams'] ?? [] as $stream) {
                $taggroups[] = $stream['tags'] ?? [];
            }

            foreach ($taggroups as $tags) {
                foreach ($tags as $value) {
                    if (!is_string($value)) {
                        continue;
                    }

                    if (
                        preg_match(
                            '~created\s+with\s+AI|AI[\s-]*generated|'
                            . 'KI[\s-]*generiert|mit\s+KI\s+erstellt~iu',
                            $value
                        )
                    ) {
                        return [
                            'status' => 'declared_ai',
                            'message' => 'KI-Herkunftshinweis in '
                                . 'Videometadaten gefunden (nicht verifiziert).',
                        ];
                    }
                }
            }

            return [
                'status' => 'unknown',
                'message' => 'Keine unterstützte KI-Herkunftsangabe '
                    . 'in Videometadaten gefunden.',
            ];
        } catch (\Throwable $exception) {
            return [
                'status' => 'error',
                'message' => 'Fehler bei der Videometadatenprüfung.',
            ];
        }
    }
}
