# inrebus · L4A automation pipeline (sandbox demo)

A working demo of the `inrebus` command line for the **L4A platform** (L4ALL and Dussmann).
It runs against a **simulated** Moodle with **5 test learners**, each carrying one of the
reported problems. Nothing here touches a real system or sends a real email; every address
uses the reserved `.example` domain.

**Phases:** 1. understand the problems and fixes (this demo) → 2. face the real environment
(docs, access, real data shapes) → 3. build the real packages behind the same commands.

## Run it

```powershell
npm install          # links the local packages, downloads nothing
npx inrebus          # help
npm run demo         # guided walkthrough of every issue + the pipeline
npm test             # 10 end-to-end checks
```

Needs Node 26 (see `.nvmrc`). State lives in `.inrebus/` (set `INREBUS_HOME` to move it); files meant for
people (CSV for HR / FOS, certificates, drafts) go to `.inrebus/out/`.

## The 5 test learners

| id | learner | client | seeded problem | issue |
|----|---------|--------|----------------|-------|
| u1 | Giulia Verdi | L4ALL | account exists, password email never arrived (Aruba, no record) | 3, 4 |
| u2 | Marco Neri | L4ALL | finished C12, certificate blocked: no tax code / birth date | 2 |
| u3 | Sara Galli | Dussmann | Microsoft work account, no Moodle access yet | 5, 6 |
| u4 | Luca Ferri | Dussmann | no work account; HR list has a typo in the domain | 5, 6 |
| u5 | Elena Costa | Dussmann | finished Pensa all’ambiente; reopening shows incomplete | 7 |

## Issue → package → commands

| # | issue | package | try |
|---|-------|---------|-----|
| 1 | Help-desk replies | `@inrebus/desk` | `desk audit --since 6m` · `desk hours --set "Mon-Fri 09-13"` · `desk lint` |
| 2 | Certificates | `@inrebus/certs` | `certs gaps` · `certs request` · `certs import <filled.csv>` · `certs regen --user u2 --check` |
| 3 | L4ALL login email | `@inrebus/mail` | `mail trace u1` · `mail relay setup` · `mail brevo offline` · `mail send --user u1` · `mail brevo online` · `mail log` |
| 4 | L4ALL course welcome | `@inrebus/welcome` | `welcome preview --type new-learner` · `welcome channel` · `welcome send --course C12` |
| 5 | Dussmann login email | `@inrebus/auth` | `auth route --tenant dussmann` · `auth check u4` |
| 6 | Dussmann invitation rollout | `@inrebus/rollout` | `rollout pilot` · `gate approve --stage pilot` · `rollout batch` · `rollout followup --after 24h --to hr` |
| 7 | Pensa all’ambiente | `@inrebus/scorm` | `scorm compare --user u5` · `scorm exit-test --mode all` · `scorm set-exit --mode auto` |
| S3 | Automatic import (idea) | `@inrebus/import` | `import validate .inrebus/files/hr-approved.csv` · `import run …` · `import schedule --cron "0 6 * * 1-5"` |

Every command accepts `--help`; any command that changes state accepts `--dry-run`.
`sandbox status`, `sandbox login <id>` and `sandbox reset` help you move the story along.

## The pipeline

```powershell
npx inrebus pipeline run --client dussmann --file .inrebus/files/hr-approved.csv
npx inrebus gate approve --stage pilot --by "HR + IT"
npx inrebus pipeline run --client dussmann
npx inrebus pipeline run --client l4all
```

Stages: **1 diagnose → 2 deliver → 3 enrol → 4 roll out → 5 verify.** The pipeline stops at
human gates and is safe to run again.

Exit codes (for schedulers): `0` ok · `1` a check failed · `2` usage · `3` **HOLD** at a human gate.

## What is simulated (to replace with the real environment)

| sandbox stand-in | real thing to connect | open question |
|------------------|------------------------|---------------|
| `state.json` users, courses, completions | Moodle web services / DB | which API access we get |
| Aruba path = untracked | current Moodle SMTP settings | what Aruba logs, if anything |
| Postfix outbox + Brevo relay, `mail brevo offline` | Postfix relayhost → Brevo SMTP, Brevo events | sender domain, SPF/DKIM owner |
| bounce = domain not in a known list | Brevo bounce/deferral webhooks | — |
| Microsoft sign-in = `msWorkAccount` flag | Moodle OAuth2 / Entra ID tenant | how HR marks work accounts |
| SCORM `exitMode` model | the real Pensa package + Moodle SCORM tracks | actual `cmi.exit` behaviour |
| `tickets` sample | help-desk mailbox / ticket export | export format |
| CSV files | Excel files from FOS, clients, HR | column names |
| pilot 2 / batch 1 | pilot 20 / batches 200–250 | — |

Decisions still open (the pipeline holds on them): who supplies the approved learner list,
how existing accounts are matched (`--match email|taxcode`), who from HR and IT approves the pilot.

## Cross-test with hr-moodle-import (Stage 3)

[automatic-checker-L4ALL](https://github.com/Farazhaghgoo/automatic-checker-L4ALL) is the real
HR → Moodle import tool. `npm run test:checker` drives it (Python 3.11+) against its simulated
Moodle, seeded with the same 5 learners, and hands it delivery evidence from the inrebus outbox:

```powershell
git clone https://github.com/Farazhaghgoo/automatic-checker-L4ALL.git ..\checker
npm run test:checker        # CHECKER_DIR / CHECKER_PYTHON to override paths
npx inrebus mail export --out delivery-evidence.csv   # feeds hr-moodle-import --delivery-evidence
```

Covered: baseline, replay, crash recovery, Italian Excel (`;`, `matricola/nome/cognome`, cp1252),
changed email, multi-course cell, typo and shared-mailbox checks, `run-folder`, evidence hand-off.
Known gaps found: a client-domain typo (`dussman.example`) passes once the pilot allowlist is
emptied; delivery evidence is applied only on the run that creates the account, so a bounce
reported later never reaches the HR report (kept as a `todo` test).

## Layout

```
packages/
  core/      state, sandbox seed, simulated mail path, CSV, output
  cli/       the `inrebus` command (bin)
  sandbox/   init · status · login · reset
  desk/ certs/ mail/ auth/ import/ welcome/ rollout/ scorm/   one package per job
  pipeline/  stages 1 → 5 with gates
scripts/demo.js     guided walkthrough
test/               end-to-end checks
```
