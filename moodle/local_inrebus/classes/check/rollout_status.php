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
use local_inrebus\local\rollout_manager;

/**
 * Invitation rollouts (issue 6): what is running, who waits at the gate, and are the invitations arriving?
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rollout_status extends base {

    /** @var int A gate waiting longer than this is a warning. */
    private const GATE_WARNING_AFTER = 2 * DAYSECS;

    /** @var float Failed share of sent invitations above which the rollout is an error. */
    private const FAILURE_LIMIT = 0.05;

    /** @var int Most rollouts listed in details. */
    private const MAXLIST = 50;

    /**
     * Area of the project.
     *
     * @return string
     */
    public function get_area(): string {
        return 'rollout';
    }

    /**
     * Issues covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['6'];
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'retryfailedinvites' => new fix_definition('retryfailedinvites',
                get_string('rollout_fixretry', 'local_inrebus'),
                get_string('rollout_fixretry_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, false),
        ];
    }

    /**
     * Work out the result.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal(
            [rollout_manager::PILOT, rollout_manager::AWAITINGGATE, rollout_manager::APPROVED], SQL_PARAMS_NAMED);
        $rollouts = $DB->get_records_select('local_inrebus_rollout', "status $insql", $params, 'id ASC');
        if (!$rollouts) {
            return new result(result::OK, get_string('rollout_statusnone', 'local_inrebus'));
        }

        $rank = [result::INFO => 1, result::WARNING => 2, result::ERROR => 3];
        $worst = result::INFO;
        $summarytext = [];
        $items = [];
        $now = time();

        foreach (array_slice($rollouts, 0, self::MAXLIST, true) as $rollout) {
            $name = format_string($rollout->name, true, ['context' => \context_system::instance(), 'escape' => false]);
            $statusname = get_string('rollout_status_' . $rollout->status, 'local_inrebus');
            $reenable = $rollout->mode === rollout_manager::MODE_REENABLE;
            $modename = get_string('rollout_mode_' . $rollout->mode, 'local_inrebus');
            $items[] = s(get_string('rollout_statusrunning', 'local_inrebus',
                (object) ['name' => $name, 'status' => $statusname, 'mode' => $modename]));

            if ($rollout->status === rollout_manager::AWAITINGGATE
                    && $rollout->timemodified <= $now - self::GATE_WARNING_AFTER) {
                $line = get_string('rollout_statusgatewaiting', 'local_inrebus',
                    (object) ['name' => $name, 'days' => (int) floor(($now - $rollout->timemodified) / DAYSECS)]);
                $items[] = s($line);
                $summarytext[result::WARNING][] = $line;
            }

            // Reenable rollouts send no invitation: their failure rate comes from Brevo or mailer evidence, if any.
            if ($reenable) {
                $counts = rollout_manager::reenable_failure_counts((int) $rollout->id);
                if ($counts === null) {
                    continue;
                }
            } else {
                $counts = rollout_manager::delivery_counts((int) $rollout->id);
            }
            $total = $counts['sent'] + $counts['failed'];
            if ($total > 0 && $counts['failed'] / $total > self::FAILURE_LIMIT) {
                $line = get_string('rollout_statusfailures' . ($reenable ? '_reenable' : ''), 'local_inrebus', (object) [
                    'name' => $name,
                    'failed' => $counts['failed'],
                    'total' => $total,
                    'percent' => round(100 * $counts['failed'] / $total, 1),
                ]);
                $items[] = s($line);
                $summarytext[result::ERROR][] = $line;
            }
        }
        foreach (array_keys($summarytext) as $level) {
            if ($rank[$level] > $rank[$worst]) {
                $worst = $level;
            }
        }
        if (count($rollouts) > self::MAXLIST) {
            $items[] = s(get_string('rollout_andmore', 'local_inrebus', count($rollouts) - self::MAXLIST));
        }

        $summary = isset($summarytext[$worst]) ? s($summarytext[$worst][0])
            : get_string('rollout_statusrunningcount', 'local_inrebus', count($rollouts));
        return new result($worst, $summary, \html_writer::alist($items));
    }

    /**
     * Failed invitation rows that are worth sending again.
     *
     * A row qualifies when the invitation failed, its email row is not still owned by the mail retry task
     * (status failed with attempts left) or already delivered, and the learner has not signed in. Rows are
     * offered again only after the retry delay, so a run does not resend what has just been sent.
     *
     * @param int $limit
     * @return \stdClass[] rollout_user rows with username and rollout name.
     */
    private function failed_rows(int $limit): array {
        global $DB;

        $delay = get_config('local_inrebus', 'retrydelay');
        $delay = ($delay === false || $delay === '') ? HOURSECS : (int) $delay;
        $sql = "SELECT ru.*, u.username, r.name AS rolloutname, e.errorinfo AS lasterror
                  FROM {local_inrebus_rollout_user} ru
                  JOIN {local_inrebus_rollout} r ON r.id = ru.rolloutid
                  JOIN {user} u ON u.id = ru.userid
             LEFT JOIN {local_inrebus_email} e ON e.id = ru.emailid
                 WHERE ru.status = :failed
                       AND r.mode = :invite AND r.status IN (:approved, :awaiting, :pilot, :done)
                       AND u.deleted = 0 AND u.suspended = 0 AND u.auth <> :nologin AND u.lastaccess = 0
                       AND ru.timesent <= :cutoff
                       AND (e.id IS NULL OR e.status = :gaveup)
              ORDER BY ru.id";
        $params = [
            'failed' => 'failed',
            'invite' => rollout_manager::MODE_INVITE,
            'nologin' => 'nologin',
            'approved' => rollout_manager::APPROVED,
            'awaiting' => rollout_manager::AWAITINGGATE,
            'pilot' => rollout_manager::PILOT,
            'done' => rollout_manager::DONE,
            'cutoff' => time() - $delay,
            'gaveup' => 'gaveup',
        ];

        // Addresses the mail server rejected for good are not offered again: they are the follow-up list for HR.
        $rows = [];
        $recordset = $DB->get_recordset_sql($sql, $params);
        foreach ($recordset as $row) {
            if (mailer::classify_error((string) ($row->lasterror ?? '')) === 'permanent') {
                continue;
            }
            $rows[$row->id] = $row;
            if (count($rows) >= $limit) {
                break;
            }
        }
        $recordset->close();
        return $rows;
    }

    /**
     * Run a fix.
     *
     * @param string $fixid
     * @param bool $dryrun
     * @return fix_result
     */
    public function fix(string $fixid, bool $dryrun): fix_result {
        if ($fixid !== 'retryfailedinvites') {
            return parent::fix($fixid, $dryrun);
        }

        $cap = get_config('local_inrebus', 'retrybatch');
        $cap = ($cap === false || (int) $cap < 1) ? 50 : (int) $cap;
        $rows = $this->failed_rows($cap);
        if (!$rows) {
            return fix_result::success(get_string('rollout_fixnothing', 'local_inrebus'));
        }

        $details = [];
        foreach ($rows as $row) {
            $details[] = get_string('rollout_fixretryline', 'local_inrebus',
                (object) ['username' => $row->username, 'rollout' => format_string($row->rolloutname, true, ['context' => \context_system::instance(), 'escape' => false])]);
        }
        if ($dryrun) {
            return fix_result::success(get_string('rollout_fixretry_dry', 'local_inrebus', count($rows)),
                count($rows), $details);
        }

        $sent = 0;
        $failed = 0;
        foreach ($rows as $row) {
            try {
                if (rollout_manager::send_invitation($row)) {
                    $sent++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $e) {
                $failed++;
                debugging('local_inrebus invitation retry failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return fix_result::success(get_string('rollout_fixretry_done', 'local_inrebus',
            (object) ['sent' => $sent, 'failed' => $failed]), $sent, $details);
    }
}
