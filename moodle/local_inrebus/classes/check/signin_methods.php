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
use local_inrebus\local\mailer;

/**
 * Shows how learners sign in: external sign-in (such as Inaz) and Moodle manual accounts.
 *
 * No particular external system is assumed. The auth values listed in the externalauths setting are
 * marked "external sign-in (no password email)". Manual accounts that still wait for their password email
 * and learners who never signed in are counted. If externalauths is empty but users have an auth plugin
 * that is not enabled in $CFG->auth, that is most likely a custom external sign-in the checker should know about.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signin_methods extends base {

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
        return ['5'];
    }

    /**
     * Active users per auth value, with the number who never signed in.
     *
     * @return \stdClass[] Keyed by auth, with total and never.
     */
    private function active_by_auth(): array {
        global $DB;

        return $DB->get_records_sql("SELECT auth, COUNT(1) AS total,
                                             SUM(CASE WHEN lastaccess = 0 THEN 1 ELSE 0 END) AS never
                                        FROM {user}
                                       WHERE deleted = 0 AND suspended = 0 AND username <> :guest
                                    GROUP BY auth
                                    ORDER BY auth", ['guest' => 'guest']);
    }

    /**
     * Active users per auth value who still wait for their password email (preference create_password = 1).
     *
     * Same condition as the password_emails_pending check; core's send_new_user_passwords_task clears the preference.
     *
     * @return int[] Counts keyed by auth.
     */
    private function waiting_by_auth(): array {
        global $DB;

        $rows = $DB->get_records_sql("SELECT u.auth, COUNT(1) AS total
                                        FROM {user} u
                                        JOIN {user_preferences} p ON p.userid = u.id AND p.name = :prefname
                                             AND " . $DB->sql_compare_text('p.value', 2) . " = :prefvalue
                                       WHERE u.deleted = 0 AND u.suspended = 0 AND u.auth <> :nologin
                                    GROUP BY u.auth",
            ['prefname' => 'create_password', 'prefvalue' => '1', 'nologin' => 'nologin']);
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->auth] = (int) $row->total;
        }
        return $counts;
    }

    /**
     * Evaluate the sign-in methods of active users.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG;

        $enabled = array_filter(array_map('trim', explode(',', (string) ($CFG->auth ?? ''))));
        $external = mailer::config_lines('externalauths');
        $rows = $this->active_by_auth();
        $waiting = $this->waiting_by_auth();

        $yes = get_string('yes');
        $no = get_string('no');
        $table = new \html_table();
        $table->head = [get_string('mail_auth', 'local_inrebus'), get_string('mail_signin_kind', 'local_inrebus'),
            get_string('mail_authenabled', 'local_inrebus'), get_string('mail_activeusers', 'local_inrebus'),
            get_string('mail_neversignedin', 'local_inrebus'), get_string('mail_signin_waiting', 'local_inrebus')];
        $table->data = [];

        $externalusers = 0;
        $manualusers = 0;
        $manualwaiting = 0;
        $manualnever = 0;
        $notenabled = 0;
        foreach ($rows as $row) {
            $auth = (string) $row->auth;
            $isexternal = in_array(\core_text::strtolower($auth), $external, true);
            $isenabled = $auth === 'manual' || $auth === 'nologin' || in_array($auth, $enabled, true);
            if ($isexternal) {
                $kind = get_string('mail_signin_external', 'local_inrebus');
                $externalusers += (int) $row->total;
            } else if ($auth === 'manual') {
                $kind = get_string('mail_signin_manual', 'local_inrebus');
                $manualusers += (int) $row->total;
                $manualwaiting += $waiting[$auth] ?? 0;
                $manualnever += (int) $row->never;
            } else {
                $kind = '-';
                if (!$isenabled) {
                    $notenabled += (int) $row->total;
                }
            }
            $table->data[] = [s($auth), $kind, $isenabled ? $yes : $no, (int) $row->total, (int) $row->never,
                $isexternal ? '-' : ($waiting[$auth] ?? 0)];
        }
        $details = \html_writer::table($table);
        if ($external) {
            $details .= \html_writer::tag('p', get_string('mail_signin_externallist', 'local_inrebus', s(implode(', ', $external))));
        }

        if (!$external && $notenabled > 0) {
            return new result(result::WARNING, get_string('mail_signin_unlisted', 'local_inrebus', $notenabled), $details);
        }
        return new result(result::INFO, get_string('mail_signin_info', 'local_inrebus', (object) [
            'external' => $externalusers,
            'manual' => $manualusers,
            'waiting' => $manualwaiting,
            'never' => $manualnever,
        ]), $details);
    }
}
