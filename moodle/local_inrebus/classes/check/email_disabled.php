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
use local_inrebus\local\inaz;

/**
 * Finds active users whose email is switched off (user.emailstop = 1), issues 5 and 6.
 *
 * Core email_to_user() sends nothing to a user with emailstop = 1. After the April migration the flag
 * was set for the Inaz users and never reset. Users with a placeholder address should stay off.
 * Switching the flag back is a gated, reversible rollout (rollout mode "reenable"), never a one-click fix.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class email_disabled extends base {

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'mail';
    }

    /**
     * Issues covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['5', '6'];
    }

    /**
     * Counts of active users with emailstop = 1 by auth.
     *
     * Where erp_user_update exists, Inaz users are counted as their own group (inaz_count()) and left out here.
     *
     * @param bool $placeholder True for placeholder addresses, false for real addresses.
     * @return int[] Counts keyed by auth.
     */
    private function counts(bool $placeholder): array {
        return $this->query_counts($placeholder, false);
    }

    /**
     * Number of active Inaz users (members of erp_user_update) with emailstop = 1.
     *
     * @param bool $placeholder True for placeholder addresses, false for real addresses.
     * @return int
     */
    private function inaz_count(bool $placeholder): int {
        return array_sum($this->query_counts($placeholder, true));
    }

    /**
     * Counts of active users with emailstop = 1 by auth, for Inaz members or for everybody else.
     *
     * @param bool $placeholder True for placeholder addresses, false for real addresses.
     * @param bool $inazmembers True for members of erp_user_update only.
     * @return int[] Counts keyed by auth.
     */
    private function query_counts(bool $placeholder, bool $inazmembers): array {
        global $DB;

        [$cond, $params] = placeholder_emails::sql_condition('u.email');
        $params += ['guest' => 'guest', 'nologin' => 'nologin'];
        $inaz = inaz::user_ids_sql();
        $inazsql = '';
        if ($inaz === null && $inazmembers) {
            return [];
        }
        if ($inaz !== null) {
            $inazsql = 'AND u.id ' . ($inazmembers ? 'IN' : 'NOT IN') . " ($inaz[0])";
            $params += $inaz[1];
        }
        $sql = "SELECT u.auth, COUNT(1) AS total
                  FROM {user} u
                 WHERE u.deleted = 0 AND u.suspended = 0 AND u.username <> :guest AND u.auth <> :nologin
                       AND u.emailstop = 1 $inazsql AND " . ($placeholder ? $cond : "NOT ($cond)") . "
              GROUP BY u.auth
              ORDER BY u.auth";
        $counts = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $counts[$row->auth] = (int) $row->total;
        }
        return $counts;
    }

    /**
     * Evaluate. Only counts are shown, never addresses.
     *
     * @return result
     */
    protected function evaluate(): result {
        $real = $this->counts(false);
        $placeholder = $this->counts(true);
        $inazreal = $this->inaz_count(false);
        $inazplaceholder = $this->inaz_count(true);
        $realtotal = array_sum($real) + $inazreal;
        $placeholdertotal = array_sum($placeholder) + $inazplaceholder;

        $auths = array_unique(array_merge(array_keys($real), array_keys($placeholder)));
        sort($auths);
        $table = new \html_table();
        $table->head = [get_string('mail_auth', 'local_inrebus'), get_string('dussmann_emaildisabled_real', 'local_inrebus'),
            get_string('dussmann_emaildisabled_placeholder', 'local_inrebus')];
        $table->data = [];
        foreach ($auths as $auth) {
            $table->data[] = [s($auth), $real[$auth] ?? 0, $placeholder[$auth] ?? 0];
        }
        if ($inazreal || $inazplaceholder) {
            $table->data[] = [get_string('inaz_usergroup', 'local_inrebus'), $inazreal, $inazplaceholder];
        }
        $details = '';
        if ($table->data) {
            $details .= \html_writer::table($table);
        }
        $link = \html_writer::link(new \moodle_url('/local/inrebus/rollout.php'),
            get_string('dussmann_emaildisabled_rolloutlink', 'local_inrebus'));
        $details .= \html_writer::tag('p', get_string('dussmann_emaildisabled_help', 'local_inrebus') . ' ' . $link);

        $a = (object) ['real' => $realtotal, 'placeholder' => $placeholdertotal];
        if ($realtotal > 0) {
            return new result(result::WARNING, get_string('dussmann_emaildisabled_warning', 'local_inrebus', $a), $details);
        }
        return new result(result::OK, get_string('dussmann_emaildisabled_ok', 'local_inrebus', $a), $details);
    }
}
