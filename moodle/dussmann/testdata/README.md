# Inaz-style test users (Dussmann DEV only)

`inaz_test_users.csv`: 60 **fictional** learners shaped like Inaz users, for *Site administration > Users > Accounts > Upload users*.
Never upload this to production.

| Rows | What they test |
|---|---|
| 1–36 | Email switched off (`emailstop = 1`), like most real Inaz users |
| 37–48 | Email on (`emailstop = 0`) |
| 49–54 | Placeholder addresses (`@placeholder.invalid`: `.invalid` can never deliver), email off |
| 55–56 | Suspended accounts |
| 57–60 | Email off, normal |

- **Usernames** look like Italian tax codes (lower case, as Inaz uses) but are fake: every surname code is `TST` and the
  birthplace code is `Z999`, which does not exist.
- **`idnumber`** 900001–900025 stands in for the Inaz `idres`.
- **Emails** use plus-addressing on one test mailbox (`test.inaz+NN@inrebusdl.it (NN = 01–60)`): create `test.inaz@inrebusdl.it` in the
  inrebusdl.it cPanel (*Email Accounts*), or replace the domain with a test inbox you control.
- **All in cohort `INAZ_TEST`**, so the plugin's re-enable and invite rollouts can target them.

## Steps on Dussmann DEV
1. *Site administration > Server > Email > Outgoing mail configuration*: set **Divert all emails** to your test inbox.
2. *Site administration > Users > Accounts > Cohorts*: add a cohort with **Cohort ID `INAZ_TEST`** (the upload does not create cohorts).
3. **Sign-in method:** open an existing Inaz user's profile (*Edit profile > Authentication method*). If Inaz users use their own
   auth plugin, replace `manual` in the `auth` column with that value: then no password is needed or emailed, exactly like real Inaz users.
   If you keep `manual`, choose *New user password: Create password if needed and send via email*: the emails go to the diversion inbox.
4. *Upload users*: choose the file, CSV delimiter **comma**, encoding **UTF-8**, then *Upload type: Add new only, skip existing users*.
   Check the preview, then *Upload users*.
5. In the `local_inrebus` settings set **Placeholder address patterns** to `placeholder.invalid`, then open the plugin dashboard:
   - `email_disabled` and `placeholder_emails` should count these users;
   - try a **re-enable rollout** on cohort `INAZ_TEST` (pilot 20, then approve, then batches) and **revert** it.

## Clean up
*Site administration > Users > Accounts > Bulk user actions*: filter **Last name contains `Test-Inaz`**, select all, *Delete*.
