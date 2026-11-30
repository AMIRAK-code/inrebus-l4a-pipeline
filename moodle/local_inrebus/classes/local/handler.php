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
 * The error handler: evaluates checks and runs their fixes safely.
 *
 * Rules every caller relies on:
 *  - a fix never runs for real unless the caller asked for it (dry run is the default);
 *  - RISK_CONFIRM fixes need $confirmed = true for a real run;
 *  - every run, real or dry, is written to the fix audit log;
 *  - exceptions from a fix become a failed fix_result, never a crash.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class handler {

    /**
     * Severity of a check status, for comparisons. Higher is worse.
     *
     * @param string $status A \core\check\result status constant.
     * @return int
     */
    public static function severity(string $status): int {
        return match ($status) {
            result::CRITICAL => 5,
            result::ERROR => 4,
            result::WARNING => 3,
            result::UNKNOWN => 2,
            result::INFO => 1,
            default => 0, // OK and NA.
        };
    }

    /**
     * Evaluate every check.
     *
     * @param bool $log Also record each result in the check history.
     * @return result[] Keyed by check id.
     */
    public static function evaluate_all(bool $log = false): array {
        $results = [];
        foreach (registry::get_checks() as $check) {
            $result = $check->get_result();
            $results[$check->get_id()] = $result;
            if ($log) {
                logger::check($check->get_id(), $result);
            }
        }
        return $results;
    }

    /**
     * Run one fix of one check.
     *
     * @param string $checkid
     * @param string $fixid
     * @param bool $dryrun True to only report what would change.
     * @param bool $confirmed Required for a real run of a RISK_CONFIRM fix.
     * @param int $userid Who asked; 0 for the scheduled task.
     * @return fix_result
     */
    public static function run_fix(string $checkid, string $fixid, bool $dryrun = true, bool $confirmed = false,
            int $userid = 0): fix_result {
        $check = registry::get_check($checkid);
        if (!$check) {
            return fix_result::failure(get_string('unknowncheck', 'local_inrebus', s($checkid)));
        }
        $fixes = $check->get_fixes();
        if (!isset($fixes[$fixid])) {
            return fix_result::failure(get_string('unknownfix', 'local_inrebus', s($fixid)));
        }
        if (!$dryrun && $fixes[$fixid]->risk === fix_definition::RISK_CONFIRM && !$confirmed) {
            return fix_result::failure(get_string('fixneedsconfirm', 'local_inrebus'));
        }
        try {
            $result = $check->fix($fixid, $dryrun);
        } catch (\Throwable $e) {
            debugging('local_inrebus fix ' . $checkid . '/' . $fixid . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $result = fix_result::failure(get_string('fixfailed', 'local_inrebus', s($e->getMessage())));
        }
        logger::fix($checkid, $fixid, $dryrun, $result, $userid);
        return $result;
    }

    /**
     * Unattended handling for the scheduled task: for every check at WARNING or worse,
     * run each fix flagged autosafe. Does nothing unless the autofix setting is on.
     *
     * @param result[] $results Keyed by check id, as returned by evaluate_all().
     * @return fix_result[] Keyed by "checkid/fixid".
     */
    public static function auto_handle(array $results): array {
        if (!get_config('local_inrebus', 'autofix')) {
            return [];
        }
        $done = [];
        foreach ($results as $checkid => $result) {
            if (self::severity($result->get_status()) < self::severity(result::WARNING)) {
                continue;
            }
            $check = registry::get_check($checkid);
            if (!$check) {
                continue;
            }
            foreach ($check->get_fixes() as $fix) {
                if ($fix->autosafe) {
                    $done[$checkid . '/' . $fix->id] = self::run_fix($checkid, $fix->id, false, true, 0);
                }
            }
        }
        return $done;
    }
}
