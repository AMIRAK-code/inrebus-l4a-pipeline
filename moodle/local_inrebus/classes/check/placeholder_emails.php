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
 * Counts users whose email address is a placeholder (issues 5 and 6).
 *
 * Placeholder addresses are matched by the placeholderpatterns setting (case-insensitive substring).
 * They can never receive email: HR or Inaz must supply real addresses. Only counts are shown, never addresses.
 *
 * The static helpers are shared with the email_disabled check and the reenable rollout mode.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class placeholder_emails extends base {

    /** @var int Most domains listed. */
    private const MAXDOMAINS = 10;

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
     * The configured placeholder patterns, lower-cased.
     *
     * @return string[]
     */
    public static function patterns(): array {
        return mailer::config_lines('placeholderpatterns');
    }

    /**
     * Whether an address matches any placeholder pattern (case-insensitive substring).
     *
     * @param string $email
     * @param string[]|null $patterns Null to read the setting.
     * @return bool
     */
    public static function matches(string $email, ?array $patterns = null): bool {
        $patterns = $patterns ?? self::patterns();
        $email = \core_text::strtolower($email);
        foreach ($patterns as $pattern) {
            if ($pattern !== '' && str_contains($email, $pattern)) {
                return true;
            }
        }
        return false;
    }

    /**
     * SQL condition that is true for placeholder addresses.
     *
     * Uses $DB->sql_like() with case-insensitive matching and escaped patterns, so it works on every database.
     *
     * @param string $field Email column, such as u.email.
     * @param string $prefix Prefix for the named parameters.
     * @param string[]|null $patterns Null to read the setting.
     * @return array [sql, params]; with no patterns the condition is '1 = 0'.
     */
    public static function sql_condition(string $field, string $prefix = 'ph', ?array $patterns = null): array {
        global $DB;

        $patterns = $patterns ?? self::patterns();
        $parts = [];
        $params = [];
        foreach (array_values($patterns) as $i => $pattern) {
            $name = $prefix . $i;
            $parts[] = $DB->sql_like($field, ':' . $name, false);
            $params[$name] = '%' . $DB->sql_like_escape($pattern) . '%';
        }
        if (!$parts) {
            return ['1 = 0', []];
        }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    /**
     * Evaluate: counts and the most common domains.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $DB;

        $patterns = self::patterns();
        if (!$patterns) {
            return new result(result::INFO, get_string('dussmann_placeholder_nopatterns', 'local_inrebus'));
        }

        [$cond, $params] = self::sql_condition('u.email', 'ph', $patterns);
        $params['guest'] = 'guest';
        $rs = $DB->get_recordset_sql("SELECT u.id, u.email, u.suspended
                                        FROM {user} u
                                       WHERE u.deleted = 0 AND u.username <> :guest AND $cond", $params);
        $active = 0;
        $suspended = 0;
        $domains = [];
        foreach ($rs as $user) {
            if ($user->suspended) {
                $suspended++;
            } else {
                $active++;
            }
            $email = trim((string) $user->email);
            $at = strrpos($email, '@');
            $domain = $at === false ? '-' : \core_text::strtolower(substr($email, $at + 1));
            $domains[$domain] = ($domains[$domain] ?? 0) + 1;
        }
        $rs->close();

        arsort($domains);
        $table = new \html_table();
        $table->head = [get_string('dussmann_placeholder_domain', 'local_inrebus'),
            get_string('dussmann_placeholder_users', 'local_inrebus')];
        $table->data = [];
        foreach (array_slice($domains, 0, self::MAXDOMAINS, true) as $domain => $count) {
            $table->data[] = [s((string) $domain), $count];
        }
        $details = \html_writer::tag('p', get_string('dussmann_placeholder_explain', 'local_inrebus'));
        if ($table->data) {
            $details .= \html_writer::table($table);
        }

        $a = (object) ['active' => $active, 'suspended' => $suspended];
        if ($active > 0) {
            return new result(result::WARNING, get_string('dussmann_placeholder_warning', 'local_inrebus', $a), $details);
        }
        return new result(result::OK, get_string('dussmann_placeholder_ok', 'local_inrebus', $a), $details);
    }
}
