'use strict';
// Issue 5 (Dussmann): Microsoft work account → sign in with it.
// Everyone else → own Moodle login + first-time instructions.
const { out, users, csv, EXIT } = require('@inrebus/core');
const mail = require('@inrebus/mail');

function classify(u) { return u.msWorkAccount ? 'oidc' : 'manual'; }

const commands = {
  route: {
    usage: 'auth route --tenant <dussmann|l4all> [--dry-run]',
    summary: 'Split learners into Microsoft sign-in vs Moodle login, create accounts',
    run(a, ctx) {
      const s = ctx.state;
      const tenant = typeof a.tenant === 'string' ? a.tenant : 'dussmann';
      const list = users.byClient(s, tenant);
      out.dim('matching Microsoft work accounts …');
      const rows = [];
      for (const u of list) {
        const route = classify(u);
        const before = u.moodle.exists ? `exists (${u.moodle.auth})` : 'none';
        if (!ctx.dryRun && !u.moodle.exists) {
          u.moodle = { exists: true, auth: route, username: u.email.split('@')[0] };
        } else if (!ctx.dryRun && u.moodle.auth !== route && route === 'oidc') {
          u.moodle.auth = 'oidc';
        }
        rows.push({ id: u.id, name: u.name, email: u.email, route: route === 'oidc' ? 'Microsoft sign-in' : 'Moodle login', account_before: before,
          next_step: route === 'oidc' ? 'invitation only' : 'first-login email' });
      }
      const sso = rows.filter((r) => r.route === 'Microsoft sign-in').length;
      out.ok(`work account → Microsoft sign-in   ${sso}`);
      out.warn(`no work account → Moodle login    ${rows.length - sso}`);
      out.table(rows.map((r) => [r.id, r.name, r.route, r.account_before, r.next_step]), ['id', 'name', 'route', 'before', 'next']);
      out.file(ctx.write('route.csv', csv.stringify(rows)));
      if (ctx.dryRun) out.dim('dry-run: no accounts created');
      return { code: EXIT.OK, rows };
    },
  },
  check: {
    usage: 'auth check <id>',
    summary: 'Which way a learner signs in',
    run(a, ctx) {
      const u = users.require(ctx.state, a._[0]);
      out.kv('learner', `${u.name} (${u.id})`);
      out.kv('work account', u.msWorkAccount ? 'yes (Microsoft)' : 'no');
      out.kv('moodle', u.moodle.exists ? `exists · auth ${u.moodle.auth}` : 'not created');
      out.kv('needs email', mail.loginEmailType(u) || 'no · Microsoft sign-in');
      return EXIT.OK;
    },
  },
};

module.exports = { name: 'auth', summary: 'Microsoft sign-in vs Moodle login', commands, classify };
