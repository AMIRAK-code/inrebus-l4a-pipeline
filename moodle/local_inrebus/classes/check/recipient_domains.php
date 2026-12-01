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


namespace local_inrebus\check;

use core\check\result;
use local_inrebus\local\mailer;

/**
 * Looks for learner email addresses that cannot receive the invitations and login emails.
 *
 * Addresses that fail validation are errors; domains one or two letters away from a known
 * client domain (dussman.example for dussmann.example) are likely typos.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recipient_domains extends base {

    /** @var int Most rows listed in the details. */
    private const LISTMAX = 50;

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'mail';
    }

    /**
     * Issues covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['5', '6'];
    }

    /**
     * Evaluate the email addresses of active users. No address is shown, only counts.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $DB;

        $known = mailer::config_lines('knowndomains');

        $invalid = 0;
        $domains = [];
        $rs = $DB->get_recordset_select('user', 'deleted = 0 AND suspended = 0 AND username <> :guest AND auth <> :nologin',
            ['guest' => 'guest', 'nologin' => 'nologin'], 'id', 'id, email');
        foreach ($rs as $user) {
            $email = trim((string) $user->email);
            if (!validate_email($email)) {
                $invalid++;
                continue;
            }
            $domain = \core_text::strtolower(substr($email, strrpos($email, '@') + 1));
            $domains[$domain] = ($domains[$domain] ?? 0) + 1;
        }
        $rs->close();

        // Domains that are not known but look like a typo of a known one.
        $suspicious = [];
        foreach ($domains as $domain => $count) {
            if (!$known || in_array($domain, $known, true)) {
                continue;
            }
            $nearest = null;
            $best = 3;
            foreach ($known as $candidate) {
                $distance = levenshtein(substr($domain, 0, 255), substr($candidate, 0, 255));
                if ($distance < $best) {
                    $best = $distance;
                    $nearest = $candidate;
                }
            }
            if ($nearest !== null) {
                $suspicious[] = [(string) $domain, $nearest, $count];
            }
        }
        usort($suspicious, static fn(array $a, array $b): int => $b[2] <=> $a[2]);

        $details = '';
        if ($suspicious) {
            $table = new \html_table();
            $table->head = [get_string('mail_domain', 'local_inrebus'), get_string('mail_nearestdomain', 'local_inrebus'),
                get_string('mail_learners', 'local_inrebus')];
            $table->data = [];
            foreach (array_slice($suspicious, 0, self::LISTMAX) as [$domain, $nearest, $count]) {
                $table->data[] = [s($domain), s($nearest), $count];
            }
            $details .= \html_writer::table($table);
            if (count($suspicious) > self::LISTMAX) {
                $details .= \html_writer::tag('p',
                    get_string('mail_andmore', 'local_inrebus', count($suspicious) - self::LISTMAX));
            }
        }

        if ($invalid > 0) {
            $details .= \html_writer::tag('p', get_string('mail_domains_invalidhelp', 'local_inrebus'));
            return new result(result::ERROR, get_string('mail_domains_invalid', 'local_inrebus', $invalid), $details);
        }
        if ($suspicious) {
            return new result(result::WARNING,
                get_string('mail_domains_suspicious', 'local_inrebus', count($suspicious)), $details);
        }
        if (!$known) {
            return new result(result::INFO, get_string('mail_domains_noknown', 'local_inrebus'));
        }
        return new result(result::OK, get_string('mail_domains_ok', 'local_inrebus', count($domains)));
    }
}
