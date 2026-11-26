'use strict';
const { CliError } = require('./errors');

function find(state, key) {
  if (!key || key === true) return null;
  const k = String(key).toLowerCase();
  return state.users.find((u) => u.id === k || u.email.toLowerCase() === k || u.moodle.username === k) || null;
}

function require_(state, key) {
  const u = find(state, key);
  if (!u) throw new CliError(`No learner "${key}". Try: inrebus sandbox status`);
  return u;
}

function byClient(state, client) {
  if (!client || client === true || client === 'all') return state.users;
  const list = String(client).toLowerCase().split(',');
  return state.users.filter((u) => list.includes(u.client));
}

function course(state, id) {
  const c = state.courses.find((x) => x.id.toLowerCase() === String(id).toLowerCase()
    || (x.scorm && x.scorm === String(id).toLowerCase()));
  if (!c) throw new CliError(`No course "${id}". Courses: ${state.courses.map((x) => x.id).join(', ')}`);
  return c;
}

module.exports = { find, require: require_, byClient, course };
