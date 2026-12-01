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
 * Summarises emails that failed in the last 14 days, from the plugin's own email log.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class email_failures extends base {

    /** @var int Days of history looked at. */
    private const WINDOW = 14;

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
        return ['3', '5', '6'];
    }

    /**
     * Evaluate the failures of the last two weeks.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $DB;

        $rs = $DB->get_recordset_select('local_inrebus_email',
            'status IN (:failed, :gaveup) AND timecreated >= :since',
            ['failed' => mailer::STATUS_FAILED, 'gaveup' => mailer::STATUS_GAVEUP,
                'since' => time() - self::WINDOW * DAYSECS],
            'id DESC', 'id, kind, status, attempts, errorinfo');
        $total = 0;
        $failed = 0;
        $gaveup = 0;
        $bykind = [];
        $byclass = ['permanent' => 0, 'temporary' => 0, 'unknown' => 0];
        $listed = [];
        foreach ($rs as $row) {
            $total++;
            $class = mailer::classify_error((string) $row->errorinfo);
            $byclass[$class]++;
            if ($row->status === mailer::STATUS_GAVEUP) {
                $gaveup++;
            } else {
                $failed++;
            }
            $bykind[$row->kind][$row->status] = ($bykind[$row->kind][$row->status] ?? 0) + 1;
            if (count($listed) < self::LISTMAX) {
                $listed[] = [$row, $class];
            }
        }
        $rs->close();

        if ($total === 0) {
            return new result(result::OK, get_string('mail_failures_none', 'local_inrebus', self::WINDOW));
        }

        $kindtable = new \html_table();
        $kindtable->head = [get_string('mail_kind', 'local_inrebus'), get_string('mail_status_failed', 'local_inrebus'),
            get_string('mail_status_gaveup', 'local_inrebus')];
        $kindtable->data = [];
        ksort($bykind);
        foreach ($bykind as $kind => $counts) {
            $kindtable->data[] = [s($kind), (int) ($counts[mailer::STATUS_FAILED] ?? 0),
                (int) ($counts[mailer::STATUS_GAVEUP] ?? 0)];
        }
        $classtable = new \html_table();
        $classtable->head = [get_string('mail_errorclass', 'local_inrebus'), get_string('mail_count', 'local_inrebus')];
        $classtable->data = [];
        foreach ($byclass as $class => $count) {
            $classtable->data[] = [get_string('mail_errorclass_' . $class, 'local_inrebus'), $count];
        }
        $details = \html_writer::table($kindtable) . \html_writer::table($classtable);
        if ($byclass['temporary'] > 0) {
            $details .= \html_writer::tag('p', get_string('mail_failures_limit', 'local_inrebus', $byclass['temporary']));
        }

        $listtable = new \html_table();
        $listtable->head = [get_string('mail_kind', 'local_inrebus'), get_string('mail_status', 'local_inrebus'),
            get_string('mail_attempts', 'local_inrebus'), get_string('mail_errorinfo', 'local_inrebus')];
        $listtable->data = [];
        foreach ($listed as [$row, $class]) {
            $listtable->data[] = [s($row->kind), s($row->status), (int) $row->attempts,
                s(\core_text::substr((string) $row->errorinfo, 0, 160))];
        }
        $details .= \html_writer::table($listtable);
        if ($total > self::LISTMAX) {
            $details .= \html_writer::tag('p', get_string('mail_andmore', 'local_inrebus', $total - self::LISTMAX));
        }

        $a = (object) ['failed' => $failed, 'gaveup' => $gaveup, 'days' => self::WINDOW];
        if ($gaveup > 0) {
            return new result(result::ERROR, get_string('mail_failures_gaveup', 'local_inrebus', $a), $details);
        }
        return new result(result::WARNING, get_string('mail_failures_failed', 'local_inrebus', $a), $details);
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'retrynow' => new fix_definition('retrynow',
                get_string('mail_fix_retrynow', 'local_inrebus'),
                get_string('mail_fix_retrynow_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, true),
            'retrygaveup' => new fix_definition('retrygaveup',
                get_string('mail_fix_retrygaveup', 'local_inrebus'),
                get_string('mail_fix_retrygaveup_desc', 'local_inrebus'),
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
        global $DB;

        $batch = mailer::retry_batch();
        if ($fixid === 'retrynow') {
            $due = $DB->count_records_select('local_inrebus_email', 'status = :status AND nextretry <= :now',
                ['status' => mailer::STATUS_FAILED, 'now' => time()]);
            $count = min($due, $batch);
            if ($dryrun) {
                return fix_result::success(get_string('mail_fix_retrynow_dry', 'local_inrebus', $count), $count);
            }
            $counts = mailer::retry_due($batch);
            return fix_result::success(get_string('mail_task_result', 'local_inrebus', (object) $counts),
                $counts['sent'], [get_string('mail_task_result', 'local_inrebus', (object) $counts)]);
        }

        if ($fixid === 'retrygaveup') {
            $rs = $DB->get_recordset_select('local_inrebus_email', 'status = :gaveup AND timecreated >= :since',
                ['gaveup' => mailer::STATUS_GAVEUP, 'since' => time() - self::WINDOW * DAYSECS],
                'id ASC', 'id, kind, errorinfo');
            $ids = [];
            foreach ($rs as $row) {
                if (mailer::classify_error((string) $row->errorinfo) === 'temporary') {
                    $ids[] = (int) $row->id;
                    if (count($ids) >= $batch) {
                        break;
                    }
                }
            }
            $rs->close();
            if (!$ids) {
                return fix_result::success(get_string('mail_fix_retrygaveup_none', 'local_inrebus'));
            }
            $details = array_map(static fn(int $id): string => get_string('mail_emailrow', 'local_inrebus', $id), $ids);
            if ($dryrun) {
                return fix_result::success(get_string('mail_fix_retrygaveup_dry', 'local_inrebus', count($ids)),
                    count($ids), $details);
            }
            $now = time();
            foreach ($ids as $id) {
                $DB->update_record('local_inrebus_email', (object) ['id' => $id, 'status' => mailer::STATUS_FAILED,
                    'attempts' => 0, 'nextretry' => $now, 'timemodified' => $now]);
            }
            return fix_result::success(get_string('mail_fix_retrygaveup_done', 'local_inrebus', count($ids)),
                count($ids), $details);
        }
        return parent::fix($fixid, $dryrun);
    }
}
