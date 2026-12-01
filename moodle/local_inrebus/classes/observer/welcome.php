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

namespace local_inrebus\observer;

use local_inrebus\local\mailer;
use local_inrebus\local\rollout_manager;

/**
 * Sends the L4ALL welcome email when a learner is enrolled in a listed course (issue 4).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class welcome {

    /**
     * Course ids listed in the welcomecourses setting.
     *
     * @return int[]
     */
    public static function listed_courses(): array {
        $raw = (string) get_config('local_inrebus', 'welcomecourses');
        $ids = [];
        foreach (explode(',', $raw) as $part) {
            $part = trim($part);
            if ($part !== '' && ctype_digit($part) && (int) $part > 0) {
                $ids[(int) $part] = (int) $part;
            }
        }
        return array_values($ids);
    }

    /**
     * A learner was enrolled: send one welcome email per learner and course.
     *
     * New learners (never signed in) get welcome_new, learners who already used the site
     * get welcome_course. Never throws: a problem here must not break the enrolment.
     *
     * Event fields: relateduserid is the enrolled user and courseid the course
     * (lib/classes/event/user_enrolment_created.php).
     *
     * @param \core\event\user_enrolment_created $event
     */
    public static function user_enrolment_created(\core\event\user_enrolment_created $event): void {
        global $DB;

        try {
            if (!get_config('local_inrebus', 'welcomeenabled')) {
                return;
            }
            // Dussmann uses core's enrolment welcome; this email is L4ALL only.
            if (get_config('local_inrebus', 'siteprofile') === 'dussmann') {
                return;
            }
            $courseid = (int) $event->courseid;
            if (!in_array($courseid, self::listed_courses(), true)) {
                return;
            }

            $user = $DB->get_record('user', ['id' => (int) $event->relateduserid, 'deleted' => 0]);
            if (!$user || !empty($user->suspended) || $user->auth === 'nologin' || trim((string) $user->email) === '') {
                return;
            }
            $course = $DB->get_record('course', ['id' => $courseid]);
            if (!$course) {
                return;
            }

            // One welcome per learner and course. A failed row counts too: the retry task still owns it,
            // so sending again would make the learner receive two emails once the retry succeeds.
            [$insql, $params] = $DB->get_in_or_equal(['welcome_new', 'welcome_course'], SQL_PARAMS_NAMED, 'kind');
            $params['userid'] = (int) $user->id;
            $params['courseid'] = $courseid;
            $params['sent'] = 'sent';
            $params['failed'] = 'failed';
            $exists = $DB->record_exists_select('local_inrebus_email',
                "userid = :userid AND courseid = :courseid AND kind $insql AND status IN (:sent, :failed)", $params);
            if ($exists) {
                return;
            }

            $isnew = empty($user->lastaccess);
            $kind = $isnew ? 'welcome_new' : 'welcome_course';
            $prefix = $isnew ? 'welcomenew' : 'welcomecourse';

            $vars = mailer::vars_for($user, $course);
            $subject = mailer::render(rollout_manager::template($prefix . 'subject'), $vars);
            $body = mailer::render(rollout_manager::template($prefix . 'body'), $vars);
            mailer::send($user, $kind, $subject, $body, $courseid);
        } catch (\Throwable $e) {
            debugging('local_inrebus welcome email failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
