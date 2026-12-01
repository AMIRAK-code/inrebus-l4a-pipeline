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
 * Watches the daily Inaz enrolment import (issue 6).
 *
 * When Dussmann's erp_file_log table exists the check reads it: an ERROR if no import file was logged in the last
 * 26 hours, a WARNING if the latest file's result is not in the inazokresults setting (default OK). The last five
 * files and the last ten rows of aux_log_task are listed. The scheduled task named in inaztaskclass stays an extra
 * signal, and the worst of the two results wins.
 *
 * The task class name comes from the inaztaskclass setting. Core stores scheduled task class names with a
 * leading backslash (\core\task\manager::get_canonical_class_name()), so the setting is normalised the same way.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inaz_sync extends base {

    /** @var int A task or file that is older than this is an error (a daily job plus two hours of slack). */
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
     * Evaluate the import file log (when it exists) and the scheduled task (when configured).
     *
     * @return result
     */
    protected function evaluate(): result {
        if (!inaz::available('erp_file_log')) {
            return $this->evaluate_task();
        }

        $filesresult = $this->evaluate_files();
        if (trim((string) get_config('local_inrebus', 'inaztaskclass')) === '') {
            return $filesresult;
        }
        $taskresult = $this->evaluate_task();
        $rank = [result::ERROR => 4, result::WARNING => 3, result::UNKNOWN => 2, result::OK => 1];
        $worst = ($rank[$taskresult->get_status()] ?? 0) > ($rank[$filesresult->get_status()] ?? 0)
            ? $taskresult : $filesresult;
        return new result($worst->get_status(), $worst->get_summary() . ' ' . $taskresult->get_summary(),
            $filesresult->get_details() . $taskresult->get_details());
    }

    /**
     * Results that count as a good import, from the inazokresults setting (comma or line list, default OK).
     *
     * @return string[] Lower-case values.
     */
    private function ok_results(): array {
        $setting = trim((string) get_config('local_inrebus', 'inazokresults'));
        $values = preg_split('/[\r\n,]+/', $setting === '' ? 'OK' : $setting, -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique(array_map(
            static fn(string $v): string => \core_text::strtolower(trim($v)), $values)));
    }

    /**
     * Evaluate erp_file_log and show the recent files and task log rows.
     *
     * @return result
     */
    private function evaluate_files(): result {
        $files = inaz::last_files(5);

        $details = '';
        if ($files) {
            $table = new \html_table();
            $table->head = [get_string('inaz_filedate', 'local_inrebus'), get_string('inaz_filename', 'local_inrebus'),
                get_string('inaz_fileresult', 'local_inrebus'), get_string('inaz_fileinfo', 'local_inrebus')];
            $table->data = [];
            foreach ($files as $file) {
                $table->data[] = [$file->filedate ? userdate($file->filedate) : '-', s($file->filename), s($file->result),
                    s($file->fileinfo)];
            }
            $details .= \html_writer::tag('h4', get_string('inaz_lastfiles', 'local_inrebus')) . \html_writer::table($table);
        }
        $messages = inaz::recent_task_messages(10);
        if ($messages) {
            $table = new \html_table();
            $table->head = [get_string('inaz_filedate', 'local_inrebus'), get_string('inaz_tasklogtask', 'local_inrebus'),
                get_string('inaz_tasklogmessage', 'local_inrebus')];
            $table->data = [];
            foreach ($messages as $message) {
                $table->data[] = [$message->date ? userdate($message->date) : '-', s($message->task), s($message->message)];
            }
            $details .= \html_writer::tag('h4', get_string('inaz_tasklog', 'local_inrebus')) . \html_writer::table($table);
        }

        $latest = $files ? $files[0] : null;
        if (!$latest || $latest->filedate < time() - self::STALE_AFTER) {
            $a = $latest ? userdate($latest->filedate) : '-';
            return new result(result::ERROR, get_string('inaz_files_stale', 'local_inrebus', $a), $details);
        }
        $a = (object) ['date' => userdate($latest->filedate), 'name' => s($latest->filename), 'result' => s($latest->result)];
        if (!in_array(\core_text::strtolower(trim($latest->result)), $this->ok_results(), true)) {
            return new result(result::WARNING, get_string('inaz_files_badresult', 'local_inrebus', $a), $details);
        }
        return new result(result::OK, get_string('inaz_files_ok', 'local_inrebus', $a), $details);
    }

    /**
     * Evaluate the scheduled task record.
     *
     * @return result
     */
    private function evaluate_task(): result {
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
