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

namespace local_inrebus\observer;

use local_inrebus\local\mailer;

/**
 * Records emails that Moodle failed to send.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mail {

    /**
     * Handles \core\event\email_failed, triggered inside email_to_user() (lib/moodlelib.php).
     *
     * Failures of emails this plugin sends itself are not recorded again: the error text is handed
     * to the mailer, which stores it on its own row.
     *
     * @param \core\event\email_failed $event
     */
    public static function email_failed(\core\event\email_failed $event): void {
        try {
            $other = $event->other;
            $errorinfo = (string) ($other['errorinfo'] ?? '');
            if (mailer::$sending) {
                mailer::$lasterror = $errorinfo;
                return;
            }
            if (mailer::claim_own_failure((int) $event->relateduserid, (string) ($other['subject'] ?? ''), $errorinfo)) {
                // Event queued by core until an outer observer returned: the row already exists.
                return;
            }
            mailer::record_core_failure((int) $event->relateduserid, (string) ($other['subject'] ?? ''),
                (string) ($other['message'] ?? ''), $errorinfo);
        } catch (\Throwable $e) {
            debugging('local_inrebus could not record a failed email: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
