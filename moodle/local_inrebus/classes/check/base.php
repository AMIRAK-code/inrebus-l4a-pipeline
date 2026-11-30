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
use local_inrebus\local\fix_definition;
use local_inrebus\local\fix_result;

/**
 * Base class for every local_inrebus health check (the error checker).
 *
 * A check only reads. Anything that changes data lives in fix(), which the
 * handler calls after a dry run and, for risky fixes, a confirmation.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\check\check {

    /**
     * Constructor: every check belongs to this plugin.
     */
    public function __construct() {
        $this->set_component('local_inrebus');
    }

    /**
     * Never lets a check crash the status page: any exception becomes an UNKNOWN result.
     *
     * @return result
     */
    final public function get_result(): result {
        try {
            return $this->evaluate();
        } catch (\Throwable $e) {
            debugging('local_inrebus check ' . $this->get_id() . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return new result(result::UNKNOWN,
                get_string('checkfailed', 'local_inrebus', s($e->getMessage())));
        }
    }

    /**
     * Work out the result. May throw; get_result() turns exceptions into UNKNOWN.
     *
     * @return result
     */
    abstract protected function evaluate(): result;

    /**
     * Which area of the project this check belongs to, for grouping on the dashboard.
     *
     * One of: system, mail, welcome, rollout, certs, scorm, desk.
     *
     * @return string
     */
    abstract public function get_area(): string;

    /**
     * Which reported issues (1-7, or 'S3' for the import stage) this check covers.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return [];
    }

    /**
     * Fixes the handler may run for this check, keyed by fix id.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [];
    }

    /**
     * Run one fix. Must honour $dryrun (change nothing, report what would change),
     * be idempotent, and return a fix_result rather than throw for expected failures.
     *
     * @param string $fixid A key of get_fixes().
     * @param bool $dryrun True to only report what would change.
     * @return fix_result
     */
    public function fix(string $fixid, bool $dryrun): fix_result {
        throw new \coding_exception('Check ' . $this->get_id() . ' has no fix ' . $fixid);
    }

    /**
     * Links the system status page to this check on the plugin dashboard.
     *
     * @return \action_link|null
     */
    public function get_action_link(): ?\action_link {
        return new \action_link(
            new \moodle_url('/local/inrebus/index.php', [], 'check-' . $this->get_id()),
            get_string('opendashboard', 'local_inrebus'));
    }
}
