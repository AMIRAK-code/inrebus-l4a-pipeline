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
use local_inrebus\check\cron_running;
use local_inrebus\check\task_failures;
use local_inrebus\check\webservice_ready;
use local_inrebus\local\fix_definition;
use local_inrebus\local\handler;
use local_inrebus\local\logger;
use local_inrebus\local\registry;
use local_inrebus\task\run_checks;

/**
 * Tests for the handler, the system checks and the run_checks task.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_inrebus\local\handler
 * @covers     \local_inrebus\local\registry
 * @covers     \local_inrebus\check\cron_running
 * @covers     \local_inrebus\check\task_failures
 * @covers     \local_inrebus\check\webservice_ready
 * @covers     \local_inrebus\task\run_checks
 */
final class handler_test extends \advanced_testcase {

    /**
     * Insert a failing scheduled task row.
     *
     * @param string $classname Class name with a leading backslash, as core stores it.
     * @param int $faildelay
     * @return int Row id.
     */
    private function add_failing_task(string $classname, int $faildelay = 60): int {
        global $DB;
        // Core installs this plugin's own tasks, and classname is unique: update an existing row.
        $classname = '\\' . ltrim($classname, '\\');
        if ($id = $DB->get_field('task_scheduled', 'id', ['classname' => $classname])) {
            $DB->update_record('task_scheduled', (object) [
                'id' => $id, 'faildelay' => $faildelay, 'nextruntime' => time() + $faildelay,
            ]);
            return (int) $id;
        }
        return $DB->insert_record('task_scheduled', (object) [
            'component' => 'local_inrebus',
            'classname' => $classname,
            'lastruntime' => time() - HOURSECS,
            'nextruntime' => time() + $faildelay,
            'minute' => '*',
            'hour' => '*',
            'day' => '*',
            'month' => '*',
            'dayofweek' => '*',
            'faildelay' => $faildelay,
            'customised' => 0,
            'disabled' => 0,
        ]);
    }

    /**
     * Set the fail delay of a core scheduled task, whichever way its class name is stored.
     *
     * @param string $classname Class name without a leading backslash.
     * @param int $faildelay
     * @return void
     */
    private function set_core_faildelay(string $classname, int $faildelay): void {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal([$classname, '\\' . $classname]);
        $DB->set_field_select('task_scheduled', 'faildelay', $faildelay, "classname $insql", $params);
        $this->assertTrue($DB->record_exists_select('task_scheduled', "classname $insql", $params), $classname);
    }

    /**
     * Run the task without printing its trace.
     *
     * @return void
     */
    private function run_task(): void {
        ob_start();
        try {
            (new run_checks())->execute();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Every registered check constructs and returns a result.
     */
    public function test_every_registered_check_returns_a_result(): void {
        $this->resetAfterTest();
        $areas = ['system', 'mail', 'welcome', 'rollout', 'certs', 'scorm', 'desk'];
        foreach (registry::CHECKS as $id) {
            $check = registry::get_check($id);
            $this->assertNotNull($check, "Check $id is missing or fails to construct");
            $this->assertSame($id, $check->get_id());
            $this->assertContains($check->get_area(), $areas, $id);
            $this->assertNotSame('', $check->get_name(), $id);
            $this->assertInstanceOf(result::class, $check->get_result(), $id);
            foreach ($check->get_fixes() as $fixid => $fix) {
                $this->assertInstanceOf(fix_definition::class, $fix);
                $this->assertSame($fixid, $fix->id);
            }
        }
        $this->assertCount(count(registry::CHECKS), registry::get_checks());
    }

    /**
     * Unknown checks and fixes are refused.
     */
    public function test_run_fix_refuses_unknown_ids(): void {
        $this->resetAfterTest();
        $result = handler::run_fix('no_such_check', 'whatever', true);
        $this->assertFalse($result->success);
        $result = handler::run_fix('task_failures', 'no_such_fix', true);
        $this->assertFalse($result->success);
        // A real run of an unknown fix is refused too.
        $result = handler::run_fix('task_failures', 'no_such_fix', false, true);
        $this->assertFalse($result->success);
    }

    /**
     * A real run of a RISK_CONFIRM fix needs confirmation; nothing changes without it.
     */
    public function test_run_fix_refuses_unconfirmed_real_run(): void {
        global $DB;
        $this->resetAfterTest();
        $id = $this->add_failing_task('\local_inrebus\task\run_checks', 600);

        $result = handler::run_fix('task_failures', 'clearfaildelay', false, false, 0);
        $this->assertFalse($result->success);
        $this->assertEquals(600, $DB->get_field('task_scheduled', 'faildelay', ['id' => $id]));
    }

    /**
     * Dry runs and real runs are logged, and the dry run changes nothing.
     */
    public function test_run_fix_logs_every_run(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $id = $this->add_failing_task('\local_inrebus\task\run_checks', 600);

        $before = $DB->count_records('local_inrebus_fixlog');
        $dry = handler::run_fix('task_failures', 'clearfaildelay', true, false, (int) $user->id);
        $this->assertTrue($dry->success);
        $this->assertSame(1, $dry->affected);
        $this->assertEquals(600, $DB->get_field('task_scheduled', 'faildelay', ['id' => $id]));
        $this->assertSame($before + 1, $DB->count_records('local_inrebus_fixlog'));
        $log = $DB->get_record('local_inrebus_fixlog', ['checkid' => 'task_failures', 'dryrun' => 1]);
        $this->assertEquals($user->id, $log->userid);
        $this->assertEquals(1, $log->success);

        $real = handler::run_fix('task_failures', 'clearfaildelay', false, true, (int) $user->id);
        $this->assertTrue($real->success);
        $this->assertSame(1, $real->affected);
        $this->assertEquals(0, $DB->get_field('task_scheduled', 'faildelay', ['id' => $id]));
        $this->assertSame($before + 2, $DB->count_records('local_inrebus_fixlog'));
        $this->assertTrue($DB->record_exists('local_inrebus_fixlog', ['checkid' => 'task_failures', 'dryrun' => 0]));

        // Idempotent: a second real run finds nothing to do.
        $again = handler::run_fix('task_failures', 'clearfaildelay', false, true, (int) $user->id);
        $this->assertTrue($again->success);
        $this->assertSame(0, $again->affected);
    }

    /**
     * An exception inside a fix becomes a failed, logged result.
     */
    public function test_run_fix_turns_exceptions_into_failures(): void {
        global $DB;
        $this->resetAfterTest();
        require_once(__DIR__ . '/fixtures/throwing_task.php');
        $this->add_failing_task('\local_inrebus\task\fixture_throwing', 600);

        // The dry run does not build the task, so it works.
        $this->assertTrue(handler::run_fix('task_failures', 'clearfaildelay', true)->success);

        $before = $DB->count_records('local_inrebus_fixlog', ['dryrun' => 0, 'success' => 0]);
        $result = handler::run_fix('task_failures', 'clearfaildelay', false, true, 0);
        $this->assertDebuggingCalled();
        $this->assertFalse($result->success);
        $this->assertStringContainsString('fixture cannot be constructed', $result->message);
        $this->assertSame($before + 1, $DB->count_records('local_inrebus_fixlog', ['dryrun' => 0, 'success' => 0]));
    }

    /**
     * Nothing runs automatically while autofix is off.
     */
    public function test_auto_handle_does_nothing_with_autofix_off(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('autofix', 0, 'local_inrebus');
        $this->add_failing_task('\local_inrebus\task\run_checks', 600);
        $results = ['task_failures' => new result(result::ERROR, 'failing')];

        $before = $DB->count_records('local_inrebus_fixlog');
        $this->assertSame([], handler::auto_handle($results));
        $this->assertSame($before, $DB->count_records('local_inrebus_fixlog'));
    }

    /**
     * With autofix on, only fixes flagged autosafe run, and only for checks at warning or worse.
     */
    public function test_auto_handle_runs_only_autosafe_fixes(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('autofix', 1, 'local_inrebus');
        $id = $this->add_failing_task('\local_inrebus\task\run_checks', 600);

        $results = [];
        foreach (registry::get_checks() as $check) {
            $results[$check->get_id()] = new result(result::ERROR, 'forced');
        }
        $done = handler::auto_handle($results);

        // The task_failures fix needs confirmation, so it is never run unattended.
        $this->assertArrayNotHasKey('task_failures/clearfaildelay', $done);
        $this->assertEquals(600, $DB->get_field('task_scheduled', 'faildelay', ['id' => $id]));
        foreach (array_keys($done) as $key) {
            [$checkid, $fixid] = explode('/', $key);
            $fixes = registry::get_check($checkid)->get_fixes();
            $this->assertTrue($fixes[$fixid]->autosafe, "$key is not autosafe");
        }

        // A check that is fine is left alone even if it has an autosafe fix.
        $ok = [];
        foreach (registry::get_checks() as $check) {
            $ok[$check->get_id()] = new result(result::OK, 'fine');
        }
        $this->assertSame([], handler::auto_handle($ok));
    }

    /**
     * Severity ordering used for alerts.
     */
    public function test_severity_order(): void {
        $this->assertGreaterThan(handler::severity(result::WARNING), handler::severity(result::ERROR));
        $this->assertGreaterThan(handler::severity(result::ERROR), handler::severity(result::CRITICAL));
        $this->assertGreaterThan(handler::severity(result::OK), handler::severity(result::INFO));
    }

    /**
     * Cron check statuses.
     */
    public function test_cron_running_statuses(): void {
        $this->resetAfterTest();
        $check = new cron_running();

        set_config('lastcronstart', 0, 'tool_task');
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        set_config('lastcronstart', time() - 90 * MINSECS, 'tool_task');
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        set_config('lastcronstart', time() - 10 * MINSECS, 'tool_task');
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        set_config('lastcronstart', time() - 5, 'tool_task');
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->assertSame([], $check->get_fixes());
    }

    /**
     * Task failure check statuses and its listing.
     */
    public function test_task_failures_statuses(): void {
        global $DB;
        $this->resetAfterTest();
        $check = new task_failures();
        $this->assertSame(result::OK, $check->get_result()->get_status());

        // A failing task that is not watched is ignored.
        $this->set_core_faildelay('core\task\cache_cleanup_task', 120);
        $this->assertSame(result::OK, $check->get_result()->get_status());
        $this->set_core_faildelay('core\task\cache_cleanup_task', 0);

        $id = $this->add_failing_task('\local_inrebus\task\run_checks', 120);
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('local_inrebus\task\run_checks', $result->get_details());

        $DB->set_field('task_scheduled', 'faildelay', 2 * HOURSECS, ['id' => $id]);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        $DB->set_field('task_scheduled', 'faildelay', 0, ['id' => $id]);
        $this->set_core_faildelay('core\task\send_new_user_passwords_task', 60);
        $this->assertSame(result::ERROR, $check->get_result()->get_status());

        $fixes = $check->get_fixes();
        $this->assertSame(fix_definition::RISK_CONFIRM, $fixes['clearfaildelay']->risk);
        $this->assertFalse($fixes['clearfaildelay']->autosafe);
    }

    /**
     * Failing ad hoc tasks of this plugin are listed.
     */
    public function test_task_failures_lists_own_adhoc_tasks(): void {
        global $DB;
        $this->resetAfterTest();
        $DB->insert_record('task_adhoc', (object) [
            'component' => 'local_inrebus',
            'classname' => '\local_inrebus\task\something',
            'nextruntime' => time() + 600,
            'faildelay' => 600,
            'timecreated' => time(),
        ]);
        $DB->insert_record('task_adhoc', (object) [
            'component' => 'core',
            'classname' => '\core\task\other',
            'nextruntime' => time() + 600,
            'faildelay' => 600,
            'timecreated' => time(),
        ]);
        $found = task_failures::find_failing();
        $this->assertCount(1, $found['adhoc']);
        $this->assertSame(result::WARNING, (new task_failures())->get_result()->get_status());
    }

    /**
     * Web service readiness: not set up, partly set up, complete.
     */
    public function test_webservice_ready_statuses(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $check = new webservice_ready();
        $DB->set_field('external_services', 'enabled', 0);

        $CFG->enablewebservices = 0;
        $CFG->webserviceprotocols = '';
        $this->assertSame(result::INFO, $check->get_result()->get_status());

        $CFG->enablewebservices = 1;
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        $CFG->webserviceprotocols = 'rest';
        $serviceid = $DB->insert_record('external_services', (object) [
            'name' => 'HR import',
            'enabled' => 1,
            'restrictedusers' => 1,
            'timecreated' => time(),
        ]);
        $functions = webservice_ready::REQUIRED_FUNCTIONS;
        foreach (array_slice($functions, 0, 5) as $function) {
            $DB->insert_record('external_services_functions', (object) [
                'externalserviceid' => $serviceid,
                'functionname' => $function,
            ]);
        }
        $result = $check->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString($functions[5], $result->get_details());

        $DB->insert_record('external_services_functions', (object) [
            'externalserviceid' => $serviceid,
            'functionname' => $functions[5],
        ]);
        // Complete service but no token yet: still partly set up.
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        $admin = get_admin();
        $DB->insert_record('external_tokens', (object) [
            'token' => 'unit-test-token-value',
            'tokentype' => 0,
            'userid' => $admin->id,
            'externalserviceid' => $serviceid,
            'contextid' => \context_system::instance()->id,
            'creatorid' => $admin->id,
            'timecreated' => time(),
        ]);
        $result = $check->get_result();
        $this->assertSame(result::OK, $result->get_status());
        $this->assertStringNotContainsString('unit-test-token-value', $result->get_details());
        $this->assertStringNotContainsString('unit-test-token-value', $result->get_summary());
    }

    /**
     * Only a rise to error or critical counts.
     */
    public function test_find_rises(): void {
        $results = [
            'a' => new result(result::ERROR, 'x'),
            'b' => new result(result::ERROR, 'x'),
            'c' => new result(result::CRITICAL, 'x'),
            'd' => new result(result::WARNING, 'x'),
            'e' => new result(result::OK, 'x'),
            'f' => new result(result::CRITICAL, 'x'),
        ];
        $previous = [
            'a' => result::OK,
            'b' => result::ERROR,
            'c' => result::ERROR,
            'd' => result::OK,
            'e' => result::ERROR,
            'f' => null,
        ];
        $this->assertSame(['a', 'c', 'f'], run_checks::find_rises($previous, $results));
    }

    /**
     * The task alerts once when a check rises to error, not again while it stays there.
     */
    public function test_run_checks_alerts_only_on_a_rise(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('notify', 1, 'local_inrebus');
        $manager = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($roleid, $manager->id, \context_system::instance()->id);

        // Cron looks healthy: every earlier status is recorded as OK for the cron check.
        set_config('lastcronstart', time(), 'tool_task');
        logger::check('cron_running', new result(result::OK, 'fine'));
        $sink = $this->redirectMessages();
        $this->run_task();
        $sink->clear();

        // Cron stops: the status rises from OK to ERROR, so there is an alert for the manager.
        set_config('lastcronstart', time() - 3 * HOURSECS, 'tool_task');
        $this->run_task();
        $messages = $sink->get_messages();
        $this->assertNotEmpty($messages);
        $recipients = array_map(fn($m) => (int) $m->useridto, $messages);
        $this->assertContains((int) $manager->id, $recipients);
        $this->assertCount(1, array_keys($recipients, (int) $manager->id), 'one message per recipient');
        $this->assertSame('checkalert', reset($messages)->eventtype);
        $this->assertStringContainsString('/local/inrebus/index.php', reset($messages)->fullmessage);
        $sink->clear();

        // Still ERROR: no new alert.
        $this->run_task();
        $this->assertCount(0, $sink->get_messages());

        // Recovery is not alerted either.
        set_config('lastcronstart', time(), 'tool_task');
        $this->run_task();
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * With notifications off the task sends nothing.
     */
    public function test_run_checks_respects_notify_setting(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('notify', 0, 'local_inrebus');
        set_config('lastcronstart', time() - 3 * HOURSECS, 'tool_task');
        logger::check('cron_running', new result(result::OK, 'fine'));
        $sink = $this->redirectMessages();
        $this->run_task();
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * The task records every check and prunes old history.
     */
    public function test_run_checks_logs_and_prunes(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('notify', 0, 'local_inrebus');
        $oldid = $DB->insert_record('local_inrebus_checklog', (object) [
            'checkid' => 'cron_running', 'status' => result::OK, 'summary' => 'old',
            'timecreated' => time() - logger::CHECKLOG_KEEP - DAYSECS,
        ]);
        $this->run_task();
        foreach (registry::get_checks() as $check) {
            $this->assertNotNull(logger::previous_status($check->get_id()), $check->get_id());
        }
        $this->assertFalse($DB->record_exists('local_inrebus_checklog', ['id' => $oldid]));
    }
}
