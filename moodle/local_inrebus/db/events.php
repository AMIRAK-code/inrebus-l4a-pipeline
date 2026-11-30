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
 * Event observers for local_inrebus.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // Every email Moodle fails to send is recorded so it can be traced and retried.
    [
        'eventname' => '\core\event\email_failed',
        'callback' => '\local_inrebus\observer\mail::email_failed',
    ],
    // Optional welcome email when a learner is enrolled in a listed course.
    [
        'eventname' => '\core\event\user_enrolment_created',
        'callback' => '\local_inrebus\observer\welcome::user_enrolment_created',
    ],
];
