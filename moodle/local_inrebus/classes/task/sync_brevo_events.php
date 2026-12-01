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

namespace local_inrebus\task;

use local_inrebus\local\brevo;

/**
 * Pulls recent delivery events from the Brevo API (a safety net next to the webhook).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_brevo_events extends \core\task\scheduled_task {

    /**
     * Name shown on the scheduled tasks page.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_sync_brevo_events', 'local_inrebus');
    }

    /**
     * Fetch and store the events of the last two hours.
     */
    public function execute(): void {
        if (!brevo::configured()) {
            mtrace(get_string('brevo_task_notconfigured', 'local_inrebus'));
            return;
        }
        try {
            $counts = brevo::sync(2 * HOURSECS);
            mtrace(get_string('brevo_task_result', 'local_inrebus', (object) $counts));
        } catch (\Throwable $e) {
            mtrace(get_string('brevo_task_failed', 'local_inrebus', $e->getMessage()));
        }
    }
}
