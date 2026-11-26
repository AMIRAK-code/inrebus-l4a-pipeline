'use strict';
// `--size 20`, `--size=20`, `--dry-run` (boolean), positionals in `_`.

function parse(argv) {
  const a = { _: [] };
  for (let i = 0; i < argv.length; i++) {
    const t = argv[i];
    if (t.startsWith('--')) {
      const eq = t.indexOf('=');
      if (eq > -1) { a[camel(t.slice(2, eq))] = t.slice(eq + 1); continue; }
      const key = camel(t.slice(2));
      const next = argv[i + 1];
      if (next !== undefined && !next.startsWith('--')) { a[key] = next; i++; }
      else a[key] = true;
    } else a._.push(t);
  }
  return a;
}

const camel = (s) => s.replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());

function int(v, def) {
  if (v === undefined || v === true) return def;
  const n = parseInt(v, 10);
  return Number.isFinite(n) && n > 0 ? n : def;
}

// "24h", "6m" (months), "2d"
function duration(v, def) {
  if (!v || v === true) return def;
  const m = /^(\d+)\s*([hdm])$/.exec(String(v));
  if (!m) return def;
  const n = +m[1];
  return { value: n, unit: m[2], hours: m[2] === 'h' ? n : m[2] === 'd' ? n * 24 : n * 24 * 30 };
}

module.exports = { parse, int, duration };
