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

/**
 * Learners who completed a course but miss details a certificate needs (issue 2).
 *
 * Lists the gaps and downloads them as a spreadsheet for FOS and the clients to fill in.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$courseid = optional_param('course', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHANUM);

admin_externalpage_setup('local_inrebus_certgaps', '', ['course' => $courseid]);
require_capability('local/inrebus:view', context_system::instance());

// Site profile: the certificate report is only for L4ALL (or when the site is not set).
if (!\local_inrebus\local\registry::applies('certificate_gaps')) {
    $PAGE->set_url(new moodle_url('/local/inrebus/certs.php'));
    $PAGE->set_context(context_system::instance());
    $PAGE->set_title(get_string('certgaps', 'local_inrebus'));
    $PAGE->set_heading(get_string('certgaps', 'local_inrebus'));
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('certgaps', 'local_inrebus'));
    echo $OUTPUT->notification(get_string('notusedonthissite', 'local_inrebus'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$perpage = 50;
$config = \local_inrebus\local\cert_gaps::required_fields();
$fields = $config['fields'];

// Download: only a data format that is installed and enabled (same test as user/action_redir.php).
if ($download !== '' && $fields) {
    $formats = core_plugin_manager::instance()->get_plugins_of_type('dataformat');
    if (isset($formats[$download]) && $formats[$download]->is_enabled()) {
        $columns = [
            'userid' => get_string('certs_col_userid', 'local_inrebus'),
            // Literal heading: Upload users matches the key column by this exact name, never translated.
            'username' => 'username',
            'fullname' => get_string('certs_col_fullname', 'local_inrebus'),
            'course' => get_string('certs_col_course', 'local_inrebus'),
            'completed' => get_string('certs_col_completed', 'local_inrebus'),
            'missing' => get_string('certs_col_missing', 'local_inrebus'),
        ];
        // Informational email column, left out when email is itself a column to fill (duplicate heading).
        if (!in_array('email', array_column($fields, 'name'), true)) {
            $columns['email'] = get_string('certs_col_email', 'local_inrebus');
        }
        // One empty column per required field, headed with the name Upload users expects.
        foreach ($fields as $field) {
            $columns['fill_' . $field['name']] = $field['name'];
        }
        $rows = [];
        foreach (\local_inrebus\local\cert_gaps::find($courseid ?: null) as $gap) {
            $record = new stdClass();
            $record->userid = $gap->userid;
            $record->username = $gap->username;
            $record->fullname = $gap->fullname;
            $record->email = $gap->email;
            $record->course = $gap->coursename;
            $record->completed = gmdate('Y-m-d', $gap->timecompleted);
            $record->missing = implode(', ', $gap->missing);
            foreach ($fields as $field) {
                $record->{'fill_' . $field['name']} = '';
            }
            $rows[] = $record;
        }
        \core\dataformat::download_data('certificate_gaps', $download, $columns, new ArrayIterator($rows),
            function (stdClass $record, bool $supportshtml): stdClass {
                if ($supportshtml) {
                    foreach (['username', 'fullname', 'email', 'course', 'missing'] as $property) {
                        $record->$property = s($record->$property);
                    }
                }
                return $record;
            });
        die;
    }
}

$baseurl = new moodle_url('/local/inrebus/certs.php', ['course' => $courseid]);
$PAGE->set_url($baseurl);
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('certgaps', 'local_inrebus'));
$PAGE->set_heading(get_string('certgaps', 'local_inrebus'));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('certgaps', 'local_inrebus'));

// Configuration errors first.
if ($config['errors']) {
    $items = '';
    foreach ($config['errors'] as $name) {
        $items .= html_writer::tag('li', get_string('certs_unknownfield', 'local_inrebus', s($name)));
    }
    echo $OUTPUT->notification(get_string('certs_configerrors', 'local_inrebus') .
        html_writer::tag('ul', $items), \core\output\notification::NOTIFY_ERROR);
}
if (!$fields) {
    echo $OUTPUT->notification(get_string('certs_nofields', 'local_inrebus'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

// The round trip, and the link to Upload users.
$uploadurl = new moodle_url('/admin/tool/uploaduser/index.php');
echo html_writer::tag('p', get_string('certs_intro', 'local_inrebus'));
$steps = '';
foreach (['certs_step1', 'certs_step2', 'certs_step3', 'certs_step4'] as $stringid) {
    $steps .= html_writer::tag('li', get_string($stringid, 'local_inrebus'));
}
echo html_writer::tag('ol', $steps);
echo html_writer::tag('p', html_writer::link($uploadurl, get_string('certs_uploadlink', 'local_inrebus')));

// Course filter: only courses that have completions.
$courses = $DB->get_records_sql(
    "SELECT DISTINCT c.id, c.fullname
       FROM {course} c
       JOIN {course_completions} cc ON cc.course = c.id
      WHERE cc.timecompleted > 0 AND c.id <> :siteid
   ORDER BY c.fullname", ['siteid' => SITEID]);
$options = [0 => get_string('certs_allcourses', 'local_inrebus')];
foreach ($courses as $course) {
    $options[$course->id] = format_string($course->fullname, true, ['context' => context_system::instance()]);
}
echo $OUTPUT->render(new single_select(new moodle_url('/local/inrebus/certs.php'), 'course', $options, $courseid,
    null, 'certs-course'));

$total = \local_inrebus\local\cert_gaps::count($courseid ?: null);
if ($total === 0) {
    echo $OUTPUT->notification(get_string('certs_nogaps', 'local_inrebus'), \core\output\notification::NOTIFY_SUCCESS);
    echo $OUTPUT->footer();
    exit;
}

// Download links for the enabled formats Excel and CSV (a spreadsheet FOS can fill in).
$links = [];
foreach (core_plugin_manager::instance()->get_plugins_of_type('dataformat') as $name => $plugin) {
    if ($plugin->is_enabled() && in_array($name, ['excel', 'csv'], true)) {
        $links[] = html_writer::link(new moodle_url($baseurl, ['download' => $name]),
            get_string('certs_download', 'local_inrebus', $plugin->displayname));
    }
}
if ($links) {
    echo html_writer::tag('p', implode(' | ', $links));
}

echo html_writer::tag('p', get_string('certs_total', 'local_inrebus', $total));
$rows = \local_inrebus\local\cert_gaps::find($courseid ?: null, $page * $perpage, $perpage);

$table = new html_table();
$table->head = [
    get_string('certs_col_fullname', 'local_inrebus'),
    get_string('certs_col_email', 'local_inrebus'),
    get_string('certs_col_course', 'local_inrebus'),
    get_string('certs_col_completed', 'local_inrebus'),
    get_string('certs_col_missing', 'local_inrebus'),
];
foreach ($rows as $gap) {
    $table->data[] = [
        html_writer::link(new moodle_url('/user/profile.php', ['id' => $gap->userid]), s($gap->fullname)),
        s($gap->email),
        s($gap->coursename),
        userdate($gap->timecompleted),
        s(implode(', ', $gap->missing)),
    ];
}
echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, $perpage, $baseurl);

echo $OUTPUT->footer();
