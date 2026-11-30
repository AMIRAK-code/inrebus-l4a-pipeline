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
 * English strings for local_inrebus.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Core.
$string['pluginname'] = 'INREBUS platform health';
$string['dashboard'] = 'Health checks and fixes';
$string['settings'] = 'Settings';
$string['rollouts'] = 'Invitation rollouts';
$string['certgaps'] = 'Certificate gaps';
$string['opendashboard'] = 'Open in the health dashboard';
$string['checkfailed'] = 'The check could not run: {$a}';
$string['fixfailed'] = 'The fix failed: {$a}';
$string['fixneedsconfirm'] = 'This fix changes the site. Preview it first, then confirm.';
$string['unknowncheck'] = 'Unknown check: {$a}';
$string['unknownfix'] = 'Unknown fix: {$a}';

// Capabilities.
$string['inrebus:view'] = 'View INREBUS health checks and reports';
$string['inrebus:fix'] = 'Run INREBUS fixes';
$string['inrebus:managerollout'] = 'Manage invitation rollouts';
$string['inrebus:approvegate'] = 'Approve or reject a rollout gate';

// Message providers.
$string['messageprovider:checkalert'] = 'A platform health check needs attention';
$string['messageprovider:gaterequest'] = 'A rollout pilot is waiting for approval';

// Settings: general.
$string['generalheading'] = 'General';
$string['environment'] = 'This site is';
$string['environment_desc'] = 'Production sites must never divert email; development copies must always divert it. The email diversion check uses this.';
$string['environment_production'] = 'Production';
$string['environment_development'] = 'Development or test copy';
$string['autofix'] = 'Run safe fixes automatically';
$string['autofix_desc'] = 'When on, the hourly task runs fixes marked safe for unattended use, such as retrying failed emails. Everything else always waits for a person.';
$string['notify'] = 'Alert administrators';
$string['notify_desc'] = 'Send a notification when a check turns to error or critical.';

// Settings: mail.
$string['mailheading'] = 'Email delivery (issues 3 and 5)';
$string['sharedmailboxes'] = 'Shared human mailboxes';
$string['sharedmailboxes_desc'] = 'One address per line, such as the help-desk mailbox. Moodle should not send as, or log in to the mail server as, any of these.';
$string['knowndomains'] = 'Known learner email domains';
$string['knowndomains_desc'] = 'One domain per line, such as the client company domains. Addresses on a domain one or two letters away from one of these are flagged as likely typos.';
$string['passwordgrace'] = 'Password email grace period';
$string['passwordgrace_desc'] = 'A new account still waiting for its password email after this long is reported.';
$string['retrymax'] = 'Retries per failed email';
$string['retrymax_desc'] = 'How many times a failed email is retried before it is given up.';
$string['retrydelay'] = 'Wait between retries';
$string['retrydelay_desc'] = 'Minimum time before a failed email is retried.';
$string['retrybatch'] = 'Emails resent per run';
$string['retrybatch_desc'] = 'Most emails the retry task and the resend fixes send in one run. Keep this under your mail provider\'s hourly limit.';

// Settings: welcome.
$string['welcomeheading'] = 'Welcome emails (issue 4)';
$string['welcomeenabled'] = 'Send welcome emails';
$string['welcomeenabled_desc'] = 'Email learners when they are enrolled in one of the listed courses.';
$string['welcomecourses'] = 'Courses with a welcome email';
$string['welcomecourses_desc'] = 'Course ids, separated by commas. Leave out courses whose learners are invited by a rollout.';
$string['welcomenewsubject'] = 'New learner: subject';
$string['welcomenewbody'] = 'New learner: message';
$string['welcomecoursesubject'] = 'Existing learner, new course: subject';
$string['welcomecoursebody'] = 'Existing learner, new course: message';
$string['templatevars_desc'] = 'Placeholders: {firstname}, {lastname}, {username}, {sitename}, {coursename}, {courseurl}, {loginurl}, {signinmethod}, {helpdeskurl}, {deskhours}.';
$string['welcomenewsubject_default'] = 'Welcome to {sitename}: how to sign in and find {coursename}';
$string['welcomenewbody_default'] = 'Hello {firstname},

you have been enrolled in {coursename} on {sitename}.

How to sign in: {signinmethod}
Sign-in page: {loginurl}
Your course: {courseurl}

Need help? {helpdeskurl} (help desk: {deskhours}).';
$string['welcomecoursesubject_default'] = 'New course on {sitename}: {coursename}';
$string['welcomecoursebody_default'] = 'Hello {firstname},

a new course has been added to your account on {sitename}: {coursename}.
Open it here: {courseurl}

Need help? {helpdeskurl} (help desk: {deskhours}).';

// Settings: help desk.
$string['deskheading'] = 'Help desk (issue 1)';
$string['helpdeskurl'] = 'Help-desk page';
$string['helpdeskurl_desc'] = 'Where learners ask for help. Shown in every email this plugin sends, because learners cannot reply to no-reply emails.';
$string['deskhours'] = 'Help-desk hours';
$string['deskhours_desc'] = 'Shown in emails next to the help-desk page.';
$string['deskhours_default'] = 'Monday to Friday, 9:00 to 13:00';

// Settings: rollout.
$string['rolloutheading'] = 'Invitation rollouts (issue 6)';
$string['pilotsize'] = 'Default pilot size';
$string['pilotsize_desc'] = 'Learners invited before the approval gate.';
$string['batchsize'] = 'Default batch size';
$string['batchsize_desc'] = 'Learners invited per batch after approval.';
$string['batchinterval'] = 'Time between batches';
$string['batchinterval_desc'] = 'Minimum time between two batches, so problems show up before the next one goes out.';
$string['followupafter'] = 'Follow-up after';
$string['followupafter_desc'] = 'Invited learners who have not signed in after this long appear in the follow-up list.';
$string['invitationsubject'] = 'Invitation: subject';
$string['invitationbody'] = 'Invitation: message';
$string['invitationsubject_default'] = 'You are invited to {coursename} on {sitename}';
$string['invitationbody_default'] = 'Hello {firstname},

you are invited to the course {coursename} on {sitename}.

How to sign in: {signinmethod}
Sign-in page: {loginurl}
Your course: {courseurl}

Need help? {helpdeskurl} (help desk: {deskhours}).';

// Settings: certificates.
$string['certheading'] = 'Certificates (issue 2)';
$string['requiredfields'] = 'Fields a certificate needs';
$string['requiredfields_desc'] = 'One per line: a user field (firstname, lastname, idnumber, city, ...) or profile_field_ followed by a custom profile field short name. Learners who completed a course but miss any of these are listed.';

// Settings: SCORM.
$string['scormheading'] = 'SCORM (issue 7)';
$string['scormsafeforcenewattempt'] = 'Safe "Force new attempt" value';
$string['scormsafeforcenewattempt_desc'] = 'The value the SCORM fix applies.';
$string['scormsafewhatgrade'] = 'Safe "Grading method for attempts" value';
$string['scormsafewhatgrade_desc'] = 'The value the SCORM fix applies.';
