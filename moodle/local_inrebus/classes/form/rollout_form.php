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

namespace local_inrebus\form;

use local_inrebus\local\rollout_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Form to create an invitation or re-enable rollout (issue 6).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rollout_form extends \moodleform {

    /**
     * Cohorts the current user may pick: system cohorts, and category cohorts that are visible or viewable by the user.
     *
     * @return string[] Cohort names keyed by cohort id.
     */
    public static function cohort_options(): array {
        global $DB;

        $options = [];
        foreach ($DB->get_records('cohort', null, 'name ASC', 'id, name, visible, contextid') as $cohort) {
            $context = \context::instance_by_id($cohort->contextid, IGNORE_MISSING);
            if (!$context) {
                continue;
            }
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                $options[$cohort->id] = format_string($cohort->name);
            } else if ($context->contextlevel == CONTEXT_COURSECAT
                    && ($cohort->visible || has_capability('moodle/cohort:view', $context))) {
                $options[$cohort->id] = format_string($cohort->name) . ' (' . $context->get_context_name(false) . ')';
            }
        }
        return $options;
    }

    /**
     * Courses a rollout can invite to (every course except the site front page).
     *
     * @return string[] Course names keyed by course id.
     */
    public static function course_options(): array {
        global $DB;

        $options = [];
        $courses = $DB->get_records_select('course', 'id <> :site', ['site' => SITEID], 'fullname ASC', 'id, fullname');
        foreach ($courses as $course) {
            $options[$course->id] = format_string($course->fullname);
        }
        return $options;
    }

    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('rollout_name', 'local_inrebus'), ['size' => 60, 'maxlength' => 255]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $mform->addElement('select', 'mode', get_string('rollout_mode', 'local_inrebus'), [
            rollout_manager::MODE_INVITE => get_string('rollout_mode_invite', 'local_inrebus'),
            rollout_manager::MODE_REENABLE => get_string('rollout_mode_reenable', 'local_inrebus'),
        ]);
        $mform->setType('mode', PARAM_ALPHA);
        $mform->setDefault('mode', rollout_manager::MODE_INVITE);
        $mform->addHelpButton('mode', 'rollout_mode', 'local_inrebus');

        $mform->addElement('select', 'cohortid', get_string('rollout_cohort', 'local_inrebus'),
            [0 => get_string('choosedots')] + self::cohort_options());
        $mform->setType('cohortid', PARAM_INT);
        $mform->addHelpButton('cohortid', 'rollout_cohort', 'local_inrebus');

        $mform->addElement('autocomplete', 'courseid', get_string('rollout_course', 'local_inrebus'),
            [0 => get_string('choosedots')] + self::course_options());
        $mform->setType('courseid', PARAM_INT);

        $pilotdefault = get_config('local_inrebus', 'pilotsize');
        $batchdefault = get_config('local_inrebus', 'batchsize');
        $mform->addElement('text', 'pilotsize', get_string('rollout_pilotsize', 'local_inrebus'), ['size' => 6]);
        $mform->setType('pilotsize', PARAM_INT);
        $mform->setDefault('pilotsize', $pilotdefault ? (int) $pilotdefault : 20);
        $mform->addRule('pilotsize', null, 'numeric', null, 'client');
        $mform->addHelpButton('pilotsize', 'rollout_pilotsize', 'local_inrebus');

        $mform->addElement('text', 'batchsize', get_string('rollout_batchsize', 'local_inrebus'), ['size' => 6]);
        $mform->setType('batchsize', PARAM_INT);
        $mform->setDefault('batchsize', $batchdefault ? (int) $batchdefault : 250);
        $mform->addRule('batchsize', null, 'numeric', null, 'client');
        $mform->addHelpButton('batchsize', 'rollout_batchsize', 'local_inrebus');

        $mform->addElement('static', 'gatenotice', '', get_string('rollout_gatenotice', 'local_inrebus'));

        $this->add_action_buttons(true, get_string('rollout_create', 'local_inrebus'));
    }

    /**
     * Server-side validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (trim((string) $data['name']) === '') {
            $errors['name'] = get_string('rollout_errorname', 'local_inrebus');
        }
        if (!in_array((string) ($data['mode'] ?? ''), rollout_manager::MODES, true)) {
            $errors['mode'] = get_string('rollout_errormode', 'local_inrebus');
        }
        if (!array_key_exists((int) $data['cohortid'], self::cohort_options())) {
            $errors['cohortid'] = get_string('rollout_errorcohort', 'local_inrebus');
        }
        if (!array_key_exists((int) $data['courseid'], self::course_options())) {
            $errors['courseid'] = get_string('rollout_errorcourse', 'local_inrebus');
        }
        if ((int) $data['pilotsize'] < 1) {
            $errors['pilotsize'] = get_string('rollout_errorsize', 'local_inrebus');
        }
        if ((int) $data['batchsize'] < 1) {
            $errors['batchsize'] = get_string('rollout_errorsize', 'local_inrebus');
        }
        return $errors;
    }
}
