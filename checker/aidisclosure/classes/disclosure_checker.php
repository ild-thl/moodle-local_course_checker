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
 * Checks AI disclosure hints associated with media.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

/**
 * AI disclosure checker for media-related text.
 */
class disclosure_checker {
    /**
     * Whether the AI disclosure assessment was inconclusive.
     *
     * @var bool
     */
    private bool $aiassessmentindeterminate = false;
        /**
         * Inspect an H5P activity intro for an explicit video AI disclosure.
         *
         * Does not confirm that the disclosure is actually visible to learners.
         *
         * @param string $intro Activity introduction HTML.
         * @param bool $showdescription Whether the intro is shown on the course page.
         * @return string Disclosure status.
         */
    public function inspect_external_video_intro(
        string $intro,
        bool $showdescription
    ): string {
        if (!$showdescription || strlen($intro) > 10000) {
            return 'needs_review';
        }

        $text = trim(html_entity_decode(
            strip_tags($intro),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        ));

        if ($text === '') {
            return 'needs_review';
        }

        // Check each sentence separately to avoid mixing image and video labels.
        $sentences = preg_split('~(?<=[.!?])\s+~u', $text);

        if ($sentences === false) {
            return 'needs_review';
        }

        foreach ($sentences as $sentence) {
            // The statement must explicitly refer to a video.
            if (
                !preg_match(
                    '~\b(?:videos?|filme?|clips?|videodatei)\b~iu',
                    $sentence
                )
            ) {
                continue;
            }

            // Do not assign an image disclosure to the video.
            if (
                preg_match(
                    '~\b(?:bild|bilder|foto|fotos|grafik|image|picture)\b~iu',
                    $sentence
                )
            ) {
                continue;
            }

            // Uses the configured GWDG/MyLab LLM.
            if ($this->has_ai_disclosure($sentence)) {
                return 'hint_in_activity_intro';
            }
        }

        return 'needs_review';
    }
    /**
     * A displayed H5P activity intro can label an image, but only if the
     * reference is unambiguous. It is not a visual rendering check.
     *
     * @param string $json H5P content.json.
     * @param string $entryname The image path inside the archive.
     * @param string $intro Visible activity intro (showdescription=1).
     * @return string Status.
     */
    public function inspect_h5p_activity_intro(string $json, string $entryname, string $intro): string {
        if (strlen($json) > 2 * 1024 * 1024 || strlen($intro) > 10000) {
            return 'needs_review';
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return 'needs_review';
        }

        $normalize = static function (string $path): string {
            $path = ltrim(rawurldecode($path), '/');
            return str_starts_with($path, 'content/') ? substr($path, 8) : $path;
        };
        $target = $normalize($entryname);
        $images = [];
        $walk = static function ($node) use (&$walk, &$images, $normalize): void {
            if (!is_array($node)) {
                return;
            }
            if (isset($node['path']) && is_string($node['path'])) {
                $path = $normalize($node['path']);
                if (preg_match('~\.(?:jpe?g|png|webp|gif)$~iu', $path)) {
                    $images[$path] = true;
                }
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($data);
        if (!isset($images[$target])) {
            return 'needs_review';
        }

        // A positive statement about a video must not be used to label an image.
        // Likewise, a statement about the COURSE cover is not about an H5P image.
        $text = trim(preg_replace(
            '~\s+~u',
            ' ',
            html_entity_decode(strip_tags($intro), ENT_QUOTES | ENT_HTML5, 'UTF-8')
        ) ?? '');
        $sentences = preg_split('~(?<=[.!?])\s+~u', $text);
        if ($sentences === false) {
            return 'needs_review';
        }
        $filename = basename($target);
        $mentionsfilename = static function (string $sentence, string $name): bool {
            return $name !== '' && preg_match(
                '~(?<![\\p{L}\\p{N}._-])' . preg_quote($name, '~') . '(?![\\p{L}\\p{N}._-])~iu',
                $sentence
            ) === 1;
        };
        foreach ($sentences as $sentence) {
            if (preg_match('~\b(?:Kurs[\s-]*bild|Kurs[\s-]*cover|course[\s-]*(?:image|cover|picture))\b~iu', $sentence)) {
                continue;
            }
            if (preg_match('~\b(?:videos?|filme?|clips?|videodatei)\b~iu', $sentence)) {
                continue;
            }
            $explicitfile = $mentionsfilename($sentence, $filename);
            $mentionsimage = preg_match(
                '~\b(?:Hintergrundbild|Bild|Bilder|Foto|Fotos|Grafik|image|picture|background\s+image)\b~iu',
                $sentence
            ) === 1;
            if (!$explicitfile && !$mentionsimage) {
                continue;
            }

            // More than one image: the SAME sentence must unambiguously name the
            // target file and must not also name a different image file.
            if (count($images) > 1) {
                if (!$explicitfile) {
                    continue;
                }
                $ambiguous = false;
                foreach (array_keys($images) as $otherpath) {
                    if ($otherpath !== $target && $mentionsfilename($sentence, basename($otherpath))) {
                        $ambiguous = true;
                        break;
                    }
                }
                if ($ambiguous) {
                    continue;
                }
            }
            if ($this->has_ai_disclosure($sentence)) {
                return 'hint_in_activity_intro';
            }
        }
        return 'needs_review';
    }

    /**
     * Inspect a single image reference anywhere in H5P content.json.
     *
     * Use only the image file node and its direct containing object. A hint
     * elsewhere in an interactive video must never label unrelated images.
     *
     * @param string $json H5P content.json data.
     * @param string $entryname File path within the .h5p package.
     * @return array Status and message.
     */
    public function inspect_h5p_media_image(string $json, string $entryname): array {
        // AIDISCLOSURE_13B_H5P_MEDIA_20261122.
        if (strlen($json) > 2 * 1024 * 1024) {
            return ['status' => 'skipped'];
        }

        $data = json_decode($json, true);
        if (!is_array($data)) {
            return ['status' => 'error'];
        }

        $normalize = static function (string $path): string {
            $path = ltrim(rawurldecode($path), '/');
            if (str_starts_with($path, 'content/')) {
                $path = substr($path, strlen('content/'));
            }
            return $path;
        };
        $target = $normalize($entryname);

        // Retain the existing, dedicated check for the H5P background image.
        $background = $data['question']['settings']['background'] ?? null;
        if (
            is_array($background) &&
            isset($background['path']) &&
            is_string($background['path']) &&
            $normalize($background['path']) === $target
        ) {
            return $this->inspect_h5p_background($json, $entryname);
        }

        $matches = [];
        $walk = function ($node, ?array $parent = null) use (&$walk, &$matches, $normalize, $target): void {
            if (!is_array($node)) {
                return;
            }
            $path = $node['path'] ?? null;
            if (is_string($path) && $normalize($path) === $target) {
                $scopes = [$node];
                if ($parent !== null && $this->unambiguous_parent_for_media($parent, $normalize)) {
                    $scopes[] = $parent;
                }
                $status = 'needs_review';

                // Candidate text may refer to the file, but H5P rendering varies.
                foreach ($scopes as $scope) {
                    foreach (['caption', 'description'] as $field) {
                        $value = $scope[$field] ?? null;
                        if (is_string($value) && $this->has_ai_disclosure($value)) {
                            $status = 'hint_found';
                            break 2;
                        }
                    }
                }

                if ($status !== 'hint_found') {
                    foreach ($scopes as $scope) {
                        foreach (['alt', 'title'] as $field) {
                            $value = $scope[$field] ?? null;
                            if (is_string($value) && $this->has_ai_disclosure($value)) {
                                $status = 'hint_in_attribute';
                                break 2;
                            }
                        }
                        $copyright = $scope['copyright'] ?? null;
                        $comments = is_array($copyright) ? ($copyright['comments'] ?? null) : null;
                        if (is_string($comments) && $this->has_ai_disclosure($comments)) {
                            $status = 'hint_in_attribute';
                            break;
                        }
                    }
                }
                $matches[] = $status;
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child, $node);
                }
            }
        };
        $walk($data);

        if (!$matches) {
            return ['status' => 'not_linked'];
        }
        // One unlabelled reuse of a file must not be hidden by a labelled one.
        if (in_array('needs_review', $matches, true)) {
            return ['status' => 'needs_review'];
        }
        if (in_array('hint_in_attribute', $matches, true)) {
            return ['status' => 'hint_in_attribute'];
        }
        return ['status' => 'hint_found'];
    }

    /**
     * Inspect the fields associated with an H5P background image.
     *
     * @param string $json H5P content.json data.
     * @param string $entryname Media path inside the H5P package.
     * @return array Inspection result.
     */
    public function inspect_h5p_background(
        string $json,
        string $entryname
    ): array {
        $data = json_decode($json, true);

        if (!is_array($data)) {
            return [
                'status' => 'error',
                'message' => 'H5P-JSON konnte nicht gelesen werden.',
            ];
        }

        $background = $data['question']['settings']['background'] ?? null;

        $expectedpath = preg_replace(
            '~^content/~',
            '',
            ltrim($entryname, '/')
        );

        if (
            !is_array($background) ||
                ltrim((string)($background['path'] ?? ''), '/') !==
                $expectedpath
        ) {
            return [
                'status' => 'not_linked',
                'message' => 'Bild ist nicht als H5P-Hintergrund zugeordnet.',
            ];
        }

        // Display-related fields: visibility still depends on the H5P content type.
        foreach (['caption', 'description'] as $field) {
            $value = $background[$field] ?? null;
            if (is_string($value) && $this->has_ai_disclosure($value)) {
                return [
                    'status' => 'hint_found',
                    'message' => 'KI-Hinweis in Bildbeschriftung/-beschreibung '
                        . 'gefunden. Sichtbarkeit in H5P prüfen.',
                ];
            }
        }

        // Alt/title/copyright comments are not reliable visible labels.
        foreach (['alt', 'title'] as $field) {
            $value = $background[$field] ?? null;
            if (is_string($value) && $this->has_ai_disclosure($value)) {
                return [
                    'status' => 'hint_in_attribute',
                    'message' => 'KI-Hinweis in Bildattribut gefunden. '
                        . 'Sichtbarkeit nicht bestätigt.',
                ];
            }
        }
        $copyright = $background['copyright'] ?? null;
        $comments = is_array($copyright) ? ($copyright['comments'] ?? null) : null;
        if (is_string($comments) && $this->has_ai_disclosure($comments)) {
            return [
                'status' => 'hint_in_attribute',
                'message' => 'KI-Hinweis in Copyright-Kommentar gefunden. '
                    . 'Sichtbarkeit nicht bestätigt.',
            ];
        }

        return [
            'status' => 'needs_review',
            'message' => 'Kein KI-Hinweis in den unterstützten '
                . 'Bildfeldern gefunden. Manuelle Prüfung erforderlich.',
        ];
    }

    /**
     * Inspect disclosure hints associated with one HTML image.
     *
     * @param string $html Moodle HTML content.
     * @param string $expectedsource Expected image source.
     * @return array Disclosure result.
     */
    public function inspect_html_image(
        string $html,
        string $expectedsource
    ): array {
        $this->aiassessmentindeterminate = false;
        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new \DOMDocument();

            if (
                !$dom->loadHTML(
                    '<?xml encoding="UTF-8"?>' . $html,
                    LIBXML_NONET
                )
            ) {
                return [
                    'status' => 'error',
                    'message' => 'HTML konnte nicht gelesen werden.',
                ];
            }

            foreach ($dom->getElementsByTagName('img') as $image) {
                $source = rawurldecode(
                    $image->getAttribute('src')
                );

                if ($source !== rawurldecode($expectedsource)) {
                    continue;
                }

                // Skip statically hidden images.
                if ($this->is_statically_hidden($image)) {
                    continue;
                }

                // Look for a caption belonging to this image.
                $parent = $image->parentNode;

                while ($parent instanceof \DOMNode) {
                    if (
                        $parent instanceof \DOMElement &&
                            strtolower($parent->tagName) === 'figure'
                    ) {
                        $captions = $parent->getElementsByTagName(
                            'figcaption'
                        );

                        foreach ($captions as $caption) {
                            if (
                                $parent->getElementsByTagName('img')->length === 1 &&
                                    $parent->getElementsByTagName('video')->length === 0 &&
                                    $this->has_media_disclosure(
                                        $this->get_statically_visible_text($caption),
                                        'img'
                                    ) &&
                                    !$this->is_course_cover_reference(
                                        $this->get_statically_visible_text($caption)
                                    )
                            ) {
                                return [
                                    'status' => 'hint_found',
                                    'message' => 'KI-Hinweis in '
                                        . 'zugehöriger Bildunterschrift gefunden.',
                                ];
                            }
                        }

                        break;
                    }

                    $parent = $parent->parentNode;
                }

                // A visible, immediately adjacent paragraph may label the image.
                if ($this->has_adjacent_visible_hint($image)) {
                    return [
                        'status' => 'hint_found',
                        'message' => 'KI-Hinweis im direkt zugeordneten Text '
                            . 'gefunden. Sichtbarkeit im Kurs prüfen.',
                    ];
                }

                // Alt and title do not prove visible disclosure.
                foreach (['alt', 'title'] as $attribute) {
                    $value = $image->getAttribute($attribute);

                    if (
                        $this->has_ai_disclosure($value) &&
                        !$this->is_course_cover_reference($value)
                    ) {
                        return [
                            'status' => 'hint_in_attribute',
                            'message' => 'KI-Hinweis im Attribut '
                                . $attribute
                                . ' gefunden. Sichtbarkeit nicht bestätigt.',
                        ];
                    }
                }

                return [
                    'status' => $this->aiassessmentindeterminate
                        ? 'indeterminate' : 'needs_review',
                    'message' => $this->aiassessmentindeterminate
                        ? 'Die KI-Prüfung war nicht abschliessend moeglich.'
                        : 'Kein KI-Hinweis in den unterstützten '
                            . 'Bildinformationen gefunden. '
                            . 'Manuelle Prüfung empfohlen.',
                ];
            }

            return [
                'status' => 'not_linked',
                'message' => 'Bildreferenz im HTML nicht gefunden.',
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }


    /**
     * Inspect disclosure hints associated with an HTML video.
     *
     * @param string $html Moodle HTML content.
     * @param string $expectedsource Expected video source.
     * @return array Disclosure result.
     */
    public function inspect_html_video(
        string $html,
        string $expectedsource
    ): array {
        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new \DOMDocument();

            if (
                !$dom->loadHTML(
                    '<?xml encoding="UTF-8"?>' . $html,
                    LIBXML_NONET
                )
            ) {
                return [
                    'status' => 'error',
                    'message' => 'HTML konnte nicht gelesen werden.',
                ];
            }

            foreach ($dom->getElementsByTagName('video') as $video) {
                $sources = [$video->getAttribute('src')];

                foreach ($video->getElementsByTagName('source') as $source) {
                    $sources[] = $source->getAttribute('src');
                }

                $matched = false;

                foreach ($sources as $source) {
                    if (
                        rawurldecode($source) ===
                            rawurldecode($expectedsource)
                    ) {
                        $matched = true;
                        break;
                    }
                }

                if (!$matched) {
                    continue;
                }

                // Check an associated figure caption.
                $parent = $video->parentNode;

                while ($parent instanceof \DOMNode) {
                    if (
                        $parent instanceof \DOMElement &&
                            strtolower($parent->tagName) === 'figure'
                    ) {
                        // Avoid associating one caption with multiple videos.
                        if (
                            $parent->getElementsByTagName('video')->length === 1 &&
                                $parent->getElementsByTagName('img')->length === 0
                        ) {
                            foreach ($parent->getElementsByTagName('figcaption') as $caption) {
                                if (
                                    $this->has_media_disclosure($caption->textContent, 'video') &&
                                    !$this->is_course_cover_reference($caption->textContent)
                                ) {
                                    return [
                                        'status' => 'hint_found',
                                        'message' => 'KI-Hinweis in '
                                            . 'zugehöriger Videobeschriftung gefunden.',
                                    ];
                                }
                            }
                        }

                        break;
                    }

                    $parent = $parent->parentNode;
                }

                // A visible, immediately adjacent paragraph may label the video.
                if ($this->has_adjacent_visible_hint($video)) {
                    return [
                        'status' => 'hint_found',
                        'message' => 'KI-Hinweis im direkt zugeordneten Text '
                            . 'gefunden. Sichtbarkeit im Kurs prüfen.',
                    ];
                }

                // Check attributes, without treating them as visible labels.
                foreach (['title', 'aria-label'] as $attribute) {
                    if (
                        $this->has_ai_disclosure($video->getAttribute($attribute))
                    ) {
                        return [
                            'status' => 'hint_in_attribute',
                            'message' => 'KI-Hinweis im Videoattribut '
                                . $attribute
                                . ' gefunden. Sichtbarkeit nicht bestätigt.',
                        ];
                    }
                }

                return [
                    'status' => 'needs_review',
                    'message' => 'Keine unterstützte KI-Kennzeichnung '
                        . 'beim Video gefunden. Manuelle Prüfung empfohlen.',
                ];
            }

            return [
                'status' => 'not_linked',
                'message' => 'Videoreferenz im HTML nicht gefunden.',
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }


    /**
     * Inspect image disclosure in HVP JSON content.
     *
     * Only checks fields directly associated with the image reference.
     *
     * @param string $json HVP JSON content.
     * @param string $expectedpath Relative image path.
     * @return array Inspection result.
     */
    public function inspect_hvp_image_json(
        string $json,
        string $expectedpath
    ): array {
        if (strlen($json) > 2 * 1024 * 1024) {
            return ['status' => 'skipped'];
        }

        $data = json_decode($json, true);

        if (!is_array($data)) {
            return ['status' => 'error'];
        }

        $target = ltrim($expectedpath, '/');

        $results = [];

        $walk = function (
            $node,
            ?array $parent = null
        ) use (
            &$walk,
            &$results,
            $target
        ): void {
            if (!is_array($node)) {
                return;
            }

            $path = $node['path'] ?? null;

            if (
                is_string($path) &&
                    ltrim(rawurldecode($path), '/') === $target
            ) {
                $status = 'needs_review';

                // Inspect only the file node and its immediate parent.
                $scopes = [$node];
                $normalize = static fn(string $path): string => ltrim(rawurldecode($path), '/');
                if ($parent !== null && $this->unambiguous_parent_for_media($parent, $normalize)) {
                    $scopes[] = $parent;
                }

                foreach ($scopes as $scope) {
                    foreach (['caption', 'description'] as $field) {
                        $value = $scope[$field] ?? null;

                        if (
                            is_string($value) &&
                                $this->has_ai_disclosure($value)
                        ) {
                            $status = 'hint_found';
                        }
                    }
                }

                if ($status !== 'hint_found') {
                    foreach ($scopes as $scope) {
                        foreach (['alt', 'title'] as $field) {
                            $value = $scope[$field] ?? null;

                            if (
                                is_string($value) &&
                                    $this->has_ai_disclosure($value)
                            ) {
                                $status = 'hint_in_attribute';
                            }
                        }

                        $comments = $scope['copyright']['comments'] ?? null;

                        if (
                            is_string($comments) &&
                                $this->has_ai_disclosure($comments)
                        ) {
                            $status = 'hint_in_attribute';
                        }
                    }
                }

                $results[] = $status;
            }

            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child, $node);
                }
            }
        };

        $walk($data);

        if (!$results) {
            return ['status' => 'not_linked'];
        }

        // Multiple references must not hide an unmarked occurrence.
        if (in_array('needs_review', $results, true)) {
            return ['status' => 'needs_review'];
        }

        if (in_array('hint_in_attribute', $results, true)) {
            return ['status' => 'hint_in_attribute'];
        }

        return ['status' => 'hint_found'];
    }

    /**
     * Use parent-level captions only when the parent contains a single media reference.
     * A shared caption next to multiple images/videos is not uniquely attributable.
     *
     * @param array $parent H5P/HVP containing object.
     * @param callable $normalize File-path normalizer.
     * @return bool Whether parent-level text may refer to only one medium.
     */
    private function unambiguous_parent_for_media(array $parent, callable $normalize): bool {
        $mediacount = 0;
        $walk = static function ($node) use (&$walk, &$mediacount, $normalize): void {
            if (!is_array($node)) {
                return;
            }
            if (
                isset($node['path']) && is_string($node['path']) && preg_match(
                    '~\.(?:jpe?g|png|webp|gif|svg|mp4|m4v|mov|webm|ogv)$~iu',
                    $normalize($node['path'])
                )
            ) {
                $mediacount++;
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($parent);
        return $mediacount === 1;
    }

    /**
     * Check explicit statements about the Moodle course cover image. A generic
     * use-of-AI statement elsewhere in the course is not a cover disclosure.
     * Actual on-screen visibility still needs a human check.
     *
     * @param string $html Moodle course summary.
     * @return string Disclosure status.
     */
    public function inspect_course_cover_intro(string $html): string {
        $olderrors = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            if (!$dom->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET)) {
                return 'needs_review';
            }
            foreach (['p', 'li', 'figcaption', 'h2', 'h3', 'h4'] as $tag) {
                foreach ($dom->getElementsByTagName($tag) as $element) {
                    $text = trim(preg_replace('~\s+~u', ' ', $element->textContent) ?? '');
                    $sentences = preg_split('~(?<=[.!?])\s+~u', $text);
                    if ($sentences === false) {
                        continue;
                    }
                    foreach ($sentences as $sentence) {
                        if ($this->is_course_cover_reference($sentence) && $this->has_ai_disclosure($sentence)) {
                            return 'hint_found';
                        }
                    }
                }
            }
            return 'needs_review';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($olderrors);
        }
    }

    /**
     * Ignore text explicitly describing the course cover when checking other media.
     *
     * @param string $text Caption or neighbouring text.
     * @return bool True if the text explicitly refers to the course cover image.
     */
    private function is_course_cover_reference(string $text): bool {
        // AIDISCLOSURE_13B_COVER_ASSOCIATION_20261122.
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return preg_match(
            '~\b(?:Kurs[\s-]*bild|Kurs[\s-]*cover|course[\s-]*(?:image|cover|picture))\b~iu',
            $text
        ) === 1;
    }

    /**
     * Match explicit AI-use declarations without treating a bare "AI" as proof.
     *
     * @param string $text Label or description.
     * @return bool Whether a declaration was found.
     */
    private function has_ai_disclosure(string $text): bool {
        $state = $this->ai_disclosure_state($text);
        if ($state === null) {
            $this->aiassessmentindeterminate = true;
        }
        return $state === true;
    }

    /**
     * Preserve all three LLM responses: true, false, or null (unavailable/unclear).
     * Null is never treated as positive evidence of a media disclosure.
     *
     * @param string $text Text associated with one medium.
     * @return bool|null Positive, negative, or indeterminate result.
     */
    private function ai_disclosure_state(string $text): ?bool {
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($text === '') {
            return false;
        }
        if (get_config('coursechecker_aidisclosure', 'llmenabled')) {
            static $llmcache = [];
            $cachekey = hash('sha256', $text);
            if (!array_key_exists($cachekey, $llmcache)) {
                $llmchecker = new llm_disclosure_checker();
                $llmcache[$cachekey] = $llmchecker->check($text);
            }
            return $llmcache[$cachekey];
        }

        // Rule-based fallback: evaluate each clause separately, so a negated AI
        // creation does not mask an explicitly disclosed AI edit elsewhere.
        $pattern = '~(?:'
            . '\bKI[\s-]*(?:generiert|erstellt|erzeugt|bearbeitet|unterstützt)(?:e|er|es|en|em)?\b'
            . '|\b(?:mit|durch|mithilfe(?:\s+von)?)\s+'
            . '(?:der\s+)?(?:KI|künstlich(?:er|e|en|em)\s+Intelligenz)\s+'
            . '(?:generiert|erstellt|erzeugt|bearbeitet)\b'
            . '|\b(?:generiert|erstellt|erzeugt|bearbeitet)\s+'
            . '(?:mit|durch)\s+(?:KI|künstlich(?:er|e|en|em)\s+Intelligenz)\b'
            . '|\b(?:AI|artificial\s+intelligence)[\s-]*'
            . '(?:generated|created|assisted|edited)\b'
            . '|\b(?:generated|created|edited)\s+(?:with|using|by)\s+'
            . '(?:AI|artificial\s+intelligence)\b'
            . ')~iu';
        $negated = '~\b(?:nicht|ohne|kein(?:e|en|em|er|es)?|not|no)\s+'
            . '(?:(?:mit|durch|using|with)\s+)?'
            . '(?:(?:der\s+)?KI|AI|künstlich(?:er|e|en|em)\s+Intelligenz)'
            . '(?:[\s-]*(?:generiert|erstellt|erzeugt|bearbeitet|generated|created|edited))?\b~iu';
        $clauses = preg_split('~[,;]|\b(?:aber|jedoch|sondern|but|however)\b~iu', $text);
        if ($clauses === false) {
            return null;
        }
        foreach ($clauses as $clause) {
            if (preg_match($negated, $clause)) {
                continue;
            }
            if (preg_match($pattern, $clause)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Confirm that an adjacent AI statement refers to the type of media being
     * inspected; a video disclosure cannot count for a neighbouring image.
     *
     * @param string $text Text attached to an image/video in HTML.
     * @param string $mediatype img or video.
     * @return bool Whether an appropriately scoped positive declaration exists.
     */
    private function has_media_disclosure(string $text, string $mediatype): bool {
        $text = trim(preg_replace(
            '~\s+~u',
            ' ',
            html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')
        ) ?? '');
        $sentences = preg_split('~(?<=[.!?])\s+~u', $text);
        if ($sentences === false) {
            return false;
        }
        foreach ($sentences as $sentence) {
            if ($mediatype === 'img') {
                if (
                    $this->is_course_cover_reference($sentence) || preg_match(
                        '~\b(?:videos?|filme?|clips?|videodatei)\b~iu',
                        $sentence
                    )
                ) {
                    continue;
                }
            } else if (
                $mediatype === 'video' && preg_match(
                    '~\b(?:Bild(?:er(?:n)?|es)?|Fotos?|Grafik(?:en)?|images?|pictures?|photos?' .
                    '|Kurs[\s-]*bild|Hintergrund[\s-]*bild)\b~iu',
                    $sentence
                )
            ) {
                continue;
            }
            if ($this->has_ai_disclosure($sentence)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Extract text structurally associated with one inline HTML image.
     *
     * This is only a candidate label, not proof of learner visibility.
     * Ambiguous image occurrences are not assigned attribution.
     *
     * @param string $html HTML containing the image.
     * @param string $expectedsource Expected image source.
     * @return string|null Associated text or null.
     */
    /**
     * Extract links belonging to one unambiguously associated image context.
     *
     * @param string $html HTML containing the image.
     * @param string $expectedsource Expected image source.
     * @return array Associated links and their tentative types.
     */
    public function get_associated_image_links(
        string $html,
        string $expectedsource
    ): array {
        if (trim($html) === '' || $expectedsource === '') {
            return [];
        }

        // Reuse the existing association as a prerequisite.
        $associatedtext = $this->get_associated_image_text(
            $html,
            $expectedsource
        );
        if ($associatedtext === null) {
            return [];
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
                return [];
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $matches = [];
        foreach ($dom->getElementsByTagName('img') as $image) {
            if (
                rawurldecode($image->getAttribute('src'))
                === rawurldecode($expectedsource)
            ) {
                $matches[] = $image;
            }
        }

        if (
            count($matches) !== 1 ||
            $this->is_statically_hidden($matches[0])
        ) {
            return [];
        }

        $image = $matches[0];
        $candidatecontexts = [];

        // Figure captions.
        for (
            $node = $image->parentNode;
             $node instanceof \DOMElement;
             $node = $node->parentNode
        ) {
            if (strtolower($node->tagName) === 'figure') {
                if (
                    $node->getElementsByTagName('img')->length !== 1 ||
                    $node->getElementsByTagName('video')->length !== 0
                ) {
                    return [];
                }
                $captions = $node->getElementsByTagName('figcaption');
                if ($captions->length === 1) {
                    $candidatecontexts[] = $captions->item(0);
                }
                break;
            }
        }

        // Single-image profile cards.
        for (
            $node = $image->parentNode;
             $node instanceof \DOMElement;
             $node = $node->parentNode
        ) {
            if (
                preg_match(
                    '~(?:^|\s)card(?:\s|$)~',
                    $node->getAttribute('class')
                )
            ) {
                if (
                    $node->getElementsByTagName('img')->length !== 1 ||
                    $node->getElementsByTagName('video')->length !== 0
                ) {
                    return [];
                }
                foreach ($node->getElementsByTagName('div') as $child) {
                    if (
                        preg_match(
                            '~(?:^|\s)card-body(?:\s|$)~',
                            $child->getAttribute('class')
                        )
                    ) {
                        $candidatecontexts[] = $child;
                    }
                }
                break;
            }
        }

        // Same paragraph or directly following credit paragraph.
        $container = $image;
        $parent = $image->parentNode;
        if (
            $parent instanceof \DOMElement &&
            in_array(
                strtolower($parent->tagName),
                ['p', 'div', 'figure'],
                true
            )
        ) {
            if (
                $parent->getElementsByTagName('img')->length +
                $parent->getElementsByTagName('video')->length !== 1
            ) {
                return [];
            }
            $container = $parent;
            if (strtolower($parent->tagName) === 'p') {
                $candidatecontexts[] = $parent;
            }
        }

        $next = $container->nextSibling;
        while (
            $next !== null &&
               !($next instanceof \DOMElement)
        ) {
            if (
                $next instanceof \DOMText &&
                trim($next->textContent) !== ''
            ) {
                $next = null;
                break;
            }
            $next = $next->nextSibling;
        }

        // Support one empty spacer paragraph.
        if (
            $next instanceof \DOMElement &&
            strtolower($next->tagName) === 'p' &&
            trim($this->get_statically_visible_text($next)) === '' &&
            $next->getElementsByTagName('img')->length === 0 &&
            $next->getElementsByTagName('video')->length === 0 &&
            $next->getElementsByTagName('a')->length === 0
        ) {
            $next = $next->nextSibling;
            while (
                $next !== null &&
                   !($next instanceof \DOMElement)
            ) {
                if (
                    $next instanceof \DOMText &&
                    trim($next->textContent) !== ''
                ) {
                    $next = null;
                    break;
                }
                $next = $next->nextSibling;
            }
        }

        if (
            $next instanceof \DOMElement &&
            in_array(
                strtolower($next->tagName),
                ['p', 'figcaption'],
                true
            ) &&
            $next->getElementsByTagName('img')->length === 0 &&
            $next->getElementsByTagName('video')->length === 0
        ) {
            $candidatecontexts[] = $next;
        }

        // Never select links by matching text across the full document.
        $context = null;
        $normalize = static function (string $value): string {
            return trim(preg_replace('~\s+~u', ' ', $value) ?? '');
        };

        foreach ($candidatecontexts as $candidate) {
            if (
                !($candidate instanceof \DOMElement) ||
                $this->is_statically_hidden($candidate)
            ) {
                continue;
            }

            $text = $normalize(
                $this->get_statically_visible_text($candidate)
            );

            if ($text === $normalize($associatedtext)) {
                if ($context !== null && !$context->isSameNode($candidate)) {
                    return [];
                }
                $context = $candidate;
            }
        }

        if ($context === null) {
            return [];
        }

        $result = [];
        foreach ($context->getElementsByTagName('a') as $anchor) {
            if ($this->is_statically_hidden($anchor)) {
                continue;
            }

            $url = trim($anchor->getAttribute('href'));
            $text = $normalize(
                $this->get_statically_visible_text($anchor)
            );

            if ($url === '' || $text === '') {
                continue;
            }

            $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'], true)) {
                continue;
            }

            $host = strtolower((string)parse_url($url, PHP_URL_HOST));
            if ($host === '') {
                continue;
            }

            $islicense = preg_match(
                '~(?:^|\.)creativecommons\.org$~i',
                $host
            ) && str_starts_with(
                strtolower((string)parse_url($url, PHP_URL_PATH)),
                '/licenses/'
            );

            $sourcecontext = preg_match(
                '~(?:verwendete|folgende|abgebildete)\s+' .
                '(?:Grafik|Bild|Foto|Abbildung)\b~iu',
                $text === $associatedtext ? '' : $associatedtext
            );

            // Prefer a link naming the exact quoted image title.
            // A linked organisation name alone is not an image source.
            $quotedtitle = null;
            if (
                preg_match(
                    '~(?:Grafik|Bild|Foto|Abbildung)\s*["„“‘’]([^"„“‘’]+)["„“‘’]~iu',
                    $associatedtext,
                    $titlematch
                )
            ) {
                $quotedtitle = mb_strtolower(
                    $normalize($titlematch[1])
                );
            }

            $istitlelink = $quotedtitle !== null &&
                mb_strtolower($text) === $quotedtitle;

            $type = $islicense ? 'license'
                : ($sourcecontext &&
                   ($quotedtitle === null || $istitlelink) &&
                   !preg_match('~^https?://~i', $text)
                    ? 'source_candidate' : 'unclear');

            $result[] = [
                'url' => $url,
                'text' => $text,
                'type' => $type,
            ];
        }

        return $result;
    }

    /**
     * Get text associated with a specific image in HTML.
     *
     * @param string $html HTML containing the image.
     * @param string $expectedsource Expected image source.
     * @return string|null Associated text, or null if unavailable.
     */
    public function get_associated_image_text(string $html, string $expectedsource): ?string {
        if (trim($html) === '' || $expectedsource === '') {
            return null;
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            if (!$dom->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET)) {
                return null;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $matches = [];
        foreach ($dom->getElementsByTagName('img') as $image) {
            if (rawurldecode($image->getAttribute('src')) === rawurldecode($expectedsource)) {
                $matches[] = $image;
            }
        }

        if (count($matches) !== 1) {
            return null;
        }

        $image = $matches[0];
        if ($this->is_statically_hidden($image)) {
            return null;
        }

        $clean = function (\DOMNode $node, int $maxchars = 500): ?string {
            $text = trim(preg_replace(
                '~\s+~u',
                ' ',
                $this->get_statically_visible_text($node)
            ) ?? '');
            return $text !== '' && mb_strlen($text, 'UTF-8') <= $maxchars ? $text : null;
        };

        // Prefer a caption inside a figure containing just this image.
        $ancestor = $image->parentNode;
        while ($ancestor instanceof \DOMElement) {
            if (strtolower($ancestor->tagName) === 'figure') {
                if (
                    $ancestor->getElementsByTagName('img')->length !== 1 ||
                    $ancestor->getElementsByTagName('video')->length !== 0
                ) {
                    return null;
                }

                $captions = $ancestor->getElementsByTagName('figcaption');
                if ($captions->length === 1) {
                    return $clean($captions->item(0));
                }

                break;
            }
            $ancestor = $ancestor->parentNode;
        }

        // AIDISCLOSURE_CARD_CONTEXT_V1.
        // Match only the nearest HTML card containing exactly one image.
        // Never associate a neighbouring profile card with this image.
        $card = $image->parentNode;
        while ($card instanceof \DOMElement) {
            if (preg_match('~(?:^|\\s)card(?:\\s|$)~', $card->getAttribute('class')) === 1) {
                if (
                    $card->getElementsByTagName('img')->length !== 1 ||
                    $card->getElementsByTagName('video')->length !== 0
                ) {
                    return null;
                }

                $body = null;
                foreach ($card->getElementsByTagName('div') as $candidate) {
                    if (
                        preg_match(
                            '~(?:^|\\s)card-body(?:\\s|$)~',
                            $candidate->getAttribute('class')
                        ) === 1
                    ) {
                        if ($body !== null) {
                            return null;
                        }
                        $body = $candidate;
                    }
                }

                return $body instanceof \DOMElement ? $clean($body, 2000) : null;
            }

            $card = $card->parentNode;
        }

        $container = $image;
        $parent = $image->parentNode;

        if ($parent instanceof \DOMElement) {
            $tag = strtolower($parent->tagName);
            if (in_array($tag, ['p', 'div', 'figure'], true)) {
                $count = $parent->getElementsByTagName('img')->length
                    + $parent->getElementsByTagName('video')->length;

                if ($count !== 1) {
                    return null;
                }

                if ($tag === 'p') {
                    $text = $clean($parent);
                    if ($text !== null) {
                        return $text;
                    }
                }

                $container = $parent;
            }
        }

        // Accept only the immediately following text-only paragraph.
        $next = $container->nextSibling;
        while ($next !== null && !($next instanceof \DOMElement)) {
            if ($next instanceof \DOMText && trim($next->textContent) !== '') {
                return null;
            }
            $next = $next->nextSibling;
        }

        // AIDISCLOSURE_SINGLE_SPACER_CREDIT_V1.
        // Skip at most one purely empty paragraph before a media credit.
        $skippedspacer = false;

        if (
            $next instanceof \DOMElement &&
                strtolower($next->tagName) === 'p'
        ) {
            $empty = true;

            foreach ($next->childNodes as $child) {
                if ($child instanceof \DOMText) {
                    if (preg_match('~[^\s\x{00A0}]~u', $child->textContent)) {
                        $empty = false;
                        break;
                    }
                } else if (
                    !($child instanceof \DOMElement &&
                        strtolower($child->tagName) === 'br')
                ) {
                    $empty = false;
                    break;
                }
            }

            if ($empty) {
                $skippedspacer = true;
                $next = $next->nextSibling;

                while ($next !== null && !($next instanceof \DOMElement)) {
                    if (
                        $next instanceof \DOMText &&
                            preg_match('~[^\s\x{00A0}]~u', $next->textContent)
                    ) {
                        return null;
                    }
                    $next = $next->nextSibling;
                }
            }
        }

        if (!($next instanceof \DOMElement)) {
            return null;
        }

        if (!in_array(strtolower($next->tagName), ['p', 'figcaption'], true)) {
            return null;
        }

        if (
            $next->getElementsByTagName('img')->length > 0 ||
            $next->getElementsByTagName('video')->length > 0
        ) {
            return null;
        }

        $text = $clean($next);

        if ($skippedspacer) {
            if (
                $text === null || !preg_match(
                    '~^(?:Lizenz(?:hinweis)?|Bild(?:nachweis|quelle|rechte)|'
                    . 'Foto(?:nachweis)?|Quelle|Urheber(?:in)?|Copyright)\s*:~iu',
                    $text
                )
            ) {
                return null;
            }
        }

        return $text;
    }

    /**
     * Check only the immediate visible text belonging to one HTML medium.
     *
     * Accepts text in an enclosing single-media paragraph or the very next
     * paragraph; unrelated text elsewhere in the course is never used.
     *
     * @param \DOMElement $media Image or video element.
     * @return bool Whether a neighbouring declaration is present.
     */
    private function has_adjacent_visible_hint(\DOMElement $media): bool {
        if ($this->is_statically_hidden($media)) {
            return false;
        }
        $container = $media;
        $parent = $media->parentNode;
        if ($parent instanceof \DOMElement) {
            $parenttag = strtolower($parent->tagName);
            $mediacount = $parent->getElementsByTagName('img')->length
                + $parent->getElementsByTagName('video')->length;
            // Handle multiple images in the same paragraph.
            if (
                $parenttag === 'p' &&
                $mediacount > 1 &&
                strtolower($media->tagName) === 'img'
            ) {
                $adjacenttext = '';

                // Read only text after this image and before the next media.
                for (
                    $sibling = $media->nextSibling;
                    $sibling !== null;
                    $sibling = $sibling->nextSibling
                ) {
                    if ($sibling instanceof \DOMElement) {
                        $tag = strtolower($sibling->tagName);

                        // Never use text belonging to another image or video.
                        if (
                            in_array($tag, ['img', 'video'], true) ||
                            $sibling->getElementsByTagName('img')->length > 0 ||
                            $sibling->getElementsByTagName('video')->length > 0
                        ) {
                            break;
                        }

                        // Only accept simple inline formatting.
                        if (
                            !in_array(
                                $tag,
                                ['span', 'strong', 'em', 'b', 'i', 'small', 'br'],
                                true
                            )
                        ) {
                            break;
                        }
                    }

                    $adjacenttext .= ' ' . $this->get_statically_visible_text($sibling);

                    // Avoid treating a long paragraph as a caption.
                    if (strlen($adjacenttext) > 500) {
                        return false;
                    }
                }

                return $this->has_media_disclosure($adjacenttext, strtolower($media->tagName))
                    && !$this->is_course_cover_reference($adjacenttext);
            }
            if ($mediacount === 1 && in_array($parenttag, ['p', 'figure', 'div'], true)) {
                $container = $parent;
                // Text directly beside the media in the same paragraph.
                if (
                    $parenttag === 'p' &&
                    $this->has_media_disclosure($this->get_statically_visible_text($parent), strtolower($media->tagName)) &&
                    !$this->is_course_cover_reference($this->get_statically_visible_text($parent))
                ) {
                    return true;
                }
            }
        }

        // Only the immediately following element may serve as a label.
        $next = $container->nextSibling;
        while ($next !== null && !($next instanceof \DOMElement)) {
            if ($next instanceof \DOMText && trim($this->get_statically_visible_text($next)) !== '') {
                return false;
            }
            $next = $next->nextSibling;
        }
        if (!($next instanceof \DOMElement)) {
            return false;
        }
        if (!in_array(strtolower($next->tagName), ['p', 'figcaption'], true)) {
            return false;
        }
        if ($next->getElementsByTagName('img')->length || $next->getElementsByTagName('video')->length) {
            return false;
        }
        return $this->has_media_disclosure($this->get_statically_visible_text($next), strtolower($media->tagName))
            && !$this->is_course_cover_reference($this->get_statically_visible_text($next));
    }

    /**
     * Check whether a node is hidden by directly detectable HTML rules.
     *
     * External stylesheets are not evaluated.
     *
     * @param \DOMNode $node Node to inspect.
     * @return bool
     */
    private function is_statically_hidden(\DOMNode $node): bool {
        for ($current = $node; $current !== null; $current = $current->parentNode) {
            if (!($current instanceof \DOMElement)) {
                continue;
            }

            if (
                $current->hasAttribute('hidden') ||
                strtolower(trim($current->getAttribute('aria-hidden'))) === 'true'
            ) {
                return true;
            }

            $tag = strtolower($current->tagName);
            if (in_array($tag, ['script', 'style', 'template', 'noscript'], true)) {
                return true;
            }

            foreach (explode(';', $current->getAttribute('style')) as $rule) {
                if (
                    !preg_match(
                        '~^\s*(display|visibility)\s*:\s*(.*?)\s*$~i',
                        $rule,
                        $matches
                    )
                ) {
                    continue;
                }

                $property = strtolower($matches[1]);
                $value = strtolower(trim(
                    preg_replace('~\s*!important\s*$~i', '', $matches[2])
                ));

                if (
                    ($property === 'display' && $value === 'none') ||
                    ($property === 'visibility' &&
                        in_array($value, ['hidden', 'collapse'], true))
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Extract text while excluding statically hidden elements.
     *
     * @param \DOMNode $node Node to inspect.
     * @return string
     */
    private function get_statically_visible_text(\DOMNode $node): string {
        if ($this->is_statically_hidden($node)) {
            return '';
        }

        if ($node instanceof \DOMText) {
            return (string)$node->textContent;
        }

        $parts = [];
        foreach ($node->childNodes as $child) {
            $part = $this->get_statically_visible_text($child);
            if (trim($part) !== '') {
                $parts[] = $part;
            }
        }

        return implode(' ', $parts);
    }
}
