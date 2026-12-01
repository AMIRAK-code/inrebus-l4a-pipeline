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
use local_inrebus\local\mailer;

/**
 * Checks how Moodle sends email: the mail server login and the no-reply address.
 *
 * A shared human mailbox (such as the help desk) must not be the no-reply address or the SMTP login:
 * replies to no-reply emails and bounces then land in a mailbox people read, and the mailbox is
 * exposed to automated sending limits.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class smtp_config extends base {

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'mail';
    }

    /**
     * Issues covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['3'];
    }

    /**
     * Evaluate the mail configuration (the password is never read or shown).
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG;

        $shared = mailer::config_lines('sharedmailboxes');
        $smtphosts = trim((string) ($CFG->smtphosts ?? ''));
        $smtpuser = trim((string) ($CFG->smtpuser ?? ''));
        $noreply = trim((string) ($CFG->noreplyaddress ?? ''));
        $maxbulk = (string) ($CFG->smtpmaxbulk ?? '');
        $dkim = trim((string) ($CFG->emaildkimselector ?? ''));

        $shareduse = [];
        if ($smtpuser !== '' && in_array(\core_text::strtolower($smtpuser), $shared, true)) {
            $shareduse[] = 'smtpuser';
        }
        if ($noreply !== '' && in_array(\core_text::strtolower($noreply), $shared, true)) {
            $shareduse[] = 'noreplyaddress';
        }

        $notset = get_string('mail_notset', 'local_inrebus');
        $table = new \html_table();
        $table->head = [get_string('mail_setting', 'local_inrebus'), get_string('mail_value', 'local_inrebus')];
        $table->data = [];
        $values = ['smtphosts' => $smtphosts, 'smtpuser' => $smtpuser, 'noreplyaddress' => $noreply,
            'smtpmaxbulk' => $maxbulk, 'emaildkimselector' => $dkim];
        foreach ($values as $name => $value) {
            $table->data[] = [s($name), $value === '' ? s($notset) : s($value)];
        }
        $details = \html_writer::table($table);

        if ($shareduse) {
            return new result(result::ERROR,
                get_string('mail_smtp_shared', 'local_inrebus', s(implode(', ', $shareduse))),
                $details . \html_writer::tag('p', get_string('mail_smtp_shared_help', 'local_inrebus')));
        }
        $environment = get_config('local_inrebus', 'environment') ?: 'production';
        if ($smtphosts === '' && $environment === 'production') {
            return new result(result::WARNING, get_string('mail_smtp_nohosts', 'local_inrebus'), $details);
        }
        if ($dkim === '') {
            return new result(result::INFO, get_string('mail_smtp_nodkim', 'local_inrebus'), $details);
        }
        return new result(result::OK, get_string('mail_smtp_ok', 'local_inrebus'), $details);
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'usenoreply' => new fix_definition('usenoreply',
                get_string('mail_fix_usenoreply', 'local_inrebus'),
                get_string('mail_fix_usenoreply_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, false),
        ];
    }

    /**
     * Run a fix.
     *
     * @param string $fixid
     * @param bool $dryrun
     * @return fix_result
     */
    public function fix(string $fixid, bool $dryrun): fix_result {
        global $CFG;

        if ($fixid !== 'usenoreply') {
            return parent::fix($fixid, $dryrun);
        }
        $old = trim((string) ($CFG->noreplyaddress ?? ''));
        $shared = mailer::config_lines('sharedmailboxes');
        if ($old === '' || !in_array(\core_text::strtolower($old), $shared, true)) {
            return fix_result::success(get_string('mail_fix_usenoreply_nothing', 'local_inrebus'));
        }
        $pos = strrpos($old, '@');
        $new = $pos === false ? '' : 'noreply@' . substr($old, $pos + 1);
        if (!validate_email($new)) {
            return fix_result::failure(get_string('mail_fix_usenoreply_invalid', 'local_inrebus', s($old)));
        }
        if (array_key_exists('noreplyaddress', $CFG->config_php_settings ?? [])) {
            // A value forced in config.php wins over the database: a write here would change nothing.
            return fix_result::failure(get_string('mail_fix_usenoreply_forced', 'local_inrebus'));
        }
        $a = (object) ['old' => $old, 'new' => $new];
        if ($dryrun) {
            return fix_result::success(get_string('mail_fix_usenoreply_dry', 'local_inrebus', $a), 1,
                [$old . ' -> ' . $new]);
        }
        set_config('noreplyaddress', $new, null, true);
        return fix_result::success(get_string('mail_fix_usenoreply_done', 'local_inrebus', $a), 1,
            [$old . ' -> ' . $new]);
    }
}
