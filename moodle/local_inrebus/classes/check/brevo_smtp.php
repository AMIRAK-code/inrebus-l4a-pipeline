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
use local_inrebus\local\brevo;
use local_inrebus\local\fix_definition;
use local_inrebus\local\fix_result;
use local_inrebus\local\mailer;

/**
 * Verifies that Moodle sends through Brevo (smtp-relay.brevo.com) with a sender domain Brevo has authenticated.
 *
 * Reads $CFG->smtphosts, smtpsecure, smtpuser and noreplyaddress; never the SMTP password or the API key.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class brevo_smtp extends base {

    /** @var string[] Host names of the Brevo SMTP relay (the second is its former name). */
    private const RELAYS = ['smtp-relay.brevo.com', 'smtp-relay.sendinblue.com'];

    /** @var int[] Ports Brevo accepts for authenticated TLS or SSL submission. */
    private const PORTS = [587, 465, 2525];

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
        return ['3', '5'];
    }

    /**
     * Split $CFG->smtphosts ("host:port;host2:port") into [host, port] pairs, host lower-cased.
     *
     * @param string $smtphosts
     * @return array[] Each [string $host, int $port] (port 0 when not given).
     */
    private static function parse_hosts(string $smtphosts): array {
        $result = [];
        foreach (preg_split('/[;,\s]+/', $smtphosts, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            $parts = explode(':', $entry, 2);
            $result[] = [\core_text::strtolower(trim($parts[0])), isset($parts[1]) ? (int) $parts[1] : 0];
        }
        return $result;
    }

    /**
     * Evaluate the outgoing mail setup (credentials are never read into the result).
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG;

        $smtphosts = trim((string) ($CFG->smtphosts ?? ''));
        $secure = \core_text::strtolower(trim((string) ($CFG->smtpsecure ?? '')));
        $smtpuser = trim((string) ($CFG->smtpuser ?? ''));
        $noreply = trim((string) ($CFG->noreplyaddress ?? ''));
        $senderdomain = \core_text::strtolower(trim((string) get_config('local_inrebus', 'brevosenderdomain')));
        $production = (get_config('local_inrebus', 'environment') ?: 'production') === 'production';
        $configured = brevo::configured();

        $notset = get_string('brevo_notset', 'local_inrebus');
        $noreplydomain = str_contains($noreply, '@') ? \core_text::strtolower(substr(strrchr($noreply, '@'), 1)) : '';

        $hosts = self::parse_hosts($smtphosts);
        $isbrevo = false;
        $port = 0;
        foreach ($hosts as [$host, $hostport]) {
            if (in_array($host, self::RELAYS, true)) {
                $isbrevo = true;
                $port = $hostport;
                break;
            }
        }

        $table = new \html_table();
        $table->head = [get_string('brevo_setting', 'local_inrebus'), get_string('brevo_value', 'local_inrebus')];
        $table->data = [
            ['smtphosts', $smtphosts === '' ? s($notset) : s($smtphosts)],
            ['smtpsecure', $secure === '' ? s($notset) : s($secure)],
            ['smtpuser', $smtpuser === '' ? s($notset) : s($smtpuser)],
            ['noreplyaddress', $noreply === '' ? s($notset) : s($noreply)],
            [get_string('brevosenderdomain', 'local_inrebus'), $senderdomain === '' ? s($notset) : s($senderdomain)],
            [get_string('brevoapikey', 'local_inrebus'), get_string($configured ? 'brevo_apikey_set' : 'brevo_apikey_notset',
                'local_inrebus')],
        ];
        $details = \html_writer::table($table);

        // Not on Brevo yet.
        if (!$isbrevo) {
            if ($smtphosts !== '') {
                return new result(result::WARNING,
                    get_string('brevo_smtp_notyet', 'local_inrebus', s($hosts[0][0])), $details);
            }
            if ($configured || $senderdomain !== '') {
                return new result(result::WARNING, get_string('brevo_smtp_nohosts', 'local_inrebus'), $details);
            }
            return new result(result::INFO, get_string('brevo_smtp_nothing', 'local_inrebus'), $details);
        }

        $errors = [];
        $warnings = [];
        if ($secure !== 'tls' && $secure !== 'ssl') {
            $errors[] = get_string('brevo_smtp_nosecure', 'local_inrebus');
        }
        if (!in_array($port, self::PORTS, true)) {
            $warnings[] = get_string('brevo_smtp_badport', 'local_inrebus');
        }
        if ($noreplydomain === '') {
            $warnings[] = get_string('brevo_smtp_nonoreply', 'local_inrebus');
        } else if ($senderdomain === '') {
            $warnings[] = get_string('brevo_smtp_nosenderdomain', 'local_inrebus');
        } else if ($noreplydomain !== $senderdomain) {
            $warnings[] = get_string('brevo_smtp_domainmismatch', 'local_inrebus',
                (object) ['noreply' => s($noreplydomain), 'sender' => s($senderdomain)]);
        }

        $verified = false;
        if ($configured && $noreplydomain !== '') {
            try {
                $status = brevo::domain_status($noreplydomain);
                if ($status === null) {
                    $errors[] = get_string('brevo_smtp_domainunknown', 'local_inrebus', s($noreplydomain));
                } else if (!$status['authenticated']) {
                    $errors[] = get_string('brevo_smtp_domainnotauth', 'local_inrebus', s($noreplydomain));
                } else {
                    $verified = true;
                }
            } catch (\moodle_exception $e) {
                $warnings[] = get_string('brevo_smtp_apifailed', 'local_inrebus', s($e->getMessage()));
            }
        }

        $list = '';
        foreach (array_merge($errors, $warnings) as $line) {
            $list .= \html_writer::tag('li', $line);
        }
        if ($list !== '') {
            $details .= \html_writer::tag('ul', $list);
        }

        if ($errors) {
            // Mail from an unauthenticated domain is rejected or lands in spam; outside production it is only a warning.
            return new result($production ? result::ERROR : result::WARNING,
                get_string('brevo_smtp_problem', 'local_inrebus', s($errors[0])), $details);
        }
        if ($warnings) {
            return new result(result::WARNING, get_string('brevo_smtp_check', 'local_inrebus', s($warnings[0])), $details);
        }
        return new result(result::OK, get_string($verified ? 'brevo_smtp_ok' : 'brevo_smtp_ok_unverified', 'local_inrebus',
            s($noreplydomain)), $details);
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'testsend' => new fix_definition('testsend',
                get_string('brevo_fix_testsend', 'local_inrebus'),
                get_string('brevo_fix_testsend_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, false),
        ];
    }

    /**
     * Who gets the test email: the signed-in user, or the main administrator from CLI and tasks.
     *
     * @return \stdClass A full user record.
     */
    private static function test_recipient(): \stdClass {
        global $USER;

        if (!empty($USER->id) && !isguestuser() && !empty($USER->email)) {
            $user = \core_user::get_user((int) $USER->id);
            if ($user) {
                return $user;
            }
        }
        return get_admin();
    }

    /**
     * Run a fix.
     *
     * @param string $fixid
     * @param bool $dryrun
     * @return fix_result
     */
    public function fix(string $fixid, bool $dryrun): fix_result {
        if ($fixid !== 'testsend') {
            return parent::fix($fixid, $dryrun);
        }

        $recipient = self::test_recipient();
        $who = (object) ['name' => fullname($recipient), 'email' => brevo::mask_email((string) $recipient->email)];
        if ($dryrun) {
            return fix_result::success(get_string('brevo_testsend_dry', 'local_inrebus', $who), 1,
                [get_string('brevo_testsend_who', 'local_inrebus', $who)]);
        }
        if (!empty($recipient->emailstop)) {
            return fix_result::failure(get_string('brevo_testsend_emailstop', 'local_inrebus', $who));
        }

        $sitename = format_string(get_site()->fullname);
        $subject = get_string('brevo_testsend_subject', 'local_inrebus', $sitename);
        $body = get_string('brevo_testsend_body', 'local_inrebus', (object) ['site' => $sitename, 'time' => userdate(time())]);

        // Same guard as the mailer: the email_failed observer hands the error to mailer::$lasterror and
        // does not log this test as a learner email.
        $previous = mailer::$sending;
        mailer::$sending = true;
        mailer::$lasterror = null;
        $ok = false;
        $error = '';
        try {
            $ok = (bool) email_to_user($recipient, \core_user::get_noreply_user(), $subject, $body);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        } finally {
            mailer::$sending = $previous;
        }
        $error = $error !== '' ? $error : (string) mailer::$lasterror;

        if ($ok) {
            return fix_result::success(get_string('brevo_testsend_ok', 'local_inrebus', $who), 1,
                [get_string('brevo_testsend_who', 'local_inrebus', $who)]);
        }
        $details = $error !== '' ? [$error] : [];
        return fix_result::failure(get_string('brevo_testsend_failed', 'local_inrebus', $who), $details);
    }
}
