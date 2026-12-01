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
 * Invitation rollouts (issue 6): create, run the pilot, record the HR and IT gate decision, follow up.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_inrebus\form\rollout_form;
use local_inrebus\local\rollout_manager;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

$context = context_system::instance();
require_login();
$canmanage = has_capability('local/inrebus:managerollout', $context);
$canapprove = has_capability('local/inrebus:approvegate', $context);
$listurl = new moodle_url('/local/inrebus/rollout.php');

// The admin page is registered for managers and approvers alike (settings.php), so everyone who may open the
// page gets the normal admin setup. What each action needs is checked here: the list, the follow-up and the
// download are open to both; creating, starting and reverting need managerollout; the gate needs approvegate.
admin_externalpage_setup('local_inrebus_rollouts', '', array_filter(['action' => $action, 'id' => $id]));
$returnurl = $listurl;
if (in_array($action, ['create', 'start', 'revert'], true)) {
    require_capability('local/inrebus:managerollout', $context);
} else if (in_array($action, ['approve', 'reject'], true)) {
    require_capability('local/inrebus:approvegate', $context);
}
$PAGE->set_context($context);
$PAGE->set_title(get_string('rollout_pagetitle', 'local_inrebus'));
$PAGE->set_heading(get_string('rollout_pagetitle', 'local_inrebus'));

/**
 * The follow-up category as text.
 *
 * @param string $category
 * @return string
 */
function local_inrebus_followup_label(string $category): string {
    return get_string('rollout_followup_' . $category, 'local_inrebus');
}

// Download of the follow-up list: before any output.
if ($action === 'download' && $id) {
    $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $id], '*', MUST_EXIST);
    $format = optional_param('format', 'csv', PARAM_ALPHA);
    if (!in_array($format, ['csv', 'excel'], true)) {
        $format = 'csv';
    }
    $columns = [
        'username' => get_string('rollout_col_username', 'local_inrebus'),
        'firstname' => get_string('rollout_col_firstname', 'local_inrebus'),
        'lastname' => get_string('rollout_col_lastname', 'local_inrebus'),
        'email' => get_string('rollout_col_email', 'local_inrebus'),
        'category' => get_string('rollout_col_category', 'local_inrebus'),
        'timesent' => get_string('rollout_col_timesent', 'local_inrebus'),
        'errorinfo' => get_string('rollout_col_error', 'local_inrebus'),
    ];
    $rows = [];
    foreach (rollout_manager::followup((int) $rollout->id) as $row) {
        $rows[] = [
            $row->username,
            $row->firstname,
            $row->lastname,
            $row->email,
            local_inrebus_followup_label($row->category),
            userdate($row->timesent, get_string('strftimedatetimeshort', 'langconfig')),
            $row->errorinfo,
        ];
    }
    \core\dataformat::download_data('followup_rollout_' . $rollout->id, $format, $columns, new ArrayIterator($rows));
    die;
}

$output = $PAGE->get_renderer('core');

// State changes: a confirmation page first, then a POST with sesskey.
if (in_array($action, ['start', 'approve', 'reject', 'revert'], true) && $id) {
    $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $id], '*', MUST_EXIST);
    if ($action === 'revert' && $rollout->mode !== rollout_manager::MODE_REENABLE) {
        throw new moodle_exception('rollout_notreenable', 'local_inrebus', $listurl);
    }
    $isgate = in_array($action, ['approve', 'reject'], true);
    $confirmed = optional_param('confirm', 0, PARAM_BOOL) && data_submitted();
    $note = trim(optional_param('note', '', PARAM_TEXT));
    $error = '';

    if ($confirmed) {
        require_sesskey();
        if ($action === 'revert') {
            $restored = rollout_manager::revert($id);
            redirect($returnurl, get_string('rollout_reverted', 'local_inrebus', $restored), null,
                \core\output\notification::NOTIFY_SUCCESS);
        } else if ($action === 'start') {
            try {
                rollout_manager::start_pilot($id);
                redirect($returnurl, get_string('rollout_pilotstarted', 'local_inrebus'), null,
                    \core\output\notification::NOTIFY_SUCCESS);
            } catch (moodle_exception $e) {
                $error = $e->errorcode === 'rollout_notdraft'
                    ? get_string('rollout_notdraft', 'local_inrebus')
                    : get_string('error');
            }
        } else if ($note === '') {
            $error = get_string('rollout_notemissing', 'local_inrebus');
        } else {
            $done = $action === 'approve'
                ? rollout_manager::approve($id, $USER->id, $note)
                : rollout_manager::reject($id, $USER->id, $note);
            if ($done) {
                redirect($returnurl, get_string($action === 'approve' ? 'rollout_approved' : 'rollout_rejected',
                    'local_inrebus'), null, \core\output\notification::NOTIFY_SUCCESS);
            }
            $error = get_string('rollout_notawaiting', 'local_inrebus');
        }
    }

    echo $output->header();
    echo $output->heading(get_string('rollout_confirm_' . $action, 'local_inrebus', format_string($rollout->name)));
    if ($error !== '') {
        echo $output->notification($error, \core\output\notification::NOTIFY_ERROR);
    }
    if ($isgate) {
        echo $output->notification(get_string('rollout_gatenotice', 'local_inrebus'), \core\output\notification::NOTIFY_INFO);
    } else if ($action === 'revert') {
        echo html_writer::tag('p', get_string('rollout_revertwarning', 'local_inrebus'));
    } else if ($rollout->mode === rollout_manager::MODE_REENABLE) {
        echo html_writer::tag('p', get_string('rollout_startwarning_reenable', 'local_inrebus', (int) $rollout->pilotsize));
    } else {
        echo html_writer::tag('p', get_string('rollout_startwarning', 'local_inrebus', (int) $rollout->pilotsize));
    }

    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $listurl->out(false)]);
    echo html_writer::input_hidden_params(new moodle_url('/local/inrebus/rollout.php', [
        'action' => $action, 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey(),
    ]));
    if ($isgate) {
        echo html_writer::tag('label', get_string('rollout_note', 'local_inrebus'), ['for' => 'rollout-note']);
        echo html_writer::tag('textarea', s($note), ['name' => 'note', 'id' => 'rollout-note', 'rows' => 4,
            'cols' => 60, 'class' => 'form-control mb-3', 'required' => 'required']);
        echo html_writer::tag('p', get_string('rollout_notehelp', 'local_inrebus'), ['class' => 'text-muted']);
    }
    echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
        'value' => get_string('rollout_do_' . $action, 'local_inrebus')]);
    echo ' ' . html_writer::link($returnurl, get_string('cancel'), ['class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');
    echo $output->footer();
    die;
}

// Create a rollout.
if ($action === 'create') {
    $form = new rollout_form(new moodle_url('/local/inrebus/rollout.php', ['action' => 'create']));
    if ($form->is_cancelled()) {
        redirect($listurl);
    }
    if ($data = $form->get_data()) {
        try {
            rollout_manager::create($data->name, (int) $data->cohortid, (int) $data->courseid,
                (int) $data->pilotsize, (int) $data->batchsize, (int) $USER->id, (string) $data->mode);
            redirect($listurl, get_string('rollout_created', 'local_inrebus'), null,
                \core\output\notification::NOTIFY_SUCCESS);
        } catch (moodle_exception $e) {
            \core\notification::error($e->getMessage());
        }
    }
    echo $output->header();
    echo $output->heading(get_string('rollout_new', 'local_inrebus'));
    $form->display();
    echo $output->footer();
    die;
}

// Follow-up list for one rollout.
if ($action === 'followup' && $id) {
    $rollout = $DB->get_record('local_inrebus_rollout', ['id' => $id], '*', MUST_EXIST);
    $rows = rollout_manager::followup((int) $rollout->id);
    $maxshown = 50;

    echo $output->header();
    echo $output->heading(get_string('rollout_followup_title', 'local_inrebus', format_string($rollout->name)));
    echo html_writer::tag('p', get_string('rollout_followup_intro', 'local_inrebus'));
    echo html_writer::start_tag('ul');
    foreach (rollout_manager::FOLLOWUP_CATEGORIES as $category) {
        echo html_writer::tag('li', html_writer::tag('strong', local_inrebus_followup_label($category)) . ': ' .
            get_string('rollout_followup_' . $category . '_desc', 'local_inrebus'));
    }
    echo html_writer::end_tag('ul');

    if (!$rows) {
        echo $output->notification(get_string('rollout_followup_none', 'local_inrebus'),
            \core\output\notification::NOTIFY_INFO);
    } else {
        $downloads = [];
        foreach (['csv' => 'rollout_download_csv', 'excel' => 'rollout_download_excel'] as $format => $stringkey) {
            $downloads[] = html_writer::link(new moodle_url('/local/inrebus/rollout.php',
                ['action' => 'download', 'id' => $id, 'format' => $format]), get_string($stringkey, 'local_inrebus'),
                ['class' => 'btn btn-secondary']);
        }
        echo html_writer::div(implode(' ', $downloads), 'mb-3');

        $table = new html_table();
        $table->head = [
            get_string('rollout_col_username', 'local_inrebus'),
            get_string('rollout_col_firstname', 'local_inrebus'),
            get_string('rollout_col_lastname', 'local_inrebus'),
            get_string('rollout_col_email', 'local_inrebus'),
            get_string('rollout_col_category', 'local_inrebus'),
            get_string('rollout_col_timesent', 'local_inrebus'),
        ];
        $table->attributes['class'] = 'table table-sm generaltable';
        foreach (array_slice($rows, 0, $maxshown) as $row) {
            $table->data[] = [s($row->username), s($row->firstname), s($row->lastname), s($row->email),
                s(local_inrebus_followup_label($row->category)), userdate($row->timesent)];
        }
        echo html_writer::table($table);
        if (count($rows) > $maxshown) {
            echo html_writer::tag('p', get_string('rollout_andmore', 'local_inrebus', count($rows) - $maxshown));
        }
    }
    echo html_writer::link($listurl, get_string('rollout_back', 'local_inrebus'));
    echo $output->footer();
    die;
}

// The list.
$maxrollouts = 50;
$rollouts = $DB->get_records('local_inrebus_rollout', null, 'id DESC', '*', 0, $maxrollouts);
$cohortnames = $rollouts ? $DB->get_records_list('cohort', 'id', array_unique(array_column($rollouts, 'cohortid')),
    '', 'id, name') : [];
$coursenames = $rollouts ? $DB->get_records_list('course', 'id', array_unique(array_column($rollouts, 'courseid')),
    '', 'id, fullname') : [];

echo $output->header();
echo $output->heading(get_string('rollout_pagetitle', 'local_inrebus'));
echo $output->notification(get_string('rollout_gatenotice', 'local_inrebus'), \core\output\notification::NOTIFY_INFO);
if ($canmanage) {
    echo html_writer::div(html_writer::link(new moodle_url('/local/inrebus/rollout.php', ['action' => 'create']),
        get_string('rollout_new', 'local_inrebus'), ['class' => 'btn btn-primary']), 'mb-3');
}

if (!$rollouts) {
    echo $output->notification(get_string('rollout_none', 'local_inrebus'), \core\output\notification::NOTIFY_INFO);
} else {
    $table = new html_table();
    $table->attributes['class'] = 'table generaltable';
    $table->head = [
        get_string('rollout_name', 'local_inrebus'),
        get_string('rollout_mode', 'local_inrebus'),
        get_string('rollout_cohort', 'local_inrebus'),
        get_string('rollout_course', 'local_inrebus'),
        get_string('rollout_status', 'local_inrebus'),
        get_string('rollout_counts', 'local_inrebus'),
        get_string('rollout_gate', 'local_inrebus'),
        get_string('rollout_actions', 'local_inrebus'),
    ];
    foreach ($rollouts as $rollout) {
        $summary = rollout_manager::summary((int) $rollout->id);
        $total = $summary['total'];
        $counts = get_string('rollout_countsline', 'local_inrebus', (object) [
            'queued' => $total['queued'], 'sent' => $total['sent'], 'failed' => $total['failed'],
            'skipped' => $total['skipped'],
        ]) . html_writer::empty_tag('br') . get_string('rollout_pilotline', 'local_inrebus', (object) [
            'pilotsent' => $summary['pilot']['sent'], 'pilotfailed' => $summary['pilot']['failed'],
            'batchsent' => $summary['batch']['sent'],
        ]);

        $gate = '';
        if ($rollout->timegated) {
            $gateuser = \core_user::get_user($rollout->gatedby);
            $gate = get_string('rollout_gateline', 'local_inrebus', (object) [
                'user' => $gateuser ? s(fullname($gateuser)) : '-',
                'time' => userdate($rollout->timegated),
            ]) . html_writer::empty_tag('br') . s((string) $rollout->gatenote);
        }

        $links = [];
        if ($rollout->status === rollout_manager::DRAFT && $canmanage) {
            $links[] = html_writer::link(new moodle_url('/local/inrebus/rollout.php',
                ['action' => 'start', 'id' => $rollout->id]), get_string('rollout_do_start', 'local_inrebus'));
        }
        if ($rollout->status === rollout_manager::AWAITINGGATE && $canapprove) {
            $links[] = html_writer::link(new moodle_url('/local/inrebus/rollout.php',
                ['action' => 'approve', 'id' => $rollout->id]), get_string('rollout_approve', 'local_inrebus'));
            $links[] = html_writer::link(new moodle_url('/local/inrebus/rollout.php',
                ['action' => 'reject', 'id' => $rollout->id]), get_string('rollout_reject', 'local_inrebus'));
        }
        if ($canmanage && $rollout->mode === rollout_manager::MODE_REENABLE && $total['sent'] > 0) {
            $links[] = html_writer::link(new moodle_url('/local/inrebus/rollout.php',
                ['action' => 'revert', 'id' => $rollout->id]), get_string('rollout_revert', 'local_inrebus'));
        }
        if ($total['sent'] + $total['failed'] > 0) {
            $links[] = html_writer::link(new moodle_url('/local/inrebus/rollout.php',
                ['action' => 'followup', 'id' => $rollout->id]), get_string('rollout_followup', 'local_inrebus'));
        }

        $table->data[] = [
            format_string($rollout->name),
            get_string('rollout_mode_' . $rollout->mode, 'local_inrebus'),
            s(isset($cohortnames[$rollout->cohortid]) ? $cohortnames[$rollout->cohortid]->name : (string) $rollout->cohortid),
            isset($coursenames[$rollout->courseid]) ? format_string($coursenames[$rollout->courseid]->fullname) : (int) $rollout->courseid,
            get_string('rollout_status_' . $rollout->status, 'local_inrebus'),
            $counts,
            $gate,
            implode(' | ', $links),
        ];
    }
    echo html_writer::table($table);
    $totalrollouts = $DB->count_records('local_inrebus_rollout');
    if ($totalrollouts > $maxrollouts) {
        echo html_writer::tag('p', get_string('rollout_andmore', 'local_inrebus', $totalrollouts - $maxrollouts));
    }
}
echo $output->footer();
