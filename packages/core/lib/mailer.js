'use strict';
// Simulated mail path.
//   legacy  : Moodle → Aruba            (no saved copy, no delivery record)
//   relay   : Moodle → Postfix outbox → Brevo → mailbox
// Postfix keeps each message until Brevo confirms acceptance; while Brevo is
// offline the message is deferred and retried on the next flush.

const DELIVERABLE = ['l4all.example', 'dussmann.example', 'inrebus.example'];

const validSyntax = (e) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e || '');
const domainOf = (e) => String(e || '').split('@')[1] || '';
const deliverable = (e) => DELIVERABLE.includes(domainOf(e).toLowerCase());
const usingRelay = (state) => state.config.mail.path === 'postfix-brevo';

function send(ctx, user, type, subject) {
  const s = ctx.state;
  if (!validSyntax(user.email)) {
    return { status: 'rejected', reason: 'invalid address syntax', to: user.email };
  }
  if (!usingRelay(s)) {
    // The real problem today: we cannot tell later whether this was ever sent.
    return { status: 'untracked', via: 'aruba', to: user.email };
  }
  const msg = {
    id: ctx.nextId('m'), user: user.id, to: user.email, from: s.config.mail.sender,
    type, subject, via: 'postfix→brevo', status: 'saved', attempts: 0,
    events: [{ at: ctx.now(), what: 'saved in Postfix outbox' }],
  };
  s.maillog.push(msg);
  s.postfix.queue.push(msg.id);
  return msg;
}

function flush(ctx) {
  const s = ctx.state;
  const r = { accepted: 0, deferred: 0, delivered: 0, bounced: 0 };
  const keep = [];
  for (const id of s.postfix.queue) {
    const m = s.maillog.find((x) => x.id === id);
    m.attempts += 1;
    if (!s.config.brevo.online) {
      m.status = 'deferred';
      m.reason = '421 Brevo temporarily unavailable — Postfix will retry';
      m.events.push({ at: ctx.now(), what: `deferred, retry ${m.attempts}` });
      keep.push(id); r.deferred++;
      continue;
    }
    m.events.push({ at: ctx.now(), what: 'Brevo accepted · Postfix released its copy' });
    r.accepted++;
    if (deliverable(m.to)) {
      m.status = 'delivered'; m.reason = null; r.delivered++;
      m.events.push({ at: ctx.now(), what: 'delivered to mailbox' });
    } else {
      m.status = 'bounced';
      m.reason = `550 5.1.2 domain not found: ${domainOf(m.to)}`;
      m.events.push({ at: ctx.now(), what: 'hard bounce' });
      r.bounced++;
    }
  }
  s.postfix.queue = keep;
  return r;
}

const records = (state, userId, type) =>
  state.maillog.filter((m) => m.user === userId && (!type || m.type === type));

const last = (state, userId, type) => records(state, userId, type).slice(-1)[0] || null;

module.exports = { send, flush, records, last, validSyntax, domainOf, deliverable, usingRelay, DELIVERABLE };
