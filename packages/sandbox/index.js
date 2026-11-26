'use strict';
// The 5-learner sandbox: create, inspect, reset, simulate a sign-in.
const fs = require('fs');
const path = require('path');
const { out, store, seed, users, mailer, CliError, EXIT } = require('@inrebus/core');

function copyDir(from, to) {
  fs.mkdirSync(to, { recursive: true });
  for (const f of fs.readdirSync(from)) fs.copyFileSync(path.join(from, f), path.join(to, f));
}

function init(a) {
  if (store.exists() && !a.force) throw new CliError('Sandbox already exists. Use: inrebus sandbox reset');
  const state = seed.build();
  store.save(state);
  const files = store.filesDir();
  copyDir(path.join(path.dirname(require.resolve('@inrebus/desk')), 'templates', 'replies'), path.join(files, 'templates', 'replies'));
  copyDir(path.join(path.dirname(require.resolve('@inrebus/import')), 'samples'), files);
  out.ok(`sandbox created in ${store.display(store.home())}`);
  out.dim(state.platform);
  out.table(state.users.map((u) => [u.id, u.name, u.client, u.scenario]), ['id', 'learner', 'client', 'seeded problem']);
  out.write();
  out.line('sample files: ' + store.display(files));
  out.line('next: inrebus sandbox status · inrebus mail trace u1 · inrebus pipeline run --client dussmann');
  return EXIT.OK;
}

const commands = {
  init: { usage: 'sandbox init', summary: 'Create the sandbox with 5 test learners', run: (a) => init(a) },
  reset: { usage: 'sandbox reset', summary: 'Start again from the seeded problems', run: (a) => init({ ...a, force: true }) },

  status: {
    usage: 'sandbox status',
    summary: 'Every learner, account, enrolment and last email',
    run(a, ctx) {
      const s = ctx.state;
      out.table(s.users.map((u) => {
        const m = s.maillog.filter((x) => x.user === u.id).slice(-1)[0];
        return [u.id, u.name, u.client, u.moodle.exists ? u.moodle.auth : '—', u.enrolments.join(' ') || '—',
          u.lastLogin ? 'yes' : 'no', m ? `${m.type}: ${m.status}` : 'no record'];
      }), ['id', 'learner', 'client', 'account', 'courses', 'signed in', 'last email']);
      out.write();
      out.kv('mail path', mailer.usingRelay(s) ? 'postfix → brevo' : 'aruba (legacy, untracked)');
      out.kv('brevo', s.config.brevo.online ? 'online' : 'offline (simulated)');
      out.kv('outbox waiting', String(s.postfix.queue.length));
      out.kv('gates', Object.entries(s.gates).map(([k, v]) => `${k}: ${v.status}`).join(', ') || 'none');
      out.kv('pensa exit', s.scorm.pensa.exitMode);
      return EXIT.OK;
    },
  },

  login: {
    usage: 'sandbox login <id>',
    summary: 'Simulate a learner signing in',
    run(a, ctx) {
      const u = users.require(ctx.state, a._[0]);
      if (!u.moodle.exists) { out.err(`${u.id} has no Moodle account`); return EXIT.FAIL; }
      u.lastLogin = ctx.now();
      out.ok(`${u.name} signed in ${u.moodle.auth === 'oidc' ? 'with Microsoft' : 'with a Moodle password'}`);
      return EXIT.OK;
    },
  },
};

module.exports = { name: 'sandbox', summary: 'Create, inspect and reset the 5-learner sandbox', commands };
