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

namespace local_inrebus\local;

use local_inrebus\check\base;

/**
 * The list of health checks, in dashboard order.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {

    /** @var string[] Check ids; each is a class \local_inrebus\check\<id>. */
    public const CHECKS = [
        // System.
        'cron_running',
        'task_failures',
        'webservice_ready',
        // Mail: issues 3 and 5.
        'smtp_config',
        'email_diversion',
        'password_emails_pending',
        'email_failures',
        'bounce_threshold',
        'recipient_domains',
        'signin_methods',
        // Mail transport and Dussmann email state: issues 3, 5, 6.
        'smtp_reachable',
        'email_disabled',
        'placeholder_emails',
        'inaz_sync',
        // Brevo as the SMTP sender.
        'brevo_smtp',
        'brevo_events',
        // Welcome and rollout: issues 4 and 6.
        'welcome_config',
        'rollout_status',
        // Certificates and help desk: issues 2 and 1.
        'certificate_gaps',
        'support_contact',
        // SCORM: issue 7.
        'scorm_settings',
        'scorm_lost_completion',
        'inaz_completion',
    ];

    /** @var string[] Valid site profiles: both sites, L4ALL, Dussmann. */
    public const SITE_PROFILES = ['all', 'l4a', 'dussmann'];

    /** @var array<string, string[]> Checks that belong to one site only. A check not listed is for both. */
    public const PROFILES = [
        'certificate_gaps' => ['l4a'],
        'support_contact' => ['l4a'],
        'welcome_config' => ['l4a'],
        'email_disabled' => ['dussmann'],
        'placeholder_emails' => ['dussmann'],
        'inaz_sync' => ['dussmann'],
        'inaz_completion' => ['dussmann'],
        'scorm_settings' => ['dussmann'],
        'scorm_lost_completion' => ['dussmann'],
    ];

    /**
     * The site profile: 'all' (not set), 'l4a' or 'dussmann'.
     *
     * @return string
     */
    public static function profile(): string {
        $profile = (string) get_config('local_inrebus', 'siteprofile');
        return in_array($profile, self::SITE_PROFILES, true) ? $profile : 'all';
    }

    /**
     * Whether a check applies to the current site profile.
     *
     * @param string $id Check id.
     * @return bool
     */
    public static function applies(string $id): bool {
        $profile = self::profile();
        return $profile === 'all' || !isset(self::PROFILES[$id]) || in_array($profile, self::PROFILES[$id], true);
    }

    /**
     * Every available check for the current site profile. A check class that is missing or fails to construct is skipped.
     *
     * @return base[]
     */
    public static function get_checks(): array {
        $checks = [];
        foreach (self::CHECKS as $id) {
            if (!self::applies($id)) {
                continue;
            }
            $check = self::get_check($id);
            if ($check) {
                $checks[] = $check;
            }
        }
        return $checks;
    }

    /**
     * One check by id, only when it applies to the current site profile.
     *
     * @param string $id
     * @return base|null
     */
    public static function get_check(string $id): ?base {
        return self::applies($id) ? self::get_check_any($id) : null;
    }

    /**
     * One check by id, whatever the site profile.
     *
     * @param string $id
     * @return base|null
     */
    public static function get_check_any(string $id): ?base {
        if (!in_array($id, self::CHECKS, true)) {
            return null;
        }
        $class = '\\local_inrebus\\check\\' . $id;
        if (!class_exists($class)) {
            debugging('local_inrebus: check class ' . $class . ' is missing', DEBUG_DEVELOPER);
            return null;
        }
        try {
            $check = new $class();
        } catch (\Throwable $e) {
            debugging('local_inrebus: check ' . $id . ' failed to construct: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
        return $check instanceof base ? $check : null;
    }
}
