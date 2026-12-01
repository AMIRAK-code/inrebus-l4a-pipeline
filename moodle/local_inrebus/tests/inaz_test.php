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
use local_inrebus\check\inaz_completion;
use local_inrebus\check\inaz_sync;
use local_inrebus\check\signin_methods;
use local_inrebus\local\inaz;
use local_inrebus\local\registry;

/**
 * Tests for the checks that read Dussmann's custom Inaz tables.
 *
 * The tables are created here with raw PostgreSQL DDL (unprefixed names, as on Dussmann) and always dropped again.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(inaz::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(inaz_sync::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(inaz_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(signin_methods::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(email_disabled::class)]
final class inaz_test extends \advanced_testcase {

    /** @var string[] Unprefixed tables created by these tests. */
    private const TABLES = ['erp_user_update', 'erp_file_log', 'aux_log_task', 'erp_courses', 'erp_courses_users'];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->drop_tables();
    }

    #[\Override]
    protected function tearDown(): void {
        $this->drop_tables();
        parent::tearDown();
    }

    /**
     * Drop every table these tests may have created and forget the cached lookups.
     */
    private function drop_tables(): void {
        global $DB;
        $names = array_merge(self::TABLES, [inaz::legacy_track_table()]);
        foreach ($names as $name) {
            $DB->change_database_structure('DROP TABLE IF EXISTS ' . $name);
        }
        inaz::reset_cache();
    }

    /**
     * Create one of the custom tables.
     *
     * @param string $name One of TABLES, or 'legacy' for the re-created SCORM track table.
     */
    private function create_table(string $name): void {
        global $DB;
        $ddl = [
            'erp_user_update' => 'CREATE TABLE erp_user_update (idres integer NOT NULL, idlogin bigint NOT NULL,
                username varchar(100) NOT NULL, userid bigint NOT NULL PRIMARY KEY, createdate timestamp NOT NULL,
                updatedate timestamp NULL, result varchar(10) NULL)',
            'erp_file_log' => 'CREATE TABLE erp_file_log (filedate timestamp NOT NULL PRIMARY KEY, filename varchar(150) NULL,
                result varchar(10) NULL, fileinfo varchar(100) NULL)',
            'aux_log_task' => 'CREATE TABLE aux_log_task (id serial PRIMARY KEY, date timestamp NOT NULL DEFAULT now(),
                task varchar(30) NOT NULL, message varchar(200) NULL)',
            'erp_courses' => 'CREATE TABLE erp_courses (id serial PRIMARY KEY, coursecode varchar(100) NOT NULL,
                courseid bigint NOT NULL, with_test smallint NULL, duration varchar(10) NOT NULL, masteryscore smallint NULL)',
            'erp_courses_users' => "CREATE TABLE erp_courses_users (id_course integer NOT NULL, userid integer NOT NULL,
                planid integer NOT NULL, enroldate timestamp NOT NULL, completiondate timestamp NULL,
                passed varchar(2) NULL DEFAULT 'NO', raw_time varchar(20) NULL, unenroldate timestamp NULL,
                notifydate timestamp NULL, active smallint NULL DEFAULT 1, PRIMARY KEY (id_course, userid))",
            'legacy' => 'CREATE TABLE ' . inaz::legacy_track_table() . ' (userid bigint NOT NULL DEFAULT 0,
                scormid bigint NOT NULL DEFAULT 0, scoid bigint NOT NULL DEFAULT 0, attempt bigint NOT NULL DEFAULT 1,
                element varchar(255) NOT NULL DEFAULT \'\', value text NOT NULL, timemodified bigint NOT NULL DEFAULT 0,
                PRIMARY KEY (userid, scormid, scoid, attempt, element))',
        ];
        $DB->change_database_structure($ddl[$name]);
        inaz::reset_cache();
    }

    /**
     * Add an Inaz user row for a Moodle user.
     *
     * @param \stdClass $user
     */
    private function add_inaz_user(\stdClass $user): void {
        global $DB;
        $DB->execute('INSERT INTO erp_user_update (idres, idlogin, username, userid, createdate) VALUES (?, ?, ?, ?, ?)',
            [(int) $user->id, (int) $user->id, 'inazuser' . $user->id, (int) $user->id, date('Y-m-d H:i:s')]);
    }

    /**
     * Add an import file log row.
     *
     * @param int $time Unix time of the file.
     * @param string $result
     * @param string $name
     */
    private function add_file(int $time, string $result, string $name): void {
        global $DB;
        $DB->execute('INSERT INTO erp_file_log (filedate, filename, result, fileinfo) VALUES (?, ?, ?, ?)',
            [date('Y-m-d H:i:s', $time), $name, $result, 'info ' . $name]);
    }

    /**
     * Without the custom tables everything falls back to today's behaviour.
     */
    public function test_absent_tables_fall_back(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $this->assertFalse(inaz::available('erp_user_update'));
        $this->assertFalse(inaz::available(inaz::legacy_track_table()));
        $this->assertNull(inaz::user_ids_sql());
        $this->assertSame([], inaz::last_files(5));
        $this->assertSame([], inaz::recent_task_messages(10));
        $this->assertSame([], inaz::completion_mismatches());
        $this->assertNull(inaz::scorm_track_times());

        set_config('inaztaskclass', '', 'local_inrebus');
        $this->assertSame(result::INFO, (new inaz_sync())->get_result()->get_status());
        $this->assertSame(result::INFO, (new inaz_completion())->get_result()->get_status());

        $generator->create_user(['emailstop' => 1, 'email' => 'real.person@example.com']);
        $result = (new email_disabled())->get_result();
        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringNotContainsString(get_string('inaz_usergroup', 'local_inrebus'), $result->get_details());
        $result = (new signin_methods())->get_result();
        $this->assertStringNotContainsString(get_string('inaz_usergroup', 'local_inrebus'), $result->get_details());
    }

    /**
     * The new check is registered after scorm_lost_completion, in the scorm area for issue 7, and has no fix.
     */
    public function test_check_registration(): void {
        $ids = registry::CHECKS;
        $this->assertSame(array_search('scorm_lost_completion', $ids, true) + 1, array_search('inaz_completion', $ids, true));
        $check = registry::get_check('inaz_completion');
        $this->assertNotNull($check);
        $this->assertSame('scorm', $check->get_area());
        $this->assertSame(['7'], $check->get_issues());
        $this->assertSame([], $check->get_fixes());
    }

    /**
     * Table existence reflects the database and is cached until reset.
     */
    public function test_available_tracks_tables(): void {
        $this->resetAfterTest();
        try {
            $this->assertFalse(inaz::available('erp_file_log'));
            $this->create_table('erp_file_log');
            $this->assertTrue(inaz::available('erp_file_log'));
            $this->assertTrue(inaz::available('ERP_FILE_LOG'));
            $this->assertNull(inaz::user_ids_sql());
            $this->create_table('erp_user_update');
            [$sql, $params] = inaz::user_ids_sql();
            $this->assertSame('SELECT userid FROM erp_user_update', $sql);
            $this->assertSame([], $params);
        } finally {
            $this->drop_tables();
        }
    }

    /**
     * inaz_sync from the file log: ERROR with no or an old file, WARNING for a bad result, OK otherwise.
     */
    public function test_inaz_sync_file_log(): void {
        $this->resetAfterTest();
        try {
            set_config('inaztaskclass', '', 'local_inrebus');
            $this->create_table('erp_file_log');
            $check = new inaz_sync();

            // Empty log.
            $this->assertSame(result::ERROR, $check->get_result()->get_status());

            // Only an old file.
            $this->add_file(time() - 30 * HOURSECS, 'OK', 'old.csv');
            $this->assertSame(result::ERROR, $check->get_result()->get_status());

            // A recent file with a good result.
            $this->add_file(time() - 2 * HOURSECS, 'OK', 'today.csv');
            $result = $check->get_result();
            $this->assertSame(result::OK, $result->get_status());
            $this->assertStringContainsString('today.csv', $result->get_summary());

            // The latest file failed.
            $this->add_file(time() - HOURSECS, 'KO', 'broken.csv');
            $result = $check->get_result();
            $this->assertSame(result::WARNING, $result->get_status());
            $this->assertStringContainsString('KO', $result->get_summary());

            // Extra good results from the setting (case-insensitive, comma or line separated).
            set_config('inazokresults', "OK\nko, PARTIAL", 'local_inrebus');
            $this->assertSame(result::OK, $check->get_result()->get_status());
            set_config('inazokresults', '', 'local_inrebus');
            $this->assertSame(result::WARNING, $check->get_result()->get_status());
        } finally {
            $this->drop_tables();
        }
    }

    /**
     * The details list the last 5 files and the last 10 task log rows; the task class stays an extra signal.
     */
    public function test_inaz_sync_details_and_task_signal(): void {
        global $DB;
        $this->resetAfterTest();
        try {
            $this->create_table('erp_file_log');
            for ($i = 1; $i <= 7; $i++) {
                $this->add_file(time() - $i * HOURSECS, 'OK', "file{$i}.csv");
            }
            $check = new inaz_sync();
            $result = $check->get_result();
            $this->assertSame(result::OK, $result->get_status());
            $this->assertStringContainsString('file5.csv', $result->get_details());
            $this->assertStringNotContainsString('file6.csv', $result->get_details());
            $this->assertStringNotContainsString('aux_log', $result->get_details());

            $this->create_table('aux_log_task');
            for ($i = 1; $i <= 12; $i++) {
                $DB->execute('INSERT INTO aux_log_task (task, message) VALUES (?, ?)', ['import', "message number {$i} <b>"]);
            }
            $details = $check->get_result()->get_details();
            $this->assertStringContainsString('message number 12 &lt;b&gt;', $details);
            $this->assertStringContainsString('message number 3 ', $details);
            $this->assertStringNotContainsString('message number 2 ', $details);

            // A configured task that does not exist turns an OK file log into an ERROR.
            set_config('inaztaskclass', 'local_inrebus\\task\\not_there', 'local_inrebus');
            $result = $check->get_result();
            $this->assertSame(result::ERROR, $result->get_status());
            $this->assertStringContainsString('file1.csv', $result->get_details());
        } finally {
            $this->drop_tables();
        }
    }

    /**
     * signin_methods: Inaz users (members of erp_user_update) are their own group, whatever their auth.
     */
    public function test_signin_methods_inaz_group(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        try {
            $CFG->auth = 'email';
            set_config('externalauths', '', 'local_inrebus');
            $generator = $this->getDataGenerator();
            $member = $generator->create_user();
            $other = $generator->create_user();
            $this->create_table('erp_user_update');
            $this->add_inaz_user($member);

            $where = "auth = 'manual' AND deleted = 0 AND suspended = 0 AND username <> 'guest'
                      AND id NOT IN (SELECT userid FROM erp_user_update)";
            $manual = $DB->count_records_select('user', $where);
            $never = $DB->count_records_select('user', $where . ' AND lastaccess = 0');
            $this->assertGreaterThanOrEqual(1, $manual);

            $result = (new signin_methods())->get_result();
            $this->assertSame(result::INFO, $result->get_status());
            $this->assertStringContainsString(get_string('inaz_usergroup', 'local_inrebus'), $result->get_details());
            $this->assertSame(get_string('mail_signin_info', 'local_inrebus', (object) [
                'external' => 1, 'manual' => $manual, 'waiting' => 0, 'never' => $never,
            ]), $result->get_summary());
            $this->assertNotEmpty($other->id);
        } finally {
            $this->drop_tables();
        }
    }

    /**
     * email_disabled: Inaz users with emailstop are reported as their own group and counted in the total.
     */
    public function test_email_disabled_inaz_group(): void {
        $this->resetAfterTest();
        try {
            $generator = $this->getDataGenerator();
            $member = $generator->create_user(['emailstop' => 1, 'email' => 'member@example.com']);
            $generator->create_user(['emailstop' => 1, 'email' => 'other@example.com']);
            $this->create_table('erp_user_update');
            $this->add_inaz_user($member);

            $result = (new email_disabled())->get_result();
            $this->assertSame(result::WARNING, $result->get_status());
            $this->assertSame(get_string('dussmann_emaildisabled_warning', 'local_inrebus',
                (object) ['real' => 2, 'placeholder' => 0]), $result->get_summary());
            $this->assertStringContainsString(get_string('inaz_usergroup', 'local_inrebus'), $result->get_details());
            $this->assertStringNotContainsString('member@example.com', $result->get_details());
        } finally {
            $this->drop_tables();
        }
    }

    /**
     * inaz_completion: counts per course where Inaz and Moodle disagree, in both directions.
     */
    public function test_inaz_completion_mismatch(): void {
        global $DB;
        $this->resetAfterTest();
        try {
            $generator = $this->getDataGenerator();
            $course = $generator->create_course(['fullname' => 'Pensa all ambiente']);
            $users = [];
            for ($i = 0; $i < 6; $i++) {
                $users[$i] = $generator->create_user();
            }
            $this->create_table('erp_courses');
            $this->create_table('erp_courses_users');
            $DB->execute("INSERT INTO erp_courses (coursecode, courseid, duration) VALUES (?, ?, ?)",
                ['COD-ENV', $course->id, '1h']);
            $erpid = (int) $DB->get_field_sql('SELECT id FROM erp_courses WHERE coursecode = ?', ['COD-ENV']);

            $add = function (\stdClass $user, string $passed, ?string $completion, int $active) use ($DB, $erpid): void {
                $DB->execute('INSERT INTO erp_courses_users (id_course, userid, planid, enroldate, completiondate, passed, active)
                              VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$erpid, $user->id, 1, date('Y-m-d H:i:s'), $completion, $passed, $active]);
            };
            $complete = function (\stdClass $user) use ($DB, $course): void {
                $DB->insert_record('course_completions', (object) ['userid' => $user->id, 'course' => $course->id,
                    'timeenrolled' => 0, 'timestarted' => 0, 'timecompleted' => time()]);
            };
            $now = date('Y-m-d H:i:s');
            $add($users[0], 'SI', null, 1);         // Passed in Inaz only.
            $add($users[1], 'NO', $now, 1);         // Completion date in Inaz only.
            $add($users[2], 'NO', null, 1);         // Complete in Moodle only.
            $complete($users[2]);
            $add($users[3], 'SI', $now, 1);         // Both agree.
            $complete($users[3]);
            $add($users[4], 'NO', null, 1);         // Neither.
            $add($users[5], 'SI', null, 0);         // Inactive in Inaz: ignored.

            $check = new inaz_completion();
            $result = $check->get_result();
            $this->assertSame(result::WARNING, $result->get_status());
            $this->assertSame(get_string('inaz_completion_mismatch', 'local_inrebus',
                (object) ['courses' => 1, 'inazonly' => 2, 'moodleonly' => 1]), $result->get_summary());
            $this->assertStringContainsString('COD-ENV', $result->get_details());
            $this->assertStringContainsString('Pensa all ambiente', $result->get_details());

            // Fix the data and the check is OK.
            $complete($users[0]);
            $complete($users[1]);
            $DB->execute("UPDATE erp_courses_users SET passed = 'SI' WHERE userid = ?", [$users[2]->id]);
            $result = $check->get_result();
            $this->assertSame(result::OK, $result->get_status());
        } finally {
            $this->drop_tables();
        }
    }

    /**
     * inaz_completion: the legacy SCORM track table more than two days behind Moodle's current data is a warning.
     */
    public function test_inaz_completion_legacy_staleness(): void {
        global $DB;
        $this->resetAfterTest();
        try {
            $this->create_table('legacy');
            $check = new inaz_completion();
            $legacy = inaz::legacy_track_table();

            // No current SCORM data at all: nothing to be behind.
            $this->assertSame(result::OK, $check->get_result()->get_status());

            $DB->insert_record('scorm_scoes_value', (object) ['scoid' => 1, 'attemptid' => 1, 'elementid' => 1,
                'value' => 'completed', 'timemodified' => time()]);

            // Empty legacy table is behind.
            $this->assertSame(result::WARNING, $check->get_result()->get_status());

            $DB->execute("INSERT INTO $legacy (userid, scormid, scoid, attempt, element, value, timemodified)
                          VALUES (1, 1, 1, 1, 'cmi.core.lesson_status', 'completed', ?)", [time() - 3 * DAYSECS]);
            $result = $check->get_result();
            $this->assertSame(result::WARNING, $result->get_status());
            $this->assertStringContainsString('Inaz reporting reads a table Moodle 4.3+ no longer writes',
                $result->get_summary());

            $DB->execute("UPDATE $legacy SET timemodified = ?", [time() - DAYSECS]);
            $this->assertSame(result::OK, $check->get_result()->get_status());
        } finally {
            $this->drop_tables();
        }
    }
}
