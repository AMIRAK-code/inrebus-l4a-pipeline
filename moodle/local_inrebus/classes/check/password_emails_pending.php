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
 * Finds new accounts whose password email never went out.
 *
 * Moodle's send_new_user_passwords_task (cron) emails every user with the create_password
 * preference and removes the preference once the email is sent, so a lingering preference means
 * the email failed or cron is not running.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class password_emails_pending extends base {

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
        return ['3', '5'];
    }

    /**
     * The FROM/WHERE part shared by every query: active users still waiting for their password email.
     *
     * @param int $age Only users created at least this many seconds ago.
     * @return array [sql, params]
     */
    private function from_where(int $age): array {
        global $DB;

        $sql = "FROM {user} u
                JOIN {user_preferences} p ON p.userid = u.id AND p.name = :prefname
                     AND " . $DB->sql_compare_text('p.value', 2) . " = :prefvalue
               WHERE u.deleted = 0 AND u.suspended = 0 AND u.auth <> :nologin AND u.timecreated < :cutoff";
        $params = ['prefname' => 'create_password', 'prefvalue' => '1', 'nologin' => 'nologin',
            'cutoff' => time() - $age];
        return [$sql, $params];
    }

    /**
     * Seconds a new account may wait for its password email (setting passwordgrace).
     *
     * @return int
     */
    private function grace(): int {
        $grace = get_config('local_inrebus', 'passwordgrace');
        return ($grace === false || $grace === null || $grace === '') ? 30 * MINSECS : max(0, (int) $grace);
    }

    /**
     * Count the waiting users.
     *
     * @param int $age
     * @return int
     */
    private function count_waiting(int $age): int {
        global $DB;

        [$from, $params] = $this->from_where($age);
        return (int) $DB->count_records_sql("SELECT COUNT(1) $from", $params);
    }

    /**
     * Evaluate: how many users are waiting and for how long.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $DB;

        $total = $this->count_waiting($this->grace());
        if ($total === 0) {
            return new result(result::OK, get_string('mail_password_none', 'local_inrebus'));
        }
        $old = $this->count_waiting(max($this->grace(), DAYSECS));

        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        [$from, $params] = $this->from_where($this->grace());
        $rows = $DB->get_records_sql("SELECT u.id, u.email, u.auth, u.timecreated, $namefields $from
                                    ORDER BY u.timecreated ASC, u.id ASC", $params, 0, self::LISTMAX);

        $table = new \html_table();
        $table->head = [get_string('mail_fullname', 'local_inrebus'), get_string('email'),
            get_string('mail_created', 'local_inrebus'), get_string('mail_auth', 'local_inrebus')];
        $table->data = [];
        foreach ($rows as $row) {
            $table->data[] = [s(fullname($row)), s($row->email), userdate($row->timecreated), s($row->auth)];
        }
        $details = \html_writer::table($table);
        if ($total > self::LISTMAX) {
            $details .= \html_writer::tag('p', get_string('mail_andmore', 'local_inrebus', $total - self::LISTMAX));
        }
        $details .= \html_writer::tag('p', get_string('mail_password_cron', 'local_inrebus'));

        if ($old > 0) {
            return new result(result::ERROR,
                get_string('mail_password_old', 'local_inrebus', (object) ['count' => $total, 'old' => $old]),
                $details);
        }
        return new result(result::WARNING, get_string('mail_password_some', 'local_inrebus', $total), $details);
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'resend' => new fix_definition('resend',
                get_string('mail_fix_resend', 'local_inrebus'),
                get_string('mail_fix_resend_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, true),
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
        global $DB;

        if ($fixid !== 'resend') {
            return parent::fix($fixid, $dryrun);
        }
        [$from, $params] = $this->from_where($this->grace());
        $users = $DB->get_records_sql("SELECT u.* $from ORDER BY u.timecreated ASC, u.id ASC",
            $params, 0, mailer::retry_batch());
        if (!$users) {
            return fix_result::success(get_string('mail_fix_resend_none', 'local_inrebus'));
        }

        $details = [];
        $sent = 0;
        foreach ($users as $user) {
            $label = fullname($user) . ' (' . $user->email . ')';
            if ($dryrun) {
                $details[] = $label;
                continue;
            }
            try {
                if (trim((string) $user->email) === '') {
                    $details[] = $label . ': ' . get_string('mail_fix_resend_noemail', 'local_inrebus');
                    continue;
                }
                $rowid = mailer::queue_password((int) $user->id);
                if (mailer::retry($rowid)) {
                    $sent++;
                    $details[] = $label . ': ' . get_string('mail_sent', 'local_inrebus');
                } else {
                    $details[] = $label . ': ' . get_string('mail_notsent', 'local_inrebus');
                }
            } catch (\Throwable $e) {
                $details[] = $label . ': ' . $e->getMessage();
            }
        }
        if ($dryrun) {
            return fix_result::success(get_string('mail_fix_resend_dry', 'local_inrebus', count($users)),
                count($users), $details);
        }
        return fix_result::success(get_string('mail_fix_resend_done', 'local_inrebus',
            (object) ['sent' => $sent, 'total' => count($users)]), $sent, $details);
    }
}
