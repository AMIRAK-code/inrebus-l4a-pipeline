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
 * Whether web services are set up for the HR import tool (stage 3).
 *
 * The import tool calls six web service functions. This check looks for web services switched on,
 * the REST protocol enabled, an enabled external service that contains all six functions and at
 * least one token for that service. It only counts tokens, it never reads or shows one.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class webservice_ready extends base {

    /** @var string[] Functions the hr-moodle-import tool calls. */
    public const REQUIRED_FUNCTIONS = [
        'core_webservice_get_site_info',
        'core_user_get_users_by_field',
        'core_user_create_users',
        'core_course_get_courses_by_field',
        'core_enrol_get_users_courses',
        'enrol_manual_enrol_users',
    ];

    /**
     * Area of the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'system';
    }

    /**
     * Stage 3 only.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['S3'];
    }

    /**
     * Work out the result.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG, $DB;

        $wsenabled = !empty($CFG->enablewebservices);
        // Enabled protocols are a comma separated list in $CFG->webserviceprotocols (lib/adminlib.php).
        $protocols = array_filter(array_map('trim', explode(',', (string) ($CFG->webserviceprotocols ?? ''))));
        $restenabled = in_array('rest', $protocols, true);

        // The enabled service that has most of the six functions.
        $best = null;
        $bestmissing = self::REQUIRED_FUNCTIONS;
        $services = $DB->get_records('external_services', ['enabled' => 1], 'name', 'id, name');
        foreach ($services as $service) {
            $have = $DB->get_fieldset_select('external_services_functions', 'functionname',
                'externalserviceid = ?', [$service->id]);
            $missing = array_values(array_diff(self::REQUIRED_FUNCTIONS, $have));
            if ($best === null || count($missing) < count($bestmissing)) {
                $best = $service;
                $bestmissing = $missing;
            }
        }
        $servicefound = $best !== null && count($bestmissing) < count(self::REQUIRED_FUNCTIONS);
        $servicecomplete = $best !== null && !$bestmissing;
        // Count only: the token column is never selected.
        $tokens = $servicefound ? $DB->count_records('external_tokens', ['externalserviceid' => $best->id]) : 0;

        $items = [
            $wsenabled ? get_string('system_ws_enabled', 'local_inrebus')
                : get_string('system_ws_notenabled', 'local_inrebus'),
            $restenabled ? get_string('system_ws_rest', 'local_inrebus')
                : get_string('system_ws_norest', 'local_inrebus'),
        ];
        if ($servicecomplete) {
            $items[] = get_string('system_ws_servicecomplete', 'local_inrebus', format_string($best->name));
        } else if ($servicefound) {
            $items[] = get_string('system_ws_servicepartial', 'local_inrebus', (object) [
                'name' => format_string($best->name),
                'missing' => s(implode(', ', $bestmissing)),
            ]);
        } else {
            $items[] = get_string('system_ws_noservice', 'local_inrebus', s(implode(', ', self::REQUIRED_FUNCTIONS)));
        }
        if ($servicefound) {
            $items[] = get_string('system_ws_tokens', 'local_inrebus', $tokens);
        }
        $details = \html_writer::alist($items);

        if ($wsenabled && $restenabled && $servicecomplete && $tokens > 0) {
            return new result(result::OK, get_string('system_ws_ok', 'local_inrebus'), $details);
        }
        if (!$wsenabled && !$restenabled && !$servicefound) {
            return new result(result::INFO, get_string('system_ws_none', 'local_inrebus'), $details);
        }
        return new result(result::WARNING, get_string('system_ws_partial', 'local_inrebus'), $details);
    }
}
