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
use local_inrebus\check\email_disabled;
use local_inrebus\check\inaz_sync;
use local_inrebus\check\placeholder_emails;
use local_inrebus\check\signin_methods;
use local_inrebus\check\smtp_reachable;

/**
 * Tests for the Dussmann checks: SMTP reachability, switched-off email, placeholder addresses, the Inaz task, sign-in methods.
 *
 * @package    local_inrebus
 * @category   test
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(smtp_reachable::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(email_disabled::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(placeholder_emails::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(inaz_sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(signin_methods::class)]
final class dussmann_test extends \advanced_testcase {

    /**
     * Create a user whose auth is "inaz".
     *
     * There is no auth_inaz plugin in the test site, and user_create_user() cleans an unknown auth value
     * (core_user::clean_field, PARAM_AUTH) with a debugging() call, so the value is written straight to the table.
     *
     * @param array $record Generator record.
     * @return \stdClass
     */
    private function create_inaz_user(array $record = []): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user($record);
        $DB->set_field('user', 'auth', 'inaz', ['id' => $user->id]);
        $user->auth = 'inaz';
        return $user;
    }

    /**
     * Areas, issues and names of the new checks; none of them offers a fix.
     */
    public function test_areas_issues_and_no_fixes(): void {
        $expected = [
            [new smtp_reachable(), 'mail', ['3', '5']],
            [new email_disabled(), 'mail', ['5', '6']],
            [new placeholder_emails(), 'mail', ['5', '6']],
            [new inaz_sync(), 'system', ['6']],
            [new signin_methods(), 'mail', ['5']],
        ];
        foreach ($expected as [$check, $area, $issues]) {
            $this->assertSame($area, $check->get_area());
            $this->assertSame($issues, $check->get_issues());
            $this->assertNotSame('', $check->get_name());
            $this->assertSame([], $check->get_fixes());
        }
    }

    /**
     * Host lists: semicolons, default port 25, explicit ports.
     */
    public function test_smtp_parse_hosts(): void {
        $this->assertSame([], smtp_reachable::parse_hosts(''));
        $this->assertSame([
            ['host' => 'smtp.example.com', 'port' => 25],
            ['host' => 'relay.example.com', 'port' => 587],
            ['host' => 'ssl.example.com', 'port' => 465],
        ], smtp_reachable::parse_hosts(' smtp.example.com ; relay.example.com:587;ssl.example.com:465;; '));
    }

    /**
     * smtp_reachable: INFO without hosts, OK for a host that accepts a connection, ERROR for a closed port.
     */
    public function test_smtp_reachable_statuses(): void {
        global $CFG;
        $this->resetAfterTest();
        $check = new smtp_reachable();

        $CFG->smtphosts = '';
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        // A listening socket on the loopback interface accepts the connection in the kernel backlog.
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($server === false) {
            $this->markTestSkipped('Cannot open a loopback listening socket: ' . $errstr);
        }
        $name = stream_socket_get_name($server, false);
        $CFG->smtphosts = $name;
        $result = $check->get_result();
        $this->assertSame(result::OK, $result->get_status());
        $this->assertStringContainsString(get_string('dussmann_smtp_reachable', 'local_inrebus'), $result->get_details());
        fclose($server);

        // The port is closed now: connection refused.
        $result = $check->get_result();
        $this->assertSame(result::ERROR, $result->get_status());
        $this->assertStringContainsString('127.0.0.1', $result->get_details());

        // One good host is not enough: every host must be reachable.
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $CFG->smtphosts = stream_socket_get_name($server, false) . ';' . $name;
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        fclose($server);
    }

    /**
     * email_disabled: warns only for active users with a real address; placeholders and suspended users are ignored.
     */
    public function test_email_disabled_statuses(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('placeholderpatterns', "noemail.test\n@fake.invalid", 'local_inrebus');
        $generator = $this->getDataGenerator();
        $check = new email_disabled();

        $this->assertSame(result::OK, $check->get_result()->get_status());

        // Placeholder address with email off: expected, so still OK. Suspended users do not count.
        $this->create_inaz_user(['email' => 'x1@NoEmail.test', 'emailstop' => 1]);
        $generator->create_user(['email' => 'real.suspended@example.com', 'emailstop' => 1, 'suspended' => 1]);
        $result = $check->get_result();
        $this->assertSame(result::OK, $result->get_status());

        // Real addresses with email off: warning, counts by auth, no addresses shown.
        $this->create_inaz_user(['email' => 'secret.one@example.com', 'emailstop' => 1]);
        $this->create_inaz_user(['email' => 'secret.two@example.com', 'emailstop' => 1]);
        $generator->create_user(['email' => 'secret.three@example.com', 'emailstop' => 1]);
        $generator->create_user(['email' => 'switched.on@example.com', 'emailstop' => 0]);
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString(
            get_string('dussmann_emaildisabled_warning', 'local_inrebus', (object) ['real' => 3, 'placeholder' => 1]),
            $result->get_summary());
        $this->assertStringContainsString('inaz', $result->get_details());
        $this->assertStringContainsString('/local/inrebus/rollout.php', $result->get_details());
        $this->assertStringNotContainsString('secret.one@example.com', $result->get_details());
        $this->assertStringNotContainsString('secret.one@example.com', $result->get_summary());

        // Switching them on (what the reenable rollout does) clears the warning.
        $DB->set_field('user', 'emailstop', 0, ['emailstop' => 1]);
        $this->assertSame(result::OK, $check->get_result()->get_status());
    }

    /**
     * email_disabled without placeholder patterns: every address counts as real.
     */
    public function test_email_disabled_without_patterns(): void {
        $this->resetAfterTest();
        set_config('placeholderpatterns', '', 'local_inrebus');
        $this->getDataGenerator()->create_user(['email' => 'x1@noemail.test', 'emailstop' => 1]);
        $this->assertSame(result::WARNING, (new email_disabled())->get_result()->get_status());
    }

    /**
     * placeholder_emails: INFO without patterns, OK with none found, WARNING with active placeholder users.
     */
    public function test_placeholder_emails_statuses(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $check = new placeholder_emails();

        set_config('placeholderpatterns', '', 'local_inrebus');
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        set_config('placeholderpatterns', "noemail.test\n@fake.invalid", 'local_inrebus');
        $generator->create_user(['email' => 'real@example.com']);
        $this->assertSame(result::OK, $check->get_result()->get_status());

        // Matching is case-insensitive and by substring. Only suspended: still no active user to worry about.
        $generator->create_user(['email' => 'old1@NOEMAIL.test', 'suspended' => 1]);
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $generator->create_user(['email' => 'a1@NoEmail.test']);
        $generator->create_user(['email' => 'a2@noemail.test']);
        $generator->create_user(['email' => 'a3@fake.invalid']);
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString(
            get_string('dussmann_placeholder_warning', 'local_inrebus', (object) ['active' => 3, 'suspended' => 1]),
            $result->get_summary());
        // Domains with counts, no addresses.
        $this->assertStringContainsString('noemail.test', $result->get_details());
        $this->assertStringNotContainsString('a1@', $result->get_details());
        $this->assertStringNotContainsString('real@example.com', $result->get_details());
    }

    /**
     * The shared helpers: matches() and sql_condition() agree, and an empty list matches nothing.
     */
    public function test_placeholder_helpers(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $match = $generator->create_user(['email' => 'p@Placeholder.EXAMPLE']);
        $other = $generator->create_user(['email' => 'p@example.com']);
        // A percent sign in a pattern is literal, not a wildcard.
        $percent = $generator->create_user(['email' => 'abc@example.com']);

        $patterns = ['placeholder.example', '100%'];
        $this->assertTrue(placeholder_emails::matches('X@PLACEHOLDER.example', $patterns));
        $this->assertFalse(placeholder_emails::matches('x@example.com', $patterns));
        $this->assertFalse(placeholder_emails::matches('x@example.com', []));

        [$sql, $params] = placeholder_emails::sql_condition('u.email', 'ph', $patterns);
        $ids = $DB->get_fieldset_sql("SELECT u.id FROM {user} u WHERE $sql", $params);
        $this->assertSame([(int) $match->id], array_map('intval', $ids));
        $this->assertNotContains((string) $other->id, $ids);
        $this->assertNotContains((string) $percent->id, $ids);

        [$sql, $params] = placeholder_emails::sql_condition('u.email', 'ph', []);
        $this->assertSame([], $DB->get_fieldset_sql("SELECT u.id FROM {user} u WHERE $sql", $params));
    }

    /**
     * Insert (or update) the scheduled task record for the fake Inaz task. The classname index is unique.
     *
     * @param array $overrides
     */
    private function set_task(array $overrides = []): void {
        global $DB;
        $record = $overrides + [
            'component' => 'local_inrebus', 'classname' => '\\local_inrebus\\task\\fake_inaz_import',
            'lastruntime' => time() - HOURSECS, 'nextruntime' => time() + HOURSECS,
            'minute' => '0', 'hour' => '3', 'day' => '*', 'month' => '*', 'dayofweek' => '*',
            'faildelay' => 0, 'customised' => 0, 'disabled' => 0,
        ];
        $existing = $DB->get_record('task_scheduled', ['classname' => $record['classname']]);
        if ($existing) {
            $record['id'] = $existing->id;
            $DB->update_record('task_scheduled', (object) $record);
        } else {
            $DB->insert_record('task_scheduled', (object) $record);
        }
    }

    /**
     * inaz_sync: INFO when unset; ERROR when missing, disabled, never run or stale; WARNING when failing; OK otherwise.
     */
    public function test_inaz_sync_statuses(): void {
        $this->resetAfterTest();
        $check = new inaz_sync();

        set_config('inaztaskclass', '', 'local_inrebus');
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        // Configured without the leading backslash: core stores it with one.
        set_config('inaztaskclass', 'local_inrebus\\task\\fake_inaz_import', 'local_inrebus');
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        $this->set_task(['disabled' => 1]);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        $this->set_task(['lastruntime' => 0]);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        $this->set_task(['lastruntime' => time() - 27 * HOURSECS]);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        $this->set_task(['lastruntime' => time() - 25 * HOURSECS]);
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $this->set_task(['faildelay' => 120]);
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        $this->set_task(['faildelay' => 0]);
        $result = $check->get_result();
        $this->assertSame(result::OK, $result->get_status());
        $this->assertStringContainsString('fake_inaz_import', $result->get_summary());
    }

    /**
     * Counts that signin_methods reports, read from the database the same way a person would count them.
     *
     * @param string $auth
     * @return int[] [total, never]
     */
    private function active_counts(string $auth): array {
        global $DB;
        $where = "auth = :auth AND deleted = 0 AND suspended = 0 AND username <> 'guest'";
        return [
            $DB->count_records_select('user', $where, ['auth' => $auth]),
            $DB->count_records_select('user', $where . ' AND lastaccess = 0', ['auth' => $auth]),
        ];
    }

    /**
     * signin_methods: no OAuth 2 assumption; external auths come from settings; unlisted disabled auths are a warning.
     */
    public function test_signin_methods_statuses(): void {
        global $CFG;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $check = new signin_methods();
        $CFG->auth = 'email';
        set_config('externalauths', '', 'local_inrebus');

        $generator->create_user();
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        // Users of an auth plugin that is not enabled and not listed: probably a custom external sign-in.
        $inaz = $this->create_inaz_user();
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('inaz', $result->get_details());
        $this->assertStringContainsString(
            get_string('mail_signin_unlisted', 'local_inrebus', 1), $result->get_summary());

        // Listed as external: informational, marked as no password email, never given a password email.
        set_config('externalauths', "Inaz\n", 'local_inrebus');
        $result = $check->get_result();
        $this->assertSame(result::INFO, $result->get_status());
        $this->assertStringContainsString(get_string('mail_signin_external', 'local_inrebus'), $result->get_details());

        // Manual users waiting for a password email are counted, external ones are not.
        $waiting = $generator->create_user();
        set_user_preference('create_password', 1, $waiting);
        set_user_preference('create_password', 1, $inaz);
        [$manual, $never] = $this->active_counts('manual');
        $result = $check->get_result();
        $this->assertSame(result::INFO, $result->get_status());
        $this->assertSame(get_string('mail_signin_info', 'local_inrebus', (object) [
            'external' => 1, 'manual' => $manual, 'waiting' => 1, 'never' => $never,
        ]), $result->get_summary());

        // No Microsoft or OAuth 2 wording anywhere.
        $this->assertStringNotContainsString('OAuth', $result->get_summary() . $result->get_details());
        $this->assertSame([], $check->get_fixes());
    }
}
