'use strict';
// Issue 7 (Pensa all'ambiente): compare one learner's attempt after finishing and
// after reopening; test the package's exit setting.
// Pass: a finished attempt stays completed, an unfinished one resumes.
//
// SANDBOX MODEL — a simplified stand-in for SCORM cmi.exit behaviour, to be
// replaced by tests against the real package once we have the environment.
const { out, users, CliError, EXIT } = require('@inrebus/core');

const MODES = {
  'always-suspend': 'cmi.exit = "suspend" on every exit',
  'always-normal': 'cmi.exit = "normal" on every exit',
  auto: '"normal" when finished, "suspend" when left midway',
};

// A: finish → close → reopen      must stay completed
// B: leave midway → reopen        must resume where it stopped
function simulate(mode, scenario) {
  if (scenario === 'A') {
    return mode === 'always-suspend'
      ? { pass: false, result: 'incomplete', why: 'suspended attempt reopened; package resets its status' }
      : { pass: true, result: 'completed', why: 'attempt closed; reopening shows a review' };
  }
  return mode === 'always-normal'
    ? { pass: false, result: 'starts over', why: 'attempt closed on exit; progress lost' }
    : { pass: true, result: 'resumes', why: 'suspend data kept' };
}

function pkg(state, a) {
  const key = typeof a.course === 'string' ? a.course : 'pensa';
  const name = state.scorm[key] ? key : Object.keys(state.scorm).find((k) => state.scorm[k].course === key.toUpperCase());
  if (!name) throw new CliError(`No SCORM package for "${key}". Known: ${Object.keys(state.scorm).join(', ')}`);
  return { name, p: state.scorm[name] };
}

const commands = {
  compare: {
    usage: 'scorm compare [--course pensa] [--user u5]',
    summary: 'Status after finishing vs after reopening, per learner',
    run(a, ctx) {
      const s = ctx.state;
      const { name, p } = pkg(s, a);
      const list = s.attempts.filter((t) => t.package === name && (!a.user || t.user === a.user));
      if (!list.length) { out.dim('no reopened attempts to compare'); return { code: EXIT.OK, differs: 0 }; }
      let differs = 0;
      for (const t of list) {
        const u = users.require(s, t.user);
        const after = t.reopened ? simulate(p.exitMode, 'A') : { result: 'not reopened', pass: true };
        out.kv('learner', `${u.name} (${u.id})`);
        out.kv('after finishing', 'completed');
        out.kv('after reopening', after.pass ? out.c.green(after.result) : out.c.red(after.result));
        if (!after.pass) { differs++; out.warn(`differs → ${after.why}`); }
      }
      out.dim(`exit setting under test: ${p.exitMode} (${MODES[p.exitMode]})`);
      return { code: EXIT.OK, differs };
    },
  },

  'exit-test': {
    usage: 'scorm exit-test [--course pensa] [--mode <mode>|all]',
    summary: 'Run both cases against one or every exit setting',
    run(a, ctx) {
      const { p } = pkg(ctx.state, a);
      const modes = a.mode === 'all' ? Object.keys(MODES) : [typeof a.mode === 'string' ? a.mode : p.exitMode];
      modes.forEach((m) => { if (!MODES[m]) throw new CliError(`Modes: ${Object.keys(MODES).join(', ')}`, EXIT.USAGE); });
      const rows = modes.map((m) => {
        const A = simulate(m, 'A'), B = simulate(m, 'B');
        return [m + (m === p.exitMode ? ' *' : ''), `${A.pass ? 'PASS' : 'FAIL'} ${A.result}`, `${B.pass ? 'PASS' : 'FAIL'} ${B.result}`];
      });
      out.dim('case A: finish → close → reopen   expect: stays completed');
      out.dim('case B: leave midway → reopen     expect: resumes');
      out.table(rows, ['exit setting', 'case A', 'case B']);
      const good = modes.filter((m) => simulate(m, 'A').pass && simulate(m, 'B').pass);
      if (good.length) out.ok(`passes both: ${good.join(', ')}`);
      const currentOk = simulate(p.exitMode, 'A').pass && simulate(p.exitMode, 'B').pass;
      if (!currentOk) out.warn(`current setting fails · fix: inrebus scorm set-exit --mode auto`);
      return currentOk || a.mode === 'all' ? EXIT.OK : EXIT.FAIL;
    },
  },

  'set-exit': {
    usage: 'scorm set-exit --mode <always-suspend|always-normal|auto> [--course pensa]',
    summary: 'Change the package exit setting (sandbox)',
    run(a, ctx) {
      const { name, p } = pkg(ctx.state, a);
      if (!MODES[a.mode]) throw new CliError(`Modes: ${Object.keys(MODES).join(', ')}`, EXIT.USAGE);
      p.exitMode = a.mode;
      out.ok(`${name} exit setting → ${a.mode} (${MODES[a.mode]})`);
      return EXIT.OK;
    },
  },
};

module.exports = { name: 'scorm', summary: 'Attempt comparison and exit-setting test', commands, simulate, MODES };
