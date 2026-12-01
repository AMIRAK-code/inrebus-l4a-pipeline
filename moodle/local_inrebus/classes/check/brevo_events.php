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
use local_inrebus\local\brevo;
use local_inrebus\local\fix_definition;
use local_inrebus\local\fix_result;

/**
 * Summarises the delivery events Brevo reported in the last 7 days (bounces, blocks, spam, deferrals).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class brevo_events extends base {

    /** @var int Days of history looked at. */
    private const WINDOW = 7;

    /** @var int Most rows listed in the details. */
    private const LISTMAX = 50;

    /** @var string[] Events that mean the message did not and will not arrive. */
    private const BAD = ['hard_bounce', 'blocked', 'invalid_email', 'spam'];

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
        return ['3', '5', '6'];
    }

    /**
     * Evaluate the stored events of the last week.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $DB;

        $since = time() - self::WINDOW * DAYSECS;
        $counts = [];
        $rs = $DB->get_recordset_sql('SELECT event, COUNT(1) AS total FROM {local_inrebus_brevo_event}
                                       WHERE eventtime >= :since GROUP BY event ORDER BY event',
            ['since' => $since]);
        foreach ($rs as $row) {
            $counts[$row->event] = (int) $row->total;
        }
        $rs->close();

        if (!$counts) {
            $key = brevo::configured() || trim((string) get_config('local_inrebus', 'brevowebhooktoken')) !== ''
                ? 'brevo_events_none' : 'brevo_events_notconfigured';
            return new result(result::INFO, get_string($key, 'local_inrebus', self::WINDOW));
        }

        $bad = 0;
        $soft = 0;
        $table = new \html_table();
        $table->head = [get_string('brevo_event', 'local_inrebus'), get_string('brevo_count', 'local_inrebus')];
        $table->data = [];
        foreach ($counts as $event => $total) {
            $table->data[] = [s($event), $total];
            if (in_array($event, self::BAD, true)) {
                $bad += $total;
            } else if (in_array($event, brevo::TEMPORARY, true)) {
                $soft += $total;
            }
        }
        $details = \html_writer::table($table);

        if ($bad > 0) {
            [$insql, $params] = $DB->get_in_or_equal(self::BAD, SQL_PARAMS_NAMED, 'bad');
            $params['since'] = $since;
            $rows = $DB->get_records_sql(
                "SELECT e.id, e.email, e.event, e.reason, e.eventtime, e.userid, u.firstname, u.lastname
                   FROM {local_inrebus_brevo_event} e
              LEFT JOIN {user} u ON u.id = e.userid
                  WHERE e.eventtime >= :since AND e.event $insql
               ORDER BY e.eventtime DESC, e.id DESC", $params, 0, self::LISTMAX);
            $list = new \html_table();
            $list->head = [get_string('brevo_email', 'local_inrebus'), get_string('brevo_user', 'local_inrebus'),
                get_string('brevo_event', 'local_inrebus'), get_string('brevo_reason', 'local_inrebus'),
                get_string('brevo_time', 'local_inrebus')];
            $list->data = [];
            foreach ($rows as $row) {
                $list->data[] = [s(brevo::mask_email($row->email)),
                    $row->userid ? s(trim($row->firstname . ' ' . $row->lastname)) : '',
                    s($row->event), s(\core_text::substr((string) $row->reason, 0, 160)),
                    userdate($row->eventtime, get_string('strftimedatetimeshort'))];
            }
            $details .= \html_writer::table($list);
            if ($bad > self::LISTMAX) {
                $details .= \html_writer::tag('p', get_string('brevo_andmore', 'local_inrebus', $bad - self::LISTMAX));
            }
            return new result(result::ERROR,
                get_string('brevo_events_bad', 'local_inrebus', (object) ['bad' => $bad, 'days' => self::WINDOW]), $details);
        }
        if ($soft > 0) {
            return new result(result::WARNING,
                get_string('brevo_events_soft', 'local_inrebus', (object) ['soft' => $soft, 'days' => self::WINDOW]), $details);
        }
        return new result(result::OK, get_string('brevo_events_ok', 'local_inrebus', self::WINDOW), $details);
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'syncnow' => new fix_definition('syncnow',
                get_string('brevo_fix_syncnow', 'local_inrebus'),
                get_string('brevo_fix_syncnow_desc', 'local_inrebus'),
                fix_definition::RISK_SAFE, true),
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
        if ($fixid !== 'syncnow') {
            return parent::fix($fixid, $dryrun);
        }
        if (!brevo::configured()) {
            return fix_result::failure(get_string('brevo_task_notconfigured', 'local_inrebus'));
        }
        if ($dryrun) {
            return fix_result::success(get_string('brevo_fix_syncnow_dry', 'local_inrebus'));
        }
        try {
            $counts = brevo::sync(DAYSECS);
        } catch (\moodle_exception $e) {
            return fix_result::failure(get_string('brevo_task_failed', 'local_inrebus', $e->getMessage()));
        }
        return fix_result::success(get_string('brevo_task_result', 'local_inrebus', (object) $counts),
            $counts['stored']);
    }
}
