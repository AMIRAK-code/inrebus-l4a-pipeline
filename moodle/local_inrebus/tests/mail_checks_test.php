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
use local_inrebus\check\bounce_threshold;
use local_inrebus\check\email_diversion;
use local_inrebus\check\email_failures;
use local_inrebus\check\password_emails_pending;
use local_inrebus\check\recipient_domains;
use local_inrebus\check\signin_methods;
use local_inrebus\check\smtp_config;

/**
 * Tests for the mail health checks and their fixes.
 *
 * @covers \local_inrebus\check\smtp_config
 * @covers \local_inrebus\check\email_diversion
 * @covers \local_inrebus\check\password_emails_pending
 * @covers \local_inrebus\check\email_failures
 * @covers \local_inrebus\check\bounce_threshold
 * @covers \local_inrebus\check\recipient_domains
 * @covers \local_inrebus\check\signin_methods
 *
 * @package    local_inrebus
 * @category   test
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(smtp_config::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(email_diversion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(password_emails_pending::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(email_failures::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(bounce_threshold::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(recipient_domains::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(signin_methods::class)]
final class mail_checks_test extends \advanced_testcase {

    /**
     * Insert a row in the email log.
     *
     * @param array $overrides
     * @return int
     */
    private function add_email_row(array $overrides = []): int {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['email' => 'row' . random_int(1, 999999) . '@example.com']);
        $now = time();
        return (int) $DB->insert_record('local_inrebus_email', (object) ($overrides + [
            'userid' => $user->id, 'kind' => 'core', 'courseid' => 0, 'subject' => 'S', 'body' => 'B',
            'errorinfo' => '550 User unknown', 'status' => 'failed', 'attempts' => 0, 'nextretry' => $now - 10,
            'timecreated' => $now - HOURSECS, 'timemodified' => $now - HOURSECS,
        ]));
    }

    /**
     * Make a user wait for the password email since a given time.
     *
     * @param int $secondsago
     * @param array $record
     * @return \stdClass
     */
    private function waiting_user(int $secondsago, array $record = []): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user($record);
        $DB->set_field('user', 'timecreated', time() - $secondsago, ['id' => $user->id]);
        set_user_preference('create_password', 1, $user);
        return $DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST);
    }

    /**
     * Check metadata.
     */
    public function test_areas_and_issues(): void {
        foreach ([new smtp_config(), new email_diversion(), new password_emails_pending(), new email_failures(),
                new bounce_threshold(), new recipient_domains(), new signin_methods()] as $check) {
            $this->assertSame('mail', $check->get_area());
            $this->assertNotEmpty($check->get_issues());
            $this->assertNotSame('', $check->get_name());
        }
    }

    /**
     * smtp_config: a shared mailbox as login or sender is an error; the password is never shown.
     */
    public function test_smtp_config_statuses(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('environment', 'production', 'local_inrebus');
        set_config('sharedmailboxes', "Helpdesk@Lms.example.org\nboss@example.com", 'local_inrebus');
        $CFG->smtphosts = 'smtp.example.com:587';
        $CFG->smtppass = 'TopSecretPassword';
        $CFG->smtpuser = 'helpdesk@lms.example.org';
        $CFG->noreplyaddress = 'helpdesk@lms.example.org';
        $CFG->emaildkimselector = 'moodle';
        $check = new smtp_config();

        $result = $check->get_result();
        $this->assertSame(result::ERROR, $result->get_status());
        $this->assertStringContainsString('smtpuser, noreplyaddress', $result->get_summary());
        $this->assertStringNotContainsString('TopSecretPassword', $result->get_details());
        $this->assertStringNotContainsString('TopSecretPassword', $result->get_summary());

        $CFG->smtpuser = 'robot@lms.example.org';
        $CFG->noreplyaddress = 'BOSS@example.com';
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        $CFG->noreplyaddress = 'noreply@lms.example.org';
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $CFG->emaildkimselector = '';
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        $CFG->smtphosts = '';
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        set_config('environment', 'development', 'local_inrebus');
        $this->assertSame(result::INFO, $check->get_result()->get_status());
    }

    /**
     * smtp_config fix: dry run changes nothing, the real run changes the address, and it is idempotent.
     */
    public function test_smtp_config_fix(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('sharedmailboxes', 'helpdesk@lms.example.org', 'local_inrebus');
        $CFG->noreplyaddress = 'helpdesk@lms.example.org';
        $check = new smtp_config();

        $this->assertArrayHasKey('usenoreply', $check->get_fixes());
        $this->assertSame('confirm', $check->get_fixes()['usenoreply']->risk);

        $dry = $check->fix('usenoreply', true);
        $this->assertTrue($dry->success);
        $this->assertEquals(1, $dry->affected);
        $this->assertStringContainsString('noreply@lms.example.org', $dry->message);
        $this->assertSame('helpdesk@lms.example.org', $CFG->noreplyaddress);
        $this->assertNotSame('noreply@lms.example.org', get_config('core', 'noreplyaddress'));

        $real = $check->fix('usenoreply', false);
        $this->assertTrue($real->success);
        $this->assertEquals(1, $real->affected);
        $this->assertSame('noreply@lms.example.org', get_config('core', 'noreplyaddress'));

        $again = $check->fix('usenoreply', false);
        $this->assertTrue($again->success);
        $this->assertEquals(0, $again->affected);
        $this->assertSame('noreply@lms.example.org', get_config('core', 'noreplyaddress'));
    }

    /**
     * email_diversion: every status path.
     */
    public function test_email_diversion_statuses(): void {
        global $CFG;
        $this->resetAfterTest();
        $check = new email_diversion();
        $CFG->divertallemailsto = '';
        $CFG->noemailever = false;

        set_config('environment', 'production', 'local_inrebus');
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $CFG->divertallemailsto = 'test@example.com';
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        set_config('environment', 'development', 'local_inrebus');
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $CFG->divertallemailsto = '';
        $this->assertSame(result::CRITICAL, $check->get_result()->get_status());

        $CFG->noemailever = true;
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->assertSame([], $check->get_fixes());

        set_config('environment', 'production', 'local_inrebus');
        $this->assertSame(result::CRITICAL, $check->get_result()->get_status());

        set_config('environment', 'development', 'local_inrebus');
        $CFG->noemailever = false;
        $CFG->divertallemailsto = 'test@example.com';
        $CFG->divertallemailsexcept = 'learner';
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        $CFG->divertallemailsexcept = '';
    }

    /**
     * password_emails_pending: none, within the grace period, waiting, and waiting for over a day.
     */
    public function test_password_emails_pending_statuses(): void {
        $this->resetAfterTest();
        set_config('passwordgrace', 1800, 'local_inrebus');
        $check = new password_emails_pending();

        $this->assertSame(result::OK, $check->get_result()->get_status());

        $this->waiting_user(60);
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $this->waiting_user(2 * HOURSECS, ['firstname' => 'Ada', 'lastname' => 'Lovelace', 'email' => 'ada@example.com']);
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('Ada Lovelace', $result->get_details());
        $this->assertStringContainsString('ada@example.com', $result->get_details());

        $this->waiting_user(3 * DAYSECS);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
    }

    /**
     * password_emails_pending: suspended users and users without the preference are not listed.
     */
    public function test_password_emails_pending_ignores_others(): void {
        $this->resetAfterTest();
        set_config('passwordgrace', 1800, 'local_inrebus');
        $this->waiting_user(2 * HOURSECS, ['suspended' => 1]);
        $user = $this->getDataGenerator()->create_user();
        global $DB;
        $DB->set_field('user', 'timecreated', time() - 2 * HOURSECS, ['id' => $user->id]);

        $this->assertSame(result::OK, (new password_emails_pending())->get_result()->get_status());
    }

    /**
     * password_emails_pending: the details list at most 50 users and count the rest.
     */
    public function test_password_emails_pending_caps_details(): void {
        $this->resetAfterTest();
        set_config('passwordgrace', 1800, 'local_inrebus');
        for ($i = 0; $i < 52; $i++) {
            $this->waiting_user(2 * HOURSECS);
        }
        $result = (new password_emails_pending())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString(get_string('mail_andmore', 'local_inrebus', 2), $result->get_details());
        $this->assertEquals(50, substr_count($result->get_details(), '<tr') - 1);
    }

    /**
     * password_emails_pending fix: the dry run sends nothing; the real run resends, capped by retrybatch.
     */
    public function test_password_emails_pending_fix(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('passwordgrace', 1800, 'local_inrebus');
        set_config('retrybatch', 2, 'local_inrebus');
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $users[] = $this->waiting_user(2 * HOURSECS, ['email' => 'wait' . $i . '@example.com']);
        }
        $check = new password_emails_pending();
        $fix = $check->get_fixes()['resend'];
        $this->assertSame('confirm', $fix->risk);
        $this->assertTrue($fix->autosafe);
        $sink = $this->redirectEmails();

        $dry = $check->fix('resend', true);
        $this->assertTrue($dry->success);
        $this->assertEquals(2, $dry->affected);
        $this->assertCount(2, $dry->details);
        $this->assertEquals(0, $sink->count());
        $this->assertEquals(3, $DB->count_records('user_preferences', ['name' => 'create_password']));
        $this->assertEquals(0, $DB->count_records('local_inrebus_email'));

        $real = $check->fix('resend', false);
        $this->assertTrue($real->success);
        $this->assertEquals(2, $real->affected);
        $this->assertEquals(2, $sink->count());
        $this->assertEquals(1, $DB->count_records('user_preferences', ['name' => 'create_password']));
        $this->assertEquals(2, $DB->count_records('local_inrebus_email', ['kind' => 'password', 'status' => 'sent']));
        $this->assertEquals(0, $DB->count_records_select('local_inrebus_email', 'body IS NOT NULL'));

        $last = $check->fix('resend', false);
        $this->assertEquals(1, $last->affected);
        $none = $check->fix('resend', false);
        $this->assertEquals(0, $none->affected);
        $sink->close();
    }

    /**
     * email_failures: statuses, the 14 day window and the temporary-error call-out.
     */
    public function test_email_failures_statuses(): void {
        $this->resetAfterTest();
        $check = new email_failures();
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $this->add_email_row(['status' => 'sent', 'errorinfo' => null]);
        $this->add_email_row(['status' => 'gaveup', 'timecreated' => time() - 20 * DAYSECS]);
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $this->add_email_row(['kind' => 'password', 'errorinfo' => '550 User unknown']);
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringNotContainsString(get_string('mail_failures_limit', 'local_inrebus', 1), $result->get_details());

        $this->add_email_row(['errorinfo' => '452 4.5.3 Too many recipients']);
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString(get_string('mail_failures_limit', 'local_inrebus', 1), $result->get_details());

        $this->add_email_row(['status' => 'gaveup']);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
    }

    /**
     * email_failures fix retrynow: the dry run sends nothing, the real run sends due rows up to retrybatch.
     */
    public function test_email_failures_fix_retrynow(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('retrybatch', 2, 'local_inrebus');
        $ids = [$this->add_email_row(), $this->add_email_row(), $this->add_email_row()];
        $check = new email_failures();
        $fix = $check->get_fixes()['retrynow'];
        $this->assertSame('confirm', $fix->risk);
        $this->assertTrue($fix->autosafe);
        $sink = $this->redirectEmails();

        $dry = $check->fix('retrynow', true);
        $this->assertTrue($dry->success);
        $this->assertEquals(2, $dry->affected);
        $this->assertEquals(0, $sink->count());
        $this->assertEquals(3, $DB->count_records('local_inrebus_email', ['status' => 'failed']));

        $real = $check->fix('retrynow', false);
        $this->assertTrue($real->success);
        $this->assertEquals(2, $real->affected);
        $this->assertEquals(2, $sink->count());
        $this->assertEquals(1, $DB->count_records('local_inrebus_email', ['status' => 'failed']));
        $this->assertNotEmpty($ids);
        $sink->close();
    }

    /**
     * email_failures fix retrygaveup: only temporary errors go back to the queue, capped by retrybatch.
     */
    public function test_email_failures_fix_retrygaveup(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('retrybatch', 1, 'local_inrebus');
        $temp1 = $this->add_email_row(['status' => 'gaveup', 'attempts' => 3, 'nextretry' => 0,
            'errorinfo' => '421 Try again later']);
        $perm = $this->add_email_row(['status' => 'gaveup', 'attempts' => 3, 'nextretry' => 0,
            'errorinfo' => '550 5.1.1 User unknown']);
        $temp2 = $this->add_email_row(['status' => 'gaveup', 'attempts' => 3, 'nextretry' => 0,
            'errorinfo' => 'Daily sending quota exceeded']);
        $check = new email_failures();
        $this->assertSame('confirm', $check->get_fixes()['retrygaveup']->risk);

        $dry = $check->fix('retrygaveup', true);
        $this->assertTrue($dry->success);
        $this->assertEquals(1, $dry->affected);
        $this->assertEquals(3, $DB->count_records('local_inrebus_email', ['status' => 'gaveup']));

        $before = time();
        $real = $check->fix('retrygaveup', false);
        $this->assertEquals(1, $real->affected);
        $row = $DB->get_record('local_inrebus_email', ['id' => $temp1], '*', MUST_EXIST);
        $this->assertSame('failed', $row->status);
        $this->assertEquals(0, $row->attempts);
        $this->assertGreaterThanOrEqual($before, (int) $row->nextretry);
        $this->assertSame('gaveup', $DB->get_field('local_inrebus_email', 'status', ['id' => $perm]));
        $this->assertSame('gaveup', $DB->get_field('local_inrebus_email', 'status', ['id' => $temp2]));

        $second = $check->fix('retrygaveup', false);
        $this->assertEquals(1, $second->affected);
        $this->assertSame('failed', $DB->get_field('local_inrebus_email', 'status', ['id' => $temp2]));
        $third = $check->fix('retrygaveup', false);
        $this->assertEquals(0, $third->affected);
        $this->assertSame('gaveup', $DB->get_field('local_inrebus_email', 'status', ['id' => $perm]));
    }

    /**
     * bounce_threshold: not applicable without bounce handling; lists only users over the threshold.
     */
    public function test_bounce_threshold_statuses(): void {
        global $CFG;
        $this->resetAfterTest();
        $check = new bounce_threshold();
        $CFG->handlebounces = 0;
        $this->assertSame(result::NA, $check->get_result()->get_status());

        $CFG->handlebounces = 1;
        $CFG->minbounces = 2;
        $CFG->bounceratio = 0.2;
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $over = $this->getDataGenerator()->create_user(['firstname' => 'Bouncy', 'lastname' => 'Bob']);
        set_user_preference('email_bounce_count', 5, $over);
        set_user_preference('email_send_count', 10, $over);
        $low = $this->getDataGenerator()->create_user();
        set_user_preference('email_bounce_count', 5, $low);
        set_user_preference('email_send_count', 500, $low);
        // Bounces but no send count: core's over_bounce_threshold() divides by zero and email_to_user() fails
        // for this user, so the check lists them on purpose (see bounce_threshold::users_over_threshold()).
        $nosend = $this->getDataGenerator()->create_user(['firstname' => 'Nosend', 'lastname' => 'Nora']);
        set_user_preference('email_bounce_count', 5, $nosend);

        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('Bouncy Bob', $result->get_details());
        $this->assertStringContainsString('Nosend Nora', $result->get_details());
        // The user with a low bounce ratio is not listed.
        $this->assertStringNotContainsString(fullname($low), $result->get_details());
        $this->assertStringContainsString(get_string('mail_bounce_some', 'local_inrebus', 2), $result->get_summary());
    }

    /**
     * bounce_threshold fix: the dry run changes nothing, the real run resets the count.
     */
    public function test_bounce_threshold_fix(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $CFG->handlebounces = 1;
        $CFG->minbounces = 2;
        $CFG->bounceratio = 0.2;
        $user = $this->getDataGenerator()->create_user();
        set_user_preference('email_bounce_count', 5, $user);
        set_user_preference('email_send_count', 10, $user);
        $check = new bounce_threshold();
        $this->assertSame('confirm', $check->get_fixes()['resetbounces']->risk);

        $dry = $check->fix('resetbounces', true);
        $this->assertTrue($dry->success);
        $this->assertEquals(1, $dry->affected);
        $this->assertEquals(5, $DB->get_field('user_preferences', 'value',
            ['userid' => $user->id, 'name' => 'email_bounce_count']));

        $real = $check->fix('resetbounces', false);
        $this->assertEquals(1, $real->affected);
        $this->assertEquals(0, $DB->get_field('user_preferences', 'value',
            ['userid' => $user->id, 'name' => 'email_bounce_count']));
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->assertEquals(0, $check->fix('resetbounces', false)->affected);
    }

    /**
     * recipient_domains: invalid addresses are errors.
     */
    public function test_recipient_domains_invalid(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_user(['email' => 'not-an-address']);
        $result = (new recipient_domains())->get_result();
        $this->assertSame(result::ERROR, $result->get_status());
        $this->assertStringContainsString(get_string('mail_domains_invalid', 'local_inrebus', 1), $result->get_summary());
        $this->assertSame([], (new recipient_domains())->get_fixes());
    }

    /**
     * recipient_domains: a domain close to a known one is a warning, and no address is shown.
     */
    public function test_recipient_domains_typo(): void {
        $this->resetAfterTest();
        set_config('knowndomains', "dussmann.example\nexample.com", 'local_inrebus');
        $generator = $this->getDataGenerator();
        $generator->create_user(['email' => 'a@dussmann.example']);
        $generator->create_user(['email' => 'b@Dussman.example']);
        $generator->create_user(['email' => 'c@dussman.example']);
        $generator->create_user(['email' => 'd@unrelated.test']);

        $result = (new recipient_domains())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('dussman.example', $result->get_details());
        $this->assertStringContainsString('dussmann.example', $result->get_details());
        $this->assertStringNotContainsString('unrelated.test', $result->get_details());
        $this->assertStringNotContainsString('b@', $result->get_details());
    }

    /**
     * recipient_domains: OK when every domain is known, INFO when no known domains are configured.
     */
    public function test_recipient_domains_ok_and_info(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_user(['email' => 'a@dussmann.example']);
        $check = new recipient_domains();

        $this->assertSame(result::INFO, $check->get_result()->get_status());

        set_config('knowndomains', "dussmann.example\nexample.com", 'local_inrebus');
        $this->assertSame(result::OK, $check->get_result()->get_status());
    }

    // signin_methods is covered by dussmann_test::test_signin_methods_statuses (Inaz external sign-in, no OAuth 2 assumption).
}
