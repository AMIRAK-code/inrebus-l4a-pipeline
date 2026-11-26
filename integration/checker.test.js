'use strict';
// Cross-test: inrebus sandbox ⇄ hr-moodle-import (github.com/Farazhaghgoo/automatic-checker-L4ALL).
// Drives the real checker CLI (Python) against its simulated Moodle, seeded with the
// inrebus 5-learner story. Nothing live is contacted.
//
//   CHECKER_DIR     path to the checker clone      (default ../../checker)
//   CHECKER_PYTHON  python executable              (default `py -3.14` on Windows, python3 elsewhere)
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { spawnSync } = require('child_process');
const { run } = require('@inrebus/cli');
const { out, csv } = require('@inrebus/core');

const CHECKER = path.resolve(process.env.CHECKER_DIR || path.join(__dirname, '..', '..', 'checker'));
const PY = process.env.CHECKER_PYTHON || (process.platform === 'win32' ? 'py' : 'python3');
const PYARGS = !process.env.CHECKER_PYTHON && process.platform === 'win32' ? ['-3.14'] : [];
const skip = fs.existsSync(path.join(CHECKER, 'src', 'hr_moodle_import')) ? false : `checker not found at ${CHECKER}`;
out.quiet = true;

const SEED = {
  site: { sitename: 'L4A (inrebus sandbox)', siteurl: 'https://test-lms.l4a.example', release: '4.5.2+', version: '2024100702' },
  next_user_id: 200,
  courses: [
    { id: 12, shortname: 'C12', fullname: 'Sicurezza sul lavoro – base', idnumber: 'C12', visible: true },
    { id: 21, shortname: 'C21', fullname: 'Pensa all’ambiente', idnumber: 'C21', visible: true },
  ],
  users: [
    // u1 Giulia: legacy account, no employee ID in Moodle (issue 3)
    { id: 101, username: 'giulia.verdi', firstname: 'Giulia', lastname: 'Verdi', email: 'giulia.verdi@l4all.example', idnumber: '',
      auth: 'manual', suspended: false, password_hash: 'x', training_history: [], created_at: '2025-11-01T09:00:00+00:00' },
    // u2 Marco: completed C12 (issue 2)
    { id: 102, username: 'marco.neri', firstname: 'Marco', lastname: 'Neri', email: 'marco.neri@l4all.example', idnumber: 'EMP-U2',
      auth: 'manual', suspended: false, password_hash: 'x',
      training_history: [{ course_id: 12, shortname: 'C12', completion_status: 'completed', certificate_issued: false }],
      created_at: '2025-10-01T09:00:00+00:00' },
    // u5 Elena: Microsoft sign-in, on Pensa all’ambiente (issue 7)
    { id: 105, username: 'elena.costa', firstname: 'Elena', lastname: 'Costa', email: 'elena.costa@dussmann.example', idnumber: 'EMP-U5',
      auth: 'oidc', suspended: false, password_hash: '', training_history: [], created_at: '2025-12-01T09:00:00+00:00' },
  ],
  enrolments: [
    { user_id: 101, course_id: 12, role_id: 5, enrolled_at: '2025-11-01T09:05:00+00:00' },
    { user_id: 102, course_id: 12, role_id: 5, enrolled_at: '2025-10-01T09:05:00+00:00' },
    { user_id: 105, course_id: 21, role_id: 5, enrolled_at: '2025-12-01T09:05:00+00:00' },
  ],
  welcome_queue_events: [],
};

const toml = (allow) => `
[environment]
name = "inrebus-sandbox"
allowed_test_site_url = "https://test-lms.l4a.example"
allow_non_test_hostname = false
[moodle]
backend = "simulated"
site_url = "https://test-lms.l4a.example"
token_env_var = "L4ALL_MOODLE_WS_TOKEN"
simulated_state_file = "state/moodle.json"
simulated_seed_file = "seed.json"
course_lookup_field = "shortname"
student_role_id = 5
default_auth_method = "manual"
[csv]
delimiter = "auto"
encoding = "utf-8-sig"
allow_cp1252_fallback = true
multi_course_separators = ["|", ";"]
[csv.columns]
employee_id = ["employee_id", "matricola"]
first_name = ["first_name", "nome"]
last_name = ["last_name", "cognome"]
email = ["email", "mail"]
course_code = ["course_code", "corso"]
auth_method = ["auth_method", "metodo_accesso"]
[identity]
username_prefix = "l4a_"
match_by_idnumber = true
match_legacy_by_email = true
require_name_match_on_legacy_email = true
changed_email_policy = "flag_for_review"
[validation]
allowed_recipient_domains = ${JSON.stringify(allow)}
reject_role_addresses = true
check_common_domain_typos = true
[paths]
state_db = "state/state.sqlite3"
inbox_dir = "state/inbox"
processing_dir = "state/processing"
processed_dir = "state/processed"
failed_dir = "state/failed"
reports_dir = "reports"
`;

const FIVE = `employee_id,first_name,last_name,email,course_code,auth_method
EMP-U1,Giulia,Verdi,giulia.verdi@l4all.example,C12,manual
EMP-U2,Marco,Neri,marco.neri@l4all.example,C12,manual
EMP-U3,Sara,Galli,sara.galli@dussmann.example,C21,oidc
EMP-U4,Luca,Ferri,luca.ferri@dussman.example,C21,manual
EMP-U5,Elena,Costa,elena.costa@dussmann.example,C21,oidc
`;

function project(allow = ['l4all.example', 'dussmann.example']) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'xchk-'));
  fs.mkdirSync(path.join(dir, 'config'));
  fs.writeFileSync(path.join(dir, 'config', 'sandbox.toml'), toml(allow));
  fs.writeFileSync(path.join(dir, 'seed.json'), JSON.stringify(SEED, null, 2));
  return dir;
}

let n = 0;
function checker(dir, cmd, { file, content, extra = [] } = {}) {
  const args = [...PYARGS, '-m', 'hr_moodle_import', cmd, '--config', path.join(dir, 'config', 'sandbox.toml')];
  let report;
  if (content !== undefined) {
    file = path.join(dir, `hr-${++n}.csv`);
    fs.writeFileSync(file, content);
  }
  if (file) { report = path.join(dir, 'reports', `r-${++n}.csv`); args.push('--file', file, '--report', report); }
  args.push(...extra);
  const r = spawnSync(PY, args, {
    cwd: dir, encoding: 'utf8',
    env: { ...process.env, PYTHONPATH: path.join(CHECKER, 'src'), PYTHONIOENCODING: 'utf-8' },
  });
  const rows = report && fs.existsSync(report) ? csv.parse(fs.readFileSync(report, 'utf8')) : [];
  return { code: r.status, stdout: r.stdout, stderr: r.stderr, rows };
}
const apply = (dir, content, extra) => checker(dir, 'apply', { content, extra });
const emp = (rows, id) => rows.filter((r) => r.employee_id === id);
const one = (rows, id) => { const x = emp(rows, id); assert.equal(x.length, 1, `one row for ${id}`); return x[0]; };
const moodle = (dir) => JSON.parse(fs.readFileSync(path.join(dir, 'state', 'moodle.json'), 'utf8'));

test('baseline · the 5 learners', { skip }, () => {
  const dir = project();
  const r = apply(dir, FIVE);
  assert.equal(r.code, 0, r.stderr);
  assert.equal(one(r.rows, 'EMP-U1').account_outcome, 'existing_account_reused', 'legacy account matched by email + name');
  assert.equal(one(r.rows, 'EMP-U2').enrolment_outcome, 'already_enrolled_no_change');
  const sara = one(r.rows, 'EMP-U3');
  assert.equal(sara.account_outcome, 'account_created');
  assert.equal(sara.email_welcome_trigger, 'sso_account_created', 'no password email for Microsoft sign-in');
  assert.equal(one(r.rows, 'EMP-U4').overall_outcome, 'rejected_fix_row', 'typo domain stopped by pilot allowlist');
  assert.equal(moodle(dir).users.find((u) => u.idnumber === 'EMP-U3').auth, 'oidc');
});

test('replay · same file twice creates nothing and sends no second welcome', { skip }, () => {
  const dir = project();
  apply(dir, FIVE);
  const r = apply(dir, FIVE);
  assert.ok(!r.rows.some((x) => x.overall_outcome === 'imported'));
  assert.ok(!r.rows.some((x) => /queued|created/.test(x.email_welcome_trigger)));
  assert.equal(moodle(dir).users.length, 4);
});

test('crash recovery · interrupted before enrolment, next run recovers without a duplicate', { skip }, () => {
  const dir = project();
  const csvText = 'employee_id,first_name,last_name,email,course_code\nEMP-U6,Paolo,Riva,paolo.riva@l4all.example,C12\n';
  const r1 = apply(dir, csvText, ['--simulate-interrupt-before-enrol', 'l4a_emp-u6']);
  // The checker's own sample 03 reports a simulated interruption as unknown_review_required.
  assert.match(one(r1.rows, 'EMP-U6').enrolment_outcome, /^(interrupted_not_enrolled|unknown_review_required)$/);
  assert.equal(one(r1.rows, 'EMP-U6').overall_outcome, 'review_required');
  const r2 = apply(dir, csvText);
  const row = one(r2.rows, 'EMP-U6');
  assert.equal(row.account_outcome, 'existing_account_recovered');
  assert.equal(row.enrolment_outcome, 'enrolled');
  assert.equal(row.email_welcome_trigger, 'none_on_recovery_queued_in_prior_run', 'welcome not sent twice');
  assert.equal(moodle(dir).users.filter((u) => u.idnumber === 'EMP-U6').length, 1);
});

test('Italian Excel export · semicolons, Italian headers, cp1252 accents', { skip }, () => {
  const dir = project();
  const bytes = Buffer.from('matricola;nome;cognome;mail;corso;metodo_accesso\r\nEMP-U6;Nicolò;Riva;nicolo.riva@l4all.example;C12;manual\r\n', 'latin1');
  const r = apply(dir, bytes);
  assert.equal(r.code, 0, r.stderr);
  const row = one(r.rows, 'EMP-U6');
  assert.equal(row.overall_outcome, 'imported');
  assert.match(row.learner_name, /Nicolò/);
});

test('changed email · Marco with a new address is held for review, no second account', { skip }, () => {
  const dir = project();
  const r = apply(dir, 'employee_id,first_name,last_name,email,course_code\nEMP-U2,Marco,Neri,marco.neri.new@l4all.example,C12\n');
  const row = one(r.rows, 'EMP-U2');
  assert.equal(row.overall_outcome, 'review_required');
  assert.equal(row.account_outcome, 'flagged_email_changed_review');
  assert.equal(moodle(dir).users.filter((u) => u.firstname === 'Marco').length, 1);
});

test('two courses in one cell · one account, one welcome', { skip }, () => {
  const dir = project();
  const r = apply(dir, 'employee_id,first_name,last_name,email,course_code\nEMP-U7,Anna,Moro,anna.moro@l4all.example,C12|C21\n');
  const rows = emp(r.rows, 'EMP-U7');
  assert.equal(rows.length, 2);
  assert.ok(rows.every((x) => x.enrolment_outcome === 'enrolled'));
  assert.equal(rows.filter((x) => x.email_welcome_trigger === 'new_account_welcome_queued').length, 1);
});

test('address checks · known typo and shared mailbox are rejected', { skip }, () => {
  const dir = project([]);
  const r = apply(dir, 'employee_id,first_name,last_name,email,course_code\nEMP-U8,Ivo,Sala,ivo.sala@gmial.com,C12\nEMP-U9,Ufficio,Info,info@l4all.example,C12\n');
  assert.equal(one(r.rows, 'EMP-U8').overall_outcome, 'rejected_fix_row');
  assert.match(one(r.rows, 'EMP-U8').reason, /typing error/);
  assert.match(one(r.rows, 'EMP-U9').reason, /Shared\/generic mailbox/);
});

test('GAP · without the pilot allowlist a client-domain typo is imported', { skip }, () => {
  const dir = project([]); // production-like: allowlist emptied
  const r = apply(dir, FIVE);
  const luca = one(r.rows, 'EMP-U4');
  assert.equal(luca.overall_outcome, 'imported', 'dussman.example is not in the checker typo list');
  // inrebus knows the client domains and would have caught it before sending:
  assert.equal(require('@inrebus/core').mailer.deliverable(luca.email), false);
});

test('hand-off · inrebus outbox evidence flows into the HR report', { skip }, async () => {
  process.env.INREBUS_HOME = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'xinr-')), '.inrebus');
  await run(['sandbox', 'init']);
  await run(['auth', 'route', '--tenant', 'dussmann']);
  await run(['mail', 'relay', 'setup']);
  await run(['mail', 'send', '--user', 'u4']); // first-login → bounces (dussman.example)
  await run(['mail', 'send', '--user', 'u3', '--type', 'invitation']); // delivered
  const dir = project([]);
  const evidence = path.join(dir, 'delivery-evidence.csv');
  assert.equal(await run(['mail', 'export', '--out', evidence]), 0);
  const r = apply(dir, FIVE, ['--delivery-evidence', evidence]);
  assert.equal(one(r.rows, 'EMP-U4').email_delivery_status, 'bounced', 'HR sees the bounce, not "unknown"');
});

test('GAP · evidence that arrives after the import run (the normal order)', {
  skip,
  todo: 'checker applies --delivery-evidence only on the run that creates the account (engine.py: first_created_for_this_row)',
}, async (t) => {
  // Welcome mail is sent by Moodle cron AFTER apply, so evidence usually exists only on a later run.
  process.env.INREBUS_HOME = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'xinr-')), '.inrebus');
  await run(['sandbox', 'init']);
  await run(['auth', 'route', '--tenant', 'dussmann']);
  await run(['mail', 'relay', 'setup']);
  const dir = project([]);
  apply(dir, FIVE); // run 1: creates Luca, delivery unknown
  await run(['mail', 'send', '--user', 'u4']); // cron sends → bounces
  const evidence = path.join(dir, 'delivery-evidence.csv');
  await run(['mail', 'export', '--out', evidence]);
  const r = apply(dir, FIVE, ['--delivery-evidence', evidence]); // run 2 with evidence
  const status = one(r.rows, 'EMP-U4').email_delivery_status;
  t.diagnostic(`run-2 status for Luca with bounce evidence: ${status}`);
  assert.equal(status, 'bounced', 'a later run should still surface the bounce for HR');
});

test('run-folder · scheduled job picks up the HR file and archives it', { skip }, () => {
  const dir = project();
  const inbox = path.join(dir, 'state', 'inbox');
  fs.mkdirSync(inbox, { recursive: true });
  fs.writeFileSync(path.join(inbox, 'hr-dussmann.csv'), FIVE);
  const r1 = checker(dir, 'run-folder');
  assert.equal(r1.code, 0, r1.stderr);
  assert.match(r1.stdout, /imported=1/);
  assert.equal(fs.readdirSync(inbox).length, 0);
  assert.equal(fs.readdirSync(path.join(dir, 'state', 'processed')).length, 1);
  assert.match(checker(dir, 'run-folder').stdout, /No unprocessed CSV/);
});
