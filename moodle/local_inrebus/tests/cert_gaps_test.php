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
use local_inrebus\check\certificate_gaps;
use local_inrebus\local\cert_gaps;

/**
 * Tests for the certificate gap finder and its check (issue 2).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_inrebus\local\cert_gaps
 * @covers     \local_inrebus\check\certificate_gaps
 */
final class cert_gaps_test extends \advanced_testcase {

    /**
     * Record a completed course for a user.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $time Completion time; 0 means not completed.
     */
    private function complete(int $userid, int $courseid, int $time = 1700000000): void {
        global $DB;
        $DB->insert_record('course_completions', (object) [
            'userid' => $userid, 'course' => $courseid, 'timeenrolled' => 0, 'timestarted' => 0,
            'timecompleted' => $time ?: null, 'reaggregate' => 0,
        ]);
    }

    /**
     * Required fields are parsed and unknown names are reported.
     */
    public function test_required_fields(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'taxcode', 'name' => 'Tax code']);

        set_config('requiredfields', "firstname\n city \nprofile_field_taxcode\nbogus\nprofile_field_nothere\nfirstname", 'local_inrebus');
        $config = cert_gaps::required_fields();

        $this->assertSame(['firstname', 'city', 'profile_field_taxcode'], array_column($config['fields'], 'name'));
        $this->assertSame(['core', 'core', 'profile'], array_column($config['fields'], 'type'));
        $this->assertSame('Tax code', $config['fields'][2]['label']);
        $this->assertSame(['bogus', 'profile_field_nothere'], $config['errors']);

        set_config('requiredfields', '', 'local_inrebus');
        $this->assertSame(['fields' => [], 'errors' => []], cert_gaps::required_fields());
    }

    /**
     * Core and profile gaps are found; complete, incomplete-course, suspended and deleted users are not.
     */
    public function test_find_and_count(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $generator->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'taxcode', 'name' => 'Tax code']);
        set_config('requiredfields', "idnumber\nprofile_field_taxcode", 'local_inrebus');

        $course1 = $generator->create_course(['fullname' => 'Alpha']);
        $course2 = $generator->create_course(['fullname' => 'Beta']);

        $both = $generator->create_user(['idnumber' => '']);
        $profileonly = $generator->create_user(['idnumber' => 'A1']);
        $coreonly = $generator->create_user(['idnumber' => '', 'profile_field_taxcode' => 'ABC']);
        $fine = $generator->create_user(['idnumber' => 'A2', 'profile_field_taxcode' => 'XYZ']);
        $blank = $generator->create_user(['idnumber' => 'A3', 'profile_field_taxcode' => '  ']);
        $suspended = $generator->create_user(['idnumber' => '', 'suspended' => 1]);
        $notcompleted = $generator->create_user(['idnumber' => '']);

        $this->complete($both->id, $course1->id);
        $this->complete($both->id, $course2->id);
        $this->complete($profileonly->id, $course1->id);
        $this->complete($coreonly->id, $course1->id);
        $this->complete($fine->id, $course1->id);
        $this->complete($blank->id, $course1->id);
        $this->complete($suspended->id, $course1->id);
        $this->complete($notcompleted->id, $course1->id, 0);

        $rows = cert_gaps::find();
        $this->assertCount(5, $rows);
        $this->assertSame(5, cert_gaps::count());

        $found = [];
        foreach ($rows as $row) {
            $found[$row->userid . ':' . $row->courseid] = $row->missingnames;
        }
        $this->assertSame(['idnumber', 'profile_field_taxcode'], $found[$both->id . ':' . $course1->id]);
        $this->assertSame(['idnumber', 'profile_field_taxcode'], $found[$both->id . ':' . $course2->id]);
        $this->assertSame(['profile_field_taxcode'], $found[$profileonly->id . ':' . $course1->id]);
        $this->assertSame(['idnumber'], $found[$coreonly->id . ':' . $course1->id]);
        $this->assertSame(['profile_field_taxcode'], $found[$blank->id . ':' . $course1->id]);
        $this->assertArrayNotHasKey($fine->id . ':' . $course1->id, $found);
        $this->assertArrayNotHasKey($suspended->id . ':' . $course1->id, $found);
        $this->assertArrayNotHasKey($notcompleted->id . ':' . $course1->id, $found);

        // Course filter and paging.
        $this->assertSame(1, cert_gaps::count($course2->id));
        $this->assertCount(2, cert_gaps::find(null, 0, 2));
        $this->assertCount(2, cert_gaps::find(null, 3, 2));
        $this->assertCount(1, cert_gaps::find(null, 4, 10));
        $this->assertSame([], cert_gaps::find($course2->id, 1, 10));

        // Deleted users drop out.
        delete_user($both);
        $this->assertSame(3, cert_gaps::count());
    }

    /**
     * Nothing is listed when no field is required or the only field is unknown.
     */
    public function test_find_without_valid_fields(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user(['idnumber' => '']);
        $this->complete($user->id, $course->id);

        set_config('requiredfields', '', 'local_inrebus');
        $this->assertSame([], cert_gaps::find());
        set_config('requiredfields', 'bogus', 'local_inrebus');
        $this->assertSame(0, cert_gaps::count());
    }

    /**
     * Check statuses: INFO, ERROR, WARNING, OK.
     */
    public function test_check_statuses(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $check = new certificate_gaps();
        $this->assertSame('certs', $check->get_area());
        $this->assertSame([], $check->get_fixes());

        set_config('requiredfields', '', 'local_inrebus');
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        set_config('requiredfields', "idnumber\nbogus", 'local_inrebus');
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        set_config('requiredfields', 'idnumber', 'local_inrebus');
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $course = $generator->create_course();
        $user = $generator->create_user(['idnumber' => '']);
        $this->complete($user->id, $course->id);
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('1 learner', $result->get_summary());
        $this->assertStringContainsString(s(fullname($user)), $result->get_details());

        $this->assertStringContainsString('/local/inrebus/certs.php', $check->get_action_link()->url->out(false));
    }

    /**
     * Details list at most 20 rows and say how many more there are.
     */
    public function test_check_caps_details(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        set_config('requiredfields', 'idnumber', 'local_inrebus');
        $course = $generator->create_course();
        for ($i = 0; $i < 23; $i++) {
            $user = $generator->create_user(['idnumber' => '']);
            $this->complete($user->id, $course->id);
        }
        $result = (new certificate_gaps())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertSame(60, substr_count($result->get_details(), '<td'), '20 data rows of 3 cells');
        $this->assertStringContainsString('3 more', $result->get_details());
    }
}
