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
use local_inrebus\check\scorm_lost_completion;
use local_inrebus\check\scorm_settings;

/**
 * Tests for the SCORM checks and fixes (issue 7).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_inrebus\check\scorm_settings
 * @covers     \local_inrebus\check\scorm_lost_completion
 */
final class scorm_test extends \advanced_testcase {

    /**
     * Course with completion, a SCORM activity with risky settings and one learner whose attempt 1 is
     * completed and attempt 2 is incomplete. No completion row exists, as if the update had been missed.
     *
     * @return array [course, scorm record, cm, user]
     */
    private function setup_scenario(): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/scorm/locallib.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = 1;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $scorm = $generator->create_module('scorm', ['course' => $course->id, 'name' => 'Pensa test']);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id, false, MUST_EXIST);

        $DB->update_record('scorm', (object) [
            'id' => $scorm->id,
            'forcenewattempt' => 2,
            'whatgrade' => 1,
            'maxattempt' => 0,
            'completionstatusrequired' => 6,
            'completionscorerequired' => null,
            'completionstatusallscos' => 0,
        ]);
        $DB->set_field('course_modules', 'completion', COMPLETION_TRACKING_AUTOMATIC, ['id' => $cm->id]);
        rebuild_course_cache($course->id, true);

        $user = $generator->create_and_enrol($course, 'student');
        $sco = $DB->get_record('scorm_scoes', ['scorm' => $scorm->id, 'scormtype' => 'sco'],
            '*', IGNORE_MULTIPLE);
        $this->assertNotEmpty($sco);

        $elementid = scorm_get_elementid('cmi.core.lesson_status');
        foreach ([1 => 'completed', 2 => 'incomplete'] as $number => $status) {
            $attemptid = $DB->insert_record('scorm_attempt', (object) [
                'userid' => $user->id, 'scormid' => $scorm->id, 'attempt' => $number,
            ]);
            $DB->insert_record('scorm_scoes_value', (object) [
                'scoid' => $sco->id, 'attemptid' => $attemptid, 'elementid' => $elementid,
                'value' => $status, 'timemodified' => time(),
            ]);
        }
        return [$course, $DB->get_record('scorm', ['id' => $scorm->id], '*', MUST_EXIST), $cm, $user];
    }

    /**
     * A default SCORM activity raises nothing.
     */
    public function test_checks_ok_for_default_scorm(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('scorm', ['course' => $course->id,
            'forcenewattempt' => 0, 'whatgrade' => 0]);

        $this->assertSame(result::OK, (new scorm_settings())->get_result()->get_status());
        $this->assertSame(result::OK, (new scorm_lost_completion())->get_result()->get_status());
    }

    /**
     * The settings check flags the risky combination and ignores hidden activities.
     */
    public function test_settings_check_warns(): void {
        global $DB;
        [$course, $scorm, $cm] = $this->setup_scenario();

        $result = (new scorm_settings())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString(s($course->fullname), $result->get_details());
        $this->assertStringContainsString('Pensa test', $result->get_details());

        $DB->set_field('course_modules', 'visible', 0, ['id' => $cm->id]);
        $this->assertSame(result::OK, (new scorm_settings())->get_result()->get_status());
    }

    /**
     * Dry run changes nothing, the real run applies the safe values and keeps attempt data.
     */
    public function test_applysafe_fix(): void {
        global $DB;
        [, $scorm] = $this->setup_scenario();
        set_config('scormsafeforcenewattempt', 0, 'local_inrebus');
        set_config('scormsafewhatgrade', 0, 'local_inrebus');
        $check = new scorm_settings();
        $attempts = $DB->count_records('scorm_attempt');
        $values = $DB->count_records('scorm_scoes_value');

        $dry = $check->fix('applysafe', true);
        $this->assertTrue($dry->success);
        $this->assertSame(1, $dry->affected);
        $this->assertCount(1, $dry->details);
        $row = $DB->get_record('scorm', ['id' => $scorm->id]);
        $this->assertEquals(2, $row->forcenewattempt);
        $this->assertEquals(1, $row->whatgrade);

        $real = $check->fix('applysafe', false);
        $this->assertTrue($real->success);
        $this->assertSame(1, $real->affected);
        $row = $DB->get_record('scorm', ['id' => $scorm->id]);
        $this->assertEquals(0, $row->forcenewattempt);
        $this->assertEquals(0, $row->whatgrade);
        $this->assertSame($attempts, $DB->count_records('scorm_attempt'));
        $this->assertSame($values, $DB->count_records('scorm_scoes_value'));

        // Idempotent: nothing left to change, and the check is quiet.
        $again = $check->fix('applysafe', false);
        $this->assertSame(0, $again->affected);
        $this->assertSame(result::OK, $check->get_result()->get_status());
    }

    /**
     * A finished attempt without a completion row is reported and recalculated.
     */
    public function test_lost_completion_check_and_fix(): void {
        global $DB;
        [$course, $scorm, $cm, $user] = $this->setup_scenario();
        $check = new scorm_lost_completion();

        $result = $check->get_result();
        $this->assertSame(result::ERROR, $result->get_status());
        $this->assertStringContainsString(s(fullname($user)), $result->get_details());
        $this->assertStringContainsString('Pensa test', $result->get_details());

        $dry = $check->fix('recalculate', true);
        $this->assertTrue($dry->success);
        $this->assertSame(1, $dry->affected);
        $this->assertCount(1, $dry->details);
        $this->assertFalse($DB->record_exists('course_modules_completion',
            ['coursemoduleid' => $cm->id, 'userid' => $user->id]));
        $this->assertSame(2, $DB->count_records('scorm_attempt', ['scormid' => $scorm->id]));

        $real = $check->fix('recalculate', false);
        $this->assertTrue($real->success);
        $this->assertSame(1, $real->affected);
        $state = $DB->get_field('course_modules_completion', 'completionstate',
            ['coursemoduleid' => $cm->id, 'userid' => $user->id]);
        $this->assertContains((int) $state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS]);
        $this->assertSame(2, $DB->count_records('scorm_attempt', ['scormid' => $scorm->id]));
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $none = $check->fix('recalculate', false);
        $this->assertTrue($none->success);
        $this->assertSame(0, $none->affected);
    }

    /**
     * An activity where the learner has only an unfinished attempt is not reported.
     */
    public function test_unfinished_attempt_is_not_lost(): void {
        global $DB;
        [, $scorm, , $user] = $this->setup_scenario();
        $attemptids = $DB->get_fieldset_select('scorm_attempt', 'id', 'scormid = ? AND attempt = 1', [$scorm->id]);
        [$insql, $params] = $DB->get_in_or_equal($attemptids);
        $DB->delete_records_select('scorm_scoes_value', "attemptid $insql", $params);

        $this->assertSame(result::OK, (new scorm_lost_completion())->get_result()->get_status());
    }
}
