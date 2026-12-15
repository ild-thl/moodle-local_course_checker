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
 * Collects instructor-authored media in course sections and common modules.
 *
 * Does not inspect learner submissions, forum posts or private file areas.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

use stdClass;

/**
 * Course content media collector.
 */
class course_content_media_collector {
    /**
     * Find images and videos in supported Moodle course content.
     *
     * Sections, standard activity introductions, Pages, Book chapters, and
     * Resource/Folder file contents are intentionally handled separately.
     * User-generated submissions and discussion attachments are not included.
     *
     * @param stdClass $course Course record.
     * @return array Media records compatible with the existing checker.
     */
    public function collect(stdClass $course): array {
        global $DB;

        $checkimages = (bool)get_config('coursechecker_aidisclosure', 'checkimages');
        $checkvideos = (bool)get_config('coursechecker_aidisclosure', 'checkvideos');
        if (!$checkimages && !$checkvideos) {
            return [];
        }

        $media = [];
        $coursecontext = \context_course::instance((int)$course->id);
        $sections = $DB->get_records('course_sections', ['course' => (int)$course->id], 'section ASC');
        foreach ($sections as $section) {
            $sectionnumber = (int)$section->section;
            $name = trim((string)($section->name ?? ''));
            $label = $sectionnumber === 0 ? 'Allgemeiner Kursabschnitt'
                : 'Abschnitt ' . $sectionnumber;
            if ($name !== '') {
                $label .= ': ' . $name;
            }
            $this->append_area(
                $media,
                $coursecontext->id,
                'course',
                'section',
                (int)$section->id,
                (string)($section->summary ?? ''),
                $label,
                0,
                (int)$section->id,
                false,
                $checkimages,
                $checkvideos
            );
        }

        $modinfo = get_fast_modinfo($course);
        foreach ($modinfo->get_cms() as $cm) {
            if (!empty($cm->deletioninprogress)) {
                continue;
            }
            $modname = (string)$cm->modname;
            // Never interpolate arbitrary database table names.
            if (!preg_match('/^[a-z][a-z0-9_]*$/D', $modname)) {
                continue;
            }
            if (!$DB->get_manager()->table_exists($modname)) {
                continue;
            }
            $record = $DB->get_record($modname, ['id' => (int)$cm->instance]);
            if (!$record) {
                continue;
            }
            $context = \context_module::instance((int)$cm->id);
            $label = 'Aktivität ' . (int)$cm->id . ' (' . $modname . '): ' . (string)$cm->name;
            $component = 'mod_' . $modname;

            // Most Moodle activity descriptions are stored in mod_*/intro/0.
            if (property_exists($record, 'intro')) {
                $this->append_area(
                    $media,
                    $context->id,
                    $component,
                    'intro',
                    0,
                    (string)$record->intro,
                    $label . ' / Beschreibung',
                    (int)$cm->id,
                    0,
                    false,
                    $checkimages,
                    $checkvideos
                );
            }

            // The mod_page module stores the actual page content separately from intro.
            if ($modname === 'page' && property_exists($record, 'content')) {
                $this->append_area(
                    $media,
                    $context->id,
                    'mod_page',
                    'content',
                    0,
                    (string)$record->content,
                    $label . ' / Seiteninhalt',
                    (int)$cm->id,
                    0,
                    false,
                    $checkimages,
                    $checkvideos
                );
            }

            // Book content uses one file itemid per chapter, not the book id.
            if ($modname === 'book') {
                $chapters = $DB->get_records('book_chapters', ['bookid' => (int)$record->id], 'pagenum ASC');
                foreach ($chapters as $chapter) {
                    $chapterlabel = $label . ' / Buchkapitel: ' . (string)$chapter->title;
                    $this->append_area(
                        $media,
                        $context->id,
                        'mod_book',
                        'chapter',
                        (int)$chapter->id,
                        (string)$chapter->content,
                        $chapterlabel,
                        (int)$cm->id,
                        0,
                        false,
                        $checkimages,
                        $checkvideos,
                        0,
                        (int)$chapter->id
                    );
                }
            }

            // Additional instructor-authored content lives outside intro and Page/Book.
            if ($modname === 'lesson') {
                $this->collect_lesson(
                    $media,
                    $record,
                    $context,
                    $label,
                    (int)$cm->id,
                    $checkimages,
                    $checkvideos
                );
            }
            if ($modname === 'glossary') {
                $this->collect_glossary(
                    $media,
                    $record,
                    $context,
                    $label,
                    (int)$cm->id,
                    $checkimages,
                    $checkvideos
                );
            }
            if ($modname === 'data') {
                $this->collect_data(
                    $media,
                    $record,
                    $context,
                    $label,
                    (int)$cm->id,
                    $checkimages,
                    $checkvideos
                );
            }
            if ($modname === 'quiz') {
                $this->collect_quiz_questions(
                    $media,
                    $record,
                    $context,
                    $label,
                    (int)$cm->id,
                    $checkimages,
                    $checkvideos
                );
            }

            // Resources and folders may display/download media without any HTML.
            // These get metadata checks, but no invented 'visible' disclosure status.
            if (in_array($modname, ['resource', 'folder'], true)) {
                $this->append_area(
                    $media,
                    $context->id,
                    $component,
                    'content',
                    0,
                    '',
                    $label . ' / Dateiinhalt',
                    (int)$cm->id,
                    0,
                    true,
                    $checkimages,
                    $checkvideos
                );
            }
        }
        return $media;
    }

    /**
     * Extract content pages and the separately attached media from a Moodle Lesson.
     * Moodle stores page media in mod_lesson/page_contents/<lesson_pages.id>.
     *
     * @param array $media Collected media.
     * @param stdClass $lesson Lesson record.
     * @param \context_module $context Module context.
     * @param string $label Location label.
     * @param int $cmid Course module ID.
     * @param bool $checkimages Whether to check images.
     * @param bool $checkvideos Whether to check videos.
     * @return void
     */
    private function collect_lesson(
        array &$media,
        stdClass $lesson,
        \context_module $context,
        string $label,
        int $cmid,
        bool $checkimages,
        bool $checkvideos
    ): void {
        global $DB;
        if (!$DB->get_manager()->table_exists('lesson_pages')) {
            return;
        }
        $pages = $DB->get_records('lesson_pages', ['lessonid' => (int)$lesson->id], 'id ASC');
        foreach ($pages as $page) {
            $this->append_area(
                $media,
                $context->id,
                'mod_lesson',
                'page_contents',
                (int)$page->id,
                (string)($page->contents ?? ''),
                $label . ' / Lektionsseite: ' . (string)$page->title,
                $cmid,
                0,
                false,
                $checkimages,
                $checkvideos,
                (int)$page->id
            );
        }
        // Lesson mediafile is delivered outside the page editor (no caption inferred).
        $this->append_area(
            $media,
            $context->id,
            'mod_lesson',
            'mediafile',
            0,
            '',
            $label . ' / Lektions-Mediendatei',
            $cmid,
            0,
            true,
            $checkimages,
            $checkvideos
        );
    }

    /**
     * Only include staff-authored Glossary entries. Student contributions are
     * intentionally excluded from this course-authoring quality check.
     *
     * @param array $media Collected media.
     * @param stdClass $glossary Glossary record.
     * @param \context_module $context Module context.
     * @param string $label Location label.
     * @param int $cmid Course module ID.
     * @param bool $checkimages Whether to check images.
     * @param bool $checkvideos Whether to check videos.
     * @return void
     */
    private function collect_glossary(
        array &$media,
        stdClass $glossary,
        \context_module $context,
        string $label,
        int $cmid,
        bool $checkimages,
        bool $checkvideos
    ): void {
        global $DB;
        if (!$DB->get_manager()->table_exists('glossary_entries')) {
            return;
        }
        $entries = $DB->get_records('glossary_entries', ['glossaryid' => (int)$glossary->id]);
        foreach ($entries as $entry) {
            if (!$this->is_course_author((int)($entry->userid ?? 0), $context)) {
                continue;
            }
            $entrylabel = $label . ' / Glossareintrag: ' . (string)($entry->concept ?? $entry->id);
            $this->append_area(
                $media,
                $context->id,
                'mod_glossary',
                'entry',
                (int)$entry->id,
                (string)($entry->definition ?? ''),
                $entrylabel,
                $cmid,
                0,
                false,
                $checkimages,
                $checkvideos,
                0,
                0,
                (int)$entry->id
            );
            $this->append_area(
                $media,
                $context->id,
                'mod_glossary',
                'attachment',
                (int)$entry->id,
                '',
                $entrylabel . ' / Anhang',
                $cmid,
                0,
                true,
                $checkimages,
                $checkvideos,
                0,
                0,
                (int)$entry->id
            );
        }
    }

    /**
     * Database activity records have one content/file item ID per field value.
     * Image/file fields are media assets; rich text requires an actual reference.
     * Student-created records are not part of the instructor course inventory.
     *
     * @param array $media Collected media.
     * @param stdClass $database Database activity.
     * @param \context_module $context Module context.
     * @param string $label Location label.
     * @param int $cmid Course module ID.
     * @param bool $checkimages Whether to check images.
     * @param bool $checkvideos Whether to check videos.
     * @return void
     */
    private function collect_data(
        array &$media,
        stdClass $database,
        \context_module $context,
        string $label,
        int $cmid,
        bool $checkimages,
        bool $checkvideos
    ): void {
        global $DB;
        $manager = $DB->get_manager();
        foreach (['data_records', 'data_content', 'data_fields'] as $table) {
            if (!$manager->table_exists($table)) {
                return;
            }
        }
        $fields = $DB->get_records('data_fields', ['dataid' => (int)$database->id]);
        $entries = $DB->get_records('data_records', ['dataid' => (int)$database->id]);
        foreach ($entries as $entry) {
            if (!$this->is_course_author((int)($entry->userid ?? 0), $context)) {
                continue;
            }
            $contents = $DB->get_records('data_content', ['recordid' => (int)$entry->id]);
            foreach ($contents as $content) {
                $field = $fields[$content->fieldid] ?? null;
                if (!$field) {
                    continue;
                }
                $type = (string)($field->type ?? '');
                $isfile = in_array($type, ['picture', 'file'], true);
                if (!$isfile && !in_array($type, ['textarea', 'text'], true)) {
                    continue;
                }
                $this->append_area(
                    $media,
                    $context->id,
                    'mod_data',
                    'content',
                    (int)$content->id,
                    $isfile ? '' : (string)($content->content ?? ''),
                    $label . ' / Datenbankeintrag ' . (int)$entry->id .
                        ' / Feld: ' . (string)($field->name ?? $field->id),
                    $cmid,
                    0,
                    $isfile,
                    $checkimages,
                    $checkvideos,
                    0,
                    0,
                    0,
                    (int)$entry->id
                );
            }
        }
    }

    /**
     * Resolve explicitly referenced, non-random quiz questions through Moodle's
     * versioned question bank. No random pools or unrelated question categories.
     * Question text, feedback and answers use distinct file areas and item IDs.
     *
     * @param array $media Collected media.
     * @param stdClass $quiz Quiz record.
     * @param \context_module $context Module context.
     * @param string $label Location label.
     * @param int $cmid Course module ID.
     * @param bool $checkimages Whether to check images.
     * @param bool $checkvideos Whether to check videos.
     * @return void
     */
    private function collect_quiz_questions(
        array &$media,
        stdClass $quiz,
        \context_module $context,
        string $label,
        int $cmid,
        bool $checkimages,
        bool $checkvideos
    ): void {
        global $DB;
        $manager = $DB->get_manager();
        foreach (
            ['quiz_slots', 'question_references', 'question_versions',
                'question_bank_entries', 'question_categories', 'question'] as $table
        ) {
            if (!$manager->table_exists($table)) {
                return;
            }
        }
        $slots = $DB->get_records('quiz_slots', ['quizid' => (int)$quiz->id]);
        foreach ($slots as $slot) {
            $reference = $DB->get_record('question_references', [
                'usingcontextid' => (int)$context->id,
                'component' => 'mod_quiz',
                'questionarea' => 'slot',
                'itemid' => (int)$slot->id,
            ]);
            if (!$reference) {
                // Random question sets are intentionally not guessed.
                continue;
            }
            $versions = $DB->get_records('question_versions', [
                'questionbankentryid' => (int)$reference->questionbankentryid,
            ], 'version DESC');
            $selected = null;
            foreach ($versions as $version) {
                if (
                    isset($reference->version) && $reference->version !== null &&
                        (int)$version->version !== (int)$reference->version
                ) {
                    continue;
                }
                if ($reference->version === null && (string)($version->status ?? 'ready') !== 'ready') {
                    continue;
                }
                $selected = $version;
                break;
            }
            if (!$selected) {
                continue;
            }
            $question = $DB->get_record('question', ['id' => (int)$selected->questionid]);
            $bankentry = $DB->get_record('question_bank_entries', [
                'id' => (int)$reference->questionbankentryid,
            ]);
            if (!$question || !$bankentry) {
                continue;
            }
            $category = $DB->get_record('question_categories', [
                'id' => (int)$bankentry->questioncategoryid,
            ]);
            if (!$category) {
                continue;
            }
            $questionlabel = $label . ' / Quizfrage ' . (int)$slot->slot .
                ': ' . (string)($question->name ?? $question->id);
            $questioncontextid = (int)$category->contextid;
            foreach (['questiontext' => 'questiontext', 'generalfeedback' => 'generalfeedback'] as $field => $area) {
                $this->append_area(
                    $media,
                    $questioncontextid,
                    'question',
                    $area,
                    (int)$question->id,
                    (string)($question->$field ?? ''),
                    $questionlabel . ' / ' . $field,
                    $cmid,
                    0,
                    false,
                    $checkimages,
                    $checkvideos,
                    0,
                    0,
                    0,
                    0,
                    (int)$question->id,
                    (int)$slot->id
                );
            }
            if ($manager->table_exists('question_answers')) {
                $answers = $DB->get_records('question_answers', ['question' => (int)$question->id]);
                foreach ($answers as $answer) {
                    $this->append_area(
                        $media,
                        $questioncontextid,
                        'question',
                        'answer',
                        (int)$answer->id,
                        (string)($answer->answer ?? ''),
                        $questionlabel . ' / Antwort',
                        $cmid,
                        0,
                        false,
                        $checkimages,
                        $checkvideos,
                        0,
                        0,
                        0,
                        0,
                        (int)$question->id,
                        (int)$slot->id
                    );
                }
            }
        }
    }

    /**
     * Staff author test, scoped to the actual module for submitted entries.
     *
     * @param int $userid User ID.
     * @param \context_module $context Module context.
     * @return bool Whether the user can manage activities.
     */
    private function is_course_author(int $userid, \context_module $context): bool {
        return $userid > 0 && has_capability('moodle/course:manageactivities', $context, $userid);
    }

    /**
     * Append only referenced media, except file-only Resource/Folder modules.
     *
     * @param array $media Output array.
     * @param int $contextid Moodle context ID.
     * @param string $component Moodle file component.
     * @param string $area Moodle file area.
     * @param int $itemid File item ID.
     * @param string $html The raw HTML where this medium is used.
     * @param string $label Human-readable location.
     * @param int $cmid Course module ID if applicable.
     * @param int $sectionid Section ID if applicable.
     * @param bool $includefiles Whether all media in a file-only area are relevant.
     * @param bool $checkimages Image setting.
     * @param bool $checkvideos Video setting.
     * @param int $lessonpageid Lesson page ID.
     * @param int $bookchapterid Book chapter ID.
     * @param int $glossaryentryid Glossary entry ID.
     * @param int $datarecordid Database record ID.
     * @param int $quizquestionid Quiz question ID.
     * @param int $quizslotid Quiz slot ID.
     * @return void
     */
    private function append_area(
        array &$media,
        int $contextid,
        string $component,
        string $area,
        int $itemid,
        string $html,
        string $label,
        int $cmid,
        int $sectionid,
        bool $includefiles,
        bool $checkimages,
        bool $checkvideos,
        int $lessonpageid = 0,
        int $bookchapterid = 0,
        int $glossaryentryid = 0,
        int $datarecordid = 0,
        int $quizquestionid = 0,
        int $quizslotid = 0
    ): void {
        if (!$includefiles && trim($html) === '') {
            return;
        }
        $files = get_file_storage()->get_area_files(
            $contextid,
            $component,
            $area,
            $itemid,
            'filename',
            false
        );
        foreach ($files as $file) {
            $mimetype = (string)$file->get_mimetype();
            $isimage = str_starts_with($mimetype, 'image/');
            $isvideo = str_starts_with($mimetype, 'video/');
            if (!(($isimage && $checkimages) || ($isvideo && $checkvideos))) {
                continue;
            }
            $source = $this->find_media_source($html, $file, $isimage);
            if ($source === null && !$includefiles) {
                continue;
            }
            $item = [
                'filename' => $file->get_filename(),
                'mimetype' => $mimetype,
                'filearea' => $label,
                'fileid' => (int)$file->get_id(),
                // Mark these records for the existing HTML disclosure checker.
                'contenthtml' => $html,
                // Empty string means linked/non-inline media: manual inspection.
                'contentsource' => $source ?? '',
            ];
            if ($cmid > 0) {
                $item['cmid'] = $cmid;
            }
            if ($sectionid > 0) {
                $item['sectionid'] = $sectionid;
            }
            // Keep the page identity for an exact, permission-checked edit link.
            if ($lessonpageid > 0) {
                $item['lessonpageid'] = $lessonpageid;
            }
            // Preserve the concrete Book chapter for read/edit links in reports.
            if ($bookchapterid > 0) {
                $item['bookchapterid'] = $bookchapterid;
            }
            // Preserve the concrete Glossary entry for its own view/edit links.
            if ($glossaryentryid > 0) {
                $item['glossaryentryid'] = $glossaryentryid;
            }
            // Store the parent record, not the data_content field-value ID.
            if ($datarecordid > 0) {
                $item['datarecordid'] = $datarecordid;
            }
            // Quiz bank questions are versioned. Carry both the concrete
            // question ID and the quiz slot to validate the current link.
            if ($quizquestionid > 0 && $quizslotid > 0) {
                $item['quizquestionid'] = $quizquestionid;
                $item['quizslotid'] = $quizslotid;
            }
            $media[] = $item;
        }
    }

    /**
     * Find an actual media src in the content. Links and CSS references count
     * as media usage, but never as a verified visible HTML caption.
     *
     * @param string $html Editor HTML.
     * @param \stored_file $file Stored Moodle file.
     * @param bool $isimage Whether this is an image.
     * @return string|null The embedded src, empty for linked/non-inline, or null if absent.
     */
    private function find_media_source(string $html, \stored_file $file, bool $isimage): ?string {
        if (trim($html) === '') {
            return null;
        }
        if (class_exists(\DOMDocument::class)) {
            $previous = libxml_use_internal_errors(true);
            try {
                $dom = new \DOMDocument();
                if ($dom->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET)) {
                    $tags = $isimage ? ['img'] : ['video', 'source'];
                    foreach ($tags as $tag) {
                        foreach ($dom->getElementsByTagName($tag) as $element) {
                            $candidate = $element->getAttribute('src');
                            if ($this->matches_file($candidate, $file)) {
                                return $candidate;
                            }
                        }
                    }
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        }
        // On minimal PHP installations without DOM, detect the media src
        // conservatively. Production Moodle normally provides DOMDocument.
        if (!class_exists(\DOMDocument::class)) {
            $tags = $isimage ? 'img' : 'video|source';
            if (preg_match_all('~<(?:' . $tags . ')\b[^>]*>~is', $html, $matches)) {
                foreach ($matches[0] as $tag) {
                    if (preg_match('~\bsrc\s*=\s*(["\'])(.*?)\1~is', $tag, $src)) {
                        if ($this->matches_file($src[2], $file)) {
                            return $src[2];
                        }
                    }
                }
            }
        }
        // An HTML link/CSS use is still relevant to provenance, but a caption
        // must not be guessed unless the image/video itself is identified.
        $decoded = rawurldecode(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $relativepath = ltrim($file->get_filepath(), '/') . $file->get_filename();
        if (
            str_contains($decoded, '@@PLUGINFILE@@/' . $relativepath) ||
                str_contains($decoded, '/' . $relativepath)
        ) {
            return '';
        }
        return null;
    }

    /**
     * Compare full path components to avoid accidentally matching similar names.
     *
     * @param string $candidate HTML media src.
     * @param \stored_file $file Stored file.
     * @return bool Whether the URL resolves to the exact stored media path.
     */
    private function matches_file(string $candidate, \stored_file $file): bool {
        if ($candidate === '' || str_starts_with($candidate, 'data:')) {
            return false;
        }
        // Parse the encoded URL before decoding its path.
        // Otherwise an encoded '?' in a filename becomes a query separator.
        $url = html_entity_decode($candidate, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $encodedpath = parse_url($url, PHP_URL_PATH);

        if (!is_string($encodedpath)) {
            return false;
        }

        $path = rawurldecode($encodedpath);
        $relative = ltrim($file->get_filepath(), '/') . $file->get_filename();

        return str_ends_with($path, '/' . $relative);
    }
}
