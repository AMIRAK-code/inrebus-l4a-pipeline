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

use core\check\result;
use local_inrebus\check\welcome_config;
use local_inrebus\observer\welcome;

/**
 * Tests for the welcome email observer and the welcome_config check (issue 4).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_inrebus\observer\welcome
 * @covers     \local_inrebus\check\welcome_config
 */
final class welcome_test extends \advanced_testcase {

    /**
     * Turn welcome emails on for the given courses.
     *
     * @param \stdClass[] $courses
     */
    private function enable_welcome(array $courses): void {
        set_config('welcomeenabled', 1, 'local_inrebus');
        set_config('welcomecourses', implode(',', array_map(fn($c) => $c->id, $courses)), 'local_inrebus');
    }

    /**
     * Welcome emails recorded for a user and course.
     *
     * @param int $userid
     * @param int $courseid
     * @return \stdClass[]
     */
    private function welcome_rows(int $userid, int $courseid): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(['welcome_new', 'welcome_course'], SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $params['courseid'] = $courseid;
        return $DB->get_records_select('local_inrebus_email', "userid = :userid AND courseid = :courseid AND kind $insql",
            $params, 'id ASC');
    }

    /**
     * An enrolment created event for a learner already enrolled.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @return \core\event\user_enrolment_created
     */
    private function enrolment_event(\stdClass $user, \stdClass $course): \core\event\user_enrolment_created {
        global $DB;
        $ue = $DB->get_record_sql('SELECT ue.* FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                    WHERE ue.userid = :u AND e.courseid = :c', ['u' => $user->id, 'c' => $course->id]);
        return \core\event\user_enrolment_created::create([
            'objectid' => $ue->id,
            'courseid' => $course->id,
            'context' => \context_course::instance($course->id),
            'relateduserid' => $user->id,
            'other' => ['enrol' => 'manual'],
        ]);
    }

    /**
     * One welcome email per learner and course, even if the event repeats.
     */
    public function test_welcome_sent_once_per_course(): void {
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $other = $generator->create_course();
        $this->enable_welcome([$course, $other]);
        $user = $generator->create_user();

        $generator->enrol_user($user->id, $course->id);
        $rows = $this->welcome_rows($user->id, $course->id);
        $this->assertCount(1, $rows);
        $this->assertSame('sent', reset($rows)->status);

        // The same event again sends nothing.
        welcome::user_enrolment_created($this->enrolment_event($user, $course));
        $this->assertCount(1, $this->welcome_rows($user->id, $course->id));

        // A different listed course is a separate welcome.
        $generator->enrol_user($user->id, $other->id);
        $this->assertCount(1, $this->welcome_rows($user->id, $other->id));
        $this->assertCount(2, $sink->get_messages());
        $sink->close();
    }

    /**
     * New learners get welcome_new, learners who already signed in get welcome_course.
     */
    public function test_new_versus_existing_learner(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->enable_welcome([$course]);

        $newuser = $generator->create_user();
        $existing = $generator->create_user();
        $DB->set_field('user', 'lastaccess', time() - DAYSECS, ['id' => $existing->id]);

        $generator->enrol_user($newuser->id, $course->id);
        $generator->enrol_user($existing->id, $course->id);

        $newrows = $this->welcome_rows($newuser->id, $course->id);
        $existingrows = $this->welcome_rows($existing->id, $course->id);
        $this->assertSame('welcome_new', reset($newrows)->kind);
        $this->assertSame('welcome_course', reset($existingrows)->kind);
        $sink->close();
    }

    /**
     * Nothing is sent when welcome emails are off, the course is not listed, or the user cannot receive email.
     */
    public function test_nothing_sent_when_off_unlisted_or_unreachable(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $generator = $this->getDataGenerator();
        $listed = $generator->create_course();
        $unlisted = $generator->create_course();
        $user = $generator->create_user();

        // Off.
        set_config('welcomeenabled', 0, 'local_inrebus');
        set_config('welcomecourses', (string) $listed->id, 'local_inrebus');
        $generator->enrol_user($user->id, $listed->id);
        $this->assertCount(0, $this->welcome_rows($user->id, $listed->id));

        // On, but the course is not listed.
        $this->enable_welcome([$listed]);
        $generator->enrol_user($user->id, $unlisted->id);
        $this->assertCount(0, $this->welcome_rows($user->id, $unlisted->id));

        // Suspended user and user without an email.
        $suspended = $generator->create_user(['suspended' => 1]);
        $noemail = $generator->create_user();
        $DB->set_field('user', 'email', '', ['id' => $noemail->id]);
        $generator->enrol_user($suspended->id, $listed->id);
        $generator->enrol_user($noemail->id, $listed->id);
        $this->assertCount(0, $this->welcome_rows($suspended->id, $listed->id));
        $this->assertCount(0, $this->welcome_rows($noemail->id, $listed->id));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * The check reports each setup problem with the right status.
     */
    public function test_check_statuses(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $check = new welcome_config();

        set_config('welcomeenabled', 0, 'local_inrebus');
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        set_config('welcomeenabled', 1, 'local_inrebus');
        set_config('welcomecourses', '', 'local_inrebus');
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        set_config('welcomecourses', $course->id . ',99999', 'local_inrebus');
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        // Listed course with the core welcome email on: two emails per learner.
        set_config('welcomecourses', (string) $course->id, 'local_inrebus');
        set_config('helpdeskurl', 'https://help.example.com', 'local_inrebus');
        $DB->set_field('enrol', 'customint1', ENROL_SEND_EMAIL_FROM_NOREPLY, ['courseid' => $course->id, 'enrol' => 'manual']);
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        $DB->set_field('enrol', 'customint1', ENROL_DO_NOT_SEND_EMAIL, ['courseid' => $course->id, 'enrol' => 'manual']);
        $this->assertSame(result::OK, $check->get_result()->get_status());

        set_config('helpdeskurl', '', 'local_inrebus');
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
    }

    /**
     * The disablecorewelcome fix: the dry run changes nothing, the real run touches only listed courses.
     */
    public function test_fix_disablecorewelcome(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $listed = $generator->create_course();
        $unlisted = $generator->create_course();
        $this->enable_welcome([$listed]);
        $DB->set_field('enrol', 'customint1', ENROL_SEND_EMAIL_FROM_NOREPLY, ['enrol' => 'manual']);
        $check = new welcome_config();

        $this->assertArrayHasKey('disablecorewelcome', $check->get_fixes());

        $dry = $check->fix('disablecorewelcome', true);
        $this->assertTrue($dry->success);
        $this->assertSame(1, $dry->affected);
        $this->assertCount(1, $dry->details);
        $this->assertSame((string) ENROL_SEND_EMAIL_FROM_NOREPLY,
            (string) $DB->get_field('enrol', 'customint1', ['courseid' => $listed->id, 'enrol' => 'manual']));

        $real = $check->fix('disablecorewelcome', false);
        $this->assertTrue($real->success);
        $this->assertSame(1, $real->affected);
        $this->assertSame((string) ENROL_DO_NOT_SEND_EMAIL,
            (string) $DB->get_field('enrol', 'customint1', ['courseid' => $listed->id, 'enrol' => 'manual']));
        $this->assertSame((string) ENROL_SEND_EMAIL_FROM_NOREPLY,
            (string) $DB->get_field('enrol', 'customint1', ['courseid' => $unlisted->id, 'enrol' => 'manual']));

        // Idempotent.
        $again = $check->fix('disablecorewelcome', false);
        $this->assertTrue($again->success);
        $this->assertSame(0, $again->affected);
    }

    /**
     * The fix refuses to run while the INREBUS welcome email is off.
     */
    public function test_fix_refused_when_welcome_off(): void {
        $this->resetAfterTest();
        set_config('welcomeenabled', 0, 'local_inrebus');
        $result = (new welcome_config())->fix('disablecorewelcome', false);
        $this->assertFalse($result->success);
    }

    /**
     * The Dussmann profile uses core's enrolment welcome: this observer sends nothing.
     */
    public function test_dussmann_profile_sends_nothing(): void {
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->enable_welcome([$course]);
        set_config('siteprofile', 'dussmann', 'local_inrebus');
        $user = $generator->create_user();

        $generator->enrol_user($user->id, $course->id);
        $this->assertCount(0, $this->welcome_rows($user->id, $course->id));
        $this->assertCount(0, $sink->get_messages());

        // The L4ALL profile still sends.
        set_config('siteprofile', 'l4a', 'local_inrebus');
        $other = $generator->create_user();
        $generator->enrol_user($other->id, $course->id);
        $this->assertCount(1, $this->welcome_rows($other->id, $course->id));
        $sink->close();
    }
}
