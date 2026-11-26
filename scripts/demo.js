'use strict';
// Guided walkthrough: every problem on the 5 test learners, then the pipeline.
// Uses its own sandbox (.inrebus-demo) so your .inrebus is left alone.
const path = require('path');
const fs = require('fs');
process.env.INREBUS_HOME = process.env.INREBUS_HOME || path.join(process.cwd(), '.inrebus-demo');
const { run } = require('@inrebus/cli');
const { out, store } = require('@inrebus/core');

const steps = [
  ['The 5 test learners', [['sandbox', 'reset'], ['sandbox', 'status']]],
  ['Issue 1 · help-desk replies', [['desk', 'audit', '--since', '6m'], ['desk', 'hours', '--set', 'Mon-Fri 09-13'], ['desk', 'lint']]],
  ['Issue 2 · certificates (u2)', [['certs', 'gaps'], ['certs', 'request', '--to', 'fos,clients']]],
  ['Issue 3 · L4ALL login email (u1)', [['mail', 'trace', 'u1'], ['mail', 'relay', 'setup'], ['mail', 'brevo', 'offline'],
    ['mail', 'send', '--user', 'u1'], ['mail', 'relay', 'status'], ['mail', 'brevo', 'online'], ['mail', 'log']]],
  ['Issue 4 · course welcome (L4ALL)', [['welcome', 'preview', '--type', 'new-learner', '--user', 'u1'], ['welcome', 'channel'], ['welcome', 'send', '--course', 'C12']]],
  ['Issue 5 · Dussmann sign-in (u3, u4, u5)', [['auth', 'route', '--tenant', 'dussmann']]],
  ['Issue 6 · invitation rollout', [['rollout', 'pilot', '--client', 'dussmann', '--size', '2'], ['rollout', 'batch'],
    ['gate', 'approve', '--stage', 'pilot', '--by', 'HR + IT'], ['rollout', 'batch'], ['sandbox', 'login', 'u3'],
    ['rollout', 'followup', '--after', '24h', '--to', 'hr']]],
  ['Issue 7 · Pensa all’ambiente (u5)', [['scorm', 'compare', '--user', 'u5'], ['scorm', 'exit-test', '--mode', 'all'],
    ['scorm', 'set-exit', '--mode', 'auto'], ['scorm', 'compare', '--user', 'u5']]],
  ['Stage 3 idea · automatic import', [['import', 'validate', path.join(store.filesDir(), 'hr-approved.csv')],
    ['import', 'schedule', '--cron', '0 6 * * 1-5']]],
  ['Whole pipeline on a fresh sandbox', [['sandbox', 'reset'], ['pipeline', 'run', '--client', 'dussmann'],
    ['gate', 'approve', '--stage', 'pilot'], ['pipeline', 'run', '--client', 'dussmann'], ['pipeline', 'run', '--client', 'l4all']]],
];

(async () => {
  for (const [title, cmds] of steps) {
    out.write('\n' + out.c.bold('═══ ' + title + ' ' + '═'.repeat(Math.max(3, 60 - title.length))));
    for (const argv of cmds) {
      out.write('\n' + out.c.cyan('$ inrebus ' + argv.map((x) => (/\s/.test(x) ? `"${x}"` : x)).join(' ')));
      const code = await run(argv);
      if (code === 3) out.dim('(exit 3 = HOLD: waiting for a human decision)');
    }
  }
  out.write('\n' + out.c.bold(`Done. Files for people are in ${store.display(store.outDir())}`));
  if (!fs.existsSync(store.outDir())) process.exitCode = 1;
})();
