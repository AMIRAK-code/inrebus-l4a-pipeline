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
use local_inrebus\local\brevo;
use local_inrebus\local\brevo_client;

/**
 * Tests for the Brevo module: event storage, the API client, sync, both checks and their fixes.
 *
 * @covers \local_inrebus\local\brevo
 * @covers \local_inrebus\local\brevo_client
 * @covers \local_inrebus\check\brevo_smtp
 * @covers \local_inrebus\check\brevo_events
 * @covers \local_inrebus\task\sync_brevo_events
 *
 * @package    local_inrebus
 * @category   test
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(brevo::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(brevo_client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_inrebus\check\brevo_smtp::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_inrebus\check\brevo_events::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_inrebus\task\sync_brevo_events::class)]
final class brevo_test extends \advanced_testcase {

    /** @var string A fake API key, used to prove it never leaks. */
    private const KEY = 'xkeysib-test-secret-123';

    /**
     * Queue a JSON answer for the next request of Moodle's curl class (PHPUnit only, status 200).
     *
     * @param array $data
     */
    private function mock_json(array $data): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        \curl::mock_response(json_encode($data));
    }

    /**
     * Insert an event row directly.
     *
     * @param string $email
     * @param string $event
     * @param int $age Seconds ago.
     * @param int $userid
     */
    private function add_event(string $email, string $event, int $age = 60, int $userid = 0): void {
        global $DB;
        $DB->insert_record('local_inrebus_brevo_event', (object) ['email' => $email, 'userid' => $userid,
            'event' => $event, 'messageid' => 'm' . random_int(1, 999999), 'reason' => 'because', 'subject' => 'Hi',
            'eventtime' => time() - $age, 'source' => 'webhook', 'timecreated' => time()]);
    }

    /**
     * Event names of both Brevo vocabularies are grouped.
     */
    public function test_classify_event(): void {
        $this->assertSame('permanent', brevo::classify_event('hard_bounce'));
        $this->assertSame('permanent', brevo::classify_event('hardBounces'));
        $this->assertSame('permanent', brevo::classify_event('invalid_email'));
        $this->assertSame('permanent', brevo::classify_event('blocked'));
        $this->assertSame('permanent', brevo::classify_event('spam'));
        $this->assertSame('permanent', brevo::classify_event('unsubscribed'));
        $this->assertSame('temporary', brevo::classify_event('soft_bounce'));
        $this->assertSame('temporary', brevo::classify_event('Deferred'));
        $this->assertSame('ok', brevo::classify_event('delivered'));
        $this->assertSame('ok', brevo::classify_event('opened'));
        $this->assertSame('ok', brevo::classify_event('clicks'));
        $this->assertSame('unknown', brevo::classify_event('something_new'));
        $this->assertSame('unknown', brevo::classify_event(''));
    }

    /**
     * Webhook token: constant-time comparison, closed while unset.
     */
    public function test_verify_token(): void {
        $this->resetAfterTest();
        $this->assertFalse(brevo::verify_token(''));
        $this->assertFalse(brevo::verify_token('anything'));
        set_config('brevowebhooktoken', 's3cret-token', 'local_inrebus');
        $this->assertTrue(brevo::verify_token('s3cret-token'));
        $this->assertFalse(brevo::verify_token('s3cret-tokeN'));
        $this->assertFalse(brevo::verify_token(''));
    }

    /**
     * The masked address keeps only the first letter and the domain.
     */
    public function test_mask_email(): void {
        $this->assertSame('j***@example.com', brevo::mask_email('jane@example.com'));
        $this->assertSame('***', brevo::mask_email('nonsense'));
    }

    /**
     * Events are normalised, matched to users case-insensitively, de-duplicated; unknown or blank ones ignored.
     */
    public function test_store_event(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['email' => 'Jane.Doe@Example.com']);
        $ts = time() - 100;

        $webhook = ['event' => 'hard_bounce', 'email' => ' JANE.DOE@example.COM ', 'message-id' => '<abc@smtp>',
            'ts_event' => $ts, 'reason' => 'mailbox unknown', 'subject' => 'Welcome'];
        $this->assertTrue(brevo::store_event($webhook, 'webhook'));
        $row = $DB->get_record('local_inrebus_brevo_event', []);
        $this->assertSame('jane.doe@example.com', $row->email);
        $this->assertEquals($user->id, $row->userid);
        $this->assertSame('hard_bounce', $row->event);
        $this->assertSame('<abc@smtp>', $row->messageid);
        $this->assertEquals($ts, $row->eventtime);
        $this->assertSame('webhook', $row->source);
        $this->assertSame('mailbox unknown', $row->reason);

        // Same message, event and time: stored once, also when the API spells it differently.
        $this->assertFalse(brevo::store_event($webhook, 'webhook'));
        $this->assertFalse(brevo::store_event(['event' => 'hardBounces', 'email' => 'jane.doe@example.com',
            'messageId' => '<abc@smtp>', 'date' => gmdate('c', $ts)], 'api'));
        $this->assertSame(1, $DB->count_records('local_inrebus_brevo_event'));

        // Another event for the same message is a new row; the API vocabulary is mapped.
        $this->assertTrue(brevo::store_event(['event' => 'delivered', 'email' => 'jane.doe@example.com',
            'messageId' => '<abc@smtp>', 'date' => gmdate('c', $ts + 5)], 'api'));
        $this->assertTrue(brevo::store_event(['event' => 'invalid', 'email' => 'jane.doe@example.com',
            'messageId' => '<def@smtp>', 'date' => gmdate('c', $ts + 6)], 'api'));
        $this->assertTrue($DB->record_exists('local_inrebus_brevo_event', ['event' => 'invalid_email', 'source' => 'api']));
        $this->assertEquals($ts + 5, $DB->get_field('local_inrebus_brevo_event', 'eventtime', ['event' => 'delivered']));

        // Ignored: blank, invalid, unknown address, blank event.
        $this->assertFalse(brevo::store_event(['event' => 'delivered', 'email' => ''], 'webhook'));
        $this->assertFalse(brevo::store_event(['event' => 'delivered', 'email' => 'not-an-address'], 'webhook'));
        $this->assertFalse(brevo::store_event(['event' => 'delivered', 'email' => 'nobody@example.org'], 'webhook'));
        $this->assertFalse(brevo::store_event(['event' => '', 'email' => 'jane.doe@example.com'], 'webhook'));
        $this->assertSame(3, $DB->count_records('local_inrebus_brevo_event'));
    }

    /**
     * latest_event returns the newest row for an address, whatever the case.
     */
    public function test_latest_event(): void {
        $this->resetAfterTest();
        $this->assertNull(brevo::latest_event('a@example.com'));
        $this->assertNull(brevo::latest_event(''));
        $this->add_event('a@example.com', 'delivered', 500);
        $this->add_event('a@example.com', 'hard_bounce', 100);
        $this->add_event('b@example.com', 'delivered', 10);
        $latest = brevo::latest_event('A@Example.com');
        $this->assertSame('hard_bounce', $latest->event);
    }

    /**
     * The client sends the key as a header only and never puts it in an error message.
     */
    public function test_client_errors_hide_the_key(): void {
        $this->resetAfterTest();
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $make = static function (int $code, string $body, int $errno = 0): \curl {
            return new class($code, $body, $errno) extends \curl {
                /** @var int */
                private int $status;
                /** @var string */
                private string $answer;
                /** @var int */
                private int $number;
                /** @var array */
                public array $sentheaders = [];

                // phpcs:ignore moodle.Commenting.MissingDocblock.Missing
                public function __construct(int $status, string $answer, int $number) {
                    parent::__construct();
                    $this->status = $status;
                    $this->answer = $answer;
                    $this->number = $number;
                }

                // phpcs:ignore moodle.Commenting.MissingDocblock.Missing
                public function get($url, $params = [], $options = []) {
                    $this->sentheaders = $this->header;
                    return $this->answer;
                }

                // phpcs:ignore moodle.Commenting.MissingDocblock.Missing
                public function get_info() {
                    return ['http_code' => $this->status];
                }

                // phpcs:ignore moodle.Commenting.MissingDocblock.Missing
                public function get_errno() {
                    return $this->number;
                }
            };
        };

        $curl = $make(200, json_encode(['account' => 'x']));
        $client = new brevo_client(self::KEY, $curl);
        $this->assertSame(['account' => 'x'], $client->account());
        $this->assertContains('api-key: ' . self::KEY, $curl->sentheaders);
        $this->assertContains('accept: application/json', $curl->sentheaders);

        foreach ([
            [401, json_encode(['message' => 'Key ' . self::KEY . ' is invalid']), 0],
            [500, 'oops', 0],
            [429, '', 0],
            [0, '', 28],
            [200, 'not json', 0],
        ] as [$code, $body, $errno]) {
            try {
                (new brevo_client(self::KEY, $make($code, $body, $errno)))->domains();
                $this->fail('Expected an exception for HTTP ' . $code . '/' . $errno);
            } catch (\moodle_exception $e) {
                $this->assertStringNotContainsString(self::KEY, $e->getMessage() . $e->debuginfo);
            }
        }
        $this->expectException(\moodle_exception::class);
        (new brevo_client('', $make(200, '{}')))->account();
    }

    /**
     * Sync reads the API events, stores the new ones and skips duplicates on a second run.
     */
    public function test_sync(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('brevoapikey', self::KEY, 'local_inrebus');
        $this->getDataGenerator()->create_user(['email' => 'learner@example.com']);
        $now = time();
        $events = ['events' => [
            ['email' => 'learner@example.com', 'event' => 'delivered', 'messageId' => '<1@x>',
                'date' => gmdate('c', $now - 600), 'subject' => 'Hello'],
            ['email' => 'learner@example.com', 'event' => 'softBounces', 'messageId' => '<2@x>',
                'date' => gmdate('c', $now - 300), 'reason' => 'mailbox full'],
            ['email' => 'stranger@example.com', 'event' => 'delivered', 'messageId' => '<3@x>',
                'date' => gmdate('c', $now - 300)],
            ['email' => 'learner@example.com', 'event' => 'delivered', 'messageId' => '<old@x>',
                'date' => gmdate('c', $now - 5 * DAYSECS)],
        ]];
        $this->mock_json($events);
        $counts = brevo::sync(DAYSECS);
        $this->assertSame(['fetched' => 4, 'stored' => 2, 'pages' => 1], $counts);
        $this->assertSame(2, $DB->count_records('local_inrebus_brevo_event'));
        $this->assertTrue($DB->record_exists('local_inrebus_brevo_event', ['event' => 'soft_bounce', 'source' => 'api']));

        $this->mock_json($events);
        $this->assertSame(0, brevo::sync(DAYSECS)['stored']);
        $this->assertSame(2, $DB->count_records('local_inrebus_brevo_event'));
    }

    /**
     * Domain status is read from the sender domain list, case-insensitively.
     */
    public function test_domain_status(): void {
        $this->resetAfterTest();
        set_config('brevoapikey', self::KEY, 'local_inrebus');
        $list = ['domains' => [
            ['id' => 1, 'domain_name' => 'Lms.Example.Org', 'authenticated' => true, 'verified' => true],
            ['id' => 2, 'domain_name' => 'other.example', 'authenticated' => false, 'verified' => true],
        ]];
        $this->mock_json($list);
        $this->assertSame(['domain' => 'lms.example.org', 'authenticated' => true, 'verified' => true],
            brevo::domain_status('LMS.EXAMPLE.ORG'));
        $this->mock_json($list);
        $this->assertFalse(brevo::domain_status('other.example')['authenticated']);
        $this->mock_json($list);
        $this->assertNull(brevo::domain_status('missing.example'));
        $this->assertNull(brevo::domain_status(''));
    }

    /**
     * The scheduled task does nothing without a key and syncs with one.
     */
    public function test_task(): void {
        global $DB;
        $this->resetAfterTest();
        $task = new \local_inrebus\task\sync_brevo_events();
        $this->assertNotEmpty($task->get_name());

        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertSame(0, $DB->count_records('local_inrebus_brevo_event'));

        set_config('brevoapikey', self::KEY, 'local_inrebus');
        $this->getDataGenerator()->create_user(['email' => 'learner@example.com']);
        $this->mock_json(['events' => [['email' => 'learner@example.com', 'event' => 'delivered',
            'messageId' => '<t@x>', 'date' => gmdate('c', time() - 60)]]]);
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertSame(1, $DB->count_records('local_inrebus_brevo_event'));
    }

    /**
     * Set the outgoing mail configuration used by the brevo_smtp check.
     *
     * @param string $hosts
     * @param string $secure
     * @param string $noreply
     */
    private function set_mail(string $hosts, string $secure, string $noreply): void {
        global $CFG;
        $CFG->smtphosts = $hosts;
        $CFG->smtpsecure = $secure;
        $CFG->smtpuser = 'login@smtp-brevo.com';
        $CFG->smtppass = 'never-shown-pass';
        $CFG->noreplyaddress = $noreply;
    }

    /**
     * Statuses of the Brevo SMTP check.
     */
    public function test_smtp_check_statuses(): void {
        $this->resetAfterTest();
        $check = new \local_inrebus\check\brevo_smtp();
        set_config('environment', 'production', 'local_inrebus');

        // Nothing configured.
        $this->set_mail('', '', 'noreply@lms.example.org');
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        // Still on the old server.
        $this->set_mail('smtp.oldhost.example:465', 'ssl', 'noreply@lms.example.org');
        $res = $check->get_result();
        $this->assertSame(result::WARNING, $res->get_status());
        $this->assertStringContainsString('smtp.oldhost.example', $res->get_summary());

        // On Brevo, domain matches, no API key: OK (not verified); secrets are never shown.
        set_config('brevosenderdomain', 'lms.example.org', 'local_inrebus');
        $this->set_mail('smtp-relay.brevo.com:587', 'tls', 'noreply@lms.example.org');
        $res = $check->get_result();
        $this->assertSame(result::OK, $res->get_status());
        $this->assertStringNotContainsString('never-shown-pass', $res->get_details() . $res->get_summary());

        // Empty security on production: error; on development only a warning.
        $this->set_mail('smtp-relay.brevo.com:587', '', 'noreply@lms.example.org');
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
        set_config('environment', 'development', 'local_inrebus');
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
        set_config('environment', 'production', 'local_inrebus');

        // Different no-reply domain: warning.
        $this->set_mail('smtp-relay.brevo.com:587', 'tls', 'noreply@other.example');
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        // Wrong port: warning.
        $this->set_mail('smtp-relay.brevo.com:25', 'tls', 'noreply@lms.example.org');
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        // With the API: authenticated domain is OK, not authenticated is an error, key never shown.
        set_config('brevoapikey', self::KEY, 'local_inrebus');
        $this->set_mail('smtp-relay.brevo.com:587', 'tls', 'noreply@lms.example.org');
        $this->mock_json(['domains' => [['domain_name' => 'lms.example.org', 'authenticated' => true, 'verified' => true]]]);
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->mock_json(['domains' => [['domain_name' => 'lms.example.org', 'authenticated' => false, 'verified' => true]]]);
        $res = $check->get_result();
        $this->assertSame(result::ERROR, $res->get_status());
        $this->assertStringNotContainsString(self::KEY, $res->get_details() . $res->get_summary());
        $this->mock_json(['domains' => []]);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
    }

    /**
     * Test send: the dry run says who, writes and sends nothing; the real run sends; a refused address fails.
     */
    public function test_smtp_check_testsend(): void {
        global $DB;
        $this->resetAfterTest();
        $check = new \local_inrebus\check\brevo_smtp();
        $this->assertArrayHasKey('testsend', $check->get_fixes());
        $this->assertSame('confirm', $check->get_fixes()['testsend']->risk);

        $user = $this->getDataGenerator()->create_user(['email' => 'tester@example.com']);
        $this->setUser($user);
        $sink = $this->redirectEmails();

        $dry = $check->fix('testsend', true);
        $this->assertTrue($dry->success);
        $this->assertSame(0, $sink->count());
        $this->assertSame(0, $DB->count_records('local_inrebus_email'));

        $real = $check->fix('testsend', false);
        $this->assertTrue($real->success, $real->message);
        $this->assertSame(1, $sink->count());
        $this->assertSame('tester@example.com', $sink->get_messages()[0]->to);
        // Not logged as a learner email.
        $this->assertSame(0, $DB->count_records('local_inrebus_email'));

        // An address Moodle refuses gives a failure result, not an exception.
        $bad = $this->getDataGenerator()->create_user(['email' => 'not-an-address']);
        $this->setUser($bad);
        $failed = $check->fix('testsend', false);
        $this->assertDebuggingCalled();
        $this->assertFalse($failed->success);
        $this->assertSame(1, $sink->count());
        $sink->close();
    }

    /**
     * Statuses of the Brevo events check.
     */
    public function test_events_check_statuses(): void {
        global $DB;
        $this->resetAfterTest();
        $check = new \local_inrebus\check\brevo_events();

        $this->assertSame(result::INFO, $check->get_result()->get_status());

        $this->add_event('a@example.com', 'delivered');
        $this->assertSame(result::OK, $check->get_result()->get_status());

        // Events older than a week do not count.
        $this->add_event('old@example.com', 'hard_bounce', 8 * DAYSECS);
        $this->assertSame(result::OK, $check->get_result()->get_status());

        $this->add_event('b@example.com', 'soft_bounce');
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        $user = $this->getDataGenerator()->create_user(['email' => 'jane@example.com', 'firstname' => 'Jane']);
        $this->add_event('jane@example.com', 'hard_bounce', 30, (int) $user->id);
        $res = $check->get_result();
        $this->assertSame(result::ERROR, $res->get_status());
        // The address is masked in the list, the user is named.
        $this->assertStringContainsString('j***@example.com', $res->get_details());
        $this->assertStringNotContainsString('jane@example.com', $res->get_details());
        $this->assertStringContainsString('Jane', $res->get_details());

        foreach (['blocked', 'invalid_email', 'spam'] as $event) {
            $DB->delete_records('local_inrebus_brevo_event');
            $this->add_event('c@example.com', $event);
            $this->assertSame(result::ERROR, $check->get_result()->get_status(), $event);
        }
    }

    /**
     * Sync fix: dry run reads nothing, the real run stores events, no key is a failure.
     */
    public function test_events_check_syncnow(): void {
        global $DB;
        $this->resetAfterTest();
        $check = new \local_inrebus\check\brevo_events();
        $fixes = $check->get_fixes();
        $this->assertSame('safe', $fixes['syncnow']->risk);
        $this->assertTrue($fixes['syncnow']->autosafe);

        $this->assertFalse($check->fix('syncnow', true)->success);
        $this->assertFalse($check->fix('syncnow', false)->success);

        set_config('brevoapikey', self::KEY, 'local_inrebus');
        $this->getDataGenerator()->create_user(['email' => 'learner@example.com']);
        $this->mock_json(['events' => [['email' => 'learner@example.com', 'event' => 'blocked',
            'messageId' => '<s@x>', 'date' => gmdate('c', time() - 120), 'reason' => 'blocked by policy']]]);

        $dry = $check->fix('syncnow', true);
        $this->assertTrue($dry->success);
        $this->assertSame(0, $DB->count_records('local_inrebus_brevo_event'));

        $real = $check->fix('syncnow', false);
        $this->assertTrue($real->success, $real->message);
        $this->assertSame(1, $real->affected);
        $this->assertSame(1, $DB->count_records('local_inrebus_brevo_event'));
        $this->assertSame(result::ERROR, $check->get_result()->get_status());
    }
}
