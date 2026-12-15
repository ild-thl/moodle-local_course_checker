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
 * Coordinates external image source verification.
 *
 * @package   coursechecker_aidisclosure
 * @copyright 2026 Technische Hochschule Lübeck
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class source_verifier {
    /**
     * Check whether a source webpage contains a matching image.
     *
     * @param string $moodlebytes Moodle image content.
     * @param string $sourceurl Associated external source URL.
     * @return array Structured verification result.
     */
    public function verify(string $moodlebytes, string $sourceurl): array {
        $base = [
            'status' => 'unavailable',
            'source_url' => $sourceurl,
            'image_url' => '',
            'image_title' => '',
            'image_caption' => '',
            'comparison' => null,
            'author_verified' => false,
            'license_verified' => false,
        ];

        if ($moodlebytes === '' || strlen($moodlebytes) > 2097152) {
            $base['status'] = 'invalid_moodle_image';
            return $base;
        }

        $fetcher = new source_fetcher();
        $extractor = new source_content_extractor();
        $comparator = new source_image_comparator();

        // AIDISCLOSURE_DIRECT_IMAGE_SOURCE.
        // Direct JPEG/PNG URLs do not have an HTML source page.
        $path = (string)parse_url($sourceurl, PHP_URL_PATH);
        $isdirectimage = preg_match(
            '~\\.(?:jpe?g|png)$~i',
            $path
        ) === 1;

        if ($isdirectimage) {
            $extracted = [
                'status' => 'direct_image',
                'image_url' => $sourceurl,
                'image_title' => '',
            ];
        } else {
            // Step 1: Fetch the referenced HTML page.
            $page = $fetcher->fetch($sourceurl);

            if (($page['status'] ?? '') !== 'ok') {
                $base['status'] = 'page_unavailable';
                $base['page_status'] = $page['status'] ?? 'unknown';
                return $base;
            }

            // Step 2: Identify an image specifically referenced by the URL.
            $extracted = $extractor->extract(
                $page['html'],
                $sourceurl
            );

            // AIDISCLOSURE_MULTIPLE_IMAGE_CANDIDATES.
            // Compare bounded structural candidates rather than guessing.
            if (($extracted['status'] ?? '') === 'image_candidates') {
                $matches = [];

                foreach (
                    array_slice(
                        $extracted['image_candidates'] ?? [],
                        0,
                        4
                    ) as $candidateurl
                ) {
                    $image = $fetcher->fetch_image($candidateurl);
                    $effectiveurl = $candidateurl;

                    // Some source pages still link to HTTP image URLs
                    // although the actual image is served over HTTPS.
                    // Retry the identical URL with HTTPS only when the
                    // original HTTP response was not a supported image.
                    $parts = parse_url($candidateurl);

                    if (
                        ($image['status'] ?? '') === 'unsupported_content_type' &&
                        is_array($parts) &&
                        strtolower($parts['scheme'] ?? '') === 'http' &&
                        !empty($parts['host']) &&
                        !isset($parts['user'], $parts['pass'])
                    ) {
                        $httpsurl = 'https://' . substr(
                            $candidateurl,
                            strlen('http://')
                        );

                        $httpsimage = $fetcher->fetch_image($httpsurl);

                        if (($httpsimage['status'] ?? '') === 'ok') {
                            $image = $httpsimage;
                            $effectiveurl = $httpsurl;
                        }
                    }

                    if (($image['status'] ?? '') !== 'ok') {
                        continue;
                    }

                    $comparison = $comparator->compare(
                        $moodlebytes,
                        $image['bytes']
                    );

                    $comparisonstatus = $comparison['status'] ?? '';

                    if ($comparisonstatus === 'identical') {
                        $score = 100.0;
                    } else if ($comparisonstatus === 'compared') {
                        $score = (float)($comparison['similarity'] ?? 0);
                    } else {
                        continue;
                    }

                    if ($score < 98.0) {
                        continue;
                    }

                    $matches[] = [
                    'url' => $effectiveurl,
                    'score' => $score,
                    'comparison' => $comparison,
                    ];
                }

                usort($matches, static function ($a, $b) {
                    return $b['score'] <=> $a['score'];
                });

                // Require one strong match clearly above other matches.
                if (
                    empty($matches) ||
                    (count($matches) > 1 &&
                     $matches[0]['score'] - $matches[1]['score'] < 2.0)
                ) {
                    $base['status'] = 'image_not_identified';
                    $base['image_candidate_status'] = 'image_candidates';
                    return $base;
                }

                $best = $matches[0];
                $base['image_caption'] = $extractor->caption_for_image(
                    $page['html'],
                    $best['url']
                );
                $base['image_candidate_status'] = 'image_candidates';
                $base['image_url'] = $best['url'];
                $base['comparison'] = $best['comparison'];

                // A similarity score cannot verify author or licence.
                $base['status'] =
                    ($best['comparison']['status'] === 'identical')
                    ? 'identical_file'
                    : 'comparison_available';

                return $base;
            }

            if (
                !in_array(
                    $extracted['status'] ?? '',
                    ['image_identified', 'image_candidate'],
                    true
                )
            ) {
                $base['status'] = 'image_not_identified';
                return $base;
            }
        }

        $base['image_candidate_status'] = $extracted['status'];
        $base['image_url'] = $extracted['image_url'] ?? '';
        $base['image_title'] = $extracted['image_title'] ?? '';
        $base['image_caption'] = $extracted['image_caption'] ?? '';

        if ($base['image_url'] === '') {
            $base['status'] = 'image_not_identified';
            return $base;
        }

        // Step 3: Fetch the identified external image.
        $image = $fetcher->fetch_image($base['image_url']);

        if (($image['status'] ?? '') !== 'ok') {
            $base['status'] = 'image_unavailable';
            $base['image_status'] = $image['status'] ?? 'unknown';
            return $base;
        }

        // Step 4: Compare the two image contents.
        $comparison = $comparator->compare(
            $moodlebytes,
            $image['bytes']
        );

        $base['comparison'] = $comparison;

        if (($comparison['status'] ?? '') === 'identical') {
            $base['status'] = 'identical_file';
        } else if (($comparison['status'] ?? '') === 'compared') {
            // A numeric similarity is not proof of image identity.
            $base['status'] = 'comparison_available';
        } else {
            $base['status'] = 'comparison_unavailable';
        }

        return $base;
    }
}
