'use strict';
// Terminal output in the same shape as the deck's mini-apps:
// two-space indent, ✓ for done, → for files written, HOLD for human gates.

const useColor = () => !process.env.NO_COLOR && out.stream && out.stream.isTTY;
const paint = (code) => (s) => (useColor() ? `\x1b[${code}m${s}\x1b[0m` : String(s));
const c = {
  green: paint('32'), yellow: paint('33'), red: paint('31'),
  dim: paint('2'), bold: paint('1'), cyan: paint('36'),
};

const out = {
  stream: process.stdout,
  quiet: false,
  write(s = '') { if (!this.quiet) this.stream.write(s + '\n'); },
  title(s) { this.write(c.bold(s)); },
  line(s = '') { this.write('  ' + s); },
  ok(s) { this.write('  ' + c.green('✓ ' + s)); },
  file(s) { this.write('  ' + c.green('→ ' + s)); },
  warn(s) { this.write('  ' + c.yellow('! ' + s)); },
  err(s) { this.write('  ' + c.red('✗ ' + s)); },
  dim(s) { this.write('  ' + c.dim(s)); },
  hold(s) { this.write('  ' + c.yellow('HOLD  ' + s)); },
  step(s) { this.write(c.cyan(s)); },
  // "label ........ value" rows like the deck
  kv(label, value, width = 20) {
    const dots = '.'.repeat(Math.max(2, width - label.length));
    this.write(`  ${label} ${c.dim(dots)} ${value}`);
  },
  table(rows, headers) {
    const all = headers ? [headers, ...rows] : rows;
    const w = all[0].map((_, i) => Math.max(...all.map((r) => String(r[i] ?? '').length)));
    const fmt = (r) => '  ' + r.map((v, i) => String(v ?? '').padEnd(w[i])).join('  ').trimEnd();
    if (headers) { this.write(c.bold(fmt(headers))); }
    rows.forEach((r) => this.write(fmt(r)));
  },
  bar(label, done, total, width = 12) {
    const k = total ? Math.round((done / total) * width) : width;
    this.write('  ' + c.green(`${label} ${'█'.repeat(k)}${'░'.repeat(width - k)} ${done}/${total}`));
  },
  c,
};

module.exports = out;
