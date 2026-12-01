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

namespace local_inrebus\task;

use core\check\result;
use local_inrebus\local\handler;
use local_inrebus\local\logger;
use local_inrebus\local\registry;

/**
 * Hourly task: run every check, record results, run safe fixes and alert administrators.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_checks extends \core\task\scheduled_task {

    /**
     * Task name shown to administrators.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_run_checks', 'local_inrebus');
    }

    /**
     * Run all steps. Every step is isolated so one failure does not stop the others.
     *
     * @return void
     */
    public function execute() {
        // Read the previous statuses first: evaluate_all(true) overwrites "the latest" in the history.
        $previous = [];
        try {
            foreach (registry::CHECKS as $id) {
                $previous[$id] = logger::previous_status($id);
            }
        } catch (\Throwable $e) {
            mtrace('local_inrebus: reading previous statuses failed: ' . $e->getMessage());
        }

        $results = [];
        try {
            $results = handler::evaluate_all(true);
        } catch (\Throwable $e) {
            mtrace('local_inrebus: running the checks failed: ' . $e->getMessage());
        }

        $fixes = [];
        try {
            $fixes = handler::auto_handle($results);
        } catch (\Throwable $e) {
            mtrace('local_inrebus: automatic fixes failed: ' . $e->getMessage());
        }

        $alerted = 0;
        $rises = [];
        try {
            $rises = self::find_rises($previous, $results);
            if ($rises && get_config('local_inrebus', 'notify')) {
                $alerted = self::send_alert($rises, $results);
            }
        } catch (\Throwable $e) {
            mtrace('local_inrebus: sending the alert failed: ' . $e->getMessage());
        }

        try {
            logger::prune();
        } catch (\Throwable $e) {
            mtrace('local_inrebus: pruning the history failed: ' . $e->getMessage());
        }

        $counts = [];
        foreach ($results as $result) {
            $status = $result->get_status();
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }
        ksort($counts);
        $parts = [];
        foreach ($counts as $status => $count) {
            $parts[] = $status . '=' . $count;
        }
        mtrace('local_inrebus: ' . count($results) . ' checks (' . implode(', ', $parts) . '), ' .
            count($fixes) . ' automatic fixes, ' . count($rises) . ' checks rose to error or critical, ' .
            $alerted . ' alerts sent.');
    }

    /**
     * Checks whose severity rose to ERROR or CRITICAL compared with their previous status.
     *
     * A check that was never recorded counts as having been fine before.
     *
     * @param array $previous Previous status per check id (null when never recorded).
     * @param result[] $results Current results per check id.
     * @return string[] Check ids.
     */
    public static function find_rises(array $previous, array $results): array {
        $threshold = handler::severity(result::ERROR);
        $rises = [];
        foreach ($results as $id => $result) {
            $now = handler::severity($result->get_status());
            $before = isset($previous[$id]) ? handler::severity($previous[$id]) : 0;
            if ($now >= $threshold && $now > $before) {
                $rises[] = $id;
            }
        }
        return $rises;
    }

    /**
     * Send one checkalert message to everybody who may view the dashboard.
     *
     * get_users_by_capability() never returns site administrators (lib/accesslib.php), so they are added.
     *
     * @param string[] $ids Check ids that rose.
     * @param result[] $results Current results per check id.
     * @return int Number of messages sent.
     */
    public static function send_alert(array $ids, array $results): int {
        $lines = [];
        $htmllines = [];
        foreach ($ids as $id) {
            $check = registry::get_check($id);
            if (!$check || !isset($results[$id])) {
                continue;
            }
            $a = (object) [
                'name' => $check->get_name(),
                'status' => get_string('status' . $results[$id]->get_status()),
                'summary' => trim(strip_tags($results[$id]->get_summary())),
            ];
            $lines[] = get_string('system_alert_line', 'local_inrebus', $a);
            $htmllines[] = \html_writer::tag('li', s(get_string('system_alert_line', 'local_inrebus', $a)));
        }
        if (!$lines) {
            return 0;
        }
        $url = (new \moodle_url('/local/inrebus/index.php'))->out(false);
        $intro = get_string('system_alert_intro', 'local_inrebus', count($lines));
        $linktext = get_string('system_alert_link', 'local_inrebus', $url);
        $subject = get_string('system_alert_subject', 'local_inrebus', count($lines));
        $text = $intro . "\n\n" . implode("\n", $lines) . "\n\n" . $linktext;
        $html = \html_writer::tag('p', s($intro)) . \html_writer::tag('ul', implode('', $htmllines)) .
            \html_writer::tag('p', \html_writer::link($url, $url));

        $recipients = get_users_by_capability(\context_system::instance(), 'local/inrebus:view', 'u.*');
        foreach (get_admins() as $admin) {
            $recipients[$admin->id] = $admin;
        }

        $sent = 0;
        foreach ($recipients as $user) {
            try {
                $message = new \core\message\message();
                $message->component = 'local_inrebus';
                $message->name = 'checkalert';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $user;
                $message->subject = $subject;
                $message->fullmessage = $text;
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = $html;
                $message->smallmessage = $subject;
                $message->notification = 1;
                $message->contexturl = $url;
                $message->contexturlname = get_string('dashboard', 'local_inrebus');
                if (message_send($message)) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                mtrace('local_inrebus: alert to user ' . $user->id . ' failed: ' . $e->getMessage());
            }
        }
        return $sent;
    }
}
