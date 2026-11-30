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

namespace local_inrebus\local;

use core\check\result;

/**
 * Writes the check history and the fix audit trail.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class logger {

    /** @var int Check history older than this is pruned by the scheduled task. */
    public const CHECKLOG_KEEP = 30 * DAYSECS;

    /**
     * Record one check result.
     *
     * @param string $checkid
     * @param result $result
     * @return void
     */
    public static function check(string $checkid, result $result): void {
        global $DB;
        $DB->insert_record('local_inrebus_checklog', (object) [
            'checkid' => $checkid,
            'status' => $result->get_status(),
            'summary' => shorten_text(strip_tags($result->get_summary()), 1000),
            'timecreated' => time(),
        ]);
    }

    /**
     * The most recently recorded status of a check, or null if it never ran.
     *
     * @param string $checkid
     * @return string|null A \core\check\result status constant.
     */
    public static function previous_status(string $checkid): ?string {
        global $DB;
        $rows = $DB->get_records('local_inrebus_checklog', ['checkid' => $checkid],
            'timecreated DESC, id DESC', 'id, status', 0, 1);
        $row = reset($rows);
        return $row ? $row->status : null;
    }

    /**
     * Record one fix run or dry run.
     *
     * @param string $checkid
     * @param string $fixid
     * @param bool $dryrun
     * @param fix_result $result
     * @param int $userid Who ran it; 0 for the scheduled task.
     * @return void
     */
    public static function fix(string $checkid, string $fixid, bool $dryrun, fix_result $result, int $userid): void {
        global $DB;
        $DB->insert_record('local_inrebus_fixlog', (object) [
            'checkid' => $checkid,
            'fixid' => $fixid,
            'userid' => $userid,
            'dryrun' => $dryrun ? 1 : 0,
            'success' => $result->success ? 1 : 0,
            'affected' => $result->affected,
            'message' => shorten_text($result->message, 1000),
            'timecreated' => time(),
        ]);
    }

    /**
     * Delete check history older than CHECKLOG_KEEP.
     *
     * @return void
     */
    public static function prune(): void {
        global $DB;
        $DB->delete_records_select('local_inrebus_checklog', 'timecreated < ?', [time() - self::CHECKLOG_KEEP]);
    }
}
