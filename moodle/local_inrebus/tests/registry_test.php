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

use local_inrebus\local\registry;

/**
 * Tests for the site profile filtering in the check registry.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_inrebus\local\registry
 */
final class registry_test extends \advanced_testcase {

    /**
     * Ids of the checks the registry returns now.
     *
     * @return string[]
     */
    private function ids(): array {
        return array_map(fn($check) => $check->get_id(), registry::get_checks());
    }

    /**
     * No profile set means both sites: everything is returned.
     */
    public function test_default_profile_returns_everything(): void {
        $this->resetAfterTest();
        $this->assertSame('all', registry::profile());
        $this->assertSame(registry::CHECKS, $this->ids());
        foreach (registry::CHECKS as $id) {
            $this->assertTrue(registry::applies($id), $id);
        }
        set_config('siteprofile', 'all', 'local_inrebus');
        $this->assertSame(registry::CHECKS, $this->ids());
    }

    /**
     * An unknown stored value behaves like "all".
     */
    public function test_unknown_profile_is_all(): void {
        $this->resetAfterTest();
        set_config('siteprofile', 'nonsense', 'local_inrebus');
        $this->assertSame('all', registry::profile());
        $this->assertSame(registry::CHECKS, $this->ids());
    }

    /**
     * L4ALL hides the Dussmann-only checks and keeps the shared ones.
     */
    public function test_l4a_profile(): void {
        $this->resetAfterTest();
        set_config('siteprofile', 'l4a', 'local_inrebus');
        $this->assertSame('l4a', registry::profile());
        $ids = $this->ids();
        foreach (['certificate_gaps', 'support_contact', 'welcome_config', 'cron_running', 'rollout_status'] as $id) {
            $this->assertContains($id, $ids);
            $this->assertTrue(registry::applies($id), $id);
        }
        foreach (['email_disabled', 'placeholder_emails', 'inaz_sync', 'inaz_completion', 'scorm_settings',
                'scorm_lost_completion'] as $id) {
            $this->assertNotContains($id, $ids);
            $this->assertFalse(registry::applies($id), $id);
            $this->assertNull(registry::get_check($id));
            $this->assertNotNull(registry::get_check_any($id));
        }
    }

    /**
     * Dussmann hides the L4ALL-only checks and keeps the shared ones.
     */
    public function test_dussmann_profile(): void {
        $this->resetAfterTest();
        set_config('siteprofile', 'dussmann', 'local_inrebus');
        $ids = $this->ids();
        foreach (['certificate_gaps', 'support_contact', 'welcome_config'] as $id) {
            $this->assertNotContains($id, $ids);
            $this->assertFalse(registry::applies($id), $id);
            $this->assertNull(registry::get_check($id));
            $this->assertNotNull(registry::get_check_any($id));
        }
        foreach (['email_disabled', 'placeholder_emails', 'inaz_sync', 'inaz_completion', 'scorm_settings',
                'scorm_lost_completion', 'cron_running', 'email_failures'] as $id) {
            $this->assertContains($id, $ids);
            $this->assertNotNull(registry::get_check($id));
        }
    }

    /**
     * Every PROFILES key is a registered check and uses a valid profile.
     */
    public function test_profiles_map_is_consistent(): void {
        foreach (registry::PROFILES as $id => $profiles) {
            $this->assertContains($id, registry::CHECKS);
            foreach ($profiles as $profile) {
                $this->assertContains($profile, ['l4a', 'dussmann']);
            }
        }
        $this->assertFalse(registry::applies('not_a_check') && registry::get_check_any('not_a_check') !== null);
    }
}
