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
use local_inrebus\check\support_contact;
use local_inrebus\local\fix_definition;
use local_inrebus\local\handler;

/**
 * Tests for the help-desk contact check and its fix (issue 1).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_inrebus\check\support_contact
 */
final class desk_test extends \advanced_testcase {

    /**
     * Statuses for each combination of settings.
     */
    public function test_statuses(): void {
        global $CFG;
        $this->resetAfterTest();
        $check = new support_contact();
        $this->assertSame('desk', $check->get_area());

        $CFG->supportemail = 'help@example.com';
        $CFG->noreplyaddress = 'noreply@example.com';
        set_config('helpdeskurl', '', 'local_inrebus');
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        set_config('helpdeskurl', 'https://example.com/help', 'local_inrebus');
        set_config('deskhours', 'Monday to Friday, 9:00 to 13:00', 'local_inrebus');
        $CFG->supportpage = 'https://example.com/support';
        $result = $check->get_result();
        $this->assertSame(result::INFO, $result->get_status());
        $this->assertStringContainsString('help@example.com', $result->get_details());
        $this->assertStringContainsString('https://example.com/support', $result->get_details());
        $this->assertStringContainsString('https://example.com/help', $result->get_details());
        $this->assertStringContainsString('9:00 to 13:00', $result->get_details());

        $CFG->supportemail = '';
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        // Same address as no-reply, regardless of case.
        $CFG->supportemail = 'NoReply@Example.com';
        $this->assertSame(result::WARNING, $check->get_result()->get_status());

        // With no no-reply address set, Moodle falls back to noreply@<host>.
        $CFG->noreplyaddress = '';
        $CFG->supportemail = 'noreply@' . get_host_from_url($CFG->wwwroot);
        $this->assertSame(result::WARNING, $check->get_result()->get_status());
    }

    /**
     * The fix copies the support page, honours the dry run and is idempotent.
     */
    public function test_fix_usesupportpage(): void {
        global $CFG;
        $this->resetAfterTest();
        $check = new support_contact();
        $fixes = $check->get_fixes();
        $this->assertArrayHasKey('usesupportpage', $fixes);
        $this->assertSame(fix_definition::RISK_CONFIRM, $fixes['usesupportpage']->risk);

        // No support page: failure, nothing written.
        set_config('helpdeskurl', '', 'local_inrebus');
        $CFG->supportpage = '';
        $result = $check->fix('usesupportpage', false);
        $this->assertFalse($result->success);
        $this->assertSame('', (string) get_config('local_inrebus', 'helpdeskurl'));

        // Dry run: reports the value, writes nothing.
        $CFG->supportpage = 'https://example.com/support';
        $result = $check->fix('usesupportpage', true);
        $this->assertTrue($result->success);
        $this->assertSame(1, $result->affected);
        $this->assertStringContainsString('https://example.com/support', $result->message);
        $this->assertSame('', (string) get_config('local_inrebus', 'helpdeskurl'));

        // Real run through the handler, which also writes the audit log.
        $result = handler::run_fix('support_contact', 'usesupportpage', false, false, 0);
        $this->assertFalse($result->success);
        $this->assertSame(get_string('fixneedsconfirm', 'local_inrebus'), $result->message);
        $this->assertSame('', (string) get_config('local_inrebus', 'helpdeskurl'));
        $result = handler::run_fix('support_contact', 'usesupportpage', false, true, 0);
        $this->assertTrue($result->success);
        $this->assertSame('https://example.com/support', get_config('local_inrebus', 'helpdeskurl'));

        // Idempotent: a second run changes nothing and does not overwrite.
        $CFG->supportpage = 'https://example.com/other';
        $result = $check->fix('usesupportpage', false);
        $this->assertTrue($result->success);
        $this->assertSame(0, $result->affected);
        $this->assertSame('https://example.com/support', get_config('local_inrebus', 'helpdeskurl'));
    }

    /**
     * An unknown fix id is a coding error.
     */
    public function test_unknown_fix(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        (new support_contact())->fix('nope', true);
    }
}
