'use strict';

// Exit codes the pipeline and any scheduler can rely on.
const EXIT = { OK: 0, FAIL: 1, USAGE: 2, HOLD: 3 };

class CliError extends Error {
  constructor(message, code = EXIT.FAIL) {
    super(message);
    this.code = code;
  }
}

module.exports = { EXIT, CliError };
