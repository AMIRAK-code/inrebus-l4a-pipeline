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
use local_inrebus\check\rollout_status;
use local_inrebus\local\rollout_manager;

/**
 * Tests for invitation rollouts (issue 6): pilot, gate, batches, follow-up, check and fixes.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_inrebus\local\rollout_manager
 * @covers     \local_inrebus\task\process_rollouts
 * @covers     \local_inrebus\check\rollout_status
 */
#[\PHPUnit\Framework\Attributes\CoversClass(rollout_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_inrebus\task\process_rollouts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(rollout_status::class)]
final class rollout_test extends \advanced_testcase {

    /**
     * Build a course, a cohort and enrolled cohort members, and a draft rollout.
     *
     * @param int $members Enrolled, active cohort members.
     * @param int $pilotsize
     * @param int $batchsize
     * @return array [rolloutid, users, course, cohort]
     */
    private function make_rollout(int $members, int $pilotsize, int $batchsize): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $cohort = $generator->create_cohort();
        $users = [];
        for ($i = 0; $i < $members; $i++) {
            $users[] = $this->add_member($cohort, $course);
        }
        $admin = get_admin();
        $rolloutid = rollout_manager::create('Test rollout', $cohort->id, $course->id, $pilotsize, $batchsize, $admin->id);
        return [$rolloutid, $users, $course, $cohort];
    }

    /**
     * Create a user, add it to the cohort and optionally enrol it in the course.
     *
     * @param \stdClass $cohort
     * @param \stdClass|null $course Null to leave the user unenrolled.
     * @param array $userdata
     * @return \stdClass
     */
    private function add_member(\stdClass $cohort, ?\stdClass $course, array $userdata = []): \stdClass {
        global $DB;
        $generator = $this->getDataGenerator();
        $user = $generator->create_user($userdata);
        $DB->insert_record('cohort_members', (object) ['cohortid' => $cohort->id, 'userid' => $user->id, 'timeadded' => time()]);
        if ($course) {
            $generator->enrol_user($user->id, $course->id);
        }
        return $user;
    }

    /**
     * Rollout rows keyed by user id.
     *
     * @param int $rolloutid
     * @return \stdClass[]
     */
    private function rows(int $rolloutid): array {
        global $DB;
        $rows = [];
        foreach ($DB->get_records('local_inrebus_rollout_user', ['rolloutid' => $rolloutid], 'id ASC') as $row) {
            $rows[$row->userid] = $row;
        }
        return $rows;
    }

    /**
     * Status of a rollout.
     *
     * @param int $rolloutid
     * @return string
     */
    private function rollout_status(int $rolloutid): string {
        global $DB;
        return $DB->get_field('local_inrebus_rollout', 'status', ['id' => $rolloutid]);
    }

    /**
     * Pretend the last batch went out a while ago.
     *
     * @param int $rolloutid
     */
    private function age_last_batch(int $rolloutid): void {
        global $DB;
        $DB->set_field('local_inrebus_rollout', 'lastbatchtime', time() - 2 * HOURSECS, ['id' => $rolloutid]);
    }

    /**
     * Create validates the cohort, the course and the sizes.
     */
    public function test_create_validates_input(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $cohort = $generator->create_cohort();

        $id = rollout_manager::create('  Valid  ', $cohort->id, $course->id, 20, 250, 2);
        $this->assertGreaterThan(0, $id);
        $this->assertSame('draft', $this->rollout_status($id));

        foreach ([
            ['', $cohort->id, $course->id, 20, 250],
            ['x', 99999, $course->id, 20, 250],
            ['x', $cohort->id, 99999, 20, 250],
            ['x', $cohort->id, SITEID, 20, 250],
            ['x', $cohort->id, $course->id, 0, 250],
            ['x', $cohort->id, $course->id, 20, 0],
        ] as $args) {
            try {
                rollout_manager::create(...$args, userid: 2);
                $this->fail('Expected an exception for ' . json_encode($args));
            } catch (\moodle_exception $e) {
                $this->assertNotEmpty($e->errorcode);
            }
        }
    }

    /**
     * The pilot holds only eligible members, the others are recorded as skipped.
     */
    public function test_pilot_only_eligible_members(): void {
        global $DB;
        $this->resetAfterTest();
        [$rolloutid, $users, $course, $cohort] = $this->make_rollout(4, 2, 5);
        $suspended = $this->add_member($cohort, $course, ['suspended' => 1]);
        $notenrolled = $this->add_member($cohort, null);
        $lapsed = $this->add_member($cohort, $course);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $lapsed->id]);
        $noemail = $this->add_member($cohort, $course);
        $DB->set_field('user', 'email', '', ['id' => $noemail->id]);

        $summary = rollout_manager::start_pilot($rolloutid);
        $this->assertSame('pilot', $this->rollout_status($rolloutid));
        $this->assertSame(2, $summary['pilot']['queued']);
        $this->assertSame(4, $summary['pilot']['skipped']);

        $rows = $this->rows($rolloutid);
        $this->assertSame('queued', $rows[$users[0]->id]->status);
        $this->assertSame('queued', $rows[$users[1]->id]->status);
        // Eligible but beyond the pilot: not in the rollout yet.
        $this->assertArrayNotHasKey($users[2]->id, $rows);
        $this->assertArrayNotHasKey($users[3]->id, $rows);
        foreach ([$suspended, $notenrolled, $lapsed, $noemail] as $user) {
            $this->assertSame('skipped', $rows[$user->id]->status);
            $this->assertSame('pilot', $rows[$user->id]->phase);
            $this->assertSame('0', (string) $rows[$user->id]->batchno);
        }

        // Only a draft can start.
        $this->expectException(\moodle_exception::class);
        rollout_manager::start_pilot($rolloutid);
    }

    /**
     * The pilot is sent, then the rollout waits at the gate and notifies approvers; the gate blocks batches.
     */
    public function test_gate_blocks_batches(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $emails = $this->redirectEmails();
        $messages = $this->redirectMessages();
        [$rolloutid, $users] = $this->make_rollout(6, 2, 2);
        rollout_manager::start_pilot($rolloutid);

        $attempted = rollout_manager::process($rolloutid);
        $this->assertSame(2, $attempted);
        $this->assertSame('awaitinggate', $this->rollout_status($rolloutid));
        $summary = rollout_manager::summary($rolloutid);
        $this->assertSame(2, $summary['pilot']['sent']);
        $this->assertSame(2, $summary['total']['sent']);
        $this->assertCount(2, $emails->get_messages());
        $this->assertGreaterThanOrEqual(1, count($messages->get_messages()));

        // Waiting at the gate: neither process() nor the scheduled task sends anything more.
        $this->assertSame(0, rollout_manager::process($rolloutid));
        $task = new \local_inrebus\task\process_rollouts();
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertSame('awaitinggate', $this->rollout_status($rolloutid));
        $this->assertSame(2, rollout_manager::summary($rolloutid)['total']['sent']);
        $this->assertCount(2, $emails->get_messages());
        $this->assertSame(2, $DB->count_records('local_inrebus_email', ['kind' => 'invitation', 'status' => 'sent']));
        $emails->close();
        $messages->close();
    }

    /**
     * After approval batches respect the batch size and the interval, and the rollout ends as done.
     */
    public function test_approval_batches_interval_and_done(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $emails = $this->redirectEmails();
        $messages = $this->redirectMessages();
        set_config('batchinterval', HOURSECS, 'local_inrebus');
        [$rolloutid, $users] = $this->make_rollout(8, 1, 3);
        $admin = get_admin();

        rollout_manager::start_pilot($rolloutid);
        rollout_manager::process($rolloutid);
        $this->assertSame('awaitinggate', $this->rollout_status($rolloutid));

        // Only an awaiting rollout can be approved, and only once.
        $this->assertTrue(rollout_manager::approve($rolloutid, $admin->id, 'HR and IT agreed'));
        $this->assertFalse(rollout_manager::approve($rolloutid, $admin->id, 'again'));
        $this->assertFalse(rollout_manager::reject($rolloutid, $admin->id, 'too late'));
        $record = $DB->get_record('local_inrebus_rollout', ['id' => $rolloutid]);
        $this->assertSame('approved', $record->status);
        $this->assertSame((string) $admin->id, (string) $record->gatedby);
        $this->assertSame('HR and IT agreed', $record->gatenote);
        $this->assertGreaterThan(0, (int) $record->timegated);

        // First batch: batch size 3.
        $this->assertSame(3, rollout_manager::process($rolloutid));
        $this->assertSame(4, rollout_manager::summary($rolloutid)['total']['sent']);
        $this->assertSame('approved', $this->rollout_status($rolloutid));
        $batchnos = array_map(fn($r) => (int) $r->batchno, array_filter($this->rows($rolloutid), fn($r) => $r->phase === 'batch'));
        $this->assertSame([1, 1, 1], array_values($batchnos));

        // Interval not over: nothing goes out.
        $this->assertSame(0, rollout_manager::process($rolloutid));
        $this->assertSame(4, rollout_manager::summary($rolloutid)['total']['sent']);

        // Interval over: batch 2 of 3.
        $this->age_last_batch($rolloutid);
        $this->assertSame(3, rollout_manager::process($rolloutid));
        $this->assertSame(7, rollout_manager::summary($rolloutid)['total']['sent']);
        $this->assertSame('approved', $this->rollout_status($rolloutid));

        // Last batch holds the one member left, then the rollout is done.
        $this->age_last_batch($rolloutid);
        $this->assertSame(1, rollout_manager::process($rolloutid));
        $this->assertSame(8, rollout_manager::summary($rolloutid)['total']['sent']);
        $this->assertSame('done', $this->rollout_status($rolloutid));
        $this->assertSame(3, (int) $DB->get_field_sql('SELECT MAX(batchno) FROM {local_inrebus_rollout_user} WHERE rolloutid = ?',
            [$rolloutid]));

        // Done: nothing more, ever.
        $this->age_last_batch($rolloutid);
        $this->assertSame(0, rollout_manager::process($rolloutid));
        $this->assertCount(8, $emails->get_messages());
        $emails->close();
        $messages->close();
    }

    /**
     * A rejected rollout never sends, and a draft cannot be approved.
     */
    public function test_rejected_rollout_never_sends(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $emails = $this->redirectEmails();
        $messages = $this->redirectMessages();
        [$rolloutid] = $this->make_rollout(5, 1, 2);
        $admin = get_admin();

        $this->assertFalse(rollout_manager::approve($rolloutid, $admin->id, 'draft'));
        rollout_manager::start_pilot($rolloutid);
        rollout_manager::process($rolloutid);
        $this->assertTrue(rollout_manager::reject($rolloutid, $admin->id, 'IT saw problems'));
        $this->assertSame('rejected', $this->rollout_status($rolloutid));
        $this->assertFalse(rollout_manager::approve($rolloutid, $admin->id, 'changed our minds'));

        $this->age_last_batch($rolloutid);
        $this->assertSame(0, rollout_manager::process($rolloutid));
        $this->assertSame(1, rollout_manager::summary($rolloutid)['total']['sent']);
        $this->assertCount(1, $emails->get_messages());
        $emails->close();
        $messages->close();
    }

    /**
     * send_invitation records the email id, the time and the outcome on the row.
     */
    public function test_send_invitation_updates_row(): void {
        global $DB;
        $this->resetAfterTest();
        $emails = $this->redirectEmails();
        [$rolloutid, $users] = $this->make_rollout(1, 1, 1);
        rollout_manager::start_pilot($rolloutid);
        $rows = $this->rows($rolloutid);
        $row = reset($rows);

        $this->assertTrue(rollout_manager::send_invitation($row));
        $updated = $DB->get_record('local_inrebus_rollout_user', ['id' => $row->id]);
        $this->assertSame('sent', $updated->status);
        $this->assertGreaterThan(0, (int) $updated->emailid);
        $this->assertGreaterThan(0, (int) $updated->timesent);
        $email = $DB->get_record('local_inrebus_email', ['id' => $updated->emailid]);
        $this->assertSame('invitation', $email->kind);
        $this->assertSame((string) $users[0]->id, (string) $email->userid);
        $emails->close();
    }

    /**
     * Insert a rollout_user row with an invitation email row, for follow-up and check tests.
     *
     * @param int $rolloutid
     * @param \stdClass $user
     * @param string $rowstatus Status on the rollout row.
     * @param string|null $emailstatus Status of the email row, null for no email row.
     * @param string $errorinfo
     * @param int $timesent
     * @return int The rollout_user id.
     */
    private function add_row(int $rolloutid, \stdClass $user, string $rowstatus, ?string $emailstatus, string $errorinfo,
            int $timesent): int {
        global $DB;
        $emailid = 0;
        if ($emailstatus !== null) {
            $emailid = $DB->insert_record('local_inrebus_email', (object) [
                'userid' => $user->id, 'kind' => 'invitation', 'courseid' => 0, 'subject' => 'Invitation', 'body' => 'x',
                'errorinfo' => $errorinfo, 'status' => $emailstatus, 'attempts' => 1, 'nextretry' => 0,
                'timecreated' => $timesent, 'timemodified' => $timesent,
            ]);
        }
        return $DB->insert_record('local_inrebus_rollout_user', (object) [
            'rolloutid' => $rolloutid, 'userid' => $user->id, 'phase' => 'batch', 'batchno' => 1, 'status' => $rowstatus,
            'emailid' => $emailid, 'timesent' => $timesent,
        ]);
    }

    /**
     * The follow-up list: not signed in, address problem, delayed; signed-in and recent learners are left out.
     */
    public function test_followup_categories(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('followupafter', DAYSECS, 'local_inrebus');
        [$rolloutid] = $this->make_rollout(0, 1, 1);
        $generator = $this->getDataGenerator();
        $old = time() - 2 * DAYSECS;

        $notsignedin = $generator->create_user();
        $signedin = $generator->create_user();
        $DB->set_field('user', 'lastaccess', time() - 3600, ['id' => $signedin->id]);
        $bounced = $generator->create_user();
        $delayed = $generator->create_user();
        $recent = $generator->create_user();
        $giveup = $generator->create_user();
        $skipped = $generator->create_user();

        $this->add_row($rolloutid, $notsignedin, 'sent', 'sent', '', $old);
        $this->add_row($rolloutid, $signedin, 'sent', 'sent', '', $old);
        $this->add_row($rolloutid, $bounced, 'failed', 'gaveup', '550 5.1.1 <bad@example.com>: Recipient address rejected: User unknown', $old);
        $this->add_row($rolloutid, $delayed, 'failed', 'failed', '421 4.7.0 Temporary system problem. Try again later', $old);
        $this->add_row($rolloutid, $recent, 'sent', 'sent', '', time() - 60);
        $this->add_row($rolloutid, $giveup, 'failed', 'gaveup', '451 4.3.0 Timeout, try again later', $old);
        $this->add_row($rolloutid, $skipped, 'skipped', null, '', 0);

        $categories = [];
        foreach (rollout_manager::followup($rolloutid) as $row) {
            $categories[$row->userid] = $row->category;
        }
        ksort($categories);
        $expected = [
            $notsignedin->id => 'notsignedin',
            $bounced->id => 'addressproblem',
            $delayed->id => 'delayed',
            $giveup->id => 'notdelivered',
        ];
        ksort($expected);
        $this->assertSame($expected, $categories);

        // A delayed send that was retried successfully becomes a plain "not signed in".
        $DB->set_field('local_inrebus_email', 'status', 'sent', ['userid' => $delayed->id]);
        $categories = [];
        foreach (rollout_manager::followup($rolloutid) as $row) {
            $categories[$row->userid] = $row->category;
        }
        $this->assertSame('notsignedin', $categories[$delayed->id]);
    }

    /**
     * The rollout_status check: OK, INFO, gate waiting too long, too many failures.
     */
    public function test_check_statuses(): void {
        global $DB;
        $this->resetAfterTest();
        $check = new rollout_status();
        $this->assertSame(result::OK, $check->get_result()->get_status());

        [$rolloutid, $users] = $this->make_rollout(0, 1, 1);
        $DB->set_field('local_inrebus_rollout', 'status', 'pilot', ['id' => $rolloutid]);
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        // Gate waiting: fresh is info, more than two days is a warning.
        $DB->update_record('local_inrebus_rollout', (object) [
            'id' => $rolloutid, 'status' => 'awaitinggate', 'timemodified' => time() - DAYSECS]);
        $this->assertSame(result::INFO, $check->get_result()->get_status());
        $DB->set_field('local_inrebus_rollout', 'timemodified', time() - 3 * DAYSECS, ['id' => $rolloutid]);
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        // 1 failed of 40 is 2.5 percent: no error. 3 of 42 is more than 5 percent: error.
        $DB->set_field('local_inrebus_rollout', 'timemodified', time(), ['id' => $rolloutid]);
        $generator = $this->getDataGenerator();
        for ($i = 0; $i < 39; $i++) {
            $this->add_row($rolloutid, $generator->create_user(), 'sent', 'sent', '', time() - 10);
        }
        $this->add_row($rolloutid, $generator->create_user(), 'failed', 'gaveup', '550 no such user', time() - 10);
        $this->assertSame(result::INFO, $check->get_result()->get_status());
        $this->add_row($rolloutid, $generator->create_user(), 'failed', 'gaveup', '550 no such user', time() - 10);
        $this->add_row($rolloutid, $generator->create_user(), 'failed', 'failed', '421 try later', time() - 10);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        // A finished rollout no longer counts.
        $DB->set_field('local_inrebus_rollout', 'status', 'done', ['id' => $rolloutid]);
        $this->assertSame(result::OK, $check->get_result()->get_status());
    }

    /**
     * The retryfailedinvites fix: the dry run sends nothing, the real run resends, the cap is honoured.
     */
    public function test_fix_retryfailedinvites(): void {
        global $DB;
        $this->resetAfterTest();
        $emails = $this->redirectEmails();
        set_config('retrybatch', 2, 'local_inrebus');
        set_config('retrydelay', HOURSECS, 'local_inrebus');
        [$rolloutid] = $this->make_rollout(0, 1, 1);
        $DB->set_field('local_inrebus_rollout', 'status', 'approved', ['id' => $rolloutid]);
        $generator = $this->getDataGenerator();
        $old = time() - 2 * DAYSECS;
        // Three failed rows nobody retries any more, one still owned by the mail retry task, one just failed.
        for ($i = 0; $i < 3; $i++) {
            $this->add_row($rolloutid, $generator->create_user(), 'failed', 'gaveup', '451 timeout', $old);
        }
        $this->add_row($rolloutid, $generator->create_user(), 'failed', 'failed', '451 timeout', $old);
        $this->add_row($rolloutid, $generator->create_user(), 'failed', 'gaveup', '451 timeout', time() - 60);
        $check = new rollout_status();

        $this->assertArrayHasKey('retryfailedinvites', $check->get_fixes());
        $emailsbefore = $DB->count_records('local_inrebus_email');

        $dry = $check->fix('retryfailedinvites', true);
        $this->assertTrue($dry->success);
        $this->assertSame(2, $dry->affected);
        $this->assertCount(2, $dry->details);
        $this->assertSame($emailsbefore, $DB->count_records('local_inrebus_email'));
        $this->assertCount(0, $emails->get_messages());
        $this->assertSame(5, $DB->count_records('local_inrebus_rollout_user', ['rolloutid' => $rolloutid, 'status' => 'failed']));

        $real = $check->fix('retryfailedinvites', false);
        $this->assertTrue($real->success);
        $this->assertCount(2, $emails->get_messages());
        $this->assertSame(2, $DB->count_records('local_inrebus_rollout_user', ['rolloutid' => $rolloutid, 'status' => 'sent']));

        // The next run picks up the remaining one only.
        $next = $check->fix('retryfailedinvites', true);
        $this->assertSame(1, $next->affected);
        $emails->close();
    }

    /**
     * Build a cohort with members whose email is switched off, and a draft reenable rollout.
     *
     * Besides the eligible members the cohort holds a member whose email is already on and a member with a
     * placeholder address (email off): neither may ever be switched on.
     *
     * @param int $eligible Members with a real address and emailstop = 1.
     * @param int $pilotsize
     * @param int $batchsize
     * @return array [rolloutid, eligible users, cohort, course, already-on user, placeholder user]
     */
    private function make_reenable_rollout(int $eligible, int $pilotsize, int $batchsize): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $cohort = $generator->create_cohort();
        set_config('placeholderpatterns', 'noemail.test', 'local_inrebus');
        $users = [];
        for ($i = 0; $i < $eligible; $i++) {
            // Not enrolled in the course: in reenable mode the course is only context.
            $users[] = $this->add_member($cohort, null, ['email' => "real{$i}@example.com", 'emailstop' => 1]);
        }
        $alreadyon = $this->add_member($cohort, null, ['email' => 'on@example.com', 'emailstop' => 0]);
        $placeholder = $this->add_member($cohort, null, ['email' => 'x1@NoEmail.test', 'emailstop' => 1]);
        $rolloutid = rollout_manager::create('Reenable', $cohort->id, $course->id, $pilotsize, $batchsize, get_admin()->id,
            'reenable');
        return [$rolloutid, $users, $cohort, $course, $alreadyon, $placeholder];
    }

    /**
     * The emailstop value of a user.
     *
     * @param \stdClass $user
     * @return int
     */
    private function emailstop(\stdClass $user): int {
        global $DB;
        return (int) $DB->get_field('user', 'emailstop', ['id' => $user->id]);
    }

    /**
     * Create validates the mode; invite is the default.
     */
    public function test_create_validates_mode(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $cohort = $generator->create_cohort();

        $default = rollout_manager::create('Default', $cohort->id, $course->id, 5, 5, 2);
        $this->assertSame('invite', $DB->get_field('local_inrebus_rollout', 'mode', ['id' => $default]));
        $reenable = rollout_manager::create('Reenable', $cohort->id, $course->id, 5, 5, 2, 'reenable');
        $this->assertSame('reenable', $DB->get_field('local_inrebus_rollout', 'mode', ['id' => $reenable]));

        $this->expectException(\moodle_exception::class);
        rollout_manager::create('Bad', $cohort->id, $course->id, 5, 5, 2, 'send-everything');
    }

    /**
     * Reenable eligibility: active, real address, email off. Placeholders, switched-on, suspended and invalid are out;
     * enrolment is not needed.
     */
    public function test_reenable_eligibility(): void {
        global $DB;
        $this->resetAfterTest();
        [$rolloutid, $users, $cohort] = $this->make_reenable_rollout(2, 5, 5);
        $suspended = $this->add_member($cohort, null, ['email' => 's@example.com', 'emailstop' => 1, 'suspended' => 1]);
        $invalid = $this->add_member($cohort, null, ['emailstop' => 1]);
        $DB->set_field('user', 'email', 'not-an-address', ['id' => $invalid->id]);
        $elsewhere = $this->getDataGenerator()->create_user(['emailstop' => 1]);

        $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $rolloutid]);
        $eligible = rollout_manager::eligible_members($rollout);
        $this->assertSame([(int) $users[0]->id, (int) $users[1]->id], array_keys($eligible));
        $this->assertArrayNotHasKey((int) $elsewhere->id, $eligible);
        $this->assertArrayNotHasKey((int) $suspended->id, $eligible);

        // The same cohort as an invite rollout needs an enrolment, so nobody qualifies there.
        $invite = rollout_manager::create('Invite', $cohort->id, $rollout->courseid, 5, 5, 2);
        $this->assertSame([], rollout_manager::eligible_members($DB->get_record('local_inrebus_rollout', ['id' => $invite])));

        // The pilot records the others as skipped.
        $summary = rollout_manager::start_pilot($rolloutid);
        $this->assertSame(2, $summary['pilot']['queued']);
        $this->assertSame(4, $summary['pilot']['skipped']);
    }

    /**
     * Reenable flow: only the pilot is switched on before the gate, batches follow the approval, nothing is emailed.
     */
    public function test_reenable_pilot_gate_and_batches(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $emails = $this->redirectEmails();
        $messages = $this->redirectMessages();
        set_config('batchinterval', HOURSECS, 'local_inrebus');
        [$rolloutid, $users, , , $alreadyon, $placeholder] = $this->make_reenable_rollout(5, 2, 2);
        $admin = get_admin();

        rollout_manager::start_pilot($rolloutid);
        // Starting changes nothing yet.
        foreach ($users as $user) {
            $this->assertSame(1, $this->emailstop($user));
        }

        $this->assertSame(2, rollout_manager::process($rolloutid));
        $this->assertSame('awaitinggate', $this->rollout_status($rolloutid));
        $this->assertSame(0, $this->emailstop($users[0]));
        $this->assertSame(0, $this->emailstop($users[1]));
        foreach ([2, 3, 4] as $i) {
            $this->assertSame(1, $this->emailstop($users[$i]));
        }
        $rows = $this->rows($rolloutid);
        $this->assertSame('sent', $rows[$users[0]->id]->status);
        $this->assertSame('1', (string) $rows[$users[0]->id]->prevemailstop);
        $this->assertGreaterThan(0, (int) $rows[$users[0]->id]->timesent);
        $this->assertSame('0', (string) $rows[$users[0]->id]->emailid);

        // The gate blocks everything else, also for the scheduled task.
        $this->assertSame(0, rollout_manager::process($rolloutid));
        ob_start();
        (new \local_inrebus\task\process_rollouts())->execute();
        ob_end_clean();
        $this->assertSame(1, $this->emailstop($users[2]));

        $this->assertTrue(rollout_manager::approve($rolloutid, $admin->id, 'HR and IT agreed'));
        $this->assertSame(2, rollout_manager::process($rolloutid));
        $this->assertSame(0, $this->emailstop($users[2]));
        $this->assertSame(0, $this->emailstop($users[3]));
        $this->assertSame(1, $this->emailstop($users[4]));

        // Interval not over, then over: the last learner, and the rollout is done.
        $this->assertSame(0, rollout_manager::process($rolloutid));
        $this->age_last_batch($rolloutid);
        $this->assertSame(1, rollout_manager::process($rolloutid));
        $this->assertSame(0, $this->emailstop($users[4]));
        $this->assertSame('done', $this->rollout_status($rolloutid));

        // Never touched: the learner whose email was already on, and the placeholder address.
        $this->assertSame(0, $this->emailstop($alreadyon));
        $this->assertSame(1, $this->emailstop($placeholder));
        $rows = $this->rows($rolloutid);
        $this->assertSame('skipped', $rows[$alreadyon->id]->status);
        $this->assertSame('skipped', $rows[$placeholder->id]->status);

        // No email of any kind was sent by the rollout.
        $this->assertCount(0, $emails->get_messages());
        $this->assertSame(0, $DB->count_records('local_inrebus_email'));
        $emails->close();
        $messages->close();
    }

    /**
     * Revert puts emailstop back for learners that are still switched on and stops a running rollout.
     */
    public function test_reenable_revert(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $emails = $this->redirectEmails();
        $messages = $this->redirectMessages();
        [$rolloutid, $users, , , , $placeholder] = $this->make_reenable_rollout(4, 2, 2);
        $admin = get_admin();
        rollout_manager::start_pilot($rolloutid);
        rollout_manager::process($rolloutid);
        rollout_manager::approve($rolloutid, $admin->id, 'ok');
        rollout_manager::process($rolloutid);
        $this->assertSame('done', $this->rollout_status($rolloutid));
        foreach ($users as $user) {
            $this->assertSame(0, $this->emailstop($user));
        }

        // One learner switched email off again themselves: their choice is kept, not counted as restored.
        $DB->set_field('user', 'emailstop', 1, ['id' => $users[0]->id]);
        $DB->set_field('user', 'emailstop', 0, ['id' => $placeholder->id]);

        $this->assertSame(3, rollout_manager::revert($rolloutid));
        foreach ($users as $user) {
            $this->assertSame(1, $this->emailstop($user));
        }
        // Not part of the rollout: untouched.
        $this->assertSame(0, $this->emailstop($placeholder));
        foreach ($this->rows($rolloutid) as $row) {
            $this->assertSame('skipped', $row->status);
        }
        $this->assertSame(0, rollout_manager::summary($rolloutid)['total']['sent']);
        // Finished rollouts stay done; reverting again changes nothing.
        $this->assertSame('done', $this->rollout_status($rolloutid));
        $this->assertSame(0, rollout_manager::revert($rolloutid));
        $this->assertCount(0, $emails->get_messages());
        $emails->close();
        $messages->close();
    }

    /**
     * Reverting a running rollout stops it, and an invite rollout cannot be reverted.
     */
    public function test_revert_stops_running_rollout_and_rejects_invite(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $emails = $this->redirectEmails();
        $messages = $this->redirectMessages();
        [$rolloutid, $users] = $this->make_reenable_rollout(4, 1, 1);
        rollout_manager::start_pilot($rolloutid);
        rollout_manager::process($rolloutid);
        rollout_manager::approve($rolloutid, get_admin()->id, 'ok');
        rollout_manager::process($rolloutid);
        $this->assertSame('approved', $this->rollout_status($rolloutid));

        $this->assertSame(2, rollout_manager::revert($rolloutid));
        $this->assertSame('rejected', $this->rollout_status($rolloutid));
        $this->age_last_batch($rolloutid);
        $this->assertSame(0, rollout_manager::process($rolloutid));
        foreach ($users as $user) {
            $this->assertSame(1, $this->emailstop($user));
        }
        $emails->close();
        $messages->close();

        [$inviteid] = $this->make_rollout(1, 1, 1);
        $this->expectException(\moodle_exception::class);
        rollout_manager::revert($inviteid);
    }

    /**
     * A reenable row is never emailed, not even by the invitation retry fix.
     */
    public function test_reenable_rows_never_get_an_invitation(): void {
        global $DB;
        $this->resetAfterTest();
        $emails = $this->redirectEmails();
        [$rolloutid, $users] = $this->make_reenable_rollout(1, 1, 1);
        rollout_manager::start_pilot($rolloutid);
        $rows = $this->rows($rolloutid);
        $row = $rows[$users[0]->id];

        $this->assertTrue(rollout_manager::send_invitation($row));
        $this->assertSame(0, $this->emailstop($users[0]));
        $this->assertCount(0, $emails->get_messages());
        $this->assertSame(0, $DB->count_records('local_inrebus_email'));

        // Failed reenable rows are not offered to the retry fix.
        $DB->set_field('local_inrebus_rollout', 'status', 'approved', ['id' => $rolloutid]);
        $DB->set_field('local_inrebus_rollout_user', 'status', 'failed', ['id' => $row->id]);
        $DB->set_field('local_inrebus_rollout_user', 'timesent', time() - 2 * DAYSECS, ['id' => $row->id]);
        $this->assertSame(0, (new rollout_status())->fix('retryfailedinvites', true)->affected);
        $emails->close();
    }

    /**
     * Insert a switched-on row for a reenable rollout, with optional mail evidence for the follow-up and the check.
     *
     * @param int $rolloutid
     * @param \stdClass $user
     * @param int $timesent
     * @param string|null $emailstatus Status of an email row created after the switch-on, null for none.
     * @param string $errorinfo
     */
    private function add_reenabled_row(int $rolloutid, \stdClass $user, int $timesent, ?string $emailstatus = null,
            string $errorinfo = ''): void {
        global $DB;
        $DB->insert_record('local_inrebus_rollout_user', (object) [
            'rolloutid' => $rolloutid, 'userid' => $user->id, 'phase' => 'batch', 'batchno' => 1, 'status' => 'sent',
            'emailid' => 0, 'prevemailstop' => 1, 'timesent' => $timesent,
        ]);
        if ($emailstatus !== null) {
            $DB->insert_record('local_inrebus_email', (object) [
                'userid' => $user->id, 'kind' => 'core', 'courseid' => 0, 'subject' => 'S', 'body' => 'B',
                'errorinfo' => $errorinfo, 'status' => $emailstatus, 'attempts' => 1, 'nextretry' => 0,
                'timecreated' => $timesent + 60, 'timemodified' => $timesent + 60,
            ]);
        }
    }

    /**
     * Reenable follow-up: mail evidence decides the category; the rest simply have not signed in.
     */
    public function test_reenable_followup(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('followupafter', DAYSECS, 'local_inrebus');
        [$rolloutid] = $this->make_reenable_rollout(0, 1, 1);
        $generator = $this->getDataGenerator();
        $old = time() - 2 * DAYSECS;

        $clean = $generator->create_user();
        $bounced = $generator->create_user();
        $delayed = $generator->create_user();
        $signedin = $generator->create_user();
        $DB->set_field('user', 'lastaccess', time() - 3600, ['id' => $signedin->id]);
        $recent = $generator->create_user();
        $beforeswitch = $generator->create_user();

        $this->add_reenabled_row($rolloutid, $clean, $old);
        $this->add_reenabled_row($rolloutid, $bounced, $old, 'gaveup', '550 5.1.1 User unknown');
        $this->add_reenabled_row($rolloutid, $delayed, $old, 'failed', '421 4.7.0 Try again later');
        $this->add_reenabled_row($rolloutid, $signedin, $old, 'gaveup', '550 User unknown');
        $this->add_reenabled_row($rolloutid, $recent, time() - 60, 'gaveup', '550 User unknown');
        // A failure from before the switch-on says nothing about the switch-on.
        $this->add_reenabled_row($rolloutid, $beforeswitch, $old);
        $DB->insert_record('local_inrebus_email', (object) [
            'userid' => $beforeswitch->id, 'kind' => 'core', 'courseid' => 0, 'subject' => 'S', 'body' => 'B',
            'errorinfo' => '550 User unknown', 'status' => 'gaveup', 'attempts' => 1, 'nextretry' => 0,
            'timecreated' => $old - 600, 'timemodified' => $old - 600,
        ]);

        $categories = [];
        foreach (rollout_manager::followup($rolloutid) as $row) {
            $categories[$row->userid] = $row->category;
        }
        ksort($categories);
        $expected = [
            $clean->id => 'notsignedin',
            $bounced->id => 'addressproblem',
            $delayed->id => 'delayed',
            $beforeswitch->id => 'notsignedin',
        ];
        ksort($expected);
        $this->assertSame($expected, $categories);
    }

    /**
     * The rollout_status check for a reenable rollout: no evidence means no failure rule; evidence can raise an error.
     */
    public function test_check_reenable_failure_rate(): void {
        global $DB;
        $this->resetAfterTest();
        [$rolloutid] = $this->make_reenable_rollout(0, 1, 1);
        $DB->set_field('local_inrebus_rollout', 'status', 'awaitinggate', ['id' => $rolloutid]);
        $generator = $this->getDataGenerator();
        $now = time() - 600;
        $users = [];
        for ($i = 0; $i < 10; $i++) {
            $users[$i] = $generator->create_user();
            $this->add_reenabled_row($rolloutid, $users[$i], $now);
        }
        $check = new rollout_status();

        // No mail evidence at all: the rule is skipped.
        $result = $check->get_result();
        $this->assertSame(result::INFO, $result->get_status());
        $this->assertStringContainsString(get_string('rollout_mode_reenable', 'local_inrebus'), $result->get_details());

        // Mail records exist and one learner of ten has a permanent failure (10 percent): error.
        $DB->insert_record('local_inrebus_email', (object) [
            'userid' => $users[0]->id, 'kind' => 'core', 'courseid' => 0, 'subject' => 'S', 'body' => 'B',
            'errorinfo' => '550 User unknown', 'status' => 'gaveup', 'attempts' => 1, 'nextretry' => 0,
            'timecreated' => $now + 60, 'timemodified' => $now + 60,
        ]);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        // A temporary failure does not count as a wrong address.
        $DB->set_field('local_inrebus_email', 'errorinfo', '421 try again later', ['userid' => $users[0]->id]);
        $DB->set_field('local_inrebus_email', 'status', 'failed', ['userid' => $users[0]->id]);
        $this->assertSame(result::INFO, $check->get_result()->get_status());
    }
}
