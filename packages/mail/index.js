'use strict';
// Issues 3 (L4ALL) and 5 (Dussmann): login emails learners say they never got.
const { out, mailer, users, csv, CliError, EXIT } = require('@inrebus/core');

// Which "how do I get in" email a learner needs, if any.
function loginEmailType(u) {
  if (u.moodle.auth === 'oidc') return null; // signs in with the Microsoft work account
  return u.client === 'dussmann' ? 'first-login' : 'password';
}

function describe(m) {
  if (!m) return null;
  if (m.status === 'delivered') return out.c.green(`delivered (${m.id})`);
  if (m.status === 'deferred') return out.c.yellow(`deferred, retry ${m.attempts} (${m.id})`);
  if (m.status === 'bounced') return out.c.red(`bounced: ${m.reason}`);
  return `${m.status} (${m.id})`;
}

function traceOne(ctx, u) {
  const s = ctx.state;
  const type = loginEmailType(u);
  out.kv('learner', `${u.name} (${u.id}) · ${u.client}`);
  out.kv('moodle account', u.moodle.exists ? `exists (${u.moodle.auth})` : out.c.yellow('not created yet'));
  out.kv('address', mailer.validSyntax(u.email) ? u.email : out.c.red(`invalid: ${u.email}`));
  if (!mailer.deliverable(u.email)) {
    out.kv('domain', out.c.yellow(`${mailer.domainOf(u.email)} unknown — check failure records`));
  }
  if (!type) {
    out.kv('login email', 'not needed · Microsoft sign-in');
    return { user: u.id, finding: 'sso' };
  }
  const m = mailer.last(s, u.id, type);
  out.kv(`${type} email`, describe(m) || out.c.yellow('no sending record'));
  out.kv('path', mailer.usingRelay(s) ? 'moodle → postfix outbox → brevo' : out.c.dim('moodle → aruba (no saved copy)'));
  let finding = 'ok';
  if (!m && u.lastLogin) { out.dim('no record, but the learner has signed in · nothing to do'); return { user: u.id, finding: 'signed-in' }; }
  if (!m && u.moodle.exists) finding = 'account-exists-no-record';
  else if (!m) finding = 'no-account-no-record';
  else if (m.status === 'bounced') finding = 'bounced';
  else if (m.status === 'deferred') finding = 'deferred';
  if (finding === 'account-exists-no-record') out.warn('account exists → resend, do not recreate the account');
  return { user: u.id, finding };
}

const commands = {
  trace: {
    usage: 'mail trace <email|id> | --client <l4all|dussmann|all>',
    summary: 'Check account, address and sending records for a learner',
    run(a, ctx) {
      const list = a._[0] ? [users.require(ctx.state, a._[0])] : users.byClient(ctx.state, a.client || 'all');
      const results = list.map((u, i) => { if (i) out.write(); return traceOne(ctx, u); });
      return { code: EXIT.OK, results };
    },
  },

  relay: {
    usage: 'mail relay status | mail relay setup [--sender moodle@l4a.example]',
    summary: 'Show or set up the saved outbox (Postfix) + Brevo relay',
    run(a, ctx) {
      const s = ctx.state;
      const sub = a._[0] || 'status';
      if (sub === 'setup') {
        s.config.mail.path = 'postfix-brevo';
        s.config.mail.sender = typeof a.sender === 'string' ? a.sender : 'moodle@l4a.example';
        out.ok('Postfix outbox saves every message until Brevo accepts it');
        out.ok(`dedicated sender: ${s.config.mail.sender} (replaces the shared Aruba sender)`);
        out.dim('real setup needs: Postfix relayhost = Brevo SMTP, SPF/DKIM for the sender domain');
        return EXIT.OK;
      }
      if (sub !== 'status') throw new CliError(`Unknown: mail relay ${sub}`, EXIT.USAGE);
      const deferred = s.postfix.queue.length;
      out.kv('path', mailer.usingRelay(s) ? 'postfix → brevo' : out.c.yellow('aruba (legacy, untracked)'));
      out.kv('sender', s.config.mail.sender);
      out.kv('postfix outbox', `${deferred} waiting`);
      out.kv('brevo', s.config.brevo.online ? out.c.green('online') : out.c.yellow('offline (simulated)'));
      out.kv('records kept', String(s.maillog.length));
      return EXIT.OK;
    },
  },

  send: {
    usage: 'mail send [--type <password|first-login|invitation>] (--user <id> | --group manual | --client <c>) [--only-missing] [--no-flush]',
    summary: 'Queue login emails through the outbox (alias: resend)',
    run(a, ctx) {
      const s = ctx.state;
      let list;
      if (a.user) list = [users.require(s, a.user)];
      else if (a.group === 'manual') list = users.byClient(s, a.client || 'all').filter((u) => u.moodle.exists && u.moodle.auth === 'manual');
      else if (a.client) list = users.byClient(s, a.client);
      else throw new CliError('Say who: --user <id>, --group manual or --client <name>', EXIT.USAGE);
      const type = typeof a.type === 'string' ? a.type : null;
      let sent = 0;
      for (const u of list) {
        const t = type || loginEmailType(u);
        if (!t) { out.dim(`${u.id} signs in with Microsoft · no email needed`); continue; }
        if (!u.moodle.exists) { out.warn(`${u.id} has no Moodle account yet · run: inrebus auth route`); continue; }
        if (a.onlyMissing && (u.lastLogin || mailer.last(s, u.id, t))) { out.dim(`${u.id} skipped · already signed in or has a ${t} record`); continue; }
        const r = mailer.send(ctx, u, t, subjectFor(t));
        if (r.status === 'untracked') out.warn(`${u.id} sent via Aruba · no saved copy, no record (run: inrebus mail relay setup)`);
        else if (r.status === 'rejected') out.err(`${u.id} ${r.reason}`);
        else { out.ok(`${u.id} ${t} email saved in outbox (${r.id})`); sent++; }
      }
      if (sent && a.flush !== false && !a.noFlush) commands.flush.run({ _: [] }, ctx);
      return EXIT.OK;
    },
  },

  flush: {
    usage: 'mail flush',
    summary: 'Postfix hands waiting messages to Brevo (retries deferred ones)',
    run(a, ctx) {
      const r = mailer.flush(ctx);
      if (r.deferred) out.warn(`brevo offline · ${r.deferred} deferred, kept in outbox for retry`);
      if (r.accepted) out.ok(`brevo accepted ${r.accepted} · delivered ${r.delivered} · bounced ${r.bounced}`);
      if (!r.deferred && !r.accepted) out.dim('outbox empty');
      return EXIT.OK;
    },
  },

  brevo: {
    usage: 'mail brevo <offline|online>',
    summary: 'Simulate Brevo being unavailable, to watch Postfix retry',
    run(a, ctx) {
      const v = a._[0];
      if (v !== 'offline' && v !== 'online') throw new CliError('Use: mail brevo offline | online', EXIT.USAGE);
      ctx.state.config.brevo.online = v === 'online';
      out.ok(`brevo is now ${v} (simulated)`);
      if (v === 'online' && ctx.state.postfix.queue.length) commands.flush.run({ _: [] }, ctx);
      return EXIT.OK;
    },
  },

  log: {
    usage: 'mail log [--user <id>]',
    summary: 'Every message the outbox kept, with its events',
    run(a, ctx) {
      const s = ctx.state;
      const list = s.maillog.filter((m) => !a.user || m.user === a.user);
      if (!list.length) { out.dim(mailer.usingRelay(s) ? 'no messages yet' : 'no records: mail still goes through Aruba'); return EXIT.OK; }
      out.table(list.map((m) => [m.id, m.user, m.type, m.status, m.attempts, m.reason || '']),
        ['id', 'user', 'type', 'status', 'tries', 'reason']);
      return EXIT.OK;
    },
  },
};
commands.export = {
  usage: 'mail export [--out delivery-evidence.csv]',
  summary: 'Latest delivery status per address, as evidence for hr-moodle-import --delivery-evidence',
  run(a, ctx) {
    const latest = new Map();
    for (const m of ctx.state.maillog) latest.set(m.to.toLowerCase(), m);
    const rows = [...latest.values()].map((m) => ({
      email: m.to.toLowerCase(), delivery_status: m.status, reason: m.reason || '',
      message_id: m.id, type: m.type, attempts: m.attempts,
    }));
    if (!rows.length) out.warn('no records to export (mail still goes through Aruba?)');
    const rel = typeof a.out === 'string' ? require('path').resolve(a.out) : 'mail/delivery-evidence.csv';
    out.file(ctx.write(rel, csv.stringify(rows, ['email', 'delivery_status', 'reason', 'message_id', 'type', 'attempts'])));
    out.line(`${rows.length} address(es) · ${rows.filter((r) => r.delivery_status === 'delivered').length} delivered`);
    return { code: EXIT.OK, rows };
  },
};
commands.resend = { ...commands.send, summary: 'Same as send' };

function subjectFor(t) {
  return {
    password: 'Your L4A sign-in details',
    'first-login': 'Your first sign-in to L4A',
    invitation: 'You are invited to a course on L4A',
    'new-learner': 'Welcome — how to sign in and find your courses',
    'course-assigned': 'A new course has been assigned to you',
  }[t] || t;
}

module.exports = { name: 'mail', summary: 'Login emails: trace, saved outbox, Brevo relay', commands, loginEmailType, traceOne, subjectFor };
