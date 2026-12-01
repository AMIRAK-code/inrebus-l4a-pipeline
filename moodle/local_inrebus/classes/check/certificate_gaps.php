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
use local_inrebus\local\cert_gaps;

/**
 * Issue 2: learners who completed a course but miss details a certificate needs.
 *
 * Read only. There is no automatic fix: the details come from FOS and the clients, and an
 * administrator loads them with Upload users (see certs.php).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certificate_gaps extends base {

    /** @var int Rows shown in the details. */
    private const TOP = 20;

    /**
     * Area on the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'certs';
    }

    /**
     * Issue covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['2'];
    }

    /**
     * Opens the gap report.
     *
     * @return \action_link|null
     */
    public function get_action_link(): ?\action_link {
        return new \action_link(new \moodle_url('/local/inrebus/certs.php'),
            get_string('certs_openreport', 'local_inrebus'));
    }

    /**
     * Work out the result.
     *
     * @return result
     */
    protected function evaluate(): result {
        $config = cert_gaps::required_fields();

        if ($config['errors']) {
            $items = '';
            foreach ($config['errors'] as $name) {
                $items .= \html_writer::tag('li', get_string('certs_unknownfield', 'local_inrebus', s($name)));
            }
            return new result(result::ERROR, get_string('certs_summary_error', 'local_inrebus', count($config['errors'])),
                \html_writer::tag('ul', $items));
        }
        if (!$config['fields']) {
            return new result(result::INFO, get_string('certs_summary_none', 'local_inrebus'));
        }

        $rows = cert_gaps::find();
        if (!$rows) {
            return new result(result::OK, get_string('certs_summary_ok', 'local_inrebus'));
        }

        $learners = [];
        $courses = [];
        foreach ($rows as $row) {
            $learners[$row->userid] = true;
            $courses[$row->courseid] = true;
        }
        $summary = get_string('certs_summary_gaps', 'local_inrebus',
            (object) ['learners' => count($learners), 'courses' => count($courses)]);

        $table = new \html_table();
        $table->head = [
            get_string('certs_col_fullname', 'local_inrebus'),
            get_string('certs_col_course', 'local_inrebus'),
            get_string('certs_col_missing', 'local_inrebus'),
        ];
        foreach (array_slice($rows, 0, self::TOP) as $row) {
            $table->data[] = [s($row->fullname), s($row->coursename), s(implode(', ', $row->missing))];
        }
        $details = \html_writer::table($table);
        if (count($rows) > self::TOP) {
            $details .= \html_writer::tag('p', get_string('certs_more', 'local_inrebus', count($rows) - self::TOP));
        }
        return new result(result::WARNING, $summary, $details);
    }
}
