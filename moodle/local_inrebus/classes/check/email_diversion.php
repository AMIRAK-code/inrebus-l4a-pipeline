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
 * Checks that email diversion matches the kind of site.
 *
 * A production site that diverts all email sends learners' emails to one address; a development
 * copy that does not divert or block email can mail real learners from test data.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class email_diversion extends base {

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
        return ['3', '5', '6'];
    }

    /**
     * Compare divertallemailsto and noemailever with the configured environment.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG;

        $environment = get_config('local_inrebus', 'environment') ?: 'production';
        $divert = trim((string) ($CFG->divertallemailsto ?? ''));
        $blocked = !empty($CFG->noemailever);
        $except = trim((string) ($CFG->divertallemailsexcept ?? ''));

        if ($environment === 'production' && $blocked) {
            // Core then sends no email at all and still reports success.
            return new result(result::CRITICAL,
                get_string('mail_diversion_blockedonproduction', 'local_inrebus'),
                \html_writer::tag('p', get_string('mail_diversion_blockedonproduction_help', 'local_inrebus')));
        }
        if ($environment === 'production' && $divert !== '') {
            return new result(result::ERROR,
                get_string('mail_diversion_onproduction', 'local_inrebus', s($divert)),
                \html_writer::tag('p', get_string('mail_diversion_onproduction_help', 'local_inrebus')));
        }
        if ($environment === 'development' && $divert === '' && !$blocked) {
            return new result(result::CRITICAL,
                get_string('mail_diversion_missing', 'local_inrebus'),
                \html_writer::tag('p', get_string('mail_diversion_missing_help', 'local_inrebus')));
        }
        if ($environment === 'development' && $divert !== '' && !$blocked && $except !== '') {
            // Addresses that match an exception pattern are emailed for real.
            $open = [];
            foreach (mailer::config_lines('knowndomains') as $domain) {
                if (!email_should_be_diverted('x@' . $domain)) {
                    $open[] = $domain;
                }
            }
            if ($open) {
                return new result(result::CRITICAL,
                    get_string('mail_diversion_exceptdomains', 'local_inrebus', s(implode(', ', $open))),
                    \html_writer::tag('p', get_string('mail_diversion_except_help', 'local_inrebus')));
            }
            return new result(result::WARNING,
                get_string('mail_diversion_except', 'local_inrebus', s($except)),
                \html_writer::tag('p', get_string('mail_diversion_except_help', 'local_inrebus')));
        }
        return new result(result::OK, get_string('mail_diversion_ok', 'local_inrebus'));
    }
}
