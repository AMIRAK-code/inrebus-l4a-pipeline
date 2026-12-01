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

namespace local_inrebus\check;

use core\check\result;

/**
 * Tests whether this server can open a TCP connection to each outgoing mail host (issues 3 and 5).
 *
 * Only a TCP (or TLS) connection is opened and closed again: no SMTP conversation, no credentials.
 * "Network is unreachable (101)" means the server cannot route to the mail host, so no email can leave.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class smtp_reachable extends base {

    /** @var int Most hosts tested, to keep the check fast. */
    private const MAXHOSTS = 3;

    /** @var int Seconds to wait for each connection. */
    private const TIMEOUT = 5;

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'mail';
    }

    /**
     * Issues covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['3', '5'];
    }

    /**
     * Split $CFG->smtphosts (host[:port] separated by semicolons) into host and port pairs.
     *
     * Moodle documents the format in lib/classes/... email settings (smtphosts: "mail.example.com:587").
     * Without a port the SMTP default 25 is used.
     *
     * @param string $smtphosts
     * @return array[] Each ['host' => string, 'port' => int].
     */
    public static function parse_hosts(string $smtphosts): array {
        $hosts = [];
        foreach (explode(';', $smtphosts) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            $port = 25;
            if (preg_match('/^(.*):(\d{1,5})$/', $entry, $matches)) {
                $entry = $matches[1];
                $port = (int) $matches[2];
            }
            $host = trim($entry, " []");
            if ($host !== '' && $port > 0) {
                $hosts[] = ['host' => $host, 'port' => $port];
            }
        }
        return $hosts;
    }

    /**
     * Open and close a connection to one host.
     *
     * @param string $host
     * @param int $port
     * @return array [bool reachable, int errno, string errstr]
     */
    private function probe(string $host, int $port): array {
        $errno = 0;
        $errstr = '';
        $scheme = $port === 465 ? 'ssl' : 'tcp';
        // A reachability probe only: no data is sent, so certificate checks add nothing here.
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $target = (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port;
        $socket = @stream_socket_client($scheme . '://' . $target, $errno, $errstr, self::TIMEOUT,
            STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            return [false, (int) $errno, (string) $errstr];
        }
        fclose($socket);
        return [true, 0, ''];
    }

    /**
     * Evaluate each configured SMTP host.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG;

        $hosts = self::parse_hosts((string) ($CFG->smtphosts ?? ''));
        if (!$hosts) {
            return new result(result::INFO, get_string('dussmann_smtp_none', 'local_inrebus'));
        }

        $table = new \html_table();
        $table->head = [get_string('dussmann_smtp_host', 'local_inrebus'), get_string('dussmann_smtp_port', 'local_inrebus'),
            get_string('dussmann_smtp_outcome', 'local_inrebus')];
        $table->data = [];
        $failed = 0;
        $unreachable = false;
        foreach (array_slice($hosts, 0, self::MAXHOSTS) as $entry) {
            [$ok, $errno, $errstr] = $this->probe($entry['host'], $entry['port']);
            if ($ok) {
                $outcome = get_string('dussmann_smtp_reachable', 'local_inrebus');
            } else {
                $failed++;
                // Linux reports 101 (ENETUNREACH), Windows 10051.
                if ($errno === 101 || $errno === 10051 || stripos($errstr, 'unreachable') !== false) {
                    $unreachable = true;
                }
                $outcome = get_string('dussmann_smtp_failed', 'local_inrebus',
                    (object) ['errno' => $errno, 'errstr' => s($errstr)]);
            }
            $table->data[] = [s($entry['host']), $entry['port'], $outcome];
        }
        $details = \html_writer::table($table);
        if (count($hosts) > self::MAXHOSTS) {
            $details .= \html_writer::tag('p',
                get_string('dussmann_smtp_skipped', 'local_inrebus', count($hosts) - self::MAXHOSTS));
        }

        if ($failed === 0) {
            return new result(result::OK, get_string('dussmann_smtp_ok', 'local_inrebus', min(count($hosts), self::MAXHOSTS)),
                $details);
        }
        if ($unreachable) {
            $details .= \html_writer::tag('p', get_string('dussmann_smtp_unreachable_help', 'local_inrebus'));
        }
        return new result(result::ERROR, get_string('dussmann_smtp_error', 'local_inrebus', $failed), $details);
    }
}
