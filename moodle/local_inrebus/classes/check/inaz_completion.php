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
use local_inrebus\local\inaz;

/**
 * Compares Inaz's view of course completion with Moodle's (issue 7). Dussmann only.
 *
 * Two comparisons, each only when its tables exist:
 * - erp_courses and erp_courses_users: per mapped course, learners Inaz counts as passed (passed = 'SI' or a
 *   completion date) with no timecompleted in course_completions, and the reverse. Counts only.
 * - the legacy mdl_scorm_scoes_track table, re-created for Inaz reporting although Moodle 4.3+ no longer writes it
 *   (progress lives in scorm_attempt and scorm_scoes_value): a WARNING if its latest timemodified is more than
 *   two days behind the latest one in scorm_scoes_value.
 *
 * This check never fixes anything.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inaz_completion extends base {

    /** @var int Cap for listed course rows. */
    private const CAP = 50;

    /** @var int The legacy table may lag the current one by this long before it is a warning. */
    private const LEGACY_LAG = 2 * DAYSECS;

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'scorm';
    }

    /**
     * Issues covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['7'];
    }

    /**
     * Evaluate both comparisons.
     *
     * @return result
     */
    protected function evaluate(): result {
        $hascompletion = inaz::completion_available();
        $times = inaz::scorm_track_times();
        if (!$hascompletion && $times === null) {
            return new result(result::INFO, get_string('inaz_completion_absent', 'local_inrebus'));
        }

        $warnings = [];
        $details = '';

        if ($hascompletion) {
            $rows = inaz::completion_mismatches();
            if ($rows) {
                $inazonly = array_sum(array_column($rows, 'inazonly'));
                $moodleonly = array_sum(array_column($rows, 'moodleonly'));
                $warnings[] = get_string('inaz_completion_mismatch', 'local_inrebus',
                    (object) ['courses' => count($rows), 'inazonly' => $inazonly, 'moodleonly' => $moodleonly]);

                $table = new \html_table();
                $table->head = [get_string('scorm_course', 'local_inrebus'), get_string('inaz_coursecode', 'local_inrebus'),
                    get_string('inaz_inazonly', 'local_inrebus'), get_string('inaz_moodleonly', 'local_inrebus')];
                $table->data = [];
                foreach (array_slice($rows, 0, self::CAP) as $row) {
                    $table->data[] = [format_string($row->coursename), s($row->coursecode), $row->inazonly, $row->moodleonly];
                }
                $details .= \html_writer::table($table);
                if (count($rows) > self::CAP) {
                    $details .= \html_writer::tag('p', s(get_string('scorm_andmore', 'local_inrebus', count($rows) - self::CAP)));
                }
            }
        }

        if ($times !== null) {
            [$old, $new] = $times;
            if ($new > 0 && $old < $new - self::LEGACY_LAG) {
                $warnings[] = get_string('inaz_completion_legacystale', 'local_inrebus', (object) [
                    'old' => $old ? userdate($old) : '-',
                    'new' => userdate($new),
                ]);
            }
            $details .= \html_writer::tag('p', get_string('inaz_completion_legacytimes', 'local_inrebus', (object) [
                'old' => $old ? userdate($old) : '-',
                'new' => $new ? userdate($new) : '-',
            ]));
        }

        if ($warnings) {
            return new result(result::WARNING, implode(' ', $warnings), $details);
        }
        return new result(result::OK, get_string('inaz_completion_ok', 'local_inrebus'), $details);
    }
}
