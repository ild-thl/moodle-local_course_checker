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
 * Extract evidence associated with an external image source.
 *
 * @package   coursechecker_aidisclosure
 * @copyright 2026 Technische Hochschule Lübeck
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class source_content_extractor {
    /**
     * Extract structured information from downloaded HTML.
     *
     * @param string $html Downloaded HTML.
     * @param string $sourceurl Original source URL.
     * @return array Structured source evidence.
     */
    public function extract(string $html, string $sourceurl): array {
        $result = [
            'status' => 'not_identified',
            'page_title' => '',
            'image_title' => '',
            'image_url' => '',
            'author_evidence' => [],
            'license_evidence' => [],
        ];

        if (trim($html) === '' || strlen($html) > 262144) {
            return $result;
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            if (
                !$dom->loadHTML(
                    '<?xml encoding="UTF-8"?>' . $html,
                    LIBXML_NONET
                )
            ) {
                return $result;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $title = $dom->getElementsByTagName('title')->item(0);
        if ($title !== null) {
            $result['page_title'] = trim($title->textContent);
        }

        $fragment = (string)(parse_url($sourceurl, PHP_URL_FRAGMENT) ?? '');

        // A fragment can identify a particular gallery image.
        // This is a conservative structural match, not a licence proof.
        if (preg_match('~^jp-carousel-([0-9]+)$~', $fragment, $match)) {
            $attachmentid = $match[1];
            $xpath = new \DOMXPath($dom);

            $nodes = $xpath->query(
                '//*[@data-attachment-id="' . $attachmentid . '"]'
            );

            if ($nodes !== false && $nodes->length === 1) {
                $image = $nodes->item(0);

                if (
                    $image instanceof \DOMElement &&
                    strtolower($image->tagName) === 'img'
                ) {
                    $result['status'] = 'image_identified';

                    $result['image_title'] = trim(
                        $image->getAttribute('data-image-title')
                            ?: $image->getAttribute('alt')
                    );

                    $result['image_url'] = trim(
                        $image->getAttribute('data-orig-file')
                            ?: $image->getAttribute('src')
                    );
                }
            }
        }

        // AIDISCLOSURE_LINKED_ORIGINAL_IMAGE.
        // A linked full-resolution image may be a better candidate than
        // social-preview metadata. This is not proof of image identity.
        $linkedimageelement = null;

        if ($result['status'] === 'not_identified') {
            $linkedcandidates = [];
            $sourcehost = strtolower(
                (string)parse_url($sourceurl, PHP_URL_HOST)
            );

            foreach ($dom->getElementsByTagName('a') as $anchor) {
                $images = $anchor->getElementsByTagName('img');

                // Only links directly enclosing one image qualify.
                if ($images->length !== 1) {
                    continue;
                }

                $href = trim($anchor->getAttribute('href'));
                $parts = parse_url($href);

                if (
                    !is_array($parts) ||
                    !isset($parts['scheme'], $parts['host']) ||
                    isset($parts['user']) || isset($parts['pass']) ||
                    !in_array(
                        strtolower($parts['scheme']),
                        ['http', 'https'],
                        true
                    ) ||
                    strtolower($parts['host']) !== $sourcehost ||
                    !preg_match(
                        '~\.(?:jpe?g|png)$~i',
                        (string)($parts['path'] ?? '')
                    )
                ) {
                    continue;
                }

                $linkedcandidates[$href] = $images->item(0);

                // Avoid processing unlimited candidates.
                if (count($linkedcandidates) > 4) {
                    break;
                }
            }

            // Keep multiple structural candidates for later comparison.
            // Never select the first image just because it comes first.
            if (count($linkedcandidates) === 1) {
                $imageurl = (string)array_key_first($linkedcandidates);
                $linkedimageelement = $linkedcandidates[$imageurl];

                $result['status'] = 'image_candidate';
                $result['image_url'] = $imageurl;
                $result['image_title'] = trim(
                    $linkedimageelement->getAttribute('alt')
                );
            } else if (
                count($linkedcandidates) >= 2 &&
                       count($linkedcandidates) <= 4
            ) {
                $result['status'] = 'image_candidates';
                $result['image_candidates'] =
                    array_keys($linkedcandidates);
            } else if (count($linkedcandidates) > 4) {
                $result['status'] = 'image_ambiguous';
            }
        }

        // AIDISCLOSURE_GENERIC_IMAGE_METADATA.
        // Fall back to an unambiguous social-preview image candidate.
        // This is NOT proof that the image is the original source.
        if ($result['status'] === 'not_identified') {
            $candidates = [];

            foreach ($dom->getElementsByTagName('meta') as $meta) {
                $property = strtolower(trim(
                    $meta->getAttribute('property') ?:
                    $meta->getAttribute('name')
                ));

                if (
                    !in_array($property, [
                    'og:image',
                    'og:image:url',
                    'og:image:secure_url',
                    'twitter:image',
                    ], true)
                ) {
                    continue;
                }

                $candidateurl = trim($meta->getAttribute('content'));
                $parts = parse_url($candidateurl);

                if (
                    !is_array($parts) ||
                        !isset($parts['scheme'], $parts['host']) ||
                        isset($parts['user']) || isset($parts['pass']) ||
                        !in_array(
                            strtolower($parts['scheme']),
                            ['http', 'https'],
                            true
                        )
                ) {
                    continue;
                }

                $candidates[$candidateurl] = true;
            }

            // Multiple different images are ambiguous: do not guess.
            if (count($candidates) === 1) {
                $result['status'] = 'image_candidate';
                $result['image_url'] = (string)array_key_first($candidates);
                $result['image_title'] = $result['page_title'];
            }
        }

        // AIDISCLOSURE_SCOPED_IMAGE_CAPTION.
        // Extract only a caption attached to the identified image.
        // A caption is untrusted source data, not verified legal evidence.
        $result['image_caption'] = '';

        if (!empty($result['image_url'])) {
            $matchingimages = [];

            foreach ($dom->getElementsByTagName('img') as $candidate) {
                foreach (['data-orig-file', 'src'] as $attribute) {
                    if (
                        $candidate->getAttribute($attribute) ===
                            $result['image_url']
                    ) {
                        $matchingimages[] = $candidate;
                        break;
                    }
                }
            }

            // The linked original URL may differ from the displayed
            // thumbnail src. Keep their image association.
            if (
                count($matchingimages) === 0 &&
                $linkedimageelement instanceof \DOMElement
            ) {
                $matchingimages[] = $linkedimageelement;
            }

            if (count($matchingimages) === 1) {
                $imageelement = $matchingimages[0];

                for (
                    $node = $imageelement->parentNode;
                        $node instanceof \DOMElement;
                        $node = $node->parentNode
                ) {
                    if (strtolower($node->tagName) !== 'figure') {
                        continue;
                    }

                    // Do not assign a shared caption to multiple images.
                    if ($node->getElementsByTagName('img')->length !== 1) {
                        break;
                    }

                    $captions = $node->getElementsByTagName('figcaption');

                    if ($captions->length === 1) {
                        $caption = $captions->item(0);

                        $text = trim(preg_replace(
                            '~\s+~u',
                            ' ',
                            $caption->textContent
                        ) ?? '');

                        $result['image_caption'] =
                            mb_substr($text, 0, 2000);
                    }

                    break;
                }
            }
        }

        return $result;
    }

    /**
     * Extract a caption from the figure containing a specific image.
     *
     * Supports native figcaption and WordPress wp-caption-text.
     * The external text is evidence, not proof of legal ownership.
     *
     * @param string $html External page HTML.
     * @param string $imageurl URL of the image.
     * @return string Associated caption, or an empty string.
     */
    public function caption_for_image(string $html, string $imageurl): string {
        if (trim($html) === '' || strlen($html) > 262144) {
            return '';
        }

        $targethost = strtolower(
            (string)parse_url($imageurl, PHP_URL_HOST)
        );
        $targetpath = rawurldecode(
            (string)parse_url($imageurl, PHP_URL_PATH)
        );

        if ($targethost === '' || $targetpath === '') {
            return '';
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            if (
                !@$dom->loadHTML(
                    '<?xml encoding="UTF-8"?>' . $html,
                    LIBXML_NONET
                )
            ) {
                return '';
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $found = [];

        foreach ($dom->getElementsByTagName('figure') as $figure) {
            // A caption for multiple images is not unambiguous.
            if ($figure->getElementsByTagName('img')->length !== 1) {
                continue;
            }

            $matched = false;

            foreach (['a' => 'href', 'img' => 'src'] as $tag => $attribute) {
                foreach ($figure->getElementsByTagName($tag) as $element) {
                    $url = trim($element->getAttribute($attribute));
                    if ($url === '') {
                        continue;
                    }

                    $host = strtolower(
                        (string)parse_url($url, PHP_URL_HOST)
                    );
                    $path = rawurldecode(
                        (string)parse_url($url, PHP_URL_PATH)
                    );

                    if ($host === $targethost && $path === $targetpath) {
                        $matched = true;
                        break 2;
                    }
                }
            }

            if (!$matched) {
                continue;
            }

            $captionnodes = [];

            foreach ($figure->getElementsByTagName('*') as $element) {
                $tag = strtolower($element->tagName);
                $classes = ' ' . preg_replace(
                    '/\s+/u',
                    ' ',
                    trim($element->getAttribute('class'))
                ) . ' ';

                if (
                    $tag === 'figcaption' ||
                    str_contains($classes, ' wp-caption-text ')
                ) {
                    $captionnodes[] = $element;
                }
            }

            if (count($captionnodes) !== 1) {
                continue;
            }

            $text = trim(preg_replace(
                '/\s+/u',
                ' ',
                $captionnodes[0]->textContent
            ) ?? '');

            if ($text !== '') {
                $found[] = mb_substr($text, 0, 2000);
            }
        }

        return count($found) === 1 ? $found[0] : '';
    }
}
