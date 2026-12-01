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

namespace local_inrebus\local;

/**
 * Small client for the Brevo API v3 (https://api.brevo.com/v3), over Moodle's curl class.
 *
 * The API key is sent only in the "api-key" header and never appears in an exception message.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class brevo_client {

    /** @var string API base URL. */
    public const BASE = 'https://api.brevo.com/v3';

    /** @var int Request timeout in seconds. */
    public const TIMEOUT = 15;

    /** @var int Largest page size Brevo accepts for the events endpoint. */
    public const MAXLIMIT = 2500;

    /** @var string */
    private string $apikey;

    /** @var \curl */
    private \curl $curl;

    /**
     * Constructor.
     *
     * @param string|null $apikey Defaults to the brevoapikey setting.
     * @param \curl|null $curl Injected for tests (curl::mock_response also works in PHPUnit).
     */
    public function __construct(?string $apikey = null, ?\curl $curl = null) {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $this->apikey = trim($apikey ?? (string) get_config('local_inrebus', 'brevoapikey'));
        $this->curl = $curl ?? new \curl();
    }

    /**
     * GET /account: plan and sender information.
     *
     * @return array
     * @throws \moodle_exception
     */
    public function account(): array {
        return $this->get('/account');
    }

    /**
     * GET /senders/domains: the sender domains of the account.
     *
     * Brevo answers {"domains": [{"id", "domain_name", "authenticated", "verified"}, ...]}.
     *
     * @return array
     * @throws \moodle_exception
     */
    public function domains(): array {
        return $this->get('/senders/domains');
    }

    /**
     * GET /smtp/statistics/events: transactional email events.
     *
     * Accepted filters: limit (1-2500), offset, startDate and endDate (YYYY-MM-DD), email, event,
     * messageId. Anything else is dropped.
     *
     * @param array $filters
     * @return array Decoded response: ['events' => [ ['email', 'date', 'subject', 'messageId', 'event', 'reason'], ... ]]
     * @throws \moodle_exception
     */
    public function events(array $filters = []): array {
        $params = [];
        foreach (['limit', 'offset'] as $name) {
            if (isset($filters[$name])) {
                $params[$name] = max(0, (int) $filters[$name]);
            }
        }
        if (isset($params['limit'])) {
            $params['limit'] = min(max(1, $params['limit']), self::MAXLIMIT);
        }
        foreach (['startDate', 'endDate', 'email', 'event', 'messageId'] as $name) {
            if (isset($filters[$name]) && $filters[$name] !== '') {
                $params[$name] = (string) $filters[$name];
            }
        }
        return $this->get('/smtp/statistics/events', $params);
    }

    /**
     * Run one GET request.
     *
     * @param string $path Path below the base URL.
     * @param array $params Query parameters.
     * @return array Decoded JSON object.
     * @throws \moodle_exception With a message that never contains the key.
     */
    private function get(string $path, array $params = []): array {
        if ($this->apikey === '') {
            throw new \moodle_exception('brevo_error_nokey', 'local_inrebus');
        }
        $this->curl->resetHeader();
        $this->curl->setHeader(['api-key: ' . $this->apikey, 'accept: application/json']);
        $body = $this->curl->get(self::BASE . $path, $params, [
            'CURLOPT_TIMEOUT' => self::TIMEOUT,
            'CURLOPT_CONNECTTIMEOUT' => self::TIMEOUT,
        ]);

        $errno = (int) $this->curl->get_errno();
        $info = $this->curl->get_info();
        $code = (int) ($info['http_code'] ?? 0);
        if ($errno !== 0 || $code === 0) {
            // Timeouts and network failures. curl's own error text can echo the URL, never the headers.
            $reason = $errno === 28 ? get_string('brevo_error_timeout', 'local_inrebus')
                : get_string('brevo_error_network', 'local_inrebus');
            throw new \moodle_exception('brevo_error_api', 'local_inrebus', '', $reason);
        }
        if ($code < 200 || $code >= 300) {
            $reason = get_string('brevo_error_http', 'local_inrebus', $code);
            if ($code === 401 || $code === 403) {
                $reason = get_string('brevo_error_auth', 'local_inrebus', $code);
            } else if ($code === 429) {
                $reason = get_string('brevo_error_ratelimit', 'local_inrebus');
            }
            $apimessage = $this->api_message((string) $body);
            if ($apimessage !== '') {
                $reason .= ' ' . $apimessage;
            }
            throw new \moodle_exception('brevo_error_api', 'local_inrebus', '', $reason);
        }
        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new \moodle_exception('brevo_error_api', 'local_inrebus', '',
                get_string('brevo_error_badjson', 'local_inrebus'));
        }
        return $decoded;
    }

    /**
     * The "message" of a Brevo error body, shortened, or an empty string.
     *
     * @param string $body
     * @return string
     */
    private function api_message(string $body): string {
        $decoded = json_decode($body, true);
        $message = is_array($decoded) ? (string) ($decoded['message'] ?? '') : '';
        // Defensive: never pass the key back, even if an API echoed it.
        if ($this->apikey !== '') {
            $message = str_replace($this->apikey, '***', $message);
        }
        return \core_text::substr(trim($message), 0, 200);
    }
}
