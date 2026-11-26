'use strict';
// inrebus pipeline run --client <name>
// Stage 1 diagnose → 2 deliver → 3 enrol → 4 roll out → 5 verify.
// Stops (exit 3, HOLD) at human gates; run it again after the gate is approved.
const { out, users, mailer, EXIT } = require('@inrebus/core');
const desk = require('@inrebus/desk');
const certs = require('@inrebus/certs');
const mail = require('@inrebus/mail');
const auth = require('@inrebus/auth');
const imp = require('@inrebus/import');
const welcome = require('@inrebus/welcome');
const rollout = require('@inrebus/rollout');
const scorm = require('@inrebus/scorm');

const code = (r) => (typeof r === 'number' ? r : (r && r.code) || 0);

function quietly(fn) {
  const q = out.quiet; out.quiet = true;
  try { return fn(); } finally { out.quiet = q; }
}

function stage(n, name) { out.write(); out.step(`[${n}/5] ${name}`); }

const commands = {
  run: {
    usage: 'pipeline run --client <dussmann|l4all> [--file hr-approved.csv] [--dry-run]',
    summary: 'Run stages 1 → 5 for a client, holding at each human gate',
    run(a, ctx) {
      const s = ctx.state;
      const client = typeof a.client === 'string' ? a.client.toLowerCase() : null;
      if (!['dussmann', 'l4all'].includes(client)) { out.err('--client dussmann or --client l4all'); return EXIT.USAGE; }
      const file = typeof a.file === 'string' ? a.file : null;
      out.title(`inrebus pipeline · ${client}${ctx.dryRun ? ' · dry-run' : ''}`);

      // 1 · diagnose
      stage(1, 'diagnose');
      const traces = quietly(() => users.byClient(s, client).map((u) => mail.traceOne(ctx, u)));
      const noRec = traces.filter((t) => t.finding === 'account-exists-no-record').length;
      out.line(`mail trace · ${traces.length} learners · ${noRec} with an account but no sending record`);
      if (client === 'dussmann') {
        const sso = users.byClient(s, client).filter((u) => auth.classify(u) === 'oidc').length;
        out.line(`auth · ${sso} Microsoft sign-in · ${traces.length - sso} Moodle login`);
        const cmp = quietly(() => scorm.commands.compare.run({ _: [] }, ctx));
        out.line(`scorm · ${cmp.differs} attempt(s) lose completion on reopen`);
      } else {
        const g = quietly(() => certs.commands.gaps.run({ _: [], client }, { ...ctx, write: () => '' }));
        out.line(`certificates · ${g.rows.length} blocked by missing details`);
        const d = quietly(() => desk.commands.audit.run({ _: [] }, { ...ctx, write: () => '' }));
        out.line(`desk · ${d.rows.filter((r) => r.next_step === 'NO').length} replies without a next step`);
      }

      // 2 · deliver
      stage(2, 'deliver');
      if (!mailer.usingRelay(s)) mail.commands.relay.run({ _: ['setup'] }, ctx);
      else out.ok('postfix → brevo relay already in place');
      mail.commands.flush.run({ _: [] }, ctx);

      // 3 · enrol
      stage(3, 'enrol');
      if (client === 'dussmann') auth.commands.route.run({ _: [], tenant: client }, ctx);
      if (file) {
        const v = imp.commands.validate.run({ _: [file] }, ctx);
        imp.commands.run.run({ _: [file] }, ctx);
        if (v.bad) out.warn(`${v.bad} row(s) left for HR in the import report`);
      } else out.dim('no HR list given (--file) · Stage 3 import skipped');

      // 4 · roll out
      stage(4, 'roll out');
      if (client === 'dussmann') {
        const g = s.gates.pilot;
        if (g && g.status === 'rejected') { out.err(`pilot rejected: ${g.reason || ''}`); return EXIT.FAIL; }
        if (!g || g.status === 'pending') {
          const r = rollout.commands.pilot.run({ _: [], client }, ctx);
          if (code(r) === EXIT.HOLD) { out.dim('re-run this pipeline after: inrebus gate approve --stage pilot'); return EXIT.HOLD; }
        }
        rollout.commands.batch.run({ _: [], client }, ctx);
      } else {
        mail.commands.send.run({ _: [], group: 'manual', client, onlyMissing: true }, ctx);
        welcome.commands.send.run({ _: [], course: 'C12' }, ctx);
      }

      // 5 · verify
      stage(5, 'verify');
      let issues = 0;
      if (client === 'dussmann') {
        rollout.commands.followup.run({ _: [], after: '24h', to: 'hr' }, ctx);
        if (code(scorm.commands['exit-test'].run({ _: [] }, ctx)) !== EXIT.OK) issues++;
      } else {
        if (code(certs.commands.regen.run({ _: [], all: true, client }, ctx)) !== EXIT.OK) issues++;
        if (code(desk.commands.lint.run({ _: [] }, ctx)) !== EXIT.OK) issues++;
      }
      out.write();
      if (issues) out.warn(`pipeline done · ${issues} verify check(s) need attention`);
      else out.ok('pipeline done · all verify checks pass');
      if (ctx.written.length) out.dim(`files: ${ctx.written.join(', ')}`);
      return issues ? EXIT.FAIL : EXIT.OK;
    },
  },
};

module.exports = { name: 'pipeline', summary: 'Stages 1 → 5 with human gates', commands };
