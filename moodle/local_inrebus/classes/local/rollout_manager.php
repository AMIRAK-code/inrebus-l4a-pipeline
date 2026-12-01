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

/**
 * Invitation rollouts (issue 6): a pilot, a gate decided by HR and IT, then batches.
 *
 * Flow: draft -> pilot -> awaitinggate -> approved -> done, or awaitinggate -> rejected.
 * Nothing is sent to anyone outside the pilot until a person approves the gate.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rollout_manager {

    /** @var string Rollout created, nothing sent. */
    public const DRAFT = 'draft';
    /** @var string Pilot rows queued or being sent. */
    public const PILOT = 'pilot';
    /** @var string Pilot sent, waiting for the HR and IT decision. */
    public const AWAITINGGATE = 'awaitinggate';
    /** @var string Gate approved: batches go out one interval apart. */
    public const APPROVED = 'approved';
    /** @var string Every eligible member has been invited. */
    public const DONE = 'done';
    /** @var string Gate rejected: nothing more is ever sent. */
    public const REJECTED = 'rejected';

    /** @var string[] Row statuses in local_inrebus_rollout_user. */
    public const ROWSTATUSES = ['queued', 'sent', 'failed', 'skipped'];

    /** @var string[] Follow-up categories. */
    public const FOLLOWUP_CATEGORIES = ['notsignedin', 'addressproblem', 'delayed', 'notdelivered'];

    /** @var string Mode: send an invitation email to each learner. */
    public const MODE_INVITE = 'invite';
    /** @var string Mode: switch email back on (user.emailstop = 0) for each learner and send nothing. */
    public const MODE_REENABLE = 'reenable';
    /** @var string[] Valid modes. */
    public const MODES = ['invite', 'reenable'];

    /**
     * Template setting with a fallback to the shipped default string (settings that were never saved are not in config).
     *
     * @param string $name Setting name, such as invitationsubject.
     * @return string
     */
    public static function template(string $name): string {
        $value = get_config('local_inrebus', $name);
        if ($value === false || $value === null || trim((string) $value) === '') {
            return get_string($name . '_default', 'local_inrebus');
        }
        return (string) $value;
    }

    /**
     * Integer setting with a fallback when it was never saved.
     *
     * @param string $name
     * @param int $default
     * @return int
     */
    private static function setting_int(string $name, int $default): int {
        $value = get_config('local_inrebus', $name);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return max(0, (int) $value);
    }

    /**
     * Create a rollout in draft. Nothing is sent.
     *
     * @param string $name
     * @param int $cohortid
     * @param int $courseid
     * @param int $pilotsize
     * @param int $batchsize
     * @param int $userid Who creates it.
     * @param string $mode 'invite' (send an invitation) or 'reenable' (switch email back on, send nothing).
     * @return int The rollout id.
     * @throws \moodle_exception When an input is invalid.
     */
    public static function create(string $name, int $cohortid, int $courseid, int $pilotsize, int $batchsize,
            int $userid, string $mode = self::MODE_INVITE): int {
        global $DB;

        if (!in_array($mode, self::MODES, true)) {
            throw new \moodle_exception('rollout_errormode', 'local_inrebus');
        }
        $name = trim($name);
        if ($name === '') {
            throw new \moodle_exception('rollout_errorname', 'local_inrebus');
        }
        if (!$DB->record_exists('cohort', ['id' => $cohortid])) {
            throw new \moodle_exception('rollout_errorcohort', 'local_inrebus');
        }
        if ($courseid == SITEID || !$DB->record_exists('course', ['id' => $courseid])) {
            throw new \moodle_exception('rollout_errorcourse', 'local_inrebus');
        }
        if ($pilotsize < 1 || $batchsize < 1) {
            throw new \moodle_exception('rollout_errorsize', 'local_inrebus');
        }

        $now = time();
        return (int) $DB->insert_record('local_inrebus_rollout', (object) [
            'name' => \core_text::substr($name, 0, 255),
            'cohortid' => $cohortid,
            'courseid' => $courseid,
            'mode' => $mode,
            'pilotsize' => $pilotsize,
            'batchsize' => $batchsize,
            'status' => self::DRAFT,
            'gatedby' => 0,
            'timegated' => 0,
            'gatenote' => null,
            'lastbatchtime' => 0,
            'usermodified' => $userid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Cohort members who can be invited: active, confirmed, with a valid email and an active enrolment in the course.
     *
     * In reenable mode the course is only context: eligible members are active cohort members whose email is
     * switched off (emailstop = 1) and whose address is valid and not a placeholder; no enrolment is needed.
     *
     * Active enrolment rules are core's own (get_enrolled_join in lib/enrollib.php).
     *
     * @param \stdClass $rollout
     * @return string[] Email addresses keyed by user id, ordered by user id.
     */
    public static function eligible_members(\stdClass $rollout): array {
        global $DB;

        if (($rollout->mode ?? self::MODE_INVITE) === self::MODE_REENABLE) {
            [$placeholder, $phparams] = \local_inrebus\check\placeholder_emails::sql_condition('u.email');
            $sql = "SELECT u.id, u.email
                      FROM {cohort_members} cm
                      JOIN {user} u ON u.id = cm.userid
                     WHERE cm.cohortid = :cohortid
                           AND u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1
                           AND u.auth <> :nologin AND u.email <> :empty AND u.emailstop = 1
                           AND NOT ($placeholder)
                  ORDER BY u.id";
            $params = ['cohortid' => $rollout->cohortid, 'nologin' => 'nologin', 'empty' => ''] + $phparams;
            $eligible = [];
            $rs = $DB->get_recordset_sql($sql, $params);
            foreach ($rs as $record) {
                if (validate_email($record->email)) {
                    $eligible[(int) $record->id] = $record->email;
                }
            }
            $rs->close();
            return $eligible;
        }

        $context = \context_course::instance($rollout->courseid, IGNORE_MISSING);
        if (!$context) {
            return [];
        }
        $join = get_enrolled_join($context, 'u.id', true);
        $sql = "SELECT DISTINCT u.id, u.email
                  FROM {cohort_members} cm
                  JOIN {user} u ON u.id = cm.userid
                       {$join->joins}
                 WHERE cm.cohortid = :cohortid
                       AND u.deleted = 0 AND u.suspended = 0 AND u.confirmed = 1
                       AND u.auth <> :nologin AND u.email <> :empty
                       AND {$join->wheres}
              ORDER BY u.id";
        $params = ['cohortid' => $rollout->cohortid, 'nologin' => 'nologin', 'empty' => ''] + $join->params;

        $eligible = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $record) {
            if (validate_email($record->email)) {
                $eligible[(int) $record->id] = $record->email;
            }
        }
        $rs->close();
        return $eligible;
    }

    /**
     * Eligible members who are not in the rollout yet, in user id order.
     *
     * @param \stdClass $rollout
     * @return string[] Email addresses keyed by user id.
     */
    private static function candidates(\stdClass $rollout): array {
        global $DB;

        $eligible = self::eligible_members($rollout);
        if (!$eligible) {
            return [];
        }
        $existing = $DB->get_fieldset_select('local_inrebus_rollout_user', 'userid', 'rolloutid = :r',
            ['r' => $rollout->id]);
        return array_diff_key($eligible, array_flip($existing));
    }

    /**
     * Start the pilot: the first pilotsize eligible members are queued, ineligible members are recorded as skipped.
     *
     * @param int $rolloutid
     * @return array Summary, see summary().
     * @throws \moodle_exception When the rollout is not a draft.
     */
    public static function start_pilot(int $rolloutid): array {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $rolloutid], '*', MUST_EXIST);
            if ($rollout->status !== self::DRAFT) {
                throw new \moodle_exception('rollout_notdraft', 'local_inrebus');
            }

            $members = $DB->get_fieldset_sql('SELECT userid FROM {local_inrebus_rollout_user} WHERE rolloutid = :r',
                ['r' => $rolloutid]);
            $already = array_flip($members);
            $cohortmembers = $DB->get_fieldset_sql(
                'SELECT DISTINCT userid FROM {cohort_members} WHERE cohortid = :c ORDER BY userid', ['c' => $rollout->cohortid]);
            $eligible = self::eligible_members($rollout);
            $pilotids = array_flip(array_slice(array_keys($eligible), 0, (int) $rollout->pilotsize));

            foreach ($cohortmembers as $userid) {
                $userid = (int) $userid;
                if (isset($already[$userid])) {
                    continue;
                }
                if (isset($pilotids[$userid])) {
                    $status = 'queued';
                } else if (!isset($eligible[$userid])) {
                    $status = 'skipped';
                } else {
                    // Eligible but beyond the pilot: a later batch picks the learner up.
                    continue;
                }
                $DB->insert_record('local_inrebus_rollout_user', (object) [
                    'rolloutid' => $rolloutid,
                    'userid' => $userid,
                    'phase' => 'pilot',
                    'batchno' => 0,
                    'status' => $status,
                    'emailid' => 0,
                    'timesent' => 0,
                ]);
            }

            $DB->update_record('local_inrebus_rollout', (object) [
                'id' => $rolloutid,
                'status' => self::PILOT,
                'timemodified' => time(),
            ]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        return self::summary($rolloutid);
    }

    /**
     * Move a rollout forward: send the pilot, ask for the gate, or send the next batch once the interval has passed.
     *
     * @param int $rolloutid
     * @return int How many invitations were sent (or attempted) in this call.
     */
    public static function process(int $rolloutid): int {
        global $DB;

        $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $rolloutid]);
        if (!$rollout) {
            return 0;
        }
        $attempted = 0;

        if ($rollout->status === self::PILOT) {
            $attempted += self::send_queued($rolloutid);
            if (!$DB->record_exists('local_inrebus_rollout_user', ['rolloutid' => $rolloutid, 'status' => 'queued'])) {
                $DB->update_record('local_inrebus_rollout', (object) [
                    'id' => $rolloutid,
                    'status' => self::AWAITINGGATE,
                    'timemodified' => time(),
                ]);
                self::notify_gate($DB->get_record('local_inrebus_rollout', ['id' => $rolloutid], '*', MUST_EXIST));
            }
        } else if ($rollout->status === self::APPROVED) {
            // Rows left queued by an interrupted run go first.
            $attempted += self::send_queued($rolloutid);

            $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $rolloutid], '*', MUST_EXIST);
            $interval = self::setting_int('batchinterval', HOURSECS);
            if ($rollout->lastbatchtime + $interval <= time() && self::candidates($rollout)) {
                if (self::queue_batch($rollout)) {
                    $attempted += self::send_queued($rolloutid);
                }
            }

            if (!$DB->record_exists('local_inrebus_rollout_user', ['rolloutid' => $rolloutid, 'status' => 'queued'])
                    && !self::candidates($rollout)) {
                $DB->update_record('local_inrebus_rollout', (object) [
                    'id' => $rolloutid,
                    'status' => self::DONE,
                    'timemodified' => time(),
                ]);
            }
        }
        return $attempted;
    }

    /**
     * Queue the next batch: the next batchsize eligible members not yet in the rollout.
     *
     * @param \stdClass $rollout
     * @return int Rows queued.
     */
    private static function queue_batch(\stdClass $rollout): int {
        global $DB;

        $candidates = self::candidates($rollout);
        $chosen = array_slice(array_keys($candidates), 0, max(1, (int) $rollout->batchsize));
        if (!$chosen) {
            return 0;
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $batchno = 1 + (int) $DB->get_field_sql('SELECT MAX(batchno) FROM {local_inrebus_rollout_user} WHERE rolloutid = :r',
                ['r' => $rollout->id]);
            foreach ($chosen as $userid) {
                $DB->insert_record('local_inrebus_rollout_user', (object) [
                    'rolloutid' => $rollout->id,
                    'userid' => $userid,
                    'phase' => 'batch',
                    'batchno' => $batchno,
                    'status' => 'queued',
                    'emailid' => 0,
                    'timesent' => 0,
                ]);
            }
            $now = time();
            $DB->update_record('local_inrebus_rollout', (object) [
                'id' => $rollout->id,
                'lastbatchtime' => $now,
                'timemodified' => $now,
            ]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }

        return count($chosen);
    }

    /**
     * Send every queued row of a rollout. One bad row never stops the others.
     *
     * @param int $rolloutid
     * @return int Rows attempted.
     */
    private static function send_queued(int $rolloutid): int {
        global $DB;

        $rows = $DB->get_records('local_inrebus_rollout_user', ['rolloutid' => $rolloutid, 'status' => 'queued'], 'id ASC');
        foreach ($rows as $row) {
            try {
                self::send_invitation($row);
            } catch (\Throwable $e) {
                debugging('local_inrebus invitation failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                // Never leave the row queued: it would be attempted forever and the gate would never open.
                $DB->update_record('local_inrebus_rollout_user', (object) [
                    'id' => $row->id,
                    'status' => 'failed',
                    'timesent' => time(),
                ]);
            }
        }
        return count($rows);
    }

    /**
     * Send the invitation for one rollout_user row and record the outcome on the row.
     *
     * @param \stdClass $row A local_inrebus_rollout_user record.
     * @return bool True when the email was sent.
     */
    public static function send_invitation(\stdClass $row): bool {
        global $DB;

        $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $row->rolloutid]);
        if ($rollout && $rollout->mode === self::MODE_REENABLE) {
            // A reenable rollout never sends email, whoever calls this (the retry fix included).
            return self::reenable_user($row);
        }
        $user = $DB->get_record('user', ['id' => $row->userid, 'deleted' => 0]);
        $course = $rollout ? $DB->get_record('course', ['id' => $rollout->courseid]) : false;
        // Core email_to_user() reports success without sending to suspended and nologin users, so they count as unreachable.
        $unreachable = !$user || !empty($user->suspended) || $user->auth === 'nologin';
        if (!$rollout || $unreachable || !$course) {
            $DB->update_record('local_inrebus_rollout_user', (object) ['id' => $row->id, 'status' => 'skipped']);
            return false;
        }

        $vars = mailer::vars_for($user, $course);
        $subject = mailer::render(self::template('invitationsubject'), $vars);
        $body = mailer::render(self::template('invitationbody'), $vars);
        $emailid = mailer::send($user, 'invitation', $subject, $body, (int) $course->id);

        $emailstatus = $DB->get_field('local_inrebus_email', 'status', ['id' => $emailid]);
        $sent = ($emailstatus === 'sent');
        $DB->update_record('local_inrebus_rollout_user', (object) [
            'id' => $row->id,
            'status' => $sent ? 'sent' : 'failed',
            'emailid' => $emailid,
            'timesent' => time(),
        ]);
        return $sent;
    }

    /**
     * Reenable mode: switch email back on for one learner. No email is sent.
     *
     * Stores the previous user.emailstop on the row (so revert() can restore it), sets emailstop to 0 and marks the
     * row sent. The change is made with $DB->set_field() on purpose: it flips one flag and needs no user_updated event.
     * A learner who is suspended, has no login, now has a placeholder or invalid address, or is already switched
     * on is skipped and left untouched.
     *
     * @param \stdClass $row A local_inrebus_rollout_user record.
     * @return bool True when the flag was switched on.
     */
    private static function reenable_user(\stdClass $row): bool {
        global $DB;

        $user = $DB->get_record('user', ['id' => $row->userid, 'deleted' => 0]);
        if (!$user || !empty($user->suspended) || $user->auth === 'nologin' || empty($user->emailstop)
                || !validate_email($user->email)
                || \local_inrebus\check\placeholder_emails::matches((string) $user->email)) {
            $DB->update_record('local_inrebus_rollout_user', (object) ['id' => $row->id, 'status' => 'skipped']);
            return false;
        }

        $transaction = $DB->start_delegated_transaction();
        $DB->set_field('user', 'emailstop', 0, ['id' => $user->id]);
        $DB->update_record('local_inrebus_rollout_user', (object) [
            'id' => $row->id,
            'status' => 'sent',
            'prevemailstop' => (int) $user->emailstop,
            'timesent' => time(),
        ]);
        $transaction->allow_commit();
        return true;
    }

    /**
     * Undo a reenable rollout: put user.emailstop back for the learners it switched on, and stop it.
     *
     * Only 'sent' rows are restored, and only where emailstop is still 0 (someone who switched it off again
     * since keeps their own choice). Restored rows become 'skipped'. Rows still queued are skipped too, and a
     * rollout that was still running is marked rejected so that nothing more is ever switched on.
     *
     * @param int $rolloutid
     * @return int How many learners had emailstop restored.
     * @throws \moodle_exception When the rollout is not a reenable rollout.
     */
    public static function revert(int $rolloutid): int {
        global $DB;

        $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $rolloutid], '*', MUST_EXIST);
        if ($rollout->mode !== self::MODE_REENABLE) {
            throw new \moodle_exception('rollout_notreenable', 'local_inrebus');
        }

        $restored = 0;
        $transaction = $DB->start_delegated_transaction();
        $rows = $DB->get_records_select('local_inrebus_rollout_user',
            "rolloutid = :r AND status = :sent AND prevemailstop IS NOT NULL", ['r' => $rolloutid, 'sent' => 'sent'], 'id ASC');
        foreach ($rows as $row) {
            if ($DB->record_exists('user', ['id' => $row->userid, 'emailstop' => 0])) {
                $DB->set_field('user', 'emailstop', (int) $row->prevemailstop, ['id' => $row->userid]);
                $restored++;
            }
            $DB->set_field('local_inrebus_rollout_user', 'status', 'skipped', ['id' => $row->id]);
        }
        $DB->set_field('local_inrebus_rollout_user', 'status', 'skipped', ['rolloutid' => $rolloutid, 'status' => 'queued']);
        if (in_array($rollout->status, [self::PILOT, self::AWAITINGGATE, self::APPROVED], true)) {
            $DB->update_record('local_inrebus_rollout', (object) [
                'id' => $rolloutid,
                'status' => self::REJECTED,
                'timemodified' => time(),
            ]);
        }
        $transaction->allow_commit();
        return $restored;
    }

    /**
     * Tell everyone who may approve the gate that the pilot is done.
     *
     * Recipients: users holding local/inrebus:approvegate plus site administrators.
     *
     * @param \stdClass $rollout
     */
    private static function notify_gate(\stdClass $rollout): void {
        $recipients = get_users_by_capability(\context_system::instance(), 'local/inrebus:approvegate', 'u.*');
        foreach (get_admins() as $admin) {
            $recipients[$admin->id] = $admin;
        }
        $summary = self::summary((int) $rollout->id);
        $a = (object) [
            'name' => format_string($rollout->name, true, ['context' => \context_system::instance(), 'escape' => false]),
            'sent' => $summary['total']['sent'],
            'failed' => $summary['total']['failed'],
        ];
        $url = new \moodle_url('/local/inrebus/rollout.php', ['action' => 'approve', 'id' => $rollout->id]);

        foreach ($recipients as $recipient) {
            if (!empty($recipient->deleted) || !empty($recipient->suspended)) {
                continue;
            }
            try {
                $message = new \core\message\message();
                $message->component = 'local_inrebus';
                $message->name = 'gaterequest';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $recipient;
                $message->subject = get_string('rollout_gatemessage_subject', 'local_inrebus', $a);
                $message->fullmessage = get_string('rollout_gatemessage_body', 'local_inrebus', $a) . "\n\n" . $url->out(false);
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = '';
                $message->smallmessage = get_string('rollout_gatemessage_subject', 'local_inrebus', $a);
                $message->notification = 1;
                $message->contexturl = $url;
                $message->contexturlname = get_string('rollout_gatemessage_link', 'local_inrebus');
                message_send($message);
            } catch (\Throwable $e) {
                debugging('local_inrebus gate notification failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    /**
     * Approve the gate. This records a decision taken by HR and IT; only an awaiting rollout can be approved.
     *
     * @param int $rolloutid
     * @param int $userid Who recorded the decision.
     * @param string $note What HR and IT agreed.
     * @return bool False when the rollout is not waiting at the gate.
     */
    public static function approve(int $rolloutid, int $userid, string $note): bool {
        return self::decide($rolloutid, $userid, $note, self::APPROVED);
    }

    /**
     * Reject the gate. A rejected rollout never sends anything again.
     *
     * @param int $rolloutid
     * @param int $userid Who recorded the decision.
     * @param string $note Why.
     * @return bool False when the rollout is not waiting at the gate.
     */
    public static function reject(int $rolloutid, int $userid, string $note): bool {
        return self::decide($rolloutid, $userid, $note, self::REJECTED);
    }

    /**
     * Record the gate decision.
     *
     * @param int $rolloutid
     * @param int $userid
     * @param string $note
     * @param string $newstatus approved or rejected.
     * @return bool
     */
    private static function decide(int $rolloutid, int $userid, string $note, string $newstatus): bool {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $rolloutid]);
        if (!$rollout || $rollout->status !== self::AWAITINGGATE) {
            $transaction->allow_commit();
            return false;
        }
        $now = time();
        $DB->update_record('local_inrebus_rollout', (object) [
            'id' => $rolloutid,
            'status' => $newstatus,
            'gatedby' => $userid,
            'timegated' => $now,
            'gatenote' => $note,
            'usermodified' => $userid,
            'timemodified' => $now,
        ]);
        $transaction->allow_commit();
        return true;
    }

    /**
     * Counts of rollout rows by phase and status.
     *
     * @param int $rolloutid
     * @return array ['pilot' => [status => n], 'batch' => [status => n], 'total' => [status => n]].
     */
    public static function summary(int $rolloutid): array {
        global $DB;

        $zero = array_fill_keys(self::ROWSTATUSES, 0);
        $summary = ['pilot' => $zero, 'batch' => $zero, 'total' => $zero];
        $rs = $DB->get_recordset_sql(
            'SELECT phase, status, COUNT(1) AS n
               FROM {local_inrebus_rollout_user}
              WHERE rolloutid = :r
           GROUP BY phase, status', ['r' => $rolloutid]);
        foreach ($rs as $record) {
            if (isset($summary[$record->phase][$record->status])) {
                $summary[$record->phase][$record->status] = (int) $record->n;
                $summary['total'][$record->status] += (int) $record->n;
            }
        }
        $rs->close();
        return $summary;
    }

    /**
     * Sent and failed invitations of a rollout, using the invitation email's own current status when it has one
     * (a retried email that went out is no longer a failure).
     *
     * @param int $rolloutid
     * @return array ['sent' => n, 'failed' => n].
     */
    public static function delivery_counts(int $rolloutid): array {
        global $DB;

        $counts = ['sent' => 0, 'failed' => 0];
        $rs = $DB->get_recordset_sql(
            "SELECT ru.status AS rowstatus, e.status AS emailstatus, COUNT(1) AS n
               FROM {local_inrebus_rollout_user} ru
          LEFT JOIN {local_inrebus_email} e ON e.id = ru.emailid
              WHERE ru.rolloutid = :r AND ru.status IN ('sent', 'failed')
           GROUP BY ru.status, e.status", ['r' => $rolloutid]);
        foreach ($rs as $record) {
            $status = $record->emailstatus ?? $record->rowstatus;
            $key = in_array($status, ['failed', 'gaveup'], true) ? 'failed' : 'sent';
            $counts[$key] += (int) $record->n;
        }
        $rs->close();
        return $counts;
    }

    /**
     * Follow-up list for HR: learners invited at least followupafter ago who still need attention.
     *
     * Categories:
     *  - notsignedin: invitation delivered, learner never signed in (lastaccess is 0);
     *  - addressproblem: delivery failed or was given up with a permanent error (mailer::classify_error);
     *  - delayed: delivery failed with a temporary or unknown error and is still being retried: not a wrong address;
     *  - notdelivered: given up after retries without a permanent error.
     * Learners who signed in are left out.
     *
     * In reenable mode no invitation exists, so the evidence is the mail delivery record after the switch-on:
     * a permanent Brevo event or a permanently failed email is an addressproblem, a temporary one is delayed,
     * and everyone else who has not signed in is notsignedin.
     *
     * @param int $rolloutid
     * @return \stdClass[] Rows with userid, username, firstname, lastname, email, category, errorinfo, timesent.
     */
    public static function followup(int $rolloutid): array {
        global $DB;

        $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $rolloutid], 'id, mode');
        $reenable = $rollout && $rollout->mode === self::MODE_REENABLE;
        $localevidence = $reenable ? self::local_failure_evidence($rolloutid) : [];

        $cutoff = time() - self::setting_int('followupafter', DAYSECS);
        $sql = "SELECT ru.id, ru.userid, ru.status AS rowstatus, ru.timesent, ru.emailid,
                       e.status AS emailstatus, e.errorinfo,
                       u.username, u.firstname, u.lastname, u.email, u.lastaccess
                  FROM {local_inrebus_rollout_user} ru
                  JOIN {user} u ON u.id = ru.userid
             LEFT JOIN {local_inrebus_email} e ON e.id = ru.emailid
                 WHERE ru.rolloutid = :r AND ru.status IN ('sent', 'failed')
                       AND ru.timesent > 0 AND ru.timesent <= :cutoff AND u.deleted = 0
              ORDER BY u.lastname, u.firstname, ru.id";

        $result = [];
        $rs = $DB->get_recordset_sql($sql, ['r' => $rolloutid, 'cutoff' => $cutoff]);
        foreach ($rs as $record) {
            if ((int) $record->lastaccess > 0) {
                continue;
            }
            $status = $record->emailstatus ?? $record->rowstatus;
            $errorinfo = (string) ($record->errorinfo ?? '');
            if ($reenable) {
                $evidence = self::delivery_evidence((int) $record->userid, (string) $record->email, (int) $record->timesent,
                    $localevidence);
                $category = 'notsignedin';
                if ($evidence) {
                    $category = $evidence['class'] === 'permanent' ? 'addressproblem' : 'delayed';
                    $errorinfo = $evidence['info'];
                }
            } else if ($status === 'sent') {
                $category = 'notsignedin';
            } else if (mailer::classify_error($errorinfo) === 'permanent') {
                $category = 'addressproblem';
            } else if ($status === 'gaveup') {
                $category = 'notdelivered';
            } else {
                $category = 'delayed';
            }
            $result[] = (object) [
                'userid' => (int) $record->userid,
                'username' => $record->username,
                'firstname' => $record->firstname,
                'lastname' => $record->lastname,
                'email' => $record->email,
                'category' => $category,
                'errorinfo' => $errorinfo,
                'timesent' => (int) $record->timesent,
            ];
        }
        $rs->close();
        return $result;
    }

    /**
     * Failed or given-up emails (mailer evidence) of the learners of a reenable rollout, created after their switch-on.
     *
     * @param int $rolloutid
     * @return array[] Per user id: ['class' => 'permanent'|'temporary', 'info' => string]; permanent wins.
     */
    private static function local_failure_evidence(int $rolloutid): array {
        global $DB;

        $rs = $DB->get_recordset_sql(
            "SELECT e.id, e.userid, e.errorinfo
               FROM {local_inrebus_rollout_user} ru
               JOIN {local_inrebus_email} e ON e.userid = ru.userid AND e.timecreated >= ru.timesent
              WHERE ru.rolloutid = :r AND ru.status = :sent AND ru.timesent > 0
                    AND e.status IN ('failed', 'gaveup')
           ORDER BY e.id", ['r' => $rolloutid, 'sent' => 'sent']);
        $evidence = [];
        foreach ($rs as $record) {
            $class = mailer::classify_error((string) $record->errorinfo) === 'permanent' ? 'permanent' : 'temporary';
            $current = $evidence[$record->userid]['class'] ?? null;
            if ($current !== 'permanent') {
                $evidence[$record->userid] = ['class' => $class, 'info' => (string) $record->errorinfo];
            }
        }
        $rs->close();
        return $evidence;
    }

    /**
     * Delivery evidence for one learner of a reenable rollout.
     *
     * Brevo's latest event for the address counts when the brevo module is there and configured and the event is not
     * older than the switch-on; the mailer's own failures count as well.
     *
     * @param int $userid
     * @param string $email
     * @param int $timesent When emailstop was switched off.
     * @param array $local Result of local_failure_evidence().
     * @return array|null ['class' => 'permanent'|'temporary', 'info' => string], or null without evidence of a problem.
     */
    private static function delivery_evidence(int $userid, string $email, int $timesent, array $local): ?array {
        $found = $local[$userid] ?? null;
        if ($found && $found['class'] === 'permanent') {
            return $found;
        }
        if (class_exists('\local_inrebus\local\brevo') && \local_inrebus\local\brevo::configured()) {
            $event = \local_inrebus\local\brevo::latest_event(\core_text::strtolower(trim($email)));
            if ($event && (!isset($event->eventtime) || (int) $event->eventtime >= $timesent)) {
                $class = \local_inrebus\local\brevo::classify_event((string) $event->event);
                if ($class === 'permanent' || ($class === 'temporary' && !$found)) {
                    return ['class' => $class, 'info' => trim((string) $event->event . ' ' . (string) ($event->reason ?? ''))];
                }
            }
        }
        return $found;
    }

    /**
     * Failure rate of a reenable rollout from delivery evidence, for the rollout_status check.
     *
     * @param int $rolloutid
     * @param int $limit Most switched-on learners looked at (Brevo is asked once per learner), newest first.
     * @return int[]|null ['sent' => n, 'failed' => n], the same shape as delivery_counts(): permanent evidence counts
     *                    as failed, every other switched-on learner as sent; null when
     *                    there is no evidence source (Brevo not configured and no emails recorded for them).
     */
    public static function reenable_failure_counts(int $rolloutid, int $limit = 500): ?array {
        global $DB;

        $brevo = class_exists('\local_inrebus\local\brevo') && \local_inrebus\local\brevo::configured();
        $hasemails = $DB->record_exists_sql(
            "SELECT 1
               FROM {local_inrebus_rollout_user} ru
               JOIN {local_inrebus_email} e ON e.userid = ru.userid AND e.timecreated >= ru.timesent
              WHERE ru.rolloutid = :r AND ru.status = :sent AND ru.timesent > 0", ['r' => $rolloutid, 'sent' => 'sent']);
        if (!$brevo && !$hasemails) {
            return null;
        }

        $local = self::local_failure_evidence($rolloutid);
        $rows = $DB->get_records_sql(
            "SELECT ru.id, ru.userid, ru.timesent, u.email
               FROM {local_inrebus_rollout_user} ru
               JOIN {user} u ON u.id = ru.userid
              WHERE ru.rolloutid = :r AND ru.status = :sent AND ru.timesent > 0 AND u.deleted = 0
           ORDER BY ru.id DESC", ['r' => $rolloutid, 'sent' => 'sent'], 0, $limit);
        $failed = 0;
        foreach ($rows as $row) {
            $evidence = self::delivery_evidence((int) $row->userid, (string) $row->email, (int) $row->timesent, $local);
            if ($evidence && $evidence['class'] === 'permanent') {
                $failed++;
            }
        }
        return ['sent' => count($rows) - $failed, 'failed' => $failed];
    }
}
