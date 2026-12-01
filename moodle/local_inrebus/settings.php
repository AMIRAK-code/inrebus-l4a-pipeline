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
 * Admin settings and pages for local_inrebus.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig || has_any_capability(
        ['local/inrebus:view', 'local/inrebus:managerollout', 'local/inrebus:approvegate'], context_system::instance())) {
    $ADMIN->add('localplugins', new admin_category('local_inrebus_category',
        new lang_string('pluginname', 'local_inrebus')));

    $ADMIN->add('local_inrebus_category', new admin_externalpage('local_inrebus_dashboard',
        new lang_string('dashboard', 'local_inrebus'),
        new moodle_url('/local/inrebus/index.php'), 'local/inrebus:view'));

    $ADMIN->add('local_inrebus_category', new admin_externalpage('local_inrebus_rollouts',
        new lang_string('rollouts', 'local_inrebus'),
        new moodle_url('/local/inrebus/rollout.php'), ['local/inrebus:managerollout', 'local/inrebus:approvegate']));

    // Site profile: which site this is, so pages and settings of the other site stay hidden.
    $siteprofile = (string) get_config('local_inrebus', 'siteprofile');
    $showl4a = in_array($siteprofile, ['', 'all', 'l4a'], true);
    $showdussmann = in_array($siteprofile, ['', 'all', 'dussmann'], true);

    if ($showl4a) {
        $ADMIN->add('local_inrebus_category', new admin_externalpage('local_inrebus_certgaps',
            new lang_string('certgaps', 'local_inrebus'),
            new moodle_url('/local/inrebus/certs.php'), 'local/inrebus:view'));
    }

    $settings = new admin_settingpage('local_inrebus_settings', new lang_string('settings', 'local_inrebus'));

    if ($ADMIN->fulltree) {
        // General.
        $settings->add(new admin_setting_heading('local_inrebus/generalheading',
            new lang_string('generalheading', 'local_inrebus'), ''));
        $settings->add(new admin_setting_configselect('local_inrebus/siteprofile',
            new lang_string('siteprofile', 'local_inrebus'),
            new lang_string('siteprofile_desc', 'local_inrebus'),
            'all', [
                'all' => new lang_string('siteprofile_all', 'local_inrebus'),
                'l4a' => new lang_string('siteprofile_l4a', 'local_inrebus'),
                'dussmann' => new lang_string('siteprofile_dussmann', 'local_inrebus'),
            ]));
        $settings->add(new admin_setting_configselect('local_inrebus/environment',
            new lang_string('environment', 'local_inrebus'),
            new lang_string('environment_desc', 'local_inrebus'),
            'production', [
                'production' => new lang_string('environment_production', 'local_inrebus'),
                'development' => new lang_string('environment_development', 'local_inrebus'),
            ]));
        $settings->add(new admin_setting_configcheckbox('local_inrebus/autofix',
            new lang_string('autofix', 'local_inrebus'),
            new lang_string('autofix_desc', 'local_inrebus'), 0));
        $settings->add(new admin_setting_configcheckbox('local_inrebus/notify',
            new lang_string('notify', 'local_inrebus'),
            new lang_string('notify_desc', 'local_inrebus'), 1));

        // Mail (issues 3 and 5).
        $settings->add(new admin_setting_heading('local_inrebus/mailheading',
            new lang_string('mailheading', 'local_inrebus'), ''));
        $settings->add(new admin_setting_configtextarea('local_inrebus/sharedmailboxes',
            new lang_string('sharedmailboxes', 'local_inrebus'),
            new lang_string('sharedmailboxes_desc', 'local_inrebus'), '', PARAM_RAW_TRIMMED));
        $settings->add(new admin_setting_configtextarea('local_inrebus/knowndomains',
            new lang_string('knowndomains', 'local_inrebus'),
            new lang_string('knowndomains_desc', 'local_inrebus'), '', PARAM_RAW_TRIMMED));
        $settings->add(new admin_setting_configduration('local_inrebus/passwordgrace',
            new lang_string('passwordgrace', 'local_inrebus'),
            new lang_string('passwordgrace_desc', 'local_inrebus'), 30 * MINSECS));
        $settings->add(new admin_setting_configtext('local_inrebus/retrymax',
            new lang_string('retrymax', 'local_inrebus'),
            new lang_string('retrymax_desc', 'local_inrebus'), 3, PARAM_INT));
        $settings->add(new admin_setting_configduration('local_inrebus/retrydelay',
            new lang_string('retrydelay', 'local_inrebus'),
            new lang_string('retrydelay_desc', 'local_inrebus'), HOURSECS));
        $settings->add(new admin_setting_configtext('local_inrebus/retrybatch',
            new lang_string('retrybatch', 'local_inrebus'),
            new lang_string('retrybatch_desc', 'local_inrebus'), 50, PARAM_INT));

        // Brevo as the SMTP sender.
        $settings->add(new admin_setting_heading('local_inrebus/brevoheading',
            new lang_string('brevoheading', 'local_inrebus'),
            new lang_string('brevoheading_desc', 'local_inrebus')));
        $settings->add(new admin_setting_configpasswordunmask('local_inrebus/brevoapikey',
            new lang_string('brevoapikey', 'local_inrebus'),
            new lang_string('brevoapikey_desc', 'local_inrebus'), ''));
        $settings->add(new admin_setting_configtext('local_inrebus/brevosenderdomain',
            new lang_string('brevosenderdomain', 'local_inrebus'),
            new lang_string('brevosenderdomain_desc', 'local_inrebus'), '', PARAM_HOST));
        $settings->add(new admin_setting_configpasswordunmask('local_inrebus/brevowebhooktoken',
            new lang_string('brevowebhooktoken', 'local_inrebus'),
            new lang_string('brevowebhooktoken_desc', 'local_inrebus'), ''));

        if ($showdussmann) {
            // Dussmann / Inaz.
            $settings->add(new admin_setting_heading('local_inrebus/inazheading',
                new lang_string('inazheading', 'local_inrebus'), ''));
            $settings->add(new admin_setting_configtextarea('local_inrebus/placeholderpatterns',
                new lang_string('placeholderpatterns', 'local_inrebus'),
                new lang_string('placeholderpatterns_desc', 'local_inrebus'), '', PARAM_RAW_TRIMMED));
            $settings->add(new admin_setting_configtextarea('local_inrebus/externalauths',
                new lang_string('externalauths', 'local_inrebus'),
                new lang_string('externalauths_desc', 'local_inrebus'), '', PARAM_RAW_TRIMMED));
            $settings->add(new admin_setting_configtext('local_inrebus/inaztaskclass',
                new lang_string('inaztaskclass', 'local_inrebus'),
                new lang_string('inaztaskclass_desc', 'local_inrebus'), '', PARAM_RAW_TRIMMED));
            $settings->add(new admin_setting_configtextarea('local_inrebus/inazokresults',
                new lang_string('inazokresults', 'local_inrebus'),
                new lang_string('inazokresults_desc', 'local_inrebus'), 'OK', PARAM_RAW_TRIMMED));
        }

        if ($showl4a) {
            // Welcome emails (issue 4).
            $settings->add(new admin_setting_heading('local_inrebus/welcomeheading',
                new lang_string('welcomeheading', 'local_inrebus'), ''));
            $settings->add(new admin_setting_configcheckbox('local_inrebus/welcomeenabled',
                new lang_string('welcomeenabled', 'local_inrebus'),
                new lang_string('welcomeenabled_desc', 'local_inrebus'), 0));
            $settings->add(new admin_setting_configtext('local_inrebus/welcomecourses',
                new lang_string('welcomecourses', 'local_inrebus'),
                new lang_string('welcomecourses_desc', 'local_inrebus'), '', PARAM_SEQUENCE));
            $settings->add(new admin_setting_configtext('local_inrebus/welcomenewsubject',
                new lang_string('welcomenewsubject', 'local_inrebus'),
                new lang_string('templatevars_desc', 'local_inrebus'),
                new lang_string('welcomenewsubject_default', 'local_inrebus'), PARAM_TEXT));
            $settings->add(new admin_setting_configtextarea('local_inrebus/welcomenewbody',
                new lang_string('welcomenewbody', 'local_inrebus'),
                new lang_string('templatevars_desc', 'local_inrebus'),
                new lang_string('welcomenewbody_default', 'local_inrebus'), PARAM_RAW));
            $settings->add(new admin_setting_configtext('local_inrebus/welcomecoursesubject',
                new lang_string('welcomecoursesubject', 'local_inrebus'),
                new lang_string('templatevars_desc', 'local_inrebus'),
                new lang_string('welcomecoursesubject_default', 'local_inrebus'), PARAM_TEXT));
            $settings->add(new admin_setting_configtextarea('local_inrebus/welcomecoursebody',
                new lang_string('welcomecoursebody', 'local_inrebus'),
                new lang_string('templatevars_desc', 'local_inrebus'),
                new lang_string('welcomecoursebody_default', 'local_inrebus'), PARAM_RAW));

            // Help desk (issue 1).
            $settings->add(new admin_setting_heading('local_inrebus/deskheading',
                new lang_string('deskheading', 'local_inrebus'), ''));
            $settings->add(new admin_setting_configtext('local_inrebus/helpdeskurl',
                new lang_string('helpdeskurl', 'local_inrebus'),
                new lang_string('helpdeskurl_desc', 'local_inrebus'), '', PARAM_URL));
            $settings->add(new admin_setting_configtext('local_inrebus/deskhours',
                new lang_string('deskhours', 'local_inrebus'),
                new lang_string('deskhours_desc', 'local_inrebus'),
                new lang_string('deskhours_default', 'local_inrebus'), PARAM_TEXT));
        }

        // Rollouts (issue 6).
        $settings->add(new admin_setting_heading('local_inrebus/rolloutheading',
            new lang_string('rolloutheading', 'local_inrebus'), ''));
        $settings->add(new admin_setting_configtext('local_inrebus/pilotsize',
            new lang_string('pilotsize', 'local_inrebus'),
            new lang_string('pilotsize_desc', 'local_inrebus'), 20, PARAM_INT));
        $settings->add(new admin_setting_configtext('local_inrebus/batchsize',
            new lang_string('batchsize', 'local_inrebus'),
            new lang_string('batchsize_desc', 'local_inrebus'), 250, PARAM_INT));
        $settings->add(new admin_setting_configduration('local_inrebus/batchinterval',
            new lang_string('batchinterval', 'local_inrebus'),
            new lang_string('batchinterval_desc', 'local_inrebus'), HOURSECS));
        $settings->add(new admin_setting_configduration('local_inrebus/followupafter',
            new lang_string('followupafter', 'local_inrebus'),
            new lang_string('followupafter_desc', 'local_inrebus'), DAYSECS));
        $settings->add(new admin_setting_configtext('local_inrebus/invitationsubject',
            new lang_string('invitationsubject', 'local_inrebus'),
            new lang_string('templatevars_desc', 'local_inrebus'),
            new lang_string('invitationsubject_default', 'local_inrebus'), PARAM_TEXT));
        $settings->add(new admin_setting_configtextarea('local_inrebus/invitationbody',
            new lang_string('invitationbody', 'local_inrebus'),
            new lang_string('templatevars_desc', 'local_inrebus'),
            new lang_string('invitationbody_default', 'local_inrebus'), PARAM_RAW));

        if ($showl4a) {
            // Certificates (issue 2).
            $settings->add(new admin_setting_heading('local_inrebus/certheading',
                new lang_string('certheading', 'local_inrebus'), ''));
            $settings->add(new admin_setting_configtextarea('local_inrebus/requiredfields',
                new lang_string('requiredfields', 'local_inrebus'),
                new lang_string('requiredfields_desc', 'local_inrebus'), "firstname\nlastname\nidnumber", PARAM_RAW_TRIMMED));
        }

        // SCORM (issue 7).
        $settings->add(new admin_setting_heading('local_inrebus/scormheading',
            new lang_string('scormheading', 'local_inrebus'), ''));
        $settings->add(new admin_setting_configselect('local_inrebus/scormsafeforcenewattempt',
            new lang_string('scormsafeforcenewattempt', 'local_inrebus'),
            new lang_string('scormsafeforcenewattempt_desc', 'local_inrebus'), 0, [
                0 => new lang_string('no'),
                1 => new lang_string('forceattemptoncomplete', 'scorm'),
                2 => new lang_string('forceattemptalways', 'scorm'),
            ]));
        $settings->add(new admin_setting_configselect('local_inrebus/scormsafewhatgrade',
            new lang_string('scormsafewhatgrade', 'local_inrebus'),
            new lang_string('scormsafewhatgrade_desc', 'local_inrebus'), 0, [
                0 => new lang_string('highestattempt', 'scorm'),
                1 => new lang_string('averageattempt', 'scorm'),
                2 => new lang_string('firstattempt', 'scorm'),
                3 => new lang_string('lastattempt', 'scorm'),
            ]));
    }

    $ADMIN->add('local_inrebus_category', $settings);
}
