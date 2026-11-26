'use strict';
// The sandbox: a fake L4A Moodle with 5 test learners, each carrying one of the
// reported problems. All addresses use the reserved .example domain: nothing is sent.

function build() {
  return {
    version: 1,
    platform: 'L4A Moodle — SANDBOX (simulated, no real system touched)',
    seq: 0,
    clockHours: 0,
    config: {
      desk: { hours: null },
      // Today: Moodle mail goes through Aruba with no saved copy and no delivery record.
      mail: { path: 'aruba', sender: 'noreply@aruba-shared.example' },
      brevo: { online: true },
      welcome: { existingChannel: null },
      import: { match: null, listOwner: null, schedule: null },
    },
    gates: {},
    courses: [
      { id: 'C12', name: 'Sicurezza sul lavoro – base', client: 'l4all' },
      { id: 'C21', name: 'Pensa all’ambiente', client: 'dussmann', scorm: 'pensa' },
    ],
    scorm: { pensa: { course: 'C21', exitMode: 'always-suspend' } },
    users: [
      {
        id: 'u1', name: 'Giulia Verdi', email: 'giulia.verdi@l4all.example', client: 'l4all',
        taxCode: 'VRDGLI90A41F205X', birthDate: '1990-01-01', msWorkAccount: false,
        moodle: { exists: true, auth: 'manual', username: 'giulia.verdi' },
        enrolments: ['C12'], lastLogin: null, invitedAt: null, welcomed: [],
        scenario: 'Issue 3 · account exists, password email never arrived (sent via Aruba, no record)',
      },
      {
        id: 'u2', name: 'Marco Neri', email: 'marco.neri@l4all.example', client: 'l4all',
        taxCode: '', birthDate: '', msWorkAccount: false,
        moodle: { exists: true, auth: 'manual', username: 'marco.neri' },
        enrolments: ['C12'], lastLogin: '2025-12-10T09:30:00.000Z', invitedAt: null, welcomed: ['C12'],
        scenario: 'Issue 2 · finished C12, certificate blocked by missing tax code and birth date',
      },
      {
        id: 'u3', name: 'Sara Galli', email: 'sara.galli@dussmann.example', client: 'dussmann',
        taxCode: 'GLLSRA88C55L219K', birthDate: '1988-03-15', msWorkAccount: true,
        moodle: { exists: false, auth: null, username: null },
        enrolments: [], lastLogin: null, invitedAt: null, welcomed: [],
        scenario: 'Issue 5/6 · has a Microsoft work account, no Moodle access yet',
      },
      {
        id: 'u4', name: 'Luca Ferri', email: 'luca.ferri@dussman.example', client: 'dussmann',
        taxCode: 'FRRLCU92D10F205Z', birthDate: '1992-04-10', msWorkAccount: false,
        moodle: { exists: false, auth: null, username: null },
        enrolments: [], lastLogin: null, invitedAt: null, welcomed: [],
        scenario: 'Issue 5/6 · no work account; HR list has a typo in the address domain',
      },
      {
        id: 'u5', name: 'Elena Costa', email: 'elena.costa@dussmann.example', client: 'dussmann',
        taxCode: 'CSTLNE85E50F205Y', birthDate: '1985-05-10', msWorkAccount: true,
        moodle: { exists: true, auth: 'oidc', username: 'elena.costa' },
        enrolments: ['C21'], lastLogin: '2025-12-18T14:00:00.000Z', invitedAt: null, welcomed: ['C21'],
        scenario: 'Issue 7 · finished Pensa all’ambiente; after reopening it shows incomplete',
      },
    ],
    completions: [
      { user: 'u2', course: 'C12', at: '2025-12-12T10:00:00.000Z' },
      { user: 'u5', course: 'C21', at: '2025-12-18T15:10:00.000Z' },
    ],
    // u5 finished the SCORM attempt, then reopened the course.
    attempts: [{ user: 'u5', course: 'C21', package: 'pensa', finished: true, reopened: true }],
    postfix: { queue: [] },
    maillog: [],
    tickets: [
      { id: 'T101', monthsAgo: 1, client: 'l4all', subject: 'Non ho ricevuto la password', reply: 'We have checked your account.' },
      { id: 'T102', monthsAgo: 1, client: 'l4all', subject: 'Login not working', reply: 'Dear learner, please go to the sign-in page and click “Forgot password”; you will get a new link.' },
      { id: 'T103', monthsAgo: 2, client: 'l4all', subject: 'Attestato mancante', reply: 'Your certificate is being processed.' },
      { id: 'T104', monthsAgo: 2, client: 'dussmann', subject: 'Corso non visibile', reply: 'Hello, open “My courses” from the menu after you sign in; if it is still missing, reply to this email.' },
      { id: 'T105', monthsAgo: 3, client: 'l4all', subject: 'Certificate has wrong name', reply: 'Noted.' },
      { id: 'T106', monthsAgo: 4, client: 'dussmann', subject: 'Course shows incomplete after reopening', reply: 'We are looking into it.' },
      { id: 'T107', monthsAgo: 5, client: 'l4all', subject: 'Accesso al corso', reply: 'Buongiorno, clicca sul link nella email di benvenuto per accedere al corso.' },
      { id: 'T108', monthsAgo: 8, client: 'l4all', subject: 'Old invoice question', reply: 'Please contact administration.' },
    ],
  };
}

module.exports = { build };
