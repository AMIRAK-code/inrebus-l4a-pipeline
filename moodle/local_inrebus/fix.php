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
 * Runs a fix: first a dry run, then, after the person confirms, the real run.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_inrebus\local\handler;

require(__DIR__ . '/../../config.php');

// Rows of fix details shown before "and N more" (contract rule 4).
const LOCAL_INREBUS_MAXROWS = 50;

require_login();
$context = context_system::instance();
require_capability('local/inrebus:fix', $context);
require_sesskey();

$checkid = required_param('checkid', PARAM_ALPHANUMEXT);
$fixid = required_param('fixid', PARAM_ALPHANUMEXT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$dashboard = new moodle_url('/local/inrebus/index.php', [], 'check-' . $checkid);

$PAGE->set_url(new moodle_url('/local/inrebus/fix.php', ['checkid' => $checkid, 'fixid' => $fixid]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('system_fix_title', 'local_inrebus'));
$PAGE->set_heading(get_string('system_fix_title', 'local_inrebus'));

/**
 * Print a fix result: message, how many records, and the detail lines (capped).
 *
 * @param \local_inrebus\local\fix_result $result
 * @return void
 */
function local_inrebus_print_fix_result(\local_inrebus\local\fix_result $result): void {
    global $OUTPUT;

    echo $OUTPUT->notification(s($result->message), $result->success ? 'success' : 'error');
    if (!$result->success) {
        return;
    }
    echo html_writer::tag('p', get_string('system_fix_affected', 'local_inrebus', $result->affected));
    if ($result->details) {
        $shown = array_slice($result->details, 0, LOCAL_INREBUS_MAXROWS);
        $items = array_map('s', array_map('strval', $shown));
        echo html_writer::alist($items);
        if (count($result->details) > LOCAL_INREBUS_MAXROWS) {
            echo html_writer::tag('p', get_string('system_and_more', 'local_inrebus', count($result->details) - LOCAL_INREBUS_MAXROWS));
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('system_fix_title', 'local_inrebus'));
echo html_writer::tag('p', s($checkid . ' / ' . $fixid), ['class' => 'text-muted']);

if (!$confirm) {
    // Step 1: dry run, nothing changes.
    echo $OUTPUT->heading(get_string('system_fix_preview', 'local_inrebus'), 3);
    $result = handler::run_fix($checkid, $fixid, true, false, (int) $USER->id);
    local_inrebus_print_fix_result($result);

    if ($result->success) {
        echo html_writer::tag('p', get_string('system_fix_confirmquestion', 'local_inrebus'));
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => (new moodle_url('/local/inrebus/fix.php'))->out(false),
            'class' => 'd-inline-block me-2']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'checkid', 'value' => $checkid]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'fixid', 'value' => $fixid]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'confirm', 'value' => 1]);
        echo html_writer::tag('button', get_string('system_fix_confirm', 'local_inrebus'),
            ['type' => 'submit', 'class' => 'btn btn-primary']);
        echo html_writer::end_tag('form');
    }
    echo html_writer::link($dashboard, get_string('cancel'), ['class' => 'btn btn-secondary']);
} else {
    // Step 2: the real run, confirmed by the person.
    echo $OUTPUT->heading(get_string('system_fix_result', 'local_inrebus'), 3);
    $result = handler::run_fix($checkid, $fixid, false, true, (int) $USER->id);
    local_inrebus_print_fix_result($result);
    echo html_writer::link($dashboard, get_string('system_fix_back', 'local_inrebus'), ['class' => 'btn btn-primary']);
}

echo $OUTPUT->footer();
