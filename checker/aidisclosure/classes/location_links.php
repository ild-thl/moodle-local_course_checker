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

use context_course;
use context_module;
use moodle_url;

/**
 * Link a stored media finding to its actual Moodle course or activity.
 *
 * Links are resolved when viewed, with the current user's permissions.
 *
 * @package coursechecker_aidisclosure
 * @copyright 2026 Technische Hochschule Lübeck
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class location_links {
    /**
     * Resolve course and module links for a persisted report, with access checks.
     *
     * @param array $references Internal course/module references.
     * @param int $checkid Stored CourseChecker check ID.
     * @return array Template link records.
     */
    public static function for_report(array $references, int $checkid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $sql = "SELECT c.course_id
                  FROM {local_course_checker_check} ch
                  JOIN {local_course_checker} c ON c.id = ch.checker_id
                 WHERE ch.id = :checkid";
        $courseid = (int)$DB->get_field_sql($sql, ['checkid' => $checkid]);
        if (!$courseid) {
            return [];
        }
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course || !can_access_course($course)) {
            return [];
        }
        $coursecontext = context_course::instance($courseid);
        $canedit = has_capability('moodle/course:update', $coursecontext);
        $modinfo = get_fast_modinfo($course);
        $cms = $modinfo->get_cms();
        $result = [];
        foreach (array_slice($references, 0, 5) as $reference) {
            if (!is_array($reference)) {
                continue;
            }
            $type = $reference['type'] ?? '';
            $id = (int)($reference['id'] ?? 0);
            $label = (string)($reference['label'] ?? '');
            if ($id <= 0 || $label === '') {
                continue;
            }
            $row = [
                'label' => $label,
                'viewlabel' => get_string('uilabelview', 'coursechecker_aidisclosure'),
                'editlabel' => get_string('uilabeledit', 'coursechecker_aidisclosure'),
            ];
            if ($type === 'course' && $id === $courseid) {
                $row['viewurl'] = (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false);
                if ($canedit) {
                    $row['editurl'] = (new moodle_url('/course/edit.php', ['id' => $courseid]))->out(false);
                }
            } else if ($type === 'section') {
                $section = $DB->get_record('course_sections', [
                    'id' => $id,
                    'course' => $courseid,
                ]);
                if (!$section) {
                    continue;
                }
                // The section anchor works for standard course formats and
                // provides a safe course-level fallback for custom formats.
                $row['viewurl'] = (new moodle_url(
                    '/course/view.php',
                    ['id' => $courseid],
                    'section-' . $id
                ))->out(false);
                if ($canedit) {
                    $row['editurl'] = (new moodle_url(
                        '/course/editsection.php',
                        ['id' => $id]
                    ))->out(false);
                }
            } else if ($type === 'module' && isset($cms[$id])) {
                $cm = $cms[$id];
                if (!$cm->uservisible || !empty($cm->deletioninprogress)) {
                    continue;
                }
                $url = $cm->url;
                if (!$url) {
                    $url = new moodle_url('/course/view.php', ['id' => $courseid], 'module-' . $id);
                }
                $row['viewurl'] = $url->out(false);
                $context = context_module::instance($id);

                // A Book chapter is a separate content location. Link only to
                // a chapter that still belongs to this exact Book activity.
                $chapterid = (int)($reference['bookchapterid'] ?? 0);
                $validbookchapter = $cm->modname === 'book' && $chapterid > 0 &&
                    $DB->record_exists('book_chapters', [
                        'id' => $chapterid,
                        'bookid' => (int)$cm->instance,
                    ]);
                if ($validbookchapter) {
                    $row['viewurl'] = (new moodle_url('/mod/book/view.php', [
                        'id' => $id,
                        'chapterid' => $chapterid,
                    ]))->out(false);
                }
                // A Glossary definition (or its attachment) belongs to one entry.
                // Do not link directly if the entry was removed or moved elsewhere.
                $entryid = (int)($reference['glossaryentryid'] ?? 0);
                $validentry = $cm->modname === 'glossary' && $entryid > 0 &&
                    $DB->record_exists('glossary_entries', [
                        'id' => $entryid,
                        'glossaryid' => (int)$cm->instance,
                    ]);
                if ($validentry) {
                    $row['viewurl'] = (new moodle_url('/mod/glossary/view.php', [
                        'id' => $id,
                        'mode' => 'entry',
                        'hook' => $entryid,
                    ]))->out(false);
                }
                // Database fields have individual data_content IDs, but the
                // visible record is identified by data_records.id. Never reuse
                // the field-value ID as a record ID or link to a different DB.
                $datarecordid = (int)($reference['datarecordid'] ?? 0);
                $validdatarecord = $cm->modname === 'data' && $datarecordid > 0 &&
                    $DB->record_exists('data_records', [
                        'id' => $datarecordid,
                        'dataid' => (int)$cm->instance,
                    ]);
                if ($validdatarecord) {
                    $row['viewurl'] = (new moodle_url('/mod/data/view.php', [
                        'd' => (int)$cm->instance,
                        'rid' => $datarecordid,
                    ]))->out(false);
                }
                // Questions may belong to a shared bank. Never use a question ID
                // without proving that this quiz still references it at this slot,
                // including the currently selected READY version.
                $quizquestionid = (int)($reference['quizquestionid'] ?? 0);
                $quizslotid = (int)($reference['quizslotid'] ?? 0);
                $validquizquestion = $cm->modname === 'quiz' &&
                    $quizquestionid > 0 && $quizslotid > 0 &&
                    self::is_current_quiz_question(
                        (int)$cm->instance,
                        $context->id,
                        $quizslotid,
                        $quizquestionid
                    );
                $canmanagequiz = $cm->modname === 'quiz' &&
                    has_capability('mod/quiz:manage', $context);
                if ($validquizquestion && $canmanagequiz) {
                    // Teacher-only question preview (not a student attempt).
                    // Moodle checks the separate question-use capability itself.
                    $row['viewurl'] = (new moodle_url('/question/bank/previewquestion/preview.php', [
                        'id' => $quizquestionid,
                        'cmid' => $id,
                    ]))->out(false);
                }
                if (has_capability('moodle/course:manageactivities', $context)) {
                    // Default: editing the activity's general configuration.
                    $row['editurl'] = (new moodle_url(
                        '/course/modedit.php',
                        ['update' => $id, 'return' => 0]
                    ))->out(false);

                    // Lesson findings belong to an individual content page, not
                    // to the lesson settings. Resolve the stored page ID only if
                    // that page still belongs to the same lesson and the current
                    // viewer has Moodle's dedicated lesson-edit permission.
                    $pageid = (int)($reference['lessonpageid'] ?? 0);
                    if (
                        $cm->modname === 'lesson' && $pageid > 0 &&
                            has_capability('mod/lesson:edit', $context) &&
                            $DB->record_exists('lesson_pages', [
                                'id' => $pageid,
                                'lessonid' => (int)$cm->instance,
                            ])
                    ) {
                        $row['editurl'] = (new moodle_url('/mod/lesson/editpage.php', [
                            'id' => $id,
                            'pageid' => $pageid,
                            'edit' => 1,
                        ]))->out(false);
                    }
                    if ($validbookchapter && has_capability('mod/book:edit', $context)) {
                        $row['editurl'] = (new moodle_url('/mod/book/edit.php', [
                            'cmid' => $id,
                            'id' => $chapterid,
                        ]))->out(false);
                    }
                    if ($validentry && has_capability('mod/glossary:manageentries', $context)) {
                        $row['editurl'] = (new moodle_url('/mod/glossary/edit.php', [
                            'cmid' => $id,
                            'id' => $entryid,
                        ]))->out(false);
                    }
                    if ($validdatarecord && has_capability('mod/data:manageentries', $context)) {
                        // Moodle checks additional record/group/read-only rules
                        // again on the destination page.
                        $row['editurl'] = (new moodle_url('/mod/data/edit.php', [
                            'd' => (int)$cm->instance,
                            'rid' => $datarecordid,
                        ]))->out(false);
                    }
                    if ($validquizquestion && $canmanagequiz) {
                        // A question bank edit is specific to the selected
                        // question version; Moodle checks question-edit rights.
                        $row['editurl'] = (new moodle_url('/question/bank/editquestion/question.php', [
                            'id' => $quizquestionid,
                            'cmid' => $id,
                        ]))->out(false);
                    }
                }
            } else {
                continue;
            }
            $result[] = $row;
        }
        return $result;
    }

    /**
     * Validate the exact quiz slot and the question version that the quiz now uses.
     * A stale finding falls back to the quiz-level links instead of pointing
     * to an unrelated question or an obsolete/draft version.
     *
     * @param int $quizid Database quiz record ID (not the course module ID).
     * @param int $contextid Module context ID.
     * @param int $slotid Database quiz_slots record ID.
     * @param int $questionid Concrete versioned question ID.
     * @return bool
     */
    private static function is_current_quiz_question(
        int $quizid,
        int $contextid,
        int $slotid,
        int $questionid
    ): bool {
        global $DB;
        if (!$DB->record_exists('quiz_slots', ['id' => $slotid, 'quizid' => $quizid])) {
            return false;
        }
        $reference = $DB->get_record('question_references', [
            'usingcontextid' => $contextid,
            'component' => 'mod_quiz',
            'questionarea' => 'slot',
            'itemid' => $slotid,
        ]);
        if (!$reference) {
            return false;
        }
        $versions = $DB->get_records('question_versions', [
            'questionbankentryid' => (int)$reference->questionbankentryid,
        ], 'version DESC');
        foreach ($versions as $version) {
            if (
                isset($reference->version) && $reference->version !== null &&
                    (int)$version->version !== (int)$reference->version
            ) {
                continue;
            }
            if (
                $reference->version === null &&
                    (string)($version->status ?? 'ready') !== 'ready'
            ) {
                continue;
            }
            return (int)$version->questionid === $questionid &&
                $DB->record_exists('question', ['id' => $questionid]);
        }
        return false;
    }
}
