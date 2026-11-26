'use strict';
// Issue 6 (Dussmann): clear invitation, pilot with 20, HR + IT gate,
// then groups of 200–250; after 24 h HR gets the follow-up list.
// Failure records are checked before anyone concludes an address is wrong.
// Demo sizes are tiny because the sandbox has only 5 learners.
const { out, users, mailer, csv, args, EXIT } = require('@inrebus/core');
const { TEMPLATES } = require('@inrebus/welcome');

const COURSE = { dussmann: 'C21', l4all: 'C12' };

function invite(ctx, u, courseId) {
  const c = users.course(ctx.state, courseId);
  if (!u.enrolments.includes(courseId)) u.enrolments.push(courseId);
  u.invitedAt = ctx.now();
  // Moodle-login learners also need their first-time sign-in email (issue 5).
  if (u.moodle.auth === 'manual' && !mailer.last(ctx.state, u.id, 'first-login')) {
    mailer.send(ctx, u, 'first-login', 'Your first sign-in to L4A');
  }
  return mailer.send(ctx, u, 'invitation', TEMPLATES.invitation(u, c)[0].replace('Subject: ', ''));
}

function pending(state, client) {
  return users.byClient(state, client).filter((u) => u.moodle.exists && !u.invitedAt);
}

const commands = {
  pilot: {
    usage: 'rollout pilot [--client dussmann] [--size 2]   (real plan: 20)',
    summary: 'Invite a small pilot group, then hold for the HR + IT review',
    run(a, ctx) {
      const s = ctx.state;
      const client = typeof a.client === 'string' ? a.client : 'dussmann';
      const gate = s.gates.pilot;
      if (gate && gate.status === 'approved') { out.ok('pilot already approved · next: inrebus rollout batch'); return EXIT.OK; }
      if (gate && gate.status === 'pending') { out.hold('pilot sent · waiting for HR + IT review (inrebus gate approve --stage pilot)'); return EXIT.HOLD; }
      const noAccount = users.byClient(s, client).filter((u) => !u.moodle.exists);
      if (noAccount.length) out.warn(`${noAccount.length} learner(s) without a Moodle account are skipped · run: inrebus auth route`);
      const size = args.int(a.size, 2);
      const group = pending(s, client).slice(0, size);
      if (!group.length) { out.warn('nobody to invite'); return EXIT.OK; }
      group.forEach((u) => invite(ctx, u, COURSE[client]));
      out.bar('pilot  ', group.length, group.length);
      const f = mailer.flush(ctx);
      out.dim(`brevo accepted ${f.accepted} · deferred ${f.deferred} · bounced ${f.bounced}`);
      s.gates.pilot = { status: 'pending', client, users: group.map((u) => u.id), at: ctx.now() };
      out.hold('gate: HR + IT review the pilot before expanding');
      return EXIT.HOLD;
    },
  },

  batch: {
    usage: 'rollout batch [--client dussmann] [--size 1]   (real plan: 200–250)',
    summary: 'Send the rest in groups, after the pilot gate is approved',
    run(a, ctx) {
      const s = ctx.state;
      const client = typeof a.client === 'string' ? a.client : 'dussmann';
      if (!s.gates.pilot || s.gates.pilot.status !== 'approved') {
        out.hold('pilot not approved yet · inrebus gate approve --stage pilot');
        return EXIT.HOLD;
      }
      const size = args.int(a.size, 1);
      let n = 0;
      let list = pending(s, client);
      if (!list.length) { out.ok('everyone is invited'); return EXIT.OK; }
      while (list.length) {
        const group = list.slice(0, size);
        group.forEach((u) => invite(ctx, u, COURSE[client]));
        const f = mailer.flush(ctx);
        out.bar(`batch ${++n}`, group.length, group.length);
        out.dim(`bounces checked: ${f.bounced} · deferred: ${f.deferred}`);
        list = pending(s, client);
      }
      return EXIT.OK;
    },
  },

  followup: {
    usage: 'rollout followup [--after 24h] [--to hr]',
    summary: 'List cases for HR, reading failure records first',
    run(a, ctx) {
      const s = ctx.state;
      const d = args.duration(a.after, { hours: 24 });
      s.clockHours += d.hours;
      out.dim(`${d.hours}h later · reading failure records before flagging …`);
      const rows = [];
      for (const u of s.users.filter((x) => x.invitedAt)) {
        const m = mailer.last(s, u.id, 'invitation');
        let finding, action;
        if (!m) { finding = 'no record (sent via legacy path)'; action = 'resend through outbox'; }
        else if (m.status === 'bounced') { finding = `address wrong · ${m.reason}`; action = 'HR: correct the address'; }
        else if (m.status === 'deferred') { finding = 'delivery delayed · address is NOT the problem'; action = 'none · Postfix is retrying'; }
        else if (!u.lastLogin) { finding = 'delivered · no sign-in yet'; action = 'HR: remind the employee'; }
        else continue;
        rows.push({ id: u.id, name: u.name, email: u.email, finding, action });
      }
      if (!rows.length) { out.ok('no follow-up needed'); return EXIT.OK; }
      out.table(rows.map((r) => [r.id, r.name, r.finding]), ['id', 'name', 'finding']);
      const to = typeof a.to === 'string' ? a.to : 'hr';
      out.file(ctx.write(`rollout/${to}-followup.csv`, csv.stringify(rows)));
      out.line(`${rows.length} case(s) for ${to.toUpperCase()}`);
      return { code: EXIT.OK, rows };
    },
  },
};

const gate = {
  status: {
    usage: 'gate status',
    summary: 'Show human approval gates',
    run(a, ctx) {
      const g = ctx.state.gates;
      if (!Object.keys(g).length) { out.dim('no gates opened yet'); return EXIT.OK; }
      out.table(Object.entries(g).map(([k, v]) => [k, v.status, v.by || '', (v.users || []).join(' ')]), ['stage', 'status', 'by', 'learners']);
      return EXIT.OK;
    },
  },
  approve: {
    usage: 'gate approve --stage pilot [--by "HR + IT"]',
    summary: 'Record that HR and IT reviewed the pilot and agreed to expand',
    run(a, ctx) {
      const stage = typeof a.stage === 'string' ? a.stage : 'pilot';
      const g = ctx.state.gates[stage];
      if (!g) { out.warn(`no ${stage} gate open yet`); return EXIT.FAIL; }
      g.status = 'approved';
      g.by = typeof a.by === 'string' ? a.by : 'HR + IT (name pending)';
      g.approvedAt = ctx.now();
      out.ok(`${stage} approved by ${g.by}`);
      return EXIT.OK;
    },
  },
  reject: {
    usage: 'gate reject --stage pilot [--reason "..."]',
    summary: 'Stop the rollout at this gate',
    run(a, ctx) {
      const stage = typeof a.stage === 'string' ? a.stage : 'pilot';
      const g = ctx.state.gates[stage];
      if (!g) { out.warn(`no ${stage} gate open yet`); return EXIT.FAIL; }
      g.status = 'rejected';
      g.reason = typeof a.reason === 'string' ? a.reason : '';
      out.warn(`${stage} rejected ${g.reason}`);
      return EXIT.OK;
    },
  },
};

module.exports = { name: 'rollout', summary: 'Pilot, gate, batches, 24h follow-up', commands, gate };
