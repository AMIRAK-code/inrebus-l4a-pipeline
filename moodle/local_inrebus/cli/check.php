<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Command line health checks and fixes.
 *
 * Exit codes for checks: 0 nothing worse than INFO, 1 warning or unknown, 2 error, 3 critical.
 * Exit codes for fixes: 0 success, 2 failure. Exit code 4: wrong usage.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\check\result;
use local_inrebus\local\handler;
use local_inrebus\local\registry;

define('CLI_SCRIPT', true);

// Works at local/inrebus/cli on Moodle 4.5 and at public/local/inrebus/cli on 5.1 and later.
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params([
    'help' => false,
    'list' => false,
    'check' => '',
    'fix' => '',
    'run' => false,
    'json' => false,
], ['h' => 'help']);

/**
 * Turn check HTML into one plain-text line.
 *
 * @param string $html
 * @return string
 */
function local_inrebus_cli_plain(string $html): string {
    $text = html_to_text($html, 0, false);
    return trim(preg_replace('/\s+/', ' ', $text));
}

/**
 * Stop with a usage error.
 *
 * @param string $message
 * @return void
 */
function local_inrebus_cli_usage_error(string $message): void {
    fwrite(STDERR, $message . "\n");
    fwrite(STDERR, get_string('system_cli_help', 'local_inrebus') . "\n");
    exit(4);
}

if ($unrecognised) {
    local_inrebus_cli_usage_error(get_string('system_cli_unrecognised', 'local_inrebus', implode(', ', $unrecognised)));
}
if ($options['help']) {
    cli_writeln(get_string('system_cli_help', 'local_inrebus'));
    exit(0);
}
foreach (['check', 'fix'] as $name) {
    if ($options[$name] === true) {
        local_inrebus_cli_usage_error(get_string('system_cli_needsvalue', 'local_inrebus', $name));
    }
}
$json = (bool) $options['json'];

// List the checks.
if ($options['list']) {
    $list = [];
    foreach (registry::get_checks() as $check) {
        $list[] = [
            'id' => $check->get_id(),
            'area' => $check->get_area(),
            'issues' => $check->get_issues(),
            'fixes' => array_map(fn($f) => ['id' => $f->id, 'risk' => $f->risk, 'autosafe' => $f->autosafe],
                array_values($check->get_fixes())),
        ];
    }
    if ($json) {
        cli_writeln(json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    } else {
        foreach ($list as $row) {
            $fixes = implode(',', array_map(fn($f) => $f['id'] . '(' . $f['risk'] . ')', $row['fixes']));
            cli_writeln(sprintf('%-26s %-8s ', $row['id'], $row['area']) .
                get_string('system_cli_issues', 'local_inrebus', implode(',', $row['issues']) ?: '-') . ' ' .
                get_string('system_cli_fixes', 'local_inrebus', $fixes ?: '-'));
        }
    }
    exit(0);
}

// Run a fix: a dry run unless --run.
if ($options['fix'] !== '') {
    $parts = explode('/', (string) $options['fix']);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
        local_inrebus_cli_usage_error(get_string('system_cli_badfix', 'local_inrebus'));
    }
    [$checkid, $fixid] = $parts;
    if (clean_param($checkid, PARAM_ALPHANUMEXT) !== $checkid || clean_param($fixid, PARAM_ALPHANUMEXT) !== $fixid) {
        local_inrebus_cli_usage_error(get_string('system_cli_badfix', 'local_inrebus'));
    }
    $check = registry::get_check($checkid);
    if (!$check || !isset($check->get_fixes()[$fixid])) {
        local_inrebus_cli_usage_error(get_string('system_cli_unknownfix', 'local_inrebus', $options['fix']));
    }

    $admin = get_admin();
    if (!$admin) {
        local_inrebus_cli_usage_error(get_string('system_cli_noadmin', 'local_inrebus'));
    }
    \core\session\manager::set_user($admin); // Fixes run as the main administrator, as in cron.

    $dryrun = empty($options['run']);
    $result = handler::run_fix($checkid, $fixid, $dryrun, !$dryrun, (int) $admin->id);
    if ($json) {
        cli_writeln(json_encode([
            'check' => $checkid,
            'fix' => $fixid,
            'dryrun' => $dryrun,
            'success' => $result->success,
            'message' => $result->message,
            'affected' => $result->affected,
            'details' => $result->details,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    } else {
        cli_writeln(get_string($dryrun ? 'system_cli_dryrun' : 'system_cli_real', 'local_inrebus') . ' ' . $options['fix']);
        cli_writeln(get_string($result->success ? 'system_cli_ok' : 'system_cli_failed', 'local_inrebus', $result->message));
        cli_writeln(get_string('system_fix_affected', 'local_inrebus', $result->affected));
        foreach ($result->details as $line) {
            cli_writeln('  - ' . $line);
        }
    }
    exit($result->success ? 0 : 2);
}

// Evaluate the checks.
if ($options['check'] !== '') {
    $check = registry::get_check((string) $options['check']);
    if (!$check) {
        local_inrebus_cli_usage_error(get_string('system_cli_unknowncheck', 'local_inrebus', $options['check']));
    }
    $checks = [$check];
} else {
    $checks = registry::get_checks();
}

$worst = 0;
$out = [];
foreach ($checks as $check) {
    $result = $check->get_result();
    $worst = max($worst, handler::severity($result->get_status()));
    $out[] = [
        'id' => $check->get_id(),
        'area' => $check->get_area(),
        'status' => $result->get_status(),
        'summary' => local_inrebus_cli_plain($result->get_summary()),
    ];
}
if ($json) {
    cli_writeln(json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
} else {
    foreach ($out as $row) {
        cli_writeln(sprintf('%-9s %-26s %s', strtoupper($row['status']), $row['id'], $row['summary']));
    }
}

if ($worst >= handler::severity(result::CRITICAL)) {
    exit(3);
} else if ($worst >= handler::severity(result::ERROR)) {
    exit(2);
} else if ($worst >= handler::severity(result::UNKNOWN)) {
    exit(1); // Warning or unknown.
}
exit(0);
