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
 * Public endpoint for Brevo transactional webhooks.
 *
 * In Brevo add the webhook URL /local/inrebus/brevo_webhook.php?token=<brevowebhooktoken> for the delivered,
 * hard and soft bounce, blocked, invalid, deferred and spam events. Brevo sends one JSON object per call
 * (a list is accepted too). The token is compared in constant time and never echoed.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// No session and no login: Brevo is not a Moodle user. See lib/setup.php for NO_MOODLE_COOKIES.
define('NO_MOODLE_COOKIES', true);
define('AJAX_SCRIPT', true);

require(__DIR__ . '/../../config.php');

use local_inrebus\local\brevo;

/**
 * Send a status code and an optional small JSON body, then stop.
 *
 * @param int $status HTTP status.
 * @param array $body JSON body.
 */
function local_inrebus_brevo_webhook_respond(int $status, array $body = []): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    if ($body) {
        echo json_encode($body);
    }
    exit;
}

// A missing token is treated like a wrong one: 403 without detail.
$token = optional_param('token', '', PARAM_RAW);
if (!brevo::verify_token($token)) {
    local_inrebus_brevo_webhook_respond(403);
}
unset($token);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    local_inrebus_brevo_webhook_respond(405, ['ok' => false]);
}

$maxbytes = 64 * 1024;
$raw = file_get_contents('php://input', false, null, 0, $maxbytes + 1);
if ($raw === false || $raw === '' || strlen($raw) > $maxbytes) {
    local_inrebus_brevo_webhook_respond(400, ['ok' => false]);
}
$data = json_decode($raw, true);
if (!is_array($data) || !$data) {
    local_inrebus_brevo_webhook_respond(400, ['ok' => false]);
}
$events = array_is_list($data) ? $data : [$data];
$events = array_slice($events, 0, 100);

foreach ($events as $event) {
    if (!is_array($event)) {
        local_inrebus_brevo_webhook_respond(400, ['ok' => false]);
    }
    try {
        brevo::store_event($event, 'webhook');
    } catch (\Throwable $e) {
        debugging('local_inrebus Brevo webhook event not stored: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
}
local_inrebus_brevo_webhook_respond(200, ['ok' => true]);
