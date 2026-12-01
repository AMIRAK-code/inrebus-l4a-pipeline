# Dussmann custom tables

`custom_tables_schema.sql` is the structure (no data) of the tables Dussmann's Inaz integration adds to its Moodle 5.0
database. They live outside Moodle's schema and mostly have **no `mdl_` prefix**, so `local_inrebus` can only read them
with raw SQL naming the table directly, and only after checking it exists.

| Table | What it holds | Use for `local_inrebus` |
|---|---|---|
| `erp_user_update` | One row per Inaz user: `idres`, `idlogin`, `username`, `userid` (= `mdl_user.id`), created/updated, result | The reliable way to tell **Inaz users** apart (instead of guessing the `auth` value); counts for `signin_methods`, `email_disabled` and re-enable rollouts |
| `erp_file_log` | One row per daily Inaz import file: `filedate`, `filename`, `result`, `fileinfo` | `inaz_sync` can check that **today's file arrived and succeeded**, not only that a task ran |
| `aux_log_task` | Task log: `date`, `task`, `message` | Error messages of the custom import, shown in `inaz_sync` details |
| `erp_courses` | Inaz course code ↔ `mdl_course.id`, test flag, duration, mastery score | Map Inaz course codes in reports |
| `erp_courses_users` | Inaz-side enrolment and result per user and course: enrol/completion/unenrol dates, `passed`, `active`, `notifydate` | Compare Inaz's view of completion with Moodle's (issue 7) |
| `erp_courses_scoes_to_check` | Which SCORM SCOs decide "passed" for a course (any one is enough) | Explains how pass/fail is computed outside Moodle (issue 7) |
| `erp_archived_courses_users`, `erp_validity_courses` | Archived enrolments; validity periods per region | Context only |
| `erp_suspended_user` | Suspensions by `idres` and tax code (CF) | Context only |
| `erp_parameters` | Name/value settings of the integration | Context only |
| `inr_session_time_track`, `inr_archived_*`, `inr_message_homepage_track` | Time-on-SCORM tracking, archives, homepage messages | Context only |
| `mdl_scorm_scoes_track` | **Moodle's old SCORM tracking table, re-created** for Inaz reporting | See below |

## Findings worth checking

1. **Usernames look like lower-case tax codes (CF)** for Inaz users. If confirmed, the CF a certificate needs is already in
   `mdl_user.username`, and the certificate-gaps check can treat `username` as the CF for those users.
2. **`mdl_scorm_scoes_track` was removed from Moodle in 4.3**; SCORM progress now lives in `mdl_scorm_attempt` and
   `mdl_scorm_scoes_value`. The integration re-created the old table for Inaz reporting. If anything reads completion
   from it without keeping it in sync with the new tables, Inaz and Moodle can disagree about who completed a course,
   which matters for issue 7 ("Pensa all'ambiente" shown as not completed). Ask how the old table is filled today.
3. Pass/fail is decided by the integration (`erp_courses_scoes_to_check`, `masteryscore`), not only by Moodle's
   completion settings, so a fix to Moodle's SCORM settings alone may not change what Inaz sees.
