'use strict';
// Issues 4 and 6: one email that tells new learners how to sign in and find
// their courses; a separate notice for existing learners given a new course.
const { out, users, mailer, CliError, EXIT } = require('@inrebus/core');

const TEMPLATES = {
  'new-learner': (u, c) => [
    `Subject: Welcome to L4A — how to sign in and find ${c ? c.name : 'your courses'}`,
    '',
    `Hello ${u.name.split(' ')[0]},`,
    u.moodle.auth === 'oidc'
      ? '1. Sign in with your Microsoft work account (button “Microsoft”).'
      : `1. Your username is ${u.moodle.username}; set your password with the link in the separate sign-in email.`,
    '2. After signing in, open “My courses” to find your course.',
    '3. Questions? Reply to this email (desk open Monday–Friday, 9 am–1 pm).',
  ],
  'course-assigned': (u, c) => [
    `Subject: New course assigned — ${c ? c.name : '<course>'}`, '',
    `Hello ${u.name.split(' ')[0]},`,
    `a new course has been added to your L4A account: ${c ? c.name : '<course>'}.`,
    'Sign in as usual and open “My courses”.',
  ],
  invitation: (u, c) => [
    `Subject: You are invited: ${c ? c.name : '<course>'}`, '',
    `Hello ${u.name.split(' ')[0]},`,
    u.moodle.auth === 'oidc' ? 'Sign in with your Microsoft work account.' : 'You will get a separate email to set your password.',
    'Then open “My courses”. The course takes about [duration].',
  ],
};

const commands = {
  preview: {
    usage: 'welcome preview --type <new-learner|course-assigned|invitation> [--user <id>]',
    summary: 'Show the email text',
    run(a, ctx) {
      const t = typeof a.type === 'string' ? a.type : 'new-learner';
      if (!TEMPLATES[t]) throw new CliError(`Types: ${Object.keys(TEMPLATES).join(', ')}`, EXIT.USAGE);
      const u = users.find(ctx.state, a.user) || ctx.state.users[0];
      const c = users.course(ctx.state, u.enrolments[0] || 'C12');
      TEMPLATES[t](u, c).forEach((l) => out.line(l));
      return EXIT.OK;
    },
  },

  channel: {
    usage: 'welcome channel [--set "<how existing learners hear about a new course>"]',
    summary: 'Record the agreed channel for existing learners',
    run(a, ctx) {
      const w = ctx.state.config.welcome;
      if (typeof a.set === 'string') w.existingChannel = a.set;
      if (w.existingChannel) out.ok(`existing learners: ${w.existingChannel}`);
      else out.warn('channel for existing learners: [to agree]');
      return EXIT.OK;
    },
  },

  send: {
    usage: 'welcome send --course <id> [--dry-run]',
    summary: 'New learners → welcome email · existing learners → course notice',
    run(a, ctx) {
      const s = ctx.state;
      if (!a.course || a.course === true) throw new CliError('Which course? --course C12', EXIT.USAGE);
      const c = users.course(s, a.course);
      const list = s.users.filter((u) => u.enrolments.includes(c.id) && !u.welcomed.includes(c.id));
      if (!list.length) { out.dim(`everyone on ${c.id} has already been told`); return EXIT.OK; }
      let nNew = 0, nOld = 0;
      for (const u of list) {
        const t = u.lastLogin ? 'course-assigned' : 'new-learner';
        if (t === 'course-assigned' && !s.config.welcome.existingChannel) {
          out.warn(`${u.id} existing learner · channel not agreed, sending email for now`);
        }
        const r = mailer.send(ctx, u, t, TEMPLATES[t](u, c)[0].replace('Subject: ', ''));
        if (r.status === 'untracked') out.warn(`${u.id} ${t} via Aruba · untracked`);
        u.welcomed.push(c.id);
        t === 'new-learner' ? nNew++ : nOld++;
      }
      mailer.flush(ctx);
      out.ok(`${nNew} new learner(s) → welcome email`);
      out.ok(`${nOld} existing → course notice`);
      return EXIT.OK;
    },
  },
};

module.exports = { name: 'welcome', summary: 'Welcome email and new-course notice', commands, TEMPLATES };
