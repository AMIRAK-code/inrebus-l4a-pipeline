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
use local_inrebus\local\mailer;

/**
 * Shows how learners sign in: external sign-in (such as Inaz) and Moodle manual accounts.
 *
 * No particular external system is assumed. The auth values listed in the externalauths setting are
 * marked "external sign-in (no password email)". Manual accounts that still wait for their password email
 * and learners who never signed in are counted. If externalauths is empty but users have an auth plugin
 * that is not enabled in $CFG->auth, that is most likely a custom external sign-in the checker should know about.
 *
 * Where Dussmann's erp_user_update table exists, Inaz users are identified by membership in it (whatever their
 * auth value) and reported as their own group; the per-auth rows then cover the other users only.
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

        [$notinaz, $inazparams] = $this->inaz_condition('id', false);
        return $DB->get_records_sql("SELECT auth, COUNT(1) AS total,
                                             SUM(CASE WHEN lastaccess = 0 THEN 1 ELSE 0 END) AS never
                                        FROM {user}
                                       WHERE deleted = 0 AND suspended = 0 AND username <> :guest $notinaz
                                    GROUP BY auth
                                    ORDER BY auth", ['guest' => 'guest'] + $inazparams);
    }

    /**
     * SQL condition on a user id column for membership (or not) in the Inaz user table.
     *
     * @param string $column Column to test, such as id or u.id.
     * @param bool $member True for Inaz users, false for everybody else.
     * @return array [sql starting with AND (empty when erp_user_update is absent and $member is false), params]
     */
    private function inaz_condition(string $column, bool $member): array {
        $inaz = inaz::user_ids_sql();
        if ($inaz === null) {
            return [$member ? 'AND 1 = 0' : '', []];
        }
        return ["AND $column " . ($member ? 'IN' : 'NOT IN') . " ($inaz[0])", $inaz[1]];
    }

    /**
     * Active Inaz users (members of erp_user_update): total and never signed in.
     *
     * @return \stdClass|null Null when the Inaz user table does not exist.
     */
    private function inaz_group(): ?\stdClass {
        global $DB;

        if (inaz::user_ids_sql() === null) {
            return null;
        }
        [$member, $params] = $this->inaz_condition('u.id', true);
        $row = $DB->get_record_sql("SELECT COUNT(1) AS total,
                                           COALESCE(SUM(CASE WHEN u.lastaccess = 0 THEN 1 ELSE 0 END), 0) AS never
                                      FROM {user} u
                                     WHERE u.deleted = 0 AND u.suspended = 0 AND u.username <> :guest $member",
            ['guest' => 'guest'] + $params);
        return (object) ['total' => (int) $row->total, 'never' => (int) $row->never];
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

        [$notinaz, $inazparams] = $this->inaz_condition('u.id', false);
        $rows = $DB->get_records_sql("SELECT u.auth, COUNT(1) AS total
                                        FROM {user} u
                                        JOIN {user_preferences} p ON p.userid = u.id AND p.name = :prefname
                                             AND " . $DB->sql_compare_text('p.value', 2) . " = :prefvalue
                                       WHERE u.deleted = 0 AND u.suspended = 0 AND u.auth <> :nologin $notinaz
                                    GROUP BY u.auth",
            ['prefname' => 'create_password', 'prefvalue' => '1', 'nologin' => 'nologin'] + $inazparams);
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
        $inazgroup = $this->inaz_group();
        if ($inazgroup) {
            $table->data[] = [get_string('inaz_usergroup', 'local_inrebus'),
                get_string('mail_signin_external', 'local_inrebus'), $yes, $inazgroup->total, $inazgroup->never, '-'];
            $externalusers += $inazgroup->total;
        }
        $details = \html_writer::table($table);
        if ($inazgroup) {
            $details .= \html_writer::tag('p', get_string('inaz_usergroup_help', 'local_inrebus'));
        }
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
