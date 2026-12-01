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

namespace local_inrebus;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_inrebus\privacy\provider;

/**
 * Privacy provider tests.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_inrebus\privacy\provider
 */
final class privacy_test extends \core_privacy\tests\provider_testcase {

    /**
     * Create one user with an email, a rollout invitation, a fix log row and rollout references.
     *
     * @return \stdClass The user.
     */
    private function create_data(): \stdClass {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $now = time();
        $DB->insert_record('local_inrebus_email', (object) [
            'userid' => $user->id, 'kind' => 'welcome_new', 'courseid' => 0, 'subject' => 'Welcome',
            'body' => 'Hello there', 'errorinfo' => '550 no such user', 'status' => 'failed', 'attempts' => 1,
            'nextretry' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $rolloutid = $DB->insert_record('local_inrebus_rollout', (object) [
            'name' => 'Pilot rollout', 'cohortid' => 0, 'courseid' => 0,
            'gatedby' => $user->id, 'usermodified' => $user->id, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $DB->insert_record('local_inrebus_rollout_user', (object) [
            'rolloutid' => $rolloutid, 'userid' => $user->id, 'phase' => 'pilot', 'batchno' => 0,
            'status' => 'sent', 'emailid' => 0, 'timesent' => $now,
        ]);
        $DB->insert_record('local_inrebus_fixlog', (object) [
            'checkid' => 'task_failures', 'fixid' => 'clearfaildelay', 'userid' => $user->id, 'dryrun' => 1,
            'success' => 1, 'affected' => 0, 'message' => 'x', 'timecreated' => $now,
        ]);
        return $user;
    }

    /**
     * The metadata names every table with personal data.
     */
    public function test_get_metadata(): void {
        $collection = provider::get_metadata(new collection('local_inrebus'));
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        foreach (['local_inrebus_email', 'local_inrebus_rollout_user', 'local_inrebus_rollout', 'local_inrebus_fixlog'] as $table) {
            $this->assertContains($table, $names);
        }
    }

    /**
     * A user with data is found in the system context; a user without is not.
     */
    public function test_get_contexts_for_userid(): void {
        $this->resetAfterTest();
        $user = $this->create_data();
        $other = $this->getDataGenerator()->create_user();

        $contextids = $this->get_contexts_for_userid($user->id, 'local_inrebus')->get_contextids();
        $this->assertEquals([\context_system::instance()->id], array_map('intval', $contextids));
        $this->assertEmpty($this->get_contexts_for_userid($other->id, 'local_inrebus')->get_contextids());
    }

    /**
     * Emails and rollout invitations are exported.
     */
    public function test_export_user_data(): void {
        $this->resetAfterTest();
        $user = $this->create_data();
        $this->create_data(); // Someone else's data must not leak into the export.

        $this->export_all_data_for_user($user->id, 'local_inrebus');
        $writer = writer::with_context(\context_system::instance());
        $this->assertTrue($writer->has_any_data());

        $base = get_string('pluginname', 'local_inrebus');
        $emails = $writer->get_data([$base, get_string('system_privacy_emails', 'local_inrebus')]);
        $this->assertCount(1, $emails->emails);
        $this->assertSame('Welcome', $emails->emails[0]->subject);
        $this->assertSame('Hello there', $emails->emails[0]->body);
        $this->assertSame('550 no such user', $emails->emails[0]->errorinfo);

        $rollouts = $writer->get_data([$base, get_string('system_privacy_rollouts', 'local_inrebus')]);
        $this->assertCount(1, $rollouts->rollouts);
        $this->assertSame('Pilot rollout', $rollouts->rollouts[0]->rollout);
        $this->assertSame('sent', $rollouts->rollouts[0]->status);
    }

    /**
     * Deleting one user removes their emails and invitations and detaches the audit rows.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->create_data();
        $other = $this->create_data();

        $list = new approved_contextlist($user, 'local_inrebus', [\context_system::instance()->id]);
        provider::delete_data_for_user($list);

        $this->assertFalse($DB->record_exists('local_inrebus_email', ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists('local_inrebus_rollout_user', ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists('local_inrebus_fixlog', ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists('local_inrebus_rollout', ['gatedby' => $user->id]));
        $this->assertFalse($DB->record_exists('local_inrebus_rollout', ['usermodified' => $user->id]));
        // The audit rows stay, without the user.
        $this->assertTrue($DB->record_exists('local_inrebus_fixlog', ['userid' => 0]));
        $this->assertTrue($DB->record_exists('local_inrebus_rollout', ['gatedby' => 0]));

        // The other user is untouched.
        $this->assertTrue($DB->record_exists('local_inrebus_email', ['userid' => $other->id]));
        $this->assertTrue($DB->record_exists('local_inrebus_rollout_user', ['userid' => $other->id]));
        $this->assertTrue($DB->record_exists('local_inrebus_fixlog', ['userid' => $other->id]));
        $this->assertTrue($DB->record_exists('local_inrebus_rollout', ['gatedby' => $other->id]));
    }

    /**
     * Deleting for a context other than the system context does nothing.
     */
    public function test_delete_ignores_other_contexts(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->create_data();
        $course = $this->getDataGenerator()->create_course();

        $list = new approved_contextlist($user, 'local_inrebus', [\context_course::instance($course->id)->id]);
        provider::delete_data_for_user($list);
        provider::delete_data_for_all_users_in_context(\context_course::instance($course->id));
        $this->assertTrue($DB->record_exists('local_inrebus_email', ['userid' => $user->id]));
    }

    /**
     * Deleting everything in the system context.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        $this->resetAfterTest();
        $this->create_data();
        $this->create_data();

        provider::delete_data_for_all_users_in_context(\context_system::instance());

        $this->assertSame(0, $DB->count_records('local_inrebus_email'));
        $this->assertSame(0, $DB->count_records('local_inrebus_rollout_user'));
        $this->assertSame(0, $DB->count_records_select('local_inrebus_fixlog', 'userid <> 0'));
        $this->assertSame(0, $DB->count_records_select('local_inrebus_rollout', 'gatedby <> 0 OR usermodified <> 0'));
    }

    /**
     * Users in a context and deleting several at once.
     */
    public function test_userlist(): void {
        global $DB;
        $this->resetAfterTest();
        $one = $this->create_data();
        $two = $this->create_data();
        $none = $this->getDataGenerator()->create_user();
        $context = \context_system::instance();

        $userlist = new userlist($context, 'local_inrebus');
        provider::get_users_in_context($userlist);
        $ids = array_map('intval', $userlist->get_userids());
        $this->assertContains((int) $one->id, $ids);
        $this->assertContains((int) $two->id, $ids);
        $this->assertNotContains((int) $none->id, $ids);

        $course = $this->getDataGenerator()->create_course();
        $empty = new userlist(\context_course::instance($course->id), 'local_inrebus');
        provider::get_users_in_context($empty);
        $this->assertCount(0, $empty->get_userids());

        provider::delete_data_for_users(new approved_userlist($context, 'local_inrebus', [$one->id]));
        $this->assertFalse($DB->record_exists('local_inrebus_email', ['userid' => $one->id]));
        $this->assertTrue($DB->record_exists('local_inrebus_email', ['userid' => $two->id]));
    }
}
