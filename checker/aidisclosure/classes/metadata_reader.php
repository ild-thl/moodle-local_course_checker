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
 * Reads declared AI provenance metadata from stored images.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

/**
 * Image metadata reader with a legacy JPEG XMP fallback.
 */
class metadata_reader {
    /** Standard JPEG XMP identifier. */
    private const XMP_HEADER = "http://ns.adobe.com/xap/1.0/\0";

    /**
     * Inspect a Moodle stored file.
     *
     * @param \stored_file $file Moodle file.
     * @return array Inspection result.
     */
    public function inspect_file(\stored_file $file): array {
        return (new provenance_reader())->inspect_file($file);
    }

    /**
     * Inspect JPEG binary data.
     *
     * @param string $jpeg JPEG data.
     * @return array Inspection result.
     */
    public function inspect_jpeg(string $jpeg): array {
        if (substr($jpeg, 0, 2) !== "\xFF\xD8") {
            return [
                'status' => 'error',
                'message' => 'Keine gültige JPEG-Signatur.',
            ];
        }

        $length = strlen($jpeg);
        $position = 2;
        $xmp = null;

        while ($position + 4 <= $length) {
            if ($jpeg[$position] !== "\xFF") {
                break;
            }

            $marker = ord($jpeg[$position + 1]);

            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }

            $segmentlength = unpack(
                'n',
                substr($jpeg, $position + 2, 2)
            )[1];

            if (
                $segmentlength < 2 ||
                    $position + 2 + $segmentlength > $length
            ) {
                break;
            }

            $payload = substr(
                $jpeg,
                $position + 4,
                $segmentlength - 2
            );

            if (
                $marker === 0xE1 &&
                    str_starts_with($payload, self::XMP_HEADER)
            ) {
                $xmp = substr($payload, strlen(self::XMP_HEADER));
                break;
            }

            $position += 2 + $segmentlength;
        }

        if ($xmp === null) {
            return [
                'status' => 'unknown',
                'message' => 'Kein Standard-XMP-Segment gefunden.',
            ];
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new \DOMDocument();

            if (!$dom->loadXML($xmp, LIBXML_NONET)) {
                return [
                    'status' => 'error',
                    'message' => 'XMP-XML konnte nicht gelesen werden.',
                ];
            }

            $xpath = new \DOMXPath($dom);
            $xpath->registerNamespace(
                'exif',
                'http://ns.adobe.com/exif/1.0/'
            );

            $nodes = $xpath->query('//exif:UserComment');

            foreach ($nodes as $node) {
                $value = trim($node->textContent);

                if (stripos($value, 'Created with AI') !== false) {
                    return [
                        'status' => 'declared_ai',
                        'message' => 'XMP-Hinweis: Created with AI (nicht verifiziert).',
                    ];
                }
            }

            return [
                'status' => 'unknown',
                'message' => 'XMP vorhanden, aber kein unterstützter KI-Hinweis gefunden.',
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
