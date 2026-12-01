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
use local_inrebus\local\fix_definition;
use local_inrebus\local\fix_result;
use local_inrebus\observer\welcome;

/**
 * L4ALL welcome emails (issue 4): is the setup complete, and will learners get one email, not two?
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class welcome_config extends base {

    /** @var int Most rows listed in details. */
    private const MAXLIST = 50;

    /**
     * Area of the project.
     *
     * @return string
     */
    public function get_area(): string {
        return 'welcome';
    }

    /**
     * Issues covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['4'];
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'disablecorewelcome' => new fix_definition('disablecorewelcome',
                get_string('rollout_fixdisablecore', 'local_inrebus'),
                get_string('rollout_fixdisablecore_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, false),
        ];
    }

    /**
     * Manual enrolment instances of the listed courses that still send the core welcome email.
     *
     * The field is customint1 of the enrol table (enrol/manual/lib.php: 'customint1' => sendcoursewelcomemessage);
     * ENROL_DO_NOT_SEND_EMAIL (0) means off. Only enabled instances of an enabled plugin send anything.
     *
     * @param int[] $courseids
     * @return \stdClass[] Instances with the course shortname, keyed by enrol id.
     */
    private function core_welcome_instances(array $courseids): array {
        global $DB;

        if (!$courseids || !enrol_is_enabled('manual')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'cid');
        $params['enrol'] = 'manual';
        $params['enabled'] = ENROL_INSTANCE_ENABLED;
        $params['off'] = ENROL_DO_NOT_SEND_EMAIL;
        return $DB->get_records_sql(
            "SELECT e.*, c.shortname AS courseshortname
               FROM {enrol} e
               JOIN {course} c ON c.id = e.courseid
              WHERE e.courseid $insql AND e.enrol = :enrol AND e.status = :enabled AND e.customint1 <> :off
           ORDER BY c.shortname, e.id", $params);
    }

    /**
     * Work out the result.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $DB;

        if (!get_config('local_inrebus', 'welcomeenabled')) {
            return new result(result::INFO, get_string('rollout_welcomeoff', 'local_inrebus'));
        }

        $errors = [];
        $warnings = [];
        $courseids = welcome::listed_courses();

        if (!$courseids) {
            $errors[] = get_string('rollout_welcomenocourses', 'local_inrebus');
        } else {
            $existing = $DB->get_records_list('course', 'id', $courseids, '', 'id, shortname');
            unset($existing[SITEID]);
            $missing = array_diff($courseids, array_keys($existing));
            if ($missing) {
                $errors[] = get_string('rollout_welcomemissingcourses', 'local_inrebus', implode(', ', $missing));
            }

            $instances = $this->core_welcome_instances(array_keys($existing));
            if ($instances) {
                $names = [];
                foreach ($instances as $instance) {
                    $names[$instance->courseshortname] = format_string($instance->courseshortname, true,
                        ['context' => \context_course::instance($instance->courseid)]);
                }
                $list = implode(', ', array_slice($names, 0, self::MAXLIST));
                if (count($names) > self::MAXLIST) {
                    $list .= ' ' . get_string('rollout_andmore', 'local_inrebus', count($names) - self::MAXLIST);
                }
                $warnings[] = get_string('rollout_welcomedouble', 'local_inrebus', $list);
            }
        }

        if (trim((string) get_config('local_inrebus', 'helpdeskurl')) === '') {
            $warnings[] = get_string('rollout_welcomenohelpdesk', 'local_inrebus');
        }

        $lines = array_merge($errors, $warnings);
        $details = $lines ? \html_writer::alist($lines) : '';
        if ($errors) {
            return new result(result::ERROR, $errors[0], $details);
        }
        if ($warnings) {
            return new result(result::WARNING, $warnings[0], $details);
        }
        return new result(result::OK, get_string('rollout_welcomeok', 'local_inrebus', count($courseids)));
    }

    /**
     * Run a fix.
     *
     * @param string $fixid
     * @param bool $dryrun
     * @return fix_result
     */
    public function fix(string $fixid, bool $dryrun): fix_result {
        global $DB;

        if ($fixid !== 'disablecorewelcome') {
            return parent::fix($fixid, $dryrun);
        }
        if (!get_config('local_inrebus', 'welcomeenabled')) {
            // Turning the core email off while ours is off would leave learners with no welcome at all.
            return fix_result::failure(get_string('rollout_fixwelcomeoff', 'local_inrebus'));
        }

        $instances = $this->core_welcome_instances(welcome::listed_courses());
        if (!$instances) {
            return fix_result::success(get_string('rollout_fixnothing', 'local_inrebus'));
        }
        $details = [];
        foreach ($instances as $instance) {
            $details[] = get_string('rollout_fixinstanceline', 'local_inrebus',
                (object) ['course' => $instance->courseshortname, 'id' => $instance->id]);
        }
        if ($dryrun) {
            return fix_result::success(get_string('rollout_fixdisablecore_dry', 'local_inrebus', count($instances)),
                count($instances), $details);
        }

        // Same effect as enrol_plugin::update_instance() in lib/enrollib.php, written here because the manual plugin's
        // own update_instance() also deletes any other manual instance of the course.
        $now = time();
        $changed = 0;
        foreach ($instances as $instance) {
            $record = $DB->get_record('enrol', ['id' => $instance->id]);
            if (!$record) {
                continue;
            }
            $record->customint1 = ENROL_DO_NOT_SEND_EMAIL;
            $record->timemodified = $now;
            $DB->update_record('enrol', $record);
            \core\event\enrol_instance_updated::create_from_record($record)->trigger();
            $changed++;
        }
        return fix_result::success(get_string('rollout_fixdisablecore_done', 'local_inrebus', $changed), $changed, $details);
    }
}
