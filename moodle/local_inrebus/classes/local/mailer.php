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

namespace local_inrebus\local;

/**
 * Sends and records emails, and retries the ones that failed.
 *
 * Every email this plugin sends goes through send(), as the no-reply user, in plain text.
 * Emails that core fails to send (the email_failed event) are recorded with
 * record_core_failure() so they can be traced and retried.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mailer {

    /** @var string Row status: delivered to the mail server. */
    public const STATUS_SENT = 'sent';

    /** @var string Row status: not delivered, will be retried. */
    public const STATUS_FAILED = 'failed';

    /** @var string Row status: retries used up (or recipient gone), needs a person. */
    public const STATUS_GAVEUP = 'gaveup';

    /** @var bool True while this plugin is inside email_to_user(), so the email_failed observer skips our own failures. */
    public static bool $sending = false;

    /**
     * @var string|null The error text of the last failed email_to_user() call made by this class.
     *
     * The email_failed observer stores the event errorinfo here while $sending is true.
     */
    public static ?string $lasterror = null;

    /** @var int[] Rows of failed sends made by this class in this request, keyed by "userid, newline, subject". */
    private static array $ownfailures = [];

    /**
     * Send now as the no-reply user and record the outcome. Never throws for delivery failures.
     *
     * Retries are counted in "attempts": a row starts at 0 and every retry adds one.
     *
     * @param \stdClass $user Recipient (a full user record).
     * @param string $kind core, password, welcome_new, welcome_course or invitation.
     * @param string $subject Plain-text subject.
     * @param string $body Plain-text body. Never stored for kind 'password'.
     * @param int $courseid Course the email is about, 0 for none.
     * @return int The id of the local_inrebus_email row.
     */
    public static function send(\stdClass $user, string $kind, string $subject, string $body, int $courseid = 0): int {
        global $DB;

        $error = '';
        $gone = self::recipient_unreachable($user);
        if ($gone) {
            // Core returns true without sending to these users, which would be recorded as delivered.
            $ok = false;
            $error = get_string('mail_error_recipientgone', 'local_inrebus');
        } else {
            $ok = self::dispatch(static function () use ($user, $subject, $body): bool {
                // Moodle returns false without raising email_failed for invalid addresses and bounce limits.
                return (bool) email_to_user($user, \core_user::get_noreply_user(), $subject, $body);
            }, $error);
        }

        $now = time();
        $row = new \stdClass();
        $row->userid = (int) $user->id;
        $row->kind = $kind;
        $row->courseid = $courseid;
        $row->subject = \core_text::substr($subject, 0, 255);
        $row->body = $kind === 'password' ? null : $body;
        $row->errorinfo = $ok ? null : $error;
        $row->status = $ok ? self::STATUS_SENT : ($gone ? self::STATUS_GAVEUP : self::STATUS_FAILED);
        $row->attempts = 0;
        $row->nextretry = ($ok || $gone) ? 0 : $now + self::retry_delay(0);
        $row->timecreated = $now;
        $row->timemodified = $now;
        $rowid = (int) $DB->insert_record('local_inrebus_email', $row);
        if (!$ok && !$gone) {
            // The email_failed event can arrive after this method returns (core queues events raised
            // inside another observer): remember the row so the observer does not store a duplicate.
            self::$ownfailures[(int) $user->id . "\n" . $subject] = $rowid;
        }
        return $rowid;
    }

    /**
     * Called by the email_failed observer: if the failure belongs to an email this plugin sent,
     * store the real error on its row and report true so the observer skips it.
     *
     * @param int $userid
     * @param string $subject Subject as in the event (may carry core's DIVERTED prefix).
     * @param string $errorinfo
     * @return bool
     */
    public static function claim_own_failure(int $userid, string $subject, string $errorinfo): bool {
        global $DB;

        $plain = preg_replace('/^\[DIVERTED [^\]]*\] /', '', $subject);
        foreach ([$subject, $plain] as $candidate) {
            $key = $userid . "\n" . $candidate;
            if (isset(self::$ownfailures[$key])) {
                $rowid = self::$ownfailures[$key];
                unset(self::$ownfailures[$key]);
                if (trim($errorinfo) !== '') {
                    $DB->set_field('local_inrebus_email', 'errorinfo', $errorinfo, ['id' => $rowid]);
                }
                return true;
            }
        }
        return false;
    }

    /**
     * Record a failure reported by core's email_failed event.
     *
     * The core "new account password" email is stored with kind 'password' and no body,
     * so a password is never kept. Emails that carry a token are kept without text and given up.
     * All other core emails keep their text so they can be retried.
     *
     * @param int $userid Recipient.
     * @param string $subject
     * @param string $body
     * @param string $errorinfo
     * @return int Row id.
     */
    public static function record_core_failure(int $userid, string $subject, string $body, string $errorinfo): int {
        if (self::is_new_password_subject($userid, $subject)) {
            return self::queue_password($userid, $errorinfo);
        }
        if (preg_match('~[?&](token|secret)=|/login/confirm\.php\?data=~i', $body)) {
            // Password reset and account confirmation emails carry a secret that expires: never keep
            // or resend it; the user can ask for a new one.
            return self::store_failure($userid, 'core', $subject, null, $errorinfo, self::STATUS_GAVEUP);
        }
        return self::store_failure($userid, 'core', $subject, $body, $errorinfo);
    }

    /**
     * Make sure a failed 'password' row exists for a user, so the new-account password email can be resent.
     *
     * A row that is already waiting (failed or gaveup) is reused, so the core task failing every
     * minute does not create a row per run.
     *
     * @param int $userid
     * @param string $errorinfo
     * @return int Row id.
     */
    public static function queue_password(int $userid, string $errorinfo = ''): int {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal([self::STATUS_FAILED, self::STATUS_GAVEUP], SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $params['kind'] = 'password';
        $existing = $DB->get_records_select('local_inrebus_email',
            "userid = :userid AND kind = :kind AND status $insql", $params, 'id DESC', 'id', 0, 1);
        if ($existing) {
            $id = (int) reset($existing)->id;
            if ($errorinfo !== '') {
                $DB->set_field('local_inrebus_email', 'errorinfo', $errorinfo, ['id' => $id]);
            }
            $DB->set_field('local_inrebus_email', 'timemodified', time(), ['id' => $id]);
            return $id;
        }
        return self::store_failure($userid, 'password', '', '', $errorinfo);
    }

    /**
     * Retry one row.
     *
     * Password rows never use a stored body: the core function that creates and emails a new
     * password is called again, as core's send_new_user_passwords_task does.
     *
     * @param int $emailid
     * @return bool True if the email is now sent (or no longer needed).
     */
    public static function retry(int $emailid): bool {
        global $DB;

        $row = $DB->get_record('local_inrebus_email', ['id' => $emailid]);
        if (!$row || $row->status === self::STATUS_SENT) {
            return false;
        }

        $user = $DB->get_record('user', ['id' => $row->userid]);
        if (!$user || self::recipient_unreachable($user)) {
            self::update_row($row, self::STATUS_GAVEUP, get_string('mail_error_recipientgone', 'local_inrebus'));
            return false;
        }

        if ($row->kind !== 'password' && $row->body === null) {
            // The text was not kept (it carried a token): there is nothing safe to send.
            self::update_row($row, self::STATUS_GAVEUP, get_string('mail_error_nobody', 'local_inrebus'));
            return false;
        }

        if ($row->kind === 'password') {
            // Core removes the create_password preference once the email went out, but also when it
            // failed (web service and add user form). Only a sign-in since the failure proves delivery.
            if ((string) get_user_preferences('create_password', '', $user) !== '1') {
                $since = (int) $row->timecreated;
                if ((int) $user->lastlogin >= $since || (int) $user->currentlogin >= $since) {
                    self::update_row($row, self::STATUS_SENT, null, true);
                    return true;
                }
                self::update_row($row, self::STATUS_GAVEUP, get_string('mail_error_passwordnotpending', 'local_inrebus'));
                return false;
            }
            $error = '';
            $ok = self::dispatch(static function () use ($user): bool {
                // Same steps as \core\task\send_new_user_passwords_task.
                if (!setnew_password_and_mail($user, true)) {
                    return false;
                }
                unset_user_preference('create_password', $user);
                set_user_preference('auth_forcepasswordchange', 1, $user);
                return true;
            }, $error);
        } else {
            $error = '';
            $subject = (string) $row->subject;
            $body = (string) $row->body;
            $ok = self::dispatch(static function () use ($user, $subject, $body): bool {
                return (bool) email_to_user($user, \core_user::get_noreply_user(), $subject, $body);
            }, $error);
        }

        if ($ok) {
            self::update_row($row, self::STATUS_SENT, null, true);
            return true;
        }

        $attempts = (int) $row->attempts + 1;
        $status = $attempts >= self::retry_max() ? self::STATUS_GAVEUP : self::STATUS_FAILED;
        self::update_row($row, $status, $error, true, time() + self::retry_delay($attempts));
        return false;
    }

    /**
     * Retry due rows (status failed, nextretry <= now), oldest first, at most $limit.
     *
     * @param int $limit
     * @return int[] Keys sent, failed and gaveup.
     */
    public static function retry_due(int $limit): array {
        global $DB;

        $counts = ['sent' => 0, 'failed' => 0, 'gaveup' => 0];
        if ($limit < 1) {
            return $counts;
        }
        // Several runners (task, hourly checks, fix page) can call this at once: only one may send.
        $lock = \core\lock\lock_config::get_lock_factory('local_inrebus')->get_lock('retry_due', 0);
        if (!$lock) {
            return $counts;
        }
        try {
            return self::retry_due_locked($limit, $counts);
        } finally {
            $lock->release();
        }
    }

    /**
     * Retry due rows while the lock is held.
     *
     * @param int $limit
     * @param int[] $counts
     * @return int[]
     */
    private static function retry_due_locked(int $limit, array $counts): array {
        global $DB;

        $ids = array_keys($DB->get_records_select('local_inrebus_email',
            'status = :status AND nextretry <= :now',
            ['status' => self::STATUS_FAILED, 'now' => time()], 'nextretry ASC, id ASC', 'id', 0, $limit));
        foreach ($ids as $id) {
            try {
                self::retry((int) $id);
                $status = $DB->get_field('local_inrebus_email', 'status', ['id' => $id]);
            } catch (\Throwable $e) {
                debugging('local_inrebus retry of email ' . $id . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                $status = self::STATUS_FAILED;
            }
            if ($status === self::STATUS_SENT) {
                $counts['sent']++;
            } else if ($status === self::STATUS_GAVEUP) {
                $counts['gaveup']++;
            } else {
                $counts['failed']++;
            }
        }
        return $counts;
    }

    /**
     * Replace {placeholders}. Unknown placeholders are left as they are.
     *
     * @param string $template
     * @param array $vars Placeholder name => value.
     * @return string
     */
    public static function render(string $template, array $vars): string {
        return preg_replace_callback('/\{([a-z_]+)\}/', static function (array $m) use ($vars): string {
            return array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0];
        }, $template);
    }

    /**
     * Placeholder values for a user (and course).
     *
     * @param \stdClass $user
     * @param \stdClass|null $course
     * @return string[]
     */
    public static function vars_for(\stdClass $user, ?\stdClass $course = null): array {
        global $CFG;

        $context = \context_system::instance();
        $loginurl = (new \moodle_url('/login/index.php'))->out(false);

        $coursename = '';
        $courseurl = '';
        if ($course) {
            $coursename = format_string($course->fullname, true,
                ['context' => \context_course::instance($course->id, IGNORE_MISSING) ?: $context]);
            $courseurl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        }

        $a = (object) [
            'loginurl' => $loginurl,
            'username' => $user->username ?? '',
            'forgoturl' => (new \moodle_url('/login/forgot_password.php'))->out(false),
        ];
        $auth = $user->auth ?? 'manual';
        // Externally managed sign-in (Inaz, OAuth 2, ...): no password email, the learner uses the portal credentials.
        if ($auth === 'oauth2' || in_array(\core_text::strtolower((string) $auth), self::config_lines('externalauths'), true)) {
            $signin = get_string('mail_signin_oauth2', 'local_inrebus', $a);
        } else if ($auth === 'manual' && !empty($user->id)
                && (string) get_user_preferences('create_password', '', $user) === '1') {
            $signin = get_string('mail_signin_manual_pending', 'local_inrebus', $a);
        } else {
            $signin = get_string('mail_signin_password', 'local_inrebus', $a);
        }

        $helpdesk = trim((string) get_config('local_inrebus', 'helpdeskurl'));
        if ($helpdesk === '' && !empty($CFG->supportpage)) {
            $helpdesk = (string) $CFG->supportpage;
        }
        if ($helpdesk === '') {
            // The core support page only works for visitors who are not logged in when support is open to anyone.
            if ((int) ($CFG->supportavailability ?? CONTACT_SUPPORT_DISABLED) === CONTACT_SUPPORT_ANYONE) {
                $helpdesk = (new \moodle_url('/user/contactsitesupport.php'))->out(false);
            } else if (!empty($CFG->supportemail) && validate_email($CFG->supportemail)) {
                $helpdesk = 'mailto:' . $CFG->supportemail;
            } else {
                $helpdesk = $CFG->wwwroot . '/';
            }
        }
        $deskhours = trim((string) get_config('local_inrebus', 'deskhours'));
        if ($deskhours === '') {
            $deskhours = get_string('deskhours_default', 'local_inrebus');
        }

        return [
            'firstname' => (string) ($user->firstname ?? ''),
            'lastname' => (string) ($user->lastname ?? ''),
            'username' => (string) ($user->username ?? ''),
            'sitename' => format_string(get_site()->fullname, true, ['context' => $context]),
            'coursename' => $coursename,
            'courseurl' => $courseurl,
            'loginurl' => $loginurl,
            'signinmethod' => $signin,
            'helpdeskurl' => $helpdesk,
            'deskhours' => $deskhours,
        ];
    }

    /**
     * Classify an SMTP or mailer error.
     *
     * @param string $errorinfo
     * @return string 'permanent', 'temporary' or 'unknown'.
     */
    public static function classify_error(string $errorinfo): string {
        $text = \core_text::strtolower($errorinfo);
        if (trim($text) === '') {
            return 'unknown';
        }

        $permanentphrases = ['unknown user', 'user unknown', 'no such user', 'user not found', 'unknown recipient',
            'recipient address rejected', 'mailbox not found', 'mailbox unavailable', 'does not exist',
            'unknown domain', 'domain not found', 'invalid domain', 'invalid address', 'invalid recipient'];
        foreach ($permanentphrases as $phrase) {
            if (str_contains($text, $phrase)) {
                return 'permanent';
            }
        }

        // Provider limits come back as 4xx or, from some providers, as 5xx: both are worth retrying later.
        $temporaryphrases = ['rate', 'quota', 'limit', 'too many', 'try again', 'timeout', 'timed out', 'time out',
            'connect', 'temporar', 'throttl', 'exceeded', 'greylist'];
        foreach ($temporaryphrases as $phrase) {
            if (str_contains($text, $phrase)) {
                return 'temporary';
            }
        }

        // SMTP reply codes and enhanced status codes; not preceded by a digit, dot or colon (ports).
        if (preg_match('/(?<![\d.:])(?<!port )([45])(?:\d\d(?=[\s-]|$)|\.\d{1,3}\.\d{1,3}(?![\d.]))/', $text, $m)) {
            return $m[1] === '5' ? 'permanent' : 'temporary';
        }
        return 'unknown';
    }

    /**
     * Rows are retried at most this many times (setting retrymax).
     *
     * @return int
     */
    public static function retry_max(): int {
        $max = (int) get_config('local_inrebus', 'retrymax');
        return $max > 0 ? $max : 3;
    }

    /**
     * Seconds to wait before the next retry: retrydelay times the number of retries so far (at least once).
     *
     * @param int $attempts Retries done so far.
     * @return int
     */
    public static function retry_delay(int $attempts): int {
        $delay = (int) get_config('local_inrebus', 'retrydelay');
        if ($delay < 1) {
            $delay = HOURSECS;
        }
        return $delay * max(1, $attempts);
    }

    /**
     * How many emails one run may send (setting retrybatch).
     *
     * @return int
     */
    public static function retry_batch(): int {
        $batch = (int) get_config('local_inrebus', 'retrybatch');
        return $batch > 0 ? $batch : 50;
    }

    /**
     * Lines of a textarea setting, trimmed, lower-cased, without empty lines.
     *
     * @param string $setting Name of a local_inrebus setting.
     * @return string[]
     */
    public static function config_lines(string $setting): array {
        $lines = preg_split('/[\s,;]+/', (string) get_config('local_inrebus', $setting), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique(array_map(static fn(string $l): string => \core_text::strtolower(trim($l)), $lines)));
    }

    /**
     * Whether core would silently skip this recipient (or the account is gone).
     *
     * @param \stdClass $user
     * @return bool
     */
    private static function recipient_unreachable(\stdClass $user): bool {
        return !empty($user->deleted) || !empty($user->suspended) || ($user->auth ?? '') === 'nologin'
            || str_ends_with(trim((string) ($user->email ?? '')), '.invalid');
    }

    /**
     * Run an email_to_user() style callback inside the $sending guard.
     *
     * @param callable $send Returns true when the email went out.
     * @param string $error Set to the failure text when it did not.
     * @return bool
     */
    private static function dispatch(callable $send, string &$error): bool {
        $previous = self::$sending;
        self::$sending = true;
        self::$lasterror = null;
        $ok = false;
        try {
            $ok = (bool) $send();
        } catch (\Throwable $e) {
            self::$lasterror = $e->getMessage();
        } finally {
            self::$sending = $previous;
        }
        $error = (string) self::$lasterror;
        if (!$ok && trim($error) === '') {
            $error = get_string('mail_error_notsent', 'local_inrebus');
        }
        return $ok;
    }

    /**
     * Insert a new failed row, ready for the first retry.
     *
     * @param int $userid
     * @param string $kind
     * @param string $subject
     * @param string|null $body
     * @param string $errorinfo
     * @param string $status
     * @return int
     */
    private static function store_failure(int $userid, string $kind, string $subject, ?string $body, string $errorinfo,
            string $status = self::STATUS_FAILED): int {
        global $DB;

        $now = time();
        $row = new \stdClass();
        $row->userid = $userid;
        $row->kind = $kind;
        $row->courseid = 0;
        $row->subject = \core_text::substr($subject, 0, 255);
        $row->body = $kind === 'password' ? null : $body;
        $row->errorinfo = $errorinfo;
        $row->status = $status;
        $row->attempts = 0;
        $row->nextretry = $status === self::STATUS_FAILED ? $now + self::retry_delay(0) : 0;
        $row->timecreated = $now;
        $row->timemodified = $now;
        return (int) $DB->insert_record('local_inrebus_email', $row);
    }

    /**
     * Update a row after a retry.
     *
     * @param \stdClass $row The row as loaded.
     * @param string $status New status.
     * @param string|null $error New errorinfo (null clears it).
     * @param bool $countattempt Add one to attempts.
     * @param int|null $nextretry New nextretry, null for none.
     */
    private static function update_row(\stdClass $row, string $status, ?string $error,
            bool $countattempt = false, ?int $nextretry = null): void {
        global $DB;

        $update = new \stdClass();
        $update->id = $row->id;
        $update->status = $status;
        $update->errorinfo = $error;
        $update->attempts = (int) $row->attempts + ($countattempt ? 1 : 0);
        $update->nextretry = $status === self::STATUS_FAILED ? (int) $nextretry : 0;
        $update->timemodified = time();
        $DB->update_record('local_inrebus_email', $update);
    }

    /**
     * Whether a subject is the one core uses for the new-account password email.
     *
     * Core builds it in setnew_password_and_mail() (lib/moodlelib.php) as
     * "<site full name>: <newusernewpasswordsubj>" in the user's language.
     *
     * @param int $userid
     * @param string $subject
     * @return bool
     */
    private static function is_new_password_subject(int $userid, string $subject): bool {
        global $CFG, $DB;

        try {
            $user = $DB->get_record('user', ['id' => $userid]);
            $langs = array_unique(array_filter([$user->lang ?? '', $CFG->lang ?? '', 'en']));
            $a = new \stdClass();
            if ($user) {
                foreach (\core_user::get_name_placeholders($user) as $field => $value) {
                    $a->{$field} = $value;
                }
                $a->username = $user->username;
            }
            $a->sitename = format_string(get_site()->fullname);
            $a->newpassword = '';
            $a->link = '';
            $a->signoff = '';
            foreach ($langs as $lang) {
                $expected = (string) get_string_manager()->get_string('newusernewpasswordsubj', '', $a, $lang);
                if ($expected !== '' && str_ends_with($subject, ': ' . $expected)) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            debugging('local_inrebus could not classify a failed email: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return false;
    }
}
