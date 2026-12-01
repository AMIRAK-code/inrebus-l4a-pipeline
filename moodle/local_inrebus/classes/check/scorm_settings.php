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
 * SCORM attempt and grading settings that can make a finished course look unfinished (issue 7).
 *
 * Conclusion from the Moodle 5.2 source (course "Pensa all'ambiente", reopened SCORM shows incomplete):
 *
 * 1. Completion rules cannot go backwards on their own. mod/scorm/classes/completion/custom_completion.php
 *    get_state() reads every attempt of the user (no attempt filter): completionstatusrequired,
 *    completionscorerequired and completionstatusallscos are all "any attempt" tests, so a later blank
 *    attempt does not remove a status written by an earlier one. The one rule trap is a status mismatch:
 *    "Passed" (2) only accepts the value passed, "Completed" (4) only accepts completed, 6 accepts both.
 *    A SCORM 1.2 package that reports passed never satisfies a "Completed" rule. That makes the activity
 *    never complete, which is a different failure from losing it (reported by this check as a reason).
 * 2. completion_info::update_state() (lib/completionlib.php) ignores the state hint for automatic
 *    completion and recomputes from the rules, so scorm_update_grades() (mod/scorm/lib.php) followed by
 *    scorm_set_completion() is a true recalculation. Core only calls it from scorm_insert_track()
 *    (mod/scorm/locallib.php) when a status completed/passed or a score is written, and after an
 *    attempt is deleted. Nothing recalculates when settings change.
 * 3. forcenewattempt = 2 (Always): scorm_check_mode() (mod/scorm/lib.php) increments the attempt on every
 *    entry, forces normal mode and has no maxattempt test. An unfinished attempt never resumes, and a
 *    finished one is replaced by a blank attempt, so the player and the TOC (scorm_get_toc_object in
 *    mod/scorm/locallib.php, which reads the last attempt) show not completed. This is the main suspect.
 * 4. forcenewattempt = 1 starts a new attempt after a finished one (scorm_print_launch, scorm_simple_play
 *    in mod/scorm/locallib.php; scorm_check_mode). Unfinished attempts resume. By itself it is harmless
 *    to completion, but combined with grading by first attempt or average it moves the grade.
 * 5. scorm_grade_user() (mod/scorm/locallib.php) by whatgrade: 0 highest is stable; 3 "Last completed
 *    attempt" uses scorm_get_last_completed_attempt() and ignores blank attempts, so it is stable too;
 *    2 first attempt ignores later finished attempts; 1 average divides by scorm_get_attempt_count() and
 *    sums every attempt up to the last, so each blank attempt drags it down. When the activity completes
 *    on the grade (course_modules.completiongradeitemnumber), a grade that falls can undo completion.
 * 6. What the settings cannot explain is the package itself: cmi.core.exit = suspend with
 *    lesson_status incomplete, or a package that writes incomplete over a finished status when relaunched.
 *    When no activity is flagged, the OK result lists these as the remaining causes.
 *
 * The check is read only. The fix applysafe changes forcenewattempt and whatgrade of flagged activities only.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scorm_settings extends base {

    /** @var int Cap for listed rows and for fix work. */
    private const CAP = 50;

    #[\Override]
    public function get_area(): string {
        return 'scorm';
    }

    #[\Override]
    public function get_issues(): array {
        return ['7'];
    }

    #[\Override]
    public function get_fixes(): array {
        return [
            'applysafe' => new fix_definition(
                'applysafe',
                get_string('scorm_fix_applysafe', 'local_inrebus'),
                get_string('scorm_fix_applysafe_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM,
                false
            ),
        ];
    }

    #[\Override]
    protected function evaluate(): result {
        [$rows, $total] = $this->find_flagged(self::CAP);
        if ($total === 0) {
            return new result(result::OK, get_string('scorm_settings_ok', 'local_inrebus'));
        }

        $table = new \html_table();
        $table->head = [
            get_string('scorm_course', 'local_inrebus'),
            get_string('scorm_activity', 'local_inrebus'),
            get_string('scorm_current', 'local_inrebus'),
            get_string('scorm_why', 'local_inrebus'),
        ];
        foreach ($rows as $row) {
            $why = '';
            foreach ($row->reasons as $reason) {
                $why .= \html_writer::tag('li', s($reason));
            }
            $context = \context_course::instance($row->course);
            $table->data[] = [
                format_string($row->coursename, true, ['context' => $context]),
                format_string($row->name, true, ['context' => $context]),
                s($this->describe_values($row)),
                \html_writer::tag('ul', $why),
            ];
        }
        $details = \html_writer::table($table);
        if ($total > count($rows)) {
            $details .= \html_writer::tag('p', s(get_string('scorm_andmore', 'local_inrebus', $total - count($rows))));
        }
        return new result(result::WARNING,
            get_string('scorm_settings_warning', 'local_inrebus', $total), $details);
    }

    #[\Override]
    public function fix(string $fixid, bool $dryrun): fix_result {
        global $CFG, $DB;

        if ($fixid !== 'applysafe') {
            return parent::fix($fixid, $dryrun);
        }
        require_once($CFG->dirroot . '/mod/scorm/lib.php');
        require_once($CFG->dirroot . '/mod/scorm/locallib.php');

        $safefn = $this->safe_value('scormsafeforcenewattempt', [0, 1, 2]);
        $safewg = $this->safe_value('scormsafewhatgrade', [0, 1, 2, 3]);

        \core_php_time_limit::raise();
        [$rows] = $this->find_flagged(self::CAP, true, $safefn, $safewg);
        $lines = [];
        $changed = 0;
        foreach ($rows as $row) {
            $a = (object) [
                'course' => $this->plain($row->coursename, (int) $row->course),
                'activity' => $this->plain($row->name, (int) $row->course),
                'oldfn' => $this->forcenew_label((int) $row->forcenewattempt),
                'newfn' => $this->forcenew_label($safefn),
                'oldwg' => $this->whatgrade_label((int) $row->whatgrade),
                'newwg' => $this->whatgrade_label($safewg),
            ];
            if ($dryrun) {
                $lines[] = get_string('scorm_fix_applysafe_line', 'local_inrebus', $a);
                $changed++;
                continue;
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $DB->update_record('scorm', (object) [
                    'id' => $row->id,
                    'forcenewattempt' => $safefn,
                    'whatgrade' => $safewg,
                    'timemodified' => time(),
                ]);
                // Core refresh: regrade every user of the instance and recalculate completion
                // (scorm_update_grades -> scorm_set_completion -> completion_info::update_state).
                $scorm = $DB->get_record('scorm', ['id' => $row->id], '*', MUST_EXIST);
                scorm_update_grades($scorm);
                $cm = get_coursemodule_from_instance('scorm', $row->id, $row->course, false, MUST_EXIST);
                \core\event\course_module_updated::create_from_cm($cm)->trigger();
                $transaction->allow_commit();
                rebuild_course_cache((int) $row->course, true);
                $lines[] = get_string('scorm_fix_applysafe_line', 'local_inrebus', $a);
                $changed++;
            } catch (\Throwable $e) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $ignored) {
                    // Rollback rethrows the exception; the error is recorded below.
                }
                debugging('local_inrebus scorm applysafe failed for scorm ' . $row->id . ': ' . $e->getMessage(),
                    DEBUG_DEVELOPER);
                $a->error = $e->getMessage();
                $lines[] = get_string('scorm_fix_applysafe_error', 'local_inrebus', $a);
            }
        }
        if (!$lines) {
            return fix_result::success(get_string('scorm_fix_applysafe_none', 'local_inrebus'), 0);
        }
        $key = $dryrun ? 'scorm_fix_applysafe_dry' : 'scorm_fix_applysafe_done';
        return fix_result::success(get_string($key, 'local_inrebus', $changed), $changed, $lines);
    }

    /**
     * Visible SCORM activities with risky settings.
     *
     * @param int $limit Maximum rows to return (the total is always complete).
     * @param bool $fixableonly Keep only activities the fix can change (settings reasons, not rule mismatches).
     * @param int|null $safefn With $fixableonly: skip activities already holding these safe values.
     * @param int|null $safewg See $safefn.
     * @return array [object[] rows with ->reasons, int total]
     */
    private function find_flagged(int $limit, bool $fixableonly = false, ?int $safefn = null,
            ?int $safewg = null): array {
        global $CFG, $DB;

        require_once($CFG->libdir . '/completionlib.php');

        $sql = "SELECT s.id, s.name, s.course, s.forcenewattempt, s.whatgrade, s.maxattempt,
                       s.completionstatusrequired, cm.completion, cm.completiongradeitemnumber,
                       c.fullname AS coursename
                  FROM {scorm} s
                  JOIN {course_modules} cm ON cm.instance = s.id AND cm.course = s.course
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {course} c ON c.id = s.course
                 WHERE cm.visible = 1 AND cm.deletioninprogress = 0
                   AND (s.forcenewattempt > 0 OR s.whatgrade IN (1, 2) OR s.completionstatusrequired IN (2, 4))
              ORDER BY s.id";
        $rs = $DB->get_recordset_sql($sql, ['modname' => 'scorm']);
        $rows = [];
        $total = 0;
        foreach ($rs as $row) {
            $fixable = false;
            $row->reasons = $this->reasons($row, $fixable);
            if (!$row->reasons || ($fixableonly && !$fixable)) {
                continue;
            }
            if ($fixableonly && $safefn !== null && (int) $row->forcenewattempt === $safefn
                    && (int) $row->whatgrade === $safewg) {
                continue;
            }
            $total++;
            if (count($rows) < $limit) {
                $rows[] = $row;
            }
        }
        $rs->close();
        return [$rows, $total];
    }

    /**
     * Why an activity is flagged.
     *
     * @param \stdClass $row Row from find_flagged().
     * @param bool $fixable Set to true when a setting reason (not only a rule mismatch) applies.
     * @return string[] Plain-text reasons, empty when the activity is fine.
     */
    private function reasons(\stdClass $row, bool &$fixable): array {
        global $DB;

        $fn = (int) $row->forcenewattempt;
        $wg = (int) $row->whatgrade;
        // With a maximum of one attempt only Always can still create more (scorm_check_mode has no limit test).
        $multi = ((int) $row->maxattempt !== 1) || $fn === 2;
        $reasons = [];
        if ($fn === 2) {
            $reasons[] = get_string('scorm_reason_always', 'local_inrebus');
        }
        if ($fn === 1 && in_array($wg, [1, 2], true)) {
            $reasons[] = get_string('scorm_reason_forcegrade', 'local_inrebus');
        }
        if ($wg === 2 && $multi) {
            $reasons[] = get_string('scorm_reason_first', 'local_inrebus');
        }
        if ($wg === 1 && $multi) {
            $reasons[] = get_string('scorm_reason_average', 'local_inrebus');
        }
        $fixable = !empty($reasons);
        if ($fixable && (int) $row->completion === COMPLETION_TRACKING_AUTOMATIC && $row->completiongradeitemnumber !== null
                && ($wg === 1 || $wg === 2)) {
            $reasons[] = get_string('scorm_reason_gradecompletion', 'local_inrebus');
        }

        // Status rule that the reported status can never satisfy (custom_completion::get_state).
        $required = (int) $row->completionstatusrequired;
        if (in_array($required, [2, 4], true)) {
            $other = $required === 2 ? 'completed' : 'passed';
            $wanted = $required === 2 ? 'passed' : 'completed';
            $sql = "SELECT 1
                      FROM {scorm_scoes_value} v
                      JOIN {scorm_attempt} a ON a.id = v.attemptid
                      JOIN {scorm_element} e ON e.id = v.elementid
                     WHERE a.scormid = :scormid
                       AND e.element IN ('cmi.core.lesson_status', 'cmi.completion_status', 'cmi.success_status')
                       AND " . $DB->sql_compare_text('v.value') . " = " . $DB->sql_compare_text(':val');
            if ($DB->record_exists_sql($sql, ['scormid' => $row->id, 'val' => $other]) &&
                    !$DB->record_exists_sql($sql, ['scormid' => $row->id, 'val' => $wanted])) {
                $reasons[] = get_string('scorm_reason_statusmismatch', 'local_inrebus',
                    (object) ['required' => $wanted, 'reported' => $other]);
            }
        }
        return $reasons;
    }

    /**
     * Current values as one line.
     *
     * @param \stdClass $row
     * @return string
     */
    private function describe_values(\stdClass $row): string {
        $max = (int) $row->maxattempt === 0 ? get_string('scorm_unlimited', 'local_inrebus') : (int) $row->maxattempt;
        return get_string('scorm_current_values', 'local_inrebus', (object) [
            'forcenewattempt' => $this->forcenew_label((int) $row->forcenewattempt),
            'whatgrade' => $this->whatgrade_label((int) $row->whatgrade),
            'maxattempt' => $max,
        ]);
    }

    /**
     * Label of a forcenewattempt value (mod_scorm strings).
     *
     * @param int $value
     * @return string
     */
    private function forcenew_label(int $value): string {
        return match ($value) {
            1 => get_string('forceattemptoncomplete', 'scorm'),
            2 => get_string('forceattemptalways', 'scorm'),
            default => get_string('no'),
        };
    }

    /**
     * Label of a whatgrade value (mod_scorm strings).
     *
     * @param int $value
     * @return string
     */
    private function whatgrade_label(int $value): string {
        return match ($value) {
            1 => get_string('averageattempt', 'scorm'),
            2 => get_string('firstattempt', 'scorm'),
            3 => get_string('lastattempt', 'scorm'),
            default => get_string('highestattempt', 'scorm'),
        };
    }

    /**
     * A plugin setting limited to the allowed values, 0 when unset or invalid.
     *
     * @param string $name Setting name.
     * @param int[] $allowed
     * @return int
     */
    private function safe_value(string $name, array $allowed): int {
        $value = get_config('local_inrebus', $name);
        return ($value !== false && in_array((int) $value, $allowed, true)) ? (int) $value : 0;
    }

    /**
     * Plain-text course or activity name.
     *
     * @param string $name
     * @param int $courseid
     * @return string
     */
    private function plain(string $name, int $courseid): string {
        return strip_tags(format_string($name, true,
            ['context' => \context_course::instance($courseid), 'escape' => false]));
    }
}
