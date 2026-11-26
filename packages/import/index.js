'use strict';
// Stage 3 (idea to confirm): HR approves a learner list; a scheduled job checks
// each row, finds or creates the Moodle account, assigns the course, reports errors.
// The written proposal today: an administrator uploads the checked file.
const fs = require('fs');
const { out, csv, users, mailer, CliError, EXIT } = require('@inrebus/core');

function readList(file) {
  if (!file || file === true || !fs.existsSync(file)) throw new CliError('Give the HR-approved CSV: import validate <file>', EXIT.USAGE);
  return csv.parse(fs.readFileSync(file, 'utf8'));
}

function matchRule(a, state) {
  const r = (typeof a.match === 'string' ? a.match : state.config.import.match) || 'email';
  if (!['email', 'taxcode'].includes(r)) throw new CliError('--match must be email or taxcode', EXIT.USAGE);
  return r;
}

function check(state, row, rule) {
  const email = (row.email || '').toLowerCase();
  if (!row.name) return { status: 'error', reason: 'missing name' };
  if (!email) return { status: 'error', reason: 'missing email' };
  if (!mailer.validSyntax(email)) return { status: 'error', reason: 'invalid email' };
  if (!state.courses.some((c) => c.id === row.course)) return { status: 'error', reason: `unknown course ${row.course}` };
  const existing = rule === 'taxcode'
    ? state.users.find((u) => row.taxCode && u.taxCode === row.taxCode)
    : state.users.find((u) => u.email.toLowerCase() === email);
  if (existing) return { status: 'ok', match: 'existing', user: existing };
  return { status: 'ok', match: 'new' };
}

const commands = {
  validate: {
    usage: 'import validate <hr-approved.csv> [--match email|taxcode]',
    summary: 'Check every row before anything is created',
    run(a, ctx) {
      const rule = matchRule(a, ctx.state);
      const rows = readList(a._[0]).map((r) => ({ r, v: check(ctx.state, r, rule) }));
      for (const { r, v } of rows) {
        const n = String(r._row).padStart(3, '0');
        if (v.status === 'ok') out.ok(`row ${n}  ok     ${v.match === 'existing' ? `existing account (${v.user.id})` : 'new learner'}`);
        else out.err(`row ${n}  error  ${v.reason}`);
      }
      const bad = rows.filter((x) => x.v.status === 'error').length;
      out.dim(`match rule: ${rule}${ctx.state.config.import.match ? '' : ' (default · decision pending)'}`);
      out.line(`${rows.length - bad} ok · ${bad} error(s)`);
      return { code: EXIT.OK, rows, bad };
    },
  },

  run: {
    usage: 'import run <hr-approved.csv> [--match email|taxcode]',
    summary: 'Find or create accounts, assign courses, write the error report',
    run(a, ctx) {
      const s = ctx.state;
      const rule = matchRule(a, s);
      const report = [];
      let created = 0, assigned = 0;
      for (const r of readList(a._[0])) {
        const v = check(s, r, rule);
        if (v.status === 'error') { report.push({ row: r._row, name: r.name, email: r.email, error: v.reason }); continue; }
        let u = v.user;
        if (!u) {
          u = { id: `u${s.users.length + 1}`, name: r.name, email: r.email.toLowerCase(), client: r.client, taxCode: r.taxCode || '',
            birthDate: '', msWorkAccount: /^(y|yes|si|sì|true|1)$/i.test(r.msWorkAccount || ''),
            moodle: { exists: false, auth: null, username: null }, enrolments: [], lastLogin: null, invitedAt: null, welcomed: [],
            scenario: 'imported from HR list' };
          s.users.push(u);
        }
        if (!u.moodle.exists) {
          u.moodle = { exists: true, auth: u.msWorkAccount ? 'oidc' : 'manual', username: u.email.split('@')[0] };
          created++;
        }
        if (!u.enrolments.includes(r.course)) { u.enrolments.push(r.course); assigned++; }
      }
      out.ok(`${created} Moodle account(s) found missing and created`);
      out.ok(`${assigned} course assignment(s)`);
      out.file(ctx.write('import/import-report.csv', csv.stringify(report, ['row', 'name', 'email', 'error'])));
      if (report.length) out.warn(`${report.length} error(s) for HR to fix`);
      return EXIT.OK;
    },
  },

  schedule: {
    usage: 'import schedule --cron "0 6 * * 1-5" [--owner "<who supplies the list>"]',
    summary: 'Save the scheduled job (held until the list owner is decided)',
    run(a, ctx) {
      const c = ctx.state.config.import;
      if (typeof a.owner === 'string') c.listOwner = a.owner;
      if (typeof a.cron === 'string') c.schedule = a.cron;
      out.kv('schedule', c.schedule || '(none)');
      out.kv('list owner', c.listOwner || out.c.yellow('not decided'));
      if (!c.listOwner) { out.hold('who supplies the approved learner list?'); return EXIT.HOLD; }
      out.ok('scheduled job saved (sandbox: not actually scheduled)');
      return EXIT.OK;
    },
  },
};

module.exports = { name: 'import', summary: 'Stage 3 · HR list → Moodle accounts and courses', commands };
