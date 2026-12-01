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
use local_inrebus\local\fix_definition;
use local_inrebus\local\fix_result;

/**
 * Issue 1: learners cannot reply to no-reply emails, so every email must point to the help-desk page.
 *
 * Checks the help-desk page and hours, the site support email (the Moodle setting $CFG->supportemail)
 * and that the support address is not the no-reply address.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class support_contact extends base {

    /**
     * Area on the dashboard.
     *
     * @return string
     */
    public function get_area(): string {
        return 'desk';
    }

    /**
     * Issue covered.
     *
     * @return string[]
     */
    public function get_issues(): array {
        return ['1'];
    }

    /**
     * The no-reply address Moodle really uses (same default as email_to_user() in lib/moodlelib.php).
     *
     * @return string
     */
    private function noreply_address(): string {
        global $CFG;
        if (!empty($CFG->noreplyaddress)) {
            return (string) $CFG->noreplyaddress;
        }
        return 'noreply@' . get_host_from_url($CFG->wwwroot);
    }

    /**
     * Work out the result.
     *
     * @return result
     */
    protected function evaluate(): result {
        global $CFG;

        $helpdeskurl = trim((string) get_config('local_inrebus', 'helpdeskurl'));
        $supportemail = trim((string) ($CFG->supportemail ?? ''));
        $supportpage = trim((string) ($CFG->supportpage ?? ''));
        $deskhours = trim((string) get_config('local_inrebus', 'deskhours'));

        $problems = [];
        if ($helpdeskurl === '') {
            $problems[] = get_string('certs_desk_nourl', 'local_inrebus');
        }
        if ($supportemail === '') {
            $problems[] = get_string('certs_desk_noemail', 'local_inrebus');
        } else if (\core_text::strtolower($supportemail) === \core_text::strtolower($this->noreply_address())) {
            $problems[] = get_string('certs_desk_sameasnoreply', 'local_inrebus', s($supportemail));
        }

        if ($problems) {
            $items = '';
            foreach ($problems as $problem) {
                $items .= \html_writer::tag('li', $problem);
            }
            return new result(result::WARNING, $problems[0], \html_writer::tag('ul', $items));
        }

        $none = get_string('certs_desk_notset', 'local_inrebus');
        $lines = [
            get_string('certs_desk_supportemail', 'local_inrebus') => $supportemail,
            get_string('certs_desk_supportpage', 'local_inrebus') => $supportpage !== '' ? $supportpage : $none,
            get_string('certs_desk_helpdeskurl', 'local_inrebus') => $helpdeskurl,
            get_string('certs_desk_deskhours', 'local_inrebus') => $deskhours !== '' ? $deskhours : $none,
        ];
        $items = '';
        foreach ($lines as $label => $value) {
            $items .= \html_writer::tag('li', s($label) . ': ' . s($value));
        }
        return new result(result::INFO, get_string('certs_desk_summary_ok', 'local_inrebus'),
            \html_writer::tag('ul', $items));
    }

    /**
     * Fixes offered.
     *
     * @return fix_definition[]
     */
    public function get_fixes(): array {
        return [
            'usesupportpage' => new fix_definition('usesupportpage',
                get_string('certs_fix_usesupportpage', 'local_inrebus'),
                get_string('certs_fix_usesupportpage_desc', 'local_inrebus'),
                fix_definition::RISK_CONFIRM, false),
        ];
    }

    /**
     * Run a fix: copy the site support page into the help-desk page setting when that is empty.
     *
     * @param string $fixid
     * @param bool $dryrun
     * @return fix_result
     */
    public function fix(string $fixid, bool $dryrun): fix_result {
        global $CFG;

        if ($fixid !== 'usesupportpage') {
            return parent::fix($fixid, $dryrun);
        }
        $current = trim((string) get_config('local_inrebus', 'helpdeskurl'));
        if ($current !== '') {
            return fix_result::success(get_string('certs_fix_alreadyset', 'local_inrebus', $current), 0);
        }
        // The setting is PARAM_URL (see settings.php), so only a valid URL can be copied.
        $value = clean_param(trim((string) ($CFG->supportpage ?? '')), PARAM_URL);
        if ($value === '') {
            return fix_result::failure(get_string('certs_fix_nosupportpage', 'local_inrebus'));
        }
        if ($dryrun) {
            return fix_result::success(get_string('certs_fix_wouldset', 'local_inrebus', $value), 1, [$value]);
        }
        set_config('helpdeskurl', $value, 'local_inrebus');
        return fix_result::success(get_string('certs_fix_didset', 'local_inrebus', $value), 1, [$value]);
    }
}
