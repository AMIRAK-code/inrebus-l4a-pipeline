'use strict';
// Issue 2: certificates. Find missing learner details, round-trip them through
// Excel (CSV) with FOS and clients, regenerate one certificate and check it.
const fs = require('fs');
const { out, csv, users, CliError, EXIT } = require('@inrebus/core');

const REQUIRED = [['name', 'full name'], ['taxCode', 'tax code'], ['birthDate', 'birth date']];
const missingOf = (u) => REQUIRED.filter(([k]) => !String(u[k] || '').trim()).map(([k]) => k);

function rowsFor(state, client) {
  return state.completions
    .map((c) => ({ c, u: users.require(state, c.user) }))
    .filter(({ u }) => !client || client === 'all' || u.client === client);
}

function gapRows(state, client) {
  const rows = [];
  for (const { c, u } of rowsFor(state, client)) {
    const miss = missingOf(u);
    if (!miss.length) continue;
    rows.push({ id: u.id, name: u.name, email: u.email, client: u.client, course: c.course,
      taxCode: u.taxCode, birthDate: u.birthDate, missing: miss.join(' + ') });
  }
  return rows;
}

function render(u, course, at) {
  const esc = (s) => String(s).replace(/[&<>"]/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ch]));
  return `<!doctype html><meta charset="utf-8"><title>Certificate ${esc(u.name)}</title>
<body style="font-family:Georgia,serif;max-width:720px;margin:60px auto;text-align:center">
<p>SANDBOX · not a real certificate</p><h1>Certificate of completion</h1>
<p>${esc(u.name)}<br>Tax code ${esc(u.taxCode)} · born ${esc(u.birthDate)}</p>
<p>has completed <b>${esc(course.name)}</b> on ${esc(at.slice(0, 10))}</p></body>\n`;
}

const commands = {
  gaps: {
    usage: 'certs gaps [--client l4all|dussmann|all] [--out gaps.csv]',
    summary: 'List learners whose certificate is blocked by missing details',
    run(a, ctx) {
      out.dim(`checking required fields: ${REQUIRED.map(([, l]) => l).join(', ')} …`);
      const rows = gapRows(ctx.state, a.client);
      if (!rows.length) { out.ok('no gaps · every completed learner has full details'); return { code: EXIT.OK, rows }; }
      out.warn(`${rows.length} learner(s) missing details`);
      out.table(rows.map((r) => [r.id, r.name, r.client, r.missing]), ['id', 'name', 'client', 'missing']);
      out.file(ctx.write(typeof a.out === 'string' ? a.out : 'certs/gaps.csv', csv.stringify(rows)));
      out.dim('fill the blank cells in Excel, then: inrebus certs import <file>');
      return { code: EXIT.OK, rows };
    },
  },

  request: {
    usage: 'certs request [--to fos,clients]',
    summary: 'Draft the request to FOS and clients to fill the gaps (no email sent)',
    run(a, ctx) {
      const rows = gapRows(ctx.state, 'all');
      if (!rows.length) { out.ok('no gaps · nothing to request'); return EXIT.OK; }
      const to = (typeof a.to === 'string' ? a.to : 'fos,clients').split(',');
      for (const r of to) {
        ctx.write(`certs/request-${r}.txt`, `To: ${r.toUpperCase()}\nSubject: Missing learner details for certificates\n\n` +
          'Hello,\n\nto issue these certificates we need the details marked blank in the attached gaps.csv.\n' +
          'Please fill them in Excel and send the file back.\n\n' +
          rows.map((x) => `- ${x.name} (${x.course}): ${x.missing}`).join('\n') + '\n\nThank you,\nINREBUS\n');
      }
      out.ok(`drafted for: ${to.join(', ')} (sandbox: nothing sent)`);
      ctx.written.slice(-to.length).forEach((f) => out.file(f));
      return EXIT.OK;
    },
  },

  import: {
    usage: 'certs import <filled.csv>',
    summary: 'Merge details returned by FOS / clients',
    run(a, ctx) {
      const file = a._[0];
      if (!file || !fs.existsSync(file)) throw new CliError('Give the filled CSV: certs import <file>', EXIT.USAGE);
      let merged = 0, conflicts = 0;
      for (const r of csv.parse(fs.readFileSync(file, 'utf8'))) {
        const u = users.find(ctx.state, r.id || r.email);
        if (!u) { out.err(`row ${r._row}: unknown learner ${r.id || r.email}`); continue; }
        for (const [k] of REQUIRED) {
          const v = (r[k] || '').trim();
          if (!v) continue;
          if (u[k] && u[k] !== v) { conflicts++; out.warn(`row ${r._row}: ${u.id} ${k} differs (kept "${u[k]}")`); continue; }
          if (!u[k]) { u[k] = v; merged++; }
        }
      }
      out.ok(`${merged} field(s) merged · ${conflicts} conflict(s)`);
      return conflicts ? EXIT.FAIL : EXIT.OK;
    },
  },

  regen: {
    usage: 'certs regen (--user <id> | --sample 1 | --all) [--client l4all] [--check]',
    summary: 'Rebuild certificates and check every field is present',
    run(a, ctx) {
      let list = rowsFor(ctx.state, typeof a.client === 'string' ? a.client : 'all');
      if (a.user) list = list.filter(({ u }) => u.id === a.user);
      else if (!a.all) list = list.filter(({ u }) => u.client === 'l4all').slice(0, Number(a.sample) || 1);
      if (!list.length) throw new CliError('No completed learner matches');
      let fail = 0;
      for (const { c, u } of list) {
        const miss = missingOf(u);
        if (miss.length) { fail++; out.err(`${u.id} ${u.name}: still missing ${miss.join(', ')}`); continue; }
        const f = ctx.write(`certificates/${u.id}-${c.course}.html`, render(u, users.course(ctx.state, c.course), c.at));
        out.ok(`${u.id} certificate rebuilt · all fields present`);
        out.file(f);
      }
      if (!a.all && !fail) out.dim('next: inrebus certs regen --all');
      return fail ? EXIT.FAIL : EXIT.OK;
    },
  },
};

module.exports = { name: 'certs', summary: 'Certificate gaps, Excel round-trip, regenerate', commands, missingOf };
