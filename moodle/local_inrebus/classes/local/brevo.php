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
 * Brevo delivery tracking: stores delivery events (webhook or API sync) and answers questions about them.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class brevo {

    /** @var int Most pages one sync reads. */
    public const MAXPAGES = 10;

    /** @var string[] Events that mean the address cannot be reached, as stored (webhook spelling). */
    public const PERMANENT = ['hard_bounce', 'invalid_email', 'blocked', 'spam', 'unsubscribed'];

    /** @var string[] Events that may still resolve. */
    public const TEMPORARY = ['soft_bounce', 'deferred'];

    /** @var string[] Healthy events. */
    public const OK = ['delivered', 'opened', 'click'];

    /**
     * True when an API key is configured.
     *
     * @return bool
     */
    public static function configured(): bool {
        return trim((string) get_config('local_inrebus', 'brevoapikey')) !== '';
    }

    /**
     * Check a webhook token against the brevowebhooktoken setting, in constant time.
     *
     * An empty setting never matches, so the endpoint stays closed until a token is configured.
     *
     * @param string $given Token from the request.
     * @return bool
     */
    public static function verify_token(string $given): bool {
        $expected = (string) get_config('local_inrebus', 'brevowebhooktoken');
        if ($expected === '' || $given === '') {
            return false;
        }
        return hash_equals($expected, $given);
    }

    /**
     * Latest stored event for an address.
     *
     * @param string $email
     * @return \stdClass|null
     */
    public static function latest_event(string $email): ?\stdClass {
        global $DB;

        $email = \core_text::strtolower(trim($email));
        if ($email === '') {
            return null;
        }
        $rows = $DB->get_records('local_inrebus_brevo_event', ['email' => $email], 'eventtime DESC, id DESC', '*', 0, 1);
        return $rows ? reset($rows) : null;
    }

    /**
     * Group an event name: 'permanent', 'temporary', 'ok' or 'unknown'.
     *
     * Webhook spellings (hard_bounce) and API spellings (hardBounces) are both understood.
     *
     * @param string $event
     * @return string
     */
    public static function classify_event(string $event): string {
        $event = self::normalise_event_name($event);
        if (in_array($event, self::PERMANENT, true)) {
            return 'permanent';
        }
        if (in_array($event, self::TEMPORARY, true)) {
            return 'temporary';
        }
        if (in_array($event, self::OK, true)) {
            return 'ok';
        }
        return 'unknown';
    }

    /**
     * Bring Brevo's two event vocabularies to the webhook spelling (lower case, underscores).
     *
     * The API reports hardBounces, softBounces, invalid, clicks, requests; webhooks send hard_bounce,
     * soft_bounce, invalid_email, click, request, unsubscribe, unique_opened.
     *
     * @param string $event
     * @return string
     */
    public static function normalise_event_name(string $event): string {
        $key = preg_replace('/[^a-z]/', '', \core_text::strtolower($event));
        $map = [
            'hardbounce' => 'hard_bounce', 'hardbounces' => 'hard_bounce',
            'softbounce' => 'soft_bounce', 'softbounces' => 'soft_bounce',
            'bounces' => 'bounce', 'bounce' => 'bounce',
            'invalid' => 'invalid_email', 'invalidemail' => 'invalid_email',
            'click' => 'click', 'clicks' => 'click',
            'request' => 'request', 'requests' => 'request',
            'unsubscribe' => 'unsubscribed', 'unsubscribed' => 'unsubscribed',
            'opened' => 'opened', 'uniqueopened' => 'opened', 'loadedbyproxy' => 'opened',
        ];
        if (isset($map[$key])) {
            return $map[$key];
        }
        $plain = trim(preg_replace('/[^a-z0-9]+/', '_', \core_text::strtolower($event)), '_');
        return \core_text::substr($plain, 0, 32);
    }

    /**
     * Mask an address for display: j***@example.com.
     *
     * @param string $email
     * @return string
     */
    public static function mask_email(string $email): string {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2 || $parts[0] === '') {
            return '***';
        }
        return \core_text::substr($parts[0], 0, 1) . '***@' . $parts[1];
    }

    /**
     * Store one event reported by Brevo.
     *
     * Accepts the webhook payload (event, email, message-id, date, ts_event, reason, subject) and the API
     * event (event, email, messageId, date, reason, subject). Events for blank or invalid addresses and for
     * addresses that belong to no Moodle user (a Brevo account can be shared with other systems) are ignored.
     * The same message id, event and time is stored once.
     *
     * @param array $e Event data.
     * @param string $source 'webhook' or 'api'.
     * @return bool True if a new row was stored.
     */
    public static function store_event(array $e, string $source): bool {
        global $DB;

        $email = \core_text::strtolower(trim((string) ($e['email'] ?? '')));
        if ($email === '' || !validate_email($email)) {
            return false;
        }
        $event = self::normalise_event_name((string) ($e['event'] ?? ''));
        if ($event === '') {
            return false;
        }

        // Case-insensitive match on every database; the lowest non-deleted id wins when addresses repeat.
        $users = $DB->get_records_select('user', $DB->sql_equal('email', ':email', false) . ' AND deleted = 0',
            ['email' => $email], 'id ASC', 'id', 0, 1);
        if (!$users) {
            return false;
        }
        $userid = (int) reset($users)->id;

        $messageid = '';
        foreach (['messageId', 'message-id', 'message_id', 'messageid'] as $key) {
            if (isset($e[$key]) && is_scalar($e[$key]) && trim((string) $e[$key]) !== '') {
                $messageid = trim((string) $e[$key]);
                break;
            }
        }
        $messageid = \core_text::substr($messageid, 0, 255);
        $eventtime = self::event_time($e);

        $conditions = ['event' => $event, 'eventtime' => $eventtime];
        if ($messageid !== '') {
            $conditions['messageid'] = $messageid;
        } else {
            $conditions['email'] = $email;
        }
        if ($DB->record_exists('local_inrebus_brevo_event', $conditions)) {
            return false;
        }

        $reason = isset($e['reason']) && is_scalar($e['reason']) ? trim((string) $e['reason']) : '';
        $subject = isset($e['subject']) && is_scalar($e['subject']) ? (string) $e['subject'] : '';
        $row = (object) [
            'email' => \core_text::substr($email, 0, 254),
            'userid' => $userid,
            'event' => $event,
            'messageid' => $messageid,
            'reason' => $reason === '' ? null : \core_text::substr($reason, 0, 1000),
            'subject' => \core_text::substr($subject, 0, 255),
            'eventtime' => $eventtime,
            'source' => $source === 'api' ? 'api' : 'webhook',
            'timecreated' => time(),
        ];
        $DB->insert_record('local_inrebus_brevo_event', $row);
        return true;
    }

    /**
     * When Brevo recorded the event, as a Unix time.
     *
     * Webhook: ts_event (seconds), ts_epoch (milliseconds), ts (seconds), date. API: date (ISO 8601).
     *
     * @param array $e
     * @return int
     */
    private static function event_time(array $e): int {
        foreach (['ts_event', 'ts_epoch', 'ts'] as $key) {
            if (isset($e[$key]) && is_numeric($e[$key]) && (int) $e[$key] > 0) {
                $value = (int) $e[$key];
                return $value > 100000000000 ? intdiv($value, 1000) : $value;
            }
        }
        if (!empty($e['date']) && is_string($e['date'])) {
            $time = strtotime($e['date']);
            if ($time !== false && $time > 0) {
                return $time;
            }
        }
        return time();
    }

    /**
     * Pull recent events from the Brevo API and store them.
     *
     * Reads whole days (Brevo filters by date), 2500 events per page, at most MAXPAGES pages;
     * duplicates are skipped by store_event().
     *
     * @param int $sinceseconds How far back to look.
     * @param brevo_client|null $client Defaults to a client using the configured key.
     * @return array ['fetched' => n, 'stored' => n, 'pages' => n]
     * @throws \moodle_exception On API errors (the message never contains the key).
     */
    public static function sync(int $sinceseconds = DAYSECS, ?brevo_client $client = null): array {
        $client = $client ?? new brevo_client();
        $now = time();
        $earliest = $now - max(1, $sinceseconds);
        $filters = [
            'limit' => brevo_client::MAXLIMIT,
            'startDate' => gmdate('Y-m-d', $earliest),
            'endDate' => gmdate('Y-m-d', $now),
        ];
        $counts = ['fetched' => 0, 'stored' => 0, 'pages' => 0];
        for ($page = 0; $page < self::MAXPAGES; $page++) {
            $filters['offset'] = $page * brevo_client::MAXLIMIT;
            $response = $client->events($filters);
            $events = isset($response['events']) && is_array($response['events']) ? $response['events'] : [];
            $counts['pages']++;
            foreach ($events as $event) {
                if (!is_array($event)) {
                    continue;
                }
                $counts['fetched']++;
                if (self::event_time($event) < $earliest) {
                    continue;
                }
                if (self::store_event($event, 'api')) {
                    $counts['stored']++;
                }
            }
            if (count($events) < brevo_client::MAXLIMIT) {
                break;
            }
        }
        return $counts;
    }

    /**
     * Authentication status of a sender domain in Brevo.
     *
     * @param string $domain
     * @param brevo_client|null $client Defaults to a client using the configured key.
     * @return array|null ['domain' => string, 'authenticated' => bool, 'verified' => bool]; null if Brevo does not list it.
     * @throws \moodle_exception On API errors.
     */
    public static function domain_status(string $domain, ?brevo_client $client = null): ?array {
        $domain = \core_text::strtolower(trim($domain));
        if ($domain === '') {
            return null;
        }
        $client = $client ?? new brevo_client();
        $response = $client->domains();
        foreach (($response['domains'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = \core_text::strtolower(trim((string) ($item['domain_name'] ?? $item['domain'] ?? '')));
            if ($name === $domain) {
                return ['domain' => $name, 'authenticated' => !empty($item['authenticated']),
                    'verified' => !empty($item['verified'])];
            }
        }
        return null;
    }
}
