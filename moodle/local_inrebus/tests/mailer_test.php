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

use local_inrebus\local\mailer;

/**
 * Tests for the mailer and the email_failed observer.
 *
 * @covers \local_inrebus\local\mailer
 * @covers \local_inrebus\observer\mail
 *
 * @package    local_inrebus
 * @category   test
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(mailer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_inrebus\observer\mail::class)]
final class mailer_test extends \advanced_testcase {

    /**
     * A user whose address Moodle refuses to send to: email_to_user() returns false without sending.
     *
     * @return \stdClass
     */
    private function unreachable_user(): \stdClass {
        return $this->getDataGenerator()->create_user(['email' => 'not-an-address']);
    }

    /**
     * Fire the core event, as email_to_user() does when the mail server refuses an email.
     *
     * @param \stdClass $user
     * @param string $subject
     * @param string $message
     * @param string $errorinfo
     */
    private function fire_email_failed(\stdClass $user, string $subject, string $message, string $errorinfo): void {
        \core\event\email_failed::create([
            'context' => \context_system::instance(),
            'userid' => 0,
            'relateduserid' => $user->id,
            'other' => ['subject' => $subject, 'message' => $message, 'errorinfo' => $errorinfo],
        ])->trigger();
    }

    /**
     * The subject core uses for the new-account password email.
     *
     * @return string
     */
    private function password_subject(): string {
        $a = (object) ['sitename' => '', 'username' => '', 'newpassword' => '', 'link' => '', 'signoff' => ''];
        return format_string(get_site()->fullname) . ': ' . get_string('newusernewpasswordsubj', '', $a);
    }

    /**
     * A successful send is recorded as sent and reaches the mail sink.
     */
    public function test_send_success(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $user = $this->getDataGenerator()->create_user(['email' => 'learner@example.com']);

        $id = mailer::send($user, 'welcome_new', 'Welcome', 'Hello there', 0);

        $row = $DB->get_record('local_inrebus_email', ['id' => $id], '*', MUST_EXIST);
        $this->assertSame('sent', $row->status);
        $this->assertSame('welcome_new', $row->kind);
        $this->assertSame('Hello there', $row->body);
        $this->assertEquals(0, $row->attempts);
        $this->assertEquals(0, $row->nextretry);
        $this->assertNull($row->errorinfo);
        $this->assertEquals(1, $sink->count());
        $this->assertFalse(mailer::$sending);
        $sink->close();
    }

    /**
     * A refused send is recorded as failed with a retry time, and never throws.
     */
    public function test_send_failure(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('retrydelay', 600, 'local_inrebus');
        $this->redirectEmails();
        $user = $this->unreachable_user();

        $before = time();
        $id = mailer::send($user, 'invitation', 'Invite', 'Body', 5);
        $this->assertDebuggingCalledCount(1);

        $row = $DB->get_record('local_inrebus_email', ['id' => $id], '*', MUST_EXIST);
        $this->assertSame('failed', $row->status);
        $this->assertEquals(5, $row->courseid);
        $this->assertEquals(0, $row->attempts);
        $this->assertGreaterThanOrEqual($before + 600, (int) $row->nextretry);
        $this->assertSame(get_string('mail_error_notsent', 'local_inrebus'), $row->errorinfo);
        $this->assertFalse(mailer::$sending);
    }

    /**
     * Password emails never keep their body, even when the caller passes one.
     */
    public function test_send_password_kind_stores_no_body(): void {
        global $DB;
        $this->resetAfterTest();
        $this->redirectEmails();
        $user = $this->getDataGenerator()->create_user(['email' => 'learner@example.com']);

        $id = mailer::send($user, 'password', 'Subject', 'Secret123!', 0);

        $this->assertNull($DB->get_field('local_inrebus_email', 'body', ['id' => $id]));
    }

    /**
     * Failures of our own sends are not recorded twice: the observer hands the error to the mailer.
     */
    public function test_observer_skips_own_sends(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        mailer::$sending = true;
        try {
            $this->fire_email_failed($user, 'Subject', 'Body', '550 5.1.1 User unknown');
        } finally {
            mailer::$sending = false;
        }

        $this->assertSame('550 5.1.1 User unknown', mailer::$lasterror);
        $this->assertEquals(0, $DB->count_records('local_inrebus_email'));
    }

    /**
     * A core failure is recorded with its text so it can be retried.
     */
    public function test_observer_records_core_failure(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('retrydelay', 600, 'local_inrebus');
        $user = $this->getDataGenerator()->create_user();

        $before = time();
        $this->fire_email_failed($user, 'Forum digest', 'The digest text', '421 Too many connections');

        $row = $DB->get_record('local_inrebus_email', ['userid' => $user->id], '*', MUST_EXIST);
        $this->assertSame('core', $row->kind);
        $this->assertSame('failed', $row->status);
        $this->assertSame('Forum digest', $row->subject);
        $this->assertSame('The digest text', $row->body);
        $this->assertSame('421 Too many connections', $row->errorinfo);
        $this->assertGreaterThanOrEqual($before + 600, (int) $row->nextretry);
    }

    /**
     * The new-account password email is stored as kind password, without any body, once per user.
     */
    public function test_observer_redacts_password_emails(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        $this->fire_email_failed($user, $this->password_subject(), 'Your password is Secret123!', '451 try later');
        $this->fire_email_failed($user, $this->password_subject(), 'Your password is Secret456!', '451 try later');

        $rows = $DB->get_records('local_inrebus_email', ['userid' => $user->id]);
        $this->assertCount(1, $rows);
        $row = reset($rows);
        $this->assertSame('password', $row->kind);
        $this->assertNull($row->body);
        $this->assertStringNotContainsString('Secret', (string) $row->errorinfo . $row->subject);
    }

    /**
     * An exception inside the observer never escapes.
     */
    public function test_observer_never_throws(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $event = \core\event\email_failed::create([
            'context' => \context_system::instance(),
            'userid' => 0,
            'relateduserid' => $user->id,
            'other' => ['subject' => 'S', 'message' => 'M', 'errorinfo' => 'E'],
        ]);
        \local_inrebus\observer\mail::email_failed($event);
        $this->assertTrue(true);
    }

    /**
     * A retry that works marks the row sent and counts the attempt.
     */
    public function test_retry_success(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $user = $this->unreachable_user();
        $id = mailer::send($user, 'welcome_course', 'Welcome', 'Body');
        $this->resetDebugging();

        $DB->set_field('user', 'email', 'fixed@example.com', ['id' => $user->id]);
        $this->assertTrue(mailer::retry($id));

        $row = $DB->get_record('local_inrebus_email', ['id' => $id], '*', MUST_EXIST);
        $this->assertSame('sent', $row->status);
        $this->assertEquals(1, $row->attempts);
        $this->assertEquals(0, $row->nextretry);
        $this->assertNull($row->errorinfo);
        $this->assertEquals(1, $sink->count());
        $this->assertFalse(mailer::$sending);
        $sink->close();
    }

    /**
     * Failures back off (delay times attempts) and the row is given up at retrymax.
     */
    public function test_retry_backoff_and_gaveup(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('retrymax', 3, 'local_inrebus');
        set_config('retrydelay', 600, 'local_inrebus');
        $this->redirectEmails();
        $user = $this->unreachable_user();
        $id = mailer::send($user, 'invitation', 'Invite', 'Body');

        foreach ([1 => 'failed', 2 => 'failed', 3 => 'gaveup'] as $attempts => $status) {
            $before = time();
            $this->assertFalse(mailer::retry($id));
            $row = $DB->get_record('local_inrebus_email', ['id' => $id], '*', MUST_EXIST);
            $this->assertSame($status, $row->status);
            $this->assertEquals($attempts, $row->attempts);
            if ($status === 'failed') {
                $this->assertGreaterThanOrEqual($before + 600 * $attempts, (int) $row->nextretry);
            } else {
                $this->assertEquals(0, $row->nextretry);
            }
        }
        $this->resetDebugging();
    }

    /**
     * Rows for a deleted or suspended user are given up without sending.
     */
    public function test_retry_gives_up_for_gone_users(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $suspended = $this->getDataGenerator()->create_user(['suspended' => 1]);
        $deleted = $this->getDataGenerator()->create_user();
        $id1 = mailer::queue_password((int) $suspended->id);
        $id2 = mailer::record_core_failure((int) $deleted->id, 'Subject', 'Body', 'error');
        delete_user($deleted);

        $this->assertFalse(mailer::retry($id1));
        $this->assertFalse(mailer::retry($id2));

        $this->assertSame('gaveup', $DB->get_field('local_inrebus_email', 'status', ['id' => $id1]));
        $this->assertSame('gaveup', $DB->get_field('local_inrebus_email', 'status', ['id' => $id2]));
        $this->assertEquals(0, $sink->count());
        $sink->close();
    }

    /**
     * Password rows resend through core, and mirror the core task: preference removed, change forced.
     */
    public function test_retry_password_row(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $user = $this->getDataGenerator()->create_user(['email' => 'learner@example.com']);
        set_user_preference('create_password', 1, $user);
        $oldhash = $DB->get_field('user', 'password', ['id' => $user->id]);
        $id = mailer::queue_password((int) $user->id, 'first attempt failed');

        $this->assertTrue(mailer::retry($id));

        $row = $DB->get_record('local_inrebus_email', ['id' => $id], '*', MUST_EXIST);
        $this->assertSame('sent', $row->status);
        $this->assertNull($row->body);
        $this->assertEquals(1, $sink->count());
        $this->assertNotSame($oldhash, $DB->get_field('user', 'password', ['id' => $user->id]));
        $this->assertFalse($DB->record_exists('user_preferences', ['userid' => $user->id, 'name' => 'create_password']));
        $this->assertEquals(1, $DB->get_field('user_preferences', 'value',
            ['userid' => $user->id, 'name' => 'auth_forcepasswordchange']));
        $sink->close();
    }

    /**
     * Preference gone and no sign-in since the failure: nothing is sent and the row is given up.
     * With a sign-in since the failure the password email is known to have arrived.
     */
    public function test_retry_password_row_already_sent(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $user = $this->getDataGenerator()->create_user(['email' => 'learner@example.com']);
        $oldhash = $DB->get_field('user', 'password', ['id' => $user->id]);
        $id = mailer::queue_password((int) $user->id);

        $this->assertFalse(mailer::retry($id));
        $this->assertSame('gaveup', $DB->get_field('local_inrebus_email', 'status', ['id' => $id]));

        $DB->set_field('local_inrebus_email', 'status', 'failed', ['id' => $id]);
        $DB->set_field('user', 'lastlogin', time() + 10, ['id' => $user->id]);
        $this->assertTrue(mailer::retry($id));

        $this->assertSame('sent', $DB->get_field('local_inrebus_email', 'status', ['id' => $id]));
        $this->assertEquals(0, $sink->count());
        $this->assertSame($oldhash, $DB->get_field('user', 'password', ['id' => $user->id]));
        $sink->close();
    }

    /**
     * queue_password() reuses a waiting row.
     */
    public function test_queue_password_reuses_row(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        $first = mailer::queue_password((int) $user->id, 'one');
        $second = mailer::queue_password((int) $user->id, 'two');

        $this->assertSame($first, $second);
        $this->assertSame('two', $DB->get_field('local_inrebus_email', 'errorinfo', ['id' => $first]));
        $this->assertEquals(1, $DB->count_records('local_inrebus_email'));
    }

    /**
     * retry_due() sends only due failed rows and honours the limit.
     */
    public function test_retry_due_honours_limit(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $now = time();
        $ids = [];
        foreach ([$now - 300, $now - 200, $now - 100, $now + 3600] as $nextretry) {
            $user = $this->getDataGenerator()->create_user(['email' => 'learner' . $nextretry . '@example.com']);
            $ids[] = $DB->insert_record('local_inrebus_email', (object) [
                'userid' => $user->id, 'kind' => 'core', 'courseid' => 0, 'subject' => 'S', 'body' => 'B',
                'errorinfo' => 'e', 'status' => 'failed', 'attempts' => 0, 'nextretry' => $nextretry,
                'timecreated' => $now, 'timemodified' => $now,
            ]);
        }

        $this->assertSame(['sent' => 0, 'failed' => 0, 'gaveup' => 0], mailer::retry_due(0));
        $this->assertSame(['sent' => 2, 'failed' => 0, 'gaveup' => 0], mailer::retry_due(2));
        $this->assertSame('sent', $DB->get_field('local_inrebus_email', 'status', ['id' => $ids[0]]));
        $this->assertSame('sent', $DB->get_field('local_inrebus_email', 'status', ['id' => $ids[1]]));
        $this->assertSame('failed', $DB->get_field('local_inrebus_email', 'status', ['id' => $ids[2]]));

        $this->assertSame(['sent' => 1, 'failed' => 0, 'gaveup' => 0], mailer::retry_due(10));
        $this->assertSame('failed', $DB->get_field('local_inrebus_email', 'status', ['id' => $ids[3]]));
        $this->assertEquals(3, $sink->count());
        $sink->close();
    }

    /**
     * The scheduled task retries due rows.
     */
    public function test_retry_task(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $user = $this->getDataGenerator()->create_user(['email' => 'learner@example.com']);
        $now = time();
        $id = $DB->insert_record('local_inrebus_email', (object) [
            'userid' => $user->id, 'kind' => 'core', 'courseid' => 0, 'subject' => 'S', 'body' => 'B',
            'errorinfo' => 'e', 'status' => 'failed', 'attempts' => 0, 'nextretry' => $now - 10,
            'timecreated' => $now, 'timemodified' => $now,
        ]);

        $task = new \local_inrebus\task\retry_emails();
        $this->assertSame(get_string('task_retry_emails', 'local_inrebus'), $task->get_name());
        ob_start();
        $task->execute();
        ob_end_clean();

        $this->assertSame('sent', $DB->get_field('local_inrebus_email', 'status', ['id' => $id]));
        $sink->close();
    }

    /**
     * Error classification.
     *
     * @dataProvider classify_provider
     * @param string $errorinfo
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('classify_provider')]
    public function test_classify_error(string $errorinfo, string $expected): void {
        $this->assertSame($expected, mailer::classify_error($errorinfo));
    }

    /**
     * Cases for test_classify_error.
     *
     * @return array
     */
    public static function classify_provider(): array {
        return [
            'user unknown' => ['The following recipients failed: a@b.it: 550 5.1.1 User unknown', 'permanent'],
            'relay denied' => ['550 5.7.1 Relay access denied', 'permanent'],
            'auth failure' => ['535 Authentication failed', 'permanent'],
            'domain not found' => ['Domain not found', 'permanent'],
            'try again' => ['421 4.7.0 Try again later', 'temporary'],
            'too many recipients' => ['452 4.5.3 Too many recipients', 'temporary'],
            'connect failed' => ['SMTP connect() failed.', 'temporary'],
            'timeout' => ['Connection timed out', 'temporary'],
            'quota with 5xx code' => ['550 Daily user sending quota exceeded', 'temporary'],
            'rate limit' => ['Rate limit hit', 'temporary'],
            'plain 4xx' => ['451 oops', 'temporary'],
            'port is not a code' => ['smtp port 587 failed', 'unknown'],
            'no code' => ['SMTP Error: Could not authenticate.', 'unknown'],
            'empty' => ['', 'unknown'],
        ];
    }

    /**
     * Placeholders are replaced, unknown ones are kept.
     */
    public function test_render(): void {
        $this->assertSame('Hi Ada, {unknown} and Ada.',
            mailer::render('Hi {firstname}, {unknown} and {firstname}.', ['firstname' => 'Ada']));
    }

    /**
     * Placeholder values for a manual user with a password, an OAuth 2 user and a user waiting for a password.
     */
    public function test_vars_for_sign_in_methods(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $manual = $generator->create_user(['firstname' => 'Ada', 'lastname' => 'Lovelace', 'username' => 'ada']);
        $oauth = $generator->create_user(['auth' => 'oauth2', 'username' => 'bob']);
        $waiting = $generator->create_user(['username' => 'cleo']);
        set_user_preference('create_password', 1, $waiting);

        $vars = mailer::vars_for($manual);
        $this->assertSame('Ada', $vars['firstname']);
        $this->assertSame('Lovelace', $vars['lastname']);
        $this->assertSame('ada', $vars['username']);
        $this->assertStringContainsString('/login/index.php', $vars['loginurl']);
        $this->assertStringContainsString('ada', $vars['signinmethod']);
        $this->assertStringContainsString('forgot_password.php', $vars['signinmethod']);
        $this->assertSame('', $vars['coursename']);
        $this->assertSame('', $vars['courseurl']);

        $this->assertStringContainsString(
            get_string('mail_signin_oauth2', 'local_inrebus', (object) ['loginurl' => $vars['loginurl']]),
            mailer::vars_for($oauth)['signinmethod']);

        // An auth listed in the externalauths setting gets the same neutral text, whatever its name.
        // No auth_inaz plugin exists here, so the value is written to the table directly.
        $inaz = $generator->create_user(['username' => 'dan']);
        $DB->set_field('user', 'auth', 'inaz', ['id' => $inaz->id]);
        $inaz->auth = 'inaz';
        $neutral = get_string('mail_signin_oauth2', 'local_inrebus', (object) ['loginurl' => $vars['loginurl']]);
        $this->assertStringNotContainsString($neutral, mailer::vars_for($inaz)['signinmethod']);
        set_config('externalauths', "Inaz
", 'local_inrebus');
        $this->assertSame($neutral, mailer::vars_for($inaz)['signinmethod']);
        $this->assertStringNotContainsString('Microsoft', $neutral);

        $pending = mailer::vars_for($waiting)['signinmethod'];
        $this->assertStringContainsString('cleo', $pending);
        $this->assertStringNotContainsString('forgot_password.php', $pending);
    }

    /**
     * Course values and the help-desk fallbacks.
     */
    public function test_vars_for_course_and_helpdesk(): void {
        global $CFG;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Pensa all\'ambiente']);

        $vars = mailer::vars_for($user, $course);
        $this->assertStringContainsString('ambiente', $vars['coursename']);
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $vars['courseurl']);
        $this->assertSame(get_string('deskhours_default', 'local_inrebus'), $vars['deskhours']);

        set_config('deskhours', 'Mon-Fri 9-13', 'local_inrebus');
        set_config('helpdeskurl', 'https://help.example.com/', 'local_inrebus');
        $vars = mailer::vars_for($user);
        $this->assertSame('https://help.example.com/', $vars['helpdeskurl']);
        $this->assertSame('Mon-Fri 9-13', $vars['deskhours']);

        set_config('helpdeskurl', '', 'local_inrebus');
        $CFG->supportpage = 'https://support.example.com/';
        $this->assertSame('https://support.example.com/', mailer::vars_for($user)['helpdeskurl']);

        $CFG->supportpage = '';
        $CFG->supportavailability = CONTACT_SUPPORT_ANYONE;
        $this->assertStringContainsString('/user/contactsitesupport.php', mailer::vars_for($user)['helpdeskurl']);

        $CFG->supportavailability = CONTACT_SUPPORT_AUTHENTICATED;
        $CFG->supportemail = '';
        $this->assertSame($CFG->wwwroot . '/', mailer::vars_for($user)['helpdeskurl']);
        $CFG->supportemail = 'help@example.com';
        $this->assertSame('mailto:help@example.com', mailer::vars_for($user)['helpdeskurl']);
    }

    /**
     * Sending to a suspended user is recorded as given up, and nothing goes out.
     */
    public function test_send_suspended_user_not_recorded_as_sent(): void {
        global $DB;
        $this->resetAfterTest();
        $sink = $this->redirectEmails();
        $user = $this->getDataGenerator()->create_user(['email' => 'gone@example.com', 'suspended' => 1]);

        $id = mailer::send($user, 'invitation', 'Hello', 'Body');

        $this->assertSame('gaveup', $DB->get_field('local_inrebus_email', 'status', ['id' => $id]));
        $this->assertEquals(0, $sink->count());
        $sink->close();
    }

    /**
     * A failed core email that carries a reset token is stored without its text and is not retried.
     */
    public function test_observer_drops_token_emails(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();

        $this->fire_email_failed($user, 'Password reset', 'Go to ' . $CFG->wwwroot . '/login/forgot_password.php?token=abc123', '451 try later');

        $row = $DB->get_record('local_inrebus_email', ['userid' => $user->id], '*', MUST_EXIST);
        $this->assertNull($row->body);
        $this->assertSame('gaveup', $row->status);
    }
}
