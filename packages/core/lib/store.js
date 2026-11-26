'use strict';
// The sandbox lives in ./.inrebus (or $INREBUS_HOME): state.json plus out/ for files
// handed to people (CSV for HR/FOS, certificates, drafts).
const fs = require('fs');
const path = require('path');
const { CliError } = require('./errors');

const home = () => path.resolve(process.env.INREBUS_HOME || path.join(process.cwd(), '.inrebus'));
const stateFile = () => path.join(home(), 'state.json');
const outDir = () => path.join(home(), 'out');
const filesDir = () => path.join(home(), 'files');

function exists() { return fs.existsSync(stateFile()); }

function load() {
  if (!exists()) throw new CliError('No sandbox yet. Run: inrebus sandbox init');
  return JSON.parse(fs.readFileSync(stateFile(), 'utf8'));
}

function save(state) {
  fs.mkdirSync(home(), { recursive: true });
  state.updatedAt = new Date().toISOString();
  fs.writeFileSync(stateFile(), JSON.stringify(state, null, 2));
}

// Context passed to every command. In dry-run nothing is saved or written.
function context({ dryRun = false, state } = {}) {
  const ctx = {
    dryRun,
    state: state || load(),
    written: [],
    write(rel, content) {
      const full = path.isAbsolute(rel) ? rel : path.join(outDir(), rel);
      if (ctx.dryRun) { ctx.written.push(`(dry-run) ${display(full)}`); return display(full); }
      fs.mkdirSync(path.dirname(full), { recursive: true });
      fs.writeFileSync(full, content);
      ctx.written.push(display(full));
      return display(full);
    },
    now() { return new Date(Date.UTC(2026, 0, 1) + ctx.state.clockHours * 3600e3).toISOString(); },
    nextId(prefix) { ctx.state.seq += 1; return `${prefix}${String(ctx.state.seq).padStart(4, '0')}`; },
  };
  return ctx;
}

function display(p) {
  const rel = path.relative(process.cwd(), p);
  return rel && !rel.startsWith('..') ? rel.split(path.sep).join('/') : p;
}

module.exports = { home, stateFile, outDir, filesDir, exists, load, save, context, display };
