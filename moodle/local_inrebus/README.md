# INREBUS platform health (`local_inrebus`)

One Moodle plugin for the L4ALL (L4A) and Dussmann fixes, with a built-in **error checker** and **error handler**.
Moodle stays the heart: everything goes through Moodle's own APIs, no core edits.

- **Error checker**: 22 health checks. They appear on the plugin dashboard and on
  *Site administration > Reports > System status*. A check only reads; a check that crashes shows "Unknown" instead of breaking the page.
- **Error handler**: 14 fixes. Every fix runs as a preview (dry run) first; fixes that change the site or send mail need a
  confirmation; every run is written to an audit log. An hourly task can run the fixes marked safe automatically
  (off by default), capped per run so mail-provider sending limits are respected. Admins get a notification when a check
  turns to error or critical.

Requires Moodle 4.5 LTS to 5.3 (tested on Moodle 5.2.5+, PHP 8.5, PostgreSQL 18).

## Install

Copy this folder to `local/inrebus` (Moodle 5.1 and later: `public/local/inrebus`), or zip it and use
*Site administration > Plugins > Install plugins*. Then visit *Site administration > Notifications*.
Settings: *Site administration > Plugins > Local plugins > INREBUS platform health > Settings*.

## What it covers

| Issue | Check | What it finds | Fix (handler) |
|---|---|---|---|
| all | `cron_running` | Cron not running (every email and task here depends on it) | — |
| 3, 5, 6 | `task_failures` | Password-email, messaging or plugin tasks failing | `clearfaildelay` |
| Stage 3 | `webservice_ready` | Web services / REST / the 6 functions the HR importer needs | — |
| 3 | `smtp_config` | Moodle logging in to SMTP or sending as a shared human mailbox (e.g. the help desk) | `usenoreply` |
| 3, 5 | `smtp_reachable` | The server cannot reach its SMTP host ("Network is unreachable") | — |
| all | `email_diversion` | Production diverting mail, or a dev copy able to email real learners | — |
| 3, 5 | `password_emails_pending` | New accounts whose password email never went out | `resend` |
| 3, 5, 6 | `email_failures` | Emails Moodle failed to send (kept for tracing; temporary vs permanent errors) | `retrynow`, `retrygaveup` |
| 3 | `bounce_threshold` | Users Moodle stopped emailing after bounces | `resetbounces` |
| 5, 6 | `recipient_domains` | Invalid addresses and likely domain typos (e.g. `dussman` vs `dussmann`) | — |
| 5 | `signin_methods` | Users per sign-in method, external sign-in (Inaz), accounts waiting for a password | — |
| 5, 6 | `email_disabled` | Active users with email switched off (`emailstop`) | via a re-enable rollout |
| 5, 6 | `placeholder_emails` | Placeholder addresses that can never receive mail | — |
| 6 | `inaz_sync` | The daily Inaz enrolment import did not run | — |
| 3, 5 | `brevo_smtp` | Moodle not yet sending through Brevo, or the sender domain not authenticated | `testsend` |
| 3, 5, 6 | `brevo_events` | Hard bounces, blocks, invalid addresses reported by Brevo | `syncnow` |
| 4 | `welcome_config` | Welcome email setup, duplicates with core's enrolment welcome | `disablecorewelcome` |
| 6 | `rollout_status` | Rollouts waiting at the gate, failure rates | `retryfailedinvites` |
| 2 | `certificate_gaps` | Learners who completed a course but miss details a certificate needs | — (report + Excel export) |
| 1 | `support_contact` | No help-desk page for learners, support email mixed with no-reply | `usesupportpage` |
| 7 | `scorm_settings` | SCORM settings that make completion go backwards on reopen | `applysafe` |
| 7 | `scorm_lost_completion` | Learners whose completed attempt no longer counts | `recalculate` |

### Pages
- **Dashboard** (`/local/inrebus/index.php`): all checks grouped by area, with fix buttons and the last 20 handler runs.
- **Invitation rollouts** (`/local/inrebus/rollout.php`): pilot (default 20) → HR + IT approval gate → batches (default 250, one interval apart) → follow-up list for HR (CSV/Excel). Two modes:
  - *invite*: sends an invitation email;
  - *reenable*: switches email back on (`emailstop = 0`) for a cohort, sends nothing, skips placeholder addresses, and can be **reverted**. This is the safe way to turn Dussmann's email back on.
- **Certificate gaps** (`/local/inrebus/certs.php`): report and Excel export with one empty column per missing field; fill it, then *Site administration > Users > Upload users* ("Update existing users"), then regenerate certificates.

### What the plugin does not do
- It does not change core outgoing mail settings for you: switching to Brevo is done in
  *Site administration > Server > Email > Outgoing mail configuration* (see below).
- It does not open firewall ports: "Network is unreachable" needs the server's network to allow outbound SMTP (587 for Brevo).
- It does not fill missing learner data or regenerate certificates: people supply the data; the plugin finds the gaps and exports them.
- It does not modify custom code outside Moodle (e.g. Dussmann's Inaz endpoint, login hook or daily import).

## Switching to Brevo
1. In Brevo: authenticate the sender domain (SPF and DKIM DNS records) and create an SMTP key and an API key.
2. In Moodle, *Outgoing mail configuration*: SMTP host `smtp-relay.brevo.com:587`, security TLS, auth LOGIN,
   username = Brevo SMTP login, password = SMTP key, no-reply address `noreply@<authenticated domain>`.
3. In this plugin's settings: Brevo API key, sender domain, and optionally a webhook token. In Brevo add a transactional
   webhook to `/local/inrebus/brevo_webhook.php?token=<token>`. Without a webhook, an hourly task pulls events from the API.
4. On the dashboard: `smtp_reachable` and `brevo_smtp` should be OK; run the `testsend` fix.

## Command line
```bash
php local/inrebus/cli/check.php --list               # checks, areas, issues, fixes
php local/inrebus/cli/check.php                      # run all checks
php local/inrebus/cli/check.php --check=smtp_reachable --json
php local/inrebus/cli/check.php --fix=email_failures/retrynow        # dry run
php local/inrebus/cli/check.php --fix=email_failures/retrynow --run  # real run
```
Exit codes: 0 nothing worse than info, 1 warning or unknown, 2 error, 3 critical, 4 bad usage (fixes: 0 success, 2 failure).

## Privacy
Stores, per user: emails this plugin sent and core emails that failed (password emails are stored **without** their body),
rollout membership, Brevo delivery events, and who ran a fix. A privacy provider exports and deletes this data.

## Tests
`tests/` holds PHPUnit tests for every check, fix, task, observer and page helper. See `../testenv/` for the WSL test site used to run them.
