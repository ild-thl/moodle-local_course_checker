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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace coursechecker_aidisclosure;

/**
 * Compare two image files without making network requests.
 *
 * @package   coursechecker_aidisclosure
 * @copyright 2026 Technische Hochschule Lübeck
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class source_image_comparator {
    /**
     * Maximum allowed image size in bytes.
     */
    private const MAX_BYTES = 2097152;
    /**
     * Maximum allowed number of image pixels.
     */
    private const MAX_PIXELS = 4000000;

    /**
     * Compare two JPEG images.
     *
     * @param string $moodlebytes Moodle image content.
     * @param string $externalbytes External image content.
     * @return array Comparison result.
     */
    public function compare(
        string $moodlebytes,
        string $externalbytes
    ): array {
        if (!extension_loaded('gd')) {
            return ['status' => 'unavailable'];
        }

        foreach ([$moodlebytes, $externalbytes] as $bytes) {
            if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
                return ['status' => 'unavailable'];
            }

            $info = @getimagesizefromstring($bytes);

            if (
                $info === false ||
                    !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) ||
                    $info[0] * $info[1] > self::MAX_PIXELS
            ) {
                return ['status' => 'unavailable'];
            }
        }

        if (
            hash_equals(
                hash('sha256', $moodlebytes),
                hash('sha256', $externalbytes)
            )
        ) {
            return [
                'status' => 'identical',
                'similarity' => 100.0,
                'mae' => 0.0,
            ];
        }

        $a = @imagecreatefromstring($moodlebytes);
        $b = @imagecreatefromstring($externalbytes);

        if (!$a || !$b) {
            return ['status' => 'unavailable'];
        }

        $width = imagesx($a);
        $height = imagesy($a);

        if (
            $width !== imagesx($b) ||
                $height !== imagesy($b)
        ) {
            return ['status' => 'different_dimensions'];
        }

        $difference = 0;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $ca = imagecolorat($a, $x, $y);
                $cb = imagecolorat($b, $x, $y);

                foreach ([16, 8, 0] as $shift) {
                    $difference += abs(
                        (($ca >> $shift) & 255) -
                        (($cb >> $shift) & 255)
                    );
                }
            }
        }

        $mae = $difference / ($width * $height * 3);
        $similarity = max(0, (1 - $mae / 255) * 100);

        return [
            'status' => 'compared',
            'similarity' => round($similarity, 4),
            'mae' => round($mae, 4),
            'width' => $width,
            'height' => $height,
        ];
    }
}
