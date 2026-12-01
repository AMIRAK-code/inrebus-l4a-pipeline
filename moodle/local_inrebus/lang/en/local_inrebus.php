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
$string['siteprofile'] = 'Site';
$string['siteprofile_desc'] = 'Which site this is. The plugin serves two sites: L4ALL (help desk, certificates, course welcome email) and Dussmann (login email, invitation rollout, Inaz, SCORM completion). Choose the site to hide the checks, pages and settings that belong to the other one. "Both" shows everything.';
$string['siteprofile_all'] = 'Both (show everything)';
$string['siteprofile_l4a'] = 'L4ALL';
$string['siteprofile_dussmann'] = 'Dussmann';
$string['notusedonthissite'] = 'This is not used on this site. Change the Site setting to see it.';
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

// Settings: Brevo.
$string['brevoheading'] = 'Brevo (SMTP sender)';
$string['brevoheading_desc'] = 'Moodle sends through Brevo once Site administration > Server > Email > Outgoing mail configuration points to smtp-relay.brevo.com:587 with TLS and the Brevo SMTP login and key. These settings add delivery tracking and checks on top.';
$string['brevoapikey'] = 'Brevo API key';
$string['brevoapikey_desc'] = 'Used only to read the sender domain status and delivery events. Create a dedicated key in Brevo (SMTP & API > API keys). Never shown in logs.';
$string['brevosenderdomain'] = 'Sender domain';
$string['brevosenderdomain_desc'] = 'The domain of the no-reply address, which must be authenticated in Brevo (SPF and DKIM), for example example.org.';
$string['brevowebhooktoken'] = 'Webhook token';
$string['brevowebhooktoken_desc'] = 'A long random secret. In Brevo, add a transactional webhook to /local/inrebus/brevo_webhook.php?token=<this value> for delivered, bounce, blocked, invalid and deferred events. Leave empty to rely on the hourly API sync.';

// Settings: Dussmann / Inaz.
$string['inazheading'] = 'Dussmann and Inaz';
$string['placeholderpatterns'] = 'Placeholder address patterns';
$string['placeholderpatterns_desc'] = 'One per line. An address containing any of these (case-insensitive) is treated as a placeholder, not a real mailbox, and is never switched back on for email.';
$string['externalauths'] = 'External sign-in methods';
$string['externalauths_desc'] = 'One auth value per line (the user table auth field) for accounts that sign in through an external system such as Inaz. These never receive password emails.';
$string['inaztaskclass'] = 'Inaz import task';
$string['inaztaskclass_desc'] = 'Class name of the scheduled task that runs the daily Inaz enrolment import (for example \\local_xyz\\task\\daily_job). Leave empty if it runs from system cron instead.';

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

// Module: brevo.
$string['brevo_andmore'] = 'and {$a} more';
$string['brevo_apikey_notset'] = 'not configured';
$string['brevo_apikey_set'] = 'configured';
$string['brevo_count'] = 'Events';
$string['brevo_email'] = 'Address';
$string['brevo_error_api'] = 'Brevo API: {$a}';
$string['brevo_error_auth'] = 'The API key was refused (HTTP {$a}).';
$string['brevo_error_badjson'] = 'The API answer was not valid JSON.';
$string['brevo_error_http'] = 'The API answered with HTTP {$a}.';
$string['brevo_error_network'] = 'The Brevo API could not be reached.';
$string['brevo_error_nokey'] = 'No Brevo API key is configured.';
$string['brevo_error_ratelimit'] = 'Too many requests (HTTP 429).';
$string['brevo_error_timeout'] = 'The request timed out.';
$string['brevo_event'] = 'Event';
$string['brevo_events_bad'] = '{$a->bad} emails could not be delivered (bounced, blocked, invalid or spam) in the last {$a->days} days.';
$string['brevo_events_none'] = 'No Brevo delivery events in the last {$a} days.';
$string['brevo_events_notconfigured'] = 'No delivery events yet and Brevo tracking is not set up. Add the API key (hourly sync) and/or the webhook token and URL in the plugin settings.';
$string['brevo_events_ok'] = 'Brevo reported only successful deliveries in the last {$a} days.';
$string['brevo_events_soft'] = '{$a->soft} temporary delivery problems (soft bounces or deferrals) in the last {$a->days} days.';
$string['brevo_fix_syncnow'] = 'Sync events now';
$string['brevo_fix_syncnow_desc'] = 'Reads the delivery events of the last 24 hours from the Brevo API and stores the new ones.';
$string['brevo_fix_syncnow_dry'] = 'Would read the delivery events of the last 24 hours from the Brevo API (up to 10 pages) and store the new ones.';
$string['brevo_fix_testsend'] = 'Send a test email';
$string['brevo_fix_testsend_desc'] = 'Sends one test email to you (or to the main administrator when run from cron or the command line) through the configured mail server.';
$string['brevo_notset'] = '(not set)';
$string['brevo_reason'] = 'Reason';
$string['brevo_setting'] = 'Setting';
$string['brevo_smtp_apifailed'] = 'The Brevo API could not be reached: {$a}';
$string['brevo_smtp_badport'] = 'Use port 587 (TLS), 465 (SSL) or 2525 with smtp-relay.brevo.com.';
$string['brevo_smtp_check'] = 'Brevo SMTP needs attention: {$a}';
$string['brevo_smtp_domainmismatch'] = 'The no-reply domain ({$a->noreply}) differs from the configured sender domain ({$a->sender}).';
$string['brevo_smtp_domainnotauth'] = 'The no-reply domain {$a} is not authenticated in Brevo (SPF and DKIM): mail will be rejected or marked as spam.';
$string['brevo_smtp_domainunknown'] = 'The no-reply domain {$a} is not a sender domain in Brevo: mail will be rejected or marked as spam.';
$string['brevo_smtp_nohosts'] = 'Brevo settings exist but Moodle still sends without an SMTP server. Set the SMTP hosts to smtp-relay.brevo.com:587.';
$string['brevo_smtp_nonoreply'] = 'The no-reply address has no valid domain.';
$string['brevo_smtp_nosecure'] = 'SMTP security is empty: Brevo requires TLS or SSL, so mail will be refused.';
$string['brevo_smtp_nosenderdomain'] = 'The sender domain setting of this plugin is empty. Set it to the domain of the no-reply address.';
$string['brevo_smtp_nothing'] = 'Outgoing mail is not configured yet. Brevo will be set up as the SMTP sender (smtp-relay.brevo.com, port 587, TLS).';
$string['brevo_smtp_notyet'] = 'Brevo is not the SMTP sender yet: Moodle is still sending through {$a}.';
$string['brevo_smtp_ok'] = 'Moodle sends through Brevo and {$a} is authenticated in Brevo.';
$string['brevo_smtp_ok_unverified'] = 'Moodle sends through Brevo from {$a} (domain authentication not verified).';
$string['brevo_smtp_problem'] = 'Brevo SMTP problem: {$a}';
$string['brevo_task_failed'] = 'Brevo sync failed: {$a}';
$string['brevo_task_notconfigured'] = 'Brevo API key not set: nothing to sync.';
$string['brevo_task_result'] = 'Brevo events: {$a->fetched} read, {$a->stored} new, {$a->pages} pages.';
$string['brevo_testsend_body'] = 'This is a test email from {$a->site}, sent at {$a->time}. If you can read it, outgoing mail works.';
$string['brevo_testsend_dry'] = 'Would send one test email to {$a->name} ({$a->email}).';
$string['brevo_testsend_emailstop'] = 'Email is disabled for {$a->name} ({$a->email}), so no test email was sent.';
$string['brevo_testsend_failed'] = 'The test email to {$a->name} ({$a->email}) could not be sent.';
$string['brevo_testsend_ok'] = 'Test email handed to the mail server for {$a->name} ({$a->email}). Check the inbox.';
$string['brevo_testsend_subject'] = '{$a}: Brevo test email';
$string['brevo_testsend_who'] = '{$a->name} <{$a->email}>';
$string['brevo_time'] = 'Time';
$string['brevo_user'] = 'User';
$string['brevo_value'] = 'Value';
$string['checkbrevo_events'] = 'Brevo delivery events (last 7 days)';
$string['checkbrevo_smtp'] = 'Brevo SMTP sender';
$string['task_sync_brevo_events'] = 'Sync Brevo delivery events';

// Module: certs.
$string['certs_allcourses'] = 'All courses';
$string['certs_col_completed'] = 'Completed on';
$string['certs_col_course'] = 'Course';
$string['certs_col_email'] = 'Email';
$string['certs_col_fullname'] = 'Full name';
$string['certs_col_missing'] = 'Missing details';
$string['certs_col_userid'] = 'User id';
$string['certs_col_username'] = 'Username';
$string['certs_configerrors'] = 'The "Fields a certificate needs" setting contains entries that cannot be used:';
$string['certs_desk_deskhours'] = 'Help-desk hours';
$string['certs_desk_helpdeskurl'] = 'Help-desk page in emails';
$string['certs_desk_noemail'] = 'The site support email is not set';
$string['certs_desk_notset'] = 'not set';
$string['certs_desk_nourl'] = 'No help-desk page is set: emails cannot tell learners where to ask for help';
$string['certs_desk_sameasnoreply'] = 'The support email {$a} is also the no-reply address, so replies and system mail share one inbox';
$string['certs_desk_summary_ok'] = 'Help-desk contact details are set';
$string['certs_desk_supportemail'] = 'Support email';
$string['certs_desk_supportpage'] = 'Support page';
$string['certs_download'] = 'Download {$a}';
$string['certs_field_address'] = 'Address';
$string['certs_field_city'] = 'City';
$string['certs_field_country'] = 'Country';
$string['certs_field_department'] = 'Department';
$string['certs_field_email'] = 'Email address';
$string['certs_field_firstname'] = 'First name';
$string['certs_field_idnumber'] = 'ID number';
$string['certs_field_institution'] = 'Institution';
$string['certs_field_lastname'] = 'Last name';
$string['certs_field_phone1'] = 'Phone';
$string['certs_field_phone2'] = 'Mobile phone';
$string['certs_fix_alreadyset'] = 'The help-desk page is already set to {$a}; nothing to change.';
$string['certs_fix_didset'] = 'The help-desk page is now {$a}.';
$string['certs_fix_nosupportpage'] = 'The site support page is not set or is not a valid URL, so there is nothing to copy.';
$string['certs_fix_usesupportpage'] = 'Use the support page';
$string['certs_fix_usesupportpage_desc'] = 'Copies the site support page into the help-desk page setting, which is empty.';
$string['certs_fix_wouldset'] = 'Would set the help-desk page to {$a}.';
$string['certs_intro'] = 'Certificates fail when a learner is missing details. FOS and the clients can complete them in a spreadsheet; an administrator then loads the spreadsheet with Upload users and regenerates the certificates.';
$string['certs_more'] = 'and {$a} more';
$string['certs_nofields'] = 'No fields are required yet. Set "Fields a certificate needs" in the plugin settings.';
$string['certs_nogaps'] = 'No learner with a completed course is missing certificate details.';
$string['certs_openreport'] = 'Open the certificate gap report';
$string['certs_step1'] = 'Download the list below as Excel or CSV and send it to FOS or the client.';
$string['certs_step2'] = 'They fill in the empty columns, whose headings are the field names Upload users understands, and leave the other columns as they are.';
$string['certs_step3'] = 'Delete every column except username and the columns headed with field names, save the file as CSV and load it with Upload users: Upload type "Update existing users only", Existing user details "Fill in missing from file and defaults", Default values left empty.';
$string['certs_step4'] = 'Regenerate the certificates and reload this page: the learners disappear from the list once their details are complete.';
$string['certs_summary_error'] = '{$a} required certificate field(s) do not exist';
$string['certs_summary_gaps'] = '{$a->learners} learner(s) completed a course but miss certificate details, in {$a->courses} course(s)';
$string['certs_summary_none'] = 'No required certificate fields are configured';
$string['certs_summary_ok'] = 'Every learner who completed a course has the details a certificate needs';
$string['certs_total'] = '{$a} row(s) with missing details.';
$string['certs_unknownfield'] = 'The required field "{$a}" is not a supported user field and no custom profile field has that short name.';
$string['certs_uploadlink'] = 'Open Upload users';
$string['checkcertificate_gaps'] = 'Certificate details';
$string['checksupport_contact'] = 'Help-desk contact';

// Module: dussmann.
$string['checkemail_disabled'] = 'Users with email switched off';
$string['checkinaz_sync'] = 'Inaz enrolment import task';
$string['checkplaceholder_emails'] = 'Placeholder email addresses';
$string['checksmtp_reachable'] = 'Outgoing mail server is reachable';
$string['dussmann_emaildisabled_help'] = 'Moodle sends no email to a user whose email is switched off (emailstop). Switching it back on is done by a rollout in the mode "Re-enable email": a pilot, then a gate decided by HR and IT, then batches, and it can be reverted. Users with a placeholder address stay off.';
$string['dussmann_emaildisabled_ok'] = 'No active user with a real address has email switched off. ({$a->placeholder} active users with a placeholder address are off, as they should be.)';
$string['dussmann_emaildisabled_placeholder'] = 'Placeholder address, email off';
$string['dussmann_emaildisabled_real'] = 'Real address, email off';
$string['dussmann_emaildisabled_rolloutlink'] = 'Open the rollouts';
$string['dussmann_emaildisabled_warning'] = '{$a->real} active users with a real address have their email switched off, so they receive nothing. ({$a->placeholder} more have a placeholder address and should stay off.)';
$string['dussmann_inaz_disabled'] = 'The Inaz import task {$a} is disabled, so the daily import does not run from cron.';
$string['dussmann_inaz_faildelay'] = 'Fail delay: {$a} seconds';
$string['dussmann_inaz_failing'] = 'The Inaz import task {$a->task} ran on {$a->time} but is failing and being delayed. Check the cron log.';
$string['dussmann_inaz_lastrun'] = 'Last run: {$a}';
$string['dussmann_inaz_missing'] = 'The Inaz import task {$a} is not a scheduled task in this site. Check the class name, or whether the plugin that provides it is installed.';
$string['dussmann_inaz_neverran'] = 'The Inaz import task {$a->task} has never run.';
$string['dussmann_inaz_notset'] = 'The Inaz import task is not set. If the import runs from system cron (not from Moodle scheduled tasks) it cannot be watched here.';
$string['dussmann_inaz_notset_help'] = 'Sites with the Dussmann Inaz tables are watched through the erp_file_log table instead; this site has none. To watch the import here, enter the class name of its scheduled task in the plugin setting Inaz import task, for example \\local_xyz\\task\\daily_job. The class name is shown on Site administration > Server > Tasks > Scheduled tasks.';
$string['dussmann_inaz_ok'] = 'The Inaz import task {$a->task} ran on {$a->time}.';
$string['dussmann_inaz_schedule'] = 'Schedule (minute hour day month weekday): {$a}';
$string['dussmann_inaz_stale'] = 'The Inaz import task {$a->task} last ran on {$a->time}, more than 26 hours ago. New learners are not being enrolled.';
$string['dussmann_placeholder_domain'] = 'Domain';
$string['dussmann_placeholder_explain'] = 'These addresses can never receive email. HR or Inaz must supply real addresses before these users can be reached. Only counts are shown, no addresses.';
$string['dussmann_placeholder_nopatterns'] = 'No placeholder patterns are set (plugin setting Placeholder address patterns), so placeholder addresses are not looked for. Add the text that fake addresses contain, one per line.';
$string['dussmann_placeholder_ok'] = 'No active user has a placeholder email address ({$a->suspended} suspended users do).';
$string['dussmann_placeholder_users'] = 'Users';
$string['dussmann_placeholder_warning'] = '{$a->active} active and {$a->suspended} suspended users have a placeholder email address and can never receive email.';
$string['dussmann_smtp_error'] = 'This server cannot connect to {$a} of its mail host(s), so no email can leave.';
$string['dussmann_smtp_failed'] = 'Failed: {$a->errstr} ({$a->errno})';
$string['dussmann_smtp_host'] = 'Host';
$string['dussmann_smtp_none'] = 'No SMTP host is set, so Moodle sends with PHP mail() and the connection cannot be tested here.';
$string['dussmann_smtp_ok'] = 'This server can reach its {$a} mail host(s).';
$string['dussmann_smtp_outcome'] = 'Connection';
$string['dussmann_smtp_port'] = 'Port';
$string['dussmann_smtp_reachable'] = 'Reachable';
$string['dussmann_smtp_skipped'] = 'and {$a} more host(s) that were not tested.';
$string['dussmann_smtp_unreachable_help'] = '"Network is unreachable (101)" means the network or firewall of this server blocks outbound mail. IT must open the SMTP port to the mail host (587 for Brevo) or fix the routing, including IPv6 if the host name resolves to an IPv6 address the server cannot reach. Changing Moodle settings does not help until the connection works. Only a connection is opened and closed again: no login and no email is sent.';

// Module: mail.
$string['checkbounce_threshold'] = 'Users blocked by the bounce threshold';
$string['checkemail_diversion'] = 'Email diversion matches the site type';
$string['checkemail_failures'] = 'Failed emails (last 14 days)';
$string['checkpassword_emails_pending'] = 'New accounts waiting for their password email';
$string['checkrecipient_domains'] = 'Learner email addresses and domains';
$string['checksignin_methods'] = 'Sign-in methods (manual and external)';
$string['checksmtp_config'] = 'Mail server login and no-reply address';
$string['mail_activeusers'] = 'Active users';
$string['mail_andmore'] = 'and {$a} more';
$string['mail_attempts'] = 'Retries';
$string['mail_auth'] = 'Sign-in method';
$string['mail_authenabled'] = 'Enabled';
$string['mail_bounce_help'] = 'Correct the email address first, then reset the bounce count so Moodle emails the user again.';
$string['mail_bounce_none'] = 'No user is over the bounce threshold.';
$string['mail_bounce_off'] = 'Bounce handling is not enabled on this site.';
$string['mail_bounce_some'] = '{$a} users are over the bounce threshold: Moodle does not email them.';
$string['mail_bounces'] = 'Bounces';
$string['mail_count'] = 'Emails';
$string['mail_created'] = 'Created';
$string['mail_diversion_blockedonproduction'] = 'This production site has $CFG->noemailever set: Moodle sends no email at all.';
$string['mail_diversion_blockedonproduction_help'] = 'Remove $CFG->noemailever from config.php, or set this site to development under the plugin settings if it is a test copy. Until then every email counts as sent but nothing is delivered.';
$string['mail_diversion_except'] = 'Email is diverted, but addresses matching these exceptions are emailed for real: {$a}';
$string['mail_diversion_except_help'] = 'Check "Divert all emails exceptions" under Site administration > Server > Email > Outgoing mail configuration (or divertallemailsexcept in config.php).';
$string['mail_diversion_exceptdomains'] = 'Email is diverted, but known learner domains match the exceptions and are emailed for real: {$a}';
$string['mail_diversion_missing'] = 'This development site neither diverts nor blocks email. It can email real learners.';
$string['mail_diversion_missing_help'] = 'Set "Divert all emails" to a test mailbox under Site administration > Server > Email > Outgoing mail configuration (or divertallemailsto in config.php), or set $CFG->noemailever = true in config.php.';
$string['mail_diversion_ok'] = 'Email diversion matches the site type.';
$string['mail_diversion_onproduction'] = 'This production site diverts email to {$a}. Learners whose address matches no exception receive nothing.';
$string['mail_diversion_onproduction_help'] = 'Clear "Divert all emails" under Site administration > Server > Email > Outgoing mail configuration (or remove divertallemailsto from config.php if it is set there), or set this site to development under the plugin settings if it is a test copy.';
$string['mail_domain'] = 'Domain';
$string['mail_domains_invalid'] = '{$a} active users have an email address that is not valid.';
$string['mail_domains_invalidhelp'] = 'Emails to these users cannot be sent. Correct the addresses in the user profiles or in the import file.';
$string['mail_domains_noknown'] = 'No known learner email domains are set, so typos cannot be detected. Add them in the plugin settings.';
$string['mail_domains_ok'] = 'All addresses are valid and no domain looks like a typo ({$a} domains).';
$string['mail_domains_suspicious'] = '{$a} email domains look like a typo of a known domain.';
$string['mail_emailrow'] = 'Email record {$a}';
$string['mail_error_nobody'] = 'The email carried a token and its text was not kept, so it was not resent. The user can request a new one.';
$string['mail_error_notsent'] = 'Moodle did not send the email (no valid address, or the user is blocked by the bounce threshold).';
$string['mail_error_passwordnotpending'] = 'The new-account password email failed and the account no longer waits for one, so it was not resent. Send the user a password reset.';
$string['mail_error_recipientgone'] = 'The user is deleted, suspended or cannot sign in, so the email was not retried.';
$string['mail_errorclass'] = 'Kind of error';
$string['mail_errorclass_permanent'] = 'Permanent (the address or server rejected it)';
$string['mail_errorclass_temporary'] = 'Temporary (limit, timeout or try again later)';
$string['mail_errorclass_unknown'] = 'Unknown';
$string['mail_errorinfo'] = 'Error';
$string['mail_failures_failed'] = '{$a->failed} emails failed and will be retried (last {$a->days} days).';
$string['mail_failures_gaveup'] = '{$a->gaveup} emails were given up and {$a->failed} are still waiting for a retry (last {$a->days} days).';
$string['mail_failures_limit'] = '{$a} errors look temporary (limit, timeout or try again later). This is typical of the mail provider sending limit: retry in smaller batches, or ask the provider to raise the limit.';
$string['mail_failures_none'] = 'No failed emails in the last {$a} days.';
$string['mail_fix_resend'] = 'Resend password emails';
$string['mail_fix_resend_desc'] = 'Creates a new password and emails it to the waiting users, a limited number per run. The old password stops working. Passwords are never stored or shown.';
$string['mail_fix_resend_done'] = 'Password emails sent: {$a->sent} of {$a->total}.';
$string['mail_fix_resend_dry'] = 'Password emails would be sent to {$a} users.';
$string['mail_fix_resend_noemail'] = 'skipped, the user has no email address';
$string['mail_fix_resend_none'] = 'No new account is waiting for its password email.';
$string['mail_fix_resetbounces'] = 'Reset bounce counts';
$string['mail_fix_resetbounces_desc'] = 'Resets the bounce count of the listed users, a limited number per run. Use it after the address is corrected; if the address is still wrong, the count rises again.';
$string['mail_fix_resetbounces_done'] = 'The bounce count of {$a} users was reset.';
$string['mail_fix_resetbounces_dry'] = 'The bounce count of {$a} users would be reset.';
$string['mail_fix_retrygaveup'] = 'Retry given-up emails with temporary errors';
$string['mail_fix_retrygaveup_desc'] = 'Puts emails that were given up because of a temporary error (such as the sending limit) back in the retry queue, a limited number per run. The retry task then sends them.';
$string['mail_fix_retrygaveup_done'] = '{$a} given-up emails are back in the retry queue.';
$string['mail_fix_retrygaveup_dry'] = '{$a} given-up emails would go back in the retry queue.';
$string['mail_fix_retrygaveup_none'] = 'No given-up email has a temporary error.';
$string['mail_fix_retrynow'] = 'Retry failed emails now';
$string['mail_fix_retrynow_desc'] = 'Retries the failed emails that are due, a limited number per run.';
$string['mail_fix_retrynow_dry'] = '{$a} emails would be retried.';
$string['mail_fix_usenoreply'] = 'Use a no-reply address';
$string['mail_fix_usenoreply_desc'] = 'Changes the no-reply address from the shared mailbox to noreply@ on the same domain. Check with your mail provider that it accepts that sender before confirming. Change it back under Site administration > Server > Email > Outgoing mail configuration.';
$string['mail_fix_usenoreply_done'] = 'The no-reply address changed from {$a->old} to {$a->new}.';
$string['mail_fix_usenoreply_dry'] = 'The no-reply address would change from {$a->old} to {$a->new}.';
$string['mail_fix_usenoreply_forced'] = 'The no-reply address is set in config.php; change it there.';
$string['mail_fix_usenoreply_invalid'] = 'Cannot build a no-reply address from {$a}.';
$string['mail_fix_usenoreply_nothing'] = 'The no-reply address is not a shared mailbox, nothing to change.';
$string['mail_fullname'] = 'Name';
$string['mail_kind'] = 'Kind';
$string['mail_learners'] = 'Learners';
$string['mail_nearestdomain'] = 'Looks like';
$string['mail_neversignedin'] = 'Never signed in';
$string['mail_notsent'] = 'not sent, see the failed emails check';
$string['mail_notset'] = '(not set)';
$string['mail_password_cron'] = 'Passwords are emailed by the scheduled task "Create passwords for new users", so cron must be running. If cron runs, the emails are failing: see the failed emails check.';
$string['mail_password_none'] = 'No new account is waiting for its password email.';
$string['mail_password_old'] = '{$a->count} new accounts are waiting for their password email, {$a->old} for more than a day.';
$string['mail_password_some'] = '{$a} new accounts are waiting for their password email.';
$string['mail_sent'] = 'sent';
$string['mail_setting'] = 'Setting';
$string['mail_signin_external'] = 'External sign-in (no password email)';
$string['mail_signin_externallist'] = 'External sign-in methods set in the plugin settings: {$a}.';
$string['mail_signin_info'] = '{$a->external} active users sign in through an external system, {$a->manual} with a Moodle manual account ({$a->waiting} still waiting for their password email, {$a->never} never signed in).';
$string['mail_signin_kind'] = 'Kind';
$string['mail_signin_manual'] = 'Moodle manual account (password email)';
$string['mail_signin_manual_pending'] = 'You will receive a separate email with a temporary password. Then sign in at {$a->loginurl} with the username {$a->username} and choose a new password when asked.';
$string['mail_signin_oauth2'] = 'Sign in on the sign-in page ({$a->loginurl}) with the same username and password you use for your company portal.';
$string['mail_signin_password'] = 'Sign in at {$a->loginurl} with the username {$a->username} and your password. If you do not know your password, use the forgotten password link: {$a->forgoturl}';
$string['mail_signin_unlisted'] = '{$a} active users have a sign-in method that is not enabled in Moodle and is not listed as external. This is probably a custom external sign-in such as Inaz: add its auth value to the plugin setting External sign-in methods.';
$string['mail_signin_waiting'] = 'Waiting for the password email';
$string['mail_smtp_nodkim'] = 'No DKIM selector is set. Mail may be marked as spam; ask your mail provider about DKIM.';
$string['mail_smtp_nohosts'] = 'No SMTP server is configured on this production site.';
$string['mail_smtp_ok'] = 'The mail server settings look correct.';
$string['mail_smtp_shared'] = 'Moodle uses a shared human mailbox for sending: {$a}.';
$string['mail_smtp_shared_help'] = 'A shared mailbox (such as the help desk) should not be the no-reply address or the mail server login. Replies and bounces then fill the mailbox people work in, and automated sending can hit the provider limits for that mailbox. Use a separate sending account, and make sure your mail provider allows sending from the no-reply address.';
$string['mail_status'] = 'Status';
$string['mail_status_failed'] = 'Failed';
$string['mail_status_gaveup'] = 'Given up';
$string['mail_task_result'] = 'Emails retried: {$a->sent} sent, {$a->failed} still failing, {$a->gaveup} given up.';
$string['mail_value'] = 'Value';
$string['task_retry_emails'] = 'Retry failed emails';

// Module: rollout.
$string['checkrollout_status'] = 'Invitation rollouts (Dussmann)';
$string['checkwelcome_config'] = 'Welcome emails (L4ALL)';
$string['rollout_actions'] = 'Actions';
$string['rollout_andmore'] = 'and {$a} more';
$string['rollout_approve'] = 'Approve gate';
$string['rollout_approved'] = 'The gate was approved. Batches are sent by the scheduled task, one interval apart.';
$string['rollout_back'] = 'Back to the rollouts';
$string['rollout_batchsize'] = 'Batch size';
$string['rollout_batchsize_help'] = 'How many learners are invited per batch after the gate is approved. Batches are one interval apart (see the plugin settings).';
$string['rollout_cohort'] = 'Cohort';
$string['rollout_cohort_help'] = 'The learners to invite (or to switch email back on). Invite mode skips members who are suspended, have no valid email or are not actively enrolled in the course. Re-enable mode takes active members with a real address whose email is switched off; the course is only context there.';
$string['rollout_col_category'] = 'Category';
$string['rollout_col_email'] = 'Email';
$string['rollout_col_error'] = 'Error';
$string['rollout_col_firstname'] = 'First name';
$string['rollout_col_lastname'] = 'Last name';
$string['rollout_col_timesent'] = 'Invited on';
$string['rollout_col_username'] = 'Username';
$string['rollout_confirm_approve'] = 'Approve the gate of {$a}?';
$string['rollout_confirm_reject'] = 'Reject the gate of {$a}?';
$string['rollout_confirm_revert'] = 'Revert the rollout {$a}?';
$string['rollout_confirm_start'] = 'Start the pilot of {$a}?';
$string['rollout_counts'] = 'Invitations';
$string['rollout_countsline'] = 'Queued {$a->queued}, sent {$a->sent}, failed {$a->failed}, skipped {$a->skipped}';
$string['rollout_course'] = 'Course';
$string['rollout_create'] = 'Create rollout';
$string['rollout_created'] = 'The rollout was created. Nothing has been sent yet.';
$string['rollout_do_approve'] = 'Approve and start the batches';
$string['rollout_do_reject'] = 'Reject and stop';
$string['rollout_do_revert'] = 'Revert and stop';
$string['rollout_do_start'] = 'Start the pilot';
$string['rollout_download_csv'] = 'Download as CSV';
$string['rollout_download_excel'] = 'Download as Excel';
$string['rollout_errorcohort'] = 'Choose a cohort.';
$string['rollout_errorcourse'] = 'Choose a course.';
$string['rollout_errormode'] = 'Choose a mode.';
$string['rollout_errorname'] = 'Enter a name.';
$string['rollout_errorsize'] = 'The size must be at least 1.';
$string['rollout_fixdisablecore'] = 'Turn off the core welcome email';
$string['rollout_fixdisablecore_desc'] = 'Switches off the manual-enrolment welcome email on the listed courses only, so learners receive just the INREBUS welcome email.';
$string['rollout_fixdisablecore_done'] = 'Turned off the core welcome email on {$a} enrolment instance(s).';
$string['rollout_fixdisablecore_dry'] = 'Would turn off the core welcome email on {$a} enrolment instance(s).';
$string['rollout_fixinstanceline'] = 'Course {$a->course}: manual enrolment instance {$a->id}';
$string['rollout_fixnothing'] = 'Nothing to change.';
$string['rollout_fixretry'] = 'Resend failed invitations';
$string['rollout_fixretry_desc'] = 'Sends again the invitations that failed and are no longer retried automatically, up to the retry limit per run.';
$string['rollout_fixretry_done'] = 'Resent invitations: {$a->sent} delivered, {$a->failed} failed again.';
$string['rollout_fixretry_dry'] = 'Would resend {$a} invitation(s).';
$string['rollout_fixretryline'] = '{$a->username} ({$a->rollout})';
$string['rollout_fixwelcomeoff'] = 'INREBUS welcome emails are off. Turn them on first, or learners would get no welcome email at all.';
$string['rollout_followup'] = 'Follow-up list';
$string['rollout_followup_addressproblem'] = 'Address problem';
$string['rollout_followup_addressproblem_desc'] = 'The mail server permanently refused the address. Please check it with the learner.';
$string['rollout_followup_delayed'] = 'Delayed';
$string['rollout_followup_delayed_desc'] = 'Sending failed for a temporary reason and is being retried. The address is not necessarily wrong.';
$string['rollout_followup_intro'] = 'Learners invited at least the follow-up time ago who still need attention. Learners who have signed in are not listed. A delayed email is not a wrong address.';
$string['rollout_followup_none'] = 'No learner needs a follow-up.';
$string['rollout_followup_notdelivered'] = 'Not delivered';
$string['rollout_followup_notdelivered_desc'] = 'Sending kept failing and was given up without a sign that the address is wrong. Ask IT to look at it.';
$string['rollout_followup_notsignedin'] = 'Has not signed in';
$string['rollout_followup_notsignedin_desc'] = 'The invitation was delivered but the learner has not signed in yet.';
$string['rollout_followup_title'] = 'Follow-up list: {$a}';
$string['rollout_gate'] = 'Gate decision';
$string['rollout_gateline'] = 'Recorded by {$a->user}, {$a->time}';
$string['rollout_gatemessage_body'] = 'The pilot of the rollout {$a->name} has been sent ({$a->sent} delivered, {$a->failed} failed). HR and IT need to decide whether the batches may start.';
$string['rollout_gatemessage_link'] = 'Open the rollout';
$string['rollout_gatemessage_subject'] = 'Pilot of {$a->name} is waiting for approval';
$string['rollout_gatenotice'] = 'The gate is a decision by HR and IT together. Approve only after both have looked at the pilot results. Nothing goes beyond the pilot until the gate is approved, and a rejected rollout never sends anything again.';
$string['rollout_mode'] = 'Mode';
$string['rollout_mode_help'] = 'Invite: each learner receives the invitation email. Re-enable email: no email is sent; each learner whose email is switched off (emailstop) is switched back on, so the emails Moodle sends from then on can reach them. Placeholder addresses are never switched on. A re-enable rollout can be reverted. Both modes use the same pilot, gate and batches.';
$string['rollout_mode_invite'] = 'Invite (send an invitation email)';
$string['rollout_mode_reenable'] = 'Re-enable email (no email sent)';
$string['rollout_name'] = 'Name';
$string['rollout_new'] = 'New rollout';
$string['rollout_none'] = 'There are no rollouts yet.';
$string['rollout_notawaiting'] = 'This rollout is not waiting at the gate.';
$string['rollout_notdraft'] = 'Only a draft rollout can start its pilot.';
$string['rollout_note'] = 'Decision note';
$string['rollout_notehelp'] = 'Record who from HR and who from IT agreed, and what they looked at.';
$string['rollout_notemissing'] = 'Enter a decision note.';
$string['rollout_notreenable'] = 'Only a re-enable rollout can be reverted.';
$string['rollout_pagetitle'] = 'Invitation rollouts';
$string['rollout_pilotline'] = 'Pilot: {$a->pilotsent} sent, {$a->pilotfailed} failed. Batches: {$a->batchsent} sent.';
$string['rollout_pilotsize'] = 'Pilot size';
$string['rollout_pilotsize_help'] = 'How many learners receive the invitation first, before the gate.';
$string['rollout_pilotstarted'] = 'The pilot was started. Invitations are sent by the scheduled task.';
$string['rollout_reject'] = 'Reject gate';
$string['rollout_rejected'] = 'The gate was rejected. Nothing more will be sent.';
$string['rollout_revert'] = 'Revert';
$string['rollout_reverted'] = 'The rollout was reverted: email was switched off again for {$a} learner(s).';
$string['rollout_revertwarning'] = 'This puts the email setting (emailstop) back to what it was before for every learner this rollout switched on, unless the learner changed it since. If the rollout is still running it is stopped and nothing more is switched on.';
$string['rollout_startwarning'] = 'This sends the invitation email to the first {$a} eligible learners now. Nothing else is sent until HR and IT approve the gate.';
$string['rollout_startwarning_reenable'] = 'This switches email back on for the first {$a} eligible learners now. No email is sent. Nothing else is switched on until HR and IT approve the gate.';
$string['rollout_status'] = 'Status';
$string['rollout_status_approved'] = 'Approved, sending batches';
$string['rollout_status_awaitinggate'] = 'Waiting for the HR and IT decision';
$string['rollout_status_done'] = 'Done';
$string['rollout_status_draft'] = 'Draft';
$string['rollout_status_pilot'] = 'Pilot running';
$string['rollout_status_rejected'] = 'Rejected';
$string['rollout_statusfailures'] = '{$a->name}: {$a->failed} of {$a->total} invitations failed ({$a->percent}%). Check the mail settings before approving more batches.';
$string['rollout_statusfailures_reenable'] = '{$a->name}: {$a->failed} of {$a->total} learners switched on for email have a permanent delivery problem ({$a->percent}%). Check the mail settings before approving more batches.';
$string['rollout_statusgatewaiting'] = '{$a->name} has waited at the gate for {$a->days} days. HR and IT need to decide.';
$string['rollout_statusnone'] = 'No rollout is running.';
$string['rollout_statusrunning'] = '{$a->name} ({$a->mode}): {$a->status}';
$string['rollout_statusrunningcount'] = '{$a} rollout(s) running.';
$string['rollout_welcomedouble'] = 'These listed courses also send the core manual-enrolment welcome email, so learners get two emails: {$a}.';
$string['rollout_welcomemissingcourses'] = 'Welcome emails list courses that do not exist: {$a}.';
$string['rollout_welcomenocourses'] = 'Welcome emails are on but no course is listed, so nobody receives one.';
$string['rollout_welcomenohelpdesk'] = 'No help-desk page is set, so welcome emails cannot tell learners where to ask for help.';
$string['rollout_welcomeoff'] = 'Welcome emails are switched off.';
$string['rollout_welcomeok'] = 'Welcome emails are on for {$a} course(s) and set up correctly.';
$string['task_process_rollouts'] = 'Send rollout pilots and approved batches';

// Module: scorm.
$string['checkscorm_lost_completion'] = 'SCORM finished attempts without completion';
$string['checkscorm_settings'] = 'SCORM attempt and grading settings';
$string['scorm_activity'] = 'Activity';
$string['scorm_andmore'] = 'and {$a} more';
$string['scorm_attempts'] = 'Attempts';
$string['scorm_beststatus'] = 'Best status';
$string['scorm_course'] = 'Course';
$string['scorm_current'] = 'Current values';
$string['scorm_current_values'] = 'Force new attempt: {$a->forcenewattempt}; Attempts grading: {$a->whatgrade}; Attempts allowed: {$a->maxattempt}';
$string['scorm_fix_applysafe'] = 'Apply safe SCORM values';
$string['scorm_fix_applysafe_desc'] = 'For the flagged activities only, set Force new attempt and Attempts grading to the safe values from the plugin settings, then refresh grades and the course cache. Attempt data is never touched.';
$string['scorm_fix_applysafe_done'] = '{$a} SCORM activities were changed and their grades refreshed.';
$string['scorm_fix_applysafe_dry'] = 'Dry run: {$a} SCORM activities would be changed. Nothing was written.';
$string['scorm_fix_applysafe_error'] = '{$a->course} / {$a->activity}: failed ({$a->error})';
$string['scorm_fix_applysafe_line'] = '{$a->course} / {$a->activity}: Force new attempt {$a->oldfn} -> {$a->newfn}, Attempts grading {$a->oldwg} -> {$a->newwg}';
$string['scorm_fix_applysafe_none'] = 'No flagged SCORM activity needs a change.';
$string['scorm_fix_recalculate'] = 'Recalculate completion';
$string['scorm_fix_recalculate_complete'] = 'now complete';
$string['scorm_fix_recalculate_desc'] = 'Re-run the core grade and completion update for the listed learners (up to 50 at a time). Attempt data is never edited.';
$string['scorm_fix_recalculate_done'] = 'Completion was recalculated for {$a->checked} learners; {$a->fixed} are now complete.';
$string['scorm_fix_recalculate_dry'] = 'Dry run: completion would be recalculated for {$a} learners. Nothing was written.';
$string['scorm_fix_recalculate_line'] = '{$a->course} / {$a->activity} / {$a->learner} (userid {$a->userid}), best status {$a->status}, attempts {$a->attempts}';
$string['scorm_fix_recalculate_none'] = 'No learner needs a completion recalculation.';
$string['scorm_fix_recalculate_now'] = '{$a->course} / {$a->activity} / userid {$a->userid}: {$a->result}';
$string['scorm_fix_recalculate_stillopen'] = 'still not complete after recalculation (the completion rules are not met)';
$string['scorm_learner'] = 'Learner';
$string['scorm_lost_error'] = '{$a} learners finished a SCORM attempt but the activity is not marked complete for them.';
$string['scorm_lost_ok'] = 'Every learner who finished a SCORM attempt is marked complete where the activity completion rules say so.';
$string['scorm_reason_always'] = 'Force new attempt is "Always": every reopening starts a blank attempt, an unfinished attempt does not resume and the learner sees no progress (mod/scorm/lib.php scorm_check_mode).';
$string['scorm_reason_average'] = 'Attempts grading is "Average attempts" with several attempts possible: every new attempt is averaged in and can lower the grade (mod/scorm/locallib.php scorm_grade_user).';
$string['scorm_reason_first'] = 'Attempts grading is "First attempt" with several attempts possible: a later finished attempt is ignored for the grade (mod/scorm/locallib.php scorm_grade_user).';
$string['scorm_reason_forcegrade'] = 'A new attempt starts after each finished one while grading uses the first attempt or the average: the blank new attempt lowers or freezes the grade (mod/scorm/locallib.php scorm_grade_user).';
$string['scorm_reason_gradecompletion'] = 'Completion depends on the grade, so a grade that moves backwards can also undo completion.';
$string['scorm_reason_statusmismatch'] = 'Completion requires "{$a->required}" but learners have reported "{$a->reported}" only, which never satisfies the rule (mod/scorm/classes/completion/custom_completion.php). Change the completion rule by hand; this fix does not touch it.';
$string['scorm_settings_ok'] = 'No visible SCORM activity has settings that can send a finished learner back to "not completed". If a package still shows as incomplete after reopening, the cause is the package: it must set cmi.core.lesson_status to completed or passed (SCORM 1.2) or cmi.completion_status to completed (SCORM 2004) before it exits, and must not write "incomplete" over a finished status when it is launched again.';
$string['scorm_settings_warning'] = '{$a} SCORM activities have settings that can make a finished attempt look unfinished or move the grade backwards.';
$string['scorm_status_completed'] = 'Completed';
$string['scorm_status_passed'] = 'Passed';
$string['scorm_unlimited'] = 'unlimited';
$string['scorm_why'] = 'Why it is a risk';

// Module: system.
$string['checkcron_running'] = 'Cron is running';
$string['checktask_failures'] = 'Failing scheduled tasks';
$string['checkwebservice_ready'] = 'Web services ready for the HR import';
$string['privacy:metadata:email'] = 'Emails sent by the plugin and core emails that failed, kept for tracing and retry.';
$string['privacy:metadata:email:body'] = 'The text of the email (not kept for password emails).';
$string['privacy:metadata:email:courseid'] = 'The course the email is about.';
$string['privacy:metadata:email:errorinfo'] = 'The delivery error reported by the mail server.';
$string['privacy:metadata:email:kind'] = 'The kind of email.';
$string['privacy:metadata:email:status'] = 'Whether the email was sent, failed or given up.';
$string['privacy:metadata:email:subject'] = 'The subject of the email.';
$string['privacy:metadata:email:timecreated'] = 'When the email was recorded.';
$string['privacy:metadata:email:userid'] = 'The recipient.';
$string['privacy:metadata:fixlog'] = 'The audit trail of fixes that were run or previewed.';
$string['privacy:metadata:fixlog:affected'] = 'How many records the fix changed.';
$string['privacy:metadata:fixlog:checkid'] = 'The check the fix belongs to.';
$string['privacy:metadata:fixlog:dryrun'] = 'Whether it was a preview.';
$string['privacy:metadata:fixlog:fixid'] = 'The fix that was run.';
$string['privacy:metadata:fixlog:success'] = 'Whether the fix succeeded.';
$string['privacy:metadata:fixlog:timecreated'] = 'When the fix was run.';
$string['privacy:metadata:fixlog:userid'] = 'The user who ran the fix.';
$string['privacy:metadata:rollout'] = 'Invitation rollouts.';
$string['privacy:metadata:rollout:gatedby'] = 'The user who approved or rejected the rollout gate.';
$string['privacy:metadata:rollout:gatenote'] = 'The note left when the gate was approved or rejected.';
$string['privacy:metadata:rollout:name'] = 'The name of the rollout.';
$string['privacy:metadata:rollout:status'] = 'The status of the rollout.';
$string['privacy:metadata:rollout:timegated'] = 'When the gate was decided.';
$string['privacy:metadata:rollout:usermodified'] = 'The user who last changed the rollout.';
$string['privacy:metadata:rolloutuser'] = 'The learners invited by an invitation rollout.';
$string['privacy:metadata:rolloutuser:status'] = 'Whether the invitation was queued, sent, failed or skipped.';
$string['privacy:metadata:rolloutuser:timesent'] = 'When the invitation was sent.';
$string['privacy:metadata:rolloutuser:userid'] = 'The invited learner.';
$string['system_alert_intro'] = '{$a} health checks have turned to error or critical.';
$string['system_alert_line'] = '{$a->name}: {$a->status}. {$a->summary}';
$string['system_alert_link'] = 'Open the health dashboard: {$a}';
$string['system_alert_subject'] = 'Platform health: {$a} checks need attention';
$string['system_and_more'] = 'and {$a} more';
$string['system_area_certs'] = 'Certificates';
$string['system_area_desk'] = 'Help desk';
$string['system_area_mail'] = 'Email delivery';
$string['system_area_rollout'] = 'Invitation rollouts';
$string['system_area_scorm'] = 'SCORM';
$string['system_area_system'] = 'System';
$string['system_area_welcome'] = 'Welcome emails';
$string['system_cli_badfix'] = 'Use --fix=<checkid>/<fixid>.';
$string['system_cli_dryrun'] = 'Dry run (nothing is changed):';
$string['system_cli_failed'] = 'FAILED: {$a}';
$string['system_cli_fixes'] = 'fixes: {$a}';
$string['system_cli_help'] = 'INREBUS health checks and fixes.

Options:
--list             List the checks with their area, issues and fixes.
--check=<id>       Evaluate one check (default: all checks).
--fix=<id>/<fix>   Preview a fix (a dry run).
--run              With --fix: really run the fix.
--json             Machine-readable output.
-h, --help         Print this help.

Exit codes for checks: 0 ok or info, 1 warning or unknown, 2 error, 3 critical.
Exit codes for fixes: 0 success, 2 failure. Exit code 4: wrong usage.

Examples:
php local/inrebus/cli/check.php
php local/inrebus/cli/check.php --check=cron_running --json
php local/inrebus/cli/check.php --fix=task_failures/clearfaildelay --run';
$string['system_cli_issues'] = 'issues: {$a}';
$string['system_cli_needsvalue'] = 'The option --{$a} needs a value.';
$string['system_cli_noadmin'] = 'No administrator account was found to run the fix as.';
$string['system_cli_ok'] = 'OK: {$a}';
$string['system_cli_real'] = 'Real run:';
$string['system_cli_unknowncheck'] = 'Unknown check: {$a}';
$string['system_cli_unknownfix'] = 'Unknown fix: {$a}';
$string['system_cli_unrecognised'] = 'Unrecognised options: {$a}';
$string['system_col_affected'] = 'Affected';
$string['system_col_check'] = 'Check';
$string['system_col_fix'] = 'Fix';
$string['system_col_message'] = 'Message';
$string['system_col_mode'] = 'Mode';
$string['system_col_success'] = 'Success';
$string['system_col_time'] = 'Time';
$string['system_col_who'] = 'Run by';
$string['system_cron_details'] = 'Cron last started {$a->when} ({$a->actual} ago). Expected at least every {$a->expected}.';
$string['system_cron_details_never'] = 'Moodle has no record of a cron run. Cron should run at least every {$a}.';
$string['system_cron_late'] = 'Cron last started {$a->actual} ago. Password emails and all scheduled tasks are delayed.';
$string['system_cron_never'] = 'Cron has never run. Password emails and all scheduled tasks are on hold.';
$string['system_cron_ok'] = 'Cron started {$a->actual} ago.';
$string['system_cron_slow'] = 'Cron last started {$a->actual} ago, later than the expected {$a->expected}.';
$string['system_fix_affected'] = 'Records affected: {$a}';
$string['system_fix_back'] = 'Back to the dashboard';
$string['system_fix_clearfaildelay'] = 'Clear the failure delay';
$string['system_fix_clearfaildelay_adhoc'] = '{$a} failing ad hoc tasks are not changed: use Site administration > Server > Tasks > Ad hoc tasks.';
$string['system_fix_clearfaildelay_desc'] = 'Lets the failing scheduled tasks run again at their next scheduled time instead of waiting out the delay. Fix the cause first, or they will fail again.';
$string['system_fix_clearfaildelay_done'] = 'Cleared the failure delay of {$a} scheduled tasks.';
$string['system_fix_clearfaildelay_dry'] = 'Would clear the failure delay of {$a} scheduled tasks.';
$string['system_fix_clearfaildelay_none'] = 'No scheduled task has a failure delay.';
$string['system_fix_confirm'] = 'Confirm and run';
$string['system_fix_confirmquestion'] = 'Run this fix for real?';
$string['system_fix_preview'] = 'Preview (nothing has been changed yet)';
$string['system_fix_result'] = 'Result';
$string['system_fix_title'] = 'Run a fix';
$string['system_fixlog_heading'] = 'Latest fix runs';
$string['system_fixlog_none'] = 'No fix has been run yet.';
$string['system_issue'] = 'Issue {$a}';
$string['system_issue_s3'] = 'Stage 3 (HR import)';
$string['system_issues'] = 'Reported issues covered:';
$string['system_mode_dryrun'] = 'Dry run';
$string['system_mode_real'] = 'Real run';
$string['system_nochecks'] = 'No checks are available.';
$string['system_privacy_emails'] = 'Emails';
$string['system_privacy_fixes'] = 'Fixes run';
$string['system_privacy_gates'] = 'Rollout gates';
$string['system_privacy_rollouts'] = 'Rollout invitations';
$string['system_risk_confirm'] = 'needs confirmation';
$string['system_risk_safe'] = 'safe';
$string['system_task_faildelay'] = 'Delay after failure';
$string['system_task_name'] = 'Task';
$string['system_task_nextrun'] = 'Next run';
$string['system_task_notloadable'] = 'the task class could not be loaded, skipped';
$string['system_task_type'] = 'Type';
$string['system_task_type_adhoc'] = 'Ad hoc';
$string['system_task_type_scheduled'] = 'Scheduled';
$string['system_tasks_failing'] = '{$a} watched tasks are failing and being delayed.';
$string['system_tasks_none'] = 'No watched task is failing.';
$string['system_who_task'] = 'Scheduled task';
$string['system_ws_enabled'] = 'Web services are enabled.';
$string['system_ws_none'] = 'Web services are not set up. Fine while the HR list is imported by an administrator upload.';
$string['system_ws_norest'] = 'The REST protocol is not enabled (Site administration > Server > Web services > Manage protocols).';
$string['system_ws_noservice'] = 'No enabled external service contains the functions the import tool needs: {$a}.';
$string['system_ws_notenabled'] = 'Web services are not enabled (Site administration > Advanced features).';
$string['system_ws_ok'] = 'Web services are ready for the HR import tool.';
$string['system_ws_partial'] = 'Web services are only partly set up for the HR import tool.';
$string['system_ws_rest'] = 'The REST protocol is enabled.';
$string['system_ws_servicecomplete'] = 'The enabled external service "{$a}" has all six functions the import tool needs.';
$string['system_ws_servicepartial'] = 'The enabled external service "{$a->name}" lacks these functions: {$a->missing}.';
$string['system_ws_tokens'] = 'Tokens for that service: {$a} (token values are never shown).';
$string['task_run_checks'] = 'Run INREBUS health checks';

// Dussmann custom Inaz tables (erp_*, aux_log_task, legacy scorm_scoes_track).
$string['inazokresults'] = 'Inaz import results counted as good';
$string['inazokresults_desc'] = 'The result values of the erp_file_log table that mean the daily Inaz import file succeeded, separated by commas or new lines. Default: OK. Only used where that table exists.';
$string['checkinaz_completion'] = 'Inaz and Moodle course completion';
$string['inaz_completion_absent'] = 'The Inaz completion tables (erp_courses, erp_courses_users) and the legacy SCORM track table do not exist on this site, so there is nothing to compare. This check is only for sites with the Dussmann Inaz integration.';
$string['inaz_completion_legacystale'] = 'The legacy SCORM track table last changed on {$a->old}, but Moodle last wrote SCORM data on {$a->new}. Inaz reporting reads a table Moodle 4.3+ no longer writes, so reports based on it are out of date.';
$string['inaz_completion_legacytimes'] = 'Latest SCORM change: legacy track table {$a->old}; current Moodle SCORM data {$a->new}.';
$string['inaz_completion_mismatch'] = 'In {$a->courses} courses Inaz and Moodle disagree on completion: {$a->inazonly} learners are passed in Inaz without a Moodle course completion, {$a->moodleonly} are complete in Moodle but not passed in Inaz.';
$string['inaz_completion_ok'] = 'Inaz and Moodle agree on course completion for the mapped courses, and the legacy SCORM track table is up to date.';
$string['inaz_coursecode'] = 'Inaz course code';
$string['inaz_fileinfo'] = 'Info';
$string['inaz_filedate'] = 'Date';
$string['inaz_filename'] = 'File';
$string['inaz_fileresult'] = 'Result';
$string['inaz_files_badresult'] = 'The latest Inaz import file ({$a->name}, {$a->date}) ended with the result "{$a->result}", which is not one of the results counted as good.';
$string['inaz_files_ok'] = 'The latest Inaz import file ({$a->name}) arrived on {$a->date} with result "{$a->result}".';
$string['inaz_files_stale'] = 'No Inaz import file was logged in the last 26 hours (latest: {$a}). New learners are not being enrolled.';
$string['inaz_inazonly'] = 'Passed in Inaz, not complete in Moodle';
$string['inaz_lastfiles'] = 'Last import files';
$string['inaz_moodleonly'] = 'Complete in Moodle, not passed in Inaz';
$string['inaz_tasklog'] = 'Last task log messages';
$string['inaz_tasklogmessage'] = 'Message';
$string['inaz_tasklogtask'] = 'Task';
$string['inaz_usergroup'] = 'Inaz users (erp_user_update)';
$string['inaz_usergroup_help'] = 'Inaz users are identified by the erp_user_update table, whatever their auth value, and are not counted again in the auth rows.';
