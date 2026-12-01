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

/**
 * Watches the scheduled task that runs the daily Inaz enrolment import (issue 6).
 *
 * The task class name comes from the inaztaskclass setting. Core stores scheduled task class names with a
 * leading backslash (\core\task\manager::get_canonical_class_name()), so the setting is normalised the same way.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inaz_sync extends base {

    /** @var int A task that has not run for longer than this is an error (a daily job plus two hours of slack). */
    private const STALE_AFTER = 26 * HOURSECS;

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'system';
    }

    /**
     * Issues covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['6'];
    }

    /**
     * Evaluate the scheduled task record.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $DB;

        $configured = trim((string) get_config('local_inrebus', 'inaztaskclass'));
        if ($configured === '') {
            return new result(result::INFO, get_string('dussmann_inaz_notset', 'local_inrebus'),
                get_string('dussmann_inaz_notset_help', 'local_inrebus'));
        }

        $classname = \core\task\manager::get_canonical_class_name($configured);
        $task = $DB->get_record('task_scheduled', ['classname' => $classname]);
        if (!$task) {
            return new result(result::ERROR, get_string('dussmann_inaz_missing', 'local_inrebus', s($classname)));
        }
        if (!empty($task->disabled)) {
            return new result(result::ERROR, get_string('dussmann_inaz_disabled', 'local_inrebus', s($classname)));
        }

        $lastrun = (int) ($task->lastruntime ?? 0);
        $a = (object) ['task' => s($classname), 'time' => $lastrun ? userdate($lastrun) : '-'];
        $details = \html_writer::alist([
            get_string('dussmann_inaz_lastrun', 'local_inrebus', $a->time),
            get_string('dussmann_inaz_schedule', 'local_inrebus', s(trim(implode(' ', [$task->minute, $task->hour, $task->day,
                $task->month, $task->dayofweek])))),
            get_string('dussmann_inaz_faildelay', 'local_inrebus', (int) ($task->faildelay ?? 0)),
        ]);

        if ($lastrun === 0) {
            return new result(result::ERROR, get_string('dussmann_inaz_neverran', 'local_inrebus', $a), $details);
        }
        if ($lastrun < time() - self::STALE_AFTER) {
            return new result(result::ERROR, get_string('dussmann_inaz_stale', 'local_inrebus', $a), $details);
        }
        if ((int) ($task->faildelay ?? 0) > 0) {
            return new result(result::WARNING, get_string('dussmann_inaz_failing', 'local_inrebus', $a), $details);
        }
        return new result(result::OK, get_string('dussmann_inaz_ok', 'local_inrebus', $a), $details);
    }
}
