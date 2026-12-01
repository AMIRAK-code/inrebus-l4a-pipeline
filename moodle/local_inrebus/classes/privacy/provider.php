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

namespace local_inrebus\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for local_inrebus.
 *
 * Everything is stored in the system context. Emails and rollout invitations of a user are exported
 * and deleted. The audit trail keeps its rows but loses the user id.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {

    /**
     * Describe the data stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_inrebus_email', [
            'userid' => 'privacy:metadata:email:userid',
            'kind' => 'privacy:metadata:email:kind',
            'courseid' => 'privacy:metadata:email:courseid',
            'subject' => 'privacy:metadata:email:subject',
            'body' => 'privacy:metadata:email:body',
            'errorinfo' => 'privacy:metadata:email:errorinfo',
            'status' => 'privacy:metadata:email:status',
            'timecreated' => 'privacy:metadata:email:timecreated',
        ], 'privacy:metadata:email');

        $collection->add_database_table('local_inrebus_rollout_user', [
            'userid' => 'privacy:metadata:rolloutuser:userid',
            'status' => 'privacy:metadata:rolloutuser:status',
            'timesent' => 'privacy:metadata:rolloutuser:timesent',
        ], 'privacy:metadata:rolloutuser');

        $collection->add_database_table('local_inrebus_rollout', [
            'gatedby' => 'privacy:metadata:rollout:gatedby',
            'usermodified' => 'privacy:metadata:rollout:usermodified',
            'name' => 'privacy:metadata:rollout:name',
            'status' => 'privacy:metadata:rollout:status',
            'gatenote' => 'privacy:metadata:rollout:gatenote',
            'timegated' => 'privacy:metadata:rollout:timegated',
        ], 'privacy:metadata:rollout');

        $collection->add_database_table('local_inrebus_fixlog', [
            'userid' => 'privacy:metadata:fixlog:userid',
            'checkid' => 'privacy:metadata:fixlog:checkid',
            'fixid' => 'privacy:metadata:fixlog:fixid',
            'dryrun' => 'privacy:metadata:fixlog:dryrun',
            'success' => 'privacy:metadata:fixlog:success',
            'affected' => 'privacy:metadata:fixlog:affected',
            'timecreated' => 'privacy:metadata:fixlog:timecreated',
        ], 'privacy:metadata:fixlog');

        return $collection;
    }

    /**
     * The system context holds the data of every user who has any.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();
        $has = $DB->record_exists('local_inrebus_email', ['userid' => $userid])
            || $DB->record_exists('local_inrebus_rollout_user', ['userid' => $userid])
            || $DB->record_exists('local_inrebus_fixlog', ['userid' => $userid])
            || $DB->record_exists('local_inrebus_rollout', ['gatedby' => $userid])
            || $DB->record_exists('local_inrebus_rollout', ['usermodified' => $userid]);
        if ($has) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Users who have data in the system context.
     *
     * @param userlist $userlist
     * @return void
     */
    public static function get_users_in_context(userlist $userlist) {
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_inrebus_email}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_inrebus_rollout_user}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_inrebus_fixlog} WHERE userid > 0', []);
        $userlist->add_from_sql('gatedby', 'SELECT gatedby FROM {local_inrebus_rollout} WHERE gatedby > 0', []);
        $userlist->add_from_sql('usermodified', 'SELECT usermodified FROM {local_inrebus_rollout} WHERE usermodified > 0', []);
    }

    /**
     * Export the emails and rollout invitations of the user.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $systemid = \context_system::instance()->id;
        if (!in_array($systemid, $contextlist->get_contextids())) {
            return;
        }
        $userid = $contextlist->get_user()->id;
        $context = \context_system::instance();
        $base = [get_string('pluginname', 'local_inrebus')];

        $emails = [];
        $rs = $DB->get_recordset('local_inrebus_email', ['userid' => $userid], 'timecreated, id');
        foreach ($rs as $row) {
            $emails[] = (object) [
                'kind' => $row->kind,
                'courseid' => (int) $row->courseid,
                'subject' => $row->subject,
                'body' => $row->body,
                'errorinfo' => $row->errorinfo,
                'status' => $row->status,
                'timecreated' => transform::datetime($row->timecreated),
            ];
        }
        $rs->close();
        if ($emails) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('system_privacy_emails', 'local_inrebus')]),
                (object) ['emails' => $emails]);
        }

        $rollouts = [];
        $sql = "SELECT ru.id, ru.status, ru.timesent, r.name AS rolloutname
                  FROM {local_inrebus_rollout_user} ru
             LEFT JOIN {local_inrebus_rollout} r ON r.id = ru.rolloutid
                 WHERE ru.userid = :userid
              ORDER BY ru.id";
        $rs = $DB->get_recordset_sql($sql, ['userid' => $userid]);
        foreach ($rs as $row) {
            $rollouts[] = (object) [
                'rollout' => $row->rolloutname,
                'status' => $row->status,
                'timesent' => $row->timesent ? transform::datetime($row->timesent) : null,
            ];
        }
        $rs->close();
        if ($rollouts) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('system_privacy_rollouts', 'local_inrebus')]),
                (object) ['rollouts' => $rollouts]);
        }

        // Fixes the user ran (the audit trail).
        $fixes = [];
        $rs = $DB->get_recordset('local_inrebus_fixlog', ['userid' => $userid], 'timecreated, id');
        foreach ($rs as $row) {
            $fixes[] = (object) [
                'checkid' => $row->checkid,
                'fixid' => $row->fixid,
                'dryrun' => (int) $row->dryrun,
                'success' => (int) $row->success,
                'affected' => (int) $row->affected,
                'timecreated' => transform::datetime($row->timecreated),
            ];
        }
        $rs->close();
        if ($fixes) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('system_privacy_fixes', 'local_inrebus')]),
                (object) ['fixes' => $fixes]);
        }

        // Rollouts the user approved, rejected or last changed.
        $gates = [];
        $rs = $DB->get_recordset_select('local_inrebus_rollout', 'gatedby = :u1 OR usermodified = :u2',
            ['u1' => $userid, 'u2' => $userid], 'id');
        foreach ($rs as $row) {
            $gates[] = (object) [
                'name' => $row->name,
                'status' => $row->status,
                'gatedbyyou' => (int) ($row->gatedby == $userid),
                'gatenote' => $row->gatenote,
                'timegated' => $row->timegated ? transform::datetime($row->timegated) : null,
            ];
        }
        $rs->close();
        if ($gates) {
            writer::with_context($context)->export_data(
                array_merge($base, [get_string('system_privacy_gates', 'local_inrebus')]),
                (object) ['rollouts' => $gates]);
        }
    }

    /**
     * Delete the data of every user in the system context.
     *
     * @param \context $context
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if (!$context instanceof \context_system) {
            return;
        }
        $DB->delete_records('local_inrebus_email');
        $DB->delete_records('local_inrebus_rollout_user');
        $DB->set_field_select('local_inrebus_fixlog', 'userid', 0, 'userid <> 0');
        $DB->set_field_select('local_inrebus_rollout', 'gatedby', 0, 'gatedby <> 0');
        $DB->set_field_select('local_inrebus_rollout', 'usermodified', 0, 'usermodified <> 0');
    }

    /**
     * Delete the data of one user.
     *
     * @param approved_contextlist $contextlist
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        if (!in_array(\context_system::instance()->id, $contextlist->get_contextids())) {
            return;
        }
        self::delete_for_userids([(int) $contextlist->get_user()->id]);
    }

    /**
     * Delete the data of several users in the system context.
     *
     * @param approved_userlist $userlist
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        self::delete_for_userids(array_map('intval', $userlist->get_userids()));
    }

    /**
     * Delete emails and rollout invitations of the users, and anonymise the audit references.
     *
     * @param int[] $userids
     * @return void
     */
    private static function delete_for_userids(array $userids): void {
        global $DB;

        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('local_inrebus_email', "userid $insql", $params);
        $DB->delete_records_select('local_inrebus_rollout_user', "userid $insql", $params);
        $DB->set_field_select('local_inrebus_fixlog', 'userid', 0, "userid $insql", $params);
        $DB->set_field_select('local_inrebus_rollout', 'gatedby', 0, "gatedby $insql", $params);
        $DB->set_field_select('local_inrebus_rollout', 'usermodified', 0, "usermodified $insql", $params);
    }
}
