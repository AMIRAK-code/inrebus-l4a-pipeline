'use strict';
// Issue 1: help-desk replies. Audit tickets, publish opening hours,
// and check that every reply template is polite and gives a next step.
const fs = require('fs');
const path = require('path');
const { out, csv, args, store, CliError, EXIT } = require('@inrebus/core');

const THEMES = [
  ['login', /password|login|accesso|credenzial|sign/i],
  ['certificate', /certificat|attestato/i],
  ['course', /corso|course|incomplete/i],
];
// A "next step" = the reply tells the learner what to do now.
const NEXT_STEP = /(click|clicca|go to|vai su|open|apri|reply to|rispondi|contact|contatta|use the link|forgot password|you will get|riceverai)/i;
const GREETING = /^(hi|hello|dear|good (morning|afternoon)|gentile|buongiorno|ciao)\b/im;
const CLOSING = /(thank|grazie|kind regards|cordiali saluti|best regards)/i;

const theme = (t) => (THEMES.find(([, re]) => re.test(t.subject)) || ['other'])[0];

const commands = {
  audit: {
    usage: 'desk audit [--since 6m]',
    summary: 'Group tickets by theme and flag replies with no next step',
    run(a, ctx) {
      const d = args.duration(a.since, { value: 6, unit: 'm' });
      const months = d.unit === 'm' ? d.value : Math.ceil(d.hours / 720);
      out.dim('reading tickets + help-desk mailbox (sandbox sample) …');
      const list = ctx.state.tickets.filter((t) => t.monthsAgo <= months);
      const rows = list.map((t) => ({ id: t.id, client: t.client, subject: t.subject, theme: theme(t),
        next_step: NEXT_STEP.test(t.reply) ? 'yes' : 'NO', reply: t.reply }));
      out.kv('threads', String(rows.length), 22);
      for (const [name] of [...THEMES, ['other']]) {
        const n = rows.filter((r) => r.theme === name).length;
        if (n) out.kv(`theme: ${name}`, `${n} (${Math.round((n / rows.length) * 100)}%)`, 22);
      }
      const missing = rows.filter((r) => r.next_step === 'NO');
      out.warn(`replies with no next step ... ${missing.length}: ${missing.map((r) => r.id).join(', ')}`);
      out.file(ctx.write('desk/audit.csv', csv.stringify(rows)));
      return { code: EXIT.OK, rows };
    },
  },

  hours: {
    usage: 'desk hours [--set "Mon-Fri 09-13"]',
    summary: 'Set desk hours; drafts the auto-reply and the client notice',
    run(a, ctx) {
      const s = ctx.state;
      if (typeof a.set === 'string') s.config.desk.hours = a.set;
      const h = s.config.desk.hours;
      if (!h) { out.warn('no hours set · use --set "Mon-Fri 09-13"'); return EXIT.OK; }
      const pretty = h.replace(/Mon-Fri\s*/i, 'Monday–Friday, ').replace(/(\d{2})-(\d{2})/, (_, x, y) => `${+x} am–${+y > 12 ? +y - 12 + ' pm' : +y + ' am'}`);
      ctx.write('desk/auto-reply.txt',
        `Hello,\n\nthank you for writing to the L4A help desk. We answer ${pretty}.\n` +
        'If you cannot sign in, open the sign-in page and click “Forgot password”: you will get a new link.\n\nKind regards,\nL4A help desk\n');
      ctx.write('desk/client-notice.txt',
        `Subject: L4A help desk hours\n\nDear client,\n\nfrom now on the L4A help desk is open ${pretty}.\n` +
        'Messages sent outside these hours are answered the next working morning.\n\nKind regards,\nINREBUS\n');
      out.ok(`desk hours: ${pretty}`);
      out.ok('auto-reply and client notice drafted');
      ctx.written.slice(-2).forEach((f) => out.file(f));
      return EXIT.OK;
    },
  },

  lint: {
    usage: 'desk lint [folder]',
    summary: 'Check reply templates: greeting, next step, polite closing',
    run(a, ctx) {
      const dir = a._[0] || path.join(store.filesDir(), 'templates', 'replies');
      if (!fs.existsSync(dir)) throw new CliError(`No folder ${dir}`);
      const files = fs.readdirSync(dir).filter((f) => f.endsWith('.txt'));
      out.dim('checks: greeting · next step · polite closing');
      let bad = 0;
      for (const f of files) {
        const t = fs.readFileSync(path.join(dir, f), 'utf8');
        const miss = [];
        if (!GREETING.test(t)) miss.push('greeting');
        if (!NEXT_STEP.test(t)) miss.push('next step');
        if (!CLOSING.test(t)) miss.push('closing');
        if (miss.length) { bad++; out.err(`${f} · missing ${miss.join(', ')}`); } else out.ok(f);
      }
      if (!bad) out.ok(`all ${files.length} templates end with a next step`);
      return bad ? EXIT.FAIL : EXIT.OK;
    },
  },
};

module.exports = { name: 'desk', summary: 'Help-desk audit, hours, reply templates', commands, NEXT_STEP };
