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

/**
 * Test fixture: a scheduled task that cannot be constructed.
 *
 * The task_failures fix builds the task from its database row, so a row pointing at this class makes
 * the fix throw, which lets the tests prove the handler turns exceptions into failed results.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fixture_throwing extends \core\task\scheduled_task {

    /**
     * Always throws.
     */
    public function __construct() {
        throw new \RuntimeException('fixture cannot be constructed');
    }

    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return 'fixture';
    }

    /**
     * Does nothing.
     *
     * @return void
     */
    public function execute() {
    }
}
