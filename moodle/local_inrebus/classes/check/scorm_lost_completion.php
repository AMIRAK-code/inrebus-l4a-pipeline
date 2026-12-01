<?php
// This file is part of Moodle - https://moodle.org/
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

namespace local_inrebus\check;

use core\check\result;
use local_inrebus\local\fix_definition;
use local_inrebus\local\fix_result;

/**
 * Learners who finished a SCORM attempt but whose activity completion is not complete (issue 7).
 *
 * Candidates are automatic-completion SCORM activities whose only rule is the status rule
 * (completionstatusrequired 2, 4 or 6; no score rule, no "all SCOs" rule). For those, core decides
 * completion from the tracks of every attempt (mod/scorm/classes/completion/custom_completion.php),
 * so a learner with a matching track and no complete state is stale data: core only recalculates when a
 * track is written (scorm_insert_track in mod/scorm/locallib.php), so a missed or failed update stays wrong.
 * The recalculation is scorm_update_grades() (mod/scorm/lib.php), which ends in completion_info::update_state()
 * (lib/completionlib.php, recomputed from the rules for automatic completion). Attempt data is never edited.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scorm_lost_completion extends base {

    /** @var int Cap for listed rows and for fix work. */
    private const CAP = 50;

    public function get_area(): string {
        return 'scorm';
    }

    public function get_issues(): array {
        return ['7'];
    }

    public function get_fixes(): array {
        return [
            'recalculate' => new fix_definition(
                'recalculate',
                get_string('scorm_fix_recalculate', 'local_inrebus'),
                get_string('scorm_fix_recalculate_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM,
                false
            ),
        ];
    }

    protected function evaluate(): result {
        [$rows, $total] = $this->find_rows(self::CAP);
        if ($total === 0) {
            return new result(result::OK, get_string('scorm_lost_ok', 'local_inrebus'));
        }

        $table = new \html_table();
        $table->head = [
            get_string('scorm_course', 'local_inrebus'),
            get_string('scorm_activity', 'local_inrebus'),
            get_string('scorm_learner', 'local_inrebus'),
            get_string('scorm_beststatus', 'local_inrebus'),
            get_string('scorm_attempts', 'local_inrebus'),
        ];
        foreach ($rows as $row) {
            $table->data[] = [
                s($row->coursename),
                s($row->activity),
                s($row->learner),
                s($row->beststatus),
                (int) $row->attempts,
            ];
        }
        $details = \html_writer::table($table);
        if ($total > count($rows)) {
            $details .= \html_writer::tag('p', s(get_string('scorm_andmore', 'local_inrebus', $total - count($rows))));
        }
        return new result(result::ERROR, get_string('scorm_lost_error', 'local_inrebus', $total), $details);
    }

    public function fix(string $fixid, bool $dryrun): fix_result {
        global $CFG, $DB;

        if ($fixid !== 'recalculate') {
            return parent::fix($fixid, $dryrun);
        }
        require_once($CFG->dirroot . '/mod/scorm/lib.php');
        require_once($CFG->dirroot . '/mod/scorm/locallib.php');
        require_once($CFG->libdir . '/completionlib.php');

        [$rows] = $this->find_rows(self::CAP);
        if (!$rows) {
            return fix_result::success(get_string('scorm_fix_recalculate_none', 'local_inrebus'), 0);
        }

        $lines = [];
        if ($dryrun) {
            foreach ($rows as $row) {
                $lines[] = get_string('scorm_fix_recalculate_line', 'local_inrebus', (object) [
                    'course' => $row->coursename,
                    'activity' => $row->activity,
                    'learner' => $row->learner,
                    'userid' => $row->userid,
                    'status' => $row->beststatus,
                    'attempts' => $row->attempts,
                ]);
            }
            return fix_result::success(
                get_string('scorm_fix_recalculate_dry', 'local_inrebus', count($rows)), count($rows), $lines);
        }

        $fixed = 0;
        foreach ($rows as $row) {
            try {
                $scorm = $DB->get_record('scorm', ['id' => $row->scormid], '*', MUST_EXIST);
                // Grade and completion refresh as core does after a track is written.
                scorm_update_grades($scorm, (int) $row->userid);
                // Explicit recalculation from the rules (state hint UNKNOWN, automatic completion).
                $cm = get_coursemodule_from_instance('scorm', $scorm->id, $scorm->course, false, MUST_EXIST);
                $completion = new \completion_info(get_course($scorm->course));
                $completion->update_state($cm, COMPLETION_UNKNOWN, (int) $row->userid);

                $complete = $DB->record_exists_select('course_modules_completion',
                    'coursemoduleid = :cmid AND userid = :userid AND completionstate IN (:c1, :c2)',
                    ['cmid' => $row->cmid, 'userid' => $row->userid,
                     'c1' => COMPLETION_COMPLETE, 'c2' => COMPLETION_COMPLETE_PASS]);
                if ($complete) {
                    $fixed++;
                }
                $lines[] = get_string('scorm_fix_recalculate_now', 'local_inrebus', (object) [
                    'course' => $row->coursename,
                    'activity' => $row->activity,
                    'userid' => $row->userid,
                    'result' => get_string($complete ? 'scorm_fix_recalculate_complete' : 'scorm_fix_recalculate_stillopen',
                        'local_inrebus'),
                ]);
            } catch (\Throwable $e) {
                debugging('local_inrebus scorm recalculate failed for scorm ' . $row->scormid . ' user ' . $row->userid .
                    ': ' . $e->getMessage(), DEBUG_DEVELOPER);
                $lines[] = get_string('scorm_fix_recalculate_now', 'local_inrebus', (object) [
                    'course' => $row->coursename,
                    'activity' => $row->activity,
                    'userid' => $row->userid,
                    'result' => $e->getMessage(),
                ]);
            }
        }
        return fix_result::success(get_string('scorm_fix_recalculate_done', 'local_inrebus',
            (object) ['checked' => count($rows), 'fixed' => $fixed]), $fixed, $lines);
    }

    /**
     * Learners with a finished attempt and no complete state.
     *
     * @param int $limit Maximum rows returned (the total is always complete).
     * @return array [object[] rows, int total]; row: scormid, cmid, course, userid, coursename, activity,
     *               learner, beststatus, attempts (all plain text)
     */
    private function find_rows(int $limit): array {
        global $CFG, $DB;

        require_once($CFG->libdir . '/completionlib.php');
        if (empty($CFG->enablecompletion)) {
            return [[], 0];
        }

        $cmp = $DB->sql_compare_text('v.value');
        $from = "FROM {scorm_attempt} a
                 JOIN {scorm} s ON s.id = a.scormid
                 JOIN {course_modules} cm ON cm.instance = s.id AND cm.course = s.course
                      AND cm.deletioninprogress = 0 AND cm.completion = :automatic
                      AND cm.completiongradeitemnumber IS NULL AND cm.completionview = 0
                 JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                 JOIN {course} c ON c.id = s.course AND c.enablecompletion = 1
                 JOIN {user} u ON u.id = a.userid AND u.deleted = 0
                WHERE s.completionstatusrequired IN (2, 4, 6)
                  AND COALESCE(s.completionscorerequired, 0) = 0
                  AND COALESCE(s.completionstatusallscos, 0) = 0
                  AND EXISTS (SELECT 1
                                FROM {scorm_scoes_value} v
                                JOIN {scorm_element} e ON e.id = v.elementid
                               WHERE v.attemptid = a.id
                                 AND e.element IN ('cmi.core.lesson_status', 'cmi.completion_status', 'cmi.success_status')
                                 AND ((s.completionstatusrequired = 2 AND $cmp = :p1)
                                   OR (s.completionstatusrequired = 4 AND $cmp = :c1)
                                   OR (s.completionstatusrequired = 6 AND ($cmp = :p2 OR $cmp = :c2))))
                  AND NOT EXISTS (SELECT 1
                                    FROM {course_modules_completion} cmc
                                   WHERE cmc.coursemoduleid = cm.id AND cmc.userid = a.userid
                                     AND cmc.completionstate IN (:done1, :done2))";
        $params = [
            'automatic' => COMPLETION_TRACKING_AUTOMATIC,
            'modname' => 'scorm',
            'p1' => 'passed', 'p2' => 'passed',
            'c1' => 'completed', 'c2' => 'completed',
            'done1' => COMPLETION_COMPLETE, 'done2' => COMPLETION_COMPLETE_PASS,
        ];

        $total = (int) $DB->get_field_sql("SELECT COUNT(1) FROM (SELECT DISTINCT s.id AS sid, a.userid AS uid $from) cnt",
            $params);
        if ($total === 0) {
            return [[], 0];
        }

        $rs = $DB->get_recordset_sql(
            "SELECT DISTINCT s.id AS scormid, a.userid AS userid, cm.id AS cmid, s.course AS course $from
              ORDER BY scormid, userid", $params, 0, $limit);
        $rows = [];
        foreach ($rs as $row) {
            $rows[] = $row;
        }
        $rs->close();

        foreach ($rows as $row) {
            $context = \context_course::instance($row->course);
            $row->coursename = strip_tags(format_string(
                $DB->get_field('course', 'fullname', ['id' => $row->course]), true, ['context' => $context, 'escape' => false]));
            $row->activity = strip_tags(format_string(
                $DB->get_field('scorm', 'name', ['id' => $row->scormid]), true, ['context' => $context, 'escape' => false]));
            $user = $DB->get_record('user', ['id' => $row->userid], 'id, firstname, lastname, firstnamephonetic, ' .
                'lastnamephonetic, middlename, alternatename');
            $row->learner = $user ? fullname($user) : (string) $row->userid;
            $row->attempts = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT attempt) FROM {scorm_attempt} WHERE scormid = :scormid AND userid = :userid",
                ['scormid' => $row->scormid, 'userid' => $row->userid]);
            $haspassed = $DB->record_exists_sql(
                "SELECT 1
                   FROM {scorm_scoes_value} v
                   JOIN {scorm_attempt} a ON a.id = v.attemptid
                   JOIN {scorm_element} e ON e.id = v.elementid
                  WHERE a.scormid = :scormid AND a.userid = :userid
                    AND e.element IN ('cmi.core.lesson_status', 'cmi.completion_status', 'cmi.success_status')
                    AND " . $cmp . " = :passed",
                ['scormid' => $row->scormid, 'userid' => $row->userid, 'passed' => 'passed']);
            $row->beststatus = get_string($haspassed ? 'scorm_status_passed' : 'scorm_status_completed', 'local_inrebus');
        }
        return [$rows, $total];
    }
}
