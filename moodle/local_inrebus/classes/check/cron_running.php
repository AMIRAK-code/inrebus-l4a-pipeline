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
 * Time since cron last started.
 *
 * Password emails, email retries, rollouts and every other task of this plugin depend on cron.
 * Reuses the data and the expected-frequency setting of core's tool_task cron check
 * (admin/tool/task/classes/check/cronrunning.php: config tool_task/lastcronstart, $CFG->expectedcronfrequency).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cron_running extends base {

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'system';
    }

    /**
     * Everything depends on cron.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['1', '2', '3', '4', '5', '6', '7', 'S3'];
    }

    /**
     * Work out the result.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG;

        $lastcron = (int) get_config('tool_task', 'lastcronstart');
        $expected = (int) ($CFG->expectedcronfrequency ?? MINSECS);
        $expectedtext = format_time($expected);

        if (empty($lastcron)) {
            return new result(result::ERROR, get_string('system_cron_never', 'local_inrebus'),
                get_string('system_cron_details_never', 'local_inrebus', $expectedtext));
        }

        $delta = time() - $lastcron;
        $a = (object) [
            'actual' => format_time($delta),
            'expected' => $expectedtext,
            'when' => userdate($lastcron),
        ];
        $details = get_string('system_cron_details', 'local_inrebus', $a);

        if ($delta > HOURSECS) {
            return new result(result::ERROR, get_string('system_cron_late', 'local_inrebus', $a), $details);
        }
        // Same threshold as core: a minute of slack over the expected frequency.
        if ($delta > $expected + MINSECS) {
            return new result(result::WARNING, get_string('system_cron_slow', 'local_inrebus', $a), $details);
        }
        return new result(result::OK, get_string('system_cron_ok', 'local_inrebus', $a), $details);
    }
}
