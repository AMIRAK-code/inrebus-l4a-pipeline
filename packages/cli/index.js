'use strict';
const { out, args, store, CliError, EXIT } = require('@inrebus/core');

const rollout = require('@inrebus/rollout');
const GROUPS = {
  sandbox: require('@inrebus/sandbox'),
  desk: require('@inrebus/desk'),
  certs: require('@inrebus/certs'),
  mail: require('@inrebus/mail'),
  auth: require('@inrebus/auth'),
  import: require('@inrebus/import'),
  welcome: require('@inrebus/welcome'),
  rollout,
  gate: { name: 'gate', summary: 'Human approval gates (HR + IT pilot review)', commands: rollout.gate },
  scorm: require('@inrebus/scorm'),
  pipeline: require('@inrebus/pipeline'),
};
const NO_STATE = new Set(['sandbox init', 'sandbox reset']);

function help() {
  out.title('inrebus · L4A automation pipeline (SANDBOX demo)');
  out.write();
  for (const [g, m] of Object.entries(GROUPS)) out.write(`  ${g.padEnd(9)} ${m.summary}`);
  out.write();
  out.write('  inrebus <group>            list a group\'s commands');
  out.write('  inrebus <group> <cmd> --help');
  out.write('  exit codes: 0 ok · 1 check failed · 2 usage · 3 HOLD at a human gate');
}

function groupHelp(g, m) {
  out.title(`inrebus ${g} · ${m.summary}`);
  for (const [, c] of Object.entries(m.commands)) out.write(`  ${('inrebus ' + c.usage).padEnd(72)}\n      ${out.c.dim(c.summary)}`);
}

async function run(argv) {
  const [g, cmd, ...rest] = argv;
  if (!g || g === 'help' || g === '--help' || g === '-h') { help(); return EXIT.OK; }
  if (g === '--version' || g === 'version') { out.write(require('./package.json').version); return EXIT.OK; }
  const m = GROUPS[g];
  if (!m) { out.err(`unknown group "${g}"`); help(); return EXIT.USAGE; }
  if (!cmd || cmd === '--help' || cmd === 'help') { groupHelp(g, m); return EXIT.OK; }
  const c = m.commands[cmd];
  if (!c) { out.err(`unknown command "${g} ${cmd}"`); groupHelp(g, m); return EXIT.USAGE; }
  const a = args.parse(rest);
  if (a.help) { out.write(`  inrebus ${c.usage}\n  ${c.summary}`); return EXIT.OK; }
  try {
    const ctx = NO_STATE.has(`${g} ${cmd}`) ? null : store.context({ dryRun: !!a.dryRun });
    const r = await c.run(a, ctx);
    const code = typeof r === 'number' ? r : (r && r.code) || EXIT.OK;
    if (ctx) {
      if (ctx.dryRun) out.dim('dry-run · nothing saved');
      else store.save(ctx.state);
    }
    return code;
  } catch (e) {
    if (e instanceof CliError) { out.err(e.message); return e.code; }
    throw e;
  }
}

module.exports = { run, GROUPS };
