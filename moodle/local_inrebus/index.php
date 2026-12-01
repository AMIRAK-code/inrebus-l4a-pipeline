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
 * Dashboard: every health check with its status, details and fixes, plus the latest fix runs.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\check\result;
use local_inrebus\local\fix_definition;
use local_inrebus\local\registry;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_inrebus_dashboard');
require_capability('local/inrebus:view', context_system::instance());

$canfix = has_capability('local/inrebus:fix', context_system::instance());

// Areas in dashboard order.
$areas = ['system', 'mail', 'welcome', 'rollout', 'certs', 'scorm', 'desk'];

// Evaluate every check once.
$rows = [];
$counts = [];
foreach (registry::get_checks() as $check) {
    $result = $check->get_result();
    $area = $check->get_area();
    $rows[$area][] = [$check, $result];
    $status = $result->get_status();
    $counts[$status] = ($counts[$status] ?? 0) + 1;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dashboard', 'local_inrebus'));

// Counts per status, worst first.
$statuses = [result::CRITICAL, result::ERROR, result::WARNING, result::UNKNOWN, result::INFO, result::OK, result::NA];
echo html_writer::start_div('d-flex flex-wrap gap-3 align-items-center mb-4', ['id' => 'inrebus-counts']);
foreach ($statuses as $status) {
    if (empty($counts[$status])) {
        continue;
    }
    // The same status badge as the system status report.
    echo html_writer::tag('span', $OUTPUT->check_result(new result($status, '')) . ' ' . (int) $counts[$status],
        ['class' => 'me-3']);
}
if (!$counts) {
    echo html_writer::span(get_string('system_nochecks', 'local_inrebus'));
}
echo html_writer::end_div();

$fixurl = new moodle_url('/local/inrebus/fix.php');

foreach ($areas as $area) {
    if (empty($rows[$area])) {
        continue;
    }
    echo $OUTPUT->heading(get_string('system_area_' . $area, 'local_inrebus'), 3);

    foreach ($rows[$area] as [$check, $result]) {
        $checkid = $check->get_id();
        echo html_writer::start_div('card mb-3', ['id' => 'check-' . $checkid]);
        echo html_writer::start_div('card-body');

        echo html_writer::tag('h4', s($check->get_name()) . ' ' . $OUTPUT->check_result($result), ['class' => 'card-title h5']);
        // The summary and the details are HTML built by the check (already escaped there).
        echo html_writer::div($result->get_summary(), 'mb-2');
        if ($result->get_details() !== '') {
            echo html_writer::div($result->get_details(), 'mb-2');
        }

        $issues = [];
        foreach ($check->get_issues() as $issue) {
            $issues[] = ctype_digit((string) $issue)
                ? get_string('system_issue', 'local_inrebus', $issue)
                : get_string('system_issue_' . strtolower($issue), 'local_inrebus');
        }
        if ($issues) {
            echo html_writer::div(get_string('system_issues', 'local_inrebus') . ' ' . s(implode(', ', $issues)),
                'text-muted small mb-2');
        }

        if ($canfix) {
            foreach ($check->get_fixes() as $fix) {
                $risk = get_string($fix->risk === fix_definition::RISK_SAFE ? 'system_risk_safe' : 'system_risk_confirm',
                    'local_inrebus');
                echo html_writer::start_tag('form', ['method' => 'post', 'action' => $fixurl->out(false),
                    'class' => 'd-inline-block me-2 mb-2']);
                echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
                echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'checkid', 'value' => $checkid]);
                echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'fixid', 'value' => $fix->id]);
                echo html_writer::tag('button', s($fix->label . ' (' . $risk . ')'), [
                    'type' => 'submit', 'class' => 'btn btn-secondary', 'title' => $fix->description]);
                echo html_writer::end_tag('form');
            }
        }

        echo html_writer::end_div();
        echo html_writer::end_div();
    }
}

// The latest fix runs.
echo $OUTPUT->heading(get_string('system_fixlog_heading', 'local_inrebus'), 3, null, 'fixlog');
$logs = $DB->get_records('local_inrebus_fixlog', null, 'timecreated DESC, id DESC', '*', 0, 20);
if (!$logs) {
    echo html_writer::tag('p', get_string('system_fixlog_none', 'local_inrebus'));
} else {
    $userids = array_filter(array_unique(array_map(fn($l) => (int) $l->userid, $logs)));
    $users = $userids ? $DB->get_records_list('user', 'id', $userids, '',
        'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename') : [];

    $table = new html_table();
    $table->attributes['class'] = 'table table-sm generaltable';
    $table->head = [
        get_string('system_col_time', 'local_inrebus'),
        get_string('system_col_check', 'local_inrebus'),
        get_string('system_col_fix', 'local_inrebus'),
        get_string('system_col_mode', 'local_inrebus'),
        get_string('system_col_success', 'local_inrebus'),
        get_string('system_col_affected', 'local_inrebus'),
        get_string('system_col_message', 'local_inrebus'),
        get_string('system_col_who', 'local_inrebus'),
    ];
    $table->data = [];
    foreach ($logs as $log) {
        if (!empty($log->userid) && isset($users[$log->userid])) {
            $who = s(fullname($users[$log->userid]));
        } else {
            $who = get_string('system_who_task', 'local_inrebus');
        }
        $table->data[] = [
            userdate($log->timecreated),
            s($log->checkid),
            s($log->fixid),
            get_string($log->dryrun ? 'system_mode_dryrun' : 'system_mode_real', 'local_inrebus'),
            get_string($log->success ? 'yes' : 'no'),
            (int) $log->affected,
            s((string) $log->message),
            $who,
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
