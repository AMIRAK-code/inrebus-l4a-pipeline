'use strict';
// End-to-end checks of the sandbox: one test per reported problem, plus the pipeline.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { run } = require('@inrebus/cli');
const { out, store, csv } = require('@inrebus/core');

out.quiet = true;
const HOLD = 3;

async function fresh() {
  process.env.INREBUS_HOME = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'inrebus-')), '.inrebus');
  assert.equal(await run(['sandbox', 'init']), 0);
}
const state = () => store.load();
const user = (id) => state().users.find((u) => u.id === id);
const outFile = (rel) => path.join(store.outDir(), rel);

test('sandbox seeds 5 learners, each with one reported problem', async () => {
  await fresh();
  const s = state();
  assert.equal(s.users.length, 5);
  assert.deepEqual(s.users.map((u) => u.client), ['l4all', 'l4all', 'dussmann', 'dussmann', 'dussmann']);
  assert.equal(s.config.mail.path, 'aruba');
});

test('issue 3 · outbox keeps the message while Brevo is offline, delivers once it is back', async () => {
  await fresh();
  assert.equal(await run(['mail', 'trace', 'u1']), 0);
  await run(['mail', 'relay', 'setup']);
  await run(['mail', 'brevo', 'offline']);
  await run(['mail', 'send', '--user', 'u1']);
  let s = state();
  assert.equal(s.postfix.queue.length, 1);
  assert.equal(s.maillog[0].status, 'deferred');
  await run(['mail', 'flush']);
  assert.equal(state().maillog[0].attempts, 2, 'Postfix retried');
  await run(['mail', 'brevo', 'online']);
  s = state();
  assert.equal(s.postfix.queue.length, 0);
  assert.equal(s.maillog[0].status, 'delivered');
  assert.equal(user('u1').moodle.exists, true, 'account was left in place');
});

test('issue 2 · gaps → Excel round-trip → certificate rebuilt', async () => {
  await fresh();
  assert.equal(await run(['certs', 'regen', '--user', 'u2']), 1);
  await run(['certs', 'gaps']);
  const gaps = csv.parse(fs.readFileSync(outFile('certs/gaps.csv'), 'utf8'));
  assert.deepEqual(gaps.map((r) => r.id), ['u2']);
  gaps[0].taxCode = 'NREMRC91B12F205W'; gaps[0].birthDate = '1991-02-12';
  const filled = path.join(store.home(), 'filled.csv');
  fs.writeFileSync(filled, csv.stringify(gaps));
  assert.equal(await run(['certs', 'import', filled]), 0);
  assert.equal(await run(['certs', 'regen', '--user', 'u2', '--check']), 0);
  assert.ok(fs.existsSync(outFile('certificates/u2-C12.html')));
});

test('issue 1 · lint catches the template without a next step', async () => {
  await fresh();
  assert.equal(await run(['desk', 'lint']), 1);
  await run(['desk', 'hours', '--set', 'Mon-Fri 09-13']);
  assert.match(fs.readFileSync(outFile('desk/client-notice.txt'), 'utf8'), /Monday–Friday, 9 am–1 pm/);
});

test('issue 5 · Microsoft work account → SSO, others → Moodle login + first-login email', async () => {
  await fresh();
  await run(['auth', 'route', '--tenant', 'dussmann']);
  assert.equal(user('u3').moodle.auth, 'oidc');
  assert.equal(user('u4').moodle.auth, 'manual');
});

test('issue 6 · pipeline holds at the pilot gate; follow-up reads failure records', async () => {
  await fresh();
  assert.equal(await run(['pipeline', 'run', '--client', 'dussmann']), HOLD);
  assert.equal(state().gates.pilot.status, 'pending');
  assert.equal(await run(['rollout', 'batch']), HOLD, 'no batches before HR + IT approve');
  await run(['gate', 'approve', '--stage', 'pilot', '--by', 'HR + IT']);
  await run(['mail', 'brevo', 'offline']);
  await run(['pipeline', 'run', '--client', 'dussmann']);
  const rows = csv.parse(fs.readFileSync(outFile('rollout/hr-followup.csv'), 'utf8'));
  const by = Object.fromEntries(rows.map((r) => [r.id, r.finding]));
  assert.match(by.u4, /address wrong · 550/);
  assert.match(by.u5, /NOT the problem/, 'a Brevo delay is not a wrong address');
  assert.match(by.u3, /no sign-in yet/);
  assert.ok(state().maillog.some((m) => m.user === 'u4' && m.type === 'first-login'));
});

test('issue 7 · "auto" exit setting keeps completion and resumes', async () => {
  await fresh();
  assert.equal(await run(['scorm', 'exit-test']), 1, 'seeded setting fails');
  await run(['scorm', 'set-exit', '--mode', 'auto']);
  assert.equal(await run(['scorm', 'exit-test']), 0);
});

test('stage 3 · import flags missing email and unknown course, and holds the schedule', async () => {
  await fresh();
  const file = path.join(store.filesDir(), 'hr-approved.csv');
  await run(['import', 'run', file]);
  const rep = csv.parse(fs.readFileSync(outFile('import/import-report.csv'), 'utf8'));
  assert.deepEqual(rep.map((r) => r.error), ['missing email', 'unknown course C99']);
  assert.equal(await run(['import', 'schedule', '--cron', '0 6 * * 1-5']), HOLD);
});

test('l4all pipeline · password email only for learners with no record and no sign-in', async () => {
  await fresh();
  await run(['pipeline', 'run', '--client', 'l4all']);
  const pw = state().maillog.filter((m) => m.type === 'password').map((m) => m.user);
  assert.deepEqual(pw, ['u1']);
});

test('dry-run changes nothing', async () => {
  await fresh();
  const before = JSON.stringify(state().users);
  await run(['pipeline', 'run', '--client', 'dussmann', '--dry-run']);
  assert.equal(JSON.stringify(state().users), before);
  assert.equal(state().config.mail.path, 'aruba');
});
