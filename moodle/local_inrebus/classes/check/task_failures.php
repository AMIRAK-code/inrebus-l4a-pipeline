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
use core\task\manager;
use local_inrebus\local\fix_definition;
use local_inrebus\local\fix_result;

/**
 * Scheduled and ad hoc tasks that are failing and being delayed.
 *
 * Covers the tasks that send password emails and other messages, and this plugin's own tasks.
 * A failing task has task_scheduled.faildelay or task_adhoc.faildelay above zero.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class task_failures extends base {

    /** @var string[] Core scheduled tasks about messaging and email (without leading backslash). */
    public const CORE_TASKS = [
        'core\task\send_new_user_passwords_task',
        'core\task\send_failed_login_notifications_task',
        'core\task\messaging_cleanup_task',
        'core\task\badges_message_task',
    ];

    /** @var string Class name prefix of this plugin's tasks (without leading backslash). */
    public const OWN_PREFIX = 'local_inrebus\\';

    /** @var int Most rows shown in the details. */
    private const MAXROWS = 50;

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'system';
    }

    /**
     * Issues covered: login emails, Dussmann login email, rollout.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['3', '5', '6'];
    }

    /**
     * The fix: clear the fail delay of the failing scheduled tasks.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'clearfaildelay' => new fix_definition('clearfaildelay',
                get_string('system_fix_clearfaildelay', 'local_inrebus'),
                get_string('system_fix_clearfaildelay_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, false),
        ];
    }

    /**
     * Whether a scheduled task class is one this check watches.
     *
     * @param string $classname
     * @return bool
     */
    public static function is_watched_scheduled(string $classname): bool {
        $name = ltrim($classname, '\\');
        return in_array($name, self::CORE_TASKS, true)
            || str_starts_with($name, 'message_')
            || str_starts_with($name, self::OWN_PREFIX);
    }

    /**
     * Failing watched tasks (read only).
     *
     * @return array ['scheduled' => stdClass[], 'adhoc' => stdClass[]] rows with id, classname, faildelay, nextruntime
     */
    public static function find_failing(): array {
        global $DB;

        $scheduled = [];
        $rows = $DB->get_records_select('task_scheduled', 'faildelay > 0', null, 'classname',
            'id, classname, faildelay, nextruntime');
        foreach ($rows as $row) {
            if (self::is_watched_scheduled($row->classname)) {
                $scheduled[] = $row;
            }
        }

        $adhoc = [];
        // Capped read: a runaway queue must not make the check slow.
        $rows = $DB->get_records_select('task_adhoc', 'faildelay > 0', null, 'id',
            'id, classname, faildelay, nextruntime', 0, 1000);
        foreach ($rows as $row) {
            if (str_starts_with(ltrim($row->classname, '\\'), self::OWN_PREFIX)) {
                $adhoc[] = $row;
            }
        }
        return ['scheduled' => $scheduled, 'adhoc' => $adhoc];
    }

    /**
     * Work out the result.
     *
     * @return result
     */
    protected function evaluate(): result {
        $failing = self::find_failing();
        $rows = [];
        $worst = 0;
        $passwordtask = false;
        foreach (['scheduled', 'adhoc'] as $type) {
            foreach ($failing[$type] as $row) {
                $rows[] = [$type, $row];
                $worst = max($worst, (int) $row->faildelay);
                if ($type === 'scheduled' && ltrim($row->classname, '\\') === 'core\task\send_new_user_passwords_task') {
                    $passwordtask = true;
                }
            }
        }
        $count = count($rows);
        if ($count === 0) {
            return new result(result::OK, get_string('system_tasks_none', 'local_inrebus'));
        }

        $table = new \html_table();
        $table->head = [
            get_string('system_task_name', 'local_inrebus'),
            get_string('system_task_type', 'local_inrebus'),
            get_string('system_task_faildelay', 'local_inrebus'),
            get_string('system_task_nextrun', 'local_inrebus'),
        ];
        $table->data = [];
        foreach (array_slice($rows, 0, self::MAXROWS) as [$type, $row]) {
            $table->data[] = [
                s(ltrim($row->classname, '\\')),
                get_string('system_task_type_' . $type, 'local_inrebus'),
                format_time((int) $row->faildelay),
                userdate((int) $row->nextruntime),
            ];
        }
        $details = \html_writer::table($table);
        if ($count > self::MAXROWS) {
            $details .= \html_writer::tag('p', get_string('system_and_more', 'local_inrebus', $count - self::MAXROWS));
        }

        // Password emails go out through one task, and a long delay means mail has been stuck for hours.
        $status = ($passwordtask || $worst >= HOURSECS) ? result::ERROR : result::WARNING;
        return new result($status, get_string('system_tasks_failing', 'local_inrebus', $count), $details);
    }

    /**
     * Run the fix.
     *
     * @param string $fixid
     * @param bool $dryrun
     * @return fix_result
     */
    public function fix(string $fixid, bool $dryrun): fix_result {
        global $DB;

        if ($fixid !== 'clearfaildelay') {
            return parent::fix($fixid, $dryrun);
        }

        $failing = self::find_failing();
        $lines = [];
        $cleared = 0;
        foreach ($failing['scheduled'] as $row) {
            $name = ltrim($row->classname, '\\');
            if ($dryrun) {
                $lines[] = $name . ' (' . format_time((int) $row->faildelay) . ')';
                $cleared++;
                continue;
            }
            // Re-read so a task that recovered since the check is left alone.
            $fresh = $DB->get_record('task_scheduled', ['id' => $row->id]);
            if (!$fresh || (int) $fresh->faildelay <= 0) {
                continue;
            }
            $task = manager::scheduled_task_from_record($fresh);
            if (!$task) {
                $lines[] = $name . ': ' . get_string('system_task_notloadable', 'local_inrebus');
                continue;
            }
            manager::clear_fail_delay($task); // Core: lib/classes/task/manager.php.
            $lines[] = $name;
            $cleared++;
        }
        if (!empty($failing['adhoc'])) {
            $lines[] = get_string('system_fix_clearfaildelay_adhoc', 'local_inrebus', count($failing['adhoc']));
        }
        if ($cleared === 0) {
            return fix_result::success(get_string('system_fix_clearfaildelay_none', 'local_inrebus'), 0, $lines);
        }
        $key = $dryrun ? 'system_fix_clearfaildelay_dry' : 'system_fix_clearfaildelay_done';
        return fix_result::success(get_string($key, 'local_inrebus', $cleared), $cleared, $lines);
    }
}
