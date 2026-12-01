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
use local_inrebus\local\mailer;

/**
 * Lists users whom Moodle no longer emails because too many emails to them bounced.
 *
 * Past the bounce threshold, email_to_user() (lib/moodlelib.php) refuses to send to the user
 * until the bounce count is reset, so password and welcome emails silently stop.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bounce_threshold extends base {

    /** @var int Most rows listed in the details. */
    private const LISTMAX = 50;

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
        return ['3'];
    }

    /**
     * Users who are over the bounce threshold.
     *
     * @return \stdClass[] id, email and the name fields.
     */
    private function users_over_threshold(): array {
        global $CFG, $DB;

        $min = empty($CFG->minbounces) ? 10 : (int) $CFG->minbounces;
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $rs = $DB->get_recordset_sql("SELECT u.id, u.email, $namefields, p.value AS bounces
                                        FROM {user_preferences} p
                                        JOIN {user} u ON u.id = p.userid
                                       WHERE p.name = :name AND u.deleted = 0
                                    ORDER BY u.id", ['name' => 'email_bounce_count']);
        $users = [];
        foreach ($rs as $user) {
            if ((int) $user->bounces < $min) {
                continue;
            }
            try {
                if (over_bounce_threshold($user)) {
                    $users[] = $user;
                }
            } catch (\DivisionByZeroError $e) {
                // Core divides by the send count, which is missing or zero until a count was reset:
                // email_to_user() fails for this user too, so list them.
                $users[] = $user;
                continue;
            } catch (\Throwable $e) {
                debugging('local_inrebus bounce check skipped user ' . $user->id . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $rs->close();
        return $users;
    }

    /**
     * Evaluate the bounce counts.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG;

        if (empty($CFG->handlebounces)) {
            return new result(result::NA, get_string('mail_bounce_off', 'local_inrebus'));
        }
        $users = $this->users_over_threshold();
        if (!$users) {
            return new result(result::OK, get_string('mail_bounce_none', 'local_inrebus'));
        }

        $table = new \html_table();
        $table->head = [get_string('mail_fullname', 'local_inrebus'), get_string('email'),
            get_string('mail_bounces', 'local_inrebus')];
        $table->data = [];
        foreach (array_slice($users, 0, self::LISTMAX) as $user) {
            $table->data[] = [s(fullname($user)), s($user->email), (int) $user->bounces];
        }
        $details = \html_writer::table($table);
        if (count($users) > self::LISTMAX) {
            $details .= \html_writer::tag('p', get_string('mail_andmore', 'local_inrebus', count($users) - self::LISTMAX));
        }
        $details .= \html_writer::tag('p', get_string('mail_bounce_help', 'local_inrebus'));
        return new result(result::WARNING, get_string('mail_bounce_some', 'local_inrebus', count($users)), $details);
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'resetbounces' => new fix_definition('resetbounces',
                get_string('mail_fix_resetbounces', 'local_inrebus'),
                get_string('mail_fix_resetbounces_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, false),
        ];
    }

    /**
     * Run a fix.
     *
     * @param string $fixid
     * @param bool $dryrun
     * @return fix_result
     */
    public function fix(string $fixid, bool $dryrun): fix_result {
        global $CFG;

        if ($fixid !== 'resetbounces') {
            return parent::fix($fixid, $dryrun);
        }
        if (empty($CFG->handlebounces)) {
            return fix_result::success(get_string('mail_bounce_off', 'local_inrebus'));
        }
        $users = array_slice($this->users_over_threshold(), 0, mailer::retry_batch());
        if (!$users) {
            return fix_result::success(get_string('mail_bounce_none', 'local_inrebus'));
        }
        $details = [];
        foreach ($users as $user) {
            $details[] = fullname($user) . ' (' . $user->email . ')';
            if (!$dryrun) {
                set_bounce_count((object) ['id' => $user->id], true);
            }
        }
        $key = $dryrun ? 'mail_fix_resetbounces_dry' : 'mail_fix_resetbounces_done';
        return fix_result::success(get_string($key, 'local_inrebus', count($users)), count($users), $details);
    }
}
