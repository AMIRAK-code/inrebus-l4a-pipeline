# local_inrebus build contract

The single Moodle plugin that holds every L4A / Dussmann fix, with a built-in
**error checker** (health checks) and **error handler** (fixes, retries, alerts).
Moodle is the heart: everything goes through Moodle APIs, no direct changes to
core tables beyond what core APIs do, no core edits.

- Plugin root: `inrebus/moodle/local_inrebus/` (installs to `local/inrebus`, or `public/local/inrebus` on Moodle 5.1+).
- Target: Moodle 4.5 LTS to 5.3 (`requires 2024100700`). L4A production runs **Moodle 5.2.5+**.
- Moodle 5.2 reference source (read-only): a sparse checkout of `moodle/moodle` branch `MOODLE_502_STABLE`, `public/` folder
  Checked out: `lib/*.php`, `lib/classes/{check,event,task,message,hook,privacy}`, `lib/db`, `lib/phpunit/classes`,
  `mod/scorm`, `enrol/manual`, `privacy/classes`, `local`, `report/status`, `user/profile`, `completion/classes`,
  `admin/settings`, `admin/cli`, `admin/tool/task`. Verify every Moodle API you call against this source.

## Already written (do not edit; ask in your report if a change is needed)

| File | What it gives you |
|---|---|
| `version.php`, `lib.php` | `local_inrebus_status_checks()` puts all checks on Site administration > Reports > System status |
| `db/install.xml` | tables below |
| `db/access.php` | `local/inrebus:view`, `:fix`, `:managerollout`, `:approvegate` (system context) |
| `db/tasks.php` | `\local_inrebus\task\run_checks` (hourly), `\retry_emails` (15 min), `\process_rollouts` (10 min) |
| `db/events.php` | `\core\event\email_failed` → `\local_inrebus\observer\mail::email_failed`; `\core\event\user_enrolment_created` → `\local_inrebus\observer\welcome::user_enrolment_created` |
| `db/messages.php` | providers `checkalert` (cap view), `gaterequest` (cap approvegate) |
| `settings.php` | all settings, read with `get_config('local_inrebus', '<name>')` (list below) |
| `classes/check/base.php` | abstract check: implement `evaluate(): result`, `get_area(): string`, optionally `get_issues()`, `get_fixes()`, `fix()` |
| `classes/local/fix_definition.php` | `new fix_definition($id, $label, $description, RISK_SAFE|RISK_CONFIRM, $autosafe)` |
| `classes/local/fix_result.php` | `fix_result::success($msg, $affected, $details)` / `fix_result::failure($msg, $details)` |
| `classes/local/handler.php` | `severity()`, `evaluate_all($log)`, `run_fix($checkid, $fixid, $dryrun, $confirmed, $userid)`, `auto_handle($results)` |
| `classes/local/logger.php` | `check()`, `previous_status()`, `fix()`, `prune()` |
| `classes/local/registry.php` | `CHECKS` list, `get_checks()`, `get_check($id)` |
| `lang/en/local_inrebus.php` | core + settings strings (do not redefine these keys) |

### Tables
- `local_inrebus_email`: id, userid, kind (`core`, `password`, `welcome_new`, `welcome_course`, `invitation`), courseid (0 = none), subject, body (text, null for password emails), errorinfo, status (`sent`, `failed`, `gaveup`), attempts, nextretry, timecreated, timemodified.
- `local_inrebus_rollout`: id, name, cohortid, courseid, pilotsize, batchsize, status (`draft`, `pilot`, `awaitinggate`, `approved`, `done`, `rejected`), gatedby, timegated, gatenote, lastbatchtime, usermodified, timecreated, timemodified.
- `local_inrebus_rollout_user`: id, rolloutid, userid (unique per rollout), phase (`pilot`, `batch`), batchno (0 = pilot), status (`queued`, `sent`, `failed`, `skipped`), emailid, timesent.
- `local_inrebus_checklog`, `local_inrebus_fixlog`: written only through `logger`.

### Settings (`get_config('local_inrebus', name)`)
environment (`production`|`development`), autofix, notify, sharedmailboxes (lines), knowndomains (lines),
passwordgrace (s), retrymax, retrydelay (s), retrybatch, welcomeenabled, welcomecourses (comma ids),
welcomenewsubject/body, welcomecoursesubject/body, helpdeskurl, deskhours, pilotsize, batchsize,
batchinterval (s), followupafter (s), invitationsubject/body, requiredfields (lines), scormsafeforcenewattempt, scormsafewhatgrade.
Template placeholders: `{firstname} {lastname} {username} {sitename} {coursename} {courseurl} {loginurl} {signinmethod} {helpdeskurl} {deskhours}`.

## Shared API owned by the mail module (others call it, exactly this signature)

```php
namespace local_inrebus\local;
final class mailer {
    /** True while this plugin is inside email_to_user(), so the email_failed observer skips our own failures. */
    public static bool $sending = false;
    /** Send now as the no-reply user (core_user::get_noreply_user()); records a row (sent|failed); returns the row id. Never throws for delivery failures. */
    public static function send(\stdClass $user, string $kind, string $subject, string $body, int $courseid = 0): int;
    /** Record a failure reported by core's email_failed event. Password emails are stored with kind 'password' and NO body. Returns row id. */
    public static function record_core_failure(int $userid, string $subject, string $body, string $errorinfo): int;
    /** Retry one row (password rows: setnew_password_and_mail, never a stored body). Updates attempts, nextretry, status (gaveup at retrymax). */
    public static function retry(int $emailid): bool;
    /** Retry due rows (status failed, nextretry <= now), at most $limit. Returns ['sent' => n, 'failed' => n, 'gaveup' => n]. */
    public static function retry_due(int $limit): array;
    /** Replace {placeholders}. Unknown placeholders are left as they are. */
    public static function render(string $template, array $vars): string;
    /** Placeholder values for a user (and course): see the list above. {signinmethod} explains Microsoft sign-in vs password. */
    public static function vars_for(\stdClass $user, ?\stdClass $course = null): array;
    /** 'permanent' (5xx, unknown user/domain), 'temporary' (4xx, timeout, rate or quota limit) or 'unknown'. */
    public static function classify_error(string $errorinfo): string;
}
```

## Module ownership (write ONLY your files)

| Module | Issues | Files you own |
|---|---|---|
| mail | 3, 5 | `classes/local/mailer.php`, `classes/observer/mail.php`, `classes/task/retry_emails.php`, checks `smtp_config`, `email_diversion`, `password_emails_pending`, `email_failures`, `bounce_threshold`, `recipient_domains`, `signin_methods`, `tests/mailer_test.php`, `tests/mail_checks_test.php`, `lang_fragments/mail.php` |
| rollout | 4, 6 | `classes/observer/welcome.php`, `classes/local/rollout_manager.php`, `classes/task/process_rollouts.php`, `classes/form/rollout_form.php`, `rollout.php`, checks `welcome_config`, `rollout_status`, `tests/welcome_test.php`, `tests/rollout_test.php`, `lang_fragments/rollout.php` |
| certs | 2, 1 | `classes/local/cert_gaps.php`, `certs.php`, checks `certificate_gaps`, `support_contact`, `tests/cert_gaps_test.php`, `tests/desk_test.php`, `lang_fragments/certs.php` |
| scorm | 7 | checks `scorm_settings`, `scorm_lost_completion`, `tests/scorm_test.php`, `lang_fragments/scorm.php` |
| system | all | checks `cron_running`, `task_failures`, `webservice_ready`, `classes/task/run_checks.php`, `index.php`, `fix.php`, `cli/check.php`, `classes/privacy/provider.php`, `tests/handler_test.php`, `tests/privacy_test.php`, `lang_fragments/system.php` |

Checks live at `classes/check/<id>.php`, class `\local_inrebus\check\<id>`, extending `base`.
Each check needs the string `check<id>` (its name). Tasks need `task_<name>` strings, owned by the module that owns the task.

## Round 2 (1 Dec): Dussmann facts and Brevo

Second site (Moodle 5), as described by its platform owner:
- Two sign-in kinds: most users sign in through an **external HR system** (Inaz) via a custom login hook and get no
  password email; a minority use Moodle manual accounts. Their `auth` value is configurable (`externalauths` setting): do not assume a name.
- External users are created and enrolled daily by custom code outside Moodle that calls `enrol_get_plugin('manual')->enrol_user()`;
  the **core** manual-enrolment welcome email (from no-reply) is what learners should receive.
- **Causes of missing email** to design for: `user.emailstop = 1` left on for most external users; the server cannot reach
  its SMTP host (`SMTP connect() failed ... Network is unreachable`); many placeholder addresses.
- No Microsoft/OAuth2 sign-in. Brevo will be the SMTP sender for both sites; nothing account-specific is hard-coded.

New settings: `brevoapikey`, `brevosenderdomain`, `brevowebhooktoken`, `placeholderpatterns` (lines), `externalauths` (lines), `inaztaskclass`.
New table `local_inrebus_brevo_event` (email, userid, event, messageid, reason, subject, eventtime, source, timecreated).
New fields: `local_inrebus_rollout.mode` (`invite` | `reenable`), `local_inrebus_rollout_user.prevemailstop` (nullable).

### Shared API owned by the brevo module
```php
namespace local_inrebus\local;
final class brevo {
    /** True when an API key is configured. */
    public static function configured(): bool;
    /** Latest stored event for an address (lower-cased), or null. */
    public static function latest_event(string $email): ?\stdClass;
    /** 'permanent' (hard_bounce, invalid_email, blocked, spam, unsubscribed), 'temporary' (soft_bounce, deferred), 'ok' (delivered, opened, click) or 'unknown'. */
    public static function classify_event(string $event): string;
}
```

| Module | Files you own |
|---|---|
| brevo | `classes/local/brevo.php`, `classes/local/brevo_client.php` (HTTP via Moodle `\curl`), `brevo_webhook.php`, `classes/task/sync_brevo_events.php`, checks `brevo_smtp`, `brevo_events`, `tests/brevo_test.php`, `lang_fragments/brevo.php` |
| dussmann | checks `smtp_reachable`, `email_disabled`, `placeholder_emails`, `inaz_sync`; rewrite of check `signin_methods` (no OAuth2 assumption); the `reenable` rollout mode in `classes/local/rollout_manager.php`, `classes/form/rollout_form.php`, `rollout.php`, `classes/check/rollout_status.php`, `tests/rollout_test.php`; `tests/dussmann_test.php`; `lang_fragments/dussmann.php` (and edits to `lang_fragments/rollout.php` / `mail.php` only for strings of files you rewrite) |

## Rules

1. Moodle coding style. GPL header, phpdoc with `@package local_inrebus`, `@copyright 2026 inRebus Digital Learning`, `@license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later`. No closing `?>`.
2. Use only Moodle APIs you have verified in the reference source. Where behaviour is subtle, cite the core file in a comment.
3. `$DB` with placeholders only; SQL must work on PostgreSQL and MySQL/MariaDB (use `$DB->sql_*` helpers); close recordsets.
4. Checks only read. Lists in details are capped at 50 rows plus "and N more". Build details with `html_writer` and escape with `s()` / `format_string()`.
5. Fixes honour `$dryrun` exactly (no writes, no emails), are idempotent, cap their work (`retrybatch` for anything that sends mail), and return `fix_result` for expected failures.
6. Error handling: observers and tasks never let an exception escape for one bad record (catch, `debugging()` / `mtrace()`, continue). Never log or display passwords, tokens or email bodies of password emails.
7. Pages: `require_login()`, the right capability, `require_sesskey()` on every state change, `$PAGE` url/context/title set, output escaped.
8. Strings: no hard-coded UI text. Put every new string in your `lang_fragments/<module>.php` as `$string['key'] = '...';` lines (a PHP file with only those lines after the opening tag). Prefix new keys with your module name except `check<id>` and `task_<name>`. Never redefine keys in `lang/en/local_inrebus.php`.
9. Tests: PHPUnit, `namespace local_inrebus;`, `final class <name>_test extends \advanced_testcase`, `@covers`, `$this->resetAfterTest()`, data generators. Test the checks' statuses and every fix's dry run and real run.
10. No network access, no files outside the plugin, no edits to files you do not own.

Final report: files written, contract change requests, and any assumption you could not verify in the source.
