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

use local_inrebus\local\rollout_manager;

/**
 * Sends rollout pilots and approved batches, one rollout at a time (issue 6).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_rollouts extends \core\task\scheduled_task {

    /**
     * Task name shown to administrators.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_process_rollouts', 'local_inrebus');
    }

    /**
     * Process every rollout in the pilot or approved state; one failing rollout never stops the others.
     */
    public function execute() {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal([rollout_manager::PILOT, rollout_manager::APPROVED], SQL_PARAMS_NAMED);
        $rollouts = $DB->get_records_select('local_inrebus_rollout', "status $insql", $params, 'id ASC', 'id, name');
        foreach ($rollouts as $rollout) {
            try {
                $count = rollout_manager::process((int) $rollout->id);
                mtrace('local_inrebus rollout ' . $rollout->id . ': ' . $count . ' invitation(s) attempted');
            } catch (\Throwable $e) {
                mtrace('local_inrebus rollout ' . $rollout->id . ' failed: ' . $e->getMessage());
                debugging('local_inrebus rollout ' . $rollout->id . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }
}
