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

use local_inrebus\local\mailer;

/**
 * Retries failed emails, a capped number per run so mail provider limits are respected.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class retry_emails extends \core\task\scheduled_task {

    /**
     * Name shown on the scheduled tasks page.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_retry_emails', 'local_inrebus');
    }

    /**
     * Retry the emails that are due.
     */
    public function execute(): void {
        $counts = mailer::retry_due(mailer::retry_batch());
        mtrace(get_string('mail_task_result', 'local_inrebus', (object) $counts));
    }
}
